# Restaurant recipe and inventory integration contract

Status: **core workflow implemented in source; full acceptance and current-head CI verification pending**  
Owner: Assistant 4 — Restaurant / shared operations boundary  
Scope: restaurant menu recipes, order ingredient reservation/consumption, branch warehouse selection

## Verified current state

- Restaurant menu items, modifiers, orders, KDS queue/status transitions, reservations, bills and settlements are persisted through the Restaurant backend.
- `RestaurantService` reads branch inventory settings and active Shared Operations stock, creates immutable recipe revisions, snapshots recipe requirements into accepted order items, and calls the shared stock reservation lifecycle.
- `restaurant_inventory_settings` provides a branch-scoped warehouse assignment with an optimistic revision and immutable setting history. The selected warehouse is validated against the same Tenant, Workspace and Branch.
- `restaurant_menu_item_recipes` and its ingredient rows preserve immutable recipe revisions and unit snapshots. Recipe changes use an expected revision and idempotency key.
- Order submission resolves the active recipe and calls `SharedOperationsService::reserveRestaurantOrderIngredients()` within the same outer transaction as order and order-item creation. The shared service locks the order and stock rows, checks free quantity (physical quantity less already-reserved quantity), rejects insufficient stock, and records reservation events.
- Order completion calls the shared consume operation; pre-completion cancellation calls the shared release operation. Shared Operations remains the owner of stock balances and inventory movements. Restaurant does not directly mutate `operations_stock_balances` or calculate inventory valuation.
- The KDS payload joins reservation rows to the same-tenant/workspace product records and returns ingredient name, required quantity, unit snapshot and reservation status for each active order item. The current queue contains submitted, confirmed, preparing and ready orders; completed/cancelled history is persisted, but those orders are not currently retained in the active KDS queue.
- The Restaurant menu page exposes branch warehouse selection, available stock, recipe revision selection/editing and ingredient list management. The KDS page refreshes its active queue periodically while the browser tab is visible and preserves scroll during status transitions.
- The dedicated Feature test file covers recipe snapshot retention after edits, reserve/consume exactly once, cancellation release without physical consumption, insufficient-stock transaction rollback, and immutable history guards. These tests were added and passed in a prior SQLite CI revision; the latest branch head still requires a fresh approved CI run.
- MySQL 8.4 successfully applied the recipe migrations in a prior CI revision. A full MySQL suite was started but was not observed completing on the latest validated revision.
- The read-only recipe requirement preview against live branch stock is now implemented through `previewMenuItemRecipeAvailability()` and its throttled GET endpoint. It calculates required quantity, free stock and shortfall using the active immutable recipe and does not create reservations or inventory movements; feature and static contract tests cover this read-only boundary.
- Remaining gaps are explicit: consumed quantity and terminal history are not shown in the active KDS queue after completion; and MySQL concurrency coverage for competing reservations, completion-vs-cancellation, and recipe-change-vs-submission is not yet demonstrated.

## Required domain contract

### Branch inventory settings

A Restaurant branch must resolve exactly one active inventory warehouse before recipe-backed orders can be accepted.

Suggested table: `restaurant_inventory_settings`
- `tenant_id`, `workspace_id`, `branch_id` (unique scoped branch reference)
- `warehouse_id` (composite FK to `operations_warehouses`)
- `revision`, `idempotency_key`, `payload_hash`, `created_by`, timestamps

Validation:
- Warehouse must belong to the same Tenant and Workspace, be active, and be assigned to that branch.
- Only a Restaurant/operations manager with Branch authorization can change it.
- A branch without a configured warehouse may continue non-stock menu orders, but recipe-backed orders must fail explicitly before claiming stock availability.

### Recipe model

Suggested tables:
- `restaurant_menu_item_recipes`: Tenant + Workspace + menu item, revision, effective status, actor, timestamps.
- `restaurant_menu_item_recipe_ingredients`: recipe ID, operations product ID, quantity per serving (fixed decimal, max 4 places), optional preparation loss factor, unit ID snapshot, timestamps.
- Optional modifier-to-recipe delta relation if a modifier changes ingredient consumption; do not infer ingredient quantities from modifier price.

