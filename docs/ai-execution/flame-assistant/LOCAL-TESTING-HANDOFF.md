# Flame AI Assistant — Local Testing Handoff

Date: 2026-12-16

## Source revision

- Branch: `feature/flame-ai-assistant`
- Latest application/test code commit: `540fcf7db37f47558c0f137af5233439434e289d` (UI refinement `3682f99`; focused keyboard-contract correction `540fcf7`).
- Base: `development` at `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`.
- PR: #159, Draft, open, not merged.
- `development` currently `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither was modified by this UI change.

## Latest UI refinements — 2026-12-16

- Flame enlarged slightly; launcher orbit and microphone spacing improved at desktop and mobile widths.
- Flame eyes redrawn as a balanced mirrored pair with a more natural position, consistent highlights and visible sleepy lids.
- Floating FAKI window now portals to `document.body` above the application chrome, dims/blurs the background and stays centered on phones.
- Dialog locks page scroll, closes with Escape/backdrop click and traps keyboard focus.
- The repeated inner `AssistantChat` toolbar is hidden in both the floating window and full `/ai` page; outer floating-panel identity, close and mode controls remain.
- Message viewport gains the freed toolbar height. Full-page welcome spacing is responsive instead of a fixed 96px.
- The text composer is compact: 40px initial textarea, auto-grows to 144px then scrolls internally, with 36px microphone/send controls.



## Audio and live-voice color refinement — 2026-12-16

- The floating panel activates its own dark theme because the body-level portal is outside the app's original dark wrapper.
- Voice-message bubbles now use distinct blue user and dark-blue assistant surfaces; native audio players use dark controls.
- Voice-message microphone colors distinguish idle/listening (cyan), recording (rose) and transcription (violet).
- Live voice has a dark-blue stage with high-contrast labels and buttons: cyan ready/listening, rose recording, violet FAKI speaking/thinking. Transcript textarea and action buttons have explicit contrast styles.
- Latest code revision: `b8fc38b3c8ab7b29f351a71be2c824ec55eff8f9`. At last poll, tests run `49913667007` pending, operations-MySQL run `49913666832` queued and security run `49913666914` in progress. Browser, voice, FAKI visual/frontend and formatter workflows were still queued/in progress. No final pass is claimed.
- Local WAMP/browser color acceptance is still required.

## Delivered

- Transparent reusable Glyph flame with sleeping/waking eyes, blink sequence, travelling energy orbit, delayed halo and animated voice waves.
- Global floating launcher uses the flame on normal application pages; the full `/ai` page uses its integrated hero flame without a duplicate global launcher.
- Accessible open/close labels, Escape-close focus return and a named floating dialog.
- The floating panel and full `/ai` page reuse the existing authenticated `AssistantChat`, local AI runtime, history, tools, workspace scope, voice-message and live-voice flows.
- Flame microphone remains explicit user hold/release; no automatic or hidden recording.
- Status changes follow actual runtime, chat, transcription and live-voice state.
- Updated relevant AI/FAKI/Juliet frontend contracts, browser fixture and select contrast.

## Current validation status

- Earlier baseline `8454babd392c760ef2935af5949c37c0e141f234` had the passed checks listed below; those historical results do not prove this later UI refinement.
- Current UI code HEAD `f7da6c89209de9df0199fb38cb858c061cdafecf`: push-triggered tests run `49912909516` pending, operations-MySQL run `49912909557` queued, and security-audit run `49912909694` pending at the last check.
- An intermediate candidate exposed Oxfmt differences in changed AI files; those exact formatter changes were applied before the current HEAD. Fresh validation on this current HEAD is still required.
- Local WAMP/browser acceptance has not been performed.

## Earlier validation on baseline code HEAD

Passed:
- Full SQLite/static/frontend tests workflow: PHPUnit, receipt integrity, workflow regressions, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, build and loyalty regression.
- AI browser/accessibility validation, including browser-to-Laravel API and approval lifecycle.
- AI Core static/frontend and SQLite validation.
- AI Persian voice validation after retry: Piper-to-Whisper round trip, live WebSocket ASR/TTS and replay protection.
- WAMP AI setup contracts.
- Assistant 4 formatting validation.
- Assistant 1 non-Moadian SQLite validation.
- Security audit.
- FAKI frontend contracts, TypeScript/build and dedicated MySQL voice persistence checks.

Infrastructure / external caveats:
- Generic operations-MySQL and payment-gateway jobs failed before application tests at Docker container initialization (registry authentication/rate limiting); these are not code-test failures.
- Juliet AI validation's MySQL job hit the same container initialization problem; its frontend and visual jobs passed.
- FAKI responsive visual validation was still running at the last poll.
- Owner-side manual WAMP acceptance remains required, especially browser microphone permissions and the local Qwen/Ollama runtime.

## Get an isolated preview on Windows WAMP

Keep the existing `C:\\wamp64\\www\\lenya` working tree on `development`. Use a separate Git worktree so testing the feature does not switch or overwrite the user's current branch.

Run in PowerShell:

```powershell
$source = "C:\\wamp64\\www\\lenya"
$preview = "C:\\wamp64\\www\\lenya-flame-preview"

