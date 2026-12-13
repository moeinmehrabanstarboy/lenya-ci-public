# Fakap — Task Checklist

Legend: TODO, IN_PROGRESS, BLOCKED, DONE.

## Governance and discovery
- [x] DONE Verify repository and write permissions.
- [x] DONE Verify development and main SHAs.
- [x] DONE Create the assigned branch from development.
- [x] DONE Register branch authorization in repository governance.
- [x] DONE Inventory core Tenant/Workspace/Subscription/Plan/Entitlement design.
- [ ] IN_PROGRESS Review tenant ownership and personal provisioning migrations.
- [ ] TODO Review payment providers, callbacks and webhook verification.
- [ ] TODO Review all archive/restore/read-only paths and authorization coverage.
- [ ] TODO Record baseline test/CI state where tooling allows.

## Data model and migration
- [ ] TODO Define Workspace Profile identifiers and family catalog.
- [ ] TODO Add Workspace profile field with safe legacy backfill.
- [ ] TODO Add structured industrial/contracting Organization metadata without new OrganizationBusinessType values.
- [ ] TODO Design explicit unique owner relation for permanent personal workspace.
- [ ] TODO Make personal provisioning idempotent and race-safe.
- [ ] TODO Add migration preflight for duplicate/ambiguous personal ownership.
- [ ] TODO Preserve plan/subscription/event/payment history.

## Entitlement and plan catalog
- [ ] TODO Add Start (1), Growth (3), Professional (10), finite configurable Enterprise.
- [ ] TODO Avoid mutating old plan/entitlement definitions with active subscribers.
- [ ] TODO Remove old unbounded mode from any new sales/catalog surface; grandfather legacy records safely.
- [ ] TODO Keep all prices unset until configured centrally by an authorized operator.
- [ ] TODO Configure member/branch/module entitlements independently without inventing final limits.
- [ ] TODO Ensure all family types consume the same payer-owned quota.
- [ ] TODO Ensure foreign membership never consumes the member's own payer quota.
- [ ] TODO Reconcile downgrade retained-workspace selection and read-only behavior.

## Dashboard and onboarding
- [ ] TODO Pin own personal workspace across tenant switches and filters.
- [ ] TODO Group commercial, industrial and contracting workspaces.
- [ ] TODO Separate owned and shared memberships.
- [ ] TODO Show owner/role and family-specific single primary CTA.
- [ ] TODO Separate archive list; archive continues to count toward quota.
- [ ] TODO Add profile family/profile selection and multi-step onboarding.
- [ ] TODO Preserve form data when returning from plans; avoid partial records.
- [ ] TODO Add pricing and subscription usage/history experience.

## Security and verification
- [ ] TODO Personal workspace owner isolation and IDOR tests.
- [ ] TODO Tenant membership and foreign payer/quota isolation tests.
- [ ] TODO Concurrency and duplicate provisioning/workspace creation tests.
- [ ] TODO Payment webhook signature and idempotency tests.
- [ ] TODO Profile/module/role/branch/read-only authorization matrix.
- [ ] TODO SQLite and MySQL migrations, rollback and regression tests.
- [ ] TODO TypeScript, lint, frontend tests, build and browser tests.
- [ ] TODO Security and exact-head GitHub Actions validation.