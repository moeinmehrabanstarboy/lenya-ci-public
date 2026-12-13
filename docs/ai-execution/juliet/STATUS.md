# Juliet — Lenya AI Experience Status

**Mission:** Rebuild /ai as the approved Lenya AI dashboard with Text Chat, Voice Message and Live Voice.
**Branch:** feature/lenya-ai-experience-juliet
**Integration target:** development
**Release branch:** main (must remain untouched)
**Development baseline:** 1a055fb3b576d4f8981b8d3f47810f20e152dc8a

## Current status

- Overall progress: **80%**. The dashboard, three interaction modes, private voice reply persistence, responsive interaction checks and visual regression pipeline are implemented. The exact-head GitHub Actions run is green.
- Current phase: implementation integrated; final runtime validation and broader security/performance audit remain.
- Completed: repository/branch governance, exact reference asset verification, dashboard shell, text/voice interaction wiring, transcript-free audio-mode rendering, private reply audio history, automated responsive checks and visual regression evidence.
- In progress: real local ASR/TTS/WebSocket runtime verification, broader workspace/tenant isolation review, audio lifecycle/performance checks, and final integration readiness.
- Not started: pull request creation and owner review/approval.

## Verified repository facts

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Development HEAD remains: 1a055fb3b576d4f8981b8d3f47810f20e152dc8a.
- Main HEAD remains: e8a458e96ed9d49595469aaa0a87c5961a044729.
- Juliet HEAD at this checkpoint: bb19001703bf0d6e6730d49122a7fcb32a84893b.
- Juliet branch is **51 commits ahead / 0 behind** development.
- No Juliet pull request exists yet.
- Original reference: docs/ai-execution/juliet/lenya-ai-reference.webp; WebP, 1680×936, 274,366 bytes, SHA-256 58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e.
- Original reference binary and main branch were not modified.

## Implemented experience

- /ai renders the Lenya AI experience shell around the approved reference image.
- Text Chat, Voice Message and Live Voice are separate interaction modes.
- Voice Message submits recognized speech without exposing its transcript in the UI and produces a persistent assistant audio reply for later playback.
- Live Voice uses the existing live-voice session pipeline; transcript display is limited to text mode.
- Assistant output audio level is analyzed to drive the SVG mouth animation; playback cleanup stops animation/audio analysis.
- Voice replies are stored on the private local disk under a conversation/message-scoped path. The API rechecks conversation access and completed assistant-message ownership before upload or replay; raw storage paths are not returned in conversation history.

## Verified visual result

- GitHub Actions run: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49074131668
- Tested code head: 20acd12f92c4146965ed62c42989f2449fa5fcad.
- All four jobs passed: frontend, MySQL 8.4 voice persistence/ownership, private voice persistence/access isolation, and 1680×936 browser/visual validation.
- Screenshot comparison SSIM: **0.99945** (acceptance target ≥0.98).
- Measured viewport: 1680×936 at DPR 1.
- Measured layout: sidebar 286px; central stage 999px; conversation panel 395px.
- Responsive browser assertions passed at 1024×768 and 390×844.
- Evidence is committed under docs/ai-execution/juliet/visual-regression/.
- browser-errors.json is an empty array.

## Remaining work / limitations

1. Exercise the real local ASR, TTS and WebSocket services with the owner's WAMP/Ollama/voice environment. GitHub CI does not prove that the local Python speech services are configured or reachable.
2. Complete the broader tenant/workspace-membership and live-voice session authorization review; current automated coverage proves private-conversation voice upload/replay isolation and MySQL persistence, not every workspace/tenant permutation.
3. Complete resource/performance checks for microphone permission, stream/socket shutdown, playback interruption and reduced-resource devices. Browser responsive assertions are not a full device-performance benchmark.
4. Re-run exact-head checks after any further code changes, then prepare a reviewed PR to development. Do not merge without explicit owner approval.

## Latest checkpoint

- Functional test fix: 20acd12f92c4146965ed62c42989f2449fa5fcad (disambiguate the Voice Message mode locator).
- Visual evidence commit: bb19001703bf0d6e6730d49122a7fcb32a84893b.
- The evidence commit adds generated reports/images; all test jobs passed on 20acd12.
- Next: finish local speech-runtime and broader security review, then prepare the PR. Keep development and main unchanged.
