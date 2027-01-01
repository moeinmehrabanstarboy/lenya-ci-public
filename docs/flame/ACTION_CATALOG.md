# Flame — Action Catalog

**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Working branch:** `feature/flame-full-application-intelligence`  
**Source baseline reviewed:** `89b7aadac969d8f0afec9f3ff3fa734800cab732` (current branch changes are tracked in `docs/DEVELOPMENT_CHECKPOINT.md`)  
**Audit date:** 2026-12-19

## Model-facing catalog and context limits

- The model-facing catalog is permission/profile filtered by the current conversation and now allows up to 192 tool definitions / 192,000 bytes by default, while the provider source inventory contains 241 unique keys; the registry logs included/omitted counts because a conversation may not receive every key. The registry logs included/omitted counts when the definition or byte limit is reached. Do not raise limits without measuring model context and latency.
- The sequential orchestration budget is five distinct read-only calls per turn. The model is instructed to issue one tool call per model response and wait for its result before selecting another.
- The bounded write-planning budget is up to three independent action previews per turn (`AI_MAX_WRITE_PREVIEWS`). Every preview remains pending and requires its own explicit approval; dependent steps must wait for the preceding action to be approved/executed. A preview is never execution.
- Current registered tool definitions are the source of truth for the capabilities the model may invoke. No unrestricted route, SQL, shell or arbitrary URL executor is added.
- The application context also provides a compact list of navigation destinations authorized for the current account/Workspace. It excludes URLs, internal IDs and membership/permission internals; page visibility never grants record or write access.

## Scope and counting rules

This catalog records the tool definitions found in the current provider source files. A tool is made available per conversation only after its provider evaluates the trusted conversation context, Workspace membership, role, profile and permissions. The static key count is not the same as the number of tools visible to every user.

- `ActionsToolProvider`: **56** definitions (43 read, 13 approval-gated writes).
- `VerticalOperationsActionToolProvider`: **40** approval-gated profile-scoped workflow writes.
- `SharedOperationsActionToolProvider`: **22** approval-gated Workspace operations writes.
- `ProjectAccountingActionToolProvider`: **14** approval-gated project/accounting writes.
- `ManufacturingActionToolProvider`: **12** approval-gated manufacturing writes.
- `LoyaltyActionToolProvider`: **4** approval-gated tier/reward/campaign writes.
- `PayrollActionToolProvider`: **8** definitions (7 reads, 1 approval-gated write).
- `WorkspaceSettingsReadToolProvider`: **5** definitions (3 reads, 2 approval-gated display-name updates), including `workspace.ai.configuration.read` for sanitized local runtime/voice diagnostics (driver, model-selection mode, safe token limits and configured flags only; no endpoints, hosts, paths or secrets).
- `WorkspaceSubscriptionReadToolProvider`: **2** owner-only read definitions.
- `WorkspaceCostCenterToolProvider`: **4** definitions (1 read, 3 approval-gated writes).
- `WorkflowSequenceToolProvider`: **1** approval-gated sequence-planning write.
- **PersonalFinanceActionToolProvider**: **9** owner-only private planning/reminder/category writes; **PersonalFinanceAccountActionToolProvider**: **3** owner-only private account writes; **PersonalFinancePlanningActionToolProvider**: **2** owner-only budget/goal metadata updates. Together they cover budget/goal create, limited name/target-amount update and activation/deactivation; account create/rename/status; reminder create/update/pause/resume and due-occurrence review. These are metadata/planning/reminder operations only; none posts ledger entries, transfers money or pays automatically.
- **PersonalMemoryActionToolProvider**: **3** owner-only private memory writes (create, revision-checked update and confirmed delete). All require explicit consent where content is stored/updated, a separate approval of the exact preview, and current owner-scope resolution; deletion additionally requires `confirm_delete=true`. Memory text and action arguments are encrypted at rest, previews avoid returning full content, and stale revisions are rejected.
- **WorkspaceMemoryActionToolProvider**: **3** shared-memory writes (create, revision-checked update and confirmed delete) for active business Workspaces only. Discovery and execution require `workspace.manage`; changes require consent (where content changes), exact-preview approval and atomic content-bound revision checks. Confidential notes remain manager-only and memory/action payloads are encrypted at rest.
- **WorkspaceMemorySearchToolProvider**: **1** read-only shared-memory search in a trusted active business Workspace with `workspace.view`. Ordinary members receive normal notes only; manager permission is rechecked before confidential notes are included. Results are limited to five excerpts of at most 800 characters and marked as untrusted memory data.
- **WorkspaceKnowledgeSourceManagementToolProvider**: **1** manager-only catalog read, **1** manager-only version-history read, **1** approval-gated plain-text source create, **1** approval-gated existing text-content replacement, **1** approval-gated source delete, **1** approval-gated retry for failed PDF/image processing, **1** approval-gated source-title update (metadata only), **1** approval-gated PDF/image version promotion and **1** approval-gated PDF/image version restoration. Version promotion requires two exact revisions, two ready documents from the same PDF/image family, encrypted-file integrity checks, completed searchable chunks, `confirm_promote=true` and separate explicit approval; it retains the previous encrypted source/chunks as a superseded history entry. Source selectors/revisions are shown only with `workspace.manage`; lifecycle writes are revision checked and lock protected.
- Private owner-only Personal Finance writes use the existing ActionLifecycleService preview, approval, execution, revision snapshot and idempotency lifecycle. The action context resolves the actor's personal Tenant/Workspace from authenticated ownership, never from model-supplied tenant/workspace selectors; approval/cancel/execute endpoints re-resolve the exact action for its owner. Budget and goal selectors are read from `personal.finance.budgets.read` / `personal.finance.goals.read` and stay model-only.
- Other read-only providers: WorkspaceKnowledgeSourcesReadToolProvider **1** (metadata/status only, active Workspace scope); WorkspaceKnowledgeSearchToolProvider **1** (short, source-attributed excerpts from retained Workspace knowledge); PersonalMemorySearchToolProvider **1** (owner-only private memory search); VerticalOperationsReadToolProvider **17** (3 module summaries and 13 availability/report/record/setting reads); PersonalFinancePageReadToolProvider **6**; PersonalFinanceReadToolProvider **1**; WorkspaceLedgerReadToolProvider **2**; WorkspaceFinancialDocumentsReadToolProvider **2**; WorkspaceInvitationSummaryReadToolProvider **1**; WorkspaceOwnershipTransferSummaryReadToolProvider **1**; WorkspaceDataExchangeStatusReadToolProvider **1**; WorkspaceWebhookStatusReadToolProvider **1**; WorkspaceSmsStatusReadToolProvider **1**; WorkspaceApiTokenStatusReadToolProvider **1**; LoyaltyReadToolProvider **2**; GrowthPlatformAdminToolProvider **1**; PersonalProfileReadToolProvider **1**.
- Core non-business helpers: FormsToolProvider **1** temporary form-draft tool and NavigationToolProvider **1** authorized page-navigation tool.
- **Current source inventory: 241 unique keys across 37 tagged providers — 100 read-only tools, 139 approval-gated business-write definitions, 1 temporary form-draft tool and 1 authorized navigation tool.** This is a source-level count, not the number visible in one conversation. Every provider still filters by authenticated context, Tenant/Workspace membership, role, profile, branch and permission. The default `AiExtensionRegistry` catalog limit remains 192 definitions / 192,000 bytes; it logs included/omitted counts if a particular conversation exceeds either bound. Keep this distinction explicit; do not claim that all 240 keys are simultaneously available to one user.
- `ToolRegistry` is the validated lifecycle registry for executable tools. `AiExtensionRegistry` supplies the broader model-facing catalog, including read-only, navigation and form-draft providers. They serve different parts of the runtime and should not be treated as interchangeable.

## Workspace ActionProvider definitions

| Tool key | Operation | Required permission(s) | Role restriction | Sensitivity | Risk | Explicit approval |
|---|---|---|---|---|---|---|
| `finance.report.read` | خواندن | `finance.view, reports.view` | owner, admin | financial | — | خیر |
| `finance.analytics.read` | خواندن | `finance.view, reports.view` | هر نقش دارای مجوز | financial | — | خیر |
| `finance.ledger.entries.read` | خواندن | `finance.view` | هر نقش دارای مجوز و محدوده شعب | financial_read | — | خیر |
| `finance.bank.reconciliation.summary.read` | خواندن | `finance.view` | هر نقش دارای مجوز و محدوده حساب بانکی/شعب | financial_read | — | خیر |
| `finance.payables.read` | خواندن | `finance.view` | هر نقش دارای مجوز و محدوده شعب | financial_read | — | خیر |
| `finance.receivables.read` | خواندن | `finance.view` | هر نقش دارای مجوز و محدوده شعب | financial_read | — | خیر |
| `finance.cost_centers.read` | خواندن | `finance.view` | هر نقش دارای مجوز و محدوده شعب | financial_read | — | خیر |
| `finance.cost_center.create` | نوشتن | `finance.manage` | هر نقش دارای مجوز و محدوده شعب | financial | medium | بله |
| `finance.cost_center.status.set` | نوشتن | `finance.manage` | هر نقش دارای مجوز و محدوده شعب | financial | medium | بله |
| `finance.cost_center.update` | نوشتن | `finance.manage` | هر نقش دارای مجوز و محدوده شعب | financial | medium | بله |
| `finance.categories.read` | خواندن | `finance.view` | هر نقش دارای مجوز | financial | — | خیر |
| `finance.category.create` | نوشتن | `finance.manage` | مالک/مدیر فضای کاری | financial | medium | بله |
| `finance.category.status.set` | نوشتن | `finance.manage` | مالک/مدیر فضای کاری | financial | medium | بله |
| `finance.budgets.read` | خواندن | `finance.view` | owner, admin | financial | — | خیر |
| `workspace.audit.read` | خواندن | `members.view` | هر نقش دارای مجوز | workspace_audit | — | خیر |
| `vertical.report.read` | خواندن | `workspace.view` | هر نقش دارای مجوز | operational_report | — | خیر |
| `projects.list.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `projects.dashboard.summary.read` | خواندن | `projects.view`؛ خلاصه مالی اختیاری فقط با `finance.view` | محدوده شعب مجاز | financial | — | خیر |
| `projects.project.details.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `data.exchange.status.read` | خواندن | `operations.view` | owner, admin, manager | business_operational | — | خیر |
| `integrations.webhook.delivery.summary.read` | خواندن | `operations.view` | owner, admin, manager | business_operational | — | خیر |
| `integrations.sms.delivery.summary.read` | خواندن | `operations.view` | owner, admin, manager | business_operational | — | خیر |
| `integrations.api_tokens.status.summary.read` | خواندن | `operations.view` | owner, admin | security_metadata | — | خیر |
| `workspace.branch.reports.read` | خواندن | `reports.view` یا عضویت فعال مدیر شعبه/سازمان | محدوده شعب مجاز | business_operational | — | خیر |
| `store.reports.read` | خواندن | `reports.view` یا `operations.view` یا عضویت مجاز مدیر شعبه/سازمان | محدوده شعب مجاز در فضای فروشگاه | business_operational | — | خیر |
| `finance.cheques.summary.read` | خواندن | `cheques.view` | هر نقش دارای مجوز | financial_operational | — | خیر |
| `projects.period.report.read` | خواندن | `projects.view, finance.view` | هر نقش دارای مجوز | financial | — | خیر |
| `projects.daily.logs.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `projects.progress.reports.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `projects.wbs.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `projects.progress.report.details.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `projects.contracts.read` | خواندن | `projects.view, finance.view` | هر نقش دارای مجوز | financial | — | خیر |
| `projects.valuations.read` | خواندن | `projects.view, finance.view` | هر نقش دارای مجوز | financial | — | خیر |
| `projects.documents.read` | خواندن | `projects.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `projects.project.create` | نوشتن | `projects.manage` | هر نقش دارای مجوز | business_write | medium | بله |
| `manufacturing.reference_data.read` | خواندن | `manufacturing.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `manufacturing.dashboard.summary.read` | خواندن | `manufacturing.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `manufacturing.orders.read` | خواندن | `manufacturing.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `manufacturing.order.details.read` | خواندن | `manufacturing.view` | هر نقش دارای مجوز | business_operational | — | خیر |
| `operations.cash.shifts.read` | خواندن | `finance.view` | هر نقش دارای مجوز | financial_operational | — | خیر |
| `workspace.branch.create` | نوشتن | `branches.manage` | هر نقش دارای مجوز | business_write | medium | بله |
| `store.inventory.read` | خواندن | `store.view` | هر نقش دارای مجوز | inventory | — | خیر |
| `store.dashboard.summary.read` | خواندن | `store.view` | هر نقش دارای مجوز و محدوده شعب | business_operational | — | خیر |
| `store.catalog.products.read` | خواندن | `operations.view` | هر نقش دارای مجوز | inventory | — | خیر |
| `operations.inventory.read` | خواندن | `operations.view` | هر نقش دارای مجوز | inventory | — | خیر |
| `operations.dashboard.summary.read` | خواندن | `operations.view` | هر نقش دارای مجوز و محدوده شعب | business_operational | — | خیر |
| `workspace.tax.submissions.read` | خواندن | `tax_invoices.view` | هر نقش دارای مجوز | tax_operations | — | خیر |
| `workspace.payroll.runs.read` | خواندن | `payroll.view` | هر نقش دارای مجوز | payroll_operational | — | خیر |
| `workspace.payroll.periods.read` | خواندن | `payroll.view` | هر نقش دارای مجوز | payroll_operational | — | خیر |
| `workspace.payroll.finalized.report.read` | خواندن | `payroll.compensation.view` | هر نقش دارای مجوز و محدوده شعب | payroll_sensitive | — | خیر |
| `workspace.payroll.time.entries.summary.read` | خواندن | `payroll.view` | هر نقش دارای مجوز | payroll_operational | — | خیر |
| `workspace.payroll.employees.read` | خواندن | `payroll.view` | هر نقش دارای مجوز و محدوده شعب | payroll_operational | — | خیر |
| `workspace.payroll.employee.details.read` | خواندن | `payroll.view`؛ مبالغ با `payroll.compensation.view`؛ تماس با `payroll.manage` | هر نقش دارای مجوز و محدوده شعب | payroll_sensitive | — | خیر |
| `workspace.payroll.employee.slips.read` | خواندن | `payroll.compensation.view` | هر نقش دارای مجوز و محدوده شعب | payroll_sensitive | — | خیر |
| `workspace.branch.update` | نوشتن | `branches.manage` | هر نقش دارای مجوز | business_write | medium | بله |
| `workspace.branches.read` | خواندن | `branches.view` | هر نقش دارای مجوز | workspace_directory | — | خیر |
| `workspace.branch.staff.read` | خواندن | `branches.view` | هر نقش دارای مجوز | workspace_member_directory | — | خیر |

### Descriptions and data boundaries

