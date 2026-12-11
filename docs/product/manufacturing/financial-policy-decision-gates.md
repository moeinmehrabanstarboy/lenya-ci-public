# Manufacturing FX and Abnormal Scrap — Owner Decision Gates

**Status:** Proposal only — not approved for production posting.  
**Applies to:** Manufacturing inventory valuation, WIP, production output and related shared-ledger postings.  
**Baseline policy:** `docs/product/manufacturing/costing-policy.md` (perpetual moving weighted average).

This document records technical options and their accounting effects. It deliberately does not choose an exchange-rate publisher, set an exchange rate, define an abnormal-scrap threshold, or select a general-ledger account. Those decisions require the owner's documented approval and, where appropriate, accounting/legal review.

## 1. Verified implementation boundary

The current manufacturing costing bridge:

- Uses decimal-safe arithmetic and immutable source snapshots.
- Requires the WIP entry currency to equal the Workspace functional currency before posting.
- Posts material issues, finished output, actual direct costs, approved WIP variances and eligible reversals through the shared financial journal service.
- Resolves inventory, WIP, variance and opening-balance accounts from active Workspace mappings; it does not create a parallel ledger.
- Keeps normal scrap within production cost under the adopted costing policy.
- Stores scrap quantity in WIP reversal snapshots so source-aware reversals can restore the historical allocation.
- Does not currently provide an approved FX-rate source or automatic abnormal-scrap accounting policy.

Consequently, a foreign-currency cost or an abnormal-scrap classification must remain blocked from financial posting until the applicable decision gates below are completed.

## 2. Foreign-currency conversion policy

### 2.1 Decisions required from the owner

| Decision | Options to evaluate | Required evidence / consequence |
|---|---|---|
| Functional currency | One fixed functional currency per Workspace; a controlled future-dated currency transition | Owner/accounting approval, effective date, opening-balance and historical-reporting plan. Existing movements must not be rewritten. |
| Rate authority | (A) an official published source selected for the applicable use; (B) a contracted/regulated rate provider; (C) an owner-authorized manual rate with independent review | Named source, legal/contractual authority for the intended transaction, source URL or document, retrieval/entry evidence, and reviewer. No source is selected by this implementation. |
| Rate type | Transaction/spot rate; another specifically authorized rate type for a defined transaction class | Written rule describing when the rate type applies. “Today's rate” is not a sufficient specification. |
| Recognition date | Goods/control receipt date; supplier-invoice recognition date; another explicitly defined event date | Accounting policy explaining which event creates the inventory cost and how invoice/receipt timing differences are reconciled. |
| Payable settlement difference | Recognize realized FX gain/loss at settlement; or use another accountant-approved treatment | Explicit treatment for original payable carrying value versus payment value, required accounts and reporting. |
| Open monetary balances | No periodic remeasurement; or approved period-end remeasurement with reversal/settlement rules | Frequency, valuation date, source/rate type, account mapping and treatment of subsequent settlement. |
| Precision and rounding | Source-currency transaction precision plus a separately specified internal costing precision and ledger rounding point | Approved precision per currency, four-decimal cost-allocation behavior, tie-breaking/rounding mode and residual treatment. |
| Approval control | Single finance approver; or maker/checker for manual rates and policy changes | Role/permission matrix and append-only approval history. |

### 2.2 Recommended technical design (pending approval)

1. Keep the Workspace functional currency explicit and stable. Changing it must be a separate audited, effective-dated migration/accounting event; never reinterpret old inventory or WIP rows.
2. Store the original amount and currency alongside the functional-currency amount. A converted value must reference an immutable rate snapshot, not a mutable “current rate”.
3. A rate snapshot should contain at least: source currency, target functional currency, quoted rate, quote direction (functional units per one source unit), rate type, effective timestamp/time zone, source identifier and reference, retrieval/entry timestamp, entered-by actor, approved-by actor, and payload hash.
4. Validate that the rate is positive, the currency pair and quote direction are explicit, and the snapshot is approved for the transaction's effective date. Missing, stale, ambiguous or unapproved rates must fail closed.
5. Convert inventory acquisition cost at the approved recognition event and preserve the original-currency source data. Moving weighted average must operate only on functional-currency values within the same Tenant + Workspace + Warehouse + Product scope.
6. Carry the already-converted functional-currency cost from warehouse to WIP and from WIP to finished goods. Do not reconvert the same historical cost at later production stages.
7. For foreign-currency supplier liabilities, preserve the original payable amount and the functional-currency carrying amount. At settlement, calculate the difference using the approved settlement evidence; do not silently add the difference to inventory. The owner/accountant must choose the realized FX treatment and active account mappings before posting.
8. Period-end remeasurement of open monetary balances is a separate policy from inventory costing. It must not be inferred from a new spot rate or applied retroactively to non-monetary inventory cost.
9. Use decimal-safe arithmetic only. Preserve at least four decimal places for approved internal cost allocation. The policy must separately define source-currency precision, posted-ledger precision, rounding mode and any residual treatment. Do not use binary floating-point or combine currencies in one weighted-average pool.
10. Every conversion and any later correction must be idempotent, transactional, auditable and linked to its source document and shared-ledger journal. Corrections create reversal/replacement history; they do not update historical rate snapshots or posted journals.

