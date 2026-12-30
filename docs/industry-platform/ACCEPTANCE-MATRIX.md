# Acceptance Matrix

| Area | Acceptance condition | Required evidence |
|---|---|---|
| Manifest parser | Valid data-only manifest loads; unknown/unsafe fields fail closed | Schema and registry unit tests |
| Industry Pack management authorization | Active Workspace members with `workspace.view` may read pack metadata; only roles with `workspace.manage` may configure settings/modules or enable/disable the installation. Member write attempts return 403 for all four mutation routes and must leave installation revision and immutable event count unchanged. Subscription-quota read-only workspaces remain readable but all mutations are denied. | `test_workspace_member_can_view_pack_metadata_but_cannot_manage_installation`; `test_tenant_user_without_workspace_membership_cannot_read_or_manage_a_pack`; `test_quota_read_only_workspace_hides_industry_pack_write_controls`; `test_workspace_owner_can_view_and_manage_pack_installation_lifecycle`; exact-head CI pending |
| Inventory min/target reorder policy | A policy is unique per Workspace/warehouse/product, uses exact four-decimal minimum and target values with target above minimum, and is revisioned/idempotent with append-only audit events. Exact replays are no-ops; conflicting keys and stale revisions fail closed. Only assigned branch managers may create/read policies for their branches. The policy is advisory only and must not create purchases, reservations, movements, balances or ledger entries. | `test_inventory_reorder_policies_are_branch_scoped_revisioned_and_idempotent`; exact-head SQLite/MySQL 8.4, migration rollback/reapply and full Operations MySQL CI pending. |
| Profile inventory and contributions | Registry represents 73 profile definitions (72 selectable profiles plus one legacy compatibility manifest); all 72 selectable profiles have valid commercial/industrial/contracting organization-type mappings and profile modules map to server-owned route/navigation/permission/report contributions | `registry_exposes_a_versioned_manifest_for_every_existing_workspace_profile`; `registry_distinguishes_active_packs_from_legacy_compatibility_profile`; `every_selectable_profile_resolves_to_a_supported_organization_type` (44 Registry Unit methods total); `selectable_profiles_exclude_the_legacy_compatibility_entry`; `every_manifest_route_contribution_resolves_to_an_existing_named_route`; `manifest_permissions_are_all_assignable_by_the_workspace_role_catalogue`; `manifest_publishes_role_specific_permissions_from_the_existing_workspace_policy` (all 73 registered profiles); `test_legacy_compatibility_profile_cannot_be_used_to_create_a_new_workspace`; [PROFILE-ROUTE-PERMISSION-MATRIX.md](PROFILE-ROUTE-PERMISSION-MATRIX.md) |
| Occupational catalogue breadth | All 27 visible official APEX categories map to selectable Workspace profiles; standalone specialist product listings and the broader vendor marketing claim are kept as separate evidence scopes | `OCCUPATIONAL-DOMAIN-MATRIX.md`; `PROFILE-ROUTE-PERMISSION-MATRIX.md`; current count: 72 selectable profiles plus one compatibility-only profile; eight supplementary trade profiles are mapped to secondary reseller evidence, not manufacturer parity |
| Specialist workflow coverage | 65 profiles resolve to 23 server-owned workflow definitions; each record type declares field validation, initial status and a closed transition graph | `tests/Unit/IndustryWorkflows/IndustryWorkflowCatalogTest.php` (20 Unit tests); `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php` (87 Feature methods, including all 65 workflow-bound profile create paths, schedule conflicts, insurance, Distribution, sports attendance, Food Retail, Print Service, Catering and HVAC report regressions); exact-head CI remains pending |
| Profile-specific record types | Shared retail domain exposes only record types allowed by the selected Workspace profile; invalid cross-trade types fail closed in the service | `retail_profiles_expose_only_trade_relevant_record_types`; `test_retail_profile_rejects_record_types_from_another_trade`; `PROFILE-ROUTE-PERMISSION-MATRIX.md` |
| Supplementary occupations | Eight additional safe categories have profile-specific business types and bounded record-type allowlists; sporting-goods retail is distinct from a sports venue | `additional_reseller_trade_profiles_are_bound_to_safe_shared_workflows`; all-profile create-path Feature regression; source evidence tagged as secondary reseller material |
| Medical data minimization | Appointment administration uses a fixed system title, no direct patient contact fields, UUID-only opaque reference, fixed localized appointment-kind options, HTTP rejection of unlisted free-form kinds, and no free-form clinical or transition notes | `test_medical_appointment_uses_a_generic_title_and_rejects_personal_contact_fields`; `test_medical_appointment_can_be_created_through_the_http_route_without_patient_contact_fields`; `test_medical_appointment_http_route_rejects_unlisted_appointment_types`; `test_medical_appointment_transition_rejects_free_form_notes_at_http_and_service_boundaries`; `medical_practice` schema and owner browser acceptance |
| Sports facility and instructor conflicts | An active facility booking cannot overlap another active booking using the same facility, even with a different instructor; an instructor cannot be double-booked across different facilities. Touching end/start boundaries are allowed, edits are revalidated, and cancelling a booking releases the slot. The branch attendance summary filters to booking references visible on the current page in MySQL/SQLite before applying its 10,000-row cap; it selects only booking reference and attendance result and never reads member/contact identifiers. | `test_sports_medical_and_beauty_workflows_require_their_operational_evidence` asserts a single SQL summary lookup includes only the visible booking reference, excludes unrelated attendance and does not select member/contact identifiers; schedule regression remains `test_scheduled_workflows_prevent_resource_conflicts_and_allow_back_to_back_slots`; exact-head CI pending. |
| Sports, medical and beauty stage evidence | Sports memberships require member references before activation; facility bookings require booking/attendance references; a member attendance entry is accepted only for a checked-in booking in the same branch, on the booking date and inside the referenced membership's validity period. One member can be recorded once per booking; capacity is checked when creating entries and before booking completion. Attendance records use a system title, reject personal/contact fields, and CSV exports omit member references. Medical appointments require confirmation/attendance references without clinical fields; beauty services require consent/completion references only. | `test_sports_medical_and_beauty_workflows_require_their_operational_evidence`; `test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe`; exact-head CI pending |
| Sports membership renewal resolution | Membership references remain unique within each branch; a renewed membership must receive a new reference. Attendance creation and booking completion validate the referenced record's active/expired status and validity dates. Duplicate references are rejected, and malformed or ambiguous legacy matches fail closed. Branch attendance summary reads are filtered by the current page's normalized booking references on MySQL/SQLite before the bounded scan. | `test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe`; `test_sports_medical_and_beauty_workflows_require_their_operational_evidence`; exact-head Industry MySQL and general suite evidence. |
| MDF production lifecycle | MDF jobs require a work order, formula/waste estimate, quote, customer approval, material-issue reference, assembly/QC evidence and delivery handover; no machine-control or cutting instructions are exposed | `test_wood_mdf_job_requires_order_approval_material_and_quality_evidence_through_delivery`; exact-head CI pending |
| Occupational stage evidence | Auto-service transitions require inspection/estimate, customer approval, technician, labour, final QC and delivery receipt/date; bakery release/sale requires lot, production, QC and Store reference; recycling closure requires weigh ticket, grade, agreed rate and external settlement reference/date; insurer claims require document, insurer case and decision references at their respective stages without Lenya ledger posting | `test_specialist_record_details_can_be_updated_through_revisioned_http_route`; `test_bakery_and_recycling_records_require_operational_evidence_before_release_or_settlement`; exact-head CI pending |
| Auto Service labor approval and aggregate reporting | Labor time must attach to an active service order in the same branch; intervals must have whole-minute precision, be bounded and ended, overlapping technician intervals are rejected at submission, only Operations managers can approve/reject, and approved/submitted records are immutable. Reports expose branch-scoped aggregate counts and approved minutes by allow-listed activity only; no technician name, work summary, parent reference, payroll or journal data is exported. | `test_auto_service_labor_entries_require_manager_approval_and_reject_overlaps`; `test_auto_service_operational_report_is_branch_scoped_and_excludes_vehicle_and_customer_details`; `tests/Frontend/IndustryPacks/industry-reports-contract.test.mjs`; exact-head CI pending |
| Auto Service bay and technician capacity scheduling | Planned service orders require a paired start time and duration and at least one assigned bay or technician. Same-branch bay and technician overlap is rejected on creation and revisioned edits; touching end/start boundaries are valid, cancelled orders release their resource slot, and unassigned scheduling cannot bypass capacity checks. | `test_scheduled_workflows_prevent_resource_conflicts_and_allow_back_to_back_slots`; `test_auto_service_planned_orders_require_a_complete_slot_and_an_assigned_resource`; `test_auto_service_schedule_is_created_and_rescheduled_through_http_routes`; `tests/Frontend/IndustryPacks/industry-reports-contract.test.mjs`; exact-head CI pending |
| Schedule edit and release | Editing a sports, medical, beauty or salon reservation re-runs resource-overlap checks; cancelling the reservation releases the slot for a replacement booking; adjacent back-to-back bookings remain valid | `test_scheduled_workflows_prevent_resource_conflicts_and_allow_back_to_back_slots`; exact-head CI pending |
| Workflow read-model search and pagination | Search is restricted to title/reference (never raw details); profile-specific record-type/status filters and bounded 25-item pagination preserve branch scope and global status counters | `test_specialist_workflow_read_model_filters_and_paginates_without_searching_private_details`; exact-head CI pending |
| Terminal record protection | Detail editing is rejected whenever the server-owned transition graph has no outgoing transition; representative delivered vehicles, delivered MDF jobs, sold batches, settled lots and closed claims remain immutable | `test_specialist_record_details_can_be_updated_through_revisioned_http_route`; `test_bakery_and_recycling_records_require_operational_evidence_before_release_or_settlement`; insurance claim lifecycle test; exact-head CI pending |
| Revisioned detail updates | Existing specialist records can update allow-listed detail fields with optimistic revision, payload-bound idempotency, append-only `details_updated` events and per-domain relationship/schedule guards; read-only members receive no raw edit payload | `test_specialist_record_details_can_be_updated_through_revisioned_http_route`; member/viewer denial; exact-head CI pending |
| Delivery cancellation | A draft/planned delivery run can be cancelled only after all registered stops have been cancelled; stops cannot be cancelled after dispatch | `test_delivery_run_cancellation_requires_each_registered_stop_to_be_cancelled_first`; exact-head CI pending |
| Distribution run/stop lifecycle | Dispatch requires exactly the declared contiguous stop sequence; stops progress only after dispatch; a run cannot close until every stop is delivered or returned; pre-dispatch cancellation requires all registered stops to be cancelled; closed runs reject new stops | `test_distribution_run_requires_complete_stop_set_before_dispatch_and_resolution_before_close`; exact-head CI pending |
| Workflow tenant/event integrity | Every item/event is tenant/workspace/branch-scoped; audit events reject Eloquent update/delete; writes enforce active branch membership, role permission, revision and item/branch-bound idempotency | 87 Industry Workflow Feature tests for all 65 profile create paths, resource-conflict prevention on create/edit and cancellation-based slot reuse across sports/medical/beauty/salon workflows, same-branch active insurance policy/claim links with validity dates, unique references and documentation/case/decision gates, distribution run/stop parent references with in-range unique sequences, complete dispatch/closure/cancellation lifecycle, revisioned detail updates with payload-bound idempotency, terminal-state edit denial, plus HTTP/service lifecycle, branch/member denial, localized select read models and immutable event history enforced by Eloquent plus SQLite/MySQL triggers; exact-head CI remains pending |
| Branch membership scope | A workspace member with no active assignment to the requested branch cannot read branch workflow data; assignment to a branch is required for non-owner/admin users | `test_workspace_member_without_active_branch_membership_cannot_read_workflow`; existing branch-scoped authorization path |
| Industry Workflow custom Workspace roles | A custom role scoped to one Workspace receives only its stored `industry_workflows.view/manage` grants; the branch assignment remains an independent boundary; view-only custom roles cannot create records, and a manager assigned to one branch cannot read another branch. | `test_custom_workspace_roles_authorize_industry_workflow_service_with_branch_scope`; existing Workspace custom-role isolation and branch-viewer tests. |
| Schedule resource conflicts | Active sports-facility, medical, beauty-clinic and salon appointments cannot overlap on the same facility, practitioner, room, specialist or staff resource; adjacent back-to-back appointments remain valid | `test_scheduled_workflows_prevent_resource_conflicts_and_allow_back_to_back_slots`; workspace-row lock plus schedule query index; exact-head SQLite/MySQL concurrency checks remain pending |
| Linked occupational records | An insurance claim must reference a policy in the same branch and within its validity dates; a delivery stop must reference an open same-branch run, use an in-range sequence and must not duplicate a sequence or sales order within that run | `test_insurance_claim_requires_a_same_branch_policy_and_an_in_period_report_date`; `test_distribution_stops_require_an_open_run_and_unique_in_range_sequences`; exact-head CI remains pending |
| Delivery stop sales order link | A delivery stop must reference an existing finalized (`posted`) sales order in the same tenant, Workspace and branch. The workflow item stores the scoped sales-order FK; changing the order reference updates the relation, and the first valid transition backfills older rows while refusing stale/mismatched relations. A draft, missing or other-branch order is rejected without creating a stop. Order references are unique within a run; an optional comma/semicolon/newline manifest must contain each stop order exactly once before dispatch. Create/update, stop transitions and dispatch require `store.view` in addition to industry-workflow permissions. The delivery workflow does not post inventory or ledger entries. | `test_distribution_stops_require_an_open_run_and_unique_in_range_sequences`; `test_distribution_run_manifest_accepts_only_its_posted_branch_orders_before_dispatch`; `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management`; `test_distribution_run_requires_complete_stop_set_before_dispatch_and_resolution_before_close`; exact-head CI remains pending |
| Delivery quantity integrity | Aggregate delivered/returned values are non-negative decimal values with no more than four fractional places; a positive return requires delivery and cannot exceed it. When line allocations exist, aggregate delivered is derived from the sum of base-unit order-line allocations and cannot be independently edited. Sales-return quantity remains read-only from the canonical Sales order line. Delivery data never posts inventory, cash or ledger entries. | `test_distribution_stop_quantities_use_exact_precision_and_return_cannot_exceed_delivery`; exact-head CI remains pending |
| Distribution per-order-line fulfilment | A linked posted same-branch Sales order exposes every product line in its stock/base unit. A stop allocation submits exactly all and only those product lines, preserves exact four-decimal quantities and snapshots the base unit. Cumulative active allocations plus already-posted Sales returns cannot exceed each order line; canonical returns reduce the remaining and per-stop maximum delivery quantities and are never mutated by this workflow. The current stop's partial state needs positive but incomplete line delivery; final delivered state requires each order line to be resolved by delivered quantities across stops plus actual canonical Sales returns, and the current stop must itself have positive delivery. Failed stops cannot retain positive delivered allocations. Revision and payload-bound idempotency protect updates; `store.view` and branch scope guard reads/writes. The delivery-line database foreign key must bind `(tenant, workspace, branch, stop)` to the exact parent stop, and query projections must filter both line and stop by branch/order. No stock, return, cash or journal posting is created by the Distribution workflow. | `test_distribution_delivery_line_allocations_reconcile_posted_order_items_without_posting_stock_or_finance`; `test_distribution_delivery_line_database_scope_matches_the_parent_stop_branch`; `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management` (owner, Store-only, Finance-only and workflow-only access); exact-head CI remains pending |
| Distribution Store visibility | A member with Industry Workflow view/manage but without `store.view` can still read ordinary run/stop statuses and generic reports, but cannot create/update/transition linked stops or dispatch. Sales-order reference and order-line detail fields are omitted from definition schemas, item detail/edit payloads and CSV exports; line allocation payloads/routes are unavailable without `store.view`; linked-order and manifest reconciliation counts/states are null rather than revealing relation existence. | `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management`; exact-head CI remains pending |
| Distribution delivery line export | The dedicated CSV exports only active per-order-line fulfilment in the selected tenant/Workspace/branch, requires `store.view`, and refuses more than 5,000 rows. It includes posted order reference, SKU/product, base-unit ordered quantity, per-stop delivery, cumulative delivery, canonical Sales returns and remaining quantity. Formula-like cells are neutralized; response is private/no-store/nosniff. Customer/driver identities, notes/free text, unit price, cost, currency and collection/payment fields are not exported. | `test_distribution_delivery_line_allocations_reconcile_posted_order_items_without_posting_stock_or_finance`; `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management`; exact-head CI remains pending |
| Distribution delivered-stop collection | A stop can collect only after positive order-line quantities are recorded and the stop is partially or fully delivered; it must point to a posted Sales order and a same-branch open/partially-paid canonical receivable. The caller needs `store.view` and `finance.manage`; account, branch, currency, exchange rate and remaining balance are checked by `FinancialDocumentService`. The payment uses the existing receivable payment, journal, balance update and idempotency path; exact retries remain no-ops after the receivable becomes paid, while conflicting payloads are rejected. SMS notices require enabled transactional settings, granted party consent and an active Workspace template; webhooks require an active configured endpoint. No cash-shift session or second ledger path is created. | `test_distribution_stop_payment_replay_is_idempotent_after_receivable_is_fully_paid`; `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management`; `FinancialDocumentService::receiveReceivable`; exact-head CI pending. |
| Distribution collection visibility | The order-wide receivable total, received amount, remaining amount, currency and payment status come only from a journal-backed canonical `financial_receivables` row linked to the posted Sales order and a same-branch `ledger_entries` row. Both `store.view` and `finance.view` plus the same active branch scope are required. Invalid negative/overpaid amounts or a status that disagrees with the received/total amounts fail closed with no summary. Store-only roles receive order-line details but no collection amounts; finance-only roles receive neither Sales order nor collection details; workflow-only roles receive no linked collection projection. Delivery quantity is never interpreted as payment; authorized stop collection delegates receipt, payment and journal posting to the existing Finance service. | `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management`; exact-head CI remains pending |
| Distribution fulfilment report | The selected tenant/Workspace/branch report shows the 20 most recent Distribution runs, registered versus expected stops, valid same-branch posted-order links, manifest validity/completeness and stop status counts. It requires `store.view` in addition to Industry Workflow report access; an oversized legacy snapshot is marked limited. It excludes order numbers, customer/driver identities, payment details and financial values. | `test_distribution_report_reconciles_branch_manifest_and_linked_stops_without_order_or_customer_details`; `test_distribution_order_link_requires_store_view_permission_in_addition_to_workflow_management`; exact-head CI remains pending |
| Specialist select read models | Values stored as stable option keys are rendered with the server-owned localized option labels | `test_specialist_workflow_read_model_localizes_select_values`; catalog option/label integrity Unit test |
| Payroll migration replay | The payroll correction cancellation migration tolerates existing cancellation columns and foreign key, and can be re-applied twice on SQLite without duplicate-column failure; the MySQL 8.4 workflow independently verifies migration rollback/reapply outside a transactional PHPUnit test | `test_payroll_correction_cancellation_migration_can_be_reapplied_when_fields_already_exist`; exact-head SQLite replay test and dedicated MySQL 8.4 rollback/reapply workflow |
| Compatibility-only profile | `commercial.legacy` remains resolvable for existing Workspace data but is excluded from new-workspace profile/pack options and rejected by both HTTP validation and domain service | `test_legacy_compatibility_profile_cannot_be_used_to_create_a_new_workspace`; `selectable_profiles_exclude_the_legacy_compatibility_entry`; `WorkspaceProfileCatalog::selectableProfiles/selectableIds` |
| Dependency graph | Missing dependency, incompatible version and cycles are rejected | Resolver contract tests |
| Versioning | Install/upgrade records exact definition version and platform version | Migration + upgrade tests |
| Workspace scope | An installation in Workspace A is never resolved in Workspace B | Cross-workspace feature tests |
| Tenant scope | Cross-tenant IDs cannot read/update installations | IDOR/security tests |
| Entitlement | Pack capability cannot bypass plan module entitlement | Entitlement feature tests |
| Permissions | Every write operation checks server-side permission | Role matrix tests |
| Idempotency | Replayed install/upgrade requests do not create duplicate state/events | Concurrency/idempotency tests |
| Disable | Disable hides entry points and preserves all historical data | Lifecycle regression tests |
| Existing profiles | Legacy profile IDs still resolve through compatibility adapter | Existing profile/access tests |
| Onboarding | User selects family, pack, required and optional features; invalid choices are blocked | Browser + server validation tests |
| Branding | Authorized Workspace owner can update business identity and approved logos | Feature tests |
| Media validation | False MIME, malformed image, excessive dimensions and disallowed file type are rejected | Upload-security tests |
| Media isolation | Other Workspace cannot resolve or download private logo assets | Cross-tenant/workspace tests |
| Employee presentation | Active member sees authorized Workspace branding only | Membership + browser tests |
| Lenya identity | Global Lenya logo/name/attribution remain present | Frontend contract and browser tests |
| Vertical workflow | Every shipped pack has a complete create/read/update/transition/report path as relevant | Vertical feature tests and operational acceptance |
| Accounting | Every posted financial event reconciles to the canonical ledger; reversals are auditable | Ledger integration tests |
| Branch scope | Operational records cannot be read or changed across unauthorized branches | Security tests |
| Localization | RTL, supported calendar and currency precision behave correctly | Frontend and domain tests |
| Accessibility | Keyboard, labels, focus, contrast and status feedback pass supported checks | Browser accessibility tests |
| Quota read-only projection | Rental, procurement, Industry Pack and branding pages hide or disable mutation controls when the active Workspace is not entitled to writes; backend writes remain rejected | `test_read_only_quota_hides_rental_and_finance_mutation_controls`; `test_read_only_quota_hides_all_procurement_mutation_permissions`; `test_quota_read_only_workspace_hides_industry_pack_write_controls`; `test_quota_read_only_workspace_hides_brand_write_controls_and_rejects_updates` |
| External integration | Real provider sandbox/live contract is verified and failures are recoverable | Provider contract and integration tests |
## Fixed Asset v1 acceptance

