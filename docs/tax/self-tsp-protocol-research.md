# Self-TSP Protocol Research Register

**Research date:** 2026-12-07  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Branch:** `assistant-1-moadian-self-tsp`

## User-supplied historical connection guide

The project owner supplied the 70-page PDF:

- Title: `دستورالعمل فنی نحوه اتصال به سامانه مؤدیان`
- Document identifier: `RC_TICS.IS_V1.1`
- Printed publication date: Mehr 1401
- File: `سند-دستورالعمل-فنی-نحوه-اتصال-به-سامانه-مودیان.pdf`
- SHA-256 of the supplied file: `412432e8a1c1bd4a28238fb73d646d77a11bed34ca8ec38c16f93fe61ba0644e`
- Provenance: supplied by the project owner in this conversation; a current official distribution URL or supersession statement was not included.

This is materially useful as a **historical, versioned protocol specification**. It is not evidence that v1.1 is still the current production contract.

### Sections mapped from the supplied guide

| Area | Guide pages | Implementation status |
|---|---:|---|
| Self-TSP/TSP modes and fiscal-memory onboarding | 8-9 | Fiscal-memory configuration and credential lifecycle exist; portal onboarding remains an operator step |
| Token and signing requirements | 9-14 | Versioned canonicalizer and signer contract added; external key provider remains unavailable by default |
| Invoice payload encryption | 14-15 | Versioned AES-256-GCM / XOR / RSA-OAEP-SHA256 envelope implementation added with generated per-payload key and IV |
| API routes and request envelope | 16-20 | Versioned endpoint registry and HTTP client added; direct transmission remains disabled by default |
| Async invoice queue and receipt identifiers | 19-22 | Packet envelope and enqueue method added; durable outbox dispatch/receipt persistence still needs integration |
| Invoice Header/body/payments fields and patterns | 22-26 | Historical field inventory reviewed; complete schema mapping is not implemented because the guide points to a separate issuance guideline |
| Sync methods and status inquiry | 27-32 | HTTP operation transport exists; response-state persistence, polling scheduler, and reconciliation are not complete |
| Error models | 33-38 | Historical error inventory reviewed; typed error catalog and durable error reconciliation remain outstanding |
| Java/.NET examples for canonicalization and crypto | 39-55 | Used as a reference to implement PHP equivalents; parity tests are being added |
| CURL submission and inquiry samples | 56-70 | Used as transport contract reference; no request is sent to live tax infrastructure by default |

### Historical transport facts represented by the v1.1 adapter

The v1.1 adapter is explicitly named `TaxMoadianV11*` and isolated under `app/Services/Tax/Protocol`:

- Base authority documented by the guide: `https://tp.tax.gov.ir/req`.
- Client type paths: `self-tsp` for direct taxpayer submissions, `tsp` for tax service providers.
- Async operations: `normal-enqueue`, `fast-enqueue`.
- Sync operations: `GET_TOKEN`, `GET_FISCAL_INFORMATION`, `INQUIRY_BY_UID`, `INQUIRY_BY_REFERENCE_NUMBER`, `INQUIRY_BY_TIME`, `INQUIRY_BY_TIME_RANGE`, `GET_SERVER_INFORMATION`, `GET_SERVICE_STUFF_LIST`, `GET_ECONOMIC_CODE_INFORMATION`.
- Request headers: `Authorization` when required, `requestTraceId`, and `timestamp`.
- Request signature: normalized Header + Body, excluding the signature field itself.
- Invoice signature described in the guide: RSA PKCS#1 v1.5 with SHA-256.
- Payload envelope described in the guide: AES-256-GCM with a 128-bit tag, XOR of 256-bit payload blocks using the symmetric key, and RSA-OAEP-SHA256 wrapping of that key using the Tax Administration public key.
- Invoice packet version shown: `INVOICE.V01`; asynchronous packet UID and server reference number serve different tracking purposes.
- The guide states that async acceptance means queued receipt, not final tax acceptance; later inquiry is required.

The adapter is an implementation of the historical document only. It must not be used for a newer protocol without a separately verified versioned adapter and official test vectors.

## Current official protocol verification remains open

The current official technical connection contract for Self-TSP has **not yet been verified from a retrievable primary source**. This research limitation is not evidence that the official portal is unavailable.

| Primary source | Result |
|---|---|
| `https://intamedia.ir/` — official document portal | Could not be retrieved in the prior research pass |
| `https://tax.gov.ir/` — National Tax Administration | No current official connection guide captured |
| `https://tp.tax.gov.ir/` — taxpayer system | No current public API schema or version notice captured |

No official notice confirming that `RC_TICS.IS_V1.1` remains current or has been superseded was supplied. The PDF has not been independently downloaded from an official URL.

## Keep the two specifications separate

These are distinct documents and must be captured separately:

