# Lenya Universal Scanner — Architecture and Delivery Plan

Date: 2026-12-26
Repository: `moeinmehrabanstarboy/lenya-ci-public`
Implementation branch: `feature/lenya-universal-scanner`
Base development commit: `750458485f80ac9a5798574208905e6bccbc0843`

## Mission

Build one reusable scanner subsystem that can be invoked from product catalog, POS, inventory, purchasing, manufacturing, branch logistics and asset workflows without duplicating decoding or session logic.

## Existing Lenya contracts discovered

- Product identity is stored in `operations_products`.
- `sku` is the workspace-internal product code and must remain distinct from all scannable identifiers.
- `operations_products.barcode` is the legacy single-code field. Existing product creation/update and Store variant flows validate workspace duplicates at the service layer; the column is indexed but does not itself enforce the workspace uniqueness invariant.
- Product variants are also rows in `operations_products` through `parent_product_id`; a barcode must resolve to the exact scannable product/variant row.
- `SharedOperationsService` already owns tenant/workspace/profile/permission/branch checks and the official inventory, stocktake, purchase and sale workflows. Its write paths use transactions, idempotency and audit history.
- POS, purchasing, inventory and stocktake forms already have domain-specific payloads. Scanner integration must feed drafts or those official forms, not create movements or finalize sales directly.

## Target architecture

1. **Scanner Core** — lifecycle, source selection, decoder contract, normalizer, result validation and typed errors.
2. **Input adapters**
   - Camera: one stream per open session, explicit device selection, rear-camera preference, torch only when supported, decoder lazy-loaded, bounded frame rate, and guaranteed track release.
   - Keyboard wedge (USB/Bluetooth HID): focused capture surface with Enter/Tab terminators and inter-key timeout; do not capture ordinary form typing.
   - Future adapters implement the same input contract.
3. **Decoders** — return raw text, detected format, source and timestamp. Never coerce code strings to numbers.
4. **Barcode resolution** — tenant/workspace-scoped exact match; distinguish unknown, ambiguous, inactive and malformed identifiers without disclosing other workspaces.
5. **Product barcode registry** — preserve the existing `operations_products.barcode` contract as the primary/legacy identifier while supporting additional aliases in a separate workspace-scoped registry. Every add/remove/primary change produces immutable history.
6. **Multi-scan session** — ordered scan events, camera-frame deduplication separate from intentional repeat scans, configurable duplicate policy, line quantity edits, remove, undo, pause/resume, per-item errors and cancel-without-apply.
7. **Scanner UI** — reusable accessible dialog/panel with camera preview, last result, known/unknown state, queue and counts; RTL/LTR, theme, reduced motion and keyboard behavior use Lenya tokens.
8. **Domain adapters** — first catalog and POS, then inventory/stocktake and purchase receiving; later manufacturing, transfers/distribution and fixed assets.

## Identifier and validation policy

- SKU, Barcode and Serial/Batch remain separate concepts.
- Barcode values stay strings, preserving leading zeros and exact case where the symbology permits it.
- EAN-13, EAN-8, UPC-A, UPC-E and ITF get structural/check-digit validation. Code 39 and Code 128 receive format-aware structural handling. GS1-128 parsing is kept separate from raw data. QR and Data Matrix payloads are classified as opaque data; a scanned URL is never auto-opened.
- A camera decoder's reported format is retained; keyboard-wedge scans may have unknown symbology and are not falsely assigned a precise format.
- Scanner activity does not itself post a sale, receive a purchase, transfer stock or change inventory.

## Security and integrity

- Every resolver and mutation is scoped by the current Tenant and Workspace and verifies the caller's active membership, module permission and branch restrictions through existing domain services.
- The database is the final authority for barcode uniqueness within a workspace.
- A scan response is an allow-listed product summary; never return prices, balances or data belonging to another workspace.
- Barcode registry mutations are idempotent and audited. Product identity/SKU changes are outside this mission.
- Camera frames remain on-device. No image upload or remote decoding is introduced.
- Final operations use existing APIs, approval gates, idempotency keys and audit trails.

## Performance policy

- Decoder code is lazy-loaded; no camera/decoder work runs while closed or paused.
- Only one media stream and one decode loop are active per session.
- Process at a bounded interval and suppress repeated frame detections, without suppressing a later intentional scan.
- Keep the session queue bounded by item count and release media tracks, listeners and object references on close/unmount.

## Delivery sequence

1. Complete baseline audit and this architecture.
2. Add additive barcode registry/history migration and safe backfill.
3. Implement validation, resolution and permission-checked registry endpoints.
4. Implement scanner core, session manager, keyboard wedge and camera adapter.
5. Implement reusable accessible scanner dialog and tests.
6. Integrate catalog and POS drafts.
7. Integrate stocktake, inventory actions and purchase receiving drafts.
8. Assess manufacturing, branch transfer/distribution and fixed-asset adapters against their existing workflows.
9. Complete SQLite/MySQL migration lifecycle, PHPUnit, frontend contracts, TypeScript, build, browser/Axe and security checks.
10. Update both checkpoints with exact SHA and actual results; request explicit merge permission only when acceptance is complete.

## Known compatibility constraints at design time

The browser Barcode Detection API is not Baseline and is restricted to secure contexts in supported browsers. Therefore it cannot be the only decoder path. A maintained local decoder fallback is required for broad camera support. USB and Bluetooth scanners that emulate keyboards do not require Web Bluetooth and will use the same keyboard-wedge adapter.

## Acceptance gates

Do not claim 100% until continuous multi-scan works end-to-end, multi-barcode resolution is unambiguous and tenant-safe, existing domain workflows remain confirmation-controlled, and exact-head automated plus manual device/browser acceptance has been recorded.


## Implemented branch-transfer traceability adapter — 2026-12-30

Branch logistics now has a specific GS1 scan-to-transfer path without creating inventory movements during scanning or draft creation:

1. The scanner queue carries the raw code and detected symbology together with parsed GS1 data. The transfer form retains raw value, lot/serial identity and quantity per scanned entry; ordinary and traceable scans for the same product cannot be mixed in one row, and duplicate serials are rejected before submit.
2. On draft creation the server re-parses the raw value, verifies supported GS1 AIs and the product's registered GTIN inside the current tenant/workspace, then resolves the exact lot/serial against immutable inventory traceability units in the source warehouse. Metadata must match the ledger; selected quantities must be positive and sum exactly to the transfer row quantity. Serial allocations are whole-unit only.
3. The transfer item stores selected immutable traceability unit IDs and exact quantities in its nullable JSON allocation column. The migration down path refuses to remove that column while persisted allocations exist.
4. Approval remains unchanged and does not change stock. At shipment, the inventory transaction revalidates selected unit IDs and free quantities and uses those exact allocations instead of FEFO. The immutable movement ledger records source-out and transfer-in-transit identities; the transfer-specific transit warehouse carries the same selected units to the destination receive phase.
5. The branch-transfer history page resolves only tenant/workspace-scoped unit labels and renders lot/serial identifiers and quantities on both mobile and desktop. Transfer rows without explicit selections preserve existing FEFO handling for compatible non-traceable inventory.

Scanner data never causes remote URL navigation or stores lot/serial metadata in the product-wide barcode alias registry.
