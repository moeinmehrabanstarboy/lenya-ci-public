# Organizational Procurement Domain — V1 Specification

## Purpose and evidence

This specification closes the known gap between Lenya's existing purchase-order foundation and an organization-wide, department-originated procurement workflow.

Verified existing Lenya capabilities:
- Workspace-scoped supplier/customer party directory.
- Purchase orders with multiple product lines and a draft status.
- Partial receipts with receipt headers, item snapshots and idempotency keys.
- Quantity over-receipt protection, inventory movement creation, weighted-average inventory cost snapshots and purchase returns.
- Existing stock balances, warehouse/branch scope, operational permissions and audit events.
- Existing financial budgets and ledger-backed actual expense calculations.

The existing purchase flow is not a departmental requisition or approval system. It currently allows a user with operations/store management access to create a draft purchase order directly. No dedicated request-originator, approval-step, quotation comparison or budget-commitment lifecycle was found in the inspected implementation.
- A commitment moves from `ordered` to `reconciled` only when the linked purchase order is fully received and every receipt has its supplier payable posted to the ledger. The reconciliation records the posted payable total and variance against the commitment.
- Reconciliation does not mean the supplier has been paid. Cash settlement remains the separate `financial_payable` payment lifecycle; reconciliation creates no journal, stock movement or payment.

## Design rules

1. Reuse the current operations_purchase_orders, operations_purchase_order_items, receipt, return, warehouse, product, stock and financial services. Do not fork the stock or ledger posting logic.
2. Every procurement record is scoped by tenant_id and workspace_id; branch and warehouse references must also resolve inside the same scope.
3. Requesters cannot approve their own requisition. A decision advances the relevant round-scoped approval step and appends a procurement event; previous rounds and their decisions are retained and never deleted.
4. Approval policy is Workspace-controlled and versioned. No universal monetary thresholds, department hierarchy or approver chain is hard-coded into a business pack.
5. Supplier price, quality and delivery scores remain separate evidence. No opaque weighted “best supplier” formula is assumed until Workspace scoring weights are explicitly configured.
6. Budget commitments must be distinct from ledger actuals. A commitment is not an expense and must never create a journal line by itself.
7. No cross-currency comparison is allowed without a stored, authorized exchange-rate snapshot. Requisition, selected quotation, commitment and downstream purchase order must use the same currency for V1.
8. No supplier rating or historical delivery metric may be inferred from incomplete or unrelated sales records.

## Intended V1 workflow

draft → submitted → awaiting_approval → approved → sourcing → awarded → converted

Terminal/exception states:
- rejected: a required approver declines, with a reason.
- returned: an approver requests correction; the requester may edit and resubmit, preserving the previous decision history.
- cancelled: the requester or authorized procurement manager cancels before conversion; any active commitment is released with an event.
- converted: a selected quotation is handed to the existing purchase-order service and the generated order ID/number are linked to the requisition.

### 1. Request creation

A requester records:
- Department/cost centre label and requester identity.
- Intended branch and receiving warehouse.
- Required-by date, purpose and justification.
- Currency and budget reference where a budget is required by the Workspace policy.
- One or more active inventory products, requested quantity and non-binding estimated unit cost.
- Idempotency key and request revision.

Server validation checks:
- Active Tenant and Workspace membership.
- Workspace profile supports the operations/inventory workflow.
- The selected branch, warehouse, product and units belong to the same Tenant and Workspace.
- Branch-scoped users can only use their active assigned branch/warehouses.
- The requester is not allowed to set approval status, approved quantity, approver identity or supplier award fields directly.

### 2. Submission and approvals

- Submission locks the requisition and snapshots the applicable approval-policy revision and approval round.
- V1 stores an ordered, unique list of eligible Workspace role keys in the versioned policy JSON and creates round-scoped approval-step rows. Threshold ranges and multi-vote quorum are not exposed in V1; the chain is sequential and one approval per step is required.
- Older policy versions and completed approval rounds are retained; resubmission after a return creates a new round rather than deleting the previous decisions.
- Approvals must be made by active Workspace members with the policy-required role and procurement.approve.
- The requester cannot vote on their own request.
- A reject or return requires a reason.
- The next step becomes actionable only after the preceding step is approved.
- A request becomes approved only after all required steps are approved.
- A change to quantity, item, warehouse, budget or estimated amount after submission returns the request to a new revision and requires re-submission. Historical decisions remain immutable.

### 3. Stock availability

- V1 records on-hand and reserved-quantity snapshots for each line at draft creation/revision and refreshes them again immediately before every submission or resubmission, at the request's selected warehouse. The timestamp is stored with the request line and the refresh is retained in the append-only procurement event history.
- Submission locks and revalidates the selected warehouse as active and requires its branch to match the branch snapshot on the requisition. Active, inventory-tracked products and their purchase-unit conversions are revalidated before the snapshot is refreshed.
- There is no separate manual refresh endpoint in V1. Existing on-hand and reserved quantities remain authoritative; the refreshed snapshot is advisory, never reserves stock and never reduces balances.
- The stock check is advisory at request time; it does not reserve stock or reduce balances.
- A request must not be silently reduced or auto-fulfilled from stock.
- The requester may split or amend a request following a documented shortage, subject to the same approval process.

