# Implementation Roadmap

## Phase 1 — Evidence and baseline

- [x] Inspect current Git refs and establish a dedicated branch from the latest Development commit.
- [x] Audit the Workspace profile catalogue, resolver, creation flow, entitlement checks and representative vertical routes.
- [x] Create the first Holoo source catalogue and initial feature/gap matrix.
- [x] Refresh the official Holoostore, Holoo APEX, Spad and Help navigation snapshots; distinguish product/category result counts from verified occupational product counts.
- [ ] Exhaust all catalogue pages, all relevant Holoo product pages and detailed help manuals.
- [x] Refresh all 12 public Spad system pages and map advertised scope to actual Lenya routes/services/tests in `SPAD-CAPABILITY-MAP.md`.
- [x] Re-inspect official quantity inventory, quantity+value inventory, trade, fixed assets, quantity/quantity+value procurement, quantity/quantity+value production and the three bundle pages; capture published capabilities, quantity-inventory prerequisite for both procurement products and the limits of bundle/kit evidence. Full versioned manuals, exact level-to-kit eligibility and API schemas remain open.
- [ ] Complete the full route/role/permission/workflow and financial-posting coverage matrix.

## Phase 2 — Industry Pack platform model

- [x] Add a strict, data-only, versioned manifest contract.
- [x] Add a server-owned registry for 73 Workspace profile definitions (72 selectable profiles plus the `commercial.legacy` compatibility profile).
- [x] Add a Registry Unit regression for all 72 selectable profiles, ensuring each commercial, industrial or contracting profile resolves to the corresponding organization type catalogue (22 Registry Unit methods).
- [x] Add versioned Workspace installation records and append-only lifecycle events.
- [x] Implement idempotent install, upgrade, disable and reactivation with transaction/row locking.
- [x] Adopt existing business Workspaces through a non-destructive data migration.
- [x] Enforce manifest module/family declarations together with existing tenant, permission and plan-entitlement controls.
- [x] Hide inactive pack modules from workspace navigation while retaining the management/recovery path.
- [x] Add a server-owned route, navigation, report, role and permission contribution catalogue, validated against Laravel route names and the Workspace permission catalogue.
- [x] Add a strict server-owned settings-schema registry, normalization and Workspace-scoped settings persistence.
- [x] Expose a role-specific permission matrix derived from the existing WorkspacePermission policy and constrain it to the pack's own contribution allowlist.
- [x] Add branches as a reviewed optional module for profiles that already declare it and support exact/bounded SemVer dependency contracts.
- [ ] Expand optional-module choices by vertical after product-level source verification; current populated optional choice is limited to branches.

## Phase 3 — Workspace onboarding

- [x] Preserve the current six-step business Workspace creation flow and design tokens.
- [x] Preview the selected pack's version, required modules, declared capabilities and minimum platform version.
- [x] Keep pack installation transactional with Workspace creation.
- [x] Add server-validated selection of manifest-declared optional modules to the six-step Workspace creation wizard; persist the selection in the same transaction as Workspace creation and pack installation.
- [x] Display declared cross-pack dependency constraints, available resolved pack name/version and the platform minimum in the final onboarding review; explicitly state when no pack dependency is declared. Show the current plan/business-workspace quota and require owner acknowledgement before submit. Preserve the authoritative transactional subscription-row lock and quota recheck in `EntitlementService`.
- [ ] Expand family/category choices only from verified occupational requirements.

## Phase 4 — Workspace branding

- [x] Add a Workspace-scoped brand aggregate and versioned logo assets.
- [x] Add tenant-safe brand settings and private logo upload/streaming.
- [x] Add image validation, private storage, audit records and quota accounting.
- [x] Integrate primary/light/dark/symbol logos into the Workspace shell without replacing Lenya identity.
- [ ] Finish browser-level theme, accessibility, responsive and cross-workspace visual verification.

## Phase 5 — Domain packs

- [x] Map all 27 visible official APEX menu categories and separately listed specialist products in `OCCUPATIONAL-DOMAIN-MATRIX.md`.
- [x] Expand the Workspace catalogue to 73 definitions: 72 selectable profiles and one compatibility-only legacy profile.
- [x] Bind 65 selectable profiles to 23 server-owned specialist workflow definitions; retain the established Restaurant, Store, Gaming, Hospitality and Rental engines where those are authoritative.
- [x] Add 17 workflow catalogue Unit tests and 33 workflow Feature tests, including create-path execution for every one of the 65 workflow-bound profiles, revisioned detail updates and audit, auto-service/bakery/recycling stage prerequisites, confectionery-only batches, insurance claim cases, delivery stops, salon packages, wash-membership cards and computer/mobile assembly; medical HTTP privacy including transition-note rejection, currency-service non-financial storage, cross-branch/item idempotency, no-branch-membership read denial, localized select labels and append-only events enforced by SQLite/MySQL database triggers.
- [x] Implement the shared tenant/Workspace/branch-scoped workflow engine, schema allowlists, state graphs, revision checks, idempotency, append-only events, role/plan gates and RTL workspace UI.
- [x] Add V1 domain schemas for auto service, sports facilities, medical administration, beauty clinic, bakery/grains, non-hazardous recycling, insurance policy administration, wood/MDF, distribution, retail specialization, food lots, stone, contracting, print/copy, HVAC, catering, property, salon, car wash, after-sales, currency-service compliance and generic service/manufacturing profiles.
- [x] Record source-to-profile/domain/permission boundaries and readiness limits in `OCCUPATIONAL-DOMAIN-MATRIX.md`, `PROFILE-ROUTE-PERMISSION-MATRIX.md`, `FEATURE-GAP-MATRIX.md`, and `TRACEABILITY-MATRIX.md`.
- [x] Add eight supplementary safe trade profiles (porcelain/crystalware, kitchenware, baby goods, sporting-goods retail, handicrafts, disposable goods, animal-feed retail and butcher/meat retail) using server-side profile-specific allowlists and shared Store/Inventory/Finance foundations; classify reseller product pages as secondary evidence only.
- [ ] Exhaust detailed manuals and product-level edition/optional-kit eligibility; a product title or menu label is not evidence of full capability parity.
- [x] Implement standalone manual inventory reservations for untracked, lot-tracked and serial-tracked products: exact immutable identity allocations, optional lot selection with FEFO fallback, exact one-per-unit serial selection, active-reservation hold accounting, idempotent release/consume and canonical stock-ledger plus traceability posting.
- [x] Add asynchronous Data Exchange CSV/XLSX exports for lot/serial traceability balances and inventory movement history, with branch-scoped worker-time authorization, exact reserved/free quantities, formula-safe output and explicit exclusion of costs, free text and actor/source IDs.
- [x] Add immutable lot/serial traceability event export with endpoint-aware branch scoping; hide cross-branch transfer events unless every non-null endpoint is within the exporter's permitted warehouse branches.
- [x] Link Distribution delivery stops to finalized Store/Sales orders in the same branch through a tenant/Workspace-scoped foreign key; revalidate the link on lifecycle transitions, backfill older rows on valid transition, and keep inventory/ledger ownership in Store/Sales.
- [x] Reconcile an optional Delivery Run order manifest with the exact registered stop set before dispatch; reject duplicate order references, enforce Store-view permission on link/dispatch paths and avoid exposing other-branch order existence.
- [x] Validate Distribution aggregate delivered/returned quantities to four decimal places, preserve them as exact decimal strings, and reject positive returns without a delivery amount or returns greater than the delivered amount.
- [x] Apply the `store.view` boundary to Distribution read models and CSVs: hide linked order-reference fields and null linked-order/manifest reconciliation outputs for workflow-only viewers while preserving ordinary run/stop visibility.
- [x] Add per-order-line Distribution fulfilment allocation in the authoritative Sales stock/base unit. Snapshot every posted product line per stop, cap cumulative quantities across stops, read actual Sales returns without rewriting them and subtract them from remaining delivery caps, require revision/idempotency, enforce a composite branch-to-parent-stop foreign key and branch-filtered read/transition queries, and keep inventory/cash/ledger posting exclusively in Store/Sales.
- [x] Add a bounded (5,000 rows), private/no-store, formula-safe branch CSV for Distribution per-order-line fulfilment. Require `store.view`; include base-unit order, per-stop and cumulative delivered, canonical returned and remaining quantities; exclude customer/driver/free-text and financial data.
- [x] Expose a read-only order-wide collection summary per linked Delivery Stop from a journal-backed `financial_receivables` row linked to the posted Sales order and a same-branch ledger entry. Require both `store.view` and `finance.view`, exact branch scope, non-negative/within-total amounts and status/amount consistency; hide invalid records. Delivery quantities never imply payment and no payment/ledger row is created.
- [x] Add V1 actual collection at a delivered stop against the canonical same-branch Store/Sales receivable, using `FinancialDocumentService::receiveReceivable`; require positive per-order-line delivery, `store.view` + `finance.manage`, a valid branch/account/currency/remaining-balance check, payload-bound idempotency, and the canonical payment/journal/receivable path. This does not infer payments from delivery quantities or create a second ledger path.
- [ ] Complete cash-shift session association, printed receipt-reference allocation and handheld/mobile route operations only after their Workspace financial and device/provider contracts are approved.
- [x] Add reviewed structured-detail columns to Industry workflow CSV reports for all 23 registered workflow domains and their reportable record types; exclude free-text, file, sensitive personal identifiers and financial amounts, and keep medical reporting administrative-only. Apply permission-filtered schemas when generating exports.
- [ ] Complete the remaining specialist inventory consumption/accounting handoffs, broader domain-specific analytics, resource-conflict tests, mobile distribution and hardware/API integrations where requirements and contracts are verified.
- [ ] Complete legal/privacy review before any sensitive medical/treatment records, premium rating, policy issuance or financial service execution is added.
- [x] Require active policy dates/reference before insurance policy activation and insurer documentation/case/decision references before claim submission, review and closure.
- [x] Add revisioned specialist detail editing with schema/relationship/schedule revalidation, payload-bound idempotency, append-only changed-field events and read-only payload suppression; enforce auto-service estimate/approval/technician/labour gates, bakery production/QC/sale evidence, and recycling weigh/grade/price/external-settlement references.
- [x] Revalidate shared-resource schedules on revisioned edits, reject newly overlapping appointments and release cancelled slots for rebooking; exact-head automated execution remains pending.
- [x] Apply graph-derived terminal-state edit protection consistently across every specialist workflow domain; representative delivered/sold/settled/closed records reject post-terminal detail changes.
- [x] Require MDF work-order, formula/waste estimate, quotation, customer approval, material issue, assembly/QC and delivery handover references through the job state machine; keep all machine-control and cutting-program data outside the product.
- [x] Add reference-only gates for sports memberships/attendance, medical appointment confirmation/attendance and beauty-clinic consent/service completion; no clinical records or consent text are stored.
- [x] Add a dedicated privacy-safe sports `attendance_entry`: only after same-branch booking check-in, match booking date and a valid membership period, reject duplicate member/booking entries, enforce capacity during capture and completion, prohibit user title/contact fields, and omit member references from CSV.
- [x] Cover sports scheduling conflicts for a shared facility across different instructors and a shared instructor across different facilities; allow exact back-to-back slots, revalidate schedule edits and release cancelled slots. Regression authored in `test_scheduled_workflows_prevent_resource_conflicts_and_allow_back_to_back_slots`; final exact-head execution remains pending.
- [x] Add shared branch-scoped workflow title/reference search, validated record-type/status filters and 25-item pagination; do not search raw details. Exact-head test execution remains pending.
- [ ] Run exact-head SQLite/PHPUnit, static quality, frontend contract/build, MySQL 8.4 full suite and migration rollback/reapply, Composer/npm audits; complete owner WAMP and browser RTL/accessibility acceptance. On candidate `5efbe34`, SQLite reported 1,544 tests / one incorrect event-count assertion; the assertion now expects three events after a second item is created. The old MySQL rollback/reapply run hit a duplicate payroll cancellation column; the current migration is idempotent and its SQLite Feature test re-applies it twice; MySQL rollback/reapply is covered by the dedicated operations-mysql workflow. Those fixes still need exact-head CI. The latest candidate also adds database-level immutable-event triggers and a data-driven create test across all 65 workflow-bound profiles; neither has yet been confirmed by Actions.

