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
    placa_lado_cm: float = 20.0
    placa_profundidade_cm: float = 35.0
    camera_fov_graus: float = 68.0
    placa_id: int | None = None
    modo: str = "real"  # "ficticio": pesos inventados, sem modelos (ver app/ficticio.py)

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
            placa_lado_cm=float(os.getenv("VISAO_PLACA_LADO_CM", "20")),
            placa_profundidade_cm=float(os.getenv("VISAO_PLACA_PROFUNDIDADE_CM", "35")),
            camera_fov_graus=float(os.getenv("VISAO_CAMERA_FOV_GRAUS", "68")),
            placa_id=int(os.environ["VISAO_PLACA_ID"]) if os.getenv("VISAO_PLACA_ID") else None,
            modo=os.getenv("VISAO_MODO", "real").strip().lower() or "real",
        )
