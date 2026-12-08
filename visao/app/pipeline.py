"""Da foto ao peso estimado: qualidade -> placa (escala) -> segmentação -> medidas -> modelo -> confiança."""

import time
from typing import Any

from .contrato import Aviso, ErroEstimativa, RespostaEstimativa
from .medidas import extrair_medidas
from .modelo import ModeloLiteratura, ModeloPeso, atributos_disponiveis
from .preprocessamento import avaliar_qualidade, carregar_imagem
from .referencia import DetectorPlaca
from .segmentacao import Segmentador

# Quanto cada limitação reduz a confiança. Enquadramento ruim pesa mais que luz ou nitidez.
PENALIDADES = {
    Aviso.ANIMAL_CORTADO: 0.55,
    Aviso.ANGULO_OBLIQUO: 0.55,
    Aviso.OCLUSAO_PARCIAL: 0.6,
    Aviso.VARIOS_ANIMAIS: 0.6,
    Aviso.FORA_DA_FAIXA_DO_MODELO: 0.5,
    Aviso.ANIMAL_PEQUENO: 0.75,
    Aviso.DESFOCADA: 0.8,
    Aviso.ESCURA: 0.85,
    Aviso.SUPEREXPOSTA: 0.85,
    Aviso.RESOLUCAO_BAIXA: 0.85,
    Aviso.PLACA_INCLINADA: 0.75,
    Aviso.PLACA_PEQUENA: 0.8,
}
# Nem o melhor modelo 2D sem largura do animal merece confiança total.
CONFIANCA_MAXIMA = 0.9


def calcular_confianca(confianca_base: float, avisos: list[str]) -> float:
    confianca = min(max(confianca_base, 0.0), CONFIANCA_MAXIMA)
    for aviso in avisos:
        confianca *= PENALIDADES.get(aviso, 0.8)
    return round(confianca, 3)


class Estimador:
    def __init__(self, segmentador: Segmentador, modelo: ModeloPeso | ModeloLiteratura, detector_placa: DetectorPlaca | None = None):
        self.segmentador = segmentador
        self.modelo = modelo
        self.detector_placa = detector_placa

    def estimar(self, conteudo: bytes, metadados: dict[str, Any]) -> RespostaEstimativa:
        inicio = time.perf_counter()

        imagem = carregar_imagem(conteudo)
        qualidade = avaliar_qualidade(imagem)
        escala = self._escala(imagem)
        medidas = extrair_medidas(self.segmentador.segmentar(imagem))

        animal = metadados.get("animal") if isinstance(metadados.get("animal"), dict) else {}
        cm_por_lado = escala.cm_por_px * max(imagem.size) if escala else None
        peso = self.modelo.prever(atributos_disponiveis(medidas, animal, cm_por_lado))

        avisos = list(dict.fromkeys(qualidade.avisos + (escala.avisos if escala else []) + medidas.avisos))
        if not self.modelo.dentro_da_faixa(peso):
            avisos.append(Aviso.FORA_DA_FAIXA_DO_MODELO)

        return RespostaEstimativa(
            peso_estimado_kg=round(peso, 1),
            confianca=calcular_confianca(self.modelo.confianca_base, avisos),
            versao_modelo=self.modelo.versao,
            avisos=avisos,
            latencia_ms=round((time.perf_counter() - inicio) * 1000),
        )

    def _escala(self, imagem):
        """Escala pela placa. Sem placa na foto, só falha se o modelo precisar de centímetros."""
        if self.detector_placa is None:
            if self.modelo.precisa_escala:
                raise ErroEstimativa("PLACA_NAO_CONFIGURADA", "O serviço de estimativa está sem a placa de referência configurada.", 503)
            return None
        try:
            return self.detector_placa.medir(imagem)
        except ErroEstimativa:
            if self.modelo.precisa_escala:
                raise
            return None
