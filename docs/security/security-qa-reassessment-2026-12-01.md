# Lenya Security & QA Reassessment — 2026-12-01

**Disposition: PARTIALLY COMPLETED — not approved for public production.**

## 1. Scope and evidence boundary

- Reassessment baseline: `development` commit `08ce91980965b523ce65ce0de1d226fbf31166ea`.
- Working branch: `ai-security-qa-final-review-2026-12-01`.
- Reviewed Tenant selection/scopes, Workspace and finance authorization, invitation lifecycle, audit logging, subscription lifecycle, personal finance, shared operations, Restaurant, Gaming Center, migrations, route middleware, GitHub Actions and dependency manifests.
- Evidence comes from repository source, GitHub Actions run metadata and selected job logs. This is not a local WAMP/PHPUnit run, production-host inspection, live penetration test, or production database migration rehearsal.

## 2. Controls observed in source

### Tenant isolation and authorization

- `SetCurrentTenant` accepts a session-selected Tenant only after confirming the authenticated user is a member; stale or invalid selections are cleared.
- `TenantScope` fails closed when there is no active Tenant.
- `HasTenantScope` rejects model saves/deletes when Tenant context is missing or mismatched.
- Workspace and financial authorization services check active membership, role permission, Tenant ownership and applicable subscription entitlements.
- Feature tests cover cross-Tenant access, inactive membership, owner/member role boundaries and foreign branch identifiers.

### Invitations, authentication and sessions

- Invitation tokens are random, stored as SHA-256 hashes, expire after 72 hours, are single-use, and can only be accepted by the matching email address.
- Invitation acceptance performs membership creation and invitation consumption transactionally; the session is rotated when the active Tenant changes.
- Password-reset success/failure responses are normalized to reduce account enumeration.
- Fortify registration and password-reset endpoints have route-name-specific rate limits.
- Production session cookies are configured Secure by default when `APP_ENV=production`; the real deployed `Set-Cookie` header remains unverified.

### Financial and shared operations

- Financial transaction recording and reversal use database transactions, scoped records, row locks, immutable ledger records, and idempotency checks.
- Shared Operations scopes inventory, order, receipt, return and cash-shift writes to Tenant/Workspace; reviewed write paths use transactions, locks, exact decimal strings and unique idempotency constraints.
- Existing feature tests cover rollback on invalid inventory/return requests, negative stock prevention, duplicate-operation rejection, cross-Workspace references and linkage to the shared financial ledger.
- True multi-connection contention for simultaneous stock depletion, duplicate receipt and cash-shift opening remains unverified.

### Restaurant

- The service resolves Tenant, business Workspace and Branch context before reads/writes; mutation paths check restaurant permission and subscription entitlement.
- Order creation uses server-side menu prices, validates modifiers against groups attached to each menu item, scopes tables/items to the same Tenant/Workspace/Branch, and locks the table and relevant records.
- Order transitions use a row lock, expected revision/status checks, an explicit transition map, idempotency keys and an event trail.
- Composite foreign keys constrain orders, tables, items and related records to their Tenant/Workspace/Branch context.

### Gaming Center

- The service scopes stations and sessions to Tenant/Workspace/Branch and applies permission/entitlement checks.
- Session start/end and station status transitions use row locks, revision checks, idempotency payload hashes, event records and audit events.
- A database unique `active_station_key` constraint prevents two active sessions on one station.
- Feature tests cover scoped branch access, owner/member authorization, station status transitions, duplicate active-session rejection, active-session status protection and stale revisions.
- The MySQL-specific test run on `6b46dc6` completed successfully after the earlier test-run blocker; the newest run is separate and must be checked before approval.

### Audit events and files

- `RecordAuditEvent` uses event/subject allowlists, verifies that the subject belongs to the supplied Workspace/Tenant, restricts metadata keys and caps encoded metadata size.
- The default local filesystem disk is private; the public disk is separately defined. No application upload route was found in the reviewed route set. Any future tenant file upload must explicitly authorize reads/downloads and validate size/type before storage.

## 3. CI dependency audit improvements

### SEC-005 — dependency scan integrity

The former security workflow deleted `package-lock.json`, regenerated it from semver ranges and audited that newly resolved tree. This could produce a green result for versions different from those committed and used by a reproducible build.

Development commit `06fb4464ba11739922e30787fa7061b6c3395737` has already corrected the central issue by installing from the committed lockfile with `npm ci`. This branch completes the hardening by:
- Running the dependency audit on pushes to and pull requests targeting both `main` and `development`.
- Using `npm ci --ignore-scripts` so dependency lifecycle scripts do not execute in the audit job.
- Retaining `npm audit --audit-level=high` against the committed lockfile.

The branch change still requires a successful PR security-audit run.

## 4. CI evidence and known blockers

