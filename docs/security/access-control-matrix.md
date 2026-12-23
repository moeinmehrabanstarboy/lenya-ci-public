# Lenya Access-Control Matrix

This matrix documents the authorization behavior implemented by the Core Platform. It is a review aid, not a replacement for the service-level authorization checks and feature tests. Every permission is checked server-side; Inertia capability flags are presentation hints only.

## 1. Tenant boundary

| Actor / state | Allowed actions | Enforcement |
|---|---|---|
| Tenant owner | Provision a business Workspace and manage the Tenant subscription | The active Tenant must match; owner role is checked under the Tenant membership lock; subscription entitlement is checked in the same transaction |
| Tenant member | Enter only Tenants in which the user has a Tenant membership | Tenant switching resolves membership before changing session context |
| User without membership in the active Tenant | No Tenant-owned resource access | Tenant-scoped queries and authorization fail closed |
| User with inactive Tenant membership | No access to that Tenant or its Workspace/Branch resources | Active `tenant_user.status` is required when resolving the current Tenant and in protected service boundaries |
| User with inactive Workspace membership | No access through that Workspace | Active `workspace_user.status` is required on protected paths |
| User with inactive Branch membership | No access through that Branch membership | Active `branch_memberships.status` is required on branch-scoped paths |

The `tenant_user`, `workspace_user`, and `branch_memberships` pivots each carry an independent membership status. Tenant suspension does not erase Workspace or Branch membership history; active Tenant membership is required before that lower-level history can be used. The active Tenant context is cleared at the beginning and end of each request.
Active Tenant owners can view the Tenant member directory and suspend or restore ordinary Tenant members through `GET /tenant/members` and `PATCH /tenant/members/{member}/status`. The service rechecks the persisted owner account and Tenant membership under row locks. Self-management and owner memberships are protected, and a disabled main account cannot be restored through Tenant membership management. Status changes update only `tenant_user.status`; Workspace and Branch membership history is preserved and the before/after status is appended to the audit log.


### Service-level identity enforcement

The active Tenant membership and enabled-account checks are also revalidated at service boundaries, not only in request middleware:

- Workspace authorization and financial-account authorization reject disabled accounts and inactive Tenant memberships even if an in-memory User object or Workspace pivot is stale.
- Membership administration rejects adding, reactivating, granting additional permissions to, or transferring a Branch/Workspace member whose main account is disabled or whose Tenant membership is inactive.
- Operations, procurement, Store catalog, manufacturing, gaming, hospitality, restaurant, rental, projects, industry workflows, payroll and Loyalty services require the actor's enabled account and active Tenant membership.
- API-token administration, webhook/SMS administration, import/export request creation and background job owner revalidation require an enabled account and active Tenant membership.
- Subscription plan changes and cancellation revalidate the enabled account and active Tenant-owner membership inside the Tenant/account lock transaction.
- Tax invoice fiscal-memory, credential, assignment, provider-schema, snapshot, review and lifecycle-revision write services call `WorkspaceAuthorization::assertCanManage` with the exact `tax_invoices.manage` permission after resolving the locked Workspace. Credential registration performs the identity/entitlement check before calling the external key provider and repeats it after locking the Workspace.
- Public API token authentication independently checks enabled account state, active Tenant and Workspace membership, Workspace-bound token, matching route Workspace, and token scope. The token Tenant ID is carried into `RequireApiScope`; scope authorization fails closed when the Tenant/Workspace context is missing or the active Tenant differs.
- FinancialAccountAuthorization independently verifies the persisted account is enabled, the Tenant membership is active, and the Workspace membership is active before resolving finance permissions. An active lower-level Workspace pivot cannot bypass a suspended Tenant membership.

These controls are defense in depth; they do not replace module-specific role, branch, plan entitlement, provider approval or business-state rules.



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

`*` Admin can manage regular Workspace members and custom roles, but cannot grant, manage, or remove another Admin. Only the Workspace owner may grant or manage the Admin role. Neither Admin nor Manager may transfer or modify Workspace ownership. The reserved `owner` role cannot be assigned through member updates or invitations; only the recipient's acceptance of a pending ownership transfer can grant it.

A Tenant owner and a Workspace owner are different authority boundaries. Tenant-level subscription and business-Workspace provisioning checks are not inferred from a Workspace role. Ownership-transfer acceptance and decline both revalidate the intended recipient's persisted account state and active Tenant membership under the service transaction; acceptance additionally checks the current sender and recipient before changing either role. MySQL/MariaDB triggers reserve Workspace Owner promotion/demotion for the validated transfer state machine, block direct active-Owner and pending-recipient removal, make Tenant membership roles provision-only, protect Tenant Owner status, and prevent Tenant membership deletion while Workspace history exists. The transfer row itself is append-only after its terminal transition, and its composite Workspace foreign key is `RESTRICT` across database drivers so a Workspace cascade cannot erase transfer evidence.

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

Only an active Workspace Owner or Admin can create and delete custom roles. Creation validates permission keys against the central catalog. An assigned role cannot be deleted while referenced by Workspace memberships or invitations. Database triggers protect assigned-role integrity against direct SQL edits. Unknown, cross-Tenant, cross-Workspace, or missing-context custom-role lookups return no permissions.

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
7. Workspace ownership is a separate authority boundary: built-in `owner` cannot be granted by normal member edits or invitations; a live transfer requires an enabled, active Tenant/Workspace recipient and the only active owner. Removing or suspending a pending recipient cancels and audits their request in the same transaction. MySQL/MariaDB triggers reject owner assignment outside a pending transfer and protect active owner membership from direct deactivation or deletion.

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

### Account data export boundary

- `GET /settings/privacy/export` is authenticated, requires recent password confirmation through `RequirePassword`, and is throttled to two requests per minute.
- The JSON export is scoped to the authenticated account: profile metadata, Tenant membership history, Tenant ownership/creator references, Workspace membership history, Branch membership history, and allowlisted structured usage events only when analytics consent is active.
- Analytics export is bounded to 10,000 rows and includes total/exported counts plus a truncation flag. Session fingerprints and arbitrary event properties are never included.
- The response uses a streamed download with `Cache-Control: no-store, private` and `X-Content-Type-Options: nosniff`.
- Passwords, reset/API tokens, session identifiers, 2FA secrets/recovery codes, private/shared AI conversation content, shared operational/financial records and audit metadata are excluded to avoid disclosing other people’s data.
- This feature is a scoped identity-data export, not full data portability or an erasure/anonymization workflow. Physical account deletion remains blocked while any Tenant, Workspace or Branch membership history exists, or while the user created or is recorded as the personal owner of a Tenant. The guard reads retained rows regardless of active/inactive status and serializes deletion against new foreign-key-backed membership records; no legal retention period is assumed.

### AI conversation, memory and request access boundaries

- `ConversationAccess` denies all conversation history to disabled accounts. Workspace conversations additionally require active Tenant and Workspace membership; a suspended Tenant member retains access only to separately scoped private conversations.
- `AiWorkspaceAccess` requires an enabled account and active Tenant/Workspace membership before reading or managing Workspace knowledge sources and retrieval.
- `MemoryService` rechecks persisted account state for every private and Workspace memory operation. Private memory remains separate from Workspace memory, but neither is available to a disabled account.
- AI request status polling and cancellation resolve the owning conversation on every request. A previously known request ID cannot bypass a subsequent Tenant suspension or account disable.
- The AI web route group also passes through `EnsureAccountIsActive`; the service checks provide defense in depth for stale user models and direct service/controller calls.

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

