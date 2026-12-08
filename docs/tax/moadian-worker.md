# Controlled Moadian Self-TSP worker

## Runtime

The durable queue pipeline uses the dedicated `tax-moadian` queue. A deployment that has separately passed protocol and key-provider approval runs a supervised worker:

```sh
php artisan queue:work --queue=tax-moadian --tries=1 --timeout=180
php artisan schedule:work
```

The scheduler queues only eligible outbox rows. It also recovers expired dispatch leases and enqueues rate-limited provider inquiries for ambiguous or awaiting-final-status attempts.

## Provider schema approval gate

An internal Lenya sales snapshot is not an official tax invoice and cannot be sent directly.

1. An owner/admin opens the submission history page and supplies the provider invoice JSON for an original invoice. For a correction, cancellation/void or return, the provider payload is built from the immutable encrypted parent snapshot.
2. The operator must explicitly attest that the invoice has been checked against the applicable official issuance rules. The UI warns that this is a human review, not an automatic tax calculation or official certification.
3. The server validates the versioned field inventory and scalar representations with `TaxIitpV79InvoiceSchemaNormalizer`, verifies the 22-character hexadecimal `header.taxid`, checks the 13-digit Unix-millisecond `header.indatim`, and compares seller `header.tins` with the reviewed workspace profile's taxpayer identifier.
4. The service stores the normalized provider payload in the encrypted snapshot, recomputes its SHA-256 integrity hash, reserves the invoice `taxid` globally in `provider_tax_id`, sets `provider_schema_verified_at`, and writes append-only outbox and audit events.
5. The snapshot must also have a verified fiscal-memory and active external-key credential assignment before the scheduler will queue it.

The schema normalizer checks a versioned field inventory and basic structure only. It does **not** implement every invoice-pattern requirement, statutory tax calculation, tax rounding rule, item/service catalogue validation or legal compliance test. The operator attestation must not be used to represent that those automated checks have occurred.

The stored provenance flag is `operator_schema_review_attested`: it records an owner/admin's explicit human review only. It is not a digital signature, regulator approval, legal certification, or proof that Lenya validated all statutory rules. Legacy snapshots are accepted only when both historical flags (`official_schema_verified` and `official_schema_verified_by_operator`) are present, because the latter records that the old flag came from the explicit operator action. New writes no longer use the misleading legacy name.

The V1.1 canonicalizer follows the English-locale collation rule shown in the owner-supplied historical connection guide. It requires PHP's `intl` extension (`Collator`); enable `extension=intl` in the PHP configuration used by WAMP/CLI before running the tax worker or tests. The CI workflows enable `intl` explicitly. Without it, canonicalization fails closed rather than signing a different byte sequence.

## Separate issuance and transport versions

The application deliberately separates:

- `invoice_schema_version`: issuance schema, currently defaulted to `RC_IITP.IS_V7.9`.
- `protocol_version`: historical Self-TSP transport adapter, currently `RC_TICS.IS_V1.1`.

They are not interchangeable. In particular, the v1.1 connection adapter is not proof that its endpoints, cryptographic profile or HTTP contract remain the current production contract. The V7.9 issuance guide copy surfaced in research is hosted by a third party, not independently verified from a primary Tax Administration source. Treat the mapping as provisional and keep all production enablement fail-closed pending primary-source verification and official test vectors.

## Dispatch and reconciliation safety

Before an invoice request is sent, the worker verifies:

- tenant/workspace-scoped outbox row and encrypted snapshot hash;
- operator-reviewed schema gate and matching issuance version;
- reserved `provider_tax_id` exactly matching `header.taxid`;
- `header.tins` matching the reviewed taxpayer profile;
- fiscal-memory assignment, active credential, certificate validity and external key-provider binding;
- accepted, non-voided parent relation and lifecycle identifiers for dependent invoices.

