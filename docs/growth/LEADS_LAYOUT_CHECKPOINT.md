# Growth Leads Layout — Development Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/growth-leads-layout`
- Base: `development` at `98bc62282851a657c734dea89bfe87ba4d12a34a`
- Latest `development` observed during this task: `c7fd5b59ebac9e8bdcaf0244ff097be2da062822` (advanced by two unrelated Growth-demo commits after branch creation; the leads page was not among their changed files).
- Branch comparison before PR conflict resolution: 7 commits ahead / 2 behind `development`; the two behind commits update Growth demo HTTP behavior and formatter output only. Their implementation remains preserved on `development`; the latest development checkpoint content is now carried into this branch to resolve the sole documented-file merge conflict.
- Main observed unchanged: `0339f608ea3055254128e7008210a1311838a14d`
- Last implementation/test commit before this checkpoint: `5391e56b40b730909982a445e573f741cd058f82`

## Scope

Presentation-only refinement of `/admin/growth/leads`. No backend, database, route, authorization, lead data, API payload, or business-rule changes are included.

## Completed

- Registered the isolated branch and its exact scope in `AGENTS.md` and `docs/coordination/branch-governance.md`.
- Reworked the page frame, hero, reminder panel, filter bar, funnel toolbar, and view controls with more consistent spacing and visual hierarchy.
- Replaced the compressed four/eight-column Kanban grid with horizontally scrollable lanes, each constrained to a readable 18–20rem width.
- Increased lead card padding, title/metadata legibility, form-control heights, follow-up action spacing, lane separation, and board pagination treatment.
- Expanded the list-view table width and cell padding; added a sticky table header and calmer row hover treatment.
- Refined payment/refund ledger surfaces without changing payment, reversal, idempotency, or audit behavior.
- Added `tests/Frontend/Growth/leads-layout.test.mjs` and registered it in `test:frontend:contracts`.

## Files changed

- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `resources/js/pages/admin/growth/leads/index.tsx`
- `package.json`
- `tests/Frontend/Growth/leads-layout.test.mjs` (new)
- `docs/growth/LEADS_LAYOUT_CHECKPOINT.md` (this file)
- `docs/DEVELOPMENT_CHECKPOINT.md` (summary entry)

## Validation

- GitHub Actions security audit on the PR head and after merge: **passed**.
- Growth MySQL 8.4 migrations and Growth feature tests: **passed**, 89 tests / 916 assertions.
- Growth frontend production build: **passed**. TypeScript: **failed** on five unrelated existing errors (`dialogId` missing in three components and duplicate `chequeLinked` in financial-receivables).
- Growth Pint: **failed** only on two unchanged files (`routes/console.php` and `GrowthPublicAcquisitionTest.php`).
- Full repository SQLite suite reported four existing missing-exchange-rate errors and one FEFO traceability failure; repository static checks reported three existing frontend-contract syntax/regex errors. These files are outside this PR's change set.
- The new focused frontend contract is registered but the broader frontend contract step was skipped after an earlier static-check failure. Real browser/WAMP acceptance remains pending.
- The focused Node contract, TypeScript, production build, PHP/SQLite suite, MySQL suite, and browser visual review have not been run locally in this GitHub-only environment.
- Owner-side WAMP/browser acceptance at `http://127.0.0.1:8000/admin/growth/leads` remains outstanding.

## Branch safety

- Source implementation and history remain preserved on `feature/growth-leads-layout`; PR #184 has integrated the work into `development`.
- `development` received the two independent Growth-demo fixes plus the Leads layout through merge commit `21529b3c553d62cc460960773f041d2b5bb2b3df`; the official Oxfmt workflow committed formatter output as `16cd9cb335dc3de0d107e36f022a5498dddcd958`.
- `main` remains untouched at `0339f608ea3055254128e7008210a1311838a14d`.
- PR #184 is closed and merged into `development` at `21529b3c553d62cc460960773f041d2b5bb2b3df`. The source branch is preserved at `d7ef29c7f3a891b1222c200d7cadd2b444c1e9c7`; no rebase, cherry-pick or history rewrite was performed.

## Next

1. Poll exact-head CI and correct only evidence-backed failures.
2. Run/confirm the focused frontend contract and full required quality checks on the final branch head.
3. Review the responsive and RTL layout in the owner's WAMP browser.
4. Owner-side WAMP/browser visual review remains the final acceptance step; keep the preserved feature branch for audit/recovery.


## PR #184 merge-conflict resolution — 2026-12-30

- PR #184 initially reported `mergeable_state=dirty`.
- The conflict was isolated to the concurrently appended `docs/DEVELOPMENT_CHECKPOINT.md`; `development` added the Growth-demo GET/POST fix while this branch added the Leads layout entry.
- Resolved on the source branch by replacing the root checkpoint with the full latest `development` checkpoint and appending the Leads layout record. The demo fix documentation is preserved.
- All source files, dedicated checkpoint and the existing branch audit history remain intact.
- Historical resolution step is complete: PR #184 has since been merged into `development` at `21529b3c553d62cc460960773f041d2b5bb2b3df`; the latest development formatting commit is `16cd9cb335dc3de0d107e36f022a5498dddcd958`. See **Final integration outcome** below for final validation and remaining owner-side browser acceptance.


## Final integration outcome — 2026-12-30

- **Merged:** PR #184, `Improve Growth leads CRM layout and readability`, merged into `development` via normal merge commit `21529b3c553d62cc460960773f041d2b5bb2b3df`.
- **Latest development formatter commit:** `16cd9cb335dc3de0d107e36f022a5498dddcd958`; the official development Oxfmt workflow completed successfully and formatted the changed frontend files.
- **Preserved source branch:** `feature/growth-leads-layout` at `d7ef29c7f3a891b1222c200d7cadd2b444c1e9c7`.
- **Growth CI:** dependency security audit passed; MySQL 8.4 migration and Growth test job passed (89 tests / 916 assertions); production build passed. TypeScript failed on five unrelated existing errors; Pint failed on two unchanged files. Details are recorded in the root development checkpoint.
- **Full repository CI:** SQLite suite surfaced existing FX-rate fixture errors and an FEFO traceability failure; unrelated frontend contract syntax/regex issues also stopped the broader quality job. The task's touched files are not among those reported failures.
- **Still outstanding:** owner-side WAMP/browser visual review for responsive RTL/desktop behavior. The registered Node contract could not be reached in the aggregate CI workflow because quality checks stopped earlier.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
