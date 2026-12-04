# Specialized Operations API / Inertia Contract

This document is the hand-off contract for assistant four. Existing routes are same-origin Laravel web routes protected by the dashboard middleware and the active workspace/branch context. They are not a public unauthenticated API. Use the named routes below (Wayfinder-generated definitions are preferred) and preserve Inertia scroll/state semantics where appropriate.

All mutations are branch/workspace scoped and require the backend's authorization. The server validates current tenant, workspace, branch, membership/role, module entitlement, object ownership, revision and idempotency. UI permission flags are hints for presentation only, never security controls.

## Shared mutation conventions

- Send the relevant `expected_revision` for mutable versioned entities. A stale revision is rejected with a conflict; refresh and let the user reconcile rather than silently retrying with a new revision.
- Send a unique `idempotency_key` for every retriable create/transition/payment/receipt request. Reuse the same key only for the exact same payload.
- Render financial values and server timestamps returned by the server; do not calculate authoritative charges, tax, inventory valuation, or durations in React.
- Preserve Laravel validation errors by field. Do not mask authorization or scope failures as successful client-side state changes.
- Branch selectors use the backend-provided `availableBranches` collection. Do not infer branch membership from a local cache.

## Gaming centre

The page is rendered by `GamingCenterController::show`; `GET /data` returns the branch-scoped JSON data contract from `GamingCenterService::pageData`. The top-level page contract includes workspace/branch identity, `canManage`, `canViewFinance`, `canSettle`, server time, and the current data payload. The page data includes `availableBranches`, `stations`, `sessions`, `stationEvents`, `sessionEvents`, `tariffs`, `timePackages`, `catalogServices`, and finance/payment data only when permitted.

| Operation | Method / relative route | Required fields |
|---|---|---|
| Create station | POST `/stations` | `code`, `name`, `device_type`, `capacity`, `idempotency_key` |
| Update station | PUT `/stations/{station}` | station fields and `expected_revision` |
| Station status | PATCH `/stations/{station}/status` | `expected_revision`, `next_status`, `reason`, `idempotency_key` |
| Create tariff | POST `/tariffs` | device type, rate, currency, billing unit, minimum units, idempotency key |
| Create time package | POST `/time-packages` | tariff, device type, included minutes, package price/currency, idempotency key |
| Start session | POST `/stations/{station}/sessions` | `tariff_id` or supported package selection and `idempotency_key` |
| End session | PATCH `/sessions/{session}/end` | `expected_revision`, `idempotency_key`; billiard/PlayStation also require `winner_name` and `loser_name` |
| Add service | POST `/sessions/{session}/services` | catalog service, quantity, idempotency key |
| Pay bill | POST `/sessions/{session}/bills/{bill}/payments` | amount, financial account, idempotency key |
| Create reservation | POST `/reservations` | station/time/guest details, idempotency key |
| Confirm reservation | POST `/reservations/{reservation}/confirm` | `expected_revision`, `station_id`, idempotency key |
| Reservation status | PATCH `/reservations/{reservation}/status` | `expected_revision`, `next_status`, reason, idempotency key |
| Create waitlist entry | POST `/waitlist` | customer/party details, idempotency key |
| Waitlist status | PATCH `/waitlist/{entry}/status` | `expected_revision`, `next_status`, optional station, reason, idempotency key |

Branch reporting is available through `GET /workspaces/{workspace}/branches/{branch}/gaming/reports/data?from=YYYY-MM-DD&to=YYYY-MM-DD`. Both dates are required in the organization's timezone; the range is inclusive and capped at 366 days. The report returns completed session count, total and average duration, recorded match-result count, and a server generation timestamp. The `financial` summary (currency, billed, paid, and outstanding amounts) is returned only when the authenticated workspace role has `finance.view`; otherwise it is explicitly `null`. The branch is resolved and authorized by the backend, not accepted from query data.\n\nGaming session payloads expose server-owned `startedAt`, `endedAt`, `durationSeconds`, `chargeAmount`, `currency`, `revision`, bill/payment state, and `result` when recorded. `result` contains `winnerName`, `loserName`, and `recordedAt`. The browser may animate an elapsed-time display, but its clock must never be submitted as a billing source.

## Restaurant

`RestaurantController::show` renders the Inertia operational page; `GET /data` returns the branch-scoped page data. Backend-provided props include workspace/branch, `availableBranches`, `canManage`, `canViewFinance`, `canSettle`, menu categories/items/modifier groups/modifiers, dining areas/tables, orders/items, bills/payments when authorized, reservation/waitlist data, audit events, and server time.

