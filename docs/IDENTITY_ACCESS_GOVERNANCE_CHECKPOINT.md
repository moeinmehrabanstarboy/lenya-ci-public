# Identity Access Governance — Development Checkpoint

Last refreshed: 2026-12-23  
Dedicated branch: \`feature/lenya-identity-access-governance-v5\`  
Repository: \`moeinmehrabanstarboy/lenya-ci-public\`

## Git state

- Dedicated branch: `feature/lenya-identity-access-governance-v5`.
- Latest source-code commit validated: `d75d6247bafba6bdd5288c9179fdceafd79f1526`; current branch HEAD before this Checkpoint refresh: `ff33549f8b5b354e3abc970db74cba35d4c0585e` (docs-only after the source commit).
- Latest observed `development`: `e25cab1e36801f95fff6ec71b6e9a60d23a32229`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: **129 ahead / 61 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. The branches are diverged. No rebase, merge or cherry-pick is authorized.
- No write to `development` or `main` was made. No PR integration was performed. All changes remain on the dedicated feature branch.

## Implemented

### Custom Workspace roles
- Workspace ownership is not assignable. WorkspacePermission::isAssignableRole returns false for owner while the built-in owner permissions remain resolvable for the current owner. ManageWorkspaceMembers rejects owner for direct add/update; CreateWorkspaceInvitation and AcceptWorkspaceInvitation reject owner, including legacy or forged invitation records. Only the locked ownership-transfer acceptance workflow can promote a member to owner.

- Expanded \`ManageWorkspaceRoles\` to create, update, copy and delete custom roles.
- Role update/copy resolves the role only under the exact Tenant + Workspace + role key.
- Unassigned role edits preserve the existing identity. For assigned roles, edit uses a new UUID and transactionally moves all membership/invitation references while respecting the database's immutable-assigned-role triggers; the previous row is retired only after it has no references. Copy receives a fresh UUID and copies no assignments.
- Workspace Owner/Admin checks, active membership checks and actor-held permission delegation checks are enforced at the service boundary.
- Reserved system role names are rejected; duplicate names are checked case-insensitively within the Workspace.
- Removed the initially-added arbitrary 50-role cap; no custom-role quota was defined by the current entitlement catalog.
- Added PATCH update and POST copy endpoints; removed duplicate POST/DELETE role route declarations.
- Added UI controls for create/edit/cancel/copy and retained existing role display/delete flows.
- Added audited role update/copy events with bounded before/after permission snapshots and old/new role IDs and UUIDs. The audit metadata allowlist, validator and payload size guard were updated consistently.

### Workspace ownership transfer
- Request and response services now lock/recheck account rows and Tenant membership rows in stable ID order.
- Sender and recipient must be enabled accounts and active members of the same Tenant; recipient must be an active Workspace member.
- Acceptance rechecks both parties, transfer state/expiry, Workspace archive state and exact active owner count in the same transaction.
- Recipient promotion, transfer acceptance and former-owner demotion are committed atomically. If sender/recipient eligibility has changed, the transfer is cancelled and ownership is not altered.
- Added regression tests for disabled recipients, inactive Tenant members and a sender disabled after the transfer request.

### Account deletion review
- Extracted the existing physical-deletion eligibility rule into \`AccountDeletionEligibility\`.
- Unlinked accounts retain the password-confirmed physical deletion path. Accounts with Tenant/Workspace/Branch membership history or Tenant creator/owner references are not physically deleted by this feature.
- Added request, cancel and platform-admin review services, models, event history and migrations.
- New profile routes require recent password confirmation. A user can cancel only a still-pending request.
- Platform admin review is allowlist-protected, blocks self-review, and supports pending → in_review → rejected or approved_for_manual_processing transitions.
- Approval means manual processing only; it does not delete, disable or anonymize the account.
- Request transition events are append-only through Eloquent model hooks. No DB trigger was added because the previous identity branch showed broad legacy-suite regressions from restrictive triggers.
- Platform Admin queue and profile status/request UI were added. Internal admin review notes are not exposed in the account profile.
- Profile copy is translated for fa/en/zh/fr/ru.
- Added a conservative retention-policy document. No retention period or automatic anonymization is assumed without product/legal approval.

### Membership and API lifecycle follow-up
- Invitation acceptance now locks the account, rejects `disabled_at` accounts, locks the Tenant membership and rejects an existing inactive Tenant membership. It creates an active Tenant membership only when no Tenant membership row exists; accepting a Workspace invitation cannot reactivate a suspended Tenant member.
- Workspace restore now locks/rechecks the account, active Tenant membership and active Workspace-owner membership before checking archived state and plan capacity.
- Public API token authentication now requires the token owner account to be enabled and the exact Tenant membership to be `active`, in addition to the existing token revocation/expiry/hash, exact Workspace, active Workspace membership, Branch scope and API scope checks. This closes the stale-Workspace-membership path after Tenant suspension.
- Added tests for disabled/inactive API token owners, disabled/inactive invitation recipients, and disabled/suspended Workspace restore callers. Duplicate test imports/methods found during CI review were removed.

### Runtime route coverage

- Latest runtime route artifact: `17688540535`, generated from route-definition snapshot `71adb14080b0c23f8b48ffb8dc4fb1e461476f27`. No route definition file changed after that snapshot.
- **748** runtime Laravel routes; **0** unresolved Controller/method references.
- **416** browser Workspace routes across **47** Controller classes; all carry `auth`, and **363** also carry `verified`.
- **27** versioned token API Workspace routes across two controllers; all carry `api.token` plus `api.scope:...`. Total browser/API Workspace routes: **443** (416 + 27), correcting the earlier estimate 449.
- **71** browser Workspace routes carry only the generic `web;auth;verified` tuple and rely on controller/service authorization checks; the remaining 345 carry additional Tenant/Workspace/module/throttle middleware.
- **75** routes without the ordinary `auth` or `api.token` alias are classified by alternate AI-session, guest, public, signed callback, DevTools, health and private-storage boundaries in the route matrix.
- The two Laravel 13 local private-storage routes require signed URL/upload boundaries; they are not arbitrary anonymous file endpoints.

### Documentation
- Added \`docs/security/identity-route-permission-matrix.md\`.
- Added \`docs/security/identity-data-retention-policy.md\`.
- The matrix contains the full runtime route inventory and identity/Workspace middleware classifications. It does not prove every service-level Permission/Policy branch for every business action.

## Changed files

- \`app/Http/Controllers/PlatformAdmin/AccountDeletionRequestController.php\` (new)
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Http/Middleware/EnsureGrowthPlatformAdmin.php`
- \`app/Http/Controllers/Settings/ProfileController.php\`
- \`app/Http/Controllers/Workspaces/WorkspaceMembersController.php\`
- \`app/Models/AccountDeletionRequest.php\` (new)
- \`app/Models/AccountDeletionRequestEvent.php\` (new)
- \`app/Services/Audit/RecordAuditEvent.php\`
- \`app/Services/Identity/AccountDeletionEligibility.php\` (new)
- \`app/Services/Identity/CancelAccountDeletionRequest.php\` (new)
- \`app/Services/Identity/RequestAccountDeletion.php\` (new)
- \`app/Services/Identity/ReviewAccountDeletionRequest.php\` (new)
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- \`app/Services/Workspaces/ManageWorkspaceRoles.php\`
- `app/Services/Workspaces/RestoreBusinessWorkspace.php`
- \`app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php\`
- \`app/Services/Workspaces/TransferWorkspaceOwnership.php\`
- \`database/migrations/2026_12_23_130001_create_account_deletion_requests_table.php\` (new)
- \`database/migrations/2026_12_23_130002_create_account_deletion_request_events_table.php\` (new; explicit short MySQL FK name)
- \`resources/js/lib/locale.ts\`
- \`resources/js/pages/admin/account-deletion-requests/index.tsx\` (new)
- \`resources/js/pages/admin/dashboard.tsx\`
- \`resources/js/pages/settings/profile.tsx\`
- \`resources/js/pages/workspaces/members/index.tsx\`
- \`routes/growth.php\`
- \`routes/settings.php\`
- \`routes/web.php\`
- \`tests/Feature/Settings/AccountDeletionRequestTest.php\` (new)
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/PlatformAdmin/PlatformAdminDashboardTest.php`
- `tests/Feature/Workspaces/WorkspaceArchiveLifecycleTest.php`
- \`tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php\`
- \`tests/Feature/Workspaces/WorkspaceRolesTest.php\`
- \`docs/security/identity-route-permission-matrix.md\` (new)
- \`docs/security/identity-data-retention-policy.md\` (new)

## Migrations

1. `2026_12_23_130001_create_account_deletion_requests_table.php`
2. `2026_12_23_130002_create_account_deletion_request_events_table.php`
3. `2026_12_23_170000_create_workspace_permission_definitions_table.php`

The account-deletion event migration uses explicit foreign-key name `acct_del_req_event_request_fk` to remain within MySQL identifier limits. The custom Permission migration uses a composite Tenant/Workspace foreign key and scoped unique constraints.

## Added regression coverage

- \`WorkspaceRolesTest\`: 4 tests for assigned role re-key/reassignment, stable unassigned role identity, isolated role copy and reserved system names.
- \`WorkspaceOwnershipTransferTest\`: 3 tests for disabled/inactive accounts and sender eligibility changing after a request.
- \`AccountDeletionRequestTest\`: 7 tests for manual-review request, cancellation, unlinked-account behavior, admin workflow, allowlist/self-review rejection and append-only event behavior.
- Total new/extended focused cases: **24** across custom roles (6), ownership transfer (3), account deletion review (7), disabled platform-admin guard (1), invitation acceptance (3), Workspace restore (2), and Public API token boundary (2).

## Actual CI status

### Exact source validation — `d75d6247bafba6bdd5288c9179fdceafd79f1526`

- `security-audit` run `51404411174`: **success**.
- `operations-mysql` run `51404411144`: **success**. MySQL 8.4 migrations, the complete Laravel PHPUnit suite, and rollback/reapply of the latest migrations all completed.
- `tests` run `51404411300`: **completed with Frontend contract failure**. These steps succeeded: route inventory export/upload, AI load-test tooling validation, full SQLite PHPUnit, SQLite purchase-receipt integrity tests, SQLite workflow regressions, SQLite migration rollback/reapply, frontend dependency install, Wayfinder generation, Static Quality and public OpenAPI lint.
- Frontend contract step: **587/624 passed, 37 failed**. None of the three mission-owned Auth/Settings contracts failed: `password visibility controls use locale-aware accessible names`, `security settings use the selected locale and preserve LTR credential fields`, and `appearance controls retain accessible selection and locale wiring` all passed. Session revocation and account deletion permission/password-guard contracts passed too.
- The remaining 37 failures are outside this mission: Announcements 2; Assistant4 3; CoreWorkspace 1; Dashboard 5; DesignSystem 6; Financial 2; PersianCalendar 6; PersonalFinance 3; SPA 1; SharedOperations 5; WorkstreamThree 3.
- The DesignSystem permission-aware shortcuts test fails before reaching its permission assertions because `read` is undefined; the companion shortcut-title test expects 104 entries while the current dictionary has 105. These are parallel UI test/fixture issues, not demonstrated access-control bypasses.
- `Build frontend` was **skipped** by the main tests workflow because the global Frontend contract step failed. A separate exact-source Build probe then succeeded: run `51407759260` checked out source `d75d624`, installed PHP/frontend dependencies, generated Wayfinder and completed `npm run build` (`built in 32.95s`).
- The temporary Build probe workflow was removed after success; no temporary CI workflow remains on the feature branch.
- Oxfmt workflow run `51403052970` succeeded on the two Settings contract files. The temporary formatter workflow was also removed.
- No local PHP/PHPUnit/MySQL/frontend build was run in this remote-only session.

## Remaining work / limitations

1. Frontend contract suite still has 37 failures in parallel non-identity workstreams; those owners should correct their own tests/implementation. Do not copy unrelated dashboard/finance/calendar/operations/announcements/design-system UX changes into this identity branch.
2. The independent frontend build on exact source `d75d624` succeeded. Rerun the whole tests workflow after the parallel Frontend contracts are resolved to obtain a fully green all-in-one pipeline.
3. Dynamic Workspace Permission definitions, scoped role assignment, audit and guarded deletion are implemented. They are metadata and assignable role grants; every concrete business service must explicitly enforce its dynamic key before that key protects a real operation.
4. The permission resolver reads grants directly from the database, so there is no permission cache to invalidate.
5. No account anonymization or automatic deletion of linked accounts is implemented. Legal/product retention decisions and shared-data ownership rules must be approved before any irreversible erasure workflow is added.
6. No permanent Workspace deletion is added; the existing archive/restore flow retains data.
7. Runtime route inventory remains valid while route files stay unchanged; regenerate it after any route-definition edit.

## Exact next step

The identity-owned Auth/Settings contracts, SQLite backend tests, MySQL suite, security audit, static quality, OpenAPI lint and standalone Frontend build are green. The only outstanding global CI blocker is 37 Frontend contract failures in parallel workstreams. Keep this branch isolated; never merge without explicit Moein approval.

## Latest continuation checkpoint — 2026-12-23 (Assistant 3)

- Source-code head validated: `d75d6247bafba6bdd5288c9179fdceafd79f1526`; current branch HEAD before this Checkpoint update: `ff33549f8b5b354e3abc970db74cba35d4c0585e`.
- Current `development`: `e25cab1e36801f95fff6ec71b6e9a60d23a32229`; `main`: `0339f608ea3055254128e7008210a1311838a14d`; comparison: 129 ahead / 61 behind, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`.
- MySQL 8.4 run `51404411144`: **success** (migrations + complete Laravel suite + rollback/reapply). Security audit `51404411174`: **success**.
- Tests run `51404411300`: full SQLite PHPUnit, purchase-receipt, workflow and SQLite migration rollback checks; Static Quality; OpenAPI lint; frontend dependency install and Wayfinder succeeded. Frontend contracts: **587/624 pass, 37 fail**, all identified in parallel non-identity workstreams. The three Auth/Settings tests owned by this mission passed.
- Independent Build run `51407759260`: **success**. It checked out exact source `d75d624`, installed PHP and frontend dependencies, generated Wayfinder, and ran `npm run build`; Vite completed in 32.95s.
- Temporary formatter and build-probe workflows were both removed; no temporary CI workflow remains.
- No writes to `main`/`development`, no merge/rebase.


