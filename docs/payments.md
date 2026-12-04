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

Each Plan can contain a monthly `stripe_price_id` and annual `stripe_yearly_price_id`. These IDs must refer to active recurring Prices configured in Stripe and must match amounts/currency stored for the plan. No Price IDs are committed to this repository.

Stripe webhooks are verified against the raw request body with timestamp tolerance and `v1` HMAC signature before deduplication by provider event ID.

## Subscription lifecycle

A browser redirect/return alone does not activate a subscription. Subscription state changes only after provider-confirmed payment or a verified webhook. Failed or ambiguous provider calls remain pending/gateway-unknown so retries can reconcile the same idempotency key rather than create duplicate charges.

## Refunds and reconciliation

Vandar refund requests move to `refund_pending` and are not automatically resent after an ambiguous response. Confirm final provider status in the Vandar merchant panel before any manual retry. Automated refund reconciliation must wait until the merchant's current official contract confirms the corresponding lookup endpoint and response schema.

Run `payments:vandar-reconcile` to reconcile pending or ambiguous Vandar withdrawals. Configure the Laravel scheduler in the deployment environment.

## Accounting and Personal Finance

The existing finance module uses decimal database columns and string-based decimal arithmetic for ledger posting, rejects floating-point amounts at financial command boundaries, posts balanced journal entries transactionally, and keys duplicate requests. Bank imports are reconciliation records only; they do not automatically generate ledger entries. Personal-finance recurring rules remain reminder-only and require the user to review each occurrence.
