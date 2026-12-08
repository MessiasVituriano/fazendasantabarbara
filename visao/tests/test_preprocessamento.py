import io

import pytest
from PIL import Image

from app.contrato import Aviso, ErroEstimativa
from app.preprocessamento import avaliar_qualidade, carregar_imagem
from tests.conftest import foto_lateral


def test_foto_boa_nao_gera_avisos_e_e_reduzida():
    imagem = carregar_imagem(foto_lateral(2400, 1800))
    assert max(imagem.size) == 1024
    assert avaliar_qualidade(imagem).avisos == []


def test_foto_desfocada_e_escura_geram_avisos():
    assert Aviso.DESFOCADA in avaliar_qualidade(carregar_imagem(foto_lateral(desfocar=True))).avisos
    assert Aviso.ESCURA in avaliar_qualidade(carregar_imagem(foto_lateral(brilho=30))).avisos


def test_arquivo_que_nao_e_imagem_e_recusado():
    with pytest.raises(ErroEstimativa) as erro:
        carregar_imagem(b"nao sou uma imagem")
    assert erro.value.codigo == "IMAGEM_INVALIDA"


def test_imagem_minuscula_e_recusada():
    saida = io.BytesIO()
    Image.new("RGB", (200, 150), "gray").save(saida, format="PNG")
    with pytest.raises(ErroEstimativa) as erro:
        carregar_imagem(saida.getvalue())
    assert erro.value.codigo == "IMAGEM_PEQUENA"