Detailed entity, lifecycle and security requirements are in [FIXED-ASSET-DOMAIN-SPEC.md](FIXED-ASSET-DOMAIN-SPEC.md). The V1 implementation includes register creation, optional editable source purchase reference, category/branch/status/search filters, branch-aware mutation controls, allowed lifecycle transitions, disposal, append-only event history, physical stocktake reconciliation and a private branch-filtered register CSV that excludes financial values and free-form notes. The feature suite in `tests/Feature/Finance/WorkspaceFixedAssetTest.php` covers duplicate code/negative amount, invalid date/currency/non-member custodian, branch viewer write denial even with an over-granted custom permission, branch and Tenant/Workspace isolation, filtered Inertia read model, register/stocktake exports, lifecycle history immutability and no automatic journal posting.

Do not mark the domain passed until the exact current SQLite/MySQL 8.4 test runs finish successfully, format/static/frontend checks pass, and the owner completes real-browser RTL/responsive/keyboard acceptance in WAMP. Depreciation is explicitly not part of V1 until an approved policy exists.


No row should be marked Passed until the exact implementation and its tests exist on the mission branch and the relevant test result has been observed.

## Procurement v1 acceptance

Detailed workflow scope and known limits are in [PROCUREMENT-DOMAIN-SPEC.md](PROCUREMENT-DOMAIN-SPEC.md). The first implementation adds:
- Workspace-scoped requisition drafts/revisions, draft-time stock snapshots, submission-time stock refreshes, versioned role-chain policy and retained approval rounds.
- Submission locks and revalidates the warehouse as active and requires its current branch to match the requisition snapshot; all products and purchase units are revalidated before stock snapshots are refreshed and an immutable refresh event is recorded. Confirm no stock is reserved or changed.
- Optimistic edit concurrency: stale revision submissions are rejected without overwriting newer request fields or line items.
- Requester/approver separation, branch-scoped read/write access, and workspace-wide policy controls.
- Supplier quote line matching, same-currency comparison, separate price/quality/delivery scores, award reason and quote validity checks.
- Budget commitment holds/releases separate from ledger actuals; after complete receipt and ledger posting of every supplier payable, the commitment is reconciled with the actual payable total and variance without duplicating journal or inventory work. Reconciled payable amounts continue consuming budget capacity and cannot be committed a second time.

