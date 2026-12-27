# Industry Platform — Route, Permission, Workflow and Ledger Traceability

This matrix connects the mission's implemented platform components to their backend entry points, authorization boundaries, tests and accounting effects. It is a code-backed map, not a declaration that all occupational packs are complete.

## Platform foundation

| Capability | Server implementation | Route / boundary | Authorization and isolation | Regression evidence | Ledger effect / acceptance |
|---|---|---|---|---|---|
| Industry Pack manifest registry | `IndustryPackManifest`, `IndustryPackRegistry`, `IndustryPackContributionCatalog`, `IndustryPackSettingsSchemaRegistry`; `WorkspaceIndustryPackController` exposes the manager read model | Server-owned catalog; no client-supplied executable code or arbitrary route registration | Strict data-only manifest parsing; lifecycle writes use `WorkspaceAuthorization` with the subscription write gate; `canManage` is false when a Workspace is quota read-only; `commercial.legacy` remains resolvable for existing Workspaces but is excluded from new-workspace selectors and service validation | `tests/Unit/IndustryPacks/IndustryPackRegistryTest.php` (**44 Unit methods**, including 72 selectable profile family/type mappings, 73 manifest entries, compatibility exclusion, route/permission contribution validity and role-specific permission parity across all profiles); `tests/Feature/IndustryPacks/IndustryPackInstallationTest.php`; `tests/Feature/IndustryPacks/WorkspaceIndustryPackManagementTest.php` (5 cases); `tests/Feature/Workspaces/BusinessWorkspaceCreationTest.php` (14 cases, including HTTP and domain rejection of the legacy compatibility profile) | No ledger effect. Current catalogue has 73 definitions: 72 selectable profiles plus one `commercial.legacy` compatibility entry. |
| Workspace pack lifecycle | `InstallWorkspaceIndustryPack`, `IndustryPackInstallation`, immutable `IndustryPackInstallationEvent` | `workspaces.industry-packs.index/settings/configure/enable/disable` in `routes/web.php` | Read requires active membership plus `workspace.view`; lifecycle mutations call `WorkspaceAuthorization::assertCanManage` and therefore require `workspace.manage`, current tenant context and a writable business Workspace. Members can read metadata but cannot configure settings/modules or enable/disable. Transaction/row locks; downgrade, incompatible platform, invalid optional module and unknown settings rejected. | `IndustryPackInstallationTest` (13 workflow cases); `WorkspaceIndustryPackManagementTest` (7 HTTP cases), including explicit member 403 coverage for all four mutation routes, non-member read/write denial, quota read-only denial, owner lifecycle/configuration and legacy-profile fallback | No ledger effect. Optional-module population currently includes the reviewed branches option only; additional choices require per-product evidence. |
| Workspace branding | `UpdateWorkspaceBrand`, `UploadWorkspaceBrandLogo`, `WorkspaceBrandController`, private versioned brand assets | `workspaces.branding.edit/update/assets.store/assets.show` | Workspace owner/admin authorization for writes; current tenant and asset-to-Workspace checks; private raster re-encoding, quota and audit; the edit preview remains readable but edit/upload controls are disabled when quota makes the Workspace read-only | `tests/Feature/Workspaces/WorkspaceBrandTest.php` (7 tests), including quota read-only view and blocked update | No ledger effect. Real-browser theme, responsive and accessibility acceptance remains outstanding. |

## Implemented domain workflows

