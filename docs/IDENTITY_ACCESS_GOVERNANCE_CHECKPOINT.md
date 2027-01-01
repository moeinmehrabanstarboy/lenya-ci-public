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


## Assistant 3 — final scope and validation checkpoint (2026-12-24)

### Repository state

- Dedicated branch: `feature/lenya-identity-access-governance-v5`.
- Last source-code commit validated by CI: `fea39a911f37c4e3c8495d006a62bff993a5d514` (`test(identity): tolerate wrapped permission length expression`).
- Checkpoint commit is documentation/cleanup only; it removes the temporary `.github/workflows/identity-v5-static-diagnostics.yml` workflow used during diagnosis.
- Development at final review: `fd52f4be948eb0c03af36d7618576b390b3e83af`.
- Main at final review: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison at review: **174 commits ahead / 153 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`.
- There are **11 paths changed on both sides** since the common base: `composer.lock`, `docs/DEVELOPMENT_CHECKPOINT.md`, `package.json`, `resources/js/lib/locale.ts`, `resources/js/pages/admin/dashboard.tsx`, `resources/js/pages/settings/privacy.tsx`, `routes/settings.php`, `routes/web.php`, `tests/Frontend/Auth/auth-localization.test.mjs`, `tests/Frontend/Settings/security-localization.test.mjs`, and `tests/Frontend/Settings/settings-localization.test.mjs`. These are potential reconciliation/conflict points; no merge/rebase/cherry-pick was performed.
- No PR is open for this branch. No write was made to `development` or `main`.

### Mission implementation status

- **Permission and route governance:** Identity/Workspace route matrix and broader access-control matrix are maintained. The CI exports the runtime Laravel route inventory. Tenant context, enabled account, active Tenant membership and active Workspace membership are rechecked at service boundaries. The identity matrix documents that frontend capability flags are presentation-only and the backend is authoritative.
- **Custom roles:** UI and backend support create, update, copy, delete, display, grouped permission selection, delegated-grant checks, role reference reassignment, reserved built-in role protections, audit events and concurrency rechecks. Assigned role updates use a replacement identity and transactional member/invitation reassignment.
- **Workspace-specific permissions:** Definitions are tenant/workspace scoped, validated, manageable from the Workspace UI, assignable to custom roles, resolved only in the exact Workspace and audited. Backend regression coverage verifies an authorized custom grant and denial for an ordinary member. There is intentionally no permission cache: the resolver reads persisted grants so a role/definition change applies on the next authorization call. A definition is a grant identifier, not an automatic route grant; each concrete service operation that uses a custom key must call the authoritative Workspace authorization boundary with that exact key.
- **Entitlements:** Permission and plan/entitlement gates remain separate; a role grant cannot bypass member or business-workspace plan limits.
- **Ownership transfer:** Locked two-party transfer flow, recipient/account/Tenant checks, password confirmation, expiry/decline/cancel, single-owner invariant, audit history and rollback-safe transaction coverage are present.
- **Membership lifecycle:** Invitation create/accept/decline/revoke/resend, expiry and hashed-token checks, member role/status mutations, bulk status, leave/revoke, inactive membership history, multi-Workspace independence and account disablement checks are covered.
- **Workspace lifecycle:** Owner-only archive and guarded restore retain data, validate outstanding invitations/transfers and recheck plan capacity. Permanent Workspace erasure is not added.
- **Account deletion and retention:** Unlinked accounts retain the password-confirmed physical-deletion path. Accounts with Tenant/Workspace/Branch history use request/cancel/admin-review workflow; approval is only for manual processing and does not erase, anonymize or disable the account. The retention policy explicitly requires product/legal decisions before irreversible shared-data processing.
- **Security and race conditions:** Workspace role/member/permission-definition changes lock and recheck account, Tenant membership and Workspace membership. Audit records cover sensitive role/permission, membership, ownership and account-deletion transitions.

### Test inventory and exact CI evidence

Mission-focused feature test files currently contain:
- Workspace role/RBAC: **28** tests.
- Ownership transfer: **15** tests.
- Workspace membership lifecycle: **13** tests.
- Workspace archive/restore lifecycle: **8** tests.
- Account-deletion requests/review: **8** tests.

Exact source SHA `fea39a911f37c4e3c8495d006a62bff993a5d514`:
- `tests` run **51561049907**: full SQLite PHPUnit suite **success**; receipt integrity **success**; workflow regression **success**; SQLite migration rollback/reapply **success**; Static Quality **success**; OpenAPI lint **success**. Frontend contracts: **590/627 passed, 37 failed**. The three identity-owned RBAC contracts passed (test cases 602–604). The 37 failures are in parallel workstreams (Announcements, Store/POS, Dashboard/Design System, Financial/Personal Finance, Persian Calendar, SPA and Shared Operations); no unrelated fixes were copied into this branch. The workflow build step was skipped because the global Frontend contract step failed.
- `operations-mysql` run **51561049871**: **success**, including migrations, complete Laravel suite and rollback/reapply.
- `security-audit` run **51561049802**: **success**.
- `identity-v5-static-diagnostics` run **51561049882**: **success**. Changed-PHP formatting, frontend lint (391 files, no warnings/errors), Oxfmt, TypeScript, RBAC contracts (**3/3**) and standalone production build (**23.89 seconds**) all succeeded.
- The standalone build reports a non-blocking large-chunk warning for the locale bundle; performance/chunk-splitting work belongs to its owning frontend workstream.

### Remaining blockers / handoff boundaries

1. The global Frontend contract suite still has 37 failures owned by parallel workstreams. They must be fixed by those owners and the full suite rerun.
2. The branch is 153 commits behind the current development reference and has 11 overlapping changed paths. The original mission prohibits rebase/merge/cherry-pick without separate explicit authorization. A coordinator must reconcile these overlaps before merge review.
3. Automatic anonymization/deletion for linked accounts and permanent Workspace erasure remain deferred until a product/legal retention schedule and approval workflow are explicitly approved.
4. Custom Workspace permission definitions are not automatic grants to arbitrary existing routes. A service must request the exact custom permission key; no operation is implicitly opened by defining or assigning a label.
5. The local WAMP environment was not available in this remote GitHub session. Validation evidence above is CI-only.

### Changed-file groups in this continuation

- Identity services/models/controllers: `ManageWorkspaceRoles`, `ManageWorkspaceMembers`, `ManageWorkspacePermissionDefinitions`, `WorkspacePermission`, `WorkspacePermissionCatalog`, account-deletion services/controllers/models.
- Persistence: the three identity migrations `2026_12_23_130001_create_account_deletion_requests_table.php`, `2026_12_23_130002_create_account_deletion_request_events_table.php`, and `2026_12_23_170000_create_workspace_permission_definitions_table.php`.
- Frontend/test: `resources/js/lib/locale.ts`, `resources/js/pages/workspaces/members/index.tsx`, `tests/Frontend/Workspaces/workspace-members-roles-localization.test.mjs`, `package.json`, `composer.lock`.
- Governance docs: `docs/security/identity-route-permission-matrix.md`, `docs/security/access-control-matrix.md`, `docs/security/identity-data-retention-policy.md`.
- No migration, route or service code was changed by the checkpoint/diagnostic-workflow cleanup commit itself.

### Final disposition

The identity-specific implementation and its backend/MySQL/security/static/build validation are complete. The branch is **not marked ready to merge** while the 37 cross-workstream frontend failures and 153-commit development divergence remain unresolved. Keep all work on this feature branch; do not merge, rebase or cherry-pick.



## Continuation review — 2026-12-24 (latest GitHub verification)

### Verified branch references
- Workstream branch at start of this continuation: `d266667af52733aa72903baeb6ff6d7245dbe46f` (documentation/diagnostics-cleanup commit; no application-code changes after validated source `fea39a911f37c4e3c8495d006a62bff993a5d514`).
- Latest `development`: `87ccc61f4bcbd6d82d56509c2615be65af158e83`.
- Latest `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare against latest development: **175 ahead / 162 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`.
- Changed-path intersection since merge base remains **11 paths**: `composer.lock`, `docs/DEVELOPMENT_CHECKPOINT.md`, `package.json`, `resources/js/lib/locale.ts`, `resources/js/pages/admin/dashboard.tsx`, `resources/js/pages/settings/privacy.tsx`, `routes/settings.php`, `routes/web.php`, `tests/Frontend/Auth/auth-localization.test.mjs`, `tests/Frontend/Settings/security-localization.test.mjs`, `tests/Frontend/Settings/settings-localization.test.mjs`.
- No PR is open. No rebase, merge, cherry-pick, branch rewrite or change to `development`/`main` was performed.

### Full CI failure ownership check
Exact application-code source SHA: `fea39a911f37c4e3c8495d006a62bff993a5d514`.
- Tests workflow `51561049907`: SQLite PHPUnit, receipt integrity, workflow regression, SQLite migration rollback/reapply, Static Quality and OpenAPI lint all succeeded. Frontend contracts: **590/627 passed; 37 failed**. The build step was skipped because the global frontend contract step failed.
- The 37 failures group by parallel owner/test area: Announcements **2**; Assistant4 **3**; CoreWorkspace **1**; Dashboard **5**; DesignSystem **6**; Financial **2**; PersianCalendar **6**; PersonalFinance **3**; SPA **1**; SharedOperations **5**; WorkstreamThree **3**.
- Log review confirms these failures are in the listed external test files and do not include the three identity-owned Workspace RBAC frontend contract cases (test cases 602–604), which all passed. Representative causes include stale selector/source-shape assertions, missing Dashboard/PersonalFinance contract implementation, a DesignSystem test's undefined `read` helper, and a missing PersonalFinance controller file. These fixes belong to the owning workstreams; no unrelated files were edited here.
- MySQL 8.4 full Laravel suite and migration rollback/reapply: **success**, run `51561049871`.
- Dependency security audit: **success**, run `51561049802`.
- Identity diagnostics: **success**, run `51561049882` — changed-PHP formatting, frontend lint, Oxfmt, TypeScript, RBAC contracts **3/3**, and standalone production build **23.89s**. Build includes a non-blocking large locale-chunk warning.

### Additional audit correction
- Corrected `docs/security/identity-route-permission-matrix.md`: it previously retained an obsolete statement that dynamic permission definitions were not implemented and an incorrect “40 definitions per Workspace” limit. The current service/test allow more than 40 definitions; only each `code` identifier is capped at 40 characters.
- Added explicit matrix entries for creating and deleting Workspace-specific permission definitions, including owner/Admin authorization, entitlement, exact scope, audit and reference-protection behavior.
- Reconfirmed the central limitation: defining or assigning a custom key does not automatically protect an unrelated business operation; the consuming backend service must enforce that exact key.

### Remaining blockers and next action
1. The 37 global Frontend contract failures are owned by parallel workstreams. They must be fixed in their assigned branches and the whole test workflow rerun by their owners/coordinator; this identity branch must not take over those files.
2. The 162-commit development divergence and 11 overlapping paths require coordinator reconciliation. The branch assignment forbids integration without a separate explicit authorization; do not rebase, merge or cherry-pick.
3. Identity code validation remains tied to source `fea39a9`; the later `d266667` commit changed only checkpoints and removed temporary diagnostics. No local WAMP commands were executed in this session.
4. Linked-account anonymization/erasure and permanent Workspace deletion remain blocked pending approved product/legal retention rules.


## Custom-grant write boundary clarification — 2026-12-24

- Custom permission keys use the neutral form `workspace.custom.{code}`; they do not encode read versus mutate semantics.
- Every consumer must call `WorkspaceAuthorization::assertCanManage` with that exact key. For a mutating operation it must pass `forWrite: true`, which invokes the business Workspace write-entitlement gate even though the custom key does not end with `.manage`.
- Do not use `WorkspacePermission::assert()` alone as the write boundary for a custom key: its automatic entitlement check is suffix-based and custom keys do not match `.manage`. No current business operation was found in the reviewed implementation that automatically consumes arbitrary custom keys; this clarification documents the required contract for future consumers.


## Live branch refresh — 2026-12-24 (supersedes earlier ref counts)

- Identity branch at start of this refresh: `fb8b3bc214cbbcdcf6bacb03663d8c70ec90e6b9`. The application-code validation baseline remains `fea39a911f37c4e3c8495d006a62bff993a5d514`; all commits since it are documentation corrections/checkpoint-only.
- Latest observed `development`: `b60f3521d32763beb023669ca9e39fd13d446035`; latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare at this refresh: **181 ahead / 164 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. Feature branch changes 57 paths since merge base; development changes 107; their changed-path intersection is still these **11**: `composer.lock`, `docs/DEVELOPMENT_CHECKPOINT.md`, `package.json`, `resources/js/lib/locale.ts`, `resources/js/pages/admin/dashboard.tsx`, `resources/js/pages/settings/privacy.tsx`, `routes/settings.php`, `routes/web.php`, `tests/Frontend/Auth/auth-localization.test.mjs`, `tests/Frontend/Settings/security-localization.test.mjs`, `tests/Frontend/Settings/settings-localization.test.mjs`.
- Read-only three-way review of the route overlap: Identity adds Workspace-permission and account-deletion routes; the observed development changes add announcement archive-selection and notification settings routes. Those route additions are in separate route entries. The privacy-page export action is a real same-component overlap: both sides preserve confirmation and download, but use different wrapper markup (`<a>` vs `<Button asChild><a>`). Coordinator must reconcile that component and the other shared files manually; no cross-branch changes were copied.
- Current development workflow on `b60f3521`: tests run `51607746174` was still in progress at review. In its quality job, the full SQLite PHPUnit step had completed successfully; receipt/workflow/migration/frontend steps had not completed yet. Development security audit run `51607746212` and frontend format run `51607746199` succeeded. The older exact identity source run remains the authoritative source-code validation.
- Existing exact-source evidence: MySQL 8.4 suite `51561049871` success; security audit `51561049802` success; tests workflow `51561049907` backend SQLite, integrity/regression/migrations, Static Quality and OpenAPI success but Frontend **590/627** (37 failures in parallel workstreams); identity diagnostics/build/RBAC `51561049882` success.
- No PR; no merge, rebase, cherry-pick or write to `development` or `main`. Do not modify the 37 tests owned by other workstreams. Reconciliation remains a coordinator task requiring separate authorization.
- This refresh is documentary only. It does not change application behavior. Continue to treat linked-account erasure/anonymization and permanent Workspace deletion as blocked until product/legal retention approval.



## Latest development CI follow-up — 2026-12-24

- Read-only observation of development commit `b60f3521d32763beb023669ca9e39fd13d446035`, tests run `51607746174`: full SQLite PHPUnit **success**; receipt integrity **success**; workflow regression **success**; SQLite migration rollback/reapply **success**.
- Its Static Quality step failed at changed-frontend formatting only. Changed-PHP formatting reported no PHP files requiring Pint; frontend lint found no warnings/errors in 393 files. The formatter identified exactly `resources/js/components/ai/form-draft-card.tsx` as needing formatting; the job exited 1. This file is outside the identity branch's assigned paths and belongs to the AI frontend workstream; do not edit it here.
- OpenAPI, Frontend contracts and frontend build were skipped because Static Quality failed. Therefore this run does not re-confirm or resolve the 37 Frontend contract failures observed in identity source run `51561049907`.
- Development Security Audit `51607746212` succeeded; the standalone development frontend-format workflow `51607746199` succeeded, but the full quality job still independently detected the changed-file format issue above.
- No action/write was taken on development. Identity code remains unchanged; source validation continues to refer to exact code SHA `fea39a911f37c4e3c8495d006a62bff993a5d514`.


## Assistant 3 Identity / Workspace RBAC integration reconciliation — 2026-12-24

- Owner explicitly authorized integration of `feature/lenya-identity-access-governance-v5` into `development`; PR #177 is the review vehicle. `main` is excluded.
- Reconciliation uses a two-parent integration commit so both histories are retained: original feature parent `116825fef0af7f937320d327e382169de7cf027f`, current development parent `ec5be7c45d51b31f9507259f443c72db13dfd275`. Integration merge commit: `ba037f063c826ed5b21fdc0d6a97ce34bf60055a`.
- Three-way conflict review resolved all 11 shared paths. Development's current `composer.lock`, privacy export UI and root checkpoint were preserved; development announcement/notification routes, tour targets and tests were kept while Identity permission/account-review routes, RBAC locale entries and UI contracts were added.
- Follow-up formatting corrections: commits `a131770cad7cf8855d4d188d185ac011340007e2` and `ae358c50e138afbd35a8f7ac1d40fcd234b94560`. Twelve Pint findings across Identity-owned controller/service/route/test files were corrected; these were formatting/import/reference changes only.
- Current feature candidate HEAD: `ae358c50e138afbd35a8f7ac1d40fcd234b94560`; current development base: `ec5be7c45d51b31f9507259f443c72db13dfd275`. GitHub comparison: 189 ahead / 0 behind, 54 changed files. PR #177 is open and GitHub reports mergeable, but its merge state remains `unstable` until exact-head required checks finish.
- Exact candidate CI runs on this SHA: Tests #51611825139 (pending), MySQL #51611825165 (queued), Security #51611825216 (queued), Settings browser #51611825228 (pending), Assistant 1 core #51611825238 (pending), docs browser #51611825443 (pending), WAMP setup #51611825329 (pending), and payment validation #51611825309 (in progress). Previous candidate `8616b5d` had a passing AI Core SQLite regression job and security audit, but its static step failed on 12 Pint findings, now corrected. Do not treat those earlier checks as validation of the current SHA.
- Historical full SQLite/MySQL/security/identity frontend evidence remains tied to code SHA `fea39a911f37c4e3c8495d006a62bff993a5d514`; it is not a substitute for current exact-head CI. Previously observed 37 unrelated global frontend-contract failures remain owned by parallel workstreams and must not be silently counted as Identity failures or fixed in this workstream.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No merge has been performed yet; source branch and PR are retained for audit/review.
- Next: inspect exact-head CI, fix only Identity-owned failures, re-run affected checks, and merge PR #177 into `development` only after required checks pass. Irreversible linked-account deletion/anonymization and permanent Workspace deletion remain disabled pending approved retention policy.


## Identity integration sync with latest development — 2026-12-24

- Latest development sync target: `8baa9002d5d875c211b6001f7f8d715ef3ecbd33` (`fix(ux): preserve editable input during command shortcut`).
- Identity source before this sync: `fd427131c0f7bca775ce48a25054aa72305daff1`; latest application changes include 12 PHP/Pint corrections and a rebuilt `resources/js/lib/locale.ts` based on the healthy `development` file, with 110 added identity translations in each of five locales (100 Workspace RBAC + 10 account-deletion review keys).
- The previous exact-head static run on `6bd014c` still failed because the locale merge had duplicated the final object/function tail. That file was rebuilt from `development` plus only the 110 missing identity keys per locale. New exact-head CI for `fd427131c0f7bca775ce48a25054aa72305daff1` had not completed at the time of this sync; earlier failures must not be reported as passing.
- This sync preserves the latest development changes to the Assistant 2 UX roadmap, app top navigation and LTR navigation contract test. The root checkpoint begins from the latest development version and retains all new Smart Navigation notes, then records this Identity integration.
- PR #177 remains the authorized integration path. This commit merges the latest `development` history into the feature branch only; it does not merge into `development`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: verify no branch divergence/conflicts, run exact-head PHP/TypeScript/frontend/SQLite/MySQL/security/browser checks, then merge PR #177 into `development` if required checks pass.


## Assistant 3 identity integration — development sync 2026-12-24

- Synced the latest `development` head `75c02bfdfb8fa90d30cc9a60952d2c3bd8daf07b` after its two follow-up UX commits (hidden-tab notification polling and localized notification-center updates); preserved the updated notification-center component and contract test, Assistant 2 roadmap, and current development checkpoint.
- Removed the temporary PR formatter-gate edit by restoring `.github/workflows/assistant2-frontend-format.yml` from `development`; no lasting change to shared workflow policy is intended.
- Identity candidate before this sync: `3401b3a7bf5e8c3cc1ed8ff30c950024a139b2d9`; source feature still retains the previous development history through the two-parent integration commit.
- Current locale file has been reconstructed from the healthy `development` dictionary, then the 110 identity-specific keys were appended *inside each locale block* (10 account-deletion review + 100 Workspace RBAC keys per locale; five locales).
- Exact-head CI on candidate `67feb2b6b850a369ccd225c4583100f4fbc47246`: Pint and Oxlint passed (39 PHP files, 395 JS/TS files); Oxfmt failed only for `resources/js/lib/locale.ts`, `resources/js/pages/admin/account-deletion-requests/index.tsx`, and `resources/js/pages/settings/profile.tsx`. Security audit, Assistant 4 validation, payment validation, WAMP setup and non-Moadian suites passed. Full PHP/MySQL and settings-browser results on that candidate were still pending; do not treat as final validation.
- Next: use a short-lived push-only formatter workflow scoped to this feature branch and those three files; remove the workflow immediately after its formatter commit; rerun exact-head static, SQLite, MySQL, browser, and security checks; then merge PR #177 into development when checks are acceptable.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`.


