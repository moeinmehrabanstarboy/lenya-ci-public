# Assistant 1 — Self-TSP Mission State

> Last updated: 2026-12-07 UTC  
> Repository: `moeinmehrabanstarboy/lenya-ci-public`  
> Mission branch: `assistant-1-compliance-operations`  
> Protected branches: `main`, `development` (read-only for this mission)  
> PR: #70 remains Draft/open/unmerged and must not be merged by this mission.

## Mission and operating boundary

Implement Lenya's direct Self-TSP integration only after the current official Tax Administration technical contract, invoice schema and security requirements are independently verified. Do not invent endpoints, request/response fields, signing formats, encryption algorithms, certificate rules, retry semantics or statutory timing rules. Keep production and sandbox isolated. Preserve other workstreams and branches. Never commit secrets, private keys, credentials, taxpayer data or production exports.

## CURRENT OWNER PRIORITY OVERRIDE — NON-MOADIAN WORK FIRST

**Self-TSP is deferred. Do not execute the historical NEXT ACTION below while the non-Moadian Assistant 1 workstream is active.** The controlling assignment is `docs/coordination/assigned-workstreams/assistant-1-compliance-operations.md`.

Until the owner/coordinator separately assigns the Moadian phase:

- Do not implement or enable Self-TSP HTTP transport, authentication, signing, encryption, external dispatch, polling, or provider credentials.
- Keep existing taxpayer registry, snapshots and Outbox internal-only; provider remains `unconfigured`.
- Do not add guessed official fields, endpoint URLs, protocol algorithms, tax identifiers, or status mappings.
- Continue only the payroll, cheque, bank reconciliation, liquidity, scoped security, operations, UI and validation responsibilities in the current assignment.
- Preserve this document and its prior work as historical context. The prior 18% Self-TSP estimate is not a completion claim and does not override the active priority.

This override supersedes the older Self-TSP `NEXT ACTION` and any earlier instruction to continue invoice-document implementation before the non-Moadian scope is finished.


## Recovery baseline

- Branch head observed immediately before this checkpoint: `288ac1c6612eccc94f4c4d3670a08e89024a9917`.
- Branch commit date: 2026-12-07 05:10:50 UTC.
- Current `development` head observed: `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`.
- Current `main` head observed: `b76c84292493a9a5f5baa17396952be5247ae864`.
- Comparison against current `development`: diverged; mission branch 339 commits ahead and 163 behind; merge base `77be2108a658aa12c58c828d0fa9e76277bc105c`; 101 changed paths in the comparison response.
- PR #70: open, Draft, `merged=false`; currently targets an older `development` commit `d9c1f05c54cc0e32863f85e79b450eac05482c2a`. Its body statistics are stale. Do not retarget, merge, or reconcile it without an explicit coordination decision.
- Branch protection: mission branch is currently unprotected according to GitHub metadata. Do not rely on branch protection as a safety barrier.
- No changes were made to `main` or `development`.

## Actual implementation found on the mission branch

The existing tax code is an **internal snapshot and Outbox foundation**, not a Self-TSP connector:

- `app/Models/TaxInvoiceProfile.php`: encrypted casts and hidden serialization for taxpayer identifier, terminal ID, economic code and credential reference. It is still a profile model, not a separate taxpayer/fiscal-memory/credential domain.
- `app/Services/Tax/CreateSalesTaxInvoiceSnapshot.php`: validates a posted sales order, its receivable and ledger linkage, checks tenant/workspace/branch authorization, builds a Lenya snapshot and calls the internal queue service.
- `app/Services/Tax/QueueTaxInvoiceSubmission.php`: encrypts and hashes internal JSON, applies scoped idempotency and records an internal event. It explicitly does not call the Tax Administration; records stay at `awaiting_provider` with `provider_key=unconfigured`.
- Existing schema: `tax_invoice_profiles`, `tax_invoice_outbox`, `tax_invoice_outbox_events`, plus profile-event history and encryption migrations.
- Existing UI: `resources/js/pages/workspaces/tax-invoices/index.tsx` and `submissions/show.tsx`. Both communicate that actual external transmission is not enabled.
- Existing tests: `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php`, primarily covering encrypted profile fields, branch scoping, review and internal snapshot/outbox behavior.
- The internal `invoice_uid` is a UUID and is not an official tax invoice number. Preserve this distinction.
- `credential_reference` is an encrypted reference string, not an actual credential-management system. No private-key storage or signing service was found.
- The profile table's unique scope currently permits one profile per Workspace scope key; multiple fiscal memories are not implemented as separate entities.
- No verified Self-TSP HTTP client, authentication/token service, nonce/JWS implementation, official invoice mapper, signing/encryption adapter, live submission job, status inquiry or official response parser was found.

## Official-contract research and blockers

1. The official document area `https://intamedia.ir` and the official PDF host under `www.intamedia.ir/Portals/0/news/Terminals/` were not accessible through the available web retrieval environment during this checkpoint.
2. A public developer README points to an official-hosted PDF titled “دستورالعمل فنی اتصال به سامانه مؤدیان (نسخه دوم)” and gives a publication/reference date of 2025-05-25. The README is not an issuing authority and does not establish that this is the latest contract as of this checkpoint.
3. A secondary article refers to a technical instruction version 1.6 (Shahrivar 1404); this is not accepted as official proof of the current Self-TSP version.
4. A secondary copy of invoice issuance specification RC_IITP.IS V7.5 (Shahrivar 1404) was discovered, but its latest/current status and official provenance have not yet been verified.
5. The official endpoint set, authentication material, token/JWS details, certificate requirements, signed payload envelope, encryption method, normal/fast queue behavior, inquiry semantics, rate/size limits and error contract remain **unverified**.
6. No authorized Sandbox credentials or live taxpayer credentials are available in this repository. No actual delivery, acceptance or polling is claimed.

