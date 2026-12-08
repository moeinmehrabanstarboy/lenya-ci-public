# Lenya Security Architecture Baseline

**Status:** Mandatory engineering baseline  
**Scope:** Laravel 13 / PHP 8.4, React 19 / TypeScript, Inertia, MySQL, multi-tenant Modular Monolith  
**Reference baseline:** OWASP ASVS 5.0.0, OWASP Top 10:2025, NIST SP 800-218 SSDF 1.1

## 1. Security objective and limits

Lenya handles personal and business information, membership data, and eventually financial records. Security is a release requirement for every module, not a final hardening task.

The engineering objective is **secure by default, deny by default, tenant-isolated, testable, observable, and recoverable**. Automated controls should catch common regressions before merge and release.

No framework, checklist, automated scanner, or developer can guarantee that a system is vulnerability-free or eliminate the need for independent security expertise. Before public production use, Lenya must receive an independent security assessment and penetration test proportionate to the sensitivity and scale of the data it handles. Findings must be tracked to closure or formally risk-accepted.

## 2. Security references

- **OWASP ASVS 5.0.0:** primary application security verification checklist. Lenya targets a risk-based Level 2 baseline for the authenticated multi-tenant application, with stricter controls for authentication, tenant isolation, privileged actions, financial integrity, and secrets.
- **OWASP Top 10:2025:** awareness baseline, especially broken access control, security misconfiguration, software supply-chain failures, cryptographic failures, injection, insecure design, authentication failures, integrity failures, logging/alerting failures, and unsafe exceptional-condition handling.
- **NIST SP 800-218 SSDF 1.1:** security practices integrated across planning, development, release, and vulnerability response.

A reference is not a certification. A control is considered met only when its implementation and evidence have been reviewed.

## 3. Threat model

### Assets to protect

- Tenant-owned personal and business data.
- Financial accounts, transaction records, balances, invoices, and payment references.
- User identities, credentials, sessions, passkeys, recovery codes, and MFA secrets.
- Workspace memberships, roles, invitations, subscription state, and entitlements.
- Uploaded documents, backups, application secrets, signing keys, and audit records.

### Trust boundaries

1. Internet/client to application.
2. Authenticated user to active Tenant.
3. Tenant to Workspace, Organization, and Branch.
4. Ordinary member to manager/owner/administrator.
5. Web request to queue worker, scheduled job, event listener, and notification.
6. Application to database, cache, object storage, mail provider, and payment provider.
7. Build pipeline and dependency registries to deployable artifacts.

### Required adversarial scenarios

- A user changes a URL, route model ID, form field, JSON field, or pivot key to access another tenant's records.
- A tenant member attempts owner-only actions or escalates their own role/status.
- Concurrent requests attempt to exceed a plan quota or duplicate a financial operation.
- A stale queue job runs after membership or permissions have changed.
- Malicious or oversized uploads, injected values, forged requests, replayed tokens, or brute-force authentication attempts reach the application.
- Secrets, personal data, financial details, or session tokens leak through logs, exception pages, caches, backups, or CI output.
- A dependency, build action, deployment artifact, or environment configuration is compromised.

## 4. Non-negotiable architecture controls

### 4.1 Tenant isolation

- Tenant is the security boundary. A client-supplied `tenant_id` is never proof of ownership or membership.
- Resolve the active tenant from the authenticated user's verified membership and server-side session state. Reject stale or non-member tenant selections.
- Tenant-owned Eloquent models must use tenant scoping and reject writes/deletes without a valid active tenant.
- Route model binding must occur only after the authenticated tenant context is established; cross-tenant identifiers must not disclose the existence of records.
- Every mutation must validate the relationship chain: active Tenant -> Workspace -> Organization/Branch -> resource.
- Use composite foreign keys, unique constraints, and indexes where they enforce tenant-consistent relationships. Keep database constraints as a second line of defense behind authorization.
- Background jobs, events, notifications, exports, imports, reports, and scheduled tasks must carry an explicit tenant identifier, re-resolve it at execution time, and re-check authorization where appropriate.
- Cache keys and object-storage paths for tenant-owned data must include a server-derived tenant namespace. Never rely on a client-provided path.
- Any raw query, query builder, aggregate, or global-scope bypass must have a documented tenant predicate and a tenant-isolation test.

### 4.2 Authentication and sessions

