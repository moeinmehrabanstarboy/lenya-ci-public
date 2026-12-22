# Identity, Access and Workspace Governance — Development Checkpoint

**Status: IN PROGRESS — not ready for local handoff.**

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Mission branch: `feature/lenya-identity-access-governance`
- Base/merge base: `development` at `abdd55484c8502d63508554e6a93f324cce50d04`
- Implementation HEAD before this checkpoint commit: `bdd3643f36891477033a20ba569b401fc98df154`
- Latest observed `origin/development`: `abe36ae092abfe1ed17d2bb52b6079ca6cee27e8`
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged)
- Compare: 113 commits ahead, 43 behind; 68 changed files; common base remains unchanged.
- No merge, rebase, cherry-pick, PR creation, release or direct update to `development` or `main` has occurred. Because the branches diverged during parallel work, do not reconcile without separate owner permission.

## 1. Existing architecture reused

- `User`, `Tenant`, `Workspace`, `WorkspaceRole`, `WorkspaceInvitation`, `WorkspaceOwnershipTransfer`, `BranchMembership`.
- Independent membership statuses: `tenant_user.status`, `workspace_user.status`, `branch_memberships.status`; account-level `users.disabled_at`.
- Central role permission catalogue and resolver: `WorkspacePermissionCatalog`, `WorkspacePermission`.
- Server authorization and entitlements: `WorkspaceAuthorization`, `FinancialAccountAuthorization`, `EntitlementService`.
- Database triggers protecting assigned custom roles and exact Tenant/Workspace scope.
- Invitation, ownership transfer, archive/restore and append-only audit services.
- No permission resolver cache was found, so no new cache invalidation layer was added.

## 2. Custom Workspace role lifecycle

- Added authorized PATCH role update and UI edit/copy support.
- Assigned role definitions stay immutable while memberships or invitations reference them. The UI shows usage counts and disables unsafe edit/delete actions; an owner/admin can copy an assigned role and migrate references through their authorized lifecycle.
- Custom permissions are normalized against the central assignable catalogue. Reserved Workspace/member/audit/subscription capabilities cannot be granted through a custom role.
- Create/edit requires the actor's role to hold the permissions it delegates.
- Role edits append before/after names and permission-key snapshots to the audit log.
- Duplicate role routes were consolidated and the PATCH route registered.

## 3. Tenant membership lifecycle

- Added `GET /tenant/members` and `PATCH /tenant/members/{user}/status`.
- Active Tenant owners can view all active/inactive Tenant members and suspend/restore regular members. Self-management and owner rows are protected.
- A disabled main account cannot be restored from Tenant membership management.
- Changes affect only `tenant_user.status`; Workspace and Branch membership history is retained independently.
- Audit events record before/after status. Audit workspace selection requires a Workspace where the actor has an active membership.
- UI is linked from Workspace directory, shows membership/account state and Workspace counts, and is localized in all five product locales.

## 4. Disabled-account and active Tenant enforcement

- Public API token requests reject disabled accounts, inactive Tenant membership, inactive Workspace membership, token/route Workspace mismatch, archived Workspace and missing scope.
- API token administration independently requires enabled account and active Tenant/Workspace membership.
- Central Workspace authorization rejects disabled accounts, requires the active Tenant context and active Tenant/Workspace membership, applies exact permission and write entitlement.
- Invitation creation rejects existing disabled accounts and suspended Tenant members. Invitation acceptance reloads/locks the account, rechecks email and prevents silent Tenant reactivation.
- Workspace member add/update reloads and locks the target account. Suspended Tenant membership or disabled account cannot be reactivated from Workspace member management.
- Branch member add/update/transfer locks and checks the target account; disabled users cannot receive or regain active Branch access and are hidden from selection lists.
- Ownership transfer creation and acceptance lock/recheck the account state; recipients must have active Tenant/Workspace memberships.
- Account deletion is rechecked under the user row lock and blocked while Tenant membership rows, Branch history or created Tenant ownership remain.

## 5. Cross-module boundaries extended

Enabled account and active Tenant checks were added/strengthened in:

- Public API token auth and token administration.
- Shared operations, store catalog and business financial integration.
- Gaming, hospitality, restaurant, manufacturing, loyalty, rental, projects and industry workflows.
- Payroll authorization and payroll compensation visibility.
- Procurement, webhook/SMS administration and data import/export (including background export/import owner revalidation).
- Subscription plan change/cancellation and personal finance scope/entitlement.
- Financial account authorization and tax invoice/fiscal-memory/credential write services.
- Branch and Workspace membership lifecycle.

The above checks supplement existing module permissions, branch scope, Workspace status and plan entitlements; they do not replace them.

## 6. Documentation

- Updated `docs/security/access-control-matrix.md`.
- Added `docs/security/identity-route-permission-matrix.md` with request-wide gates, membership/role lifecycle endpoints and endpoint-level public API scope mapping.
- Reviewed route registration files for web dashboard, settings, public API v1, token administration, AI, business finance, advanced finance, data exchange, payroll, payments, operations, vertical modules, growth/admin, SMS and webhooks.

## 7. Files changed (68 relative to mission base)

- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Http/Controllers/Tenancy/TenantMembersController.php`
- `app/Http/Controllers/Workspaces/WorkspaceMembersController.php`
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `app/Services/DataExchange/DataExportService.php`
- `app/Services/DataExchange/DataImportService.php`
- `app/Services/Financial/FinancialDocumentService.php`
- `app/Services/Financial/PersonalFinanceWorkspaceScope.php`
- `app/Services/Gaming/GamingCenterService.php`
- `app/Services/Hospitality/HospitalityService.php`
- `app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php`
- `app/Services/Integrations/ApiTokenService.php`
- `app/Services/Integrations/SmsService.php`
- `app/Services/Integrations/WebhookService.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `app/Services/Invitations/CreateWorkspaceInvitation.php`
- `app/Services/Loyalty/LoyaltyService.php`
- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Operations/BusinessFinancialIntegrationService.php`
- `app/Services/Operations/SharedOperationsService.php`
- `app/Services/Operations/StoreCatalogExtensionService.php`
- `app/Services/Payroll/PayrollAuthorization.php`
- `app/Services/Procurement/WorkspaceProcurementService.php`
- `app/Services/Projects/ProjectAccountingService.php`
- `app/Services/Rental/WorkspaceRentalService.php`
- `app/Services/Restaurant/RestaurantService.php`
- `app/Services/Subscriptions/ChangeSubscriptionPlan.php`
- `app/Services/Subscriptions/EntitlementService.php`
- `app/Services/Subscriptions/ManageSubscriptionCancellation.php`
- `app/Services/Tax/ApproveTaxCredential.php`
- `app/Services/Tax/ApproveTaxFiscalMemory.php`
- `app/Services/Tax/ApproveTaxInvoiceProviderSchema.php`
- `app/Services/Tax/AssignTaxInvoiceSubmissionFiscalMemory.php`
- `app/Services/Tax/CreateSalesTaxInvoiceSnapshot.php`
- `app/Services/Tax/CreateTaxFiscalMemory.php`
- `app/Services/Tax/CreateTaxInvoiceLifecycleRevision.php`
- `app/Services/Tax/DisableTaxCredential.php`
- `app/Services/Tax/RegisterTaxCredential.php`
- `app/Services/Tax/SubmitTaxFiscalMemoryForReview.php`
- `app/Services/Tenancy/ManageTenantMembers.php`
- `app/Services/Workspaces/ManageBranchMembers.php`
- `app/Services/Workspaces/ManageWorkspaceMembers.php`
- `app/Services/Workspaces/ManageWorkspaceRoles.php`
- `app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php`
- `app/Services/Workspaces/TransferWorkspaceOwnership.php`
- `app/Support/Financial/FinancialAccountAuthorization.php`
- `app/Support/Workspaces/WorkspaceAuthorization.php`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/IDENTITY_ACCESS_GOVERNANCE_CHECKPOINT.md`
- `docs/security/access-control-matrix.md`
- `docs/security/identity-route-permission-matrix.md`
- `resources/js/lib/locale.ts`
- `resources/js/pages/tenancy/members/index.tsx`
- `resources/js/pages/workspaces/index.tsx`
- `resources/js/pages/workspaces/members/index.tsx`
- `routes/web.php`
- `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/Payroll/WorkspacePayrollAccessTest.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/Tenancy/TenantMembershipLifecycleTest.php`
- `tests/Feature/Workspaces/BranchMembershipTest.php`
- `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`
- `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`

## 8. Tests authored — not executed

Regression tests were added/extended for:
- Custom role edit, copy constraints, assigned-role immutability, audit snapshots and route authorization.
- Tenant suspension/restoration, inactive-history preservation, audit and account lock rechecks.
- Workspace member add/reactivation, tenant suspension and disabled main account.
- Branch member add/reactivation/transfer with disabled accounts.
- Workspace invitation create/accept when account or Tenant membership is disabled/suspended.
- API token authentication with disabled accounts and inactive Tenant membership.
- Account deletion with inactive Tenant history.
- Ownership transfer after active Tenant membership is revoked.
- Payroll and Industry Workflow access from disabled accounts.
- Subscription owner actions and operational writes after Tenant suspension.

**No test was run in this mission.** PHPUnit, migrations, MySQL/SQLite concurrency, PHP format/static analysis, TypeScript, frontend tests, browser, CI and production build are all pending.

## 9. Remaining work and limitations

1. Complete route:list-to-controller/service authorization reconciliation. The matrix is a source-level review of route files and key endpoints, not a proof of every registered route.
2. Continue reviewing remaining Workspace data, financial, integration, AI and platform administration services beyond the high-risk modules already covered.
3. Account export/anonymization/retention is not implemented. Physical deletion remains conservative while Tenant/Branch history or Tenant ownership exists. No legal retention period or destructive erasure behavior has been assumed.
4. Review membership restoration effects, stale API/session behavior and module/Branch capabilities end-to-end.
5. Run the full SQLite/MySQL test, concurrency, backend, frontend, static-analysis, security and production-build suite only after development is complete; record exact results and remediate actual failures.

## Next exact action

Continue the focused authorization review of remaining Workspace data, financial, integration, AI and platform administration paths, then finish the account data lifecycle design. Keep all changes on `feature/lenya-identity-access-governance`. Do not rebase, merge, or touch `development`/`main` without explicit owner authorization.

## Continuation — account-state enforcement and AI route review (2026-12-21)

