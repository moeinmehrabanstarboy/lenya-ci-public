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


REFERENCE_TEXT = (
    "سلام لنیا. لطفاً گزارش فروش امروز را آماده کن و موجودی انبار "
    "شعبه مرکزی را بررسی کن. این یک آزمون مکالمه زنده فارسی است."
)


def normalize_persian(value: str) -> str:
    value = value.translate(str.maketrans({
        "ي": "ی", "ى": "ی", "ك": "ک", "ۀ": "ه", "ة": "ه",
        "ؤ": "و", "إ": "ا", "أ": "ا", "ـ": "",
        "\u200c": " ", "\u200f": "", "\u200e": "",
    }))
    value = value.lower()
    return " ".join(
        "".join(
            character if character.isalnum() or character.isspace() else " "
            for character in value
        ).split()
    )


def word_error_rate(reference: str, hypothesis: str) -> float:
    expected = normalize_persian(reference).split()
    actual = normalize_persian(hypothesis).split()
    if not expected:
        return 1.0

    previous = list(range(len(actual) + 1))
    for row, word in enumerate(expected):
        current = [row + 1]
        for column, candidate in enumerate(actual):
            substitution = previous[column] + (word != candidate)
            insertion = current[column] + 1
            deletion = previous[column + 1] + 1
            current.append(min(substitution, insertion, deletion))
        previous = current

    return previous[-1] / len(expected)


