# Workspace Profile Route, Permission and Occupational Workflow Matrix

Snapshot: 2026-12-20. Generated from the current server-owned `WorkspaceProfileCatalog`, `IndustryPackContributionCatalog` and `IndustryWorkflowCatalog` on the mission branch.

Current inventory: 73 profile definitions; 72 selectable/active profiles and one compatibility-only profile. 65 profiles declare a dedicated workflow domain across 23 registered domain definitions. This matrix records actual route, navigation, permission, report and workflow bindings. It is not a statement of full third-party feature parity.

## Profile inventory

| Profile ID | Status | Family | Workflow domain | Primary module | Modules | Workspace entry route | Routes / permissions / reports | Coverage boundary |
|---|---|---|---|---|---|---|---|---|
| `commercial.retail` | Selectable | commercial | — | `store` | `store`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/store` | 32 / 19 / 6 | Uses the shared Store/Operations/Inventory/Finance engine; does not create an independent specialist workflow. |
| `commercial.restaurant` | Selectable | commercial | — | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 34 / 19 / 6 | Uses the existing dedicated restaurant engine; category-specific source parity still requires acceptance. |
| `commercial.cafe` | Selectable | commercial | — | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 34 / 19 / 6 | Uses the existing dedicated restaurant engine; category-specific source parity still requires acceptance. |
| `commercial.gaming_center` | Selectable | commercial | — | `gaming` | `gaming`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/gaming` | 23 / 14 / 7 | Uses the existing dedicated gaming engine; category-specific source parity still requires acceptance. |
| `commercial.hotel` | Selectable | commercial | — | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 22 / 12 / 6 | Uses the existing dedicated hospitality engine; category-specific source parity still requires acceptance. |
| `commercial.guest_house` | Selectable | commercial | — | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 22 / 12 / 6 | Uses the existing dedicated hospitality engine; category-specific source parity still requires acceptance. |
| `commercial.rental_goods` | Selectable | commercial | — | `rental` | `rental`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/rental` | 30 / 12 / 5 | Uses the existing dedicated rental engine; category-specific source parity still requires acceptance. |
| `commercial.auto_service` | Selectable | commercial | `auto_service` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow auto_service with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.sports_facility` | Selectable | commercial | `sports_facility` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow sports_facility with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.medical_practice` | Selectable | commercial | `medical_practice` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow medical_practice with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.beauty_clinic` | Selectable | commercial | `beauty_clinic` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow beauty_clinic with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.insurance_agency` | Selectable | commercial | `insurance_agency` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow insurance_agency with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.distribution` | Selectable | commercial | `distribution` | `industry_workflows` | `industry_workflows`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow distribution with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.property_agency` | Selectable | commercial | `property_agency` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow property_agency with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.hair_salon` | Selectable | commercial | `hair_salon` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow hair_salon with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.car_wash` | Selectable | commercial | `car_wash` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 35 / 21 / 6 | Dedicated workflow car_wash with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.after_sales` | Selectable | commercial | `after_sales` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow after_sales with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.confectionery` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `manufacturing`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 38 / 23 / 6 | Dedicated workflow food_retail with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.supermarket` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow food_retail with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.iron` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.tile_ceramic` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.glass` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.paint_tools` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.building_materials` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.clothing` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.bags_shoes` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.eyewear` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.textile_trade` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.cosmetics` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.auto_parts` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.tire` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.battery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.computer_mobile` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.home_appliances` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.electronics` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.watch` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.gold_jewelry` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.bakery_grains` | Selectable | industrial | `bakery_grains` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 37 / 23 / 6 | Dedicated workflow bakery_grains with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.recycling` | Selectable | industrial | `recycling` | `industry_workflows` | `industry_workflows`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow recycling with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.wood_mdf` | Selectable | industrial | `wood_mdf` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 37 / 23 / 6 | Dedicated workflow wood_mdf with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.stone_processing` | Selectable | industrial | `stone_processing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 35 / 21 / 5 | Dedicated workflow stone_processing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.currency_exchange` | Selectable | commercial | `currency_exchange` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow currency_exchange with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.other_services` | Selectable | commercial | `general_service` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 20 / 12 / 5 | Dedicated workflow general_service with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.other_manufacturing` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow general_manufacturing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.stationery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.bedding` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.carpet` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.protein_foods` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow food_retail with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.safety_equipment` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.haberdashery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.medical_supplies` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.trading_company` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow retail_trade with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.print_copy_center` | Selectable | commercial | `print_service` | `industry_workflows` | `industry_workflows`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow print_service with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.heating_cooling` | Selectable | commercial | `hvac_service` | `industry_workflows` | `industry_workflows`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 33 / 19 / 5 | Dedicated workflow hvac_service with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.tannery` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow general_manufacturing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.produce_market` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Dedicated workflow food_retail with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.catering` | Selectable | commercial | `catering_service` | `industry_workflows` | `industry_workflows`, `restaurant`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 38 / 21 / 6 | Dedicated workflow catering_service with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `commercial.china_crystal` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Reseller-discovered category; item specification and special-order baseline only; vendor manual/kit parity pending. |
| `commercial.kitchenware` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Reseller-discovered category; item specification and special-order baseline only; vendor manual/kit parity pending. |
| `commercial.baby_goods` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Reseller-discovered category; item specification and special-order baseline only; vendor manual/kit parity pending. |
| `commercial.sporting_goods` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Sporting-goods retail only; distinct from sports-facility membership/booking; vendor manual/kit parity pending. |
| `commercial.handicrafts` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Reseller-discovered category; item specification and special-order baseline only; provenance/consignment parity pending. |
| `commercial.disposable_goods` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Reseller-discovered category; item specification and special-order baseline only; package/barcode parity pending. |
| `commercial.animal_feed` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Reseller-discovered retail category; item and expiry-lot administration only; no veterinary or treatment workflow. |
| `commercial.butcher` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 36 / 21 / 6 | Generic food-lot receipt/expiry baseline; dedicated vendor processing/cold-chain parity not established. |
| `commercial.legacy` | Compatibility | commercial | — | `operations` | `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/operations` | 29 / 17 / 5 | Compatibility resolution only; excluded from new Workspace creation. |
| `industrial.factory` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow general_manufacturing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.workshop` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow general_manufacturing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.production_unit` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow general_manufacturing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `industrial.assembly_unit` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 34 / 21 / 5 | Dedicated workflow general_manufacturing with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `contracting.independent` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow contracting_projects with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `contracting.company` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow contracting_projects with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |
| `contracting.project_team` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 23 / 14 / 6 | Dedicated workflow contracting_projects with profile-specific record-type allowlist where applicable; exact-head CI and owner browser acceptance remain pending. |

