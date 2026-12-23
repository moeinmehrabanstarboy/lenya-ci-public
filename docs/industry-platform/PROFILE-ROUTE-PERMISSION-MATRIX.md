# Workspace Profile Route, Permission and Occupational Workflow Matrix

Snapshot: 2026-12-22. Generated from the current server-owned `WorkspaceProfileCatalog`, `IndustryPackContributionCatalog` and `IndustryWorkflowCatalog` on the mission branch.

Current inventory: 73 profile definitions; 72 selectable profiles and 1 compatibility-only profile. 65 selectable profiles declare a dedicated workflow domain across 23 registered domain definitions. This matrix records actual route, navigation, permission, report and workflow bindings; shared domain use is intentional and does not imply full vendor parity.

## Profile inventory

| Profile ID | Status | Family | Workflow domain | Primary module | Modules | Workspace entry route | Routes / permissions / reports | Coverage boundary |
|---|---|---|---|---|---|---|---|---|
| `commercial.retail` | Selectable | commercial | — | `store` | `store`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/store` | 172 / 19 / 10 | Existing store engine; no separate specialist workflow is claimed. |
| `commercial.restaurant` | Selectable | commercial | — | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 194 / 19 / 10 | Existing restaurant engine; no separate specialist workflow is claimed. |
| `commercial.cafe` | Selectable | commercial | — | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 194 / 19 / 10 | Existing restaurant engine; no separate specialist workflow is claimed. |
| `commercial.gaming_center` | Selectable | commercial | — | `gaming` | `gaming`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/gaming` | 138 / 14 / 9 | Existing gaming engine; no separate specialist workflow is claimed. |
| `commercial.hotel` | Selectable | commercial | — | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 131 / 12 / 8 | Existing hospitality engine; no separate specialist workflow is claimed. |
| `commercial.guest_house` | Selectable | commercial | — | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 131 / 12 / 8 | Existing hospitality engine; no separate specialist workflow is claimed. |
| `commercial.rental_goods` | Selectable | commercial | — | `rental` | `rental`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/rental` | 132 / 12 / 12 | Existing rental engine; no separate specialist workflow is claimed. |
| `commercial.auto_service` | Selectable | commercial | `auto_service` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Dedicated V1 workflow auto_service; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.sports_facility` | Selectable | commercial | `sports_facility` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 120 / 12 / 15 | Membership and facility/class booking only; no gambling or betting. |  |
| `commercial.medical_practice` | Selectable | commercial | `medical_practice` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 120 / 12 / 15 | Administrative appointments only; no clinical records. |  |
| `commercial.beauty_clinic` | Selectable | commercial | `beauty_clinic` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Dedicated V1 workflow beauty_clinic; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.insurance_agency` | Selectable | commercial | `insurance_agency` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 120 / 12 / 15 | Dedicated V1 workflow insurance_agency; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.distribution` | Selectable | commercial | `distribution` | `industry_workflows` | `industry_workflows`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 170 / 19 / 17 | Dedicated V1 workflow distribution; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.property_agency` | Selectable | commercial | `property_agency` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 120 / 12 / 15 | Dedicated V1 workflow property_agency; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.hair_salon` | Selectable | commercial | `hair_salon` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Dedicated V1 workflow hair_salon; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.car_wash` | Selectable | commercial | `car_wash` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 147 / 21 / 16 | Dedicated V1 workflow car_wash; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.after_sales` | Selectable | commercial | `after_sales` | `industry_workflows` | `industry_workflows`, `store`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Dedicated V1 workflow after_sales; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.confectionery` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `manufacturing`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 209 / 23 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.supermarket` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.iron` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.tile_ceramic` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.glass` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.paint_tools` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.building_materials` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.clothing` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.bags_shoes` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.eyewear` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.textile_trade` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.cosmetics` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.auto_parts` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.tire` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.battery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.computer_mobile` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.home_appliances` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.electronics` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.watch` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.gold_jewelry` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `industrial.bakery_grains` | Selectable | industrial | `bakery_grains` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 171 / 23 / 16 | Dedicated V1 workflow bakery_grains; exact-head CI and owner browser acceptance remain pending. |  |
| `industrial.recycling` | Selectable | industrial | `recycling` | `industry_workflows` | `industry_workflows`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 170 / 19 / 17 | Allow-listed non-hazardous material groups only. |  |
| `industrial.wood_mdf` | Selectable | industrial | `wood_mdf` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `store`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 171 / 23 / 16 | Administrative order/specification tracking only; no machine control. |  |
| `industrial.stone_processing` | Selectable | industrial | `stone_processing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 194 / 21 / 17 | Administrative order/specification tracking only; no machine control. |  |
| `commercial.currency_exchange` | Selectable | commercial | `currency_exchange` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 120 / 12 / 15 | Compliance/referral log only; no rates, cash, execution or settlement. |  |
| `commercial.other_services` | Selectable | commercial | `general_service` | `industry_workflows` | `industry_workflows`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 120 / 12 / 15 | Dedicated V1 workflow general_service; exact-head CI and owner browser acceptance remain pending. |  |
| `industrial.other_manufacturing` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 156 / 21 / 15 | Dedicated V1 workflow general_manufacturing; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.stationery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.bedding` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.carpet` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.protein_foods` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.safety_equipment` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.haberdashery` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.medical_supplies` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.trading_company` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.china_crystal` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.kitchenware` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.baby_goods` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.sporting_goods` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.handicrafts` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.disposable_goods` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.animal_feed` | Selectable | commercial | `retail_trade` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.butcher` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.print_copy_center` | Selectable | commercial | `print_service` | `industry_workflows` | `industry_workflows`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 170 / 19 / 17 | Dedicated V1 workflow print_service; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.heating_cooling` | Selectable | commercial | `hvac_service` | `industry_workflows` | `industry_workflows`, `inventory`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 170 / 19 / 17 | Dedicated V1 workflow hvac_service; exact-head CI and owner browser acceptance remain pending. |  |
| `industrial.tannery` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 156 / 21 / 15 | Dedicated V1 workflow general_manufacturing; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.produce_market` | Selectable | commercial | `food_retail` | `industry_workflows` | `industry_workflows`, `store`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 185 / 21 / 18 | Shared domain with server-enforced profile-specific record-type allowlist. |  |
| `commercial.catering` | Selectable | commercial | `catering_service` | `industry_workflows` | `industry_workflows`, `restaurant`, `operations`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 207 / 21 / 18 | Dedicated V1 workflow catering_service; exact-head CI and owner browser acceptance remain pending. |  |
| `commercial.legacy` | Compatibility | commercial | — | `operations` | `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/operations` | 157 / 17 / 9 | Compatibility resolution only; excluded from new Workspace creation. |
| `industrial.factory` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 156 / 21 / 15 | Dedicated V1 workflow general_manufacturing; exact-head CI and owner browser acceptance remain pending. |  |
| `industrial.workshop` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 156 / 21 / 15 | Dedicated V1 workflow general_manufacturing; exact-head CI and owner browser acceptance remain pending. |  |
| `industrial.production_unit` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 156 / 21 / 15 | Dedicated V1 workflow general_manufacturing; exact-head CI and owner browser acceptance remain pending. |  |
| `industrial.assembly_unit` | Selectable | industrial | `general_manufacturing` | `industry_workflows` | `industry_workflows`, `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 156 / 21 / 15 | Dedicated V1 workflow general_manufacturing; exact-head CI and owner browser acceptance remain pending. |  |
| `contracting.independent` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 148 / 14 / 16 | Dedicated V1 workflow contracting_projects; exact-head CI and owner browser acceptance remain pending. |  |
| `contracting.company` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 148 / 14 / 16 | Dedicated V1 workflow contracting_projects; exact-head CI and owner browser acceptance remain pending. |  |
| `contracting.project_team` | Selectable | contracting | `contracting_projects` | `industry_workflows` | `industry_workflows`, `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/industry-workflows` | 148 / 14 / 16 | Dedicated V1 workflow contracting_projects; exact-head CI and owner browser acceptance remain pending. |  |
## Registered workflow domains and record types

| Domain | Profile bindings | Record types |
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
| `retail_trade` | `commercial.iron`, `commercial.tile_ceramic`, `commercial.glass`, `commercial.paint_tools`, `commercial.building_materials`, `commercial.clothing`, `commercial.bags_shoes`, `commercial.eyewear`, `commercial.textile_trade`, `commercial.cosmetics`, `commercial.auto_parts`, `commercial.tire`, `commercial.battery`, `commercial.computer_mobile`, `commercial.home_appliances`, `commercial.electronics`, `commercial.watch`, `commercial.gold_jewelry`, `commercial.stationery`, `commercial.bedding`, `commercial.carpet`, `commercial.safety_equipment`, `commercial.haberdashery`, `commercial.medical_supplies`, `commercial.trading_company`, `commercial.china_crystal`, `commercial.kitchenware`, `commercial.baby_goods`, `commercial.sporting_goods`, `commercial.handicrafts`, `commercial.disposable_goods`, `commercial.animal_feed` | `item_specification`, `auto_part`, `valuable_item`, `expiry_lot`, `measured_goods`, `special_order`, `assembly_job` |
| `contracting_projects` | `contracting.independent`, `contracting.company`, `contracting.project_team` | `contract_record` |
| `food_retail` | `commercial.confectionery`, `commercial.supermarket`, `commercial.protein_foods`, `commercial.butcher`, `commercial.produce_market` | `food_lot`, `food_batch` |
| `print_service` | `commercial.print_copy_center` | `print_job` |
| `hvac_service` | `commercial.heating_cooling` | `service_order` |
| `catering_service` | `commercial.catering` | `catering_order` |
| `general_service` | `commercial.other_services` | `service_case` |
| `general_manufacturing` | `industrial.other_manufacturing`, `industrial.tannery`, `industrial.factory`, `industrial.workshop`, `industrial.production_unit`, `industrial.assembly_unit` | `production_job` |

## Profile-level record-type allowlists

Shared domains deliberately expose different record-type selectors per trade. The same server-owned allowlist feeds page data and service-side creation validation. This prevents a caller from posting a different occupation's workflow type by bypassing the UI.

| Profile | Allowed record types |
|---|---|
| `commercial.confectionery` | `food_lot`, `food_batch` |
| `commercial.supermarket` | `food_lot` |
| `commercial.protein_foods` | `food_lot` |
| `commercial.produce_market` | `food_lot` |
| `commercial.iron` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.tile_ceramic` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.glass` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.paint_tools` | `item_specification`, `expiry_lot`, `special_order` |
| `commercial.building_materials` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.clothing` | `item_specification`, `special_order` |
| `commercial.bags_shoes` | `item_specification`, `special_order` |
| `commercial.eyewear` | `item_specification`, `special_order` |
| `commercial.textile_trade` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.cosmetics` | `item_specification`, `expiry_lot` |
| `commercial.auto_parts` | `auto_part`, `item_specification`, `special_order` |
| `commercial.tire` | `auto_part`, `item_specification` |
| `commercial.battery` | `auto_part`, `item_specification`, `expiry_lot` |
| `commercial.computer_mobile` | `item_specification`, `special_order`, `assembly_job` |
| `commercial.home_appliances` | `item_specification`, `special_order` |
| `commercial.electronics` | `item_specification`, `special_order` |
| `commercial.watch` | `item_specification`, `valuable_item` |
| `commercial.gold_jewelry` | `valuable_item` |
| `commercial.stationery` | `item_specification`, `special_order` |
| `commercial.bedding` | `item_specification`, `special_order` |
| `commercial.carpet` | `item_specification`, `measured_goods`, `special_order` |
| `commercial.safety_equipment` | `item_specification`, `expiry_lot` |
| `commercial.haberdashery` | `item_specification`, `measured_goods` |
| `commercial.medical_supplies` | `item_specification`, `expiry_lot` |
| `commercial.trading_company` | `item_specification`, `measured_goods`, `expiry_lot`, `special_order` |
| `commercial.china_crystal` | `item_specification`, `special_order` |
| `commercial.kitchenware` | `item_specification`, `special_order` |
| `commercial.baby_goods` | `item_specification`, `special_order` |
| `commercial.sporting_goods` | `item_specification`, `special_order` |
| `commercial.handicrafts` | `item_specification`, `special_order` |
| `commercial.disposable_goods` | `item_specification`, `special_order` |
| `commercial.animal_feed` | `item_specification`, `expiry_lot` |
| `commercial.butcher` | `food_lot` |

