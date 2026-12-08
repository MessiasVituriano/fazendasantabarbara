import json

from fastapi.testclient import TestClient

from app.config import Configuracao
from app.main import carregar_estimador, criar_app, criar_app_do_ambiente
from tests.conftest import foto_lateral


def _config(modo: str) -> Configuracao:
    return Configuracao(
        token="segredo", segmentador_caminho="/nao/existe.onnx", segmentador_classe=10, segmentador_tamanho=520,
        modelo_peso_caminho="/nao/existe.json", tamanho_maximo_bytes=5 * 1024 * 1024, log_level="INFO", modo=modo,
    )


def test_modo_ficticio_estima_sem_nenhum_modelo_instalado(monkeypatch):
    monkeypatch.setenv("VISAO_MODO", "ficticio")
    monkeypatch.setenv("VISAO_TOKEN", "segredo")
    monkeypatch.setenv("VISAO_SEGMENTADOR_CAMINHO", "/nao/existe.onnx")
    cliente = TestClient(criar_app_do_ambiente())

    assert cliente.get("/saude").json() == {"pronto": True, "versao_modelo": "TESTE-ficticio", "motivo": None}
    resposta = cliente.post(
        "/v1/estimativas",
        files={"imagem": ("foto.jpg", foto_lateral(), "image/jpeg")},
        data={"metadados": json.dumps({"animal": {"idade_meses": 20, "sexo": "M"}})},
        headers={"Authorization": "Bearer segredo"},
    )

    assert resposta.status_code == 200, resposta.text
    corpo = resposta.json()
    assert corpo["versao_modelo"].startswith("TESTE")
    assert 80 <= corpo["peso_estimado_kg"] <= 900


def test_modo_real_continua_exigindo_os_modelos():
    estimador, motivo = carregar_estimador(_config("real"))
    assert estimador is None and motivo


def test_modo_desconhecido_nao_sobe_estimador_e_explica_na_saude():
    estimador, motivo = carregar_estimador(_config("fictico"))
    assert estimador is None
    saude = TestClient(criar_app(_config("fictico"), estimador, motivo)).get("/saude").json()
    assert saude["pronto"] is False and "VISAO_MODO" in saude["motivo"]
