<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Camera, ImageUp, RotateCcw, Smartphone, TriangleAlert } from '@lucide/vue'
import { Button } from '@/components/ui/button'

/**
 * Captura da foto lateral para estimar o peso: câmera ao vivo com a silhueta de guia e checagem rápida de
 * luz e nitidez antes de aceitar a foto. Sem acesso à câmera (http sem TLS, permissão negada), usa a câmera
 * do sistema pelo seletor de arquivo. A checagem aqui só orienta o operador: quem decide é o serviço de visão.
 */
const emit = defineEmits(['capturada', 'cancelar'])

const LADO_MAXIMO = 1600
const QUALIDADE_JPEG = 0.85
const BRILHO_MINIMO = 50
const NITIDEZ_MINIMA = 25

const video = ref(null)
const seletor = ref(null)
const modo = ref('iniciando') // iniciando | camera | arquivo | previa
const motivoSemCamera = ref('')
const retrato = ref(false)
const previa = ref(null) // { url, foto, metadados, avisos }
let fluxo = null

async function abrirCamera() {
  if (!navigator.mediaDevices?.getUserMedia) {
    motivoSemCamera.value = 'Este navegador não libera a câmera aqui (é preciso HTTPS). Use a câmera do celular.'
    modo.value = 'arquivo'
    return
  }
  try {
    fluxo = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' }, width: { ideal: 1920 }, height: { ideal: 1080 } }, audio: false,
    })
    modo.value = 'camera'
    await new Promise(requestAnimationFrame)
    video.value.srcObject = fluxo
    video.value.onloadedmetadata = () => { retrato.value = video.value.videoHeight > video.value.videoWidth }
  } catch {
    motivoSemCamera.value = 'Sem permissão para usar a câmera. Use a câmera do celular.'
    modo.value = 'arquivo'
  }
}
function fecharCamera() {
  fluxo?.getTracks().forEach((t) => t.stop())
  fluxo = null
}
onMounted(abrirCamera)
onBeforeUnmount(() => {
  fecharCamera()
  if (previa.value) URL.revokeObjectURL(previa.value.url)
})

/** Brilho médio e nitidez (variância do laplaciano) numa versão de 320 px em tons de cinza. */
function avaliar(origem, largura, altura) {
  const fator = 320 / Math.max(largura, altura)
  const l = Math.round(largura * fator)
  const a = Math.round(altura * fator)
  const canvas = document.createElement('canvas')
  canvas.width = l
  canvas.height = a
  const ctx = canvas.getContext('2d', { willReadFrequently: true })
  ctx.drawImage(origem, 0, 0, l, a)
  const { data } = ctx.getImageData(0, 0, l, a)
  const cinza = new Float32Array(l * a)
  let soma = 0
  for (let i = 0; i < cinza.length; i++) {
    cinza[i] = 0.299 * data[i * 4] + 0.587 * data[i * 4 + 1] + 0.114 * data[i * 4 + 2]
    soma += cinza[i]
  }
  let n = 0
  let media = 0
  let quadrados = 0
  for (let y = 1; y < a - 1; y++) {
    for (let x = 1; x < l - 1; x++) {
      const i = y * l + x
      const v = cinza[i - l] + cinza[i + l] + cinza[i - 1] + cinza[i + 1] - 4 * cinza[i]
      n++
      const delta = v - media
      media += delta / n
      quadrados += delta * (v - media)
    }
  }
  return { brilho: Math.round(soma / cinza.length), nitidez: Math.round(quadrados / Math.max(1, n - 1)) }
}

async function finalizar(origem, largura, altura, origemCaptura) {
  const fator = Math.min(1, LADO_MAXIMO / Math.max(largura, altura))
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(largura * fator)
  canvas.height = Math.round(altura * fator)
  canvas.getContext('2d').drawImage(origem, 0, 0, canvas.width, canvas.height)
  const foto = await new Promise((ok) => canvas.toBlob(ok, 'image/jpeg', QUALIDADE_JPEG))

  const { brilho, nitidez } = avaliar(canvas, canvas.width, canvas.height)
  const avisos = []
  if (brilho < BRILHO_MINIMO) avisos.push('Foto escura: procure mais luz.')
  if (nitidez < NITIDEZ_MINIMA) avisos.push('Foto tremida ou desfocada: segure firme e espere o foco.')
  if (canvas.height > canvas.width) avisos.push('Foto na vertical: o animal inteiro cabe melhor com o celular deitado.')

  previa.value = {
    url: URL.createObjectURL(foto), foto, avisos,
    metadados: {
      origem: origemCaptura, largura: canvas.width, altura: canvas.height, brilho, nitidez,
      orientacao: canvas.width >= canvas.height ? 'paisagem' : 'retrato',
    },
  }
  modo.value = 'previa'
}

