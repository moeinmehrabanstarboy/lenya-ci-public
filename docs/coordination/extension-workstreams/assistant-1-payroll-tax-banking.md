# Assistant 1 — Payroll, Tax Invoices, Cheques and Weighted Maturity

## Mission and branch rules

The complete specialist mission was received on 2026-12-04. All requested payroll, Iran Tax Administration e-invoice, cheque/checkbook and weighted-maturity requirements remain in scope.

- Repository: \`moeinmehrabanstarboy/lenya-ci-public\`
- Working branch: \`assistant-1-payroll-tax-banking\`
- Integration target: \`development\`; only the coordinator may merge
- PR #62: Draft, open and unmerged
- Latest observed development head: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`
- Current branch head at this checkpoint: `969bd59b3dd33ebf0532ae27c8bf829e0d02374e`
- PR #62 is open/draft and unmerged; the branch is 579 commits ahead and 1 behind `development`. The one development-only commit remains intentionally outside this workstream until the coordinator's integration review.
- This branch now includes retroactive payroll correction with maker/checker, reversal/replacement Ledger entries and corrected report/slip projections; working-calendar-aware cheque maturity and multi-currency cash-flow forecasting; configurable cheque print layouts; general bank-statement allocations; and taxpayer-profile review plus versioned encrypted sales snapshots. Live Tax Administration dispatch is deliberately not claimed.
- The last observed development-only commit was unrelated to this workstream and remains out of this branch. No changes were made to `main`, `development` or another assistant's branch; no branch was deleted or force-pushed.
- No changes were made to \`main\`, \`development\` or another assistant's branch. No branch was deleted or force-pushed.

## Progress checkpoint

Progress is an implementation estimate, not a claim that the module is production-ready.

| Workstream | Estimated progress | Implemented and still missing |
|---|---:|---|
| Payroll, tax and insurance | 96% | Personnel, contracts, versioned rule sets, compensation privacy, approvals, Ledger posting, locking, reports, payslips and time-entry snapshots are implemented. Monthly, hourly, daily and full-week calculations have explicit fail-closed rules for unverified leave/overtime/proration. Future-effective revision and termination are recorded immutably. Retroactive corrections now have per-slip balancing, encrypted before/after snapshots, maker/checker review, maker-only draft cancellation, reversal/replacement journals, and corrected report/payslip projections. Remaining gates are verified statutory rules, approved leave/overtime/proration policy and final validation. |
| Tax Administration electronic invoices | 55% | Encrypted scoped outbox, idempotency/versioning, append-only lifecycle events, encrypted taxpayer-profile revisions, maker/checker internal review and private reasons are implemented. Sales invoice snapshots are built server-side from posted sales and validated Ledger/line totals; cancellation permits a subsequent versioned replacement snapshot. Tax totals remain unset until verified rules exist. The provider stays `unconfigured`: no official dispatch, acceptance, polling or production Tax API is claimed. Official schema/API contract, current statutory rules, authorized sandbox and provider adapter remain external gates. |
| Cheques and cheque books | 98% | Scoped cheque books/register, sequential numbering, search/pagination, immutable event and holder history, print-layout settings, browser print, single/multi-document settlement, reasoned accounting reversal, bank-statement allocation (including general non-cheque allocations), cheque-to-bank reconciliation, reminders and CSV exports are implemented. Branch-scoped reads and mutations are enforced server-side. Remaining work is final validation and any layout/provider-specific refinements identified during review. |
| Weighted maturity and liquidity | 96% | Calendar-day weighted maturity and workspace-configurable business-day adjustment are implemented separately by direction and currency. Workspace weekday calendars, date overrides, append-only before/after history, adjusted maturity and CSV export are available. The 180-day cash-flow forecast combines open documents and active cheques without double-counting linked cheque coverage, separates currencies (no implicit FX), includes opening bank balances and projects balances after expected movements. No country/religious holiday list is guessed; workspace admins configure their own calendars. |
| Overall mission | 86% | Approximate equal weighting across payroll (96%), tax invoices (55%), cheque operations (98%) and weighted maturity/liquidity (96%). This is an implementation estimate, not production readiness. Live Tax Administration integration and verified statutory rules remain gated; final tests, migrations, formatters, static analysis and security validation are intentionally reserved for the final phase. |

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

Future-effective contract revisions preserve before/after snapshots and a required reason. Contract termination is append-only, records contract and employee state snapshots, validates its effective day and protects finalized payroll. Future termination remains scheduled until its effective day; the finalizer checks continuing/future contracts before changing employee status. Retroactive correction is now implemented as a separate correction record; original runs and issued payslips are never rewritten.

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

The report HTTP regression test covers basic-payroll denial, one-branch visibility, denial when selecting another branch and exclusion of unfinalized secondary-branch runs. Posted payroll corrections are now included in aggregate reports and effective payslip views while the original slips remain immutable. New correction workflow tests are pending in the final validation matrix.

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

Cheque print layouts are configurable per workspace (paper size, header/footer and optional history/field sections). Generic statement allocations, cheque search/pagination, working-day calendar overrides and adjusted maturity forecasts are implemented. In-app reminders run every 30 minutes for users with the relevant branch permission; no SMS/email delivery is claimed.

## Tax invoice outbox and taxpayer profile: safe persistence foundation

- `database/migrations/2026_12_05_210000_create_tax_invoice_outbox.php`
- `database/migrations/2026_12_05_220000_create_tax_invoice_profiles.php`
- `app/Services/Tax/QueueTaxInvoiceSubmission.php`
- `app/Http/Controllers/Workspaces/WorkspaceTaxInvoiceController.php`
- `resources/js/pages/workspaces/tax-invoices/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`

The service accepts only a server-built invoice snapshot, enforces Tenant/Workspace/Branch membership and `tax_invoices.manage`, requires an internally reviewed Sandbox profile, encrypts the payload and stores an integrity hash. Sale snapshots require posted sales with a Ledger entry, valid customer, catalog-backed lines and exact line-total reconciliation; returned sales are blocked until correction-invoice policy is approved. Tax totals remain null pending verified rules. Profile edits store encrypted before/after history; maker/checker review and private rejection reasons are recorded append-only. A cancelled snapshot leaves the sale eligible to create a new idempotent version. Outbox provider remains `unconfigured`; there is no network dispatch or false accepted state.

## Cheque reminders and in-app inbox: implemented first slice

- `database/migrations/2026_12_05_230000_create_financial_cheque_reminders.php` stores dated reminders, immutable reminder events and recipient-scoped inbox items.
- `app/Console/Commands/DeliverChequeReminders.php` creates inbox notifications every 30 minutes for active workspace members with `cheques.view` on the exact branch (workspace-wide reminders are delivered only to owner/admin roles). Settled or voided cheques are cancelled rather than notified.
- `routes/console.php` schedules `cheques:deliver-reminders`; the reminders page supports scheduling, completion, cancellation and marking inbox items read.
- This is an in-app notification only. No SMS/email delivery is claimed or configured.

## Weighted maturity: implemented first slice

The aging query calculates weighted maturity separately by direction and currency from the report's as-of date using half-up rounding. It now also adjusts non-working-day maturities to the following working day using a workspace-configurable weekday calendar and explicit dated overrides; every change records immutable before/after history and actor/time. Adjusted maturities are exported to CSV. The same calendar informs a 180-day, branch-scoped cash-flow forecast that nets linked open cheques from document residuals, reports mismatched links, separates currencies and projects balances from current bank balances. No cross-currency aggregation or inferred FX rate is applied.

## Validation and CI checkpoint

Validation checkpoint: historical CI results listed below predate the current feature head and must not be interpreted as validation of the latest work. No manual tests, formatter, static-analysis, migration rollback/reapply or security audit have been run on the current head in this phase, per the requested implementation-first order. The full final validation matrix is still outstanding. GitHub Actions may automatically start workflows after branch pushes; those automatic runs must be reviewed separately at the final validation stage.

The older workflow results that completed on earlier commits remain historical evidence only, not a pass for the current branch head.

Local PHP/MySQL execution against the user's WAMP installation is not available in this session. No local execution is claimed.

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

- Current official Iranian tax/insurance documents, effective values and invoice field mapping still require independent verification and approval.
- Official current Tax Administration API contract, authorized sandbox credentials and provider are not confirmed; live dispatch, acceptance polling and official correction/void flow remain disabled.
- Payroll uses approved attendance arithmetic for hourly/daily/full-week contracts. Leave/overtime valuation and partial-period/legal proration remain gated until an authorized policy is supplied.
- Payroll correction lifecycle and effective report/slip projections are implemented; the original posted run and slips remain immutable.
- Cheque print layouts, generic bank-statement allocations, search/pagination, multi-document settlement/reversal, working-day calendars and cash-flow forecast are implemented. Review any provider/bank-specific refinement separately.
- Compensation visibility and branch scoping remain separately permissioned; additional PII exposure requires a privacy review.

## NEXT ACTION

1. Finish implementation-only review of the tax outbox, cheque print layout, working-calendar, cash-flow and payroll-correction code; fix any issues found without running tests.
2. Keep live Tax Administration dispatch disabled until official current API/schema/signature documentation, legal mapping, authorized sandbox credentials and a verified provider are available.
3. Keep legal payroll tax/insurance rules and leave/overtime/partial-period valuation gated until reviewed authoritative source data and an approved policy are recorded.
4. Reconcile this branch with the one-commit-behind `development` base only through the coordinator's integration process; do not merge from this workstream.
5. At the final stage, run the full SQLite/MySQL migration, test, rollback/reapply, formatter, static-analysis, dependency/security and workflow matrix, then fix failures and repeat.


## New implementation checkpoint — payroll corrections, working calendars and liquidity

- Current implementation head: `969bd59b3dd33ebf0532ae27c8bf829e0d02374e` (refresh before the next checkpoint).
- `PayrollRunCorrectionService` supports draft, submit, approve, reject, maker-only cancellation and posting. Corrections are per-slip balanced, use active accounts from the effective journal, preserve encrypted before/after snapshots, enforce independent submitter/reviewer and separate finance permission for posting.
- Posted corrections reverse the effective journal and post a balanced replacement in the same transaction. The original run and issued payslips are untouched; reports and slip detail calculate the effective corrected amounts from posted correction lines.
- Database triggers make correction lines append-only and constrain status changes; cancellation reason/actor/time are retained. Rollback migrations restore the prior trigger definition.
- Workspace working calendars support ISO weekdays, dated non-working overrides and exceptional working days. Event history is append-only and exposes actor, time and before/after values. No country-specific official holidays are inferred.
- Cheque maturity adjusts non-working due dates to the following working day. The cash-flow forecast projects up to 180 days, nets active linked cheques from the residual document balance to avoid double counting, flags currency/branch link mismatches, keeps every currency separate and displays opening/projected bank balances.
- Financial analytics and aging projections are branch-scoped; warnings avoid disclosing a linked document reference outside the viewer's branch scope.
- Cheque print-layout settings, general bank-statement allocation, register search/pagination and CSV export are available in the branch.

## Explicit non-claims and final gates

- The Tax outbox and invoice snapshots are internal/Sandbox persistence only; no external request is sent and no accepted/submitted state is asserted.
- No current statutory tax/insurance amount has been independently verified in this workstream. Sample/test rates must not be treated as production law.
- Holiday-aware projection uses workspace-configured calendars. A default all-days-working policy applies until a workspace admin configures working days; official holiday lists are not guessed.
- The current estimate reflects implemented code, not production certification. The final validation matrix and actual local WAMP migration/application verification remain outstanding.


## Live continuation checkpoint — 2026-12-06

- Branch head at this checkpoint: `549dd9f4133dc9918fffce9fe7a0e29427e7ffc6`.
- Current `development` head observed: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`; comparison reports 565 commits ahead and 1 behind. The unrelated development-only change remains excluded; coordinator-only integration rule remains in force.
- `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`; no change to `main`, `development`, or any other workstream.
- Implementation review found a concrete cheque-reminder worker defect: the initial reminder query omitted `reminders.cheque_id`, although the locked re-check uses it. Added the missing selected column in commit `549dd9f4133dc9918fffce9fe7a0e29427e7ffc6`. This is a focused correctness fix; no test suite was run because the requested order is implementation first, final validation last.
- Latest observed Actions runs on the prior head `07facd0aaf3b8e10fc4d9073b250f4c652fff170` (`operations-mysql`, `tests`, `payment-gateway`, `security-audit`) were still in progress at inspection. No run was returned for the new fix commit yet; do not claim validation.
- Current implementation estimate remains approximately 86% overall: payroll 96%, tax invoices 55%, cheques 98%, weighted maturity/liquidity 96%. These are implementation estimates, not release readiness.
- Next: continue implementation-only review of the remaining tax outbox/profile and payroll correction lifecycle, cheque bank allocation/reversal and working-calendar/cash-flow paths. Preserve fail-closed legal/provider gates. Run the full validation matrix only after implementation review is complete.


