import io

import numpy as np
import pytest
from PIL import Image, ImageDraw, ImageFilter

from app.modelo import ModeloPeso


def foto_lateral(largura=1200, altura=900, desfocar=False, brilho=160) -> bytes:
    """Imagem sintética com textura (para ter nitidez) e uma 'silhueta' escura no meio."""
    gerador = np.random.default_rng(7)
    ruido = gerador.integers(brilho - 40, brilho + 40, size=(altura, largura, 3)).clip(0, 255).astype(np.uint8)
    imagem = Image.fromarray(ruido)
    ImageDraw.Draw(imagem).ellipse((largura * 0.2, altura * 0.35, largura * 0.8, altura * 0.75), fill=(60, 40, 30))
    if desfocar:
        imagem = imagem.filter(ImageFilter.GaussianBlur(8))
    saida = io.BytesIO()
    imagem.save(saida, format="JPEG", quality=92)
    return saida.getvalue()


def mascara_elipse(largura, altura, caixa):
    imagem = Image.new("L", (largura, altura), 0)
    ImageDraw.Draw(imagem).ellipse(caixa, fill=255)
    return np.asarray(imagem) > 0


class SegmentadorFalso:
    """Devolve uma elipse lateral (mais larga que alta) ocupando o centro da foto."""

    versao = "falso"

    def __init__(self, vazio=False):
        self.vazio = vazio

    def segmentar(self, imagem):
        largura, altura = imagem.size
        if self.vazio:
            return np.zeros((altura, largura), dtype=bool)
        return mascara_elipse(largura, altura, (largura * 0.2, altura * 0.35, largura * 0.8, altura * 0.75))


@pytest.fixture
def modelo():
    return ModeloPeso.de_dicionario({
        "versao": "lateral-teste-1",
        "atributos": ["log_area_relativa", "idade_meses"],
        "intercepto": 7.0,
        "coeficientes": [0.5, 0.01],
        "faixa_kg": [100, 900],
        "qualidade": {"r2_validacao": 0.8},
    })
