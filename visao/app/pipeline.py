"""Da foto ao peso estimado: qualidade -> segmentação -> medidas -> modelo -> confiança."""

import time
from typing import Any

from .contrato import Aviso, RespostaEstimativa
from .medidas import extrair_medidas
from .modelo import ModeloPeso, atributos_disponiveis
from .preprocessamento import avaliar_qualidade, carregar_imagem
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
}
# Nem o melhor modelo 2D sem largura do animal merece confiança total.
CONFIANCA_MAXIMA = 0.9


def calcular_confianca(r2_validacao: float, avisos: list[str]) -> float:
    confianca = min(max(r2_validacao, 0.0), CONFIANCA_MAXIMA)
    for aviso in avisos:
        confianca *= PENALIDADES.get(aviso, 0.8)
    return round(confianca, 3)


class Estimador:
    def __init__(self, segmentador: Segmentador, modelo: ModeloPeso):
        self.segmentador = segmentador
        self.modelo = modelo

    def estimar(self, conteudo: bytes, metadados: dict[str, Any]) -> RespostaEstimativa:
        inicio = time.perf_counter()

        imagem = carregar_imagem(conteudo)
        qualidade = avaliar_qualidade(imagem)
        medidas = extrair_medidas(self.segmentador.segmentar(imagem))

        animal = metadados.get("animal") if isinstance(metadados.get("animal"), dict) else {}
        peso = self.modelo.prever(atributos_disponiveis(medidas, animal))

        avisos = list(dict.fromkeys(qualidade.avisos + medidas.avisos))
        if not self.modelo.dentro_da_faixa(peso):
            avisos.append(Aviso.FORA_DA_FAIXA_DO_MODELO)

        return RespostaEstimativa(
            peso_estimado_kg=round(peso, 1),
            confianca=calcular_confianca(self.modelo.r2_validacao, avisos),
            versao_modelo=self.modelo.versao,
            avisos=avisos,
            latencia_ms=round((time.perf_counter() - inicio) * 1000),
        )