function capturar() {
  const v = video.value
  if (!v?.videoWidth) return
  finalizar(v, v.videoWidth, v.videoHeight, 'camera')
}

async function arquivoEscolhido(evento) {
  const arquivo = evento.target.files?.[0]
  evento.target.value = ''
  if (!arquivo) return
  const bitmap = await createImageBitmap(arquivo, { imageOrientation: 'from-image' })
  await finalizar(bitmap, bitmap.width, bitmap.height, 'arquivo')
  bitmap.close()
}

function tirarOutra() {
  URL.revokeObjectURL(previa.value.url)
  previa.value = null
  modo.value = fluxo ? 'camera' : 'arquivo'
}

function usar() {
  emit('capturada', { foto: previa.value.foto, metadados: previa.value.metadados })
  fecharCamera()
}

const dica = computed(() => (retrato.value
  ? 'Deite o celular na horizontal para o animal caber inteiro.'
  : 'Animal inteiro, de lado, e a placa da cerca visível na foto. Câmera de frente para a cerca, na altura do meio do corpo.'))
</script>

<template>
  <div class="grid gap-3">
    <div v-if="modo === 'camera' || modo === 'iniciando'" class="relative overflow-hidden rounded-lg bg-black">
      <video ref="video" autoplay playsinline muted class="aspect-[4/3] w-full object-cover" />
      <!-- Guia de enquadramento: silhueta lateral de um bovino, com a cabeça à direita. -->
      <svg viewBox="0 0 400 300" class="pointer-events-none absolute inset-0 size-full" aria-hidden="true">
        <path d="M70 120 C70 100 90 92 120 92 L270 88 C290 86 300 80 312 70 L332 62 C342 58 352 62 356 72 L366 96 C370 106 366 114 356 116 L338 118 C330 126 322 136 318 150 L314 176 C312 186 306 192 298 194 L296 232 L284 232 L282 198 L250 198 L246 232 L234 232 L232 196 L150 196 L146 232 L134 232 L132 194 L108 192 L104 232 L92 232 L90 188 C78 182 70 168 70 150 L66 128 C60 132 54 144 52 160 L46 160 C48 140 56 124 70 120 Z"
              fill="none" stroke="white" stroke-width="2.5" stroke-dasharray="8 6" opacity="0.85" />
        <line x1="20" y1="240" x2="380" y2="240" stroke="white" stroke-width="1" opacity="0.4" />
        <!-- Onde a placa da cerca costuma aparecer: lembrete de que ela precisa estar na foto. -->
        <rect x="350" y="16" width="34" height="34" fill="none" stroke="white" stroke-width="2" stroke-dasharray="4 3" opacity="0.85" />
        <text x="367" y="62" fill="white" font-size="10" text-anchor="middle" opacity="0.85">placa</text>
      </svg>
      <p class="absolute inset-x-0 bottom-0 bg-black/60 px-3 py-2 text-center text-xs text-white">
        <Smartphone v-if="retrato" class="mr-1 inline size-3.5 rotate-90" />{{ dica }}
      </p>
    </div>

    <div v-else-if="modo === 'arquivo'" class="grid place-items-center gap-3 rounded-lg border border-dashed p-6 text-center">
      <p class="text-sm text-muted-foreground">{{ motivoSemCamera }}</p>
      <p class="text-xs text-muted-foreground">Fotografe o animal inteiro, de lado, com a placa da cerca aparecendo. Celular deitado, de frente para a cerca, na altura do meio do corpo.</p>
      <input ref="seletor" type="file" accept="image/*" capture="environment" class="hidden" @change="arquivoEscolhido">
      <Button @click="seletor.click()"><ImageUp /> Abrir câmera do celular</Button>
    </div>

    <template v-else-if="modo === 'previa'">
      <img :src="previa.url" alt="Foto capturada" class="w-full rounded-lg object-contain">
      <ul v-if="previa.avisos.length" class="grid gap-1 rounded-md bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-950 dark:text-amber-300">
        <li v-for="aviso in previa.avisos" :key="aviso" class="flex items-start gap-1.5"><TriangleAlert class="mt-0.5 size-3.5 shrink-0" /> {{ aviso }}</li>
      </ul>
    </template>

    <div class="flex flex-wrap justify-end gap-2">
      <Button variant="ghost" @click="emit('cancelar')">Cancelar</Button>
      <Button v-if="modo === 'camera'" @click="capturar"><Camera /> Capturar</Button>
      <template v-if="modo === 'previa'">
        <Button variant="outline" @click="tirarOutra"><RotateCcw /> Tirar outra</Button>
        <Button @click="usar">{{ previa.avisos.length ? 'Usar mesmo assim' : 'Usar esta foto' }}</Button>
      </template>
    </div>
  </div>
</template>
