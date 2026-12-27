# Feature Inventory

This inventory captures source-backed Holoo product and add-on labels. It does not declare universal availability. Product-specific eligibility is governed by each product's software level and order-page kit list.

## Accounting and document control

| Feature group | Source-listed capabilities | Evidence state |
|---|---|---|
| Journal/document lifecycle | Temporary/permanent documents; conversion between temporary and permanent; similar/reverse document; decimal documents; pre-invoice journal document; document summary/merge; aggregate document merge | Official add-on list; detailed rules and availability by product require verification. |
| Accounting structure | Free headings; change default headings; customer/product subledgers; detailed party subledger; cost and revenue centres | Official add-on list; verify chart constraints and audit behaviour. |
| Financial reporting | Consolidated reports; trial balance / ledger / balance sheet and P&L options; profit based on chosen/current item price | Corporate feature pages and add-on list; exact calculation policy needs product manual. |
| Document output | Print-only invoice/document; multi-line invoice item descriptions; custom invoice/report design; output to text/Excel/HTML | Official add-on descriptions. |

## Purchasing, sales and distribution

| Feature group | Source-listed capabilities | Evidence state |
|---|---|---|
| Pricing | 10 price levels per item; other product pages expose 100 price types; customer/partner prices; price list | Product/add-on-specific. Do not normalize 10 and 100 to one universal limit. |
| Invoice variants | Gift/free invoice; consignment invoice; line item descriptions; second invoice/document number; print-only invoice | Official add-on list. |
| Commissions | Line-level commission; commission based on gross profit; intermediary commission | Official add-on list; tiered commission was not confirmed in inspected official pages. |
| Settlement | Invoice-by-invoice settlement; detailed customer receipts/payments; receivables by date or invoice date | Official add-on list. |
| Purchase costs | Register costs on purchase invoice; spread costs into purchase price; freight and customer freight | Official add-on list. |
| Controls/reports | Minimum/maximum sale value; unsold products; debtor reports; seller-code validation; salesperson/order distribution slips | Official add-on list; role and territory behaviour needs detailed review. |

## Inventory, products and warehouse operations

| Feature group | Source-listed capabilities | Evidence state |
|---|---|---|
| Item identity | Product image; serial numbers; barcode design/printing; offline barcode scanner | Official add-on list and product kit examples. |
| Units and measurements | Two inventory units; three units for carton/pack workflows; decimal quantities; digital scale | Official add-on list. |
| Stock records | Product subledger; value stock ledger; product performance; opening/purchase/sales/returns/current inventory reports | Official add-on list. |
| Warehouse operations | Multiple warehouse transfer; transfer items between groups; print issue/receipt with invoice; stocktake tags and offline count tooling | Official add-on list. |

## Banking, treasury and collections

- Cheque maturity (invoice and cheque).
- Guarantee/custody cheques.
- Cheque books and bulk cheque entry.
- Instalment records and instalment booklet.
- Bank reconciliation.
- Outgoing cheque collection date.
- Limits for cheque amount and number per month.
- Detailed payment/receipt reports.
- Cash-to-bank receipt.

These are source-listed add-ons, not a complete validated accounting specification.

## Access, audit and customer administration

- User-level menu and detail access.
- Reports of user create/edit/delete actions.
- Party and cheque regional grouping.
- Restricting access to a party region.
- Customer blacklist.
- Intermediary / broker commission.
- Seller-code validation.
- Default descriptions.

These concepts map to Lenya's role/permission and audit subsystems, but the vendor's exact model and semantics must not be copied blindly.

## Manufacturing and operations

- Formula-based production definitions.
- Automatic production posting from a predefined formula when stock reaches the stated condition.
- Additional production-related kit names appear on occupational order pages.

Lenya has a real manufacturing domain already. The task is to compare formula/recipe semantics, material costing, automatic triggers and accounting postings rather than duplicate the existing production engine.

## External and hardware capabilities

