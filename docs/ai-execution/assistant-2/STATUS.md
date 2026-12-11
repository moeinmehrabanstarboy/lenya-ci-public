# STATUS — Assistant 2 / Tools, Actions and Forms

- **STATE:** IMPLEMENTATION AND DEDICATED VALIDATION GREEN; DRAFT INTEGRATION PR OPEN
- **UPDATED:** 2026-12-11
- **REPOSITORY:** \`moeinmehrabanstarboy/lenya-ci-public\`
- **WORK BRANCH:** \`ai-200-assistant-2-tools-forms\`
- **CODE HEAD:** \`a0a56856e5444a72253a0b78781af59db0e3ccd9\`
- **DEVELOPMENT HEAD OBSERVED:** \`e2c9d4825e8662f03d1b7064074656503aa83258\` (read-only; not modified by this work)
- **MAIN HEAD OBSERVED:** \`e8a458e96ed9d49595469aaa0a87c5961a044729\` (unchanged by this work)
- **INTEGRATION CANDIDATE:** \`integration/lenya-ai-four-assistants-2026-12-09\` at \`b13adc507392a862c30462c43826ded41c9dc9b6\`
- **PR #119:** Draft, open; head A2 branch → integration candidate; no merge performed
- **PR #84:** original Draft PR to development, preserved
- **PR #89:** closed/merged into the integration candidate on 2026-12-09 at its earlier A2 snapshot; PR #119 is the new reviewed delta
- **BRANCH COMPARISON VS CANDIDATE:** 10 commits ahead / 565 behind; diverged; merge base \`50a07079a574fcf98d21d4b8d136b0cd444a4c86\`. Only the 11 files listed in PR #119 are in the current delta. Do not merge/rebase the full divergent branch history.
- **MODULE READINESS:** 95% — A2 registry, tools, forms, API, action lifecycle, approval, idempotency, audit and MySQL concurrency test are implemented and dedicated CI is green. Remaining module scope is limited to candidate/UI contract verification and any additional forms/tools accepted through the existing module boundaries.
- **INTEGRATION READINESS:** 82% — the A2 HTTP contract and Candidate PR are ready for review; rendered A4 UI/Core Chat/Citation/History round-trip and the cross-module SQLite baseline still need candidate-level validation.
- **NO CAPACITY CLAIM:** no WAMP/local run, live production model run, 1,000-active-user load/soak test, production voice benchmark or backup-restore drill has been completed.

## Delivered and preserved

### Tool Registry and real integrations
- Registry exposes 12 versioned, allowlisted tools with strict bounded input/output schemas, fail-closed unknown tools, authorization checks and rate limits.
- Read tools use existing Lenya service/policy boundaries for financial summaries/budgets, workspace audit, vertical operational reports, projects, manufacturing orders, store/operations inventory, tax submission summaries and payroll run status.
- New inventory tools reuse \`SharedOperationsService::pageData(..., 'inventory')\`; they return bounded warehouse/stock data and preserve existing tenant/workspace/branch scope.
- New tax tool requires \`tax_invoices.view\`; it returns only status counts and limited operational metadata, not taxpayer IDs, invoice UIDs, payloads, certificates, credentials or snapshots.
- New payroll tool requires \`payroll.view\` and delegates branch visibility to \`PayrollAuthorization::branchScope\`; it does not expose employee names, contracts, salary, gross/net compensation, tax or insurance amounts.
- Existing financial/reporting/project/manufacturing tools continue to use their existing services. No business ledger, inventory, payroll or tax rules were duplicated.

### Actions and Forms
- Action lifecycle persists encrypted arguments/preview/result, snapshot hash, explicit approval, expiry, actor and scoped append-only audit events.
- Execution revalidates the preview and Permission, runs transactionally with row locking, and returns the completed result on retry rather than repeating the business write.
- Changes to the effective preview invalidate old approval and return the Action to \`pending_approval\`.
- Real Write tools remain approval-gated and call existing \`CreateBranch\` / \`ProjectAccountingService\` services.
- Form Registry exposes two supported forms (branch and project); Draft data is encrypted, partial-field validation and missing fields are supported, and preview never executes a Write.
- HTTP contract test covers authenticated tool/form discovery and branch creation over \`/api/ai/v1\`: no mutation before approval, explicit snapshot approval, then successful Execute.

### Concurrency
- Added a MySQL-only concurrency Feature test and an independent PHP worker.
- Two workers are released behind a barrier and execute the same approved Action concurrently.
- MySQL result: the concurrency test passed; only one branch was created and only one \`execution.started\` / \`execution.completed\` pair was persisted.
- Test cleanup truncates state after the independent workers finish. SQLite skips this test by design; this is not represented as a SQLite concurrency pass.

### Security and dependency fixes
- Composer dependency patches were taken selectively from the verified security-fix state already present in development; only \`composer.json\` and \`composer.lock\` were transferred.
- Composer audit and npm audit both pass on the final code head.
- Security and validation workflows now execute on the A2 branch and integration-candidate PR base; npm audit runs independently of Composer audit.
- Changed-file frontend formatter excludes Composer/npm lock/config files that Oxfmt intentionally ignores. No product UI source was modified in this A2 delta.

## Latest CI evidence — exact code HEAD

- **Final validation run 48710056209 — PASS:** https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48710056209
  - All four jobs passed: MySQL, Security, Quality and Payment.
  - MySQL 8.4 full Laravel suite: **713 passed, 1 skipped, 5,344 assertions**.
  - \`ActionLifecycleConcurrencyTest\`: **PASS** in the MySQL full suite.
  - MySQL latest migrations rollback/reapply: PASS.
  - A2 SQLite Action/Forms suite: **40 passed, 1 skipped, 165 assertions**. The one skip is the MySQL-only independent-worker concurrency test.
  - SQLite migration rollback/reapply: PASS.
  - PHP static analysis/lint, Pint, ESLint, TypeScript, Oxfmt, frontend contract tests and frontend build: PASS.
  - Composer and npm dependency audits: PASS.
  - Payment gateway tests and payment formatting: PASS.
- **Pint workflow:** run 48710056215 — PASS; no automatic formatting commit was required.
- Earlier security-fix validation and earlier code-head runs are retained in GitHub Actions history; the final run above is the acceptance evidence for this code head.

## Known cross-module / product-level gates — not claimed as A2 failures or passes

- The last full-repository SQLite baseline recorded on 2026-12-09 was run 48404101203: **710 tests, 5,360 assertions, 5 errors, 15 failures, 13 skipped**. Failures were outside A2-owned tests: Project Accounting validation/audit errors and shared Financial/Manufacturing/Operations SQLite DECIMAL serialization assertions. This baseline predates the final A2 changes and has not been rerun on the current Candidate; it remains a cross-module integration gate, not a reason to weaken tests or change another assistant's services.
- Candidate-level Core Chat → tool invocation → citations/history/replay and rendered A4 UI form/action round-trip still need verification against the complete integration candidate.
- Local WAMP verification remains for the owner.
- Model quality/Tool Calling benchmark, production runtime, 1,000-active-user load/soak, voice capacity, and restore/failover tests remain unexecuted. No related capacity or production-readiness claim is made.

## Branch safety

- No merge, rebase or force-push to \`development\` or \`main\` was performed.
- \`main\` remained at \`e8a458e9...\` in the latest observed check. Development has advanced independently; this branch did not write to it.
- Branches were not deleted.
- PR #119 is Draft and targets only the integration candidate. It is not merged.
- PR #84 remains Draft and unchanged. PR #89 remains the earlier merged candidate integration.

## NEXT ACTION

1. Complete Candidate-level verification of Core Chat/tool/citation/history/replay and A4 rendered form/action flows while PR #119 remains Draft.
2. Keep the known full-repository SQLite failures with their owning modules; coordinate fixes with those owners and rerun the complete candidate matrix.
3. Hand the Draft PR to the integration reviewers. Do not merge to development or main until the owner completes local WAMP verification and explicitly approves.
4. After approval, the owner performs the final local pull/test step. Do not send a pull command before that approval.
