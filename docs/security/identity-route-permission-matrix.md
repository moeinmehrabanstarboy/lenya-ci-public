# Identity, Access and Workspace Governance — Route Matrix

**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Branch:** `feature/lenya-identity-access-governance-v2`  
**Base:** `86aa3762671f5a6b6a9c64f0f5db4cb92c188773` (`development` at branch creation; the branch has not been rebased onto later development commits)  
**Status:** Implementation review artifact; final route/test verification is deferred to the mission's final test phase.

This matrix is a review aid, not an authorization mechanism. Browser capability flags are presentation hints only. The backend service, active Tenant context, current Workspace membership, permission catalog, role scope and plan entitlement remain authoritative.

## 1. Request-wide identity gates

| Request surface | Request-wide gate | Additional decision |
|---|---|---|
| Authenticated web routes in `routes/web.php` | `auth`; `verified` is conditional on `AUTH_EMAIL_VERIFICATION_REQUIRED`; `EnsureAccountIsActive` is appended to the web middleware stack | `SetCurrentTenant` resolves only an active Tenant membership, then `SetCurrentWorkspace` resolves an active Workspace membership in that Tenant |
| Workspace-scoped web mutation | Active Tenant context, active Tenant membership, exact Workspace-to-Tenant relationship, active Workspace membership | `WorkspaceAuthorization::assertCanManage` checks the required effective permission and, for writes, Workspace entitlement |
| POST `/tenant/switch` (`tenant.switch`) | Authenticated and enabled account | `SwitchCurrentTenant` locks the persisted User and exact active `tenant_user` membership in one transaction before resolving the Tenant and changing session context; stale User models and suspended memberships are rejected |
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
| POST `/workspaces/{workspace}/roles/{roleKey}/copy` | `workspaces.roles.copy` | Active Workspace owner/admin with `members.manage` | Source role is scoped to the exact Tenant + Workspace; the copied role gets a new UUID, normalized allow-listed permissions, a unique name and an audit event; Workspace role quota still applies |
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
| DELETE `/settings/sessions` and `/settings/sessions/{reference}` | `sessions.destroy-all`, `sessions.destroy` | Current password; database-backed sessions only | Each mutation re-locks the persisted User row and rejects a disabled account inside the transaction before deleting only that account's session rows; session identifiers are not exposed in the UI |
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
| PUT `/settings/password` | `user-password.update` | Authenticated, enabled account and conditional email verification; 6/minute throttle | Locks and rechecks the persisted User row in the password/session mutation transaction; disabled accounts cannot change credentials or trigger other-session revocation. |
| DELETE `/settings/sessions`, DELETE `/settings/sessions/{reference}` | `sessions.destroy-all`, `sessions.destroy` | Authenticated, enabled account and conditional email verification; password/route validation and throttles | Re-locks and rechecks the persisted User row inside the mutation transaction before revoking database-backed sessions belonging only to the current account; the reference is constrained to a 64-character lowercase hexadecimal token. |
| GET `/settings/appearance` | `appearance.edit` | Authenticated, enabled account and conditional email verification | Renders the current account's appearance settings. |
| GET `/.well-known/passkey-endpoints` | `well-known.passkeys` | Public static discovery endpoint | Returns only route URLs for passkey enrollment/management; no user, credential or secret data is returned. |

### Growth acquisition and platform-administration routes

The Growth route module is a mixed public/platform-admin surface and must not be treated as one uniformly authenticated route group.

| Method and path | Route name | Gate | Identity / data boundary |
|---|---|---|---|
| GET `/articles`, `/articles/{slug}`, `/articles/{slug}/cover`, `/solutions/{slug}` | `articles.*`, `growth.landing.show` | Public; slug-constrained where applicable; cover endpoint throttled | Only published article/landing content should be exposed by the corresponding public controllers. |
| GET `/growth/media/{asset}/published-preview` | `growth.media.public` | Public; numeric asset ID and 120/minute throttle | Controller exposes a published-preview asset, not an administrative media source. |
| POST `/growth/leads` | `growth.leads.store` | Public; 5/minute throttle and server-side validation | Publicly submitted contact details are intentionally stored as a Growth lead; this is separate from pseudonymous telemetry. Honeypot submissions are discarded. |
| POST `/growth/experiments/{slug}/assign` | `growth.experiments.assign` | Public; slug constraint and 60/minute throttle | Assignment input is a 64-character visitor key; assignment service returns only the selected variant. |
| POST `/growth/events` | `growth.events.store` | Public; 90/minute throttle | Accepts a closed event allow-list and pseudonymous visitor/session keys. Keys are HMACed with the application key; referrer is reduced to host; contact fields are not accepted; payload size is bounded. |
| POST `/intelligence/events` | `intelligence.events.store` | Authenticated and enabled web account; 90/minute throttle | User identity, Tenant, Workspace and session fingerprint are derived server-side. The persistence service locks and rechecks the enabled account plus explicit analytics consent. Client-supplied identity/scope/session/path/referrer/properties fields are prohibited. |
| GET `/admin` and `/admin/intelligence/*` | `admin.dashboard`, `admin.intelligence*` | `auth` + `EnsureGrowthPlatformAdmin` + `throttle:growth-admin` | Platform-wide, not selected-Tenant scoped. Middleware requires a persisted enabled account and exact membership in `growth.platform_admin_ids`. |
| `/admin/growth/*` | `admin.growth.*` | Group middleware: `auth` + `EnsureGrowthPlatformAdmin` + `throttle:growth-admin`; mutating endpoints add action-specific throttles | Covers platform Growth dashboards, content, leads, plans, media, campaigns, experiments, club and missions administration. It is a platform-admin allowlist, not a Workspace role. |
- The `EnsureGrowthPlatformAdmin` middleware checks the persisted `users.disabled_at` state in addition to the configured ID allowlist. `PlatformAnnouncementController` repeats that allowlist/account check for direct reads and locks/rechecks the actor row in the transaction that creates announcements and recipient rows; a disablement racing the middleware check aborts publication.


