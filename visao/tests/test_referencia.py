import math

import pytest
from PIL import Image

from app.contrato import Aviso, ErroEstimativa
from app.referencia import DetectorPlaca
from tests.conftest import colar_placa


def detector(**extra):
    return DetectorPlaca(**{"lado_cm": 20.0, "profundidade_cm": 35.0, "fov_graus": 68.0, **extra})


def test_placa_da_escala_com_correcao_de_profundidade():
    imagem = colar_placa(Image.new("RGB", (1600, 1200), (120, 140, 90)), 1300, 200, 100)

    escala = detector().medir(imagem)

    distancia = (800 / math.tan(math.radians(34))) * 0.2  # foco em px x cm por px da placa
    assert escala.lado_placa_px == pytest.approx(100, abs=1)
    assert escala.distancia_placa_cm == pytest.approx(distancia, rel=0.02)
    assert escala.cm_por_px == pytest.approx(0.2 * (distancia - 35) / distancia, rel=0.02)
    assert escala.avisos == []


def test_sem_placa_na_foto_e_erro_legivel():
    with pytest.raises(ErroEstimativa) as erro:
        detector().medir(Image.new("RGB", (1600, 1200), (120, 140, 90)))
    assert erro.value.codigo == "PLACA_NAO_ENCONTRADA"


def test_placa_de_outro_id_e_ignorada_quando_o_id_e_fixado():
    imagem = colar_placa(Image.new("RGB", (1600, 1200), (120, 140, 90)), 1300, 200, 100, placa_id=3)
    with pytest.raises(ErroEstimativa):
        detector(placa_id=7).medir(imagem)


def test_placa_pequena_gera_aviso():
    imagem = colar_placa(Image.new("RGB", (1600, 1200), (120, 140, 90)), 1300, 200, 30)
    assert Aviso.PLACA_PEQUENA in detector().medir(imagem).avisos
