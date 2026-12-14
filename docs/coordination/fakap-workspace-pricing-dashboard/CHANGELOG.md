# Fakap — Changelog

## 2026-12-13 — Mission implementation and exact-head verification

### Governance and branch lifecycle
- Created and preserved feature/lenya-pricing-dashboard-fakap-2026-12-13 from development using ordinary Git history operations only.
- Registered Fakap scope and branch ownership; preserved other branches and workstreams.
- Synchronized the feature branch with development using regular merge commits; no force-push or history rewrite.
- PR #141 remains open and unmerged pending explicit owner approval.
- Kept main unchanged at e8a458e96ed9d49595469aaa0a87c5961a044729.

### Personal workspace and finance
- Added verified personal Tenant owner and guarded migration preflight.
- Made personal Tenant/Workspace provisioning idempotent and concurrency-aware.
- Made Personal Finance owner-specific and independent from current business Tenant context.
- Added regression coverage for personal ownership, tenant switching and collaborative workspace privacy.

### Pricing and entitlements
- Added published Start (1), Growth (3) and Professional (10) shared business-workspace plans.
- Added a separate unpublished Enterprise catalogue placeholder with no unbounded capacity; allowlisted admins can configure finite capacity and modules before publication.
- Preserved legacy plan rows and existing subscriber contracts.
- Kept amounts and provider IDs unset.
- Added profile/module entitlement checks and the unified WorkspaceProfileCatalog module allow-list.
- Added platform-admin-only plan quota/module editor and Growth dashboard entry.
- Protected plan changes when active subscribers or pending/uncertain/refund-pending payment records exist.
- Added tests for admin allowlist, finite limits, optional quota behavior, legacy plan protection and uncertain payment protection.

### Downgrade, upgrade and audit
- Added tenant-scoped retained-workspace selections.
- Added owner-only downgrade endpoint and selection UI.
- Preserved Workspace records; over-capacity workspaces become read-only, not deleted.
- Archived workspaces remain counted in quota.
- Provider-confirmed upgrade reconciles the selected writable set deterministically.
- Added audit support for retained/read-only workspace metadata.

### Dashboard and onboarding
- Added permanent personal section and commercial/industrial/contracting groups.
- Separated collaborative memberships, showing owner and role.
- Added search, sorting, archive separation and profile-specific primary actions.
- Added family/profile onboarding and server-side capacity checks before persistent creation.
- Added subscription usage, payment and transition information driven by the central backend catalogue.

### Exact-head CI recovery
- Source commit 1167f8c was the previous recovery point at 82% progress; resumed from its branch and PR instead of recreating work.
- c8000f9 corrected the Axe timing issue by waiting for the dashboard reveal to finish; no production colors or accessibility thresholds were weakened.
- d3fef2a applied Oxfmt formatting to the Fakap browser test.
- 4166921 removed the temporary duplicate browser job from tests.yml after confirming the dedicated fakap-workspace-browser.yml already covered the assigned branch.
- Exact-head source SHA 4166921 passed the main SQLite test/quality workflow, both MySQL 8.4 full suites and rollback/reapply, Fakap Browser, payment, security, Assistant 1/2/3 and frontend formatter workflows.
- Detailed totals and run IDs are recorded in TEST-REPORT.md.

### Owner-controlled release boundary
- PR #141 remains open and unmerged because repository policy requires explicit owner approval.
- Local owner acceptance and a real-app tablet/RTL visual pass remain outstanding.
- Commercial prices, payment provider IDs, optional member/branch quotas and Enterprise publication remain unconfigured until owner approval.

### Contracting party directory access correction
- Fixed the 403 on the Employer / Lead Contractor popup destination. The party directory now uses the Projects entitlement for contracting workspaces instead of requiring Operations/Inventory.
- Split `/operations/parties` and its create/update/status actions from the Operations/Inventory route group; the other operational routes remain restricted.
- Added a dedicated party-only data response, preventing contracting users from receiving inventory, warehouse, purchasing, sales or financial data as a side effect.
- Enforced project-branch visibility for branch-scoped users.
- Added a regression test that opens the contracting party directory, creates a customer record, and confirms inventory routes remain forbidden.
- Validated on exact head `61c45a5b5e1b9bbd516a5c5987add2d7d561d6ad`; Tests 1,216 passed / 13 skipped, MySQL suites 1,215 passed / 1 skipped each, Fakap Playwright 7/7, security and payment workflows passed.
