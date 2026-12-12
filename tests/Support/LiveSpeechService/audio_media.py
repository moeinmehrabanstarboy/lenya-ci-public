from __future__ import annotations

SUPPORTED_AUDIO_MEDIA_TYPES = frozenset(
    {
        "audio/wav",
        "audio/x-wav",
        "audio/webm",
        "video/webm",
        "audio/ogg",
        "application/ogg",
        "audio/mpeg",
        "audio/mp3",
        "audio/mp4",
        "video/mp4",
        "audio/x-m4a",
        "application/octet-stream",
    }
)


def is_supported_audio_media_type(content_type: str | None) -> bool:
    if not isinstance(content_type, str):
        return False

    media_type = content_type.split(";", 1)[0].strip().lower()
    return media_type in SUPPORTED_AUDIO_MEDIA_TYPES
