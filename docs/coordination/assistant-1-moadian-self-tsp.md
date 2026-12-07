# Lenya Self-TSP — Durable Recovery Checkpoint

**Last updated:** 2026-12-06  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Working branch:** `assistant-1-moadian-self-tsp`  
**Base:** `development` at `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Latest implementation/governance commit at checkpoint creation:** `173a0d85c6458bbb8163f9ebb64303828d3d9903`  
**Overall progress:** 4% (repository/branch setup and initial architecture reconnaissance only; no direct protocol implementation is yet claimed).

## Mission

Implement a production-grade direct Self-TSP connection for Lenya: taxpayer/fiscal-memory configuration, secure credentials, verified protocol authentication, invoice mapping and validation, signing/encryption, direct API transport, reliable outbox lifecycle, correction/void/return workflows, tax-history import/reconciliation, Persian RTL UI, security and final validation.

## Branch and safety boundaries

- All work for this assignment is restricted to `assistant-1-moadian-self-tsp`.
- Branch was created from current `development`; the exact base commit is recorded above.
- Do not push to, merge into, rebase, force-push, reset, rename or delete `development`, `main`, other assistant branches or historical branches.
- PR #70 (`assistant-1-compliance-operations` → `development`) is an existing Draft for a separate workstream. It was inspected only to understand repository/branch boundaries; it has not been modified or merged.
- Repository governance (`AGENTS.md` and `docs/coordination/branch-governance.md`) was updated on this branch to record the project-owner authorization for this separate workstream.
- The task text originally named `assistant-1-compliance-operations`, while the subsequent user correction specified a separate branch named `assistant-1-moadian-self-tsp`; the later correction is followed.

## Current repository findings

The following baseline files exist on this branch (inherited from `development`):

- `app/Models/TaxInvoiceProfile.php`
- `app/Services/Tax/CreateSalesTaxInvoiceSnapshot.php`
- `app/Services/Tax/QueueTaxInvoiceSubmission.php`
- `app/Http/Controllers/Workspaces/WorkspaceTaxInvoiceController.php`
- `routes/advanced-finance.php`
- `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php`
- `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`

Observed behavior from the current code:

- Sales invoices can be turned into internal snapshots from posted sales and are checked against tenant, workspace, role, branch and ledger context.
- The existing outbox stores encrypted snapshot JSON, its SHA-256 hash, an invoice UUID, and an idempotency key.
- Existing outbox/profile flow explicitly uses `provider_key=unconfigured` and `status=awaiting_provider`; `QueueTaxInvoiceSubmission` documents that it does **not** send to the Tax Administration.
- The UI displays internal snapshot/submission history, not proof of an externally accepted invoice.
- `TaxInvoiceProfile` currently contains taxpayer identifier, terminal ID, economic code and a hidden credential reference. The exact encryption-at-rest and credential-storage guarantees still need migration-level verification.
- Existing routes/controller and tests must be extended rather than replaced. No application, migration, UI or test files have yet been changed.

## Official protocol research checkpoint

- The official publication portal `https://intamedia.ir` is the primary source named by the assignment. It was queried during initial research, but the web retrieval service could not open it; no official current technical-connection PDF or machine-readable API contract has been captured yet.
- A secondary Telegram publication claims that the invoice-issuance guide was updated to version 7.9 in Tir 1405 and added fields including an invoice-submission rule and two notes. This is an unverified secondary lead only, not an authority for code or tax rules: `https://t.me/s/thdorsan2/6374`.
- Search surfaced historical copies of the 1401 technical connection guide (RC_TICS.IS_V01). Per mission requirements, those copies must not be treated as the current specification.
- The latest official technical protocol version, endpoints/base URLs, auth/JWT requirements, challenge behavior, signing and encryption algorithms/parameters, rate limits, batch limits, response schema and currently applicable deadline rules remain **unverified**.
- No endpoint, algorithm, field order, encoding, identifier-generation rule, tax rate or legal deadline has been hardcoded from secondary or historical material.

## Progress by phase

| Phase | Status |
|---|---|
| Repository / branch inspection | Complete |
| Branch governance and recovery checkpoint | Complete |
| Tax architecture reconnaissance | Initial review complete; migration/schema review pending |
| Official Self-TSP protocol verification | Blocked / in progress; current official documents not yet captured |
| Data model and safe migrations | Not started |
| Credential/KMS provider and security controls | Not started |
| Authentication, signing and encryption | Not started; requires verified protocol |
| Official invoice mapper and rule versioning | Not started; requires current invoice schema |
| Direct HTTP API client and environment separation | Not started; requires verified endpoints/contracts |
| Outbox, polling, retries and recovery | Existing internal baseline only; direct lifecycle not implemented |
| Correction, void and sales-return workflows | Not started |
| Periodic official-file import and reconciliation | Not started |
| Persian RTL UI completion | Existing partial UI only |
| Comprehensive tests, static checks and Actions | Not run; reserved for end of development per instruction |
| Deployment / operations documentation | Not started |

## Commits

- Base / branch creation point: `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`.
- Governance authorization in `AGENTS.md`: `0a81894996e5b3211ccbf3bb45b9f0e45a9d2d85`.
- Governance registry update: `173a0d85c6458bbb8163f9ebb64303828d3d9903`.
- The recovery checkpoint is created immediately after this governance commit.

## Known blockers and risks

1. Official up-to-date Self-TSP connection documentation and SDK/protocol package are not yet verifiably retrievable from the official publication portal.
2. No authorized sandbox credentials, taxpayer certificate/key or production secrets are available in the repository. Never place credentials or private keys in Git.
3. Existing profile identifiers and credential references require migration-level review before security claims can be made.
4. Existing internal outbox is not a direct provider implementation. No real send, acknowledgement, polling or acceptance has occurred.
5. The separate PR #70 remains Draft and must not be merged, retargeted or edited by this branch.

## Files changed on this workstream so far

- `AGENTS.md` — records the new authorized branch and narrow scope.
- `docs/coordination/branch-governance.md` — registers the separate Self-TSP workstream.
- `docs/coordination/assistant-1-moadian-self-tsp.md` — this recovery checkpoint.

No migrations, application services, routes, secrets, or tests have been changed.

## NEXT ACTION

1. Identify and inspect the migrations that create `tax_invoice_profiles`, `tax_invoice_outbox`, `tax_invoice_outbox_events` and `tax_invoice_profile_events`; verify MySQL/SQLite constraints, current identifier encryption, credential-reference semantics and branch/tenant composite ownership.
2. Read the complete current tax controller, profile save/approval methods, outbox detail/cancel methods, route definitions and UI contract; write a gap list against the 14 requested phases.
3. Continue official-document discovery through official portal and official SDK/package sources. Capture file title, document identifier/version, issue date, retrieval URL and SHA-256 before implementing any protocol-specific field, endpoint or cryptographic operation.
4. Implement only components whose contracts are independently verified; keep external sending disabled until official transport/auth/crypto contracts and an authorized sandbox are available.
