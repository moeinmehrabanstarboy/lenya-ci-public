# Security Audit & Quality Assurance — 2026-11-30

**Status:** PARTIALLY COMPLETED — independent hardening and CI validation completed; production and external assurance gates remain open.

## 1. Scope and evidence boundaries

- Audit branch: `ai-security-qa`
- Audit branch base: `development` at `23b33c0ea01289d511a406e88d07d1a1a1856c04`
- Independently reviewed Core Platform branch: `ai-core-platform` at `cc056f76687f2c32e337963ee37eed162d339ee3`
- Related Shared Operations implementation reviewed read-only; no changes were made to another workstream's branch.
- Review method: source-level review of routes, middleware, models, authorization services, tenant scopes, business services, migrations, tests, configuration and CI job logs.

This report does not claim a local WAMP/PHPUnit run, a production database migration, a production configuration inspection, a live penetration test, or a browser-based test. The current environment provided GitHub repository access but not the owner's local project runtime or production infrastructure.

## 2. Controls reviewed and evidence

### Tenant isolation and authorization

Reviewed:
- `app/Http/Middleware/SetCurrentTenant.php`
- `app/Models/Scopes/TenantScope.php`
- `app/Models/Concerns/HasTenantScope.php`
- `app/Support/Workspaces/WorkspaceAuthorization.php`
- `app/Support/Financial/FinancialAccountAuthorization.php`
- `app/Services/Operations/SharedOperationsService.php`
- Core routes and Workspace controllers/services.

Observed controls:
- The active Tenant is resolved from the authenticated user's Tenant membership and server-side session selection.
- Tenant-scoped queries fail closed when no Tenant is active.
- Tenant-owned model saves/deletes reject absent or mismatched Tenant context.
- Workspace and financial operations use server-side membership and role checks.
- Core Platform entitlement checks enforce read-only behavior for over-quota business Workspaces in backend write paths.
- Workspace summaries shared through Inertia are restricted to active memberships.

CI evidence on `ai-core-platform` includes passing cross-Tenant read/write tests and owner/member authorization tests. This is evidence for that branch revision, not a proof against every future route or query.

### Authentication and invitation lifecycle

Reviewed:
- Fortify configuration and authentication settings.
- Session-authentication middleware registration.
- Password reset and password-change handling.
- Two-factor and passkey confirmation requirements.
- Workspace invitation creation, acceptance, expiry, revocation and disclosure behavior.

Observed controls:
- Password reset rotates the remember token and removes database-backed sessions for that user.
- Authenticated sessions are bound to the current password hash.
- Two-factor and passkey management require recent password confirmation.
- Invitation tokens are high entropy, stored as SHA-256 hashes, short-lived, single-use, rate-limited and email-bound.
- Invitation detail props are masked for a signed-in user whose email does not match the invite.

### Financial and operational integrity

Reviewed:
- Financial transaction recording and reversal services.
- Ledger immutability and tenant-scoped models.
- Operations inventory, order, receipt, return and cash-shift services.
- Operations migrations and MySQL workflow.
- Subscription entitlement and lifecycle services.

Observed controls:
- Financial writes and reversals execute transactionally and verify the Workspace/tenant context.
- Ledger entries and lines reject ordinary updates/deletes.
- Financial transaction idempotency is scoped to a Workspace and binds the request key to the actor and payload.
- Shared Operations uses workspace-scoped records, row locks, transactions, exact decimal arithmetic and unique idempotency constraints.
- Downgrade logic preserves existing Workspaces and applies server-side read-only enforcement.
- Subscription expiration has a transactional command and lifecycle tests; this audit branch now registers the command with the scheduler.

### Database integrity

Reviewed composite Tenant/Workspace foreign keys for branches, organizations, accounts, ledger and shared operations.

The Core Platform migration adds a composite constraint tying each Branch to the Organization belonging to the same Tenant and Workspace. The pre-existing Branch schema already constrains the Tenant/Organization pair, while the new migration preflights the Workspace mismatch before adding the stronger constraint.

### Environment, storage and queue configuration

