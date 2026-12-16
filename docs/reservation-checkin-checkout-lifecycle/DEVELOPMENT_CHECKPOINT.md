# Checkpoint — David / Reservation, Check-in and Guest Lifecycle

**Updated:** 2026-12-16  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/reservation-checkin-checkout-lifecycle`  
**Base branch:** `development`  
**Verified base SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Initial feature SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**main SHA at kickoff:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`

## Governance
- All mission changes stay on `feature/reservation-checkin-checkout-lifecycle`.
- `development` and `main` remain untouched; no PR creation or merge is authorized by this assignment.
- Never force-push, reset, rebase or delete branches.
- Preserve all guest, reservation, folio, payment, refund, audit and ledger history.

## Verified repository architecture
- Canonical backend: `app/Services/Hospitality/HospitalityService.php`.
- Controller/routes: `app/Http/Controllers/Workspaces/HospitalityController.php`, `routes/hospitality.php`.
- Canonical UI: `resources/js/pages/verticals/hospitality/live/index.tsx`; reservations, check-in and folio pages are thin compatibility exports to this shared component.
- Existing migrations create rooms, rates, reservations, reservation events, stays, folios, folio items and housekeeping. Billing adds tax, deposit, folio payment and refund ledgers.
- Existing tests: `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php` and `HospitalityBillingWorkflowTest.php`.
- Existing features to preserve: Tenant/Workspace/Branch scoping, transactional updates, row locking, revision checks, idempotency keys, rate snapshots, double-entry journals, audit events, partial payments and stay extension updates to open accommodation folio item.

## Critical defects confirmed at kickoff
1. `checkOut()` marks the stay and reservation completed and moves the room to cleaning before checking the final folio balance.
2. `settleFolio()` explicitly rejects payment unless the stay is already completed, making settlement after check-out the current workflow.
3. The current schema has date-only arrival/departure fields; stay timestamps are present, but no configured hospitality check-in/check-out policy was identified.
4. There is no Hospitality expiry/due-for-checkout command or scheduled task in the current repository tree.
5. The stay row stores timestamps but does not directly store `checked_in_by` / `checked_out_by`; reservation events already contain actor IDs.

## Delivery plan
- [ ] Correct payment and recognition lifecycle so folio payments can be recorded before departure; check-out must reject any positive balance.
- [ ] Preserve double-entry accounting, deposit application/refunds, financial authorization and immutable payment history.
- [ ] Reconcile check-in/checkout state transitions, room operations and housekeeping in one transaction.
- [ ] Persist check-in/check-out actors and auditable extension before/after details.
- [ ] Add reliable timezone-aware scheduled state transitions for due-for-checkout and expired, but never auto-complete a real checkout.
- [ ] Support extension validation, overlap prevention, rate calculation from real rate records and exact folio deltas without duplicate charges.
- [ ] Align the single Hospitality React experience across reservation, check-in and folio modes, responsive and RTL.
- [ ] Add regression tests for all positive, negative, idempotent, authorization and concurrent scenarios.
- [ ] Run exact-head quality, PHP/Laravel SQLite and MySQL tests, migrations rollback/reapply where safe, formatter, TS/build and security checks.

## Work completed
- Branch created from the verified current `development` head.
- Mission registered in repository governance and root checkpoint.
- Architecture and the most important financial lifecycle defect identified.

## Current changed files
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- This workstream checkpoint.

## Migrations and tests
- No database migration has been created yet.
- No tests have been run yet. No pass is claimed.

## Exact resume point / next action
Read the exact current branch files for the full check-in, checkout, extension and payment methods plus the existing billing workflow test. Design a shared, transaction-safe folio-recognition helper and change the payment lifecycle first. Add focused regression tests proving partial payment keeps the stay active, full settlement permits check-out, and unpaid checkout is rejected without changing room/stay/reservation state. Re-run the exact tests before moving to scheduler and UI.
