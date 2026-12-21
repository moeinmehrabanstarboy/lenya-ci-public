# Feature Gap Matrix

This is the initial gap matrix. “Existing” means source files/routes/tests were identified, not that every feature requested by the mission has been accepted or fully tested.

| Business family / capability | Holoo evidence | Lenya baseline | Initial status | Next validation |
|---|---|---|---|---|
| Retail / store | General store and occupational categories; product kits | Store catalogue, purchase, sales, POS and inventory | Existing, incomplete | Map each supported kit to the current operation/ledger and acceptance test. |
| Trading company | Official trading suite: accounting, treasury, trade, inventory, payroll, fixed assets, remote work | Business finance, operations, inventory, payroll, branches | Existing, incomplete | Verify ledger close, banks, documents, fixed assets and multi-company boundaries. |
| Distribution / field sales | Official Distribution product page advertises field sales/dispatch, order collection, units and delivery paperwork | `commercial.distribution` + `distribution` V1: delivery runs and separate stop records with sequence, customer/order references, partial delivery, proof-of-delivery and return quantity; each stop links by a scoped FK to a posted Store/Sales order from its own branch; Store remains authoritative for stock/orders/financial postings | Posted-order/branch linkage is revalidated through lifecycle transitions; optional exact run-manifest reconciliation and Store-view permission apply to read, write and export surfaces. Workflow-only roles retain ordinary run/stop status visibility, while order-reference form/detail/CSV fields and linked-order/manifest reconciliation counters are redacted. Aggregate delivered/returned inputs use exact four-decimal validation. Product/order-line allocation, collection reconciliation and mobile/route integrations remain open; exact-head CI/browser acceptance and vendor parity remain incomplete | Add per-order-line stop allocation and collection reconciliation only after source quantity/unit/payment contracts are specified; preserve Store ownership of stock and ledger. Continue mobile-agent, route planning, role-matrix and product-level kit/manual verification. |
| Manufacturing | Official production company suite and occupational manufacturing kits | BOM, production orders, work centres, scheduling, WIP and costing | Existing, incomplete | Compare formula production, scrap, by-products, capacity, costing and ledger posts. |
| Contracting / projects | Official contracting company solution; 9 subsystems are claimed, exact enumeration needs verification | Project Accounting, contracts, WBS/stages, valuations and workflow tests | Existing, incomplete | Compare all nine source areas and contract guarantees, payroll, inventory and remote-work needs. |
| Auto service | Official Auto Service product WP-PRODUCT-47821; public page exposes software levels and level-specific accounting/inventory kits | `commercial.auto_service` + `auto_service` V1: vehicle intake, service order, inspection, estimate/customer-approval references, service stages and handover | Profile and V1 workflow implemented; exact-head CI/browser acceptance pending; full parts/labor costing and vendor parity incomplete | Add inventory consumption and labor-time integration, capacity planning, source-specific reports, financial handoff tests and manual/edition/kit verification. |
| Sports facilities | Official Sports Facilities product WP-PRODUCT-47811 | `commercial.sports_facility` + `sports_facility` V1: memberships and facility/class bookings, coach/capacity references and lifecycle states | Profile and administrative V1 workflow implemented; exact-head CI/browser acceptance pending; trainer payroll/commission parity incomplete | Add attendance capture, resource conflict tests, membership billing and payroll/commission integration after policy approval; verify manual/edition kits. No betting features. |
| Medical practice | Official Medical Practice product WP-PRODUCT-47792 | `commercial.medical_practice` + `medical_practice` V1: administrative appointment only; system-generated title, no contact-name/phone fields, UUID-only opaque reference and allow-listed appointment kinds | Administrative-only V1 implemented and HTTP-tested; legal/privacy review and browser/CI acceptance pending; clinical parity explicitly out of scope | Do not add diagnosis, prescription, clinical note, medical history or treatment records without separately approved privacy/legal/security design and clinical governance. |
| Beauty clinic | Official Beauty Clinic product WP-PRODUCT-47774 | `commercial.beauty_clinic` + `beauty_clinic` V1: service appointments and package/session references | Administrative V1 implemented; sensitive treatment/consent records and vendor parity not implemented; legal/privacy and exact-head CI/browser gates pending | Verify service/room/commission/finance workflows from official manuals; add privacy/legal review before any sensitive treatment data. |
| Restaurant / cafe | Official cafe product WP-PRODUCT-35204; Holoo APEX menu includes cafe/restaurant | Restaurant ordering, menu, modifiers, recipes, dining, reservations, waitlist, bills | Existing, incomplete | Preserve existing implementation; map all source workflows and cafe-specific needs. |
| Bakery / grains | Official Bread and Grain product WP-PRODUCT-35191 | `industrial.bakery_grains` + `bakery_grains` V1: production batch, planned/actual quantity, waste and formula/lot references | Profile and V1 workflow implemented; exact-head CI/browser acceptance and full source parity pending | Add recipe costing, ingredient stock reservation/consumption, scale/barcode integration and batch ledger/report tests after policy verification. |
| Rental goods | Official Rental Goods product WP-PRODUCT-34463; exact software-level/kit eligibility still requires official documentation | Lenya V1: branch-scoped assets, reservations/overlap prevention, contracts and print, contract/utilization/maintenance/overdue/upcoming-return CSV exports, seven-day due-return metric, handover/return, deposits, late/damage settlement, maintenance/inspection register with booking locks, monthly calendar and idempotent branch asset transfer | Operational V1 reporting/export is present; public/customer-facing booking portal, electronic-signature/legal contract integration, richer analytics and vendor parity remain open. | Keep public booking/signature gated by customer identity, consent, legal and payment requirements; extend analytics only from approved role-scoped data. |
| Scrap / recycling | Official Scrap and Recycling product WP-PRODUCT-25348 | `industrial.recycling` + `recycling` V1: non-hazardous paper/cardboard/glass/plastic/common-metal lots, weight/grade and quality states | Non-hazardous administrative V1 implemented; exact-head CI/browser acceptance and vendor parity pending | Add source-verified weighing, supplier settlement and safe inventory/report reconciliation. Hazardous materials are excluded. |
| Wood / MDF | Official Wood/MDF product page advertises specialist product/order/production functions | `industrial.wood_mdf` + `wood_mdf` V1: board dimensions, material references, order/job, sheet count and waste tracking | Administrative profile and V1 workflow implemented; exact-head CI/browser and vendor parity pending | Verify BOM, board stock, yield, subcontracting and costing from manual. No machine settings, cutting programs or toolpaths. |
| Insurance agency | Official Insurance Agency product WP-PRODUCT-25344; order page exposes add-on/kit choices but no technical claims manual | `commercial.insurance_agency` + `insurance_agency` V1: policy lifecycle and separate administrative claim-case with policy/claim/document references and insurer decision reference | Administrative V1 implemented; no premium rating, coverage decision, insurer issuance API, claim approval or settlement; exact-head CI/browser acceptance pending | Verify insurer/jurisdiction rules and official manual; keep financial/coverage decisions with licensed insurer integrations and do not auto-post commissions. |
| Spad suite | Seven separate listed products: accounting, quantity inventory, quantity+value inventory, treasury, trade, payroll, assets | Overlapping finance, inventory, operations, payroll and assets foundations | Existing foundations, incomplete mapping | Compare product-by-product; do not treat Spad as a simple module copy. |
| Spad fixed assets | Official fixed-assets system: hierarchical asset register, location/custodian, serial/plate, maintenance/audit, insurance, depreciation, transfer/disposal and reports | Dedicated Workspace register plus branch-scoped asset stocktake sessions, immutable snapshot/count events, missing/damaged review, separately authorized resolution actions, private register CSV and stocktake reconciliation CSV exports, and lifecycle/transfer history. Register export carries operational identity/custody/location/verification fields only, honors current filters and caps at 25,000 rows. No depreciation schedule, impairment/revaluation, tax book or accounting journal bridge is activated. | Operational V1 register and physical-stocktake workflow implemented; policy-backed accounting lifecycle remains gated. | Regression coverage is authored in `WorkspaceFixedAssetTest`/`FixedAssetRegisterTest`; current exact-head validation and owner WAMP/browser acceptance remain pending. |
| Spad organizational procurement | Official quantity and quantity+value procurement systems; request-to-delivery, unit approvals, stock check, supplier evaluation and budget transparency | V1 requisitions, versioned approvals, branch scope, stock snapshots, supplier quote evaluation, budget hold/release, atomic PO handoff, multiple partial receipts, post-receipt inspection/discrepancy follow-up, post-ledger-posting payable reconciliation and private operational requisition register and receipt-inspection CSV exports are implemented; variance is captured and reconciled actuals continue consuming budget capacity. Multi-request consolidation, pre-receipt delivery acceptance, category/cost-centre crosswalk and advanced thresholds/quorum remain incomplete. | V1 backend flow plus bounded branch-scoped non-financial request export implemented; full Spad parity incomplete | Exact-head SQLite/Pint/frontend, MySQL 8.4 and security CI passed on historical candidate `ce79ce7`; current-head validation and owner WAMP/browser acceptance remain. Preserve existing receipt, inventory valuation and ledger services. |
| Brand management | Not a Holoo-specific capability claim; required by Lenya mission | Workspace-scoped brand aggregate, versioned private logo assets, audit, quota, authenticated read/write endpoints and themed shell integration now exist | Baseline implemented; browser acceptance pending | Verify browser themes, responsive logo variants, upload abuse cases and cross-workspace isolation on the final CI head. |
| Industry Pack Engine | Lenya Workspace industry-profile platform | 72 selectable profiles plus one compatibility definition; 65 workflow-bound profiles across 23 shared domains; versioned Workspace lifecycle; server-owned routes/navigation/reports/roles/permissions/settings; 22 bounded settings schemas at pack version 1.26.2; specialist backend transition policies through insurance, manufacturing and inventory operations. Inventory V1 includes branch-scoped batch/serial read models, identity-aware quick/staged stocktake, barcode/SKU snapshots, standalone reservations for untracked, lot-tracked and serial-tracked products with immutable identity allocations and FEFO fallback, plus multi-stage branch transfer preserving identity/FEFO. Data Exchange also provides private branch-scoped lot/serial current-balance and inventory-movement exports; movement reports exclude costs, currency, free text, source IDs and actor identity. Immutable traceability-event export adds endpoint-aware branch filtering and hides cross-branch transfers from branch-limited users. Rental V1 includes booking calendar, contracts/print, maintenance/inspection and four scoped CSV exports (contracts, utilization, maintenance and overdue contracts). Fixed Asset V1 includes register, physical stocktake, management discrepancy resolution and private reconciliation CSV. | Broad operational V1 implementation is present, including curated, privacy-safe structured-detail CSV exports for 11 specialist workflow domains and exact operational quantity totals by record type/unit. Vendor edition/kit parity, policy-dependent procurement/fixed-asset accounting, customer-facing Rental/legal-signature workflows, broader specialist stock/accounting handoffs and analytics, and exact-head validation remain open. | Close safe operational/reporting gaps, obtain official vendor/policy evidence for restricted areas, then execute the consolidated exact-head validation. No third-party executable pack loading or unapproved accounting/legal policy. |

