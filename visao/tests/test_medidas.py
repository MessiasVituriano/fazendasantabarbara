import numpy as np
import pytest

from app.contrato import Aviso, ErroEstimativa
from app.medidas import extrair_medidas
from tests.conftest import mascara_elipse


def test_silhueta_lateral_bem_enquadrada_sem_avisos():
    medidas = extrair_medidas(mascara_elipse(1000, 750, (200, 250, 800, 550)))
    assert medidas.avisos == []
    assert medidas.razao_aspecto == pytest.approx(2.0, rel=0.05)
    assert medidas.comprimento_relativo == pytest.approx(0.6, rel=0.05)
    assert medidas.solidez == pytest.approx(np.pi / 4, rel=0.05)


def test_animal_encostado_na_borda_esta_cortado():
    assert Aviso.ANIMAL_CORTADO in extrair_medidas(mascara_elipse(1000, 750, (-100, 250, 600, 550))).avisos


def test_silhueta_alta_e_estreita_indica_foto_de_frente():
    assert Aviso.ANGULO_OBLIQUO in extrair_medidas(mascara_elipse(1000, 750, (400, 150, 650, 650))).avisos


def test_dois_animais_e_animal_pequeno():
    duas = mascara_elipse(1000, 750, (50, 300, 450, 500)) | mascara_elipse(1000, 750, (550, 300, 950, 500))
    assert Aviso.VARIOS_ANIMAIS in extrair_medidas(duas).avisos
    assert Aviso.ANIMAL_PEQUENO in extrair_medidas(mascara_elipse(1000, 750, (450, 350, 600, 420))).avisos


def test_sem_animal_na_mascara_e_erro():
    with pytest.raises(ErroEstimativa) as erro:
        extrair_medidas(np.zeros((750, 1000), dtype=bool))
    assert erro.value.codigo == "ANIMAL_NAO_ENCONTRADO"
