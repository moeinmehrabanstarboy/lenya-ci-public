# Lenya Growth — Development Status

## Repository and branch
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-growth-platform`
- Base branch: `development`
- Base commit at branch creation: `d082affd2a99d0faf1ece2b0f886ce271414c64b`
- Last verified code checkpoint before this status update: `f82545ac85d5b1c0984dd5c6552ae5bcbed23326`
- Merge policy: do not merge into `development` or `main` without explicit owner approval.
- Latest branch comparison before this update: 77 commits ahead of `development`, 0 behind. Re-check after checkpoint.

## Progress
- Overall weighted completion: 38%.
- Current phase: Phase 2 — feature completion and integration hardening.
- Completed implementation groups (not yet production-verified):
  - Platform-level Growth foundation: dedicated `growth_*` schema, models, services, routes, admin middleware and environment-configured immutable user-ID allowlist.
  - Tenant/workspace context isolation for Growth admin/public routes, including public experiment assignment; request context is cleared in middleware finally blocks.
  - Ten industry records and ten Persian landing-page content sets.
  - Public landing page, lead capture, pseudonymous analytics events, explicit analytics consent UI, campaign attribution and live experiment variant rendering.
  - Growth dashboard with date, industry and campaign filters; visitor, lead, qualification, demo, trial, paid-conversion and revenue-attribution metrics; daily trend and campaign performance.
  - Lead CRM with search, stage changes, notes, audit logging and a Kanban board plus retained list view (Kanban currently displays the newest 200 matching leads).
  - Campaign creation/status management and UTM fields.
  - Ten synthetic demo scenarios, including manufacturing/WIP, hospitality, restaurant, retail and AI automation; sandbox uses synthetic in-memory data rather than customer records.
  - A/B experiment creation, weighted variants, deterministic pseudonymous visitor assignment and experiment reporting endpoints.
  - Marketing Agent wired to the existing `LocalModelRuntime`; only aggregated Growth data is supplied and the agent has no action tools or external publishing capability.
  - Marketing content editor, SEO fields, preview, publishing and persisted content version history with admin-only history endpoint.
  - Dedicated Growth GitHub Actions validation workflow and initial feature tests.
  - Fixed confirmed source defects: literal backslash-newline sequences in Growth routes/controllers/template; missing route/controller imports; missing preview props; invalid Inertia/ValidationException references; dashboard campaign trend filtering and campaign visitor metric contract; consent markup ordering.
- Tests added:
  - Platform-admin allowlist access.
  - Public lead acquisition and tracking idempotency/pseudonymization.
  - Synthetic demo sandbox.
  - Deterministic A/B assignment.
  - Content version history and authorization.
- Not yet verified:
  - PHP/Pint, Laravel feature tests, TypeScript, frontend checks/build, dependency audits and browser/visual tests have not been executed in a working runtime.
  - GitHub Actions workflow runs and combined commit statuses returned no runs/statuses for the latest checked commits; CI is therefore not marked passed.
  - Production behavior and database migration execution remain unverified.

## Incomplete modules and known gaps
- Analytics: CAC is deliberately null because actual campaign spend is not stored. LTV, retention, churn, comparison-period reporting and richer attribution remain incomplete.
- CRM: no full assignment/follow-up scheduling workflow, and Kanban is capped at 200 matching leads.
- Content: version snapshots and history are implemented; restore/rollback, media library, catalog/poster generation and approval workflow remain incomplete.
- Campaigns: actual spend tracking and deeper channel attribution remain incomplete.
- A/B testing: add sample-size/confidence guidance, stronger conversion attribution tests and a richer reporting UI.
- Marketing Agent: runtime connection is implemented but requires a configured and healthy local AI provider; external/sensitive actions intentionally remain unavailable pending human approval design.
- Industry pages: ten initial content sets exist; further editorial review, industry-specific catalogs/posters, SEO validation and responsive browser review remain.
- Security and quality: complete full audit for authorization, rate limits, payload limits, idempotency, privacy retention, CSRF/XSS, migration compatibility and all cross-module route bindings.

## Architecture and security decisions
- Lenya Growth is a platform-level module, separate from customer Tenant and Workspace records.
- All Growth-owned tables use the `growth_` prefix.
- Admin management endpoints require authentication plus an explicit platform-admin ID allowlist; tenant/workspace membership is not a platform-admin authority.
- Public tracking stores HMAC-pseudonymized visitor/session identifiers and excludes contact data.
- Demo scenarios use synthetic data only and must not invoke customer operations.
- Marketing Agent receives aggregated Growth metrics only; no lead contact details, tenant records or workspace records are passed to the runtime.
- The Agent can analyze and draft only; it cannot send messages, publish content, modify campaigns or call external services.
- Never edit `main` or `development`; never delete branches; do not merge or open a merge PR without approval.

## Environment limitations
- GitHub connector can read and write repository files but does not provide a local PHP/Node runtime.
- No local Laravel test execution or browser-based visual testing has been performed.
- GitHub Actions is configured but has not reported a run/status for the latest checked commits. Investigate workflow activation/trigger behavior before treating CI as available.
- AI provider secrets and external marketing integrations are not assumed to exist.

## Exact last stopping point
- Repaired the PHP route/controller/template syntax defects and public experiment route tenant-context bypass.
- Added the CRM Kanban board while retaining the list view.
- Added content version schema/model, transactional snapshots, history endpoint, UI history panel and authorization test.
- Added the Growth content migration to the Pint scope and committed the content-version test.
- No merge has been performed.

## Next actions
1. Verify branch head and workflow activation; obtain an actual Actions run or repair trigger configuration.
2. Run Growth feature tests, Pint, TypeScript, frontend checks/build and dependency audits; fix all failures and rerun.
3. Add missing analytics, CRM follow-up/assignment, content restore, campaign spend and A/B reporting safeguards.
4. Complete industry-specific catalogs/posters and final responsive/browser/security review.
5. Update this status file after each completed module group. Keep the feature branch unmerged pending owner approval.
