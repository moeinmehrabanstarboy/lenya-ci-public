# STATUS — Assistant 2 / Tools, Actions and Forms

- **STATE:** IMPLEMENTATION AND ASSISTANT-2 QUALITY/SECURITY CHECKS GREEN; FULL INTEGRATION CI BLOCKED BY TWO CORE/A4-OWNED TEST EXPECTATIONS
- **UPDATED:** 2026-12-11
- **REPOSITORY:** `moeinmehrabanstarboy/lenya-ci-public`
- **WORK BRANCH:** `ai-200-assistant-2-tools-forms`
- **LAST CODE-VALIDATED HEAD:** `1921a50176ca69026d8937e8591ead90cca305c0`
- **DEVELOPMENT HEAD OBSERVED:** `04c6eb081b973ffd65ecaa1b2ab4bc76ec98fc81` (read-only; not modified by this work)
- **MAIN HEAD OBSERVED:** `e8a458e96ed9d49595469aaa0a87c5961a044729` (read-only; not modified by this work)
- **INTEGRATION CANDIDATE:** `integration/lenya-ai-four-assistants-2026-12-09` at `b13adc507392a862c30462c43826ded41c9dc9b6`
- **PR #119:** Draft, open, unmerged; head A2 branch → integration candidate
- **PR BASE COMPARISON:** 16 commits ahead / 0 behind; exact merge base is the candidate SHA above; the PR diff is limited to 16 Assistant-2-owned files.
- **A2 MODULE COMPLETION:** 95% — registry, bounded read tools, form drafts, preview/approval/execute lifecycle, idempotency, audit events, authorization checks and independent MySQL concurrency coverage are implemented.
- **MERGE READINESS:** 82% — A2-specific quality/security/payment and SQLite checks pass, but two Core/A4-owned tests fail in the full MySQL suite; candidate-wide SQLite and rendered UI/Core round-trip acceptance remain open.
- **NOT CLAIMED:** No WAMP local run, production model benchmark, 1,000-active-user load/soak, live voice capacity test or backup/restore drill has been completed.

## Delivered

### Tool registry and integrations
- Registry provides 12 versioned, allowlisted tools with strict bounded schemas, fail-closed unknown tools, authorization checks and rate limits.
- Read integrations reuse existing Lenya service/policy boundaries for financial summaries and budgets, workspace audit, vertical reports, projects, manufacturing orders, store/operations inventory, tax submission summaries and payroll run status.
- Store and Operations inventory tools reuse `SharedOperationsService::pageData(..., 'inventory')`; they return bounded warehouse/stock data and retain active tenant, workspace and branch visibility rules.
- Tax submission reader requires `tax_invoices.view`, scopes by tenant/workspace and active branch memberships, and returns operational status summaries only. Taxpayer identifiers, invoice UIDs, payloads, certificates, credentials, snapshots and source document identifiers are excluded.
- Payroll run reader requires `payroll.view` and delegates branch visibility to `PayrollAuthorization::branchScope`; it excludes employee identities, contract details and compensation amounts.
- Existing financial, project, manufacturing and vertical business rules remain in their original domain services; no parallel ledger, inventory, payroll or tax engine was created.

### Actions and Forms
- Action lifecycle persists encrypted arguments/preview/result, snapshot hash, explicit approval, expiry, actor and scoped append-only audit events.
- Execution revalidates the preview and permissions, runs transactionally with row locking and idempotency, and does not repeat completed business writes on retry.
- A changed effective preview invalidates prior approval and returns the Action to `pending_approval`.
- Write tools remain approval-gated and invoke existing `CreateBranch` / `ProjectAccountingService` services.
- Form Registry exposes the supported Branch and Project forms; Draft data is encrypted, partial-field validation and missing fields are supported, and Preview does not execute a write.
- Authenticated HTTP contract test covers tool/form discovery and branch creation: no mutation before approval, explicit snapshot approval, then successful execution.

