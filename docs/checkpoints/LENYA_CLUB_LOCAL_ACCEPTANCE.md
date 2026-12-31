# Lenya Club — Local Acceptance Checklist

This checklist is for Windows/WAMP acceptance of Lenya Club on its isolated feature branch. It is not an instruction to merge or port the branch into `development`. Keep the existing local checkout and database intact.

## Candidate references

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Branch: `feature/lenya-club-complete-experience`
- Application/test candidate SHA: `82945b4e743d39d47e53200028b0acddc40468a1` (quota snapshot expectation corrected; exact-head CI still pending). (later docs-only commits may follow)
- Read-only base observed during this checkpoint: `development` at `2cb51fa33a9f9b8ce92dd30d1e6b4c7e2cbffe6b`..
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison at this checkpoint: 77 ahead / 216 behind `development`; the refs are diverged. Do not synchronize by merge/rebase during local acceptance.
- Confirm the current remote feature branch and `docs/CLUB_IMPLEMENTATION_CHECKPOINT.md` before testing; newer commits may supersede the application/test SHA.
- Do not merge, rebase, cherry-pick, or switch to `development` as part of this acceptance run.

## 1. Safe checkout

In PowerShell:

```powershell
cd C:\wamp64\www\lenya
git status --short --branch
git fetch origin
git branch --show-current
```

Do not switch branches while the working tree has uncommitted changes. Preserve or commit those changes separately first. If the feature branch does not exist locally:

```powershell
git switch --track origin/feature/lenya-club-complete-experience
```

If it already exists locally and is clean:

```powershell
git switch feature/lenya-club-complete-experience
git pull --ff-only origin feature/lenya-club-complete-experience
```

Confirm the branch and exact current remote SHA before testing:

```powershell
git branch --show-current
git rev-parse HEAD
git status --short --branch
```

The active branch must remain `feature/lenya-club-complete-experience`. Do not run reset --hard, force-pull, rebase or merge. Do not modify `development` or `main`.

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

A local pass is owner-side acceptance only. Release readiness additionally requires exact-head SQLite/quality, MySQL 8.4, migration rollback/reapply and security workflows to pass. Browser/WAMP acceptance remains a separate requirement. Do not modify main.


## Candidate update — 2026-12-31
- Exact application/test candidate: `82945b4e743d39d47e53200028b0acddc40468a1`.
- Exact-head dependency security audit: success (`52989540428`).
- Exact-head SQLite/quality (`52989540589`) and MySQL 8.4 (`52989540423`) were still running when this note was updated; no pass is claimed.
- Before local checks, verify the current feature branch and checkpoint again. Do not switch branches with a dirty worktree, reset the database, or use destructive migration commands.

## 7. Post-merge local acceptance candidate — 2026-12-31

- PR #211 has been merged into development.
- Merge commit: 021df961579f29c3eaf1c9b566e9632f2dd379ff.
- Target branch: development; main remains unchanged.
- Before syncing, confirm the local worktree is clean and on development. Safe PowerShell sequence:

```powershell
cd C:\wamp64\www\lenya
git status --short --branch
git branch --show-current
git fetch origin
git pull --ff-only origin development
git rev-parse HEAD
php artisan migrate:status
```

- Do not run migrate:fresh, database reset, rollback, or destructive commands against the existing local database. Take a verified backup before applying any pending forward migrations.
- CI on the source candidate had successful security and Scanner browser checks, but frontend contracts and MySQL reported failures. Four Club-specific contract checks need follow-up; MySQL's single dashboard-background-speed failure was reproduced on the preceding development baseline. Fresh post-merge CI remains pending review.
- Owner-side acceptance is still required at 375px, 768px and 1440px, including RTL/LTR, light/dark, keyboard, visible focus, screen reader, reduced motion, loading/empty/error states and no horizontal overflow.
- Record the local SHA, migration status and actual test results here after running them; do not mark acceptance complete before execution.