# Tenant Ownership, Closure and Data Retention — Decision Gates

**Status:** Governance/engineering proposal. No Tenant closure, permanent deletion or automatic anonymization behavior is enabled by this document.  
**Current verified capability:** Workspace ownership transfer has password re-confirmation by the current owner and intended recipient, active membership checks, one-owner invariant, expiry, cancellation/decline and audit history. A separate Tenant ownership-transfer service is also implemented: current Tenant owner re-authentication, verified active Tenant-member recipient, unique-owner invariant, pending request with expiry, recipient acceptance, decline/cancel, idempotency key/payload hash and audit history. Feature coverage for the Tenant-level role transition has been added; exact-head CI is pending. Workspace ownership and Tenant ownership remain separate authorities. Workspace archive cancels pending Workspace requests; neither transfer is equivalent to Tenant closure.

## 1. Verified implementation boundary

The current data model exposes Tenant, tenant memberships, workspaces, subscriptions and payments. Tenant ownership transfer is implemented separately from Workspace ownership transfer. The reviewed route and service inventory still does not show a complete Tenant closure, retention schedule, legal-hold, export-and-close, or permanent deletion workflow.

Do not infer that a Workspace owner is automatically authorized to close a Tenant, erase another member's data, or destroy shared financial and payroll records.

## 2. Owner/legal decisions required

| Gate | Decision required | Status |
|---|---|---|
| Tenant controlling owner | Who may request closure: current Tenant owner, authorized legal representative, or organization signatory? How is authority re-verified? | Pending |
| Tenant membership aftermath | What happens to personal workspaces, business workspaces, invitations, API tokens, webhooks, subscriptions and integrations? | Pending |
| Grace period | Is there an export/recovery period before closure becomes effective? Duration and extension authority? | Pending |
| Legal hold | Who may create/release a hold, what evidence is required, and which records are frozen? | Pending |
| Retention schedule | Approved periods by record class: accounting/ledger, tax, payroll/social insurance, invoices/receipts, contracts, guest/employee/customer PII, audit/security logs, support records, attachments and backups | Pending |
| Deletion vs anonymization | Which fields can be erased or pseudonymized, which financial/audit records must remain immutable, and what exceptions apply? | Pending |
| Export | Export format, verification, authorized recipient, expiry, encryption and audit requirements | Pending |
| Subscription/billing | Outstanding balance, refund, tax invoice, cancellation and final settlement treatment | Pending |
| Backup lifecycle | Retention window, delayed purge, restore behavior and how a deleted/closed Tenant stays closed after restore | Pending |
| Re-open/appeal | Who can reverse a pending closure or request a reviewed recovery after closure? | Pending |

No retention duration, legal authority, or permanent-deletion permission is selected here.

## 3. Recommended lifecycle (pending approval)

Use explicit states rather than a single destructive delete:

1. active — normal access.
2. closure_requested — request recorded, current owner re-authenticated, reason and idempotency key captured.
3. export_pending — approved export is prepared for verified recipients; export artifact is encrypted, time-limited and audited.
4. legal_review — unresolved statutory/contractual retention, open payroll, financial settlement or legal hold prevents closure.
5. scheduled_closure — all prerequisites satisfied; effective date recorded and reversible during the approved grace period.
6. closed_restricted — sign-in and new operations are blocked; authorized read/export access is limited to designated roles.
7. retention_hold — a scoped hold blocks purge/anonymization of identified records.
8. purge_eligible — all approved retention periods elapsed, no active hold or financial workflow remains, and a second authorized reviewer approves.
9. anonymized_or_purged — only the approved field/record classes are anonymized or purged, with a non-sensitive proof record retained where legally permitted.

A request or a subscription cancellation must not jump directly to purge.

## 4. Recommended safety and data-integrity controls

- Require recent password/MFA re-authentication for the current Tenant owner and a second confirmation by a separately authorized reviewer before irreversible action.
- Resolve Tenant ownership independently of Workspace ownership. Validate the unique active Tenant owner invariant and active memberships before accepting a request.
- Use one closure state machine and a single transactional command service; do not scatter deletion behavior across controllers or model observers.
- Lock the Tenant and its lifecycle row; reject closure if any Workspace has unresolved balances, unposted transactions, open payroll periods, unresolved cheques, provider reservations, active legal holds, or pending ownership changes.
- Revoke active sessions, API tokens, webhook secrets and integration credentials at the approved effective point; revoke by Tenant/Workspace ownership, not by a broad user-wide delete that harms memberships in other Tenants.
- Keep immutable ledger journals, issued payroll/payslips, statutory source snapshots, audit history and financial source references intact for their approved retention period. Never cascade-delete financial records to satisfy a UI delete action.
- Snapshot the closure request, owner identity reference, reviewer, reason code, approval timestamps, export hash, scheduled/effective time, legal-hold references and lifecycle transitions. Avoid copying passwords, tokens or unnecessary PII into audit metadata.
- Make commands idempotent and safe under concurrent requests. Retried requests must not create duplicate exports, revocations, cancellation journals or purge jobs.
- Keep purge work separate from closure. Every purge batch must be tenant-scoped, bounded, resumable, dry-run capable and reviewed against dependency counts. Record what class was processed, not deleted personal values.
- Anonymization must preserve referential integrity and accounting reconciliation. Use irreversible anonymization only where approved; never replace a legally required identity value with guessed placeholders.
- Backup restore must re-apply the closure/revocation tombstone before the Tenant can become accessible again. Backups must not resurrect access tokens or closed accounts.
- A Tenant closing must not delete another Tenant's shared user account, other personal workspace, independent organization, or valid cross-Tenant membership.
- Keep data export separate from permanent deletion; verify the recipient and provide checksums and a time-limited retrieval path.

## 5. Required tests before implementation

- Workspace ownership transfer does not implicitly grant or revoke Tenant ownership.
- Only a uniquely active Tenant owner can request closure; a different Workspace owner or manager is denied.
- Re-authentication and independent approval are required.
- Existing legal hold, retention period, open balances, payroll, cheques and unsettled folios block purge.
- Tenant A closure cannot revoke the user's Tenant B sessions, memberships, financial accounts or workspaces.
- Concurrent closure/retry produces one state transition and one export artifact.
- A failed export or provider/token revocation leaves the Tenant recoverable and reports a clear blocker.
- Closed Tenant access is denied across web routes, APIs, background jobs, signed URLs and webhook delivery.
- A restored backup cannot reactivate a closed Tenant or stale credential.
- Purge batches are tenant-scoped, idempotent and blocked by legal holds.
- Financial journal, payroll and audit records reconcile before/after permitted anonymization.
- SQLite and MySQL 8.4 cover foreign-key order, rollback/reapply and concurrent closure commands.

## 6. Approval record

| Decision | Owner/legal reviewer | Evidence | Status |
|---|---|---|---|
| Tenant ownership authority and re-authentication | Pending | Pending | Blocked |
| Grace period and export process | Pending | Pending | Blocked |
| Record-class retention schedule | Pending | Pending | Blocked |
| Legal hold authority and lifecycle | Pending | Pending | Blocked |
| Permitted anonymization / permanent purge | Pending | Pending | Blocked |
| Subscription, payroll and financial close criteria | Pending | Pending | Blocked |
| Backup tombstone and restore controls | Pending | Pending | Blocked |

**Release rule:** until the owner/legal gates are completed, support safe reversible closure preparation only. Do not implement irreversible deletion, guess retention periods, or weaken financial/audit immutability.
