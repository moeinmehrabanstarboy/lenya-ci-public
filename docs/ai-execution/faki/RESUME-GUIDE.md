# FAKI — Resume Guide

## Repository and branch

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-ai-experience-faki`
- Integration target: `development`
- Never push to or merge into `main`.
- Do not switch to or continue on the historical Juliet branch.

## Required recovery sequence

1. Read `STATUS.md`, `CHECKPOINT.md`, `TASKS.md`, `DECISIONS.md` and `TEST-REPORT.md`.
2. Verify the repository remote is the official URL.
3. Fetch current remote refs and inspect the actual FAKI branch HEAD.
4. Compare FAKI with `origin/development`; do not assume the checkpoint is current.
5. Inspect working-tree changes and preserve all user-created/untracked files.
6. Confirm the FAKI reference asset hash matches `reference/REFERENCE-CHECKSUM.txt`.
7. Inspect the remaining FAKI TODO/IN_PROGRESS tasks and verify code before trusting previous completion notes.
8. Continue from the first genuinely incomplete task.
9. After each implementation slice, run its tests and update STATUS, CHECKPOINT, TASKS, CHANGELOG, TEST-REPORT and SESSION-LOG.
10. Before PR/merge, check exact-head CI, security results, diff scope and development movement.

## Safe stop protocol

Before stopping: finish or safely cancel active operations; inspect changed files; do not commit incomplete unrelated changes; write the exact branch HEAD and working-tree state; list completed/incomplete work; record the last test and next command/action; do not force-push or delete any branch.

## Exact next task at bootstrap

Complete the initial governance/reference checkpoint, then update FAKI assistant identity in the existing React experience without changing Lenya product branding or the screenshot composition. Add tests proving FAKI identity and preserved three-mode behavior, then run the FAKI-specific GitHub Actions workflow on the exact branch commit.
