# Fakap — Implementation Roadmap

All implementation is confined to feature/lenya-pricing-dashboard-fakap-2026-12-13. Integration target is development; main must stay unchanged until owner local acceptance. The application source candidate 4166921 passed all applicable exact-head CI workflows.

## A — Repository discovery and baseline
- [x] Verify repository, branch, remote heads, permissions and PR ownership.
- [x] Create and preserve the assigned feature branch.
- [x] Review Workspace/Tenant/Organization/Subscription/Plan/Entitlement/Billing schema.
- [x] Review personal provisioning, ownership backfill, memberships, roles and archive behavior.
- [x] Review Stripe/Vandar checkout, callbacks, payment events and idempotency.
- [x] Record design research and CI ownership.

## B — Architecture and migration design
- [x] Keep Workspace.type, Workspace profile family and module/entitlement independent.
- [x] Define a central WorkspaceProfileCatalog for commercial, industrial and contracting activity.
- [x] Preserve OrganizationBusinessType's six commercial values.
- [x] Define Tenant as payer account using the existing one-subscription-per-tenant architecture.
- [x] Add deterministic personal owner relation and fail-closed migration behavior.
- [x] Preserve legacy plan contracts; add a separate published catalogue.
- [x] Define finite Enterprise capacity configuration and separate optional member/branch entitlements.
- [x] Define owner-selected downgrade retention and read-only over-capacity behavior.

## C — Backend domain and billing
- [x] Add profile schema and compatible backfill.
- [x] Make personal Tenant/Workspace provisioning idempotent and concurrency-safe.
- [x] Expose personal workspace and personal finance independently from the selected business tenant.
- [x] Centralize payer-owned shared business workspace capacity in EntitlementService.
- [x] Count archived workspaces and exclude foreign joined memberships.
- [x] Add Start/Growth/Professional (1/3/10) and an unpublished Enterprise placeholder.
- [x] Add plan/module entitlements and profile-module compatibility enforcement.
- [x] Preserve active legacy plan definitions and paid subscriber contracts.
- [x] Add platform-admin controls for finite caps and modules on the new catalogue, including unpublished Enterprise.
- [x] Protect plan changes during active subscriptions and uncertain payment states.
- [x] Reuse current Vandar/Stripe adapter, Payment ledger and webhook models.
- [x] Implement owner-selected downgrade and provider-driven upgrade reconciliation.

## D — Authorization and modular access
- [x] Enforce profile family, module activation and subscription entitlement.
- [x] Enforce permission, Workspace/Branch scope and active/read-only status.
- [x] Apply checks in routes, services and navigation projection.
- [x] Add cross-tenant, personal-owner, foreign-membership and profile-family tests.

## E — Unified dashboard and onboarding
- [x] Pin one personal workspace outside business filters.
- [x] Group business workspaces into commercial, industrial and contracting families.
- [x] Separate owned and collaborative memberships with owner/role labels.
- [x] Separate archive view while retaining quota consumption.
- [x] Add search, filtering, counts and sorting.
- [x] Provide profile-specific Workspace cards with relevant entry actions.
- [x] Implement family/profile selection, capacity validation and duplicate-safe creation.

## F — Subscription experience and design
- [x] Read all plan and capacity details from the central backend catalogue.
- [x] Display current plan, capacity use, remaining slots, payment and transition history.
- [x] Keep optional member/branch caps visually unconfigured when no policy is approved.
- [x] Add secure upgrade/downgrade journeys and non-intrusive capacity guidance.
- [x] Add platform-admin plan quota/module control page.
- [x] Record six design references and Lenya-specific adaptations.
- [x] Keep /ai and Juliet design/voice outside the mission.
- [ ] TODO Manual visual pass on real app across tablet/mobile RTL, empty/error/loading states and pixel-level comparison.

## G — Quality and integration
- [x] Backend and frontend contract regression coverage for quota, isolation, downgrade and profiles.
- [x] Exact-head full SQLite suite, workflow regressions and migration rollback/reapply.
- [x] Exact-head full MySQL 8.4 suite in Operations workflow, including migration rollback/reapply.
- [x] Exact-head full MySQL 8.4 suite in Assistant 2 workflow, including migration rollback/reapply.
- [x] Exact-head payment gateway, webhook, dependency-security and Assistant 1/2/3 workflows.
- [x] Exact-head TypeScript, frontend contracts, format, OpenAPI lint and production build.
- [x] Fakap Browser desktop/mobile/plan/accessibility checks (7/7).
- [x] Review final feature diff and refresh PR validation evidence.
- [ ] BLOCKED Merge PR #141 only after explicit owner approval, as required by repository rules.
- [ ] BLOCKED Owner local acceptance before any main release.
- [ ] BLOCKED Configure prices, provider IDs and optional member/branch policies only after commercial approval.