## Additional official APEX menu categories — profile coverage and parity backlog

All 27 visible official APEX menu categories now have selectable Workspace profile mappings in `OCCUPATIONAL-DOMAIN-MATRIX.md`. These mappings intentionally reuse the 23 server-owned workflow domains and the existing Store, Restaurant, Gaming, Hospitality and Rental modules; they do not imply that every category has a unique bespoke engine.

| Official menu group | Profile / workflow binding | V1 support present | Remaining domain-specific evidence and acceptance |
|---|---|---|---|
| Food retail | `commercial.confectionery`, `commercial.supermarket`, `commercial.protein_foods`, `commercial.produce_market` → `food_retail`; `industrial.bakery_grains` → `bakery_grains` | Food-lot/expiry/quality-hold references, batch planning, actual output and waste; shared Store and inventory | Recipe costing, ingredients, yield, scale/barcode/device integration, supplier and checkout-specific acceptance. |
| Building/property | `commercial.iron`, `commercial.tile_ceramic`, `commercial.glass`, `commercial.paint_tools`, `commercial.building_materials` → `retail_trade`; `industrial.stone_processing` → `stone_processing`; `commercial.property_agency` → `property_agency` | SKU and product dimensions/units, measured-goods and special-order references; stone job lifecycle; property listing/visit/negotiation | Weight/area conversions, lot matching, breakage/returns, subcontracting, project consumption, contracts/escrow and jurisdiction-specific legal policy. |
| Fashion/personal services | `commercial.clothing`, `commercial.bags_shoes`, `commercial.eyewear`, `commercial.textile_trade`, `commercial.cosmetics`, `commercial.gold_jewelry` → `retail_trade`; `commercial.hair_salon` → `hair_salon` | SKU, size/colour/material/serial/expiry, service appointments and staff references | Variant-matrix pricing/stock, fabric rolls and shade lots, fitting data (sensitive fields excluded), salon commission/payroll and specialized stock reports. |
| Vehicle retail/services | `commercial.auto_parts`, `commercial.tire`, `commercial.battery` → `retail_trade`; `commercial.car_wash` → `car_wash`; `commercial.auto_service` → `auto_service` | Part/vehicle fitment references, serial/warranty, wash queue/bay and full auto-service order lifecycle | Manufacturer fitment catalogs, stock consumption, labor costing, service history, bay capacity, warranty APIs and invoice/ledger handoff. |
| Digital/electronics | `commercial.computer_mobile`, `commercial.home_appliances`, `commercial.electronics`, `commercial.watch` → `retail_trade`; `commercial.after_sales` → `after_sales` | SKU, model, serial, warranty references and repair/replacement support-case lifecycle | Vendor catalog import, RMA/SLA, warranty provider API, installation/service booking and parts/stock ledger workflow. |
| Precious metals/currency | `commercial.currency_exchange` → `currency_exchange`; `commercial.gold_jewelry` → `retail_trade` | Compliance/referral case log for licensed currency services; identity/weight/purity references for valuables | Valuation, legal controls and regulated integrations require policy review. The Lenya currency workflow does not execute exchange or money settlement. |

