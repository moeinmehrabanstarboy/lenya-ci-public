# Workspace Profile Route, Permission and Occupational Workflow Matrix

Snapshot: 2026-12-20. Generated from the current server-owned `WorkspaceProfileCatalog`, `IndustryPackContributionCatalog` and `IndustryWorkflowCatalog` on the mission branch.

Current inventory: 65 profile definitions; 64 selectable/active profiles and one compatibility-only profile. 57 profiles declare a dedicated workflow domain across 23 registered domain definitions. This matrix records actual route, navigation, permission, report and workflow bindings. It is not a statement of full third-party feature parity.

## Profile inventory

| Profile ID | Status | Family | Workflow domain | Primary module | Modules | Workspace entry route | Routes / permissions / reports | Coverage boundary |
|---|---|---|---|---|---|---|---|---|
| `commercial.retail` | Selectable | commercial | — | `store` | `store`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/store` | 32 / 19 / 6 | Uses the shared Store/Operations/Inventory/Finance engine; does not create an independent specialist workflow. |
| `commercial.restaurant` | Selectable | commercial | — | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 34 / 19 / 6 | Uses the existing restaurant engine; cafe-specific source parity needs acceptance. |
| `commercial.cafe` | Selectable | commercial | — | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 34 / 19 / 6 | Uses the existing restaurant engine; cafe-specific source parity needs acceptance. |
| `commercial.gaming_center` | Selectable | commercial | — | `gaming` | `gaming`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/gaming` | 23 / 14 / 7 | Uses an existing dedicated domain engine; source parity and acceptance gates remain in the gap matrix. |
| `commercial.hotel` | Selectable | commercial | — | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 22 / 12 / 6 | Uses an existing dedicated domain engine; source parity and acceptance gates remain in the gap matrix. |
| `commercial.guest_house` | Selectable | commercial | — | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 22 / 12 / 6 | Uses an existing dedicated domain engine; source parity and acceptance gates remain in the gap matrix. |
| `commercial.rental_goods` | Selectable | commercial | — | `rental` | `rental`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/rental` | 30 / 12 / 5 | Uses an existing dedicated domain engine; source parity and acceptance gates remain in the gap matrix. |
| `commercial.auto_service` | Selectable | commercial | `auto_service` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.sports_facility` | Selectable | commercial | `sports_facility` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.medical_practice` | Selectable | commercial | `medical_practice` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.beauty_clinic` | Selectable | commercial | `beauty_clinic` | `industry_workflows` | `industry_workflows`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.insurance_agency` | Selectable | commercial | `insurance_agency` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.distribution` | Selectable | commercial | `distribution` | `industry_workflows` | `industry_workflows`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.property_agency` | Selectable | commercial | `property_agency` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.hair_salon` | Selectable | commercial | `hair_salon` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.car_wash` | Selectable | commercial | `car_wash` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 35 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.after_sales` | Selectable | commercial | `after_sales` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.confectionery` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.supermarket` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.iron` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.tile_ceramic` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.glass` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.paint_tools` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.building_materials` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.clothing` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.bags_shoes` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.eyewear` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.textile_trade` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.cosmetics` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.auto_parts` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.tire` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.battery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.computer_mobile` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.home_appliances` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.electronics` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.watch` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.gold_jewelry` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.bakery_grains` | Selectable | industrial | `bakery_grains` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 37 / 23 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.recycling` | Selectable | industrial | `recycling` | `industry_workflows` | `industry_workflows`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.wood_mdf` | Selectable | industrial | `wood_mdf` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 37 / 23 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.stone_processing` | Selectable | industrial | `stone_processing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 35 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.currency_exchange` | Selectable | commercial | `currency_exchange` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.other_services` | Selectable | commercial | `general_service` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.other_manufacturing` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.stationery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.bedding` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.carpet` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.protein_foods` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.safety_equipment` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.haberdashery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.medical_supplies` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.trading_company` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.print_copy_center` | Selectable | commercial | `print_service` | `industry_workflows` | `industry_workflows`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.heating_cooling` | Selectable | commercial | `hvac_service` | `industry_workflows` | `industry_workflows`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.tannery` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.produce_market` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.catering` | Selectable | commercial | `catering_service` | `industry_workflows` | `industry_workflows`, `restaurant`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 38 / 21 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `commercial.legacy` | Compatibility | commercial | — | `operations` | `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/operations` | 29 / 17 / 5 | Compatibility resolution only; excluded from new Workspace creation. |
| `industrial.factory` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.workshop` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.production_unit` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `industrial.assembly_unit` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `contracting.independent` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `contracting.company` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |
| `contracting.project_team` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow schema and shared lifecycle exist; exact-head CI and browser acceptance pending. |

