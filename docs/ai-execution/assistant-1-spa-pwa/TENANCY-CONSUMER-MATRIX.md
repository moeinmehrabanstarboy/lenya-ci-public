# Tenancy Shared-Props Consumer Matrix

**Snapshot:** 2026-12-17  
**Source ref audited:** `8c6a70ed5de5116e5c4aba6b3d9568c721d99044`

## Server contract

`app/Http/Middleware/HandleInertiaRequests.php::share()` publishes the authenticated user's tenancy projection under the single shared prop `tenancy`.

| Field | Server meaning | Confirmed frontend consumers | Delivery requirement |
|---|---|---|---|
| `currentTenant` | Active tenant identity (id/name) | `app-top-navigation.tsx`, `dashboard.tsx`, passed to `WorkspaceTenantSwitcher` and `WorkspaceOwnershipRequests` | Nav identity; required for tenant switch UI and transfer context |
| `tenants` | Tenant choices for current user | `app-top-navigation.tsx`, `dashboard.tsx` → `WorkspaceTenantSwitcher` | Required by both tenant selectors |
| `personalWorkspace` | User's own personal workspace, independent of selected tenant | `dashboard.tsx` | Dashboard personal-space card and fallback list |
| `workspaces` | Active workspaces in selected tenant, with server-derived role/capability flags | `app-top-navigation.tsx`, `dashboard.tsx`; passed to `WorkspaceSwitcher` | Required by global workspace navigation and dashboard lists |
| `archivedWorkspaces` | Archived business workspaces the user owns | `dashboard.tsx` | Dashboard archive/restore section |
| `currentWorkspaceId` | Selected workspace ID | `app-top-navigation.tsx`; passed to `WorkspaceSwitcher`; dashboard summary | Required to resolve active nav workspace and selected option |
| `currentWorkspace` | Small active workspace identity summary | `dashboard.tsx` via dashboard hero summary | Dashboard context summary |
| `pendingOwnershipTransfers` | Pending incoming workspace ownership transfers | `dashboard.tsx` → `WorkspaceOwnershipRequests` | Dashboard transfer inbox; sensitive ownership context |
| `subscription` | Plan, effective status, quota and entitlements | `app-top-navigation.tsx`, `dashboard.tsx`, `workspaces/create.tsx` | Nav create-workspace availability and page quota/plan UX |

## Confirmed navigation behavior

- `AppTopNavigation` calls Inertia `usePage()` and reads `currentTenant`, `tenants`, `workspaces`, `currentWorkspaceId`, and `subscription`.
- Tenant selection posts to `/tenant/switch`; workspace selection posts to `/workspace/switch`.
- `WorkspaceSwitcher` receives the current workspace ID and active workspace list as explicit props.
- Dashboard exposes a second tenant selector and ownership-transfer actions.
- `WorkspaceOwnershipRequests` may switch the tenant before submitting an ownership response; a stale tenant context must not be preserved.
- Business workspace creation reads subscription quota from the shared tenancy prop.

## Existing server-side guarantees found

- `SetCurrentTenant` clears the scoped tenant before and after each request and validates the session tenant against the authenticated user's membership.
- `SetCurrentWorkspace` clears the scoped workspace before and after each request, constrains membership to the active tenant, excludes archived workspaces and falls back to an active membership.
- Existing feature tests cover tenant switch authorization, tenant/workspace selection isolation, stale/inactive/archived workspace fallback, personal-workspace isolation and ownership context.
- `WorkspacePermission` resolves custom role permissions within the active tenant/workspace; mutation permissions also pass through business-workspace entitlement checks.

## Inertia optimization decision

**Do not defer or make the whole `tenancy` prop optional.** The top navigation is persistent and requires a subset of its fields on every authenticated page. Dashboard and workspace creation need additional fields. A future split should introduce a compact nav-only prop and page-specific payloads only after the remaining consumers are exhaustively mapped and partial-reload behavior is verified.

## Coverage added in this continuation

`tests/Feature/DashboardTest.php` now adds:
- Full dashboard assertion for the navigation tenancy contract.
- Partial Inertia reload assertion requesting the shared `tenancy` prop.

These tests were committed on the feature branch as `dfbff216` and whitespace-normalized in `de84cfc3`. They are **not yet validated by a CI run**; the Actions API currently reports no workflow run for the new head.

## Audit limitations / next steps

- This matrix records source-confirmed consumers from the global navigation, dashboard, workspace switchers, ownership requests and business workspace creation.
- It is not yet a complete repository-wide consumer proof. Finish the full frontend scan before changing shared prop semantics.
- Add an explicit Inertia test for a tenant switch followed by a partial reload to ensure the new tenant/workspace context is returned and no prior-tenant data is preserved.
- Measure shared prop serialization size and middleware query/time cost on the same reproducible test environment before optimization.
