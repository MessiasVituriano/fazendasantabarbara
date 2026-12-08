<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { Camera, CloudOff, CloudUpload, Loader, RefreshCw, Scale, Trash2, TriangleAlert } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import http from '../api/http'
import { novoUuid, numero } from '../formatos'
import { aoEnviarFoto, useFilaFotos } from '../offline/filaFotos'
import CapturaLateral from './CapturaLateral.vue'

/**
 * Estimativas de peso por foto lateral do animal. Sempre marcadas como estimativa: não são pesagem de balança
 * e não entram no crescimento nem no GMD. Fotos ainda no aparelho aparecem com o estado do envio.
 */
const props = defineProps({
  animal: { type: Object, required: true },
  descricaoAnimal: { type: String, required: true },
})
const emit = defineEmits(['registrar-balanca'])

const estimativas = ref([])
const capturando = ref(false)
const { fotos, enfileirarFoto, descartarFoto, tentarFotoDeNovo } = useFilaFotos()
const noAparelho = computed(() => fotos.value.filter((f) => f.animalId === props.animal.id))

async function carregar() {
  try {
    estimativas.value = (await http.get(`/animais/${props.animal.id}/estimativas-peso`, { params: { por_pagina: 5 } })).data.data
  } catch { /* sem conexão e sem cache: mostra só o que está no aparelho */ }
}
watch(() => props.animal.id, carregar, { immediate: true })

// Enquanto houver estimativa em processamento, consulta de novo a cada 5 s (por até 5 minutos).
const emAndamento = computed(() => estimativas.value.some((e) => e.status === 'PENDENTE' || e.status === 'PROCESSANDO'))
let consulta = null
let limite = 0
watch(emAndamento, (sim) => {
  clearInterval(consulta)
  if (!sim) return
  limite = Date.now() + 5 * 60000
  consulta = setInterval(async () => {
    const antes = new Map(estimativas.value.map((e) => [e.id, e.status]))
    await carregar()
    estimativas.value.filter((e) => e.status === 'ESTIMADO' && antes.get(e.id) !== 'ESTIMADO')
      .forEach((e) => toast.success(`Peso estimado: ~${numero(e.peso_estimado_kg, 0)} kg`, { description: e.ficticia ? 'Peso fictício (modo de teste): não representa o animal.' : 'Estimativa por foto, não é pesagem de balança.' }))
    if (Date.now() > limite) clearInterval(consulta)
  }, 5000)
}, { immediate: true })
const pararDeOuvir = aoEnviarFoto((estimativa) => estimativa.animal_id === props.animal.id && carregar())
onBeforeUnmount(() => {
  clearInterval(consulta)
  pararDeOuvir()
})

async function capturada({ foto, metadados }) {
  capturando.value = false
  try {
    await enfileirarFoto({
      uuid: novoUuid(), animalId: props.animal.id, animalDescricao: props.descricaoAnimal,
      capturadaEm: new Date().toISOString(), metadados, foto,
    })
    toast.info('Foto guardada no aparelho', { description: 'O envio é automático; o peso estimado aparece aqui quando o processamento terminar.' })
  } catch {
    toast.error('Não foi possível guardar a foto neste aparelho.')
  }
}

async function reprocessar(estimativa) {
  try {
    await http.post(`/animais/${props.animal.id}/estimativas-peso/${estimativa.id}/reprocessamento`)
    await carregar()
  } catch (e) {
    toast.error(e.mensagens?.[0] ?? 'Não foi possível reprocessar.')
  }
}

