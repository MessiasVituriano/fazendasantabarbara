"""Segmentação do bovino: máscara booleana (altura x largura da imagem) com os pixels do animal."""

from typing import Protocol

import numpy as np
from PIL import Image

MEDIA_IMAGENET = np.array([0.485, 0.456, 0.406], dtype=np.float32)
DESVIO_IMAGENET = np.array([0.229, 0.224, 0.225], dtype=np.float32)


class Segmentador(Protocol):
    versao: str

    def segmentar(self, imagem: Image.Image) -> np.ndarray: ...


class SegmentadorOnnx:
    """Modelo de segmentação semântica em ONNX (ex.: DeepLabV3 exportado por scripts/exportar_segmentador.py).

    Entrada: 1x3xNxN normalizada (ImageNet). Saída: 1xCxNxN de logits; o pixel é do animal quando a classe
    configurada (VOC: 10 = vaca) tem o maior valor.
    """

    def __init__(self, caminho: str, classe: int, tamanho: int):
        import onnxruntime  # importado aqui: os testes rodam sem o runtime

        opcoes = onnxruntime.SessionOptions()
        # O nível máximo (padrão, com otimizações de layout) trava a inferência deste modelo no ONNX Runtime 1.32;
        # o EXTENDED roda em ~0,05 s.
        opcoes.graph_optimization_level = onnxruntime.GraphOptimizationLevel.ORT_ENABLE_EXTENDED
        self._sessao = onnxruntime.InferenceSession(caminho, opcoes, providers=["CPUExecutionProvider"])
        self._entrada = self._sessao.get_inputs()[0].name
        self._classe = classe
        self._tamanho = tamanho
        self.versao = f"onnx:{caminho.rsplit('/', 1)[-1]}"

    def segmentar(self, imagem: Image.Image) -> np.ndarray:
        reduzida = imagem.resize((self._tamanho, self._tamanho), Image.BILINEAR)
        tensor = (np.asarray(reduzida, dtype=np.float32) / 255.0 - MEDIA_IMAGENET) / DESVIO_IMAGENET
        tensor = tensor.transpose(2, 0, 1)[np.newaxis].astype(np.float32)

        logits = self._sessao.run(None, {self._entrada: tensor})[0][0]
        mascara = (logits.argmax(axis=0) == self._classe).astype(np.uint8) * 255
        return np.asarray(Image.fromarray(mascara).resize(imagem.size, Image.NEAREST)) > 0
