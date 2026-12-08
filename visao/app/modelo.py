"""Modelo de peso: regressão log-linear sobre as medidas da silhueta e dados do animal.

O arquivo JSON é gerado por scripts/treinar_modelo.py a partir de fotos com pesagem de balança no mesmo dia,
revisadas antes (sem treino automático em produção). Formato:

    {
      "versao": "lateral-loglinear-2026.12",
      "atributos": ["log_area_relativa", "log_comprimento_relativo", "idade_meses", "macho"],
      "intercepto": 6.1,
      "coeficientes": [0.9, 0.4, 0.004, 0.05],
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


ATRIBUTOS = (
    "log_area_relativa", "log_comprimento_relativo", "log_altura_relativa",
    "razao_aspecto", "solidez", "idade_meses", "macho",
)


def atributos_disponiveis(medidas: Medidas, animal: dict[str, Any]) -> dict[str, float | None]:
    idade = animal.get("idade_meses")
    sexo = animal.get("sexo")
    return {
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
    r2_validacao: float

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
            r2_validacao=float(dados.get("qualidade", {}).get("r2_validacao", 0.0)),
        )

    def prever(self, valores: dict[str, float | None]) -> float:
        soma = self.intercepto
        for nome, coeficiente in zip(self.atributos, self.coeficientes):
            valor = valores[nome]
            if valor is None:
                raise ErroEstimativa(
                    "DADOS_DO_ANIMAL_INCOMPLETOS",
                    "Faltam dados do animal (idade ou sexo) para estimar o peso.",
                )
            soma += coeficiente * valor
        return math.exp(soma)

    def dentro_da_faixa(self, peso_kg: float) -> bool:
        return self.faixa_kg[0] <= peso_kg <= self.faixa_kg[1]