## Profile-level record-type allowlists

The shared `retail_trade` domain is filtered server-side by selected Workspace profile. These additional profiles expose only the following record types:

| Profile | Available record types |
|---|---|
| `commercial.china_crystal`, `commercial.kitchenware`, `commercial.baby_goods`, `commercial.sporting_goods`, `commercial.handicrafts`, `commercial.disposable_goods` | `item_specification`, `special_order` |
| `commercial.animal_feed` | `item_specification`, `expiry_lot` |
| `commercial.butcher` | `food_lot` (via `food_retail`) |

The new profiles reuse the server-owned Store/Inventory/Finance stack. They are category baselines only: no dedicated kit, pricing, barcode, regulatory or vendor-manual parity is inferred. The sporting-goods profile is a shop, not a sports club or facility.

## Module contribution catalogue

Counts are unique identifiers from the server-owned module contribution catalogue. They include shared finance, branch, member, workflow and reporting routes as applicable; they are not counts of screens or complete business capabilities.

### `branches`

- Navigation (1): `administration`
- Routes (2): `workspaces.branches.index`, `workspaces.branch-reports.index`
- Permissions (2): `branches.view`, `branches.manage`
- Reports (1): `workspaces.branch-reports.index`

### `finance`

- Navigation (1): `business-finance`
- Routes (13): `workspaces.financial-accounts.index`, `workspaces.financial-reports.index`, `workspaces.budgets.index`, `workspaces.ledger.index`, `workspaces.cheques.index`, `workspaces.tax-invoices.index`, `workspaces.financial-analytics.index`, `workspaces.fixed-assets.index`, `workspaces.fixed-assets.store`, `workspaces.fixed-assets.update`, `workspaces.fixed-assets.transfer`, `workspaces.fixed-assets.transition`, `workspaces.cheques.aging`
- Permissions (6): `finance.view`, `finance.manage`, `cheques.view`, `cheques.manage`, `tax_invoices.view`, `tax_invoices.manage`
- Reports (3): `workspaces.financial-reports.index`, `workspaces.financial-analytics.index`, `workspaces.cheques.aging`

