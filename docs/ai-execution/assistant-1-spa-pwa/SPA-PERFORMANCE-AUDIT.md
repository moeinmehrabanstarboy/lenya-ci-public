# SPA Performance Audit — Initial Findings

## Scope and evidence
Inspected:
- `app/Http/Middleware/HandleInertiaRequests.php`
- `resources/js/components/app-top-navigation.tsx`
- `resources/js/components/app-shell.tsx`
- `resources/js/components/workspaces/core/WorkspaceSwitcher.tsx`
- `resources/js/layouts/app/app-sidebar-layout.tsx`
- `resources/js/types/tenancy.ts`

This is a source-level audit. No query-duration, response-size or browser-navigation benchmark has yet been run; no numeric performance claim is made.

## Findings

### 1. Inertia navigation is already the SPA authority
The application uses the existing Laravel + Inertia + React stack. Keep Inertia visits and browser history authoritative; do not introduce a parallel client router or a Service Worker navigation cache for private pages.

### 2. Shared tenancy payload is globally consumed by the application navigation
`app-top-navigation.tsx` reads:
- `tenancy.currentTenant`
- `tenancy.tenants`
- `tenancy.workspaces`
- `tenancy.currentWorkspaceId`
- `tenancy.subscription`

The workspace switcher consumes `currentWorkspaceId` and `workspaces`. These values are required for the global navigation and must not be made optional/deferred without a safe loading/empty state and an explicit page contract.

### 3. Shared tenancy data is assembled eagerly
`HandleInertiaRequests::share()` currently resolves the user, current tenant, tenant list, personal tenant/workspace, workspace membership summaries, permission flags, archived workspaces, ownership-transfer data, subscription and entitlement snapshots before returning the shared props.

The method includes multiple relationship queries, `first()`, `exists()`, `withCount()` and mapping/serialization work. This may add overhead to authenticated Inertia visits. Actual query count, database time and serialized payload size are not yet measured.

### 4. Safe optimization boundary
Do **not** wrap or defer the entire `tenancy` object yet. It is consumed by the persistent global navigation. First split the contract into:
- Navigation-critical, small, authorization-derived summary data.
- Page-specific data that can be deferred or requested only on the pages that use it (candidate examples include archived workspace detail or ownership-transfer lists, subject to a full consumer search).
- Large page datasets that belong in page props and should use Inertia partial/deferred/optional props where the controller contract permits.

Permission booleans and tenant/workspace identity must remain server-derived and consistent with the currently selected workspace.

## Next measurable work
1. Search all frontend consumers of each `tenancy.*` field before changing its delivery semantics.
2. Add repeatable query-count and response-size measurements for dashboard, workspace home and a representative workspace module.
3. Identify duplicate queries and N+1 relationships; optimize eager loading or aggregate queries without changing authorization semantics.
4. Add Inertia contract tests for initial visits, partial reloads, tenant/workspace switching and stale-state prevention.
5. Only then split nav-critical shared props from page-only/deferred data.

## Acceptance guardrails
- No route or permission is inferred from client state.
- Switching tenant/workspace must not retain data from the previous context.
- Partial reloads must not silently preserve stale permission or ownership data.
- Performance improvements must include before/after measurements from the same environment.