The 27-item category matrix is now profile-complete at the catalogue level. Full vendor parity remains incomplete wherever the final column identifies missing official manuals, product-level kit eligibility, specialized accounting rules or external integration evidence. The broader vendor marketing claim of “150 specialist software” is not treated as 150 verified SKUs or manuals.

## Spad subsystem coverage map

The current 12-system Spad menu has been compared with the inspected Lenya codebase in [SPAD-CAPABILITY-MAP.md](SPAD-CAPABILITY-MAP.md). Key decisions:
- Accounting, treasury, payroll, inventory/trade and production have real Lenya routes/services/tests, but each still requires feature-by-feature source coverage.
- A dedicated fixed-asset register and physical stocktake V1 exist; depreciation/tax books, insurance, impairment/revaluation and journal bridge remain policy-gated. Physical count findings are evidence-only and do not adjust asset carrying value. A nominal GL account is not a substitute for these lifecycle controls.
- Organizational procurement V1 now covers requisitions, department approvals, supplier comparison, budget commitments, PO handoff, partial receipts, post-receipt inspection/discrepancy follow-up and payable reconciliation. Multi-request consolidation, pre-receipt delivery acceptance, category/cost-centre crosswalk and approved thresholds/quorum remain future gaps.
- The Spad valued-inventory page advertises multiple valuation methods; Lenya's adopted costing policy remains moving weighted average. Treat any additional valuation method as a finance-policy change, not a routine parity edit.