## Additional implementation checkpoint — 2026-12-06

- Branch-isolation review of the tax-invoice index found that branch-scoped users could see metadata for workspace-wide outbox snapshots even though the detail and download endpoints already denied those records. The index now filters outbox rows to the caller's authorized branch IDs, matching detail/download access.
- Shared workspace-level taxpayer identifiers, terminal IDs and economic codes are now masked in the branch-scoped profile DTO. Masking fully conceals short values rather than accidentally exposing them through a last-four-character suffix. Branch-specific profiles remain visible within the caller's authorized branch scope.
- Commits: `088728ce07272cdb86a090bea4cebcc88581331a` and `01381f49fe38dd4d600204052c6bca7e1d5e4d85`.
- This is implementation/security work only. Final tests, static analysis and CI validation remain intentionally deferred until the remaining implementation review is complete.


- A migration review found and corrected database-driver-specific trigger definitions in `2026_12_05_302000_enforce_payroll_correction_immutability.php`: removed duplicate SQLite-only trigger DDL from the MySQL path and added the missing line UPDATE/DELETE immutability triggers to SQLite. Commit: `cd7d49cba78e483299bf2ab5ed5e59dcaa6f4bce`.
- The migration rollback chain was reviewed across migrations 302–304: 303 restores the 302 transition guard on rollback; 304 restores the 303 guard after dropping cancellation fields. Runtime migration validation remains deferred to the final test phase.


