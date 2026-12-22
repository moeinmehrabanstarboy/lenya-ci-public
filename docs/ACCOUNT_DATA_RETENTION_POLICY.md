# Account Data Retention and Deletion Policy

## Purpose and scope

This policy defines the safe application-level boundary between an individual Lenya account and data owned by a Tenant or Workspace. It does not assert a jurisdiction-specific legal retention period. Legal, tax, accounting, contractual and customer-specific retention obligations must be confirmed by the responsible organization before any automated purge or anonymization schedule is introduced.

## Data ownership classes

### Personal account data

Examples include profile name, email address, avatar preferences, personal interface preferences, authentication credentials, active sessions, passkeys, recovery material and account-specific settings.

After an account deletion is approved and the account is eligible for physical removal, personal authentication material must not remain usable. Sessions and API tokens must be revoked or deleted, and credentials/recovery secrets must not be retained in exports or audit metadata.

### Tenant and Workspace data

Examples include operational, inventory, customer/supplier, payroll, financial, tax, branch, subscription, and other records created or maintained for a Tenant or Workspace.

These records belong to the business context, not to an individual contributor. Removing a user's account must not cascade-delete them, remove other members' access, change financial balances, or rewrite business history. Ownership and active responsibilities must be transferred to an eligible, active account before the outgoing account can be removed.

### Security and audit evidence

Security events, authorization decisions, access changes, ownership transfers, account deletion decisions, and audit evidence must retain their integrity. A user-facing profile export intentionally excludes shared business records, detailed audit-event payloads and authentication/recovery secrets.

The actual retention period for these records is not set by this document. It must be configured only after the relevant business and legal requirements have been confirmed.

## Request lifecycle

1. The account owner re-authenticates with the current password and submits a deletion request.
2. The request is stored as `pending_review`. The request is idempotent while one is pending.
3. Submitting a request does not disable the account, revoke current memberships, remove data, or begin a background deletion.
4. The account owner may withdraw a pending request. Withdrawal is recorded as `withdrawn`.
5. A reviewer must verify identity, Tenant and Workspace ownership, active and historical memberships, outstanding responsibilities, shared records, open operations, data export requirements and retention constraints before a decision.
6. A request that cannot proceed because of unresolved ownership or shared-record obligations must remain pending or be marked for further resolution; no automatic ownership transfer is performed.
7. Physical account deletion remains available only when the existing account-deletion guard determines that no Tenant/Workspace ownership or membership history would be orphaned.
8. Anonymization may be considered only for record types whose schema and downstream consumers explicitly support it. It must preserve foreign-key integrity, auditability, accounting consistency and other members' data.

## Prohibited automatic actions

- No deletion request automatically disables the account or removes active Workspace access.
- No account request deletes a Tenant or Workspace.
- No account request cascades into shared operational, financial, tax, inventory or audit records.
- No automated anonymization or purge is enabled by this policy.
- No retention period is invented in code without an approved retention schedule.
- No administrator may approve a request by bypassing the existing owner, membership, and shared-data safeguards.

## Current implementation status

- Direct account deletion remains guarded by the existing controller checks and current-password confirmation. Accounts tied to Tenant/Workspace ownership or membership history cannot be physically deleted through that path.
- An additive `account_deletion_requests` table and user-facing request/withdraw flow are present. Requests are password-confirmed, idempotent while open, visible on the profile page and retained after physical account removal with the former user foreign key set to null.
- Platform administrators have a guarded review page and decision endpoint. Reviews are re-authorized in the write transaction, require an active allowlisted administrator, and write a durable Growth audit event.
- A request can be pending, need further resolution, be rejected, or be approved for the account owner to continue. Approval never triggers a background task or automatically disables/deletes the account.
- If a deletion request is still pending or needs resolution, the direct deletion endpoint refuses physical removal. After approval, the account owner must still re-authenticate and request deletion from their own profile. The endpoint rechecks all ownership and membership blockers under lock immediately before deletion.
- The review record is retained after deletion; no Tenant/Workspace data is deleted with the account.
- **Record-specific anonymization and automated purging are not implemented.** No legal retention duration is defined here. These decisions require an approved retention schedule and separate review.
