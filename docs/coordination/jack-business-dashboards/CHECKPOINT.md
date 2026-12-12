# Jack — Business Dashboards Recovery Checkpoint

## Repository state
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-business-dashboards-jack`
- Base branch: `development`
- Base commit: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Status commit: `4c04d5e51feb9befe9591c5cd0f50f9c7e0f8e31`
- `main` observed at inspection: `e8a458e96ed9d49595469aaa0a87c5961a044729` (must remain untouched).
- `development` observed at inspection: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8` (must remain untouched).

## Last completed step
Repository and branch reconnaissance. Dedicated branch created from current `development` HEAD. Initial STATUS file committed.

## Product decisions locked for this mission
1. Keep the existing central dashboard and reposition it as Lenya Home / workspace center.
2. Each supported business workspace has a clear direct entry to its specialized dashboard.
3. Specialized dashboards act as business control centers, not just link directories.
4. Supported verticals: Gaming, Hospitality, Restaurant/Cafe, Store.
5. Owner sees management and operational capabilities and can perform all operator tasks, including in a single-branch, owner-operated business.
6. Gaming operator handles station/session/reservation/waitlist/services and customer invoice payment. Operator can see the amount/status for the relevant customer invoice only.
7. Customer payment permission must be separate from aggregate finance visibility and finance management. Do not infer `finance.view` or `finance.manage`.
8. Operator must not see aggregate revenue/profit/cost reports, ledger, accounting records, finance account management, role/member administration, or tariff/configuration management unless an explicit pre-existing independent permission permits it.
9. Ending a gaming session creates/updates a bill; it does not mean payment has been received.
10. Preserve all existing capabilities and keep tenant/workspace/branch isolation.

## Relevant existing work to inspect
- Open Draft PR #104: `assistant-4-operations-vertical-ux-v2` to `development`, titled business dashboard shortcuts / Core Workspace contract. It has 8 commits and 5 changed files, is not merged, and must remain untouched. Reconcile its behavior with current `development`; do not assume its commits are in `development`.
- Existing workspace files include `resources/js/components/workspaces/core/WorkspaceCard.tsx`, `resources/js/pages/dashboard.tsx`, `app/Support/Workspaces/WorkspacePermissionCatalog.php`, `app/Support/Workspaces/WorkspaceAuthorization.php`, `app/Services/Gaming/GamingCenterService.php`, and the gaming/hospitality/restaurant/store routes and pages.

## Files inspected
- Repository metadata, branch listing, recursive source tree, `development` and `main` references.
- `AGENTS.md` and `docs/coordination/branch-governance.md`.
- PR #104 metadata and changed-file patches.
- No complete application source files have yet been inspected.

## Pending inspection sequence
1. Register the owner-authorized Jack branch and scope in `AGENTS.md` and `docs/coordination/branch-governance.md`, preserving all existing entries.
2. Read workspace home/dashboard code: WorkspaceCard, dashboard page, onboarding and switchers, route definitions, workspace controllers/services.
3. Read permission catalog/authorization and current gaming settlement/payment services and tests.
4. Read each vertical landing/live page and route map; identify implemented dashboards versus gaps.
5. Review test and CI workflow definitions and relevant latest run results.
6. Write a file-backed implementation plan and execute changes only on this branch.

## Last work performed
- Created branch `feature/lenya-business-dashboards-jack` from development SHA above.
- Committed initial `STATUS.md`.
- Next exact action: commit this CHECKPOINT, register the branch in governance, then inspect source files.

## Tests and errors
- No tests executed yet.
- No application code failures assessed yet.
