# Identity, Workspace and Permission Route Matrix

## Scope and verification level

This is a source-level matrix for the identity and Workspace routes inspected during the identity-governance branch work. It identifies the current route groups and their shared authorization boundaries; it is **not yet a certified exhaustive route inventory**. The application route registry, all route aliases, dynamically registered endpoints, API routes, Policies and controller entry points still require a generated php artisan route:list export and a runtime coverage audit in the final test stage.

## Global authentication boundaries

| Route surface | Declared route middleware | Additional boundary |
|---|---|---|
| Dashboard and authenticated product routes in routes/web.php | auth; conditionally verified when auth.email_verification_required is enabled | Workspace and module services must still perform tenant, membership, permission and entitlement checks. |
| Settings routes in routes/settings.php | auth | Security routes use conditional verified; security edit has RequirePassword; privacy export has password confirmation and throttle. |
| Platform administrator routes in routes/growth.php | auth, EnsureGrowthPlatformAdmin, throttle:growth-admin | Middleware uses configured platform-admin IDs and rejects disabled accounts. Identity review controller rechecks reviewer eligibility inside the write transaction. |
| Public Growth acquisition/marketing routes | Route-specific public throttles | These are not platform-admin or tenant identity endpoints. They are outside this matrix's privileged scope. |

Authentication middleware is not a substitute for object-level authorization.

## Workspace authorization boundary

Business Workspace services using WorkspaceAuthorization::assertCanManage enforce the common boundary:

- Current Tenant must be established and must match the Workspace's tenant_id.
- The account must exist and must not be disabled.
- The actor must have an active tenant_user membership in that Tenant.
- The actor must have an active membership in the exact Workspace and the required effective permission.
- Operations must target a business Workspace; archived Workspaces are not available for ordinary operations.
- Write operations pass through the entitlement write gate. subscription.manage is deliberately exempt so an owner can regain write capacity by changing the subscription.

Built-in role grants are defined centrally in WorkspacePermission. Custom role grants are resolved only using the active Tenant and exact Workspace, then filtered through the assignable permission catalogue. A custom role key from another Tenant or Workspace must not resolve to grants in the current context.

## Tenant membership, context switching and Workspace lifecycle routes

| Route name | Method and path | Authentication | Required server-side authorization / checks |
|---|---|---|---|
| `tenant.switch` | POST `/tenant/switch` | Dashboard auth/verified group | Target Tenant must be an active membership of the enabled actor; the current Tenant context is reset on request completion. |
| `tenant.members.index` | GET `/tenant/members` | Dashboard auth/verified group | ManageTenantMembers rechecks enabled account and active Tenant-owner membership before exposing Tenant membership data. |
| `tenant.members.status` | PATCH `/tenant/members/{member}/status` | Dashboard auth/verified group, throttle | Locks Tenant, actor and target accounts, then both Tenant membership rows; only an active Tenant owner can change status; self/owner status changes are blocked; disabled accounts cannot be reactivated; Workspace and branch membership records remain independent; changes are audited. |
| `workspace.switch` | POST `/workspace/switch` | Dashboard auth/verified group | Target Workspace must belong to active Tenant and have an active Workspace membership for the enabled actor. |
| `invitations.show` | GET `/invitations/{token}` | Dashboard auth/verified group, token throttle | Token hash must resolve to a pending invitation; Workspace, Tenant and inviter details are disclosed only when authenticated email matches invitation email. |
| `invitations.accept` | POST `/invitations/{token}/accept` | Dashboard auth/verified group, token throttle | Locks enabled user, current Tenant membership (if any), Workspace and invitation in a consistent account/Tenant/Workspace order; email must match; archived Workspace and inactive Tenant membership are rejected; acceptance cannot silently reactivate an inactive Tenant membership. |
| `invitations.decline` | POST `/invitations/{token}/decline` | Dashboard auth/verified group, token throttle | Decline service validates invitation token, intended email/user and pending state; no Tenant/Workspace membership is created. |
| `workspace-ownership-transfers.accept` | POST `/workspace-ownership-transfers/{transfer}/accept` | Dashboard auth/verified group, throttle | Only the intended recipient can respond; both accounts must still exist and be enabled, both Tenant memberships active, transfer must remain pending/unexpired and the unique active owner invariant must hold. |
| `workspace-ownership-transfers.decline` | POST `/workspace-ownership-transfers/{transfer}/decline` | Dashboard auth/verified group, throttle | Only the intended recipient can decline a pending request scoped to the expected Tenant/Workspace; decline does not grant ownership. |
| `workspaces.settings.edit` | GET `/workspaces/{workspace}/settings` | Dashboard auth/verified group | Workspace must belong to CurrentTenant; enabled actor must have active Tenant and Workspace membership and relevant view permission. |
| `workspaces.settings.update` | PATCH `/workspaces/{workspace}/settings` | Dashboard auth/verified group, throttle | Workspace-specific settings write authorization plus entitlement gate and validated settings payload. |
| `workspaces.archive` | POST `/workspaces/{workspace}/archive` | Dashboard auth/verified group, throttle | Active owner-only archive workflow; Workspace row lock; pending invitations revoked and ownership transfers cancelled; audit retained; no financial or operational rows are deleted. |
| `workspaces.restore` | POST `/workspaces/{workspace}/restore` | Dashboard auth/verified group, throttle | Enabled account and active Tenant owner membership are rechecked under locks before Workspace lock; only archived business Workspaces can be restored and quota entitlement is rechecked. |
| `workspaces.leave` | POST `/workspaces/{workspace}/leave` | Dashboard auth/verified group, throttle | Membership-specific service; owners cannot leave while they are owner; branch links are deactivated and membership status is retained as history. |