## Cross-cutting capability comparison

| Capability | Lenya observation | Initial status |
|---|---|---|
| Workspace selection | Existing step-based creation UI and profile selection | Existing, incomplete for expanded catalogue |
| Workspace-scoped activation | Current persisted profile is Workspace-scoped | Existing primitive; pack installation/versioning required |
| Plan/module entitlements | Existing module allow-list and entitlement check | Existing; pack capability entitlements required |
| Versioning / upgrade | No industry-pack version/install record found | Workspace-scoped versioned installation, manifest hash and lifecycle revisions/events implemented |
| Dependency validation and onboarding | Profile module list is fixed; no pack dependency resolver or pre-create quota summary | Exact/bounded SemVer constraints and missing/cycle validation; final wizard review displays any declared dependencies (none declared in current registry), platform compatibility, required/selected modules and current plan quota; server rechecks quota transactionally before create |
| Safe deactivation | Historical data preservation policy not implemented for generic packs | Disable/reactivation state and immutable events implemented without deleting Workspace history; domain-specific archival rules remain pending |
| Workspace branding | No dedicated branding service/model detected | Workspace-scoped brand, versioned private logo assets, audit/quota and themed shell integration implemented; browser acceptance pending |
| API / connectors | Existing data exchange and API/webhook foundations need review | Existing foundations; each provider integration separate |


