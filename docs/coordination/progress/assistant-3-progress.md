# Assistant 3 Progress — Billing, Loyalty, Messaging and Integrations

> Durable hand-off record. Update this file in the same commit as each completed logical checkpoint. A replacement assistant must read this file and the latest branch history before changing code.

## Repository and branch

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch: `assistant-3-billing-customer-ux`
- Required base: `946bb5ef847bef892fb3a0238d37ccf7376d7309`
- Base parent / development at assignment: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Initial branch HEAD: `946bb5ef847bef892fb3a0238d37ccf7376d7309`
- Latest commit before this audit checkpoint: `8da175bda2976ccdd61b4e8fbaa7c35dcb29ce9b` (initial durable progress record)
- Initial working tree: not available through GitHub connector; no remote file changes observed on the assigned branch.
- Main must remain unchanged. Do not edit development, other workstreams, or other branches. Do not force-push or delete branches.

## Initial repository findings (2026-12-06)

- The assigned branch exists and its initial commit is the requested base SHA.
- Its initial commit is a child of `development@77be2108a658aa12c58c828d0fa9e76277bc105c`. Compare confirms the work branch has one commit ahead (the assignment-scope commit) and the same development commit as its merge base.
- `main` was observed at `b76c84292493a9a5f5baa17396952be5247ae864`; no operation has been made against it.
- `development` is at `77be2108a658aa12c58c828d0fa9e76277bc105c`.
- PR #63, `[Draft] Complete customer data, loyalty, messaging and integration modules`, has already been merged into development as `77be2108a658aa12c58c828d0fa9e76277bc105c`. Do not recreate its implementation.
- PR #63 reported successful checks on application commit `7c803494aaad08456a7c0d614fec0121d3d2b192`: SQLite regressions, static quality, OpenAPI lint, 131 frontend contract tests, frontend build, migration rollback/reapply; Operations MySQL 8.4 reported 568 passed, 1 skipped, 4,002 assertions; Security Audit and Payment Gateway passed.
- GitHub Actions on development merge commit `77be2108a658aa12c58c828d0fa9e76277bc105c`: security-audit run `47690677877` = success; tests run `47690677882` = success; operations-mysql run `47690677886` = success. These are CI results, not local or independently re-run tests by this assistant.
- PR #63 explicitly left these gates open: real multi-process concurrency/crash-recovery tests on MySQL; selection of a real SMS provider plus authorized sandbox credentials and callback contract validation; owner WAMP/MySQL and browser acceptance; independent penetration test and production review.
- The requested progress file did not exist on the branch at assignment start.

## Capability inventory

The development tree already contains implementation and tests for most requested domains. Presence is not proof of correctness; audit every critical path before declaring it complete.

| Domain | Existing code evidence | Initial status |
|---|---|---|
| Plans, subscriptions, entitlements, quota | `Plan`, `Subscription`, payment/subscription controllers and services; lifecycle, expiration, entitlement and concurrent-quota tests | Present in development; independent audit pending |
| Payments / Vandar / Stripe | Checkout, refunds, Vandar callbacks/direct debit/subscription billing, Stripe checkout/refund/webhook, payment-event models and tests | Present in development; production activation remains disabled pending owner/provider approval; audit pending |
| Personal recurring rules | `PersonalFinanceRecurringController`, `PersonalFinanceRecurringService`, recurring workflow tests and UI | Present in development; audit pending |
| Loyalty | Loyalty service/controller, points expiry command, immutable ledger and campaign workflow tests | Present in development; audit pending |
| SMS | Provider contract, HTTP adapter, consent/service/jobs, delivery callback signature middleware/controller and recovery command/tests | Present in development; real provider remains unselected/unconfigured |
| API / Webhook | API token service/middleware, public API/webhook controllers, webhook delivery queue, URL policy, OpenAPI and tests | Present in development; security and contract audit pending |
| Import / Export | Import/export services, adapters, reader/writer, prepare/process/export jobs, lease/fencing/recovery and resource-limit tests | Present in development; large-file and multi-worker audit pending |
| Customer / supplier live flows | Shared operations controllers/services, live customer/supplier pages and prior integration scope | Must audit server-side filtering-before-pagination, tenant/workspace/branch scoping, edit UX and actual active routes |
| Shared ledger, permission catalog, shared frontend | Owned by other workstreams or shared platform contracts | Do not modify without coordination and explicit boundary review |

## Completed in this workstream

- Initial repository, branch, base commit and development/main refs inspected.
- PR #63 state and existing implementation inventory inspected.
- Development CI runs associated with the merge commit inspected.
- No application code changed yet.

## In progress

1. Create and commit this durable progress file on the assigned branch.
2. Read the existing assistant-3 coordination document, payment/subscription contracts, SMS provider contract and OpenAPI specification.
3. Audit the implementation and tests in the required priority order, starting with subscription/payment lifecycle.
4. Identify concrete defects or missing behavior before editing any application code.

## Remaining work

