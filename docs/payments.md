# Payment and billing setup

## Environment and secrets

Payment credentials are read from environment variables only. Never commit API keys, webhook secrets, or bank credentials.

Use provider test/sandbox credentials and mocked HTTP responses in local development and CI. The application does not need live credentials to run its payment tests.

### Vandar

- `VANDAR_API_KEY`: IPG merchant API key.
- `VANDAR_BUSINESS`: merchant/business identifier used by subscription API calls.
- `VANDAR_SUBSCRIPTION_TOKEN`: subscription API bearer token.
- `VANDAR_DIRECT_DEBIT_ENABLED`: defaults to `false`; enable only after the mandate flow and merchant readiness are confirmed.
- `VANDAR_TAX_POLICY_CONFIRMED`: defaults to `false`; payment creation is blocked until the merchant tax configuration is confirmed.

Vandar direct debit is disabled by default. Each authorization attempt requires explicit consent stored with a version and SHA-256 digest of the displayed consent text. The application stores keyed hashes of request IP and user agent rather than raw values.

Authorization and withdrawal callbacks are not trusted as proof of payment. The application retrieves the corresponding mandate/withdrawal from Vandar and checks identifiers, amount, authorization reference, and tracking ID before changing payment state. No undocumented webhook-signature scheme is assumed; provider-side lookup is the verification path in this integration.

Canceled/failed withdrawal attempts are retained as payment history. A later attempt receives a separate billing-attempt number, idempotency key, and tracking ID.

### Stripe

- `STRIPE_SECRET`: Stripe API secret (use an `sk_test_` key outside production).
- `STRIPE_WEBHOOK_SECRET`: endpoint signing secret for `/webhooks/stripe`.

Each Plan can contain a monthly `stripe_price_id` and annual `stripe_yearly_price_id`. Each ID must refer to an active recurring Stripe Price with the exact requested interval (one month or one year). Before creating a Payment, Lenya retrieves that Price from Stripe and stores its authoritative `unit_amount`, currency, Price ID, and the separate local plan amount in the payment snapshot. The Stripe amount is stored in Stripe's minor currency unit, as required by Stripe; no currency conversion is invented and no foreign-currency price is inferred from Lenya's Iranian-rial price. Configure the external Stripe Price explicitly in the merchant account and show the final provider amount in Checkout. IRR is not offered as a Stripe Price currency in the supported presentment list; the Iranian-rial plan price remains reserved for Vandar. No Price IDs or secrets are committed to this repository.

Stripe webhooks are verified against the raw request body with timestamp tolerance and `v1` HMAC signature before deduplication by provider event ID. Checkout completion stores the actual captured total (including tax) separately from the pre-tax plan subtotal. Refund callbacks compare the Charge amount and currency against that captured total; cumulative partial refunds remain non-final, stale/duplicate refund totals are ignored, and only a fully refunded Charge changes the Payment status to `refunded`. Provider refund evidence is appended to immutable PaymentEvent history. Signed event IDs and event types are bounded to their database column sizes before persistence. A failed-invoice Payment is recorded only when Stripe supplies a bounded invoice ID, a positive integer amount due, and a valid three-letter currency matching the existing subscription payment; inconsistent financial data is reported and does not create a misleading failed-payment document, while the verified subscription failure transition is still processed. A signed event row is considered acknowledged only after `processed_at` is durably written. When a database error occurs while retrying a legacy/incomplete event, the webhook returns an error so Stripe can retry; a concurrent duplicate is acknowledged only after the winning transaction has completed the event record.

## Subscription lifecycle

A browser redirect/return alone does not activate a subscription. Subscription state changes only after provider-confirmed payment or a verified webhook. Failed or ambiguous provider calls remain pending/gateway-unknown so retries can reconcile the same idempotency key rather than create duplicate charges. Stripe and Vandar provider-driven state changes are recorded through the shared subscription transition service, which writes before/after state and provider evidence into SubscriptionEvent in the same transaction. The transition service uses explicit tenant IDs because provider callbacks have no authenticated browser tenant session.

