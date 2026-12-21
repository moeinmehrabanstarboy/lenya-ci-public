# Lenya Access-Control Matrix

This matrix documents the authorization behavior implemented by the Core Platform. It is a review aid, not a replacement for the service-level authorization checks and feature tests. Every permission is checked server-side; Inertia capability flags are presentation hints only.


## 1. Tenant boundary

| Actor / state | Allowed actions | Enforcement |
|---|---|---|
| Tenant owner | Provision a business Workspace and manage the Tenant subscription | The active Tenant must match; owner role is checked under the Tenant membership lock; subscription entitlement is checked in the same transaction |
| Tenant member | Enter only Tenants in which the user has a Tenant membership | Tenant switching resolves membership before changing session context |
| User without membership in the active Tenant | No Tenant-owned resource access | Tenant-scoped queries and authorization fail closed |
| User with inactive Tenant membership | No access to that Tenant or its workspaces | Active `tenant_user.status` is required when resolving the current Tenant and on public API token authentication |
| User with inactive Workspace membership | No access through that Workspace | Active `workspace_user.status` is required on protected paths |
| User with inactive Branch membership | No access through that Branch membership | Active `branch_memberships.status` is required on branch-scoped paths |

### Account identity export and retention boundary

- `GET /settings/privacy/export` requires recent password confirmation and is rate-limited. It exports only the authenticated user's profile metadata, Tenant/Workspace/Branch membership history, created Tenant references and consented structured analytics event metadata.
- The export omits session fingerprints, arbitrary analytics properties, audit metadata, AI conversation contents, shared Workspace operational/financial records, passwords, tokens and 2FA secrets/recovery material. The JSON response is marked `no-store` and `nosniff`.
- This is an identity-and-membership export, not a certified comprehensive data-subject export or erasure service. Account anonymization and legal retention policy remain deferred; no shared Workspace data is deleted.

### Tenant membership lifecycle

- Tenant owners can view active and inactive Tenant membership records through `GET /tenant/members`.
- `PATCH /tenant/members/{user}/status` allows an active Tenant owner to suspend or restore a regular Tenant member. Tenant owner rows and self-management are protected.
- The operation changes only `tenant_user.status`. Workspace and Branch membership rows remain as historical, independent state; Tenant suspension blocks their use through the active Tenant context. Restoration can make previously active Workspace membership effective again.
- A disabled main account cannot be restored through Tenant membership management. The main account's `users.disabled_at` state must be resolved separately.
- No physical removal of a Tenant member or Workspace/Branch data occurs through this interface. Status changes are recorded in the append-only audit log.

The `tenant_user`, `workspace_user`, and `branch_memberships` pivots each carry an independent membership status. A disabled main account is rejected by the web account middleware and by public API token authentication. The active Tenant context is cleared at the beginning and end of each request.

## 2. Built-in Workspace roles

The matrix describes the centralized built-in capability catalog. A protected operation may impose additional constraints such as resource ownership, branch membership, organization scope, plan entitlement, or a recent password confirmation.

| Capability | Owner | Admin | Manager | Member |
|---|:---:|:---:|:---:|:---:|
| `workspace.view` | ✓ | ✓ | ✓ | ✓ |
| `workspace.manage` | ✓ | ✓ | — | — |
| `members.view` | ✓ | ✓ | — | — |
| `members.manage` | ✓ | ✓* | — | — |
| `branches.view` | ✓ | ✓ | ✓ | ✓ |
| `branches.manage` | ✓ | ✓ | — | — |
| `finance.view` | ✓ | ✓ | ✓ | — |
| `finance.manage` | ✓ | ✓ | ✓ | — |
| `operations.view/manage` | ✓ | ✓ | ✓ | view |
| `restaurant.view/manage` | ✓ | ✓ | ✓ | view |
| `gaming.view/manage` | ✓ | ✓ | ✓ | view |
| `store.view/manage` | ✓ | ✓ | ✓ | view |
| `hospitality.view/manage` | ✓ | ✓ | ✓ | view |
| `reports.view` | ✓ | ✓ | ✓ | — |
| `audit.view` | ✓ | ✓ | — | — |
| `subscription.manage` | ✓ | — | — | — |

