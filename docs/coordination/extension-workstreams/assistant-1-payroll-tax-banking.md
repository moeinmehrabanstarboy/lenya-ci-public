# Assistant 1 — Payroll, Tax Invoices, Cheques and Weighted Maturity

## Mission and branch rules

The complete specialist mission was received on 2026-12-04. All requested payroll, Iran Tax Administration e-invoice, cheque/checkbook and weighted-maturity requirements remain in scope.

- Repository: \`moeinmehrabanstarboy/lenya-ci-public\`
- Working branch: \`assistant-1-payroll-tax-banking\`
- Integration target: \`development\`; only the coordinator may merge
- PR #62: Draft, open and unmerged
- Latest observed development head: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`
- Current branch head: `a8a37eb42d16db73a12677bff9e7031cbdc74098`
- PR #62 is 444 commits ahead and 1 behind `development`; the one development-only commit remains intentionally unmerged into this specialist branch pending final integration review.
- The branch now includes daily/weekly/hourly payroll calculation paths with explicit fail-closed leave/overtime rules, immutable time snapshots, future-effective contract revision and termination, taxpayer profile internal review and sales-invoice snapshot creation, multi-document cheque allocation, settlement reversal, bank reconciliation and printed audit history.
- The last observed development-only commit was unrelated to this workstream and remains out of this branch. No changes were made to `main`, `development` or another assistant's branch; no branch was deleted or force-pushed.
- No changes were made to \`main\`, \`development\` or another assistant's branch. No branch was deleted or force-pushed.

## Progress checkpoint

Progress is an implementation estimate, not a claim that the module is production-ready.

| Workstream | Estimated progress | Implemented and still missing |
|---|---:|---|
| Payroll, tax and insurance | 86% | Personnel, contracts, versioned tax/insurance rule sets, compensation privacy, approvals, Ledger posting, locking, payslips, reports, trusted variable-pay catalogue and non-overlapping run scopes are implemented. Monthly calculation is supported; hourly wages use approved attendance minutes, daily wages use distinct approved attendance days, and weekly wages use a full seven-calendar-day period. Future-effective revisions and immutable contract termination history/finalization are implemented. Leave/overtime, partial-period proration, legal rule verification and retroactive payroll correction remain gated or outstanding. |
| Tax Administration electronic invoices | 35% | Encrypted Tenant/Workspace/Branch-scoped outbox, UUID/idempotency and append-only lifecycle events, taxpayer profile drafts, independent internal approval/rejection with private review reasons, reviewer/submitter separation, and server-built snapshots from posted sales with ledger and line-total validation are implemented. The provider remains `unconfigured`; snapshots are explicitly Sandbox/internal-only, tax amounts are not guessed, and no live dispatch/acceptance is claimed. Official invoice mapping, statutory tax rules, current API contract, authorized sandbox and provider adapter remain outstanding. |
| Cheques and cheque books | 92% | Scoped cheque books/register, sequential numbering, immutable status and transfer history, one-document and multi-document Ledger settlement, full accounting reversal for allocated settlements, bank-statement row reconciliation to every allocation, scheduled in-app reminders, weighted aging/CSV and printable allocation/reversal/bank-match/operator history are implemented. Configurable print templates, broader generic statement allocation, list search/pagination and holiday-aware liquidity remain outstanding. |
| Weighted maturity and liquidity | 85% | Calendar-day weighted maturity is implemented separately by direction and currency, with explicit half-up whole-day rounding, an as-of date, RTL presentation and CSV export. Holiday-adjusted business-day maturity and full liquidity forecasting remain outstanding. |
| Overall mission | 75% | Approximate equal weighting across payroll (86%), tax invoices (35%), cheque operations (92%) and weighted maturity (85%). This is an implementation estimate, not production readiness; live tax integration, verified statutory rates, retroactive payroll correction and the remaining reporting/print refinements are not complete. |

## Payroll: committed implementation

### Foundation, privacy and authorization

- \`database/migrations/2026_12_04_100000_create_payroll_foundation_tables.php\`
- \`database/migrations/2026_12_04_120000_add_payroll_run_scope_key.php\`
- \`app/Models/PayrollEmployee.php\`
- \`app/Models/PayrollContract.php\`
- \`app/Models/PayrollRuleSet.php\`
- \`app/Models/PayrollPeriod.php\`
- \`app/Models/PayrollRun.php\`
- \`app/Models/PayrollSlip.php\`
- \`app/Models/PayrollSlipLine.php\`
- \`app/Services/Payroll/PayrollAuthorization.php\`
- \`app/Support/Workspaces/WorkspacePermissionCatalog.php\`

The schema is Tenant/Workspace scoped and uses composite constraints for relevant branch, cost-center, period and ledger relationships. Employee personal fields are encrypted, identity duplicate checking uses a keyed fingerprint, and model serialization hides sensitive fields. The Payroll UI returns a deliberately limited personnel DTO and does not expose national ID, mobile or email.

Dedicated permission sets include payroll.view, payroll.compensation.view and payroll.manage, plus tax_invoices.view/manage and cheques.view/manage. Basic payroll visibility does not grant contract salary, run totals or payslip detail; those require the explicit compensation permission. Managing payroll implies both read permissions for newly normalized custom roles. Owner/admin retain compensation access by default; manager/member built-in roles do not. Payroll service operations enforce Tenant, Workspace, Branch, membership, entitlement and permission on the server. Workspace-wide period locking rejects branch-only operators.

### Personnel and contract lifecycle

- \`app/Services/Payroll/CreatePayrollEmployee.php\`
- \`app/Services/Payroll/CreatePayrollContract.php\`
- \`app/Services/Payroll/ActivatePayrollContract.php\`
- Related Feature tests under \`tests/Feature/Payroll\`

Employee creation validates workspace/branch/cost-center scope, membership and permission, uniqueness and PII-safe Audit. Contracts are created as Draft; activation checks employee/contract scope and prevents overlapping active contracts. Exact currency precision is enforced without silent rounding.

Future-effective contract revisions preserve before/after contract snapshots and a required reason. Contract termination is append-only, records contract and employee state snapshots, validates its effective day and blocks changes that would alter already-calculated/finalized payroll periods. Future termination remains scheduled until its effective day; the daily finalizer checks for continuing/future contracts before changing employee status. Retroactive payroll correction remains outstanding.

### Versioned statutory rules and calculation

- \`config/payroll.php\`
- \`app/Services/Payroll/PayrollRuleSetRules.php\`
- \`app/Services/Payroll/CreatePayrollRuleSet.php\`
- \`app/Services/Payroll/ActivatePayrollRuleSet.php\`
- \`app/Services/Payroll/ResolveActivePayrollRules.php\`
- \`app/Services/Payroll/ProgressiveTaxCalculator.php\`
- \`app/Services/Payroll/CalculatePayrollAmounts.php\`
- \`tests/Unit/Payroll/PayrollCalculatorTest.php\`
- \`tests/Feature/Payroll/PayrollRuleSetLifecycleTest.php\`
- \`tests/Feature/Payroll/ResolveActivePayrollRulesTest.php\`

Rule sets are versioned by type and effective interval. New rules are Draft, bracket shapes and rates are validated, active periods cannot overlap, and activated sets are immutable. Activation records reviewer/time and source issuer/reference/date/URL in the Audit trail. The resolver requires exactly one active income-tax and one active insurance rule set for the selected date.

The calculation engine uses decimal-safe arithmetic and explicitly configured marginal tax brackets, taxable/insurable earning flags, YTD or period basis, employee/employer insurance rates, optional insurable ceiling, currency precision and rounding. It returns gross, deductions, tax, employee insurance, employer insurance, net and employer cost. No Iranian legal rate or exemption is embedded as a default.

Important legal gate: an allowlisted HTTPS hostname and recorded reviewer are not proof that the linked document is genuine or applicable. No current Iranian legal rule has yet been independently verified and approved for production. Existing test fixtures use zero/sample rates only.

### Periods, runs, payslips, approval and Ledger

- \`database/migrations/2026_12_04_190000_add_rule_set_references_to_payroll_runs.php\`
- \`database/migrations/2026_12_04_200000_add_pay_frequency_to_payroll_periods.php\`
- \`app/Services/Payroll/CreatePayrollPeriod.php\`
- \`app/Services/Payroll/CreatePayrollRun.php\`
- \`app/Services/Payroll/CalculatePayrollRun.php\`
- \`app/Services/Payroll/ApprovePayrollRun.php\`
- \`app/Services/Payroll/PostPayrollRunToLedger.php\`
- \`app/Services/Payroll/LockPayrollPeriod.php\`
- \`tests/Feature/Payroll/CalculatePayrollRunTest.php\`

Payroll periods reject duplicate codes and overlapping date ranges. Runs are scoped by branch/currency, use per-scope revisions and idempotency, and snapshot the rule-set IDs used. Calculation selects active employees with one active contract covering the entire period, enforces one currency and rejects a rule-set change within a period. It stores payslip and payslip-line snapshots. An identical replay returns the prior calculated run; different inputs cannot silently overwrite it.

Calculation supports monthly contracts, hourly contracts based on approved attendance minutes, daily contracts based on distinct approved attendance days, and weekly contracts only for complete seven-calendar-day periods. Hourly/daily/weekly calculations fail closed if leave or overtime entries exist because no unapproved multipliers or leave policies are inferred. Contracts must cover the entire payroll period; partial-period proration is still not implemented. Approved time data is included in immutable payslip snapshots.

A workspace-wide run and branch-scoped runs are now mutually exclusive for the same Tenant, Workspace, period and currency. This prevents a workspace-wide calculation (which includes all branches) from overlapping branch-level calculations and generating duplicate payslips. Separate branch-scoped runs remain allowed. Both creation orders have feature regression coverage.

Approval requires a fully calculated run and all expected payslips. Ledger posting occurs only through the shared \`PostFinancialJournalEntry\` service, after validating explicit Workspace-local active chart accounts, account classification, deduction mappings, base currency and balanced debits/credits. A deterministic idempotency key protects replay. Period locking requires every run to be posted, then locks runs/period and issues payslips. Approval, posting, calculation and lock operations have Audit events.

### Payroll UI and routes

- \`app/Http/Controllers/Workspaces/WorkspacePayrollController.php\`
- \`routes/payroll.php\` (included by \`routes/web.php\`)
- \`resources/js/pages/workspaces/payroll/index.tsx\`
- \`resources/js/pages/workspaces/payroll/slips/show.tsx\`

The RTL Inertia pages cover personnel/contracts, periods/runs, rule sets, approval, Ledger mapping, slip detail, browser printing and finalized payroll reports. Data returned to the page is filtered by the actor's branch scope; sensitive employee identity fields are omitted. Contract salary and run totals are returned as null to users without the compensation permission and rendered as «محرمانه». Detailed payslip access requires payroll.compensation.view. Payroll report pages have been formatted with the repository's locked vp fmt formatter.

### Reusable payroll component catalogue

- `database/migrations/2026_12_05_000000_create_payroll_components.php`
- `app/Models/PayrollComponent.php`
- `app/Http/Controllers/Workspaces/WorkspacePayrollComponentController.php`
- `resources/js/pages/workspaces/payroll/components.tsx`

The workspace-scoped catalogue stores unique component codes, earning/deduction type, optional default amount, taxable/insurable flags, active state and optional branch scope. Catalogue changes are permission-checked and audited. Payroll calculation resolves the component by trusted server-side catalogue data; taxable and insurable flags are not accepted from browser input. Branch-specific components are resolved against the employee's branch, while workspace-wide components can be shared. Variable pay components that are not in the active catalogue are rejected.

### Attendance, leave and overtime inputs

- `database/migrations/2026_12_04_120000_create_payroll_time_entries.php`
- `app/Services/Payroll/PayrollTimeEntryService.php`
- `app/Http/Controllers/Workspaces/WorkspacePayrollTimeEntryController.php`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `tests/Feature/Payroll/PayrollTimeEntryTest.php`

The RTL page records daily attendance minutes, paid/unpaid leave type and overtime minutes against an active employee and a draft payroll period. Entries are scoped by Tenant/Workspace/Branch, idempotent, unique per employee/date/type, and require explicit approval. The service locks period and employee rows during creation, rejects entries outside the period and refuses writes to locked periods. Creation and approval are audited. A manager with no assigned branch receives no employees or write controls.

Approved time entries feed the supported hourly/daily paths in a deliberately bounded way: hourly rates multiply approved attendance minutes divided by 60; daily rates multiply distinct attendance days; weekly runs require exactly seven calendar days and use a fixed full-week contract rate. The slip stores an immutable hashed attendance/leave/overtime snapshot. Any leave or overtime entry stops these non-monthly paths until explicit contractual/statutory rules exist; no multiplier, leave proration or absence deduction is guessed.

### HTTP authorization and privacy regression tests

- tests/Feature/Payroll/WorkspacePayrollAccessTest.php
- tests/Unit/Workspaces/WorkspacePermissionTest.php

The HTTP feature coverage creates two branches with payroll runs and payslips. A branch-scoped payroll.view role sees only its branch and receives no compensation amounts; direct payslip access is forbidden. A role explicitly granted payroll.compensation.view sees its branch amounts and payslip but cannot read another branch's payslip. A user with payroll management permission but no branch assignment cannot create a branch-scoped employee record. Assigned custom roles are treated as immutable because database triggers protect their definitions.

### Finalized payroll reports

- `app/Http/Controllers/Workspaces/WorkspacePayrollReportController.php`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `routes/payroll.php`

A dedicated endpoint and RTL page provide grouping by Workspace, branch or cost center, date filters, branch/cost-center filters, slip/employee counts and gross, deductions, tax, employee/employer insurance and net totals. The report is restricted to issued slips belonging to locked payroll runs and locked periods. Amounts are grouped and summarized separately by currency; different currencies are never added together. The endpoint requires `payroll.compensation.view`, enforces branch scope, returns only allowed branch/cost-center options and throttles report requests. Aggregate decimal strings are normalized to the stored four-decimal precision across SQLite/MySQL drivers.

The report HTTP regression test covers basic-payroll denial, one-branch visibility, denial when selecting another branch and exclusion of unfinalized secondary-branch runs. Immutable historical correction/revision workflow with required reason and complete before/after history remains outstanding.

## Shared infrastructure and money rules

Reuse existing \`CurrentTenant\`, Workspace membership/permissions, \`Decimal\`, \`CurrencyPolicy\`, \`RecordAuditEvent\`, \`FinancialAccount\`, \`FinancialChartAccount\`, \`PostFinancialJournalEntry\`, \`LedgerEntry/LedgerLine\`, cost centers and bank reconciliation.

Never write directly to Ledger entry/line tables. Posted journal entries are immutable; corrections require reversal/replacement. Amounts must remain decimal strings and currency groups must not be added together. No cheque feature may imply direct bank connectivity unless an approved bank API is actually integrated.

## Payroll contract revisions: implemented

The branch includes a future-effective contract revision workflow:

- `database/migrations/2026_12_05_100000_create_payroll_contract_revisions.php` and `app/Models/PayrollContractRevision.php` store immutable before/after snapshots, effective date, required reason and creator.
- `app/Services/Payroll/RevisePayrollContract.php` validates active contract/employee scope, requires both payroll management and compensation visibility, blocks retroactive changes, creates a replacement contract, closes the previous contract at the day before the new effective date, and rejects changes affecting an already-calculated/finalized payslip for that employee and contract.
- The controller, route and `resources/js/pages/workspaces/payroll/contract-revisions.tsx` expose the revision history and data-entry workflow.
- Contract termination is implemented with required reason, immutable snapshots, append-only history and a scheduled finalizer. Retroactive payroll correction remains outstanding; no closed-period payslip or Ledger entry is overwritten.

## Tax Administration integration gate

No live Tax Administration integration is implemented. Before production integration:

1. Verify the current official technical contract, schema version, signing/certificate requirements, test environment and permitted transport from the Tax Administration's own current documentation.
2. Keep the provider behind a versioned interface and use a deterministic Mock/sandbox implementation for automated tests.
3. Store private keys, certificates, tokens and credentials only in runtime Secret storage; never commit them or emit them in logs/Audit.
4. Implement an outbox/idempotency strategy, request/response history, tracking IDs, status polling, validation, retry policy and official correction/void rules.
5. Do not label an invoice as submitted/accepted until an authoritative response confirms that state.

Current research has not yet established a verified current official integration specification or authorized sandbox credentials. No third-party reproduction is being treated as an official specification.

## Cheques and cheque books: first vertical slice

Implemented on this branch:

- `database/migrations/2026_12_04_100000_create_financial_cheque_management.php`
- `database/migrations/2026_12_04_110000_add_cheque_endorsement_and_custody.php`
- `app/Services/Financial/ChequeManagementService.php`
- `app/Http/Controllers/Workspaces/WorkspaceChequeController.php`
- `routes/advanced-finance.php` (included by `routes/web.php`)
- `resources/js/pages/workspaces/cheques/index.tsx`
- `tests/Feature/Financial/ChequeManagementTest.php`
- `resources/js/pages/workspaces/cheques/aging.tsx`
- `database/migrations/2026_12_05_230000_create_financial_cheque_reminders.php`
- `app/Console/Commands/DeliverChequeReminders.php`
- `resources/js/pages/workspaces/cheques/reminders.tsx`
- CSV export endpoint and RTL download link for aging and weighted maturity
- Exact bank-row matching by cheque reference, account, currency, direction and amount, with branch-scope enforcement

The first slice provides:

- Tenant/Workspace composite foreign keys on cheque books, cheques and cheque events; Branch scope is enforced in service reads and mutations, not only in the UI.
- Bank-account ownership for cheque books, account reference masking (full bank account numbers are rejected), bounded cheque number ranges and overlapping active range rejection per bank account.
- Sequential outgoing cheque numbering with row locks, unique cheque number and idempotency constraints. An idempotent retry returns the prior cheque without consuming another number, including when the prior issue consumed the final number in a book.
- Incoming and outgoing cheque records, links to same-branch/same-currency receivable or payable documents, and explicit status transitions. A cheque cannot be marked cleared through a status-only transition.
- Append-only cheque event and endorsement/custody-transfer history protected by SQLite and MySQL triggers against update/delete.
- Incoming cheque holder tracking and endorsement/custody transfers update the current holder under a locked cheque row; transfer references are limited to non-sensitive hints. The transfer ledger records from/to holder, transfer type, actor and timestamp, and is append-only.
- Separate cheque permissions, finance permission and branch membership checks. Branch managers see and mutate only assigned-branch cheque data; owner/admin retain workspace-wide access.
- Single-document and multi-document cheque settlement both use the existing `FinancialDocumentService` payment paths, preserving idempotency and balanced Ledger entries. Multi-document allocations are immutable and must sum exactly to the instrument amount; duplicate documents, branch/currency mismatches and over-allocation are rejected.
- Settlement reversal posts one reversing journal per allocation, restores each payable/receivable balance, marks each payment reversed and records an immutable reasoned reversal. Legacy one-document settlements retain their original reversal path.
- A single imported bank-statement row can be reconciled to all journal allocations of one multi-document cheque settlement. Header and item history are immutable and enforce one-to-one bank-row/settlement-version reconciliation.
- The RTL cheque register, print page and reminder inbox expose status transitions, settlement allocations, reversal journals, bank reconciliation, endorsement/custody chain and the user who recorded each event.

Remaining work: configurable print layouts, broader generic statement allocation beyond cheque settlements, search/pagination and holiday-adjusted business-day liquidity. The aging report groups instruments by direction/currency/status/due bucket and does not add currencies. In-app reminders run every 30 minutes for users with the relevant branch permission; no SMS/email is sent.

## Tax invoice outbox and taxpayer profile: safe persistence foundation

- `database/migrations/2026_12_05_210000_create_tax_invoice_outbox.php`
- `database/migrations/2026_12_05_220000_create_tax_invoice_profiles.php`
- `app/Services/Tax/QueueTaxInvoiceSubmission.php`
- `app/Http/Controllers/Workspaces/WorkspaceTaxInvoiceController.php`
- `resources/js/pages/workspaces/tax-invoices/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`

The service accepts only a server-built invoice snapshot, enforces Tenant/Workspace/Branch membership and `tax_invoices.manage`, requires a matching profile reviewed internally for Sandbox, encrypts the payload at rest, stores a SHA-256 integrity hash and binds idempotency to the invoice UUID/source/branch. Sale snapshots require a posted order with a real Ledger entry, valid customer, catalog-backed lines and exact reconciliation of computed line totals to the posted order; returned orders are rejected until correction-invoice policy is defined. Tax totals are deliberately null until verified rules exist. Profile drafts can be submitted for internal review, approved or rejected only by an independent owner/admin reviewer; the submitter cannot review their own profile, and review reasons are restricted to workspace reviewers. Profile decision history is append-only. Outbox records remain provider `unconfigured`; there is no network dispatch or false accepted state. This is not a live Tax Administration integration.

## Cheque reminders and in-app inbox: implemented first slice

- `database/migrations/2026_12_05_230000_create_financial_cheque_reminders.php` stores dated reminders, immutable reminder events and recipient-scoped inbox items.
- `app/Console/Commands/DeliverChequeReminders.php` creates inbox notifications every 30 minutes for active workspace members with `cheques.view` on the exact branch (workspace-wide reminders are delivered only to owner/admin roles). Settled or voided cheques are cancelled rather than notified.
- `routes/console.php` schedules `cheques:deliver-reminders`; the reminders page supports scheduling, completion, cancellation and marking inbox items read.
- This is an in-app notification only. No SMS/email delivery is claimed or configured.

## Weighted maturity: implemented first slice

The aging query calculates weighted maturity separately by direction and currency from the report's as-of date. It uses calendar-day offsets and half-up rounding to a whole day, and excludes cleared, returned and voided cheques from the open-instrument calculation. The RTL page exposes count, amount, weighted date and day offset, with CSV export. The current report does not yet model partial cheque allocations or holiday-adjusted business-day calendars; no cross-currency aggregation is performed.

## Validation and CI checkpoint

Latest fully validated feature checkpoint before the recent weighted maturity, contract revision, tax profile and reminder features: `7ff865b109037b142a48bb292108369f0e39f5bc`. The latest implementation head is `a8a37eb42d16db73a12677bff9e7031cbdc74098`. The newer payroll daily/weekly/hourly, termination, tax-review/snapshot and cheque multi-allocation/reversal/reconciliation changes have not yet received the final manual validation pass. Per the requested order, no manual test, formatter or static-analysis pass has been run on the latest feature work; the complete validation matrix remains reserved for the final stage.

All four required pull-request workflows completed successfully on this exact head:

- `tests` run `47481490246`: SQLite purchase-receipt/workflow regressions and migration rollback/reapply passed; PHP Pint, TypeScript/Oxfmt, frontend contract tests and frontend Build all passed.
- `operations-mysql` run `47481490318`: MySQL 8.4 migrations passed; the full Laravel suite passed with 572 tests, 1 skipped and 4,167 assertions; the latest migrations rolled back and reapplied successfully.
- `security-audit` run `47481490258`: Composer and npm dependency audits passed.
- `payment-gateway` run `47481490242`: payment migrations, Vandar tests and formatting passed.

The latest MySQL run includes regression coverage for cheque partial settlement and append-only endorsement history, payroll component schema and trusted catalogue validation, and attendance/leave/overtime time-entry creation, approval, idempotency, period boundaries, branch scope and the Inertia page.

Temporary formatter workflows were used only to run repository-pinned `vp fmt` and Pint on changed files. They were removed after formatting; no temporary formatter workflow remains on the branch.

Local PHP/MySQL execution against the user's WAMP installation is not available in this session. GitHub Actions results are reported separately; no local execution is claimed.

## New privacy and authorization commits

- e1f07a7a524a26a382ea5f15a6b24213a072a187: separate compensation permission from basic payroll access and protect payslip detail.
- fcaec0ca2e66c7d268151d75ec1a084f2e4ee422: add compensation visibility to the custom role permission catalog and normalize dependencies.
- 3f5a787ced7516950df51f23b9d9263320b4a492: grant compensation visibility to built-in owner/admin roles.
- fe9be89dbc81d1d627ace9a886ddd6bb2cc8d36a: show confidential labels for hidden compensation fields in the Payroll UI.
- db1abfaca4dfb755f4e15344be83a25d30251503: centralize branch-aware compensation guards.
- 3adb75a710af142d61945ea33079b7b9c37bb5c8: add two-branch HTTP tests for privacy and payroll branch access.
- f4946599278e7e51ee86968c99d1f656bfaa86d0: verify admin and derived compensation permissions in unit tests.

## Cheque endorsement and custody commits

- `1301e96218a7c9ea2dafee86cf16c4754142c474`: append-only endorsement/custody transfer schema and current-holder fields.
- `213c9e151a94c6420188d2eb360289247f2a0e92`: locked holder transfer service, audit and cheque event history.
- `f3a110bfc1591d4b4c350bebf625c7163b12dcb3` and `956885854a505305d944bbb05fd12a470d97212c`: holder transfer controller and route.
- `8e888f08ac86dcd71b4ac11a37e3fee61a4f7674` and `ac0a93b5417608211f4f54ce41aef445f68798ed`: expose current holder and add RTL endorsement/custody controls.
- `8c6e5f2f17de7b1fbd24b31c9d9b16acbb20237e` and `4eec22e8276fb89b8822f296299515c964188250`: verify holder updates and immutable transfer history alongside partial settlement.

## Cheque register and settlement commits

- `e2fd3c5296a3909d9cfc5df0007389c06035550e`: Tenant/Workspace/Branch-scoped cheque books, cheques and append-only event schema.
- `3b3c687abdd4ef261409558cd4ffce21a5709fdd`: cheque book registration, incoming/outgoing cheque registration, status history, Audit and idempotent sequential numbering.
- `8007bbf70327ab8ead3d26e523085e2d112c4179`, `a235cd640a0b1291df4be48313931b11649ef4ac`, `981fe0d4b1c15e402afc789c722169de85bb80c3`: scoped controller/routes and RTL cheque register page.
- `847b68a33f59c79a9ff2171578482d87d85e322e`: settle cheques through existing payable/receivable payment services and Ledger.
- `a62a5e3fa90eaa63df8fa3a38ebb8fd29f37cf40`, `d5561970e82421b67086c4f3b437642e9fcbf1d3`, `4e06547dc512cac7cd4f149fd390573513d286aa`, `9f9ba70b6b89ffafa7f2848680e119e5e793e784`: enforce branch isolation for cheque reads, registration, status transitions and settlement.
- `fa4fa2c0a78b4058db00cf716be2e8abbb993d8a`, `b0ed786b487b9cf7cae0ed6edd58800db42ced0c`, `773d3ca8b6f38c53507c7352b4beba260c324b05`: overlapping range protection, retry-safe sequential issuance and rejection of full bank account numbers.
- `2b634ee07fca4d51888fe78a9163123738716283`: verify partial receivable settlement and no duplicate Ledger posting on a repeated settlement attempt.

## Payroll scope, de-duplication and report commits

- `f51de3910d48256463413f72a6d8e3a3d286445e`: reject overlapping workspace-wide and branch-scoped payroll runs for one period/currency.
- `61feae131e526bad9e9f642de896409fbf126eb2`: test both orders of mixed-scope payroll run creation.
- `efd26e1f8f18daf731c085d9d2f8a6c1`: branch/cost-center finalized payroll report controller and query.
- `164e843d5f8a206f52d31c68202b11ff90feb679`: register protected report route.
- `7fc9b8edc4c04d7e919d53d8839b44b943405817`: link Payroll to its dedicated report page.
- `67389a8bf946b6042891eaf8ec94cfabf9d2027c`: add RTL finalized payroll report page.
- `18f0e767d2cfb26add359ec00136d4dae831ab49`: test report permissions, branch boundaries and finalized-only filtering.
- `59f48d9098a686910f0e97e2d9c628744b048397`: close a branch-option leak for users without branch assignments.
- `cf17a9e5f14ced4e3f14d4aa2b24dd5e8e15a485` and `be0cef17eae61408b32e1ea6e42c3e06b171a6b0`: normalize aggregate decimals and correct the decimal exception import.
- `b18e125d045f9178378402d5320d4adcd5fe7c26`: format the final Payroll UI pages.
- `3146154375e53d6ce0369bdbf969a53ed3f04112`: remove the temporary UI formatter workflow.
- `6fd70abcd2b97bd5953dc3113a81367d0cd73f61`: preserve grouped report dimensions on MySQL and pass the full validation matrix.

## Recent commit milestones

- \`0ac1cbff61d36468e884cbc274bc45e8f33fecb4\`: configurable progressive payroll amount and tax engine with unit tests.
- \`59b61952b112dec1334bef9b3c898dfa91720eed\`: corrected YTD payroll test.
- \`b7ff70ac9a57ff0092a06fafeebae0ac8fd4959a\`: statutory rule references on payroll runs.
- \`c33713e4c2397e563c4b2f5bb41b0298e33ec5b0\`: SQLite-safe rollback for rule reference migration.
- \`5f80eacddb1923c0749944bc37a2ed5cc7c8ac74\`: run calculation and payslip snapshots.
- \`1235fe677cc7119cb376cb0383ef9c87c93e06d0\`: payroll period frequency and monthly calculation guard.
- \`fd661969e022281f1cd7d204d58e5ad54b84be25\`: explicit Payroll Audit event normalization; this resolved an actual MySQL suite failure.
- \`4a7ac12f5acc43bab1e64ae413b83f308122cece\`: first Payroll controller/routes integration attempt (later completed in follow-up commits).
- \`cef9ad8785d4a3a718874e706ed4e75b745d91a0\`: formatted Payroll UI after repository formatter.

## Blockers and decisions

- Current official Iranian tax/insurance documents, effective values and tax invoice field mapping still require independent verification and approval.
- Official current Tax Administration API contract, authorized sandbox credentials and production provider are not confirmed; live dispatch remains disabled.
- Hourly/daily/weekly payroll is limited to explicit attendance arithmetic and complete-week rules. Leave/overtime treatment, partial-period proration, holiday/workday policy and retroactive payroll corrections require approved policy.
- Contract revision and termination are implemented with immutable snapshots and audit history; retroactive payroll correction is still outstanding.
- Cheque multi-document allocation, reversal and cheque-to-bank reconciliation are implemented. Configurable print layouts, general-purpose bank-statement allocation outside cheque workflows, search/pagination and holiday-adjusted maturity remain.
- Compensation visibility remains separately permissioned; any additional PII exposure requires a new role/privacy review.

## NEXT ACTION

1. Implement retroactive payroll correction as a separate revision run with before/after snapshots, reason, idempotent reversal/replacement Ledger entries and immutable correction history; never edit a posted run.
2. Complete official tax-rule verification and the Tax Administration integration contract with an independent reviewer. Keep sample rates disabled and outbox dispatch off until an authorized sandbox and provider contract are verified.
3. Complete general-purpose bank statement allocation for non-cheque entries, plus search/pagination and configurable cheque print layouts.
4. Add a verified calendar/holiday source before enabling business-day-adjusted maturity or liquidity forecasting.
5. Run the final test, formatter, static-analysis, migration rollback/reapply and security workflow matrix after the remaining implementation work is complete.