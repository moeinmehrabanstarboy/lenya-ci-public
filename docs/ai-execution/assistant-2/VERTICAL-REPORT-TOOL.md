# Read-only Tool — Vertical Operational Reports

- Tool: `vertical.report.read@1.0.0`
- Service: `App\Services\Workspaces\BuildVerticalOperationalReport`
- Verticals: `store`, `restaurant`, `gaming`, `hospitality`
- Tool permission: `workspace.view`; the underlying service then enforces the exact vertical permission and branch membership/scope.
- Restaurant, gaming and hospitality require a branch ID. Store may report across branches the service authorizes.
- Date range defaults to the last 30 days and is capped at 366 days.
- Output is a reduced report DTO with metrics, permitted financial totals and daily trend. Raw detail rows, guest data, report URLs and internal details are omitted.
- The service owns all source queries, role checks and branch filtering. This adapter does not query vertical tables itself.
