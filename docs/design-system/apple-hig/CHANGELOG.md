# Changelog

## 2026-12-14 — Corrective UI/QA slice
- Applied canonical Oxfmt output for shared UI CSS and Auth/Settings layouts.
- Applied canonical formatting to CoreWorkspace and Design System frontend contract tests.
- Restored `data-dashboard-reveal` on the dashboard account bar after Playwright detected its removal.
- Updated the Growth plans kicker to semantic success color token to address a WCAG contrast violation.
- Corrected the Auth/Settings contract assertion to support Oxfmt's multi-line JSX formatting.
- Added regression assertions for the dashboard reveal marker and semantic Growth success token.
- Restored `.github/workflows/tests.yml` to its pre-diagnostic version; temporary formatter probe is not retained.
- Updated root and workstream Checkpoints, Inventory, Status, Tasks and Test Report. No page is considered fully redesigned or accepted yet.

## 2026-12-14 — Initial transfer to development
- Added HIG design-token foundation, shared UI and navigation baseline, Breadcrumb/Skeleton foundation and initial dashboard slice.
- Added 131-page inventory, HIG matrix and durable recovery records.
- Added owner-authorized continuation rule for this mission on development only.

## 2026-12-14 — Persian Auth UX pass (tests pending)
- Set the shared Auth shell language and layout direction to Persian RTL.
- Localized login, registration, password recovery/reset/confirmation, 2FA and email verification copy.
- Localized Passkey and password visibility accessible names, OTP labels and status feedback.
- Kept email/password inputs LTR and preserved server routes, request payloads, validation, Passkey/2FA behavior and logout/resend actions.
- Added an Auth localization frontend contract test and registered it in the frontend contract suite.
- Oxfmt and exact-head CI evidence are pending.

## 2026-12-14 — Auth test/structure correction
- Corrected the Auth shell contract to evaluate RTL language/direction attributes independently of formatter line wrapping.
- Removed the nested AuthLayout wrapper from Register and assigned page layout metadata to the shared application AuthLayout.
- Added a contract asserting Register uses the shared layout once and preserves the registration form contract.
- Applied canonical Oxfmt output for the current Auth presentation files; exact-head build/contract validation remains pending.
- The workflow's Oxfmt output probe is temporary and must be reverted immediately after canonical files are committed.

## 2026-12-14 — Settings Profile and Appearance slice
- Localized Profile labels, descriptions, name/email/password fields, and email verification status.
- Preserved ProfileController update form, current user defaults, verification resend, validation errors and DeleteUser permission contract.
- Localized Appearance page and its Light/Dark/System choices.
- Added RTL, logical spacing, focus visibility, semantic pressed state and decorative icon hiding to the theme selector.
- Added Settings localization contract coverage; exact-head CI and browser QA pending.

## 2026-12-14 — Settings CI evidence
- Oxfmt/static quality, 334 frontend contracts, frontend build, PHPUnit SQLite, MySQL 8.4, migration rollback/reapply and Security/Growth checks all passed on source commit a831399.
- Profile/Appearance acceptance remains partial pending real browser, responsive, RTL, Light/Dark and accessibility review.
- Temporary Oxfmt probe is to be removed in the follow-up commit; standard workflow must be restored.
## 2026-12-14 — Stable CI workflow restored
- Applied canonical Oxfmt output for Settings localization contract test.
- Restored the original tests workflow blob and removed the temporary formatting probe.
- Recorded the stable development HEAD and exact-head CI run IDs in the root Checkpoint.

## 2026-12-14 — Settings Security localization slice
- Localized Security page, active sessions and password actions for Persian RTL while keeping sensitive values LTR.
- Localized account deletion warning and confirmation while preserving server-side permission gate and password confirmation.
- Localized Passkey registration, listing, empty state and deletion prompts while preserving WebAuthn and server DELETE contracts.
- Localized Two-Factor enable/disable/setup/OTP/recovery code interactions while preserving existing server endpoints and state handling.
- Added a security localization frontend contract test for session, delete-account, passkey and 2FA invariants.
- Canonical Oxfmt extraction and exact-head CI are pending; browser/accessibility review remains open.

