# External Commerce Channel Provider Contract

Status: **provider-neutral implementation contract; no marketplace provider is configured or connected.**

This contract defines the boundary for marketplace, social-commerce and external POS adapters. It does not claim that a provider API, credential store, webhook subscription or sandbox has been configured. A concrete adapter may be added only against the provider's current official API specification and a verifiable sandbox.

## Existing application boundary

- Adapter interface: `App\\Contracts\\Integrations\\CommerceChannelAdapter`.
- Registry: `App\\Services\\Integrations\\CommerceChannelRegistry`.
- Durable operation service: `App\\Services\\Integrations\\CommerceChannelOperationService`.
- Operation worker: `App\\Jobs\\ProcessCommerceChannelOperation`.
- Recovery command: `commerce-channels:recover-operations`, scheduled every five minutes.
- Provider registry is intentionally empty in `config/commerce_channels.php`.

Adapters return normalized outcomes only. They must not write directly to sales, purchase, inventory, receivable, payable, cash-shift or ledger tables. The existing application services remain authoritative for validation, inventory, finance, permissions and posting.

## Supported capability keys

| Capability | Direction | Required normalized intent |
|---|---|---|
| `catalog.publish` | Lenya → provider | Publish selected workspace catalog items and retain safe external item references. |
| `inventory.publish` | Lenya → provider | Publish available-to-sell quantities for selected branch/warehouse mappings. |
| `orders.pull` | Provider → Lenya | Fetch orders incrementally using a provider cursor or bounded time window. Imported orders remain drafts until local validation and an authorized posting action. |
| `orders.cancel` | Lenya → provider | Cancel a provider order using its external reference and an idempotency key. |
| `orders.refund` | Lenya → provider | Request a refund only after finance authorization and validation against the local sale/refund state. |
| `settlements.pull` | Provider → Lenya | Fetch settlement batches, fee/refund breakdowns and line-level order references for reconciliation. Pulling data must not itself post a journal entry. |

## Normalized request envelope

Every operation must retain the existing `CommerceChannelOperation` envelope:

- positive `tenant_id`, `workspace_id` and `branch_id`;
- provider key and one supported capability key;
- caller-generated idempotency key (16–64 safe ASCII characters);
- bounded, JSON-compatible payload (maximum 64 KiB before encryption).

The operation service encrypts the persisted payload and cursor, hashes canonical payload JSON, rejects changed-payload idempotency replay, rechecks active membership/permissions immediately before provider execution, and fences stale workers. Provider adapters must additionally use the same idempotency key with the provider whenever its API supports it.

Provider credentials must be resolved only for the exact tenant/workspace. Never fall back to another tenant, a global credential, a default account, or an operator's personal session.
- Workers resolve active secrets after authorization and payload-integrity checks, then expose them only on the in-memory `CommerceChannelOperation::$credentials` property. A connection probe receives the same provider-specific values on `IntegrationConnectionScope::$credentials`.
- Credentials never enter the persisted payload, idempotency hash, audit metadata, result, cursor or application logs. Adapters must not serialize or log operation/scope objects. Missing/revoked credentials are `not_configured` and do not trigger a connection probe.

## Payload mapping requirements

Concrete adapters must document and validate their operation-specific payload schema. The following fields are the minimum normalized concepts; providers may use different wire names:

- Catalog: workspace-local product reference, SKU, title, currency, unit price, active state and explicitly mapped attributes.
- Inventory: workspace-local SKU/product reference, branch/warehouse mapping, available-to-sell quantity, unit and observation timestamp. Never publish raw on-hand quantity when local reservations or safety stock reduce sellable availability.
- Order pull: provider cursor or bounded `from`/`to` window, branch/channel mapping and an explicit page limit.
- Order cancellation/refund: external order/line reference, reason code, currency, amount where applicable and local source reference. Refund amounts must not exceed the remaining refundable amount validated by the finance service.
- Settlement pull: provider cursor or bounded settlement period and the exact channel/account mapping.

Reject unknown currencies, ambiguous branch mappings, duplicate external identifiers with changed payloads, unbounded pagination, invalid decimal precision and unrecognized status transitions. Preserve the provider's original external reference as a safe identifier, not as a raw response body.