The public routes intentionally distinguish contact-bearing lead submission from pseudonymous analytics. Public telemetry must not be treated as an authenticated account activity record. Authenticated intelligence events obtain the actor and optional Tenant/Workspace from the server session context, and reject client-supplied actor/scope values.

**Lifecycle limitation:** the account export covers identity and membership metadata, supported account preferences, unexpired private AI memory records owned by the account, and consented structured analytics within the configured retention window. It is not a full copy of all personal AI content or shared Workspace records. Account anonymization, legal retention policy and erasure workflow are not implemented. Physical deletion remains intentionally blocked while Tenant/Workspace/Branch membership history or Tenant ownership references exist; no legal retention period is inferred or hard-coded.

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



### Additional route-module scope reconciliation

The following source-level route groups have been reviewed. Their group middleware is a request-level boundary; it does not replace each service's current Tenant/Workspace/Branch and permission checks.

| Route module | Route scope | Request-level gate | Additional service expectation |
|---|---|---|---|
| `routes/api.php` | `/api/v1/workspaces/{workspace}/*` | `api.token`, locale resolution, 120/minute; endpoint-specific `api.scope:{scope}` | Token owner must remain enabled with active Tenant/Workspace membership; path Workspace must match token Workspace; scope is combined with the current Workspace role permission and Branch scope. |
| `routes/api-tokens.php` | `/workspaces/{workspace}/api-tokens` | Dashboard middleware; create/delete throttled | `ApiTokenService` rechecks persisted account, Tenant/Workspace membership, role and target Workspace before issuance/revocation. |
| `routes/payroll.php` | Workspace payroll components, employees, contracts, periods, runs, corrections, time entries and slips | Dashboard middleware; sensitive writes and downloads are throttled | `PayrollAuthorization` checks the persisted account, active Tenant/Workspace membership, permission and Branch scope; write transactions lock the actor and membership/Branch authority for the duration of the operation. |
| `routes/payments.php` | Stripe/Vandar callbacks, checkout initiation and payment refunds | Provider callbacks are public but throttled; checkout/refund routes use dashboard authentication and throttles | Stripe callback validates provider signature; Vandar callback flows verify the transaction/authorization/withdrawal server-side against provider data. Checkout controllers and both direct checkout services require an explicit actor, exact active Tenant context, enabled account and active Tenant-owner membership; the service repeats the check under row locks before Payment creation. Refund controller and both provider refund services require an enabled account with active Tenant-owner membership; the service revalidates under row locks in the payment state-transition transaction. |
| `routes/business-finance.php` | Store purchase-payments integration | Dashboard middleware + `workspace.profile:commercial,store` | Business financial integration service rechecks actor/Workspace finance authority and links payments to existing purchase records/ledger. |
| `routes/advanced-finance.php` | Fixed assets, cheques, tax invoices/registry, payables/receivables, bank reconciliation, balances and finance analytics | Dashboard middleware; fixed assets additionally use `workspace.module:finance`; mutation/export operations carry action-specific throttles | Controllers/services enforce the corresponding financial permission, Tenant/Workspace/Branch scope, financial locks and audit requirements. Middleware alone is not treated as the financial authorization decision. |
| `routes/gaming.php` | Workspace/Branch Gaming operations | Dashboard middleware + `workspace.profile:commercial,gaming` | Gaming services recheck enabled account, active memberships, Branch access and the operation-specific permissions/entitlements. |
| `routes/hospitality.php` | Hospitality reservations, check-in/stays, folios and housekeeping | Dashboard middleware + `workspace.profile:commercial,hospitality` | Hospitality context checks enabled account, active Tenant/Workspace membership, Workspace state, Branch membership and action-specific finance/operations authority. |
| `routes/industry-workflows.php` | Industry workflow items | Dashboard middleware + `workspace.module:industry_workflows` | Workflow service must validate the actual Tenant/Workspace, current role permission and item scope on each mutation. |
| `routes/loyalty.php` | Workspace loyalty program, tiers, memberships, campaigns and redemption | Dashboard middleware | Loyalty services apply enabled-account and current Workspace/Branch scope; points ledger and actor-controlled operations have independent authorization. |
| `routes/manufacturing.php` | Industrial manufacturing orders, work centers, BOMs and production costing | `auth`, `tenant.current`, `workspace.profile:industrial,manufacturing` | Manufacturing write paths use the current Tenant/Workspace actor authorization and industrial entitlement rules. |
| `routes/operations.php` | Store and shared operations/procurement/inventory/sales | Dashboard middleware + relevant commercial profile and module gates | Operations services independently recheck account, Tenant/Workspace membership, Branch scope, permissions and writable entitlements. |
| Branch transfers in `routes/web.php` | `GET/POST /branches/{branch}/transfers/*` under `workspace.module:branches`; writes are throttled | Branch transfer service rechecks the enabled actor, active Tenant and Workspace membership, current Branch assignment/role, and writable Workspace entitlement for both reads and mutations; transaction paths lock Workspace → Organization → Branches → transfer → User → Tenant membership → Workspace membership → Branch role rows. |
| `routes/personal-finance-recurring.php` | Personal recurring rules and occurrences | Dashboard middleware + `entitlement.personal-finance` | `PersonalFinanceWorkspaceScope` independently requires an enabled account and active Tenant membership, then includes only business Workspaces where the same account has an active owner membership in that Tenant. |
| `routes/projects.php` | Contracting project accounting | `auth`, `tenant.current`, `workspace.profile:contracting,projects` | Project/accounting services enforce actor permission and project Tenant/Workspace scope. |
| `routes/rental.php` | Rental assets, bookings and contracts | Dashboard middleware + `workspace.profile:commercial,rental` | Rental service validates current Workspace actor and resource scope. |
| `routes/restaurant.php` | Restaurant menu, floor, orders, kitchen, reservations and billing | Dashboard middleware + `workspace.profile:commercial,restaurant` | Restaurant services validate current Workspace/Branch actor and finance/operations privileges. |
| `routes/sms.php` and `routes/webhooks.php` | Workspace messaging and webhook endpoint management | Dashboard middleware; sensitive mutation/retry operations throttled | SMS/Webhook services enforce active actor, Workspace scope, consent/endpoint policy, URL safety and delivery idempotency. |
| `routes/store-catalog.php` | Store catalog, variants, price lists and stock reservations | Dashboard middleware + `workspace.profile:commercial,store` | Catalog services enforce Workspace and inventory permissions. |
| `routes/vertical-reports.php` | Store, Restaurant, Gaming and Hospitality reports | Dashboard middleware plus the corresponding commercial profile | Report services validate report-specific access and Branch scope; report URLs are not treated as standalone authorization. |


