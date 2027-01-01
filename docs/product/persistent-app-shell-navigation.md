# Persistent app shell and Telegram-inspired navigation

## Product objective

Make Lenya feel like one continuous workspace rather than a collection of unrelated pages. Telegram is a reference for persistent context and multi-pane workflows, not a visual or branding copy.

## Architecture rules

1. **One authenticated shell:** keep the same app header, workspace context and global providers mounted while internal Inertia page payloads change.
2. **No global navigation theatre:** do not show a full-page spinner/progress strip or animate the entire content pane on every route change. Loading feedback belongs only to a specific action or data region when genuinely necessary.
3. **Prefetch likely destinations:** use Inertia Link prefetch for navigation entries and frequently visited destinations; keep the server authoritative for permissions and data.
4. **Preserve user context:** preserve search/filter/form state where meaningful, use URL query state for shareable filters, and avoid resetting unrelated panels when one region changes.
5. **Multi-pane interaction:** prefer opening record details, previews and secondary workflows in an adjacent panel or dialog when the task does not require a distinct route. Keep URLs and browser history meaningful.
6. **Motion is functional:** use short, restrained feedback for controls and panel changes only. Respect `prefers-reduced-motion`; never make animation block interaction.
7. **No fake instant state:** optimistic updates must reconcile with the server and roll back on failure. Disabling progress UI must not hide action errors or imply that a request completed.
8. **Responsive continuity:** desktop may use persistent side-by-side panes; mobile should adapt those panes to a single focused view with clear back navigation.

## First implementation slice

- Keep the authenticated AppLayout persistent for AI and ordinary authenticated routes.
- Disable the global Inertia progress indicator and remove the custom navigation progress strip.
- Remove the full-content fade/translate/blur animation on every URL change.
- Keep the primary navigation sticky while the content scrolls.
- Add a contract test to prevent those disruptive effects from returning.

## Follow-up implementation slices

- Audit all internal links for Inertia navigation and add safe prefetching to high-frequency destinations.
- Standardize route-level layouts so the authenticated shell is not duplicated or remounted.
- Introduce reusable split-view primitives for list/detail workflows (master list + detail pane), including responsive mobile behavior.
- Move common filters and search state into URL-backed state where appropriate.
- Use local optimistic updates only for operations with clear rollback semantics.
- Add browser tests for route changes, Back/Forward, preserved filters, workspace switching, keyboard focus and reduced motion.
- Measure real navigation latency and bundle/network behavior before claiming that navigation is instantaneous.

## Acceptance criteria

- Internal navigation does not request a new HTML document when using Inertia links.
- The global shell remains mounted across authenticated routes.
- No global spinner or progress bar appears during route visits.
- Route changes do not blur, translate or fade the entire content pane.
- Back/Forward restores the correct URL and relevant scroll/filter context.
- Errors and pending states remain visible at the control or data-region level when needed.
- Reduced-motion preferences are respected.