The procurement read model must also hide every mutation permission (request, approve, evaluate, manage, policy and conversion) when the active Workspace is read-only due to subscription quota; this is covered by `test_read_only_quota_hides_all_procurement_mutation_permissions`.

- Exact retries of the same approver decision and reason do not append another approval event; conflicting decisions by that actor are rejected. Exact retries of the selected quote award and reason remain no-ops before and after purchase-order conversion. Coverage is included in `test_request_can_be_approved_sourced_converted_received_and_budget_reconciled`.
The purchase-order conversion control must require both `procurement.manage` and the profile-specific order permission (`operations.manage`, `store.manage` or `projects.manage`). A custom role with only the order permission must not see the conversion action; this is covered by `test_purchase_order_conversion_control_requires_procurement_and_store_permissions`.

The operational request register CSV is read-only, capped at 5,000 rows and applies the same Workspace/branch scope as `procurement.view`. It must omit requester identity, department/purpose/justification, line notes, supplier quote values and all monetary amounts, neutralize formula-leading cells and send private/no-store/nosniff headers. Branch scope and free-text/amount omission are covered by `test_branch_scoped_manager_cannot_view_other_branch_or_change_workspace_policy`; exact-head CI remains pending.

The receipt-inspection CSV is read-only, capped at 5,000 rows and scoped through the procurement-originating PO and receipt warehouse branch. It includes classification and discrepancy quantities only; it omits inspection reasons, follow-up notes/references, supplier/actor identity and all commercial amounts. It must neutralize formula cells and return private/no-store/nosniff headers. Coverage is included in `test_request_can_be_approved_sourced_converted_received_and_budget_reconciled`; exact-head CI remains pending.

