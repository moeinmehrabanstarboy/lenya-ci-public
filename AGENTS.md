# Repository Agent Instructions

## Branch governance (mandatory)

Before making any change, read `docs/coordination/branch-governance.md`.

These four branches are authorized for their respective assistant workstreams. One additional coordinator-owned integration candidate is authorized under the temporary exception below:

- Assistant 1 — payroll, insurance, tax, cheques and liquidity: `assistant-1-compliance-operations`
- Assistant 2 — manufacturing, costing, WIP and project accounting: `assistant-2-manufacturing-costing`
- Assistant 3 — subscriptions, billing, loyalty, messaging, APIs and integrations: `assistant-3-billing-customer-ux`
- Assistant 4 — shared operations, Store, Restaurant, Gaming, Hospitality and UX: `assistant-4-operations-vertical-ux`

Do not create new commits, switch work onto, or continue development on any other existing branch unless the project owner explicitly reassigns that branch in writing. Other branch refs are frozen historical, integration, verification, or review snapshots. A frozen branch is not automatically considered complete or safe to delete.

Rules:

1. Work only on the one assigned active branch. Do not switch to another assistant's branch.
2. Do not push commits to `main`. Do not merge any workstream PR without explicit project-owner approval.
3. All accepted work is integrated into `development` through a reviewed PR. Keep the source branch for audit/recovery.
4. Never delete, force-push, rename, or rewrite any existing branch unless the project owner explicitly authorizes that exact operation.
5. If the assigned branch is missing, diverged unexpectedly, or has an unclear checkpoint, stop and ask the coordinator; do not guess another branch.
6. Update the workstream progress/recovery checkpoint after each logical implementation step so a restarted assistant can resume safely.
7. Do not infer completion from a branch name, closed PR, or historical test result. Confirm the current branch head, comparison with `development`, exact-SHA validation, and owner acceptance.

## Coordinator-owned AI integration exception (2026-12-10)

The project owner explicitly authorized the coordinator to continue AI integration work on coordinator-owned branches. The sole active AI integration branch for this task is `coordinator/ai-integration-final-2026-12-10`, created from the validated four-assistant candidate head `0a20b4b1eca547a6fba325a0941fa65f4441b804`. Its scope is limited to reviewing, hardening, validating, documenting, and preparing the four-assistant AI integration for a reviewed PR into `development`. Existing `ai-*`, `verify/*`, and `security/*` source refs remain frozen historical/audit refs; do not add commits to them. Do not merge any PR or push to `development`/`main` without separate owner approval. Any follow-on coordinator branch requires an explicit owner instruction.

## Coordinator-only temporary integration exception (2026-12-08)

The project owner requested a repository-wide non-AI branch reconciliation into `development`. The coordinator may use `coordinator/moadian-development-reconciliation-2026-12-08` solely as a one-time integration candidate for Self-TSP PR #71, based on the then-current `development` head. This is not an additional active assistant development branch and does not authorize feature development by any assistant on that branch. Keep `assistant-1-moadian-self-tsp` as a frozen source/audit branch. The candidate must remain isolated until the exact candidate-head CI is green and it is merged only into `development`; `main` stays untouched. After the integration decision, freeze the coordinator candidate as history.
