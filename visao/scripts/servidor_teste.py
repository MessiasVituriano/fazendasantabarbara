"""Serviço de visão em MODO FICTÍCIO rodando na máquina, para experimentar a tela sem os modelos reais.

ATENÇÃO: o peso devolvido é FICTÍCIO (ver app/ficticio.py). No servidor, o mesmo modo é ligado com VISAO_MODO=ficticio.

    cd visao
    python3 -m venv .venv && .venv/bin/pip install fastapi "uvicorn[standard]" python-multipart pillow numpy
    VISAO_TOKEN=teste-local .venv/bin/python -m scripts.servidor_teste            # porta 8931

No backend/.env: VISAO_URL=http://127.0.0.1:8931 e VISAO_TOKEN=teste-local.
"""

import os

import uvicorn

from app.config import Configuracao
from app.ficticio import criar_estimador_ficticio
from app.main import criar_app


def main() -> None:
    config = Configuracao(
        token=os.getenv("VISAO_TOKEN", "teste-local"),
        segmentador_caminho="", segmentador_classe=0, segmentador_tamanho=0, modelo_peso_caminho="",
        tamanho_maximo_bytes=12 * 1024 * 1024, log_level="INFO", modo="ficticio",
    )
    porta = int(os.getenv("VISAO_PORTA", "8931"))
    print(f"MODO FICTÍCIO: pesos inventados. Serviço em http://127.0.0.1:{porta}")
    uvicorn.run(criar_app(config, criar_estimador_ficticio()), host="127.0.0.1", port=porta, log_level="info")


if __name__ == "__main__":
    main()
