# Assistant 4 — Operations & Vertical UX Progress

## Current authorized workstream

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `assistant-4-operations-vertical-ux-v2`
- Base: `development` at `6dd1aa82c28366068237c1ae730ca42c3d38c676`
- Scope: shared operations, Store, Restaurant, Gaming, Hospitality and shared UX.
- Release branch `main` is not a development target and remains unchanged.

## Branch transition

The project owner explicitly approved a new Assistant 4 branch because the former `assistant-4-operations-vertical-ux` branch diverged substantially from `development` (328 commits ahead / 703 behind at transition). The former branch and closed PR #67 remain preserved as historical recovery material; neither was deleted or rewritten.

The v2 branch was created from the exact current `development` head. Unique work from the former branch has not been silently imported. Any such work requires a separate coordinator review and reconciliation.

## Current task checkpoint — business-specific dashboard navigation QA

The business-specific workspace-card shortcuts are already present in the `development` base commit `33c72ba77cebbf2a271f3965c4213a8bc3357236` and have since been followed by the route-contract correction commit `6dd1aa82c28366068237c1ae730ca42c3d38c676`.

Supported business types:
- Retail / store
- Restaurant
- Cafe
- Gaming center
- Hotel
- Guest house

Personal workspaces retain their separate Personal Finance entry. Business shortcuts are fail-closed for personal/archived workspaces and are rendered only from server-provided module capabilities. Vertical entry routes resolve an accessible branch server-side; module service authorization remains authoritative.

## Remediation completed on v2

- Created and registered `assistant-4-operations-vertical-ux-v2` as the active Assistant 4 branch.
- Updated `AGENTS.md` and `docs/coordination/branch-governance.md`; prior Assistant 4 branch is now frozen and preserved.
- Added a frontend contract that explicitly checks the business-dashboard resolver fails closed for personal, archived, and unsupported business types.
- Updated the GitHub Actions formatter workflow to recognize the v2 branch and include `tests/Frontend/CoreWorkspace/core-workspace.test.mjs` in the formatter artifact/guarded formatting commit flow.

## Validation still required

Run the pull-request formatter workflow, then the full exact-head validation:
- SQLite PHPUnit suite and regression tests
- SQLite migration rollback/reapply
- Frontend contract suite
- Frontend production build
- MySQL 8.4 full Laravel suite and migration rollback/reapply
- Security/dependency audit
- Static quality, type checks and formatting

Do not report CI as passed until the run is completed on the exact latest PR head SHA. No local WAMP/browser test has been executed by this workstream.

## Recovery

- Latest source checkpoint is the latest commit on this branch.
- Keep this file updated after each implementation or validation milestone.
- Do not modify `main`.
- Do not merge any PR without explicit project-owner approval.
