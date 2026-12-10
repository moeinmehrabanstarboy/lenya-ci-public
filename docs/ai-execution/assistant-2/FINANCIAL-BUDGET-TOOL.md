# Read-only Tool — Financial Budgets

- Tool: `finance.budgets.read@1.0.0`
- Service: `App\Services\Financial\ListWorkspaceBudgets`
- Permission: `finance.view`
- Allowed built-in roles: `owner`, `admin`
- Read-only; no Approval required.
- Output returns up to 50 budgets with target/actual values, currency, dates and active status.
- The current service version in this branch does not apply branch membership filtering. The AI Tool therefore explicitly restricts availability to Workspace owners and administrators. Do not remove this role restriction until the service provides and tests branch-scoped output.
- The service owns calculations and data queries; the AI provider only maps its output to a bounded, strict DTO.