Profiles without an explicit allowlist use all record types in their own dedicated domain. `commercial.legacy` is never selectable. Seven newly added reseller-discovered retail profiles and butcher/meat retail use only shared item/food-lot baselines; their appearance here does not imply a verified manufacturer software SKU or manual.

## Server-owned module contribution catalogue

Counts are unique identifiers from the server-owned module contribution catalogue. They include shared finance, branch, member, workflow and reporting routes as applicable; they are not counts of screens or complete business capabilities.

### `branches`

- Navigation (1): `administration`
- Routes (2): `workspaces.branches.index`, `workspaces.branch-reports.index`
- Permissions (2): `branches.view`, `branches.manage`
- Reports (1): `workspaces.branch-reports.index`

### `finance`

- Navigation (1): `business-finance`
- Routes (83): `workspaces.financial-accounts.index`, `workspaces.financial-reports.index`, `workspaces.budgets.index`, `workspaces.ledger.index`, `workspaces.cheques.index`, `workspaces.tax-invoices.index`, `workspaces.financial-analytics.index`, `workspaces.fixed-assets.index`, `workspaces.fixed-assets.export`, `workspaces.fixed-assets.store`, `workspaces.fixed-assets.update`, `workspaces.fixed-assets.transfer`, `workspaces.fixed-assets.transition`, `workspaces.fixed-assets.verify`, `workspaces.fixed-assets.stocktakes.index`, `workspaces.fixed-assets.stocktakes.store`, `workspaces.fixed-assets.stocktakes.show`, `workspaces.fixed-assets.stocktakes.export`, `workspaces.fixed-assets.stocktakes.items.update`, `workspaces.fixed-assets.stocktakes.items.resolution`, `workspaces.fixed-assets.stocktakes.complete`, `workspaces.fixed-assets.stocktakes.cancel`, `workspaces.cheques.aging`, `workspaces.cheques.print`, `workspaces.cheques.print-layout.update`, `workspaces.tax-invoices.fiscal-memories.index`, `workspaces.tax-invoices.fiscal-memories.store`, `workspaces.tax-invoices.fiscal-memories.submit-for-review`, `workspaces.tax-invoices.fiscal-memories.approve`, `workspaces.tax-invoices.fiscal-memories.credentials.store`, `workspaces.tax-invoices.fiscal-memories.credentials.approve`, `workspaces.tax-invoices.fiscal-memories.credentials.disable`, `workspaces.tax-invoices.submissions.show`, `workspaces.tax-invoices.submissions.fiscal-assignment`, `workspaces.tax-invoices.submissions.schema-approval`, `workspaces.tax-invoices.submissions.revisions.store`, `workspaces.tax-invoices.submissions.reconcile`, `workspaces.tax-invoices.submissions.internal-snapshot`, `workspaces.tax-invoices.submissions.cancel`, `workspaces.tax-invoices.sales-orders.snapshot`, `workspaces.tax-invoices.profiles.store`, `workspaces.tax-invoices.profiles.submit`, `workspaces.tax-invoices.profiles.approve-sandbox`, `workspaces.tax-invoices.profiles.reject`, `workspaces.tax-invoices.registry`, `workspaces.tax-invoices.registry.taxpayers.store`, `workspaces.tax-invoices.registry.taxpayers.verify`, `workspaces.tax-invoices.registry.memories.store`, `workspaces.tax-invoices.registry.memories.verify`, `workspaces.tax-invoices.registry.credentials.store`, `workspaces.tax-invoices.registry.credentials.activate`, `workspaces.tax-invoices.registry.credentials.revoke`, `workspaces.cheques.working-calendar.update`, `workspaces.cheques.working-calendar.overrides.store`, `workspaces.cheques.working-calendar.overrides.disable`, `workspaces.cheque-reminders.index`, `workspaces.cheque-reminders.store`, `workspaces.cheque-reminders.complete`, `workspaces.cheque-reminders.cancel`, `workspaces.cheque-reminder-inbox.read`, `workspaces.cheques.aging.export`, `workspaces.cheque-books.store`, `workspaces.cheques.store`, `workspaces.cheques.transition`, `workspaces.cheques.settle`, `workspaces.cheques.settle-allocations`, `workspaces.cheques.reverse-settlement`, `workspaces.cheques.holder`, `workspaces.financial-payables.index`, `workspaces.financial-payables.post`, `workspaces.financial-payables.payments.store`, `workspaces.financial-receivables.index`, `workspaces.financial-receivables.payments.store`, `workspaces.bank-reconciliation.index`, `workspaces.bank-reconciliation.import`, `workspaces.bank-reconciliation.match`, `workspaces.bank-reconciliation.allocate`, `workspaces.bank-reconciliation.match-cheque`, `workspaces.bank-reconciliation.ignore`, `workspaces.bank-reconciliation.restore`, `workspaces.financial-balances.index`, `workspaces.financial-balances.store`, `workspaces.financial-analytics.cash-flow.export`
- Permissions (6): `finance.view`, `finance.manage`, `cheques.view`, `cheques.manage`, `tax_invoices.view`, `tax_invoices.manage`
- Reports (9): `workspaces.financial-reports.index`, `workspaces.financial-analytics.index`, `workspaces.fixed-assets.export`, `workspaces.cheques.aging`, `workspaces.fixed-assets.stocktakes.export`, `workspaces.cheques.aging.export`, `workspaces.financial-analytics.cash-flow.export`

