from __future__ import annotations

import sys
from pathlib import Path

from huggingface_hub import snapshot_download


REPOSITORY = "Systran/faster-whisper-small"
REQUIRED_FILES = ("config.json", "model.bin", "tokenizer.json", "vocabulary.txt")
MINIMUM_MODEL_BYTES = 100_000_000


def main() -> int:
    print(
        "[Lenya Voice] Preparing the public Whisper small model. "
        "The first download is about 484 MiB; progress is shown below.",
        flush=True,
    )

    snapshot = Path(
        snapshot_download(
            repo_id=REPOSITORY,
            allow_patterns=[
                "config.json",
                "preprocessor_config.json",
                "model.bin",
                "tokenizer.json",
                "vocabulary.*",
            ],
            max_workers=2,
        )
    )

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
