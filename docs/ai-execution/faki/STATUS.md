# FAKI — Lenya AI Experience Status

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Mission branch:** `feature/lenya-ai-experience-faki` (preserved after merge)
- **Documentation closeout branch:** `docs/faki-post-merge-closeout`
- **Integration branch:** `development`
- **PR:** [#137 — FAKI](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/137) — **Merged**
- **Merge timestamp:** 2026-12-13 21:41:50 UTC
- **Merge commit:** `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`
- **Development HEAD:** `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`
- **FAKI source branch HEAD:** `4c0894c2b18d066634be7ac4460530fa8a56a2e8` (retained; parent of the merge commit)
- **Main HEAD:** `e8a458e96ed9d49595469aaa0a87c5961a044729` (unchanged)

## Current status

- **Progress: 95%.** All implementation, PR, security, pre-merge verification and post-merge CI steps are complete. Remaining 5% is owner-machine acceptance: Windows/WAMP, microphone, Ollama/Qwen, RAG/citations and device performance.
- **Integration phase:** complete. PR #137 is closed as merged; no further merge is required for the implementation.
- Lenya remains the product/brand name; FAKI is the assistant persona.
- The original approved reference remains unchanged at the Juliet path. The byte-identical FAKI copy is preserved at `docs/ai-execution/faki/reference/lenya-ai-reference.webp`, with checksum/spec records.
- Text Chat, Voice Message and Live Voice are preserved. Voice modes do not expose transcript/reply text in the visible message body; the central bubble reflects assistant text only in Text Chat.
- The original avatar/stage/panels/controls and responsive behavior remain in place. Visual regression passed with **SSIM 0.99014** (threshold ≥0.98) at 1680×936 / DPR 1.
- Persian live voice is validated. In the exact PR-head run, HTTP Piper→Whisper WER was **0.105** and WebSocket WER was **0.333** (acceptance ≤0.55); ASR/TTS overlap, one-use ticket replay rejection and disconnect/reconnect passed.
- Real browser validation passed 11/11 accessibility/UI scenarios, the Laravel SSE/API path and the preview→approval→execute lifecycle for tools and forms.
- The current development resource-code generator changes were integrated into the FAKI branch before merge; the browser test verifies automatic `BR-<digits>` codes and no longer supplies a manual branch code.

## Verified CI evidence

| Area | Run | Result |
|---|---:|---|
| Full SQLite tests, frontend contracts, static checks, OpenAPI, build, migration rollback/reapply | 49166626480 | **Passed** |
| FAKI frontend, formatter, TypeScript, FAKI contracts and production build | 49166625249 | **Passed** |
| FAKI MySQL 8.4 CoreChat/voice persistence and private voice access | 49166625249 | **Passed** |
| FAKI visual browser / image comparison | 49166625249 | **Passed — SSIM 0.99014** |
| Real browser UI, accessibility, SSE/API and action/form lifecycle | 49166625124 | **Passed — 11/11 UI scenarios** |
| Persian HTTP and WebSocket ASR/TTS | 49166625135 | **Passed — HTTP WER 0.105, WebSocket WER 0.333** |
| Full MySQL 8.4 Laravel suite and migrations rollback/reapply | 49166625144 | **Passed** |
| Assistant 1 core and non-Moadian validation | 49166625176 / 49166625175 | **Passed** |
| Assistant 2 quality, payment and MySQL | 49166625147 | **Passed** |
| Assistant 3 Memory/RAG | 49166625578 | **Passed** |
| Assistant 4 and Juliet regression | 49166625240 / 49166625127 | **Passed** |
| Payment gateway | 49166625146 | **Passed** |
| Composer and npm dependency audit on PR | 49167357729 | **Passed** |
| Post-merge full tests on merge SHA | 49167670210 | **Passed** |
| Post-merge security audit on merge SHA | 49167670244 | **Passed** |
| Post-merge Persian voice on merge SHA | 49167670215 | **Passed** |
| Post-merge real browser validation on merge SHA | 49167670230 | **Passed** |
| Post-merge formatting validation on merge SHA | 49167670218 | **Passed** |
| Post-merge Full MySQL 8.4 suite + migration rollback/reapply | 49167670248 | **Passed** |

## Remaining owner-machine acceptance

These checks cannot be truthfully certified by hosted GitHub Actions:

1. Run the application on the owner's Windows/WAMP environment and verify the merged `development` code with the existing local database and safe backup procedures.
2. Check microphone permission and physical audio input/output with the actual browser and devices.
3. Verify local Ollama/Qwen inference, Persian voice latency and resource usage on the laptop.
4. Verify RAG citations and workspace/tenant data isolation against locally configured data.
5. Record hardware performance and any environment-specific issue before release approval.

`main` must remain unchanged until those checks and the user's separate release approval.

## Git safeguards

- No force-push, history rewrite, branch deletion or direct change to `main` was performed.
- PR #137 merged normally into `development`.
- The FAKI source branch and the historical Juliet branch are retained.
- The documentation-only post-merge closeout is isolated in `docs/faki-post-merge-closeout` and is proposed independently.