## Occupational profile and workflow implementation snapshot — 2026-12-20

The new [Occupational Domain Matrix](OCCUPATIONAL-DOMAIN-MATRIX.md) maps all 27 visible APEX menu categories to Lenya Workspace profiles and official source links. It separately records standalone official product listings outside that menu; menu entries, store results, product IDs, edition/kit choices and the “150 specialist software” marketing statement are not interchangeable counts.

The server-owned profile catalogue now contains 72 selectable profiles plus one compatibility-only `commercial.legacy` entry. 65 profiles declare a dedicated workflow-domain key, resolved by 23 server-owned workflow domain definitions (profile counts and domain counts are intentionally different because profiles reuse common engines). Existing dedicated Store/Restaurant/Gaming/Hospitality/Rental modules remain authoritative where a dedicated workflow already exists.

The new workflow layer covers the following product families with V1 administrative and operational schemas: auto service, sports facilities, medical appointments (administrative-only), beauty clinic, bakery/grains, produce/food lots, recycling (non-hazardous only), insurance policy administration, wood/MDF order tracking, distribution runs, stone orders, currency-service compliance cases (no transaction), retail specialization, contracting/project administration, print/copy, HVAC service, catering, general service and general manufacturing. Domain/profile bindings are listed in [PROFILE-ROUTE-PERMISSION-MATRIX.md](PROFILE-ROUTE-PERMISSION-MATRIX.md).

**Status:** profile and baseline workflow coverage is implemented on the mission branch. Exact-head CI, MySQL 8.4 concurrency, dependency audits, real-browser RTL/responsive/keyboard/accessibility and owner WAMP acceptance are not yet verified. Detailed vendor kit/edition eligibility and manuals are also not complete; therefore these domains must not be described as full Holoo parity.


| APEX 27-category profile coverage | Official APEX page exposes 27 visible categories; detailed official category URLs and Lenya mappings are in `OCCUPATIONAL-DOMAIN-MATRIX.md` | 27 menu categories each have a selectable Workspace profile (some reuse Restaurant, Store or shared specialist workflow engines) | Profile coverage present; exact product manuals, editions, optional kits and full feature parity remain unverified | Complete route/role/report/ledger acceptance per category and record manual/edition evidence. Do not equate 27 menu labels or 150 marketing claim with verified SKU count. |
| Additional specialist services | Official standalone listings for property, salon, car wash, after-sales, print/copy, HVAC, catering, produce, medical/lab supplies and tannery are linked in the occupational matrix | Dedicated profiles/workflow bindings or shared retail/manufacturing records are present | V1 administrative/workflow coverage; exact-head CI and source/kit parity pending | Verify each standalone manual, edition and reports; expand acceptance tests before declaring full support. |


## Current implementation and verification delta — 2026-12-20

The mission branch now has 72 selectable Workspace profiles (plus one compatibility-only entry) and 65 workflow-bound profiles across 23 shared V1 domain schemas. The 27 visible APEX menu categories are profile-mapped; standalone specialist product listings and the separate Spad product suite are tracked independently.

Focused regression coverage on the latest branch includes 22 Industry Pack Registry Unit methods (including all-selectable-profile organization-type mapping), 17 workflow catalog Unit methods and 34 workflow Feature methods, including all 65 profile create paths plus revisioned specialist detail editing, branch-scoped search/pagination, auto-service/sports/medical/beauty/bakery/recycling/insurance/MDF stage prerequisites and graph-derived terminal record immutability, complete distribution run/stop lifecycle and coordinated cancellation enforcement, confectionery batches, insurance claim cases, distribution delivery stops, salon packages, wash-membership cards and computer/mobile assembly. The latest medical appointment path uses a fixed system title, excludes direct contact data, accepts only a UUID opaque reference and a fixed localized appointment-kind allow-list, includes HTTP rejection coverage for arbitrary free-form kinds, and rejects free-form transition notes at both HTTP and service boundaries. Currency-service records are compliance/referral-only and do not inherit an organization currency. Event history rejects Eloquent updates and deletes and is protected from direct SQL update/delete by SQLite/MySQL triggers.

