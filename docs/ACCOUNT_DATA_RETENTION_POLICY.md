# Account Data Retention and Deletion Workflow

## Purpose and safety boundary

This document describes the current implementation boundary. It is an engineering policy, not a statement of statutory retention periods or legal advice. No jurisdiction-specific deletion deadline or mandatory retention duration is assumed.

## Data ownership

| Data | Ownership boundary | Default handling |
|---|---|---|
| Authentication credentials and private profile fields | Individual account | Eligible for account-level deletion only when no retained relationship blocks it |
| Tenant membership history | Tenant | Preserve status history; never delete it as a side effect of account closure |
| Workspace and Branch membership history | Workspace / Tenant | Preserve membership and audit references; revoke access independently |
| Financial transactions, tax invoices, payroll, approvals, reconciliation and audit events | Workspace / Tenant | Never delete as part of a user account operation |
| Workspace invitations and ownership-transfer history | Workspace / Tenant | Preserve state transitions and review evidence |
| Personal Workspace and account-owned material | Individual account, subject to linked records | Requires a separate ownership, dependency and retention review before any erasure |

## Implemented account deletion behavior

1. The user must confirm the current password through the existing ProfileDeleteRequest.
2. Physical account deletion is allowed only when the account has no tenant_user, workspace_user, or branch_memberships history and does not own/create a Tenant (tenants.created_by or personal_owner_id).
3. The eligibility check is repeated while the user row is locked. The delete is serialized against membership changes and protected by database foreign keys.
4. If any shared Tenant / Workspace / Branch history exists, the request creates a row in account_deletion_requests with status pending; it does not delete records, disable the account, revoke other users' access, or anonymize shared data. Each request and every status transition is also stored in account_deletion_request_events.
5. Request history is append-only at the database layer for ordinary application operations; each event records the actor, previous/next status and optional review note. The user may cancel a request while it is still pending. Platform administrators are allowlisted through EnsureGrowthPlatformAdmin and may move a request to in_review, rejected, or approved_for_manual_processing.
6. approved_for_manual_processing is intentionally a review decision only. It does not automatically delete, anonymize, or disable an account. A separate verified deprovisioning procedure must first resolve active ownership and identify which personal fields can be removed without breaking shared records.

## Retention and deprovisioning safeguards

- Never cascade an account deletion into Tenant, Workspace, Branch, financial, tax, payroll, audit or invitation records.
- Workspace closure uses archival (archived_at) and restoration; it does not purge the data. Archived business Workspaces continue to count against relevant plan quotas.
- Before a linked account can be fully deprovisioned, list every active and historical Tenant / Workspace / Branch membership, ownership role, creator reference, approval reference and audit reference.
- Ownership must be transferred through the existing ownership workflow before a Workspace is closed or a user is deprovisioned. The last active Workspace owner is never implicitly removed.
- Keep financial and audit records immutable for application-level account deletion. If a later anonymization policy is approved, it must be field-specific, reviewed against all foreign-key and audit dependencies, and tested against shared-tenant isolation.
- Do not log passwords, tokens, private notes, full account exports or raw request payloads. Audit logs contain request identifiers and decision metadata only.

## Open policy decisions

- No legal retention durations have been approved in this repository. Product/legal owners must supply jurisdiction and record-category requirements before any scheduled purge or irreversible anonymization is implemented.
- Cross-Tenant ownership transfer and automated handling of personal Workspaces are not part of this flow yet.
- An approved manual-processing request still requires an operator-led deprovisioning decision; it is not evidence that deletion has completed.


## Append-only request evidence

The account deletion review timeline is stored separately in `account_deletion_request_events`. MySQL, MariaDB and SQLite migrations install database triggers that reject ordinary UPDATE and DELETE operations. A narrowly-scoped foreign-key `ON DELETE SET NULL` operation may clear only the actor reference when an actor account is deleted; event identity, request reference, status transition, note and timestamps remain immutable. The request itself cannot be deleted while evidence events reference it. PostgreSQL and SQL Server do not receive these vendor-specific triggers yet and require an equivalent implementation before this append-only guarantee can be claimed there.


## MariaDB role integrity

The identity branch ensures MySQL/MariaDB role-assignment validation triggers for membership and invitation insert/update operations are present (Laravel commonly reports the MariaDB PDO connection using the `mysql` driver name). The 2026-12-23 extension additionally restricts initial Workspace Owner creation to an enabled active Tenant owner; binds Workspace Owner promotion/demotion to a validated, two-party transfer; rejects Owner invitations; protects active Workspace Owners and pending recipients from direct membership changes; and validates transfer state transitions. Tenant membership roles are provision-only and cannot be changed through direct updates; Tenant Owners cannot be directly suspended or removed. Tenant membership rows with Workspace history cannot be directly deleted. Ownership-transfer records preserve their Tenant/Workspace/sender/recipient identity, expiry, creation time and terminal timestamps; direct transfer-row deletion is rejected. The composite transfer-to-Workspace foreign key uses `RESTRICT` on all supported database drivers, preventing a Workspace cascade from deleting linked transfer history. MySQL/MariaDB also enforce the Owner/recipient, Tenant membership and transfer-history guards with triggers. These controls complement service-level checks and assigned-role versioning/delete guards. PostgreSQL and SQL Server use the shared application-level resolvers and services; equivalent vendor-specific trigger enforcement for the MySQL/MariaDB lifecycle rules is not claimed for those drivers.


## Request lifecycle evidence

A rejected request is a closed outcome, not a deletion decision. The account owner may submit a new request after a rejection or after cancelling a pending request. A pending, in-review or approved-for-manual-processing request remains open and blocks duplicate requests until a reviewer records a final decision or the user cancels while still pending. The user remains authenticated and enabled throughout this review workflow.


## Workspace role version history

Every custom role update writes a dedicated `workspace_role_history` row in the same transaction as the role-key version change. It preserves the exact before/after permission-key snapshots, names, old/new role keys, actor and timestamp. The generic append-only audit event stores the two permission-set fingerprints and counts, while the full snapshots remain in this dedicated history table to stay within the general audit metadata size limit. Workspace history is retained with the Workspace; it is not erased when a user account is deleted.
