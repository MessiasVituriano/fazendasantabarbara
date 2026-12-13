<script setup>
import { computed, ref, watch } from 'vue'
import { ArrowRight, ArrowRightLeft, Ban, Settings2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Textarea } from '@/components/ui/textarea'
import http from '../../api/http'
import AlertaErros from '../../components/AlertaErros.vue'
import CabecalhoPagina from '../../components/layout/CabecalhoPagina.vue'
import { useCadastrosFinanceiros } from '../../composables/useCadastrosFinanceiros'
import { useEnvio } from '../../composables/useEnvio'
import { dataBr, hoje, moeda, valorParaApi } from '../../formatos'

/**
 * Transferências entre contas (caixa e bancos): mostram onde o dinheiro está. Tiram do saldo de uma conta
 * e põem no da outra; o saldo total da fazenda, o resultado e o custo dos lotes não mudam.
 */
const TODAS = 'todas'
const { contas, contasAtivas, recarregar } = useCadastrosFinanceiros()
const { enviando, mensagens, campos, enviar } = useEnvio()

// Contas desativadas só aparecem se ainda tiverem saldo.
const contasComSaldo = computed(() => contas.value.filter((c) => c.ativa || Math.abs(Number(c.saldo_atual)) >= 0.01))
const saldoTotal = computed(() => contas.value.reduce((s, c) => s + Number(c.saldo_atual || 0), 0))
const corValor = (v) => (v < 0 ? 'text-red-700 dark:text-red-400' : '')

// ---------------- Listagem ----------------
const filtros = ref({ conta: TODAS, inicio: '', fim: '' })
const transferencias = ref([])
const totais = ref(null)
const erroCarga = ref([])
const carregando = ref(false)
const contaFiltrada = computed(() => (filtros.value.conta === TODAS ? null : Number(filtros.value.conta)))

async function carregar() {
  const f = filtros.value
  if (f.inicio && f.fim && f.inicio > f.fim) return
  carregando.value = true
  try {
    const { data } = await http.get('/financeiro/transferencias', {
      params: { conta_financeira_id: contaFiltrada.value ?? undefined, inicio: f.inicio || undefined, fim: f.fim || undefined },
    })
    transferencias.value = data.data
    totais.value = data.meta.totais
    erroCarga.value = []
  } catch (e) {
    erroCarga.value = e.mensagens
  } finally {
    carregando.value = false
  }
}
watch(filtros, carregar, { immediate: true, deep: true })

/** Clicar no cartão de uma conta filtra a lista por ela; clicar de novo volta para todas. */
function filtrarConta(c) {
  filtros.value.conta = contaFiltrada.value === c.id ? TODAS : String(c.id)
}

// Canceladas ficam fora da lista por padrão: só aparece o que conta no saldo.
const mostrarCanceladas = ref(false)
const qtdCanceladas = computed(() => transferencias.value.filter((t) => t.cancelado).length)
const visiveis = computed(() => (mostrarCanceladas.value ? transferencias.value : transferencias.value.filter((t) => !t.cancelado)))

/** Com uma conta filtrada, o valor aparece com sinal: + entrou nela, − saiu dela. */
const sentido = (t) => (contaFiltrada.value === null ? null : t.conta_destino_id === contaFiltrada.value ? 'entrada' : 'saida')

// ---------------- Registrar ----------------
const formAberto = ref(false)
const form = ref({})
const destinosPossiveis = computed(() => contasAtivas.value.filter((c) => String(c.id) !== form.value.conta_origem_id))
const origemEscolhida = computed(() => contas.value.find((c) => String(c.id) === form.value.conta_origem_id))
const valorDigitado = computed(() => Number(valorParaApi(form.value.valor)) || 0)
const deixaNegativa = computed(() => !!origemEscolhida.value && valorDigitado.value > Number(origemEscolhida.value.saldo_atual))

watch(() => form.value.conta_origem_id, (origem) => {
  if (origem && form.value.conta_destino_id === origem) form.value.conta_destino_id = null
})

function abrir() {
  mensagens.value = []
  campos.value = {}
  const origem = contaFiltrada.value && contasAtivas.value.some((c) => c.id === contaFiltrada.value) ? String(contaFiltrada.value) : null
  form.value = { conta_origem_id: origem, conta_destino_id: null, valor: '', data_transferencia: hoje(), documento: '', observacoes: '' }
  if (contasAtivas.value.length === 2) {
    form.value.conta_origem_id ??= String(contasAtivas.value[0].id)
    form.value.conta_destino_id = String(contasAtivas.value.find((c) => String(c.id) !== form.value.conta_origem_id).id)
  }
  formAberto.value = true
}

