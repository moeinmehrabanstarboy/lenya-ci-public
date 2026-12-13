# FAKI — Resume Guide

## Current task state — 2026-12-13

- Active repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/faki-dynamic-react-interface`.
- Active PR: #145 to `development`, currently Draft.
- Validated commit: `b6706777aada6572628d6b031bbe6724c7533491`.
- Exact-head FAKI, Juliet, broad SQLite/MySQL, real AI browser, Persian voice and push security checks passed.
- The runtime interface is React/HTML/CSS/SVG; the reference screenshot is comparison-only.
- The form catalogue panel race is fixed and covered by tests.
- `main` remains unchanged.

## Required recovery sequence

1. Read `STATUS.md`, `CHECKPOINT.md`, `TASKS.md`, `DECISIONS.md` and `TEST-REPORT.md`.
2. Verify the official repository and fetch current remote refs.
3. Inspect the actual branch HEAD and compare it with `development`; require behind_by = 0.
4. Inspect the exact-head CI and security results. Do not trust earlier run IDs if HEAD changed.
5. Mark PR #145 Ready only after required tests are green, then wait for its PR-level security audit.
6. Review the PR diff and merge into `development` only after all required gates pass.
7. Keep `main` unchanged until owner-machine acceptance.

## Safe stop protocol

Before stopping: finish or safely cancel active operations; inspect changed files; do not commit incomplete unrelated changes; write the exact branch HEAD and working-tree state; list completed/incomplete work; record the last test and next action; do not force-push or delete any branch.
