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
- [x] Use SVG/CSS overlays for animated and interactive elements.
- [x] Implement the sidebar and conversation panel layout.
- [x] Implement the central interaction area, waveform and microphone controls.
- [x] Establish responsive behavior without altering the desktop identity.
- [x] Run screenshot → overlay/diff → SSIM validation; target met.

## Phase 3 — Interaction-mode integration
- [x] Text Chat: preserve existing chat, streaming, history and error behavior.
- [x] Voice Message: add hidden-transcript presentation and persistent playable assistant audio history.
- [x] Integrate the existing Live Voice turn/session pipeline and hide transcript review in audio mode.
- [x] Wire assistant output-audio analysis to the avatar mouth animation.
- [x] Store and replay WAV replies behind authenticated conversation access.
- [ ] Verify actual local ASR, TTS and WebSocket services end to end with the owner's local configuration.

## Phase 4 — Performance and responsive refinement
- [x] Add cleanup for audio playback analysis and switched live audio sessions in the integrated code.
- [x] Add reduced-motion support and keyboard/focus behavior in the UI.
- [x] Verify 1680×936 desktop geometry, 1024×768 tablet and 390×844 mobile layout contracts.
- [ ] Profile CPU/memory and repeated start/stop/interrupt cycles on modest real devices.

## Phase 5 — Final validation and audit
- [x] Run frontend formatter and quality checks on the tested branch head.
- [x] Run TypeScript checks and Juliet UI contract tests.
- [x] Build production assets.
- [x] Run voice persistence and private-conversation access tests.
- [x] Run voice persistence tests against MySQL 8.4.
- [x] Run authenticated browser interaction, responsive and screenshot regression tests.
- [ ] Complete broader workspace/tenant isolation and live voice ticket/session/origin audit.
- [ ] Complete full dependency/secret and accessibility audit.
- [ ] Run real local ASR/TTS/Ollama/RAG/citation end-to-end validation.
- [ ] Run an explicit load/performance test if it remains in the agreed acceptance scope.
- [x] Inspect the exact-head GitHub Actions run; all four jobs passed.

## Phase 6 — Integration readiness
- [ ] Prepare a reviewed PR from this branch to development.
- [ ] Report exact branch head, test results, visual evidence and known limitations.
- [ ] Wait for explicit owner approval before any merge.
- [x] Keep main untouched pending local acceptance and separate release approval.

## Execution note

The tested code commit is 20acd12f92c4146965ed62c42989f2449fa5fcad. The workflow added only visual evidence in a subsequent commit bb19001703bf0d6e6730d49122a7fcb32a84893b. Current branch was 51 commits ahead and 0 behind development at the verified checkpoint. Do not infer local speech-service or full audit success from CI.
