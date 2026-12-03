# Specialized Operations Completion

## Scope and delivery boundary

This workstream is isolated on `feat/specialized-operations-completion`, based on `development`. It must not be merged into `main` directly. This document records the integration contracts and the external decisions required before production adapters can be enabled.

## 1. Gaming-centre physical equipment

### Required adapter boundary
- Keep the Laravel domain independent of vendor SDKs and local-network protocols.
- Model each physical endpoint as a workspace-owned device with a stable external identifier, device type, capabilities, status, last-seen timestamp, and credential reference.
- Route commands through a server-side device gateway; never expose device credentials or direct LAN access to browser clients.
- Verify signed device callbacks, timestamp freshness, replay identifiers, workspace ownership, and device-to-workspace binding.
- Make commands idempotent and persist command lifecycle states (queued, acknowledged, completed, failed, timed out).
- Provide a simulator/fake gateway for automated tests; production drivers must be opt-in per vendor and environment.

### Hardware acceptance criteria
- Device registration, revocation, heartbeat/offline detection, command authorization, retry policy, and audit trail.
- Tenant/workspace isolation on every read and write.
- No vendor-specific driver is considered production-ready until tested against the actual device model, firmware, network topology, and vendor protocol.

### External prerequisites
Actual device models, vendor documentation/SDKs, protocol and firmware versions, local gateway/network topology, and a test device are required. Do not invent a generic protocol and label it a real integration.

## 2. Restaurant kitchen queue and operations

### Required real-time contract
- Persist queue/order state as the source of truth; realtime messages are notifications, not the database.
- Publish events only after the transaction commits.
- Include event ID, workspace/branch ID, aggregate ID, sequence/version, event type, and occurrence time.
- Authorize subscriptions against the authenticated user's workspace and branch membership.
- Support reconnect/resume, duplicate delivery, ordering/version checks, and periodic state reconciliation.
- Keep a polling fallback when a realtime provider is unavailable.

### Operational states
Define explicit, validated transitions for accepted, preparing, ready, served, cancelled, and rejected states. Prevent stale clients from overwriting newer versions. Record actor, timestamps, and branch context for every transition.

### Acceptance criteria
Parallel kitchen stations receive updates without cross-branch leakage; duplicate/reordered events do not corrupt state; transaction rollback never emits a committed-order event; reconnect restores the current queue.

## 3. Ingredient cost and cost of goods sold

### Required costing model
- Store recipe versions and ingredient quantities in normalized units with explicit conversion rules.
- Record stock movements as immutable ledger entries; corrections use reversals, not destructive edits.
- Preserve purchase price, landed cost components, supplier, lot/batch, and effective date.
- Choose and document a costing policy per organization (for example weighted average or FIFO); never silently mix methods.
- Snapshot the recipe and cost inputs used by each completed sale so historical margins remain reproducible.
- Handle waste, yield, preparation loss, transfers, returns, and negative-stock policy explicitly.

### Acceptance criteria
Unit conversions are deterministic; recipe cost reconciles to ingredient ledger movements; historical reports do not change when a recipe or supplier price is edited; concurrent consumption cannot oversell stock.

## 4. Hospitality reservation and external management integrations

### Required adapter boundary
- Use provider-neutral reservation and availability contracts with vendor-specific adapters.
- Map external property, room type, room, rate plan, reservation, guest, and cancellation identifiers to workspace-scoped records.
- Verify webhook signatures and timestamps; deduplicate provider event IDs and support replay-safe processing.
- Use idempotency keys for outbound create/update/cancel requests.
- Reconcile availability and reservation changes to handle delayed, duplicated, or out-of-order provider events.
- Protect guest personal data and restrict access by role and property/branch.

### External prerequisites
Provider(s) to support, API documentation, sandbox credentials, webhook configuration, rate limits, and the source-of-truth policy for availability and pricing. Until supplied, integrations remain disabled and only contract tests/mocks are appropriate.

## 5. Financial and invoicing workflows dependent on policy

### Required policy model
- Keep tax registration, jurisdiction, tax rates, invoice numbering, rounding, fiscal periods, and document requirements configurable and versioned by legal entity.
- Persist the applied policy snapshot on each issued invoice; later policy changes must not rewrite historical documents.
- Separate draft, issued, voided, credited, paid, and partially paid states with guarded transitions.
- Use immutable financial entries and compensating credit/debit documents for corrections.
- Reconcile invoice totals, tax breakdowns, payment allocations, refunds, and ledger postings in one transaction or an outbox-backed workflow.
- Require explicit policy configuration before issuing legally binding invoices; do not hardcode a jurisdiction or claim tax compliance without review.

### External prerequisites
Operating jurisdictions, entity tax registrations, invoice legal requirements, numbering rules, rounding rules, and accountant-approved treatment of discounts, deposits, cancellations, and refunds.

## Cross-cutting security and reliability requirements

- Every operation is tenant/workspace/branch scoped and authorized server-side.
- Secrets are stored encrypted and never returned to Inertia props, logs, or exception messages.
- External calls use bounded timeouts, retries with backoff, circuit breaking where appropriate, and idempotency.
- Use an outbox/inbox pattern for reliable event delivery and deduplication.
- Audit security-sensitive actions without logging payment credentials, guest secrets, or device credentials.
- Add feature flags and per-workspace enablement; default all external integrations to disabled.
- Provide fake adapters and deterministic contract tests for CI.

## Completion gates

This workstream is not considered 100% complete merely because interfaces or mock adapters exist. Completion requires:
1. Repository implementation and automated tests for each internal contract.
2. Successful CI on this branch and a clean comparison against current `development`.
3. Real sandbox/integration tests for each selected hardware, realtime, hospitality, and fiscal provider.
4. Written approval of unresolved commercial, accounting, and jurisdiction-specific policies.
5. A reviewable pull request targeting `development`; never merge directly into `main`.

## Current execution note

The repository branch has been created from `development`. The current repository inspection confirms Laravel 13 and the application's PHP/React CI scripts. This file is an implementation contract, not evidence that physical devices, third-party providers, or jurisdictional fiscal rules have already been integrated. Those require provider/device specifications and credentials, plus executable integration tests.
