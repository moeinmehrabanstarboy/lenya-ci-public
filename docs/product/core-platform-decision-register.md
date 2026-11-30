# Core Platform — Decision Register and Release Gates

This register separates implementation work from product, legal, provider, and operations decisions that must be approved before the Core Platform can be considered production-ready.

## 1. Subscription billing and payment

**Status: blocked on product and provider decisions. No live payment flow is enabled.**

The project owner must decide:

- Payment provider(s), merchant/legal entity, supported countries, and settlement currencies.
- Public prices per plan and billing intervals (monthly, annual, or both).
- Tax/VAT calculation, invoice requirements, and responsibility for tax evidence.
- Trial eligibility, trial duration, and whether a payment method is required at trial start.
- Upgrade/downgrade effective time, proration, credits, refunds, and failed-payment grace period.
- Automatic-renewal consent, cancellation disclosures, retry schedule, and dunning behavior.
- Whether billing is self-service or requires administrative approval during the first release.

Implementation acceptance criteria after approval:

- Checkout sessions are created server-side and are bound to the authenticated Tenant and selected Plan.
- Provider signatures are verified against the raw request body; webhook events are deduplicated using provider event IDs.
- Payment state is derived from verified provider events, never from browser redirects or client-supplied status.
- Amount, currency, plan, billing interval, and tax breakdown are snapshotted for each billing attempt.
- Retries and duplicate callbacks are idempotent; invalid, stale, replayed, or out-of-order events cannot grant entitlements.
- Subscription transitions and audit events are atomic; reconciliation can detect provider/application drift.
- Secrets are stored only in deployment secrets, never committed to the repository.

Until these decisions are approved, plan changes remain an internal, owner-authorized operation and must not be presented as a completed payment.

## 2. Fair-use and shared resource quotas

**Status: partially implemented.** The current backend enforces the configured business-Workspace count and makes excess Workspaces read-only without deleting data. The Growth plan currently has a multi-Workspace entitlement without a numeric fair-use ceiling.

Before adding further meters, approve the actual dimensions and thresholds. Candidate dimensions for evaluation (not current product promises) include:

- Active members per Workspace or Tenant.
- Active branches per business Workspace.
- Inventory records and retained attachments/storage.
- Monthly operational events or document volume.
- API/request throughput and background-job consumption.

For every selected meter, define:

- Scope: Tenant, Workspace, Branch, or user.
- Counting rule: what is included/excluded, and whether soft-deleted/archived records count.
- Window: instantaneous, daily, monthly, or rolling.
- Threshold and warning points, including grace behavior.
- Enforcement: block creation, throttle processing, charge overage, or read-only mode.
- Reset/reconciliation behavior and the user-visible usage explanation.

Acceptance criteria:

- Usage is measured server-side from authoritative records or durable usage events.
- Concurrent writes cannot exceed a hard quota due to a check-then-write race.
- Retries do not double-count usage.
- Usage calculations are explainable and auditable.
- Downgrades preserve data; any restriction is explicit, reversible, and consistent across all write paths.
- UI indicators are informational only; backend enforcement remains authoritative.

Do not invent numeric limits or silently impose a new restriction before approval.

## 3. Role and permission matrix

**Status: current owner/manager/member rules are enforced in the existing Workspace flows; a configurable permission matrix is not yet a product-approved contract.**

The owner must approve:

- Which roles exist at Tenant and Workspace scope.
- Whether managers can invite members, change roles, manage branches, view finance, or post transactions.
- Whether financial permissions are separated into view, create, reverse, export, and administer.
- Whether permissions are inherited from Tenant to Workspace or independently assigned.
- Who can transfer ownership and whether multi-owner Tenants are supported.

Acceptance criteria:

- Permission checks are centralized and server-side, not inferred from hidden UI controls.
- Every sensitive route and service uses the same policy.
- Role changes are audited and cannot remove the last effective owner.
- Existing role assignments receive an explicit, tested migration mapping.
- Tests cover allowed and denied actions for every role/scope combination.

## 4. Tenant ownership, closure, retention, and deletion

**Status: account deletion fails closed while Tenant ownership/data exists. No destructive Tenant closure flow is enabled.**

The owner and legal/privacy stakeholders must approve:

- Ownership transfer requirements and recovery when the owner is unavailable.
- Tenant closure and any cooling-off period.
- Financial-record retention periods and legal holds.
- Export format and who can request/download an export.
- Anonymization versus physical deletion, including audit-log treatment.
- Backup retention and deletion propagation expectations.
- Treatment of invoices, disputes, and unpaid balances.

Acceptance criteria:

- A Tenant cannot be orphaned by account deletion or owner deactivation.
- Closure is an explicit, authorized, audited state transition.
- Retention and deletion are scoped to legal requirements and documented data classes.
- Exports and deletion jobs are idempotent and resumable.
- No destructive migration or cleanup runs without a tested backup/restore procedure.

## 5. Production release gates

The following work requires the target deployment environment and owner/operator access:

- Run migrations against a recent production-like MySQL 8.4 snapshot and review row counts, indexes, foreign keys, execution time, and rollback limitations.
- Confirm database engine/table format, SQL mode, timezone, queue driver, scheduler, session driver, cache, and filesystem configuration.
- Configure backups, restore drills, monitoring, alerting, queue failure handling, and scheduled-command monitoring.
- Verify branch protection and required status checks for protected integration branches.
- Run an independent authorization/tenant-isolation penetration test, including IDOR, privilege escalation, invitation abuse, session invalidation, and cross-Tenant financial access.
- Reconcile subscription, ledger, and audit records after failure/retry scenarios.

CI passing against disposable test databases is not evidence that production data has been migrated or independently security-tested.

## 6. Current implementation boundary

Implemented on the isolated `ai-core-platform` branch:

- Tenant/Workspace ownership and isolation hardening.
- Branch/Organization consistency and lifecycle invariants.
- Workspace membership and invitation controls.
- Shared financial ledger, budgets, reports, audit events, and idempotent posting.
- Plan entitlements and server-side business-Workspace quota enforcement.
- Subscription cancellation scheduling, resumption, expiration, and immutable lifecycle history.
- Service contracts and route catalog.

Not claimed as complete:

- Live checkout, verified provider webhooks, invoices, renewals, refunds, or tax calculation.
- Numeric Growth fair-use quotas beyond the current Workspace entitlement.
- A configurable permission matrix beyond current role rules.
- Tenant ownership transfer, closure, retention, anonymization, or deletion workflows.
- Production migration approval or independent penetration-test certification.

This document is a release gate, not permission to choose commercial, legal, or destructive-data policies by assumption.