### `gaming`

- Navigation (1): `gaming`
- Routes (31): `workspaces.gaming.entry`, `workspaces.gaming.show`, `workspaces.gaming.sessions`, `workspaces.gaming.stations`, `workspaces.gaming.tariffs`, `workspaces.gaming.reports`, `workspaces.gaming.reports.data`, `workspaces.gaming.tariffs.store`, `workspaces.gaming.time-packages.store`, `workspaces.gaming.services.store`, `workspaces.gaming.sessions.services.store`, `workspaces.gaming.tariffs.update`, `workspaces.gaming.tariffs.status`, `workspaces.gaming.data`, `workspaces.gaming.reservations.page`, `workspaces.gaming.reservations.data`, `workspaces.gaming.reservations.store`, `workspaces.gaming.reservations.confirm`, `workspaces.gaming.reservations.status`, `workspaces.gaming.waitlist.page`, `workspaces.gaming.waitlist.data`, `workspaces.gaming.waitlist.store`, `workspaces.gaming.waitlist.status`, `workspaces.gaming.stations.store`, `workspaces.gaming.stations.update`, `workspaces.gaming.stations.status`, `workspaces.gaming.sessions.start`, `workspaces.gaming.sessions.settlement`, `workspaces.gaming.sessions.bills.payments.store`, `workspaces.gaming.sessions.results.correct`, `workspaces.gaming.sessions.end`
- Permissions (4): `gaming.view`, `gaming.manage`, `gaming.configuration.manage`, `gaming.payments.receive`
- Reports (2): `workspaces.gaming.reports`, `workspaces.gaming.reports.data`

