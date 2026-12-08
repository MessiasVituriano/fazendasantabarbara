"""Contrato com a API Laravel (app/Services/ClienteVisao.php).

POST /v1/estimativas (multipart: imagem, metadados JSON; cabeçalho X-Captura-Id)
  200 RespostaEstimativa
  422 RespostaErro  -> foto sem condição de estimar: o Laravel marca FALHOU na hora, sem nova tentativa
  503 RespostaErro  -> serviço sem modelo instalado: o Laravel tenta de novo mais tarde
"""

from pydantic import BaseModel, Field


class Aviso:
    """Limitações da foto. Os mesmos códigos estão em App\\Enums\\AvisoEstimativaPeso (com o texto para o usuário)."""

    DESFOCADA = "DESFOCADA"
    ESCURA = "ESCURA"
    SUPEREXPOSTA = "SUPEREXPOSTA"
    RESOLUCAO_BAIXA = "RESOLUCAO_BAIXA"
    ANIMAL_CORTADO = "ANIMAL_CORTADO"
    ANIMAL_PEQUENO = "ANIMAL_PEQUENO"
    ANGULO_OBLIQUO = "ANGULO_OBLIQUO"
    OCLUSAO_PARCIAL = "OCLUSAO_PARCIAL"
    VARIOS_ANIMAIS = "VARIOS_ANIMAIS"
    FORA_DA_FAIXA_DO_MODELO = "FORA_DA_FAIXA_DO_MODELO"
    PLACA_PEQUENA = "PLACA_PEQUENA"
    PLACA_INCLINADA = "PLACA_INCLINADA"


class RespostaEstimativa(BaseModel):
    peso_estimado_kg: float = Field(gt=0)
    confianca: float = Field(ge=0, le=1)
    versao_modelo: str
    avisos: list[str]
    latencia_ms: int = 0


class RespostaErro(BaseModel):
    codigo: str
    mensagem: str


class ErroEstimativa(Exception):
    """Falha com mensagem legível para o usuário. status 422: a foto não serve; 503: serviço não está pronto."""

    def __init__(self, codigo: str, mensagem: str, status: int = 422):
        super().__init__(mensagem)
        self.codigo = codigo
        self.mensagem = mensagem
        self.status = status
