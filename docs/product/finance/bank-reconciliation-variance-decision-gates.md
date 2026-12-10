# Bank Reconciliation Variance and Fee Handling — Approval Gates

**Status:** Policy proposal only; variance posting is not enabled by this document.  
**Current baseline:** exact automatic matching, review-only near-match suggestions, manual exact matching, split allocations, ignore/restore audit and direct-match unmatching with a reason.  
**Release rule:** a difference in amount, date, currency, direction, account or branch must not be silently accepted or posted as a fee. The existing exact-match fail-closed behavior remains active until owner approval and account mapping are recorded.

## 1. Verified existing behavior

The bank import path validates UTF-8 CSV content, required date/amount/currency fields, account currency, row bounds, amount precision and duplicate fingerprints. Exact automatic matching is limited to unique candidates. Potential near-matches are displayed as review suggestions only. Manual matching validates account, branch, currency, amount, direction and local date. One bank row can be allocated across several ledger entries; multiple bank rows can allocate to one ledger entry while respecting the immutable source-entry amount.

A direct match can now be unlinked only with a reason and audit record. Split allocations and cheque-settlement reconciliations are deliberately excluded from direct unmatching because their histories are append-only and must be corrected through a dedicated reversal/reallocation path.

No approved service-charge threshold, fee account, bank-charge tax rule, variance/write-off account or approval matrix has been inferred.

## 2. Variance classes — do not conflate

| Difference class | Example | Safe default |
|---|---|---|
| Bank service fee | Bank statement net receipt is less than gross receivable | Review only; no automatic expense or netting |
| Payment fee / acquiring commission | Settlement is net of processor fee | Reconcile gross, fee and net only after approved settlement evidence |
| Date/value-date difference | Statement settlement date differs from ledger event date | Candidate suggestion only; local-date rules must be explicit |
| Currency conversion | Statement amount differs because the bank settled in another currency | Block exact match; use approved FX snapshot and settlement policy |
| Amount mismatch / short payment | Customer pays less than invoice | Keep outstanding balance; no automatic write-off |
| Rounding residual | Small difference within currency precision | Use only an approved rounding policy and mapped account |
| Duplicate / reversal / chargeback | Repeated, reversed or disputed bank item | Quarantine for explicit investigation; never infer finality from description text |
| Wrong account/branch/direction | Similar amount but different cash account | Reject the match; a user must select the true source document |

## 3. Owner decisions required

| Gate | Decision required | Evidence | Status |
|---|---|---|---|
| Bank fee classification | Define fee, acquiring commission, tax, chargeback, reversal and rounding classes | Written chart-of-accounts and product policy | Pending |
| Allowed variance | Exact zero only; or a class-specific absolute/percentage tolerance | Currency-aware formula, cap, denominator and effective date | Pending |
| Fee evidence | Statement line, bank advice, processor settlement report, invoice or other approved evidence | Required fields and document-retention rule | Pending |
| Expense/account mapping | Dedicated bank charge, processor fee, FX gain/loss, rounding and write-off leaf accounts | Active Workspace chart-account mappings | Pending |
| Approval roles | Maker/checker, finance manager, branch scope, maximum amount and segregation of duties | Permission matrix and reviewer identity | Pending |
| Tax handling | Tax/VAT applicability, recoverability and documentation | Accountant/legal approval for each relevant fee class | Pending |
| Partial settlement | Keep receivable/payable open for unpaid amount, or use another approved workflow | Aging, write-off and follow-up policy | Pending |
| Effective date | Recognition date for fee and variance | Accounting policy for statement date vs invoice/settlement date | Pending |
| Correction method | Reversal/replacement, adjustment journal, or reallocation | Approved append-only correction design | Pending |

## 4. Recommended technical workflow (pending approval)

