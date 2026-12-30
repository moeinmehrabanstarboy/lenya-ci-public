# External Reservation Channel Provider Contract

Status: **provider-neutral integration contract; no hotel, OTA, booking or channel-manager Provider is configured or connected.**

This contract defines the Lenya boundary for hotel reservation distribution, inventory availability, rate synchronization and reservation cancellation. A concrete adapter may be added only against the Provider's current official API contract and a verifiable sandbox. This document is not evidence of a live integration.

## Existing application boundary

- Adapter interface: `App\\Contracts\\Integrations\\ReservationChannelAdapter`.
- Registry: `App\\Services\\Integrations\\ReservationChannelRegistry`.
- Durable operation service: `App\\Services\\Integrations\\ReservationChannelOperationService`.
- Operation worker: `App\\Jobs\\ProcessReservationChannelOperation`.
- Recovery command: `reservation-channels:recover-operations`, scheduled every five minutes.
- Credential vault: `App\\Services\\Integrations\\WorkspaceIntegrationCredentialService`.
- Provider registry remains empty until a specific Provider is selected and verified.

Adapters return normalized outcomes only. They must not write directly to reservation, guest, room, inventory, rate, invoice, payment, receivable, payable or ledger tables. Existing domain services remain authoritative.

## Supported capability keys

| Capability | Direction | Required normalized intent |
|---|---|---|
| `reservations.pull` | Provider → Lenya | Fetch confirmed/modified/cancelled reservations incrementally using a scoped cursor or bounded date window. Imported reservations remain drafts until local mapping and validation are complete. |
| `availability.push` | Lenya → Provider | Publish available-to-sell room inventory after local holds, maintenance blocks, out-of-order rooms and safety buffers are applied. |
| `rates.push` | Lenya → Provider | Publish approved room-type/rate-plan values with explicit currency, occupancy, date and restriction scope. |
| `reservation.cancel` | Lenya → Provider | Request cancellation against a verified external reservation reference and idempotency key after local authorization and policy checks. |

## Normalized request envelope

Each operation retains the existing `ReservationChannelOperation` envelope: positive tenant/workspace/branch scope, one declared capability, a caller idempotency key, a bounded payload (64 KiB before encryption), encrypted durable storage and a canonical SHA-256 integrity hash.

Provider credentials are resolved only for the exact active Tenant and business Workspace. They are passed only through the in-memory `ReservationChannelOperation::$credentials` or `IntegrationConnectionScope::$credentials` probe property. They are never stored in the durable payload, audit event, idempotency hash, result, cursor or logs. Missing/revoked credentials are `not_configured`; a health check must not run without them.

The worker rechecks organization, subscription, module permission, active membership and branch scope immediately before a Provider action. It verifies persisted payload ciphertext and SHA-256 before resolving credentials or contacting the Provider. Corrupt or altered payload is a permanent failure.

## Reservation and availability mapping

A concrete adapter must document:

- Provider hotel/property/account ID mapped to one Lenya Workspace and allowed branches.
- Room-type and rate-plan mappings with explicit external references.
- Inventory unit, property timezone, date boundaries and occupancy rules.
- Minimum/maximum stay, closed-to-arrival and closed-to-departure restrictions.
- Local holds, maintenance and out-of-order rooms excluded from sellable availability.
- Currency and exact decimal precision for every published rate.
- Cancellation deadline, fee, refund and no-show semantics.
- Guest data minimization and local retention constraints.

Never publish raw physical room counts as sellable availability. Derive available-to-sell from authoritative local inventory after reservations, holds, maintenance blocks and safety buffers. Unknown mappings or unsupported currency/date semantics fail closed.

## Reservation import and lifecycle

A pulled reservation should normalize to stable Provider reservation/modification references; property, room type and rate plan; arrival/departure dates with explicit timezone; room count and occupancy; currency and exact gross/tax/fee values where available; status and change timestamps; only necessary guest identifiers; and a stable payload fingerprint/cursor.

Matching rules:

1. Match by Provider reservation reference within exact Provider account, Tenant, Workspace and mapped property.
2. Never match by guest name, email or amount alone.
3. Preserve modification sequence/source timestamps and reject stale updates.
4. Classify duplicate, changed, cancelled, partially imported and unmapped records.
5. Keep pulled reservations as drafts until an authorized user validates property, room type, taxes, price and inventory impact.
6. Do not create duplicate receivable, payment, invoice or journal postings for records already posted locally.

## Idempotency, retries and ambiguous outcomes

- Reuse the same Provider idempotency key for retried writes where supported.
- Treat a timeout after cancellation or availability/rate write as ambiguous; read Provider state before repeating a potentially non-idempotent action.
- Retry only documented transient errors with bounded backoff and jitter.
- Invalid credentials/mappings, policy rejection, unsupported capability and corrupted payload are permanent failures.
- Preserve processing lease fencing so late workers cannot overwrite a newer claim.
- Persist only safe external references and encrypted cursors, never raw Provider response bodies or guest payment details.

## Webhook and security requirements

Where supported, verify signature and timestamp/replay window before parsing/acknowledging; uniquely persist Provider event identity under mapped account/property scope; resolve Tenant/Workspace/branch from server-side mappings; enforce payload-size, JSON-depth and event allowlists; minimize guest data; never log payloads, tokens, signatures or raw exceptions; use bounded retries and auditable terminal failures.

## Connection health semantics

Report `connected` only after a real authenticated read-only probe succeeds with active credentials for the exact Workspace. Missing/revoked credentials are `not_configured`; failed/unavailable probes are `unknown` or `disconnected`. Storing a credential alone is not proof of connectivity.

## Provider onboarding gate

Before registering an adapter, record official API version and documentation; supported countries/currencies/property types/timezones; sandbox and test-property prerequisites; credential scopes/rotation/revocation; webhook signature and cursor semantics; property/room/rate mappings and cancellation behavior; rate limits/pagination/retry/ambiguous-write handling; sanitized fixtures and sandbox tests; operational owner and alert/reconciliation cadence.

Until those gates are met, the registry remains empty and no hotel/OTA Provider is represented as live-connected.