## Continuation status — 2026-12-06

- Current branch head: `577f2da13a87a1fa58a217ec63da8a026eb3f946`.
- Current observed `development`: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`; comparison is 579 commits ahead / 1 behind. The divergent development-only commit remains intentionally excluded.
- Current observed `main`: `b76c84292493a9a5f5baa17396952be5247ae864`; unchanged by this workstream.
- PR #62 remains open, Draft, unmerged, and targeted at `development`.
- Implementation/security commits in this continuation: `549dd9f` (reminder query), `088728c` and `01381f4` (tax branch isolation and identifier masking), `cd7d49c` (MySQL/SQLite correction immutability triggers), plus their documentation commits.
- Comprehensive test execution remains deferred until the implementation phase is complete, as requested.


- Latest branch security review also added branch authorization to sale/receipt-derived financial records, payable posting and payment, receivable collection, balance-item creation/listing, and financial analytics. These changes prevent branch-scoped users from reading or mutating workspace-wide or another branch's financial documents. Relevant commits include `e5ba261`, `7bfc9b4`, `6edda15`, and `577f2da`.

### Latest concurrency hardening

- Cheque-book number ranges are protected by a workspace-row lock during creation, serializing concurrent overlap checks so simultaneous requests cannot create overlapping active ranges.


## Implementation continuation — 2026-12-06 (assistant-1)

- Commit `1a11f14f60e8b558b662e710821f11ce24ed88e7`: cheque aging now derives the report date and 7/30-day boundaries from the organization's configured timezone, rather than the application/server timezone. Weighted maturity dates use the same organization timezone. This prevents a date-boundary mismatch for organizations whose local date differs from the server date.
- This is an implementation-only correction. No test, formatter, static-analysis, migration, or CI result is claimed for this commit; the comprehensive validation phase remains deferred as requested.
- The latest reviewed branch head before this fix was `b5c3fbffe5f90b9d674c8b5419a003c2448b8b07`; refresh the branch head and development comparison before the next checkpoint.
- Continued review covered the tax outbox's encrypted/idempotent internal snapshot flow, branch profile access and download gates, cheque print layout validation/schema, workspace working-calendar authorization and append-only history, and payroll correction maker/checker/posting lifecycle. External Tax Administration dispatch remains disabled pending authoritative provider/API and sandbox evidence.
- Next implementation review: inspect the remaining cheque allocation/reversal and print-rendering paths, then audit payroll/tax UI completeness and document any legal/provider gates without substituting sample values for official rules.


- Follow-up timezone hardening commit `ea347eebec5172de2ed045c877f30721d37f2fd5`: cheque reminder page's "today" value and rejection of past reminder dates now use the organization's configured timezone, matching the aging report and the financial forecast. This avoids inconsistent reminder eligibility around local midnight.


- Reminder delivery worker timezone correction: commits `9883715ac5e3e78d4eeab0facaf0f1e7d786b6c1` and `365bf8fc90855c53da01b4d500b7e6b3bad0f162`. Candidate reminders are streamed in date order across the one-day UTC lookahead needed for UTC+14 workspaces, then filtered against each workspace's local date before delivery. This avoids early/late notifications near midnight and avoids loading the entire candidate set into memory. Validation remains deferred to the final phase.

- The reminder worker's candidate lookahead boundary is explicitly UTC (commit `8fe0a036193c9e03ed51bb8fc9c4c16b2fa439ed`), so the broad candidate window is independent of the PHP application's configured timezone; each row is still filtered by the organization's local date.

- Defense-in-depth tax profile authorization commit `482b6b52390a08044962a4d2cdf84f10dfddadc9`: the outbox queue service now permits fallback to a workspace-wide tax profile only for owner/admin roles. Branch-scoped members must have a branch-specific ready-for-sandbox profile even if the service is invoked outside the current sales-snapshot path.

## Current implementation and validation checkpoint — 2026-12-06

- Latest code-validation commit: `54f4344c91bada0effe2cbd4473509d344bb2ca1`. The only later change, if any, must be documented separately; this checkpoint is authoritative for the code tested below.
- New payroll authorization hardening: `e0ad78f` authorizes `payroll.manage` before looking up caller-supplied period or time-entry IDs in both create and approve flows. Regression coverage confirms a view-only member is rejected before either lookup.
- New tax snapshot integrity hardening: `7c00965` verifies that the posted sales order, its financial receivable and its Ledger journal entry refer to the same sale, branch, currency and amounts (including base-currency total). A mismatched Ledger link fails closed.
- Regression test: `c20a548` adds `tests/Feature/Tax/SalesTaxInvoiceSnapshotTest.php`, which proves that a sale cannot build a tax snapshot using another sale's Ledger entry.
- CI coverage: `54f4344` adds both new security regressions to the SQLite workflow matrix.

### Final CI results for the tested code commit

All four GitHub Actions workflows completed successfully on `54f4344`:

| Workflow | Result |
|---|---|
| `tests` | Success |
| `operations-mysql` | Success |
| `payment-gateway` | Success |
| `security-audit` | Success |

- MySQL 8.4: 576 passed, 1 skipped, 4,263 assertions. Migration, full Laravel suite and migration rollback/reapply all succeeded.
- SQLite: focused purchase-receipt, cheque-timezone, payroll-authorization and tax-snapshot regression tests passed; migration rollback/reapply succeeded.
- Quality workflow: static checks, frontend contract tests and production frontend build succeeded.
- Payment gateway: 25 passed, 141 assertions.
- Dependency audit: successful; npm audit reported zero vulnerabilities.
- These results are remote CI results, not a local WAMP run.

### Current branch and PR state

- Branch: `assistant-1-payroll-tax-banking`; tested code HEAD: `54f4344c91bada0effe2cbd4473509d344bb2ca1`.
- PR #62 is open, marked ready for review (not Draft), targets `development`, and GitHub reports it mergeable.
- Latest comparison: 631 commits ahead, 0 behind; 124 changed files. This is a large accumulated branch delta and requires coordinator review of the complete PR diff before merge.
- `development` remains `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`; `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`. Neither branch was changed or merged by this workstream.

### Remaining external and owner-only gates

1. Tax Administration: current official API/schema/signature documentation, permitted integration contract, authorized Sandbox credentials and provider access have not been independently established. The provider remains `unconfigured`; live dispatch, acceptance and polling remain disabled rather than simulated.
2. Statutory payroll: current effective tax/insurance rules and approved leave/overtime/partial-period valuation policy still require authoritative source data and approval. The calculation engine remains versioned and fail-closed; no sample rate is promoted to production.
3. Local acceptance: final WAMP/MySQL execution and browser walkthrough must be performed on the user's machine. Remote CI cannot validate local environment-specific configuration.

The internal code and automated CI validation are complete for the tested commit. This does not certify external Tax Administration connectivity, statutory calculations or local WAMP acceptance. Integration remains coordinator-owned; this workstream does not merge into `development` or modify `main`.

## Non-Moadian implementation continuation — 2026-12-07 (assistant-1)

### Completed implementation changes

- 5036a02cfe117e1cca3b9636d3e560a924c18873 — bank CSV parsing now passes an explicit empty escape argument to fgetcsv, avoiding PHP 8.4's deprecated implicit escape behavior and matching RFC-style doubled-quote parsing.
- 108c7f676ac87f896bc61aa4e1df2e9d52f535bc — bank statement imports now preserve multiple identical-looking rows inside one CSV. The first occurrence retains the historical fingerprint; later occurrences use deterministic per-file ordinal fingerprints, so identical legitimate rows are not collapsed by the workspace fingerprint unique key.
- 78280cad2e45aa6599dc8a4b570a7049985a8084 — account and status filters in the bank reconciliation page now have explicit accessible names for assistive technology.
- 3d676bb07085fe205b861757883282f8c04916f7 and eb4bfb9d5d52e4c663cb0b58fb15170761ed1493 — payroll report grouped totals and per-currency totals now use the integer-backed Decimal helper, with correction lines read per bounded 500-slip batch. This avoids SQLite DECIMAL-affinity floating-point aggregation artifacts while retaining finalized-only reporting and posted-correction treatment.

### Validation policy for this continuation

- Per the user's explicit direction, executable tests, migrations, formatter, static analysis, production build and validation workflows are postponed until the final implementation stage.
- No test result, lint result, migration result, build result, or CI-green claim is made for these commits.
- The mission branch was removed from the direct push filters of the tests, operations-mysql and security-audit workflows so subsequent implementation commits do not automatically start validation before the agreed final stage. Earlier runs that were already triggered before the policy change are not evidence for the current HEAD.
- The current extension-workstreams progress estimate remains 87%. The recent changes are correctness and compatibility hardening, not a basis for claiming the workstream complete.

### External legal evidence remains blocked

- A post-1405 reference was found in the official Tamin Media Telegram channel, linking to news.tamin.ir/News/Item/197732 and the circular download URL https://tamin.ir/news/item/197716. Both issuing-authority URLs were inaccessible from the current research environment.
- Secondary copies report current 1405 wage and insurance values, but those were not activated or copied into statutory calculation defaults without the actual issuing-authority documents and effective annexes.
- 1405 income-tax, social-insurance, fixed-wage schedules, and the approved attendance/leave/overtime/partial-period policies remain release gates. The statutory engine must remain fail-closed where approved values are absent.

### Branch and merge boundaries

- All implementation commits remain on assistant-1-compliance-operations.
- main and development were not changed. No rebase, merge, force-push, PR retargeting or branch deletion was performed.
- PR #70 remains Draft/open/unmerged. The accumulated branch divergence still requires coordinator review before any integration.
- Self-TSP remains deferred by the higher-priority Assistant 1 assignment and must not be enabled as part of this non-Moadian continuation.

### CURRENT NEXT ACTION

1. Continue static review of bank import reconciliation, payroll reports/disbursements, cheque reminders/print/export, queue recovery and branch-scoped privacy.
2. Finish the non-Moadian UI accessibility, RTL, responsive and data-minimization review without changing the existing finance workflows unnecessarily.
3. Keep statutory values and policies inactive until authoritative source documents and owner approval are available.
4. Freeze implementation, then run the requested complete SQLite/MySQL, PHPUnit, static-analysis, frontend-build and dependency/security validation as one final phase. Resolve and re-run every failure before reporting completion.
5. Keep PR #70 Draft and hand the branch diff to the coordinator for explicit reconciliation; do not merge or alter main/development.
## Further non-Moadian hardening — 2026-12-07 UTC

- 7ff712a5340d5eb4f27859db1fb7001451bf7f8b — cheque-aging CSV export now neutralizes formula-like text cells before writing the CSV. Strict numeric literals (including negative offsets) remain numeric; untrusted text with a formula prefix is exported as text.
- The exact payroll report aggregation from 3d676bb07085fe205b861757883282f8c04916f7 and eb4bfb9d5d52e4c663cb0b58fb15170761ed1493 was statically re-opened. The output shape remains aligned with the report page contract: dimension type/ID/name, currency, slip count, distinct employee count, and all six monetary totals; currency totals use the same exact aggregation path.
- Existing bank CSV and cash-flow CSV export code paths were reviewed. The cash-flow export already neutralizes formula-like text; the cheque-aging export now follows the same protection.
- No executable checks were run. The user's instruction remains to defer tests and all final validation until implementation freeze.
## Precision, reminder-isolation and CI scheduling continuation — 2026-12-07 UTC

- 97ba6facca0116d0c8c8ef6a49d0e0d5ddcd5d0e — payroll slip detail now reads posted correction lines once and calculates their effective totals with Decimal, matching the payroll report's four-place arithmetic. The displayed correction timestamps use the Workspace timezone.
- 9784c4362dd82237c06633990ff655672245e29c — trial balance and period account summaries now stream ledger lines in 500-row batches and calculate debit, credit and normal-side balances with Decimal instead of SQLite floating SUM results.
- 82014d380ab344baa4f54456174e7d8ff4a16954 and 2e3117cff9b1bbcdea3c0df9a0a25e4c5d3a1ca2 — cheque reminder delivery, listing, inbox access and completion/cancellation now fail closed when a reminder's branch no longer matches its cheque. The delivery worker records cancellation history and does not issue cross-branch notifications.
- 9578ce108e94642c44e1d51d4dece6292c9db7f6 — cheque aging bucket amounts and weighted-maturity monetary totals now use Decimal accumulation over cursors. The weighted day-offset itself continues to use database date/weighted-average arithmetic and remains a final-validation precision checkpoint.
- d652b805f532fc658273306a3c646f6ee04d26e1, 011caf4bb2ec15d172f90a158a4978c5f77e922c, f2ce9e83b478224fc141a88f5ad2a82c2575f6a5 — tests, MySQL operations and security-audit workflows no longer start on mission-branch pushes; their pull-request jobs skip Draft PRs and include ready_for_review so validation can resume after implementation freeze.
- No executable tests, migrations, formatter, static analysis or production build have been run for these implementation commits, by explicit request. This is not a passing-validation claim.
- The latest implementation checkpoint is the branch tip recorded with this documentation commit. main and development remain untouched; PR #70 remains Draft/open/unmerged and coordinator reconciliation is still required.

### NEXT ACTION

Continue static implementation review of payroll disbursement and corrections, cheque settlement/reversal/print boundaries, bank reconciliation and cash-flow paths. Keep official statutory rules fail-closed. Defer all test suites and CI until implementation freeze, then execute the complete validation matrix and resolve every failure.
## Payroll ledger precision continuation — 2026-12-07 UTC

- 28080c4c6c492fc2322ef842a1e8805941c71010 — payroll ledger posting now accumulates deduction-component totals with Decimal over a cursor, replacing a SQLite-sensitive SUM(amount). Required deduction account mappings are derived from exact positive totals.
- The remaining SQL SUM expressions in the financial cash-account subqueries group payment rows by journal entry/account; each payment is written with its own journal entry and reversal reference. The operational balance output itself is accumulated row-by-row with Decimal. This was reviewed as a distinct case from broad account/report aggregation.
- Cheque weighted maturity still uses the database's weighted day-offset expression; monetary totals returned by the aging report are now separately accumulated exactly. The weighted-day calculation remains explicitly unvalidated until final cross-driver checks.
- No tests or executable validation have been run.
## Final implementation continuation before validation freeze — 2026-12-07 UTC

- 01239aad24f6b580b1fe8da7306d965c635649ab — marking a cheque reminder inbox item read now also applies payroll compensation visibility, not only recipient and branch scoping.
- 0be2501c0db20a30b37df13a470d1fda1d6851a5 — cheque reminder delivery now checks for linked payroll payables (primary and allocated) before creating inbox notifications. Members must have payroll view and compensation permissions plus access to every salary-linked branch; otherwise no payroll-linked notification is created.
- ad318f95ec88a9fce1286c404115ed89a2604611 — payroll section selectors now expose explicit accessible button states and `aria-controls`/`aria-labelledby` relationships to their panels.
- d147d75f5df5eb1cb6cecb8078a5b7cd455fad99 — weighted maturity rows retain deterministic direction/currency ordering after cursor accumulation.
- ae97e2750761a1c173f7d08d3ad5a6a22ff5e0a5 — cheque-aging CSV formula protection now handles Unicode whitespace and formula prefixes while preserving strict negative numeric values.
- 0e4fd1c36a6724b57b8a86ffc48bd0ccd1da252b — payroll correction event timestamps are interpreted in the application's storage timezone and converted to the Workspace timezone for display.
- c6c7ba59c36bd4f163f3003e2cc396648b41a83d and f3c72cd8f9d1214302707c719610f7b2f17f542b — payment-gateway PR validation skips Draft PRs until ready_for_review; the backup-restore rehearsal no longer runs automatically on this mission branch.
- Earlier workflow runs `tests`, `operations-mysql` and `security-audit` failed on older SHAs before this defer policy was put in place. They remain explicitly untriaged and must be investigated in the final validation stage; no failure is counted as a pass.
- No test, build, formatter, static analysis, migration, or CI execution has been run for current HEAD. All such work remains deferred to implementation freeze.

### NEXT ACTION

Continue completing the assigned non-Moadian implementation scope, then freeze changes. At freeze, run the full SQLite and MySQL suites, static/format checks, frontend contracts/build, backup rehearsal and all security/dependency workflows. Triage the three earlier failed workflow runs as well as any new failures, repeat until clean, and do not merge/rebase this divergent PR without coordinator review.
## Explicit test-stage enforcement — 2026-12-07 UTC

- e315d766bd5e08f09dc8eb0fdf787a136ba50732 — removed `assistant-1-compliance-operations` from the automatic Push branches of `assistant1-non-moadian-review`. The non-Moadian SQLite/MySQL feature suite can now run only by explicit `workflow_dispatch` or a separately approved verification branch.
- One `assistant1-non-moadian-review` run had already started on older SHA `0be2501c0db20a30b37df13a470d1fda1d6851a5` before the trigger was removed. It cannot be stopped through the available GitHub actions controls. It is not validation evidence for the current branch tip and will be reported separately if it completes.
- All automatic mission-branch test triggers are now removed or gated: tests, MySQL operations, security audit, payment gateway, backup/restore rehearsal and the Assistant 1 non-Moadian suite.
- No new test command has been manually or directly launched during this continuation.
## Official 1405 Social Security source located — 2026-12-07 UTC

- The official Social Security Organization portal page is now confirmed accessible: `https://tamin.ir/news/item/197716`, article code 197716, published 1405/02/08 and updated 1405/02/10. It lists the principal wage-base circular and two official attachments.
- Official attachment `https://tamin.ir/file/file/726824` is a 207-page fixed daily wage table. Its values are activity/occupation-specific and in some rows distinguish cities by population; it must not be used as a general employee wage table.
- Official attachment `https://tamin.ir/file/file/726823` is a 17-page guide/index mapping activities to fixed-wage schedules. It confirms the listed activities are a scoped subset, not a universal rule.
- The principal circular attachment `https://tamin.ir/file/file/726293` is linked by the official page but remains unreadable from the current research tool. The Ministry of Labour general wage circular and official 1405 salary-tax instructions still need authoritative full-text retrieval and independent interpretation.
- `docs/payroll/statutory-rules.md` now records the official publication trail and scope caveats. No wage, tax, insurance or activity-specific amount has been activated or copied into application defaults. Leave, overtime, night-work and partial-period policies remain fail-closed pending full sources and owner approval.
- Official portal evidence: `https://tamin.ir/news/item/197716`; attachments: `726824` and `726823` under `tamin.ir/file/file/`.
## Exact cheque weighted-maturity arithmetic — 2026-12-07 UTC