Reference leads (not yet validated as current):
- Official portal entry: https://intamedia.ir
- Official-hosted version-2 PDF link referenced by a public developer README: https://www.intamedia.ir/Portals/0/news/Terminals/دستورالعمل%20فنی%20اتصال%20به%20سامانه%20مودیان_2.pdf
- Public README that references the official document (secondary, not authoritative): https://github.com/BaseMax/moadian-api-example

## Progress estimate

**Mission completion estimate: 10%.** This is a scope-based implementation estimate, not a test pass rate. It deliberately does not inherit the 87% figure for the wider payroll/cheque/banking workstream.

| Mission phase | State |
|---|---|
| 1. Official research | In progress; authoritative current protocol document inaccessible/unverified |
| 2. Existing tax architecture review | Partial; current profile/snapshot/outbox/controller/UI/tests inspected, remaining route and schema review pending |
| 3. Taxpayer/fiscal-memory/document data model | Partial foundation only; current profile/outbox are insufficient |
| 4. Credential provider and key lifecycle | Not implemented |
| 5. Self-TSP authentication | Not implemented; protocol-dependent |
| 6. Official invoice mapping and validation | Not implemented; latest schema not authoritatively verified |
| 7. Signature and encryption | Not implemented; must not guess algorithms or formats |
| 8. Direct API client | Not implemented; endpoints not verified |
| 9. Reliable external submission lifecycle | Internal Outbox only; no external dispatch |
| 10. Correction/cancellation/return | Not implemented as official tax-invoice workflows |
| 11. Tax UI | Partial internal profile and Outbox screens only |
| 12. Periodic official export/import | Not implemented; export format/version not verified |
| 13. Reporting/audit | Internal profile/Outbox event history exists; official submission reporting absent |
| 14. Operations and final documentation | This recovery checkpoint created; deployment/runbook docs pending |

## Validation status

- No final test suite, static analysis, formatter or frontend build has been run for this Self-TSP mission. The mission instructions reserve comprehensive validation for feature freeze.
- The exact current branch HEAD had no GitHub Actions runs returned in the branch-scoped Actions query; its commit status endpoint was pending with zero status entries. Do not report the mission branch as CI-green.
- Older progress notes and PR #70 body contain earlier code SHAs and test states. They are historical evidence only and must not be presented as validation of the current branch head.
- No local WAMP/browser acceptance or authorized Sandbox test is claimed.

## Known risks and gaps

- Current profile data mixes taxpayer and terminal fields and does not model multiple fiscal memories.
- Credential reference alone cannot validate or rotate keys/certificates or provide a secure signing operation.
- Current snapshots are Lenya-specific internal payloads, not an official versioned invoice document.
- Current internal lifecycle labels must not be conflated with official system statuses.
- An ambiguous network result must never trigger blind resubmission; a verified official inquiry flow is required first.
- Branch drift is substantial. Do not merge/rebase automatically and do not write to `development` or `main`.
- Any API/provider integration must be fail-closed when credentials, certificate validity, protocol version, environment or taxpayer/fiscal-memory ownership cannot be proven.

## Files touched by this checkpoint

- Added: `docs/coordination/assistant-1-moadian-self-tsp.md`.
- No application code, schema, routes, existing PR, or other branch has been changed by this checkpoint.

## NEXT ACTION

On `assistant-1-compliance-operations`, inspect the complete tax schema and route definitions before designing the normalized taxpayer-to-fiscal-memory relationship. Read these exact files: `database/migrations/2026_12_05_220000_create_tax_invoice_profiles.php`, `database/migrations/2026_12_05_210000_create_tax_invoice_outbox.php`, all subsequent `tax_invoice_profiles`/Outbox migrations, and the tax route declarations plus `WorkspaceTaxInvoiceController`. Produce a field-by-field gap matrix for (a) taxpayer identity, (b) multiple fiscal memories per taxpayer/branch, (c) credential metadata and external secret references, and (d) immutable official invoice documents. Do not add protocol-specific fields or code until the issuing authority's current specification and exact meanings are verified. Update this document with the result and the new exact branch HEAD.


## Taxpayer / fiscal-memory / credential schema implementation — 2026-12-07 UTC

- Observed source branch before the first schema commit: `e66d611e684a52b36144256fbf0a532a165dbaf3`.
- Commits created on the authorized branch:
  - `f37a8600f19e9ec9f12e5e8663a2cce83580e8f1` — add tenant-scoped schema for taxpayer profiles, multiple fiscal memories and credential metadata.
  - `afa98d528f1ed16dc1032bdf138aee3d762b1451` — add encrypted `TaxpayerProfile` model.
  - `72298866e4971781d3333a69948be8ebd29d8fde` — add encrypted `TaxFiscalMemory` model.
  - `5acc7837cf2bfbefd40769d311c8b00e87e6654e` — add `TaxCredential` model using encrypted external secret references.
  - `2b576e01dbb8bd07f8f791f0bdd108013fb2ce18` — author tests for multiple fiscal memories, encryption, absence of private-key columns and tenant mismatch protection.
- New schema files:
  - `database/migrations/2026_12_07_120000_create_taxpayer_tax_fiscal_memory_and_credentials.php`
  - `app/Models/TaxpayerProfile.php`
  - `app/Models/TaxFiscalMemory.php`
  - `app/Models/TaxCredential.php`
  - `tests/Feature/Tax/TaxpayerFiscalMemoryCredentialTest.php`