async function salvar() {
  const f = form.value
  try {
    await enviar(() => http.post('/financeiro/transferencias', {
      conta_origem_id: Number(f.conta_origem_id) || null, conta_destino_id: Number(f.conta_destino_id) || null,
      valor: valorParaApi(f.valor), data_transferencia: f.data_transferencia,
      documento: f.documento || null, observacoes: f.observacoes || null,
    }))
    toast.success('Transferência registrada')
    formAberto.value = false
    carregar()
    recarregar()
  } catch { /* erros exibidos no formulário */ }
}

// ---------------- Cancelar ----------------
const cancelando = ref(null)
const motivo = ref('')
const envioCancelamento = useEnvio()

function abrirCancelamento(t) {
  envioCancelamento.mensagens.value = []
  envioCancelamento.campos.value = {}
  motivo.value = ''
  cancelando.value = t
}

async function confirmarCancelamento() {
  try {
    await envioCancelamento.enviar(() => http.post(`/financeiro/transferencias/${cancelando.value.id}/cancelamento`, { motivo: motivo.value }))
    toast.success('Transferência cancelada')
    cancelando.value = null
    carregar()
    recarregar()
  } catch { /* erros exibidos no diálogo */ }
}
</script>

<template>
  <CabecalhoPagina titulo="Transferências entre contas">
    <template #acoes>
      <Button variant="outline" as-child><RouterLink to="/financeiro/cadastros?aba=contas"><Settings2 /> Gerenciar contas</RouterLink></Button>
      <Button :disabled="contasAtivas.length < 2" @click="abrir"><ArrowRightLeft /> Nova transferência</Button>
    </template>
    <template #filtros>
      <Select v-model="filtros.conta">
        <SelectTrigger size="sm" class="w-52" aria-label="Conta"><SelectValue /></SelectTrigger>
        <SelectContent>
          <SelectItem :value="TODAS">Todas as contas</SelectItem>
          <SelectItem v-for="c in contas" :key="c.id" :value="String(c.id)">{{ c.nome }}</SelectItem>
        </SelectContent>
      </Select>
      <Input v-model="filtros.inicio" type="date" class="h-8 w-38" aria-label="Data inicial" />
      <span class="text-sm text-muted-foreground">a</span>
      <Input v-model="filtros.fim" type="date" :min="filtros.inicio" class="h-8 w-38" aria-label="Data final" />
      <label class="flex items-center gap-2 text-sm text-muted-foreground">
        <input v-model="mostrarCanceladas" type="checkbox" class="size-4 accent-primary" /> Mostrar canceladas<template v-if="qtdCanceladas"> ({{ qtdCanceladas }})</template>
      </label>
    </template>
  </CabecalhoPagina>

  <main class="space-y-6 px-4 py-6 md:px-6" :class="{ 'opacity-60': carregando }">
    <AlertaErros :mensagens="erroCarga" />

    <p class="text-sm text-muted-foreground">
      Registre aqui o dinheiro que passa de uma conta para outra (do banco para o caixa, entre bancos, para a poupança).
      O saldo de cada conta muda, mas o total da fazenda continua o mesmo: não é receita nem despesa.
    </p>

    <section aria-label="Saldo por conta">
      <div class="mb-2 flex items-baseline justify-between gap-2">
        <h2 class="text-sm font-semibold">Onde está o dinheiro</h2>
        <p class="text-sm text-muted-foreground">Total: <span class="font-semibold tabular-nums text-foreground" :class="corValor(saldoTotal)">{{ moeda(saldoTotal) }}</span></p>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <button v-for="c in contasComSaldo" :key="c.id" type="button"
          class="rounded-xl border bg-card p-4 text-left transition-colors hover:border-primary/60 focus-visible:outline-2 focus-visible:outline-primary"
          :class="{ 'border-primary ring-1 ring-primary': contaFiltrada === c.id, 'opacity-60': !c.ativa }"
          :aria-pressed="contaFiltrada === c.id" @click="filtrarConta(c)">
          <p class="truncate text-sm font-medium">{{ c.nome }} <Badge v-if="!c.ativa" variant="outline" class="ml-1">Desativada</Badge></p>
          <p class="text-xs text-muted-foreground">{{ c.tipo_label }}</p>
          <p class="mt-1 text-xl font-semibold tabular-nums" :class="corValor(Number(c.saldo_atual))">{{ moeda(c.saldo_atual) }}</p>
        </button>
      </div>
      <p v-if="!contas.length" class="rounded-xl border bg-card p-4 text-sm text-muted-foreground">
        Nenhuma conta cadastrada. Em <RouterLink to="/financeiro/cadastros?aba=contas" class="underline underline-offset-2">Gerenciar contas</RouterLink> cadastre o caixa e os bancos.
      </p>
      <p v-else-if="contasAtivas.length < 2" class="mt-2 text-sm text-muted-foreground">Para transferir, é preciso ter pelo menos duas contas ativas.</p>
    </section>

    <section v-if="totais && contaFiltrada !== null && totais.entradas !== undefined" class="grid gap-3 sm:grid-cols-3">
      <div class="rounded-xl border bg-card p-4">
        <p class="text-xs text-muted-foreground">Recebido de outras contas</p>
        <p class="text-xl font-semibold tabular-nums text-emerald-700 dark:text-emerald-400">{{ moeda(totais.entradas) }}</p>
      </div>
      <div class="rounded-xl border bg-card p-4">
        <p class="text-xs text-muted-foreground">Enviado para outras contas</p>
        <p class="text-xl font-semibold tabular-nums text-red-700 dark:text-red-400">{{ moeda(totais.saidas) }}</p>
      </div>
      <div class="rounded-xl border bg-card p-4">
        <p class="text-xs text-muted-foreground">Recebido menos enviado</p>
        <p class="text-xl font-semibold tabular-nums" :class="corValor(totais.liquido)">{{ moeda(totais.liquido) }}</p>
      </div>
    </section>

    <div class="overflow-x-auto rounded-xl border bg-card">
      <Table>
        <TableHeader>
          <TableRow>
            <TableHead>Data</TableHead><TableHead>De</TableHead><TableHead class="w-6" /><TableHead>Para</TableHead>
            <TableHead class="text-right">Valor</TableHead><TableHead />
          </TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-for="t in visiveis" :key="t.id" :class="{ 'opacity-60': t.cancelado }">
            <TableCell class="whitespace-nowrap text-sm">{{ dataBr(t.data_transferencia) }}</TableCell>
            <TableCell>
              <p class="font-medium">{{ t.conta_origem }}</p>
              <p v-if="t.cancelado" class="max-w-xs truncate text-xs text-muted-foreground">Cancelada: {{ t.motivo_cancelamento }}</p>
              <p v-else-if="t.observacoes" class="max-w-xs truncate text-xs text-muted-foreground">{{ t.observacoes }}</p>
            </TableCell>
            <TableCell><ArrowRight class="size-4 text-muted-foreground" /></TableCell>
            <TableCell>
              <p class="font-medium">{{ t.conta_destino }} <Badge v-if="t.cancelado" variant="outline" class="ml-1">Cancelada</Badge></p>
              <p v-if="t.documento" class="text-xs text-muted-foreground">Doc. {{ t.documento }}</p>
            </TableCell>
            <TableCell class="text-right font-medium whitespace-nowrap tabular-nums"
              :class="[t.cancelado && 'line-through', !t.cancelado && sentido(t) === 'entrada' && 'text-emerald-700 dark:text-emerald-400', !t.cancelado && sentido(t) === 'saida' && 'text-red-700 dark:text-red-400']">
              <template v-if="sentido(t)">{{ sentido(t) === 'entrada' ? '+' : '−' }} </template>{{ moeda(t.valor) }}
            </TableCell>
            <TableCell class="text-right">
              <Button v-if="!t.cancelado" variant="ghost" size="icon" :aria-label="`Cancelar transferência de ${t.conta_origem} para ${t.conta_destino}`" @click="abrirCancelamento(t)"><Ban /></Button>
            </TableCell>
          </TableRow>
          <TableRow v-if="!visiveis.length">
            <TableCell colspan="6" class="text-muted-foreground">
              Nenhuma transferência encontrada.<template v-if="qtdCanceladas"> Há {{ qtdCanceladas }} cancelada(s) oculta(s): marque "Mostrar canceladas" para vê-las.</template>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </div>
  </main>

  <!-- Diálogo: registrar -->
  <Dialog v-model:open="formAberto">
    <DialogContent class="max-h-[92vh] overflow-y-auto sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Nova transferência</DialogTitle>
        <DialogDescription>
          Dinheiro que passou de uma conta para outra. Sai do saldo da origem e entra no do destino; não é receita nem despesa.
        </DialogDescription>
      </DialogHeader>
      <AlertaErros :mensagens="mensagens" />

      <form id="form-transferencia" class="grid gap-4 sm:grid-cols-2" @submit.prevent="salvar">
        <div class="grid gap-1.5">
          <Label>De (origem)</Label>
          <Select v-model="form.conta_origem_id">
            <SelectTrigger class="w-full" :aria-invalid="!!campos.conta_origem_id"><SelectValue placeholder="Conta de origem" /></SelectTrigger>
            <SelectContent><SelectItem v-for="c in contasAtivas" :key="c.id" :value="String(c.id)">{{ c.nome }}</SelectItem></SelectContent>
          </Select>
          <p v-if="origemEscolhida" class="text-xs text-muted-foreground">Saldo atual: {{ moeda(origemEscolhida.saldo_atual) }}</p>
          <p v-if="campos.conta_origem_id" class="text-xs text-destructive">{{ campos.conta_origem_id }}</p>
        </div>
        <div class="grid gap-1.5">
          <Label>Para (destino)</Label>
          <Select v-model="form.conta_destino_id">
            <SelectTrigger class="w-full" :aria-invalid="!!campos.conta_destino_id"><SelectValue placeholder="Conta de destino" /></SelectTrigger>
            <SelectContent><SelectItem v-for="c in destinosPossiveis" :key="c.id" :value="String(c.id)">{{ c.nome }}</SelectItem></SelectContent>
          </Select>
          <p v-if="campos.conta_destino_id" class="text-xs text-destructive">{{ campos.conta_destino_id }}</p>
        </div>
        <div class="grid gap-1.5">
          <Label for="t-valor">Valor (R$)</Label>
          <Input id="t-valor" v-model="form.valor" inputmode="decimal" required placeholder="0,00" :aria-invalid="!!campos.valor" />
          <p v-if="campos.valor" class="text-xs text-destructive">{{ campos.valor }}</p>
          <p v-else-if="deixaNegativa" class="text-xs text-amber-700 dark:text-amber-400">O saldo de {{ origemEscolhida.nome }} ficará negativo.</p>
        </div>
        <div class="grid gap-1.5">
          <Label for="t-data">Data</Label>
          <Input id="t-data" v-model="form.data_transferencia" type="date" :max="hoje()" required :aria-invalid="!!campos.data_transferencia" />
          <p v-if="campos.data_transferencia" class="text-xs text-destructive">{{ campos.data_transferencia }}</p>
        </div>
        <div class="grid gap-1.5 sm:col-span-2">
          <Label for="t-doc">Nº do documento</Label>
          <Input id="t-doc" v-model="form.documento" maxlength="60" placeholder="Comprovante, TED, PIX" />
        </div>
        <div class="grid gap-1.5 sm:col-span-2">
          <Label for="t-obs">Observações</Label>
          <Textarea id="t-obs" v-model="form.observacoes" rows="2" />
        </div>
      </form>

      <DialogFooter>
        <Button variant="ghost" @click="formAberto = false">Cancelar</Button>
        <Button type="submit" form="form-transferencia" :disabled="enviando">Salvar</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>

  <!-- Diálogo: cancelar -->
  <Dialog :open="!!cancelando" @update:open="(v) => !v && (cancelando = null)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Cancelar transferência</DialogTitle>
        <DialogDescription>
          {{ moeda(cancelando?.valor) }} de {{ cancelando?.conta_origem }} para {{ cancelando?.conta_destino }} em {{ dataBr(cancelando?.data_transferencia) }}.
          O valor volta para a conta de origem, e o registro continua guardado como cancelado (use "Mostrar canceladas" para vê-lo).
        </DialogDescription>
      </DialogHeader>
      <AlertaErros :mensagens="envioCancelamento.mensagens.value" />
      <form id="form-cancelamento-transferencia" class="grid gap-1.5" @submit.prevent="confirmarCancelamento">
        <Label for="t-motivo">Motivo</Label>
        <Input id="t-motivo" v-model.trim="motivo" required maxlength="255" />
      </form>
      <DialogFooter>
        <Button variant="ghost" @click="cancelando = null">Voltar</Button>
        <Button type="submit" form="form-cancelamento-transferencia" variant="destructive" :disabled="envioCancelamento.enviando.value">Cancelar transferência</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