### Financial cheque service transaction boundary

`ChequeManagementService` keeps its initial request-level scope check as an early rejection, then revalidates the persisted actor and current scope again at the start of every mutation transaction. The in-transaction helper locks the enabled User row, active Tenant membership, current Workspace, and active Workspace membership in a consistent order; it re-runs the finance/cheque permission and entitlement checks and locks Branch and payroll-compensation scope before continuing.

This applies to shared print-layout and calendar settings, cheque-book creation, cheque registration, status transitions, holder transfers, single/multi-document settlement, settlement reversal, reminder creation/status changes, and recipient inbox read-state updates. Workspace-wide print/calendar mutations additionally reject branch-scoped managers after refreshing the actual branch scope. The preflight result is not reused as the final write authorization decision.

### Direct-service and queued-work enforcement update

- `WorkspaceAuthorization::assertCanManage` now locks and reads the persisted user, active Tenant membership and active Workspace membership when called inside a transaction. Workspace member/role/invitation administration therefore does not rely on a stale authenticated model or stale membership pivot while writing.
- Workspace Branch membership management rechecks and locks the target account, Tenant membership and Workspace membership inside its write transaction before adding or reactivating a Branch assignment. The Workspace-wide access guard can lock the active Branch assignment rows before allowing a workspace-wide write.
- Organization-wide Branch reports and vertical operational reports require a persisted enabled account and an active membership in the current Tenant before resolving Workspace/Branch permissions. A historical Tenant membership with status=inactive is not sufficient for a direct report-service call.
- `CreateBusinessWorkspace` now locks and verifies the persisted enabled owner account, then requires an active `tenant_user` owner row before checking the subscription quota and creating the Workspace; direct service calls cannot use a disabled account or a suspended Tenant membership.
- `BranchOperationTransferService` now validates the actor's persisted enabled account and active Tenant membership before branch transfer listing or mutation. In write transactions it locks current account/membership rows and the active branch assignment or organization-manager authority; disabled accounts and inactive Tenant memberships fail before transfer data is returned or changed.
- `SharedOperationsService`, `ApiTokenService`, `LoyaltyService`, `SmsService` and `WebhookService` revalidate and lock the actor/account and current membership chain for their interactive write transactions. API token issue/revoke and messaging endpoint changes cannot rely on middleware alone.
- `DataImportService` revalidates and locks the creator's account, Tenant membership, Workspace membership and Workspace state before every import-row write batch and before audit attribution. A suspended or disabled creator stops further row writes; the job's system-owned failed-state transition remains permitted.
- `DataExportService` locks Branch memberships while resolving allowed export scope. Its heartbeat/finalization path separately locks and checks the persisted creator, active memberships, Workspace state, exact permission and the original Branch-scope snapshot; a revoked actor/scope prevents completion and the partial private file is removed.
- `LoyaltyService` actor-initiated program, reward, campaign, membership and redemption writes validate the enabled account and active Tenant/Workspace membership under the write transaction. Scheduled campaign awards and points expiry are explicit system-owned durable business jobs; they are governed by campaign state, Workspace entitlement, member state, idempotency and ledger locks rather than pretending to be a live browser actor.
- Workspace invitation acceptance and decline validate the invitee's persisted enabled account. Acceptance also rejects an existing suspended/inactive Tenant membership instead of implicitly restoring that separate authority boundary. Workspace invitation create/revoke and member-role changes use the shared Workspace authorization guard.
- AI Workspace knowledge access rechecks the persisted enabled account, active Tenant membership, active Workspace membership, and current Workspace capability. Read-only management catalog access remains available to an authorized member when a Workspace becomes read-only. Every knowledge mutation uses a separate write guard backed by the shared `WorkspacePermission::assert`, so the active business-Workspace plan entitlement and subscription lock are enforced.
- For AI Knowledge writes, the final transaction locks and revalidates Workspace → User → Tenant membership → Workspace membership before locking or changing source rows; upload and version-management paths repeat the write authorization inside their transaction rather than relying only on their initial preflight.
- Queued AI Workspace knowledge ingestion uses the same Workspace-first lock order as Workspace archive. A pending source is not claimed when its Workspace is missing or archived; active personal and business Workspaces remain supported. Final chunk persistence re-locks and rechecks the Workspace after document parsing, so an archive committed while parsing is in progress prevents new chunks from being published and marks the source unavailable.
- Password changes and both single/all-session revocation paths lock and recheck the persisted User row inside the mutation transaction. A User object loaded before a concurrent account disablement cannot authorize a later credential or session mutation.
- Stripe and Vandar checkout services now receive the initiating User explicitly and reject direct invocations unless the CurrentTenant matches, the persisted account is enabled, and the user has an active Tenant-owner membership. The actor and membership rows are rechecked under locks inside the payment-creation transaction before any new checkout Payment is inserted; Stripe performs its price lookup only after the non-locking preflight, and Vandar sends its checkout request only after the locked check.
- Scheduled financial due-reminder generation is a system-owned workflow, not a browser action attributed to an arbitrary current member. It locks and rechecks the Workspace, enforces the writable-plan entitlement, passes a null actor into SMS/Webhook outbox creation, and relies on Workspace transactional-message settings, per-party consent, active webhook endpoint subscriptions and idempotency. The resulting SMS `created_by` and `sms.message.queued` audit actor remain null.
- Scheduled Growth CRM follow-up notifications are limited to the configured platform-admin recipient IDs. Each recipient account is reloaded under a row lock inside the delivery transaction; disabled or missing recipients are skipped before database notification and reminder-delivery rows are created.
- Queue workers that deliver already-approved SMS/Webhook outbox events are system-owned delivery operations. They must preserve endpoint/consent state, provider signature, attempt generation and idempotency constraints; they are not treated as fresh interactive user requests. User-initiated import/export work continues to revalidate the originating actor before creating or finalizing effects.


