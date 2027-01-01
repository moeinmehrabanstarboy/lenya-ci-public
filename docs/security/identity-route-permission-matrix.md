# Identity, Workspace and Permission Route Matrix

- Repository: \`moeinmehrabanstarboy/lenya-ci-public\`
- Branch: \`feature/lenya-identity-access-governance-v5\`
- Baseline development commit at branch creation: \`c23711bbd326e99baca11f8cb275e050b13dd482\`
- Purpose: identity-focused source inventory. This is not a claim that every route in the application has been dynamically enumerated.

## Authorization invariants

1. An authenticated user is not automatically authorized for a Tenant or Workspace. The active Tenant context, enabled account, persisted Tenant membership and active Workspace membership must be checked at the relevant service boundary.
2. Workspace ownership is a transfer-only capability. WorkspacePermission::isAssignableRole returns false for owner while the built-in owner grant set remains resolvable for the current owner.
3. ManageWorkspaceMembers rejects owner for direct member add/update; CreateWorkspaceInvitation rejects owner at creation; AcceptWorkspaceInvitation rejects owner even for legacy/forged invitation rows. The only supported promotion to owner is the locked two-party ownership-transfer acceptance transaction.
4. Workspace records are resolved with the exact Tenant + Workspace tuple. Client-supplied route identifiers do not replace the active scope.
5. Frontend capability flags only control presentation. Controllers/services perform authoritative authorization and validation.
6. Permission and entitlement are independent gates. A role grant does not override member/workspace plan limits; an entitlement does not grant a role permission.
7. The existing resolver reads custom-role permissions from the database for the current Tenant and Workspace. There is no custom-role permission cache in this implementation, so updates become effective on the next resolver call; no cache invalidation mechanism is required.
8. Tenant membership, Workspace membership and Branch membership status are independent. Inactive/removed lower-level memberships retain history and do not provide access.
9. Workspace-specific permission definitions are assignable grant identifiers, not automatic route grants. A concrete backend operation is protected only when its service calls the authoritative Workspace authorization boundary with the exact `workspace.custom.<code>` key. The frontend and the permission resolver alone do not secure a business action; the new regression test exercises this backend boundary for a granted custom role and a denied ordinary member.
10. Workspace role and member mutations revalidate the acting account, active Tenant membership and active Workspace membership under row locks after the optimistic authorization check. Member-management mutations also recheck the exact `members.manage` grant under those locks, so concurrent account disablement, Tenant suspension or Workspace membership revocation cannot reuse a stale authorization result.

## Identity and Workspace routes

| Route | Action | Required boundary |
|---|---|---|
| \`GET /tenant/members\` | Read Tenant members | Authenticated enabled account; active Tenant context; Tenant owner authorization |
| \`PATCH /tenant/members/{member}/status\` | Suspend/reactivate a Tenant membership | Active Tenant owner; target and Tenant membership rechecked under lock; account and owner safeguards preserved |
| \`GET /workspaces/{workspace}/members\` | Read members, invitations, custom roles and audit activity | Active Tenant + Workspace membership; \`members.view\` |
| \`POST /workspaces/{workspace}/members\` | Invite a member | \`members.manage\`; writable Workspace; entitlement/quota checks; role must be delegable; \`owner\` is forbidden |
| \`PATCH /workspaces/{workspace}/members/{user}\` | Change a member's role/status | \`members.manage\`; target enabled and Tenant-active; actor cannot grant permissions above their own; only owner manages Admin |
| \`DELETE /workspaces/{workspace}/members/{user}\` | Revoke Workspace membership | \`members.manage\`; last-owner and ownership-transfer protections apply |
| \`POST /workspaces/{workspace}/members/bulk-status\` | Bulk member status changes | Same service authorization as a single-member update; each target is independently validated |
| \`POST /workspaces/{workspace}/leave\` | Leave a Workspace | Enabled account; active Tenant/Workspace membership; owner must transfer ownership first |
| \`POST /workspaces/{workspace}/roles\` | Create custom role | Active Workspace owner/Admin; \`members.manage\`; permission keys validated against the central catalog plus active permission definitions scoped to the exact Tenant + Workspace; actor-held grants only |
| \`POST /workspaces/{workspace}/permissions\` | Create a Workspace-specific permission definition | Active Workspace owner/Admin; enabled account, active Tenant + Workspace membership, \`members.manage\`, writable Workspace entitlement, bounded code/name/description validation, unique key within exact Tenant + Workspace, audit event |
| \`DELETE /workspaces/{workspace}/permissions/{permissionDefinition}\` | Delete a Workspace-specific permission definition | Same owner/Admin and entitlement boundary; exact Tenant + Workspace + definition lookup; denied while any custom role references the key; audit event |
| \`PATCH /workspaces/{workspace}/roles/{roleKey}\` | Update a custom role | Owner/Admin; exact Tenant + Workspace + role key; delegated grants checked; if unassigned, the existing role identity is updated; if assigned, a replacement role identity is created and all member/invitation references are transactionally reassigned before the prior immutable row is retired; before/after identity and grants are audited |
| \`POST /workspaces/{workspace}/roles/{roleKey}/copy\` | Copy custom role | Owner/Admin; exact source scope; creates new UUID; memberships and invitations are not copied |
| \`DELETE /workspaces/{workspace}/roles/{roleKey}\` | Delete a custom role | Owner/Admin; denied while a Workspace membership or invitation references the role |
| \`POST /workspaces/{workspace}/members/{user}/transfer-ownership\` | Request ownership transfer | Current enabled owner; target is enabled and active in the same Tenant and Workspace; Workspace/account/membership rows are locked |
| \`POST /workspace-ownership-transfers/{transfer}/accept\` | Accept ownership transfer | Intended recipient; pending unexpired request; current password confirmation; enabled account and active Tenant membership for both parties; exactly one active owner |
| \`POST /workspace-ownership-transfers/{transfer}/decline\` | Decline ownership transfer | Intended recipient; active account and Tenant membership rechecked under lock; transfer must remain pending |
| \`POST /workspaces/{workspace}/ownership-transfers/{transfer}/cancel\` | Cancel pending transfer | Current Workspace owner; transfer bound to the same Tenant and Workspace |
| \`POST /workspaces/{workspace}/archive\` | Archive Workspace | Owner-only; active account and membership; pending invitations/transfers resolved; data retained |
| \`POST /workspaces/{workspace}/restore\` | Restore archived Workspace | Enabled account and active Tenant + Workspace owner memberships rechecked under lock; plan capacity checked before restoration |
| \`POST /workspaces/{workspace}/invitations/bulk-revoke\` | Revoke invitations in bulk | \`members.manage\`; each invitation scoped to the current Tenant and Workspace |
| \`DELETE /workspaces/{workspace}/invitations/{invitation}\` | Revoke invitation | \`members.manage\`; invitation state/scope rechecked |
| \`POST /workspaces/{workspace}/invitations/{invitation}/resend\` | Resend invitation | \`members.manage\`; pending invitation and destination account checks; throttled |
| \`GET /invitations/{token}\`, \`POST /invitations/{token}/accept\` | View/accept invitation | Hashed token lookup; recipient email binding; enabled account; active Tenant membership; scoped invitation role and entitlement checks; \`owner\` forbidden |
| \`POST /invitations/{token}/decline\` | Decline invitation | Hashed token lookup; recipient binding and pending-state validation |

## Account, privacy and platform-admin routes

| Route | Action | Required boundary |
|---|---|---|
| \`GET /settings/profile\` | Read profile and deletion state | Authenticated account; only the account's own deletion request is returned |
| \`PATCH /settings/profile\` | Update own profile | Authenticated account; ProfileUpdateRequest validation and current-password rule for email change |
| \`DELETE /settings/profile\` | Delete account | Current password; physical deletion only when no Tenant/Workspace/Branch membership history or Tenant creator/owner reference exists |
| \`POST /settings/profile/deletion-request\` | Request manual review for a linked account | Authenticated account; recent password confirmation; only when retained membership/ownership history blocks physical deletion |
| \`DELETE /settings/profile/deletion-request\` | Cancel own pending review request | Authenticated request owner; recent password confirmation; pending state locked and rechecked |
| \`GET /settings/privacy/export\` | Export allowlisted identity data | Authenticated account; recent password confirmation; private/no-store response and throttle |
| \`GET /admin/account-deletion-requests\` | Review queue | Authenticated ID in \`growth.platform_admin_ids\`, enforced by EnsureGrowthPlatformAdmin |
| \`PATCH /admin/account-deletion-requests/{deletionRequest}\` | Start review, reject, or approve manual processing | Same platform-admin allowlist; state transition validated under lock; self-review denied; approval never deletes/disables the account |

## Workspace route groups and service-level authorization review

The runtime inventory also contains **71 \`workspaces/{workspace}/*\` read/page routes** whose route middleware is the generic \`web;auth;verified\` signature rather than a tenant/permission alias. They were checked at the controller/service boundary; absence of a tenant permission middleware on the route is not treated as absence of authorization.

| Route/controller group | Authoritative guard |
|---|---|
| Gaming Center | \`GamingCenterService::context\`: current Tenant, enabled account, active Tenant + Workspace membership, active Branch membership or allowed workspace-level role, vertical-specific \`gaming.view/manage\`, plan write entitlement |
| Hospitality | \`HospitalityService::context\`: same Tenant/Workspace/Branch checks, vertical-specific \`hospitality.view/manage\`, active business organization and write entitlement |
| Restaurant | \`RestaurantService::context\`: same Tenant/Workspace/Branch checks, \`restaurant.view/manage\`, active restaurant organization and write entitlement |
| Loyalty | \`LoyaltyService::context\`: active enabled Tenant/Workspace member, \`loyalty.view/manage\`, entitlement and Tenant/Workspace-scoped record lookup |
| SMS / Webhooks | \`SmsService::context\` / \`WebhookService::context\`: enabled account, active Tenant + Workspace membership, scoped records, dedicated integration permission and plan gates |
| API tokens | \`ApiTokenService::context\`: enabled account, active Tenant + Workspace membership, operations permission and exact scoped token queries; controller's \`canManage\` flag is presentation only |
| Data import/export | \`DataImportService::context\` / \`DataExportService::context\`: active Tenant + Workspace member, permission and entitlement checks, exact Tenant + Workspace record/file scope and branch scope |
| Cheques | \`ChequeManagementService::scope\`: \`FinancialAccountAuthorization\`, \`cheques.view/manage\`, active Workspace membership, Branch/Payroll compensation visibility |
| Financial accounts/reports/ledger | \`FinancialAccountAuthorization\` and explicit \`assertCanView\`, \`branchScope\`, \`assertCanAccessBranch\`, \`reports.view\`/module permissions |
| Payroll pages/components/corrections/time entries | \`PayrollAuthorization::branchScope\` / \`assertBranchAccess\`, scoped Tenant + Workspace queries, payroll-specific view/manage/compensation permissions |
| Tax invoice/fiscal memory/registry | Current Tenant, locked Tenant-owned Workspace, enabled active Workspace membership, Branch membership and tax/finance permission checks; registry aliases delegate to existing scoped tax services |
| Branding / budgets / industry pack / organization / Workspace settings / members | \`WorkspaceAuthorization\`, \`assertCanView\`, \`assertCanManageWorkspaceWide\`, or exact active Tenant + Workspace membership checks in the controller |
| Vertical operational reports | \`BuildVerticalOperationalReport::context\`: active Tenant/Workspace/Branch membership, vertical-specific view permission, branch scope and financial-view permission |

The 71 routes span these controller families: \`AdvancedFinancialController\`, \`ApiTokenController\`, \`DataExchangeController\`, \`GamingCenterController\`, \`HospitalityController\`, \`LoyaltyController\`, \`RestaurantController\`, \`ShowWorkspaceOrganizationController\`, \`SmsController\`, \`WebhookController\`, \`WorkspaceBrandController\`, \`WorkspaceBudgetController\`, \`WorkspaceChequeController\`, \`WorkspaceFinancialAccountController\`, \`WorkspaceFinancialReportController\`, \`WorkspaceIndustryPackController\`, \`WorkspaceLedgerController\`, \`WorkspaceMembersController\`, \`WorkspacePayrollController\`, \`WorkspacePayrollComponentController\`, \`WorkspacePayrollCorrectionController\`, \`WorkspacePayrollTimeEntryController\`, \`WorkspaceSettingsController\`, \`WorkspaceTaxFiscalMemoryController\`, \`WorkspaceTaxInvoiceController\`, \`WorkspaceTaxRegistrationController\`, and \`VerticalOperationalReportController\`.

The matrix intentionally distinguishes route-level middleware from authoritative controller/service policy. For mutating endpoints, the service's write permission and Entitlement checks remain the security boundary. Existing controllers that render capability flags never treat the flag as permission.

## Full runtime inventory and Public API token boundary

Runtime route inventory was generated by `scripts/qa/export-runtime-route-inventory.php` at exact source head `5be9d5bbe8427f46354ec2332f5c4da368eff204`; GitHub Actions artifact `17674881316` (`assistant-1-runtime-route-inventory-5be9d5bbe8427f46354ec2332f5c4da368eff204`). The artifact was downloaded and inspected in this continuation.

- Total runtime routes: **746**.
- Unresolved controller/method references: **0**.
- Browser Workspace route prefix \`workspaces/{workspace}/*\`: **414** routes across **42** controller classes. All 414 attach \`auth\`; 361 also attach \`verified\`.
- Of those 414 browser routes, 71 use the generic \`web;auth;verified\` middleware tuple and are checked at the Controller/Service boundary. The remaining 343 attach other throttling, current-Tenant, Workspace-profile and/or Workspace-module middleware in addition to the session guard.
- Versioned token API prefix \`api/v1/workspaces/{workspace}/*\`: **27** routes across \`PublicApiController\` and \`PublicWebhookController\`. All attach \`api.token\`, \`api.scope:...\` and a 120/minute token rate limit; webhook activation/secret rotation add stricter endpoint throttles.

### Public API token authentication

\`AuthenticateApiToken\` is the authoritative bearer-token boundary:

1. Token prefix/secret shape, stored password hash, revocation and expiry are checked. Plain token secrets are never persisted.
4. The route Workspace ID must exactly equal the token's Workspace ID. The Tenant and non-archived Workspace are resolved using the token's exact Tenant + Workspace tuple.
5. The token owner must still exist and have \`users.disabled_at IS NULL\`.
6. The owner must have an existing **active** Tenant membership and an active membership in that exact Workspace. A suspended Tenant membership cannot continue using an otherwise-active Workspace membership.
7. Active Branch memberships and Branch/organization scope are resolved from the token owner's current branch memberships. A token route cannot widen the Branch scope by changing the URI.
8. \`RequireApiScope\` first checks the token's stored scope, then maps it to the required Workspace permission (\`operations.view/manage\` or \`finance.view\`) through \`WorkspacePermission::assert\`.
9. API requests are rate limited, token use is timestamped, and an \`api.request.authenticated\` audit event is recorded. The middleware clears its temporary CurrentTenant/Auth context in \`finally\`.

The public API controller scopes party/product/sales/loyalty/import/export lookups by the authenticated token Tenant and Workspace. Mutating party and loyalty paths recheck token status under lock and use idempotency keys scoped to token + Tenant + Workspace. Public Webhook operations delegate to the scoped \`WebhookService\`, which rechecks Workspace/module authorization. Frontend console flags are not used as API authorization.

### Lifecycle regression additions

- Workspace invitation acceptance now locks the account, rejects disabled accounts, and requires any existing Tenant membership to be active. A valid invitation may create a missing active Tenant membership; it cannot reactivate a suspended one.
- Workspace restoration now locks/rechecks the account, active Tenant membership and active Workspace-owner membership before checking archived state and plan capacity.
- API tokens are denied when the owner account is disabled or the owner's Tenant membership is inactive, even when Workspace membership remains active.

These checks are now covered by regression tests in \`WorkspaceInvitationTest\`, \`WorkspaceArchiveLifecycleTest\` and \`PublicApiTokenAccessTest\`. CI must pass on the exact current branch head before these cases are considered fully validated.

## Custom role and permission model

- Built-in roles remain unchanged. The custom-role resolver reads stored permissions only for the exact active Tenant and Workspace.
- \`WorkspacePermissionCatalog\` remains the single assignable permission catalogue. Custom roles can only grant catalog keys; reserved owner, member-administration, audit-administration and subscription capabilities remain outside the assignable set.
- Manage permissions automatically include the corresponding view permission when the catalogue defines one. Payroll, cheque and gaming dependencies continue to be normalized by the existing catalog.
- Only a Workspace owner/Admin can manage custom roles. Each grant is constrained to permissions held by the actor. A role cannot be renamed to a reserved system role.
- Unassigned role updates preserve the existing role key. When memberships or invitations reference a role, the database's immutable-assigned-role triggers are respected: the service locks the Workspace and references, moves them within one transaction, replaces the role row with a new UUID, restores every reference to that UUID, and retires the old row only after it has no references. The transaction prevents clients from observing the intermediate built-in-member state. Copy creates a new key and does not copy references.
- Role update/copy/delete/create events are written via the existing \`RecordAuditEvent\` service. The update event contains bounded before/after permission snapshots; copied-role events identify the source role and grant count.
- Role and invitation lookups remain Workspace-scoped. The resolver has no cache; avoid introducing one without measured need and tenant/workspace-versioned invalidation.
- Workspace-specific permission definitions are implemented through the scoped `workspace_permission_definitions` table and the `/workspaces/{workspace}/permissions` create/delete endpoints. Definitions use `workspace.custom.{code}` keys and are available only in the exact Tenant + Workspace. Built-in `owner` and `admin` roles resolve the definitions for that Workspace; other built-in roles do not receive them implicitly. Custom roles may receive only currently-defined custom keys and only within that Workspace.
- A dynamic key is a grant identifier, not automatic protection for arbitrary existing features. Every concrete service/controller that relies on a custom key must call the authoritative Workspace authorization boundary with that exact key; existing static permissions and entitlement gates remain in force otherwise.
- Custom keys do not encode whether an action is read-only or mutating. For a mutating operation, the consumer must use `WorkspaceAuthorization::assertCanManage(..., forWrite: true, requiredPermission: $customKey)` so the business Workspace write-entitlement gate runs. Do not rely on `WorkspacePermission::assert()` alone for a custom-key mutation: its implicit write check is based on the `.manage` suffix, which `workspace.custom.{code}` keys do not have.

## Ownership transfer and membership lifecycle

- Transfer request serializes Workspace, account and Tenant-membership eligibility checks with row locks and stable account ordering.
- Both sender and recipient must be enabled accounts and active members of the same Tenant. The recipient must already be an active Workspace member.
- Acceptance rechecks the transfer, expiry, Workspace state, sender/recipient accounts, Tenant memberships, Workspace memberships and active owner count in one transaction. Recipient promotion, transfer acceptance and former-owner demotion commit atomically.
- If the former owner becomes disabled/inactive or the eligibility conditions are no longer true, the transfer is cancelled and ownership is not changed.
- Existing invitation and membership services already cover invite, accept, decline, revoke, suspend, reactivate, remove and leave. This branch avoids rewriting them.
- Workspace archive/restore services already exist and retain the data. Permanent Workspace deletion is not introduced.

## Entitlement interaction

- Authorization and entitlement remain separate. \`WorkspaceAuthorization\` is the permission boundary, and \`EntitlementService\` enforces business Workspace write availability and commercial capacity.
- A role change does not increase plan capacity. A user cannot bypass plan member/workspace limits by invoking the endpoint directly.
- Ownership transfer acceptance rechecks the Workspace write/eligibility boundary before applying the ownership state change.

## Account deletion and retention boundary

- Unlinked accounts may follow the existing password-confirmed physical deletion path.
- Accounts with Tenant, Workspace or Branch membership history, or Tenant creator/owner references, are not physically deleted by this feature.
- Such accounts may submit a password-confirmed review request. The state history is stored separately and account ownership/membership data remain intact.
- A platform administrator can start review, reject, or approve the request for *manual processing*. That approval is not erasure approval and does not delete, disable or anonymize the account.
- Request events are append-only through the Eloquent model contract. There is no database trigger protecting direct SQL updates; direct-database write access remains a trusted operational boundary.
- No legal retention interval is assumed. The product owner/legal reviewer must define jurisdiction-specific retention and any final anonymization policy before irreversible processing is implemented.

## API and module routes

- Public API routes use \`api.token\`, \`api.scope:...\`, exact token Tenant/Workspace scope, enabled account and active membership checks. A route parameter cannot replace the Workspace resolved from the token.
- API-token, webhook/SMS, import/export and other module controllers/services must keep their explicit WorkspaceAuthorization, permission, Branch and entitlement checks.
- No frontend visibility flag is treated as authorization.

## Runtime route inventory — code head `71adb14080b0c23f8b48ffb8dc4fb1e461476f27`

Latest artifact: `17688540535`. No application route definition file changed after this snapshot.

- **748** runtime routes; **0** unresolved Controller/method references.
- **416** browser Workspace routes across **47** controllers; all require `auth`, and **363** also require `verified`.
- **27** versioned token API Workspace routes across two controllers; all carry `api.token` and `api.scope:...`.
- Total browser/API Workspace routes: **443** (416 + 27), correcting earlier estimate 449.
- **71** browser Workspace routes use only `web;auth;verified`; the other 345 have additional Tenant/Workspace/module/throttle middleware.
- **75** routes without standard `auth` or `api.token` use alternate AI-session, guest, public, signed-callback, DevTools, health or private-storage boundaries as classified above.
- Laravel-generated private storage GET/PUT routes are signed and scoped by the private `local` disk configuration. They are not arbitrary unauthenticated file endpoints.
- Runtime inventory confirms route resolution and middleware attachment, not every service-level Permission/Policy branch.

## Verification status

- Identity/Workspace controllers, services, policies/middleware, role resolver/catalog, dynamic Permission registry, EntitlementService and workspace lifecycle services were reviewed.
- Exact source `d75d624`: MySQL 8.4 migrations + complete Laravel suite + rollback/reapply **passed**; SQLite full PHPUnit, purchase receipt, workflow regression and migration rollback/reapply **passed**; Static Quality and OpenAPI lint **passed**; dependency security audit **passed**.
- Frontend contract suite completed **587/624 passed, 37 failed**. None of the three mission-owned Auth/Settings contracts failed. Remaining failures are in parallel Announcements, Assistant4, CoreWorkspace, Dashboard, DesignSystem, Financial, PersianCalendar, PersonalFinance, SPA, SharedOperations and WorkstreamThree suites.
- A separate frontend build probe on exact source `d75d624` completed successfully: PHP/frontend dependencies installed, Wayfinder generated and `npm run build` finished in 32.95s. The main tests workflow skipped its build step only because the global Frontend contract step failed.
- Runtime route inventory artifact `17688540535` at route-definition snapshot `71adb14080b0c23f8b48ffb8dc4fb1e461476f27` is current because no later route definition files changed: 748 runtime routes, zero unresolved Controller/method references, 416 browser Workspace routes and 27 token API Workspace routes (443 total).
- Dynamic Workspace Permission definitions are scoped and assignable to roles, but each consumer service must still explicitly enforce its key. This matrix does not claim that arbitrary custom keys automatically protect every business action.
- No local PHP/PHPUnit/MySQL/frontend build was run in this remote-only session.

## Latest continuation inventory — 2026-12-23

This section supersedes earlier route inventory counts in this document.

- Latest usable runtime inventory: artifact `17688540535`, route-definition snapshot `71adb14080b0c23f8b48ffb8dc4fb1e461476f27`; no route definition files changed after this snapshot.
- **748** runtime Laravel routes; **0** unresolved Controller/method references.
- **416** browser Workspace routes across **47** controller classes; all carry `auth`, and **363** also carry `verified`.
- **27** versioned token API Workspace routes across two controllers; all carry `api.token` plus an `api.scope:...` check.
- Total in those browser/API Workspace route groups: **443** (416 + 27), correcting earlier estimate 449.
- **71** browser Workspace routes have only the generic `web;auth;verified` tuple and rely on controller/service authorization checks; the remaining 345 carry additional Tenant/Workspace/module/throttle middleware.
- **75** routes without the ordinary `auth` or `api.token` alias use alternate boundaries: 39 AI session-auth routes, 18 public/callback/tracking endpoints needing endpoint-specific review, 12 guest-only auth flows, two Inertia DevTools authorizer routes, one signed SMS callback, one health probe and two Laravel-generated private local-storage routes.
- Laravel 13's two storage routes derive from the `local` disk configured at `storage/app/private` with `serve=true`; private GET requires a valid signature and upload PUT requires `upload=true` plus a valid relative signature. These are not arbitrary anonymous file endpoints.
- The inventory confirms runtime route resolution and middleware attachment, not every service-level Permission/Policy decision.
- Dynamic Permission definitions are now available per exact Tenant + Workspace. They can be assigned to scoped custom roles and audited, but each actual business action must explicitly enforce its intended custom key on the server.

## Continuation refresh — 2026-12-23

- Current inventory snapshot remains artifact `17688540535` at route source `71adb14080b0c23f8b48ffb8dc4fb1e461476f27`: 748 routes, zero unresolved Controller/method references, 416 browser Workspace routes and 27 token API Workspace routes (443 total). No route definitions changed after that snapshot.
- Current dynamic Permission implementation remains scoped by exact Tenant + Workspace composite identity; definitions are audited, role assignment is scoped, referenced deletion is denied, malformed stored grants fail closed.
- Every concrete business consumer must explicitly enforce its dynamic key on the server. A definition by itself does not grant application-level access to an arbitrary feature.

## Dynamic Workspace Permission definitions

- `workspace_permission_definitions` stores unique `workspace.custom.{code}` keys scoped to the exact Tenant + Workspace composite identity.
- No per-Workspace definition-count quota is configured (a regression test creates 41 definitions successfully). The `code` identifier is limited to 40 characters. The service locks the Workspace and rechecks the enabled account, active Tenant membership, active Workspace owner/Admin status and writable entitlement before create/delete.
- Custom definitions may be assigned through scoped custom-role create/update/copy flows and are included in audit events. Deletion is blocked while referenced; malformed stored role grants fail closed.
- Creating a key and assigning it to a role does not automatically protect an arbitrary business action. Every consuming controller/service must explicitly check the custom key; existing service permissions and entitlements remain authoritative until then.

## Exact validation status — source `d75d624`

- SQLite full suite, purchase receipt integrity, workflow regressions and SQLite migration rollback/reapply: **success**.
- MySQL 8.4 migrations, complete Laravel PHPUnit suite and MySQL rollback/reapply: **success**.
- Static Quality, OpenAPI lint and dependency security audit: **success**.
- Frontend contracts: **587/624 pass, 37 failures**. The mission-owned Auth/Settings contracts pass; all remaining failures are in parallel workstreams.
- Frontend build: skipped because the Frontend contract suite is not globally green.
