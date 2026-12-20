# Workspace Profile Route and Permission Coverage Matrix

Snapshot: 2026-12-20. Derived from the server-owned WorkspaceProfileCatalog and IndustryPackContributionCatalog on the mission branch.

Current inventory: 52 profile definitions; 51 selectable/active profiles and one compatibility-only profile. 17 profiles declare a dedicated workflow domain in IndustryWorkflowCatalog. This document records actual route, navigation, permission and report references; it does not imply full vendor parity.

## Profile inventory

| Profile ID | Status | Family | Workflow domain | Primary module | Modules | Dashboard route | Routes / permissions / reports | Readiness boundary |
|---|---|---|---|---|---|---|---|---|
| commercial.retail | Selectable | commercial | — | store | store, operations, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.restaurant | Selectable | commercial | — | restaurant | restaurant, operations, finance, branches, members, reports | /workspaces/{workspace}/restaurant | 34 / 19 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| commercial.cafe | Selectable | commercial | — | restaurant | restaurant, operations, finance, branches, members, reports | /workspaces/{workspace}/restaurant | 34 / 19 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| commercial.gaming_center | Selectable | commercial | — | gaming | gaming, finance, branches, members, reports | /workspaces/{workspace}/gaming | 23 / 14 / 7 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| commercial.hotel | Selectable | commercial | — | hospitality | hospitality, finance, branches, members, reports | /workspaces/{workspace}/hospitality | 22 / 12 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| commercial.guest_house | Selectable | commercial | — | hospitality | hospitality, finance, branches, members, reports | /workspaces/{workspace}/hospitality | 22 / 12 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| commercial.rental_goods | Selectable | commercial | — | rental | rental, finance, branches, members, reports | /workspaces/{workspace}/rental | 30 / 12 / 5 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| commercial.auto_service | Selectable | commercial | auto_service | industry_workflows | industry_workflows, store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 36 / 21 / 6 | Dedicated workflow auto_service is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.sports_facility | Selectable | commercial | sports_facility | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow sports_facility is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.medical_practice | Selectable | commercial | medical_practice | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow medical_practice is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.beauty_clinic | Selectable | commercial | beauty_clinic | industry_workflows | industry_workflows, store, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 23 / 14 / 6 | Dedicated workflow beauty_clinic is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.insurance_agency | Selectable | commercial | insurance_agency | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow insurance_agency is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.distribution | Selectable | commercial | distribution | industry_workflows | industry_workflows, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 33 / 19 / 5 | Dedicated workflow distribution is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.property_agency | Selectable | commercial | property_agency | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow property_agency is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.hair_salon | Selectable | commercial | hair_salon | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow hair_salon is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.car_wash | Selectable | commercial | car_wash | industry_workflows | industry_workflows, store, inventory, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 35 / 21 / 6 | Dedicated workflow car_wash is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.after_sales | Selectable | commercial | after_sales | industry_workflows | industry_workflows, store, inventory, operations, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 36 / 21 / 6 | Dedicated workflow after_sales is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.confectionery | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.supermarket | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.iron | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.tile_ceramic | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.glass | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.paint_tools | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.building_materials | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.clothing | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.bags_shoes | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.eyewear | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.textile_trade | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.cosmetics | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.auto_parts | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.tire | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.battery | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.computer_mobile | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.home_appliances | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.electronics | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.watch | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| commercial.gold_jewelry | Selectable | commercial | — | store | store, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/store | 32 / 19 / 6 | Shared Store, Operations, Inventory and Finance foundation; occupational-specific depth is mapped in the domain matrix. |
| industrial.bakery_grains | Selectable | industrial | bakery_grains | industry_workflows | industry_workflows, manufacturing, inventory, store, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 37 / 23 / 6 | Dedicated workflow bakery_grains is present; exact-head CI and owner browser acceptance remain pending. |
| industrial.recycling | Selectable | industrial | recycling | industry_workflows | industry_workflows, operations, inventory, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 33 / 19 / 5 | Dedicated workflow recycling is present; exact-head CI and owner browser acceptance remain pending. |
| industrial.wood_mdf | Selectable | industrial | wood_mdf | industry_workflows | industry_workflows, manufacturing, inventory, store, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 37 / 23 / 6 | Dedicated workflow wood_mdf is present; exact-head CI and owner browser acceptance remain pending. |
| industrial.stone_processing | Selectable | industrial | stone_processing | manufacturing | manufacturing, inventory, operations, finance, branches, members, reports | /workspaces/{workspace}/manufacturing | 31 / 19 / 5 | Dedicated workflow stone_processing is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.currency_exchange | Selectable | commercial | currency_exchange | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow currency_exchange is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.other_services | Selectable | commercial | general_service | industry_workflows | industry_workflows, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 20 / 12 / 5 | Dedicated workflow general_service is present; exact-head CI and owner browser acceptance remain pending. |
| industrial.other_manufacturing | Selectable | industrial | general_manufacturing | industry_workflows | industry_workflows, manufacturing, inventory, finance, branches, members, reports | /workspaces/{workspace}/industry-workflows | 34 / 21 / 5 | Dedicated workflow general_manufacturing is present; exact-head CI and owner browser acceptance remain pending. |
| commercial.legacy | Compatibility | commercial | — | operations | operations, finance, branches, members, reports | /workspaces/{workspace}/operations | 29 / 17 / 5 | Compatibility for existing data; not selectable for new Workspaces. |
| industrial.factory | Selectable | industrial | — | manufacturing | manufacturing, inventory, finance, branches, members, reports | /workspaces/{workspace}/manufacturing | 30 / 19 / 5 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| industrial.workshop | Selectable | industrial | — | manufacturing | manufacturing, inventory, finance, branches, members, reports | /workspaces/{workspace}/manufacturing | 30 / 19 / 5 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| industrial.production_unit | Selectable | industrial | — | manufacturing | manufacturing, inventory, finance, branches, members, reports | /workspaces/{workspace}/manufacturing | 30 / 19 / 5 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| industrial.assembly_unit | Selectable | industrial | — | manufacturing | manufacturing, inventory, finance, branches, members, reports | /workspaces/{workspace}/manufacturing | 30 / 19 / 5 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| contracting.independent | Selectable | contracting | — | projects | projects, project_accounting, finance, branches, members, reports | /workspaces/{workspace}/projects | 19 / 12 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| contracting.company | Selectable | contracting | — | projects | projects, project_accounting, finance, branches, members, reports | /workspaces/{workspace}/projects | 19 / 12 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |
| contracting.project_team | Selectable | contracting | — | projects | projects, project_accounting, finance, branches, members, reports | /workspaces/{workspace}/projects | 19 / 12 / 6 | Shared existing modules; domain-specific workflows require separately accepted coverage. |