Set-Location $source
git status --short
git fetch origin

if (Test-Path $preview) {
    throw "Preview folder already exists. Inspect it manually; do not overwrite it."
}

git worktree add --detach $preview origin/feature/flame-ai-assistant

if (Test-Path "$source\\.env") {
    Copy-Item "$source\\.env" "$preview\\.env"
}

Set-Location $preview
git rev-parse HEAD
composer install --no-interaction
npm ci
npm run build
php artisan serve --host=127.0.0.1 --port=8001
```

After copying `.env`, set `APP_URL=http://127.0.0.1:8001`. Point `DB_DATABASE` to a separate preview database (create/import a safe copy first); do not let preview writes or test migrations touch the main local database. No migration was added by this UI refinement, but the wider feature branch may contain other changes based on its development base.

Verify:
- `http://127.0.0.1:8001/dashboard` — global floating Flame launcher.
- `http://127.0.0.1:8001/ai` — full AI experience with the repeated toolbar hidden and compact composer.

Do not switch the existing development working tree, stash, reset, clean or overwrite any local modifications.

## Current changed files

- `resources/js/components/ai/flame-assistant-visual.tsx`
- `resources/js/components/ai/flame-assistant-visual.css`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`
- Root and detailed checkpoints.

## Next action

Owner performs manual WAMP/browser acceptance with the actual local model and grants microphone permission. Keep PR #159 Draft and do not merge to `development` or `main` without explicit owner approval.


## Latest toolbar/composer refinement — 2026-12-16

- UI commit: `3682f996911a0467840608110302c83a12edec6d`; test fix: `b340c078da6abb249717b91a5fa07d4e9b564185`; formatting fix: `2ca0c47a6018fbdccbdaa070c6d49757996c3def`.
- Removed the inner header from the full `/ai` page as well as the floating panel; outer floating panel controls are retained.
- Welcome spacing is adaptive; composer starts at 40px and grows to 144px; mic/send controls are 36px.
- Current exact-head GitHub Actions: tests `49922741119`, operations-MySQL `49922741106`, security audit `49922741048`. At handoff edit these were still in progress; check the final status before treating the code as CI-green.
- Previous AI browser fixture failure remains unverified on this branch head. Owner-side local WAMP visual acceptance, microphone permissions and Qwen/Ollama runtime are outstanding.
- Current branch head before this documentation commit: `2ca0c47a6018fbdccbdaa070c6d49757996c3def`. PR #159 remains Draft/open/unmerged; never merge without explicit owner approval.


## Final toolbar/composer + keyboard focus correction — 2026-12-16

- UI commit: `3682f996911a0467840608110302c83a12edec6d`; related contract correction `b340c078da6abb249717b91a5fa07d4e9b564185`; Oxfmt follow-up `2ca0c47a6018fbdccbdaa070c6d49757996c3def`; focus contract update `ca2c9d47d2f3b89bc6db228a931cc7878ec78b6c`; current application/test code commit `540fcf7db37f47558c0f137af5233439434e289d`.
- The repeated inner toolbar has been hidden in both the floating chat and full `/ai` page. The outer floating panel header remains.
- Welcome area uses responsive spacing. Composer starts at 40px and grows to 144px, then scrolls internally. Microphone and send buttons are 36px.
- Old Assistant4 contract used the obsolete `closeOnEscape` symbol; updated to the actual `handleKeyDown` listener and focus-wrap behavior.
- Exact-head CI: security audit `49925016145` passed; tests `49925016077` still running at the full SQLite PHPUnit stage; MySQL 8.4 `49925016084` still running the full Laravel suite at this note's time. Recheck outcomes before calling it green.
- The current tests workflow skips `assistant4-browser` for this branch. Older AI browser run `49916609888` failed to find the fixture composer and remains unverified on this branch head.
- The isolated preview worktree recipe above remains the recommended WAMP path; use a separate preview database, do not switch or overwrite the user's `development` checkout.
- PR #159 remains Draft/open/unmerged. No change was made to `development` or `main`.


## Exact-head CI results and preview readiness — 2026-12-16

- Application/test code commit: `540fcf7db37f47558c0f137af5233439434e289d`.
- Tests run `49925016077`: success (SQLite suite, receipts, workflow regression, migration rollback/reapply, static quality/format, OpenAPI, frontend contracts, build and SQLite loyalty regression).
- MySQL 8.4 run `49925016084`: success (migrations, complete Laravel suite, rollback/reapply).
- Security audit run `49925016145`: success.
- The dedicated AI browser job was skipped by the workflow branch filter. Older browser fixture run `49916609888` failed to mount the composer; this remains a manual/browser QA item, not an asserted pass.
- The separate worktree procedure above can now be used to preview this branch without switching the main `development` checkout. Confirm the preview database is separate before starting the application.
- Additions in this task include `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` as well as `tests/Frontend/AI/flame-assistant-contract.test.mjs`; previous changed application files remain listed above.
- Current code is validated by CI, but no WAMP manual acceptance has been performed by the assistant. PR #159 is still Draft/open/unmerged; do not merge until the owner reviews the local preview and explicitly authorizes it.


## Persistent flame launcher and angular visor update — 2026-12-16

- While FAKI is open, the same flame launcher remains visible above the overlay in its usual fixed bottom-right position. Clicking the flame closes the floating panel and restores the page; the close X, Escape and backdrop click remain available.
- The focus trap includes the visible flame control and remains within the accessible dialog.
- The eye design is now a sharp, narrow cyan visor with angular brow lines and matching angular sleeping lids instead of round, cartoon-like pupils. Existing wake/sleep and reduced-motion transitions remain.
- Source parent revision: `39b73b49e355f9cff4211c9282d9db84e26fe506`. New exact branch HEAD and CI results are recorded in the detailed checkpoint after GitHub validation.
- Changed files are listed in `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`. Manual WAMP confirmation is still required.


## Fixed launcher baseline while the dialog is open — 2026-12-16

- Follow-up to the persistent-launcher change: the launcher microphone rail is collapsed while the modal is open. This keeps the canvas stage at the same fixed bottom-right viewport coordinates and prevents the expanded voice control from lifting the flame by its own height.
- The standard composer and the three in-panel modes remain available; the launcher microphone remains available again when the panel closes.
- The visibility prop is accessibility-aware: the hidden launcher mic is removed from keyboard focus and the accessibility tree while the dialog is open.
- Parent HEAD: `4bdeb3c4f8a2c344970924d237e39448f72556e0`. Exact resulting branch HEAD and CI conclusions are recorded after the update.
- Manual WAMP visual acceptance is still required for actual viewport/safe-area behavior.


## JSX formatting and launcher layer contract — 2026-12-16

- Normalized the AssistantLauncher JSX indentation after the two UI slices and replaced the conditional utility-class string with an explicit numeric zIndex style (2 above the modal while open, 80 in its normal closed state).
- Added a stable frontend contract for the open/closed launcher stacking level.
- Source parent: e93d94d71abb7e89aea3a3304fc02fbc8a8ce944.
- Exact-head formatting, frontend contracts, build, MySQL and security validation remain pending on the resulting commit. Earlier exact-head CI from 540fcf7 is green but does not validate these changes.
- Manual WAMP visual acceptance remains open. PR #159 remains Draft/open/unmerged; no changes to development or main.


## Latest recorded state — 2026-12-16

- Feature branch: feature/flame-ai-assistant.
- Latest application/test code commit: 1fcb3cbfed62b4ea5d535e696538e20ed281a354.
- Changes since 39b73b49: persistent flame launcher in the floating modal, accessible dialog/focus scope including the launcher, blur pseudo-layer, angular cyan visor eyes, launcher microphone rail collapsed while open to preserve exact flame position, normalized JSX formatting and expanded regression assertions.
- Exact-head CI snapshot for code commit 1fcb3cbfed62b4ea5d535e696538e20ed281a354:
  - tests run 49936204764: pending (the prior run on e93d94d is still executing quality/SQLite PHPUnit; this latest run has not started its quality job yet).
  - operations-mysql run 49936204730: in progress.
  - security-audit run 49936204766: success.
  - AI browser validation remains skipped by the branch filter; do not treat as passed.
- Manual Windows/WAMP visual and interaction acceptance is still outstanding. Required acceptance: flame remains at bottom-right at the same position while FAKI is open; clicking it closes the panel; X/Escape/backdrop remain available; the visor eyes read clearly at launcher size.
- Governance: PR #159 remains Draft/open/unmerged and targets development. development SHA e83adac55c9f29788949b6dc11d39f3e59a690e9 and main SHA 6f878f5185a94fc7e0757593202f8948fccdd7bd were unchanged in this review. No merge or main/development write was performed.
- Next: wait for exact-head tests and MySQL run conclusions; repair only concrete failures on feature/flame-ai-assistant; then pull the latest feature branch into the owner's local checkout for WAMP confirmation. Never merge PR #159 without explicit permission.


## FAKI wake/sleep interaction refinement — 2026-12-17

- Code/test commit: `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b`.
- The floating panel and launcher now remain mounted in one portal. Clicking the flame toggles both the panel transition and the flame's wake/sleep state without canvas remounting.
- Panel/backdrop animate through opacity and transform; panel transitions are reduced to 120ms for `prefers-reduced-motion`. Dialog focus trap and body scroll lock only run while open; the closed panel is inert.
- Eyes are larger, sharper and higher contrast; waking completes over about 1.22s and sleeping eases over 820ms.
- Exact-head CI when this note was written: tests `49937789489` in progress; MySQL `49937789412` in progress; security audit `49937789488` in progress. Recheck before reporting.
- AI browser automation and manual WAMP interaction/visual review are still outstanding. Do not treat either as passed.
- PR #159 remains Draft/open/unmerged. Latest known development/main SHAs remain `e83adac55c9f29788949b6dc11d39f3e59a690e9` and `6f878f5185a94fc7e0757593202f8948fccdd7bd`; neither was modified.

### Manual preview acceptance checklist
1. Click the flame: eyes should brighten/open gradually while the panel and backdrop appear softly.
2. Click the flame again while the panel is open: the panel should fade/settle away and the eyes close smoothly, leaving the same launcher in its familiar bottom-right position.
3. Repeat with X, Escape and backdrop dismissal; confirm the body can scroll after close and focus returns to the flame.
4. Check the visor clarity at normal browser zoom and at a narrow viewport; verify reduced-motion preference avoids the full animation.

Keep the existing `C:\\wamp64\\www\\lenya` development checkout untouched. Continue using the separate `C:\\wamp64\\www\\lenya-flame-preview` worktree only after inspecting its existing contents; do not overwrite or delete it. Use a separate preview database.


## SSR-safe persistent portal follow-up — 2026-12-17

**Application/test correction:** `6f763a70ca20eced49172495770460d73fbb445a`.
- Added a client-mount readiness guard before creating the `document.body` portal. This preserves the always-mounted flame/panel behavior after hydration while avoiding a server-render reference to `document`.
- Added a static regression assertion for the hydration guard.
- Exact-head push workflows: tests run `49937995553` pending; operations-MySQL run `49937995456` pending; security-audit run `49937995525` in progress. Recheck their completed conclusions before reporting.
- The previous code commit `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` had full tests and MySQL runs still executing at last poll; its security audit passed. It is superseded by this correction.
- Manual WAMP visual/interaction acceptance and dedicated AI browser validation are still not completed.
- PR #159 remains Draft/open/unmerged. `development` and `main` remain unchanged.


## Final focus-contract alignment for SSR-safe portal — 2026-12-17

- Test-only follow-up commit: `314d39b016b51600fdbea41618bc9022246719ed`.
- Updated the frontend contract to assert the current focus-effect guard `if (!open || !portalReady) return;` after the client-hydration safeguard was introduced.
- This commit contains no application behavior change; the animation and persistent portal code remain at `6f763a70ca20eced49172495770460d73fbb445a`.
- Exact-head push workflows for `314d39b016b51600fdbea41618bc9022246719ed` had not appeared in the Actions listing at the time of this checkpoint update. The previous application commit's runs: tests `49937995553` pending; MySQL `49937995456` in progress; security audit `49937995525` success. Check the latest head for newly registered workflows before reporting final validation.
- PR #159 remains Draft/open/unmerged. Latest verified `development` SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed.
- Manual WAMP acceptance and AI browser validation remain open.


## CI poll update — 2026-12-17

- Exact application/test commit: `314d39b016b51600fdbea41618bc9022246719ed`.
- Security audit run `49938160244`: **success**.
- Tests run `49938160324`: **in progress**; quality job `153919310655` is currently running the full SQLite PHPUnit suite. Purchase/workflow/migration checks, static quality, OpenAPI lint, frontend contracts and build have not started yet in this job.
- MySQL run `49938160212`: **in progress**; MySQL 8.4 migrations are currently running. Complete Laravel suite and rollback/reapply checks have not started yet.
- AI browser job is **skipped** by branch filter, so it remains an owner-side WAMP acceptance item.
- At this poll, no test or MySQL conclusion is available. Do not mark the branch CI-complete yet.
- No branch governance changes: PR #159 remains Draft/open/unmerged; development SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9` and main SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` remain unchanged.


## Update before the final development merge — 2026-12-17

- Latest development baseline incorporated into the isolated Flame candidate: `8a1e3cb34df6353b6d6f3d6cf56e535425a8da96`.
- Flame branch content and the newer reservation/check-in/check-out lifecycle work are now combined in one candidate; neither the existing WAMP project nor its environment file/database is modified by this repository-side work.
- The latest pre-sync CI completed FAKI frontend and 1680x936 visual validation, screenshot-diff/SSIM evidence, private voice persistence/access-isolation tests, MySQL 8.4 voice/chat API tests, SQLite suite/build/contracts, security, payment and Persian audio round-trip successfully.
- One browser fixture issue was corrected: the full-page chat composer is now selected within `.lenya-ai-experience__chat-panel`, not by a global duplicate ID, and the locator uses the textarea's actual accessible name.
- After merge, update the local preview by fetching `origin/development` and checking out the exact merged SHA only after confirming the preview worktree is clean. Do not copy the main project database into the preview and do not run migrations until a separate preview database is selected and verified.
- Manual WAMP, microphone-permission and local Qwen/Ollama tests remain owner-side acceptance items.


## Windows/WAMP handoff update — 2026-12-17

The repository-side candidate now includes Flame AI Assistant and the latest development branch-management merge. Use the existing checkout at `C:\\wamp64\\www\\lenya`; do not clone over it or copy a production database into a test environment.

After PR #159 is confirmed merged, run this PowerShell block from a fresh terminal. It deliberately stops if there are local modifications, so it cannot overwrite uncommitted work.

```powershell
$ErrorActionPreference = "Stop"
$repo = "C:\\wamp64\\www\\lenya"

