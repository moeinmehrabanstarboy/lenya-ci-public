# Lenya Branch Governance and Active Workstreams

**Audit date:** 2026-12-10  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Integration branch:** `development`  
**Release branch:** `main`  
**Status:** Four assistant workstream branches remain authorized for their assigned responsibilities. One temporary coordinator-owned AI integration candidate is additionally authorized by explicit project-owner instruction; all other existing branches remain frozen for new development.

## 1. Authorized active branches

Only the following branches may receive new assistant development work:

| Assistant | Responsibility | Authorized branch | Current PR |
|---|---|---|---|
| 1 | Payroll, insurance, tax, cheques, bank reconciliation and liquidity | `assistant-1-compliance-operations` | No open PR at audit time |
| 2 | Manufacturing, factory, costing, WIP and project accounting | `assistant-2-manufacturing-costing` | No open PR at audit time |
| 3 | Subscription/billing, loyalty, messaging, APIs and integrations | `assistant-3-billing-customer-ux` | Draft PR #68 |
| 4 | Shared operations, Store, Restaurant, Gaming, Hospitality and UX | `assistant-4-operations-vertical-ux` | Draft PR #67 |

The four workstream branches are distinct and must not be used by another assistant.

## 2. Temporary coordinator-owned AI integration exception (2026-12-10)

The project owner explicitly authorized the coordinator to continue the four-assistant AI integration on coordinator-owned branches. The active candidate is `coordinator/ai-integration-final-2026-12-10`, created from the exact validated candidate commit `0a20b4b1eca547a6fba325a0941fa65f4441b804`. Its only permitted scope is AI integration review, hardening, test/CI repair, documentation, and preparation of a reviewed PR into `development`.

The previous AI source and verification refs (`ai-200-*`, `verify/*`, and `security/*`) remain frozen and must not receive new commits. The coordinator candidate is not an additional assistant workstream and does not authorize parallel assistant work on that branch. Keep `main` untouched. Do not merge the candidate PR or any related PR without separate explicit owner approval. Freeze the coordinator candidate after its integration decision and preserve it for audit.

## 3. Frozen branches

Every branch in this repository other than the four authorized assistant workstream branches above, the temporary coordinator branch named in Section 2, `development`, and `main` is **FROZEN / NOT AUTHORIZED FOR NEW DEVELOPMENT**.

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

## 4. Known completed/integrated legacy work branches

At the 2026-12-06 audit, comparison against `development` reported zero commits ahead for these older assistant branches, meaning their branch history was already contained in `development`:

- `assistant-1-payroll-tax-banking`
- `assistant-2-manufacturing-project-accounting`
- `assistant-2-finance-billing`
- `assistant-3-customer-data-integrations`

These are historical source refs, not active work branches. Preserve them as audit/recovery history.

## 5. Frozen branches that are not confirmed complete

Some non-active branches still contain unique commits or have diverged from `development`. They are frozen, but must not be labelled complete or deleted without an explicit review. Examples confirmed during the audit:

- `assistant-1-platform-security-ci` — 17 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-3-specialized-backend` — 91 commits ahead and 2,525 behind the audited `development` baseline.
- `assistant-4-vertical-ux` — 42 commits ahead and 2,525 behind the audited `development` baseline.

Their unique work must be reconciled by the coordinator before any future integration decision. Do not resume work on them.

## 6. Pull request state at 2026-12-10

The following AI-related PRs were open at the time of this coordinator checkpoint:

- PR #80 — Assistant 4 UI/Voice — Draft — frozen source branch `ai-200-assistant-4-ui-voice`.
- PR #81 — Assistant 3 Memory/RAG — Draft — frozen source branch `ai-200-assistant-3-memory-rag`.
- PR #83 — Assistant 1 Core runtime — Open — frozen source branch `ai-200-assistant-1-core-runtime`.
- PR #84 — Assistant 2 Tools/Forms — Draft — frozen source branch `ai-200-assistant-2-tools-forms`.
- PR #90 — four-assistant validation candidate — Open — frozen source branch `verify/lenya-ai-four-assistants-2026-12-09`.
- PR #91 — Assistant 4 browser/accessibility mirror — Open — frozen verification branch `verify/assistant4-browser-qa-2026-12-09`.
- PR #101 — Carbon dependency security update — Open — frozen source branch `security/nesbot-carbon-3.15.2`.
- PR #102 — coordinator-owned AI integration candidate — Draft — `coordinator/ai-integration-final-2026-12-10` → `development`.

PRs #80, #81, #83, #84, #90, #91, and #101 are preserved as historical/source review records and their branches remain frozen. PR #102 is the only active coordinator candidate for this task. No PR is merged by this coordinator without separate explicit owner approval.
 
## 7. Meaning of "frozen" and branch retention

Git branches do not have an Open/Closed state like pull requests. In this repository, **FROZEN** is the governance status that means no new development is permitted on that ref.

This freeze is recorded in repository instructions and this registry. It is not a GitHub server-side write lock. The available repository connection did not expose a branch-protection/ruleset operation, so no technical push restriction is claimed.

Do not delete, force-push, rename, or rewrite any frozen branch. Preserve all unmerged and diverged work until it has been reviewed and explicitly dispositioned by the project owner. A branch may be considered integrated only after comparison confirms it has no unique commits relative to `development`; a closed PR alone is not sufficient proof.

## 8. Required start-of-task procedure

Every assistant must:

1. Read `AGENTS.md` and this file before touching Git.
2. Confirm its assigned responsibility and exact authorized branch.
3. Confirm the current remote branch head and compare it with `development`.
4. Refuse to continue on any frozen branch; report the mismatch and ask the coordinator for reassignment.
5. Keep all changes within its assigned branch and open/update a PR to `development` when appropriate.
6. Maintain its durable progress/recovery checkpoint after each logical step.

**Owner-controlled release boundary:** `main` remains protected from assistant development. No assistant may merge to or push to `main`.

## 9. One-time coordinator integration exception — Self-TSP (2026-12-08)

At the project owner's request to reconcile all non-AI branches into `development`, the coordinator created `coordinator/moadian-development-reconciliation-2026-12-08` from development HEAD `809db4b57c62fabd4b1579e72e5e9a31207a279a`. Its sole purpose is to construct and validate a reconciled Self-TSP integration candidate from PR #71. It is not an active assistant feature branch and must not be used for ongoing development. The source branch `assistant-1-moadian-self-tsp` remains preserved and frozen. The candidate must not be merged until exact-HEAD CI passes; any accepted changes go only to `development`. `main` remains untouched. External protocol conformance and production key/provider approvals remain separate blockers; sending defaults stay disabled.
