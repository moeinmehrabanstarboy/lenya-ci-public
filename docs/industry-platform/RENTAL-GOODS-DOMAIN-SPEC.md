# Rental Goods V1 — Domain Specification

## 1. Purpose and scope

This specification documents the implemented Lenya Rental Goods V1 workflow on the mission branch. It defines the current server contract, data boundaries, authorization rules, lifecycle, ledger effects and acceptance tests.

This is a Lenya product requirement implementation. The inspected Holoostore product page exposes a software-level selector and separately grouped options, but does not document a complete reservation/contract/deposit/return state machine. Therefore this specification does **not** claim full Holoo rental-product parity or infer the vendor's exact accounting policy.

## 2. Bounded V1 capabilities

V1 includes:
- Branch-scoped rentable-asset register and revision-aware asset edits/status changes.
- Future-dated reservations with same-asset overlap prevention and price/deposit snapshots.
- Booking cancellation and controlled handover into a rental contract.
- Contract return, rent calculation, late-day fee, damage charge and deposit application.
- Ledger-backed deposit receipt, return settlement, outstanding-balance receipts and deposit refunds.
- Immutable event history and idempotent retry handling.
- Branch-scoped workspace read models and summary metrics.

V1 does not include:
- Full contract document/PDF generation, digital signatures, customer portal or external booking channel.
- A calendar UI with drag-and-drop rescheduling or cross-branch asset movement.
- Maintenance work orders, inspection checklists, repair-cost capitalization, insurance or fixed-asset depreciation.
- Automatic external gateway collection, bank settlement reconciliation or vendor APIs.
- Vendor edition/kit entitlement parity without the complete official product-level matrix.

## 3. Aggregate model and lifecycle

### 3.1 Rental asset

A rentable asset belongs to one tenant, Workspace and active branch. The current record contains asset code, name, category, optional serial, location and notes; daily rate, per-day late fee, security-deposit amount and currency; condition, lifecycle status and optimistic revision.

Allowed status values:
- `available`: eligible to be reserved and handed over.
- `rented`: an active contract currently holds the asset.
- `maintenance`: not available for a new handover.
- `retired`: terminal for the V1 operational lifecycle.

Asset edits require the revision displayed by the editor. A stale revision is rejected before the server replaces the current data. Status transitions use a unique idempotency key and append an immutable event. A reserved asset cannot be retired until the active booking is cancelled. On return, a good condition moves the asset to `available`; damaged or maintenance condition moves it to `maintenance`.

### 3.2 Booking

A booking is tenant/Workspace/branch scoped and refers to a rentable asset. It snapshots the asset's daily rate, daily late fee, security deposit and currency at booking time so later catalogue price edits do not rewrite an existing agreement.

Allowed status values:
- `confirmed`: occupies its date interval.
- `cancelled`: cancelled and no longer blocks availability.
- `converted`: handed over into the single linked contract.

Date rules:
- `start_date` cannot be earlier than the Organization-local current date.
- `expected_return_date` must be strictly after `start_date`.
- Booking intervals are treated as half-open: `[start_date, expected_return_date)`.
- A confirmed booking conflicts with any other confirmed booking or active contract for the same asset when the intervals overlap. This check is repeated against active contracts at reservation time, so an asset already handed over cannot receive an overlapping reservation.
- The asset row is locked inside the transaction before overlap checks and booking insertion. This serializes concurrent attempts for the same asset on databases that support row locks.
- An idempotency key is bound to the normalized payload hash. Same-key/same-payload retry returns the prior booking; same-key/different-payload is rejected.

A booking may be cancelled only while confirmed and not converted. Cancellation records an immutable event and increments revision.

### 3.3 Contract

Handover can occur only for a confirmed booking:
- The booking and asset are locked and reloaded within the current tenant/Workspace/branch.
- The asset must be available.
- Handover date must fall inside the booking interval.
- The deposit account is required when the snapshotted deposit is greater than zero.
- One booking can produce only one contract; a retry with the same idempotency payload returns the existing contract, while a mismatched retry is rejected.

Contract status:
- `active`: asset has been handed over and has not been returned.
- `returned`: return and settlement have been posted; balance/refund may still remain.

