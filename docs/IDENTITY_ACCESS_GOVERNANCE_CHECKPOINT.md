# Identity Access Governance — Development Checkpoint

Last refreshed: 2026-12-23  
Dedicated branch: \`feature/lenya-identity-access-governance-v5\`  
Repository: \`moeinmehrabanstarboy/lenya-ci-public\`

## Git state

- Branch was created from the exact \`origin/development\` HEAD \`c23711bbd326e99baca11f8cb275e050b13dd482\`.
- Latest source implementation head reviewed: `50f31e4f81ee27f0984d4f3e845f2bbe2971e134`; current feature branch HEAD `5945dfc28e803b84dcdfae2f7d33c180c80bb77d` is documentation-only after this source commit.
- Latest observed `origin/development`: `5c7a9d969b09ab6608139f15a6642e8f7d4ed34f`; latest comparison: **89 commits ahead / 8 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. Eight newer development commits exist; no merge/rebase/cherry-pick is authorized. Do not reconcile the overlap automatically.
- \`origin/main\` remained \`0339f608ea3055254128e7008210a1311838a14d\`, unchanged from mission start.
- No merge, rebase, cherry-pick, PR, force push or write to \`main\`/\`development\` was performed. Existing v1-v4 identity branches were not edited.
- Changes were committed remotely only on this dedicated v5 branch using sequential content updates.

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
- Inventory snapshot at `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`: 746 runtime routes, 0 unresolved controller/method references (artifact 17668343509); 414 browser Workspace routes across 42 Controller classes (all `auth`, 361 `verified`); 71 generic `web;auth;verified` routes reviewed at service boundaries; 27 versioned token API Workspace routes across two controllers.
- No route definition file changed after the inventory snapshot. `docs/security/identity-route-permission-matrix.md` now documents the exact counts, API token authorization chain and lifecycle regression boundaries.

### Documentation
- Added \`docs/security/identity-route-permission-matrix.md\`.
- Added \`docs/security/identity-data-retention-policy.md\`.
- The matrix is an identity-focused source inventory, not yet a full generated matrix for every application route.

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

1. \`2026_12_23_130001_create_account_deletion_requests_table.php\`
2. \`2026_12_23_130002_create_account_deletion_request_events_table.php\`

The second migration uses explicit foreign-key name \`acct_del_req_event_request_fk\`; the original generated MySQL name exceeded MySQL's identifier length limit and was corrected before the latest CI attempt.

## Added regression coverage

- \`WorkspaceRolesTest\`: 4 tests for assigned role re-key/reassignment, stable unassigned role identity, isolated role copy and reserved system names.
- \`WorkspaceOwnershipTransferTest\`: 3 tests for disabled/inactive accounts and sender eligibility changing after a request.
- \`AccountDeletionRequestTest\`: 7 tests for manual-review request, cancellation, unlinked-account behavior, admin workflow, allowlist/self-review rejection and append-only event behavior.
- Total new/extended focused cases: **24** across custom roles (6), ownership transfer (3), account deletion review (7), disabled platform-admin guard (1), invitation acceptance (3), Workspace restore (2), and Public API token boundary (2).

## Actual CI status

### Historical exact-suite results

- Last fully executed dual-engine source head before owner-role hardening: `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`. SQLite: **1,952 passed, 13 skipped, 23,446 assertions**. MySQL 8.4: **1,950 passed, 2 skipped, 22,778 assertions**. Both completed migration rollback/reapply; SQLite also completed purchase receipt and workflow regression checks.
- Source head `72e37fd29af12920bdc9dd0165d2888984f5e28d` passed the full SQLite PHPUnit suite: **1,955 passed, 13 skipped, 23,459 assertions**, plus purchase receipt, workflow regression and SQLite migration rollback/reapply. Its Quality stage failed only because Pint required importing NotFoundHttpException rather than using a fully-qualified catch name; the import/catch style was fixed in source head `50f31e4f81ee27f0984d4f3e845f2bbe2971e134`.
- Security dependency audit has succeeded on the latest source heads.

### Latest exact-code CI run

For source head `50f31e4f81ee27f0984d4f3e845f2bbe2971e134`:
- `security-audit` run `51355819209`: **success**.
- `tests` run `51355819878`: **in progress**. At the last poll, Full SQLite PHPUnit was in progress; purchase receipt, workflow, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts and frontend build had not yet reached final results.
- `operations-mysql` run `51355819335`: **in progress**. MySQL 8.4 migration succeeded; full Laravel suite was in progress; MySQL rollback/reapply had not started at the last poll.
- No local PHP/PHPUnit/MySQL/frontend build was run in this remote-only session. Do not infer the final exact-head quality or MySQL result from prior SHA runs.
- Route inventory remains valid at source snapshot `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`, artifact `17668343509`: 746 runtime routes, 0 unresolved controller/method references; 414 browser Workspace routes/42 controllers (all auth, 361 verified); 71 generic web/auth/verified routes reviewed at service boundaries; 27 token API Workspace routes. No routes file changed after the snapshot.

## Remaining work / limitations

1. Poll exact-head runs `51355819878` and `51355819335` through completion; fix only confirmed failures without weakening assertions.
2. Confirm static analysis, frontend contract tests, public OpenAPI lint and frontend build on the exact current source SHA.
3. Re-run route inventory only if any route definition changes; the c8 inventory remains current because subsequent commits changed no routes.
4. The central Workspace Permission Catalog exposes a finite list of assignable keys. Workspace-scoped role grants are implemented, but arbitrary administrator-defined new Permission identifiers per Workspace are not implemented; such keys would need real action consumers and a catalog/schema/UI design.
5. The permission resolver currently reads grants directly from the database, so there is no permission cache to invalidate.
6. No account anonymization or automatic deletion of linked accounts is implemented. Legal/product retention decisions and shared-data ownership rules must be approved before any irreversible erasure workflow is added.
7. No permanent Workspace deletion is added; the existing archive/restore flow retains data.

## Exact next step

Check Actions runs `51355819878`, `51355819335` and `51355819209` for source head `50f31e4f81ee27f0984d4f3e845f2bbe2971e134`. Security audit succeeded; SQLite and MySQL suites are in progress. The branch is 8 commits behind current development; do not rebase or merge. Never integrate without separate explicit Moein approval.

## Latest continuation checkpoint — 2026-12-23 (Assistant 3)

- Branch: `feature/lenya-identity-access-governance-v5`; current base HEAD before the upcoming settings-contract correction: `59dd4a9bb999458c1767bef1f850a1fd6da494a3`.
- Latest observed `development`: `2641ab061968686dc66ae07e84854eea30f2e020`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Latest comparison: 119 commits ahead / 40 behind, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. Branches are diverged. No rebase, merge or cherry-pick is authorized; no writes to `development` or `main` were made.
- Latest implementation source before Settings contract correction: `372a8567b7aff7774d8ad28f3cc83e4d0b0c8b8b`. Commit `59dd4a9` adds only the temporary formatter workflow.
- Workspace custom Permission registry is implemented: `workspace_permission_definitions`, `workspace.custom.{code}` keys, composite Tenant/Workspace scope, maximum 40 definitions per Workspace, active Tenant + Workspace owner/admin guards, locked service checks, audit events, custom role create/update/copy assignment support, and reference-aware deletion. A dynamic key must still be checked explicitly by each consuming business service before it enforces a business action; it does not automatically replace existing domain permissions or entitlements.
- Runtime route inventory artifact `17688540535` at route-definition snapshot `71adb14080b0c23f8b48ffb8dc4fb1e461476f27` remains current because route definition files were not changed after the snapshot: 748 runtime routes; zero unresolved Controller/method references; 416 browser Workspace routes across 47 controllers (all `auth`, 363 also `verified`); 27 token API Workspace routes across two controllers; **443 total Workspace routes** in those two groups (416 + 27); 71 browser Workspace routes use only `web;auth;verified`.
- The 75 routes without a standard `auth` or `api.token` alias are classified in `docs/security/identity-route-permission-matrix.md` by alternate AI-session, guest, public, signed callback, DevTools, health and private-storage boundaries.
- Exact source CI at `372a856`: full SQLite PHPUnit, purchase-receipt checks, SQLite workflow regressions, SQLite migration rollback/reapply, static quality and OpenAPI lint all succeeded. MySQL 8.4 migrations, the complete Laravel suite and MySQL rollback/reapply all succeeded. Dependency security audit succeeded.
- Frontend contracts completed 584/624 passing and 40 failures. Exactly two failures were in mission-owned Settings assertions: last-active date expected a direct function call rather than `date: formatLocaleDateTime(...)`; appearance expected a one-line click handler rather than its actual idempotence guard + onboarding completion. These two assertions have now been corrected in the next source commit. The remaining 38 failures are in parallel dashboard, finance, Persian calendar, business operations, announcements, design system and UX/navigation workstreams; those modules remain outside this identity mission.
- The frontend build was skipped because frontend contract tests failed on the previous source SHA. Rerun after these two corrections and retain the result for the exact final SHA.
- Privacy export uses an explicit download link and confirmation; no Inertia route navigation or destructive endpoint semantics were substituted.
- Next: run the scoped Oxfmt formatter on only the two Settings contract files; verify the two mission assertions; rerun exact-SHA CI; remove the temporary formatter workflow; update this checkpoint with final results. Never merge without separate explicit Moein approval.

## Continuation refresh — 2026-12-23 (source head d75d624)

- Source code head: `d75d6247bafba6bdd5288c9179fdceafd79f1526`. The current branch may receive a documentation-only checkpoint commit after this source state.
- Latest observed `development`: `ae9efc0f9e1941ec007174716386ec6ba2d5a620`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: **124 ahead / 45 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. No rebase, merge or cherry-pick is authorized; no writes to protected branches.
- The Settings security-date assertion matches the actual JSX `date: formatLocaleDateTime(session.lastActiveAt, locale,)` argument shape. Appearance contract now verifies the click handler's idempotence guard, update action and onboarding completion.
- Auth password-visibility contract now verifies locale-aware `security.password.show` / `security.password.hide` keys and `aria-label`/`aria-pressed` behavior; the component remains localized and no longer relies on fixed Persian labels.
- Oxfmt passed for the two Settings contract files (run `51403052970`). The temporary formatter workflow was removed. The Auth assertion change uses the repository's existing four-space test style.
- Latest CI: security audit run `51404411174` on `d75d624`: **success**. Tests run `51404411300`: **pending** at last poll. MySQL run `51404411144`: **in progress**, MySQL 8.4 migration step underway at last poll.
- Earlier exact source `372a856` completed full SQLite PHPUnit and supplementary SQLite checks, Static Quality, OpenAPI lint, MySQL 8.4 migrations + full Laravel suite + rollback/reapply. Its frontend contract stage had 584/624 passing; 40 failures included two stale Settings assertions and the legacy hard-coded-Persian password visibility assertion. All three mission-owned assertions have since been corrected, but the new exact `d75d624` test outcome is not yet known.
- The latest test build will distinguish the remaining non-identity parallel-workstream contract failures; do not broaden this identity branch into unrelated dashboard/finance/calendar/operations/announcements/design-system UX fixes.
- Current known limitations remain: dynamic Workspace permission keys need an explicit server-side check in each consuming business service; no automatic linked-account erasure/anonymization; no permanent Workspace deletion; the route matrix does not prove every service-level policy branch.
- Next: finish tests `51404411300` and MySQL `51404411144` on the exact source SHA. Record the final frontend-contract counts and frontend build result, then update this file again. No merge without explicit Moein approval.
