"""Configuração lida das variáveis de ambiente (ver .env.example)."""

import os
from dataclasses import dataclass


@dataclass(frozen=True)
class Configuracao:
    token: str
    segmentador_caminho: str
    segmentador_classe: int
    segmentador_tamanho: int
    modelo_peso_caminho: str
    tamanho_maximo_bytes: int
    log_level: str

    @classmethod
    def do_ambiente(cls) -> "Configuracao":
        return cls(
            token=os.getenv("VISAO_TOKEN", ""),
            segmentador_caminho=os.getenv("VISAO_SEGMENTADOR_CAMINHO", "/modelos/segmentador.onnx"),
            segmentador_classe=int(os.getenv("VISAO_SEGMENTADOR_CLASSE", "10")),
            segmentador_tamanho=int(os.getenv("VISAO_SEGMENTADOR_TAMANHO", "520")),
            modelo_peso_caminho=os.getenv("VISAO_MODELO_PESO_CAMINHO", "/modelos/modelo_peso.json"),
            tamanho_maximo_bytes=int(float(os.getenv("VISAO_TAMANHO_MAXIMO_MB", "12")) * 1024 * 1024),
            log_level=os.getenv("VISAO_LOG_LEVEL", "INFO"),
        )