V1 profile/workflow support is implemented; vendor parity and release acceptance remain open. Do not equate the vendor's broader “150 specialist software” marketing claim with 150 verified product manuals or standalone SKUs.

## Phase 6 — Integrations

- [ ] Identify real vendors and official API contracts.
- [ ] Add OAuth/token storage, scope minimization, secret rotation and redacted logs.
- [ ] Add webhook verification, idempotency, retries and dead-letter/reconciliation flows.
- [ ] Do not create mock external APIs that pretend to be connected.

## Phase 7 — Quality and delivery

- [x] Add Workspace/warehouse/product-unique inventory min/target reorder policies with exact decimal thresholds, branch-scoped authorization, active/inactive status, optimistic Revision, idempotent create/update events and append-only history. The calculation is advisory and does not create POs, reservations, movements or ledger posts.
- [x] Add a Feature regression covering exact create/update retries, conflicting idempotency keys, duplicate policy rejection, stale Revision denial, branch-manager create/read isolation, suggested replenishment calculation and absence of stock/finance side effects.

- [x] Confirm full PHPUnit feature/unit suite, SQLite and MySQL 8.4, migration rollback/reapply, frontend contracts, static quality/format, OpenAPI lint and production build on the earlier verified source HEAD f7d7e88825767a3468ae5ce5999e275e09f3712f.
- [x] Run exact-head SQLite full PHPUnit, receipt/workflow regressions, migration rollback/reapply, Pint/static quality, OpenAPI lint, frontend contracts and Vite production build on `ce79ce7bf32f9736745bf76d6a0ef27a96d25339` (run `50637963705`).
- [x] Run exact-head MySQL 8.4 migrations, full Laravel suite and migration rollback/reapply (run `50637963758`) and Composer/npm audits (run `50637963711`).
- [x] Add and run authorization, tenant-isolation and Workspace media-isolation tests for the implemented pack/branding operations.
- [x] Define the dedicated fixed-asset register, lifecycle, branch security and acceptance boundary in `FIXED-ASSET-DOMAIN-SPEC.md`.
- [x] Implement and validate the fixed-asset V1 code path: register, identity, acquisition facts, custody/location, branch-scoped transfer, maintenance/idle/disposal state and append-only event history. Exact-head SQLite/MySQL suites passed on `ce79ce7`.
- [ ] Obtain and approve depreciation, capitalization, tax-book and disposal-journal policy before implementing any calculation or automatic posting.
- [x] Define the departmental procurement domain, approval, supplier evaluation, budget commitment and purchase-order handoff in `PROCUREMENT-DOMAIN-SPEC.md`.
- [x] Implement and validate procurement V1: versioned requisition/approval, quote evaluation, budget hold/release, atomic PO conversion, multi-receipt supplier-payable reconciliation, variance capture and post-reconciliation budget-capacity protection. Exact-head SQLite/MySQL/security CI passed on `ce79ce7`.
- [x] Add a throttled, streamed, 5,000-row branch-scoped CSV requisition register; exclude requester identity, free text, item notes, supplier quote details and all financial amounts; neutralize formulas and return private/no-store/nosniff headers.
- [x] Add a read-only 5,000-row branch-scoped receipt-inspection CSV register with classification, discrepancy quantity and follow-up state; exclude reasons, notes, supplier/actor identity and commercial amounts; use streamed, formula-safe private/no-store/nosniff output.
- [ ] Expand abuse/race testing across all future vertical operations and large media uploads.
- [ ] Confirm real-browser RTL, responsive, keyboard and accessibility checks; the Assistant4 browser job was skipped by its workflow gate and GitHub frontend build/contract tests do not replace visual browser acceptance.
- [ ] Update both checkpoint files after every meaningful stage.
- [ ] Prepare the branch for local owner testing; request merge authorization only after an evidence-backed final report.


## Rental Goods — maintenance/inspection V1 increment (2026-12-20)

- [x] Add branch-scoped rental asset maintenance/inspection records for inspections, preventive service and repair.
- [x] Add scheduled/in-progress/completed/cancelled lifecycle with optimistic revision, idempotency and immutable event history.
- [x] Block confirmed bookings that overlap scheduled or in-progress maintenance windows under the same asset row lock.
- [x] Record before/after asset condition and restore availability only when the asset was available before maintenance and its resulting condition is good/fair; preserve manually maintained and damaged assets as unavailable.
- [x] Add bounded maintenance read model and branch-level operational summary counters.
- [ ] Validate the exact implementation SHA on SQLite/PHPUnit, MySQL 8.4, static quality, frontend contracts/build and dependency audit.
- [ ] Complete owner WAMP/browser RTL, responsive, keyboard and accessibility acceptance.
- [x] Add contract print view and branch-scoped CSV exports for contracts and utilization.
- [x] Add branch-scoped maintenance/inspection CSV export with a bounded 366-day window, row cap and privacy-safe projection.
- [x] Implement branch asset transfer with revision/idempotency and immutable event history.
- [ ] Define and implement customer-facing booking/calendar only after customer identity, consent, legal, payment and cancellation contracts are approved.
- [ ] Define legal electronic-signature and contract-template integration with the relevant external product/policy owner.
- [ ] Extend Rental reporting to richer operational dashboards only after the required role-scoped metrics and privacy boundaries are specified.


