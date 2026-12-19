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

## Design rules

1. Reuse the current operations_purchase_orders, operations_purchase_order_items, receipt, return, warehouse, product, stock and financial services. Do not fork the stock or ledger posting logic.
2. Every procurement record is scoped by tenant_id and workspace_id; branch and warehouse references must also resolve inside the same scope.
3. Requesters cannot approve their own requisition. Every approval decision is an append-only event, not an update to historical decision data.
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

- Submission locks the requisition and snapshots the applicable approval-policy revision.
- Policy resolution creates ordered approval steps. Each step records its required role/permission and sequence; it cannot be altered after submission.
- Approvals must be made by active Workspace members with the policy-required role and procurement.approve.
- The requester cannot vote on their own request.
- A reject or return requires a reason.
- The next step becomes actionable only after the preceding step is approved.
- A request becomes approved only after all required steps are approved.
- A change to quantity, item, warehouse, budget or estimated amount after submission returns the request to a new revision and requires re-submission. Historical decisions remain immutable.

### 3. Stock availability

- The workflow records a stock-check snapshot for each line at a selected warehouse.
- Existing on-hand and reserved quantities remain authoritative.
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
- Available budget must be calculated as target budget minus ledger actual expenses and other active commitments for the matching budget period/scope.
- Commitments are append-only state transitions with amount snapshots and actor/reason metadata.
- A commitment is not posted to the ledger. It must not be represented as an expense.
- Resubmission revalidates the amount and budget; cancellation/rejection releases a reserved commitment.
- On purchase-order conversion, the commitment is linked to the generated order and remains visible as an outstanding commitment until the PO/payable workflow explicitly reconciles it.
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
- procurement_approval_policy_steps: sequence, threshold range, required approver role/permission and required votes.
- procurement_requisitions: number, requester, department, branch, warehouse, budget, currency, dates, status, revision, estimated total, policy revision, conversion references and idempotency key.
- procurement_requisition_items: product, requested/approved quantity, estimate, unit and line note.
- procurement_approval_steps: frozen step snapshot, approver requirement, pending/approved/rejected state and decision reference.
- procurement_events: append-only submission, return, rejection, approval, amendment, stock-check, quote award, cancellation and conversion events.
- procurement_supplier_quotes: supplier, external reference, currency, validity, delivery estimate, totals and evaluation metadata.
- procurement_supplier_quote_items: product, quantity, unit, unit price and line total snapshot.
- procurement_budget_commitments: requisition, budget, amount/currency snapshot, held/ordered/released/reconciled state and optional purchase-order reference.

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
- Duplicate submission, vote, quote and conversion idempotency keys do not create duplicate state or duplicate purchase orders.
- Any invalid item, budget or selected quote rolls back the complete transaction.
- Quotes with missing/extra products, mismatched quantities, expired validity or incompatible currencies cannot be awarded.
- Supplier selection records its actor, reason, comparison and immutable evaluation snapshot.
- Budget reservation accounts for ledger actual expenses and other active commitments, respects budget period/branch/category/currency and never writes a ledger line.
- Rejection/cancellation releases the reservation exactly once.
- Converted requisitions link one existing purchase order and do not duplicate receipt, stock or ledger entries.
- Existing purchase receipt/return, inventory costing and supplier payable test suites continue passing unchanged.
- MySQL 8.4 and SQLite migrations can be applied and rolled back safely.

## Decisions intentionally left configurable

No source inspected so far establishes a universal approval threshold, department hierarchy, required approver chain, supplier-score weighting, budget override threshold, or cross-currency conversion authority. Those values must be confirmed from an actual Workspace policy or detailed product manual before they can be activated. The first implementation should therefore support versioned policy configuration rather than inventing jurisdiction- or organization-specific defaults.
