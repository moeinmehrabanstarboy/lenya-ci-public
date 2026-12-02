# Lenya — Three-assistant delivery consolidation (2026-12-01)

## Executive disposition

The three workstreams have substantial implementation already integrated into `development`. This is an integration and QA handoff, not a declaration that Lenya is production-ready. Open Draft PRs were reviewed; none was safe to merge wholesale because they are stale, conflicted, duplicate already integrated work, or would replace live backend-connected pages with prototype-only state.

## Stage 1 — Core platform and multi-tenancy

**Integrated in development.**

- Tenant membership and active-tenant resolution, fail-closed tenant scopes, tenant-aware authorization, workspace membership capabilities and role boundaries.
- Personal and business Workspaces, Organization and Branch ownership/consistency, tenant switching, onboarding progression and workspace summaries limited to active memberships.
- Invitations with hashed tokens, 72-hour expiry, same-email acceptance, revocation and audit events.
- Subscription plans, tenant-owner plan changes, entitlement/quota enforcement and read-only handling for over-quota business workspaces.
- Session/password-reset hardening, Fortify sensitive-route limits and append-only audit controls.

Primary integration history includes Core Platform PR #10, session/subscription security PR #12 and organization locale defaults PR #13. These are already merged; do not merge them again.

## Stage 2 — Shared finance and shared business operations

**Integrated and CI-verified on the current application revision.**

- Shared financial accounts, exact-decimal ledger entries and reversals, categories, cost centers, budgets, reports, audit events and authorization.
- Personal Finance uses the real Tenant/Workspace finance services and ledger; the obsolete standalone demo branch is not the active implementation.
- Shared Operations backend supports tenant/workspace-scoped parties, catalogue, warehouses, stock movement, purchasing/receipts, returns, sales/POS and cash-shift workflows with transactions, idempotency, ledger linkage and audit coverage.
- Final verification on application-code commit `a1c070ae0840da957df9d0d0de2db1fd0ba7d11e`: 258 Laravel tests passed (1,753 assertions), 105/105 Frontend contract tests passed, and the same 258 tests passed on MySQL 8.4. The Vite production build completed successfully.

Primary integration history includes Shared Operations Backend PR #7 and the finance/core platform changes already in development.

## Stage 3 — Business vertical UX

**Prototype UX integrated with explicit boundaries.**

- Store, Restaurant, Gaming Center and Hospitality navigation/pages and the associated UX contract tests are present in development; the workstream integration record lists 21 interactive prototype pages.
- A prototype page is not evidence that a real booking, hotel reservation, payment, stock movement, device control, or ledger write is connected. Only the backend-connected routes/services actually implemented in the repository should be described as live.
- Shared Operations workspace pages must remain connected to their Laravel/Inertia controllers and services. Do not replace them with local-only mock state.
- The current WorkspaceCard exposes only server-resolved capabilities; the financial reports entry point is now shown when `canViewReports` is granted.

Business UX PR #11 is already merged. Draft PR #29 is not safe to merge as-is: it replaces live Workspace Operations pages with local prototype state and weakens Hospitality reservation guest-count/state validation. Draft PR #5 is heavily behind development and overlaps the existing UX integration; it must be split/rebased and reviewed path-by-path before any further integration. The older Core Workspace PR #6 is stale and its core switcher/onboarding work is already present; the obsolete Personal Finance demo remains intentionally excluded.

## Stage 4 — Security, QA and release controls

**Source-level controls and CI improvements are integrated; production assurance remains open.**

- Security audit workflow now triggers for pushes and pull requests targeting both `main` and `development`, and uses the committed npm lockfile with `npm ci --ignore-scripts` (development commit `e18b861170c66d093b66d23d596d70edb5502282`).
- Tenant isolation, capability-based authorization, invitation privacy, session invalidation, sensitive-route throttling, audit integrity, decimal accounting and idempotent operations have corresponding source controls and automated tests.
- The audit regression test now detaches the actor's restrictive tenant membership before testing audit actor anonymization; it preserves the database's intended foreign-key restriction rather than weakening the schema.
- All three required workflows passed on application-code commit `a1c070ae0840da957df9d0d0de2db1fd0ba7d11e`: [tests #46708965472](https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46708965472), [operations-mysql #46708965310](https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46708965310), and [security-audit #46708965277](https://github.com/moeinmehrabanstarboy/lenya-project/actions/runs/46708965277). Composer reported no vulnerability advisories and npm audit reported 0 vulnerabilities. The two commits after `a1c070a` changed documentation only; the current `development` head is `4f65c256a3f33b842366c5734db5114a9aa3ebec`.

### Remaining release gates

1. Configure and verify repository branch rules for both `main` and `development`: require PR review and successful `tests` / `security-audit`, and block force-push/deletion. This connector cannot change repository protection settings; tracked in issue #26.
2. On the production host, verify `APP_ENV=production`, `APP_DEBUG=false`, HTTPS/trusted proxy behavior, secure cookies, secrets, log redaction, monitoring and alert routing.
3. Configure a real mail transport instead of the local `MAIL_MAILER=log` default. Verify registration verification, password reset and invitation messages by actual delivery.
4. The current repository contains no queued Job classes or queued listeners. Workspace invitation notifications are synchronous and sent after the invitation-creation DB transaction commits. Queue connections still default to `after_commit=false`; any future queued work dispatched inside a transaction must be deferred until commit and have rollback/commit regression coverage. Tracked with mail/queue deployment checks in issue #27.
5. Perform true multi-process / multi-connection MySQL contention tests for stock depletion, duplicate receipt and concurrent cash-shift opening.
6. Rehearse migrations against a sanitized production-like MySQL snapshot; prove backup/restore and rollback procedures.
7. Complete browser, responsive, keyboard and screen-reader testing on the supported browsers.
8. Obtain an independent pre-production security assessment. CI and source review are not a penetration test.
9. Before enabling paid subscriptions, integrate provider-confirmed payments, signed webhook verification, replay protection, idempotent processing and refund/failure tests.

## Open PR disposition

| PR | Workstream | Decision |
|---|---|---|
| #5 | Shared Operations / vertical UX | Keep unmerged; stale and overlapping prototype work must be split and reviewed |
| #6 | Core Workspace / Personal Finance UX | Superseded in core behavior; keep obsolete demo excluded; no wholesale merge |
| #28 | Security QA final review | Closed as superseded after the security workflow change and refreshed QA report were ported to development |
| #29 | Business UX review | Do not merge as-is; it regresses live Operations integration and Hospitality validation |

Already-merged PRs #7, #10, #11, #12 and #13 remain part of development and require no re-merge.

## Change and evidence boundary

This consolidation was performed against the GitHub repository through repository operations. No local WAMP server, production database, mail provider, queue worker, browser, screen reader or external penetration-test environment was available. No production deployment or production migration was performed. Any claim beyond repository source and recorded GitHub Actions evidence would be unsupported.
