# Workspace Profile Route and Permission Coverage Matrix

This matrix is derived from the current `WorkspaceProfileCatalog` and server-owned `IndustryPackContributionCatalog` on the mission branch. The catalogue currently contains **15 profile definitions: 14 active manifests and one `commercial.legacy` compatibility manifest**. It records route/permission contributions only; it is **not** evidence that each business domain has full feature or vendor parity.

## Profile-to-module map

| Profile ID | Status | Primary module | Modules declared by profile | Dashboard entry | Contribution totals (unique routes / permissions / reports) | Domain status |
|---|---|---|---|---|---:|---|
| `commercial.retail` | Active | `store` | `store`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/store` | 32 / 19 / 6 | Existing store, purchasing, sales and inventory foundation; occupational product parity and complete source-to-ledger matrix remain incomplete. |
| `commercial.restaurant` | Active | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 34 / 19 / 6 | Existing restaurant ordering, recipes, dining, reservations and billing; source-to-route parity and acceptance remain incomplete. |
| `commercial.cafe` | Active | `restaurant` | `restaurant`, `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/restaurant` | 34 / 19 / 6 | Reuses the restaurant domain engine; cafe-specific workflow parity remains unverified. |
| `commercial.gaming_center` | Active | `gaming` | `gaming`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/gaming` | 23 / 14 / 7 | Dedicated Gaming Center routes/service exist; full vendor and operational acceptance remains incomplete. |
| `commercial.hotel` | Active | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 22 / 12 / 6 | Dedicated hospitality workflow exists; hotel-specific source parity remains incomplete. |
| `commercial.guest_house` | Active | `hospitality` | `hospitality`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/hospitality` | 22 / 12 / 6 | Reuses hospitality lifecycle; guest-house-specific parity remains incomplete. |
| `commercial.rental_goods` | Active | `rental` | `rental`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/rental` | 30 / 12 / 5 | Lenya Rental Goods V1 exists; exact-head CI and owner browser acceptance pending; vendor parity unverified. |
| `commercial.legacy` | Compatibility | `operations` | `operations`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/operations` | 29 / 17 / 5 | Compatibility-only profile; shared operations routes and permissions, not an active occupational pack. |
| `industrial.factory` | Active | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | 30 / 19 / 5 | Manufacturing and inventory foundations exist; formula, scrap/by-product, capacity and source parity remain incomplete. |
| `industrial.workshop` | Active | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | 30 / 19 / 5 | Reuses manufacturing domain engine; workshop-specific job/labor/workflow parity remains incomplete. |
| `industrial.production_unit` | Active | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | 30 / 19 / 5 | Reuses manufacturing domain engine; production-unit-specific source parity remains incomplete. |
| `industrial.assembly_unit` | Active | `manufacturing` | `manufacturing`, `inventory`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/manufacturing` | 30 / 19 / 5 | Reuses manufacturing domain engine; assembly-specific lifecycle and BOM parity remain incomplete. |
| `contracting.independent` | Active | `projects` | `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/projects` | 19 / 12 / 6 | Projects and project-accounting foundations exist; contractor guarantees and complete contracting parity remain incomplete. |
| `contracting.company` | Active | `projects` | `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/projects` | 19 / 12 / 6 | Reuses projects/project-accounting domain engine; company-specific contract/valuation parity remains incomplete. |
| `contracting.project_team` | Active | `projects` | `projects`, `project_accounting`, `finance`, `branches`, `members`, `reports` | `/workspaces/{workspace}/projects` | 19 / 12 / 6 | Reuses projects/project-accounting domain engine; team-specific scope and staffing parity remain incomplete. |

## Server-owned module contribution catalogue

Each module below contributes only the named routes, navigation keys, assignable permissions and report route references. The Industry Pack registry validates these declarations against Laravel's route registry and `WorkspacePermissionCatalog`; manifests cannot add arbitrary route names or permissions.

### `branches`

- Navigation: `administration`
- Routes (2): `workspaces.branches.index`, `workspaces.branch-reports.index`
- Permissions (2): `branches.view`, `branches.manage`
- Reports (1): `workspaces.branch-reports.index`

### `finance`

