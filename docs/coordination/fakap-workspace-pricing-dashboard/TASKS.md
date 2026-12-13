# Fakap — Task Checklist

Legend: TODO, IN_PROGRESS, BLOCKED, DONE.

## Governance and discovery
- [x] DONE Verify repository and write permissions.
- [x] DONE Verify development and main SHAs.
- [x] DONE Create the assigned feature branch from development.
- [x] DONE Register Fakap scope and branch ownership in repository governance.
- [x] DONE Inventory Tenant/Workspace/Subscription/Plan/Entitlement architecture.
- [x] DONE Review personal ownership and provisioning migration assumptions.
- [x] DONE Review Vandar/Stripe adapters, payment transitions and idempotency paths.
- [x] DONE Review archive, restore, read-only and tenant/branch authorization paths.
- [x] DONE Record design research from official product documentation.

## Data model and migration
- [x] DONE Reuse the persisted Workspace Profile field and central WorkspaceProfileCatalog.
- [x] DONE Reuse structured Organization business/industry/contracting metadata without adding industrial/contracting values to OrganizationBusinessType.
- [x] DONE Add explicit personal Tenant owner key with guarded migration preflight.
- [x] DONE Make personal Tenant/Workspace provisioning idempotent and owner-verified.
- [x] DONE Preserve legacy Plan, Subscription, Payment and event history.
- [x] DONE Add tenant-scoped retained-workspace selection table with composite foreign keys.

## Entitlement and plan catalog
- [x] DONE Add published Start (1), Growth (3), Professional (10) shared business-workspace catalog.
- [x] DONE Keep Enterprise unpublished until finite configurable limits and module set are approved.
- [x] DONE Keep active legacy definitions grandfathered and do not mutate them.
- [x] DONE Keep prices and provider price IDs unset pending authorized configuration.
- [x] DONE Add independent profile-module and plan-module entitlement checks.
- [ ] IN_PROGRESS Configure finite member/branch quotas after the commercial policy is approved; current values intentionally remain unconfigured.
- [x] DONE Count all business workspaces, including archived ones, against the shared Tenant quota.
- [x] DONE Make foreign workspace membership separate from the member's own payer quota.
- [x] DONE Require owner-selected retained workspaces for capacity downgrade and make excess spaces read-only without deletion.
- [x] DONE Preserve selected writable spaces and reconcile newly available capacity on provider-confirmed upgrades.

## Dashboard and onboarding
- [x] DONE Keep the owner's personal workspace pinned across tenant switches and business-family filters.
- [x] DONE Group commercial, industrial and contracting workspaces.
- [x] DONE Separate collaborative memberships from owned workspaces.
- [x] DONE Show collaborative owner and member role.
- [x] DONE Add search and sorting within the server-authorized workspace list.
- [x] DONE Keep archive presentation separate and archive entries counted in quota.
- [ ] IN_PROGRESS Review the full multi-step onboarding/profile selection UX and preservation of in-progress form data.
- [ ] TODO Finish pricing/usage/history detail UX and admin-only quota configuration surfaces.

## Security and verification
- [x] DONE Add personal owner isolation and cross-Tenant workspace tests.
- [x] DONE Add downgrade selection, owner-only HTTP and foreign Tenant ID rejection tests.
- [x] DONE Add profile-family service/route enforcement tests and AI fixture coverage.
- [ ] IN_PROGRESS Run exact-head full SQLite and Assistant feature suites.
- [ ] IN_PROGRESS Run exact-head MySQL 8.4 migrations and business workflow tests.
- [ ] IN_PROGRESS Run exact-head Vandar/Stripe payment and webhook suites.
- [ ] IN_PROGRESS Run exact-head TypeScript, lint/format and frontend checks.
- [ ] IN_PROGRESS Run exact-head security, dependency and memory/RAG workflows.
- [ ] TODO Finish browser, responsive and accessibility verification.
- [ ] TODO Complete final PR review and owner-approved merge to development.
- [ ] TODO Wait for project-owner local acceptance before any main release.