## Module contribution catalogue

Counts are unique identifiers from the server-owned module contribution catalogue. They include shared finance, branch, member, workflow and reporting routes as applicable; they are not counts of screens or complete business capabilities.

### branches

- Navigation (1): administration
- Routes (2): workspaces.branches.index, workspaces.branch-reports.index
- Permissions (2): branches.view, branches.manage
- Reports (1): workspaces.branch-reports.index

### finance

- Navigation (1): business-finance
- Routes (13): workspaces.financial-accounts.index, workspaces.financial-reports.index, workspaces.budgets.index, workspaces.ledger.index, workspaces.cheques.index, workspaces.tax-invoices.index, workspaces.financial-analytics.index, workspaces.fixed-assets.index, workspaces.fixed-assets.store, workspaces.fixed-assets.update, workspaces.fixed-assets.transfer, workspaces.fixed-assets.transition, workspaces.cheques.aging
- Permissions (6): finance.view, finance.manage, cheques.view, cheques.manage, tax_invoices.view, tax_invoices.manage
- Reports (3): workspaces.financial-reports.index, workspaces.financial-analytics.index, workspaces.cheques.aging

### gaming

- Navigation (1): gaming
- Routes (7): workspaces.gaming.entry, workspaces.gaming.show, workspaces.gaming.sessions, workspaces.gaming.stations, workspaces.gaming.tariffs, workspaces.gaming.reports, workspaces.gaming.reports.data
- Permissions (4): gaming.view, gaming.manage, gaming.configuration.manage, gaming.payments.receive
- Reports (2): workspaces.gaming.reports, workspaces.gaming.reports.data

