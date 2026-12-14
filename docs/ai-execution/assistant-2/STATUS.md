# Current Development Status — Assistant 2 / Tools, Actions and Forms

## Integration update — 2026-12-12 — Project period report and backend risk enforcement

- **Active repository/branch:** `moeinmehrabanstarboy/lenya-ci-public` / `development`. This reflects the current owner instruction; historic references below to the original A2 source branch and PRs are preserved as history only.
- **Latest development HEAD at this checkpoint:** `37981e9d2ec66a99ea3d38d6e5c808adbfa4252c`.
- **Latest behavior-changing test SHA:** `453f3598783d793e6899cba69043e4076a212635`. The later provider code commit `8b6043c4e888f6bc89482be35460840582345028` changes the tool description only; following commits update documentation.
- **Module readiness estimate:** 88%. Tool Registry, schema/rate limits, scoped read tools, Action lifecycle, Forms/Drafts, real Service delegation, audit, and the backend risk gate are in place. Remaining work includes deeper vertical/service coverage and the stronger authorization path for high-risk actions.
- **Integration acceptance estimate:** 82%. Full SQLite tests, static checks, OpenAPI validation, frontend contract tests and build passed. MySQL 8.4 plus final live Qwen, Browser/Axe and Voice re-runs remain.

### Delivered in this update

- Added `projects.period.report.read@1.0.0`, a read-only project accounting report using `ProjectAccountingService::periodReport`. Requires both `projects.view` and `finance.view`, validates an ordered period of at most 366 days, caps the returned DTO to 50 projects, and relies on the existing service for branch access. It does not duplicate ledger logic.
- Added real-service coverage across two branches, including a branch-scoped reader, a no-finance-permission denial, invalid date ranges, and no ledger mutation. Test fixtures now use the Organization's actual base currency because the project service enforces project currency = Organization currency.
- Added backend `ToolRiskPolicy`: only `low` and `medium` may cross Approval/Execute. `high`, `critical`, unknown, malformed or missing risk fail closed. The policy is enforced in `ActionLifecycleService::approve/execute` and `ToolRegistry::execute`, not only in the UI.
- Added tests for direct backend approval bypass, direct Registry execution, an already-approved persisted high-risk record, and a write tool with missing risk. High/Critical remains unavailable until a separate step-up/reauthorization flow is implemented.
- Updated the Form Registry contract documentation to include the live Project Create form and accurate branch create/update fields. No live form definitions were removed.

### CI evidence and limits

- **SQLite + quality:** run `48935620386`, quality job `150508138664`, completed successfully on the behavior-equivalent SHA `453f3598`. Full SQLite PHPUnit: **1,138 tests, 9,408 assertions, 13 skipped, no failures**. SQLite regression and migration rollback/reapply, static quality, OpenAPI lint, frontend contract tests, frontend build and the separate loyalty regression also passed.
- **Security Audit:** run `48935264409` succeeded on SHA `8601610892612263e108dbe1152f2eda011608a5`, which already contained the backend risk policy. Subsequent code changes were limited to the project test fixture and its tool description.
- **MySQL 8.4:** the run on the later test SHA was cancelled during final migration rollback/reapply after a subsequent push. An earlier MySQL run exposed the same invalid USD/EUR test fixture now corrected; a clean post-fix MySQL completion is still required.
- **Live Qwen, Browser/Axe and Piper/Whisper:** the corresponding jobs in run `48935620386` were cancelled by later pushes, so they still need re-running. Previous green results on earlier development SHAs are historical evidence, not proof for this exact feature set.
- **Authenticated staging load:** gated job remains skipped. No production or real 1,000-user capacity claim is made. The project report service currently materializes all grouped project rows before the provider caps the returned DTO at 50; large-workspace query cost remains a load-test/performance item.
- **Main:** last verified SHA remains `e8a458e96ed9d49595469aaa0a87c5961a044729`; no main changes were made.

## NEXT ACTION

1. Re-run the cancelled Qwen Persian, Browser/Axe, Piper/Whisper, MySQL 8.4 and Security jobs on the tested feature SHA where GitHub permits; inspect the MySQL rollback/reapply result and do not weaken the test assertions.
2. Run the required integration validation on the latest development code after the retry. Preserve the skipped authenticated staging load as an explicit outstanding gate until credentials/environment are provided.
3. Continue the A2 service catalog and add only non-duplicative, permission-backed Tool/Form paths. Keep High/Critical fail-closed until step-up authorization is designed and tested.
4. Update this checkpoint and append a WORKLOG entry after validation. Do not merge to main or delete/alter historical branches and PRs.

---

## Development integration update — 2026-12-12 — Workspace branch directory

