# Lenya — Security and QA reassessment (2026-12-01)

## Disposition

**Repository QA baseline: PASS. Public-production readiness: NOT APPROVED.**

This reassessment is based on the current `development` code and completed GitHub Actions evidence. It is not a production-host inspection, live penetration test, WAMP runtime run, or production database migration rehearsal.

## 1. Verified CI evidence

Application-code commit: `a1c070ae0840da957df9d0d0de2db1fd0ba7d11e`  
Current development head after documentation-only delivery and QA report commits: `4f65c256a3f33b842366c5734db5114a9aa3ebec`.

| Workflow | Run | Result | Verified evidence |
|---|---:|---|---|
| Standard Laravel / frontend CI | [46708965472](https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46708965472) | Success | 258 Laravel tests, 1,753 assertions; 105 Frontend contract tests, 0 failures; TypeScript/format checks and Vite production build completed |
| MySQL 8.4 integration | [46708965310](https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46708965310) | Success | 258 tests, 1,753 assertions against the MySQL 8.4 job environment |
| Dependency vulnerability audit | [46708965277](https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46708965277) | Success | Composer reports no security vulnerability advisories; npm audit reports 0 vulnerabilities |

The three runs above tested the application code at `a1c070a`. The subsequent commits `8ef6be5` (stage delivery report) and `4f65c25` (this security reassessment) changed documentation only; no application code changed after the verified CI run.

## 2. Controls observed in source

### Tenant isolation and authorization

- Active Tenant selection is checked against the authenticated user's membership; stale/non-member selections are not accepted.
- Tenant scopes fail closed without active context, and tenant-owned model write/delete paths reject absent or mismatched context.
- Workspace membership, role, owner-only administration, plan entitlements and read-only state are enforced server-side. UI visibility is not the authorization boundary.
- Workspace summaries are scoped to active memberships rather than exposing every Workspace in a Tenant.
- Composite database constraints enforce key Tenant/Workspace/Organization/Branch relationships.

### Authentication, invitation and session lifecycle

- Fortify registration/password-reset endpoints and sensitive Workspace mutations have explicit route throttles.
- Password-reset responses are normalized to reduce account enumeration; password changes/reset invalidate stale sessions through the current session strategy.
- Invitation tokens are random, stored as SHA-256 hashes, expire after 72 hours, are single-use, and acceptance checks the matching normalized email transactionally.
- Invitation previews mask Workspace/Tenant/inviter details until the authenticated email matches the invitation.

### Finance and shared operations

- Monetary amounts use exact decimal handling and explicit currencies; posted ledger entries use immutable/reversal-oriented behavior.
- Financial and Shared Operations writes use tenant/workspace authorization, database transactions, idempotency controls and audit records.
- Operations tests cover inventory, purchasing/receipts, returns, sales/POS, cash shifts, ledger linkage and invalid cross-Workspace references.
- The MySQL 8.4 workflow passes on the current application revision. True independent multi-process contention is not covered by that result and remains a separate release gate.

### Audit and dependency integrity

- Audit events use scoped subjects and allow-listed metadata; normal application paths cannot update/delete recorded events, including through query-builder paths.
- Dependency audit installs from the committed npm lockfile using `npm ci --ignore-scripts`, and runs against pushes and pull requests targeting both `main` and `development`.
- Latest audit: Composer has no vulnerability advisories; npm reports zero vulnerabilities. The previously noted abandoned transitive Composer packages remain a maintenance review item, not an active vulnerability finding.

## 3. Queue and mail review

- The current repository tree has no application Job classes or queued listeners.
- Workspace invitation creation persists the invitation and audit event inside a database transaction, then sends `WorkspaceInvitationNotification` synchronously after that transaction has committed. The notification does not implement `ShouldQueue`; this current path does not enqueue a job against uncommitted invitation state.
- Queue connections still default to `after_commit=false`. Any future queued job/notification dispatched from a transactional service must use after-commit behavior and have commit/rollback regression tests.
- `.env.example` intentionally defaults to `MAIL_MAILER=log`. It must not be mistaken for production email delivery. A production deployment must configure a real mail transport and verify registration verification, password reset and invitation delivery in actual recipient mailboxes/provider logs.
- The worker/supervisor, scheduler and production mail transport were not available for inspection in this repository-only review. These checks are tracked in issue #27.

