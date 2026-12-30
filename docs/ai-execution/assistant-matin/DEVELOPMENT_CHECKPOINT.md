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

## Requirements status (historical initial state; superseded by the current status below)

| Area | Status |
|---|---|
| Git preflight, base SHA and dedicated branch | Done |
| Existing catalog, SKU, barcode, tenant/workspace and operations audit | Done |
| Scanner Core and decoder contract | Done — common decoder/session contracts and browser integration |
| Camera adapter, device selection, torch and lifecycle | Partial — reader-only ZXing WASM is bundled locally and loaded lazily; rear-camera preference and track cleanup exist; device switching, torch and device testing remain |
| USB/Bluetooth keyboard-wedge adapter | Done — dedicated focused-field keyboard wedge for USB/Bluetooth HID; no global key capture |
| Barcode/QR symbologies, validation and GS1 parsing | Partial — EAN-13/8, UPC-A/E, ITF/ITF-14, Code 128/39, QR/Data Matrix and a bounded GS1 AI subset; full symbology/AI coverage remains |
| Multi-scan session, queue, deduplication, undo and pause/resume | Done — UI queue, quantity, camera dedupe, undo, remove, cancel and apply-to-draft |
| Multi-barcode registry, uniqueness and immutable history | Done — additive registry/backfill, workspace hash uniqueness, immutable events, soft deactivation and product manager UI |
| Safe product resolver and unknown-item flow | Done — workspace-scoped allow-listed product summary and unknown/inactive/ambiguous states |
| Catalog integration | Done — scan primary barcode into draft and manage multiple identifiers per product |
| POS integration | Partial — continuous scan populates the official POS draft; no automatic posting/payment |
| Inventory/stocktake integration | Partial — stocktake draft population; inventory adjustments and warehouse transfers remain |
| Purchasing/receiving integration | Partial — purchasing order draft population; purchase receipt scanning remains |
| Manufacturing and batch/serial integration | Not started |
| Branch transfers/distribution integration | Not started |
| Fixed-asset QR integration | Not started |
| Accessible responsive scanner UI | Partial — RTL-capable dialog, labels/status announcements, queue and keyboard path; full keyboard/screen-reader/mobile/Axe review remains |
| Unit, feature, frontend, browser/Axe and CI acceptance | In progress — validator/core/service tests added; latest exact-head GitHub Actions pending; no device/Axe pass claimed |
| Developer documentation and final handoff | In progress |

## Baseline findings

- Existing product table: `operations_products`; SKU is workspace-scoped and distinct from barcode.
- Existing barcode: nullable `operations_products.barcode` remains the compatibility primary; an additive `operations_product_barcodes` registry now holds aliases and immutable history. The legacy column has an existing workspace-scoped unique constraint; never bypass it or fabricate duplicate legacy records.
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

- Scanner registry migration `2026_12_26_141500_create_operations_product_barcodes.php` is implemented. CI migration rollback/reapply was observed on earlier exact-head run; the latest MySQL full suite is currently running.
- Next migration must be additive, preserve legacy `operations_products.barcode`, preserve SKU, scope uniqueness by `tenant_id + workspace_id`, backfill only unambiguous legacy values, and retain immutable barcode-change events.
- Never run destructive database resets or alter live records.

## Tests and CI

- Base SHA: `750458485f80ac9a5798574208905e6bccbc0843`.
- GitHub combined status returned an empty statuses collection; no CI pass is claimed.
- Local tests are not available in the execution container because GitHub DNS resolution blocks cloning. Automated test execution is through exact-head GitHub Actions; current result details are in the dated progress section below.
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

## Current implementation state — 2026-12-26 (updated)

- Active branch HEAD: `01ea778caa62a973cd84fcdc43dba0d2cdfc1c36` (`fix(scanner): retain alias formats and refresh registry feedback`).
- `development` observed during this checkpoint update: `0d6410995a8e38f6850dbcb4eb8f28daaccb007e`.
- Protected `main` observed: `0339f608ea3055254128e7008210a1311838a14d`; no writes were made to it.
- Progress estimate: **approximately 45%**. This reflects implementation coverage, not acceptance completion.
- Delivered in code:
  - Additive `operations_product_barcodes` registry, deterministic value hashes, workspace uniqueness, immutable barcode event table/triggers, and safe backfill of unambiguous old primary codes.
  - Existing product primary barcode/SKU contracts are preserved; unknown, inactive and ambiguous identifiers are differentiated by the scoped resolver.
  - Validator and tests for EAN/UPC/ITF, Code 128/39, QR/Data Matrix opaque values and a bounded GS1 subset; GS1 numeric-AI strict-comparison regression fixed.
  - Continuous multi-scan queue with camera frame deduplication, quantity editing, undo, remove, pause/resume/cancel/apply and per-item values/formats.
  - Dedicated USB/Bluetooth HID keyboard-wedge adapter; only the scanner input captures keystrokes.
  - Reader-only `zxing-wasm@3.1.9` is lazy-loaded; the WASM file is bundled into Lenya's own Vite assets, and decoded frames are processed locally.
  - Shared scanner dialog; scanned items populate the existing catalog primary-code field, POS/sales/purchase order drafts and stocktake draft without automatically posting or moving stock.
  - Product barcode manager supports multiple aliases, manual/scanned registration, primary switch and soft deactivation; product history is retained.
  - Legacy primary rows are represented synthetically until the first registry write reconciles them; feature tests cover this path.
- Important files include:
  - `app/Services/Operations/BarcodeValue.php`
  - `app/Services/Operations/SharedOperationsService.php`
  - `app/Http/Controllers/Workspaces/Operations/UniversalScannerController.php`
  - `database/migrations/2026_12_26_141500_create_operations_product_barcodes.php`
  - `routes/operations.php`
  - `resources/js/lib/universal-scanner-core.mjs`, `universal-scanner-core.d.mts`, `universal-scanner-camera.ts`
  - `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx`, `product-barcode-manager.tsx`, `operations-live-page.tsx`
  - `tests/Unit/Operations/BarcodeValueTest.php`, `tests/Feature/Operations/UniversalScannerServiceTest.php`, `tests/Frontend/Scanner/universal-scanner.test.mjs`
- Test/CI facts:
  - Exact current SHA `01ea778caa62a973cd84fcdc43dba0d2cdfc1c36`: Tests run `52017705202` is pending; Security Audit `52017705174` is queued. No pass is claimed yet.
  - MySQL 8.4 run `52017669909` is in progress on ancestor SHA `19e879e2628ccc7cf9588a0d792aa9bd882a61f2`, which already contains the server-side barcode registry, endpoint and legacy-reconciliation test. Await its actual result; it was not run on the current frontend-only follow-ups.
  - Security Audit run `52017527369` succeeded on ancestor SHA `cb35e6e1c61ef14c8c69687396de6e4fa8645836`; latest SHA has a separate pending security run.
  - Earlier full SQLite/MySQL validation exposed only the GS1 numeric-AI parser bug; the code fix was committed. Do not count cancelled exact-head reruns as passes.
  - `scanner-lockfile-refresh` workflow completed successfully and synchronized package-lock; the temporary workflow was removed after the lockfile bot commit.
  - No local WAMP, physical USB/Bluetooth scanner, camera device, browser/Axe or screen-reader tests have been performed.
- Remaining implementation: camera device selector and torch (where hardware supports them), reliable manual/browser acceptance; scan integration into purchase receiving, inventory adjustment and warehouse transfer, manufacturing/serial/batch and fixed-asset QR workflows; fuller GS1 application-identifier coverage; additional scanner/browser/security/regression tests.
- Next: verify current exact-head tests, MySQL and security; fix any failures; then extend the reusable scanner to purchase receiving and the remaining inventory documents. Update this checkpoint at each substantive milestone.
- Git invariants continue: work only on `feature/lenya-universal-scanner`; keep `main` unchanged; no merge, rebase, cherry-pick or PR merge; no force-push.

## Current implementation state — 2026-12-26 (verified against live branch)

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-universal-scanner`.
- Exact HEAD: `2402526b355ce5e76619d2a69767a3a797c05543` — `test(scanner): isolate branch transfer scan draft contract`.
- `development` observed: `cce9f4b93e9af0a17f1b2e90f9764d961b5295e9` (`style(frontend): apply repository Oxfmt`).
- Protected `main` observed: `0339f608ea3055254128e7008210a1311838a14d` (`Merge development checkpoint update into main

Record the completed development promotion in the durable checkpoint.`); no commit or file write was made to `main`.
- Weighted progress estimate: **approximately 70%**. This is implementation coverage, not final test acceptance or merge readiness.

### Implemented areas

- Repository preflight, architecture and durable mission checkpoints.
- Additive multi-barcode registry and immutable event history; legacy primary barcode/SKU compatibility; SHA-256 workspace uniqueness and safe legacy backfill.
- Workspace-safe resolver, differentiated unknown/inactive/ambiguous results, and product alias management UI.
- Shared scanner core with continuous session, queue, quantity, camera-frame dedupe, undo/remove/cancel/apply, and source metadata.
- USB/Bluetooth HID keyboard-wedge adapter that captures only inside the dedicated scanner input.
- Camera decoder: lazy reader-only `zxing-wasm@3.1.9`, local Vite-served WASM asset, device enumeration/selection, rear camera preference, capability-gated torch and track cleanup.
- Format normalization/validation including EAN/UPC, ITF/ITF-14, Code 128/39/93, GS1-128/DataBar families, QR/Micro QR, Data Matrix, PDF417 and Aztec; GS1 parsing remains a bounded supported-AI subset.
- Catalog primary barcode and multi-alias workflows; POS/sales/purchase order draft lines; purchase receipt lines capped at remaining amount; inventory adjustment/transfer and stocktake draft paths.
- Fixed asset QR/asset-code and serial resolver scoped by tenant/workspace/branch; UI lookup and scan-to-fill registration. Lookup is read-only.
- Manufacturing order material resolver scoped to the exact in-progress order, stock-supplied reserved material, tenant/workspace and branch; UI fills the existing consumption form only. Latest server allowance is carried through the scan session and applied as a cap.
- Branch transfer UI scans and groups products/quantities into the transfer draft only; warehouses remain explicitly selected and createDraft revalidates workspace, both branches and warehouses.
- Frontend scanner integration tests cover inventory, purchase receipt, operation confirmation, camera capabilities, quantity precision, fixed assets, production and branch transfers.

### Recent implementation commits

- `c5b8f9a0db8b965d1c471e69bd46ad56e0379ebc` — populate branch transfer drafts from barcode scans.
- `ed7283da8b3bca62b4a3f9488b953cd9dfc4da47` — accept canonical GS1 DataBar format names.
- `2402526b355ce5e76619d2a69767a3a797c05543` — isolate branch transfer scan draft contract.

### Key files

- `app/Services/Operations/BarcodeValue.php`
- `app/Services/Operations/SharedOperationsService.php`
- `app/Http/Controllers/Workspaces/Operations/UniversalScannerController.php`
- `database/migrations/2026_12_26_141500_create_operations_product_barcodes.php`
- `routes/operations.php`
- `resources/js/lib/universal-scanner-core.mjs`, `universal-scanner-core.d.mts`, `universal-scanner-camera.ts`
- `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx`, `product-barcode-manager.tsx`
- `resources/js/components/workspaces/operations/operations-live-page.tsx`
- `resources/js/pages/workspaces/fixed-assets/index.tsx`
- `app/Http/Controllers/Workspaces/WorkspaceFixedAssetController.php`, `routes/advanced-finance.php`
- `app/Services/Manufacturing/ManufacturingService.php`, `app/Http/Controllers/Manufacturing/ManufacturingController.php`, `routes/manufacturing.php`, `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/branches/transfers/index.tsx`
- `tests/Unit/Operations/BarcodeValueTest.php`, `tests/Feature/Operations/UniversalScannerServiceTest.php`, `tests/Feature/Financial/FixedAssetRegisterTest.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`
- `tests/Frontend/Scanner/universal-scanner.test.mjs`, `universal-scanner-integration.test.mjs`

### Exact-head CI and test status

- Security Audit on exact HEAD `2402526b355ce5e76619d2a69767a3a797c05543`: run `52020643123`, **success**.
- Tests on exact HEAD: run `52020643151`, **in progress**; quality job is currently running the complete SQLite PHPUnit suite. No test pass is claimed until the workflow completes.
- Operations MySQL on exact HEAD: run `52020643178`, **pending**; no MySQL pass is claimed.
- Earlier ancestor runs were cancelled when the branch advanced; they are not counted as passes. Security passes on ancestors are not substituted for the exact-head result.
- Local PHPUnit/npm build/TypeScript commands have not been run in this environment because the local repository clone could not be reached (GitHub DNS failure).
- Physical scanners/camera, WAMP browser, device selection, torch, browser matrix, screen reader and Axe/manual accessibility acceptance have not been performed.

### Remaining work

- Broaden GS1 application-identifier parsing beyond the current bounded subset and validate symbology constraints against representative fixtures.
- Evaluate serial/lot/expiry and manufacturing finished-output scans; current manufacturing integration covers reserved stock material issue, not full batch/serial genealogy.
- Complete exact-head SQLite/MySQL/security/format/type/build suites; diagnose any failures rather than accepting cancelled workflows.
- Complete camera/USB/Bluetooth physical-device, local WAMP, mobile, screen-reader and Axe acceptance.
- Review all resolver and mutation routes for permission/branch scoping, output minimization, throttling and audit/idempotency.
- Reconcile both checkpoints again after each substantive commit.

### Next action

1. Allow exact-head SQLite quality run `52020643151` and MySQL run `52020643178` to report actual results.
2. Fix failures and rerun complete CI on the latest exact HEAD.
3. Expand serial/lot/output scanning only after verifying the existing manufacturing contracts and tests.
4. Request explicit merge permission only after implementation and acceptance gates are complete.

### Git invariants

- Work only on `feature/lenya-universal-scanner`.
- Keep `main` unchanged.
- No merge, rebase, cherry-pick or PR merge; no force-push.


## Latest implementation status — 2026-12-26

- Active feature branch: `feature/lenya-universal-scanner`.
- Last implementation commit before this documentation-only checkpoint: `97ab9b8aa6abf09ea070e5d0ddb4c83cb04eb1ab` — `feat(scanner): parse GS1 asset and production identifiers`.
- `development` observed: `66fb117fe67a095737c0e3084e3deb21c655d71b` (`style(frontend): apply repository Oxfmt`); it was not modified by this scanner work.
- Protected `main` observed: `0339f608ea3055254128e7008210a1311838a14d`; no writes were made to it.
- Weighted implementation estimate: **approximately 75%**. This is scope coverage, not acceptance completion or merge readiness.

### Additional work completed since the prior checkpoint
- Extended the bounded GS1 parser in both PHP and JavaScript with asset/production identifiers AI 8002, 8003 (GRAI), 8004 (GIAI), 8006 (ITIP), 8008 (production date/time), 8017 and 8018 (GSRN).
- Added format-specific validation: GRAI prefix and check digit, ITIP GTIN check digit, GSRN Mod-10 check digit, date/time length and hour/minute/second ranges.
- Added parser regression fixtures for valid and invalid asset/time identifiers.
- Added GS1 traceability fields to scan-session identity so distinct GRAI/GIAI/ITIP values are not coalesced under the same SKU. GRAI with a serial suffix, GIAI, ITIP, AI 8002, AI 21 and AI 250 are treated as unique serialized units; duplicate scans of the same serialized identifier do not increment quantity.
- Expanded scan queue presentation for production/packing/best-before/sell-by/expiry dates, Lot, Serial, package count, net weight, GRAI, GIAI, ITIP, production date/time and GSRN. AI 30/37 values are shown for review; they do not automatically change operation quantities.
- Fixed HTML quantity input validation so `min` and `step` both match the operation precision of four decimal places.
- Manufacturing material resolver accepts GTIN embedded in GS1 AI 01/02 and resolves through the registered/legacy UPC/EAN mapping, while still limiting results to reserved stock material on the exact in-progress order and authorized branch.
- Generic resolver detects GS1 element syntax (`]`C1, FNC1 group separator or parenthesized AI notation) even when a keyboard-wedge scanner does not report a symbology.
- Continued integrations include branch transfer draft fill, fixed-asset QR lookup/registration fill, purchase receipt quantity cap and manufacturing material consume form fill. Scanning alone does not submit or post any operation.

### Important traceability boundary
- GS1 attributes are parsed, validated, retained in the in-memory scan queue and exposed for review.
- Repository audit did not identify a general stock-lot/serial genealogy ledger or lot-balance model. These attributes are **not yet persisted as structured lot/serial/expiry movements**. Do not describe the current scanner as providing end-to-end batch/serial genealogy. A future additive inventory traceability domain is still required for that.
- AI coverage is a deliberately bounded supported subset, not the complete GS1 General Specifications. Unknown AIs remain rejected instead of guessed.

### Exact-head automated validation
- On implementation HEAD `97ab9b8aa6abf09ea070e5d0ddb4c83cb04eb1ab`:
  - Security Audit run `52023874156`: **success**.
  - SQLite Tests run `52023874278`: **in progress**, quality job running full SQLite PHPUnit suite.
  - MySQL 8.4 run `52023874205`: **in progress**, full Laravel suite running after migration setup.
- No full test-suite pass is claimed until both SQLite and MySQL workflows complete successfully on the same implementation HEAD.
- Local WAMP/PHPUnit/npm build/TypeScript commands, physical camera and USB/Bluetooth device tests, browser matrix, screen-reader and Axe acceptance have not been performed in this execution environment.

### Remaining work and next action
1. Allow exact-head SQLite and MySQL suites to finish; inspect and fix every failure, then rerun the complete suites on the latest implementation.
2. Finish route/permission/idempotency and cross-database review; extend regression tests for GS1 traceability and scan integrations.
3. Decide and implement a proper additive inventory lot/serial/expiry persistence model before claiming batch genealogy. This must preserve current stock valuation and official posting workflows.
4. Complete physical camera/HID, WAMP, mobile, screen-reader and Axe acceptance.
5. Update this checkpoint after each substantive milestone. Ask for explicit merge permission only after implementation and acceptance gates are complete.

### Git invariants
- Continue only on `feature/lenya-universal-scanner`.
- Keep `main` unchanged.
- No merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## Defensive HID payload bound — 2026-12-26

- Current branch: `feature/lenya-universal-scanner`.
- Latest code/test HEAD: `e3c4f5ca461200defc6881139c36fd74cd95c31c`.
- Implementation commit: `e9b7088deea3cb97cbb17a7823a5c81e526248d3` — `KeyboardWedgeAdapter` now clamps both configured minimum and maximum lengths to the hard 512-character scan limit. Previously an oversized `minLength` could raise the effective `maxLength` above the global limit.
- Regression commit: `e3c4f5ca461200defc6881139c36fd74cd95c31c` — verifies oversized bounds are clamped and the 513th character is rejected/reset.
- Changed files: `resources/js/lib/universal-scanner-core.mjs`, `tests/Frontend/Scanner/universal-scanner.test.mjs`, and this checkpoint.
- Automated validation: no workflow run or combined status was returned yet for exact HEAD `e3c4f5ca461200defc6881139c36fd74cd95c31c`; therefore this change is not yet CI-verified. Local Node execution is unavailable in this GitHub-only environment.
- Existing scanner state carried forward: GS1 integer-key parser correction, cross-runtime GS1 handling, USB/Bluetooth HID support, ZXing Code 93/Micro QR/PDF417/Aztec normalization, fixed-asset QR lookup and reserved production-material scan are implemented; all scan integrations remain draft/confirmation controlled.
- Weighted mission estimate remains approximately **75%**; not merge-ready. Structured lot/serial/expiry genealogy persistence and physical device/WAMP/browser/Axe/screen-reader acceptance remain outstanding.
- Next: verify CI for this exact HEAD; fix only reproduced failures; then design the additive traceability ledger against the actual inventory posting contracts before claiming end-to-end genealogy.
- Git invariants: continue only on `feature/lenya-universal-scanner`; keep `main` unchanged; no merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## GS1 equivalent-alias resolution hardening — 2026-12-26

- Code/test HEAD: `d6142b4b717889b0e00798e5a27674b7d4205609`.
- Found and fixed a resolver edge case: a product may have an inactive historical EAN alias and a still-active UPC alias representing the same GTIN-14. The old unordered candidate selection could return `inactive` based on whichever row the database returned first, despite a valid active alias for that same product.
- Resolver now rejects cross-product ambiguity as before, prefers an active alias when all candidates belong to one product, and returns inactive only when no active equivalent remains. Candidate retrieval is ordered by ID for deterministic behavior.
- Added feature regression covering a legacy primary EAN deactivation followed by GS1 DataBar/GTIN-14 resolution through the active UPC alias.
- Relevant commits: `98b569ad94e9a0ccfef7ba28df01e85ad5f34ebe` (resolver fix), `697ceba70f52ccc624e699406d73e0e65617ede8` (regression test), `d6142b4b717889b0e00798e5a27674b7d4205609` (deterministic candidate ordering).
- Combined status and workflow lookup for exact code/test SHA `d6142b4b717889b0e00798e5a27674b7d4205609` returned no rows/runs. No CI pass is claimed; local PHPUnit remains unavailable.
- Previous HID hard-bound fix remains in branch: both scanner input bounds clamp to 512 characters with a frontend regression test.
- Mission estimate remains approximately **75%**. Main remaining engineering gap: persisted lot/serial/expiry movements linked to official stock movements, with no change to valuation or posting controls. Physical device and owner WAMP/browser/Axe acceptance also remain.
- Next: verify CI as available; audit stock movement callers and design/implement the additive lot-traceability ledger with idempotent per-movement allocations and branch/workspace scope.
- Git invariants: work only on `feature/lenya-universal-scanner`; `main` unchanged; no merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## GS1 GTIN cross-alias ambiguity and inactive-direct fallback — 2026-12-26

- Exact implementation/test HEAD before checkpoint sync: `3d71f4be98b0eb59d47fb81baa8d9a4e63cea112`.
- Root cause: GS1 resolution previously queried the exact barcode first and only searched equivalent GTIN-13/UPC representations when no exact row existed. This could (a) return an inactive exact record despite an active equivalent alias for the same product, or (b) silently select the exact record even when an equivalent representation belonged to another product.
- Fix in `app/Services/Operations/SharedOperationsService.php` (`bad4181676fa270ba4533349678e3b32c8f2042b`): query all exact/equivalent registry identifiers together; compare the union of registry and legacy-primary product IDs; return `ambiguous` when more than one product owns a representation; prefer an active exact/alias row; when registry history is inactive, allow an active same-product legacy primary; preserve `inactive` when no active equivalent exists.
- Regression tests in `tests/Feature/Operations/UniversalScannerServiceTest.php` (`3d71f4be98b0eb59d47fb81baa8d9a4e63cea112`): an inactive exact GTIN row resolves through the same product's active legacy UPC; direct GTIN and normalized UPC owned by different products are rejected as ambiguous.
- Related prior fixes remain: HID hard limit clamps both min/max to 512 characters; active normalized GS1 alias is selected deterministically.

### Exact-head CI
- Tests run `52027790088`: pending; no test result claimed yet.
- Security Audit `52027790127`: in progress.
- Operations MySQL `52027790071`: in progress.
- No local PHP/Node test run is claimed; current environment has no repository working copy. Wait for exact-head Actions results before asserting pass/fail.

### Branch coordination
- Active branch remains `feature/lenya-universal-scanner`.
- Live compare: branch is **80 commits ahead / 26 commits behind** current `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. It is diverged; do not rebase, merge or cherry-pick without explicit authorization. Continue only with self-contained scanner fixes until the owner decides how to reconcile the branch.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no write to `main` was made.
- Read-only review of newer development history found stock movement and stocktake documents now receive DB-level immutability protections. Any future lot/serial traceability design must append immutable allocation records linked to official movement IDs, never mutate historical stock ledger rows or bypass the official stock/valuation transaction.

