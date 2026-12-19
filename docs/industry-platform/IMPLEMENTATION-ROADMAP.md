# Implementation Roadmap

## Phase 1 — Evidence and baseline

- [x] Inspect current Git refs and establish a dedicated branch from the latest Development commit.
- [x] Audit the Workspace profile catalogue, resolver, creation flow, entitlement checks and representative vertical routes.
- [x] Create the first Holoo source catalogue and initial feature/gap matrix.
- [ ] Exhaust all catalogue pages, all relevant product pages and Spad manuals.
- [ ] Complete the full route/role/permission and financial-posting coverage matrix.

## Phase 2 — Industry Pack platform model

- [x] Add a strict, data-only, versioned manifest contract.
- [x] Add a server-owned registry and a compatibility mapping for all 14 current Workspace profiles.
- [x] Add versioned Workspace installation records and append-only lifecycle events.
- [x] Implement idempotent install, upgrade, disable and reactivation with transaction/row locking.
- [x] Adopt existing business Workspaces through a non-destructive data migration.
- [x] Enforce manifest module/family declarations together with existing tenant, permission and plan-entitlement controls.
- [x] Hide inactive pack modules from workspace navigation while retaining the management/recovery path.
- [x] Add a server-owned route, navigation, report, role and permission contribution catalogue, validated against Laravel route names and the Workspace permission catalogue.
- [ ] Complete the per-role permission matrix and settings-schema registry; the current manifest declares role IDs and module permission allowlists but does not yet expose validated per-role settings schemas.
- [ ] Add populated, reviewed optional-module choices and compatible-version ranges; current manifests use the current profile modules and exact dependency versions.

## Phase 3 — Workspace onboarding

- [x] Preserve the current six-step business Workspace creation flow and design tokens.
- [x] Preview the selected pack's version, required modules, declared capabilities and minimum platform version.
- [x] Keep pack installation transactional with Workspace creation.
- [ ] Add reviewed optional-feature selection and final plan/dependency confirmation.
- [ ] Expand family/category choices only from verified occupational requirements.

## Phase 4 — Workspace branding

- [x] Add a Workspace-scoped brand aggregate and versioned logo assets.
- [x] Add tenant-safe brand settings and private logo upload/streaming.
- [x] Add image validation, private storage, audit records and quota accounting.
- [x] Integrate primary/light/dark/symbol logos into the Workspace shell without replacing Lenya identity.
- [ ] Finish browser-level theme, accessibility, responsive and cross-workspace visual verification.

## Phase 5 — Domain packs

Prioritize reuse before new domains:

1. Retail/trading and distribution gaps.
2. Manufacturing and contracting feature gaps.
3. Restaurant/cafe and hospitality gaps.
4. Auto service.
5. Sports facilities.
6. Medical and beauty clinic (after privacy/legal review).
7. Bakery/grains.
8. Rental goods.
9. Scrap/recycling.
10. Insurance agency.
11. Wood/MDF only after official evidence is found.

Each vertical needs a written domain model, workflow state machine, roles, financial postings, branch boundaries, operational reports and feature tests. Existing domains remain **incomplete** until their source-to-code gaps are validated; no occupational pack is marked fully accepted.

## Phase 6 — Integrations

- [ ] Identify real vendors and official API contracts.
- [ ] Add OAuth/token storage, scope minimization, secret rotation and redacted logs.
- [ ] Add webhook verification, idempotency, retries and dead-letter/reconciliation flows.
- [ ] Do not create mock external APIs that pretend to be connected.

## Phase 7 — Quality and delivery

- [x] Confirm full PHPUnit feature/unit suite and database migration tests on the verified source HEAD.
- [x] Confirm SQLite and MySQL 8.4 suites and migration rollback/reapply.
- [x] Confirm frontend contract tests, static quality/format, OpenAPI lint and production build.
- [x] Add and run authorization, tenant-isolation and Workspace media-isolation tests for the implemented pack/branding operations.
- [ ] Expand abuse/race testing across all future vertical operations and large media uploads.
- [ ] Confirm real-browser RTL, responsive, keyboard and accessibility checks; GitHub frontend build/contract tests do not replace visual browser acceptance.
- [ ] Update both checkpoint files after every meaningful stage.
- [ ] Prepare the branch for local owner testing; request merge authorization only after an evidence-backed final report.
