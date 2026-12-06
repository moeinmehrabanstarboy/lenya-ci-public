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
