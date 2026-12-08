# Lenya Self-TSP — Durable Recovery Checkpoint

**Updated:** 2026-12-08  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Working branch:** `assistant-1-moadian-self-tsp`  
**Base:** `development` at `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Checkpoint commit:** `a57023665bbdb91c4ebc232ce9226e55df15610e`  
**PR:** [#71 — Draft, open, not merged](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/71)

## Branch isolation

Work only on `assistant-1-moadian-self-tsp`. Do not modify, merge, rebase, force-push, reset, rename or delete `main`, `development`, or any other assistant branch. Preserve all unmerged branches and unrelated PRs. PR #71 must remain Draft until official protocol evidence, official sandbox conformance, full CI and owner review are complete.

## Implemented engineering scope

- Tenant/workspace/branch-scoped fiscal-memory and versioned credential persistence, encrypted sensitive fields, HMAC duplicate fingerprints, immutable credential material and append-only audit events.
- Fail-closed external signing-key provider contract. Private-key PEM input/storage is rejected. No production HSM/KMS adapter is configured.
- Persian RTL fiscal-memory, credential, invoice history and submission-attempt UI.
- Encrypted/idempotent invoice outbox with verified fiscal-memory/credential assignment, durable per-dispatch attempt records, row-locked claim/lease expiry recovery, bounded retry/backoff and dead-letter transitions.
- Ambiguous outcomes are quarantined as `reconciliation_required`; scheduled provider inquiry and operator-requested inquiry are correlated to a specific attempt and provider reference.
- Historical `RC_TICS.IS_V1.1` transport adapter components: canonicalization, signing, encryption, server-key parsing, endpoint resolution, HTTP transport, token lifecycle, async receipt and inquiry parsing.
- Separate provisional `RC_IITP.IS_V7.9` issuance-schema normalizer; transport and issuance versions are independent.
- Operator-reviewed provider-schema gate for original invoices and immutable lifecycle payloads. Owner/admin approval normalizes the V7.9 field inventory, checks 22-character invoice `taxid`, 13-digit Unix-millisecond `indatim`, binds seller `tins` to the reviewed profile, globally reserves `provider_tax_id`, recomputes encrypted snapshot hash and appends audit/outbox events.
- Dispatch worker requires the schema approval timestamp, matching reserved tax ID, seller TIN, active fiscal-memory assignment, active certificate and usable external key provider.
- Correction (`ins=2`), cancellation/void (`ins=3`) and return (`ins=4`) drafts are parent-linked and idempotent. Child invoices get a new tax ID and `irtaxid` points to the accepted parent. Parent integrity, seller/buyer identity, immutable item identifiers/VAT rate, issue timestamps and return quantities are checked. Cancellation derives lines/payment data from the encrypted parent snapshot.
- CI explicitly runs the provider-schema approval feature tests.

## Protocol evidence and hard blockers

The project owner supplied the historical 70-page `RC_TICS.IS_V1.1` connection guide dated Mehr 1401. It is a versioned historical reference, not evidence that the v1.1 transport contract is current.

Research surfaced a third-party-hosted copy labelled `RC_IITP.IS_V7.9`, dated Tir 1405. This copy was used only to establish a provisional issuance field inventory and separate schema version. Its authenticity, completeness and current-in-force status have **not** been verified through a primary Tax Administration source. The V7.9 normalizer is not a full legal invoice validator.

Do not enable outbound transmission until all of these are confirmed from primary official materials and recorded:
1. Current official Self-TSP connection guide, exact version/date and direct official distribution URL.
2. Current official invoice-issuance guideline, exact version/date and direct official distribution URL.
3. Current authentication, challenge/JWT, endpoints, signing, encryption, certificate and payload contracts with official test vectors.
4. Current invoice patterns, mandatory fields, tax calculations/rounding, item/service catalogues, invoice ID generation and legal lifecycle rules.
5. Official sandbox credentials and successful conformance/certification evidence.
6. Production-grade HSM/KMS adapter, certificate trust-chain/revocation policy and controlled secret configuration.

The schema approval form requires a human operator attestation, but does not calculate tax or independently prove legal compliance. Mock HTTP tests are not official provider certification. Outbound sending remains disabled by default; the protocol/production flags and unavailable default key provider must remain fail-closed.

## Latest CI evidence

Latest completed push workflow evidence on code SHA `50d304d1c5e3bc09338dd34fb54f5200d7de5c94`:
- `tests` — success, including SQLite feature/unit regression, schema approval, static quality, OpenAPI lint, frontend contract tests and frontend build.
- `security-audit` — success.
- `payment-gateway` — success.
- `operations-mysql` — MySQL 8.4 migration succeeded; the full Laravel suite and rollback/reapply were still running when this checkpoint was prepared.

The latest branch head has advanced to `a57023665bbdb91c4ebc232ce9226e55df15610e` for the worker runbook update. Recheck all workflows against the exact final HEAD before declaring CI green. PR-event runs can be gated by GitHub as `action_required`; distinguish those from actual push workflow results.

GitHub Actions results do not prove that the local Windows/WAMP environment was tested. Do not claim local WAMP execution from this session.

## Operational and security invariants

1. Never collect taxpayer private keys, passwords, bearer tokens or production secrets in chat or Git.
2. Private signing keys remain in an external HSM/KMS/key vault; no local plaintext fallback.
3. Missing HMAC or secure provider configuration fails closed.
4. Every fiscal memory, credential, outbox, assignment, attempt and event remains tenant/workspace scoped; enforce branch membership for non-admin users.
5. Keep identifiers, key references, certificates, tokens and raw provider payloads out of Inertia props and logs; redact provider errors.
6. Only claim external submission after a verified receipt and final acceptance after authoritative inquiry with a persisted confirmation reference.
7. Do not automatically resend an attempt with an ambiguous provider outcome.
8. Validate SQLite and MySQL migrations, rollback/reapply, idempotency, concurrent claims and append-only behavior.
9. Keep PR #71 Draft; do not merge without current official conformance evidence and explicit owner approval.

## Resume procedure

1. Fetch the exact branch HEAD and PR #71 metadata.
2. Inspect all Actions runs tied to that exact SHA; read failing job logs before editing.
3. Continue only on this branch and preserve other assistant scopes.
4. After changes, rerun SQLite, MySQL 8.4, static, frontend build, security and payment workflows.
5. Update this checkpoint and PR body with verified SHA/check results; never mark the PR ready or merge while the official blockers remain.

**Do not merge this PR. Do not modify `main` or `development`.**
