# Lenya Self-TSP — Durable Recovery Checkpoint

**Updated:** 2026-12-06 (Europe/Berlin)
**Repository:** moeinmehrabanstarboy/lenya-ci-public
**Working branch:** assistant-1-moadian-self-tsp
**Base:** development at 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
**Head before this checkpoint edit:** 2ae5adefb3aadc1b82f44ecf8828808bdae00da3
**Comparison before this checkpoint edit:** 14 commits ahead, 0 behind development.

## Mission and branch isolation

Build a secure direct Self-TSP integration only after the current official protocol is verified. Required scope includes taxpayer profiles, fiscal memories, credential lifecycle, official invoice mapping/signature/encryption, outbound delivery/status polling, correction/void flows, import/reconciliation, Persian RTL UI, security, and operations/testing.

All implementation remains on assistant-1-moadian-self-tsp. Do not modify, merge, rebase, force-push, reset, rename, or delete development, main, other assistant branches or historical refs. PR #70 (assistant-1-compliance-operations → development) remains a separate open Draft and has not been edited or merged by this workstream. Preserve unmerged branches.

## Existing tax behavior confirmed from code

- tax_invoice_outbox records have tenant/workspace/branch composite ownership, scoped invoice UID/idempotency uniqueness, encrypted internal snapshots, payload hashes, and append-only event history.
- QueueTaxInvoiceSubmission deliberately persists provider_key=unconfigured and status=awaiting_provider; it does not dispatch a job or send to the tax authority.
- CreateSalesTaxInvoiceSnapshot generates the Lenya-internal lenya.tax_invoice_snapshot.v1 schema, marks official_provider_schema=false, leaves tax totals uncalculated pending verified tax rules, and records external_submission_performed=false.
- Existing internal review/sandbox-preparation states are not government approvals and must never be shown as official acceptance.

## Implemented foundation

- Dedicated fiscal-memory and credential models, composite tenant/workspace foreign keys, versioned credential records, and append-only event tables/triggers.
- Fiscal-memory identifiers and external credential references/certificate PEM are stored with Laravel encrypted casts; sensitive values are hidden from model serialization.
- A dedicated HMAC fingerprint service enforces duplicate detection without storing a plain searchable identifier. Missing/short HMAC keys fail closed.
- The private signing key is not uploaded or stored by Lenya. The design accepts a URI/reference to a key held by an external HSM/KMS/key vault.
- A TaxCredentialKeyProvider interface exists. The default UnconfiguredTaxCredentialKeyProvider is unavailable and throws on signing/verification operations.
- X.509 inspection parses PEM, returns SHA-256 fingerprint/serial/validity metadata and checks the current validity window. It does not yet validate trust chain, revocation status, taxpayer identity binding, required key usage, or the tax authority's exact certificate profile.
- Fiscal-memory and credential routes, workspace/branch-scoped controller, and Persian RTL management page are added. The page shows masked memory identifiers and credential metadata; key/certificate fields are only submitted to the secure provider registration path.
- Generic tax-profile editing no longer accepts/stores credential_reference; the legacy database column remains for backward compatibility and is cleared by new profile saves. Existing historical plaintext values still need a separately reviewed controlled cleanup/migration.
- Credential registration rejects private-key PEM content before provider/database operations. The missing-provider default is configured safely even when the environment setting is blank.
- Credential metadata is only included in responses for users with the tax-management permission. Fiscal-memory identifiers are masked.
- Registration is rate-limited and authorization is re-checked within the transaction before credential persistence.

## Test and CI state at checkpoint

- Added tests/Feature/Tax/TaxFiscalMemoryTest.php with eight tests covering encrypted identifier storage, hidden serialization, duplicate detection, fail-closed missing HMAC key, cross-workspace profile rejection, encrypted credential fields, unconfigured provider signing rejection, private-key PEM rejection, and append-only events (eight test methods).
- Existing tests/Unit/Tax/TaxCertificateInspectorTest.php covers non-PEM rejection and parsing of a generated test certificate.
- Updated .github/workflows/tests.yml to include assistant-1-moadian-self-tsp in the push matrix and to run the new feature tests plus tests/Unit/Tax.
- GitHub Actions run 47729191256 / run 3307 was observed in_progress on commit 562fe5dffaf57a07a16644d77cce1699e589d8fd at last inspection. Its final result had not yet been retrieved at checkpoint time. Do not report tests as passed until the completed run and job steps confirm it.
- The latest controller security hardening commit 2ae5adefb3aadc1b82f44ecf8828808bdae00da3 was pushed after that workflow run began. It restricts credential metadata to tax managers and returns a controlled validation response when the dedicated HMAC key is missing.
- Local Windows/WAMP tests have not been run from this session. CI is the available remote test environment; local final validation remains with the project owner.

