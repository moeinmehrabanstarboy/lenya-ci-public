# Juliet — Changelog

## 2026-12-13 — Persian WebSocket ASR, legacy test alignment and full validation

- Corrected the Persian Live Voice decode path to process the entire explicitly bounded PCM utterance on final transcription; retained VAD for partials.
- Replaced the overly prompt-heavy Whisper hint with concise Persian product/business vocabulary to reduce prompt-induced repeated-word hallucinations.
- Kept a faster partial decoding profile and a higher-accuracy final profile.
- Verified the real Piper/Faster-Whisper direct sample set at WER 0.105 and the real WebSocket turn at WER 0.333 (acceptance limit ≤0.55).
- Updated legacy Live Voice UI contracts to assert hidden recognized text during Live Voice while preserving editable Text Chat behavior. The full legacy frontend contract suite passed 294/294.
- Re-ran exact-HEAD SQLite, MySQL 8.4, authenticated browser/API, Juliet visual, dependency security, Assistant 2 and Memory/RAG workflows; all applicable jobs passed.
- MySQL 8.4 suite: 1,175 passed, 1 skipped, 9,265 assertions. SQLite suite: 1,176 tests, 13 skipped, 9,795 assertions.
- Dependency audit: Composer and npm each reported 0 vulnerabilities.
- Visual regression: SSIM 0.99945 at 1680×936; tablet and mobile overflow contracts passed.
- Evidence: code HEAD 5cf34b62c245776b22a713f6181d057ff26307a; runs 49116308037, 49116308092, 49116308103, 49116308110, 49116308125, 49116789281, 49116308171 and 49116308086.
- Updated mission status and test register. Owner-side local WAMP/Ollama/RAG acceptance and physical-device performance profiling remain explicitly unverified.
- PR #132 is ready and mergeable into development following the owner's explicit instruction. main remains untouched.

## Previous verified implementation checkpoint

- Recovered the branch and confirmed the dashboard shell, Text Chat, Voice Message, Live Voice integration, persisted private assistant audio, SVG mouth animation and browser regression coverage.
- Corrected Playwright selectors with exact accessible-name matching in tests/Browser/Juliet/ai-experience.visual.mjs.
- Earlier successful dedicated visual run reported SSIM 0.99945 and verified authenticated browser interaction, responsive layouts and no runtime errors.
- Source review confirmed API session authentication/throttling, conversation-scoped access, completed-assistant-message restriction, private-disk storage, hidden storage metadata and private/no-store replay headers.
- Original reference image remains preserved unchanged at docs/ai-execution/juliet/lenya-ai-reference.webp.
