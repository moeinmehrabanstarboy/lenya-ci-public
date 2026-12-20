# Lenya Club — Local Acceptance Checklist

This checklist is for the isolated Windows/WAMP review of the feature branch. It does not authorize merging into development or changing main.

## Candidate references

- Branch: feature/lenya-club-personal-experience
- Application/test code currently under validation: bba4c9ac8828c8049ac876e1a0f95cdf43e1fb41
- Re-read docs/checkpoints/LENYA_CLUB.md for the current branch HEAD and exact CI results before testing.
- Keep the existing local development checkout and database intact.

## 1. Safe checkout

In PowerShell:

```powershell
cd C:wamp64wwwlenya
git status --short --branch
git fetch origin
```


Do not switch branches while the working tree has uncommitted changes. Preserve or commit those changes separately first. If the branch does not exist locally:

```powershell
git switch --track -c feature/lenya-club-personal-experience origin/feature/lenya-club-personal-experience
```


If it already exists and is clean:

```powershell
git switch feature/lenya-club-personal-experience
git pull --ff-only origin feature/lenya-club-personal-experience
git status --short --branch
git rev-parse HEAD
```


Confirm the resulting SHA against the current feature-branch HEAD and checkpoint. Do not use reset --hard, force-pull, rebase or merge.

## 2. Database and environment protection

- Review git status and the existing .env before setup.
- Back up the existing local database with the database's normal backup tool and keep the backup outside the repository. Do not paste credentials into commands or logs.
- Inspect pending migrations first:

```powershell
php artisan migrate:status
```


- Only after a verified backup and review of pending Club migrations, apply normal forward migrations:

```powershell
php artisan migrate
```


- Never use migrate:fresh, migrate:refresh, broad rollback or database reset on the existing WAMP database for this acceptance run.
- Keep .env, database dumps, generated exports and user data out of Git.

## 3. Build and automated checks

```powershell
composer install
npm ci
php artisan optimize:clear
php artisan migrate:status
php artisan test --filter=LenyaClub
php artisan test --filter=FlameAvatarPreference
npm run test:frontend:contracts
npm run types:check
npm run build
```


Run the full php artisan test suite as well when the local environment and database are configured for the complete project test suite. Record actual output; do not infer passing status from a successful build.

## 4. Manual Club acceptance

Use at least two normal user accounts plus a platform-admin account. Verify:

- /club: XP total, level, next-level progress, daily/weekly caps, consecutive XP days, recent XP ledger, badges and mission progress.
- /missions: one-time, daily, weekly and monthly missions; submitted/rejected/completed states; XP is awarded once only after server-verified completion.
- Avatar settings (/settings/avatar): all seven Visi figures render; locked figures show required XP; a direct request for a locked avatar is rejected; unlocked preference persists after reload.
- /club/games: inventory and finance scenarios; correct/wrong answer feedback; repeating a submission does not award XP twice; another user's attempt is inaccessible.
- /club/flame: private conversation, quota feedback, retry behavior, and no leakage of one user's history/quota into another account.
- /club/qr: create, list, download and delete personal QR codes; invalid URI schemes and low-contrast color combinations are rejected; another user cannot access the saved QR.
- /club/posters: edit a template, save, reopen and export; verify another user cannot read, download or delete the poster.
- /admin/growth/club: manage levels, badges, scenarios, templates and quotas; inspect aggregate statistics and recent administrative audit events; verify normal users receive 403.
- Verify users without admin permissions never receive privileged management controls or endpoints.

## 5. UI, accessibility and regression review

Check the Club dashboard, games, avatar settings, Flame Lab, QR and poster studio at 375px, 768px and 1440px widths. Review RTL layout, light/dark themes, keyboard-only navigation, visible focus, screen-reader labels, reduced-motion preference, loading/empty/error states, and no horizontal overflow. Check that the existing Lenya visual language and global application shell remain consistent.

## 6. Acceptance record

Record:
- Exact branch and SHA tested.
- Database backup location (not the dump itself) and migration names applied.
- Commands executed and pass/fail summaries.
- Browsers/devices and viewport sizes used.
- Any defects with reproduction steps and screenshots that do not expose personal data.

A local pass is owner-side acceptance only. Merge readiness additionally requires exact-head SQLite/quality, MySQL 8.4, migration rollback/reapply and security workflows to pass. Browser/WAMP acceptance remains a separate requirement. Do not merge this branch or modify main without explicit authorization.
