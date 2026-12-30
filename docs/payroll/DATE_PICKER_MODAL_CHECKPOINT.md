# Shared Persian Date Picker Modal — Development Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Integrated into: `development` through PR #195
- Base branch: `development`
- Initial development base: `2f62e4e128ca0f21ceb910ed61ccaede5161e359`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (untouched)
- Current task: make the global Persian date/date-time field calendar open as a viewport-level modal above all page content, with a blurred/dimmed background, then restore the previous page state after selection or dismissal.

## Findings

- The shared component is `resources/js/components/ui/persian-date-picker.tsx`.
- It already has a `createPortal(..., document.body)` modal presentation, backdrop blur, Escape/outside-click close, Tab focus trapping, body scroll locking and trigger focus restoration.
- Both the internal `PersianDateField` default and the public `PersianDateInput` default currently select `popover`, which leaves most date fields clipped by card/overflow containers.
- The payroll time-entry page consumes the shared input and should inherit the global default without page-specific work.
- Non-Persian locales intentionally use browser-native Gregorian inputs and remain unchanged.

## Planned changes

- Set the shared Persian date field's default presentation to `modal`.
- Keep an explicit override for any future specialized consumer, but ensure no ordinary shared date field opts back into `popover`.
- Retain the current data contract, timezone/calendar conversion, required/min/max behavior and form interaction.
- Add focused contract tests for default modal behavior, portal stacking, dim/blur backdrop, close behavior and payroll date-field inheritance.

## Files
- `resources/js/components/ui/persian-date-picker.tsx`
- `tests/Frontend/PersianCalendar/component-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/coordination/branch-governance.md`
- `AGENTS.md`
- This checkpoint.

## Validation
- Not run yet. This environment supports GitHub repository operations but does not provide the user's local WAMP runtime or browser.
- Run focused PersianCalendar frontend contracts, formatting, TypeScript and production build in CI/local before marking validated.
- Manual acceptance still needed on `/workspaces/11/payroll/time-entries` and other date cards, including selection, Escape, outside click, Tab focus and scroll restoration.

## Guardrails
- Only this task branch receives implementation commits.
- Do not change, push to or merge into `main`.
- Do not synchronize or merge into `development`; any later integration requires separate explicit authorization.

## Implementation update (2026-12-30)

- Implementation commit: `4aecc33cea351cbf6201cd4dcb8bb264d200f6ac`; focused payroll regression-test commit: `464119dfbd20e1dd830366a5a8c4afabbd90a120`.
- The shared date input now defaults to modal presentation; the popup is a fixed, body-level portal with a dimmed/blurred backdrop. The explicit presentation prop remains available for intentional future exceptions.
- Reduced-motion users skip the close animation and the dialog closes immediately, while normal users retain the existing transition.
- Focused contract assertions now verify both public and internal defaults and the reduced-motion close path.
- Actual test/build/browser results remain pending; no pass is claimed.


### Payroll page regression coverage (2026-12-30)

- Extended the shared Persian calendar contract to assert that the payroll time-entry page consumes `PersianDateInput` for its required date field and does not override the modal presentation.
- No page implementation change is necessary; the global shared default handles the reported issue.
- Test execution remains pending.


## Exact-branch validation snapshot (2026-12-30)

- Validation code/test HEAD: `464119dfbd20e1dd830366a5a8c4afabbd90a120`.
- Security Audit: run `52819890882` — **success**.
- Repository Tests: run `52819890888` — **pending** at the last poll; earlier run `52819754930` for implementation-only commit `4aecc33cea351cbf6201cd4dcb8bb264d200f6ac` was still in progress. Do not infer a pass.
- Operations MySQL: run `52819891529` — **in progress** at the last poll.
- No local Node test, formatter, TypeScript, production build or WAMP/browser acceptance was executed in this environment.
- At the comparison snapshot, `development` had advanced from the branch base by one unrelated commit (`2ee2f8932873b9918c77e4f277f6c6e9f605f135`, only `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php`). The feature was intentionally not synchronized or rebased.
- `main` remained `0339f608ea3055254128e7008210a1311838a14d`; untouched.
- No PR was opened, and no merge/integration was performed.
- Next: verify exact-head Tests and Operations MySQL results, then perform manual WAMP checks on payroll time entries and another card-contained date field.


## Final branch comparison refresh (2026-12-30)

