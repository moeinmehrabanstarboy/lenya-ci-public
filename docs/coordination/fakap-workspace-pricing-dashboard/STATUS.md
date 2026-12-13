# Fakap — Workspace Pricing & Unified Dashboard Status

- Mission owner: Project owner
- Execution assistant: Fakap
- Repository: moeinmehrabanstarboy/lenya-ci-public
- Working branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Integration target: development
- Verified base: 15092388a9464a4b58dc6d9e97e67c75087ace08
- Main at start: e8a458e96ed9d49595469aaa0a87c5961a044729
- Last verified feature commit at initial checkpoint: c0d1e986988e48d0619a59ce84390e01f73c1a6
- Last updated: 2026-12-13 19:15:58 UTC
- Estimated overall completion: **10%**
- Current phase: **A — repository and architecture discovery**
- Source implementation: **not started**
- PR: not created
- Merge: not authorized; no merge performed

## Completed

- Verified the official repository and write access.
- Verified development HEAD and created the requested feature branch directly from its exact SHA.
- Verified main independently and did not modify it.
- Read repository instructions and branch governance.
- Registered the owner-assigned Fakap workstream in AGENTS.md and docs/coordination/branch-governance.md.
- Mapped current Tenant, Workspace, Organization, Plan, PlanEntitlement, Subscription and Payment architecture.
- Identified existing quota enforcement, archive accounting, read-only workspace selection, personal tenant provisioning and current dashboard composition.
- Completed initial design-pattern research; source links and intended adaptations are in DESIGN-RESEARCH.md.

## Confirmed architecture observations

- A Tenant owns one Subscription (subscriptions.tenant_id is unique); this is the current payer/account boundary.
- Workspace already distinguishes type=personal and type=business.
- EntitlementService centrally calculates business_workspaces and counts archived business workspaces because it does not filter archived_at.
- The current Plan catalogue is personal, business, and growth; its entitlements do not yet match the new 1/3/10/configurable model.
- Existing OrganizationBusinessType correctly contains the six commercial values and must not be polluted with industrial/contracting pseudo-types.
- Payments and webhook idempotency tables plus Stripe/Vandar adapters already exist; do not create a second payment ledger.
- Current registration provisioning is not idempotent and creates a personal Tenant, personal Workspace and personal-plan Subscription in one transaction.
- Dashboard shared props are currently scoped primarily to the current Tenant, so persistent access to the user's own personal workspace across tenant switching needs explicit design and tests.
- ChangeSubscriptionPlan records over-quota count but has no user selection/reconciliation workflow for writable workspaces.
- Existing active-plan DB triggers prevent changing live plan definitions and entitlements; legacy definitions must be preserved or migrated using a safe grandfathering strategy.

## Blockers / limitations

- The execution container cannot resolve github.com; a local clone attempt failed with DNS/network resolution. Therefore local PHPUnit, MySQL, TypeScript, frontend tests, browser tests and builds have not been run.
- GitHub repository APIs are accessible and have write permission. CI can be requested through a draft PR after a coherent implementation slice exists.
- No production payment settings or price decisions were changed. Current provider configuration and payment capability need a focused review before checkout is exposed.

## Next action

Finish discovery of tenant creation/migration data, payment webhook verification, workspace archive/restore and dashboard switching flows. Then lock the legacy-plan migration strategy and implement the Workspace Profile Catalog plus schema extension in a backwards-compatible migration.