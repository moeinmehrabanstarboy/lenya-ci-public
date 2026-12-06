# Manufacturing Costing Policy Decision

Status: Adopted for implementation on 2026-12-06
Scope: one business Workspace, its warehouses, and manufacturing production orders.

## 1. Inventory valuation

Use **perpetual moving weighted-average cost**, independently for each Tenant + Workspace + Warehouse + Product.

For every valued receipt:

- New quantity = old on-hand quantity + received quantity.
- New inventory value = old inventory value + receipt quantity × receipt unit cost.
- New average unit cost = new inventory value ÷ new quantity.
- Round monetary values to four decimal places using the application's decimal-safe arithmetic; do not use binary floating-point arithmetic for ledger amounts.

For every issue, consumption, sale, return or transfer, use the average cost immediately before that movement. Transfers carry the source warehouse's current average cost to the destination; they do not create a gain or loss. Reservations do not change quantity or value.

Purchase receipt unit cost is the immutable unit-cost snapshot on the purchase-order line, in the purchase order currency. A receipt whose currency differs from the Workspace functional currency must be converted using the existing approved currency/rate workflow before it can affect inventory value. Do not silently mix currencies.

Legacy on-hand stock without a reliable cost basis is **unvalued**. Do not backfill it with zero and do not infer a cost from current catalog prices. It requires a controlled opening valuation document before it can contribute to posted manufacturing cost. Negative stock is prohibited.

## 2. Manufacturing WIP

Use an order-level WIP subledger, denominated in the Workspace functional currency.

WIP debits:
- Actual material issues, valued at the source warehouse moving weighted-average cost.
- Actual labor and overhead only when the related approved financial transaction is posted and linked to the production order.

WIP credits:
- Finished-good receipts, using the order's accumulated actual WIP cost allocated over accepted good output quantity.
- Explicit, audited reversals for cancelled/incorrect issue or cost transactions.

At each partial output, calculate the cost per good unit from the WIP balance immediately before the output and transfer the proportional amount for that output quantity. Keep residual cost in WIP until later output or a controlled close/variance action. Do not capitalize planned BOM cost or unposted time/cost estimates.

Scrap is tracked separately. Normal scrap remains part of the production cost of good output unless a separately approved accounting policy assigns abnormal scrap to an expense account. This implementation must not invent an abnormal-scrap threshold.

When an order is completed, it cannot be marked financially closed while it has a non-zero WIP balance, unresolved unvalued material issues, or unposted actual cost allocations. Any remaining variance requires an explicit finance action with a reason and audit trail.

## 3. Accounting and audit controls

- Cost movements are append-only and idempotent.
- Every WIP debit/credit references its source material issue, ledger entry, production output or reversal.
- All writes lock the relevant stock balance and production-order WIP row inside the same MySQL transaction.
- Branch authorization is checked against the exact warehouse/order branch; workspace-wide resources require workspace-level authority.
- Tenant and Workspace IDs are included in every lookup and relationship.
- No cross-currency averaging is permitted.
- Historical movements are not rewritten when a policy changes. A policy change requires a new effective period and an audited opening valuation.

## 4. Rollout gate

The policy decision is fixed to moving weighted average. Posting remains disabled for legacy balances until opening valuation is completed and exact-SHA MySQL 8.4 concurrency tests pass. Local WAMP/browser smoke tests remain an owner-side verification because the developer environment cannot access the owner's local WAMP instance.
