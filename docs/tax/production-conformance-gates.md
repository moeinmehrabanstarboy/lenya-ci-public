# Self-TSP production conformance gates

Status date: 2026-12-08

This register separates repository-verifiable engineering from evidence that must come from the tax authority, the taxpayer's key custodian, or the official test environment. No item below may be marked complete based only on a local mock, third-party mirror, operator checkbox, or successful CI run.

## 1. Current official protocol release — BLOCKED

Evidence found:
- The branch's supplied `RC_TICS.IS_V1.1` guide is historical (Mehr 1401).
- Search found copies of historical `RC_TICS.IS_V01` and secondary references to `RC_TICS.IS_V1.1`; none is an authenticated current publication from an official tax-authority domain.
- A third-party copy labelled `RC_IITP.IS_V7.9` (Tir 1405) is mentioned in the PR notes. It is not a primary-source publication and cannot establish the currently effective issuance schema.
- The issuance guide, tax-ID format guide, terminal/fiscal-memory specification and Self-TSP transport guide are separate documents. Approval of one does not approve the others.

Required evidence before approval:
1. Download each currently published document from the tax authority's official portal.
2. Record document identifier, revision, publication/effective date, source URL, download timestamp and SHA-256 digest.
3. Have the responsible tax/compliance owner confirm applicability to this taxpayer and issuance date.
4. Compare the authenticated revision against the branch's protocol adapters and schema inventory; record every changed field, enum, endpoint and validation rule.
5. Keep transport and issuance versions independently pinned. Fail closed on unknown versions.

## 2. Official test vectors — BLOCKED

Historical V1.1 worked examples currently have regression coverage for canonicalization and AES-GCM decryption. They are not a complete official conformance vector suite.

Required evidence:
- Authority-published known-answer vectors for canonicalization, RSA-SHA256 signing, RSA-OAEP key wrapping, AES-GCM encryption/decryption, packet construction, token lifecycle and response parsing.
- Expected input/output bytes, algorithm parameters, certificate chain and vector document revision.
- CI tests that compare byte-for-byte outputs against those vectors.

Do not infer RSA conformance from a generated local key pair or a mock signer.

## 3. HSM/KMS and certificate lifecycle — BLOCKED ON CUSTOMER INFRASTRUCTURE

The current branch has an external key-provider contract and fail-closed dispatch checks. The PR metadata explicitly records that no production HSM/KMS adapter is configured. A software mock is not a hardware test.

Required customer-provided integration facts (never commit secrets):
- HSM/KMS vendor, model/service, firmware/API version and supported PKCS#11 or provider interface.
- Test partition/token, non-production key label/reference, signing mechanism and access policy.
- Network route/allowlist, client library/module path and runtime OS details.
- A non-production certificate chain and the relevant issuing CA certificates.
- CRL/OCSP distribution endpoints and policy for unavailable revocation services.
- Named operator approval for key custody, rotation, revocation and incident response.

Required tests in the customer's controlled environment:
1. Verify module loading and token discovery without exposing PINs or key material.
2. Verify private-key operation is non-exportable.
3. Compare the certificate public key to the HSM key using a challenge signature.
4. Test supported signing mechanism and official known-answer vectors.
5. Test not-yet-valid, expired, revoked, unknown-issuer and wrong-key certificates.
6. Test CRL/OCSP freshness, network outage and fail-closed behavior.
7. Test rotation, credential versioning, revocation and audit events.
8. Capture redacted logs and signed test evidence. Never upload PINs, private keys or production credentials to GitHub.

## 4. Invoice patterns, tax rules and rounding — BLOCKED ON AUTHENTICATED RULEBOOK

The current V7.9 normalizer is provisional and only validates a field inventory/basic shape. It is not a legal rules engine.

Required evidence:
- Authenticated current issuance guide and every invoice-pattern annex.
- Official item/service code and tax-rate catalogue, with effective dates and update procedure.
- Rules for VAT, exemptions, discounts, duties, withholding, payments, rounding precision and rounding mode per pattern.
- Official boundary examples for each invoice type and correction/cancellation/return lifecycle.
- Approval by the taxpayer's authorized tax/compliance reviewer.

Implement each rule as a versioned rule set with effective dates and decimal-safe arithmetic. Never hard-code a tax rate based on a third-party article or assume one rounding mode applies to all patterns.

## 5. Unique tax invoice ID — NOT YET IMPLEMENTED AS AN APPROVED GENERATOR

Secondary copies describe a 22-character structure: 6-character fiscal-memory ID, 5 hexadecimal date component, 10 hexadecimal internal serial and one Verhoeff check digit. The date component is described as days since 1970-01-01; the internal serial must be monotonic and must not reset at year boundaries unless an authenticated current rule explicitly says otherwise.

However, the worked examples available from the secondary copy do not reconcile unambiguously with a standard Verhoeff implementation and the character-to-decimal conversion shown in the extracted text. This is a material discrepancy. Do not ship a generator or reserve generated identifiers until the official PDF's exact character conversion, padding, Verhoeff direction/table and sample vectors are independently checked.

Required evidence:
- Official `RC_DCPS.SN` revision downloaded from the authority portal.
- All official examples reproduced byte-for-byte.
- Explicit rule for serial persistence across years, concurrency and multiple issuing nodes.
- Tests for rollover, maximum serial, date boundaries, forbidden fiscal-memory characters, duplicate prevention and concurrent allocation.

## 6. Official Sandbox — BLOCKED ON TAXPAYER TEST ACCESS

A local HTTP fake or mocked provider does not count as a Sandbox run.

Required customer-provided access:
- Official Sandbox base URL confirmed from the current official guide.
- Sandbox taxpayer/workspace and fiscal-memory identifier.
- Test certificate/public-key registration and test credential reference.
- Sandbox token/client authorization issued for the test taxpayer.
- Approved synthetic invoice fixtures covering every supported pattern and lifecycle.
- Permission to submit test invoices and query their final statuses.

Execution evidence to retain:
- Server-information and public-key retrieval result.
- Token acquisition and refresh result.
- One successful invoice submission and final provider status.
- Negative cases for invalid schema, invalid signature, duplicate ID and revoked/expired certificate.
- Correction, cancellation and return lifecycle acceptance.
- Inquiry/reconciliation of delayed and ambiguous responses without unsafe resend.
- Redacted request/response metadata, timestamps, correlation IDs and final status. Never retain tokens, private keys, PINs or personal data in CI artifacts.

## Release rule

Production sending remains disabled until all six gates have evidence, the responsible owner signs the compliance review, the official vectors pass, and a real Sandbox conformance report is attached. CI success proves repository behavior only; it is not legal approval, HSM certification, or Sandbox acceptance.