- Added `workspace.branches.read@1.0.0` to the integrated Tool Registry.
- The tool repeats `WorkspaceAuthorization::assertCanManage(..., 'branches.view')`, then resolves only branches belonging to the active Tenant, Workspace and that Workspace's Organization.
- Output is capped at 100 branches and exposes only ID, name, code, province, city, status and main-branch flag. Phone, email, street address and postal code are excluded.
- Feature test creates a second Workspace under the same Tenant and verifies its branch is never returned; it also checks contact-field exclusion and fail-closed behavior for an outsider.
- Code commit: `ed51af623f5df29cd511ec6eecf47952844a6b74`.
- Test commit: `b96917a4ee9ebffaf943ec5aa1ef083647de0451`.
- Documentation commits: `f80146be56dde7b2c247270f50c089d552581871` and `a13d7ebb33f0b2be5402c9771ec365d050e1d992`.
- CI for test/code SHA `b96917a4` passed:
  - Tests run [48933431125](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48933431125): 21 quality steps and all live/browser jobs passed (Qwen3.5, Workspace RAG/Citations, Browser/Axe, Piper/Whisper).
  - MySQL 8.4 run [48933431091](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48933431091): migrations, full Laravel suite and rollback/reapply passed.
  - Security Audit run [48933431107](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48933431107): passed.
- Gated authenticated staging load remains skipped; no production concurrency/capacity claim is made.
- NEXT_ACTION: complete the branch update Form UX by resolving branch names through the new directory tool rather than requiring users to enter a numeric branch ID; keep server authorization and Snapshot approval authoritative.

---

## Development integration update — 2026-12-11 — Branch profile update action

- Added `workspace.branch.update@1.0.0` as a medium-risk, approval-required Write tool.
- The allowlist exposes only `name`, `province`, and `city`; branch code, status, main-branch state, phone, email, address and postal code are not accepted.
- Preview checks the active business Workspace, active Organization and `branches.manage` authorization; it records before/after changes and bounded impact values without writing.
- Execute delegates to the existing `UpdateBranch::execute` service, which repeats authorization, entitlement, locking, business consistency, operational-state validation and audit recording.
- Added the official `workspace.branch.update` Form Registry entry; Form Draft remains non-mutating and feeds the same Preview → Approval → Execute lifecycle.
- Added end-to-end FormDraftWorkflowTest coverage for no write before approval, exact change preview, approval, execution, retry idempotency, unchanged branch code/status/main flag, audit and role-based form/tool hiding.
- Code/test/docs commits: `1954de71`, `ca617841`, `fb801837`, `f02efe5d`, `eb8100de`, `972ad2b5`.
- Latest CI for code SHA `fb8018378b67cbe56ca5c26dd0928bae93127b95`: Security Audit is successful; Tests and MySQL are pending/in progress. Do not mark the new Write tool CI-verified until they complete.
- NEXT_ACTION: inspect Tests and MySQL results for the branch-update form workflow; fix any failure without relaxing assertions, then update this checkpoint with final run IDs.

---

## Development integration update — 2026-12-11 — Branch staff read tool

- Added `workspace.branch.staff.read@1.0.0` to the integrated `development` Tool Registry.
- The tool resolves an active branch inside the trusted Tenant/Workspace and delegates visibility to the existing `ManageBranchMembers::listing` service.
- Workspace readers with `members.view` / `branches.manage` retain service-defined workspace visibility; other users require active membership in the requested branch or authorized organization-manager access.
- The model-visible DTO is bounded to 20 active staff entries and contains only name, role, status and default-branch flag. Email addresses and account identifiers are not returned.
- Added Feature coverage for owner read, branch-member read, cross-branch denial and private-field exclusion.
- Code/test/docs commits: `6a982234`, `9d6f23a5`, `24d02bae`, `ed93a440`, `ba05fe45`.
- Validation on the latest code SHA is running in GitHub Actions; do not treat this addition as CI-verified until all required jobs complete.
- NEXT_ACTION: inspect the latest Tests, MySQL 8.4, Security Audit and AI Document Intelligence workflows; repair any failure without weakening the assertions.

---

## Development integration update — 2026-12-12

This note describes the integrated `development` branch. The historical source-branch/PR details below remain unchanged and do not imply those branches were merged.

- Live Qwen3.5:4b function-call tests passed and the browser suite's real Action/Form lifecycle E2E passed in run [48906986012](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906986012).
- The complete SQLite PHPUnit suite passed; no A2-owned failure was reported. The workflow's remaining frontend failure is the Growth shared date/time control contract, outside A2.
- Security Audit passed. Full MySQL 8.4 is blocked by the Growth migration's overlong index name, before AI tests execute.
- The 1,000-VU mock harness passed but is not a real application-capacity result. No source-branch PR was merged or modified by this update.

---
# Historical source-branch status snapshot — Assistant 2 (2026-12-09; retained for audit)