### `gaming`

- Navigation (1): `gaming`
- Routes (7): `workspaces.gaming.entry`, `workspaces.gaming.show`, `workspaces.gaming.sessions`, `workspaces.gaming.stations`, `workspaces.gaming.tariffs`, `workspaces.gaming.reports`, `workspaces.gaming.reports.data`
- Permissions (4): `gaming.view`, `gaming.manage`, `gaming.configuration.manage`, `gaming.payments.receive`
- Reports (2): `workspaces.gaming.reports`, `workspaces.gaming.reports.data`

### `hospitality`

- Navigation (1): `hospitality`
- Routes (6): `workspaces.hospitality.entry`, `workspaces.hospitality.show`, `workspaces.hospitality.reservations`, `workspaces.hospitality.folio`, `workspaces.hospitality.housekeeping`, `workspaces.hospitality.reports`
- Permissions (2): `hospitality.view`, `hospitality.manage`
- Reports (1): `workspaces.hospitality.reports`

### `industry_workflows`

- Navigation (1): `operations`
- Routes (4): `workspaces.industry-workflows.entry`, `workspaces.industry-workflows.show`, `workspaces.industry-workflows.items.store`, `workspaces.industry-workflows.items.transition`
- Permissions (2): `industry_workflows.view`, `industry_workflows.manage`
- Reports (0): none

### `inventory`

- Navigation (1): `operations`
- Routes (12): `workspaces.operations.dashboard`, `workspaces.operations.index`, `workspaces.procurement.index`, `workspaces.procurement.policy.update`, `workspaces.procurement.requests.store`, `workspaces.procurement.requests.update`, `workspaces.procurement.requests.submit`, `workspaces.procurement.requests.decide`, `workspaces.procurement.requests.cancel`, `workspaces.procurement.quotes.store`, `workspaces.procurement.quotes.award`, `workspaces.procurement.requests.convert`
- Permissions (7): `operations.view`, `operations.manage`, `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`
- Reports (0): none

### `manufacturing`

- Navigation (1): `manufacturing`
- Routes (2): `workspaces.manufacturing.index`, `workspaces.manufacturing.orders.show`
- Permissions (2): `manufacturing.view`, `manufacturing.manage`
- Reports (0): none

### `members`

- Navigation (1): `administration`
- Routes (1): `workspaces.members.index`
- Permissions (1): `members.view`
- Reports (0): none

### `operations`

- Navigation (1): `operations`
- Routes (13): `workspaces.operations.dashboard`, `workspaces.operations.index`, `workspaces.operations.parties.index`, `workspaces.procurement.index`, `workspaces.procurement.policy.update`, `workspaces.procurement.requests.store`, `workspaces.procurement.requests.update`, `workspaces.procurement.requests.submit`, `workspaces.procurement.requests.decide`, `workspaces.procurement.requests.cancel`, `workspaces.procurement.quotes.store`, `workspaces.procurement.quotes.award`, `workspaces.procurement.requests.convert`
- Permissions (7): `operations.view`, `operations.manage`, `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`
- Reports (0): none

### `project_accounting`

- Navigation (1): `projects`
- Routes (3): `workspaces.projects.index`, `workspaces.projects.show`, `workspaces.projects.reports.period`
- Permissions (2): `projects.view`, `projects.manage`
- Reports (1): `workspaces.projects.reports.period`

### `projects`

- Navigation (1): `projects`
- Routes (3): `workspaces.projects.index`, `workspaces.projects.show`, `workspaces.projects.reports.period`
- Permissions (2): `projects.view`, `projects.manage`
- Reports (1): `workspaces.projects.reports.period`

### `rental`