### 2.3 Accounting flow options and implications

**Option A — Receipt-date functional-cost model (recommended for evaluation).** Convert the inventory receipt using the approved rate for the approved recognition event. Store the original supplier amount and immutable rate snapshot. Inventory, material issues, WIP and finished goods carry functional-currency values. A later payable settlement difference is handled as an FX difference on the monetary payable, subject to approved account mappings. This keeps moving weighted average in one currency and avoids changing historical product cost when a later rate changes.

**Option B — Invoice-date cost model.** Recognize inventory cost using the approved supplier-invoice date rate, with explicit accrual/receipt clearing when goods arrive earlier. This can align cost with the supplier invoice but requires a documented receipt/invoice clearing workflow and treatment of uninvoiced receipts.

**Option C — Settlement-date inventory-cost model.** Defer final functional cost until supplier payment. This creates provisional inventory cost, affects WIP and output before final settlement, and requires re-costing downstream movements. It is not recommended unless the owner explicitly accepts this additional complexity and approves a complete downstream re-costing design.

No option is active. The current fail-closed currency check remains in force until the owner selects and approves the policy, source, account roles, effective date and test cases.

### 2.4 Required account and data gates

Before implementation can post FX events, the owner/accountant must approve the functional-currency treatment and the required active Workspace chart-account mappings. The mapping review must explicitly identify whether separate accounts are needed for realized gain, realized loss, unrealized gain, unrealized loss, rounding residuals, receipt/invoice clearing and any inventory-related adjustment. No account code or account classification is presumed by this document.

Required immutable records include the rate snapshot, conversion result, original source amount/currency, functional amount/currency, source document, actor/reviewer, effective date, rounding details and ledger-link idempotency key.

### 2.5 Release tests after approval

- Missing, inactive, wrong-pair, wrong-direction, stale and unapproved rates fail closed.
- The same approved snapshot replay does not duplicate a receipt, WIP entry or journal.
- A rate change does not change a historical receipt, moving-average layer, WIP entry or finished-goods receipt.
- Receipt-to-WIP-to-finished-goods cost remains equal in functional currency, subject only to the approved rounding policy.
- Supplier settlement differences reconcile to the original payable and approved FX accounts without silently changing inventory cost.
- Cross-currency weighted-average pools are impossible.
- Competing receipts and settlements are serialized and tested on MySQL 8.4.
- Migration rollback/reapply preserves immutable financial history and refuses destructive rollback where history exists.

## 3. Abnormal-scrap policy

### 3.1 Existing baseline and classification boundary

The adopted costing policy treats normal scrap as part of the production cost of accepted good output. Abnormal-scrap expense posting is not enabled. The existing BOM `allowed_scrap_percent` field must not automatically be interpreted as an approved accounting threshold: its operational meaning, denominator, effective date and approval authority must be explicitly confirmed before using it for financial classification.

A recorded scrap quantity is evidence of a production event, not by itself proof that the scrap is abnormal or that a financial expense may be posted.

### 3.2 Decisions required from the owner

| Decision | Options to evaluate | Required evidence / consequence |
|---|---|---|
| Threshold scope | BOM revision; product and operation; production route; or a controlled combination | Exact scope, effective dates, versioning and approval authority. |
| Threshold basis | Percentage of material issued; percentage of planned/accepted output; absolute quantity; or operation-specific yield | Explicit numerator, denominator, unit of measure and treatment of rework/by-products. |
| Classification | Automatic flag for review; or manual classification after quality/production review | Automatic flags must not create expense journals. Final classification requires an authorized actor and reason. |
| Abnormal cost basis | Material cost only; fully loaded actual cost; or attributable operation-level actual cost | Written rule defining treatment of actual labor, overhead and operation costs. Planned rates/time logs alone cannot create actual WIP. |
| Posting time | At scrap approval; at a controlled production milestone; or at order close | Required supporting documents, approval and reconciliation with remaining WIP. |
| Account treatment | A dedicated abnormal-scrap expense mapping; or another accountant-approved treatment | Active Workspace leaf-account mapping, normal balance, tax/reporting implications and reviewer. |
| Recovery/rework | Treat as a separate recoverable/by-product movement; or include in the scrap quantity with a defined net-cost rule | Physical inventory treatment and valuation evidence. No recovery value may be guessed. |

