# RC_TICS.IS_V1.1 Self-TSP adapter map

This map links Lenya components to the owner-supplied historical technical connection guide (Mehr 1401). It does not certify that the v1.1 guide remains current.

| Component | Purpose | Guide reference |
|---|---|---|
| `TaxMoadianV11Canonicalizer` | Flatten JSON, preserve array order, wrap root arrays as `packets`, and sort flattened keys with ICU English `Collator` to match Java `Collator(Locale.ENGLISH)` | Pages 10-11, 39-50 |
| `TaxMoadianV11RequestSigner` | External-key signing contract using SHA256withRSA | Pages 10-14, 50-51 |
| `TaxMoadianV11PayloadEncryptor` | Historical XOR + AES-256-GCM envelope and RSA-OAEP-SHA256 key wrapping | Pages 14-15, 52-55 |
| `TaxMoadianV11ServerInformationParser` | Validate server time and select the RSA public key marked for encryption | Pages 15, 67 |
| `TaxMoadianV11EndpointRegistry` | Strict route allowlist for Self-TSP/TSP sync/async operations | Pages 16-18 |
| `TaxMoadianV11TokenResponseParser` / `TaxMoadianV11TokenManager` | Parse token response expiry; encrypted cache scoped by tenant, workspace, fiscal memory, user, key and environment | Pages 9, 30, 59-60 |
| `TaxMoadianV11InvoicePacketBuilder` | `INVOICE.V01` packet assembly | Pages 19-26 |
| `TaxMoadianV11InvoiceSchemaNormalizer` | Historical v1.1 connection-guide invoice field inventory; retained for backward compatibility only | Pages 22-26 |
| `TaxMoadianV11Client` | Signed HTTP sync and async transport | Pages 17-21, 56-70 |
| `TaxMoadianV11AsyncResponseParser` / `TaxMoadianV11InquiryResponseParser` | Validate enqueue receipt and final inquiry response envelopes | Pages 26-32, 66 |
| `RecordTaxInvoiceSubmissionReceipt` / `RecordTaxInvoiceSubmissionInquiry` | Tenant-scoped Outbox transitions, idempotent persistence and append-only history | Pages 19-22, 26-32; application design |
| `AssignTaxInvoiceSubmissionFiscalMemory` / `TaxInvoiceOutboxFiscalAssignment` | Bind one pending internal snapshot to a verified same-profile fiscal memory and active certificate/key version; verify HSM/KMS key match, enforce tenant/branch scope and preserve an immutable assignment | Application security design; append-only database constraints |
| `TaxCredentialKeyProvider` | HSM/KMS abstraction; private-key bytes never exported | Security model; application design |
| Database immutability triggers | Lock fiscal-memory identity and credential key/certificate material after registration; credential status may still transition | Security hardening; MySQL and SQLite |

## Independent invoice-issuance schema

The issuance schema is deliberately configured independently from the transport API:

- `TaxIitpV79InvoiceSchemaNormalizer` implements the V7.9 header/body/payment field inventory, lowercase `indati2m` and `tax17` names, 22-character hexadecimal invoice IDs, and 13-digit Unix-millisecond timestamps.
- `TAX_SELF_TSP_INVOICE_SCHEMA_VERSION` defaults to `RC_IITP.IS_V7.9`; `TAX_SELF_TSP_PROTOCOL_VERSION` remains the historical `RC_TICS.IS_V1.1` transport contract.
- The worker refuses an unsupported transport version, an unverified schema snapshot, an invoice-schema version mismatch, or a seller-TIN/profile mismatch. `header.taxid` is the invoice ID; `header.tins` is the seller's tax identifier.
- Lifecycle drafts use new child tax IDs and an `irtaxid` reference to the accepted parent. Void line items are copied from the encrypted parent snapshot; return quantity and immutable item/VAT identifiers are checked. The draft stays unapproved until a trusted server-side mapping pipeline approves the exact schema version.

The V7.9 field inventory is based on a third-party-hosted copy of the authority's `RC_IITP.IS_V7.9` guideline. This normalizer is not a complete legal invoice validator and does not replace official test vectors or an independently verified current transport contract.

## Historical guide examples covered by regression tests

- The page 11 mixed-case nested-key canonicalization example is asserted byte-for-byte as `v1#v4#v5#v2`.
- The page 14-15 encrypted invoice sample is decrypted using the documented 256-bit AES key/IV, AES-GCM 128-bit tag, and 256-bit XOR preprocessing; the decoded tax ID, timestamp, item ID/title and payment card number are asserted.
- The PHP `intl` extension is required for the ICU collation implementation. CI installs it explicitly; WAMP/CLI installations must enable `extension=intl`.

These are regression checks for the historical guide's worked examples only. They are not current protocol-version approval, RSA known-answer vectors, or Sandbox certification.

## Deliberate non-coverage

The connection document is not the full invoice-issuance contract. The following still require the current official issuance guideline and official test vectors:

- full invoice patterns and their conditional mandatory fields;
- current commodity/service identifiers, unit codes and rates;
- exact decimal precision and rounding rules;
- current buyer/seller field constraints;
- official tax invoice number generation;
- complete amendment, cancellation and return legal rules beyond the validated parent/child, item, VAT-rate, date and quantity invariants;
- status transition taxonomy and durable polling/reconciliation schedule;
- current payload, batch, rate and deadline limits.

Direct network submission remains feature-flagged off. Even when `TAX_SELF_TSP_ENABLED=true`, the client fails closed unless `TAX_SELF_TSP_PROTOCOL_APPROVED=true`; production additionally requires `TAX_SELF_TSP_PRODUCTION_APPROVED=true`. All approval flags default to false. The default HSM/KMS provider is unavailable until an approved vendor integration is configured. A successful local unit test or queued request must never be shown as an officially accepted tax invoice.
