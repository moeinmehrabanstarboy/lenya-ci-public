# Identity and Workspace Access Route Matrix

This is the identity-focused route inventory verified from the current routes/web.php, routes/settings.php, routes/growth.php, routes/api.php, controller and service source. It complements docs/security/access-control-matrix.md; it is not a generated substitute for the complete application route list. The runtime route:list audit remains part of final verification.

## Identity and Workspace routes

| Route | Action | Required boundary |
|---|---|---|
| GET /tenant/members | Read Tenant members | Authenticated enabled account; active Tenant context; active Tenant owner |
| PATCH /tenant/members/{member}/status | Suspend/reactivate a Tenant membership | Active Tenant owner; account and Tenant rows are rechecked under lock; Tenant roles are provision-only; cannot change own or another Tenant owner's membership; pending Workspace ownership transfers to the recipient are cancelled and audited before status changes; suspension is blocked while the member remains the last eligible active owner of any Workspace |
| GET /workspaces/{workspace}/members | Read members, invitations, custom roles and audit activity | Active Tenant + Workspace membership; members.view |
| POST /workspaces/{workspace}/members | Invite a member | members.manage; writable business Workspace; current member entitlement/quota; only a role the actor may delegate; `owner` is forbidden and ownership must use the two-party transfer flow |
| PATCH /workspaces/{workspace}/members/{user} | Change a member's role/status | members.manage; enabled account; active Tenant membership; actor may not grant permissions above their own; only owner may grant/manage Admin; deactivating a pending ownership recipient cancels the request in the same transaction |
| DELETE /workspaces/{workspace}/members/{user} | Revoke Workspace membership | members.manage; cannot remove the last/only owner or bypass Tenant constraints; pending ownership transfers addressed to the removed member are cancelled and audited in the same transaction |
| POST /workspaces/{workspace}/members/bulk-status | Bulk member status changes | Same service authorization as a single-member update; each target is independently validated |
| POST /workspaces/{workspace}/leave | Leave a Workspace | Enabled account; active Tenant and Workspace membership are rechecked under lock; owner cannot leave and must first transfer ownership |
| POST /workspaces/{workspace}/roles | Create custom role | Active Workspace owner/Admin; members.manage; keys from the shared permission catalog; only actor-held permissions can be delegated |
| PUT /workspaces/{workspace}/roles/{roleKey} | Update a custom role | Same owner/Admin and permission-delegation checks; the role is resolved by Tenant + Workspace + key; exact before/after permission snapshots are stored in append-only workspace role history |
| POST /workspaces/{workspace}/roles/{roleKey}/copy | Copy custom role | Same owner/Admin and scope checks; generates a new UUID role key and records an audit event |
| DELETE /workspaces/{workspace}/roles/{roleKey} | Delete custom role | Owner/Admin; denied while any membership or invitation references the role |
| POST /workspaces/{workspace}/members/{user}/transfer-ownership | Request ownership transfer | Current enabled owner; target enabled and active in same Tenant and Workspace; Workspace locked |
| POST /workspace-ownership-transfers/{transfer}/accept | Accept ownership transfer | Intended recipient; pending unexpired transfer; recent password confirmation; enabled account and active Tenant membership; exactly one current active owner; the only supported path that grants the `owner` role |
| POST /workspace-ownership-transfers/{transfer}/decline | Decline ownership transfer | Intended recipient; enabled account and active Tenant membership rechecked under lock for a live decline; transfer must remain pending |
| POST /workspaces/{workspace}/ownership-transfers/{transfer}/cancel | Cancel pending transfer | Current Workspace owner; transfer bound to the same Tenant and Workspace |
| POST /workspaces/{workspace}/invitations/bulk-revoke | Revoke invitations in bulk | members.manage; each invitation is scoped to the current Tenant and Workspace |
| DELETE /workspaces/{workspace}/invitations/{invitation} | Revoke invitation | members.manage; current invitation state and scope rechecked |
| POST /workspaces/{workspace}/invitations/{invitation}/resend | Resend invitation | members.manage; pending invitation, enabled destination account if it exists, throttled |
| GET /invitations/{token}, POST /invitations/{token}/accept | View/accept invitation | Hashed token lookup; recipient email binding; enabled account; active Tenant membership if present; Tenant and Workspace scope + entitlements checked; invitation role is revalidated and cannot grant `owner` |
| POST /invitations/{token}/decline | Decline invitation | Hashed token lookup and pending-state validation |
| POST /workspaces/{workspace}/archive | Archive business Workspace | Owner-only; active account and Tenant/Workspace membership; invitations and pending transfers are revoked/cancelled; data retained |
| POST /workspaces/{workspace}/restore | Restore archived Workspace | Enabled active Tenant owner and Workspace owner; plan quota checked before restore |

## Account, privacy and platform-admin routes