| Domain | Server implementation and routes | Roles / authorization | Workflow and scope coverage | Tests | Accounting boundary |
|---|---|---|---|---|---|
| Occupational workflow V1 | `IndustryWorkflowCatalog`, `WorkspaceIndustryWorkflowService`, `WorkspaceIndustryWorkflowController`, `IndustryWorkflowItem`, `IndustryWorkflowEvent`; `workspaces.industry-workflows.entry/show/items.store/items.update-details/items.transition` in `routes/industry-workflows.php` | `industry_workflows.view/manage`, active tenant and Workspace membership, profile/plan entitlement, active branch membership and branch scope; branch viewers are read-only; `HasTenantScope` protects item/event reads and writes; model guards and SQLite/MySQL triggers reject event update/delete | 65 of 72 selectable profiles resolve to 23 data-only domain schemas. Each record type has an allow-listed detail schema, initial status, closed transition graph, revision checks, payload-bound idempotency, same-branch parent-reference validation, revisioned detail updates with payload-bound idempotency and append-only changed-field events, plus branch-scoped title/reference search, validated record-type/status filters and bounded 25-item pagination, with all no-outgoing-transition terminal states protected from edits, resource schedule collision checks both on creation and revisioned edits for sports, medical, beauty, hair-salon and Auto Service bay/technician resources, slot release on cancellation, and paired Auto Service start/duration validation, auto-service, sports, medical, beauty, bakery, recycling, insurance policy/claim and MDF production stage evidence prerequisites, complete delivery-run/stop lifecycle and coordinated cancellation validation, plus append-only event history. Medical appointments are administrative-only with a system-generated generic title, no direct contact fields, UUID-only opaque reference, fixed appointment-kind allow-list and no clinical data or free-form transition notes; currency workflow does not execute or settle transactions; recycling excludes hazardous categories; wood/MDF/stone do not expose machine control. | `tests/Unit/IndustryWorkflows/IndustryWorkflowCatalogTest.php` (20 methods); `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php` (87 methods): valid create path for each of the 65 workflow-bound profiles, profile-specific retail record-type allowlists, confectionery batch production, insurance claim-case, delivery-stop, salon-package, wash-membership and computer/mobile assembly create paths, HTTP/service lifecycle, cross-branch/item replay rejection, member/viewer denial, rejection of reads without active branch membership, medical HTTP/privacy constraints including transition-note rejection, same-branch active insurance policy/claim reference validation, insurer document/case/decision evidence gates, and distribution run/stop reference validation, complete stop-set dispatch, terminal child checks before run closure and pre-dispatch coordinated cancellation, resource collision rejection with back-to-back scheduling, currency non-financial boundary, localized select read model and Eloquent plus direct-SQL append-only event enforcement. Exact-head test execution is pending. | No automatic ledger posting. Store, Inventory, Manufacturing, Project Accounting and Finance remain authoritative for inventory and financial transactions; each new integration requires separate accounting policy and tests. |
| Fixed Assets V1 | `WorkspaceFixedAssetService`, `WorkspaceFixedAssetController`; 14 finance-contribution routes including register, verify, stocktake, resolution and CSV export in `routes/advanced-finance.php` | Canonical `FinancialAccountAuthorization` and branch-scope checks; branch viewers cannot mutate; tenant/Workspace-scoped asset and session lookup | Register, source-purchase reference, category/search filters, branch/custodian/location, controlled transfer/lifecycle, physical stocktake snapshots, found/missing/condition findings, management resolution evidence, immutable history and private CSV reconciliation export | `tests/Feature/Financial/FixedAssetRegisterTest.php`; `tests/Feature/Finance/WorkspaceFixedAssetTest.php` | Operational stocktake does not adjust carrying value or post journals. Depreciation, tax book, impairment/revaluation and disposal journals remain gated on approved accounting policy; current exact-head test/browser acceptance is deferred. |
| Organizational Procurement V1 | `WorkspaceProcurementService`, `ReconcileProcurementBudgetCommitment`, `WorkspaceProcurementController`; `workspaces.procurement.index/policy.update/requests.store/requests.update/requests.submit/requests.decide/requests.cancel/quotes.store/quotes.award/requests.convert` in `routes/operations.php`; operations/inventory module gate | `procurement.view`, `procurement.request`, `procurement.approve`, `procurement.evaluate`, `procurement.manage`; active Workspace membership, branch-scope checks, ordered approver role, requester/approver separation; mutation permission flags are all suppressed in a quota read-only Workspace | Versioned policy, draft revision, submission-time warehouse/product/stock revalidation, quote scoring and award, budget hold/release/re-hold, atomic PO conversion, partial receiving, payable reconciliation and immutable history | `tests/Feature/Procurement/ProcurementPolicyTest.php` (17 cases), including branch viewer denial, foreign tenant denial, stale revision, ordered approval, subscription-quota read-only permission projection, dual `procurement.manage` plus profile-specific `store.manage`, `operations.manage` or `projects.manage` for conversion, and procurement-to-ledger reconciliation | Budget commitment is not a ledger posting. Existing purchase/receipt/payable/ledger services remain authoritative. Reconciliation records posted payable actuals and variance without duplicating inventory or journals; reconciled actuals continue consuming budget capacity. |
| Rental Goods V1 (domain contract: [RENTAL-GOODS-DOMAIN-SPEC.md](RENTAL-GOODS-DOMAIN-SPEC.md)) | `WorkspaceRentalService`, `RentalFinancialService`, `WorkspaceRentalController`; `workspaces.rental.entry/show/assets/bookings/contracts/assets.store/assets.update/assets.status/bookings.store/bookings.cancel/bookings.handover/contracts.return/contracts.deposit-refunds/contracts.payments` in `routes/rental.php`; commercial/rental profile gate | `rental.view` for read, `rental.manage` for mutations, `finance.manage` plus canonical financial-account and branch authorization for ledger actions; current tenant, active Workspace membership, active branch; ordinary members and branch viewers have read-only access and cannot mutate | Revision-aware assets, date-bounded reservations, confirmed-booking and active-contract overlap prevention, payload-bound idempotency, cancellation, unique handover contract, return, late/damage settlement, bounded deposit application/refund and balance receipt; immutable events | `tests/Feature/Rental/WorkspaceRentalWorkflowTest.php` (8 methods): booking idempotency/overlap; full-scope metrics; retirement guard; branch isolation; route-level non-member/read-only-member and foreign-tenant IDOR denial; subscription-quota read-only gating of both rental and finance controls and server-side rental-write denial; balanced financial handover/return/partial receipt with idempotent retry, mismatch and overpayment rejection; bounded ledger-backed deposit refund with idempotency and mismatch rejection | Deposit receipt debits selected cash/bank and credits deposit liability; return settlement debits applied deposit/receivable and credits rent/penalty/damage income; balance receipt debits cash/bank and credits receivable; refund debits deposit liability and credits cash/bank. Currency, branch, active-account and positive/bounded amount checks are enforced. |