- Navigation (1): `rental`
- Routes (14): `workspaces.rental.entry`, `workspaces.rental.show`, `workspaces.rental.assets`, `workspaces.rental.bookings`, `workspaces.rental.contracts`, `workspaces.rental.assets.store`, `workspaces.rental.assets.update`, `workspaces.rental.assets.status`, `workspaces.rental.bookings.store`, `workspaces.rental.bookings.cancel`, `workspaces.rental.bookings.handover`, `workspaces.rental.contracts.return`, `workspaces.rental.contracts.deposit-refunds`, `workspaces.rental.contracts.payments`
- Permissions (2): `rental.view`, `rental.manage`
- Reports (0): none

### `reports`

- Navigation (2): `administration`, `business-finance`
- Routes (2): `workspaces.financial-reports.index`, `workspaces.branch-reports.index`
- Permissions (1): `reports.view`
- Reports (3): `routes`, `workspaces.financial-reports.index`, `workspaces.branch-reports.index`

### `restaurant`

- Navigation (1): `restaurant`
- Routes (5): `workspaces.restaurant.entry`, `workspaces.restaurant.show`, `workspaces.restaurant.menu`, `workspaces.restaurant.orders.page`, `workspaces.restaurant.reports`
- Permissions (2): `restaurant.view`, `restaurant.manage`
- Reports (1): `workspaces.restaurant.reports`

### `store`

- Navigation (1): `store`
- Routes (3): `workspaces.store.vertical`, `workspaces.store-catalog.index`, `workspaces.store.reports`
- Permissions (2): `store.view`, `store.manage`
- Reports (1): `workspaces.store.reports`

## Industry workflow domains and profile bindings

| Workflow domain | Bound profile | Core record types |
|---|---|---|
| `auto_service` | `commercial.auto_service` | `service_order` |
| `sports_facility` | `commercial.sports_facility` | `membership`, `facility_booking` |
| `medical_practice` | `commercial.medical_practice` | `appointment` |
| `beauty_clinic` | `commercial.beauty_clinic` | `appointment`, `service_package` |
| `bakery_grains` | `industrial.bakery_grains` | `production_batch` |
| `recycling` | `industrial.recycling` | `material_lot` |
| `insurance_agency` | `commercial.insurance_agency` | `policy_record`, `claim_case` |
| `wood_mdf` | `industrial.wood_mdf` | `production_job` |
| `distribution` | `commercial.distribution` | `delivery_run`, `delivery_stop` |
| `property_agency` | `commercial.property_agency` | `property_listing` |
| `hair_salon` | `commercial.hair_salon` | `appointment`, `service_package` |
| `car_wash` | `commercial.car_wash` | `service_order`, `wash_membership` |
| `after_sales` | `commercial.after_sales` | `support_case` |
| `stone_processing` | `industrial.stone_processing` | `stone_job` |
| `currency_exchange` | `commercial.currency_exchange` | `exchange_service_case` |
| `retail_trade` | `commercial.iron`, `commercial.tile_ceramic`, `commercial.glass`, `commercial.paint_tools`, `commercial.building_materials`, `commercial.clothing`, `commercial.bags_shoes`, `commercial.eyewear`, `commercial.textile_trade`, `commercial.cosmetics`, `commercial.auto_parts`, `commercial.tire`, `commercial.battery`, `commercial.computer_mobile`, `commercial.home_appliances`, `commercial.electronics`, `commercial.watch`, `commercial.gold_jewelry`, `commercial.stationery`, `commercial.bedding`, `commercial.carpet`, `commercial.safety_equipment`, `commercial.haberdashery`, `commercial.medical_supplies`, `commercial.trading_company`, `commercial.china_crystal` | `item_specification`, `auto_part`, `valuable_item`, `expiry_lot`, `measured_goods`, `special_order`; `assembly_job` only for `commercial.computer_mobile` |
| `contracting_projects` | `contracting.independent`, `contracting.company`, `contracting.project_team` | `contract_record` |
| `food_retail` | `commercial.confectionery`, `commercial.supermarket`, `commercial.protein_foods`, `commercial.produce_market`, `commercial.butcher` | `food_lot`; `food_batch` is exposed only for `commercial.confectionery` |
| `print_service` | `commercial.print_copy_center` | `print_job` |
| `hvac_service` | `commercial.heating_cooling` | `service_order` |
| `catering_service` | `commercial.catering` | `catering_order` |
| `general_service` | `commercial.other_services` | `service_case` |
| `general_manufacturing` | `industrial.other_manufacturing`, `industrial.tannery`, `industrial.factory`, `industrial.workshop`, `industrial.production_unit`, `industrial.assembly_unit` | `production_job` |