## Registered workflow domains and record types

| Domain | Profile bindings | Record types |
|---|---|---|
| `auto_service` | `commercial.auto_service` | `service_order` |
| `sports_facility` | `commercial.sports_facility` | `membership`, `facility_booking` |
| `medical_practice` | `commercial.medical_practice` | `appointment` |
| `beauty_clinic` | `commercial.beauty_clinic` | `appointment`, `service_package` |
| `bakery_grains` | `industrial.bakery_grains` | `production_batch` |
| `recycling` | `industrial.recycling` | `material_lot` |
| `insurance_agency` | `commercial.insurance_agency` | `policy_record` |
| `wood_mdf` | `industrial.wood_mdf` | `production_job` |
| `distribution` | `commercial.distribution` | `delivery_run` |
| `property_agency` | `commercial.property_agency` | `property_listing` |
| `hair_salon` | `commercial.hair_salon` | `appointment` |
| `car_wash` | `commercial.car_wash` | `service_order` |
| `after_sales` | `commercial.after_sales` | `support_case` |
| `stone_processing` | `industrial.stone_processing` | `stone_job` |
| `currency_exchange` | `commercial.currency_exchange` | `exchange_service_case` |
| `retail_trade` | `commercial.iron`, `commercial.tile_ceramic`, `commercial.glass`, `commercial.paint_tools`, `commercial.building_materials`, `commercial.clothing`, `commercial.bags_shoes`, `commercial.eyewear`, `commercial.textile_trade`, `commercial.cosmetics`, `commercial.auto_parts`, `commercial.tire`, `commercial.battery`, `commercial.computer_mobile`, `commercial.home_appliances`, `commercial.electronics`, `commercial.watch`, `commercial.gold_jewelry`, `commercial.stationery`, `commercial.bedding`, `commercial.carpet`, `commercial.safety_equipment`, `commercial.haberdashery`, `commercial.medical_supplies`, `commercial.trading_company` | `item_specification`, `auto_part`, `valuable_item`, `expiry_lot`, `measured_goods`, `special_order` |
| `contracting_projects` | `contracting.independent`, `contracting.company`, `contracting.project_team` | `contract_record` |
| `food_retail` | `commercial.confectionery`, `commercial.supermarket`, `commercial.protein_foods`, `commercial.produce_market` | `food_lot` |
| `print_service` | `commercial.print_copy_center` | `print_job` |
| `hvac_service` | `commercial.heating_cooling` | `service_order` |
| `catering_service` | `commercial.catering` | `catering_order` |
| `general_service` | `commercial.other_services` | `service_case` |
| `general_manufacturing` | `industrial.other_manufacturing`, `industrial.tannery`, `industrial.factory`, `industrial.workshop`, `industrial.production_unit`, `industrial.assembly_unit` | `production_job` |

## Retail profile record-type allowlists

The shared `retail_trade` domain does not expose every record type to every shop. The server filters the available record-type selector by the selected Workspace profile before both page rendering and service validation. This avoids irrelevant records (for example, automotive-parts cases inside a clothing Workspace).

