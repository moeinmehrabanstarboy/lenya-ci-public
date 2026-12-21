# Identity, Access and Workspace Governance — Route Matrix

**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Branch:** `feature/lenya-identity-access-governance`  
**Base:** `abdd55484c8502d63508554e6a93f324cce50d04` (`development`)  
**Status:** Implementation review artifact; final route/test verification is deferred to the mission's final test phase.

This matrix is a review aid, not an authorization mechanism. Browser capability flags are presentation hints only. The backend service, active Tenant context, current Workspace membership, permission catalog, role scope and plan entitlement remain authoritative.

## 1. Request-wide identity gates

| Request surface | Request-wide gate | Additional decision |
|---|---|---|
| Authenticated web routes in `routes/web.php` | `auth`; `verified` is conditional on `AUTH_EMAIL_VERIFICATION_REQUIRED`; `EnsureAccountIsActive` is appended to the web middleware stack | `SetCurrentTenant` resolves only an active Tenant membership, then `SetCurrentWorkspace` resolves an active Workspace membership in that Tenant |
| Workspace-scoped web mutation | Active Tenant context, active Tenant membership, exact Workspace-to-Tenant relationship, active Workspace membership | `WorkspaceAuthorization::assertCanManage` checks the required effective permission and, for writes, Workspace entitlement |
| Tenant-scoped Eloquent model | `TenantScope` fails closed without a current Tenant | `HasTenantScope` rejects saving/deleting a record outside the active Tenant |
| Public API v1 | `api.token` requires a valid token, an enabled account, active Tenant membership, active Workspace membership, unarchived token Workspace, and a path Workspace matching the token | `api.scope:{scope}` validates the token scope and maps it to the Workspace permission required by the operation |
| Disabled account | Web middleware logs out, invalidates its session and returns to login; JSON requests receive 401 | Public API token authentication independently rejects a disabled account |
| AI session API (/api/ai/v1/*) | Route group applies Laravel `web`, `AiApiSessionAuth` and AI throttles | `EnsureAccountIsActive` runs in the web stack; AI tool discovery/action authorization also rechecks persisted account state and active Tenant membership |
| AI dashboard page (/ai) | `web` + `auth` | Session/account gate applies before rendering the page |
| AI request status/cancellation (`GET/POST /api/ai/v1/requests/{requestId}`) | Authenticated AI session route | Controller re-resolves the owning conversation through `ConversationAccess` before exposing request state or accepting cancellation; Tenant/Workspace suspension and account disable are respected |
| Platform Missions / Lenya Club user mutations | Authenticated web routes pass `EnsureAccountIsActive` | Services independently lock and recheck account status before mission submission/review rewards, automatic event awards, reward redemption, game attempts, XP and badge awards |

## 2. Workspace members, roles and invitations

All routes below are inside the authenticated/conditionally verified dashboard route group. Each route has a throttling rule in `routes/web.php`.

| Method and route | Route name | Required server-side authority | Additional guards |
|---|---|---|---|
| GET `/workspaces/{workspace}/members` | `workspaces.members.index` | `members.view` | Exact active Tenant and Workspace membership; member-only views expose only permitted audit activity |
| POST `/workspaces/{workspace}/members` | `workspaces.members.store` | `members.manage` | Existing Tenant member lookup; valid Workspace role; plan member quota; only Workspace owner may grant `admin`; transaction and audit |
| POST `/workspaces/{workspace}/roles` | `workspaces.roles.store` | Active Workspace owner/admin with `members.manage` | Central assignable-key allow-list; actor may delegate only permissions in their own effective role; reserved capabilities excluded; per-Workspace name uniqueness and role cap |
| PATCH `/workspaces/{workspace}/roles/{roleKey}` | `workspaces.roles.update` | Active Workspace owner/admin with `members.manage` | Exact Tenant + Workspace + role key; role must have no membership or invitation references; permission subset checked again; before/after role revision is audited |
| DELETE `/workspaces/{workspace}/roles/{roleKey}` | `workspaces.roles.destroy` | Active Workspace owner/admin with `members.manage` | Role cannot be deleted while referenced by any Workspace membership or invitation; database triggers provide a second line of defence |
| PATCH `/workspaces/{workspace}/members/{user}` | `workspaces.members.update` | `members.manage` | Owner membership cannot be changed; only owner can grant/manage Admin; a permission increase or reactivation requires writable Workspace and member quota; deactivation revokes active Branch memberships |
| DELETE `/workspaces/{workspace}/members/{user}` | `workspaces.members.destroy` | `members.manage` | Owner cannot be removed; Admin removal is owner-only; membership history is retained with inactive status and Branch access is revoked |
| POST `/workspaces/{workspace}/members/bulk-status` | `workspaces.members.bulk-status` | `members.manage` | Maximum 50 IDs; each item re-resolves and authorizes independently; actor's own account is excluded; partial outcomes are returned |
| POST `/workspaces/{workspace}/invitations/bulk-revoke` | `workspaces.invitations.bulk-revoke` | `members.manage` | Bounded batch, per-invitation result and scoped service checks |
| DELETE `/workspaces/{workspace}/invitations/{invitation}` | `workspaces.invitations.destroy` | `members.manage` | Invitation must belong to the exact Tenant and Workspace; revocation is audited |
| POST `/workspaces/{workspace}/invitations/{invitation}/resend` | `workspaces.invitations.resend` | `members.manage` | Existing invitation is revalidated and delivery is rate-limited |
| GET/POST `/invitations/{token}` and `/invitations/{token}/accept` | `invitations.show`, `invitations.accept` | Authenticated user whose email matches the invitation | Token hash, invitation lifecycle, target Workspace, role validity, plan quota and active Tenant membership are checked inside the transaction. A suspended Tenant membership is not implicitly reactivated by a Workspace invitation |
| POST `/invitations/{token}/decline` | `invitations.decline` | Authenticated user whose email matches the invitation | Invitation scope, state and audit event are checked |

### Custom role lifecycle policy

- The central permission catalog is the source of executable permission keys. Custom role assignments remain scoped to the exact `tenant_id + workspace_id + role_key` tuple.
- A Workspace owner or Admin cannot grant a key they do not themselves hold. The database role table is not a source of arbitrary executable permission names.
- Assigned role definitions are immutable. To change an in-use role, create a copy, move memberships/invitations to the new role through their own authorized lifecycle, and then delete the unused role.
- No permission cache is currently used by the resolver; it reads the role definition in the active Workspace scope. Cache invalidation is therefore not required for these resolver calls.

## 3. Tenant membership administration

| Method and route | Route name | Required authority / invariant | Data effect |
|---|---|---|---|
| GET `/tenant/members` | `tenant.members.index` | Active member of the selected Tenant with Tenant role `owner` | Lists Tenant membership records, including inactive records, plus bounded Workspace membership counts |
| PATCH `/tenant/members/{user}/status` | `tenant.members.status` | Active Tenant owner; target must be a member row in the same Tenant; Tenant owner rows and self-management are protected | Changes only `tenant_user.status`; Workspace/Branch membership history remains intact; before/after status is appended to the audit log; a disabled main account cannot be reactivated through Tenant membership |

Tenant-level suspension prevents the account from resolving the Tenant or accessing any Workspace/Branch within it. It does not erase or rewrite independent Workspace/Branch membership states. An explicit Tenant-level restoration can make previously active Workspace memberships available again. The main account's `users.disabled_at` state is a separate gate and must be cleared through the account-security lifecycle before Tenant access can be restored.

## 4. Ownership, leaving and Workspace lifecycle

| Method and route | Route name | Required authority / invariant | Data effect |
|---|---|---|---|
| POST `/workspaces/{workspace}/members/{user}/transfer-ownership` | `workspaces.members.transfer-ownership` | Current password; current active Workspace owner; target is a different, enabled user with active Tenant and Workspace memberships; exactly one active Workspace owner exists | Creates an expiring pending transfer under Workspace and membership locks; no ownership change before recipient acceptance |
| POST `/workspace-ownership-transfers/{transfer}/accept` | `workspace-ownership-transfers.accept` | Intended recipient only; valid pending/unexpired request; active sender/recipient Tenant and Workspace memberships; enabled recipient; writable, unarchived Workspace; exactly one current owner | Recipient becomes owner; prior owner becomes manager; all state changes and audit events are transactional |
| POST `/workspace-ownership-transfers/{transfer}/decline` | `workspace-ownership-transfers.decline` | Intended recipient only | Marks request declined and audits it; Workspace roles do not change |
| POST `/workspaces/{workspace}/ownership-transfers/{transfer}/cancel` | `workspaces.ownership-transfers.cancel` | Current Workspace owner; transfer must belong to the same Tenant and Workspace | Marks request cancelled and audits it |
| POST `/workspaces/{workspace}/leave` | `workspaces.leave` | Authenticated member of a business Workspace; owner must transfer ownership first | Deactivates the user's Branch memberships and Workspace membership; history is retained |
| POST `/workspaces/{workspace}/archive` | `workspaces.archive` | Active Workspace owner | Revokes pending invitations, cancels pending ownership transfers, sets `archived_at`; data is retained |
| POST `/workspaces/{workspace}/restore` | `workspaces.restore` | Active Workspace owner | Requires the Workspace to fit the current plan quota; clears `archived_at`; data is retained |

## 5. Account lifecycle and personal security

| Method and route | Route name | Authority / protection | Data effect |
|---|---|---|---|
| PATCH `/settings/profile` | `profile.update` | Authenticated account; email change requires current password and resets verification | Updates profile; email change is audited and verification notification is sent when configured |
| GET `/settings/privacy/export` | `privacy.export` | Authenticated account, recent password confirmation, throttled to 2 requests/minute | Downloads a JSON identity export scoped to the current user: profile metadata, supported account preferences, unexpired private AI memories owned by the user, Tenant/Workspace/Branch membership history, created Tenant references, personal-Tenant ownership references, and allowlisted usage-event metadata only when analytics consent is enabled. Export is no-store; AI conversation transcripts, passwords, tokens, session identifiers, shared operational/financial records, arbitrary private-memory metadata, and audit metadata are excluded. |
| DELETE `/settings/profile` | `profile.destroy` | Current password | Physical deletion is blocked while any Tenant membership row (active or inactive), Branch membership history or Tenant created by the user remains. No dependent Workspace/Tenant data is cascaded from this endpoint |
| DELETE `/settings/sessions` and `/settings/sessions/{reference}` | `sessions.destroy-all`, `sessions.destroy` | Current password; database-backed sessions only | Revokes other sessions or all sessions; session identifiers are not exposed in the UI |
| Credential / passkey / 2FA settings | `security.*` | Authenticated, with password confirmation and route-specific validation / rate limits | Credential and session changes follow the existing security controller and Fortify configuration |
| Disabled account state | `users.disabled_at` | Controlled by the existing account lifecycle | Web requests are logged out; API tokens cannot authenticate the disabled account |

### Settings and preference endpoint reconciliation

The following endpoints are registered in `routes/settings.php`. The `auth` group is still protected by the global web middleware, including `EnsureAccountIsActive`; the verified settings group adds `verified` only when `AUTH_EMAIL_VERIFICATION_REQUIRED` is enabled.

| Method and path | Route name | Request gate / authority | Scope and behavior |
|---|---|---|---|
| GET `/settings` | redirect | Authenticated, enabled account | Redirects to the profile settings page; it does not expose independent data. |
| PATCH `/settings/preferences/locale` | `settings.preferences.locale.update` | Authenticated, enabled account; 10/minute throttle | Updates only the current account's locale preference through the dedicated preference controller/service. |
| PATCH `/settings/preferences/palette` | `settings.preferences.palette.update` | Authenticated, enabled account; 20/minute throttle | Updates only the current account's palette preference. |
| PATCH `/settings/preferences/contextual-help` | `settings.preferences.contextual-help.update` | Authenticated, enabled account; 20/minute throttle | Updates the current account's contextual-help preference. |
| PATCH `/settings/preferences/onboarding` | `settings.preferences.onboarding.update` | Authenticated, enabled account; 20/minute throttle | Updates the current account's onboarding progress. |
| PATCH `/settings/preferences/dashboard-layout` | `settings.preferences.dashboard-layout.update` | Authenticated, enabled account; 20/minute throttle | Updates the current account's dashboard layout preference. |
| PATCH `/settings/preferences/navigation-pin` | `settings.preferences.navigation-pin.update` | Authenticated, enabled account; 30/minute throttle | Updates pins owned by the current account. |
| POST `/settings/preferences/navigation-use` | `settings.preferences.navigation-use.store` | Authenticated, enabled account; 90/minute throttle | Records the current account's own navigation shortcut use. |
| GET `/settings/privacy` | `privacy.edit` | Authenticated, enabled account | Reads the current account's privacy settings. |
| PATCH `/settings/privacy/intelligence-consent` | `privacy.intelligence-consent.update` | Authenticated, enabled account; 10/minute throttle | Changes the current account's analytics/intelligence consent; deletion is limited to the user's telemetry records under the existing consent lifecycle. |
| GET `/settings/privacy/export` | `privacy.export` | Authenticated, enabled account, password confirmation and 2/minute throttle | Exports the allow-listed identity and membership data defined above. |
| GET/POST `/settings/feedback` | `feedback.edit`, `feedback.store` | Authenticated, enabled account; POST is throttled to 5/minute | Reads or records product feedback attributable to the current account. |
| GET `/settings/profile`, GET `/settings/avatar` | `profile.edit`, `profile.avatar.edit` | Authenticated, enabled account | Reads the current account's profile and avatar settings. |
| PATCH `/settings/profile`, PATCH `/settings/avatar` | `profile.update`, `profile.avatar.update` | Authenticated, enabled account; 10/minute throttle | Mutates only the current account's profile/avatar; email changes require current password and reset verification. |
| DELETE `/settings/profile` | `profile.destroy` | Authenticated, enabled account; current password and 6/minute throttle | Deletion remains blocked while protected Tenant/Branch history or Tenant ownership references remain. |
| GET `/settings/security` | `security.edit` | Authenticated, enabled account; conditionally password-confirmed | Reads security settings. The route adds `RequirePassword` when the corresponding feature scaffold is active. |
| PUT `/settings/password` | `user-password.update` | Authenticated, enabled account and conditional email verification; 6/minute throttle | Changes only the current account's credential through the existing security flow. |
| DELETE `/settings/sessions`, DELETE `/settings/sessions/{reference}` | `sessions.destroy-all`, `sessions.destroy` | Authenticated, enabled account and conditional email verification; password/route validation and throttles | Revokes database-backed sessions belonging to the current account; the reference is constrained to a 64-character lowercase hexadecimal token. |
| GET `/settings/appearance` | `appearance.edit` | Authenticated, enabled account and conditional email verification | Renders the current account's appearance settings. |
| GET `/.well-known/passkey-endpoints` | `well-known.passkeys` | Public static discovery endpoint | Returns only route URLs for passkey enrollment/management; no user, credential or secret data is returned. |

**Lifecycle limitation:** the account export currently covers identity and membership metadata plus consented structured analytics, not a full copy of personal AI content or shared Workspace records. Account anonymization, legal retention policy and erasure workflow are not implemented. Physical deletion remains intentionally blocked while Tenant/Branch history or Tenant ownership references exist; no legal retention period is inferred or hard-coded.

## 6. Public API v1: token scopes plus Workspace permissions

The API route group in `routes/api.php` applies `api.token`, locale resolution and a global 120/minute throttle. Each resource endpoint also requires the listed scope:

| Method and path | Required token scope |
|---|---|
| GET `/api/v1/workspaces/{workspace}/parties` | `parties:read` |
| POST, PATCH `/api/v1/workspaces/{workspace}/parties`, `/parties/{party}`, `/parties/{party}/status` | `parties:write` |
| GET `/api/v1/workspaces/{workspace}/products` | `products:read` |
| POST, PATCH `/api/v1/workspaces/{workspace}/products`, `/products/{product}`, `/products/{product}/status` | `products:write` |
| GET `/api/v1/workspaces/{workspace}/sales` | `sales:read` |
| GET, POST, PATCH `/api/v1/workspaces/{workspace}/imports`, `/imports/{import}`, `/imports/{import}/preview`, `/imports/{import}/confirm`, `/imports/{import}/mapping` | `imports:read` for reads; `imports:write` for create/confirm/mapping |
| POST `/api/v1/workspaces/{workspace}/exports`; GET `/exports/{export}`, `/exports/{export}/download` | `exports:request` to create; `exports:read` to inspect/download |
| GET, POST `/api/v1/workspaces/{workspace}/loyalty/members`; PATCH `/loyalty/members/{membership}/status`; GET `/loyalty/members/{membership}/ledger` | `loyalty:read` for reads; `loyalty:write` for enroll/status changes |
| GET, POST `/api/v1/workspaces/{workspace}/webhooks`; POST `/webhooks/{endpoint}/activate`, `/rotate-secret`, `/webhooks/deliveries/{delivery}/retry`; DELETE `/webhooks/{endpoint}` | `webhooks:manage` |
| POST `/api/v1/sms/delivery-report` | Not a user token route; signed provider callback plus throttle |

The separate dashboard token-management routes are `GET/POST/DELETE /workspaces/{workspace}/api-tokens`. They use the authenticated dashboard middleware and `ApiTokenService` revalidates the active Tenant, active Workspace membership, Workspace role and target Workspace before issuing or revoking a token.

The following authorization mapping is implemented by `RequireApiScope`. A token must carry the requested API scope **and** the token owner's current Workspace role must satisfy the mapped permission.

| API scope | Required Workspace permission |
|---|---|
| `parties:read`, `products:read`, `imports:read`, `exports:request`, `exports:read` | `operations.view` |
| `parties:write`, `products:write`, `imports:write`, `webhooks:manage` | `operations.manage` |
| `sales:read` | `finance.view` |
| `loyalty:read` | `operations.view` |
| `loyalty:write` | `operations.manage` |

A route URL or token scope alone never grants access to another Workspace. The middleware verifies the token Workspace against the route Workspace, rechecks account/Tenant/Workspace membership, then applies token scope and role permission. Branch identifiers and resources are separately scoped by the API controller/service.

## 7. Cross-module identity enforcement and route inventory status

- Workspace-scoped service writes that use `WorkspaceAuthorization` require an enabled account, active Tenant context, active Tenant and Workspace memberships, the exact Workspace permission, and writable plan entitlement.
- The same active Tenant membership and enabled-account condition is rechecked in financial-account and personal-finance scopes, shared operations, gaming, hospitality, restaurant, manufacturing, procurement, store catalog, projects, rental, loyalty, payroll, industry workflows, business financial integration, webhook/SMS, import/export and subscription owner services.
- The public API token path revalidates enabled user state and active Tenant/Workspace membership on every request. Token administration independently requires active Tenant membership.
- Tax invoice write entry points use the central Workspace authorization guard even when they retain additional branch and role restrictions.
- Route-group source files reviewed so far include `routes/web.php`, `routes/settings.php`, `routes/api.php`, `routes/api-tokens.php`, `routes/business-finance.php`, `routes/advanced-finance.php`, `routes/operations.php`, `routes/data-exchange.php`, `routes/payroll.php`, `routes/payments.php`, `routes/ai.php` and its route modules, plus the hospitality, gaming, growth, industry-workflow, loyalty, manufacturing, projects, rental, restaurant, SMS, store-catalog, vertical-report and webhook route files.
- This is not yet a reconciled `route:list` report. The final audit must produce a complete registered-route inventory and reconcile every non-public route with its middleware, controller and service/policy authorization. The API scope map above covers documented public API scopes, but final endpoint-by-endpoint verification remains outstanding.

## 8. Explicitly reserved or deferred policy

- Built-in `owner`, `admin`, `manager`, and `member` remain separate from custom role records. Workspace ownership, member administration, audit access and subscription administration are reserved to built-in roles per the current catalog.
- Workspace plan entitlement is separate from role permission. A valid role cannot bypass member/branch/workspace quotas or a read-only Workspace state.
- A Workspace invitation does not silently re-enable an inactive Tenant membership. Tenant membership restoration is an explicit Tenant-owner action through the Tenant membership screen; the invitation remains pending until then.
- AI route files are mounted by `routes/ai.php`: `/api/ai/v1/*` uses the `web` middleware group and `AiApiSessionAuth`; `/ai` uses `web + auth`. The web group includes `EnsureAccountIsActive`. AI tool visibility and action authorization also require an enabled account and active Tenant/Workspace membership at service level. Request-status polling and cancellation also re-resolve the conversation scope, so an existing request ID does not bypass later Tenant suspension or account disable.
- Platform mission submission/review and automatic lifecycle event rewards recheck the affected account under a row lock. Reward redemption, Lenya Club game start/submit, XP awards and achievement synchronization also reject disabled accounts before mutating user progress or balances.
- This matrix does not claim full route coverage or a legal data-erasure certification. The final audit must reconcile every registered Laravel route against middleware/controller/service authorization and execute the final MySQL/SQLite test set.