`*` Admin can manage regular Workspace members and custom roles, but cannot grant, manage, or remove another Admin. Only the Workspace owner may grant or manage the Admin role. Neither Admin nor Manager may transfer or modify Workspace ownership.

A Tenant owner and a Workspace owner are different authority boundaries. Tenant-level subscription and business-Workspace provisioning checks are not inferred from a Workspace role.

## 3. Custom Workspace roles

Custom roles are resolved from the exact `tenant_id + workspace_id + role_key` tuple and require the matching active Tenant context.

| Custom permission group | Assignable keys |
|---|---|
| Workspace | `workspace.view` |
| Members | `members.view` |
| Branches | `branches.view`, `branches.manage` |
| Finance | `finance.view`, `finance.manage` |
| Payroll | `payroll.view`, `payroll.compensation.view`, `payroll.manage` |
| Cheques and banking | `cheques.view`, `cheques.manage` |
| Operations / inventory | `operations.view`, `operations.manage` |
| Restaurant | `restaurant.view`, `restaurant.manage` |
| Gaming | `gaming.view`, `gaming.manage` |
| Store | `store.view`, `store.manage` |
| Hospitality | `hospitality.view`, `hospitality.manage` |
| Reports | `reports.view` |

The following capabilities are reserved to built-in roles and cannot be granted by a custom role: `workspace.manage`, `members.manage`, `audit.view`, and `subscription.manage`. Granting a `*.manage` permission automatically includes its matching `*.view` permission where the catalog defines one. The Payroll catalog additionally expands `payroll.manage` to `payroll.compensation.view`, which in turn includes `payroll.view`; custom roles that manage payroll therefore also receive compensation visibility.

Only an active Workspace Owner or Admin can create, edit, copy, and delete custom roles. A role may be edited only while no Workspace membership or invitation references it; assigned-role definitions remain immutable so permission changes cannot silently alter the access of existing members or pending invitees. The UI allows copying an existing role into a new, separately assignable role. Create and edit operations validate permission keys against the central catalog and refuse to delegate a permission the acting role does not hold. Database triggers protect assigned-role integrity against direct SQL edits. Role edits are recorded with before/after names and permission-key snapshots in the append-only Workspace audit log. Unknown, cross-Tenant, cross-Workspace, or missing-context custom-role lookups return no permissions.

## 4. Branch-scoped authority

| Branch role / authority | Effective scope | Restrictions |
|---|---|---|
| Workspace Owner / Admin with `branches.manage` | All authorized branches in that Workspace | Workspace and Tenant checks still apply |
| Custom Workspace role with `branches.manage` | Branch staff management permitted by its Workspace capability | Cannot assign elevated `organization_manager` or `branch_manager` roles |
| `organization_manager` | Branches belonging to the assigned Organization in the same Tenant and Workspace | Cannot act outside that Organization |
| `branch_manager` | The specific Branch with an active membership | Cannot assign elevated organization/branch manager roles or transfer staff outside authorized scope |
| `supervisor`, `employee`, `viewer` | Branch-level access granted by the corresponding operational service | No implicit Workspace-wide or cross-Branch authority |

Supported Branch membership role keys are `organization_manager`, `branch_manager`, `supervisor`, `employee`, and `viewer`. Every Branch membership lookup is scoped by Tenant, Workspace, Branch, user, and active status. A Branch manager is not promoted to Workspace owner or Admin by a Branch assignment.

## 5. Enforcement invariants

1. A route identifier is never an authorization decision. Backend services resolve the target Workspace and Branch inside the active Tenant before reading or mutating data.
2. Every custom-role permission lookup passes the exact Workspace ID. A lookup without it fails closed.
3. Inertia booleans only control presentation. Protected backend operations independently enforce the same capability.
4. Member deactivation or removal deactivates the member's active Branch memberships. Read-only workspaces still allow access reduction and revocation.
5. Business Workspace, member, and Branch creation enforce the current plan quota inside a transaction with the relevant Workspace / Subscription row locks. Downgrade preserves existing records and makes over-quota business Workspaces read-only; it does not delete data.
6. Invitation acceptance rechecks the email binding, invitation state, custom-role validity, write entitlement, and member quota inside the transaction. Only a token hash is stored.
7. Public API token authentication requires an existing, enabled user account, an active Tenant membership, an active Workspace membership, an unarchived Workspace, a matching Workspace-bound token, and the required token scope. An inactive Tenant pivot is not treated as valid merely because its row remains for history.