### hospitality

- Navigation (1): hospitality
- Routes (6): workspaces.hospitality.entry, workspaces.hospitality.show, workspaces.hospitality.reservations, workspaces.hospitality.folio, workspaces.hospitality.housekeeping, workspaces.hospitality.reports
- Permissions (2): hospitality.view, hospitality.manage
- Reports (1): workspaces.hospitality.reports

### industry_workflows

- Navigation (1): operations
- Routes (4): workspaces.industry-workflows.entry, workspaces.industry-workflows.show, workspaces.industry-workflows.items.store, workspaces.industry-workflows.items.transition
- Permissions (2): industry_workflows.view, industry_workflows.manage
- Reports (0): none

### inventory

- Navigation (1): operations
- Routes (12): workspaces.operations.dashboard, workspaces.operations.index, workspaces.procurement.index, workspaces.procurement.policy.update, workspaces.procurement.requests.store, workspaces.procurement.requests.update, workspaces.procurement.requests.submit, workspaces.procurement.requests.decide, workspaces.procurement.requests.cancel, workspaces.procurement.quotes.store, workspaces.procurement.quotes.award, workspaces.procurement.requests.convert
- Permissions (7): operations.view, operations.manage, procurement.view, procurement.request, procurement.approve, procurement.evaluate, procurement.manage
- Reports (0): none

### manufacturing

- Navigation (1): manufacturing
- Routes (2): workspaces.manufacturing.index, workspaces.manufacturing.orders.show
- Permissions (2): manufacturing.view, manufacturing.manage
- Reports (0): none

### members

- Navigation (1): administration
- Routes (1): workspaces.members.index
- Permissions (1): members.view
- Reports (0): none

### operations

- Navigation (1): operations
- Routes (13): workspaces.operations.dashboard, workspaces.operations.index, workspaces.operations.parties.index, workspaces.procurement.index, workspaces.procurement.policy.update, workspaces.procurement.requests.store, workspaces.procurement.requests.update, workspaces.procurement.requests.submit, workspaces.procurement.requests.decide, workspaces.procurement.requests.cancel, workspaces.procurement.quotes.store, workspaces.procurement.quotes.award, workspaces.procurement.requests.convert
- Permissions (7): operations.view, operations.manage, procurement.view, procurement.request, procurement.approve, procurement.evaluate, procurement.manage
- Reports (0): none

### project_accounting

- Navigation (1): projects
- Routes (3): workspaces.projects.index, workspaces.projects.show, workspaces.projects.reports.period
- Permissions (2): projects.view, projects.manage
- Reports (1): workspaces.projects.reports.period

### projects

- Navigation (1): projects
- Routes (3): workspaces.projects.index, workspaces.projects.show, workspaces.projects.reports.period
- Permissions (2): projects.view, projects.manage
- Reports (1): workspaces.projects.reports.period

### rental

- Navigation (1): rental
- Routes (14): workspaces.rental.entry, workspaces.rental.show, workspaces.rental.assets, workspaces.rental.bookings, workspaces.rental.contracts, workspaces.rental.assets.store, workspaces.rental.assets.update, workspaces.rental.assets.status, workspaces.rental.bookings.store, workspaces.rental.bookings.cancel, workspaces.rental.bookings.handover, workspaces.rental.contracts.return, workspaces.rental.contracts.deposit-refunds, workspaces.rental.contracts.payments
- Permissions (2): rental.view, rental.manage
- Reports (0): none

### reports

- Navigation (2): administration, business-finance
- Routes (2): workspaces.financial-reports.index, workspaces.branch-reports.index
- Permissions (1): reports.view
- Reports (3): routes, workspaces.financial-reports.index, workspaces.branch-reports.index

### restaurant