Eight further safe trade profiles use the shared retail/food domains with profile-specific type allowlists. Their external references are labelled secondary reseller evidence in the occupational source catalogue; no manufacturer manual or kit parity is inferred.

## Profile-level workflow constraints

The shared retail workflow domain applies server-owned record-type allowlists per selected Workspace profile. See [PROFILE-ROUTE-PERMISSION-MATRIX.md](PROFILE-ROUTE-PERMISSION-MATRIX.md) for all 25 retail/trading profiles and their allowed record types; both `pageData()` and `create()` resolve through the same profile-filtered catalog, so invalid record types cannot be submitted by changing the request payload.

## Operational acceptance coverage

| Review dimension | Current evidence | Remaining gate |
|---|---|---|
| Tenant / Workspace isolation | Composite tenant/workspace/branch foreign keys and scoped service queries; negative tests in pack, brand, fixed asset and procurement suites; Rental route tests cover Workspace membership, foreign Workspace and foreign asset ID denial | Extend route-level IDOR sweeps to branding, fixed assets and procurement; repeat all current-head checks against MySQL 8.4. |
| Permission and branch matrix | Server-owned permission catalog; procurement role-specific capabilities; Rental member read-only vs manager mutation and branch viewer denial; finance authorization for fixed-asset and Rental ledger actions; current route/role entries in this matrix | Complete the role-by-route matrix for every new route and run systematic deny-by-default tests for owner/admin/manager/member/custom roles and branch-scoped users. |
| Payroll cancellation migration | `2026_12_05_304000_add_payroll_correction_draft_cancellation.php` | `PayrollFoundationSchemaTest` re-applies migration twice after full schema migration on SQLite/MySQL; `up` and `down` only modify missing/present fields/foreign keys and refresh the database trigger | Avoid duplicate-column and duplicate-constraint failure during the MySQL rollback/reapply gate |
| Workflow and concurrency | Row locks, revisions, idempotency and immutable events are present for core pack lifecycle, requisitions and rental transitions | Add high-contention MySQL tests for reservation overlap, receipt/payable lock ordering and concurrent refund/payment retries. |
| Financial posting | Procurement reuses receipt/payable ledger lifecycle; Rental journals are checked for balanced debit/credit totals; fixed assets do not auto-post | Expand journal reversal, period-lock and cross-currency policy tests before any new accounting workflow. |
| Frontend | Real Inertia forms and permission flags exist for the pack manager, branding, fixed assets, procurement and Rental Goods | Real WAMP browser acceptance: RTL, responsive layout, keyboard/focus, accessibility, upload feedback and all validation/error states. |
| External/vendor parity | Official product and system claims are separately recorded in the source catalogue and Spad map | Complete all official product-level kit/edition matrices and manuals. Do not equate Lenya V1 workflows with vendor parity or an active external API. |