- SMS.
- Tax-service interface.
- Multi-currency.
- Gregorian date.
- Customer-facing display.
- Digital scale and barcode scanner.
- RFID is included in the mission's research checklist but was not established as a universal first-party add-on by the sources inspected in this baseline.
- Online store, CRM, remote access, online reports, visitor/order applications and web services appear as separately listed connected services.

A real Lenya connector requires an identified provider and documented authentication/API contract. A placeholder integration is not acceptable.

## Scope and implementation notes

- The add-on page may list features available as optional purchases; that does not prove which product or software level supports each one.
- Product pages sometimes separate “add-ons” from “selectable features”; preserve that distinction in the detailed product-level matrix.
- Do not infer appointment, medical-record, membership, rental-period, vehicle-repair, insurance-policy or wood-cutting workflows solely from the product title.
- Every Lenya implementation must define domain entities, state transitions, permissions, audit events, accounting events and tests.


## Occupational workflow coverage — 2026-12-20

The [Occupational Domain Matrix](OCCUPATIONAL-DOMAIN-MATRIX.md) is the authoritative crosswalk for the 27 visible APEX categories and standalone official occupational products. The current profile-to-domain mapping is maintained in [PROFILE-ROUTE-PERMISSION-MATRIX.md](PROFILE-ROUTE-PERMISSION-MATRIX.md).

Profile availability means the Workspace can be created with the correct family/modules and a code-owned domain definition. It does not imply every manual, software level, option kit, report, hardware connector or ledger formula is implemented. Each remaining difference stays in the source/gap/acceptance matrices until verified and tested.


## Profile and workflow inventory — 2026-12-20

- **27 visible APEX menu categories:** every menu category is mapped to a Lenya Workspace profile in `OCCUPATIONAL-DOMAIN-MATRIX.md`.
- **Standalone products:** Auto Service, Sports Facilities, Medical Practice, Beauty Clinic, Bakery/Grains, Wood/MDF, Distribution, Scrap/Recycling, Insurance Agency, Rental Goods, Medical/Lab Supplies, Tannery and additional service/specialty listings are mapped separately from the menu.
- **Workflow families:** Auto Service, Sports, Medical (administrative only), Beauty, Bakery/Grains, Food Retail, Recycling (non-hazardous), Insurance, Wood/MDF, Distribution, Stone, Currency Services (case log only), Retail Trade, Contracting/Projects, Print/Copy, HVAC, Catering, General Services, General Manufacturing, Property, Hair Salon, Car Wash and After-sales.
- **Existing dedicated modules:** Restaurant, Gaming, Hospitality and Rental Goods continue using their existing dedicated service/route sets.
- **Fallback coverage:** Other Services and Other Manufacturing provide a server-owned baseline for businesses that do not yet have a validated dedicated vertical model.

The matrix deliberately separates a selectable profile, a Lenya V1 workflow, existing shared module support and full third-party parity. It does not claim the 150-specialty marketing statement equals 150 verified product manuals.


## Bakery and Grains — finished-product reference to Store — 2026-12-22

- The server-owned production-batch schema now supports an optional output-SKU association to an active Store product in the same Workspace.
- Batch unit must equal the Store base unit. Production lot traceability is shown only for lot-tracked products and only from warehouses in the selected branch.
- `operations.view` gates the Store SKU field, product identity, book balance and traceability. The link is read-only and does not post receipts, material issues, reservations or journals.
- Recipe costing, ingredient reservation/consumption, scales/barcode hardware and ledger integration remain open pending authoritative product contracts and approved accounting/inventory policies.


## Recycling aggregate report export — 2026-12-22

- A dedicated CSV export complements the Recycling operational report. It contains aggregate material group/unit weights, lifecycle totals, grade totals and evidence-completeness counts only.
- The download is branch-scoped, throttled, private/no-store and restricted to the Recycling profile. Supplier identities, Store references, lot IDs, source/document references, prices and financial data are excluded.


## Wood/MDF Store board reference — 2026-12-22

