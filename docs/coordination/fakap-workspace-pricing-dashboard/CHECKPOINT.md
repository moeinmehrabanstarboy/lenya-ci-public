# Fakap — Recovery Checkpoint

## Verified repository state

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Base / origin development at start: 15092388a9464a4b58dc6d9e97e67c75087ace08
- Main at start: e8a458e96ed9d49595469aaa0a87c5961a044729
- Feature HEAD at checkpoint creation: c0d1e986988e48d0619a59ce84390e01f73c1a6
- Updated: 2026-12-13 19:15:58 UTC
- Progress estimate: 10%; this is a workstream estimate, not a test pass rate.
- No source-code files changed yet.

## Last completed work

1. Confirmed repo metadata and permission to push.
2. Confirmed latest development SHA at task start and created the exact named branch directly from it.
3. Verified main separately; no changes have been made there.
4. Read AGENTS.md and docs/coordination/branch-governance.md.
5. Registered the owner-authorized Fakap branch/scope in those governance files.
6. Read the core Workspace, Tenant, Organization, Plan, PlanEntitlement and Subscription models; provisioning, workspace creation, entitlement and plan-change services; shared Inertia props, Dashboard and existing migrations/tests.

## Files changed on this branch

- Modified: AGENTS.md — owner-assigned Fakap governance exception.
- Modified: docs/coordination/branch-governance.md — exact branch, scope and release boundaries.
- Added: this mission document set (STATUS, CHECKPOINT, ROADMAP, DECISIONS, TASKS, CHANGELOG, TEST-REPORT, DESIGN-RESEARCH).

No application source has been modified at this checkpoint.

## Architecture facts to preserve

- Tenant is currently the subscription owner and has exactly one Subscription row; keep this as the payer boundary unless an evidenced limitation requires an explicit Billing Account extension.
- A personal Tenant currently provisions one personal Workspace and a personal Subscription.
- Business workspaces have type=business; personal workspaces have type=personal.
- The business_workspaces entitlement is enforced centrally by EntitlementService; the count includes archived workspaces.
- Plan/entitlement definitions are protected by database triggers while the plan has active subscribers. Do not bypass these protections.
- Payments, payment webhook event idempotency, Stripe and Vandar adapters already exist.
- OrganizationBusinessType currently allows only retail, restaurant, cafe, gaming_center, hotel, guest_house. Keep it that way.
- Current HandleInertiaRequests scopes workspace cards to the active Tenant; personal-workspace visibility across a foreign tenant context requires explicit owner-only projection and an authenticated return-to-personal context switch.
- Current subscription downgrade service calculates over-quota count but doesn't collect a selected retained set or offer a complete reconciliation lifecycle.
- AI /ai and Juliet's branch are outside scope. Jack's dashboard vertical implementation is also independently owned; coordinate by consuming its contracts and do not overwrite its work.

## Work in progress

- Complete discovery: tenant creation and migration/backfill assumptions; all plan seeds and legacy subscribers; current webhook signature verification and callback idempotency; branch and workspace archive/read-only protections; full dashboard and workspace switch paths.
- Decide how current business and growth plan records with potentially active subscribers are grandfathered while new public plans are introduced.
- Decide and document the deterministic ownership rule and repair process for personal workspace provisioning; do not arbitrarily pick a user/tenant in ambiguous legacy data.

## Test status

- No local tests were run. The local clone attempt failed because the execution environment could not resolve github.com.
- No PHPUnit, MySQL 8.4, SQLite, TypeScript, frontend contracts, browser, security or production build result is claimed.
- Existing tests discovered include PlanQuotaTest, ConcurrentPlanQuotaTest, EntitlementTest, SubscriptionLifecycleTest, BusinessWorkspaceCreationTest, WorkspaceArchiveLifecycleTest, TenantIsolationTest, TenantSwitchTest and WorkspaceModulePermissionEnforcementTest.

## Exact next step

1. Continue reading migrations for Tenant/User ownership and current payment/webhook services.
2. Read current dashboard component and WorkspaceCard in full, plus the tenant/workspace switch services.
3. Review current open PR/branch state for Jack and Assistant 3; do not modify their refs.
4. Add backwards-compatible workspace_profile and structured industrial/contracting metadata only after the backfill rule is proven.
5. Implement a single server-side WorkspaceProfileCatalog, then update workspace creation and shared dashboard props.
6. Add regression tests before moving to plan catalogue and safe downgrade UI.