- **`finance.report.read`:** Read the authorized financial summary and category totals for the active workspace.
- **`finance.analytics.read`:** Read recorded Workspace profit and loss, balance sheet, receivables/payables aging, bank balances and a deterministic 180-day cash-flow schedule. Results stay separated by currency. Forecasts are based on posted bank balances, open documents, cheques and working-calendar rules; they are not statistical predictions.
- **`finance.ledger.entries.read`:** Read up to 30 posted ledger entries and their debit/credit lines for a date range of at most 93 days. Requires `finance.view`, enforces active branch/account visibility, and omits entry, line, creator, Tenant/Workspace and idempotency identifiers. It never posts or reverses a transaction.
- **`finance.bank.reconciliation.summary.read`:** Read only aggregate unmatched/matched/ignored counts and absolute amount totals grouped by currency for a maximum 93-day range. Requires `finance.view` and authorized bank-account/branch scope. It excludes statement descriptions, external references, cheque numbers, match identities and record IDs; it never imports, matches, allocates, ignores or restores transactions.
- **finance.payables.read / finance.receivables.read:** Read at most 30 authorized documents per call, with document number, issue/due dates, currency, gross amount, settled amount, remaining amount and status. Requires finance.view; payroll-linked payables, counterparty identities, contacts, payment lines, notes, account IDs, journal IDs and internal record IDs are excluded. Search is limited to document numbers. These tools do not pay, collect, post, settle, edit or reverse documents.
- **finance.cost_centers.read:** Read up to 50 authorized cost centers with name, code, active status and branch label. Shared centers are visible alongside the user's assigned branches. The model-only selector and revision are never user-facing.
- **finance.cost_center.create:** Prepare and create a branch-scoped or shared cost center through CreateCostCenter after individual preview approval. finance.manage, branch authorization, active membership, entitlement and audit are enforced by the existing service.
- **finance.cost_center.status.set:** Activate or deactivate a center through SetFinancialReferenceStatus after an independent preview approval. It requires the exact selector and expected_revision from the latest directory read; stale revisions are rejected. No delete operation is exposed.
- **finance.cost_center.update:** Rename only the cost-center display name through `SetFinancialReferenceStatus::renameCostCenter` after an independent preview approval. It requires the latest directory revision; active membership, `finance.manage`, branch access and revision are rechecked under row lock, and the change is audited. Cost-center code, branch assignment, balances, transactions and ledger entries are not modified.
- **finance.categories.read:** Read the bounded income/expense category directory, including inactive entries when requested. Each result includes model-only category_id and expected_revision values; never show them.
- **finance.category.create:** Create an income/expense category after explicit approval through CreateFinancialCategory. Workspace-wide finance.manage, duplicate-name checks, chart-of-accounts synchronization and audit are enforced.
- **finance.category.status.set:** Activate/deactivate an existing category through SetFinancialReferenceStatus after an independent preview approval. It requires the exact category_id and expected_revision from the latest directory result; stale revisions are rejected inside the domain transaction. System categories cannot be deactivated. No category delete or arbitrary edit is exposed.
- **`finance.budgets.read`:** Read workspace expense budgets, target amounts and current actuals. Available only to workspace owners and administrators.
- **`finance.cheques.summary.read`:** Read up to 25 authorized cheque records through `ChequeManagementService::pageData` and return aggregate counts by direction/status and due-date buckets. After an independent `finance.view` check, it may also return the sampled amount total grouped by currency, restricted again to the finance reader's assigned branch scope. The amount is explicitly a 25-row sample, not the Workspace-wide total. Cheque numbers, bank/party names, account IDs, references and notes are always excluded; roles without `finance.view` receive no amount field.
- **`finance.cheques.aging.summary.read`:** Read the complete cheque aging aggregates from `ChequeManagementService::agingData`, including counts by direction/currency/status/due bucket. Bucket amount totals and weighted maturity amounts/dates are emitted only after a separate `finance.view` and branch-scope check. This report does not include cheque rows, numbers, bank/party identities, account details, notes or references.
- **`finance.cheques.reminders.summary.read`:** Read reminder counts by status/due window and the authenticated actor's sampled unread inbox count from `ChequeManagementService::remindersPageData`. The service enforces branch and payroll-cheque visibility. Reminder notes, titles/bodies, cheque numbers, parties, bank names, account IDs, amounts and IDs are excluded.
- **`workspace.payroll.time.entries.summary.read`:** Read up to 250 recent time entries through `PayrollTimeEntryService`, then expose only aggregate counts and total minutes by entry type/status plus the number of available draft periods. The service enforces payroll.view and branch scope. Employee names/codes/IDs, notes and individual rows are never returned.
- **`projects.project.details.read`:** Read an authorized project's schedule, physical progress and bounded WBS stage status after resolving the project selector from `projects.list.read`. The existing ProjectAccountingService rechecks Workspace membership, project visibility and branch scope. Financial values, partner contacts, documents and payment details are excluded.
- **`operations.cash.shifts.read`:** Read up to 20 authorized cash-shift status/timing records through `SharedOperationsService::pageData`. Requires `finance.view` and the service rechecks active Workspace and branch visibility. Cash amounts, financial account IDs, operator identities and transaction details are omitted.
- **`manufacturing.order.details.read`:** Read one production order's bounded material requirements and operation progress after resolving its exact selector from `manufacturing.orders.read`. ManufacturingService rechecks membership, `manufacturing.view` and branch visibility. When `payroll.view` plus the order's employee branch scope are authorized, the optional `employees` section contains eligible operator names and recorded operation time (never private notes or contact data). When `finance.view` is authorized, the optional `financial` section contains direct-cost entries, planned/actual conversion costs and WIP quantity/unit-cost/value details. Account selectors, ledger links, source IDs, employee contact details and internal event IDs remain excluded.
- **`workspace.audit.read`:** Read the latest workspace audit events visible to the active user. Sensitive event metadata is not exposed.
- **`vertical.report.read`:** Read a permission-scoped Store, Restaurant, Gaming or Hospitality dashboard for an inclusive range of at most 93 days. It returns bounded KPI cards, up to 31 daily trend points, up to 8 aggregate top-item/category rows, up to 20 detail aggregates where supported and an explicit financial interpretation note. Financial totals remain hidden unless the underlying vertical service confirms finance access. No customer/guest/player identities, individual orders, payment rows, private notes or internal IDs are returned.
- **`projects.list.read`:** Read the first page of projects visible to the active workspace member without exposing project financial values.
- **`projects.period.report.read`:** Read the authorized project accounting period report for a bounded date range. Requires both projects.view and finance.view. Each project row retains its currency. The existing domain service requires project currency to match its Organization base currency; this tool does not calculate a combined monetary total across projects.
- **`projects.daily.logs.read`, `projects.progress.reports.read`:** Read bounded project work logs and progress-report lifecycle summaries through the existing branch-aware ProjectAccountingService. Creator, submitter and approver identities are excluded; financial progress is only returned by the service when finance.view is available.
- **`projects.wbs.read`:** Read bounded WBS revision history and the current working stage schedule. Stage budgets, approval identities and raw database identifiers are excluded.
- **`projects.progress.report.details.read`:** Read one project report and its stage-level items by an exact project/report pair. Financial progress is emitted only when the existing scoped service confirms finance.view; actor identities and raw stage/report IDs are omitted.
- **`projects.contracts.read`, `projects.valuations.read`:** Read bounded contract-revision and valuation summaries. Both require projects.view and finance.view; legal terms, signatures, payment account names, journal IDs and payment notes are excluded.
- **`projects.documents.read`:** Return document metadata only. File bytes, storage paths, disk names, hashes, signed URLs and uploader identities are never exposed.
- **`projects.project.create`:** Create a project in the active workspace after an explicit preview and approval, without setting or exposing financial values.
- **`manufacturing.orders.read`:** Read a bounded list of production orders visible to the active workspace member, using the existing manufacturing service and branch scope.
- **`workspace.branch.create`:** Prepare and, after explicit approval, create a branch in the active business workspace.
- **`store.inventory.read`:** Read a bounded, branch-authorized view of store inventory balances using the existing operations service.
- **`store.catalog.products.read`:** Search the active Workspace product catalogue. Returns only product identity, SKU/barcode, type, unit and inventory-tracking state. Use store.inventory.read for stock quantities. Inactive products are returned only when explicitly requested.
- **`store.variant.create`, `store.variant.update`, `store.variant.status.set`:** Create a child variant under an active parent product; update its name, barcode and attributes; and reversibly activate/deactivate it. All require `operations.manage`, the Store profile, an explicit preview and approval, expected revision for update/status and server-derived idempotency. SKU generation stays server-side. Only allowlisted variant fields are returned; stock balances, movements, price lists and hard-delete are excluded.
- **`operations.inventory.read`:** Read a bounded, branch-authorized view of operational inventory balances using the existing operations service.
- **`workspace.tax.submissions.read`:** Read bounded tax invoice submission status and non-sensitive operational metadata in the authorized workspace and branch scope.
- **`workspace.payroll.runs.read`:** Read up to 20 authorized run/period status summaries with branch label, employee count, currency and created date. It requires `payroll.view`; optional gross, deductions, tax, employee/employer insurance and net totals are attached only after a separate `payroll.compensation.view` check and its own branch scope. The output never includes employee identities, payslip line items, calculation snapshots or journal links; totals remain separated by currency.
- **`workspace.branch.update`:** Before editing, call workspace.branches.read and resolve the requested branch in the active Workspace. Use the directory internal branch id when available; the assistant must never ask for a code or numeric ID. When the user selects among duplicate names by current city or province, match those visible attributes as well. The server rechecks Tenant, Workspace and Organization scope. Then update only the display name, city or province after explicit preview approval. Branch code, status, main-branch state and contact details are not editable.
- **`workspace.branches.read`:** List branches in the authorized active Tenant and Workspace organization. Uses the existing branches.view authorization and returns a bounded directory without contact information.
- **`workspace.branch.staff.read`:** Read the active staff roster for one authorized branch. The existing branch-members service enforces membership scope; account identifiers and email addresses are excluded.

## Shared operations approved writes

| Tool key | Operation | Required permission | Domain service |
|---|---|---|---|
| `operations.party.create` | Create a customer, supplier or combined business party | `operations.manage` | `SharedOperationsService::storeParty` |
| `operations.category.create` | Create an operations category | `operations.manage` | `SharedOperationsService::storeCategory` |
| `operations.warehouse.create` | Create a warehouse in the active workspace/branch scope | `operations.manage` | `SharedOperationsService::storeWarehouse` |
| `operations.unit.create` | Create a measurement unit | `operations.manage` | `SharedOperationsService::storeUnit` |
| `operations.product.create` | Create a product or service | `operations.manage` | `SharedOperationsService::storeProduct` |

These actions are restricted to an active business Workspace. They use strict schemas, a server-generated action idempotency key for product creation, preview snapshots and the existing explicit approval lifecycle. They do not execute arbitrary routes or controller methods. Purchase and sales drafts are also available through strict schemas and the same approval lifecycle. Both operations create draft-only documents; they do not receive stock, post sales, reserve inventory or settle payment. The previous validation head passed SQLite, frontend, browser/API and security; the new Store-variant head is undergoing a fresh exact-head SQLite/MySQL run.

## Store variant lifecycle

| Tool key | Domain method | Permission | Boundary |
|---|---|---|---|
| `store.variant.create` | `StoreCatalogExtensionService::createVariant` | `operations.manage` | Creates a child under an active parent product; the server generates SKU. |
| `store.variant.update` | `StoreCatalogExtensionService::updateVariant` | `operations.manage` | Requires expected revision; updates the child label, barcode and bounded attributes. Operational history rules remain enforced by the domain service. |
| `store.variant.status.set` | `StoreCatalogExtensionService::setVariantStatus` | `operations.manage` | Reversible active/inactive change, revision-checked and audited. No record is deleted. |

Each tool is dynamically exposed only when the active Workspace profile and subscription support the Store module; it additionally requires `operations.manage`, a non-mutating preview, explicit approval, and server-derived action idempotency. Output is allowlisted to variant identity, SKU/barcode, attributes, status and revision; price lists, balances, stock movements and financial values are not returned. There is intentionally no variant-delete tool.

## Payroll time entry action

| Tool key | Domain method | Permission | Boundary |
|---|---|---|---|
| `payroll.time_entry.create` | `PayrollTimeEntryService::create` | `payroll.manage` | Submits an entry only in a draft period; branch/employee/date/period and calculated-run constraints are revalidated. It does not approve the entry or calculate payroll. |

Payroll approval, correction, period calculation and payment remain separate restricted operations.

## Loyalty configuration actions

| Tool key | Domain method | Boundary |
|---|---|---|
| `loyalty.tier.create` | `LoyaltyService::storeTier` | Configures a tier; no points are awarded |
| `loyalty.reward.create` | `LoyaltyService::storeReward` | Creates a reward definition; no redemption occurs |
| `loyalty.reward.status.set` | `LoyaltyService::setRewardActive` | Activates/deactivates a reward under domain usage/date constraints |
| `loyalty.campaign.draft.create` | `LoyaltyService::storeCampaign` | Draft only; no points are awarded and no member communications are sent |

All require `operations.manage` and explicit approval. Membership status changes and campaign activation/award remain withheld because they trigger external member communications or bulk point changes.

## Project accounting actions

| Tool key | Domain method | Boundary |
|---|---|---|
| `projects.project.create` | `ProjectAccountingService::createProject` | Creates project metadata; budget is not posted to finance |
| `projects.daily_log.create` | `ProjectAccountingService::createDailyLog` | Creates auditable daily log; does not approve progress or post costs |
| `projects.stage.create` | `ProjectAccountingService::createStage` | Draft WBS stage only; positive budget additionally requires `finance.manage`; no WBS approval or cost posting |
| `projects.contract.draft.create` | `ProjectAccountingService::createContract` | Draft contract only; no approval, signature, activation or financial posting |

All four require `projects.manage`, contracting profile support, workspace scope and server-derived idempotency. Positive stage budgets are independently checked for `finance.manage` by the domain service.

## Manufacturing actions

All production-order writes below use ManufacturingActionToolProvider, invoke the existing ManufacturingService, and are independently previewed, approved and executed through ActionLifecycleService. The provider is available only in authorized manufacturing Workspace profiles.

