# Flame AI — Local testing handoff after development merge

This guide is for the owner's Windows/WAMP machine. Use it only after the feature PR has passed required checks, received explicit owner approval, and has actually been merged into development.

## Preconditions

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Expected local source checkout: C:\wamp64\www\lenya
- Preview directory: C:\wamp64\www\lenya-flame-ai-preview
- The source checkout must remain on development with a clean working tree.
- Do not merge this feature branch yourself. Do not change main.
- Do not overwrite the existing local database, .env, or uncommitted work.

## Verify the existing checkout

Open PowerShell:

\`\`\`powershell
$ErrorActionPreference = "Stop"
$source = "C:\wamp64\www\lenya"
$preview = "C:\wamp64\www\lenya-flame-ai-preview"

Set-Location $source
git status --short --branch
if (git branch --show-current) {
    if ((git branch --show-current) -ne "development") {
        throw "The existing checkout is not on development. Stop and inspect before proceeding."
    }
}
if (git status --porcelain) {
    throw "The existing checkout has local changes. Preserve them before proceeding."
}

git fetch origin
git log -1 --oneline origin/development
\`\`\`

Confirm that the authorized merge commit is present in origin/development before continuing. If it is not present, stop; do not test the unmerged feature branch as if it were the final development build.

## Create an isolated development worktree

\`\`\`powershell
if (Test-Path $preview) {
    throw "Preview directory already exists. Inspect it manually; do not overwrite it."
}

git worktree add --detach $preview origin/development
Set-Location $preview
git branch --show-current
git rev-parse HEAD
git status --short --branch
\`\`\`

The detached worktree is intentional: it tests the exact merged development commit without changing the existing development checkout. Do not use reset, clean, force, or stash operations to get around a dirty-tree guard.

## Configure an isolated database and environment

Create a separate local database for the preview. The preview must not connect to the database used by C:\wamp64\www\lenya.

- Configure APP_URL as http://127.0.0.1:8001.
- Configure DB_CONNECTION=mysql and DB_DATABASE to the separate preview database.
- Use the local MySQL host/port/user already configured for WAMP; keep credentials in the local .env only.
- Create .env from .env.example only if the preview does not already have one.
- Generate APP_KEY only in the preview environment and only if it is missing.
- Never commit .env or paste credentials into chat.
- Never run migrate:fresh, db:wipe, or destructive seeders against the existing Lenya database.

Then:

\`\`\`powershell
composer install
npm ci
php artisan key:generate
php artisan migrate --force
npm run build
\`\`\`

If APP_KEY already exists in the isolated preview .env, do not rotate it unnecessarily. If migrations fail, stop and inspect the error rather than resetting the database.

## Focused backend and frontend checks

\`\`\`powershell
php artisan test tests/Feature/Ai/Actions/PersonalFinanceReadToolTest.php
php artisan test tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php
php artisan test tests/Feature/Ai/Extensions/ToolProviderIntegrationTest.php
php artisan test tests/Feature/Ai/NavigationTargetRegistryTest.php
php artisan test tests/Feature/Ai/OpenPersonalAccountPageNavigationTest.php
php artisan test tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php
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

Open http://127.0.0.1:8001/dashboard and http://127.0.0.1:8001/ai.

## Acceptance checklist

1. Private conversation exposes only the authenticated owner's personal navigation and own personal-finance summary.
2. Workspace conversations expose only the active hotel, restaurant, or gaming-center profile's summary and detail tools.
3. Detail reads are bounded (1–50); branch access is rechecked by the existing domain service; duplicate branch names require visible city/province disambiguation.
4. Cross-profile section requests and inaccessible branch requests are rejected.
5. The assistant states when the source sample may be truncated.
6. Guest/player identity, contact details, private notes, internal record IDs and individual financial amounts are not exposed by vertical detail reads.
7. Form drafts remain temporary drafts. A preview is not an approval and is not an executed business operation.
8. Verify the currently registered executable writes remain subject to explicit approval and the server-side lifecycle. Use only disposable test data.
9. Confirm the Flame's appearance, animation, colors, microphone and launcher styling remain unchanged.

## Finish

Stop both servers after testing. Keep the worktree until test results are recorded. Do not delete the worktree or database automatically.

Record:
- Exact development commit tested
- PHP, Composer, Node and npm versions
- Commands and pass/fail results
- Browser observations and any reproducible issue

The existing C:\wamp64\www\lenya checkout remains on development throughout. Do not merge the feature branch or change main from this guide.


## Sequential workflow UI/API smoke steps (deferred to final acceptance)

- Prepare a two-step low-risk Workspace workflow whose second step needs a required scalar ID produced by the first step.
- Approve the parent plan; verify that no child business record changes before the first child preview is independently reviewed and approved.
- Approve and execute the first step. Verify the second step only then appears with a fresh preview and the resolved dependency.
- Reject/leave pending a child preview and verify later steps do not run.
- Cancel with one completed step; verify later steps stop and the completed business effect remains unchanged.
- Reload the conversation and verify the same workflow ID and durable step state are restored.
- Attempt an unavailable child tool, a read tool, an invalid binding, a cross-user workflow ID, and a cross-workspace context; each must fail closed.
- Verify event history remains append-only and that cancellation/recovery does not delete or silently repeat prior steps.

These steps are documentation only. Do not run this checklist until the single final test and owner-side local acceptance phase.


## Manufacturing reference selectors (deferred to final acceptance)

- Open an industrial Workspace with at least one tracked product, active warehouse, work center, station and approved BOM.
- Ask Flame to list production references and verify the visible SKU/name/status information while opaque selector values remain internal.
- Prepare a planned production-order draft using selectors returned by the reader; verify it requires separate preview and approval and does not reserve stock or record output.
- Verify a user without active Workspace membership or manufacturing.view cannot read the reference directory.
- Verify branch-limited users cannot resolve warehouses/work centers from another branch and that branch IDs, stock balances, costing and ledger mappings are absent.

This checklist is documentation only; defer execution to the consolidated final test and owner-side local acceptance phase.
