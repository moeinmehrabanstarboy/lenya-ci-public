# Flame AI — Application Operation Coverage Matrix

**Updated:** 2026-12-19  
**Source code revision:** `89b7aadac969d8f0afec9f3ff3fa734800cab732`  
**Work branch:** feature/flame-full-application-intelligence  
**Purpose:** Track every application domain and prevent navigation coverage from being mistaken for operational capability.

## Coverage rules

A page being reachable through navigation.open does **not** mean its underlying operations are available to Flame. Every operation must be registered as one of:

- **Read:** bounded output, real domain service, permission and tenant/workspace/branch scope.
- **Write:** deterministic domain service, strict input schema, preview snapshot, explicit approval, authorization recheck, idempotency, audit and failure semantics.
- **Human-only / externally confirmed:** destructive, legally binding, payment-provider, credential, security, or otherwise high-risk transitions that cannot yet pass the existing risk policy.
- **Not integrated:** no model-facing tool yet.

Never create an unrestricted route dispatcher, SQL executor, shell executor, or arbitrary controller invocation to inflate coverage.

## Existing application inventory baseline

- Existing route inventory records **29 route files**, **545 direct route declarations**, and **131 React pages**. These are source-level counts, not a promise that every route or page has an AI action.
- The AI navigation allowlist currently registers **89 destinations** (75 Workspace and 14 private-account destinations).
- Before the Shared Operations expansion, the action catalog contained 24 model-facing source-level tool keys and 3 executable writes.
- The Shared Operations setup tranche adds five executable writes; the subsequent draft-document tranche adds two more; inventory adjustment/transfer/stocktake adds three; purchase return adds one; three revision-checked vertical transitions add three; and the Store variant create/update/status tranche adds three. The current provider source inventory contains **241 unique keys across 37 tagged providers**: 100 reads, 139 approval-gated business writes, one temporary form-draft tool and one authorized navigation tool. Per-user availability remains context/permission filtered and subject to the 192-definition / 192,000-byte model catalog cap.

## Domain matrix