### Next actions
1. Collect exact-head SQLite/frontend, MySQL and security workflow outcomes; repair only reproduced failures and rerun the latest exact SHA.
2. Continue self-contained scanner correctness and accessibility work while the feature branch remains diverged.
3. Before implementing lot/serial balance persistence, reconcile with the newer immutable stock movement/stocktake contracts after explicit owner-approved branch integration strategy; retain the current no-merge/no-rebase rule.
4. Physical camera/HID, WAMP/browser/mobile/Axe/screen-reader acceptance remains outstanding.

- Git invariants: work only on `feature/lenya-universal-scanner`; keep `main` unchanged; no merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## CI status refresh — 2026-12-26

- Code/test SHA under validation: `3d71f4be98b0eb59d47fb81baa8d9a4e63cea112`.
- Security Audit run `52027790127`: **success**.
- Tests run `52027790088`: still **pending**; the workflow returned no job rows yet, so no SQLite/frontend quality result is available.
- Operations MySQL run `52027790071`: **in progress** (mysql job running).
- Combined commit statuses are empty; Actions run states above are the current evidence. No SQLite/MySQL pass is claimed.
- No new application changes were made in this refresh; branch and scope remain unchanged.

## Exact decimal scanner-draft quantity handling — 2026-12-26

- Implementation commit: `34418b1c0f4f950715f35d96a6d9c5dbecd53711` — `operations-live-page.tsx` now uses the existing BigInt-backed finance helpers (`sumDecimalAmounts`, `compareDecimalAmounts`, `remainingDecimalAmount`) for scanned purchase receipt quantity additions, order draft accumulation and stocktake count accumulation. This removes JS floating-point conversion/addition from those scanner-driven draft paths and keeps four-decimal precision.
- Receipt draft processing compares and caps decimal strings exactly; malformed/out-of-range arithmetic is skipped rather than written as rounded/float output. The official receipt form and existing confirmation still perform the final server operation.
- Regression commit: `0cceed98cbab2f6eece13b93a0c60e350bef3e2e` — updates scanner integration contract tests to require the exact decimal helpers and reject float arithmetic in scanned quantity accumulation.
- Changed files: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`, and this checkpoint.
- Exact-head GitHub Actions for test SHA `0cceed98cbab2f6eece13b93a0c60e350bef3e2e`: Tests run `52028211721` pending; Operations MySQL run `52028211757` pending; Security Audit run `52028211751` in progress. No suite pass claimed yet.
- Local Node/PHPUnit/build/TypeScript commands were not run in this GitHub connector-only environment. Use exact-head Actions results; do not imply local execution.
- Branch state at preflight: `feature/lenya-universal-scanner` is 84 commits ahead / 26 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. This is a true divergence; no merge/rebase/cherry-pick is authorized. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Progress estimate remains approximately **76%** (weighted implementation estimate, not acceptance completion). Structured inventory lot/serial/expiry allocation persistence, full traceability workflows, physical camera/USB/Bluetooth tests, WAMP/browser/mobile/Axe/screen-reader acceptance remain outstanding.
- Next: verify current exact-head CI and fix actual failures; continue self-contained camera/keyboard/session and accessibility hardening. Do not start a deep schema integration into immutable stock ledgers until the owner authorizes reconciliation of the diverged branch with current development.
- Git invariants: work only on `feature/lenya-universal-scanner`; keep `main` unchanged; no merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## Exact decimal arithmetic and camera decode cadence — 2026-12-26

### Exact decimal draft quantities
- Implementation commit: `34418b1c0f4f950715f35d96a6d9c5dbecd53711`.
- Scanner-driven purchase receipt draft increments, sales/POS order draft accumulation and stocktake count accumulation now use the existing BigInt-backed finance helpers: `sumDecimalAmounts`, `compareDecimalAmounts`, and `remainingDecimalAmount`.
- Receipt scan increments are compared/capped against the remaining quantity without JS floating-point conversion. Invalid decimal arithmetic is skipped instead of being rounded into the draft. The official form and backend operation confirmation remain unchanged.
- Regression contract commit: `0cceed98cbab2f6eece13b93a0c60e350bef3e2e` checks exact decimal arithmetic and rejects float-based accumulation in scanner apply paths.

### Bounded camera decoding
- Implementation commit: `51586d53d8ed5d26ba633c1da8807a94b84d6320` adds `CAMERA_DECODE_INTERVAL_MS = 120` and uses the requestAnimationFrame timestamp to invoke WASM decoding at most once per 120ms, instead of invoking it on every display refresh.
- Regression contract commit: `176f25cab663608158ea537af0499e9607bce628` asserts that the decode loop is explicitly throttled and remains scheduled while camera is active.
- Rationale: maintain a smooth preview while limiting decoder work to about 8.3 checks/second, reducing unnecessary CPU/battery use on mobile/low-power devices.

### Validation and branch
- Exact test SHA: `176f25cab663608158ea537af0499e9607bce628`.
- Tests run `52028316161`: pending; no quality/frontend result surfaced yet.
- Security Audit `52028316215`: queued.
- Operations MySQL `52028316204`: queued.
- Earlier exact test SHA `0cceed98cbab2f6eece13b93a0c60e350bef3e2e`: Tests `52028211721` pending/no job rows; MySQL `52028211757` pending at install step; Security Audit `52028211751` succeeded. These earlier results do not replace exact latest run.
- Local Node/PHPUnit/TypeScript/build/browser tests were not run in this GitHub connector-only environment. No suite pass claimed.
- Current compare: feature branch is 90 commits ahead / 26 behind current `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`; branch remains diverged. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no writes to it.
- Weighted progress estimate: approximately **77%**. Remaining: structured lot/serial/expiry stock allocation domain and end-to-end genealogy; expanded GS1 fixtures/application identifiers; exact-head CI completion; physical camera/HID device and WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect current exact-head CI, fix actual failures; continue camera source lifecycle, keyboard input reliability, scan queue safety and accessibility. Do not merge/rebase/cherry-pick while the branch is diverged without explicit owner approval.
- Git invariants: only `feature/lenya-universal-scanner`; no `main` changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## Camera lifecycle and stale-startup hardening — 2026-12-26

- Code commit `2a06f90b54065ad05a113ba87c717e9fbd57bcc9`: listen for the active media track's `ended` event, stop/release the camera and show a useful recovery message if the physical camera disconnects. Add generation guards after awaited device enumeration and after `video.play()` so a closed/switched session cannot revive stale camera state.
- Code commit `be70dafe80843587bc351dd2c51513173e17913d`: after lazy decoder initialization, check the camera generation before calling `getUserMedia`. If the dialog was closed or the source changed while WASM initialized, dispose the decoder and do not request camera permission.
- Regression commits `48a84ee0c060c69bf71140cb0df51f930c39a666` and `cc94a1cbdf46cd3457a69733a836ea4c68aed340`: assert track-ended handling, stale enumeration/play guards, and cancellation between decoder initialization and camera permission request.
- Earlier work carried forward: receipt/order/stocktake scanner quantities use BigInt-backed finance helpers; camera decode cadence is throttled to 120ms; keyboard HID payload limit is 512; GS1 resolver checks all direct/equivalent owners for ambiguity.

### Exact-head CI
- Latest test SHA: `cc94a1cbdf46cd3457a69733a836ea4c68aed340`.
- Tests run `52028449153`: pending.
- Security Audit `52028449149`: pending.
- Operations MySQL `52028449092`: queued.
- No suite pass claimed; no local Node/PHPUnit/type/build execution is available in this GitHub connector-only environment.

### Branch / next actions
- Live comparison: feature branch is 96 commits ahead / 26 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`; still diverged. Keep working only on this branch and do not merge/rebase/cherry-pick without explicit authorization. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Weighted mission estimate approximately **78%**. Remaining: structured lot/serial/expiry allocation persistence in the immutable stock ledger; complete GS1 accepted fixtures; exact-head CI; physical camera/HID device, WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: inspect the latest Actions; continue independent scanner lifecycle, device recovery, queue integrity and accessibility hardening. Defer deep lot-ledger schema until the diverged branch is reconciled with owner authorization.
- Git invariants: only `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## Bounded camera duplicate history — 2026-12-26

- Implementation commit `58b1c34ab7b70c17672ef8f5a665d71d838765b2`: cap the camera frame duplicate cache at 128 recent identities. On each accepted repeat outside the 850ms suppression window, refresh insertion order and evict oldest identities. The pending request set remains separately cleared in each resolver request's `finally` block.
- Regression commit `37867a330a6829abba98f5fa6f23abf068a2c5b7`: frontend contract verifies explicit capacity, refresh order and oldest-key eviction.
- Camera lifecycle improvements from prior commits: track `ended` event releases the stream; async generation guards after decoder initialization, device enumeration and `video.play()` prevent stale starts or permission prompts after dialog close/source switch. Decoder cadence is 120ms.
- Scanner draft quantity arithmetic uses existing BigInt-backed finance helpers in receipt/order/stocktake apply paths. GS1 resolver evaluates exact and equivalent codes together and rejects cross-product ambiguity. HID scan input remains bounded at 512 characters.

### Exact-head validation
- Latest test SHA: `37867a330a6829abba98f5fa6f23abf068a2c5b7`.
- Workflow/status query returned no runs/status rows at this moment; no pass/fail claimed. Previous SHA `cc94a1cbdf46cd3457a69733a836ea4c68aed340` had Tests `52028449153` pending, Security Audit `52028449149` pending and Operations MySQL `52028449092` queued.
- Local Node/PHPUnit/type/build/device/browser commands were not executed in this environment.

### Branch coordination and remaining work
- Last live compare before latest commits: 96 commits ahead / 26 behind development; common base `750458485f80ac9a5798574208905e6bccbc0843`. Recheck before any integration. Branch remains diverged. Do not merge/rebase/cherry-pick without explicit authorization. `main` untouched.
- Progress estimate approximately **79%**. Remaining: structured lot/serial/expiry stock allocation ledger; fuller GS1 fixtures/application identifiers; exact-head CI completion; physical camera/HID, WAMP/browser/mobile, Axe/screen-reader manual acceptance.
- Next: verify current Actions as soon as runs are listed; fix only actual failures; continue independently on scanner lifecycle, duplicate queue/memory bounds, device recovery and accessibility. Do not mutate official immutable inventory ledgers or add an unreconciled traceability schema while this branch is divergent.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## Scan queue precision, memory and undo integrity — 2026-12-26

### Implementation
- Commit `4ed0658d3e2c302bd99674afd4912f5282e757a0` introduced integer-unit (BigInt) arithmetic for scan queue quantity increments, a per-line cap of 1,000,000,000, explicit `quantity-limit` outcome, and a hard 256-entry core camera duplicate history. `totalQuantity` now totals integer units.
- Dialog commit `6db9a59f060330200f2ee724497f8556d988ff2b` now calculates and renders the scan summary with Lenya's exact decimal helpers and displays quantity-cap feedback.
- Commit `a5dc797b00e91a841ca79174c4a7a6f5f089d7cb` deep-copies `scannedValues`, `scannedCodes` rows and GS1 metadata when queue lines are cloned for snapshots/undo or external reads.
- Commit `405a286a83c34f236d3d6616732497bd232a0b4e` limits numeric quantity parsing to at most 10 whole digits before BigInt construction (still capped at one billion), preventing unbounded-length decimal strings from creating excessive parsing work.

### Regression tests and test-file repair
- Commit `d2a545437a48bccb4fb012576fb4f481f6cd6c03`: fractional increment, per-line ceiling and exact `0.1 + 0.2 + 0.3` total coverage.
- Commit `d2a241855f10a2f60ce3718942c532d5c94448a9`: exact decimal total UI and `quantity-limit` feedback contract.
- Commit `d7d1e00962f9bbfb014a64fe7e4ca10547858e39`: Undo restores scanned code arrays.
- Commit `ce847b3f35daccf8db922a1e2fb12fe6e8aefa15`: GS1 metadata cloned from a queue result cannot mutate the live queue.
- During review, an automated edit had duplicated the tail of `universal-scanner.test.mjs` and left an orphaned duplicate quantity-edit block. Fixed in commit `477b0aef6ad9dd74025997301319a284ac0eba48`; the file now has 544 lines / 33 unique test names, with no duplicate test names.
- Added oversized quantity-string regression in commit `5e15d90e3cb45cbef71f925863955ec283b991d5`.
- Changed files across this slice: `resources/js/lib/universal-scanner-core.mjs`, `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx`, `tests/Frontend/Scanner/universal-scanner.test.mjs`, `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`.

### Validation / next actions
- No local Node/PHPUnit/TypeScript/build/browser execution is available through the current GitHub connector-only session. Previous SHA `ce847b3f35daccf8db922a1e2fb12fe6e8aefa15` had Tests run `52028844293` pending with no job rows; MySQL `52028844284` in progress at initialization/checkout; Security Audit `52028844353` in progress. These checks do not cover the subsequent duplicate-test repair and bounded parser change.
- Recheck Actions for latest SHA `5e15d90e3cb45cbef71f925863955ec283b991d5` after push; do not claim a green suite until exact-head workflows finish.
- Branch was 109 commits ahead / 26 behind current `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`; still diverged. No merge/rebase/cherry-pick is authorized. `main` untouched.
- Mission estimate approximately **80%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movements, full acceptance fixtures for GS1, exact-head CI completion, physical camera/USB/Bluetooth devices, WAMP/browser/mobile/Axe/screen-reader acceptance.
- Continue only on `feature/lenya-universal-scanner`; no main changes, merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## Session-generation isolation and camera race hardening — 2026-12-26

### Resolver request lifecycle
- Commit `c83c1478b8981d239a70874e380db823e94a5188` adds a monotonically increasing scanner-session generation. Each resolve request captures both the current `MultiScanSession` object and generation. On success/error it updates the queue/UI only if both still match, preventing a delayed prior-session response from writing into a newly opened scanner session.
- Pending request keys are cleared only by the generation that created them; `busy` now reflects whether any current-session resolver requests remain. This prevents an old request's `finally` block from deleting a same-value request started after reopening.
- The camera frame loop checks its generation after asynchronous decode before consuming detections. Camera startup catch now ignores stale failures, so a failed old `getUserMedia` request cannot stop a newer active stream.
- Commit `11989d4984ba1ea47aaeef31a455e055e7206d5e` protects camera decode error and torch success/failure UI updates against stale stream generations and replaced media tracks.
- Regression commit `868989096482c43bc63c4958f48dfa4a1500c7e2` covers stale resolve session guards, pending-state ownership, stale camera startup, and frame-generation checks. Regression commit `5562614df9bc4eb431c9a2ee0c3247960522ac73` adds stale decoder-error and torch-result checks.

### Quantity, memory and queue snapshot hardening
- `MultiScanSession` uses BigInt integer units for four-decimal increments and aggregate quantity, rejects per-line quantities above one billion with `quantity-limit`, and bounds quantity input strings to 10 whole digits before BigInt parsing (`4ed0658d3e2c302bd99674afd4912f5282e757a0`, `405a286a83c34f236d3d6616732497bd232a0b4e`). Dialog total uses Lenya exact decimal helpers (`6db9a59f060330200f2ee724497f8556d988ff2b`).
- Core camera recent-frame map capped at 256; dialog-level recent camera map capped at 128 (`4ed0658d3e2c302bd99674afd4912f5282e757a0`, `58b1c34ab7b70c17672ef8f5a665d71d838765b2`).
- `cloneLine` isolates `scannedValues`, `scannedCodes` rows and GS1 metadata for snapshots, undo and returned queue data (`a5dc797b00e91a841ca79174c4a7a6f5f089d7cb`).
- An accidental duplicated suffix in `universal-scanner.test.mjs` was removed in `477b0aef6ad9dd74025997301319a284ac0eba48`; oversized-quantity regression added in `5e15d90e3cb45cbef71f925863955ec283b991d5`; keyboard OS auto-repeat is ignored with regression (`43760912cd557c14120c62c01eddbac3d0a202f1`, `9e6b0b0e5ec2c5dccab4ae55f2e2c6288d6d7931`).
- Latest scanner core test file: 556 lines, 34 test declarations, no duplicate test names. This is static file inspection only; it is not an executed test result.

### Validation / branch state
- Exact current code/test SHA: `5562614df9bc4eb431c9a2ee0c3247960522ac73`. `fetch_commit_workflow_runs` returned no associated runs at the time checked; no pass/fail is claimed. Previous SHA `ce847b3f35daccf8db922a1e2fb12fe6e8aefa15` had Tests run `52028844293` pending with no job rows, Operations MySQL `52028844284` in progress, Security Audit `52028844353` in progress. These do not validate later commits.
- Local Node/PHPUnit/TypeScript/build/browser/device acceptance was not run through this GitHub connector-only session.
- Current compare: feature branch is 119 commits ahead / 26 behind `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`; still diverged. Keep feature-only; no merge/rebase/cherry-pick without explicit authorization. `main` untouched.
- Mission estimate approximately **81%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movements; full GS1 application-identifier/edge fixture suite; exact-head CI completion; physical camera/USB/Bluetooth devices; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: inspect exact-head CI when listed; fix only reproducible failures; continue scanner field/session lifecycle, HID input reliability, GS1 validation and accessibility. Do not build a parallel stock ledger on the stale diverged branch; deep traceability requires reconciling with current immutable inventory contracts after owner authorization.
- Git invariants: work only on `feature/lenya-universal-scanner`; no edits to `main`, no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## GS1 two-digit year century resolution — 2026-12-26

- Fix commit `976ad84ce023b3ceaf85e21daafa924c9d50ce94`: JavaScript GS1 dates now resolve the two-digit year relative to the current UTC year, following GS1 General Specifications §7.12. The parser accepts an optional `{ currentYear }` reference to support deterministic date tests; production defaults to the current UTC year.
- PHP implementation commit `517bbce29e23c6deb70fbaeaf199fb6a0f1e4eb6`: `BarcodeValue::parseGs1()` uses the same relative century rule, defaulting to current UTC year and accepting an optional reference year for deterministic tests. Both fixed date AIs and date-time AI validation share the same century resolution.
- JavaScript regression commit `9ac6154065e82dd023d178a8a597e5b17ced4aa6` and PHP regression commit `2e2dc6c788922c3af4694084908fc597269e23cc` cover leap-year behavior around 2000, 2076 and 2100. Date-time coverage was extended in commits `15b32ac0449f6b44cfaef68f7b23c13dd40b4a30` and `45748e833b46dff68918ec32914e8913ae6dc03c`.
- Official rule reference: GS1 General Specifications Release 26.0, §7.12 “Determination of century”, ratified Jan 2026: `https://ref.gs1.org/standards/genspecs/`. The rule allows dates from 49 years in the past to 50 years in the future; differences +51..+99 mean previous century and -50..-99 mean next century.
- Static test inspection after updates: `tests/Unit/Operations/BarcodeValueTest.php` has 15 test methods and no duplicate names; `tests/Frontend/Scanner/universal-scanner.test.mjs` has 35 declarations and no duplicate names. This is not a test execution result.

