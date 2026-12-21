# Spad capability map — source-to-Lenya review

**Review date:** 2026-12-21  
**Repository branch:** `feature/lenya-industry-pack-platform`  
**Method:** compare current public Spad product pages with the inspected Lenya routes, services, models, migrations, tests and product-policy docs.  
**Important:** this is a feature-coverage map, not a claim of product parity, a reverse-engineered specification, or proof that every marketed capability is available in every Spad bundle.

## Evidence and interpretation rules

1. Spad lists separately selectable systems. Its public menu distinguishes accounting, receipts/payments (treasury), payroll, quantity inventory, quantity+value inventory, trade, fixed assets, quantity procurement, quantity+value procurement, quantity production, quantity+value production and the taxpayer system.
2. Product-page marketing text establishes that a capability is advertised; it does not prove its exact configuration, legal calculation rule, API, subscription eligibility or availability in every bundle.
3. Existing Lenya functionality is only marked as covered where a real route/service/data model or test was found. A chart-of-accounts nominal account is not a fixed-asset register; a purchase order is not a complete organization-wide procurement workflow.
4. Lenya's adopted costing policy is moving weighted-average cost per Tenant + Workspace + Warehouse + Product. Spad's valued-inventory page lists FIFO, LIFO, average and specific identification/expiry-based valuation. Do not replace Lenya's current accounting policy or invent cross-method conversion; decide compatibility and any migration policy explicitly.
5. The public review found no documented public Spad API contract on these product pages. Do not claim a live connector until provider authentication, API scope, data mapping, retries, idempotency, privacy and reconciliation are specified and tested.

## System-by-system comparison