Additional read-only checks:
- `.gitignore` excludes `.env` and `.env.production`; `.env.example` contains empty/placeholders rather than production credentials. This is a useful repository-level safeguard, but the live deployment secret store was not inspected.
- The configured default local filesystem disk points to `storage/app/private`; a separate `public` disk exists and is exposed through the public storage symlink. No application upload route was found in the reviewed route set. Any future tenant file upload must explicitly choose private storage, authorize reads/downloads by Tenant/Workspace, validate MIME/size, and avoid using the public disk for private records.
- Queue configuration defaults to the database driver and records failed jobs in `failed_jobs`. The repository does not establish a production worker/supervisor service. The database queue connection currently has `after_commit=false`; before introducing jobs dispatched inside database transactions, review this setting or require explicit `afterCommit()` to avoid a worker observing uncommitted state.
- Logging defaults are environment-controlled; the example environment uses `LOG_LEVEL=debug`. Production must override this, configure retention and access controls, and prevent sensitive payloads from entering logs. The presence of local log channels is not proof of centralized monitoring.

## 3. Verified CI evidence — Core Platform branch only

The following GitHub Actions runs were associated with Core Platform commit `cc056f76687f2c32e337963ee37eed162d339ee3`:

| Workflow | Run ID | Result |
|---|---:|---|
| Laravel / frontend CI | `46481282653` | Success |
| MySQL 8.4 Operations | `46481282794` | Success |
| Dependency vulnerability audit | `46481282836` | Success |

Observed results in the completed job logs:
- Laravel: **175 passed, 1,028 assertions**.
- Frontend contract tests: **49 passed, 0 failed, 0 skipped**.
- MySQL 8.4: **20 passed, 50 assertions**.
- Composer audit: no security vulnerability advisories.
- npm audit: **0 vulnerabilities**.
- Build, Composer CI check and the dedicated MySQL workflow completed successfully.

These results apply to the referenced Core Platform revision, not the audit branch.

### Audit branch CI — code commit `a9b35dab7ad9f7fbcb3df6bbd57a664cb31bfa39`

The latest code commit on `ai-security-qa` has the following successful GitHub Actions runs:

| Workflow | Run ID | Result |
|---|---:|---|
| Laravel / frontend CI | `46492579179` | Success |
| MySQL 8.4 Operations | `46492579214` | Success |
| Dependency vulnerability audit | `46492579229` | Success |

Observed results in the completed job logs:
- Laravel suite: **155 passed, 958 assertions**.
- Frontend contract tests: **49 passed, 0 failed, 0 skipped**.
- Vite production build and `composer ci:check`: successful.
- Fortify route limiter coverage, production cookie configuration, password-reset response privacy and subscription Scheduler contract tests all passed.
- MySQL 8.4 migrations: successful.
- Shared Operations + Decimal tests on MySQL 8.4: **20 passed, 50 assertions**.
- MySQL workflow frontend contract tests: **5 passed, 0 failed, 0 skipped**.
- Composer audit: no security vulnerability advisories; 3 abandoned packages reported.
- npm audit: **0 vulnerabilities**.

These CI results apply to the code at `a9b35dab7ad9f7fbcb3df6bbd57a664cb31bfa39` (the latest code changes in this audit workstream). Later commits, if any, that change only the audit report or PR description do not alter this tested application code. CI does not replace WAMP/production-runtime verification, production-data migration rehearsal, backup restore, monitoring checks or an independent security assessment.
## 4. Findings

### SEC-001 — Production session cookie Secure flag had no safe default

- Severity: **Medium**
- Location: `config/session.php`
- Before: `secure` was read only from `SESSION_SECURE_COOKIE`; the variable was absent from `.env.example`. If production deployment omitted it, the session cookie was not guaranteed to carry the Secure attribute.
- Impact: A session cookie could be exposed over an HTTP request if the production host remained reachable over plaintext HTTP and no upstream HTTPS/HSTS protection prevented that path.
- Correction on `ai-security-qa`: production now always enables Secure cookies; non-production environments can opt in using `SESSION_SECURE_COOKIE`.
- Verification: `ProductionSessionCookieConfigurationTest` passed in CI with `APP_ENV=production` and `SESSION_SECURE_COOKIE=false`. The deployed host's actual `Set-Cookie` response header still needs verification.

### SEC-002 — Financial and Shared Operations mutation routes lacked explicit per-route throttles

