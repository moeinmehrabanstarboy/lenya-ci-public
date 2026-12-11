"""Independent synchronization for the separate local ASR and TTS models."""

from threading import RLock

# Each model is serialized against concurrent use of itself, while ASR and TTS
# may run at the same time during an active bidirectional voice session.
ASR_MODEL_LOCK = RLock()
TTS_MODEL_LOCK = RLock()
