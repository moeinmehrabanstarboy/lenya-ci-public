# Page-Context Action Dropdowns — Development Checkpoint

## Assignment
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Feature branch: `feature/page-context-action-dropdowns`
- Base branch: `development`
- Verified base HEAD: `4b2bb3cabc07c18df118756c08ec1d92ac9939c8`
- Main observed before work: `0339f608ea3055254128e7008210a1311838a14d` (must remain untouched).
- Started: 2026-12-30
- Status: branch created and registered; implementation not yet applied.
- Integration: no PR or merge authorized.

## Goal
Keep the shared authenticated app navigation/context row sticky while scrolling. Move the dynamically registered `PageContextHeader.actions` content behind a compact, accessible dropdown. Reveal it through pointer hover or click, animate it in/out, and lay the action controls out in one horizontal row (with horizontal scrolling on narrow screens).

## Invariants
- Work only on `feature/page-context-action-dropdowns`.
- Do not commit to or modify `development` or `main`.
- Do not open a PR, merge, rebase, cherry-pick or synchronize without explicit authorization.
- Preserve the title/back/workspace/breadcrumb zones, links and button handlers, search/filter state, route transitions, permissions, tenant isolation, RTL/LTR, keyboard support and reduced-motion.
- Do not touch backend logic, routes, database schema or business rules.

## Initial inspection
- Latest `development` HEAD: `4b2bb3cabc07c18df118756c08ec1d92ac9939c8` (`fix(finance): reconcile cheque bank currency from payment snapshots`).
- `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`; no writes made to it.
- The prior shared compact header work is already integrated via PR #196; this task is a follow-up to its generic action slot, not a repeat of the 107-page migration.
- The root navigation wrapper `.lenya-app-nav` already uses `position: sticky; top: 0; z-index: 40`. It contains both the main navigation and contextual row, so keep that unified sticky behavior rather than introducing a second competing fixed layer.
- Shared render path: `resources/js/components/app-top-navigation.tsx`, `resources/js/components/page-context-header.tsx`, `resources/css/app-navigation.css`.
- Page action registration uses `PageContextHeader.actions`; the supplied Feature Discovery page places its title/count and search/filter controls in that slot.

## Work log
- 2026-12-30: inspected live development/main branch heads, the root instructions, branch governance and the prior page-context checkpoint.
- 2026-12-30: created this feature branch from the exact verified `development` SHA and registered this narrowly scoped branch in `AGENTS.md` and `docs/coordination/branch-governance.md`.

## Files planned
- `resources/js/components/app-top-navigation.tsx`
- `resources/js/components/page-context-actions-dropdown.tsx` (new)
- `resources/css/app-navigation.css`
- `tests/Frontend/DesignSystem/page-context-header.test.mjs`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- This checkpoint.

## Validation
- Not run yet. Focused frontend contract, formatting, TypeScript and build/CI results will be recorded against exact branch commits.
- Manual WAMP/browser verification is unavailable in this GitHub-only editing session and must not be claimed.

## Next action
Implement the shared action disclosure and styles, add focused regression contracts for sticky navigation, one-row rendering, hover/click/keyboard dismissal and reduced motion, then run available exact-head validation. Keep the branch isolated.