Contract rates, deposit, currency and customer identity are snapshots. Later asset or customer edits do not rewrite the contract.

### 3.4 Return and settlement

Return requires an active contract. The actual return date cannot be in the future or before the handover date. The return condition must be `good`, `damaged` or `maintenance`. A positive damage fee requires a non-empty reason.

The current V1 calculation is:
- Rental days = at least one day, otherwise the date difference between handover and actual return.
- Late days = positive day difference after the expected return date; otherwise zero.
- Rent = snapshotted daily rate × rental days, normalized through the Organization currency policy.
- Late fee = snapshotted daily late fee × late days, normalized through the Organization currency policy.
- Total charge = rent + late fee + damage fee.
- Deposit applied = the lesser of deposit received and total charge.
- Refundable deposit = deposit received − deposit applied.
- Outstanding balance = total charge − deposit applied.

Return is transactionally connected to the balanced ledger settlement and immutable event history. Retrying the same return operation is idempotent; a second distinct return is rejected.

The above calculation is the declared Lenya V1 contract. It is not presented as an externally verified vendor formula or a substitute for a customer-approved rental policy.

## 4. Authorization and isolation

Every service operation resolves the active tenant from `CurrentTenant`; caller-supplied tenant identifiers are not trusted.

The service enforces:
- Active business Workspace, not archived.
- Workspace profile supports the `rental` module.
- Active tenant membership and active Workspace membership.
- `rental.view` for reads and `rental.manage` for mutations. Built-in Workspace members have read-only Rental access; they can open the page but cannot create or change assets, bookings or contracts.
- Active branch belonging to the current tenant and Workspace.
- Canonical branch authorization; a branch viewer cannot perform mutations.
- Financial operations additionally require `finance.manage`, a current-Workspace active financial account, matching currency, and branch compatibility.

Route middleware independently enforces Workspace profile/module access and Workspace membership. Model IDs from a foreign Workspace are re-queried by tenant, Workspace and branch in the service before mutation. The HTTP regression test covers a foreign Workspace and a foreign asset ID.

Data tables use composite tenant/Workspace and branch foreign keys where applicable. Rental event rows are append-only by the database's declared unique revision/idempotency constraints and application write path.

## 5. Ledger contract

All money values pass through the Organization's currency precision/rounding policy. Cross-currency operation is rejected in V1.

The current chart-account mapping used by RentalFinancialService is:
- `1100`: accounts receivable.
- `2200`: rental deposit liability.
- `4200`: rental income.
- `4100`: penalty/damage income.

Journal effects:

| Event | Debit | Credit |
|---|---|---|
| Receive deposit | Selected cash/bank financial-account chart | Deposit liability (2200) |
| Return settlement | Deposit liability for the applied deposit; receivable for the outstanding amount | Rental income (4200); penalty/damage income (4100) |
| Receive outstanding balance | Selected cash/bank financial-account chart | Accounts receivable (1100) |
| Refund unused deposit | Deposit liability (2200) | Selected cash/bank financial-account chart |

All journal entries use the canonical journal posting service and an idempotency key. Existing journal posting authorization, Workspace/tenant checks, active account validation, currency validation and branch checks remain authoritative.

Refunds cannot exceed the remaining refundable deposit. Balance receipts cannot exceed the outstanding amount; attempted overpayment is rejected before journal posting. Refunds cannot exceed the remaining refundable deposit; attempted over-refund is rejected before posting. Neither the budget commitment nor the fixed-asset register is used as a shortcut to rental cash/ledger posting.

## 6. Read model and reports

The Rental workspace page intentionally bounds visible lists:
- Assets: up to 200 rows.
- Bookings: up to 100 rows.
- Contracts: up to 100 rows.

Headline summary metrics are **not** calculated from those truncated collections. They query the full tenant/Workspace/branch scope for total assets, available assets, confirmed bookings, active contracts and overdue contracts. Outstanding balances are streamed from the full branch scope and accumulated using Lenya's decimal helper.

The regression fixture seeds 201 assets, 101 confirmed bookings and 101 overdue active contracts. Expected visible counts remain 200/100/100, while the full summary reports 201 assets, 201 available assets, 101 bookings, 101 active contracts, 101 overdue contracts and 505.0000 outstanding balance.

