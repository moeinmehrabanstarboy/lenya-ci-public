# Fakap — Task Checklist

Legend: TODO, IN_PROGRESS, BLOCKED, DONE.

## Governance and discovery
- [x] DONE Verify the official repository, branch ownership and write permissions.
- [x] DONE Establish the assigned feature branch from development.
- [x] DONE Preserve main and use regular merge commits only.
- [x] DONE Inventory Workspace, Tenant, Organization, Subscription, Plan, Entitlement, Billing, Membership and Permissions.
- [x] DONE Review personal ownership/backfill, archive/restore, read-only and concurrency paths.
- [x] DONE Review Vandar/Stripe adapters, webhook transitions and idempotency paths.
- [x] DONE Verify design patterns from official product documentation and record sources.

## Data model and migration
- [x] DONE Keep personal/business Workspace type separate from commercial/industrial/contracting profile family.
- [x] DONE Preserve the six existing OrganizationBusinessType values.
- [x] DONE Add structured industrial and contracting metadata.
- [x] DONE Add explicit personal Tenant owner and guarded, fail-closed migration preflight.
- [x] DONE Make personal Tenant/Workspace provisioning idempotent and owner-verified.
- [x] DONE Keep legacy Plan, Subscription, Payment and event history intact.
- [x] DONE Add tenant-scoped retained-workspace selections with composite foreign keys.

## Entitlement and plan catalogue
- [x] DONE Add Start (1), Growth (3), Professional (10) shared business-workspace plans.
- [x] DONE Count all business families and archived spaces against one payer-owned quota.
- [x] DONE Exclude personal Workspace and foreign memberships from the payer's business quota.
- [x] DONE Keep existing subscribed legacy plan definitions grandfathered.
- [x] DONE Add independent profile-module compatibility and plan-module entitlement checks.
- [x] DONE Add platform-admin plan quota/module editor for the new plan catalogue only.
- [x] DONE Protect active subscriptions and pending/gateway_unknown/refund_pending payments from live plan-definition changes.
- [x] DONE Keep prices and provider price IDs unset; do not simulate payment.
- [ ] BLOCKED Configure member/branch limits only after the owner approves the commercial policy; values intentionally remain unset.
- [x] DONE Keep Enterprise unpublished until finite capacity and module configuration are available.

## Upgrade, downgrade and workspace lifecycle
- [x] DONE Require owner-selected retained workspaces for a downgrade beyond capacity.
- [x] DONE Keep excess/archived records; make over-capacity workspaces read-only instead of deleting.
- [x] DONE Reconcile paid upgrade capacity without removing the owner's prior selected workspaces.
- [x] DONE Prevent provider callbacks from silently downgrading an account.
- [x] DONE Keep archived workspaces out of the active dashboard while still counting them toward quota.

## Dashboard and onboarding
- [x] DONE Keep the owner's personal Workspace pinned and independent of tenant switching and business-family filters.
- [x] DONE Group commercial, industrial and contracting workspaces.
- [x] DONE Separate collaborative workspaces and show owner/role.
- [x] DONE Add authorized archive section, search, counts, filters and sorting.
- [x] DONE Use profile-specific cards with one valid primary action.
- [x] DONE Add family/profile selection and server-side quota validation before persistent creation.
- [x] DONE Review multistep form flow and prevent partial/duplicate workspace creation.
- [x] DONE Show subscription capacity, payment and plan history from central backend data.
- [x] DONE Keep AI /ai and Juliet UI outside this mission.

## Security and verification
- [x] DONE Add personal owner isolation and cross-Tenant tests.
- [x] DONE Add downgrade selection, owner-only HTTP and foreign Tenant ID rejection tests.
- [x] DONE Add profile-family service/route tests and AI fixtures.
- [x] DONE Add plan-admin allowlist, finite quota, protected-plan and uncertain-payment feature tests.
- [ ] IN_PROGRESS Run current-head complete SQLite/static/frontend tests.
- [ ] IN_PROGRESS Run current-head MySQL 8.4 migration, test and rollback/reapply suite.
- [ ] IN_PROGRESS Run current-head payment, webhook, security and Assistant 1/2/3 workflows.
- [ ] IN_PROGRESS Run current-head frontend format, TypeScript, contract tests and production build.
- [ ] TODO Finish desktop/tablet/mobile browser, RTL, scrolling, accessibility and visual regression verification.
- [ ] TODO Complete final PR #141 review and receive explicit owner approval before merge into development.
- [ ] TODO Wait for project-owner local acceptance before any main release.