- d9b319feff8c659583922d9f38b10a67ab67cdcf adds `Decimal::divideRoundHalfUpToInteger`, which divides the underlying scaled integer digits and uses the exact remainder for half-up rounding without a four-decimal intermediate.
- fc56a9a9e959675c0cd0d45b44f197dfc3741728 replaces the remaining SQL weighted `SUM(amount * day_offset) / SUM(amount)` calculation with cursor-based Decimal accumulation of both monetary totals and weighted products. The final day offset is derived using exact integer division; rows remain grouped and ordered by direction/currency.
- Cheque aging now has no SQL monetary `SUM()` dependency in either bucket totals or weighted maturity totals. Cross-driver execution and edge cases (negative offsets, exact half-day, and close-to-half values) remain in the final test stage.
- No tests were run for these commits.
## Bank reconciliation accessibility and external reminder privacy — 2026-12-07 UTC

- 632ba4f64a4fe84a00fa77533825ef692d45e375 — repeated bank reconciliation actions now expose transaction-specific accessible names; match and restore controls explicitly declare button type to prevent accidental form submission.
- bc4efd338e2417ed456eeaf5e4cc9fb9f948c5aa — the scheduled customer-facing financial due-reminder worker now excludes payroll-slip-linked payables. Salary obligations are not eligible for generic supplier SMS/webhook due reminders, preventing payroll-related documents from entering the external notification path.
- No test, build, lint, migration or workflow was executed for these changes. They remain part of the final validation matrix.
## Owner approval gate for statutory activation — 2026-12-07 UTC