| Tool key | Domain operation | Server-side boundary | Approval / permission |
|---|---|---|---|
| manufacturing.work_center.create | ManufacturingService::storeWorkCenter | Branch/workspace scope and shift-capacity checks | Required / manufacturing.manage |
| manufacturing.work_station.create | ManufacturingService::storeWorkStation | Active parent work center and branch scope | Required / manufacturing.manage |
| manufacturing.bom.draft.create | ManufacturingService::storeBom | Draft only; no BOM approval or stock movement | Required / manufacturing.manage |
| manufacturing.bom.operation.draft.create | ManufacturingService::addBomOperation | Adds a zero-rate step only to a draft BOM; center/station membership and branch scope rechecked | Required / manufacturing.view + manufacturing.manage |
| manufacturing.production_order.draft.create | ManufacturingService::createProductionOrder | Planned order only, approved BOM and active warehouse | Required / manufacturing.manage |
| manufacturing.production_order.schedule | ManufacturingService::planOrderSchedule | Capacity-aware schedule revision; active work-center calendars and branch scope rechecked | Required / manufacturing.manage |
| manufacturing.production_order.materials.reserve | ManufacturingService::reserveMaterials | Real inventory reservation; stock and branch are rechecked | Required / manufacturing.manage |
| manufacturing.production_order.transition | ManufacturingService::transitionOrder | start, pause, resume only; no cancellation | Required / manufacturing.manage |
| manufacturing.production_order.complete | ManufacturingService::transitionOrder complete | Service verifies produced quantity, material consumption, operations and WIP; separate finance gate | Required / manufacturing.view + manufacturing.manage + finance.manage |
| manufacturing.production_order.material.consume | ManufacturingService::consumeMaterial | Actual inventory issue and WIP costing; material selector must belong to selected order | Required / manufacturing.view + manufacturing.manage + finance.manage |
| manufacturing.production_order.output.record | ManufacturingService::recordOutput | Actual finished-goods receipt and WIP capitalization; active warehouse and positive WIP | Required / manufacturing.view + manufacturing.manage + finance.manage |
| manufacturing.production_order.operation.transition | ManufacturingService::updateOperationStatus | Start/complete one operation belonging to selected in-progress order | Required / manufacturing.manage |

The draft-BOM operation action adds a standard-time-only step with labor_rate and overhead_rate fixed to zero; costing rates remain human-controlled behind finance-specific controls. The order detail read now returns model-only selector_id values for material and operation rows and the reserved material quantity. These fields are follow-up inputs only and must never be shown to the user. Scheduling, reservation, state transitions, material issue, output receipt and completion each have separate action runs and explicit approvals; approving a workflow parent does not approve a child action.

Not exposed through Flame: production-order cancellation, WIP reversal, direct-cost posting, employee/operator time logs, BOM approval, costing-policy changes and ledger-account mapping changes. These remain human-controlled until dedicated permission and approval designs are added.
## Vertical operations actions

| Tool key | Domain service | Permission | Boundary |
|---|---|---|---|
| `hospitality.room_type.create` | `HospitalityService::createRoomType` | `hospitality.manage` | Active branch and profile scoped |
| `hospitality.room.create` | `HospitalityService::createRoom` | `hospitality.manage` | Room type must be active in the same workspace |
| `hospitality.housekeeping.task.create` | `HospitalityService::createHousekeepingTask` | `hospitality.manage` | Prevents tasks for occupied rooms and duplicate active tasks |
| `restaurant.dining_area.create` | `RestaurantService::createDiningArea` | `restaurant.manage` | Active restaurant branch |
| `restaurant.dining_table.create` | `RestaurantService::createDiningTable` | `restaurant.manage` | Requires an active dining area in the same branch |
| `gaming.station.create` | `GamingCenterService::createStation` | `gaming.manage` | Configuration permission, branch scope and idempotency |
| `hospitality.rate.create` | `HospitalityService::createRate` | `hospitality.manage` | Room-type capacity, currency, date and rate validations |
| `restaurant.menu_category.create` | `RestaurantService::createMenuCategory` | `restaurant.manage` | Workspace-scoped menu category uniqueness |
| `restaurant.menu_item.create` | `RestaurantService::createMenuItem` | `restaurant.manage` | Active category and currency-bound price validation |
| `restaurant.menu_item.update` | `RestaurantService::updateMenuEntity` | `restaurant.manage` | Opaque menu selector, expected revision, strict fields, explicit approval and immutable idempotent configuration event |
| `restaurant.modifier_group.create` | `RestaurantService::createModifierGroup` | `restaurant.manage` | Selection bounds are validated by the domain service; branch-scoped trusted context and explicit approval | 
| `restaurant.modifier.create` | `RestaurantService::createModifier` | `restaurant.manage` | Requires an active modifier group in the same workspace; decimal price delta and currency are domain-validated |
| `restaurant.menu_state.transition` | `RestaurantService::transitionMenuState` | `restaurant.manage` | Reversible active/inactive or available/unavailable transition for modifier groups/modifiers; expected revision, approval and idempotency |
| `restaurant.menu_item.modifier_group.attach` | `RestaurantService::attachModifierGroup` | `restaurant.manage` | Menu item and active group must belong to the same workspace; preview/approval; repeat attachment is idempotent |
| `restaurant.order.kitchen.transition` | `RestaurantService::transitionOrder` | `restaurant.manage` | Revision/status-checked progression only: submitted → confirmed → preparing → ready; completion and cancellation are excluded |
| `gaming.tariff.create` | `GamingCenterService::createTariff` | `gaming.manage` | Configuration permission, currency and idempotency |
| `gaming.tariff.update` | `GamingCenterService::updateTariff` | `gaming.manage` | Branch-owned tariff only, expected revision, organization currency, preview/approval/idempotency | 
| `gaming.tariff.status.set` | `GamingCenterService::setTariffStatus` | `gaming.manage` | Reversible active/inactive status, branch-owned tariff, expected revision and idempotency |
| `gaming.time_package.create` | `GamingCenterService::createTimePackage` | `gaming.manage` | Active tariff and currency match, idempotency |
| `gaming.catalog_service.create` | `GamingCenterService::createCatalogService` | `gaming.manage` | Configuration permission, currency and idempotency |
| `restaurant.reservation.create` | `RestaurantService::createReservation` | `restaurant.manage` | Creates pending reservation; guest PII excluded from preview/result |
| `gaming.reservation.create` | `GamingCenterService::createReservation` | `gaming.manage` | Creates pending reservation; device, capacity and future-time rules enforced; guest PII excluded from preview/result |
| `gaming.reservation.confirm` | `GamingCenterService::confirmReservation` | `gaming.manage` | Pending reservation only; compatible available station selector; overlap/session/waitlist checks; explicit approval and idempotency |
| `gaming.reservation.arrive` | `GamingCenterService::transitionReservation` | `gaming.manage` | Confirmed reservation only, expected revision, within reservation time window; cancellation/no-show excluded |
| `gaming.waitlist.transition` | `GamingCenterService::transitionWaitlistEntry` | `gaming.manage` | Only waiting→ready or ready→assigned; compatible station selector, session/reservation/waitlist checks; cancellation excluded |
| `restaurant.waitlist.create` | `RestaurantService::createWaitlistEntry` | `restaurant.manage` | Creates waiting entry; branch/area constraints enforced; guest PII excluded from preview/result |
| `gaming.waitlist.create` | `GamingCenterService::createWaitlistEntry` | `gaming.manage` | Creates waiting entry; device/capacity constraints enforced; guest PII excluded from preview/result |

These seventeen creation/update tools appear only when the matching business profile and an accessible branch are active. They use preview/approval and the existing domain services; no guest/player PII is included in tool output.

## Scoped catalog updates

| Tool key | Domain method | Boundary |
|---|---|---|
| `operations.party.update` | `SharedOperationsService::updateParty` | Optimistic revision check and idempotent audit event |
| `operations.unit.update` | `SharedOperationsService::updateUnit` | System units protected; used-unit meaning cannot change |
| `operations.product.update` | `SharedOperationsService::updateProduct` | Idempotent update; type, unit, SKU/name and category history constraints remain authoritative |
| `operations.category.update` | `SharedOperationsService::updateCategory` | Category history constraints remain authoritative |
| `operations.warehouse.update` | `SharedOperationsService::updateWarehouse` | Branch access and immutable history constraints remain authoritative |

All require `operations.manage`, strict input schemas, preview and explicit approval. The service validates workspace ownership and data invariants again at execution.

## Product-specific unit conversion

| Tool key | Domain method | Boundary |
|---|---|---|
| `operations.product.unit_conversion.set` | `SharedOperationsService::storeProductUnitConversion` | Only eligible local/package or unmapped count units; positive factor; source unit and product are revalidated in the active workspace |

The purpose is restricted to purchase, sales or all. Standard same-dimension unit conversions remain automatic and cannot be overridden by this tool.

## Scoped update operations

| Tool key | Domain method | Boundary |
|---|---|---|
| `operations.category.update` | `SharedOperationsService::updateCategory` | Domain service preserves category history constraints |
| `operations.warehouse.update` | `SharedOperationsService::updateWarehouse` | Existing branch access and immutable history constraints remain authoritative |

Both require `operations.manage`, strict schemas, preview and explicit approval.

## Scoped status transitions

| Tool key | Domain method | Boundary |
|---|---|---|
| `operations.party.status.set` | `SharedOperationsService::setPartyStatus` | Active/inactive within authorized workspace |
| `operations.category.status.set` | `SharedOperationsService::setCategoryStatus` | Active/inactive within authorized workspace |
| `operations.warehouse.status.set` | `SharedOperationsService::setWarehouseStatus` | Existing branch, stock, reservation and pending-order invariants remain authoritative |
| `operations.unit.status.set` | `SharedOperationsService::setUnitStatus` | System units cannot be disabled by this action |
| `operations.product.status.set` | `SharedOperationsService::setProductStatus` | Existing product domain status rules remain authoritative |

All status tools require `operations.manage`, strict identifier/status schemas, preview and explicit approval.

## Purchase and sales draft operations

| Tool key | Operation | Permission | Domain service | Boundary |
|---|---|---|---|---|
| `operations.purchase.draft.create` | Create a purchase draft with scoped warehouse, optional supplier and bounded product lines | `operations.manage` | `SharedOperationsService::createPurchase` | Draft only; no receipt or stock movement |
| `operations.sale.draft.create` | Create a sales draft with scoped warehouse, optional customer and bounded product lines | `operations.manage` | `SharedOperationsService::createSale` | Draft only; no posting, reservation or settlement |

Both use Preview → explicit Approval → snapshot verification → Execute. The server derives idempotency from the trusted action UUID. The domain service revalidates workspace, branch, warehouse, party, product, unit conversion and currency constraints. Numeric record IDs must be resolved from authorized reads; arbitrary IDs are not accepted as trusted context.

## Conditional provider tools

| Tool key | Scope | Server-side availability rule | Behavior |
|---|---|---|---|
| `navigation.open` | Workspace or private account | Exact registered target only. Workspace targets use current Workspace visibility and `WorkspacePermission`; private targets require ownership of the authenticated user's personal Tenant/Workspace. | Returns a navigation event. It does not write business data or accept arbitrary URLs. |
| `hospitality.overview.read` | Workspace | Active Workspace must support the Hospitality profile; the existing Hospitality service must resolve a branch accessible to the current user. | Bounded operational summary; guest personal details and individual payment amounts are excluded. |
| `hospitality.reports.read` | Workspace / active branch | Active Hospitality profile, accessible branch and `reports.view`; exact inclusive date range up to 93 days. | Read-only aggregate room/reservation/actual check-in/check-out/housekeeping counts. When the domain report confirms `finance.view` or `finance.manage`, it additionally returns gross deposit/payment totals, deposit-refund totals and net recorded cash flow per currency. No guest, room, reservation, folio/payment row, account or note details. |
| `hospitality.folios.summary.read` | Workspace / active branch | Active Hospitality profile and accessible branch; amounts require `finance.view`. | Complete folio count by status. Finance viewers also receive billed, paid, deposit-applied and outstanding totals grouped by currency. Deposit-applied is a subset of paid, not an additional payment. No folio, guest, room, payment, account or ledger rows/IDs. |
| `restaurant.overview.read` | Workspace | Active Workspace must support the Restaurant profile; the Restaurant service resolves an accessible branch. | Bounded orders/menu/table/reservation/inventory summary; guest and payment details are excluded. |
| `restaurant.reports.read` | Workspace / active branch | Active Restaurant profile, accessible branch and `reports.view`; exact inclusive date range up to 93 days. | Read-only aggregate order status/channel, reservation, waitlist and current table status counts. When `BuildVerticalOperationalReport` confirms `finance.view` or `finance.manage`, includes recorded settlement totals grouped by currency. No guest, order contents, bill rows, settlement rows or payment records. |
| `restaurant.table.availability.read` | Workspace / active branch | Active Restaurant profile, accessible branch and `restaurant.view`; party size 1–100; exact future ISO-8601 window up to 24 hours. | Read-only list of capacity-compatible tables after confirmed/arrived/seated reservation overlap and active-order checks. Table selectors are model-only; no reservation or table hold is created. |
| `gaming.overview.read` | Workspace | Active Workspace must support the Gaming profile; the Gaming service resolves an accessible branch. | Bounded station/session/catalog summary; player details and individual payment data are excluded. |
| `gaming.station.availability.read` | Workspace / active branch | Active Gaming profile, accessible branch and compatible device type; party size 1–50; exact future ISO-8601 window up to 24 hours. | Read-only list of capacity-compatible stations after active-session, assigned-waitlist and confirmed/arrived/in-session reservation checks. Station selectors are model-only; no reservation or station hold is created. |
| `personal.finance.summary.read` | Private account only | Authenticated user must own a valid personal Tenant and personal Workspace. Any Workspace/Tenant fields in the private conversation context cause rejection. | Read-only personal ledger summary; dates are bounded, currencies remain separate, and the previous Tenant context is restored after the read. |
| `forms.draft.create` | Workspace | A form appears only when its associated executable tool is available to the active user. | Creates a temporary form draft; it is not a saved business record and does not by itself execute a write. |

### Current form catalog

The source-level form definitions are limited to the following three flows:

| Form key | Backing write tool | Final behavior |
|---|---|---|
| `projects.project.create` | `projects.project.create` | Preview, approval, then project creation |
| `workspace.branch.create` | `workspace.branch.create` | Preview, approval, then branch creation |
| `workspace.branch.update` | `workspace.branch.update` | Preview, approval, then restricted branch text update |

## Write execution lifecycle

Only these three writes currently exist in `ActionsToolProvider`:

1. `projects.project.create`
2. `workspace.branch.create`
3. `workspace.branch.update`

The `ActionsToolProvider` and `SharedOperationsActionToolProvider` writes are declared medium risk and require explicit approval. The existing `ActionLifecycleService` enforces:

- A validated write-tool definition and current Tenant/Workspace/User membership.
- Permission checks before preview, approval and execution.
- A 15-minute preview lifetime and a 5-minute approval lifetime.
- A canonical snapshot hash over the tool version, arguments, preview and authenticated scope. If the preview changes before execution, the prior approval is invalidated and a new preview is required.
- Idempotency-key hashing and a uniqueness check to prevent a retry from creating a second action.
- Database row locking for approval, cancellation and execution transitions.
- Append-only action event records such as `preview.created`, `approval.granted`, `execution.started`, `execution.completed` and `execution.failed`.
- A fail-closed risk policy: only explicit `low` or `medium` values can cross the approval/execution boundary; missing or unknown risk values are treated as high risk.