- The taxpayer profile stores the taxpayer identity fields separately. Fiscal memories are one-to-many from a taxpayer and can be assigned to an optional branch. Credentials are separately versionable records associated with one fiscal memory; only an encrypted external secret-manager reference and public-certificate metadata are represented. The schema deliberately contains no private-key bytes or private-key ciphertext column.
- No legacy data was backfilled. The old `terminal_id` is not silently treated as a fiscal-memory identifier, and old `credential_reference` values are not assumed to be valid Secret Manager references.
- The encrypted identifiers intentionally have no plaintext database UNIQUE index. Safe duplicate detection still requires a tenant-keyed blind-index design with explicit secret-key rotation and re-indexing; this is not yet implemented. Until then, these new entities are data foundations, not ready-to-register production workflows.
- A schema-only increment does not complete an official invoice document model. The Outbox remains an internal encrypted snapshot mechanism and is not an authoritative tax invoice, official tax number, or government submission.
- **Updated Self-TSP completion estimate: 15%.** This is an implementation scope estimate, not a test result. The current mission still lacks the official protocol adapter, credential provider integration, auth, invoice mapper, signing/encryption, API transport, external retry/inquiry lifecycle, official amendment/void/return workflows, import staging and completed UI.
- Validation: the new feature test is authored but has not been run. No migration execution, PHP test suite, static analysis, formatter or frontend build is claimed for this increment. Current branch CI is not green/verified at the latest feature head. Full validation remains deferred until implementation freeze, as directed.
- The GitHub Contents API rejected one concurrent write because another actor advanced the same branch. The operation was retried against the latest branch head; no existing commits were reset or overwritten.

### NEXT ACTION

Implement branch-authorized taxpayer, fiscal-memory and credential-metadata management services and screens, using the existing Tenant/Workspace/Branch permission pattern. Before duplicate checks are enabled, design a dedicated keyed blind index with a rotatable key identifier and safe dual-read/re-index migration path; never use an unkeyed hash of taxpayer identifiers. Add profile/memory/credential event history and authorization tests. Keep all external provider dispatch disabled until an authoritative current technical contract and authorized Sandbox are verified.

 
## Registry hardening, credential boundary and revocation — 2026-12-07 UTC

- Branch head observed before this checkpoint: `69c5eac2820b64abeb9868064e4d018d78eec38e`.
- PR #70 remains open, Draft and unmerged. Its head points to the mission branch. Its base remains the older `development` commit `d9c1f05c54cc0e32863f85e79b450eac05482c2a`; no automatic retarget, merge or rebase was performed.
- No changes were made to `main` or `development`.

### Additional implementation

- Keyed blind-index infrastructure:
  - `database/migrations/2026_12_07_130000_create_tax_identifier_blind_indexes.php`
  - `app/Services/Tax/TaxIdentifierBlindIndex.php`
  - `config/tax.php`
  - `app/Console/Commands/RebuildTaxIdentifierIndexes.php`
  - `.env.example` documents the key configuration without containing a real key.
  - The HMAC input is scoped by Tenant, Workspace and identifier type. Every configured key version is written, and duplicates are detected across all retained key versions. The registration services also scan encrypted existing rows while older records are being indexed.
  - Registration fails closed when there is no valid current key. Key rotation is a two-deployment process; the command adds new digests and never removes older versions.
- Registration services now enforce field bounds themselves, require an active Tenant/Workspace membership, lock the workspace during writes, and persist the keyed blind index in the same transaction:
  - `RegisterTaxpayerProfile`
  - `RegisterTaxFiscalMemory`
- Audit normalization validates that a fiscal-memory event references a taxpayer profile and branch in the same Tenant/Workspace, and that credential events refer to a memory in the same scope.
- Credential-provider boundary:
  - `app/Contracts/Tax/TaxCredentialProvider.php`
  - `app/Services/Tax/TaxCredentialSigningService.php`
  - `config/tax.php` has an empty provider registry by default. A provider must perform signing inside its own HSM/KMS/Secret Manager boundary and must never return private-key bytes.
  - Signing requires an active, unrevoked, in-date credential, an existing same-tenant fiscal memory and an active owner/admin actor. The provider registry is empty, so signing deliberately fails closed. No HSM/KMS adapter, certificate match or actual signature has been implemented or claimed.
- Credential revocation:
  - `app/Services/Tax/RevokeTaxCredential.php`
  - a throttled workspace route and controller action
  - an owner/admin-only UI action with confirmation
  - idempotent revocation and an audit event containing only a fiscal-memory reference, prior state and allow-listed reason code.
- Registry UI feedback is accessible and branch-read-only users only see taxpayer profiles associated with their assigned branches; branch managers with manage permission can select an existing Workspace taxpayer profile to register the first memory for their own branch.
- Operations note: `docs/tax/credential-security-and-index-rotation.md`.

### Tests authored; not executed

- `tests/Feature/Tax/TaxpayerFiscalMemoryCredentialTest.php`
- `tests/Feature/Tax/TaxRegistrationServicesTest.php` (includes dual-key write, duplicate detection and missing-key fail-closed cases)
- `tests/Feature/Tax/TaxCredentialSigningServiceTest.php` (provider unavailable and inactive credential cases)
- `tests/Feature/Tax/TaxCredentialRevocationTest.php` (redacted audit and idempotent revocation)
- No migration, PHPUnit/Pest suite, static analysis, Pint, TypeScript, ESLint, build or final security audit has been run for this increment. This is intentional until implementation freeze, per the mission sequence.

### CI evidence and research update