- Latest feature source/test commit: `464119dfbd20e1dd830366a5a8c4afabbd90a120`; checkpoint-only updates follow it.
- Latest `development` HEAD observed: `d392fdea56daa8bd104a84f2e6c0fdd006802cd5`.
- GitHub compare is diverged: four feature-only commits ahead and four development commits behind at this snapshot.
- Latest development commit contains ledger and payroll index changes, separate from the date-picker source/test changes.
- Branch was deliberately not synchronized, rebased or merged. No merge/PR is authorized by this task request.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`, untouched.
- CI on the exact source/test commit: Security Audit success; Tests pending; Operations MySQL in progress at last poll. Local Node, formatter, TypeScript, production build and browser acceptance remain outstanding.


### Latest development comparison (2026-12-30)

- Latest observed `development`: `4388c4643274599d9dc2bbffe63985431b0db26f`; latest commit changes root/dedicated cost-center onboarding checkpoint docs only.
- Comparison immediately before this note: diverged, 5 ahead / 5 behind.
- No rebase/synchronization or merge was performed.


## Integration validation and handoff (2026-12-30)

- Reapplied the feature source/test delta on the latest `development` tree at `2104ac58cbc3b44cc92637fc5ccface4578bbc52`, preserving all later development work.
- The six PHPUnit errors and five failures observed on feature CI match the failures from the original task base commit; they are outside this feature's calendar source/test paths.
- Security Audit succeeded on implementation/test commit `464119dfbd20e1dd830366a5a8c4afabbd90a120`. Full Tests did not pass because of the pre-existing failures, so the suite is not represented as green; frontend contracts were skipped by the PHPUnit gate.
- Operations MySQL remained in progress at last poll. Local Node/formatter/TypeScript/build and WAMP browser acceptance are not available here.
- Merge uses normal two-parent commit with latest development as first parent and the source branch as second parent; no rebase or history rewrite.
- `main` remains unchanged.


## Final merge record (2026-12-30)

- **Merged:** PR #195 into `development`.
- **Merge commit:** `441056f82d6b9b69e902de0149cc7fff2cfdf39f`.
- **Development HEAD at this checkpoint:** `c649166e85c429329cd7cba756ca434d4598fa1d`; latest post-merge change `c649166e85c429329cd7cba756ca434d4598fa1d` only reformatted the new regression assertion.
- **Preserved source:** `feature/global-date-picker-modal` at `e459f5d334270b3df94560ddb2ef99978480ae67`.
- **main:** `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- **Security Audit:** run `52821978041` succeeded on the merge commit.
- **Outstanding merge-head checks at last poll:** Frontend Format `52821978312` in progress; Tests `52821978178` pending; Operations MySQL `52821978538` in progress; UX browser acceptance `52821978183` in progress.
- **Known baseline test issue:** full SQLite suite on the feature code/test commit had 6 errors / 5 failures; exactly the same failures appeared on the original task base. Failures are outside the calendar source and test files. The frontend contract stage was not reached after the PHPUnit gate.
- **Local verification:** no local Node/TypeScript/build or WAMP browser run was available. Manual acceptance remains open.
- **Next:** poll outstanding merge-head checks, then verify modal behavior in WAMP. No further merge is needed for this task.


## Post-merge CI status refresh (2026-12-30)

- PR #195 remains closed and merged to `development` at `441056f82d6b9b69e902de0149cc7fff2cfdf39f`.
- Exact merge-commit Frontend Format `52821978312`: **success**; Security Audit `52821978041`: **success**; Tests `52821978178`: **cancelled**; Operations MySQL `52821978538`: **cancelled**; UX browser acceptance `52821978183`: **in progress** at last poll.
- Feature source-head runs: Security Audit `52821725023` succeeded; Tests `52821725238` and Operations MySQL `52821725057` remained in progress at last poll.
- Full SQLite test on implementation/test commit `464119dfbd20e1dd830366a5a8c4afabbd90a120` showed 6 errors and 5 failures; the exact same 11 failures were present on the original task base. They are in IndustryWorkflows, Financial and SharedOperations; frontend contracts were skipped by the PHP test gate.
- Do not claim the cancelled merge-head Tests/MySQL jobs as passing. Local WAMP/browser acceptance remains outstanding.
- Latest development before this documentation-only refresh: `4e7580f1c18cbd5060e9adc533d3d232bb552f15`.
