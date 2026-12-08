# Specialized Operations API / Inertia Contract

This is the Backend hand-off contract for assistant four. All routes below are existing same-origin Laravel web routes protected by the dashboard middleware. They are authenticated application routes, not public unauthenticated APIs.

## Shared mutation rules

- Resolve the active tenant, workspace and branch on the server. Never trust a client-supplied branch/workspace identifier without checking membership and resource ownership.
- Submit `expected_revision` for versioned state transitions when the endpoint's service requires it. A stale revision must be surfaced as a conflict; do not silently retry with the latest revision.
- Submit a unique `idempotency_key` for retriable session starts/ends, reservations, payments, receipts, settlements and other create/post actions where required by validation. Reuse a key only for the exact same request.
- Render financial amounts, currency snapshots, timestamps and session duration returned by the Backend. React may animate a local elapsed-time display, but browser time is never the billing authority.
- Preserve Laravel validation errors by field. A denied or failed request must not be presented as a successful local state change.
- Capability props such as `canManage`, `canViewFinance` and `canSettle` are display hints only. Backend authorization is mandatory for every read and mutation.

## Gaming centre

Route base: `/workspaces/{workspace}/branches/{branch}/gaming`.

The Inertia page is returned by `GamingCenterController::show`; `GET {base}/data` returns the branch-scoped data produced by `GamingCenterService::pageData`. The response contains workspace, branch, authorized branch choices, stations, active and completed sessions, tariff/time-package/catalog-service data, station/session events, capability flags and server time. The top-level `matchResultsEnabled` flag indicates that the match-result schema is installed; `canCorrectMatchResults` is true only when the actor has the same server-side gaming-management permission required by the correction endpoint and the correction schema is installed. Financial account data, charge amounts, bills, bill items and payment details are returned only to an actor with `finance.view`.

| Operation | Method / relative route | Notes |
|---|---|---|
| Read live data | GET `/data` | Server-owned session times, revisions and authorized financial fields |
| Create/update station | POST `/stations`; PUT `/stations/{station}` | Logical station only; no console, controller or billiard-table hardware integration |
| Change station status | PATCH `/stations/{station}/status` | Revision and valid state transition required |
| Create/update tariff | POST `/tariffs`; PUT `/tariffs/{tariff}` | Tariff rates and currency are server validated |
| Tariff status | PATCH `/tariffs/{tariff}/status` | Existing sessions retain their historical tariff snapshot |
| Time packages / service catalogue | POST `/time-packages`; POST `/services` | Create package or additional service |
| Start session | POST `/stations/{station}/sessions` | Manager starts it from the panel; include the selected tariff/package and idempotency key |
| Add service to session | POST `/sessions/{session}/services` | Quantity and active session are validated by the server |
| End session and record result | PATCH `/sessions/{session}/end` | Revision and idempotency key; billiard/PlayStation require distinct `winner_name` and `loser_name` |
| Correct a recorded result | POST `/sessions/{session}/result/corrections` | Manager authorization, current `expected_revision`, distinct winner/loser, correction reason and idempotency key; appends a correction and never updates the original row |
| Settle session | POST `/sessions/{session}/settlement` | Requires settlement authorization and financial account validation |
| Pay session bill | POST `/sessions/{session}/bills/{bill}/payments` | Partial/full payments are validated and posted by Backend |
| Reservations | GET `/reservations`, GET `/reservations/data`, POST `/reservations`, POST `/reservations/{reservation}/confirm`, PATCH `/reservations/{reservation}/status` | Station/time availability, status and revision validated server-side |
| Waitlist | GET `/waitlist`, GET `/waitlist/data`, POST `/waitlist`, PATCH `/waitlist/{entry}/status` | Ordered branch-scoped entries and legal state transitions |
| Branch report | GET `/reports/data?from=YYYY-MM-DD&to=YYYY-MM-DD` | Inclusive dates in Organization timezone; maximum 366 days |

The branch report returns completed-session count, total and average duration, recorded match-result count and generation time. Its `financial` summary (currency, billed, paid and outstanding amounts) is present only when the actor has `finance.view`; it is `null` otherwise.

For billiard and PlayStation, the session-end transaction records one immutable match result with winner, loser, actor, timestamp and the exact tenant/workspace/branch/session scope. Duplicate results are rejected. Result rows and correction-history rows cannot be updated or deleted through the database. An authorized manager may submit a correction using the current result `expected_revision` and a reason. The backend appends the previous and replacement values, actor, timestamp, reason, idempotency key and incremented revision to `gaming_session_result_corrections`, and records `gaming.session.result_corrected` in Audit. Stale revisions return a conflict; exact request replays are idempotent. The data response exposes the current effective result plus its complete append-only history.

## Restaurant

Route base: `/workspaces/{workspace}/branches/{branch}/restaurant`.

`RestaurantController::show` renders the Inertia page and `GET {base}/data` returns persisted branch data. Backend data includes menu/categories/modifiers, dining areas/tables, orders and items, reservation/waitlist records, bills/payments subject to finance authorization, capability flags and server time.

