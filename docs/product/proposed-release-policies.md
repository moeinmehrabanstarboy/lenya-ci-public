# Lenya — Proposed Release Policies (Owner Approval Required)

This is a **proposal**, not an enabled production policy. Values below must be approved before enforcement or commercial publication.

## 1. Fair-use quota proposal

Use authoritative server-side counters, transactional quota checks, and durable audit events. Do not silently delete or truncate data.

| Meter | Level 1 | Level 2 | Level 3 (proposal) | Scope/window |
|---|---:|---:|---:|---|
| Business workspaces | 0 | 1 | Unlimited, subject to fair use | Tenant, active count |
| Active members | 1 | 5 | 25 per business Workspace | Workspace, instantaneous |
| Branches | 0 | 1 | 10 per business Workspace | Workspace, instantaneous |
| Stored attachments | 0 | 1 GB | 10 GB per Tenant | Tenant, storage bytes |
| Monthly operational records | Personal finance only | 5,000 per Workspace | 50,000 per Workspace | Workspace, calendar month |

Level 1 remains personal accounting. Level 2 permits one business workspace. Level 3 allows multiple businesses; over-quota workspaces after downgrade must remain preserved and read-only according to the existing entitlement behavior. Limits in this table are provisional, and must not be enforced until approved. Counting definitions, archived records, grace/warnings, API throttling and overage handling require final confirmation.

Implementation rules for meters:
- Define meters as plan entitlements; never hard-code client-side limits.
- Check quotas inside transactions and lock the relevant Tenant/Workspace quota row or use a concurrency-safe reservation/counter design.
- Use idempotent usage events for retry-safe counting; periodically reconcile against authoritative data.
- Display usage and limit explanations; enforce only on server-side mutation paths.
- At threshold, default proposal is block new creation with a clear error; no data deletion or surprise overage billing.

## 2. Role matrix proposal

Scope is Workspace membership; Tenant ownership remains a distinct protected capability.

| Capability | Owner | Manager | Member |
|---|---|---|---|
| View Workspace data | Yes | Yes | Yes, scoped |
| View financial records | Yes | Yes, unless finance permission removed | No by default |
| Create/post financial entries | Yes | Yes, unless finance permission removed | No by default |
| Reverse posted entries | Yes | No by default | No |
| Create/manage branches | Yes | Yes | No |
| Invite members | Yes | Yes, limited to Member role | No |
| Promote to Manager | Yes | No | No |
| Change Owner / transfer | Yes, verified transfer flow only | No | No |
| Remove/deactivate members | Yes | Member only; cannot affect owner | No |
| Manage subscription/billing | Tenant owner only | No | No |
| Export sensitive data | Yes | Explicit permission required | No |

Policy notes:
- Default deny and centralized authorization; route and service layer must enforce.
- Manager cannot assign a higher privilege than their own.
- No role action can remove, deactivate, or demote the last active Owner.
- Finance permission separation should be implemented as explicit permissions (view, post, reverse, export), rather than broad role inference.
- Apply explicit migration mappings before activating configurable roles.

## 3. Ownership and data lifecycle proposal

- **Transfer:** require current Owner re-authentication/step-up authentication, target account verification, acceptance, and audit events; transfer is atomic. Never transfer through an ordinary role-change endpoint.
- **Owner unavailable:** recovery is a support/administrative process with identity evidence and immutable audit trail; no self-service bypass.
- **Closure:** explicit request by Owner, confirmation, export opportunity, documented cooling-off period, cancellation/settlement of outstanding subscription obligations, then closure state. Avoid destructive immediate deletion.
- **Retention:** retention schedule must be approved per data class and jurisdiction; financial records may be subject to statutory retention. No universal duration is assumed here.
- **Deletion/anonymization:** after retention/legal-hold checks, execute a resumable, idempotent job; preserve required accounting/audit records and remove or anonymize personal identifiers only when lawful.
- **Backups:** access-controlled and encrypted; deletion from backups follows documented backup expiry rather than pretending instant erasure.
- **Export:** authorized, tenant-scoped, time-limited download, audited, and protected against cross-tenant access.

## 4. Payment-provider integration gate

Provider and jurisdiction are not approved. Do not select or enable a provider without owner confirmation of merchant jurisdiction, currencies, pricing, tax, invoice requirements, billing interval, trial, renewal, refund, and cancellation rules.

Provider-agnostic contract:
1. Create a server-side checkout attempt scoped to Tenant, Plan, amount, currency, interval, and idempotency key.
2. Redirect only to a provider-hosted/tokenized checkout.
3. Verify webhook signature over raw request bytes; reject unsigned/invalid events.
4. Deduplicate provider event ID; validate merchant account, amount, currency, and attempt linkage.
5. Apply state transitions transactionally, with out-of-order/replay handling and audit history.
6. Never activate a plan from a browser redirect or user-supplied status.
7. Reconcile provider transactions against application state; store provider references only, never card data.

## 5. Release validation checklist

- [ ] Owner approves fair-use values and counting rules.
- [ ] Owner approves roles and finance permission split.
- [ ] Owner approves data lifecycle and retention policy with jurisdiction-specific review.
- [ ] Provider, prices, currencies, VAT/invoicing and renewal/refund rules approved.
- [ ] Run migrations on recent production-like MySQL 8.4 snapshot; record timings, constraints, and rollback limitations.
- [ ] Automated cross-tenant IDOR, role escalation, invitation, finance, quota race, webhook replay, and idempotency tests.
- [ ] Independent penetration test; findings remediated or formally risk-accepted.
- [ ] Backup restoration drill, monitoring, queue/scheduler and incident-response checks.

**No production restriction, destructive data operation, or live payment activation is authorized by this proposal.**