- Severity: **Medium**
- Locations: `routes/web.php`, `routes/operations.php`
- The source review found financial account, ledger, budget, personal-finance and a number of shared operations mutations without explicit route-level throttles. Some other sensitive routes already had limits.
- Impact: an authenticated member or compromised account could generate a high volume of write requests or expensive exports. Rate limiting is an abuse-control layer; it does not replace authorization, transaction boundaries or database idempotency.
- Correction on `ai-security-qa`: added route-level throttles to financial and personal-finance writes, reversals, exports, Workspace member/branch/organization changes, and Shared Operations party/catalog/warehouse/order/cash-shift writes. Existing limits on inventory adjustments/transfers, receipts, returns, POS/sales posting and cash movements were retained.
- Verification: `SensitiveMutationRouteRateLimitTest` checks the expected middleware on **40 named routes** and passed in the full Laravel suite.

### SEC-003 — Fortify registration and password-reset endpoints lacked explicit rate limits

- Severity: **Medium**
- Locations: `config/fortify.php`, `app/Http/Middleware/ThrottleFortifySensitiveRoutes.php`, `app/Providers/FortifyServiceProvider.php`
- Fortify 1.44.0's default route definitions apply configured limiters to login, two-factor and passkeys, but not to account registration, password-reset-link requests or password-reset submissions.
- Impact: unauthenticated clients could repeatedly exercise account creation or password-reset flows, enabling resource abuse and unwanted notification traffic.
- Correction on `ai-security-qa`: added a route-name-scoped middleware to the Fortify route group with per-IP limits of 5/minute for `register.store`, 5/minute for `password.email`, and 10/minute for `password.update`.
- Verification: `FortifySensitiveRouteRateLimitTest` verifies that the three named routes receive the middleware; `ThrottleFortifySensitiveRoutesTest` verifies each allowed request count and the next request's 429 rejection. Both passed in the full Laravel CI run.
- Production caveat: per-IP rate limits depend on correctly configured trusted proxies. Validate the real client IP resolution on the production host; do not trust arbitrary forwarded headers.

### SEC-004 — Password-reset responses disclosed account existence

- Severity: **Medium**
- Locations: `app/Http/Responses/GenericPasswordResetLinkResponse.php`, `app/Providers/FortifyServiceProvider.php`
- Fortify's default success response differed from its failure response when the requested email did not exist, creating a direct account-enumeration signal.
- Impact: an unauthenticated requester could distinguish registered addresses from unregistered addresses through the response body/status behavior.
- Correction on `ai-security-qa`: bound both Fortify success and failure response contracts to one generic response for HTML and JSON requests. The same Persian message and response status are returned regardless of account existence.
- Verification: `PasswordResetResponsePrivacyTest` compares the responses for an existing and a non-existing account for both web and JSON requests, and confirms that only an existing account receives the reset notification. The test passed in CI.
- Residual risk: response content/status are normalized, but this test does not prove timing indistinguishability. Review production mail queuing and response timing as part of deployment QA.

### PROD-001 — Production environment values are not proven

- Severity: **High release gate**
- Location: `.env.example`, `config/app.php`, `config/logging.php`
- The example file intentionally contains development values including `APP_ENV=local`, `APP_DEBUG=true` and `LOG_LEVEL=debug`.
- No production `.env` or deployment secret-store configuration was available for inspection.
- Required before release: explicitly provision `APP_ENV=production`, `APP_DEBUG=false`, HTTPS and trusted-proxy settings, production secrets outside Git, and an appropriate production log level. Confirm the effective configuration after config caching.

### PROD-002 — Subscription expiration was not registered with Scheduler

- Severity: **Medium**
- Location: `app/Console/Commands/ExpireSubscriptions.php`, `routes/console.php`
- The command and tests for manually invoking it existed, but there was no schedule registration in the console routes.
- Correction on `ai-security-qa`: registered `subscriptions:expire` hourly with `withoutOverlapping(90)`; added a schedule contract test.
- Remaining deployment requirement: install and verify the host scheduler invocation (`php artisan schedule:run` every minute). This repository change alone cannot create a server cron entry or process supervisor configuration.

### DEP-001 — Composer reports three abandoned dependencies

- Severity: **Low / maintenance risk**
- Packages reported by Composer audit:
  - `dragon-code/contracts` — no suggested replacement.
  - `dragon-code/support` — suggested replacement `illuminate/support`.
  - `laravel-lang/native-currency-names` — no suggested replacement.
- Composer reported no vulnerability advisories and npm reported zero vulnerabilities in the audited revision.
- Required action: identify direct/transitive dependency paths and whether the packages are still used; replace or remove them in a dedicated dependency change after compatibility testing. Do not remove packages blindly.