Tenant membership status is deliberately separate from account-level disabled status and from each Workspace membership. Suspending a Tenant membership blocks effective Tenant/Workspace authorization through active-membership checks, but does not erase Workspace assignments or financial history. Reactivation is an explicit Tenant-owner operation and refuses disabled accounts.

## High-risk identity routes

| Route name | Method and path | Authentication | Required server-side authorization / checks |
|---|---|---|---|
| workspaces.members.index | GET /workspaces/{workspace}/members | Dashboard auth/verified group | Workspace membership and view permission; member and role data must be tenant/workspace scoped. |
| workspaces.members.store | POST /workspaces/{workspace}/members | Dashboard auth/verified group | Workspace member-management permission, Tenant and Workspace membership, plan/entitlement member limits, validated target and role. |
| workspaces.roles.store | POST /workspaces/{workspace}/roles | Dashboard auth/verified group | Workspace members.manage, active owner/admin role administration, catalogue normalization, delegation ceiling, unique name and 50-role cap. |
| workspaces.roles.update | PATCH /workspaces/{workspace}/roles/{roleKey} | Dashboard auth/verified group | Same as role creation; exact Tenant/Workspace/key lock; only unused roles are mutable; requested permissions cannot exceed actor's own grants. |
| workspaces.roles.copy | POST /workspaces/{workspace}/roles/{roleKey}/copy | Dashboard auth/verified group | Same role-administration and delegation checks; source role must belong to the exact Workspace; a new UUID key is generated. |
| workspaces.roles.destroy | DELETE /workspaces/{workspace}/roles/{roleKey} | Dashboard auth/verified group | Same role-administration check; server refuses deletion while any membership or invitation row refers to the role. |
| workspaces.invitations.bulk-revoke | POST /workspaces/{workspace}/invitations/bulk-revoke | Dashboard auth/verified group | Workspace member-management permission; invitation IDs must be scoped to the exact Tenant and Workspace. |
| workspaces.invitations.destroy | DELETE /workspaces/{workspace}/invitations/{invitation} | Dashboard auth/verified group | Workspace member-management permission; invitation tenant/workspace binding checked on the server. |
| workspaces.invitations.resend | POST /workspaces/{workspace}/invitations/{invitation}/resend | Dashboard auth/verified group | Workspace member-management permission, invitation ownership, expiry/state checks and throttling. |
| workspaces.leave | POST /workspaces/{workspace}/leave | Dashboard auth/verified group | Membership-specific service; owner protections must prevent leaving without a valid remaining owner or an ownership transfer. |
| workspaces.members.transfer-ownership | POST /workspaces/{workspace}/members/{user}/transfer-ownership | Dashboard auth/verified group | Current actor is the unique active Workspace owner; both accounts enabled; both Tenant memberships active; target is an active non-owner Workspace member; transaction locks and audit. |
| workspaces.ownership-transfers.cancel | POST /workspaces/{workspace}/ownership-transfers/{transfer}/cancel | Dashboard auth/verified group | Only the authorized current owner can cancel a pending transfer scoped to the Workspace and Tenant. |
| workspaces.members.bulk-status | POST /workspaces/{workspace}/members/bulk-status | Dashboard auth/verified group | Workspace member-management permission, scoped target IDs and per-member eligibility checks. |
| workspaces.members.update | PATCH /workspaces/{workspace}/members/{user} | Dashboard auth/verified group | Workspace member-management permission; target row must belong to the same Tenant and Workspace; protected roles cannot be escalated by request tampering. |
| workspaces.members.destroy | DELETE /workspaces/{workspace}/members/{user} | Dashboard auth/verified group | Workspace member-management permission; last-owner safeguards, membership history and invitation/transfer consistency must be preserved. |

## Account settings and deletion

