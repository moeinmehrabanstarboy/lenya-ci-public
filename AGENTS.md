# Repository Agent Instructions

## Branch governance (mandatory)

Before making any change, read `docs/coordination/branch-governance.md`.

The following five branches are currently authorized for active assistant development:

- Assistant 1 — payroll, insurance, tax, cheques and liquidity: `assistant-1-compliance-operations`
- Assistant 1 — direct Self-TSP protocol, secure taxpayer credentials, official invoice transport and tax-record import: `assistant-1-moadian-self-tsp`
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
