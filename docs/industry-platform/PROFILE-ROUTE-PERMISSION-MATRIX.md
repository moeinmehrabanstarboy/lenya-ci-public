# Workspace Profile Route and Permission Coverage Matrix

This matrix is generated from the current server-owned `WorkspaceProfileCatalog` and `IndustryPackContributionCatalog` definitions on the Industry Platform mission branch. It records route/permission contributions only; it is **not** evidence that each business domain has full feature or vendor parity.

## Current profile map

| Profile ID | Primary module | Required modules | Dashboard entry | Route contribution | Permission contribution | Domain status |
|---|---|---|---|---|---|---|
| `commercial.retail` | `store` | `store`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/store` | No direct route contribution in module catalogue | No direct permission contribution | Existing store/operations foundation; product-level trade/occupational parity incomplete. |
| `commercial.restaurant` | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | No direct route contribution in module catalogue | No direct permission contribution | Existing restaurant and hospitality-adjacent workflow; source-to-route parity incomplete. |
| `commercial.cafe` | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | No direct route contribution in module catalogue | No direct permission contribution | Shares restaurant domain; cafe-specific workflow parity incomplete. |
| `commercial.gaming_center` | `gaming` | `gaming`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/gaming` | No direct route contribution in module catalogue | No direct permission contribution | Dedicated Gaming Center routes/service; deeper source parity and acceptance still required. |
| `commercial.hotel` | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | No direct route contribution in module catalogue | No direct permission contribution | Dedicated hospitality workflow; source parity incomplete. |
| `commercial.guest_house` | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | No direct route contribution in module catalogue | No direct permission contribution | Shares hospitality domain; guest-house-specific parity incomplete. |
| `commercial.rental_goods` | `rental` | `rental`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/rental` | No direct route contribution in module catalogue | No direct permission contribution | Lenya Rental Goods V1 implemented; exact-head CI and browser acceptance pending; vendor parity unverified. |
| `commercial.legacy` | `operations` | `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/operations` | No direct route contribution in module catalogue | No direct permission contribution | Compatibility profile; shared operations only, no dedicated vertical lifecycle. |
| `industrial.factory` | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | No direct route contribution in module catalogue | No direct permission contribution | Existing manufacturing/inventory foundation; formula/operations parity incomplete. |
| `industrial.workshop` | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | No direct route contribution in module catalogue | No direct permission contribution | Shares manufacturing domain; workshop-specific parity incomplete. |
| `industrial.production_unit` | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | No direct route contribution in module catalogue | No direct permission contribution | Shares manufacturing domain; production-unit-specific parity incomplete. |
| `industrial.assembly_unit` | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | No direct route contribution in module catalogue | No direct permission contribution | Shares manufacturing domain; assembly-specific parity incomplete. |
| `contracting.independent` | `projects` | `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/projects` | No direct route contribution in module catalogue | No direct permission contribution | Existing projects/project-accounting foundation; contracting parity incomplete. |
| `contracting.company` | `projects` | `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/projects` | No direct route contribution in module catalogue | No direct permission contribution | Shares projects/project-accounting domain; company-specific parity incomplete. |
| `contracting.project_team` | `projects` | `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/projects` | No direct route contribution in module catalogue | No direct permission contribution | Shares projects/project-accounting domain; team-specific parity incomplete. |

## Contribution validation contract

- Profiles are data-only and server-owned. A manifest cannot introduce an arbitrary executable handler or route name.
- Every declared route contribution is checked against Laravel's registered route names.
- Permission contributions are checked against the server-owned assignable permission catalog.
- Report references must be included among the module's route contributions.
- Branches, members and reports are shared modules; their presence does not imply a vertical-specific route for every profile.
- Profiles that share `restaurant`, `hospitality`, `manufacturing` or `projects` are distinct onboarding choices but reuse one existing domain engine; that reuse must not be reported as separate full domain implementations.
- The Industry Pack manager, versioned install history, entitlement checks and contribution resolver are platform capabilities. They do not automatically complete each occupational workflow.

## Remaining acceptance

1. Add exact route/permission denial tests for every new route group, including owner/admin/manager/member/custom roles and branch-scoped users.
2. Keep the module-to-business workflow matrix synchronized when a new route, permission or report is added.
3. Complete product-level manuals and kit eligibility before claiming Holoo/Spad parity.
4. Mark an occupational profile complete only when lifecycle, data scope, permissions, audit events, reporting and ledger effects have tests and owner acceptance.
