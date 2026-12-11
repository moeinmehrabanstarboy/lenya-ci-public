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