A durable attempt UUID and lease are created before provider round-trips. The request Trace ID and request fingerprint are persisted before the enqueue HTTP request. A network timeout, unreadable response or other uncertain post-dispatch result is quarantined as `reconciliation_required`; the worker never automatically resends that attempt. Owners/admins can request an inquiry for the exact attempt from its history page. Scheduled inquiries use attempt-local identifiers and provider references before resolving the outbox state.

The status model distinguishes local queued/enqueued state from final provider tax acceptance. Only a verified final inquiry result with a persisted confirmation reference can mark the invoice accepted.

## Correction, cancellation/void and return

Each dependent invoice receives a new 22-character hexadecimal `taxid`; `irtaxid` refers to the accepted parent invoice's tax ID. Seller TIN, buyer/type/pattern identifiers and other immutable header values are inherited or checked against the accepted parent.

- Correction (`ins=2`) requires the linked parent and keeps immutable item IDs and VAT rate.
- Cancellation/void (`ins=3`) derives body and payment data from the encrypted accepted parent; operators cannot substitute a different body.
- Return (`ins=4`) requires the same item IDs and VAT rate, non-increasing quantities and at least one reduced quantity. A full return is routed to void rather than a zero-quantity return.

Lifecycle drafts are immutable, idempotent and parent-linked. A dependent invoice cannot dispatch until its own schema approval gate and fiscal assignment are complete. Conflicting lifecycle chains are blocked while an earlier dependent invoice is unresolved.

## PKCS#11 HSM key-provider adapter

The branch now includes `OpenSslPkcs11TaxCredentialKeyProvider`, backed by OpenSSL 3 provider modules and a shell-free Symfony Process executor.

- Configure `TAX_SELF_TSP_CREDENTIAL_PROVIDER` to `App\\Services\\Tax\\Credentials\\OpenSslPkcs11TaxCredentialKeyProvider` only on a host where the approved PKCS#11 provider is installed.
- Set `TAX_SELF_TSP_PKCS11_ENABLED=true` only after the module, token, key URI, OpenSSL provider configuration, CA bundle and current CRL bundle have been validated by the infrastructure owner.
- Configure `TAX_SELF_TSP_OPENSSL_CONF`, `TAX_SELF_TSP_PKCS11_PROVIDER`, `TAX_SELF_TSP_CA_BUNDLE`, `TAX_SELF_TSP_CRL_BUNDLE`, `TAX_SELF_TSP_CRL_MODE`, and `TAX_SELF_TSP_PKCS11_TIMEOUT` through host-managed configuration.
- Persist only a PKCS#11 URI such as `pkcs11:token=tax;object=invoice-signing;type=private`. Never include `pin-value`, `pin-source`, PINs, or private-key bytes in the URI, database, logs, or repository. Token login material belongs in the HSM middleware's protected host secret mechanism.
- Before a credential can be used, the adapter verifies that the selected OpenSSL provider section is active, validates the signing certificate against the configured CA bundle and CRL, and compares the HSM public key with the certificate public key. Each signing operation uses SHA-256 with RSA PKCS#1 v1.5 and sends message bytes over stdin, not command arguments.
- `leaf` revocation mode checks the signing certificate. `all` requires a CRL set that satisfies OpenSSL for the complete built chain. A missing, stale, untrusted or revoked certificate fails closed.

This is a standards-based HSM integration point, not proof that a particular HSM vendor, card, token middleware or production trust hierarchy has been deployed. No HSM device or customer credentials were available in this repository session, so hardware-backed signing has not yet been exercised end to end. Cloud KMS vendors that do not expose this PKCS#11/OpenSSL interface still require their own provider adapter.

## Fail-closed production requirements

Outbound sending remains disabled by default. It requires separate approval of the current transport protocol, sandbox/production environment, provider credentials, an available production-grade HSM/KMS adapter, certificate trust/revocation policy and official sandbox conformance evidence. The configured protocol and invoice-schema versions must match the reviewed deployment configuration. Do not enable a live endpoint based solely on a successful mocked HTTP test or a third-party copy of an issuance guide.