Before marking Passed, exact-head SQLite and MySQL 8.4 runs must pass. Test at least sequential approval ordering, requester self-approval denial, return/resubmit history, branch isolation, budget over-commit prevention and release/re-hold, quote expiry/currency/item mismatch, atomic PO conversion retry, multiple partial receipts, no reconciliation before full receipt, no reconciliation while any receipt payable is unposted, posted-payable reconciliation with variance capture, idempotent reconciliation retry, post-reconciliation budget over-commit prevention, and zero duplicate stock/ledger posting. UI/browser, RTL/accessibility and owner WAMP acceptance remain separate checks. Monetary thresholds, vote quorum, request consolidation and category crosswalk remain outside V1.


## Rental upcoming return report acceptance — 2026-12-21

- Only active contracts with expected return date from organization-local today through today + 7 days are included.
- Results are restricted to the selected Tenant/Workspace/branch and joined to assets in the same branch; overdue, later-due and other-branch contracts are excluded.
- Report and dashboard metric use the same organization timezone and seven-day window.
- CSV is capped at 25,000 rows, streamed, private/no-store, nosniff and formula-safe. It excludes customer identity/contact, notes, financial values and accounting references.
- The report is read-only and does not alter contract state or trigger notices, penalties, payments or journal entries.
- Regression coverage: `test_upcoming_return_report_is_branch_scoped_bounded_and_excludes_customer_and_financial_data`. Authored, not executed.

## Rental Goods V1 acceptance — refreshed 2026-12-21

The full domain, lifecycle, authorization, event, idempotency and ledger contract is specified in [RENTAL-GOODS-DOMAIN-SPEC.md](RENTAL-GOODS-DOMAIN-SPEC.md).

Detailed scope is implemented by `WorkspaceRentalService`, `RentalFinancialService`, `WorkspaceRentalController`, `routes/rental.php`, the rental domain migrations and the Workspace Rental page.

The current `tests/Feature/Rental/WorkspaceRentalWorkflowTest.php` contains **17 Feature test methods** covering:

1. Asset registration, booking idempotency, confirmed-booking and active-contract overlap rejection, and same-key payload mismatch.
2. Full-scope summary counts with bounded page lists and subscription-quota read-only control behavior.
3. Retirement restrictions, maintenance scheduling/overlap, maintenance cancellation and restoration rules.
4. Branch/tenant/Workspace/record isolation, custom-role write boundaries, viewer privacy and quota-enforced backend denial.
5. Handover/return, late/damage settlement, partial receipts, balanced ledger entries, deposit refund limits and idempotent finance events.
6. Contract print customer/finance permission boundaries.
7. Idempotent branch asset transfer; confirmed bookings, active contracts and active maintenance block the transfer; destination branch must be active and accessible and cannot be viewer-only.
8. Branch-scoped overdue, upcoming-return and maintenance CSV exports with caps, local-date handling, private/no-store/nosniff headers and exclusion of customer identity, notes and financial values.
9. The view-only regression additionally covers the internal month calendar: a booking and active contract spanning January–February appear in the selected February month, the month query is validated, and customer names remain redacted for viewer access.

**Validation history:** Five original Rental lifecycle/security methods ran inside the full SQLite PHPUnit suite on predecessor `dbfb5af4d4d997084023d7ba97ea7f22fff29814`; that predecessor's migration rollback/reapply also passed. The remaining tests and later assertions were authored after that run. They have **not** been executed against the current feature HEAD. Historical CI results do not validate this branch's current SHA.

Do not mark Rental Goods V1 Passed or merge-ready until exact-head SQLite/PHPUnit, static quality, frontend contract/build, MySQL 8.4 migration/full-suite/rollback-reapply and Composer/npm audit are all green. Real-browser RTL/responsive/keyboard/accessibility/visual acceptance in owner WAMP is a separate required gate.

**Implemented internal scope:** monthly calendar with previous/next navigation, overlap-aware bookings/contracts/maintenance, 500-item display cap and role-based customer redaction; asset transfer is branch-safe and idempotent; core contract/utilization/maintenance/overdue/upcoming-return reports and exports exist.

**Still gated / incomplete:** public self-service booking, identity/authentication, consent, payment, cancellation and jurisdiction-specific contract/legal rules; electronic signature provider integration; richer analytics/dashboard metrics under explicit role/privacy definitions; and exact-head/local-owner acceptance. The inspected vendor page does not prove full rental lifecycle parity, so Lenya's implementation remains V1 rather than full vendor parity.

## Fixed Asset stocktake acceptance contract

- Create only within an active Workspace branch the actor is authorized to manage; viewer-only branch memberships are read-only.
- Snapshot up to 5,000 non-disposed fixed assets, with immutable initial identity/status fields.
- Count each item as found/missing; found items require a valid condition and only active Workspace/branch custodians may be assigned.
- Each count uses the item revision and payload-bound idempotency; cross-session, cross-Workspace or cross-branch item IDs must be rejected.
- Session counters reflect pending/found/missing; completion is blocked until every item is counted.
- Cancellation requires a reason and preserves the snapshot and event history.
- Stocktake history events cannot be updated/deleted by ORM or direct database statements.
- Missing items do not change asset status, carrying value, stock quantity or ledger balances automatically.
- Exact-head tests, migration rollback and browser acceptance are pending the final validation stage.


## Industry workflow operational report acceptance

- Report queries must remain within the active tenant, Workspace and authorized branch and resolve the domain from the Workspace's server-owned profile.
- Include total, per-type and per-status counts, open overdue items, scheduled items in the next seven days and a 30-day daily creation trend.
- Exclude customer contact data, arbitrary JSON detail payloads and financial amounts.
- Overdue and upcoming operational counts exclude terminal statuses derived from each record type's state graph.
- Route must be registered in the Industry Pack allow-list; exact-head tests and browser acceptance remain pending final validation.


- Stocktake CSV export revalidates tenant/Workspace/branch access, streams the session snapshot, excludes financial/customer fields and hardens formula-like text.


## Stocktake discrepancy review acceptance

- Missing and damaged/maintenance findings become open management discrepancies.
- Only authorized actors with stocktake management permission and branch access may resolve them.
- Every action requires an explanatory note; transfer/maintenance/disposal-documentation actions require a reference.
- Resolution requires optimistic revision and payload-bound idempotency; repeated same-key same-payload submission is harmless and mismatched payload is rejected.
- Resolution events are append-only and tied to the correct session/tenant/Workspace.
- A resolved "disposal documentation" does not dispose the underlying asset or change any ledger.
- Session completion remains rejected if any item is pending count or has open resolution status.


## Specialist report export acceptance

- Export route inherits active Workspace, profile/domain and authorized branch checks from the Industry Workflow service.
- Record-type and status labels must come from the same resolved server-owned profile as the export query.
- Export rejects counts above 5,000 before streaming; the underlying query also uses a hard limit of 5,000.
- Only type, reference, title, status, scheduled/due dates, quantity/unit and timestamps are exported.
- Contact names/phones, arbitrary details JSON, amount/currency and ledger information are omitted.
- Spreadsheet-formula-like cells are prefixed; CSV response includes UTF-8 BOM and private/no-store headers.
- Exact-head tests and browser acceptance remain pending the final validation stage.


## Rental asset transfer acceptance

- Actor has `rental.manage` and source-branch write access; destination is active, in the same tenant/Workspace, accessible and not viewer-only for the actor.
- Asset must be available and in good condition.
- Confirmed booking, active contract, or scheduled/in-progress maintenance blocks transfer.
- Stale revisions and reused idempotency keys with different payloads are rejected; same-key identical retries do not duplicate events.
- Successful transfer increments revision, updates the branch and creates an immutable source-branch transfer event with destination and reason.
- Existing booking, contract, payment, stock and ledger records are unchanged.
- Browser/WAMP and concurrency testing remain pending final validation.


- Receipt inspection reclassification is rejected while a discrepancy is in supplier-contacted, return-recorded or credit-recorded state; an explicit closure is required before reinspection.
- Rejection returns a field error in the Procurement UI and leaves the prior inspection, resolution and events unchanged.


## Staged blind inventory stocktake acceptance

