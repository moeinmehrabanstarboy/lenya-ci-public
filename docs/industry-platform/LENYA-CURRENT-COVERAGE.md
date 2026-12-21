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
- The 73-entry PHP profile catalogue (72 selectable plus one compatibility-only profile) is mapped by `IndustryPackRegistry` to validated versioned, server-owned manifests and Workspace installation records. The platform is not a dynamic third-party executable plug-in marketplace.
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

## Initial audit gaps and current V1 coverage

The following domains were absent from the original audit baseline and have since received selectable profile bindings and V1 workflow implementations on this mission branch:

| Original gap | Current Lenya V1 | Remaining acceptance / parity |
|---|---|---|
| Auto-service repair orders and vehicle service history | Vehicle intake, service order, odometer, inspection/estimate/customer-approval references, technician and service/quality/delivery lifecycle | Inventory parts consumption, labor time/cost, customer approval evidence, vehicle history and accounting integration. |
| Sports memberships, class schedules and attendance | Membership lifecycle and facility/class bookings with trainer, capacity and duration references | Attendance capture, capacity-overlap enforcement, renewal billing, trainer payroll/commission and resource-calendar tests. |
| Medical appointments and rooms | Administrative-only appointment scheduling and practitioner assignment; fixed generic system title; no direct contact-name/phone; UUID-only opaque reference; allow-listed appointment type | Clinical records are intentionally out of scope until separate legal/privacy/security and clinical-governance approval. |
| Beauty treatment appointments | Service appointment and package/session lifecycle with specialist and room references | Consent, treatment records, privacy design, staff commission, resource conflicts and provider integrations. |
| Rental asset reservation, contract, delivery and return | Separate Rental Goods V1 service with asset register, overlap-protected bookings, contract, handover/return, deposits, late/damage settlement and ledger-backed balance/refund | Exact-head CI, owner WAMP/browser acceptance and full product-level vendor kit/manual parity. |
| Insurance-policy lifecycle | Administrative policy references, insurer/type, effective/expiry dates, renewal reminder references and commission/premium references | No premium rating, legal issuance, coverage determination, claim processing or insurer settlement integration. |
| Scrap-specific weighing and material grading | Non-hazardous paper/cardboard/glass/plastic/common-metal lots with weight, grade, rate and quality states | Certified scale/weight-ticket integration, grading/deduction rules and supplier settlement; hazardous materials remain excluded. |
| Wood/MDF order and material tracking | Board/material, thickness, length, width, sheet count, waste estimates, assembly and work-order references | Inventory reservation, yield/costing, subcontracting and vendor-specific reports. No machine settings, programs or toolpaths. |
| Distribution/field sales | Delivery run, route/driver/stops, dispatch slip, order and collection references; shared Store owns sales orders, stock and financial postings | Mobile field-agent workflow, route planning, visit execution, collection reconciliation and stock/ledger handoff. |
| Printing, HVAC, catering and food-market extensions | Selectable profiles and V1 print-job, service-order, catering-order and food-lot schemas | Official manuals, device/service integrations, resource scheduling, recipe costing and vertical-specific reports. |
| Workspace business branding and Industry Pack engine | Workspace-scoped branding/media lifecycle and versioned, server-owned manifests/installations are implemented | Exact-head CI and browser/WAMP acceptance remain. |

The initial-audit wording is retained as historical evidence only. “V1 implemented” does not mean full Holoo parity or release acceptance. See the [Occupational Domain Matrix](OCCUPATIONAL-DOMAIN-MATRIX.md) for all 27 visible APEX menu categories plus standalone official product listings.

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


## Implementation update — Industry Pack engine and Workspace branding

**Implementation branch:** `feature/lenya-industry-pack-platform`  
**Latest implementation baseline at this checkpoint:** `f68773caa6448dc7181c23eccbaa745003a6f217` (before the documentation checkpoint commit).

### Industry Pack baseline now present