- Navigation: `business-finance`
- Routes (13): `workspaces.financial-accounts.index`, `workspaces.financial-reports.index`, `workspaces.budgets.index`, `workspaces.ledger.index`, `workspaces.cheques.index`, `workspaces.tax-invoices.index`, `workspaces.financial-analytics.index`, `workspaces.fixed-assets.index`, `workspaces.fixed-assets.store`, `workspaces.fixed-assets.update`, `workspaces.fixed-assets.transfer`, `workspaces.fixed-assets.transition`, `workspaces.cheques.aging`
- Permissions (6): `finance.view`, `finance.manage`, `cheques.view`, `cheques.manage`, `tax_invoices.view`, `tax_invoices.manage`
- Reports (3): `workspaces.financial-reports.index`, `workspaces.financial-analytics.index`, `workspaces.cheques.aging`

### `gaming`

- Navigation: `gaming`
- Routes (7): `workspaces.gaming.entry`, `workspaces.gaming.show`, `workspaces.gaming.sessions`, `workspaces.gaming.stations`, `workspaces.gaming.tariffs`, `workspaces.gaming.reports`, `workspaces.gaming.reports.data`
- Permissions (4): `gaming.view`, `gaming.manage`, `gaming.configuration.manage`, `gaming.payments.receive`
- Reports (2): `workspaces.gaming.reports`, `workspaces.gaming.reports.data`

### `hospitality`

- Navigation: `hospitality`
- Routes (6): `workspaces.hospitality.entry`, `workspaces.hospitality.show`, `workspaces.hospitality.reservations`, `workspaces.hospitality.folio`, `workspaces.hospitality.housekeeping`, `workspaces.hospitality.reports`
- Permissions (2): `hospitality.view`, `hospitality.manage`
- Reports (1): `workspaces.hospitality.reports`

### `inventory`

- Navigation: `operations`
- Routes (12): `workspaces.operations.dashboard`, `workspaces.operations.index`, `workspaces.procurement.index`, `workspaces.procurement.policy.update`, `workspaces.procurement.requests.store`, `workspaces.procurement.requests.update`, `workspaces.procurement.requests.submit`, `workspaces.procurement.requests.decide`, `workspaces.procurement.requests.cancel`, `workspaces.procurement.quotes.store`, `workspaces.procurement.quotes.award`, `workspaces.procurement.requests.convert`
- Permissions (7): `operations.view`, `operations.manage`, `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`
- Reports (0): none

### `manufacturing`

- Navigation: `manufacturing`
- Routes (2): `workspaces.manufacturing.index`, `workspaces.manufacturing.orders.show`
- Permissions (2): `manufacturing.view`, `manufacturing.manage`
- Reports (0): none

### `members`

- Navigation: `administration`
- Routes (1): `workspaces.members.index`
- Permissions (1): `members.view`
- Reports (0): none

### `operations`

- Navigation: `operations`
- Routes (13): `workspaces.operations.dashboard`, `workspaces.operations.index`, `workspaces.operations.parties.index`, `workspaces.procurement.index`, `workspaces.procurement.policy.update`, `workspaces.procurement.requests.store`, `workspaces.procurement.requests.update`, `workspaces.procurement.requests.submit`, `workspaces.procurement.requests.decide`, `workspaces.procurement.requests.cancel`, `workspaces.procurement.quotes.store`, `workspaces.procurement.quotes.award`, `workspaces.procurement.requests.convert`
- Permissions (7): `operations.view`, `operations.manage`, `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`
- Reports (0): none

### `project_accounting`

- Navigation: `projects`
- Routes (3): `workspaces.projects.index`, `workspaces.projects.show`, `workspaces.projects.reports.period`
- Permissions (2): `projects.view`, `projects.manage`
- Reports (1): `workspaces.projects.reports.period`

### `projects`

- Navigation: `projects`
- Routes (3): `workspaces.projects.index`, `workspaces.projects.show`, `workspaces.projects.reports.period`
- Permissions (2): `projects.view`, `projects.manage`
- Reports (1): `workspaces.projects.reports.period`

### `rental`

