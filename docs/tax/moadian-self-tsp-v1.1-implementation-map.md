# RC_TICS.IS_V1.1 Self-TSP adapter map

This map links Lenya components to the owner-supplied historical technical connection guide (Mehr 1401). It does not certify that the v1.1 guide remains current.

| Component | Purpose | Guide reference |
|---|---|---|
| \`TaxMoadianV11Canonicalizer\` | Flatten, sort and delimiter-encode Header/Body and invoice JSON | Pages 10-11, 39-50 |
| \`TaxMoadianV11RequestSigner\` | External-key signing contract using SHA256withRSA | Pages 10-14, 50-51 |
| \`TaxMoadianV11PayloadEncryptor\` | Historical XOR + AES-256-GCM envelope and RSA-OAEP-SHA256 key wrapping | Pages 14-15, 52-55 |
| \`TaxMoadianV11EndpointRegistry\` | Strict route allowlist for Self-TSP/TSP sync/async operations | Pages 16-18 |
| \`TaxMoadianV11InvoicePacketBuilder\` | \`INVOICE.V01\` packet assembly | Pages 19-26 |
| \`TaxMoadianV11Client\` | Signed HTTP sync and async transport | Pages 17-21, 56-70 |
| \`TaxCredentialKeyProvider\` | HSM/KMS abstraction; private-key bytes never exported | Security model; application design |
| \`TaxInvoiceOutbox\` | Durable source snapshot and idempotent source submission record | Application design; async guide flow |

## Deliberate non-coverage

The connection document is not the full invoice-issuance contract. The following still require the current official issuance guideline and official test vectors:

- full invoice patterns and their conditional mandatory fields;
- current commodity/service identifiers, unit codes and rates;
- exact decimal precision and rounding rules;
- current buyer/seller field constraints;
- official tax invoice number generation;
- amendment, cancellation and return workflows;
- status transition taxonomy and durable polling/reconciliation rules;
- current payload, batch, rate and deadline limits.

Direct network submission remains feature-flagged off. A successful local unit test or queued request must never be shown as an officially accepted tax invoice.