Constraints:
- Menu item and ingredient product must belong to the same Tenant + Workspace.
- Ingredient must be an active stock-tracked product.
- Units must be compatible. Do not silently convert unrelated units.
- No duplicate ingredient product in one recipe revision unless line ordering/role is explicitly modelled.
- Recipe changes use expected revision, idempotency and immutable recipe revision/history; old orders preserve the recipe revision they accepted.
- Recipe quantities must be positive, bounded and rounded using shared Decimal helpers.

### Order and KDS inventory lifecycle

- On order submission, resolve the branch's configured warehouse and immutable recipe revision. Snapshot each ingredient requirement from menu quantity × recipe ratio and reserve the total material using the Shared Operations stock reservation rules.
- A reservation must be all-or-nothing for the accepted order unless line-level partial acceptance is explicitly introduced. Insufficient stock blocks acceptance with a Backend validation error.
- When the order reaches its successful completed state, consume the existing reserved quantities exactly once. Consumption must use a stable idempotency key per Tenant + Workspace + Branch + Order + Order Item + Ingredient.
- If an order is cancelled before completion, release its reservations exactly once. Never consume a cancelled order.
- Completed/cancelled order and recipe history remain immutable; corrections require an explicit audited reversal/adjustment, not deletion.
- Do not use order-level completion for partial plate/service delivery. If partial completion is required, add item-level KDS state and item-level reserve/consume/release before enabling it.
- Inventory movements must use Shared Operations movement/cost valuation services. Restaurant must not directly mutate `operations_stock_balances` or calculate a replacement moving-average cost.
- Inventory mutation, Restaurant state transition, Audit and event persistence must be atomic, scoped by Tenant + Workspace + Branch and protected against concurrent KDS updates.

## API/service contract

Required server-side operations:
1. Set/read branch inventory warehouse (revision + idempotency).
2. Create/update/activate recipe revision (revision + idempotency + active stock-tracked ingredient validation).
3. Preview recipe requirements against live available stock (read-only, not a reservation).
4. Reserve ingredients as part of order submission.
5. Consume reservations exactly once on order completion.
6. Release reservations on pre-completion cancellation.
7. Return order recipe snapshot, ingredient reservation/consumption state, and actionable insufficient-stock validation to KDS UI.

The service must not return success until the corresponding Shared Operations stock transaction is committed. A browser-side estimate is not stock authority.

## UX contract

- Show the branch's configured warehouse and whether it is usable.
- Show per-ingredient required, reserved, consumed and remaining quantities with units.
- Distinguish preview from committed reservation/consumption.
- Show Backend insufficient-stock errors on the order/KDS flow; no success notice before server confirmation.
- Keep RTL, mobile, keyboard navigation, visible focus, loading/empty/error states and scroll preservation.

## Ownership and exclusions

- Assistant 4 owns the Restaurant menu/recipe/KDS integration and its call to Shared Operations inventory.
- Shared Operations stock valuation and inventory posting semantics remain the common operations contract; do not duplicate them in Restaurant.
- Production/WIP costing and manufacturing ledger policy remain outside this contract.
- No external hardware controller is implied by KDS state changes.

## Acceptance criteria

- Two simultaneous orders cannot reserve the same available ingredient quantity.
- Retried submission/completion/cancellation does not duplicate reservations, consumption or releases.
- Cross-Tenant, cross-Workspace and cross-Branch warehouse/product/recipe IDs fail closed.
- Recipe edits after order submission do not change that order's snapshot.
- Cancellation never produces a negative stock balance or consumes reserved material.
- Completed orders have a traceable immutable consumption movement for each recipe ingredient.
- MySQL 8.4 concurrency tests cover reservation-vs-reservation, completion-vs-cancellation, and recipe-change-vs-submission.
