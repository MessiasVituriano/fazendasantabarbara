"""Modo FICTÍCIO (VISAO_MODO=ficticio): estima sem os modelos reais, para usar a tela de ponta a ponta.

ATENÇÃO: o peso devolvido NÃO tem relação com o peso real do animal. A "segmentação" só separa o que difere da cor
das bordas da foto e o modelo tem coeficientes inventados. A versão começa com "TESTE", e é por ela que o backend
e a tela marcam a estimativa como fictícia. Serve para testar o fluxo (captura, fila, processamento, avisos,
falhas), nunca para pesar animal.
"""

import numpy as np
from PIL import Image

from .modelo import ModeloPeso
from .pipeline import Estimador

VERSAO_FICTICIA = "TESTE-ficticio"

MODELO_FICTICIO = {
    "versao": VERSAO_FICTICIA,
    "atributos": ["log_area_relativa", "idade_meses", "macho"],
    "intercepto": 7.085,
    "coeficientes": [0.75, 0.012, 0.08],
    "faixa_kg": [80, 900],
    "qualidade": {"r2_validacao": 0.75},
}


class SegmentadorDeTeste:
    """Marca como 'animal' os pixels com cor bem diferente da cor típica das bordas da foto."""

    versao = "teste-contraste-borda"

    def segmentar(self, imagem: Image.Image) -> np.ndarray:
        pixels = np.asarray(imagem, dtype=np.float32)
        bordas = np.concatenate([pixels[0], pixels[-1], pixels[:, 0], pixels[:, -1]])
        fundo = np.median(bordas, axis=0)
        distancia = np.linalg.norm(pixels - fundo, axis=2)
        return distancia > max(45.0, float(np.percentile(distancia, 60)))


def criar_estimador_ficticio() -> Estimador:
    return Estimador(SegmentadorDeTeste(), ModeloPeso.de_dicionario(MODELO_FICTICIO))