## Occupational domain gaps

The named specialist domains now have V1 profile/workflow implementations, but are **not yet fully accepted or vendor-parity complete**: auto service, sports facilities, medical administration, beauty clinic, bakery/grains, non-hazardous recycling, insurance administration, wood/MDF and distribution. Product manuals, edition/kit eligibility, inventory/ledger integration, domain reports, MySQL concurrency, exact-head CI and owner browser/WAMP acceptance remain open.

No medical or other sensitive record domain is to be implemented before its privacy, security, retention, access-segregation and legal requirements are specified. No new fixed-asset accounting calculation is to be activated without approved capitalization, depreciation, tax-book and disposal policy.

## Exact-head verification ledger

The earlier verified platform baseline at `ce79ce7bf32f9736745bf76d6a0ef27a96d25339` passed the recorded SQLite/quality, MySQL 8.4 and Composer/npm audit workflows for the code included at that SHA. Later Rental Goods code was added at `dbfb5af4d4d997084023d7ba97ea7f22fff29814`; its full SQLite suite and migration rollback/reapply passed, but Pint import ordering failed and was corrected in `9540cf6cee9cd517afcdcca6b272a2b7ae2951aa` and `145b2bb3a01ddfbfd3cdf1f17cdc71a5d709d166`. Its predecessor security audit passed; the associated MySQL 8.4 run was cancelled.

The current Rental dashboard summary fix and expanded 201-asset / 101-booking / 101-contract regression were added after those runs. There is no confirmed exact-head CI result for the latest changes. Do not mark the mission merge-ready until full SQLite/PHPUnit, static quality, frontend contract/build, MySQL 8.4 migration/full-suite/rollback-reapply and Composer/npm audit are all green on the exact candidate SHA.



Vendor-published Spad material also describes incoming/outgoing consignment, returns and settlement. Lenya currently has no dedicated consignment-custody ledger contract; do not infer one from ordinary procurement, delivery or inventory records. This remains a separate research/implementation gate pending detailed owner policy for legal ownership, custody, movements, returns, shortages/damage, valuation, tax, settlement and journal mappings.

## Integration safety

- Target branch: `development`; keep `main` unchanged.
- The mission branch and `development` have diverged from merge base `5025b7206f11cd52b054680de421aea2e1bd0200`. Preserve the append-only histories of both root `docs/DEVELOPMENT_CHECKPOINT.md` files.
- Keep PR #174 in draft while acceptance gates remain open. No merge, rebase or force update is authorized by this document.