## Authorization, module and safety invariants

- Manifest contributions are server-owned, data-only identifiers. Route names must resolve through Laravel's registered route collection and permission keys through `WorkspacePermissionCatalog`.
- A selected profile must support the module and the subscription must license its other required modules. `industry_workflows` is a profile-level workflow layer and does not double-charge the underlying licensed modules.
- Workflow data and events are isolated by tenant, Workspace and active branch; service calls re-check membership, branch scope and workflow permissions.
- A Workspace member with view permission is read-only. Branch viewers remain read-only even when their Workspace role grants workflow management.
- Medical-practice schema is administrative appointment management only. No diagnosis, prescription, clinical note or medical-history field is defined.
- Sports workflow covers memberships and facility/class bookings only; it has no betting, odds, wager or prediction capability.
- Recycling material choices are allow-listed to paper, cardboard, glass, plastic and common non-hazardous metals. Hazardous material categories are not exposed.
- Wood/MDF and stone workflows capture order specifications and administrative progress only; no machine settings, equipment instructions or automated cutting commands are provided.
- Currency-service workflow is a compliance/referral case log only; rates, exchange execution, cash movement and settlement are not implemented. This is intentionally narrower than Holoo's currency product description.
- Insurance claim workflows record policy/claim references, documents and insurer decisions administratively; the system does not compute coverage, approve a claim or post insurer settlement.
- The confectionery profile alone exposes the extra `food_batch` workflow and licensed Manufacturing module; supermarkets and produce/protein retail do not receive that production form by default.
- The computer/mobile profile alone exposes the administrative `assembly_job` workflow; component inventory remains in Store/Inventory and no machine or hazardous-equipment controls are provided.
- `commercial.legacy` remains available for compatibility resolution but is excluded from new-workspace selectors and creation-service validation.

## Verification boundaries

- Registry Unit tests verify profile manifests, active/compatibility counts, selectable-profile exclusion, route-name resolution and assignable permissions.
- Workflow Unit tests verify state graphs, schema fields, profile-specific type allowlists, unknown-field rejection and the safety boundaries above.
- Workflow Feature tests verify creation/idempotency/revision behavior, owner page access, cross-branch isolation, medical administrative-only data, member read-only, branch-viewer write denial and create paths for all 65 workflow-bound profiles.
- Exact-head CI, MySQL 8.4 concurrency, browser RTL/responsive/keyboard/accessibility and owner WAMP acceptance remain separate mandatory gates. No successful result is inferred from authored tests.
- The official APEX menu's 27 visible occupational categories are separately mapped in [OCCUPATIONAL-DOMAIN-MATRIX.md](OCCUPATIONAL-DOMAIN-MATRIX.md); additional official product pages outside the menu are inventoried separately. The vendor's broader 150-specialty marketing claim is not treated as 150 verified product manuals or 150 active catalog SKUs.

## Interpretation

Distinct profile IDs can intentionally reuse one shared engine. A Store-focused profile is supported by Store, Operations, Inventory and Finance foundations; that is not proof of a separate bespoke module. A dedicated workflow domain is marked separately. Workflow V1 means a candidate implementation, not completed exact-head CI or full vendor parity.


## Generic occupational fallbacks

| Catch-all profile | Workspace engine | Designed scope | What it does not claim |
|---|---|---|---|
| `commercial.retail` | Store, Operations, Inventory, Finance | General trade/retail businesses without a named specialist workflow | A dedicated vertical's catalogue, kit, pricing, unit conversion or regulatory parity. |
| `commercial.other_services` | `general_service` | Open-text service category and service case lifecycle | Regulated professional service, clinical/legal/tax workflows or external-provider integration. |
| `industrial.other_manufacturing` | `general_manufacturing` | General production order, planned/actual quantity, waste and quality status | Recipe costing, detailed MRP, equipment automation or product-specific production parity. |
| Contracting profiles | Projects and Project Accounting plus `contracting_projects` | Generic project and contract administration | Jurisdiction-specific contract/guarantee obligations or automatic ledger certification. |

These fallback profiles allow new occupation types to onboard with the shared platform while a dedicated profile/domain is researched and accepted. They are intentionally labelled generic and are not represented as full specialist implementations.
