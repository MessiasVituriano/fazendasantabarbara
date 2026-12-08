"""API HTTP do serviço de visão. Rodar: uvicorn app.main:criar_app_do_ambiente --factory --host 0.0.0.0 --port 8080"""

import hmac
import json
import logging
import time
from typing import Annotated

from fastapi import FastAPI, File, Form, Header, UploadFile
from fastapi.responses import JSONResponse

from .config import Configuracao
from .contrato import ErroEstimativa, RespostaErro, RespostaEstimativa
from .ficticio import criar_estimador_ficticio
from .modelo import carregar_modelo
from .pipeline import Estimador
from .referencia import DetectorPlaca
from .segmentacao import SegmentadorOnnx

log = logging.getLogger("visao")


def carregar_estimador(config: Configuracao) -> tuple[Estimador | None, str | None]:
    """Carrega segmentador, placa e modelo de peso. Sem segmentador o serviço sobe, responde 503 e /saude diz o que falta.

    Sem modelo_peso.json calibrado, usa a fórmula da literatura (Schaeffer), que precisa da placa de referência.
    No modo fictício (VISAO_MODO=ficticio) não carrega nada: devolve o estimador de pesos inventados.
    """
    if config.modo == "ficticio":
        log.warning("modo_ficticio_ativo: os pesos devolvidos são INVENTADOS e não servem para pesar animal")
        return criar_estimador_ficticio(), None
    if config.modo != "real":
        log.error("modo_desconhecido modo=%s", config.modo)
        return None, f"VISAO_MODO desconhecido: {config.modo!r} (use real ou ficticio)."
    try:
        segmentador = SegmentadorOnnx(config.segmentador_caminho, config.segmentador_classe, config.segmentador_tamanho)
        modelo = carregar_modelo(config.modelo_peso_caminho)
        detector = DetectorPlaca(config.placa_lado_cm, config.placa_profundidade_cm, config.camera_fov_graus, config.placa_id)
    except Exception as erro:  # arquivo ausente ou inválido: o serviço continua de pé
        log.error("modelos_indisponiveis erro=%s", erro)
        return None, str(erro)
    log.info("modelos_carregados versao_modelo=%s placa_lado_cm=%s profundidade_cm=%s",
             modelo.versao, config.placa_lado_cm, config.placa_profundidade_cm)
    return Estimador(segmentador, modelo, detector), None


def _erro(status: int, codigo: str, mensagem: str) -> JSONResponse:
    return JSONResponse(status_code=status, content=RespostaErro(codigo=codigo, mensagem=mensagem).model_dump())


def criar_app(config: Configuracao, estimador: Estimador | None = None, motivo_indisponivel: str | None = None) -> FastAPI:
    app = FastAPI(title="Visão — estimativa de peso por foto lateral", docs_url=None, redoc_url=None)

    @app.get("/saude")
    def saude() -> dict:
        return {
            "pronto": estimador is not None,
            "versao_modelo": estimador.modelo.versao if estimador else None,
            "motivo": None if estimador else (motivo_indisponivel or "Modelos não carregados."),
        }

    # Endpoint síncrono de propósito: o FastAPI o executa num thread pool, sem travar o loop com a inferência.
    @app.post("/v1/estimativas", response_model=RespostaEstimativa, responses={422: {"model": RespostaErro}, 503: {"model": RespostaErro}})
    def estimar(
        imagem: Annotated[UploadFile, File()],
        metadados: Annotated[str, Form()] = "{}",
        authorization: Annotated[str, Header()] = "",
        x_captura_id: Annotated[str, Header()] = "",
    ):
        if config.token and not hmac.compare_digest(authorization, f"Bearer {config.token}"):
            return _erro(401, "NAO_AUTORIZADO", "Token do serviço de visão inválido.")

        inicio = time.perf_counter()
        captura_id = x_captura_id[:64]
        try:
            if estimador is None:
                raise ErroEstimativa("MODELO_INDISPONIVEL", "O modelo de estimativa ainda não foi instalado no servidor.", 503)
            conteudo = imagem.file.read(config.tamanho_maximo_bytes + 1)
            if len(conteudo) > config.tamanho_maximo_bytes:
                raise ErroEstimativa("IMAGEM_GRANDE", "A foto é maior que o tamanho aceito pelo serviço.")
            try:
                dados = json.loads(metadados or "{}")
            except json.JSONDecodeError:
                dados = {}
            resposta = estimador.estimar(conteudo, dados if isinstance(dados, dict) else {})
        except ErroEstimativa as erro:
            log.warning("estimativa_recusada captura_id=%s codigo=%s status=%s latencia_ms=%s",
                        captura_id, erro.codigo, erro.status, round((time.perf_counter() - inicio) * 1000))
            return _erro(erro.status, erro.codigo, erro.mensagem)
        except Exception:
            # Falha inesperada: registra e responde 500 (o Laravel tenta de novo); o worker continua de pé.
            log.exception("estimativa_erro_interno captura_id=%s", captura_id)
            return _erro(500, "ERRO_INTERNO", "Erro inesperado no serviço de estimativa.")

        log.info("estimativa_concluida captura_id=%s versao_modelo=%s latencia_ms=%s avisos=%s",
                 captura_id, resposta.versao_modelo, resposta.latencia_ms, ",".join(resposta.avisos) or "-")
        return resposta

    return app


def criar_app_do_ambiente() -> FastAPI:
    """Fábrica usada pelo uvicorn (--factory): lê o ambiente e carrega os modelos uma vez, na subida."""
    config = Configuracao.do_ambiente()
    logging.basicConfig(level=config.log_level, format="%(asctime)s %(levelname)s %(name)s %(message)s")
    estimador, motivo = carregar_estimador(config)
    return criar_app(config, estimador, motivo)