- GitHub Actions results observed for older branch SHA `3d9eaa9eaf3e2a3981d1eda80e5f67c3f0af1381`: `tests`, `security-audit` and `payment-gateway` succeeded; `operations-mysql` failed. These runs do not validate current HEAD `69c5eac`.
- No successful current-HEAD CI run is claimed.
- The official `intamedia.ir` document area and the official-hosted Self-TSP PDF remain inaccessible through this environment. A public secondary Telegram result now points to an invoice-specification PDF labelled version 7.9 / Tir 1405 and describes several field changes; this is only an unverified lead, not an issuing-authority source, and has not been used as a code contract. Reference: `https://t.me/s/thdorsan2?q=%23%D9%85%D8%A7%D9%84%DB%8C%D8%A7%D8%AA`.
- API endpoints, auth/token contract, official JSON, certificate registration, signing parameters, encryption envelope, normal/fast dispatch, inquiry, error/status mapping and statutory timing remain unverified. No provider credentials or authorized Sandbox are available.

### Updated progress estimate

**Self-TSP mission completion: 18%.** This remains a scope-based estimate, not a test pass rate. The data/security registry foundation is now substantially developed, but the protocol-facing and end-to-end parts of the mission are still largely unimplemented. In particular, credential metadata and a fail-closed provider contract are not equivalent to a working HSM/KMS connection.

| Mission phase | Current state |
|---|---|
| 1. Official technical research | Blocked/partial: current official source not retrievable; version 7.9 is an unverified secondary lead |
| 2. Existing architecture review | Partial: profile, Outbox, audit, routes and UI reviewed |
| 3. Taxpayer/fiscal-memory/credential data | Partial implementation: separate tenant-scoped schema, encrypted models, blind index and reindex command; no immutable official invoice document yet |
| 4. Credential security | Partial: encrypted secret reference, provider contract, authorization and revocation; no actual provider or certificate verification |
| 5. Self-TSP authentication | Not implemented; protocol-dependent |
| 6. Official invoice mapping | Not implemented; current official schema unverified |
| 7. Signature and encryption | Provider interface only; protocol algorithm and actual adapter not implemented |
| 8. Direct API client | Not implemented |
| 9. External submission lifecycle | Existing internal Outbox only; no external dispatch |
| 10. Correction/void/return | Not implemented as official workflows |
| 11. Tax UI | Partial: taxpayer/memory/credential registry only |
| 12. Periodic import | Not implemented; export file schema unverified |
| 13. Reporting/audit | Partial: redacted taxpayer/memory/credential events; official submission reports absent |
| 14. Operations docs | Partial: key rotation and credential boundary documented; remaining deployment/runbooks pending |

### CURRENT NEXT ACTION — DEFERRED

1. Do not continue Self-TSP implementation during the active non-Moadian Assistant 1 phase.
2. Keep `provider_key=unconfigured` and all external tax dispatch disabled.
3. Continue the active responsibilities only from `docs/coordination/assigned-workstreams/assistant-1-compliance-operations.md` and the latest checkpoint in `docs/coordination/progress/assistant-1-progress.md`.
4. Resume this Self-TSP mission only after a separate owner/coordinator assignment. At that time, first retrieve the latest official Tax Administration protocol/schema and authorized Sandbox evidence; the older internal-document proposal may then be re-evaluated, not automatically executed.



## Live priority revalidation — 2026-12-07 UTC

- Active owner priority remains non-Moadian completion. The Self-TSP work remains deferred and external dispatch is still disabled.
- The latest internal taxpayer/credential registry remains a foundation only; no actual secret-manager provider, official signing, official invoice mapping, live API delivery, status polling or authorized Sandbox acceptance is claimed.
- The current work branch also contains an isolated MySQL 8.4 backup/restore CI rehearsal. This operations work does not authorize or activate Moadian transport.


## Explicit Self-TSP assignment received — 2026-12-07 UTC

- The project owner has now directly assigned the Self-TSP mission by providing the full mission brief in this conversation. This is the separate owner/coordinator assignment required by the prior non-Moadian priority override.
- Accordingly, the earlier "CURRENT NEXT ACTION — DEFERRED" is superseded for the current phase only. The non-Moadian work and its history are preserved; no files or commits from that workstream are removed.
- Current mission branch remains `assistant-1-compliance-operations`. The current branch HEAD at the beginning of this resumed phase was `ca8b41a7cec5e6c7d61c4358d1faa00ff955e576`; subsequent commits must preserve concurrent work on that branch.
- `main` and `development` remain read-only. PR #70 remains Draft/open/unmerged. Do not merge, rebase or retarget it; branch drift still requires coordinator review.
- The internal immutable document foundation is now connected to the sale Snapshot/Outbox path through explicit fiscal-memory selection. The document's internal UUID is not an official tax invoice number. The official schema version remains null and external dispatch remains unconfigured.
- Current Self-TSP progress estimate: 22% (scope estimate, not a test percentage). Taxpayer/fiscal-memory registry, encrypted credential references, keyed indexes, credential revocation/provider boundary, and internal document persistence are implemented. The newly wired selection and immutable Outbox link are not yet CI-validated.
- Official protocol research remains blocked: the official Intamedia-hosted version-2 PDF could not be retrieved here. A third-party README points to the official PDF and dates the second-edition link 2025-05-25, but that is not proof of the current contract. The accessible RC_TICS.IS_V01 copy is dated Khordad 1401 and is obsolete for choosing current endpoints, schema, auth, signature or encryption.
- No Self-TSP authentication, current official JSON mapping, signing, encryption envelope, direct HTTP dispatch, polling, government status parser or authorized Sandbox acceptance is claimed. Provider remains `unconfigured`; no live submission is possible.
- Final comprehensive tests remain deferred until implementation freeze, per the mission brief. No tests were removed or disabled.

