# Lenya Access-Control Matrix

This matrix documents the authorization behavior implemented by the Core Platform. It is a review aid, not a replacement for the service-level authorization checks and feature tests. Every permission is checked server-side; Inertia capability flags are presentation hints only.

## 1. Tenant boundary

| Actor / state | Allowed actions | Enforcement |
|---|---|---|
| Tenant owner | Provision a business Workspace and manage the Tenant subscription | The active Tenant must match; owner role is checked under the Tenant membership lock; subscription entitlement is checked in the same transaction |
| Tenant member | Enter only Tenants in which the user has a Tenant membership | Tenant switching resolves membership before changing session context |
| User without membership in the active Tenant | No Tenant-owned resource access | Tenant-scoped queries and authorization fail closed |
| User with inactive Workspace membership | No access through that Workspace | Active `workspace_user.status` is required on protected paths |
| User with inactive Branch membership | No access through that Branch membership | Active `branch_memberships.status` is required on branch-scoped paths |

The current `tenant_user` pivot does not have an active/inactive status field. Workspace and Branch revocation are represented by their respective membership status fields. The active Tenant context is cleared at the beginning and end of each request.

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
| Operations / inventory | `operations.view`, `operations.manage` |
| Restaurant | `restaurant.view`, `restaurant.manage` |
| Gaming | `gaming.view`, `gaming.manage` |
| Store | `store.view`, `store.manage` |
| Hospitality | `hospitality.view`, `hospitality.manage` |
| Reports | `reports.view` |

The following capabilities are reserved to built-in roles and cannot be granted by a custom role: `workspace.manage`, `members.manage`, `audit.view`, and `subscription.manage`. Granting a `*.manage` permission automatically includes its matching `*.view` permission where the catalog defines one.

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
