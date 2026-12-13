# Juliet — Lenya AI Experience Status

**Mission:** Deliver the approved Lenya AI experience on /ai with Text Chat, Voice Message and Live Voice.
**Repository:** moeinmehrabanstarboy/lenya-ci-public
**Working branch:** feature/lenya-ai-experience-juliet
**Integration target:** development
**Release branch:** main (protected; no changes permitted)
**Development baseline:** 1a055fb3b576d4f8981b8d3f47810f20e152dc8a

## Current status

- **Progress: 85%.** The reference dashboard, three interaction modes, private voice reply persistence, real Persian Piper/Faster-Whisper round-trip validation, responsive/visual regression and Workspace audio isolation are implemented. Exact-HEAD browser/CI revalidation, wider security/performance review and owner-side local acceptance remain.
- Last fully green Juliet dedicated run: 49076439525 on code commit 28c7631d8246278112cec1ce19da3f1b05e16f7a; all four jobs passed.
- Last fully green real Persian speech run: 49076235831 on commit b4cc68c5df07c49f1090592804d41fc1ab5e856e. A detailed successful run recorded live WebSocket WER 0.333 and direct Piper-to-Whisper WER 0.105.
- Latest branch HEAD before this checkpoint: a50c5ad47f1f234ad27a4a29a5fa75f7f218d927. It contains the latest microphone/status, mobile history, accessible brand and browser-contract fixes, followed by repository formatting.
- Those recent UI/browser fixes have not yet completed a green exact-HEAD run. A bot-authored formatter commit caused some GitHub Actions PR workflows to report action_required; this checkpoint is authored on the working branch to trigger a clean validation cycle.

## Verified repository facts

- Juliet is 82 commits ahead / 0 behind the recorded development baseline.
- PR #132 is open as Draft, targeting development. It is not merged and is not authorized to merge.
- development remains at 1a055fb3b576d4f8981b8d3f47810f20e152dc8a.
- main remains at e8a458e96ed9d49595469aaa0a87c5961a044729.
- Neither protected branch was changed.
- Original reference: docs/ai-execution/juliet/lenya-ai-reference.webp; WebP, 1680x936, 274366 bytes; SHA-256 58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e. The original binary is preserved unchanged.

## Implemented experience

- /ai uses the approved character-centered dashboard composition with the original reference image and SVG/CSS interactive overlays.
- Text Chat, Voice Message and Live Voice are independently selectable.
- Text-mode push-to-talk transcribes into an editable text draft; Voice Message records without exposing the recognized transcript in the UI; Live Voice uses the existing session pipeline.
- Assistant WAV responses persist in private storage and can be replayed from history through authenticated, conversation-scoped access.
- Active Workspace members can replay Workspace-scoped audio; a tenant member without Workspace membership is denied.
- Signed Live Voice tickets use HMAC validation, origin checks, short expiry and one-time/replay protection.
- Assistant output-audio energy drives the SVG mouth animation; playback/session cleanup stops audio analysis.
- Recent UI fixes restore text-mode microphone access, show active microphone/ASR status, expose mobile conversation history while the chat is empty, derive the brand accessible name from visible text, and keep the live-voice test aligned with the explicit mode switch.

## Verified visual and voice results

- Reference viewport: 1680x936, DPR 1.
- Measured layout: sidebar 286px, central character stage 999px, conversation panel 395px.
- Last fully green screenshot comparison: SSIM 0.99945, above the >=0.98 acceptance threshold; tablet 1024x768 and mobile 390x844 no-horizontal-overflow checks passed.
- Real Persian speech workflow uses Piper fa_IR-mana-medium and Faster-Whisper medium; the successful live test verified concurrent ASR/TTS, WAV output, ticket replay rejection and reconnect/session lifecycle.
- SQLite and MySQL 8.4 coverage verifies private audio persistence/ownership and Workspace membership isolation.

## Remaining work / limitations

1. Re-run the complete browser/axe, microphone permission, mobile-history and Live Voice interaction matrix against the current exact branch HEAD. The last browser validation on the earlier cd41a7c checkpoint failed before the latest UI fixes were committed; it is not evidence that the present HEAD passes.
2. Re-run all branch and PR workflows on the current HEAD. Do not treat action_required runs on bot-authored commits as green.
3. Complete the broader tenant/Workspace-membership and live-session origin/ticket security review beyond the existing private/workspace audio tests.
4. Complete accessibility audit, real-device CPU/memory profiling, repeated start/stop/interrupt checks and any agreed concurrency/load test.
5. Owner-side local WAMP/Ollama/RAG/citation acceptance remains required; GitHub-hosted Piper/Whisper tests do not prove the user's local Python/Ollama services are configured.

## Checkpoint governance

- Keep working only on feature/lenya-ai-experience-juliet.
- Keep PR #132 Draft until exact-HEAD validations and owner-side acceptance are complete.
- Never merge into development or main without explicit owner approval.
- Preserve all existing features, branches and reference assets.
