# Assistant 1 — Payroll, Tax Invoices, Cheques and Weighted Maturity

## Mission and branch rules

The complete specialist mission was received on 2026-12-04. All requested payroll, Iran Tax Administration e-invoice, cheque/checkbook and weighted-maturity requirements remain in scope.

- Repository: \`moeinmehrabanstarboy/lenya-ci-public\`
- Working branch: \`assistant-1-payroll-tax-banking\`
- Integration target: \`development\`; only the coordinator may merge
- PR #62: Draft, open and unmerged
- Latest observed development: 7eb2e93f94b959acce905d9d2f8a082d5eddf240
- Last compared branch head: ea09ac249be07db8b177b3dae76c45ee02c93f23
- Last branch comparison: 93 commits ahead and 0 behind development
- No changes were made to \`main\`, \`development\` or another assistant's branch. No branch was deleted or force-pushed.

## Progress checkpoint

Progress is an implementation estimate, not a claim that the module is production-ready.

| Workstream | Estimated progress | Implemented and still missing |
|---|---:|---|
| Payroll, tax and insurance | 56% | Personnel and contract foundation, versioned tax/insurance rule sets, progressive calculation engine, monthly run calculation, draft payslips, approval, ledger posting, period lock, first RTL UI and separated compensation visibility are implemented. Attendance/leave and overtime sources, a persisted reusable component catalogue in the current branch, non-monthly proration, official Iranian statutory rule verification, contract revisions/termination, retroactive corrections, cost reports and full payslip/report workflow remain outstanding. |
| Tax Administration electronic invoices | 0% | No invoice aggregate, taxpayer/branch profile, official adapter, outbox, sandbox implementation or delivery lifecycle is committed yet. |
| Cheques and cheque books | 0% | No cheque/checkbook aggregate or state machine is committed yet. |
| Weighted maturity and liquidity | 0% | No rasing calculator or liquidity report is committed yet. |
| Overall mission | 14% | Equal weighting across the four requested workstreams; implementation progress remains concentrated in the payroll slice. |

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

Employee creation validates workspace/branch/cost-center scope, membership and permission, uniqueness and PII-safe Audit. Contracts are created as Draft; activation checks the employee and contract scope and prevents overlapping active contracts. Exact currency precision is enforced without silent rounding.

Contract revision/termination and immutable prior-contract history are not yet implemented.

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

The current complete calculation path is restricted to monthly periods and monthly contracts. Weekly/daily/hourly contracts and attendance/leave proration fail closed until their rules and persisted input models exist.

Approval requires a fully calculated run and all expected payslips. Ledger posting occurs only through the shared \`PostFinancialJournalEntry\` service, after validating explicit Workspace-local active chart accounts, account classification, deduction mappings, base currency and balanced debits/credits. A deterministic idempotency key protects replay. Period locking requires every run to be posted, then locks runs/period and issues payslips. Approval, posting, calculation and lock operations have Audit events.

### Payroll UI and routes

- \`app/Http/Controllers/Workspaces/WorkspacePayrollController.php\`
- \`routes/payroll.php\` (included by \`routes/web.php\`)
- \`resources/js/pages/workspaces/payroll/index.tsx\`
- \`resources/js/pages/workspaces/payroll/slips/show.tsx\`

The RTL Inertia pages cover personnel/contracts, periods/runs, rule sets, approval, Ledger mapping, slip detail and browser printing. Data returned to the page is filtered by the actor's branch scope; sensitive employee identity fields are omitted. Contract salary and run totals are returned as null to users without the compensation permission and rendered as «محرمانه». Detailed payslip access requires payroll.compensation.view. The two TSX pages have been formatted with the repository's locked vp fmt formatter.

### HTTP authorization and privacy regression tests

- tests/Feature/Payroll/WorkspacePayrollAccessTest.php
- tests/Unit/Workspaces/WorkspacePermissionTest.php

The HTTP feature coverage creates two branches with payroll runs and payslips. A branch-scoped payroll.view role sees only its branch and receives no compensation amounts; direct payslip access is forbidden. A role explicitly granted payroll.compensation.view sees its branch amounts and payslip but cannot read another branch's payslip. A user with payroll management permission but no branch assignment cannot create a branch-scoped employee record. Assigned custom roles are treated as immutable because database triggers protect their definitions.

Not yet implemented: payroll analytics/report pages by workspace, branch and cost center, and historical correction/revision workflow with required reason and complete before/after history.

## Shared infrastructure and money rules

Reuse existing \`CurrentTenant\`, Workspace membership/permissions, \`Decimal\`, \`CurrencyPolicy\`, \`RecordAuditEvent\`, \`FinancialAccount\`, \`FinancialChartAccount\`, \`PostFinancialJournalEntry\`, \`LedgerEntry/LedgerLine\`, cost centers and bank reconciliation.

Never write directly to Ledger entry/line tables. Posted journal entries are immutable; corrections require reversal/replacement. Amounts must remain decimal strings and currency groups must not be added together. No cheque feature may imply direct bank connectivity unless an approved bank API is actually integrated.

## Tax Administration integration gate

No live Tax Administration integration is implemented. Before production integration:

1. Verify the current official technical contract, schema version, signing/certificate requirements, test environment and permitted transport from the Tax Administration's own current documentation.
2. Keep the provider behind a versioned interface and use a deterministic Mock/sandbox implementation for automated tests.
3. Store private keys, certificates, tokens and credentials only in runtime Secret storage; never commit them or emit them in logs/Audit.
4. Implement an outbox/idempotency strategy, request/response history, tracking IDs, status polling, validation, retry policy and official correction/void rules.
5. Do not label an invoice as submitted/accepted until an authoritative response confirms that state.

Current research has not yet established a verified current official integration specification or authorized sandbox credentials. No third-party reproduction is being treated as an official specification.

## Cheques and weighted maturity: not started

No cheque or maturity implementation is present in this branch yet. Planned work must include:

- Cheque books with account ownership, number-range collision protection and unused-number controls.
- Received/issued cheque records with explicit beneficiary/issuer, amount, currency, dates, bank account, branch and custody.
- Explicit state transition service, append-only transition history and Audit; reject invalid transitions.
- Endorsement/transfer, clearing, return, void and partial settlement records; outstanding balance must be calculated from actual settlement allocations.
- Search, due reminders, received/payable/overdue/returned reports and configurable print layouts. Printing is not bank connectivity.
- Weighted maturity calculated separately by cheque direction and currency from a declared base date. For outstanding cheque amounts \(a_i\) and day offsets \(d_i\), the provisional formula is \(D = D_0 + \operatorname{round}(\sum a_i d_i / \sum a_i)\). The final implementation must document day-count and rounding policy, exclude settled/void/returned amounts appropriately, account for partial settlements, and must not apply holidays or calendar adjustments without a product decision.

## Validation and CI checkpoint

- Formatter workflow run for the payroll UI: \`47442251040\`, completed successfully; both Payroll TSX pages were formatted and committed as \`cef9ad8785d4a3a718874e706ed4e75b745d91a0\`.
- On the pre-format source commit \`d120217b5b97a39990a0ac5459a341227fa37578\`, \`security-audit\` and \`payment-gateway\` passed. The main test workflow failed only at the two-file Oxfmt check; PHP Pint, TypeScript lint/check and other earlier test stages passed. The MySQL 8.4 run was still in progress at that poll.
- The previous backend-only commit \`fd661969e022281f1cd7d204d58e5ad54b84be25\` had a green full workflow set, including MySQL 8.4; that result does not certify later UI commits.
- The temporary formatter workflow was restored for the final payroll UI format pass; formatter run 47459145197 completed successfully, and the temporary workflow was deleted again in ea09ac249be07db8b177b3dae76c45ee02c93f23. No additional workflow permission remains.
- CI on exact head ea09ac249be07db8b177b3dae76c45ee02c93f23: tests run 47459221571, security-audit run 47459221733, payment-gateway run 47459221606, and operations-mysql run 47459221735 were queued/in progress at the time of this checkpoint. The first SQLite purchase receipt integrity step completed successfully; remaining checks were still running.
- Local PHP/MySQL execution against the user's WAMP installation is not available in this session. No local execution is claimed.
- Local PHP/MySQL execution against the user's WAMP installation is not available in this session. No local execution is claimed.

## New privacy and authorization commits

- e1f07a7a524a26a382ea5f15a6b24213a072a187: separate compensation permission from basic payroll access and protect payslip detail.
- fcaec0ca2e66c7d268151d75ec1a084f2e4ee422: add compensation visibility to the custom role permission catalog and normalize dependencies.
- 3f5a787ced7516950df51f23b9d9263320b4a492: grant compensation visibility to built-in owner/admin roles.
- fe9be89dbc81d1d627ace9a886ddd6bb2cc8d36a: show confidential labels for hidden compensation fields in the Payroll UI.
- db1abfaca4dfb755f4e15344be83a25d30251503: centralize branch-aware compensation guards.
- 3adb75a710af142d61945ea33079b7b9c37bb5c8: add two-branch HTTP tests for privacy and payroll branch access.
- f4946599278e7e51ee86968c99d1f656bfaa86d0: verify admin and derived compensation permissions in unit tests.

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

- Current official tax and insurance documents and effective values still require verification and independent approval.
- Official current Tax Administration API contract, production provider and sandbox credentials are not confirmed.
- Payroll attendance/leave/workday/holiday rules and proration policy need a product decision; no inferred calendar behavior is applied.
- Payroll retroactive corrections and contract revision semantics need immutable reasoned history.
- Cheque partial settlement allocation rules, cheque transfer/endorsement rights, custody, FX rules and print layouts require product validation.
- HR privacy roles for detailed compensation and personal profile fields should be explicitly defined before exposing more information.

## NEXT ACTION

1. Finish reviewing all CI workflows on the exact latest branch head and correct any PHP/SQLite/MySQL 8.4, TypeScript, Oxfmt, frontend build or security failures.
2. Add payslip/report aggregation by workspace, branch and cost center, plus immutable retroactive run revisions with required reason and before/after Audit.
3. Implement persisted attendance/leave/overtime and component catalog/input lifecycle, then extend payroll beyond monthly contracts only after proration rules are explicit.
4. Verify current official Iranian tax/insurance documents before activating real rates; build the official Tax Administration adapter/Mock without committing secrets.
5. Implement cheque book/cheque lifecycle and partial settlements, then the documented currency-separated weighted-maturity calculator and liquidity reports.