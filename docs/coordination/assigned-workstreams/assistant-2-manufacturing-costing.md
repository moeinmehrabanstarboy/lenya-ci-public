# Assistant 2 — Manufacturing Costing, WIP and Project Accounting

**Repository:** moeinmehrabanstarboy/lenya-ci-public  
**Branch:** assistant-2-manufacturing-costing  
**Base:** development@77be2108a658aa12c58c828d0fa9e76277bc105c  
**Owner:** Assistant 2

## Scope

1. Implement the adopted perpetual moving weighted-average inventory valuation policy per Tenant + Workspace + Warehouse + Product.
2. Complete opening valuation for legacy stock, cost snapshots, material issues, finished-goods receipts, returns and cost-carrying transfers.
3. Complete the order-level WIP subledger for actual material, labor, overhead and operation costs.
4. Bridge material issues, finished outputs, opening valuations and WIP variances/reversals into the general ledger through the established financial posting service. Do not create a parallel or unbalanced ledger.
5. Enforce atomicity, row locking, idempotency, append-only history, exact Tenant/Workspace/Branch scope and finance authorization.
6. Complete WIP reversal and approved scrap/variance handling. Do not invent abnormal-scrap thresholds or cross-currency FX rates.
7. Test competing receipts, issues, transfers, output allocations, duplicate requests and WIP posting using independent processes against MySQL 8.4.
8. Review production/project pages for correct totals, authorization, responsiveness and accessible RTL interactions.

## Policy and safety gates

- Follow docs/product/manufacturing/costing-policy.md. Moving weighted average is adopted.
- Cross-currency costing remains blocked until an approved FX source and conversion policy exist.
- Do not backfill unknown legacy cost as zero or infer cost from catalog price.
- Financial close must be blocked while unresolved WIP or unvalued issues remain, except for the explicit audited variance workflow.
- Preserve posted financial history; corrections use reversals/replacement entries.

## Boundaries

- Do not modify payroll/legal tax rules or payment/subscription lifecycle.
- Do not edit main or merge other workstreams.
- Coordinate shared ledger/permission changes; avoid changing unrelated modules or shared UI components.

## Required delivery

- Cost engine, migrations and UI projections complete.
- Balanced, traceable and idempotent general-ledger postings.
- Feature and concurrency tests covering rollback, retry, duplicate and competing transactions.
- Exact-SHA MySQL 8.4 full test and migration rollback/reapply evidence.
- Static analysis, formatter, TypeScript, frontend contracts and production build evidence.
- PR targeting development only; keep main unchanged.
