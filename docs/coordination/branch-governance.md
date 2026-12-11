# Lenya Branch Governance and Active Workstreams

**Audit date:** 2026-12-10  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Integration branch:** `development`  
**Release branch:** `main`  
**Status:** Four active workstream branches are authorized. The Assistant 4 workstream was reassigned on 2026-12-10; its previous source branch remains frozen and preserved.

## 1. Authorized active branches

Only the following branches may receive new assistant development work:

| Assistant | Responsibility | Authorized branch | Current PR |
|---|---|---|---|
| 1 | Payroll, insurance, tax, cheque lifecycle and liquidity | `assistant-1-compliance-operations` | No open PR at audit time |
| 2 | Manufacturing/costing/WIP/project accounting, bank reconciliation, personal recurring finance, Store catalog/pricing/supplier settlements, policy-gated financial work and product-wide QA | `assistant-2-product-completion` | No open PR at audit time |
| 3 | Subscription/billing, loyalty, messaging, APIs and integrations | `assistant-3-billing-customer-ux` | No open PR (PR #68 closed) |
| 4 | Shared operations, Store, Restaurant, Gaming, Hospitality and UX | `assistant-4-operations-vertical-ux-2026-12-10` | Merged PR #105 (2026-12-10) |

The four workstream branches are distinct and must not be used by another assistant.

### Assistant 2 owner reassignment — 2026-12-10

The project owner assigned the expanded product-completion mission to
`assistant-2-product-completion`. The branch is based on `development` at
`93cc8eb7ba0c2d144b05b77fdb09e54cb6b4a419`; its last inspected head before this
checkpoint is `e0c812e5ee530eee29e927cd001c74fee469816e` (102 commits ahead,
0 behind). Preserve the branch and its history. Do not merge it without owner approval.

The former `assistant-2-manufacturing-costing` source branch remains historical and
preserved; PR #69 was merged into `development` on 2026-12-07. The new Assistant 2
branch supersedes it for active development.

Scope boundaries:
- Assistant 2 owns bank statement import and non-cheque reconciliation. Assistant 1
  retains payroll, tax, insurance and cheque lifecycle/accounting.
- Assistant 2 owns personal recurring transactions, not subscriptions/billing.
- Assistant 2 owns Store catalog variants, barcode/SKU, price history and supplier
  settlement backend; Assistant 4 retains shared operations and vertical UX ownership.
- Hospitality external integration remains adapter/design-only and disabled until
  provider, API terms, sandbox and data-sharing are approved.
- Manufacturing FX, abnormal-scrap posting, statutory payroll values and Tenant
  retention/purge remain fail-closed until authoritative policy and owner/legal approval.
- Product-wide QA may add tests and fix confirmed regressions; it must not remove or
  replace another workstream's functionality.


The former Assistant 4 branch `assistant-4-operations-vertical-ux` is frozen and preserved. PR #67 is closed without merge. Its unique work is not assumed integrated; it requires selective review before any future integration.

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
- `assistant-4-operations-vertical-ux` — 328 commits ahead and 920 behind current `development` HEAD `64c64926935b51bbe4928724ed3ee0f4deb4f3af`; PR #67 is closed and unmerged. Preserve its unique commits for coordinator review.

Their unique work must be reconciled by the coordinator before any future integration decision. Do not resume work on them.

## 5. Pull request state — 2026-12-10

- PR #67 — former Assistant 4 branch `assistant-4-operations-vertical-ux` → `development`: **closed, not merged**.
- PR #68 — former Assistant 3 branch `assistant-3-billing-customer-ux` → `development`: **closed, not merged**.
- PR #105 — current Assistant 4 branch `assistant-4-operations-vertical-ux-2026-12-10` → `development`: **merged** on 2026-12-10 by merge commit `64c64926935b51bbe4928724ed3ee0f4deb4f3af`.

Closed PRs do not imply their source branches are integrated. PR #105 is the exception documented above: its source was reviewed, exact-head CI passed, and the owner explicitly approved its merge. Preserve all source histories.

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

## 9. One-time Lenya AI integration staging exception

The project owner authorized the coordinator to complete and integrate the four-assistant Lenya AI system into `development`. Because the historical source candidate `coordinator/ai-integration-final-2026-12-10` is highly divergent from the current integration branch, it must not be merged directly.

The safe staging branch is `coordinator/ai-development-integration-2026-12-10`, created from the verified `development` baseline `e8a458e96ed9d49595469aaa0a87c5961a044729`. The coordinator selectively transfers the AI implementation and reconciles shared configuration while preserving all newer non-AI `development` files. Its scope is limited to this one-time AI reconciliation, validation, and a reviewed PR into `development`.

The source candidate `coordinator/ai-integration-final-2026-12-10`, PR #102, PR #90, PRs #80/#81/#83/#84/#91, and all assistant source/verification branches remain preserved as historical audit/recovery refs. No frozen branch is to be deleted, rewritten, renamed, or force-pushed. The staging branch is not a general-purpose assistant workstream and should be frozen after the integration decision.

Exact-head CI and security checks must pass on the staging PR before merging to `development`. Do not directly push to `development`. The `main` branch remains untouched until the project owner completes local acceptance and separately authorizes a release.


## 10. Owner-authorized coordinator workstream — free AI API failover (2026-12-10)

The project owner authorized a one-time coordinator branch `coordinator/ai-api-integration` from development HEAD `114676cdbe79107f31391b4c2a82cf210fccff53`. Its sole scope is implementing an AI API runtime that can rotate/fail over through configured free-tier model endpoints while preserving the existing Ollama runtime for private/on-premise deployments and maintaining current AI features (streaming, tool previews/approval, memory/knowledge, workspace isolation and voice boundaries).

Provider free-tier quotas, supported models, pricing and terms change frequently. The implementation must not claim unlimited or permanently free service, must not silently route to paid models, and must allow operators to configure only providers/endpoints they have approved. API keys are deployment secrets and must not enter source control. Exact-head tests, security checks and a reviewed PR are required before integration into development. `main` remains untouched; preserve and freeze this branch after the integration decision.

## 11. Owner-directed Ollama AI continuation on development (2026-12-10)

The project owner explicitly instructed the coordinator to continue the original Lenya AI product roadmap directly on development, using Ollama as the local inference runtime. This specific authorization supersedes the older staging-only rule for this Ollama completion workstream.

Scope and boundaries:
- Direct commits are permitted only on development for the approved Lenya AI roadmap.
- Keep the work local-first and do not route production prompts, workspace data, or private conversations to external AI APIs.
- Preserve existing assistant ownership boundaries, historical branches, and all frozen refs.
- Do not delete, rename, force-push, or rewrite existing branches.
- main remains untouched until the owner completes local acceptance and separately authorizes a release.
- Maintain the durable progress checkpoint at docs/ai-execution/OLLAMA-COMPLETION-CHECKPOINT.md.
