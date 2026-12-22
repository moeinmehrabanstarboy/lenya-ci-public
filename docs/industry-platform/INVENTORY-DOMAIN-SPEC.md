# Operations inventory stocktake domain

## Purpose and compatibility boundary

Lenya retains two separate stocktaking workflows. The original immediate stocktake records a bounded set of count differences and posts stock movements as soon as the submission succeeds. The staged process described here is a separate workflow; it does not change or reinterpret legacy stocktake documents.

## Session scope and snapshot

- One session belongs to one active warehouse in a tenant/Workspace.
- At creation, it snapshots all active product-type products with `track_inventory=true` for that Workspace, including products with zero on-hand quantity.
- The maximum session size is 5,000 products. If the catalogue is larger, creation is rejected rather than creating a partial snapshot.
- Product name, SKU, base unit, initial system quantity and the balance row's last-updated timestamp are stored with the session item.
- The snapshot and count history are retained if the session is cancelled.

## Blind counting

- An authorized operator selects one, two or three rounds.
- During status `counting`, the server returns neither system quantities nor prior-round counts. It returns only item identity, whether the item has been counted in the active round and session progress.
- Every item may be counted only once per round. Submitted values are normalized through the existing `MeasurementUnitConversionService` and captured with unit, factor, actor, timestamp, note and an idempotency key.
- Count rows and session events are immutable at the model/service and SQLite/MySQL database-trigger boundary.
- A round cannot close until every snapshotted item has one count for that round. The round transition uses optimistic session revision.

## Manager review and finalization

- After the last round, the session enters `review`. Only actors with inventory management access to the warehouse can view the initial system quantity and all round values.
- Each product requires manager approval of a final quantity and a non-empty explanatory note.
- Finalization is blocked until every product has an approved final quantity.
- No stock movement is posted during round entry, round closure or item approval.
- At finalization the service locks products, the warehouse and all balance rows, verifies every product remains active and checks live quantity, `updated_at`, and the maximum immutable inventory-movement ID per product/warehouse against the opening snapshot. A change followed by a restoration to the same quantity is therefore still detected.
- A missing/changed balance, changed movement watermark or any timestamp/quantity drift rejects the entire operation. The session remains in review and no partial adjustment is committed.
- If every row matches, the service computes each final-minus-system delta and posts it through the existing stock movement service, inside one database transaction. Reserved quantity rules and the current WAC valuation policy remain authoritative.

## Idempotency, privacy and authorization

- Count request idempotency is scoped to tenant, Workspace, session and item. Same-key/same-payload retry returns without a second count, even after round advancement; changed payload under the same key is rejected.
- Session, count and event queries are tenant/Workspace scoped and inherit the existing branch/warehouse inventory authorization context.
- During counting, neither system balance nor prior count values appear in props or event payloads. In review, non-managers receive no values or approval payloads. Completed results are visible according to normal warehouse read scope.
- Cancellation requires a reason, preserves the count snapshot/events and does not change stock.

## Implemented import/scan extensions and remaining inventory scope

CSV/XLSX count import with read-only preview and explicit confirmation, configurable count basis (all_tracked / non_zero_stock), optional variance thresholds, and exact barcode/SKU-led staged scanning using session-time barcode snapshots are implemented. Standalone manual reservations support untracked, lot-tracked and serial-tracked products. Lot reservations can pin an exact lot or use FEFO allocation; serial reservations require one unique available serial per whole unit. Immutable allocation rows bind trace identities to each reservation, active allocations reduce future free quantities, and release/consume preserve the allocation audit trail. Remaining inventory valuation alternatives (FIFO/LIFO/specific identification) are intentionally outside the current moving weighted-average policy. Identity-aware quick/staged stocktake and multi-stage inter-branch transfer with selected source/destination warehouses are implemented.

## Operations inventory specification refresh — 2026-12-21

The product-facing inventory contract reflects staged count tools, measurement-unit conversion and the generic lot/serial/expiry traceability service. The traceability read model exposes physical remaining, currently reserved and free quantities per visible lot/serial unit; history and reservation identity summaries remain branch-scoped. Industry food-lot metadata does not replace generic traceability. The Food Retail read model may reconcile a linked Store product plus `food_lot.lot_reference` or `food_batch.batch_reference` against generic `operations_inventory_traceability_units` where `tracking_mode=lot`, matching product and traceability lot identity only inside warehouses in the selected branch. Food Lot expected expiry comes from `expires_on`; Food Batch expected expiry comes from `best_before`. It returns matching unit count, physical remaining quantity, expiry range, expired physical remainder and expiry mismatch. It is gated by `operations.view`; a missing trace match is not represented as zero stock. The result excludes other branches, is not free/available quantity (active reservations are not deducted), and creates no inventory movement, traceability event, reservation or ledger entry. Moving weighted-average valuation remains the only active costing policy.

