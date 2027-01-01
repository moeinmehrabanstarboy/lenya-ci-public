# Subscription & Entitlements — Backend Contract

> **وضعیت این سند:** این قرارداد، مبنای تاریخی Entitlementها را نگه می‌دارد. وضعیت جاری کاتالوگ، قیمت‌گذاری، مدیریت پلن و Providerها در [قرارداد جدید Backend](subscriptions/backend-contract.md) و [تعریف تجربه پلن‌ها](plan-experience.md) ثبت می‌شود. در صورت تعارض، مستندات جدیدتر و وضعیت واقعی شاخه `development` مرجع‌اند.

## Scope and ownership

This document describes the existing subscription foundation and the shared entitlement contract. Tenant is the subscription owner. Workspace and module access must be resolved from the active server-side Tenant context; a client-supplied tenant/workspace ID is never authorization.

The repository now includes Vandar and Stripe checkout/provider adapters, payment lifecycle handling and an allowlisted platform-admin plan catalogue editor. These code paths are not equivalent to Production activation: new commercial prices still require owner approval, and live payment remains gated by provider/merchant settings, jurisdiction and tax policy. The current public catalogue is `start`, `growth_3` and `professional`, alongside the permanent personal workspace. `enterprise` is shown as a contact-led custom offer while remaining unpublished for self-service checkout.

## Existing foundation retained

- `Plan` and `PlanEntitlement` define the plan catalogue and JSON feature/quota values.
- `Subscription` belongs to one Tenant and references one Plan.
- `SubscriptionEvent` records immutable lifecycle history.
- `ManageSubscriptionCancellation` schedules cancellation at period end and resumes a scheduled cancellation.
- `ChangeSubscriptionPlan` is an internal transactional service. It requires the active Tenant owner, an active subscription and an active target plan; it records an event and audit record. It does not collect payment.
- `ExpireSubscriptions` changes ended active subscriptions to `expired` or `canceled`, appends history and audit events. It is scheduled hourly with overlap prevention.
- `CreateBusinessWorkspace` checks the business-workspace quota inside its transaction while holding the Tenant membership and Subscription locks.
- `HandleInertiaRequests` publishes the subscription lifecycle status, effective flag, start/end dates, scheduled-cancellation flag, plan, effective features, quotas and Workspace read/write capability summary to the frontend.
- `ShowPlansController` uses the same canonical snapshot to mark a plan as current only while its subscription is effective; expired subscriptions are not presented as active plans.

## Canonical entitlement service

Use `App\\Services\\Subscriptions\\EntitlementService`; do not parse `plan_entitlements` independently in module controllers.

### `snapshotForTenant(Tenant $tenant)`

Returns the latest subscription record (including expired/canceled status), an `is_effective` flag, resolved feature values, business Workspace quota usage and the IDs of business Workspaces that retain write access.

The service fails closed unless the supplied Tenant matches `CurrentTenant`. A missing, not-yet-started or expired subscription resolves to no features and no writable business Workspaces; the latest subscription status remains available for account UI.

### `allows(Tenant $tenant, string $featureKey, ?Workspace $workspace = null, bool $forWrite = false)`

Returns false when the active subscription or feature is missing, malformed or disabled. A value with `enabled: true` grants the feature. A quota value grants availability only when its mode is `multi` or its numeric limit is greater than zero. When `forWrite` is true, the active Subscription row is locked; call it inside the same transaction as the protected mutation.

### `assertFeature(...)`

Same resolution as `allows`, but throws an authorization exception when the feature is not included. Pass `forWrite: true` for mutations and call from inside the transaction.

### Business Workspace quota methods

- `assertCanCreateBusinessWorkspace`: must run inside the Workspace-creation transaction. It locks the active Subscription row and checks the authoritative quota.
- `writableBusinessWorkspaceIds`: returns the oldest eligible business Workspaces first (creation timestamp, then ID). This gives deterministic behavior after a downgrade.
- `assertCanWriteBusinessWorkspace`: rejects a Workspace outside the active Tenant or outside the current plan's writable set. Use it inside the transaction for every business Workspace mutation.
- `assertCanUsePersonalFinance`: restricts Personal Finance to the Tenant's personal Workspace and supports a Subscription lock for writes.

The Workspace quota counts all business Workspaces, including archived Workspaces. Downgrades never delete or transfer data. Workspaces beyond the quota remain visible but become read-only; a later upgrade can restore write access according to the deterministic ordering.

### Per-Workspace member and branch quotas