### Exact-head CI
- Latest exact SHA: `45748e833b46dff68918ec32914e8913ae6dc03c`.
- Tests run `52029512601`: pending.
- Operations MySQL run `52029512596`: in progress.
- Security Audit run `52029512668`: pending.
- No test suite pass is claimed; local PHPUnit/Node/build/typecheck/browser/hardware tests were not run in this GitHub connector-only session.

### Branch coordination
- Current live compare: feature is **127 commits ahead / 28 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; no merge/rebase/cherry-pick is authorized. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Weighted progress estimate approximately **82%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movements; broaden GS1 accepted-AI fixtures and edge cases; exact-head CI completion; physical camera/USB/Bluetooth devices; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: inspect exact-head CI and repair reproduced failures; continue self-contained GS1, scan queue, HID, camera and accessibility improvements. Defer lot genealogy schema integration until the owner authorizes reconciliation with newer inventory contracts on `development`.
- Git invariants: only `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## Assistant continuation — GRAI serial-extension contract review — 2026-12-26

- Reconciled the live branch head: `75c174a510804b46b9090e96cd39c68efb82dd9a` (test-only commit `test(scanner): enforce GRAI serial extension classification`). The branch exists and remains the only write target.
- Reviewed the GS1 parser and multi-scan identity behavior. AI 8003 is treated as a serialized GRAI only when its optional serial extension is present (value length greater than the 14-character GRAI); a base GRAI without the extension remains quantity-based. Existing unit-level regression cases cover both behaviors, duplicate suppression, GIAI and ITIP individual identity. The latest integration contract now explicitly asserts the extension classification expression.
- Exact-head GitHub Actions for `75c174a510804b46b9090e96cd39c68efb82dd9a`: Tests run `52029681831` pending; Security Audit `52029681828` pending; Operations MySQL `52029681902` in progress. No suite pass is claimed. Combined status has no status rows.
- Live branch comparison against `development`: **132 ahead / 28 behind**, merge base `750458485f80ac9a5798574208905e6bccbc0843`. Branch is still diverged. Current `development` is `4bab722070b865a994a3d6d30b4acd6dfee16aa3`; `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not modified.
- No local Node/PHPUnit/typecheck/build/browser/device execution is available in this connector-only session. Physical scanner acceptance remains unverified.
- Progress estimate remains approximately **82%**. Next: collect exact-head CI outcomes; continue GS1 parser parity/edge fixtures and scanner accessibility/device recovery; do not introduce a parallel lot/serial/expiry ledger while branch history is 28 commits behind the current immutable inventory contracts. Lot genealogy requires an owner-approved reconciliation strategy first.
- Invariants: only `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## GS1 harvest-date range ordering hardening — 2026-12-26

- Latest implementation/test head before checkpoint sync: 8565bbc3aaf32294098cc54f06ce8cecd5d57924.
- GS1 AI 7007 now validates not only both dates but also that the optional range end is strictly later than the start. Comparison uses the same GS1 49-years-past/50-years-future century window as date validation, including year rollover and GS1 day-00 normalization. JavaScript and PHP implementations are kept in parity.
- Added JavaScript and PHPUnit regression cases for a valid cross-year range (2026-12-31 → 2027-01-01), reversed dates, and identical endpoints.
- Specification basis: GS1 AI 7007 uses YYMMDD[YYMMDD]; the GS1 reference page identifies the two-date format and required association with AI 01 or 02: https://ref.gs1.org/ai/7007. GS1 General Specifications state the end date must be later for multi-day harvest periods.
- Exact-head Actions on 8565bbc3aaf32294098cc54f06ce8cecd5d57924: Tests 52029985624 pending; Security Audit 52029985638 pending; Operations MySQL 52029985641 queued. No passing result claimed. Local runtime tests were not run.
- Live branch comparison: 146 ahead / 30 behind development, merge base 750458485f80ac9a5798574208905e6bccbc0843; current development observed at 59e7d83ae509cc15cfb89cbdd5493b8b3b6c4f4d. main remains 0339f608ea3055254128e7008210a1311838a14d, unchanged.
- Progress estimate remains approximately 82%. The immutable inventory traceability ledger remains deferred until the branch can be reconciled with current inventory contracts under explicit owner authorization. Hardware/browser/accessibility acceptance and exact-head CI remain outstanding.
- Continue only on feature/lenya-universal-scanner; no main changes, merge, rebase, cherry-pick, PR merge, force-push or history rewrite.


## Latest continuation sync — exact CI cancellation and branch drift — 2026-12-26

- Current branch head at sync start: d931c1bfa60c11273a47de405cb4b363956dcb3e. This includes the GS1 AI 7007 range-ordering implementation, JS/PHP regressions and both checkpoint updates.
- Exact-head workflows for code/test SHA 8565bbc3aaf32294098cc54f06ce8cecd5d57924 were later observed **cancelled**: Tests 52029985624, Security Audit 52029985638, Operations MySQL 52029985641. Cancellation is not a pass or a code failure; no successful suite is claimed. A fresh exact-head run is still required.
- Live comparison now: 150 ahead / 33 behind development; common base 750458485f80ac9a5798574208905e6bccbc0843. development moved to db4b4264e0b8992128f63ffded5a803026c3e4c1. main remains 0339f608ea3055254128e7008210a1311838a14d, unchanged.
- Branch divergence increased while other development continued. Keep all work isolated; no merge/rebase/cherry-pick or PR merge. Do not start persistent inventory lot genealogy until an owner-approved reconciliation approach exists.
- Next: trigger/observe a fresh validation run on the latest code head, review any concrete failures, then continue scanner UI accessibility and device acceptance planning. Local tests and physical-device acceptance remain unverified.

## GS1 sector-specific date AIs 7003/7006/7007/7011 — 2026-12-26

### Implementation
- JavaScript parser commit `ef2acfa9125709932d837c1c4422961200829056` and PHP parity commit `d74a28bedace88bb025beb48c3336caffd1cc1d2` add GS1 AIs 7003 (expiry date-time YYMMDDhhmm), 7006 (first freeze date YYMMDD), 7007 (harvest date or optional two-date range YYMMDD[YYMMDD]) and 7011 (test-by date with optional hhmm). Both parsers validate numeric lengths, calendar dates, hours and minutes; 7007 validates each date and retains the existing strictly-later end-date rule using the GS1 century window.
- AI7006 is represented as a six-digit variable field (not a fixed-length parser shortcut) because the official GS1 AI reference marks FNC1 termination as required. Commits `b099e392c6570d4e884d50790327fdb956a9544e` and `b99904a35953507212857399f2bad2140ed8bc9f` move its metadata to the variable-field path and require the separator before a following attribute.
- Metadata defaults were completed for both runtimes in commits `d0be54be8405807e6af0b43c7dee3d244409a0d2` and `367333877fd23258e50a13470c42a8a61b941dfd`.
- Scanner review UI now displays all four additional date/traceability attributes (`resources/js/components/workspaces/operations/universal-scanner-dialog.tsx`, commit `baf43e75782aa33c270eaf118b69f2881baa3823`). `GS1_TRACEABILITY_AIS` includes them so scan queue review preserves their raw values.

### Regression coverage
- JS unit tests: `37e197fcc8de3f3ed6ad022ffdc1530272f7e213`, `2ea4d9b72ad63e01684c90955a3d03d94fab4654`, final assertion correction `4bfa9ca5510b2ae41aca83e17df5b00039930689`.
- PHP unit tests: `43e48943d9f9bf32a2e7e8ea7aa8454a1d8064db`, `90b556d5f2cef5b5dabf1085908c68b154f826e3`.
- Frontend integration contract: `343e10dde0fdabbf0341b30dcd5703cbbf7ab1fd` verifies all four AI fields render and are part of the traceability allow-list.
- Coverage includes 7003 expiration date/time, 7006 first-freeze date, 7007 one/two-date harvest range, 7011 date-only/date-time, invalid calendar values, invalid time fields, truncated lengths, FNC1 boundaries and rejection when AI7006 is not terminated before the next field. Existing AI7007 range-order tests still cover valid year rollover, equal and reversed endpoints.
- Static inspection: `universal-scanner.test.mjs` has 675 lines / 39 unique test declarations; `BarcodeValueTest.php` has 357 lines / 18 test methods; no duplicate test names. This is static inspection, not proof of test execution.

### GS1 reference basis
- Official GS1 AI definitions: `https://ref.gs1.org/ai/7003` (N4+N10; FNC1 required), `https://ref.gs1.org/ai/7006` (N4+N6; FNC1 required), `https://ref.gs1.org/ai/7007` (N4+N6[+N6]; FNC1 required), `https://ref.gs1.org/ai/7011` (N4+N6[+N4]; FNC1 required). The 7-series AIs are sector/country/region-specific. This implementation validates the data formats but intentionally does not yet enforce every mandatory GTIN association across all GS1 AIs.

### Exact-head CI and branch state
- Exact current code/test SHA: `4bfa9ca5510b2ae41aca83e17df5b00039930689`.
- Tests run `52030106963`: pending; no job rows were returned yet.
- Security Audit `52030106981`: **success**.
- Operations MySQL `52030107017`: in progress; migrations against MySQL 8.4 completed successfully; full Laravel suite is still running; rollback/reapply step has not started. No overall MySQL pass claimed.
- No local Node/PHPUnit/TypeScript/build/browser/device acceptance was executed in this GitHub connector-only session.
- Live compare: feature branch is **156 commits ahead / 36 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; no merge/rebase/cherry-pick is authorized. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Weighted mission estimate approximately **83%**. Remaining: structured lot/serial/expiry allocations linked to immutable inventory movement IDs; wider GS1 mandatory-association and sector applicability rules; exact-head CI completion; physical camera/USB/Bluetooth devices; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect exact-head tests and MySQL result; fix reproduced failures only; continue GS1 consistency/queue behavior/accessibility. Do not add a parallel lot genealogy ledger on this diverged feature branch; wait for an owner-authorized reconciliation with the newer immutable inventory contracts.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## Camera privacy lifecycle hardening — 2026-12-26

- Current implementation/test HEAD before checkpoint sync: 428bfc370e769d97474309283efc366a3d1f881e.
- Camera now stops immediately on document visibility becoming hidden (track release, animation-frame cancellation and decoder disposal are delegated to the existing stopCamera lifecycle); it does not silently restart on return. A camera start attempted while the document is hidden is refused with a Persian privacy notice. USB/Bluetooth HID remains available.
- Added frontend integration contract asserting visibility listener, hidden-state shutdown and explicit-restart behavior. Static source verification confirms the listener, guard and regression declaration are present. No runtime Node/PHPUnit/browser test has been executed in this connector-only session.
- Exact-head Actions for 428bfc370e769d97474309283efc366a3d1f881e: Tests 52030382290 pending; Security Audit 52030382304 queued; Operations MySQL 52030382325 pending. No result is represented as passing.
- Live compare: branch is 160 ahead / 36 behind development; common base 750458485f80ac9a5798574208905e6bccbc0843. development observed at 6706a85bc2f6bd7095e5687a796df487a44424ff. main remains 0339f608ea3055254128e7008210a1311838a14d, unchanged.
- Scope still outstanding: CI green on latest exact head; branch divergence reconciliation (not performed without explicit merge/rebase authorization); manual camera + HID tests on supported desktop/mobile browsers; Axe/screen-reader/keyboard acceptance; physical device checks. No persistent lot genealogy schema is added because it needs a safe reconciliation plan with current inventory contracts.
- Continue only on feature/lenya-universal-scanner. No main edits, merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## GS1 refurbishment lot and asset status AIs 7020/7021/7022 — 2026-12-26

### Implementation
- JavaScript parser commit `f468810de976dbfd034c0d48205103c54d17798a` and PHP parity commit `725f3d3427acf03f04da8d8532dcee7a14b5066f` add GS1 AI 7020 Refurbishment lot ID, AI 7021 Functional status and AI 7022 Revision status. Each is a variable-length X82 field from 1 to 20 characters and requires FNC1 termination when followed by another attribute.
- Scanner review UI shows AI 7020/7021/7022, and all three are now retained in the GS1 traceability field allow-list. UI implementation commit `00631cb1ff00f3fa2a28bd359f23699a17312a8d`.
- JavaScript regression commit `43a9454403cac0d81762ce32c90398da548ebd2e` covers each HRI identifier, concatenated FNC1-delimited attributes, empty values, disallowed characters and >20-character values. PHP regression commit `e2f034313eb2c246923f8982bf43d86a900d6324` mirrors these cases. Frontend contract commit `a18c6281d4b07a2765c82e13b7a7795ad01a0f80` asserts all three fields display and are in the traceability allow-list.
- Previous sector date AI support remains: 7003 expiry date/time, 7006 first-freeze date, 7007 harvest date/range (including strictly later end date), and 7011 test-by date/time. AI7006 remains variable in the parser to honor required FNC1 termination. The scanner preserves raw values for review.

### Regression inventory
- Static inspection: `tests/Frontend/Scanner/universal-scanner.test.mjs` has 703 lines / 40 unique declarations; `tests/Unit/Operations/BarcodeValueTest.php` has 395 lines / 19 unique methods; no duplicate test names. `universal-scanner-integration.test.mjs` is 321 lines. This is not a test execution result.
- GS1 official AI references: `https://ref.gs1.org/ai/7020` (X..20, FNC1 required), `https://ref.gs1.org/ai/7021` (X..20, FNC1 required), `https://ref.gs1.org/ai/7022` (X..20, FNC1 required). Mandatory associations are not yet enforced by this parser; the current work validates field structure and retains attributes only.

### Exact-head CI and branch state
- Exact current code/test SHA: `a18c6281d4b07a2765c82e13b7a7795ad01a0f80`.
- Tests run `52030484636`: pending; no job rows surfaced yet.
- Operations MySQL `52030484589`: in progress.
- Security Audit `52030484550`: in progress (Composer dependency audit currently running).
- No local Node/PHPUnit/TypeScript/build/browser/hardware command ran in this GitHub connector-only session; no passing test suite claimed.
- Live compare: feature branch is **170 commits ahead / 36 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Weighted mission estimate approximately **84%**. Remaining: structured lot/serial/expiry allocations linked to immutable stock movement IDs; broader mandatory association/sector applicability validation and further verified GS1 AIs; exact-head CI completion; physical camera/USB/Bluetooth devices; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect current exact-head CI, continue standards-backed GS1 asset/traceability fields and scanner accessibility/device recovery, then finish the immutable inventory hand-off after owner-approved reconciliation with newer inventory contracts.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## GS1 mandatory-association parity — 2026-12-26

- Implementation/test HEAD before checkpoint sync: d0e2f2a2c793b0052c7b4b716a45a51514aa966e.
- Added identical PHP and JavaScript GS1 association checks:
  - AI 7003, 7005, 7006, 7007, 7008, 7009, 7010 and 7011 require GTIN AI 01 or content identifier AI 02.
  - AI 7004 requires GTIN AI 01 and batch/lot AI 10.
  - AI 7020 requires production/service location AI 416 and either AI 01 or AI 8006.
  - AI 7021 requires AI 01 or AI 8006.
  - AI 7022 requires AI 7021 and either AI 01 or AI 8006.
- Updated PHP and JS tests to use associated identifiers for valid sector data, reject missing associations, and preserve FNC1/parenthesized parsing. The empty numeric field in AI 7004 remains allowed per its official GS1 expression; its mandatory associations are still enforced.
- Official GS1 references: AI 7003/7006/7007/7011 and their one-of GTIN/content association: https://ref.gs1.org/ai/7003, https://ref.gs1.org/ai/7006, https://ref.gs1.org/ai/7007, https://ref.gs1.org/ai/7011. AI 7004 requires GTIN plus batch/lot: https://ref.gs1.org/ai/7004. AI 7008/7009/7010 require GTIN/content association: https://ref.gs1.org/ai/7008, https://ref.gs1.org/ai/7009, https://ref.gs1.org/ai/7010. AI 7020/7021/7022 relationships: https://ref.gs1.org/ai/7020, https://ref.gs1.org/ai/7021, https://ref.gs1.org/ai/7022.
- Static verification: both runtimes contain the association validator; frontend UI already displays AI 7004/7005/7008/7009/7010/7020/7021/7022. No local runtime test has been executed.
- Exact-head Actions on d0e2f2a2c793b0052c7b4b716a45a51514aa966e: Tests 52030797542 pending; Operations MySQL 52030797558 pending; Security Audit 52030797551 pending/in progress. No suite pass claimed.
- Live compare: 190 ahead / 39 behind development; merge base 750458485f80ac9a5798574208905e6bccbc0843. development observed at f56cb172f35ca4e46a74374233d278498b5d37e1. main remains 0339f608ea3055254128e7008210a1311838a14d, unchanged.
- Remaining: CI green on final exact head; branch reconciliation against 39 newer development commits (no merge/rebase performed without explicit authorization); persistent lot/serial/expiry allocation linked to immutable stock movements; physical camera/HID and browser/mobile/Axe/screen-reader acceptance.
- Continue only on feature/lenya-universal-scanner; no main edits, merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## GS1 seafood/production AIs and empty AI 7004 identity preservation — 2026-12-26

### Seafood and production identifiers
- JS parser commit `f537accf55fde64db4479de8e68633dcfb2b77fa` and PHP parity commit `2f321bd943b36a9ab231f4de18968e3efd201345` add GS1 AI 7004 (active potency, numeric 0–4 digits, including empty data), AI 7005 (catch area X82 1–12), AI 7008 (fish species X82 1–3), AI 7009 (fishing gear type X82 1–10), and AI 7010 (production method X82 1–2). Existing association validation requires GTIN 01 or content identifier 02 for 7005/7008/7009/7010; AI7004 requires GTIN 01 and batch/lot AI10.
- Scanner review display commit `5f5ea2abb15e968d844c169d7f3a7be707b89dd9` shows AI 7004/7005/7008/7009/7010 and prior sector/date/status fields.
- JS regression `6ad8b52b76fbc9a0e0598ef6c8f4cd658d979e76` and PHP regression `0a333a8921f70a2f5b6d387474d9f761832b4aa1` cover valid values, zero-length AI7004, FNC1 boundaries, numeric/X82 restrictions, and upper length bounds.
- Frontend integration contract updated in `41342e4bbcbbc2d5b57a9b0529c22347a4c07e4c` to assert the UI renders all five new attributes and the GS1 traceability allow-list includes them.

### Empty-value scan identity
- Found edge case: AI 7004 permits an empty numeric payload. The `MultiScanSession` traceability identity extraction previously dropped every empty string, which made a scan explicitly containing AI7004 with empty value share the same dedupe identity as an otherwise identical scan with no AI7004.
- Fix commit `5d6f18c741a002ab2d58234df1755f91a76a59ee`: include all string-valued GS1 traceability fields in the identity tuple even when their value is empty.
- Regression commit `e849dcb6846c9d2bc142e5483222087b1efe4f85`: valid scan with GTIN+lot+empty AI7004 and same product scan without AI7004 remain separate queue lines; both keep the scanner's manual confirmation flow.

### Existing mandatory GS1 relationships
- The branch now has PHP/JS parity in `validateGs1Associations`: AIs 7003/7005/7006/7007/7008/7009/7010/7011 require GTIN AI01 or content identifier AI02; AI7004 requires GTIN AI01 + batch/lot AI10; AI7020 requires production location AI416 and AI01 or AI8006; AI7021 requires AI01 or AI8006; AI7022 requires AI7021 plus AI01 or AI8006.
- These rules remain parser validation only; full downstream inventory lot/serial allocation persistence is not implemented.

### Current exact-head CI and static review
- Exact current code/test SHA: `e849dcb6846c9d2bc142e5483222087b1efe4f85`.
- Tests run `52030904164`: pending; no job rows surfaced yet.
- Operations MySQL `52030904153`: pending.
- Security Audit `52030904142`: in progress.
- Combined commit statuses: no status rows. No suite pass claimed.
- Static inspection: `tests/Frontend/Scanner/universal-scanner.test.mjs` 800 lines / 42 unique declarations; `tests/Unit/Operations/BarcodeValueTest.php` 477 lines / 20 unique methods; no duplicate test names. `universal-scanner-integration.test.mjs` 326 lines. Static only, not runtime validation.
- No local Node/PHPUnit/TypeScript/build/browser/device acceptance was executed in the connector-only session.