Set-Location $repo
git status --short --branch

if (git status --porcelain) {
    throw "Working tree is not clean. Preserve or commit local work before updating."
}

git fetch origin
git switch development
git pull --ff-only origin development

git status --short --branch
git log -1 --oneline
```

Expected final branch: `development`, tracking `origin/development`, with a clean worktree. The exact merge SHA will be recorded after the PR merge is verified.

For application acceptance, use the project's normal local WAMP/Vite startup procedure. Test AI in a separate local environment, explicitly grant microphone permission only when testing voice, and verify Ollama/Qwen availability from the local machine. Do not run destructive migrations or alter the existing WAMP database as part of this checkout update.

## Confirmed merge result and local checkout update — 2026-12-17

- PR #159 is merged and closed.
- Merge commit now on `development`: `2d0c1ea66f7355d1d7625806d95c84475ac6a1bf`.
- CI on merged feature head `28d46c5` is green, including the real AI browser/API/form approval flow and full SQLite/MySQL 8.4 suites.
- `main` remains unchanged.
- The repository CI WAMP setup checks passed, but the application was not started on the user's actual Windows PC in this session.

Use this exact PowerShell block to bring the current merged development branch into the existing WAMP checkout. It will stop rather than overwrite local changes.

```powershell
$ErrorActionPreference = "Stop"
$repo = "C:\\wamp64\\www\\lenya"

