# FAKI — Lenya AI Experience Status

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Original implementation branch:** `feature/lenya-ai-experience-faki` (historical; PR #137 was merged into `development`).
- **Active follow-up branch:** `feature/faki-dynamic-react-interface`.
- **Integration target:** `development`.
- **Active PR:** [#145 — replace screenshot shell with interactive React UI](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/145) (open Draft; do not mark ready until all required checks are green).
- **Current audited HEAD:** `3b6ec447f45cc9868ba664ea63cf891f1ef1ccd6`.
- **Development HEAD at checkpoint:** `b449e2a968fca404c2b336e6453143e465cd4b78`; branch comparison is 22 ahead / 0 behind.
- **Release branch:** `main`; HEAD `e8a458e96ed9d49595469aaa0a87c5961a044729` remains unchanged.

## Current follow-up — DOM-driven React interface correction (2026-12-13)

- The runtime full-page reference image was removed from `/ai`; the approved image remains in documentation as a comparison-only asset.
- The sidebar, labels and icons render as real React buttons/links. The assistant, tools, memory and automation options update React state and show the corresponding panel. Settings links to the existing appearance settings page.
- The sidebar, navigation and mode controls are visible HTML/SVG/CSS elements; screenshot-overlay opacity rules and screenshot-positioned invisible controls were removed.
- The center stage is now an inline SVG/React character illustration with a dynamic speech bubble and visible Text Chat, Voice Message and Live Voice controls.
- Tools are loaded from the existing permission-filtered `/api/ai/v1/tools` endpoint. The automation panel separates write operations and explicitly communicates the preview/approval requirement. Existing authorized forms remain available as operational templates.
- Memory and knowledge uses the existing real memory/knowledge panel; no duplicate data or action APIs were introduced.
- Catalogue fetches are guarded per Workspace to avoid repeated requests when a user has no available forms or tools.
- **Implementation status:** committed to the active branch. **Validation status:** exact-head FAKI, browser, MySQL and general CI workflows are pending/queued; this is not yet a merge-ready result.
- **PR #145 remains Draft.** Its independent dependency/security audit is currently skipped because of Draft status; a skipped audit is not a pass.
- Do not merge until the latest exact-head checks and the independent security audit pass. Keep `main` untouched.

## Historical status at the original PR #137 checkpoint

- **Progress: 92% (implementation, reference match, API/browser/action lifecycle and live Persian WebSocket correction are complete; exact-head full-suite/security validation and owner-machine acceptance remain).**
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
- The SQLite full quality job reported **293/295** shared frontend contracts on the previous validation head. Its two failures were stale assertions requiring WebSocket VAD only for partial ASR. Both assertions now require VAD for partial and final decode (partial 400/120 ms, final 600/400 ms). Oxfmt has now canonically formatted the changed contract file in commit `baed7fd3`; a manual synchronization commit is being added to re-trigger the PR workflows after the bot-created commit caused `action_required` checks.
- The full repository MySQL 8.4 suite and the independent SQLite suite are being re-run after the shared contract correction.
- The independent `security-audit` job is **Skipped**, not Passed, because PR #137 is still Draft. It must run after the PR is marked ready for review, once the refreshed required checks are green.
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
| Shared frontend contracts | General tests run 49165304125, job 151243429573 | 293/295 on old VAD contract; assertions updated and formatted; exact-head rerun pending |
| Full SQLite / MySQL | Tests run 49165304125; operations MySQL run 49165304109 | In progress at last inspection |
| Independent dependency audit | Security job on PR #137 | Skipped while PR is Draft; not a pass |
| Local WAMP / microphone / Ollama / RAG | Owner machine | Not run here |

## Historical remaining work from PR #137

1. Re-run the complete frontend contract/SQLite suite and full MySQL suite after the VAD assertions are aligned.
2. Finish the latest-head FAKI visual and MySQL jobs and record the exact run IDs/results.
3. Re-check all PR workflows against the final FAKI head, including Persian voice and browser action/form lifecycle.
4. Mark PR #137 ready for review only after the above required checks are green; this will trigger the independent security audit.
5. Review the final PR diff and merge into `development` only after all required checks and security audit pass.
6. Keep `main` unchanged pending local acceptance and separate release approval.
7. Owner-side local WAMP/Ollama/audio/RAG/performance acceptance remains a release gate.

## Git safeguards

- No force-push, history rewrite, branch deletion or direct change to `main`.
- FAKI branch includes a normal merge commit from current `development`; it is 32 commits ahead and 0 behind at this checkpoint.
- Historical Juliet/other feature branches remain preserved.


## Latest checkpoint — 2026-12-13

- Latest FAKI branch HEAD after auto-format: `baed7fd32bd08329b2ca62c55e5d373fae81923c`.
- Canonical formatter commit `baed7fd3` changed only `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`, applying two Oxfmt line wraps to the final VAD assertions.
- GitHub PR checks associated with that Bot-authored formatter commit show `action_required`; the feature branch needs a normal manual follow-up commit so GitHub re-runs checks against the canonical tree.
- The previous exact-head real Persian run passed: HTTP aggregate WER 0.316; WebSocket WER 0.250; ASR/TTS overlap, replay rejection and disconnect/reconnect passed.
- The previous real browser job passed 11/11 accessibility scenarios, real SSE/API response and action/form approval lifecycle.
- The previous full SQLite suite had 293/295 because of the VAD assertions now corrected. Do not report the latest full SQLite or full MySQL suite as green until fresh runs finish.
- `development` is `d61a14b97975001745cdbad1e0c01b19c4c4ac47`; FAKI is 32 ahead / 0 behind. `main` remains `e8a458e96ed9d49595469aaa0a87c5961a044729`.