- An optional Store SKU can identify the board/material product for a Wood/MDF production job. The read-only linked product card displays selected-branch book stock and the Store's own base unit.
- No conversion between sheet_count and the Store unit is inferred. No reservation, material issue, stock consumption, saw/CNC instruction or journal posting occurs; the material issue reference remains separate and Inventory-owned.
- The new field, link card and linked data require operations.view; the SKU is omitted from generic report export.


## After-sales Store product reference — 2026-12-22

- Support cases can optionally reference an active canonical Store product in the same Workspace using `store_sku`; the linked card shows product identity and selected-branch book stock only under `operations.view`.
- This is not a warranty or purchase verification, not a serial-number-to-traceability assertion, and not a repair eligibility decision. Warranty/purchase references remain independent evidence fields; no parts reservation or stock use occurs.
- Supplier RMA, warranty-provider APIs, SLA integration and authorized parts workflows remain open.


## After-sales selected-branch serial identity — 2026-12-22

- When an After-sales case references an active Store product with `tracking_mode=serial`, the selected branch's Inventory serial ledger is queried for the exact `serial_number` from the support case.
- The UI displays only whether a trace identity exists in this branch, number of matching trace units and recorded physical remainder. It never asserts purchase proof, ownership, warranty entitlement/coverage or repair eligibility.
- The field is read-only and `operations.view`-gated. An identity in another branch is not surfaced as a local match. No movement, reservation or journal entry is created.


## After-sales external RMA reference — 2026-12-22

- Support cases may capture an externally issued RMA reference and optionally link to an active canonical Operations supplier/service center using `rma_supplier_code`.
- The relationship reuses the existing Workspace-scoped supplier identity and is hidden with the `operations.view` permission. Generic reports do not export either RMA field or the linked party identity.
- This is reference capture only: no external provider request, warranty validation/approval, customer purchase proof, parts reservation/consumption, inventory movement, payment or journal entry occurs. Actual provider RMA/SLA and warranty APIs remain out of scope until supported contracts are available.


## After-sales replacement readiness policy — 2026-12-22

- `after_sales.operations` now supports optional `require_rma_reference_and_supplier_before_replacement` (default `false`). When enabled, a replacement support case cannot enter `ready` without an external RMA reference and a matching active canonical Operations supplier/both party link in the same Workspace.
- The transition service revalidates the linked provider's active status and identity; the policy does not submit external requests, verify warranty, or create parts/inventory/financial postings.
- Existing Workspace settings remain backward-compatible. Feature regression source now checks missing RMA reference, missing provider and valid completion; unit regression checks the safe default. No tests have been executed.


## After-sales aggregate operational report — 2026-12-22

- Added branch-scoped aggregate counts for total/open cases, awaiting-parts, in-service and ready-for-delivery stages, plus missing warranty/purchase evidence and replacement cases missing an external RMA reference.
- The report query selects only status and allow-listed reference-presence fields; it does not read customer contact, serial, product, supplier identity, request text, reference values or financial data. It creates no provider request, stock movement or journal entry.
- Added regression source for branch isolation and aggregate-only output. Tests remain deferred until the consolidated final validation.


## After-sales aggregate evidence CSV — 2026-12-22

- Added a throttled, branch-scoped CSV containing only aggregate case counts and evidence-completeness counts. It returns 404 outside the After-sales profile.
- The export never contains customer, product, serial, supplier, case title, request text, reference values or financial details. It uses UTF-8 BOM, `private, no-store` and `nosniff`.
- Feature regression source now checks CSV totals/labels, security headers and private-value exclusion. Tests remain deferred until the consolidated final stage.


## Module route contribution inventory — 2026-12-22