| Spad system | Publicly advertised scope | Lenya implementation evidence | Coverage judgement | Main gap / next action |
|---|---|---|---|---|
| Accounting | Standard charts for company types; account hierarchy and analytical detail; multi-level cost centres; document types; multi-currency journal lines; merge/reverse/closing and financial statements | `routes/web.php` ledger/account/category/cost-centre routes; `WorkspaceLedgerController`; `ChartOfAccounts`; `PostFinancialJournalEntry`; `BuildFinancialReport`; finance feature tests | **Existing, substantial but incomplete** | Compare analytical sub-ledger depth, account templates by organization type, journal numbering/references, document types, period closing, consolidation, currency rounding and report variants. Preserve balanced-journal and immutable source rules. |
| Receipts/payments (treasury) | Cash/bank/petty cash, cashiers, cheque books and incoming/outgoing cheque events; guarantees/promissory instruments; facilities/loans and instalments; payment queues; bank reconciliation from spreadsheets; POS links | `routes/advanced-finance.php`; `WorkspaceChequeController`; `ChequeManagementService`; `FinancialDocumentService`; bank reconciliation UI; `tests/Feature/Financial/BankReconciliationTest.php` | **Existing, substantial but incomplete** | Cheque workflow, ageing, calendar, reminders, settlement allocations and CSV bank import/match are implemented. Verify full petty-cash controls, credit/facility lifecycle, multi-stage approval, bulk payment workflow and real POS/bank providers. Do not label those integrations live without provider evidence. |
| Payroll | Seniority basis, grouped benefits/deductions, leave balances, annual bonus/severance, advances/loans, employment and insurance job categories, tax, time devices, payroll statements and accounting export | `routes/payroll.php`; payroll run/correction/time-entry controllers and services; `PostPayrollRunToLedger`; payroll migrations/tests | **Existing, substantial but source-rule comparison incomplete** | Map each advertised allowance/deduction, leave accrual, insurance classification and tax calculation to versioned rule sets and the current jurisdictional policy. Verify device integrations; no live biometric connector is claimed. |
| Inventory — quantity | Official product page advertises item classes, serial identity, computed and three-unit conversion, 25 standard warehouse operation types, stock requests converted to receipts/issues, Excel warehouse/count imports, warehouse selection per document line, barcode scanning, issue from a selected receipt, inter-warehouse receipt approval, warehouse-keeper scopes, configurable blind count rounds, automatic stocktake receipts/issues and quantity/value/document-linked kardex. | `routes/operations.php`; shared Operations service; staged blind stocktake sessions/counts/events; branch-scoped traceability and movement exports; `docs/product/operations/inventory-purchasing.md` | **Staged count, reservation and traceability foundations implemented; full parity incomplete** | Lenya preserves immediate stocktake and adds bounded 1–3-round blind sessions, 5,000-SKU snapshots, manager-approved reconciliation, drift protection, CSV/XLSX preview-confirm import, variance reason, barcode/SKU snapshots, lot/serial identities and branch-scoped export. Source parity gaps still include warehouse-operation catalog/approval equivalence and all product-level assignments; exact-head tests/browser acceptance remain pending. |
| Inventory — quantity + value | Official page advertises quantity inventory plus FIFO, LIFO, average and specific-identification/expiry valuation options, serial tracking and multi-unit product handling. | Same inventory foundation plus `docs/product/manufacturing/costing-policy.md`, `ManufacturingCostingLedgerService` | **Existing valuation, intentionally narrower** | Lenya keeps moving weighted-average cost with immutable cost snapshots, WIP and ledger postings. The advertised methods are not a basis to switch valuation or recost history; alternate methods require an explicit versioned accounting policy and migration plan. |
| Trade / purchasing and sales | Official Trade page lists purchase/sale/consignment and return documents, configurable entry/exit forms, temporary invoices, quote/order conversion to invoices, barcode/serial, scale/POS-device links, invoice factors and conditional production-on-order. | `routes/operations.php`; `routes/store-catalog.php`; `SharedOperationsController`; purchase/sales order, receipt/return and inventory services; business-finance purchase-payment routes | **Existing, incomplete** | Compare quote-to-order, consignment settlement, channel/region/agent commission, variable invoice factor semantics, device protocols and supplier/customer reconciliation. Device links are marketing claims, not APIs; no live integration is claimed. Existing trade operations do not prove full Spad-suite parity. |
| Fixed assets | Official page lists hierarchical asset classes/locations, serial/model/plate identity, tangible/intangible and movable/immovable types, audit/maintenance, insurance, auto plate numbering, individual/group daily depreciation, transfer/stocktake documents and early disposal. | Workspace-scoped V1 register supports identity/acquisition facts, category, branch/custodian/location, transfers, lifecycle transitions, branch-scoped physical stocktake and private CSV; no depreciation or journal policy is enabled. | **V1 register and physical stocktake implemented; accounting lifecycle incomplete** | Vendor marketing does not specify statutory or tax-book calculation, method change, impairment, disposal gain/loss or journal semantics. Keep depreciation, insurance accounting, revaluation, tax book and posting gated until approved policy. Exact-head final CI and owner WAMP/browser acceptance remain outstanding. |
| Organizational procurement — quantity | Official product page describes request-to-delivery organizational buying, unit-level request/status workflow, supplier and budget controls, stock threshold/blocked quantity, request conversion to receipts/issues and reporting; it explicitly requires the Quantity Inventory product as a prerequisite. | Lenya V1 implements requisitions, ordered approvals, branch scope, refreshed stock snapshots, quote scoring, budget holds, atomic PO conversion, partial receipts, receipt QA/follow-up and payable reconciliation; request/inspection exports are present. | **V1 workflow and receipt QA implemented; source-kit parity incomplete** | Model the inventory prerequisite only as product entitlement evidence, not a new second inventory engine. Remaining gaps: multi-request consolidation, explicit pre-receipt delivery acceptance, shortage/backorder handling, category/cost-centre crosswalk and approved thresholds/quorum. Inventory, payable and ledger services remain authoritative. |
| Organizational procurement — quantity + value | Official product page describes procurement plus value/budget/supplier transparency and also states that Quantity Inventory is a required product prerequisite. | Same-currency quote evaluation, award reason, transactional PO handoff, partial receipts, post-receipt QA and post-ledger-payable reconciliation with variance and continued budget-capacity consumption are implemented. | **V1 financial commitment and receipt-inspection controls implemented; advanced policy controls incomplete** | Do not infer a standalone warehouse engine or universal approval threshold. Multi-request consolidation, category/cost-centre crosswalk, monetary thresholds and voting quorum remain policy-driven; reconciliation creates no duplicate journal, stock movement or payment. |
| Production — quantity | Official page lists BOM/formula and breakdown formulas, material-shortage visibility, stock-based quantity estimates, raw-material issue, finished-goods receipt and unique production operation references. | `routes/manufacturing.php`; BOM, work centres, production orders, material reserve/consume, outputs and workflow transitions in `ManufacturingService` | **Existing, substantial but source parity review remains** | Compare formula versioning, substitutions, staged/partial output, scrap/by-products, capacity and unique operation reconciliation. The page does not disclose the full state graph or quality rules. |
| Production — quantity + value | Official page describes formula/breakdown production and inventory coordination, with material-consumption cost visibility at production time. | `ManufacturingCostingLedgerService`; moving weighted-average inventory; WIP ledger; source-aware material/output entries and reversals; manufacturing costing policy | **Existing, substantial under Lenya's chosen valuation policy** | Detailed vendor treatment of overhead, labour, scrap, WIP, partial output and variance remains unpublished. Preserve Lenya's explicit WAC/costing policy; do not infer a vendor valuation default or alter historical costs. |
| Taxpayer system | Direct transmission of electronic invoices (sales, correction, cancellation and return) and status/repair/resend claims on the public page | Tax invoice profile, fiscal memory, credential approval, provider schema approval, outbox, dispatch attempts, retries and reconciliation code under `routes/advanced-finance.php` | **Compliance workflow foundation; live provider integration not confirmed** | Confirm an authorized production provider, schema/version approval, credentials and scopes, exact payload contract, signature/receipt handling, error remediation and real end-to-end acceptance. Do not report a live Taxpayer Authority connection until verified. |

