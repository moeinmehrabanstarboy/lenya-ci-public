# Assistant Matin — Universal Scanner Development Checkpoint

- Date: 2026-12-26
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-universal-scanner`
- Branch base / latest implementation commit at mission start: `750458485f80ac9a5798574208905e6bccbc0843`
- `development` at start: `750458485f80ac9a5798574208905e6bccbc0843`
- `main` last observed: `0339f608ea3055254128e7008210a1311838a14d` (not modified)
- Progress: **approximately 25%** (weighted milestone estimate; not ready for handoff). Architecture, additive registry/history migration, workspace-scoped endpoints, initial validator and continuous multi-scan core are committed. Camera/HID adapters, UI, domain integrations and complete acceptance remain outstanding.

## Mission

Deliver Lenya Universal Scanner: reusable camera, USB HID and Bluetooth HID input, barcode/QR decoding, workspace-safe barcode resolution, continuous multi-scan sessions and real integrations with operational modules. Scanning only identifies products or populates drafts; it does not bypass official sales, purchasing, inventory or financial confirmation workflows.

## Requirements status

| Area | Status |
|---|---|
| Git preflight, base SHA and dedicated branch | Done |
| Existing catalog, SKU, barcode, tenant/workspace and operations audit | Done |
| Scanner Core and decoder contract | Done (decoder adapter pending) |
| Camera adapter, device selection, torch and lifecycle | Not started |
| USB/Bluetooth keyboard-wedge adapter | Not started |
| Barcode/QR symbologies, validation and GS1 parsing | In progress — initial EAN/UPC/ITF/GS1 validator; GS1 regression fix committed below |
| Multi-scan session, queue, deduplication, undo and pause/resume | Done (core, not UI integration) |
| Multi-barcode registry, uniqueness and immutable history | In progress — migration and APIs implemented; exact-head tests pending |
| Safe product resolver and unknown-item flow | In progress — resolver API and unknown/inactive/ambiguous states implemented |
| Catalog integration | Not started |
| POS integration | Not started |
| Inventory/stocktake integration | Not started |
| Purchasing/receiving integration | Not started |
| Manufacturing and batch/serial integration | Not started |
| Branch transfers/distribution integration | Not started |
| Fixed-asset QR integration | Not started |
| Accessible responsive scanner UI | Not started |
| Unit, feature, frontend, browser/Axe and CI acceptance | Not started |
| Developer documentation and final handoff | In progress |

## Baseline findings

- Existing product table: `operations_products`; SKU is workspace-scoped and distinct from barcode.
- Existing barcode: nullable `operations_products.barcode`, one code per product in current form; indexed, with service-layer duplicate checks, but no multi-barcode association table.
- Store variants use `operations_products.parent_product_id`; scanner lookup must return the exact variant row.
- Shared service: `app/Services/Operations/SharedOperationsService.php`; it enforces current tenant, active tenant/workspace membership, profile access, module permissions, branch access, entitlement and audited/idempotent operations.
- Existing official routes include catalog, inventory adjustment, transfers, stocktakes, purchase order/receipt, sales, POS posting and cash-register operations.
- No scanner subsystem or barcode association table was found in the initial repository tree.
- The existing global checkpoint is shared by other assistants; scanner-specific detail is recorded here, with only a short handoff appended to the global checkpoint.

## Files created/changed in this checkpoint commit

- `docs/scanner/UNIVERSAL-SCANNER-ARCHITECTURE.md` — initial architecture and delivery plan.
- `docs/ai-execution/assistant-matin/DEVELOPMENT_CHECKPOINT.md` — this durable mission checkpoint.
- `docs/DEVELOPMENT_CHECKPOINT.md` — appended the concise mission preflight entry.

No application source, dependency or migration has been changed yet.

## Migrations and database

- None created or run.
- Next migration must be additive, preserve legacy `operations_products.barcode`, preserve SKU, scope uniqueness by `tenant_id + workspace_id`, backfill only unambiguous legacy values, and retain immutable barcode-change events.
- Never run destructive database resets or alter live records.

## Tests and CI

- Base SHA: `750458485f80ac9a5798574208905e6bccbc0843`.
- GitHub combined status returned an empty statuses collection; no CI pass is claimed.
- No tests have been run for this mission.
- Local GitHub clone was unavailable in the execution container because DNS resolution to github.com failed; implementation and commits are being performed through the connected GitHub repository interface. Exact-head GitHub Actions will be used for automated validation.
- Device camera, physical USB/Bluetooth scanner, local WAMP and browser/Axe manual tests remain owner/device acceptance items.

## Problems and architecture decisions

- Browser Barcode Detection API is not Baseline and requires a secure context; it cannot be the only camera decoder.
- USB and Bluetooth keyboard-emulation readers will use the focused keyboard-wedge adapter; avoid needless WebUSB/Web Bluetooth dependency.
- Preserve the existing single barcode field as primary/legacy compatibility while introducing a separate registry for multiple identifiers.
- Do not let QR links auto-navigate. Treat QR/Data Matrix values as typed opaque payloads until the domain adapter explicitly interprets them.
- Unknown and ambiguous codes must never guess a product.

## Last completed step

- Verified repository metadata, current development commit, main commit, branch absence and existing operation/catalog contracts.
- Created `feature/lenya-universal-scanner` from the exact observed development HEAD.
- Wrote the initial architecture and this checkpoint.

## Exact next action

1. Re-read the current branch head and this checkpoint.
2. Finish the baseline audit of catalog creation/update, POS drafts, stocktakes and purchase receipts.
3. Implement the additive multi-barcode registry/history migration and pure barcode value validator with regression tests.
4. Implement permission-checked resolver and registry endpoints that reuse the existing SharedOperationsService context.
5. Commit each meaningful milestone and immediately update this checkpoint with exact SHA and test results.

## Git invariants

- Work only on `feature/lenya-universal-scanner`.
- Keep `main` unchanged.
- Do not merge, rebase, cherry-pick or merge any PR.
- Do not force-push or rewrite another assistant's history.
- Ask for explicit merge permission only after all implementation and acceptance gates are complete.

## Exact-head CI findings and GS1 correction — 2026-12-26

- Exact tested implementation SHA: `bb8de73b263ad325f33130248abadb6bcee1b6e1`.
- Security Audit run `52014566117`: passed.
- SQLite full PHPUnit run `52014566091`: 2,014 passed, 13 skipped, 1 error (2,015 total). The only error was the new GS1 parser test.
- MySQL 8.4 run `52014566061`: 2,012 passed, 2 skipped, 1 failed. The only failure was the same GS1 validator test; the latest three migrations including the scanner registry successfully rolled back and reapplied.
- Root cause: PHP converts numeric string keys such as `10` and `17` into integer array keys; strict comparison of the input substring to the integer candidate rejected valid GS1 AIs. Fix: cast each candidate back to string before comparison. This is a parser bug, not a MySQL/SQLite migration problem.
- Fix commit will be recorded immediately after this checkpoint update. Next: rerun full SQLite + MySQL + security on the corrected exact SHA and verify format/frontend contracts.
- No changes to `main`; no merge, rebase or PR merge.
