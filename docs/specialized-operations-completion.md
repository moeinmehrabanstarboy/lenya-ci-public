# Specialized Operations Backend Completion

## PR 43 / PR 52 reconciliation

Neither source PR was merged directly. PR 43 is based on a substantially older development ancestor, so its unique changes were reviewed against the current schema and services before selective integration. PR 52 supplies the compatible gaming result implementation and related audit behavior; overlapping Gaming service/controller/test changes were resolved as one version on this branch.

- Purchase receipt cost and currency snapshots from PR 43 are retained as explicit shared-service writes and database-enforced immutable snapshots.
- PR 43's hospitality reservation fallback expressions were not copied: the current development baseline already includes the hospitality advance/tax billing migration and the actual reservation columns. Returning zero-valued fallbacks would hide a missing migration rather than solve it.
- Room types are workspace-scoped, not branch-scoped. The hospitality billing test query therefore does not filter room types by `branch_id`; room instances, reservations, rates and stays remain branch scoped.
- The additional focused workflow proposed by PR 43 was not duplicated because the base already has the full test workflow and a MySQL 8.4 migration/full-suite workflow. Their current checks are retained.
- React page changes from either PR remain outside this Backend branch and are owned by assistant four.

## Delivery boundary

This backend work is maintained on `assistant-3-specialized-backend` and targets `development`. Frontend React pages remain owned by assistant four. No change in this workstream targets `main`.

## Gaming centre

Gaming stations are logical resources managed in Lenya. Managers start and end PlayStation and billiard sessions from the panel; no connection to console or table hardware is required. Server timestamps and tariff snapshots remain authoritative for duration and billing. Sessions retain station, branch, tariff, reservation/waitlist links, payment history, and audit events.

Billiard and PlayStation sessions require distinct winner and loser names before completion. The result is inserted in the same transaction as the session completion and billing, scoped to tenant/workspace/branch/session, actor-attributed, timestamped, unique per session, audited, and protected against direct update/delete by database triggers. Other station types do not require a match result.

## Purchase receipt snapshots

Each accepted receipt item snapshots the purchase-order line unit cost and order currency. The service writes both values explicitly, while database insert triggers enforce the matching parent order and populate the snapshot for other supported write paths. Update triggers prevent later changes to the historical cost/currency. Existing receipt items are backfilled only when their receipt, order item, and parent order match and the order currency is a valid three-letter uppercase code. Invalid or orphaned legacy references are left null for reconciliation; no product-catalog price is substituted.

Receipt acceptance, stock movement, payable creation, idempotency, and order status changes remain in the existing shared operations transaction. Partial receipt and return quantities continue to use the purchase-order line and received quantities.

Supplier payable drafts and payable item unit prices are calculated from the receipt's immutable cost/currency snapshots, never from the live purchase-order line. If any snapshot is missing or receipt lines disagree on currency, payable creation fails closed and leaves the receipt available for reconciliation.

## Gaming branch reporting and finance visibility

The backend exposes a branch-scoped date-range report endpoint. It returns completed-session counts, total/average duration and match-result count. Financial totals are omitted for actors without `finance.view`. Gaming live-data responses similarly redact session charge amounts, bills, bill items and payment details unless the same permission is present.

## Gaming result corrections

Billiard and PlayStation result history is append-only. A manager with gaming-management permission can submit a correction with an expected revision, a reason and an idempotency key. The original result is never changed; each correction stores the previous and replacement participants, actor, timestamp and revision in a separate append-only table, and emits an Audit event. Stale revisions are rejected and exact retries do not duplicate correction rows.

## Restaurant

The current development baseline already provides branch-scoped menu/category/modifier, dining area/table, order-state, reservation, waitlist, kitchen queue, split-bill, partial-payment, settlement, and audit workflows. The kitchen refresh uses the persisted order state as source of truth. No unapproved tax rate or fiscal policy is introduced.

## Hospitality

The current development baseline already provides room types, rooms, rates, availability, reservations, date changes, cancellation, check-in/check-out, folios, deposits, settlements, housekeeping, maintenance-state support, and audit history. Date overlap, capacity, room status, tenant/workspace/branch scope, and optimistic revisions are enforced in backend services. External booking/channel-provider synchronization remains disabled until a provider contract and sandbox credentials are supplied.

## Shared operations and financial boundaries

Store, restaurant and hospitality share the existing inventory, purchase, sales, returns, POS, cash register, stock transfer, stocktake, party, catalog, and financial services. No parallel vertical-specific inventory or ledger is introduced. Accounting valuation policy, COGS method, tax rates, and legal invoice policy must remain explicitly configured and approved; no defaults are invented here.

## Frontend integration

The request/response and route contract is documented in `docs/contracts/specialized-operations-api.md`. Inertia pages must submit idempotency keys and current revisions, display only the authorization flags returned by the backend, and treat server amounts/timestamps as authoritative.