## Rental privacy and financial permission hardening — 2026-12-21

- [x] Restrict rates, late fees, deposits, contract totals and balances to `finance.view`/`finance.manage`.
- [x] Restrict customer phone/contact, notes and maintenance references to `rental.manage`.
- [x] Enforce `finance.manage` at the service boundary for priced asset create/update, booking snapshots, handover, return/settlement, refund and balance receipt.
- [x] Keep operational asset updates without price changes, booking cancellation and maintenance/inspection under `rental.manage`.
- [x] Add an integration regression proving Workspace custom-role grants are enforced by the Industry Workflow domain service and remain branch scoped (`test_custom_workspace_roles_authorize_industry_workflow_service_with_branch_scope`). Exact-head CI and owner WAMP browser acceptance remain pending.


## Rental document and export increment — 2026-12-21

- [x] Add an authorization-scoped printable contract snapshot with print-to-PDF through the browser.
- [x] Apply operational/contact and finance column-level access rules to the printable contract and CSV export.
- [x] Add streamed, branch-scoped, bounded (maximum 366 days) contract CSV export with spreadsheet-formula text hardening.
- [x] Provide an internal branch-scoped full-month Rental calendar with previous/next-month navigation, overlap-aware reservations/contracts/maintenance, a 500-item display cap and privacy-limited customer labels for read-only users. Full public/customer-facing booking remains gated by the separate identity, consent, payment, cancellation and legal contract.
- [x] Provide branch-scoped bounded Rental CSV exports for contract snapshots, utilization/asset availability, maintenance windows, overdue active contracts and active returns due in the next seven local calendar days; operational exports exclude customer identifiers, notes and financial amounts, use organization-local dates, formula-safe CSV cells and private/no-store headers.
- [x] Expose a seven-day upcoming-return count in the Rental dashboard using the same branch and timezone scope as its dedicated report.
- [ ] Add contract signature workflow only after an approved electronic-signature provider and legal requirements are documented; the current print form has blank manual signature lines only.
- [x] Complete idempotent branch-safe Rental asset transfer through the existing authorized branch context; reject viewer-only destinations and assets with confirmed bookings, active contracts or active maintenance. No stock or financial posting is created.


## Rental calendar follow-up — 2026-12-21

- [x] Add a monthly, Saturday-first calendar for confirmed reservations and active contracts.
- [x] Support previous/next month navigation and month-overlap filtering in a branch-scoped read model.
- [x] Bound calendar events at 500 and disclose truncation instead of silently presenting an incomplete month as complete.
- [ ] Add customer-facing self-service booking only after customer identity, authentication, payment and privacy requirements are approved.
- [x] Complete the core branch-scoped Rental contract, utilization, maintenance, overdue and upcoming-return reports/exports plus idempotent cross-branch asset transfer. Richer analytics remain tracked separately under the approved metric/privacy gate.


## Fixed-asset stocktake — 2026-12-21

- [x] Add branch-scoped stocktake sessions with a maximum 5,000-asset snapshot.
- [x] Store per-item found/missing, observed condition, location, custodian and notes with optimistic revision control and request idempotency.
- [x] Add immutable event history and database triggers that reject event mutation/deletion.
- [x] Require all snapshotted items to be counted before session completion; cancellation preserves the session and its findings.
- [x] Add management review and separately authorized discrepancy-resolution workflow; never auto-write off missing assets.
- [x] Add private branch-scoped CSV report/export for stocktake variances, reconciliation status and evidence.
- [x] Add a private, streamed fixed-asset register CSV with combined branch/category/status/search filters, a 25,000-row bound, formula-injection hardening and exclusion of financial values/free-form notes.
- [ ] Run exact-head validation only in the final quality stage.


## Procurement receipt QA and Industry Workflow reports — 2026-12-21

- [x] Add per-line receipt inspection and supplier discrepancy follow-up with bounded status, type and quantity values.
- [x] Keep the inspection register separate from posted receipt stock and supplier payable; require official purchase-return/credit-document flows for actual financial/inventory reversals.
- [x] Add branch-scoped, bounded inspection read model and review/update UI with event history.
- [x] Add branch-scoped operational report for each profile-bound Industry Workflow domain, with record/status distributions, overdue active cases, upcoming scheduled records and 30-day creation trend.
- [x] Add a Distribution-specific, branch-scoped fulfilment summary for the 20 most recent runs: manifest validity/completeness, registered stop coverage, validated same-branch posted-order links and delivery/return status counts. Enforce Store-view permission and exclude customer/driver identities, order numbers and financial values.
- [x] Exclude contact data, arbitrary detail payloads and financial amounts from the specialist operational report.
- [x] Register specialist report and fixed-asset verification/stocktake routes in server-owned Industry Pack contributions; bump pack version to 1.4.0.
- [ ] Complete official product/edition/kit research and evidence-backed specialist gaps.
- [ ] Perform the consolidated exact-head tests, DB migration rollback/reapply, static/frontend/security and browser/WAMP validation in the final stage.


## Stocktake reconciliation export — 2026-12-21

- [x] Add a private, branch-authorized streamed CSV export for a stocktake session.
- [x] Include the snapshot identity/status and count result, condition, location, custodian, note and count attribution.
- [x] Exclude financial values and customer data; harden text cells against spreadsheet formula injection.
- [x] Add management review and separately authorized discrepancy-resolution workflow; never auto-write off missing assets.
- [ ] Run exact-head validation only in the final quality stage.


## Stocktake discrepancy resolution — 2026-12-21

- [x] Flag missing and damaged/maintenance findings for management review.
- [x] Record resolution action, evidence reference, explanatory note, reviewer and timestamp with revision/idempotency and immutable session event.
- [x] Require documented references for transfer, maintenance or disposal-documentation actions.
- [x] Block session completion until every item is counted and all open discrepancies are resolved.
- [x] Include resolution status/action/reference/note and attribution in the stocktake CSV export.
- [x] Register the resolution route in Finance pack contributions; bump pack version to 1.6.0.
- [ ] Execute exact-head tests, schema rollback/reapply and full DB parity in the final validation stage.


## Specialist workflow operational report export — 2026-12-21

- [x] Add an authorized branch-scoped CSV export for the profile-bound workflow report.
- [x] Resolve export labels from the same server-side Workspace profile/domain.
- [x] Stream and hard-cap the export at 5,000 rows.
- [x] Exclude contact data, details JSON and monetary amounts; guard spreadsheet formulas.
- [x] Use UTF-8 BOM and private/no-store response; register the route in the pack contribution catalogue.
- [x] Advance trusted Industry Pack manifest version to 1.7.0.
- [ ] Execute exact-head test suites, formatting/static checks, frontend contracts/build, DB rollback/reapply and security audit in final validation.
- [ ] Complete local WAMP/browser RTL, responsive, keyboard and accessibility acceptance.


## Rental cross-branch asset transfer — 2026-12-21

- [x] Add source-branch-authorized transfer to another active branch in the same Workspace.
- [x] Require active destination access and reject viewer-only destination memberships.
- [x] Require available/good asset condition; block confirmed booking, active contract and scheduled/in-progress maintenance.
- [x] Validate asset revision and request idempotency; record immutable Rental event with source/destination/reason.
- [x] Update asset card UI and register the transfer route in the server-owned pack contribution catalogue; bump manifest to 1.8.0.
- [ ] Verify transfer under concurrent requests and run full feature/browser acceptance at final validation.


## Procurement follow-up integrity — 2026-12-21

- [x] Prevent receipt reinspection from resetting an in-progress supplier-contact/return/credit trail.
- [x] Allow reinspection after a prior discrepancy is explicitly closed; retain old events.
- [x] Surface the business-rule validation in the Procurement UI.
- [ ] Verify on SQLite/MySQL and test concurrent inspection/resolution attempts in the final validation stage.


## Staged blind inventory stocktake — 2026-12-20

- [x] Preserve the existing immediate one-pass stocktake endpoint and its movement behavior.
- [x] Add a separate warehouse-scoped session with a snapshot of active inventory-tracked products (maximum 5,000).
- [x] Support one, two or three blind count rounds; do not expose system balance or earlier round values during counting.
- [x] Store one immutable, idempotent count per item per round with unit conversion, actor, timestamp and note.
- [x] Require complete rounds before advancing and require manager approval plus a reason for every final quantity.
- [x] Delay every stock movement until all items are approved; reconcile all item deltas atomically through the existing stock movement service.
- [x] Reject finalization if a balance row, quantity, last-updated timestamp or maximum immutable movement ID differs from the initial snapshot (including change-and-restore).
- [x] Preserve immutable count/event histories and reasoned cancellation.
- [x] Add CSV/XLSX count import with read-only preview, strict SKU/unit snapshot reconciliation and explicit confirmation before count records are stored.
- [x] Add configurable count basis (all tracked / non-zero stock) and an optional variance threshold with a documented manager-justification gate.
- [x] Add barcode/SKU scanner input against the immutable session barcode/SKU snapshots; keyboard-wedge barcode scanners are supported.

