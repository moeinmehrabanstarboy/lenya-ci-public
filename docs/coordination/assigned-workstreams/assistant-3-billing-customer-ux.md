# Assistant 3 — Billing, Customer Data, Integrations and UX

**Repository:** moeinmehrabanstarboy/lenya-ci-public  
**Branch:** assistant-3-billing-customer-ux  
**Base:** development@77be2108a658aa12c58c828d0fa9e76277bc105c  
**Owner:** Assistant 3

## Scope

1. Complete Vandar and Stripe payment flows, provider reconciliation, verified callbacks/webhooks, refunds and failure recovery.
2. Complete subscription checkout and lifecycle: activation only from verified provider evidence, renewals, cancellation, resumption, expiration, plan changes and immutable audit/payment history.
3. Do not invent merchant details, tax policy, plan prices, currencies, recurring-debit consent or provider contract behavior. Keep production paths safely disabled until owner/provider/legal decisions and credentials are available.
4. Complete customer/supplier server-side filtering before pagination and finish party editing in the live frontend. Preserve Tenant/Workspace/Branch authorization and do not claim a filter unless the query actually applies it.
5. Complete large CSV/XLSX import/export validation: file and row limits, private storage, scoped downloads, worker leases/fencing, retries, cleanup, error reports and recovery of interrupted jobs.
6. Test API token scopes, webhook HMAC/timestamps/deduplication/retries, DNS/redirect protections, callback ordering and concurrent delivery.
7. Review browser interactions, responsive layouts, RTL, keyboard accessibility and screen-reader labels for billing, store, customer/supplier and integration pages.
8. Ensure active pages use real server data and clearly distinguish any remaining prototype-only legacy files.

## Boundaries

- Do not modify manufacturing WIP/costing or payroll/statutory tax calculation logic.
- Do not edit main or merge other workstreams.
- Coordinate shared financial ledger, permission catalog and shared components before changing them.
- Never commit live credentials, provider secrets, customer exports or production data.

## Required delivery

- Server-backed, tested payment and subscription lifecycle with fail-closed provider verification.
- Customer/supplier filters and edit flows with correct pagination and authorization.
- Large-file import/export and worker-recovery tests on SQLite and MySQL 8.4.
- Security and concurrency regression tests for provider callbacks, API and webhooks.
- Frontend contracts, TypeScript, lint/format, build and documented browser QA evidence.
- List external provider/owner gates that cannot be completed without credentials or contractual decisions.
- PR targeting development only; keep main unchanged.