- 4108500a87a6d39f9967f9b230efa5f4d9f7f4df — statutory payroll rule activation now requires the reviewing actor to be an active `owner` member of the same tenant/workspace, in addition to the existing independent-reviewer check, permission gate, source-authority metadata, HTTPS official-host allowlist and non-overlapping effective dates. The creator cannot approve their own rule set.
- This makes the configured source metadata an evidence pointer rather than treating a URL or ordinary payroll-manager review as sufficient owner approval. Actual legal interpretation and source inspection remain the owner's responsibility; no 1405 rate has been activated.
- Tests remain deferred; final validation must cover owner success, non-owner rejection, creator rejection and cross-workspace membership rejection.

## Final review round: bank reconciliation, payroll corrections and worker recovery — 2026-12-07 UTC

- **Bank reconciliation:** reviewed CSV import, direct one-to-one matching, split allocations, ignored-row restore, payment-based matching, cheque links, branch access and organization-local date/currency comparison. The bank transaction table already has a tenant/workspace-scoped unique key on `matched_ledger_entry_id`; allocation rows also have a tenant/workspace-scoped unique key on `journal_entry_id` and immutable update/delete triggers. No redundant migration was added. Added a feature regression covering direct-match uniqueness at the database boundary (`tests/Feature/Financial/BankReconciliationTest.php`).
- **Payroll correction lifecycle:** reviewed maker-owned drafts, independent reviewer approval, workspace/branch and finance permissions, exact balanced per-slip deltas, encrypted snapshots, atomic reversal plus replacement-journal posting, correction history, and protection against changing a salary payable after payment or while an outgoing cheque remains open. Existing feature coverage in `tests/Feature/Payroll/WorkspacePayrollAccessTest.php` exercises correction access, posted adjustments to open salary payables and the payment-blocking path.
- **Payroll disbursement:** period locking is transactional and restricted to full-workspace payroll managers; each payslip payable is idempotent and linked to its effective replacement journal, corrected net amounts are aggregated using Decimal arithmetic, and the control liability account must equal the payslip net total. Existing `CalculatePayrollRunTest` coverage checks that period locking produces the expected payslip payable and audit event. Generic supplier reminders continue to exclude salary payables.
- **Payroll payment:** the payable payment service locks the salary payable and selected cash/bank account, enforces payroll compensation branch visibility, validates remaining amount/currency/account branch, and uses an idempotency hash before posting. Salary payables do not trigger supplier SMS or expose employee details in the supplier notification path.
- **Queue and recovery:** reviewed database/Redis/Beanstalkd reservation defaults (3900 seconds against 3600-second import/export timeouts), after-commit dispatch, import/export fencing tokens and lease renewal, SMS/webhook/report retry handling, stale-worker recovery and the complete scheduler declarations. Added unique-job guards for active SMS (4500-second lock), webhook (7200-second lock) and SMS delivery-report (4500-second lock) jobs to suppress repeat recovery dispatches. Added a queue regression asserting same-record dispatch deduplication while distinct records remain independently queueable.
- **Operational caveats:** the repository configuration alone does not prove a live WAMP/production worker, one-minute scheduler, Supervisor/Task Scheduler service, shared multi-node cache or external queue broker is running. The `failover` connection's `deferred` fallback is not a durable secondary queue; the runbook now explicitly warns not to treat it as durable failover for financial/payroll work.
- **Validation state:** regression tests were added but **not executed**, in accordance with the instruction to defer all tests until the final validation stage. No build, lint, migration, security audit or workflow was run during this review pass. Final test matrix and owner-side WAMP/browser acceptance remain outstanding.