### `hospitality`

- Navigation (1): `hospitality`
- Routes (24): `workspaces.hospitality.entry`, `workspaces.hospitality.show`, `workspaces.hospitality.reservations`, `workspaces.hospitality.folio`, `workspaces.hospitality.housekeeping`, `workspaces.hospitality.reports`, `workspaces.hospitality.data`, `workspaces.hospitality.availability`, `workspaces.hospitality.availability.calendar`, `workspaces.hospitality.reservations.create`, `workspaces.hospitality.room-types.store`, `workspaces.hospitality.rooms.store`, `workspaces.hospitality.rates.store`, `workspaces.hospitality.reservations.store`, `workspaces.hospitality.reservations.dates`, `workspaces.hospitality.reservations.cancel`, `workspaces.hospitality.reservations.deposit-refunds`, `workspaces.hospitality.reservations.check-in`, `workspaces.hospitality.stays.check-out`, `workspaces.hospitality.folio-items.store`, `workspaces.hospitality.folios.settlement`, `workspaces.hospitality.housekeeping.store`, `workspaces.hospitality.housekeeping.assignee`, `workspaces.hospitality.housekeeping.status`
- Permissions (2): `hospitality.view`, `hospitality.manage`
- Reports (1): `workspaces.hospitality.reports`

### `industry_workflows`