### Tax route transaction boundaries

- Tax invoice submission queueing revalidates the enabled actor, active Tenant membership, Workspace role and current Branch scope under row locks inside the queue transaction.
- Sales tax invoice snapshot creation revalidates the actor and active membership chain under locks before reading organization state and creating the immutable invoice snapshot.
- These are source-level service findings. Runtime route-to-middleware reconciliation remains pending until the final `route:list` stage.


## 8. Explicitly reserved or deferred policy

- Built-in `owner`, `admin`, `manager`, and `member` remain separate from custom role records. Workspace ownership, member administration, audit access and subscription administration are reserved to built-in roles per the current catalog.
- Workspace plan entitlement is separate from role permission. A valid role cannot bypass member/branch/workspace quotas or a read-only Workspace state.
- A Workspace invitation does not silently re-enable an inactive Tenant membership. Tenant membership restoration is an explicit Tenant-owner action through the Tenant membership screen; the invitation remains pending until then.
- AI route files are mounted by `routes/ai.php`: `/api/ai/v1/*` uses the `web` middleware group and `AiApiSessionAuth`; `/ai` uses `web + auth`. The web group includes `EnsureAccountIsActive`. AI tool visibility and action authorization also require an enabled account and active Tenant/Workspace membership at service level. Request-status polling and cancellation also re-resolve the conversation scope, so an existing request ID does not bypass later Tenant suspension or account disable.
- Platform mission submission/review and automatic lifecycle event rewards recheck the affected account under a row lock. Reward redemption, Lenya Club game start/submit, XP awards and achievement synchronization also reject disabled accounts before mutating user progress or balances.
- This matrix does not claim full route coverage or a legal data-erasure certification. The final audit must reconcile every registered Laravel route against middleware/controller/service authorization and execute the final MySQL/SQLite test set.


## v2 branch-specific implementation note — 2026-12-22

- This document is a source-level governance matrix for `feature/lenya-identity-access-governance-v2`; it is not proof of the runtime Laravel route inventory.
- Custom roles with any historical membership or invitation reference are immutable, including references whose membership is now inactive. Copying produces an independent role so existing historical access meaning is not silently rewritten.
- The copy endpoint is `POST /workspaces/{workspace}/roles/{roleKey}/copy`. It rechecks current Tenant/Workspace authority, write entitlement, source role scope, role name uniqueness, permission allow-list and the per-Workspace custom-role limit in the service transaction.
- The final reconciliation must run `php artisan route:list` on the target local environment and compare every registered route/middleware/controller/service with this matrix. No runtime route-list verification is claimed in this checkpoint.
- Test execution, type analysis, formatting, migrations, browser checks, CI and production build are intentionally deferred to the consolidated final validation phase.



