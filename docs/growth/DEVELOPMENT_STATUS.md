# Lenya Growth — Development Status

## Repository and branch
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Source branch: `feature/lenya-growth-platform` (preserved)
- Resolved integration branch: `integration/growth-merge-2026-12-12`
- Base branch: `development`
- Branch base / merge-base: `d082affd2a99d0faf1ece2b0f886ce271414c64b`
- Latest completed checkpoint: `6f6182b3c80bb6bf8ea14576af183487bc586520` (Growth validation run `49018471377`; all four jobs passed).
- Latest CI validation: run `49018471377` on `6f6182b3c80bb6bf8ea14576af183487bc586520` — **all four jobs passed**, including SQLite and MySQL 8.4 Growth suites (44 tests / 460 assertions each), Pint (77 PHP files), production build, TypeScript, frontend checks, Composer audit and npm audit.
- Resolved integration candidate is a direct descendant of `development` (`3de376ee0e8c3c6ff3f07e605f0cedb64245dc17`), with **19 changed files** in its Growth delta. The previously merged Growth foundation remains in the target branch. Four historical migrations and the already-present rate-limit regression test were retained from `development` to preserve current migration/index contracts.
- Owner explicitly authorized integration into `development`; `main` remains protected and is not part of this operation. Pull request validation must pass before merge.

## Progress
- Overall weighted completion: 99% (implementation progress estimate; ten landing pages are published per owner confirmation, content approval/429/media/SEO/version/artifact workflows are implemented, and the manual paid-conversion/refund ledger is CI-validated on SQLite and MySQL 8.4. Remaining work is owner-side responsive/browser acceptance, payment-source reconciliation and customer lifecycle analytics).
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
  - Private spend receipts: PDF/JPG/PNG uploads limited to 10 MB, private local storage, random storage filenames, SHA-256 metadata, audit events and nested campaign/spend-authorized downloads with private no-store headers.
  - CAC is calculated from recorded campaign spend divided by distinct paid lead customers, grouped by currency. No CAC is inferred from planned budget.
  - LTV, retention and churn are explicitly marked unavailable until customer lifecycle/cohort and gross-margin data exists.
  - Lead CRM with search, stage changes, notes, audit logging and a Kanban board plus retained list view. Kanban now paginates at 200 leads per page, independently of list pagination.
  - CRM follow-up workflow: platform-admin-only assignee selection, follow-up scheduling/clearing/completion, closure automatically clears pending reminders, activity and audit trails; UI controls in board cards and list views.
  - CRM due reminders: scheduled every five minutes, assigned only to configured Growth admins, persisted as private database notifications, deduplicated by event key and linked to an immutable delivery ledger; notification read access is scoped to the recipient.
  - CRM bulk actions: select up to 100 leads from the paginated list, bulk-assign or clear an assignee, or bulk-change stage; operations lock records in stable ID order, enforce platform-admin assignee allowlists, and write per-lead activity and audit records. Closing stages clear pending follow-ups.
  - Private media library: JPG/PNG/WebP/PDF uploads capped at 10 MB, random private storage paths, SHA-256 integrity metadata, alt/caption fields, 30–730 day retention, audited private downloads and image previews, audited deletion, and daily expiry pruning. Landing-page sections can select an image from the library; images become public only when referenced by a published page after two-person approval. Public delivery re-checks live references, and deletion/retention pruning skips media used by published pages.
  - Kanban pagination test creates 201 leads and verifies that page one returns 200 records and page two returns the remaining record; this test passed in run 150.
  - Campaign creation/status management, UTM fields, actual spend entry and campaign performance.
  - Ten synthetic demo scenarios; sandbox uses synthetic data rather than customer records and does not execute customer operations.
  - A/B experiment creation, weighted variants, deterministic pseudonymous visitor assignment and experiment reports with unique conversions, Wilson 95% confidence intervals and minimum-sample guidance; added an input-driven sample-size planner using two-sided 5% alpha, 80% power, equal allocation and relative minimum detectable lift.
  - Marketing Agent wired to the existing `LocalModelRuntime`; only aggregated Growth data is supplied and the agent has no action tools or external publishing capability.
  - Marketing content editor and SEO fields with persisted, admin-only version history; restore creates a draft rather than changing the public page. Image assets are selectable per section, with image-only validation and public rendering gated by approved publication.
  - Two-person publishing approval: edits/restores create drafts, explicit submission creates a pending review, neither the editor nor submitter can approve/reject their own version, reviewer approval is audited and publishes atomically, and rejection leaves live content unchanged.
  - Dedicated Growth GitHub Actions validation workflow with Wayfinder generation, backend tests, PHP formatting, TypeScript, frontend checks/build and dependency audits.
