# Account Data Retention and Deletion Policy

## Purpose and boundaries

This policy defines the application-level safeguards for an individual account that has participated in one or more Lenya Tenants, Workspaces, or branches. It does **not** set a jurisdiction-specific legal retention period and is not legal advice. The responsible organization must confirm applicable statutory, tax, accounting, contractual, and customer-specific obligations before introducing an automated purge or anonymization schedule.

No data is physically deleted or anonymized by the review workflow described here.

## Data ownership

### Personal account data

Examples include the account identity, email address, authentication credentials, sessions, passkeys, recovery material, avatar preference, and personal interface settings.

When a user completes an eligible, password-confirmed account deletion, authentication state is terminated and the user row is removed through the existing account deletion path. Database foreign-key constraints and application eligibility checks remain authoritative.

### Tenant and Workspace-owned data

Examples include organization records, Workspace configuration, memberships and invitations, branch memberships, customer/supplier data, inventory, operations, payroll, financial ledgers, tax records, subscription history, audit events, and records authored by the user while acting for an organization.

These records are not personal profile data merely because a user created, edited, approved, or owned them. They must not be cascade-deleted as a side effect of removing an account.

## Current deletion safeguards

The AccountDeletionEligibility service currently treats the following relationships as blockers for physical account deletion:

- A disabled account.
- Any Tenant membership record.
- Any Workspace membership record.
- Any branch membership record.
- A Tenant where the user is recorded as creator or personal owner.

The check is intentionally conservative and includes historical membership rows, not only active memberships. This protects referenced business and audit history. It also means that resolving an active membership or transferring ownership does not, by itself, make a user with retained membership history eligible for physical deletion.

A direct deletion remains available only when the eligibility check passes and the user confirms the password. The server re-checks the account row and relationships inside a transaction before deletion.

## Review request lifecycle

1. A user with retained Tenant, Workspace, branch, or ownership relationships may submit a password-confirmed review request.
2. The account remains enabled and its existing access remains governed by normal membership and authorization state while the request is pending. Submitting a request does not suspend the account or delete data.
3. The user can withdraw their own request while it is in a withdrawable state.
4. A platform administrator can classify a request as needing resolution, rejected, or approved for the user's self-service deletion step. Administrative review is recorded in the growth audit log.
5. Approval is refused while the eligibility service still reports blockers.
6. Even after review approval, only the authenticated user can submit the final password-confirmed deletion. The server re-checks eligibility in that transaction.

The review workflow does not transfer ownership, revoke legitimate Workspace access, delete memberships, modify accounting history, or perform an anonymization operation.

## Retention and anonymization

There is currently no automated anonymization or purge implementation for accounts with retained business history. In particular, this code does not replace user IDs in financial, operational, or audit records and does not delete shared records.

Before implementing anonymization, define and approve:
- Which fields are direct identifiers and which are needed to preserve accounting, audit, security, and contractual integrity.
- Whether pseudonymous stable actor identifiers are required for referential integrity.
- Which legal holds, tax/accounting retention duties, litigation holds, customer agreements, and security investigations apply.
- Who is authorized to approve the operation and what evidence must be recorded.
- How sessions, API tokens, passkeys, recovery secrets, external identity providers, exports, and backups are handled.
- How retries, partial failures, backups, and restoration are controlled.

Any future irreversible anonymization or purge must be a separately authorized, audited, transactional workflow with a dry-run impact report and a documented recovery boundary. Do not infer a retention period or run destructive cleanup from this document.

## Audit and operational notes

Account deletion review decisions are written to growth_audit_logs. Workspace role and ownership lifecycle changes use the existing audit_events service. Audit metadata must remain minimal and must not contain credentials, recovery secrets, or private business payloads.

The current application gate is a technical safety boundary, not a final statement of legal eligibility. Changes to these rules require review of foreign keys, history tables, exports, activity records, and every tenant-scoped subsystem.
