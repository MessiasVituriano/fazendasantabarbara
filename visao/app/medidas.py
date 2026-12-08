"""Medidas da silhueta lateral a partir da máscara, e avisos de enquadramento.

As medidas são relativas ao maior lado da foto. Viram centímetros com a escala da placa de referência
(referencia.py); sem placa, só valem para fotos tiradas na mesma distância em que o modelo foi calibrado.
"""

from collections import deque
from dataclasses import dataclass, field

import numpy as np
from PIL import Image

from .contrato import Aviso, ErroEstimativa

LADO_ANALISE = 256               # px: componentes conexos numa versão reduzida da máscara
AREA_MINIMA_ENCONTRADO = 0.005   # fração da imagem: abaixo disso não há animal
AREA_MINIMA_RECOMENDADA = 0.05   # fração da imagem: abaixo disso o animal está longe demais
RAZAO_MINIMA_LATERAL = 1.15      # comprimento / altura: de frente ou de traseira a silhueta fica "quadrada"
SOLIDEZ_MINIMA = 0.40            # área / caixa: silhueta recortada por cerca, pessoa, outro animal
SEGUNDO_COMPONENTE_MAXIMO = 0.35 # outro componente com 35% da área do principal: mais de um animal
LINHA_DO_TRONCO = 0.5            # linha da silhueta com ao menos metade da maior largura: tronco (não pernas)


@dataclass
class Medidas:
    area_relativa: float         # pixels do animal / (maior lado)^2
    comprimento_relativo: float  # largura da silhueta / maior lado
    altura_relativa: float       # altura da silhueta / maior lado
    razao_aspecto: float         # comprimento / altura
    solidez: float               # área / área da caixa envolvente
    fracao_da_imagem: float      # pixels do animal / pixels da imagem
    comprimento_tronco_relativo: float  # largura mediana das linhas do tronco / maior lado (sem pernas; cabeça em parte)
    profundidade_relativa: float        # altura da faixa do tronco (dorso à barriga) / maior lado
    avisos: list[str] = field(default_factory=list)


def _componentes(mascara: np.ndarray) -> list[np.ndarray]:
    """Componentes conexos (vizinhança 4), do maior para o menor, como máscaras booleanas."""
    rotulos = np.zeros(mascara.shape, dtype=np.int32)
    tamanhos: list[int] = []
    altura, largura = mascara.shape
    for y0, x0 in zip(*np.nonzero(mascara)):
        if rotulos[y0, x0]:
            continue
        rotulo = len(tamanhos) + 1
        rotulos[y0, x0] = rotulo
        fila, tamanho = deque([(y0, x0)]), 0
        while fila:
            y, x = fila.popleft()
            tamanho += 1
            for vy, vx in ((y - 1, x), (y + 1, x), (y, x - 1), (y, x + 1)):
                if 0 <= vy < altura and 0 <= vx < largura and mascara[vy, vx] and not rotulos[vy, vx]:
                    rotulos[vy, vx] = rotulo
                    fila.append((vy, vx))
        tamanhos.append(tamanho)
    ordem = np.argsort(tamanhos)[::-1]
    return [rotulos == (indice + 1) for indice in ordem]


def extrair_medidas(mascara: np.ndarray) -> Medidas:
    altura_img, largura_img = mascara.shape
    fator = min(1.0, LADO_ANALISE / max(altura_img, largura_img))
    if fator < 1.0:
        tamanho = (max(1, round(largura_img * fator)), max(1, round(altura_img * fator)))
        mascara = np.asarray(Image.fromarray(mascara.astype(np.uint8) * 255).resize(tamanho, Image.NEAREST)) > 0

    altura_img, largura_img = mascara.shape
    total = altura_img * largura_img
    componentes = _componentes(mascara)
    if not componentes or componentes[0].sum() / total < AREA_MINIMA_ENCONTRADO:
        raise ErroEstimativa(
            "ANIMAL_NAO_ENCONTRADO",
            "Nenhum bovino encontrado na foto. Fotografe o animal inteiro, de lado.",
        )

    principal = componentes[0]
    linhas, colunas = np.nonzero(principal)
    topo, base = linhas.min(), linhas.max()
    esquerda, direita = colunas.min(), colunas.max()
    largura_sil, altura_sil = direita - esquerda + 1, base - topo + 1
    area = int(principal.sum())
    lado = max(altura_img, largura_img)

    # Tronco: linhas largas da silhueta. Nas pernas a linha tem poucos pixels (contagem, não extensão:
    # o vão entre as pernas dianteiras e traseiras não conta).
    largura_por_linha = principal.sum(axis=1)
    linhas_tronco = np.nonzero(largura_por_linha >= LINHA_DO_TRONCO * largura_por_linha.max())[0]

    medidas = Medidas(
        area_relativa=area / lado**2,
        comprimento_relativo=largura_sil / lado,
        altura_relativa=altura_sil / lado,
        razao_aspecto=largura_sil / altura_sil,
        solidez=area / (largura_sil * altura_sil),
        fracao_da_imagem=area / total,
        comprimento_tronco_relativo=float(np.median(largura_por_linha[linhas_tronco])) / lado,
        profundidade_relativa=(linhas_tronco.max() - linhas_tronco.min() + 1) / lado,
    )

    if esquerda == 0 or direita == largura_img - 1 or topo == 0:
        medidas.avisos.append(Aviso.ANIMAL_CORTADO)
    if medidas.fracao_da_imagem < AREA_MINIMA_RECOMENDADA:
        medidas.avisos.append(Aviso.ANIMAL_PEQUENO)
    if medidas.razao_aspecto < RAZAO_MINIMA_LATERAL:
        medidas.avisos.append(Aviso.ANGULO_OBLIQUO)
    if medidas.solidez < SOLIDEZ_MINIMA:
        medidas.avisos.append(Aviso.OCLUSAO_PARCIAL)
    if len(componentes) > 1 and componentes[1].sum() >= SEGUNDO_COMPONENTE_MAXIMO * area:
        medidas.avisos.append(Aviso.VARIOS_ANIMAIS)
    return medidas
