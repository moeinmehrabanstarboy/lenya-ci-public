# Lenya Intelligence Platform — Development Checkpoint

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Mission branch: feature/lenya-intelligence-platform
- Base branch: development
- Base HEAD at branch creation: a14407a2d27e10a62b0741a39b0893875205ca70
- Protected main observed at start: 0339f608ea3055254128e7008210a1311838a14d (not modified).
- No merge, rebase, release or Pull Request merge has been performed.

## Architecture verified before implementation

- Backend: Laravel; frontend: Inertia + React/TypeScript.
- Platform-wide administration uses EnsureGrowthPlatformAdmin and the immutable-ID allowlist configured through GROWTH_PLATFORM_ADMIN_IDS.
- Platform routes and existing Growth administration are defined in routes/growth.php.
- Existing acquisition tracking uses growth_tracking_events; it is not repurposed for authenticated product telemetry.
- Current Tenant and Workspace are exposed through request-scoped CurrentTenant and CurrentWorkspace contexts. Existing middleware checks active memberships in the same Tenant.
- Existing source-of-truth data includes users, Tenant/Workspace memberships, subscriptions and plans.
- The development source tree had 2,204 paths and 232 migrations at branch creation.

## Implemented in this milestone

- Created platform_intelligence_events with UUID idempotency, actor/Tenant/Workspace references, schema version, module, source, HMAC session fingerprint and structured JSON properties.
- Composite Tenant/Workspace foreign key keeps event scope consistent. Deletion nulls scope rather than leaving orphan context.
- Added authenticated event ingestion. Server derives actor, Tenant, Workspace, session fingerprint and event time. The client cannot assign identities, timestamps or arbitrary properties.
- Allowed only module.viewed and feature.used event names and a finite module allowlist. Free-form properties, raw session IDs, page URLs, IP, search text and personal content are rejected/not collected.
- Added authenticated app-shell module visit instrumentation. Public routes and all admin routes are excluded.
- Added platform-admin-only Intelligence Center with 15 navigable areas.
- Initial data-backed sections: overview, Customer 360 account/membership view, behavior module-view report, product module-view report, subscription status summary and privacy policy view.
- Sections without verified source data explicitly report insufficient data: needs, Flame, customer health, opportunities, personalization, feedback and product experiment evaluation.
- Customer list is bounded to 50 records and masks email local-parts.
- Added configurable 180-day telemetry retention (minimum 30, maximum 730 days), batch prune command and daily schedule.
- Added architecture and privacy notes.

## Files changed/added

- Added database/migrations/2026_12_19_000400_create_platform_intelligence_events_table.php
- Added app/Models/PlatformIntelligenceEvent.php
- Added app/Http/Controllers/PlatformAdmin/PlatformIntelligenceEventController.php
- Added app/Http/Controllers/PlatformAdmin/PlatformIntelligenceController.php
- Added app/Services/PlatformIntelligence/PlatformIntelligenceMetrics.php
- Added app/Console/Commands/PrunePlatformIntelligenceEvents.php
- Added config/intelligence.php
- Added resources/js/pages/admin/intelligence/index.tsx
- Added resources/css/lenya-intelligence.css
- Added tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php
- Added docs/LENYA_INTELLIGENCE_ARCHITECTURE.md
- Updated routes/growth.php
- Updated routes/console.php
- Updated resources/js/layouts/app/app-sidebar-layout.tsx
- Updated resources/js/layouts/app-layout.tsx
- Updated resources/js/pages/admin/dashboard.tsx
- Updated docs/DEVELOPMENT_CHECKPOINT.md

## Validation

- Verified branch creation from the exact development HEAD through GitHub.
- Verified main remained at the observed SHA during implementation.
- Source structure, authorization middleware, tenancy contexts, route conventions, model schema and design tokens were inspected.
- Automated tests, Pint, TypeScript, frontend contracts, production build, migrations, MySQL/SQLite, browser tests and GitHub Actions for the new implementation have not yet been executed/verified in this environment.
- Do not report the feature complete or test-green until the exact feature-head workflows have finished and failures are resolved.

## Remaining work — required next

1. Review the committed diff and run PHP syntax checks, Pint, PHPUnit, TypeScript, frontend formatter/contracts, production build and migrations.
2. Fix evidence-backed failures and rerun the exact failing checks.
3. Add lifecycle events for signup, Workspace creation, checkout/subscription transitions and support outcomes without capturing message bodies.
4. Instrument structured feature-use and workflow start/completion/failure in representative high-value modules.
5. Connect real needs/feedback taxonomy, Flame usage aggregates, transparent health cohorts and opportunity scoring.
6. Connect the subscription funnel to plan comparisons, checkout and immutable subscription/payment ledgers.
7. Complete experiment evaluation, consent/retention controls, authorized exports and admin audit events.
8. Add browser/accessibility, Tenant isolation, privacy, performance and exact-commit CI coverage.
9. Keep all work on this feature branch; do not modify development or main; no merge without explicit authorization.


## Exact-head formatting correction

