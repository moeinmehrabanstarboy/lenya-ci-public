# Lenya Industry Pack Platform

This directory contains the evidence-backed audit and implementation plan for turning Lenya's current workspace-profile catalogue into a versioned, installable Industry Pack Platform.

## Mission boundaries

- Mission branch: `feature/lenya-industry-pack-platform`
- Base: `development` at `5025b7206f11cd52b054680de421aea2e1bd0200`
- Merge destination after owner approval: `development`
- `main` is read-only for this mission.
- No merge, force-push, or branch-history rewrite is permitted without explicit authorization.
- Existing Lenya layout and design tokens remain unchanged.

## Audit baseline (2026-12-19)

At the original audit baseline, the application already had substantial business capabilities: shared store/catalogue, purchasing and sales, inventory, finance, payroll, restaurant, gaming, hospitality, manufacturing and project accounting. The profile list was initially fixed PHP configuration; this mission adds the versioned Industry Pack engine and Workspace-scoped branding/media lifecycle. The profile count and current implementation state are recorded below.

The Holoo sources distinguish among:
1. vertical software products,
2. corporate suites,
3. add-on kits whose availability depends on the selected software level,
4. external connectors and services,
5. the separate Spad product family.

These categories must not be collapsed into one universal feature list. A feature shown as an optional kit for one product is not proof that it is available for every product.

## Current profile inventory

The server-owned catalogue defines **73 profile entries: 72 selectable business profiles and one `commercial.legacy` compatibility profile**. The compatibility entry remains resolvable for existing Workspaces but is excluded from new-workspace onboarding and rejected by the Workspace creation API/service. Of the 72 selectable profiles, 65 bind to 23 server-owned workflow domains; the remaining profiles use the existing Store, Restaurant, Gaming, Hospitality or Rental engines. See the [profile-to-module route and permission matrix](PROFILE-ROUTE-PERMISSION-MATRIX.md); route contribution coverage does not itself imply complete vendor parity.

## Status vocabulary

| Status | Meaning |
|---|---|
| Verified existing | Application code, route and/or tests support the capability. |
| Existing, incomplete | A real implementation exists, but required workflows or coverage are incomplete. |
| New implementation required | No corresponding domain implementation was found in the reviewed tree. |
| Research required | Official product evidence is incomplete or ambiguous. |
| External integration required | Requires a real provider, contract, API and operational tests. |
| Legal/security gate | Must not ship before legal, privacy or security review. |

## Documents

- [Holoo source catalogue](HOLoo-SOURCE-CATALOG.md)
- [Spad capability map](SPAD-CAPABILITY-MAP.md)
- [Fixed Asset domain specification](FIXED-ASSET-DOMAIN-SPEC.md)
- [Organizational procurement domain specification](PROCUREMENT-DOMAIN-SPEC.md)
- [Feature inventory](FEATURE-INVENTORY.md)
- [Lenya current coverage](LENYA-CURRENT-COVERAGE.md)
- [Feature gap matrix](FEATURE-GAP-MATRIX.md)
- [Industry Pack architecture](INDUSTRY-PACK-ARCHITECTURE.md)
- [Branding specification](BRANDING-SPECIFICATION.md)
- [Implementation roadmap](IMPLEMENTATION-ROADMAP.md)
- [Acceptance matrix](ACCEPTANCE-MATRIX.md)
- [Rental Goods V1 domain specification](RENTAL-GOODS-DOMAIN-SPEC.md)
- [Route, permission, workflow and ledger traceability matrix](TRACEABILITY-MATRIX.md)
- [Workspace profile route and permission coverage matrix](PROFILE-ROUTE-PERMISSION-MATRIX.md)
- [Occupational domain matrix — APEX categories and standalone products](OCCUPATIONAL-DOMAIN-MATRIX.md)
- [Industry workflow domain specification](INDUSTRY-WORKFLOWS-DOMAIN-SPEC.md)
- [Acceptance matrix](ACCEPTANCE-MATRIX.md)
- [Mission checkpoint](DEVELOPMENT_CHECKPOINT.md)