## Profile settings traceability — 1.12.0

| Workspace profile | Settings schema | Server-enforced state boundary |
|---|---|---|
| `commercial.auto_service` | `auto_service.operations` | promised date before approval; mileage and parts summary before service; part requests on approved same-branch service orders; canonical Inventory reservation at `requested → reserved`, consume at `reserved → consumed`, release at `reserved → cancelled`; technician labor entries bind to an active same-branch service order, validate bounded elapsed/break time and reject overlapping submitted/approved intervals per technician; Operations approval is permission-gated and approved entries are immutable; branch report aggregates only approved minutes by allow-listed work type and submitted/approved counts |
| `commercial.sports_facility` | `sports_facility.operations` | instructor and maximum reservation duration before confirmation |
| `commercial.beauty_clinic` | `beauty_clinic.appointments` | maximum appointment duration before confirmation; room and commission-policy reference before service |

Only ordinary operational fields and opaque evidence references are used. No clinical notes, treatment records or uploaded executable settings are introduced.


## Profile settings traceability — 1.13.0

| Workspace profile | Settings schema | Server-enforced state boundary |
|---|---|---|
| `industrial.wood_mdf` | `wood_mdf.production` | estimated waste ceiling before `planned` |
| `industrial.recycling` | `recycling.traceability` | optional source reference before `weighed` |

The recycling setting is limited to the catalog's allow-listed non-hazardous material groups. No external settlement or hazardous-material workflow is represented.


## Profile settings traceability — 1.14.0

| Workspace profile | Settings schema | Server-enforced state boundary |
|---|---|---|
| `commercial.hair_salon` | `hair_salon.appointments` | appointment duration and optional staff schedule before confirmation; service-price reference before service |
| `commercial.property_agency` | `property_agency.pipeline` | optional visit schedule before negotiation; listing reference before reservation |


## Profile settings traceability — 1.15.0

| Workspace profile | Settings schema | Server-enforced state boundary |
|---|---|---|
| `commercial.medical_practice` | `medical_practice.administrative_appointments` | maximum duration before administrative appointment `confirmed` |

The medical-practice feature remains administrative-only; this schema does not add patient identity, clinical notes, diagnoses or prescriptions.


## Profile settings traceability — 1.16.0–1.25.0

| Workspace profile / family | Settings schema | Server-enforced boundary |
|---|---|---|
| `commercial.car_wash` | `car_wash.operations` | optional bay before assignment; optional schedule + positive integer duration before service (default off); staff and service-price references before service |
| `commercial.after_sales` | `after_sales.operations` | warranty before triage; inspection before service; resolution before ready |
| `industrial.stone_processing` | `stone_processing.operations` | dimension/area basis before quotation; quality reference before ready |
| `commercial.print_copy_center` | `print_service.operations` | file and promised date before approval; finishing type before finishing |
| `commercial.heating_cooling` | `hvac_service.operations` | site before scheduling; equipment before inspection; technician before service |
| `commercial.catering` | `catering_service.operations` | menu before confirmation; prep reference before preparation; food-safety check before ready |
| `industrial.workshop`, `industrial.production_unit` | `general_manufacturing.production` | actual output and quality reference before release |
| `contracting.independent`, `contracting.company` | `contracting_projects.workflow` | due date before approval; valuation before certification; approval evidence before completion |
| `commercial.insurance_agency` | `insurance_agency.administration` | **Always-on lifecycle evidence:** policy reference and validity dates before activation; claim documentation before insurer submission; insurer case reference before review; insurer decision reference before decision-recorded/closure. **Optional Workspace settings:** insurer quote and commission-policy references before issuance; installment-plan reference before activation |

All settings are data-only, bounded and optional by default. Insurance records are administrative evidence only and do not implement underwriting or payout calculations.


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


## Profile handoff traceability — Industry Pack 1.26.0

