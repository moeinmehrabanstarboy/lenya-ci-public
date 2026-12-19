# Lenya Industry Pack Platform — Development Checkpoint

## Git state

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-industry-pack-platform`
- Base branch: `development`
- Branch fork point: `5025b7206f11cd52b054680de421aea2e1bd0200`
- Last implementation commit before this checkpoint: `f68773caa6448dc7181c23eccbaa745003a6f217`
- Comparison at checkpoint: 25 commits ahead of `development`, 0 behind.
- `development` observed at `5025b7206f11cd52b054680de421aea2e1bd0200`; not modified.
- `main` observed at `0339f608ea3055254128e7008210a1311838a14d`; not modified.
- No merge, rebase, force-push or Pull Request merge was performed.

## Implemented

### Industry Pack engine

- Added a data-only `IndustryPackManifest` contract with strict key and identifier validation, SemVer checks, Workspace profile identity/family validation, module allow-lists, minimum platform version checks, unique dependency checks and status validation.
- Added a server-owned `IndustryPackRegistry` that maps the existing 14 Workspace profiles to versioned manifests and validates exact dependency versions and dependency cycles.
- Added Workspace-scoped installation and append-only event records, immutable event handling, install idempotency, version upgrades, disable and reactivation lifecycle.
- Added a legacy workspace adoption migration. System adoption can retain history without attributing the operation to a nonexistent active actor.
- Business workspace creation installs its pack transactionally in the same transaction as Workspace creation.
- Backend module/family authorization now resolves the allowed modules from the trusted manifest, intersects them with current subscription entitlements and rejects disabled installations.
- Inertia workspace summaries hide module entry points when the installed pack is disabled or not active. Workspace settings and the pack-management path remain available for recovery.
- Added a Workspace pack management screen showing manifest metadata, version, status and recent immutable events, with owner/admin-protected enable/disable actions.
- Integrated a versioned manifest preview into the business Workspace creation wizard. The user sees the required modules, declared capabilities and minimum platform version before submitting.

### Workspace branding

- Added Workspace-scoped brand and versioned logo-asset models with tenant/workspace composite foreign keys.
- Added authorized brand metadata update and logo upload services, immutable asset records, audit events and server storage quota accounting.
- Added file-size, actual MIME, image-header, dimension and pixel-count validation. GD-capable servers re-encode supported raster images; the no-GD path is restricted to validated JPEG/PNG/WebP bytes stored privately and served with restrictive response headers.
- Added a private logo streaming endpoint that checks active tenant, Workspace membership/permission, asset ownership and current logo association.
- Added brand settings UI for display name, slogan, description and primary/light/dark/symbol logos. Legal/contact details remain sourced from the Organization record.
- Added active Workspace brand metadata to Inertia and theme-aware primary/light/dark/symbol logo rendering in the workspace shell. Lenya product identity remains present.

## Main files changed

- Industry Pack backend: `app/Support/IndustryPacks/IndustryPackManifest.php`, `IndustryPackRegistry.php`, `app/Services/IndustryPacks/InstallWorkspaceIndustryPack.php`, `app/Models/IndustryPackInstallation.php`, `IndustryPackInstallationEvent.php`, `app/Support/Workspaces/WorkspaceProfileAccess.php`.
- Workspace branding backend: `app/Models/WorkspaceBrand.php`, `WorkspaceBrandAsset.php`, `app/Services/Workspaces/UpdateWorkspaceBrand.php`, `UploadWorkspaceBrandLogo.php`, `app/Http/Controllers/Workspaces/WorkspaceBrandController.php`.
- Pack management and onboarding: `app/Http/Controllers/Workspaces/WorkspaceIndustryPackController.php`, `CreateBusinessWorkspaceController.php`, `resources/js/pages/workspaces/industry-packs/index.tsx`, `resources/js/pages/workspaces/create.tsx`.
- Brand UI and shell: `resources/js/pages/workspaces/branding/edit.tsx`, `resources/js/components/app-workspace-navigation.tsx`, `resources/js/pages/workspaces/organization/edit.tsx`.
- Shared integration: `app/Http/Middleware/HandleInertiaRequests.php`, `app/Services/Audit/RecordAuditEvent.php`, `app/Services/Storage/ServerUploadQuota.php`, `app/Models/Workspace.php`, `routes/web.php`, `config/industry-packs.php`.
- Migrations: `2026_12_19_030000_create_industry_pack_installations.php`, `2026_12_19_031000_adopt_existing_workspaces_into_industry_packs.php`, `2026_12_19_040000_create_workspace_branding_tables.php`.
- Tests: `tests/Unit/IndustryPacks/IndustryPackRegistryTest.php`, `tests/Feature/IndustryPacks/IndustryPackInstallationTest.php`, `WorkspaceIndustryPackManagementTest.php`, `tests/Feature/Workspaces/WorkspaceBrandTest.php`, and the expanded `BusinessWorkspaceCreationTest.php`.
- Scope: 44 files differ from the fork-point `development` tree at the last comparison, including the initial industry audit documents and the implementation files above.

## Validation state

- Automated coverage added for manifest validation, install/idempotency/upgrade/disable/reactivation, immutable events, tenant isolation, pack management UI, Workspace-brand updates/uploads, SVG rejection, asset access isolation, theme logo props, disabled-pack navigation and onboarding manifest preview.
- Latest exact-head CI before this checkpoint: `f68773caa6448dc7181c23eccbaa745003a6f217`.
  - Security audit: in progress.
  - MySQL 8.4 workflow: in progress.
  - SQLite/full test workflow: pending.
  - These are not passing results. The checkpoint commit will create fresh exact-head runs.
- Earlier evidence-backed failures were corrected in later commits: missing logo source-byte loading; test fixture MIME/format mismatch; and brand lookup in tests after the request reset the active Tenant context. No full green test suite has yet been confirmed.
- MySQL migration rollback/reapply previously completed successfully on an earlier run; the full MySQL suite has not been confirmed green on the latest implementation.
- No local WAMP migration, build, or browser smoke test is claimed from this GitHub-only session.

## Remaining work

1. Poll the exact latest CI head and fix only failures confirmed by its logs.
2. Complete the code-owned route/navigation/report/settings registries. Current manifests are generated from the existing 14 profile definitions; optional modules are not yet populated, and no third-party executable plug-in loading exists.
3. Complete per-vertical requirements-to-code mapping, including financial postings, roles, permissions, branches, reports and workflow transitions.
4. Exhaust official Holoo catalogue/product-level evidence and Spad documentation before adding unverified occupational workflows.
5. Implement and test genuinely missing vertical domains by evidence and priority. Medical/beauty workflows require a separate privacy and access-control review before sensitive records are built.
6. Run SQLite and MySQL 8.4 suites, PHP formatting/static checks, TypeScript/frontend tests, production build and browser accessibility/RTL/responsive review.
7. Only after CI is green, prepare the branch for local testing on the owner's WAMP environment.

## Resume instruction

Start from the exact latest HEAD on `feature/lenya-industry-pack-platform`. Recheck branch refs, compare against `development`, inspect both this checkpoint and the GitHub Actions state, then continue from the first outstanding item. Do not copy the work to another branch or repeat completed implementation. Do not modify `development` or `main`, and do not merge without explicit approval.


## Verified CI milestone — 2026-12-19

### Git state

- Source HEAD verified: `f7d7e88825767a3468ae5ce5999e275e09f3712f`.
- `development`: `509d29f64eb01c2ac112a4fc832494fa960ce25f`; mission branch is 43 ahead / 15 behind.
- `main`: `0339f608ea3055254128e7008210a1311838a14d`; unchanged.
- The branch is diverged from current `development`; no merge, rebase or force update has been performed.

### Route / role / report contributions

- Added `IndustryPackContributionCatalog`, a server-owned allow-list for route names, navigation groups, assignable permissions, built-in roles and report references.
- `IndustryPackManifest::fromArray` requires its contribution declarations to match that catalogue exactly. Unregistered routes/permissions/roles/reports cannot enter the manifest.
- Role names are constrained to the current Workspace roles (`owner`, `admin`, `manager`, `member`); permission keys are checked against `WorkspacePermissionCatalog::assignableKeys()`.
- Report references must also exist in the manifest route contribution set.
- Added tests that every declared route resolves through Laravel's named-route registry, that unregistered route contributions are rejected, and that pack permissions are all assignable.
- Connected existing finance, branch, store, restaurant, gaming and hospitality report routes to the relevant modules. The previous missing-report mappings were corrected before the green run.

### Exact-head validation

- GitHub Actions tests run `50530515365`: **success**.
  - SQLite PHPUnit: 1,452 tests; 1,451 passed; 1 skipped; 13,208 assertions.
  - Purchase-receipt integrity and workflow regression suites: passed.
  - SQLite migration rollback/reapply: passed.
  - Frontend dependencies and Wayfinder generation: passed.
  - Static quality/format, OpenAPI lint, frontend contracts and production build: passed.
  - Loyalty regression stage: passed.
- GitHub Actions MySQL 8.4 run `50530515301`: **success**.
  - Full Laravel suite: 1,451 passed; 1 skipped; 12,611 assertions.
  - MySQL 8.4.13 migration rollback/reapply: passed.
- GitHub Actions security-audit run `50530515334`: **success**.
  - Composer dependency audit: passed.
  - npm dependency audit: passed.
- All three runs are for the same exact source HEAD `f7d7e88825767a3468ae5ce5999e275e09f3712f`.

### Remaining gaps

- This is a validated Industry Pack platform baseline, not a fully implemented catalogue of every occupation.
- All current Workspace profile modules remain required; reviewed optional-module choices and compatible-version ranges are not implemented.
- Server-owned settings-schema contributions and per-pack runtime configuration validation remain pending.
- The domain requirements-to-code matrix, workflows, ledger postings and role-specific behavior for unimplemented occupations remain pending.
- Holoo catalogue pagination and Spad manuals are not fully exhausted.
- No local WAMP run or visual browser acceptance is claimed.
- The mission branch is 15 commits behind current `development`. Reconciliation requires an explicit plan; do not merge without approval.

## Resume instruction

Start from the latest GitHub HEAD on `feature/lenya-industry-pack-platform`, recheck refs and Actions, and continue with optional modules, settings schema, route/role/ledger traceability and verified occupational gaps. Do not repeat the completed Industry Pack lifecycle, Workspace branding or exact-head test work. Keep `development` and `main` unchanged until explicitly authorized.