## Official protocol research and blockers

- The assignment names the official publication portal https://intamedia.ir. It could not be retrieved through the available web service, so the latest official Self-TSP technical guide, official SDK, endpoints, sandbox details, authentication and wire contract remain unverified.
- Search returned the old technical connection guide RC_TICS.IS_V01, dated Khordad 1401, on a non-official mirror. It is historical and is not being used as a current implementation contract: https://hpmgroup.co/wp-content/uploads/2022/09/سند_دستورالعمل_فنی_نحوه_اتصال_به_سامانه_مودیان14010422.pdf
- A secondary Telegram publication claims invoice issuance guide version 7.9 in Tir 1405, but this has not been verified against a primary official source and must not drive code or legal conclusions: https://t.me/s/thdorsan2/6374
- No current official endpoint/base URL, JWT/token flow, challenge behavior, signing/encryption algorithm and parameters, official invoice field map/schema, rate/batch limits, authoritative response schema or current deadline rules have been confirmed.
- No sandbox credentials, taxpayer certificate/key, or production secrets are present in Git. Never request real private keys or tokens in chat or commit them to the repository.

## Work deliberately not implemented

- No live/direct network client, token endpoint or HTTP provider.
- No algorithm/encoding/field-order logic from the historical 1401 spec.
- No official invoice payload mapper or tax calculations from unverified rules.
- No send/poll/acknowledgement state machine, official receipt verification, correction/void messages or official-file reconciliation.
- No production or sandbox connection is enabled by default. TAX_SELF_TSP_ENABLED defaults to false and the default key provider is unavailable.

## Progress matrix

| Area | Status |
|---|---|
| Branch isolation / governance | Complete |
| Existing tax code reconnaissance | Complete |
| Fiscal-memory/credential data foundation | Implemented; test result pending |
| Fiscal-memory and credential-management routes/UI | Implemented; UI build/CI validation pending |
| Legacy plaintext credential-reference write path | Removed; historical rows still need a controlled migration/cleanup plan |
| Tenant/workspace/branch authorization | Implemented in service/controller; tests added, broader matrix still required |
| Credential HSM/KMS implementation | Interface only; no real adapter |
| X.509 trust/revocation/profile validation | Incomplete; official criteria required |
| Current official protocol verification | Blocked on primary-source retrieval |
| Auth/token/signature/encryption protocol | Not implemented; protocol dependent |
| Official invoice mapping/rule versioning | Not implemented; current guide required |
| Direct HTTP, outbox delivery, polling/retry/recovery | Not implemented |
| Authoritative acknowledgements/receipt verification | Not implemented |
| Correction, void and return flows | Not implemented |
| Official tax-data import/reconciliation | Not implemented |
| CI/static/frontend/migration checks | Workflow configured; exact latest-head result pending |
| Operations and deployment runbook | Not completed |

**Estimated overall completion:** approximately 20%. This estimate covers governance, existing architecture review, secure fiscal-memory/credential foundation and initial Persian UI. It does not imply a functioning official connection.

## Security constraints

1. Never collect taxpayer private keys, passwords, bearer tokens or production secrets in chat or Git.
2. Keep private signing keys in an external HSM/KMS/key vault; never fall back to local plaintext private-key storage.
3. Keep outbound provider integration disabled by default and fail closed when the HMAC secret or secure key provider is missing.
4. Bind every fiscal memory, credential, outbox record and event to tenant/workspace ownership; enforce branch membership for non-admin users.
5. Keep full sensitive identifiers, key references and certificate PEM out of Inertia props, JSON serialization, logs and exception messages. Display masked identifiers only.
6. Only claim external submission/acceptance after a verified official response and persisted authoritative receipt.
7. Validate MySQL and SQLite migration parity and append-only triggers before merge.

## Next actions

1. Retrieve the exact GitHub Actions run/job result; fix all failures on this branch and rerun until green.
2. Add broader authorization tests for branch managers/viewers and route-level isolation, and verify frontend formatting/type/build and migration rollback/reapply.
3. Retrieve the latest primary-source Self-TSP documentation or official SDK from the tax authority. Record version, publication date, exact official URL and SHA-256.
4. Implement protocol adapters, official invoice mapping, signing, transport, outbox send/poll, correction/void and official import/reconciliation only after the current official contract is verified.
5. Open/update a Draft PR into development for review. Do not merge without explicit project-owner approval.