- On `9378a820`, the Laravel setup failed during migration because `2026_12_01_173000_enforce_gaming_session_integrity.php` imported global `RuntimeException`; Development commit `60cb686` removed the ineffective import.
- On `60cb686`, the normal `tests` workflow reached the frontend build and failed at `resources/js/pages/verticals/restaurant/index.tsx:112`: adjacent JSX elements are not wrapped in a fragment or common parent. The same adjacent JSX structure remains in the current Development file. This file belongs to the Restaurant UX workstream and is not changed on this security branch.
- The MySQL workflow had a PHPUnit loader failure on an earlier run at the Gaming test-file parse location; the later `operations-mysql` run on `6b46dc6` completed successfully. Do not treat the earlier parser error as an active blocker without rechecking the newest run.
- The dependency audit on `6b46dc6` succeeded, but its workflow definition still had the Development-only trigger before the additional hardening in this branch.
- The latest `tests`, `operations-mysql` and `security-audit` runs for `08ce919` were queued/in progress when this report was prepared. Their final results are not claimed here.
- Earlier successful test counts in `security-audit-2026-11-30.md` apply to earlier revisions and are not represented as evidence for the current Development head.

## 5. Release and governance gates still open

| ID | Severity | Required evidence/action |
|---|---|---|
| GOV-001 | High | Both `main` and `development` report `protected=false`. Configure a repository ruleset/branch protection requiring PR review and successful CI/security checks; prevent force-push/deletion on protected branches. The available GitHub connection can inspect but cannot change repository protection settings. |
| PROD-001 | High | Inspect effective production configuration after config caching: `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, trusted proxies, secrets outside Git and production log level. |
| PROD-002 | High | Provide encrypted backup policy, off-host retention and access separation; execute and document a restore drill on a disposable environment. |
| PROD-003 | High | Configure centralized error/performance monitoring, alert routing, retention and incident ownership; verify sensitive values are redacted. |
| PROD-004 | Release dependency | Before paid subscriptions are enabled, implement provider-confirmed payments, signed webhook verification, replay protection, idempotent event processing and refund/failure tests. A browser redirect is not proof of payment. |
| QA-001 | Medium | Add real multi-connection/process contention tests on MySQL for stock depletion, duplicate receipts and simultaneous cash-shift opening. Current transactional/feature tests do not prove these races. |
| QA-002 | High | Rehearse all migrations against a sanitized production-like MySQL snapshot; verify backup/restore and rollback behavior before production migration. |
| QA-003 | High | Arrange an independent pre-production security assessment. CI and source review are not a penetration test. |
| UX-QA-001 | High | Fix the current Restaurant page JSX build error at `resources/js/pages/verticals/restaurant/index.tsx:112`, then rerun the complete CI workflow. Owned by the Restaurant UX workstream. |
| OPS-001 | Medium | Verify the host runs `php artisan schedule:run` every minute and supervises queue workers. Repository scheduler registration does not provision host cron/supervisor. |
| OPS-002 | Medium | `config/queue.php` currently has `after_commit=false` for the database connection. Before dispatching jobs inside transactions, switch to after-commit behavior or explicitly use `afterCommit()` and test rollback semantics. |
| DEP-001 | Low | Composer reports three abandoned transitive packages: `dragon-code/contracts`, `dragon-code/support`, and `laravel-lang/native-currency-names`. No Composer vulnerability advisory was reported in the previously audited revision; trace their dependency paths and replace only after compatibility tests. |
| OPS-003 | Medium | `config/mail.php` and `.env.example` default to `MAIL_MAILER=log`. Production must configure a real mail transport and verify registration verification, password reset and invitation delivery. Track: [#27](https://github.com/moeinmehrabanstarboy/lenya-project/issues/27). |
| OPS-004 | Medium | Queue connections default to `after_commit=false` (database, Beanstalkd, SQS, Redis). Audit dispatches inside transactions, defer dependent jobs until commit and test rollback semantics. Track: [#27](https://github.com/moeinmehrabanstarboy/lenya-project/issues/27). |

## 5A. Follow-up CI verification after the initial baseline

Subsequent runs provide a newer, clearer quality snapshot:

- Development commit `99b814a488e25a6fd9886de3bf450e5544b9b260`:
  - Standard `tests` workflow: PHPUnit **255 passed / 1,739 assertions**; frontend contracts **83 passed / 22 failed** out of 105 tests. Run: https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46698489240
  - `operations-mysql`: **success**. Run: https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46698489327
  - `security-audit`: **success**. Run: https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46698489277
- The 22 frontend failures are tracked in issue [#20](https://github.com/moeinmehrabanstarboy/lenya-project/issues/20). The PHP test suite itself passed on this workflow run; the overall job failed only when the Frontend contract command returned non-zero. They are spread across Business Verticals, Core Workspace, Personal Finance and Shared Operations / Workstream Three. They are owned by the UX/Frontend workstream and are not changed in this security branch.
- This PR's own test workflow also failed on frontend contracts (**82 passed / 22 failed** out of 104); its dependency-audit workflow passed.
- Branch-protection work is tracked in issue [#26](https://github.com/moeinmehrabanstarboy/lenya-project/issues/26). Both branches still reported `protected=false` at the last inspection.

## 6. Final disposition

**PARTIALLY COMPLETED — NOT APPROVED FOR PUBLIC PRODUCTION.**

No confirmed cross-Tenant data disclosure or direct authorization bypass was established in the source areas reviewed. That is not a guarantee of absence: full dynamic XSS/CSRF testing, production verification, true concurrency tests, the failing Restaurant frontend build, successful validation of the latest workflows and independent penetration testing remain outstanding.

This branch adds only security-workflow hardening and this reassessment report. No changes were made to `development` or `main`, and no production deployment or database migration was performed.