- Verified active branch HEAD before continuing: `70e2c9cd90e01c211ca4d1ea3de3f1099daf7e2e`.
- `development` observed at `069ef1e066fe9455707be7e5d00fd19d68c14ccd`; `main` observed at `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was modified or merged.
- Strengthened account-state enforcement:
  - Account physical deletion now locks and rechecks the user row and dependent Tenant references inside one transaction.
  - Data import/export requests and background owner revalidation reject disabled accounts.
  - Shared operations, gaming, hospitality, restaurant, manufacturing, API token, webhook, SMS, subscription change/cancellation and personal-finance entitlement paths reject disabled actors.
  - Workspace membership add/update now locks and validates the target account and Tenant membership before reactivation or permission elevation.
  - Branch member add/reactivation/transfer rejects disabled accounts; disabled users are excluded from branch member selection.
  - Workspace invitations reject disabled users and suspended Tenant members rather than implicitly restoring Tenant access.
- Added regression coverage:
  - 3 Branch membership disabled-account tests.
  - 2 Workspace membership disabled/suspended account tests.
  - Invitation regression tests for disabled accounts and suspended Tenant membership were already present in the branch.
- Route review continued for AI v1. All AI API fragments are mounted under authenticated session middleware; `AiApiSessionAuth` checks current enabled-account state. Conversation access checks private ownership or active Tenant/Workspace membership and permission. AI write actions revalidate enabled account and scope; workflow services also recheck enabled account and active memberships. Live voice tickets are short-lived, origin-bound and restricted to configured private WebSocket hosts. No additional route-level bypass was established in this pass.
- Account identity export is implemented in `PrivacySettingsController`: it excludes shared operational/financial data and secrets, includes only allowlisted consented analytics inside the configured retention window, caps events at 10,000 and reports truncation. Consent withdrawal deletes only that user's product-telemetry rows. This corrects the older “not implemented” note above; no anonymization or destructive account-erasure workflow has been added.
- Tests remain deliberately unexecuted until the final validation stage, per mission order. No PHPUnit, migration, concurrency, static-analysis, TypeScript, frontend, browser or CI pass is claimed.
- Files changed in this continuation include:
  - `app/Http/Controllers/Settings/ProfileController.php`
  - `app/Services/DataExchange/DataImportService.php`
  - `app/Services/DataExchange/DataExportService.php`
  - `app/Services/Operations/SharedOperationsService.php`
  - `app/Services/Gaming/GamingCenterService.php`
  - `app/Services/Hospitality/HospitalityService.php`
  - `app/Services/Restaurant/RestaurantService.php`
  - `app/Services/Manufacturing/ManufacturingService.php`
  - `app/Services/Integrations/ApiTokenService.php`
  - `app/Services/Integrations/WebhookService.php`
  - `app/Services/Integrations/SmsService.php`
  - `app/Services/Subscriptions/ChangeSubscriptionPlan.php`
  - `app/Services/Subscriptions/ManageSubscriptionCancellation.php`
  - `app/Services/Subscriptions/EntitlementService.php`
  - `app/Services/Workspaces/ManageWorkspaceMembers.php`
  - `app/Services/Workspaces/ManageBranchMembers.php`
  - `app/Services/Invitations/CreateWorkspaceInvitation.php`
  - `tests/Feature/Workspaces/BranchMembershipTest.php`
  - `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`
  - `docs/security/identity-route-permission-matrix.md`
  - This checkpoint.
- Next: finish reviewing remaining financial, integration, AI and platform-admin entry points and reconcile route/controller/service checks. Then do one consolidated final validation pass and record exact results. No branch merge or PR merge without explicit authorization.

### Further AI authorization hardening — 2026-12-21

- `ToolPermissionGuard` now locks the actor's user row during an active transaction when validating AI write-tool authorization. This serializes action approval/execution against a concurrent account suspension.
- Added regression coverage proving disabled accounts are rejected by both live voice-session creation and voice synthesis endpoints.
- `AiWorkspaceAccess` now takes the same conditional account-row lock when invoked inside a transaction. Knowledge ingestion paths re-run workspace-management authorization inside the final persistence transaction, rather than relying only on the initial request check.
- Reviewed AI route fragments, session auth, conversation ownership/scope, action lifecycle, workflow authorization, AI memory and knowledge access, and live voice ticket issuance. The remaining review is the transactional revalidation of all AI knowledge source lifecycle mutations and broader platform/financial service coverage.
- Latest verified branch HEAD before this checkpoint update: `355e8c9c886f253484e46e3bfdb7edbbfe2309a5`.
- `development`: `a3dab0011520bb971c087a87591a3b5ed4ef7752`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed. No tests have been executed; final consolidated validation remains deferred.

- Additional AI knowledge lifecycle hardening: workspace knowledge authorization now locks the account row when invoked within a transaction; ingestion rechecks management authorization inside the persistence transaction; the legacy direct source-delete path now rechecks authorization and locks the source before marking it for deletion, then performs storage cleanup and quota release after the database transaction.
- Added disabled-account regression coverage for voice session creation and TTS. These tests are authored but remain unexecuted.
- Latest implementation commit before this checkpoint update: `9c28ac70a8f6408afb0a8f0adf30b3f14beae69b`. Concurrent `development` HEAD observed: `1af8df71e54f4aeffdc96bd8ace864d7a8a2c97e`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.


### Workspace restore service authorization hardening — 2026-12-21

- Resumed from the actual branch history. The mission branch existed and was already active; no branch recreation or history rewrite was performed.
- Current branch at the start of this continuation was `3edfaf392657fe61a0a60d7fa52ca11f43d85a9a`. Recent existing commits also include the ownership-transfer sender-disable cancellation and disabled-account point-ledger guards.
- Identified a service-boundary gap in `RestoreBusinessWorkspace`: the controller's web middleware protected normal requests, but direct/internal service invocation checked only the active Workspace owner row and did not independently recheck the persisted account and Tenant membership state.
- Added a user-row lock and persisted `disabled_at` check, plus an active `tenant_user` membership check under lock, before allowing Workspace restoration. The existing owner-only rule, archived-state validation, plan quota check, and audit event remain intact.
- Added regression cases for direct service calls by a disabled account and a suspended Tenant member in `tests/Feature/Workspaces/WorkspaceArchiveLifecycleTest.php`.
- Changed files in this continuation:
  - `app/Services/Workspaces/RestoreBusinessWorkspace.php`
  - `tests/Feature/Workspaces/WorkspaceArchiveLifecycleTest.php`
  - `docs/IDENTITY_ACCESS_GOVERNANCE_CHECKPOINT.md`
- Implementation commits in this continuation: `40deb1e447105980fc1e1c04095a863cb61225bc`, `392133b6a1c6d35565a46b501ddddc1894886623`, `b6bed99c91330644b8f08c406185b8d454f9cdc7`, `9da3fe36994f265b9fb7a1024034ba403d2daf6a`, `774560e360136e8047e750f9cf79424f93ee3a9d`, and import normalization commit `fa51a02e8ac2716884065bde16e57365f6730aba`.
- Validation status: source reviewed; automated tests, formatter, static analysis, migration checks, frontend checks, and CI have not been run. The two new regression tests are authored but unexecuted, in accordance with the mission's final-validation order.
- Repository snapshot after implementation: `development` observed at `864d9b52987b97058cf1b71a14f1f0a7f5ebb3ef`; `main` observed at `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed. The mission branch remains isolated and diverged from current development (294 commits ahead, 167 behind at the comparison snapshot); no rebase, merge, cherry-pick, or PR merge was performed.
- Remote state: changes were committed directly to `feature/lenya-identity-access-governance`; no force push was used. GitHub branch head is refreshed after this checkpoint commit.

