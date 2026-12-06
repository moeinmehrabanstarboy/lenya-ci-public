# Manufacturing Costing Policy Decision

Status: Adopted; core posting implementation in progress (2026-12-06)
Scope: one business Workspace, its warehouses, and manufacturing production orders.

## 1. Inventory valuation

Use **perpetual moving weighted-average cost**, independently for each Tenant + Workspace + Warehouse + Product.

For every valued receipt:

- New quantity = old on-hand quantity + received quantity.
- New inventory value = old inventory value + receipt quantity × receipt unit cost.
- New average unit cost = new inventory value ÷ new quantity.
- Round monetary values to four decimal places using the application's decimal-safe arithmetic; do not use binary floating-point arithmetic for ledger amounts.

For every issue, consumption, sale, return or transfer, use the average cost immediately before that movement. Transfers carry the source warehouse's current average cost to the destination; they do not create a gain or loss. Reservations do not change quantity or value.

Purchase receipt unit cost is the immutable unit-cost snapshot on the purchase-order line, in the purchase order currency. A receipt whose currency differs from the Workspace functional currency is rejected until an approved conversion-rate workflow is available. Do not silently mix currencies.

Legacy on-hand stock without a reliable cost basis is **unvalued**. Do not backfill it with zero and do not infer a cost from current catalog prices. It requires a finance-authorized opening valuation of the existing on-hand quantity before it can contribute to posted manufacturing cost. The current workflow records an immutable zero-quantity valuation movement with the approved unit cost, currency, actor and reason; it does not change physical quantity. Negative stock is prohibited.

## 2. Manufacturing WIP

Use an order-level WIP subledger, denominated in the Workspace functional currency.

WIP debits:
- Actual material issues, valued at the source warehouse moving weighted-average cost.
- Actual labor, overhead and operation costs only when the related finance-managed expense transaction is posted and linked to the production order. Planned rates and time logs alone do not create WIP value.

WIP credits:
- Finished-good receipts, using the order's accumulated actual WIP cost allocated over accepted good output quantity.
- Explicit, audited reversals for cancelled/incorrect issue or cost transactions.

At each partial output, allocate the WIP balance immediately before the output proportionally across the remaining planned good quantity, then transfer the allocated amount to finished-goods inventory at its calculated unit cost. Keep residual cost in WIP until later output. Do not capitalize planned BOM cost or unposted time/cost estimates.

Scrap is tracked separately. Normal scrap remains part of the production cost of good output unless a separately approved accounting policy assigns abnormal scrap to an expense account. This implementation must not invent an abnormal-scrap threshold.

When an order is completed, it cannot be marked financially closed while it has a non-zero WIP balance, unresolved unvalued material issues, or unposted actual cost allocations. Any remaining variance requires an explicit finance action with a reason and audit trail.

## 3. Accounting and audit controls

- Cost movements are append-only and idempotent.
- Every WIP debit/credit references its source material issue, ledger entry, production output or reversal.
- Inventory valuation and WIP writes lock the relevant stock balance and production order inside the same MySQL transaction.
- Direct warehouse and branch-transit transfers carry the source moving-average cost; sales returns restore the original sale issue cost.
- Opening valuation requires `finance.manage`, a positive existing physical balance, a reason, and the Workspace functional currency.
- Branch authorization is checked against the exact warehouse/order branch; workspace-wide resources require workspace-level authority.
- Tenant and Workspace IDs are included in every lookup and relationship.
- No cross-currency averaging is permitted.
- Historical movements are not rewritten when a policy changes. A policy change requires a new effective period and an audited opening valuation.

## 4. Rollout gate

The policy decision is fixed to moving weighted average. Posting remains disabled for legacy balances until opening valuation is completed and exact-SHA MySQL 8.4 concurrency tests pass. Local WAMP/browser smoke tests remain an owner-side verification because the developer environment cannot access the owner's local WAMP instance.


## 5. Implementation boundary

Implemented on the Assistant 2 feature branch:
- Stock-balance average unit cost and valuation currency, plus immutable movement cost snapshots.
- Moving weighted-average recalculation on valued purchase receipts and explicitly valued inbound adjustments.
- Finance-authorized opening valuation for legacy physical stock without changing its quantity.
- Costed material issues and finished-goods receipts; order-level append-only WIP debit/credit entries.
- Posted labor, overhead and operation expense transactions are capitalized into WIP; planned rates and time logs alone are not.
- Partial output allocation, weighted-average cost carry through direct/branch transfers, and original-cost restoration on sales returns.
- Production-order completion rejects non-zero WIP while planned output remains. After the full planned good output is recorded, finance-managed users may close a residual WIP balance as an audited variance with a required reason; cancellation remains blocked while WIP is non-zero.
- Finance-authorized users can inspect WIP debit/credit totals and immutable entries on the production-order detail page; other roles receive no WIP amounts or entries.
- Approved conversion costs must be posted before the final planned output so they can be allocated to remaining good units.

Not yet implemented:
- Approved FX conversion for cross-currency receipts/costs (those operations are blocked rather than guessed).
- WIP reversal workflow and automated abnormal-scrap accounting.
- General-ledger journal reclassification for material issues, finished outputs, opening valuations and WIP variances. The current WIP ledger is an immutable order-level subledger; it is not yet a full general-ledger posting bridge.
- Full local WAMP/browser smoke testing and exact-SHA MySQL 8.4 validation of this new implementation.
