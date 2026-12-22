# Industry Workflows — Shared Domain Specification

Snapshot: 2026-12-20  
Mission branch: `feature/lenya-industry-pack-platform`

## Purpose

This document specifies Lenya's reusable occupational workflow layer. The layer turns a Workspace profile into a data-only, versioned set of specialist forms and lifecycle states while reusing the existing Store, Operations, Inventory, Finance, Projects, Manufacturing and Rental modules.

A workflow domain is **not** an executable plug-in and does not add arbitrary PHP, SQL, controller names, routes or client code. Every profile points to a server-owned key in `IndustryWorkflowCatalog`. The catalog owns record types, labels, fields, validation rules, initial states, status labels and permitted transitions.

## Platform architecture

| Layer | Implementation | Responsibility |
|---|---|---|
| Profile selection | `WorkspaceProfileCatalog` | Selectable business/industrial/contracting profiles and declared `workflow_domain`. The legacy compatibility profile remains unavailable to new Workspace creation. |
| Workflow definitions | `IndustryWorkflowCatalog` | Server-owned domain schemas, field allowlists, validation rules, localized states and transition graphs. |
| Manifest contribution | `IndustryPackContributionCatalog` | Workflow module navigation, registered routes and permissions. |
| Entitlement gate | `WorkspaceProfileAccess` | Requires `industry_workflows` support and the profile's other required/licensed modules; the workflow layer is not charged twice as a replacement for Store/Finance/Inventory. |
| Authorization | `WorkspacePermission`, service context | `industry_workflows.view` for reads and `industry_workflows.manage` for mutations; active tenant and Workspace membership; branch scope; branch viewer is read-only. |
| Persistence | `IndustryWorkflowItem`, `IndustryWorkflowEvent` | Branch-owned records, revisions, idempotency hashes and append-only event history. |
| Domain engine | `WorkspaceIndustryWorkflowService` | Validates server-owned record type and fields, re-checks authorization, locks scope/records, applies revision-safe transitions and appends events. |
| HTTP boundary | `WorkspaceIndustryWorkflowController`, `routes/industry-workflows.php` | Workspace entry, branch list, create and transition endpoints. |
| Workspace UI | `resources/js/pages/workspaces/industry-workflows/index.tsx` | RTL profile-specific work queue, dynamic field form, state actions, status counts and recent history. |

## Storage and isolation

`industry_workflow_items` stores tenant, Workspace, branch, domain, record type, reference, title, optional contact data, schedule/due date, generic quantity/unit/amount/currency fields, status, schema-approved detail JSON, revision, actor IDs and an idempotency key/payload hash.

`industry_workflow_events` stores the same tenant/Workspace/branch scope, item ID, revision, event type, old/new status, actor, idempotency key/payload hash and bounded event payload.

The database uses composite foreign keys to bind items/events to the owning tenant, Workspace and branch. All service reads and writes re-query the active tenant, Workspace, branch and item; supplied IDs alone are never trusted. A Workspace row lock serializes new workflow writes, item row locks serialize transitions, and optimistic revisions reject stale updates.

Idempotency keys are bound to:
- Create: tenant, Workspace, branch, domain, record type and normalized payload.
- Transition: item, branch, requested target state, expected revision and reason.

Reusing a key for another branch/item or a different payload is rejected; it does not return another record or duplicate an event. There are no general-purpose delete, arbitrary field-update or arbitrary-status endpoints. Status moves must be present in the server-owned transition graph.

## Domain inventory

The following domains are currently registered in `IndustryWorkflowCatalog`. Profile counts can exceed domain counts because multiple occupational profiles deliberately share one engine.