## Settlement reconciliation contract

A settlement batch must normalize to:

- provider and external settlement/batch reference;
- provider account/channel mapping and branch scope;
- currency and settlement period;
- gross sales, discounts, fees/commissions, refunds/chargebacks, adjustments and net payout as separate exact-decimal totals;
- provider settlement timestamp and expected/actual payout reference when available;
- line-level external order reference, local source reference, gross amount, fee, refund/adjustment and net contribution.

Reconciliation must be explicit and repeatable:

1. Verify the provider batch identity, currency, scope and payload hash.
2. Match each line to a local posted sale/refund using stable external and local source references; never match by amount alone.
3. Classify unmatched, duplicated, changed, partially settled and out-of-period lines without silently discarding them.
4. Verify `gross - discounts - fees - refunds +/- adjustments = net` at both batch and line level using decimal arithmetic.
5. Compare the net payout with the bank transaction or bank statement when available.
6. Present differences and require an authorized finance user to resolve them.
7. Only then create a local reconciliation record and, where accounting policy explicitly defines the treatment, a journal entry linked to the source settlement. Never create duplicate revenue or refund postings for sales already recorded in Lenya.

For `settlements.pull`, a successful adapter may return one normalized batch on the in-memory `CommerceChannelOperationResult::$settlementBatch` field. The operation worker verifies the returned Provider key, then passes the normalized batch to `WorkspaceCommerceSettlementService::ingest`. The batch payload is never copied into the durable operation row, operation result, cursor or Audit metadata. A malformed batch or a Provider-key mismatch fails permanently; transient database failures retain the bounded retry behavior.

A provider's settlement report is evidence for matching, not an authoritative replacement for Lenya's sales ledger or bank statement. Fees, chargebacks, reserves and delayed payouts require distinct classifications; do not collapse them into a single generic expense.

## Webhook and security requirements

- Verify webhook signatures against the exact provider's documented signing algorithm, timestamp tolerance and secret version before parsing or acknowledging an event.
- Persist a provider event ID with a unique scoped key and durable processing marker. A duplicate may be acknowledged only after the first event is durably processed.
- Enforce body-size limits, content-type allowlists, bounded JSON depth and strict event-type allowlists.
- Treat webhook payloads as untrusted input. Never trust tenant/workspace/branch IDs supplied by the provider without resolving them through a server-side credential/channel mapping.
- Do not log access tokens, signature headers, guest/customer payment data, raw provider bodies or raw exception messages.
- Use bounded retries for transient errors; permanent validation/authentication failures must fail closed. Ambiguous timeout after a provider-side write must enter reconciliation rather than blindly repeating a non-idempotent action.
- Connection health may be reported as connected only after a real authenticated read-only probe succeeds for that exact workspace. Missing credentials or an unverified probe must remain `not_configured` or `unknown`.

## Authorization requirements

- Catalog and inventory publishing require the workspace's actual operations/store module management permission and active branch access.
- Order pull/cancel require the relevant workspace module permission and branch access.
- Refund and settlement operations additionally require `finance.manage` and finance module support.
- The worker must re-evaluate all of these conditions at execution time. Queue-time authorization is not a permanent grant.
- No provider-side action may be triggered from an unauthenticated webhook before signature verification and server-side scope resolution.

## Provider onboarding gate

Before adding a provider adapter, record:

1. Provider name, official API version and official documentation URLs.
2. Supported countries/currencies, sandbox availability and account prerequisites.
3. Credential storage and rotation design, including tenant/workspace isolation.
4. Webhook signature and replay-protection contract.
5. Idempotency behavior for each write capability.
6. Catalog/SKU, branch/warehouse, order, cancellation, refund and settlement mappings.
7. Rate limits, pagination, retry semantics and timeout/ambiguous-write handling.
8. Automated contract tests using sanitized fixtures and a verified sandbox result.
9. Operational owner, failure alerting, reconciliation cadence and credential revocation procedure.

Until these conditions are met, the registry remains empty and no channel is represented as connected. This is intentional fail-closed behavior, not a partially successful live integration.