1. Preserve the imported bank row as an immutable source fact. Do not edit the bank amount, currency, date, account or fingerprint to make it match.
2. Keep the existing exact candidate and review-suggestion paths. A near match must never post automatically, even when its description contains words such as “fee”, “commission” or “charge”.
3. Introduce a variance review record scoped to Tenant + Workspace + Branch + bank transaction, with source fingerprint, candidate ledger reference, variance class, original amount, proposed amount, currency, difference, calculation basis, evidence references, reason, policy revision, creator and reviewer.
4. Calculate proposed differences with decimal-safe arithmetic and the approved currency precision. No binary floats, hidden rounding, mixed-currency comparison or configurable free-form tolerance.
5. The reviewer must see gross source amount, proposed match, difference, resulting open balance, proposed account mapping, tax treatment, evidence and downstream effect before approval.
6. If approved, post through the shared financial journal service within one transaction. Use one deterministic idempotency key and a balanced journal. Do not create a second cash movement: the bank statement amount remains the cash-side source fact.
7. For a service fee, the gross receivable/payable and fee expense treatment must be separately visible. The exact debit/credit direction and tax treatment depend on the approved transaction class and account mapping; they are not hard-coded here.
8. For short payments, preserve the outstanding receivable unless an independently approved write-off action is recorded. Do not mark the invoice fully paid merely because the bank row has been reconciled.
9. For partial settlement of a payable, reduce only the settled balance and keep the remaining amount open; never over-settle or rewrite the original invoice/receipt snapshot.
10. Separate requester and approver where the approved policy requires maker/checker. A user must not approve their own high-risk fee, write-off or manual FX exception.
11. Append immutable approval and posting events. Corrections use linked reversal/replacement records and preserve the original journal, source row and reviewer history.
12. Any mismatch involving an unapproved class, missing evidence, inactive account mapping, stale policy version, cross-branch source, currency mismatch or amount above the approved cap must remain in review and cannot post.

## 5. Required API and audit fields

A future variance-review command should accept only server-resolved IDs and validated values:
- bank transaction ID, expected revision, candidate source ID and optional allocation list;
- variance class from an approved enum, difference amount, currency and policy revision;
- evidence references and reason;
- idempotency key and expected workflow revision.

The server resolves Tenant, Workspace, Branch, source account, currency precision and active chart-account mappings. The client must not submit trusted Tenant IDs, account IDs outside the scoped Workspace, a free-form ledger account, or an approval status.

Audit events should distinguish variance_proposed, variance_approved, variance_rejected, variance_posted, variance_reversed and variance_reallocated. They must record actor/reviewer, policy revision, source and journal references, reason code, amount/currency and evidence identifiers without storing secrets or unnecessary personal data.

## 6. Required release tests

- Exact unique matches still work; near suggestions never create journal entries.
- Fee-like descriptions cannot bypass the approval path.
- Missing evidence, missing mapping, wrong branch, wrong currency, stale policy and excessive variance fail closed.
- The maker cannot self-approve when separation of duties is required.
- Concurrent approvals/retries create one balanced journal and one audit transition.
- A short payment leaves the correct receivable open; partial supplier payment leaves the correct payable open.
- Reconciliation does not duplicate the bank cash-side entry or alter the imported bank row.
- A bank row cannot be consumed by incompatible direct match, split allocation and cheque settlement workflows at the same time.
- Reversal preserves original source, journal, reviewer and policy snapshots.
- Tenant/Workspace/Branch cross-scope access is denied.
- MySQL 8.4 and SQLite test transaction locking, idempotency, append-only enforcement, rollback/reapply and exact decimal totals.

## 7. Approval record

| Approval | Owner / reviewer | Evidence | Status |
|---|---|---|---|
| Variance classes and matching policy | Pending | Pending | Blocked |
| Tolerance / rounding rules by currency | Pending | Pending | Blocked |
| Bank fee / processor fee / tax mappings | Pending | Pending | Blocked |
| Write-off and short-payment policy | Pending | Pending | Blocked |
| Maker/checker roles and amount limits | Pending | Pending | Blocked |
| Evidence and retention requirements | Pending | Pending | Blocked |

**Release rule:** until the relevant gates are approved and recorded, mismatch/fee handling remains review-only and exact-match behavior remains unchanged.