| Workspace profile | Source/target module | Server-enforced boundary |
|---|---|---|
| `industrial.workshop` | `general_manufacturing.production` → Manufacturing orders | optional completed-order reference before release; same tenant/Workspace/branch, product name/SKU and exact produced quantity |

The Industry Workflow reads the Manufacturing order only. Manufacturing retains sole ownership of stock, WIP and accounting effects.

## Manufacturing handoff strengthened — Industry Pack 1.26.2

- A generic manufacturing release now requires more than a `completed` order flag: the order's net produced quantity must still meet its planned quantity after reversals.
- The server verifies that a `manufacturing_production_outputs` row exists for that order/product/warehouse and is linked to a corresponding immutable `operations_inventory_movements` entry of type `manufacturing_output`, with matching quantity and the same order reference.
- The existing same-tenant/Workspace/branch, product name/SKU and exact produced-quantity checks remain in force.
- The new Feature fixture includes a completed order with no posted output receipt and confirms it is rejected. The positive case includes both the output row and canonical inventory movement. No additional stock movement or ledger post is created by the Industry Workflow.
- No migration was added; inventory and WIP ownership remain inside Manufacturing. Regression tests are authored but not executed pending final validation.


## Traceability read-model and manual outbound adjustments

| Capability | Data source / guard | Boundary |
|---|---|---|
| Active trace balances | Traceability units with positive remaining quantity, joined to same-tenant/Workspace product and warehouse; branch-scoped by visible warehouse IDs | Read-only UI; no edit/delete actions |
| Immutable trace history | Traceability event ledger joined to lot/serial identity and warehouse endpoints | Branch reads restricted to events whose source/destination warehouse is visible |
| Manual lot outbound | Optional exact lot filter; otherwise trace service applies FEFO ordering | Canonical inventory movement remains the quantity/valuation authority |
| Manual serial outbound | Exact number of unique serials equal to the normalized base quantity | Rejects ambiguous quantity-only serial output |
| Quick stocktake variance | `recordStocktake` requires a lot identity for inbound lot deltas and exact serial count for serial deltas; outbound lot can select a lot or use FEFO | Canonical stock movement and trace-unit/event update share the same transaction |
| Staged stocktake variance | Blind count rounds capture quantity; manager approval captures lot/serial identities in immutable session event; finalization applies those identities | Missing/mismatched identities fail the whole completion transaction; CSV/XLSX import is quantity-only and requires identity at review |


## Standalone inventory reservations

| Lifecycle | Service / persistence | Guard and effect |
|---|---|---|
| Create hold | `SharedOperationsService::reserveManualInventory`; `operations_stock_reservations`; immutable `operations_stock_reservation_events` | Active warehouse, branch permission, unique active untracked stock products, sufficient free stock, payload-bound idempotency; increases reserved quantity only |
| Release hold | `releaseManualInventoryReservation` | Only active standalone holds; decrements reserved quantity without changing on-hand |
| Consume hold | `consumeManualInventoryReservation` and canonical `applyStock` | Atomically decrements reserved and on-hand quantities and records an immutable movement with reservation reference |
| Read model | `records.manualReservations` | Tenant/Workspace and permitted warehouse scope; reservation history is read-only in the list |
| Tracked stock | — | Lot/serial products are rejected until exact identity allocations are implemented |

## Multi-stage inter-branch transfer traceability

| Transfer stage | Stock / trace operation | Identity handling |
|---|---|---|
| Source dispatch | Source warehouse → temporary transit warehouse | FEFO lot selection; partial lots create linked destination units; serial units move individually |
| Destination receipt | Transit warehouse → selected destination warehouse | Preserves lot number, expiry date and serial number |
| Event history | Canonical inventory movement IDs and branch_operation_transfer references | Immutable transfer_out / transfer_in events include source and destination warehouse IDs |
| Completion | Requires zero on-hand quantity in transit warehouse; deactivates that warehouse | Prevents an in-transit stock balance from being silently abandoned |