| Domain key | Bound occupational profiles | V1 record types | Explicit scope boundary |
|---|---|---|---|
| `auto_service` | Auto service | Service order and part request | Vehicle intake, estimate/approval references, service stages and handover. Structured part-request rows bind to an approved same-branch service order; an optional Store SKU resolves to a canonical workspace product and shows only branch-scoped book stock when `operations.view` is granted. Requests are administrative references only: they do not reserve or consume stock, create purchase orders, post labor cost or create invoices. When Workspace settings require a parts summary before service starts, at least one non-cancelled `requested` part_request linked to that exact service order also satisfies the requirement; cancelled requests do not. The existing vehicle-odometer gate remains independent. Full inventory reservation/consumption, labor costing, workshop capacity and invoice posting remain future integrations. |
| `sports_facility` | Sports facility | Membership; facility booking; attendance entry | Membership lifecycle, classes/facility bookings, scheduled attendance and member attendance entries linked to a checked-in same-branch booking and a date-valid membership. Duplicate member/booking entries are rejected; booking capacity is enforced during capture and completion. Facility and instructor resources cannot overlap across active bookings; back-to-back slots are allowed and schedule edits are revalidated. Attendance CSV omits member references and personal data. No betting, odds, wagers or prediction features. |
| `medical_practice` | Medical practice | Appointment | Administrative scheduling and provider/attendance only. `privacy_mode=administrative_only`; contact name/phone are prohibited, and no diagnosis, prescription, clinical note or medical history is stored. |
| `beauty_clinic` | Beauty clinic | Appointment; service package | Service scheduling and package/session references. Clinical/treatment records, sensitive photos, consent/legal forms and commission/payroll calculations require separate privacy and legal review. |
| `bakery_grains` | Bakery and grain profiles | Production batch | Planned/actual quantities, waste, formula/lot and shelf-life references. Optional `store_sku` resolves to an active canonical Store output product in the same Workspace with an exact batch-unit/base-unit match; `production_lot` can match lot-tracked Inventory rows for that product in the selected branch. SKU and linked Store metadata require `operations.view`; this is read-only and does not post receipts, stock movements, reservations, cost or ledger entries. Recipe costing, ingredient stock reservation/consumption and scale/barcode integration remain separate work. |
| `food_retail` | Produce market, supermarket, confectionery, protein foods | Food lot; food batch | Supplier/product/lot, receive date, expiry, quantity, quality hold and withdrawal states. Food lots/batches may optionally resolve a SKU to a canonical Workspace Store product; its branch-specific on-hand balance is read-only and shown only with `operations.view`. Food lots may also optionally resolve `supplier_code` to an active canonical `operations_parties` record of type `supplier` or `both` in the same Workspace; supplier code, name and status are shown only with `operations.view`. For lot-tracked Store products, the Food Lot and Food Batch pages can additionally match `lot_reference` or `batch_reference` case-insensitively to the generic Inventory traceability lot number for that canonical product, but only across warehouses in the selected branch. The expected expiry is taken from `expires_on` for Food Lots and `best_before` for Food Batches. Each page displays a read-only count of matching trace units, physical remaining quantity, expiry range, expired-unit quantity and whether the trace expiry dates disagree with that record's expected expiry. A missing match is explicitly not treated as zero Store stock. The read model requires `operations.view`, excludes all other branches, does not subtract reservations or call the value available stock, and never creates/changes trace units, stock movements, reservations or accounting entries. Store remains authoritative for stock, reservation, sales and valuation; this workflow never posts inventory or accounting movements. Operations remains authoritative for supplier identity and procurement; the link is reference-only and never creates a supplier, purchase order, quote, receipt, payable or ledger posting. The operational report also classifies lots as expired, expiring within 7 days, expiring in 8–30 days, missing expiry or quality hold, and summarizes planned/actual/waste quantities by batch unit. It reads only the required JSON paths in the selected branch, keeps units separate and fails soft for malformed legacy date/quantity values. Lot and batch references are unique case-insensitively within their own record type and branch; editing a record rechecks the reference while excluding that same row, and identical references may exist in another branch. Food-batch intake applies the configured expiry/minimum shelf-life policy to `best_before` relative to `production_date`; transition to `produced` requires `actual_quantity`, and transition to `released` rechecks remaining shelf life and the configured quality-check reference. |
| `recycling` | Recycling | Material lot | Non-hazardous paper, cardboard, glass, plastic and common metals only. An optional `store_sku` resolves to an active canonical Store product in the same Workspace with an exact weight-unit/base-unit match; an optional `store_lot_number` resolves case-insensitively to the same product's lot-tracked Inventory identity and displays only selected-branch traceability units and physical remaining quantity. An optional `supplier_code` resolves case-insensitively to an active canonical Operations supplier/both party in the same Workspace. Product/supplier/lot fields and linked metadata require `operations.view`; the read-only product projection shows selected-branch book stock. Branch reports aggregate recorded net weight by non-hazardous material group and `kg`/`ton`, and count missing source, weigh-ticket, quality-grade and external settlement references without exposing their values or agreed rates. A separate throttled CSV exposes aggregates only, not supplier, ticket, Store SKU, lot or settlement reference values. Links and reports create no supplier/procurement/receipt/stock/settlement/Finance side effects. Dangerous materials and handling workflows are not supported. |
| `insurance_agency` | Insurance agency | Policy record | Lead, quote reference, documents, issue/active/renewal/expiry states; no insurer API, premium rating or automatic commission posting. |
| `wood_mdf` | Wood/MDF workshop | Production job | Board material, thickness/length/width, sheet count, waste, order, quote, customer approval, material issue, assembly/QC and delivery references. Optional `store_sku` resolves to an active canonical Store product in the same Workspace; the read-only linked-product projection displays only book stock from warehouses in the selected branch. The link requires `operations.view`, is excluded from generic CSV export, and does not reserve/issue/consume stock or create ledger entries. Sheet counts remain operational job quantities and are not converted to Store base units; validate the real material issue separately in Inventory. No CNC/saw command, machine configuration, cut program or toolpath is supported. |
| `distribution` | Distribution | Delivery run | Route and driver reference, stop count, order/slip/collection references, partial delivery and return states. Each delivery stop must reference a finalized sales-order number in the same tenant, Workspace and branch; the stop stores a scoped `linked_sales_order_id` foreign key and revalidates it before state transitions. The run may optionally carry a comma-, semicolon- or newline-separated order manifest, which must reconcile exactly with registered stops before dispatch; a sales order may appear only once in a run. Link and dispatch operations require `store.view`; the same boundary is applied to read projections. Users without Store view can still read ordinary Distribution runs/stops and generic reports, but order-reference fields are removed from form schemas, item detail/edit projections and CSV export; linked/unlinked order counters and manifest validity/completeness are returned as null instead of leaking order existence. The Store/Sales module remains the sole owner of the order, inventory consumption, receivables and ledger entry. No stop creates duplicate stock or accounting postings. Per-order-line fulfilment is now recorded in `industry_delivery_stop_lines`: each stop snapshots every posted product line in the Store/Sales base unit, stores exact quantities to four decimal places, and is revision/idempotency protected. Cumulative allocations across non-failed/non-cancelled stops plus already-posted Sales return quantity cannot exceed the posted line quantity; return quantities reduce the remaining and per-stop maximum delivery projections, remain read-only here, and are validated before allocations. Edits lock and revalidate the posted order and line rows. The line table's composite foreign key requires its branch to match the parent stop, and read/transition projections filter both line and stop by the selected branch and linked order. `partially_delivered` requires positive quantity at the current stop with remaining quantity; `delivered` requires aggregate deliveries plus already-posted Store/Sales return quantities to resolve every order line. Sales return quantities are read-only evidence: the workflow never creates a return, inventory movement, receivable, collection or ledger posting. Legacy aggregate-only stops remain compatible when an order has no line allocations. Collection/settlement reconciliation remains open until a supported payment, receipt-allocation and cash-shift contract is approved. No live GPS or route optimisation is claimed. |
| `stone_processing` | Stone processing | Stone job | Stone type, dimensions/area, finish, quantity and quality states. No machine-control or cutting instructions. |
| `currency_exchange` | Currency services | Exchange service case | Compliance/documentation/referral case only. Base amount, quantity, unit, currency, rate, cash account, execution and settlement fields are prohibited. No financial transaction is created. |
| `retail_trade` | 28+ specialist store profiles | Item specification; special order; measured goods; auto part; valuable item; expiry lot | Product variants, units, measurements, serial/OEM/fitment, warranty and lot references; Store owns sales, stock and financial postings. |
| `contracting_projects` | Independent, company and project-team contracting profiles | Contract record | Contract reference, milestones, progress, valuation and approval references. Project Accounting/Finance own amounts, costs, receivables and journal postings. |
| `print_service` | Print/copy centre | Print job | Paper size, colour mode, page/copy count, finishing, file and promised-date references. The branch report classifies overdue and upcoming jobs, missing/invalid promised dates, copies and page impressions by mono/colour mode using only selected JSON paths. Page impressions equal page count × copies where both are valid; missing or malformed historic values are counted separately. No customer identity, file content, price, production cost or stock effect is read or inferred; commercial charges and material consumption remain in their owning systems. |
| `hvac_service` | Heating/cooling service | Service order | Equipment reference, visit, estimate approval, technician and service status; no install or equipment-manipulation instructions. The branch report summarizes scheduled-stage overdue/upcoming visits, missing scheduled dates and missing warranty references using only status, scheduled timestamp and warranty-reference JSON path; serial, site location, technician and technical service summary are not selected. |
| `catering_service` | Catering | Catering order | Event, guest count, menu, location, delivery and food-safety check references. The branch report summarizes past-incomplete and upcoming events, planned guests and missing/invalid event or safety references using only status, event date, guest count and food-safety reference. It does not read service location or identity/contact data. Restaurant/Store/Inventory remain authoritative for sales and stock. |
| `general_service` | Other service businesses | Service case | Safe configurable service intake/schedule/progress/complete fallback for a service type without a dedicated verified process. |
| `general_manufacturing` | Factory, workshop, production unit, assembly unit, tannery and other manufacturing | Production job | Product, planned/actual quantity, waste and quality states. Detailed equipment, chemical, production recipe and regulated processes require separate review. |
| `property_agency` | Real estate agency | Property listing | Listing, visit, negotiation, reserve and close states. Contract drafting, escrow, regulated brokerage and legal workflow are not automated. |
| `hair_salon` | Hair salon | Appointment | Service/staff booking and appointment progression. Staff commissions, payroll and customer packages require further acceptance. |
| `car_wash` | Car wash | Service order | Queue, bay, service, quality check and delivery lifecycle; capacity-conflict and invoicing integrations remain open. |
| `after_sales` | After-sales service | Support case | Product/serial/warranty request, inspection, awaiting parts, repair/replacement, ready and close states. Optional `store_sku` resolves to an active canonical Store product in the same Workspace and displays its selected-branch book stock. When that product is serial-tracked and a `serial_number` is supplied, the page performs a read-only exact serial identity lookup against Inventory traceability units in selected-branch warehouses only; no match in the selected branch does not imply absence from other branches. Optional `rma_reference` captures an externally issued provider case reference; optional `rma_supplier_code` resolves to an active canonical Operations supplier/both party in the same Workspace and sets the read-only linked supplier identity. SKU, serial trace projection, RMA reference and supplier link require `operations.view`; these references never prove purchase history, customer ownership, warranty entitlement/coverage, provider acceptance or repair eligibility. Optional `require_rma_reference_and_supplier_before_replacement` defaults to false and, when enabled, blocks `ready` for replacement cases until the RMA reference and active canonical linked provider match; it records evidence only and creates no external request or warranty decision. No parts reservation or stock consumption occurs. Generic reports exclude raw SKU and RMA references. Actual supplier RMA/SLA and external warranty APIs remain open. |

