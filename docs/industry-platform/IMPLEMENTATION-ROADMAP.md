# Implementation Roadmap

## Phase 1 — Evidence and baseline (current)

- [x] Inspect current Git refs and establish a dedicated branch from the latest Development commit.
- [x] Audit the Workspace profile catalogue, resolver, creation flow, entitlement checks and representative vertical routes.
- [x] Create the first Holoo source catalogue and initial feature/gap matrix.
- [ ] Exhaust all catalogue pages, all relevant product pages and Spad manuals.
- [ ] Verify remaining current Lenya services, route/permission matrix and CI baseline.

## Phase 2 — Platform model

- Design manifest schema and registry.
- Define pack definition/version/install records.
- Define capability dependencies, version constraints and lifecycle transitions.
- Add contract tests and compatibility adapter for existing Workspace profiles.
- Add audit events and idempotent install/upgrade controls.

## Phase 3 — Workspace onboarding

- Expand family/category catalogue from verified sources and mission scope.
- Preview core and optional features before installation.
- Resolve plan entitlement and dependency constraints before creation.
- Install one pack transactionally and provide a clear result/recovery route.
- Preserve existing create-workspace stepper and design tokens.

## Phase 4 — Branding

- Implement Workspace-scoped brand profile and safe media pipeline.
- Add authorized brand settings UI.
- Integrate brand metadata into Workspace shell surfaces without replacing Lenya identity.
- Add member/tenant isolation and upload-security tests.

## Phase 5 — Domain packs

Prioritize reuse before new domains:
1. retail/trading and distribution gaps;
2. manufacturing and contracting feature gaps;
3. restaurant/cafe and hospitality gaps;
4. auto-service;
5. sports facilities;
6. clinic and beauty clinic (after privacy/legal review);
7. bakery/grains;
8. rental goods;
9. scrap/recycling;
10. insurance agency;
11. wood/MDF only after official evidence is found.

Each vertical needs a written domain model, workflow state machine, roles, financial postings, branch boundaries, operational reports and feature tests.

## Phase 6 — Integrations

- Identify real vendors and official API contracts.
- Add OAuth/token storage, scope minimization, secret rotation and redacted logs.
- Add webhook verification, idempotency, retries and dead-letter/reconciliation flows.
- Do not create mock external APIs that pretend to be connected.

## Phase 7 — Quality and delivery

- PHPUnit feature/unit suite and database migration tests.
- SQLite and MySQL 8.4.
- Frontend tests, TypeScript, formatter and production build.
- Authorization and IDOR tests for every pack operation.
- Upload abuse and Workspace media-isolation tests.
- Browser, RTL, responsive and accessibility checks.
- Update both checkpoint files after every meaningful stage.
- Prepare the branch for local owner testing; request merge authorization only after an evidence-backed final report.