### Branch / next work
- Current live compare: feature branch is **194 commits ahead / 41 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; no merge/rebase/cherry-pick is authorized. `main` untouched at `0339f608ea3055254128e7008210a1311838a14d`.
- Weighted mission estimate approximately **85%**. Remaining: structured lot/serial/expiry allocations linked to immutable stock movement IDs; broader mandatory association/applicability validation and more verified AI support; exact-head CI completion; physical camera/USB/Bluetooth devices; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect exact-head CI outcomes; continue GS1 accepted-AI/applicability review and camera/HID/accessibility hardening. Do not create a parallel stock lot ledger while this feature branch is 41 commits behind current development. Persistent genealogy must wait for an owner-approved reconciliation approach that respects newer immutable stock movement contracts.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## GS1 roll, price, component/part and model identifiers — 2026-12-26

### Implementation
- JavaScript parser commit `01ab5d7ce4a97696ba856d87c76ca726ab97fd7e` adds:
  - AI 8001 Roll product dimensions: 14 numeric digits, FNC1 required, mandatory GTIN AI01.
  - AI 8005 Price per unit of measure: six numeric digits, FNC1 required, mandatory AI01 or AI02. The scanner only preserves/displays this raw encoded value; it does not apply or post a price.
  - AI 8010 Component/Part Identifier (CPID): GS1 Y set, 5–30 chars (`A-Z`, digits, `/`, `#`, `-`), FNC1 required.
  - AI 8011 CPID serial: numeric 1–12, FNC1 required, may start with zero only when the entire value is `0`, and requires AI8010.
  - AI 8012 Software version: X82 1–20 chars, FNC1 required, needs AI01 or AI8006.
  - AI 8013 Global Model Number (GMN): X82 1–25 chars, FNC1 required.
- PHP parity commit `650183c787ff703e5dfc2c4baae9e99719d39d8f`; PHP metadata-default correction `fcafbb95660e3a8a32a9f7e0796e79754a1b7cea` ensures all AI metadata includes `no_leading_zero` default.
- Scanner review UI commit `240bfb4a4d7b4135fbe927f25e6104db81d3da95` displays AI8001/8005/8010/8011/8012/8013. AI8005 is shown as raw source data only; no automatic price update.
- AI8011 is now in `GS1_SERIAL_AIS`; component/part serials therefore form unique queue lines, duplicate serial scans are ignored, and quantity remains fixed at one.
- Mandatory associations implemented in PHP and JS: AI8001 -> AI01; AI8005 -> oneOf(AI01, AI02); AI8011 -> AI8010; AI8012 -> oneOf(AI01, AI8006).

### Regression tests
- JS regression `eebb2ab4353a2352f5b998293eb6eebc3e13b563` validates valid AI8001/8005/8010/8011/8012/8013, the Y character set, CPID serial leading-zero rule, mandatory associations, and combined FNC1-delimited parsing. It also checks CPID serials are unique, non-incrementable scan units.
- PHP regression `bfb5a0394bac427aa469b0dd6d3e553eb2f99931` mirrors the format, association, leading-zero and FNC1 cases.
- Frontend contract `8ce608fd61a5a023554937ba445a1990022c9933` checks the UI and traceability allow-list include the new fields and that 8011 participates in serialized identity.
- Static inspection: 44 JS unit test declarations and 21 PHP test methods, no duplicate names; integration contract 333 lines. Static only, not runtime test execution.

### Official GS1 references
- AI8001 Roll products, N4+N14, FNC1 and mandatory AI01: `https://ref.gs1.org/ai/8001`.
- AI8005 Price per unit, N4+N6, FNC1, mandatory AI01 or AI02: `https://ref.gs1.org/ai/8005`.
- AI8010 CPID Y..30: `https://ref.gs1.org/ai/8010`.
- AI8011 CPID serial N..12, FNC1 and mandatory AI8010: `https://ref.gs1.org/ai/8011`.
- AI8012 Software version X..20 and mandatory AI01 or AI8006: `https://ref.gs1.org/ai/8012`.
- AI8013 GMN X..25: `https://ref.gs1.org/ai/8013`.

### Exact-head CI and branch state
- Exact current code/test SHA: `8ce608fd61a5a023554937ba445a1990022c9933`.
- Tests run `52031347783`: pending; no job rows surfaced yet.
- Security Audit `52031347744`: in progress (Composer dependency audit).
- Operations MySQL `52031347739`: in progress at container initialization; checkout/migration/full Laravel suite/rollback-reapply remain pending.
- No combined commit status rows. No suite pass claimed; no local Node/PHPUnit/TypeScript/build/browser/device acceptance was executed in the connector-only environment.
- Current compare: feature branch **203 commits ahead / 45 behind** `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; no merge/rebase/cherry-pick is authorized. `main` untouched at `0339f608ea3055254128e7008210a1311838a14d`.
- Weighted mission estimate approximately **86%**. Remaining: structured lot/serial/expiry allocations linked to immutable stock movement IDs; wider GS1 mandatory association/applicability and remaining useful AI support; exact-head CI completion; physical camera/USB/Bluetooth devices; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect exact-head CI, continue standards-backed scanner formats and harden real-world camera/HID flows. Persistent inventory genealogy remains deferred until owner-authorized branch reconciliation with current immutable inventory contracts.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## Universal Scanner — GS1 one-of association and CPID serial parity — 2026-12-26

- Current implementation base reviewed: `6572e5bccb44922ea735e0ad61f8031f8619f523` on `feature/lenya-universal-scanner`.
- GS1 AI 8011 now accepts all numeric serial values of length 1–12, including leading zeroes, matching the registered expression `\d{1,12}`; CPID AI 8010 remains constrained to Y characters.
- AI 8013 is already validated as X82 at this branch head; added an extended X82 regression using mixed case and permitted punctuation.
- PHP and JS association validation now enforce exactly one of AI 01/02 for the sector AI group and AI 8005; exactly one of AI 01/8006 for AI 7020/7021/7022 and AI 8012; and exactly one of AI 8017/8018 for AI 8019. AI-specific additional requirements remain in place.
- Added matching JS/PHP regressions for accepted leading-zero serials, extended GMN characters, valid alternate-key cases, and rejected dual-key combinations.
- Official GS1 references: https://ref.gs1.org/ai/8010, https://ref.gs1.org/ai/8011, https://ref.gs1.org/ai/8012, https://ref.gs1.org/ai/8013, https://ref.gs1.org/ai/8005, https://ref.gs1.org/ai/7020, https://ref.gs1.org/ai/7021, https://ref.gs1.org/ai/7022, https://ref.gs1.org/ai/8019.
- Static edits committed; runtime test result must be read from exact-head Actions. No local PHP/Node/browser/device suite was executed in this session.
- Do not merge/rebase/cherry-pick or reconcile the feature branch against newer `development` commits without owner approval. `main` remains untouched.

## GS1 ITIP content, digital signature and cancellable resolve lifecycle — 2026-12-26

### GS1 AI 8026 — ITIP pieces in a logistic unit
- JS parser commit `14fe8d1fa90f7a88cc778412125bad1f9415566f` and PHP parity commit `ca738373b2665dfda34bd33be595570dfcad0e7f` add AI8026 as fixed 18-digit data (`N14+N2+N2`); the embedded GTIN's first 14 digits are check-digit validated.
- Mandatory associations are enforced in both runtimes: AI00 SSCC and AI37 count must be present; AI02 and AI8006 are invalid pairings.
- AI8026 is preserved in GS1 traceability and marked as a unique scan identity (`2996a7693ecc042fd3aef864b73359ce10d3b672`): duplicate scans of the same piece are ignored, separate piece numbers within the same SSCC remain separate units. JS regression `f9313afd3ec499543fa4fe5895bf699c8a2df579`; PHP regression `aa33c19db586b0c99c106704373a7f42eb9e5924`.

### GS1 AI 8030 — Digital Signature
- JS parser adds Z-format `1–90` chars `[0-9A-Za-z_-]`, FNC1 termination, and mandatory exactly-one supported association: `(01+21)`, `(8006+21)`, `(8010+8011)`, or one of `8003`, `8004`, `8017`, `8018`, `00`, `253`, `255` (`14fe8d1fa90f7a88cc778412125bad1f9415566f`). PHP parity `ca738373b2665dfda34bd33be595570dfcad0e7f`.
- UI shows raw AI8030 but explicitly states it is **not cryptographically verified** (`f622845403735fabe13f0b97d2f55a5b764e2699`). It is treated as source data only; no signature verification or financial/action side effects.
- Parser tests cover accepted and rejected associations, Z character set and 90-character limit (JS `f9313afd3ec499543fa4fe5895bf699c8a2df579`; PHP `79c52645474c150e36fde74e41a35e59b8400779`). Integration assertions `ba9e96a554e9a0b6afc5451c5ee6d48357e57329`.

### Resolver request cancellation
- `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx` now keeps an `AbortController` for every pending resolver request and aborts all pending network requests when a scan session closes, is reconfigured or cleans up (`73bf388f7c1e7f9ffb11b679595d19a7dbc028fe`). Existing generation/session identity checks remain, so late results cannot alter a later session.
- Frontend integration contract verifies controller registration, `fetch` signal and abort-on-cleanup (`61e49bf7cfa64fff08633005a994025135cf3f92`).

### Exact-head validation
- Exact current code/test SHA: `369d517c12b9e09843e8baae446d8ab20d555b94`.
- Tests run `52032280667`: pending; no job rows surfaced yet.
- Operations MySQL `52032280653`: in progress; currently still at container initialization; migrations, full suite and rollback/reapply remain pending.
- Security Audit `52032280693`: in progress; Composer audit completed, npm audit is running.
- Combined statuses are not yet green; no suite pass claimed. No local Node/PHPUnit/TypeScript/build/browser/device acceptance was executed in this GitHub connector-only session.
- Static inspection: 48 JS test declarations and 24 PHP test methods, no duplicate names; scanner integration contract 341 lines. Static inspection is not execution.

### Branch / next work
- Current live compare: feature is **223 commits ahead / 50 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; do not merge/rebase/cherry-pick without explicit authorization. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Weighted mission estimate approximately **87%**. Remaining: structured lot/serial/expiry allocation records linked to immutable stock movement IDs; exact-head CI completion and any necessary fixes; physical camera/USB/Bluetooth device acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect the exact-head CI result; continue scanner field/session/device hardening. Do not build a parallel stock genealogy schema on this stale, diverged branch; deep inventory traceability requires an owner-approved reconciliation plan against the newer immutable inventory contracts in development.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## ITIP/DigSig parsing and resolver timeout hardening — 2026-12-26

### GS1 additions
- JS core commit `14fe8d1fa90f7a88cc778412125bad1f9415566f` and PHP parity `ca738373b2665dfda34bd33be595570dfcad0e7f` support AI8026 ITIP content (`N14+N2+N2`): embedded 14-digit GTIN check digit validated; mandatory AI00 SSCC + AI37 count; rejects AI02/AI8006 pairings.
- ITIP piece identities are treated as unique serialized queue units in commit `2996a7693ecc042fd3aef864b73359ce10d3b672`: repeated scans of one piece are ignored; different piece numbers in the same SSCC create distinct entries. Tests `f9313afd3ec499543fa4fe5895bf699c8a2df579` and `aa33c19db586b0c99c106704373a7f42eb9e5924` cover ITIP association/validation and unique piece behavior.
- AI8030 DigSig uses Z format `1–90` `[0-9A-Za-z_-]`, FNC1, and exactly one allowed object association; PHP/JS parity and association checks are in `14fe8d1fa90f7a88cc778412125bad1f9415566f` / `ca738373b2665dfda34bd33be595570dfcad0e7f`. Raw signature is displayed with explicit “not cryptographically verified” notice; no cryptographic validation or operation side effect is performed. Parser regressions are in JS `f9313afd3ec499543fa4fe5895bf699c8a2df579` and PHP `79c52645474c150e36fde74e41a35e59b8400779`.
- Review UI changes: `f622845403735fabe13f0b97d2f55a5b764e2699`; ITIP/DigSig review contract `ba9e96a554e9a0b6afc5451c5ee6d48357e57329`; ITIP unique-piece integration assertion `369d517c12b9e09843e8baae446d8ab20d555b94`.

### Resolver lifecycle hardening
- `AbortController` set tracks in-flight resolver requests; all are aborted and cleared when a scanner session closes, reconfigures or cleans up (`73bf388f7c1e7f9ffb11b679595d19a7dbc028fe`). Existing generation/session checks prevent stale responses from modifying later sessions.
- Added `RESOLVER_TIMEOUT_MS = 15000`; stalled response or response body parse is aborted and shows a retry message; timeout handle is cleared in `finally` (`1d05b1a4ae5fdf53b077e6897f3569ae76b9140a`). The regression checks cleanup and the 15-second contract (`520df8ad41fc30101b8ff36f9f1f130e2b6d6c28`).

### Static review / exact-head CI
- Latest feature code/test SHA: `520df8ad41fc30101b8ff36f9f1f130e2b6d6c28`.
- Static inspection: 48 JS test declarations and 24 PHP test methods; no duplicate test names. Scanner integration contract 348 lines. Static only; no local tests executed.
- Exact-head Actions: Tests `52032493727` pending/no job rows; Operations MySQL `52032493832` pending/no job rows; Security Audit `52032493686` queued. No test suite pass claimed.
- No local Node/PHPUnit/TypeScript/build/browser/device acceptance was executed in the connector-only environment.

### Branch / next work
- Current live compare: feature branch **227 commits ahead / 51 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged. Do not merge/rebase/cherry-pick without explicit authorization. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- Mission estimate approximately **88%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movement IDs; exact-head CI completion and any demonstrated failures; physical camera/USB/Bluetooth device acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: verify current CI; continue standards-backed GS1 and scanner reliability. Defer persistent lot genealogy until an owner-approved branch reconciliation strategy with current immutable inventory contracts.
- Git invariants: only `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## Resolver timeout and HID timing hardening — 2026-12-26

### Resolver request lifecycle
- `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx` adds `RESOLVER_TIMEOUT_MS = 15000`; each resolver request is aborted after 15 seconds if response headers/body have not completed. Timeout is detected even if `response.json()` rejects after abort; the UI presents a retry message, and the timeout handle is cleared in `finally` (`1d05b1a4ae5fdf53b077e6897f3569ae76b9140a`).
- Session cleanup still aborts all active controllers and clears pending identities; the session generation/session-object guards still prevent stale network results from mutating a later scanner session.
- Contract test `520df8ad41fc30101b8ff36f9f1f130e2b6d6c28` covers timeout duration, abort and timer cleanup.

### HID timing hardening
- `resources/js/lib/universal-scanner-core.mjs` now clamps configured `maxInterKeyDelayMs` to 20–1000ms, defaults non-finite values to 100ms, and clears/rejects buffered input if a timestamp is non-finite or negative (`ba6c9d8350e1475738e34fec9f12595b829230b4`).
- JS unit regression `d4139701c4f9e4376badcdc44c14330691ce0bc0` covers infinite and oversized timing settings plus invalid timestamps. Integration contract `ebcb1ad57059b938b0bbfb03916bb1a1edc34c8d` asserts the timing bounds.

### GS1 additions retained
- AI8026 ITIP content validates embedded GTIN and mandatory SSCC+count association; invalid AI02/AI8006 pairings are rejected. Each piece identity is serialized/non-incrementable; duplicate scans do not increase quantity.
- AI8030 DigSig validates `Z..90` data and exactly one allowed object association; the UI displays it as raw data, explicitly unverified cryptographically.
- The parser/association work is in JS `14fe8d1fa90f7a88cc778412125bad1f9415566f` and PHP `ca738373b2665dfda34bd33be595570dfcad0e7f`; UI `f622845403735fabe13f0b97d2f55a5b764e2699`; ITIP unique-piece behavior `2996a7693ecc042fd3aef864b73359ce10d3b672`; latest ITIP/8026 integration test `369d517c12b9e09843e8baae446d8ab20d555b94`.

### Exact-head validation
- Latest feature code/test SHA: `ebcb1ad57059b938b0bbfb03916bb1a1edc34c8d`.
- Tests run `52032720693`: pending; no job rows surfaced yet.
- Operations MySQL `52032720642`: in progress at container initialization; checkout/migration/full Laravel suite/rollback-reapply still pending.
- Security Audit `52032720619`: in progress; currently PHP setup, Composer and npm audits not yet complete.
- Static inspection: 49 JS unit tests and 24 PHP unit test methods, no duplicate names; scanner integration contract 355 lines. Static only; no local Node/PHPUnit/TypeScript/build/browser/device acceptance was executed in this session.

### Branch / next work
- Current live compare: feature branch **232 commits ahead / 52 behind** `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; no merge/rebase/cherry-pick is authorized. `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- Weighted mission estimate approximately **89%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movement IDs; exact-head CI completion and any demonstrated fixes; physical camera/USB/Bluetooth device acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: collect exact-head CI and correct failures if reproduced; continue scanner input/lifecycle/GS1 and accessibility hardening. Do not build a parallel stock genealogy schema on this stale, diverged branch; deep inventory traceability requires owner-authorized reconciliation with newer immutable inventory contracts.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## Universal Scanner — GS1 CPID serial leading-zero regression correction — 2026-12-26

- Starting HEAD: `880c16a602568a37e8c496f0d51f25987b09e8d6`; development HEAD observed: `3f040ccfbb909f939fccc950d44b2abda2cf59e1`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Corrected PHP and JavaScript GS1 AI 8011 tests to match GS1 General Specifications Release 26.0, section 3.9.11: a CPID serial may not begin with zero unless the entire serial is exactly the single digit `0`. The false-positive `0123` fixture is now rejected; the valid single-zero exception remains asserted.
- Official standard evidence: https://ref.gs1.org/standards/genspecs/ — lines 14812–14826 in the current Release 26.0 text specify numeric AI 8011 and the single-zero exception.
- Production PHP/JS validators already implemented this rule; only the inconsistent regression expectations were corrected. Static content checks confirm 49 JS test declarations and 24 PHPUnit test methods.
- No local Node/PHPUnit/type/build/browser/device suite was executed in this session. Exact-head CI after this commit is the validation gate; no pass is claimed here.
- Branch comparison immediately before this commit remains diverged; reconcile only after explicit owner authorization. No merge/rebase/cherry-pick.
- Continue only on `feature/lenya-universal-scanner`; main remains untouched.


## Universal Scanner — GS1 AI 8001 roll winding-direction validation — 2026-12-26

- Starting HEAD: `cf349568cc336b89f0b12f189315cdcbbd1611c7`; development HEAD observed: `99f4655e5435223aa9bf25f8cc02044fd32a7ed0`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- PHP and JavaScript GS1 parsers now enforce AI 8001 N13 winding direction: only `0` (face out), `1` (face in), or `9` (undefined) is accepted. N14 remains the splice count (0–8 actual, 9 unknown).
- Updated valid fixtures to use standards-compliant 14-digit roll dimensions; both test suites cover all three accepted directions with representative splice counts and reject direction 8.
- Official GS1 General Specifications Release 26.0, section 3.9.1: https://ref.gs1.org/standards/genspecs/ (AI 8001 attributes and N13/N14 semantics, lines 14589–14608).
- Static verification: validator rule present in both PHP and JS; 49 JS test declarations and 24 PHPUnit test methods. No local runtime test suite was executed.
- Exact-head CI after this change is required; no passing result claimed. Branch remains diverged from development; no merge/rebase/cherry-pick.
- Work only on `feature/lenya-universal-scanner`; main untouched.

## GS1 internal-company AI local-only handling — 2026-12-26

### Privacy boundary
- Core commit `1c1eaa8efe9e3d98bc94f8a3ef95fde73f8d6241` adds GS1 internal AI 90–99 recognition, traceability identity retention, and exported `prepareGs1ResolverValue()`.
- `prepareGs1ResolverValue()` parses GS1 locally. If no internal AI is present, it leaves the value unchanged. If internal AI 90–99 exists, it reconstructs a parenthesized GS1 element string containing only public AIs for resolver use and returns only the internal AI numbers for local classification. If the barcode contains only internal AIs, resolverValue is null; malformed GS1 is rejected locally.
- Dialog change `ab9af72ee4ee007988d7c45b78bde50e7d200341` uses the sanitized `resolverValue` in the network body. The original scan value is passed only to the local MultiScanSession. An internal-only scan becomes a local unknown queue item and makes no resolver request.
- UI commit `d26845e4003bdd112ace42a785ac3c3b0e0fd261` displays internal AIs as organization-only/local data and explicitly says fields 90–99 are not sent for server resolution.
- Local-only queue outcome fix `afbd1862d269917ed3a92b5b575242805c72a271` avoids false success messages when queue is full, session is inactive, or a duplicate is seen.
- Unit tests commit `54eadfa9e282d62c8cc370b73b6efc109ef28b58` cover mixed public+internal redaction, internal-only no resolver value, invalid private fields, and retention in the local queue after the resolver returns only public metadata. Integration contract `d2f9069f4a1e96a9e688dfb6ef14b8ded61ca449` verifies sanitized request body, internal-only no-network branch, local-only UI, and accurate queue-limit/duplicate feedback.

### Exact-head review / CI
- Current code/test SHA: `d2f9069f4a1e96a9e688dfb6ef14b8ded61ca449`.
- Tests run `52033318503`: pending, no job rows surfaced yet.
- Operations MySQL `52033318486`: in progress (container initialization).
- Security Audit `52033318490`: in progress (checkout/PHP setup stage).
- Static inspection: 51 JS unit test declarations and 24 PHP test methods, no duplicate names; integration contract 370 lines / 25 declarations. Static only; no local Node/PHPUnit/TypeScript/build/browser/hardware suite was executed.
- No passing CI result claimed. Await exact-head Actions results before claiming verification.

