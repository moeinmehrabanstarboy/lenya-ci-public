# Coordinator AI Integration — Resume Checkpoint

**Date:** 2026-12-10  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Active branch:** `coordinator/ai-integration-final-2026-12-10`  
**Integration target:** `development`  
**Release branch:** `main` (must remain untouched)

## Authorization and branch policy
The project owner explicitly authorized the coordinator to continue work on coordinator-owned branches. This branch is the sole active coordinator AI integration branch for this task. Existing `ai-*`, `verify/*`, and `security/*` refs remain frozen and preserved. No merges to `development` or `main` are authorized by this instruction.

## Starting point
The branch was created from the exact four-assistant candidate commit:
`0a20b4b1eca547a6fba325a0941fa65f4441b804`

At creation, that candidate compared to `development` as 464 commits ahead, 0 behind, with 172 changed files. Candidate PR #90 remains open as a historical/source review and was not modified.

## Changes completed on this branch
- Updated Assistant 4 validation workflow branch guards so the coordinator candidate runs the actual voice/UI and browser/accessibility jobs instead of silently skipping them.
- Updated `AGENTS.md` to record the temporary coordinator-owned AI integration exception.
- Updated `docs/coordination/branch-governance.md` to record the authorized branch, scope, frozen source refs, and owner-controlled merge boundary.
- Added this durable recovery checkpoint.

## Exact-SHA validation inherited from starting candidate
The first coordinator PR head initially skipped the Assistant 4 browser job because its workflow guard only allowed the frozen source branch names. This was identified during review and corrected in the coordinator branch; the next exact-head run must confirm that `ai-ui-voice` and `browser` both execute.
The starting candidate SHA `0a20b4b1eca547a6fba325a0941fa65f4441b804` had successful GitHub Actions:
- `tests` — success (SQLite suite: 1,046 tests, 8,480 assertions, 13 skipped).
- `operations-mysql` — success (MySQL 8.4: 1,045 tests, 7,992 assertions, 1 skipped).
- `security-audit` — success.
- `assistant1-core-validation` — success.
- `assistant-2-validation` — success.
- `assistant-3-memory-rag` — success.
- `assistant-4-validation` — success; browser/accessibility 8/8.
- Payment/Vandar and Non-Moadian checks — success.

These results apply to the starting candidate SHA only. The governance commits changed the branch head; CI must run again on the new exact head before any integration decision.

## Remaining engineering gates
1. Run and review CI for the exact current coordinator branch head.
2. Review full four-assistant code diff for security, tenancy isolation, migrations, route authorization, tool/action permission enforcement, and frontend regressions.
3. Add/verify an unmocked browser-to-real-API Action/Form lifecycle test.
4. Execute Persian ASR/TTS quality and latency validation on target hardware/provider.
5. Execute realistic load tests against the agreed 1,000-concurrent-user target and report P95/P99, error rates, and resource saturation.
6. Reconcile any findings, rerun exact-SHA checks, and update this checkpoint.

## Owner-controlled boundaries
- Do not push to or merge into `main`.
- Do not merge into `development` without separate explicit owner approval.
- Do not add commits to the frozen AI, verification, or security source branches.
- Do not delete, force-push, rename, or rewrite existing branches.
- Preserve PR #80, #81, #83, #84, #90, #91, and #101 until each is reviewed and explicitly dispositioned.

## Resume instruction
Continue from the current head of `coordinator/ai-integration-final-2026-12-10`. First fetch the latest branch head and workflow results; never rely on the inherited starting-SHA test results as proof of the current head.