- [x] Add five focused staged-stocktake feature tests covering blind rounds, idempotent retry, snapshot drift, incomplete rounds, immutable history and atomic rollback (written, not executed).
- [ ] Run exact-head SQLite/MySQL migrations, full tests, static/frontend/security checks and browser/WAMP acceptance in the final validation stage.

## Delivered increment — Industry Pack 1.12.0

1. Add profile-specific operational settings for auto service, sports facilities and beauty-clinic appointments.
2. Enforce configured constraints in the workflow service, not only in the settings form.
3. Preserve existing behavior by default; optional gates remain disabled and duration ceilings default to each domain's existing maximum.
4. Add schema mapping/default/bounds unit coverage and workflow transition feature regressions.
5. Final-stage validation remains: exact-head SQLite/PHPUnit, PHP formatting/static analysis, TypeScript/frontend contracts/build, MySQL 8.4 migration/full-suite/rollback-reapply, dependency/security audit and owner WAMP/browser acceptance.


## Delivered increment — Industry Pack 1.13.0

1. Add a bounded server-owned estimated-waste ceiling to the wood/MDF profile and enforce it before a production job enters planning.
2. Add an optional source-reference requirement to non-hazardous recycling lots before they are marked weighed.
3. Preserve backward compatibility: the MDF ceiling defaults to 100%, and recycling source-reference enforcement is off unless enabled by the Workspace owner.
4. Add registry/profile/default/range unit coverage and feature regressions for both workflow gates. Tests are authored but unexecuted.
5. Inventory staged stocktake now has CSV/XLSX preview-and-confirm import, configurable all-tracked/non-zero-stock scope, variance threshold with documented manager justification, and barcode/SKU scanner input. The new barcode regression is authored; the full suite remains deferred.
6. Final validation still includes exact-head SQLite/PHPUnit, formatting/static/frontend checks, MySQL 8.4 migration/full-suite/rollback-reapply, dependency/security audit and owner WAMP/browser acceptance.


## Delivered increment — Industry Pack 1.14.0

1. Add bounded Workspace settings for hair-salon appointments: maximum duration, optional employee-schedule reference before confirmation and optional service-price reference before starting service.
2. Add property-agency pipeline settings: optional visit scheduling evidence before negotiation and listing reference before reservation.
3. Keep these controls server-owned and enforced on lifecycle transitions. Defaults preserve current behavior.
4. Add profile/schema/default/bounds coverage and feature workflow regressions; tests are deferred to final validation.


## Delivered increment — Industry Pack 1.15.0

1. Add a bounded duration setting for administrative medical-practice appointments (5–480 minutes, default 480).
2. Enforce the configured limit when an administrative appointment is confirmed; default behavior matches the existing catalog maximum.
3. Keep medical data boundaries unchanged: no diagnosis, prescription, clinical notes, patient identity, or contact details were added. The workflow remains administrative-only.
4. Add profile mapping, default/range unit coverage and a revision-aware feature regression. Tests remain unexecuted.


## Delivered increments — Industry Pack 1.16.0–1.25.0

- **1.16.0 — Car wash:** optional bay assignment before `assigned`, wash-staff reference and service-price reference before `in_service`.
- **1.17.0 — After-sales:** optional warranty reference before triage, inspection summary before service, and resolution type before `ready`.
- **1.18.0 — Stone processing:** optional measurement basis before quotation and quality-check reference before `ready`; no machine/toolpath controls.
- **1.19.0 — Print and HVAC:** print file/promised-date evidence before approval and finishing type before finishing; HVAC site location before scheduling, equipment reference before inspection and technician before service.
- **1.20.0 — Catering:** menu reference before confirmation, preparation reference before preparation and food-safety check reference before `ready`.
- **1.21.0 — General manufacturing:** optionally require actual output (including an explicit zero) and a quality-check reference before release.
- **1.22.0 — Contracting:** optionally require due date before approval, valuation reference before certification and approval reference before completion.
- **1.23.0 — Insurance administration:** server-owned lifecycle invariants always require policy reference/validity dates, claim documentation, insurer case reference and insurer decision reference at their respective stages. These are not user-toggleable settings.
- **1.24.0–1.25.0 — Insurance issuance:** add optional Workspace settings for insurer quote and commission-policy references before issuance, plus an installment-plan reference before activation. These remain in the single insurance administration schema.
- All controls are data-only, server-owned and optional by default. No automated underwriting, coverage calculation, accounting settlement, machine control or hazardous-material handling is introduced.
- Registry schema-ID expectations now enumerate every registered schema. Manifest version assertions compare with the trusted configured version instead of pinning old release literals.
- New Unit/Feature regressions are authored but not executed. The consolidated final validation matrix remains open.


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


## Delivered reporting and inventory visibility increment — 2026-12-21

- Industry workflow branch reports now include exact-decimal operational quantity totals grouped by record type and unit. The aggregation streams only generic `quantity`/`unit` columns, uses the existing Decimal helper, and excludes monetary amount/currency and free-form specialist JSON.
- The report page presents these totals in a separate, unit-aware table and preserves the branch-scoped report contract.
- Inventory traceability read models now show physical remaining quantity, active reserved quantity and free available quantity for each visible lot/serial unit.
- Added regression coverage for exact aggregation across multiple quantities and separate units, and for lot/serial physical/reserved/free read projections. Tests are authored but not executed pending the final validation phase.
- No financial policy, WAC valuation, journal posting or external integration was changed.

## Delivered increment — Industry Pack 1.26.0: manufacturing order handoff

1. Add the opt-in setting `require_completed_manufacturing_order_before_release` to generic manufacturing (off by default).
2. Add allow-listed Manufacturing order number and product SKU reference fields to the general production workflow.
3. On release, verify tenant/Workspace/branch ownership, completed state and timestamp, product name/SKU identity, and exact equality of Manufacturing `produced_quantity` and generic workflow `actual_quantity`.
4. Keep the handoff read-only. Inventory receipts, material consumption, WIP and accounting continue to be performed only by the Manufacturing module.
5. Add Unit/Feature regression coverage for defaults and rejected/accepted reference cases. Tests remain written but unexecuted.
6. No database migration is required. Final exact-HEAD SQLite/MySQL/PHPUnit, static, frontend, security and browser validation remains open.

## Delivered increment — Industry Pack 1.26.1: insurance lifecycle invariants

- Removed three redundant toggles for policy reference, claim documentation and insurer decision because the shared server-owned stage-evidence map already requires them regardless of Workspace settings.
- Kept optional insurer quote, commission-policy and installment-plan references in the single insurance-administration schema.
- Generic manufacturing handoff coverage from 1.26.0 now advances the returned item revision across each invalid-reference attempt, preventing stale-revision test requests.
- Regression code remains authored but unexecuted. All final exact-HEAD validations remain deferred.

## Manufacturing handoff strengthened — Industry Pack 1.26.2

- A generic manufacturing release now requires more than a `completed` order flag: the order's net produced quantity must still meet its planned quantity after reversals.
- The server verifies that a `manufacturing_production_outputs` row exists for that order/product/warehouse and is linked to a corresponding immutable `operations_inventory_movements` entry of type `manufacturing_output`, with matching quantity and the same order reference.
- The existing same-tenant/Workspace/branch, product name/SKU and exact produced-quantity checks remain in force.
- The new Feature fixture includes a completed order with no posted output receipt and confirms it is rejected. The positive case includes both the output row and canonical inventory movement. No additional stock movement or ledger post is created by the Industry Workflow.
- No migration was added; inventory and WIP ownership remain inside Manufacturing. Regression tests are authored but not executed pending final validation.

## Rental maintenance CSV export — 2026-12-21

- [x] Export branch-scoped maintenance/inspection intervals and before/after condition.
- [x] Limit the report to 366 days and reject result sets above the configured cap.
- [x] Exclude maintenance notes, customer details, external references and financial fields.
- [x] Neutralize formula-leading CSV strings and mark the response private/no-store.
- [ ] Run report regression and exact-head export/browser acceptance during the final validation phase.


## Delivered increment — Insurance reference identity integrity — 2026-12-21

