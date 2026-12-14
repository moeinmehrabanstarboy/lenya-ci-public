# Workspace operational read tools — v1

This document records the read-only integrations owned by Assistant 2.

## Inventory

The registry exposes two vertical-aware aliases:

- \`store.inventory.read\` — requires \`store.view\`.
- \`operations.inventory.read\` — requires \`operations.view\`.

Both use the existing \`SharedOperationsService::pageData(..., 'inventory')\` service. They do not query or mutate stock tables independently. The service remains responsible for tenant, workspace, branch-membership and vertical authorization.

The response is bounded to 100 warehouses and the first 20 stock-balance rows. It includes product and warehouse names, SKU, on-hand, reserved and available quantities, plus total counts and a truncation flag. It excludes customer/supplier records, financial accounts, cash shifts, credentials and unrelated operational records loaded by the shared page-data service.

## Tax invoice submission status

- \`workspace.tax.submissions.read\` — requires \`tax_invoices.view\`.
- Results are scoped to the active tenant and workspace.
- Owner/admin roles receive workspace-wide results; other roles are restricted to active branch memberships, matching the tax invoice page's branch visibility rule.
- The response contains status counts and up to 30 recent submission operational summaries.
- Taxpayer identifiers, terminal/economic identifiers, invoice UIDs, payloads, certificates, snapshots, credentials and source document IDs are never returned.

## Shared guarantees

- All tools are read-only and do not require action approval.
- Unknown and unauthorized tools fail closed.
- The registry applies the existing role/permission guard before provider execution.
- The active tenant/workspace must match the trusted request context.
- Output is validated against a bounded schema before returning to the caller.
- Business mutations remain available only through the existing preview → explicit approval → execution lifecycle.

## Payroll run status

- \`workspace.payroll.runs.read\` — requires \`payroll.view\` and delegates branch visibility to \`PayrollAuthorization::branchScope\`.
- Exposes run status, period metadata, branch label and employee count only.
- Does not expose employee names, contract information, salary, gross/net compensation, tax or insurance amounts, or payroll calculation snapshots.
- The API returns up to 20 runs plus aggregate run-status counts.


## Branch staff roster

- \`workspace.branch.staff.read\` — requires \`branches.view\` and delegates exact branch visibility to \`ManageBranchMembers::listing\`.
- Branch identifiers are resolved only within the trusted active Tenant and Workspace, and only active branches are accepted.
- Workspace users with \`members.view\` or \`branches.manage\` retain the existing service's workspace-level visibility. Other users must have an active membership in the requested branch or be an authorized organization manager.
- The response is limited to 20 active staff entries and includes only display name, branch role, membership status and default-branch flag.
- User IDs, email addresses and other account/contact fields are deliberately excluded from the model-visible DTO.
- This is a read-only tool; it does not add, remove, transfer or modify staff.

## Store product catalogue

- `store.catalog.products.read` — requires `operations.view` and delegates tenant/workspace membership checks to `StoreCatalogExtensionService::listCatalogProducts`.
- Searches the shared product catalogue by product name, SKU or barcode; supports status/type filters and stable name/SKU/newest ordering.
- Defaults to active products and returns inactive products only when explicitly requested.
- Pagination is capped at 25 products per response and 1,000 pages.
- The model-visible DTO contains only product ID, display name, SKU, barcode, type, unit, inventory-tracking flag and status.
- It does not expose arbitrary product attributes, costs, price-list values, stock balances, customer/supplier records or catalogue event metadata. Use the existing inventory tool for branch-authorized quantities.
- The product catalogue is workspace-wide; inventory balances remain subject to the existing branch visibility rules.

## Workspace branch directory

- \`workspace.branches.read\` — requires \`branches.view\` and repeats the official \`WorkspaceAuthorization::assertCanManage(..., 'branches.view')\` gate.
- The query is limited to the organization belonging to the active Tenant and Workspace; another Workspace's branches are never included.
- The response is capped at 100 branches and includes only branch ID, name, code, province, city, status and main-branch flag.
- Phone, email, street address, postal code and other contact details are excluded from the model-visible DTO.
- This read-only directory helps the assistant resolve a user's branch name to a valid branch ID for approved forms/actions. It cannot change branch data.
