"""Serviço de visão em MODO DE TESTE, para experimentar a tela sem os modelos reais.

ATENÇÃO: o peso devolvido é FICTÍCIO. A "segmentação" só separa o que difere da cor das bordas da foto e o modelo
tem coeficientes inventados (versão "TESTE-ficticio", que aparece na tela). Serve para testar o fluxo de ponta a
ponta (captura, fila, processamento, avisos, falhas), nunca para pesar animal.

    cd visao
    python3 -m venv .venv && .venv/bin/pip install fastapi "uvicorn[standard]" python-multipart pillow numpy
    VISAO_TOKEN=teste-local .venv/bin/python -m scripts.servidor_teste            # porta 8931

No backend/.env: VISAO_URL=http://127.0.0.1:8931 e VISAO_TOKEN=teste-local.
"""

import os

import numpy as np
import uvicorn
from PIL import Image

from app.config import Configuracao
from app.main import criar_app
from app.modelo import ModeloPeso
from app.pipeline import Estimador

MODELO_FICTICIO = {
    "versao": "TESTE-ficticio",
    "atributos": ["log_area_relativa", "idade_meses", "macho"],
    "intercepto": 7.085,
    "coeficientes": [0.75, 0.012, 0.08],
    "faixa_kg": [80, 900],
    "qualidade": {"r2_validacao": 0.75},
}


class SegmentadorDeTeste:
    """Marca como 'animal' os pixels com cor bem diferente da cor típica das bordas da foto."""

    versao = "teste-contraste-borda"

    def segmentar(self, imagem: Image.Image) -> np.ndarray:
        pixels = np.asarray(imagem, dtype=np.float32)
        bordas = np.concatenate([pixels[0], pixels[-1], pixels[:, 0], pixels[:, -1]])
        fundo = np.median(bordas, axis=0)
        distancia = np.linalg.norm(pixels - fundo, axis=2)
        return distancia > max(45.0, float(np.percentile(distancia, 60)))


def main() -> None:
    config = Configuracao(
        token=os.getenv("VISAO_TOKEN", "teste-local"),
        segmentador_caminho="", segmentador_classe=0, segmentador_tamanho=0, modelo_peso_caminho="",
        tamanho_maximo_bytes=12 * 1024 * 1024, log_level="INFO",
    )
    estimador = Estimador(SegmentadorDeTeste(), ModeloPeso.de_dicionario(MODELO_FICTICIO))
    porta = int(os.getenv("VISAO_PORTA", "8931"))
    print(f"MODO DE TESTE: pesos fictícios. Serviço em http://127.0.0.1:{porta}")
    uvicorn.run(criar_app(config, estimador), host="127.0.0.1", port=porta, log_level="info")


if __name__ == "__main__":
    main()
