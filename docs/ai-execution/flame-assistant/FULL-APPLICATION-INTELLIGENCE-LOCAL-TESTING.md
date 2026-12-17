# Flame AI — Full application intelligence local test handoff

This handoff targets the existing Windows/WAMP project. It uses a separate Git worktree so the current development checkout and its database remain untouched.

## Candidate

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Branch: feature/flame-full-application-intelligence
- Candidate application/test commit: 8ea8d4f581a578fb5769ccf0f2e0b893050f4278
- CI: security audit is green; full SQLite quality/tests and MySQL 8.4 validation are still pending. Do not treat the candidate as fully CI-validated until those runs finish successfully.
- No merge or PR is required for local testing. Do not merge this branch into development or main.

## Create an isolated worktree

In PowerShell:

\`\`\`powershell
$ErrorActionPreference = "Stop"
$source = "C:\wamp64\www\lenya"
$preview = "C:\wamp64\www\lenya-flame-ai-preview"

Set-Location $source
git status --short --branch
if (git status --porcelain) {
    throw "The existing checkout has local changes. Stop and preserve them before continuing."
}

git fetch origin
if (Test-Path $preview) {
    throw "Preview directory already exists. Inspect it manually; do not overwrite it."
}

git worktree add --detach $preview origin/feature/flame-full-application-intelligence
Set-Location $preview
git rev-parse HEAD
git status --short --branch
\`\`\`

The worktree command must resolve to the feature branch's latest remote HEAD. Do not use reset, clean, force, or stash operations to get around a dirty-tree guard.

## Configure an isolated database

Copying the existing .env is optional and must not make the preview point at the main WAMP database. Before starting Laravel:

- Create a separate local test database for this preview.
- Set APP_URL to http://127.0.0.1:8001.
- Set DB_DATABASE to the separate preview database.
- Keep all API credentials local; never commit or paste secrets.
- Do not run migrate:fresh, db:wipe, or destructive seeders against the existing Lenya database.

Then install dependencies and prepare only the isolated database:

\`\`\`powershell
composer install
npm ci
php artisan key:generate
php artisan migrate --force
npm run build
\`\`\`

## Focused backend tests

\`\`\`powershell
php artisan test tests/Feature/Ai/Actions/PersonalFinanceReadToolTest.php
php artisan test tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php
php artisan test tests/Feature/Ai/Extensions/ToolProviderIntegrationTest.php
php artisan test tests/Feature/Ai/NavigationTargetRegistryTest.php
php artisan test tests/Feature/Ai/OpenPersonalAccountPageNavigationTest.php
php artisan test tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php
\`\`\`

Frontend checks:

\`\`\`powershell
npm run test:frontend:contracts
npm run build
\`\`\`

## Start the preview

Terminal 1:

\`\`\`powershell
Set-Location C:\wamp64\www\lenya-flame-ai-preview
php artisan serve --host=127.0.0.1 --port=8001
\`\`\`

Terminal 2:

\`\`\`powershell
Set-Location C:\wamp64\www\lenya-flame-ai-preview
npm run dev
\`\`\`

Open http://127.0.0.1:8001/dashboard or the AI page at http://127.0.0.1:8001/ai.

## Acceptance checklist

1. Private conversation: only the authenticated owner's personal navigation and own personal-finance summary are available.
2. Workspace conversations: only the active hotel, restaurant, or gaming-center profile's summary and detail tools are available.
3. Detail reads are bounded (1–50); branch access is rechecked by the existing domain service; duplicate branch names require visible city/province disambiguation.
4. Cross-profile section requests and inaccessible branch requests are rejected.
5. The assistant states when the source sample may be truncated.
6. Guest/player identity, contact details, private notes, internal record IDs and individual financial amounts are not exposed by vertical detail reads.
7. Form drafts remain temporary drafts. A preview is not an approval and is not an executed business operation.
8. The only currently registered executable writes remain the three catalogued operations; verify explicit approval and the existing server-side lifecycle before any write acceptance.
9. The Flame's visual appearance, animation, colors, microphone and launcher styling remain unchanged.

## Return to the regular checkout

When preview testing is complete, stop both servers. Keep the worktree until its results have been recorded. Removing a worktree is a separate filesystem change and should be done only after confirming it contains no local test notes or changes.

The original C:\wamp64\www\lenya checkout remains on development throughout this process. Do not merge the feature branch. Report the preview HEAD, commands and outcomes, browser observations and any reproducible issue.
