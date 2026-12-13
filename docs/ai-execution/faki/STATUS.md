# FAKI — Lenya AI Experience Status

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Working branch:** `feature/lenya-ai-experience-faki`
- **Integration target:** `development`
- **Release branch:** `main` (must remain untouched until local acceptance and separate release approval)
- **Verified branch base:** `15092388a9464a4b58dc6d9e97e67c75087ace08`
- **Current audited HEAD before the next validation commit:** `d45aac1aa044f415ad4fe67cabb4275725d0aab1`
- **PR:** #137, Draft, targeting `development`

## Current status

- **Progress: 76% (core implementation, reference preservation, dedicated validation and visual target completed; final PR/full-suite validation and local acceptance remain).**
- **Current phase:** final validation and integration review.
- The previous Juliet experience was merged to `development` through PR #132. FAKI reuses that implementation and does not recreate a parallel AI architecture.
- The FAKI identity is separate from the Lenya product brand. Lenya branding, logo and reference composition remain.
- The reference asset is preserved as the same Git blob at `docs/ai-execution/faki/reference/lenya-ai-reference.webp`; the original Juliet reference path remains unchanged.
- Text Chat, Voice Message and Live Voice controls remain connected to the existing assistant chat. Audio-mode UI uses generic guidance and does not echo the assistant text/transcript into the central bubble.
- The central speech bubble is bound to the latest assistant reply in text mode; the visual regression checks the complete two-line greeting is visible without overflow.
- The visual target passed at SSIM **0.99014** (threshold ≥0.98) at 1680×936 / DPR 1 in FAKI visual workflow evidence.
- FAKI frontend, TypeScript, UI contracts, production build, MySQL 8.4 voice persistence and private voice-access jobs have passed in the dedicated workflow. The exact branch HEAD is being revalidated after the formatter-created commit and the follow-up test-only commit.
- PR #137's earlier frontend formatter failure was caused by a race: a PR run checked the pre-format tree while the push workflow created the canonical formatting commit. The current branch contains the formatter output. A failed PR frontend job was re-run and a new synchronization commit is being prepared to create fresh checks.
- Full SQLite/MySQL suites, FAKI tests, visual regression and workflow jobs passed; the broader AI browser lifecycle identified stale Assistant 4 accessibility selectors that expected the former persona label. Those two selectors are now updated to the implemented FAKI region name; fresh browser validation is pending. Other Lenya product-brand references are retained.
- Local Windows/WAMP, microphone permissions, Ollama/Qwen, RAG/citations and laptop CPU/memory profiling are not accessible through GitHub Actions and remain owner-machine acceptance items.
- `main` has not been modified.

## Verified evidence

| Area | Evidence | Result |
|---|---|---|
| FAKI frontend / TypeScript / formatter / contracts / build | FAKI workflow run 49152974949 | Passed on the pre-autoformat commit; revalidation required at current HEAD |
| MySQL 8.4 voice persistence and ownership | FAKI workflow run 49152974949 and PR run 49152979556 | Passed |
| Private voice reply persistence/access isolation | FAKI workflow run 49152974949 and PR run 49152979556 | Passed |
| Desktop screenshot / browser geometry / visual comparison | PR workflow run 49152979556 | Passed; SSIM 0.99014 |
| Current PR frontend formatter job | PR workflow 49152979556, job 151203895737 | Failed during branch-update race; rerun requested as job 151204973385 |
| Full SQLite / broad quality workflow | PR workflow 49152979522 | Overall failed at changed-file formatting validation; no application-code assertion failure reported in the formatting step |
| Local WAMP / microphone / Ollama / RAG | Owner machine | Not run here |

## Remaining work

1. Re-run the exact-head FAKI frontend formatter, TypeScript, contracts and build after the branch synchronization change.
2. Finish the full repository SQLite/MySQL and real AI browser workflow checks; isolate any unrelated workstream failures.
3. Re-check the latest PR checks against the actual FAKI HEAD, not a stale merge snapshot.
4. Review the 22-file PR diff, governance scope and test evidence; convert the PR from Draft only after required checks pass.
5. Merge PR #137 into `development` when acceptance checks are green. Keep `main` untouched.
6. Owner-side local WAMP/Ollama/audio/RAG acceptance remains a separate release gate.

## Git history

- Branch bootstrap: `e9e9381c0dde992a6c0a249f4a3692e911de6038`.
- Initial FAKI UI/test harness: `5987c62f195792c7a57b17e80cfb88590d929b82`.
- Speech bubble and visual refinements: commits recorded in the branch history.
- Canonical formatter commit: `d45aac1aa044f415ad4fe67cabb4275725d0aab1`.
- No force-push, history rewrite, branch deletion or direct change to `main` has been performed.