## Important research limitation

This is the initial audit baseline, not a declaration that every Holoo product or every page in its catalogue has been exhausted. The store's general listing reports 60 results, but only a subset of product cards and product-specific option sets were available in the first audited page. Items without a verified official product page or a readable specification remain marked for further research.

## Official source refresh — 2026-12-19

The latest official navigation refresh is recorded in the source catalogue. The accounting category's 60 results and the all-products catalogue's 92 results are different catalogue scopes; neither is a verified count of occupational packs. The Holoo APEX menu exposes more discovery categories than the initial Store product list, and Spad now lists procurement and production subsystems alongside its core financial systems. All newly discovered category labels remain "research required" until product-level options and official manuals are reviewed.

## Spad comparison status

The detailed Spad-to-Lenya comparison is recorded in [SPAD-CAPABILITY-MAP.md](SPAD-CAPABILITY-MAP.md). It distinguishes substantial existing domains, the fixed-asset register V1 and organizational procurement V1. Exact-head SQLite, MySQL 8.4 and dependency security checks passed on `ce79ce7`; owner WAMP/browser acceptance remains outstanding. Depreciation/accounting policy and advanced procurement controls remain separate gaps. Spad product-page claims are not treated as automatic proof of parity or live integration.

## Fixed Asset delivery boundary

The first dedicated new domain is specified in [FIXED-ASSET-DOMAIN-SPEC.md](FIXED-ASSET-DOMAIN-SPEC.md). Version 1 focuses on the register, custody/location, branch-aware transfers, lifecycle and immutable audit. Depreciation and automatic journal posting remain gated behind a reviewed accounting policy; the system will not invent formulas or duplicate existing purchase postings.

## Organizational procurement delivery boundary

The V1 gap between direct purchase orders and organization-level procurement is implemented and documented in [PROCUREMENT-DOMAIN-SPEC.md](PROCUREMENT-DOMAIN-SPEC.md): department-originated requisitions, approvals, stock snapshots, supplier quote evaluation, budget commitments, controlled PO handoff, partial receipts and payable reconciliation. Consolidation, dedicated discrepancy/acceptance states, thresholds/quorum and cost-centre crosswalks remain future policy-backed gaps.

## Decision rule

Implement a business capability only when:
- its business behaviour is supported by a verified official source or a clearly stated Lenya product requirement;
- the existing Lenya implementation has been checked first;
- data ownership, accounting effects, permissions and tenant/workspace/branch scope are explicit;
- end-to-end tests cover successful and rejected workflows.

The feature inventory is a product-research catalogue, not a promise that every named third-party Holoo integration is included in Lenya.


## Rental Goods V1 delivery boundary

Rental Goods V1 is now implemented on the mission branch as a Workspace/tenant/branch-scoped workflow: rentable assets, reservations with overlap prevention, contracts, handover/return, deposit handling, late/damage settlement, balance receipt/refund and immutable events. Eight focused feature tests cover the principal lifecycle, branch isolation and ledger-backed flows. The predecessor full SQLite suite and migration rollback/reapply passed, but the latest import-order correction still needs exact-head SQLite/static/frontend, MySQL 8.4 and dependency-audit confirmation. Owner WAMP/browser RTL, responsive, keyboard, accessibility and visual acceptance remain outstanding. The public Holoo page does not yet prove the detailed software-level kit eligibility or full rental semantics, so Lenya's implementation is not described as full vendor parity.


## Occupational coverage — 2026-12-20

