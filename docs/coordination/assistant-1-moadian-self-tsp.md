# Lenya Self-TSP — Durable Recovery Checkpoint

**Updated:** 2026-12-06 (Europe/Berlin)  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Working branch:** `assistant-1-moadian-self-tsp`  
**Base:** `development` at `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Head before this checkpoint commit:** `164f98ea211b8eabe40c4bc4600e07734dc97009`  
**Unique commits ahead of development before this checkpoint commit:** 21  
**Current development relationship:** 0 commits behind; this branch is isolated and must not be merged.

## Mission and branch isolation

Implement a production-grade direct Self-TSP integration only after current official protocol is verified. Required scope includes taxpayer profiles, multiple fiscal memories, secure credential lifecycle, official invoice mapping/signature/encryption, outbound delivery/status polling, correction/void/return workflows, import/reconciliation, Persian RTL UI, security and operations/testing.

All work is restricted to `assistant-1-moadian-self-tsp`. Do not modify, merge, rebase, force-push, reset, rename or delete `development`, `main`, other assistant branches or historical refs. PR #70 (`assistant-1-compliance-operations` → `development`) remains a separate open Draft. It was inspected read-only and has not been edited or merged by this workstream. No change has been made to `development` or `main`.

## Existing tax behavior confirmed

- `tax_invoice_outbox` records have tenant/workspace/branch ownership constraints, scoped invoice UID/idempotency uniqueness, encrypted internal snapshots, payload hashes and append-only event history.
- `QueueTaxInvoiceSubmission` deliberately persists `provider_key=unconfigured` and `status=awaiting_provider`; it does not dispatch a job or send to the tax authority.
- `CreateSalesTaxInvoiceSnapshot` generates Lenya's internal `lenya.tax_invoice_snapshot.v1` schema, marks `official_provider_schema=false`, leaves tax totals uncalculated pending verified tax rules, and records `external_submission_performed=false`.
- Internal UUIDs are not official tax invoice numbers. Internal review/sandbox-preparation states are not government approvals.

## Implemented foundation

- Created `tax_fiscal_memories`, `tax_fiscal_memory_events`, `tax_credentials`, and `tax_credential_events` with composite Tenant/Workspace/Profile FKs, indexes, and append-only MySQL/SQLite triggers.
- Fiscal-memory identifiers and external credential references/public certificate PEM use encrypted casts and are hidden from model serialization.
- Duplicate detection uses dedicated HMAC-SHA256 with a separate `TAX_IDENTIFIER_HMAC_KEY`; creation fails closed without a key of at least 32 bytes. HMAC key rotation/re-fingerprinting remains outstanding.
- Private signing keys are never uploaded or stored by Lenya. The design accepts only an external HSM/KMS/key-vault URI reference.
- `TaxCredentialKeyProvider` exposes external key/certificate match verification and signing without exporting private-key bytes. The default `UnconfiguredTaxCredentialKeyProvider` is unavailable and fails closed.
- X.509 parsing extracts SHA-256 fingerprint, serial and validity dates. Trust-chain, revocation, taxpayer identity binding, key usage and authority-specific certificate profile verification remain incomplete.
- `CreateTaxFiscalMemory` enforces active workspace membership, business workspace state, entitlement, `tax_invoices.manage`, parent-profile scope and branch membership. HMAC calculation takes place inside the authorized transaction.
- `RegisterTaxCredential` checks authorization, accepts only external key references, rejects private-key PEM content, inspects public certificate validity, asks the external provider to verify the matching key, then stores versioned `pending_review` metadata and an event. No real HSM/KMS adapter is configured.
- The fiscal-memory controller scopes Tenant/Workspace/Profile/Branch visibility, masks identifiers and returns credential metadata only to tax managers. It never returns key references or certificate PEM in Inertia props.
- Added throttled list/create/credential registration endpoints and a Persian RTL management page. The registration form is disabled when no secure external provider is available.
- Generic legacy tax-profile editing no longer accepts/stores `credential_reference`; historical plaintext values remain a separate migration/cleanup dependency.
- Local credential disable endpoint, UI operation and append-only audit event are added by the checkpoint commit. This changes only Lenya's local status; it does not revoke a certificate or alter tax-authority records.

## Official protocol research

Evidence register: `docs/tax/self-tsp-protocol-research.md`.

- The official publication portal `https://intamedia.ir/` was not retrievable through the available research path. Targeted searches on the official portal and tax.gov.ir also did not return a current public Self-TSP contract.
- Secondary material reports technical guide version 1.6 (Shahrivar 1404) and mentions JWT/challenge concepts; a separate secondary post claims invoice issuance guideline 7.9 (Tir 1405). Neither has been verified against the official original files.
- Technical connection and invoice-issuance specifications are separate documents and must be captured separately.
- No current official endpoint/base URL, HTTP method, JWT claims, challenge behavior, signing/encryption algorithm/parameters, official invoice schema/field map, unique tax invoice number algorithm, response/status codes, limits, correction/void/return constraints, periodic export format or current statutory deadline has been confirmed.
- No protocol-specific endpoint, algorithm, field order, encoding, identifier-generation rule, tax rate or legal deadline has been hardcoded.

## Test and CI state at checkpoint

