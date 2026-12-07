# Controlled Moadian Self-TSP worker

The queue pipeline uses the dedicated `tax-moadian` queue. Production deployment must run a supervised queue worker, for example:

```sh
php artisan queue:work --queue=tax-moadian --tries=1 --timeout=180
```

The scheduler queues eligible outbox rows with an active fiscal-memory assignment and credential:

```sh
php artisan schedule:work
```

Dispatch remains fail-closed by default. The operator must explicitly configure `TAX_SELF_TSP_ENABLED`, `TAX_SELF_TSP_PROTOCOL_APPROVED`, and `TAX_SELF_TSP_USERNAME`; production additionally requires `TAX_SELF_TSP_PRODUCTION_APPROVED`. A usable external signing-key provider and active certificate are required.

**A queued internal Lenya snapshot is not an official tax invoice.** The scheduler only selects outbox rows whose `provider_schema_verified_at` is set by a trusted server-side schema-validation pipeline. The worker additionally sends only snapshots containing a server-built `provider_invoice`, a matching `provider_schema_version`, and `provenance.official_schema_verified=true`. It also matches the invoice seller's `header.taxid` against the stored, reviewed workspace tax profile. These values must only be written by a reviewed provider-schema mapping pipeline based on the currently applicable official documentation. The present historical RC_TICS.IS_V1.1 support does not certify current statutory invoice fields, tax calculations, or product/service codes; do not mark a payload verified based on client-submitted JSON.

A dispatch attempt is marked as started and its request Trace ID is persisted before the HTTP request. Any uncertain result is quarantined as `reconciliation_required`; the worker never automatically resends that attempt. Owners/admins can request an inquiry for the exact attempt from its history page. The inquiry job verifies the assigned fiscal memory and attempt-local provider reference before resolving the outbox state.

Correction, cancellation, and return revisions use the same outbox/attempt/receipt/inquiry pipeline as original invoices. Each revision is linked to an accepted original and its stored taxpayer identifier. It still requires a provider-ready, officially reviewed `provider_invoice` before transmission.

Before enabling a real endpoint, verify the current official protocol and sandbox test vectors, configure a production-grade HSM/KMS adapter, and run the complete SQLite and MySQL CI suites.