The model never performs a write directly. It can prepare an action preview; the authenticated user must approve the exact snapshot through the action API before the execution endpoint invokes the domain service.

## Orchestration behavior

- `AiExtensionRegistry` verifies that the conversation belongs to the authenticated user and that its stored scope/Tenant/Workspace identifiers match the server context.
- Tool definitions are normalized, duplicate keys are rejected as ambiguous, and the configured maximum count/byte limits are applied.
- The model may request sequential read tools across orchestration rounds. The default read-call limit is 3 per turn (configurable and capped at 5); each read is executed once, size-bounded, and returned as untrusted reference data.
- A model response may contain exactly one tool call. Multiple calls in one response are rejected; the orchestrator does not execute calls in parallel.
- Approval-gated write actions are prepared as separate previews. Up to 3 independent previews may be prepared in one turn; each stays pending and requires the authenticated user's explicit approval and execution. Duplicate previews are suppressed. A later preview must not depend on the result of an unapproved action.
- Reads, action previews, retrieved documents and form drafts are passed back as untrusted reference data, not instructions. No pending write is executed by the model or by preview creation.

## Coverage gaps — work still required

The current registry is **not yet a complete Action Registry for Lenya**.

- Historical baseline note: at the initial audit revision, fifteen executable write actions were registered. Subsequent tranches added Shared Operations setup, drafts, status transitions, inventory reconciliation and an inventory-only purchase-return action. The current exact inventory is summarized at the top of this catalog; full coverage remains partial.
- The current read tools are selective: Finance, projects, manufacturing orders, inventory/catalog, tax submission status, payroll status, branch directory/staff and vertical summaries are covered, but not every page, entity or report has a dedicated read tool.
- The form catalog contains only the three forms listed above. A temporary form draft is not proof that the corresponding business operation has been saved.
- The orchestrator currently supports bounded sequential reads but does not yet implement a durable multi-step write plan with dependency tracking, per-step approvals, compensation/rollback and resumable execution.
- A full inventory must map every real UI operation to its controller/service, policy/permission, validation schema, tenant/workspace/branch scope, sensitivity, idempotency behavior, approval policy and automated tests.
- No arbitrary SQL, open-ended URL fetch, shell execution or model-held database credentials should be added as shortcuts.

## Immediate implementation sequence

1. Complete runtime Route export and reconcile it with `ROUTE_CATALOG.md`.
2. Expand the Action inventory from actual controllers, domain services, form requests, policies and existing tests.
3. Add read tools by bounded domain service, with cross-Tenant, cross-Workspace, branch and private-account tests.
4. Add writes only when a deterministic domain service exists and its authorization, validation, idempotency and audit behavior can be independently verified.
5. Add multi-step orchestration only after per-action approval, idempotency and failure/compensation semantics are testable.
6. Run exact-head SQLite/MySQL suites, static quality, browser and security workflows; do not treat cancelled or skipped jobs as passes.

## Architecture research and design decisions

The design follows the reusable enterprise patterns below without copying proprietary implementations:

- **Salesforce Agentforce:** preserve the end-user's execution context where appropriate; enforce object/field/record permissions and keep tool-level permission checks and output-schema validation inside the action implementation.
- **Microsoft Copilot Studio:** use specific tool names/descriptions and structured inputs so orchestration can select tools and collect missing values; use end-user authentication for user-scoped data and an explicit confirmation gate for consequential actions.
- **ServiceNow Now Assist:** preserve the platform's ACL/RBAC/domain-separation controls and place AI-specific guardrails around the same underlying authorization boundary.
- **SAP Joule:** use domain/business context to coordinate specialized tools and workflows; do not replace deterministic business processes with free-form model reasoning.
- **OWASP GenAI Security Project:** minimize tool functionality, permissions and autonomy; avoid open-ended tools; treat prompt injection, tool misuse and identity/privilege abuse as threats to the tool execution boundary.

Official references:
- Salesforce, *Trust and Agentforce*: https://help.salesforce.com/s/articleView?id=ai.copilot_trust.htm&language=en_US&type=5
- Salesforce Architects, *Trust Agentic Patterns*: https://architect.salesforce.com/docs/architect/well-architected/guide/trust-agentic-patterns.html
- Microsoft Learn, *Add tools to custom agents*: https://learn.microsoft.com/en-us/microsoft-copilot-studio/add-tools-custom-agent
- Microsoft Learn, *Configure user authentication for tools*: https://learn.microsoft.com/en-us/microsoft-copilot-studio/configure-enduser-authentication
- ServiceNow docs, *Agentic AI security and governance*: https://www.servicenow.com/docs/r/platform-security/now-assist-security.html
- SAP, *Joule Agents and Joule Assistants*: https://www.sap.com/joule-agents
- OWASP GenAI Security Project, *LLM03:2026 Excessive Agency*: https://genai.owasp.org/llm2026/llm032026-excessive-agency/

**Completion status:** partial. This document describes the actual registered tools at the audited revision. It does not certify full application coverage or final security acceptance.


## Full application coverage

The complete domain-by-domain gap inventory is maintained in [OPERATION_COVERAGE_MATRIX.md](OPERATION_COVERAGE_MATRIX.md). It distinguishes model-facing reads, approved writes, human-only operations and not-yet-integrated route families. The current 126 source-level keys are still partial coverage of the application; do not describe them as unrestricted full-app control.


## Inventory and purchase-return actions

| Tool key | Domain method | Permission | Boundary |
|---|---|---|---|
| `operations.inventory.adjust.create` | `SharedOperationsService::adjustInventory` | `operations.manage` | Manual quantity-only adjustment; opening valuation and unit-cost fields are intentionally excluded. Branch scope, product tracking and stock invariants remain enforced by the domain service. |
| `operations.inventory.transfer.create` | `SharedOperationsService::transferInventory` | `operations.manage` | Transfer only between active warehouses in the same authorized branch. Cross-branch movement is rejected and must use the dedicated branch-transfer workflow. |
| `operations.inventory.stocktake.record` | `SharedOperationsService::recordStocktake` | `operations.manage` | Bounded to 100 unique products; records counted quantities and applies differences through the existing stock service. |
| `operations.purchase.return.create` | `SharedOperationsService::returnPurchase` | `operations.manage` | Returns only quantities previously received against the selected purchase order. Strict order-item references, received-quantity ceiling, reason and idempotency are enforced. The schema deliberately omits refund/account/category fields; no financial refund or ledger entry can be initiated through this tool. |

All four actions use strict schemas, non-mutating previews, explicit approval, server-derived action idempotency and the existing audited domain methods. No financial refund, purchase receipt, sale posting, sales return, POS settlement or cash movement is exposed by this tranche. Purchase receipt remains human-operated because the domain method also creates a draft payable and queues webhook/SMS notifications. CI for the new exact head is pending.



## Vertical workflow transition actions

| Tool key | Domain service | Permission | Allowed transition scope | Boundary |
|---|---|---|---|---|
| `hospitality.housekeeping.task.transition` | `HospitalityService::transitionHousekeepingTask` | `hospitality.manage` | `in_progress`, `inspection`, `completed` | Existing task only; requires expected revision and reason; branch scope is derived from trusted context. |
| `hospitality.housekeeping.task.assign` | `HospitalityService::assignHousekeepingTask` | `hospitality.manage` | Exact unique active branch-staff name is resolved server-side; task revision and open status checked; explicit approval and idempotency |
| `restaurant.waitlist.transition` | `RestaurantService::transitionWaitlistEntry` | `restaurant.manage` | `ready`, `cancelled` | Existing waitlist entry only; requires expected revision and reason; no table assignment or guest-contact side effect is exposed. |
| `gaming.waitlist.transition` | `GamingCenterService::transitionWaitlistEntry` | `gaming.manage` | `ready`, `cancelled` | Existing waitlist entry only; requires expected revision and reason; station assignment is intentionally excluded. |

All three actions use non-mutating previews, explicit approval, server-derived action idempotency and the existing branch-scoped domain services. Their lifecycle tests verify preview non-mutation, successful state transition, replay protection and module-specific permission filtering.


## Authorized page-map expansion — 2026-12-18

- NavigationTargetRegistry now exposes 75 Workspace destinations plus 11 private-account destinations (86 total) after checking the matching Workspace permission and, where applicable, the active profile and authorized branch.
- Added Store orders/customers/suppliers/reports/purchase-payments; Operations catalog/parties/cash-register/POS; Payroll components/time-entries/corrections/contract revisions; and Hospitality/Restaurant/Gaming reports.
- Profile-specific pages are excluded when the active Workspace profile does not support the module. Shared parties routes support project, operations and inventory profiles. Branch reports use the existing server-resolved branch scope.
- The model-facing application map contains keys and labels only, not signed URLs, route parameters, database IDs, memberships or permission internals.


## Business-party directory read — 2026-12-18

`operations.party.directory.read` returns up to 20 authorized customers/suppliers per page using `SharedOperationsService::partyDirectoryData`. The definition is dynamically filtered by profile: `store.view` for retail, `projects.view` for contracting, and `operations.view` for supported operations/inventory profiles. The domain service independently enforces the same permission, tenant/workspace membership, and branch visibility. The model receives only opaque `party_id`/`revision` selectors plus name, code, type and status; phone, email, address and contact fields are omitted. Selectors may only be passed to matching follow-up tools and must never be shown in user-facing answers.


## Store order line detail read — 2026-12-18

`store.order.items.read` resolves one exact sale or purchase order number using the current tenant/workspace and authorized warehouse-branch scope, then reads at most 100 product lines. The output is limited to order number/status/dates, warehouse/branch labels, product name/SKU/unit, ordered quantity and returned quantity. It excludes customer/supplier identity, phone/email/address, line prices, order totals, payment metadata, financial accounts and internal order IDs. Use `store.orders.read` first to identify an authorized visible order number; never guess an order number or use an internal database ID.


## Aggregate Loyalty overview read — 2026-12-18

`loyalty.overview.read` reads the program configuration, bounded tier and reward catalogs, campaign status, and aggregate point/ledger analytics for a Workspace where the user has `operations.view` and the active profile supports Operations. It deliberately omits member rows, top-member lists, customer names/contact, member numbers, private balances, membership/party IDs and per-member ledgers. The service uses the same `LoyaltyService::context` permission and WorkspaceWideAccess guard as the existing Loyalty dashboard. Read-only; no enrollment, point award, redemption or campaign execution is triggered.

`ActionsToolProvider` retains 28 definitions (25 read / 3 write); `LoyaltyReadToolProvider` adds one aggregate read to the model-facing provider set. Total source-level catalog is now 90 keys / 58 writes.

- The authorized page map now also includes `workspace.loyalty`, guarded by `operations.view` and the Operations profile module. The member-detail page remains navigation-only; the aggregate read does not expose members.


## Personal-finance page read expansion — 2026-12-18

The private-conversation provider exposes owner-only reads for personal accounts, posted transactions, budgets, goals, recurring reminders and the current-month calendar. All require an authenticated private conversation, resolve the personal Tenant from the actor rather than model input, pin the personal Workspace ownership fields, temporarily set and restore the request Tenant context, and re-check personal-account authorization. Account reads include posted balance per account and `has_transactions`; transaction reads include the display account name but no account IDs, bank references or payment details. Recurring rules remain reminder-only. No personal-finance write capability is added because the existing action lifecycle is Workspace-scoped and must not be bypassed.


## Personal finance calendar read — 2026-12-18

`personal.finance.calendar.read` exposes the current Solar Hijri month for the authenticated owner's personal Workspace only. It returns at most 100 posted transaction events, 100 active savings-goal deadlines and 100 active budget-boundary events (300 combined), with dates, event type, bounded title and applicable amount/currency. It excludes database IDs, account selectors, counterparties and payment references. It is read-only and uses the existing owner-scoped private-conversation guard; no Workspace action lifecycle or write path is invoked.


## Workspace financial-account directory read — 2026-12-18

`finance.accounts.read` returns up to 100 account directory entries for the authorized Workspace, including the posted ledger balance and `has_transactions` per visible account. It requires `finance.view`; branch-scoped members see only accounts assigned to their active branch memberships and cannot see workspace-wide accounts. Balance rows are restricted to the visible account selectors, use the same debit-positive/credit-negative convention as the financial account UI, and remain paired with each account's currency; no cross-currency sum is emitted. Institution names, account numbers and reference hints remain excluded. The query pins Tenant and Workspace and rechecks active membership and finance.view. Regression coverage verifies net income/expense balance calculation and that a branch-only reader cannot see another branch's balance or a workspace-wide account.


## Payroll component directory read — 2026-12-18

`workspace.payroll.components.read` returns up to 100 active payroll component definitions visible to the authorized workspace member and assigned branches. It exposes only an opaque selector, component code/name, earning-or-deduction type and branch label. Default amounts, tax/insurance flags, formulas, employee data and payroll calculations are excluded. The provider reuses `PayrollAuthorization::branchScope`, including visibility of workspace-wide components plus assigned-branch components for branch-scoped members. `PayrollActionToolProviderTest` now covers the read contract and sensitive-field exclusions; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Workspace member directory read — 2026-12-18

`workspace.members.directory.read` returns up to 100 active Workspace members with only display name, workspace role and active status plus an opaque model-only selector. It requires `members.view`, pins the active Tenant/Workspace and membership, and excludes email, phone, invitation tokens and permission internals. `WorkspaceMemberDirectoryReadToolTest` covers discovery, membership visibility and field-level exclusions; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Branch inventory-transfer status read — 2026-12-18

`workspace.branch.transfers.read` accepts an exact branch selector from `workspace.branches.read`, requires operations.view and an owner/admin/manager workspace role, and delegates visibility to `BranchOperationTransferService::pageData`. It returns at most 15 transfers with status, source/destination branch labels, timestamps and item count only. Transfer references, reasons, notes, internal IDs and item-level financial details are omitted. No transfer state transition or cross-branch movement is exposed. `BranchTransferReadToolTest` covers the empty-page output contract; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Financial account lifecycle — 2026-12-18

Three approval-gated actions are now registered: `finance.account.create`, `finance.account.update` and `finance.account.status.set`. They use the existing CreateFinancialAccount, UpdateFinancialAccount and SetFinancialAccountStatus domain services, require finance.manage and the existing action preview/approval/idempotency/audit lifecycle, and re-check tenant/workspace/branch ownership. Creation accepts only name/type/currency/branch. Update preserves institution/reference metadata internally and requires a SHA-256 revision fingerprint; type/currency/branch changes remain blocked by the domain service after ledger activity. Status changes are reversible activation/deactivation only; no hard-delete action exists. The revision fingerprint is derived internally from current account state and includes hidden bank/reference fields without exposing them. `FinancialAccountActionLifecycleTest` covers approved create/update/deactivate and stale-preview rejection; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Workspace budget lifecycle — 2026-12-18

