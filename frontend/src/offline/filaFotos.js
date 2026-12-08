import { computed, ref, toRaw, watch } from 'vue'
import { toast } from 'vue-sonner'
import http, { CABECALHO_FAZENDA } from '../api/http'
import { useSessao } from '../composables/useSessao'
import { online, semConexao } from './conexao'

/**
 * Fila de fotos laterais para estimativa de peso, guardada no IndexedDB deste aparelho (o localStorage da
 * fila de registros não comporta imagens).
 *
 * A foto é gravada aqui antes de qualquer envio, com o `uuid` gerado na captura: reenviar não duplica
 * (a API devolve o mesmo registro). Sobe sozinha quando há conexão, com espera crescente entre tentativas
 * (15 s, 30 s, 1 min... até 30 min). Recusas do servidor (validação, recurso desativado) ficam marcadas
 * com o motivo para tentar de novo ou descartar, sem travar as outras fotos.
 *
 * Item: { uuid, usuarioId, fazendaId, animalId, animalDescricao, capturadaEm, metadados, foto (Blob),
 *         estado: 'na_fila'|'enviando'|'erro', tentativas, proximaTentativa (ms), erros: [] }
 */
const BANCO = 'fazenda-offline'
const LOJA = 'estimativas-peso'
const TEMPO_LIMITE_MS = 90000
const ESPERA_BASE_MS = 15000
const ESPERA_MAXIMA_MS = 30 * 60000

let conexaoBanco = null
function banco() {
  conexaoBanco ??= new Promise((ok, falha) => {
    const pedido = indexedDB.open(BANCO, 1)
    pedido.onupgradeneeded = () => pedido.result.createObjectStore(LOJA, { keyPath: 'uuid' })
    pedido.onsuccess = () => ok(pedido.result)
    pedido.onerror = () => falha(pedido.error)
  })
  return conexaoBanco
}
async function operar(modo, fn) {
  const db = await banco()
  return new Promise((ok, falha) => {
    const transacao = db.transaction(LOJA, modo)
    const pedido = fn(transacao.objectStore(LOJA))
    transacao.oncomplete = () => ok(pedido?.result)
    transacao.onerror = () => falha(transacao.error)
  })
}
// O IndexedDB não clona proxies reativos: grava uma cópia simples (a foto, Blob, vai como está).
function copiaSimples(item) {
  const { foto, ...resto } = toRaw(item)
  return { ...JSON.parse(JSON.stringify(resto)), foto }
}
const gravar = (item) => operar('readwrite', (loja) => loja.put(copiaSimples(item)))
const apagar = (uuid) => operar('readwrite', (loja) => loja.delete(uuid))

const itens = ref([])
const sessao = useSessao()
const sincronizando = ref(false)
const carregada = (async () => {
  try {
    itens.value = (await operar('readonly', (loja) => loja.getAll())) ?? []
    // Envio interrompido (aba fechada no meio): volta para a fila.
    itens.value.filter((i) => i.estado === 'enviando').forEach((i) => { i.estado = 'na_fila'; gravar(i) })
  } catch {
    itens.value = []
  }
})()

/** Avisos para a ficha do animal recarregar a lista quando uma foto chega ao servidor. */
const ouvintes = new Set()
export function aoEnviarFoto(fn) {
  ouvintes.add(fn)
  return () => ouvintes.delete(fn)
}

const doUsuario = computed(() => itens.value.filter((i) => i.usuarioId === sessao.usuario.value?.id))
const aEnviar = computed(() => doUsuario.value.filter((i) => i.estado !== 'erro'))
const comErro = computed(() => doUsuario.value.filter((i) => i.estado === 'erro'))

function atualizar(uuid, mudancas) {
  const item = itens.value.find((i) => i.uuid === uuid)
  if (!item) return
  Object.assign(item, mudancas)
  gravar(item).catch(() => {})
}

/**
 * Guarda a foto no aparelho e tenta enviar em seguida.
 * @param {{ uuid: string, animalId: number, animalDescricao: string, capturadaEm: string, metadados: object, foto: Blob }} captura
 */
async function enfileirarFoto(captura) {
  await carregada
  const item = {
    ...captura,
    usuarioId: sessao.usuario.value?.id ?? null,
    fazendaId: sessao.fazendaId.value,
    estado: 'na_fila', tentativas: 0, proximaTentativa: 0, erros: [],
  }
  await gravar(item)
  itens.value.push(item)
  navigator.storage?.persist?.().catch(() => {}) // pede ao navegador para não apagar as fotos por falta de espaço
  sincronizarFotos()
  return item
}

async function enviar(item) {
  const dados = new FormData()
  dados.append('foto', item.foto, `${item.uuid}.jpg`)
  dados.append('uuid', item.uuid)
  dados.append('capturada_em', item.capturadaEm)
  dados.append('metadados_camera', JSON.stringify(item.metadados ?? {}))
  return http.post(`/animais/${item.animalId}/estimativas-peso`, dados, {
    timeout: TEMPO_LIMITE_MS, fila: true,
    headers: item.fazendaId ? { [CABECALHO_FAZENDA]: item.fazendaId } : {},
  })
}

/** Envia as fotos do usuário logado cuja espera já passou. Para na primeira falha de rede. */
async function sincronizarFotos({ forcar = false } = {}) {
  await carregada
  if (sincronizando.value || !online.value || !sessao.autenticado.value) return
  sincronizando.value = true
  try {
    for (const item of aEnviar.value.filter((i) => forcar || i.proximaTentativa <= Date.now())) {
      atualizar(item.uuid, { estado: 'enviando' })
      try {
        const resposta = await enviar(item)
        await apagar(item.uuid)
        itens.value = itens.value.filter((i) => i.uuid !== item.uuid)
        ouvintes.forEach((fn) => fn(resposta.data.data))
      } catch (erro) {
        const status = erro.response?.status
        if (semConexao(erro) || status === 401 || status === 429 || status >= 500) {
          const tentativas = item.tentativas + 1
          atualizar(item.uuid, {
            estado: 'na_fila', tentativas,
            proximaTentativa: Date.now() + Math.min(ESPERA_BASE_MS * 2 ** (tentativas - 1), ESPERA_MAXIMA_MS),
          })
          break
        }
        atualizar(item.uuid, { estado: 'erro', erros: erro.mensagens ?? [String(erro)] })
        toast.error(`Foto de ${item.animalDescricao} recusada`, { description: erro.mensagens?.[0] })
      }
    }
  } finally {
    sincronizando.value = false
  }
}

async function descartarFoto(uuid) {
  await apagar(uuid)
  itens.value = itens.value.filter((i) => i.uuid !== uuid)
}
function tentarFotoDeNovo(uuid) {
  atualizar(uuid, { estado: 'na_fila', erros: [], tentativas: 0, proximaTentativa: 0 })
  return sincronizarFotos()
}

let iniciada = false
export function iniciarFilaFotos() {
  if (iniciada || typeof window === 'undefined' || !('indexedDB' in window)) return
  iniciada = true
  const tentar = () => aEnviar.value.length && sincronizarFotos()
  watch(online, (agora) => agora && sincronizarFotos({ forcar: true }))
  watch(() => sessao.usuario.value?.id, tentar)
  document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && tentar())
  setInterval(tentar, 15000) // respeita a espera de cada foto
  carregada.then(tentar)
}

export function useFilaFotos() {
  return {
    fotos: doUsuario, aEnviar, comErro, sincronizando,
    enfileirarFoto, sincronizarFotos, descartarFoto, tentarFotoDeNovo,
  }
}