- Feature tests currently passing: 44 Growth tests, 460 assertions in both SQLite and MySQL 8.4 on run `49018471377`.
  - Platform-admin allowlist access.
  - Campaign spend/reversal authorization, immutable ledger, private receipt uploads/downloads, audit logging and idempotency.
  - Content version history, scoped restore and two-person approval/rejection.
  - Dashboard industry, currency, CAC, channel attribution and previous-period comparisons.
  - Synthetic demo sandbox.
  - Deterministic A/B assignment and confidence reporting.
  - CRM assignment, follow-up lifecycle, due reminder command, notification idempotency and per-user read scope.
  - Bulk CRM feature tests cover audited assignment, clearing/reassignment, terminal-stage follow-up cleanup, invalid assignees, duplicate IDs and non-admin denial; all passed in run 146. Wilson interval boundary coverage adds zero-conversion, all-conversion and zero-assignment cases.
  - Public lead acquisition, campaign attribution and tracking idempotency/pseudonymization.
- Latest completed CI run: `49018471377` on checkpoint `6f6182b3c80bb6bf8ea14576af183487bc586520` — **all four jobs passed**.
  - SQLite Growth feature suite: 44 tests, 460 assertions — passed.
  - MySQL 8.4: complete application + Growth migrations — passed.
  - MySQL 8.4 Growth feature suite: 44 tests, 460 assertions — passed, including conversion ledger idempotency, scoped partial/full refunds, immutable ledger triggers and net revenue/CAC metrics.
  - Pint: 77 PHP files — passed.
  - Production frontend build, TypeScript and frontend checks — passed.
  - Composer and npm dependency audits — passed.
  - All generated Growth index names are within MySQL's 64-character identifier limit; four long composite index names were replaced with explicit short names.
- This is CI verification on GitHub Actions

## Incomplete modules and known gaps
- Analytics: manual paid conversions can now be recorded against a CRM lead with idempotency and audit history; refunds are separate append-only entries and are capped at the remaining amount. Revenue and CAC are net of recorded refunds and remain currency-separated. This is an admin-entered ledger, not a payment-gateway/bank reconciliation integration. LTV, retention and churn remain unavailable until reliable customer lifecycle/cohort and gross-margin inputs exist.
- CRM: bulk assignment/stage workflows and Kanban pagination are implemented and covered by passing backend tests. Internal due reminders and per-user notification UX are implemented.
- Content: private media library, image-to-section binding, private previews, publication-gated public image delivery and retention protections are implemented. Advisory SEO checks and side-by-side comparison of the current page with historical/proposed versions are implemented. Admin-only printable poster and full catalog views now use published page content only, log generation, and use private no-store image previews; the browser print dialog is used to save as PDF. Owner-side responsive/browser acceptance remains. Public publishing uses two-person approval.
- Campaigns: receipt attachments and database-level spend/reversal immutability are implemented; richer cost attribution and attachment retention/cleanup policy remain.
- A/B testing: add confidence interval edge-case tests, power/sample-size planning, richer breakdowns and safeguards against repeated-peeking interpretations.
- Marketing Agent: runtime connection is implemented but requires a configured and healthy local AI provider; external/sensitive actions intentionally remain unavailable pending human approval design.
- Industry pages: ten initial content sets exist and have been published per owner confirmation; admin-only poster/catalog print views now generate from published content. Further editorial review and responsive browser acceptance remain.
- Security and quality: Growth admin allowlist, upload validation, private storage, public-reference gating, retention protection, immutable financial ledger constraints, rate limits, payload limits, idempotency, privacy controls and dependency audits are implemented. Full MySQL 8.4 migration and Growth feature CI passed; final owner WAMP/browser acceptance remains.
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
- `main` is protected and must not be changed before local acceptance. Changes to `development` are permitted only with explicit owner authorization. Never delete or rewrite historical branches.