- Navigation: `rental`
- Routes (14): `workspaces.rental.entry`, `workspaces.rental.show`, `workspaces.rental.assets`, `workspaces.rental.bookings`, `workspaces.rental.contracts`, `workspaces.rental.assets.store`, `workspaces.rental.assets.update`, `workspaces.rental.assets.status`, `workspaces.rental.bookings.store`, `workspaces.rental.bookings.cancel`, `workspaces.rental.bookings.handover`, `workspaces.rental.contracts.return`, `workspaces.rental.contracts.deposit-refunds`, `workspaces.rental.contracts.payments`
- Permissions (2): `rental.view`, `rental.manage`
- Reports (0): none

### `reports`

- Navigation: `administration`, `business-finance`
- Routes (2): `workspaces.financial-reports.index`, `workspaces.branch-reports.index`
- Permissions (1): `reports.view`
- Reports (3): `routes`, `workspaces.financial-reports.index`, `workspaces.branch-reports.index`

### `restaurant`

- Navigation: `restaurant`
- Routes (5): `workspaces.restaurant.entry`, `workspaces.restaurant.show`, `workspaces.restaurant.menu`, `workspaces.restaurant.orders.page`, `workspaces.restaurant.reports`
- Permissions (2): `restaurant.view`, `restaurant.manage`
- Reports (1): `workspaces.restaurant.reports`

### `store`

- Navigation: `store`
- Routes (3): `workspaces.store.vertical`, `workspaces.store-catalog.index`, `workspaces.store.reports`
- Permissions (2): `store.view`, `store.manage`
- Reports (1): `workspaces.store.reports`

## Interpretation and boundaries

- `commercial.legacy` is included in registry compatibility so existing Workspaces continue resolving, but its manifest status is `compatibility`; it is not shown in the new-workspace selector, is not returned in onboarding's active pack list, and is rejected by both `StoreBusinessWorkspaceController` validation and `CreateBusinessWorkspace::execute`. Do not count it as an active occupational pack.
- Shared modules such as finance, branches, members and reports add common route and permission contributions to a profile. Their presence does not prove a vertical-specific workflow is complete.
- Multiple distinct profile IDs intentionally share one domain module: restaurant/cafe use `restaurant`; hotel/guest-house use `hospitality`; factory/workshop/production/assembly use `manufacturing`; contracting variants use `projects` and `project_accounting`.
- The pack registry currently exposes the `branches` module as optional for all existing profiles; all other profile-declared modules remain required. Do not infer extra optional kit availability from vendor category pages.
- Contribution counts are identifiers registered in the current server-side catalogue. They are not counts of screens, CRUD operations, completed acceptance criteria, or verified vendor capabilities.
- The platform manager's install/disable/upgrade lifecycle and entitlement gates are separate from the completeness of each business-domain implementation.

## Verification contract

- Registry unit tests assert the manifest keys match `WorkspaceProfileCatalog::ids()`, all 15 profile definitions are represented, exactly 14 are active, the legacy profile alone is marked `compatibility`, and all manifest permissions and route names are valid.
- `test_legacy_compatibility_profile_cannot_be_used_to_create_a_new_workspace` verifies that the legacy profile is absent from both onboarding lists and rejected at both HTTP and domain-service boundaries.
- `selectable_profiles_exclude_the_legacy_compatibility_entry` asserts that `selectableProfiles()` and `selectableIds()` return exactly the 14 non-compatibility entries.
- The route contribution catalogue is server-owned; each route is validated with Laravel's named route registry and each permission with the assignable Workspace permission catalog.
- Profile reuse must be explicit in domain acceptance. A shared module is not a separate full domain implementation.
- A profile may be marked complete only after its domain lifecycle, tenant/workspace/branch scope, role matrix, audit history, reporting and ledger effects are tested and owner acceptance is recorded.

## Remaining

1. Add exact route/permission denial tests for all mission-owned endpoints across owner/admin/manager/member/custom roles and branch-scoped users.
2. Complete feature-level mapping for existing retail, restaurant/cafe, gaming, hospitality, manufacturing and contracting workflows.
3. Complete official product-level manuals and software-level kit/edition eligibility before claiming Holoo/Spad parity.
4. Resolve or explicitly defer missing occupational domains listed in `FEATURE-GAP-MATRIX.md` (auto-service, sports, clinical/beauty, bakery, scrap/recycling, insurance, woodworking/MDF and distribution).