## Direct implementation references

### Accounting and treasury
- `routes/web.php`: workspace ledger, financial account, categories and cost-centre entry points.
- `routes/advanced-finance.php`: cheques, cheque books, settlements, bank reconciliation, bank CSV import, matching, allocations and ignored-row restore.
- `app/Services/Financial/ChartOfAccounts.php`
- `app/Services/Financial/PostFinancialJournalEntry.php`
- `app/Services/Financial/ChequeManagementService.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `tests/Feature/Financial/BankReconciliationTest.php`

### Inventory, trade and production
- `routes/operations.php`, `routes/store-catalog.php`, `routes/manufacturing.php`
- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Manufacturing/ManufacturingCostingLedgerService.php`
- `docs/product/operations/inventory-purchasing.md`
- `docs/product/manufacturing/costing-policy.md`

### Payroll and taxpayer workflow
- `routes/payroll.php`, `routes/advanced-finance.php`
- `app/Services/Payroll/PostPayrollRunToLedger.php`
- Tax profile/fiscal memory/outbox lifecycle controllers, jobs, services and feature tests under `app/Http/Controllers/Workspaces`, `app/Services/Tax`, `app/Jobs/Tax`, and `tests/Feature/Tax`.

## Official product-page refresh — 2026-12-21

The source-to-Lenya comparison was refreshed against the manufacturer-owned product pages on 2026-12-21. The detailed source list and product prerequisites are recorded in [HOLoo-SOURCE-CATALOG.md](HOLoo-SOURCE-CATALOG.md). The pages substantiate advertised features only; they do not constitute versioned manuals, bundle entitlements, APIs or legally approved accounting policies.

