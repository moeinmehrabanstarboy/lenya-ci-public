# Test Report — Apple HIG Redesign

## Commit / run evidence
- Development base at mission start: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`.
- Initial design implementation: `c8ff2c011d27f29ffab6a8b9bc4d11413d8d8275`.
- Auth/Settings layout implementation: `b3b0362812775b17fdfe58d2b5afc8e140e96794`.
- Formatter diagnostic commit (temporary workflow change): `a43ea791f923cad4b279a3b8bc074ce7a3bcf9a0`; workflow restored in corrective patch.

## Development CI
### Run `49380542211` — diagnostic snapshot
- PHPUnit full suite: success.
- Purchase receipt integrity: success.
- Workflow regression tests: success.
- SQLite migration rollback/reapply: success.
- Wayfinder generation: success.
- `composer ci:check:static` (including Oxfmt formatting): success after canonical formatting output was generated.
- OpenAPI contract lint: success.
- Frontend contract tests: 322 passed / 1 failed. The only failure was the new Settings layout assertion assuming a single-line JSX attribute; the implementation is valid and the assertion has been corrected to handle formatted JSX.
- Frontend build: skipped after frontend test failure; not passed.
- Assistant4 browser, Live Qwen and Live Piper: success.
- AI staging load and separate format jobs: skipped, not passed.

### Run `49379500333` / companion jobs — Commit `b3b0362`
- MySQL/Growth suite `49379500350`: backend tests, frontend build/types, Growth dependency audit success.
- MySQL migrations job `49379500605`: success.
- PowerShell/frontend contracts `49379500427`: success.
- Dependency vulnerability audit `49379500454`: success.
- Assistant4 browser, Live Qwen and Live Piper: success.
- Quality job failed because three files needed Oxfmt canonical formatting.
- Workspace dashboard/pricing Playwright `49379500431`: failed two subtests. One was a regression caused by the removed `data-dashboard-reveal` marker on the account bar; this has been restored. The other was a WCAG contrast violation on the Growth plans kicker (`#009966` / 3.65:1); changed to semantic `--lenya-color-success` (the token is intended to provide sufficient contrast; axe rerun pending).

### Run `49379045688` / security `49379045552` — Commit `c8ff2c0`
- Quality failed on Oxfmt for four files.
- Dependency vulnerability audit success.
- Formatting corrections are carried in the current patch.

## Exact-head acceptance still required
After this corrective commit, rerun and verify:
- Quality / Oxfmt / TypeScript / Frontend contract tests / Build
- Full PHPUnit and migration checks
- Security/dependency audit
- MySQL and Growth CI
- Workspace dashboard/pricing Playwright (including axe contrast and reveal)
- RTL/responsive/browser review

Skipped/cancelled/not-run tests are never reported as passed. No local Windows/WAMP tests are claimed from this environment.


## Run `49381786985` — exact commit `37a0a786`
- Full SQLite PHPUnit suite: success.
- Purchase receipt integrity: success.
- Workflow regression tests: success.
- SQLite migration rollback/reapply: success.
- MySQL run `49381787165`: success.
- Growth backend, frontend build/types and MySQL migrations: success.
- Dependency vulnerability audit: success.
- Workspace dashboard/pricing Playwright: success (run `49381786978`).
- Assistant4 browser and Live Qwen: success; Live Piper was still running at last poll.
- Static quality failed only because Oxfmt reported `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`; OpenAPI, frontend contracts and build were skipped after that failure.
- The redundant long dashboard regex assertion has been removed in the next source blob. Auth localization changes have new contract coverage and require an exact-head rerun.



## Run `49383023049` — Commit `2a10b6bb` (تشخیصی)
- PHPUnit full suite: success.
- Purchase receipt integrity: success.
- SQLite workflow regression: success.
- SQLite migration rollback/reapply: success.
- Wayfinder generation: success.
- Canonical Oxfmt output for 12 Auth/Design System files: generated.
- Static quality checks: success.
- Public OpenAPI contract lint: success.
- Frontend contract tests: 330 passed / 1 failed. Only failure: test expected `lang="fa" dir="rtl"` on one line; Oxfmt puts attributes on separate lines. The test has been corrected to check each attribute independently.
- Frontend build: skipped after failed contract test; not passed.
- Separate PowerShell/frontend contract run `49383022858`: success.
- Workspace dashboard/pricing Playwright run `49383022824`: success.
- Growth frontend build/types, Growth backend tests, Growth MySQL migrations and dependency audit: success.
- Dependency audit run `49383022942`: success.
- MySQL run `49383023044`, Live Qwen and Assistant4 browser were in progress at last poll; check final status before writing a terminal result.