### Branch / next work
- Current live compare: feature branch **244 commits ahead / 59 behind** `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. It remains diverged; no merge/rebase/cherry-pick is authorized. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Weighted mission estimate approximately **90%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movement IDs; exact-head CI completion and any demonstrated fixes; physical camera/USB/Bluetooth device acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Next: verify current Actions; continue independent scanner correctness, local-data privacy, hardware recovery and accessibility. Do not implement persistent inventory genealogy against the stale, diverged inventory contracts; that requires owner-approved reconciliation with current development.
- Git invariants: only `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## Universal Scanner — GS1 local-only AI TypeScript API contract — 2026-12-26

- Starting HEAD: `eef571bffa9a0f5db9d35f3a2502f50cfd4b0742`; development HEAD observed: `70b654fc8a2c3a8135e248b6d48cc0208b08fcaa`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Existing internal AI 90–99 handling keeps the original values in the local scan queue and review UI while stripping them from the resolver network body. This commit declares the runtime exports `isGs1InternalAi` and `prepareGs1ResolverValue` in the ESM TypeScript declaration and pins their nullable resolver result shape.
- Added a frontend integration contract so future changes cannot remove the declarations while leaving the dialog imports unresolved.
- Static counts: 51 scanner-core JS tests, 24 PHP BarcodeValue test methods, and 26 frontend integration contracts. Runtime suites were not executed locally.
- Exact-head CI before this declaration-only follow-up: Tests `52033449422` pending; Operations MySQL `52033449429` queued; Security Audit `52033449442` in progress. These do not validate this new commit.
- Current compare before this commit: 246 ahead / 61 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. Branch remains diverged; no merge/rebase/cherry-pick.
- Work only on `feature/lenya-universal-scanner`; main unchanged; no merge or PR merge without explicit authorization.


## Universal Scanner — preserve public GS1 FNC1 boundaries after internal-AI redaction — 2026-12-26

- Starting HEAD: `b23947cf43b482cf8ecf24fab9521387ff55294c`; branch `feature/lenya-universal-scanner`; `development`: `7bc174e88a8698db4b5bcf21728b3f4e1a69cc7f`; `main`: `0339f608ea3055254128e7008210a1311838a14d` (untouched).
- Fixed a parsing ambiguity in `prepareGs1ResolverValue()`: after removing internal AIs 90–99, public GS1 elements are re-serialized as raw AI/data elements. FNC1 is reinserted only after a variable-length public element when another public element follows.
- This prevents public X82 values containing AI-like parenthesized text, such as `LOT(21)ALPHA`, from being reinterpreted as a new AI during downstream parsing. Private AI values remain excluded from the network payload.
- Added a JS regression that parses the sanitized payload again and verifies exact public data, FNC1 delimiting, and internal AI removal; updated the frontend integration contract.
- Static edits only at this stage; exact-head Actions are required. No local Node/PHPUnit/browser/device tests were executed in this connector-only session.
- Feature/development compare: `250` ahead / `72` behind; merge base `750458485f80ac9a5798574208905e6bccbc0843`. No merge/rebase/cherry-pick is authorized. Do not start persistent inventory allocations until the owner explicitly approves reconciliation with current inventory contracts.
- Next: verify current exact-head CI; continue independent scanner privacy/correctness and accessibility work. `main` unchanged.

## Universal Scanner — GS1 local trust boundary and camera lifecycle hardening — 2026-12-26

- Reviewed branch HEAD: `546abbd7b19a96ccf19095a7aa799c5e84c94852`; active branch: `feature/lenya-universal-scanner`.
- GS1 resolver privacy: internal AIs 90–99 are filtered out of resolver-supplied product metadata before scan queue construction. These fields are retained only when present in the locally scanned raw GS1 value. This prevents stale or untrusted server metadata from injecting organization-private fields into the local review queue (`5b0c88fc22a0e8b93ac2d6a6912ab3ff10ec476f`).
- Resolver payload reconstruction after private-AI removal preserves the original public GS1 data boundaries: FNC1 is reinserted where a variable-length public element must terminate before another public AI. This avoids interpreting AI-like text inside a public value as a new element (`08eea17eb64b0c0248970afd43b4431a062379a2`).
- Regression coverage added for resolver metadata attempting to inject AI 91, both at the scanner-core unit layer (`e868e442c8d948b2ad92fd7788e62b9fe48b9a00`) and frontend integration contract layer (`546abbd7b19a96ccf19095a7aa799c5e84c94852`).
- Additional hardening in the reviewed commit range: background/hidden-tab camera cleanup only acts on an active stream (`378f6b1f251bf692c5ac40902d4f6510ff722e68`), with visibility lifecycle contract coverage (`279b4cc4ae32a9d0e3735ced871e7a8576006380`); GS1 internal AI 90/99 boundary lengths are covered by regressions (`b23947cf43b482cf8ecf24fab9521387ff55294c`).
- Static source counts at this HEAD: 53 JavaScript scanner-core unit tests, 24 PHP BarcodeValue test methods, and 28 scanner integration contract tests. These are source counts, not executed test results.
- Exact-head GitHub Actions for `546abbd7b19a96ccf19095a7aa799c5e84c94852` at checkpoint time: Tests run `52034158105` pending; Operations MySQL run `52034157998` in progress; Security Audit run `52034158014` in progress. No CI pass is claimed; local Node/PHPUnit/type/build/browser/device suites were not run in this connector-only session.
- Live comparison at review: feature branch 255 commits ahead / 74 behind `development`, common base `750458485f80ac9a5798574208905e6bccbc0843`. Branch remains diverged. Do not reconcile it with newer inventory contracts without owner-approved scope.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- Mission estimate: approximately 91%. Remaining gates: exact-head CI completion and evidence-backed fixes; safe lot/serial/expiry allocation against the current immutable inventory model (deferred pending authorized reconciliation); real camera, USB and Bluetooth device acceptance; WAMP/browser/mobile/Axe/screen-reader review.
- Next: verify current Actions and address only reproduced failures, then complete device/browser/accessibility acceptance. Continue only on `feature/lenya-universal-scanner`; no main changes, merge, rebase, cherry-pick, PR merge, force-push or history rewrite.

## GS1 internal AI privacy and scanner request-pressure hardening — 2026-12-26

### GS1 company-internal fields 90–99
- Core now parses GS1 internal AIs 90–99 (AI90 X82 up to 30 chars; AI91–99 X82 up to 90 chars) and includes them in local scan identity/queue metadata.
- `prepareGs1ResolverValue()` parses GS1 locally. With no internal AIs, the original value is preserved. With internal AIs, the resolver payload is reconstructed from public AIs only; internal values are not copied into the outbound body. A scan containing only internal AIs produces a local unknown queue item and sends no resolver request. Malformed GS1 is rejected locally.
- Dialog sends `resolverValue`, not the original scanned value, to the resolve endpoint. Original barcode is passed only to the local session.
- The queue trusts internal AIs only from the locally scanned value. Any internal AI included in resolver-returned metadata is stripped before the queue is built.
- UI shows 90–99 fields explicitly as organization-local and labels them as not sent for server resolution. Queue-full, duplicate and inactive-session outcomes use separate accurate messages.
- Tests cover mixed public+internal redaction, internal-only no-network handling, invalid private fields, private-field local retention, response-metadata isolation, AI90/AI99 length boundaries, and privacy boundary contracts.

### Scanner reliability follow-up
- Camera backgrounding stops an active stream and releases tracks; the handler now checks for an active stream so HID-only mode does not show a false camera warning.
- Resolver network concurrency is capped at 16 in-flight requests. Internal-only GS1 scans remain local and bypass this network cap. Existing 15-second resolver timeout and AbortController session cancellation remain active.
- HID timing config is clamped to 20–1000ms and invalid timestamps reset the input buffer.

### Exact-head static review and CI
- Application/test code head reviewed: `e12e31397dac28edc635cbfbd046752476a57dd9`.
- Static inspection: 53 JS unit test declarations (0 duplicate-name groups); 24 PHP unit test methods (0 duplicate-name groups); 412 lines in scanner integration contract. Static inspection only; no local Node/PHPUnit/TypeScript/build/browser/hardware execution is claimed.
- Exact-head GitHub Actions: tests pending [52034262494]; operations-mysql in_progress [52034262556]; security-audit completed (success) [52034262507].
- No green/full-suite result is claimed unless explicitly shown by a completed successful workflow.
- Current branch compare: 258 commits ahead / 75 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. Branch remains diverged; no merge/rebase/cherry-pick is authorized.
- Protected `main` observed at `0339f608ea3055254128e7008210a1311838a14d`; no write to `main` has been made.

### Remaining work
- Mission estimate approximately **91%**. Remaining: structured lot/serial/expiry allocation linked to immutable stock movement IDs; exact-head CI completion and any demonstrated fixes; physical camera/USB/Bluetooth device acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Persistent inventory genealogy remains deferred until the owner authorizes a reconciliation approach with current `development` immutable inventory contracts. Continue self-contained scanner fixes only.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## GS1 internal-company privacy boundary and scanner throughput controls — 2026-12-26

### Internal GS1 AIs 90–99
- Core recognizes AI90 (X82, max 30 characters) and AI91–99 (X82, max 90). They are retained in local scan data and included in local identity/deduplication.
- `prepareGs1ResolverValue()` parses GS1 locally. If internal AIs are present, only public GS1 AIs are reconstructed in the outbound resolver payload; the raw scan remains local. An internal-only scan creates a local unknown queue item and does not issue a network request. Invalid GS1 is rejected locally.
- The scanner dialog sends only `resolverValue` to the resolver. Internal data returned by a stale/unexpected server response is filtered out; only the internal attributes from the current local scan are retained.
- The review UI labels AI90–99 as organization-private/local and explicitly states they are not sent for server resolution. Queue-full, duplicate and closed-session outcomes report accurately.
- Server-side `BarcodeValue` tests explicitly reject company-internal AIs at the shared resolver parser boundary as defense in depth.
- GS1 privacy detection requires recognizable GS1 framing: symbology identifier (such as ]C1), FNC1/GS separator, parenthesized HRI or an explicit GS1 format. If a HID scanner strips all GS1 framing and omits symbology, an internal AI payload can be indistinguishable from an ordinary barcode; physical device acceptance must verify that the scanner preserves GS1 framing.

### Scanner reliability
- Resolver network concurrency is capped at 16 in-flight requests. Internal-only scans are processed locally before this cap and do not consume network slots.
- Camera is stopped when the page becomes hidden only if a camera stream is active; HID-only mode is not disturbed. Camera restart requires an explicit user action.
- HID inter-key delay remains clamped to 20–1000ms; invalid timestamps reset the wedge buffer. Resolver requests have a 15-second timeout and are aborted on session close/reconfiguration.

### Exact-head static review and CI
- Code/test head reviewed: `db7888a49ddb1688d88ec5192ce06bd15e455210`.
- Static inspection: 53 JS test declarations (0 duplicate-name groups); 25 PHP test methods (0 duplicate-name groups); 29 integration test declarations.
- Exact-head Actions: security-audit in_progress [52034488946]; tests pending [52034488907]; operations-mysql in_progress [52034488935].
- No local Node/PHPUnit/TypeScript/build/browser/hardware execution is claimed. No full test-suite pass is claimed unless a successful completed run is observed.
- Branch compare: 261 ahead / 83 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. Branch remains diverged; no merge/rebase/cherry-pick is authorized.
- `main` observed at `0339f608ea3055254128e7008210a1311838a14d`; unchanged.

### Remaining work
- Mission estimate approximately **91%**. Remaining: structured lot/serial/expiry allocations linked to immutable stock movement IDs; exact-head CI completion and any demonstrated fixes; physical camera/USB/Bluetooth acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance.
- Persistent inventory genealogy remains deferred until the owner authorizes reconciliation with current `development` immutable inventory contracts. Continue self-contained scanner fixes only.
- Git invariants: work only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.

## Local-only GS1 privacy and exact scanner quantity follow-up — 2026-12-26

- GS1 internal AI 90–99: core parser accepts AI90 X82 ≤30 and AI91–99 X82 ≤90; `prepareGs1ResolverValue()` strips these fields from any outbound resolver request. Internal-only scans stay in the local queue with no network request. Mixed scans send only public AI data. Malformed GS1 is rejected client-side.
- Resolver metadata cannot inject private AIs: server-returned `gs1` metadata is filtered for 90–99; those values are retained only when present in the local scanned payload. UI explicitly labels them as organization-private/local and not sent to server. PHP's shared resolver parser rejects these internal AIs as defense in depth.
- The internal-AI privacy boundary depends on recognizable GS1 framing (symbology identifier, FNC1/GS separator, parenthesized HRI or explicit GS1 format). HID devices that strip all framing and symbology require a separate hardware acceptance check; such a payload may be indistinguishable from an ordinary barcode.
- Scanner concurrency is capped at 16 in-flight resolver requests; internal-only scans bypass the network cap. Resolver timeout is 15 seconds and session cleanup aborts all active requests.
- Camera backgrounding only stops an active stream; HID-only mode is not disturbed. HID timing remains clamped to 20–1000ms.
- MultiScanSession `totalQuantity` now returns an exact decimal string from BigInt units (no Number conversion); unit and frontend integration tests cover large four-decimal totals.
- Static review for code/test head `b2b33a62607466a53cccab2c50be73eb0b1b4b7f`: 54 JS tests (0 duplicate-name groups), 25 PHP test methods (0 duplicate-name groups), 417 integration-contract lines. Static review only; no local runtime test execution is claimed.
- Exact-head Actions: tests:pending#52034828633; security-audit:in_progress#52034828590; operations-mysql:in_progress#52034828600. No passing suite is claimed unless a completed successful workflow is observed.
- Branch compare: 266 ahead / 106 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`; still diverged. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Remaining: structured lot/serial/expiry allocation linked to immutable stock movement IDs; exact-head CI completion and any demonstrated fixes; physical camera/USB/Bluetooth acceptance; WAMP/browser/mobile/Axe/screen-reader acceptance. Persistent inventory genealogy remains deferred until owner-approved reconciliation with current development's immutable inventory contracts.
- Continue only on `feature/lenya-universal-scanner`; no main changes; no merge/rebase/cherry-pick/PR merge/force-push/history rewrite.


## Local-only GS1 privacy boundary and DataBar fallback — 2026-12-26

- Implementation commit: `f7df6416d16ca48a10c41ffae73b5dd77ea243b0`; tests/checkpoint follow-up is the current commit.
- JavaScript scanner still preserves GS1 company AIs 90–99 in the local queue and filters them from resolver payloads. The Product Barcode Manager now applies the same local filter before catalog registration; private-only identifiers are not posted. User feedback identifies when fields were removed.
- PHP `BarcodeValue` rejects company-internal AIs 90–99 at the parser boundary. Both `resolveProductBarcode` and `addProductBarcode` run that validation even when callers omit symbology, preventing private fields from being returned or persisted through direct service calls.
- GS1 DataBar readers returning a bare, valid GTIN-14 (including the `]e0` symbology prefix) remain supported. Invalid check digits are rejected; the local scan queue receives AI 01 metadata for traceability.
- Regression counts: 54 JavaScript scanner tests, 26 PHP BarcodeValue tests, 11 scanner feature tests, 31 frontend integration contracts. No local Node/PHPUnit/type/build/browser/device suite was executed in this session.
- Prior compare before this follow-up: 269 ahead / 108 behind `development`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. Protected `main` observed at `0339f608ea3055254128e7008210a1311838a14d` and unchanged.
- Exact-head CI is required after these tests land; no passing status is claimed.
- Work only on `feature/lenya-universal-scanner`; no merge/rebase/cherry-pick/PR merge/force push/history rewrite.


## Scanner accessibility semantics — mode and queue — 2026-12-26

- Scanner source selectors now expose their active state via `aria-pressed`, while remaining grouped under the existing Persian-labelled scan-method group.
- The scan queue now has explicit list/listitem semantics so assistive technology can identify the queue and its individual entries.
- Added a frontend integration contract that pins both active-mode state and scan-queue semantics. Integration-contract count: 32.
- Static source update only; no local runtime or screen-reader acceptance is claimed. Exact-head CI and device/browser accessibility checks remain required.
- Current feature branch continues to diverge from development; no merge/rebase/cherry-pick. Main untouched.


## Universal Scanner — HID partial-buffer focus and paste isolation — 2026-12-26

- Starting HEAD: `564819c850ddc6b623956daf2e16a03b2e610612`; active branch `feature/lenya-universal-scanner`; `development`: `3fa1894a83b8d9cb9815578b292b867ee3501992`; `main`: `0339f608ea3055254128e7008210a1311838a14d` (untouched).
- Fixed a HID keyboard-wedge lifecycle gap: incomplete input is discarded whenever the scanner field loses focus, receives external input/paste, or the dialog/source lifecycle changes. This prevents a later scan from being concatenated with a stale prefix.
- Added a unit regression proving an adapter reset clears both buffered characters and its inter-key timing state, plus an integration contract for blur/change/source-reset behavior.
- Exact-head Actions are pending for this change; no local Node/PHPUnit/browser/mobile/device suite was executed in this connector-only session.
- The branch remains diverged from `development` (`271` ahead / `119` behind); no merge/rebase/cherry-pick is authorized. Persistent inventory lot/serial genealogy remains deferred until owner-approved reconciliation with newer inventory contracts.
- Next: verify current Actions and continue physical camera/HID plus browser/mobile/accessibility acceptance. `main` unchanged.


## Universal Scanner — workspace role enforcement regression — 2026-12-26

- Starting feature HEAD: `a1d48f5852f27e75d34f50009f7867464c54578a`; development HEAD observed: `2b0414de2d55f18fc4024f535c5f43fe909982d3`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Added a feature regression with a real active Tenant and Workspace member using the built-in `member` role. That role can resolve an existing barcode and list aliases (`store.view`) but cannot add or deactivate an alias (`store.manage`).
- The test also verifies the barcode registry remains unchanged after denied mutation attempts. This pins the shared service `context()` permission boundary, independently of route middleware.
- Static test inventory: 12 methods in `UniversalScannerServiceTest`. No local PHPUnit suite was run; exact-head Actions are still the validation gate.
- Branch was already diverged (272 ahead / 129 behind development, base `750458485f80ac9a5798574208905e6bccbc0843`). No merge/rebase/cherry-pick.
- Work only on `feature/lenya-universal-scanner`; main untouched.


## HID wedge input correction — preserve per-key entry, reject paste — 2026-12-26

- Starting HEAD: `4772eb493f8917ad15c5b935be565699b201e216`; development HEAD observed: `c762519e4c57cd521731a87fe73b1428476557d1`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Fixed a HID input lifecycle regression: a controlled input's `onChange` fires on every typed character, so resetting the keyboard-wedge adapter there would empty its buffer after each key and prevent complete scans.
- Removed the per-character reset. Incomplete input still resets on blur and source/dialog lifecycle changes. Paste is now explicitly prevented and clears the adapter buffer, keeping clipboard text out of the scan channel.
- Updated the integration contract to assert that `onChange` does not reset the adapter and `onPaste` prevents clipboard input. Frontend integration contract count: 33.
- Static code review only; no local Node, browser, physical HID or screen-reader run was performed. Exact-head CI is required.
- Branch remains diverged from development; no merge/rebase/cherry-pick. Main untouched.


## Universal Scanner — guards against loss of supplemental GS1 data — 2026-12-26

- Starting HEAD: `704f4367c2b3e58653c458985fb4c62fe6e21b34`; active branch: `feature/lenya-universal-scanner`.
- Added `hasGs1SupplementalMetadata()` to the shared scanner core and TypeScript declarations. Plain product GTIN AIs 01/02/03 remain eligible for existing product-only workflows; any other parsed GS1 attribute is treated as supplemental data.
- Manufacturing material consumption, branch-transfer drafts, and operations catalog/order/receipt/stocktake/adjustment/transfer adapters now stop before mutating their drafts when supplemental GS1 data is present. The UI explains that the form cannot persist lot, serial, expiry, measurement, logistics, or organization-private fields. This replaces silent loss with an explicit safe outcome.
- Added a scanner-core regression for GTIN-only versus lot/expiry/serial/private/measurement data and an integration contract covering all three adapter families.
- This is a safe validation gate, not persistent lot/serial genealogy. Writing traceability to immutable inventory movements must be designed against the newer inventory contracts on `development`; no merge, rebase or cherry-pick was performed.
- Static source test declarations after this change: 56 scanner-core unit tests and 34 scanner integration contracts. These are counts from source, not executed runtime results.
- Previous exact-head test and MySQL Actions were cancelled as the branch advanced concurrently; the security-audit passed on an ancestor SHA only. No full-suite pass is claimed for this patch.
- Development observed while preparing this patch: `c762519e4c57cd521731a87fe73b1428476557d1`; main: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). Continue only on this feature branch; exact-head Actions and hardware/browser/accessibility acceptance remain required.


## Universal Scanner — reject lot/serial data as product aliases — 2026-12-26

- Starting HEAD: `813ca01277d51d5193746e634033d2ab51069fdc`; branch: `feature/lenya-universal-scanner`.
- Product barcode registration now accepts only primary GTIN identifiers (AIs 01/02/03) when a GS1 value is stored as a product-level alias. Lot, expiry, serial, measurement and other supplemental AIs are rejected at the authoritative PHP service boundary; the React manager gives the same early feedback. Resolver scans remain able to resolve the GTIN and return the full GS1 data to the local scan queue.
- Added PHP unit coverage for primary versus supplemental AIs, a workspace service regression proving lot/expiry/serial aliases do not enter the registry, and a frontend contract for the UI/server boundary.
- Static source declarations now: 27 PHP BarcodeValue tests, 13 scanner service feature tests, and 35 frontend scanner integration contracts. Not execution results.
- Previous GS1 draft guards remain active: product/quantity-only forms reject supplemental metadata instead of silently flattening it. Persistent batch/serial genealogy and allocations against immutable inventory movements remain the next domain feature; history is still diverged from `development`, so no merge/rebase/cherry-pick is performed.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`. Exact-head CI and physical device/browser/accessibility acceptance remain required.


