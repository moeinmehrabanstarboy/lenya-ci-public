# Assistant 3 — Durable Progress and Recovery Log

This file is the hand-off source of truth. On every restart, inspect this file, the latest branch SHA, uncommitted changes if locally available, the latest PR, and its Actions runs before doing anything. Never reset unknown work.

## Repository and boundaries

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch only: `assistant-3-billing-customer-ux`
- Required assignment base: `946bb5ef847bef892fb3a0238d37ccf7376d7309`
- Base development SHA at assignment: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Main observed at assignment: `b76c84292493a9a5f5baa17396952be5247ae864`; do not change it.
- Never edit development or other workstream branches directly, delete branches, force-push, or merge the PR.
- Draft PR: [#68](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/68), base `development`.

## Last known Git checkpoint

- Application fix 1: `f891411b6f13b23112b134cd4063cb70ebb43182` — Stripe partial refund handling and regression tests.
- Syntax correction: `942e28d367dbfb76fa5bee6eb3fb6431e3ddb5c9` — correct PHP RuntimeException namespace.
- Subscription audit guard: `dff3aa1bc0d23068558d202f87a66f5ce1e23754` — database append-only triggers and regression test.
- Test namespace correction: `00a3b27b62a8dfb2b97120fc9e119768179495a5`.
- Current branch head before this update: `6001d060bbf39532f93879e4465fd01431e01a84`.
- Progress file is being updated in the next commit; use the actual branch HEAD after that commit as the newest checkpoint.
- No changes were made to main, development, or any other branch.

## Existing work that must not be duplicated

PR #63 had already been merged into development before this assignment, with plans/subscriptions/entitlements, Vandar and Stripe payment flows, recurring personal-finance rules, loyalty, SMS, API/Webhooks, Data Exchange, and shared customer/supplier integration work. Existing tests and documentation are present. Presence alone does not count as independently verified completion.

PR #63 reported passing CI at its merge baseline: Tests, Static Quality, OpenAPI lint, frontend contract tests/build, migration rollback/reapply, Operations MySQL 8.4 (568 passed, 1 skipped, 4,002 assertions), Security Audit and Payment Gateway. Open gates in that report: multi-process MySQL concurrency/crash recovery, real SMS provider selection/sandbox, owner WAMP/browser acceptance, and external penetration review.

## Completed by this assistant

1. Verified the assigned branch and base SHA; confirmed it is based on `development@77be210`.
2. Inspected PR #63, relevant payment/subscription contracts, Vandar and Stripe payment code, payment and subscription event models/migrations, cancellation and plan-change services, and existing tests.
3. Created this durable progress file.
4. Fixed Stripe `charge.refunded` behavior:
   - Validate PaymentIntent, original charge amount and currency against the immutable payment.
   - Treat `amount_refunded` as a cumulative amount.
   - Ignore zero, duplicate and stale/out-of-order refund totals.
   - Keep partial refunds non-final and append a provider-specific `PaymentEvent`.
   - Mark the payment fully refunded only when the cumulative amount equals the original amount and Stripe reports `refunded=true`.
   - Added tests for partial, full, replay, stale event and amount/currency mismatch.
5. Fixed a PHP namespace syntax error discovered by CI in the first attempt.
6. Found that `SubscriptionEvent` had only Eloquent-level update/delete guards. Added database triggers on MySQL and SQLite to prevent raw update/delete, and to prevent deleting a subscription that has event history. Added a regression test for raw-query tampering/deletion.

## Commits and changed files

- `f891411b6f13b23112b134cd4063cb70ebb43182`
  - `app/Http/Controllers/Payments/StripeWebhookController.php`
  - `tests/Feature/Payments/StripeWebhookTest.php`
- `942e28d367dbfb76fa5bee6eb3fb6431e3ddb5c9`
  - `app/Http/Controllers/Payments/StripeWebhookController.php`
- `dff3aa1bc0d23068558d202f87a66f5ce1e23754`
  - `database/migrations/2026_12_06_120000_enforce_subscription_event_append_only.php`
  - `tests/Feature/Subscriptions/SubscriptionLifecycleTest.php`
- `00a3b27b62a8dfb2b97120fc9e119768179495a5`
  - `tests/Feature/Subscriptions/SubscriptionLifecycleTest.php`
- The PR also includes the assignment scope document already present at branch creation and this progress log.

## CI history and validation

- Initial PR #68 head `a2bd02f5948ecd8c4e6146710be64ffb75852837`: Tests and Security Audit failed during Composer/Laravel package discovery before test execution. Exact failure was a double-backslash PHP namespace in the new Stripe handler. This was corrected in `942e28d`; do not report the first CI run as a passing test.
- Intermediate Actions runs on `942e28d` were cancelled when the branch advanced.
- Runs on `dff3aa1` were superseded by the namespace correction commit.
- Latest observed Actions runs on `00a3b27b62a8dfb2b97120fc9e119768179495a5`:
  - Tests: `47699562237`
  - Security Audit: `47699562328`
  - Payment Gateway: `47699562235`
  - Operations MySQL: `47699562216`
  - All were in progress at last inspection. Recheck their current status and logs; the progress-log commit itself may supersede them and start another run.
- This assistant has not run PHP/PHPUnit locally. Do not claim tests pass until the latest head's actual workflow results are inspected.
- CI runs from the original merged PR #63 are historical baseline evidence only, not validation of these changes.

## Technical audit notes and open work

### Payments and subscriptions
- Existing Vandar and Stripe adapters, checkout, refunds, webhook signature/timestamp verification, provider event deduplication and reconciliation paths exist.
- Stripe partial refund defect fixed as described above; still needs latest-head CI validation.
- Subscription lifecycle code writes to the subscriptions table in some provider webhook paths via direct query-builder updates. Review these paths for complete `SubscriptionEvent` and audit-event coverage; Eloquent model guards do not protect query-builder updates.
- The legacy `docs/product/subscriptions/backend-contract.md` still says payment/checkout/webhook/renewal are out of scope, contradicting current implementation. Reconcile documentation after code audit.
- Check provider-side event ordering, retry/reconciliation, refund pending/failure paths and fail-closed production configuration.
- Production payment activation remains blocked on owner's explicit provider/merchant/jurisdiction/currency/price/tax/refund/trial decisions and authorized sandbox credentials.

### Recurring personal finance
- Real backend service and controller exist; workflow test confirms reminder-only behavior, revisions, pause/resume, review and no ledger posting.
- Service uses date-only recurrence with timezone and Carbon no-overflow monthly/yearly calculation. Still inspect month-end, DST/date boundary, duplicate occurrence and concurrent review tests.
- Automatic ledger posting/payment remains disabled until owner approval.

### Loyalty
- Loyalty service, append-only points ledger, membership row locks, idempotency, redemption, partial-return reversal and expiry lot processing exist.
- Existing workflow tests cover idempotent earn, partial returns, redemption restoration and expiry. Still inspect all ledger DB triggers, simultaneous redemption/expiry races, campaign audience filters, return clawbacks and large import/export behavior.
- Preserve ledger append-only; do not rewrite balances without compensating ledger entries.

### SMS
- Provider contract and HTTP adapter exist. HTTP adapter enforces HTTPS, exact allowlisted host, no redirects, public IPv4 resolution and cURL DNS pinning.
- Consent and delivery callback tests exist. No provider is selected/configured for production; do not enable one without owner-approved provider, sender, contract and sandbox credentials.
- Continue audit encrypted phone/body storage, callback replay/out-of-order handling, retries and recovery.

### API and Webhooks
- Versioned OpenAPI and token/webhook code exist. Audit hashed bearer token, scopes, expiry/revocation, tenant/workspace/branch scope, rate limiting, timestamp/HMAC, replay/dedup, backoff and outbound URL policy.
- Confirm OpenAPI matches active routes and actual response shapes.

### Import / Export
- DataImportService/DataExportService, CSV/XLSX readers/writers, jobs and recovery logic exist.
- Audit large file/row limits, dry-run, duplicate mapping, formula injection, ZIP/XML resource limits, private downloads, tenant isolation, worker leases/fencing and cleanup/recovery.

### Customer / supplier and UX
- PR #63 already added shared customer/supplier backend and pages. Audit filtering-before-pagination, tenant/workspace/branch authorization and live edit flow.
- Coordinate shared frontend files with assistant 4; do not modify shared ownership surfaces without agreement.

## Provider dependencies and owner decisions

- Payment: explicit provider choice, merchant account, country/jurisdiction, currency, plan price, tax/refund/trial rules, sandbox credentials and callback contract.
- SMS: explicit provider choice, sender identity, authorized sandbox credentials, API contract and signed delivery callback contract.
- Webhooks: approved production host policy and secret provisioning.
- MySQL concurrency: executable multi-process MySQL 8.4 environment for crash/race tests.
- Owner acceptance: local WAMP/MySQL and browser acceptance; external penetration test.

## Progress estimate

- Repository/branch inventory: complete.
- Independent workstream audit: in progress.
- Verified fixes committed: Stripe partial refund/captured-amount handling, subscription-event append-only database protection, and provider-driven subscription transition recording. Latest-head CI is pending.
- Overall workstream completion: **approximately 20%**. This is a conservative estimate; most modules exist upstream but remain unaudited by this assistant. It is not a claim that only 15% of code exists.

## Exact next actions after restart

1. Read the actual latest branch SHA and this file.
2. Check PR #68 head and Actions for the latest branch SHA.
3. Inspect failures/logs; fix root causes and commit one logical checkpoint at a time.
4. Continue payment/subscription audit, especially direct DB updates and event history; reconcile stale contract docs.
5. Proceed in order: recurring, loyalty, SMS/Webhooks, API, Data Exchange, UI/docs.
6. Feature freeze, run full Tests, Static Quality, OpenAPI, frontend contracts/build, MySQL 8.4, Payment Gateway, Vandar and Security Audit.
7. Update this log and draft PR #68 for owner review. Never merge it directly.


## Next feature plan — provider-driven subscription transition history

### Reason
- Audit found direct query-builder updates to subscriptions in Stripe and Vandar callbacks. These bypass Eloquent model events and do not consistently append SubscriptionEvent records.
- The SubscriptionEvent model is immutable and the latest database migration now protects it from raw update/delete, but provider-driven state changes must also be recorded consistently.

### Planned implementation
1. Add one shared internal service that atomically applies a provider-originated subscription state change and appends an immutable SubscriptionEvent containing old/new status, plan and period values plus provider evidence.
2. Replace direct subscription updates in Stripe checkout, invoice paid/failed, subscription updated/deleted handlers with that service.
3. Replace direct subscription updates in Vandar successful renewal, failed withdrawal and refund handling with that service.
4. Keep existing cancellation/plan-change/expiration event behavior intact and avoid duplicate events for no-op state changes.
5. Add regression assertions for checkout activation, renewal, past-due and provider cancellation transitions.
6. Re-run latest-head MySQL 8.4, Payment Gateway, Tests and Security Audit workflows; fix every real failure.

### Constraints
- Keep the service internal to provider callback processing; do not bypass owner approval or enable production providers.
- Preserve event deduplication and transaction boundaries.
- No changes to main, development or other assistant branches.


## Provider-driven subscription event history checkpoint

- Plan was recorded before implementation in commit `241b45d3a2d1e421a553f15d049972b92c72bd26`.
- Implementation commit: `6001d060bbf39532f93879e4465fd01431e01a84`.
- Added `app/Services/Subscriptions/ApplySubscriptionProviderTransition.php`, which applies a state change to a locked Subscription model and appends a SubscriptionEvent in the same caller transaction. It records before/after status, plan, period dates and cancellation state, plus provider event evidence. No-op transitions do not create duplicate history entries.
- Replaced direct subscription query-builder updates in Stripe checkout activation, invoice payment failure, invoice renewal, subscription updated and subscription deleted callbacks with the shared transition service.
- Replaced direct subscription query-builder updates in Vandar successful initial authorization/renewal, failed withdrawal and refund callbacks with the shared transition service.
- Added Stripe regression assertions that checkout activation and invoice payment failure append corresponding SubscriptionEvent records.
- Latest branch head at this checkpoint: `6001d060bbf39532f93879e4465fd01431e01a84`.
- CI checks for this SHA were still in progress at last inspection (Tests, Security Audit, Payment Gateway, Operations MySQL); retrieve current results before declaring any fix validated.
- Remaining concern: Stripe customer.subscription.* events are deduplicated by provider event ID, but provider event ordering has not yet been enforced. Add provider-created timestamp ordering or a durable per-subscription provider event cursor before claiming out-of-order state changes are fully handled.


## Provider transition callback correction and CI findings

- Formatting failures were identified from CI on earlier heads and corrected in commit `3afe3452b9889a0749e15fdbde990d2f09c8f82b`; a further regression test now covers a partial refund amount greater than the pre-tax plan subtotal but below the captured gross amount (`7240e2817f7c847c14f8f5c071a4e60af78b7958`).
- Payment Gateway CI on `c6d1641184f8848a8590413b331d471bd0b271cc` ran 28 tests successfully but failed two existing Stripe checkout/invoice webhook tests with HTTP 403. Root cause: `SubscriptionEvent` inherits `HasTenantScope`, whose saving hook requires a CurrentTenant session; unauthenticated provider callbacks have no active tenant context.
- Corrected the shared provider transition service in `fd91ae53ec9ed6426f6e5ea9a54f256341a21056`: it now inserts the immutable event through the query builder with explicit tenant/subscription IDs and JSON metadata, within the caller's existing transaction. Database triggers still prevent update/delete. This avoids depending on browser session tenancy in provider callbacks.
- This is not yet validated by a passing rerun. Check latest Payment Gateway and full Tests workflows on the current branch head before claiming it fixed.
- The MySQL 8.4 migration path for `enforce_subscription_event_append_only` succeeded in the Payment Gateway workflow before the webhook test failures. Full MySQL Operations workflow remains pending.


## Webhook delivery generation fencing checkpoint

- Found an ABA/fencing risk in webhook delivery: manual retry resets `attempts` to zero, so an old worker's attempt number could equal a new worker's attempt number after a manual retry. A late response could then overwrite the new delivery generation.
- Fixed in commits:
  - `443f3db44f20ef2acbf5bf98640930202865b579`
  - `acf2f36bcc4baf3d297ab21eeb874091741fd013`
- `SendWebhookDeliveryJob` now carries the delivery's manual-retry generation. Initial deliveries use generation 0; each manual retry dispatches the incremented generation.
- `WebhookService::deliver`, success/failure compare-and-set updates, and `markFailed` now reject stale generations. Failure callbacks also check both attempt and generation.
- Added regression tests proving an old worker generation cannot claim a delivery after manual retry and an old failed callback cannot mark the new generation failed.
- CI for the latest branch head must be checked before considering this fix validated.


## Next security feature plan — export branch-scope snapshot

### Finding
- Export workers correctly re-resolve the creator's current allowed branch IDs and pass them to export adapters, so a branch-revoked creator cannot cause a new worker run to include that branch.
- However, a completed export file can outlive the creator's branch membership. The download path rechecks current membership but does not compare it with the branch scope used to create the file. A user who loses branch A but retains access to branch B could potentially download a previously generated export containing branch A data.

### Planned correction
1. Add nullable `branch_scope_snapshot` JSON column to data_exports.
2. At successful build completion, persist the exact effective scope used by the worker: selected branch only when filtered; otherwise all branch IDs allowed to the creator at build time; null only for workspace-wide access.
3. Before any download, compare the snapshot with the current authorization scope. Deny when the file contains any branch outside current access; a workspace-wide current user may download narrower snapshots.
4. Keep old null-snapshot exports fail-closed for branch-limited users.
5. Add regression tests for revoked branch membership after export completion, plus existing owner/workspace-wide download behavior.
6. Re-run Data Exchange, Operations MySQL, Tests and Security Audit workflows.

### Constraints
- Never broaden export scope during a retry.
- Keep tenant/workspace filters and private local storage paths.
- Do not expose the internal snapshot to the frontend.


## Export branch-scope retention guard checkpoint

- Implementation commit: `d1932ac3888048bfdc681ed14c4e77cbfbde178b`.
- Added migration `2026_12_06_130000_add_export_branch_scope_snapshot.php` with nullable JSON `data_exports.branch_scope_snapshot`.
- During successful export build, the worker stores the exact effective branch scope it used: the selected branch when the export is filtered; otherwise all branch IDs authorized at build time; null only for workspace-wide access.
- Both API export status and download re-check current access against the stored snapshot. A workspace-wide user may download narrower snapshots; a branch-limited user cannot download an export containing any branch outside current access. Legacy null-snapshot exports fail closed for branch-limited users.
- Added regression coverage for losing access to Branch A while retaining Branch B access after an export has completed.
- Initial CI on `d1932ac` found a test import omission (the test referred to CreateBranch/ManageBranchMembers without imports); corrected in commit `109fb817d859fdb0ad9989cf70da39e54611f4e3`.
- Formatting corrections were committed in `e6eab30a365b0111148fa86abe8921108de50072`.
- Latest code test run on `109fb817` was queued/in progress at last inspection. Retrieve current workflow results; do not claim the branch-scope fix is validated until tests and MySQL 8.4 pass.


## Provider checkout activation gate checkpoint

- Commit `4d5360f302f9aeb98c978eccac7f9480cc8949ec` fixed provider callback transition writes to avoid tenant-session Eloquent hooks; Payment Gateway CI subsequently passed on that code path.
- Commit `5106207b8a450caf03b0707a52d968b54c4b86e2` added an allowlist for fields that provider transitions may update and recorded provider identity in before/after snapshots.
- Vandar expired mandate revocation now uses the shared transition service and appends `provider_mandate_revoked` history; regression test added in `a28e95ce220cf125633f5d28598c662304ff967e`.
- New provider checkout activation is now fail-closed by default:
  - `STRIPE_CHECKOUT_ENABLED=false`
  - `VANDAR_CHECKOUT_ENABLED=false`
  - `VANDAR_DIRECT_DEBIT_ENABLED=false`
- Added explicit guard checks in Stripe and Vandar checkout services, owner-approval regression tests, `.env.example` defaults and `docs/payments.md` guidance. Provider credentials alone no longer enable new checkout.
- Code/docs commit: `47568938d7e593fc7e32eaef175ac838e7aff766`.
- Current Actions on `47568938` at last inspection: Payment Gateway in progress; Tests, Security Audit and Operations MySQL pending. Earlier Payment Gateway run on `4e18d9e` passed, but the latest checkout-gate changes still require fresh validation.
- Latest exact next action: inspect all workflow results for the latest branch SHA; resolve all failures and do not activate any real provider.


## Consolidated checkpoint — 2026-12-06

### Latest code and PR
- Latest application code SHA validated by CI: `f2f7e304fd9275be1bd90d00ae31c2c6c6ccc29e`.
- Branch: `assistant-3-billing-customer-ux`.
- Draft PR: #68 → development, https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/68.
- `development` remains `77be2108a658aa12c58c828d0fa9e76277bc105c`; `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`. Neither branch was changed or merged.
- No branches deleted; no force push; no secrets or credentials committed.

### Implemented and committed in this workstream
- Stripe partial refunds now distinguish cumulative partial vs full refunds and compare against the captured tax-inclusive amount, not the pre-tax plan subtotal; event amount/currency mismatch and stale cumulative totals are rejected.
- Stripe/Vandar provider-driven subscription state transitions use one shared transition service, persist immutable SubscriptionEvent history with before/after state and provider evidence, and bypass browser-only tenant session hooks safely via explicit tenant-scoped DB updates.
- Provider transition service has an attribute/status/provider allowlist; Vandar expired mandate revocation now records a subscription event.
- SubscriptionEvent update/delete and deletion of subscriptions with event history are guarded by MySQL/SQLite database triggers.
- Webhook delivery jobs carry a manual-retry generation; late success/failure callbacks from old workers cannot overwrite a newer manual retry generation.
- Data exports persist the effective branch authorization snapshot and reject downloads when the creator's current branch scope no longer covers the exported data; legacy exports fail closed for branch-limited users.
- Stripe and Vandar new checkout are fail-closed by default with `STRIPE_CHECKOUT_ENABLED=false`, `VANDAR_CHECKOUT_ENABLED=false`; Vandar direct debit remains separately disabled by default. UI options reflect these gates. Owner approval tests and docs/env examples added.
- Subscription/payment docs reconciled with current adapter implementation; provider selection, merchant policy and production activation remain owner-controlled.
- Progress file, branch-specific docs and Draft PR maintained.

### Latest CI evidence for code SHA f2f7e30
- Tests workflow: **success**. SQLite purchase/receipt integrity tests, SQLite workflow regression suite, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contract suite and React production build all passed.
- Payment Gateway workflow: **success**. Stripe and Vandar checkout/refund/webhook/direct-debit/subscription tests and payment formatting passed.
- Security Audit: **success**.
- Operations MySQL 8.4: migrations succeeded; full suite ran twice and reported 668 passed, 1 skipped, 1 failed (5,021 assertions). Both runs failed at the same unrelated test in `tests/Feature/Financial/ChequeManagementTest.php`: expected `weightedMaturities.0.weightedDayOffset = -9`, actual `-10`. This is the cheque/payroll-finance workstream owned by Assistant 1; do not change its code or tests from this branch. Escalate to Assistant 1/owner.
- Because the MySQL full suite fails at that unrelated cheque assertion, the subsequent MySQL migration rollback/reapply step is skipped. SQLite migration rollback/reapply passed; MySQL migrations themselves completed successfully.
- MySQL multi-process concurrency/crash-recovery tests have not been independently demonstrated.

### Remaining work and external blockers
1. Continue detailed audit/test coverage for recurring rules, loyalty, SMS, API/Webhook and Import/Export beyond the concrete defects already fixed.
2. Add/verify focused recurring month-end, leap-year and DST regression tests; preserve reminder/review-only behavior.
3. Add/verify multi-process MySQL concurrency and crash-recovery evidence for payment, loyalty, quota, SMS and data exchange.
4. Obtain owner decisions for payment provider, merchant, jurisdiction, currency, price/tax/trial/refund policy and authorized sandbox credentials. Keep new checkout/direct debit disabled until then.
5. Obtain owner selection and authorized sandbox credentials for SMS provider and callback contract. Keep live SMS disabled.
6. Coordinate the MySQL cheque aging failure with Assistant 1; do not modify their owned files here.
7. Owner WAMP/MySQL/browser acceptance and independent penetration test remain external.
8. Complete final feature freeze, comprehensive re-run after remaining work, update PR #68 body and keep PR draft (no merge).

### Current progress estimate
- Independently audited/fixed and CI-validated areas: payment refund lifecycle, subscription event history, provider activation gates/UI, webhook generation fencing, export branch-scope retention, plus relevant docs.
- Workstream progress: **approximately 35%**. The wider mission includes several substantial modules and provider/owner gates still open; do not report 100%.
- Latest code SHA with green SQLite/frontend/payment/security workflows: `f2f7e304fd9275be1bd90d00ae31c2c6c6ccc29e`.
- Latest exact next action: continue on this branch with recurring/loyalty/SMS/API/Data Exchange audit and tests, while coordinating the unrelated MySQL cheque test failure with Assistant 1. Never merge PR #68 directly.


## Restart audit — 2026-12-06, latest branch head 26590bf

### Verified repository state
- Actual branch head: `26590bf4238c9d882ad25d245dafc205304093a7`.
- Head parent / latest application code checkpoint: `f2f7e304fd9275be1bd90d00ae31c2c6c6ccc29e`; head commit only consolidates progress documentation.
- Assignment base: `946bb5ef847bef892fb3a0238d37ccf7376d7309`; branch is 53 commits ahead and 0 behind this base.
- Draft PR #68 is open, targets `development@77be2108a658aa12c58c828d0fa9e76277bc105c`, is not merged, and remains mergeable.
- Current `development`: `77be2108a658aa12c58c828d0fa9e76277bc105c`.
- Current `main`: `b76c84292493a9a5f5baa17396952be5247ae864`.
- No other branch was changed.

### Latest-head Actions evidence
For PR #68 at head `26590bf4238c9d882ad25d245dafc205304093a7`:
- Tests workflow run `47704440974`: success.
- Payment Gateway workflow run `47704440997`: success.
- Security Audit workflow run `47704440901`: success.
- Operations MySQL 8.4 workflow run `47704440908`: failure.
  - MySQL 8.4 migrations completed successfully.
  - Full Laravel suite: 668 passed, 1 skipped, 1 failed (5,021 assertions).
  - Sole failure remains `tests/Feature/Financial/ChequeManagementTest.php:507`: expected `weightedMaturities.0.weightedDayOffset = -9`, actual `-10`.
  - This is Assistant 1's cheque module; do not change its implementation or test from this branch.
  - MySQL migration rollback/reapply step was skipped because the complete suite stopped at the unrelated failure.
- MySQL multi-process concurrency/crash-recovery remains unverified.
- CI runs above are against the documentation-only head `26590bf`, whose parent application code is `f2f7e30`; the app changes have not changed since that validated code SHA.

### Focused audit — recurring calendar behavior
- Existing recurrence is date-only and intentionally remains reminder/review-only; no automatic Ledger posting or payment is permitted.
- Audit found that monthly/yearly calculations advance from the previous occurrence date. A Jan-31 monthly rule therefore clamps to Feb-28 and can drift to Mar-28; a Feb-29 yearly rule can remain on Feb-28 when the next leap year arrives.
- Planned correction: derive monthly/yearly occurrence dates from the immutable rule `start_date` anchor while advancing the target month/year. Preserve the anchor day-of-month and clamp only when the target month/year is shorter (for example, Jan 31 → Feb 28 → Mar 31; Feb 29 → Feb 28 in non-leap years and back to Feb 29 in leap years). Do not infer a special end-of-month preference from a date such as Feb 28 because the data model has no explicit end-of-month option.
- Weekly/biweekly rules remain relative date increments; timezone remains an IANA identifier and recurrence stays on local calendar dates, avoiding DST hour-shift arithmetic.
- The rule's `start_date` is already immutable after occurrence history exists, so it is a stable anchor without a schema migration.
- No code changes for this feature have been made yet.

### Next exact implementation checkpoint
1. Update `PersonalFinanceRecurringService::nextDate` to accept the immutable rule start date as its calendar anchor for monthly/yearly cadence.
2. Update both preview and occurrence-review call sites to pass the rule start date.
3. Add feature coverage for Jan-31 month-end progression, leap-day annual progression, and weekly dates spanning the Europe/Berlin spring DST boundary; also assert automatic posting remains disabled.
4. Commit service and test changes with a matching progress update.
5. Keep broad CI as the final phase; use focused Actions/workflow validation only after feature freeze.


## Anchored recurring calendar implementation checkpoint

- Implementation commit: `d2cbe1b6b6f50c55d5ef0bf125b38f698ce0e67f`.
- Updated `PersonalFinanceRecurringService::nextDate` to take the immutable rule `start_date` as its calendar anchor.
- Monthly cadence now preserves the original day-of-month across short months (Jan 31 → Feb 28 → Mar 31); the day is clamped only in months that cannot contain the anchor day.
- Yearly cadence preserves the original month/day and clamps invalid dates in shorter years, so a Feb 29 rule returns to Feb 29 in the next leap year.
- Weekly/biweekly behavior remains calendar-date based using the configured IANA timezone; no time-of-day or automatic payment behavior was introduced.
- Updated both preview and review-occurrence paths to use the same anchored calculation.
- Added feature tests for month-end progression, leap-day restoration and the Europe/Berlin spring DST calendar boundary; these tests assert there are no Ledger entries.
- Changed files:
  - `app/Services/Financial/PersonalFinanceRecurringService.php`
  - `tests/Feature/PersonalFinance/PersonalFinanceRecurringWorkflowTest.php`
- These new tests have not yet been executed against the latest SHA; wait for feature-freeze/final validation before claiming they pass.
- Latest application code SHA: `d2cbe1b6b6f50c55d5ef0bf125b38f698ce0e67f`.
- Branch head at this checkpoint: `d2cbe1b6b6f50c55d5ef0bf125b38f698ce0e67f`.
- Estimated workstream progress: approximately **36%**; remaining audit and implementation across loyalty, SMS, API/Webhooks, Data Exchange, external provider gates and final verification is substantial.

### Next exact action
- Continue inspecting loyalty/SMS/API/Data Exchange security and coverage. Do not rerun broad CI until the remaining feature audit reaches feature freeze.


## Loyalty ledger database immutability — plan before implementation

### Finding
- `LoyaltyService` appends every points change through `loyalty_points_ledger`, but the schema currently has unique idempotency/reversal keys and restrictive foreign keys without database-level update/delete triggers.
- A raw query (or future maintenance job) can therefore rewrite/delete historical points rows despite the service convention being append-only.
- This violates the workstream requirement that points history must never be rewritten.

### Planned implementation
1. Add a dedicated migration with MySQL and SQLite `BEFORE UPDATE` and `BEFORE DELETE` triggers on `loyalty_points_ledger`.
2. Leave INSERT as the only supported operation; preserve compensation semantics through new reversal/expiry ledger rows.
3. Add a Feature regression test that creates a real earned-points ledger entry, attempts raw update and delete, asserts both are rejected, and verifies the original row and membership balance remain unchanged.
4. Keep membership deletion restriction provided by the existing composite FK; do not broaden cascade behavior.
5. Update this log and commit the migration/test as one logical checkpoint.

### Constraints
- No balance rebuild or ledger rewrite.
- Do not change points awards, redemption, return, expiry or campaign policy during this database-hardening change.
- Run focused Actions after feature freeze; MySQL 8.4 migration and SQLite regression evidence are required before marking complete.


## Loyalty points ledger immutability checkpoint

- Implementation commit: `6295596c2ade9f16b80e0beffb6005942075933d`.
- Added migration `2026_12_06_140000_enforce_loyalty_points_ledger_append_only.php`.
- MySQL and SQLite now reject direct `UPDATE` and `DELETE` statements against `loyalty_points_ledger` using database triggers. INSERT remains supported for earn, redemption, return reversal and expiry compensation entries.
- Existing composite foreign keys continue to restrict deletion of memberships referenced by ledger rows; this migration does not change cascade semantics.
- Added Feature regression `test_points_ledger_rejects_raw_updates_and_deletes_at_the_database_layer`: creates an actual earned-points entry, attempts raw update/delete, checks both are rejected, and verifies ledger row and membership balance remain unchanged.
- Changed files:
  - `database/migrations/2026_12_06_140000_enforce_loyalty_points_ledger_append_only.php`
  - `tests/Feature/Loyalty/LoyaltyLedgerWorkflowTest.php`
- The new migration and Feature test have not yet been executed. MySQL 8.4 and SQLite validation are required before marking complete.
- Latest application code SHA: `6295596c2ade9f16b80e0beffb6005942075933d`.
- Next audit: verify campaign duplicate/replay and reward usage-count concurrency, then continue SMS/API/Webhook/Data Exchange. Keep broad CI in the final Feature Freeze phase.


## Loyalty campaign replay/audience regression — plan before implementation

### Audit result
- Campaign activation locks the campaign, schedules the worker after commit, and permits recovery from a failed campaign.
- The worker serializes campaign cancellation with each member's award, rechecks audience membership while locking the member, and writes one deterministic ledger idempotency key per campaign/member.
- Existing Loyalty Feature tests cover sales, redemptions, returns, debt repayment and expiry, but no dedicated campaign worker replay/audience test exists.

### Planned test
1. Create a business workspace, enable its program and enroll two customers.
2. Give only one customer qualifying lifetime spend.
3. Create and activate a campaign filtered by minimum spend, using a fake queue so the job can be run deterministically.
4. Execute the campaign worker and assert only the qualifying customer gets the bonus.
5. Simulate a worker crash after ledger awards but before campaign completion by resetting campaign status to failed, reactivate and run the worker again.
6. Assert the per-member campaign ledger entry and points balance are unchanged after retry; verify campaign returns to completed.
7. Do not change campaign behavior unless the regression exposes a real defect.

### Constraints
- No real SMS or webhook provider is enabled by this test.
- No campaign award should write an existing ledger row; replay uses the same append-only idempotency key.
- Run in the final focused validation phase.


## Loyalty campaign replay/audience test checkpoint

- Test implementation commit: `6625b316cb6f30a247eb7735f782566f10eca55a`.
- Added Feature regression `test_campaign_audience_and_worker_replay_are_idempotent_after_partial_completion` to `tests/Feature/Loyalty/LoyaltyLedgerWorkflowTest.php`.
- The test creates two customers and only one has qualifying lifetime spend; the campaign filters on minimum spend.
- It fakes the queue, verifies activation dispatches `AwardLoyaltyCampaignJob`, runs the campaign worker directly, and checks only the matching member receives the campaign bonus.
- It then simulates a worker crash after ledger awards but before durable campaign completion, reactivates the failed campaign and reruns the worker; assertions prove the member balance and the single append-only campaign ledger entry do not change on replay.
- No campaign production logic was changed because the code audit found the existing campaign/member locks and deterministic idempotency key already provide the expected replay protection.
- This new test has not yet been executed; it belongs in focused/final validation.
- Latest application code SHA: `6625b316cb6f30a247eb7735f782566f10eca55a`.
- Files changed in this checkpoint: `tests/Feature/Loyalty/LoyaltyLedgerWorkflowTest.php`.

### Additional audit notes
- OpenAPI currently includes the signed `/sms/delivery-report` callback with timestamp/HMAC headers and no bearer token; route and middleware contract align.
- SMS remains disabled by default through `SMS_ENABLED=false`. The workspace-level consent and category settings are rechecked under lock immediately before sending. Callback terminal-delivered precedence and replay handling are covered by existing feature tests.
- `HttpSmsProvider` requires HTTPS, exact allowlisted host, public IPv4 DNS pinning, cURL resolve pinning, and redirects disabled. No actual provider selection, credentials or production activation has been approved.
- Import uses private local storage, per-row dry run and explicit confirmation, 50k row/100-column CSV bounds, XLSX expanded-entry and XML protections, bounded ZIP reads, and per-workspace processing leases. Exports are private, time-limited, formula-sanitized, bounded and now retain branch authorization snapshots.
- Remaining integration detail to revisit: campaign-issued `campaign_bonus` ledger entries do not currently publish a corresponding SMS/Webhook loyalty-points event. Designing this safely requires a system-event dispatch path that does not depend on a campaign creator still having active workspace membership; do not make background delivery fail because of a removed creator.


## Cross-module downgrade read-only enforcement — plan before implementation

### Finding
- EntitlementService::assertCanWriteBusinessWorkspace correctly determines the first limit business Workspaces as writable and treats older over-quota workspaces as read-only.
- WorkspaceAuthorization::assertCanManage(..., forWrite: true) invokes this guard, but most business-domain services use WorkspacePermission::assert directly. The shared permission guard currently checks roles only and does not enforce the business-workspace quota.
- As a result, a downgraded tenant may still mutate sales, inventory, loyalty, SMS, API, webhooks or Data Exchange in an over-quota Workspace. This is a confirmed cross-module entitlement bypass.

### Planned correction
1. Establish an authoritative permission-to-write-operation mapping in WorkspacePermission; read permissions remain unaffected and tenant subscription management remains available.
2. After role permission succeeds, resolve the supplied Workspace inside the active Tenant and invoke the same canonical EntitlementService::assertCanWriteBusinessWorkspace for mutating permissions on business Workspaces.
3. Preserve existing behavior for personal workspaces and calls without a workspace identifier.
4. Add regression tests at the shared permission layer proving that an over-quota business Workspace rejects write permissions while allowing reads, that a quota-retained Workspace remains writable, and that personal-finance/subscription flows are not accidentally blocked.
5. Audit key service entry points for their transaction boundaries; mutation and entitlement locking must remain in the same transaction wherever concurrent downgrade/write races are possible.
6. Commit the central enforcement and regression tests as one logical checkpoint.

### Constraints
- Do not silently archive, delete or move over-quota Workspaces; preserve their data and keep them readable.
- Do not block owner access to change the subscription plan or regain quota.
- Do not duplicate or replace the canonical entitlement calculation in individual modules.
- Do not weaken existing role, branch or tenant isolation checks.
- Full MySQL concurrency / multi-process validation remains part of Feature Freeze.


## Cross-module downgrade read-only enforcement checkpoint

- Implementation commit: `cc27a0735400aec5017cc8e6dc43ae01b695e6af`.
- `WorkspacePermission::assert` now delegates all workspace-scoped mutating permissions ending in `.manage` to the canonical `EntitlementService::assertCanWriteBusinessWorkspace` after role permission succeeds.
- `subscription.manage` is deliberately exempt so a tenant owner can regain quota by upgrading; read permissions and personal Workspaces remain unaffected.
- The central check resolves the Workspace under the active Tenant and fails closed if the tenant/workspace context is missing or mismatched.
- `EntitlementService::assertCanWriteBusinessWorkspace` now accepts an explicit subscription-lock flag. The central permission gate holds the subscription lock when it runs inside an existing transaction; out-of-transaction checks still re-evaluate the current entitlement but do not claim a lock that cannot protect the caller's later write.
- `WorkspaceAuthorization` uses the same transaction-aware lock behavior.
- Added Feature regression `test_downgraded_business_workspaces_are_read_only_through_the_shared_permission_gate`:
  - Creates two workspaces on Growth, downgrades to Business (limit one), and checks oldest retained Workspace remains writable.
  - Confirms read and subscription-management permissions remain available in the over-quota Workspace.
  - Confirms API Token listing remains readable but token creation is rejected in the over-quota Workspace.
  - Confirms API Token creation still succeeds in the quota-retained Workspace and personal workspace management is unaffected.
- Changed files:
  - `app/Support/Workspaces/WorkspacePermission.php`
  - `app/Services/Subscriptions/EntitlementService.php`
  - `app/Support/Workspaces/WorkspaceAuthorization.php`
  - `tests/Feature/Subscriptions/EntitlementTest.php`
- New Feature regression and any affected module tests have not yet been executed. Keep full MySQL multi-process validation in Feature Freeze.
- Latest application code SHA: `cc27a0735400aec5017cc8e6dc43ae01b695e6af`.

### Follow-up audit required
- Recheck service entry points that perform user-triggered writes after calling their context helper outside the mutation transaction (especially Data Import and Webhook endpoint creation). Add an in-transaction quota recheck at those write boundaries before marking cross-module downgrade enforcement complete.
- Background workers that perform business-data writes after a downgrade (notably campaign awards and confirmed imports) must also revalidate write entitlement before applying changes; maintenance/recovery jobs that preserve already-existing ledger history should remain appropriately available.


## Downgrade enforcement at asynchronous and multi-step write boundaries

- Implementation commits:
  - `bb7832709c424f91eb60fd2415577ec7dcdbe85e` — Import / Webhook write-boundary rechecks.
  - `b969a72d02f47c7b32be8f0f4a8384e1e3ce8ae6` — loyalty campaign worker entitlement guard.
  - `87cd2210986c886947dd51696a5d88c227705f30` — duplicate test import cleanup.
- Data Import now rechecks and locks the active subscription inside the actual write transaction for:
  - File upload after the Workspace lock and before insertion.
  - Mapping update before modifying import state and deleting prior row previews.
  - Explicit confirmation before queueing a confirmed import.
  - Each processing row in the worker before applying an import adapter.
- Webhook endpoint creation now rechecks and locks the subscription inside the endpoint creation transaction. Other endpoint state changes and manual retries already enter the transaction before permission checks.
- Loyalty campaign worker injects the canonical EntitlementService and rechecks the quota inside each member award transaction. If a Workspace has become read-only since the campaign was queued, the worker stops, marks the active campaign failed, records an audit event, and preserves already-appended member ledger rows without undoing or rewriting them.
- Added regression tests:
  - `test_import_upload_is_rejected_for_an_over_quota_workspace_after_downgrade`
  - `test_endpoint_creation_is_rejected_for_an_over_quota_workspace_after_downgrade`
  - `test_queued_campaign_stops_without_awarding_points_after_workspace_downgrade`
- Loyalty ledger append-only and campaign replay tests remain in the same Feature suite. New tests have not yet been executed against this latest SHA.
- Changed files in these checkpoints:
  - `app/Services/DataExchange/DataImportService.php`
  - `app/Services/Integrations/WebhookService.php`
  - `app/Services/Loyalty/LoyaltyService.php`
  - `tests/Feature/DataExchange/DataExchangeWorkflowTest.php`
  - `tests/Feature/Integrations/WebhookDeliveryQueueTest.php`
  - `tests/Feature/Loyalty/LoyaltyLedgerWorkflowTest.php`
- Latest application code SHA: `87cd2210986c886947dd51696a5d88c227705f30`.

### Next exact audit checkpoint
- Review subscription checkout/refund reconciliation, provider transition signatures and retry behavior; preserve all real providers disabled until owner settings and credentials are approved.
- Review API rate limits, token scopes, webhook signing and network restrictions against the versioned OpenAPI document.
- Review SMS callback ordering and provider idempotency, plus campaign/points event dispatch.
- Finish Data Exchange worker recovery and OpenAPI parity, then Feature Freeze and run the complete test/security/TypeScript/build/MySQL suite.


## Stripe subscription webhook event ordering — plan before implementation

### Finding
- Stripe webhook signature verification enforces the five-minute timestamp window and raw-body HMAC; event IDs are persisted transactionally for idempotent replay.
- Charge refund handling already compares cumulative refunded totals so an older refund snapshot cannot reduce the recorded refunded amount.
- Subscription state transitions do not currently track Stripe's event `created` timestamp. An older `invoice.payment_failed` or `customer.subscription.updated/deleted` event arriving after a newer `invoice.paid` or active event could therefore regress the current subscription state.
- The Stripe invoice-paid handler also reads only the legacy top-level `invoice.subscription` field, while the failure handler already understands newer nested invoice subscription references.

### Planned correction
1. Add nullable `provider_event_created_at` and `provider_event_id` fields to the subscription, with a reversible migration and Eloquent datetime cast.
2. Extend `ApplySubscriptionProviderTransition` to persist Stripe's provider event timestamp and refuse an event older than the last accepted timestamp. Equal-second events remain acceptable because Stripe's event timestamp precision is seconds.
3. Pass the original Stripe `event.created` value to all subscription-changing webhook transitions; preserve current Vandar behavior where no provider event sequence is supplied.
4. Use the existing subscription row lock so concurrent webhook transitions serialize before comparing timestamps.
5. Update invoice-paid subscription ID extraction to use the same compatible helper as invoice-payment-failed.
6. Add a Feature test that sends a newer `customer.subscription.updated` event before an older one and proves the older callback cannot regress status or provider checkpoint.
7. Do not change actual checkout/provider activation settings.

### Constraints
- Payment records and PaymentEvent history may still record valid older provider facts; only the current subscription projection must not regress.
- Do not infer price, tax, invoice status or payment success from a browser redirect.
- Provider production enablement remains disabled pending owner-approved credentials and policy.


## Stripe provider-event ordering protection checkpoint

- Implementation commit: `e46d533237c0cb077d7df7748db0c5b4898a4dfa`.
- Added migration `2026_12_06_150000_track_subscription_provider_event_order.php` with nullable provider event timestamp/ID and a composite lookup index.
- Subscription model now casts the accepted provider event timestamp.
- `ApplySubscriptionProviderTransition` persists the Stripe event creation time and event ID and refuses a provider transition whose event creation time is older than the last accepted Stripe event. Equal-second events remain accepted due to Stripe timestamp precision.
- All five Stripe subscription transition call sites now pass the original webhook event creation time.
- Invoice-paid processing now uses the same legacy/new Stripe Invoice subscription ID extraction helper as invoice-payment-failed.
- Added Feature regression `test_older_stripe_subscription_event_cannot_regress_a_newer_provider_state`: sends a newer `customer.subscription.updated` event before an older one and proves the older callback cannot change status, event checkpoint or append a duplicate transition.
- Payment event records remain append-only; older valid invoice/payment facts may still be recorded as history without regressing the current Subscription projection.
- Changed files:
  - `database/migrations/2026_12_06_150000_track_subscription_provider_event_order.php`
  - `app/Models/Subscription.php`
  - `app/Services/Subscriptions/ApplySubscriptionProviderTransition.php`
  - `app/Http/Controllers/Payments/StripeWebhookController.php`
  - `tests/Feature/Payments/StripeWebhookTest.php`
- New migration, transition logic, and Feature test have not yet been executed against this SHA.
- Latest application code SHA: `e46d533237c0cb077d7df7748db0c5b4898a4dfa`.

### Next exact audit checkpoint
- Verify Stripe invoice-paid amount/price matching and checkout/session metadata. Keep tax-inclusive totals distinct from recurring plan subtotal.
- Find a provider-confirmed Vandar refund reconciliation path; do not mark a refund complete based solely on a submission-accepted/pending response.
- Review API rate limits / scopes and webhook SSRF controls, then SMS callback state transitions and system event notification.


## Stripe recurring invoice validation — plan before implementation

### Finding
- The current invoice.paid handler checks the linked subscription and PaymentIntent, but it does not explicitly require Invoice status=paid, paid=true, amount_remaining=0, paid_out_of_band=false, matching currency, or an exact configured recurring Price line.
- A manually marked-paid invoice (out-of-band) must not activate or extend an automatically collected Stripe subscription in this integration.
- The handler must compare the exact subscription line Price ID against the immutable Price ID used at Checkout; it must not compare tax-inclusive amount_paid against the pre-tax recurring unit amount.
- The actual captured amount remains the invoice amount_paid (minor units); invoice subtotal and tax stay separate metadata.

### Planned correction
1. For invoice.paid, require status=paid, paid=true, paid_out_of_band is not true, amount_remaining=0, positive integer amount_paid, valid invoice id, matching currency, and supported subscription billing_reason (subscription_create/subscription_cycle).
2. Require a complete invoice line list (lines.has_more is false) and exactly one non-proration subscription line whose legacy/new Price ID matches the Stripe Price ID saved on the original Checkout Payment and whose quantity is one.
3. Derive period_end from that matching line only; reject missing/invalid/expired period end.
4. Require the existing PaymentIntent resolution path to return a provider PaymentIntent, and verify any Payment row already using it belongs to the same tenant, subscription, plan, currency and Stripe provider before updating invoice metadata.
5. On a new renewal Payment, preserve the captured total, invoice subtotal, tax and Price ID as separate snapshot values.
6. Add tests for a valid recurring invoice, out-of-band invoice, unpaid/incomplete invoice, wrong Price ID, wrong currency, and replay.
7. Do not activate live Stripe checkout or alter owner-controlled prices.

### Constraints
- Stripe Price ID is the authoritative external recurring Price, not Lenya's local IRR price.
- Do not infer tax or perform currency conversion.
- Provider event timestamp ordering remains enforced by ApplySubscriptionProviderTransition.


## Loyalty campaign earned-points notification — plan before implementation

### Finding
- `loyalty.points.earned` is already declared by both WebhookService and SmsService and exposed in the endpoint/template catalog.
- Sale-earned points events are integrated, but `awardCampaign` currently only appends the campaign_bonus ledger row and does not queue the corresponding SMS/Webhook event.
- Both integration queueEvent methods require a User actor and currently re-check that actor's current tenant/workspace membership even for trusted internal events. A delayed campaign worker must not depend on the creator still being an active member.
- sms_messages.created_by is nullable, so a system-originated, consented notification can be auditable without impersonating a user.

### Planned correction
1. Permit nullable User actors only for explicitly `trustedOperation=true` internal queueEvent/queueMessage calls. Non-trusted calls must still require an active actor, tenant membership, workspace membership, role permission and branch-wide access.
2. Keep the system context restricted to a validated active business Workspace inside CurrentTenant; no user-supplied actor or workspace ID is trusted.
3. Change appendLedger to return its newly inserted immutable ledger row ID.
4. After each unique campaign award, enqueue:
   - Webhook `loyalty.points.earned` with membership, campaign, points delta and resulting balance.
   - Transactional SMS `loyalty.points.earned` using the active template and latest granted consent.
5. Use the ledger row ID as source ID for both notifications, making the same campaign/member Retry idempotent.
6. Add a Feature test with an active SMS consent/template and Webhook endpoint, then suspend the campaign creator's workspace membership before running the worker; verify both notifications are queued with null system actor and only one ledger/notification on replay.
7. Do not send marketing messages or bypass consent; no live provider call is made by this queueing change.

### Constraints
- Campaign points remain append-only; notification errors must never rewrite or remove ledger entries.
- SMS sending remains disabled by default outside an explicitly enabled test/provider environment.
- User-facing message and endpoint management APIs continue to require a real authorized actor.


## Stripe invoice evidence and campaign notification checkpoint

### Stripe recurring invoice evidence
- Implementation commits:
  - `597b541a06b09e6865c1cf8bf84484bb539f71fd` — strict recurring invoice validation.
  - `bb309a3669872d37782c1f54fadbb47000066d24` — retain original Stripe Price evidence when earlier renewal payments predate the new snapshot field.
- Stripe `invoice.paid` is now accepted for subscription renewal only when:
  - Invoice status is paid, `paid=true`, `paid_out_of_band` is not true, `amount_remaining=0`, positive integer `amount_paid`, non-empty invoice ID and matching currency.
  - Billing reason is `subscription_create` or `subscription_cycle`.
  - Invoice line collection is complete and contains exactly one non-proration subscription line, quantity one, with the original Stripe recurring Price ID.
  - Matching subscription line has a valid current period start/end.
  - Existing linked Payment and Subscription match the Stripe provider, tenant, plan and provider subscription identity.
- Captured invoice total, subtotal, tax and Price ID are persisted separately; tax-inclusive amount is not compared with the pre-tax recurring Price.
- The original Price evidence is selected from the latest Payment with a saved `stripe_price_id`, so older renewal rows without that field do not block later renewals.
- Added Feature regression `test_invoice_paid_requires_a_collected_invoice_and_the_configured_recurring_price` with valid, out-of-band, unpaid, wrong-Price, wrong-currency and incomplete-lines cases.
- New Stripe invoice code/test has not been executed against this SHA.

### API scope contract
- Audit of `RequireApiScope` confirmed `products:write` was already mapped to `operations.manage`; no production change was needed.
- Added contract regression `test_products_write_scope_is_mapped_to_workspace_write_permission` in commit `741f7655ac0d34da34514277a0ce75e11a086033`.

### Campaign bonus notifications
- Implementation commits:
  - `9fbfcac69a5b024dcc861ef75b4b9eccd1ad1150` — queue campaign bonus notification events.
  - `62a1148bd065aabb07369facdaa8021199e4f4ad` — null-actor audit safety and webhook fixture completion.
- `LoyaltyService::appendLedger` now returns the inserted immutable ledger row ID.
- Each campaign bonus appends `loyalty.points.earned` to active Webhook endpoints and queues transactional SMS through the existing template/consent path. Both use the unique ledger ID as source ID, so a replay cannot duplicate either notification.
- SmsService and WebhookService allow a null actor only for explicit trusted internal calls; the tenant and active business Workspace are still resolved from CurrentTenant. Non-trusted/user-facing calls require a real user, tenant membership, workspace membership, role permission and workspace-wide access.
- SMS notifications require Workspace transactional SMS settings, a current granted consent, an active party with phone, and an active transactional template. `sms_messages.created_by` remains null for system-originated messages; no creator is impersonated.
- Added Feature regression `test_campaign_bonus_queues_consented_sms_and_webhook_without_creator_membership`: suspends the creator's Workspace membership before the campaign worker runs, verifies queueing through both channels, then simulates a retry and asserts one immutable ledger row and one notification per channel.
- SMS sending remains disabled by default; the regression fakes the queue and makes no live provider call.
- New campaign notification Feature test has not yet been executed.

### Files in latest implementation checkpoints
- `app/Http/Controllers/Payments/StripeWebhookController.php`
- `app/Services/Integrations/SmsService.php`
- `app/Services/Integrations/WebhookService.php`
- `app/Services/Loyalty/LoyaltyService.php`
- `tests/Feature/Payments/StripeWebhookTest.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Loyalty/LoyaltyLedgerWorkflowTest.php`

- Latest application code SHA: `62a1148bd065aabb07369facdaa8021199e4f4ad`.
- Broad CI and all new tests remain deferred to Feature Freeze as instructed.


## Data Import service-level file size limit — plan before implementation

### Finding
- Both the web DataExchangeController and versioned PublicApiController enforce `max:10240` (10 MiB) for uploaded CSV/XLSX files.
- DataImportService::upload is also callable by internal jobs/services and currently relies on Controller validation; it does not independently enforce the same byte limit before hashing or writing to private storage.
- SpreadsheetReader already caps XLSX expanded ZIP contents at 50 MiB, rows at 50,000 and columns at 100. The missing control is a service-level compressed upload size boundary.

### Planned correction
1. Add a shared 10 MiB byte constant to DataImportService and check the UploadedFile's actual size before hashing or writing to disk.
2. Reject unreadable, zero-byte, or over-limit files with the existing validation error format.
3. Add a Feature test invoking the service directly with a file larger than 10 MiB and assert no Import row or private file is persisted.
4. Keep both Controllers' 10 MiB validation aligned with the service constant; do not broaden resource limits.

### Constraints
- Keep the XLSX 50 MiB expanded-content cap and row/column limits intact.
- Never store oversized files, even temporarily in the private Data Exchange disk.
- Run new Feature test during final focused validation.


## Data Import service-level size protection checkpoint

- Implementation commit: `885e7b5308894e9855b30cf80808930f29f84b77`.
- `DataImportService` now enforces a 10 MiB upload ceiling itself, before hashing or writing to the private disk. It measures the actual temporary file size and rejects unreadable, empty or over-limit files.
- This matches the existing 10 MiB validation in both the web DataExchangeController and versioned PublicApiController, so non-controller/internal calls cannot bypass the upload limit.
- Added Feature regression `test_import_service_rejects_files_over_ten_mib_before_private_storage_or_database_insert`: calls the service directly with a 10 MiB + 1 KiB file and asserts no Import row or private storage file is persisted.
- XLSX expanded-entry 50 MiB, 50k row, 100 column and XML/ZIP protection limits are unchanged.
- Changed files:
  - `app/Services/DataExchange/DataImportService.php`
  - `tests/Feature/DataExchange/DataExchangeWorkflowTest.php`
- The new size-boundary test has not yet been executed.
- Latest application code SHA: `885e7b5308894e9855b30cf80808930f29f84b77`.

### Next exact audit checkpoint
- Re-audit API/OpenAPI operation schema and error responses for all 27 documented operations; identify any actual drift rather than cosmetic YAML differences.
- Recheck export artifact recovery, queue after-commit behavior and cleanup failure edge cases.
- Finalize remaining SMS/Provider external blockers and build a Feature Freeze checklist, then run all new focused and broad CI workflows.


## OpenAPI rate-limit response parity — plan before implementation

### Finding
- All 27 bearer-token operations are protected by both route-level `throttle:120,1` and the per-token 120/minute RateLimiter; webhook activate and rotate-secret routes have stricter additional route limits.
- The signed SMS delivery-report callback also has `throttle:120,1`.
- API-token RateLimiter returns HTTP 429 with a `rate_limited` error envelope and `Retry-After` seconds header. Laravel route throttling also emits HTTP 429 / Retry-After but uses its standard JSON exception body.
- None of the 28 OpenAPI operations currently declare HTTP 429, so the public contract does not describe the actual throttling behavior.

### Planned correction
1. Add a reusable OpenAPI `TooManyRequests` response with Retry-After header and a response body schema covering both the token-specific error envelope and the framework route-throttle message.
2. Reference it from every bearer-token operation and the SMS provider callback operation (28 total).
3. Add a focused contract test/static check asserting every operationId has a 429 response and the shared response declares Retry-After.
4. Do not change runtime rate limits or weaken throttling.

### Constraints
- Retain 120/minute token and API route limits; keep the tighter webhook activate/rotate limits intact.
- Provider callback remains bearer-token-free and HMAC protected.


## OpenAPI rate-limit contract parity checkpoint

- Implementation commits:
  - `d640edc51ec9fe377096f6bcf94f449978a87f28` — shared HTTP 429 response in OpenAPI.
  - `daebec7a03fc2e573fd7558b3127ded4dad1e49d` — Feature contract regression.
- OpenAPI now documents HTTP 429 for all 28 operations (27 bearer-token operations plus the signed SMS delivery-report callback).
- Added reusable `TooManyRequests` response with `Retry-After` header and a JSON `oneOf` covering the actual two response shapes: token-level Lenya error envelope and route-level framework throttling message.
- Runtime limits were not changed: token/API route limit remains 120/minute; webhook activate and rotate-secret retain their stricter route limits; SMS delivery callback remains HMAC-protected and bearer-token-free.
- Added Feature regression `test_openapi_documents_rate_limit_responses_for_all_versioned_operations`, which asserts all 28 operation blocks document the shared 429 response and Retry-After.
- OpenAPI/YAML and new Feature regression have not yet been executed/validated with an OpenAPI parser.
- Changed files:
  - `docs/api/v1/openapi.yaml`
  - `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- Latest application code SHA: `885e7b5308894e9855b30cf80808930f29f84b77`.
- Latest branch head including documentation/test checkpoints: `daebec7a03fc2e573fd7558b3127ded4dad1e49d`.


## Subscription expiry transition unification — plan before implementation

### Finding
- Provider-driven transitions use ApplySubscriptionProviderTransition, which writes the Subscription state and immutable before/after SubscriptionEvent snapshot in one transaction.
- The scheduled expiry command currently duplicates this logic with a raw subscriptions UPDATE and a hand-built subscription_events INSERT.
- This creates two independent status-transition implementations and event metadata formats for the same Subscription lifecycle.

### Planned correction
1. Keep the existing chunking, row-level FOR UPDATE lock, end-date check, target status and effective timestamp.
2. Load the locked row as a Subscription model without tenant scopes inside the transaction.
3. Delegate the status/canceled_at change and append-only event to ApplySubscriptionProviderTransition with event type expired or canceled and metadata for effective_at and scheduled cancellation.
4. Keep RecordAuditEvent inside the same transaction, after a successful transition.
5. Add a Feature assertion for the shared transition's before/after snapshots and idempotent second command execution.
6. Do not change subscription plan assignment, mandate revocation, provider enablement or end-date semantics.

### Constraints
- SubscriptionEvent remains append-only and the transition must happen exactly once.
- Vandar expired-mandate revocation remains a separate provider action after local expiry processing.


## Unified subscription expiry transition checkpoint

- Implementation commit: `7b2df5a7161665cc3fd1cb20489e1186d8a1874a`.
- `subscriptions:expire` now loads the eligible Subscription model under `FOR UPDATE` and delegates status/canceled_at change plus immutable before/after SubscriptionEvent snapshot to `ApplySubscriptionProviderTransition`.
- The existing target semantics remain unchanged: due active subscriptions become `expired`, while due subscriptions with `cancel_at_period_end` become `canceled`; effective_at remains the stored end date.
- RecordAuditEvent still executes in the same DB transaction after the shared transition succeeds.
- The Vandar expired-mandate revocation pass remains separate and unchanged after local expiry processing.
- The existing expiry Feature test now asserts the event source and `before.status=active` / `after.status=expired` shared transition snapshot, in addition to second-run idempotency.
- Changed files:
  - `app/Console/Commands/ExpireSubscriptions.php`
  - `tests/Feature/Subscriptions/SubscriptionLifecycleTest.php`
- The updated subscription lifecycle tests have not been executed against this SHA.
- Latest application code SHA: `7b2df5a7161665cc3fd1cb20489e1186d8a1874a`.

### Next exact audit checkpoint
- Review subscription transition ordering across Vandar vs Stripe and make sure stale external Vandar callbacks cannot overwrite a more recent terminal provider state.
- Inspect Vandar refund final-status limitations and update the operations checklist without guessing undocumented endpoints.
- Review queue recovery commands and scheduled task registration for SMS, Webhook, Import, Export and payment reconciliation.


## Webhook recovery retry-generation preservation — plan before implementation

### Finding
- `SendWebhookDeliveryJob` carries a manual retry generation and `WebhookService::deliver/markFailed` deliberately reject stale generations.
- `WebhookService::retry` increments `manual_retry_count` and dispatches the matching generation.
- `RecoverStuckCustomerIntegrations::recoverWebhooks` currently returns only a delivery ID and dispatches `SendWebhookDeliveryJob($id)`, whose default generation is zero.
- Consequently a stale/retrying delivery from manual retry generation 1–3 is requeued as generation zero and immediately ignored by the worker. Its status can remain retrying indefinitely.

### Planned correction
1. Have the recovery transaction return both the delivery ID and its locked `manual_retry_count` generation when it successfully changes the delivery to retrying.
2. Dispatch the recovered Webhook job with the exact generation snapshot from that transaction.
3. Extend the existing stale-worker recovery Feature test with a second stale Webhook in generation 2; assert the recovered job carries generation 2 and the current generation state is preserved.
4. Keep stale jobs from older generations rejected by the existing service guards.

### Constraints
- Do not increment manual retry count during automatic recovery; manual retry cap remains three owner-initiated retries.
- Keep attempt counters, idempotency key and payload unchanged.
- Preserve status/attempt compare-and-swap checks during recovery.


## Webhook recovery retry-generation preservation checkpoint

- Implementation commit: `4f7023d322ce7680e8fa7dda3e02cbe4096c6414`.
- `RecoverStuckCustomerIntegrations::recoverWebhooks` now returns both delivery ID and locked `manual_retry_count` generation from the successful recovery transaction.
- The recovery update uses compare-and-swap on status, attempts and manual retry generation, then dispatches `SendWebhookDeliveryJob` with that exact generation.
- Automatic recovery does not increment the manual retry counter; the owner-initiated limit of three remains unchanged.
- Extended `test_stale_sms_webhook_and_import_workers_are_requeued_without_replaying_fresh_workers` with a stale retrying Webhook in generation 2 and asserts recovery dispatches a generation-2 Job while a fresh generation-0 worker is not replayed.
- New recovery test extension has not yet been executed.
- Changed files:
  - `app/Console/Commands/RecoverStuckCustomerIntegrations.php`
  - `tests/Feature/Integrations/CustomerIntegrationFailureStateTest.php`
- Latest application code SHA: `4f7023d322ce7680e8fa7dda3e02cbe4096c6414`.


## Stripe cancellation/resume response identity — plan before implementation

### Finding
- ManageSubscriptionCancellation updates Stripe's `cancel_at_period_end` using an idempotency key and rejects non-2xx responses.
- After any 2xx response it currently persists the requested local state without verifying that the response body belongs to the expected Stripe Subscription or that the returned `cancel_at_period_end` matches the requested value.
- A mismatched or malformed 200 response could therefore leave Lenya's cancellation state inconsistent with the Provider.

### Planned correction
1. For Stripe cancellation/resume, require a successful response with exact `id` equality to the stored provider subscription ID and a boolean `cancel_at_period_end` equal to the requested value.
2. On any mismatch, throw ValidationException before mutating local Subscription or appending SubscriptionEvent/Audit.
3. Keep the existing idempotency key and Provider call unchanged.
4. Add Feature coverage for a 200 response with wrong/missing state and assert local state/event history remains unchanged, plus a matching response path.
5. Keep real Stripe activation disabled.

### Constraints
- Never infer provider success solely from HTTP 2xx.
- Do not retry with a new idempotency key after an ambiguous provider response.


## Vandar browser-return failure signal — plan before implementation

### Finding
- `VandarPaymentCallbackController` passes the browser query `payment_status=OK` as a boolean to `VandarCheckoutService::complete`.
- The current service marks a pending Payment as `failed` immediately when that boolean is false, before calling Vandar's transaction/verify APIs.
- The browser redirect/query is untrusted. A user can arrive with a false failure value even if Vandar captured the payment; marking it failed without server lookup can permit a second checkout and duplicate charge.
- The success path already performs server-side transaction and verify calls and checks amount/factor number; the false-return path bypasses those checks.

### Planned correction
1. Remove all payment-state decisions based on the browser-supplied `payment_status` field.
2. Always use the payment token to load the pending local Payment, query Vandar transaction state and require server-side verification of amount, factor number and final transaction ID before marking paid.
3. For a provider-confirmed not-paid/invalid/in-progress transaction, never activate the subscription; preserve or transition Payment to a safe failed/pending/gateway-unknown state only where the provider response schema unambiguously supports that state. Unknown responses remain pending for reconciliation.
4. Keep repeated callbacks idempotent and prevent a new checkout while the old Payment is unresolved.
5. Add regression tests for a callback containing `payment_status=FAIL` while Vandar server lookup/verify confirms a paid transaction; also test a false-return with ambiguous provider response never changes the Payment to failed.
6. Do not rely on redirect state for success or failure, and do not activate live Vandar checkout.

### Constraints
- Payment activation still requires the existing authoritative provider verify response and exact amount/factor ID.
- Provider errors/timeouts remain reconcilable; do not generate a second Payment or charge while gateway outcome is unknown.


## Server-verified Vandar browser callback checkpoint

- Implementation commit: `7dab78047b4d725511bbbf0f773837f57360f4be`.
- Removed browser-provided `payment_status` from VandarPaymentCallbackController validation and service call. The redirect query no longer decides local Payment success or failure.
- `VandarCheckoutService::complete` now always calls Vandar's transaction and verification APIs for a pending checkout token, then validates provider amount, factor number and final transaction ID before activating the subscription.
- A provider response that is failed, incomplete or ambiguous raises validation and leaves the Payment pending; it does not mark it failed merely because of a browser query. Existing open-payment guard then reuses the same recent checkout token and prevents a duplicate Payment.
- Already-paid callbacks remain idempotent and do not call the provider again.
- Added Feature regressions:
  - `test_browser_failure_query_cannot_override_a_server_verified_vandar_payment` — sends a browser return with `payment_status=FAIL` while provider transaction+verify confirm payment; local payment is paid only because provider confirms it.
  - `test_ambiguous_vandar_transaction_response_keeps_payment_pending_for_reconciliation` — an ambiguous provider response never marks Payment failed or activates subscription; retry reuses the same token and Payment row.
- Changed files:
  - `app/Http/Controllers/Payments/VandarPaymentCallbackController.php`
  - `app/Services/Payments/VandarCheckoutService.php`
  - `tests/Feature/Payments/VandarCheckoutTest.php`
- The new Vandar callback tests have not yet been executed.
- Latest application code SHA: `7dab78047b4d725511bbbf0f773837f57360f4be`.

### External reconciliation limitation
- The repository does not yet have a Vandar IPG pending-payment reconciliation command equivalent to the direct-debit withdrawal reconciler. The browser callback can safely re-query the same token and the same Payment remains locked against duplicate checkout, but automated periodic reconciliation of an abandoned IPG checkout still requires a provider-supported, confirmed transaction-status query workflow and merchant configuration.
- Do not mark an IPG Payment failed based on an undocumented Vandar transaction code. Add that provider-specific mapping only after an authoritative response contract is available.


## Vandar IPG activation audit-history parity — plan before implementation

### Finding
- Stripe Checkout and Vandar direct-debit activation/renewal apply Subscription changes through `ApplySubscriptionProviderTransition`, producing append-only before/after SubscriptionEvent rows.
- Vandar IPG `VandarCheckoutService::complete` currently writes the Subscription model directly after server-side verify and activates the Plan, but does not append the corresponding SubscriptionEvent.
- The Payment row does create append-only PaymentEvent history through its DB trigger, so the gap is specifically the Subscription lifecycle audit.

### Planned correction
1. Keep all existing server-side Vandar transaction/verify checks and the row locks.
2. Replace the direct Subscription forceFill/save with `ApplySubscriptionProviderTransition` using event type `activated`, provider=vandar, payment ID and provider transaction ID metadata.
3. Keep Payment paid-state update in the same DB transaction.
4. Add a Feature assertion that a successfully verified Vandar IPG checkout creates exactly one SubscriptionEvent with before/after status and plan IDs, and that replay creates no second event.
5. Keep redirect status ignored and checkout activation disabled by default.

### Constraints
- Payment success continues to require provider verification.
- SubscriptionEvent and PaymentEvent remain append-only.
- No live Vandar provider is enabled by this change.


## Vandar IPG activation audit-history parity checkpoint

- Implementation commit: `5d01fd33714d492f6ac9f4172e90d2aa145bde13`.
- After provider transaction and Verify validation, `VandarCheckoutService::complete` now delegates Subscription plan/status/period activation to `ApplySubscriptionProviderTransition`.
- The append-only `activated` event stores provider=vandar, local Payment ID, provider transaction ID and checkout reference along with the common before/after state snapshot.
- Payment status=paid update remains in the same DB transaction as Subscription activation and the PaymentEvent DB trigger continues to append payment history.
- Added assertions to `test_vandar_callback_verifies_amount_and_activates_subscription_once` confirming the previous/target plan IDs, provider evidence, before/after status and exactly one activated event after callback replay.
- Changed files:
  - `app/Services/Payments/VandarCheckoutService.php`
  - `tests/Feature/Payments/VandarCheckoutTest.php`
- Updated Vandar IPG callback and audit tests have not yet been executed.
- Latest application code SHA: `5d01fd33714d492f6ac9f4172e90d2aa145bde13`.


## Vandar IPG scheduled reconciliation — implementation plan

### Finding
- Browser callback now ignores the supplied payment_status and uses only Vandar transaction + verify API results.
- An abandoned IPG checkout with a provider token can be safely re-queried using the same existing `complete(token)` flow, which checks amount, factor number and final transaction ID and activates only after provider verification.
- The current scheduled `payments:vandar-reconcile` command only reconciles direct-debit withdrawals; pending IPG sessions are retried only when the browser returns.

### Planned correction
1. Add a bounded `VandarCheckoutService::reconcilePendingPayments` method that scans only old pending Vandar IPG rows with a persisted checkout token.
2. Claim each reconciliation attempt under a Payment row lock and store a five-minute cooldown checkpoint in `tax_snapshot` so multiple scheduled workers cannot flood the provider.
3. Reuse the exact `complete(token)` server-side transaction/verify flow; never invent a second lookup endpoint or token and never create another Payment.
4. Unknown, incomplete, failed-to-verify or timeout responses remain pending and eligible for a later reconciliation; do not mark failed based on undocumented response codes.
5. Extend `payments:vandar-reconcile` to report direct-debit and IPG reconciliations separately. Keep its existing scheduler cadence.
6. Add tests for a successful abandoned IPG payment recovered by the command, and an ambiguous provider response that remains pending and is not retried before its cooldown expires.

### Constraints
- Use only the already implemented transaction and verify endpoints and their validated response schema.
- The provider checkout activation gate remains false by default; reconciliation only applies to existing payment liabilities.
- The same Payment row/token/idempotency context must be retained for every retry.


## Scheduled Vandar IPG reconciliation checkpoint

- Implementation commits:
  - `f56a85af30d7e2ba126b055a7635663aed0e32f6` — scheduled IPG reconciliation through existing server-side verification.
  - `36d61623743206da86ab16a9f48c2edd5213172a` — explicitly aged reconciliation test fixtures.
  - `b65aa9d2b8731a274f3ba697a01e89cdaddc5bb7` — correct PHP fully-qualified namespace references.
  - `0933d03a9fb400a4dbf45f83eebd0e6ca1845e2c` — append-only PaymentEvent reconciliation attempt audit.
- Added `VandarCheckoutService::reconcilePendingPayments`:
  - Scans bounded batches of old pending Vandar payments with a stored checkout token.
  - Filters only `tax_snapshot.vandar_flow=ipg`; direct-debit rows continue through their existing reconciler.
  - Claims each attempt under a Payment row lock and stores a five-minute cooldown checkpoint to prevent simultaneous schedulers from flooding Vandar.
  - Uses the exact existing `complete(token)` flow, including provider transaction lookup, amount/factor verification and final Verify. No undocumented endpoint or new token is introduced.
  - Any ambiguous/not-final provider response is reported and left pending; no browser field or guessed status code can mark it failed.
  - Each claimed attempt appends `payment.reconciliation_started` to immutable PaymentEvent history with source `payments:vandar-reconcile`.
- Extended the existing `payments:vandar-reconcile` command to process both direct-debit withdrawals and IPG payments, reporting checked vs paid IPG counts. Existing every-five-minute schedule remains unchanged.
- Added Feature regressions:
  - `test_scheduled_reconciliation_verifies_and_activates_an_abandoned_ipg_payment` — a persisted old IPG token is verified and activates exactly through the existing provider path.
  - `test_ambiguous_ipg_reconciliation_keeps_payment_pending_and_respects_cooldown` — an unclear transaction status leaves Payment pending, writes one immutable attempt event and suppresses a second call within five minutes.
- Changed files:
  - `app/Services/Payments/VandarCheckoutService.php`
  - `app/Console/Commands/ReconcileVandarWithdrawals.php`
  - `tests/Feature/Payments/VandarCheckoutTest.php`
- The new reconciliation tests and command have not yet been executed.
- Latest application code SHA: `0933d03a9fb400a4dbf45f83eebd0e6ca1845e2c`.


## Plans UI provider availability by billing interval — plan before implementation

### Finding
- ShowPlansController currently exposes one Vandar `purchasable` boolean derived from the monthly IRR amount, but the plans page reuses it for both monthly and yearly checkout buttons.
- The backend Vandar IPG service enforces a minimum of 1,000 IRR for the selected billing interval. A small positive annual price could therefore be rendered as purchasable even though the annual checkout will reject it.
- Direct-debit availability is currently global; the plans page can show a mandate option for an individual plan whose monthly IRR amount is absent or invalid.

### Planned correction
1. Keep the existing monthly `purchasable` field for compatibility and add a separate `yearlyPurchasable` field computed from the actual yearly amount, currency and same Provider activation gates.
2. Add per-plan `directDebitPurchasable` requiring global direct-debit readiness plus a valid positive IRR plan amount.
3. Update the plans page to use the selected billing interval's Vandar flag and hide direct debit for unsupported plans.
4. Distinguish provider-wide owner approval gating from a missing/invalid per-plan price in the displayed helper message.
5. Add a PlansPage Feature test where monthly price is valid but annual price is below the Vandar minimum; the page must show monthly Vandar purchase but disable the annual option.

### Constraints
- Server-side price/Provider checks remain authoritative; UI flags are only presentation.
- No Provider activation settings or prices are changed.


## Plans UI provider availability by billing interval checkpoint

- Implementation commit: `b96e8225585f39a76a34a4b3524c460a3ecc619c`.
- `ShowPlansController` retains `purchasable` as the monthly Vandar flag and adds:
  - `yearlyPurchasable`, calculated from the actual annual amount (minimum 1,000 IRR), currency and Provider activation gate.
  - `directDebitPurchasable`, calculated per plan from direct-debit readiness, IRR currency and a valid positive monthly amount.
  - `vandarCheckoutEnabled`, which distinguishes a Provider-wide owner activation gate from an invalid/missing price on an individual plan.
- Plans UI now derives Vandar availability from the selected billing interval; annual Vandar Checkout is disabled when the annual price is missing/below the Provider minimum even if monthly is purchasable.
- Direct Debit controls appear only for a plan that supports that payment method.
- Status text now distinguishes pending owner Provider approval from a price that has not been configured for the selected period.
- Added Feature regression `test_vandar_yearly_checkout_availability_uses_the_yearly_amount_not_the_monthly_amount`: monthly plan amount is valid while yearly amount is 999 IRR; monthly remains purchasable and annual is not.
- Changed files:
  - `app/Http/Controllers/Plans/ShowPlansController.php`
  - `resources/js/pages/plans/index.tsx`
  - `tests/Feature/Plans/PlansPageTest.php`
- The new page regression and TypeScript build have not yet been executed.
- Latest application code SHA: `b96e8225585f39a76a34a4b3524c460a3ecc619c`.


## Stuck integration recovery variable binding audit — plan before implementation

### Finding
- `recoverSms` stores its transaction result in `$recoveredDelivery` (an integer ID) but checks/dispatches `$recoveredId`, which is undefined. Stale SMS messages are therefore not requeued.
- `recoverWebhooks` stores its transaction result in `$recoveredId` (an array containing ID + manual retry generation) but checks/dispatches `$recoveredDelivery`, also undefined. Stale Webhooks are therefore not requeued.
- The combined stale worker Feature test already asserts both SMS and Webhook dispatches, including the manual retry generation 2 case; it will catch the corrections.

### Planned correction
1. Rename the SMS result to `$recoveredId` to match its integer return type and dispatch.
2. Rename the Webhook result to `$recoveredDelivery` to match its ID/generation array and dispatch.
3. Inspect the remaining Import and SMS-report recovery result paths for equivalent mismatches.
4. Keep row locking, stale cutoff, generation fences and compare-and-swap updates unchanged.
5. The existing `test_stale_sms_webhook_and_import_workers_are_requeued_without_replaying_fresh_workers` remains the regression.

### Constraints
- Recovery must not create another import, message, endpoint, or delivery; it only requeues the existing idempotent work.
- Do not weaken stale worker fencing or manual retry generation protections.


## Stuck customer integration recovery variable binding fix checkpoint

- Implementation commit: `01c56e2e0cb15fec02cac53c228e4acf85dc262b`.
- Fixed `recoverSms`: transaction result is now stored in `$recoveredId` and dispatched as the existing SMS message ID.
- Fixed `recoverWebhooks`: transaction result is now stored in `$recoveredDelivery` and dispatched with its exact `id` and `generation`.
- Reviewed the remaining Import and SMS delivery-report recovery branches; their result names and dispatch paths match the returned types.
- The combined Feature regression `test_stale_sms_webhook_and_import_workers_are_requeued_without_replaying_fresh_workers` already asserts stale SMS dispatch, stale Webhook dispatch including manual retry generation 2, fresh worker non-dispatch, and stale Import requeue.
- Changed file: `app/Console/Commands/RecoverStuckCustomerIntegrations.php`.
- Recovery Feature regression has not yet been executed against the corrected SHA.
- Latest application code SHA: `01c56e2e0cb15fec02cac53c228e4acf85dc262b`.


## SMS and Loyalty UI status-label corrections

- Implementation commits:
  - `7ca65e19b5358962fa4d2459d8bc7b50c00586b1` — added Persian SMS `sending` label (`در حال ارسال`) so in-flight provider sends are not shown as raw English status.
  - `1b3d4f0379946226f38f79646b27d62758ac4d68` — translated loyalty campaign states in the campaign list: draft, active, cancelled, completed, expired and failed.
- Existing state-to-action behavior (campaign activate/retry/cancel and SMS delivery state) was not changed.
- Changed files:
  - `resources/js/pages/workspaces/sms/index.tsx`
  - `resources/js/pages/workspaces/loyalty/index.tsx`
- TypeScript/build validation remains deferred to Feature Freeze.
- Latest application code SHA: `1b3d4f0379946226f38f79646b27d62758ac4d68`.

### UI contract audit result
- Plans page: month/year provider availability is now interval-specific and direct debit is hidden for ineligible plans.
- SMS page: queued, sending, retrying, sent, delivered and failed labels now cover all persisted message statuses.
- Webhooks page: queued, sending, retrying, delivered and failed are all mapped.
- Data Exchange index/import pages: import, export, row and cleanup statuses have Persian labels for the persisted lifecycle states.
- Recurring rules and occurrences have Persian status labels.
- Loyalty campaign statuses are now translated; membership statuses were already localized.


## Stale queued export dispatch recovery — plan before implementation

### Finding
- Export creation writes a `queued` data_exports row and dispatches `CreateDataExportJob` after commit.
- `RecoverStuckDataExports` currently scans only `processing` rows with expired processing leases.
- If the initial queue dispatch is lost after the database commit, the export remains `queued` indefinitely because the recovery command never scans stale queued rows.

### Planned correction
1. Include `queued` exports whose `updated_at` is older than the one-hour recovery threshold, alongside stale `processing` exports.
2. Lock and re-check current status/age before changing the row.
3. For stale processing rows, reset status to queued and clear processing lease/token. For stale queued rows, preserve queued state and only refresh the recovery checkpoint timestamp.
4. Use compare-and-swap on the observed status and processing token; do not overwrite a new claim.
5. Dispatch the same `CreateDataExportJob(exportId)` for the recovered existing record.
6. Extend Feature coverage for an old queued row representing a lost initial dispatch, plus the existing stale processing test.

### Constraints
- Never create a second Export record or duplicate artifact; the original export ID and idempotency key remain unchanged.
- Keep the one-hour threshold and every-15-minute scheduled recovery cadence.
- Never expose private export storage paths.


## Stale queued export dispatch recovery checkpoint

- Implementation commit: `9c097ba9c5aed6247112b9be87c7d62f538d8e22`.
- `RecoverStuckDataExports` now scans both:
  - `processing` rows with a stale processing lease (existing behavior).
  - `queued` rows whose `updated_at` is older than the one-hour recovery threshold (new behavior for a lost initial queue dispatch).
- Processing recovery still resets the lease/token and changes the row to queued. Both branches re-check the row under `FOR UPDATE` and use compare-and-swap on observed status/token or status/updated_at before dispatch.
- A stale queued row remains queued; recovery refreshes `updated_at` as a one-hour cooldown and dispatches the same existing Export ID. No new Export record or duplicate artifact is created.
- Strengthened `test_stale_export_processing_claim_is_recovered_to_the_queue` to assert that the original create dispatch and recovery dispatch both occurred (exactly two Jobs).
- Added `test_stale_queued_export_is_redispatched_when_the_initial_queue_dispatch_is_lost`: verifies a stale queued record is re-dispatched, stays queued, retains its original idempotency key and export ID, and creates no file or second row.
- Changed files:
  - `app/Console/Commands/RecoverStuckDataExports.php`
  - `tests/Feature/DataExchange/DataExchangeWorkflowTest.php`
- New queued/processing recovery tests have not yet been executed.
- Latest application code SHA: `9c097ba9c5aed6247112b9be87c7d62f538d8e22`.


## Vandar stale renewal failure ordering checkpoint

- Implementation commit: `da9655ad2f069e3c0f634da1dda9333df236ddab`.
- Vandar direct-debit FAILED/CANCELED and REFUND reconciliation no longer selects an arbitrary active Vandar Subscription for the Tenant. It now resolves the exact Subscription ID associated with the Payment and requires the provider authorization ID to match.
- For `direct_debit_renewal` Payments, the recorded `period_end` is compared with the current Subscription end date. A late failure/refund from an older renewal period is still recorded on its own Payment, but does not regress a newer current Subscription projection to past_due.
- Missing/invalid period evidence on a renewal fails closed for Subscription transition; the Provider Payment fact is still stored.
- Added Feature regression `test_late_failed_vandar_withdrawal_from_an_older_period_does_not_regress_current_subscription`: verifies the old Payment becomes failed, the newer subscription remains active with its current end date, and no payment_past_due SubscriptionEvent is appended.
- Changed files:
  - `app/Services/Payments/VandarSubscriptionBillingService.php`
  - `tests/Feature/Payments/VandarSubscriptionBillingTest.php`
- The new Vandar ordering regression has not yet been executed.
- Latest application code SHA: `da9655ad2f069e3c0f634da1dda9333df236ddab`.


## CI failure triage and tenant-scope regressions — 2026-12-06

### Failed CI run examined
On PR #68, the previous check set for HEAD `2024fbc4b629b0fe481df546eebad7a430235cc0` produced:
- Security Audit: success.
- Tests: failure in `LoyaltyLedgerWorkflowTest::campaign audience and worker replay are idempotent after partial completion`.
- Payment Gateway: failure in `StripeWebhookTest::older Stripe subscription event cannot regress a newer provider state` plus two VandarCheckout Feature assertions.
- Operations MySQL: same three above plus one unrelated existing failure in `Financial/ChequeManagementTest::aging report groups open cheques by direction, currency and due bucket`.

### Corrected in code commit
- Code commit: `cc73087d88c9d18c585fbfc9b08a740260ae7656`.
- `LoyaltyService::awardCampaign` now restores the previously active CurrentTenant context in `finally`, instead of always clearing it. Campaign Worker still sets the verified tenant while processing and restores the caller's context after completion.
- Vandar IPG Feature assertions now read the exact subscription projection with a tenant-keyed direct query, avoiding a false ModelNotFound caused by an absent request-scoped CurrentTenant in the test itself.
- Stripe provider transition history assertion now queries the tenant-keyed append-only table directly, avoiding a false zero caused by Eloquent TenantScope in a test with no active CurrentTenant.
- The Vandar older-renewal failure regression passed in the previous Payment Gateway run; Stripe ordering was blocked only by its event-history assertion, not by the subscription state assertions.

### Remaining unrelated MySQL test issue
- The Cheque Management test expected `weightedDayOffset=-9` but the run observed `-10` for the same weighted-maturity setup.
- This is a one-day date/timezone boundary in another workstream's cheque-aging test, not a billing/customer integration code path. It is not changed here to avoid modifying another assistant's assigned scope.
- Owner of the cheque module should inspect the test's frozen clock and organization timezone assumptions.

### CI for the correction
- PR #68 checks triggered for code SHA `cc73087d88c9d18c585fbfc9b08a740260ae7656`:
  - Tests run `47713677233`
  - Payment Gateway run `47713677203`
  - Operations MySQL run `47713677191`
  - Security Audit run `47713677242`
- These checks were queued at the time of this checkpoint; no green result is claimed yet.
- Latest application code SHA: `cc73087d88c9d18c585fbfc9b08a740260ae7656`.


## Final feature and CI checkpoint — 2026-12-06

### Branch, PR and protected branches
- Dedicated branch: `assistant-3-billing-customer-ux`.
- Latest code/test commit validated by CI: `eaea4fe6599259d4663c641bebe55f50b57cd3d7`.
- PR: [#68 — assistant-3-billing-customer-ux → development](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/68).
- PR remains open and Draft; no merge was performed.
- `main` SHA observed: `b76c84292493a9a5f5baa17396952be5247ae864`.
- `development` SHA observed: `d9c1f05c54cc0e32863f85e79b450eac05482c2a`.
- Neither protected branch was changed by this work.
- The temporary Oxfmt output-capture change was removed; the canonical Oxfmt formatting is committed in the two owned UI pages and `scripts/check-changed-frontend-format.mjs` has been restored to its original check-only implementation.
- Current branch head before this Progress checkpoint: `eaea4fe6599259d4663c641bebe55f50b57cd3d7`.

### Final CI result for code SHA `eaea4fe6599259d4663c641bebe55f50b57cd3d7`
| Workflow | Result | Verified details |
|---|---|---|
| `tests` | **Success** | SQLite payment receipt integrity, SQLite workflow regressions, SQLite migration rollback/reapply, PHP/TS static quality, Oxfmt, OpenAPI lint, Frontend contract tests and production frontend build |
| `payment-gateway` | **Success** | 40 tests, 237 assertions; Stripe, Vandar IPG, direct debit, refunds and subscription billing tests passed; payment-specific Pint check passed |
| `security-audit` | **Success** | Composer and npm dependency audits completed successfully |
| `operations-mysql` | **Failure — one out-of-scope test** | MySQL 8.4 migrations passed; complete Laravel suite reported 691 passed, 1 skipped, 1 failed (5,276 assertions) |

### Remaining MySQL issue
- The sole failure is `Tests\\Feature\\Financial\\ChequeManagementTest::test_aging_report_groups_open_cheques_by_direction_currency_and_due_bucket`.
- The test expected `weightedDayOffset=-9`, while the MySQL 8.4 run observed `-10`.
- This belongs to the cheque/financial operations workstream, not the subscription/payment/customer-integration files owned by Assistant 3. It was intentionally not changed here to avoid crossing another assistant's assigned scope.
- As the full Laravel suite failed first, the workflow's final MySQL latest-migration rollback/reapply step was skipped. SQLite migration rollback/reapply passed.
- All Assistant 3 payment tests that failed on the preceding run were corrected and passed on this validated SHA. No Stripe, Vandar, Loyalty or Data Exchange failure remained in the final MySQL run; the single reported failure is the cheque-aging assertion above.

### Feature completion and remaining dependencies
- Implemented code paths: recurring subscriptions and lifecycle history, Stripe/Vandar provider evidence validation, Vandar IPG scheduled reconciliation, late-renewal event ordering, plan interval availability, quota/entitlement safeguards, recurring Personal Finance reminders/review, append-only loyalty ledger and campaign awards, consent-gated SMS queueing, signed Webhooks/API tokens/scopes, and protected CSV/XLSX Import/Export with recovery.
- OpenAPI documents 28 rate-limited operations including `Retry-After`; API/route scope contract tests pass.
- Actual production payment activation remains blocked on owner-approved merchant/provider configuration, valid sandbox credentials, and explicit currency/country/tax/price/refund policy. Stripe/Vandar test suites use fakes; no live payment was enabled.
- SMS Provider remains unselected; its official idempotency, signed delivery callback and delivery-status contract must be confirmed against an owner-approved sandbox before enabling live sending.
- Automatic recurring ledger posting remains disabled pending product-policy approval; the recurring workflow is Reminder/Review only.
- Production URL allowlist/endpoint configuration for outbound Webhooks and owner confirmation for real external callback endpoints remain deployment decisions.
- No local owner smoke test or live-provider acceptance test is claimed.

### Real progress estimate
- Core code and integration capabilities under Assistant 3's ownership: approximately **90% implemented**.
- Overall delivery readiness including external provider/merchant decisions and final cross-workstream MySQL suite: approximately **84%**.
- Not 100%: provider production activation is intentionally blocked pending owner decisions, and the out-of-scope cheque test currently keeps the whole MySQL CI workflow red.

### Exact next actions after restart
1. Keep all further Assistant 3 changes on `assistant-3-billing-customer-ux`; do not merge PR #68.
2. Ask the owner/workstream responsible for Cheque Management to resolve the one-day MySQL weighted maturity expectation; do not modify that module from this branch.
3. Re-run the MySQL 8.4 full suite and the final MySQL migration rollback/reapply after the cheque issue is resolved.
4. Obtain owner-approved Stripe/Vandar merchant and sandbox details plus tax, currency, country, price, refund and recurring-debit rules before any live Provider switch.
5. Obtain the SMS Provider selection and official sandbox/idempotency/callback contract before enabling live SMS.
6. Re-run CI on the resulting code SHA, update this file with the exact results, and leave PR #68 as Draft until the owner completes local acceptance and authorizes the PR/merge.

## Latest CI revalidation — branch head d553bd692023c16b9724563d6d961fd318397a30

- This revalidation ran against the current PR head after the formatting and test-fixture commits. The branch head for this checkpoint is d553bd692023c16b9724563d6d961fd318397a30; it adds only this progress documentation to the latest validated code/test commit eaea4fe6599259d4663c641bebe55f50b57cd3d7.
- PR #68 remains open and Draft, targeting development. No merge was performed.
- main remains b76c84292493a9a5f5baa17396952be5247ae864; development remains d9c1f05c54cc0e32863f85e79b450eac05482c2a.
- Current-head CI run IDs:
  - Tests / Static Quality / OpenAPI / Frontend contract / Build: 47717029608 — success.
  - Payment Gateway: 47717029682 — success; all 40 tests passed with 237 assertions, including Stripe checkout/refunds/webhooks, Vandar IPG/direct debit/refunds/subscription billing and the payment Pint check.
  - Security Audit: 47717029663 — success; Composer and npm audits completed.
  - Operations MySQL 8.4: 47717029610 — failure only at one out-of-scope cheque test.
- MySQL 8.4 migrations completed successfully. The full Laravel suite reported 691 passed, 1 skipped, 1 failed (5,276 assertions). The sole failure is Tests\\Feature\\Financial\\ChequeManagementTest::test_aging_report_groups_open_cheques_by_direction_currency_and_due_bucket: expected weightedDayOffset=-9, actual -10 (test assertion at line 507). This is the same known one-day cheque-aging boundary mismatch; it belongs to the cheque/payroll workstream and remains intentionally untouched here.
- Because the MySQL full suite fails before its final step, MySQL latest-migration rollback/reapply did not run in this attempt. SQLite rollback/reapply passed in the Tests workflow.
- Additional API security re-audit:
  - Token authentication verifies prefix/hash, expiry/revocation, Tenant and Workspace ownership, active memberships, per-token rate limiting, and derives branch scope from active branch memberships.
  - PublicApiController sales applies api_allowed_branch_ids directly to the warehouse branch join; an empty branch allowlist returns no sales.
  - Import services call the workspace-wide authorization guard; export services compute an explicit allowed-branch set and enforce resource/download snapshots. Endpoints that cannot enforce branch-level filters fail closed.
  - Webhook destinations are exact-host allowlisted, re-resolved at send/activation time, pinned to a public IPv4 via cURL, and redirects/proxies are disabled.
  - SMS callbacks require a timestamped HMAC over the raw body; duplicate and out-of-order reports are handled idempotently, with delivered treated as terminal over a delayed failure.
- No further in-scope product-code changes are required by the current CI findings. Remaining delivery blockers are owner-approved live provider/sandbox/tax/merchant decisions, SMS provider selection and confirmation of its official callback/idempotency contract, owner local acceptance, and the independent cheque-aging test fix.
- Keep PR #68 Draft and do not merge. Re-run the MySQL suite and the final MySQL rollback/reapply after the cheque workstream fixes the one-day expectation.

## Integration checkpoint — isolated reconciliation against development (2026-12-08)

- Current development base: \`d1a284d171505bf23adb21523429ef5ffa287d82\`.
- Integration branch: \`assistant-3-merge-candidate\`, created from that exact development head. The original \`assistant-3-billing-customer-ux\` branch and PR #68 are preserved.
- PR #68 was reconciled as additive changes against the newer base. Shared Assistant 1 security, tenant/branch authorization, worker recovery and entitlement changes from merged PR #73 were retained. No Moadian/Self-TSP files were introduced.
- The MySQL failure reported on the old PR #68 head was the cheque aging expectation (\`-10\` actual vs \`-9\` expected) owned by Assistant 1. That fix was integrated in PR #73; this candidate is based on the post-fix development head.
- The current development implementation of \`RecoverStuckDataExports\` already contains the intended queued-export recovery and additional processing-token fencing. It was retained rather than downgraded to the older PR implementation.
- Reconciled changes include Stripe cumulative refund history, Vandar verification amount checking and subscription-event ordering, immutable subscription/loyalty histories, webhook retry-generation fencing, export branch-scope snapshots, import file-size limits and quota gates, recovery tests, API/OpenAPI contracts, and billing/subscription pages.
- A focused, exact-HEAD full test and security run is still required on the completed candidate. No local WAMP/browser acceptance is claimed here.
- Owner-controlled external gates remain: real provider activation, merchant/sandbox credentials, pricing/tax decisions, SMS provider approval and production credentials. Stripe/Vandar checkout/direct debit remain disabled by default.
- Do not merge this candidate until GitHub reports a clean merge against the current development head and all required checks pass. Keep \`main\` unchanged.