Set-Location $repo
git status --short --branch

if (git status --porcelain) {
    throw "Working tree is not clean. Preserve or commit local work before updating."
}

git fetch origin
git switch development
git pull --ff-only origin development

git status --short --branch
git log -1 --oneline
git rev-parse HEAD
```

Expected merge commit at the time of this handoff: `2d0c1ea66f7355d1d7625806d95c84475ac6a1bf`. A later documentation-only commit may advance the branch further; the resulting `git rev-parse HEAD` is authoritative.

After updating, run the usual local WAMP/Vite startup procedure. Keep the existing database unchanged. Verify the animated Flame launcher, open/close/focus behavior, microphone permission and local Ollama/Qwen availability separately.

---

## Current WAMP test handoff — 2026-12-17

- Authoritative source: `development` at application commit `80edf02be98feafc30e96ca14b8326f47430119c` before this handoff documentation update. This commit contains the floating Flame Drag & Drop, persistent positioning, simplified cyan eyes, rising/fanning ember glyphs, browser regression, and removal of the obsolete `flameTime` lint warning.
- `main` remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`; it was not changed.
- Current exact-head CI at application commit `80edf02be98feafc30e96ca14b8326f47430119c`: security audit passed; AI browser/API/form workflow and Persian voice workflow were running; the full tests workflow had just been queued. The immediate predecessor's browser suite passed all 13 tests including drag/reload/click persistence, real Laravel AI API and action/form lifecycle; Persian voice and MySQL 8.4 had passed on the preceding candidate. Do not report the full test/build as green until the new exact-head tests workflow completes.
- Local Windows checkout previously confirmed by the owner: `C:\\wamp64\\www\\lenya`, branch `development`, remote `origin` points to this repository. Do not clone over this directory and do not touch `main`.
- Do not use the older preview-worktree instructions above that target `feature/flame-ai-assistant`; that feature has already been incorporated into `development`. The current target for local acceptance is `origin/development`.