## Assistant 3 identity integration sync with latest development — 2026-12-24

- Latest development head integrated into the feature branch: `a61201f266f6b789fb130e1bf7ed32789a4a1ecd`. This includes notification polling refinements and the new account-scoped dashboard-density preference (controller, request, service allow-list, route and tests).
- `routes/settings.php` was reconciled: development notification/density/preferences routes are retained, and Identity's password-confirmed, throttled account-deletion request/cancel routes are appended.
- The latest notification-center component, its contract test, Assistant 2 roadmap and current root checkpoint are kept from development.
- Previous exact-head candidate `7fe6d16a486318eef356c94c20030ca9e9e1c43a`: AI Core Static and SQLite, Assistant 1 core, Settings Browser, security audit, payment tests and non-Moadian SQLite suites passed. Docs Browser failed because public docs browsing caused a PATCH to `/settings/preferences/onboarding`; test source was unchanged by Identity. Full MySQL and SQLite were still running when last inspected.
- Assistant 2 frontend contracts on that candidate: 649/651 passed. The two failures were (1) notification cleanup regex not accepting the Oxfmt-wrapped development component and (2) Identity cancel-route regex not accepting the Oxfmt-wrapped Inertia call. Both are test-contract formatting mismatches; update the assertions to accept canonical multiline formatting, not the application behavior.
- PR #177 remains open and authorized for integration. This sync only merges development history into the feature branch; it does not merge the PR. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: repair the two whitespace-tolerant frontend contract expressions, rerun exact-head SQLite/MySQL/Static/Security/Browser checks, then merge into `development` when required checks are green or known unrelated failures are clearly isolated.
- Linked-account erasure/anonymization and permanent Workspace deletion remain disabled pending approved retention policy.