### CURRENT NEXT ACTION

1. Re-check the latest branch HEAD before the next write, because concurrent work continues on this branch.
2. Finish the explicit fiscal-memory selection path and verify that details/download authorization recognizes either a branch-scoped legacy profile or a matching branch-scoped fiscal memory.
3. Add focused Feature tests for: same-tenant/branch document creation, cross-tenant memory rejection, same-branch access, workspace-memory owner/admin restriction, idempotent retry returning the original ciphertext/hash, different memory on a new revision, Outbox unique document linkage, and legacy profile backward compatibility.
4. Only after the independent internal-document path is complete, continue official-protocol research. Do not add any official endpoint, schema, auth/signing/encryption parameter until it is verified from the current issuing-authority document and an authorized Sandbox.
5. Keep all external provider dispatch disabled until those gates are satisfied.


## Immutable internal document integration and focused coverage — 2026-12-07 UTC

- The internal document path is connected to posted sales snapshots with explicit fiscal-memory selection. The Outbox references the exact immutable internal document, and replays keep the original document ID, ciphertext and hash.
- Legacy tax profiles continue to work when no new fiscal memory is selected. Legacy `terminal_id` is never silently converted into a fiscal-memory identifier.
- Branch-level access, workspace-level owner/admin restriction, document ownership, append-only enforcement, revision idempotency and unique Outbox linkage are now covered by authored Feature tests:
  - `tests/Feature/Tax/TaxInvoiceDocumentTest.php`
  - `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php`
- The duplicate integration test declaration found during review was removed. The snapshot test file now contains one copy.
- These tests are **authored but not executed**. The existing `tests`, `operations-mysql` and `security-audit` workflows do not include this mission branch in their direct push branch filters; the current branch also has no workflow run or combined status for the tested commit. No CI-green claim is made.
- The current official Self-TSP contract is still unverified. A third-party README points to an Intamedia-hosted second-edition PDF and labels its reference date 2025-05-25, but the official PDF URL remains inaccessible and the third-party page cannot establish whether it is current. The accessible `RC_TICS.IS_V01` copy is dated Khordad 1401 and must not be used as a current implementation contract.
- Self-TSP progress estimate: 24% (scope-based implementation estimate, not test coverage or production readiness).
- External provider remains `unconfigured`; no authentication, government request mapping, signing, dispatch, polling, government status transition, authorized Sandbox acceptance or Production transmission is claimed.

### CURRENT NEXT ACTION

1. Obtain the current issuing-authority Self-TSP technical contract and invoice schema, plus authorized Sandbox access, before writing protocol-specific code.
2. Arrange an approved CI validation path for this protected mission branch without changing `main`, `development`, PR #70's Draft state or the branch-governance boundaries.
3. After protocol verification, implement authentication and credential-provider integration, official invoice mapping, signing/encryption adapter, direct transport, durable retry/inquiry lifecycle, official amendments/voids/returns, import staging and operational reporting.

## Credential-provider hardening, certificate checks and key-use audit — 2026-12-07 UTC

- Owner assignment remains active on assistant-1-compliance-operations; no merge, rebase, force push, branch deletion, main write, development write or PR #70 state change was performed.
- Code commits in this increment:
  - 9af2e17e3524d04fe48678101c46944ad21fdb8f — add X.509 certificate identity/validity validator.
  - a91edf99e9b29129d1f61e1055f70f87aaf67be3 — reload persisted credentials before provider access and validate the provider certificate before signing.
  - 9b19a19e244ba7b50c410416acff9eca70a26351 — add persisted-state and certificate-validation tests.
  - 718d232b68ffda730306ee7232f522ef76dd7ec1 — add a redacted audit event for successful credential use.
  - 6f0953a5b90f862083a55780f464f2526f92ab90 — record successful signing without storing message, signature or secret reference.
  - 32673a7fa2a0fac6d90d167b6bcafa533f9726e8 — verify redacted signing audit metadata.
  - 3492eabda5258e7fb595f52031bb897ad7f29597 — block signing when taxpayer or fiscal memory is not active.
  - 1ab4cb8eb2dfff8eb8d7278b619fddfd4163bc23 — cover inactive taxpayer/memory rejection.
  - daa861ce11947b6e3a57d3577c6ab23c36900c1e — latest focused security test addition before this checkpoint.
- TaxCredentialSigningService now reloads the credential by ID within the active Tenant instead of trusting mutable caller-supplied model fields. It verifies active credential, active taxpayer and active fiscal memory, checks workspace/tenant ownership and owner/admin authorization, obtains the certificate from the configured provider, validates its SHA-256 fingerprint and actual X.509 validity window, and only then delegates signing.
- Provider errors are replaced with generic application errors so secret-manager or key-provider details are not propagated. Input and output sizes are bounded.
- Successful key use emits tax.credential.signed with only fiscal-memory ID, provider ID, public-certificate fingerprint, message byte length and signature byte length. It does not record message content, signature bytes, secret reference or private-key material.
- Important limitation: this certificate validator checks certificate parsing, fingerprint equality and date bounds only. It does not establish CA trust, chain validity, certificate revocation, key-usage policy, identity binding or any Self-TSP-specific certificate requirement. Those must be implemented only from the current authoritative protocol.
- tests/Feature/Tax/TaxCredentialSigningServiceTest.php now contains focused cases for missing provider, inactive/expired credential, inactive taxpayer/fiscal memory, mutable model tampering, certificate fingerprint mismatch, and valid-certificate delegation with redacted audit metadata. These tests are authored but not executed. The self-signed certificate is test-only and is not evidence of a trusted certificate or government connectivity.
- No HSM/KMS/Secret Manager adapter is installed. tax.credential_providers remains empty by default; live signing and external dispatch remain disabled.

