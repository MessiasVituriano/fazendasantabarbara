<script setup>
import { ref, watch } from 'vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import http from '../../api/http'
import { useEnvio } from '../../composables/useEnvio'
import AlertaErros from '../AlertaErros.vue'

/** Exclui um lançamento (com motivo). Ele sai de listas, totais e saldos, mas continua guardado: "Mostrar excluídos" o exibe riscado. */
const aberto = defineModel('open', { type: Boolean, default: false })
const props = defineProps({ lancamento: { type: Object, default: null } })
const emit = defineEmits(['excluido'])

const { enviando, mensagens, enviar } = useEnvio()
const motivo = ref('')
const parcelasSeguintes = ref(false)

watch(aberto, (v) => {
  if (!v) return
  mensagens.value = []
  motivo.value = ''
  parcelasSeguintes.value = false
})

async function excluir() {
  try {
    const { data } = await enviar(() => http.delete(`/financeiro/lancamentos/${props.lancamento.id}`, {
      data: { motivo: motivo.value, parcelas_seguintes: parcelasSeguintes.value },
    }))
    toast.success(data.data.length > 1 ? `${data.data.length} parcelas excluídas` : 'Lançamento excluído')
    aberto.value = false
    emit('excluido')
  } catch { /* exibido no diálogo */ }
}
</script>

<template>
  <Dialog v-model:open="aberto">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Excluir lançamento</DialogTitle>
        <DialogDescription>
          <template v-if="lancamento">"{{ lancamento.descricao }}". </template>Excluídos saem da lista, dos totais e dos saldos.
          <strong v-if="lancamento?.situacao === 'PAGO'">Ele já foi {{ lancamento.tipo === 'RECEITA' ? 'recebido' : 'pago' }}: o valor sai do saldo da conta{{ lancamento.conta ? ` ${lancamento.conta}` : '' }}.</strong>
          O registro fica guardado: marque "Mostrar excluídos" para vê-lo riscado.
        </DialogDescription>
      </DialogHeader>
      <AlertaErros :mensagens="mensagens" />
      <div class="grid gap-1.5">
        <Label for="m-excl">Motivo</Label>
        <Input id="m-excl" v-model="motivo" maxlength="255" required placeholder="Ex.: lançado por engano" />
      </div>
      <label v-if="lancamento?.total_parcelas && lancamento.parcela < lancamento.total_parcelas" class="flex items-center gap-2 text-sm">
        <input v-model="parcelasSeguintes" type="checkbox" class="size-4 accent-primary" />
        Excluir também as parcelas seguintes não pagas
      </label>
      <DialogFooter>
        <Button variant="ghost" @click="aberto = false">Voltar</Button>
        <Button variant="destructive" :disabled="enviando || !motivo.trim()" @click="excluir">Excluir lançamento</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