- Starting code HEAD: 74a0b3d1b82f9537ce57edd0f23fa9322147a939.
- The first CI cycle verified MySQL 8.4 migrations and rollback/reapply, including the new telemetry migration. The tests workflow stopped in changed-PHP static formatting before the full suite: import ordering / redundant blank lines in routes/growth.php and an extra blank line in routes/console.php.
- Corrected only those reported formatting issues. No behavior changes.
- Next: rerun exact-head static quality, full test suite, frontend checks/build and MySQL workflow; then implement lifecycle telemetry with real application event sources.


## Lifecycle telemetry extension — 2026-12-19

- Added \`RecordPlatformIntelligenceEvent\`, a shared recorder with a finite event-name/module/property allowlist, UUID idempotency, server timestamps and source validation.
- Added trusted \`user.registered\` collection from Laravel's \`Registered\` event.
- Added \`workspace.created\` collection inside the existing personal and business Workspace creation transactions. Event actor, Tenant and Workspace IDs are taken from the verified domain operation, not the browser.
- Refactored the authenticated module/feature endpoint to use the same recorder. Client input remains restricted to \`module.viewed\` and \`feature.used\`; no arbitrary properties, identity fields, route paths or content are accepted.
- Full test and static validation for this extension is pending; do not claim a pass before exact-head CI completes.


## Flame and subscription reporting integration — 2026-12-19

- Connected Flame analytics to existing \`ai_requests\` and \`ai_action_runs\`: request/action status counts, unique users, bounded response-latency sample and tool-key counts. Queries deliberately exclude \`ai_messages.content\` and encrypted action arguments, previews and results.
- Connected Growth reporting to existing public pricing-page tracking, payment status counts and immutable subscription-event counts. A true attributed funnel conversion rate is not reported until source identities can be reconciled safely.
- Added a feature test for aggregated Flame request metrics with a private AI conversation present; the response contract exposes aggregate status only.
- Validation is pending for the exact updated commit. No full-suite or frontend pass is claimed until CI completes.


## Shared Persian date input alignment — 2026-12-19

- The previous exact-head frontend contract run found that the Intelligence date filters used native HTML date inputs. Replaced them with the shared Lenya \`Input\` control, which routes date values through the Persian calendar component.
- Corrected PHP import ordering in the lifecycle recorder integration before the next static-quality pass.
- The previous frontend contract run reported eight failures: one was the new Intelligence date field; the other seven were existing contract mismatches in announcements, plan/subscription copy, mission retention and SPA loading/navigation. They remain open until validated and corrected; no test was disabled or weakened.


## Frontend contract and UX fixes — 2026-12-19

- Reworked the announcement component-contract assertions to tolerate multiline React parameter formatting while still verifying that the inbox prop is named \`inbox\` and the admin history prop is named \`announcementHistory\`. No payload or permission assertion was relaxed.
- Updated the cancellation confirmation disclosure so the access-through-period statement is one continuous, readable Persian phrase.
- Corrected the mission evidence inline-preview contract to assert the actual safely quoted filename header (\`inline; filename=\"…\"\`), rather than requiring an unquoted filename. The controller's secure response headers and private storage behavior remain unchanged.
- Removed the forced-visible class from Dashboard Workspace groups so the existing IntersectionObserver controls when those groups enter view; previously the class bypassed the reveal state and contradicted the documented animation contract.
- Named the current path/component values explicitly inside the route-start guard. Same-path and Flame exclusions are unchanged; this makes the navigation contract reflect the actual skip behavior.
- These source and contract changes require a fresh exact-head frontend / PHP / MySQL CI run. No new pass is claimed yet.


## Customer 360 profile — implementation milestone

- Added an admin-only customer detail route under the same EnsureGrowthPlatformAdmin middleware and throttle as the rest of the Intelligence Center.
- Detail aggregates are based on active Tenant and Workspace memberships tied to the same Tenant, with subscription/plan records, Workspace profile categories, active branch counts and plan module entitlements.
- Product activity is limited to event names, modules and timestamps. The profile does not select full email addresses, payment records, staff records, messages, AI conversation content, action arguments/results or raw session identifiers.
- Opening a customer profile writes a bounded intelligence.customer_profile.viewed entry to the existing platform Growth audit log: actor ID, subject user ID, screen key and aggregate Tenant/Workspace counts only. No raw IP or caller-supplied request ID is stored.
- Next: verify detail route authorization, active membership joins, profile output, frontend type/build and audit event behavior in exact-head CI. Validate all sections and pagination boundaries with tests.


## Customer 360 real-membership integration coverage

- Added an integration scenario that provisions a real personal Tenant/Workspace, upgrades that Tenant's existing subscription to Growth, creates a commercial Business Workspace and active branch using the current domain services, then reads the Customer 360 detail through the guarded admin route.
- The test asserts the actual workspace count, branch count, Growth plan, retail profile, licensed module, structured \`workspace.created\` telemetry and admin-view audit entry. It does not use seeded/demo analytical rows.
- Exact-head test execution is pending; this test is not declared passing until CI reports its result.


## Customer 360 query/test hardening

- Removed an unused Tenant ID projection from the Customer 360 query.
- Made Workspace ordering deterministic: personal Workspace first, then business Workspaces, so test and UI ordering remain stable across SQLite and MySQL.
- Changed the real-membership integration test to assert concrete JSON path values instead of treating a raw array as an AssertableJson object.
- The current exact feature-head CI will validate these changes; no pass is claimed yet.


## A/B experiment analytics integration

- Connected the Intelligence Center experiment section to the existing Growth experiment/variant/assignment tables and pseudonymous goal-event tracking.
- The report counts unique visitor assignments and unique post-assignment goal events within the requested date range, provides per-variant conversion rates and Wilson 95% confidence intervals, and marks fewer than 100 assignments as insufficient.
- No visitor keys, variant content, lead details or raw attribution payloads are returned. The UI explicitly avoids declaring a winner.
- Added a feature integration test for repeated goal events from one visitor, post-assignment timing, conversion uniqueness and insufficient sample labeling. Exact-head CI is pending.


## Growth funnel data integration

- Expanded platform Growth metrics using existing acquisition, lead pipeline and conversion ledger sources: aggregate public event counts and unique pseudonymous visitors, pricing-page views, lead stage/status counts, conversion-type counts, payment states and subscription lifecycle counts.
- No lead names, emails, phone numbers, company fields, lead notes, payment amounts, raw visitor keys or attribution payloads are exposed.
- Funnel steps are explicitly presented as independent counts. No end-to-end conversion percentage is claimed without a verified cross-stage attribution key.
- Added a feature test using a pseudonymous visitor and private lead record to verify aggregate outputs and absence of lead content in the response. Exact-head tests are pending.


## Growth funnel ordering/type hardening

- Added a deterministic event-name tie-breaker after event-count ordering in the public funnel aggregate.
- Corrected the Growth UI conversion icon to use the already imported Lucide icon, avoiding a frontend unresolved symbol.
- Aligned the funnel test with deterministic ordering for equal event counts.


## Structured feature adoption instrumentation

- Added \`feature_key\` as a first-class indexed column on platform telemetry rather than embedding it in a free-form properties object.
- The recorder enforces the feature-key allowlist and stores it separately; lifecycle properties such as personal/business Workspace type remain in the small JSON envelope.
- Corrected module analytics to count only \`module.viewed\` events and added a separate feature adoption aggregate for \`feature.used\`.
- Instrumented successful Personal/Business Workspace provisioning and Branch creation with structured feature keys. Failed operations never emit these success signals.
- Customer 360 recent activity exposes the safe feature key, not arbitrary event properties.
- Added a feature-ingestion test asserting the key is stored in the indexed field and not leaked into JSON properties. Customer 360 integration totals include the three real feature-use events.


## Feature event detail and result-state correction

- Recent activity queries now select the indexed \`feature_key\` field, order equal-timestamp events by descending event ID, and expose the key only as structured activity metadata.
- Customer 360 verifies the newest branch-create feature event deterministically.
- Product analytics now reports available data when feature-use events exist even if no module-view event has yet been collected.
- The privacy inventory now explicitly lists \`feature_key\` as a stored telemetry field.


## Exact-head CI failure analysis and test-fixture correction

- The latest completed run on \`09272a13eaa55efe345ec7345dd2792725be3b54\` completed the dependency audit successfully.
- SQLite: 1,382 tests executed, 1 failure, 13 skipped. MySQL 8.4: migrations and rollback/reapply passed; 1,380 tests passed, 1 failed, 1 skipped.
- Both suites failed at the same Customer 360 assertion because the test selected the historical \`growth\` plan. The current workspace catalog defines module entitlements for \`growth_3\`; the legacy plan correctly has no module entitlement. The test now provisions against \`growth_3\` and asserts that exact catalog code.
- This is a test-fixture correction; the production entitlement query is unchanged. Fresh exact-HEAD CI is required before marking either suite green.


## Explicit analytics consent and withdrawal — 2026-12-19

- Added \`users.intelligence_analytics_consent_at\` as a nullable timestamp; existing and new users default to no product-analytics consent.
- Added a user-facing Privacy & Data page and a Settings navigation entry. Opt-in is explicit; app-shell tracking does not run by default.
- Server ingestion independently checks consent while holding the user row lock. Consent withdrawal takes the same lock, clears consent and deletes only that account's telemetry rows in one transaction.
- Account deletion cascades to that user's telemetry rows. The scheduled 180-day retention purge was already present and remains responsible for expiry cleanup.
- Added feature coverage for default-off collection, opt-in, withdrawal, per-account deletion and post-withdrawal rejection. Existing ingestion/Customer 360 fixtures explicitly opt in.
- Migration: \`2026_12_19_000500_add_intelligence_analytics_consent_to_users_table.php\`.
- Exact-head CI is pending; do not mark this change as validated until all SQLite/MySQL and frontend checks pass.


## Health, needs and opportunity reporting — implementation milestone

- All Intelligence event queries now use a shared consent-aware query builder. Legacy or residual telemetry from accounts without current consent is excluded from summaries, profiles, product analytics and trends.
- Customer health uses a transparent 0–100 operational engagement index: recency of activity (30), feature-use signal (20), active subscription (25), active workspace (25). It is not a churn prediction or a personal assessment; only consenting users are scored.
- Needs discovery reports repeated module and feature usage across at least two consenting users. It explicitly distinguishes observed interest from a directly reported customer request.
- Growth opportunities compare each consenting-member Business Workspace profile with its plan's licensed module set, then highlight licensed/profile-compatible modules without a view event in the selected window. This is a usage gap, not an asserted sales opportunity.
- Personalization reports aggregate module and feature interests only. It does not automatically alter content, pricing or account experiences.
- Added an integration test proving historical events from a non-consenting account are excluded from health and personalization reports.
- Exact-head CI is pending for these methods.


## Structured user feedback — implementation milestone

- Added an optional in-app feedback form with a rating, fixed category, optional module and an allowlisted feature key. The form accepts no free text, contact details or payment information.
- Feedback is stored separately from behavioral telemetry because it is a direct user submission, not inferred tracking; it remains available even when product analytics consent is off.
- The admin-only Intelligence feedback section aggregates scores/categories/modules and displays only a limited set of structured submissions, without user names or identifiers.
- Explicit \`missing_feature\` selections feed the reported-needs panel; observed module/feature usage remains a separate signal.
- Added tests for direct submission without analytics consent, admin-only aggregate review and rejection of free-text/sensitive fields.
- Exact-head CI is pending for this source and UI.


## Shared-file isolation after Development drift review

- The latest \`development\` added storage-quota endpoints and a matching \`GrowthPlanCatalogController\`/migration/service set. The feature branch had temporarily copied only the Growth route declarations, not the complete storage-quota implementation; runtime route inventory correctly identified the two unresolved controller methods.
- Restored \`routes/growth.php\` and \`resources/js/pages/plans/index.tsx\` to the self-consistent feature versions. This keeps the Intelligence routes and feature cancellation-copy correction while leaving the Development-only storage-quota routes/UI/controller/migrations together on \`development\`.
- The merge-base comparison remains diverged (feature 28 ahead / 14 behind on the last comparison). Shared-file content was reviewed to ensure the separate Growth plan and Intelligence route additions can be combined without dropping either side. No merge or rebase was performed.
- Exact-head CI for the route inventory fix is pending.


## Health result contract correction

- The exact-head SQLite suite found one failing assertion in the new health integration scenario: the metrics service returned the per-user list as \`customers\`, while the controller/UI/test contract is \`health_customers\`.
- Renamed the response key to the agreed \`health_customers\` contract; the test remains unchanged. Clarified the UI measurement note that the ranking is capped at 100 accounts.
- The previous exact run completed 1,388 tests with 1 failure (this key mismatch) and 13 skipped. MySQL 8.4 had migrations successful and its full suite was still running when the SQLite failure was inspected. New exact-head CI is required to validate the correction.


## Needs summary threshold correction

- The next exact-head SQLite run exposed a summary mismatch: \`observed_modules\` displayed the raw module count even when the per-module list correctly required at least two distinct consenting users.
- The summary now counts only \`interestModules\`, matching the two-user threshold used by the list. The test remains strict and unchanged.
- Exact-head CI is pending; the prior SQLite run completed 1,388 tests with only this one needs-summary assertion failing.


## Merge candidate quality coverage — final follow-up

- Fixed the single Pint \`unary_op\` style issue reported on the prior exact-head CI.
- Extended the real Tenant/Business Workspace/Plan/Branch integration scenario to verify the Opportunity engine only reports profile-compatible, plan-licensed modules that lack a view in the selected window.
- The voluntary ProductFeedback feature test already verifies that an explicit \`missing_feature\` submission is surfaced as a reported need, independently from behavioral analytics consent.
- Validation for the new exact head is pending. Previous CI evidence on the immediately preceding code: SQLite full suite 1,388 passed / 13 skipped, receipt integrity 4 passed, workflow regressions 10 passed; MySQL 8.4 full suite 1,387 passed / 1 skipped, 11,794 assertions; SQLite/MySQL migration rollback/reapply passed; dependency audit passed. The previous static quality step failed only on the now-corrected Pint whitespace issue, so frontend lint/contracts/build were skipped and remain pending.


## Pint final test-file formatting correction

- The latest exact-head quality run found no application-style issue; Pint requested the PlatformIntelligenceEvent model import after Plan, a shared DB facade import for the direct query-builder test fixtures, and removal of extra blank lines between test methods and before the class closing brace.
- Applied only those formatting/import updates. Test behavior and assertions remain unchanged.
- Latest exact-head SQLite evidence before this style-only correction: 1,388 tests passed, 12,376 assertions, 13 skipped; purchase receipt integrity and workflow regression suites passed; SQLite migrations rolled back and reapplied; Route Inventory recorded 635 paths with zero unresolved targets; dependency audit passed.
- The MySQL 8.4 run for the same head had completed migrations and was running the full Laravel suite; its final exact result is checked separately. Latest frontend contract tests and production build had been skipped because Pint stopped the quality chain early.


## Frontend static quality warning correction

- The latest exact-head run passed PHP formatting; static quality then reported 0 errors and 3 TypeScript warnings in the Customer 360 page:
  - one unused Lucide \`Users\` import;
  - two redundant union constituents because \`'personal' | 'business' | string\` collapses to \`string\`.
- Removed the unused import and tightened the Workspace type to the actual two supported domain values. No runtime behavior changed.
- On the same prior head, SQLite PHPUnit, receipt integrity, workflow regression and migration rollback/reapply passed; dependency audit passed. MySQL 8.4 had migrations complete and the full suite in progress. Frontend OpenAPI, contract and production build had not run because static quality stopped the chain.


## Current handoff — 2026-12-18 (authoritative)

- Branch: \`feature/lenya-intelligence-platform\`
- Code HEAD: \`a3df502b661b01eafd2be7a2f395a80e5273291e\`
- Parent development snapshot: \`01e9e6c3c090559078574ef179ae4d97ea23cae8\`
- Main snapshot (unchanged): \`0339f608ea3055254128e7008210a1311838a14d\`
- Compare to current development: 36 commits ahead / 14 behind; merge base \`a14407a2d27e10a62b0741a39b0893875205ca70\`.
- Only three paths changed on both sides since the merge base: \`routes/growth.php\`, \`resources/js/pages/plans/index.tsx\`, and \`docs/DEVELOPMENT_CHECKPOINT.md\`. These were reviewed individually. The feature branch keeps the Intelligence routes; Development's new storage-quota rollout remains complete and self-contained on Development rather than copying its route declarations without the matching controller/migrations. The feature checkpoint incorporates the latest Development checkpoint content plus this mission's handoff.
- No merge, rebase or PR merge has been performed. Neither \`development\` nor \`main\` was changed.

### Latest formatter correction

- The pinned project formatter \`vp fmt\` was executed successfully on \`resources/js/pages/admin/intelligence/customer.tsx\` through a one-time branch-scoped GitHub Actions workflow.
- That temporary workflow removed itself in the same formatter commit; \`.github/workflows/_format-intelligence-once.yml\` is absent from the current tree.
- The resulting formatted page removes the unused icon import and retains the strict \`personal | business\` Workspace type.

### Previous completed CI evidence (before the formatter-only final commit)

- SQLite: 1,388 PHPUnit tests passed, 12,376 assertions, 13 skipped.
- SQLite purchase-receipt integrity: 4 passed.
- SQLite workflow regressions: 10 passed.
- SQLite migration rollback/reapply: passed.
- MySQL 8.4: 1,387 tests passed, 11,794 assertions, 1 skipped.
- MySQL 8.4 migration rollback/reapply: passed.
- Dependency audit: passed.
- Runtime Route Inventory: 635 registered routes, 0 unresolved controller/method targets.
- Static Quality on the immediately preceding code revision exposed only the Customer 360 file-format warning; this was corrected by the pinned formatter. OpenAPI lint, frontend contract tests and the production build must still be confirmed on the current exact code head.

### Exact-head validation to finish

- Trigger and complete the full SQLite and MySQL 8.4 suites on the post-formatter feature head.
- Confirm Pint, ESLint/TypeScript, OpenAPI validation, frontend contract tests and Vite production build all complete successfully.
- Re-run route inventory and dependency audit on the same resulting head.
- If any check fails, fix the source, update this checkpoint, and rerun against the new exact head.
- Do not merge or rebase. Final readiness means all exact-head checks pass and the three shared paths remain conflict-reviewed; branch integration still requires the user's explicit decision.


## Exact-head CI trigger note

- The formatter commit was followed by a documentation-only Checkpoint commit. The tests workflow path filter excludes documentation-only pushes, so that SHA did not receive a new test run.
- Added a comment-only workflow note to \`.github/workflows/tests.yml\` to trigger the full exact-head CI on this final formatter output. No workflow conditions, permissions, commands, secrets, or job behavior were changed.
- Current pre-trigger code head was \`a3df502b661b01eafd2be7a2f395a80e5273291e\`; latest docs checkpoint head was \`d60b5bef92a750ff2050152e98ac9ec7c027aa01\`. This commit advances only the workflow comment and Checkpoint.


## Exact-head Frontend contract repair — 2026-12-19

- Starting feature HEAD: `fd367db3ef9c393f6981c501c6515b2386520d67`.
- Exact-head GitHub Actions run `50444599460`: SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, and OpenAPI validation completed successfully. Frontend contract tests reported 472 passed / 6 failed, so Vite build was skipped.
- All six failures were isolated to stale brittle source-text expectations; the underlying implementation was reviewed before changing assertions:
  - announcement prop type legitimately spans multiple lines after formatting;
  - dashboard workspace sections use the shared IntersectionObserver reveal contract, with an explicit opacity-visible fallback, rather than a permanently forced-visible class;
  - both plan contracts need whitespace-tolerant comparisons for the existing explicit null-limit disclosure (the UI correctly says an unset quota is not unlimited);
  - private mission evidence responses use a correctly quoted inline filename;
  - route progress uses the implemented 2.6-second sweep timing.
- Updated only the six affected frontend contract files. The dashboard assertion now verifies both the reveal marker and the visible fallback; evidence-header assertions retain the quoted filename requirement; plan checks still verify both member and branch null-limit behavior. No tests were removed, skipped, or disabled, and no application behavior was changed in this repair.
- Exact-head rerun and Vite build are pending; no passing result is claimed for the repaired frontend suite.
- Branch safety: this work remains on `feature/lenya-intelligence-platform`. `development` remains at `01e9e6c3c090559078574ef179ae4d97ea23cae8`; `main` remains at `0339f608ea3055254128e7008210a1311838a14d`. No merge, rebase, or publication was performed.


## Audited aggregate CSV export — 2026-12-19

- Added `GET /admin/intelligence/{section}/export` with the same `auth`, `EnsureGrowthPlatformAdmin`, and `growth-admin` throttle middleware as Intelligence Center pages.
- Exports use the same validated date window and the same metric service as the visible section. Date windows remain capped at 366 days.
- Export is restricted to aggregate summary fields and explicit allowlisted aggregate collections (daily trends, module/feature totals, event/status counts, funnel totals, and aggregated feedback/needs). Customer records, personal identifiers, individual workspace details, recent activity, experiment assignments, consent records, and private Flame content are excluded. Customer 360 and privacy pages cannot be exported.
- CSV is UTF-8 with BOM, spreadsheet-formula prefix neutralization, `Cache-Control: private, no-store`, and `X-Content-Type-Options: nosniff`. Export requests write `intelligence.report.exported` into the existing Growth audit log with section, date range and aggregate-only flag.
- Added a dashboard control that exports the current section and selected date range. It is intentionally hidden on Customer 360 search and privacy sections.
- Added Feature coverage for the platform-admin boundary, CSV shape, audit record, and explicit customer/privacy export denial. Exact-head test run is pending.

- CSV hardening review: the export cell sanitizer neutralizes `=`, `+`, `-`, and `@` formula prefixes after optional whitespace; the test asserts the actual date label emitted by the report. Exported fields remain allowlisted and aggregate-only.


## Consent-gated product lifecycle event coverage — 2026-12-19

- Expanded the internal event recorder allowlist for workflow lifecycle, plan comparison, checkout start, subscription activation/upgrade/cancellation, Flame action completion, and structured support-request events.
- Added strict per-event metadata requirements and format constraints: workflow key/outcome, plan code/billing interval, Flame tool key, and fixed support category. Free-form message, customer data, payment details, tool arguments, action results and provider payloads remain rejected.
- The browser event endpoint still accepts only `module.viewed` and `feature.used`; browser clients cannot forge server-owned checkout, subscription, workflow or Flame lifecycle events.
- Instrumented plan comparison page view, Vandar/Stripe/direct-debit checkout start (plan code and optional billing interval only), explicit support feedback category, Flame write-action completion (tool key only), default personal subscription activation, and provider-confirmed active/cancelled/upgrade transitions.
- Provider subscription telemetry is deferred until the enclosing transaction commits and resolves an active tenant owner; this avoids recording rolled-back transitions or reversing the user-before-event lock order used by consent withdrawal.
- Telemetry is written only through the existing consent-checking recorder. Operational subscription and AI action audit records remain the source of truth when consent is absent.
- Added a feature test for the internal event schema and a regression ensuring clients cannot submit server-owned checkout events. Exact-head test / static / MySQL validation remains pending.


## CI formatting repair — 2026-12-19

- GitHub Actions run `50449210324` on commit `5669a775e4b312baa5b5f0a9093e9f90cef1f820`: full SQLite PHPUnit, purchase receipt integrity, workflow regression, and migration rollback/reapply all completed successfully. Frontend contract, build, OpenAPI and loyalty stages were skipped because the static-quality step stopped the pipeline.
- The only failing step was Laravel Pint changed-file formatting, reporting extra blank lines in `PlatformIntelligenceController.php` and `PlatformIntelligenceAccessTest.php`. No PHP tests failed.
- Removed only the extra blank lines; application behavior and assertions remain unchanged.
- Commit `056b34fc3f2b9fa6e694d6beea037fcf69c025bb` has a fresh CI run `50449758239` pending/in progress at checkpoint time; results are not inferred.


## Lifecycle telemetry import correction — 2026-12-19

- CI run `50449758239` reached the full SQLite PHPUnit suite and failed at 4% because `ProvisionPersonalTenant.php` contained a duplicate import of the existing `RecordPlatformIntelligenceEvent` service. This was the direct fatal error; it was not a test assertion or infrastructure failure.
- Removed the duplicate import only. The previous run `50449210324` had already shown full SQLite tests, receipt integrity, workflow regression and migration cycle passing before its separate Pint spacing failure.
- The next exact-head run must verify the combined lifecycle changes, formatting, frontend suite/build, OpenAPI, loyalty and MySQL. No success is presumed before those steps complete.


## Consent-aware browser event collection — 2026-12-19

- Connected the authenticated Inertia application shell to the existing `/intelligence/events` endpoint through a dedicated client module. It observes coarse module navigation and explicitly annotated feature interactions only; there is no generic DOM text or URL collection.
- The client checks the already-shared `intelligenceAnalyticsEnabled` flag and authenticated user before posting. The server independently re-checks stored consent, derives user / tenant / workspace identity, and HMACs the session identifier; browser input cannot assign IDs or timestamps.
- Payloads contain only a random event UUID, event name, coarse module key and optional allowlisted feature key. No page path, query string, referrer, free-form text, raw session ID, device fingerprint or customer payload is sent.
- Added `flame` to the browser module allowlist; admin Intelligence Center components are excluded from customer navigation telemetry.
- Customer 360’s expected tracked-event total now includes the consented personal-subscription activation event.
- Provider-confirmed activation/upgrade callbacks now skip malformed or missing plan codes rather than throwing from an after-commit telemetry callback.
- Browser event contract tests and exact-head CI are pending.


## Customer 360 recent activity assertion — 2026-12-19

- Exact-head test run `50450261780` executed all 1,390 PHPUnit tests / 12,392 assertions and reported one failure: Customer 360 `recent_activity` had six records after the newly added consented personal-subscription activation event, while the test still expected five. The tracked-event summary expectation was already correctly updated to six.
- Updated only the recent-activity collection size expectation from five to six; retained the check that the latest business-branch feature-use event is shown first. No test or assertion was removed.
- Exact-head rerun after this fix is pending. Security audit `50450261825` completed successfully; MySQL operations run `50450261795` was still in progress at the last check. Do not treat either the uncompleted MySQL run or any skipped test stage as passed.


## Style preflight — 2026-12-19

- Before the next CI run reached Pint, a local source review found one extra blank line before the new lifecycle recorder test and three double-blank gaps in the Intelligence stylesheet around the existing profile, experiment and newly-added CSV export sections. Normalized spacing only; no declarations, tests or runtime behavior changed.


## CSS formatter correction — 2026-12-19

- Exact-head run `50450633924` passed the full SQLite PHPUnit suite, receipt integrity, workflow regression and migration rollback/reapply; static quality failed only because Oxfmt marked `resources/css/lenya-intelligence.css` as unformatted. Security audit `50450633927` passed. MySQL 8.4 run `50450633930` had completed database migrations and was still executing the full Laravel suite; no MySQL pass is claimed.
- Reformatted the complete Intelligence stylesheet to the repository's four-space, one-declaration-per-line Oxfmt style while preserving the number and nesting of CSS blocks. Runtime CSS behavior was not intentionally changed. Frontend contract, build and OpenAPI remain unrun until static quality passes.


## Workflow lifecycle instrumentation and telemetry resilience — 2026-12-19

- Added actual `workflow.started`, `workflow.completed`, and `workflow.failed` emission to the approved Flame write-action lifecycle. Workflow keys are deterministic `flame.{tool_key}` values; only the structured key and success/failure outcome are recorded. Action arguments, result payloads, prompts, and exception messages are never copied into analytics.
- Successful workflow start/completion events and Flame completion are written only after the business transaction commits, and preserve the execution start/completion timestamps. Failed executions are recorded after the action failure state is committed, with start/failure signals only.
- Analytics persistence now fails closed: a telemetry database/transaction exception returns `false` and logs only the event name and exception class. Event/property validation still rejects unsupported input before persistence; product operations are not failed because an analytics insert is unavailable.
- Added success/idempotency integration assertions for exactly one workflow start, workflow completion, and Flame completion event; added an isolation test proving exception messages are not logged.
- Exact-head PHPUnit, Oxfmt/Pint, frontend, build, OpenAPI, MySQL and security validation are pending for this change. Do not treat skipped tests as passed.


## Workflow event transaction isolation — 2026-12-19

- Latest feature HEAD before this fix: `e369e176c8438c90501435e71ecb192b6ddf1bec`. Exact-head tests run `50452598169` and MySQL run `50452598097` both terminated the PHP worker with `Premature end of PHP process` on `ActionLifecycleTest::test_write_tool_requires_explicit_approval_and_executes_idempotently`; the same failure reproduced on SQLite and MySQL 8.4.
- Removed the nested `DB::afterCommit` telemetry callback from the Flame action transaction. Success telemetry is now written after `DB::transaction()` returns, with explicit arguments (no variadic named-argument unpacking). Failure telemetry already runs after the action failure-state transaction and now uses the same explicit argument form.
- Workflow start/completion timestamps are captured outside the transaction closure. Product execution remains committed before analytics writes; the consent-aware recorder remains fail-closed and logs only event name / exception class.
- Kept idempotency assertions for one workflow start, one success, and one Flame completion, and asserted analytics does not contain action arguments or result payloads.
- Exact-head CI is pending; do not merge until SQLite, MySQL 8.4, static quality, frontend/build, OpenAPI, browser and security jobs pass on the reconciled branch.


## Final Pint correction after workflow lifecycle isolation — 2026-12-19

- Exact-head run `50478546184` completed 1,391 SQLite PHPUnit tests, receipt-integrity tests, workflow regression tests, and SQLite migration rollback/reapply successfully. Static quality stopped only on one Laravel Pint issue in `ActionLifecycleService.php`: alphabetical import order and one extra blank line. The issue did not indicate a PHP parse error or failed assertion.
- Exact-head MySQL 8.4 workflow `50478546166` completed successfully, including migrations, the full Laravel suite and rollback/reapply. Exact-head security audit `50478546178` also succeeded.
- Corrected only the import order and extra blank line. OpenAPI, frontend contracts, Vite build and browser QA were skipped because the static-quality gate stopped first; they remain pending on the next exact-head run.


## Reconciled with latest Development — 2026-12-19

- Reconciliation uses the latest observed `development` head `7f0957b78b21335c655650c6dc1f6d5098724677` as first parent and feature head `1c7604dbf496cd35f54fdd3d6995abe4a2e43aef` as second parent. Common ancestor: `a14407a2d27e10a62b0741a39b0893875205ca70`.
- Preserved Development's later changes: Monica UserActivityCalendar and timezone sharing; dashboard reveal/IntersectionObserver behavior; tenant storage quota migration/service and plan UI; Growth admin storage controls; related backend/frontend/browser tests.
- Combined Intelligence additions into shared files: consent flag in Inertia props, plan comparison event, telemetry and Intelligence Center/export routes, and stricter shared Frontend contracts. Customer data exports and private Flame content remain excluded.
- Latest pre-merge CI on source code head `1c7604dbf496cd35f54fdd3d6995abe4a2e43aef`: SQLite 1,391 tests, receipt checks, workflow regression and migration cycle passed; MySQL 8.4 operations and security audit passed. Pint spacing/import correction was committed afterward; exact combined-tree OpenAPI/frontend/build/browser CI remains pending.
- Keep source branch for audit. Do not rewrite history, force push, or touch `main`.


## Latest Development dashboard profile preserved — 2026-12-19

- Reconciled again against Development `8c0b982a2d3e7f80706a70d47ba61d344783d48b` after four additional Development commits landed for the personal dashboard/profile redesign.
- Preserved the latest DashboardController, profile styling, expanded dashboard page, Dashboard feature test and personal-profile Frontend contract, as well as UserActivity migration/timezone/routes.
- Explicitly retained latest Development `routes/web.php`; the previous feature branch had an older dashboard route form that would have bypassed DashboardController. The latest Development UserActivity migration is also retained.
- The new merge candidate has Development `8c0b982a2d3e7f80706a70d47ba61d344783d48b` as first parent and feature `8b2e538fa8e062e7f69fefa09f2764d95f49fe01` as second parent. Exact candidate CI is required before Development is advanced.


## Final merge preparation — 2026-12-19

- Explicit owner authorization received to finish this feature and merge it into `development`; `main` remains excluded from all operations.
- Reconciliation base: `development` at `8c0b982a2d3e7f80706a70d47ba61d344783d48b`; the feature candidate already contains the Development reconciliation merge and preserves the personal dashboard, UserActivityCalendar, tenant storage quota and related tests. At the final pre-cleanup comparison, remote Development was `8eb3cfef1866c2359fdcf68231f7536e0c01b153` (two docs-only commits beyond the common base); feature HEAD was `b3fa1cc9c38ceca7c5b0063a36bcac99f670c14e`.
- The full SQLite PHPUnit suite, receipt/workflow regressions and SQLite migration rollback/reapply passed on candidate `2921509d8476c75fb30d23b87e42e81b94b4deb7`; MySQL 8.4 operations run `50480713984` and security audit `50480713981` also succeeded. The tests workflow stopped only at Pint's changed-file formatting check for the shared Development migration, routes and Dashboard feature test; those formatting-only changes were applied by the pinned formatter.
- Temporary Pint workflow run `50481294018` completed successfully and generated formatting commits `c47e55aec21b794e96c01c7b78d33d1c138707ff` and `b3fa1cc9c38ceca7c5b0063a36bcac99f670c14e`. Its one-off workflow had `contents: write` permission and is removed from the feature branch after use; it must not be retained as a permanent workflow.
- A fresh pull-request validation on the cleaned feature head is required before merge. Do not treat the earlier Pint-failed workflow as an exact-head pass. Final CI results and the merge commit must be recorded here and in `docs/DEVELOPMENT_CHECKPOINT.md`.
- Main verified before final preparation at `0339f608ea3055254128e7008210a1311838a14d`; no operation has been made on it.


## Merge and post-merge completion — 2026-12-19

- Mission branch `feature/lenya-intelligence-platform` was merged into `development` through PR #170: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/170
- Merge commit: `ee328bb1d67bb0df7780e4038e057f1760cfd883`. PR state: closed/merged. Feature source branch remains available at `e8a29d4a9daab93aae2d4f60d5912886fd0c727a`.
- `development` at merge: `ee328bb1d67bb0df7780e4038e057f1760cfd883`. `main` remained unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- Exact source-head validation:
  - Tests workflow `50488565417`: success; SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI, frontend contracts, Vite build and loyalty regression all passed.
  - Assistant3 Memory-RAG workflow `50488563410`: success; private/workspace isolation, knowledge ingestion/retrieval/citations/expiry, navigation registry, pruning, PHP syntax/Pint and migration rollback/reapply passed.
- Exact merge-commit validation on `development`:
  - Tests workflow `50489074516`: success; SQLite suite and regression tests, static checks, OpenAPI, frontend contracts, Vite production build, loyalty regression, Assistant4 browser/axe, Persian Piper/Whisper round trip and Qwen3.5 Persian inference/tool calls passed.
  - MySQL 8.4 workflow `50489074564`: success; migrations, complete Laravel suite and rollback/reapply passed.
  - Security audit `50489074624`: success.
  - Workspace/pricing browser QA `50489074621`: success.
  - Settings RTL/responsive/accessibility browser QA `50489074678`: success.
  - AI browser/approval lifecycle `50489074605`: success.
  - AI document intelligence `50489074672`: success.
  - Development Oxfmt runs `50489074524` and `50489074663`: success.
  - Growth validation `50489074604`: success.
- One-time helper workflows for Oxfmt and Pint were deleted before merge; no helper workflow remains in the merged tree.
- The latest Development dashboard, activity calendar, quotas, routes and associated tests were preserved. Intelligence telemetry remains consent-aware, scoped and structured; exports remain aggregate-only and audited.
- Mission status: completed and merged. No additional feature-branch work is pending. Keep `main` untouched.

