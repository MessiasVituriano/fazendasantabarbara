"""Calibra o modelo de peso com fotos laterais que têm pesagem de balança no mesmo dia.

Treino offline e revisado: rode, confira as métricas e só então copie o JSON para o servidor.

    python -m scripts.treinar_modelo amostras.csv modelos/modelo_peso.json --versao lateral-loglinear-2026.12

amostras.csv (cabeçalho obrigatório): foto,peso_kg,idade_meses,sexo
    foto: caminho da imagem; peso_kg: balança no mesmo dia; sexo: M ou F

Fotos com enquadramento ruim (cortado, de frente, com oclusão, vários animais) ou sem a placa de referência
ficam fora do treino. Com a placa, as medidas vão em centímetros e o modelo vale para qualquer distância; use a
mesma configuração da placa do servidor (VISAO_PLACA_LADO_CM, VISAO_PLACA_PROFUNDIDADE_CM, VISAO_CAMERA_FOV_GRAUS).
"""

import argparse
import csv
import json
import math
import sys
from datetime import date
from pathlib import Path

import numpy as np

from app.config import Configuracao
from app.contrato import Aviso, ErroEstimativa
from app.medidas import extrair_medidas
from app.modelo import ATRIBUTOS, atributos_disponiveis
from app.preprocessamento import carregar_imagem
from app.referencia import DetectorPlaca
from app.segmentacao import SegmentadorOnnx

ATRIBUTOS_PADRAO = ["log_comprimento_tronco_cm", "log_profundidade_cm", "idade_meses", "macho"]
AVISOS_QUE_EXCLUEM = {Aviso.ANIMAL_CORTADO, Aviso.ANGULO_OBLIQUO, Aviso.OCLUSAO_PARCIAL, Aviso.VARIOS_ANIMAIS}
MINIMO_AMOSTRAS = 30
DOBRAS = 5


def ajustar(x: np.ndarray, y: np.ndarray) -> np.ndarray:
    matriz = np.column_stack([np.ones(len(x)), x])
    return np.linalg.lstsq(matriz, y, rcond=None)[0]


def prever(coef: np.ndarray, x: np.ndarray) -> np.ndarray:
    return np.exp(coef[0] + x @ coef[1:])


def validacao_cruzada(x: np.ndarray, pesos: np.ndarray) -> tuple[float, float]:
    """R² e erro percentual médio (em kg) em dobras que o ajuste não viu."""
    indices = np.random.default_rng(42).permutation(len(pesos))
    previstos = np.empty_like(pesos)
    for dobra in np.array_split(indices, DOBRAS):
        treino = np.setdiff1d(indices, dobra)
        previstos[dobra] = prever(ajustar(x[treino], np.log(pesos[treino])), x[dobra])
    r2 = 1 - ((pesos - previstos) ** 2).sum() / ((pesos - pesos.mean()) ** 2).sum()
    erro_percentual = float(np.mean(np.abs(previstos - pesos) / pesos) * 100)
    return float(r2), erro_percentual


def main() -> int:
    argumentos = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    argumentos.add_argument("amostras")
    argumentos.add_argument("destino")
    argumentos.add_argument("--versao", default=f"lateral-loglinear-{date.today():%Y.%m.%d}")
    argumentos.add_argument("--atributos", default=",".join(ATRIBUTOS_PADRAO))
    args = argumentos.parse_args()

    nomes = args.atributos.split(",")
    if set(nomes) - set(ATRIBUTOS):
        print(f"Atributos válidos: {', '.join(ATRIBUTOS)}", file=sys.stderr)
        return 2

    config = Configuracao.do_ambiente()
    segmentador = SegmentadorOnnx(config.segmentador_caminho, config.segmentador_classe, config.segmentador_tamanho)
    detector = DetectorPlaca(config.placa_lado_cm, config.placa_profundidade_cm, config.camera_fov_graus, config.placa_id)

    linhas, pesos, descartadas = [], [], 0
    with open(args.amostras, encoding="utf-8") as arquivo:
        for amostra in csv.DictReader(arquivo):
            try:
                imagem = carregar_imagem(Path(amostra["foto"]).read_bytes())
                escala = detector.medir(imagem)
                medidas = extrair_medidas(segmentador.segmentar(imagem))
            except (ErroEstimativa, OSError) as erro:
                print(f"descartada {amostra['foto']}: {erro}", file=sys.stderr)
                descartadas += 1
                continue
            if AVISOS_QUE_EXCLUEM & set(medidas.avisos):
                print(f"descartada {amostra['foto']}: {', '.join(medidas.avisos)}", file=sys.stderr)
                descartadas += 1
                continue
            valores = atributos_disponiveis(medidas, {"idade_meses": float(amostra["idade_meses"]), "sexo": amostra["sexo"]},
                                            escala.cm_por_px * max(imagem.size))
            linhas.append([valores[nome] for nome in nomes])
            pesos.append(float(amostra["peso_kg"]))

    if len(pesos) < MINIMO_AMOSTRAS:
        print(f"Só {len(pesos)} amostras válidas ({descartadas} descartadas): são necessárias ao menos {MINIMO_AMOSTRAS}.", file=sys.stderr)
        return 1

    x, y = np.array(linhas, dtype=float), np.array(pesos, dtype=float)
    r2, erro_percentual = validacao_cruzada(x, y)
    coef = ajustar(x, np.log(y))

    modelo = {
        "versao": args.versao,
        "atributos": nomes,
        "intercepto": float(coef[0]),
        "coeficientes": [float(c) for c in coef[1:]],
        "faixa_kg": [math.floor(y.min() * 0.9), math.ceil(y.max() * 1.1)],
        "qualidade": {"amostras": len(y), "descartadas": descartadas, "r2_validacao": round(r2, 4),
                      "erro_percentual_medio": round(erro_percentual, 2)},
    }
    Path(args.destino).write_text(json.dumps(modelo, indent=2, ensure_ascii=False), encoding="utf-8")
    print(json.dumps(modelo["qualidade"], ensure_ascii=False))
    return 0


if __name__ == "__main__":
    sys.exit(main())