### Official-source research revalidation

- The third-party BaseMax PHP example links to an Intamedia-hosted second-edition technical PDF and labels its reference date 2025-05-25; the issuing-authority PDF URL in that README remains inaccessible from this environment. This is a lead, not proof that version 2 is current on 2026-12-07.
- A secondary copy of the invoice schema identifies RC_IITP.IS_V7.5 and date Shahrivar 1404. A separate secondary result mentions V7.9 / Tir 1405, but no authoritative publication or official-hosted source was verified. Neither has been used as a code contract.
- A third-party tax-provider FAQ says the current connection instruction is the source for encryption changes and that public server-key metadata is obtained through GetServerInformation; this corroborates the need for the current technical instruction but does not establish exact current request/response fields or cryptographic parameters.
- The available RC_TICS.IS_V01 copy is dated Khordad 1401 and remains obsolete for selecting current endpoints, authentication, signature or encryption contracts.
- No current official endpoint list, Self-TSP authentication contract, request canonicalization, certificate trust rules, invoice schema mapping, response/status catalogue, retry/inquiry contract, or statutory deadline has been verified. No official Sandbox credentials or authorized test tenant are available.

### CI and progress

- Current branch checkpoint before this status update: daa861ce11947b6e3a57d3577c6ab23c36900c1e.
- The tests, operations-mysql and security-audit workflows do not include this mission branch in their direct push branch filters. The latest observed successful tests and security-audit runs are on older SHA 3d9eaa9eaf3e2a3981d1eda80e5f67c3f0af1381; operations-mysql failed on that same older SHA. None validates this increment.
- PR #70 remains Draft/open/unmerged with base development. No merge or retargeting was performed.
- Self-TSP completion estimate: 26%. This is a scope-based estimate only, not a test pass rate, Sandbox acceptance, production readiness or end-to-end completion.

### CURRENT NEXT ACTION

1. Review the existing taxpayer/fiscal-memory registration, HMAC blind-index rotation and tenant-isolation paths for security gaps; add only protocol-independent hardening and focused tests.
2. Continue obtaining and validating the current issuing-authority Self-TSP technical instruction and invoice schema, including publication date/version and the actual official PDF bytes. Do not infer the contract from third-party copies.
3. Obtain an authorized Sandbox tenant and a deployable credential-provider integration before enabling protocol-specific signing or transport.
4. After the protocol and independent components are complete, add this mission branch to the final validation workflow path, execute the full test/security/build suite, resolve failures and re-run it. Do not claim CI success from older commits.

## Branch-scoped registry visibility and blind-index rotation guard — 2026-12-07 UTC

- Branch-scoped taxpayer registry visibility was tightened in WorkspaceTaxRegistrationController. A workspace manager may have tax_invoices.manage, but this no longer bypasses the branch membership filter on taxpayer records. The same branch scope already applies to the fiscal-memory list; credentials remain owner/admin only.
- Feature coverage was added to TaxpayerFiscalMemoryCredentialTest: a built-in manager has tax_invoices.manage and membership in only one of two branches; the registry response must contain only the taxpayer, fiscal memory and branch from the assigned branch. Test is authored, not executed.
- Code commits in this increment:
  - 7041ef859975d4d585d68a3ffc07c3e727085ece — enforce branch scope on taxpayer registry.
  - 598f27fdb3cd750ee6489db8fcd960cf5f27ff3e — add branch registry visibility regression test.
- Blind-index rotation was also hardened: registration now fails closed if any taxpayer/fiscal-memory row in the same workspace lacks a digest under the current key version. The rebuild command remains the supported way to fill missing versions before dropping retired keys.
  - 44ba1ac1fc7f3600faaeb3fd2be17439bc361153 — current-version coverage guard.
  - 7c78d7c9b21178ef8ac461f3601cb8f5c4b257f9 — incomplete rotation test.
  - 3132baa7ff8c5ab09edc56d9320e639bd4aecc15 — key-rotation operations guide update.
- Progress estimate: 27% (scope-based implementation estimate; no test pass rate implied). Additional work in the 26% checkpoint remains protocol-independent; no Self-TSP endpoint, invoice schema or crypto choice has been guessed.
- All new tests from this mission remain authored but unexecuted. Current workflows do not automatically run on this branch. No current-HEAD CI success is claimed.

### CURRENT NEXT ACTION

1. Review WorkspaceTaxInvoiceController read/detail/download paths, including outbox document access, to confirm every taxpayer, fiscal-memory, credential, outbox and immutable-document read is bounded by the active Tenant, Workspace and allowed Branch.
2. Review migration constraints for taxpayer/fiscal-memory/credential/document ownership and MySQL/SQLite parity; record verified gaps without running the final suite.
3. Continue official Self-TSP research using issuing-authority documents only. The official connection PDF is currently inaccessible here; do not code protocol-specific fields or algorithms from third-party copies.
4. Continue implementing independent import staging, internal lifecycle/audit structures and UI where their behavior can be defined without assuming the official file schema. Keep external dispatch disabled.
5. After implementation freeze, execute the entire test and CI/security/build plan on an explicitly enabled validation path, resolve failures and re-run.

## Official protocol research checkpoint — 2026-12-07 UTC

