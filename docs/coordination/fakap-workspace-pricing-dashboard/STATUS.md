# Fakap — Workspace Pricing & Unified Dashboard Status

- Mission owner: Project owner
- Execution assistant: Fakap
- Repository: moeinmehrabanstarboy/lenya-ci-public
- Working branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Integration target: development
- Code candidate validated by CI: 4166921daa5d6c04bd71a8f7700c9e5d815d3787
- Latest development SHA: 9fa5dc1f17e243845979df6fa1a669ed09770ac8
- Main SHA (unchanged): e8a458e96ed9d49595469aaa0a87c5961a044729
- Last updated: 2026-12-13 16:27 -08:00 (2026-12-14 00:27 UTC)
- Estimated mission progress: **95%**
- Current phase: **G complete — exact-head remote validation passed; owner review and local acceptance remain**
- PR #141: open, target development, not merged
- PR reviews: none recorded; review threads: none
- Merge to development: waiting for explicit owner approval as required by repository instructions
- Main: not modified

## Completed implementation

- Every user has one owner-verified, idempotently provisioned personal Tenant/Workspace. Personal finance resolves the owner's personal boundary independently of business Tenant switching.
- Business plans are centralized: Start (1), Growth (3), Professional (10); all count the shared business-workspace quota across commercial, industrial and contracting families.
- Enterprise is present in the managed catalogue and its finite workspace limit and modules can be configured by an allowlisted platform admin; it remains unpublished until the owner approves its commercial configuration.
- Historical plan definitions, subscriptions, payments and event records are preserved; existing subscribed legacy plans remain grandfathered.
- Workspace Profile catalog separates activity family from workspace type and module entitlements. Existing six OrganizationBusinessType values remain unchanged.
- Module eligibility is enforced across profile, subscription entitlement, role, workspace/branch scope and active/read-only state.
- Downgrade requires owner-selected retained workspaces when over capacity. No business Workspace is deleted; excess and archived workspaces remain stored and read-only as required. Archived workspaces continue to count.
- Provider-confirmed upgrades reconcile the retained set deterministically; callbacks cannot silently downgrade the subscription or remove writable access.
- Dashboard provides a pinned personal entry, commercial/industrial/contracting groups, collaborative memberships with owner/role, archive separation, search and sorting.
- Subscription page includes plan, usage, payment and transition context. Amounts and provider prices remain unset pending an authorized commercial decision.
- Multi-step workspace creation validates payer quota before persistent creation; the existing form state is held in its Inertia form flow.
- Growth platform-admin plan-control page edits the new catalogue plans' finite workspace cap, optional member/branch caps and module list. It does not change commercial prices or provider identifiers, and plan changes are locked while active subscriptions or uncertain payments exist.
- Plan seeding, UI and server validation share the module allow-list in WorkspaceProfileCatalog.
- Design research is recorded in DESIGN-RESEARCH.md with six references: Linear, Notion, Vercel, Ramp, Shopify and Stripe.
- /ai and Juliet assets and voice runtime were kept outside this workstream.

## Recent source commits

- a79723c: added temporary PR-head Fakap browser QA to the general tests workflow while checking the existing browser coverage.
- c8000f9: made the Axe desktop check wait until the dashboard reveal animation reaches its final opacity; production colors and WCAG thresholds were not weakened.
- d3fef2a: applied Oxfmt to the browser test file.
- 4166921: removed the duplicate browser job after confirming the dedicated fakap-workspace-browser workflow already runs for this branch. One dedicated Fakap browser workflow remains.

## Exact-head CI result

Validated source SHA: 4166921daa5d6c04bd71a8f7700c9e5d815d3787. All applicable Fakap PR workflows completed successfully:

| Workflow | Run | Result |
|---|---:|---|
| tests — SQLite, static quality, contracts and build | 49184182684 | SUCCESS |
| Fakap dashboard/browser/accessibility | 49184182700 | SUCCESS |
| Operations MySQL 8.4 | 49184182749 | SUCCESS |
| Assistant 2 validation, including MySQL 8.4 | 49184182713 | SUCCESS |
| Payment gateway / Vandar | 49184182680 | SUCCESS |
| Security dependency audit | 49184182756 | SUCCESS |
| Assistant 1 regression | 49184182704 | SUCCESS |
| Assistant 3 Memory/RAG | 49184182739 | SUCCESS |
| Assistant 2 frontend formatter | 49184182710 | SUCCESS |
| Jack frontend formatter | 49184182725 | SKIPPED by branch condition; not required for this branch |

Detailed counts and job IDs are in TEST-REPORT.md.

## Remaining owner-controlled / manual work

- Review PR #141 and explicitly approve its merge into development. Repository instructions prohibit merging without the owner's explicit approval.
- Complete owner local acceptance on the developer machine. No local checkout or local test run is claimed by this execution.
- Perform a real-app visual review at desktop, tablet and mobile sizes, including RTL, empty/error/loading states and scroll behavior. The Playwright harness passed its seven browser scenarios, but it is fixture-based and is not a full authenticated end-to-end session or pixel-perfect visual regression.
- Configure commercial monthly/yearly prices and provider price IDs only after an authorized pricing decision; do not activate fake checkout.
- Configure optional member and branch limits only after the commercial policy is approved.
- Keep Enterprise unpublished until finite capacity, modules and commercial terms are approved.
- Keep main unchanged until the owner's local acceptance and explicit release approval.

## Release boundary

PR #141 remains open and unmerged. The feature branch includes the latest development synchronization and was 224 commits ahead / 0 behind at the last comparison before these final documentation-only checkpoint corrections. The main branch is identical to its protected baseline SHA e8a458e96ed9d49595469aaa0a87c5961a044729.

## Follow-up — contracting party directory 403 fixed (2026-12-14)

### Root cause
The Employer / Lead Contractor setup popup navigated to `/workspaces/{workspace}/operations/parties`. That route was nested inside a middleware group requiring `operations|inventory`, while contracting profiles and their subscription entitlements expose `projects` and `project_accounting`. The request was therefore rejected before the party-directory controller could run.

### Resolution
- Split the shared party directory routes from the broader Operations/Inventory route group.
- The party directory now accepts the Projects entitlement for contracting profiles; commercial/industrial profiles continue to use their existing Operations/Inventory access.
- GET, create, update and activation-status actions resolve the same profile-aware permission context.
- Contracting party-directory responses contain only the party records and the minimum page metadata. They do not return stock, warehouse, purchasing, sales or financial datasets.
- Branch-scoped contracting members are restricted to parties already referenced by projects/contracts in their allowed branches. Workspace owners/managers retain Workspace-wide directory access.
- Inventory, purchasing, sales, catalog and cash-register endpoints remain behind the strict `operations|inventory` profile gate.

### Exact-head validation
Current source head: `61c45a5b5e1b9bbd516a5c5987add2d7d561d6ad`.

Successful CI on this head:
- Tests workflow: **1,216 passed, 13 skipped, 10,164 assertions**; SQLite migration rollback/reapply, workflow regressions, static quality, OpenAPI lint, frontend contracts and production build all passed. Run: `49195042432`.
- Fakap Playwright: **7 passed, 0 failed**. Run: `49195042445`.
- Assistant 2: quality, frontend build, security, payment and MySQL 8.4 all passed; MySQL suite **1,215 passed, 1 skipped, 9,631 assertions**, with migration rollback/reapply. Run: `49195042450`.
- Operations MySQL 8.4: migrations, full suite **1,215 passed, 1 skipped, 9,631 assertions**, and migration rollback/reapply passed. Run: `49195042417`.
- Security audit, Assistant 1, Assistant 3 and Vandar payment validation passed. Runs: `49195042426`, `49195042449`, `49195042443`, `49195042421`.
- Assistant 2 frontend formatter passed. Run: `49195042436`.

PR #141 remains open and unmerged, targeting `development`. `main` remains unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`. Owner local acceptance is still required.