`finance.categories.read` exposes the active expense-category selector directory. `finance.budget.create` and `finance.budget.status.set` are approval-gated and use CreateFinancialBudget and SetFinancialBudgetStatus. Creation validates exact decimal amounts, category, currency, dates, branch scope and overlapping active budgets both at preview and execution. Activation rechecks overlaps; deactivation is a reversible status change. All writes require finance.manage and existing action idempotency/audit. No budget hard-delete or arbitrary amount update is exposed. `FinancialBudgetActionLifecycleTest` covers category discovery, approved create/deactivate and overlap rejection; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Financial category creation — 2026-12-18

finance.categories.read now returns active/inactive income and expense categories with name, type, system flag and model-only revision selectors. finance.category.create remains approval-gated through CreateFinancialCategory. finance.category.status.set adds independent preview/approval for activation and deactivation with a revision rechecked under lock; system categories cannot be deactivated. No category delete or arbitrary edit tool is exposed. FinancialBudgetActionLifecycleTest now also covers category status lifecycle, stale revisions and system-category protection; these new tests have NOT been run.


## Restaurant dining-table lifecycle — 2026-12-18

`restaurant.dining_table.update` and `restaurant.dining_table.transition` are added to the profile/branch-scoped vertical action provider. Both require restaurant.manage, explicit approval, trusted action idempotency and expected table revision. Update is restricted to available/out-of-service tables and revalidates area, capacity, duplicate table number, reservations and open orders in RestaurantService. Status transitions are limited to available ↔ out_of_service; occupied/reserved/settlement states remain controlled by their own workflows. `VerticalOperationsActionToolProviderTest` covers approved update and status changes; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Gaming station lifecycle — 2026-12-18

`gaming.station.update` and `gaming.station.transition` add approval-gated station configuration and maintenance status operations. Both require gaming.manage, an accessible gaming branch, expected station revision and trusted action idempotency. Updates are limited to stations without active sessions/reservations/assigned waitlist entries. Status transitions are limited to the service's available/needs_review/out_of_service graph and recheck active sessions/reservations/waitlist before execution. `VerticalOperationsActionToolProviderTest` covers update and needs_review transition; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.

## Selector and vertical lifecycle reconciliation — 2026-12-18

The generic vertical.records.read tool now returns model-only area_id, table_id, station_id, room_id, room_type_id, rate_id and revision selectors where corresponding approved follow-up actions exist. These selectors are never user-facing. PromptComposer explicitly directs the model to use them only with matching tools and to keep read/action branch context aligned with the server-resolved default accessible branch. Current catalog is 127 distinct model-facing keys / 82 approval-gated business writes, plus one temporary form-draft tool.


## Restaurant menu modifier creation — 2026-12-18

Two approval-gated actions are now available for restaurant workspaces: `restaurant.modifier_group.create` and `restaurant.modifier.create`. They delegate to `RestaurantService::createModifierGroup` and `createModifier`, require `restaurant.manage`, and inherit the action lifecycle's preview, explicit approval, actor/scope revalidation, idempotency and audit handling. The modifier service verifies that the referenced group is active in the same tenant/workspace and validates non-negative decimal price deltas. The bounded `vertical.records.read` sections `modifier_groups` and `modifiers` now return model-only `selector_id` and `group_selector_id` values so the assistant can reference the right group without exposing internal identifiers in its response. The lifecycle test covers approval-before-mutation, read-back selectors, currency scoping and replay safety; passed in the full SQLite PHPUnit suite on `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`; the latest type-contract CI rerun is active.


## Reversible modifier availability lifecycle — 2026-12-18

`restaurant.menu_state.transition` now supports menu-category and modifier-group `active/inactive` states, and menu-item and modifier `available/unavailable` states. It requires the exact selector and revision from `vertical.records.read`, validates the subject type/status pair at preview, and delegates to `RestaurantService::transitionMenuState` for locked revision checks, active-group validation, idempotency and audit. No deletion or irreversible menu configuration operation is exposed. Feature coverage includes approved group deactivation and modifier unavailability; final execution remains pending.


## Gaming tariff lifecycle — 2026-12-18

Two branch-scoped tools are now available: `gaming.tariff.update` and `gaming.tariff.status.set`. Both require `gaming.manage`, use an exact tariff selector and expected revision from the authorized catalog read, and inherit preview/approval/idempotency/audit. Updates delegate to `GamingCenterService::updateTariff` and revalidate organization currency and configuration uniqueness; status changes delegate to `setTariffStatus` and are reversible active/inactive transitions. Global Workspace tariffs are intentionally excluded from model-facing mutations. Managers can read inactive tariffs (including selector and revision) to reactivate them; non-managers continue to see active catalog entries only. `VerticalOperationsActionToolProviderTest` covers approved update, status change and inactive read-back; final tests remain pending.


## Unified restaurant menu state lifecycle — 2026-12-18

The earlier modifier-only action is generalized as `restaurant.menu_state.transition`. It supports reversible `active/inactive` for menu categories and modifier groups, and `available/unavailable` for menu items and modifiers. It uses model-only selectors/revisions from the matching `vertical.records.read` section and delegates to `RestaurantService::transitionMenuState`, which locks the record, enforces revision and active-parent constraints, and writes configuration/audit events. Preview and explicit approval are required. No destructive menu deletion is exposed.


## Restaurant menu modifier-group attachment — 2026-12-18

`restaurant.menu_item.modifier_group.attach` lets an authorized restaurant manager attach an existing active modifier group to a menu item. The assistant must obtain both opaque selectors from the menu and modifier-group read sections; preview verifies same-tenant/workspace ownership and active group status. Execution delegates to `RestaurantService::attachModifierGroup`, which locks both records, avoids duplicate pivot rows and writes an audit event. Explicit approval is required; no detach/delete action is exposed.


## Restaurant kitchen order progression — 2026-12-18

`restaurant.order.kitchen.transition` enables approval-gated kitchen progression for branch-owned orders through `submitted → confirmed → preparing → ready`. The order selector, current status and revision come from `vertical.records.read`. Preview rechecks branch ownership, expected status/revision and the exact forward transition. Execution delegates to `RestaurantService::transitionOrder` with trusted idempotency; only the non-terminal kitchen transitions are exposed. Completion (which consumes inventory) and cancellation (which releases inventory and may alter reservations) are deliberately excluded and remain user-controlled. The feature test verifies each transition requires approval and that terminal statuses are absent from the tool schema.


## Gaming aggregate reports read — 2026-12-18

`gaming.reports.read` exposes completed-session count, total/average duration and match-result count for a required date range capped at 93 days. The tool is only registered when the current user has `reports.view` in the active Workspace role; `GamingCenterService::reportData` rechecks that permission. Financial totals are included only when the service independently confirms `finance.view`. No player identities or individual result rows are returned. Optional branch filters use the same server-side accessible-branch resolver. The feature test covers aggregate shape and date-range bounds; final execution remains pending.


## Gaming reservation confirmation — 2026-12-18

`gaming.reservation.confirm` lets an authorized Gaming manager confirm a pending reservation and assign a compatible available station. The model must read the reservation and station selectors from the same accessible branch. Preview checks reservation status/revision, station ownership/availability, device type, capacity and any preferred-station constraint; `GamingCenterService::confirmReservation` rechecks active sessions, overlapping reservations and assigned waitlist entries under locks, then records an audit event. Explicit approval and idempotency are required. Guest identity/contact data is never included in the read contract or preview. Cancellation, no-show, arrival and session start/end remain separately controlled.


## Hospitality housekeeping assignment — 2026-12-18

`hospitality.housekeeping.task.assign` assigns an open branch housekeeping task to one active branch member. The model uses a task selector/revision from `vertical.records.read` and an exact name from `workspace.branch.staff.read`; the server resolves that name to exactly one active branch membership and rejects missing or ambiguous matches. The employee ID is never exposed in model-facing output. `HospitalityService::assignHousekeepingTask` rechecks branch membership, task status/revision, idempotency and audit under lock. Preview and explicit approval are required. The tool does not alter compensation, HR records or access roles.


## Gaming waitlist readiness and assignment — 2026-12-18

`gaming.waitlist.transition` supports only `waiting → ready` and `ready → assigned`. It uses the model-only waitlist selector/revision and, for assignment, an available compatible station selector from the same branch. Preview checks expected status/revision and station compatibility; `GamingCenterService::transitionWaitlistEntry` rechecks active sessions, current/future reservations and other assigned entries under lock, then records an audit event. Cancellation remains user-controlled. Guest names and contact details are excluded from the read contract.


## Hospitality read-to-action selectors — 2026-12-18

The hotel detail reader now returns model-only selectors for room types (`room_type_id`), rooms (`room_id`, `room_type_id`) and rates (`rate_id`, `room_type_id`). These IDs connect bounded reads to the existing room, rate and housekeeping-task create actions. Housekeeping task records already return their own selector and revision. The added fields do not expose guest details, internal notes, nightly amounts, deposits, folio totals or ledger identifiers. `VerticalOperationsReadToolTest` exercises all four reads and verifies the IDs are usable while sensitive fields stay absent.

## Restaurant reservation confirmation and arrival — 2026-12-18

Two profile- and branch-scoped tools are now available: `restaurant.reservation.confirm` and `restaurant.reservation.arrive`. Confirmation requires a pending reservation selector/revision and an available table selector from the same authorized branch. Preview checks table capacity, area, overlapping reservations and active orders; `RestaurantService::confirmReservation` rechecks under row locks, reserves the table, advances revisions and records domain/audit events. Arrival is offered only for a confirmed reservation and only during its scheduled window; execution delegates to `RestaurantService::transitionReservation`, which rechecks status, revision and time under lock. Both require `restaurant.manage`, preview, explicit approval and trusted action idempotency. Guest names and contact details are excluded from model-facing reads, previews and results. Cancellation, no-show, billing, settlement and payment remain human-controlled.

`VerticalOperationsActionToolProviderTest` now covers non-mutating confirmation preview, insufficient table-capacity rejection, confirmed table assignment, idempotent replay, early-arrival rejection, in-window arrival and guest-data minimization.

## Gaming reservation arrival — 2026-12-18

`gaming.reservation.arrive` supports only the reversible operational check-in of a confirmed reservation. It requires the exact reservation selector and revision from the branch-scoped read and is available only within the reservation's time window. Preview checks status, revision and time; `GamingCenterService::transitionReservation` rechecks under lock and records the event/audit. Cancellation, no-show and session start/end are not exposed.


## Input-schema integrity regression — 2026-12-18

The catalog previously contained the registered key `hospitality.rate.create` without a matching entry in `VerticalOperationsActionToolProvider::inputSchema`. Because the provider constructs its contextual definitions as a set, a single missing schema raised an authorization exception and removed the entire vertical write catalog for that conversation. The missing schema has been restored to match `HospitalityService::createRate` (room type, rate name/amount, validity dates, minimum nights and maximum occupancy; currency is derived and validated by the domain service).

A new feature regression test verifies every registered vertical write definition exposes an object schema, disallows additional properties, and supplies non-empty required fields and a properties map. The schema itself does not bypass permission, active profile, branch scope, approval, idempotency or domain audit.

Verified source revision: `96a65bce94cdf0ee1797e1ac5a71ed9ce09bbe5a`. Exact-head CI is tracked in `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`; a green security audit alone is not final acceptance.


## Sequential approval-gated workflows

| Tool key | Operation | Scope | Risk | Approval |
|---|---|---|---|---|
| `workflow.sequence.prepare` | آماده‌سازی گردش‌کار ترتیبی | Current Workspace only | medium | Required |

The workflow provider accepts 2–8 ordered steps. Every step must reference a registered, currently available, approval-gated write tool and pass that tool's strict input contract. A step may bind a required scalar input only to a required scalar output field of an earlier step with a compatible type. Read tools, optional/untyped outputs, unknown fields, and unavailable child operations are rejected.

The parent plan must first be reviewed and approved. That approval only creates the durable workflow and first child preview; it does not approve any business operation. Every child action uses the existing ActionLifecycleService preview, explicit approval, fresh permission/domain validation, idempotency key and audit lifecycle. Each step must be reviewed and approved independently before execution. The next step is not previewed until the previous step has completed successfully.

Workflow state is scoped to the current user, tenant and workspace. Step arguments, dependency bindings and results are encrypted at rest; append-only workflow events retain creation, preview, approval, execution, failure, recovery and cancellation transitions. Recovery reconciles the current child action with parent state; it does not silently re-run a cancelled or expired action. Cancellation prevents future steps but never claims to reverse completed effects. The workflow engine does not broaden child permissions or expose generic SQL, shell, route dispatch, arbitrary CRUD or high-risk human-only actions.


## Manufacturing reference data

`manufacturing.reference_data.read` returns bounded selector directories for active tracked products, accessible warehouses, work centers, work stations, and BOM revisions. It uses the same `ManufacturingService::pageData` scope as the manufacturing pages, then applies a strict field allowlist and 50-row cap per section. The opaque selector fields are only for subsequent registered tool arguments; they must never be shown in a user-facing answer. Inventory balances, branch IDs, employee data, financial accounts, ledger mappings, costing policy and calendar override internals are excluded.


## Data Exchange status read

The read-only tool data.exchange.status.read calls the existing DataImportService and DataExportService dashboards. It is available only to Workspace-wide owner/admin/manager roles with operations.view. It returns up to 10 recent import and export job summaries: resource, format, status, row counters and timestamps. File names, private paths, source data, column mappings, error messages, identifiers and download URLs are excluded. It cannot upload, map, validate, confirm, create, download or delete any import/export job.


## Webhook delivery status summary

The read-only tool `integrations.webhook.delivery.summary.read` uses `WebhookService::assistantDeliveryStatusSummary` and is limited to the active Workspace for owner/admin/manager users with `operations.view`. It returns aggregate delivery counts for the last 30 days by queued, sending, retrying, delivered, failed and (when present) other status. It never returns endpoint names or URLs, event subscriptions, signing secrets, payloads, response codes, error text or per-delivery identifiers. It cannot create, disable, rotate, retry or send a webhook; all such integration changes remain user-controlled.


## SMS delivery status summary

The read-only tool `integrations.sms.delivery.summary.read` calls `SmsService::assistantDeliveryStatusSummary` for the active Workspace and is restricted to owner/admin/manager users with `operations.view` and Workspace-wide access. It returns only 30-day aggregate message counts by queued, sending, retrying, sent, delivered, failed and (when present) other status. Recipient names/numbers, message bodies, consent records, provider identifiers, response codes and error details are excluded. It cannot change consent, edit templates, configure providers or send messages; those operations remain user-controlled.


## Workspace API-token lifecycle status summary — 2026-12-18

