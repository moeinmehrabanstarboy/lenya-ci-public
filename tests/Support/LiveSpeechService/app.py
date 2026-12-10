from __future__ import annotations

import io
import os
import tempfile
import threading
import wave
from pathlib import Path
from typing import Annotated

from fastapi import FastAPI, File, HTTPException, UploadFile
from fastapi.responses import Response
from faster_whisper import WhisperModel
from pydantic import BaseModel, Field
from piper_tts import PiperVoice

ASR_MODEL_NAME = os.getenv("AI_ASR_MODEL", "small")
TTS_MODEL_PATH = Path(
    os.getenv(
        "AI_TTS_MODEL_PATH",
        "tests/Support/LiveSpeechService/models/fa_IR-mana-medium.onnx",
    )
)
MAX_AUDIO_BYTES = int(os.getenv("AI_VOICE_MAX_AUDIO_BYTES", str(20 * 1024 * 1024)))
MAX_TEXT_CHARS = int(os.getenv("AI_VOICE_MAX_TEXT_CHARS", "6000"))

model_lock = threading.RLock()
app = FastAPI(title="Lenya Persian Speech QA", docs_url=None, redoc_url=None)

# Deliberately load real models at process startup. A missing model must fail
# the health check and must never silently fall back to a fake implementation.
asr_model = WhisperModel(ASR_MODEL_NAME, device="cpu", compute_type="int8")
if not TTS_MODEL_PATH.is_file():
    raise RuntimeError(f"Persian Piper model file does not exist: {TTS_MODEL_PATH}")
tts_voice = PiperVoice.load(str(TTS_MODEL_PATH))


class SpeechRequest(BaseModel):
    input: str = Field(min_length=1, max_length=MAX_TEXT_CHARS)
    language: str = "fa"
    format: str = "wav"


@app.get("/health")
def health() -> dict[str, object]:
    return {
        "status": "ready",
        "asr": {"provider": "faster-whisper", "model": ASR_MODEL_NAME, "language": "fa"},
        "tts": {"provider": "piper", "model": TTS_MODEL_PATH.name, "language": "fa"},
    }


@app.post("/asr/transcribe")
async def transcribe(file: Annotated[UploadFile, File()]) -> dict[str, object]:
    if file.content_type not in {
        "audio/wav",
        "audio/x-wav",
        "audio/webm",
        "audio/ogg",
        "audio/mpeg",
        "audio/mp4",
        "application/octet-stream",
    }:
        raise HTTPException(status_code=415, detail="Unsupported audio media type.")

    data = await file.read(MAX_AUDIO_BYTES + 1)
    if not data or len(data) > MAX_AUDIO_BYTES:
        raise HTTPException(status_code=413, detail="Audio is empty or exceeds the size limit.")

    suffix = Path(file.filename or "voice.wav").suffix or ".wav"
    temp_path: str | None = None

    try:
        with tempfile.NamedTemporaryFile(prefix="lenya-ai-asr-", suffix=suffix, delete=False) as handle:
            handle.write(data)
            temp_path = handle.name

        with model_lock:
            segments, info = asr_model.transcribe(
                temp_path,
                language="fa",
                beam_size=5,
                vad_filter=True,
            )
            transcript = " ".join(segment.text.strip() for segment in segments).strip()

        return {
            "text": transcript,
            "transcript": transcript,
            "language": info.language or "fa",
            "duration": float(info.duration or 0.0),
            "provider": "faster-whisper",
            "model": ASR_MODEL_NAME,
        }
    finally:
        if temp_path:
            Path(temp_path).unlink(missing_ok=True)


@app.post("/tts/synthesize")
def synthesize(request: SpeechRequest) -> Response:
    if request.language != "fa" or request.format != "wav":
        raise HTTPException(status_code=422, detail="Only Persian WAV synthesis is enabled.")
    if not request.input.strip():
        raise HTTPException(status_code=422, detail="Text is required.")

    audio_buffer = io.BytesIO()
    try:
        with model_lock:
            with wave.open(audio_buffer, "wb") as wav_file:
                tts_voice.synthesize_wav(request.input.strip(), wav_file)
    except Exception as exc:
        raise HTTPException(status_code=503, detail="Persian TTS synthesis failed.") from exc

    payload = audio_buffer.getvalue()
    if len(payload) < 44 or payload[:4] != b"RIFF" or payload[8:12] != b"WAVE":
        raise HTTPException(status_code=500, detail="Piper returned an invalid WAV payload.")

    return Response(
        content=payload,
        media_type="audio/wav",
        headers={
            "Cache-Control": "private, no-store, max-age=0",
            "X-Content-Type-Options": "nosniff",
        },
    )


if __name__ == "__main__":
    import uvicorn

    uvicorn.run(
        app,
        host=os.getenv("AI_VOICE_HOST", "127.0.0.1"),
        port=int(os.getenv("AI_VOICE_PORT", "8090")),
        log_level="info",
    )