- Subscription lifecycle and payment verification, event deduplication/replay protection, idempotency, refunds, reconciliation, failure/retry behavior, audit immutability and safe plan transitions.
- Confirm production payment disabled/fail-closed behavior and exact external approval/configuration gates.
- Recurring-rule date/timezone/month-end/DST/duplicate occurrence behavior and reminder-only policy.
- Loyalty append-only ledger, earn/spend/refund/expiry, campaign audience filters, concurrency and import/export.
- SMS consent, encryption, retry/recovery, callback signature and duplicate/out-of-order handling; no live provider enablement without approval.
- API scopes/token hashing/expiry/revocation/audit/rate limits; webhook signature/timestamp/replay/dedup/retry and outbound URL/DNS/redirect policy.
- CSV/XLSX input/output limits, ZIP/XML defenses, formula injection, private downloads, tenant isolation, leases/fencing, worker recovery and per-row failure report.
- Customer/supplier server-side filtering and live edit flow if still within the agreed ownership; coordinate shared frontend files.
- Documentation/API OpenAPI consistency, frontend UX/RTL/a11y, static checks and final test suite.
- Re-run relevant CI after each logical code checkpoint; perform MySQL 8.4 multi-process tests only where an executable environment is available.
- Draft PR targeting `development`, no direct merge.

## Files changed by this workstream

- At assignment start: none.
- `docs/coordination/progress/assistant-3-progress.md` (created in commit `8da175bda2976ccdd61b4e8fbaa7c35dcb29ce9b`; updating at each checkpoint).

## Partial work / recovery notes

- No half-finished application change is known.
- If interrupted, inspect the assigned branch HEAD and this file first. Then inspect commit history and any changed files after the recorded SHA. Never reset unknown changes.
- The progress file's latest commit is the source of truth for the next exact step.

## Technical decisions and constraints

- Only mutate `assistant-3-billing-customer-ux`.
- Never activate production payments or a real SMS provider without the owner's explicit selection/approval, provider contract confirmation and authorized sandbox/secret configuration.
- Never infer price, currency, tax, country, merchant, trial, refund, recurring debit consent, provider response semantics or quotas.
- Browser redirects are not proof of payment success; require verified provider evidence.
- All financial posting must use the shared financial services/contracts. Do not create a parallel ledger or write around shared financial services.
- Preserve immutable payment, subscription and loyalty histories; use compensating entries/events instead of rewriting history.
- Recurring personal-finance rules remain reminder/review only until automatic ledger posting is explicitly approved.
- Keep secrets, live credentials, bank/card data and customer exports out of commits.
- Preserve tenant/workspace/branch authorization and fail closed on missing/invalid scope.
- Do not weaken tests to obtain a green result.
- Other workstreams own payroll/statutory tax and manufacturing/WIP. Shared customer/supplier directory and shared frontend components require coordination.

## Provider dependencies and owner decisions

- Payment: owner must explicitly approve provider (Vandar / Stripe or another), merchant identity, jurisdiction, currency, price/tax/refund/trial policy, sandbox credentials and callback contract. Production path remains disabled until verified.
- SMS: owner must select provider and supply authorized sandbox credentials, approved sender identity, documented API and delivery-report callback/signature contract. Production sending remains disabled.
- Outbound webhooks: production allowed-host policy and operational secret provisioning must be approved; never use permissive wildcard hosts.
- MySQL concurrency: a real multi-process MySQL 8.4 test environment is needed to validate lock/lease/fencing behavior.
- Owner local acceptance: WAMP/MySQL and browser acceptance remains external to GitHub CI.

## Tests executed and evidence

- By this assistant in this session: repository/ref/PR inspection only; no application tests executed yet.
- Existing PR #63 report: Tests, Static Quality, OpenAPI lint, frontend contracts/build, migration rollback/reapply, Operations MySQL 8.4, Security Audit and Payment Gateway passed at the cited PR commit.
- Current development merge commit CI: workflows `47690677877`, `47690677882`, `47690677886` all completed successfully.
- Not yet evidenced: fresh local run, multi-process MySQL concurrency/crash recovery, real provider sandbox callback contract, owner browser/local acceptance, external penetration test.

## Validation checkpoint

- Last SHA validated by GitHub branch/ref inspection: `946bb5ef847bef892fb3a0238d37ccf7376d7309`.
- Latest CI-observed development SHA: `77be2108a658aa12c58c828d0fa9e76277bc105c`.
- CI conclusion on development merge SHA: all three observed workflows succeeded.
- This assistant has not yet validated application code independently.

## Progress

- Workstream progress: **0% independently audited/completed by this assistant** at initial discovery. Existing upstream implementation is substantial but must not be counted as verified before code/test audit.
- Repository inventory: complete enough to identify existing domains and avoid duplicate implementation; detailed file-by-file audit pending.
- First checkpoint next action: commit this progress record, then audit `docs/coordination/extension-workstreams/assistant-3-customer-data-integrations.md`, `docs/payments.md`, `docs/product/subscriptions/backend-contract.md`, `docs/integrations/sms-provider-contract.md` and `docs/api/v1/openapi.yaml` before selecting the first payment/subscription test and code path.


## Payment audit checkpoint — 2026-12-06