- Policy and claim references are now unique case-insensitively within the same tenant, Workspace and branch, including legacy mixed-case values.
- Claim-to-policy linking resolves the registered policy case-insensitively while retaining strict tenant/Workspace/branch scope and policy lifecycle/date checks.
- Added Feature coverage for case-variant duplicate policy create/edit, mixed-case policy linkage and duplicate claim identifiers. Tests remain deferred to the consolidated final phase.


## Delivered increment — complete specialist workflow report allowlists — 2026-12-21

- Expanded the reviewed operational CSV field allowlists from 11 to all 23 registered Industry Workflow domains.
- Added safe structured fields for Beauty, Print, HVAC, Catering, General Manufacturing, Car Wash, After-sales, Contracting, Food Retail, General Service, Hair Salon and Retail Trade record types.
- Excluded textarea/free-form, file, customer/patient identity, employee names and financial amount fields from the newly added allowlists; the catalog continues to reject unsafe field types centrally.
- Expanded the report schema regression inventory to cover every newly supported record type. Tests remain authored and deferred to the final consolidated validation phase.


## Delivered increment — report export and least-privilege projection hardening — 2026-12-21

- Generic specialist CSV exports now retain permission-filtered server schemas after central allowlisting, so Distribution order references cannot be reintroduced by a later catalog lookup.
- Distribution report queries select only operational fields required for the aggregate; full run/stop details, customer references and driver identity are not selected. Order manifests are included in the read projection only for Store-authorized users.
- Generic Industry workflow CSV now includes private/no-store and `nosniff` response headers. Regression coverage includes actual generic CSV output, formula-leading user values and workflow-only Distribution report serialization.
- The new tests are authored but not executed; exact-head consolidated validation remains a final-stage gate.


## Delivered increment — Industry Pack 1.26.3: native sports attendance

- Add the server-owned `sports_facility.attendance_entry` record type with an immutable `recorded` state and fields limited to booking reference, member reference, attendance date and attendance result (`present` / `late`).
- Require the booking to be in `checked_in` state, the booking to belong to the same tenant/Workspace/branch, and its date to match the attendance date.
- Require an active or date-valid expired membership in the same branch; reject invalid dates and duplicate member/booking attendance. Enforce booking capacity during attendance creation and again before completion.
- Require at least one valid attendance entry before a checked-in booking can complete. Revalidate member membership and date validity at completion.
- Lock booking details and membership identity/validity changes after linked attendance has been recorded. Keep attendance title server-generated and prohibit name/contact fields; omit member reference from report CSV.
- Add service/UI/schema/CSV regression coverage for check-in lifecycle, missing attendance completion, capacity, duplicate/mixed-case identifiers, other-branch bookings, membership date boundaries, immutable source records and report privacy. Tests are authored but remain unexecuted until the consolidated final validation.
- Bump the trusted Industry Pack version to `1.26.3`; no database migration or financial posting is required.


## Delivered increment — Food Retail canonical Store product linkage

- Added an optional `store_sku` field to Food Retail food lots and batches. Server resolution is constrained by tenant, Workspace and product type; newly linked products must be active.
- Persisted the nullable product reference on the workflow item with a tenant/Workspace composite foreign key. The reference does not create stock or financial movements.
- Added a read-only canonical product card for users with `operations.view`; it shows SKU, name, status and on-hand balance summed only from warehouses in the selected branch. The label explicitly describes recorded on-hand, not available stock.
- Hidden the SKU and product information in schema, detail rows, editable data, workflow history labels and report CSV for members without `operations.view`. An unchanged existing link is preserved during unrelated workflow edits; changing or clearing it requires the Store permission.
- Added regression coverage for lot and batch linking, inactive products, branch-scoped stock totals, safe CSV projection, role redaction and editing a linked item without Store visibility. Tests are authored but remain deferred.


## Delivered increment — Food Retail expiry and batch yield analytics

- Added branch-scoped lot health counts: total, expired, expiring within 7 days, expiring in 8–30 days, missing expiry, quality hold and invalid legacy expiry.
- Added exact planned/actual/waste batch quantity totals grouped by unit, with malformed legacy values counted and omitted safely.
- Report queries select only the necessary JSON paths using a cursor; they do not fetch complete details JSON, personal data or monetary fields.
- Added the Food Retail report panel and Feature regression source for expiry windows, quality hold, per-unit totals, malformed legacy lot/batch values and selected-branch isolation. Tests remain authored and unexecuted pending final validation.
- No inventory, reservation, sales, costing or accounting mutation is performed by this reporting increment.


## Delivered increment — Food Retail lot and batch identity integrity

- Enforced case-insensitive uniqueness of `lot_reference` for food lots and `batch_reference` for food batches within the selected tenant/Workspace/branch and record type.
- Create and edit validation runs under the existing Workspace write lock; updates exclude the current record from their duplicate query.
- Other branches and the alternate record type remain independent namespaces.
- Added regression assertions for mixed-case duplicate creates and edits and for same lot reference reuse in another branch. Tests are authored but remain unexecuted.


## Delivered increment — Food Retail batch quality and output gates

- Food-batch creation applies the configured `require_expiry_date` and minimum remaining shelf-life policy to `best_before`, relative to `production_date` when present.
- Transition to `produced` now requires an explicit actual-output quantity. Transition to `released` rechecks minimum remaining shelf life against the current date and requires the configured quality-check reference.
- Added regression source for missing/short best-before date, missing actual quantity, missing release quality reference and the successful production/quality/release path. Tests remain deferred to the final run.


## Delivered increment — Food Retail canonical Operations supplier linkage

- Added optional `supplier_code` to the Food Lot schema and resolve it case-insensitively to an existing `operations_parties` supplier/both row in the same tenant and Workspace. New links require active supplier status.
- Persisted `linked_supplier_party_id` with a composite tenant/Workspace foreign key. The linked supplier card is visible only to `operations.view` members and shows code, name and current status.
- Users without Operations visibility have supplier_code removed from the definition schema, details, editable fields, history labels and CSV projection. Unrelated edits preserve an existing hidden supplier link; creating, replacing or clearing it requires the Operations permission.
- Added source regressions for case-insensitive supplier code matching, supplier type/status validation, permission redaction, preserved hidden link and denied link changes. Tests remain authored and unexecuted pending final validation.
- The link has no Procurement/Finance side effects: it does not create suppliers, quotes, orders, receipts, stock movements, payables, payments or journal entries.


## Delivered increment — Print Service branch workload analytics

- Added selected-branch metrics for total jobs, overdue open jobs, due within seven days, missing promised dates and malformed historical promised dates.
- Added exact aggregate copies and page impressions (`page_count × copy_count`) by monochrome/colour/unspecified mode. Missing/invalid page counts and invalid copy values are surfaced separately; malformed legacy data does not fail the report.
- The service cursor selects only the required status and promised-date/page-count/copy-count/color-mode JSON paths. No customer identity, file content, price, cost or stock movement is included.
- Added a Persian report card with deadline metrics and color-mode output breakdown. Feature regression source covers branch isolation, overdue/upcoming/missing/invalid dates, copies, page impressions and incomplete page-count values. Tests remain authored and unexecuted until final validation.


## Delivered increment — Catering branch event and food-safety analytics

- Added selected-branch catering report counts for past incomplete events, events in the next 7 days, events 8–30 days away, missing/invalid event dates and missing food-safety references.
- Added a planned guest-count sum from valid integer values; malformed legacy counts are counted and skipped. The UI labels this as planned guests, not attendance.
- The service cursor selects only status, event date, guest count and food-safety-check reference. It does not fetch service location, customer/contact identity, menu details, full JSON payloads or financial fields.
- Added a Persian branch-scoped report panel and Feature regression source for date windows, planned guests, branch exclusion and corrupt historic values. Tests remain authored and unexecuted pending final validation.
- No food preparation, procurement, stock, sales or financial side effect is introduced by reporting.


## Delivered increment — HVAC Service visit and warranty analytics

- Added branch-scoped HVAC metrics for total service orders, overdue scheduled-stage visits, upcoming visits within seven days, missing scheduled timestamps, invalid legacy timestamps and missing warranty references.
- Received requests are not treated as overdue or missing scheduled visits until they enter the scheduled/later lifecycle. Completed/cancelled orders are excluded from overdue/upcoming metrics.
- The report cursor selects only status, scheduled timestamp and warranty-reference JSON path. Serial numbers, equipment IDs, site locations, technician names, service descriptions, customer identity and financial fields are not read.
- Added a Persian report panel and Feature regression source for deadline windows, missing schedule, warranty completeness, other-branch exclusion and privacy of serial/location fields. Tests remain authored and unexecuted.
- No hardware control, equipment configuration, installation instructions or service execution is introduced.


## Delivered increment — Food Retail branch-scoped inventory traceability reconciliation — 2026-12-22

