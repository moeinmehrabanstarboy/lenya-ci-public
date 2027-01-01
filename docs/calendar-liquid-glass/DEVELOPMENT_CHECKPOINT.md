# Lenya Calendar Liquid Glass — Development Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-calendar-liquid-glass`
- Base branch: `development`
- Verified base HEAD: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (must remain untouched)
- Current phase: kickoff / governance registered; visual implementation pending

## Scope
- Unify the shared Persian date and date-time picker in a premium Liquid Glass visual language.
- Keep the picker in the center of the viewport and retain a subtle dim + blur over the page.
- Re-skin the dashboard activity calendar and personal-finance calendar surface without changing their data or interaction contracts.
- Preserve Persian/Gregorian locale behavior, ISO values, manual typing, min/max limits, Today/close actions, focus management, keyboard handling, read-only/disabled states, RTL/LTR, light/dark and reduced motion.

## Baseline source inventory
- `resources/js/components/ui/persian-date-picker.tsx` — shared form date/date-time component and centered portal modal.
- `resources/js/components/UserActivityCalendar.tsx`
- `resources/css/user-activity-calendar.css`
- `resources/js/pages/verticals/personal-finance/calendar/index.tsx`
- `tests/Frontend/PersianCalendar/component-contract.test.mjs`
- `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`

## Baseline findings
- Persian date/date-time fields already default to a body-level centered modal.
- Existing overlay uses a 3px blur; existing component contract asserts that value.
- The picker already includes Escape handling, outside-click dismissal, Tab trapping, body-scroll locking and focus restoration.
- LTR locales continue using native Gregorian inputs; this behavior is intentionally preserved.
- The activity calendar and finance calendar are interactive page surfaces, not date-entry popovers.

## Changes and validation
- Governance registration commits:
  - `docs: authorize Liquid Glass calendar workstream` — 3971bf8bde8a0ef3820139f379a74ea480040b75
  - `docs: register Liquid Glass calendar branch` — bf16532817384647001634e20fb7b19550bbc23b
  - `docs: checkpoint Liquid Glass calendar redesign kickoff` — 3db82a45ee8a86a7ac771a93d9e61063717672e1
- Application files changed: none yet.
- Tests: not run in this connector session.
- TypeScript/build/browser review: not run.
- Main: unchanged; no PR, merge, rebase, cherry-pick or development-branch write.

## Next actions
1. Implement modal Liquid Glass surface and gently blurred overlay without touching picker business logic.
2. Apply matching but context-appropriate styling to both calendar surfaces.
3. Update the existing focused frontend contracts, keeping the existing test script registration.
4. Run whatever exact-head CI is available and record actual outcomes.
5. Review RTL/LTR, light/dark, narrow viewport, keyboard/focus, reduced-motion and modal entry/exit locally when a local environment is available.


## Liquid Glass calendar redesign — implementation and CI handoff (2026-12-30)

- Active branch: `feature/lenya-calendar-liquid-glass`.
- Latest implementation HEAD at this record: `61441ce1d112720df2e839ec877daa6c9dadc626`.
- Base `development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a` (unchanged).
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Compare result: 15 commits ahead / 0 behind development; no integration PR opened.
- Visual implementation:
  - Shared Persian date/date-time picker now uses a wider frosted-glass surface, soft reflections, improved day selection/today state, glass navigation/footer controls, and a centered overlay with a 10px blurred/dimmed backdrop.
  - The finance month calendar now has a scoped translucent surface and glass day tiles; its selected-date and event navigation behavior is unchanged.
  - The dashboard activity calendar heatmap, summary metrics, range controls and selected-day details use coordinated glass surfaces; data and keyboard handling are unchanged.
  - Shared visual rules live in `resources/css/calendar-liquid-glass.css`, loaded by `resources/css/app.css`.
- Functional invariants retained in source review:
  - Persian calendar conversion and ISO form values.
  - Manual date/time entry, min/max boundaries, Today/close actions and selected-day updates.
  - Modal body scroll lock, Escape, backdrop dismissal, Tab focus trap, focus restoration, close transition, disabled/read-only behavior and reduced motion.
  - Existing non-Persian native date/time inputs, locale direction, and activity keyboard navigation.
- Changed application files:
  - `resources/js/components/ui/persian-date-picker.tsx`
  - `resources/js/pages/verticals/personal-finance/calendar/index.tsx`
  - `resources/js/components/verticals/personal-finance/finance-kit.tsx`
  - `resources/css/app.css`
  - `resources/css/calendar-liquid-glass.css` (new)
- Updated focused tests:
  - `tests/Frontend/PersianCalendar/component-contract.test.mjs`
  - `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`
  - `tests/Frontend/PersonalFinance/contract.test.mjs`
  - All three are already included in `npm run test:frontend:contracts`.