const CONFIANCA = {
  ALTA: { texto: 'Confiança alta', classe: 'border-emerald-600/40 text-emerald-700 dark:text-emerald-400' },
  MEDIA: { texto: 'Confiança média', classe: 'border-amber-600/40 text-amber-700 dark:text-amber-400' },
  BAIXA: { texto: 'Confiança baixa', classe: 'border-destructive/40 text-destructive' },
}
const ESTADO_APARELHO = { na_fila: 'Guardada no aparelho, aguardando envio', enviando: 'Enviando…', erro: 'Recusada pelo servidor' }
const quando = (iso) => new Date(iso).toLocaleString('pt-BR', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' })
const urlsLocais = new WeakMap()
function miniatura(foto) {
  if (!urlsLocais.has(foto)) urlsLocais.set(foto, URL.createObjectURL(foto))
  return urlsLocais.get(foto)
}
</script>

<template>
  <Card>
    <CardHeader class="flex flex-wrap items-start justify-between gap-2">
      <div class="space-y-1">
        <CardTitle class="flex items-center gap-2"><Camera class="size-4" /> Peso por foto</CardTitle>
        <Badge variant="outline" class="border-dashed">Estimativa · não é balança</Badge>
      </div>
      <Button size="sm" @click="capturando = true"><Camera /> Estimar peso por foto</Button>
    </CardHeader>
    <CardContent class="space-y-3">
      <ul v-if="noAparelho.length || estimativas.length" class="divide-y rounded-md border">
        <li v-for="item in noAparelho" :key="item.uuid" class="flex items-start gap-3 p-3">
          <img :src="miniatura(item.foto)" alt="" class="size-14 shrink-0 rounded object-cover">
          <div class="min-w-0 flex-1 text-sm">
            <p class="flex items-center gap-1.5 font-medium" :class="item.estado === 'erro' ? 'text-destructive' : 'text-amber-700 dark:text-amber-400'">
              <component :is="item.estado === 'erro' ? TriangleAlert : item.estado === 'enviando' ? CloudUpload : CloudOff" class="size-4" />
              {{ ESTADO_APARELHO[item.estado] }}
            </p>
            <p class="text-xs text-muted-foreground">Capturada em {{ quando(item.capturadaEm) }}</p>
            <p v-for="(m, i) in item.erros" :key="i" class="text-xs text-destructive">{{ m }}</p>
          </div>
          <Button v-if="item.estado === 'erro'" variant="ghost" size="icon" class="size-8" aria-label="Tentar de novo" @click="tentarFotoDeNovo(item.uuid)"><RefreshCw /></Button>
          <Button v-if="item.estado !== 'enviando'" variant="ghost" size="icon" class="size-8 text-muted-foreground" aria-label="Descartar foto" @click="descartarFoto(item.uuid)"><Trash2 /></Button>
        </li>

        <li v-for="e in estimativas" :key="e.id" class="flex items-start gap-3 p-3">
          <a :href="e.imagem_url" target="_blank" rel="noopener" class="shrink-0"><img :src="e.miniatura_url" alt="Foto lateral" class="size-14 rounded object-cover"></a>
          <div class="min-w-0 flex-1 space-y-1 text-sm">
            <template v-if="e.status === 'ESTIMADO'">
              <p class="flex flex-wrap items-center gap-2">
                <span class="text-lg font-semibold tabular-nums">~{{ numero(e.peso_estimado_kg, 0) }} kg</span>
                <Badge v-if="e.ficticia" variant="outline" class="border-dashed border-amber-600/60 text-amber-700 dark:text-amber-400">Peso fictício · modo de teste</Badge>
                <Badge v-else variant="outline" :class="CONFIANCA[e.nivel_confianca].classe">{{ CONFIANCA[e.nivel_confianca].texto }} · {{ numero(e.confianca * 100, 0) }}%</Badge>
              </p>
              <ul v-if="e.avisos.length" class="space-y-0.5 text-xs text-amber-700 dark:text-amber-400">
                <li v-for="a in e.avisos" :key="a.codigo" class="flex items-start gap-1"><TriangleAlert class="mt-0.5 size-3 shrink-0" /> {{ a.mensagem }}</li>
              </ul>
            </template>
            <p v-else-if="e.status === 'FALHOU'" class="flex items-start gap-1.5 text-destructive"><TriangleAlert class="mt-0.5 size-4 shrink-0" /> {{ e.motivo_falha }}</p>
            <p v-else class="flex items-center gap-1.5 text-muted-foreground"><Loader class="size-4 animate-spin" /> {{ e.status_label }}…</p>
            <p class="text-xs text-muted-foreground">Foto de {{ quando(e.capturada_em) }}<template v-if="e.versao_modelo"> · modelo {{ e.versao_modelo }}</template></p>
          </div>
          <Button v-if="e.status === 'FALHOU'" variant="ghost" size="sm" @click="reprocessar(e)"><RefreshCw /> Tentar de novo</Button>
        </li>
      </ul>
      <p v-else class="text-sm text-muted-foreground">Nenhuma estimativa ainda. Fotografe o animal de lado para ter um peso aproximado sem passar na balança.</p>

      <div class="flex flex-wrap items-center justify-between gap-2 rounded-md bg-muted/60 px-3 py-2 text-xs text-muted-foreground">
        <span>A estimativa por foto não substitui a balança e não entra no GMD nem na projeção de crescimento.</span>
        <Button variant="outline" size="sm" @click="emit('registrar-balanca')"><Scale /> Registrar peso de balança</Button>
      </div>
    </CardContent>
  </Card>

  <Dialog v-model:open="capturando">
    <DialogContent class="sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>Estimar peso por foto</DialogTitle>
        <DialogDescription>{{ descricaoAnimal }} · o resultado é uma estimativa, não uma pesagem de balança.</DialogDescription>
      </DialogHeader>
      <CapturaLateral v-if="capturando" @capturada="capturada" @cancelar="capturando = false" />
    </DialogContent>
  </Dialog>
</template>
