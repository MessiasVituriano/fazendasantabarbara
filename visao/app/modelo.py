"""Modelos de peso a partir das medidas da silhueta e dos dados do animal.

ModeloLiteratura (padrão, sem calibração): fórmula de Schaeffer, com comprimento do corpo e perímetro torácico
aproximados pela silhueta em centímetros (exige a placa de referência). Confiança limitada: as aproximações e a falta
da largura do animal numa foto 2D deixam o erro na casa de 15 a 25%.

ModeloPeso (calibrado): regressão log-linear gerada por scripts/treinar_modelo.py a partir de fotos com pesagem de
balança no mesmo dia, revisadas antes (sem treino automático em produção). Formato do JSON:

    {
      "versao": "lateral-loglinear-2026.12",
      "atributos": ["log_comprimento_tronco_cm", "log_profundidade_cm", "idade_meses", "macho"],
      "intercepto": -4.2,
      "coeficientes": [1.1, 1.6, 0.002, 0.04],
      "faixa_kg": [120, 800],
      "qualidade": {"amostras": 240, "r2_validacao": 0.82, "erro_percentual_medio": 8.7}
    }

peso_kg = exp(intercepto + soma(coeficiente * atributo))
"""

import json
import math
from dataclasses import dataclass
from typing import Any

from .contrato import ErroEstimativa
from .medidas import Medidas

MENSAGEM_SEM_PLACA = "A placa de referência não aparece inteira na foto. Fotografe com a placa da cerca visível."


ATRIBUTOS = (
    "log_area_relativa", "log_comprimento_relativo", "log_altura_relativa",
    "razao_aspecto", "solidez", "idade_meses", "macho",
    "comprimento_tronco_cm", "profundidade_cm", "log_comprimento_tronco_cm", "log_profundidade_cm",
)


def atributos_disponiveis(medidas: Medidas, animal: dict[str, Any], cm_por_lado: float | None = None) -> dict[str, float | None]:
    """cm_por_lado: centímetros que o maior lado da foto cobre no plano do animal (None sem placa de referência)."""
    idade = animal.get("idade_meses")
    sexo = animal.get("sexo")
    comprimento_cm = medidas.comprimento_tronco_relativo * cm_por_lado if cm_por_lado else None
    profundidade_cm = medidas.profundidade_relativa * cm_por_lado if cm_por_lado else None
    return {
        "comprimento_tronco_cm": comprimento_cm,
        "profundidade_cm": profundidade_cm,
        "log_comprimento_tronco_cm": math.log(comprimento_cm) if comprimento_cm else None,
        "log_profundidade_cm": math.log(profundidade_cm) if profundidade_cm else None,
        "log_area_relativa": math.log(medidas.area_relativa),
        "log_comprimento_relativo": math.log(medidas.comprimento_relativo),
        "log_altura_relativa": math.log(medidas.altura_relativa),
        "razao_aspecto": medidas.razao_aspecto,
        "solidez": medidas.solidez,
        "idade_meses": float(idade) if isinstance(idade, (int, float)) else None,
        "macho": None if sexo not in ("M", "F") else float(sexo == "M"),
    }


@dataclass(frozen=True)
class ModeloPeso:
    versao: str
    atributos: tuple[str, ...]
    intercepto: float
    coeficientes: tuple[float, ...]
    faixa_kg: tuple[float, float]
    confianca_base: float  # r2 da validação cruzada

    @property
    def precisa_escala(self) -> bool:
        return any(nome.endswith("_cm") for nome in self.atributos)

    @classmethod
    def carregar(cls, caminho: str) -> "ModeloPeso":
        with open(caminho, encoding="utf-8") as arquivo:
            dados = json.load(arquivo)
        return cls.de_dicionario(dados)

    @classmethod
    def de_dicionario(cls, dados: dict[str, Any]) -> "ModeloPeso":
        atributos = tuple(dados["atributos"])
        coeficientes = tuple(float(c) for c in dados["coeficientes"])
        if len(atributos) != len(coeficientes):
            raise ValueError("O modelo precisa de um coeficiente por atributo.")
        desconhecidos = set(atributos) - set(ATRIBUTOS)
        if desconhecidos:
            raise ValueError(f"Atributos desconhecidos no modelo: {', '.join(sorted(desconhecidos))}")
        minimo, maximo = dados["faixa_kg"]
        return cls(
            versao=str(dados["versao"]),
            atributos=atributos,
            intercepto=float(dados["intercepto"]),
            coeficientes=coeficientes,
            faixa_kg=(float(minimo), float(maximo)),
            confianca_base=float(dados.get("qualidade", {}).get("r2_validacao", 0.0)),
        )

    def prever(self, valores: dict[str, float | None]) -> float:
        soma = self.intercepto
        for nome, coeficiente in zip(self.atributos, self.coeficientes):
            valor = valores[nome]
            if valor is None:
                if nome.endswith("_cm"):
                    raise ErroEstimativa("PLACA_NAO_ENCONTRADA", MENSAGEM_SEM_PLACA)
                raise ErroEstimativa(
                    "DADOS_DO_ANIMAL_INCOMPLETOS",
                    "Faltam dados do animal (idade ou sexo) para estimar o peso.",
                )
            soma += coeficiente * valor
        return math.exp(soma)

    def dentro_da_faixa(self, peso_kg: float) -> bool:
        return self.faixa_kg[0] <= peso_kg <= self.faixa_kg[1]


@dataclass(frozen=True)
class ModeloLiteratura:
    """Fórmula de Schaeffer: peso (kg) = perímetro torácico² (cm) x comprimento do corpo (cm) / 10.838.

    Numa foto lateral não se vê o perímetro: ele é aproximado pela profundidade do tronco (dorso à barriga) vezes
    FATOR_PERIMETRO, e o comprimento escápulo-isquial pela largura mediana do tronco na silhueta vezes
    FATOR_COMPRIMENTO. São médias de bovinos adultos: o modelo calibrado da fazenda deve substituí-lo.
    """

    versao: str = "literatura-schaeffer-v1"
    fator_perimetro: float = 2.5
    fator_comprimento: float = 0.85
    divisor: float = 10838.0
    faixa_kg: tuple[float, float] = (40.0, 1100.0)
    confianca_base: float = 0.5  # no máximo "média": não há calibração com balança
    precisa_escala: bool = True

    def prever(self, valores: dict[str, float | None]) -> float:
        comprimento, profundidade = valores["comprimento_tronco_cm"], valores["profundidade_cm"]
        if not comprimento or not profundidade:
            raise ErroEstimativa("PLACA_NAO_ENCONTRADA", MENSAGEM_SEM_PLACA)
        perimetro = profundidade * self.fator_perimetro
        return perimetro**2 * (comprimento * self.fator_comprimento) / self.divisor

    def dentro_da_faixa(self, peso_kg: float) -> bool:
        return self.faixa_kg[0] <= peso_kg <= self.faixa_kg[1]


def carregar_modelo(caminho: str) -> "ModeloPeso | ModeloLiteratura":
    """O modelo calibrado, se o arquivo existir; senão, a fórmula da literatura (a versão mostra qual foi usado)."""
    try:
        return ModeloPeso.carregar(caminho)
    except FileNotFoundError:
        return ModeloLiteratura()
