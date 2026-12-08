"""Gera modelos/segmentador.onnx a partir do DeepLabV3-MobileNetV3 pré-treinado do torchvision (licença BSD).

Roda uma vez, fora do servidor (precisa de torch e torchvision, que não vão na imagem do serviço):

    pip install torch torchvision onnx
    python scripts/exportar_segmentador.py modelos/segmentador.onnx

O modelo segmenta as 21 classes do PASCAL VOC; "vaca" é a classe 10 (VISAO_SEGMENTADOR_CLASSE=10).
"""

import sys

import torch
from torchvision.models.segmentation import DeepLabV3_MobileNet_V3_Large_Weights, deeplabv3_mobilenet_v3_large

TAMANHO = 520


class SoSaidaPrincipal(torch.nn.Module):
    def __init__(self, modelo):
        super().__init__()
        self.modelo = modelo

    def forward(self, x):
        return self.modelo(x)["out"]


def main(destino: str) -> None:
    modelo = deeplabv3_mobilenet_v3_large(weights=DeepLabV3_MobileNet_V3_Large_Weights.DEFAULT).eval()
    torch.onnx.export(
        SoSaidaPrincipal(modelo), torch.randn(1, 3, TAMANHO, TAMANHO), destino,
        input_names=["imagem"], output_names=["logits"], opset_version=17,
        # Exportador clássico (TorchScript): o novo (dynamo) gera para este modelo um grafo que o ONNX Runtime
        # executa em minutos em vez de menos de 1 segundo. O clássico também grava um arquivo só (~45 MB).
        dynamo=False,
    )
    print(f"Segmentador salvo em {destino} (entrada 1x3x{TAMANHO}x{TAMANHO}, classe vaca = 10)")


if __name__ == "__main__":
    main(sys.argv[1] if len(sys.argv) > 1 else "modelos/segmentador.onnx")
