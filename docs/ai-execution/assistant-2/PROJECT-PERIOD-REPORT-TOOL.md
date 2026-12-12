# Project Period Report Tool — v1

## Definition

- Tool key: `projects.period.report.read`
- Version: `1.0.0`
- Operation: read-only; no Action approval is required.
- Existing domain service: `App\Services\Projects\ProjectAccountingService::periodReport`.
- Required permissions: both `projects.view` and `finance.view`.
- Scope: trusted active Workspace; the domain service limits branch-scoped members to their active branch memberships.
- Input: required ISO date strings `starts_on` and `ends_on`; the interval must be ordered and no longer than 366 days.
- Output: at most 50 project rows, with a `total` count and `truncated` indicator.

## Data contract

Each project row contains only its project ID, code, title, currency, recorded income, recorded expenses and calculated profit. Decimal values are normalized to four places. The existing project service requires every project's currency to match the Organization base currency within the Workspace. The DTO keeps the currency on every row and does not calculate a combined monetary total across projects.

The provider calls the existing `periodReport` method and does not implement its own ledger query, branch membership policy, or financial calculations. The service requires project-view and finance-view authorization and applies its existing branch scope. ToolPermissionGuard independently requires both declared permissions before dispatch.

## Security and operational boundaries

- No user-supplied tenant, workspace or branch identifier is accepted.
- The active Tenant and Workspace are taken from trusted server context.
- No write, journal posting, allocation, or audit mutation occurs during preview.
- Missing finance permission, invalid date ranges, and cross-scope access are rejected.
- The tool response is capped at 50 projects and each field is schema-bounded.
- The underlying domain service currently materializes all grouped project rows for the requested period before the provider caps the returned DTO. The 366-day interval is bounded, but query cost for exceptionally large Workspaces remains a load-test item; the registry's `timeout_ms` is metadata and is not a hard execution deadline.

## Tests

`ProjectPeriodReportReadToolTest` verifies real project ledger allocations, branch-member isolation across two branches, preservation of the Organization base currency on project rows, no combined monetary total or ledger mutation during reads, rejection when finance permission is absent, and reversed/overlong date ranges.