The workflow file contains a temporary Oxfmt output probe in this diagnostic commit. Restore it to baseline blob `0b943a07c8041c9459d4b635e399c07bc3244e53` after applying canonical formatted files. Run all checks again on the resulting exact development head; skipped jobs are not passed.

## Commit `f8a71894493f6f7b1701fe445b23098105546a9d` — exact-head confirmation
- Quality job: success.
- SQLite PHPUnit: 1,217 tests, 10,170 assertions, 13 skipped; job success.
- Frontend contract tests: 332 passed, 0 failed.
- Wayfinder generation, static quality/Oxfmt, OpenAPI contract lint and frontend build: success.
- Workspace dashboard/pricing Playwright: success.
- Dependency vulnerability audit: success.
- Assistant4 browser, Live Qwen and Live Persian Piper/Faster-Whisper: success.
- MySQL 8.4 migration step: success; independent full MySQL Laravel test suite was still running at last poll.
- AI staging load and generic format jobs: skipped (not passed).

## Settings Profile/Appearance work (source SHA `f8a7189`)
- Profile/Appearance code and a new frontend contract test are added in the next development commit.
- Exact-head test/build/browser validation is pending.

## Run 49385419230 — Commit a831399e
- PHPUnit SQLite: 1,217 tests, 10,170 assertions, 13 skipped; success.
- Purchase receipt integrity, workflow regression and migration rollback/reapply: success.
- Wayfinder generation: success.
- Oxfmt/static quality: success.
- OpenAPI contract lint: success.
- Frontend contract tests: 334 passed, 0 failed.
- Frontend build: success.
- Loyalty regression suite: success.
- PowerShell/frontend contract run 49385419239: success.
- MySQL 8.4 run 49385419391: full Laravel test suite and migration rollback/reapply success.
- Growth frontend build/types, backend tests, MySQL migrations and dependency audit run 49385419387: all success.
- Dependency vulnerability audit run 49385419234: success.
- Assistant4 browser, Live Qwen and Live Persian Piper/Faster-Whisper: success.
- Gated AI staging load and generic format jobs: skipped, not passed.
- Browser-based QA of the specific Settings pages remains pending.

The current tree includes a temporary Oxfmt output step in tests workflow. Restore the baseline workflow blob 0b943a07c8041c9459d4b635e399c07bc3244e53 immediately after applying canonical formatted files. Then rerun CI on the final exact development SHA.
## Commit `0cf5d290` — Stable workflow restoration
- GitHub Actions run `49387023572` tests workflow، `49387023495` MySQL و `49387023438` dependency audit روی exact SHA 0cf5 در حال اجرا هنگام ثبت این Checkpoint بودند.
- Source parent a831399 exact tests: quality success، 334 frontend contracts، 1217 SQLite tests / 10170 assertions / 13 skipped، frontend build success، MySQL 8.4 full suite and rollback/reapply success، Growth, PowerShell, Security, Assistant4 browser, Live Qwen and Piper success.
- Commit 0cf5 reverts the temporary Oxfmt probe and keeps the canonical formatted Settings contract test. Exact-head status must be refreshed before declaring this stable slice fully green.


## Settings Security — probe stage
- Source parent: `76039a888e10e4fb2449d336965a76408c74572a`.
- The source parent had a standard-workflow exact-head Quality/MySQL/Security pass recorded in CI run `49387023572`, `49387023495`, `49387023438`; Assistant4 browser was still in progress at last poll.
- Security changes and new contract tests are staged for exact-head validation. This commit temporarily injects Oxfmt output into the Quality workflow so canonical formatting can be preserved in the next commit.
- No tests for the security slice are claimed as passed yet.


## Settings Security — CI evidence on commit `f1bb027838a92636317bdb9975cc718ed964ce1d`
Quality run `49388366747`:
- Full SQLite PHPUnit: 1,217 tests / 10,170 assertions / 13 skipped; job success.
- Purchase receipt integrity: success.
- Workflow regression: success.
- Migration rollback/reapply: success.
- Wayfinder generation: success.
- Oxfmt output for 10 touched files: success.
- Static quality/lint: success; 267 files, no warnings/errors.
- Public OpenAPI contract lint: success.
- Frontend contract tests: 339 passed / 0 failed / 0 skipped.
- Security localization tests: 11 passed / 0 failed / 0 skipped.
- Frontend build: success.
- SQLite loyalty regression: success.
- Assistant4 browser, Qwen Persian inference/tool calls, Piper/Faster-Whisper: success.
Separate workflows:
- PowerShell/frontend contracts run `49388366778`: success.
- Growth validation run `49388366700`: backend, frontend build/types, MySQL migrations and dependency audit: success.
- Dependency vulnerability audit run `49388367435`: success.
- Independent MySQL run `49388366752`: in progress at last poll; refresh conclusion.
- Generic format jobs and gated AI staging load: skipped, not passed.