### Safe PowerShell update

Run from a fresh PowerShell window:

```powershell
$ErrorActionPreference = "Stop"
$repo = "C:\\wamp64\\www\\lenya"

Set-Location $repo
git status --short --branch

if (git status --porcelain) {
    throw "Working tree is not clean. Stop here and preserve local changes before updating."
}

git fetch origin
git switch development
git pull --ff-only origin development

$actual = (git rev-parse HEAD).Trim()
git status --short --branch
git log -1 --oneline
Write-Host "Checked out development commit: $actual"
```

The status guard prevents overwriting local modifications; `--ff-only` prevents an implicit merge or rebase. If the guard stops, do not run reset, clean, stash-pop, or force operations automatically; inspect and preserve the local work first.

### Start and test

- Use the existing WAMP/Laravel startup routine. For the Laravel development server, run `php artisan serve --host=127.0.0.1 --port=8000`; in a second terminal run `npm run dev` (or use the established WAMP/Vite process if already configured).
- Open `http://127.0.0.1:8000/dashboard`.
- Test drag from the flame body, drop at several positions, browser reload, navigation to another page and back, viewport resizing, mobile touch, and clicking after a drag. Confirm the flame stays inside the viewport and that drag does not open the assistant accidentally.
- Test eyes/ember rendering at normal zoom and check `prefers-reduced-motion`.
- The UI-only Flame change adds no database migration. Keep the existing database intact; do not run `migrate:fresh`, `db:wipe`, or copy a production database. Do not run any migration unless the local schema mismatch is separately confirmed and the active database is verified.
- Microphone permission and local Ollama/Qwen inference are separate manual checks and are not required to validate launcher drag behavior.

