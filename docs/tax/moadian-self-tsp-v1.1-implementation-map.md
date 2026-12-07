# RC_TICS.IS_V1.1 Self-TSP adapter map

This map links Lenya components to the owner-supplied historical technical connection guide (Mehr 1401). It does not certify that the v1.1 guide remains current.

| Component | Purpose | Guide reference |
|---|---|---|
| `TaxMoadianV11Canonicalizer` | Flatten, sort and delimiter-encode Header/Body and invoice JSON | Pages 10-11, 39-50 |
| `TaxMoadianV11RequestSigner` | External-key signing contract using SHA256withRSA | Pages 10-14, 50-51 |
| `TaxMoadianV11PayloadEncryptor` | Historical XOR + AES-256-GCM envelope and RSA-OAEP-SHA256 key wrapping | Pages 14-15, 52-55 |
| `TaxMoadianV11ServerInformationParser` | Validate server time and select the RSA public key marked for encryption | Pages 15, 67 |
| `TaxMoadianV11EndpointRegistry` | Strict route allowlist for Self-TSP/TSP sync/async operations | Pages 16-18 |
| `TaxMoadianV11TokenResponseParser` / `TaxMoadianV11TokenManager` | Parse token response expiry; encrypted cache scoped by tenant, workspace, fiscal memory, user, key and environment | Pages 9, 30, 59-60 |
| `TaxMoadianV11InvoicePacketBuilder` | `INVOICE.V01` packet assembly | Pages 19-26 |
| `TaxMoadianV11InvoiceSchemaNormalizer` | Whitelist the documented header/body/payment fields, emit missing parameters as JSON `null`, validate scalar, numeric and integer values plus the documented enum values | Pages 22-26 |
| `TaxMoadianV11Client` | Signed HTTP sync and async transport | Pages 17-21, 56-70 |
| `TaxMoadianV11AsyncResponseParser` / `TaxMoadianV11InquiryResponseParser` | Validate enqueue receipt and final inquiry response envelopes | Pages 26-32, 66 |
| `RecordTaxInvoiceSubmissionReceipt` / `RecordTaxInvoiceSubmissionInquiry` | Tenant-scoped Outbox transitions, idempotent persistence and append-only history | Pages 19-22, 26-32; application design |
| `AssignTaxInvoiceSubmissionFiscalMemory` / `TaxInvoiceOutboxFiscalAssignment` | Bind one pending internal snapshot to a verified same-profile fiscal memory and active certificate/key version; verify HSM/KMS key match, enforce tenant/branch scope and preserve an immutable assignment | Application security design; append-only database constraints |
| `TaxCredentialKeyProvider` | HSM/KMS abstraction; private-key bytes never exported | Security model; application design |
| Database immutability triggers | Lock fiscal-memory identity and credential key/certificate material after registration; credential status may still transition | Security hardening; MySQL and SQLite |

## Deliberate non-coverage

The connection document is not the full invoice-issuance contract. The following still require the current official issuance guideline and official test vectors:

- full invoice patterns and their conditional mandatory fields;
- current commodity/service identifiers, unit codes and rates;
- exact decimal precision and rounding rules;
- current buyer/seller field constraints;
- official tax invoice number generation;
- amendment, cancellation and return constraints;
- status transition taxonomy and durable polling/reconciliation schedule;
- current payload, batch, rate and deadline limits.

Direct network submission remains feature-flagged off. Even when `TAX_SELF_TSP_ENABLED=true`, the client fails closed unless `TAX_SELF_TSP_PROTOCOL_APPROVED=true`; production additionally requires `TAX_SELF_TSP_PRODUCTION_APPROVED=true`. All approval flags default to false. Direct network submission remains feature-flagged off. The default HSM/KMS provider is unavailable until an approved vendor integration is configured. A successful local unit test or queued request must never be shown as an officially accepted tax invoice.
