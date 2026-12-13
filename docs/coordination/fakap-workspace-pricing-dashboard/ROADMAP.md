# Fakap — Implementation Roadmap

All work is restricted to feature/lenya-pricing-dashboard-fakap-2026-12-13. Integrate only through a reviewed PR into development. Never alter main; do not merge without explicit owner approval.

## A — Repository discovery and baseline
- [x] Verify repository, permissions, branches and exact development base.
- [x] Create the assigned feature branch from the verified development SHA.
- [x] Read governance instructions and register the owner-assigned exception.
- [x] Inventory current workspace, tenant, plan, subscription, entitlement, payment and dashboard architecture.
- [ ] Complete legacy ownership, migration, webhook and archive-flow discovery.
- [ ] Record the initial test baseline and CI workflow ownership.

## B — Architecture and migration design
- [ ] Lock the distinction between Workspace Type, Workspace Profile Family and Module/Entitlement.
- [ ] Define a single profile catalog consumed by server and client.
- [ ] Define commercial compatibility mapping without extending OrganizationBusinessType with industrial/contracting values.
- [ ] Define structured industrial and contracting metadata.
- [ ] Define a deterministic, idempotent personal-workspace ownership model and ambiguous-data handling.
- [ ] Define a safe legacy-plan grandfathering/catalog-publication strategy.
- [ ] Define payer ownership from the existing Tenant/Subscription model.
- [ ] Define enterprise capacity as a finite admin-configured integer; no unbounded plan mode.
- [ ] Define downgrade selection, delayed application if needed, retained write set and read-only state.

## C — Backend domain and billing
- [ ] Add profile family/schema and safe backfill.
- [ ] Add the shared WorkspaceProfileCatalog.
- [ ] Make personal provisioning idempotent and concurrency-safe.
- [ ] Expose the owner's personal workspace independently from the currently selected Tenant.
- [ ] Enforce payer-owned quota centrally across all business families.
- [ ] Keep archived business workspaces in quota consumption.
- [ ] Exclude joined/foreign workspaces from the current user's own payer quota.
- [ ] Add admin-configurable plan catalog and entitlements for 1, 3, 10 and finite enterprise capacity.
- [ ] Preserve historical plan definitions and subscriptions.
- [ ] Add independent configurable member/branch/module entitlements without inventing commercial caps.
- [ ] Reconcile downgrade and read-only workspace choices safely.
- [ ] Audit checkout, callbacks, webhooks, idempotency and provider adapters; reuse existing payment infrastructure.
- [ ] Ensure only verified payment events can activate/change paid subscription state.

## D — Authorization and modular access
- [ ] Apply profile-family eligibility.
- [ ] Apply module activation and subscription entitlement.
- [ ] Apply role/permission and Workspace/Branch scope.
- [ ] Apply archived and read-only restrictions.
- [ ] Enforce the same gates in controllers, services and navigation projection.
- [ ] Add cross-tenant and foreign-membership isolation tests.

## E — Unified dashboard and onboarding
- [ ] Pin the user's single free personal workspace independently of filters/context.
- [ ] Group commercial, industrial and contracting workspaces.
- [ ] Separate owned and shared memberships and show owner/role.
- [ ] Add a distinct archive section for authorized owners.
- [ ] Add search, family filters, counts and sorting.
- [ ] Build profile-specific Workspace cards with one valid primary entry action.
- [ ] Add family/profile selection to business workspace onboarding.
- [ ] Validate capacity before any persistent Workspace/Organization creation.
- [ ] Preserve form state on plan-selection return and prevent duplicate submissions.

## F — Subscription experience and design
- [ ] Publish pricing only from the central backend catalog.
- [ ] Display the current plan and consumed/remaining business workspace capacity.
- [ ] Display member/branch quotas only when configured.
- [ ] Add upgrade and downgrade journeys backed by server authorization.
- [ ] Show payment history and plan transition history using existing models.
- [ ] Provide respectful capacity guidance and non-intrusive upgrade prompts.
- [ ] Validate RTL, responsive behavior, scrolling, drawers, loading, empty and error states.
- [ ] Keep /ai and the owner-approved Juliet reference untouched.

## G — Quality and integration
- [ ] Add backend/feature/unit tests.
- [ ] Add frontend contract/component tests.
- [ ] Run TypeScript, lint/format and production build.
- [ ] Run SQLite migration/regression suite.
- [ ] Run MySQL 8.4 migration/regression suite.
- [ ] Run browser, responsive and accessibility checks.
- [ ] Run security and tenant-isolation suite.
- [ ] Trigger and review exact-head GitHub Actions.
- [ ] Fix all failures in the assigned feature branch and rerun.
- [ ] Update all mission records and prepare a review PR to development.
- [ ] Merge only after explicit owner approval; leave main untouched.