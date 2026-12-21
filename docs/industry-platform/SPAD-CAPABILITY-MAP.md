# Spad capability map — source-to-Lenya review

**Review date:** 2026-12-20  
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
| Inventory — quantity | Item groups/classes, serial numbers, units, barcodes, stock requests/receipts/issues, inter-warehouse approvals, configurable blind stocktake rounds and inventory kardex | `routes/operations.php`; shared Operations service; staged stocktake sessions/counts/events; `docs/product/operations/inventory-purchasing.md` | **Staged count workflow implemented; full parity incomplete** | Lenya preserves the original immediate 1–100-line stocktake and adds a separate 1–3-round blind session (up to 5,000 active inventory-tracked SKUs per warehouse), immutable per-round counts, manager-approved final quantities and one-transaction reconciliation after snapshot drift checks. The staged flow also supports CSV/XLSX preview-confirm import, `all_tracked` / `non_zero_stock` scope, optional variance thresholds with a manager reason, and exact barcode/SKU scan against barcode snapshots taken at session opening. Remaining gaps: general serial/lot/expiry traceability and some warehouse-specific assignment/report controls. Camera scanning is not claimed. |
| Inventory — quantity + value | Quantity plus valuation; public page advertises FIFO, LIFO, moving average and specific identification/expiry costing | Same inventory foundation plus `docs/product/manufacturing/costing-policy.md`, `ManufacturingCostingLedgerService` | **Existing valuation, intentionally narrower** | Lenya has a defined moving weighted-average policy, immutable cost snapshots, WIP and ledger postings. Spad advertises several methods. Decide whether alternative methods are a product requirement and design a versioned valuation method before any code; do not silently change historical stock costs. |
| Trade / purchasing and sales | Quotes/orders/invoices, purchase and sale variants, discounts/taxes, commissions by channel/region/agent, consignment, sales teams, returns and trade reports | `routes/operations.php`; `routes/store-catalog.php`; `SharedOperationsController`; purchase/sales order and receipt/return services; business-finance purchase-payment routes | **Existing, incomplete** | Compare quote-to-order, channel pricing, consignment, tier/region commissions, sales teams, export/import invoice types and supplier settlement. Existing purchase orders and sales operations do not prove complete trade-suite parity. |
| Fixed assets | Asset register and hierarchy, identification plates, locations and custodians, service/audit history, insurance, transfers/disposals, depreciation methods and period reports | Workspace-scoped V1 register supports asset identity/acquisition, category, branch/custodian/location, transfers, lifecycle transitions and a separate branch-scoped physical stocktake with CSV export and evidence-only discrepancy closeout. Depreciation, insurance, impairment/revaluation and journal posting remain policy-gated; physical count evidence does not update carrying value or post journals. | **V1 register and physical stocktake implemented; accounting lifecycle incomplete** | Historical test evidence exists for predecessor commit `ce79ce7` only and does not validate current feature HEAD. Exact-head final CI and owner WAMP/RTL/keyboard/browser acceptance remain outstanding. Add accounting features only after approved policies. |
| Organizational procurement — quantity | Requests from units, request/approval/return-to-request flow, stock check, purchase requisition when unavailable, supplier comparison, issue/receipt and delivery tracking; depends on quantity inventory | V1 requisitions, stale-revision protection, ordered role approvals, branch scope, advisory stock snapshots, supplier quote evaluation, budget holds/releases, atomic PO conversion and multi-receipt receiving are implemented. A post-receipt inspection supports accepted, accepted-with-discrepancy and rejected-for-follow-up outcomes with immutable supplier-resolution evidence. | **V1 workflow and post-receipt inspection implemented; full Spad parity incomplete** | Remaining: multi-request consolidation, explicit pre-receipt delivery acceptance, shortage/backorder handling across orders, category/cost-centre crosswalk and owner browser/WAMP acceptance. Existing inventory, returns, payable and ledger services remain authoritative. |
| Organizational procurement — quantity + value | Procurement lifecycle plus financial controls/cost transparency; public page indicates dependency on quantity procurement/inventory system | Same-currency quote comparison, separate price/quality/delivery scores, award reason, transactional PO handoff, multiple partial receipts, post-receipt inspection/follow-up and post-ledger-posting payable reconciliation are implemented; actual payable variance is recorded and remains in budget consumption. | **V1 financial commitment and receipt-inspection controls implemented; advanced policy controls incomplete** | Multi-request PO consolidation, category/cost-centre crosswalk, monetary thresholds and vote quorum remain future policy-driven capabilities. Reconciliation creates no duplicate journal, stock movement or payment. |
| Production — quantity | Formula/BOM, material shortage visibility, production estimates, raw-material issue and finished-output receipt | `routes/manufacturing.php`; BOM, work centres, production orders, material reserve/consume, outputs and workflow transitions in `ManufacturingService` | **Existing, substantial but still requires parity review** | Compare formula edit/version rules, substitute materials, batch traceability, by-products, scrap, capacity and production history. |
| Production — quantity + value | Quantity production plus cost at issue/output and inventory integration | `ManufacturingCostingLedgerService`; moving weighted-average inventory; WIP ledger; source-aware material/output entries and reversals; manufacturing costing policy | **Existing, substantial under Lenya's chosen valuation policy** | Spad page advertises inventory valuation options that differ from Lenya's selected WAC policy. Compare actual cost allocations, overhead/labour capitalization, partial output, residual WIP, variance, scrap and FX. Do not copy advertised defaults blindly. |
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