- Added an optional read-only reconciliation between a Food Lot's canonical Store product link plus `lot_reference` and generic Inventory lot-traceability units for the same product in warehouses belonging to the selected branch.
- The branch summary counts matching trace units, sums physical remaining quantity, reports earliest/latest expiry and expired physical remainder, and flags whether the trace expiry range disagrees with the Food Lot expiry.
- The query matches product ID and lot number case-insensitively and joins warehouses using tenant/Workspace plus the selected branch. It does not inspect other branches; rows from branch-local and foreign-branch warehouses remain isolated.
- The projection is available only with `operations.view`. A missing trace match is shown as no match, not zero stock. Physical remaining is explicitly distinguished from free/available quantity; active reservation allocations are not deducted.
- No receipt, lot creation, stock movement, reservation, traceability event or journal posting is made. Generic Inventory remains authoritative for all inventory effects.
- Added regression source for multiple same-branch lot units, exhausted expired trace rows, foreign-branch units with the same product/lot identity, unmatched Food Lots and restricted-role redaction. The tests are authored and remain deferred until the final validation stage.
- Trusted Industry Pack version advanced from `1.26.8` to `1.26.9`.


## Delivered increment — Food Batch branch-scoped Inventory lot reconciliation — 2026-12-22

- Extended the read-only Food Retail Inventory handoff to both linked `food_lot` and linked `food_batch` records.
- Food Lots resolve `lot_reference` and compare generic trace expiry to `expires_on`; Food Batches resolve `batch_reference` and compare generic trace expiry to `best_before`. Both require the same canonical lot-tracked Store product and are matched case-insensitively against traceability lot numbers in warehouses of the selected branch only.
- The existing privacy-safe projection and UI are shared: matching unit count, physical remaining, expiry range, expired physical quantity/count and expiry mismatch. It remains explicitly distinct from free/available stock; reservations are not deducted.
- No Store receipt, production posting, inventory movement, reservation, traceability event, sales, valuation or accounting entry is created. Generic Inventory remains the sole authority for stock effects.
- Extended the Food Retail link regression with a same-branch traceable production batch and an identical batch reference in another branch; expected output is only the selected-branch trace unit. The test also asserts `best_before` matches the trace expiry and that restricted users receive no traceability summary. Tests are authored but remain deferred to final exact-head validation.
- Trusted Industry Pack version advanced from `1.26.9` to `1.26.10`.


## Delivered increment — Auto Service structured Store-linked part requests — 2026-12-22

- Added an independent `part_request` workflow record so an approved Auto Service order can reference multiple requested parts without depending on the legacy free-text `parts_summary` field.
- Each part request is linked to a same-tenant/Workspace/branch `service_order`, requires parent approval before creation, has a case-insensitive unique part reference within that order and cannot be re-parented after creation.
- Requests hold requested quantity, canonical unit, required-by stage and an optional `store_sku`. When supplied, SKU must resolve to an active `operations_products` record in the same Workspace and its unit must match the request unit.
- A linked product is read-only in this workflow: the page shows branch book stock from warehouses in the selected branch only. `operations.view` gates the SKU, product metadata and on-hand amount. Workflow-only roles can edit non-Store fields while preserving the hidden canonical relationship.
- CSV export permits only service order reference, part reference, requested quantity, unit and required-by stage; SKU is excluded from both the CSV allowlist and SQL detail projection.
- No stock reservation, purchasing, receipt, goods issue, inventory movement, consumption, cost, receivable, cash or journal entry is performed. Inventory and Finance retain ownership of those effects.
- Added Unit and Feature source coverage for schema/lifecycle, parent approval, branch isolation, duplicate references, product SKU/unit resolution, branch-only stock visibility, restricted-role redaction/link preservation and no inventory movement.
- Trusted Industry Pack version advanced from `1.26.10` to `1.26.11`. Full tests and quality gates remain intentionally deferred until implementation closure.


## Delivered increment — Auto Service structured requests satisfy the parts prerequisite — 2026-12-21

- Connected the existing `require_parts_summary_before_service` Workspace policy to the structured `part_request` workflow.
- When a service order transitions to `in_service`, the setting accepts either its legacy free-text `parts_summary` or at least one active `requested` part_request for that exact service-order reference within the same tenant/Workspace/branch.
- Cancelled part requests are excluded. The query locks and scopes child request rows; part-request creation already locks and validates the same parent service-order row, so concurrent create/transition operations serialize on the parent.
- The vehicle odometer requirement remains separate and must still be satisfied. The policy change does not create reservation, purchase, receipt, stock movement, consumption, labor cost or financial posting.
- Extended the existing settings regression: a cancelled request does not satisfy the gate, a requested row does, and the odometer gate still blocks until mileage is supplied.
- Trusted Industry Pack version advanced from `1.26.11` to `1.26.12`. Test source only; no tests or quality suites have been run.


## Delivered increment — Auto Service parts policy and Store quantity precision — 2026-12-21

- The existing `require_parts_summary_before_service` setting now accepts either a legacy `parts_summary` or at least one active `requested` part_request linked to the same service order in the selected tenant/Workspace/branch. Cancelled requests do not satisfy the gate; `require_odometer_before_service` remains independent.
- Active child requests are read under lock while the parent order is locked; part-request creation also locks and validates the parent service order, serializing create/transition decisions.
- Structured part-request quantity now enforces positive values, max 1,000,000 and at most four decimal places, matching the canonical Store stock scale. Linked SKUs still require exact canonical product base units.
- Regression source covers cancellation vs active request, the independent odometer gate, valid 2.1250 quantity preservation and rejection of 1.00001 precision. No tests were executed.
- Trusted Industry Pack version advanced from `1.26.12` to `1.26.13`.


## Delivered increment — Recycling canonical Operations supplier identity — 2026-12-22

- `industrial.recycling` `material_lot` now supports an optional `supplier_code` that resolves case-insensitively to an active canonical `operations_parties` supplier/both record in the exact tenant and Workspace.
- The canonical link is persisted through the existing composite tenant/Workspace foreign key. The existing `supplier_reference` remains a separate reference field and is not repurposed.
- The form schema, detail projection and linked supplier metadata are hidden without `operations.view`. Workflow-only users can continue unrelated edits without losing a hidden link; replacing or clearing it requires Operations visibility. Event history stores field names, never submitted values.
- The generic report export intentionally excludes raw `supplier_code`; no supplier creation, quote, purchase, weighing, settlement, stock movement, payment, receivable or ledger entry is performed.
- Added Feature regression source for case-insensitive supplier matching, customer-only/inactive party rejection, CSV projection privacy, field/detail redaction, hidden-link preservation and denied unlinking. Automated tests remain deferred to the final validation stage.
- Trusted Industry Pack version advanced from `1.26.13` to `1.26.14`; settings schema count remains 22.


## Delivered increment — Recycling Store product reference — 2026-12-22

- Recycling `material_lot` can optionally reference an active canonical Store product by `store_sku` in the same tenant and Workspace. The material weight unit must exactly match the product's base unit; edits revalidate the invariant.
- The existing shared page projection displays the product and branch-scoped book stock from warehouses in the selected branch only. The UI explicitly states that the association is read-only and does not create a Store receipt or stock movement.
- The field, detail values, canonical product card and audit-field label are permission-gated by `operations.view`; workflow-only users retain hidden links on unrelated edits and cannot clear them. The generic report export excludes the raw SKU.
- Regression source extends the Recycling supplier-link test with an active product, unit validation path, selected-branch stock balance despite a larger other-branch balance, CSV projection exclusion and restricted-role preservation/denied unlink. No Inventory movement or financial posting is added.
- Trusted Industry Pack version advanced from `1.26.14` to `1.26.15`; tests remain deferred to the final validation stage.


## Delivered increment — Recycling Store lot-traceability read model — 2026-12-22