- Exact-head CI observations:
  - Tests run `52868442257` on exact code HEAD `61441ce1d112720df2e839ec877daa6c9dadc626`: **pending**, with no jobs provisioned yet; no pass or failure claimed.
  - Security audit run `52868442181` on exact code HEAD `61441ce1d112720df2e839ec877daa6c9dadc626`: **success**. Composer and npm dependency audits both passed.
  - No local Node contracts, TypeScript check, production build, or browser visual review was executed in this GitHub connector session. A container-side GitHub network lookup was unavailable, so do not claim local execution.
- Scope: visual-only. No backend, route, database, persistence, business calculations or unrelated product behavior changed.
- Next: poll exact-head tests/security runs; resolve only confirmed test/format failures, update this checkpoint, and leave the branch unmerged until the owner separately authorizes integration.

- Latest GitHub combined commit status for the exact code HEAD reported no status contexts. No PR is open.
- Documentation-only checkpoint follow-up HEAD: recorded after the implementation validation refresh. The code-bearing commit remains `61441ce1d112720df2e839ec877daa6c9dadc626`.


## Owner merge instruction — PR #209 opened, merge blocked on CI (2026-12-30)

- The project owner explicitly instructed: "ادغام کن" (merge this work).
- PR #209: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/209 — open, head `0b21fa5941540a8f54666723332ae15822be7db4`, base `development` at `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`.
- The branch is 19 commits ahead and 0 behind the then-current `development` head. The PR is mergeable at the Git graph level.
- Exact PR-head security audit run `52868966350`: **success**.
- Exact PR-head main test workflow run `52868966315`: **in progress**; its quality job is still running the full SQLite PHPUnit suite. Frontend contracts and production build have not yet run in that job.
- Separate unrelated PR checks:
  - `assistant-2-validation` quality failed in existing, untouched `tests/Frontend/Workspaces/business-workspace-onboarding.test.mjs` (two `typescript(no-floating-promises)` errors); the affected file is not part of this PR.
  - `assistant-2-validation` payment / `payment-gateway` Vandar failed; this PR changes no payment code, configuration, routes, or dependencies. No attempt was made to modify those unrelated areas.
  - Other workflow checks were still running at this checkpoint.
- Since exact-head tests have not completed and the PR check suite is not green, the merge was **not** performed. No check was bypassed.
- `development` remains `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a` and `main` remains untouched at `0339f608ea3055254128e7008210a1311838a14d`.
- Next action: after the exact-head main test workflow finishes, inspect its result (especially static quality, frontend contract tests and build), refresh the PR head/base and final checks, then merge PR #209 into `development` using a merge commit only if the repository's CI/merge gate is satisfied.


## PR #209 exact-head refresh — checkpoint commits changed PR head (2026-12-30)

- App implementation is unchanged from code-bearing commit `61441ce1d112720df2e839ec877daa6c9dadc626`.
- Two recovery-checkpoint commits were added after PR creation; current PR/source-branch HEAD is now `8324f0f5e159a9ba591b0237b0d01d743a169b7c`.
- Current `development` remains `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: 21 commits ahead / 0 behind development.
- PR #209 remains open and graph-mergeable; it has not been merged.
- Current exact PR-head CI run IDs:
  - Tests: `52869423775` — pending.
  - Security audit: `52869423691` — queued.
  - Other workflow checks are queued/pending on this new documentation-only HEAD.
- Prior code-equivalent PR-head checks on `0b21fa5941540a8f54666723332ae15822be7db4`: security audit succeeded; main test workflow remained in progress at the last poll. These do not replace the new exact-head run.
- No merge was performed; continue to require successful exact-head tests/security before merging into `development`.


## Liquid Glass calendar redesign — merged into development (2026-12-31)

- Owner explicitly authorized integration with: "ادامه بده و ادغام را کامل کن".
- PR #209: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/209 — **merged**.
- Source branch: `feature/lenya-calendar-liquid-glass`, preserved at final head `8e8e9a259f50782e2b9b5ebd479a35c4958450e8`.
- Merge commit: `feb0d44f1b4d78b1809f411a504d48c02a3fe9ed`.
- `development` now points to the merge commit above.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; untouched.
- Exact-head focused workflow `52870575418`: **success** — repository formatter, Persian modal contracts (targeted), Persian calendar calculations, activity calendar keyboard/visual contracts (targeted), personal-finance calendar contracts, and production frontend build all passed.
- Exact-head dependency security audit `52870583288`: **success**.
- Broad repository workflow `52870583242` (Tests) remained pending at the last check. Its prior code-equivalent attempt exposed two unrelated existing financial cheque test failures (`ChequeManagementTest`, expected decimal formatting vs normalized integer strings); neither the tests nor financial/backend code were changed in this calendar PR. The exact full-suite workflow result is not claimed as passed.
- Other unrelated workflows (MySQL, payment gateway, workspace browser and assistant validations) were still running at the last check; they do not change the completed scope-specific validation result.
- No backend, routes, database schema, persistence or financial/activity business logic was changed by this work.
- Follow-up: retain the source branch and PR history for audit; normal future calendar work proceeds from `development`.