- Quantity inventory advertises warehouse-specific permissions, 25 standard operation types, requests converted to receipts/issues, Excel import, warehouse selection per document line, barcode, issue from selected receipts, inter-warehouse approval, assigned warehouse keeper scopes, blind stocktake rounds, automatic stocktake documents and kardex.
- Quantity+value inventory advertises FIFO, LIFO, average and specific-identification/expiry methods. Lenya's moving weighted-average policy remains authoritative and unchanged.
- Trade advertises purchase/sale/consignment/return documents, temporary invoices, quote/order conversion to invoice, configurable entry/exit forms, barcode/serial, scale/POS-device links, invoice factors and conditional production-on-order. No device protocol or public API was verified.
- Fixed assets advertises hierarchy, identity/plate, locations, audit/maintenance, insurance, daily individual/group depreciation, transfer/stocktake documents and early disposal. Lenya's depreciation, tax-book, impairment and journal behavior remains policy-gated.
- Both quantity and quantity+value organizational procurement product pages explicitly list quantity inventory as a prerequisite. Lenya should preserve the owner engine boundary and must not clone the inventory subsystem into Procurement.
- Quantity production advertises BOM/formula, breakdown formula, material-shortage visibility, stock-based estimates, automated material issue/finished-goods receipt and a unique operation reference. Quantity+value production advertises consumed-material cost visibility; WIP/overhead/labour policy remains unresolved.
- Commerce, Services and Manufacturing bundle pages show different system compositions. A bundle card does not prove all optional kits, manuals or all software levels are enabled.

The SPAD Help portal exposes an introductory SPAD guide and generic text/video guides, but no complete versioned manual for all twelve systems was extracted in this review. APEX Help category access was unavailable in this browser pass. Exact level-to-kit eligibility, approval matrices, detailed formulas and external API schemas therefore remain open.

## Recommended implementation order

1. **Fixed assets**: V1 register, branch-scoped physical stocktake, private CSV export and evidence-only discrepancy closeout are implemented. The remaining gap is policy-dependent parity: insurance, depreciation, impairment/revaluation and controlled journal bridge; physical count findings never change carrying value; see [FIXED-ASSET-DOMAIN-SPEC.md](FIXED-ASSET-DOMAIN-SPEC.md).
2. **Organizational procurement**: the V1 requisition/approval/quote/commitment/PO/receipt/inspection/payable-reconciliation flow is implemented. Historical backend acceptance on `ce79ce7` does not validate current HEAD. Owner WAMP/browser review remains outstanding; multi-request consolidation, pre-receipt acceptance, thresholds/quorum and category/cost-centre crosswalk remain future gaps; see [PROCUREMENT-DOMAIN-SPEC.md](PROCUREMENT-DOMAIN-SPEC.md).
3. **Inventory traceability and method gap**: compare serial, lots, expiry and flexible units. Handle valuation-method divergence as a policy decision; keep existing WAC history intact.
4. **Treasury coverage**: verify cash drawer/petty cash, lending facilities and approval queues; strengthen only where tests show a real gap.
5. **Payroll and taxpayer integrations**: compare statutory rules and external provider contracts. Treat biometric and tax authority endpoints as external integrations, never UI placeholders.
6. **Cross-domain traceability**: for every enabled pack, map route, permission, role, workflow transition, stock movement, ledger journal, reversal and report to tests.

## Official Spad sources

The vendor's public system menu and product pages were refreshed on 2026-12-19. Product pages are source evidence for advertised features, not a complete implementation spec or a guarantee of inclusion in every package:

