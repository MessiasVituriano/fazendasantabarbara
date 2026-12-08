import json

import pytest
from fastapi.testclient import TestClient

from app.config import Configuracao
from app.main import criar_app
from app.pipeline import Estimador
from tests.conftest import SegmentadorFalso, foto_lateral

CONFIG = Configuracao(token="segredo", segmentador_caminho="", segmentador_classe=10, segmentador_tamanho=520,
                      modelo_peso_caminho="", tamanho_maximo_bytes=2 * 1024 * 1024, log_level="INFO")
AUTORIZADO = {"Authorization": "Bearer segredo", "X-Captura-Id": "4b1d3c1e-0000-4000-8000-000000000001"}
METADADOS = json.dumps({"animal": {"idade_meses": 20, "sexo": "M", "categoria": "GARROTE"}})


def cliente(modelo, segmentador=None):
    return TestClient(criar_app(CONFIG, Estimador(segmentador or SegmentadorFalso(), modelo)))


def enviar(cli, conteudo=None, cabecalhos=AUTORIZADO):
    return cli.post("/v1/estimativas", headers=cabecalhos,
                    files={"imagem": ("lateral.jpg", conteudo or foto_lateral(), "image/jpeg")},
                    data={"metadados": METADADOS})


def test_estimativa_segue_o_contrato(modelo):
    resposta = enviar(cliente(modelo))
    assert resposta.status_code == 200
    corpo = resposta.json()
    assert set(corpo) == {"peso_estimado_kg", "confianca", "versao_modelo", "avisos", "latencia_ms"}
    assert corpo["peso_estimado_kg"] > 0
    assert 0 <= corpo["confianca"] <= 1
    assert corpo["versao_modelo"] == "lateral-teste-1"
    assert corpo["avisos"] == []


def test_sem_token_e_recusado(modelo):
    assert enviar(cliente(modelo), cabecalhos={}).status_code == 401


def test_foto_sem_bovino_responde_422_com_mensagem(modelo):
    resposta = enviar(cliente(modelo, SegmentadorFalso(vazio=True)))
    assert resposta.status_code == 422
    assert resposta.json()["codigo"] == "ANIMAL_NAO_ENCONTRADO"


def test_arquivo_grande_demais_responde_422(modelo):
    resposta = enviar(cliente(modelo), conteudo=b"x" * (2 * 1024 * 1024 + 10))
    assert resposta.json()["codigo"] == "IMAGEM_GRANDE"


def test_erro_inesperado_responde_500_e_o_servico_continua(modelo):
    class Quebrado:
        versao = "quebrado"

        def segmentar(self, imagem):
            raise RuntimeError("falha interna")

    cli = cliente(modelo, Quebrado())
    assert enviar(cli).status_code == 500
    assert cli.get("/saude").status_code == 200


def test_sem_modelo_instalado_responde_503_e_saude_explica():
    cli = TestClient(criar_app(CONFIG, None, "modelo_peso.json não encontrado"))
    assert enviar(cli).json() == {"codigo": "MODELO_INDISPONIVEL",
                                  "mensagem": "O modelo de estimativa ainda não foi instalado no servidor."}
    assert enviar(cli).status_code == 503
    assert cli.get("/saude").json() == {"pronto": False, "versao_modelo": None, "motivo": "modelo_peso.json não encontrado"}