SubscriptionEvent update/delete and deletion of a subscription with event history are blocked by MySQL/SQLite database triggers; query-builder updates cannot bypass the history guard.

## Refunds and reconciliation

Vandar refund requests move to `refund_pending` and are not automatically resent after an ambiguous response. The integration supplies the optional Vandar `notify_url` and a high-entropy per-refund `payment_number`; the provider's documented refund callback is form-data and is sent after the refund status is determined. See the [Vandar refund API contract](https://vandarpay.github.io/docs/refund/).

The callback is not treated as a cryptographically signed webhook: the documented refund contract does not describe a signature header. Lenya instead treats it as a correlated provider notification and requires the opaque payment number, exact refund `gateway_transaction_id`, and exact amount to match the previously stored request item. Callback processing is idempotent and each confirmed item is recorded in append-only `payment_events`. A Payment becomes `refunded` only when every submitted refund item is `DONE` and the confirmed sum exactly equals the original captured amount. A failed item or a fully resolved total mismatch becomes `refund_failed` with a manual-review marker; no automatic resubmission is attempted.

The callback route is `POST /payments/vandar/refund/notify`, rate-limited and exempted from browser CSRF middleware for the server-to-server provider callback. Its public HTTPS origin is derived from `APP_URL`; production rejects non-HTTPS callback URLs. Configure `APP_URL` as the publicly reachable HTTPS application origin before enabling Vandar refunds.

Run `payments:vandar-reconcile` to reconcile pending or ambiguous Vandar withdrawals. Configure the Laravel scheduler in the deployment environment.

## Accounting and Personal Finance

The existing finance module uses decimal database columns and string-based decimal arithmetic for ledger posting, rejects floating-point amounts at financial command boundaries, posts balanced journal entries transactionally, and keys duplicate requests. Bank imports are reconciliation records only; they do not automatically generate ledger entries. Personal-finance recurring rules remain reminder-only and require the user to review each occurrence.


### Payment event history

Payment creation and status transitions write append-only `payment_events` records. Events are scoped to both tenant and payment, contain previous and next statuses plus provider, amount, currency, and billing interval, and do not store raw webhook bodies, API credentials, bank details, or raw customer identifiers. Eloquent guards and MySQL/SQLite database triggers block event updates/deletes and payment deletes; corrections must use the authorized refund or reversal workflow.


## Production activation gate

New provider checkout is disabled by default, even when API keys or Stripe Price IDs are configured:

- `STRIPE_CHECKOUT_ENABLED=false` — must remain false until the owner explicitly approves Stripe, merchant, jurisdiction, currency, prices, tax/refund/trial policy and sandbox validation.
- `VANDAR_CHECKOUT_ENABLED=false` — must remain false until the owner explicitly approves Vandar, merchant, jurisdiction, currency, prices, tax/refund policy and sandbox validation.
- `VANDAR_DIRECT_DEBIT_ENABLED=false` — recurring Vandar debit authorization remains separately disabled until the owner approves the mandate and renewal policy.

Setting provider credentials alone does not enable checkout. Webhook processing and refunds for existing payments remain available to reconcile already-created liabilities; disabling new checkout must not discard provider callbacks.


## Workspace exchange-rate policy

Workspace administrators with the finance-management permission can record exchange rates against the organization's base currency. A rate means one unit of the quote currency equals the stored amount of the base currency. Rates have an effective date and optional expiry date; document workflows that omit a rate resolve the latest applicable workspace rate for the document date (payable posting uses the payable issue date; payment flows use the organization's current date). Rates are workspace/tenant scoped, use decimal string arithmetic, and are recorded in append-only revisions. Corrections add a new revision; prior values remain available for audit.

The source field records the operator's stated source (manual, central-bank reference, licensed-provider reference, or contractual reference). A reference label or identifier is not proof that an external source was contacted or independently verified. No live exchange-rate provider is activated by this feature. Existing document-level explicit rates remain accepted for backward compatibility and are stored in the document's own conversion snapshot; callers should omit that field to use the centrally recorded dated rate.
