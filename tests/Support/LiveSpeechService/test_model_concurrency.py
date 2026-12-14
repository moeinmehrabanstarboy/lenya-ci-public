from __future__ import annotations

import threading
import unittest

from model_concurrency import ASR_MODEL_LOCK, TTS_MODEL_LOCK


class ModelConcurrencyLockTest(unittest.TestCase):
    def test_asr_and_tts_models_do_not_block_each_other(self) -> None:
        tts_entered = threading.Event()
        worker_error: list[BaseException] = []

        def run_tts() -> None:
            try:
                with TTS_MODEL_LOCK:
                    tts_entered.set()
            except BaseException as exc:  # surfaced in the main test thread
                worker_error.append(exc)

        with ASR_MODEL_LOCK:
            worker = threading.Thread(target=run_tts, daemon=True)
            worker.start()
            self.assertTrue(
                tts_entered.wait(timeout=1),
                "TTS must be able to run while ASR owns its model lock.",
            )

        worker.join(timeout=1)
        self.assertFalse(worker.is_alive(), "TTS lock worker did not finish.")
        self.assertEqual(worker_error, [])

    def test_calls_using_the_same_model_remain_serialized(self) -> None:
        entered = threading.Event()
        attempted = threading.Event()
        worker_error: list[BaseException] = []

        def run_second_asr() -> None:
            attempted.set()
            try:
                with ASR_MODEL_LOCK:
                    entered.set()
            except BaseException as exc:  # surfaced in the main test thread
                worker_error.append(exc)

        with ASR_MODEL_LOCK:
            worker = threading.Thread(target=run_second_asr, daemon=True)
            worker.start()
            self.assertTrue(attempted.wait(timeout=1))
            self.assertFalse(
                entered.wait(timeout=0.05),
                "Two ASR inference calls must not enter the model concurrently.",
            )

        worker.join(timeout=1)
        self.assertFalse(worker.is_alive(), "ASR lock worker did not finish.")
        self.assertTrue(entered.is_set())
        self.assertEqual(worker_error, [])


if __name__ == "__main__":
    unittest.main()