- Legacy immediate stocktake route remains unchanged and is not silently converted to staged behavior.
- A staged session must be created only for an active, authorized warehouse in the active tenant/Workspace; the actor must satisfy the existing inventory write and branch-scope rules.
- Snapshot includes only active product-type SKUs with inventory tracking enabled; session cap is 5,000 items.
- Round count is restricted to 1, 2 or 3. Every item must be counted exactly once in every round before advancing.
- Count values, system balance and all previous round values remain hidden during counting, including in event payloads/read models.
- Same-key/same-payload count retries are no-ops even after the active round advances; reusing the key for different quantity/unit/note/actor is rejected.
- After all rounds, only an authorized inventory manager may see all round values and the start snapshot and approve one final quantity plus a note per item.
- Finalization requires every item approved and is atomic. Before any delta is applied, all product, warehouse and balance rows are locked and each balance must still match its snapshot quantity, snapshot timestamp and maximum immutable inventory-movement ID.
- If any product is inactive, any balance row is missing/changed or any movement would violate reserved-stock constraints, the entire finalization rolls back and the session remains in review.
- Successful deltas use the existing inventory movement/idempotency service; no direct balance rewrite is allowed.
- Count rows and session events reject UPDATE/DELETE in SQLite/MySQL. Cancellation records a reason and does not change stock.
- CSV/XLSX count import performs read-only preview, strict snapshot SKU/unit reconciliation and explicit confirmation before persisting counts.
- Count basis can be all tracked products or only non-zero stock. An optional variance threshold is calculated from the round average and requires a documented manager explanation for over-threshold approval.
- Barcode/SKU scanning resolves only against the immutable session snapshot; keyboard-wedge scanners can populate the scan field. Camera-based scanning is not claimed.
- Focused tests cover import preview non-mutation, scope, variance approval and barcode/SKU lookup; they are authored but not executed.
- Final exact-head tests, browser/WAMP and physical scanner acceptance remain pending.


- A quantity change followed by a restoring movement must still block finalization even when on-hand quantity returns to the snapshot value.
- A failure on any single item's reserved-stock floor must roll back every other item adjustment in the same session.
- Five staged stocktake feature tests have been added but remain unexecuted pending final validation.

## Industry Pack 1.12.0 — added acceptance scenarios

- Auto service: configured promised-date, mileage and parts-summary gates are checked at approval/service transitions.
- Sports facility: instructor requirement and maximum booking duration are checked before confirmation.
- Native attendance capture is allowed only after a same-branch facility booking reaches `checked_in`; the referenced membership must be active or expired but cover the attendance date, and the attendance date must match the booking date.
- One member may have only one attendance entry per booking. Entries cannot exceed booking capacity; the booking cannot complete without at least one valid attendance entry, and completion revalidates membership status/date, booking date and capacity.
- Attendance entries have a server-generated title, prohibit user-supplied title/contact name/contact phone, and are terminal/immutable. Booking details cannot be edited after attendance; membership identity/date changes cannot invalidate saved attendance.
- Attendance report CSV includes booking reference, date and attendance result but excludes member reference and all personal/contact data. The regression exercises duplicate/mixed-case refs, branch isolation, date validity, capacity, blocked completion, post-attendance immutability and export privacy. Tests are authored but not executed pending the consolidated final validation.
- Beauty clinic: appointment duration and room/commission-policy requirements are checked before starting service.
- Each scenario includes a successful transition after the configured evidence is supplied. These regressions are authored but not yet executed.


## Industry Pack 1.13.0 — additional operational acceptance

- Wood/MDF production jobs exceeding the Workspace maximum estimated-waste percentage cannot move to `planned`.
- Recycling source traceability can be required before allowed non-hazardous material lots move to `weighed`.
- Both policies are validated and enforced by the server-side workflow service; schema defaults preserve existing workflows.
- No machine-control, hazardous-material handling, external settlement or accounting posting is added.


## Industry Pack 1.14.0 — hair salon and property agency

- Hair salon: configured appointment-duration ceiling and optional staff schedule evidence are checked before confirmation; optional service-price reference is checked before work starts.
- Property agency: when enabled, a visit time is required before negotiation and a listing reference before reservation.
- The settings are optional and backward-compatible by default. They do not perform property valuation, legal drafting or regulated financial calculations.


## Industry Pack 1.15.0 — administrative medical appointment scheduling

- The workspace-configured duration ceiling (5–480 minutes) is checked by the server before an administrative appointment is confirmed.
- The default is the existing domain maximum. Only the appointment duration is affected; no clinical content or direct identity/contact fields are introduced.
- The authored feature regression checks rejection above the setting and a successful correction/confirmation within the limit; it has not been executed.


## Industry Pack 1.16.0–1.25.0 — added acceptance

- Car wash: optional bay assignment, wash-staff and service-price evidence are checked at their respective workflow boundaries; the optional `require_schedule_before_service` policy (default off) requires a parseable scheduled start and positive integer duration before `in_service`. Same-branch bay/staff conflicts are checked on create and reschedule; cancellation releases the slot, and back-to-back boundaries remain valid. Aggregate report/CSV projections exclude plates, staff identifiers, free-form titles and other-branch records.
- After-sales: warranty, inspection and resolution references can be required before the relevant support-case stages.
- Stone processing: dimensions or recorded area can be required before quotation, and a quality-check reference before ready status; no machine settings are collected.
- Print/HVAC: print file and promised delivery references before approval, finishing selection before finishing; HVAC site, equipment and technician references at scheduling/inspection/service stages.
- Catering: menu, preparation and food-safety references can be required before confirmation/preparation/ready.
- General manufacturing: actual quantity (including zero) and quality reference can be required before release.
- Contracting: due date, valuation and approval references can be required before approval/certification/completion.
- Insurance: one administrative schema supports policy/claim document gates and issuance quote/commission/installment references. Claims remain administratively linked to a same-branch policy.
- All toggles default off. They are server-enforced. Automated underwriting, coverage calculations and financial execution are not part of acceptance.
- Corresponding regression tests are authored and remain unexecuted pending the final validation stage.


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


## Industry Pack 1.26.0 — General Manufacturing handoff acceptance

- When disabled (default), generic production release behavior is unchanged.
- When enabled, `manufacturing_order_reference` and `manufacturing_product_sku` are required before release.
- The referenced order must be `completed`, have a non-null `completed_at`, and match the active tenant, Workspace and branch.
- The Manufacturing product's name and SKU must match the generic production job.
- The exact `produced_quantity` from Manufacturing must equal the generic production job's `actual_quantity`; decimal comparison is exact and does not use binary floating point.
- Missing, cross-branch, incomplete, wrong-product/SKU and different-quantity references are rejected. A valid completed same-branch reference permits release.
- The handoff is read-only: no second stock receipt, material issue, WIP entry or ledger posting is emitted by Industry Workflow.
- Regression tests are authored but not executed pending the final validation phase.

## Insurance lifecycle acceptance — 1.26.1

- Policy identity and validity dates are mandatory before activation.
- Claim documentation is mandatory before insurer submission.
- Insurer case reference is mandatory before review; insurer decision reference is mandatory before decision-recorded and closure.
- These are always-on workflow invariants, not Workspace switches.
- Optional settings are limited to insurer quote and commission-policy references before issuance, and installment-plan reference before activation.
- Unit/Feature regression code is authored but not executed; exact-head acceptance remains pending.

## Manufacturing handoff strengthened — Industry Pack 1.26.2

- A generic manufacturing release now requires more than a `completed` order flag: the order's net produced quantity must still meet its planned quantity after reversals.
- The server verifies that a `manufacturing_production_outputs` row exists for that order/product/warehouse and is linked to a corresponding immutable `operations_inventory_movements` entry of type `manufacturing_output`, with matching quantity and the same order reference.
- The existing same-tenant/Workspace/branch, product name/SKU and exact produced-quantity checks remain in force.
- The new Feature fixture includes a completed order with no posted output receipt and confirms it is rejected. The positive case includes both the output row and canonical inventory movement. No additional stock movement or ledger post is created by the Industry Workflow.
- No migration was added; inventory and WIP ownership remain inside Manufacturing. Regression tests are authored but not executed pending final validation.

### Manufacturing net-output handoff regression

The 1.26.2 handoff regression now includes a completed order with a real inventory output receipt but net produced quantity below its planned quantity. This represents an order after a partial output reversal. The reference must be rejected even though the status and original receipt row still exist. This is an authored regression; execution remains deferred.


## Acceptance coverage — generic inventory traceability continuation

- A manual outbound lot adjustment with an unknown lot is rejected without posting a movement; an exact-lot adjustment reduces only that lot's remaining quantity.
- A serial outbound adjustment with more or fewer serial identities than its base quantity is rejected; an exact serial selection consumes only the listed identity.
- Inventory page trace balances and immutable trace events are read-only and scoped to the actor's permitted warehouse branches.
- Quick lot/serial stocktake deltas succeed only with exact lot/serial identities and required expiry metadata; mismatched or missing identities are rejected without posting the stocktake.
- Staged blind counts capture quantities in immutable count rounds, then require the manager to provide the exact lot/serial allocation during approval; completion applies the identity-aware adjustment atomically.
- CSV/XLSX staged count import remains quantity-only; exact trace identities are supplied in manager review before session completion.
- Regression methods are authored but intentionally unexecuted until final validation.


## Multi-stage inter-branch traceability acceptance