def synthesize_reference_pcm() -> bytes:
    payload = json.dumps({
        "input": REFERENCE_TEXT,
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


async def run_disconnect_during_overlap(pcm: bytes) -> None:
    if len(SECRET.encode("utf-8")) < 32:
        raise RuntimeError("AI_VOICE_STREAM_SECRET must contain at least 32 bytes.")

    # Keep the utterance long enough for real ASR work to overlap with Piper,
    # while respecting the server's hard 15-second utterance limit.
    target_bytes = 16000 * 2 * 15
    source = pcm
    while len(source) < 16000 * 2 * 5 and len(source) * 2 <= target_bytes:
        source += source
    source = source[:target_bytes]

    async with websockets.connect(
        WS_URL,
        origin=ORIGIN,
        max_size=2 * 1024 * 1024,
        max_queue=16,
        close_timeout=5,
    ) as websocket:
        await websocket.send(json.dumps({"type": "auth", "ticket": build_ticket()}))
        await receive_json(websocket, "session.ready")

        frame_bytes = 640
        for offset in range(0, len(source), frame_bytes):
            frame = source[offset:offset + frame_bytes]
            if len(frame) % 2:
                frame = frame[:-1]
            if frame:
                await websocket.send(frame)
                await asyncio.sleep(len(frame) / 2 / 16000)

        await receive_json(websocket, "speech.started", timeout=10)
        for _ in range(50):
            await websocket.send(bytes(frame_bytes))
            await asyncio.sleep(0.02)

        await websocket.send(json.dumps({"type": "utterance.finish"}))

        request_id = str(uuid.uuid4())
        await websocket.send(json.dumps({
            "type": "tts.synthesize",
            "request_id": request_id,
            "text": "آزمون قطع اتصال هنگام پردازش هم‌زمان.",
        }))

        asr_finished = False
        async with asyncio.timeout(20):
            while True:
                message = await websocket.recv()
                if isinstance(message, bytes):
                    continue
                payload = json.loads(message)
                message_type = payload.get("type")
                if message_type == "transcript.final":
                    asr_finished = True
                elif message_type == "tts.audio":
                    if payload.get("request_id") != request_id:
                        raise AssertionError("Disconnect test received an unrelated TTS request.")
                    if asr_finished:
                        raise AssertionError("ASR completed before the intended overlap window.")
                    break
                elif message_type == "voice.error":
                    raise AssertionError(f"Live voice service error during disconnect test: {payload!r}")

        # Disconnect while the ASR worker is still processing and TTS is ready
        # to stream. The server must cancel session tasks and release capacity.
        await websocket.close(code=1000, reason="test disconnect during overlap")

    await asyncio.sleep(0.2)

    async with websockets.connect(
        WS_URL,
        origin=ORIGIN,
        max_size=2 * 1024 * 1024,
        close_timeout=5,
    ) as recovered:
        await recovered.send(json.dumps({"type": "auth", "ticket": build_ticket()}))
        await receive_json(recovered, "session.ready")
        await recovered.send(json.dumps({"type": "session.stop"}))

    print("LIVE_WEBSOCKET_DISCONNECT overlap=true reconnect=true")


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
                await asyncio.sleep(len(frame) / 2 / 16000)

        started = await receive_json(websocket, "speech.started", timeout=10)
        utterance_id = started.get("utterance_id")
        if not isinstance(utterance_id, str) or not utterance_id:
            raise AssertionError("The live VAD did not announce a valid utterance identifier.")

        for _ in range(50):
            await websocket.send(bytes(frame_bytes))
            await asyncio.sleep(0.02)

        # A long silence must not finish the utterance or submit a turn.
        silence_partial_count = 0
        latest_partial_text = ""
        silence_deadline = asyncio.get_running_loop().time() + 0.35
        while asyncio.get_running_loop().time() < silence_deadline:
            remaining = silence_deadline - asyncio.get_running_loop().time()
            try:
                message = await asyncio.wait_for(
                    websocket.recv(),
                    timeout=min(0.1, remaining),
                )
            except asyncio.TimeoutError:
                continue

            if isinstance(message, bytes):
                raise AssertionError("Unexpected audio before an explicit user turn finish.")
            event = json.loads(message)
            if event.get("type") == "transcript.partial":
                if event.get("utterance_id") != utterance_id:
                    raise AssertionError("Partial ASR transcript has the wrong utterance ID.")
                partial_text = str(event.get("text", "")).strip()
                if partial_text:
                    silence_partial_count += 1
                    latest_partial_text = partial_text
            if event.get("type") == "transcript.final":
                raise AssertionError("Silence automatically finalized a live voice turn.")
            if event.get("type") == "voice.error":
                raise AssertionError(f"Live voice service error before explicit finish: {event!r}")

        # Explicitly close the user's turn. ASR is scheduled without blocking
        # the WebSocket receive loop, so Piper can still run concurrently.
        turn_finished_at = asyncio.get_running_loop().time()
        await websocket.send(json.dumps({"type": "utterance.finish"}))

        request_id = str(uuid.uuid4())
        await websocket.send(json.dumps({
            "type": "tts.synthesize",
            "request_id": request_id,
            "text": "سلام، پاسخ صوتی زنده لنیا آماده است.",
        }))

        transcript = None
        final_asr_ms = None
        metadata_received = False
        audio_frame = None
        tts_completed = False
        finish_ack_received = False
        partial_count = silence_partial_count
        event_order: list[str] = []
        deadline = asyncio.get_running_loop().time() + 60

        while transcript is None or not tts_completed or not finish_ack_received:
            remaining = deadline - asyncio.get_running_loop().time()
            if remaining <= 0:
                raise TimeoutError("Concurrent ASR/TTS session did not finish in time.")

            try:
                message = await asyncio.wait_for(
                    websocket.recv(),
                    timeout=min(15.0, remaining),
                )
            except asyncio.TimeoutError:
                await websocket.send(json.dumps({"type": "ping"}))
                continue
            if isinstance(message, bytes):
                if not metadata_received or audio_frame is not None:
                    raise AssertionError("Unexpected or duplicate binary TTS frame.")
                if len(message) < 44 or message[:4] != b"RIFF" or message[8:12] != b"WAVE":
                    raise AssertionError("The live TTS chunk is not a valid WAV payload.")
                audio_frame = message
                continue

            payload = json.loads(message)
            message_type = payload.get("type")

            if message_type == "pong":
                continue
            if message_type == "transcript.partial":
                if payload.get("utterance_id") != utterance_id:
                    raise AssertionError("Partial ASR transcript has the wrong utterance ID.")
                partial_text = str(payload.get("text", "")).strip()
                if partial_text:
                    partial_count += 1
                    latest_partial_text = partial_text
            elif message_type == "transcript.final":
                if payload.get("utterance_id") != utterance_id:
                    raise AssertionError("Final ASR transcript has the wrong utterance ID.")
                if not str(payload.get("text", "")).strip():
                    raise AssertionError("The live ASR returned an empty transcript.")
                if transcript is None:
                    transcript = payload
                    final_asr_ms = (
                        asyncio.get_running_loop().time() - turn_finished_at
                    ) * 1000
                    event_order.append("transcript.final")
            elif message_type == "utterance.finished":
                if transcript is None:
                    raise AssertionError(
                        "The server acknowledged the user turn before final ASR completed."
                    )
                finish_ack_received = True
            elif message_type == "tts.audio":
                if payload.get("request_id") != request_id or payload.get("mime_type") != "audio/wav":
                    raise AssertionError(f"Unexpected TTS metadata: {payload!r}")
                metadata_received = True
            elif message_type == "tts.done":
                if payload.get("request_id") != request_id:
                    raise AssertionError("The live TTS completion does not match the request.")
                if not metadata_received or audio_frame is None:
                    raise AssertionError("TTS completion arrived before its audio payload.")
                if not tts_completed:
                    tts_completed = True
                    event_order.append("tts.done")
            elif message_type == "voice.error":
                raise AssertionError(f"Live voice service error: {payload!r}")

        # The ASR utterance was finalized before the TTS command was sent. TTS
        # completing first proves it was not serialized behind the ASR model.
        if partial_count < 1:
            raise AssertionError(
                "Real-time PCM did not produce a partial transcript before final ASR."
            )

        final_wer = word_error_rate(
            REFERENCE_TEXT,
            str(transcript.get("text", "")),
        )
        partial_wer = (
            word_error_rate(REFERENCE_TEXT, latest_partial_text)
            if latest_partial_text
            else 1.0
        )
        print(
            "LIVE_WEBSOCKET_ASR_DIAGNOSTIC "
            f"audio_seconds={len(pcm) / 32000:.2f} "
            f"partial_wer={partial_wer:.3f} "
            f"final_wer={final_wer:.3f} "
            f"final_asr_ms={final_asr_ms:.0f} "
            f"partial_text={latest_partial_text!r} "
            f"final_text={transcript.get('text', '')!r}"
        )
        if final_wer > 0.55:
            raise AssertionError(
                "Live WebSocket Persian ASR WER "
                f"{final_wer:.3f} exceeded 0.55; "
                f"partial WER={partial_wer:.3f}; "
                f"audio={len(pcm) / 32000:.2f}s; "
                f"partial={latest_partial_text!r}; "
                f"final={transcript.get('text', '')!r}"
            )

        if event_order != ["tts.done", "transcript.final"]:
            raise AssertionError(
                f"ASR and TTS did not overlap as required: {event_order!r}"
            )
        if not finish_ack_received:
            raise AssertionError("The explicit user turn was not acknowledged after ASR completed.")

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
        f"partial_events={partial_count} "
        f"partial_wer={partial_wer:.3f} "
        f"wer={final_wer:.3f} "
        f"final_asr_ms={final_asr_ms:.0f} "
        f"tts_bytes={len(audio_frame)} "
        "asr_tts_overlap=true replay_rejected=true"
    )

    await run_disconnect_during_overlap(pcm)


if __name__ == "__main__":
    asyncio.run(run_live_websocket_round_trip())