### Storage and account-owned upload boundary

- `TenantStorageQuotaService::reserve` now locks and revalidates the file creator's enabled User, active Tenant membership, exact non-archived Workspace and active Workspace membership before cleaning expired reservations, checking quota or creating a reservation.
- `commitReservation` reloads the reservation's persisted Tenant, Workspace and `created_by` identity, then repeats the same locked account/membership/Workspace checks before converting the reservation to a stored-file record.
- A disabled account, suspended Tenant membership, inactive Workspace membership or archived/missing Workspace cannot create or finalize an account-owned upload, even when the caller holds a stale User model or a previously created reservation.
- System cleanup paths such as releasing expired reservations or releasing a file after deletion are intentionally independent of the original creator's live account status; cleanup must continue after account suspension/deletion.
- These checks are covered by `TenantStorageQuotaIdentityTest`; the tests are source-added but remain unexecuted until the consolidated final verification stage.


## 9. Platform-admin mutation transaction coverage — Growth surfaces

The `admin/growth` route group is protected by `EnsureGrowthPlatformAdmin`, which verifies the configured administrator allow-list and persisted account state. In addition, each interactive write below re-reads and row-locks the persisted administrator through `PlatformAdminAuthorization::assertEnabled($actorId, true)` inside the same transaction as the mutation.

| Area | Protected mutation handlers |
|---|---|
| Leads | `GrowthLeadController::assign`, `scheduleFollowUp`, `completeFollowUp`, `markReminderRead`, `updateStage`, `bulkUpdate`, `addNote` |
| Lead conversions | `GrowthLeadConversionController::store`, `reverse` |
| Landing-page content | `GrowthContentController::update`, `restoreVersion`, `submitVersion`, `reviewVersion` |
| Media library | `GrowthMediaController::store`, `update`, `destroy`; private preview rechecks the persisted account before streaming |
| Experiments and industries | `GrowthExperimentController::store`, `updateStatus`; `GrowthIndustryController::update` |
| Demo and analysis | `GrowthDemoController::run` rechecks before sandbox execution and in its session transaction; `GrowthMarketingAgentController::__invoke` checks before reading aggregated data and again in its audit transaction. The agent remains read-only and has no action tools. |
| Lenya Club administration | Level, settings, poster-template, game-scenario and badge create/update handlers share a transaction helper that locks the actor and writes the audit event atomically. Target records are locked on update. |
| Platform articles | Upload, create, update, draft autosave, publication-state change and revision restore are protected in their write transactions. |
| Missions and rewards | Mission create/update/status, submission review, point adjustments and reward create/update/status are protected in their write transactions. |
| Plan and campaign administration | Plan quota/commercial changes, Tenant storage quota changes and campaign/spend/receipt/reversal/status mutations retain their previously implemented transactional actor checks. |
| Announcements | Announcement publication rechecks and locks the actor in the same transaction that creates the announcement and recipient rows. |

Public lead acquisition, public tracking, public article/landing-page reads and experiment assignment are distinct public workflows rather than platform-admin mutations. Read-only admin routes remain protected by their route middleware. This source-level matrix does not replace final runtime reconciliation against `php artisan route:list`.


## 10. Integration and personal-feedback identity checks

| Surface | Required server-side identity boundary |
|---|---|
| API-token create/revoke | `ApiTokenService` performs context resolution inside the write transaction; enabled account, active Tenant membership, Workspace existence/state, active Workspace membership and Workspace permission are re-read with row locks. |
| SMS settings/templates/consent/user-initiated queue | User-attributed mutations resolve the actor and memberships from inside the transaction. System delivery, failed-job handling and provider delivery-report application are separate trusted worker/callback flows. |
| Webhook Endpoint creation | `WebhookService::createEndpoint` performs a permission preflight before DNS resolution, then rechecks account, Tenant membership, Workspace membership, Workspace state and write permission under row locks inside the Endpoint-creation transaction. Entitlement is checked before insert. |
| Webhook Endpoint settings/retry | Disable, enable, secret rotation and manual retry re-resolve the actor inside the transaction and lock the target row. Delivery and failed-job callbacks remain system-owned. |
| Product feedback | `POST /settings/feedback` stores only allowlisted structured fields. The handler locks the account and checks it is enabled; tenant-scoped feedback requires active Tenant membership; workspace-scoped feedback additionally requires a non-archived Workspace and active Workspace membership. The user ID and scope IDs are server-derived. Support telemetry is written in the same transaction. |

The disabled-account product-feedback regression is present in `tests/Feature/Settings/ProductFeedbackTest.php`. It remains unexecuted pending the consolidated final test stage. This source-level matrix does not substitute for the local runtime route inventory.


## 11. SMS/Webhook route and worker boundaries

- Workspace SMS settings, template, consent, single-send and bulk-send controllers pass the authenticated User to `SmsService`; the service rechecks the account, Tenant membership, Workspace membership and applicable permission within each user-attributed write transaction.
- Workspace Webhook routes and token-authenticated API v1 Webhook routes pass the authenticated token owner to `WebhookService`. API v1 Webhook routes also require the token scope `webhooks:manage`.
- Webhook creation performs an authorization preflight before DNS resolution and repeats the authorization under row locks inside the insert transaction.
- SMS provider delivery reports use the dedicated signed-callback middleware. SMS/Webhook queue workers and failed-job callbacks are system-owned paths and do not accept a user-supplied actor.
- Regression tests added: disabled actor before Webhook DNS resolution and disabled account on Product Feedback. They have not yet been executed.