- Navigation (1): `operations`
- Routes (19): `workspaces.industry-workflows.entry`, `workspaces.industry-workflows.show`, `workspaces.industry-workflows.items.store`, `workspaces.industry-workflows.items.update-details`, `workspaces.industry-workflows.items.update-delivery-lines`, `workspaces.industry-workflows.items.transition`, `workspaces.industry-workflows.reports`, `workspaces.industry-workflows.reports.export`, `workspaces.industry-workflows.distribution-delivery-lines.export`, `workspaces.industry-workflows.distribution-fulfilment.export`, `workspaces.industry-workflows.recycling-evidence.export`, `workspaces.industry-workflows.after-sales-evidence.export`, `workspaces.industry-workflows.auto-service-evidence.export`, `workspaces.industry-workflows.insurance-evidence.export`, `workspaces.industry-workflows.sports-evidence.export`, `workspaces.industry-workflows.bakery-evidence.export`, `workspaces.industry-workflows.wood-mdf-evidence.export`, `workspaces.industry-workflows.medical-administration.export`, `workspaces.industry-workflows.beauty-evidence.export`
- Permissions (2): `industry_workflows.view`, `industry_workflows.manage`
- Reports (13): `workspaces.industry-workflows.reports`, `workspaces.industry-workflows.reports.export`, `workspaces.industry-workflows.distribution-delivery-lines.export`, `workspaces.industry-workflows.distribution-fulfilment.export`, `workspaces.industry-workflows.recycling-evidence.export`, `workspaces.industry-workflows.after-sales-evidence.export`, `workspaces.industry-workflows.auto-service-evidence.export`, `workspaces.industry-workflows.insurance-evidence.export`, `workspaces.industry-workflows.sports-evidence.export`, `workspaces.industry-workflows.bakery-evidence.export`, `workspaces.industry-workflows.wood-mdf-evidence.export`, `workspaces.industry-workflows.medical-administration.export`, `workspaces.industry-workflows.beauty-evidence.export`

### `inventory`

- Navigation (1): `operations`
- Routes (12): `workspaces.operations.dashboard`, `workspaces.operations.index`, `workspaces.procurement.index`, `workspaces.procurement.policy.update`, `workspaces.procurement.requests.store`, `workspaces.procurement.requests.update`, `workspaces.procurement.requests.submit`, `workspaces.procurement.requests.decide`, `workspaces.procurement.requests.cancel`, `workspaces.procurement.quotes.store`, `workspaces.procurement.quotes.award`, `workspaces.procurement.requests.convert`
- Permissions (7): `operations.view`, `operations.manage`, `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`
- Reports (0): none

### `manufacturing`

- Navigation (1): `manufacturing`
- Routes (24): `workspaces.manufacturing.index`, `workspaces.manufacturing.costing-policy.approve`, `workspaces.manufacturing.ledger-account-mappings.store`, `workspaces.manufacturing.orders.show`, `workspaces.manufacturing.work-centers.store`, `workspaces.manufacturing.work-centers.weekly-calendar.update`, `workspaces.manufacturing.work-centers.date-overrides.store`, `workspaces.manufacturing.work-centers.date-overrides.clear`, `workspaces.manufacturing.work-stations.store`, `workspaces.manufacturing.boms.store`, `workspaces.manufacturing.boms.approve`, `workspaces.manufacturing.boms.operations.store`, `workspaces.manufacturing.bom-items.alternatives.store`, `workspaces.manufacturing.orders.store`, `workspaces.manufacturing.orders.reserve`, `workspaces.manufacturing.orders.schedule`, `workspaces.manufacturing.orders.schedule.clear`, `workspaces.manufacturing.orders.transition`, `workspaces.manufacturing.orders.materials.consume`, `workspaces.manufacturing.orders.outputs.store`, `workspaces.manufacturing.orders.wip-entries.reverse`, `workspaces.manufacturing.orders.operations.status`, `workspaces.manufacturing.orders.operations.time`, `workspaces.manufacturing.orders.direct-costs.store`
- Permissions (2): `manufacturing.view`, `manufacturing.manage`
- Reports (0): none

### `members`

- Navigation (1): `administration`
- Routes (1): `workspaces.members.index`
- Permissions (1): `members.view`
- Reports (0): none

### `operations`

- Navigation (1): `operations`
- Routes (62): `workspaces.operations.dashboard`, `workspaces.operations.index`, `workspaces.operations.inventory.stocktakes.staged.index`, `workspaces.operations.inventory.stocktakes.staged.store`, `workspaces.operations.inventory.stocktakes.staged.show`, `workspaces.operations.inventory.stocktakes.staged.template`, `workspaces.operations.inventory.stocktakes.staged.import`, `workspaces.operations.inventory.stocktakes.staged.items.count`, `workspaces.operations.inventory.stocktakes.staged.rounds.complete`, `workspaces.operations.inventory.stocktakes.staged.items.approval`, `workspaces.operations.inventory.stocktakes.staged.complete`, `workspaces.operations.inventory.stocktakes.staged.cancel`, `workspaces.operations.parties.index`, `workspaces.procurement.index`, `workspaces.procurement.policy.update`, `workspaces.procurement.requests.store`, `workspaces.procurement.requests.update`, `workspaces.procurement.requests.submit`, `workspaces.procurement.requests.decide`, `workspaces.procurement.requests.cancel`, `workspaces.procurement.quotes.store`, `workspaces.procurement.quotes.award`, `workspaces.procurement.requests.convert`, `workspaces.procurement.receipts.items.inspection`, `workspaces.procurement.receipts.items.inspection.resolution`, `workspaces.operations.parties.store`, `workspaces.operations.parties.update`, `workspaces.operations.parties.status`, `workspaces.operations.units.store`, `workspaces.operations.units.update`, `workspaces.operations.units.status`, `workspaces.operations.products.store`, `workspaces.operations.products.update`, `workspaces.operations.products.status`, `workspaces.operations.products.unit-conversions.store`, `workspaces.operations.categories.store`, `workspaces.operations.categories.update`, `workspaces.operations.categories.status`, `workspaces.operations.warehouses.store`, `workspaces.operations.warehouses.update`, `workspaces.operations.warehouses.status`, `workspaces.operations.inventory.adjust`, `workspaces.operations.inventory.transfer`, `workspaces.operations.inventory.reservations.store`, `workspaces.operations.inventory.reservations.release`, `workspaces.operations.inventory.reservations.consume`, `workspaces.operations.inventory.stocktakes.staged.preview`, `workspaces.operations.inventory.stocktakes`, `workspaces.operations.purchases.store`, `workspaces.operations.purchases.receive`, `workspaces.operations.purchases.items.weight`, `workspaces.operations.purchases.return`, `workspaces.operations.sales.store`, `workspaces.operations.sales.items.weight`, `workspaces.operations.sales.post`, `workspaces.operations.pos.post`, `workspaces.operations.sales.return`, `workspaces.operations.shifts.open`, `workspaces.operations.shifts.movement`, `workspaces.operations.shifts.close`, `workspaces.procurement.reports.requests.export`, `workspaces.procurement.reports.receipt-inspections.export`
- Permissions (7): `operations.view`, `operations.manage`, `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`
- Reports (2): `workspaces.procurement.reports.requests.export`, `workspaces.procurement.reports.receipt-inspections.export`