The additional `china_crystal`, `kitchenware`, `baby_goods`, `sporting_goods`, `handicrafts`, `disposable_goods`, `animal_feed` and `butcher` profiles use bounded shared retail/food workflows. Their Holoocenter references are classified as secondary reseller evidence; manufacturer manuals, configured editions and optional-kit availability have not been verified. See `HOLoo-SOURCE-CATALOG.md` and `OCCUPATIONAL-DOMAIN-MATRIX.md`.

These implementations establish Lenya-side V1 category support, not full vendor parity. Exact product manuals, level/kit eligibility, inventory and ledger handoffs, source-specific reporting, browser RTL/responsive/keyboard acceptance, and exact-head SQLite/MySQL/static/frontend CI remain outstanding. Latest CI results must be checked against the exact branch SHA and not inferred from earlier predecessor commits.


## Rental maintenance/inspection increment — 2026-12-20

The branch adds a non-financial maintenance/inspection register for Rental Goods. It supports scheduled inspections, preventive work and repair records; branch/tenant isolation; revisioned edits; idempotent status changes; append-only event history; terminal-state protection; bounded summary counters; and reservation denial for overlapping active maintenance windows. Starting work moves an available asset into maintenance; completion records its condition and restores availability only where the prior status and resulting condition permit it. This does not create repair costs or ledger postings. Contract print, scoped contract/utilization/maintenance/overdue-contract CSV exports, monthly booking calendar and idempotent branch transfer are implemented. Remaining rental gaps are customer-facing booking, legally binding electronic signature and richer analytics/dashboarding; these require approved identity/consent/legal/payment contracts and explicit metric/privacy definitions. Exact-head CI and browser acceptance are pending.


## Rental financial and customer-data authorization — 2026-12-21

The Rental read model omits money fields without `finance.view`/`finance.manage` and omits customer contact/notes without `rental.manage`. All financial write operations require `finance.manage` in the domain service; non-financial asset and maintenance operations remain available to operational managers. Exact new-HEAD tests and browser acceptance remain pending.

## Industry Pack 1.12.0 — operational settings for service verticals

- `commercial.auto_service` now has bounded settings for requiring a promised delivery date before customer approval, and odometer/parts summary before service begins.
- `commercial.sports_facility` now supports an optional instructor gate and a configurable maximum booking duration.
- `commercial.beauty_clinic` now supports configurable room and commission-policy references before service, plus a maximum appointment duration.
- All settings are server-owned, allow-listed and enforced at the workflow transition boundary. Existing behavior is preserved by default settings.
- Automated unit and feature regressions have been authored but intentionally not executed before the final validation stage.


## Industry Pack 1.13.0 — wood/MDF and recycling

- `industrial.wood_mdf` maps to `wood_mdf.production`; the configured estimated `waste_percent` ceiling is enforced before transition to `planned`.
- `industrial.recycling` maps to `recycling.traceability`; when enabled, a source reference is required before a non-hazardous material lot transitions to `weighed`.
- Both schemas are server-owned, bounded and backward-compatible by default. They do not introduce machine-control, hazardous handling, settlement execution or ledger postings.


## Industry Pack 1.14.0 — hair salon and property workflow policies

- `commercial.hair_salon` maps to `hair_salon.appointments`; the backend enforces the maximum duration, optional schedule-reference gate and optional service-price-reference gate.
- `commercial.property_agency` maps to `property_agency.pipeline`; the backend can require a visit schedule before negotiation and a listing reference before reservation.
- Both schemas are bounded, data-only and default to preserving the prior workflow behavior.


## Industry Pack 1.15.0 — administrative medical appointment limits

- `commercial.medical_practice` maps to `medical_practice.administrative_appointments`.
- The Workspace maximum appointment duration is bounded to the existing catalog range of 5–480 minutes and enforced before `confirmed`.
- `privacy_mode=administrative_only` remains unchanged; no clinical data, diagnosis, prescription or direct patient identity/contact data is collected by the new setting.


## Expanded operational controls — Industry Pack 1.16.0–1.25.0

The branch now has additional server-owned settings schemas for car wash, after-sales, stone processing, print/copy, HVAC, catering, general manufacturing and contracting, plus one consolidated insurance-administration schema. These apply optional reference/evidence gates at the relevant lifecycle transitions. Defaults preserve earlier workflows.