- A secondary article published 2026-11-28 reports the Self-TSP connection instruction as version 1.6, dated Shahrivar 1404, and describes version 2 of the web service. This is more recent reporting than the older 2025-05 BaseMax README pointer, but the article is not the issuing authority and does not provide verifiable bytes of the official instruction. It cannot authorize implementation.
- The same secondary article reports three transmission modes per fiscal-memory identifier and describes certificate/JWT behavior; these claims are leads for source verification only. No endpoint, JWT claim, signature canonicalization, certificate trust rule, cryptographic mode, packet format, status mapping or deadline was copied into application code from that article.
- The accessible third-party copy of RC_TICS.IS_V01 is explicitly dated Khordad 1401. It is retained only as historical context and is not an implementation source.
- The official Intamedia document URL discovered through the third-party BaseMax README remains inaccessible in this environment. No official issuing-authority publication for version 1.6 was independently confirmed.
- Research source record: the secondary article page is https://balenj24.ir/گواهی-امضا-سامانه-مودیان/ (published 2026-11-28, page says last legal/news alignment 2026-12-07); official verification remains outstanding.

### CURRENT NEXT ACTION

1. Continue independent source-level review of taxpayer registry, submission detail and internal snapshot download paths; add regression tests only where a concrete access-control gap is found.
2. Keep the 27% scope estimate until another independently reviewable implementation phase is committed; do not inflate progress from research-only findings.
3. Obtain the current issuing-authority PDF (actual contents and publication date), invoice schema and approved Sandbox access before implementing the Self-TSP protocol, official invoice mapping, signing/encryption or transport.
4. After the protocol and all independent features are complete, run the full final test, migration, security, dependency, static-analysis, frontend-build and GitHub Actions plan on the mission branch. Until then, new tests remain authored/unexecuted and no CI-green claim is made.

## Submission access-control review and regression tests — 2026-12-07 UTC

- Reviewed WorkspaceTaxInvoiceController submission detail and internal snapshot export. Both scope the outbox row by the active Tenant and Workspace, apply the user's branch membership list, and for branch users additionally verify that the outbox branch matches its linked legacy tax profile or internal fiscal memory before returning data. No additional code change was required in these two controller paths.
- Migration review confirmed composite Tenant/Workspace foreign keys for taxpayer, fiscal memory, credential, immutable document and Outbox relationships. MySQL and SQLite variants both define the document immutability and scope/linkage triggers. The migration and rollback paths have been statically inspected only; neither database migration run nor rollback has been executed in this checkpoint.
- Added regression test: a manager with membership in only one of two branches can view and download an internal snapshot for the assigned branch, but must receive 404 for the other branch. Test fixture source IDs are deterministic.
  - 379e74ea09e9b4f1d9017e39d8291cb8b37d1724 — branch-scoped submission detail/export test.
  - 3a6a7eb60f60db0873862a74f2c08d3a39edf930 — deterministic test fixture.
- Combined with the preceding taxpayer registry fix, branch users' management permission no longer grants cross-branch taxpayer visibility, and submission detail/export remain branch constrained.
- Progress estimate: 28% by scope. Tests authored in this phase are not executed. No PHP lint, migration, PHPUnit/Pest, frontend build or CI result is claimed for current HEAD.

### CURRENT NEXT ACTION

1. Review the remaining WorkspaceTaxInvoiceController mutations (profile save/submit/approve/reject/cancel and snapshot creation) for consistent Tenant/Workspace/Branch authorization and owner/admin separation of duties. Add regression tests only for concrete gaps.
2. Review migration order, FK/index names, trigger rollback, SQLite/MySQL differences and legacy profile compatibility against all existing consumers; do not rewrite migrations unnecessarily.
3. Continue the official Self-TSP documentation investigation. The 1.6 / Shahrivar 1404 and version-2 information currently comes from a secondary article only; retrieve the authoritative issuing-authority PDF before implementing protocol behavior.
4. Keep external sending, official invoice mapping and import parsing blocked where the official schemas/credentials are absent. Continue independently verifiable implementation work without fabricating a schema.
5. Freeze implementation before the comprehensive final test and CI run. Current branch push filters exclude this mission branch, and no workflow run is evidence for the latest commits yet.

## Review correction: encrypted legacy tax-profile column sizing — 2026-12-07 UTC

- An initial review looked only at the original 2026-12-05 migration and incorrectly concluded that the final MySQL columns remained VARCHAR(64/160).
- Rechecking migration order showed that 2026-12-06 migration 2026_12_06_120000_encrypt_tax_invoice_profile_identifiers.php first changes all four fields to TEXT, then encrypts the stored values. TEXT has sufficient capacity for these bounded identifier/reference ciphertexts. Therefore the proposed additional LONGTEXT migration and its migration-specific regression test were unnecessary.
- Removed the redundant migration and test from this branch:
  - 9696b0b9584b1b7c7b3b5c5432123d48b724da09 — remove redundant encrypted column expansion.
  - ff40fea93cef56a63f0b688699505291bc4eb38f — remove the dependent test.
- No original migration was modified, no user data was changed, and no other branch was touched. The earlier preliminary report that a live VARCHAR truncation defect existed is withdrawn.
- Progress estimate returns to 28% by scope. This is an implementation estimate only; it is not a test pass rate or production-readiness claim.
- The branch now has no additional schema migration for this issue. MySQL/SQLite migration execution remains deferred to final validation as required.

### CURRENT NEXT ACTION

