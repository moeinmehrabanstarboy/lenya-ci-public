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

CSV/XLSX count import with read-only preview and explicit confirmation, configurable count basis (all_tracked / non_zero_stock), optional variance thresholds, and exact barcode/SKU-led staged scanning using session-time barcode snapshots are implemented. Standalone manual reservations are now supported for active inventory products without lot/serial tracking, with branch-scoped visibility, idempotent reserve/release/consume actions and immutable reservation events. Lot/serial reservations remain blocked until identity allocation is supported. Remaining inventory gaps are standalone lot/serial reservations pending trace-unit allocation and alternative FIFO/LIFO/specific-identification valuations. Identity-aware quick/staged stocktake and multi-stage inter-branch transfer with selected source/destination warehouses are implemented. Lenya's chosen moving weighted-average costing policy is unchanged.

## Operations inventory specification refresh — 2026-12-21

The product-facing inventory contract now accurately reflects the implemented staged count tools (CSV/XLSX preview-confirm, selectable count scope, variance review, barcode/SKU snapshot scanning) and the existing measurement-unit conversion service. General serial/lot/expiry traceability remains open and is not implied by food-lot/industry workflow metadata. Moving weighted-average valuation remains the only active costing policy.

## Generic lot/serial/expiry traceability continuation

Generic lot/serial/expiry traceability is connected to purchase receipts, manual inbound adjustments, sales and returns, manufacturing and restaurant consumption, and warehouse/branch transfers. The inventory page exposes current positive trace balances and immutable event history with branch-scoped reads. Manual serial outbound adjustments require exact serial identity; lot outbound adjustments can select a specific lot or use FEFO ordering. Quick stocktakes accept lot/serial count deltas only when the exact identities are supplied: positive lot deltas require a new lot and (when configured) expiry date, while negative lot deltas can select a specific lot or use FEFO; serial deltas require one unique serial per unit. Staged blind counts record quantities first, then the manager supplies the exact lot/serial identities during item approval; those approvals are stored in the immutable session event and applied at finalization. CSV/XLSX round import remains quantity-only, so trace identities for imported deltas are supplied during manager approval. Lenya's moving weighted-average costing policy remains unchanged.


## Standalone inventory reservation lifecycle

Independent holds can now be recorded against a single active warehouse and one or more active stock-controlled products that do not use lot/serial tracking. The operation atomically increases each balance's reserved quantity after checking free stock, stores a standalone reservation (without a sales-order foreign reference), and writes an immutable reservation event. Authorized users can release a hold back to free stock or consume it through the canonical stock-movement ledger; consumption reduces on-hand and reserved balances in one transaction. Requests are payload-bound and idempotent. Listing, create, release and consume are limited by the same Tenant/Workspace and branch permissions as inventory operations. Lot/serial products remain excluded until reservations can bind exact trace identities. Reservation itself does not post to the financial ledger.

## Multi-stage inter-branch inventory transfer with trace identities

The existing Branch Operation Transfer workflow provides draft, request, destination approval, source dispatch, in-transit receipt, destination receipt and completion. Source and destination warehouses are selected per transfer item and checked against the corresponding branch, tenant and Workspace. Dispatch creates a temporary in-transit warehouse; receipt moves stock to the selected destination warehouse; completion requires the transit balance to be empty and deactivates the temporary warehouse.

The canonical inventory transfer service preserves lot/serial trace identities across both legs. Lots are allocated by FEFO (earliest expiry, then receipt time); a full lot unit moves without changing its identity, and a partial lot transfer splits the remaining quantity into a linked destination unit preserving lot number and expiry. Serial units move individually and retain their serial numbers. Both legs write immutable transfer-out/transfer-in trace events linked to the branch transfer item and canonical inventory movement. No alternate costing method or separate financial posting is introduced.