### PROD-003 — Backup and restore operations are not evidenced in the repository

- Severity: **High release gate**
- The repository tree reviewed did not contain a backup/restore workflow or documented restore runbook.
- This is not proof that the hosting provider has no backups; the external infrastructure was unavailable for inspection.
- Required before release: define encrypted backups, retention, access separation, off-host copies, restore objectives, and complete a measured restore drill against a disposable environment.

### PROD-004 — Centralized monitoring and alerting are not evidenced

- Severity: **High release gate**
- No Sentry/Pulse/Nightwatch/metrics integration or deployment monitoring configuration was found in the repository tree reviewed.
- Laravel file logging exists, but it does not by itself prove centralized collection, retention, alert routing or incident response.
- Required before release: select and configure error/performance monitoring, alert ownership, log access controls, retention and incident contacts. Verify that passwords, tokens, recovery codes and session identifiers are not emitted.

### PROD-005 — External payment and webhook integration is not implemented

- Severity: **Release dependency, not a confirmed vulnerability**
- Core Platform explicitly leaves payment provider, billing approval, pricing and public subscription purchase flows outside its workstream.
- Before enabling paid production subscriptions: implement provider-backed payment confirmation, signed webhook verification, idempotent event processing, replay protection and success/failure/refund tests. Never trust a browser redirect as proof of payment.

### QA-001 — True concurrent-session contention remains unverified

- Severity: **Medium**
- The MySQL 8.4 workflow passes Shared Operations tests, but the existing workstream handoff explicitly leaves true multi-session contention tests for simultaneous stock depletion, duplicate receipt and concurrent cash-shift opening outstanding.
- Required action: add independent MySQL connections/processes testing the races and verify that unique constraints, locks and transaction rollback preserve invariants.

### QA-002 — Independent security assessment and production-data migration review remain outstanding

- Severity: **High release gate**
- CI is not a penetration test. No independent penetration test, production-like data compatibility review, or migration rehearsal against the owner's production MySQL environment was performed.
- Required action: rehearse migrations on a production-like sanitized snapshot, verify rollback/restore procedures, then perform an independent security assessment before public production use.

## 5. Production readiness checklist status

| Area | Audit status |
|---|---|
| Tenant isolation / IDOR | Core controls and negative tests reviewed; independent external assessment pending |
| Authorization / role boundaries | Core service checks and CI tests reviewed |
| Authentication / sessions | Secure cookie default and production override test passed in CI; deployed HTTPS cookie/header verification pending |
| Input validation / mass assignment | Reviewed at principal controller/service boundaries; full application-wide dynamic testing pending |
| CSRF / XSS / SQL injection | Laravel web middleware and parameterized query patterns reviewed; dynamic testing and full client-side sink scan pending |
| Audit logging | Append-only model and allow-listed metadata reviewed; system actor support exists for subscription lifecycle events |
| Mutation abuse controls | Explicit throttles added to 40 named financial/operations routes; Fortify registration/reset routes also throttled and tested |
| Password-reset privacy | Same web/JSON response for known/unknown emails verified by feature test; timing equivalence not proven |
| Filesystem / private uploads | Default local disk is private; public disk also exists; no upload routes found in reviewed routes. Future tenant uploads require private authorization tests |
| Backups / restore | Not evidenced; release blocker until infrastructure proof and restore drill |
| Queue / Scheduler | Database queue configured; subscription expiration now registered; worker supervision/host cron unverified; current DB queue `after_commit=false` needs review before transactional jobs |
| Monitoring / alerting | Not evidenced; release blocker |
| Payment / webhooks | Not implemented; release dependency |
| Performance / production database | CI MySQL checks exist; production-scale profiling and migration rehearsal pending |
| External security assessment | Not performed; release blocker for public production |

## 6. Changes on this audit branch

