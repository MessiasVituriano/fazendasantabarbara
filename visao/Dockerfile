# Serviço de visão: estimativa de peso por foto lateral (FastAPI + ONNX Runtime em CPU).
# Os modelos não vão na imagem: monte /modelos com segmentador.onnx e modelo_peso.json.
FROM python:3.12-slim

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1

WORKDIR /srv

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY app ./app

RUN useradd --system --no-create-home visao
USER visao

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s \
    CMD python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8080/saude', timeout=4)"

# Um worker: a inferência usa a CPU toda; requisições concorrentes esperam no thread pool.
CMD ["uvicorn", "app.main:criar_app_do_ambiente", "--factory", "--host", "0.0.0.0", "--port", "8080", "--workers", "1"]