- `app/Support/IndustryPacks/IndustryPackManifest.php` validates data-only manifests, profile identity, module allow-lists, semantic versions, minimum platform version, unique dependencies and supported status.
- `app/Support/IndustryPacks/IndustryPackRegistry.php` maps the existing Workspace profile catalogue to trusted manifests and validates dependency graph existence, exact versions and cycles.
- `app/Models/IndustryPackInstallation.php` and `IndustryPackInstallationEvent.php` persist Workspace-scoped version/state and append-only event history.
- `app/Services/IndustryPacks/InstallWorkspaceIndustryPack.php` provides transactional/idempotent install, upgrade, disable and reactivation.
- `database/migrations/2026_12_19_030000_create_industry_pack_installations.php` and `031000_adopt_existing_workspaces_into_industry_packs.php` provide schema and non-destructive legacy adoption.
- `WorkspaceProfileAccess` resolves family and module authorization from trusted manifests, while preserving the existing profile adapter, active tenant, permission and plan-entitlement checks.
- The workspace shell hides module entry points when the pack is not active. The pack manager/settings links remain available so an owner can reactivate or inspect the installation.
- The create-Workspace wizard shows the selected pack's version, required modules, declared capabilities, platform minimum and server-validated manifest-declared optional modules. The currently populated optional choice is `branches` for profiles that already declare it; other occupational kit selections remain gated on product/level evidence.

### Workspace branding baseline now present

- `WorkspaceBrand` and immutable, versioned `WorkspaceBrandAsset` records are scoped to one tenant and Workspace.
- Authorized metadata update, secure raster upload, private logo streaming, audit events and shared upload quota accounting are implemented.
- The UI supports primary/light/dark/symbol assets and Workspace-level display name/slogan/description; legal/contact details continue to come from Organization.
- Inertia shares the active Workspace brand; shell rendering switches between dark/light variants and a symbol for the collapsed rail. The Lenya product identity remains visible.

### Current implementation limitations

- The manifest registry is server-owned and generated from the 14 current profiles. It is not yet a third-party plugin marketplace or arbitrary executable plug-in runtime.
- Existing required modules remain required; `branches` is the currently populated optional module for eligible profiles. Exact and bounded SemVer dependency contracts are validated, although no cross-pack dependency is currently declared.
- Server-owned route/navigation/report/role/permission and bounded settings-schema contribution registries are implemented and checked against actual Laravel routes and assignable permission keys. No manifest can execute arbitrary code.
- The domain gap table remains a research/implementation backlog. None of the new occupational domains listed there is marked complete solely because the pack manager exists.

### Test and delivery status

- Automated tests were added for manifest validation, install/event lifecycle, tenant isolation, reactivation, disabled access, brand update/upload/asset isolation, themed logo props, pack management and onboarding manifest preview.
- Exact-head CI on `ce79ce7bf32f9736745bf76d6a0ef27a96d25339`: SQLite/full quality workflow `50637963705` SUCCESS; MySQL 8.4 full Laravel suite and migration rollback/reapply `50637963758` SUCCESS; Composer/npm security audit `50637963711` SUCCESS.
- The `assistant4-browser` job was skipped by its branch/ref gate. No local WAMP, real-browser RTL/responsive/keyboard or visual acceptance is claimed.


## Verified implementation and exact-head test update — 2026-12-19

**Verified source HEAD:** `f7d7e88825767a3468ae5ce5999e275e09f3712f` on `feature/lenya-industry-pack-platform`.

### Industry Pack engine / contribution contract

- All 72 selectable Workspace profiles, plus the compatibility-only legacy profile, are backed by server-owned, versioned data-only manifests.
- The contribution catalogue now binds modules to reviewed named Laravel routes, existing navigation groups, Workspace roles, assignable permission keys and report route references.
- Manifest contribution data is strict: the declared route/navigation/permission/role/report sets must match the server-owned module catalogue; arbitrary route names or permission IDs are rejected.
- Route contributions are verified with `Route::has`; permissions are checked against `WorkspacePermissionCatalog::assignableKeys()`; report references must be included among registered route contributions.
- The onboarding and management pages expose the currently registered route, navigation, permission, role and report contribution metadata.
- Report route contributions for finance, branches, store, restaurant, gaming and hospitality were corrected before final validation.