## Next exact action

Continue the service-level authorization audit for remaining Workspace, financial, integration, AI, and platform-admin mutation entry points. Pay particular attention to direct service invocations that rely only on web middleware, and add narrowly scoped regression coverage without running the full test suite until the final validation stage.


### Checkpoint synchronization — 2026-12-21

- Latest implementation commit before this checkpoint synchronization: `64e8be1833d6f3a09ffdc0b6737ad1023eb7c19e`.
- The Tenant membership lock now retrieves the row with `first()` under `lockForUpdate()`, rather than relying on an existence query for the lock. This makes the intended serialization explicit.
- The companion repository checkpoint was updated in commit `7e2168df4b226c366827cdf2363531d5c8be2dcf`; the dedicated checkpoint's previous synchronization commit was `080d8434055b7c4153885b3bbe233a94515cf6c5`.
- At this snapshot, `development` remains `864d9b52987b97058cf1b71a14f1f0a7f5ebb3ef` and `main` remains `0339f608ea3055254128e7008210a1311838a14d`; neither was modified.
- Tests remain unexecuted by design; all validation is reserved for the final stage.


### Latest remote reference refresh — 2026-12-21

- Latest observed `origin/development`: `1264c2a2818a9df18765b7f39c2ccebdcaaac2aa`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current mission branch before this checkpoint refresh: `ce79093bc02bca4c59efabc583e254dfd7335b46`.
- GitHub compare reports this branch is diverged: 300 commits ahead and 168 behind, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`. Per owner rules, no rebase/merge/cherry-pick or development update was performed. Continue only on the dedicated branch; integration requires separate explicit authorization.


### Workspace leave service hardening — 2026-12-21

- Continued the service-boundary review and found `LeaveWorkspace` relied on the web request middleware for account and Tenant state.
- Added a persisted user-row lock and disabled-account rejection, plus a locked active Tenant membership requirement before a member can leave. Workspace and Branch membership history remains retained; the operation still only deactivates membership and does not delete records.
- Added two regression tests for direct service invocation by disabled accounts and suspended Tenant members in `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`.
- Changed files in this continuation: `app/Services/Workspaces/LeaveWorkspace.php`, `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`, and this checkpoint.
- Commits: service `87359fd6596c2cea72d9c05ee1f683e8d0a4daa8`; tests `1ae4d410044a13f77ccebeb7c0ea480afc552d04`, corrected test imports `52785e14743393d31da1f6a3062ccc41e14d104e`; service consistency cleanup `e1f6f810f767c8f23632c951597c06f8343fadaf`.
- Automated tests and formatting remain unexecuted and are deferred to final validation.


### Parallel development reference refresh — 2026-12-21

- Latest observed `development`: `914bd083fa761b0b3a73cd7e221ea5b4e1c49d7f`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Mission branch immediately before this checkpoint update: `ba28f3c2ccae1c0b6fe507a8e0845cf0f1d13857`.
- Compare snapshot: diverged, 309 commits ahead / 171 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. This is expected parallel development drift; no reconciliation was performed. Keep all further work on this branch only.

### Continuation checkpoint — 2026-12-21

- Latest observed branch head before this checkpoint write: `52785e14743393d31da1f6a3062ccc41e14d104e` (`test(identity): fix workspace leave authorization test imports`).
- Protected references: `development=9377521d99a3cda419b2ca7401a76d8036c9963a`; `main=0339f608ea3055254128e7008210a1311838a14d`. The branch compare is diverged: 305 commits ahead / 169 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch was changed; no rebase, merge, cherry-pick, or PR merge was performed.
- Additional service-level hardening in this continuation:
  - Web-session account state is re-read from `users.disabled_at`; personal Tenant provisioning rejects disabled accounts.
  - Workspace and financial authorization lock the persisted account during authorization transactions, including safe role/member reductions; custom-role deletion remains possible in read-only workspaces.
  - Audit writes recheck and lock the actor inside the audit transaction and require an enabled account plus active Tenant membership, retaining the narrow own-invitation-decline exception.
  - User activity writes validate the source audit event, account state, and active Tenant membership; the own-invitation decline exception is retained.
  - User preferences, private/workspace AI-memory mutations, and platform points credits/debits recheck the persisted account under lock. Idempotent points operation retries remain read-only and repeatable.
  - Ownership acceptance cancels a pending transfer if the original sender account was disabled before acceptance.
  - Gaming branch discovery and selected AI tool-discovery contexts require enabled accounts and active membership at the relevant scope.
  - Account export includes allow-listed preferences and unexpired private AI memories owned by the account; it continues to exclude conversation transcripts, arbitrary memory metadata, shared financial/operational records, credentials, and other members' audit data. Non-expiring private-memory rows are included.
  - Telemetry persistence rejects disabled accounts; configured retention days are bounded before event pruning.
- New regression coverage added/extended for stale disabled sessions, direct Tenant provisioning, private-memory operations, preferences, points debit/credit, activity provenance and membership, audit actor status, gaming branch discovery, ownership transfer after sender disable, and export scope.
- Representative changed files include `EnsureAccountIsActive.php`, `ProvisionPersonalTenant.php`, `WorkspaceAuthorization.php`, `FinancialAccountAuthorization.php`, `RecordAuditEvent.php`, `RecordUserActivityEvent.php`, `MemoryService.php`, `UserPreferenceService.php`, `PointsLedgerService.php`, `RespondToWorkspaceOwnershipTransfer.php`, `PrivacySettingsController.php`, the identity route matrix, and corresponding Feature tests.
- **No tests were run.** All PHPUnit, migrations, concurrency, PHP formatting/static analysis, frontend, browser, security, CI, and production-build validation remains reserved for the final stage.

#### Remaining work

1. Finish route-list-to-controller/service reconciliation for every registered non-public route; the current matrix is a source review, not yet a full `route:list` proof.
2. Continue remaining integration, financial, AI and platform-admin direct service entry points, especially queued jobs and lifecycle actions that may run after a user or membership state changes.
3. Document the exact boundary of identity export versus a comprehensive legal data-subject export. Account anonymization and erasure policy remain deferred; no legal retention period or destructive behavior is assumed.
4. Run the full SQLite/MySQL, concurrency, backend, frontend, static-analysis, security and production-build suite only after implementation is complete, then record exact results and fix confirmed failures.

#### Next exact action

Continue auditing queued and scheduled operations that accept user IDs or persisted actors, then finish registered-route reconciliation. Keep all work on `feature/lenya-identity-access-governance`; do not rebase, merge, or touch `development` or `main` without explicit authorization.

### Queued operation identity revalidation — 2026-12-21

- Latest branch head before this checkpoint update: `77b83a2fe2b74544e497e96f8474ec877d331bad`.
- Latest observed protected refs: `development=135136507de435b6f05b7deadbf2af6cdb2eaa2f`; `main=0339f608ea3055254128e7008210a1311838a14d`. GitHub comparison remains diverged: 320 commits ahead / 185 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No protected branch updates, merge, rebase, cherry-pick or PR merge were performed.
- `DataImportService` now rechecks and locks the creator account and verifies active Tenant/Workspace memberships, writable permission, Workspace state and workspace-wide scope inside upload, mapping, confirmation, batch-preparation, final validation and every row-write transaction. Worker failure auditing is system-attributed, so a disabled/revoked creator cannot prevent the failure state from being recorded.
- `DataExportService` now rechecks and locks creator identity and active memberships at each export heartbeat and again in the transaction that finalizes the generated file. The creator's current permission and branch scope must remain valid and match the scope used to generate the file; otherwise the partial file is removed and the job is failed.
- Regression coverage added to `tests/Feature/DataExchange/DataExchangeWorkflowTest.php` for disabling an Import creator after job authorization but before its first row write, and disabling an Export creator between initial job context and final file completion. These tests are authored but **not run**.
- Other queued jobs reviewed in this pass: tax submission/reconciliation, SMS/webhook delivery, SMS provider reports, AI knowledge ingestion and loyalty campaign awards. The latter are system-owned durable business/outbox actions and do not carry an interactive actor identity in the job payload; no unsupported account-to-customer identity relationship was assumed. Their data/tenant/workspace scoping remains a separate validation concern.
- Tests remain intentionally deferred: no PHPUnit, MySQL/SQLite concurrency, migration, static-analysis, frontend, browser, security or production-build execution has occurred.

#### Next exact action

Continue auditing scheduled/system queue jobs for tenant/workspace lifecycle validity and registered-route reconciliation; retain the existing explicit distinction between user-authorized work and durable business outbox/system processing. Keep all changes on `feature/lenya-identity-access-governance`; integration remains unauthorized.


### Owner-authorized continuation and scheduled notification hardening — 2026-12-21

- The project owner explicitly reaffirmed this exact personal workstream branch. Registered the narrow Assistant 3 assignment and scope in `AGENTS.md` and `docs/coordination/branch-governance.md` on this branch only.
- Latest branch head before this checkpoint write: `dda3bb30eb910aef2442f8218212fd94cd06e6d3`.
- Latest observed refs: `development=ebba2e586178403a533cd96456caae472c204807`; `main=0339f608ea3055254128e7008210a1311838a14d` (unchanged). Compare status is diverged: 346 commits ahead / 194 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick, PR creation/merge, or protected-branch write was performed.
- Hardened `DeliverChequeReminders`: recipient candidates are no longer trusted as a stale query snapshot. Before inbox insertion the worker locks and rechecks the persisted user row, active Tenant membership, active Workspace membership, current Workspace role permissions and active Branch memberships. The Workspace itself is locked and must remain an unarchived business Workspace.
- Added unexecuted regression coverage for suspended Tenant members and inactive Workspace members in cheque reminder delivery.
- Hardened the scheduled Hospitality due-stay transition's notification fan-out in `routes/console.php`: candidate recipient IDs are revalidated under locks against enabled account state, active Tenant membership, active Workspace membership, and either an eligible active branch role or an eligible active Workspace manager role before notifications are created.
- Added unexecuted regression coverage for suspended Tenant membership, inactive Workspace membership and inactive Branch membership in Hospitality checkout-due notifications. Existing disabled-account coverage remains.
- Extended `docs/security/identity-route-permission-matrix.md` with the concrete `routes/settings.php` paths, middleware/verification gates, per-account ownership and throttles, and the explicitly public non-sensitive passkey discovery endpoint. The complete registered `route:list` proof remains outstanding; source-level reconciliation is not described as route-list verification.
- Files changed in this continuation: `AGENTS.md`, `docs/coordination/branch-governance.md`, `app/Console/Commands/DeliverChequeReminders.php`, `routes/console.php`, `tests/Feature/Financial/ChequeManagementTest.php`, `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php`, this checkpoint, `docs/DEVELOPMENT_CHECKPOINT.md`, and `docs/security/identity-route-permission-matrix.md`.
- Commits in this continuation: governance `c29c52426b7190873d2bbad4c437ac4df8d86312`; agent instructions `2a142c1f87922e212a76f7666d6d8d7eb6d1a903`; cheque recipient authorization `e4b18b8d312b861336bd3776e1cda8647c2041e5`; cheque regression tests `d9104cc7bdf84c8dbba6ab7738494701a7b82583`; Hospitality recipient authorization `4b7cb273b68785221dc9fd1c7b800f36005b2237`; Hospitality regression tests `67af21e7d92ff89e6d482947ffd239060f136b7c`; settings route matrix `dda3bb30eb910aef2442f8218212fd94cd06e6d3`.
- **No tests, migrations, static analysis, formatting, browser checks, or CI were run.** All execution and final validation remain deferred as requested.

#### Remaining work

1. Reconcile remaining registered route groups and endpoints with their actual middleware, controller, policy and service guards; run `route:list` and create the exact route inventory only in the final verification stage.
2. Continue the queued/scheduled operation audit, distinguishing actor-authorized actions from explicitly system-owned durable outbox work.
3. Finish documenting identity export and analytics consent boundaries without assuming legal retention or destructive erasure requirements.
4. At the final stage run the complete SQLite/MySQL, concurrency, backend, frontend, static-analysis, security and production-build checks; record exact command results and fix confirmed failures.

#### Next exact action

Continue source-level reconciliation of the remaining identity-sensitive route modules and scheduled/queued entry points on `feature/lenya-identity-access-governance`. Keep `development` and `main` unchanged; no PR, merge, rebase or cherry-pick is authorized.


### Scheduled finance and payroll actor locks; route-module reconciliation — 2026-12-21

- Latest branch head before this checkpoint write: `edf5314857b2421afae011c73eb49e92d6dcad5b`.
- Latest observed refs: `development=ebba2e586178403a533cd96456caae472c204807`; `main=0339f608ea3055254128e7008210a1311838a14d` (unchanged). Compare is diverged: 352 commits ahead / 194 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, merge, cherry-pick, PR creation/merge, or protected-branch write was performed.
- Hardened `SendFinancialDueReminders`: each event now enters a database transaction, locks and reloads the actor, then locks/revalidates active Tenant membership, active Workspace membership and an unarchived business Workspace before queueing both SMS and Webhook outbox entries. The locks are retained across both outbox operations, so an account disablement or membership suspension cannot race the system job's actor validation. No system actor is substituted when there is no eligible actor.
- Hardened `PayrollAuthorization` write paths: when called inside a transaction, current account, Tenant membership, Workspace membership, relevant Branch row and Branch membership rows are locked before payroll authorization is accepted. Read-only checks retain non-locking behavior. This keeps payroll compensation/write authority stable for the enclosing transaction.
- Updated `tests/Feature/Payroll/WorkspacePayrollAccessTest.php` so disabled-account and inactive-Tenant rejection cases exercise the transactional write-authorization path. The existing cheque and Hospitality reminder tests from the immediately preceding checkpoint continue to cover disabled/inactive recipients.
- Extended `docs/security/identity-route-permission-matrix.md` with Growth public acquisition vs pseudonymous telemetry vs authenticated intelligence events vs platform-admin allowlist routes, and a source-level table of API, API token, advanced finance, business finance, vertical, payroll, messaging and report route module gates. This is not a runtime `route:list` inventory; the final registered-route proof remains outstanding.
- Additional reviewed source: `routes/growth.php`, `routes/api.php`, `routes/api-tokens.php`, `routes/business-finance.php`, `routes/advanced-finance.php`, `routes/gaming.php`, `routes/growth.php`, `routes/hospitality.php`, `routes/industry-workflows.php`, `routes/loyalty.php`, `routes/manufacturing.php`, `routes/operations.php`, `routes/personal-finance-recurring.php`, `routes/projects.php`, `routes/rental.php`, `routes/restaurant.php`, `routes/sms.php`, `routes/store-catalog.php`, `routes/vertical-reports.php`, `routes/webhooks.php`, `routes/payroll.php`, `routes/payments.php`, `routes/ai.php` and `routes/settings.php`. Payment callback review confirmed Stripe signature verification and Vandar server-side provider status/amount/track reconciliation for callback flows.
- Files changed since the previous checkpoint: `app/Console/Commands/SendFinancialDueReminders.php`, `app/Services/Payroll/PayrollAuthorization.php`, `tests/Feature/Payroll/WorkspacePayrollAccessTest.php`, and `docs/security/identity-route-permission-matrix.md`.
- Commits: scheduled financial actor locking `521a328b904c2e48cb7d972cc71ac611fbbd4de6`; payroll write authorization locking `227977c2fe273a7b80305a3f51151fa9fa439125`; payroll locked-path regression test updates `edf5314857b2421afae011c73eb49e92d6dcad5b`; route-module matrix `a5c418a212e448e75bb604c863cc7b137d78c680`.
- **No tests, migrations, static analysis, formatting, browser checks or CI were executed.** All PHPUnit/SQLite/MySQL concurrency, backend/frontend, static-analysis, security and production-build validation remains deferred until implementation is complete.

#### Remaining work

1. Continue source-level reconciliation of any remaining route modules/controller/service authorization paths; do not call the route matrix complete until final `route:list` output has been generated and reconciled.
2. Continue scheduled/queued operation actor review, maintaining the distinction between interactive actor-authorized operations and explicitly system-owned durable outbox processing.
3. Finish identity export and consent-boundary documentation without assuming a legal retention period or destructive erasure policy.
4. Run the full SQLite/MySQL, concurrency, backend, frontend, static-analysis, security and production-build test suite only at the final stage; record exact results and remediate confirmed failures.

#### Next exact action

Continue source review of the remaining sensitive controller/service entry points surfaced by the route audit, focusing on direct service invocation and persisted account/membership state. Keep all changes on `feature/lenya-identity-access-governance`; do not rebase, merge, cherry-pick, open/merge a PR, or touch `development` or `main` without separate authorization.


### Refund authorization hardened at controller and provider-service boundaries — 2026-12-21

- Latest branch head before this checkpoint write: `f357896eefb7923d2d72486620e3473af260087c`.
- Latest observed refs: `development=a17e4572079067fd4fa941430dcad1bc3f66b15d`; `main=0339f608ea3055254128e7008210a1311838a14d` (unchanged). The branch is diverged from current development: 366 commits ahead / 198 behind, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge/rebase/cherry-pick/PR operation or protected-branch write occurred.
- Fixed a Tenant-owner authorization gap in `RequestPaymentRefundController`: the actor must have a persisted enabled account and an `owner` Tenant pivot with `status=active`; a suspended/inactive former owner can no longer request a refund based only on a stale owner role.
- Both `StripeRefundService::requestFullRefund` and `VandarRefundService::requestFullRefund` now require an actor ID. Within the same database transaction that locks and transitions the payment into refund-pending, each service locks and validates the actor's persisted account and active Tenant-owner membership, then locks the exact payment within that Tenant. Direct service invocation cannot bypass the owner gate, and account disablement/Tenant suspension cannot race the state transition.
- Updated the controller to pass the actor ID into both provider services. Updated Stripe refund fixtures to provision a real active Tenant owner, updated all service-call tests to pass the actor ID, and added regression coverage proving a suspended Tenant owner is denied at both HTTP and direct-service boundaries with no provider request sent.
- Extended the route permission matrix with the exact Payroll and Payment route groups, including Stripe signature validation, Vandar server-side callback reconciliation, payroll's branch-scoped authority, and refund actor checks.
- Files changed in this slice: `app/Http/Controllers/Payments/RequestPaymentRefundController.php`, `app/Services/Payments/StripeRefundService.php`, `app/Services/Payments/VandarRefundService.php`, `tests/Feature/Payments/StripeRefundTest.php`, `tests/Feature/Payments/VandarRefundTest.php`, `docs/security/identity-route-permission-matrix.md`, and this checkpoint.
- Commits: refund controller active-owner check `373385661fefab5e6cf60bacb315b07d3270d0a5`; Stripe service actor authorization `20bda29239b5acb5de75a4deae62e7c921d9d74d` and closure capture correction `5e63515b681ae7ad99dec1e64fcfa337ca4d0ba1`; Vandar service actor authorization `460650de79b746e35a784290e95f913010641295` and closure capture correction `1d713a745e98253f89f34bab8eb56e15b0c0c34a`; controller actor forwarding `965f4dc7e4f3aab7af62047b784f1e48f06862fb`; Stripe test fixtures/calls `d81ee63c7ae437b491c5259b07b4ab52e17eab6f` and `481207ca39b045e3dbf1c7b978e907a2498b370f`; Vandar suspended-owner/service-boundary coverage `6bf68b01336bbd06b39ddc0ab1b4c8f820d36559` and `5b20e811bc82d48ca9a6b6321b2ed318116fa0de`; route matrix `f357896eefb7923d2d72486620e3473af260087c`.
- **No tests or validation commands were executed.** Payment, tenancy, provider-mock, SQLite/MySQL concurrency and remaining final checks stay deferred as requested.

#### Remaining work

1. Continue checking remaining direct service entry points for persisted user/account status, Tenant/Workspace membership and role checks; retain the route-list proof as a final-stage task.
2. Continue queued/scheduled actor audit and distinguish system-owned durable outbox events from user-attributed actions.
3. Complete privacy export/consent boundary documentation without assuming legal retention periods or deletion requirements.
4. At the final stage run all targeted provider tests, tenancy/payment regressions, full backend/frontend suites, SQLite and MySQL concurrency, static analysis, formatting, browser/security and production-build checks. Record actual outputs and fix confirmed failures.

#### Next exact action

Continue the direct-service authorization review of the remaining sensitive platform and Workspace operations. Do not touch `development` or `main`, and do not merge/rebase/open/merge a PR without separate explicit permission.


### Cheque mutation transaction authorization and concurrency regression — 2026-12-21

- Active branch: `feature/lenya-identity-access-governance`.
- Latest branch head before this checkpoint write: `e10c1e18d44d3c30e146544d973e0cea83f2aebc`.
- Latest observed refs: `development=ee028b1cc7290927899e26aa1f1e046dae18c7e2`; `main=0339f608ea3055254128e7008210a1311838a14d` (unchanged). Comparison is diverged: 424 commits ahead / 231 behind; merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No changes to protected branches, no rebase/merge/cherry-pick, and no PR operation.
- Added `ChequeManagementService::lockActorScope`: inside the mutation transaction it locks and reloads the persisted User row, active Tenant membership, current Workspace, and active Workspace membership; reruns financial and cheque permissions/entitlement checks; and refreshes both Branch scope and payroll-compensation Branch scope.
- Revalidated all actor-initiated cheque mutation transactions: print layout, working calendar, calendar overrides, cheque books, cheque registration, status transitions, holder transfers, multi-allocation settlement, settlement, settlement reversal, reminder creation/status changes, and inbox read-state updates. Shared calendar/print changes require refreshed Workspace-wide authority; branch-scoped managers cannot rely on a stale preflight result.
- Updated payroll-compensation Branch scope resolution to read/lock active Branch membership rows within the transaction.
- Added a concurrency regression test that changes the Tenant membership to suspended immediately after the initial `workspace_user` preflight query and verifies the transactional cheque-book write is rejected without creating a cheque book. Existing direct suspended-owner coverage remains. The new and existing tests were not executed.
- Extended `docs/security/identity-route-permission-matrix.md` with the two-stage cheque authorization model, explicit mutation coverage and the remaining distinction between early request rejection and final in-transaction authorization.
- Files changed in this slice: `app/Services/Financial/ChequeManagementService.php`, `tests/Feature/Financial/ChequeManagementTest.php`, `docs/security/identity-route-permission-matrix.md`, this checkpoint, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Commits: helper `f2f4f89b2e292216614d44831b008416e092e1d1`; payroll branch locking `823058c8351494289f9771a49aa46134cc5e5129`; transaction-boundary enforcement `b3c5547d9f0674b1f08ec24e1855ea8bba4d0994`; concurrency regression `1d7a2981458beaf718df1b022f6d191859b72a5b`; route matrix `e10c1e18d44d3c30e146544d973e0cea83f2aebc`.
- **No tests, migrations, formatter, static analysis, browser checks, or CI were run.** Full validation remains deferred until implementation work is complete.

#### Remaining work

1. Continue direct-service authorization review for the remaining financial and platform services; confirm every write path does final actor/scope validation inside its transaction.
2. Continue scheduled/queued actor and Workspace lifecycle review, retaining explicit system-owned durable outbox boundaries.
3. Finish registered-route reconciliation using the actual runtime `route:list` output at the final validation stage; the current matrix remains source-level documentation, not a verified runtime inventory.
4. Complete privacy export/analytics-consent boundary documentation without assuming legal retention or destructive erasure policy.
5. Run all targeted tests, SQLite/MySQL concurrency, backend/frontend suites, formatter/static analysis, browser/security and production-build checks only at the final stage; record exact outputs and remediate failures.

#### Next exact action

Continue auditing remaining direct-service financial and platform mutation entry points; then finish the scheduled/queued operation classification and route inventory. All work remains on `feature/lenya-identity-access-governance`; do not touch, merge, rebase or cherry-pick into `development` or `main`, and do not create/merge a PR without separate explicit authorization.

### Tax submission and snapshot transaction identity checks — 2026-12-21

- Branch at start of this slice: `41c45a9e565c029ee88122f6421491b91ac09aeb`; observed `development=86aa3762671f5a6b6a9c64f0f5db4cb92c188773`; observed `main=0339f608ea3055254128e7008210a1311838a14d`. Only this feature branch was updated.
- `QueueTaxInvoiceSubmission` now locks and revalidates the persisted enabled User and active Tenant membership before locking the Workspace. It then locks the active Workspace membership and checks the current role, and locks the actor's active Branch memberships and the selected active Branch before queuing the tax submission.
- `CreateSalesTaxInvoiceSnapshot` now applies the same actor-first order within its transaction: User → active Tenant membership → Workspace → active Workspace membership → Branch membership → organization state. It checks enabled account state and rejects unavailable/archived business workspaces before snapshot creation.
- No tests, migrations, static analysis, formatting, or CI were run. Tax tests and full verification remain deferred to the final stage.
- Remaining: audit remaining payment, direct debit, subscription lifecycle and queued actor boundaries; finish runtime route inventory and privacy-boundary documentation; run all tests only after implementation is complete.
