# Specialized Operations Completion

## Gaming center session management

Gaming stations remain manager-operated. A manager starts and ends sessions from the workspace panel; no direct console, PlayStation, or billiard-table hardware connection is assumed. The end-session contract records the winner and loser for billiard and PlayStation sessions, rejects missing or identical participant names, and stores the result under the active tenant, workspace, branch, and session. Results are immutable and audit logged. Other device types continue to end sessions without a match result.

## Purchase receipt costing

Each received purchase-order line stores a unit-cost and currency snapshot at receipt time. Historical receipt rows are backfilled from the accepted purchase-order line and its order currency. Database triggers enforce the snapshot at insert time for all application write paths (MySQL before-insert and SQLite after-insert), so the snapshot is not a live reference to the current product catalog price.

## Restaurant kitchen queue

The kitchen queue automatically performs a four-second partial reload while its browser tab is visible and stops polling while hidden. This is polling, not WebSocket push; a real broadcast transport remains a separate task until a broadcaster and authenticated channel authorization are configured and verified. Do not label polling as WebSocket or guarantee push delivery until a broadcaster, authenticated channel authorization, and reconnect/fallback behavior have been tested end to end.

## Recipes and cost of goods sold

Recipe-based ingredient consumption and COGS are not activated by this change. Before enabling them, define the unit-conversion contract, stock-consumption point, idempotency key, locking/transaction boundary, immutable cost snapshot, and costing method (FIFO or weighted average). No costing method should be silently assumed.

## Hospitality reservation providers

External reservation integration remains provider-neutral until a reservation provider and its sandbox credentials/API contract are selected. Do not claim live external synchronization based only on local reservation and folio workflows.

## Tax and legally issued invoices

Tax calculation and legal invoice issuance remain policy-driven. They must fail closed until the applicable jurisdiction, business registration data, effective dates, rates, rounding policy, invoice numbering, and any required provider are configured and validated.