| Route name | Method and path | Middleware | Additional control |
|---|---|---|---|
| profile.edit | GET /settings/profile | auth | Shows only the authenticated user's deletion request and current eligibility state. |
| profile.update | PATCH /settings/profile | auth, throttle | Validated profile fields; email change invalidates prior verification. |
| profile.destroy | DELETE /settings/profile | auth, throttle | Current-password validation; row lock; disabled-account rejection; active review request gate; eligibility recheck inside transaction; session logout and invalidation. |
| profile.deletion-request.store | POST /settings/profile/deletion-request | auth, throttle | Password-confirmed request; only for accounts with retained relationships; no suspension or automatic data deletion. |
| profile.deletion-request.destroy | DELETE /settings/profile/deletion-request/{publicId} | auth, throttle | User ID and request public ID are both scoped; only the authenticated user's withdrawable request can be withdrawn. |

## Platform identity review

| Route name | Method and path | Middleware | Additional control |
|---|---|---|---|
| admin.identity.deletion-requests.index | GET /admin/identity/deletion-requests | auth, EnsureGrowthPlatformAdmin, growth-admin throttle | Lists a bounded page of reviewable requests, user identity and non-sensitive eligibility flags. |
| admin.identity.deletion-requests.update | PATCH /admin/identity/deletion-requests/{publicId} | Same as above plus route throttle | Validates status/decision pairing; rechecks enabled platform-admin status under lock; locks the subject and request; refuses approval while blockers remain; writes a Growth audit record. |

## API token and service-integration routes

| Route surface | Route middleware | Additional server-side boundary |
|---|---|---|
| Versioned public API under /api/v1 | api.token, SetUserLocale, route-level throttle, then api.scope per operation | AuthenticateApiToken validates token prefix/hash, expiry/revocation, exact token Workspace, Tenant/Workspace existence, enabled token owner, active Tenant membership and active Workspace membership. RequireApiScope checks the token scope and the owner's effective Workspace permission. |
| Workspace API token console | Dashboard auth/verified group through the shared dashboard middleware | ApiTokenService rechecks enabled account, current Tenant, exact business Workspace, active Tenant and Workspace memberships, operations.manage for issue/revoke, and operations.view for listing. WorkspaceWideAccess rejects unsupported workspace-wide operations for branch-limited users. Secrets are stored as hashes and displayed once. |
| Workspace webhook management | Dashboard auth/verified group | Webhook service operations must be checked against exact Tenant/Workspace, enabled account and operations.manage; endpoint and delivery IDs must remain scoped to that Workspace. |
| Data exchange UI | Dashboard auth/verified group | Import/export services must preserve exact Tenant/Workspace binding, permission checks, entitlement/quotas and ownership of imported/exported artifacts. |
| SMS delivery callback | sms.delivery-signature and throttle; no user session | Callback authenticity is based on the configured delivery signature. It must not be treated as an interactive account or Workspace session. |

The public API currently exposes party/product/sales/loyalty read-write operations, data imports/exports and webhook administration. The scope-to-permission mapping is centralized in RequireApiScope. Branch-assigned tokens are denied when an endpoint cannot enforce branch-level ownership, rather than silently falling back to Workspace-wide access.

During this branch audit, API-token authentication was hardened to reject disabled token owners and inactive Tenant memberships. The corresponding tests were added but have not yet been executed.

## AI session API

The AI API fragments are mounted under /api/ai/v1 through a web middleware group and AiApiSessionAuth. The web middleware stack includes EnsureAccountIsActive and the current Tenant/Workspace context middleware. Conversation, request, action and workflow endpoints still require a controller/service audit for:
- ownership of conversation/request/action/workflow IDs;
- active Tenant/Workspace context and effective operation permission at execution time;
- reauthorization when a prepared action is approved or executed, rather than trusting the permission state at preview time;
- preventing a user from approving or executing another account's action or another Workspace's workflow step.

The presence of session authentication alone does not certify those resource-level authorization checks. This area remains in the final audit queue.

## Delegated role assignment

Creating a role is not the only privilege boundary. The current branch also checks the effective permission set of the actor when a role is assigned through direct member addition, member role update, or invitation creation. A target role containing a permission outside the actor's own grants is rejected. This is relevant where a custom role was originally created by the owner with a grant that an administrator does not hold (for example manufacturing.manage).

## Role / Permission reference

Built-in roles are defined in WorkspacePermission; the observed catalogue distinguishes:
- owner: all built-in grants, including subscription.manage.
- admin: administrative grants except subscription.manage.
- manager: operational and financial grants, without member administration.
- member: restricted view/request grants.

The exact permission list must be read from the current catalogue and tested against every controller/service action; this matrix does not duplicate that list. Custom permissions are currently catalogue-bound, not arbitrary workspace-authored strings. Custom role definitions are tenant/workspace scoped.

## Known verification gaps

- No php artisan route:list export or generated route-to-middleware coverage report has been run in this branch.
- The full route surface includes operation, finance, payroll, industry, API-token, webhooks and other route files. Their authorization must be checked at each backend service/controller boundary before claiming universal coverage.
- Policy and Gate coverage, implicit route-model-binding behavior, API authentication and tenant isolation still require final automated tests and runtime inspection.
- The route matrix should be regenerated and checked against the route registry at final verification; do not mark unlisted routes as verified based only on frontend visibility.