- Rental: all 26 named routes and five reports are registered, including calendar, maintenance, contract print, overdue contracts and upcoming returns.
- Manufacturing: all 24 named routes are registered, including cost-policy approval, ledger-account mappings, work-centre calendars and overrides, work stations, BOM, material reservation/consumption, operation scheduling/time and WIP/output actions.
- Projects/Project Accounting: all 28 named routes are registered, including contract revisions/guarantees, WBS, stages/progress, transactions, ledger allocations, valuations, settlements/retention and document access.
- Registry tests verify named-route existence and profile middleware for all of these paths. Route registration does not grant a role permission; service/controller authorization remains authoritative.


## Core module route contribution reconciliation — 2026-12-22

- Existing module route inventories were checked against their route files and completed in the server-owned catalogue.
- Operations 62 routes with two Procurement evidence exports; Store 15 routes including Store purchase payments; Restaurant 37; Gaming 31; Hospitality 24; Finance 83 with seven reports.
- Business-wide Payroll includes all 33 named payroll routes (plus the Loyalty entry). All additions are existing route names; no new endpoint behavior was introduced.
- Registry Unit method count is 41. Full exact-head validation remains pending.


## Auto Service aggregate report — 2026-12-22

- Added branch-scoped `autoServiceAnalytics`: service-order counts by lifecycle stage, missing inspection/estimate/customer-approval/technician/QC/delivery evidence, overdue promised deliveries and missing/invalid promised dates.
- The report query selects status and only the evidence/date fields required for counts. It does not select vehicle plate/model, odometer, customer name/contact, technician name, service narrative, raw references or financial data.
- Added throttled `reports/auto-service-evidence.csv`, available only for the Auto Service profile. CSV contains aggregate labels/counts only and has UTF-8 BOM, private/no-store and nosniff headers.
- Feature regression source covers branch isolation, evidence counters, private-value exclusion and CSV security headers. Tests remain authored pending final validation.


## Insurance and Sports operational report inventory — 2026-12-22

- Insurance: branch-scoped aggregate policy lifecycle, active/renewal/expired and 30-day expiry-risk counts; claim stage and missing documentation/provider decision evidence counts. No premium, commission, raw policy/claim number, insurer name or decision reference is selected into the report response.
- Sports: branch-scoped membership active/suspended/expired and 30-day expiry-risk counts; booking lifecycle/upcoming/overdue counts; present/late attendance totals. Member references, booking references, facility/instructor names and contact information are excluded.
- Both profiles expose throttled, profile-guarded count-only CSV with private/no-store and nosniff headers. No billing, payroll, wager, medical, insurer or ledger side effect is performed.
- Trusted Industry Pack version advanced to 1.26.26.


## Insurance and Sports report UI wiring — 2026-12-22

- The branch-scoped aggregate payloads now surface in the report page as typed Insurance and Sports panels. The page shows lifecycle and completeness counts only; no policy/claim values, premiums/commissions, member IDs, booking references or facility/instructor names are rendered.
- Added one frontend contract suite covering data props, panel labels/metrics, branch-relative CSV links and privacy text; it is included in the repository's main frontend contract command.


## Four additional specialist reports — 2026-12-22

- Bakery/Grains: branch-scoped batch-stage, missing actual/quality/best-before evidence, expiry-risk and planned/actual/waste exact-decimal totals grouped by unit.
- Wood/MDF: branch-scoped production-job stages, sheet totals and missing quotation/customer approval/material issue/quality/delivery evidence counts.
- Medical Practice: strictly administrative appointment stage, overdue/upcoming window and confirmation/attendance completeness counts; no patient, provider, appointment kind or clinical details.
- Beauty Clinic: appointment lifecycle/date/evidence counts and active/paused/consumed/expired package validity counts; no visitor/provider/service/package or consent identifiers.
- All CSVs are throttled, formula-safe and private/no-store with nosniff. No stock, finance, payroll, medical, insurer or provider side effect is created.


## Exact feature-branch implementation snapshot — 2026-12-23