### 3.3 Recommended technical design (pending approval)

1. Preserve the current normal-scrap behavior until a versioned policy is approved.
2. Store scrap as an append-only event tied to Tenant, Workspace, Branch, production order, BOM revision, operation, product/material, unit, quantity, event time, actor and reason.
3. At the event, snapshot the applicable BOM/policy revision and the denominator used for any later threshold calculation. Never recompute historical classification from the latest BOM.
4. Distinguish:
   - **Normal scrap:** remains included in the applicable production cost of accepted good output under the adopted policy.
   - **Potential abnormal scrap:** a review state only; it must not post to the ledger.
   - **Approved abnormal scrap:** a separately approved accounting classification that can proceed only when the cost basis and active account mapping are complete.
5. Evaluate thresholds against a versioned, effective-dated policy with an explicit unit and denominator. Exactly-at-threshold, over-threshold, below-threshold, zero-output, partial-output and rework cases require defined expected outcomes before activation.
6. Prefer attributing actual material and actual conversion costs to the abnormal loss only where immutable source evidence supports the allocation. If actual cost cannot be traced, leave the event pending review; do not manufacture a cost from standard rates or estimates.
7. If material has already moved from inventory into WIP, any approved reclassification must debit the approved abnormal-scrap expense and credit WIP for the approved, source-supported amount, or use another explicitly approved balanced journal design. Do not create a second inventory issue for the same physical scrap.
8. Before posting, lock the production order, WIP source rows and relevant stock/source rows in one transaction. Enforce an idempotency key, exact balance, Tenant/Workspace/Branch scope and permission checks.
9. Preserve the original material issue, WIP rows and journal. Corrections use linked reversing/replacement records and append-only audit history.
10. Prevent financial close while potential/approved abnormal-scrap events or their WIP/accounting allocations remain unresolved.

### 3.4 Cost-treatment options and implications

**Option A — Material-only abnormal-scrap expense.** Reclassify only the moving-average material cost associated with approved abnormal scrap. Actual labor and overhead remain in WIP and are allocated to good output under a separately stated rule. This is simpler but may leave abnormal conversion costs absorbed by good output.

**Option B — Fully loaded abnormal-scrap expense (recommended for evaluation).** Reclassify the traceable actual material, labor, overhead and operation cost attributable to the abnormal loss. This gives a clearer separation between good output and abnormal loss but requires reliable source-level cost allocation and a complete reversal/reconciliation path.

**Option C — Operation-level attribution.** Assign the actual cost of the operation where abnormal loss occurred, using posted actual source transactions and immutable operation/output evidence. This may be more accurate where operation-level costing is reliable, but is unavailable for any cost that cannot be traced to that operation.

No option or threshold is active. Keep abnormal classification and its posting path fail-closed until written approval and chart-account mapping are recorded.

### 3.5 Release tests after approval

- A scrap event cannot be classified financially using an unapproved or superseded BOM/policy version.
- Below, at and above approved thresholds produce the explicitly approved outcome with decimal-safe calculations.
- Unit conversions, partial output, rework, by-products and zero accepted quantity do not create an inferred cost.
- Actual-cost-only rules reject planned labor/overhead and unposted time.
- A potential abnormal-scrap flag creates no ledger entry.
- Approved posting is balanced, uses the one shared ledger service and does not duplicate an inventory issue.
- Tenant/Workspace/Branch cross-scope access is denied.
- Concurrent review/post/retry cannot create duplicate expense journals or exceed source WIP.
- Reversal preserves original source, rate/cost snapshots and journal history.
- Financial close is blocked while scrap or WIP allocations remain unresolved.
- SQLite and MySQL 8.4 migration, rollback/reapply and concurrency tests pass on the same recorded SHA.

## 4. Owner approval record

The following must be completed before any dependent posting path is enabled:

| Gate | Owner decision | Approver | Effective date | Evidence/reference | Status |
|---|---|---|---|---|---|
| Workspace functional-currency policy | Pending | Pending | Pending | Pending | Blocked |
| FX-rate publisher and permitted rate types | Pending | Pending | Pending | Pending | Blocked |
| FX recognition/settlement/remeasurement treatment | Pending | Pending | Pending | Pending | Blocked |
| FX account mappings and rounding policy | Pending | Pending | Pending | Pending | Blocked |
| Normal/abnormal-scrap threshold, scope and denominator | Pending | Pending | Pending | Pending | Blocked |
| Abnormal-scrap cost basis and posting accounts | Pending | Pending | Pending | Pending | Blocked |

**Release rule:** no rate, threshold, account, legal treatment or financial posting behavior may be activated by inference. Until all relevant gates have an auditable approval record, conversion and abnormal-scrap accounting remain disabled.