## Assistant 3 identity integration sync with adaptive density — 2026-12-24

- Synced latest development head `e7a0693212bf73ccf303334161870fa8ad7af7c4`, including adaptive dashboard density (account-scoped density preference UI, palette CSS, locale additions, dashboard/appearance wiring and theme tests).
- Development's `routes/settings.php`, `UserPreferenceService`, and density controller/request/tests from the previous sync remain intact. The latest locale dictionary is the base; Identity retains 110 additional keys per locale (100 Workspace RBAC + 10 account-deletion review keys) in all five locales.
- Feature head before this sync: `dfc0ac9e5d67e66821390453b2464475eda5b756`; GitHub had reported 1 commit behind due the adaptive-density rollout. This two-parent sync records both development and feature history.
- The previous exact-head validation found 649/651 frontend contracts passing. The two failures were formatter-sensitive assertions: one around the new notification listener cleanup and one around the account-deletion cancel request. Both assertions have been changed to accept Oxfmt-wrapped calls without weakening behavior checks.
- Known unrelated issue: public Docs Browser test observed a PATCH to `/settings/preferences/onboarding` while browsing docs. Its test file and app layout are not part of Identity; keep tracked as a development/browser issue.
- At the last exact-head result on `7fe6d16`, MySQL passed and the full SQLite run failed (details to be checked on the current candidate); Settings Browser and security passed; Assistant 2 SQLite contracts were 649/651, with the two failures described above.
- Next: verify current PR head is 0 behind, run all exact-head checks, inspect full-suite failures for identity-owned regressions, and merge PR #177 into development when checks are acceptable.
- Linked-account erasure/anonymization and permanent Workspace deletion remain disabled pending approved data-retention policy. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.


