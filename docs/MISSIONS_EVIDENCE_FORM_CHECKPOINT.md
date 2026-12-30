# Missions submission UX checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Feature branch: `feature/missions-evidence-form-ux-2026-12-30`
- Feature implementation commit: `7452ebeb73a65d420a0028a0a0422c317795676a`
- Branch base at creation: `23909dc0819917e3171b2b41f6a1f9ba4126468b` (`development`).
- `development` advanced concurrently to `fb65ca39eddf754dffad4951d70f19973e8f3b9a` after the feature branch was created. No rebase, cherry-pick, merge, or integration has been performed.
- `main` observed as `0339f608ea3055254128e7008210a1311838a14d`; not modified.

## Delivered in implementation commit

- Fixed the nested auto-disclosure interaction: `Card` now supports `disableAutoCollapse`, passed to `BusinessTaskCard` so a form-bearing mission card remains a normal, interactive card instead of generating a second hidden disclosure.
- Mission cards use that opt-out and expand to the full two-column width on desktop; text controls and all form elements remain visible and focusable.
- Rebuilt mission evidence entry with a taller resizable text area, character counter, labeled fields, accessible focus states, a drag-and-drop file zone, selected-file summary and remove action, and clear consent/submission states.
- Removed the page-level nested `AppLayout` from the missions page. The application already assigns the persistent global `AppLayout` in `resources/js/app.tsx`; the page now renders only its content, leaving one primary workspace sidebar.
- Added frontend contract tests for the disclosure opt-out, text/file interactions and single application shell.

## Changed files

- `resources/js/components/ui/card.tsx`
- `resources/js/components/workspaces/core/BusinessTaskCard.tsx`
- `resources/js/pages/missions/index.tsx`
- `tests/Frontend/PlatformMissions/contract.test.mjs`
- This checkpoint and `docs/DEVELOPMENT_CHECKPOINT.md`.

## Validation

- GitHub Actions were triggered for implementation commit `7452ebeb73a65d420a0028a0a0422c317795676a`:
  - Security Audit run `52804475088`: in progress at checkpoint creation.
  - Operations MySQL run `52804475048`: in progress.
  - Tests run `52804475111`: queued.
- No passing test, build, TypeScript or browser result is claimed yet.
- Local WAMP/manual browser acceptance is not available from this GitHub-only environment.

## Remaining

1. Inspect all exact-head workflows and correct any feature-scope failure.
2. Confirm Oxfmt, frontend contracts, TypeScript and production build through CI.
3. Perform WAMP/browser validation for file selection/drop, text entry, validation errors, keyboard use, expanded card sizing, RTL/mobile and the single sidebar.
4. Keep the branch isolated; do not merge or modify `development` or `main` without explicit authorization.


## Contract test matcher correction

- Follow-up test-only commit: `d91b0fe01f6a83c69b3c73324890c278f0feca5b`.
- Corrected the multiline JSX matcher to use a whitespace regex and replaced escaped-slash regexes with direct string checks. Application behavior is unchanged.
- Exact-head CI for this commit: Tests run `52804705275` pending, Operations MySQL run `52804705294` queued, Security Audit run `52804705260` in progress at the time of this update.
- The earlier Security Audit on application commit `7452ebeb73a65d420a0028a0a0422c317795676a` passed, but this is not substituted for exact-head validation of the test-correction commit.


## Latest validation snapshot

- Feature branch documentation HEAD before this snapshot: `a8be946054818ec4acd629182be55c2083462b09`.
- Latest application change: `7452ebeb73a65d420a0028a0a0422c317795676a`; latest contract-test correction: `d91b0fe01f6a83c69b3c73324890c278f0feca5b`.
- Exact-head Security Audit for `d91b0fe01f6a83c69b3c73324890c278f0feca5b`: **success**, run `52804705260`.
- Exact-head repository Tests run `52804705275`: pending (no test/build result available yet).
- Exact-head Operations MySQL run `52804705294`: in progress (migrations/test/rollback stages not yet completed).
- Browser/WAMP verification remains outstanding.
- Current `development` observed: `fb65ca39eddf754dffad4951d70f19973e8f3b9a`; its only commit after feature-base creation was outside the changed files in this workstream. No branch synchronization or integration was attempted.
- Current `main` observed: `0339f608ea3055254128e7008210a1311838a14d`; untouched.
- No PR opened and no merge performed.


## Post-merge completion — 2026-12-30

- PR #192 merged into `development`: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/192.
- Source branch: `feature/missions-evidence-form-ux-2026-12-30`; synced source head: `d506a4c95ccb9863908304d649763b1ed1d24af4`.
- Merge commit / verified development HEAD: `04cc3316829d38599b82ed43fdda6935c2aa720e`.
- All mission UI, shared Card disclosure opt-out, evidence form and contract changes described above are now integrated.
- Exact code/test revision Security Audit succeeded (run `52804705260`). The broader full Tests and Operations MySQL validations remained unfinished; no complete suite pass is claimed.
- Merge-commit CI: Tests `52806170939` pending; Operations MySQL `52806170960` pending; Development Frontend Format `52806170878` in progress / `52806170909` pending; Security Audit `52806170876` queued; UX browser acceptance `52806170899` pending.
- Manual WAMP/browser validation remains outstanding.
- This post-merge section supersedes the earlier "Remaining" isolation/merge-preparation notes.
- `main` unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
