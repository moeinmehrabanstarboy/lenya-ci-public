# Business workspace onboarding redesign checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/business-workspace-onboarding-redesign`
- Base branch: `development`
- Base commit: `6849ecd4b8138c518d2e2041ca75466e54de16c2`
- `main` observed unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- No PR was created and no merge was performed.

## Research basis
- GOV.UK search UX: keep suggestions to a small number, present them in document flow and make matching terms easy to spot.
- Shopify Polaris: searchable selection is a progressive enhancement; a visible, keyboard-accessible alternative should remain available.
- Result: inline search suggestions capped at five, visible family cards, common-profile shortcuts and a full-directory option.

## Implementation
- Replaced the family/profile dropdowns with a searchable, category-first visual profile picker.
- Added Persian search aliases and normalization for common spelling variants.
- Kept the server catalog, selected profile IDs, validation, ownership checks and `POST /workspaces/business` contract unchanged.
- Reduced the onboarding wizard from six stages to four; contact, address and local preferences now share one optional details stage.
- Kept versioned pack/module customization available behind a disclosure panel.
- Added responsive cards, focus-visible and reduced-motion styling.
- The active selection, organization identity and review cards are explicitly open on first paint; optional details remain collapsible.
- Reserved vertical scrollbar space and constrained the workspace grid/content width on this page; manual sidebar collapse remains supported.

## Validation
- Added `tests/Frontend/Workspaces/business-workspace-onboarding.test.mjs` and registered it in `test:frontend:contracts`.
- Local tests, TypeScript, formatter, production build and browser/Axe checks have not run in this connector-only environment.
- Exact-commit GitHub Actions results must be checked after the branch commits.
- Visual WAMP verification of desktop, tablet, mobile, RTL and sidebar open/close remains outstanding.

## Next
1. Run exact-head CI and fix only confirmed regressions.
2. Verify first viewport, search results, keyboard operation and the optional pack disclosure.
3. Verify sidebar stability at desktop widths and mobile navigation behavior.
4. Keep the branch independent until explicitly instructed; do not merge into `development` or touch `main`.
