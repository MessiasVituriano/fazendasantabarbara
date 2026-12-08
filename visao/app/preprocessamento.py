"""Leitura da imagem e checagem de qualidade (nitidez e exposição), sem depender do modelo."""

import io
from dataclasses import dataclass, field

import numpy as np
from PIL import Image, ImageOps, UnidentifiedImageError

from .contrato import Aviso, ErroEstimativa

LADO_MAXIMO = 1600        # px: o mesmo do envio; a placa de referência é medida nessa resolução
LADO_MINIMO = 320         # px: abaixo disso não há silhueta confiável
LADO_RECOMENDADO = 640    # px: abaixo disso, aviso de resolução baixa
NITIDEZ_MINIMA = 60.0     # variância do laplaciano (tons de cinza 0-255) numa versão de 512 px
BRILHO_MINIMO = 55.0      # média de luminância
FRACAO_ESTOURADA = 0.25   # pixels quase brancos


@dataclass
class Qualidade:
    nitidez: float
    brilho: float
    fracao_estourada: float
    avisos: list[str] = field(default_factory=list)


def carregar_imagem(conteudo: bytes) -> Image.Image:
    """RGB com a rotação EXIF aplicada e o maior lado limitado a LADO_MAXIMO."""
    try:
        imagem = Image.open(io.BytesIO(conteudo))
        imagem.load()
    except (UnidentifiedImageError, OSError) as erro:
        raise ErroEstimativa("IMAGEM_INVALIDA", "Não foi possível ler a imagem enviada.") from erro

    imagem = ImageOps.exif_transpose(imagem).convert("RGB")
    if min(imagem.size) < LADO_MINIMO:
        raise ErroEstimativa("IMAGEM_PEQUENA", "A foto tem resolução baixa demais para estimar o peso.")
    imagem.thumbnail((LADO_MAXIMO, LADO_MAXIMO))
    return imagem


def _laplaciano(cinza: np.ndarray) -> np.ndarray:
    return (
        cinza[:-2, 1:-1] + cinza[2:, 1:-1] + cinza[1:-1, :-2] + cinza[1:-1, 2:] - 4 * cinza[1:-1, 1:-1]
    )


def avaliar_qualidade(imagem: Image.Image) -> Qualidade:
    reduzida = imagem.copy()
    reduzida.thumbnail((512, 512))
    cinza = np.asarray(reduzida.convert("L"), dtype=np.float64)

    qualidade = Qualidade(
        nitidez=float(_laplaciano(cinza).var()),
        brilho=float(cinza.mean()),
        fracao_estourada=float((cinza >= 250).mean()),
    )
    if qualidade.nitidez < NITIDEZ_MINIMA:
        qualidade.avisos.append(Aviso.DESFOCADA)
    if qualidade.brilho < BRILHO_MINIMO:
        qualidade.avisos.append(Aviso.ESCURA)
    if qualidade.fracao_estourada > FRACAO_ESTOURADA:
        qualidade.avisos.append(Aviso.SUPEREXPOSTA)
    if min(imagem.size) < LADO_RECOMENDADO:
        qualidade.avisos.append(Aviso.RESOLUCAO_BAIXA)
    return qualidade