- Added optional `store_lot_number` for `industrial.recycling` `material_lot`. It can only be recorded alongside an active canonical Store product using `tracking_mode=lot`; the product weight unit must still equal the material weight unit.
- The read-only traceability projection matches product + lot number case-insensitively against generic Inventory traceability units, joined through warehouses in the currently selected branch. It reports only matching unit count and physical remaining quantity; no expiry semantics are inferred for non-food materials.
- The UI labels this as physical traceability, not free/available stock. It excludes other branches and does not create receipts, reservations, movements, settlement or ledger entries.
- `operations.view` gates the lot-reference field, detail/audit projections and summary. Workflow-only edits preserve the hidden value, while changing or clearing the reference is denied. A lot reference without a Store product, or on a non-lot-tracked product, is rejected. Generic exports continue to exclude the raw field.
- Extended the existing Recycling Feature regression source with two same-branch lot units and a larger same-lot balance in another branch, branch-only aggregation, orphan-reference rejection, export/privacy and permission-preservation coverage. Tests remain deferred to the final validation stage.
- Trusted Industry Pack version advanced from `1.26.15` to `1.26.16`.
- MySQL 8.4 CI for parent `0e7130d0499a6f61efba3514dc007461e3392476` now passes the original duplicate-index stage but fails on a second migration defect: `ops_trace_events_reversal_fk` references `(tenant_id, workspace_id, id)` on its own table without a matching composite unique key. The rerun also encounters the already-created traceability-units table left by MySQL's non-transactional failed DDL. This increment adds the missing scoped key to the events table, guards creation of both traceability tables on re-entry, and makes product-column rollback conditional. No successful MySQL migration run has yet confirmed these changes.
- The same parent CI SQLite job stops at the unrelated integrated AI extension registry test after 11 Node subtests; Industry Workflow tests have not executed. Security audit passed. Do not treat authored test code as a test pass.


## Delivered increment — Bakery finished-product Store reference — 2026-12-22

- Added optional `store_sku` to Bakery/Grains `production_batch`, resolving to an active Store output product in the same tenant and Workspace. The batch `unit` must exactly match the product base unit.
- If a linked batch includes `production_lot`, the selected Store product must use lot tracking. Existing branch-scoped Inventory traceability matches the product and production lot, showing selected-branch physical remaining quantity, trace-unit count and the `best_before` match.
- Product and lot summaries are read-only; batch create/prepare/update does not create Store receipts, stock movements, reservations, ingredient consumption or ledger postings. `operations.view` gates the field and all linked metadata; generic CSV export excludes raw `store_sku`.
- Added regression source for exact unit validation, non-lot product rejection, branch book stock and lot traceability, CSV exclusion, permission redaction, hidden-link preservation, denied unlink/replacement and unchanged Store balances. Tests remain authored only; no manual test command was run.
- Trusted Industry Pack version advanced from `1.26.16` to `1.26.17`; 22 settings schemas retained.


## Recycling — branch operational evidence report — 2026-12-22

- The report sums recorded non-hazardous material-lot net weights exactly by group and unit, keeps kg and ton totals separate, and shows record counts plus grade distributions.
- It counts incomplete source/weigh-ticket/grade/external-settlement references by lifecycle stage, and quarantines invalid/zero/negative weights from totals.
- The report is branch scoped and reference-only. It does not expose supplier identifiers, ticket or settlement reference values, agreed rates or money, and does not create weigh events, stock changes or journal entries.


## Recycling — aggregate-only operational evidence CSV — 2026-12-22

- Added branch-scoped, throttled `reports/recycling-evidence.csv`, with a report-page download link and a 404 guard for non-Recycling profiles.
- The CSV includes only lifecycle counts, evidence-completeness counts, quality-grade totals and exact material-group/unit weight sums. Supplier identities, Store SKU, lot numbers, source/weigh-ticket/settlement reference values, agreed rates, financial amounts and ledger details are excluded.
- The response uses UTF-8 BOM, CSV formula-injection-safe string handling, `private, no-store` and `nosniff` headers. Feature regression source checks the exported totals, headers and private-value exclusion.
- Trusted Industry Pack version advanced from `1.26.18` to `1.26.19`; 22 settings schemas retained. Tests are authored only and remain unexecuted pending final validation.


## Wood/MDF — read-only Store board identity — 2026-12-22

- Added optional `store_sku` to `wood_mdf` `production_job`, resolving case-insensitively to an active Store product in the same tenant and Workspace.
- The generic linked-product projection shows SKU/name/unit and selected-branch book stock only. It deliberately does not convert `sheet_count` into another unit, auto-reserve/issue materials, or create a stock/ledger posting.
- `operations.view` gates the field and the linked product card; workflow-only users retain a hidden link on unrelated edits and cannot clear it. Generic report export excludes the raw SKU.
- Added regression source for cross-branch stock exclusion, role redaction, hidden-link preservation, denied unlink, CSV exclusion and unchanged Store balances. Tests remain authored only; no manual test command was run.
- Trusted Industry Pack version advanced from `1.26.19` to `1.26.20`; 22 settings schemas retained.


## After-sales — read-only Store product identity — 2026-12-22

- Added optional `store_sku` to After-sales `support_case`, resolving to an active canonical Store product in the same tenant and Workspace. The common linked-product card displays Store identity and selected-branch book stock under `operations.view`.
- Product identity is intentionally not treated as purchase proof, warranty evidence, entitlement, serial-number match, or repair eligibility. Warranty and purchase references remain separate evidence fields and are not inferred or auto-populated. No parts are reserved or consumed.
- Workflow-only users cannot see the field/card; unrelated edits preserve the hidden relationship and unlinking is denied. Generic report export excludes the raw SKU.
- Added Feature regression source for same-Workspace active product matching, absence of implied warranty/purchase evidence, report exclusion, restricted-role redaction, hidden-link preservation, denied unlink and unchanged Store balance. Tests remain authored only; no manual test command was run.
- Trusted Industry Pack version advanced from `1.26.20` to `1.26.21`; 22 settings schemas retained.


## After-sales — selected-branch serial identity read model — 2026-12-22

- Support cases with a canonical same-Workspace Store product configured for serial tracking now compare their recorded `serial_number` against Inventory traceability units in warehouses of the selected branch only.
- The projection exposes only match status, matching trace-unit count and recorded physical remainder; it never creates or modifies trace units, reservations, movements, sales, warranty evidence or accounting records.
- A serial present in another branch is deliberately not reported as a selected-branch match. The UI explicitly states that a match is not proof of purchase, warranty coverage, ownership or repair eligibility; no match in this branch does not rule out records in other branches.
- The read model is gated by `operations.view`; users without it receive no serial traceability projection. No migration or external RMA/warranty-provider integration is introduced.
- Extended the existing After-sales Feature regression method with a serial available only in another branch and a second serial in the selected branch, plus permission-redaction assertions. Total workflow Feature method count remains 77. Test source has not been executed.
- Trusted Industry Pack version advanced from `1.26.21` to `1.26.22`; 22 settings schemas remain.


## After-sales — external RMA reference and Operations service-center identity — 2026-12-22

- Added optional `rma_reference` and `rma_supplier_code` to the server-owned After-sales support-case schema. The reference is captured from an external provider; the supplier code resolves case-insensitively to an active canonical Operations supplier/both party in the same tenant and Workspace.
- Reuses the existing canonical `linked_supplier_party_id` relationship and current `operations.view` permission gate. Users without Operations visibility cannot see either RMA field, the linked service-center card, details, editable values or audit field labels. Unrelated edits preserve the hidden relationship; clearing/replacing it requires Operations visibility.
- The card identifies a reference-only service center/RMA relationship. It does not submit a request to an external provider, verify purchase or warranty, authorize repair, reserve/consume parts, or create inventory, payment or ledger entries. Generic report export excludes both RMA fields.
- Extended the existing After-sales Feature regression method with a same-Workspace active supplier fixture, RMA reference, supplier link, redaction, safe hidden-link preservation and denied unlink assertions. Feature source count remains 77. Tests remain unexecuted pending final validation.
- Trusted Industry Pack version advanced from `1.26.22` to `1.26.23`; 22 settings schemas retained.


## After-sales — optional RMA evidence gate for replacement readiness — 2026-12-22

- Added `require_rma_reference_and_supplier_before_replacement` to the server-owned `after_sales.operations` settings schema, with a backward-compatible default of `false`.
- When enabled, a support case whose `resolution_type` is `replacement` cannot move to `ready` unless it has an external `rma_reference` and `rma_supplier_code` matching an active canonical Operations supplier/both party linked to that same case in the same Workspace.
- The policy is enforced in the service transition boundary, not just UI. The linked provider is re-read under lock and must still be active and match the supplied code. Missing RMA reference and missing/inactive/mismatched provider produce field-level validation errors.
- The setting does not submit an RMA request, establish warranty or purchase proof, approve the provider's decision, or reserve/consume replacement parts. Existing installations retain the disabled default; other support-case resolutions are unaffected.
- Added regression source to the existing After-sales settings Feature method for the two missing-evidence cases and successful completion with a valid active provider. Added a unit default assertion. Tests remain unexecuted pending final consolidated validation.
- Trusted Industry Pack version advanced from `1.26.23` to `1.26.24`; 22 bounded settings schemas remain.


## Industry Pack — after-sales aggregate report and route registry closure — 2026-12-22