## Assistant 3 identity integration sync — development HEAD 77aa925 — 2026-12-24

- Latest source base: `development` at `77aa925c3750c15e82c0e2c2cc1a75563ca289d3`; its only changes since the previously synced base are dashboard updates plus checkpoint/formatting notes. The dashboard source file is carried forward from this base.
- Identity candidate before sync: `801f19942c32a1ec4e50a6f951ea4dd31ce2a2b5`. PR #177 remains open to `development`, mergeable at GitHub's conflict check, and one commit behind the latest base.
- The short-lived identity frontend formatter completed successfully; its workflow file has been removed. The three target TS/TSX files were formatted by the pinned repository Oxfmt tool.
- Exact-head candidate `801f199`: AI Core SQLite regression tests passed; Security Audit passed; Assistant 4 validation passed; payment gateway passed; non-Moadian review passed; WAMP AI setup passed. Static PHP formatting had one remaining `ordered_imports` finding in `routes/settings.php`, corrected in the next commit. Full suite, MySQL and browser jobs were still running/pending; previous successful subtests are not substitutes for full suite results.
- The current exact candidate must re-run static, full SQLite, MySQL 8.4, settings/browser, security and the relevant workspace RBAC contracts after the import correction and latest-development sync.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`.


## Assistant 3 identity integration sync — development HEAD 9104e7f — 2026-12-24

- Synced the latest `development` history at `9104e7f86608dd2e467ad772f1f832d85fc733cd`, including the adaptive-density source-contract correction and repository Oxfmt formatting. The updated UX roadmap, root checkpoint and density contract test are preserved from the latest base.
- Identity frontend formatter run used the pinned repository Oxfmt binary: locale and density contract files now pass Oxfmt; PHP Pint had passed for all 39 touched PHP files and Oxlint passed across 396 JS/TS files on the prior exact candidate.
- The invalid density component regex was replaced with a literal string assertion, then the current `development` version of that test was incorporated.
- Temporary `.github/workflows/identity-temporary-frontend-formatter.yml` has been removed. No permanent formatter workflow changes remain from this workstream.
- Latest validation before this sync: AI Core SQLite feature + unit tests passed; Security Audit and payment validation passed; Assistant 4 and WAMP validation passed; full-suite SQLite, MySQL 8.4 and settings/docs browser jobs were still in progress/pending on the previous candidate. An earlier static failure was solely caused by the invalid density test assertion; the candidate now carries the corrected test and the repository formatter output. All exact-head checks must be verified again after this sync.
- PR #177 remains the authorized route to `development`; current feature base is now `9104e7f86608dd2e467ad772f1f832d85fc733cd`, with no intended changes to `main`.


## Assistant 3 identity integration and public Docs guard — 2026-12-24

- Synced latest `development` at `4113fc5464aa78e12fb6424bf3ca3039ddceb9ac`, including Workspace settings/localization, the UX roadmap-adjacent checkpoint, the updated density contract and the new Workspace settings editor/copy-link work. These are retained from development.
- Rebuilt `resources/js/lib/locale.ts` from the exact latest development version and re-applied the 110 identity keys per locale (10 account-deletion review + 100 Workspace RBAC keys) without duplicating existing keys. Five locales are verified structurally.
- Fixed public Docs onboarding side effect: `/docs` now records the learning step only when Inertia shared props contain an authenticated user. Guest browsing no longer sends `PATCH /settings/preferences/onboarding`; public article feedback remains the separate intentional POST.
- Latest earlier exact-head evidence (before this sync): AI Core SQLite feature/unit tests passed; static PHP/JS/TS/Oxfmt passed; Security Audit passed; Settings browser passed; Assistant 4 and WAMP validation passed; payment gateway passed. Docs browser QA exposed the unauthenticated onboarding PATCH and is the specific fix in this commit. Full MySQL 8.4 and general tests were still in progress/pending at that point.
- Re-run Docs browser QA, full SQLite suite, MySQL 8.4, static/format, security and Settings browser on this exact head before merging PR #177.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`.