| Operation | Method / relative route | Required fields |
|---|---|---|
| Create menu category/item | POST `/menu/categories` or `/menu/items` | validated catalog fields |
| Create modifier group/modifier | POST `/menu/modifier-groups`, `/menu/modifiers` | group constraints and modifier price delta |
| Attach modifiers | POST `/menu/items/{menuItem}/modifier-groups` | modifier group ID |
| Create dining area/table | POST `/dining/areas`, `/dining/tables` | name, area, table number, capacity |
| Update table/status | PUT `/dining/tables/{table}`, PATCH `/dining/tables/{table}/status` | current revision and next state |
| Create order | POST `/orders` | channel/table, item/modifier selections, notes, idempotency key |
| Transition order | PATCH `/orders/{order}/status` | `expected_revision`, `next_status`, idempotency key |
| Split bills | POST `/orders/{order}/bills` | bill allocation lines and idempotency key |
| Partial payment | POST `/orders/{order}/bills/{bill}/payments` | amount, account, idempotency key |
| Create reservation/waitlist | POST `/reservations`, POST `/waitlist` | guest/party/time details and idempotency key |
| Transition reservation/waitlist | PATCH `/reservations/{reservation}/status`, PATCH `/waitlist/{entry}/status` | revision, next state, idempotency key |

The kitchen queue refresh is a partial reload of persisted orders. It is polling/fallback behavior, not a WebSocket contract. Never synthesize successful order transitions in local React state before the server confirms the mutation.

## Hospitality

`HospitalityController::show` renders page data and `GET /data` returns `HospitalityService::pageData`. Data is branch-scoped and includes rooms, room types, rates, reservations, reservation events, stays, folios/items/payments, housekeeping tasks/events, branch choices, capability flags and server-local date/time fields.

| Operation | Method / relative route | Required fields |
|---|---|---|
| Room type / room / rate | POST `/room-types`, `/rooms`, `/rates` | validated catalog/rate fields |
| Availability | GET `/availability` | arrival/departure dates and guest count |
| Create reservation | POST `/reservations` | guest, room type/rate, dates, party size, idempotency key |
| Change dates | PATCH `/reservations/{reservation}/dates` | `expected_revision`, dates, idempotency key |
| Cancel | POST `/reservations/{reservation}/cancel` | `expected_revision`, reason, idempotency key |
| Check-in | POST `/reservations/{reservation}/check-in` | `expected_revision`, idempotency key |
| Check-out | POST `/stays/{stay}/check-out` | `expected_revision`, idempotency key |
| Add folio item | POST `/stays/{stay}/folio-items` | description, quantity, unit amount, idempotency key |
| Settle folio | POST `/folios/{folio}/settlement` | amount, account, idempotency key |
| Housekeeping | POST `/housekeeping/tasks`; PATCH assignee/status | task fields, revision and idempotency key |

The backend owns room overlap, capacity, room operational status, reservation/stay state transitions, deposits, tax values (only when configured), folio balance, and ledger settlement. The frontend must not present a room as available based only on previously fetched client state.

## Shared operations

Routes are mounted under the workspace operations group. The shared service is the single source of truth for inventory and financial integration.

- Catalog/parties: `POST /parties`, `PATCH /parties/{party}/status`, `POST /catalog/units`, `POST /catalog/products`, and category/unit/product update/status routes.
- Inventory: `POST /inventory/warehouses`, `POST /inventory/adjustments`, `POST /inventory/transfers`, `POST /inventory/stocktakes`.
- Purchasing: `POST /purchasing`, `POST /purchasing/{order}/receipts`, `POST /purchasing/{order}/returns`.
- Sales/POS: `POST /sales`, `POST /sales/{order}/post`, `POST /pos/sales/{order}/post`, `POST /sales/{order}/returns`.
- Cash register: `POST /cash-register/shifts`, `POST /cash-register/shifts/{shift}/movements`, `POST /cash-register/shifts/{shift}/close`.

Mutations require validated workspace scope, permission, idempotency and appropriate revisions. Receipt items expose immutable `unit_cost_snapshot` and `currency`; after receipt, product or purchase-order price edits must not rewrite them. Stock movements and financial/ledger documents are persisted by the shared services. Do not add a vertical-specific ledger or inventory table from the frontend.