### 4. Supplier quotation and evaluation

- Authorized procurement staff record one or more supplier quotations against an approved requisition.
- Each quotation references an active supplier party in the same Workspace, a unique supplier quote reference, validity date, delivery lead time, currency and notes.
- Every quotation line must match a requested product and requested quantity; missing, additional or duplicate lines are rejected.
- Quote currency must equal the requisition currency in V1.
- Price score, quality score and delivery score are stored separately with evidence/notes and evaluator identity.
- Quote comparison shows the line prices, total quoted amount, delivery estimate and separate evaluation criteria.
- Selection requires an authorized user and a recorded reason. A computed winner is not inferred until explicit Workspace scoring weights are configured.

### 5. Budget commitment

- A requisition may reference an active Workspace financial budget compatible with the requisition's currency, branch, category and required date.
- Submission reserves an estimated commitment, separate from ledger actuals.
- Available budget must be calculated as target budget minus ledger actual expenses, held/ordered commitments and reconciled actual payable amounts for the matching budget period/scope.
- Commitment lifecycle is held → ordered → reconciled, or held → released. Transitions retain actor, event and amount/currency snapshots. Reconciliation is allowed only after the linked PO is fully received and every receipt's supplier payable has a posted journal entry.
- A commitment is not posted to the ledger and must not be represented as an expense. Once every receipt payable has been posted, reconciliation records actual payable total and variance; it does not wait for cash payment and does not create another journal, stock movement or payment. The reconciled payable amount remains included in budget consumption and cannot fund a second commitment.
- Resubmission revalidates the amount and budget; cancellation/rejection releases a reserved commitment.
- On purchase-order conversion, the commitment becomes `ordered`. It remains outstanding through partial delivery and until all supplier payables generated by receipts are posted to the ledger, at which point it becomes `reconciled` with a recorded variance.
- Budget overrun/override behavior must be an explicit, permissioned policy. No silent override is allowed.

### 6. Handoff to existing purchase order

- Only an approved requisition with an awarded, unexpired quotation may be converted.
- The converter must have the existing store.manage or operations.manage capability as appropriate, in addition to procurement.manage.
- The service calls the existing SharedOperationsService::createPurchase within the same database transaction using the selected supplier, warehouse, currency and quote line prices.
- The new purchase order is linked to the requisition and quotation with immutable conversion metadata.
- Existing staged receipt, stock valuation, return and payables services remain the sole owners of those downstream operations.
- Retrying conversion with the same idempotency key returns the already-linked order; a conflicting payload is rejected.

## Proposed data model

All tables use tenant_id, workspace_id, timestamps and composite foreign keys to prevent cross-Workspace relationships.

- procurement_approval_policies: policy revision, active flag and Workspace-level configuration.
- procurement_approval_policies: immutable Workspace policy versions with an ordered JSON list of eligible roles and the budget-required flag. Monetary thresholds and vote quorum are not implemented in V1.
- procurement_requests: number, requester, department, branch, warehouse, budget, currency, dates, status, revision, approval round/policy version, estimated total, conversion references and optional idempotency key.
- procurement_request_items: product, requested quantity, estimate, unit, stock on-hand/reserved snapshot, stock-check timestamp and line note.
- procurement_approval_steps: round-scoped role snapshot, sequence, pending/approved/rejected/returned state and decision metadata; the procurement event stream preserves every decision.
- procurement_events: append-only submission, return, rejection, approval, amendment, stock-check, quote award, cancellation and conversion events.
- procurement_supplier_quotes: supplier, external reference, currency, validity, delivery estimate, totals and evaluation metadata.
- procurement_supplier_quote_items: product, quantity, unit, unit price and line total snapshot.
- procurement_budget_commitments: requisition, budget, amount/currency snapshot, held/ordered/released/reconciled state, linked purchase order, actual reconciled payable amount, variance, timestamp and actor.

Before creating migrations, confirm all existing unique keys and FK names from the exact branch migrations. Use restrictive deletion for procurement records; history is not deleted when users, suppliers, budgets or products become inactive.

## Permissions

- procurement.view: view requests and their approved sourcing/commitment status within assigned branch scope.
- procurement.request: create, edit own drafts, submit and request correction.
- procurement.approve: act on a policy step when the user's active Workspace role matches it.
- procurement.evaluate: enter/compare quotations and supplier evidence.
- procurement.manage: configure policy, award a quotation, cancel within policy and convert an approved requisition to a purchase order.

Pack contributions must be registered server-side for the relevant operations, inventory and store modules. UI visibility is not an authorization boundary.

## Acceptance matrix