### Tenant suspension enforcement across product services

An inactive `tenant_user` row is not treated as sufficient authority merely because the row or a Workspace membership remains present. The following user-facing service boundaries also re-check active Tenant membership or use the central `WorkspaceAuthorization` guard:

- Financial account operations and personal-finance workspace aggregation.
- Shared operations, gaming, hospitality, restaurant, manufacturing, procurement, store catalog, projects, rental, loyalty, payroll and industry-workflow operations.
- Business financial integrations and payroll-compensation visibility scopes.
- Webhook and SMS administration.
- Data import/export requests and background job owner revalidation.
- API token creation/administration and public API token authentication.
- Subscription plan changes and cancellation by Tenant owners.
- Tax invoice credential, fiscal-memory and lifecycle write services.
- Fixed-asset mutations through `WorkspaceAuthorization`.

The central `WorkspaceAuthorization::assertCanManage` now independently rejects disabled accounts, checks the active Tenant context and active Tenant/Workspace memberships, applies the exact Workspace permission, and enforces write entitlement. This is defense in depth; request middleware remains in place.


## 6. Regression evidence

| Boundary | Regression coverage |
|---|---|
| Tenant isolation and spoofed identifiers / bulk writes | `TenantIsolationTest`, `TenantSwitchTest`, `CompositeForeignKeyParentKeyTest` |
| Workspace custom-role and privilege escalation | `WorkspaceRolesTest`, `WorkspacePermissionTest`, `WorkspacePermissionEnforcementTest` |
| Module-specific view/manage separation | `WorkspaceModulePermissionEnforcementTest` |
| Branch membership and revocation isolation | `BranchMembershipIsolationTest`, `BranchMembershipTest`, `WorkspaceMembershipLifecycleTest` |
| Ownership and workspace switching | `WorkspaceOwnershipTransferTest`, `WorkspaceSwitchTest` |
| Invitation privacy, token hashing, and acceptance | `WorkspaceInvitationTest`, `WorkspaceInvitationDeclineTest` |
| Member / Branch quota boundaries | `PlanQuotaTest` |
| Concurrent last-seat / last-Branch quota enforcement on MySQL | `ConcurrentPlanQuotaTest` |
| Sessions, password confirmation, 2FA and sensitive-route limits | `ActiveSessionManagementTest`, `TwoFactorManagementSecurityTest`, `ProductionSessionCookieConfigurationTest`, `SensitiveRouteRateLimitTest`, `ThrottleFortifySensitiveRoutesTest` |

MySQL 8.4 concurrency coverage starts independent Laravel worker processes and races two requests for the final permitted member seat or Branch. The expected invariant is exactly one successful creation and one plan-quota rejection, with the final database count remaining within the limit.

### AI and platform engagement account boundaries

- The AI API route group is mounted under Laravel's `web` middleware and also uses `AiApiSessionAuth`; the `/ai` page uses `web + auth`. `EnsureAccountIsActive` therefore invalidates sessions for disabled users before they reach AI routes.
- `ToolPermissionGuard` rechecks the persisted `users.disabled_at` value and active `tenant_user.status` for both tool visibility filtering and action execution. AI write actions still require the declared Workspace permission and exact active Tenant/Workspace context.
- `ConversationAccess` denies all conversation history for disabled accounts. Workspace conversations require active Tenant and Workspace membership; when a Tenant is suspended, Workspace conversations disappear while the account's separately scoped private conversations remain available.
- `AiWorkspaceAccess` requires an enabled account plus active Tenant and Workspace membership before knowledge sources or retrieval can be read or changed. `MemoryService` independently blocks every private and Workspace memory operation for disabled accounts.
- AI request status polling and cancellation resolve the owning conversation on every request. A previously known request UUID therefore does not bypass a later Tenant suspension or account disable.
- Manual mission submission rejects disabled accounts. Mission review locks subject and reviewer accounts in deterministic ID order; disabled reviewers cannot decide submissions, and disabled recipients cannot receive approval rewards.
- Automatic event mission completion rechecks the account under the user-row lock, so late registration/profile/workspace events cannot award points after account disable.
- Platform reward redemption, Lenya Club game start/submission, XP awards and achievement synchronization all recheck the persisted account state under lock before balance or progress mutation.
- These controls supplement session middleware and are intended to protect service-level calls and stale in-memory User models. They do not erase already-earned mission points, XP, badges, or historical activity.

