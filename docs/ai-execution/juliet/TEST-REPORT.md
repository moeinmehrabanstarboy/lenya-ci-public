# Juliet — Test Report

## GitHub Actions validation

- Workflow run: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49074131668
- Tested head: 20acd12f92c4146965ed62c42989f2449fa5fcad.
- Overall result: **PASS**.
- A later evidence-only commit, bb19001703bf0d6e6730d49122a7fcb32a84893b, added screenshot comparison outputs without changing application code.

| Job / check | Result | Evidence |
|---|---|---|
| Private voice reply persistence and access isolation | PASS | Completed job 150954153012; private-conversation owner isolation and replay coverage |
| MySQL 8.4 voice persistence and ownership checks | PASS | Completed job 150954153249; VoiceMessageAudioTest.php on MySQL 8.4 |
| Frontend formatting and quality checks | PASS | Completed frontend job 150954153230 |
| TypeScript checks | PASS | Frontend job step: Run TypeScript checks |
| Juliet UI contracts | PASS | Frontend job step: Run Juliet UI contracts |
| Production asset build | PASS | Frontend job step: Build production assets |
| Authenticated browser screenshot | PASS | Visual job 150954153187; 1680×936, DPR1 |
| Mode switching | PASS | Text, Voice Message and Live Voice controls each selected with exact accessible names |
| Voice-mode transcript visibility | PASS | Voice Message composer/transcript content hidden; Live Voice transcript blocks limited to text mode |
| Desktop geometry assertions | PASS | Frame 1680×936; sidebar 286×936; stage 999×936; chat panel 395×936 |
| Tablet responsive assertion | PASS | 1024×768; no horizontal document overflow; primary regions remain present |
| Mobile responsive assertion | PASS | 390×844; no horizontal document overflow; primary regions remain present |
| Browser runtime errors | PASS | browser-errors.json is an empty array |
| Visual regression / SSIM | PASS | SSIM 0.99945; target ≥0.98 |
| Overlay / difference / geometry evidence | PASS | Committed in docs/ai-execution/juliet/visual-regression/ and uploaded as workflow artifact |

## Visual evidence

- reference.png
- current.png
- overlay.png
- difference.png
- geometry.json
- browser-errors.json
- comparison-report.md

Workflow artifact: juliet-ai-visual-regression (artifact ID 16659487322; 4,642,787 bytes; retained until 2027-01-12).

## Source-level security review

- API routes are grouped under AiApiSessionAuth and the ai-api throttle.
- Voice upload and replay resolve the conversation through ConversationAccess for the authenticated user.
- Only completed assistant messages are accepted for stored/replayed audio.
- Audio is written to the private local disk under a conversation/message-scoped path.
- Conversation history exposes only audio availability; storage path, MIME metadata, byte size and hash are withheld.
- Playback validates the exact expected path and uses private/no-store and nosniff headers.
- Automated tests reject cross-user access to private-conversation audio and verify persistence on SQLite and MySQL 8.4.

This is a scoped review, not a complete security certification. Workspace membership permutations, live voice ticket/session replay and origin behavior, broader secret/dependency audit and retention policy still require review.

## Not verified in this environment

- Actual local Ollama model response and full RAG/citation path.
- Real local ASR/TTS Python service reachability and Persian speech quality.
- A live WebSocket turn with an actual microphone and speaker.
- Full accessibility/axe audit, real-device matrix, CPU/memory profiling or 1000-user load testing.
- Final local WAMP acceptance by the owner.

## Reporting rule

Every claim above is tied to the exact workflow run and files committed to the Juliet branch. Do not infer local-service success from browser UI tests or mocked/isolated backend tests.