- Keep email-verification behavior configuration-driven through `AUTH_EMAIL_VERIFICATION_REQUIRED`; development currently enables verification by default. Fortify's verification feature and protected route middleware must use the same setting. Do not hard-code verification as always enabled or disabled. Email verification status alone must never grant tenant/workspace authorization.
- Preserve passkeys and two-factor authentication. Privileged actions and elevated roles should require step-up authentication; the exact policy must be explicit and testable.
- Apply rate limits to login, registration, password reset, MFA challenges, passkey ceremonies, invitation acceptance, and other sensitive endpoints. Avoid account-enumeration differences in responses.
- Rotate session identifiers on authentication and privilege changes. Use secure, HTTP-only, appropriately SameSite cookies over HTTPS; set idle and absolute session lifetimes according to deployment policy.
- Password reset and recovery tokens must be short-lived, single-use, stored safely, and must not be logged.
- Revoke or invalidate affected sessions after password changes, credential resets, account suspension, or security-sensitive membership changes.

### 4.3 Authorization and input handling

- Default deny. Every request that reads or mutates a protected resource must pass a server-side policy/authorization check; hiding a button is not authorization.
- Use policies or a centralized authorization service with explicit tenant, resource, actor, role, status, and action context.
- Enforce least privilege and separation of owner, manager, and member capabilities. Do not trust role, tenant, owner, status, or price values sent by the client.
- Validate all input at the boundary with Form Requests or equivalent validators. Use allow-lists for enums, role names, sort fields, and state transitions.
- Prevent mass assignment by accepting only explicitly validated fields. Avoid passing arbitrary request arrays into model creation or updates.
- Use parameterized queries and safe output encoding; do not concatenate untrusted input into SQL, shell commands, templates, or file paths.
- Sensitive state transitions must be explicit, authorized, transactional, and auditable.

### 4.4 Financial and subscription integrity

- Store monetary values with exact decimal/fixed-point types and explicit currency. Never use binary floating point for amounts.
- Posted ledger entries should be immutable; corrections should use reversals/adjustments with an audit trail.
- Ledger posting accepts a caller-generated idempotency key scoped to Tenant and Workspace. The server binds the key to the authenticated actor and canonical request payload; an identical retry returns the original entry, while reuse with a different payload is rejected. Callers must retain a key for retries and issue a new key for a distinct operation.
- Use database transactions, unique idempotency keys, and appropriate locking for payments, balance-affecting operations, and quota checks.
- A plan entitlement must be enforced in the backend on every relevant action. Frontend checks are only user experience.
- Plan changes, quota changes, cancellations, and entitlement overrides must be auditable.
- Downgrades must not delete tenant data. Preserve over-quota records and restrict only the actions defined by policy, with clear read-only/export behavior.
- Do not store card numbers, CVV/CVC, or raw payment credentials. Use a compliant payment provider's hosted/tokenized payment flow and store only provider references needed by the application.

### 4.5 Secrets, cryptography, and data lifecycle

- Never commit application keys, database credentials, API tokens, private keys, payment secrets, recovery codes, or real production data.
- Store secrets in managed deployment secret storage; rotate exposed or stale credentials. Do not use `.env` as a production secret distribution process.
- Use modern, framework-supported cryptography and key management. Do not design custom encryption algorithms.
- Enforce HTTPS in production. Encrypt backups and sensitive exports, restrict access, and test restoration.
- Minimize personal data collection and retention. Define deletion, export, retention, and legal-hold behavior before adding sensitive domains.
- Redact credentials, tokens, recovery codes, session identifiers, payment data, and unnecessary personal data from logs and telemetry.

### 4.6 Files and external integrations

- Store private tenant documents outside the public web root. Authorize every download against both tenant and resource ownership.
- Validate file size, extension, MIME/content, and generated storage names. Do not trust browser-provided filenames or content types.
- Apply rate limits and timeouts to external integrations; verify signatures on inbound webhooks and make webhook processing idempotent.
- Treat external API responses, uploaded files, imported data, and webhook payloads as untrusted input.

### 4.7 Error handling, logging, and response

- Production must not expose debug pages, stack traces, SQL, secrets, or internal identifiers to end users.
- Record security-relevant events: authentication failures/successes, credential changes, MFA changes, invitation lifecycle, membership/role changes, tenant switching, subscription changes, privileged operations, and export/download activity.
- Audit records should be append-only to normal application roles, tenant-scoped, timestamped, and attributable to an actor or system process.
- Logs must be centralized and access-controlled. Alert on suspicious patterns such as repeated failed logins, access-denied spikes, tenant-boundary violations, and unusual bulk exports.
- Define an incident process: contain, preserve evidence, rotate compromised credentials, assess affected tenants, notify through the appropriate legal/product process, patch, and record lessons learned.

