# Lenya Branch Governance and Active Workstreams

**Audit date:** 2026-12-10 (UTC)  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Integration branch:** `development`  
**Release branch:** `main`  
**Status:** Four active workstream branches are authorized. Every other existing branch is frozen for new development. Assistant 4 was reassigned to its v2 branch with project-owner approval.

## 1. Authorized active branches

Only the following branches may receive new assistant development work:

| Assistant | Responsibility | Authorized branch | Current PR |
|---|---|---|---|
| 1 | Payroll, insurance, tax, cheques, bank reconciliation and liquidity | `assistant-1-compliance-operations` | No open PR at audit time |
| 2 | Manufacturing, factory, costing, WIP and project accounting | `assistant-2-manufacturing-costing` | No open PR at audit time |
| 3 | Subscription/billing, loyalty, messaging, APIs and integrations | `assistant-3-billing-customer-ux` | Draft PR #68 |
| 4 | Shared operations, Store, Restaurant, Gaming, Hospitality and UX | `assistant-4-operations-vertical-ux-v2` | Draft PR #104 |

The four workstream branches are distinct and must not be used by another assistant.

The project owner explicitly authorized the new Assistant 4 branch `assistant-4-operations-vertical-ux-v2`, created directly from `development` HEAD `6dd1aa82c28366068237c1ae730ca42c3d38c676`. It replaces the prior Assistant 4 branch for new work. The previous branch remains preserved and frozen.

## 2. Frozen branches

Every branch in this repository other than the four authorized branches above, `development`, and `main` is **FROZEN / NOT AUTHORIZED FOR NEW DEVELOPMENT**.

This includes (but is not limited to) branches with prefixes/names such as:
- `ai-*`
- `another-ai`
- `assistant-*` other than the four exact authorized branch names
- `feat/*`, `feature/*`, `fix/*`, `ci/*`
- `integration/*`, `review/*`, `verify/*`, `workspace/*`, and `workspace-validation/*`

Do not:
- check out a frozen branch to continue feature work;
- commit or push new work to a frozen branch;
- create a new PR from a frozen branch without explicit coordinator reassignment;
- assume a branch is complete merely because its PR is closed or its name sounds historical.

If new work is assigned, use the exact authorized branch in this registry. If a new branch is genuinely required, the coordinator must first update this registry and `AGENTS.md`.

## 3. Known completed/integrated legacy work branches

At the 2026-12-06 audit, comparison against `development` reported zero commits ahead for these older assistant branches, meaning their branch history was already contained in `development`:

- `assistant-1-payroll-tax-banking`
- `assistant-2-manufacturing-project-accounting`
- `assistant-2-finance-billing`
- `assistant-3-customer-data-integrations`

These are historical source refs, not active work branches. Preserve them as audit/recovery history.

## 4. Frozen branches that are not confirmed complete

Some non-active branches still contain unique commits or have diverged from `development`. They are frozen, but must not be labelled complete or deleted without an explicit review. Examples confirmed during the audit:

- `assistant-1-platform-security-ci` — 17 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-3-specialized-backend` — 91 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-4-vertical-ux` — 42 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-4-operations-vertical-ux` — 328 commits ahead and 703 behind `development` HEAD `6dd1aa82c28366068237c1ae730ca42c3d38c676`; PR #67 is closed without merge. Preserve this branch unchanged; do not resume development on it.

Their unique work must be reconciled by the coordinator before any future integration decision. Do not resume work on them.

## 5. Pull request state at audit time

Current PR status at this governance update:

- PR #67 — Assistant 4 — closed without merge; its head branch `assistant-4-operations-vertical-ux` is frozen and preserved.
- PR #68 — Assistant 3 — Draft — `assistant-3-billing-customer-ux` → `development`.
- PR #104 — Assistant 4 v2 — Draft — `assistant-4-operations-vertical-ux-v2` → `development`; exact-head CI and coordinator review are pending.

Do not merge any workstream PR without coordinator review and explicit project-owner approval.

## 6. Meaning of "frozen" and branch retention

Git branches do not have an Open/Closed state like pull requests. In this repository, **FROZEN** is the governance status that means no new development is permitted on that ref.

This freeze is recorded in repository instructions and this registry. It is not a GitHub server-side write lock. The available repository connection did not expose a branch-protection/ruleset operation, so no technical push restriction is claimed.

Do not delete, force-push, rename, or rewrite any frozen branch. Preserve all unmerged and diverged work until it has been reviewed and explicitly dispositioned by the project owner. A branch may be considered integrated only after comparison confirms it has no unique commits relative to `development`; a closed PR alone is not sufficient proof.

## 7. Required start-of-task procedure

Every assistant must:

1. Read `AGENTS.md` and this file before touching Git.
2. Confirm its assigned responsibility and exact authorized branch.
3. Confirm the current remote branch head and compare it with `development`.
4. Refuse to continue on any frozen branch; report the mismatch and ask the coordinator for reassignment.
5. Keep all changes within its assigned branch and open/update a PR to `development` when appropriate.
6. Maintain its durable progress/recovery checkpoint after each logical step.

**Owner-controlled release boundary:** `main` remains protected from assistant development. No assistant may merge to or push to `main`.

## 8. One-time coordinator integration exception — Self-TSP (2026-12-08)

At the project owner's request to reconcile all non-AI branches into `development`, the coordinator created `coordinator/moadian-development-reconciliation-2026-12-08` from development HEAD `809db4b57c62fabd4b1579e72e5e9a31207a279a`. Its sole purpose is to construct and validate a reconciled Self-TSP integration candidate from PR #71. It is not an active assistant feature branch and must not be used for ongoing development. The source branch `assistant-1-moadian-self-tsp` remains preserved and frozen. The candidate must not be merged until exact-HEAD CI passes; any accepted changes go only to `development`. `main` remains untouched. External protocol conformance and production key/provider approvals remain separate blockers; sending defaults stay disabled.
