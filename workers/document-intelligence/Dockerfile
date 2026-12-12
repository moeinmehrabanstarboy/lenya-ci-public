FROM python:3.11-slim-bookworm AS runtime

ENV PYTHONDONTWRITEBYTECODE=1 \
    PYTHONUNBUFFERED=1 \
    PIP_NO_CACHE_DIR=1 \
    OMP_NUM_THREADS=1 \
    OMP_THREAD_LIMIT=1

RUN apt-get update \
    && apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-eng tesseract-ocr-fas \
    && tesseract --list-langs | grep -Fx eng \
    && tesseract --list-langs | grep -Fx fas \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /opt/lenya
COPY requirements.txt /opt/lenya/requirements.txt
RUN python -m pip install --no-cache-dir --requirement /opt/lenya/requirements.txt
COPY worker.py /opt/lenya/worker.py

USER 65534:65534
WORKDIR /tmp
ENTRYPOINT ["python", "/opt/lenya/worker.py"]
