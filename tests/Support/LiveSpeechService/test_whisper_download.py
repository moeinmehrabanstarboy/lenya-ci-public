from __future__ import annotations

import importlib.util
import sys
import unittest
from pathlib import Path

REPOSITORY_ROOT = Path(__file__).resolve().parents[3]
DOWNLOADER_PATH = REPOSITORY_ROOT / "scripts" / "download-whisper-model.py"
SPEC = importlib.util.spec_from_file_location("download_whisper_model", DOWNLOADER_PATH)
if SPEC is None or SPEC.loader is None:
    raise RuntimeError(f"Unable to load Whisper downloader from {DOWNLOADER_PATH}")
downloader = importlib.util.module_from_spec(SPEC)
sys.modules[SPEC.name] = downloader
SPEC.loader.exec_module(downloader)


HttpxConnectError = type(
    "ConnectError",
    (Exception,),
    {"__module__": "httpx"},
)


class WhisperDownloadRetryTests(unittest.TestCase):
    def test_connection_errors_retry_sequentially_and_keep_the_cache(self) -> None:
        calls: list[dict[str, object]] = []
        delays: list[float] = []
        expected_snapshot = Path(__file__).resolve().parent

        def fake_snapshot_download(**kwargs: object) -> str:
            calls.append(kwargs)
            if len(calls) == 1:
                raise HttpxConnectError("remote host reset the connection")
            return str(expected_snapshot)

        result = downloader.download_snapshot(
            fake_snapshot_download,
            sleep_fn=delays.append,
        )

        self.assertEqual(result, expected_snapshot)
        self.assertEqual(len(calls), 2)
        self.assertEqual(calls[0]["max_workers"], 1)
        self.assertEqual(calls[1]["max_workers"], 1)
        self.assertEqual(calls[0]["repo_id"], "Systran/faster-whisper-small")
        self.assertEqual(delays, [5])

    def test_windows_connection_reset_is_retryable(self) -> None:
        delays: list[float] = []
        calls = 0

        def fake_snapshot_download(**_kwargs: object) -> str:
            nonlocal calls
            calls += 1
            if calls == 1:
                raise OSError(10054, "An existing connection was forcibly closed")
            return str(Path(__file__).resolve().parent)

        downloader.download_snapshot(
            fake_snapshot_download,
            sleep_fn=delays.append,
        )

        self.assertEqual(calls, 2)
        self.assertEqual(delays, [5])

    def test_non_network_errors_are_not_retried(self) -> None:
        delays: list[float] = []
        calls = 0

        def fake_snapshot_download(**_kwargs: object) -> str:
            nonlocal calls
            calls += 1
            raise ValueError("invalid repository configuration")

        with self.assertRaisesRegex(ValueError, "invalid repository"):
            downloader.download_snapshot(
                fake_snapshot_download,
                sleep_fn=delays.append,
            )

        self.assertEqual(calls, 1)
        self.assertEqual(delays, [])

    def test_retry_limit_is_bounded_with_exponential_backoff(self) -> None:
        delays: list[float] = []
        calls = 0

        def fake_snapshot_download(**_kwargs: object) -> str:
            nonlocal calls
            calls += 1
            raise HttpxConnectError("connection reset")

        with self.assertRaises(HttpxConnectError):
            downloader.download_snapshot(
                fake_snapshot_download,
                sleep_fn=delays.append,
            )

        self.assertEqual(calls, downloader.MAX_DOWNLOAD_ATTEMPTS)
        self.assertEqual(delays, [5, 10, 20, 30, 30])


if __name__ == "__main__":
    unittest.main(verbosity=2)