### `permissions`

- Navigation (0): none
- Routes (0): none
- Permissions (0): none
- Reports (0): none

### `project_accounting`

- Navigation (1): `projects`
- Routes (28): `workspaces.projects.index`, `workspaces.projects.reports.period`, `workspaces.projects.show`, `workspaces.projects.store`, `workspaces.projects.contracts.store`, `workspaces.projects.contracts.revisions.store`, `workspaces.projects.contracts.revisions.approve`, `workspaces.projects.contracts.revisions.cancel`, `workspaces.projects.contracts.guarantees.store`, `workspaces.projects.guarantees.release`, `workspaces.projects.wbs-revisions.store`, `workspaces.projects.wbs-revisions.cancel`, `workspaces.projects.stages.store`, `workspaces.projects.stages.approve-weights`, `workspaces.projects.stages.update`, `workspaces.projects.progress.store`, `workspaces.projects.progress.approve`, `workspaces.projects.progress.reject`, `workspaces.projects.daily-logs.store`, `workspaces.projects.transactions.store`, `workspaces.projects.ledger-entries.allocate`, `workspaces.projects.valuations.store`, `workspaces.projects.valuations.approve`, `workspaces.projects.valuations.cancel`, `workspaces.projects.valuations.settlements.store`, `workspaces.projects.valuations.retention.release`, `workspaces.projects.documents.store`, `workspaces.projects.documents.download`
- Permissions (2): `projects.view`, `projects.manage`
- Reports (1): `workspaces.projects.reports.period`

### `projects`

- Navigation (1): `projects`
- Routes (28): `workspaces.projects.index`, `workspaces.projects.reports.period`, `workspaces.projects.show`, `workspaces.projects.store`, `workspaces.projects.contracts.store`, `workspaces.projects.contracts.revisions.store`, `workspaces.projects.contracts.revisions.approve`, `workspaces.projects.contracts.revisions.cancel`, `workspaces.projects.contracts.guarantees.store`, `workspaces.projects.guarantees.release`, `workspaces.projects.wbs-revisions.store`, `workspaces.projects.wbs-revisions.cancel`, `workspaces.projects.stages.store`, `workspaces.projects.stages.approve-weights`, `workspaces.projects.stages.update`, `workspaces.projects.progress.store`, `workspaces.projects.progress.approve`, `workspaces.projects.progress.reject`, `workspaces.projects.daily-logs.store`, `workspaces.projects.transactions.store`, `workspaces.projects.ledger-entries.allocate`, `workspaces.projects.valuations.store`, `workspaces.projects.valuations.approve`, `workspaces.projects.valuations.cancel`, `workspaces.projects.valuations.settlements.store`, `workspaces.projects.valuations.retention.release`, `workspaces.projects.documents.store`, `workspaces.projects.documents.download`
- Permissions (2): `projects.view`, `projects.manage`
- Reports (1): `workspaces.projects.reports.period`

### `rental`

- Navigation (1): `rental`
- Routes (26): `workspaces.rental.entry`, `workspaces.rental.show`, `workspaces.rental.assets`, `workspaces.rental.bookings`, `workspaces.rental.calendar`, `workspaces.rental.contracts`, `workspaces.rental.maintenance`, `workspaces.rental.reports.overdue-contracts.export`, `workspaces.rental.reports.upcoming-returns.export`, `workspaces.rental.reports.contracts.export`, `workspaces.rental.reports.utilization.export`, `workspaces.rental.reports.maintenance.export`, `workspaces.rental.contracts.print`, `workspaces.rental.maintenance.store`, `workspaces.rental.maintenance.update`, `workspaces.rental.maintenance.status`, `workspaces.rental.assets.store`, `workspaces.rental.assets.update`, `workspaces.rental.assets.status`, `workspaces.rental.assets.transfer`, `workspaces.rental.bookings.store`, `workspaces.rental.bookings.cancel`, `workspaces.rental.bookings.handover`, `workspaces.rental.contracts.return`, `workspaces.rental.contracts.deposit-refunds`, `workspaces.rental.contracts.payments`
- Permissions (2): `rental.view`, `rental.manage`
- Reports (5): `workspaces.rental.reports.overdue-contracts.export`, `workspaces.rental.reports.upcoming-returns.export`, `workspaces.rental.reports.contracts.export`, `workspaces.rental.reports.utilization.export`, `workspaces.rental.reports.maintenance.export`

