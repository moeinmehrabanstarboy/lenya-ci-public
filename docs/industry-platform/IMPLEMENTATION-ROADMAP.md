# Implementation Roadmap

## Phase 1 — Evidence and baseline

- [x] Inspect current Git refs and establish a dedicated branch from the latest Development commit.
- [x] Audit the Workspace profile catalogue, resolver, creation flow, entitlement checks and representative vertical routes.
- [x] Create the first Holoo source catalogue and initial feature/gap matrix.
- [x] Refresh the official Holoostore, Holoo APEX, Spad and Help navigation snapshots; distinguish product/category result counts from verified occupational product counts.
- [ ] Exhaust all catalogue pages, all relevant Holoo product pages and detailed help manuals.
- [x] Refresh all 12 public Spad system pages and map advertised scope to actual Lenya routes/services/tests in `SPAD-CAPABILITY-MAP.md`.
- [ ] Complete the full route/role/permission/workflow and financial-posting coverage matrix.

## Phase 2 — Industry Pack platform model

- [x] Add a strict, data-only, versioned manifest contract.
- [x] Add a server-owned registry for the 15 Workspace profile definitions (14 active manifests plus the `commercial.legacy` compatibility manifest).
- [x] Add versioned Workspace installation records and append-only lifecycle events.
- [x] Implement idempotent install, upgrade, disable and reactivation with transaction/row locking.
- [x] Adopt existing business Workspaces through a non-destructive data migration.
- [x] Enforce manifest module/family declarations together with existing tenant, permission and plan-entitlement controls.
- [x] Hide inactive pack modules from workspace navigation while retaining the management/recovery path.
- [x] Add a server-owned route, navigation, report, role and permission contribution catalogue, validated against Laravel route names and the Workspace permission catalogue.
- [x] Add a strict server-owned settings-schema registry, normalization and Workspace-scoped settings persistence.
- [x] Expose a role-specific permission matrix derived from the existing WorkspacePermission policy and constrain it to the pack's own contribution allowlist.
- [x] Add branches as a reviewed optional module for profiles that already declare it and support exact/bounded SemVer dependency contracts.
- [ ] Expand optional-module choices by vertical after product-level source verification; current populated optional choice is limited to branches.

## Phase 3 — Workspace onboarding

- [x] Preserve the current six-step business Workspace creation flow and design tokens.
- [x] Preview the selected pack's version, required modules, declared capabilities and minimum platform version.
- [x] Keep pack installation transactional with Workspace creation.
- [x] Add server-validated selection of manifest-declared optional modules to the six-step Workspace creation wizard; persist the selection in the same transaction as Workspace creation and pack installation.
- [ ] Display resolved cross-pack dependency details and final plan-entitlement confirmation in the wizard before submission.
- [ ] Expand family/category choices only from verified occupational requirements.

## Phase 4 — Workspace branding

- [x] Add a Workspace-scoped brand aggregate and versioned logo assets.
- [x] Add tenant-safe brand settings and private logo upload/streaming.
- [x] Add image validation, private storage, audit records and quota accounting.
- [x] Integrate primary/light/dark/symbol logos into the Workspace shell without replacing Lenya identity.
- [ ] Finish browser-level theme, accessibility, responsive and cross-workspace visual verification.

## Phase 5 — Domain packs

Prioritize reuse before new domains. Extend the scope with the newly re-verified APEX menu labels (confectionery/supermarket, building/property, fashion/personal services, vehicle retail/services, digital/electronics and precious metals/currency) only after product pages and manuals confirm distinct workflows:

1. Retail/trading and distribution gaps.
2. Manufacturing and contracting feature gaps.
3. Restaurant/cafe and hospitality gaps.
4. Auto service.
5. Sports facilities.
6. Medical and beauty clinic (after privacy/legal review).
7. Bakery/grains.
8. Rental Goods V1 implementation is delivered on the mission branch (assets, confirmed-booking and active-contract overlap prevention, contracts, handover/return, deposits, late/damage settlement, balance/refund, member/branch permission isolation, idempotent ledger retries and eight focused feature methods); exact-head CI and owner browser acceptance remain pending.
9. Scrap/recycling.
10. Insurance agency.
11. Wood/MDF only after official evidence is found.
12. Dedicated fixed-asset register, depreciation and disposal lifecycle (new domain).
13. Departmental procurement requisitions, approvals, supplier evaluation and budget commitments (extend purchasing foundation).

Each vertical needs a written domain model, workflow state machine, roles, financial postings, branch boundaries, operational reports and feature tests. Existing domains remain **incomplete** until their source-to-code gaps are validated; no occupational pack is marked fully accepted.

## Phase 6 — Integrations

- [ ] Identify real vendors and official API contracts.
- [ ] Add OAuth/token storage, scope minimization, secret rotation and redacted logs.
- [ ] Add webhook verification, idempotency, retries and dead-letter/reconciliation flows.
- [ ] Do not create mock external APIs that pretend to be connected.

## Phase 7 — Quality and delivery

- [x] Confirm full PHPUnit feature/unit suite, SQLite and MySQL 8.4, migration rollback/reapply, frontend contracts, static quality/format, OpenAPI lint and production build on the earlier verified source HEAD f7d7e88825767a3468ae5ce5999e275e09f3712f.
- [x] Run exact-head SQLite full PHPUnit, receipt/workflow regressions, migration rollback/reapply, Pint/static quality, OpenAPI lint, frontend contracts and Vite production build on `ce79ce7bf32f9736745bf76d6a0ef27a96d25339` (run `50637963705`).
- [x] Run exact-head MySQL 8.4 migrations, full Laravel suite and migration rollback/reapply (run `50637963758`) and Composer/npm audits (run `50637963711`).
- [x] Add and run authorization, tenant-isolation and Workspace media-isolation tests for the implemented pack/branding operations.
- [x] Define the dedicated fixed-asset register, lifecycle, branch security and acceptance boundary in `FIXED-ASSET-DOMAIN-SPEC.md`.
- [x] Implement and validate the fixed-asset V1 code path: register, identity, acquisition facts, custody/location, branch-scoped transfer, maintenance/idle/disposal state and append-only event history. Exact-head SQLite/MySQL suites passed on `ce79ce7`.
- [ ] Obtain and approve depreciation, capitalization, tax-book and disposal-journal policy before implementing any calculation or automatic posting.
- [x] Define the departmental procurement domain, approval, supplier evaluation, budget commitment and purchase-order handoff in `PROCUREMENT-DOMAIN-SPEC.md`.
- [x] Implement and validate procurement V1: versioned requisition/approval, quote evaluation, budget hold/release, atomic PO conversion, multi-receipt supplier-payable reconciliation, variance capture and post-reconciliation budget-capacity protection. Exact-head SQLite/MySQL/security CI passed on `ce79ce7`.
- [ ] Expand abuse/race testing across all future vertical operations and large media uploads.
- [ ] Confirm real-browser RTL, responsive, keyboard and accessibility checks; the Assistant4 browser job was skipped by its workflow gate and GitHub frontend build/contract tests do not replace visual browser acceptance.
- [ ] Update both checkpoint files after every meaningful stage.
- [ ] Prepare the branch for local owner testing; request merge authorization only after an evidence-backed final report.
