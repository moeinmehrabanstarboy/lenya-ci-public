# Self-TSP Protocol Research Register

**Research date:** 2026-12-06  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Branch:** `assistant-1-moadian-self-tsp`

## Outcome

The current official technical connection contract for Self-TSP has **not yet been verified from a retrievable primary source**. No endpoint, request/response field, challenge/JWT claim, signing/encryption algorithm, canonicalization, identifier rule, batch/rate limit, legal deadline, or invoice schema is currently approved as a basis for implementation.

The official portal `https://intamedia.ir/` was attempted. It could not be retrieved by the available web research path. Additional exact searches restricted to `intamedia.ir`, `tax.gov.ir`, and the taxpayer portal did not return a current official downloadable Self-TSP contract. This is a research-access limitation, not evidence that the official portal itself is unavailable.

## Primary sources and current status

| Primary source | Result |
|---|---|
| `https://intamedia.ir/` — official tax regulation / technical-document portal | Not retrievable in this research pass; current technical guide not captured |
| `https://tax.gov.ir/` — National Tax Administration portal | Targeted searches did not locate a current, directly downloadable Self-TSP connection guide |
| `https://tp.tax.gov.ir/` — taxpayer system | No current official public API schema or technical document was captured |
| Official invoice-issuance guideline / attachment | Current original file and its version/date not captured |

No official PDF has been downloaded and SHA-256 verified. Therefore there are no confirmed page references or official document hashes to record yet.

## Secondary leads — not approved as implementation authority

1. **Balenj, article dated 2026-11-28:** reports that the technical connection guide is version 1.6 (Shahrivar 1404) and describes a version-2 web service with challenge/JWT and certificate concepts. This is secondary reporting, not the official guide. Source: `https://balenj24.ir/گواهی-امضا-سامانه-مودیان/`.
2. **Taksatsp FAQ:** a tax-service-provider FAQ mentions a four-hour token validity period, the `GetServerInformation` method and a high-level symmetric-encryption / public-key wrapping sequence. It explicitly directs readers to the current official technical connection guide for exact details. It is not the protocol document and may be stale. Source: `https://taksatsp.ir/سوالات-متداول/`.
3. **Public example repository:** a third-party GitHub example README publishes an API base URL and refers to a version-2 guide as of 2025-05-25. This repository is neither an official source nor proof that the URL/version remains current. Source: `https://github.com/BaseMax/moadian-api-example`.
4. **Invoice guideline version lead:** a secondary Telegram post claims the invoice-issuance guideline reached version 7.9 in Tir 1405. The original official document was not captured. Lead only: `https://t.me/s/thdorsan2/6374`.

These sources have not been used to hardcode code, endpoints, claims, algorithm names, encryption parameters, invoice fields, tax values or statutory deadlines.

## Keep the two specifications separate

The following are distinct technical documents and must be captured separately:

- **Technical connection / data exchange guide:** transport, authentication, challenge/token flow, signing, encryption, server public-key retrieval, submission modes, responses and status inquiry.
- **Electronic invoice issuance guideline:** invoice schema and versions, mandatory fields, invoice patterns, item/service identifiers, correction/cancellation/return rules and tax-related validation.

A version claim about one document does not establish the version of the other.

## Confirmation matrix

| Topic | Status |
|---|---|
| Current official Self-TSP connection-guide version | Unverified |
| Official Sandbox / Production base URLs | Unverified |
| Endpoint paths and HTTP methods | Unverified |
| Challenge lifecycle and JWT header/claims/expiry | Unverified |
| Signature input, algorithm, digest and encoding | Unverified |
| Certificate chain, revocation and key requirements | Unverified |
| Payload encryption, key wrapping, IV/tag/padding and canonicalization | Unverified |
| Official invoice schema version and required fields | Unverified |
| Official unique tax invoice number algorithm | Unverified |
| Send modes and exact mode identifiers | Unverified |
| Response contract, tracking ID and status transitions | Unverified |
| Batch size, payload limits, rate limits and retry semantics | Unverified |
| Correction, void and return constraints | Unverified |
| Current statutory deadlines and exceptions | Unverified |
| Official periodic-export format / supported bulk retrieval | Unverified |

## Safe engineering decisions already made

- Direct sending and production mode remain disabled by default.
- Sandbox and Production URL settings are separate and empty; no base URL is hard-coded.
- The external credential interface signs by key reference and does not export private-key bytes.
- The default key provider is intentionally unavailable and fails closed.
- The app has not generated official JWTs, signed invoice payloads, created official encrypted envelopes or sent requests to the Tax Administration.
- The current Lenya sales snapshot is an internal format, not a confirmed official invoice payload. Its UUID is not represented as the official unique tax invoice number.
- No tax rate, deadline or statutory exception has been inferred from secondary publications.

## Required evidence before implementing a protocol adapter

For each official guide, API package or SDK, capture:

1. Official publishing organization and direct official download/distribution URL.
2. Exact title, document identifier, version and publication/update date.
3. File SHA-256.
4. Page/section references for each implemented endpoint, field, algorithm, size limit or rule.
5. Any supersession / version-replacement notice.
6. Official sample requests and responses, or official test vectors, where supplied.

Only after this evidence is captured should a versioned Self-TSP adapter be implemented. Unsupported or old protocol variants must remain isolated.

## NEXT ACTION

Obtain the current official technical connection guide and the current official invoice-issuance guideline separately from the organization's document portal or another official distribution channel. Verify title, version, date, URL and SHA-256, then map exact sections to versioned adapter contracts. Until that is done, continue only protocol-independent work and keep all external submission paths disabled.
