from __future__ import annotations

import asyncio
import io
import json
import os
import time
import uuid
import wave
from urllib.request import Request, urlopen

import numpy as np
import websockets
from websockets.exceptions import ConnectionClosed
from live_protocol import sign_ticket


BASE_URL = os.getenv("LIVE_VOICE_BASE_URL", "http://127.0.0.1:8090")
WS_URL = os.getenv("LIVE_VOICE_WS_URL", "ws://127.0.0.1:8090/live")
SECRET = os.getenv("AI_VOICE_STREAM_SECRET", "")
ORIGIN = "http://localhost:8000"


def synthesize_reference_pcm() -> bytes:
    payload = json.dumps({
        "input": (
            "سلام لنیا. لطفاً گزارش فروش امروز را آماده کن و موجودی انبار "
            "شعبه مرکزی را بررسی کن. این یک آزمون مکالمه زنده فارسی است."
        ),
        "language": "fa",
        "format": "wav",
    }).encode("utf-8")
    request = Request(
        BASE_URL + "/tts/synthesize",
        data=payload,
        headers={"Content-Type": "application/json"},
        method="POST",
    )

    with urlopen(request, timeout=60) as response:
        wav_bytes = response.read()

    with wave.open(io.BytesIO(wav_bytes), "rb") as wav_file:
        if wav_file.getsampwidth() != 2:
            raise AssertionError("Piper reference audio must use 16-bit PCM.")
        channels = wav_file.getnchannels()
        sample_rate = wav_file.getframerate()
        raw = wav_file.readframes(wav_file.getnframes())

    samples = np.frombuffer(raw, dtype="<i2").astype(np.float32)
    if channels > 1:
        samples = samples.reshape(-1, channels).mean(axis=1)

    duration_samples = max(1, round(len(samples) * 16000 / sample_rate))
    source_positions = np.arange(len(samples), dtype=np.float64)
    target_positions = np.arange(duration_samples, dtype=np.float64) * sample_rate / 16000
    resampled = np.interp(target_positions, source_positions, samples)
    pcm = np.clip(np.round(resampled), -32768, 32767).astype("<i2").tobytes()

    return pcm


def build_ticket() -> str:
    now = int(time.time())
    return sign_ticket({
        "iss": "lenya-app",
        "aud": "lenya-local-voice",
        "ver": 1,
        "jti": uuid.uuid4().hex,
        "sid": str(uuid.uuid4()),
        "sub": "999",
        "tenant_id": None,
        "workspace_id": None,
        "origin": ORIGIN,
        "iat": now,
        "exp": now + 45,
    }, SECRET)


async def receive_json(websocket, expected_type: str, timeout: float = 45.0):
    async with asyncio.timeout(timeout):
        while True:
            message = await websocket.recv()
            if isinstance(message, bytes):
                raise AssertionError(f"Unexpected binary frame while waiting for {expected_type}.")
            payload = json.loads(message)
            if payload.get("type") == expected_type:
                return payload
            if payload.get("type") == "voice.error":
                raise AssertionError(f"Live voice service error: {payload!r}")


async def run_live_websocket_round_trip() -> None:
    if len(SECRET.encode("utf-8")) < 32:
        raise RuntimeError("AI_VOICE_STREAM_SECRET must contain at least 32 bytes.")

    ticket = build_ticket()
    pcm = synthesize_reference_pcm()

    async with websockets.connect(
        WS_URL,
        origin=ORIGIN,
        max_size=2 * 1024 * 1024,
        max_queue=16,
        ping_interval=20,
        ping_timeout=20,
        close_timeout=5,
    ) as websocket:
        await websocket.send(json.dumps({"type": "auth", "ticket": ticket}))
        ready = await receive_json(websocket, "session.ready")
        if ready.get("audio", {}).get("encoding") != "pcm_s16le":
            raise AssertionError("Unexpected live voice input encoding.")

        frame_bytes = 640
        for offset in range(0, len(pcm), frame_bytes):
            frame = pcm[offset:offset + frame_bytes]
            if len(frame) % 2:
                frame = frame[:-1]
            if frame:
                await websocket.send(frame)

        started = await receive_json(websocket, "speech.started", timeout=10)
        utterance_id = started.get("utterance_id")
        if not isinstance(utterance_id, str) or not utterance_id:
            raise AssertionError("The live VAD did not announce a valid utterance identifier.")

        for _ in range(50):
            await websocket.send(bytes(frame_bytes))

        await websocket.send(json.dumps({"type": "ping"}))
        await receive_json(websocket, "pong", timeout=10)
        transcript = await receive_json(websocket, "transcript.final", timeout=60)
        if not str(transcript.get("text", "")).strip():
            raise AssertionError("The live ASR returned an empty transcript.")

        request_id = str(uuid.uuid4())
        await websocket.send(json.dumps({
            "type": "tts.synthesize",
            "request_id": request_id,
            "text": "سلام، پاسخ صوتی زنده لنیا آماده است.",
        }))

        metadata = await receive_json(websocket, "tts.audio", timeout=45)
        if metadata.get("request_id") != request_id or metadata.get("mime_type") != "audio/wav":
            raise AssertionError(f"Unexpected TTS metadata: {metadata!r}")

        audio_frame = await asyncio.wait_for(websocket.recv(), timeout=45)
        if not isinstance(audio_frame, bytes) or len(audio_frame) < 44:
            raise AssertionError("The live TTS chunk is missing or too small.")
        if audio_frame[:4] != b"RIFF" or audio_frame[8:12] != b"WAVE":
            raise AssertionError("The live TTS chunk is not a WAV payload.")

        completed = await receive_json(websocket, "tts.done", timeout=10)
        if completed.get("request_id") != request_id:
            raise AssertionError("The live TTS completion does not match the request.")

        await websocket.send(json.dumps({"type": "session.stop"}))

    try:
        async with websockets.connect(
            WS_URL,
            origin=ORIGIN,
            max_size=2 * 1024 * 1024,
            close_timeout=5,
        ) as replay:
            await replay.send(json.dumps({"type": "auth", "ticket": ticket}))
            await replay.recv()
    except ConnectionClosed as exc:
        if exc.code != 4401:
            raise AssertionError(f"Replayed ticket closed with unexpected code {exc.code}.") from exc
    else:
        raise AssertionError("A live voice ticket was accepted more than once.")

    print(
        "LIVE_WEBSOCKET "
        f"session={ready.get('session_id')} "
        f"asr_chars={len(transcript.get('text', ''))} "
        f"tts_bytes={len(audio_frame)} replay_rejected=true"
    )


if __name__ == "__main__":
    asyncio.run(run_live_websocket_round_trip())