## 7. Payroll, cheque and financial-data access boundaries

| Capability | Intended access | Enforcement details |
|---|---|---|
| `payroll.view` | Read employee identity, employment status, contract metadata and payroll overview without compensation amounts | `PayrollAuthorization` resolves the active Tenant and Workspace membership. A non-owner/admin is restricted to active Branch memberships. |
| `payroll.compensation.view` | Read salary values, deductions, tax/insurance amounts, payslips, finalized payroll reports and calculation snapshots | Required separately from `payroll.view`. Contract, run, slip, report and snapshot outputs are filtered by the actor's authorized Branch scope. Snapshot downloads are denied without this capability. |
| `payroll.manage` | Create/manage employees, contracts, periods, payroll runs, time-entry review, corrections and statutory-rule drafts/activation | Server-side authorization is performed again for writes, and business Workspace write entitlements are checked. Active membership and Branch access remain mandatory. The permission catalog currently expands this permission to compensation visibility. |
| `cheques.view` | Read cheque register, cheque-book data, reminders and aging information | `ChequeManagementService` resolves the active Tenant/Workspace and filters Branch-visible records. Branch managers cannot read another Branch's cheque. |
| `cheques.manage` | Register cheques/books, change permitted states, transfer holder, settle, reverse settlement, configure working calendar and reminders | Service-level permission and branch checks are applied to each mutation. Settlement/reversal and bank-cheque reconciliation use transactions, exact decimal/currency checks, idempotency/sequence controls and append-only history. |

- Custom cheque roles must explicitly include both module and finance permissions: `cheques.view` requires `finance.view`, and `cheques.manage` requires `finance.manage`. Role creation rejects incomplete combinations rather than granting broader finance permissions silently.
| `finance.view/manage` | View or manage financial accounts, payables/receivables, bank statements, bank reconciliation and cash-flow forecasts | Workspace and Branch filters are applied by the relevant financial services; CSV exports use the same authorized scope as the report. |

### Payroll confidentiality details

- `payroll.view` alone does not grant salary values, deductions, tax amounts, insurance amounts, payslip amounts, or payroll calculation-snapshot downloads.
- `payroll.compensation.view` is checked independently. A user with that permission is still restricted to the branches they are actively assigned to.
- The payroll overview omits compensation fields from Inertia props when the actor lacks compensation access; the server does not merely hide the corresponding UI elements.
- Historical reports and payroll corrections use the Branch recorded on the original payroll run/slip, not a current employee Branch that may have changed later.
- Calculation snapshots are encrypted at rest and hash-checked before streaming. Downloads require the compensation permission and an in-scope slip.
- If a custom role is assigned `payroll.manage`, the current permission catalog also grants compensation visibility automatically. Owners should therefore treat this role as sensitive and assign it only to payroll operators who are allowed to view salary amounts.

### Cheque and bank-record integrity

- Cheque transitions are state-machine constrained; a cheque cannot be marked cleared through a generic status edit. Settlement is performed by the settlement service.
- Cheque settlement allocations and reversal records are tied to the same Tenant and Workspace using composite foreign keys. Reversals append new journal/audit evidence; they do not delete the original settlement history.
- Bank statement import hashes normalized row data and prevents repeat imports from creating duplicate transactions. Matched bank transactions cannot be silently ignored.
- Matching a bank row to a multi-allocation cheque creates immutable reconciliation headers/items. A later cheque settlement reversal does not erase the original bank statement match; reversal transactions are reconciled separately.
- Cheque reminder inbox entries are recipient-specific and Workspace/Branch-scoped. Completing or cancelling a reminder is audited.
- Cash-flow outputs keep currencies separate and apply branch-scoped account balances. Exports must remain private and use formula-injection-safe CSV escaping.

These are documented implementation invariants and test targets, not a security certification. The final review must run the full relevant MySQL and SQLite tests and verify denied cross-Tenant/cross-Branch reads and writes.

