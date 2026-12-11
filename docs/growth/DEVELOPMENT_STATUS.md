# Lenya Growth — Development Status

## Repository and branch
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-growth-platform`
- Base branch: `development`
- Branch base / merge-base: `d082affd2a99d0faf1ece2b0f886ce271414c64b`
- Latest implementation checkpoint: `0fd32e6c792a737a7e4831596530fd5bc9b96eb5`
- Latest refreshed comparison: 168 commits ahead of `development`, 2 behind; status is diverged. Re-run the comparison before opening an integration PR.
- The two commits on `development` touch only `scripts/setup-wamp-ai.ps1` and `tests/Frontend/Assistant4/wamp-local-ai-setup.test.mjs`; no overlapping Growth files were found. They have not been merged into this branch to avoid pulling in another assistant's unrelated work.
- Merge policy: do not merge into `development` or `main` without explicit owner approval.

## Progress
- Overall weighted completion: 82% (implementation and branch CI; excluding owner-side MySQL/WAMP and browser acceptance).
- Current phase: Phase 2 — feature completion and integration hardening.
- Completed implementation groups (implementation complete, subject to further product review):
  - Platform-level Growth foundation: dedicated `growth_*` schema, models, services, routes, admin middleware and environment-configured immutable user-ID allowlist.
  - Tenant/workspace context isolation for Growth admin/public routes, including public experiment assignment; request context is cleared in middleware finally blocks.
  - Ten industry records and ten Persian landing-page content sets.
  - Public landing page, lead capture, pseudonymous analytics events, explicit analytics consent UI, campaign attribution carried through the lead form, and live experiment variant rendering.
  - Growth dashboard with date, industry and campaign filters; visitor, lead, qualification, demo, trial, paid-conversion and revenue metrics; daily trend, industry performance, channel attribution and campaign performance.
  - Dashboard compares equal-length previous calendar periods with the same industry/campaign filters and reports currency-specific revenue/CAC changes without combining currencies.
  - Revenue attribution is grouped by currency; different currencies are never added together.
  - Campaign spend ledger: original spend records are append-only in the UI, currency is inherited from the campaign, each entry has a unique idempotency key and admin audit log, and duplicate payloads cannot be silently changed under the same key.
  - Campaign spend correction: partial/full reversals are separately recorded, UUID-idempotent, amount-capped, transactionally locked and audit-logged; original spend and reversal rows both reject raw updates/deletes at the database layer in SQLite and MySQL. CAC metrics subtract reversal postings in the selected report period and retain currency separation.
  - CAC is calculated from recorded campaign spend divided by distinct paid lead customers, grouped by currency. No CAC is inferred from planned budget.
  - LTV, retention and churn are explicitly marked unavailable until customer lifecycle/cohort and gross-margin data exists.
  - Lead CRM with search, stage changes, notes, audit logging and a Kanban board plus retained list view (Kanban currently displays the newest 200 matching leads).
  - CRM follow-up workflow: platform-admin-only assignee selection, follow-up scheduling/clearing/completion, closure automatically clears pending reminders, activity and audit trails; UI controls in board cards and list views.
  - Campaign creation/status management, UTM fields, actual spend entry and campaign performance.
  - Ten synthetic demo scenarios; sandbox uses synthetic data rather than customer records and does not execute customer operations.
  - A/B experiment creation, weighted variants, deterministic pseudonymous visitor assignment and experiment reports with unique conversions, Wilson 95% confidence intervals and minimum-sample guidance.
  - Marketing Agent wired to the existing `LocalModelRuntime`; only aggregated Growth data is supplied and the agent has no action tools or external publishing capability.
  - Marketing content editor and SEO fields with persisted, admin-only version history; restore creates a draft rather than changing the public page.
  - Two-person publishing approval: edits/restores create drafts, explicit submission creates a pending review, neither the editor nor submitter can approve/reject their own version, reviewer approval is audited and publishes atomically, and rejection leaves live content unchanged.
  - Dedicated Growth GitHub Actions validation workflow with Wayfinder generation, backend tests, PHP formatting, TypeScript, frontend checks/build and dependency audits.
- Feature tests currently passing:
  - Platform-admin allowlist access.
  - Campaign spend authorization, audit logging and idempotency.
  - Content version history and authorization.
  - Dashboard industry, currency and CAC calculations.
  - Synthetic demo sandbox.
  - Deterministic A/B assignment.
  - Public lead acquisition, campaign attribution and tracking idempotency/pseudonymization.
- Latest CI runs:
  - Historical baseline `48882726969` passed before the new feature-hardening commits.
  - Current run `48886957105` (run 91): Growth backend tests passed; Pint passed; Composer and npm audits passed. Production build is active, with TypeScript and frontend checks pending.
  - Do not claim branch CI green until run 91 completes successfully.
- This is CI verification on GitHub Actions, not local execution on the owner's WAMP machine.

## Incomplete modules and known gaps
- Analytics: strengthen revenue-quality validation and attribution cross-checks. LTV, retention and churn remain unavailable until reliable lifecycle/cohort data and gross-margin inputs exist.
- CRM: implement reminder delivery, overdue queue/notification UX, bulk workflows and full pagination for Kanban (current board cap: 200).
- Content: add media library, asset upload/retention, catalog/poster generation, and richer side-by-side draft review. Public publishing now uses two-person approval.
- Campaigns: add receipt/media attachments and richer cost attribution. Database-level update/delete protection for original spend rows remains a hardening candidate; reversal rows are immutable.
- A/B testing: add confidence interval edge-case tests, power/sample-size planning, richer breakdowns and safeguards against repeated-peeking interpretations.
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
- Added immutable, audited campaign spend reversals and currency-aware period CAC handling.
- Added CRM assignment and follow-up lifecycle with allowlisted assignees and audit history.
- Added Wilson confidence reporting for A/B experiments and unique-conversion tests.
- Reworked content editing/restoration into draft-only changes and a two-person approval workflow; author self-approval is blocked.
- Added channel-level lead attribution and equal-calendar-period dashboard comparisons.
- Fixed the content history JSX parse error and Pint import ordering; rewrote content UI with explicit handlers and draft-save copy.
- Latest code checkpoint `668898b1801f77f76edc943c69358e678d9e9578`.
- Latest workflow run `48886957105`: Growth feature tests passed, Pint passed, and Composer/npm security audits passed; production frontend build, TypeScript and frontend checks are still running at checkpoint time.
- No merge or PR has been performed.

## Next actions
1. Confirm run `48887314880` (run 100) passes after new spend immutability, CRM closure and editor self-review protections.
2. Add receipt/media attachments with retention and authorization.
3. Complete CRM overdue reminders, bulk workflow and pagination.
4. Add media library and catalog/poster workflows; improve content review/preview and SEO validation.
5. Improve A/B sample-size/power guidance and analytics revenue-quality tests.
6. Complete security review and responsive/browser acceptance.
7. Re-check the two unrelated `development` commits before any future branch synchronization. Keep this feature branch unmerged pending owner approval.