## Payroll payment webhook privacy and retry idempotency — 2026-12-07 UTC

- A deeper pass of `FinancialDocumentService::payPayable` found that SMS notifications were already supplier-only, but the generic `financial.payable.payment_recorded` webhook was queued unconditionally. A workspace endpoint subscribed to supplier payments could therefore receive aggregate salary payment amounts even though the payroll payable has no supplier party.
- The webhook dispatch is now guarded by the same non-null supplier-party condition as supplier SMS. Payroll payment remains in the internal ledger/payable/audit history and is not published as a supplier payment event.
- Added a feature regression to `WorkspacePayrollAccessTest` that creates posted payroll liabilities, subscribes a webhook endpoint to the generic supplier-payment event, records a payroll payment and asserts that no webhook delivery is created.
- The payables UI now retains the idempotency key for an identical payment payload after an ambiguous request failure. Editing the amount, account, exchange rate or note produces a different key; a confirmed success clears the cached keys for that payable. This makes a user retry reuse the original server-side idempotency record instead of accidentally creating another partial payroll/supplier payment.
- Validation is deferred to the final validation stage. The new feature test, TypeScript, formatter, build and CI have not been run; no success is claimed.


## Import/export recovery fencing for superseded queue failures — 2026-12-07 UTC

- A race was identified in the recovery lifecycle: after a stale worker lease was cleared and a replacement job was queued, the old job's terminal `failed()` callback could run before the replacement claimed the row. Because the row had a null processing token during that interval, the old callback could mark the recovered import/export as failed.
- Import processing now claims a fresh lease before resolving job context; failures in context resolution fail only that exact token. Queue failure hooks without a token cannot invalidate a row carrying the explicit recovery marker. Claiming a replacement lease clears the marker.
- Export failure hooks now ignore the two explicit recovery-marker states until the replacement worker claims the export and clears the marker.
- The integration-recovery command writes the shared import recovery marker before dispatching the replacement job.
- Added regression coverage for both import and export: simulate the old terminal failure hook after recovery, assert the row remains queued/processing, then run the replacement worker and assert completion.
- The tests are authored but intentionally not executed before implementation freeze. Final SQLite/MySQL execution and all related queue CI checks remain outstanding.