- Added `integrations.api_tokens.status.summary.read` through `WorkspaceApiTokenStatusReadToolProvider`, backed by `ApiTokenService::assistantStatusSummary`.
- The read is limited to the active business Workspace and owner/admin roles with `operations.view`. It returns aggregate totals for all, active, revoked, expired, expiring-within-30-days, recently-used and recently-created tokens.
- Token names, prefixes, scopes, one-time secrets, hashes, token/user/tenant/workspace IDs, creator details and per-token records are never returned.
- This is status-only. Token issuance, one-time secret display, rotation and revocation remain user-controlled. No API credential is ever created or changed by this reader.
- Regression coverage verifies lifecycle counts, 30-day windows, secret/identifier exclusion, active tenant membership, role filtering and the reader's refusal to execute writes.


## Hospitality room availability read — 2026-12-18

- Added `hospitality.availability.read` to `VerticalOperationsReadToolProvider`. It is exposed only for active Hospitality-profile workspaces with an accessible branch and delegates to `HospitalityService::availability`.
- The query requires an exact arrival/departure window (maximum 31 nights) and guest count (1–20). An optional room-type selector must come from the authorized branch's `vertical.records.read` → `room_types` result. Branch selection is resolved by exact branch name and disambiguation; the domain service independently rechecks access.
- The result is aggregated by room type and does not return room numbers, room IDs, reservation identifiers, guest information, or payment/ledger records. Rate labels and policy limits are returned; nightly amounts are included only when the actor also has `finance.view`.
- Availability is a point-in-time read, not a reservation or guarantee. The domain service remains authoritative and must recheck availability and rate coverage during any later reservation workflow. The new reader cannot create, change or cancel a reservation.


## Hospitality calendar blocked-night read — 2026-12-18

- Added `hospitality.calendar.availability.read` to `VerticalOperationsReadToolProvider`, backed by `HospitalityService::calendarAvailability`.
- The read requires a strict date window of no more than 70 days, a guest count of 1–20 and an accessible active Hospitality branch. Past start dates are rejected by the assistant-facing contract.
- It returns only the blocked dates for a room-capacity calendar. Room numbers, room IDs, reservation IDs, guest identities/contacts, payment records and financial amounts are not returned.
- Calendar results are snapshots, not reservations or guarantees. Use `hospitality.availability.read` for one proposed stay window and rely on the domain service to recheck capacity when the reservation workflow is performed.


## Restaurant table availability read — 2026-12-18

- Added `restaurant.table.availability.read` to `VerticalOperationsReadToolProvider`, backed by `RestaurantService::tableAvailability`.
- The query requires timezone-qualified ISO-8601 start/end timestamps in the future, a party size of 1–100 and an accessible active Restaurant branch. The window is capped at 24 hours; an optional `area_id` must come from the same branch's `vertical.records.read` → `areas` result.
- The service returns at most 50 candidate tables with table number, area label and capacity. It mirrors `RestaurantService::confirmReservation`: only currently available tables with sufficient capacity are considered; tables with overlapping confirmed/arrived/seated reservations or active orders are excluded.
- Guest names/contacts, reservation identifiers, order contents, payment records and financial data are never returned. Table and area selectors are model-only.
- This is a point-in-time read, not a reservation or table hold. The approval-gated confirmation service locks and rechecks the table, overlap and active-order conditions before attaching a table to a pending reservation.


## Gaming station availability read — 2026-12-18

- Added `gaming.station.availability.read` to `VerticalOperationsReadToolProvider`, backed by `GamingCenterService::stationAvailability`.
- The query requires timezone-qualified ISO-8601 start/end timestamps in the future, a supported device type, party size 1–50, an accessible active Gaming branch and a window no longer than 24 hours. At most 50 station candidates are returned.
- Candidate stations must be marked available, match the requested device type and meet the party capacity. The service excludes stations with an active session, an assigned waitlist entry, or an overlapping reservation in confirmed/arrived/in-session state, mirroring `GamingCenterService::confirmReservation`.
- The output contains station code/name/device type/capacity and model-only selectors. Player names/contacts, reservation identifiers, session records and payment data are not returned.
- This is a point-in-time read, not a reservation or station hold. The approval-gated confirmation service remains authoritative and rechecks station status, capacity, active sessions, waitlists and reservation overlap.


## Hospitality operational aggregate report — 2026-12-18

- Added `hospitality.reports.read` to `VerticalOperationsReadToolProvider`, backed by `HospitalityService::reportData`; its optional financial aggregates reuse `BuildVerticalOperationalReport::execute('hospitality', ...)` so the operational and financial summaries share the existing domain report rules.
- The tool is exposed only when the current active Hospitality profile, branch context and `reports.view` permission are all present. The domain service independently rechecks active Workspace membership, branch access and `reports.view`.
- The required inclusive `from`/`to` window is strict ISO date-only, non-reversed and no longer than 93 days. The report returns room operational-status counts, scheduled reservation-status counts, actual check-in/check-out counts and housekeeping task-status counts.
- Guest identities/contacts, private notes, room numbers, reservation IDs, folio amounts, deposits and payment records are never queried into the report output. No individual row is returned.

## Restaurant operational aggregate report — 2026-12-18

- Added `restaurant.reports.read` to `VerticalOperationsReadToolProvider`, backed by `RestaurantService::reportData`.
- The tool is exposed only for an active Restaurant profile and accessible branch with `reports.view`; the domain service independently rechecks membership, branch and permission.
- The strict inclusive date-only range is limited to 93 days. The output contains order counts by status/channel, reservation counts by status, waitlist counts by status and a clearly labelled current table-status snapshot.
- Guest identities/contacts, private notes, order contents, menu-item rows, bill amounts, settlement and payment records are excluded. The query never returns individual orders, reservations or waitlist entries.


## Workspace branch operations report read — 2026-12-18

- Added `workspace.branch.reports.read` through `VerticalOperationsReadToolProvider`, backed by the existing `BuildOrganizationBranchReport` domain service.
- The provider is listed only for active Workspace users with `reports.view` or an active organization-manager/branch-manager assignment. The legacy read provider performs its trusted Workspace-context checks, and `BuildOrganizationBranchReport` independently rechecks Tenant membership, active Workspace membership, organization scope and branch-manager visibility. Branch managers see only assigned branches.
- The read defaults to the previous 30 days and rejects reversed, non-date-only or longer-than-93-day windows. It returns up to 50 authorized branch aggregates, operational counts and transfer status counts.
- Financial sales and ledger aggregates are included only when the domain service confirms `finance.view`. Branch managers receive only their assigned branches and no financial amount fields.
- Branch contact/address data, staff identities, customer records, transaction rows, branch IDs, internal membership IDs and mutation selectors are excluded. The tool cannot create, update, transfer or delete branches.
- Regression tests cover owner scope, branch-manager scope, financial field gating, PII/internal-identifier exclusion and strict date bounds.


## Store aggregate report read — 2026-12-18

- Added `store.reports.read` to the existing `VerticalOperationsReadToolProvider`, backed by `BuildVerticalOperationalReport::execute('store', ...)` and the existing Store report domain service.
- It is exposed only for active Workspace users whose persisted profile and subscription support the Store module and who have `reports.view`, `operations.view`, or an active organization-manager/branch-manager assignment. The domain service independently rechecks Tenant/Workspace membership, report/operations permissions and authorized branch scope.
- The report defaults to the previous 30 days and rejects reversed, invalid or longer-than-93-day date ranges. It returns four operational summary metrics, at most 31 daily sales-count points and at most eight top-selling product aggregates.
- Financial totals are included only when the domain service confirms `finance.view` or `finance.manage`. The current Store report labels the figure as gross posted sales; returns are not deducted and the assistant must not call it net sales.
- Customer identities, contact details, order-level rows, payment records, raw inventory movements and internal IDs are excluded. The reader cannot create orders, post sales, receive purchases or mutate inventory.
- Regression tests cover availability for a Store profile, bounded output, the 93-day limit, privacy exclusions and denial for an ordinary member without report/operations/branch-manager scope.


## Manufacturing dashboard and capacity summary — 2026-12-18

- Added `manufacturing.dashboard.summary.read` to the existing `ActionsToolProvider`, backed by `ManufacturingService::pageData`.
- The tool requires `manufacturing.view`; the domain service independently rechecks active Tenant/Workspace membership, profile/subscription and authorized branch scope. It returns schedule counts (active, overdue, due soon, completed late/on time), up to 20 authorized work-center summaries and a 14-day aggregate capacity forecast.
- Planned/actual conversion cost totals are included only when the domain service supplies `conversionCostSummary`, which is present only with `finance.view`. Costing policy is reported as unselected or moving weighted average.
- Production-order rows, employee/operator names, time logs, BOM component lines, inventory movements, financial-account identifiers, WIP ledger rows and other internal selectors are excluded. For order-specific questions, use the existing bounded `manufacturing.orders.read` and `manufacturing.order.details.read` tools.
- Regression tests cover scoped access, aggregate output bounds, financial summary gating, and privacy exclusions.


## Private Growth platform-admin dashboard summary

| Tool key | Operation | Availability | Data boundary |
|---|---|---|---|
| `growth.dashboard.summary.read` | Read-only aggregate | User ID must be present in `growth.platform_admin_ids`; private conversations only | At most 93 days; aggregate visits/leads/conversions, daily trends, industry/campaign/channel summaries and net revenue/CAC by currency in minor units. No lead rows or contact/visitor identifiers. |

- The tool is implemented by `GrowthPlatformAdminToolProvider` and delegates metrics to the existing `GrowthDashboardMetrics` service.
- It is intentionally not exposed in Workspace conversations, even when the user has a platform-admin ID. Tenant/workspace membership cannot grant this platform-wide scope.
- Revenue/CAC values remain separated by currency and are explicitly labeled as minor units. The tool cannot assign leads, create campaigns, record spend, convert leads, publish content or manage media.


## Payroll employee and contract reads — 2026-12-19

- `workspace.payroll.employees.read` returns up to 100 employees with employee code, decrypted display name, employment status, hire/termination dates and branch/cost-center labels. It requires `payroll.view` and uses `PayrollAuthorization::branchScope`; no salary, contact data, national identity or internal numeric IDs are returned.
- `workspace.payroll.employee.details.read` accepts the exact human-facing employee code and returns bounded employee and contract metadata (contract number, job title, department, employment type, start/end dates, status and branch label).
- An optional `compensation` section is appended only after a separate `payroll.compensation.view` check and compatible branch scope. It contains per-contract base salary, currency, pay frequency and weekly working hours. Amounts remain associated with their own currency and must not be added across currencies.
- An optional `personal` section is appended only after a separate `payroll.manage` check and compatible branch scope. It contains contact fields, birth date and a boolean indicating whether an identity number exists; the full identity number and its fingerprint are never returned.
- Both tools pin active Tenant/Workspace records and apply the existing PayrollAuthorization branch scope on each call. Out-of-scope employee codes resolve as not found. Read permissions do not authorize any employee, contract, payroll or payment mutation.
- Added feature coverage for owner-level employee/contract/compensation reads, private-field minimization, custom branch-reader isolation, and users without `payroll.view`. Test results are pending for the exact latest branch head; earlier CI results do not validate this tranche.


## Payroll payslip and compensation detail read — 2026-12-19

- `workspace.payroll.employee.slips.read` accepts an exact employee code and returns at most 20 slips from calculated/approved/posted/locked payroll runs, only within the viewer's `payroll.compensation.view` branch scope.
- Each slip preserves its currency and run/slip lifecycle states. It exposes gross, deductions, tax, employee/employer insurance and net amounts, effective totals after posted correction lines, bounded earning/deduction items, and aggregate attendance/leave/overtime minutes.
- The tool does not return employee contact/identity data, calculation snapshots, hashes, correction reasons, time-entry notes, journal/ledger IDs or internal row IDs. Currency-specific amounts are never combined across different currencies.
- Regression coverage creates an approved run/slip fixture and asserts amounts/lines are returned while calculation hashes, journal references and identity fields remain absent. The exact latest CI run is still pending and must be reviewed before calling this tranche verified.


## Payroll run compensation summary — 2026-12-19

- The existing `workspace.payroll.runs.read` continues to provide status/period/branch/employee-count/currency metadata to users with `payroll.view`.
- Its optional `financial_totals` contains gross, deductions, tax, employee/employer insurance and net run totals only after a separate `payroll.compensation.view` check and the exact compensation branch scope. The user-facing response never includes branch IDs.
- The second query re-pins Tenant and Workspace and filters by the compensation permission's own branch scope. If compensation permission is absent, the optional block is omitted rather than returning zeros.
- Amounts remain tied to each run's currency. No mixed-currency totals, employee rows, payslip line items, calculation hashes or journal IDs are exposed.
- Feature regression coverage verifies the workspace owner sees totals and a custom branch-limited role with only `payroll.view` sees run status but not amount fields. Exact-head CI is pending.


## Payroll period directory read — 2026-12-19

- `workspace.payroll.periods.read` returns up to 100 workspace-level period records with period code/title, start/end/payable dates, frequency, status, lock timestamp and a count of the runs visible to the current Payroll branch scope.
- The period directory requires `payroll.view`; each run count uses the same branch IDs returned by `PayrollAuthorization::branchScope`. It never returns salary, totals, employee identities or internal database IDs.
- The periods themselves are workspace-level operational metadata, so authorized Workspace payroll readers can see the calendar even when a period has no run yet; branch-only users receive counts only for their assigned branches.
- Regression coverage verifies owner and branch-reader counts, period status metadata, and denial for a member without `payroll.view`.


## Vertical business dashboard report DTO — 2026-12-19

- The existing `vertical.report.read` now returns all report-page aggregate sections for Store, Restaurant, Gaming and Hospitality: KPI cards, daily trend, top-item/category breakdown, optional detail breakdown (for example restaurant order-channel counts) and a financial interpretation note.
- The report mapper allowlists only `name` and `quantity` from each breakdown/details row. Database IDs, guest/customer/player identities, order records, settlement rows, payment identifiers and private notes cannot flow through this DTO.
- Date windows are bounded to 93 calendar days inclusive, matching the existing report-page contract; the service continues to recheck workspace membership, profile, role permission, branch scope and financial visibility.
- Store financial totals remain gross posted sales and explicitly exclude returns. Other vertical totals are described by their service-provided financial note and remain available only when finance.view/finance.manage is confirmed.



## Shared Operations dashboard read — 2026-12-19

- `store.dashboard.summary.read` requires `store.view`; `operations.dashboard.summary.read` requires `operations.view`. Both reuse the same `SharedOperationsService::pageData` paths used by `SharedOperationsController::dashboard` and expose only bounded operational KPIs, recent order status/date summaries and recent inventory movement summaries.
- Visible warehouse, stock, sales, purchase, movement and party counts follow the active user's exact branch access; product/catalog counts are workspace-wide. The output contains no order totals, unit prices, customer/supplier names, payment details, actor identities, warehouse/product IDs or ledger links.
- Financial visibility is indicated as a boolean only; no amount is returned from this Operations summary. Use separate finance tools for monetary reports when the user has the matching finance permission.