| Domain | Existing AI capability | Current gap / remaining operation families |
|---|---|---|
| AI core, memory, knowledge, voice | Chat, local inference, memory/knowledge APIs, voice, navigation, form-draft discovery, `workspace.knowledge.sources.read` for a bounded metadata-only active-Workspace catalog, `workspace.knowledge.search` for short source-attributed retained-document excerpts, `workspace.knowledge.sources.manage.read` for manager-only source selectors/revisions and `workspace.knowledge.source.history.read` for bounded, manager-only version history without exposing private file details, `workspace.knowledge.source.delete` for confirmed and revision-locked source removal, `workspace.knowledge.source.reprocess` for a failed local PDF/image job after manager confirmation and revision validation, and `workspace.knowledge.source.title.update` for revision-checked manager-approved title metadata changes, and `workspace.knowledge.source.create_text` for bounded, manager-only plain-text ingestion with encrypted source files and encrypted indexed chunks with an explicit approval lifecycle, and `workspace.knowledge.source.replace_text` for ready TXT/Markdown/CSV sources with exact revision validation, separate approval, same-ID/title replacement and encrypted file/chunk updates, and `workspace.knowledge.source.promote_version` for separately uploaded ready PDF/image candidates with dual revisions, file checksum integrity checks and explicit approval, retaining the previous source as superseded history, and `workspace.knowledge.source.restore_version` for restoring a superseded source from the same document version group as a new version, with dual revisions, encrypted-file checksum validation and approval, `personal.memory.search` for owner-only private memory search, three `personal.memory.*` create/update/delete operations through private-owner consent and approval, plus `workspace.ai.configuration.read` for safe manager-only runtime/voice readiness diagnostics, and `workspace.memory.search` for workspace-view members (normal-sensitivity only for regular members; confidential notes only for managers) and three `workspace.memory.*` shared create/update/delete operations restricted to `workspace.manage`, exact-preview approval and atomic content-bound revisions (100 read-only source definitions total) | Workspace memory administration beyond bounded search and approved CRUD, and binary file ingestion through Flame remain incomplete; bounded plain-text ingestion and same-source TXT/Markdown/CSV content replacement are approval-gated and manager-only; PDF/image promotion is available only for an already-uploaded ready candidate and preserves the previous encrypted version as superseded history; approved source deletion, failed-document reprocessing and metadata-only title updates remain manager-only, revision-checked and lifecycle-lock protected. Private-memory writes remain restricted to the account owner; Workspace-memory writes require `workspace.manage`, and confidential notes remain manager-only. Both are encrypted at rest and untrusted on read. AI runtime configuration is exposed only as sanitized read-only diagnostics; changing runtime/voice settings remains an operator-controlled task. Do not expose internal runtime/session endpoints as generic tools. |
| Navigation and workspace context | 89 allowlisted destinations; private-account signed navigation; branch directory/staff read; branch create/update; privacy-safe active Workspace member directory; `workspace.invitations.summary.read` aggregate invitation counts; owner-only `workspace.ownership.transfers.summary.read` aggregate ownership-transfer counts; bounded branch-transfer status read; scoped branch operations report read | Workspace settings rename is approved through its narrow lifecycle; archive/restore, invitation creation/resend/accept/decline/revoke, member/role changes, ownership transfer requests/acceptance/decline/cancellation and branch-transfer state transitions remain human-controlled with explicit confirmation where context changes. Invitation/transfer party identities, emails, tokens and individual records are excluded from aggregate summaries. |
| Personal finance | Owner-only private reads for summary, accounts/balances, transactions, budgets, goals, recurring reminders and calendar; fourteen explicit-approval writes covering account create/rename/status, budget/goal create/update/status and reminder create/update/pause/resume/due-occurrence review | Account deletion, transaction CRUD/posting/reversal, budget/goal fields beyond name and target amount, recurring cancellation/transfers, payment/settlement, ledger posting and money movement remain unavailable. All thirteen writes affect account or planning/reminder metadata only; no account balance or ledger transaction is changed. |
| Business finance and accounting | Workspace financial summary, analytics, active/inactive category directory with approval-gated category create/status, budget read/create/status, branch-scoped financial-account directory/create/update/status and per-account currency-separated balances, cost-center directory/create/status plus a separate approval-gated, revision-checked display-name update, project period report, bounded posted-ledger entries, aggregate bank-reconciliation status, privacy-minimized payables/receivables summaries, aggregate cheque status with finance.view-gated sample amount totals, a complete finance.view-gated cheque-aging report, privacy-minimized reminder status/due-window and unread-inbox counts, and audit read | Category deletion/arbitrary edit; cost-center deletion, code edits and branch reassignment; journal and transaction posting/reversal; payable/receivable payment and settlement; individual bank statement rows, imports and reconciliation mutations; cheque book/cheque lifecycle, reminders, allocations and reversals. Payroll-linked payables and counterparty/payment details remain excluded. Ledger posting and settlement remain human-only. |
| Shared operations and inventory | Store/Operations dashboard summary via `store.dashboard.summary.read` (`store.view`) or `operations.dashboard.summary.read` (`operations.view`); branch-scoped warehouse/stock/sales/purchase/movement counts; workspace-wide catalog counts; bounded privacy-safe recent order and stock-movement summaries; inventory and catalog reads | Party, category, warehouse, unit and product setup/update/status; purchase/sales draft creation; inventory adjustment, same-branch transfer, stocktake and inventory-only purchase returns are exposed. Purchase receipt remains human-operated because the current domain method also creates a draft payable and queues webhook/SMS notifications. Purchase-return tool schema omits refund and ledger fields. Sales posting/returns, POS, cash shifts and movements remain unexposed pending stronger finance, external-side-effect and risk-policy review. |
| Store and commerce | Store dashboard KPI cards, daily trend and top-product aggregate breakdown through `vertical.report.read`; existing inventory, product catalogue, bounded variants/reference data, privacy-safe party directory and sales/purchase status/line reads; `store.price_lists.read` provides branch-scoped list metadata and product SKU/name, with unit prices only for `finance.view` / `finance.manage`; approved variant create/update/status | Full order/customer detail, price-list creation/update/status, stock reservations, customer operations and payments. Variant writes require Store profile, `operations.manage`, preview/approval, expected revision and idempotency; price-list mutations, stock movements and hard-delete remain unavailable. |
| Hospitality | Hotel overview and dashboard KPI/trend/room-type breakdown through `vertical.report.read`; bounded room/rate/reservation/stay/housekeeping reads, `hospitality.availability.read` (maximum 31 nights), `hospitality.calendar.availability.read` (maximum 70 days), `hospitality.reports.read` (branch-scoped operational counts plus finance.view/finance.manage-gated gross receipts, deposit refunds and net cash movement per currency, maximum 93 days) and `hospitality.folios.summary.read` (folio status counts plus finance.view-gated billed/paid/deposit-applied/outstanding totals by currency) | Approval-gated room-type, room and rate creation plus housekeeping task create/assign/transition. Hotel reservation create/date change/cancel, check-in/out, folio item writes, deposits/refunds and settlement remain human-controlled. Guest identity/contact/private notes and row-level payment details stay protected. |
| Restaurant | Restaurant overview and dashboard KPI/trend/top-menu-item/order-channel breakdown through `vertical.report.read`; bounded menu/table/order/reservation/inventory reads, `restaurant.table.availability.read` (future window up to 24 hours), `restaurant.reports.read` (branch-scoped aggregates with finance-gated settlement totals) and `restaurant.inventory.settings.read` (default accessible branch's default warehouse/revision plus bounded warehouse selector list; same branch resolver as the write; no stock quantities/valuation) | Approval-gated menu category/item/modifier create/update, reversible menu state, modifier-group attachment, dining area/table create/update/status, pending reservation/waitlist creation, waitlist ready/cancelled transition, non-terminal kitchen progression, reservation confirmation with compatible table assignment, arrival within the scheduled window and `restaurant.inventory.warehouse.set` (default raw-material warehouse only; expected revision, exact active branch warehouse, idempotency and audit; no stock movement). Order completion/cancellation, reservation cancellation/no-show, bill mutation, settlement, payment and actual stock movement remain separately controlled. |
| Gaming center | Gaming overview and dashboard KPI/trend/top-station usage breakdown through `vertical.report.read`; bounded station/session/catalog reads, aggregate reports (maximum 93 days) and `gaming.station.availability.read` for compatible stations in a future window up to 24 hours | Approval-gated station create/update/status, branch tariff create/update/status, time-package and catalog-service creation, pending reservation create/confirm/arrival, and waitlist create plus waiting → ready → assigned. Session start/end, bill/payment/settlement, cancellation/no-show, result correction and service attachment remain human-controlled. |
| Manufacturing | Bounded schedule/capacity dashboard summary; scoped work-center backlog and 14-day capacity forecast; bounded reference selectors, production-order list and detail; when separately authorized, detail includes employee/operator names and time logs (`payroll.view`) plus direct-cost, conversion-cost and WIP amount/unit-cost breakdowns (`finance.view`) | Approval-gated work-center/station setup, BOM and planned-order drafts, capacity-aware scheduling, material reservation, start/pause/resume, material consumption, production output, operation transitions and finance-gated completion, all connected to ManufacturingService. | Cancellation, WIP reversal, direct-cost posting, time-log creation, BOM approval and costing/ledger policy changes remain human-controlled. Read visibility is field-level and branch-scoped; it does not grant writes. Material consumption, output and completion require finance.manage in addition to manufacturing.manage. |
| Project accounting | Project portfolio dashboard via `projects.dashboard.summary.read` (`projects.view`) with branch-scoped status, overdue/ending-soon, contract and progress-report counts plus recent project metadata; optional per-currency budget and posted income/expense/profit aggregates only with separately checked `finance.view` and the same branch scope; project list, bounded project details and period report; daily logs, progress-report summaries and stage-level details; WBS revision/stage history; finance-gated contract and valuation summaries; document metadata only | Project creation, daily logs, WBS stage/revision drafts and progress-report submission/review; contract and valuation drafts remain approval-gated. Contract signature, WBS/progress approvals remain role-gated; ledger posting, valuation approval/settlement, guarantees and payment remain human-controlled. |
| Payroll and HR | Workspace-level period calendar and branch-filtered run counts; bounded payroll-run and time-entry aggregates; up to 100 individual time-entry summaries with employee code/name, branch, type/date/minutes and status under `payroll.view`; employee directory and contract/job details with `payroll.view`; per-run gross/deduction/tax/insurance/net totals, per-contract salary, bounded payslip amounts/lines with posted correction impacts, and the Decimal-safe finalized report with posted corrections only with `payroll.compensation.view`; employee contact details only with `payroll.manage`; all employee/time-entry/payslip/run/report reads remain branch-scoped and currency-preserving. | Payroll run calculation/approval/posting/disbursement, time-entry approval/rejection, corrections, contract revisions/termination, rule-set changes and bulk employee imports/exports. Payroll calculation snapshots, private notes and legal/financial write lifecycle remain human/reviewer-controlled. |
| Tax and fiscal memory | Bounded tax submission status read | Fiscal memory/credential lifecycle, taxpayer and schema verification, invoice snapshots/revisions, dispatch/reconciliation/cancellation. Secrets, certificate material and legally binding submissions remain human-controlled unless a dedicated secure policy is approved. |
| Loyalty | Aggregate `loyalty.overview.read` for program, tiers/rewards, campaign status and points analytics; approved configuration writes; manager-only `loyalty.member.balance.read` for one exact membership number returns membership status, points balance, tier label and join date | Customer name/contact and full member details, per-member ledger/redemptions, enrollment/status changes, point award/expiry/reversal/redemption, campaign activation/execution remain unavailable to Flame. The member lookup requires `operations.manage`, workspace-wide access and an exact member number, and is rate-limited; no party or membership IDs, contact fields or monetary values are returned. Point-ledger immutability and idempotency are mandatory. |
| Growth / admin | `growth.dashboard.summary.read` gives an allowlisted platform administrator a read-only aggregate dashboard in private conversations only; it is not available in Workspace conversations. It returns bounded counts/trends and currency-separated net revenue/CAC aggregates. | Lead records, assignments, notes, reminders, conversion/reversal mutations, campaign/spend changes, content version/review/publish, experiments and media remain outside this private aggregate reader. The platform-admin allowlist is separate from Tenant/Workspace roles. |
| Integrations: API tokens, webhooks, SMS, data exchange | Navigation plus bounded read-only data.exchange.status.read job summaries, integrations.webhook.delivery.summary.read delivery counts, integrations.sms.delivery.summary.read delivery counts and integrations.api_tokens.status.summary.read token-lifecycle counts. API-token status is owner/admin-only; the other summaries are restricted to Workspace-wide owner/admin/manager users with operations.view. | Token issue/reveal/rotate/revoke; webhook create/activate/rotate/delete/retry; SMS consent/template/send; import upload/mapping/validation/confirm and export creation/download. File payloads, private paths, secrets and error details are not read by Flame. External effects, credentials, imports and exports remain user-controlled. |
| Subscription and payment providers | Owner-only `subscription.current.summary.read` exposes the active Tenant subscription state, term dates, cancellation-at-period-end, personal-finance entitlement and business-Workspace quota; `subscription.plans.catalog.read` returns up to 20 published/current plans with display copy, price/currency and safe entitlement summary. Both require trusted active business Workspace context, actual Tenant ownership and `subscription.manage`. | Plan switching, downgrade/upgrade, cancellation/resume, checkout, refunds, direct debit and provider callbacks remain human-confirmed. Payment history, invoice/provider identifiers and checkout/secret data are excluded. External financial movement is not eligible for generic AI execution. |
| User profile and security | `personal.profile.summary.read` exposes only the authenticated owner’s display name and email-verification boolean in private conversations; navigation remains available | Profile edits, email/verification messages, password, sessions, passkeys, 2FA and account deletion remain user-authenticated and unavailable as AI actions. Never expose email addresses or security fields. |

## Newly delivered in this tranche

| Tool key | Operation | Permission | Approval | Domain service |
|---|---|---|---|---|
| operations.party.create | Create customer/supplier/both | operations.manage | Required | SharedOperationsService::storeParty |
| operations.unit.create | Create measurement unit | operations.manage | Required | SharedOperationsService::storeUnit |
| operations.product.create | Create product/service | operations.manage | Required | SharedOperationsService::storeProduct |

All three are restricted to an active business Workspace and use the existing preview → explicit approval → snapshot verification → execute lifecycle. Product idempotency is derived from the trusted action UUID. No route/controller dispatch is performed.

## Newly exposed Payroll time entry write

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `payroll.time_entry.create` | `PayrollTimeEntryService::create` | `payroll.manage` | Required |

Only submission is exposed. Approval/rejection, corrections, payroll calculation and payment remain human/restricted workflows.

## Newly exposed Loyalty configuration writes

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `loyalty.tier.create` | `LoyaltyService::storeTier` | `operations.manage` | Required |
| `loyalty.reward.create` | `LoyaltyService::storeReward` | `operations.manage` | Required |
| `loyalty.reward.status.set` | `LoyaltyService::setRewardActive` | `operations.manage` | Required |
| `loyalty.campaign.draft.create` | `LoyaltyService::storeCampaign` | `operations.manage` | Required |

Campaign creation is draft-only; bulk award/activation and membership status changes remain withheld due their broad or external side effects.

## Newly exposed Project Accounting writes

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `projects.project.create` | `ProjectAccountingService::createProject` | `projects.manage` | Required |
| `projects.daily_log.create` | `ProjectAccountingService::createDailyLog` | `projects.manage` | Required |
| `projects.stage.create` | `ProjectAccountingService::createStage` | `projects.manage` (+ finance.manage for positive budget) | Required |
| `projects.contract.draft.create` | `ProjectAccountingService::createContract` | `projects.manage` | Required |

Project budget remains metadata; stages and contracts are draft-only. WBS approval, contract revision approval/signature, guarantees, valuation approval/settlement remain separate.

## Newly exposed Manufacturing writes

| Tool key | Backing domain service | Required permission | Approval |
|---|---|---|---|
| manufacturing.work_center.create | ManufacturingService::storeWorkCenter | manufacturing.manage | Required |
| manufacturing.work_station.create | ManufacturingService::storeWorkStation | manufacturing.manage | Required |
| manufacturing.bom.draft.create | ManufacturingService::storeBom | manufacturing.manage | Required |
| manufacturing.bom.operation.draft.create | ManufacturingService::addBomOperation | manufacturing.view, manufacturing.manage | Required |
| manufacturing.production_order.draft.create | ManufacturingService::createProductionOrder | manufacturing.manage | Required |
| manufacturing.production_order.schedule | ManufacturingService::planOrderSchedule | manufacturing.manage | Required |
| manufacturing.production_order.materials.reserve | ManufacturingService::reserveMaterials | manufacturing.manage | Required |
| manufacturing.production_order.transition | ManufacturingService::transitionOrder (start, pause, resume) | manufacturing.manage | Required |
| manufacturing.production_order.complete | ManufacturingService::transitionOrder (complete) | manufacturing.view, manufacturing.manage, finance.manage | Required |
| manufacturing.production_order.material.consume | ManufacturingService::consumeMaterial | manufacturing.view, manufacturing.manage, finance.manage | Required |
| manufacturing.production_order.output.record | ManufacturingService::recordOutput | manufacturing.view, manufacturing.manage, finance.manage | Required |
| manufacturing.production_order.operation.transition | ManufacturingService::updateOperationStatus | manufacturing.manage | Required |

Each action is a distinct approval-gated run. The lifecycle recomputes the preview before execution and invalidates approval when the preview snapshot changes. The domain service remains authoritative for current status, branch access, stock, capacity, quantity, idempotency and WIP validation. The detail-read tool exposes material/operation selectors only to the model for exact same-order follow-up calls.

The draft-BOM operation writer accepts only a standard duration and fixes labor/overhead rates to zero. Cancellation, WIP reversal, direct costs, employee time logs, BOM approval and costing/ledger settings remain unavailable through Flame.
## Newly exposed Hospitality, Restaurant and Gaming configuration writes

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `hospitality.room_type.create` | `HospitalityService::createRoomType` | `hospitality.manage` | Required |
| `hospitality.room.create` | `HospitalityService::createRoom` | `hospitality.manage` | Required |
| `hospitality.housekeeping.task.create` | `HospitalityService::createHousekeepingTask` | `hospitality.manage` | Required |
| `restaurant.dining_area.create` | `RestaurantService::createDiningArea` | `restaurant.manage` | Required |
| `restaurant.dining_table.create` | `RestaurantService::createDiningTable` | `restaurant.manage` | Required |
| `gaming.station.create` | `GamingCenterService::createStation` | `gaming.manage` | Required |
| `hospitality.rate.create` | `HospitalityService::createRate` | `hospitality.manage` | Required |
| `restaurant.menu_category.create` | `RestaurantService::createMenuCategory` | `restaurant.manage` | Required |
| `restaurant.menu_item.create` | `RestaurantService::createMenuItem` | `restaurant.manage` | Required |
| `gaming.tariff.create` | `GamingCenterService::createTariff` | `gaming.manage` | Required |
| `gaming.time_package.create` | `GamingCenterService::createTimePackage` | `gaming.manage` | Required |
| `gaming.catalog_service.create` | `GamingCenterService::createCatalogService` | `gaming.manage` | Required |
| `restaurant.reservation.create` | `RestaurantService::createReservation` | `restaurant.manage` | Required |
| `gaming.reservation.create` | `GamingCenterService::createReservation` | `gaming.manage` | Required |
| `restaurant.waitlist.create` | `RestaurantService::createWaitlistEntry` | `restaurant.manage` | Required |
| `gaming.waitlist.create` | `GamingCenterService::createWaitlistEntry` | `gaming.manage` | Required |

The provider is profile-gated and resolves an accessible active branch server-side. Housekeeping task creation enforces occupied-room and active-task constraints; restaurant table creation enforces active dining-area membership; Gaming station creation rechecks configuration permissions and idempotency.

## Newly exposed catalog updates

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `operations.party.update` | `SharedOperationsService::updateParty` | `operations.manage` | Required |
| `operations.unit.update` | `SharedOperationsService::updateUnit` | `operations.manage` | Required |
| `operations.product.update` | `SharedOperationsService::updateProduct` | `operations.manage` | Required |

The party update requires an expected revision and server-derived idempotency key. Unit and product updates retain immutable historical meaning and domain revision protections.

## Newly exposed product unit conversion

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `operations.product.unit_conversion.set` | `SharedOperationsService::storeProductUnitConversion` | `operations.manage` | Required |

The tool only accepts purchase/sales/all purpose and positive conversion factors. Standard dimensional conversions remain automatic; local/package or unmapped count-unit constraints are rechecked by the domain service.

## Newly exposed update operations

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `operations.category.update` | `SharedOperationsService::updateCategory` | `operations.manage` | Required |
| `operations.warehouse.update` | `SharedOperationsService::updateWarehouse` | `operations.manage` | Required |

The category and warehouse update tools retain domain-level history and branch constraints.

## Newly exposed status transitions

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `operations.party.status.set` | `SharedOperationsService::setPartyStatus` | `operations.manage` | Required |
| `operations.category.status.set` | `SharedOperationsService::setCategoryStatus` | `operations.manage` | Required |
| `operations.warehouse.status.set` | `SharedOperationsService::setWarehouseStatus` | `operations.manage` | Required |
| `operations.unit.status.set` | `SharedOperationsService::setUnitStatus` | `operations.manage` | Required |
| `operations.product.status.set` | `SharedOperationsService::setProductStatus` | `operations.manage` | Required |

Status tools accept only `active` or `inactive`; the domain service remains authoritative for system units, warehouse stock/reservations and pending operations.

## Implementation order

1. **Foundation and simple operational setup:** party, category, warehouse, unit and product operations; add exact tests and audit/authorization checks.
2. **Operational documents:** purchase/sale drafts, receipts, returns and non-final status transitions. Keep posting, stock mutation and financial settlement separate.
3. **Vertical workflows:** Hospitality, Restaurant and Gaming CRUD/workflow actions with profile and branch authorization.
4. **Manufacturing and Projects:** dependency-aware draft/approval workflows, revision checks and compensating actions.
5. **Finance, Payroll, Tax and Loyalty:** field-level privacy, independent approval, immutable ledger semantics and high-risk human confirmation.
6. **Personal finance and user settings:** a separate personal-scope lifecycle with owner-only isolation.
7. **Integrations and Growth:** external side effects, secrets, bulk operations and admin publishing behind dedicated confirmation and audit boundaries.
8. **Closeout:** compare the complete runtime route inventory to this matrix, add automated tool-catalog coverage tests, full SQLite/MySQL/voice/browser CI and owner-side WAMP acceptance.

## Definition of complete

The mission is not complete until every supported business operation is explicitly mapped to a tool or intentionally marked human-only, every exposed operation has an automated positive/negative authorization test, every write uses the correct domain service and approval policy, every output is bounded and privacy-reviewed, and the complete route/page inventory has no unexplained gaps. A route merely appearing in the navigation catalog does not count.

**Current status: partial.** The registered provider source currently contains 241 unique keys across 37 providers: 100 read-only tools, 139 approval-gated business-write definitions, one form-draft helper and one navigation tool. The 131-page map is complete at route/controller/operation-family level only; many route operations remain partial, human-only or not service-verified. Exact-head SQLite, MySQL 8.4, migration, static, frontend, browser/API/accessibility and security validation must be green before readiness can be considered. This source count is not a per-user or per-turn catalog guarantee: `AiExtensionRegistry` applies the configured 192-definition / 192,000-byte cap and logs omissions.


## Newly exposed inventory operations

| Tool key | Domain service | Permission | Approval |
|---|---|---|---|
| `operations.inventory.adjust.create` | `SharedOperationsService::adjustInventory` | `operations.manage` | Required |
| `operations.inventory.transfer.create` | `SharedOperationsService::transferInventory` | `operations.manage` | Required |
| `operations.inventory.stocktake.record` | `SharedOperationsService::recordStocktake` | `operations.manage` | Required |

The adjustment tool is quantity-only and cannot set unit cost or opening valuation. Transfers are limited to active warehouses in one authorized branch; cross-branch movement is rejected in favor of the dedicated branch-transfer workflow. Stocktake accepts 1–100 unique products and uses the domain service's reserved-stock/non-negative-stock invariants. Each action requires preview, explicit approval and trusted action idempotency. The purchase-return action is additionally tested through preview, explicit approval, result verification and replay; its schema intentionally excludes financial refund fields. Full SQLite PHPUnit, receipt-integrity, workflow-regression and SQLite migration rollback/reapply steps passed on test SHA `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`. That run then failed only at Pint formatting; formatting was corrected on `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd` and exact-head CI is rerunning. MySQL 8.4 remains pending.


## Purchase return action boundary

| Tool key | Domain service | Permission | Approval | Boundary |
|---|---|---|---|---|
| `operations.purchase.return.create` | `SharedOperationsService::returnPurchase` | `operations.manage` | Required | Only quantities already received on the selected purchase order; 1–100 unique order-item lines, reason required, server-derived idempotency. No refund amount, financial account, category or ledger entry can be supplied. |

Purchase receipt is deliberately not exposed yet: its current domain method also creates a draft payable and queues webhook/SMS notifications. Sales return is also withheld because its workflow can reverse loyalty and inventory-cost journals and can optionally issue a financial refund. These remain human-operated until a dedicated high-impact confirmation/permission path is implemented and tested.


## Vertical workflow transition actions

| Tool key | Domain service | Permission | Approval | Revision and branch boundary |
|---|---|---|---|---|
| `hospitality.housekeeping.task.transition` | `HospitalityService::transitionHousekeepingTask` | `hospitality.manage` | Required | Existing task ID, expected revision, reason and trusted branch context; only `in_progress`, `inspection`, `completed` are exposed. |
| `restaurant.waitlist.transition` | `RestaurantService::transitionWaitlistEntry` | `restaurant.manage` | Required | Existing waitlist entry ID, expected revision, reason and trusted branch context; only `ready` and `cancelled` are exposed. |
| `gaming.waitlist.transition` | `GamingCenterService::transitionWaitlistEntry` | `gaming.manage` | Required | Existing waitlist selector/revision and expected status; supports only `waiting → ready` and `ready → assigned`. Assignment requires a compatible available station in the same branch; cancellation remains human-controlled. |

Lifecycle regression tests cover preview non-mutation, explicit approval, revision increment, successful state, replay without duplicate events and module-specific permission denial. The services recheck branch ownership at execution; add explicit foreign-branch negative fixtures before broadening this transition family.


## Restaurant menu and floor read expansion — 2026-12-17

The vertical read provider now exposes four additional bounded, branch-scoped Restaurant sections sourced from the existing `RestaurantService::pageData` result:

| Section | Page family | Safe fields exposed |
|---|---|---|
| `menu_categories` | Menu | Name, sort order, status and revision |
| `modifier_groups` | Menu | Name, minimum/maximum selections, status and revision |
| `modifiers` | Menu | Name, parent group status, availability and revision; price deltas are not exposed |
| `areas` | Floor | Active dining-area name |

These are read-only and use the same active-profile, branch-membership and bounded-limit checks as the existing `vertical.records.read` tool. They do not expose guest details, financial amounts or write capabilities. Regression coverage verifies each section is offered only for the Restaurant profile and returns bounded records without mutation.

## Page inventory baseline

See `docs/flame/PAGE_CAPABILITY_INVENTORY.md` for the exact route-page source inventory and per-domain coverage summary. The repository tree contains 132 TSX/JSX files under `resources/js/pages`; one is a shared Payroll component file, leaving 131 page modules. This inventory is a traceability baseline, not a declaration that all page actions are integrated. Each page still needs route/controller, data, action, domain service, permission, scope, privacy and test reconciliation.


## Reservation and waitlist page reads — 2026-12-17

The vertical read provider now supports bounded, read-only sections for:
- Restaurant: `reservations` and `waitlist`.
- Gaming center: `reservations` and `waitlist`.

These sections reuse the existing `RestaurantService::reservationsData`, `RestaurantService::waitlistData`, `GamingCenterService::reservationsData` and `GamingCenterService::waitlistData` methods. They preserve service-level workspace, module and branch checks. The AI serializer excludes guest/player names, contact information, raw record identifiers, payment fields and financial amounts; it returns only queue/booking timing, party size, status, revision and safe table/station labels.

A regression test creates real reservation and waitlist records for both verticals, verifies the returned records are bounded, and checks that identity/contact values are absent. The first run exposed an existing ambiguous-column bug in RestaurantService::waitlistData after its dining-area join; the tenant/workspace/branch predicates are now explicitly qualified to the waitlist table. The corrected exact-head SQLite and MySQL suites both pass.

The previous Restaurant menu/floor expansion remains in place: `menu_categories`, `modifier_groups`, `modifiers` and `areas`. These reads expose configuration fields only; modifier price deltas are omitted.


## Store reference data read — 2026-12-17

store.reference_data.read reads up to 100 active branches, active warehouses visible to the current branch memberships, active product categories and active measurement units through StoreCatalogExtensionService::referenceData.

The service reuses the established tenant/workspace membership and branch-scope guard. The response is a strict allowlist of reference fields; it excludes customer identities/contact details, orders, stock balances/movements, price lists and financial fields. The operation is read-only and requires the Store profile. Integration coverage verifies the bounded collections and absence of sensitive field names.


## Store sales and purchase order status reads — 2026-12-17

store.orders.read accepts only the kind selector sales or purchases and returns up to 50 authorized orders. It reads through StoreCatalogExtensionService::orderSummaries, using the existing tenant/workspace membership guard and current branch visibility. The allowlisted output is limited to order number/status, creation/posting timestamps, warehouse/branch labels and line count; internal order IDs are not returned. Customer/supplier names and contacts, order lines, quantities, unit prices, order totals, payment metadata and financial account data are not returned. Integration tests create draft sale and purchase records and assert the sensitive-field exclusions.


## Model knowledge and authorized page context — 2026-12-18

The model receives the conversation's permission/profile-filtered tool definitions from AiExtensionRegistry. The default budget is 192 definitions / 192,000 bytes; omitted definitions are logged explicitly. The orchestrator can perform up to five distinct sequential read-only calls per turn, with one call per model response.

ApplicationCapabilityContextProvider contributes the current account/Workspace's authorized page map (page keys and labels), plus non-sensitive Workspace name, business type, currency and timezone. It never sends signed navigation URLs, database IDs, membership rows, secrets or permission internals. This map helps the model identify application areas but does not confer record access; data must be read through the corresponding registered tools.


## Authorized navigation map expansion — 2026-12-18

The page map now contains 75 Workspace destinations and 14 private-account destinations (89 total), including the profile, appearance and security navigation-only destinations. The additions cover Store orders/customers/suppliers/reports/purchase payments, Operations catalog/parties/cash register/POS, Payroll components/time entries/corrections/contract revisions, and the three vertical report pages. Navigation targets are filtered by workspace permission and active profile; branch pages resolve a branch via the existing vertical access service. A page target is not a data or write capability.


## Operations party directory read — 2026-12-18

`operations.party.directory.read` is a read-only, paginated (20 rows) directory backed by `SharedOperationsService::partyDirectoryData`. The model-visible field allowlist is `party_id`, `revision`, `name`, `code`, `type`, and `status`. Phone, email, address and contact fields are never returned. The tool is exposed only when the profile and matching `store.view`, `projects.view`, or `operations.view` permission permit it; the domain service rechecks tenant/workspace membership and branch visibility. `party_id` and `revision` are opaque selectors for subsequent tool arguments only and must not be disclosed to the user. This provides the model with enough authorized context to resolve a supplier/customer when preparing a sale/purchase draft.


## Store order line detail read — 2026-12-18

`store.order.items.read` accepts an exact order number and kind after the assistant has identified the order through `store.orders.read`. It rechecks active Workspace and Store profile access, then uses the existing StoreCatalogExtensionService tenant/workspace context and authorized branch IDs to resolve one order. The result is capped at 100 lines and contains product name, SKU, unit, ordered quantity and returned quantity. It never includes party identity/contact, unit price, totals, payments, financial accounts or internal order IDs. Missing or out-of-branch order numbers return not-found without disclosing whether a foreign record exists.


## Loyalty aggregate overview read — 2026-12-18

`loyalty.overview.read` calls `LoyaltyService::assistantOverview` after the active Workspace/tenant/profile and `operations.view` checks. It returns bounded program, tier, reward, campaign and aggregate analytics only. The underlying service repeats existing membership and WorkspaceWideAccess checks. The model never receives member identity/contact data, individual balances, member number, party/membership IDs or the raw detailed Loyalty dashboard payload. Member pages remain only navigation targets and are not an AI data capability.


The 89-destination navigation map now includes the Loyalty dashboard page when the Workspace profile supports Operations and the user has `operations.view`. Individual Loyalty member details remain excluded from assistant data access.


## Restaurant reservation AI serializer regression — 2026-12-18

A duplicate `['restaurant', 'reservations']` match arm in `VerticalOperationsReadToolProvider::recordsForSection` made the intended database-row serializer unreachable. The earlier arm expected camelCase properties that `RestaurantService::reservationsData` does not return, so reservation detail could omit table/time/party/status fields while still passing the previous privacy-only assertions. The unreachable arm has been removed; the active serializer now emits the service's snake_case `area_name`, `table_number`, `party_size`, `starts_at`, `ends_at`, `status` and `source` fields. The existing Restaurant/Gaming reservation-and-waitlist regression test now asserts expected party sizes and non-empty reservation start times in addition to guest identity/contact exclusion. The related reservation/waitlist regression test passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the format-fixed/type-contract rerun is active on the latest feature head.


## Manufacturing production-order detail read — 2026-12-18

`manufacturing.order.details.read` accepts the exact `order_id` returned by `manufacturing.orders.read`. It calls `ManufacturingService::orderDetails`, which independently checks active Tenant/Workspace membership, `manufacturing.view` and branch visibility. The AI DTO is allowlisted and bounded to 50 material rows and 50 operation rows. It includes order number, product, planned/produced quantities, status/schedule, material quantities and operation progress only. It excludes operator names, employee identities, event history/IDs, financial costs, financial account references, ledger links, WIP amounts and other raw service payload fields. This is a read capability only; material reservation, consumption, output and cost operations retain their existing preview/approval lifecycle.


## Cash shift status read — 2026-12-18

`operations.cash.shifts.read` uses `SharedOperationsService::pageData` with its existing Tenant/Workspace membership and branch-visibility filtering. It requires `finance.view`, returns at most 20 shift status/timing rows, and deliberately omits opening/closing cash amounts, financial-account identifiers, operator identities and transaction details. It is an operational monitoring read, not a cash movement, shift opening or shift closing capability.


## Project detail read — 2026-12-18

`projects.project.details.read` accepts the exact project selector returned by `projects.list.read` and delegates access to `ProjectAccountingService::dashboard`, which rechecks active Workspace membership, project visibility and branch access. The AI DTO includes basic project metadata, physical progress, schedule delay state and at most 50 WBS stage summaries. It excludes budget, income/expense, contract values, payment data, party contacts, document metadata and raw dashboard collections.


## Payroll time-entry aggregate read — 2026-12-18

`workspace.payroll.time.entries.summary.read` delegates to `PayrollTimeEntryService::pageData`, which applies `payroll.view` and branch scope. The AI layer aggregates the bounded sample (maximum 250 rows) by entry type and status, returning counts and total minutes only. Employee identities/codes/IDs, individual entries, notes, review notes and employee lists are not exposed. The `truncated` flag is conservative when the sample reaches the service limit.


## Cheque summary read — 2026-12-18

`finance.cheques.summary.read` delegates to `ChequeManagementService::pageData`, which enforces `cheques.view`, branch scope and restricted payroll-cheque visibility. The assistant receives only counts by direction/status and due-date buckets from a maximum 25-record sample. It never receives cheque numbers, bank or party names, account identifiers, amounts, references, notes, cheque books or account lists.


## Bounded independent write-preview orchestration — 2026-12-18

The assistant may prepare up to three independent write previews in one turn. Each action remains pending and requires its own explicit approval; preview creation never executes the operation. Action idempotency is scoped by conversation, request, tool key and canonical argument fingerprint. Dependent actions must wait for the preceding action to be approved/executed, then the assistant can continue from the resulting state in a later turn. Pending previews are persisted and replayed together; if generation is interrupted, already-created previews are preserved and surfaced. This is not yet a durable dependency graph or a fully autonomous workflow engine.


## Private account settings navigation — 2026-12-18

The private-account navigation allowlist now includes the authenticated user's profile (`profile.edit`), appearance (`appearance.edit`) and security (`security.edit`) pages. These are navigation-only destinations through the existing five-minute signed personal-account gateway; no profile mutation, password change, session revocation, passkey operation or credential access is exposed to the model. The security page retains its password-confirmation middleware. The route catalog now records 89 explicit destinations: 75 Workspace and 14 private-account targets. `NavigationTargetRegistryTest` passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.


## Hospitality folio status summary — 2026-12-18

The `vertical.records.read` tool now accepts the Hospitality-only `folio_summary` section. It groups the bounded stay sample by folio status and returns counts only. Guest identity, folio IDs, line items, balances, taxes, payments, ledger references and monetary values are excluded. The summary inherits the active Hospitality profile, tenant/workspace and branch checks; source truncation remains explicitly reported. The folio-summary regression passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; exact-head rerun is active.


## Restaurant menu item update — 2026-12-18

The approved vertical action provider now exposes `restaurant.menu_item.update` for users with the active Restaurant profile and `restaurant.manage`. The model must first read the menu and use its opaque `selector_id`, `category_selector_id` and revision; the write requires the expected revision, target category, name and price, then delegates to `RestaurantService::updateMenuEntity`. The action remains preview-only until explicit approval, rechecks Workspace/profile/branch access, and uses the action lifecycle's idempotency key plus the service's immutable configuration event. The menu read returns only opaque selectors, revision and safe labels; it still excludes guest data and does not expose a customer/payment operation. The menu-item lifecycle regression covers preview non-mutation, approval, revision increment and replay, and passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3`; exact-head rerun is active.


## Restaurant menu item update — 2026-12-18

The model may update an existing Restaurant menu item through `restaurant.menu_item.update` after `vertical.records.read` returns its opaque selector and current revision. The write requires `restaurant.manage`, active Restaurant profile/branch, expected revision, and explicit approval. It delegates to `RestaurantService::updateMenuEntity` and uses the existing action idempotency key and append-only configuration event. The serializer now provides `selector_id` and `category_selector_id` as model-only opaque references while continuing to omit internal payloads and guest/customer data. A feature test covers read-to-write selector handoff, non-mutating preview, approval, revision increment and replay; exact-head CI is pending.


## Personal finance page reads — 2026-12-18

The Personal Finance Accounts, Transactions, Budgets, Goals and Recurring pages have bounded private-conversation reads. Account reads include posted per-account balance with explicit currency; transaction reads include linked account display name, amount, currency, type, date and description. Budget reads expose active expense-category selectors and available currencies; goal reads expose unused active branchless account selectors. Every read resolves only the authenticated actor's personal Tenant and Workspace; no model-supplied tenant/workspace selector is accepted. Thirteen owner-only writes use ActionLifecycleService preview, explicit approval, exact snapshot, revision checks and idempotency: account create/rename/status; budget and goal create, limited name/target-amount update, and status; plus recurring income/expense reminder create/update/pause/resume and due-occurrence review. These actions change account/planning/reminder metadata only; none posts ledger entries, transfers/deposits funds, changes balances or performs payments. Transaction CRUD/posting/reversal, account deletion, recurring cancellation/transfers and all money movement remain unavailable to Flame. Posted ledger transactions remain immutable and corrections use explicit reversal semantics.


## Personal finance calendar page read — 2026-12-18

The Personal Finance Calendar page now has `personal.finance.calendar.read`, an owner-only private-conversation read of the current Solar Hijri month. Transaction, savings-goal and budget-boundary events are individually bounded and the combined output is capped at 300 events. The tool excludes internal IDs and account/payment references; it does not create, modify or post any financial record. The Calendar page remains read-only for Flame; the separate personal-scope write lifecycle is still required for mutations.


## Personal finance calendar page read and regression coverage — 2026-12-18

The owner-scoped `personal.finance.calendar.read` tool covers the Calendar page's current Solar Hijri month. It returns a bounded set of posted transaction events, active savings-goal deadlines and budget boundaries (100 per source, 300 combined), and excludes internal IDs/account selectors/payment references. `PersonalFinancePageReadToolTest` now covers private-only tool discovery, owner scoping, bounded read-only output and Tenant-context restoration. The tests are added but deliberately not executed until final verification.


## Page audit progress — 2026-12-18

`PAGE_CAPABILITY_INVENTORY.md` now maps all 131 page modules to route/controller/operation families. This is a complete page-level inventory, not full service-level verification or AI enablement; each page still carries Partial, Human-only or Not audited boundaries. Credentials, security, PII-heavy lead data, billing/settlement, public publishing, subscription changes and external effects remain human-only.


## Page audit progress — 2026-12-18

`PAGE_CAPABILITY_INVENTORY.md` remains the canonical all-131-page mapping. Route/controller mapping does not certify every route's authorization, domain invariants, privacy fields or write lifecycle; those need their own service-level tests and explicit capability classification.


## Complete page inventory mapping — 2026-12-18

The page inventory now maps all 131 of 131 React page modules to route/controller families and operation boundaries across Core, Authentication, Settings, Invitations, Plans, Admin/Growth, Hospitality, Restaurant, Gaming, Personal Finance, Store and Workspace. This completes enumeration and route-family mapping only; it does not mark every operation Verified or AI-enabled. Service-level permission/scope/privacy checks, approval semantics and regression evidence remain outstanding where each page is Partial, Human-only or Not audited.


## Financial-account directory read — 2026-12-18

The Workspace Financial Accounts page now has a read-only `finance.accounts.read` directory capability. It requires finance.view, is Tenant/Workspace scoped, filters branch members to their active branch assignments and omits workspace-wide accounts for branch-only roles. Each visible account includes its posted balance and has_transactions flag, calculated from ledger lines restricted to the visible account set; values remain per-currency and are not combined. Bank institution names, account reference hints and numbers remain excluded. Account create/update/status continue through the existing finance.manage preview/approval lifecycle; hard-delete is not exposed.


## Payroll component configuration read — 2026-12-18

The Payroll components page has a bounded read-only directory for active component code/name/type and branch label. It requires payroll.view and uses PayrollAuthorization branch scope; default amounts, tax/insurance flags, employee data and formulas are not exposed. The existing time-entry create action remains independently approval-gated. Regression coverage passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.


## Payroll component read note

The shared Payroll components source module is outside the 131 route-page count, but its data surface is now covered by the bounded `workspace.payroll.components.read` tool. It exposes only code/name/type/branch and omits all component amounts, tax/insurance flags and employee data.


## Workspace member directory read — 2026-12-18

The Members page now has a read-only active-member directory requiring members.view. Only display name, workspace role and active status are exposed; email, phone, invitation tokens and permission internals are excluded. Member role changes, invitations, removal and ownership transfers remain human-operated. Regression coverage is added but not yet run.


## Branch transfer status read — 2026-12-18

The Branch Transfers page now has a read-only status summary for owners/admins/managers with operations.view. It reuses BranchOperationTransferService visibility checks and returns branch labels, status, timestamps and item count only. References, reasons, notes, internal IDs and item-level financial details are excluded. Request/approve/reject/ship/receive/complete/cancel remain human-operated. Test added; execution pending.


## Financial account mutations — 2026-12-18

Financial Accounts now supports approved create, update and activate/deactivate actions using the domain services. They require finance.manage and the existing preview/approval lifecycle. Update/status operations require a stable account revision fingerprint and reject stale snapshots; account type/currency/branch changes after ledger activity are still rejected by the domain service. No delete operation is exposed. Regression tests are authored and pending final execution.


## Workspace budget writes — 2026-12-18

The Budgets page supports active expense-category lookup, approval-gated creation and activation/deactivation, plus a narrowly scoped owner-only metadata update of name and target amount. Update reads supply an opaque revision token; the action requires a fresh preview and explicit approval, then locks the budget and rechecks the full fingerprint before changing only the two allowed fields. Category, currency, branch, dates and active state are preserved. No hard-delete, ledger posting or money movement is exposed. Lifecycle and stale-revision regression is covered by the Personal Finance action test.


## Exact provider inventory reconciliation — 2026-12-18

The current source inventory (2026-12-20) contains **241 unique keys across 37 tagged providers**: **100 read-only tools, 139 approval-gated business-write definitions, 1 temporary form-draft tool and 1 authorized navigation tool**. Provider breakdown: ActionsToolProvider 56 (43 read / 13 write); VerticalOperationsActionToolProvider 40 writes; SharedOperationsActionToolProvider 22 writes; ProjectAccountingActionToolProvider 14 writes; ManufacturingActionToolProvider 12 writes; LoyaltyActionToolProvider 4 writes; PayrollActionToolProvider 8 (7 read / 1 write); WorkspaceSettingsReadToolProvider 5 (3 read / 2 write); WorkspaceSubscriptionReadToolProvider 2 reads; WorkspaceCostCenterToolProvider 4 (1 read / 3 writes); WorkflowSequenceToolProvider 1 write; PersonalFinanceActionToolProvider 9 owner-only private planning/reminder/category writes; PersonalFinanceAccountActionToolProvider 3 owner-only private account writes; PersonalFinancePlanningActionToolProvider 2 owner-only budget/goal name-and-target-amount updates; VerticalOperationsReadToolProvider 17; PersonalFinancePageReadToolProvider 6; PersonalFinanceReadToolProvider 1; WorkspaceLedgerReadToolProvider 2; WorkspaceFinancialDocumentsReadToolProvider 2; WorkspaceInvitationSummaryReadToolProvider 1; WorkspaceOwnershipTransferSummaryReadToolProvider 1; WorkspaceDataExchangeStatusReadToolProvider 1; WorkspaceWebhookStatusReadToolProvider 1; WorkspaceSmsStatusReadToolProvider 1; WorkspaceApiTokenStatusReadToolProvider 1; LoyaltyReadToolProvider 2; GrowthPlatformAdminToolProvider 1; PersonalProfileReadToolProvider 1; WorkspaceKnowledgeSourcesReadToolProvider 1; WorkspaceKnowledgeSearchToolProvider 1; PersonalMemorySearchToolProvider 1; PersonalMemoryActionToolProvider 3; WorkspaceMemoryActionToolProvider 3; WorkspaceMemorySearchToolProvider 1; WorkspaceKnowledgeSourceManagementToolProvider 9 (2 reads / 7 writes); FormsToolProvider 1 temporary draft; NavigationToolProvider 1. These are source-level definitions, not per-user availability. The AiExtensionRegistry filters by trusted conversation context and permissions, then applies the configured 192-definition / 192,000-byte cap and logs any omitted definitions.


## Financial category configuration — 2026-12-18

The income/expense category directory now supports active/inactive filtering and model-only revision selectors. finance.category.create and finance.category.status.set are separate approval-gated writes. Status uses SetFinancialReferenceStatus, validates the revision again under lock, and prohibits system-category deactivation. Category deletion/arbitrary edit, ledger posting and financial settlement remain human-operated.


## Restaurant dining-table writes — 2026-12-18

The Restaurant floor page now supports approval-gated table update and available/out_of_service transitions in addition to table/area creation. Updates require expected revision and are rejected for occupied/reserved tables or when reservations/orders remain open. Transitions are limited to reversible maintenance availability and rechecked by RestaurantService. No delete, seating, order, reservation or settlement shortcut is exposed.


## Gaming station writes — 2026-12-18

Gaming Stations now support approval-gated create/update and reversible maintenance status transitions. Updates require expected revision and are rejected when sessions, active reservations or assigned waitlist entries exist. Status transitions are limited to available/needs_review/out_of_service and the domain service rechecks active use. Session start/end, settlement/payment and result correction remain human-only.


## Restaurant modifier configuration

Restaurant menu modifier groups and modifiers are now creatable through separate approval-gated actions. The modifier-group and modifier read sections provide opaque selector IDs for tool-to-tool reference only. The domain service enforces selection bounds, active-group ownership and decimal price-delta validation. No modifier delete or destructive group mutation is exposed; those operations require an explicit lifecycle and dependency review.


Restaurant modifier groups and modifiers support approved create actions and reversible status transitions only. The transition accepts modifier-group active/inactive and modifier available/unavailable states, with selector/revision read-back, server-side ownership checks and domain audit. Hard-delete and destructive group mutation remain unavailable.


Gaming tariff configuration now includes approval-gated branch-level update and reversible activation/deactivation. Model-only selector, revision and branch context are read through the gaming catalog; inactive tariffs are visible only in management context to support safe reactivation. Global tariffs and session/settlement changes remain outside the AI write surface.


Restaurant menu state operations now cover reversible category activation, item availability, modifier-group activation and modifier availability. Each transition requires a matching selector/revision from the menu read section and is approval-gated with domain locking, active-parent checks, idempotency and audit. Deletion remains unavailable.


Restaurant menu item configuration also supports attaching an existing active modifier group. The operation requires selectors from the authorized menu and modifier-group reads, preview/approval, same-workspace validation, duplicate protection and audit. Detachment remains unavailable pending dependency/usage semantics.


Restaurant orders now support the non-terminal kitchen progression submitted → confirmed → preparing → ready through a branch-scoped, revision-checked, approval-gated action. Completion/inventory consumption, cancellation/inventory release, settlement and payment remain human-controlled.


Gaming reports now have a bounded aggregate read for a maximum 93-day range. It requires reports.view, applies the current accessible branch, and includes financial totals only with finance.view. Player identities and individual result rows remain excluded.


Historical source-level count at an earlier baseline was 119 distinct tool keys / 74 writes. It is superseded by the current audited count of 214 source keys / 122 approval-gated business writes above.


Gaming reservations support pending-reservation confirmation with compatible station assignment and a separate arrival action during the scheduled window. Both are branch-scoped, revision-checked, approval-gated and revalidated by GamingCenterService. Guest identity/contact fields remain excluded. Cancellation, no-show and session start/end are not exposed.


Hospitality housekeeping now supports approval-gated assignment of an open task to an exact, unique active branch staff member. The model sees only the staff name from the authorized roster; user IDs are resolved server-side and never returned. Task revision, branch membership, idempotency and audit are rechecked at execution.


Current provider-source count after the Restaurant reservation tranche: 127 distinct model-facing keys, including 82 approval-gated business writes and one temporary form-draft tool (not an executable business write). `VerticalOperationsActionToolProvider` currently registers 36 unique write definitions, each with a matching strict input schema. The schema regression test verifies every registered write definition exposes an object schema, `additionalProperties: false`, explicit required fields and a properties map.


Gaming waitlist operations now support approved readiness and station assignment only. Assignment validates compatible capacity/device type and rechecks active sessions, current/future reservations and duplicate assignments. Cancellation remains human-controlled and guest identity/contact fields remain private.


Gaming reservations also support approval-gated arrival/check-in only while a confirmed reservation is within its scheduled time window. Cancellation, no-show and session lifecycle remain human-controlled.


## Latest Store variant capability reconciliation — 2026-12-18

- `store.variant.create` creates a child under an active parent product with a server-generated SKU.
- `store.variant.update` changes only name, barcode and bounded attributes under expected-revision control; domain restrictions for operational history remain authoritative.
- `store.variant.status.set` is a reversible, audited active/inactive change under expected revision.
- All three are hidden from non-Store profiles during contextual tool discovery and use `operations.manage`, Store profile validation, preview → explicit approval → execution, and a server-derived idempotency key. Output excludes balances, movements, price lists and financial data. No hard-delete tool is exposed.
- `StoreVariantActionToolTest` covers preview non-mutation, approval, create/update/status execution, revisions, replay and non-member denial. Exact-head CI for SHA `9e7e320810cf2646363cd70a3097b2b7faf6b35d` is still running.

## Latest Hospitality read-to-action reconciliation — 2026-12-18

- Hospitality `rooms` records expose `selector_id`, `room_id`, `room_type_id` and revision; `room_types` expose `selector_id` / `room_type_id`; `rates` expose `selector_id` / `rate_id` / `room_type_id`; housekeeping tasks expose `selector_id` and revision.
- These selectors let the assistant use a bounded, privacy-safe read to prepare the existing room, rate and housekeeping-task create actions. They do not expose guest names/contact, internal notes, nightly rate amounts, deposits, folio totals or ledger identifiers.
- `VerticalOperationsReadToolTest` creates scoped room type, room, rate and housekeeping records, verifies all returned selectors against the exact created IDs, and asserts financial/private fields are absent.

## Latest Restaurant reservation lifecycle reconciliation — 2026-12-18

- `restaurant.reservation.confirm` confirms a pending reservation and reserves a compatible available table in the same branch, with area/capacity, overlap and active-order checks.
- `restaurant.reservation.arrive` records attendance only for a confirmed reservation within its scheduled time window.
- Both require `restaurant.manage`, a bounded reservation read selector/revision, a non-mutating preview, explicit approval, server-derived idempotency and domain audit. Guest name/contact fields are excluded from tool output.
- `VerticalOperationsActionToolProviderTest` covers insufficient-table-capacity rejection, no mutation before approval, table reservation, replay, early-arrival rejection, in-window arrival and privacy minimization.
- Reservation cancellation/no-show, billing, settlement and payment remain human-controlled.

## Latest vertical capability reconciliation — 2026-12-18

Source code revision: `96a65bce94cdf0ee1797e1ac5a71ed9ce09bbe5a`.

- Hospitality: the assistant can create room types, rooms, rates and housekeeping tasks; assign a task to one exact, unique active branch-staff name; and move an existing task through allowed revision-checked statuses. Reservation lifecycle, check-in/out, folio and financial operations remain human-controlled.
- Restaurant: the assistant can create and update menu items, create menu categories/modifier groups/modifiers, change reversible menu states, attach active modifier groups, manage dining areas/tables under revision and occupancy checks, create pending reservations/waitlist entries, transition waitlist readiness, and move kitchen orders only through submitted → confirmed → preparing → ready.
- Gaming: the assistant can create/update/transition stations, create and update branch tariffs, set tariff active status, create time packages/catalog services, create pending reservations, confirm reservations with compatible station assignment, record arrival only within the scheduled window, and move waitlist entries waiting → ready → assigned with compatible station assignment.
- No AI hard-delete action is exposed. Restaurant payment/settlement, Gaming session start/end/settlement/payment/result correction, Hospitality cancellation/refund/check-in/out/folio settlement, external effects, credentials/security and Growth publishing remain human-controlled.
- The 131-page inventory is mapped, while detailed service-level coverage and runtime `php artisan route:list` export remain open. The 89 navigation destinations are not equivalent to 131 page capabilities.


## Cross-page sequential workflow coverage

The cross-page workflow tool can coordinate only registered, available, approval-gated write operations in the current Workspace. Each step retains its own existing page/domain permission checks, preview snapshot, explicit approval, idempotency and audit lifecycle. Dependencies are limited to required scalar outputs from earlier completed steps. This is orchestration support, not blanket access to all 131 page operations. Payment/settlement, ledger posting, signatures, HR-sensitive changes, tax filings, credentials/security, external effects, publishing and destructive/bulk actions remain outside generic workflow execution.


## Project progress report stage detail

`projects.progress.report.details.read` accepts a project selector and progress-report selector already returned by authorized project reads. It reuses the project service's tenant/workspace/branch authorization, verifies that the report belongs to that project, and returns at most 50 stage items. Submitter/approver identities and database ownership fields are omitted; financial progress fields are independently gated by `finance.view`.


## Workspace ledger entries read — 2026-12-18

- Added finance.ledger.entries.read as a read-only Workspace tool, backed by ReadWorkspaceLedgerEntries and the same FinancialAccountAuthorization checks used by WorkspaceLedgerController.
- The service enforces finance.view, active Tenant/Workspace membership, authorized branch scope and account branch access. It applies date, entry type, branch, account and text filters; the date range is capped at 93 days and the result at 30 entries, with up to 40 lines per entry.
- Output returns amount/currency/type/description/time and debit/credit labels only. It excludes entry/line/creator/Tenant/Workspace IDs, reversal IDs, idempotency keys and hashes. Account and cost-center labels are hidden when outside the user's branch scope.
- The tool does not post, update, reverse, settle, import or reconcile. Those remain distinct human-operated workflows.


## Workspace bank reconciliation summary read — 2026-12-18

- Added finance.bank.reconciliation.summary.read, backed by FinancialDocumentService::assistantBankReconciliationSummary.
- Requires finance.view, an active business Workspace, Tenant membership and the server-resolved financial branch/account scope. Optional date range is limited to 93 days; optional bank account selection must belong to the same accessible Workspace/branch scope.
- Output contains aggregate unmatched/matched/ignored counts and absolute amounts grouped separately by currency. No statement rows, descriptions, external references, cheque numbers, match identities, account IDs or internal record IDs are returned.
- This is not a reconciliation action. CSV imports, matches, allocations, ignore/restore, journal posting, settlement and reversal remain human-operated.
- Regression coverage added in WorkspaceBankReconciliationSummaryReadTest; not executed.


## Workspace payables and receivables reads — 2026-12-18

- Added finance.payables.read and finance.receivables.read through WorkspaceFinancialDocumentsReadToolProvider and FinancialDocumentService::assistantFinancialDocumentsRead.
- Both require finance.view and reuse the service's active Tenant/Workspace membership and server-derived branch scope. Search is limited to document number and results are capped at 30.
- The allowlisted DTO includes only document number, issue/due dates, currency, total, settled, remaining and status. It omits supplier/customer names and contacts, payment rows, notes, account IDs, journal IDs, creator IDs and all internal record IDs.
- The payables query always filters out payroll-linked documents by requiring payroll_slip_id IS NULL, even when the viewer also has financial visibility. Payroll-sensitive payables are not exposed by these tools.
- No payment, collection, posting, settlement, edit or reversal tool is added. These remain separate human-operated financial workflows.
- Regression fixture uses the existing Operations domain to create a received supplier purchase and a posted customer sale, then checks the minimized output and non-member denial. Tests have NOT been run.


## Workspace cost-center operations — 2026-12-18

- Added finance.cost_centers.read, finance.cost_center.create and finance.cost_center.status.set through WorkspaceCostCenterToolProvider.
- The directory uses ListWorkspaceCostCenters and FinancialAccountAuthorization. It returns up to 50 names/codes/statuses and branch labels; shared centers remain visible, while branch-owned rows are filtered to assigned branches.
- selector_id and expected_revision are model-only values. The directory omits tenant, workspace, branch, creator and internal database fields.
- Creation uses the existing CreateCostCenter service; status changes use SetFinancialReferenceStatus. Both require finance.manage, active membership, entitlement and branch access, and each requires an individual action preview and approval.
- Status changes compare the exact read revision again under the domain transaction lock. A stale revision is rejected. No delete action is exposed.
- WorkspaceCostCenterToolProvider adds 3 source-level tool keys, of which 2 are approval-gated writes. Regression tests cover read minimization, create preview/approval/execution, status preview/approval/execution, stale revision rejection and non-member denial. Tests have NOT been run.


## Financial category status operations — 2026-12-18

- finance.categories.read now returns both active and inactive categories with optional type/status filters and a model-only revision fingerprint.
- Added finance.category.status.set in ActionsToolProvider (one new key, one new approved write). It requires finance.manage and workspace-wide financial-reference access.
- Preview reads the category in the active Tenant/Workspace and checks the exact revision. Execution calls SetFinancialReferenceStatus::setCategoryStatus, which rechecks the revision under lock and records the existing audit event.
- System categories cannot be deactivated at either preview or domain-service level. No category delete or arbitrary edit is exposed.
- Regression tests cover inactive-directory lookup, approved deactivate/reactivate, stale-revision rejection and system-category protection. Tests have NOT been run.


## Workspace Data Exchange status read — 2026-12-18

- Added data.exchange.status.read through WorkspaceDataExchangeStatusReadToolProvider, backed by ReadWorkspaceDataExchangeStatus.
- The service reuses DataImportService::dashboard and DataExportService::dashboard to preserve active Tenant/Workspace membership, workspace-wide access, operations.view, finance visibility and branch-filtered export permissions.
- Only owner/admin/manager roles receive this tool. It returns up to 10 recent import and export records with resource, format, status, row counters and timestamps. File names, private storage paths, source rows, mappings, error messages, internal IDs and download URLs are excluded.
- This is status-only: no upload, mapping, validation, confirm, create, download or delete operation is exposed. Bulk import/export remains user-controlled.
- Regression tests cover the allowlisted DTO, private file-name/path/payload exclusion, manager-role restriction and non-member denial. Tests have NOT been run.


## Workspace Webhook delivery status summary — 2026-12-18

- Added `integrations.webhook.delivery.summary.read` through `WorkspaceWebhookStatusReadToolProvider`, backed by `WebhookService::assistantDeliveryStatusSummary`.
- Available to Workspace-wide owner/admin/manager users with `operations.view`; the domain service reuses the established active Tenant/Workspace context checks.
- Returns only counts by queued/sending/retrying/delivered/failed/other for the last 30 days. It does not expose endpoints, URLs, subscriptions, secrets, payloads, response codes, error text or delivery IDs.
- No Webhook creation, activation, secret rotation, deletion, retry or send operation is exposed.


## Workspace SMS delivery status summary — 2026-12-18

- Added `integrations.sms.delivery.summary.read` through `WorkspaceSmsStatusReadToolProvider`, backed by `SmsService::assistantDeliveryStatusSummary`.
- Available to active Workspace-wide owner/admin/manager users with `operations.view`; the domain service performs membership, permission and WorkspaceWideAccess checks.
- Returns aggregate status counts for the last 30 days only. Recipient contact information, message bodies, consent records, provider identifiers, response codes and delivery error text are excluded.
- SMS sending, consent changes, template edits and provider configuration remain user-controlled.


## Workspace API-token status read — 2026-12-18

The API Tokens page now has one bounded, read-only model-facing status tool: `integrations.api_tokens.status.summary.read`. It is restricted to active Workspace owner/admin users with `operations.view` and returns aggregate lifecycle counts only. The existing `ApiTokenService` rechecks active tenant/workspace membership and permission. Names, prefixes, scopes, one-time secrets, hashes, internal IDs and creator details are excluded. The tool cannot issue, display, rotate or revoke credentials; those operations remain user-controlled.


## Hospitality availability query — 2026-12-18

The Hospitality overview/read provider now exposes `hospitality.availability.read` for authorized users. It requires an exact stay window of no more than 31 nights and a guest count of 1–20, and resolves a currently accessible branch. It uses the existing `HospitalityService::availability` overlap and rate-coverage checks, then returns bounded room-type counts and policy-compatible rate options without room numbers, room selectors, guest identities, booking IDs or payment data. Nightly amounts are included only when `finance.view` is authorized. The result is explicitly a snapshot, not a booking or guarantee; no reservation mutation is exposed by this tool.


## Hospitality calendar availability — 2026-12-18

The Hospitality read provider now also exposes `hospitality.calendar.availability.read`. The tool is branch-scoped, requires exact dates and a guest count, limits its window to 70 days and rejects past start dates. It delegates to `HospitalityService::calendarAvailability` and returns only blocked dates, without room or reservation identifiers, guest details or financial fields. It is complementary to `hospitality.availability.read`: the calendar identifies blocked nights, while the stay-window read provides room-type counts and rate options. Neither performs a reservation or guarantees availability.


## Restaurant table availability — 2026-12-18

The Restaurant read provider now exposes `restaurant.table.availability.read` for future booking windows no longer than 24 hours. It uses the current user's accessible branch and the existing RestaurantService confirmation rules: candidate tables must be active/available, have enough capacity, have no overlapping confirmed/arrived/seated reservation, and have no active order. At most 50 table candidates are returned; table/area selectors are model-only and guest details, reservation IDs, order contents and payments are excluded. The query creates no reservation or table hold, and the approval-gated confirmation flow rechecks the conditions under lock.


## Gaming station availability — 2026-12-18

The Gaming read provider now exposes `gaming.station.availability.read` for future booking windows no longer than 24 hours. It is scoped to an accessible active branch and filters by device type and party capacity. It excludes stations with active sessions, assigned waitlist entries and overlapping confirmed/arrived/in-session reservations, matching the existing confirmation service. At most 50 station candidates are returned without player/contact, reservation, session or payment data; selectors are model-only. The query creates no reservation or station hold, and approval-gated confirmation rechecks eligibility.


## Hospitality and Restaurant aggregate reports — 2026-12-18

The vertical reporting tools remain branch-scoped and require `reports.view` with a strict inclusive date range up to 93 days. `hospitality.reports.read` returns room/reservation/check-in/check-out/housekeeping counts plus separate per-currency gross receipts/refunds/net cash movement only when the report builder confirms finance.view/finance.manage. `hospitality.folios.summary.read` returns folio status counts and finance.view-gated per-currency billed/paid/deposit-applied/outstanding aggregates. `restaurant.reports.read` returns order/reservation/waitlist/table counts and, only when the report builder confirms finance.view/finance.manage, per-currency recorded-settlement aggregates. These reads do not expose guest/customer names or contacts, private notes, individual order/room/folio/bill/payment/settlement rows, account details or internal identifiers. Payment, billing, settlement and reservation cancellation/write operations remain unavailable to Flame.


## Workspace branch report capability — 2026-12-18

The Branch Reports page now has the bounded read-only tool `workspace.branch.reports.read`, backed by `BuildOrganizationBranchReport`. The current Workspace report viewers, organization managers and branch managers are evaluated against the same report-domain scope; branch managers can read only their assigned branches. The tool defaults to a 30-day window, caps the range at 93 days and returns at most 50 branch summaries. Operational counts and transfer states are included; financial totals appear only when `finance.view` is confirmed by the domain service. No contact/address fields, staff identities, customer records, raw transaction rows or internal IDs are returned. Branch mutations and cross-branch transfer transitions remain human-controlled.


## Store report page capability — 2026-12-18

The Store Reports page now exposes `store.reports.read` through the existing `VerticalOperationsReadToolProvider`, backed by `BuildVerticalOperationalReport`. The provider requires a Workspace profile/subscription that supports Store and a valid `reports.view`, `operations.view` or branch/organization manager scope. The domain service independently enforces active Tenant/Workspace membership, organization and allowed-branch scope. Date range defaults to 30 days and is capped at 93 days. The result contains four operational metrics, up to 31 daily posted-sales counts and up to eight top-selling product aggregates. Financial totals are omitted unless the domain service authorizes `finance.view` or `finance.manage`; the reported Store sales figure is gross posted sales and returns are not deducted. No customer PII, order rows, payment records or inventory transactions are returned. This read tool cannot create/post orders, receive purchases or mutate stock.


## Manufacturing employee and cost detail reads — 2026-12-18

- Expanded the existing `manufacturing.order.details.read` DTO without adding a broad new tool or changing its base `manufacturing.view` catalog eligibility.
- `employees` is appended only after `PayrollAuthorization::assertBranchAccess(..., 'payroll.view', order.branch_id)` succeeds. It contains at most 100 eligible operator names and 100 time-log summaries (employee name, operation, start/end and minutes). Notes, user IDs, contact data and raw time-log rows are not exposed.
- `financial` is appended only when `ManufacturingService::orderDetails` confirms `finance.view`. It includes direct-cost totals/by-type/entries, planned and actual conversion-cost values, variance, WIP debit/credit/balance and up to 100 WIP entries with quantity, unit cost, amount, currency and reversal aggregates. Account IDs, ledger links, source IDs and raw ledger payloads are excluded.
- Feature coverage inserts scoped fixture rows and verifies an authorized owner receives employee and cost information while a Workspace member without `payroll.view` or `finance.view` receives neither optional section. It also checks private time-log notes and ledger/source identifiers are not returned.
- This is read-only. Direct-cost posting and operator time-log entry remain separate human-controlled operations; no approval or execution boundary is changed.


## Manufacturing dashboard and capacity summary — 2026-12-18

The factory overview now has `manufacturing.dashboard.summary.read`, backed by `ManufacturingService::pageData`. It reuses the service's active Tenant/Workspace membership, manufacturing.view, subscription/profile and branch checks. The output contains aggregate schedule counts, up to 20 scoped work-center summaries and up to 14 days of aggregated capacity totals. Conversion costs are emitted only when the service confirms finance.view. It excludes production-order records, employee identities/time logs, BOM component detail, inventory movements, account IDs and ledger references. Existing order list/detail tools remain the route for individual order questions; writes continue to use separate approved action runs.


## Private Growth platform-admin summary — 2026-12-18

The Growth dashboard page now exposes `growth.dashboard.summary.read` only through a private assistant conversation and only when the authenticated user ID appears in `growth.platform_admin_ids`, matching the platform-admin allowlist used by the Growth dashboard middleware. The provider rechecks both the allowlist and private scope for definitions and preview; a Workspace conversation never receives this tool. It reuses `GrowthDashboardMetrics`, caps the date window at 93 days and returns aggregate counts, bounded daily trends, campaign/industry/channel summaries and currency-separated net attributed revenue/CAC in minor units. Lead rows, contact details, private notes, visitor keys and conversion records are not returned. Campaign/lead/spend/content/media writes remain outside this read-only provider.


## Payroll employee/contract read boundary — 2026-12-19

- Employee directory and base employee/contract details are now model-readable with `payroll.view`, including employee code/name/status, employment dates, branch/cost-center labels and bounded contract job/date/status data.
- Per-contract salary, currency, pay frequency and weekly working hours are appended only with the separate `payroll.compensation.view` permission. Contact fields and date of birth require `payroll.manage`; full national identity numbers are never returned.
- `PayrollAuthorization::branchScope` is reused for every query and rechecked for each optional field group. No branch-global null records are surfaced to branch-only users.
- Payslip lines/calculation snapshots, corrections, payroll approvals/calculation/posting/disbursements and contract lifecycle writes remain outside the read tools.


## Payroll payslip detail read boundary — 2026-12-19

- The compensation-only `workspace.payroll.employee.slips.read` returns bounded slips for calculated/approved/posted/locked runs and never returns drafts that have no payroll run state.
- It includes original and effective totals after posted corrections, per-component line amounts and aggregate attendance/leave/overtime minutes. Each slip retains its currency and run/slip state.
- PayrollAuthorization rechecks `payroll.compensation.view` and branch scope before the employee and slip queries. No correction reasons, internal IDs, journal links, calculation hashes or snapshots are exposed.
- Calculations, approvals, corrections, posting, disbursement and legal employment changes remain separate human/reviewer-controlled operations.


## Payroll run amount visibility — 2026-12-19

- Run status, period, branch label, employee count and currency remain available under `payroll.view`.
- Gross, deductions, tax, employee/employer insurance and net run totals are optional and require the separate `payroll.compensation.view` field gate plus the matching run branch.
- The feature test proves a role with only `payroll.view` sees the run status but does not receive `financial_totals`; workspace owners with compensation access receive the six amounts, preserving the run currency.
- Payroll calculation, approval, correction, ledger posting and disbursement remain human/reviewer-controlled.


## Payroll period directory coverage — 2026-12-19

The Payroll period calendar is now available through `workspace.payroll.periods.read` with `payroll.view`. It returns bounded period metadata and a run count calculated against the reader's assigned branch scope. Periods are workspace-level operational metadata, while their run counts remain branch-filtered. No compensation values, employee identities or internal IDs are included.


## Vertical dashboard panel coverage — 2026-12-19

The unified `vertical.report.read` output now includes the aggregate breakdown/details panels calculated by the report domain service for Store, Restaurant, Gaming and Hospitality. It returns labels and quantities only, with bounded counts and titles; no individual orders, customer/guest/player identities, payment records or internal IDs are exposed. Inclusive report windows are capped at 93 days. Financial values remain behind the service's finance permission check, and `financial_note` must be used when interpreting them.



## Shared Operations dashboard read boundary — 2026-12-19

The new dashboard tools reuse the same `pageData('inventory')` and `pageData('purchasing')` calls as the UI dashboard controller. Branch-sensitive metrics and recent activity stay inside the reader's assigned branch scope; product catalogue counts are workspace-wide. Recent order rows contain only the visible order number, status and timestamps; movement rows contain product/warehouse labels, quantity, unit, type and timestamp. Party/customer details, money, payment data, internal IDs and actor information are not returned.


## Project portfolio dashboard boundary — 2026-12-19

The new portfolio summary uses the same ProjectAccountingService membership/profile and branch visibility checks as the project list page. It returns aggregate status and timing counts with recent project code/title/date metadata only. Client/contractor names, budget amounts, contract values, payment details, valuation amounts, journal identifiers and internal IDs are excluded; finance data remains available only through the dedicated finance-gated tools.


## Payroll finalized report read

The new report reader exposes the existing issued-slip aggregation for locked Payroll runs and periods. It uses Decimal-safe posted-correction math, keeps currencies separate, and rechecks `payroll.compensation.view` and assigned-branch scope on every read. It does not expose employee rows, contract data, internal identifiers or payroll calculation snapshots.


## Payroll time-entry detail read — 2026-12-19

The Payroll time-entry page now has a dedicated read-only `workspace.payroll.time.entries.read` capability. It delegates to the existing `PayrollTimeEntryService::pageData`, preserving `payroll.view`, active Tenant/Workspace membership and assigned-branch authorization. Flame maps at most 100 entries from the existing 250-row sample to employee code/name, branch label, entry type/date, minutes, leave classification/pay status, entry status, source and review timestamp. Internal IDs, entry notes, reviewer notes, contact fields and compensation amounts are not returned. Submission remains a separate approval-gated action; approval/rejection and compensation-changing operations remain human/reviewer-controlled.


## Personal finance account balance read — 2026-12-19

The existing private-only `personal.finance.accounts.read` capability includes posted balance per account and an explicit `has_transactions` signal. The calculation uses the same debit-positive/credit-negative ledger-line convention as the personal account UI, with explicit owner personal Tenant/Workspace scope. Currency stays account-local; no cross-currency totals are computed. Institution name, bank reference hints, credentials and payment detail remain excluded. This does not add financial write capability.


## Workspace financial account balances — 2026-12-19

The existing `finance.accounts.read` now returns posted balance and `has_transactions` per authorized visible account. The provider explicitly calls `FinancialAccountAuthorization::assertCanView` and resolves the assigned branch scope before both the directory and ledger-line queries. Only visible account IDs participate in aggregation; branch-only users cannot see workspace-wide or another branch’s account balances. Each value stays with its account currency, and the calculation follows the same debit-positive/credit-negative convention used by the account ledger UI. Bank institution, account number and reference hints remain excluded. No payment, transfer, account write or ledger mutation capability is added.


## Personal transaction account labels — 2026-12-19

The private `personal.finance.transactions.read` tool now includes the linked account's display name, resolved through the ledger-line relationship. The response remains a bounded, allowlisted read: no account identifiers, bank references, counterparties, payment metadata or ledger links are returned. The owner-only private-conversation guard and read-only boundary remain unchanged.


## Cheque summary finance gate — 2026-12-19

The existing `finance.cheques.summary.read` retains its `cheques.view` read contract and branch/payroll-cheque filtering through `ChequeManagementService::pageData`. It now optionally adds `sampled_amount_totals_by_currency` only after a separate `FinancialAccountAuthorization::assertCanView` check and a second assigned-branch filter. Each total explicitly covers only the bounded 25-record sample; currencies are never added together. The DTO still excludes cheque numbers, bank/party names, account IDs, references and notes. Roles with `cheques.view` but without `finance.view` receive no amount field. The operation remains read-only.


## Cheque ageing report read — 2026-12-19

The new `finance.cheques.aging.summary.read` uses the full `ChequeManagementService::agingData` path rather than a model-generated sample. It inherits the service's `cheques.view`, assigned-branch and payroll-cheque visibility checks. Counts by due bucket/status remain available to cheque viewers; all amount totals and weighted maturity values/dates require a separate `finance.view` check and finance branch-scope resolution. The AI DTO excludes individual cheque rows, parties, bank names, account IDs, references, notes, inbox items and holder details. It is read-only; cheque lifecycle, settlement, allocation, reversal and reminder mutations remain human-controlled.


## Cheque reminder summary read — 2026-12-19

The new `finance.cheques.reminders.summary.read` is a privacy-minimized read of the existing reminder register and the current actor's reminder inbox. It uses `ChequeManagementService::remindersPageData`, inheriting `cheques.view`, assigned-branch and payroll-cheque visibility. It returns counts by reminder status/due window and sampled unread inbox counts only; private notes, inbox titles/bodies, cheque identifiers/numbers, party/bank names, accounts, amount, reference and reminder IDs are not exposed. The read does not create, complete, cancel or mark any reminder as read.


## Hospitality report financial totals and refunds — 2026-12-19

`hospitality.reports.read` remains `reports.view`-gated for operational counts. It now reuses the established vertical report builder to provide gross deposits and folio payments, immutable deposit refunds and net cash flow by currency only when the builder authorizes `finance.view` or `finance.manage`. The refund query is explicitly Tenant/Workspace/branch/date scoped; arithmetic uses `Decimal`. No recognized revenue/profit claim is made. Users without finance access receive no amounts. No row-level guest, room, reservation, folio, payment, account or ledger data is returned.


## Workspace settings page — manager-scoped read — 2026-12-19

The `workspaces/settings/edit.tsx` page now has the read-only `workspace.settings.summary.read` tool. It reuses `WorkspaceAuthorization::assertCanManage` and requires the exact active business Workspace/Tenant context plus `workspace.manage`. The companion `workspace.settings.name.update` permits a `workspace.manage` user to rename the Workspace only through explicit preview/approval/idempotency; `UpdateBusinessWorkspace` locks the row, rechecks authorization/entitlement, regenerates the slug, rejects duplicates and audits the change. Fresh preview comparison resets approval if the Workspace changes concurrently. Archive and restore remain human-operated. Organization legal/tax identifiers, contacts, addresses, billing data and internal IDs are excluded. Owner access, ordinary-member denial, context mismatch and output minimization are covered by a feature test.


## Organization settings page — privacy-filtered summary — 2026-12-19

The `workspaces/organization/edit.tsx` page now has the read-only `workspace.organization.summary.read` capability for active Workspace managers. It reuses `WorkspaceAuthorization` and resolves the organization by Tenant + Workspace. Only display name, business type, country code, timezone, base currency and status are returned. Legal name, registration/tax identifiers, contact details, website, exact address, postal code and internal IDs stay excluded. A separate `workspace.organization.name.update` permits only display-name changes through the explicit approval/idempotency lifecycle and existing `UpdateOrganization` service; stale previews reset approval. Other organization edits remain human-operated.


## Restaurant menu configuration updates — 2026-12-19

The Restaurant menu page now supports approval-gated updates for menu categories, modifier groups and modifiers via `restaurant.menu_category.update`, `restaurant.modifier_group.update` and `restaurant.modifier.update`. They reuse `RestaurantService::updateMenuEntity`, resolve exact Workspace records, require expected revisions and preserve existing modifier-group constraints and modifier parent assignment. The menu-domain service rechecks the revision under lock, persists an idempotency event and writes an audit event. Category updates are name/sort-order only; group updates are name-only; modifier updates are name/price-delta only. Delete, detach, parent reassignment and all order/billing/payment operations remain unavailable.


## Restaurant inventory default warehouse — 2026-12-19

`restaurant.inventory.settings.read` exposes only the active branch's default warehouse label, setting revision and a bounded list of active warehouses with model-only selectors. `restaurant.inventory.warehouse.set` is an approval-gated write to `RestaurantService::setInventoryWarehouse`. The service rechecks active Workspace/branch context, locks the setting and selected warehouse, enforces expected revision and branch ownership, increments the setting revision, and records an idempotency event and audit event. It does not move stock, create stock balances or change valuation. A stale revision or selector from another branch is rejected.


## Private profile summary read — 2026-12-19

The authenticated owner may ask Flame to read their own profile display name and whether the email address is verified, but only in a private conversation with no active Tenant/Workspace context. The DTO intentionally excludes the email address, account identifiers, passwords, security settings, sessions and deletion eligibility. No profile or security mutation is exposed; those flows remain explicit user-operated screens.


## Private Personal Finance planning writes — 2026-12-19

The private Personal Finance lifecycle exposes fourteen approval-gated writes: account create/rename/status; budget and saving-goal create, limited name/target-amount update and status; and recurring reminder create/update/pause/resume/due-occurrence review. The chat orchestrator creates a pending preview; the authenticated owner must approve the exact snapshot before execution. Action lookup/approval/execution resolves the personal Tenant/Workspace only for its authenticated owner. Providers independently recheck private conversation ownership, active personal owner membership, workspace type, finance-management permission and active entitlement. These operations change metadata/planning/reminder state only and do not post ledger entries, transfer/reserve funds or change account balances. Transaction CRUD/posting/reversal, account deletion, recurring cancellation/transfers, payment and settlement remain unavailable.


## Private recurring reminders — 2026-12-19

The assistant can create income/expense reminder metadata, pause/resume an active rule, and mark the exact next due item as reviewed or skipped. Each operation requires a fresh preview and explicit owner approval, rechecks the owner’s private Personal Finance context, and uses an action-bound idempotency key. Cancellation is excluded because it is a one-way status transition. Transfer reminders, recurring-rule edits, automatic posting, payments, settlements and all ledger/money movement remain manual.


## Private reminder metadata update — 2026-12-19

A sixth owner-only Personal Finance action, \`personal.finance.recurring.update\`, allows only title, amount, cadence or description changes to active/paused income/expense reminders. It requires the exact current revision, performs a second revision check in the service transaction and preserves account/category/currency/date/timezone fields. Stale or transfer rules are rejected. The operation never posts ledger entries or moves money.


## Personal Finance budget and savings-goal status actions — 2026-12-19

\`personal.finance.budget.status.update\` and \`personal.finance.goal.status.update\` allow only reversible active/inactive changes to the authenticated owner's own private Personal Finance planning records. Each requires the exact record selector and expected current status from the owner's private read, a server-generated preview and explicit owner approval. The budget domain service locks and rechecks the expected state; the savings-goal service additionally constrains the Tenant, personal Workspace and owner membership, locks the row, rechecks the expected state and records an audit event. Stale state is rejected. Neither action changes amounts, accounts, transactions, ledger entries, deposits or balances. Regression coverage verifies pending-before-approval, successful owner-approved changes, audit events and unchanged ledger count.


## Private Personal Finance account actions — 2026-12-19

The authenticated owner may create an account using display name/type/currency, rename it (display name only), or reversibly activate/deactivate it. The private account read now returns an opaque expected_revision concurrency token alongside its model-only selector. The new dedicated PersonalFinanceAccountActionToolProvider independently verifies the authenticated private conversation, owner membership, personal Tenant/Workspace context, finance-management permission and active entitlement. Rename/status recheck the expected revision inside the locked domain service. Bank institution/reference/credential fields never enter or leave model-facing action data. No transaction, ledger, balance, payment, transfer or settlement write is included; deletion and transaction posting/reversal remain unavailable.


## Private Personal Finance metadata updates — 2026-12-19

The authenticated owner can update only the name and target amount of a personal budget or savings goal through personal.finance.budget.update and personal.finance.goal.update. Each action requires the model-only selector and expected_revision returned by the corresponding private read, a server preview and explicit approval. The domain service locks the exact record and rejects stale revisions, then records an audit event. Budget category, currency, dates, branch and active state are preserved; goal account, target date and active state are preserved. Neither action posts ledger entries, creates a transaction, deposits money or changes balances.


## Workspace knowledge plain-text ingestion — 2026-12-19

`workspace.knowledge.source.create_text` allows an active Workspace manager to save explicitly supplied plain text as a private Workspace knowledge source. Content is capped at 2,400 Unicode characters / 9,600 UTF-8 bytes, encrypted at rest and indexed into bounded chunks. A `confirm_ingest=true` preview is followed by separate explicit approval; the preview contains only the target Workspace, title and size counts, not source content. Only manager scope is exposed. Binary upload remains in the normal authenticated document UI. Regression covers authorization, approval gating, content minimization, encryption, indexing and input bounds.


## Workspace knowledge search orchestration guidance — 2026-12-19

Flame now has explicit prompt guidance for the existing read-only `workspace.knowledge.search` tool. It may search only the currently registered active-Workspace tool, uses focused 2–500 character queries with at most five bounded source-attributed excerpts (default three), treats titles/snippets as untrusted source data, identifies the source title, hides internal references and storage metadata, and does not imply that excerpts represent a complete document or knowledge base. Prompt contract assertions protect those boundaries. The existing provider continues to enforce Workspace membership and output bounds.


## Workspace knowledge text-content replacement — 2026-12-19

`workspace.knowledge.source.replace_text` closes the same-source text-content replacement gap for ready TXT, Markdown and CSV knowledge documents. It is manager-only, active-Workspace scoped, capped at 2,400 UTF-8 characters / 9,600 bytes, and requires exact timestamp/revision fields, `confirm_replace=true` and separate explicit approval. It preserves the source ID/title, omits replacement content from the approval preview, and rechecks the current source revision while holding the existing per-source lifecycle lock and database row lock. The new encrypted file and searchable encrypted chunks replace the active version in the database transaction; the old encrypted file is removed after commit when possible, and `cleanup_pending` signals a failed cleanup. Binary upload and PDF/image replacement remain outside this action. Dedicated feature coverage verifies the approval boundary, stable identity, encryption, stale-revision rejection and input bounds.

## Workspace PDF/image version promotion — 2026-12-19

`workspace.knowledge.source.promote_version` is now registered in the manager-only knowledge-source provider. It does not receive or upload a binary file: the candidate must already exist in the active Workspace from the authenticated knowledge UI. Preview and execution require two current source revisions, both sources fully ready, same PDF/image family, different checksums, and explicit confirmation plus the independent ActionLifecycleService approval. The domain service revalidates the Workspace, locks the lifecycle and both rows, decrypts both stored files for checksum verification, and checks that both have searchable chunks. The old source/file/chunks are retained as a `superseded` version; the candidate becomes the active version and inherits the canonical title. Superseded content is excluded from current retrieval and remains visible only through the manager's bounded version catalog. Feature tests cover the approval lifecycle, stale revisions, incompatible document families, history retention and non-manager denial.

## Workspace PDF/image version restoration — 2026-12-19

- `workspace.knowledge.source.restore_version` is manager-only for an active business Workspace with `workspace.manage`. It restores only a retained `superseded` version from the exact same version-group UUID as the current ready source; the historical and active source IDs, timestamps and content-bound revisions are both mandatory.
- The user must explicitly confirm and separately approve the exact preview. Execution takes the shared document-lifecycle lock, locks both rows in stable ID order, verifies both encrypted files by decrypting and comparing SHA-256 checksums, and requires both searchable encrypted chunk sets to remain present.
- Restore appends a new version number rather than moving the sequence backwards; the historical file is reactivated under its canonical title and records `restored_from_version_number`. The former active source becomes `superseded`; neither file nor chunks are deleted. For example, restoring historical v1 while v2 is active creates active v3.
- A source from another version group, stale revisions, non-ready active source, non-superseded historical source, incompatible PDF/image family, missing confirmation or incomplete encrypted/index state is rejected. The action never uploads, publishes or deletes a binary.
- Regression covers approved promotion followed by approved restoration, retention of all encrypted source files/chunks, increasing version sequence, missing confirmation, wrong version group and non-manager discovery denial.

## Workspace knowledge version history read — 2026-12-19

`workspace.knowledge.source.history.read` adds a bounded 1–20 entry history read for managers. It resolves the document-version group only on the server and returns safe per-version IDs/titles/status/version numbers/timestamps/revisions. It excludes filenames, checksums, storage paths, raw metadata and document content, and is unavailable to non-managers. The 131-page map remains an operation-family inventory, not proof of full page CRUD parity.

## Workspace cost-center display-name update — 2026-12-20

`finance.cost_center.update` adds a narrow update to the Ledger page's cost-center subresource. It changes only the display name. The preview is read-only and the write requires separate approval, the exact revision returned by the branch-aware directory read, finance.manage, current membership and branch access. The domain service rechecks all of these inside a transaction with row locks and records an audit event. It does not change codes, branches, balances, posted transactions or ledger entries. Cost-center deletion and code/branch edits remain unavailable.


## Payroll run read capability confirmation — 2026-12-20

Audit confirmed that `workspace.payroll.runs.read` already exists in `ActionsToolProvider`; it was not a missing tool and no new unique key was added. Existing coverage and its permission/branch-gated compensation behavior are exercised by `PayrollTimeEntrySummaryReadToolTest::test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope`. Keep it counted under the existing ActionsToolProvider definition; do not register it again in PayrollActionToolProvider.


## Store stock reservation summary — 2026-12-20

The Store tools now include `store.stock.reservations.summary.read`. It returns bounded counts per authorized branch for reserved, released and consumed reservation records; it never exposes reservation, sale-order, product or warehouse IDs, quantities, stock balances, customer details or money values. Discovery and execution require the Store profile plus `operations.view` or an active branch assignment. The service rechecks Tenant/Workspace membership and branch scope. Price-list write operations and reservation lifecycle mutations remain human/UI-controlled.