A separate full operational reporting/export screen is not part of V1 and must not be implied by the summary counters. V1 does provide scoped CSV exports for contracts, utilization and maintenance/inspection records.

## 7. Event and idempotency contract

Rental mutations record tenant, Workspace, branch, aggregate type/ID, revision, event type, status transition, actor, timestamp and bounded payload. Unique tenant/Workspace/idempotency and aggregate revision constraints protect against duplicate history rows.

Idempotency keys are required for booking creation, booking cancellation, asset transitions, handover, return, deposit refund and balance receipt. Reuse for an incompatible payload is rejected. A same-key retry must return the original result, while a changed handover note, settlement amount or payment/refund amount with the same key is rejected. Idempotent retries must not duplicate journals, payments, refunds or event history.

## 8. Feature acceptance matrix

| Acceptance condition | Current test evidence |
|---|---|
| Owner opens Rental page, registers asset and safely retries booking creation | `test_owner_can_open_rental_page_register_asset_and_replay_booking_without_double_reserving` |
| Same asset cannot be double-booked against another booking or active contract; idempotency mismatch is rejected | Included in the booking lifecycle test above |
| Summary counters are complete beyond bounded page lists | `test_rental_summary_counts_full_scope_beyond_bounded_page_lists` |
| Reserved asset cannot be retired until booking is cancelled | `test_asset_cannot_be_retired_until_its_booking_is_cancelled` |
| Branch-scoped manager cannot cross branch read/write boundary | `test_branch_scoped_manager_cannot_read_or_manage_another_branch` |
| HTTP route enforces Workspace membership and foreign tenant/record isolation | `test_rental_routes_enforce_workspace_and_record_tenant_scope` |
| Plan-quota read-only state hides Rental and finance mutation controls, withholds financial accounts and rejects server-side asset creation | `test_read_only_quota_hides_rental_and_finance_mutation_controls` |
| Handover, return charges, partial receipt and balanced journal entries; replaying handover/return/payment does not duplicate journals or events | `test_handover_return_and_balance_receipt_post_balanced_ledger_entries` |
| Deposit refund is bounded, idempotent and ledger-backed | `test_unused_deposit_is_refunded_once_and_refund_is_ledger_backed` |

These eight methods are authored in `tests/Feature/Rental/WorkspaceRentalWorkflowTest.php`. The five original lifecycle/security methods (asset/booking, retirement, branch isolation, handover/return/payment and deposit refund) were included in the full SQLite run on predecessor `dbfb5af4d4d997084023d7ba97ea7f22fff29814`. The full-scope summary test and route-level permission/IDOR test were added after that run. Additional active-contract-overlap, finance retry, same-key payload mismatch and overpayment/over-refund assertions were also added after that run. None of these post-baseline changes has an observed exact-head CI result.

## 9. Remaining V1+ work and acceptance gates

- Exact-head full SQLite/PHPUnit and static quality, frontend contract and production build.
- Exact-head MySQL 8.4 migrations, full Laravel suite and rollback/reapply; especially reservation overlap, return/payment/refund idempotency under contention.
- Exact-head Composer/npm dependency security audit.
- Owner WAMP/browser checks for RTL, responsive states, keyboard/focus, accessibility, upload/error feedback and all workflow validation states.
- Customer-facing booking/calendar and externally enforceable electronic signature or legal contract templates remain open pending approved identity, consent, legal and payment requirements. Contract print view, contract CSV export, utilization CSV export, maintenance/inspection register, maintenance CSV export and branch-scoped asset transfer are implemented. Full operational dashboards and advanced rental analytics remain beyond the current V1 CSV/read-model scope.
- Complete official product-level software-level/kit eligibility and help/manual review. Do not equate Lenya V1 with full vendor parity.


## 10. Maintenance and inspection register — V1