## 12. Data Exchange export identity and download boundary

| Operation | Authorization / concurrency contract |
|---|---|
| Data Exchange dashboard | Import/Export services derive active Tenant and Workspace scope from server-side current context and the authenticated actor. |
| Export creation | `DataExportService::create` performs a preflight, then re-reads and row-locks the enabled account, active Tenant membership, non-archived business Workspace, active Workspace membership and branch scope in the same transaction as effective Permission checks, idempotency, insert, queue dispatch and audit. Bundle permission and any selected branch are rechecked in that transaction. |
| Export status | `apiStatus` derives the required permission from the export resource, then locks current identity/membership and the export row before returning status or a download URL. It verifies the resource did not change between preflight and transaction. |
| Export download | `download` rechecks current effective permission, branch-scope snapshot and export state while identity rows and the export row are locked. The private file path is validated and download audit recorded before the controller creates a private/no-store response. |
| Export Worker | Build lease, heartbeats and finalization call the shared locked context. A disabled account, inactive membership, archived Workspace, lost Permission or changed branch scope prevents the file from being finalized. |
| Import | Existing `DataImportService` write contexts, user-attributed upload, mapping and confirmation recheck account and applicable Tenant/Workspace memberships under transaction locks. Worker row writes also revalidate actor state. |

Data Exchange retains the actor-first order used by Operations, Integrations and Cheque transactions: User → Tenant membership → Workspace → Workspace membership → branch scope → import/export row. Workspace lifecycle and some authorization services lock Workspace first, so cross-family deadlock stress tests remain part of final validation. The added create-race regression test is present but not yet executed. Runtime route-list reconciliation remains pending local execution.


## 13. Tenant membership and active Workspace selection

| Surface | Authorization / state contract |
|---|---|
| Tenant member listing | Requires an enabled account and active Tenant-owner membership. Tenant member status and linked Workspace counts are read from the selected Tenant only. |
| Tenant member status change | Locks the Tenant, actor/target accounts and both Tenant membership rows. Only an active Tenant owner can change another member; an owner cannot be suspended through this route, and a disabled account cannot be reactivated through Tenant membership controls. Workspace and Branch memberships remain separately auditable. |
| Tenant context resolution | `User::tenants()` filters to active Tenant membership; `SetCurrentTenant` clears stale session context when the user no longer has that active membership. |
| Workspace context switch | Locks the enabled User, active Tenant membership and active Workspace membership inside one transaction, and rejects archived/missing Workspace context. Session scope is changed only after authorization succeeds. Cross-Tenant switches regenerate the session identifier. |
| Per-request Workspace resolution | `SetCurrentWorkspace` selects only active Workspace membership in the active Tenant and non-archived Workspace; stale selections fall back to a currently active Workspace or are cleared. Sensitive service writes still enforce `WorkspaceAuthorization` independently. |

A regression test for Workspace membership revoked during context-switch authorization has been added and remains unexecuted pending final validation.


## 14. Public API idempotent write authorization ordering

| Operation | Authorization / lock order |
|---|---|
| API token authentication | `AuthenticateApiToken` validates token secret/expiry/revocation, target Workspace, enabled token owner, active Tenant and Workspace membership, and derives token scopes and branch scope. This is a request preflight, not the final transactional authorization for a write. |
| Party creation | Inside the idempotency transaction, `PublicApiController::storeParty` first calls `SharedOperationsService::lockApiPartyWriteContext`. Only after enabled actor, Tenant/Workspace membership, current role, effective `operations.manage` permission and branch scope are locked/revalidated does it lock the API token and idempotency row. The service then performs its own transactional write validation. |
| Loyalty enrollment | Inside its idempotency transaction, `PublicApiController::enrollLoyaltyMember` first calls `LoyaltyService::lockApiEnrollmentContext`, then locks/rechecks token and idempotency rows, and finally enrolls the member under the LoyaltyService's own transactional authorization. |
| Token revocation | `ApiTokenService::revoke` locks the actor's current identity and Workspace authorization context before locking and revoking the token row. |

The API party-creation race regression now deactivates the Workspace membership after token middleware authentication but before the controller's transactional preauthorization. It expects authorization rejection and no party/idempotency row. The test has not been executed.

The repository has two remaining broad lock-order families: actor-first business/Integration services and Workspace-first Workspace lifecycle/role paths. The idempotent API/token-revoke direct inversion is addressed, but cross-family MySQL deadlock/retry verification remains open. Do not treat the source review as proof of concurrency safety.


## 15. Account deletion request and data retention

