# Hospitality External Reservation Providers — Decision Gates

**Status:** Internal adapter contract proposal only. No external provider is approved or connected.  
**Current product baseline:** Lenya's own branch-scoped reservation, availability, cancellation, check-in/out, folio and audit workflow.  
**Release rule:** Do not call a live provider, transmit guest data, accept provider credentials, or enable externally sourced inventory until the owner approves a named provider, legal/contractual terms, sandbox and data exchange scope.

## 1. Verified existing boundary

The current Hospitality service already supports internal reservation workflows, availability checks, revision/idempotency controls, branch-scoped events, and queueing workspace webhook/SMS notifications from reservation events. Those notifications are not a booking-platform integration: no OTA/provider adapter, provider inventory synchronization, external booking import, or provider confirmation mapping has been verified in this workstream.

The internal reservation remains authoritative until a provider is separately approved and an adapter has passed sandbox and failure-recovery tests.

## 2. Owner decisions required

| Gate | Choices / evidence required | Status |
|---|---|---|
| Provider identity | Named provider(s), service region, legal entity, product/API version and supported booking channel | Pending |
| Contract & API terms | Executed contract or accepted terms, rate limits, permitted storage/use, SLA and termination/export clauses | Pending |
| Sandbox | Provider-issued sandbox account, test properties/rooms, test credentials held outside source control, documented reset process | Pending |
| Data controller/processor | Owner-approved roles, purpose, data minimization, cross-border transfer assessment if applicable, retention and deletion instructions | Pending |
| Inventory authority | Lenya-primary, provider-primary, or explicitly partitioned ownership of room/rate/inventory | Pending |
| Booking lifecycle | Mapping for hold, confirmed, changed, cancelled, no-show, check-in and failed/reversed messages | Pending |
| Fees/settlement | Commission, taxes, payout timing, refund/chargeback and currency policy | Pending |
| Rollout | Provider allowlist, property-level opt-in, feature flag default off, kill switch and rollback owner | Pending |

No provider is selected in this document.

## 3. Recommended adapter boundary (pending approval)

- Define a provider-neutral interface behind a disabled-by-default integration flag. Keep provider-specific payloads and authentication in adapters; do not make the core reservation service depend on a vendor SDK.
- Treat inbound provider updates as untrusted commands. Verify signature/authentication, provider account/property mapping and replay window before resolving a local property/room/rate.
- Require an immutable external identity tuple (provider, provider_account, external_booking_id) with a unique index and an idempotency key. A repeated message with the same payload is a no-op; the same external identity with a different payload is a conflict requiring review, not an overwrite.
- Preserve both provider event ID and local reservation revision. Apply updates transactionally with row locks and an audit record. Never silently replace guest edits or local inventory state.
- Maintain an outbox for outbound events and an inbox/deduplication ledger for inbound events. Retry transient errors with bounded backoff; route poison messages to a review queue; expose last attempt and provider response code without logging secrets or unnecessary guest data.
- Enforce Tenant + Workspace + Branch + provider-account scope for every read/write. An integration credential must be scoped to one approved connection and stored in the secrets manager, never in the repository, database fixture, CI log, or user-facing exception.
- Do not send full guest identity data unless the owner approves each required field and purpose. Prefer provider reference tokens and minimal guest fields.
- Never assume a provider confirmation means payment settled. Lenya's financial ledger and folio remain authoritative for internal accounting; reconcile provider settlement/commission through a separately approved financial workflow.
- Preserve local availability invariants. A provider hold must reserve a known local inventory unit/room type under a short expiry; it must not bypass overlap/capacity checks.
- Support disconnect: stop new outbound events, retain import/export/audit evidence according to approved retention rules, and leave internal bookings usable.

## 4. Proposed API contract

### Inbound event envelope

provider, providerAccountRef, externalEventId, externalBookingId, eventType, occurredAt, receivedAt, schemaVersion, propertyRef, payloadHash, signatureMetadata, minimalPayload.

Guest identity data must not be copied into operational logs. The adapter validates and maps the payload before invoking the internal reservation command.

### Outbound command envelope

localReservationId, reservationRevision, branchId, commandKey, commandType, occurredAt, minimalPayload.

Outbound creation/update/cancel commands must be idempotent and retain a provider request/reference ID plus the provider's final response status.

## 5. Failure and reconciliation states

pending, sent, acknowledged, retryable_failure, permanent_failure, conflict_review, cancelled.

A provider timeout is not proof that a booking failed; query by idempotency/external reference before issuing a new create command. Duplicate inbound booking messages must not consume inventory twice. A mismatch in room, rate, currency, dates, status or property mapping must be quarantined for review.

## 6. Required release tests

- Feature flag off means no outbound network call and no external guest data disclosure.
- Invalid signature, wrong provider account/property, expired timestamp and replayed event fail safely.
- Duplicate event replay does not duplicate reservations, folios, holds or webhook records.
- Conflicting payload for an existing external booking is quarantined, not overwritten.
- Tenant/Workspace/Branch cross-scope references return no information.
- Provider timeout after a successful remote create is recovered by external-reference lookup.
- Room capacity/overlap remains correct under concurrent internal and provider bookings.
- Provider cancellation/refund does not silently alter an already-settled financial journal.
- Disconnect and key rotation work without disabling local operations.
- Logs, exceptions and audit metadata do not expose credentials or unnecessary guest PII.

## 7. Approval record

| Approval | Owner / reviewer | Evidence | Status |
|---|---|---|---|
| Named provider(s) and API version | Pending | Pending | Blocked |
| Contract, data-sharing scope and regional legality | Pending | Pending | Blocked |
| Sandbox and test property | Pending | Pending | Blocked |
| Inventory authority and conflict policy | Pending | Pending | Blocked |
| Guest data minimization/retention | Pending | Pending | Blocked |
| Settlement and fee accounting | Pending | Pending | Blocked |
| Rollout/kill-switch owner | Pending | Pending | Blocked |

**Release rule:** no real provider connection or data exchange until each applicable approval is recorded. Do not invent a provider, contract, credential or API behavior.
