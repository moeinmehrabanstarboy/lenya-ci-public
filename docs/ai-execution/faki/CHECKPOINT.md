# FAKI — Recovery Checkpoint

## Checkpoint identity

- Date: 2026-12-13
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Mission branch: `feature/lenya-ai-experience-faki` — preserved
- Integration branch: `development`
- Merged PR: #137
- Merge commit: `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`
- Current development HEAD at closeout start: `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`
- FAKI source branch HEAD: `4c0894c2b18d066634be7ac4460530fa8a56a2e8`
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729` — unchanged
- Documentation closeout branch: `docs/faki-post-merge-closeout`
- Current stage: post-merge documentation closeout and owner-machine acceptance

## Completed

1. FAKI assistant identity integrated in the existing Lenya AI experience; Lenya product branding retained.
2. The exact approved 1680×936 reference preserved at the original Juliet path and copied byte-for-byte into the FAKI reference folder.
3. Text Chat, Voice Message and Live Voice preserved, including hidden transcripts/reply text in audio modes.
4. The central speech bubble bound to the latest assistant text reply; generic guidance retained in voice modes.
5. FAKI frontend contracts, authenticated desktop/tablet/mobile browser checks, visual regression and a dedicated workflow added.
6. Persian WebSocket final ASR corrected to use VAD with a 600 ms silence boundary and 400 ms speech padding; partial ASR remains 400/120 ms.
7. Real Persian Piper/Faster-Whisper validation passed with HTTP WER 0.105 and WebSocket WER 0.333 on PR head; threshold remains ≤0.55.
8. ASR/TTS overlap, one-use ticket replay rejection, disconnect cleanup and reconnect passed.
9. Real browser UI/accessibility (11/11), SSE/API and preview→approval→execute action/form lifecycle passed.
10. FAKI MySQL 8.4 persistence/ownership and private voice access passed.
11. Shared Assistant 4 VAD contracts updated and formatted without removing or weakening tests.
12. Latest development business-resource code generation changes integrated; real browser test now verifies automatic `BR-<digits>` codes.
13. PR #137 merged into development; FAKI and historical Juliet branches remain.
14. PR security audit passed; post-merge security, tests, Persian voice, browser, formatting and full MySQL workflows all passed on the merge SHA.

## Exact post-merge CI results

All runs target merge SHA `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`:

- `tests`: run 49167670210 — success
- `security-audit`: run 49167670244 — success
- `ai-context-panel-format`: run 49167670218 — success
- `ai-persian-voice-validation`: run 49167670215 — success
- `ai-browser-validation`: run 49167670230 — success
- `operations-mysql`: run 49167670248 — success, including full Laravel suite and migration rollback/reapply

## Remaining

Only owner-machine acceptance remains: Windows/WAMP, local microphone/audio hardware, Ollama/Qwen, RAG citations and device performance. These are not accessible to hosted CI and must not be reported as passed.

## Resume procedure

1. Read `STATUS.md`, `TASKS.md`, `TEST-REPORT.md` and this file.
2. Verify current `development` and `main` refs before doing anything.
3. Preserve the FAKI source branch; do not resume development on the merged branch without a new scoped assignment.
4. Work on a new feature branch from the latest `development` for any new application change.
5. Keep `main` untouched until local acceptance and separate release approval.