## Generic lot/serial/expiry traceability continuation

Generic lot/serial/expiry traceability is connected to purchase receipts, manual inbound adjustments, sales and returns, manufacturing and restaurant consumption, and warehouse/branch transfers. The inventory page exposes current positive trace balances and immutable event history with branch-scoped reads. Manual serial outbound adjustments require exact serial identity; lot outbound adjustments can select a specific lot or use FEFO ordering. Quick stocktakes accept lot/serial count deltas only when the exact identities are supplied: positive lot deltas require a new lot and (when configured) expiry date, while negative lot deltas can select a specific lot or use FEFO; serial deltas require one unique serial per unit. Staged blind counts record quantities first, then the manager supplies the exact lot/serial identities during item approval; those approvals are stored in the immutable session event and applied at finalization. CSV/XLSX round import remains quantity-only, so trace identities for imported deltas are supplied during manager approval. Lenya's moving weighted-average costing policy remains unchanged.


## Standalone inventory reservation lifecycle

Independent holds can be recorded against one active warehouse and multiple active stock-controlled products across all supported tracking modes. Untracked products reserve against balance quantity; lot products reserve exact or FEFO-allocated lot units; serial products reserve exact unique serial identities. Trace reservations are stored in immutable allocation rows and are never released by editing/deleting that evidence: the parent reservation's active status determines whether an allocation is held. Free quantity is calculated as trace-unit remaining quantity minus active allocations. The service locks product/trace-unit rows and performs current reads of active allocations to prevent a concurrent transaction from double-holding an identity. Authorized users can release a hold or consume it through the canonical stock-movement and traceability event paths in one transaction. Requests are payload-bound and idempotent; Tenant/Workspace/branch checks remain authoritative. Reservation/consumption does not create a financial journal or change the moving weighted-average policy.

## Multi-stage inter-branch inventory transfer with trace identities

The existing Branch Operation Transfer workflow provides draft, request, destination approval, source dispatch, in-transit receipt, destination receipt and completion. Source and destination warehouses are selected per transfer item and checked against the corresponding branch, tenant and Workspace. Dispatch creates a temporary in-transit warehouse; receipt moves stock to the selected destination warehouse; completion requires the transit balance to be empty and deactivates the temporary warehouse.

The canonical inventory transfer service preserves lot/serial trace identities across both legs. Lots are allocated by FEFO (earliest expiry, then receipt time); a full lot unit moves without changing its identity, and a partial lot transfer splits the remaining quantity into a linked destination unit preserving lot number and expiry. Serial units move individually and retain their serial numbers. Both legs write immutable transfer-out/transfer-in trace events linked to the branch transfer item and canonical inventory movement. No alternate costing method or separate financial posting is introduced.


## Private inventory traceability and movement exports

The Data Exchange module provides two additional asynchronous CSV/XLSX resources, both gated by `operations.view` and evaluated again when the export worker runs:

- `inventory_traceability` exports current positive lot/serial units, SKU/product, tracking mode, lot/serial identity, expiry, warehouse/branch, received quantity, physical remainder, active reservation allocation and free quantity. Reserved values are aggregated only from immutable allocation rows whose parent reservation is currently `reserved`. Decimal values retain four-place precision.
- `inventory_movements` exports movement type, signed quantity, product, warehouse/branch, source document type and movement timestamp. It deliberately omits unit/total cost, valuation currency, free-form movement reason, source document IDs and actor identity.
- `inventory_traceability_events` exports immutable lot/serial receipt, issue, return, reversal and transfer events with product/identity, signed movement quantity, endpoint warehouse/branch names, source type and event timestamp. For branch-limited users every non-null endpoint must be within their allowed warehouse set; cross-branch transfer events are omitted entirely. Source IDs, source item IDs, actor IDs, reversal IDs and idempotency keys are never exported.

Both adapters apply Tenant and Workspace predicates before cursor iteration, enforce current allowed branch IDs at query time, and accept an explicit active branch filter. The ordinary inventory balance export remains unchanged. CSV/XLSX writing uses the existing formula-safe writer, asynchronous private storage, expiring download and download-time authorization checks. These exports are read-only; they do not create stock, reservation, valuation or ledger entries.
