# Checkpoint — David / Guest Reservation to Checkout Lifecycle

**Updated:** 2026-12-16  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/reservation-checkin-checkout-lifecycle`  
**Base branch:** `development`  
**Base SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Last implementation commit before this checkpoint:** `e72533a5a350a2e0d5444a6c4ac9f4995a6616ba`  
**main SHA at last verification:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`

## Governance
- All mission changes stay on `feature/reservation-checkin-checkout-lifecycle`.
- `development` and `main` remain untouched; no PR creation or merge is authorized.
- Never force-push, reset, rebase or delete branches.
- Preserve guest, reservation, folio, payment, refund, audit and ledger history.

## Verified architecture
- Backend: `app/Services/Hospitality/HospitalityService.php`.
- Controller/routes: `app/Http/Controllers/Workspaces/HospitalityController.php`, `routes/hospitality.php`.
- Canonical React page: `resources/js/pages/verticals/hospitality/live/index.tsx`.
- Existing financial system: folio items/payments/refunds plus double-entry financial ledger.
- Existing tests: `HospitalityReservationWorkflowTest.php`, `HospitalityBillingWorkflowTest.php`.

## Implemented
- Added a reusable, transaction-aware folio recognition helper.
- Folio payments are now allowed before final checkout for an active stay.
- Final checkout requires a recognized, fully settled folio; unpaid checkout is rejected before stay/reservation/room state changes.
- Added reservation arrival/departure time columns, check-in/check-out actor columns, stay event history, extension audit history and checkout queue index in a new additive migration.
- Check-in validates its local reservation window using the organization's timezone and records the actor.
- Stay extension writes a before/after history record and actor; the existing accommodation snapshot and open folio are recalculated.
- Cancelled-reservation refunds no longer ask the user to type an amount. UI shows the full refundable balance read-only; only the financial account is selected.
- Refund API no longer validates or forwards a client amount. Server locks the reservation row and refunds the full stored `deposit_refundable_amount`. It sets the balance to zero atomically.
- Refund idempotency is based on actor, reservation, financial account, currency and the fixed full-balance policy, so a replay remains safe after the stored balance reaches zero.
- Billing test now sends a deliberately stale client amount to prove it is ignored, expects the complete refundable amount, verifies a second refund is blocked and checks page data.

## Changed files
- `app/Services/Hospitality/HospitalityService.php`
- `app/Http/Controllers/Workspaces/HospitalityController.php`
- `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- This checkpoint.

## Migration and test status
- The additive migration exists but has not yet been confirmed against SQLite/MySQL in CI.
- The modified Billing test has not yet returned a completed result.
- Previous CI runs for intermediate commits were cancelled by later pushes; do not count them as passes or failures.
- Last observed CI for `e72533a5a350a2e0d5444a6c4ac9f4995a6616ba`:
  - tests: run `49917582388` — pending
  - security audit: run `49917582286` — in progress
  - operations MySQL: run `49917582291` — in progress
- No test is currently claimed as passed.

## Remaining work
1. Verify complete tests and the migration on an exact branch HEAD; inspect real failure logs.
2. Implement timezone-aware scheduled transitions to `checkout_due` / `awaiting_settlement`; never auto-complete a real checkout.
3. Complete status badges, remaining-time UI, check-in/out actor display and extension history UI.
4. Re-check the deposit-applied folio balance and payment display before a payment can be entered; add regressions for fully and partially covered deposits.
5. Finish reservation/check-in extension entry points, overlap rules, permissions, idempotency and concurrent-operation tests.
6. Run formatter, PHP/Laravel tests, MySQL tests, frontend type/build and security audit.

## Exact resume instruction
First fetch the current branch head and read this checkpoint plus `docs/DEVELOPMENT_CHECKPOINT.md`. Fetch CI runs for the exact current HEAD, not for an earlier commit. Start with the first real failing job/log; do not repeat already completed changes. Keep all fixes and checkpoint updates on `feature/reservation-checkin-checkout-lifecycle`.
