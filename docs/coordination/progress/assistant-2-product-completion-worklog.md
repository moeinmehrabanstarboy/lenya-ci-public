# Assistant 2 — Product Completion Worklog

## 2026-12-10 — Checkpoint 1: mission audit, implementation and CI remediation

### Branch and repository
- Repository: https://github.com/moeinmehrabanstarboy/lenya-ci-public
- Work branch: `assistant-2-product-completion`
- Base: `development` at `93cc8eb7ba0c2d144b05b77fdb09e54cb6b4a419`
- Code/test snapshot before this checkpoint commit: `c7f8b978a4bc1a90f7fe6eba9ccd7bbf45057084`
- Comparison: 94 commits ahead, 0 behind.
- `main` remained at `e8a458e96ed9d49595469aaa0a87c5961a044729`; no work was applied to main or development.
- No PR was opened. Existing branches and other assistants' work were left in place.
- Concurrent commits on the same assigned branch were inspected and preserved; no force push or destructive history edit was performed.

### Bank reconciliation implementation
- Audited CSV import, strict exact matching, review-only near-match suggestions, allocation ceilings, tenant/workspace/branch scope and idempotency.
- Added audited direct-match unmatching in `FinancialDocumentService`, controller, route and UI. The service refuses to directly unlink split allocations and cheque-settlement reconciliations; those require their own correction workflows.
- Added `test_direct_bank_match_can_be_unmatched_with_an_audit_trail`.
- Added the bank variance/fee approval-gate document. Fee and short-payment posting remain blocked until tolerances, evidence, taxes, account mappings and approval responsibilities are approved.

### Exact local time for recurring transactions
- Added migration `2026_12_10_223000_add_exact_due_time_to_personal_finance_recurring.php`:
  - recurring rules receive `due_time` with `00:00:00` compatibility default;
  - occurrences and events retain their own due-time snapshots;
  - due-time index supports scheduler selection.
- Added request validation for exact `HH:mm`, service persistence, event/audit snapshots and an exact-time UI input. New UI rules default to `09:00`.
- Changed recurring scheduler cadence to every minute. Candidate and server-side posting checks use the rule timezone; ledger `occurred_at` is the resolved local due instant, stored by the application in UTC.
- Added due-time immutability/snapshot behavior for occurrence history, plus early-review rejection.
- Added fail-closed handling for nonexistent DST spring-forward times and ambiguous fall-back repeated times. These occurrences are moved to review and are never posted at an inferred timestamp. A manual skip remains available; reviewed/posting actions are blocked until the schedule is valid.
- Added/updated feature and browser tests for exact time, UTC-to-local assertion, old workflow payload defaults, and DST gap/repeated-time behavior.
- Reviewed a concurrent service change that protects existing automatic occurrences during manual review; preserved it and aligned the new time behavior with it.

### Accessibility and browser QA
- Fixed the shared personal-finance `SampleTable` horizontal scroll region with keyboard focus, region role and accessible name.
- Browser scenarios validate recurring manual default, explicit consent, bank suggestion review-only behavior, RTL, mobile horizontal overflow and Axe WCAG A/AA rules.
- Extended the browser fixture/test for the new local due-time field and timezone helper.
- Formatter completed successfully in run `48670741147`.
- Browser job passed in run `48670473549` on its tested SHA; the overall run failed in the SQLite suite and therefore is not treated as full CI success.

### Store, hospitality, manufacturing, payroll and tenancy audit
- Store: reviewed variant/SKU/barcode and attributes, price lists and append-only price history, immutable order-time snapshots, receipts and partial supplier settlement; more edge-case and UX tests remain.
- Hospitality: verified internal reservation lifecycle and internal notifications, but not an external booking-provider adapter. Added provider integration decision gates; no provider or credentials selected.
- Manufacturing: verified current currency policy fails closed for cross-currency WIP. Added FX source, immutable rate snapshot, recognition/rounding and ledger-account decision gates.
- Abnormal scrap: normal scrap remains in production cost; no abnormal threshold/account guessed. Added a versioned policy/approval proposal.
- Payroll: updated statutory source note to record the unresolved identifier discrepancy between a third-party copy and secondary reporting. Unverified tax values remain inactive.
- Tenancy: confirmed Workspace ownership transfer controls; added Tenant closure, export, legal hold, retention and purge gates. No irreversible deletion logic was introduced.

### CI evidence
- Latest snapshot before this checkpoint doc commit: `c7f8b978a4bc1a90f7fe6eba9ccd7bbf45057084`.
- Security audit run `48671953671`: success.
- Tests run `48671953621`: queued.
- MySQL 8.4 run `48671953618`: in progress.
- Earlier test run `48670473549`: Browser/Playwright job passed, SQLite quality job failed. Failure analysis identified missing due-time fields in old test payloads, future-date review tests that did not advance the simulated local clock, and a UTC/local-time assertion. These test issues were fixed; the new current-SHA run is still required.
- No claim is made that the current SHA has passed full SQLite, MySQL or full product Browser QA.

### Current estimate and blockers
- Overall mission estimate: 43% (equal-weight average of nine workstreams).
- Strongest implementation areas: bank reconciliation, personal recurring transactions and store catalog/pricing.
- Main approval blockers: external provider/contract/data-sharing, FX source and GL treatment, abnormal-scrap threshold/accounts, verified statutory payroll source values, and Tenant retention/legal-deletion decisions.
- No PR or merge is appropriate until current-SHA tests pass and the remaining workstream requirements are ready for review.

## Next checkpoint
- Re-check the current branch head and CI conclusions after the workflows complete.
- Fix every failure on the latest SHA and repeat the affected workflows.
- Continue Store/Bank/UX edge-case coverage. Keep policy-dependent posting and external integrations disabled until documented approval is received.
