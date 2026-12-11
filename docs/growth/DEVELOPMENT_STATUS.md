# Lenya Growth — Development Status

## Repository and branch
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-growth-platform`
- Base branch: `development`
- Branch base / merge-base: `d082affd2a99d0faf1ece2b0f886ce271414c64b`
- Latest verified code checkpoint: `cf803e9083bb748baa528564422329b62cfddfe5`
- Latest comparison before this status update: 120 commits ahead of `development`, 2 behind; status is diverged.
- The two commits on `development` touch only `scripts/setup-wamp-ai.ps1` and `tests/Frontend/Assistant4/wamp-local-ai-setup.test.mjs`; no overlapping Growth files were found. They have not been merged into this branch to avoid pulling in another assistant's unrelated work.
- Merge policy: do not merge into `development` or `main` without explicit owner approval.

## Progress
- Overall weighted completion: 48%.
- Current phase: Phase 2 — feature completion and integration hardening.
- Completed implementation groups (implementation complete, subject to further product review):
  - Platform-level Growth foundation: dedicated `growth_*` schema, models, services, routes, admin middleware and environment-configured immutable user-ID allowlist.
  - Tenant/workspace context isolation for Growth admin/public routes, including public experiment assignment; request context is cleared in middleware finally blocks.
  - Ten industry records and ten Persian landing-page content sets.
  - Public landing page, lead capture, pseudonymous analytics events, explicit analytics consent UI, campaign attribution carried through the lead form, and live experiment variant rendering.
  - Growth dashboard with date, industry and campaign filters; visitor, lead, qualification, demo, trial, paid-conversion and revenue metrics; daily trend, industry performance and campaign performance.
  - Revenue attribution is grouped by currency; different currencies are never added together.
  - Campaign spend ledger: actual spend entries are immutable from the UI, currency is inherited from the campaign, each entry has a unique idempotency key and admin audit log, and duplicate payloads cannot be silently changed under the same key.
  - CAC is calculated from recorded campaign spend divided by distinct paid lead customers, grouped by currency. No CAC is inferred from planned budget.
  - LTV, retention and churn are explicitly marked unavailable until customer lifecycle/cohort and gross-margin data exists.
  - Lead CRM with search, stage changes, notes, audit logging and a Kanban board plus retained list view (Kanban currently displays the newest 200 matching leads).
  - Campaign creation/status management, UTM fields, actual spend entry and campaign performance.
  - Ten synthetic demo scenarios; sandbox uses synthetic data rather than customer records and does not execute customer operations.
  - A/B experiment creation, weighted variants, deterministic pseudonymous visitor assignment and experiment reporting endpoints.
  - Marketing Agent wired to the existing `LocalModelRuntime`; only aggregated Growth data is supplied and the agent has no action tools or external publishing capability.
  - Marketing content editor, SEO fields, preview, publishing and persisted content version history with admin-only history endpoint.
  - Dedicated Growth GitHub Actions validation workflow with Wayfinder generation, backend tests, PHP formatting, TypeScript, frontend checks/build and dependency audits.
- Feature tests currently passing:
  - Platform-admin allowlist access.
  - Campaign spend authorization, audit logging and idempotency.
  - Content version history and authorization.
  - Dashboard industry, currency and CAC calculations.
  - Synthetic demo sandbox.
  - Deterministic A/B assignment.
  - Public lead acquisition, campaign attribution and tracking idempotency/pseudonymization.
- Latest CI run:
  - Workflow run: `48882726969` (run 40), conclusion: success.
  - Laravel Growth tests: 10 passed, 50 assertions.
  - Pint: 46 PHP files passed.
  - Production frontend build: passed.
  - TypeScript: passed.
  - Frontend checks: passed.
  - Composer and npm dependency audits: passed.
- This is CI verification on GitHub Actions, not local execution on the owner's WAMP machine.

## Incomplete modules and known gaps
- Analytics: add period comparisons, richer channel attribution and revenue-quality checks. CAC now works from spend records, but LTV, retention and churn remain unavailable until reliable lifecycle/cohort data and gross-margin inputs exist.
- CRM: complete assignment/follow-up scheduling, bulk workflows, reminders and full pagination for Kanban (current board cap: 200).
- Content: version snapshots and history are implemented; restore/rollback, media library, catalog/poster generation and approval workflow remain incomplete.
- Campaigns: add spend editing/correction via auditable reversal entries, receipts/media attachments and deeper channel attribution. Spend records are currently append-only.
- A/B testing: add sample-size/confidence guidance, stronger conversion attribution tests and a richer reporting UI.
- Marketing Agent: runtime connection is implemented but requires a configured and healthy local AI provider; external/sensitive actions intentionally remain unavailable pending human approval design.
- Industry pages: ten initial content sets exist; further editorial review, industry-specific catalogs/posters, SEO validation and responsive browser review remain.
- Security and quality: complete full audit for authorization, rate limits, payload limits, idempotency, privacy retention, CSRF/XSS, migration compatibility and all cross-module route bindings.
- Browser-based visual testing and real database migration testing on the owner's MySQL/WAMP environment remain outstanding.

## Architecture and security decisions
- Lenya Growth is a platform-level module, separate from customer Tenant and Workspace records.
- All Growth-owned tables use the `growth_` prefix.
- Admin management endpoints require authentication plus an explicit platform-admin ID allowlist; tenant/workspace membership is not a platform-admin authority.
- Public tracking stores HMAC-pseudonymized visitor/session identifiers and excludes contact data.
- Demo scenarios use synthetic data only and must not invoke customer operations.
- Marketing Agent receives aggregated Growth metrics only; no lead contact details, tenant records or workspace records are passed to the runtime.
- The Agent can analyze and draft only; it cannot send messages, publish content, modify campaigns or call external services.
- CAC is computed only from recorded spend and distinct paid leads; currencies are never mixed.
- Spend records are append-only and idempotent; corrections require an auditable reversal workflow.
- Never edit `main` or `development`; never delete branches; do not merge or open a merge PR without approval.

## Environment limitations
- GitHub connector can read and write repository files but does not provide the owner's local PHP/Node runtime.
- CI is green for the current code checkpoint; local WAMP migration/browser verification remains outstanding.
- AI provider secrets and external marketing integrations are not assumed to exist.

## Exact last stopping point
- Repaired PHP route/controller/template syntax defects, missing imports and public experiment route tenant-context bypass.
- Added CRM Kanban while retaining list view.
- Added content version schema/model, transactional snapshots, history endpoint, UI history panel and authorization test.
- Fixed public UTM campaign propagation into lead capture and added attribution test.
- Added industry analytics, currency-safe revenue reporting, and dashboard metric regression tests.
- Added append-only campaign spend ledger, admin audit trail, idempotency checks, campaign UI and currency-aware CAC calculations.
- Latest code checkpoint `cf803e9083bb748baa528564422329b62cfddfe5` passed the full Growth CI workflow.
- No merge has been performed.

## Next actions
1. Add spend reversal/adjustment workflow and receipt attachments with audit history.
2. Complete CRM assignment and follow-up scheduling, content restore/approval and media/catalog/poster workflows.
3. Improve A/B experiment reporting, period comparisons and conversion attribution.
4. Complete remaining security audit and responsive/browser review.
5. Re-check the two unrelated `development` commits before any future branch synchronization. Keep this feature branch unmerged pending owner approval.