### Exact-head GitHub Actions evidence

- Tests run `50530515365`: passed for this exact HEAD.
- SQLite: 1,452 tests, 1,451 passed, 1 skipped, 13,208 assertions.
- Additional SQLite purchase-receipt integrity and workflow regression suites passed; SQLite migrations rolled back and reapplied successfully.
- Static quality/format, public OpenAPI lint, frontend contract tests, Wayfinder generation and frontend production build passed.
- MySQL 8.4 run `50530515301`: passed for this exact HEAD. Full Laravel suite: 1,451 passed, 1 skipped, 12,611 assertions. Migrations and rollback/reapply passed.
- Security audit `50530515334`: Composer and npm dependency audits passed.
- These results apply to the code HEAD above. This is not a local browser/WAMP acceptance result.

### Integration status and remaining coverage

- At this checkpoint, `development` is `509d29f64eb01c2ac112a4fc832494fa960ce25f`, while the mission branch is 43 ahead and 15 behind. `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed or merged by this work.
- The platform is not an executable third-party plugin marketplace.
- Optional-module population beyond branches remains pending product-level verification; exact/bounded SemVer contracts, bounded settings-schema validation and role-specific permission matrices are implemented.
- Auto service, sports facilities, administrative medical appointments, beauty clinic, bakery/grains, non-hazardous recycling, insurance administration, wood/MDF and distribution now have V1 profile/workflow bindings. Full vendor parity, detailed manuals/edition kits, specialist stock/ledger integrations, reports, exact-head CI and owner browser/WAMP acceptance remain incomplete.
- No live external provider integrations are claimed. No local WAMP run or visual browser acceptance has been performed.

## Spad source-to-Lenya comparison — 2026-12-19

A detailed public-page review now exists in `docs/industry-platform/SPAD-CAPABILITY-MAP.md`.

- **Accounting:** substantial existing journal, chart, cost-centre, financial-account and reporting foundations. Compare detailed chart levels, document types and all period/closing rules.
- **Treasury:** cheque lifecycle, cheque books, bank CSV import and reconciliation, ledger matching/allocations, branch restrictions and reminders exist. Full petty-cash, credit facility and provider-specific POS/bank connection parity is not confirmed.
- **Payroll:** payroll runs, adjustments, time entry and ledger posting exist. Compare statutory formulas, leave/severance/bonus rules and real attendance hardware connectors.
- **Quantity inventory:** warehouses, quantity/reserved balance, stocktake, serial-adjacent catalog fields and append-only movements exist. Dedicated lot/expiry and some unit/approval semantics remain gaps.
- **Quantity + value inventory:** Lenya has a real moving weighted-average costing and WIP bridge. The policy is deliberately not the same as Spad's advertised FIFO/LIFO/average/specific-identification menu; a change requires explicit finance-policy design.
- **Trade:** purchase/sales orders, staged receipts, sales/returns and supplier/party foundations exist; channel commission, consignment and complete distribution workflow parity remains unverified.
- **Production:** BOMs, work centres, production orders, scheduling, material issue, output, WIP and cost-ledger posting exist. Compare formula variants, shortage, scrap and remaining cost rules.
- **Taxpayer:** tax invoice profiles, schema approval, fiscal memory, outbox, dispatch/retry/reconciliation exist; no live production authority-provider link is claimed.
- **Fixed assets:** a Workspace-scoped V1 register now covers identity, acquisition facts, category, branch/custodian/location, transfers, lifecycle state and immutable history. Depreciation, insurance, stocktake, impairment/revaluation, tax book and automatic journal bridge remain policy-gated.
- **Organizational procurement:** a V1 unit-originated requisition/approval/quote/budget-commitment/PO/partial-receipt/payable-reconciliation path exists and has passed exact-head SQLite/MySQL CI. Request consolidation, delivery discrepancy/acceptance, approved thresholds/quorum and category/cost-centre crosswalk remain incomplete.



## Occupational coverage expansion — 2026-12-20

Lenya now has a server-owned profile for each of the 27 visible APEX menu categories, plus profiles for standalone official product listings and common specialist businesses. The [Occupational Domain Matrix](OCCUPATIONAL-DOMAIN-MATRIX.md) maps official categories/products to selectable Workspace profiles, their workflow domain or shared existing module, and the known V1 boundary.

The specialist workflow engine is backed by the common item/event model, tenant/Workspace/branch scoping, role/entitlement gates, schema allowlists, idempotency, revisions and append-only event history. It is not a generic CRUD escape hatch: each profile references a fixed, code-owned schema and status graph.

The following remain explicit limits rather than implied features: vendor-specific edition/kit parity; all detailed manuals; external APIs and hardware integrations; complete inventory/ledger automation for new specialist processes; advanced schedules/route optimisation; legal/privacy approval for sensitive domains; and exact-head CI/WAMP browser acceptance.


## Current occupational profile and workflow coverage — 2026-12-20

The [Occupational Domain Matrix](OCCUPATIONAL-DOMAIN-MATRIX.md) maps the 27 visible APEX menu categories and standalone official products to the current Lenya Workspace catalogue. The server-owned catalogue has 73 definitions: 72 selectable profiles and one compatibility-only `commercial.legacy` entry. 65 selectable profiles bind to 23 workflow-domain definitions; the remaining profiles use dedicated Store, Restaurant, Gaming, Hospitality and Rental engines.

The server-owned `IndustryWorkflowCatalog` provides the shared V1 workflow engine for the profile bindings in [PROFILE-ROUTE-PERMISSION-MATRIX.md](PROFILE-ROUTE-PERMISSION-MATRIX.md). It covers specialist intake, item/job/policy/membership/appointment/booking/order records, validated field schemas, closed state transitions, revisions, tenant/Workspace/branch scoping and append-only history. Profiles reuse shared Store, Inventory, Manufacturing, Operations, Project Accounting and Finance modules rather than duplicating their records or ledger logic.

Status distinctions:
- **Profile support:** a business can select a matching Workspace profile and receives its module/domain configuration.
- **Workflow V1:** a baseline profile-specific form and safe lifecycle exist.
- **Existing-module support:** the profile uses an existing dedicated engine (for example Restaurant or Rental Goods).
- **Full vendor parity:** not declared until product manuals, editions, optional kits, reports, integrations, accounting effects and owner acceptance have been verified.

Medical workflows are administrative-only and minimize personal data; the engine does not store clinical information. Currency workflows do not execute transactions or settle money. Recycling workflows exclude hazardous materials. Wood/MDF and stone workflows capture administrative order specifications, not machinery instructions. Sports workflows do not provide betting.


## Workflow integrity delta — 2026-12-20
- The shared workflow read model now supports branch-scoped title/reference search, validated record-type/status filters and 25-item pagination. Search never traverses record `details`, preserving privacy boundaries; total/status summaries remain scoped to the complete branch/domain. Feature regression covers page two, valid filters, invalid profile type and no matching results for private detail text.
- Sports membership activation and class confirmation/check-in require their own stable references; medical appointment confirmation/attendance uses administrative references only; beauty-clinic service entry/completion requires consent and completion references, never consent text or clinical notes. `test_sports_medical_and_beauty_workflows_require_their_operational_evidence` exercises the full three-domain path.
- Wood/MDF jobs now require a traceable work order, formula/waste estimate, quote, customer approval, inventory material-issue reference, assembly notes and QC reference before delivery; handover requires a reference and date. The workflow records references only and exposes no machine-control or cutting-program fields. A Feature regression exercises rejected missing evidence and the full delivery lifecycle.
- Detail editing is blocked automatically whenever the record's server-owned transition graph has no outgoing state, across all workflow domains (not only the nine highlighted verticals). This prevents post-delivery, post-sale, post-settlement, closed-claim and other terminal records from being rewritten. The auto-service, bakery, recycling and insurance Feature paths cover representative terminal states.
- Insurance policy activation now requires the policy reference and validity dates; claim submission/review/decision/closure gates require the relevant documentation, insurer case and official decision references. Claims are accepted only against active same-branch policies within their effective dates, and claim references are branch-unique. Feature regression exercises missing-evidence rejection and the complete insurer case lifecycle; exact-head execution is pending.
- Appointment scheduling remains conflict-safe after edits: revisioned updates re-run the resource overlap check, cancelling a reservation releases the slot, and that slot can be booked again; regression coverage exercises sports facilities, medical practitioners, beauty rooms/specialists and salon staff. This test is authored but has not been run on the latest HEAD.
- Specialist workflow records now support revisioned detail updates through `PATCH .../items/{item}/details`. The update service revalidates the selected record schema, preserves optimistic revision/idempotency guarantees, rechecks schedule and linked-record constraints, and appends an immutable `details_updated` event containing only changed field labels/keys (not raw values). The Inertia record card provides a profile-specific editor; read-only members receive no raw `editableDetails` payload.
- Auto-service stage gates require inspection/estimate, customer approval, technician and labour details before their respective transitions. Bakery batches require actual output/waste/lot/date before production, QC evidence before release and a Store sale reference before sold. Recycling lots require weigh ticket, grade, agreed rate and an external settlement reference/date before closure; Lenya records the external reference only and creates no ledger posting.
- Delivery-run cancellation is now coordinated with child stops: draft/planned runs cannot be cancelled while a registered stop remains active; stops may be cancelled only before dispatch; the parent can then be cancelled. Feature regression covers rejected early parent cancellation and successful child-first cancellation. Exact-head test execution remains pending.
- Distribution parent/child state guards now require a complete, contiguous stop set before dispatch; child stops can advance only while the parent run is dispatched/in transit; run delivery/return closure requires every declared stop to be terminal (`delivered` or `returned`); and closed runs cannot accept new stops. A dedicated Feature regression exercises missing-stop dispatch rejection, pre-dispatch transition rejection, successful completion and post-close child rejection. This is authored test coverage; exact-head CI remains pending.

- Eight further selectable profiles were added: china/crystalware, kitchenware, baby goods, sporting-goods retail, handicrafts, disposable goods, animal-feed retail and butcher/meat retail. These bind to `retail_trade` or `food_retail` with explicit server-owned type allowlists; the sources for these extra profiles are secondary reseller product pages or general food-lot category discovery, not manufacturer manuals.

- The workflow engine prevents overlapping active appointments/bookings that share a sports facility, instructor, medical practitioner, beauty-clinic room/specialist or salon staff resource. It compares start/end intervals and permits back-to-back reservations; all writes lock the parent Workspace row to serialize schedule creation, and the migration adds a branch/domain/type/scheduled-at/status composite index.
- Insurance `claim_case` creation requires a `policy_record` in the same tenant, Workspace and branch; `reported_on` must fall within the policy's effective/expiry dates. Policy references are unique within a branch.
- Distribution `delivery_stop` creation requires an open same-branch `delivery_run`; stop sequence must be within its declared stop count and unique within that run.
- Feature regressions cover schedule overlap/back-to-back handling across four appointment domains, insurance parent/date validity and distribution parent/sequence rules. These tests are authored but not executed on the current head.

- The 25 retail/trading profiles that share `retail_trade` now have profile-specific record-type allowlists. The same filtered catalog feeds both the UI selector and the service-side validator, preventing a request from submitting an unrelated trade form. The full mapping is recorded in `PROFILE-ROUTE-PERMISSION-MATRIX.md`.
- The specialist workflow regression inventory is now 17 catalogue Unit tests and 34 Feature tests, including all 65 profile create paths and cross-trade record-type rejection.

- HTTP-level medical appointment creation and transition-note rejection are covered by `test_medical_appointment_can_be_created_through_the_http_route_without_patient_contact_fields` and `test_medical_appointment_transition_rejects_free_form_notes_at_http_and_service_boundaries`; the controller and service both prohibit free-form notes.
- `PayrollFoundationSchemaTest::test_payroll_correction_cancellation_migration_can_be_reapplied_when_fields_already_exist` exercises the migration twice on SQLite. The dedicated `operations-mysql` workflow performs migration rollback/reapply on MySQL outside the transactional PHPUnit harness.


- Workflow event rows are append-only at both the Eloquent model boundary and the SQLite/MySQL database boundary: model guards reject Eloquent writes and database triggers reject direct SQL updates/deletes; item lifecycle changes append a new revisioned event.
- Creation idempotency is bound to the tenant, Workspace, branch, profile-domain, record type and canonical payload. Transition idempotency is bound to the specific item and branch so a key cannot replay across records.
- Currency-service cases are administrative compliance/referral records only. Transaction amount, unit, quantity and currency fields are prohibited; an organization default currency is not copied into the currency-service item.
- Medical-practice appointment records use a fixed generic title, reject direct contact-name/phone fields, accept only a non-identifying opaque reference, and reject free-form transition notes. No diagnosis, prescription or clinical-history schema is provided.
- A data-driven Feature test now creates a valid first record in every one of the 65 workflow-bound selectable Workspace profiles (not only the nine requested new verticals). Focused create-path tests also cover the additional confectionery production batch, insurance claim case, delivery stop, salon service package, car-wash membership card and computer/mobile assembly job. The catalogue Unit test separately checks every registered domain and every record type's state graph and field schema.
- Select-type field values are still stored as stable catalogue keys but are rendered in read models using the corresponding server-owned localized option labels.
- The Industry Workflow suite now contains 17 catalogue Unit tests and 34 Feature tests. The payroll schema Feature suite contains a migration replay check; the dedicated MySQL workflow independently exercises migration rollback/reapply.
- These are code/test additions on the mission branch. They remain unverified by exact-head CI until the full workflow matrix runs.


## Current CI regression corrections — 2026-12-20

- Candidate `5efbe343be988b68939b3ecb88e18a056c7425aa` ran the full SQLite suite: 1,544 tests, 16,693 assertions, 1 failure, 13 skipped. The failure was an outdated event-count expectation in `test_owner_can_open_auto_service_workflow_create_case_and_replay_transition_safely`: a second item creates its own immutable event, so the correct count after that item is created is three. The current test asserts three.
- The same candidate's security-audit workflow succeeded. Its MySQL 8.4 workflow completed the initial migrations, then the full suite was cancelled; rollback/reapply subsequently failed because the old payroll-correction migration unconditionally re-added cancellation columns.
- The current branch migration `2026_12_05_304000_add_payroll_correction_draft_cancellation.php` now checks existing columns and the named foreign key before adding anything; `down()` checks existence before dropping. Its SQLite Feature test runs `up()` twice; MySQL migration rollback/reapply is exercised by the dedicated operations workflow.
- Current workflow counts: 17 catalogue Unit tests and 34 specialist workflow Feature tests. The profile catalogue covers 72 selectable profiles, 65 workflow bindings, 32 retail profiles and five food-retail profiles. The payroll schema Feature suite also includes the migration replay test.
- These corrections post-date the failed candidate and are **not yet confirmed by CI on the current branch head**. No local PHPUnit, MySQL, WAMP or browser test is claimed.


## Profile family and occupational module cross-check — 2026-12-20

- Structural inspection of the current server-owned catalogue found 73 profile definitions, 72 selectable: 60 commercial family entries including the compatibility-only entry, 10 industrial and three contracting. The 72 selectable profiles reference 59 canonical commercial business-type values, 10 registered industrial-type values and three contracting-type values; no missing or conflicting family mapping was found.
- All 65 workflow-bound profiles declare `industry_workflows` in their module list and as their primary module, and resolve to one of the 23 registered workflow domains. All 17 module identifiers referenced by profiles are registered in the contribution catalogue.
- Added Registry Unit regression `every_selectable_profile_resolves_to_a_supported_organization_type`; it verifies every selectable profile against the appropriate organization-type list. This method has been authored but has not been executed on the current HEAD.
- Current authored suites: 22 Registry Unit methods, 17 Industry Workflow Catalog Unit methods, 33 Industry Workflow Feature methods and five Payroll schema Feature methods. They remain unexecuted on the latest HEAD pending Actions or owner local validation.
