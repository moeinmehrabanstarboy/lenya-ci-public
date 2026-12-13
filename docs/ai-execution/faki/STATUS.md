# FAKI — Lenya AI Experience Status

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Working branch:** `feature/lenya-ai-experience-faki`
- **Integration target:** `development`
- **Release branch:** `main` (must remain untouched until local acceptance and separate release approval)
- **Branch base:** `15092388a9464a4b58dc6d9e97e67c75087ace08`
- **Development sync:** Merge commit `7857c8828253cec08050caefa201a9f2b186df3c` incorporates `development` commit `d61a14b97975001745cdbad1e0c01b19c4c4ac47`.
- **Current audited HEAD before this shared-contract commit:** `851f09724a219e54a685fbaa52feb7238fd98bdd`
- **PR:** #137 → `development` (currently Draft; mark ready only after required checks pass)

## Current status

- **Progress: 90% (FAKI implementation, reference matching, API/browser/approval lifecycle, MySQL voice persistence and live Persian WebSocket validation completed; latest full-suite rerun, independent security audit, PR readiness and owner-machine acceptance remain).**
- **Current phase:** final regression validation and integration review.
- The previous Juliet experience was merged to `development` through PR #132. FAKI reuses the existing architecture and does not recreate a parallel AI system.
- Lenya remains the product/brand name; FAKI is the assistant persona.
- The original reference image remains unchanged at the Juliet path; the byte-identical FAKI copy is preserved at `docs/ai-execution/faki/reference/lenya-ai-reference.webp`.
- Text Chat, Voice Message and Live Voice remain intact. Voice modes keep transcripts/reply text out of the visible chat content; the center bubble shows live text only in Text Chat.
- The central speech bubble uses the latest assistant response. Desktop geometry, responsive widths and no-overflow assertions are covered by the browser visual suite.
- Latest recorded image comparison: **SSIM 0.99014** (acceptance ≥0.98) at 1680×936 / DPR 1. The updated visual job is running again on the latest head.
- The real AI browser workflow passed all 11 accessibility/UI scenarios, the Laravel SSE/API conversation flow and the real action/form preview→approval→execute lifecycle on the latest validation head.
- FAKI frontend formatting, lint, TypeScript, six FAKI contracts and production build passed. MySQL 8.4 CoreChat/voice persistence and private voice ownership passed in the dedicated FAKI validation.
- Full Persian voice validation now passes: HTTP Piper→Whisper aggregate WER **0.316**; live WebSocket WER **0.250** (threshold ≤0.55); ASR/TTS overlap, one-use ticket replay rejection, disconnect cleanup and reconnect all passed.
- The SQLite full quality job reported **293/295** shared frontend contracts on the previous validation head. Its two failures were stale assertions that required WebSocket VAD only for partial ASR. Those assertions are now updated to the validated final-decode policy (VAD always enabled; partial 400/120 ms, final 600/400 ms) and a fresh full-suite result is pending.
- The full repository MySQL 8.4 suite and the independent SQLite suite are being re-run after the shared contract correction.
- The independent `security-audit` job is **Skipped**, not Passed, because PR #137 is still Draft. It must run after the PR is marked ready for review.
- The new business-resource-code work from `development` is included in the FAKI branch via a normal two-parent merge commit. The shared real-actions browser test now expects generated `BR-<digits>` codes and no longer supplies a manual branch code.
- Local Windows/WAMP, microphone permissions, Ollama/Qwen, RAG/citations and laptop CPU/memory profiling still require owner-machine acceptance.
- `main` remains unchanged.

## Current verification evidence

| Area | Evidence | Result |
|---|---|---|
| FAKI Frontend / TypeScript / format / contracts / build | Dedicated FAKI run 49165299757 and PR run 49165304121 | Frontend passed; latest image/MySQL jobs being rechecked |
| Visual fidelity | Prior exact reference run | SSIM 0.99014; latest-head visual rerun pending |
| FAKI MySQL 8.4 CoreChat/voice persistence | Dedicated FAKI workflow | Passed in latest completed run; rerun pending after final sync |
| Private voice reply persistence / access isolation | Dedicated FAKI workflow | Passed |
| Real browser UI/accessibility | AI browser run 49165304122, job 151243336316 | Passed, including 11/11 browser scenarios |
| Real Laravel SSE/API and action/form lifecycle | AI browser run 49165304122, job 151243336316 | Passed |
| Persian HTTP Piper→Whisper | Voice run 49165304146, job 151242755011 | Passed; aggregate WER 0.316 |
| Persian WebSocket ASR/TTS, overlap, replay and disconnect | Voice run 49165304146, job 151242755011 | Passed; WER 0.250 ≤0.55 |
| Shared frontend contracts | General tests run 49165304125, job 151243429573 | 293/295 on old VAD contract; assertions updated, rerun pending |
| Full SQLite / MySQL | Tests run 49165304125; operations MySQL run 49165304109 | In progress at last inspection |
| Independent dependency audit | Security job on PR #137 | Skipped while PR is Draft; not a pass |
| Local WAMP / microphone / Ollama / RAG | Owner machine | Not run here |

## Remaining work

1. Re-run the complete frontend contract/SQLite suite and full MySQL suite after the VAD assertions are aligned.
2. Finish the latest-head FAKI visual and MySQL jobs and record the exact run IDs/results.
3. Re-check all PR workflows against the final FAKI head, including Persian voice and browser action/form lifecycle.
4. Mark PR #137 ready for review only after the above required checks are green; this will trigger the independent security audit.
5. Review the final PR diff and merge into `development` only after all required checks and security audit pass.
6. Keep `main` unchanged pending local acceptance and separate release approval.
7. Owner-side local WAMP/Ollama/audio/RAG/performance acceptance remains a release gate.

## Git safeguards

- No force-push, history rewrite, branch deletion or direct change to `main`.
- FAKI branch includes a normal merge commit from current `development`; it is 30 commits ahead and 0 behind at the audited head before this update.
- Historical Juliet/other feature branches remain preserved.
