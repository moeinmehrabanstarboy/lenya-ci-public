# Compact Page-Context Navigation — Development Checkpoint

## Assignment
- Branch: `feature/compact-page-context-navigation`
- Base branch: `development`
- Base commit: `febcdbd3e09ba840578de3a531d7608b44b1cadd`
- Started: 2026-12-30
- Status: implementation pending
- Merge/PR: not authorized or requested

## Goal
Move authenticated page-level title, optional description, back navigation and primary actions into the existing navbar context row. Keep the navbar as the single source of page navigation context and allow page content to begin higher on the screen.

## Invariants
- Never modify `main` or `development` from this feature branch.
- Do not remove unconverted page headers.
- Keep current routes, permissions, server contracts, actions, and workspace/tenant switching unchanged.
- Preserve RTL/LTR, keyboard accessibility, small screens and reduced-motion behavior.
- Keep all feature work and checkpoints on this branch.

## Starting evidence
- `development` HEAD at assignment: `febcdbd3e09ba840578de3a531d7608b44b1cadd`.
- `main` HEAD at assignment: `0339f608ea3055254128e7008210a1311838a14d`.
- Existing context row is in `resources/js/components/app-top-navigation.tsx`.
- App shell layout is `resources/js/layouts/app/app-sidebar-layout.tsx`.
- The supplied financial balance header is in `resources/js/pages/workspaces/financial-balances/index.tsx`.

## Work log
- 2026-12-30: created the isolated feature branch and added assignment/governance records.
- Implementation, focused tests and CI: pending.

## Next action
Implement the shared opt-in page context header, migrate the financial balances page and at least one page with top-level actions, and validate all affected contracts.