### Local acceptance status

The assistant cannot access or launch the owner's Windows/WAMP environment from this session. Repository-side browser validation passed on the preceding candidate; owner-side visual/touch acceptance remains pending. Record the observed result and actual local `git rev-parse HEAD` after testing.


---

## Current WAMP acceptance handoff — Flame mic and launcher physics — 2026-12-17

**Verified source:** \`development\` at CI-complete code/config commit \`0258b54d4c673f2b15fc3cfeb542e9a765a66bb5\` (the latest branch may advance by checkpoint-only commits after this note).

### What is included
- The microphone under the awakened Flame no longer has the colored horizontal foot line underneath it. The icon retains its curved holder and vertical stem.
- Slow drag/drop leaves the launcher in place. A faster release throws it with smoothed velocity, bounded speed, damped viewport-wall bounces and friction until it settles. Grabbing the launcher during flight interrupts the current motion.
- Its final position persists through reload/navigation using the existing localStorage key.
- Reduced-motion preference disables the throw/flight animation.
- The CI-only test-server rate budget adjustment does not change application or production rate limits.

### Verified checks
- Corrected full tests run \`49962932820\`: **success** — SQLite suite and migration rollback/reapply, static quality, OpenAPI, frontend contracts/build, loyalty checks, Assistant 4 browser/API/action lifecycle, live Qwen3.5, and Persian Piper/Whisper.
- Assistant 4 browser/axe suite: **13 passed, 0 failed**.
- Operations MySQL 8.4 run \`49962308652\`, security \`49962308696\`, Persian voice \`49962308635\`, AI browser \`49962308632\`, and formatter \`49962308646\`: **success**.
- Gated staging load test was skipped by its workflow condition; no claim is made that it passed.
- No database migration was introduced for this UI change. Preserve the existing WAMP database.

### Safe PowerShell update
Run in the existing Windows checkout. This stops if there are local modifications; do not bypass the guard by resetting, cleaning, or stashing local changes.

\`\`\`powershell
$ErrorActionPreference = "Stop"
$repo = "C:\wamp64\www\lenya"

Set-Location $repo
git status --short --branch

if (git status --porcelain) {
    throw "Working tree is not clean. Stop here and preserve local changes before updating."
}

git fetch origin
git switch development
git pull --ff-only origin development

$actual = (git rev-parse HEAD).Trim()
git status --short --branch
git log -1 --oneline
Write-Host "Checked out development commit: $actual"
\`\`\`

### Build and run
After the fast-forward succeeds:

\`\`\`powershell
composer install
npm ci
npm run build
php artisan optimize:clear
\`\`\`

For local development, start Laravel in one terminal:

\`\`\`powershell
php artisan serve --host=127.0.0.1 --port=8000
\`\`\`

And Vite in another terminal:

\`\`\`powershell
npm run dev
\`\`\`

Open \`http://127.0.0.1:8000/dashboard\`.

### Manual acceptance
1. Click the flame once to wake it and confirm the colored underline below the microphone is gone.
2. Confirm the microphone control remains visible and usable; grant microphone permission only if testing voice recording.
3. Drop the flame slowly, then drag and release quickly; check the wall/corner bounces, gradual stop, and ability to grab it during flight.
4. Reload and navigate between pages; confirm the final resting position persists. Also check touch and reduced-motion behavior.

The Windows/WAMP machine has not been accessed from this session, so local checkout and visual acceptance are **not yet confirmed**. After running the commands, send \`git status --short --branch\` and \`git rev-parse HEAD\` so the checked-out SHA can be verified.

\`main\` is unchanged at \`6f878f5185a94fc7e0757593202f8948fccdd7bd\`. No PR was merged. No migrations or production throttling settings were changed.


---

## Latest WAMP acceptance handoff — Flame microphone toggle — 2026-12-17

**Current development candidate:** \`faaa07f334cb80309382277e8a7c64a918b4c9ef\` (formatter-only update after the code/test candidate \`b9ecd25d654a16b85647e07cbc6b7f3d83496fa3\`).

### Fix
The microphone was hidden because the launcher was passing \`showMicrophone={!open}\`. Opening the assistant on the same click made this prop false. It now passes \`showMicrophone={awake}\`: first flame click shows the mic while waking/opening the assistant; second flame click closes/sleeps it and hides the mic. Panel behavior and push-to-talk interaction remain intact.

### Validation
- Assistant 4 browser/axe: **14 passed, 0 failed**, including the new two-click microphone visibility test.
- Real browser-to-Laravel API and action/form lifecycle: success.
- Security audit, Persian voice workflow, frontend formatting: success.
- Full SQLite test run \`49964172593\` and MySQL 8.4 full Laravel suite \`49963909668\` were still in progress when this handoff note was written; check their final outcomes before considering all CI complete.
- No database migration. Do not reset or replace the existing local database.

### Safe PowerShell update
Run from the existing checkout. The guard stops when local changes exist.

\`\`\`powershell
$ErrorActionPreference = "Stop"
$repo = "C:\wamp64\www\lenya"

Set-Location $repo
git status --short --branch

if (git status --porcelain) {
    throw "Working tree is not clean. Stop here and preserve local changes before updating."
}

git fetch origin
git switch development
git pull --ff-only origin development

$actual = (git rev-parse HEAD).Trim()
git status --short --branch
git log -1 --oneline
Write-Host "Checked out development commit: $actual"
\`\`\`

Expected code candidate is \`faaa07f334cb80309382277e8a7c64a918b4c9ef\`; checkpoint-only documentation commits may move the latest branch SHA afterward, so the exact \`git rev-parse HEAD\` output is authoritative.

Open \`http://127.0.0.1:8000/dashboard\`. Click the flame once: the mic rail must appear. Click it again: the mic rail must disappear. Click once more and verify the microphone still starts/stops push-to-talk. Confirm panel open/close behavior remains as before.

The WAMP machine has not been accessed from this session; the local checkout and visual acceptance are still unconfirmed.
\`main\` remains untouched at \`6f878f5185a94fc7e0757593202f8948fccdd7bd\`. No merge was performed.