## GS1 DataBar AIM identifier normalization — 2026-12-26

- Starting HEAD: `1757ff4c9a8a5d1176a3677e2d84b32bcb6683e9`; development HEAD observed: `5911c3468078287bb8f672dd316cdecf739201ed`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- DataBar raw GTIN-14 fallback now emits explicit GS1 element string `(01)GTIN` in JavaScript and PHP. This keeps GTIN semantics when a reader sends AIM identifier `]e0` without a separate symbology field; resolver code can still parse AI 01 and search GTIN aliases.
- Updated JS/PHP helper expectations and added a feature test calling `resolveProductBarcode(']e0' + GTIN)` with no format. It verifies successful resolution against an existing UPC-A product alias.
- The latest product-alias guard from the parallel assistant remains intact: only primary GTIN AIs are stored as product aliases; batch, expiry and serial fields are rejected from that catalog write path.
- Static counts: 56 JavaScript scanner tests, 27 PHP BarcodeValue tests, 14 scanner feature methods. No local runtime test suite was executed.
- Branch remains diverged (276 ahead / 149 behind development, base `750458485f80ac9a5798574208905e6bccbc0843`). No merge/rebase/cherry-pick. Main untouched.


## Universal Scanner — primary product barcode boundary — 2026-12-26

- Starting HEAD: `f11a552fb8395b3093ee758d8b7058706c0a6d51`; branch: `feature/lenya-universal-scanner`.
- Centralized product identifier validation in `BarcodeValue::assertProductIdentifier()`. GS1 product-level identity is normalized to a primary GTIN (AI 01/02/03); batch, expiry, serial and all other supplemental GS1 data are rejected. GS1 DataBar AIM fallback normalizes to AI 01 and remains accepted; ordinary EAN/UPC strings remain accepted.
- Applied the rule to `storeProduct`, `updateProduct`, and additional barcode registration in the service layer. This closes the legacy product form/API bypass; checks do not depend on the React barcode manager.
- Added PHP unit cases for normalization and rejection, service feature coverage for both create and update, and a frontend source contract pinning all service boundaries.
- Static source declarations now: 28 BarcodeValue unit methods, 15 scanner service feature methods, and 36 frontend scanner integration tests. These are counts only; no local test suite has run.
- Existing draft guards remain until operational forms can persist supplemental GS1 data. Persistent lot/serial inventory genealogy, exact-head CI and physical browser/device/accessibility acceptance are still open. No merge/rebase/cherry-pick.
- Development observed while preparing: `1cc7a39b01478add4e6b831c7a327b0beeaf412f`; main: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).


## Universal Scanner — Store catalog barcode boundary — 2026-12-26

- Starting HEAD: `2a3c855013ad1bb616e19db116f60b1e867bc676`; branch: `feature/lenya-universal-scanner`.
- Closed the remaining direct barcode-write paths in `StoreCatalogExtensionService`: variant creation, base-product edits, and variant edits now use `BarcodeValue::assertProductIdentifier()` before any new persistence. Store catalog writes now share the same GTIN-only product identity rule as the shared catalog API.
- Exact prior idempotency replays are checked before normalization, preserving the original request payload hash and replay behavior. New persistence stores the normalized product GTIN. Lot, expiry and serial GS1 payloads are rejected before writes.
- Added a PHP feature test covering all three mutation paths and verifying no product barcode was written, plus a frontend source contract for the service boundary.
- Static declarations: 56 scanner-core JS tests, 37 scanner integration contracts, 15 scanner service feature tests, 28 BarcodeValue unit tests, and 58 shared operations feature tests. These are source counts, not executed results.
- CI on the preceding exact HEAD: security audit succeeded; quality tests and MySQL Laravel suite were in progress at last check. This commit requires new exact-head CI.
- Development observed while preparing: `12b39971a0d665c2cd15421fa2f62fb777ed1d59`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`. Feature history is still diverged; no rebase, merge or cherry-pick.


## Universal Scanner — GS1 regression fixture corrections — 2026-12-27

- Starting HEAD: `1042d9b1adc76982ba6823db5dd6a1ac659ee319`; branch: `feature/lenya-universal-scanner`.
- Corrected invalid GS1 test fixtures without relaxing parser/production validation: SSCC/GSRN check digit `...5675 → ...5672`, AI402 company prefix GLN check digit `...560 → ...569`, and AI416 location GLN check digit `...4359 → ...4352`.
- Corrected two contradictory tests: the AI7004 “missing association” sample now omits its GTIN, and AI8011 invalid data now uses nonnumeric characters rather than leading zeros (which are valid).
- Added the required GTIN association to valid and invalid AI7007 date-pair samples so those tests reach date-range validation rather than failing earlier at the required association check.
- These fixture changes address the 5 PHPUnit errors and 2 assertion failures reported by the parent run `52036540847` on `2a3c855`. No local PHP/Node tests have been executed in this session; exact-head Actions are the verification gate.
- Development at preparation: `a2698014ed4d7526a1a4996b4cc75e2956358113`; main unchanged at `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase/cherry-pick.


## Universal Scanner — legacy supplemental-GS1 resolver and backfill boundary — 2026-12-27

- Starting HEAD: `e18770d9e644e5c7231d108f2e6fb724008459c5`; branch: `feature/lenya-universal-scanner`.
- Legacy resolver fallback no longer treats a full lot/expiry/serial GS1 payload stored in `operations_products.barcode` as a product-wide identifier. When a scan contains supplemental GS1 AIs, the exact supplemental payload is ignored in legacy and historical alias matching; the primary GTIN and its UPC/EAN equivalents can still resolve the correct product.
- Manufacturing material resolution applies the same rule while preserving SKU fallback and selected-order reservation checks. Added a collision regression: an unrelated legacy product with the exact same lot-specific barcode cannot make the GTIN material scan ambiguous.
- Historical registry rows that contain supplemental GS1 data are displayed as inactive, not as usable product aliases. The legacy product-barcode listing likewise marks invalid legacy payloads inactive.
- Barcode-registry migration backfill now calls the shared product-identifier validator and skips lot/serial/expiry values instead of promoting them to product aliases.
- Added PHP feature coverage for migration backfill, legacy resolver behavior, historical alias status and manufacturing collision, plus a frontend contract for both resolver boundaries and migration guard.
- Static declarations: 16 universal scanner service feature tests and 38 scanner frontend integration tests; not execution results. No parser rules were relaxed.
- Previous exact-head Actions are still running on `e18770d`; this new commit will require a fresh exact-head run. Development observed: `a2698014ed4d7526a1a4996b4cc75e2956358113`; main unchanged: `0339f608ea3055254128e7008210a1311838a14d`. No rebase, merge or cherry-pick.


## Universal Scanner — manufacturing private-GS1 API boundary — 2026-12-27

- Starting HEAD: `bb7f85a13f9e20edf2f0b7d7fe7d5be6a8a75ef0`; branch: `feature/lenya-universal-scanner`.
- Manufacturing material scan resolution now runs `BarcodeValue::prepareGs1ResolverValue()` before querying product aliases or legacy SKUs, aligning its server trust boundary with the shared operations resolver. Private organization GS1 AIs (90–99) and malformed GS1 values are rejected instead of being swallowed by a parser catch and retained in lookup/response data.
- GTIN-only DataBar handling uses the same canonical prepared value as the shared resolver. Public GS1 lot/expiry/serial attributes remain available to the local manufacturing scan queue.
- Added a PHP regression asserting a direct server request with AI 91 is rejected, plus a frontend contract proving the sanitizer runs before the first DB lookup.
- Static declarations: 31 ManufacturingWorkflowTest methods and 39 scanner frontend integration tests. These are counts from source, not execution results.
- Last exact HEAD `bb7f85a`: security audit passed; SQLite full suite and MySQL full suite were still in progress at last poll. This commit requires fresh exact-head CI. No local execution claimed.
- Development observed while preparing: `16dec1c5974c89e0157cee49624592ce995e6c23`; main unchanged: `0339f608ea3055254128e7008210a1311838a14d`. No rebase, merge or cherry-pick.


## Universal Scanner — align GS1 helper names and regression fixtures — 2026-12-27

- Starting HEAD: `39a7f96ad243c2a7aa5a33c1adf31861f20388ce`; branch: `feature/lenya-universal-scanner`.
- Fixed the PHP helper call sites to use the actual `BarcodeValue::hasSupplementalGs1Metadata()` method in both Operations and Manufacturing. This resolves the 12 related undefined-method PHPUnit errors seen on the parent run.
- Added direct unit coverage for GTIN-only versus lot/expiry/serial/measurement metadata; imported the DB facade required by the legacy barcode migration feature test.
- Corrected PHP parser fixture to keep company-private AIs out of server parsing tests (the dedicated resolver-boundary test continues to assert AIs 90/91/99 are rejected). Corrected the AI 7022 negative case: attribute order is not itself invalid; the negative sample now genuinely omits its required trade-item association. Mirrored the AI 7022 fixture correction in JS tests.
- The previous run also showed 13 errors and 1 failure, including the three issues above; no claim of passing tests. Exact-head tests and MySQL are still required.
- Static declarations: 29 BarcodeValue unit methods, 16 universal scanner service feature methods, 56 scanner-core JS tests. Counts only.
- Development observed while preparing: `ecee76bc316c7e136a622e4d7f0f3cfb83bd568d`; main unchanged: `0339f608ea3055254128e7008210a1311838a14d`. No history synchronization or merge.


## Universal Scanner — static formatter corrections — 2026-12-27

- Starting HEAD: `bad22643fece78133740460820aa6619aeccc8c3`; branch: `feature/lenya-universal-scanner`.
- Applied the exact formatting changes reported by `composer ci:check:static` in the four affected PHP files (arrow-function wrapping, concatenation spacing and excess blank lines). No runtime behavior or GS1 rules changed.
- Parent exact-head quality job failed only at the changed-PHP formatter stage. Security audit passed. PHPUnit and MySQL verification remain separate and must finish green on a fresh exact-head run.
- Development observed while preparing: `0139988e699a88ae8761c08e6b737bb18c1ac305`; main unchanged: `0339f608ea3055254128e7008210a1311838a14d`. No rebase, merge or cherry-pick.


## Universal Scanner — manufacturing resolver syntax fix — 2026-12-27

- Starting HEAD: `ae71f4ff58e7c8f2ef4c2dc6ed89f41e0749b670`; branch: `feature/lenya-universal-scanner`.
- Fixed the missing closing parenthesis in the legacy product candidate filter in `ManufacturingService::resolveOrderMaterialScan()`. This was the root ParseError at line 4081 and caused cascading failures across the SQLite PHPUnit suite.
- No resolver behavior changed: the callback still permits exact barcode/SKU matches and excludes a raw lot-specific barcode match when supplemental GS1 metadata is present.
- Parent exact-head quality run `52040101510` failed with 215 Errors / 60 Failures; the log identified this single parse error as the cause for dependent tests. Exact-head test rerun is required after this fix. Security audit passed; MySQL run `52040101524` was still running when checked.
- Development observed while preparing: `0139988e699a88ae8761c08e6b737bb18c1ac305`; main unchanged: `0339f608ea3055254128e7008210a1311838a14d`. No rebase, merge or cherry-pick.


## Universal Scanner — exact-head static-quality redeclaration fix — 2026-12-27

- Starting branch HEAD: `baa7daf105355e705601ad48e1964bffd87508ad`; branch: `feature/lenya-universal-scanner`.
- Investigated exact-head GitHub Actions run `52040723273`: the full SQLite PHPUnit step passed, the MySQL operations run `52040723252` passed, and security audit `52040727813` passed. The quality job stopped at static analysis before frontend contract tests/build because two top-level test declarations collided.
- Removed the repeated `KeyboardWedgeAdapter` import from `tests/Frontend/Scanner/universal-scanner.test.mjs` and removed the second top-level `manufacturingService` declaration from `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`; both files retain and reuse their original imports/bindings.
- Narrowed `ScanMatch.status` in `resources/js/lib/universal-scanner-core.d.mts` to the explicit supported status literals, removing a redundant `| string` type constituent. Runtime scanner behavior is unchanged.
- Updated both development and scanner-specific checkpoints. Exact-head CI for the new commit must still run; no success is claimed for the new SHA until those workflows finish.
- Development observed at `0139988e699a88ae8761c08e6b737bb18c1ac305`; comparison remains diverged (285 ahead / 203 behind, merge base `750458485f80ac9a5798574208905e6bccbc0843`). Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #181 remains open and currently targets `main`; it was not retargeted, modified, or merged. No rebase, merge, cherry-pick or force push was performed.
- NEXT: verify exact-head quality, frontend scanner contracts, build, SQLite/MySQL and security. Continue the documented remaining device/browser/Axe/manual scanner acceptance after CI. Keep lot/serial genealogy separate until its persistence contract is designed against immutable inventory movements.


## Universal Scanner — non-blocking camera resolution — 2026-12-27

- Implementation commit: `1b4706c0887978701adae487228aa01c43a371be` on `feature/lenya-universal-scanner`; previous HEAD: `f4952809ec0712983568c734913f79b8fc8d63f7`.
- Camera frame decoding no longer waits for each HTTP resolver response. Each detection now starts its bounded resolver task without blocking the next animation-frame cycle; the existing 16-request in-flight ceiling, duplicate suppression, session-generation checks, timeout, cancellation and error feedback remain in force.
- Added an integration contract proving the camera frame loop does not await `handleValue`, uses the capped resolver concurrency, and continues scheduling animation frames.
- Files: `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx` and `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`.
- Exact-head Actions for this implementation SHA: `tests` run `52100457329` pending, `operations-mysql` run `52100457357` pending, security runs `52100463277` and `52100457349` in progress at the last poll. No passing result is claimed for this SHA yet.
- The prior static-quality repair at `f4952809ec0712983568c734913f79b8fc8d63f7` removed the duplicate test import and duplicate top-level binding and narrowed the declaration-only status union. Its latest exact-head Actions were still running when inspected; its security run had succeeded.
- Current `development`: `e025071d4314072b4c82543da1e23b8dd1733779`. Compare remains diverged: 287 ahead / 205 behind; merge base `750458485f80ac9a5798574208905e6bccbc0843`. Reconciliation is deliberately deferred; do not merge, rebase or cherry-pick.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #181 remains open against `main`, untouched and unmerged.
- NEXT: inspect exact-head CI results, run frontend scanner contracts and build, complete route-to-domain coverage review, then perform browser/camera/HID/Axe and physical-device acceptance. Do not claim end-to-end completeness until these acceptance gates pass. Persistent lot/serial genealogy remains outside this tranche until it can be attached safely to the immutable inventory movement/stocktake model.


## Universal Scanner — catalog primary barcode registry synchronization — 2026-12-27

- Implementation commit: `b67670e3a447165d71854765671fb06b52bde891` on `feature/lenya-universal-scanner`; previous HEAD: `3d2239563fa8b6fcd70c88463219fb9ee688870d`.
- Existing product creation now registers a non-empty legacy primary barcode in `operations_product_barcodes` inside the same transaction, using the existing collision, immutability and idempotent reconciliation path.
- Product edits now reconcile a changed primary barcode through the same registry service. Existing active identifiers are retained as secondary aliases; new primary identifiers are checked against all aliases in the workspace so direct catalog create/update cannot make a second product claim a registered alias.
- Clearing the primary field marks its former active primary alias inactive, records an immutable `barcode_removed` event and audit entry, and leaves unrelated aliases untouched.
- Added feature regressions for creation registration, changing primary to an existing alias, cross-product collision prevention on create/update, and clearing the primary while preserving alternate aliases. The legacy fallback test now explicitly simulates a pre-registry product row.
- Changed files: `app/Services/Operations/SharedOperationsService.php` and `tests/Feature/Operations/UniversalScannerServiceTest.php`.
- Exact-head CI for `b67670e`: tests run `52100933755` pending; MySQL run `52100933767` pending; security audit `52100933855` queued at last poll. No result is claimed as passing yet.
- Current `development`: `e025071d4314072b4c82543da1e23b8dd1733779`. Compare remains diverged (289 ahead / 205 behind; merge base `750458485f80ac9a5798574208905e6bccbc0843`). No history reconciliation, rebase or cherry-pick.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #181 remains open against `main`, untouched and unmerged.
- NEXT: verify exact-head CI and static quality; review direct Store variant barcode writes against the same registry boundary; inspect resolver/UI privacy, branch scopes and accessibility; complete browser/HID/camera/Axe/device acceptance. Persistent lot/serial genealogy remains an explicit open domain integration, not something silently written into product-wide identifiers.


## Universal Scanner — Store catalog registry and immutable primary-transition history — 2026-12-27

- Latest implementation commit: `d04773f5f4811cc874ec3161dfded8a4ec1d1cb2` on `feature/lenya-universal-scanner`; previous implementation: `3eed03e06d3133a6fbc36efe84394acfc7af812e`.
- Extracted shared barcode-registry reconciliation into `ProductBarcodeRegistrySynchronizer`, injected into both Operations and Store catalog services. Store variant creation and Store base/variant updates now synchronize their primary identifiers in the same transaction as the catalog write.
- Primary transitions now write immutable `barcode_primary_changed` history with old/new barcode hashes and the prior registry row where available. Each transition event key is derived from its operation idempotency key, so switching A→B→A→B creates distinct history records instead of suppressing later transitions as duplicate legacy reconciliations.
- Added a regression that changes a product primary alias back and forth and asserts three distinct transition events with the expected previous identifier hash. Existing Store regression covers primary registration/change for base products and variants, resolution, and rejection of claiming a secondary alias owned by another product.
- Files in the two implementation tranches: `app/Services/Operations/ProductBarcodeRegistrySynchronizer.php` (new), `app/Services/Operations/SharedOperationsService.php`, `app/Services/Operations/StoreCatalogExtensionService.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`, and `tests/Feature/Operations/UniversalScannerServiceTest.php`.
- Exact-head Actions for `d04773f`: Tests run `52101841580` pending; MySQL run `52101841534` queued; security runs `52101841596` in progress and `52101847362` queued at last poll. No pass is claimed yet. On immediately prior `3eed03e`, security succeeded, Tests was in progress and MySQL was cancelled; those results do not validate the current SHA.
- Current `development`: `ada02403a2033c85058a8f270c8ef34dc2731f2c`. Compare remains diverged: 292 ahead / 208 behind, merge base `750458485f80ac9a5798574208905e6bccbc0843`. Do not reconcile the histories without an explicit plan; no merge/rebase/cherry-pick was performed.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #181 remains open against `main`, untouched and unmerged.
- NEXT: inspect exact-head CI and correct any reproduced failures; finish audit of the scanner integrations and all remaining product barcode write paths; run browser/Axe and camera/HID device acceptance. Lot/serial genealogy remains an explicit open workflow/data-model task because product-level aliases are not a safe place to persist per-lot or per-unit metadata.


## Universal Scanner — catalog validation field alignment — 2026-12-27