- A branch transfer can include lot-tracked and serial-tracked products across distinct source and destination branch warehouses.
- Shipping moves exact trace units to the generated in-transit warehouse; receiving moves those same identities to the selected destination warehouse.
- Lot allocation follows FEFO order; lot number and expiry date are preserved. Serial numbers are preserved as individual unit identities.
- Transfer-out and transfer-in trace events carry the transfer source reference and both warehouse endpoints.
- Completion is allowed only after the in-transit stock balance is empty; the temporary warehouse is then deactivated.
- Regression coverage has been authored and remains unexecuted pending final validation.

## Standalone inventory reservation acceptance

- A standalone reservation may target only an active stock-controlled product with tracking mode `none`, in an active warehouse the actor may manage.
- The reservation is rejected when free stock (`quantity - reserved_quantity`) is insufficient; no reservation rows or balance changes remain after rejection.
- Repeating the same payload-bound idempotency key returns the original reservation set without increasing reserved quantity twice.
- Releasing a reserved item decreases reserved quantity only; consuming it decreases on-hand and reserved quantities and creates one canonical inventory movement.
- Repeating the same release/consume request key does not duplicate events or inventory movements.
- Lot/serial products are rejected until reservations can carry exact trace identity allocations.
- Branch managers can reserve/release/consume only within their managed branch; read projections return only permitted warehouse reservations.
- The regression methods have been authored; they remain intentionally unexecuted until final validation.

## Inventory Data Exchange export acceptance

- The lot/serial export includes tracking identity, expiry, received/remaining quantities, active immutable reservation allocations and exact free quantity.
- The movement-history export is limited to the caller's active tenant, Workspace and allowed branch IDs; date and search filters apply to the movement source query.
- Movement-history CSV/XLSX excludes unit/total cost, valuation currency, free-form movement reason, actor identity and source document IDs.
- Both resources require `operations.view`, recheck permission/branch scope in the worker and use the existing formula-safe private export pipeline.
- Traceability-event export includes source type and endpoint names only; source IDs and actor identifiers are omitted. A branch-scoped user must not see cross-branch transfer events even when one endpoint belongs to their allowed branch.
- Regression coverage is authored in `test_branch_scoped_inventory_balance_movement_and_event_exports_preserve_privacy`; it remains unexecuted until final validation.
## Rental maintenance export acceptance

- The maintenance CSV includes asset code/name, maintenance type/title, priority/status, planned interval, completion date, before/after condition and revision.
- The query is restricted to the selected tenant, Workspace and branch; an asset must match the same branch as its maintenance record.
- Date windows longer than 366 days and exports over the report row cap are rejected.
- Free-text notes, customer details, external maintenance references, payment values and accounting data are excluded.
- CSV formula-leading strings are neutralized and the response is marked private/no-store.
- Regression coverage is authored in `test_maintenance_report_export_is_branch_scoped_bounded_and_excludes_private_notes`; test execution remains deferred.

## Fixed Asset physical stocktake reconciliation — V1 implementation

- Asset stocktake sessions snapshot active assets in one branch and keep source identity/status fixed at session creation.
- Each item records found/missing status, observed condition, location and custodian with revision/idempotency controls.
- Missing and damaged/maintenance observations open management review. A separately authorized manager records an evidence-based resolution; no automatic write-off, disposal, status change or journal is posted.
- Sessions cannot complete with pending counts or unresolved discrepancies.
- Private CSV export includes snapshot, count evidence, resolution status/action/reference and attribution; financial values and customer data are excluded.
- Regression coverage is authored in `WorkspaceFixedAssetTest.php`; execution remains deferred to final validation.


## Industry Workflow CSV and Distribution report privacy acceptance

- Generic Industry Workflow CSV exports are tenant/Workspace/selected-branch scoped, bounded to 5,000 records, streamed, private/no-store, and include `X-Content-Type-Options: nosniff`.
- Domain detail columns must pass both the central report allowlist and the permission-filtered record schema. Fields removed by a module permission cannot be reintroduced by the controller during serialization.
- Every registered workflow record type must have a non-empty operational export allowlist, and every included field must exist in its server-owned schema and must not use `textarea`, `richtext` or `file` types.
- The report query must select only the allowlisted JSON detail paths as individual columns; it must not select the complete `details` JSON payload. Restricted Distribution order-reference paths must be absent from the query for roles without `store.view`.
- CSV string values beginning with formula-trigger characters (including after leading control/space characters) are neutralized before `fputcsv`.
- Distribution roles without `store.view` may see operational run/stop state but must not receive order references, manifest content, linked/unlinked reconciliation counts, customer references or driver identity in either the report payload or generic CSV.
- Distribution report read projections select only route name, expected stop count, stop run reference and stop sequence for workflow-only viewers. Manifest references are selected only when Store view permission is granted. Complete stop/run JSON detail payloads are not selected for report aggregation.
- The custom-role Feature regression exercises the real report and CSV endpoints, and checks that seeded private order/customer/driver values are absent. These regression assertions are authored but remain unexecuted until the consolidated final validation stage.


## Food Retail canonical Store product links

- Food lots and food batches may optionally resolve `store_sku` to an active `operations_products` product in the same tenant and Workspace. The workflow row stores a nullable composite-FK-backed `linked_product_id`; a missing or inactive SKU is rejected for a new link.
- The link is a reference only. It must not create or adjust stock, reservations, purchase receipts, sales, valuation, tax or ledger entries. The Store product remains the authority for every inventory and financial effect.
- The linked product card may show SKU, name and status only to members with `operations.view`. Its on-hand quantity is a read-only total across warehouses in the selected branch only, and must be labelled as recorded on-hand rather than available stock.
- Members without `operations.view` must not receive `store_sku`, product details, branch stock or SKU-change event labels in page data, editable data or report CSV. They may still edit unrelated workflow fields on an already-linked lot/batch; the existing product link must remain unchanged. Creating, replacing or clearing a link requires `operations.view`.
- Regression coverage checks canonical lot and batch links, same-Workspace SKU resolution, inactive product handling, exact selected-branch on-hand totals, report exclusion, redaction and preserving unrelated edits for workflow-only roles. Source tests are authored but not executed before final validation.


## Food Retail branch-scoped inventory lot and batch reconciliation

- A Food Lot linked to a canonical lot-tracked Store product matches `lot_reference`; a Food Batch linked to the same kind of product matches `batch_reference`. Both look up generic Inventory traceability lot numbers for the same product and only warehouses in the selected branch. Expected expiry is `expires_on` for Food Lots and `best_before` for Food Batches.
- The read-only summary returns matching trace-unit count, sum of physical remaining quantity, earliest/latest expiry, expired-unit count and expired physical remainder. It flags a mismatch when canonical trace expiries differ from the Food Lot expiry.
- The summary is available only with `operations.view`. It must not query other branches, expose source IDs/actors, or imply free/available stock; active reservations are not deducted.
- A missing matching trace unit is shown as “no match” rather than zero Store stock. Food Lot metadata is never used to create, update, receive or reserve inventory.
- The regression seeds multiple Food Lot trace units, an expired unit, an unmatched Food Lot, a Food Batch trace unit and the same batch reference in another branch. It asserts branch-only physical remainder, expired remainder, expected-expiry match/mismatch, unmatched state and operations-permission redaction. Source assertions are authored but unexecuted pending final exact-head validation.
 
## Food Retail expiry and batch analytics

- Lot-expiry analytics are calculated only from `food_lot` records in the selected tenant/Workspace/branch and classify total lots, expired, expiry within 7 days, expiry in 8–30 days, missing expiry, quality hold and malformed legacy expiry values.
- Batch analytics are calculated only from `food_batch` records in the selected branch. Planned, actual and waste quantities are summed exactly and grouped by the stored unit; different units must never be combined.
- The report query selects only required JSON paths (`expires_on`, `planned_quantity`, `actual_quantity`, `waste_quantity`, `unit`) and never loads complete details payloads, personal data or monetary fields.
- Malformed legacy expiry/quantity values are counted and skipped without failing the report. A unit with no valid batch rows is not displayed.
- The page labels values as operational summaries only; no stock availability, recipe cost, sale, valuation or ledger effect is inferred. Tests cover date windows, unit-separated exact sums, corrupt legacy rows and branch isolation. Tests are authored but remain pending final exact-head validation.


## Food Retail branch-scoped lot and batch identifiers

- `food_lot.lot_reference` and `food_batch.batch_reference` must each be unique case-insensitively within the same tenant, Workspace, branch and record type.
- Create and edit operations recheck the canonical reference under the Workspace write lock; an edit excludes its own record from the duplicate search.
- The same textual reference may be used by a different branch or by the other record type. A duplicate/mixed-case collision in the same branch returns a field validation error and leaves the record revision/event history unchanged.
- Regression source covers mixed-case duplicate creates and edits for both record types and confirms the same lot reference is accepted in another branch. Tests remain deferred to exact-head validation.


## Food Retail batch production and release integrity