### Audited contracts and implementation
- Read `docs/payments.md`, `docs/product/subscriptions/backend-contract.md`, `docs/product/subscriptions-entitlements.md`, `docs/integrations/sms-provider-contract.md`, and the prior customer/integrations workstream log.
- Reviewed Vandar and Stripe checkout/refund services, Stripe webhook controller, Payment and PaymentEvent models, payment-event migration, Subscription and SubscriptionEvent models/migration, cancellation and plan-change services, Vandar withdrawal reconciliation, current payment tests and Payment Gateway workflow.
- Payment ledger history is enforced at the database layer for payments: payment creation/status transitions append PaymentEvent rows and direct SQL cannot mutate payment identity or erase history.
- Subscription history has immutable model-level update/delete guards, but the reviewed Stripe/Vandar webhook/billing paths include direct subscription-table updates. These paths need a dedicated audit/event-history review before they can be considered complete.
- The legacy subscription backend-contract document is stale: it says checkout/payment/webhook/renewal are out of scope, while current code and `docs/payments.md` implement Vandar/Stripe billing paths. Documentation reconciliation is required.
- Existing payment integration test suite covers checkout, signature/timestamp verification, payment confirmation, refunds and Vandar direct-debit/reconciliation. Current tests do not include Stripe's partial-refund charge event behavior.

### Confirmed defect — Stripe partial refund
- Official Stripe Event API docs describe `charge.refunded` as occurring for both full and partial refunds (source: https://docs.stripe.com/api/events/retrieve).
- Current `StripeWebhookController` marks any matching Stripe Payment as `refunded` on `charge.refunded` without comparing cumulative `amount_refunded` with the original Payment amount or validating original charge amount/currency.
- This can mark a partially refunded payment as fully refunded.
- Planned correction: validate payment intent, amount and currency; compare cumulative `amount_refunded` to the immutable original amount; leave partial refunds non-final and append a dedicated immutable PaymentEvent with the provider event ID and cumulative amount; mark `refunded` only when the full original amount has been refunded. Add tests for partial, full, duplicate and invalid/mismatched callback data.
- Do not silently convert a partial provider refund into a full refund or infer the missing amount.

### Planned next checkpoint
1. Add the defect and correction plan to the branch log (this checkpoint).
2. Implement Stripe partial/full refund callback handling using the existing immutable PaymentEvent model and provider-event deduplication.
3. Add focused regression tests; preserve existing full refund and webhook behavior.
4. Trigger and inspect Payment Gateway CI via a draft PR only after the code change is ready for validation.


## Stripe partial-refund correction checkpoint

- Commit: `f891411b6f13b23112b134cd4063cb70ebb43182`.
- Changed files:
  - `app/Http/Controllers/Payments/StripeWebhookController.php`
  - `tests/Feature/Payments/StripeWebhookTest.php`
- Replaced unconditional `charge.refunded => status=refunded` behavior with cumulative refund validation:
  - Resolve PaymentIntent (string or expanded object).
  - Lock the matching Stripe payment row.
  - Require exact original charge amount and currency match.
  - Validate cumulative `amount_refunded` range.
  - Ignore zero, duplicate and stale/out-of-order cumulative refund totals.
  - Keep payment in its current paid/refund-pending state for partial refunds and persist provider cumulative refund metadata.
  - Append `payment.partial_refunded` PaymentEvent with provider event ID and remaining balance.
  - Mark fully refunded only when cumulative refunded amount equals original amount and Stripe's `refunded` flag is true; append `payment.provider_refunded`.
- Added four focused regression tests: partial refund + duplicate replay, full refund, stale/out-of-order event, and mismatched amount/currency.
- No tests have yet run against this new commit. The connector can edit GitHub but cannot run the repository's PHP runtime locally; validation must be triggered through GitHub Actions and reviewed from run logs.
- Implementation note: MySQL/SQLite database triggers already append generic payment status-change events. The explicit provider event preserves the Stripe event ID and refund amount in the immutable audit history.
- Next exact step: open a draft PR to `development` to trigger CI; inspect every failed job and logs. Do not mark the change complete until focused Payment Gateway and full required checks pass.


## CI failure and correction checkpoint

- Initial draft PR: #68, targeting `development`.
- Initial PR head `a2bd02f5948ecd8c4e6146710be64ffb75852837` triggered Tests, Security Audit, Payment Gateway and Operations MySQL workflows.
- The first two workflows failed during Composer's Laravel package discovery, before any tests ran. Exact cause: a PHP namespace was committed with two literal backslashes before `RuntimeException`, causing a ParseError in `StripeWebhookController.php:345`.
- Corrected the namespace in commit `942e28d367dbfb76fa5bee6eb3fb6431e3ddb5c9`. This was a syntax-only correction; no test was weakened.
- At the time of this checkpoint, the MySQL and Payment Gateway runs from the initial PR head were still running; the corrected head must be revalidated by fresh Actions runs.
- Important: the initial CI failure is a real regression introduced by this workstream and remains recorded here. Do not report the first CI attempt as passing.
- Next: inspect the corrected PR head's new Actions runs; if failures persist, retrieve full job logs and fix the root cause before proceeding.
