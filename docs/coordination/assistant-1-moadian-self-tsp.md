# Lenya Self-TSP — Durable Recovery Checkpoint

**Updated:** 2026-12-07  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Working branch:** `assistant-1-moadian-self-tsp`  
**Base:** `development` at `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Code head validated by latest CI:** `469bb3414690c788883e081173350c6162031aa8`  
**Latest checkpoint is refreshed after verifying the exact branch HEAD and all required CI workflows.**  
**PR:** #71, Draft, open, not merged: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/71

## Mission and branch isolation

Complete Lenya's Self-TSP workstream without modifying, merging, rebasing, force-pushing, resetting, renaming or deleting `development`, `main`, or other assistant branches. PR #71 must remain Draft until official protocol and invoice-issuance documents are verified, full CI is green, and the owner approves. Preserve all unmerged branches and unrelated PRs.

## Implemented foundation

- Tenant/workspace/branch-scoped fiscal-memory and versioned credential persistence, encrypted sensitive fields, HMAC duplicate fingerprints, append-only audit events and immutable credential material.
- External signing-key provider contract with fail-closed default. Private-key PEM input/storage is rejected; no production HSM/KMS adapter is configured.
- Fiscal-memory and credential lifecycle routes and Persian RTL management UI.
- Internal invoice snapshot/outbox, tenant-scoped fiscal-memory/credential assignment, receipt persistence and inquiry-state persistence, with immutable event history and idempotency protections.
- Historical `RC_TICS.IS_V1.1` adapter components: canonicalizer, request signer, payload encryptor, endpoint registry, HTTP client, token response parser/manager with encrypted scoped cache, invoice packet builder/schema normalizer, asynchronous receipt parser and inquiry parser.
- Outbox transitions distinguish local queueing, provider enqueue receipt and final tax acceptance. A local queued receipt is not final tax acceptance.
- Composer lock refreshed after the earlier dependency audit found vulnerable versions of `spomky-labs/cbor-php`, `spomky-labs/pki-framework` and `web-auth/webauthn-lib`.

## Protocol evidence and hard blockers

The project owner supplied a historical 70-page `RC_TICS.IS_V1.1` technical connection guide dated Mehr 1401. It is useful as a versioned historical reference, not proof of the current production contract.

The current official technical connection guide and current electronic-invoice issuance guideline have **not** been verified from primary official sources. The connection guide and invoice-issuance guideline are separate specifications. The current schema normalizer is a historical field inventory, not a complete legal invoice validator.

Do not enable outbound transmission until all of the following are independently verified and recorded:
1. Current official connection guide, exact version/date and official distribution URL.
2. Current official invoice-issuance guide, exact version/date and official distribution URL.
3. Official endpoint, authentication/challenge/JWT, signing, encryption, certificate and payload contracts.
4. Official invoice patterns, mandatory fields, item/service codes, tax/rounding rules, correction/cancellation/return rules and unique tax invoice number algorithm.
5. Official test vectors, sandbox credentials and successful certification evidence.

Outbound sending remains disabled by default. Production URL/approval flags and external key-provider requirements must remain fail-closed. Never infer current legal rules, tax rates, identifiers, deadlines or cryptographic parameters from secondary sources.

## Known incomplete implementation

- Durable outbox dispatch job/worker and operational queue controls.
- Scheduled status polling, backoff/retry, dead-letter handling and reconciliation.
- Full correction, cancellation/void and return invoice lifecycle.
- Current official invoice schema mapping, pattern-specific validation, statutory tax calculation and official tax invoice number generation.
- Current official tax-record import/export and reconciliation.
- Production HSM/KMS adapter, certificate chain trust, revocation and taxpayer identity binding.
- Safe integration of legacy tax-profile encryption from the separate compliance PR #70; do not duplicate or race its migration.
- Production/sandbox certification and runbook.

Do not implement speculative outbound invoice mapping or dispatch based only on the historical connection guide. First obtain the missing primary documents and test vectors. Continue with safe, protocol-independent work and tests meanwhile.

## Latest CI evidence

For code commit `469bb3414690c788883e081173350c6162031aa8`, PR #71 pull-request event:
- `tests` run **47872352064**: completed **success**.
- `security-audit` run **47872352128**: completed **success**.
- `operations-mysql` run **47872352122**: completed **success**, including the full Laravel suite against MySQL 8.4.
- `payment-gateway` run **47872352213**: completed **success**.
- `assistant-2-validation` run **47872352294**: completed **success**.

All five workflows above were checked against this exact HEAD. This supersedes the earlier checkpoint below that referenced commit `258f1e6` and described MySQL/security checks as pending. Do not infer local WAMP execution from GitHub Actions results.

## Outbox recovery design checkpoint

The current outbox is a durable encrypted snapshot with idempotency, scoped fiscal assignment, state-transition event history and provider receipt/inquiry persistence. It is **not yet a dispatch worker**. The `attempts` counter is updated by receipt persistence and must not be mistaken for a complete dispatch-attempt ledger. A safe next implementation must add durable per-dispatch attempt records, lease/claim semantics, bounded retries/backoff and dead-letter state, while preserving all provider references and preventing duplicate concurrent sends. Receipt and inquiry results must be correlated to a specific attempt before they can mutate the outbox state. Keep actual dispatch fail-closed until the current official protocol is verified.

## Operational and security invariants

1. Never collect taxpayer private keys, passwords, bearer tokens or production secrets in chat or Git.
2. Private signing keys must remain in an external HSM/KMS/key vault; no local plaintext fallback.
3. Missing HMAC or secure provider configuration must fail closed.
4. Every fiscal memory, credential, outbox record, assignment and event must be tenant/workspace scoped; enforce branch membership for non-admin users.
5. Keep identifiers, key references, certificates, tokens and raw provider payloads out of Inertia props and logs; redact provider errors.
6. Only claim external submission/acceptance after a verified official response and persisted authoritative receipt.
7. Validate SQLite and MySQL migrations, rollback/reapply, concurrency/idempotency and append-only behavior.
8. Keep PR #71 Draft and do not merge without explicit owner approval.

## Next actions

1. Recheck completion of the MySQL 8.4 full Laravel suite and migration rollback/reapply for the latest validated code SHA.
2. Run the security audit against the updated Composer lockfile; resolve any remaining advisories without suppressing the audit.
3. Continue protocol-independent outbox recovery, audit, authorization and operator UX improvements.
4. Obtain current official connection and invoice-issuance documents before completing dispatch/polling and correction/return flows.
5. Expand test coverage for retry concurrency, stale responses, duplicate receipts, terminal-state transitions, tenant/branch isolation and credential rotation.
6. Update this checkpoint after each meaningful milestone so a resumed assistant can continue without repeating discovery.

**Do not merge this PR. Do not modify `main` or `development`.**
