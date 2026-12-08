"""Placa de referência na cerca: dá escala à foto (pixels -> centímetros).

A placa é um marcador ArUco (dicionário 4x4_50) impresso com o lado do quadrado preto conhecido
(scripts/gerar_placa.py) e fixado na cerca do fundo do corredor, de frente para a câmera.

Correção de profundidade: a placa fica na cerca e o animal passa à frente dela, mais perto da câmera, e por isso
parece maior na foto. A distância até a placa sai do tamanho dela em pixels e do campo de visão da câmera do celular;
a escala no plano do animal é a da placa vezes (D - profundidade) / D.
"""

import math
from dataclasses import dataclass, field

import numpy as np
from PIL import Image

from .contrato import Aviso, ErroEstimativa

LADO_MINIMO_RECOMENDADO_PX = 40   # abaixo disso, 1 px de erro na borda já pesa no resultado
DISTORCAO_MAXIMA = 0.12           # diferença relativa entre os lados do quadrado na foto (placa vista de lado)


@dataclass
class Escala:
    cm_por_px: float             # no plano do animal, já com a correção de profundidade
    distancia_placa_cm: float    # estimada
    lado_placa_px: float
    avisos: list[str] = field(default_factory=list)


class DetectorPlaca:
    def __init__(self, lado_cm: float, profundidade_cm: float, fov_graus: float, placa_id: int | None = None):
        import cv2  # importado aqui: só o serviço com placa precisa do OpenCV

        self._cv2 = cv2
        parametros = cv2.aruco.DetectorParameters()
        parametros.cornerRefinementMethod = cv2.aruco.CORNER_REFINE_SUBPIX
        self._detector = cv2.aruco.ArucoDetector(cv2.aruco.getPredefinedDictionary(cv2.aruco.DICT_4X4_50), parametros)
        self.lado_cm = lado_cm
        self.profundidade_cm = profundidade_cm
        self.fov_graus = fov_graus
        self.placa_id = placa_id

    def medir(self, imagem: Image.Image) -> Escala:
        cinza = np.asarray(imagem.convert("L"))
        cantos, ids, _ = self._detector.detectMarkers(cinza)
        candidatos = [] if ids is None else [
            c[0] for c, i in zip(cantos, ids.ravel()) if self.placa_id is None or int(i) == self.placa_id
        ]
        if not candidatos:
            raise ErroEstimativa(
                "PLACA_NAO_ENCONTRADA",
                "A placa de referência não aparece inteira na foto. Fotografe com a placa da cerca visível.",
            )

        # Mais de uma placa: a maior (mais nítida e mais perto do plano do animal).
        quadrado = max(candidatos, key=lambda c: abs(self._cv2.contourArea(c.astype(np.float32))))
        lados = [float(np.linalg.norm(quadrado[i] - quadrado[(i + 1) % 4])) for i in range(4)]
        lado_px = float(np.mean(lados))

        avisos = []
        if lado_px < LADO_MINIMO_RECOMENDADO_PX:
            avisos.append(Aviso.PLACA_PEQUENA)
        if (max(lados) - min(lados)) / lado_px > DISTORCAO_MAXIMA:
            avisos.append(Aviso.PLACA_INCLINADA)

        cm_por_px_placa = self.lado_cm / lado_px
        foco_px = (max(imagem.size) / 2) / math.tan(math.radians(self.fov_graus) / 2)
        distancia_cm = foco_px * cm_por_px_placa
        # Animal à frente da placa (mais perto da câmera): cada pixel cobre menos centímetros no plano dele.
        fator = max(0.5, (distancia_cm - self.profundidade_cm) / distancia_cm)

        return Escala(cm_por_px=cm_por_px_placa * fator, distancia_placa_cm=distancia_cm, lado_placa_px=lado_px, avisos=avisos)