## Bank reconciliation, cheque forecasting, and backup/restore review checkpoint — 2026-12-07 UTC

- Re-reviewed the bank statement CSV intake and reconciliation paths: tenant/workspace/account/branch scoping, organization-local transaction dates, account-currency validation, bounded CSV row count, deterministic row fingerprinting and duplicate-safe insertion are present. Direct matching locks the imported transaction and ledger entry and prevents reuse; multi-allocation requires 2–20 unique entries whose exact Decimal sum equals the imported amount; cheque reconciliation validates the settlement journal allocations and amount before matching.
- Existing regression coverage is present in `BankReconciliationTest` and `ChequeManagementTest` for repeated imports, exact allocation totals, one-to-one ledger matching, ignored-row restore, cheque settlement, bank matching, and cheque event history. These suites were not run in this review pass.
- Re-reviewed the 180-day cash-flow forecast: amounts remain grouped per currency with no automatic FX conversion; open linked cheques reduce the related document residual; unlinked cheques are surfaced as issues; currency/branch mismatches and over-covered documents are surfaced rather than silently netted; working-day and workspace holiday overrides are applied; branch and payroll compensation visibility scopes are carried into documents and cheque coverage.
- Re-reviewed cheque lifecycle and reminder delivery: status transitions are constrained by direction, reminder creation re-checks branch and payroll access under row locks, delivery rechecks cheque status and branch linkage, duplicate inbox inserts are ignored, recipient branch scope is honored, and salary-linked reminders require payroll compensation permissions.
- Backup restore runbook hardening: the restore instructions now read the original verified backup directly from encrypted, access-controlled storage and no longer create a second plaintext dump copy under the system drive. The script requires a whitespace-free source path for the interactive MySQL `source` command; the original backup is not moved, rewritten or deleted. This edit is documentation-only and has not been executed on the owner's WAMP host.
- Concurrent queue follow-up commits preserved on this branch:
  - `aab4a73acb9dfb08e592d88f4f53065dc6c6b6ad` — separate 15-minute stale sending/orphaned queued thresholds from the 80-minute SMS retrying recovery threshold, preserving Laravel backoff and the 4,500-second unique-job lock.
  - `473115551ae9fbe0dc7a0f76755a9eba54232942` — test coverage for stale versus fresh retrying SMS recovery.
  - `6ac69b441d8616a16cea722e8727629ed8025637` — operations runbook clarification.
