# Remaining work

1. Finish route-by-route permission verification and verify each currently published plan's live Entitlement/Quota values against the release database. The subscription guide now explains dynamic quotas and the Owner-only change/downgrade lifecycle without hard-coding values that may change.
2. Complete the customer CRM experience guide only after verifying whether activity timeline, follow-ups, segmentation and customer-level history are exposed in this release; do not infer them from the party directory.
3. Add approved screenshots and diagrams after visual QA, with customer information removed and no secrets in captured content.
4. Verify field schemas and required columns for each remaining Import/Export adapter against its live UI and role/branch restrictions; the core file-size, row/column, XLSX, download-expiry and retention limits are now documented.
5. Review reporting, payables/receivables, cheque and bank-reconciliation flows with authorized business roles in a live workspace. Store operations, personal finance and workspace loyalty guides now include verified end-to-end task procedures; their role-specific live UI review remains.
6. Finish latest-head CI checks: SQLite suite, MySQL 8.4 suite, TypeScript, formatter, frontend contracts, production build and Docs browser accessibility run.
7. Run a complete broken-link scan and confirm all TOC, previous/next, related-article and query-URL behavior.
8. Review public-route throttling, Markdown link handling and the public/private content boundary.
9. Complete owner-side local WAMP smoke testing; the remote GitHub session cannot claim it was performed.
10. Keep the feature branch independent until the repository owner explicitly authorizes integration.