## 2026-12-14 — Security localization validation and workflow stabilization
- Applied canonical Oxfmt output for ten Security localization files.
- Security frontend contracts passed 11/11; full frontend contracts passed 339/339.
- PHPUnit SQLite, purchase integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI and frontend build passed on source commit.
- Growth, PowerShell, dependency audit and live assistant services passed.
- Reverted the temporary Oxfmt output probe from the standard tests workflow; stable exact-head validation follows.
- Security visual/browser and accessibility QA remains pending.

## 2026-12-14 — Stable Security exact-head validation
- Applied canonical Oxfmt output for all Security presentation files and their frontend contract test.
- Restored the standard tests workflow; no temporary formatter probe remains.
- Exact-head Quality, 339 Frontend contracts, 11 Security contracts, Build and SQLite regression suites passed on `bb25743`.
- Independent MySQL 8.4 migrations/full Laravel suite/rollback-reapply and dependency audit passed.
- Browser Settings/axe acceptance remains pending.

## 2026-12-14 — Settings browser QA and WCAG contrast remediation
- Added isolated Settings Playwright harness, mock fixture and dedicated settings-browser workflow.
- Added eight browser scenarios covering Profile, Appearance, Security, permission-gated account deletion, sessions and Passkey dialog/form visibility.
- Added a no-mutation request guard for POST/PUT/PATCH/DELETE.
- Ran axe WCAG 2.1 A/AA serious/critical checks and responsive overflow at 375px, 768px and 1440px.
- First run identified genuine contrast failures in DeleteUser warning text, inactive Appearance mode labels and Passkey authenticator badge; corrected colors without weakening axe checks.
- Exact-head rerun on 3b77c41: 8/8 tests and 57 assertions passed.
- Main CI: PHPUnit, Frontend contracts, Build, Oxfmt/static quality, OpenAPI, Wayfinder, migrations and loyalty regression succeeded; dependency audit and AI integration jobs succeeded.
- Full visual acceptance, screenshots, screen reader and mocked OTP/WebAuthn state-transition tests remain pending.

## 2026-12-14 — Extend Settings QA with mock 2FA interactions and screenshots
- Added demo-only real-component fixtures for recovery codes and two-factor setup.
- Added Playwright coverage of recovery-code reveal/hide and QR/manual-key-to-OTP navigation; no submission or backend mutation.
- Added screenshot capture for Settings visual states and CI artifact upload.
- Validation for commit `c46cc0769c36e6f74d130b227fe79fc2568efe96` queued; exact results will be appended after CI.

## 2026-12-14 — Correct first mocked 2FA browser run
- First expanded browser run: 7/10 passed; failures isolated to a transient Vite welcome fallback and two brittle selectors.
- Added bounded Vite retry/module warm-up, explicit recovery toggle locator with rendered-content diagnostics, and exact selector for the manual setup-key input.
- Captures initial recovery UI to improve diagnostics and screenshot artifact coverage.
- Corrective commit: `88ca0d113837d706204deab569108de5d0a1d960`; rerun queued.


## 2026-12-30 — Premium workspace navigation scrollbar
- Restored the workspace sidebar's previously hidden scrollbar as a subtle, rounded, theme-aware native scroll rail with a transparent track and restrained hover/focus/active states.
- Preserved browser-native scrolling and reduced-motion behavior. The scrollbar position now follows the shell's locale direction, placing it on the left side of the right-hand sidebar in RTL.
- Updated the SPA navigation source contract to cover visibility, thumb styling, and locale-aware direction. Real-browser visual QA remains pending.


## 2026-12-30 — Global viewport scrollbar
- Added a shared application stylesheet for a slim, rounded and theme-aware viewport scrollbar with a transparent track and subtle interactive thumb.
- RTL documents keep the native rail on the left; LTR documents keep it on the right. The style preserves native scrolling and explicitly respects reduced-motion preferences.
- Added design-system source-contract assertions; manual browser appearance checks remain outstanding.