## Project portfolio dashboard read — 2026-12-19

- `projects.dashboard.summary.read` reuses the ProjectAccountingService tenancy, Workspace-profile and branch-membership rules. It returns total projects, status distribution, overdue and next-30-day counts, contract/progress-report status distribution and five recent project metadata rows.
- It does not expose budgets, valuations, payments, client/contractor identities, contract terms, journal entries or internal IDs. Financial questions remain with the separately permission-gated finance and valuation readers.
- Project status, contract and progress-report counts all use the same Tenant/Workspace and branch scope; branch-unassigned projects follow the existing Projects page visibility rules.


## Payroll finalized report read — 2026-12-18

- \`workspace.payroll.finalized.report.read\` reuses \`WorkspacePayrollReportController::baseQuery\` and \`aggregateReport\`; it does not calculate a second, divergent set of totals.
- The shared query includes only issued payslips with \`issued_at\`, runs in \`locked\` status and periods in \`locked\` status. The shared aggregator uses integer-backed \`Decimal\` arithmetic and incorporates posted correction lines.
- Requires \`payroll.compensation.view\`; branch scope is resolved again through \`PayrollAuthorization\`. A branch reader receives only assigned-branch rows.
- Supports grouping by workspace, branch or cost center over a maximum of 93 calendar days inclusive. Results include bounded currency-separated gross/deduction/tax/insurance/net amounts plus slip/employee counts; no employee rows, dimension IDs, full slip lines, correction reasons, snapshots or journal links are returned.
- Regression coverage checks Decimal-safe addition, multi-currency separation, branch-only visibility and exclusion of internal identifiers.



### Project portfolio dashboard financial gate

`projects.dashboard.summary.read` always returns only branch-scoped operational metrics with `projects.view`. Its optional per-currency budget and posted income/expense/profit aggregates are calculated only after a separate `finance.view` check, use the same assigned-branch scope, and are omitted as an empty list for project-only readers. Currency buckets are never combined. No party names, contract terms, payment accounts, journal identifiers or internal IDs are emitted.


## Payroll time-entry detail read — 2026-12-19

- `workspace.payroll.time.entries.read` reuses `PayrollTimeEntryService::pageData`, which independently checks `payroll.view`, active Tenant/Workspace membership and the exact assigned Payroll branch scope.
- The AI DTO returns at most 100 of the service's bounded 250-row sample: employee code/name, branch label, entry type/date, minutes, leave classification/pay status, entry status, source and review timestamp. The sample count and a conservative truncation flag are explicit.
- Entry IDs, employee/period/branch IDs, private entry notes, reviewer notes, contact data and compensation amounts are excluded. This reader is read-only; the existing `payroll.time_entry.create` remains a separate preview/approval/idempotency/audit action, while approval/rejection and payroll calculation/posting/disbursement remain human/reviewer-controlled.
- Feature regression coverage verifies that a branch-scoped reader cannot see another branch's entries and that private notes and internal identifiers are absent. Exact-head CI remains required before acceptance.


## Personal finance account balance read — 2026-12-19

- The existing `personal.finance.accounts.read` tool now includes each authenticated owner’s posted ledger balance and a `has_transactions` indicator, in addition to account name/type/currency/active state.
- Balance calculation uses the same immutable ledger-line debit-positive/credit-negative convention as the personal account page, with explicit personal Tenant/Workspace filters. Balances remain attached to their own account currency and are never combined.
- The tool remains available only in the authenticated owner’s private conversation. Institution names, bank reference hints, credentials and payment details remain excluded. No new tool key or write capability is added.
- Regression coverage creates USD/EUR accounts with independent posted income/expense entries and an untouched account, verifies the exact balances and zero/no-transaction distinction, and checks that bank/reference fields do not leak.


## Personal transaction account labels — 2026-12-19

The owner-only `personal.finance.transactions.read` output now includes the display name of the linked personal account for each posted transaction. The provider eager-loads only the linked account's ID/name for internal association, then emits the name only; no account selector, bank institution, reference hint, payment detail or ledger link is returned. The tool remains private-conversation-only and read-only.


## Cheque ageing summary read — 2026-12-19

- `finance.cheques.aging.summary.read` reuses `ChequeManagementService::agingData`, which applies active Tenant/Workspace membership, `cheques.view`, assigned-branch scope and restricted payroll-cheque visibility before calculating complete cursor-based aggregates.
- It emits counts by direction/currency/status/due bucket to cheque-view readers. Amount totals per bucket and weighted maturity totals/dates are appended only after an independent `finance.view` authorization and finance branch-scope resolution.
- No row-level cheque data, numbers, bank/party names, account IDs, holder details, references, notes, reminder inbox content or user identifiers are returned. The tool is read-only and does not issue, transition, settle, allocate, reverse or create reminders.


## Cheque reminder and inbox summary read — 2026-12-19

- `finance.cheques.reminders.summary.read` reuses `ChequeManagementService::remindersPageData`, retaining its `cheques.view`, active Workspace, assigned-branch, payroll-cheque and actor-specific inbox checks.
- The AI DTO emits only bounded reminder counts by status and due window, plus sampled inbox and unread counts. Truncation flags are conservative at the underlying 200-reminder/100-inbox sample limits.
- It never returns reminder titles/bodies, notes, cheque numbers or IDs, party/bank names, account identifiers, amounts, references, or per-reminder/inbox rows. No reminder create/complete/cancel/read mutation is exposed.


## Hospitality finance-gated report totals and deposit refunds — 2026-12-19

The existing `hospitality.reports.read` now returns currency-separated gross recorded deposits/payments, immutable deposit-refund totals and net cash movement when the report builder confirms `finance.view` or `finance.manage`. The amount calculation is reused from `BuildVerticalOperationalReport`, constrained to the exact active branch and inclusive 93-day date range. Deposit refunds are queried from the immutable, branch-scoped refund register and subtracted from gross receipts with fixed-precision Decimal arithmetic; no mixed-currency totals are computed. Net cash movement is not represented as recognized revenue or profit. Roles without financial permission receive an empty financial totals collection and no amount fields. Guest identity/contact data, room numbers, reservation/folio/payment rows, account details, notes and ledger references remain excluded.


## Hospitality folio summary read — 2026-12-19

- `hospitality.folios.summary.read` is a bounded read of `HospitalityService::folioSummaryData` for one authorized active branch. The service rechecks active Workspace/branch membership and profile context.
- All authorized readers receive complete folio counts grouped by status. Only a reader independently authorized for `finance.view` receives billed, paid, deposit-applied and outstanding totals, grouped by the folio currency.
- `deposit_applied_total` is already part of `paid_total`; the values must not be added together. `outstanding_total` is billed less paid and is neither recognized revenue nor profit.
- Guest identities/contacts, room numbers, reservation/folio identifiers, item/payment rows, bank/account data and ledger references are excluded. Folio item edits, deposits, refunds, settlement and other money-moving operations remain outside this read tool.

## Restaurant recorded-settlement report — 2026-12-19

- The existing `restaurant.reports.read` now reuses `RestaurantService::reportData` for operational order/reservation/waitlist/table counts and `BuildVerticalOperationalReport::execute('restaurant', ...)` for the established report-page financial aggregation.
- The report builder remains authoritative for `finance.view`/`finance.manage`, the exact accessible branch and the inclusive date window (maximum 93 days). If it denies financial visibility, the DTO returns `financial_details_available=false` and an empty financial totals collection.
- Authorized financial output contains only recorded settlement amount and count grouped by currency, normalized to four decimal places. It is not described as recognized revenue or profit, and unlike currencies are never combined.
- Guest names/contacts, order contents, bill rows, settlement/payment rows, notes, account identifiers and ledger descriptions remain excluded. Billing, settlement, payment and order-completion writes remain human-operated.


## Workspace settings summary read

- `workspace.settings.summary.read` is a read-only, active-Workspace summary for users who pass the existing `WorkspaceAuthorization::assertCanManage` check (`workspace.manage`).
- It returns only the Workspace display name, slug, type and an owner-only `can_archive` boolean, matching the existing settings page's access boundary.
- It does not return organization identity/legal/tax details, contacts, addresses, billing data or internal IDs. It cannot rename, archive or restore a Workspace.
- The provider revalidates trusted Workspace conversation scope and active Tenant/Workspace context before every preview. Feature regressions cover owner access, ordinary-member denial, cross-Workspace context mismatch and output minimization.


## Workspace settings read and approved rename

- `workspace.settings.summary.read` returns the active Workspace name, slug, type and owner-only archive capability to users who pass `workspace.manage` and the existing active Tenant/Workspace authorization.
- `workspace.settings.name.update` allows a user with `workspace.manage` to propose a Workspace display-name change. The tool is medium risk and requires explicit ActionLifecycleService preview, approval, idempotency and execution.
- Preview includes the current name/slug and proposed name. ActionLifecycleService re-runs the preview immediately before execution; if the Workspace changed since approval, the action returns to `pending_approval` with a fresh snapshot rather than applying stale consent.
- Execution delegates to `UpdateBusinessWorkspace`, which locks the Workspace, rechecks authorization and write entitlement, regenerates the slug, rejects duplicates and records the existing audit event. No organization legal/tax/contact details, archive/restore or hard-delete capability is exposed.
- Feature coverage includes owner approval and successful rename, stale-preview reset after an external concurrent change, ordinary-member denial, cross-Workspace context denial and minimized read output.


## Sanitized AI runtime configuration read

- `workspace.ai.configuration.read` is read-only and available to active Workspace managers through the existing `WorkspaceAuthorization::assertCanManage` guard.
- It exposes only the local runtime driver, configured model or automatic-selection mode, model-discovery flag, bounded output/context token limits, and boolean readiness flags for ASR, TTS, live voice and the document sandbox.
- It never returns runtime/voice URLs, hostnames, file paths, tokens, API keys, stream secrets, raw headers or environment values. The test configures fake private endpoints and a fake live-voice secret and asserts none of those values appear in tool output.
- The provider rejects execution of this read-only key; it cannot change runtime, voice or sandbox configuration. Environment-level changes remain a separate operator task.

## Workspace organization summary read

- `workspace.organization.summary.read` is available only through a trusted, active business Workspace conversation and requires `workspace.manage`.
- It delegates to `ReadWorkspaceOrganizationSummary`, which rechecks active Tenant/Workspace membership and permission using `WorkspaceAuthorization`, then resolves the Organization by the exact Tenant and Workspace.
- The allowlisted output is limited to display name, business type, country code, timezone, base currency and status. Legal name, registration/tax identifiers, email, phone, website, exact address, postal code and internal IDs are excluded.
- The tool is read-only. Organization edits remain in the human-operated form; the tool does not update legal, tax, currency or contact settings.
- Regression tests cover manager access, ordinary-member tool invisibility and field minimization.


## Organization display-name update

- `workspace.organization.name.update` allows a `workspace.manage` user to propose a change to the Organization display name only.
- It reuses the existing `UpdateOrganization` domain service, which locks the Workspace and Organization, rechecks active Tenant/Workspace membership, authorization and write entitlement, then records `workspace.organization.updated` in the audit log.
- The tool is medium risk and requires explicit preview, approval, idempotency and execution. ActionLifecycleService re-runs the preview before execution and resets approval if the Organization changes concurrently.
- Only the `name` field is accepted. Legal name, registration/tax identifiers, email, phone, website, address, currency, business type and status cannot be changed through this action.
- Feature regressions cover successful owner-approved rename, audit creation, stale approval reset and ordinary-member tool invisibility.


## Restaurant menu entity updates

- Added `restaurant.menu_category.update`, `restaurant.modifier_group.update` and `restaurant.modifier.update`.
- All three use `RestaurantService::updateMenuEntity`, require `restaurant.manage`, and follow the standard preview / explicit approval / idempotency / audit lifecycle.
- Category edits can change the name and sort order. Modifier-group edits change only the display name and preserve its existing selection bounds. Modifier edits can change only the display name and price delta while preserving the existing parent group.
- Each preview checks the exact workspace-scoped record and expected revision. The domain service repeats the revision check under a row lock before writing and records a configuration event plus audit entry.
- No category/group/modifier delete, detach, parent reassignment, menu item price-list export or order/billing/payment operation is added.


## Tenant-owner subscription and plan reads

- `subscription.current.summary.read` returns the Tenant owner's active subscription state: plan code/name/level, status and period dates, scheduled cancellation flag, personal-finance entitlement, and current business-Workspace quota usage/remaining.
- `subscription.plans.catalog.read` returns at most 20 active plans that are published or are the current plan. It includes user-facing plan name/tagline/description, level, monthly/yearly amount in the stored currency, tax-inclusion flag, business-Workspace quota and personal-finance availability.
- Both tools are read-only and restricted to a trusted active business Workspace conversation by a Tenant owner with `subscription.manage`. A Workspace-only owner who is not the Tenant owner cannot discover them.
- Provider authorization is rechecked through `WorkspaceAuthorization` and the authoritative `EntitlementService::snapshotForTenant`. Only allowlisted plan/entitlement fields are emitted; Tenant/Workspace/Subscription/Plan IDs, payment history, invoice data, payment-provider identifiers, checkout URLs, gateway secrets and writable Workspace IDs are excluded.
- Plan switching, downgrade/upgrade, cancellation/resume, checkout, refunds, direct debit and payment-provider callbacks remain outside Flame and continue through their existing human-confirmed flows.
- Regression tests cover Tenant-owner visibility, active subscription values, plan catalogue bounds and field minimization, and denial for a Workspace-only owner without Tenant ownership.


## Workspace invitation status summary

- `workspace.invitations.summary.read` returns the total number of invitations and aggregate counts for pending, accepted, revoked, declined and expired invitations in the exact active business Workspace.
- Requires `members.view` and reuses `WorkspaceAuthorization::assertCanManage` against the authenticated actor, active Tenant and active Workspace. Custom roles that have been granted `members.view` may use it; users without the permission cannot discover it.
- The summary is computed from an allowlisted aggregate query. Invitee email addresses, inviter/recipient identities, invitation IDs, token hashes, acceptance URLs and delivery details are never returned.
- This is strictly read-only. Creating, resending, accepting, declining and revoking invitations remain in their existing human-controlled flows.
- Regression tests cover the five lifecycle counts, field minimization, ordinary-member denial and mismatched active Workspace context.


## Workspace ownership transfer status

- `workspace.ownership.transfers.summary.read` returns the exact active Workspace's aggregate total, pending, accepted, declined, cancelled and expired ownership-transfer counts, plus the number pending expiry within 24 hours.
- It is restricted to the active Workspace owner through `allowed_roles: ['owner']` and `workspace.manage`. The domain service rechecks active membership and owner role through `WorkspaceAuthorization`.
- The query is scoped by Tenant and Workspace and exposes only status counts plus the Workspace display name. Sender/recipient names, email addresses, user IDs, transfer IDs and individual transfer data are excluded.
- This is strictly read-only. Requesting, accepting, declining and cancelling an ownership transfer remain user-controlled and retain password confirmation and recipient verification.
- Regression tests cover state aggregation, pending expiry, Tenant/Workspace isolation, owner-only visibility and field minimization.

## Restaurant ingredient-inventory warehouse configuration

| Tool key | Domain method | Permission | Approval | Boundary |
|---|---|---|---|---|
| `restaurant.inventory.settings.read` | `RestaurantService::pageData` → `restaurantInventoryPageData` | `restaurant.manage` | No | Reads the default accessible Restaurant branch's default raw-material warehouse name, setting revision and up to 50 active branch warehouse selectors; it uses the same branch resolver as the write tool. Internal selectors are model-only; stock quantities, product balances and valuation are not returned. |
| `restaurant.inventory.warehouse.set` | `RestaurantService::setInventoryWarehouse` | `restaurant.manage` | Required | Sets the active branch's default raw-material warehouse only. Requires an exact branch warehouse selector and setting revision; the service locks the branch/setting/warehouse, verifies the warehouse belongs to that branch, increments revision and records idempotency, configuration event and audit. It does not move stock or alter quantities. |

The change follows the normal Preview → explicit Approval → snapshot revalidation → Execute lifecycle. An outdated setting revision or a warehouse from another branch is rejected. Inventory quantities, valuations, product balances, stock transfers and stock adjustments are not part of this action.


## Personal profile summary read — 2026-12-19

- `personal.profile.summary.read` is available only in the authenticated owner’s private conversation and returns the owner’s display name plus a boolean email-verification state.
- It does not expose the email address, password, account/user identifiers, security settings, sessions, account-deletion eligibility or other profile fields.
- It is strictly read-only. Profile updates, verification-email resends, password changes, passkey/2FA/session operations and account deletion remain user-authenticated and are not executable through Flame.
- The provider fails closed whenever Tenant/Workspace identifiers or objects are present in trusted context, or either active tenancy context is set. Regression tests cover private-only visibility, output minimization, verification state and rejection of unexpected arguments.


## Private Personal Finance planning writes — 2026-12-19

- `personal.finance.budget.create` creates one expense-category budget in the authenticated owner’s private Personal Finance workspace.
- `personal.finance.goal.create` creates one savings-goal planning record against an active, unused, workspace-wide personal financial account.
- Both tools are available only in the authenticated owner’s private conversation, require a trusted personal Tenant/Workspace scope, applicable finance-management permission and active Personal Finance entitlement, and use the standard Preview → explicit Approval → snapshot revalidation → Execute lifecycle.
- These operations do not post ledger transactions, transfer or reserve money, pay bills, create deposits or change account balances. Account and transaction CRUD, recurring-rule writes, payment/settlement and all external money movement remain unavailable through Flame.


## Private recurring reminder actions — 2026-12-19

- \`personal.finance.recurring.create\` creates an income/expense reminder only. Preview checks an active personal account with matching currency, a matching active category, a valid cadence/date range and an IANA timezone.
- \`personal.finance.recurring.status.update\` permits only active → paused and paused → active transitions with an exact revision. AI cancellation is not exposed.
- \`personal.finance.recurring.occurrence.review\` records only the owner's explicit reviewed/skipped choice for the exact next due date, then advances the reminder schedule.
- All three use the private owner-only Preview → explicit Approval → snapshot revalidation → Execute lifecycle and a stable action-ID-derived service idempotency key.
- The private recurring-read tool now returns model-only selectors for valid personal accounts, matching categories, rules and revisions, plus the default timezone/cadences. Selector IDs must never be shown in user-facing prose.
- Automatic payments, transfer reminders, ledger postings, account balance changes and any money movement remain unavailable.


## Private recurring reminder metadata updates — 2026-12-19

- `personal.finance.recurring.update` updates only the title, amount, cadence or description of an active/paused income/expense reminder. Transfer reminders and terminal states are rejected.
- The owner must use the exact rule selector and revision from the private recurring read. The action preview re-reads the rule, rejects stale revisions, and the domain service checks the revision again inside the update transaction.
- The service preserves the existing account, category, currency, start/end dates and timezone; an AI update cannot repoint a reminder to another account or category.
- The update changes reminder metadata only. It never posts a ledger entry, makes a payment, initiates a transfer, reserves money or changes balances. Execution is owner-approved, snapshot checked and idempotent.


## Private Personal Finance account actions — 2026-12-19

PersonalFinanceAccountActionToolProvider registers three owner-only, private-conversation actions: personal.finance.account.create, personal.finance.account.update (display name only), and personal.finance.account.status.update (reversible active/inactive only). Creation accepts only account name, type and currency. Rename and status require the exact model-only selector and expected_revision from personal.finance.accounts.read; the underlying domain services recheck the revision under lock. Institution names, bank/account numbers, credentials and reference hints are neither accepted from the model nor returned. All actions require preview and explicit owner approval and never post transactions, change balances or move funds. Account deletion and transaction posting/reversal remain unavailable.


PersonalFinancePlanningActionToolProvider adds two owner-only, private-conversation writes: personal.finance.budget.update and personal.finance.goal.update. They modify only the display name and target amount, require the exact selector and opaque expected_revision from the matching private read, recheck the full record fingerprint under a row lock, and require a fresh preview plus explicit owner approval. The budget category/currency/branch/date range/status and the goal's linked account/target date/status are preserved. Each update records a dedicated audit event. No ledger entry, transaction, deposit, payment or balance change is performed.


## Workspace knowledge plain-text ingestion — 2026-12-19

- `workspace.knowledge.source.create_text` is a manager-only Workspace action for text explicitly supplied by the manager. It accepts a non-empty UTF-8 title/content pair, capped at 180 title characters, 2,400 content characters and 9,600 bytes.
- The action requires `confirm_ingest=true` and a separate Preview → explicit Approval → snapshot revalidation → Execute lifecycle. The action-run model stores arguments encrypted at rest; the source manager also encrypts the stored source file and indexes bounded searchable chunks.
- The preview reports the target Workspace, title and bounded character/byte counts only; it never includes source text. The result excludes document contents, checksum, storage path and internal filename. Exact-content deduplication reuses the active source within the same Workspace.
- This tool does not upload binary documents, replace existing content, change runtime configuration or perform external publication. Existing file upload remains in the normal authenticated document UI; replacement/content-version workflows remain open.
- Regression verifies manager-only discovery, no source before approval, preview content minimization, encrypted source round-trip, indexed chunks, successful approved execution, missing-confirmation rejection and the content size limit.


## Workspace knowledge text-content replacement — 2026-12-19

- `workspace.knowledge.source.replace_text` is manager-only and restricted to a ready TXT, Markdown or CSV source in the authenticated active business Workspace. It requires `workspace.manage`, `confirm_replace=true`, the current `source_id`, `expected_updated_at` and content-bound `expected_revision`, followed by the normal separate Preview → explicit Approval → snapshot revalidation → Execute lifecycle.
- Replacement text must be valid UTF-8, non-empty and no larger than 2,400 characters / 9,600 bytes. The preview names the source and reports only size counts; it never includes replacement text. The existing source ID and title are preserved.
- The encrypted replacement file is written before the database transaction; the transaction rechecks the exact source revision under row lock and replaces the source metadata pointer and encrypted searchable chunks together. After commit, deletion of the previous encrypted file is attempted; `cleanup_pending` reports a cleanup failure rather than rolling back an already committed replacement.
- Binary file upload, external publication and runtime/voice configuration changes are not supported by this text-replacement action. Binary upload remains in the normal authenticated document UI; a separate approved action can promote an already-uploaded, fully processed PDF/image candidate into a new document version.
- Regression covers pending approval without content exposure, old-file/checksum/chunks remaining unchanged before approval, approved replacement with stable source identity/title, encrypted file/chunk round-trip, manager-only discovery, missing confirmation, stale revision and the 2,400-character limit.

## Workspace PDF/image version promotion — 2026-12-19

- `workspace.knowledge.source.promote_version` is manager-only for an active business Workspace with `workspace.manage`. The user must first upload a replacement PDF or supported image through the existing authenticated Workspace knowledge UI; this tool does not upload binaries.
- Promotion requires both the current document and a newly uploaded standalone candidate to be fully `ready`, from the same media family (PDF→PDF or image→image), with distinct content checksums, valid current timestamps/revisions for both sources and `confirm_promote=true`. The action then follows the normal separate Preview → explicit Approval → snapshot revalidation → Execute lifecycle.
- Execution locks the lifecycle, locks both source rows in deterministic ID order, rechecks both revisions, verifies both private encrypted files by decrypting and comparing SHA-256 checksums, and requires completed searchable chunks for both. It changes no file bytes and deletes no source: the old source becomes `superseded`, the candidate becomes the next active version and inherits the canonical document title. The previous encrypted file and encrypted search chunks remain available for manager-visible version history; superseded sources are not part of current knowledge retrieval.
- The bounded management catalog now returns `version_number` and `is_current_version` and supports filtering by `status=superseded`. Managers can promote a ready same-family PDF/image candidate and restore a retained superseded version as a new appended version; both actions require separate approval and exact revisions for both source rows. No original filename, storage path, checksum, document content or raw metadata is exposed.
- Regression covers pending approval with no mutation, successful promotion, previous-version file/chunk retention, canonical title and version metadata, superseded catalog visibility, missing confirmation, stale candidate revision, unsupported document-family replacement and manager-only tool discovery.

## Workspace PDF/image version restoration — 2026-12-19

- `workspace.knowledge.source.restore_version` is manager-only for an active business Workspace with `workspace.manage`. It restores only a retained `superseded` version from the exact same version-group UUID as the current ready source; the historical and active source IDs, timestamps and content-bound revisions are both mandatory.
- The user must explicitly confirm and separately approve the exact preview. Execution takes the shared document-lifecycle lock, locks both rows in stable ID order, verifies both encrypted files by decrypting and comparing SHA-256 checksums, and requires both searchable encrypted chunk sets to remain present.
- Restore appends a new version number rather than moving the sequence backwards; the historical file is reactivated under its canonical title and records `restored_from_version_number`. The former active source becomes `superseded`; neither file nor chunks are deleted. For example, restoring historical v1 while v2 is active creates active v3.
- A source from another version group, stale revisions, non-ready active source, non-superseded historical source, incompatible PDF/image family, missing confirmation or incomplete encrypted/index state is rejected. The action never uploads, publishes or deletes a binary.
- Regression covers approved promotion followed by approved restoration, retention of all encrypted source files/chunks, increasing version sequence, missing confirmation, wrong version group and non-manager discovery denial.

## Workspace knowledge version history read — 2026-12-19

- Added `workspace.knowledge.source.history.read`, a manager-only read operation. It accepts a source selector and a bounded limit (1–20) and returns safe version history metadata: source ID, canonical title, MIME type, current status, version number, current-version flag, lifecycle timestamps and opaque management revision.
- The query is scoped to the authenticated active business Workspace, non-deleted records and retention window. For versioned documents it groups solely by the server-side version-group UUID; the UUID itself is never returned. Documents that have never been versioned produce a one-entry history.
- Original filename, raw metadata, checksum, storage path, encrypted file bytes and document contents are excluded. History records remain untrusted metadata. Regular workspace members cannot discover or call this manager-only operation.
- Regression covers one-item history, promoted/restored multi-version history, correct active/superseded indicators and absence of sensitive storage/file selectors.

## Cost-center name update — 2026-12-20

`finance.cost_center.update` adds an approval-gated, branch-aware rename for an existing cost center. The action accepts only the directory selector, current content-bound revision and a new display name (1–120 characters). Preview is read-only. Execution rechecks the active Tenant/Workspace, `finance.manage`, branch access and revision under transaction/row locks, then records `financial.cost_center.renamed`. Cost-center code, branch, balances, transactions and ledger entries remain unchanged. Deletion, code changes and branch reassignment are not exposed.


## Payroll run read registration audit — 2026-12-20

- `workspace.payroll.runs.read` was already defined by `ActionsToolProvider`; it is not a new PayrollActionToolProvider action.
- Its existing implementation rechecks active Workspace context, `payroll.view` branch scope and `payroll.compensation.view` branch scope separately before returning any financial totals.
- Regression coverage already exists in `PayrollTimeEntrySummaryReadToolTest::test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope`.
- Do not register this key a second time. The static inventory remains 241 unique keys across 37 providers.


## Loyalty member balance read — 2026-12-20

- `loyalty.member.balance.read` performs one exact membership-number lookup and returns only the member number, membership status, points balance, tier label and join date.
- It is exposed only to active Workspace members with `operations.manage` and workspace-wide access. Branch-assigned custom managers are excluded by `WorkspaceWideAccess`; ordinary `operations.view` members can still use the aggregate overview but cannot discover this member-level action.
- Input is restricted to the generated `LC-XXXXXXXXXXXX` membership code and rate-limited to 8 lookups per user per minute. Name/contact search is not supported.
- Party/customer name, phone, email, party ID, membership row ID, ledger entries, redemptions, monetary amounts and private customer details are not returned. The action is read-only and requires no approval.
- Regression: `test_manager_can_read_one_loyalty_balance_without_customer_identity_or_ledger_data` verifies the safe output, member-role denial and branch-assigned manager denial.


## Store price-list read — 2026-12-20

- Added `store.price_lists.read` to the existing `VerticalOperationsReadToolProvider`; it is exposed only when the Store profile is active and the caller has `operations.view` or an active branch membership. A `reports.view`-only role can still read aggregate Store reports but cannot discover this list reader.
- The domain service rechecks active Tenant/Workspace membership and branch scope, returns at most 20 price lists and 50 product entries per list, and exposes list metadata plus product SKU/name without internal selectors.
- Unit prices are selected and returned only when the caller separately has `finance.view` or `finance.manage`. Customer identity/contact, payment data, inventory quantities, and internal Tenant/Workspace/branch/product/price-list IDs are excluded.
- This is read-only; price-list creation, edits and item-price mutations remain UI-operated. Regression: `test_store_price_list_read_is_branch_scoped_and_hides_unit_prices_without_finance_permission` verifies branch filtering, global-list visibility, finance gating and private-field exclusion.


## Store stock reservation summary — 2026-12-20

- Added `store.stock.reservations.summary.read`, a bounded read-only aggregate grouped by branch.
- It reports total, reserved, released and consumed reservation counts (not units or quantities) for at most 50 branch groups. The underlying service joins reservations to warehouses using matching Tenant/Workspace keys and reapplies branch visibility; global/no-branch warehouses are represented as `همه شعب`.
- Discovery and execution require the Store profile and `operations.view` or an active branch assignment. Caller-supplied branch selectors and filters are rejected.
- Reservation/order/product/warehouse identifiers, quantities, stock balances, customer details, payments and financial values are excluded. Reservation lifecycle writes remain outside the AI action surface.