The shared workflow layer currently has 20 catalog Unit tests and 87 Feature tests, including a valid create path for every one of the 65 workflow-bound profiles, plus retail record-type allowlists per trade, confectionery batches, insurance claim-case, delivery-stop, salon packages, car-wash memberships and computer/mobile assembly create paths; HTTP medical-appointment privacy, UUID-only opaque references, localized select values, currency-service non-financial cases, cross-branch/item idempotency, mandatory active branch membership, same-branch insurance/distribution parent links, policy-date validation, complete delivery run/stop lifecycle and coordinated cancellation gates, schedule collision prevention on create and edit with slot release on cancellation, Auto Service bay/technician capacity conflict checks with paired start/duration fields, revisioned detail updates with immutable audit events, filtered title/reference search and paginated workflow read models, auto-service/sports/medical/beauty/bakery/recycling/insurance/MDF stage prerequisites with terminal-state edit protection and append-only event enforcement at both Eloquent and SQLite/MySQL database-trigger layers; CI exact-head results are tracked in the branch checkpoint. The mission maps all **27 visible official APEX menu categories** plus separately listed official specialist products into Lenya's Workspace profiles. The current inventory is 73 profile definitions (72 selectable plus one compatibility-only entry), with 65 workflow-bound profiles reusing 23 domain definitions. The requested domains—auto service, sports facilities, administrative medical appointments, beauty clinic, bakery/grains, non-hazardous recycling, insurance administration, wood/MDF and distribution—have V1 workflow schemas on the shared, tenant/Workspace/branch-scoped engine. Medical appointment creation is HTTP-tested with a fixed title, no contact-name/phone fields, UUID-only opaque reference, allow-listed appointment kinds and rejected free-form transition notes. Additional categories such as print/copy, HVAC, catering, property, salons, car wash, after-sales, food retail, contracting and computer/mobile assembly also have profile/domain bindings.

See [OCCUPATIONAL-DOMAIN-MATRIX.md](OCCUPATIONAL-DOMAIN-MATRIX.md) for official source links and per-category boundaries, and [INDUSTRY-WORKFLOWS-DOMAIN-SPEC.md](INDUSTRY-WORKFLOWS-DOMAIN-SPEC.md) for the shared engine, lifecycle, authorization, privacy and V1 limitations.

This is broad Lenya category support, not a claim of full vendor parity. Detailed product manuals, editions/optional kits, provider/hardware integrations, complete inventory/ledger handoffs, domain reports, exact-head CI, MySQL 8.4 concurrency and owner browser/WAMP acceptance remain open. The vendor's “150 specialist software” marketing statement is not counted as 150 individually verified products or manuals.


### Profile family validation — 2026-12-20

The 72 selectable profile definitions were structurally cross-checked against the organization-type catalogues: 59 canonical commercial business-type values, 10 industrial-type values and three contracting-type values, with no missing or conflicting family mapping. All 65 workflow-bound profiles declare `industry_workflows` as a primary module and resolve to one of the 23 registered workflow domains. This source-catalogue consistency check does not substitute for executing the Unit and Feature suites.

The current source test inventory is 44 Industry Pack Registry Unit methods, 20 Industry Workflow Catalog Unit methods, 87 Industry Workflow Feature methods, 13 Industry Pack Installation Feature methods, seven Industry Pack Management HTTP methods and five Payroll schema Feature methods. The frontend Industry Pack report contract currently contains eight Node tests. These are authored source counts, not pass results; exact-head CI remains a separate gate. Exact-head test execution remains pending.


### Generic occupation support

Beyond the 27 visible APEX menu categories and the standalone products in the source catalogue, Lenya keeps three explicit catch-all routes: general retail through `commercial.retail` and Store; general services through `commercial.other_services` and `general_service/service_case`; and general manufacturing through `industrial.other_manufacturing` and `general_manufacturing/production_job`. Contracting profiles cover generic project/contract administration. These let additional occupations work in a shared Workspace without claiming every profession already has a bespoke workflow, vendor manual or external integration.


Eight additional selectable categories have been added using shared, profile-scoped record allowlists: porcelain/crystalware, kitchenware, baby goods, sporting-goods retail, handicrafts, disposable goods, animal-feed retail and butcher/meat retail. Third-party reseller links are secondary evidence only; these profiles do not claim manufacturer SKU, manual or kit parity. Sporting-goods retail is kept distinct from sports-facility membership/booking.

### Operational settings added in 1.12.0