## Common payload and workflow rules

- Every new record includes an opaque idempotency key (20–100 characters) and a required title; optional contact/schedule/due/quantity/unit/amount/currency base fields are validated independently from domain-specific details.
- Every domain-specific detail key must exist in the selected record schema. Unknown keys fail in the HTTP validator and again inside the domain service for non-HTTP callers.
- The initial state is always taken from the server-owned record schema; the client cannot choose an initial state.
- A state transition must exist in the server-owned `transitions` map; the client cannot invent a state or skip an approval stage.
- Stale revisions are rejected. Successful creates/transitions append an event with actor and revision.
- Generic workflow amounts do not automatically post a journal. Sales/inventory/receivable/payable/ledger effects remain in the existing authoritative module or a separately accepted domain service.
- List display is capped at 100 items per branch; the total/status counts query the full scoped dataset.

## Security and policy boundaries

- **Medical:** administrative appointment management only, no clinical data and no direct patient contact fields. No medical-treatment or diagnosis feature is enabled.
- **Sports:** class/membership administration only; no gambling or betting.
- **Recycling and manufacturing:** non-hazardous/administrative data only. No dangerous chemical, hazardous-waste, machinery or process instructions.
- **Currency:** no exchange rates, amounts, cash, execution or settlement. An actual regulated service requires licensed-provider, jurisdiction, compliance and legal review.
- **Finance:** no duplicate or automatic journals from the generic workflow layer; existing finance and project-accounting services remain authoritative.
- **Branch/tenant:** tenant, Workspace and branch are all enforced at service and database levels; branch viewer is read-only even when the member's Workspace role grants workflow management.