## Assistant 3 — identity/access governance continuation (2026-12-24)

- Authorized workstream remains only `feature/lenya-identity-access-governance-v5`; current source head before this checkpoint commit: `4f88b4639231cdf562fd380180982f0566fa421d`.
- Protected references at this checkpoint: `development=e7a2f6a7262a1b2f5e37ae0320c839f340fc66b3`, `main=0339f608ea3055254128e7008210a1311838a14d`. Comparison: **144 commits ahead / 108 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. No merge, rebase, cherry-pick or writes to protected branches.
- Re-authorized this exact branch in `AGENTS.md` and `docs/coordination/branch-governance.md`; scope is limited to identity, Workspace membership/RBAC, governance and account-deletion review.
- Hardened `ManageWorkspaceRoles`: after optimistic authorization, lock and recheck the account, active Tenant membership and active Workspace owner/admin membership before role mutation.
- Hardened `ManageWorkspaceMembers`: add/update/remove now repeat the actor identity and `members.manage` check under row locks (account → Tenant membership → Workspace membership), preventing stale grants after concurrent disablement/suspension.
- Added regression coverage for backend enforcement of Workspace custom grants, disabled/inactive role administrators, and disabled/suspended member managers. Removed the undocumented 40-custom-permission count cap and added a 41-definition regression test. Corrected stale role-update documentation.
- Updated `spomky-labs/pki-framework` in `composer.lock` from vulnerable `1.6.4` to signed upstream release `1.6.5` (tag commit `4f6f5a392a0175e7a2dd90c040325b669bbcfd1f`); existing `symfony/polyfill-intl-normalizer` lock entry satisfies its new requirement. No unrelated package updates.
- CI evidence: `security-audit` run `51450250311` succeeded on the dependency-update commit; `security-audit` run `51450494071` and `operations-mysql` run `51450493953` succeeded on the subsequent exact code line. Run `51537053666` also passed security audit on `626e9db`. On `c8fd843`, run `51450494079` stopped at Static Quality due only to test import/blank-line formatting in `WorkspaceRolesTest.php`; those formatting issues were corrected in later commits. The exact current source run `51537227072` security audit passed; `51537227002` MySQL and `51537227013` Tests were still running/queued when checkpointed.
- The previous full tests workflow on `d75d624` had 37 Frontend contract failures in parallel non-identity workstreams (587/624 passed); the full Frontend contract suite has not yet been rerun successfully on the latest source. Do not copy unrelated workstream fixes into this branch.
- Validation limitation: no local PHP/PHPUnit/MySQL/frontend commands were available in this remote-only session. Report only CI results tied to their exact SHAs.
- Remaining: wait for exact-head `51537227013` and `51537227002` results; fix any identity-owned failures; rerun exact-head validation after final corrections. Reconcile the 108-commit development divergence only through coordinator review—do not rebase or merge here. Linked-account erasure/anonymization remains out of scope until product/legal retention approval.
