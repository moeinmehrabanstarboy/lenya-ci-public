from __future__ import annotations

import asyncio
import io
import json
import os
import tempfile
import threading
import time
import uuid
import wave
from pathlib import Path
from typing import Annotated

import numpy as np
from fastapi import FastAPI, File, HTTPException, UploadFile, WebSocket, WebSocketDisconnect
from fastapi.responses import Response
from faster_whisper import WhisperModel
from pydantic import BaseModel, Field
from piper_tts import PiperVoice

from live_protocol import TicketValidationError, verify_ticket
from audio_media import is_supported_audio_media_type
from model_concurrency import ASR_MODEL_LOCK, TTS_MODEL_LOCK

ASR_MODEL_NAME = os.getenv("AI_ASR_MODEL", "small")
ASR_INITIAL_PROMPT = (
    "گفت‌وگو به زبان فارسی دربارهٔ فعالیت‌های روزمرهٔ کسب‌وکار است. "
    "واژه‌های رایج: لنیا، گزارش فروش، موجودی انبار، شعبه، مشتری، سفارش و پرداخت."
)
TTS_MODEL_PATH = Path(
    os.getenv(
        "AI_TTS_MODEL_PATH",
        "tests/Support/LiveSpeechService/models/fa_IR-mana-medium.onnx",
    )
)
MAX_AUDIO_BYTES = int(os.getenv("AI_VOICE_MAX_AUDIO_BYTES", str(20 * 1024 * 1024)))
MAX_TEXT_CHARS = int(os.getenv("AI_VOICE_MAX_TEXT_CHARS", "6000"))

