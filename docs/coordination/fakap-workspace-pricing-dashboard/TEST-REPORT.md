# Fakap — Test and Validation Report

Report timestamp: 2026-12-13 16:27 -08:00 (2026-12-14 00:27 UTC).

## Validation target

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Validated application source SHA: 4166921daa5d6c04bd71a8f7700c9e5d815d3787
- PR #141: open, feature -> development, not merged.
- Development SHA: 9fa5dc1f17e243845979df6fa1a669ed09770ac8
- Main SHA: e8a458e96ed9d49595469aaa0a87c5961a044729 (unchanged).

## Exact-head GitHub Actions

| Workflow | Run ID | Result |
|---|---:|---|
| tests (SQLite/static/frontend/build) | 49184182684 | SUCCESS |
| Fakap workspace browser | 49184182700 | SUCCESS |
| operations MySQL 8.4 | 49184182749 | SUCCESS |
| assistant-2 validation (SQLite/quality/payment/MySQL) | 49184182713 | SUCCESS |
| payment gateway | 49184182680 | SUCCESS |
| security audit | 49184182756 | SUCCESS |
| assistant 1 non-Moadian regression | 49184182704 | SUCCESS |
| assistant 3 Memory/RAG | 49184182739 | SUCCESS |
| assistant 2 frontend formatter | 49184182710 | SUCCESS |
| Jack frontend formatter | 49184182725 | SKIPPED by branch condition; not required for Fakap |

## Test counts and results

- Main SQLite Laravel suite: 1,213 passed, 0 failed, 13 skipped; 10,121 assertions.
- SQLite purchase/receipt integrity, workflow regression and migration rollback/reapply: passed.
- SQLite Loyalty regression: 8 passed, 57 assertions.
- Fakap Playwright: 7 tests, 7 passed, 0 failed, 0 cancelled, 0 skipped. Coverage includes dashboard/filter behavior, persistent personal space, collaborative/archive distinctions, mobile scroll overflow, desktop Axe accessibility, plans and finite quota display.
- Operations MySQL 8.4 full Laravel suite: 1,212 passed, 0 failed, 1 skipped; 9,588 assertions. Migrations succeeded and the three new Fakap migrations rolled back and reapplied successfully.
- Assistant 2 MySQL 8.4 full Laravel suite: 1,212 passed, 0 failed, 1 skipped; 9,588 assertions. Migrations succeeded and the three new Fakap migrations rolled back and reapplied successfully.
- Assistant 1 regression: 124 passed, 865 assertions; its SQLite migrations rolled back/reapplied.
- Assistant 2 SQLite/regression: 67 passed, 402 assertions. Actions/Forms, receipt integrity, migration rollback/reapply, static quality, frontend contracts and build all passed.
- Assistant 3 Memory/RAG: 38 passed, 300 assertions, including private/workspace isolation, ingestion/retrieval/citations, retention/pruning and migration checks.
- Vandar payment integration: 42 passed, 241 assertions; payment formatting passed.
- npm audit reported 0 vulnerabilities; Composer audit also passed.
- PHP static checks/Pint, ESLint, TypeScript/Wayfinder generation, Oxfmt, OpenAPI lint, frontend contract tests and production frontend build all passed.

## Relevant job IDs

- Main SQLite/static/build job: 151303853768.
- Fakap browser job: 151303852869.
- Operations MySQL job: 151303959707.
- Assistant 2 MySQL job: 151303950731.
- Assistant 2 quality job: 151303950312.
- Assistant 2 payment job: 151303950695.
- Vandar payment job: 151303852430.
- Security audit job: 151303852787.
- Assistant 1 job: 151303852480.
- Memory/RAG job: 151303853112.

## Fixes discovered during validation

- The desktop Axe check initially observed text while the dashboard reveal animation was between opacity states, producing temporary contrast failures. The test now waits for the account bar's final visible state before measuring. Production colors and WCAG criteria were not weakened.
- The browser test file was formatted with Oxfmt after the initial static-quality run reported formatting only. Subsequent exact-head Static Quality and formatter workflows passed.
- A temporary duplicate Fakap browser job was added to the general tests workflow, then removed after confirming the dedicated fakap-workspace-browser workflow already covers this branch. The final workflow design runs one Fakap browser job only.
- Earlier MySQL runs on older commits were cancelled while the complete test suite was running and had cleanup errors. The exact-head Operations and Assistant 2 MySQL runs on 4166921 both completed successfully, including rollback/reapply; the old cancelled-run errors are not current failures.

## Browser and local execution limits

The Fakap Playwright job renders the actual dashboard and plans React components through a dedicated fixture harness. It is not a full authenticated Laravel browser session and does not provide pixel-perfect screenshot comparison. Tablet visual review and owner inspection of real-app RTL/empty/error/loading states remain manual acceptance items.

GitHub Actions performed remote CI. A local checkout and local developer-machine execution were not available in this execution environment; local PHPUnit/MySQL/TypeScript/build/browser execution is not claimed. The project owner's local acceptance remains required before main release.

## Acceptance state

- The validated application code on source SHA 4166921 has passed all applicable remote CI and security workflows.
- PR #141 remains open and not merged. The repository instructions require explicit owner approval before merge.
- Main remains untouched pending owner local acceptance and release approval.

## Contracting party-directory 403 regression — exact head

**Source head:** `61c45a5b5e1b9bbd516a5c5987add2d7d561d6ad`

### Added regression coverage
`WorkspaceProfileFamilyEnforcementTest::test_contracting_workspace_can_open_and_manage_party_directory_without_access_to_inventory_routes` verifies:
1. A contracting.company Workspace can GET `/workspaces/{id}/operations/parties` using its Projects entitlement.
2. The Inertia page receives the party paginator but no product, warehouse or account datasets.
3. The owner can create a customer record in that same Tenant/Workspace.
4. The same Workspace still receives 403 for `/operations/inventory`.

### Exact-head CI results
| Workflow | Result |
|---|---|
| Tests / SQLite | 1,216 passed; 13 skipped; 10,164 assertions |
| SQLite migration rollback/reapply | Passed |
| Static quality / PHP Pint / ESLint / TypeScript / Oxfmt | Passed |
| OpenAPI lint / frontend contracts / frontend build | Passed |
| Fakap Playwright | 7 passed; 0 failed |
| Assistant 2 MySQL 8.4 | 1,215 passed; 1 skipped; 9,631 assertions; rollback/reapply passed |
| Operations MySQL 8.4 | 1,215 passed; 1 skipped; 9,631 assertions; rollback/reapply passed |
| Security audit | Passed |
| Assistant 1 regression | Passed |
| Assistant 3 Memory/RAG | Passed |
| Vandar payment | Passed |
| Assistant 2 frontend formatter | Passed |

Run IDs: Tests `49195042432`; Fakap Browser `49195042445`; Assistant 2 `49195042450`; Operations MySQL `49195042417`; Security `49195042426`; Assistant 1 `49195042449`; Assistant 3 `49195042443`; Vandar `49195042421`; frontend formatter `49195042436`.

No local developer-machine test is claimed. The owner must still verify the page locally before accepting the feature. PR #141 remains open and unmerged; main remains unchanged.
