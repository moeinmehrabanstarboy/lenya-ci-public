# Identity Data Retention and Account Deletion Policy (Implementation Boundary)

- Repository: \`moeinmehrabanstarboy/lenya-ci-public\`
- Branch: \`feature/lenya-identity-access-governance-v5\`
- Status: conservative application behavior; final retention schedule requires product/legal approval.

## Account deletion

### Unlinked accounts

The existing password-confirmed physical deletion path is available only when the account has no rows in \`tenant_user\`, \`workspace_user\` or \`branch_memberships\`, and no Tenant \`created_by\` or \`personal_owner_id\` reference. This check is performed again while the account row is locked inside the deletion transaction.

### Accounts with shared identity history

When any of those historical links exist, the application blocks physical deletion. The user can submit a password-confirmed review request. Until an approved, separately designed procedure exists:

- The account is not deleted or disabled.
- Tenant, Workspace, Branch memberships and business records are not removed.
- Shared audit and financial/business history is not rewritten or transferred automatically.
- The user can cancel a still-pending request.
- A platform administrator can move a request to review, reject it with a reason, or approve it for manual processing.
- Manual-processing approval changes only the request state. It is not permission to run an irreversible delete/anonymize operation.

## Request history

\`account_deletion_requests\` stores the subject, state, request/review timestamps, reviewer and review note. \`account_deletion_request_events\` stores the transition history and actor. Event rows cannot be changed/deleted through the Eloquent model lifecycle. The request/event tables use restrictive/nullable foreign-key behavior so request history can outlive a removed subject reference.

This is an application-level append-only contract. The migration deliberately does not install database triggers: the previous identity branch experienced broad legacy fixture/service failures from overly restrictive triggers. Direct SQL operators with schema-level privileges remain outside this application guard and must be governed operationally.

## Required decisions before irreversible processing

The repository does not assume a legally required retention duration, and this document is not legal advice. Before adding an automatic erasure/anonymization action, the product owner and legal reviewer must decide and document:

1. Applicable jurisdictions and the account/data controller relationship.
2. Which identity fields may be erased, pseudonymized or retained, and on what legal/business basis.
3. Required retention for accounting, tax, employment, financial, audit and contractual records.
4. Handling of Workspace-owned data, co-owned assets, messages, uploads, backups and external provider copies.
5. Whether the user must transfer ownership, close/retain a Tenant or receive an export before processing.
6. Approval authority, notice period, appeal/cancellation window and evidence/audit requirements.
7. Backup expiry and restore behavior after a completed anonymization.

Until those decisions exist, the safest supported result is a manual review workflow without data deletion or anonymization.