- `config/session.php`: make the session cookie Secure by default in production.
- `routes/console.php`: schedule subscription expiration hourly with overlap protection.
- `routes/web.php` and `routes/operations.php`: add explicit throttling for financial, Workspace-management, export and Shared Operations mutation routes.
- `config/fortify.php`, `app/Http/Middleware/ThrottleFortifySensitiveRoutes.php` and `app/Providers/FortifyServiceProvider.php`: add request limits to Fortify registration and password-reset routes.
- `app/Http/Responses/GenericPasswordResetLinkResponse.php`: normalize web and JSON responses to reduce account enumeration through password-reset results.
- `tests/Feature/Subscriptions/SubscriptionExpirationScheduleTest.php`: assert that the expiration command is registered hourly.
- `tests/Feature/Security/ProductionSessionCookieConfigurationTest.php`: assert that production forces the Secure cookie attribute even when the explicit environment flag is false.
- `tests/Feature/Security/SensitiveMutationRouteRateLimitTest.php`: assert route-level throttle coverage for 40 sensitive endpoints.
- `tests/Feature/Security/FortifySensitiveRouteRateLimitTest.php` and `ThrottleFortifySensitiveRoutesTest.php`: assert Fortify middleware attachment and request-limit enforcement.
- `tests/Feature/Security/PasswordResetResponsePrivacyTest.php`: verify identical web/JSON password-reset results for known and unknown emails.
- This branch does not modify `ai-core-platform`, `ai-shared-operations-backend`, `ai-shared-operations-ux`, `ai-core-workspace-ux`, `another-ai`, `development` or `main`.

## 7. Final disposition

**PARTIALLY COMPLETED**

Static review, independent fixes and CI validation are recorded. The mission cannot be marked COMPLETED until production runtime settings are inspected, trusted proxy/IP behavior is verified, restore/monitoring operations are demonstrated, outstanding concurrency checks are performed, a production-data migration rehearsal is completed, and an independent pre-production security assessment is completed.

No branch was merged and no Production deployment was performed.


### Latest branch-head CI confirmation — report commit `45cc80b678a247f55338bbe53e793511e10b8df8`

A subsequent CI cycle on the audit branch head completed successfully after the earlier application-code validation:

| Workflow | Run ID | Result |
|---|---:|---|
| Laravel / frontend CI | `46493445650` | Success |
| MySQL 8.4 Operations | `46493445470` | Success |
| Dependency vulnerability audit | `46493445787` | Success |

Latest-run evidence:
- Laravel suite: **155 passed, 958 assertions**.
- Frontend contract tests: **49 passed, 0 failed, 0 skipped**.
- Vite production build and `composer ci:check`: successful.
- MySQL 8.4 migrations: successful.
- Shared Operations + Decimal tests: **20 passed, 50 assertions**.
- MySQL frontend contract tests: **5 passed, 0 failed, 0 skipped**; TypeScript check successful.
- Composer audit: no vulnerability advisories; 3 abandoned transitive packages remain.
- npm audit: **0 vulnerabilities**.

The three abandoned packages are transitive dependencies in the current lockfile: `dragon-code/contracts` is required by `dragon-code/support`; that package is required by `laravel-lang/locales`, `laravel-lang/native-country-names` and `laravel-lang/routes`; `laravel-lang/native-currency-names` is required by `laravel-lang/locales`. They are not direct requirements in the root `composer.json`. No dependency was removed because doing so safely requires tracing the Laravel Lang feature usage and compatibility impact; track this as a deliberate dependency-maintenance task rather than blindly replacing transitive packages.

At the `45cc80b` snapshot, the audit branch compared as **26 commits ahead / 0 behind** `development`, with **15 changed paths**. The later compare is tracked in the PR metadata. These CI results supersede the earlier documentation-only CI status above. They do not close the production and external-assurance gates in this report.


### Documentation-head rerun after the prior evidence update

The documentation-only revision `2822d64d070784d035c4229bc3cdcc725ecd6845` also completed its automatically triggered checks:

| Workflow | Run ID | Result |
|---|---:|---|
| Laravel / frontend CI | `46494558564` | Success |
| MySQL 8.4 Operations | `46494558496` | Success |
| Dependency vulnerability audit | `46494560572` | Success |

The completed job logs reconfirmed **155 Laravel tests passed (958 assertions)**, **49 frontend contract tests passed (0 failed, 0 skipped)**, Composer audit with no vulnerability advisories and npm audit with **0 vulnerabilities**. The MySQL job on `2822d64d070784d035c4229bc3cdcc725ecd6845` completed successfully: all migrations passed, Shared Operations + Decimal tests reported **20 passed (50 assertions)**, and MySQL frontend contract tests reported **5 passed (0 failed, 0 skipped)**. The application code did not change between the tested documentation revisions. These are CI checks only and do not close the production/runtime gates listed above.
