# Identity, Access and Workspace Governance — Development Checkpoint

**Status: IN PROGRESS — not ready for local handoff.**

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Mission branch: `feature/lenya-identity-access-governance`
- Original base ref: `development`
- Original base commit: `abdd55484c8502d63508554e6a93f324cce50d04`
- Implementation HEAD before this checkpoint documentation commit: `4e7b232dd365471b1af325335f6c59c526b102fd`
- Latest observed `origin/development`: `af5ec36b8e35fe335ab7801833c5f256bc5f5c4e`
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Comparison at this snapshot: branch is 68 commits ahead and 15 behind current development; merge base remains `abdd55484c8502d63508554e6a93f324cce50d04`.
- No rebase, merge, cherry-pick, PR creation, release, or update to `development`/`main` has occurred.
- Because `development` advanced independently, keep this mission branch isolated. Do not reconcile the histories without explicit owner approval.

## Architecture found at mission start

Existing capabilities were reused rather than rebuilt:

- Identity records and relations: `User`, `Tenant`, `Workspace`, `WorkspaceRole`, `WorkspaceInvitation`, `WorkspaceOwnershipTransfer`, `BranchMembership`.
- Independent membership status in `tenant_user`, `workspace_user`, and `branch_memberships`; main-account `users.disabled_at`.
- Central `WorkspacePermission`, `WorkspacePermissionCatalog`, and `WorkspaceAuthorization`.
- Built-in roles `owner`, `admin`, `manager`, `member`; custom role permissions stored per exact Tenant/Workspace scope.
- Custom-role database triggers protect assigned role definitions and prevent role-key use outside the exact Workspace/Tenant.
- `EntitlementService` enforces Workspace, member, and Branch plan limits.
- Invitation creation/acceptance/decline/revoke/resend with hashed invitation tokens.
- Ownership-transfer request/accept/decline/cancel/expiry with transactions and row locks.
- Workspace archive/restore preserving data.
- Append-only audit-event infrastructure.
- No resolver permission cache was found; permissions are loaded in the active Tenant/Workspace scope. Cache invalidation was not added because there is no resolver cache to invalidate.

## Delivered

### 1. Custom Workspace roles

- Added authorized editing for an unused custom role.
- An assigned role remains immutable while any membership or invitation references it, preventing silent privilege changes. The UI offers a copy workflow for creating a replacement role.
- Added PATCH route `workspaces.roles.update`.
- Added member/invitation assignment counts and safe edit/delete affordances.
- Permission names are normalized against the central catalog; reserved platform/Workspace administration permissions cannot be assigned to custom roles.
- Custom-role creation/editing checks that the acting manager's effective role grants the requested permissions.
- Audit records capture before/after role name and permission-key snapshots.

### 2. Tenant member lifecycle

- Added owner-only Tenant member screen at `GET /tenant/members`.
- Added `PATCH /tenant/members/{user}/status` for suspending/restoring ordinary Tenant members.
- Only an active Tenant owner can change a member; self-management and owner memberships are protected.
- A disabled main account cannot be reactivated through Tenant membership restoration.
- Tenant suspension/restoration changes only `tenant_user.status`; Workspace and Branch membership rows and their history remain independent.
- Access to the Tenant and its workspaces is blocked while Tenant membership is inactive; a restoration can make the still-active Workspace membership effective again.
- Before/after status changes are recorded in the append-only audit log. Audit workspace selection supports Tenants with no personal Workspace by falling back to a Workspace in the same Tenant.
- UI includes account state, Workspace counts, and suspend/restore actions; strings were added in all five current locales.

### 3. Disabled-account, Tenant membership and API safeguards

- Public API token authentication rejects disabled users and requires active Tenant and Workspace membership, an unarchived token Workspace, matching route Workspace and the required token scope.
- API token administration requires an active Tenant membership.
- Web middleware continues to reject disabled accounts and resolves only active Tenant membership.
- Central Workspace authorization now independently rejects disabled accounts, requires active Tenant context, active Tenant/Workspace membership, effective permission and write entitlement.
- Invitation acceptance cannot silently reactivate an inactive Tenant membership. A new Tenant membership is created only when no prior Tenant membership row exists.
- Ownership-transfer request and acceptance require an enabled target account and active Tenant/Workspace membership.
- Subscription plan change/cancellation requires an active Tenant owner membership.
- Personal-finance entitlement and workspace aggregation require active Tenant owner/member identity.
- Financial-account authorization now rechecks active Tenant membership explicitly.

### 4. Cross-module active Tenant enforcement

Active Tenant membership checks were added to the relevant access paths of:

- Shared operations.
- Gaming, hospitality, restaurant and manufacturing.
- Webhook and SMS administration.
- Data import/export, including background job owner revalidation.
- Personal finance aggregation and financial-account access.
- Subscription plan changes and cancellation.
- Tax invoice fiscal-memory, credential and submission write services; lifecycle-revision service calls the central Workspace authorization guard.

The branch/Workspace-specific permission and scope checks remain in place; Tenant status is an additional boundary rather than a replacement for them.

### 5. Account data safety

- Physical account deletion eligibility considers inactive and active Tenant membership rows, Branch membership history and Tenants created by the user.
- No shared Workspace, financial, audit or Branch data is deleted as part of the new guard.
- This is a conservative deletion guard, not a complete account export/anonymization/retention workflow.

