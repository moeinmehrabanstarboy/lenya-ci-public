# Shared Persian Date Picker Modal — Development Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/global-date-picker-modal`
- Base branch: `development`
- Base commit: `2f62e4e128ca0f21ceb910ed61ccaede5161e359`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (untouched)
- Current task: make the global Persian date/date-time field calendar open as a viewport-level modal above all page content, with a blurred/dimmed background, then restore the previous page state after selection or dismissal.

## Findings

- The shared component is `resources/js/components/ui/persian-date-picker.tsx`.
- It already has a `createPortal(..., document.body)` modal presentation, backdrop blur, Escape/outside-click close, Tab focus trapping, body scroll locking and trigger focus restoration.
- Both the internal `PersianDateField` default and the public `PersianDateInput` default currently select `popover`, which leaves most date fields clipped by card/overflow containers.
- The payroll time-entry page consumes the shared input and should inherit the global default without page-specific work.
- Non-Persian locales intentionally use browser-native Gregorian inputs and remain unchanged.

## Planned changes

- Set the shared Persian date field's default presentation to `modal`.
- Keep an explicit override for any future specialized consumer, but ensure no ordinary shared date field opts back into `popover`.
- Retain the current data contract, timezone/calendar conversion, required/min/max behavior and form interaction.
- Add focused contract tests for default modal behavior, portal stacking, dim/blur backdrop, close behavior and payroll date-field inheritance.

## Files
- `resources/js/components/ui/persian-date-picker.tsx`
- `tests/Frontend/PersianCalendar/component-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/coordination/branch-governance.md`
- `AGENTS.md`
- This checkpoint.

## Validation
- Not run yet. This environment supports GitHub repository operations but does not provide the user's local WAMP runtime or browser.
- Run focused PersianCalendar frontend contracts, formatting, TypeScript and production build in CI/local before marking validated.
- Manual acceptance still needed on `/workspaces/11/payroll/time-entries` and other date cards, including selection, Escape, outside click, Tab focus and scroll restoration.

## Guardrails
- Only this task branch receives implementation commits.
- Do not change, push to or merge into `main`.
- Do not synchronize or merge into `development`; any later integration requires separate explicit authorization.