The approved plan limits are stored separately in \`plan_quotas\`; they are not inferred from frontend labels or editable JSON supplied by a request.

| Plan code | Active Workspace members | Branches |
|---|---:|---:|
| \`personal\` (A) | 3 | 1 |
| \`business\` (B) | 10 | 3 |
| \`growth\` (C) | 1,000 | 10 |

**Current shared-workspace catalogue:** `start` provides 1 business Workspace, 3 members and 3 branches per Workspace; `growth_3` provides 3 business Workspaces, 10 members and 5 branches per Workspace; `professional` provides 5 business Workspaces, 30 members and 5 branches per Workspace. These member/branch quotas are stored in `plan_quotas` and enforced server-side. The Enterprise offer is shown as a contact-led custom card, but remains unpublished for self-service checkout. The older table above describes historical plan codes only.

The personal Workspace and Personal Finance remain free and permanent alongside the paid business-workspace plans. The finalized commercial migration configures prices and quotas for the three published business plans; each includes the 13 base modules from `WorkspaceProfileCatalog`; their actual `workspace_modules` entitlement remains centrally configurable and is what the public comparison page renders.

Both limits are per Business Workspace, not shared across every Workspace in a Tenant.

Temporary plan rewards snapshot both `plan_entitlements` and `plan_quotas` into the reward grant at redemption. While the grant supplies the stronger plan level, feature capabilities and member/branch limits are resolved from those immutable snapshots rather than from mutable live catalogue rows. The grant snapshot is protected by model-level and database-level update guards. Existing grants are backfilled from the quota definitions present at migration time; historical quota values from before snapshot support cannot be reconstructed if they had already changed.

- The member count includes the Workspace owner and all active \`workspace_user\` memberships. Inactive memberships do not consume a seat. Pending invitations do not reserve seats; invitation acceptance re-checks the quota under the Workspace and Subscription locks.
- All Branch rows count toward the branch quota, including inactive Branches. Deactivating a Branch cannot be used to bypass the limit.
- Member additions, invitation acceptance and Branch creation run inside a transaction after locking the target Workspace and active Subscription. Concurrent requests therefore serialize their quota checks.
- Lowering a plan does not delete members, branches or business data. New additions are blocked when the Workspace is outside the plan's writable set or its applicable quota is full. Owners can still reduce access and revoke pending invitations.
- Direct quota-row insert/update/delete operations are protected while a plan has an active subscriber. Changing quotas for an active plan requires an explicit, reviewed plan-change process rather than an ordinary application write.

**Plan A compatibility note:** the existing \`personal\` plan still has \`business_workspaces.limit = 0\` and is personal-finance-only. Its 3-member/1-Branch quota values are configured, but they do not enable a Business Workspace. If Plan A is intended to include one Business Workspace, that is a separate product entitlement change and must be approved explicitly; the quotas alone must not silently change the plan's product scope.



### Finalized commercial catalog (Iran)

| Plan | Monthly | Annual upfront | Effective monthly on annual billing | Annual saving |
|---|---:|---:|---:|---:|
| Start | 319,000 Toman | 3,300,000 Toman | 275,000 Toman | 14% |
| Growth | 590,000 Toman | 5,400,000 Toman | 450,000 Toman | 24% |
| Professional | 780,000 Toman | 7,800,000 Toman | 650,000 Toman | 17% |

Transactions, documents, receipts, cheques and financial turnover have no plan-level cap. Paid-plan Flame use is currently uncapped at the subscription tier; the Personal tier includes 30 initial requests per account with no recurring reset. This is enforced transactionally in `ai_usage_counters`; active commercial subscriptions are exempt from the Personal cap. Online support is offered on every tier. Proposed per-Tenant storage capacities (10/25/50 GB) must not be marketed until storage usage is measured and enforced by the backend.

## Plan definition integrity

- Plans with active subscribers cannot have their semantic definition or entitlements changed through ordinary admin configuration.
- Price amount, yearly amount, currency, billing interval, Stripe Price IDs and tax-inclusive flag cannot change while the plan has an active subscriber or an unresolved payment (`pending`, `gateway_unknown`, `refund_pending`). Both the Eloquent model and MySQL/SQLite migration `2026_12_18_235200_protect_plan_billing_terms.php` enforce this billing-term lock.
- Active/published flags may be changed to stop new sales; this does not rewrite, transfer or cancel existing subscriptions.
- A Subscription cannot be reassigned to another Tenant through Eloquent or direct SQL; Tenant ownership is immutable after creation. Feature keys are centralized as constants in `EntitlementService` and reused by plan display, plan changes and shared props.
- Plans referenced by subscription or subscription-event history cannot be deleted.
- A plan may be deactivated to stop new selection without invalidating existing active subscriptions.
- Eloquent guards provide application-level feedback; migration `2026_12_01_234000_protect_active_subscription_plan_definitions.php` adds MySQL and SQLite triggers for direct database writes.

## Lifecycle and API status

| Capability | Current backend state |
|---|---|
| Read active plan and quota summary | Shared Inertia tenancy props |
| Read current subscription, effective features and quotas as JSON | `GET /api/subscription/current` (`subscription.current`) |
| Plan catalogue read | `GET /plans` |
| Vandar Checkout | `POST /plans/checkout`; implemented and environment-gated |
| Stripe Checkout | `POST /plans/checkout/stripe`; implemented and environment-gated |
| Vandar direct-debit authorization | `POST /plans/checkout/direct-debit`; requires separate enablement and explicit user consent |
| Downgrade with Workspace retention selection | `POST /subscription/downgrade` |
| Schedule cancellation / resume | `POST /subscription/cancellation` / `POST /subscription/cancellation/resume` |
| Provider callbacks / webhooks | Vandar callbacks and signed `POST /webhooks/stripe` |
| Refund | `POST /payments/{payment}/refund`; authorization and payment state checked in Backend |
| Expire ended subscriptions | Hourly `subscriptions:expire` scheduler |
| Admin plan editor | `GET /admin/growth/plans`, `PATCH .../{plan}/quotas` and `PATCH .../{plan}/commercial`; allowlisted Platform Admin only |
| Production payment collection | Not active by default; requires explicit owner approval, merchant credentials, jurisdiction/currency/tax policy and sandbox acceptance |

## Personal Finance route enforcement

All Personal Finance web routes are grouped behind `entitlement.personal-finance`. The middleware resolves the active Tenant and its personal Workspace server-side and calls `assertCanUsePersonalFinance`; a missing, expired or disabled entitlement denies access even when a caller bypasses the frontend.

For mutating HTTP methods, the middleware holds a row lock on the active Subscription for the duration of the request transaction. This serializes Personal Finance writes against the transactional plan-change service. Existing Personal Finance domain services may use nested transactions on the same connection. Read-only requests perform the entitlement check without holding a write lock.

## Module integration contract

1. Resolve Tenant from `CurrentTenant`; resolve Workspace from the server-side route/context and verify `workspace.tenant_id === tenant.id`.
2. Keep role/permission checks separate from subscription entitlements. Both must pass.
3. For business mutations, call `assertCanWriteBusinessWorkspace` in the same transaction as the mutation.
4. For feature-specific gates, call `assertFeature` with a stable feature key. Missing entitlements deny access.
5. For Personal Finance mutations, call `assertCanUsePersonalFinance(..., forWrite: true)`.
6. Never trust frontend flags, quotas, Tenant IDs or Workspace IDs as proof of entitlement.
7. Do not duplicate quota arithmetic in vertical controllers. Reuse this service.
8. Keep the existing Shared Operations and Financial Ledger services as the only sources for operational/financial side effects.

Assistant 1's business vertical implementation already consumes `assertCanWriteBusinessWorkspace` in Restaurant, Gaming, Hospitality, Store catalog and business financial integration services. This workstream only changes the shared subscription service and does not edit those vertical implementations.

## Owner validation handoff — not executed by this workstream

- Run the new migration on MySQL 8.4 and supported SQLite test configuration; verify trigger creation and rollback.
- Verify direct SQL and Eloquent attempts to mutate active Plan/PlanEntitlement definitions are rejected; verify deactivation of a plan remains possible.
- Verify Eloquent and direct SQL attempts to change an existing Subscription's tenant_id are rejected.
- Verify active, future-start, expired, past-due, canceled and missing subscription cases fail closed as intended.
- Race two business Workspace creations against the same Tenant and verify the configured quota cannot be exceeded.
- Change a Tenant from a multi-business plan to a one-business plan; confirm only the oldest eligible Workspace remains writable and all other data stays intact/read-only.
- Upgrade again and verify eligible Workspaces regain write access.
- Verify cross-Tenant Tenant/Workspace objects are rejected by every public entitlement method.
- Verify cancellation schedule/resume, expiry command idempotency, immutable event history and audit records.
- Verify Inertia props retain the existing frontend contract for current plan, businessWorkspace mode/limit/used/canCreate, and per-Workspace read/write flags.
- Verify every Personal Finance route (dashboard, accounts, transactions, categories, reversals, budgets, goals, reports/export and calendar) rejects missing/expired/disabled personal-finance entitlement, including direct POST/PATCH requests.
- Race a Personal Finance write against a plan downgrade and verify the subscription row lock serializes both operations.

Existing repository test cases currently mutate `plan_entitlements` for plans that already have active subscribers (including Personal Finance entitlement and Workspace downgrade scenarios). Those fixtures conflict with the new plan-integrity rule and must be revised by the owner to prepare a test plan before attaching an active subscription, or to use a deliberately isolated test fixture that does not weaken production guards.

No tests, builds, static analysis, migrations or audits were run by the assistant. The owner is responsible for all validation and acceptance.