The commit uses a temporary Oxfmt output step. Canonical output is now available. The next commit applies those formatted files and restores the standard workflow blob `0b943a07c8041c9459d4b635e399c07bc3244e53`. Exact-head tests after that stable commit remain required.


## Stable exact-head validation — Commit `bb2574316695f44e21338ec5c9c41075a0d1f366`

Tests workflow `49389630443`:
- SQLite PHPUnit: 1,217 tests / 10,170 assertions / 13 skipped; job success.
- Purchase integrity, workflow regression, migration rollback/reapply: success.
- Wayfinder, Oxfmt/static quality, OpenAPI lint: success.
- Frontend contract tests: 339 passed / 0 failed / 0 skipped.
- Settings Security localization contracts: 11 passed / 0 failed.
- Frontend build and SQLite loyalty regression: success.
- Assistant4 browser, Live Qwen3.5 Persian and Live Piper/Faster-Whisper: success.
- Generic format/format-commit and gated staging load skipped.

Independent MySQL run `49389630410`:
- Migrations against MySQL 8.4: success.
- Complete Laravel suite against MySQL 8.4: success.
- Latest MySQL migrations rollback/reapply: success.

Dependency vulnerability audit run `49389630495`: success.

The standard workflow was restored before this Commit; there is no Oxfmt diagnostic probe in the final tree. Dedicated Settings browser/axe QA remains unrun and must not be implied by these source-contract tests.


## Settings browser QA and contrast correction — exact commit 3b77c41f978cc744223c54da4c62a84cc6bdb986

Settings Browser run 49394245546:
- 8 Playwright tests passed, 0 failed, 0 skipped; 57 assertions passed.
- Mock fixture startup, isolated SQLite, Wayfinder, npm ci, Playwright/axe/Chromium install and Vite fixture server all succeeded.
- No horizontal overflow at 375px / 768px / 1440px.
- axe serious/critical WCAG 2.1 A/AA scans passed for tested Profile, Appearance and Security states.
- Initial run found genuine color-contrast failures; warning, inactive appearance label and Passkey badge colors were fixed. No axe rule or threshold was disabled.

Tests workflow run 49394245233:
- SQLite PHPUnit: 1,217 tests / 10,170 assertions / 13 skipped; job success.
- Purchase integrity, workflow regression, migration rollback/reapply: success.
- Wayfinder, Oxfmt/static quality: success; 269 files linted without warnings/errors.
- Public OpenAPI contract lint: success.
- Frontend contracts: 339 passed / 0 failed / 0 skipped.
- Frontend Build and SQLite loyalty regression: success.
- Assistant4 browser, Live Qwen3.5 Persian and Live Piper/Faster-Whisper: success.

Security audit run 49394245235: success.

Generic format, format-commit and gated authenticated AI staging-load were skipped and are not passed. Independent MySQL 8.4 full suite and rollback/reapply last passed on bb25743; current presentation-only Settings commit did not trigger the MySQL workflow.

Acceptance limits: mock fixtures only; no live Passkey or 2FA mutation, session revoke or account deletion; manual screen-reader review and screenshot/pixel-diff baselines remain unrun.


## Follow-on mock 2FA interaction suite — commit `c46cc0769c36e6f74d130b227fe79fc2568efe96`
- Added fixture mounting real recovery-code and 2FA setup modal components with demo-only static values.
- Added two browser tests: recovery-code reveal/hide and LTR rendering; QR/manual-key → six-digit OTP → back navigation.
- OTP is never submitted; recovery code regeneration is never clicked. The POST/PUT/PATCH/DELETE mutation guard remains active.
- Added deterministic PNG screenshots and a GitHub Actions artifact upload step.
- Exact-head Settings browser validation and main CI were queued at report time. Results pending.


## Mock 2FA first browser run and selector/startup correction
Run `49399230198` on commit `c46cc07`:
- 10 tests / 7 passed / 3 failed / 0 skipped.
- Settings browser environment and screenshots upload step completed; artifact `16811213228` uploaded but included only an appearance-dark image because the run stopped before additional screenshot states.
- Failure details: Vite welcome fallback on the initial navigation; recovery toggle accessible-name locator did not find its target; setup key label locator matched both readonly textbox and its copy button.
- Commit `88ca0d1` adds a bounded Vite retry, warms the actual HTML fixture, uses an explicit recovery toggle selector with DOM diagnostics, and targets the readonly setup-key input directly.
- New exact-head run `49400505753` is queued; no success claim until its test and artifact results complete.