- [Spad system catalogue](https://spad.ir/) — separately lists accounting, receipts/payments, payroll, quantity inventory, quantity+value inventory, trade, fixed assets, quantity procurement, quantity+value procurement, quantity production, quantity+value production and taxpayer systems.
- [Accounting](https://spad.ir/product/نرم-افزار-حسابداری/)
- [Receipts and payments / treasury](https://spad.ir/product/نرم-افزار-دریافت-و-پرداخت-خزانه-داری/)
- [Payroll](https://spad.ir/product/نرم-افزار-حقوق-و-دستمزد/)
- [Quantity inventory](https://spad.ir/product/نرم-افزار-انبار-تعدادی/)
- [Quantity + value inventory](https://spad.ir/product/نرم-افزار-انبار-ریالی/)
- [Trade](https://spad.ir/product/bazargani-spad/)
- [Fixed assets](https://spad.ir/product/نرم-افزار-دارایی-ثابت-اموال/)
- [Quantity procurement](https://spad.ir/product/نرم-افزار-تدارکات-سازمانی-تعدادی/)
- [Quantity + value procurement](https://spad.ir/product/تدارکات-سازمانی-ریالی/)
- [Quantity production](https://spad.ir/product/نرم-افزار-تولید-تعدادی/)
- [Quantity + value production](https://spad.ir/product/نرم-افزار-تولید-ریالی/)
- [Taxpayer system](https://spad.ir/product/سامانه-مودیان/)

## Remaining source limitations

- The vendor's public pages are marketing/product descriptions, not a complete manual for each system.
- Commercial bundle prerequisites and eligibility need to be recorded per product/order-level before feature parity is claimed.
- Detailed accounting formulae, approval matrices, API contracts, payroll rule tables and asset depreciation schedules remain to be obtained from manuals or a confirmed product demonstration.
- The Help portal's guide categories were visible, but a full system-by-system manual extraction is still pending.


## Inventory stocktake depth — refreshed official-source comparison (2026-12-20)

### What the vendor publicly advertises

The official [quantity inventory](https://spad.ir/product/نرم-افزار-انبار-تعدادی/) and [quantity + value inventory](https://spad.ir/product/نرم-افزار-انبار-ریالی/) pages both describe a broad warehouse workflow. Their published feature lists include warehouse-specific permissions/report visibility, warehouse-line selection, barcode entry, stock requests converted to receipts/issues, inter-warehouse receipt approval, configurable stocktake count rounds, hiding earlier count numbers during the active round, Excel stocktake import and automatic stocktake receipts/issues.

The quantity + value page additionally states selectable inventory valuation methods (FIFO, LIFO, average and specific identification/expiry-related valuation). These are separate Spad product pages; public marketing text does not establish exact bundle eligibility, legal valuation details or APIs.

### Lenya implementation boundary

| Capability | Lenya status on this branch | Qualification |
|---|---|---|
| Keep the existing quick stocktake | Implemented and preserved | The legacy single-pass endpoint still accepts a bounded set of unique lines and immediately records differences through inventory movements. |
| Separate multi-round session | Implemented | A warehouse-scoped session snapshots the active inventory-tracked product catalogue, up to 5,000 items. The operator chooses one, two or three rounds. |
| Blind count | Implemented | During counting, system balances and previous round values are not returned in the read model. Counts are stored as immutable rows, one count per item/round. |
| Manager review | Implemented | After all rounds close, authorized managers see the start snapshot and each round, then approve a final quantity and explanatory note per item. |
| Delayed adjustment | Implemented | No stock movement is posted during counting or review. Reconciliation requires every item to be approved. |
| Atomic final adjustment | Implemented | All differences are applied through the existing stock movement service inside one transaction. Reserved-stock floors and existing valuation policy remain authoritative. |
| Snapshot drift protection | Implemented | Reconciliation rejects if a balance row is absent or either quantity or last-updated timestamp differs from the start snapshot. The safe recovery is to cancel and start a fresh count. |
| Retry and history integrity | Implemented | Count requests are idempotent; count rows and session events are append-only and protected by database triggers on SQLite/MySQL. |
| CSV/XLSX count import | Implemented | Upload produces a read-only preview; explicit confirmation revalidates the session, round, product/SKU/unit snapshots and current authorization before any count is written. |
| Configurable count basis | Implemented | Session creation supports `all_tracked` and `non_zero_stock`; count rounds remain bounded to 1–3. |
| Variance threshold | Implemented | An optional session threshold requires a manager-provided reason when exceeded; it does not silently change the final approved quantity. |
| Barcode-led staged count UI | Implemented | Keyboard-wedge input resolves an exact session barcode snapshot, then falls back to exact SKU. Barcode snapshots are captured at session opening; camera scanning is not claimed. |
| Valuation-method parity | Not implemented | Lenya retains its selected moving weighted-average policy; FIFO/LIFO/specific identification must not be added without an approved costing policy. |

The staged workflow covers spreadsheet-assisted entry, configurable scope, variance review and barcode/SKU lookup while preserving blind counting and atomic finalization. It is not full Spad parity: general serial/lot/expiry traceability and alternative valuation methods remain separate gaps.
