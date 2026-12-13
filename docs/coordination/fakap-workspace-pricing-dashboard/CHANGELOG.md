# Fakap — Changelog

## 2026-12-13

### Governance and branch lifecycle
- Created `feature/lenya-pricing-dashboard-fakap-2026-12-13` from the exact initial development SHA.
- Registered the owner-assigned Fakap workstream and reconciled governance instructions with FAKI.
- Synchronized the latest development code twice using ordinary merge commits; no force-push or history rewrite was used.
- Preserved the latest development gaming branch-switcher fix and frontend regression coverage.
- Opened PR #141 to development for exact-head validation; it remains open and unmerged.
- Kept main unchanged.

### Personal workspace and finance
- Added verified `personal_owner_id` ownership and a fail-closed migration preflight.
- Made personal Tenant/Workspace provisioning idempotent and race-aware.
- Made personal finance resolve the authenticated owner's personal Tenant independently from the currently selected business Tenant.
- Kept personal finance as a permanent base capability, independent of paid business-plan features.
- Added regression coverage for personal ownership, tenant switching and collaborative workspace privacy.

### Pricing and entitlements
- Added published Start (1), Growth (3) and Professional (10) business-workspace plans.
- Kept legacy plan rows available to existing subscribers without offering them for new checkout.
- Kept prices and provider IDs unset; Enterprise remains unpublished pending finite configuration.
- Added independent workspace-module entitlements and profile/module permission enforcement.
- Kept optional member and branch quotas unconfigured pending a separately approved policy.

### Downgrade, upgrade and audit
- Added tenant-scoped retained-workspace selection records.
- Added owner-only downgrade endpoint and selection UI.
- Preserved all Workspace records; excess/archived workspaces become read-only rather than being deleted.
- Added exact owner-selection and cross-Tenant IDOR tests.
- Reconciled provider-confirmed capacity upgrades while preserving the previous owner selection and filling newly available slots deterministically.
- Added audit allowlist support for the retained/read-only workspace metadata.

### Dashboard and research
- Added permanent personal section, commercial/industrial/contracting groups and collaborative group.
- Added owner/role display, search and sorting.
- Refreshed DESIGN-RESEARCH.md from official product documentation and changelogs.

### CI and regressions
- Corrected old downgrade test fixtures to explicitly select retained workspaces.
- Updated plan-page tests for the published 1/3/10 catalog and grandfathered legacy plans.
- Corrected AI project/form fixtures to use contracting profiles.
- Restricted shared operations profile access to only the methods that require project compatibility.
- Current exact-head CI is still running; see TEST-REPORT.md. No local test result is claimed.
