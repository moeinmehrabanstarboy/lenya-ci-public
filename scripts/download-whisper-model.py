from __future__ import annotations

import sys
import time
from pathlib import Path


REPOSITORY = "Systran/faster-whisper-small"
REQUIRED_FILES = ("config.json", "model.bin", "tokenizer.json", "vocabulary.txt")
MINIMUM_MODEL_BYTES = 100_000_000
MAX_DOWNLOAD_ATTEMPTS = 6
BASE_RETRY_DELAY_SECONDS = 5
MAX_RETRY_DELAY_SECONDS = 30
TRANSIENT_HTTP_ERROR_NAMES = frozenset(
    {"ConnectError", "TimeoutException", "RemoteProtocolError"}
)
TRANSIENT_SOCKET_ERROR_CODES = frozenset({10054, 10060, 104, 110})


def _is_transient_network_error(error: BaseException) -> bool:
    pending = [error]
    visited: set[int] = set()

    while pending:
        current = pending.pop()
        if id(current) in visited:
            continue
        visited.add(id(current))

        error_type = type(current)
        module = error_type.__module__
        if (
            (
                module == "httpx"
                or module.startswith("httpx.")
                or module == "httpcore"
                or module.startswith("httpcore.")
            )
            and error_type.__name__ in TRANSIENT_HTTP_ERROR_NAMES
        ):
            return True

        if isinstance(current, OSError):
            if (
                getattr(current, "winerror", None) in TRANSIENT_SOCKET_ERROR_CODES
                or getattr(current, "errno", None) in TRANSIENT_SOCKET_ERROR_CODES
            ):
                return True

        if current.__cause__ is not None:
            pending.append(current.__cause__)
        if current.__context__ is not None:
            pending.append(current.__context__)

    return False


def download_snapshot(snapshot_download_fn, sleep_fn=time.sleep) -> Path:
    for attempt in range(1, MAX_DOWNLOAD_ATTEMPTS + 1):
        try:
            return Path(
                snapshot_download_fn(
                    repo_id=REPOSITORY,
                    allow_patterns=[
                        "config.json",
                        "preprocessor_config.json",
                        "model.bin",
                        "tokenizer.json",
                        "vocabulary.*",
                    ],
                    max_workers=1,
                )
            )
        except Exception as exc:
            if (
                not _is_transient_network_error(exc)
                or attempt >= MAX_DOWNLOAD_ATTEMPTS
            ):
                raise

            delay = min(
                BASE_RETRY_DELAY_SECONDS * (2 ** (attempt - 1)),
                MAX_RETRY_DELAY_SECONDS,
            )
            print(
                "[Lenya Voice] Temporary Hugging Face connection error "
                f"on attempt {attempt}/{MAX_DOWNLOAD_ATTEMPTS} "
                f"({type(exc).__name__}). Retrying in {delay}s; "
                "the existing download cache is retained.",
                flush=True,
            )
            sleep_fn(delay)

    raise RuntimeError("Whisper model download ended without a result.")


def main() -> int:
    from huggingface_hub import snapshot_download

    print(
        "[Lenya Voice] Preparing the public Whisper small model. "
        "The first download is about 484 MiB; progress is shown below.",
        flush=True,
    )

    snapshot = download_snapshot(snapshot_download)

    missing = [
        name
        for name in REQUIRED_FILES
        if not (snapshot / name).is_file()
    ]
    if missing:
        raise RuntimeError(
            "Whisper model snapshot is incomplete; missing: " + ", ".join(missing)
        )

    model_file = snapshot / "model.bin"
    model_size = model_file.stat().st_size
    if model_size < MINIMUM_MODEL_BYTES:
        raise RuntimeError(
            f"Whisper model.bin is incomplete ({model_size} bytes); "
            "the model will not be loaded."
        )

    print(
        f"[Lenya Voice] Whisper model is ready "
        f"({model_size / (1024 * 1024):.1f} MiB): {snapshot}",
        flush=True,
    )
    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except Exception as exc:
        print(
            f"[Lenya Voice] Whisper model preparation failed: "
            f"{type(exc).__name__}: {exc}",
            file=sys.stderr,
            flush=True,
        )
        raise
