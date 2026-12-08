"""Gera a placa de referência (marcador ArUco 4x4_50) em PDF no tamanho real, pronta para imprimir.

    python -m scripts.gerar_placa placa.pdf                  # quadrado preto de 20 cm, folha A3
    python -m scripts.gerar_placa placa.pdf --lado-cm 15     # cabe numa folha A4

Imprima em 100% (sem "ajustar à página") e confira com uma trena: o QUADRADO PRETO precisa ter exatamente o lado
informado, que vai em VISAO_PLACA_LADO_CM. Plastifique ou cole em chapa rígida e fixe na cerca do fundo do corredor,
reta e de frente para onde fica a câmera, mais ou menos na altura do meio do corpo dos animais.
"""

import argparse

import cv2
from PIL import Image, ImageDraw

DPI = 300
FOLHAS_CM = {"A4": (21.0, 29.7), "A3": (29.7, 42.0)}


def cm_para_px(cm: float) -> int:
    return round(cm / 2.54 * DPI)


def main() -> None:
    argumentos = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    argumentos.add_argument("destino")
    argumentos.add_argument("--lado-cm", type=float, default=20.0)
    argumentos.add_argument("--id", type=int, default=7, help="id do marcador (0 a 49); VISAO_PLACA_ID, se fixado")
    args = argumentos.parse_args()

    # O marcador 4x4 tem 6 módulos de lado (4 internos + borda preta); a margem branca de 1 módulo é obrigatória.
    modulo_cm = args.lado_cm / 6
    largura_minima_cm = args.lado_cm + 2 * modulo_cm
    altura_minima_cm = 3 + args.lado_cm + 6  # margem de cima, quadrado e texto
    folha = next((nome for nome, (largura, altura) in FOLHAS_CM.items()
                  if largura >= largura_minima_cm and altura >= altura_minima_cm), None)
    if folha is None:
        raise SystemExit(f"Um quadrado de {args.lado_cm} cm não cabe em A3: imprima em gráfica, com margem branca de {modulo_cm:.1f} cm.")

    largura_cm, altura_cm = FOLHAS_CM[folha]
    pagina = Image.new("L", (cm_para_px(largura_cm), cm_para_px(altura_cm)), 255)
    lado_px = cm_para_px(args.lado_cm)
    marcador = cv2.aruco.generateImageMarker(cv2.aruco.getPredefinedDictionary(cv2.aruco.DICT_4X4_50), args.id, lado_px)
    x = (pagina.width - lado_px) // 2
    y = cm_para_px(3)
    pagina.paste(Image.fromarray(marcador), (x, y))

    texto = (
        f"Placa de referência · id {args.id} · quadrado preto de {args.lado_cm:g} cm\n"
        "Imprima em 100% e confira com trena. Não recorte a margem branca.\n"
        "Fixe reta na cerca do fundo do corredor, de frente para a câmera."
    )
    ImageDraw.Draw(pagina).multiline_text((x, y + lado_px + cm_para_px(1.5)), texto, fill=0, font_size=cm_para_px(0.5), spacing=12)
    pagina.save(args.destino, resolution=DPI)
    print(f"{args.destino}: folha {folha}, quadrado de {args.lado_cm:g} cm (VISAO_PLACA_LADO_CM={args.lado_cm:g})")


if __name__ == "__main__":
    main()