- **STATE:** EXISTING DELIVERABLES VERIFIED; INTEGRATION-CANDIDATE E2E PENDING
- **UPDATED:** 2026-12-09
- **BRANCH:** `ai-200-assistant-2-tools-forms`
- **CODE HEAD:** `00d17880bc70962644ab32a8e2c12a24a0843329`
- **DEVELOPMENT HEAD OBSERVED:** `8132e62810546ea866bd04ae9f0a5273017fde23`
- **PR #84:** original Draft PR to development, preserved
- **PR #89:** open PR to `integration/lenya-ai-four-assistants-2026-12-09`
- **BRANCH DIFF VS CANDIDATE:** 52 commits ahead / 564 behind (diverged); merge only via explicit candidate PR
- **MODULE READINESS:** 82% — existing A2 scope, not a claim that every possible vertical write tool is implemented
- **INTEGRATION READINESS:** 70% — real UI/Core round-trip and full suite still pending

## Delivered and preserved

- Tool Registry with unique key/version registration, provider discovery, bounded schemas, fail-closed unknown tools, input/output validation and per-tool rate limits.
- Read-only tools connected to existing service layer for financial reports/budgets, audit, vertical operational reports, projects and bounded manufacturing orders.
- Action lifecycle with persisted preview, snapshot hash, explicit approval, expiry, authorization recheck and idempotent execution.
- Real workspace branch creation through `CreateBranch`, with audit events and append-only action records.
- Form Registry, encrypted Draft service, partial-field validation, updates, expiry, idempotency and server-side preview.
- Existing Actions/Tools/Forms route fragment and service providers retained; no A2 feature was removed during the Core/RAG/UI source work.
- Manufacturing DTO quantities now normalize to fixed four-decimal strings on SQLite and MySQL so the tool contract is driver-independent.

## Corrective commits on this branch

- `58d14d388e6ae99f7239520125f847d6a18f0a8d` — import missing DB facade in the manufacturing read-tool test.
- `2a9e23ffa5135d7f55154c462fc0e3e85f0af4bd` — fix four-value context destructuring in FormDraftWorkflowTest.
- `1b3e16260bb032ce5905a87d8ce2942162b6f4a8` — approve the test BOM before creating a production order; the service correctly rejects draft BOMs.
- `00d17880bc70962644ab32a8e2c12a24a0843329` — normalize manufacturing quantity DTO decimals; preserve four-place API contract across database drivers.
- GitHub Pint/format workflow ran; no test assertions or product validations were weakened.

## CI evidence on code HEAD

- **Assistant 2 dedicated validation:** [Run 48404101003 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48404101003)
  - 37 dedicated Unit/Feature tests passed, **130 assertions**.
  - Security job passed; payment job passed.
  - MySQL 8.4 job: **947 passed, 1 skipped, 7,249 assertions**; latest migrations rollback/reapply passed.
- **Operations/MySQL validation:** [Run 48404101128 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48404101128) — 947 passed, 1 skipped, 7,249 assertions; rollback/reapply passed.
- **Static/Frontend quality:** PHPStan found no warnings/lint errors in 199 files; Pint 34 files; frontend Node suite **193 passed**; frontend build completed.
- **Payment/Vandar:** [Run 48404101165 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48404101165).
- **Full repository SQLite:** [Run 48404101203 — FAILURE](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48404101203): **710 tests, 5,360 assertions, 5 errors, 15 failures, 13 skipped**. No A2-owned test failed on the dedicated validation run. Baseline failures outside A2 remain:
  - 5 Project Accounting errors: reused statement identifier validation, project-stage audit percentage validation, contract-guarantee release amount validation.
  - 2 Financial decimal representation assertions.
  - 10 Manufacturing decimal representation assertions.
  - 3 Operations decimal representation assertions.
  - SQLite returns numeric DECIMAL values as `2`, `100`, `10.5` etc. where some existing assertions/contracts expect fixed strings such as `2.0000`; A2's own DTO now normalizes this for its endpoint, but shared legacy service/report serialization still needs correction.
- **Security note:** dedicated A2 security job passed. The general Draft PR security workflow was skipped; the dedicated pass is the evidence used here.
- No local WAMP run, live production model run or concurrency benchmark was performed.

## Remaining acceptance gates

1. Complete PR #89 merge into the isolated candidate after checking the exact latest source and base SHA.
2. Run the new real-source Knowledge Provider → Core Chat → Citation → History/Replay integration test against the complete candidate.
3. Verify A2 form/action preview, approval and execution end-to-end through A4 UI with current Core identity/scope.
4. Resolve the 5 Project Accounting errors and the shared SQLite DECIMAL serialization failures; rerun the complete suite.
5. Re-run security, migrations and MySQL/SQLite matrix on the final candidate; real concurrent MySQL tests remain required before any capacity claim.

## Branch safety

- Original PR #84 and this source branch are preserved.
- No main/development merge, rebase, force-push or branch deletion was performed.
- Changes from this branch are proposed only through PR #89 to the independent candidate.

## NEXT ACTION

Finish the candidate E2E tests for A3 RAG/Citations and A2 Action/Form approval, then repair and rerun the full SQLite suite before any development promotion.