Workspace owners can configure data-only policies for automotive service orders, sports-facility bookings and beauty-clinic appointments. Policies are validated against server-owned schemas and enforced by the backend when records change state. Defaults preserve the prior workflow behavior.


### Operational settings expanded in 1.13.0

Wood/MDF workspaces can configure a maximum estimated-waste percentage before production planning. Recycling workspaces can require source-reference evidence before weighing allow-listed non-hazardous recyclable material lots. Both policies are enforced server-side and preserve existing behavior by default.


### Operational settings expanded in 1.14.0

Hair-salon workspaces can limit appointment duration and optionally require schedule/price references at the relevant stages. Property-agency workspaces can require visit scheduling before negotiation and a listing reference before reservation. These are operational workflow checks only; they do not calculate property values or draft legal agreements.


### Administrative medical appointment setting in 1.15.0

Medical-practice workspaces can configure the maximum duration of an administrative appointment within the domain's existing 5–480 minute range. The server checks the limit before confirmation. No patient identity, clinical notes, diagnoses, prescriptions or contact details are added.


### Operational settings expanded in 1.16.0–1.25.0

The Industry Pack now includes further optional, server-enforced controls for car washes, after-sales support, stone work, print/copy shops, HVAC service, catering, general manufacturing, contracting and insurance administration. Evidence references are checked at workflow transitions; default settings preserve existing behavior.

Insurance settings remain administrative: they can require references to insurer quotes, commission policies, policy documents, installment plans, claim documentation and insurer decisions. Lenya does not calculate underwriting, coverage, payouts or external settlements through this workflow.


## Exact-decimal production release guard — Industry Pack 1.25.1

- Generic manufacturing `actual_quantity` now uses a bounded decimal validation rule (up to four fractional places) before it can enter the shared workflow state machine.
- The configured release gate compares the stored value through `App\\Support\\Operations\\Decimal`; no PHP floating-point comparison is used.
- Zero remains a valid recorded actual output; missing, non-numeric or negative values remain blocked when the Workspace enables the requirement.
- Pack patch version updated to `1.25.1`. No schema migration or accounting posting behavior was added.
- Regression suite remains deferred to the final validation phase.

## Exact decimal inputs for Industry Pack calculations — 1.25.2

- Bakery/grains planned quantity, actual quantity and waste quantity, MDF estimated waste percentage, and stone length/width/area now explicitly validate to a maximum of four decimal places.
- These are the exact numeric inputs consumed by the shared `Decimal` calculations in bakery waste limits, MDF waste ceilings and stone measurement checks. This prevents exponent notation and excess fractional precision from reaching the decimal parser as apparently valid generic numeric input.
- The generic manufacturing actual-output gate was separately converted from floating-point comparison to exact `Decimal::compare` in 1.25.1.
- No valuation policy, stock movement, ledger posting or migration was changed. Regression tests remain deferred to final validation.


### Manufacturing module handoff in 1.26.0

General manufacturing workspaces can optionally require a completed order from Lenya's Manufacturing module before releasing a generic production job. The reference must match the same branch, product name, SKU and exact produced quantity. This is a read-only handoff; all stock and accounting effects remain in Manufacturing.

### Insurance workflow invariant correction — 1.26.1

The insurance workflow now exposes only genuinely optional Workspace policy settings for insurer quote, commission-policy and installment-plan references. Policy identity/validity, claim documentation, insurer case reference and insurer decision evidence are mandatory server-side lifecycle requirements and cannot be disabled by Workspace configuration. No underwriting, coverage, premium, claim-adjudication or payout calculation is performed.

## Manufacturing handoff strengthened — Industry Pack 1.26.2

- A generic manufacturing release now requires more than a `completed` order flag: the order's net produced quantity must still meet its planned quantity after reversals.
- The server verifies that a `manufacturing_production_outputs` row exists for that order/product/warehouse and is linked to a corresponding immutable `operations_inventory_movements` entry of type `manufacturing_output`, with matching quantity and the same order reference.
- The existing same-tenant/Workspace/branch, product name/SKU and exact produced-quantity checks remain in force.
- The new Feature fixture includes a completed order with no posted output receipt and confirms it is rejected. The positive case includes both the output row and canonical inventory movement. No additional stock movement or ledger post is created by the Industry Workflow.
- No migration was added; inventory and WIP ownership remain inside Manufacturing. Regression tests are authored but not executed pending final validation.


