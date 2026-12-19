# Lenya Current Coverage Audit

**Audited baseline:** `development` / mission branch fork at `5025b7206f11cd52b054680de421aea2e1bd0200`.

## Workspace profile and entitlement foundation

Verified source files:
- `app/Support/Workspaces/WorkspaceProfileCatalog.php`
- `app/Support/Workspaces/WorkspaceProfileAccess.php`
- `app/Http/Middleware/EnsureWorkspaceProfileFamily.php`
- `app/Services/Workspaces/CreateBusinessWorkspace.php`
- `app/Http/Controllers/Workspaces/CreateBusinessWorkspaceController.php`
- `resources/js/pages/workspaces/create.tsx`
- `database/migrations/2026_12_13_120000_add_workspace_profiles_to_workspaces_and_organizations.php`

Observed state:
- 14 fixed profiles across 3 families: commercial (7), industrial (4), contracting (3).
- 13 canonical module identifiers: operations, store, restaurant, gaming, hospitality, manufacturing, inventory, projects, project_accounting, finance, branches, members and reports.
- Profile catalogue is hard-coded in PHP; it is not a versioned manifest registry.
- Workspace creation accepts a chosen profile and normalizes Organization business/industry/contracting fields.
- Middleware checks authentication, active tenant, workspace tenant ownership, business status, active membership, family and module support.
- Module access also checks active plan entitlements; legacy plans without a module entitlement are kept compatible.
- Existing workspace profile data is backfilled for business workspaces by the current migration.

## Verified business domains

| Domain | Source evidence in application | Current assessment |
|---|---|---|
| Store / retail | `routes/operations.php`, `routes/store-catalog.php`, store and operations pages, purchase/sales/inventory services and tests | Verified existing; still requires a feature-by-feature kit gap review. |
| Finance / accounting | `routes/business-finance.php`, `routes/advanced-finance.php`, accounting/ledger services and product help | Verified existing foundation; reconcile all source kits and cross-domain postings. |
| Payroll | `routes/payroll.php`, payroll models/services/controllers/migrations and feature tests | Verified existing domain; check industry-specific entitlements and role matrix. |
| Restaurant / cafe | `routes/restaurant.php`, restaurant models/services, recipe inventory, orders, tables, bills, reservations, waitlist and tests | Verified restaurant implementation; café-specific workflows and full acceptance still incomplete. |
| Gaming centre | `routes/gaming.php`, gaming services/models/pages and workflow tests | Verified existing domain; keep restricted activities outside the product scope. |
| Hospitality | Workspace profiles include hotel and guest house; hospitality route/pages and operations guides exist | Existing; inspect the full lifecycle and permission matrix during later stages. |
| Manufacturing | `routes/manufacturing.php`, BOMs, work centres, production orders, material consumption, outputs, scheduling, costing ledger, WIP and reversals | Verified existing substantial domain; compare formula and sector-specific requirements. |
| Project / contracting accounting | `routes/projects.php` / project-accounting controller/service/models and workflow tests | Verified existing; extend only after a requirements-to-code gap review. |

## Other platform capabilities

- Shared party/customer and product/catalogue operations exist; this is not proof of a complete CRM engagement timeline or sales-force automation.
- Purchase and sales export adapters exist in the data-exchange subsystem.
- Personal finance exists as a distinct owner-scoped vertical; do not conflate it with business general ledger.
- Tax invoice snapshot / outbox and compliance workflow code exists; do not infer that a live tax authority integration is enabled.
- Branch scoping and tenant/workspace checks are present in important vertical controllers and services; verify each domain separately.

## Missing or not found in reviewed tree

The recursive source-tree review did not identify a dedicated domain implementation for:
- auto-service repair orders and vehicle service history;
- sports-club memberships, class schedules and attendance;
- clinical appointment/room/patient-record workflows;
- rental asset reservation, contract, delivery and return lifecycle;
- insurance-policy lifecycle and renewal management;
- scrap-specific weighing, material grading and settlement workflow;
- a dedicated wood/MDF cutting/measurement and inventory workflow;
- full field-sales/distribution route planning and visit execution as an independent business domain;
- a Workspace-scoped business identity/branding aggregate and logo version/storage lifecycle;
- a generic Industry Pack manifest, registry and installation engine.

“Not found” is limited to the inspected branch tree and named sources; it is not a claim that no reusable generic component exists anywhere in the application.

## Branding audit

- `Organization` currently contains business identity/contact/legal fields.
- `Workspace` references the selected profile.
- The reviewed tree did not show a dedicated Workspace brand model, logo asset version model, private storage ownership service or branded-shell resolver.
- Therefore branding is assessed as **new implementation required**, not as a completed organization form.

## Security observations to preserve

- Tenant identity is resolved before Workspace access.
- Membership is checked for an active membership tied to the same tenant.
- Profile-family and module authorization are enforced in backend middleware, not only in UI navigation.
- Entitlement enforcement is layered with profile module allow-lists.
- These checks must remain authoritative after the pack-engine refactor.