- Added After-sales aggregate-only analytics and CSV report; the report query and UI are branch-scoped, use only a bounded status/reference projection, and exclude case/customer/product/serial/supplier values and all free text.
- Registered the After-sales CSV, Recycling evidence CSV and both Distribution exports in the server-owned `industry_workflows` route/report contribution catalogue. Also registered the detail-update and delivery-line mutation routes that were previously absent from the contribution allowlist.
- Added a registry unit test ensuring every operational industry workflow route/report is included in the trusted module contribution set; the existing manifest-wide route existence test verifies the names resolve through Laravel's route registry.
- Updated the route/permission matrix and coverage counts: 12 industry workflow routes, six report endpoints, 38 Registry Unit methods, 19 Catalog Unit methods and 78 Feature methods.
- These tests are authored and await the consolidated final run; no successful test result is claimed here.


## Rental contribution inventory closure — 2026-12-22

- Reconciled the Rental module's server-owned contribution allowlist against `routes/rental.php`. Added the previously omitted calendar, maintenance overview/mutations, contract print and two dedicated report exports (overdue contracts and upcoming returns), bringing the module catalogue to all 26 actual named Rental routes and five report exports.
- Added Registry Unit regression for all 26 route names, actual Laravel route existence, the `workspace.profile:commercial,rental` middleware, report allowlist inclusion and 10-per-minute export throttles.
- Updated the route/permission matrix and acceptance/gap inventory. This is capability metadata alignment; it does not add public booking, e-signature or policy-dependent financial actions.
- Registry Unit source count is now 39. Tests remain authored pending the consolidated final run.


## Complete module route contributions — Rental, Manufacturing, Projects — 2026-12-22

- Reconciled three module registries against their real route files.
- Rental now declares 26 routes and five report routes.
- Manufacturing now declares 24 routes; no separate report route is declared because its route file currently exposes no standalone report endpoint.
- Projects and Project Accounting each declare the complete 28-route project surface and the period report.
- Added Registry Unit assertions for route allowlist inclusion, actual named-route existence and the expected profile middleware.
- Registry Unit source count is now 41. No test result is implied until exact-head CI completes.


## Core module route coverage expanded — 2026-12-22

- Server-owned route contribution sets are now aligned with all currently named routes in Operations (62), Store (15), Restaurant (37), Gaming (31), Hospitality (24), Finance (83), Rental (26), Manufacturing (24), Projects/Project Accounting (28) and Industry Workflows (12).
- Business-wide route contributions include all 33 Payroll endpoints plus Loyalty entry. Store purchase-payment endpoints are associated with Store profile middleware. Procurement evidence CSVs are report contributions under Operations; advanced finance exports are report contributions under Finance.
- Registry Unit source count is 41. The existing all-manifest named-route invariant will validate the expanded lists. No passing result is claimed until the final exact-head run.


## Auto Service operational report — 2026-12-22

- Added branch-scoped stage/evidence analytics and count-only CSV for Auto Service orders. The server selects only status, approved evidence-reference fields and promised date; vehicle/customer/technician identifiers and service narrative are excluded.
- Report counters include open/in-service/quality-check/ready/delivered orders, missing inspection/estimate/customer approval/technician/QC/delivery evidence and promised-date completeness/overdue state.
- Endpoint is profile-gated, throttled and returns `private, no-store` + `nosniff`; it creates no stock, finance, customer or vendor side effects.
- Regression method count has increased to 80 Industry Workflow Feature methods. Tests remain deferred until implementation closure.


## Insurance and Sports count-only operational reports — 2026-12-22

- Insurance adds branch-scoped policy/claim stage, 30-day expiry-risk and evidence-completeness metrics, excluding all monetary values and raw provider/policy/claim references.
- Sports adds branch-scoped membership status/expiry, booking state/date and attendance-result counters, excluding member and facility/instructor identifiers.
- Both surfaces include Persian dashboard panels and throttled, profile-gated aggregate CSV downloads with privacy/security headers.
- Feature regressions cover branch isolation and private-value exclusion. Industry Pack version is now 1.26.25; Registry Unit source count 42; Industry Workflow Feature source count 82. Tests remain pending.


## Insurance and Sports report-page completion — 2026-12-22

- Finished the previously incomplete frontend wiring: TypeScript interfaces, Inertia props, Persian aggregate metric panels and selected-branch CSV links for Insurance and Sports.
- Added a Node frontend contract test and registered it in the package script used by CI. It checks the report/service/route/controller contract and privacy copy.
- Registry Unit source count 42; Industry Workflow Feature source count 82; Industry Workflow Catalog Unit count 19. These source counts do not represent successful execution.
- Remaining validation gates are exact-head SQLite/MySQL suites, Wayfinder/static/OpenAPI/frontend/build/dependency audits, plus owner WAMP browser and accessibility acceptance.


## Bakery, MDF, Medical and Beauty aggregate-report coverage — 2026-12-22

- Added four branch-scoped specialist report payloads and CSV routes. Bakery reports exact decimal quantities by unit and best-before risk; MDF reports job stages, sheet counts and evidence completeness; Medical reports administrative appointments only; Beauty reports appointment/package status and reference completeness.
- Added one Feature regression for the four profiles, including branch isolation, expected metrics, CSV headers and private-value exclusion.
- Added a React report panel and download link for every profile, and a frontend contract suite covering the page props/panels/routes.
- Industry Workflow contribution inventory now contains 19 routes/13 report endpoints. Registry Unit source count 43; Industry Workflow Feature source count 83.
- Final CI remains required; no passing status is claimed until exact-head results finish.


## Final implementation expansion and validation handoff — 2026-12-23

- Trusted Industry Pack version: `1.26.26` (platform `1.0.0`). Current source inventories: 44 Registry Unit methods; 19 Workflow Catalog Unit methods; 84 Industry Workflow Feature methods; 5 frontend specialist-report contract tests.
- Industry Workflow contribution metadata is aligned to 19 current named routes / 13 report endpoints, with module gates and export throttles asserted by Registry Unit tests.
- Added exact profile gates to all branch-level Restaurant, Gaming and Hospitality route groups, with route-by-route regression coverage.
- Corrected the Payroll slip-payables rollback order so the composite foreign key is dropped before its backing unique index. MySQL 8.4 migrations passed on current HEAD; full suite remains in progress.
- Current exact HEAD is `30d9adadee232b366f0a29ee8dffff38d27d6d2e`. Dependency audits passed. Industry-focused SQLite, full SQLite, full MySQL and Static/Frontend/OpenAPI/Build runs are queued or in progress; no result is inferred from queued jobs.
- Remaining acceptance gates: complete exact-head CI, owner WAMP RTL/mobile/browser/accessibility walkthrough, and official manual/edition/kit confirmation for external vendor parity. No merge or protected-branch change was made.


## Final privacy pass — 2026-12-23

- Closed a report privacy gap where individual titles/raw references could still appear in the generic overdue/upcoming lists beside aggregate specialist analytics. The service now skips those queries and returns empty lists for 13 aggregate-only profiles; the page hides the detail-list section for the same allowlist.
- Added Feature and frontend contract assertions. Exact-head tests/static/build remain pending; do not promote the branch until they finish and owner-side browser/RTL/accessibility review is complete.
- Current test source counts: Registry Unit 44, Workflow Catalog Unit 20, Industry Workflow Feature 87, frontend report contracts 8; Industry Pack Installation Feature tests 13; Industry Pack Management HTTP tests 7.

## Auto Service — canonical Store inventory reservation lifecycle — 2026-12-26

- Structured part requests are linked to an approved same-branch service order and canonical active Store products/warehouses.
- The service workflow reserves canonical Inventory stock on `requested → reserved`, consumes the reservation and posts the standard stock movement on `reserved → consumed`, and releases it on `reserved → cancelled`. Idempotency and branch/permission checks are enforced at the service boundary; the linked reservation appears in the read model.
- Store/Operations metadata remains hidden from workflow-only roles. The integration does not create an invoice, Payroll calculation, WIP/labor cost or Finance journal.
- Regression coverage covers reservation creation, consumption, release, idempotent replay, branch isolation and restricted-role privacy. Latest branch CI is being rerun after fixture/revision fixes; no green exact-head MySQL claim is made here.
- Technician labor capture and approval are now implemented in the shared Industry Workflow domain: labor entries are linked to an approved same-branch service order, require whole-minute start/end precision, reject overlapping submitted/approved time for the same technician, and move through draft/submitted/approved/rejected states. Approval is separately gated by `operations.manage`; approved entries are immutable. The Auto Service report exposes submitted/approved counts and validated approved minutes by work type without exporting technician identity, work summaries or parent references.
- Labor entries remain evidence/time records only: they do not post payroll, cost, inventory movements or ledger entries. Remaining work is policy-backed labor costing/rates/overtime/payroll-boundary design, invoice/journal handoff, workshop shift/capacity planning, fuller repair history and official product edition/kit verification.