## 5. Engineering and CI security gates

A change touching authentication, authorization, tenancy, roles, subscriptions, payments, files, exports, or personal/financial data must include:

1. A brief threat and abuse-case review.
2. Server-side authorization and validation.
3. Tests for allowed behavior, denied behavior, cross-tenant access, and invalid state transitions.
4. Database constraints where the invariant can be enforced at the database layer.
5. Safe logging and failure behavior.
6. Updated documentation where the security boundary or operational responsibility changes.

The CI pipeline should progressively add and enforce:

- Composer lockfile validation and `composer audit`.
- Dependency review for npm packages and lockfiles.
- Static analysis and formatting checks already present in the project.
- Automated feature tests for tenant isolation and privilege boundaries.
- Secret scanning and detection of committed credentials.
- SAST and targeted dynamic security tests for exposed web flows.
- Reproducible, pinned build actions and least-privilege workflow permissions.

Do not silently ignore a critical/high security finding. A release is blocked until it is fixed or a documented, time-bounded risk acceptance is approved by the responsible owner.

## 6. Deployment security checklist

Production release is blocked unless all applicable items are verified:

- `APP_ENV=production`, `APP_DEBUG=false`, correct production URL, secure cookies, HTTPS, and trusted proxy configuration.
- Production secrets are provisioned outside source control and are not reused across environments.
- Database and storage identities have least-privilege permissions; administrative database access is not exposed publicly.
- Backups are encrypted, access-controlled, and restoration has been tested.
- Queue workers, schedulers, cache, session storage, and temporary files follow tenant isolation and least privilege.
- Error pages and logs do not expose sensitive data.
- Rate limiting, monitoring, alerting, incident contacts, and vulnerability response process are active.
- High-risk findings from the pre-release security assessment are resolved or formally accepted.

## 7. Module security acceptance template

Every module must document:

| Check | Evidence required |
|---|---|
| Data classification | What sensitive data is stored, why, and for how long |
| Tenant boundary | How tenant ownership is derived and enforced |
| Authorization | Which actor/role can perform each operation |
| Input/output | Validation, encoding, upload and export controls |
| Integrity | Transactions, constraints, idempotency, and state transitions |
| Secrets/crypto | What is protected, where keys live, and rotation plan |
| Audit | Security events recorded, redaction rules, and retention |
| Tests | Positive, negative, cross-tenant, and concurrency tests |
| Operations | Monitoring, backup/restore, incident and recovery behavior |

A module is not complete merely because its happy-path tests pass. Security acceptance is part of its definition of done.

## 8. Core implementation evidence and remaining verification

The current Core Platform hardening work adds the following implementation evidence:

- A composite database foreign key binds each Branch to the Organization belonging to the same Tenant **and** Workspace. The migration checks for existing mismatches first and fails with an actionable message; it does not rewrite or delete existing data.
- Organization updates re-resolve and lock the active Workspace and Organization inside a database transaction, use an explicit field allow-list, and require the active Workspace owner.
- Organization update audit events record only the changed field names. They do not copy organization values such as address, tax identifiers, email, or phone into audit metadata.
- Successful Tenant switches are audited in the target Tenant's personal Workspace. The authenticated user's membership in the target Tenant is checked before the switch, the session identifier is regenerated after a successful change, and the endpoint is rate-limited.
- Tests cover rejected cross-Workspace Branch/Organization references, owner-only Organization updates, ignored Tenant/Workspace reassignment input, privacy-safe Organization audit metadata, and authorized/denied Tenant switches.

These are implementation controls, not a security certification. The database migration still requires validation against the supported MySQL production version and any existing production data before deployment. The complete Core Platform security acceptance remains subject to successful CI, independent review, and a production-focused security assessment.

### 8.1 Enforced workspace role boundaries

The current backend checks implement capability-specific access rather than assuming that a role name grants every capability:

- **Tenant owner:** can create business Workspaces and change the Tenant subscription plan.
- **Workspace owner:** can manage Workspace membership, invitations, organization details, and branches. The member-management service never permits a manager or member to assign the owner role or modify/remove the owner membership.
- **Workspace manager:** can perform the operations and financial-account management actions whose backend authorization explicitly allows `owner` or `manager`. Manager status does not grant owner-only Workspace administration or subscription changes.
- **Active Workspace member:** can read shared operations pages where active membership is required, but the shared operations service rejects member writes.
- **Inactive Workspace membership:** is rejected by the authorization checks that require an active membership.

This is not a universal permission matrix for every future module. Each new module must declare and test its own capabilities; UI visibility is never treated as authorization.

### 8.2 Account deletion and retained tenant data

A newly registered user is provisioned as the owner of a personal Tenant and Workspace. The current schema intentionally uses restrictive foreign keys for Tenant creators and Tenant membership so user deletion cannot cascade into retained business/personal records.

The profile deletion endpoint now checks both Tenant memberships and created Tenants before logging the user out or attempting physical deletion. If either relationship exists, it returns an account-level validation error and leaves the user session and Tenant data untouched. Users without Tenant relationships retain the existing password-confirmed account deletion path.

**Open product/platform dependency:** complete account deletion for Tenant-linked users requires an explicit lifecycle policy and workflow (for example, ownership transfer, tenant closure/retention, or anonymization). Until that policy exists, the application fails closed rather than returning a database exception or deleting retained workspace data.

### 8.3 Server-enforced plan quota and read-only workspaces

Business workspace write entitlement is evaluated centrally by `EntitlementService`. Existing workspaces are not deleted on downgrade. The service deterministically grants write capability to the oldest business workspaces up to the plan's configured quota (creation timestamp, then ID); remaining business workspaces are read-only.

The entitlement is enforced in backend authorization paths for workspace administration, branch and organization mutation, financial account/ledger/budget/reference writes, and shared operations/inventory/sales/cashbox writes. Shared Inertia props expose the same calculation as `tenancy.workspaces[].isReadOnly` for presentation, but the server-side authorization check remains authoritative.

Workspace membership maintenance and revocation of pending invitations remain available to the Workspace owner while the Workspace is read-only, so access can still be reduced or repaired. New invitations are blocked. Existing valid invitations may be accepted; the newly added member inherits only read access because all subsequent write paths still enforce the workspace entitlement.

The current oldest-first policy is deterministic and intentionally conservative. A future product decision may replace it with an explicit user-selected priority, but any such change must preserve existing data and remain enforced server-side.

### 8.4 Password changes and authenticated session invalidation

- The web middleware stack includes Laravel's session authentication middleware. Each authenticated web session is bound to the user's current password hash.
- Password changes require the current password and call Laravel's other-device logout mechanism before replacing the password. The current request refreshes its session password hash at the end of the request; stale sessions are rejected on their next web request.
- Password reset rotates the user's remember token. Stale sessions are also rejected by the same password-hash check.
- Two-factor management and passkey enrollment/management require recent password confirmation.
- Tests cover stale-session rejection after a password change, dispatch of the other-device logout event, remember-token rotation after password reset, and password-confirmation guards for 2FA/passkey routes.

### 8.5 Subscription plan changes require an identified Tenant owner

Every plan-change operation now requires an authenticated actor. The active Tenant must match the Tenant being changed, and the actor must have an owner membership in that same Tenant. Actor-less plan changes are intentionally not exposed through the application service; a future billing/system integration must introduce a separately authenticated and explicitly scoped system capability rather than bypassing owner authorization.

### 8.6 Workspace summary disclosure follows active membership

Shared Inertia props no longer enumerate every Workspace in the active Tenant. They are queried through the authenticated user's Workspace memberships and include only memberships marked active in that Tenant. This prevents a user invited to one Workspace from receiving the names, organization labels, or branch counts of other Tenant Workspaces to which they do not belong.

The shared `businessWorkspace.canCreate` affordance is also owner-scoped: only a Tenant owner with an active subscription and remaining entitlement receives `true`. This is a presentation hint; `CreateBusinessWorkspace` still enforces Tenant ownership and plan quota on the server.

### 8.7 Rate limits for sensitive actions

Sensitive Core Platform actions now have explicit route-level limits in addition to authentication, Tenant membership, and authorization checks:

- Tenant switching: 10 requests/minute.
- Workspace creation: 5 requests/minute.
- Branch create/update/delete: 20 requests/minute; Organization updates: 15 requests/minute.
- Workspace invitation create/accept/show/revoke: 5/5/10/10 requests/minute respectively.
- Membership create/update/remove: 5/20/20 requests/minute.
- Profile update/delete and password update: 10/6/6 requests/minute.
- Fortify login and two-factor challenge: 5 requests/minute; passkey operations: 10 requests/minute.

These limits reduce abuse and repeated sensitive attempts; they do not replace the server-side authorization checks. Route-level throttle contracts are covered by `SensitiveRouteRateLimitTest`.

### 8.8 Invitation preview privacy