- Current cumulative hardening on this continuation also includes salary payment webhook privacy, retry-key reuse in the payables UI, and recovery fencing for superseded import/export queue failure callbacks (see preceding sections).
- Validation state remains unchanged: comprehensive tests, migrations, formatter, static checks, TypeScript, build, current-head CI and owner-host restore rehearsal are **not run** in this implementation phase. No current-HEAD success is claimed.


## Durable payroll payment retry key and contract coverage — 2026-12-07 UTC

- Extended the payable payment retry guard beyond component memory: the browser session now retains the idempotency key across reloads for the same payable and exactly the same payment payload. A SHA-256 fingerprint is stored alongside the random key; raw amount, exchange rate, note and the serialized payload are not written to session storage.
- A changed payment payload produces a different fingerprint and key. A confirmed successful response clears the in-memory and session entry. Where Web Crypto or session storage is unavailable, the component falls back to in-memory retry protection and does not fail the payment flow.
- Added `tests/Frontend/Financial/payables-contract.test.mjs` to assert the cross-reload idempotency contract and the payroll-to-supplier-webhook isolation guard. Added the new test file to `npm run test:frontend:contracts`.
- Commits:
  - `fcade05c2856db308f65f2bf53e9350635ef8a27` — persist payment retry key across page reloads.
  - `5d1a74753b51fbf68d6e4ab733663dd64bdb2978` — add payable frontend contract tests.
  - `2e1688e5b0c5141cb9c331707fc2deeebf518c6c` — include the contract in the frontend test script.
- These tests are authored but not executed. TypeScript, frontend contract suite, formatting and production build are still reserved for final validation.