- Implementation commit: `364b5cb46ab3e37d1eeeec7512b8ce69879f3eaf` on `feature/lenya-universal-scanner`; previous checkpoint HEAD: `7eb339756d9929ee0bc557443b539977cf0a5467`.
- Product-level registry ownership/inactive-identifier conflicts now report validation under the catalog form field `barcode`, consistently for Operations products and Store base/variant records. This aligns server-side registry errors with each existing form rather than returning them as the generic scanner API's `value` field.
- Updated both Operations scanner and Store catalog feature assertions to pin the field mapping. No resolver, registry identity, permission or persistence behavior changed.
- Exact-head Actions for `364b5cb`: tests run `52102063020` pending; MySQL run `52102063035` in progress; security run `52102063003` succeeded and a duplicate security run `52102068202` is in progress. No full-suite or MySQL pass is claimed yet.
- Current `development`: `e5eaa9097311632e523904caef32f61e7f10339c`; compare remains diverged (294 ahead / 209 behind, base `750458485f80ac9a5798574208905e6bccbc0843`). Protected `main`: `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- PR #181 remains open, unmerged, and still targets `main`; no PR retarget, rebase, merge or cherry-pick was performed.
- NEXT: inspect exact-head CI and resolve only reproducible failures; continue the remaining workflow/branch/privacy and device/browser accessibility review; keep the scanner separate until there is an explicit integration plan. Lot/serial genealogy and physical camera/HID/Axe acceptance remain open acceptance gates.


## Universal Scanner — route throttling regression coverage — 2026-12-27

- Latest implementation/test commit: `37fb509ae53d46d062c3225a48c3f4e74e323f90` on `feature/lenya-universal-scanner`; previous code commit: `364b5cb46ab3e37d1eeeec7512b8ce69879f3eaf`.
- Added scanner integration contracts for all three server resolver families: Operations scanner and product barcode aliases, Finance fixed-asset scans, and Manufacturing order-material scans. The contract pins workspace/module profile middleware, numeric order binding, and 120/min resolver throttles; catalog alias list/create/deactivate endpoints retain 60/30/20 per-minute throttles.
- The preceding code commit also aligned registry conflict errors to the existing catalog `barcode` form field and updated regression expectations. Primary transition history remains immutable and idempotency-keyed.
- Exact-head Actions for `37fb509`: tests run `52102308355` pending; MySQL run `52102308340` pending; security run `52102308323` in progress and duplicate run `52102314318` queued. No exact-head pass is claimed. On previous `364b5cb`, security succeeded; tests were pending and MySQL was in progress at the last poll.
- Current `development`: `f47f8ed206f23f01cdc4417b02f09ad6599f71df`; compare remains diverged (296 ahead / 210 behind; merge base `750458485f80ac9a5798574208905e6bccbc0843`). Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #181 remains open, unmerged, and still targets `main`; no retarget, rebase, merge or cherry-pick was performed.
- NEXT: inspect exact-head CI and fix only evidence-backed failures; continue the remaining workflow/branch/privacy review and complete real-browser, Axe, camera/HID and physical-device acceptance. GS1 lot/serial genealogy remains explicitly open until inventory movement/stocktake contracts can persist it without data loss.


## Universal Scanner — resolver response privacy allow-list — 2026-12-27

- Latest implementation/test commit: `32c35a32108ffac1f4f082707aeda4a253bd4007` on `feature/lenya-universal-scanner`; previous branch HEAD: `6065256b5f60b0d84488a5ee85d3d1c350f302c2`.
- Added a feature-level privacy contract for `SharedOperationsService::resolveProductBarcode()`. A matched resolver response is now pinned to the exact top-level shape `status, matched_by, product` and to the nine approved product summary fields only: `id, name, sku, type, unit, barcode, scanned_value, format, gs1`. The test explicitly rejects tenant/workspace/warehouse identifiers, stock balances and reservations, cost/price and financial-account fields.
- This is an allow-list regression test; resolver behavior and returned payload were not changed.
- Exact-head Actions for `32c35a3`: tests run `52102829332` pending; MySQL run `52102829342` pending; security run `52102829343` queued. No validation pass is claimed yet.
- Current `development`: `030e8dce74bb9e798d288646104cfae4fb837f37`; compare remains diverged (298 ahead / 212 behind; merge base `750458485f80ac9a5798574208905e6bccbc0843`). Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #181 remains open, unmerged, and still targets `main`; no retarget, rebase, merge or cherry-pick was performed.
- Inventory model review confirmed that `operations_inventory_movements` are immutable, with stock changes funneled through the transactional `applyStock()` helper plus a few explicit opening-valuation/manufacturing-reversal paths. Lot/serial genealogy must be implemented additively against those immutable movement references and all relevant receipt, stocktake, transfer, sale/consumption and reversal workflows; it must not overwrite movement history or add lot fields to product-wide aliases. This larger domain integration remains open.
- NEXT: inspect exact-head CI and fix only reproducible issues; continue bounded review of inventory workflows and prepare an additive, fully testable lot/serial allocation design before coding it. Camera/HID physical device, real-browser/Axe and owner WAMP acceptance remain outstanding.


## Universal Scanner — resilient multi-alias registration and privacy allow-list — 2026-12-27

- Latest implementation/test chain: `f8a0d9bd38175c239be80e225d27abd75c0cbc11` (batch-contract assertion) over `07207f34a7bdd39efe9e77c6e6e615dbede207cf` (batch registration fix) on `feature/lenya-universal-scanner`; previous checkpoint HEAD: `fee5d307079214984865933b6529ebe7dce10c33`.
- Product Barcode Manager now shares one GS1 product-alias sanitizer between manual and multi-scan registration. Batch registration no longer calls the single-add handler repeatedly while relying on React's asynchronous `busy` state; it submits each unique item under one batch lock, retains per-item validation/API failures, refreshes the alias list once, and reports partial success and refresh failure separately. Existing product-match filtering, private-AI stripping and GTIN-only alias policy remain intact.
- Added frontend integration coverage for the shared sanitizer, sequential batch POST path, exactly one refresh GET, no nested single-add call, and visible partial-failure summary.
- The preceding exact-head `32c35a3` added a PHP feature test pinning the resolver output allow-list: the three-field response envelope and nine safe product summary fields only; tenant/workspace/warehouse IDs, stock/reservation figures, costs/prices and financial-account fields must remain absent.
- Exact-head Actions for `f8a0d9b`: tests run `52103239070` pending; MySQL run `52103239062` in progress; security runs `52103239058` and `52103244317` in progress. No pass is claimed yet; no local Node/PHPUnit/browser/device tests were run in this environment.
- Current `development`: `cf6bd68a21addeb577d85fd72d3226de75b93df5`; compare remains diverged (301 ahead / 213 behind; merge base `750458485f80ac9a5798574208905e6bccbc0843`). Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #181 remains open, unmerged, and still targets `main`; no retarget, rebase, merge or cherry-pick was performed.
- NEXT: inspect exact-head CI and fix only evidence-backed failures; continue the additive lot/serial allocation design against the immutable `applyStock()` movement path; complete camera/HID browser, Axe and owner-side WAMP acceptance. GS1 supplementary data remains protected from product-wide alias storage and is not yet persisted as inventory genealogy.


## Universal Scanner — CI regression corrections — 2026-12-29

- Working branch: `feature/lenya-universal-scanner`; baseline HEAD: `add856d14ae6eb768822b2dd76e50653043b7fbc`. All changes in this entry are confined to this branch.
- Latest exact-head CI before these corrections: Security Audit passed. SQLite suite reported 2,086 tests with 7 errors, 4 failures and 13 skipped; MySQL suite reported 2,075 passed, 9 failed and 2 skipped. The failures were traced to invalid overlength GS1 AI(10) fixtures, stale/inverted FEFO dates, a SQLite decimal-format assertion, a legacy mixed-stock fixture that used the now-blocked public adjustment API, an incorrect expectation for the existing FEFO purchase-return allocator, and overly strict FEFO re-planning on idempotent manufacturing-reversal retries.
- Corrections in this commit: retain the GS1 AI(10) 20-character validation limit and shorten invalid test identifiers; make FEFO dates UTC-relative; make expired/sellable lot test dates relative to the run date; normalize SQLite numeric strings with `Decimal`; model legacy aggregate-only quantity directly in the mixed-ledger test fixture; assert purchase-return FEFO allocation and its immutable movement linkage; validate persisted reversal allocations on retries without recalculating a new FEFO plan.
- Changed files: `app/Services/Operations/InventoryTraceabilityService.php`, `tests/Feature/Operations/InventoryTraceabilityServiceTest.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, plus both checkpoint files.
- Test status for this commit: pending exact-head GitHub Actions rerun; no pass is claimed yet. Local execution was unavailable in this session, so authoritative validation is the branch's GitHub Actions matrix.
- Integration blocker: last observed comparison to `development` was 431 commits ahead / 228 behind. PR #181 remains open against `main`; it was not retargeted or merged. `main` and `development` were not modified.
- Next actions: inspect exact-head SQLite/MySQL, frontend contract/type/build and security jobs; fix any remaining regressions; then complete camera/HID browser, Axe and owner-side WAMP acceptance. Do not mark the branch 100% or merge-ready until integration is reconciled and device acceptance is complete.


## Universal Scanner — Composer security remediation — 2026-12-29

- Branch/parent: `feature/lenya-universal-scanner` / `337bc53e396aa0ec85d5075e9aebab5968b3506f`; only this branch is updated.
- Exact-head security audit on `337bc53e396aa0ec85d5075e9aebab5968b3506f` failed because the lock file contained four advisories affecting three transitive dependencies: `egulias/email-validator 4.0.5` (two high-severity reports, patched in 4.0.7), `league/commonmark 2.11.1` (embed-fetch denial of service, patched in 2.12.0), and `nette/utils 4.1.6` (quadratic-time string processing, patched in 4.1.7).
- Updated only the three corresponding locked package entries to the upstream patched tags. Composer manifests confirm their runtime requirements remain compatible with the project's PHP 8.3+ platform and their runtime dependency requirements remain unchanged; `composer.json` and the lock content hash are unchanged.
- Upstream patch references: `egulias/EmailValidator 4.0.7` (GHSA-gqww-hx7q-rvqm and GHSA-8fc8-4g95-gg3h), `thephpleague/commonmark 2.12.0` (GHSA-5gh6-chcf-gvwv), and `nette/utils v4.1.7` (GHSA-hccp-p4jh-xqp3).
- Changed files: `composer.lock` and both development checkpoint documents. No application behavior or version constraints were changed in this dependency-only commit.
- Validation: dependency manifests and upstream tag commits verified; exact-head `composer audit`, full SQLite/MySQL suites, static checks and frontend build remain pending. Do not mark the audit resolved until the branch Actions audit passes.
- Branch alignment: at review, `development` was `114081856209f8a020585b8c813261141b3566fa`, protected `main` was `0339f608ea3055254128e7008210a1311838a14d`, and comparison was 432 commits ahead / 234 behind. PR #181 still targets `main` and remains unmerged. Neither `development` nor `main` was modified.
- NEXT: inspect exact-head CI after this lock refresh; fix only reproducible regressions; then complete remaining scanner/browser, Axe, TypeScript/build, camera/HID and local WAMP acceptance.


## Universal Scanner — explicit pause/resume lifecycle — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent commit: `51a2fa5dcf735c44d9e4fee9de65cee823bfde00`.
- Completed the architecture-plan pause/resume behavior in the actual scanner dialog, not just the queue model: operators can pause/resume from the session footer; a paused camera releases its media tracks and restarts only after an explicit resume; HID keystrokes are discarded while paused; pending resolver requests are aborted and generation-fenced so late responses cannot mutate a paused queue; the same queue and undo history are retained across pause/resume.
- Added frontend integration coverage for the pause/resume lifecycle and race guards.
- Changed files: `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx`, `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`, and both checkpoints.
- Validation: source-level invariants added; exact-head frontend contract, TypeScript, build, PHPUnit and migration CI are pending. Manual camera/HID, browser accessibility/Axe and local WAMP acceptance remain unverified.
- Exact-head security audit on previous commit `51a2fa5dcf735c44d9e4fee9de65cee823bfde00` passed after the three Composer security updates. Full test workflow was still queued/running at the last check; no full-suite pass is claimed.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` is tracked separately and neither branch was modified. No merge, rebase, force-push or PR retarget was performed.
- NEXT: run exact-head CI for this change, fix any reproduced failures, then finish the remaining integration/device acceptance review.


## Universal Scanner — paused-camera privacy guard — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `660377a9ddc5076db7e03fec505dbf8933efd69d`.
- Closed the remaining paused-session camera path: the camera start action is disabled while paused, and the handler itself refuses to acquire media unless the session is running. Resume is the only path that re-enables camera start, after the queue transitions back to running.
- Added a frontend integration assertion for the camera guard.
- Changed files: `resources/js/components/workspaces/operations/universal-scanner-dialog.tsx`, `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`, and both checkpoints.
- Validation: exact-head CI pending; the prior dependency audit on `51a2fa5dcf735c44d9e4fee9de65cee823bfde00` passed. No full-suite pass is claimed yet.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` is unchanged by this work. No integration or PR action was performed.
- NEXT: inspect exact-head quality, MySQL, security and frontend build results; continue remaining acceptance gaps.


## Universal Scanner — manual barcode symbology parity — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `c3c06f4440845a3d60db560983bb8a33acf0d5cb`.
- Aligned the product barcode manager's manual format selector with the already-supported resolver/validator symbologies, adding Code 93, Micro QR, PDF417, Aztec, GS1, GS1 QR/DataMatrix and the GS1 DataBar families.
- Added a frontend integration contract to prevent the manual selector from falling behind scanner-core format support.
- Changed files: `resources/js/components/workspaces/operations/product-barcode-manager.tsx`, `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`, and both checkpoints.
- CI status at parent: security audit passed on `c3c06f4440845a3d60db560983bb8a33acf0d5cb`; MySQL migration succeeded and the complete MySQL suite was still running. The tests workflow for the same SHA remained pending; the earlier tests workflow on `660377a9` was still running. No full-suite pass is claimed.
- Manual camera/HID, browser/Axe and local WAMP acceptance are not recorded yet.


## Universal Scanner — isolated browser acceptance suite — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent commit: `7714c56b5d7be4805eaf0e544ba574539ecc5b02`.
- Added an isolated Playwright fixture mounting the real scanner dialog. It stubs only the resolver endpoint and keeps applied scans in local React state; no business write API is called.
- Browser coverage includes HID multi-scan, duplicate quantity increments, pause/resume blocking, local apply-to-draft, fake-camera on-demand acquisition and media-track release on pause/close, responsive overflow and serious/critical Axe checks.
- Added a dedicated GitHub Actions workflow for feature-branch browser acceptance and a `test:browser:scanner` npm script. Playwright/Axe are temporary CI dependencies and do not enter the application lockfile.
- Validation: workflow is newly added; the browser test has not yet run on GitHub Actions. Parent `7714c56b5d7be4805eaf0e544ba574539ecc5b02` has a passing security audit; full SQLite and MySQL jobs are still in progress.
- At this update `development` is `63d9145800032df5f7ef6060d8515848bd9a6650`; this is an independent branch advance and was not changed by scanner work. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #181 still targets `main` and remains open; no PR, merge, rebase or change to `main` was performed.
- NEXT: inspect the scanner-browser workflow and exact-head CI results, fix verified failures, and complete real device/browser acceptance.


## Universal Scanner — browser test JavaScript syntax correction — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `c98ecb78c269208268b0105f8e964987b5b6f8dc`.
- Removed TypeScript-only generic syntax from the `.mjs` Playwright callback; the browser test now uses standard JavaScript `querySelector` plus an `HTMLInputElement` runtime guard.
- Exact-head browser workflow was queued at the time of this patch; no test result is claimed until it finishes.
- `development` remains independently advanced at `63d9145800032df5f7ef6060d8515848bd9a6650`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed.
- NEXT: confirm browser workflow syntax/runtime, inspect full PHPUnit/MySQL and dependency audit results.


## Universal Scanner — robust browser fixture readiness check — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `6df59e1a45a5f1d5562aa80f535f869d5d8b1bf8`.
- Removed dependence on one Vite log phrase from the browser fixture readiness loop. The check now relies only on successful HTTP responses from the fixture, transformed TSX harness module and React refresh endpoint.
- This avoids false timeouts if Vite changes its dependency-optimization log wording while preserving actual endpoint readiness checks.
- The prior browser run was still in its Vite fixture-startup phase; this exact-head workflow revision must verify the improved readiness gate.
- `development` remains `63d9145800032df5f7ef6060d8515848bd9a6650`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- NEXT: inspect browser execution, SQLite, MySQL and security results.


## Universal Scanner — duplicate test binding cleanup — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `1fb61a420fa60e5b034c28ba09ce2a92a36cb738`.
- Removed the second top-level `manufacturingRoutes` declaration from `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`. The route fixture is now loaded exactly once and all manufacturing tests continue to reuse it.
- Root cause of the shared static-quality failure was confirmed by GitHub Actions: `Identifier manufacturingRoutes has already been declared` in this test file. The previous run reported one error and 124 existing warnings across 416 files.
- Full SQLite PHPUnit on parent `7714c56b5d7be4805eaf0e544ba574539ecc5b02` passed; later CI revalidation remains pending.
- `development` and `main` remain untouched; no merge or PR retargeting occurred.
- NEXT: rerun exact-head static quality, PHPUnit, MySQL and scanner browser acceptance.


## Universal Scanner — browser mount diagnostics — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `65e171f9bfe5f0388f9e1379a320f14bdd3bbdb5`.
- The dedicated Playwright workflow reached the real browser tests, but all three scenarios timed out while waiting for the scanner dialog. Vite startup and the isolated fixture server had succeeded.
- Added console-error, uncaught page-error, failed-request and HTTP-error capture; a failed mount now records bounded DOM/module diagnostics and uploads a screenshot instead of yielding only a generic timeout.
- The separate static-quality error `Identifier manufacturingRoutes has already been declared` was already removed in parent `65e171f9`; its exact-head revalidation is still pending.
- NEXT: rerun scanner browser QA to identify and correct the actual mount failure; then re-run all gates.


## Universal Scanner — browser provider and static-quality cleanup — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `1c459c57e3901a69ee89b9ca4df26619568ac1db`.
- Fixed the Playwright mount root cause: the scanner's shared DialogContent reads `usePage()` from Inertia. The isolated browser harness now mounts the real component through `createInertiaApp` with a minimal, non-authenticated fixture page instead of rendering it outside Inertia.
- Removed all 112 scanner test `no-floating-promises` warnings by explicitly marking Node test registration promises as intentionally unawaited (`void test(...)`): 56 unit tests, 53 integration contracts and 3 browser tests.
- Removed the duplicated second GS1 AI 90–99 block from the variable AI rule map; the first definitions remain authoritative. Replaced the prohibited-control regex with an equivalent bounded character-code scan, removed an unnecessary Code 39 slash escape, narrowed the source type alias and removed an unused test binding.
- No lint suppressions were introduced and validation behavior was not weakened.
- Prior exact-head CI: MySQL 8.4 full suite and migration rollback/reapply passed; SQLite full suite, purchase receipt, workflow regression and migration rollback/reapply passed; Composer/npm dependency security audit passed. Static quality was failing on 127 scanner-specific warnings.
- Browser run identified `usePage must be used within the Inertia component` as the reason the fixture never mounted. The new Inertia-backed harness must pass browser CI before browser acceptance is complete.
- `main` remains protected and unchanged. `development` advanced independently; no changes or integration operations were made there.
- NEXT: rerun exact-head static quality, browser HID/camera/Axe, SQLite/MySQL and dependency audit; fix any reproducible failures.


