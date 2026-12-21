# Industry Pack Engine Architecture

## Goals

Replace the closed profile catalogue as the source of product composition with validated, declarative, versioned Industry Packs, while preserving the existing tenant, Workspace, branch, entitlement and permission controls.

## Core records (proposed)

1. **IndustryPackDefinition** — immutable, published pack metadata and version.
2. **IndustryPackInstallation** — Workspace-scoped installation state, selected options, installed version and lifecycle timestamps.
3. **IndustryPackMigrationRun** — auditable application-controlled upgrade result. Never store executable migration code in a manifest.
4. **IndustryPackCapabilityGrant** — resolved capability keys for the Workspace, constrained by plan entitlements.
5. **IndustryPackEvent** — append-only install/upgrade/disable/rollback audit events.

The physical schema and names are subject to implementation review against existing conventions before migration.

## Manifest contract

A manifest is data only. It must include:
- stable pack identifier and semantic version;
- localized display name and description;
- family and supported business archetypes;
- required and optional module IDs;
- dependencies with compatible version ranges;
- declared capability keys;
- permitted route IDs and navigation contribution IDs from server-owned registries;
- permission IDs and role templates from server-owned registries;
- dashboard definition key;
- report definition keys;
- setting schema identifier;
- onboarding guide key;
- minimum platform version and deprecation/migration metadata.

Manifests must reject unknown keys, invalid identifiers, duplicate IDs, unsupported route names, unresolved dependencies, cycles and incompatible versions.

## Security model

- Never execute PHP, JavaScript, SQL, shell or template code from a manifest or user-uploaded file.
- Never let a manifest define arbitrary route closures, controller names, SQL statements, storage paths or permission bypasses.
- A manifest may only reference code-owned allow-listed IDs.
- Backend services remain the authority for every operation; navigation hiding is not authorization.
- Pack resolution is scoped to the current tenant and Workspace. Branch-level operations keep their existing branch guards.
- Plan entitlements intersect with pack declarations; a pack cannot grant a plan-excluded capability.
- Installation and upgrade require a Workspace management permission and audit event.
- Disable hides new entry points and blocks new operations where appropriate, but must not delete historical business records.
- Unknown or invalid installed versions fail closed for new writes and remain readable through a controlled recovery path.

## Resolution flow

1. Load active Workspace and tenant using current tenancy context.
2. Load latest active installation/version for that Workspace.
3. Validate published manifest against application schema.
4. Resolve dependency graph and platform version.
5. Intersect declared capabilities with plan entitlements.
6. Resolve navigation, route availability and dashboard definition from code-owned registries.
7. Enforce operation permission in the corresponding service/controller.
8. Record changes in immutable audit history.

## Compatibility strategy

- Keep `WorkspaceProfileCatalog` as a compatibility adapter during migration.
- Map each existing profile ID to an initial pack ID/version without rewriting legacy IDs in one destructive migration.
- Preserve current `workspace.profile` middleware behaviour while delegating the eventual profile/family/module resolution to the new resolver.
- Existing route IDs and permission checks remain authoritative until explicitly migrated and covered by tests.
- Avoid switching every vertical at once. Migrate one profile family at a time behind tests and feature flags.

## Built-in role permission matrix

Each data-only manifest exposes a role_permissions map for the built-in Workspace roles. The map is derived from the same existing WorkspacePermission policy that authorizes requests, then intersected with the selected pack's server-owned permission contribution set. This prevents a pack manifest from granting a role a permission that is not already supported by Lenya or by that pack. The matrix is descriptive contribution metadata; backend authorization remains enforced by WorkspacePermission, Workspace profile/module access, active Tenant membership and subscription entitlements. Custom Workspace roles remain Workspace-scoped and use the existing validated role-permission catalogue.

## Installation lifecycle

`draft → validated → install_pending → active → upgrade_pending → active`

Additional terminal or exceptional states: `disabled`, `failed`, `needs_repair`.

Each transition must be idempotent and guarded by a row lock / unique operation key. Disabling a pack must not cascade-delete business data.

## Extension points

- Server-owned module registry.
- Server-owned route/navigation registry.
- Dashboard widget registry.
- Report registry.
- Role/permission templates.
- JSON-schema settings registry.
- Onboarding guide registry.

No third-party executable plug-in loading is part of this mission's initial scope.