| Profile(s) | Available record types |
|---|---|
| `commercial.iron`, `commercial.tile_ceramic`, `commercial.glass`, `commercial.building_materials` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.paint_tools` | `item_specification`, `expiry_lot`, `special_order` |
| `commercial.clothing`, `commercial.bags_shoes`, `commercial.eyewear` | `item_specification`, `special_order` |
| `commercial.textile_trade` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.cosmetics` | `item_specification`, `expiry_lot` |
| `commercial.auto_parts` | `auto_part`, `item_specification`, `special_order` |
| `commercial.tire` | `auto_part`, `item_specification` |
| `commercial.battery` | `auto_part`, `item_specification`, `expiry_lot` |
| `commercial.computer_mobile`, `commercial.home_appliances`, `commercial.electronics` | `item_specification`, `special_order` |
| `commercial.watch` | `item_specification`, `valuable_item` |
| `commercial.gold_jewelry` | `valuable_item` |
| `commercial.stationery`, `commercial.bedding` | `item_specification`, `special_order` |
| `commercial.carpet` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.safety_equipment` | `item_specification`, `expiry_lot` |
| `commercial.haberdashery` | `item_specification`, `measured_goods` |
| `commercial.medical_supplies` | `item_specification`, `expiry_lot` (general product/expiry records only; no patient, prescription or controlled-medication workflow) |
| `commercial.trading_company` | `item_specification`, `measured_goods`, `expiry_lot`, `special_order` |

These are server-owned allowlists; the browser cannot add a record type. Any type not on the selected profile allowlist is rejected by the workflow service even when the caller bypasses the HTTP controller.

## Server-owned module contribution catalogue

The following counts are unique contribution identifiers per module, not numbers of independent screens or fully implemented business features.

### `branches`

- Navigation (1): administration
- Routes (2): workspaces.branches.index, workspaces.branch-reports.index
- Permissions (2): branches.view, branches.manage
- Reports (1): workspaces.branch-reports.index

### `finance`

- Navigation (1): business-finance
- Routes (13): workspaces.financial-accounts.index, workspaces.financial-reports.index, workspaces.budgets.index, workspaces.ledger.index, workspaces.cheques.index, workspaces.tax-invoices.index, workspaces.financial-analytics.index, workspaces.fixed-assets.index, workspaces.fixed-assets.store, workspaces.fixed-assets.update, workspaces.fixed-assets.transfer, workspaces.fixed-assets.transition, workspaces.cheques.aging
- Permissions (6): finance.view, finance.manage, cheques.view, cheques.manage, tax_invoices.view, tax_invoices.manage
- Reports (3): workspaces.financial-reports.index, workspaces.financial-analytics.index, workspaces.cheques.aging

### `gaming`

- Navigation (1): gaming
- Routes (7): workspaces.gaming.entry, workspaces.gaming.show, workspaces.gaming.sessions, workspaces.gaming.stations, workspaces.gaming.tariffs, workspaces.gaming.reports, workspaces.gaming.reports.data
- Permissions (4): gaming.view, gaming.manage, gaming.configuration.manage, gaming.payments.receive
- Reports (2): workspaces.gaming.reports, workspaces.gaming.reports.data

### `hospitality`

- Navigation (1): hospitality
- Routes (6): workspaces.hospitality.entry, workspaces.hospitality.show, workspaces.hospitality.reservations, workspaces.hospitality.folio, workspaces.hospitality.housekeeping, workspaces.hospitality.reports
- Permissions (2): hospitality.view, hospitality.manage
- Reports (1): workspaces.hospitality.reports

### `industry_workflows`

- Navigation (1): operations
- Routes (4): workspaces.industry-workflows.entry, workspaces.industry-workflows.show, workspaces.industry-workflows.items.store, workspaces.industry-workflows.items.transition
- Permissions (2): industry_workflows.view, industry_workflows.manage
- Reports (0): none

### `inventory`

- Navigation (1): operations
- Routes (12): workspaces.operations.dashboard, workspaces.operations.index, workspaces.procurement.index, workspaces.procurement.policy.update, workspaces.procurement.requests.store, workspaces.procurement.requests.update, workspaces.procurement.requests.submit, workspaces.procurement.requests.decide, workspaces.procurement.requests.cancel, workspaces.procurement.quotes.store, workspaces.procurement.quotes.award, workspaces.procurement.requests.convert
- Permissions (7): operations.view, operations.manage, procurement.view, procurement.request, procurement.approve, procurement.evaluate, procurement.manage
- Reports (0): none

### `manufacturing`

- Navigation (1): manufacturing
- Routes (2): workspaces.manufacturing.index, workspaces.manufacturing.orders.show
- Permissions (2): manufacturing.view, manufacturing.manage
- Reports (0): none

### `members`

- Navigation (1): administration
- Routes (1): workspaces.members.index
- Permissions (1): members.view
- Reports (0): none

### `operations`

- Navigation (1): operations
- Routes (13): workspaces.operations.dashboard, workspaces.operations.index, workspaces.operations.parties.index, workspaces.procurement.index, workspaces.procurement.policy.update, workspaces.procurement.requests.store, workspaces.procurement.requests.update, workspaces.procurement.requests.submit, workspaces.procurement.requests.decide, workspaces.procurement.requests.cancel, workspaces.procurement.quotes.store, workspaces.procurement.quotes.award, workspaces.procurement.requests.convert
- Permissions (7): operations.view, operations.manage, procurement.view, procurement.request, procurement.approve, procurement.evaluate, procurement.manage
- Reports (0): none

### `project_accounting`

- Navigation (1): projects
- Routes (3): workspaces.projects.index, workspaces.projects.show, workspaces.projects.reports.period
- Permissions (2): projects.view, projects.manage
- Reports (1): workspaces.projects.reports.period

### `projects`

- Navigation (1): projects
- Routes (3): workspaces.projects.index, workspaces.projects.show, workspaces.projects.reports.period
- Permissions (2): projects.view, projects.manage
- Reports (1): workspaces.projects.reports.period

### `rental`

- Navigation (1): rental
- Routes (14): workspaces.rental.entry, workspaces.rental.show, workspaces.rental.assets, workspaces.rental.bookings, workspaces.rental.contracts, workspaces.rental.assets.store, workspaces.rental.assets.update, workspaces.rental.assets.status, workspaces.rental.bookings.store, workspaces.rental.bookings.cancel, workspaces.rental.bookings.handover, workspaces.rental.contracts.return, workspaces.rental.contracts.deposit-refunds, workspaces.rental.contracts.payments
- Permissions (2): rental.view, rental.manage
- Reports (0): none

### `reports`

- Navigation (2): administration, business-finance
- Routes (2): workspaces.financial-reports.index, workspaces.branch-reports.index
- Permissions (1): reports.view
- Reports (3): routes, workspaces.financial-reports.index, workspaces.branch-reports.index

### `restaurant`

- Navigation (1): restaurant
- Routes (5): workspaces.restaurant.entry, workspaces.restaurant.show, workspaces.restaurant.menu, workspaces.restaurant.orders.page, workspaces.restaurant.reports
- Permissions (2): restaurant.view, restaurant.manage
- Reports (1): workspaces.restaurant.reports

### `store`

- Navigation (1): store
- Routes (3): workspaces.store.vertical, workspaces.store-catalog.index, workspaces.store.reports
- Permissions (2): store.view, store.manage
- Reports (1): workspaces.store.reports

## Authorization and safety invariants

- Only server-owned profile/module/domain definitions are executable. Client values cannot add a route, permission, record type, field or state transition.
- `industry_workflows` is a profile-level workflow layer. The active subscription must license the profile's other required modules; the layer does not duplicate-charge Store, Inventory, Finance or Manufacturing.
- Tenant, Workspace, branch and item IDs are re-resolved by the domain service. Idempotency hashes bind the create payload to tenant/Workspace/branch/domain and transition payloads to item/branch.
- Ordinary Workspace members with `industry_workflows.view` are read-only. Branch viewers cannot mutate even if their Workspace role has workflow management.
- Medical Practice is administrative scheduling only: no diagnosis, prescription, clinical note, medical history or direct contact fields are accepted.
- Sports Facility is membership and booking administration only; no betting/gambling functionality is present.
- Recycling is limited to allow-listed non-hazardous materials; the system does not model hazardous materials or handling.
- Wood/MDF and stone workflows capture administrative order specifications only; no machine settings, cutting commands or toolpaths are present.
- Currency Exchange is a compliance/referral case log only; amounts, rates, cash, execution and settlement are prohibited.
- The generic workflow layer creates no journal postings. Store/Inventory/Finance/Project Accounting remain authoritative for sales, stock, payables, receivables and ledgers.
- `commercial.legacy` is present for old Workspace compatibility only, and is excluded from new Workspace onboarding.

## Verification boundaries

- Registry tests verify every profile manifest, active/compatibility split, selectable profile exclusion, route-name resolution and assignable permission mapping.
- Workflow unit tests verify state graphs, schema fields, profile/domain mapping and explicit data/safety boundaries.
- Workflow feature tests verify creation/idempotency/revision behavior, cross-branch/item replay rejection, tenant/branch isolation, medical data minimization, read-only member and branch-viewer denial.
- The official APEX menu's 27 visible categories are mapped separately in `OCCUPATIONAL-DOMAIN-MATRIX.md`; standalone official product pages beyond the menu are also recorded there.
- Exact-head CI, MySQL 8.4 concurrency, dependency audits, real-browser RTL/responsive/keyboard/accessibility and owner WAMP acceptance remain mandatory before the mission is merge-ready.