| Route | Action | Required boundary |
|---|---|---|
| GET /settings/profile | Read account profile and deletion state | Authenticated account |
| PATCH /settings/profile | Update own profile | Authenticated account; current-password/validation rules in ProfileUpdateRequest |
| DELETE /settings/profile | Delete unlinked account or request review for linked account | Current password; physical deletion only with no membership/ownership history; otherwise create a pending request |
| POST /settings/profile/deletion-request/cancel | Cancel own pending deletion request | Authenticated request owner; pending state locked and rechecked |
| GET /settings/privacy/export | Export allowlisted identity data | Authenticated account; recent password confirmation; private/no-store response; request throttled |
| GET /admin/account-deletion-requests | Review queue | Authenticated ID present in growth.platform_admin_ids, enforced by EnsureGrowthPlatformAdmin |
| PATCH /admin/account-deletion-requests/{deletionRequest} | Move request to review/rejected/manual-processing approval | Same platform-admin allowlist; state transition checked under lock; a manual-processing approval never erases or disables the account |

## API token routes

Routes registered by routes/api-tokens.php are grouped under the authenticated dashboard middleware and the target Workspace prefix:
- GET /workspaces/{workspace}/api-tokens
- POST /workspaces/{workspace}/api-tokens
- DELETE /workspaces/{workspace}/api-tokens/{token}

Each operation is checked by ApiTokenController against the exact active Tenant and Workspace plus the actor's manage capability. Token secrets are shown only on creation and stored hashed; revoking a token is a workspace-scoped mutation.

Workspace webhook and SMS routes in routes/webhooks.php and routes/sms.php also inherit the dashboard middleware and Workspace prefix. Their controllers/services independently require WorkspaceAuthorization and the matching webhook/SMS permission and entitlement before each mutation.

The public API route group in routes/api.php uses api.token, SetUserLocale and api.scope middleware. Each route declares a scope such as parties:read/write, products:read/write, imports:read/write, exports:request/read, webhooks:manage and loyalty:read/write. AuthenticateApiToken independently rejects disabled accounts, inactive Tenant/Workspace membership, mismatched Workspace IDs, expired/revoked tokens and missing token scope. It binds the token's Tenant ID to the request; RequireApiScope requires that Tenant and Workspace context and passes the explicit Tenant ID into the permission assertion, failing closed when either is missing or mismatched. Route parameter identifiers cannot replace the Workspace ID resolved from the token.

## API token and module routes

- The public API token middleware rejects disabled users, missing/inactive Tenant membership, inactive Workspace membership, Workspace mismatch and missing scopes. Account enabled-state and active Tenant membership are re-read for each request before the token owner is bound to the request. It binds the resolved Workspace ID and allowed Branch IDs to request attributes; controller input cannot replace this scope. The token Tenant ID is carried to `RequireApiScope`, which fails closed without exact Tenant and Workspace scope and resolves custom permission grants in that Tenant.
- API token management routes remain under authenticated Workspace authorization; they are not authorized merely by possession of a route ID.
- Module routes in routes/*.php must continue to pass through the shared authenticated Tenant / Workspace context middleware and module-specific WorkspaceAuthorization, policy, Branch and entitlement checks. A route identifier or hidden Frontend control is never an authorization decision.

## Resolver and plan behavior

- WorkspacePermission is the authoritative resolver for built-in and custom Workspace permissions. Custom roles are resolved by exact tenant_id + workspace_id + role_key; an unknown key or mismatched context returns no permissions.
- WorkspacePermissionCatalog remains the single assignable permission catalogue. Custom roles cannot grant reserved owner, member-administration, audit-administration or subscription permissions.
- WorkspaceAuthorization checks active account, Tenant membership, Workspace membership, role permission, read-only Workspace state and write entitlement in the existing order.
- Permission resolution currently reads the database directly; there is no role-permission cache requiring invalidation. Do not introduce a cache without a measured need and a tenant/workspace-versioned invalidation design.
- Permission and plan entitlement are independent gates: a permission does not override a plan quota, and an entitlement does not grant a role permission. Writes must pass both.

Tenant membership status changes preserve membership history. Before suspension, every Workspace for which the target is an active owner must retain another enabled user with active Tenant and Workspace membership as owner; otherwise the operation is rejected until ownership is transferred.

## Known verification boundary

The source-level mapping above records the identity routes and their service authorization boundaries. It does not claim that every route in the whole Lenya application was dynamically enumerated. Final verification must run php artisan route:list, compare each route with controller/service/policy middleware and update this matrix for any uncovered route. Full Tenant isolation and authorization test suites remain pending until the final test stage.


## Runtime route inventory verification — code HEAD ea1c874a458ca9baf74a75d5c663b3816f58a7ae

CI run 51204690068 generated and uploaded runtime route inventory artifact 17607733995. The inventory contains 740 registered routes and reports zero unresolved controller/method references.

| Runtime group | Routes | Required middleware observed | Missing |
|---|---:|---|---:|
| Identity-sensitive Tenant/Workspace/Branch/invitation/profile/privacy/deletion routes | 448 | auth | 0 |
| Platform Admin routes | 86 | EnsureGrowthPlatformAdmin | 0 |
| Workspace public API routes under api/v1/workspaces/* | 27 | api.token + a declared api.scope:* | 0 |
| AI API routes under api/ai/v1/* | 39 | AiApiSessionAuth | 0 |
| SMS delivery report | 1 | sms.delivery-signature | 0 |

api/subscription/current is registered within the web route group with auth and verified.

This is a runtime route-resolution and middleware-attachment audit. It does not prove that every controller action applies the correct object-level permission by itself. Object scope, role delegation, Tenant isolation, entitlements and mutation constraints remain covered by the service-level source review and feature tests listed above.