### Security review
- HTTP form/tool discovery obtains actor, tenant and workspace from authenticated request and active server-side context.
- Core chat constructs its tool context from the authenticated actor and the authorized persisted conversation; request text is not used as an authorization source.
- Provider discovery fails closed without a valid trusted context; active tenant/workspace alignment, tenant membership, workspace membership, role and permission are checked before exposing tools.
- Preview and Execute re-resolve the context and re-check tool permission.
- Inventory reads delegate to existing branch-aware Operations service; tax reads apply active branch scope; payroll reads delegate branch access to PayrollAuthorization.
- The internal tool-catalog discovery marker is used only by the server-side registry; public tool discovery returns the permission-filtered list.
- These checks are a scoped code review, not a penetration test or a substitute for deployment configuration review.

### Concurrency
- MySQL-only concurrency Feature test starts two independent PHP workers behind a barrier against one approved Action.
- The MySQL full suite passed this concurrency test: both workers returned the same completed result, one branch was created and exactly one execution-started/completed event pair was persisted.
- The test performs database cleanup after worker completion. SQLite intentionally skips this MySQL-specific process-concurrency test.

## Latest CI evidence for code HEAD `1921a50176ca69026d8937e8591ead90cca305c0`

- **Source push validation:** run [48714166868](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48714166868) — overall failed only because of the two Core/A4-owned assertions below.
- **PR merge-candidate validation:** run [48714174247](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48714174247) — same two MySQL suite failures on generated merge commit `95a8c58c4a83e338282ee0eb6fba6af32303a1ae`.
- **MySQL 8.4 full Laravel suite:** **1,042 passed, 1 skipped, 2 failed; 7,962 assertions**.
- **A2 SQLite Actions/Forms suite:** **40 passed, 1 skipped, 165 assertions**. The skip is the MySQL-only independent-worker concurrency test.
- **SQLite and MySQL migrations:** migrate and rollback/reapply checks passed.
- **Quality job:** PASS — PHP/static checks, Pint, ESLint, TypeScript, Oxfmt, frontend contract tests and frontend build.
- **Security job:** PASS — Composer audit and npm audit.
- **Payment job:** PASS — payment gateway tests and formatting.
- Earlier run [48710056209](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48710056209) passed on older code HEAD `a0a56856e5444a72253a0b78781af59db0e3ccd9`; it is historical evidence and is not the latest acceptance run.

## Current blockers outside Assistant 2 ownership

The full MySQL suite has two failures in files that are not in PR #119's changed-file set:

1. `tests/Unit/Ai/AiExtensionRegistryTest.php:19`, `test_missing_optional_extensions_are_handled_without_errors`: the test expects the Voice provider list to be empty, but the integration candidate registers `App\\Ai\\Voice\\LocalVoiceProvider`.
2. `tests/Feature/Ai/CoreChatApiTest.php:68`, `test_bootstrap_exposes_protocol_and_runs_without_optional_extensions`: the test expects `tool_extensions=0`, while the candidate has optional providers registered (including Actions and Voice).

These are Core/A4 optional-extension fixture/contract expectations. Assistant 2 has not edited those tests or provider registrations and will not weaken assertions or disable valid providers to conceal the failures. The issue has been posted on PR #119 for the owning maintainers to resolve in their files.

## Remaining acceptance gates

1. Core/A4 owners update their own optional-extension test setup/expectations; rerun the full MySQL suite on the exact new candidate.
2. Run the complete repository SQLite suite on the current candidate. The last known baseline (run 48404101203, 2026-12-09) had 5 errors and 15 failures outside A2 in Project Accounting and shared Financial/Manufacturing/Operations SQLite DECIMAL serialization. That old baseline must be rechecked; it is not represented as a current A2 failure or a current pass.
3. Verify full Core Chat → tool invocation → citations/history/replay and rendered A4 UI form/action round-trip on the combined candidate.
4. Owner completes local WAMP verification; production runtime/model benchmarks, 1,000-user load/soak, live voice capacity and backup/restore drills remain separate unexecuted operational gates.

## Branch safety and handoff

- No merge, rebase or force-push to `development` or `main` was performed.
- `development` and `main` were read-only during this work; their observed SHAs are recorded above.
- No branches were deleted.
- PR #119 remains Draft, open and unmerged, targeting only the integration candidate. Its diff is 16 files ahead / 0 behind that base. Do not merge/rebase the full divergent historical A2 branch into development or main.
- Do not mark the PR ready or merge it while the external test failures and candidate acceptance gates remain open.
- After all gates pass, hand the PR back for review. Owner local verification and explicit approval are required before promotion.