### 6. Documentation

- Updated `docs/security/access-control-matrix.md`.
- Added `docs/security/identity-route-permission-matrix.md`.
- Added this mission checkpoint and an append-only continuation entry to `docs/DEVELOPMENT_CHECKPOINT.md`.

## Files changed relative to the original branch base

- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Http/Controllers/Tenancy/TenantMembersController.php`
- `app/Http/Controllers/Workspaces/WorkspaceMembersController.php`
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `app/Services/DataExchange/DataExportService.php`
- `app/Services/DataExchange/DataImportService.php`
- `app/Services/Financial/PersonalFinanceWorkspaceScope.php`
- `app/Services/Gaming/GamingCenterService.php`
- `app/Services/Hospitality/HospitalityService.php`
- `app/Services/Integrations/ApiTokenService.php`
- `app/Services/Integrations/SmsService.php`
- `app/Services/Integrations/WebhookService.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Operations/SharedOperationsService.php`
- `app/Services/Restaurant/RestaurantService.php`
- `app/Services/Subscriptions/ChangeSubscriptionPlan.php`
- `app/Services/Subscriptions/EntitlementService.php`
- `app/Services/Subscriptions/ManageSubscriptionCancellation.php`
- `app/Services/Tax/ApproveTaxCredential.php`
- `app/Services/Tax/ApproveTaxFiscalMemory.php`
- `app/Services/Tax/ApproveTaxInvoiceProviderSchema.php`
- `app/Services/Tax/AssignTaxInvoiceSubmissionFiscalMemory.php`
- `app/Services/Tax/CreateSalesTaxInvoiceSnapshot.php`
- `app/Services/Tax/CreateTaxFiscalMemory.php`
- `app/Services/Tax/CreateTaxInvoiceLifecycleRevision.php`
- `app/Services/Tax/DisableTaxCredential.php`
- `app/Services/Tax/RegisterTaxCredential.php`
- `app/Services/Tax/SubmitTaxFiscalMemoryForReview.php`
- `app/Services/Tenancy/ManageTenantMembers.php`
- `app/Services/Workspaces/ManageWorkspaceRoles.php`
- `app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php`
- `app/Services/Workspaces/TransferWorkspaceOwnership.php`
- `app/Support/Financial/FinancialAccountAuthorization.php`
- `app/Support/Workspaces/WorkspaceAuthorization.php`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/IDENTITY_ACCESS_GOVERNANCE_CHECKPOINT.md`
- `docs/security/access-control-matrix.md`
- `docs/security/identity-route-permission-matrix.md`
- `resources/js/lib/locale.ts`
- `resources/js/pages/tenancy/members/index.tsx`
- `resources/js/pages/workspaces/index.tsx`
- `resources/js/pages/workspaces/members/index.tsx`
- `routes/web.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/Tenancy/TenantMembershipLifecycleTest.php`
- `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`

## Migrations, routes and data effects

- New migrations: none.
- Migrations executed: none.
- Destructive data operations: none.
- Added routes:
  - `GET /tenant/members` — `tenant.members.index`
  - `PATCH /tenant/members/{user}/status` — `tenant.members.status`
  - `PATCH /workspaces/{workspace}/roles/{roleKey}` — `workspaces.roles.update`
- No existing public API endpoint was removed or changed by this continuation.

## Tests authored — not executed

- Workspace custom-role edit, immutability, reserved-permission rejection, audit snapshot and authorized PATCH route.
- Public API token rejection for disabled account and inactive Tenant membership.
- Account deletion guard for inactive Tenant membership history.
- Workspace invitation cannot implicitly reactivate suspended Tenant membership.
- Ownership-transfer target checks and cancellation after Tenant access revocation.
- Tenant member suspend/restore, retained Workspace membership history, audit, owner protection, disabled-account guard, blocked Workspace operations and suspended-owner billing restrictions.

**Truthful verification status:** none of the above tests has been run. PHPUnit, TypeScript, frontend suite, Pint, PHPStan, route:list audit, MySQL/SQLite migration/concurrency checks, security scan, CI and production build remain pending. No success claim is made.

## Remaining work / risks

1. Route inventory is not yet exhaustive. The route matrix records reviewed route groups and critical routes, but is not a complete registered-route-to-middleware/controller/service reconciliation.
2. Remaining service/controller paths outside the audited high-risk modules still need review for active Tenant/Workspace/Branch membership and privilege escalation.
3. Account export/anonymization/retention workflow is not implemented. No legal retention period has been assumed. Existing physical deletion is blocked when historical Tenant/Branch/created-Tenant references remain.
4. Review branch access and role behavior across all operational modules after Tenant suspension/restoration, including restored access, stale tokens and existing sessions.
5. Final test phase must execute the actual SQLite/MySQL suite and concurrency tests, route permission coverage, API scope and Tenant isolation checks, frontend tests/typecheck, PHP formatting/static analysis and production build. Fix only evidenced failures; never weaken assertions.

## Next precise action

Continue the route-to-authorization inventory and the account data lifecycle review on `feature/lenya-identity-access-governance`. Then complete remaining defensive service gaps. Run tests only after the development scope is complete, and record exact results. Preserve `main` and `development`; never merge without explicit separate authorization.
