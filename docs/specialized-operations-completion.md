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

Each accepted receipt item snapshots the purchase-order line unit cost and order currency. The service writes both values explicitly, while database insert triggers enforce the matching parent order and populate the snapshot for other supported write paths. Database triggers make receipt-item history immutable after insertion: receipt/order-item links, quantity, cost snapshot and currency cannot be changed. SQLite permits only the internal one-time snapshot population immediately after insert. Existing receipt items are backfilled only when their receipt, order item, and parent order match and the order currency is a valid three-letter uppercase code. Invalid or orphaned legacy references are left null for reconciliation; no product-catalog price is substituted.

Receipt acceptance, stock movement, payable creation, idempotency, and order status changes remain in the existing shared operations transaction. Partial receipt and return quantities continue to use the purchase-order line and received quantities.

Supplier payable drafts and payable item unit prices are calculated from the receipt's immutable cost/currency snapshots, never from the live purchase-order line. If any snapshot is missing or receipt lines disagree on currency, payable creation fails closed and leaves the receipt available for reconciliation.

## Gaming branch reporting and finance visibility

The backend exposes a branch-scoped date-range report endpoint. It returns completed-session counts, total/average duration and match-result count. Financial totals are omitted for actors without `finance.view`. Gaming live-data responses similarly redact session charge amounts, bills, bill items and payment details unless the same permission is present.

## Gaming result corrections

Billiard and PlayStation result history is append-only. A manager with gaming-management permission can submit a correction with an expected revision, a reason and an idempotency key. The original result is never changed; each correction stores the previous and replacement participants, actor, timestamp and revision in a separate append-only table, and emits an Audit event. `pageData` exposes `matchResultsEnabled` and `canCorrectMatchResults` so the frontend can gate result entry and correction against the installed schema and effective management permission. Stale revisions are rejected and exact retries do not duplicate correction rows.

## Restaurant

The current development baseline already provides branch-scoped menu/category/modifier, dining area/table, order-state, reservation, waitlist, kitchen queue, split-bill, partial-payment, settlement, and audit workflows. The kitchen refresh uses the persisted order state as source of truth. No unapproved tax rate or fiscal policy is introduced.

## Hospitality

The current development baseline already provides room types, rooms, rates, availability, reservations, date changes, cancellation, check-in/check-out, folios, deposits, settlements, housekeeping, maintenance-state support, and audit history. Date overlap, capacity, room status, tenant/workspace/branch scope, and optimistic revisions are enforced in backend services. External booking/channel-provider synchronization remains disabled until a provider contract and sandbox credentials are supplied.

## Store customer and supplier directory

Customer and supplier pages now filter the shared Workspace party directory on the server before pagination. Customer pages include `customer` and `both`; supplier pages include `supplier` and `both`. Party updates are available through a Workspace-authorized, tenant/workspace-scoped route, validate duplicate names and codes, preserve omitted optional contact fields, and emit an Audit event. Branch-scoped users continue to receive an empty Workspace-wide party directory and cannot update party records.

## Shared operations and financial boundaries

Store, restaurant and hospitality share the existing inventory, purchase, sales, returns, POS, cash register, stock transfer, stocktake, party, catalog, and financial services. No parallel vertical-specific inventory or ledger is introduced. Accounting valuation policy, COGS method, tax rates, and legal invoice policy must remain explicitly configured and approved; no defaults are invented here.

## Validation snapshot

- MySQL 8.4 migrations: passed.
- Complete Laravel suite on MySQL 8.4: **485 passed, 1 skipped, 3,424 assertions** (including customer/supplier filtering, party update authorization/audit and branch-directory privacy coverage).
- Static quality checks, including PHP formatting and dependency audit: passed; Composer reported zero known vulnerabilities.
- Frontend Contract suite on this Backend branch: **112 passed, 3 failed**. The remaining failures are in workspace member quota, POS price-list compatibility, and same-branch inventory transfer UX; they are owned by assistant four and have been handed off in PR #54 comments.

## Workspace permission isolation

Custom permission lookups in Gaming, Restaurant, Hospitality, Shared Operations and supplier payable workflows now include the active Workspace ID. A custom role defined in one Workspace cannot grant finance or operational permissions in another Workspace. Feature coverage verifies cross-workspace denial.

## Frontend integration

The request/response and route contract is documented in `docs/contracts/specialized-operations-api.md`. Inertia pages must submit idempotency keys and current revisions, display only the authorization flags returned by the backend, and treat server amounts/timestamps as authoritative.

## Purchase receipt parent-order integrity
- Receipt-item foreign keys prove tenant/workspace ownership but do not alone prove that the selected purchase-order line belongs to the purchase order referenced by the receipt.
- A dedicated MySQL/SQLite trigger now rejects direct inserts that mix a receipt from one purchase order with a line from another order in the same workspace. The migration fails closed if legacy mismatched rows are found, requiring reconciliation before the constraint is installed.
- The existing immutable update/delete triggers continue to protect accepted receipt history. Application-level receipt validation and idempotent service transactions remain the primary write path.

## SQLite receipt snapshot trigger compatibility
- SQLite populates the immutable receipt cost/currency snapshot through an `AFTER INSERT` trigger, which performs one internal row update. The immutable-history trigger must permit only this one-time transition from both snapshot fields NULL to values derived from the matching receipt/order item; every later update and every delete remains blocked.
- MySQL continues to populate the snapshot in its `BEFORE INSERT` trigger and retains unconditional update/delete immutability.
- The `tests` workflow now runs the purchase-receipt Feature tests against PHPUnit's in-memory SQLite database in addition to the complete MySQL 8.4 suite.

### SQLite snapshot no-op handling
- The first SQLite CI run exposed that the application writes the cost/currency snapshot explicitly on INSERT, while the SQLite AFTER INSERT trigger also writes the same values. The guarded immutability trigger must permit this exact no-op snapshot refresh, but only when all identity/quantity/timestamp columns are unchanged and both resulting snapshot values still match the receipt's own order line.
- A follow-up migration adds that narrowly scoped no-op allowance. It does not permit changing a stored cost, currency, quantity, receipt, or order-item link.

## Migration rollback verification
- CI now runs the last three purchase-receipt migrations through rollback and reapply on both SQLite and MySQL 8.4. This verifies the parent-order trigger and SQLite immutability trigger transitions in both directions.

## Final validation — 2026-12-04
- MySQL 8.4.13 full Laravel suite: 519 passed, 1 skipped, 3,745 assertions.
- SQLite purchase receipt integrity tests: 3 passed, 20 assertions.
- SQLite and MySQL rollback/reapply for the latest three receipt-snapshot migrations: passed.
- Frontend contract suite, static quality and Vite production build: passed.
- Dependency audit passed on the same production-code/dependency tree; later commits changed only tests, CI workflow coverage and documentation.