| Operation | Current guard and behavior |
|---|---|
| Direct account deletion | Existing route requires current password and rechecks the persisted account under row lock. Physical deletion remains blocked while Tenant ownership, personal-owner reference or Tenant/Workspace membership history would be orphaned. |
| Submit deletion request | `POST /settings/profile/deletion-request` requires the current password, locks the account, rejects disabled accounts, and refuses the request if direct deletion is already eligible. One `pending_review` request per account is maintained through account-row serialization. |
| Withdraw request | `DELETE /settings/profile/deletion-request/{publicId}` is owner-scoped, UUID-constrained, throttled, and changes only a pending request to `withdrawn`. |
| Profile presentation | The profile page displays pending request state and lets the account owner withdraw it. The account remains active and access is unchanged while pending. |
| Data retention | `docs/ACCOUNT_DATA_RETENTION_POLICY.md` separates personal account data from shared Tenant/Workspace data and security/audit evidence. No retention durations or jurisdiction-specific legal requirements are inferred. |

Administrator review UI and approval/rejection/needs-resolution decisions are implemented in section 16. Approval does not execute deletion; only the account owner can continue through password-confirmed self-service after a fresh relationship check. Record-specific anonymization remains unimplemented.


## 16. Platform-admin account deletion review and approval gate

| Operation | Authorization / behavior |
|---|---|
| Review queue | `GET /admin/identity/deletion-requests` is protected by authentication, `EnsureGrowthPlatformAdmin` and the Growth admin throttle. The controller separately confirms the allowlisted enabled administrator. |
| Record decision | `PATCH /admin/identity/deletion-requests/{publicId}` is UUID-constrained and throttled. The transaction locks/revalidates the admin, subject account and request, checks the requested status/decision-code pairing, and refuses approval while any Tenant, Workspace, Branch membership or Tenant ownership/creation blocker remains. |
| Audit | The status transition and `GrowthAuditLog` entry are written in one transaction, with reviewer, subject and before/after decision metadata. |
| Self-service deletion | A pending or needs-resolution request blocks physical deletion. An approved request allows only the account owner to continue through the password-confirmed self-service delete route; current blockers are recomputed under lock at deletion time. Approval never triggers a job, account disablement or automatic data deletion. |
| Request history | The request subject FK uses `nullOnDelete`, so the decision record survives account deletion with `user_id = null`; reviewer FK also nulls if the reviewer account is later removed. |
| Admin UI | The Dashboard links to the review queue. The UI supports pending, needs-resolution, approved and rejected decisions with fixed decision codes and displays the current blocker list. |

Record-specific anonymization, automatic purging and legal retention durations remain intentionally unimplemented. The identity route matrix still requires final reconciliation against the local runtime route list.


## 17. Rejected and completed account-deletion request states

- Owner-visible and admin-reviewable states now include `pending_review`, `needs_resolution`, `approved_for_deletion` and `rejected`.
- All four states block direct physical deletion unless the current request is `approved_for_deletion`. A rejected request is deliberately not withdrawable by the owner; an administrator must reopen or revise the decision.
- Owners can withdraw only pending, needs-resolution or approved requests.
- A disabled subject account is an explicit deletion blocker and cannot receive approval.
- The approved request is changed to `completed` in the same transaction as the owner-confirmed physical account deletion. The nullable subject FK preserves the request and decision record after deletion with `user_id = null`.
- The profile UI exposes physical deletion only when the current account is eligible and the request is approved (or no review request exists).
- Regression tests for rejected-request bypass and disabled-subject approval are present but remain unexecuted.


## 18. Rejected-request withdrawal and administrator reopening

- Owner-visible, admin-reviewable and deletion-gating states include pending, needs-resolution, approved and rejected.
- Owner-withdrawable states exclude rejected. A rejected request remains visible and blocks self-service deletion; only a current allowlisted administrator may reopen/change the decision.
- Regression tests were added for owner withdrawal rejection, admin reopening, and rejected-state physical deletion bypass. Tests remain unexecuted.


## 19. Administrator reopening of rejected deletion requests

- Owners cannot withdraw `rejected` requests. The server returns not found for owner withdrawal because rejected state is excluded from `withdrawableStatuses()`.
- Rejected requests remain in the allowlisted platform-admin review queue. An administrator may move a rejected request back to `needs_resolution` or make a new eligible decision; every decision is written to the Growth audit log in the review transaction.
- Regression tests cover owner withdrawal denial and administrator reopening. They are present but unexecuted.


## 20. Custom-role permission delegation ceiling

- Custom-role permissions are normalized through `WorkspacePermissionCatalog`, which excludes reserved owner, member-administration, subscription-management and audit-control permissions.
- `ManageWorkspaceRoles::create`, `update` and `copy` now additionally resolve the actor's current built-in role and reject any custom-role grant outside that actor's effective built-in permissions. A Workspace admin can delegate no more than its own `admin` grant set; only the owner can use the full custom-role catalog.
- The guard is inside the same transaction as the role write and follows the persisted `WorkspaceAuthorization` check.
- Unit coverage asserts the entire assignable catalog is a subset of built-in admin permissions. Feature coverage asserts that Workspace admin may manage custom role definitions but manager cannot.
- CI audit remains blocked by vulnerable locked dependencies: Fortify v1.44.0 (patched from 1.45.0) and CommonMark v2.10.11 (patched from 2.11.1). The lockfile requires a real Composer-generated update; it has not been manually altered.
- Two malformed test namespaces previously blocked PHPUnit suite discovery and have been corrected. Latest SQLite/MySQL runs were in progress at checkpoint time; no pass is claimed.


## 21. Procurement action visibility dependency

