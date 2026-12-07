# Assistant 1 — Self-TSP Mission State

> Last updated: 2026-12-07 UTC  
> Repository: `moeinmehrabanstarboy/lenya-ci-public`  
> Mission branch: `assistant-1-compliance-operations`  
> Protected branches: `main`, `development` (read-only for this mission)  
> PR: #70 remains Draft/open/unmerged and must not be merged by this mission.

## Mission and operating boundary

Implement Lenya's direct Self-TSP integration only after the current official Tax Administration technical contract, invoice schema and security requirements are independently verified. Do not invent endpoints, request/response fields, signing formats, encryption algorithms, certificate rules, retry semantics or statutory timing rules. Keep production and sandbox isolated. Preserve other workstreams and branches. Never commit secrets, private keys, credentials, taxpayer data or production exports.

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