## 4. Open release and governance gates

| Gate | Status | Required evidence/action |
|---|---|---|
| Branch protection | Open — issue #26 | Earlier branch listing exposed `protected=false` for `main` and `development`. The available GitHub integration cannot inspect/change the full ruleset endpoint (403). Repository owner must configure required PR review, `tests` / `security-audit` checks, and block force-push/deletion; verify in Settings. |
| Production environment | Open | Verify `APP_ENV=production`, `APP_DEBUG=false`, HTTPS/trusted proxy behavior, secure cookies, secrets outside Git and production log redaction after config caching. |
| Mail delivery | Open — issue #27 | Configure SMTP/API mail transport and prove registration verification, password reset and invitations arrive. Keep local `MAIL_MAILER=log` default for development. |
| Queue/scheduler operations | Open — issue #27 | Provision queue workers and host scheduler if enabled; any future transactional queued work must be after-commit and tested. |
| Backups and recovery | Open | Define encrypted off-host backups and access separation; execute and document a restore drill on a disposable environment. |
| Monitoring and incident response | Open | Configure centralized error/performance monitoring, alert routing, retention, access controls and incident ownership. |
| Concurrency | Open | Add independent MySQL connections/processes for simultaneous stock depletion, duplicate receipt and cash-shift opening. |
| Migration rehearsal | Open | Rehearse all migrations against a sanitized production-like MySQL snapshot; verify backup/restore and rollback behavior. |
| Browser/accessibility QA | Open | Complete supported-browser responsive, keyboard and screen-reader testing. Contract tests and production build are not browser E2E/accessibility certification. |
| Independent security assessment | Open | Obtain an independent pre-production security assessment/penetration test proportionate to tenant and financial data. |
| Payment provider | Deferred release dependency | Before paid plans are enabled, implement provider-confirmed payments, signed webhook verification, replay protection, idempotent event processing and refund/failure tests. |

## 5. PR integration decision

- PR #28 was closed as superseded after its safe security workflow change was ported into development; the updated reassessment is recorded here.
- PR #29 remains Draft and is not safe to merge: its changes replace backend-connected Workspace Operations pages with local prototype state and weaken Hospitality reservation guest-count/state validation.
- PR #5 remains Draft/stale and overlaps existing vertical UX integration; rebase and review only isolated missing vertical UX changes.
- PR #6 is stale/conflicted; the core tenant switcher/onboarding behavior is already present in development, and its obsolete Personal Finance demo remains intentionally excluded.
- Previously merged PRs #7, #10, #11, #12 and #13 are already in development.

## 6. Final assessment

The current repository CI baseline is green: Laravel, Frontend contracts, production asset build, MySQL 8.4 and dependency audits passed at the recorded application commit. No confirmed cross-Tenant disclosure or direct authorization bypass was established in this source review. That is not a guarantee of absence and does not replace independent security testing.

**Do not describe Lenya as publicly production-ready until the open release gates above have evidence.** No production deployment, production migration, WAMP-local execution, real mail delivery, backup restoration, external penetration test or browser/screen-reader certification was performed as part of this reassessment.

## Addendum — 2026-12-03

- The workspace member page's audit feed now distinguishes member-directory access from full audit access. A role with `members.view` receives only member, invitation and custom-role events; financial, subscription, branch and ownership events require the reserved `audit.view` permission.
- `audit.view` is granted to built-in Workspace owners and administrators and is intentionally excluded from the custom-role permission catalog. The query also applies explicit Tenant and Workspace filters.
- A feature regression test verifies that a custom members-view-only role cannot see financial, subscription or ownership events, while a built-in administrator can. The test has been added but has not been executed locally or by a GitHub Actions runner in this environment.
