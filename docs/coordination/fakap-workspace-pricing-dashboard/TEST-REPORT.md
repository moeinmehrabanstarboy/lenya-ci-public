# Fakap — Test and Validation Report

Report date: 2026-12-13 23:06 UTC

## Validation target

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Feature source SHA: 1167f8ccd57bb040970bd6517a8212b99c0c18f3
- PR #141: open; feature -> development; not merged.
- PR base / development SHA: b9a4b3f635aa04f77ce4ef4f700ce9f7ab8b3738
- Main SHA: e8a458e96ed9d49595469aaa0a87c5961a044729 (unchanged).
- Latest development was synchronized through PR #148 (merge commit e62926a).

## Fresh workflow state for exact source SHA 1167f8ccd57bb040970bd6517a8212b99c0c18f3

| Workflow | Run ID | Latest observed state |
|---|---:|---|
| tests (SQLite/static/frontend) | 49176570443 | PENDING |
| operations MySQL 8.4 | 49176570490 | PENDING |
| security dependency audit | 49176570441 | QUEUED |
| Assistant 1 non-Moadian suites | 49176570483 | PENDING |
| Assistant 2 validation | 49176570410 | PENDING |
| Vandar/payment gateway | 49176570390 | QUEUED |
| Assistant 3 memory/RAG | 49176570414 | IN_PROGRESS |
| Assistant 2 frontend format | 49176570412 | PENDING |
| Jack frontend formatter | 49176570583 | SKIPPED by branch conditions, not a failure |

## Failure found and corrected

Run 49176055987 on source SHA 6264773 completed with failure at the `Run static quality checks` step. The failure was specifically PHP Pint import ordering in:
- database/migrations/2026_12_13_140000_create_shared_workspace_subscription_catalog.php
- routes/growth.php

No PHPUnit, MySQL or frontend build failure was reported by that run because static quality exited before those later steps. Corrective commits:
- 092a56b: sorted the new migration's App/Illuminate imports.
- 1167f8c: sorted GrowthPlanCatalogController among the Growth route imports.

Fresh runs for 1167f8c are the current acceptance source. Do not reuse the previous SHA's PASS statuses for the new source head.

## Earlier validations (historical only; not current-head acceptance)

On SHA 6264773, the following separate workflows completed successfully:
- security dependency audit, run 49176056013
- Assistant 3 memory/RAG, run 49176055957
- Assistant 1 non-Moadian feature suites, run 49176056048
- Assistant 2 frontend format, run 49176055999
- payment gateway, run 49176056047

The tests run 49176055987 failed at static PHP formatting. Operations MySQL run 49176056033 was cancelled after the branch advanced. These results are not treated as exact-current-head acceptance.

## Coverage added

- Owner-specific personal Workspace and Personal Finance access across Tenant switching.
- Idempotent personal Tenant/Workspace provisioning and ambiguous legacy-owner preflight.
- Business Workspace count/selection including archived spaces and exclusion of foreign memberships.
- Explicit downgrade selection, invalid foreign Tenant IDs and owner-only downgrade route.
- Paid upgrade reconciliation preserving prior owner selection.
- Profile-family enforcement at route/service level, including manufacturing, contracting and AI actions/forms.
- Platform admin plan configuration allowlist, finite capacity, optional quotas, legacy plan exclusion, active subscriber lock and uncertain-payment lock.

## Browser and local execution limits

The repository's Assistant 4 browser job is conditionally limited to Assistant 4 branches; for Fakap it is skipped by workflow condition. No Fakap-specific browser/responsive workflow has been observed. The exact responsive/RTL/scroll/accessibility review remains TODO.

The shell environment could not establish a local repository checkout. Therefore local PHPUnit, MySQL, TypeScript, ESLint/Oxfmt, production build and browser test results are not claimed. GitHub Actions are used for remote validation; owner local acceptance is still required.

## Acceptance conditions before merge

1. All required exact-head jobs pass on the final source candidate.
2. Inspect every failed log and rerun after corrections.
3. Confirm MySQL migrations, full tests and rollback/reapply.
4. Confirm payment signatures/idempotency and tenant/workspace selection tests.
5. Review the final PR diff against current development.
6. Merge PR #141 only after explicit owner approval.
7. Leave main untouched until local acceptance.
