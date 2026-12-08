import io

import pytest
from PIL import Image

from app.contrato import Aviso, ErroEstimativa
from app.medidas import extrair_medidas
from app.modelo import ModeloLiteratura, atributos_disponiveis
from app.pipeline import Estimador
from app.referencia import DetectorPlaca
from tests.conftest import colar_placa, mascara_bovino

LARGURA, ALTURA = 1600, 1200
TRONCO = (300, 400, 1100, 700)  # 800 x 300 px


class SegmentadorDoTronco:
    versao = "teste"

    def segmentar(self, imagem):
        return mascara_bovino(LARGURA, ALTURA, TRONCO, pernas_altura=250)


def foto(com_placa=True) -> bytes:
    imagem = Image.effect_noise((LARGURA, ALTURA), 40).convert("RGB")
    if com_placa:
        colar_placa(imagem, 1350, 150, 100)
    saida = io.BytesIO()
    imagem.save(saida, format="PNG")
    return saida.getvalue()


def test_medidas_do_tronco_ignoram_as_pernas():
    medidas = extrair_medidas(mascara_bovino(LARGURA, ALTURA, TRONCO, pernas_altura=250))
    assert medidas.comprimento_tronco_relativo == pytest.approx(800 / 1600, rel=0.02)
    assert medidas.profundidade_relativa == pytest.approx(300 / 1600, rel=0.02)


def test_schaeffer_com_medidas_em_cm():
    peso = ModeloLiteratura().prever({"comprimento_tronco_cm": 170.0, "profundidade_cm": 75.0})
    assert peso == pytest.approx((75 * 2.5) ** 2 * (170 * 0.85) / 10838)


def test_foto_com_placa_vira_peso_pela_formula_com_confianca_no_maximo_media():
    detector = DetectorPlaca(lado_cm=20, profundidade_cm=35, fov_graus=68)
    estimador = Estimador(SegmentadorDoTronco(), ModeloLiteratura(), detector)

    resposta = estimador.estimar(foto(), {"animal": {"idade_meses": 24, "sexo": "M"}})

    imagem = Image.open(io.BytesIO(foto()))
    escala = detector.medir(imagem)
    valores = atributos_disponiveis(extrair_medidas(SegmentadorDoTronco().segmentar(imagem)), {}, escala.cm_por_px * LARGURA)
    assert resposta.peso_estimado_kg == pytest.approx(ModeloLiteratura().prever(valores), abs=0.1)
    assert resposta.versao_modelo == "literatura-schaeffer-v1"
    assert resposta.confianca <= 0.5
    assert Aviso.PLACA_PEQUENA not in resposta.avisos


def test_foto_sem_placa_falha_com_motivo():
    estimador = Estimador(SegmentadorDoTronco(), ModeloLiteratura(), DetectorPlaca(lado_cm=20, profundidade_cm=35, fov_graus=68))
    with pytest.raises(ErroEstimativa) as erro:
        estimador.estimar(foto(com_placa=False), {})
    assert erro.value.codigo == "PLACA_NAO_ENCONTRADA"
