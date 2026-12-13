# Fakap — Changelog

## 2026-12-13

### Governance and branch lifecycle
- Created `feature/lenya-pricing-dashboard-fakap-2026-12-13` from the exact initial development SHA.
- Registered Fakap scope and branch ownership.
- Used ordinary merges only; no force-push or history rewrite.
- Preserved development gaming and FAKI changes through PR-based branch synchronization.
- PR #141 remains open and unmerged to development.
- PR #148 merged the latest development gaming payment setup guide into the Fakap feature branch with a regular merge commit e62926a.
- Kept main unchanged at e8a458e.

### Personal workspace and finance
- Added verified personal Tenant owner and guarded migration preflight.
- Made personal Tenant/Workspace provisioning idempotent and concurrency-aware.
- Made personal finance owner-specific and independent from current business Tenant context.
- Added regression coverage for personal ownership, tenant switching and collaborative workspace privacy.

### Pricing and entitlements
- Added published Start (1), Growth (3) and Professional (10) shared business-workspace plans.
- Added separate unpublished Enterprise catalogue placeholder with no unbounded capacity.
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

### CI and regression correction
- Corrected old downgrade and plan-page assertions and profile-compatible AI fixtures.
- Added plan administration regression coverage.
- Exact-head run 49176055987 initially failed at PHP formatting only: import ordering in the plan catalogue migration and routes/growth.php.
- Fixed migration import ordering in 092a56b and Growth route ordering in 1167f8c.
- Fresh exact-head workflows for 1167f8c are in progress/pending; see TEST-REPORT.md. No unrun test is marked as passed.