- When Workspace Food Retail settings require an expiry date or minimum remaining shelf life, a food batch must include `best_before`. If `production_date` is present, its best-before date must be at least the configured minimum number of days later.
- A food batch may not transition to `produced` until `actual_quantity` is present. A value of zero remains valid for a recorded zero-output outcome; numeric validity follows the server-owned field schema.
- Before transition to `released`, the service rechecks the best-before date against the current minimum remaining shelf life and requires `quality_check_reference` when `require_quality_reference_before_release` is enabled.
- Tests cover missing and short best-before dates, missing actual output, missing quality reference, and the successful produced/quality-checked/released lifecycle. Regression source is authored but awaits final validation.


## Food Retail canonical Operations supplier links

- Food lots may optionally resolve `supplier_code` to an existing `operations_parties` row in the same tenant and Workspace with type `supplier` or `both`. A new link requires an active supplier; a customer-only, missing or inactive party is rejected.
- The workflow item stores only the canonical nullable `linked_supplier_party_id`, protected by a composite tenant/Workspace foreign key. No supplier record is created or edited by this workflow.
- Members need `operations.view` to create, replace or clear the supplier link or see supplier code, name and status. Without it, `supplier_code` is removed from the server-provided form schema, detail rows, editable data, change-history labels and report CSV; the linked supplier payload is null.
- Workflow managers without `operations.view` can edit unrelated food-lot fields while preserving the existing supplier link. Attempts to clear or change the hidden link are denied and do not advance the revision.
- The canonical supplier card can show active/inactive status for an already-linked party. An existing link is retained if the party later becomes inactive; inactive parties cannot be used for new links.
- Supplier links are reference-only. They do not create purchase orders, quotes, receipts, stock movements, payables, payments or ledger entries. Procurement remains the authority for purchasing and supplier transactions.
- Regression source checks case-insensitive code resolution, supplier/both type restrictions, inactive supplier rejection, customer-only rejection, Store/Operations permission redaction, hidden-link preservation, denied unlink/create, and absence from CSV field projections. Tests are authored but remain pending final exact-head validation.


## Print Service branch workload analytics

- Print-job analytics are calculated only from the selected tenant/Workspace/branch and the `print_job` record type.
- The summary counts total jobs, overdue non-terminal jobs, non-terminal jobs due within seven days, missing promised dates and malformed legacy promised dates. Delivered/cancelled work is not counted as overdue.
- Copies and page impressions are summed separately. Page impressions are `page_count × copy_count` only when both are valid; copies with a missing page count remain in copy totals and increment the missing-page count.
- Totals are split by `mono`, `color` and unspecified color mode. The report never combines monetary amounts or estimates print pricing/material consumption.
- Query cursors select only status and the promised-date/page-count/copy-count/color-mode JSON paths; no full details payload, customer identity, file reference/content or financial fields are read.
- Malformed legacy dates/numeric fields are counted and skipped without failing the report. Tests cover overdue/upcoming/missing dates, exact copies/page impressions, color separation, invalid values and other-branch exclusion. Test source is authored and pending final exact-head validation.


## Catering event and food-safety analytics

- Catering analytics are calculated only from `catering_order` records in the selected tenant/Workspace/branch.
- The report includes total orders, past events that are not completed/cancelled, events in the next 7 days, events 8–30 days away, missing event dates, invalid historic dates, missing food-safety-check references, and the sum of valid planned guest counts.
- Guest counts must be integer values within the server-defined range; malformed historic values are counted and skipped without failing the report. Cancelled catering orders remain in the total order count but are excluded from upcoming/past-incomplete counts, food-safety completeness and planned guest totals.
- The query uses a cursor selecting only status, event-date, guest-count and food-safety-check-reference JSON paths. It must not load `service_location`, menu content, customer/contact identity, full details JSON or financial fields.
- Planned guest totals are not attendance counts and do not trigger food preparation, procurement, inventory, sales or accounting actions. Tests cover date windows, branch isolation, safety-reference completeness, corrupt legacy dates/guest counts and absence of location data in the summary. Tests remain pending final exact-head validation.


## HVAC service visit and warranty completeness analytics

- HVAC analytics are calculated only from `service_order` records in the selected tenant/Workspace/branch.
- The report counts total service orders, overdue visits and visits due within the next 7 days for records that have entered a scheduled/later lifecycle stage. It also counts missing scheduled timestamps, invalid legacy timestamps and missing warranty references.
- Completed/cancelled records are excluded from overdue/upcoming metrics. A received request is not considered overdue or missing a schedule until it reaches the scheduled workflow stage.
- The cursor selects only status, top-level scheduled timestamp and `warranty_reference` JSON path. It must not select serial number, equipment identifier, site location, technician name, service summary, customer identity, full details JSON or financial values.
- Malformed historic timestamps are counted and skipped; the report does not fail. Tests cover past/upcoming/missing schedule, warranty-reference completeness, selected-branch isolation and no serial/location data in the analytics response. Tests are authored but await final exact-head validation.


## Auto Service structured part requests and Store read-only handoff

- Auto Service exposes a separate `part_request` record so one approved service order can carry multiple structured part lines without overloading the free-text `parts_summary` field.
- Each request must reference an existing `service_order` in the same tenant, Workspace and branch. New requests require the parent service order to be in `approved`, `in_service` or `quality_check`. Part references are unique case-insensitively within the parent order; the parent service-order reference cannot be changed after creation. Requested quantities must be positive, no greater than 1,000,000 and have no more than four fractional digits to match the canonical Store inventory scale. When a SKU is linked, the request unit must exactly match the product's base unit.
- The request stores part reference, requested quantity, unit and required-by stage. Its title is system-generated and customer contact fields are prohibited.
- Optional `store_sku` resolves only to an active canonical `operations_products` product in the same Workspace. When linked, requested unit must match the canonical product unit. The page displays product identity and book stock for the selected branch only; inventory in another branch is excluded.
- `store_sku`, linked product data and branch stock are hidden unless `operations.view` is granted. Workflow-only users can still manage other request fields without losing the hidden product relationship.
- CSV allowlist contains service-order/part references, requested quantity, unit and required-by stage; it excludes Store SKU. Database export projection must not select `details->store_sku`.
- The request record is not a Store reservation, purchase request, goods issue, stock movement, consumption, labor cost or accounting posting. Store/Inventory and Financial modules remain authoritative for those actions.
- When the Workspace setting `require_parts_summary_before_service` is enabled, moving a service order to `in_service` requires either the legacy `parts_summary` or at least one `requested` part_request attached to that same service order in the same tenant/Workspace/branch. A cancelled part request does not satisfy the policy. The `require_odometer_before_service` setting remains independently enforced.
- The regression creates and cancels one part request, verifies the parts gate still blocks service start, then creates an active request and verifies the parts gate passes while the missing-odometer gate still blocks. After mileage is provided, the service order advances. Test is authored but unexecuted.
- Feature regression covers parent approval gating, cross-branch parent rejection, duplicate/mixed-case part references, canonical SKU and unit matching, branch-only book stock, hidden SKU/link preservation for a workflow-only role, CSV field minimization and no movement/balance mutation. Tests are authored but remain unexecuted until final consolidated validation.


## After-sales aggregate operational analytics and CSV

- Report is available only for the selected After-sales workflow profile and is scoped to the active tenant, Workspace and branch.
- The query projects only status and allow-listed reference-presence fields needed for aggregate counts. It does not select full details, customer/contact identity, product name, serial number, supplier identity, case title, free text, reference values or money.
- Counts include total/open cases, awaiting-parts, in-service and ready-for-delivery, plus incomplete warranty/purchase evidence and replacement cases missing RMA reference. Terminal cases are not included in open-case completeness counters.
- The aggregate CSV is throttled and profile guarded. It contains only metric labels and integer counts, uses UTF-8 BOM, `Cache-Control: private, no-store` and `X-Content-Type-Options: nosniff`.
- Feature regression source checks selected-branch isolation, counts, CSV labels and headers, and private-value exclusion. Exact-head tests remain pending.


## Rental module route and report contribution coverage

- The server-owned Rental module contribution catalogue includes all 26 named Rental routes: Workspace entry, branch overview/assets/bookings/calendar/contracts/maintenance, five CSV exports, contract print, maintenance create/edit/transition, asset create/edit/status/transfer, booking create/cancel/handover, contract return, deposit refund and payment receipt.
- All five report endpoints are declared as report contributions and are throttled at 10 requests/minute per route identity. Every route is protected by the Rental profile middleware `workspace.profile:commercial,rental`.
- Registry regression checks catalogue inclusion, named-route existence, profile middleware and export throttles. Tests are authored and await final consolidated validation.


## Rental, Manufacturing and Project route contribution checks