The invitation token is high entropy and stored as a SHA-256 hash. In addition, an authenticated account whose email does not match the invitation receives only generic Workspace/Tenant/inviter labels and a masked email value. Workspace, Tenant, and inviter details are queried and disclosed only after the email match succeeds. Acceptance independently rechecks the email match inside the transactional invitation service.

### 8.7 Tenant-owner and subscription lock ordering

Business Workspace creation and subscription-plan changes both acquire locks in the same order: the actor's `tenant_user` membership row first, then the active `subscriptions` row. Workspace creation re-checks the Tenant owner role under that lock and performs the entitlement/quota check in the same transaction. This closes the gap between a pre-transaction role check and the write, and serializes concurrent quota consumption without relying on the Inertia `canCreate` hint.

### 8.8 Password reset revokes database-backed sessions

After a successful Fortify password reset, the user's remember token is rotated and all rows for that user are deleted from the configured database session table, using the configured session connection and table name. This invalidates previously authenticated database-backed sessions rather than relying on remember-token rotation alone. Other session drivers require their own revocation mechanism and are not represented as covered by this database cleanup.

### 8.9 Tenant isolation also applies to bulk Eloquent writes

Tenant-scoped Eloquent builders must remain safe for bulk `update` and `delete` operations, which do not execute per-model saving/deleting hooks. Regression tests assert that a user operating in Tenant B cannot bulk-update or bulk-delete a Workspace belonging to Tenant A. Cross-tenant and cross-workspace Branch-to-Organization references are also rejected by the composite database foreign key, not only by application validation.

### 8.10 Account deletion preserves Tenant-owned records

The profile page and destructive endpoint use the same `canDeleteAccount` predicate. Physical account deletion is blocked while the user has any Tenant membership or has created a Tenant, preventing cascade-freeze or loss of workspace ownership through an account deletion attempt. The profile UI explains the restriction and hides the destructive action. Ownership transfer and membership-resolution workflows remain a product follow-up; this guard does not claim those workflows exist.


### 8.11 Mail delivery and queue transaction boundary

- The local `.env.example` intentionally uses `MAIL_MAILER=log`; this is a development default, not evidence of production email delivery. A production deployment must configure a supported SMTP/API transport, provision credentials outside Git, set a verified sender identity, and perform delivery smoke tests for registration verification, password reset and Workspace invitations. Confirm receipt at the destination mailbox/provider rather than treating an HTTP success or local log entry as delivery proof.
- The current repository tree contains no application Job classes or queued listeners. Workspace invitation creation persists the invitation and audit event inside `DB::transaction`, then calls the non-`ShouldQueue` `WorkspaceInvitationNotification` synchronously after that transaction has returned. This current path therefore does not enqueue a job against uncommitted invitation state.
- The asynchronous queue connections still specify `after_commit=false`. Before introducing a queued job or queued notification from a transactional service, dispatch it with Laravel's `afterCommit()` semantics or set and verify the connection's after-commit behavior; add regression tests proving rollback suppresses dispatch and committed state is visible to the worker.
- No production SMTP credentials, actual delivery, queue worker, or host supervisor configuration were available to verify during this repository review. These remain deployment-owner checks, not claims of completed production validation.


### 8.12 Custom Workspace role grants are scoped to one Tenant and Workspace

Custom role permissions are not resolved from a role key alone. The server-side resolver requires the active Tenant context and the exact Workspace ID, then loads permissions only from the matching `tenant_id`, `workspace_id`, and `role_key` tuple. A custom role lookup without a Workspace ID, without an active Tenant, or against another Workspace returns no permissions. Built-in `owner`, `admin`, `manager`, and `member` capabilities remain defined centrally and are not loaded from custom-role rows.

All permission consumers that evaluate custom roles must pass the Workspace being authorized. This includes Workspace authorization, member and role management, branch staff access, branch transfers, audit visibility, branch/vertical reports, and Inertia capability sharing. A permission shown in Inertia is still only a presentation hint; every protected server action resolves the same scoped capability before reading or mutating data.

Regression coverage in `WorkspaceRolesTest` verifies that a custom role can grant its configured capability in its own Workspace, cannot grant that capability in another Workspace under the same Tenant, and grants nothing when the Workspace context is omitted. The feature suite must be green on both SQLite and MySQL 8.4 before this change is considered verified.


### 8.13 Access-control matrix and quota race coverage

The built-in role matrix, custom permission catalog, Branch authority boundaries, and regression-test map are maintained in [Access-Control Matrix](access-control-matrix.md). The MySQL concurrency suite now exercises two independent requests competing for the final Workspace member seat and the final Branch quota slot; each race must commit only one creation.