## Assistant 3 identity integration sync — development HEAD 412f19b — 2026-12-24

- Synced the latest `development` commits `765be219` (localized financial reports with sticky table header) and `412f19b` (Oxfmt) using a two-parent integration commit. Preserved the new workspace financial report page and its contract test, updated UX roadmap, and current root checkpoint.
- Rebuilt `resources/js/lib/locale.ts` from the exact latest development locale dictionary and reapplied the Identity namespaces without overwriting the new Financial Reports locale keys. Verified all five locales contain 100 Workspace RBAC and 10 account-deletion review keys (110 per locale).
- Exact prior head `b468576e` passed: AI Core SQLite feature/unit tests, PHP/TS/static/Oxfmt, frontend contracts, frontend build, full SQLite suite, full MySQL 8.4 suite, MySQL migration rollback/reapply, Security Audit, Docs browser, Settings browser, Assistant 4, WAMP, payment gateway/Vandar and Non-Moadian feature suites.
- The two frontend contract assertions were made formatting-robust; exact-head Assistant 2 quality passed 654/654 frontend contracts and frontend build. Public Docs onboarding PATCH guard passed Docs browser QA.
- After this latest development sync, all CI must re-run on the new exact head before merging PR #177.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`.

## Assistant 3 — Identity, Workspace RBAC and governance integration completed — 2026-12-24