## Universal Scanner — queue accessibility and camera diagnostics — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `a6e009f3cd69145591bfc3fe99ba778df0e8cc75`.
- Fixed the two confirmed Axe violations in the scan queue: the scroll container is keyboard-focusable, and its empty state is now a valid `role=listitem` child. The queue item semantics remain unchanged.
- Kept the passing HID multi-scan scenario. Added structured camera restart diagnostics to the Playwright browser test so a failed resume reports the visible state, camera buttons, media track state/device details, page errors and failed requests.
- Latest parent browser result: HID multi-scan passed; Axe failed with `aria-required-children` (critical) and `scrollable-region-focusable` (serious) on the queue; camera resume timed out waiting for the camera stop button. These are being corrected/diagnosed without suppressing Axe or merely increasing timeouts.
- Parent `a6e009f3` security audit passed. SQLite and MySQL suites were still running at last check; MySQL migrations had succeeded. No unverified full-suite pass is claimed.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d` and is untouched. `development` advanced independently to `20c815f21965ac4f18d1ad56fd235d0ceeca7239`; it is untouched. No merge, rebase or PR retargeting.
- NEXT: inspect camera resume diagnostics and fix a reproducible cause; rerun browser, full SQLite/MySQL, static quality and security checks.


## Universal Scanner — canonical formatter handoff — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `68208d0328906844b9bb6aeb9b325d214c21e5f5`.
- Extended only the feature branch's scanner-browser workflow to run the repository-pinned Oxfmt formatter/check across the scanner core, unit/integration tests and browser fixture.
- The workflow uploads those exact formatted sources as a short-lived artifact so canonical formatting can be synchronized back to this feature branch without changing `development` or relying on a separate local formatter installation.
- Prior static quality run on parent `a6e009f3` showed `vp check --no-fmt` passed with zero warnings/errors across 418 files; only `format:check:changed` failed on four scanner files. This workflow addresses that specific formatting gate.
- Current scanner-browser run on parent `68208d03` was still running; its final Axe/camera result is pending. Security audit passed. SQLite and MySQL jobs remained in progress.
- Protected `main` and independently advancing `development` are untouched. No merge, rebase or PR retargeting.
- NEXT: fetch the formatter artifact, update the exact formatted blobs, inspect browser diagnostics, and rerun full validation.


## Universal Scanner — guarded canonical formatter synchronization — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `20ad116fcc65e2e1eece353ca9d3b8ddbd14de80`.
- The pinned Oxfmt output is now synchronized back to this feature branch by its dedicated browser workflow only when the event is a push to this exact branch. The step checks the live branch SHA equals the checked-out event SHA before committing and uses a normal non-force `git push`, so concurrent branch movement is rejected rather than overwritten.
- The step stages only the seven scanner core/test/browser fixture files previously formatted in CI. It does not run on `development`, `main`, other feature branches or pull-request events. A separate canonical source artifact remains available for audit.
- The preceding CI run on `68208d03` had passing HID and Axe browser scenarios, but the camera re-start still timed out; its failure report did not yet expose the detailed camera error. SQLite suite passed, security audit passed; MySQL was still running at last check.
- NEXT: obtain the formatter commit produced by this guarded step; capture camera restart failure diagnostics and fix the root cause; rerun exact-head static quality, browser, SQLite/MySQL and security.


## Universal Scanner — first camera-start failure instrumentation — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `9759b2ea62709daf253019a71f7df733c79abba9`.
- Latest browser logs show the camera scenario fails at its FIRST start (`scanner.browser.test.mjs` line 385), before pause/resume is reached. HID multi-scan and Axe both pass on the formatted source.
- Added first-start diagnostics for `getUserMedia` constraints/errors, acquired/stopped tracks, enumerated devices, video readiness/playback state, visible UI state, browser console and failed requests. The same diagnostics helper is used for resume.
- No behavior or timeout relaxation; next action is to use the exact browser result to patch the camera startup cause.
- `main` and `development` were not touched. No merge or PR operation.


## Universal Scanner — pre-optimize lazy ZXing dependency — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `5146b181294a7240f66f312a3e26993a7590adc1`.
- Camera startup diagnostics proved the first click triggered Vite's late optimization of `zxing-wasm/reader`; Vite reloaded while `zxing_reader.wasm` was being fetched (`ERR_ABORTED`). `getUserMedia` had not been called and the fake camera track list remained empty. This was not a permissions or camera-device failure.
- Added `optimizeDeps.include: ['zxing-wasm/reader']` so Vite pre-bundles the lazy ZXing module at server startup. Runtime behavior remains lazy: the app still does not initialize the decoder or request camera permission until the operator explicitly starts camera scanning.
- Added a frontend regression contract for optimizer inclusion and added `vite.config.ts` to scanner-browser workflow path filters so this startup dependency is tested.
- Previous exact-head browser result: HID multi-scan passed; Axe mobile/desktop checks passed; camera test failed before `getUserMedia` because the optimizer aborted the WASM request. Security audit passed. SQLite and MySQL full suites were still running.
- NEXT: rerun browser to verify Vite no longer reloads on first camera use; run full static quality, SQLite/MySQL and dependency audit; update status from exact job outputs.
- `main` and `development` remain untouched; no merge or PR operation.


## Universal Scanner — formatter-safe Vite optimization contract — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `48b9a1193f26ae0d9034ade893c025fdc008b099`.
- Simplified the new Vite dependency optimization contract to a literal `includes` assertion so it remains parser- and formatter-safe; the exact config value is still checked.
- The previous diagnostic browser run confirmed `getUserMedia` was never invoked because Vite aborted the first dynamic WASM dependency fetch during optimization.
- NEXT: rerun CI after the pre-optimization fix; confirm test contract, browser, SQLite/MySQL and security checks.


## Universal Scanner — correct Inertia reload contract — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `33cb2176d29437aab3911f813a14c618c45ab8df`.
- Removed explicit `preserveScroll` and `preserveState` from the barcode-manager close handler's `router.reload()` call. Inertia v3 reload already enables both preservation behaviors by default; the explicit fields were rejected by `ReloadOptions` and blocked TypeScript checking.
- Added a frontend regression assertion for the barcode-manager close/reload behavior. Scanner-browser workflow path filters now include `tests/Frontend/Scanner/**`, so scanner integration contract changes also rerun the browser suite.
- Previous exact-head static run on `5146b181`: lint passed (418 files, zero warnings) and frontend formatting passed; TypeScript then failed only at `operations-live-page.tsx` because `preserveScroll` is not valid for `router.reload`.
- Previous camera diagnostic proved late Vite optimization aborted `zxing_reader.wasm` before `getUserMedia`; explicit Vite pre-optimization is in parent `48b9a119`, and the unsafe regex test assertion was simplified in `33cb2176`.
- NEXT: rerun scanner browser, full SQLite/MySQL, TypeScript/static quality and security on the new exact head.


## Universal Scanner — canonical formatter coverage for operations integration — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `1b26ee8a256eb6fbb762551fc6be0fe747ac6380`.
- Exact-head `tests` run `52621346673`: full SQLite PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply succeeded. Static `vp check --no-fmt` passed (418 files, zero warnings); static quality then failed only because `resources/js/components/workspaces/operations/operations-live-page.tsx` did not match Oxfmt output. TypeScript/build steps were not reached in this run.
- Exact-head `operations-mysql` run `52621346730`: complete Laravel suite on MySQL 8.4 passed and migration rollback/reapply passed. Exact-head security audit passed. Exact-head scanner-browser run `52621346776`: all 3 HID, Axe/mobile/desktop and camera lifecycle scenarios passed.
- Expanded the scanner-browser workflow's canonical formatter step to include `operations-live-page.tsx` in source formatting and artifact upload. Added its path to push/PR triggers. The auto-format commit remains restricted to push events on `feature/lenya-universal-scanner`, validates the live branch SHA, and uses a normal non-force push.
- NEXT: let the guarded formatter commit correct the file, then rerun exact-head static quality, TypeScript, frontend contracts, build, SQLite/MySQL and security. Physical device and owner WAMP acceptance remain unverified.


## Universal Scanner — exact identifier and Inertia reload regression tests — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `c6ef40f723e95984d734b45450169d296cc83281`.
- Added a cross-driver resolver regression proving a legacy Code 128-style identifier stored with mixed case is not resolved when the scan changes letter case, while the exact string still matches. This protects the resolver's strict PHP string comparison when MySQL's collation returns a case-insensitive SQL candidate.
- Strengthened the frontend integration contract to reject reintroduction of unsupported `preserveScroll`/`preserveState` options on `router.reload`.
- Parent `c6ef40f7` is the canonical Oxfmt commit produced by the guarded feature-only scanner-browser formatter. It formatted `operations-live-page.tsx` (the sole previous static-quality failure) using repository-pinned `vp fmt`; semantic source change remains only the explicit `router.reload()` option removal from its prior implementation.
- Prior CI evidence on `1b26ee8a`: SQLite full PHPUnit/receipt/workflow regression/migration rollback pass; MySQL 8.4 full Laravel suite and migration rollback pass; browser HID/Axe/camera 3/3 pass; security audit pass. Static lint pass with 0 warnings, then formatter mismatch stopped the job before TypeScript/build.
- NEXT: verify exact HEAD Actions for SQLite/full static TypeScript/build/frontend contracts, MySQL and security; rerun scanner browser. Owner WAMP and physical camera/USB/Bluetooth device acceptance still pending.
- `development` last observed during this commit preflight: `b33a22cad5d3c3c6ba416a6effcdab132b0d9ea3` (not modified). `main`: `0339f608ea3055254128e7008210a1311838a14d` (not modified). No merge, rebase or PR merge.


## Universal Scanner — PHP style correction after exact-head CI — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; parent: `532cf21c0e8fb291f8e6fce9d7cf06c4e1311931`.
- Exact-head `tests` run `52623918545`: SQLite PHPUnit, purchase-receipt regression, workflow regression and SQLite migration rollback/reapply all succeeded. Static quality stopped only in Pint's changed-file check for `UniversalScannerServiceTest.php`, which requested removal of two extra blank lines around the new exact-case resolver test. No PHP lint or runtime failure was reported.
- Exact-head scanner-browser `52623918513`: success; dependency security audits `52623918551` and PR `52623929137`: success. MySQL full suite in run `52623918517` was still running after successful migration.
- Removed only the two Pint-reported blank lines; behavior and assertions are unchanged.
- NEXT: rerun exact-head static quality, PHPUnit/frontend/build, MySQL and security. Physical scanner devices and owner-side WAMP remain acceptance gates.


## Universal Scanner — exact-head status and progress assessment — 2026-12-29

- Branch: `feature/lenya-universal-scanner`; assessed HEAD: `0be4db9ad6c832e35489589dcf746a6f2ab50142`.
- Weighted implementation/acceptance progress: **79/100**. Breakdown: barcode core and GS1 validation 18/20; workspace-scoped resolver, registry, idempotency and security 20/20; HID/camera/session/accessibility 19/20; domain workflow adapters 16/20; automated verification 6/10; release/integration and physical acceptance 0/10. This is a weighted delivery assessment, not a claim that 79% of tests pass.
- Exact-head `tests` run `52625566167`: SQLite PHPUnit, receipt/workflow regressions and SQLite migration rollback/reapply passed; static quality passed. Frontend contract suite failed: **814/847 pass, 33 fail**, and frontend build was skipped because the contract step failed. Of the 33 failures, 30 are scanner tests/contracts (including unresolved test bindings and behavioral mismatches), two are branch-transfer page localization/touch-target regressions, and one is an unrelated contextual-help expectation.
- Exact-head `operations-mysql` run `52625566267`: complete MySQL 8.4 suite and migration lifecycle passed.
- Exact-head `security-audit` runs `52625566145` and `52625574214`: success.
- Last green scanner browser run `52623918513` on parent `532cf21c`: all 3 scenarios passed (HID multi-scan, WCAG/mobile layout, camera pause/resume and track cleanup). HEAD `0be4db9a` only removes two Pint whitespace issues from the PHP test file; the browser-tested runtime sources are unchanged since that successful browser run. Re-run browser if any runtime UI/core source changes.
- Current blockers: fix scanner frontend contracts and the two branch-transfer integration regressions; then require frontend build and rerun browser after relevant changes. Device-level USB/Bluetooth and real camera checks plus owner-side WAMP acceptance are not recorded.
- Branch comparison to current `development` `1bdb40f769169109ce6d9c141a4af888b702b05b`: **454 ahead / 315 behind**, diverged from merge base `750458485f80ac9a5798574208905e6bccbc0843`. PR #181 remains open against `main`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; neither `main` nor `development` was changed. No rebase, merge or PR retarget/merge.
- NEXT: fix actual scanner frontend failures (do not weaken assertions), resolve transfer-page locale/touch-target regression, get all 847 frontend contracts green, run frontend build and final browser/device/WAMP acceptance; reconcile branch divergence only under the repository's merge/rebase permissions.


## Latest reference refresh after concurrent development advance — 2026-12-29

- Scanner branch before this documentation-only refresh: `e215f54adb08ca31f4c657e1a64bc5af1885bf3c`.
- Latest observed `development`: `dfae0e447e4f1d3a1a1491c4326a34b340f0a651`; latest observed protected `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Latest comparison to `development`: `455 ahead / 322 behind`, merge base `750458485f80ac9a5798574208905e6bccbc0843`. `development` advanced independently during status reporting; no changes were made to it.
- Weighted scanner implementation/acceptance progress remains **79/100**. Current blocking evidence remains: 814/847 frontend contracts pass and 33 fail; frontend build skipped; MySQL/security pass; browser 3/3 pass on the prior runtime-equivalent commit; physical/WAMP and integration reconciliation remain outstanding.

## Universal Scanner — fixed-asset scanning, GS1 identity safety and exact-head CI — 2026-12-29

- Active branch: `feature/lenya-universal-scanner`; implementation HEAD before this checkpoint: `d76a32d8db01b67e6094e6b9dd6a34aa08d4b524`.
- Fixed-asset scan now rejects multi-item queues before applying anything to the single-asset form; it never silently chooses the first scan. The integration contract also verifies that scanning remains a read-only form/search operation (no direct router mutation).
- Fixed-asset GS1 registration uses only the explicit identity AIs 8004 (GIAI), 8003 (GRAI), and 8002 (mobile equipment). Multiple identity candidates are rejected rather than guessed. The resolver is tenant/workspace/branch scoped and returns an ambiguous status for multiple exact matches.
- Fixed-asset serial lookup now filters database candidates using exact PHP string equality after indexed lookup, protecting MySQL installations with case-insensitive collations. The old query limit was removed so case variants cannot hide the exact row; feature coverage includes duplicate serial ambiguity, conflicting GS1 identity AIs, and the MySQL case-variant regression.
- Canonical formatter workflow now includes `resources/js/pages/workspaces/fixed-assets/index.tsx` in push/PR path filters and formatter/commit/artifact coverage. Pint-only changes were applied to `WorkspaceFixedAssetController.php` and `FixedAssetRegisterTest.php` after CI reported the exact expected diffs.
- Other completed scanner continuation work on this branch includes GS1 source-order/FNC1 preservation and private-AI redaction, DataBar GTIN-14 handling, exact decimal quantity/ITIP test fixtures, five-locale branch-transfer scan UI strings, and frontend integration contract alignment.
- Files changed in the latest scanner/fixed-asset continuation: `resources/js/pages/workspaces/fixed-assets/index.tsx`, `app/Http/Controllers/Workspaces/WorkspaceFixedAssetController.php`, `tests/Feature/Financial/FixedAssetRegisterTest.php`, `tests/Frontend/Scanner/universal-scanner-integration.test.mjs`, `.github/workflows/scanner-browser.yml`, plus earlier branch continuation files `resources/js/lib/universal-scanner-core.mjs`, `app/Services/Operations/BarcodeValue.php`, `tests/Frontend/Scanner/universal-scanner.test.mjs`, `resources/js/pages/workspaces/branches/transfers/index.tsx`, `resources/js/lib/locale.ts`, and related localization/spotlight tests.
- Exact-head CI for `d76a32d8db01b67e6094e6b9dd6a34aa08d4b524`: security audit run `52641048759` completed successfully (Composer and npm). Tests run `52641041963` is still in the SQLite PHPUnit phase; MySQL 8.4 run `52641042042` passed migrations and is in the complete Laravel suite. The latest scanner-browser run `52639743017` on parent `fb05edf0d1e1ce2991cc92e36fa4bed3caff85ea` completed successfully (HID multi-scan/pause-resume, camera lifecycle, responsive/Axe). On `fb05edf`, full SQLite PHPUnit, receipt/workflow regressions and SQLite migration rollback/reapply passed, but Static Quality failed only on Pint formatting in the two fixed-asset PHP files; those exact style changes are now committed as `d76a32d`. Frontend contracts, OpenAPI and build were skipped on that failed parent job; they still require the new exact-head run.
- Branch graph at checkpoint time: `development` = `84828bf3d65c6ddccf460348e4c6fddbaa7ec4ba`; protected `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged); feature = `d76a32d8db01b67e6094e6b9dd6a34aa08d4b524`. GitHub comparison from merge base `750458485f80ac9a5798574208905e6bccbc0843`: **486 ahead / 381 behind**, with **51 overlapping changed paths**. This branch is not yet development-integration-ready; reconciling the divergent histories and overlapping files requires explicit authorization. No merge, rebase or history rewrite was performed.
- PR #181 remains open, unmerged, and still targets `main`; no retarget or merge was performed. No changes were made to `development` or `main`.
- Remaining acceptance gaps: exact-head Full Tests frontend contracts/OpenAPI/TypeScript/build; final MySQL 8.4 full suite and migration rollback/reapply; physical USB/Bluetooth and real camera device checks; local WAMP, mobile/screen-reader manual acceptance. Branch-transfer UI deliberately rejects supplemental GS1 scans instead of dropping metadata; backend immutable branch-transfer genealogy already mirrors FEFO allocations, but selecting a specific scanned lot/serial for a transfer draft remains a separate unimplemented UI/API workflow.
- NEXT: inspect exact-head SQLite quality/frontend/build and MySQL completion; fix only evidence-backed failures. Then update checkpoints from final CI results. Do not merge/rebase/retarget PR #181 or alter `development`/`main` without explicit permission.


## Universal Scanner — stale traceability selection and exact-head verification — 2026-12-30

- Branch: `feature/lenya-universal-scanner`; exact code/test HEAD: `59c7faa740a77eb4a9a7ed3161b70567349fd153`.
- Branch-transfer GS1 path was re-reviewed end-to-end. Draft creation re-parses the raw GS1 code, validates the product GTIN and tenant/workspace/source-warehouse scope, and persists the exact immutable traceability unit IDs and quantities. Shipment recomputes available traceability units from the source warehouse and validates the stored selections again under the inventory transaction. A lot moved after drafting is rejected even when another lot of the same product remains in the source warehouse; the failed shipment rolls back stock movements, quantity changes and its transit-warehouse creation. Receipt copies each item's own shipped allocations from its transit movement rather than re-running FEFO across other items.
- Added feature coverage in `tests/Feature/Workspaces/BranchOperationTransferTest.php`: (a) a selected lot consumed by a posted sale after draft creation cannot be shipped; (b) two drafts selecting the same lot cannot both ship after the first transfer consumes it, even when a different lot remains; the stale dispatch must leave no movement, positive destination balance or transit warehouse. The fixtures use current UTC-derived GS1 expiry dates. Existing cross-warehouse negative coverage proves a lot present only in another source-branch warehouse is rejected without consuming ordinary stock or creating a transfer.
- Latest exact-code CI (code/test HEAD `59c7faa740a77eb4a9a7ed3161b70567349fd153`; current feature tip `b1b4ee759199360789680aebec94be753e312c48` adds only checkpoint documentation): `tests` run `52649798287` completed bootstrap and is executing the full SQLite PHPUnit suite; purchase-receipt/workflow regressions, SQLite migration rollback/reapply, frontend install, Wayfinder, static quality, OpenAPI lint, frontend contracts and build remain pending. No failed step was reported at last inspection. `operations-mysql` run `52649798476` passed MySQL 8.4 migrations and is executing the complete Laravel suite; migration rollback/reapply is pending. Composer/npm security audits for push run `52649798298` and PR run `52649803426` succeeded. Scanner-browser run `52648406829` passed 3/3 HID multi-scan, responsive/Axe and camera lifecycle scenarios on runtime commit `3c2e594cbc3c1c98bfb7be2dc93cb1c6287fc1fa`; no scanner runtime files changed after that browser pass. Do not mark the full test gate green until exact-code SQLite/frontend/build and MySQL workflows complete.
- Latest branch graph at this checkpoint: `development` = `befe78ff5619bff27cbf46f0125ffab8461e9141`; protected `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged); scanner code/test HEAD = `59c7faa740a77eb4a9a7ed3161b70567349fd153`; current feature tip includes documentation-only commits through `b1b4ee759199360789680aebec94be753e312c48`. Comparison from merge base `750458485f80ac9a5798574208905e6bccbc0843`: **514 ahead / 399 behind**. Eight paths have changes on both sides: `composer.lock`, `docs/DEVELOPMENT_CHECKPOINT.md`, `package.json`, `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `resources/js/pages/workspaces/branches/transfers/index.tsx`, `resources/js/pages/workspaces/manufacturing/order.tsx`, and `tests/Frontend/DesignSystem/contextual-help.test.mjs`. This remains a real history divergence and requires deliberate reconciliation before development integration.
- PR #181 remains open, unmerged, and targeted at `main`; it was not retargeted or merged. No change was made to `development` or `main`; no merge, rebase or history rewrite was performed.
- Manual acceptance remains unverified: physical USB/Bluetooth scanners, real camera devices, local WAMP, and mobile/screen-reader checks.
- NEXT: complete exact-head SQLite/frontend/OpenAPI/TypeScript/build checks and MySQL 8.4 full-suite plus migration rollback/reapply; fix only failures reproduced by CI. Then refresh both checkpoints. Development integration remains blocked by the 399-commit divergence and overlapping paths until reconciliation is explicitly authorized.



## Universal Scanner — final graph and CI refresh — 2026-12-30

- Exact application/test commit under full CI: `59c7faa740a77eb4a9a7ed3161b70567349fd153`. The current branch tip before this documentation-only refresh was `73d514461c22dedabcf0ca9ee29e4a11c52a198f`; later commits in this section only update checkpoint documents.
- At this graph preflight, `development` = `befe78ff5619bff27cbf46f0125ffab8461e9141`, protected `main` = `0339f608ea3055254128e7008210a1311838a14d`, and the feature was **516 ahead / 399 behind** from merge base `750458485f80ac9a5798574208905e6bccbc0843`. The eight paths touched on both sides are listed in the preceding section. No merge, rebase or history rewrite was performed.
- Exact-code Tests run `52649798287`: bootstrap/preparation passed and the full SQLite PHPUnit suite was still in progress at the last poll; no failing step was reported. MySQL run `52649798476`: MySQL 8.4 migrations passed and the complete Laravel suite was still in progress; migration rollback/reapply remained pending. Security audits for push and PR passed. Scanner-browser `52648406829` passed 3/3 scenarios on unchanged runtime code.
- PR #181 remains open, unmerged and targeted at `main`. Neither `development` nor `main` was changed. Do not treat this feature branch as ready for development integration while its history is 399 commits behind and the eight overlapping paths remain unreconciled.
- Manual acceptance still outstanding: physical USB/Bluetooth devices, a real camera, local WAMP, and mobile/screen-reader review.
- NEXT: inspect exact-code SQLite/frontend/build and MySQL completion; fix only CI-reproduced failures. Development integration requires an explicitly authorized history reconciliation; do not merge or rebase without that authorization.