The Rental workspace includes a branch-scoped maintenance/inspection register for rentable assets:
- Planned inspection, preventive service and repair records with bounded title, priority, date range, before/after condition, external reference and notes.
- Scheduled → in-progress → completed, with cancellation allowed before completion. Completed and cancelled records are terminal and cannot be edited.
- Asset, branch, Workspace and tenant ownership are checked at the service boundary; records use optimistic revisions and payload-bound idempotency.
- Mutations append immutable `rental_events` history with the asset reference. The same asset row is locked during booking and maintenance mutations so a confirmed booking cannot be created inside a scheduled/in-progress maintenance window.
- Starting work moves an available asset to maintenance; completing work records its after-condition and restores availability only when the asset was available before maintenance and the resulting condition is good/fair. Damaged or still-maintenance assets remain unavailable. A manually-maintained asset is not automatically reactivated.
- A bounded read model reports scheduled, in-progress, currently due and recently completed maintenance across the full branch scope.
- This module records operational history only. It does not create maintenance costs, invoices, journal entries or third-party service integrations.

Acceptance coverage: create/replay/mismatched-idempotency rejection, overlapping reservation denial, versioned edit, status lifecycle, protection against manual early reactivation, terminal record protection and the Inertia read model. Exact-head CI and owner WAMP/browser acceptance remain required.


## 11. Financial and customer-data permission boundary — 2026-12-21

- Rates, late fees, deposits, contract totals and outstanding balances are included in the Rental read model only when the Workspace role grants `finance.view` or `finance.manage`.
- Customer names/phone details, operational free-text notes and maintenance external references are returned only when the role has `rental.manage`; view-only users receive a generic customer label and null private fields.
- Financial writes require `finance.manage` at the service boundary: priced asset creation, financial asset-term changes, booking snapshots, handover, contract return/settlement, deposit refunds and outstanding-balance receipts.
- Operational asset-field edits without price changes, booking cancellation and maintenance/inspection remain governed by `rental.manage`.
- UI gates mirror the server authorization, while the domain service and response serializers remain authoritative.


## Cross-branch asset transfer

- An asset may be transferred only from the branch selected in the request to another active branch within the same tenant and Workspace.
- The actor must pass the standard `rental.manage` write gate and have non-viewer access to both source and destination branches.
- Only assets with `status=available` and `asset_condition=good` can transfer. Any confirmed booking, active contract, or scheduled/in-progress maintenance prevents transfer.
- The operation validates the current asset revision and uses the Rental idempotency/event system. It changes the asset's `branch_id` and revision and appends a source-branch event.
- Transfer does not change bookings, contracts, payments, stock, purchase records or ledger balances.


## 12. Overdue contract report — 2026-12-21

- Adds a read-only, branch-scoped export for active contracts whose expected return date is earlier than the organization's current local date.
- The report uses the existing tenant/Workspace/branch context and asset join, sorts by expected return date and contract reference, and rejects exports above 25,000 rows.
- The projection contains contract reference, asset code/name, start date, expected return date, days overdue as of the organization-local report date, status and revision only. It does not select or serialize customer name/contact, free-text notes, deposit/rent/balance values or other financial fields.
- CSV output is streamed with UTF-8 BOM, spreadsheet-formula neutralization, private/no-store caching and nosniff. Route is throttled. It does not trigger notices, penalties, payments, write-offs or ledger postings.
- This completes the V1 overdue-contract report alongside the contract, utilization/asset-availability and maintenance exports. Rich dashboards remain open pending approved role-scoped metrics and privacy boundaries. Public self-service booking and legal electronic signature remain gated by approved identity, consent, legal, payment and retention contracts.
- Regression coverage is authored for two-branch isolation, private customer/financial data exclusion, bounded export and response headers; tests remain deferred to the final validation phase.

## 13. Upcoming return report — 2026-12-21

- The Rental dashboard counts active contracts whose expected return date falls from the organization-local current date through the next seven calendar days, inclusive.
- A separate read-only report lists those active contracts and their asset code/name, contract number, start date, expected return date, days until return, status and revision.
- The query is tenant/Workspace/branch scoped, joins the asset using the same branch key, sorts by expected return date and contract number, and rejects more than 25,000 rows.
- Customer names/contact, free-text notes, deposit/rent/late-fee/damage-fee/outstanding values and accounting references are not selected or exported.
- CSV is streamed, UTF-8 BOM encoded, formula-safe, private/no-store and nosniff. The report does not change contract status, add penalties, send notices or create payments/journals.
- The summary metric uses the same branch scope and organization timezone as the report. Regression coverage is authored but not run.