used_ticket_jtis: dict[str, int] = {}
used_ticket_lock = threading.Lock()
connection_limit = asyncio.Semaphore(max(1, int(os.getenv('AI_VOICE_MAX_CONNECTIONS', '2'))))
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
    if not is_supported_audio_media_type(file.content_type):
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

        with ASR_MODEL_LOCK:
            segments, info = asr_model.transcribe(
                temp_path,
                language="fa",
                beam_size=5,
                temperature=0.0,
                condition_on_previous_text=False,
                initial_prompt=ASR_INITIAL_PROMPT,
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
        with TTS_MODEL_LOCK:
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




def transcribe_pcm(pcm: bytes, *, partial: bool = False) -> str:
    if len(pcm) < 16000:
        return ""

    samples = np.frombuffer(pcm, dtype="<i2").astype(np.float32) / 32768.0
    transcribe_options: dict[str, object] = {
        "temperature": 0.0,
        "condition_on_previous_text": False,
        "initial_prompt": ASR_INITIAL_PROMPT,
    }

    # A live capture can end exactly at the user's button press, without
    # the natural trailing silence that VAD expects. Add silence only to the
    # analysis copy; never alter or persist the original microphone PCM.
    trailing_silence_seconds = 0.8 if partial else 1.0
    trailing_silence = np.zeros(
        round(16000 * trailing_silence_seconds),
        dtype=np.float32,
    )
    samples = np.concatenate((samples, trailing_silence))
    transcribe_options["vad_parameters"] = {
        # Keep final segmentation aligned with the full-file ASR endpoint's
        # conservative defaults so normal pauses between Persian clauses are
        # not mistaken for the end of the user's utterance.
        "min_silence_duration_ms": 400 if partial else 2000,
        "speech_pad_ms": 120 if partial else 400,
    }

    with ASR_MODEL_LOCK:
        segments, _info = asr_model.transcribe(
            samples,
            language="fa",
            # Keep partials responsive; use the standard higher-accuracy
            # decoding profile for the final user-confirmed transcript.
            beam_size=1 if partial else 5,
            vad_filter=True,
            **transcribe_options,
        )
        return " ".join(segment.text.strip() for segment in segments).strip()


def synthesize_wav(text: str) -> bytes:
    output = io.BytesIO()
    with TTS_MODEL_LOCK:
        with wave.open(output, "wb") as wav_file:
            tts_voice.synthesize_wav(text.strip(), wav_file)

    payload = output.getvalue()
    if len(payload) < 44 or payload[:4] != b"RIFF" or payload[8:12] != b"WAVE":
        raise RuntimeError("Piper returned an invalid WAV payload.")

    return payload


@app.websocket("/live")
async def live_voice(websocket: WebSocket) -> None:
    origin = (websocket.headers.get("origin") or "").rstrip("/")
    allowed_origins = {
        value.strip().rstrip("/")
        for value in os.getenv(
            "AI_VOICE_ALLOWED_ORIGINS",
            "http://localhost:8000,http://127.0.0.1:8000",
        ).split(",")
        if value.strip()
    }
    shared_secret = os.getenv("AI_VOICE_STREAM_SECRET", "")

    if not origin or origin not in allowed_origins:
        await websocket.close(code=1008, reason="Origin is not allowed.")
        return

    if len(shared_secret.encode("utf-8")) < 32:
        await websocket.close(code=1011, reason="Voice streaming is not configured.")
        return

    if websocket.url.query:
        await websocket.close(code=1008, reason="Query parameters are not accepted.")
        return

    await websocket.accept()

    try:
        auth_message = await asyncio.wait_for(websocket.receive_text(), timeout=5)
        if len(auth_message) > 12288:
            raise TicketValidationError("Authentication message is too large.")

        auth = json.loads(auth_message)
        if not isinstance(auth, dict) or auth.get("type") != "auth":
            raise TicketValidationError("Authentication must be the first message.")

        with used_ticket_lock:
            claims = verify_ticket(
                str(auth.get("ticket", "")),
                origin=origin,
                allowed_origins=allowed_origins,
                secret=shared_secret,
                used_jtis=used_ticket_jtis,
            )
    except (
        asyncio.TimeoutError,
        json.JSONDecodeError,
        TicketValidationError,
        ValueError,
    ):
        await websocket.close(code=4401, reason="Voice authentication failed.")
        return

    acquired = False
    try:
        try:
            await asyncio.wait_for(connection_limit.acquire(), timeout=0.25)
            acquired = True
        except asyncio.TimeoutError:
            await websocket.close(code=1013, reason="Voice capacity is temporarily full.")
            return

        session_id = str(claims["sid"])
        max_session_seconds = max(
            60,
            min(1800, int(os.getenv("AI_VOICE_MAX_SESSION_SECONDS", "900"))),
        )
        session_deadline = time.monotonic() + max_session_seconds
        send_lock = asyncio.Lock()
        tts_lock = asyncio.Semaphore(1)
        cancelled_tts: set[str] = set()
        seen_tts_requests: set[str] = set()
        session_tts_characters = 0
        max_tts_chunk_characters = max(
            100,
            min(1200, int(os.getenv("AI_VOICE_MAX_TTS_CHUNK_CHARACTERS", "1200"))),
        )
        max_tts_session_characters = max(
            1000,
            min(24000, int(os.getenv("AI_VOICE_MAX_TTS_SESSION_CHARACTERS", "12000"))),
        )
        max_frame_bytes = 4096
        max_utterance_bytes = 16000 * 2 * 15
        speech_threshold = 0.02
        pre_roll_frame_limit = 40
        consecutive_speech_frames_required = 6

        async def send_json_safely(payload: dict[str, object]) -> None:
            async with send_lock:
                await websocket.send_json(payload)

        async def transcribe_and_send(utterance_id: str, pcm: bytes) -> None:
            try:
                transcript = await asyncio.to_thread(transcribe_pcm, pcm)
                if transcript:
                    await send_json_safely({
                        "type": "transcript.final",
                        "session_id": session_id,
                        "utterance_id": utterance_id,
                        "text": transcript,
                    })
                else:
                    await send_json_safely({
                        "type": "transcript.empty",
                        "session_id": session_id,
                        "utterance_id": utterance_id,
                    })
            except Exception:
                await send_json_safely({
                    "type": "voice.error",
                    "code": "asr_unavailable",
                    "session_id": session_id,
                })

        async def synthesize_and_send(request_id: str, text: str) -> None:
            try:
                async with tts_lock:
                    audio = await asyncio.to_thread(synthesize_wav, text)
                    if request_id in cancelled_tts:
                        return

                    async with send_lock:
                        await websocket.send_json({
                            "type": "tts.audio",
                            "request_id": request_id,
                            "mime_type": "audio/wav",
                        })
                        if request_id in cancelled_tts:
                            return
                        await websocket.send_bytes(audio)
                        if request_id not in cancelled_tts:
                            await websocket.send_json({
                                "type": "tts.done",
                                "request_id": request_id,
                            })
            except Exception:
                await send_json_safely({
                    "type": "voice.error",
                    "code": "tts_unavailable",
                    "request_id": request_id,
                })

        await send_json_safely({
            "type": "session.ready",
            "session_id": session_id,
            "max_session_seconds": max_session_seconds,
            "audio": {
                "encoding": "pcm_s16le",
                "sample_rate": 16000,
                "channels": 1,
                "frame_samples": 320,
                "max_frame_bytes": max_frame_bytes,
                "max_utterance_seconds": 15,
            },
        })

        audio_buffer = bytearray()
        candidate_frames: list[bytes] = []
        candidate_speech_frames = 0
        speech_started = False
        current_utterance_id: str | None = None
        last_partial_text_by_utterance: dict[str, str] = {}
        partial_task: asyncio.Task[None] | None = None
        partial_scheduled = False
        transcript_tasks: set[asyncio.Task[None]] = set()
        utterance_ack_tasks: set[asyncio.Task[None]] = set()
        tts_tasks: set[asyncio.Task[None]] = set()
        closing = False

        def reset_utterance() -> None:
            nonlocal speech_started, current_utterance_id
            nonlocal partial_scheduled, candidate_speech_frames
            audio_buffer.clear()
            candidate_frames.clear()
            candidate_speech_frames = 0
            partial_scheduled = False
            speech_started = False
            current_utterance_id = None

        async def transcribe_partial_and_send(
            utterance_id: str,
            pcm: bytes,
        ) -> None:
            try:
                transcript = (
                    await asyncio.to_thread(transcribe_pcm, pcm, partial=True)
                ).strip()
            except Exception:
                return

            if (
                not transcript
                or transcript == last_partial_text_by_utterance.get(utterance_id)
            ):
                return

            last_partial_text_by_utterance[utterance_id] = transcript
            await send_json_safely({
                "type": "transcript.partial",
                "session_id": session_id,
                "utterance_id": utterance_id,
                "text": transcript,
            })

        async def finish_utterance() -> None:
            nonlocal current_utterance_id

            utterance_id = current_utterance_id
            pcm = bytes(audio_buffer)
            pending_partial_task = partial_task
            reset_utterance()

            if not utterance_id or len(pcm) < 16000:
                await send_json_safely({
                    "type": "transcript.empty",
                    "session_id": session_id,
                    "utterance_id": utterance_id,
                })
                return

            if len(transcript_tasks) >= 2:
                await send_json_safely({
                    "type": "voice.error",
                    "code": "asr_queue_full",
                    "session_id": session_id,
                })
                return

            async def finalize_after_partial() -> None:
                if pending_partial_task is not None:
                    await asyncio.gather(
                        pending_partial_task,
                        return_exceptions=True,
                    )
                await transcribe_and_send(utterance_id, pcm)

            task = asyncio.create_task(finalize_after_partial())
            transcript_tasks.add(task)
            task.add_done_callback(transcript_tasks.discard)

        async def acknowledge_utterance_finish(
            pending_tasks: tuple[asyncio.Task[None], ...],
        ) -> None:
            if pending_tasks:
                await asyncio.gather(*pending_tasks, return_exceptions=True)
            await send_json_safely({
                "type": "utterance.finished",
                "session_id": session_id,
            })

        async def handle_tts_command(payload: dict[str, object]) -> None:
            nonlocal session_tts_characters

            request_id = str(payload.get("request_id", ""))
            text = payload.get("text")

            try:
                uuid.UUID(request_id)
            except ValueError:
                await send_json_safely({
                    "type": "voice.error",
                    "code": "invalid_tts_request",
                })
                return

            if (
                request_id in seen_tts_requests
                or not isinstance(text, str)
                or not text.strip()
                or len(text) > max_tts_chunk_characters
            ):
                await send_json_safely({
                    "type": "voice.error",
                    "code": "invalid_tts_request",
                    "request_id": request_id,
                })
                return

            session_tts_characters += len(text)
            if session_tts_characters > max_tts_session_characters:
                await send_json_safely({
                    "type": "voice.error",
                    "code": "tts_session_limit",
                    "request_id": request_id,
                })
                return

            seen_tts_requests.add(request_id)
            task = asyncio.create_task(synthesize_and_send(request_id, text.strip()))
            tts_tasks.add(task)
            task.add_done_callback(tts_tasks.discard)

        try:
            while not closing:
                remaining = session_deadline - time.monotonic()
                if remaining <= 0:
                    await send_json_safely({
                        "type": "session.expiring",
                        "reason": "maximum_session_duration",
                    })
                    break

                try:
                    message = await asyncio.wait_for(
                        websocket.receive(),
                        timeout=min(30.0, remaining),
                    )
                except asyncio.TimeoutError:
                    if time.monotonic() >= session_deadline:
                        await send_json_safely({
                            "type": "session.expiring",
                            "reason": "maximum_session_duration",
                        })
                    else:
                        await send_json_safely({
                            "type": "voice.error",
                            "code": "idle_timeout",
                        })
                    break

                if message.get("type") == "websocket.disconnect":
                    break

                frame = message.get("bytes")
                text_message = message.get("text")

                if isinstance(frame, bytes):
                    if not frame or len(frame) > max_frame_bytes or len(frame) % 2:
                        await websocket.close(code=1003, reason="Invalid PCM frame.")
                        break

                    samples = np.frombuffer(frame, dtype="<i2").astype(np.float32)
                    rms = float(np.sqrt(np.mean(np.square(samples / 32768.0))))

                    if (
                        speech_started
                        and len(audio_buffer) + len(frame) > max_utterance_bytes
                    ):
                        await finish_utterance()

                    if not speech_started:
                        # Keep a short rolling pre-roll so low-energy opening
                        # syllables are not discarded while VAD confirms speech.
                        candidate_frames.append(frame)
                        if len(candidate_frames) > pre_roll_frame_limit:
                            candidate_frames.pop(0)

                        if rms >= speech_threshold:
                            candidate_speech_frames += 1
                        else:
                            candidate_speech_frames = 0

                        if candidate_speech_frames >= consecutive_speech_frames_required:
                            speech_started = True
                            current_utterance_id = str(uuid.uuid4())
                            audio_buffer.extend(b"".join(candidate_frames))
                            candidate_frames.clear()
                            candidate_speech_frames = 0
                            await send_json_safely({
                                "type": "speech.started",
                                "session_id": session_id,
                                "utterance_id": current_utterance_id,
                            })
                    else:
                        audio_buffer.extend(frame)

                    if speech_started:
                        elapsed_audio_ms = (len(audio_buffer) / 2 / 16000) * 1000
                        now = time.monotonic()

                        if (
                            not partial_scheduled
                            and elapsed_audio_ms >= 3500
                            and (partial_task is None or partial_task.done())
                        ):
                            partial_utterance_id = current_utterance_id
                            if partial_utterance_id is not None:
                                partial_task = asyncio.create_task(
                                    transcribe_partial_and_send(
                                        partial_utterance_id,
                                        bytes(audio_buffer),
                                    )
                                )
                                partial_scheduled = True

                        if len(audio_buffer) >= max_utterance_bytes:
                            await finish_utterance()

                elif isinstance(text_message, str):
                    if len(text_message) > 4096:
                        await websocket.close(code=1009, reason="Control frame is too large.")
                        break

                    try:
                        payload = json.loads(text_message)
                    except json.JSONDecodeError:
                        await websocket.close(code=1003, reason="Invalid control message.")
                        break

                    if not isinstance(payload, dict):
                        await websocket.close(code=1003, reason="Invalid control message.")
                        break

                    command = payload.get("type")

                    if command == "tts.synthesize":
                        await handle_tts_command(payload)
                    elif command == "utterance.finish":
                        await finish_utterance()
                        pending_tasks = tuple(transcript_tasks)
                        ack_task = asyncio.create_task(
                            acknowledge_utterance_finish(pending_tasks)
                        )
                        utterance_ack_tasks.add(ack_task)
                        ack_task.add_done_callback(utterance_ack_tasks.discard)
                    elif command == "tts.cancel":
                        request_id = payload.get("request_id")
                        if isinstance(request_id, str) and request_id in seen_tts_requests:
                            cancelled_tts.add(request_id)
                    elif command == "ping":
                        await send_json_safely({"type": "pong"})
                    elif command == "session.stop":
                        closing = True
                    else:
                        await send_json_safely({
                            "type": "voice.error",
                            "code": "unknown_command",
                        })
                else:
                    await websocket.close(code=1003, reason="Unsupported message type.")
                    break
        finally:
            reset_utterance()
            if partial_task is not None and not partial_task.done():
                partial_task.cancel()

            for task in list(transcript_tasks):
                task.cancel()
            for task in list(utterance_ack_tasks):
                task.cancel()
            for task in list(tts_tasks):
                task.cancel()

            await asyncio.gather(
                *transcript_tasks,
                *utterance_ack_tasks,
                *tts_tasks,
                *([partial_task] if partial_task is not None else []),
                return_exceptions=True,
            )

    except WebSocketDisconnect:
        pass
    finally:
        if acquired:
            connection_limit.release()

if __name__ == "__main__":
    import uvicorn

    uvicorn.run(
        app,
        host=os.getenv("AI_VOICE_HOST", "127.0.0.1"),
        port=int(os.getenv("AI_VOICE_PORT", "8090")),
        log_level="info",
    )
