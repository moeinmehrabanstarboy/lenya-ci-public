# Fakap — Test and Validation Report

Report date: 2026-12-13

## Exact-head PR validation

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Feature head: 52fae35bb98de506bb8ee0b6d01b8349999c1d54
- PR: #141 — feature branch to development
- PR base: 1ac086a63dce1778ef6fe0be3124e0c0b5501a88
- PR state: open; not merged.
- Main SHA: e8a458e96ed9d49595469aaa0a87c5961a044729 (unchanged).

| Workflow / validation | Latest observed status | Evidence |
|---|---|---|
| Security dependency audit | PASS | Run 49170140122 completed successfully |
| Assistant 3 memory/RAG | PASS | Run 49170140089 completed successfully |
| Assistant 2 security sub-job | PASS | Run 49170140102, security job completed successfully |
| Assistant 2 full validation | IN_PROGRESS | Run 49170140102; quality, MySQL and payment jobs were running |
| Assistant 1 non-Moadian suites | IN_PROGRESS | Run 49170140059 |
| Main tests / full SQLite suite | PENDING | Run 49170140144 had not started a job when last checked |
| Vandar payment suite | IN_PROGRESS | Run 49170140113 |
| Operations MySQL 8.4 | IN_PROGRESS | Run 49170140097 |
| Jack frontend format | SKIPPED | Workflow condition; not a failure |
| Browser/responsive suite | NOT RUN | No browser workflow for this feature was observed yet |

Earlier failed exact-head runs exposed and prompted fixes for:
- Missing explicit workspace retention in an old DataExchange downgrade fixture.
- Outdated plan-page expectations for the old personal/business/growth catalogue.
- Missing Audit metadata allowlist entries for retained/read-only workspace IDs and quota details.
- Shared Operations rejecting the project domain's party primitive.
- AI project form tests using a commercial fixture instead of a contracting profile.

Those failures were corrected in later commits. Their historical results are not counted as passes. The latest exact-head workflows above are the source of truth.

## Additional targeted coverage added

- Permanent owner-specific personal Workspace and Personal Finance access across Tenant switching.
- Idempotent personal Tenant/Workspace provisioning.
- Business Workspace count/selection including archived spaces.
- Explicit downgrade selection, invalid foreign Tenant IDs and owner-only downgrade route.
- Paid upgrade reconciliation preserving the prior owner selection and filling additional capacity.
- Profile-family enforcement at route and service layers, including manufacturing, contracting and AI actions/forms.
- Published-plan checkout checks at controller and payment-adapter layers.

## Local validation limitation

A local checkout could not be established because the execution environment could not resolve github.com from its shell. Consequently:
- Local PHPUnit, MySQL, TypeScript, ESLint/Oxfmt, frontend build and browser tests are not claimed as run.
- GitHub Actions are being used for exact-head remote validation.
- Do not copy PASS results from older SHAs to the current feature head.

## Acceptance criteria before merge

1. All required exact-head GitHub Actions checks complete successfully.
2. Inspect every failed job log and rerun after fixes.
3. Run MySQL migrations and full tests on the final merge candidate.
4. Confirm payment signatures/idempotency and tenant/workspace selection tests.
5. Review the final PR diff for unrelated files and regressions.
6. Merge PR #141 to development only after green checks.
7. Do not update main until owner local acceptance.
