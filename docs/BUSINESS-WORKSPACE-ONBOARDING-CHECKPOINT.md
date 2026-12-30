# Business workspace onboarding redesign checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/business-workspace-onboarding-redesign`
- Base branch: `development`
- Base commit: `6849ecd4b8138c518d2e2041ca75466e54de16c2`
- `main` observed unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- No PR was created and no merge was performed.

## Research basis
- GOV.UK search UX: keep suggestions to a small number, present them in document flow and make matching terms easy to spot.
- Shopify Polaris: searchable selection is a progressive enhancement; a visible, keyboard-accessible alternative should remain available.
- Result: inline search suggestions capped at five, visible family cards, common-profile shortcuts and a full-directory option.

## Implementation
- Replaced the family/profile dropdowns with a searchable, category-first visual profile picker.
- Added Persian search aliases and normalization for common spelling variants.
- Kept the server catalog, selected profile IDs, validation, ownership checks and `POST /workspaces/business` contract unchanged.
- Reduced the onboarding wizard from six stages to four; contact, address and local preferences now share one optional details stage.
- Kept versioned pack/module customization available behind a disclosure panel.
- Added responsive cards, focus-visible and reduced-motion styling.
- The active selection, organization identity and review cards are explicitly open on first paint; optional details remain collapsible.
- Reserved vertical scrollbar space and constrained the workspace grid/content width on this page; manual sidebar collapse remains supported.

## Validation
- Added `tests/Frontend/Workspaces/business-workspace-onboarding.test.mjs` and registered it in `test:frontend:contracts`.
- Local tests, TypeScript, formatter, production build and browser/Axe checks have not run in this connector-only environment.
- Exact-commit GitHub Actions results must be checked after the branch commits.
- Visual WAMP verification of desktop, tablet, mobile, RTL and sidebar open/close remains outstanding.

## Next
1. Run exact-head CI and fix only confirmed regressions.
2. Verify first viewport, search results, keyboard operation and the optional pack disclosure.
3. Verify sidebar stability at desktop widths and mobile navigation behavior.
4. Keep the branch independent until explicitly instructed; do not merge into `development` or touch `main`.


## Final source audit — 2026-12-30

- Feature branch tip immediately before this checkpoint refresh: `b9463500a489f5b331d474d8c195a82fe2ff2fa6`; the preceding implementation/test commit is `5a026fb8ae9a021578a20f02384cc0820a50b3e6`.
- Static source review: 19/19 targeted invariants confirmed, including 73 catalog definitions retained, all popular shortcut IDs resolving, four-step mapping, three optional panels, first-paint disclosure state, stable expanded/collapsed sidebar columns, scrollbar reservation, accessibility state, and test registration.
- These are source-level checks only. The Node frontend suite, TypeScript, Oxfmt, production build, browser/Axe and local WAMP visual checks have not been executed here.
- GitHub Actions workflow-runs and combined commit statuses queried for the pre-refresh branch tip returned no records; CI is therefore unverified, not passing.
- Concurrent `development` has advanced by 30 commits since the base `6849ecd4b8138c518d2e2041ca75466e54de16c2`. Compare currently reports this feature as 13 commits ahead / 29 behind; the changed-path comparison has **zero overlapping files**. No merge, rebase or synchronization was attempted.
- `main` remains identical to its starting SHA `0339f608ea3055254128e7008210a1311838a14d`.
- No pull request was created. Keep this branch independent until explicit integration authorization.


## Integration completed — 2026-12-30

- Explicit integration authorization was received from the user.
- Pull request [#190](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/190) was merged into `development` using a merge commit, preserving the feature branch history.
- Feature head: `ccc12ba3dc63981c3494146c8f1439042e63fdcb`.
- Development base immediately before merge: `27571283c722c3f772bd6a4264f29f52534d015d`.
- Merge commit and new `development` HEAD: `068f2310a74acbc8da01f7727ea6c8f34b5496a2`.
- GitHub reported the PR as mergeable/clean, then confirmed it merged successfully.
- `main` was rechecked after merge and remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- The merged commit triggered development workflows. At checkpoint refresh, tests, security-audit, frontend formatting and multiple browser/operations workflows were queued or pending; no results are claimed as passing yet.
- Local Node tests, TypeScript, Oxfmt, production build, browser/Axe and WAMP visual checks were not run in this environment.
- The earlier statements above saying no PR/merge had occurred describe the pre-authorization state and are superseded by this integration section.
- The main `docs/DEVELOPMENT_CHECKPOINT.md` was not rewritten because it is a large historical checkpoint; this task-specific checkpoint carries the complete integration record.


## Incremental onboarding polish — 2026-12-30

- New isolated branch: `feature/business-workspace-onboarding-polish`.
- Starting point: `development` at `4077774d28ac853bc10c65ae2f37ef3fc7036ad2`. Implementation commit: `79b17e571c2badf2ad3bd0ef2ef375dfbbf8be22`.
- Removed the standalone `workspace-onboarding-hero` / “راه‌اندازی مرحله‌به‌مرحله” visual block while retaining the shared page title, description and back action.
- Once a business profile is selected, the full search/category/catalog interface is replaced in the same panel by a compact selected-profile summary and the workspace-name field. “تغییر حوزه” restores profile discovery without discarding the workspace name.
- Quota notice is now icon-only by default. Hover/focus opens a compact card with the same plan, quota and creation-permission details; pointer leave or focus leaving the control closes it. The plans link remains available if creation is blocked.
- Search focus now uses a restrained neutral border and shadow rather than the interactive-blue border. RTL, theme tokens, keyboard focus and reduced-motion behavior are retained.
- Changed files: `resources/js/pages/workspaces/create.tsx`, `resources/js/components/workspaces/core/WorkspaceQuotaNotice.tsx`, `resources/css/business-workspace-onboarding.css`, and `tests/Frontend/Workspaces/business-workspace-onboarding.test.mjs`.
- Added frontend contract assertions for hero removal, in-place profile collapse and recovery, compact accessible quota details, and neutral search focus.
- Source-structure checks passed before commit. GitHub Actions for implementation commit `79b17e571c2badf2ad3bd0ef2ef375dfbbf8be22`: tests run `15118`, security audit run `15454`, operations MySQL run `12632`; all were **in progress** at the last poll. No passing result is claimed. Local Node test, TypeScript, formatting, build and browser/WAMP verification have not been run in this environment.
- During implementation, `development` advanced to `ad821ad676812f1b022fba4fae9d42b804696306` (two commits after the branch base). The compare showed changes only in `FinancialDocumentService.php`, the payroll page and `ChequeManagementTest.php`; none overlap this branch's four implementation/test paths. No sync, merge or rebase was attempted.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`, untouched. No PR or merge was created.
- Next: verify the three exact-head workflow results; then visually check selection collapse, quota hover/keyboard/touch behavior, search focus, RTL and narrow-screen layout locally.
