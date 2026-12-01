# Lenya Security & QA Reassessment — 2026-12-01

**Disposition: PARTIALLY COMPLETED — not approved for public production.**

## 1. Scope and evidence boundary

- Reassessment baseline: `development` commit `6b46dc6387bdefacf16ada8ebcef4d583d39e28a`.
- Working branch: `ai-security-qa-pr-2026-12-01`.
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

### Audit events and files

- `RecordAuditEvent` uses event/subject allowlists, verifies that the subject belongs to the supplied Workspace/Tenant, restricts metadata keys and caps encoded metadata size.
- The default local filesystem disk is private; the public disk is separately defined. No application upload route was found in the reviewed route set. Any future tenant file upload must explicitly authorize reads/downloads and validate size/type before storage.

## 3. Finding corrected on this branch

### SEC-005 — npm audit did not audit the committed lockfile

**Severity: Medium (supply-chain assurance gap).**

The previous `.github/workflows/security-audit.yml` deleted `package-lock.json`, regenerated a new lockfile from the semver ranges in `package.json`, installed that generated dependency tree and audited it. Therefore the npm result was not guaranteed to describe the exact versions pinned in the repository lockfile used by reproducible builds.

The workflow also ran on pushes and pull requests targeting `development` only, while `main` is also a release branch.

**Correction in this branch:**
- Removed lockfile regeneration.
- Added `npm ci --ignore-scripts` to install the exact committed lockfile without package lifecycle scripts.
- Kept `npm audit --audit-level=high` after that install.
- Added `main` alongside `development` to push and pull-request triggers.

**Verification:** source and YAML were inspected; the package-lock root dependencies and devDependencies match the package.json declarations. The corrected workflow still requires a successful PR run.

## 4. CI failures observed

- On commit `9378a8204dff4a868a72a7a59c0e3839f86a7e54`, `composer setup` failed during migration because `database/migrations/2026_12_01_173000_enforce_gaming_session_integrity.php` imported global `RuntimeException`; PHP promoted the ineffective import warning to an exception.
- Development commit `60cb6862385aa1e3ecd5870f539d6e48b502f8fb` removed that redundant import.
- The standard `tests` workflow on `60cb686` failed during the frontend build because `resources/js/pages/verticals/restaurant/index.tsx:112` contains adjacent JSX elements without a fragment/container. The same structure remains in the current Development source. This file belongs to the Restaurant UX workstream and is intentionally not changed by this security/QA branch.
- The `operations-mysql` workflow on `60cb686` failed before running tests due to a PHP parse error reported at the fully-qualified `QueryException::class` reference in `tests/Feature/Gaming/GamingSessionWorkflowTest.php`. This branch changes that reference to an explicit `Illuminate\\Database\\QueryException` import and `QueryException::class`; the PR CI must verify the correction.
- On the current baseline `6b46dc6`, the `tests` and `operations-mysql` workflows were still in progress when this report was prepared. The completed dependency-audit workflow on earlier Development commits used the lockfile-regeneration behavior described above, so its green result is not proof that the committed npm lockfile was audited.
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
| OPS-001 | Medium | Verify the host runs `php artisan schedule:run` every minute and supervises queue workers. Repository scheduler registration does not provision host cron/supervisor. |
| OPS-002 | Medium | `config/queue.php` currently has `after_commit=false` for the database connection. Before dispatching jobs inside transactions, switch to after-commit behavior or explicitly use `afterCommit()` and test rollback semantics. |
| DEP-001 | Low | Composer reports three abandoned transitive packages: `dragon-code/contracts`, `dragon-code/support`, and `laravel-lang/native-currency-names`. No Composer vulnerability advisory was reported in the previously audited revision; trace their dependency paths and replace only after compatibility tests. |

## 6. Final disposition

**PARTIALLY COMPLETED — NOT APPROVED FOR PUBLIC PRODUCTION.**

No confirmed cross-Tenant data disclosure or direct authorization bypass was established in the source areas reviewed. That is not a guarantee of absence: full dynamic XSS/CSRF testing, production verification, true concurrency tests, the failing Restaurant frontend build, successful validation of the Gaming test fix and independent penetration testing remain outstanding.

This branch contains a focused CI dependency-audit correction, a Gaming test parser correction, and this reassessment report. No changes were made to `development` or `main`, and no production deployment or database migration was performed.