1. **Technical connection / data exchange guide:** transport, authentication, token/challenge flow, signing, encryption, server public-key retrieval, submission modes, responses and status inquiry.
2. **Electronic invoice issuance guideline:** schema and versions, mandatory fields, invoice patterns, item/service identifiers, correction/cancellation/return rules, tax calculations and validation.

The supplied connection guide explicitly refers to a separate issuance guideline (`RC_IITP.IS_V03`) for invoice details. That reference is historical and does not prove that the linked version is current.

A web search also surfaced a secondary Telegram repost claiming an electronic invoice issuance guideline `RC_IITP.IS_V7.9` dated Tir 1405. The post is not an official publication source, and the PDF's authenticity, complete contents and current status have not been independently verified. It is therefore recorded only as a research lead and has not been used as an implementation contract. Source post: `https://t.me/thdorsan2/6391`.


## Additional issuance-guideline research lead (not a primary-source verification)

A public copy surfaced during the 2026-12-07 research pass:

- Identifier shown in the document: `RC_IITP.IS_V7.5`
- Printed date: Shahrivar 1404
- Length shown by the host: 112 pages
- Host: Scribd, uploaded by a third-party account; this is not the Tax Administration's official document portal.
- URL: https://www.scribd.com/document/929355536/دستورالعمل-صورتحساب-الکترونیکی-شهریور-1404
- The document itself labels the organization as the Iranian National Tax Administration and lists revisions relative to V7.4. Its authenticity, completeness and current-in-force status were not independently confirmed from a primary source.

The surfaced text indicates materially newer invoice-issuance content than the historical RC_TICS.IS_V1.1 field inventory, including:
- changes to invoice patterns and field placement tables;
- changes to correction-invoice rules;
- new or expanded invoice fields such as net weight, Rial/foreign-currency values, transport fields, sender/receiver identifiers, and payment details;
- dedicated validation tables for invoice fields and patterns.

A separate secondary publication points to a later V7.9 issuance guideline dated Tir 1405, but its original official PDF and full contents have not been verified. This means V7.5 must not be called the latest version.

**Implementation consequence:** the current `TaxMoadianV11InvoiceSchemaNormalizer` remains explicitly limited to the old connection-guide field inventory. It is not a V7.5/V7.9 issuance validator, must not be treated as a complete invoice mapper, and must not be used to enable production submission. Keep the outbound feature disabled until the current official issuance guideline and official connection contract are obtained and versioned separately.

## Remaining confirmation matrix

| Topic | Status |
|---|---|
| Current official Self-TSP connection-guide version | Unverified |
| Official Sandbox / Production base URLs | Historical authority is documented; current environment separation/addresses unverified |
| Current endpoint paths and HTTP methods | Historical v1.1 adapter implemented; current version unverified |
| Current token challenge/JWT claims/expiry | Historical token operation exists; current claims/expiry not approved |
| Current signature input, algorithm, digest and encoding | Historical v1.1 implementation added; official current vectors required |
| Current certificate chain, revocation and key requirements | Key-provider abstraction exists; production HSM/KMS integration and certificate policy remain open |
| Current encryption, key wrapping, IV/tag/padding and canonicalization | Historical v1.1 implementation added; official current vectors required |
| Current invoice schema and mandatory fields | Separate current issuance guideline missing |
| Official unique tax invoice number algorithm | Not implemented / unverified |
| Submission modes, batch size, payload limits and rate limits | Historical enqueue paths documented; current limits unverified |
| Response contract and state transitions | Historical response guide reviewed; durable parser/state machine incomplete |
| Correction, void and return constraints | Separate issuance guideline and official rules required |
| Current periodic tax-record import/export format | Unverified |
| Production credential provider and real sandbox certification | Not configured |

## Safe engineering decisions

- `TAX_SELF_TSP_ENABLED` remains false by default.
- Production URL is empty by default; no live endpoint is enabled.
- Default external key provider is intentionally unavailable and fails closed.
- Private-key bytes are not accepted in application forms or persisted in the database.
- No network call should be made unless the feature flag, environment, allowlisted host and key provider checks pass.
- The internal Lenya sales snapshot is not represented as a legally complete official invoice payload.
- No tax rate, deadline, invoice identifier algorithm or legal exception has been inferred from secondary publications.
- No test run should contact the Tax Administration; HTTP tests must use fakes.

## Required evidence before enabling a production adapter

For each current official guide, API package or SDK, capture:

1. Official publishing organization and direct download/distribution URL.
2. Exact title, document identifier, version and publication/update date.
3. SHA-256 file digest.
4. Page/section references for each implemented endpoint, field, algorithm, size limit or rule.
5. Official supersession/version-replacement notice.
6. Official sample requests/responses and cryptographic test vectors.
7. Test/sandbox credentials and a written acceptance result for the adapter.

Until these are supplied and validated, keep the historical adapter isolated and direct sending disabled.