- Trusted Industry Pack version: `1.26.26`; platform version: `1.0.0`.
- Current source inventory: 72 selectable profile mappings; 44 Registry Unit test methods; 20 Industry Workflow Catalog Unit test methods; 87 Industry Workflow Feature test methods; 8 Node frontend report-contract tests.
- Industry Workflow module has 19 named routes, including 13 report endpoints. All 19 are server-owned module contributions; every route inherits the Industry Workflow module entitlement gate. CSV exports are rate-limited, private/no-store and nosniff.
- Restaurant, Gaming and Hospitality Branch route groups additionally enforce their exact Workspace profile middleware; Registry Unit tests assert the gate for every contributed route in those modules.
- Latest exact-head CI is still in progress. Counts above are source inventory, not pass claims.


## Aggregate-only report payload privacy — 2026-12-23

- Added a server-side allowlist of 13 specialist profiles whose report output is aggregate-only. For these profiles, the report service skips row-level overdue/upcoming queries and returns empty detail arrays, preventing record titles and raw references from entering the Inertia payload.
- The report page mirrors the allowlist and suppresses the individual lists; summary stage counts, overdue/upcoming counts and dedicated count-only CSV exports remain.
- Feature regressions cover empty detail arrays for Insurance, Sports, Bakery/Grains, MDF, Medical Practice and Beauty Clinic; the frontend contract covers the full restricted-domain list.

## Car Wash scheduling and aggregate operational reporting — 2026-12-26

- Schedule conflicts are enforced for `car_wash.service_order` by bay or wash-staff reference within the same Workspace/branch. Start time and positive duration must be supplied together; a scheduled reservation requires at least one assigned bay/staff resource. The same guard runs on detail rescheduling, cancellation releases the slot, and back-to-back boundaries remain valid.
- The report page now displays branch-scoped aggregate order stages (queued, assigned, in service, quality check, ready, delivered, cancelled), overdue/upcoming schedule windows, assigned-stage missing schedules and legacy duration/date anomalies. Its query selects only status, scheduled_at and duration_minutes. Vehicle plate, bay/staff identifiers, customer identity, service description and free-form titles do not enter the analytics payload. Individual overdue/upcoming record lists are suppressed for this profile.
- Regression source inventory at this update: 44 Industry Pack Registry Unit test attributes; 20 Industry Workflow Catalog Unit test attributes; 90 Industry Workflow Feature methods; 11 Node frontend report-contract tests. These are authored source counts, not pass counts.
- Trusted Industry Pack version observed in `config/industry-packs.php`: `1.26.27`; platform version remains `1.0.0`.
- The profile also defines wash-card memberships and optional order fields `wash_card_reference` / `visit_sequence`, but there is not yet a same-branch membership redemption contract, unique visit-sequence allocation or remaining-visit calculation. See the Car Wash row in `FEATURE-GAP-MATRIX.md`. Do not deduct visits or exhaust a card before owner policy covers timing, cancellation/no-show/reversal, vehicle binding and expiry.
- CI and owner browser acceptance are recorded in the current branch checkpoint; no test pass is implied by these source counts.
\n## Car Wash 1.26.28 — optional schedule-before-service policy\n\n- Added the server-owned `require_schedule_before_service` setting under `car_wash.operations`, default `false` to preserve walk-in workflows.\n- When enabled, the server refuses `assigned → in_service` until the order has a parseable `scheduled_at` and a positive integer `duration_minutes`. Existing optional bay-before-assignment and staff/service-price-before-service gates remain independent.\n- Schedule overlap protection remains branch/workspace scoped on create and revisioned detail edits; cancellation releases a resource slot and touching time boundaries are valid.\n- The branch report aggregates lifecycle and schedule health using only status, scheduled timestamp and duration. The generic CSV uses its reviewed field allowlist, omits plate/staff and free-form titles, and stays branch-scoped/private/no-store/nosniff.\n- Trusted Industry Pack version advanced to `1.26.28`; platform version remains `1.0.0`.\n- The separate wash-membership redemption gap remains policy-gated: no remaining-visit deduction, visit-sequence uniqueness or automatic exhausted status is added without owner rules for consumption timing, cancellations/no-shows/reversals, vehicle binding and expiry.\n