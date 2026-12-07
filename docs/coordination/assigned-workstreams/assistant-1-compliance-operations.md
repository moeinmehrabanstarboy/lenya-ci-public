# Assistant 1 — Compliance, Payroll, Tax and Operations

**Repository:** moeinmehrabanstarboy/lenya-ci-public  
**Branch:** assistant-1-compliance-operations  
**Base:** development@77be2108a658aa12c58c828d0fa9e76277bc105c  
**Owner:** Assistant 1

## Scope

1. Complete payroll, insurance and tax rule infrastructure. Do not invent or hardcode statutory rates, exemptions, leave, overtime or proration rules. Require current authoritative official sources and explicit owner approval before activating rules for production.
2. Complete Tax Administration integration behind a versioned provider adapter. Verify the current official technical contract, schema, signing/certificate requirements and authorized sandbox before implementing a live adapter. Until verified, keep the provider unconfigured and do not claim delivery, acceptance or polling.
3. Review and harden authentication, Tenant isolation, access-control boundaries and sensitive-data handling within the payroll/tax/operations scope. Record findings with reproducible tests.
4. Prepare and validate backup/restore procedures, retention boundaries and recovery runbooks. Use sanitized test data; never expose or commit credentials, production data or secrets. Destructive restore tests must target disposable databases only.
5. Review queue workers, retry/recovery behavior, scheduler definitions, failed-job handling and deployment runbooks. Document required process supervision and health checks.
6. Review browser responsiveness, keyboard navigation, accessibility and RTL flows for payroll and tax pages.

## Boundaries

- Do not modify manufacturing costing/WIP logic or payment/subscription lifecycle; coordinate any shared API or permission changes before touching shared files.
- Do not edit main or merge other workstreams.
- Do not represent an internal source review as an independent penetration test or external security certification.
- Do not perform destructive operations against production data.

## Required delivery

- Implementation and migration changes limited to this workstream.
- Tests for positive, negative, authorization, privacy, lifecycle and retry cases.
- Exact-SHA SQLite/MySQL 8.4 migration and test evidence where applicable.
- Current official tax/legal references and a list of unresolved legal/provider gates.
- Backup/restore rehearsal report, worker/scheduler runbook and security findings.
- Frontend contract, TypeScript, lint/format and production build evidence for touched UI.
- PR targeting development only; keep main unchanged.


## Current owner-priority override — non-Moadian phase

The owner has explicitly requested that Moadian Self-TSP implementation be deferred until all other Assistant 1 responsibilities are completed. During this phase, do not implement or enable Moadian direct API transport, credentials, signing, or dispatch. Keep any existing taxpayer snapshots/outbox in their current internal-only state with provider dispatch disabled.

The active scope for this continuation is:
1. Payroll contracts, periods, calculations, time-entry workflow, statutory rule-source controls, salary tax and social-insurance rule infrastructure.
2. Cheques, cheque books, status transitions, settlement/reversal, reminders, maturity-calendar and due-date behavior.
3. Bank CSV import, deduplication, reconciliation (single, allocated, and cheque matches), cash-flow forecasting, and audit history.
4. Security and tenant/workspace/branch isolation for payroll, finance, sensitive reports, exports, downloads and operations.
5. Queue/scheduler/recovery, backup/restore runbooks, frontend usability, RTL/accessibility and final automated validation.

This owner-priority override supersedes item 2 in the Scope section above for the active phase only. It does not authorize deleting Moadian code or historical branches. Once the non-Moadian scope is complete, the owner/coordinator will separately assign the Moadian phase.

All pre-existing branch boundaries remain in force. Final comprehensive testing is intentionally deferred until implementation freeze; narrowly scoped exploratory tests must not be reported as a final test pass.
