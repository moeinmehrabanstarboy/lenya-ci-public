# Windows / WAMP Local Testing Handoff

## Owner environment
- Existing checkout: `C:\wamp64\www\lenya`
- PHP 8.4, Composer 2.10, Node.js 24, npm 11
- Desired local URL: `http://127.0.0.1:8000`

## Safety
- Do not switch or pull the existing development checkout just to test this branch.
- Do not overwrite an existing folder or worktree. Check `git status` before any Git operation.
- Never copy the existing/production `.env` into the test worktree.
- Create a dedicated, empty local test database, for example `lenya_spa_pwa_test`, using the local DB administration tool. Use test-only credentials.
- Do not run `migrate:fresh`, `db:wipe`, database deletion, reset commands or migrations against the owner's existing database.
- Never commit `.env`, real credentials, session tokens or local data.

## Create an isolated detached worktree
Run in PowerShell:

```powershell
Set-Location 'C:\wamp64\www\lenya'
git status --short --branch
git fetch origin --prune
git worktree list

$TestPath = 'C:\wamp64\www\lenya-spa-pwa'
if (Test-Path $TestPath) {
    throw "Test path already exists. Inspect it manually; do not overwrite it."
}

git worktree add --detach $TestPath origin/feature/lenya-spa-pwa-platform
Set-Location $TestPath

composer install --no-interaction --prefer-dist
npm ci

Copy-Item .env.example .env
php artisan key:generate
```

This keeps the existing checkout and its current branch unchanged. The new worktree is detached at the feature branch ref.

## Configure an isolated database
1. Create a new, empty database named `lenya_spa_pwa_test` in the local DB service. Do not select or reuse the existing Lenya database.
2. Edit only `C:\wamp64\www\lenya-spa-pwa\.env`. Set local test connection values and `DB_DATABASE=lenya_spa_pwa_test`.
3. Verify the database name before migrating:

```powershell
Select-String -Path .env -Pattern '^DB_CONNECTION=|^DB_HOST=|^DB_PORT=|^DB_DATABASE='
php artisan config:clear
```

Confirm visually that `DB_DATABASE` is exactly `lenya_spa_pwa_test` and the credentials belong to the isolated local test database. If any value points to the existing/production DB, stop.

Only after that confirmation:

```powershell
php artisan migrate --force
npm run build
php artisan serve --host 127.0.0.1 --port 8000
```

Open `http://127.0.0.1:8000`. Keep the test environment's DB and credentials separate from the original checkout.

## PWA checks
- Verify `/manifest.webmanifest`, icons and `/sw.js` in browser DevTools.
- Use a dedicated browser profile for installation/offline tests.
- Android Chrome: install through browser UI when eligible.
- iPhone/iPad Safari: Share → Add to Home Screen; behavior differs from Chromium.
- Test Offline only with app shell and non-sensitive drafts. Private pages, Inertia and APIs must not be cached or replayed.
- Clear only the Lenya test origin's storage in the dedicated test profile; do not clear data from the owner's normal account profile.

## Rollback
- Stop the local test server.
- Preserve test logs and local-only notes.
- Switch the original checkout only if it was intentionally changed; this handoff does not require that.
- Unregister only the Lenya Service Worker in the dedicated test browser profile.
- Do not remove the test database or worktree until their contents and Git status have been checked. Never alter the original checkout's database.


## Local validation commands

Run these only from the isolated worktree after confirming its .env points to the dedicated test database:

```powershell
# Focused Inertia / tenant isolation regression tests
php artisan test tests/Feature/DashboardTest.php tests/Feature/Security/TenantSwitchTest.php tests/Feature/Workspaces/WorkspaceSwitchTest.php tests/Feature/Security/TenantIsolationTest.php

# Frontend checks and production bundle
npm run check
npm run types:check
npm run test:frontend:contracts
npm run build

# Full backend regression suite
php artisan test

# PWA browser suite (requires the browser test dependencies installed by CI)
npm run test:browser:pwa
```

Record the exact feature commit SHA, PHP/Node versions, database driver, command and exit code. Do not mark any check successful unless it was actually executed in this isolated worktree. If the local environment differs from CI, preserve both results separately.
