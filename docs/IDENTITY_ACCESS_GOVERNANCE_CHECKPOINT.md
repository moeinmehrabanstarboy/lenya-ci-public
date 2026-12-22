# Identity, Access and Workspace Governance — Development Checkpoint

- Date: 2026-12-22
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-identity-access-governance-v2`
- Checkpoint commit: `47ae83fbdc8218aadb74aecd01ec6591b3a8fddb` (this document update will create the next commit)
- Branch creation base: `86aa3762671f5a6b6a9c64f0f5db4cb92c188773` on `development`.
- Latest observed refs during this continuation: `development=10b58492eae2775a596f53caf737d9437d9dbbd8`; `main=0339f608ea3055254128e7008210a1311838a14d`.
- The original `feature/lenya-identity-access-governance` branch already existed and was substantially diverged. This v2 branch was created to keep that branch untouched. Neither branch has been merged, rebased or cherry-picked into `development` or `main`.

## Delivered in this continuation

### Identity and authorization boundaries
- Persisted user enabled-state, active Tenant membership and active Workspace membership are rechecked at service boundaries rather than relying on stale in-memory models or request middleware alone.
- Transactional write paths lock actor, Tenant membership, Workspace membership and Branch scope in deterministic order where applicable.
- Hardened Workspace and Branch member administration, Tenant member status changes, invitation create/accept/decline, Tenant/Workspace switching, Workspace leave/restore, ownership transfer and transfer response.
- Added safe custom Workspace role update/copy routes and UI. Roles with any membership or invitation history are immutable, including inactive history. They can be copied into a new role; used roles cannot be edited or deleted. Copy/update operations are tenant/workspace-scoped, allow-list normalized, quota checked and audited.
- Removed duplicate custom-role create/delete route registrations and added the PATCH update and POST copy endpoints.

### Financial, operations and platform services
- Revalidated actor and branch scope inside financial document and cheque mutation transactions; payroll authorization and compensation branch scope now use persisted locked membership state.
- Applied lock-aware account/membership checks to shared operations, store catalog, gaming, hospitality, restaurant, manufacturing, procurement, project accounting, rental, industry workflows, loyalty and business-financial integration services.
- Revalidated subscription plan changes, cancellation/resume and personal-finance entitlement checks.
- Hardened API-token, SMS and webhook service actor boundaries.
- Hardened tax fiscal-memory, credential, provider-schema, invoice assignment and lifecycle-revision write services.
- Import processing revalidates the originating actor at upload, mapping, preparation, row-batch persistence, confirmation and processing stages. Export lease/finalization revalidates the original actor, scope and permission; an invalidated creator cannot finalize a private export.
- Scheduled financial and cheque reminders suppress or stop work for disabled/inactive actors or recipients. Hospitality due-stay notifications check recipient account, Tenant/Workspace and Branch/Workspace-wide eligibility. Points-expiry reminders skip disabled accounts. System-owned durable outbox delivery is kept distinct from user-attributed creation/finalization.

### AI and personal data
- AI session middleware rejects disabled accounts.
- AI tool permission filtering and invocation require enabled account, active Tenant membership and valid Workspace.
- Workspace knowledge read/delete paths revalidate account and Workspace access.
- Private/workspace AI memory, audit-event attribution, user activity and personal preference services use persisted actor state at service boundaries.

### Regression coverage added
- Custom role update/copy, immutable assigned-role behaviour and role audit events.
- Suspended Tenant and disabled account checks for workspace/branch membership, invitations, Tenant owner actions, ownership transfer, personal finance entitlement, financial cheque writes and subscription operations.
- Import/export creator revocation during queued processing, points ledger/reward reminders, activity event provenance, settings preference reads/writes, AI memory access, audit actor checks and scheduled hospitality recipient filtering.
- Relevant pre-existing AI, Tax and security tests in the branch base were retained.

### Documentation
- Added `docs/security/identity-route-permission-matrix.md` for source-level route, identity, role, Tenant, Workspace, branch, export and AI access boundaries. It explicitly states that a runtime `route:list` comparison is still pending.
- This checkpoint supplements the existing `docs/DEVELOPMENT_CHECKPOINT.md`; no historical entries were rewritten.

## Changed areas

- `app/Support/Workspaces/`, `app/Support/Financial/`
- `app/Services/Workspaces/`, `app/Services/Tenancy/`, `app/Services/Invitations/`
- `app/Services/Financial/`, `app/Services/Payroll/`, `app/Services/Subscriptions/`
- `app/Services/Operations/`, `app/Services/Gaming/`, `app/Services/Hospitality/`, `app/Services/Restaurant/`, `app/Services/Manufacturing/`, `app/Services/Procurement/`, `app/Services/Projects/`, `app/Services/Rental/`, `app/Services/IndustryWorkflows/`, `app/Services/Loyalty/`
- `app/Services/Integrations/`, `app/Services/DataExchange/`, `app/Services/Tax/`, `app/Services/Audit/`, `app/Services/UserActivity/`, `app/Services/UserPreferences/`, `app/Services/PlatformMissions/`
- `app/Ai/Core/`, `app/Ai/Knowledge/`, `app/Ai/Actions/`, `app/Ai/Memory/`
- `app/Console/Commands/`, `routes/web.php`, `routes/console.php`
- Corresponding regression tests under `tests/Feature/`
- `resources/js/pages/workspaces/members/index.tsx`
- `docs/security/identity-route-permission-matrix.md`, `docs/DEVELOPMENT_CHECKPOINT.md`, this checkpoint.

## Validation status

- No PHPUnit tests, migrations, formatter, PHPStan, TypeScript, frontend contract suite, production build, browser/accessibility checks, security scan or CI result has been run or is claimed as passing.
- This is intentional: implementation and test coverage are being completed before the consolidated final verification phase.
- The Tenant membership lifecycle test fixture was checked after insertion and moved back inside its test class; its closing class brace is present.
- The latest `development` delta after the branch base was reviewed. Its only overlapping backend file change was the cheque register's `workingCalendar` Inertia payload; this six-line change was selectively ported. Other newer Development files were not copied. No rebase/merge was performed.
- `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; no writes were directed to it.

## Remaining work

1. Finish source review of remaining direct-service and queued/scheduled user-attributed entry points. Keep system-owned durable outbox work clearly separated from actor-attributed actions.
2. Complete privacy export, analytics-consent and data-retention boundary documentation without assuming legal retention periods or physical erasure policy.
3. At the final stage, reconcile the full registered route inventory using local `php artisan route:list`, then compare all methods/middleware/controllers/services against the route matrix.
4. Run targeted feature tests, full PHPUnit, SQLite and MySQL concurrency suites, PHP static analysis/formatting, frontend contracts, TypeScript, production build, browser/accessibility checks and security checks. Record actual outputs and fix confirmed failures.

## Next exact action

Continue the source-level audit of the remaining scheduled and direct-service authorization paths; then finish privacy/export documentation. Keep all work on `feature/lenya-identity-access-governance-v2`. Do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.