- Added `tests/Feature/Tax/TaxFiscalMemoryTest.php` with eight tests covering encrypted identifiers, hidden serialization, duplicate detection, fail-closed missing HMAC key, cross-workspace profile rejection, encrypted credential fields, unconfigured provider signing rejection, private-key PEM rejection and append-only event behavior. The checkpoint commit adds two more tests for local disable/history and cross-workspace disable rejection.
- Added `tests/Unit/Tax/TaxCertificateInspectorTest.php` with two tests for malformed PEM rejection and valid generated test-certificate parsing.
- Initial CI revealed an out-of-scope HMAC variable captured by the transaction closure. The HMAC calculation was moved after authorization inside the closure, duplicate calculation removed, and the missing-key test expectation aligned with `ValidationException`.
- CI run 3311 on code commit `11d0b91ee7385ad2f89b6e64127a2d6abe95a0d5` passed: SQLite workflow tests, eight tax fiscal-memory feature tests, two certificate unit tests, SQLite migration rollback/reapply, static quality checks (zero warnings/lint errors across 198 files), OpenAPI lint, frontend contract tests (145 passing), and frontend build.
- Dependency security audit run 2948 on the same code commit passed.
- MySQL 8.4 migration execution and rollback/reapply passed, but the complete Laravel suite on MySQL was cancelled after the subsequent protocol-research documentation commit was pushed. Do not report the full MySQL suite as passed; rerun after implementation changes stabilize and do not push during that run.
- Local Windows/WAMP tests have not been run from this session.

## Legacy profile encryption dependency

The base `tax_invoice_profiles` schema contains plaintext taxpayer identifier, terminal ID, economic code and legacy credential-reference columns. PR #70 on the separate compliance branch proposes encrypting those fields through a data migration and encrypted casts. This branch/PR has not been modified or merged here.

Do not assume its migration has run. Do not duplicate or race that migration without an explicit idempotent integration plan; double-encryption or incompatible query-builder access could corrupt existing values. Historical legacy profile rows remain a deployment blocker until owner-controlled integration is complete. New fiscal-memory and credential records use the separate encrypted storage introduced by this workstream.

## Work deliberately not implemented

- No live/direct network client, token endpoint or HTTP provider.
- No official JWT/challenge, signing or encryption implementation.
- No official invoice payload mapper or statutory tax calculation from unverified rules.
- No direct send/poll/acknowledgement state machine, official receipt verification, correction/void messages or official-file reconciliation.
- No real HSM/KMS adapter, real taxpayer credentials or authorized Sandbox access.
- Direct Self-TSP remains disabled by default; the default provider is unavailable.

## Progress matrix

| Area | Status |
|---|---|
| Branch isolation / governance | Complete |
| Existing tax code reconnaissance | Complete |
| Fiscal-memory/credential data foundation | Implemented; SQLite and MySQL migrations/rollback validated |
| Fiscal-memory and credential management routes/UI | Implemented; SQLite tests/frontend quality/build passed |
| Local credential disable + immutable audit | Implemented in this commit; tests added, execution pending |
| Tenant/workspace/branch isolation | Core guards implemented; broader security matrix pending |
| External credential provider | Interface only; no real HSM/KMS adapter |
| X.509 trust/revocation/profile validation | Incomplete; official criteria required |
| Legacy profile encryption | Separate PR #70 dependency; not integrated |
| Official protocol verification | Blocked on current primary-source documents |
| Auth/token/signature/encryption | Not implemented; protocol dependent |
| Official invoice mapping/rule versioning | Not implemented; invoice guideline required |
| Direct HTTP, outbox delivery, polling/retry/recovery | Not implemented |
| Correction, void and return | Not implemented |
| Official tax-data import/reconciliation | Not implemented |
| Full MySQL suite | Not passed yet; rerun after implementation stabilizes |
| Production runbook | Not completed |

**Estimated overall completion:** approximately 23%. This reflects governance, architecture review, secure fiscal-memory/credential foundation, initial management UI and passing SQLite/quality checks. It does not imply a functioning official connection.

## Security constraints

1. Never collect taxpayer private keys, passwords, bearer tokens or production secrets in chat or Git.
2. Keep private signing keys in an external HSM/KMS/key vault; never fall back to local plaintext private-key storage.
3. Keep outbound provider integration disabled by default and fail closed when HMAC or secure provider configuration is missing.
4. Bind every fiscal memory, credential, outbox record and event to Tenant/Workspace ownership; enforce branch membership for non-admin users.
5. Keep full sensitive identifiers, key references and certificate PEM out of Inertia props, JSON serialization, logs and exception messages. Display masked identifiers only.
6. Only claim external submission/acceptance after a verified official response and persisted authoritative receipt.
7. Validate MySQL and SQLite migration parity and append-only triggers before integration.

## NEXT ACTION

1. Execute the local credential-disable lifecycle tests added in this checkpoint commit; fix authorization/state/event regressions.
2. Retrieve the current official technical connection guide and current invoice-issuance guideline separately; record title, version, date, official URL and SHA-256.
3. Define official protocol adapter contracts only from primary documents; do not infer missing endpoint/crypto/schema data.
4. Resolve legacy profile encryption safely without editing PR #70 or its source branch; do not make a release claim before this dependency is integrated and validated.
5. Implement verified invoice mapping, signing/transport, reliable outbox attempts/polling, correction/void/return, official import/reconciliation and remaining RTL/report UI.
6. After implementation stabilizes, run full SQLite/MySQL suites, migration rollback/reapply, PHP analysis/Pint, TypeScript/ESLint/build, security/dependency audits and GitHub Actions; fix and rerun failures.
7. Keep this checkpoint updated with the final commit SHA and exact next action.