### `reports`

- Navigation (2): `administration`, `business-finance`
- Routes (2): `workspaces.financial-reports.index`, `workspaces.branch-reports.index`
- Permissions (1): `reports.view`
- Reports (2): `workspaces.financial-reports.index`, `workspaces.branch-reports.index`

### `restaurant`

- Navigation (1): `restaurant`
- Routes (37): `workspaces.restaurant.entry`, `workspaces.restaurant.show`, `workspaces.restaurant.menu`, `workspaces.restaurant.orders.page`, `workspaces.restaurant.reports`, `workspaces.restaurant.data`, `workspaces.restaurant.floor`, `workspaces.restaurant.billing`, `workspaces.restaurant.kitchen.queue`, `workspaces.restaurant.kitchen.orders.status`, `workspaces.restaurant.reservations.page`, `workspaces.restaurant.reservations.data`, `workspaces.restaurant.reservations.store`, `workspaces.restaurant.reservations.confirm`, `workspaces.restaurant.reservations.status`, `workspaces.restaurant.waitlist.data`, `workspaces.restaurant.waitlist.store`, `workspaces.restaurant.waitlist.status`, `workspaces.restaurant.menu.state`, `workspaces.restaurant.menu.entities.update`, `workspaces.restaurant.menu-categories.store`, `workspaces.restaurant.menu-items.store`, `workspaces.restaurant.modifier-groups.store`, `workspaces.restaurant.modifiers.store`, `workspaces.restaurant.inventory.warehouse`, `workspaces.restaurant.menu-items.recipe.preview`, `workspaces.restaurant.menu-items.recipe`, `workspaces.restaurant.menu-items.modifier-groups.store`, `workspaces.restaurant.dining-areas.store`, `workspaces.restaurant.dining-tables.store`, `workspaces.restaurant.dining-tables.status`, `workspaces.restaurant.dining-tables.update`, `workspaces.restaurant.orders.store`, `workspaces.restaurant.orders.settlement`, `workspaces.restaurant.orders.bills.store`, `workspaces.restaurant.orders.bills.payments.store`, `workspaces.restaurant.orders.status`
- Permissions (2): `restaurant.view`, `restaurant.manage`
- Reports (1): `workspaces.restaurant.reports`

### `routes`

- Navigation (0): none
- Routes (0): none
- Permissions (0): none
- Reports (0): none

### `store`

- Navigation (1): `store`
- Routes (15): `workspaces.store.vertical`, `workspaces.store-catalog.index`, `workspaces.store.reports`, `workspaces.store-catalog.data`, `workspaces.store-catalog.products.show`, `workspaces.store-catalog.products.update`, `workspaces.store-catalog.variants.store`, `workspaces.store-catalog.variants.update`, `workspaces.store-catalog.variants.status`, `workspaces.store-catalog.price-lists.store`, `workspaces.store-catalog.price-lists.items.update`, `workspaces.store-catalog.stock-reservations.store`, `workspaces.store-catalog.stock-reservations.release`, `workspaces.store.purchase-payments.index`, `workspaces.store.purchase-payments.store`
- Permissions (2): `store.view`, `store.manage`
- Reports (1): `workspaces.store.reports`

## Authorization and safety invariants

- Only server-owned profile/module/domain definitions are executable. Client values cannot add a route, permission, record type, field or state transition.
- `industry_workflows` is a profile-level workflow layer. The active subscription must license the profile's other required modules; the layer does not duplicate-charge Store, Inventory, Finance or Manufacturing.
- Tenant, Workspace, branch and item IDs are re-resolved by the domain service. Idempotency hashes bind the create payload to tenant/Workspace/branch/domain and transition payloads to item/branch.
- Ordinary Workspace members with `industry_workflows.view` are read-only. Branch viewers cannot mutate even if their Workspace role has workflow management; an unassigned branch member cannot read branch records.
- Workflow events are immutable in the Eloquent model and by SQLite/MySQL database triggers.
- Medical Practice is administrative scheduling only: no diagnosis, prescription, clinical note, medical history or direct contact fields are accepted.
- Sports Facility is membership and booking administration only; no betting/gambling functionality is present. Sporting-goods retail is a separate profile.
- Recycling is limited to allow-listed non-hazardous materials; the system does not model hazardous materials or handling.
- Wood/MDF and stone workflows capture administrative order specifications only; no machine settings, cutting commands or toolpaths are present.
- Currency Exchange is a compliance/referral case log only; amounts, rates, cash, execution and settlement are prohibited.
- Insurance claim cases require a same-branch policy record and a report date within policy validity. Distribution delivery stops require an open same-branch run and a unique, in-range stop sequence.
- The generic workflow layer creates no journal postings. Store/Inventory/Finance/Project Accounting remain authoritative for sales, stock, payables, receivables and ledgers.
- `commercial.legacy` is present for old Workspace compatibility only, and is excluded from new Workspace onboarding.