| Operation | Method / relative route |
|---|---|
| Read data / kitchen queue | GET `/data`; GET `/kitchen/queue` |
| Orders page / kitchen status | GET `/orders`; PATCH `/kitchen/orders/{order}/status`; PATCH `/orders/{order}/status` |
| Menu state and entities | PATCH `/menu/state`; PUT `/menu/{subject}/{subjectId}` |
| Create menu structures | POST `/menu/categories`; POST `/menu/items`; POST `/menu/modifier-groups`; POST `/menu/modifiers`; POST `/menu/items/{menuItem}/modifier-groups` |
| Dining areas/tables | POST `/dining/areas`; POST `/dining/tables`; PUT `/dining/tables/{table}`; PATCH `/dining/tables/{table}/status` |
| Split bill / payments | POST `/orders/{order}/bills`; POST `/orders/{order}/bills/{bill}/payments`; POST `/orders/{order}/settlement` |
| Reservation reads/writes | GET `/reservations`; GET `/reservations/data`; POST `/reservations`; POST `/reservations/{reservation}/confirm`; PATCH `/reservations/{reservation}/status` |
| Waitlist reads/writes | GET `/waitlist/data`; POST `/waitlist`; PATCH `/waitlist/{entry}/status` |

The kitchen queue is backed by persisted order state. Its current client refresh is polling/fallback behavior, not a WebSocket contract. Never synthesize successful order transitions in local React state before the server confirms the mutation.

## Hospitality

Route base: `/workspaces/{workspace}/branches/{branch}/hospitality`.

`HospitalityController::show` renders the page, `GET {base}/data` returns branch-scoped operational data and `GET {base}/availability` performs a server availability query. The data includes room types, rooms, rates, reservations, stays, folios/items/payments, housekeeping tasks/events and capability/branch metadata.

| Operation | Method / relative route |
|---|---|
| Read data / availability | GET `/data`; GET `/availability` |
| Create room type, room and rate | POST `/room-types`; POST `/rooms`; POST `/rates` |
| Reservations | POST `/reservations`; PATCH `/reservations/{reservation}/dates`; POST `/reservations/{reservation}/cancel`; POST `/reservations/{reservation}/check-in` |
| Check-out / folio | POST `/stays/{stay}/check-out`; POST `/stays/{stay}/folio-items`; POST `/folios/{folio}/settlement` |
| Housekeeping / maintenance | POST `/housekeeping/tasks`; PATCH `/housekeeping/tasks/{task}/assignee`; PATCH `/housekeeping/tasks/{task}/status` |

Maintenance uses the existing housekeeping task model with `task_type=maintenance`; it does not create a parallel maintenance ledger/table. Task assignment requires an eligible active member of the same branch. The Backend marks the room out of service while maintenance is active, records each revision/event and restores the room to ready only when all blocking work/stays have cleared.

The Backend owns room/date overlap, capacity, room operational status, reservation/stay state transitions, deposits, folio balance and ledger settlement. Tax values are only applied when configured; React must not invent tax or cancellation amounts. The frontend must not present a room as available based only on previously fetched client state.

## Shared operations

Route base: `/workspaces/{workspace}/operations`. The section page is `GET {base}/{section}`; supported sections are parties, catalog, inventory, purchasing, sales, cash-register and pos. Store catalogue/vertical pages use the separate `/workspaces/{workspace}/store/{page?}` route family.

| Operation | Method / relative route |
|---|---|
| Parties | POST `/parties`; PATCH `/parties/{party}`; PATCH `/parties/{party}/status` |
| Catalog | POST `/catalog/units`; PATCH `/catalog/units/{unit}`; PATCH `/catalog/units/{unit}/status`; POST `/catalog/categories`; PATCH `/catalog/categories/{category}`; PATCH `/catalog/categories/{category}/status`; POST `/catalog/products`; PATCH `/catalog/products/{product}`; PATCH `/catalog/products/{product}/status` |
| Warehouses | POST `/inventory/warehouses`; PATCH `/inventory/warehouses/{warehouse}`; PATCH `/inventory/warehouses/{warehouse}/status` |
| Inventory | POST `/inventory/adjustments`; POST `/inventory/transfers`; POST `/inventory/stocktakes` |
| Purchasing | POST `/purchasing`; POST `/purchasing/{order}/receipts`; POST `/purchasing/{order}/returns` |
| Sales and POS | POST `/sales`; POST `/sales/{order}/post`; POST `/pos/sales/{order}/post`; POST `/sales/{order}/returns` |
| Cash register | POST `/cash-register/shifts`; POST `/cash-register/shifts/{shift}/movements`; POST `/cash-register/shifts/{shift}/close` |

Store customer and supplier directories use the same Workspace-scoped party records. The customer page filters to `customer` and `both`; the supplier page filters to `supplier` and `both` before pagination. Updating a party requires `store.manage`, is scoped to the active Tenant and Workspace, validates name/code uniqueness, and records an Audit event. Branch-scoped users do not receive the Workspace-wide party directory or its write access.

Branch-to-branch transfer approvals use the separate branch transfer route family in `routes/web.php`, not a vertical-specific inventory implementation. All inventory, purchasing, sales, POS, cash and ledger postings continue to use the existing shared operations/financial services. There is no separate restaurant, hotel or gaming stock or ledger.

Purchase receipt items expose immutable `unit_cost_snapshot` and `currency`, sourced from the accepted purchase-order line and its order currency. Existing valid historical rows are backfilled from their parent order line; invalid legacy references remain unresolved for reconciliation rather than being assigned a guessed product-catalog price. Supplier payable drafts and payable item unit prices are derived from those receipt snapshots, not from editable purchase-order values. Missing or mixed snapshot data fails closed for reconciliation.