### Standalone inventory reservations

The inventory workspace now supports independent stock holds for active products without lot/serial tracking. Holds are branch-scoped, idempotent and event-audited; users can release them or consume them through the existing inventory movement ledger. This is operational stock allocation only and does not post accounting entries. Lot/serial reservations and identity-aware stocktake remain gated until exact trace-unit allocation is supported.

### Rental reporting coverage — V1

Rental V1 includes printable contracts and scoped CSV exports for contracts, utilization, maintenance/inspection history, overdue contracts and active returns due within seven local calendar days. Operational exports omit customer fields, free-text notes and financial values. Customer-facing booking and legal electronic-signature flows remain pending approved identity, consent, legal and payment requirements.


## Current implementation and verification snapshot — Industry Pack 1.26.28 (2026-12-30)

The trusted version is maintained in `config/industry-packs.php`: platform `1.0.0`, pack `1.26.28`. The current server-owned settings registry contains 22 schemas. Earlier version notes in this README are historical; they are not the current release identifier.

The current implementation covers 72 selectable Workspace profiles (plus the legacy compatibility definition), with 65 profiles bound to 23 shared occupational workflow domains. The server remains authoritative for profile manifests, module/route/navigation/report/permission contributions, setting schemas, tenant and branch boundaries, subscription entitlements and workflow state transitions. Workspace branding uses private, versioned assets and quota/audit controls.

The later implementation increments include privacy-minimized occupational exports and aggregate reports; Distribution run/stop lifecycle and exact base-unit order-line fulfilment linked to canonical Store/Sales orders; Auto Service parts requests handed to canonical Inventory reservation/consume/release flows; technician labour approval and branch-level capacity conflict checks; identity-aware stock reservations, staged stocktake and traceability-preserving branch transfers; and Rental and Fixed Asset operational registers/reports. These workflows deliberately leave stock, valuation, cash and journal ownership in the existing Store, Inventory, Manufacturing and Finance services.

### Exact-head CI evidence

At feature HEAD `dd72bb60bee9994ac846e8f9cbc084dba99c740b` on 2026-12-30, GitHub Actions reported:
- Security audit: **SUCCESS**.
- Industry-focused PHPUnit on SQLite: **SUCCESS**.
- Static/PHP quality, frontend contracts, OpenAPI and production build: **SUCCESS**.
- Industry-focused PHPUnit on MySQL 8.4 and migration rollback/reapply: **SUCCESS**.
- Complete Operations/Laravel MySQL suite: **IN_PROGRESS** at the last checkpoint poll.
- General `tests` workflow: **PENDING** at the last checkpoint poll.

These are exact-head CI results only; no local PHP/Composer/Node/MySQL/WAMP/browser run is claimed. A completed focused Industry workflow does not imply the complete repository suite has passed.

### Remaining release gates

Do not claim full vendor parity. Exact manufacturer manuals and edition-to-kit eligibility remain incomplete, including the Spad subsystem/document/role matrix. Owner WAMP/browser acceptance is still required for RTL, responsive layouts, keyboard/focus behavior and accessibility. Policy-dependent features remain gated: fixed-asset depreciation/tax/journal rules, alternate inventory valuation methods, consignment ownership/custody/settlement, procurement thresholds/quorum and category/cost-centre policies, insurer decisions/settlement, customer-facing Rental booking/e-signature/payment, and real provider/mobile/route integrations. These require authoritative product evidence and the owner's approved legal, accounting, privacy and provider contracts; no policy is inferred here.

PR #174 remains Draft/open/unmerged. The feature branch is intentionally isolated. Do not merge or rebase it into `development` until the owner explicitly authorizes integration and the divergent branch history is reconciled.