Insurance controls cover policy issuance evidence (insurer quote and commission-policy references), policy activation (policy and optional installment-plan reference), and claim submission/closure (documentation and insurer decision references). The work does not calculate premiums, coverage, underwriting or payouts.


## Industry Pack 1.26.0 — Manufacturing handoff

- Generic `industrial.workshop` / `industrial.production_unit` production workflows can optionally require a completed order from the existing Manufacturing module before release.
- The server resolves by order number within the exact tenant, Workspace and branch; checks completion timestamp/state, product name, SKU and exact produced quantity.
- This connects the workflow lifecycle without duplicating Manufacturing's reservations, material consumption, finished-goods receipt, WIP or ledger postings.
- The control is off by default. No migration or new inventory/accounting side effect is introduced.

## Insurance lifecycle settings correction — 1.26.1

The insurance profile no longer exposes redundant switches for policy reference, claim documentation or insurer decision evidence because those requirements were already unconditionally enforced by the shared server-side lifecycle validator. The remaining optional settings cover insurer quote/commission-policy references before issuance and installment-plan reference before activation. The Manufacturing bridge added in 1.26.0 is independently documented and remains read-only.

## Manufacturing handoff strengthened — Industry Pack 1.26.2

- A generic manufacturing release now requires more than a `completed` order flag: the order's net produced quantity must still meet its planned quantity after reversals.
- The server verifies that a `manufacturing_production_outputs` row exists for that order/product/warehouse and is linked to a corresponding immutable `operations_inventory_movements` entry of type `manufacturing_output`, with matching quantity and the same order reference.
- The existing same-tenant/Workspace/branch, product name/SKU and exact produced-quantity checks remain in force.
- The new Feature fixture includes a completed order with no posted output receipt and confirms it is rejected. The positive case includes both the output row and canonical inventory movement. No additional stock movement or ledger post is created by the Industry Workflow.
- No migration was added; inventory and WIP ownership remain inside Manufacturing. Regression tests are authored but not executed pending final validation.

## Generic inventory lot/serial/expiry traceability

- Standard stock movements now maintain lot/serial identities and expiry metadata across receipts, manual adjustments, purchase/sales returns, manufacturing and restaurant consumption, and warehouse/branch transfers.
- Inventory page exposes a branch-scoped, read-only current trace balance table and immutable trace-event history.
- Manual serial outbound requires exactly one unique serial per normalized base unit. Manual lot outbound can select a lot; without an explicit lot, the service retains FEFO order.
- Quick and staged stocktakes support traceable deltas when exact lot/serial allocations are supplied. Quick count records the allocation with the count; staged blind count captures it in the manager approval event before finalization. Quantity-only CSV/XLSX imports require the manager to add trace identities during review. Missing or mismatched identities are rejected atomically.
- Standalone reservations support untracked, lot-tracked and serial-tracked products. Exact lot/serial allocations are immutable; FEFO applies when a lot is not specified; active reservations reduce free trace quantity; release and consume are idempotent, branch-scoped and flow through canonical stock movement/trace events. The read model exposes physical, reserved and available quantity separately. Identity-aware quick/staged stocktake and multi-stage inter-branch transfer remain implemented. Remaining inventory valuation alternatives (FIFO/LIFO/specific identification) require an explicit costing-policy decision; WAC remains authoritative.

## Multi-stage inter-branch transfer

Branch Operation Transfer is already implemented with destination approval, source dispatch, temporary transit warehouse, destination receipt and completion. Per-item source/destination warehouse selectors are present in the UI and server-validated against the source/destination branch. Lot/serial trace identity is preserved through both legs; lot allocation follows FEFO and serial identities move individually. The multi-stage transfer lifecycle and standalone untracked/lot/serial reservations are implemented. Remaining inventory work is in specialist source-system handoffs and operational refinements; alternative FIFO/LIFO/specific-identification valuation remains gated by an explicit costing-policy decision, with WAC authoritative.


## Rental reporting and transfer capability correction — 2026-12-21

The V1 operational path now includes:
- Contract print view and scoped contract CSV.
- Utilization CSV over a bounded date range.
- Maintenance/inspection register and scoped maintenance CSV export.
- Idempotent branch asset transfer with branch authorization and event history.

Still open are customer-facing/public booking and legally binding electronic signature/contract flows. These require approved customer identity, consent, legal text, payment and retention contracts; no public booking or legal signature capability is implied by the current V1.