- Tenant A cannot read or mutate Tenant B's requisition, approval, quote, commitment or linked purchase order.
- A branch-scoped requester cannot submit a request for another branch or a Workspace-wide warehouse.
- A request cannot be approved by its requester.
- Out-of-order approval steps, stale policy revisions and unauthorized approver roles are rejected.
- Draft edits carry the exact revision observed by the editor. The server locks the requisition and rejects a stale revision before changing the request or its items, preventing an older browser tab from overwriting a newer edit.
- Reusing a requisition creation idempotency key is rejected before duplicate draft creation. Exact retries of an already-recorded approval/rejection/return by the same actor in the same round are no-ops when both decision and reason match; conflicting replays are rejected. Quote-award retries are no-ops only for the already-selected quote and exact award reason, including after PO conversion; a different quote or reason is rejected. No client-supplied action idempotency key is exposed in V1. Duplicate supplier quote references are rejected by a Workspace-scoped unique constraint. Conversion uses a stable internal idempotency key and retry returns the already-linked purchase order.
- Any invalid item, budget or selected quote rolls back the complete transaction.
- Quotes with missing/extra products, mismatched quantities, expired validity or incompatible currencies cannot be awarded.
- Supplier selection records its actor, reason, comparison and immutable evaluation snapshot.
- Budget reservation accounts for ledger actual expenses and other active commitments, respects budget period/branch/category/currency and never writes a ledger line.
- Each submission/resubmission records the refreshed stock snapshot and submission-time warehouse validation; rejection/cancellation releases the budget commitment exactly once.
- Converted requisitions link one existing purchase order and do not duplicate receipt, stock or ledger entries.
- Existing purchase receipt/return, inventory costing and supplier payable test suites continue passing unchanged.
- MySQL 8.4 and SQLite migrations can be applied and rolled back safely.

## Decisions intentionally left configurable

No source inspected so far establishes a universal approval threshold, department hierarchy, supplier-score weighting, budget override threshold, or cross-currency conversion authority. V1 therefore uses an explicitly configured role sequence, separate score fields, same-currency quotes, and a manager-recorded award reason. Monetary approval thresholds, quorum rules, category-to-budget mappings and request consolidation remain future, policy-driven work rather than invented defaults.


## Receipt-line quality inspection and discrepancy tracking

A receipt line linked to a procurement-created purchase order may have one current inspection record and an immutable sequence of inspection/resolution events. Outcomes are accepted, accepted with discrepancy, or rejected for follow-up. Discrepancy types are bounded to quantity shortage, damage, quality, wrong item, documentation or other; recorded discrepancy quantity cannot exceed the received quantity.

Supplier follow-up moves forward through open, supplier contacted, return recorded, credit recorded or closed. A recorded return or credit requires an evidence reference. Inspection uses branch/Workspace authorization, optimistic revision and payload-bound idempotency; event changes/deletes are blocked by application and database controls.

**Accounting and stock boundary:** purchase receipt processing may already have posted stock and a supplier payable. Inspection records are post-receipt quality evidence only; they do not reverse stock or payable balances. A physical supplier return must use the existing purchase-return workflow, and a supplier credit must use an authorized financial credit document.


## Inspection lock after supplier follow-up begins

- When a discrepancy follow-up is in `supplier_contacted`, `return_recorded` or `credit_recorded`, the receipt inspection classification cannot be overwritten.
- The inspection may be revised while resolution is still `open`, or after the resolution is explicitly `closed`.
- Previous inspection and resolution events remain immutable and visible as audit history.


## Operational requisition register export — 2026-12-21

- Procurement read access includes a streamed CSV register of requisitions across the actor's authorized Workspace/branch scope. The query is bounded to 5,000 requests and branch-scoped members cannot export another branch's records.
- Fields are limited to request number/status, required-by date, branch and warehouse labels, line count, current approval-step counts, supplier quote count, presence of a selected quote/purchase order, budget commitment state, revision and record timestamps.
- The export excludes requester identity, department free text, purpose/justification, item notes, product pricing, quote values/supplier scoring, commitment amounts, reconciliation variance and all other monetary amounts.
- It is streamed as UTF-8 CSV with spreadsheet-formula neutralization, throttling, private/no-store caching and nosniff. Read authorization is the existing `procurement.view` boundary; it does not grant any mutation or financial permission.


## Receipt inspection register export — 2026-12-21

- A separate read-only CSV export lists receipt lines that have a recorded quality inspection, joined through the originating procurement request and purchase order, then scoped to the actor's authorized branches.
- The report contains request/order references, receipt date, branch/warehouse, product identity, received quantity, classification/discrepancy fields, resolution status, revision and timestamps.
- It deliberately excludes inspection reason, supplier follow-up note/reference, supplier or actor identity, unit price, line totals, payable amounts and budget/reconciliation values.
- The query and export are bounded at 5,000 rows, streamed with formula neutralization, throttled, private/no-store and nosniff. It remains informational only and never creates a stock return, supplier credit or ledger action.