- Status: merged into development. Owner-authorized PR #177 (feature/lenya-identity-access-governance-v5 → development) merged on 2026-12-24 16:34 UTC.
- Merge commit: dc21ac57e5bd4429184e32a111293b79f32cbb79. Parents: current development 412f19b833f1119617f8b25712a51218ed8eca03 and reviewed feature candidate 3c6fb009614fea1638738bd1540aa6fd8d4131a3. Both histories are preserved. PR comparison was 214 commits ahead / 0 behind before merge, with 58 changed files.
- Exact candidate validation (3c6fb009614fea1638738bd1540aa6fd8d4131a3):
  - AI Core feature and unit SQLite regressions — PASS (assistant1-core-validation #51623699452).
  - Full SQLite PHPUnit/workflow regression suites, OpenAPI lint, static quality, frontend contracts, frontend build and migration rollback/reapply — PASS (tests #51623699480 and push run #51623693156).
  - Full MySQL 8.4 Laravel suite and migration rollback/reapply — PASS (operations-mysql #51623699446 and push run #51623693038); Assistant 2 MySQL/payment/quality/security validation — PASS (#51623699645).
  - Dependency security audit — PASS (#51623699435; push #51623693055).
  - Docs responsive/accessibility browser QA — PASS (#51623699706); Settings RTL/responsive/accessibility Playwright QA — PASS (#51623699445).
  - Non-Moadian operations/finance/payroll/access suites — PASS (#51623699509); WAMP AI setup — PASS (#51623699546); Assistant 4 validation — PASS (#51623699753); payment gateway/Vandar — PASS (#51623699479).
- Public Docs regression fixed: guest browsing no longer submits the authenticated onboarding-preference PATCH. The Docs browser suite passes after the guard. Notification/density contract assertions were made robust to canonical formatted JSX and polling callbacks.
- Final locale integrity: five locales (fa/en/zh/fr/ru), each with 100 Workspace RBAC strings and 10 account-deletion review strings. Latest development Financial Reports translations/UI and contract tests were kept during the final sync.
- Main verified unchanged at 0339f608ea3055254128e7008210a1311838a14d. No direct write, merge, rebase or commit to main.
- The source feature branch and PR remain preserved for traceability. Subsequent Identity/Workspace governance work belongs on development unless the owner explicitly reassigns it.
- Remaining safeguards: linked-account erasure/anonymization and permanent Workspace deletion remain disabled pending approved data-retention and shared-data ownership rules.
