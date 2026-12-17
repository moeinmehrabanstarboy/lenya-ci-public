# Windows / WAMP Local Testing Handoff

## Owner environment (from mission brief)
- Project: `C:\\wamp64\\www\\lenya`
- PHP 8.4, Composer 2.10, Node.js 24, npm 11
- Local host: `http://127.0.0.1:8000`

## Safety
- Do not use `migrate:fresh`, `db:wipe`, database deletion, or reset commands.
- Preserve the existing local database.
- For migration testing, create a separate empty test database and configure a separate env file; run only forward migrations against that test database.
- Never commit `.env`, real credentials, session tokens or local data.

## Planned update (after branch is ready)
```powershell
cd C:\\wamp64\\www\\lenya
git status --short --branch
git fetch origin
git switch development
git pull --ff-only origin development
git switch --create feature/lenya-spa-pwa-platform --track origin/feature/lenya-spa-pwa-platform
composer install
npm ci
npm run build
php artisan optimize:clear
php artisan serve --host 127.0.0.1 --port 8000
```

If the branch already exists locally, inspect `git status` first and use `git switch feature/lenya-spa-pwa-platform`; do not overwrite local edits.

## PWA checks
- `http://127.0.0.1:8000` on localhost is treated as a secure context by modern browsers for service-worker development; remote LAN IPs generally require HTTPS.
- Verify `/manifest.webmanifest`, icon responses and `/sw.js` in DevTools.
- Install on Android Chrome from browser UI when eligible.
- On iPhone/iPad Safari, use Share → Add to Home Screen; install controls differ from Chromium.
- Test Offline only with non-sensitive app shell/draft data. Confirm private pages/API are not cached and show a safe fallback.
- Clear site data only in a dedicated test profile; do not delete browser data needed by the owner's production account.

## Rollback
- Switch back to the original branch after preserving any test notes.
- Unregister only the Lenya service worker in the dedicated test browser profile and clear only the Lenya test origin's storage.
- Do not run destructive migrations or alter the owner's live database.