## Known V1 limits

The generic workflow layer is not yet a full substitute for a dedicated enterprise vertical application. It does not generally provide:
- multi-line inventory consumption/reservation and costing on each occupational work order;
- supplier/customer portal, external messaging, SMS, e-invoicing or real provider API integrations;
- advanced planner/calendar conflict detection, live GPS or route optimisation;
- configurable approval/quorum/threshold engine for every domain;
- PDF/contract/signature/document management;
- vendor-specific reports, hardware connectors or exact software-level kit parity;
- domain-specific ledger postings without a separate accounting policy and service.

These limits must remain visible in the official-source and acceptance matrices. Do not mark a domain “vendor parity complete” solely because its profile and baseline workflow exist.

## Validation gates

The workflow unit and feature test files cover schema/state graph consistency, profile binding, medical/currency/recycling safety restrictions, creation, idempotency, cross-branch/item replay rejection, revision transitions, invalid state rejection, member/branch viewer authorization and domain examples.

Authored tests have not yet been executed against the latest branch head. Before this branch is marked merge-ready, obtain:
1. exact-head full SQLite/PHPUnit and migration rollback/reapply;
2. exact-head Pint/static quality and route/OpenAPI/frontend contracts;
3. exact-head Vite production build;
4. MySQL 8.4 migration/full-suite/rollback-reapply and high-contention idempotency tests;
5. Composer/npm security audits;
6. owner WAMP and browser RTL/responsive/keyboard/accessibility acceptance.