- Navigation (1): restaurant
- Routes (5): workspaces.restaurant.entry, workspaces.restaurant.show, workspaces.restaurant.menu, workspaces.restaurant.orders.page, workspaces.restaurant.reports
- Permissions (2): restaurant.view, restaurant.manage
- Reports (1): workspaces.restaurant.reports

### store

- Navigation (1): store
- Routes (3): workspaces.store.vertical, workspaces.store-catalog.index, workspaces.store.reports
- Permissions (2): store.view, store.manage
- Reports (1): workspaces.store.reports

## Industry workflow domains and profile bindings

| Workflow domain | Bound profile | Core record types |
|---|---|---|
| auto_service | commercial.auto_service | service_order |
| sports_facility | commercial.sports_facility | membership, facility_booking |
| medical_practice | commercial.medical_practice | appointment |
| beauty_clinic | commercial.beauty_clinic | appointment, service_package |
| bakery_grains | industrial.bakery_grains | production_batch |
| recycling | industrial.recycling | material_lot |
| insurance_agency | commercial.insurance_agency | policy_record |
| wood_mdf | industrial.wood_mdf | production_job |
| distribution | commercial.distribution | delivery_run |
| property_agency | commercial.property_agency | property_listing |
| hair_salon | commercial.hair_salon | appointment |
| car_wash | commercial.car_wash | service_order |
| after_sales | commercial.after_sales | support_case |
| stone_processing | industrial.stone_processing | stone_job |
| currency_exchange | commercial.currency_exchange | exchange_service_case |
| general_service | commercial.other_services | service_case |
| general_manufacturing | industrial.other_manufacturing | production_job |

## Contribution and authorization invariants

- Manifest contributions are server-owned, data-only identifiers. Route names must resolve through Laravel's registered route collection and permission keys through WorkspacePermissionCatalog.
- A selected profile must support the module and the subscription must license its other required modules. industry_workflows is a profile-level workflow layer; it does not double-charge the underlying licensed modules.
- Workflow data and events are isolated by tenant, Workspace and active branch; service calls re-check membership, branch scope and workflow permissions.
- A Workspace member with view permission is read-only. Branch viewers remain read-only even when their Workspace role grants workflow management.
- Medical-practice schema is administrative appointment management only. No diagnosis, prescription, clinical note or medical-history field is defined.
- Sports workflow covers memberships and facility/class bookings only; it has no betting, odds, wager or prediction capability.
- Recycling material choices are allow-listed to paper, cardboard, glass, plastic and common non-hazardous metals. Hazardous material categories are not exposed.
- Wood/MDF and stone workflows capture order specifications and administrative progress only; no machine settings, equipment instructions or automated cutting commands are provided.
- Currency-service workflow is a compliance and referral case log only; rates, exchange execution, cash movement and settlement are prohibited at both base-payload and detail-schema boundaries until separately authorized and integrated.
- commercial.legacy remains available for compatibility resolution but is excluded from new-workspace selectors and creation-service validation.

## Verification boundaries

- Registry unit tests verify profile manifests, active/compatibility counts, selectable-profile exclusion, route-name resolution and assignable permissions.
- Workflow unit tests verify state graphs, schema fields, unknown-field rejection and the safety boundaries above.
- Workflow feature tests verify creation/idempotency/revision behavior, owner page access, cross-branch isolation, medical administrative-only data, member read-only and branch-viewer write denial.
- Exact-head CI, MySQL 8.4 concurrency, browser RTL/responsive/keyboard/accessibility and owner WAMP acceptance remain separate mandatory gates. No successful result is inferred from authored tests.
- The official APEX menu's 27 visible occupational categories are separately mapped in OCCUPATIONAL-DOMAIN-MATRIX.md. Holoo's broader 150-specialty marketing claim is not treated as 150 verified product manuals or 150 active catalog SKUs.

## Interpretation

Distinct profile IDs can intentionally reuse one shared engine. A store-focused profile is supported by Store, Operations, Inventory and Finance foundations; that is not proof of a separate bespoke module. A dedicated workflow domain is marked separately. Workflow V1 means a candidate implementation, not completed exact-head CI or full vendor parity.
