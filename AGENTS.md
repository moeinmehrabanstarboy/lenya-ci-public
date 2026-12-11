# Repository Agent Instructions

## Branch governance (mandatory)

Before making any change, read `docs/coordination/branch-governance.md`.

Only these four branches are currently authorized for active assistant development:

- Assistant 1 — payroll, insurance, tax, cheques and liquidity: `assistant-1-compliance-operations`
- Assistant 2 — manufacturing/costing/WIP/project accounting, bank statement reconciliation, personal recurring finance, Store catalog/pricing/supplier settlements, policy-gated manufacturing finance, Tenant lifecycle decision gates, and product-wide QA: `assistant-2-product-completion`
- Assistant 3 — subscriptions, billing, loyalty, messaging, APIs and integrations: `assistant-3-billing-customer-ux`
- Assistant 4 — shared operations, Store, Restaurant, Gaming, Hospitality and UX: `assistant-4-operations-vertical-ux-2026-12-10`

The previous Assistant 4 branch `assistant-4-operations-vertical-ux` is frozen and preserved for audit/recovery.
### Assistant 2 reassignment — 2026-12-10

The project owner assigned the expanded nine-workstream product-completion mission to
`assistant-2-product-completion`. This is the sole active Assistant 2 branch.
The previous `assistant-2-manufacturing-costing` branch is historical; PR #69 was
merged into `development` on 2026-12-07. Preserve that branch and its history.

Assistant 2 scope is limited by the written mission and these ownership boundaries:
- Bank statement import/reconciliation and non-cheque ledger matching; Assistant 1
  retains payroll, tax, insurance and cheque lifecycle/accounting.
- Personal recurring transactions only; subscription/billing remains Assistant 3.
- Store catalog variants, SKU/barcode, price history and supplier settlement backend;
  Assistant 4 retains shared vertical UX and page ownership.
- Hospitality provider-neutral adapter design only while provider/API/data-sharing
  approval is absent; no live external traffic or secrets.
- Manufacturing FX and abnormal-scrap work must fail closed until accounting policy
  and account mappings are approved.
- Payroll work is limited to authoritative-source research and decision documentation;
  do not alter active legal values or Assistant 1 calculation ownership.
- Tenant closure/retention/purge remains decision-gated; do not enable destructive
  operations without approved legal policy.
- Cross-product QA may add tests and fix scoped regressions, but must not remove or
  replace another assistant's functionality. The project owner reassigned the Assistant 4 workstream to `assistant-4-operations-vertical-ux-2026-12-10` on 2026-12-10. This branch was initially based on `2daf8984618cfe0dd5852ea2ddb904f6e5f85f37`; two ordinary merge commits brought in development through `8a470512270bf07a3f3308b44fc75bd38865e4c0`, and PR #105 integrated the work into `development` at merge commit `64c64926935b51bbe4928724ed3ee0f4deb4f3af` on 2026-12-10. Continue Assistant 4 work only on this authorized branch; the former branch remains frozen and preserved.

Do not create new commits, switch work onto, or continue development on any other existing branch unless the project owner explicitly reassigns that branch in writing. Other branch refs are frozen historical, integration, verification, or review snapshots. A frozen branch is not automatically considered complete or safe to delete.

Rules:

1. Work only on the one assigned active branch. Do not switch to another assistant's branch.
2. Do not push commits to `main`. Do not merge any workstream PR without explicit project-owner approval.
3. All accepted work is integrated into `development` through a reviewed PR. Keep the source branch for audit/recovery.
4. Never delete, force-push, rename, or rewrite any existing branch unless the project owner explicitly authorizes that exact operation.
5. If the assigned branch is missing, diverged unexpectedly, or has an unclear checkpoint, stop and ask the coordinator; do not guess another branch.
6. Update the workstream progress/recovery checkpoint after each logical implementation step so a restarted assistant can resume safely.
7. Do not infer completion from a branch name, closed PR, or historical test result. Confirm the current branch head, comparison with `development`, exact-SHA validation, and owner acceptance.

## Coordinator-only temporary integration exception (2026-12-08)

The project owner requested a repository-wide non-AI branch reconciliation into `development`. The coordinator may use `coordinator/moadian-development-reconciliation-2026-12-08` solely as a one-time integration candidate for Self-TSP PR #71, based on the then-current `development` head. This is not an additional active assistant development branch and does not authorize feature development by any assistant on that branch. Keep `assistant-1-moadian-self-tsp` as a frozen source/audit branch. The candidate must remain isolated until the exact candidate-head CI is green and it is merged only into `development`; `main` stays untouched. After the integration decision, freeze the coordinator candidate as history.

## Coordinator-owned Lenya AI integration exception

The project owner authorized completion and integration of the four-assistant Lenya AI system into `development`. The one-time staging branch `coordinator/ai-development-integration-2026-12-10`, created from `e8a458e96ed9d49595469aaa0a87c5961a044729`, was merged through PR #103 at `87d7ae09174a1340859eb62db6145fef002b9f37` on 2026-12-10. It carried the reviewed AI Core, Actions/Forms, Memory/Knowledge, Voice/UI, migrations, tests, routes, and documentation from the frozen source candidate `coordinator/ai-integration-final-2026-12-10`.

The staging branch is now historical and must not be used for additional work. Preserve the source candidate and all `ai-*`, `verify/*`, and `security/*` historical refs. Never delete, force-push, rename, or rewrite them. Keep `main` unchanged until the project owner completes local acceptance and separately authorizes a release.

Do not directly push to `development`; use the reviewed staging PR and require exact-head CI and security checks to pass before integration. Update this instruction and `docs/coordination/branch-governance.md` before any further coordinator branch is created.


## Coordinator-owned free AI API failover workstream (2026-12-10)

The project owner explicitly authorized the coordinator to create and use `coordinator/ai-api-integration` from development HEAD `114676cdbe79107f31391b4c2a82cf210fccff53` for the free-tier, multi-provider AI API failover implementation. This is a one-time AI coordinator workstream, not a general-purpose assistant branch.

Scope: add a provider-neutral OpenAI-compatible runtime with ordered fallback across explicitly configured zero-priced/free-tier model endpoints; retain the Ollama local runtime unchanged for private deployments; preserve AI chat streaming, tool-call preview/approval lifecycle, workspace isolation, memory, knowledge, and voice integrations. Provider availability and free quotas are volatile, so provider adapters must be configurable and must fail closed rather than silently use paid models or paid endpoints. Provider credentials remain deployment secrets and must never be committed.

All accepted changes go to `development` through a reviewed PR after exact-head CI and security checks pass. Never push to or merge into `main`. Preserve all other branch refs. Freeze this coordinator source branch after the integration decision.

## Owner-directed Ollama AI continuation on development (2026-12-10)

The project owner explicitly instructed the coordinator to continue the original Lenya AI product roadmap directly on the development branch, using Ollama as the local inference runtime. This is a narrow, owner-authorized exception to the frozen-branch and staging-only rules above.

- New Ollama AI implementation commits may be recorded directly on development.
- Keep all changes within the approved Lenya AI roadmap and its existing ownership boundaries.
- Preserve all historical, frozen, and assistant workstream branches; do not delete, rename, rewrite, or force-push them.
- Do not change or merge into main. The owner will perform local acceptance before any release decision.
- Keep external AI APIs out of the production inference path; local Ollama remains the default runtime.
- Record meaningful progress in docs/ai-execution/OLLAMA-COMPLETION-CHECKPOINT.md.
