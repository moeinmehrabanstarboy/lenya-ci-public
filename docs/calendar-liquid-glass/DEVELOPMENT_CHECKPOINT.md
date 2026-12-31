# Lenya Calendar Liquid Glass — Development Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-calendar-liquid-glass`
- Base branch: `development`
- Verified base HEAD: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (must remain untouched)
- Current phase: kickoff / governance registered; visual implementation pending

## Scope
- Unify the shared Persian date and date-time picker in a premium Liquid Glass visual language.
- Keep the picker in the center of the viewport and retain a subtle dim + blur over the page.
- Re-skin the dashboard activity calendar and personal-finance calendar surface without changing their data or interaction contracts.
- Preserve Persian/Gregorian locale behavior, ISO values, manual typing, min/max limits, Today/close actions, focus management, keyboard handling, read-only/disabled states, RTL/LTR, light/dark and reduced motion.

## Baseline source inventory
- `resources/js/components/ui/persian-date-picker.tsx` — shared form date/date-time component and centered portal modal.
- `resources/js/components/UserActivityCalendar.tsx`
- `resources/css/user-activity-calendar.css`
- `resources/js/pages/verticals/personal-finance/calendar/index.tsx`
- `tests/Frontend/PersianCalendar/component-contract.test.mjs`
- `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`

## Baseline findings
- Persian date/date-time fields already default to a body-level centered modal.
- Existing overlay uses a 3px blur; existing component contract asserts that value.
- The picker already includes Escape handling, outside-click dismissal, Tab trapping, body-scroll locking and focus restoration.
- LTR locales continue using native Gregorian inputs; this behavior is intentionally preserved.
- The activity calendar and finance calendar are interactive page surfaces, not date-entry popovers.

## Changes and validation
- Governance registration commits:
  - `docs: authorize Liquid Glass calendar workstream` — 3971bf8bde8a0ef3820139f379a74ea480040b75
  - `docs: register Liquid Glass calendar branch` — bf16532817384647001634e20fb7b19550bbc23b
  - `docs: checkpoint Liquid Glass calendar redesign kickoff` — 3db82a45ee8a86a7ac771a93d9e61063717672e1
- Application files changed: none yet.
- Tests: not run in this connector session.
- TypeScript/build/browser review: not run.
- Main: unchanged; no PR, merge, rebase, cherry-pick or development-branch write.

## Next actions
1. Implement modal Liquid Glass surface and gently blurred overlay without touching picker business logic.
2. Apply matching but context-appropriate styling to both calendar surfaces.
3. Update the existing focused frontend contracts, keeping the existing test script registration.
4. Run whatever exact-head CI is available and record actual outcomes.
5. Review RTL/LTR, light/dark, narrow viewport, keyboard/focus, reduced-motion and modal entry/exit locally when a local environment is available.