- Registry tests verify that all 26 Rental, 24 Manufacturing and 28 Project Accounting route names are present in the server-owned module contribution sets and resolve to actual Laravel routes.
- Tests also verify the respective profile middleware (`workspace.profile:commercial,rental`, `workspace.profile:industrial,manufacturing`, `workspace.profile:contracting,projects`) is present on every route.
- Rental report endpoints are confirmed as report contributions and are throttled to 10 requests/minute. Existing write/critical actions retain their route-level throttles.


## Complete core module route matrix

- Server-owned module contribution sets are reconciled to named routes: Operations 62, Store 15, Restaurant 37, Gaming 31, Hospitality 24, Finance 83, Rental 26, Manufacturing 24, Projects/Project Accounting 28 and Industry Workflows 12.
- Cross-cutting business-wide contribution includes 34 named routes: Payroll 33 plus Loyalty entry. Finance declares seven report contributions; Operations declares two Procurement evidence exports; Rental declares five report exports.
- Route membership in the manifest is descriptive/capability metadata only. It does not grant role permissions; controller/service authorization and tenant/Workspace/branch scoping remain mandatory.


## Auto Service operational analytics and aggregate export

- The Auto Service report is scoped to the current tenant/Workspace/branch and uses only service-order status plus allow-listed evidence-presence and promised-date fields.
- It counts orders by operational stage and missing inspection, estimate, approval, technician, quality and delivery evidence, plus overdue/missing/invalid promised dates.
- The projection excludes vehicle plate/model, odometer, customer name/contact, technician name, service/labour narrative, raw references and financial data. The CSV is profile-gated, throttled, aggregate-only, UTF-8 BOM, `private, no-store`, `nosniff`.
- Feature regression source checks branch isolation, expected evidence counters, exclusion of vehicle/customer/private strings and CSV response headers. Exact-head test execution remains pending.


## Insurance and Sports aggregate reporting acceptance

- Insurance report branch isolation and evidence counters are covered by `test_insurance_operational_report_is_branch_scoped_and_never_exposes_money_or_policy_references`. Assertions include absence of premium/commission figures, insurer identity, policy/claim identifiers and raw evidence references from JSON and CSV.
- Sports report branch isolation and operational counts are covered by `test_sports_operational_report_is_branch_scoped_and_excludes_member_and_facility_data`. Assertions exclude member, booking, facility/instructor and other-branch identifiers from JSON and CSV.
- Both CSV endpoints must be rate-limited and return `private, no-store` and `nosniff`. Exact-head execution remains pending.


## Insurance and Sports report UI contracts — 2026-12-22

- The React report page now declares the Insurance and Sports report prop types, receives the two aggregate payloads and renders a dedicated Persian metric panel for each. Existing CSV links remain branch-relative to the selected Workspace and branch.
- Added `tests/Frontend/IndustryPacks/industry-reports-contract.test.mjs` to validate the page props/panels, metric fields, export routes, and privacy messaging. The test is registered in `npm run test:frontend:contracts`.
- Frontend contract execution, TypeScript/static checks and production build must pass on the same final commit; authored source assertions are not a pass claim.


## Bakery, MDF, Medical and Beauty report regression

- One Feature regression creates representative records in four separate profiles, adds a foreign-branch Bakery batch and verifies only selected-branch counts are included.
- Bakery assertions cover exact-decimal planned/actual totals by unit and best-before risk counts. MDF assertions cover stage, sheet and evidence-completeness counters. Medical assertions cover only administrative appointment stage/date metrics. Beauty assertions cover administrative appointment and package-validity metrics.
- Each CSV is requested through its profile route and checked for private/no-store and nosniff headers. Product/service names, provider/appointment identities, consent references, order titles, materials and cross-branch identifiers are asserted absent.
- Registry Unit source count is 43 and Industry Workflow Feature source count is 83. These are authored method counts; exact-head execution remains a separate CI gate.


## Aggregate-only identity suppression acceptance

- For the 13 aggregate-only workflow domains, the service must not select or serialize per-record title/reference rows into `overdueItems` or `upcomingItems`; those arrays must be empty while branch-scoped aggregate counters remain available.
- The report page must hide the per-record overdue/upcoming panels for those profiles. The Feature regression asserts empty arrays on Insurance, Sports, Bakery/Grains, Wood/MDF, Medical Practice and Beauty Clinic; the frontend contract test checks the server allowlist and UI guard.
- This is additive to the existing count-only CSV privacy requirements: selected-branch isolation, profile/module gate, throttle, formula-prefix safety, UTF-8 BOM, `private, no-store`, `nosniff`, and omission of raw/private identifiers, free text and monetary values.
- Exact-head test execution and owner browser/accessibility acceptance remain required.


## Exact-head CI evidence — dd72bb60bee9994ac846e8f9cbc084dba99c740b (2026-12-30)

| Validation | Exact-head result |
|---|---|
| Security audit (Composer/npm advisories) | **SUCCESS** |
| Industry-focused PHPUnit — SQLite | **SUCCESS** |
| Static/PHP quality, frontend contracts, OpenAPI and production build | **SUCCESS** |
| Industry-focused PHPUnit — MySQL 8.4 | **SUCCESS** |
| MySQL 8.4 migration rollback and reapply | **SUCCESS** |
| Complete Operations/Laravel MySQL suite | **IN_PROGRESS** at last poll |
| General repository `tests` workflow | **PENDING** at last poll |

Only completed SUCCESS checks above are counted as passes. The full MySQL and general suite must not be reported as successful until their own exact-head workflows complete successfully. Local PHP/Composer/Node/MySQL/WAMP/browser tests were not run in this session.

Release acceptance remains open for owner WAMP/browser RTL and responsive review, keyboard/focus and accessibility walkthrough, official manufacturer manuals and edition/kit eligibility, and owner-approved legal/accounting/privacy/retention/provider contracts. This branch is not declared fully vendor-parity complete. PR #174 remains Draft and unmerged.


## Workspace ownership-transfer response identity and expiry

| Scenario | Required behavior | Regression |
|---|---|---|
| Disabled recipient attempts to decline a still-pending transfer | Deny from the persisted locked account row; leave transfer pending; do not emit a decline event; preserve ownership roles. | `test_disabled_account_cannot_decline_workspace_ownership_transfer` |
| Recipient is disabled and Tenant membership revoked before request expiry | On expiry, perform a system cancellation/expiry transition with null audit actor; do not attribute cleanup to the revoked recipient or change ownership. | `test_expired_ownership_transfer_is_system_audited_after_recipient_access_is_revoked` |



### Audit actor concurrency

| Scenario | Required behavior | Regression |
|---|---|---|
| Standalone audit write (no caller-owned transaction) | Validate the persisted actor and active Tenant membership inside the same transaction that protects the audit write; prevent concurrent disable/revocation from racing between validation and insert. | test_standalone_audit_writer_checks_actor_inside_a_transaction |


### Food Retail Operations field visibility parity

| Scenario | Required behavior | Regression |
|---|---|---|
| Role can manage Industry Workflows but lacks Operations view permission | Both definition() and pageData() omit Food Retail Store product/Supplier linkage fields; persisted links remain redacted and create/update cannot alter those links. | test_food_lot_links_to_workspace_store_product_and_redacts_it_without_operations_view |


### Distribution delivery-line idempotency after terminal transition

| Scenario | Required behavior | Regression |
|---|---|---|
| A delivery-line write committed, its response was lost, and the stop subsequently reached a terminal state | An exact payload/idempotency-key replay returns the current terminal item without mutating allocations or adding another event; changed payload under the same key remains rejected. | test_distribution_delivery_line_allocations_reconcile_posted_order_items_without_posting_stock_or_finance |


### Workspace invitation disabled-recipient guard

| Scenario | Required behavior | Regression |
|---|---|---|
| A stale authenticated User attempts to decline an invitation after the persisted account is disabled | Re-read and lock the persisted recipient after Workspace/invitation locks; deny before setting declined_at; leave the invitation pending and write no decline audit event. | test_disabled_account_cannot_decline_a_workspace_invitation |


| Active matching-email non-Tenant recipient declines an invitation | Allow decline, write the matching invitation audit event, and do not create Tenant membership. | test_matching_email_account_can_decline_without_joining_tenant |


### Sports attendance membership-state revalidation

| Scenario | Required behavior | Regression |
|---|---|---|
| A recorded attendance entry's membership is suspended or cancelled before the booking is completed | Completion revalidates the same-branch membership status and validity dates; only active or date-valid expired memberships are accepted. Reactivation allows the checked-in booking to complete. | test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe |


| High-capacity sports booking completion | Resolve and lock same-branch memberships once per booking, then validate each attendance reference/status/date against that snapshot; do not rescan all memberships per attendance row. | test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe |


### Sports attendance targeted membership snapshot

| Scenario | Required behavior | Regression |
|---|---|---|
| A booking contains multiple attendees in a high-volume branch | Lock only membership rows referenced by the booking's attendance entries; one query for the booking; unrelated branch memberships are not selected. | test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe |
