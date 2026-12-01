# Lenya Security & QA Reassessment — 2026-12-01

**Status: PARTIALLY COMPLETED — source review and CI hardening changes recorded; production and external assurance gates remain open.**

## 1. Scope and evidence boundary

- Reassessment baseline: `development` commit `60cb6862385aa1e3ecd5870f539d6e48b502f8fb`.
- Working branch: `ai-security-qa-final-2026-12-01`.
- Reviewed tenant selection/scopes, Workspace and finance authorization, invitation lifecycle, audit logging, subscription lifecycle, personal finance, shared operations, Restaurant, Gaming Center, migrations, route middleware, GitHub Actions and dependency manifests.
- The review was performed against repository source and GitHub Actions metadata/logs. It was **not** a local WAMP/PHPUnit run, production-host inspection, live penetration test, or production database migration rehearsal.

## 2. Controls observed in the current source

### Tenant isolation and authorization

- `SetCurrentTenant` accepts a session-selected Tenant only after confirming the authenticated user is a member; stale or invalid selections are cleared.
- `TenantScope` fails closed when there is no active Tenant.
- `HasTenantScope` rejects model saves/deletes when Tenant context is missing or mismatched.
- Workspace and financial authorization services check active membership, role permission, Tenant ownership and applicable subscription entitlements.
- Feature tests cover cross-Tenant access, inactive membership, owner/member role boundaries and foreign branch identifiers.

### Invitations and sessions

- Invitation tokens are random, stored as SHA-256 hashes, expire after 72 hours, are single-use, and can only be accepted by the matching email address.
- Invitation acceptance performs membership creation and invitation consumption transactionally; the session is rotated when the active Tenant changes.
- Password-reset success/failure responses are normalized to reduce account enumeration.
- Fortify registration and password-reset endpoints have route-name-specific rate limits.
- Production session cookies are configured Secure by default when `APP_ENV=production`; the real deployed `Set-Cookie` header remains unverified.

### Financial and shared operations

- Financial transaction recording and reversal use database transactions, scoped records, row locks, immutable ledger records, and idempotency checks.
- Shared Operations scopes inventory, order, receipt, return and cash-shift writes to Tenant/Workspace; the reviewed paths use transactions, locks, exact decimal strings and unique idempotency constraints.
- Existing feature tests cover rollback on invalid inventory/return requests, negative stock prevention, duplicate-operation rejection, cross-Workspace references and linkage to the shared financial ledger.
- True multi-connection contention for simultaneous stock depletion, duplicate receipt and cash-shift opening remains unverified.

### Restaurant

- The service resolves Tenant, business Workspace and Branch context before reads/writes; mutation paths check the restaurant permission and subscription entitlement.
- Order creation uses server-side menu prices, validates modifiers against groups attached to each menu item, scopes tables/items to the same Tenant/Workspace/Branch, and locks the table and relevant records.
- Order transitions use a row lock, expected revision/status checks, an explicit transition map, idempotency keys and an event trail.
- Composite foreign keys constrain orders, tables, items and related records to their Tenant/Workspace/Branch context.

### Gaming Center

- The service scopes stations and sessions to Tenant/Workspace/Branch and applies permission/entitlement checks.
- Session start/end and station status transitions use row locks, revision checks, idempotency payload hashes, event records and audit events.
- The migration adds a unique `active_station_key` constraint to prevent two active sessions on one station at the database layer.
- Feature tests cover scoped branch access, owner/member authorization, station status transitions, duplicate active-session rejection and stale revisions.

### Audit events and files

- `RecordAuditEvent` uses event/subject allowlists, verifies that the subject belongs to the supplied Workspace/Tenant, restricts metadata keys and caps encoded metadata size.
- The default local filesystem disk is private; the public disk is separately defined. No application upload route was found in the reviewed route set. Any future tenant file upload must explicitly authorize reads/downloads and validate size/type before storage.

## 3. New finding and correction in this reassessment

### SEC-005 — npm audit did not audit the committed lockfile

**Severity: Medium (supply-chain assurance gap).**

The previous `.github/workflows/security-audit.yml` deleted `package-lock.json`, regenerated a new lockfile from the semver ranges in `package.json`, installed that generated dependency tree and audited it. This means the reported npm audit result was not guaranteed to describe the exact dependency versions pinned in the repository lockfile used by reproducible builds.

The workflow also ran on pushes and pull requests targeting `development` only, while the repository's `main` branch is also a release branch.

