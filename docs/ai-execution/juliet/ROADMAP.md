# Juliet — Lenya AI Experience Roadmap

## Phase 0 — Repository and mission setup
- [x] Verify the specified public repository and write permission.
- [x] Verify the current development branch baseline.
- [x] Resume the owner-assigned Juliet branch.
- [x] Register the exact branch and scope in repository governance.
- [x] Verify the original reference image exists in the canonical repository path and matches its recorded SHA-256.
- [x] Confirm the mission checkpoint documents exist.

## Phase 1 — Reference intake and visual specification
- [x] Preserve the exact original 1680×936 WebP in the repository without rewriting it.
- [x] Record the dashboard reference-viewport geometry.
- [x] Map sidebar, central character stage, conversation panel and mode dock bounds.
- [x] Capture the authenticated /ai page at the reference viewport.
- [x] Generate screenshot, overlay, pixel-difference and SSIM evidence.
- [x] Verify SSIM against the ≥0.98 target (observed 0.99945).

## Phase 2 — Dashboard visual reconstruction
- [x] Build the dashboard shell to match the supplied 1680×936 reference.
- [x] Preserve the reference character identity and composition using the committed static image base.
- [x] Use SVG/CSS overlays for small animated and interactive elements.
- [x] Implement the sidebar and conversation panel layout.
- [x] Implement the central interaction area, waveform and microphone controls.
- [x] Establish responsive behavior without altering the desktop identity.
- [x] Run screenshot → overlay/diff → SSIM validation; target met.

## Phase 3 — Interaction-mode integration
- [x] Text Chat: preserve existing chat, streaming, history and error behavior.
- [x] Voice Message: add hidden-transcript presentation and persistent playable assistant audio history.
- [x] Integrate the existing Live Voice turn/session pipeline and hide recognized transcript text in audio mode.
- [x] Improve Persian Live Voice ASR: concise domain prompt and full-utterance final decode without a second VAD trim.
- [x] Validate real Piper/Faster-Whisper HTTP and WebSocket recognition (direct WER 0.105; WebSocket WER 0.333).
- [x] Wire assistant output-audio analysis to the avatar mouth animation.
- [x] Store and replay WAV replies behind authenticated conversation access.
- [ ] Verify the user's actual local WAMP/Python microphone, ASR and TTS configuration end to end.

## Phase 4 — Performance and responsive refinement
- [x] Add cleanup for audio playback analysis and switched live audio sessions in the integrated code.
- [x] Add reduced-motion support and keyboard/focus behavior in the UI.
- [x] Verify 1680×936 desktop geometry, 1024×768 tablet and 390×844 mobile layout contracts.
- [ ] Profile CPU/memory and repeated start/stop/interrupt cycles on the owner's actual device.

## Phase 5 — Final validation and audit
- [x] Run frontend formatter and quality checks on the tested branch head.
- [x] Run TypeScript checks and Juliet UI contract tests (18/18).
- [x] Build production assets.
- [x] Run legacy frontend contract suite (294/294), including the updated Live Voice hidden-transcript assertion.
- [x] Run voice persistence and private-conversation access tests.
- [x] Run voice persistence tests against MySQL 8.4 (1,175 passed, 1 skipped).
- [x] Run authenticated browser interaction, responsive and screenshot regression tests.
- [x] Verify signed Live Voice ticket origin/signature/expiry/replay protections and private/workspace audio access in automated tests.
- [x] Run Composer and npm vulnerability audits (0 vulnerabilities reported by each).
- [ ] Complete a separate manual deployment/penetration review beyond the automated test scope.
- [ ] Run real local ASR/TTS/Ollama/RAG/citation validation on the owner's machine.
- [ ] Profile physical-device performance and run any further load test required by local acceptance.

## Phase 6 — Integration readiness
- [x] Prepare PR #132 from this branch to development.
- [x] Report exact branch head, test results, visual evidence and known limitations.
- [x] Receive explicit owner instruction to merge after the requested validation passes.
- [x] Keep main untouched pending local acceptance and separate release approval.

## Execution note

- Validated source HEAD: 5cf34b62c245776b22a713f6181d057ff26307a.
- PR #132 targets development; it was 114 commits ahead / 0 behind at validation.
- Exact-HEAD workflow evidence and remaining limitations are recorded in STATUS.md and TEST-REPORT.md.
- GitHub-hosted real Piper/Faster-Whisper results do not prove the owner's local WAMP/Ollama/RAG setup.