## Environment limitations
- GitHub connector can read and write repository files but does not provide the owner's local PHP/Node runtime.
- Prior exact Growth code checkpoint `6f6182b3c80bb6bf8ea14576af183487bc586520` passed GitHub Actions run `49018471377` (SQLite/MySQL 8.4 Growth suites, Pint, production build, TypeScript, frontend checks and dependency audits). The resolved integration candidate requires its own CI run before merge.
- AI provider secrets and external marketing integrations are not assumed to exist.

## Owner-side acceptance
- The owner reported that all seven remaining landing pages were published, completing the initial ten-page launch set.
- The owner reported all seven remaining landing pages published, completing the initial ten-page set. The owner tested the named 429 rate-limit correction locally and confirmed the approval workflow no longer returns the reported error. Local visual acceptance of the SEO/version comparison and poster/catalog print outputs remains outstanding.

## Exact last stopping point
- Owner confirmed that all ten industry landing pages have been published and locally verified that the Growth approval flow no longer returns the previous 429 error.
- Growth content studio: private media library and image-to-section binding, two-person publication, audit history, advisory SEO checks and side-by-side version comparison are implemented.
- Admin-only poster and full catalog print views use published page content only; generation is audit-logged, drafts return 404, and private image previews are used. Save as PDF is via the browser print dialog; no binary PDF is generated server-side.
- CRM paid-conversion ledger: an authorized Growth admin can manually record an actual payment with amount in base currency units, currency, date and optional reference. An idempotency UUID prevents duplicate submissions.
- Refunds/reversals are separate append-only ledger rows, require a reason, are scoped to the parent payment/lead and cannot exceed its remaining balance. Both payment and reversal rows reject direct update/delete in SQLite and MySQL 8.4; mutations are audit-logged.
- CRM shows the latest five payment entries and remaining balances. Dashboard revenue and CAC are calculated net of recorded refunds, by currency; currencies are not combined and fully refunded sales are excluded from paid-customer counts. The ledger is manual admin entry, not automated payment-gateway or bank reconciliation.
- Exact code checkpoint `6f6182b3c80bb6bf8ea14576af183487bc586520` passed CI run `49018471377`: four jobs green, 44 Growth tests / 460 assertions on both SQLite and MySQL 8.4, Pint 77 files, production build, TypeScript, frontend checks and dependency security audits.
- Integration branch `integration/growth-merge-2026-12-12` contains the resolved Growth delta while retaining the current `development` CRM reminders, bulk actions, pagination and independent review guards. PR #124 is the validation/merge handoff; merge remains gated on its CI.
- `main` remains unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`.
- Owner-side responsive/browser acceptance of the SEO/version comparison and poster/catalog views remains outstanding. Payment-source reconciliation and lifecycle/cohort data for LTV, retention and churn also remain.
## Next actions
1. Complete owner-side responsive browser acceptance of the SEO report, side-by-side version comparison, payment/refund CRM controls and poster/catalog print views.
2. Decide whether to connect an authoritative payment provider/bank reconciliation source; until then the ledger records admin-entered payments and does not independently verify them.
3. Add subscription/customer lifecycle and gross-margin data before implementing LTV, retention and churn calculations.
4. Complete exact-head CI for PR #124 and merge only after all required checks pass. Keep `main` unchanged until owner-side local acceptance.