**Correction on this branch:**
- Removed lockfile regeneration from the security workflow.
- Added `npm ci --ignore-scripts` to install the exact committed lockfile without package lifecycle scripts.
- Kept `npm audit --audit-level=high` after that exact install.
- Added `main` alongside `development` to push and pull-request triggers.

**Verification status:** the YAML and manifest/lockfile root dependency declarations were source-checked. The corrected workflow has not yet been validated by a completed PR CI run at the time this report was written.

## 4. CI evidence and current status

- A GitHub Actions run on commit `9378a8204dff4a868a72a7a59c0e3839f86a7e54` failed during `composer setup` / migrations because `database/migrations/2026_12_01_173000_enforce_gaming_session_integrity.php` imported global `RuntimeException`, producing a PHP warning promoted to an exception.
- The subsequent Development commit `60cb6862385aa1e3ecd5870f539d6e48b502f8fb` removes that redundant import. The migration issue is therefore corrected in the current source.
- On `60cb686`, the standard `tests` workflow still failed during the frontend build: `resources/js/pages/verticals/restaurant/index.tsx:112` has adjacent JSX elements without a fragment/container. This is in the Restaurant UX page owned by the UX workstream and is intentionally not changed by this security/QA branch.
- The `operations-mysql` workflow on `60cb686` failed before running tests because PHPUnit reported a PHP parse error at `tests/Feature/Gaming/GamingSessionWorkflowTest.php:314` on the fully qualified `QueryException::class` reference. This branch now imports `Illuminate\\Database\\QueryException` explicitly and uses `QueryException::class`; the PR CI run is required to verify the correction.
- The dependency-audit workflow on `60cb686` completed successfully, but its previous npm lockfile regeneration behavior is the assurance gap corrected above. The new exact-lockfile workflow still needs a successful PR run.
- Earlier successful test counts recorded in `security-audit-2026-11-30.md` apply to earlier branch revisions only; they are not evidence for the current Development head.

## 5. Release and governance gates still open

| ID | Severity | Required evidence/action |
|---|---|---|
| GOV-001 | High | Both `main` and `development` report `protected=false`. Configure a repository ruleset/branch protection requiring PR review and successful CI/security checks; prevent force-push/deletion on protected branches. This connector can inspect but cannot change repository protection settings. |
| PROD-001 | High | Inspect effective production configuration after config caching: `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, trusted proxies, secrets outside Git and production log level. |
| PROD-002 | High | Provide encrypted backup policy, off-host retention and access separation; execute and document a restore drill on a disposable environment. |
| PROD-003 | High | Configure centralized error/performance monitoring, alert routing, retention and incident ownership; verify sensitive values are redacted. |
| PROD-004 | Release dependency | Before paid subscriptions are enabled, implement provider-confirmed payments, signed webhook verification, replay protection, idempotent event processing and refund/failure tests. A browser redirect is not proof of payment. |
| QA-001 | Medium | Add real multi-connection/process contention tests on MySQL for stock depletion, duplicate receipts and simultaneous cash-shift opening. Current transactional/unit/feature tests do not prove these races. |
| QA-002 | High | Rehearse all migrations against a sanitized production-like MySQL snapshot; verify backup/restore and rollback behavior before production migration. |
| QA-003 | High | Arrange an independent pre-production security assessment. CI and source review are not a penetration test. |
| OPS-001 | Medium | Verify the host runs `php artisan schedule:run` every minute and supervises queue workers. The repository scheduler registration alone does not provision host cron/supervisor. |
| OPS-002 | Medium | `config/queue.php` currently has `after_commit=false` for the database connection. Before dispatching jobs inside transactions, switch to after-commit behavior or explicitly use `afterCommit()` and test rollback semantics. |
| DEP-001 | Low | Composer reports three abandoned transitive packages: `dragon-code/contracts`, `dragon-code/support`, and `laravel-lang/native-currency-names`. No Composer vulnerability advisory was reported in the previously audited revision; trace their dependency paths and replace only after compatibility tests. |

## 6. Final disposition

**PARTIALLY COMPLETED — NOT APPROVED FOR PUBLIC PRODUCTION.**

No confirmed cross-Tenant data disclosure or direct authorization bypass was established in the source areas reviewed. That is not a guarantee of absence: full dynamic XSS/CSRF testing, production verification, true concurrency tests and independent penetration testing remain outstanding.

This branch contains a focused CI dependency-audit correction. No changes were made to `development` or `main`, and no production deployment or database migration was performed.
