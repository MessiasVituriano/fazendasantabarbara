import math

import pytest

from app.contrato import Aviso, ErroEstimativa
from app.modelo import ModeloPeso
from app.pipeline import CONFIANCA_MAXIMA, calcular_confianca


def test_previsao_log_linear(modelo):
    peso = modelo.prever({"log_area_relativa": math.log(0.2), "idade_meses": 24.0})
    assert peso == pytest.approx(math.exp(7.0 + 0.5 * math.log(0.2) + 0.24))


def test_falta_de_idade_vira_erro_legivel(modelo):
    with pytest.raises(ErroEstimativa) as erro:
        modelo.prever({"log_area_relativa": -1.6, "idade_meses": None})
    assert erro.value.codigo == "DADOS_DO_ANIMAL_INCOMPLETOS"


def test_modelo_com_atributo_desconhecido_nao_carrega():
    with pytest.raises(ValueError, match="perimetro"):
        ModeloPeso.de_dicionario({"versao": "x", "atributos": ["perimetro"], "intercepto": 1,
                                  "coeficientes": [1], "faixa_kg": [1, 2]})


def test_confianca_limitada_e_penalizada_pelos_avisos():
    assert calcular_confianca(0.99, []) == CONFIANCA_MAXIMA
    assert calcular_confianca(0.8, [Aviso.ANGULO_OBLIQUO]) == pytest.approx(0.44)
    assert calcular_confianca(0.8, [Aviso.ANGULO_OBLIQUO]) < calcular_confianca(0.8, [Aviso.ESCURA])