## Distribution fulfilment visibility — 2026-12-21

- The branch-scoped Industry Workflow report includes a Distribution-specific overview for the 20 most recently updated delivery runs.
- The read model reports total runs/stops, stop links that still resolve to a finalized Store/Sales order in the same branch, open/unlinked stop counts, expected versus registered stop sequence coverage, and declared manifest validity/completeness. It also summarizes delivered, partially delivered, returned and open stops.
- The report enforces the same `store.view` permission required to create/update a stop or dispatch a run. Tenant, Workspace and selected-branch scoping is applied to both the workflow records and the joined sales-order/warehouse validation.
- It does not return sales-order numbers, customer references/contact data, driver names, payment/collection details or financial amounts. Order numbers are used only server-side to compare the persisted manifest with linked posted orders.
- The recent-run snapshot is bounded to 20 runs and 10,000 stop rows; if legacy data exceeds that bound, the UI reports that the snapshot is limited instead of claiming complete reconciliation.
- This overview is operational visibility only. It does not allocate order lines, decrement stock, change returned quantities in Store/Sales, collect payments or post ledger entries. Per-order-line fulfilment is now implemented below; actual settlement/collection reconciliation remains gated by verified payment, receipt-allocation and cash-shift contracts.


## Per-order-line Distribution fulfilment — implemented 2026-12-22

- Every delivery stop linked to a posted Store/Sales order can record the complete set of product-line allocations, including explicit zero quantities. Quantities use the order's authoritative base unit and preserve four-decimal precision.
- The service locks the posted order and its product lines, checks the current branch and order identity, rejects duplicate/out-of-order/stale revisions, and binds retries to an idempotency payload.
- Cumulative allocations across other non-failed/non-cancelled stops cap the current stop's maximum. Existing corrupt cross-stop totals above ordered quantity fail closed rather than permitting additional delivery.
- Delivery-line rows are branch-scoped to the parent stop through a composite database foreign key. Read models and transition reconciliation apply tenant/Workspace/branch/order filters to both delivery-line and parent-stop rows.
- The delivered and partially-delivered transitions reconcile per-line allocations; already-posted Sales return quantities are read but not modified. No stock, return, cash, receivable or journal posting is performed here.
- Collection/settlement reconciliation and external delivery/mobile integrations remain open.
- A dedicated `/reports/distribution-delivery-lines.csv` export is available only to users with `store.view` in the selected branch. It is bounded at 5,000 rows, formula-safe, private/no-store and includes posted order reference, line SKU/product, base-unit ordered quantity, this stop's delivery, cumulative active-stop delivery, canonical Sales return quantity and remaining quantity. Customer/driver identities, free text, prices, costs, collection amounts and payment details are excluded.


## Delivered increment — Recycling operational weight and evidence report — 2026-12-22

- Added a branch-scoped read-only report for registered Recycling material lots: recorded net weight is summed exactly by material group and `kg`/`ton`, with record counts and quality-grade totals.
- The report counts missing source references, weigh-ticket references for weighed/graded/priced/settled lots, quality grades for later-stage lots and missing external settlement evidence for settled lots. It reports incomplete/invalid records without exposing supplier identifiers, ticket/settlement reference values, agreed rates, monetary amounts or ledger data.
- Invalid groups, units and non-positive/malformed weights are excluded from weight totals and counted. Decimal arithmetic preserves four places; no unit conversion or false kg/ton aggregation is performed.
- Added regression assertions to the existing Recycling Store/supplier test for branch summary counts and exact `125.5000 kg` paper aggregation. Test source remains unexecuted pending final validation.
- Trusted Industry Pack version advanced from `1.26.17` to `1.26.18`; settings schema count remains 22.