- Shared specialist workflow routes include the read/list endpoint with validated `q`, `record_type`, `status` and bounded `page` filters; create; revision/idempotency-protected `PATCH .../items/{item}/details`; exact line-level Distribution delivery allocation; and state transition. Search is limited to title/reference (never raw details), counters remain branch-wide and unfiltered, and results use 25-item pages. Every endpoint is now included in the server-owned Industry Pack route contribution allowlist. Report endpoints are separately registered for the general safe CSV, Distribution line/fulfilment, Recycling evidence and After-sales aggregate evidence exports. These routes require active tenant/Workspace/branch scope; CSV exports are throttled, private/no-store and formula-safe where user-controlled strings are present.

## Verification boundaries

- Registry Unit tests verify 73 profile definitions, selectable/compatibility split, all 72 organization-type mappings, route-name resolution and assignable permission mapping.
- Industry Pack Registry Unit tests now contain 42 test methods, including all 72 selectable-profile organization-type mappings and complete workflow route contribution checks.
- Industry Workflow Catalog Unit tests contain 19 test methods, verifying state graphs, schema fields, profile-specific type allowlists, safe CSV allowlists and workflow catalog invariants.
- Industry Workflow Feature tests contain 82 test methods, covering creation paths for all 65 workflow-bound profiles, scheduling/resource collision guards, specialist lifecycle rules, inventory links, branch isolation, role redaction, operational reports and privacy-safe exports. These are authored tests; exact-head execution is still required.
- Exact-head CI, MySQL 8.4 concurrency, dependency audits, real-browser RTL/responsive/keyboard/accessibility and owner WAMP acceptance remain mandatory before the mission is merge-ready.
- The official APEX menu's 27 visible categories are mapped separately in `OCCUPATIONAL-DOMAIN-MATRIX.md`; additional reseller-listed categories are explicitly labelled secondary evidence. The vendor's broader 150-specialty marketing claim is not treated as 150 verified product manuals or 150 active catalog SKUs.

## Interpretation

Distinct profile IDs can intentionally reuse one shared engine. A Store-focused profile is supported by Store, Operations, Inventory and Finance foundations; that is not proof of a separate bespoke module. A dedicated workflow domain is marked separately. Workflow V1 means a candidate implementation, not completed exact-head CI or full vendor parity.


## Complete route-contribution reconciliation — 2026-12-22

- Rental module contributions now match all 26 named Rental routes and five report exports.
- Manufacturing module contributions now match all 24 named Manufacturing routes across costing policy, account mapping, work-centres/stations, BOM, scheduling, reservations, material consumption, outputs, WIP and operation time.
- Projects and Project Accounting contributions now match all 28 named Project routes across contracts/revisions/guarantees, WBS, stages/progress, daily logs/transactions, valuations/settlements/retention, documents and period report.
- Registry Unit coverage is 41 methods; Industry Workflow Catalog Unit coverage remains 19 methods; Industry Workflow Feature coverage is 82 methods. These are source method counts, not passing test results.


## Cross-cutting business-wide route contributions

- Payroll and Loyalty routes are contributed to all business Workspace manifests from the server-owned business-wide catalogue.
- Business-wide route set: 34 named routes, including all 33 Payroll endpoints and the Loyalty entry. Payroll reporting remains a report contribution.
- These routes continue to enforce their own payroll permission, tenant and domain-service checks; contribution membership does not grant data access.


## Insurance and Sports aggregate operational reports — 2026-12-22

- Insurance report counts policy/claim lifecycle stages, expiry-risk dates and evidence-reference completeness. Its projection excludes premiums, commissions, insurer and policy/claim identifiers, raw references and case details.
- Sports report counts membership validity, booking stages/date risks and attendance outcomes. It excludes member references, facility/instructor names, booking references and personal/contact data.
- Both reports are restricted to the active tenant/Workspace/branch, are exposed as count-only CSV endpoints behind the shared Industry Workflow module gate, and use throttling, UTF-8 BOM, `private, no-store`, and `nosniff`.
- Industry Workflow module now exposes 19 routes and 13 report endpoints. Registry Unit source count is 44; Workflow Feature source count is 84; Workflow Catalog Unit remains 19. These are authored source counts, not pass claims.


## Specialist aggregate report additions — 2026-12-22

- Industry Workflow now declares 19 routes and 13 report endpoints, including count-only aggregate exports for Bakery/Grains, Wood/MDF, Medical Practice administrative appointments and Beauty Clinic appointments/packages.
- All four specialist exports use the shared Workspace/branch context, workspace.module industry workflow gate, 10-per-minute throttle, UTF-8 BOM, CSV formula-prefix protection, private/no-store and nosniff.
- Medical Practice output is strictly administrative and contains no patient UUID, provider identity, appointment kind or clinical record. Beauty Clinic output excludes visitor/provider/service/package names, consent references and monetary values.


## Profile-route security gate audit — 2026-12-23

- All branch-level Restaurant routes now include `workspace.profile:commercial,restaurant`.
- All branch-level Gaming routes now include `workspace.profile:commercial,gaming`.
- All branch-level Hospitality routes now include `workspace.profile:commercial,hospitality`.
- Registry Unit regression enumerates each module's server-owned route contribution and asserts the exact expected profile middleware for every route.
