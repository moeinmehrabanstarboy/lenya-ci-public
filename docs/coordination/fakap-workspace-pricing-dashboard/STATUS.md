# Fakap — Workspace Pricing & Unified Dashboard Status

- Mission owner: Project owner
- Execution assistant: Fakap
- Repository: moeinmehrabanstarboy/lenya-ci-public
- Working branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Integration target: development
- Feature source HEAD: 1167f8ccd57bb040970bd6517a8212b99c0c18f3
- Latest development SHA: b9a4b3f635aa04f77ce4ef4f700ce9f7ab8b3738
- Main SHA (unchanged): e8a458e96ed9d49595469aaa0a87c5961a044729
- Last updated: 2026-12-13 23:06 UTC
- Estimated implementation progress: **82%**
- Current phase: **G — exact-head regression, MySQL and CI verification**
- PR #141: open, mergeable, not merged
- Development synchronization PR #148: merged to the Fakap feature branch only
- Merge to development: **not performed**
- Main: **not modified**

## Completed implementation

- Every user has one owner-verified, idempotently provisioned personal Tenant/Workspace. Personal finance resolves the owner's personal boundary independently of business Tenant switching.
- Business plans are centralized: Start (1), Growth (3), Professional (10); all count the shared business-workspace quota across commercial, industrial and contracting families.
- Enterprise remains unpublished until finite limits and modules are configured; no unlimited quota, fake price or provider ID is created.
- Historical plan definitions, subscriptions, payments and event records are preserved; existing subscribed legacy plans remain grandfathered.
- Workspace Profile catalog separates activity family from workspace type and module entitlements. Existing six OrganizationBusinessType values remain unchanged.
- Module eligibility is enforced across profile, subscription entitlement, role, workspace/branch scope and active/read-only state.
- Downgrade requires owner-selected retained workspaces when over capacity. No business Workspace is deleted; excess and archived workspaces remain stored and read-only as required. Archived workspaces continue to count.
- Provider-confirmed upgrades reconcile the retained set deterministically; callbacks cannot silently downgrade the subscription or remove writable access.
- Dashboard provides a pinned personal entry, commercial/industrial/contracting groups, collaborative memberships with owner/role, archive separation, search and sorting.
- Subscription page includes plan/usage/payment/transition context. Amounts and provider prices remain unset pending an authorized commercial decision.
- Multi-step workspace creation validates payer quota before persistent creation; the existing form state is held in its Inertia form flow.
- Added a Growth platform-admin plan-control page linked from the Growth control center. It edits only the new catalogue plans, finite workspace cap, optional member/branch caps and module list. It does not edit prices, provider identifiers, publication state or historical plans.
- Plan administration is allowlist-only, logs changes and blocks changes while there is an active subscription or a pending/uncertain/refund-pending payment.
- Plan seeding, UI and server validation share the module allow-list in WorkspaceProfileCatalog.
- Design research is recorded in DESIGN-RESEARCH.md. /ai and Juliet assets were kept outside this workstream.

## Latest source commits

- `6264773` — add secure plan quota configuration controls.
- `570366e` — automatic Oxfmt formatting of the plan UI.
- `092a56b` — protect plan configuration during uncertain payments and normalize migration imports.
- `e62926a` — regular merge of the latest development commit into Fakap (PR #148).
- `1167f8c` — normalize Growth route imports after the first Pint finding.

## Exact-head CI at 1167f8ccd57bb040970bd6517a8212b99c0c18f3

New runs were observed for this PR head. No final result is claimed while they are pending/running:

| Workflow | Run | Observed state |
|---|---:|---|
| Tests / SQLite / static quality / frontend build | 49176570443 | PENDING |
| Operations MySQL 8.4 | 49176570490 | PENDING |
| Security audit | 49176570441 | QUEUED |
| Assistant 1 non-Moadian suites | 49176570483 | PENDING |
| Assistant 2 validation | 49176570410 | PENDING |
| Payment gateway / Vandar | 49176570390 | QUEUED |
| Assistant 3 memory/RAG | 49176570414 | IN_PROGRESS |
| Assistant 2 frontend format | 49176570412 | PENDING |
| Jack frontend formatter | 49176570583 | SKIPPED by its branch condition |

The earlier run on `6264773` failed only at the static PHP formatting gate because import ordering had not yet been normalized in the migration and Growth routes. Those two findings were corrected in `092a56b` and `1167f8c`. The current head's fresh run is the acceptance source; older PASS results are not carried forward.

## Remaining work

- Inspect every result for the exact current PR head; inspect logs and fix any new failures, then rerun.
- Confirm MySQL 8.4 full migrations/tests and rollback/reapply.
- Confirm SQLite full suite, static PHP checks, TypeScript, frontend contracts and production build.
- Complete targeted browser/responsive/accessibility checks for the workspace dashboard and plan page; current browser workflow conditions do not include Fakap.
- Perform final PR diff review and request owner approval before merging PR #141 into development.
- Keep member/branch quotas unset until the commercial policy is approved; keep plan prices and gateway price IDs unset until authorized.
- Owner's local acceptance remains required before any main release.

## Environment limitation

The execution environment could use repository-backed GitHub operations but could not establish a local checkout through its shell. Local PHPUnit, MySQL, TypeScript, build and browser execution are therefore not claimed. GitHub Actions provide the remote validation evidence; final local acceptance remains with the project owner.

## Release boundary

PR #141 is still open and unmerged. `development` is the integration target. `main` remains unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`.
