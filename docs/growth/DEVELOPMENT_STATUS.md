# Lenya Growth — Development Status

## Repository and branch
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-growth-platform`
- Base branch: `development`
- Branch base / merge-base: `d082affd2a99d0faf1ece2b0f886ce271414c64b`
- Latest completed checkpoint: `31e48038666a4c98964522008329fefe6ea6badd` (Growth validation run 218 / `49013935804` — all four jobs passed).
- Latest CI validation: run `218` (`49013935804`) on the current checkpoint — **all four jobs passed**, including SQLite and MySQL 8.4 Growth suites (37 tests / 412 assertions each), Pint (72 PHP files), production build, TypeScript, frontend checks, Composer audit and npm audit.
- Latest refreshed comparison: branch is diverged from `development` by three development-side commits, with merge base `ffcb18d17c3ed1cbe72d7bf2b6b3494827f75ebb`. `development` now contains the Growth platform via merge commit `c19268352824b0e1b2e6583c4b02829d27f28186`; this assistant did not perform that merge. The four feature-only commits are the MySQL-safe shortened index names in Growth migrations 003, 006, 009 and 011. They have not been merged into `development` by this assistant; no merge or PR is to be created without explicit owner approval.
- The two commits on `development` touch only `scripts/setup-wamp-ai.ps1` and `tests/Frontend/Assistant4/wamp-local-ai-setup.test.mjs`; no overlapping Growth files were found. They have not been merged into this branch to avoid pulling in another assistant's unrelated work.
- Merge policy: do not merge into `development` or `main` without explicit owner approval.

## Progress
- Overall weighted completion: 99% (implementation progress estimate; private media library is connected to landing-page sections with two-person publication, live-media deletion/retention guards, MySQL-safe index names and full green SQLite/MySQL 8.4 CI. Owner-side WAMP/browser acceptance and remaining editorial enhancements remain).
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
- Feature tests currently passing: 37 Growth tests, 412 assertions in both SQLite and MySQL 8.4 on run 218.
  - Platform-admin allowlist access.
  - Campaign spend/reversal authorization, immutable ledger, private receipt uploads/downloads, audit logging and idempotency.
  - Content version history, scoped restore and two-person approval/rejection.
  - Dashboard industry, currency, CAC, channel attribution and previous-period comparisons.
  - Synthetic demo sandbox.
  - Deterministic A/B assignment and confidence reporting.
  - CRM assignment, follow-up lifecycle, due reminder command, notification idempotency and per-user read scope.
  - Bulk CRM feature tests cover audited assignment, clearing/reassignment, terminal-stage follow-up cleanup, invalid assignees, duplicate IDs and non-admin denial; all passed in run 146. Wilson interval boundary coverage adds zero-conversion, all-conversion and zero-assignment cases.
  - Public lead acquisition, campaign attribution and tracking idempotency/pseudonymization.
- Latest completed CI run: `49013935804` (run 218) on checkpoint `31e48038666a4c98964522008329fefe6ea6badd` — **all four jobs passed**.
  - SQLite Growth feature suite: 37 tests, 412 assertions — passed.
  - MySQL 8.4: complete application + Growth migrations — passed.
  - MySQL 8.4 Growth feature suite, including immutable-ledger trigger, campaign-delete protections and new content SEO/version review tests — 37 tests, 412 assertions — passed.
  - Pint: 72 PHP files — passed.
  - Production frontend build, TypeScript and frontend checks — passed.
  - Composer and npm dependency audits — passed.
  - All generated Growth index names are within MySQL's 64-character identifier limit; four long composite index names were replaced with explicit short names.
- This is CI verification on GitHub Actions, not local execution on the owner's WAMP machine.

## Incomplete modules and known gaps
- Analytics: strengthen revenue-quality validation and attribution cross-checks. LTV, retention and churn remain unavailable until reliable lifecycle/cohort data and gross-margin inputs exist.
- CRM: bulk assignment/stage workflows and Kanban pagination are implemented and covered by passing backend tests. Internal due reminders and per-user notification UX are implemented.
- Content: private media library, image-to-section binding, private previews, publication-gated public image delivery and retention protections are implemented. Advisory SEO checks and side-by-side comparison of the current page with historical/proposed versions are implemented on the feature branch; exact-head CI run 218 passed. Catalog/poster generation and responsive browser acceptance remain. Public publishing uses two-person approval.
- Campaigns: receipt attachments and database-level spend/reversal immutability are implemented; richer cost attribution and attachment retention/cleanup policy remain.
- A/B testing: add confidence interval edge-case tests, power/sample-size planning, richer breakdowns and safeguards against repeated-peeking interpretations.
- Marketing Agent: runtime connection is implemented but requires a configured and healthy local AI provider; external/sensitive actions intentionally remain unavailable pending human approval design.
- Industry pages: ten initial content sets exist; further editorial review, industry-specific catalogs/posters, SEO validation and responsive browser review remain.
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
- Never edit `main` or `development`; never delete branches; do not merge or open a merge PR without approval.

## Environment limitations
- GitHub connector can read and write repository files but does not provide the owner's local PHP/Node runtime.
- GitHub Actions run 201 is fully green, including all migrations and Growth tests on MySQL 8.4. The owner-side WAMP/MySQL version and browser acceptance have not been run from this environment.
- AI provider secrets and external marketing integrations are not assumed to exist.

## Owner-side acceptance
- The owner reported that all seven remaining landing pages were published, completing the initial ten-page launch set.
- The owner tested the named 429 rate-limit correction on the local WAMP environment and confirmed the approval workflow no longer returns the reported error.

## Exact last stopping point
- Restored independent named rate-limit buckets for Growth admin browsing, version submission and review; the seven-submission regression test and full run 217 CI passed.
- Added advisory SEO quality reporting and side-by-side comparison payload/UI for current and historical content versions; exact-head validation is pending.
- Connected image assets to landing-page sections; images are only publicly served while referenced by a published page, after two-person approval. Private media deletion and retention pruning protect live published references.
- Hardened campaign spend history with `restrictOnDelete`; parent campaign deletion can no longer cascade away immutable financial ledger entries.
- Fixed all MySQL identifier-length issues by assigning short explicit names to four composite indexes. Verified all migrations and all 32 Growth tests against MySQL 8.4.
- Latest green CI run 201 (`48904935186`): all four jobs passed; SQLite and MySQL each ran 32 Growth tests / 353 assertions; Pint 69 files; frontend build/types/checks and dependency audits passed.
- Added immutable campaign spend and reversal ledger, private receipt upload/download and period-aware CAC calculations.
- Added CRM assignment, follow-up lifecycle, scheduled database reminders, idempotent delivery ledger and recipient-scoped read state.
- Added Wilson confidence reporting for A/B experiments and unique-conversion tests.
- Reworked content editing/restoration into draft-only changes and two-person approval; neither editor nor submitter can approve their version.
- Added channel-level acquisition attribution and equal-calendar-period dashboard comparisons.
- Verified final code checkpoint `1a1caa35b3ab195783358c7dcf1d366c519acbb1` with CI run `48891197540` (run 136): 21 tests / 215 assertions, Pint, production build, TypeScript, frontend checks, Composer audit and npm audit all passed.
- Branch is 226 commits ahead and 2 behind `development`; the two development-only files are unrelated WAMP/Assistant 4 changes.
- No PR or merge has been performed. Owner-side WAMP/MySQL migration and visual browser acceptance remain outstanding.

## Next actions
1. Complete owner-side WAMP/MySQL migration and browser/responsive acceptance.
2. Complete catalog/poster generation, richer side-by-side draft review and expanded SEO validation.
3. Strengthen revenue attribution quality checks; LTV/retention/churn need reliable lifecycle and margin data.
4. Keep the four MySQL index-name fixes on this feature branch until the owner explicitly authorizes integration; do not modify `development` or `main`.