1. Finish review of controller list/detail/export paths and remaining data consumers for tenant/workspace/branch scope and data minimization; add tests only for concrete defects.
2. Continue reviewing tax model casts and related migrations using the complete migration sequence rather than isolated initial migrations.
3. Keep Self-TSP endpoints, JWT fields, signing/encryption algorithms, official invoice mapping, response codes and statutory deadlines blocked until the issuing-authority instruction and invoice schema are verified.
4. Continue implementing independent credential lifecycle safeguards, internal invoice history and safe evidence import staging only where behavior can be specified without inventing the official file schema.
5. After implementation freeze, run the full SQLite and MySQL migration, tax feature, full test, security/dependency, static analysis, formatting and frontend build suite. No current-HEAD test or CI success is claimed.



## Explicit Self-TSP mission reactivation and registry lifecycle — 2026-12-07 UTC

- The owner re-supplied and explicitly reaffirmed the original Self-TSP mission file `Pasted text(20261207-010701)(1)(2).txt` and instructed continuation until the assigned work is complete. For this continuation, that direct owner instruction supersedes the older non-Moadian priority override recorded near the top of this state file and in the historical assigned-workstreams note. Do not delete or rewrite that historical note; treat it as superseded for the current assignment only.
- Active scope is now the full Self-TSP mission in the owner-provided assignment. Freeze additional non-Moadian feature work unless it is required to preserve shared code or fix a blocker in this mission. Do not modify `main` or `development`, merge PR #70, retarget PR #70, delete branches, force-push or rewrite history.
- Branch at the start of this reactivation: `3a6d80c55e13a030ce9dba80779d8cabc3433aae`. The branch has since advanced through the commits listed below; re-read the live HEAD before the next write.
- Official-source revalidation was attempted against both `https://intamedia.ir` and the official-hosted version-2 Self-TSP PDF referenced by the public BaseMax README. Both the portal and PDF were inaccessible through the current retrieval environment. The README says the version-2 PDF was current as of 2025-05-25 and mentions the v2 API base URL, but it is a secondary source and does not prove the current 2026 contract. A secondary Telegram result describes invoice-schema version 7.9 / Tir 1405; it is not an issuing-authority publication and is not used as a code contract. No endpoint, JWT/JWS claims, signature format, encryption envelope, official invoice field, response status or statutory deadline has been inferred from these sources.
- The owner-provided assignment requires final tests to remain at implementation freeze. GitHub Actions may run automatically on branch pushes; those automatic runs are not being treated as final validation. No current-HEAD test or CI success is claimed here.

### Registry lifecycle implementation added

- `database/migrations/2026_12_07_150000_add_tax_registry_verification_metadata.php` adds nullable verifier and activation actor/time fields with user foreign keys.
- `TaxpayerProfile` and `TaxFiscalMemory` now retain internal verifier and timestamp metadata; `TaxCredential` retains its activation actor.
- `TaxCredentialProviderRegistry` centralizes allow-listed provider resolution. The registry remains empty by default.
- `VerifyTaxpayerProfile` and `VerifyTaxFiscalMemory` add owner/admin-only, audited transitions from draft to active. These are explicitly **internal owner attestations**, not confirmation from the Tax Administration. A fiscal memory cannot be activated before its parent taxpayer profile.
- `ActivateTaxCredential` retrieves only the public certificate from the configured provider, validates its fingerprint and validity against the registered metadata, then reacquires the workspace-first lock order and rechecks the credential, parent memory, taxpayer and provider-reference state before activating. It does not retrieve or persist private-key material. Missing provider configuration or certificate mismatch fails closed.
- `TaxCredentialSigningService` now uses the shared provider registry. The provider registry is still empty, so no signing or external dispatch is enabled.
- Added throttled routes and registry UI actions for internal taxpayer/memory verification and provider-backed credential activation. The UI distinguishes internal attestation from official authority approval and continues to state that invoice transmission is disabled.
- Added `tests/Feature/Tax/TaxRegistryActivationTest.php` for owner attestation, parent-state requirements, provider certificate verification, fail-closed provider configuration and role restrictions. Tests are authored, not executed.
- Updated `docs/tax/credential-security-and-index-rotation.md` with the activation and audit boundaries.

### Progress and validation

- Self-TSP progress estimate: **30% by scope** (up from the prior 28% checkpoint). This is an implementation estimate only, not a test pass rate, Sandbox acceptance, production readiness or end-to-end completion.
- Remaining major work: authoritative current Self-TSP contract and invoice schema; actual HSM/KMS/Secret Manager adapter; official certificate trust/revocation policy; authentication/nonce/JWS contract; official invoice mapper and validation; signing/encryption adapter; direct API transport; submission/inquiry/retry lifecycle; official response parsing; correction/void/return workflows; periodic official export/import parser; full UI/reporting and deployment runbooks.
- Final SQLite/MySQL 8.4 migrations, PHPUnit/Pest, PHP static analysis, Pint, TypeScript, ESLint, production build, security/dependency audit and current-HEAD GitHub Actions review remain pending until implementation freeze. No authorized Sandbox credentials are present; real transmission and acceptance cannot be claimed.

### CURRENT NEXT ACTION

1. Re-read the live branch HEAD and inspect the new activation migration, provider registry, audit normalization, activation service, controller routes and UI together for consistency; fix any issues found without running the full suite.
2. Review the complete migration sequence and all tax model relationships, especially tenant/workspace/branch composite keys, immutable document triggers, nullable actor foreign keys and SQLite/MySQL behavior.
3. Continue protocol-independent implementation only where the data contract is safe. Do not invent the current official invoice JSON, endpoints, authentication claims, signing parameters, encryption envelope, response statuses or file-import schema.
4. Continue official-document retrieval through an authoritative source; keep protocol-dependent implementation blocked until the issuing-authority document bytes/version and invoice schema are verified.
5. Update this state file after each substantial commit. Freeze implementation before the comprehensive final test and CI run.