- A custom role containing `procurement.request`, `procurement.approve` or `procurement.evaluate` now automatically receives `procurement.view` during server-side normalization. The Procurement service still checks each action permission separately, so this does not grant request/approval/evaluation capability beyond the explicitly selected action.
- The Unit regression verifies this dependency for all three action permissions.


## 22. API token revocation and write serialization

- A new `EnsureApiTokenActiveForMutation` guard is attached to all 12 standard token-backed write routes. It runs inside a transaction, locks/revalidates the actor's enabled account and active Tenant/Workspace memberships, then locks the exact token row and rechecks owner binding, workspace binding, revocation, expiry and current token scope before the controller runs.
- Lock order is User → Tenant membership → Workspace → Workspace membership → API token → domain record. This matches `ApiTokenService::revoke` and the user-attributed business service order used by Operations, Loyalty and Data Exchange.
- Idempotent Party and Loyalty writes retain their controller-level token/idempotency locks as additional protection.
- Webhook routes do not wrap DNS preflight in the generic middleware. Instead, `WebhookService` passes through an optional API token ID and rechecks/locks the exact token inside its own transaction before endpoint or delivery mutation. This covers create, enable, disable, signing-secret rotation and manual retry; browser/session Webhook actions remain actor/membership guarded.
- Regression tests cover a token revoked after the initial API authentication lookup and a token revoked during Webhook URL resolution. They have not yet been executed.

### CI blockers for this slice

- Security audit remains blocked by locked `laravel/fortify v1.44.0` and `league/commonmark v2.10.11`; patched minimums are `1.45.0` and `2.11.1`, respectively. The Composer lockfile has not been manually edited.
- Tests and MySQL workflows were still running for feature HEAD `feb27c68f86d1f1661062ed531a7cec8e38409f8`; no passing result is claimed.


## 23. Custom-role assignment and invitation delegation

- `ManageWorkspaceMembers::add` and `update` re-resolve the actor's current built-in grants and the target role's effective grants before a new role assignment or reactivation. A non-owner cannot grant a target role with permissions outside the actor's own role ceiling.
- Existing membership deactivation and permission downgrade remain available without requiring the actor to retain the target member's current elevated permission set.
- The target custom-role record is row-locked before its permissions are evaluated, serializing role update/delete with assignment.
- `CreateWorkspaceInvitation` enforces the same role-delegation ceiling for new and resent invitations and locks the target custom-role row before issuing the invitation.
- `WorkspacePermission::permissionsFor` supports an explicit Tenant ID so the role lookup remains tenant-scoped even when service calls do not rely on ambient current-Tenant state.
- Regression tests simulate a legacy/custom permission role above the administrator grant set and verify member assignment/reactivation and invitation creation are rejected. Tests remain unexecuted pending CI/local validation.


## 24. Invitation delegation CI parse correction

- CI caught a parse error in `WorkspaceMembershipLifecycleTest.php` line 218 caused by doubled leading namespace separators in the new invitation-delegation test.
- The `Str::uuid()` and `AuthorizationException` references were corrected to valid single-leading fully qualified names in feature commit `a9cdb81760799f1ac15a83b0d420e00a507dbf18`.
- The corrected file and related role/member services were fetched again; no remaining doubled namespace patterns or incomplete declarations were found in that reviewed set.
- New SQLite/MySQL/security workflows for this feature HEAD are running/queued. The prior SQLite/MySQL failure occurred during PHPUnit suite discovery, so assertions were not executed.


## 25. Invitation ownership and acceptance-time inviter revalidation

- The Workspace `owner` role is never assignable by invitation issuance or acceptance. Ownership transfer uses its separate password-confirmed transfer workflow.
- Acceptance rejects legacy owner-role invitations as well as invitations without a valid original inviter.
- The original inviter must still be an enabled account with active Tenant and Workspace membership and a current owner/admin role at acceptance time.
- Admin inviters may not grant the built-in admin role and may grant custom roles only within their current built-in permission ceiling. Owner inviters retain the curated custom-role catalog ceiling.
- Custom-role grants used by member assignment, invitation issue and invitation acceptance are read from the same custom-role row held under `lockForUpdate`, through `WorkspacePermission::permissionsFromLockedCustomRole`. This avoids re-reading custom-role JSON from a potentially stale repeatable-read snapshot.
- Regression tests cover owner-role invitation denial, legacy owner-role acceptance denial, disabled inviter rejection, stale custom-role delegation and the locked custom-role resolver filter. Tests remain unexecuted pending current CI/local validation.


## 26. Invitation and ownership-transfer Tenant membership locks

- Invitation acceptance revalidates the original inviter's enabled account and active Tenant/Workspace memberships while locked. The inviter must retain owner/admin authority; an admin cannot grant admin role; any custom role is compared against the inviter's current grants using the locked role record.
- Built-in `owner` cannot be assigned through invitation creation or acceptance, including legacy invitation rows. Ownership remains on the separate confirmation-based transfer path.
- `TransferWorkspaceOwnership` now locks the target's active `tenant_user` row after the User and Workspace membership rows are locked. A Workspace member whose Tenant membership is inactive cannot become owner.
- Regression tests cover disabled inviter, legacy elevated invitation, owner-role invitation, stale custom-role grants and inactive Tenant membership during ownership transfer. Tests remain pending CI completion.
