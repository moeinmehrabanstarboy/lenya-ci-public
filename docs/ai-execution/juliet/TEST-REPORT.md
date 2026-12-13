# Juliet — Test Report

## Tested code revision

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Branch: feature/lenya-ai-experience-juliet
- Exact tested HEAD: 5cf34b62c245776b22a713f6181d057ff26307a0
- Date: 2026-12-13
- PR: #132 → development

## Persian speech recognition

| Test | Result | Evidence |
|---|---:|---|
| Direct Piper → Faster-Whisper (3 Persian phrases) | PASS; WER 0.105 | Workflow 49116308037 |
| Live WebSocket Piper/Faster-Whisper turn | PASS; WER 0.333, below ≤0.55 | Workflow 49116308037 |
| Final ASR latency | ~6,465 ms for the 9.76-second WebSocket sample | Workflow log diagnostic |
| ASR/TTS concurrency | PASS; TTS completed before final ASR | asr_tts_overlap=true |
| Ticket replay protection | PASS | replay_rejected=true |
| Disconnect/reconnect lifecycle | PASS | LIVE_WEBSOCKET_DISCONNECT overlap=true reconnect=true |

The final live decode now transcribes the complete explicitly bounded PCM utterance without a second VAD trim. Partial decoding retains VAD and the faster beam profile. The ASR prompt was reduced to a concise Persian business vocabulary list. The reported WER comes from Piper-generated reference speech in GitHub Actions; it does not guarantee identical results for every real speaker, microphone or room.

## Three-mode and frontend regression

- Legacy frontend contracts: **294 passed, 0 failed** in workflow 49116308092. The Live Voice contract test (subtest 95) passed after its assertion was aligned with transcript-hidden Live Voice behavior.
- Juliet-specific UI contracts: **18 passed, 0 failed** in workflow 49116308110.
- Production TypeScript/check/formatter/build steps: PASS in the Juliet frontend job.
- Responsive browser checks: PASS at 1680×936, 1024×768 and 390×844; no horizontal overflow.
- Authenticated browser/API and approval lifecycle: PASS in workflow 49116308125.
- Audio modes preserve their contracts: Text Chat remains visible/editable; Voice Message does not expose recognized transcript text; Live Voice hides recognized transcript and assistant message text while audio is played.

## Laravel, database and security validation

| Workflow | Result | Detail |
|---|---:|---|
| Full SQLite and frontend validation — 49116308092 | PASS | 1,176 PHP tests, 9,795 assertions, 13 skipped; 294 frontend contracts pass |
| Operations MySQL 8.4 — 49116308103 | PASS | 1,175 tests, 9,265 assertions, 1 skipped; migrations rollback/reapply pass |
| Juliet dedicated validation — 49116308110 | PASS | 4/4 jobs: frontend, private voice persistence/access, MySQL voice ownership, visual regression |
| Dependency vulnerability audit — 49116789281 | PASS | Composer audit: 0 vulnerabilities; npm audit: 0 vulnerabilities |
| Assistant 2 validation — 49116308171 | PASS | quality, security, payment and MySQL jobs all pass |
| Memory/RAG validation — 49116308086 | PASS | memory/workspace isolation, knowledge retrieval/citations and expiry workflow pass |

The live ticket tests cover signature, expiry, allowed origin, tenant/workspace scope and replay rejection. Private voice tests cover conversation ownership and Workspace membership. This is the automated scope exercised by the listed workflows, not a complete external penetration certification.

## Visual regression

- Workflow: 49116308110.
- Viewport: 1680×936, DPR 1.
- SSIM: **0.99945** (target ≥0.98).
- Measured layout: sidebar 286px; central stage 999px; chat panel 395px.
- Evidence: reference.png, current.png, overlay.png, difference.png, geometry.json, browser-errors.json and comparison-report.md under docs/ai-execution/juliet/visual-regression/.
- Tablet 1024×768 and mobile 390×844 overflow assertions passed.

## Not verified here

- The user's local WAMP microphone, local Python speech-service and real-device audio path.
- Local Ollama/Qwen inference, full RAG retrieval and citation acceptance on the owner's machine.
- CPU/memory profiling and repeated start/stop/interrupt testing on the actual laptop.
- A separate broad manual penetration assessment or formal third-party accessibility certification.
- Recognition performance for diverse real speakers, accents, microphones and noisy environments.

Do not infer local acceptance from GitHub-hosted Piper/Whisper tests or mocked/isolated browser state.
