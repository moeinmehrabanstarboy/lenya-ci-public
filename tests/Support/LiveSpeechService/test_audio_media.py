from __future__ import annotations

import unittest

from audio_media import is_supported_audio_media_type


class AudioMediaTypeTests(unittest.TestCase):
    def test_browser_webm_audio_and_container_mime_types_are_supported(self) -> None:
        self.assertTrue(is_supported_audio_media_type("audio/webm"))
        self.assertTrue(is_supported_audio_media_type("video/webm"))
        self.assertTrue(
            is_supported_audio_media_type("audio/webm; codecs=opus")
        )
        self.assertTrue(
            is_supported_audio_media_type("video/webm; codecs=opus")
        )

    def test_supported_mime_types_match_the_laravel_provider_mapping(self) -> None:
        for content_type in (
            "audio/wav",
            "audio/x-wav",
            "audio/mpeg",
            "audio/mp3",
            "audio/mp4",
            "video/mp4",
            "audio/ogg",
            "application/ogg",
            "audio/x-m4a",
            "application/octet-stream",
        ):
            with self.subTest(content_type=content_type):
                self.assertTrue(is_supported_audio_media_type(content_type))

    def test_unknown_and_malformed_mime_types_are_rejected(self) -> None:
        for content_type in (
            None,
            "",
            "application/json",
            "video/mpeg",
            "text/plain",
        ):
            with self.subTest(content_type=content_type):
                self.assertFalse(is_supported_audio_media_type(content_type))


if __name__ == "__main__":
    unittest.main()
