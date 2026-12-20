# Flame AI — Full Application Intelligence Checkpoint

**Updated:** 2026-12-17  
**Repository:** \`moeinmehrabanstarboy/lenya-ci-public\`  
**Work branch:** \`feature/flame-full-application-intelligence\`  
**Base SHA:** \`0339f608ea3055254128e7008210a1311838a14d\`  
**Branch HEAD before this checkpoint refresh:** \`7de918a86de736cef0cc0fc52903c48b40081f72\`  
**Last application-code HEAD:** \`8970a7f8dc920d6b972ca83238b4c3d568aa3362\`  
**PR / merge:** Draft PR #166 is open against development; no merge performed.

## Mission

Extend the existing Lenya AI assistant so it can safely understand, navigate and operate across the application through the real application services, existing permission model and approved-action lifecycle. This is not a second AI engine and is not an unrestricted SQL, shell, URL or route executor.

**Visual invariant:** do not change the Flame glyph, canvas rendering, eyes, orbit, halo, colors, motion, microphone appearance or launcher/panel styling as part of this mission. No Flame visual source file was changed in this workstream.

## Verified baseline

- \`development\` and \`main\` were both at \`0339f608ea3055254128e7008210a1311838a14d\` before this feature branch was created.
- The work branch was created from that exact commit.
- Existing Core ChatGateway, local model runtime, extension registry, RAG, memory, Form Registry, Tool Registry and ActionLifecycleService are reused.
- Workspace write operations still require the existing Preview → explicit Approval → snapshot validation → authorized Execute flow. Existing backend risk policy remains fail-closed for High/Critical or unknown risk.
- No changes were made to \`main\` or \`development\`; no PR was opened or merged.

## Delivered on this branch

### Permission-filtered application navigation

- Expanded the registered Workspace destination catalog across finance, branches, reporting, payroll, tax, inventory, store, operations, manufacturing, projects, Hospitality, Restaurant, Gaming, API tokens, webhooks, data exchange and SMS.
- Added specific branch-scoped destinations for Hospitality reservations/folio/housekeeping/rooms/rates/check-in; Restaurant menu/floor/billing/orders/kitchen/reservations; and Gaming sessions/stations/tariffs/reservations/waitlist.
- Branch identifiers are resolved from the user's accessible branch through the existing vertical service. The real page/service authorization remains authoritative after navigation.
- Navigation remains a strict server allowlist. It does not accept a model-supplied URL or route name.
- Added private-account navigation targets. These are short-lived relative signed links; only after the user follows a link does the authenticated controller validate ownership and use the existing audited Tenant switch service. Arbitrary destination keys are rejected.
- The navigation API now returns both available Workspace and owner-only personal-account targets. The AI chat loads that catalog even when a private conversation has no active Workspace.

### Read-only operational intelligence

- Added \`hospitality.overview.read\`, \`restaurant.overview.read\` and \`gaming.overview.read\`.
- Each tool is exposed only for the selected Workspace profile and a user with an accessible active branch.
- Tools reuse the existing vertical \`pageData()\` services and repeat the service-level branch authorization.
- Returned summaries are bounded and omit guest/player names and contact details, stay/order notes, payment details, ledger identifiers and individual financial amounts.

### Private personal-finance intelligence

- Added \`personal.finance.summary.read\`, available only in the authenticated user's private conversation.
- It verifies the current actor owns their personal Tenant and personal Workspace; rejects business Workspace context and other users.
- It temporarily applies the user's own personal Tenant to the request-scoped context, delegates to existing financial report services, and restores the previous Tenant in a \`finally\` block.
- It keeps currencies separate, limits the report range to 366 days, and returns bounded summary/category/monthly data without writing any records.

### Regression coverage and CI

- Added feature tests for vertical profile boundaries, privacy-safe summaries, branch membership, personal-finance ownership/isolation, tenant-context restoration, signed personal-account navigation and rejected arbitrary destinations.
- Added a frontend contract that checks private navigation targets load without an active Workspace.
- Enabled the dedicated real AI browser/API/action lifecycle workflow for this exact feature branch.
- No Flame appearance code was touched.

## Changed files

- \`app/Ai/Actions/ActionsServiceProvider.php\`
- \`app/Ai/Actions/Providers/PersonalFinanceReadToolProvider.php\` (new)
- \`app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php\` (new)
- \`app/Ai/Core/Orchestration/PromptComposer.php\`
- \`app/Ai/Knowledge/NavigationTargetRegistry.php\`
- \`app/Ai/Knowledge/NavigationToolProvider.php\`
- \`app/Http/Controllers/Ai/Knowledge/NavigationController.php\`
- \`app/Http/Controllers/Tenancy/OpenPersonalAccountPageController.php\` (new)
- \`routes/web.php\`
- \`resources/js/components/ai/assistant-chat.tsx\`
- \`tests/Feature/Ai/Actions/PersonalFinanceReadToolTest.php\` (new)
- \`tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php\` (new)
- \`tests/Feature/Ai/NavigationTargetRegistryTest.php\`
- \`tests/Feature/Ai/OpenPersonalAccountPageNavigationTest.php\` (new)
- \`tests/Frontend/AI/flame-assistant-contract.test.mjs\`
- \`.github/workflows/ai-browser-validation.yml\`
- this checkpoint and the root development checkpoint

## Exact validation state

Latest application-code candidate: \`5d9da1e6fb9c51651d842ed60c1383c06fdd938c\`.

- Security Audit run \`50125627484\`: **success** on that exact application-code SHA.
- Full SQLite test workflow \`50125627599\`: **in progress** when checked; the full PHPUnit suite was running. No pass/fail conclusion recorded yet.
- MySQL 8.4 run \`50125627616\`: **in progress** when checked; the complete Laravel suite was running after migrations. No pass/fail conclusion recorded yet.
- Dedicated browser/API/action workflow \`50126117027\`: **in progress** on workflow-trigger commit \`82ab5ae15ad0a4a207ea80f2baf9c49214e365c3\`; isolated migrations/setup were running. No pass/fail conclusion recorded yet.
- Live Qwen, Persian voice and staging-load jobs in the general tests workflow were skipped by their workflow conditions; they are not reported as passed.
- Owner-side Windows/WAMP visual and microphone acceptance has not been run from this environment.

Only Security Audit is currently verified green. Do not mark the branch fully validated until SQLite, MySQL and the dedicated browser/API/action workflow complete on their relevant latest candidate commits.

## Remaining work

1. Poll the exact runs above and repair any concrete failure without weakening assertions.
2. Run/confirm the dedicated browser test for signed private navigation, private finance isolation and existing Action/Form approval lifecycle. Add a focused browser assertion for the personal navigation redirect if the current browser suite does not traverse it.
3. Extend the read-only catalog with additional bounded vertical data where it materially helps user tasks (for example reservation/stay/housekeeping detail, Restaurant orders/menu, Gaming active sessions/stations). Reuse service authorization and return minimum necessary DTO fields; omit PII and finance detail unless an explicit finance permission is established.
4. Inventory remaining application modules and map them to existing read services, forms, and approval-required write operations. Do not create duplicate domain logic or invent a general-purpose executor.
5. Update this checkpoint with actual final CI results and the exact HEAD after each stable implementation tranche.

## Governance

- All implementation and checkpoint updates remain on \`feature/flame-full-application-intelligence\`.
- \`development\` and \`main\` remain unchanged at \`0339f608ea3055254128e7008210a1311838a14d\` as last verified.
- No PR opened, no merge, rebase, force-push, reset, branch deletion or history rewrite.
- No credentials or secrets added.
- No Flame visual change.

## Progress update — navigation/action catalogs and registry integration (2026-12-17)

- Latest code baseline for this tranche: `c1122b266fc4eefea6650462b80640b24c24c5e6`. The application code is unchanged by the catalog/test-only tranche; no Flame visual files were touched.
- Added `docs/flame/ROUTE_CATALOG.md`: 69 registered navigation targets (58 Workspace and 11 personal-account targets), with exact route names, permissions, profile/branch gates, route parameters, signed private navigation behavior and explicit coverage gaps. This is a catalog of registered AI destinations, not yet a full runtime route export.
- Added `docs/flame/ACTION_CATALOG.md`: 18 definitions from `ActionsToolProvider` (15 read, 3 write), plus three vertical read tools, one private personal-finance read tool, one temporary form-draft tool and one navigation tool; 24 distinct source-level tool keys in total.
- Confirmed that the only executable write operations currently registered are `projects.project.create`, `workspace.branch.create` and `workspace.branch.update`. Each is medium risk and uses the existing preview → explicit approval → snapshot verification → execute lifecycle. The other forms create temporary drafts only.
- Documented the current orchestration boundary: read-only tool calls are sequential and bounded (default 3 per turn, capped at 5); multiple simultaneous tool calls in a model response are rejected; there is not yet a durable multi-step write plan with dependencies, step approvals and compensation.
- Added `tests/Feature/Ai/Extensions/ToolProviderIntegrationTest.php` to exercise the full `AiExtensionRegistry` path for private personal-finance and a hotel Workspace, checking scope isolation and actual read previews. The test is committed but no local test command was available in this GitHub-only execution; rely on the exact-head CI result below.

### Current branch and CI snapshot

- Branch: `feature/flame-full-application-intelligence`.
- Latest commit before this checkpoint refresh: `e677d97004e1c3e0c765a146b71f20d3ffd3fb56`.
- Base: `development` at `0339f608ea3055254128e7008210a1311838a14d`; compare reports 35 commits ahead and 0 behind.
- `main` was rechecked against the same base and is identical at `0339f608ea3055254128e7008210a1311838a14d`; `development` is also still the branch base. No updates were made to either branch.
- Security Audit run `50126231281`: **success** on current candidate `e677d97004e1c3e0c765a146b71f20d3ffd3fb56`.
- Tests run `50126231624`: **in progress**; full SQLite PHPUnit was running. Frontend/build and later steps had not completed at the last poll.
- MySQL 8.4 run `50126231256`: **in progress**; migrations succeeded and the complete Laravel suite was running.
- Dedicated real AI browser/API/action run `50126117027`: **in progress**; setup, migrations, Vite and Laravel servers succeeded, Assistant 4 browser/accessibility tests were running. Browser/API/action lifecycle steps had not completed at the last poll.
- Live Qwen and Persian voice jobs are skipped by the general workflow conditions and are not counted as passed. Owner-side Windows/WAMP visual/microphone acceptance remains pending.

### Next actions

1. Poll runs `50126231624`, `50126231256` and `50126117027` to final completion. Inspect exact failing job logs and repair only evidenced failures; rerun final-head validation.
2. Expand read-only detail only where an existing domain service and permission can produce a bounded DTO (reservations/stays/housekeeping, restaurant orders/menu, gaming active sessions/stations). Keep PII and individual financial details excluded unless explicit domain permission is established.
3. Inventory the remaining modules/pages against their real controllers, domain services, form requests, policies and permissions. Add write tools only where a deterministic service, validation, tenant/branch authorization, idempotency, audit and explicit approval are all proven.
4. Add multi-step write orchestration only after per-step approval, dependency, retry, failure and compensation semantics are designed and tested. Do not claim the current sequential read loop is a full business workflow engine.
5. Keep the Flame visual invariant; continue on this feature branch only. No PR, merge, rebase, force-push, reset or branch deletion.

**Status:** partial implementation. Navigation and selected read/write tools are real and scoped; full application coverage, remaining actions, final CI and WAMP acceptance are not complete.

## Resume update — bounded vertical detail reads and local preview preparation (2026-12-17)

### Authoritative branch state
- Work branch: feature/flame-full-application-intelligence.
- Current branch HEAD after the documentation-only handoff: c2e9252c75e4997da98004f28930aea787bc3b26.
- Latest application/test candidate: 8ea8d4f581a578fb5769ccf0f2e0b893050f4278. The later commit adds only the local testing handoff document; no application code changed after the candidate.
- Base: development at 0339f608ea3055254128e7008210a1311838a14d; comparison reports 51 commits ahead, 0 behind.
- main and development were not written by this workstream. No PR, merge, rebase, force-push, reset or branch deletion was performed.

### New implementation tranche
- Added vertical.records.read for bounded record-level reads in the active Hotel, Restaurant and Gaming Center profiles.
- It accepts only the exact active module/section combination, validates branch name and disambiguation, bounds returned records to 1–50, and reuses the existing profile and branch authorization services.
- DTO mapping omits guest/player identity, contact details, private notes, internal record IDs and individual financial amounts. It reports when the underlying source sample may be truncated.
- Extended the AI system prompt so list/detail requests select the exact registered module/section, use bounded limits, resolve branches by visible names rather than asking users for internal IDs, disclose truncation and preserve privacy and approval boundaries.
- Added feature coverage for valid detail reads across all three verticals, cross-profile section rejection, output bounds/privacy and branch authorization.
- Added tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php to guard the new prompt guidance and existing approval/privacy instructions.
- No Flame visual, animation, color, microphone, launcher or panel file was changed.

### CI for application/test candidate 8ea8d4f581a578fb5769ccf0f2e0b893050f4278
- Security audit run 50127283714: success.
- Tests run 50127283721: in progress at last poll; full SQLite PHPUnit suite was running. Frontend contracts and build had not completed.
- MySQL 8.4 run 50127283812: in progress at last poll; complete Laravel suite was running after container initialization.
- The general tests workflow skips Live Qwen, Persian voice, staging load and Assistant4 browser jobs under its current branch conditions; skipped jobs are not passed.
- A dedicated real AI browser/API/action run has not yet been confirmed for this exact application candidate.
- Owner-side Windows/WAMP browser acceptance has not been run.

### Local test handoff
- Added docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-LOCAL-TESTING.md.
- It uses a separate C:\wamp64\www\lenya-flame-ai-preview Git worktree so the owner's existing C:\wamp64\www\lenya development checkout and local database remain untouched.
- It includes isolated database setup, focused backend/frontend commands, local server startup and acceptance checks.
- Do not use the older feature/flame-ai-assistant preview instructions in the historical handoff file for this mission.

### Remaining work
1. Poll runs 50127283721 and 50127283812 to completion; inspect exact failing job logs and fix only evidenced failures.
2. If a failure requires a code fix, make it on this feature branch and rerun exact-head validation. Do not update the checkpoint with a green result until it is actually green.
3. Confirm dedicated browser/API/action coverage for private navigation, private-finance isolation, vertical read tool calls and the existing action/form approval lifecycle.
4. Continue inventorying modules against existing domain services, policies, form requests and permissions. Add write tools only when deterministic service execution, tenant/branch authorization, idempotency, audit, explicit approval and failure semantics are proven.
5. The current write catalog remains limited to three executable writes. There is no durable multi-step workflow planner, dependency graph, compensation engine or full application write coverage. Do not describe the current implementation as unrestricted full-app control.
6. After CI is green, use the separate WAMP worktree handoff for owner-side testing. Keep development and main untouched until explicit authorization.

**Current status:** testable feature candidate prepared; security audit green; SQLite and MySQL validation still running; dedicated AI browser and owner-side WAMP acceptance outstanding.


## Resume update — CI failure repair and draft PR validation (2026-12-17)

### Latest branch state
- Feature branch HEAD: 820cd07ee68cbf2fcc7c18159fd3393fc4a64468.
- Base branch development: 0339f608ea3055254128e7008210a1311838a14d; comparison is 58 commits ahead, 0 behind.
- Draft PR #166 targets development: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/166.
- PR is deliberately Draft, open and unmerged. It exists to run PR-triggered validation and collect review feedback. No changes were made to development or main.

### Diagnosed failures from previous exact candidate
- SQLite quality run 50127283721 failed in full PHPUnit:
  1. PromptComposerVerticalGuidanceTest used bare PHPUnit TestCase even though PromptComposer reads Laravel config. Corrected to extend Tests\TestCase, which boots the Laravel application.
  2. OpenPersonalAccountPageNavigationTest expected a tenant-switch audit event while the request began with no tenant session; SetCurrentTenant middleware automatically selected the user's first tenant, so the switch service correctly observed no change and emitted no event. Updated the fixture to begin in a separate business tenant the owner belongs to, then verify the signed link switches to the personal tenant and records the audit event.
- The MySQL 8.4 run 50127283812 was cancelled during the full suite; migration rollback/reapply was still running. It is not a pass and does not validate the fixed test candidate.

### PR-triggered CI for HEAD 820cd07ee68cbf2fcc7c18159fd3393fc4a64468
- PR run set is now active. Latest observed runs:
  - AI browser validation 50128184587: in progress (real Laravel AI browser and approval lifecycle).
  - AI live validation 50128184726: in progress (live Qwen inference and structured tool calls).
  - Security audit 50128184996: in progress.
  - AI Core validation 50128184793: SQLite regression in progress; static/frontend job queued.
  - Assistant 2 validation 50128184712: MySQL/payment jobs in progress; quality/security queued.
  - Non-Moadian review 50128184929: SQLite feature suites in progress.
  - Persian voice validation 50128184646: in progress.
  - Operations MySQL 50128185212, Juliet validation 50128185198, Faki validation 50128185089, Assistant 3 memory/RAG 50128184630, Assistant 4 validation 50128185033: queued or partially in progress.
- No final green result has been observed for these PR runs yet. Poll to completion and inspect every failure before considering readiness.

### Remaining release gates
1. Confirm the repaired tests pass in fresh SQLite and MySQL CI runs on the current HEAD.
2. Confirm AI browser/API approval lifecycle, live tool calls, privacy/scope isolation, voice persistence and frontend contracts/build.
3. Review any skipped job and distinguish it from a passing job.
4. Re-run security audit on current HEAD.
5. Keep PR #166 Draft until all checks are green and review findings are resolved.
6. Only after explicit user authorization may the PR be merged into development. main remains untouched.
7. After an authorized merge, bring development to the owner's Windows/WAMP machine using a separate worktree and isolated database as documented in FULL-APPLICATION-INTELLIGENCE-LOCAL-TESTING.md; never overwrite the existing local checkout or its database.

**Current status:** two test-fixture defects fixed; draft PR opened to trigger comprehensive validation; CI is running; not yet merge-ready.


## Resume update — latest validation snapshot (2026-12-17)

### Latest branch and PR
- Latest feature branch HEAD: 7ecce58e42f4eab44cbafe7828c4a49672349f6c.
- The latest two commits after the application/test candidate are documentation-only: this checkpoint refresh and the revised post-merge local-testing guide. No application source or test files changed after code candidate 820cd07ee68cbf2fcc7c18159fd3393fc4a64468.
- Draft PR #166 remains open and unmerged, targeting development at base 0339f608ea3055254128e7008210a1311838a14d. Comparison is 60 commits ahead, 0 behind.
- No changes to development or main; no merge performed.

### Verified PR checks on application/test candidate 820cd07ee68cbf2fcc7c18159fd3393fc4a64468
- AI Core SQLite regression tests (run 50128184793, job 154568022146): **success**. Both feature and unit test steps completed successfully.
- Security dependency audit (run 50128184996, job 154568022311): **success**.
- Live Persian Piper/Faster-Whisper round trip and WebSocket replay-protection checks (run 50128184646, job 154568020862): **success**.
- Real Laravel AI browser and approval lifecycle (run 50128184587): still in progress at last poll; Assistant 4 browser/accessibility passed, Laravel server started, browser-to-Laravel AI API validation was running; action/form approval lifecycle still pending.
- Live Qwen3 Persian inference and structured tool calls (run 50128184726): still in progress at last poll. Ollama started and the exact Qwen model was pulled/verified; inference/function-call tests were running.
- AI Core static/frontend, Non-Moadian SQLite, Assistant 2 quality/MySQL/payment and other parallel jobs were cancelled or skipped during overlapping PR workflow activity. These are not passes.
- Assistant 2 MySQL rollback job logged a missing migrations table after the preceding migration step was cancelled; the job was cancelled and this does not establish a product migration defect. A clean uninterrupted MySQL 8.4 run is still required.
- The earlier full SQLite quality run on pre-fix candidate 8ea8d4f failed for the two test defects documented above. Both tests were corrected before candidate 820cd07, and AI Core SQLite regression tests now pass; the complete 1,251-test suite still needs a clean run.

### Local test guide
- Updated FULL-APPLICATION-INTELLIGENCE-LOCAL-TESTING.md to test the exact merged origin/development commit only after the user authorizes the merge.
- The guide uses an isolated detached Git worktree and a separate local database; it explicitly preserves the existing C:\wamp64\www\lenya checkout, its .env and database.
- Do not use the feature branch as a substitute for testing the merged development branch after merge.

### Remaining release gates
1. Poll browser/API/action lifecycle and live Qwen runs to completion; inspect failures.
2. Obtain clean uninterrupted full SQLite and MySQL 8.4 suites, including migrations rollback/reapply, plus static checks, frontend contracts and production build.
3. Review all cancelled/skipped checks; rerun where required. No cancelled or skipped job counts as passed.
4. The action catalog remains partial: 24 source-level tool keys, with only 3 executable writes; route registry has 69 explicit destinations while the app inventory is larger. Full application action and route coverage and a durable multi-step write workflow engine remain incomplete. Keep the scope transparent; do not claim unrestricted whole-app control.
5. Keep PR #166 Draft until all required checks and review findings are resolved. Merge into development only after explicit user authorization. main remains untouched.
6. After authorized merge, follow the updated local-testing guide to bring the merged development build onto the user's WAMP machine.

**Current status:** core AI SQLite, dependency audit and Persian voice round-trip checks passed on the application candidate; browser/API/action and live Qwen checks were still running at last poll; complete cross-database CI and full application coverage are not yet finished. Not merge-ready.


## Validation delta — browser/API approval lifecycle completed (2026-12-17)

- PR #166 browser validation run 50128184587, job 154568019414: **success**.
- Assistant 4 browser/accessibility test passed.
- Real browser-to-Laravel AI API validation completed.
- Real browser test completed the workspace tool and form preview → explicit approval → execute lifecycle against Laravel and the test database: 1 test passed, 0 failed.
- Persian Piper/Faster-Whisper voice round-trip and WebSocket replay-protection run 50128184646: **success**.
- AI Core SQLite regression run 50128184793: **success**.
- Security audit run 50128184996: **success**.
- Live Qwen3 Persian generation and structured tool-call run 50128184726 remained **in progress** at the last poll; exact model pull/verification succeeded.
- Full application quality/static/frontend and uninterrupted MySQL 8.4 validation are still not green. Do not treat cancelled jobs or skipped jobs as passes.


## Resume update — CI formatting repair and latest-head validation (2026-12-17)

### Branch state
- Work branch: `feature/flame-full-application-intelligence`.
- Application/test formatting repair commit: `648597eaca3faf051100ed07c4287a5d0b2966f5` (current branch head before this checkpoint update).
- `development` base remains `0339f608ea3055254128e7008210a1311838a14d`; branch comparison is 69 commits ahead, 0 behind.
- `main` and `development` compare identical at `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was modified.
- PR #166 remains Draft, open and unmerged.

### CI failure diagnosed and repaired
- On the prior feature head, AI Core static/frontend job failed only the changed-PHP formatting gate; the AI Core SQLite regression job passed.
- The formatter reported seven files with style/import/type-hint issues. Applied the exact formatter-indicated corrections to:
  - `app/Ai/Actions/Providers/PersonalFinanceReadToolProvider.php`
  - `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
  - `app/Ai/Knowledge/NavigationToolProvider.php`
  - `tests/Feature/Ai/Actions/PersonalFinanceReadToolTest.php`
  - `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
  - `tests/Feature/Ai/NavigationTargetRegistryTest.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
- These are formatting/import/type-hint-only changes; no business behavior or Flame visual source was changed.

### Validation snapshot
- Previous candidate Qwen3 Persian inference/function-call job: run `50128184726`, success. A new exact-head Qwen run `50129476461` is in progress.
- Previous candidate browser/API/approval lifecycle: run `50128184587`, success. New exact-head browser validation `50129476529` is in progress.
- Previous candidate Persian Piper/Faster-Whisper and WebSocket replay checks: run `50128184646`, success. New exact-head voice run `50129477439` is in progress.
- Previous candidate AI Core SQLite regression: run `50128184793`, success. New exact-head AI Core run `50129476552` is queued.
- Previous candidate security audit: run `50128184996`, success. New exact-head push audit `50129468515` completed its Composer/npm audit steps successfully; job cleanup was still in progress at last poll. A separate PR audit `50129476688` is queued.
- Assistant 2 quality/MySQL/payment run `50129477090` is queued; its earlier candidate showed the same formatter failure in quality, while SQLite purchase receipt tests and migration rollback/reapply passed before the formatting gate. MySQL and payment had not yet completed.
- Full general tests run `50129468436` had no jobs available at last poll; complete SQLite suite remains unverified.
- Queued, pending, skipped or cancelled jobs are not counted as passed. No final-head green conclusion is recorded yet.

### Remaining release gates
1. Poll exact-head workflows for formatting/static/frontend, complete SQLite, MySQL 8.4 and migration rollback/reapply, browser/API/action approval lifecycle, live Qwen and Persian voice.
2. Inspect any new failure logs and fix only evidenced defects on this feature branch; rerun validation after every code fix.
3. Expand application read/action coverage only through existing domain services and explicit permissions. Current catalog remains partial (24 source-level tool keys, only 3 executable writes, 69 registered navigation destinations); no unrestricted database/route executor and no durable multi-step write engine exist yet.
4. Keep Flame appearance, animation, color, microphone and launcher unchanged.
5. Keep PR #166 Draft. No merge, rebase, force-push, reset or branch deletion. Merge to `development` only after all release gates pass and the owner explicitly authorizes it. Keep `main` untouched.

**Status:** formatting repair committed; exact-head CI is queued/in progress. Not merge-ready.


## Resume update — expanded Shared Operations action coverage (2026-12-17)

### Branch and governance
- Work branch: feature/flame-full-application-intelligence.
- Latest implementation/test commit: 8970a7f8dc920d6b972ca83238b4c3d568aa3362.
- Latest documentation commit before this checkpoint refresh: 81ae7994229a0fc00d2bf7d893c4ebd71589c7d2.
- development remains at 0339f608ea3055254128e7008210a1311838a14d; feature branch is 84 commits ahead and 0 behind.
- main and development compare identical at 0339f608ea3055254128e7008210a1311838a14d.
- PR #166 remains Draft, open and unmerged, targeting development at that same base SHA.
- No changes were made to development or main; no merge, rebase, force-push, reset or branch deletion.
- No Flame visual, animation, color, microphone, launcher or panel source file was changed.

### New executable operations
Added app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php and registered it in ActionsServiceProvider. It adds five specific tools, not a generic route executor:
1. operations.party.create → SharedOperationsService::storeParty
2. operations.category.create → SharedOperationsService::storeCategory
3. operations.warehouse.create → SharedOperationsService::storeWarehouse
4. operations.unit.create → SharedOperationsService::storeUnit
5. operations.product.create → SharedOperationsService::storeProduct

All require operations.manage, active business Workspace scope and explicit approval. They use strict per-tool schemas, fresh scope checks, preview snapshots and the existing ActionLifecycleService. Product idempotency is derived from the trusted action UUID. No controller dispatch, arbitrary URL, raw SQL or generic mutation endpoint is exposed.

### Tests added
- Added tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php.
- It exercises party, category, warehouse, unit and product creation through Preview → explicit Approval → Execute.
- It checks the business records are not created during preview and checks that a member without operations.manage does not see the write tools.
- Exact-head CI is pending; these tests have not yet been reported green.

### Catalog and operation matrix
- docs/flame/ACTION_CATALOG.md now records 29 source-level keys, of which 8 are executable writes (3 existing plus 5 new).
- Added docs/flame/OPERATION_COVERAGE_MATRIX.md, mapping the current capability and gaps across personal finance, business finance, shared operations, store, Hospitality, Restaurant, Gaming, Manufacturing, Projects, Payroll, Tax, Loyalty, Growth, integrations, subscriptions and account security.
- Existing route inventory baseline remains 29 route files, 545 direct route declarations and 131 React pages; 69 AI navigation destinations are not equivalent to full operational coverage.

### CI snapshot
- New exact-head PR test workflow 50131666641 is pending/queued at last poll.
- New exact-head security audit 50131666790 is queued.
- New exact-head browser validation 50131666672 is queued.
- New exact-head Persian voice validation 50131666648 is queued.
- New exact-head Qwen inference validation 50131666631 is queued.
- New exact-head payment gateway validation 50131666630 is queued.
- New exact-head Operations MySQL validation 50131666726 is pending.
- Earlier application candidate 05a0947c68eb3bada50e5d9353d4aa72b888eaa9 had a security audit success, but full SQLite was still running and MySQL migrations were still running when last checked. That result predates the five-action expansion and does not validate the current code.
- Queued, skipped or cancelled jobs are not counted as passed. No exact-head green result is recorded yet.

### Remaining full-coverage work
- The five new actions cover only foundational Shared Operations setup. They do not complete all Shared Operations or all Lenya operations.
- Still missing in Shared Operations: product/category/unit/warehouse update and status changes, unit conversions, inventory adjustment/transfer/stocktake, purchasing/sales lifecycle, receipts/returns, POS and cash-register operations.
- Continue next with draft purchase/sale creation and other non-final operations. Keep posting, stock-impacting, financial settlement and external side effects behind separate risk policies and approval semantics; do not lower risk classifications to make them executable.
- Then implement the remaining vertical, manufacturing, projects, finance, payroll, tax, loyalty, personal-finance and integration operation families according to docs/flame/OPERATION_COVERAGE_MATRIX.md.
- Personal-finance writes need a dedicated personal-scope lifecycle; do not weaken the workspace-only ToolPermissionGuard.
- Full coverage requires positive and negative authorization tests per operation, exact-head SQLite/MySQL/voice/browser CI, complete route/page reconciliation and owner-side WAMP acceptance.

**Status:** five new approved Shared Operations writes are implemented and covered by tests, but exact-head CI is pending and full application operation coverage remains incomplete. Not merge-ready.


## CI refresh — latest PR head (2026-12-17)
- The full PR validation run set started for implementation commit 8970a7f8dc920d6b972ca83238b4c3d568aa3362 was cancelled when documentation-only commits advanced the branch; cancelled runs are not passes.
- Current PR head before this checkpoint refresh is 7de918a86de736cef0cc0fc52903c48b40081f72. It contains the same application/test source as 8970a7f8dc920d6b972ca83238b4c3d568aa3362; commits after the latter are documentation/checkpoint-only.
- Latest PR checks observed for the current head: tests 50131887370 (pending; no jobs exposed yet), security audit 50131887557 (queued), browser/API/action 50131887503 (queued), AI Core static/SQLite 50131887371 (queued), Assistant 2 quality/MySQL/payment/security 50131887284 (queued), Assistant 3 memory/RAG 50131887242 (pending), Juliet validation 50131887352 (pending). No current-head green result is recorded.
- Current head still has 29 source-level tools and 8 approved writes. Exact-head test of all five Shared Operations actions is pending.
- Do not infer pass from older candidate runs or from skipped/cancelled jobs. Keep PR #166 Draft and unmerged.


## Resume update — CI failure repair and purchase/sales draft actions (2026-12-17)

### Verified repository state before this update
- Feature branch was at `9cfade7d5976b08e71294599e064e635a3533dc6`; PR #166 was open, Draft, unmerged and targeted `development`.
- `development` and `main` were both at `0339f608ea3055254128e7008210a1311838a14d`; no feature changes were present on either.
- The previous checkpoint's head and CI run references were stale. Latest observed exact-head PR runs for 9cfade7 completed with failures in formatting, full SQLite, Assistant 3 Pint and MySQL. Security audit, Assistant 4, Faki, Persian voice, AI live/browser, payment, document intelligence and Juliet validation completed successfully. Skipped jobs are not passes.

### CI defects identified and corrected on feature branch
- Pint reported two formatting defects: PHPDoc alignment in `SharedOperationsActionToolProvider.php` and a fully-qualified ToolRegistry reference in the feature test.
- Full SQLite and Assistant 2 quality tests exposed the same fixture defect: the test used a measurement-unit symbol already seeded in the selected category. The fixture now uses a unique custom unit symbol/name and custom category; domain uniqueness enforcement was not weakened.
- Corrective commits: `bbfcbaee97a308d5d6fab063efa147926f2f0459` (provider formatting), `581498bb0892bb17a149608af1cf5e1e6c76f95b` (fixture), `b18ad88a679140ef8e290b8bff2bf756a43cf2e1` (draft operations), `c076c0bb3b4f71a764c80f0031c6074c9f6c3da2` (tests).

### New approved operations
- `operations.purchase.draft.create` → `SharedOperationsService::createPurchase`.
- `operations.sale.draft.create` → `SharedOperationsService::createSale`.
- Both use strict bounded line schemas, workspace `operations.manage` permission, Preview → explicit Approval → snapshot verification → Execute, and server-derived idempotency from the trusted action UUID.
- These actions create draft documents only. They do not receive purchases, post sales, move or reserve stock, settle accounts or capture payments.
- Feature tests now exercise both draft paths and verify the resulting purchase/sales order records and item rows. The exact-head tests have not yet rerun after these changes.

### Catalog state
- Source-level tools: 31.
- Executable writes: 10 (3 prior + 5 Shared Operations setup + 2 purchase/sales drafts).
- `docs/flame/ACTION_CATALOG.md` and `docs/flame/OPERATION_COVERAGE_MATRIX.md` updated to reflect the seven Shared Operations writes and remaining gaps.

### Files changed in this resume
- `app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php`
- `tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php`
- `docs/flame/ACTION_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- This checkpoint and `docs/DEVELOPMENT_CHECKPOINT.md` are being refreshed.
- No Flame visual, animation, color, microphone, launcher or panel source files changed.

### Next actions
1. Confirm latest branch head and poll exact-head CI after the above code changes. Fix evidenced failures and rerun.
2. Continue Shared Operations: product/category/unit/warehouse update/status, unit conversions, stock adjustments/transfers/stocktakes, receipts/returns, POS and cash shifts. Keep irreversible/financial/stock-posting actions in separately reviewed risk policies.
3. Continue the domain matrix across Store, Hospitality, Restaurant, Gaming, Manufacturing, Projects, Finance, Payroll, Tax, Loyalty, Personal Finance, Integrations and Growth; use existing domain services and explicit scope checks only.
4. Add positive and negative authorization, tenant/workspace/branch isolation, idempotency, preview non-mutation and approval snapshot tests for every write.
5. Reconcile runtime routes/pages with the matrix and complete full SQLite, MySQL 8.4, security, browser/API/action, Persian voice and live inference validation.
6. Keep PR #166 Draft and unmerged. Do not modify `development` or `main`; no merge, rebase, force-push, reset or branch deletion. Owner-side WAMP acceptance remains a release gate.

**Status:** partial and not merge-ready. Exact-head CI after the latest code commits is pending. Full application coverage is still incomplete.


## Resume update — Shared Operations expansion (2026-12-17)

### Verified branch governance
- Working branch: `feature/flame-full-application-intelligence`.
- PR #166 remains Draft, open and unmerged, targeting `development`.
- Last verified `development` SHA: `0339f608ea3055254128e7008210a1311838a14d`.
- Last verified `main` SHA: `0339f608ea3055254128e7008210a1311838a14d`.
- No changes were made to either protected branch.

### New work in this tranche
- Rebuilt `SharedOperationsActionToolProvider.php` as a clean complete PHP class after detecting malformed source content from an earlier patch. Current provider source commit: `5557295fc58100dd8780dc2700542d9bc1d546cb`; follow-up preview fix commit: `2bff5300818f6ff66b52196ff9b086958bc691da`.
- Added five status tools: `operations.party.status.set`, `operations.category.status.set`, `operations.warehouse.status.set`, `operations.unit.status.set`, `operations.product.status.set`.
- Added category and warehouse update tools: `operations.category.update`, `operations.warehouse.update`.
- All use the existing `operations.manage` permission, strict schemas, Preview → explicit Approval → snapshot verification → Execute, and existing domain service authorization/history constraints. Warehouse status/update operations retain branch/stock/reservation/pending-document restrictions; standard system units cannot be disabled.
- Purchase and sales draft actions remain draft-only and derive idempotency from trusted action UUIDs.

### Test and documentation changes
- Feature test expected catalog now includes all 14 Shared Operations writes and verifies preview contracts for the five status actions plus category/warehouse updates; it verifies these tools are not listed for a member without `operations.manage`.
- Test file change: `23985c3d14cdd844d1e11b97ee4dbc1ea07eab38` (after the previous status test commit).
- `ACTION_CATALOG.md` and `OPERATION_COVERAGE_MATRIX.md` now state 38 source-level tool keys and 17 executable writes, with 14 Shared Operations writes.
- Exact-head test execution is not yet confirmed. Queued CI checks at the last poll included Laravel AI browser/approval and Persian voice; separate latest checks must be polled. Queued/skipped jobs are not passes.

### Files changed
- `app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php`
- `tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php`
- `docs/flame/ACTION_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- This checkpoint and `docs/DEVELOPMENT_CHECKPOINT.md`.

### Next actions
1. Poll all exact-head check-runs and job logs. Run/repair the provider feature suite and Pint/quality checks; do not claim success until exact-head results pass.
2. Add product/unit update and product-specific conversion actions.
3. Expose inventory adjustment, transfer and stocktake only with separately reviewed inventory risk/approval semantics and branch/stock tests.
4. Expose purchase receipt, sale posting, returns, POS and cash shift/movement only after separate risk and financial permission review; never downgrade critical risk to make tools available.
5. Continue the Hospitality, Restaurant, Gaming, Manufacturing, Projects, Finance, Payroll, Tax, Loyalty, Personal Finance, Integrations and Growth operation inventories. Personal finance needs its own owner-only lifecycle.
6. Reconcile all runtime routes/pages and complete exact-head SQLite/MySQL, security, browser/API/action, voice and local WAMP acceptance.
7. Keep PR #166 Draft and unmerged. Do not change `development` or `main`; no merge/rebase/force-push/reset/branch deletion.
8. Preserve Flame visuals, color, animation, microphone and launcher unchanged.

**Status:** partial; 14 Shared Operations writes and 38 total source-level tools are catalogued. CI and full application coverage are not complete. Not merge-ready.


## Resume update — project/vertical operations and exact-head CI (2026-12-17)

### Verified Git state
- Working branch: `feature/flame-full-application-intelligence`.
- Latest verified branch HEAD before this checkpoint update: `ef82520ef948f6eb40675ed27a41ed5ace4c5b02`.
- PR #166 is still open, Draft, unmerged and targets `development`.
- `development` is at `f4b3b51e8288ec749569697dc8143c33e31d2c47`; `main` is at `0339f608ea3055254128e7008210a1311838a14d`.
- Compare reports the feature branch as **180 ahead / 101 behind** its current `development` target, with merge-base `0339f608ea3055254128e7008210a1311838a14d`. This is a material integration blocker. No merge, rebase, force-push or history rewrite was performed; do not reconcile branches without explicit owner approval.
- No changes were made to `development` or `main`.

### New implementation and test coverage since the prior checkpoint
- Added `restaurant.waitlist.create` and `gaming.waitlist.create` to the branch-scoped vertical action provider. Both use the matching service, require the corresponding management permission and active branch/profile, use preview/approval and trusted action idempotency, and keep guest/player identity out of previews/results.
- Added `projects.stage.create` and `projects.contract.draft.create`. Both require project management, use server-derived action idempotency and create draft records only. Positive stage budgets are additionally checked by the existing domain service for `finance.manage`; WBS approval, contract signature/activation and financial posting remain unavailable.
- Updated `ToolRegistry::availableTo` to filter registered executable tools against each provider's definitions for the trusted conversation context, in addition to the existing permission guard. Provider base registration remains context-independent; runtime availability is context-filtered.
- Added/extended tests to verify registry-level visibility for vertical, project, manufacturing, loyalty and payroll tools, and strict project draft preview schemas. These are source changes and test additions, not evidence of passing tests.

### Current exact-head CI
For HEAD `ef82520ef948f6eb40675ed27a41ed5ace4c5b02`, GitHub reports:
- Tests run `50141642108`: pending; no jobs exposed at the last poll.
- Security audit run `50141641993`: pending/queued.
- MySQL run `50141642164`: pending/queued.
No pass is recorded for these exact-head runs. Earlier failures and cancelled/skipped jobs are not passes. SQLite, full browser/API/action, Persian voice and owner-side Windows/WAMP acceptance remain unverified for this exact head.

### Documentation reconciliation
- Action catalog now includes the four Project Accounting operations and accurately describes the 16 vertical operations; catalog remains 71 source-level keys / 50 executable writes based on the current catalog inventory.
- Coverage matrix still marks full application coverage as partial. Navigation destinations and tool counts are not proof that all application operations are supported.

### Changed files in this update
- `docs/flame/ACTION_CATALOG.md`
- this checkpoint

### Next actions
1. Poll the three exact-head CI runs and inspect full job logs for any failure; repair only demonstrated causes and rerun on the new exact head.
2. Keep expanding bounded read and approved-write coverage from the domain matrix, with positive/negative authorization, scope, idempotency, preview non-mutation and approval snapshot tests.
3. Reconcile runtime routes/pages with the AI operation inventory.
4. Resolve the 101-commit development divergence only after explicit authorization for the chosen integration strategy; do not merge/rebase automatically.
5. Keep PR #166 Draft/unmerged and keep `main` untouched. Flame visuals, color, animation, microphone and launcher remain invariant.


## Resume update — approved waitlist lifecycle regression tests (2026-12-17)

### Latest verified repository state
- Feature branch HEAD: `69a3d0a14a35f54eba6fbea211d1cc93b73d3d91`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- Latest observed `development`: `8a6d5ce042b0c25f94ad11ab04ae6e52511a1920`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: **185 ahead / 104 behind**, diverged, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Neither `development` nor `main` was changed. No branch integration or history rewrite was attempted.

### Test tranche added
- Extended `VerticalOperationsActionToolProviderTest` to execute both `restaurant.waitlist.create` and `gaming.waitlist.create` through the real `ActionLifecycleService`.
- The new regression checks assert no waitlist row exists before approval, the action completes only after explicit approval, the resulting entry has `waiting` status, and replaying the completed action does not create a duplicate.
- The lifecycle itself supplies the trusted `action_public_id`; the test does not inject or spoof that value.
- This is test code added, **not a test pass**.

### CI state for exact HEAD `69a3d0a...`
- Tests run `50143005218`: pending; no jobs exposed at last poll.
- MySQL run `50143004977`: pending; MySQL job queued.
- Security audit run `50143005056`: queued.
- Earlier runs for intermediate commits `6e2d6c4...` and `910cfd9...` were cancelled when the branch advanced. Cancelled runs are not passes.
- No exact-head green result is recorded. Do not claim test, MySQL, or security success.

### Files changed since the preceding checkpoint refresh
- `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php` — full approved waitlist lifecycle and replay assertions.
- `docs/flame/ACTION_CATALOG.md` — project stage/contract draft rows and correction of the vertical action count description.
- this checkpoint.

### Next action
1. Stop pushing code commits until the exact-head CI queue completes, so a newer commit does not cancel the active validation.
2. Inspect failures/logs from run `50143005218`, `50143004977`, and `50143005056`; repair only evidence-backed defects.
3. Re-run the complete test, MySQL, security and browser/API/action checks against a stable exact head.
4. Continue remaining operation coverage only after recording these results.
5. The 104-commit divergence from `development` remains an integration blocker; require explicit owner direction before any merge/rebase strategy. Keep PR #166 Draft/unmerged and `main` untouched.


## Live status correction — repository advanced during CI queue (2026-12-17)
- Latest feature branch HEAD before this note: `24ff72f13438ca6ae9eaea96bcccff8fcc2e1074` (checkpoint-only commit after code/test HEAD `69a3d0a14a35f54eba6fbea211d1cc93b73d3d91`).
- `development` advanced again to `c6f6ccb587f9d1df15deeed2cee580907248e0c0`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Compare at this poll: **186 ahead / 106 behind**, still diverged; merge base remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains Draft/open/unmerged. GitHub currently reports `mergeable: null`, `mergeable_state: unknown`; no mergeability conclusion can be drawn.
- Exact code/test HEAD `69a3d0a...`: MySQL run `50143004977` is in progress (container initialization passed; checkout is running). Security run `50143005056` remains queued. Full tests run `50143005218` remains pending with no jobs exposed. No pass/fail conclusion yet.
- Do not interpret the documentation-only checkpoint commit as a new code candidate. Continue to report CI against `69a3d0a...` until another source/test change is made.


## Resume update — CI failure diagnosis and project tool de-duplication (2026-12-17)

### Verified repository state
- Working branch: `feature/flame-full-application-intelligence`.
- Code/test fix commit: `3f0c14c7b82502e585d817d2a57befc8dabae1c5`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- Latest observed `development`: `3b762344293a273d4a8435c3db04bc5477011ff0`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: 189 ahead / 111 behind, diverged; merge base remains `0339f608ea3055254128e7008210a1311838a14d`.
- No merge, rebase, force-push, or change to `development` or `main`.

### CI diagnosis from prior exact test candidate `69a3d0a...`
- MySQL run `50143004977` failed in the complete Laravel suite; migration up/down/reapply succeeded.
- Full SQLite run `50143005218` failed: 1,195 passed, 69 failed, 1 skipped.
- Security audit run `50143005056` succeeded.
- Logs identified duplicate registration of `projects.project.create`: it existed in both `ActionsToolProvider` and `ProjectAccountingActionToolProvider`. This caused ToolRegistry initialization failures and cascaded into unknown-tool failures in form/navigation tests.
- Affected code paths were confirmed from the job logs; no failure was inferred from skipped jobs.

### Fix committed
- Removed the duplicate `projects.project.create` definition and execution branches from `ProjectAccountingActionToolProvider`; the established `ActionsToolProvider` remains the single owner of that existing tool.
- Kept the new project daily-log, stage, and contract-draft tools in `ProjectAccountingActionToolProvider`.
- Updated the provider test to expect only those three provider-owned keys, while verifying `projects.project.create` remains available through the aggregate `ToolRegistry`.
- Commits: provider fix `94089f7672585b6e64cea7c822285cf799b72e68`; test alignment `3f0c14c7b82502e585d817d2a57befc8dabae1c5`.

### Current validation
- Security audit for exact code/test HEAD `3f0c14c...`: success (run `50146280277`).
- MySQL 8.4 run `50146280236`: in progress at last poll.
- Full test run `50146280343`: pending at last poll; previous queued test run for `94089f7...` is running SQLite PHPUnit.
- Browser validation run `50146272781` is running against `94089f7...`, not the final test commit; it is not exact-head evidence.
- No pass is claimed yet for the full suite, MySQL suite, browser validation, or WAMP acceptance.

### Next actions
1. Poll current exact-head MySQL/security/test runs; inspect all failures and fix only evidence-backed causes.
2. Confirm whether the navigation unknown-tool failure disappears after ToolRegistry duplicate registration is fixed. If it persists, trace and repair the navigation provider registration/dispatch contract without weakening scope checks.
3. Re-run the complete suite and browser/API/action approval validation on a stable exact head.
4. Continue remaining operation coverage from the action catalog and coverage matrix, with scope, permission, preview non-mutation, approval, and idempotency tests.
5. Keep PR #166 Draft/unmerged. Do not modify `development` or `main`, and do not reconcile the 111-commit divergence without explicit owner direction.
6. Preserve Flame visuals, color, animation, microphone, launcher and panel appearance.


## Resume update — schema, project preview and navigation catalog regressions (2026-12-17)

### Repository and integration state
- Working branch: `feature/flame-full-application-intelligence`.
- Latest code/test candidate: `4a11a8286a77ce0b909e172b7698306b93ac775e`.
- This checkpoint-only update follows that candidate; it does not change application code.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- Latest observed `development`: `ec40f558cca37fbdd217f2655d99bde005cef83b`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: 200 ahead / 112 behind, diverged. No merge, rebase, force-push, or modification to `development` or `main`.

### Failure evidence from exact candidate `3f0c14c...`
- Security audit succeeded.
- SQLite suite: 1,255 passed, 9 failed, 1 skipped (1,265 tests total).
- MySQL suite: 9 failed, 1 skipped, 1,255 passed.
- Root causes isolated from job logs:
  1. `ToolSchemaValidator` passed bare JSON Schema regex patterns (for example `^[A-Z]{3}$`) directly to PHP `preg_match`, which requires delimiters. This caused repeated false validation errors in Loyalty, Manufacturing and Vertical Operations.
  2. `projects.project.create` preview returned a project-specific payload but omitted its operation key, while the new regression expected a stable action identity.
  3. Shared Operations test asserted a stale tool ordering; the provider's actual deterministic order places product unit conversion after party/unit/product updates.
  4. `navigation.open` was registered after the many business tools and could be dropped by the extension registry's bounded tool-count/byte budget. The browser stream then rejected the registered navigation call as unknown.
- The previous CI also exposed duplicate project tool registration; that was already removed in commit `94089f7...`, with test alignment in `3f0c14c...`.

### Fixes on the feature branch
- `07df734e3852c5c4c9d210ae5eb5c226d4e18945`: accept both delimiter-wrapped and bare schema patterns.
- `3f45e18b4ff05c721b6efbdec61edb28d092e33b`, then `97cfdc9ee3d18745798122f1e971f07bb1b0a0fc`: add/repair validator tests for raw patterns and RFC 3339 date-times.
- `8817fea82b86a34d9293d7be53920ecb150c5a64`: align Shared Operations catalog-order assertion with provider order.
- `9bbaaa37903c3b87ff0ead4decd682ecabda4218`: include `projects.project.create` in its preview payload and schema.
- `d1386654513bf7ac003a9145370131ebbb28a357` and `83c984baeb193324699f610d90149ea1cc54d3bd`: tag NavigationToolProvider once, ahead of optional tools, so the safe navigation capability is not starved by the bounded model catalog.
- `9058db0be583926743c877fd354cf821d266cdd1` and `3fbc4b79d87ae2eab2e0dc84761480a9f0c8f2fb`: harden RFC 3339 parsing, reject normalized invalid dates, and correct exception handling.
- `4a11a8286a77ce0b909e172b7698306b93ac775e`: order provider imports.

### Validation for candidate `4a11a82...`
- Exact-head tests run `50148449669`: queued at last poll; no test result yet.
- Exact-head MySQL run `50148449771`: pending; MySQL job queued.
- Exact-head browser validation run `50148449747`: queued.
- Exact-head security audit run `50148449684`: queued.
- Intermediate candidate runs were cancelled after subsequent fixes; cancelled is not a pass.
- No local PHPUnit execution or Windows/WAMP acceptance has been performed by this assistant.

### Next work
1. Wait for and inspect exact-head SQLite, MySQL, security and browser results for `4a11a82...`; fix only failures confirmed by logs.
2. Continue Shared Operations coverage using existing domain methods for inventory adjustment, same-branch warehouse transfer and stocktake, with strict schemas, server-derived idempotency, scope/permission checks, preview non-mutation, explicit approval and replay tests. Do not expose optional opening valuation or cash/financial posting in that tranche.
3. Then map purchase receipt/return, sales posting/return and cash-shift workflows separately. Financial ledger mutations must require the domain's independent `finance.manage` authorization and must not be hidden behind a lower risk label.
4. Update action catalog and coverage matrix from actual tested tools. Full application coverage remains partial.
5. Keep PR #166 Draft/unmerged. Do not touch `development` or `main`; the 112-commit divergence needs an explicit integration strategy.
6. Preserve Flame visuals, color, animation, microphone and launcher.


## Validation update — exact code/test candidate `4a11a82...` (2026-12-17)

- Full SQLite test workflow `50148449669`: **success**. The complete PHPUnit suite, purchase-receipt integrity tests, workflow regression tests, SQLite migration rollback/reapply, static quality checks, OpenAPI lint, frontend contract tests, frontend build and separate SQLite loyalty regression all completed successfully.
- AI browser validation `50148449747`: **success**. Real Laravel browser/accessibility, browser-to-API and action/form approval lifecycle checks completed successfully on the exact code/test candidate.
- Dependency security audit `50148449684`: **success**.
- MySQL 8.4 workflow `50148449771`: still **in progress** at the full Laravel suite step; migrations against MySQL 8.4 already succeeded. Do not mark the database matrix complete until the suite and migration rollback/reapply step finish.
- Exact code/test SHA remains `4a11a8286a77ce0b909e172b7698306b93ac775e`; latest PR head is the documentation-only checkpoint commit. No application code changed after the validated candidate.
- Next: await MySQL result, then continue with the planned inventory adjustment/transfer/stocktake action tranche. Keep all existing scope, approval, idempotency and finance authorization boundaries. No integration/merge is authorized.


## Resume update — inventory action tranche (2026-12-17)

### Verified GitHub state
- Work branch: `feature/flame-full-application-intelligence`.
- Latest branch HEAD after this checkpoint update: pending (this commit).
- Inventory implementation commit: `a7fa648c81ce755d1e2628fa4a192f6f18175a72`.
- Inventory lifecycle test commits: `1e538b309fc634e2d4f28d9a78bf6de5bec190be`, `761b2e7cc587805fa0e9fc6228d9265c57574ab4`, `caf7c55b54e1ee4fd543b65170cb4dd8fbe24b82`.
- Latest observed `development`: `ec40f558cca37fbdd217f2655d99bde005cef83b`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare before this checkpoint commit: feature branch **208 ahead / 112 behind**, diverged; merge base remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No merge, rebase, force-push, or modification to `development` or `main`.

### Inventory implementation
Added three medium-risk, explicit-approval tools to `SharedOperationsActionToolProvider`:
- `operations.inventory.adjust.create` → `SharedOperationsService::adjustInventory`. Only quantity/direction/warehouse/product/reason/unit are exposed. Unit cost and opening valuation are deliberately excluded; this prevents the tool from crossing into finance posting.
- `operations.inventory.transfer.create` → `SharedOperationsService::transferInventory`. Existing service validation rejects cross-branch transfers; only active warehouses in the same authorized branch can be used.
- `operations.inventory.stocktake.record` → `SharedOperationsService::recordStocktake`. Schema is limited to 1–100 unique products and uses the existing non-negative/reserved-stock invariants.

All three use strict schemas, non-mutating previews, explicit approval, server-derived action UUID idempotency and existing domain services. The provider output schema/catalog and the permission-negative assertions were updated. No arbitrary route/controller execution was introduced.

### Regression coverage added — not yet executed on this candidate
- Provider definitions and preview contracts now include all three inventory tools.
- New lifecycle test exercises adjustment → same-branch transfer → stocktake through preview, approval and execution; asserts no stock mutation before approval and safe replay of a completed stocktake.
- Added permission-negative assertions to ensure users without `operations.manage` do not see these tools.
- Test code is committed, but no CI run/check result has yet been returned for the new exact head. Do not claim these new tests pass until the run is observed.

### Documentation
- `docs/flame/ACTION_CATALOG.md`: Shared Operations count updated to 21 definitions; catalog totals updated to 74 source-level keys / 53 executable writes; inventory actions and their boundaries documented.
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`: inventory actions added to the matrix and their scope/approval boundaries recorded.
- Full application coverage remains partial. The broader remaining work includes purchase receipt/return, sales posting/return, POS/cash operations, store, vertical lifecycle transitions, finance, personal finance action lifecycle, HR, tax, growth/admin, integrations, subscription/security and the complete route/page reconciliation.

### Next actions
1. Validate the latest exact branch head with SQLite, MySQL 8.4, security and browser/API/action workflows. Inspect logs and fix only evidence-backed failures.
2. Continue operation inventory in bounded tranches, starting with purchase receipt and purchase/sales returns only after separately validating their domain service idempotency, stock effects, finance permission and approval risk. Keep posting/settlement/financial movement unavailable if the risk policy rejects them.
3. Reconcile all 131 React pages and runtime route declarations against the route catalog, read services, forms and approved actions; distinguish navigation-only from real operational coverage.
4. Add lifecycle and negative authorization tests for every new action; update this checkpoint and catalogs after each tranche.
5. The 112-commit divergence from `development` is still an integration blocker. Do not merge/rebase or change the PR state without explicit owner approval.
6. Keep Flame visuals, color, animation, microphone and launcher unchanged.

**Status:** inventory adjustment, same-branch transfer and stocktake are now wired to the existing approved-action lifecycle. Their new regression tests are pending CI. The application is not fully covered and is not merge-ready.


## Resume update — purchase-return lifecycle tranche (2026-12-17)

### Verified repository state
- Work branch: `feature/flame-full-application-intelligence`.
- Current feature branch / PR #166 head before this checkpoint update: `4c68971466b23b91a714408fc019d3fff61d8676`.
- Code/test candidate for this tranche: `9353b3de752d98a81b8f4d92395e3777f45ded30`.
- Relevant commits:
  - `8d3ba6b31b57f666fc4d064556e0503fe4345d00`: sorted/fixed missing Shared Operations test imports after a CI style check.
  - `8ca3c30c3989fa8109170f7b85e1372c8e9ab13e`: added the purchase-return action definition and execution path.
  - `cc8716b15c5cf76a4a4b5f50ac535020ed67f7dc`: sorted provider imports.
  - `9353b3de752d98a81b8f4d92395e3777f45ded30`: added purchase-return lifecycle and permission regression tests.
  - `ffac7e45d7d541b9827930f5e2ed8849723443dc`, `7ee39593cded6e2e9b9a9e2439122379da5e7211`, `a17000669164f259db8c836206e2994e269584b7`, `4c68971466b23b91a714408fc019d3fff61d8676`: action catalog, operation matrix and historical baseline documentation updates.
- Latest observed `development`: `ae4755f0e404d22dc3416cabf7367c3f44782753` (it advanced during this session).
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare before this checkpoint commit: feature branch **218 ahead / 116 behind**, diverged. Do not rebase or merge without explicit permission.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No modification to `development` or `main`; no merge/rebase/force push.

### New purchase-return action
- Added `operations.purchase.return.create` to `SharedOperationsActionToolProvider`.
- Calls `SharedOperationsService::returnPurchase` only after preview and explicit approval.
- Requires purchase order ID, reason and 1–100 unique order-item/quantity lines. The domain service enforces received-quantity ceiling, order status, tenant/workspace/branch scope and stock invariants.
- Server derives idempotency from trusted action public UUID; the provider checks the scoped return record before re-invoking the domain service, allowing safe recovery if the lifecycle is retried after domain mutation.
- Schema deliberately excludes `refund_amount`, financial account and category. This tool cannot issue a refund or create a financial ledger entry.
- Output catalog now includes `purchase_return`; preview identifies the order and states that no financial refund is included.
- Positive lifecycle regression covers preview non-mutation, explicit approval, purchase-return result, order-item returned quantity, no ledger entry, replay and no duplicate return.
- Permission-negative regression ensures the tool is not exposed without `operations.manage`.

### Explicitly withheld operations
- Purchase receipt remains human-operated: current domain method also creates a draft payable and queues webhook/SMS notifications, so it needs a separate external-side-effect/finance confirmation path.
- Sales posting and sales return remain withheld: posting consumes reservations; sales return can reverse loyalty and inventory-cost journals and can optionally issue a refund.
- POS, cash shift/movement, financial settlement and refunds remain withheld until dedicated higher-impact permission and approval semantics are proven. Do not lower risk labels to make them executable.

### Catalog counts
- Shared Operations: **22** registered write definitions.
- Overall action catalog: **75** source-level keys / **54** executable writes.
- Full application coverage remains partial; current route baseline is 29 route files, 545 direct route declarations, 131 React pages and 69 navigation destinations. Navigation does not equal operational coverage.

### CI state at checkpoint
- Run `50152390373` security audit for code/test SHA `9353b3d...`: **success**.
- Run `50152390252` full SQLite test workflow for `9353b3d...`: **in progress** at full PHPUnit suite; remaining integrity, workflow, migration, static quality and frontend checks had not yet run.
- Run `50152390269` MySQL 8.4 workflow for `9353b3d...`: **in progress** at full Laravel suite; MySQL migrations had succeeded.
- Browser validation run `50152291845` succeeded on earlier SHA `cc8716b...`; it predates the purchase-return action and is not exact-head validation for this action.
- Documentation-only commits after `9353b3d...` do not alter the tested code candidate. Do not call the latest branch fully green until the current candidate's complete CI and a browser validation including the purchase-return code are confirmed.

### Next actions
1. Poll SQLite run `50152390252` and MySQL run `50152390269`; inspect exact failing job logs if either fails. Confirm static formatting after the new provider/test imports.
2. Run/obtain browser validation on a code head containing the purchase-return action.
3. Continue the next safe vertical workflow tranche (waitlist transitions and housekeeping task transitions) only after current validation settles. Keep all transitions branch-scoped, revision-checked, idempotent and explicit-approval gated.
4. Continue route/page reconciliation and domain operation coverage; keep human-only high-impact operations explicitly documented.
5. Keep PR #166 Draft/unmerged. Do not touch `development` or `main`, and do not attempt to reconcile the 116-commit divergence without owner approval.
6. Preserve Flame visuals, color, animation, microphone and launcher.

**Status:** inventory adjustment/transfer/stocktake and inventory-only purchase return are registered behind explicit approval. Purchase-return regression is committed but its exact code/test CI is still in progress. Application coverage is partial and the PR is not merge-ready.


## Validation closeout — purchase-return tranche (2026-12-17)

### Current verified GitHub state
- Feature branch and PR #166 head before this checkpoint update: `5aaf3328a75f5c49af91703d3bd27c86eb96033b`.
- Latest observed `development`: `7b9ec6ac315f7bf83d13d0c96a9755ed315ca3f2`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: feature branch **222 ahead / 152 behind**, diverged. The integration gap has grown; do not rebase or merge without explicit owner approval.
- PR #166 is open, Draft, unmerged, and targets `development`.
- No merge, rebase, force-push, or changes to `development` or `main`.

### Exact-head validation — SHA `5aaf3328...`
- SQLite test workflow `50153875138`: **success**. Full PHPUnit suite, purchase receipt integrity tests, workflow regression tests, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contract tests, frontend build and SQLite loyalty regression all passed.
- MySQL 8.4 workflow `50153875145`: **success**. Migrations, complete Laravel suite and MySQL migration rollback/reapply all passed.
- Security audit `50153875073`: **success**.
- Browser validation `50152291845`: **success** on `cc8716b...`. That candidate contains the same purchase-return provider implementation; subsequent commits only added lifecycle tests, import formatting and documentation. No Flame UI/animation/microphone/launcher files were touched.
- An earlier test run exposed only Pint formatting issues in the regression test imports and class ending. These were corrected in commits `1ac308a...` and `5aaf332...`; the exact-head SQLite workflow now confirms static quality passes.
- The purchase-return lifecycle regression itself passed in the full SQLite PHPUnit suite.

### Purchase-return action is now validated
- `operations.purchase.return.create` is exposed through strict schema, preview-only snapshot, explicit approval and trusted server-derived idempotency.
- Returns only quantities previously received against a scoped purchase order; no refund amount, account, category or financial ledger fields are accepted.
- Test confirms no mutation before approval, successful approved return, no ledger entry, and safe replay without duplicate return records.
- Catalog totals: **75 source-level keys / 54 executable writes**; Shared Operations: **22** registered write definitions.

### Next tranche
- Continue with branch-scoped, revision-checked, idempotent, approval-gated vertical state transitions. Safe initial candidates: Restaurant/Gaming waitlist transitions and Hospitality housekeeping task transitions. Keep payment, refunds, settlement, check-in/out, session start/end and other financial/high-impact transitions out until separately risk-reviewed.
- Add positive lifecycle tests (preview non-mutation, approval, final state, replay), permission-negative tests and branch-scope negatives for every new transition.
- Update the action catalog and coverage matrix from actual tested definitions.
- Preserve the existing Flame visuals, color, animation, microphone and launcher.
- Continue complete route/page reconciliation; current baseline remains 29 route files, 545 direct route declarations, 131 React pages and 69 navigation destinations. Full application coverage is still partial.
- PR #166 remains Draft/unmerged. The 152-commit divergence is an integration blocker; no rebase or merge is authorized.

**Status:** purchase-return tranche has passed SQLite, MySQL 8.4, security and browser validation. Continue with safe vertical workflow transitions. Full application coverage and merge readiness are not achieved.


## Validation closeout — vertical workflow transitions (2026-12-17)

### Current verified GitHub state
- Work branch: `feature/flame-full-application-intelligence`.
- Current feature branch / PR #166 head before this checkpoint update: `513ef47a39b559097f7054e8c27600a64f8d4e88`.
- Exact code/test candidate: `7b399754321833a75ac72ea07088fb4b7b5370ff`; commits after that candidate are documentation/checkpoint-only.
- Latest observed `development`: `239d7929a1c5bd966bb21588076471f03c807f6c`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare before this checkpoint commit: feature branch **231 ahead / 161 behind**, diverged. Do not merge or rebase without explicit owner approval.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No modification to `development` or `main`; no merge, rebase or force-push.

### New vertical workflow actions
Added three medium-risk, explicit-approval actions to `VerticalOperationsActionToolProvider`:
- `hospitality.housekeeping.task.transition` → `HospitalityService::transitionHousekeepingTask`; only `in_progress`, `inspection`, `completed`.
- `restaurant.waitlist.transition` → `RestaurantService::transitionWaitlistEntry`; only `ready`, `cancelled`.
- `gaming.waitlist.transition` → `GamingCenterService::transitionWaitlistEntry`; only `ready`, `cancelled`; station assignment is intentionally not exposed.

Each action uses strict input schemas, requires expected revision and reason, previews without mutation, requires explicit approval, derives idempotency from trusted action UUID and passes branch ID from trusted workspace context to the existing domain service. No guest contact, table assignment, station assignment, payment or refund operation is exposed.

### Regression coverage
- Vertical catalog preview tests now include the three transition schemas.
- Positive lifecycle tests verify preview leaves records unchanged, approval performs the expected state change, revision increments and replay does not duplicate event records.
- Permission-negative tests verify each transition is hidden without its module's manage permission.
- Exact foreign-branch negative fixtures are still outstanding; the existing services recheck branch ownership during execution. Add explicit cross-branch tests before broadening this transition family.

### Catalog counts
- Shared Operations: **22** registered write definitions.
- Vertical Operations: **19** registered write definitions.
- Overall catalog: **78** source-level keys / **57** executable writes.
- `docs/flame/ACTION_CATALOG.md` and `docs/flame/OPERATION_COVERAGE_MATRIX.md` now include the purchase-return and vertical transition boundaries.

### Exact-head CI — code/test SHA `7b399754...`
- SQLite workflow `50158152700`: **success**. Full PHPUnit, purchase receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and loyalty regression all passed.
- MySQL 8.4 workflow `50158152707`: **success**. Migrations, complete Laravel suite and MySQL rollback/reapply passed.
- Security/dependency audit: **success**.
- AI browser validation `50158152668`: **success**. Browser accessibility, browser-to-API and action/form approval lifecycle passed.
- The initial static-quality failure on candidate `7705ef3...` was only Pint's two docblock-spacing fixes in the provider; commit `7b399754...` corrected them and all exact-candidate checks passed.
- The provider syntax issue in intermediate candidate `8b063aff...` was repaired by removing the duplicated schema tail in `7705ef3...`; the exact validated candidate includes the clean single class definition and all 3 transition schemas.

### Next actions
1. Add explicit foreign-branch negative lifecycle fixtures for hospitality housekeeping, restaurant waitlist and gaming waitlist transitions.
2. Continue safe, low-impact page workflows only after each action has strict schema, explicit approval, revision/idempotency and permission/branch-negative tests.
3. Reconcile remaining page-level reads and operations against all 131 React pages and the 69 current navigation destinations. Current route baseline remains 29 route files / 545 direct route declarations; navigation is not operational coverage.
4. Keep purchase receipt, sales posting/return, refunds, POS settlement, cash movements, reservation check-in/out, station assignment and other high-impact transitions human-operated until a dedicated risk/permission path is designed and tested.
5. Keep PR #166 Draft and unmerged. The 161-commit divergence is an integration blocker; no rebase or merge is authorized.
6. Preserve Flame visuals, color, animation, microphone and launcher.

**Status:** purchase-return and three vertical transition actions have passed SQLite, MySQL 8.4, security and browser validation. Full application coverage is still partial and the PR is not merge-ready.


## Resume checkpoint — cross-branch transition regression and exact-head CI (2026-12-17)

### Verified repository state
- Work branch: `feature/flame-full-application-intelligence`.
- Exact current feature / PR #166 head before this checkpoint commit: `af9488574f5e8667585cfc8a1817f65aa4ad95e8`.
- `development`: `239d7929a1c5bd966bb21588076471f03c807f6c`.
- `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: **235 ahead / 161 behind**, diverged. The merge base is the current `main` SHA shown above. This is a material integration blocker; do not merge or rebase without explicit authorization.
- PR #166: open, Draft, unmerged, base `development`, head `af948857...`.
- No direct change, commit, push, merge or rebase to `development` or `main`.

### Cross-branch security regression added
- `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php` now creates foreign-branch records for Hospitality housekeeping, Restaurant waitlist and Gaming waitlist.
- Each test case previews and approves through the actual `ActionLifecycleService`, attempts execution under the original branch context, expects a 404, and verifies the foreign-branch record retains its original state and revision.
- These tests passed as part of the full exact-head SQLite and MySQL suites at `af948857...`.

### Exact-head CI — `af9488574f5e8667585cfc8a1817f65aa4ad95e8`
- Tests workflow `50161869335`: **success**. Full SQLite PHPUnit suite, workflow regression, static quality, frontend build and contract checks all passed.
- MySQL workflow `50161869370`: **success**. MySQL 8.4 migrations, complete Laravel suite and rollback/reapply passed.
- Security audit `50161869313`: **success**.
- Previous candidate `2dc5760...` had a style-only Pint failure caused by import/blank-line formatting in the new cross-branch regression. The current exact head corrects it; all three workflows above passed.
- CI jobs gated on external staging credentials/live inference were skipped by their workflow conditions; no claim is made that live external model/audio services were exercised.

### Current action inventory
- Shared Operations: **22** approved write definitions.
- Vertical Operations: **19** approved workflow write definitions, including the three branch-scoped transitions.
- Catalog: **78** source-level keys / **57** executable writes.
- `docs/flame/ACTION_CATALOG.md` source revision now matches the exact validated head; coverage matrix still records 131 React pages, 69 navigation destinations, 29 route files and 545 direct route declarations as inventory baselines, not completed feature coverage.

### Next work — continue page-by-page, not by inflating tool counts
1. Inspect the remaining vertical read provider and its domain services against the Hospitality, Restaurant and Gaming pages. Add bounded read capabilities only where the underlying page exposes real data and the existing permission/branch scope can be preserved.
2. Build an explicit page-to-capability inventory for each business vertical: page route, data displayed, user actions, corresponding domain service, permission, scope, AI read/write tool, and test coverage. Do not equate the 69 navigation destinations with completed page functionality.
3. Prioritize safe low-impact page actions (configuration drafts, scoped updates and reversible state changes) with preview, explicit approval, revision, idempotency, permission negatives and foreign-branch tests.
4. Keep financial posting, refunds, settlement, payroll approval/payment, tax submission, credentials, destructive deletes and external messaging human-operated until separately reviewed risk and authorization paths exist.
5. Keep Flame visuals, color, animation, microphone and launcher unchanged.
6. Keep PR #166 Draft and unmerged. Reconcile the 161-commit divergence only after explicit user approval; do not merge/rebase in the meantime.

**Status:** the vertical transition tranche is now validated on SQLite, MySQL 8.4 and security CI, including foreign-branch denial tests. Full page/capability coverage remains incomplete; the next tranche is page-by-page vertical read and low-risk operation reconciliation.


## Resume checkpoint — Restaurant menu/floor read expansion (2026-12-17)

### Repository state
- Code/test candidate for this tranche: `1ec1123084dd7d41a277c4a24f4fb04e80b8f139`.
- Page inventory documentation commit after that candidate: `64819a9b69bb4ca6c3457144ef78e7cc8b30d331`.
- Work remains exclusively on `feature/flame-full-application-intelligence`; PR #166 remains Draft/open/unmerged and targets `development`.
- Last verified `development`: `239d7929a1c5bd966bb21588076471f03c807f6c`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Last comparison: feature branch 235 ahead / 161 behind, diverged. No rebase or merge is authorized.

### Page inventory
- Exact tree scan at `1ec1123...` found 132 TSX/JSX files under `resources/js/pages`; one is the reusable `workspaces/payroll/components.tsx` module, leaving 131 route page modules.
- Added `docs/flame/PAGE_CAPABILITY_INVENTORY.md` with grouped paths, known AI coverage and the required audit fields for every page.
- Existing inventory baseline remains 29 route files / 545 direct route declarations / 69 AI navigation destinations. Navigation does not mean that page actions are AI-enabled.

### Code changes in current tranche
- `VerticalOperationsReadToolProvider` adds Restaurant sections `menu_categories`, `modifier_groups`, `modifiers` and `areas`.
- All four sections are sourced from the existing branch-scoped `RestaurantService::pageData` payload; no direct controller invocation or alternate query path is introduced.
- Output is deliberately limited to safe configuration fields. Modifier price deltas and financial data are excluded.
- `VerticalOperationsReadToolTest::test_restaurant_menu_and_floor_reference_sections_are_available_as_bounded_reads` verifies the new sections are available only in the Restaurant profile and remain read-only/bounded.

### CI status
- Previous exact code/test head `af948857...`: SQLite tests, MySQL 8.4, security audit and browser validation all succeeded.
- Candidate `1ec1123...`:
  - tests workflow `50185238902`: pending/queued at last poll; no result yet.
  - MySQL 8.4 workflow `50185238958`: in progress at migration stage; no result yet.
  - security audit `50185238821`: success.
  - browser validation `50185222633` ran against preceding code head `8f564fe...` and was still in progress at last poll; it does not yet validate the new Restaurant read sections.
  - A superseded MySQL run `50185222653` was cancelled during container initialization; its rollback step failed because the runner had already cancelled and removed the checkout (`artisan` unavailable). This is an infrastructure cancellation, not a migration assertion failure. The current MySQL run must complete before this tranche is called green.
- Do not claim current tranche validation until tests and MySQL on `1ec1123...` finish successfully; rerun browser validation on the exact code candidate if needed.

### Next work
1. Poll the current candidate tests and MySQL workflow; inspect logs for any genuine failure and fix only on this feature branch.
2. Add/confirm browser validation on the current code candidate.
3. Continue the page-by-page audit using `PAGE_CAPABILITY_INVENTORY.md`. Next safe candidates are bounded Restaurant reservation/waitlist reads and Gaming reservation/waitlist reads, only after identifying trusted service/query scope and filtering identity/contact fields.
4. Then reconcile Hospitality check-in/folio, Store live/operations, personal finance, Workspace accounting, payroll, tax, integrations, projects, manufacturing and growth/admin pages. Keep high-impact finance/security/external operations human-controlled until a dedicated risk and permission model exists.
5. Keep Flame appearance, animation, color, microphone and launcher unchanged.
6. Keep PR #166 Draft and unmerged. Do not touch `development` or `main`.

**Status:** page-level inventory is now recorded; four Restaurant menu/floor read sections have been implemented but exact-candidate CI is still pending. Full 131-page feature coverage is not complete.


## Resume checkpoint — privacy-safe reservation and waitlist reads (2026-12-17)

### Current GitHub state
- Work branch / PR #166 head: `1fb3262f632c2a36e67fd5155d4848b702657244`.
- Latest observed `development`: `225aa24bec00c5439fe859d3db302cc4d62b42f3`.
- `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Current compare: feature branch **244 ahead / 374 behind**, diverged. The integration gap has widened; do not rebase or merge without explicit user authorization.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No direct change, commit, push, merge or rebase to `development` or `main`.

### Delivered read capabilities
- Restaurant configuration reads: `menu_categories`, `modifier_groups`, `modifiers`, `areas`.
- Restaurant operational reads: `reservations`, `waitlist`.
- Gaming operational reads: `reservations`, `waitlist`.
- Existing Hospitality reads continue to cover rooms, room types, rates, reservations, stays and housekeeping.
- Reservation and waitlist reads call the existing domain service methods, preserving their branch/workspace/profile authorization checks. AI output omits guest/player identity, contact, IDs, financial amounts, payment data and private notes.
- Fixed the existing ambiguous `tenant_id/workspace_id/branch_id` query predicates in `RestaurantService::waitlistData` by qualifying all three columns after the dining-area join.
- Added regression coverage with real Restaurant and Gaming reservation/waitlist rows and assertions that private identity/contact fields never enter AI output.

### Exact-head validation — `1fb3262...`
- SQLite tests workflow `50186064386`: **success**. Full PHPUnit suite, purchase receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contract tests, frontend build and loyalty regression all passed.
- MySQL 8.4 workflow `50186064453`: **success**. Migrations, complete Laravel suite and rollback/reapply passed.
- Security audit `50186064485`: **success**.
- AI browser validation `50185620085`: **success** on preceding provider implementation candidate `514a3dcc...`; this predates the final query-qualification fix and test-only commit. It is not described as an exact-head browser run.
- Earlier failed candidate `33831909...` exposed the ambiguous Restaurant waitlist query. The failure was corrected in `1fb3262...`; exact-head SQLite and MySQL suites now pass.

### Page inventory and coverage
- `docs/flame/PAGE_CAPABILITY_INVENTORY.md` records 131 route page modules (132 TSX/JSX files including one shared Payroll component).
- Broader source baseline remains 29 route files / 545 direct route declarations / 69 AI navigation destinations.
- Action catalog remains 78 source-level keys / 57 executable writes; the added read sections do not inflate write counts.
- This is still partial coverage. Navigation is not equivalent to page operations, and most Workspace finance, personal finance, Store, payroll, tax, integrations, manufacturing, projects and admin/growth pages still need individual reconciliation.

### Next tranche
1. Add bounded read coverage for safe Store page sections and Workspace directory/configuration pages by reusing existing service methods, never controller dispatch.
2. Continue page-by-page inventory of every form, transition, approval, report, import/export and side effect. Keep writes gated by strict schema, explicit approval, authorization recheck, revision and idempotency.
3. Build a separate personal-scope lifecycle before adding personal-finance writes. Do not weaken workspace-only guards.
4. Keep financial posting, refunds, settlement, payroll approval/payment, fiscal submissions, credentials, destructive deletes and external messaging human-operated until separately reviewed.
5. Keep Flame appearance, animation, color, microphone and launcher unchanged.
6. Keep PR #166 Draft and unmerged. Do not touch `development` or `main`; the 374-commit behind divergence requires explicit integration planning and user approval.

**Status:** reservation/waitlist page reads and Restaurant menu/floor reads are implemented and exact-head SQLite, MySQL 8.4 and security validation pass. Full page/capability coverage remains incomplete; the next tranche is safe Store and Workspace page reads.


## Resume update — Store reference intelligence and exact-head CI repair (2026-12-17)

### Repository and branch
- Work continues on feature/flame-full-application-intelligence.
- Code/test candidate before this checkpoint update: 787deaaf64f314caa0946028056f96df9d0fe31d.
- The branch remains divergent from current development: 250 commits ahead / 374 behind at the last comparison. No rebase, merge or PR transition was performed.
- main remains unchanged; do not modify it.

### Implemented in this tranche
- Added StoreCatalogExtensionService::referenceData, a dedicated read-only query path that reuses the existing trusted tenant/workspace membership and branch visibility guard.
- Added store.reference_data.read to ActionsToolProvider, requiring operations.view and the Store profile. It returns at most 100 active branches, accessible active warehouses, active product categories and active measurement units.
- The response is an explicit field allowlist. It excludes customer identities/contact data, order records, inventory balances/movements, price lists and financial fields.
- Extended ToolProviderIntegrationTest to validate the reference-data response bounds and deny sensitive fields.
- Corrected the existing variant integration expectation to match the actual stored attribute value (آبی, not the display label رنگ آبی). No production behavior was changed for that test correction.

### CI evidence and current status
- The preceding exact candidate fa3f9d0a709207a5262b1d420ada764400a7e7ae exposed one test-only assertion mismatch: SQLite full suite 1,274 tests, 1 failure, 13 skipped; MySQL 8.4 suite 1,272 passed, 1 failed, 1 skipped. Both failures expected رنگ آبی but the stored attribute value was آبی.
- Security audit on that preceding candidate succeeded.
- The expectation was corrected in the new code/test candidate; the new reference-data test was added.
- Exact-candidate runs for code/test SHA 787deaaf64f314caa0946028056f96df9d0fe31d: tests run 50188377345 pending, MySQL 8.4 run 50188377630 in progress, security audit 50188377657 queued at last poll.
- Do not claim this tranche green until all exact-head SQLite, MySQL, security, static quality, frontend contract/build and browser checks complete successfully.

### Updated coverage accounting
- ActionsToolProvider now has 20 definitions (17 read / 3 write).
- The aggregate source-level catalog is updated to 80 keys / 57 executable writes. The new tool is read-only and does not increase write count.
- PAGE_CAPABILITY_INVENTORY.md, ACTION_CATALOG.md and OPERATION_COVERAGE_MATRIX.md now record this tranche.
- The overall page inventory remains 131 route-page modules; this is not full page-operation coverage.

### Next work
1. Poll the exact-head CI; inspect and fix only evidence-backed failures.
2. Continue Store read coverage by reviewing purchase/sales order visibility and financial/customer field permissions before exposing any additional fields.
3. Reconcile Store write operations with the existing approval lifecycle; keep posting, refunds, settlement and cash movement withheld until separately reviewed.
4. Continue page-by-page reconciliation for Workspace, personal finance, accounting, payroll, tax, integrations, manufacturing, projects, loyalty, hospitality, restaurant, gaming and admin/Growth.
5. Keep high-impact financial, credential, destructive, legal/fiscal and external-message operations user-controlled until dedicated safeguards are in place.
6. Keep the Flame visual/animation/microphone/launcher unchanged.
7. Keep PR #166 Draft and unmerged. Do not merge or rebase without explicit authorization.

**Status:** Store reference data is implemented but exact-head validation is pending. Full application capability coverage remains incomplete.


## Resume update — Store order status reads (2026-12-17)

### Implementation
- Added StoreCatalogExtensionService::orderSummaries for bounded sales and purchase order status reads. The query reuses the established tenant/workspace membership and branch-scope guard.
- Added store.orders.read with a strict sales/purchases selector and a maximum 50-order result. Returned fields are order number/status/dates, warehouse/branch labels and item count only.
- Customer/supplier identities and contacts, order lines, amounts, unit prices, payment metadata and financial accounts are not exposed.
- Extended ToolProviderIntegrationTest to create real draft sale and purchase orders and verify the returned summaries and sensitive-field exclusions.

### Exact candidate and CI
- Code/test candidate: 597b9d6bfbb7cd44b0b7c10f47b992e07d5d4142.
- Exact-head workflow polling for the prior Store reference-only candidate 787deaaf64f314caa0946028056f96df9d0fe31d still showed SQLite queued, MySQL in progress and Security Audit success at last poll. The new order-read code/test candidate requires its own CI; no validation is inferred from the previous SHA.
- Store provider inventory: 21 ActionsToolProvider definitions (18 reads / 3 writes); overall catalog 81 source-level keys / 57 writes.

### Next
1. Poll exact-head SQLite/MySQL/security/static/frontend/browser checks for this candidate; fix only verified failures.
2. Continue Store operation coverage by separately reviewing detailed sales/purchase item data and privacy/finance permissions. Keep posting, receipt, refund, settlement and cash movement behind explicit approval and risk gates.
3. Continue the page-by-page matrix for the remaining application domains; 131 pages remain the audit baseline, not completed coverage.
4. Keep PR #166 Draft/unmerged and keep development/main unchanged.

**Status:** scoped sales/purchase status reads implemented; exact-head CI pending; full application coverage incomplete.


## Resume update — complete model catalog and authorized application map (2026-12-18)

### Implemented
- Raised default model-facing tool catalog limits from 32 definitions / 24,000 bytes to 128 definitions / 96,000 bytes; added an explicit notice log when configured limits cause definitions to be omitted.
- Raised per-turn sequential read-only budget from 3 to 5. Prompt instructions require one tool call per model response and use the registered definitions as the authoritative, permission/profile-filtered capability catalog.
- Added `ApplicationCapabilityContextProvider`: per-conversation authorized page keys and labels; Workspace conversations also receive non-sensitive Workspace name, business type, currency and timezone. Private/workspace scope separation is checked. No URL, signed token, database ID, membership row or permission internals are placed in model context.
- Added tests for more than 32 tools, later Store operations visibility, cross-scope page-map isolation, prompt guidance and hidden internal order IDs.
- Store order summaries now omit the internal order ID. Only order number/status/dates, warehouse/branch labels and item count are returned.

### Current exact-head validation
- Current PR head when checked: `f9762b91e925e41a153e883bb8c6c3333eaed0d8`.
- Dependency vulnerability audit: **success** (run `50189784262`).
- SQLite/full test workflow: **pending / not yet started** (run `50189784265`).
- MySQL 8.4 workflow: **in progress**, still running migrations (run `50189784358`).
- Do not mark the branch green until tests, MySQL full suite and migration rollback/reapply all complete successfully. The follow-up commits after this SHA will also need exact-head CI.

### Branch / PR state
- Feature branch is 280 commits ahead and 377 behind `development` at comparison time; it is divergent. `development` head was `fac514adcd9efd83d06ef1cd3f821c55c0901e1f`.
- PR #166 remains Draft/open/unmerged. Base SHA is stale (`0339f608ea3055254128e7008210a1311838a14d`); do not update/rebase/merge without explicit permission.
- No changes to `development` or `main` were made. Flame visuals, launcher, animation and microphone were not changed.

### Remaining work
1. Poll the exact-head CI and diagnose failures from logs; rerun validation after any fix.
2. Verify actual model context fit with the configured Ollama context size; avoid making the tool catalog so large that it exceeds the model's usable context window.
3. Continue page-by-page audit of the 131 React page modules, map each uncovered page operation to its controller/service/policy, and add bounded reads/approved writes only where safe.
4. Continue remaining Store, accounting, payroll, tax, admin/Growth, integrations and vertical workflows; keep private/financial/identity fields restricted by purpose and permission.
5. Keep PR #166 Draft/unmerged and leave `development`/`main` unchanged until explicit authorization.

**Status:** the model now receives a larger complete registered tool catalog and an authorized page map. Full 131-page operational coverage and exact-head test validation remain incomplete.


## Resume update — profile-filtered destination map (2026-12-18)

### Implemented
- Expanded NavigationTargetRegistry from 69 to 85 registered destinations: 74 Workspace pages and 11 private-account pages.
- Added route-backed destinations for Store orders/customers/suppliers/reports/purchase payments; Operations catalog/parties/cash register/POS; Payroll components/time entries/corrections/contract revisions; and Hospitality/Restaurant/Gaming reports.
- Added profile gates for Store, Operations/Inventory, Manufacturing, Projects, Restaurant, Gaming and Hospitality destinations. Shared Operations parties uses profile allow-list projects/operations/inventory. Vertical report pages continue to require a server-resolved active branch.
- Updated NavigationTargetRegistryTest to use a real retail profile for retail destinations and to assert unsupported Restaurant/Manufacturing/Projects pages are omitted. Added checks for new route destinations.
- The ApplicationCapabilityContextProvider automatically publishes the updated allowed page keys and labels (up to 100) to the current scoped conversation. No signed URL, internal route parameter, DB id, permission internals or membership data enters the model prompt.

### Exact-head CI
- Current code/test SHA at last polling: `040adbcee85b9e369c260a52017f8fd4c521fcee`.
- Tests workflow `50190465830`: pending.
- Security audit `50190465846`: pending.
- MySQL 8.4 workflow `50190465841`: in progress; still executing its database validation stage. No pass/fail conclusion yet.
- Do not treat preceding SHA CI as validation of this latest target-map change.

### Branch / PR state
- Feature branch is 293 commits ahead / 377 behind `development` at last compare; diverged. Current development SHA: `fac514adcd9efd83d06ef1cd3f821c55c0901e1f`.
- PR #166 remains Draft/open/unmerged; base SHA is still stale `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge or changes to development/main.

### Remaining
1. Confirm exact-head SQLite, MySQL 8.4, security and browser/static validation; fix only evidence-backed errors.
2. Validate real model context size against the configured Ollama context window before increasing tool payload further.
3. Continue the 131-page operation audit. Navigation map coverage is not operational coverage; financial posting, payroll approval/payment, fiscal credential/submission, secret rotation, external messaging, destructive actions and broad admin writes remain restricted pending dedicated risk controls.
4. Continue remaining bounded read and approved-write coverage through existing domain services, with negative cross-tenant/branch/role and stale-revision tests.

**Status:** the model now sees an expanded profile- and permission-filtered page map; operational coverage across all 131 page modules remains incomplete.


## Resume update — party directory read and CI root-cause repair (2026-12-18)

### Implemented
- Added `operations.party.directory.read` to `ActionsToolProvider`, backed by `SharedOperationsService::partyDirectoryData`, with search/type/status filters and bounded 20-record pagination.
- Definition permissions are profile-specific: `store.view` for retail, `projects.view` for contracting, and `operations.view` for supported operations/inventory profiles. The existing domain service rechecks the same permission, tenant/workspace membership and branch visibility.
- Model output is a strict allowlist: opaque `party_id` and `revision` selectors plus name, code, type and status. Phone, email, address and contact data are excluded. Prompt guidance says selectors are arguments only and must not be displayed.
- Integration test creates a supplier containing phone/email, verifies both values are absent from model output, and uses the returned selector for a purchase draft fixture. The party directory now supports explicit page selection up to 1,000 (20 rows per page).
- `ActionsToolProvider` now has 22 definitions (19 reads / 3 writes); aggregate source catalog is 82 keys / 57 writes.

### SQLite CI root cause and fix
- Previous exact-head test run for `040adbcee85b9e369c260a52017f8fd4c521fcee` failed: 1,275 tests, 10,215 assertions, 65 errors, 27 failures, 13 skipped.
- The shared root cause was a PHP parse error in `NavigationTargetRegistry.php`: the `workspace.operations_parties` row was missing its closing array bracket. This prevented registry/provider loading and cascaded into many unrelated AI/tool failures.
- Corrected the row; exact fix commit: `f16e4b19ecac6c656c645bc05389b017baab572f`.
- Previous MySQL full-suite run was cancelled, but its latest migration rollback/reapply step completed successfully. Previous security audit had succeeded. New exact-head CI must revalidate all code after this fix and the party-directory tranche.

### Latest branch / CI snapshot
- Feature branch comparison: 305 ahead / 382 behind `development`; latest development SHA `62a69a2190423e3609352297ee76c9794338b092`.
- PR #166 remains Draft/open/unmerged with stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge; no development/main changes.
- At the time of this checkpoint, the latest fix SHA had `Real Laravel AI browser and approval lifecycle` and `Dependency vulnerability audit` queued. Tests/MySQL conclusions for the latest head are not yet available.

### Remaining
1. Confirm exact-head SQLite, MySQL 8.4, security, quality and browser/AI lifecycle checks. Diagnose failures from logs; do not infer success from earlier commits.
2. Continue page-by-page operation audit across all 131 React modules. The 85-target navigation map and current read/write tools are not full application coverage.
3. Continue Store, accounting, payroll, tax, admin/Growth, integrations and vertical workflows. Keep payments/posting, fiscal credentials/submission, payroll payments, external messaging, destructive actions and secret changes behind explicit controls.
4. Verify real model-context token consumption against configured Ollama context before increasing tool payload further.

**Status:** safe party directory read added; NavigationTargetRegistry parse error fixed; exact-head CI pending; full application operation coverage remains incomplete.


## Resume update — navigation integration regression repair (2026-12-18)

### Verified state
- Work branch: \`feature/flame-full-application-intelligence\`.
- PR #166 remains Draft/open/unmerged; no merge or rebase performed.
- \`development\` and \`main\` were not modified by this workstream.
- Previous tested candidate: \`f16e4b19ecac6c656c645bc05389b017baab572f\`.
- Previous exact-candidate CI: security audit **success**; real Laravel AI browser/approval lifecycle **success**; SQLite full suite **failed**; MySQL 8.4 was still in progress at last poll.
- SQLite reported 1,275 tests, 11,259 assertions, 1 error, 1 failure, 13 skipped.

### Diagnosed test failure
- Failing test: \`NavigationTargetRegistryTest::test_workspace_chat_emits_and_restores_a_registered_navigation_target\`.
- It created a bare business Workspace without an active Store profile, then expected the profile-gated \`workspace.store\` navigation target to be available.
- The server correctly rejected the preview. The fixture was testing navigation stream persistence, not Store profile access.
- Fixed the test to use the universally authorized \`dashboard\` target. Store profile gating remains unchanged and is covered by the dedicated profile/navigation tests.
- Fix commit: \`71d05af28ca9b1d8c2bae99e5cd18fa9ffeb4866\`.

### Latest validation required
- The fix is a test-only change. All CI checks must be rerun against the new exact branch HEAD.
- Do not claim SQLite, MySQL, browser, security or static checks are green until the corresponding latest-head jobs complete successfully.
- The earlier browser lifecycle success applies to the prior candidate only; rerun on the latest head.

### Next actions
1. Poll the new exact-head tests, MySQL 8.4, security and browser/action-lifecycle workflows.
2. Inspect and repair only failures evidenced by latest logs.
3. Continue the page-operation audit. The 131-page inventory is a baseline; navigation destinations and read-only tools do not establish full operation coverage.
4. Keep model context bounded to authorized page maps and registered tools. Verify runtime token/context fit before expanding definitions further.
5. Keep PR #166 Draft/unmerged. Do not merge, rebase or change \`development\`/\`main\` without explicit authorization.

**Status:** one profile-fixture regression corrected; latest-head CI pending; full application read/write coverage remains incomplete.


## Resume update — latest branch audit and order-detail coverage (2026-12-18)

### Latest observed GitHub state
- PR #166 head at this check: \`9b668d7259e15c336a110fd55034337632e87518\`.
- PR #166 remains Draft/open/unmerged and still targets the older base \`0339f608ea3055254128e7008210a1311838a14d\`.
- Current \`development\` head at comparison: \`0d380039c9049e5cabeafcb65cf4c86e3da3a961\`; feature branch is 321 commits ahead / 387 behind and is divergent.
- \`main\` was last observed at \`0339f608ea3055254128e7008210a1311838a14d\`; no write to \`main\` or \`development\` was performed.
- Do not rebase or merge the divergent branch without explicit authorization.

### Recent model-intelligence improvements retained on the branch
- The model-facing catalog defaults to 128 definitions / 96,000 bytes, with an observable notice when a configured limit omits definitions.
- Sequential read budget is five per turn; prompt contract requires one tool call per response and waiting for its result.
- ApplicationCapabilityContextProvider contributes the authorized current-scope page map and non-sensitive Workspace metadata. Private and Workspace scopes are isolated; page discovery does not grant data or write access.
- Store order summaries omit internal order IDs; bounded order-item detail is being added through the latest branch commits and remains subject to privacy/authorization tests.
- ActionsToolProvider currently contains 23 literal tool definitions. Other provider definitions are distributed across Shared Operations, Payroll, Loyalty, Project Accounting, Manufacturing, vertical read, private finance, Forms and Navigation. Do not equate this count with full application coverage.

### CI for latest observed head \`9b668d7259e15c336a110fd55034337632e87518\`
- Tests workflow \`50192048468\`: pending.
- MySQL 8.4 workflow \`50192048378\`: in progress.
- Security audit \`50192048415\`: pending.
- A previous SQLite candidate exposed one navigation test fixture error: a bare Workspace was asked to navigate to a profile-gated Store page. The test was corrected to use the universally authorized dashboard target; this is a test-only adjustment and does not weaken Store profile authorization.
- Prior real Laravel AI browser/approval lifecycle succeeded on an earlier candidate only. It must be rerun or confirmed for the latest head.
- Do not mark the latest branch fully green until exact-head SQLite, MySQL, security, static/frontend and browser/action lifecycle checks pass.

### Remaining work
1. Poll the exact-head CI for \`9b668d7259e15c336a110fd55034337632e87518\`; inspect actual failure logs and fix only evidenced failures.
2. Continue the 131-page operation audit. Navigation discovery and a larger tool catalog do not equal complete read/write coverage.
3. Map each remaining page operation to its controller, service, FormRequest, policy and permission. Add bounded read tools or preview/approval writes only when real domain services and authorization can be proven.
4. Keep high-impact payments, accounting posting, payroll payments, tax submission/credentials, destructive actions, secret changes and external messaging behind explicit approval or human-only boundaries.
5. Verify the 96 KB definition budget against the real configured model context window before increasing it further.
6. Keep PR #166 Draft/unmerged and leave \`development\`/\`main\` untouched until explicit authorization.

**Status:** broader model catalog and authorized page context are implemented; Store order detail is being expanded; latest exact-head CI is pending; full application operation coverage is not complete.


## Resume update — Store order lines and current CI (2026-12-18)

### New Store capability
- Added `store.order.items.read`, accepting an exact visible order number and kind (`sales`/`purchases`). It resolves the order only inside the current tenant/workspace and authorized warehouse branches.
- Output is capped at 100 lines and contains product name, SKU, unit, ordered quantity and returned quantity, plus visible order metadata. It excludes party identities/contact, unit prices, order totals, payment/financial account data and internal order IDs.
- Prompt flow is: `store.orders.read` to identify a visible order number, then `store.order.items.read` for the selected order. No guessing or internal-ID lookup is permitted.
- `ActionsToolProvider` now has 23 definitions (20 reads / 3 writes); aggregate static catalog is 83 keys / 57 writes.
- Store integration coverage checks both sales and purchases and asserts sensitive-field exclusion. Quantity assertions compare numeric values to remain compatible with SQLite/MySQL decimal formatting.

### Test fixture fixes after the last SQLite run
- Run `50191190686` on syntax-fixed SHA `f16e4b...`: 1,275 tests, 11,259 assertions, 1 error, 1 failure, 13 skipped. The syntax cascade was gone.
- Error cause: the >32-tool catalog test resolved `AiExtensionRegistry` before creating/binding its mocked trusted conversation. Fixed by assigning `$trustedContext` first.
- Failure cause: navigation chat test used a business Workspace without a persisted profile, so the profile filter correctly omitted the Store target. Fixed the test fixture to explicitly set `commercial.retail`; no authorization rule was weakened.
- The order-line feature and test fixes were added after those two fixture corrections. Latest code/test CI is running against `9b668d7259e15c336a110fd55034337632e87518`: tests pending, MySQL 8.4 in progress, security audit success. A separate browser validation on the preceding PromptComposer SHA `6f7ee15...` is still in progress.
- Earlier browser/API/Assistant4 accessibility and approval lifecycle completed successfully on syntax-fixed `f16e4b...`; dependency audit also succeeded. That run does not validate Store order-line changes.

### Branch / PR state
- Latest compare: 325 commits ahead / 387 behind `development`, current development SHA `0d380039c9049e5cabeafcb65cf4c86e3da3a961`.
- PR #166 remains Draft/open/unmerged with stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge; `development` and `main` untouched.

### Remaining
1. Confirm exact-head SQLite/MySQL/security/browser checks for the current tool and fixture changes.
2. Continue page-by-page operation audit for all 131 page modules; current navigation map is 85 destinations, not full operation coverage.
3. Measure real serialized tools+context against the configured Ollama context window before increasing payload further.
4. Continue remaining safe Store, accounting, payroll, tax, admin/Growth, integrations and vertical reads/actions. Keep posting, payments, refunds, settlement, fiscal credentials/submission, payroll payments, external messaging, destructive actions and secret changes behind explicit approval or human-only controls.

**Status:** Store order-line detail is implemented; two prior test fixture issues have been corrected; exact-head CI is pending/in progress; full application coverage remains incomplete.


## Resume update — reservation serializer audit and automation scope — 2026-12-18

### Current repository state at audit
- Work branch: `feature/flame-full-application-intelligence`.
- Feature HEAD before this documentation update: `494e704e6b53069cfd7651303109b9b4a9a9b932` (includes the serializer fix and strengthened regression test).
- PR #166 remains Draft/open/unmerged; base is `development`. No merge or rebase was performed.
- `development` HEAD at compare: `448d6145953ac89dce1e98fee4bfc4bf7ec1183b`; feature branch is 347 commits ahead / 389 behind and remains divergent.
- `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`; no write to `main` or `development` was performed.

### Implemented in this resume
- Audited the Restaurant/Gaming reservation read path against the actual `RestaurantService::reservationsData` row shape.
- Found and removed an unreachable duplicate Restaurant reservation match arm. The first duplicate expected camelCase properties; the active database service returns snake_case fields. This meant the detail read could omit important reservation attributes even though privacy checks passed.
- Strengthened `VerticalOperationsReadToolTest` to assert expected party size, non-empty reservation start time and status presence, while retaining checks that guest/player identity and contact values never enter model output.
- Updated `docs/flame/OPERATION_COVERAGE_MATRIX.md` with the defect, correction and exact-head validation requirement.

### Files changed in this resume
- `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
- `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- This checkpoint.

### CI observations
- Workflow runs triggered around intermediate commits were cancelled when the branch advanced; they are not passing results.
- Security audit completed successfully for an earlier workflow candidate `be72103c1ac7ec6cc38690eeb37b49e985c7a284`, not the current feature HEAD.
- Tests and MySQL jobs on that candidate were still queued/in progress when checked. A browser validation was running on an earlier SHA `19ed9970abe58a4e0de61f91f9ed3a86ad5f945c`.
- The current serializer fix and new assertions still require exact-head SQLite, MySQL, security and browser/action-lifecycle validation. No local WAMP run has been performed.

### Autonomy and remaining implementation
- The model currently receives permission/profile-filtered tool definitions and authorized page destinations; navigation alone is not data or action access.
- Read-only orchestration supports up to five sequential calls, with repeated-call protection and bounded result sizes. Writes currently produce a server-validated preview and require the existing approval lifecycle; they do not silently execute.
- Continue building multi-step task orchestration on top of registered domain tools, preserving per-step authorization, idempotency, audit and failure handling. Do not introduce arbitrary SQL, shell, unrestricted route dispatch or model-held credentials.
- Continue the 131-page audit: map every page's actual route/controller, read data, UI actions, service methods, FormRequests, policies/permissions, tenant/workspace/branch scope, sensitivity, approval, revision/idempotency and tests. Mark unsupported or human-only operations honestly.
- Low-risk reversible actions may be considered for policy-configured automation only after explicit workspace-owner opt-in, deterministic rollback/idempotency and audit tests. Payments, accounting posting, payroll approval/payment, tax submission/credentials, secrets, external messaging, destructive actions and broad admin writes remain explicit-confirmation or human-only.
- Measure actual serialized model context/tool definitions against the configured Ollama context window before increasing catalog limits.

**Status:** reservation serializer defect fixed and regression assertions added; exact-head CI pending; the 131-page audit and full multi-step workflow orchestration remain incomplete. Keep PR #166 Draft/unmerged and do not touch `development` or `main` without explicit authorization.


## Continued implementation — manufacturing detail and cash-shift intelligence — 2026-12-18

### Authoritative Git state
- Work branch: `feature/flame-full-application-intelligence`.
- Feature HEAD before this checkpoint update: `51dab7ef57ea6c35283e94f8229e147877e15701`.
- PR #166 remains open, Draft and unmerged, targeting `development`.
- `development` HEAD at audit: `261462efbf63765486eeaf095e019a996326e9f3`; feature branch is 366 commits ahead / 393 behind and remains divergent. Do not merge or rebase.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No write was made to `main` or `development`.

### New application capabilities
- Added `manufacturing.order.details.read`. The assistant must first resolve the exact order selector through `manufacturing.orders.read`; the existing `ManufacturingService::orderDetails` then rechecks workspace membership, manufacturing permission and branch visibility. The DTO is allowlisted and bounded to 50 material rows and 50 operation rows. It excludes operator identities, event history/IDs, costs, financial accounts, ledger links and WIP amounts.
- Added `operations.cash.shifts.read` for finance-authorized monitoring. It calls a dedicated `SharedOperationsService::cashShiftDirectoryData` read method (not the general pageData path, which also performs standard-unit initialization). The service rechecks active Tenant/Workspace membership, finance.view, profile applicability and branch visibility. It returns up to 20 status/timing rows only; cash balances, account IDs, operator identities and transaction details are omitted.
- Added feature tests for manufacturing detail read output/privacy/authorization and cash-shift read DTO/permissions. Tests have deliberately not been executed yet, per the user's instruction to defer test runs until the implementation phase is complete.
- Reconciled the navigation catalog against the actual registry: 75 Workspace targets + 11 private targets = 86. The 17 missing catalog rows were added. Page inventory remains 131 page modules (not 131 AI-complete pages).
- Updated Action Catalog, Operation Coverage Matrix and Page Capability Inventory. Current static catalog count is 86 distinct source-level tool keys / 57 writes; navigation count is 86 destinations.

### Files changed during this implementation tranche
- `app/Ai/Actions/Providers/ActionsToolProvider.php`
- `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
- `app/Services/Operations/SharedOperationsService.php`
- `tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php`
- `tests/Feature/Ai/Actions/OperationsCashShiftReadToolTest.php`
- `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
- `docs/flame/ACTION_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
- `docs/flame/ROUTE_CATALOG.md`
- This checkpoint.

### Test and CI policy for this continuation
- No local test command was run in this continuation, as requested; batch tests only after the remaining implementation/audit work is complete.
- GitHub Actions were triggered automatically by branch commits on exact SHA `51dab7ef57ea6c35283e94f8229e147877e15701`: tests pending, browser validation in progress, security audit in progress, MySQL in progress at last poll. These are not passing results.
- No local WAMP acceptance test was performed.

### Remaining implementation (not complete)
1. Continue auditing all 131 page modules against route/controller, domain service, FormRequest, policy/permission, tenant/workspace/branch scope, sensitive fields, revision/idempotency and tests.
2. Add bounded read capabilities for uncovered operational page families (including POS/cash operations, project detail, payroll/time-entry operational status and other vertical detail gaps) only through existing domain services and explicit field allowlists.
3. Expand safe write coverage using existing preview/approval/idempotency/audit lifecycle; keep posting, payments, payroll approval/payment, tax submission/credentials, external messaging, destructive changes, account security and secrets behind explicit human approval or human-only controls.
4. Design and implement persistent multi-step workflow orchestration with dependency state, per-step authorization, approval pauses, idempotency, audit, retry/failure and compensation semantics. Do not treat the current sequential read loop or single action-preview event as a complete workflow engine.
5. Keep all test execution until the end of the implementation pass, then run focused feature/unit tests, full SQLite suite, MySQL workflow, browser/action lifecycle and security checks; fix all failures and record exact outcomes.
6. Measure serialized tool definitions + prompt/context against the configured local model context window. Prepare local WAMP handoff only after the implementation and final verification pass.

**Status:** implementation continues; two additional scoped read capabilities and the navigation-catalog reconciliation are committed. Full 131-page operation coverage, persistent multi-step workflows and final test/acceptance pass are not complete. Keep PR #166 Draft/unmerged; do not merge/rebase or touch `development` / `main`.


## Continued implementation — project and payroll read coverage — 2026-12-18

### Current Git state
- Work branch: `feature/flame-full-application-intelligence`.
- Feature HEAD before this checkpoint update: `ed3c3ffb7313f9261b5f67539389e9c1a3b09f78`.
- PR #166 is open, Draft and unmerged, targeting `development`.
- `development` HEAD: `ee1599a8bda7ffff5099f5c3616cae3221efef3c`; compare is 378 commits ahead / 394 behind (diverged). No merge or rebase.
- `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`; no changes to `main` or `development`.

### New read capabilities in this tranche
- Added `projects.project.details.read`. It accepts a project selector from `projects.list.read`, delegates access to `ProjectAccountingService::dashboard`, and returns allowlisted project metadata, physical progress, schedule delay state and up to 50 WBS stage summaries. Financial values, partner contacts, documents and payment information are excluded.
- Added `workspace.payroll.time.entries.summary.read`. It delegates to `PayrollTimeEntryService::pageData`, which enforces `payroll.view` and branch scope, then aggregates at most 250 recent entries by type/status and total minutes. Employee names/codes/IDs, individual rows, notes and review notes are not returned.
- Added feature coverage to `ProjectListReadToolTest` for project detail output, financial-field exclusion and unauthorized access; added `PayrollTimeEntrySummaryReadToolTest` for aggregate-only output and permission denial.
- The current Action Catalog count is **88 distinct source-level tool keys / 57 writes**. `ActionsToolProvider` now has **27 definitions (24 reads / 3 writes)**. Navigation catalog has 86 destinations; page inventory still has 131 page modules.

### Files changed since the previous checkpoint tranche
- `app/Ai/Actions/Providers/ActionsToolProvider.php`
- `tests/Feature/Ai/Actions/ProjectListReadToolTest.php`
- `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`
- `docs/flame/ACTION_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
- This checkpoint.

### Validation policy and CI
- No local tests have been executed in this tranche; the user explicitly asked to defer test runs until implementation is complete.
- GitHub Actions triggered automatically on intermediate code SHA `5971b87f4f8a5fa86da0997daa02bfa7efac74e0`: security audit succeeded; tests were pending and MySQL was in progress at last poll. These runs do not cover the later docs-only commits and do not constitute a final test pass.
- Browser/action lifecycle and WAMP local acceptance still need final exact-head validation.

### Remaining implementation
1. Continue the 131-page operation audit, with specific remaining work across POS/cash movement, cheque/finance details, tax/fiscal-memory status, project contract/valuation reads, payroll employee-safe operational views, vertical restaurant/hospitality/gaming detail and integration/admin/growth surfaces.
2. Expand safe writes only through the existing domain services and action lifecycle; preserve explicit preview/approval, idempotency, authorization rechecks and audit. Do not silently auto-run payments, accounting posting, payroll approvals/payments, tax submissions, external messages, destructive changes, credential/security changes or secrets.
3. Implement persistent multi-step workflow orchestration with step dependencies, saved progress, approval pauses, per-step permission rechecks, idempotency, audit, retries, failure recovery and compensation. The existing five-call read loop and one-action-preview UI are not a complete workflow engine.
4. After implementation is complete, run the focused feature/unit tests, full SQLite suite, MySQL suite, browser/action lifecycle and security checks; fix all failures and record exact results. No tests were run manually in this tranche.
5. Measure serialized tool definitions and context against the configured local model context window, then prepare the WAMP local handoff.

**Status:** project and payroll read coverage expanded; tests added but intentionally deferred. Full page/operation coverage, persistent multi-step workflows and final verification remain incomplete. Keep PR #166 Draft/unmerged and leave `development` / `main` untouched.


## Continued implementation — bounded multi-action preview orchestration — 2026-12-18

### Current Git state
- Work branch: `feature/flame-full-application-intelligence`.
- Feature HEAD before this checkpoint update: `3a5770fa4a0830e36a29720d364fb0059baa7f54`.
- PR #166 remains open, Draft and unmerged, targeting `development`.
- `development` HEAD at audit: `6031fbb94d8248dbbee8f9f93d3ec3a065282dec`; feature is 397 commits ahead / 395 behind and remains divergent. Do not merge or rebase.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no write to `main` or `development`.

### Multi-action planning now implemented
- Added `AI_MAX_WRITE_PREVIEWS=3` (configurable; bounded to 1–3) separately from the five-call read-only budget.
- Orchestrator can now prepare up to three independent write previews in one assistant turn. Each preview is still a pending `AiActionRun` and requires its own explicit approval; no write is executed automatically.
- The model is explicitly told not to prepare dependent actions that need the result of a pending action. Those steps must wait until approval and execution. Form-draft and navigation handoffs are kept separate from a pending multi-preview response.
- ChatGateway accumulates all preview events, persists them as `metadata.action_previews`, preserves the first preview in the legacy `action_preview` field, and replays every preview on request retry. If generation is interrupted after previews were created, the prepared previews are finalized and preserved instead of becoming invisible orphaned pending actions.
- Frontend message types, stream handling, hydration and assistant message rendering now support multiple action preview cards.
- Chat action idempotency now includes tool key and canonical argument fingerprint, allowing distinct operations in the same request while keeping retries of the same operation idempotent.
- Added feature tests for two independent previews in one request, replay without duplicate creation or execution, and per-operation idempotency. Tests are intentionally not run yet.

### Files changed in this tranche
- `.env.example`
- `config/ai.php`
- `app/Ai/Actions/ActionLifecycleService.php`
- `app/Ai/Core/Orchestration/Orchestrator.php`
- `app/Ai/Core/Gateway/ChatGateway.php`
- `resources/js/lib/ai/types.ts`
- `resources/js/hooks/ai/use-ai-chat.ts`
- `resources/js/components/ai/assistant-message.tsx`
- `tests/Feature/Ai/Actions/ActionLifecycleTest.php`
- `tests/Feature/Ai/MultiActionPreviewOrchestrationTest.php`
- `docs/flame/ACTION_CATALOG.md`
- This checkpoint.

### Validation policy and CI
- No local tests or build commands have been run in this tranche, per instruction to defer testing until implementation is complete.
- GitHub Actions on exact code SHA `3a5770fa4a0830e36a29720d364fb0059baa7f54` were pending/in progress at last poll: tests pending, AI browser validation in progress, security audit in progress, MySQL in progress. No result is claimed as passed.
- Browser, TypeScript build, PHP syntax, SQLite/MySQL and security validation remain part of the final verification pass.

### Remaining implementation
1. Continue auditing all 131 page modules and their actual operations; current 86 navigation destinations and 88 static tool keys are not full page/operation coverage.
2. Add the remaining safe reads and writes for POS/cash operations, cheque/finance, tax/fiscal-memory, project contracts/valuations, payroll and other vertical detail gaps through existing authorized domain services.
3. Add persistent workflow state for dependent multi-step tasks: step graph, saved progress, approval pauses, post-execution result handoff, per-step authorization, retries, audit, failure recovery and safe compensation. The new multi-preview capability handles independent actions only; it is not yet a full persistent workflow engine.
4. Keep high-impact operations (payments, posting, payroll approvals/payments, tax submission/credentials, external messaging, destructive actions, account security and secrets) behind explicit human approval or human-only controls.
5. After implementation is complete, run focused feature/unit tests, full SQLite suite, MySQL suite, browser/action lifecycle, frontend build and security checks; fix all failures and record exact results.
6. Measure actual serialized model context/tool definitions against the configured local model context window and prepare WAMP handoff after final verification.

**Status:** independent multi-action preview planning and UI are implemented, with per-action approval preserved. Full 131-page operation coverage, dependent persistent workflow execution and final tests/acceptance remain incomplete. Keep PR #166 Draft/unmerged; leave `development` and `main` untouched.


## Continued implementation — cheque summary intelligence — 2026-12-18

### Current Git state
- Work branch: `feature/flame-full-application-intelligence`.
- Feature HEAD before this checkpoint update: `c6734f7ec404a5045e24b7eb71780d4fe8d9eb4e`.
- PR #166 remains open, Draft and unmerged, targeting `development`.
- `development` HEAD: `6031fbb94d8248dbbee8f9f93d3ec3a065282dec`; feature is 404 commits ahead / 395 behind and remains divergent.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase or writes to `development` / `main`.

### New capability
- Added `finance.cheques.summary.read` using `ChequeManagementService::pageData`, which enforces `cheques.view`, branch scope and restricted payroll-cheque visibility. The assistant receives only direction/status counts and due-date buckets from a maximum 25-record sample. Cheque numbers, bank/party names, account IDs, amounts, references, notes, cheque books and account lists are excluded.
- Added `ChequeSummaryReadToolTest` for aggregate-only output and permission denial. It has not been run.
- Static catalog is now **89 distinct source-level tool keys / 57 writes**; `ActionsToolProvider` has **28 definitions (25 reads / 3 writes)** after the new cheque summary read. Navigation registry remains 86 destinations; page inventory remains 131 modules.

### Files changed in this tranche
- `app/Ai/Actions/Providers/ActionsToolProvider.php`
- `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`
- `docs/flame/ACTION_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
- This checkpoint.

### Validation policy and CI
- No local tests or build commands have been run; final test execution remains deferred until the implementation pass is complete.
- GitHub Actions triggered on code SHA `c87c63d7a8d49fe83e36534aa6a8d91fb30e3b03`: tests pending, MySQL in progress, security audit in progress at last poll. These are not passing results and do not validate the later documentation-only commit.
- Final PHP/TypeScript checks, SQLite/MySQL tests, browser/action lifecycle and security validation remain outstanding.

### Remaining implementation
1. Continue the 131-page audit and expand remaining safe operations for POS/cash movements, tax/fiscal-memory, project contracts/valuations, payroll and other vertical detail gaps.
2. Add persistent workflow state for dependent multi-step tasks; current bounded multi-preview support covers independent actions only.
3. Keep sensitive and high-impact operations behind explicit approval/human-only controls.
4. After implementation is complete, run all focused and full test suites, MySQL, browser/action lifecycle, frontend build and security checks; fix all failures and record exact results.

**Status:** cheque summary coverage added; multi-preview orchestration remains limited to independent pending actions. Full page/operation coverage, dependent workflow engine and final verification are incomplete. Keep PR #166 Draft/unmerged and leave `development` / `main` untouched.


## Resume update — multi-preview interruption safety and current branch audit — 2026-12-18

### Current Git state
- Feature branch HEAD before this checkpoint update: `30e73016e4eb03c56c1e2b383c28ae59aaf5e0b9`.
- PR #166 remains open, Draft and unmerged, targeting `development`.
- `development` HEAD is now `339d9afdc349c51b066db2373754d598fe0132ea`; feature is 409 commits ahead / 396 behind and remains divergent.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase or writes to `development` / `main`.

### Additional hardening
- Multi-preview finalization now preserves already-created pending action previews when the stream is cancelled or interrupted, rather than leaving those action runs invisible. Replay emits every saved preview. The normal finalization path still requires the request to be active; cancellation preservation is limited to already-created previews.
- Action preview orchestration is documented in the Operation Coverage Matrix: up to three independent previews, explicit approval per action, dependent steps wait for approval/execution, per-action idempotency, replay and interruption recovery.
- The current catalog count is 89 distinct tool keys / 57 writes; ActionsToolProvider has 28 definitions (25 reads / 3 writes); navigation destinations 86; page modules 131.

### Files changed since the previous checkpoint update
- `app/Ai/Core/Gateway/ChatGateway.php`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- This checkpoint.

### Validation
- No local tests, PHP syntax checks, TypeScript build or browser tests have been run manually; all remain deferred until the implementation pass is complete.
- Latest automatically triggered workflow run on code SHA `0b09f7c282774702c99dd4fe366474b74cfc6990`: tests pending, browser validation in progress, MySQL in progress and security audit in progress at last poll. No pass is claimed, and the later docs-only head has no final exact-head validation yet.

### Remaining
- Complete the 131-page operation audit and fill remaining safe POS/cash, tax/fiscal, project contract/valuation, payroll and vertical read/write gaps.
- Build persistent dependent workflow state; the current multi-preview feature handles independent actions only.
- Keep high-impact operations behind explicit approval/human-only boundaries.
- Run all focused/full tests, SQLite/MySQL, browser/action lifecycle, frontend build and security checks only after implementation is complete.

**Status:** interruption-safe multi-preview support and cheque summaries are in place. Full application coverage and persistent dependent workflows are not complete. PR #166 remains Draft/unmerged; `development` and `main` remain untouched.


## Continued implementation — private settings navigation discovery — 2026-12-18

### Git state
- Work branch: `feature/flame-full-application-intelligence` (owner-authorized exception for this mission only).
- Feature HEAD before this checkpoint commit: `6b279c79b142af203e826575f90d189e404e783a`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No commits, merges, rebases, or writes were made to `development` or `main`.

### Implementation
- Added three exact private-account navigation targets: `personal.profile` → `profile.edit`, `personal.appearance` → `appearance.edit`, and `personal.security` → `security.edit`.
- These targets use the existing owner-verified, five-minute signed private-account gateway. The destination routes retain their own authentication and password-confirmation middleware.
- No AI tool was added for profile updates, password changes, session revocation, passkeys, credential handling, or account deletion. This tranche is navigation only.
- Added regression assertions for recurring transactions and the three settings destinations in `tests/Feature/Ai/NavigationTargetRegistryTest.php`.
- Updated `docs/flame/ROUTE_CATALOG.md` and `docs/flame/OPERATION_COVERAGE_MATRIX.md`: registered navigation count is now 89 (75 Workspace + 14 private-account destinations). The 131-page inventory is still not fully audited.

### Files changed
- `app/Ai/Knowledge/NavigationTargetRegistry.php`
- `tests/Feature/Ai/NavigationTargetRegistryTest.php`
- `docs/flame/ROUTE_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- This checkpoint.

### Validation
- No tests or build commands were run in this tranche, in keeping with the agreed final-verification phase.
- The new navigation regression assertions are pending execution. Route existence is verified from the checked-in route definitions for `profile.edit`, `appearance.edit` and `security.edit`; runtime route registration and signed-navigation behavior still require the test suite.

### Remaining
- Full page-by-page operation audit and safe read/write expansion across personal finance, business finance, POS/cash, tax, vertical modules, manufacturing, projects, payroll, Growth/admin and integrations.
- Persistent dependent workflow orchestration with saved step state, approval pauses, per-step authorization, idempotency, audit, retries and recovery.
- Final focused/full SQLite and MySQL tests, PHP/TypeScript quality checks, browser/action lifecycle and security checks.

**Status:** three additional private settings destinations are implemented and documented. Full application intelligence remains incomplete. Keep PR #166 Draft/unmerged; leave `development` and `main` untouched.


## Continued implementation — Hospitality folio status intelligence — 2026-12-18

### Git state
- Work branch: `feature/flame-full-application-intelligence` (owner-authorized exception for this mission only).
- Feature HEAD before this checkpoint commit: `e6fe5980417200e6d39b355307779675b44a8e33`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No writes, merges or rebases were made to `development` or `main`.

### Implementation
- Added Hospitality-only `folio_summary` to `vertical.records.read`.
- The new section groups the bounded stay sample by folio status and returns counts only. It does not expose guest identity, folio IDs, line items, balances, taxes, payments, ledger references or amounts.
- The existing active profile, Tenant/Workspace and branch resolution checks are reused. The response retains source-sample truncation metadata.
- Added a feature regression test for the section contract and absence of sensitive field names.

### Files changed
- `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
- `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- This checkpoint.

### Validation
- No tests or build commands were run in this implementation tranche; final verification remains deferred.
- The new test currently covers section availability, bounded output and sensitive-field exclusion with an empty fixture. A populated-folio aggregation fixture is still desirable before marking this capability verified.

### Remaining
- Full page-by-page operation audit and remaining safe reads/writes across finance, POS/cash, tax, personal finance, vertical operations, manufacturing, projects, payroll, Growth/admin and integrations.
- Persistent dependent workflow orchestration with durable step state, approval pauses, per-step authorization, idempotency, audit, retries and recovery.
- Final focused/full SQLite and MySQL tests, PHP/TypeScript quality checks, browser/action lifecycle and security checks.

**Status:** Hospitality folio status aggregation is implemented but not yet test-verified. Full application intelligence remains incomplete. Keep PR #166 Draft/unmerged; leave `development` and `main` untouched.


## Continued implementation — approved Restaurant menu item update — 2026-12-18

### Git state
- Work branch: `feature/flame-full-application-intelligence` (owner-authorized exception for this mission only).
- Feature HEAD before this checkpoint commit: `a37f69250d8e716ab0b50fbe374599f960f08e5d`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- No commits, merges, rebases or writes were made to `development` or `main`.

### Implementation
- Added `restaurant.menu_item.update` to `VerticalOperationsActionToolProvider`, requiring the Restaurant profile, `restaurant.manage`, strict item/category/name/price input, expected revision and the normal preview/approval lifecycle.
- Execution delegates to `RestaurantService::updateMenuEntity`; the action-specific idempotency key is passed to the existing append-only configuration event. The operation returns only an opaque record selector and safe name/status.
- `vertical.records.read` now returns model-only `selector_id`, `category_selector_id` and revision for menu items, plus `selector_id` and revision for categories. It still excludes financial transaction data and customer/guest data.
- Added a feature test covering the read-to-write selector handoff, preview non-mutation, explicit approval, revision increment and replay idempotency.
- Updated the action catalog and coverage matrix. Current source-level catalog count is 90 tool keys / 58 writes; navigation remains 89 destinations (75 Workspace + 14 private-account).

### Files changed
- `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`
- `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
- `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`
- `docs/flame/ACTION_CATALOG.md`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- `docs/flame/ROUTE_CATALOG.md` (source revision refreshed)
- This checkpoint.

### Validation
- No tests or build commands were run manually; final verification remains deferred.
- GitHub Actions for code SHA `26ad6b8b9d93e6d0649b15113beba6f84bdef856`: `security-audit` completed successfully; `tests` (full SQLite suite) and `operations-mysql` were still in progress at the latest poll. Earlier runs for intermediate commits were cancelled by newer pushes; cancelled runs are not passes.
- No exact-head pass is claimed. The latest documentation-only commits do not change the tested code SHA.

### Remaining
- Persistent dependent workflow orchestration with durable step state, approval pauses, per-step authorization, idempotency, audit, retries and recovery.
- Remaining page/operation gaps across personal finance, business finance, POS/cash, tax/fiscal, project contracts/valuations, payroll, manufacturing and vertical operations; sensitive external, legal, payment and security actions remain human-only unless a dedicated verified policy is built.
- Full page-by-page reconciliation of the 131-page inventory and final SQLite/MySQL, PHP/TypeScript, browser/action lifecycle and security verification.

**Status:** Restaurant menu item updates are implemented but awaiting exact-code CI. Full application intelligence remains incomplete. Keep PR #166 Draft/unmerged; leave `development` and `main` untouched.


### Latest CI poll — 2026-12-18
- Security dependency audit for code SHA `26ad6b8b9d93e6d0649b15113beba6f84bdef856`: **success**.
- Full SQLite test workflow for the same code SHA: **in progress**.
- MySQL 8.4 workflow for the same code SHA: **in progress**.
- PR #166 remains Draft/open/unmerged. Latest branch HEAD before this checkpoint update: `cf4a13f75c87b3b9d0bacff492316ead7b049604`.

## CI diagnosis and continuation — 2026-12-18

### Git state
- Work branch: feature/flame-full-application-intelligence.
- Latest code commit: 57637ec3eaaf09d8e7ecb9b160331bb02901a339 (restores the missing comma in the vertical action definition array after the prior provider edit).
- PR #166 remains open, Draft, unmerged, and targets development.
- Current development SHA: 7a35ebc4b59189116c30325769836e97612902ea; current main SHA: 0339f608ea3055254128e7008210a1311838a14d. Neither branch was changed.

### Exact-head CI results for 57637ec3eaaf09d8e7ecb9b160331bb02901a339
- security-audit: success.
- ai-browser-validation: success.
- Full SQLite test suite: failure, 1,287 tests / 11,313 assertions; 2 errors, 4 failures, 13 skipped.
- MySQL 8.4 full suite: failure, 1,280 passed, 6 failed, 1 skipped.
- Migration rollback/reapply portion of MySQL job completed successfully before the suite failure.

### Failure diagnosis
- Both database suites show failures in AI integration/test coverage: AiExtensionRegistryTest context resolution, chat action runtime call-count assertion, ManufacturingOrdersReadToolTest quantity expectation, store variant parent SKU expectation, and MultiActionPreviewOrchestrationTest streamed-response assertion. SQLite additionally reports LoyaltyReadToolProviderTest trusted-context resolution. The logs do not yet establish that these are caused by the latest vertical menu update; those tests exercise other providers/flows. Do not mask failures by weakening authorization, privacy, or idempotency guarantees.
- The MySQL run additionally reports the same AI test failures; schema rollback/reapply itself passed.
- restaurant.menu_item.update and the read selector handoff are implemented, but exact-head CI is red, so this feature is not verified.

### Next work
- Reproduce and isolate the failing tests, distinguishing stale test fixtures from actual runtime regressions. Repair root causes and add focused tests; preserve strict trusted-context checks and privacy-safe output.
- Then implement the persistent dependent-workflow engine: workflow parent/step persistence, sequential execution, step-scoped approval via existing AiActionRun, per-step authorization and scope revalidation, idempotency, append-only events, bounded retries/recovery, and cancellation. No automatic execution of a later write step before the prior step is completed and explicitly approved.
- Continue page/operation reconciliation of the 131-page inventory; final full SQLite/MySQL, frontend, browser and security validation remains outstanding.

**Status:** Not ready for merge. Keep PR #166 Draft/unmerged; leave development and main untouched.

## Test-fixture correction tranche — 2026-12-18

### Changes after the CI diagnosis
- Updated FakeAiRuntime so configured tool chunks are consumed once; browser QA tool-call fixture is also one-shot. This prevents a test double from replaying the same model tool call forever after the orchestrator correctly requests a final assistant response.
- Updated ActionLifecycleTest to expect the final assistant generation after a write preview.
- Corrected ManufacturingOrdersReadToolTest material demand expectation to reflect planned production quantity multiplied by the BOM requirement.
- Updated Store order-line test to compare the reported SKU with the persisted parent product SKU; the domain service assigns its own SKU rather than honoring the fixture's proposed literal.
- Added the active tenant/workspace session to MultiActionPreviewOrchestrationTest so the request passes the same authenticated context checks as production.
- Reset the AiExtensionRegistry singleton after replacing ConversationAccess in the registry unit-test fixture.
- Reconciled navigation counts in the operation matrix and page inventory to 89 total destinations (75 Workspace + 14 private-account).

### Changed files in this tranche
- tests/Support/FakeAiRuntime.php
- tests/Feature/Ai/Actions/ActionLifecycleTest.php
- tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php
- tests/Feature/Ai/Extensions/ToolProviderIntegrationTest.php
- tests/Feature/Ai/MultiActionPreviewOrchestrationTest.php
- tests/Unit/Ai/AiExtensionRegistryTest.php
- docs/flame/OPERATION_COVERAGE_MATRIX.md
- docs/flame/PAGE_CAPABILITY_INVENTORY.md
- This checkpoint.

### Validation
- The exact-head test workflow for code SHA 6fdbb2298aa40d0ac13f9f2c9f58990c94720a54 is pending/queued at the latest poll.
- The exact-head MySQL 8.4 workflow for that code SHA is in progress at the migrations stage; no pass is claimed yet.
- Security audit for that code SHA completed successfully.
- The LoyaltyReadToolProviderTest failure is not yet resolved; further diagnosis is required. The earlier red run also exposed a multi-action chat request context issue; the session fixture correction is awaiting CI.
- No final verification or merge-readiness claim is made.

### Current Git state
- Latest branch HEAD before this checkpoint commit: a232a40fdb273ad2a0de6b2c102ee46e1e89699e.
- PR #166 remains open, Draft, unmerged, and targets development.
- development and main remain untouched.

### Next implementation
- Re-run focused CI and isolate remaining Loyalty read authorization/context failure. Confirm all test fixture corrections on both SQLite and MySQL.
- Continue with persistent dependent workflow orchestration only after the current lifecycle contract and tests are green: durable workflow and step records, sequential dependency resolution, existing action-level approval for each write, authorization/scope revalidation at every step, idempotency, append-only audit events, bounded recovery/retry and cancellation.
- Continue page-by-page reconciliation of all 131 page modules; financial posting, tax submission, credentials, security and external side effects remain human-only unless a purpose-built safe policy is established.

**Status:** Still not ready for merge. Keep PR #166 Draft/unmerged; leave development and main untouched.

## Branch synchronization observation — 2026-12-18
- The remote development branch advanced independently to 9ca87375953d177120825b1f7e94464b02a92108 while this feature branch remained at 9300c6db9319327bee1d536843eed9904ba505e7. This was not caused by this work; no write was made to development.
- Current comparison: feature is 440 commits ahead and 403 behind development; merge base remains 0339f608ea3055254128e7008210a1311838a14d. Branches are divergent.
- Do not merge, rebase, or cherry-pick automatically. Preserve the feature branch as-is and reconcile the divergence only under a separately approved integration plan.
- PR #166 remains open/Draft/unmerged and targets development. main remains at 0339f608ea3055254128e7008210a1311838a14d.
- CI runs 50201116183 (SQLite) and 50201116198 (MySQL 8.4) for code SHA 6fdbb2298aa40d0ac13f9f2c9f58990c94720a54 were still in progress at the latest poll; security audit for that SHA succeeded.


## CI failure isolation — 2026-12-18

### Exact results for code SHA `6fdbb2298aa40d0ac13f9f2c9f58990c94720a54`
- Security audit: success.
- SQLite full suite: failure, 1,287 tests / 11,424 assertions; 2 errors and 13 skipped. Remaining errors: `AiExtensionRegistryTest::test_tool_catalog_can_expose_more_than_thirty_two_registered_capabilities` (trusted conversation context rejected at `ConversationAccess::findFor`) and `LoyaltyReadToolProviderTest::test_loyalty_overview_reads_program_and_aggregates_without_member_identity` (domain preview wrapped as `tool_preview_failed`).
- MySQL 8.4 full suite: failure, 1,284 passed, 2 failed, 1 skipped; same two AI test failures. Migration rollback/reapply completed successfully.
- Browser validation and gated live tests were skipped by workflow conditions; no pass is claimed for them.

### Diagnostic test changes
- The registry unit-test fixture now injects an `AiExtensionRegistry` constructed with the exact mocked `ConversationAccess`, avoiding reliance on container singleton invalidation order.
- The Loyalty feature test now calls `LoyaltyService::assistantOverview` directly before the registry wrapper. This exposes any underlying domain/schema exception at its source on the next CI run instead of hiding it behind the stable `tool_preview_failed` runtime code. This is a read-only diagnostic assertion path.

### Current repository state
- Work branch: `feature/flame-full-application-intelligence`.
- Feature HEAD before these diagnostic commits: `9148c47dcbe07ee47cca347e4bbf32d65e292c20`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- `development` advanced independently; the latest compare reports the feature branch as diverged (441 ahead / 408 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`). Do not merge, rebase or cherry-pick automatically.
- `main` remains at `0339f608ea3055254128e7008210a1311838a14d` in this audit. No writes were made to `development` or `main`.

### Next
1. Run CI for the diagnostic test commits; resolve both remaining test errors without weakening trusted-context validation or data privacy.
2. Implement durable dependent workflow parent/step persistence only after action lifecycle behavior and CI are stable. Each step must pause for its own approval, revalidate workspace/tenant/permissions, use idempotency and append-only audit events, and support bounded recovery/cancellation.
3. Continue the 131-page operation audit and then run full SQLite/MySQL, PHP/TypeScript, browser/action lifecycle and security verification.

**Status:** Not ready for merge. Keep PR #166 Draft/unmerged and leave `development` / `main` untouched.


## Follow-up CI diagnostics and loyalty query correction — 2026-12-18

### Changes
- Made the registry unit fixture deterministic by binding the test's `AiExtensionRegistry` directly to its mocked `ConversationAccess`, then relaxed only the mock argument matcher; production trusted-context validation is unchanged.
- Added a direct, read-only `LoyaltyService::assistantOverview` invocation in the feature test to surface domain exceptions without the registry wrapper.
- Corrected the loyalty tier-distribution aggregate query to qualify `loyalty_memberships.tenant_id` and `loyalty_memberships.workspace_id` before joining `loyalty_tiers`, avoiding ambiguous scoped column references on SQLite/MySQL.

### Changed files
- `tests/Unit/Ai/AiExtensionRegistryTest.php`
- `tests/Feature/Ai/Extensions/LoyaltyReadToolProviderTest.php`
- `app/Services/Loyalty/LoyaltyService.php`
- This checkpoint.

### Validation in progress
- Previous diagnostic CI for SHA `9b94c78f428b077ba27b00ec69a31df527df5205`: security audit passed; MySQL 8.4 still in progress at last poll; SQLite test run was cancelled by the subsequent push and is not a pass.
- Latest code SHA `a927472a2b70589d8a11789c116602dc8ec41ad1` has new workflows pending/in progress: tests run `50202132729` was cancelled due to the next push; MySQL run `50202132732` pending; security audit run `50202132748` in progress. No full-suite pass is claimed.
- No local test/build/browser run has been executed in this session.

### Git state
- Feature branch HEAD: `a927472a2b70589d8a11789c116602dc8ec41ad1`.
- PR #166: open, Draft, unmerged, target `development`.
- Latest `development` HEAD observed: `dab0ab3f738f8062fab452582ac8fd0beab4a553`; it continues advancing independently.
- Latest `main` HEAD observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare status: `diverged`, 446 ahead / 411 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase/cherry-pick or writes to `development` / `main`.

### Next
1. Poll the current CI runs and inspect exact failing logs; do not mask authorization or privacy regressions.
2. Once the action lifecycle tests are green, implement durable sequential workflow parent/step state with per-step approvals, scope revalidation, idempotency, append-only audit, bounded recovery and cancellation.
3. Continue the 131-page operation audit and perform full final verification after implementation.

**Status:** The two prior test failures have targeted fixes, but these fixes are not yet CI-verified. Persistent dependent workflows and full application coverage remain incomplete. Keep PR #166 Draft/unmerged; leave `development` and `main` untouched.


## Navigation inventory reconciliation and loyalty regression coverage — 2026-12-18

### Changes
- Reconciled stale navigation counts in `docs/flame/OPERATION_COVERAGE_MATRIX.md`: 89 total destinations = 75 Workspace + 14 private-account. Replaced the obsolete 86/11 references.
- Updated `docs/flame/PAGE_CAPABILITY_INVENTORY.md` to distinguish the 89 registered navigation destinations from the 131-page inventory; page navigation is not a claim of full page or operation integration.
- Strengthened `LoyaltyReadToolProviderTest` to assign the fixture membership to its created tier and assert the populated tier-distribution aggregate. This exercises the joined query path rather than merely calling the service with an unassigned member.

### Changed files in this tranche
- `tests/Feature/Ai/Extensions/LoyaltyReadToolProviderTest.php`
- `docs/flame/OPERATION_COVERAGE_MATRIX.md`
- `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
- This checkpoint.

### CI status
- CI run `50202137954` (SQLite) and `50202137967` (MySQL 8.4) for code SHA `a927472a2b70589d8a11789c116602dc8ec41ad1` were cancelled by subsequent pushes before completion; neither is a pass or a definitive test failure.
- Security audit for SHA `a927472a2b70589d8a11789c116602dc8ec41ad1` succeeded.
- The populated-tier assertion was committed after those runs began and is not yet CI-verified. A new exact-head CI run is required after this tranche is checkpointed.
- Workflow logs for in-progress/cancelled jobs were not available from the GitHub log endpoint at poll time; no unobserved test result is inferred.

### Current Git state
- Work branch: `feature/flame-full-application-intelligence`.
- PR #166 remains open, Draft, unmerged, and targets `development`.
- Latest compare: `diverged`, 451 ahead / 413 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d` at last observation; no writes to `main` or `development`.
- No merge, rebase or cherry-pick was performed.

### Next
1. Trigger and complete exact-head SQLite/MySQL and security workflows; inspect the full suite logs for the two previously failing tests and the strengthened loyalty aggregate assertion.
2. If the action lifecycle baseline is green, proceed with durable sequential workflow parent/step persistence, ensuring each write has its own explicit approval and every step revalidates tenant/workspace/branch scope and permission.
3. Continue page-by-page reconciliation of all 131 pages; keep finance posting, payroll PII, tax submissions, credential/security changes and external side effects human-only.

**Status:** Not ready for merge. Persistent dependent workflow orchestration, 131-page audit and final verification remain incomplete. Keep PR #166 Draft/unmerged; leave `development` and `main` untouched.


## Latest continuation checkpoint — sequential workflows and project reads — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`.
- Feature source HEAD before this checkpoint commit: `c028dfef72fc9cc00237281d3201085cc73145d2`.
- Current `development` observed: `d41b1e37acb6deb693ea607923c74f790ad33976`.
- Current `main` observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: diverged, 816 commits ahead / 525 behind; merge base remains `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase or cherry-pick.
- PR #166: OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Project Accounting reads added in the preceding tranche: `projects.wbs.read` and `projects.progress.report.details.read`, with strict service-scoped output. Prior CI diagnostics on SHA `505272b88bd759a943bedf4daaa8e67b28e9e49f` identified three missing test imports and one test expectation missing `finance.manage`; these were corrected in the later test source. Earlier SQLite/MySQL suite results apply only to that prior SHA and do not validate current source.
- Sequential workflow implementation now includes: `ai_action_workflows`, `ai_action_workflow_steps`, `ai_action_workflow_events`; encrypted step arguments/bindings/results; event append-only model behavior and restrictive event FKs; scoped 2–8 step plan validation; typed required-scalar dependencies from earlier completed steps; individual ActionLifecycleService preview/approval/execution for every child step; durable parent ID bound to the parent action public ID; GET/status, approve, execute and cancel endpoints; Flame chat step UI and reload recovery.
- Workflow concurrency hardening: row-locked current-step preparation, execution state revalidation, serialized cancellation, stale completion protection, and interrupted-step reconciliation. Cancelled/expired child actions cannot be silently retried; workflow cancellation stops only future steps and does not reverse completed business effects.
- Added regression test `tests/Feature/Ai/Actions/WorkflowSequenceLifecycleTest.php` covering dependent project-create → daily-log flow, individual approval, binding of project_id, parent idempotency, scope isolation, invalid read-tool/binding rejection and cancel semantics.
- Updated `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, and the local testing checklist with the workflow capability and boundaries.
- No tests, builds, browser/API runs, migration rollbacks, static analysis or local WAMP acceptance were run in this tranche, intentionally deferred until all development is complete. Any `[skip ci]` commits in this continuation deliberately defer automatic workflows; no pass is claimed.
- Changed implementation/test files in this continuation: `database/migrations/2026_12_18_190000_create_ai_action_workflow_tables.php`, `app/Ai/Actions/Models/AiActionWorkflow.php`, `AiActionWorkflowStep.php`, `AiActionWorkflowEvent.php`, `app/Ai/Actions/AiActionWorkflowService.php`, `app/Ai/Actions/Providers/WorkflowSequenceToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, `app/Http/Controllers/Ai/Actions/WorkflowController.php`, `routes/ai/actions.php`, `resources/js/lib/ai/types.ts`, `resources/js/lib/ai/client.ts`, `resources/js/hooks/ai/use-ai-chat.ts`, `resources/js/components/ai/action-preview-card.tsx`, `workflow-sequence-card.tsx`, and `tests/Feature/Ai/Actions/WorkflowSequenceLifecycleTest.php`.
- Remaining work: continue operational capability coverage across the 131 mapped page modules; reconcile static tool counts and runtime route list; add any remaining safe read/draft workflows and authorization/privacy regressions. After implementation, run one complete exact-head matrix: SQLite PHPUnit, MySQL 8.4 PHPUnit, migration rollback/reapply, Pint/PHP static quality, OpenAPI lint, frontend contracts/typecheck/build, browser/API/accessibility, and security dependency checks. Then keep PR #166 Draft/unmerged for owner-side WAMP acceptance.
- Protected branches `development` and `main` were not written.

 
## Retry safety clarification — 2026-12-18

- Workflow retry is now limited to a child preview failure that has no persisted child action. A child action that is failed, cancelled or expired cannot be re-executed from the old snapshot; the user must prepare a new workflow for a new attempt.
- The current-step API exposes `can_retry` only for the no-child-action preview-failure case; the Flame UI already consumes this server flag.
- Manufacturing reference selector read and its regression test were added in the preceding tranche. The integration test checks selector matching independent of result ordering and verifies tenant/branch/internal balance/costing/finance fields are absent. Tests remain deferred; no pass is claimed.
- Full final validation remains deferred until all 131-page operation coverage and documentation reconciliation are complete.


## Manufacturing reference selectors and workflow retry safety — 2026-12-18

- Current work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `2aab34ee692a46a10a9e3fcd072b5f0168760e23`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Branch comparison at checkpoint: `diverged`, 820 ahead / 525 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch observations: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to either protected branch.
- Added the read-only `manufacturing.reference_data.read` tool. It reuses `ManufacturingService::pageData` and returns bounded active products, accessible warehouses, work centers, work stations and BOM headers with model-only selectors. Output excludes tenant/workspace/branch identifiers, inventory balances, costing, financial accounts, ledger mappings, capacity override internals and employee details. Rows without valid product unit selectors are not exposed; each section is capped at 50.
- Added a feature regression test for selector accuracy across a product, warehouse, work center, station and approved BOM, order-independent selector matching, and output minimization. Added non-member denial coverage. PromptComposer, Action Catalog, Operation Matrix, Page Inventory and local testing documentation were updated.
- Tightened workflow retry semantics: a step can be prepared again only when a preview failed before creating a child action. Existing child actions that are failed, cancelled or expired cannot be retried under the old snapshot/idempotency key; a new workflow is required.
- Prior Project Accounting and sequential workflow regression tests remain authored but unexecuted. All tests, migrations, static checks, frontend builds, browser/API validation and security suite remain intentionally deferred to the single final verification phase. No current-head test pass is claimed.
- Remaining implementation: finish the safe operation audit over the 131 mapped page modules, reconcile model-facing catalog/route coverage, and document excluded human-only operations. Then run one final exact-HEAD full matrix (SQLite and MySQL 8.4 suites, migration rollback/reapply, Pint/PHP checks, OpenAPI, frontend/type/contract/build, browser/API/accessibility and dependency security). Owner-side WAMP acceptance remains after that phase.


## Workflow dependency validation and manufacturing-reference continuation — 2026-12-18

- Branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `9920235cae51b31f4fb859810c8d8e3f672eaf8b`.
- PR #166 remains OPEN / Draft / unmerged, target `development`.
- Branch comparison: `diverged`, 824 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- Sequential workflow hardening: data bindings can populate only required child input properties, and only from required scalar outputs of an earlier completed step with a compatible type. Optional child arguments cannot be filled through workflow bindings.
- Added workflow regression assertions for rejection of optional binding targets, encrypted-at-rest child arguments and append-only workflow audit events. Existing lifecycle coverage still checks dependent project creation → daily-log creation, separate approvals, cancellation without reversing completed effects, idempotent parent execution and scope isolation.
- Manufacturing reference selector read and its regression test remain in place. The reference directory is bounded and excludes inventory balances, finance, costing, branch IDs, internal tenant/workspace identifiers and staff details. Production-order write capability remains governed by the currently registered action catalog; the reader itself does not grant create/reserve/schedule/issue/post operations.
- Tests have not been run, as requested; no full-suite, migration, static, build, browser or security result is claimed for current HEAD. Commits in this tranche use `[skip ci]` to defer validation to the consolidated final phase.
- Next: continue auditing mapped page operations for safe, domain-backed read/draft/update coverage; keep settlement, posting, payroll PII, tax filing, credentials/security, external effects, publish, bulk and destructive operations under dedicated human gates. After implementation completes, run the exact-HEAD full test and security matrix, then keep PR Draft/unmerged for local WAMP acceptance.


## Project progress report detail read and current continuation — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `9798b69ceb46900f2249d39307cc4f995bd42b24`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. No merge/rebase/cherry-pick.
- Latest comparison: `diverged`, 826 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed.
- Added `projects.progress.report.details.read` in ActionsToolProvider and a scoped `ProjectAccountingService::assistantProgressReportDetails` service method. It requires the exact project and report selectors from existing authorized reads, reuses project branch visibility, validates report ownership, caps stage detail at 50 rows, omits submitter/approver IDs and tenant/workspace ownership values, and includes financial progress only with `finance.view`.
- Added a regression assertion to the existing Project Accounting lifecycle feature test for stage-level readback, the financial permission path and output minimization. PromptComposer, operation coverage and page inventory were updated.
- Workflow sequence validation now requires dependency bindings to target required child inputs only; a regression test rejects a binding to the optional `workforce_count` input. Workflow tests also assert encrypted child arguments and append-only event behavior.
- Manufacturing reference selector read and its branch/member/privacy regression coverage remain in place.
- Tests, migrations, static checks, browser/API, frontend builds and security workflows remain deliberately deferred. No current-head verification pass is claimed.
- Remaining implementation is the safe page/operation audit across 131 mapped modules, with explicit human-only exclusions retained. Final exact-head verification (SQLite, MySQL 8.4, migration rollback/reapply, Pint/PHP, OpenAPI, frontend/type/build, browser/API/accessibility and dependency security) is one consolidated phase after implementation completion. PR #166 stays Draft/unmerged for local WAMP acceptance.


## Project progress report stage-detail reader — 2026-12-18

- Added `projects.progress.report.details.read` to the registered read catalog. It accepts a project and report selector already obtained from authorized project reads, reuses the Project Accounting service's tenant/workspace/branch visibility checks, validates that the report belongs to the project, and returns at most 50 stage items.
- Financial progress is included only with `finance.view`; submitter/approver identities and internal tenant/workspace IDs are excluded. The detail endpoint queries only the selected report rather than loading the full project dashboard.
- Added regression assertions for stage details, financial output and minimized fields, plus denial for a user without tenant membership. No tests have been executed; this remains pending the single final verification phase.


## Workflow interruption recovery regression and Project Reporting read — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `356564ca19b9b28760e1cc32c96a19cd371e8eb2`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Branch comparison: `diverged`, 832 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`; no protected ref was written.
- Project Reporting: added `projects.progress.report.details.read` and `ProjectAccountingService::assistantProgressReportDetails`. It queries only the selected authorized project/report (not the full dashboard), validates project and report ownership and branch visibility, caps stage rows at 50, filters financial progress by `finance.view`, and excludes submitter/approver identities and internal ownership metadata. Tests and prompt/catalog/matrix/inventory documentation were added.
- Workflow safety: dependency bindings now target required child inputs only. Existing child actions in failed/cancelled/expired state cannot be retried under the old snapshot. Preview-only failures without a child action may prepare a fresh child preview.
- Workflow regression coverage now includes: parent idempotency, per-step approval, typed required-scalar binding, optional-target rejection, read-tool rejection, tenant/user scope, cancellation without reversing completed business effects, encrypted step arguments, immutable event mutation/deletion rejection, and interrupted-step reconciliation without re-execution.
- Manufacturing reference selector read remains available for products, warehouses, work centers, work stations and BOMs; selectors are internal only, and the reader does not grant stock movement, order scheduling, material issue, output posting or costing operations.
- All new test coverage is authored but has not been run. No current-HEAD test, build, migration, browser/API, static or security pass is claimed; the full matrix remains deferred to one consolidated final phase.
- Next: continue auditing the 131 mapped pages for safe domain-backed reads/draft/update coverage and keep sensitive financial posting, payments/settlement, HR PII, tax filing, credentials/security, external effects, publishing and destructive/bulk operations under dedicated human gates.


## Flame Manufacturing production-execution tranche — 2026-12-18

- Active work branch: feature/flame-full-application-intelligence. Latest verified implementation commit before this checkpoint update: 4efa895f144e00c5aba623e9bc384139803113e3 (permission correction); preceding implementation commit: a83ff4d7de1f00975d3b6e1cb870c6229f11d0b1.
- PR #166 remains OPEN / Draft / unmerged, with base development. Latest comparison: diverged, 835 commits ahead / 525 behind, merge base 0339f608ea3055254128e7008210a1311838a14d. No merge or rebase was performed.
- Protected refs remained unchanged: development d41b1e37acb6deb693ea607923c74f790ad33976; main 0339f608ea3055254128e7008210a1311838a14d. No commit, push, merge, rebase or direct update was made to either protected branch.
- Added seven real, approval-gated production-order tools to ManufacturingActionToolProvider, backed by existing ManufacturingService methods: capacity-aware scheduling; material reservation; start/pause/resume; finance-gated completion; finance-gated material consumption; finance-gated production output; and per-operation start/complete. Cancellation is not exposed.
- All new order actions require manufacturing.view and manufacturing.manage because their preview reads the existing scoped order-details service. Material consumption, output and completion additionally require finance.manage. ActionLifecycle keeps per-action preview, snapshot approval, freshness checking and idempotent execution; a workflow parent does not approve any child.
- manufacturing.order.details.read now provides bounded, model-only material and operation selector IDs and reserved material quantities. It still excludes operator identities, finance amounts/accounts, ledger links and event IDs. Selectors are exact same-order follow-up inputs and must not be shown to users.
- Intentionally not exposed: production cancellation, WIP reversal, direct-cost posting, employee/operator time logs, BOM approval, costing-policy changes and ledger-account mapping changes. These remain human-controlled.
- The manufacturing page inventory remains a 131-module route/controller/operation-family inventory, not a claim that all 131 pages are operationally complete. Manufacturing index and order pages now document the newly available actions, but their overall page status remains partial pending full page-level operation verification.
- Tool inventory after this tranche: 135 distinct source-level model-facing keys and 90 approval-gated business writes. This is a source inventory count, not per-user availability. The catalog and operation matrix were reconciled to the registered provider inventory.
- Changed implementation/test/documentation paths: app/Ai/Actions/Providers/ManufacturingActionToolProvider.php; app/Ai/Actions/Providers/ActionsToolProvider.php; app/Ai/Core/Orchestration/PromptComposer.php; tests/Feature/Ai/Actions/ManufacturingActionToolProviderTest.php; tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php; docs/flame/ACTION_CATALOG.md; docs/flame/OPERATION_COVERAGE_MATRIX.md; docs/flame/PAGE_CAPABILITY_INVENTORY.md.
- Tests: regression coverage has been authored/extended for exact tool registration, role filtering, bounded model-only selectors, independent pending previews and no business side effects during preview. These tests have NOT been executed. No PHP, Laravel, Pint, TypeScript, build, migration, MySQL, SQLite, browser/API or security run is claimed for this tranche; all remain for the one consolidated final test phase.
- Static review found and corrected the read-permission requirement: every new order action explicitly requires manufacturing.view as well as manufacturing.manage; financially sensitive actions also require finance.manage. The test asserts these permission sets.
- Next action: continue auditing the remaining page/module operations against their real domain services; then complete corresponding registered tools, tests and inventory updates. Keep the final test matrix deferred until implementation coverage is complete.


## Flame Manufacturing BOM operation draft — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: e64de15127718719373f25a7d07dc8c30d5cc20a adds the BOM operation preview/action and its regression coverage.
- Added manufacturing.bom.operation.draft.create, backed by ManufacturingService::addBomOperation. A dedicated service preview checks active Workspace membership, workspace-wide manager role, draft BOM ownership, active work center, branch visibility and optional station membership in that center. User-facing preview includes labels only.
- Tool permission is manufacturing.view + manufacturing.manage; labor and overhead rates are fixed at zero so this operation cannot create costing data. The action is separately previewed and approved; it does not approve the BOM or affect stock.
- Updated tool registration/permission assertions and the Manufacturing order-read feature fixture to create a pending action preview while the BOM is still draft, without executing the business mutation. Tests have NOT been run.
- Files changed in the implementation commit: app/Services/Manufacturing/ManufacturingService.php, app/Ai/Actions/Providers/ManufacturingActionToolProvider.php, tests/Feature/Ai/Actions/ManufacturingActionToolProviderTest.php, tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php.
- This documentation commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and the three durable checkpoints.
- Current source inventory count: 136 distinct model-facing tool keys, 91 approval-gated business writes. The 131 page-module inventory remains a route/controller/operation-family map; no claim that all 131 modules are fully operational.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No changes were made to development or main.
- Current-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing the remaining mapped modules for real domain-backed read/write gaps. Maintain human-only limits for payment/settlement, HR-sensitive records, tax submission, credentials, external communications, publication and destructive/bulk actions.


## Flame Workspace ledger read tranche — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 0427c2a4a1def3947df128057cfba60d2eb40255 adds the new ledger reader, provider registration and regression coverage.
- Added finance.ledger.entries.read through WorkspaceLedgerReadToolProvider and ReadWorkspaceLedgerEntries. The service reuses FinancialAccountAuthorization and requires finance.view; it applies Tenant/Workspace pinning, active membership, branch-scope and financial-account branch checks.
- Filters: from/to (maximum 93 days), entry type, branch, account, bounded text search and limit (maximum 30). Results include bounded entry headers and up to 40 debit/credit lines each. Account/cost-center labels are suppressed outside the actor's branch scope.
- Output excludes database entry/line/creator/tenant/workspace IDs, reversal foreign keys, idempotency keys/hashes and all mutation controls. The tool is read-only and cannot post, edit, reverse, settle or reconcile.
- Test added: WorkspaceLedgerReadToolTest covers filtered read, header/line allowlisting, internal-field minimization, range rejection and denial without Tenant membership. Tests have NOT been run.
- Implementation paths: app/Services/Financial/ReadWorkspaceLedgerEntries.php; app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceLedgerReadToolTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 137 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is still a route/controller/operation-family map and not a claim of full CRUD coverage on every page.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Current-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing mapped Workspace accounting/payables/receivables, bank reconciliation and cheque operations for safe read gaps; keep posting, settlement, imports and financial reversals behind their dedicated human flows.


## Flame Workspace bank reconciliation aggregate read — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: ac6dd8f466704f1ee9f7cbb84fc19cee01e1f57b adds finance.bank.reconciliation.summary.read through WorkspaceLedgerReadToolProvider and FinancialDocumentService::assistantBankReconciliationSummary.
- Follow-up refactor commit: 36a3a327742e3578b6774edfb8797ea6cac04e65 injects FinancialDocumentService into the provider; no service locator is used in the read dispatch.
- The new read requires finance.view and reuses FinancialDocumentService::workspace plus its server-derived financial branch scope. Optional account filtering is validated against active Tenant/Workspace ownership and branch visibility.
- The service defaults to the last 30 days, caps any requested date range at 93 days, and returns aggregate counts for unmatched/matched/ignored statuses plus absolute transaction totals grouped by currency. It does not return individual bank statement rows, descriptions, external references, cheque numbers, match identities, or database IDs.
- The action does not import CSV, match or allocate transactions, ignore/restore rows, post journals or settle documents. Those remain human-operated.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php. It creates a bank CSV fixture, verifies aggregate totals and sensitive-field exclusion, checks non-member denial and rejects a date range above 93 days. Tests have NOT been run.
- Implementation paths: app/Services/Financial/FinancialDocumentService.php; app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 138 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is still a page-module map; the new bank summary does not make the entire page operationally complete.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing safely bounded financial-document and receivable/payable read surfaces; individual payment/settlement, imports, reconciliation mutations, cheque instruments and all irreversible financial actions remain human-controlled until separately designed and approved.


## Flame Workspace payables/receivables read tranche — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 8567e028b6ca29045606677f51dad0704d4e87c4 adds finance.payables.read and finance.receivables.read via WorkspaceFinancialDocumentsReadToolProvider.
- Both tools call FinancialDocumentService::assistantFinancialDocumentsRead, which reuses the service's finance.view Workspace authorization and server-derived financial branch scope. User results are capped at 30 documents and can be filtered by document number, status and limit.
- DTO allowlist: document number, issue date, due date, currency, total amount, settled amount, remaining amount and status. Supplier/customer identities, contact information, payment rows, notes, internal IDs, account IDs, journal IDs and creator IDs are excluded.
- Payroll-linked payables are always excluded with payroll_slip_id IS NULL; financial view permission does not override payroll privacy. No financial payment/collection/settlement/post/edit/reversal operation is exposed.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceFinancialDocumentsReadToolTest.php. It creates a supplier receipt and a posted sale through existing Operations services, checks returned payables/receivables summaries and forbidden-field exclusion, and denies a user without Tenant membership. Tests have NOT been run.
- Implementation paths: app/Services/Financial/FinancialDocumentService.php; app/Ai/Actions/Providers/WorkspaceFinancialDocumentsReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceFinancialDocumentsReadToolTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 140 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is a traceability map and is not a claim that every page has complete CRUD operations.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing module gaps against their real domain services; maintain human-only boundaries for payments, external submission, publication, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame Workspace cost-center operations — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 1b25430a3391332c96c8773ef0cd3e69d981fa51 adds the cost-center reader/provider/actions and regression test.
- Follow-up fix: a485bc2406ef2fe184db07c5e00ba30298a6c7f5 captures expectedRevision inside the SetFinancialReferenceStatus transaction closure and removes unused imports.
- Added finance.cost_centers.read, finance.cost_center.create and finance.cost_center.status.set through WorkspaceCostCenterToolProvider. The reader calls ListWorkspaceCostCenters, enforces finance.view and branch visibility, and returns at most 50 names/codes/statuses/branch labels.
- selector_id and expected_revision are model-only and are not user-facing. Shared centers are visible alongside branch centers assigned to the current user; branch-owned centers remain scope-filtered.
- Create uses CreateCostCenter; status uses SetFinancialReferenceStatus. Both require finance.manage and server-side membership, active Workspace, entitlement and branch checks. Every write has its own action preview and explicit approval. No delete action exists.
- Status writes use a revision fingerprint generated by the directory and recomputed inside the locked domain transaction; stale revisions are rejected.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php. It covers bounded/minimized read, preview without mutation, approved create, approved status update, stale-revision rejection and outsider denial. Tests have NOT been run.
- Files changed: app/Services/Financial/ListWorkspaceCostCenters.php; app/Services/Financial/SetFinancialReferenceStatus.php; app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php; plus this PromptComposer/catalog/matrix/inventory/checkpoint update.
- Current source inventory count: 143 distinct model-facing tool keys, 93 approval-gated business writes. The 131-page inventory remains a traceability map and is not a claim that every page is complete.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Exact-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain pending until implementation coverage is complete.
- Next: continue auditing the remaining mapped modules for real domain-backed gaps, preserving human-only boundaries for ledger posting, financial settlement, cheques, tax submissions, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame model tool-catalog capacity correction — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Current source inventory at this point: 143 distinct model-facing keys, 93 approval-gated business writes.
- Audit found a runtime exposure mismatch: AiExtensionRegistry defaulted to 128 definitions / 96,000 bytes, below the newly registered source inventory, so later providers could be silently omitted from the model's available tool list.
- Updated config/ai.php and .env.example defaults to AI_MAX_TOOL_DEFINITIONS=192 and AI_MAX_TOOL_DEFINITIONS_BYTES=192000. Updated ACTION_CATALOG.md to warn hosts with explicit environment overrides to raise them to these values.
- Added a unit regression assertion in tests/Unit/Ai/AiExtensionRegistryTest.php that catalog defaults are at least 143 definitions and 192,000 bytes. Tests have NOT been run.
- This change does not add tool keys or business operations; it makes the already-registered 143-key inventory available subject to the user's real permissions/profile and configured byte limit.
- Any deployment with cached configuration or an explicit lower AI_MAX_TOOL_DEFINITIONS / AI_MAX_TOOL_DEFINITIONS_BYTES value must clear/rebuild configuration and set the variables at the updated values before the newly registered tools are visible.
- Next: continue auditing remaining finance and non-finance page operations, then run all current-head validation as the final stage.


## Flame financial category status operations — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 9a5922b760caff81a6e70955a32676a4c28e817c adds finance.category.status.set, active/inactive category filtering and revision-aware status execution.
- Follow-up hardening commit: 1c5de864d1dbb45a61e08e44658d17db9858a9c0 adds a current-Workspace recheck at execution, fixes a redundant directory limit and adds the missing DB facade import in tests.
- finance.categories.read now returns active and inactive income/expense categories, optional type/status filters, system flags and a SHA-256 expected_revision for each row. category_id and expected_revision are model-only and must never be presented to users.
- finance.category.status.set is a new ActionsToolProvider write requiring finance.manage plus workspace-wide financial-reference authorization. Preview checks the exact current revision. Execution calls SetFinancialReferenceStatus::setCategoryStatus, which rechecks the revision again inside the locked domain transaction and records the existing financial.category.status_changed audit event.
- System categories are blocked from deactivation both during preview and inside the domain service. No delete or arbitrary category edit is exposed.
- Regression coverage added to tests/Feature/Ai/Actions/FinancialBudgetActionLifecycleTest.php: active/inactive listing, approved deactivate/reactivate, stale revision rejection and system-category protection. Tests have NOT been run.
- Updated source count: 144 distinct model-facing tool keys and 94 approval-gated business writes (ActionsToolProvider now 42 definitions: 29 reads and 13 writes). The default catalog capacity remains 192 definitions / 192,000 bytes.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Full exact-head validation, Pint/PHP checks, SQLite/MySQL migration tests, frontend build, API/UI tests and security scans remain pending until implementation coverage is complete.
- Next: continue auditing mapped modules for real domain-backed gaps, preserve human-only boundaries for ledger posting, financial settlement, cheques, tax submissions, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame Data Exchange status read — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 186453c827c6754ddfa6b209a6f4358f64e1b1dc adds data.exchange.status.read through WorkspaceDataExchangeStatusReadToolProvider and ReadWorkspaceDataExchangeStatus.
- Test correction commit: 35200c041c8c1eddf275c7d5ba50aaca95a7eb83 corrects the import fixture: DataImportService::upload stores status uploaded and does not dispatch PrepareDataImportJob until the mapping/validation workflow proceeds. The test now asserts the real uploaded status rather than expecting an untriggered job.
- The service reuses DataImportService::dashboard and DataExportService::dashboard, preserving active Tenant/Workspace membership, WorkspaceWideAccess, operations.view, export finance visibility and branch filtering. The provider is restricted to owner/admin/manager roles.
- The returned DTO contains up to 10 recent import and export job summaries per direction: resource, format, status, bounded row counters and timestamps. File names, private paths, raw payloads, column mappings, error messages, internal IDs, idempotency metadata and download URLs are omitted.
- The tool does not upload, map, validate, confirm, create, download or delete imports/exports. Bulk data operations remain user-controlled.
- Regression test added: tests/Feature/Ai/Actions/DataExchangeStatusReadToolTest.php. It creates an uploaded import and queued export using existing domain services, verifies limited status fields and sensitive metadata exclusion, checks non-member denial, and ensures non-workspace-wide roles do not receive the tool. Tests have NOT been run.
- Implementation files: app/Services/DataExchange/ReadWorkspaceDataExchangeStatus.php; app/Ai/Actions/Providers/WorkspaceDataExchangeStatusReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/DataExchangeStatusReadToolTest.php.
- Documentation/checkpoint updates cover PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 145 distinct model-facing tool keys, 94 approval-gated business writes. The model catalog default is 192 definitions / 192,000 bytes. This status reader does not convert either Data Exchange page into full operational coverage.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Exact-head tests, Pint/PHP checks, SQLite/MySQL migration tests, frontend build, API/UI tests and security scans remain pending until implementation coverage is complete.
- Next: continue auditing mapped modules for safe domain-backed gaps; bulk import/export, file downloads, credentials, external communications, destructive operations, payroll-sensitive records and mass exports remain human-controlled.


## Flame Webhook delivery status read and bank-date validation fix — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Current branch HEAD at this checkpoint update: `09e440aa71a9b2545a4f4a4f1f953a7276bc1409`. Bank-date parser correction: `de255ba34cf290c03dd92edf75e0377609edb43c`. Invalid-calendar regression test: `4503d98802d5d41539689610c05b6bcfdf2f4973`; its class-reference correction: `9e1c0c77753ad1c203fc2d9a8babbbfdfce1c275`.
- Branch comparison: diverged, 865 commits ahead / 552 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase, cherry-pick or reconcile this divergence automatically.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `development` HEAD is `eb7541c463c7d7c9c0441e571d211e3347750f64`; `main` HEAD is `0339f608ea3055254128e7008210a1311838a14d`. No commits were made to either branch.
- Added `integrations.webhook.delivery.summary.read`, provided by `WorkspaceWebhookStatusReadToolProvider` and backed by `WebhookService::assistantDeliveryStatusSummary`. It returns aggregate counts for the last 30 days across queued/sending/retrying/delivered/failed/other. Access is limited to the active Workspace and owner/admin/manager users with `operations.view`. Endpoint names/URLs, event subscriptions, signing secrets, payloads, response codes, error text and per-delivery IDs are excluded. It cannot create, disable, rotate, retry, delete or send Webhooks.
- Regression test `tests/Feature/Ai/Actions/WebhookDeliveryStatusReadToolTest.php` covers counts, privacy exclusions, nonmember denial and role filtering. PromptComposer guidance and `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php` now describe and assert the capability. Tests are NOT yet confirmed passing.
- CI on pre-correction SHA `c0a721e1654079d9bce3b9a743ce4d2099fa8885` exposed a PHP ParseError at `FinancialDocumentService.php:2341` during Wayfinder. Commit `de255ba34cf290c03dd92edf75e0377609edb43c` fixes the escaped `Throwable` token and date regex in `normalizeAssistantBankDate`, so valid `YYYY-MM-DD` dates match and malformed calendar dates are rejected through validation.
- Added an invalid-calendar regression test to `WorkspaceBankReconciliationSummaryReadTest`. Neither this test nor the new Webhook read test has been locally run.
- Inventory now records **146 distinct model-facing tool keys** and **94 approval-gated business writes**. The 131-page inventory is a route/operation traceability map, not proof of complete CRUD coverage on every page.
- Exact-head push workflows for `09e440aa71a9b2545a4f4a4f1f953a7276bc1409`: `tests` run `50394921309` queued; `security-audit` run `50394921265` queued; `operations-mysql` run `50394921278` pending. No result has been counted as a pass. Earlier security success was only for pre-correction SHA `c0a721e` and is not acceptance of current source.
- Relevant changed files include `app/Services/Financial/FinancialDocumentService.php`, `tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php`, `app/Services/Integrations/WebhookService.php`, `app/Ai/Actions/Providers/WorkspaceWebhookStatusReadToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, `tests/Feature/Ai/Actions/WebhookDeliveryStatusReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Next: continue auditing mapped modules for safe domain-backed capabilities. After implementation coverage is complete, run the consolidated exact-head tests, builds, migration/database variants, browser/API/accessibility checks and security review. Keep payroll-sensitive operations, payment/settlement, tax submissions, credentials, destructive/bulk actions and external effects human-controlled.


## Flame SMS delivery status summary — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Current branch HEAD after this tranche's documentation: `343263d229747b06a54de04f83ef16907f619292`. SMS domain summary service: `eea4b5997ca774a24aafdf741d096a03e10d2924`; provider: `19dd34f150458af91faeb7e36ae50cc5d39ece0b`; tool registration: `a8e9c04460a7eaa9984425aebd349dffc22999c9`; regression tests: `8352ee869c895c86a786bab3af0c5580aa2bf91d`; PromptComposer guidance: `b32c3bd4165ff6fa4e985f3b95291d353160ef15`; prompt regression assertions: `d36c6c450044f8bafc5cc21026d71638a0abd592`.
- Branch comparison: diverged, 878 commits ahead / 552 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase, cherry-pick or reconcile this divergence automatically.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `development` HEAD is `eb7541c463c7d7c9c0441e571d211e3347750f64`; `main` HEAD is `0339f608ea3055254128e7008210a1311838a14d`. No commits were made to either branch.
- Added `integrations.sms.delivery.summary.read`, provided by `WorkspaceSmsStatusReadToolProvider`, backed by `SmsService::assistantDeliveryStatusSummary`. It counts only aggregate statuses over the last 30 days: queued, sending, retrying, sent, delivered, failed and other. The domain service enforces current Tenant membership, `operations.view` and WorkspaceWideAccess; the provider also requires a trusted active business Workspace and restricts roles to owner/admin/manager.
- The SMS summary does NOT reuse the existing dashboard payload, because that payload includes recipient names and phone numbers, consent details, per-message rows and provider error metadata. The new method returns only Workspace name, fixed period, total count and status counts. Recipient identity, phone, message body, consent records, provider IDs, response codes and error text are excluded. It does not change consent, edit templates, configure providers or send messages.
- Regression test `tests/Feature/Ai/Actions/WorkspaceSmsStatusReadToolTest.php` checks aggregate counts, 30-day cutoff, unknown-status bucketing, privacy exclusions, tenant membership and role filtering. PromptComposer guidance and its unit test also cover this tool. Neither feature/unit test has been confirmed passing.
- Push triggered on tool test commit `8352ee869c895c86a786bab3af0c5580aa2bf91d` produced runs `50395492291` (operations-mysql), `50395492306` (tests), `50395492404` (security-audit), all cancelled while newer branch commits superseded the push. They are not test failures and are not passes. Runs for PromptComposer/test commit `d36c6c450044f8bafc5cc21026d71638a0abd592`: `50395553303` (security-audit), `50395553260` (operations-mysql), `50395553253` (tests) were in progress at last check. No results have been counted as passed.
- Inventory now records **147 distinct model-facing tool keys** and **94 approval-gated business writes**. The 131-page inventory is a route/operation traceability map, not proof of complete CRUD coverage on every page.
- Files changed in this tranche: `app/Services/Integrations/SmsService.php`, new `app/Ai/Actions/Providers/WorkspaceSmsStatusReadToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, new `tests/Feature/Ai/Actions/WorkspaceSmsStatusReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Next: continue auditing mapped modules for safe domain-backed capabilities. After implementation coverage is complete, run the consolidated exact-head tests, builds, migration/database variants, browser/API/accessibility checks and security review. Keep SMS sending, consent/template/configuration changes, API token issuance/revocation, Webhook mutation/retry, payment/settlement, tax submissions, payroll-sensitive operations, credentials, destructive/bulk actions and external effects human-controlled.


## Flame CI correction — duplicate SMS provider registration — 2026-12-18

- Code correction commit: `7e6d886932302189698bdc2257a7b7c3af60d893` removes the duplicate `WorkspaceSmsStatusReadToolProvider` import, singleton binding and ToolRegistry tag from `app/Ai/Actions/ActionsServiceProvider.php`. One import, binding and tag remain.
- The CI run group for PromptComposer/test commit `d36c6c450044f8bafc5cc21026d71638a0abd592` failed before PHPUnit, migrations or vulnerability scanning could proceed: `composer install` invoked Laravel package discovery, which threw a FatalError because the SMS provider class was imported twice. The MySQL rollback/reapply step then also failed at bootstrap for the same reason. This is a registration defect introduced by the duplicate update, not evidence that Composer dependencies themselves are vulnerable.
- Failed runs attributable to that same bootstrap error: security audit `50395553303`; operations MySQL `50395553260`; tests `50395553253`. No test or migration result from these jobs is accepted as a pass or code-level failure beyond the bootstrap issue.
- New exact-head CI for `7e6d886932302189698bdc2257a7b7c3af60d893`: browser `50396037977`, MySQL `50396038010`, security audit `50396037965`, tests `50396038007`; all were in progress at checkpoint time.
- Branch comparison immediately before this checkpoint commit: diverged, 882 ahead / 552 behind `development`, merge base `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. `development` is `eb7541c463c7d7c9c0441e571d211e3347750f64`, `main` is `0339f608ea3055254128e7008210a1311838a14d`; neither branch was modified.
- Current source inventory remains 147 model-facing keys / 94 approval-gated business writes. No test has yet been reported green for the new SMS/Webhook status features.
- Next: verify current-head workflows after the duplicate registration fix. Continue adding domain-backed, privacy-minimized capabilities and leave full final validation until implementation coverage is completed.


## Flame full-application intelligence — Payroll time-entry detail tranche — 2026-12-19

- Repository: `moeinmehrabanstarboy/lenya-ci-public`; work branch: `feature/flame-full-application-intelligence`.
- Current application-code commit: `7714a290cf10220e79ce101736d1638a447c8ff7` (parent `d2041520ff042b9dc6f4b48737d46dbe39fd1402`). This tranche adds `workspace.payroll.time.entries.read` to `PayrollActionToolProvider`.
- The new reader reuses `PayrollTimeEntryService::pageData`, requires `payroll.view`, rechecks the exact branch scope, and returns at most 100 privacy-minimized records from the existing 250-row page sample. Notes, reviewer notes, internal IDs, contact data and compensation values are excluded. Leave pay is represented as paid/unpaid/not-applicable to avoid conflating non-leave records with unpaid leave.
- Added a regression test with two branches and a branch-only reader; the test checks cross-branch isolation, permitted record fields and exclusion of private notes. Updated the PromptComposer contract test and Payroll provider definition-count assertion.
- Updated Flame inventories: catalog count **167** distinct model-facing keys / **94** approval-gated writes; PayrollActionToolProvider now has **8** definitions (7 reads / 1 approved write).
- Source/test files: `app/Ai/Actions/Providers/PayrollActionToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`, `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. Documentation files: the three `docs/flame/` inventories plus this checkpoint.
- Test status: exact-head GitHub CI has been triggered for the code commit; results must be polled before acceptance. No local PHPUnit/WAMP result is claimed here.
- PR #166 remains OPEN / Draft / unmerged. Do not merge, rebase or cherry-pick automatically. `development` was last verified at `a14407a2d27e10a62b0741a39b0893875205ca70`; `main` at `0339f608ea3055254128e7008210a1311838a14d`. Neither branch is changed by this tranche.
- Next: verify exact-head SQLite/MySQL, browser/API and security jobs; repair only evidence-backed failures; continue remaining page/domain gaps while keeping finance, payroll approval and external effects fail-closed.


## Flame CI correction — PromptComposer separator — 2026-12-19

- Source/test candidate `7714a290cf10220e79ce101736d1638a447c8ff7` failed full SQLite PHPUnit because the newly inserted Payroll time-entry guidance line in `PromptComposer.php` lacked its trailing array comma. The resulting ParseError was at line 64 and caused dependent AI API assertions to fail; this was a syntax-only defect, not a permission/data regression.
- Corrected the missing separator in the follow-up commit. The new time-entry reader regression must be verified on the exact corrected head; no SQLite/MySQL/browser green result is claimed until those jobs complete.
- Continue to keep PR #166 Draft/unmerged and leave `development` and `main` untouched.


## Flame full-application intelligence — Personal account balance read — 2026-12-19

- Work branch: `feature/flame-full-application-intelligence`; implementation commit: `175c5137f8631476e7ed8ad38f12dc76bbd8f40c`; inventory/checkpoint branch head before this update: `9ae884954ce2e1e6e233953272a4f95e771bd221`.
- Extended the existing `personal.finance.accounts.read` in `PersonalFinancePageReadToolProvider`. It now reads posted ledger balance per account plus `has_transactions`, reusing the debit-positive/credit-negative LedgerLine convention already used by the personal account UI.
- The query is explicitly constrained to the authenticated owner’s personal Tenant/Workspace and the tool remains available only in the owner’s private conversation. Every account retains its own currency; no cross-currency sum is emitted. Institution names, bank reference hints, credentials and payment details remain excluded.
- Regression added to `PersonalFinancePageReadToolTest`: USD income/expense netting, separate EUR balance, untouched zero-balance account, and no leakage of institution/reference fields. PromptComposer guidance updated to keep these reads private and currency-separated.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md`. This extends an existing key and does not change the model tool count or add write capability.
- Files changed in the implementation commit: `app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/PersonalFinancePageReadToolTest.php`. Inventory docs updated in the following docs commit.
- Verification required: check the exact implementation-commit CI for SQLite PHPUnit, MySQL 8.4, browser/API/action validation and security before marking this tranche complete. No local WAMP/phpunit result is claimed.
- PR #166 stays OPEN / Draft / unmerged. `development` and `main` remain untouched; do not merge or rebase. Next: continue auditing mapped page/domain capabilities and complete the remaining safe reads, then run consolidated full validation.


## Flame full-application intelligence — Workspace financial account balances — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation commit: `b43d9f6dcdb82871e8733dfdc45a1029627c5e98`; regression-test commit: `9cd60ecbcdd735f58c9b30edeacd48622079e94f`; inventory commit: `ce9438a744391eb26725b4d0d6e3195b5ceab1b5`.
- Extended the existing `finance.accounts.read` contract with posted balance and `has_transactions` per visible account. It explicitly rechecks `finance.view`, active Tenant/Workspace membership and `FinancialAccountAuthorization::branchScope`; the balance aggregation only sees the returned account IDs.
- Account balances use the debit-positive/credit-negative ledger-line convention and remain associated with their own currency. No mixed-currency totals are computed. Institution names, bank numbers, reference hints and ledger links remain excluded. Account create/update/status continue to use separate approved actions; no payment/transfer/posting action was added.
- Regression changes: `FinancialAccountDirectoryReadToolTest` verifies an income+expense USD net balance, and a branch-only reader sees only the one assigned branch account (not another branch or a workspace-wide account). The test also retains bank/reference privacy exclusions.
- Source and tests changed: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/FinancialAccountDirectoryReadToolTest.php`. Inventory changes: `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Exact-head CI is required to accept this tranche. Prior code commit CI for `175c5137f8631476e7ed8ad38f12dc76bbd8f40c` still needs its SQLite/MySQL final status checked; the newer account balance source/test commits trigger a fresh exact-head set.
- PR #166 remains OPEN / Draft / unmerged. `development` and `main` were last verified unchanged at `a14407a2d27e10a62b0741a39b0893875205ca70` and `0339f608ea3055254128e7008210a1311838a14d`, respectively. Do not merge or rebase.
- Next: verify current branch CI and continue remaining page/domain gaps. Keep approval, currency separation, branch, tenant and field-level privacy boundaries fail-closed.


## Flame full-application intelligence — Financial account and personal transaction detail — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; current head before checkpoint: `cc259953b6b7620c253f1b04a1a372feaac7a43d`.
- Private personal finance: `personal.finance.accounts.read` includes the authenticated owner's posted balance per account and `has_transactions`; `personal.finance.transactions.read` now includes the display name of the linked personal account. Both remain private-conversation-only and owner-scoped. Balances remain per-account currency; institution/reference/payment data and internal selectors are not exposed in user-facing content.
- Workspace finance: `finance.accounts.read` includes posted balance and `has_transactions` per visible account. It explicitly rechecks `finance.view`, active Tenant/Workspace membership and assigned branch scope; the ledger aggregation is restricted to account IDs already visible to that reader. Each balance remains attached to its currency. Bank institution, account number and reference hints remain excluded. Account create/update/status continue through separate approved actions.
- Regression coverage added: private USD/EUR account balance calculation and no-transaction distinction; workspace financial account income/expense netting; branch-only reader visibility excludes both another branch and workspace-wide accounts; personal transaction read returns linked account label without account IDs/reference values.
- Implementation commits: `175c5137f8631476e7ed8ad38f12dc76bbd8f40c` (personal balances), `b43d9f6dcdb82871e8733dfdc45a1029627c5e98` (workspace balances), `0c255637ac6ba96308e1661dd24bf89f719b6aff` (personal transaction account label). Format correction: `5c9b69b94b00696e7ed2176c0bc5a558397d4e99` fixed a style-only blank-line difference found after the SQLite suite passed; `cc259953b6b7620c253f1b04a1a372feaac7a43d` sorted the newly added model import in `ActionsToolProvider.php`.
- Tests: on implementation commit `175c513`, full SQLite PHPUnit executed 1,387 tests / 13,197 assertions / 13 skipped, with no PHPUnit errors or failures; the job then failed the changed-file style check for `PersonalFinancePageReadToolProvider.php`. That formatting issue was fixed in `5c9b69b`. Subsequent exact-head CI for the Workspace account balance and transaction-account-label commits is being rerun; latest outcomes must be polled before acceptance. No local WAMP/phpunit result is claimed.
- Docs updated: Flame Action Catalog, Operation Coverage Matrix and Page Capability Inventory. This adds no tool key and no new write operation.
- PR #166 remains OPEN / Draft / unmerged. `development` last verified at `a14407a2d27e10a62b0741a39b0893875205ca70`; `main` at `0339f608ea3055254128e7008210a1311838a14d`. Do not merge or rebase. Next: verify current-head SQLite/MySQL/browser/security and keep advancing the remaining domain/page gaps.


## Flame CI correction — finance.accounts.read PromptComposer separator — 2026-12-19

- Exact browser-to-Laravel failure observed on commit `0c255637ac6ba96308e1661dd24bf89f719b6aff`: `PromptComposer.php:26` ParseError, expected `]` after the Workspace financial account guidance line. The missing trailing array comma caused authenticated AI API responses to return 500; the Assistant 4 browser/accessibility subset itself passed.
- Added the missing comma after the `finance.accounts.read` guidance string. No tool behavior or access policy changed in this correction.
- Current branch head before correction: `b6d98506fe30539160b2a40c7a00250f6dca8cbb`; the correction commit follows below. Re-run full SQLite, browser/API/action lifecycle, MySQL 8.4 and security jobs on the corrected exact head. Do not treat older partial/superseded workflow results as final.
- PR #166 remains OPEN / Draft / unmerged; `development` and `main` were not modified. No merge/rebase performed.


## Flame full-application intelligence — cheque summary finance gate — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation parent: `b84611b98edc4107b88b84e86ac87d0de7ce6110`.
- Extended `finance.cheques.summary.read` with optional `sampled_amount_totals_by_currency`. The existing `ChequeManagementService::pageData` still performs `cheques.view`, branch visibility and payroll-cheque visibility filtering over at most 25 rows. The AI layer independently checks `finance.view` with `FinancialAccountAuthorization` and re-applies that service's assigned branch scope before aggregating amounts.
- Totals are explicitly sample-only and grouped by currency with `Decimal::add`; no mixed-currency totals or full Workspace-total claims. No row amounts, cheque numbers, bank/party identities, account IDs, references or notes are returned. Without `finance.view`, the optional amount field is omitted entirely.
- Regression test added: two currencies remain separate (USD 150.2500, EUR 75.5000), sensitive cheque fields are absent, and a branch member with `cheques.view` but no `finance.view` receives no sampled amount aggregate.
- Files changed: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`, and the three Flame inventory documents.
- Exact-head GitHub Actions for implementation commit `b84611b98edc4107b88b84e86ac87d0de7ce6110` were queued/in progress at checkpoint time; results must be polled before acceptance. No local test result is claimed.
- PR #166 stays OPEN / Draft / unmerged. `development` and `main` were untouched. Do not merge/rebase; continue the remaining safe page/domain gaps and final validation.


## Flame full-application intelligence — cheque ageing read — 2026-12-19

- Work branch: `feature/flame-full-application-intelligence`; implementation commit: `885870e369b20f2f965427681f99cd5f84015b7c`; documentation checkpoint commit follows.
- Added `finance.cheques.aging.summary.read` to `ActionsToolProvider`, backed by the existing complete `ChequeManagementService::agingData` method. The service applies active Tenant/Workspace membership, `cheques.view`, assigned branch scope and restricted payroll-cheque visibility before generating full cursor-based aggregates.
- Counts by direction/currency/status/due bucket are available with `cheques.view`. Bucket amount totals and weighted maturity amounts/dates are included only after a separate `FinancialAccountAuthorization::assertCanView` check and a fresh finance branch-scope resolution. No row-level cheque data, number, bank/party names, account IDs, references, notes, reminders, holder information or user IDs are returned.
- Added feature coverage to `ChequeSummaryReadToolTest`: multi-currency bucket and weighted-maturity aggregates, exclusion of settled/cleared cheques, and a branch member with `cheques.view` but without `finance.view` receives no amount values. Added PromptComposer guidance and a contract-test assertion.
- Updated source catalogue to 168 total source-level model-facing keys, 94 approval-gated business writes, and 44 ActionsToolProvider definitions (31 read / 13 write). No new write action was added.
- Files changed: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`; plus the three Flame inventories.
- Exact-head CI for source commit `885870e369b20f2f965427681f99cd5f84015b7c` must be checked before accepting this tranche. Earlier CI on commit `b84611b98edc4107b88b84e86ac87d0de7ce6110` was still running when the ageing work was started. No local PHPUnit/WAMP result is claimed.
- PR #166 remains OPEN / Draft / unmerged. `development` and `main` were not modified. Do not merge or rebase. Next: poll exact-head workflows, repair only evidence-backed failures, then continue remaining page/domain gaps and consolidated validation.


## Flame full-application intelligence — cheque reminder summary — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation commit: `63698f9f2afaff2dc0d9dcdc738fec5c0a59f0e2`.
- Added `finance.cheques.reminders.summary.read`, backed by `ChequeManagementService::remindersPageData`. It inherits service-enforced `cheques.view`, assigned-branch, restricted payroll-cheque and actor-specific reminder-inbox scope.
- The DTO returns only reminder counts by status and due window plus sampled inbox/unread counts. It excludes reminder title/body/note, cheque number/ID, party/bank names, account IDs, amount, references and row-level reminder/inbox data. No reminder mutation is exposed.
- Feature regression creates reminders in two branches and gives a reader access to only one; it verifies the other branch is absent and private note/number/bank/party data never appears. PromptComposer guidance and its contract test were updated.
- Inventory count is now 169 source-level keys (94 approval-gated business writes); ActionsToolProvider has 45 definitions (32 read / 13 write).
- Files changed in the code commit: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. Docs: Action Catalog, Operation Coverage Matrix, Page Capability Inventory and these Checkpoints.
- Exact-head CI is required to accept the cheque aging/reminder tranches. The previous cheque aging implementation commit was `885870e369b20f2f965427681f99cd5f84015b7c`; current exact-head jobs should be polled after this checkpoint update. No local WAMP/phpunit result is claimed.
- PR #166 remains OPEN / Draft / unmerged. `development` and `main` were not changed. Do not merge or rebase. Next: verify current-head SQLite/MySQL/browser/security and continue remaining page/domain gaps.

 
## Flame cheque permission / PromptComposer CI correction — 2026-12-19

- Exact-head failure on cheque-aging source commit 885870e369b20f2f965427681f99cd5f84015b7c: PromptComposer array missed commas after both cheque-aging and cheque-reminder guidance strings, causing a ParseError at the next finance-category line and cascading 500s. The browser's Assistant 4 accessibility subtest passed; browser-to-Laravel API validation failed because PromptComposer did not parse.
- The cheque service requires finance.view plus cheques.view: ChequeManagementService::scope calls FinancialAccountAuthorization::assertCanView(..., 'cheques.view'), which checks finance.view first. WorkspacePermissionCatalog::normalize also auto-adds/requires finance.view whenever cheques.view is granted. The previous cheque tests seeded invalid custom role fixtures by inserting cheques.view alone directly into workspace_roles.
- All three model-facing cheque read definitions now declare both finance.view and cheques.view, matching the domain service. Test fixtures now use the valid permission pair and verify branch-scoped sample amounts, full ageing amounts and reminder counts.
- Fixed both missing PromptComposer commas and added prompt contract assertions for the paired cheque permissions.
- Exact-head tests on 885870e recorded 1,390 tests / 12,924 assertions / 6 errors / 21 failures / 13 skipped, mostly from the ParseError plus invalid cheque permission fixtures. Full tests and browser/API validation must rerun on this correction; no new green status is claimed here.
- The development SHA last verified before this correction was 2a1cd998d9b73cb9dd65a94399a58e061b574783; main was 0339f608ea334db1a9d4c89b1adb380a08eaf424. Neither branch is changed. PR #166 remains Draft/open/unmerged.

 
## Flame SQLite regression correction — personal transaction account labels — 2026-12-19

- Exact-head full SQLite result on commit 135608d7b8c8c8dfb6994ec54eae185cedbe3adf: 1,391 tests, 13,248 assertions, 2 failures, 0 errors, 13 skipped. Security audit and browser/API validation succeeded on this head; MySQL 8.4 was still running.
- Failure 1: the PromptComposer unit contract still expected an older wording for cheque weighted-maturity finance gating after the permission contract was clarified. Updated the assertion to match the current currency-separated, finance-branch-rechecked guidance.
- Failure 2: the personal transaction account label mapper used a collection firstWhere operator on eager-loaded ledger lines and returned an empty label. Replaced that relationship extraction with one bounded, explicitly tenant/workspace-scoped join over the account-linked ledger lines for the sampled 30 entries; only the account display name is returned. Internal entry/account IDs remain absent from the DTO, and bank/reference fields remain excluded.
- Re-run full SQLite, browser/API/action lifecycle, MySQL and security on the new exact head; no passing status is claimed until these complete.


## Flame full-application intelligence — CI style-only correction — 2026-12-19

- Branch head reviewed before the correction: `9086835edc8373896ca0d3a73d1b473b6f1b70d3`; PR #166 remained OPEN / Draft / unmerged.
- Exact-head GitHub Actions on `9086835`: full SQLite PHPUnit suite passed; purchase-receipt and workflow regression suites passed; SQLite migrations rolled back/reapplied successfully; full MySQL 8.4 Laravel suite and migration verification passed; real Assistant 4 browser/accessibility, browser-to-Laravel API and approval lifecycle passed; security audit passed.
- The aggregate `tests` workflow was marked failure only at the final changed-PHP-file formatting gate. Pint identified two PHPDoc formatting differences in `PersonalFinancePageReadToolProvider.php` (tag alignment/spacing); the functional tests had already passed. Corrected those PHPDoc blocks without changing runtime behavior.
- Next: rerun CI on the formatting-only commit, then continue the remaining Hospitality report finance gap: reuse the existing `BuildVerticalOperationalReport::execute('hospitality', ...)` aggregate output for per-currency folio/deposit/payment totals only when the domain service confirms `finance.view`/finance.manage; preserve exact report branch, date range and no guest/folio/payment row exposure. Add feature coverage for multi-currency totals, no-finance redaction and cross-branch exclusion before updating inventories.
- `development` remained `2a1cd998d9b73cb9dd65a94399a58e061b574783`; `main` remained `0339f608ea334db1a9d4c89b1adb380a08eaf424`. Neither branch was changed; no merge/rebase performed.


## Flame full-application intelligence — Hospitality report finance and refund reconciliation — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation commits: `b5cc40e9e25ac08a0ffe70e65b5ff1fe8060ce93` (Hospitality financial read wiring) and `951b2c33bc6eb1342d5933a1140d0a8ac20cff7f` (deposit-refund reconciliation in the report builder). The follow-up test/guidance commit is `39f266da00f99fffdd5715da19dec40d6fed6a55`.
- `hospitality.reports.read` reuses `BuildVerticalOperationalReport::execute('hospitality', ...)` for financial values; `HospitalityService::reportData` remains authoritative for operational counts. Both are pinned to the same resolved branch and inclusive 93-day range.
- Financial rows distinguish gross recorded deposits/payments, immutable deposit refunds and net recorded cash movement per currency. Refunds are queried from `hospitality_reservation_deposit_refunds` by Tenant/Workspace/branch/refunded_at; net is computed using `Decimal::subtract`. No mixed-currency sum is emitted and net cash flow is not recognized revenue/profit.
- The provider emits totals only if the domain builder confirms `finance.view` or `finance.manage`. A reports-only role gets an empty financial totals array and no amount fields. No guest/contact/room/reservation/folio/payment/account/ledger information is emitted.
- Feature test added to `VerticalReportReadToolTest`: branch A USD/EUR deposits and payments, a real domain-service deposit refund, branch B distractor amounts, currency-separated gross/refund/net totals, privacy checks and finance-less reader redaction.
- PromptComposer guidance and its unit contract test updated. Action Catalog, Operation Coverage Matrix and Page Capability Inventory reconciled.
- Exact-head tests on `8e96ce2b26fb5fcd313ecba7b0b0e4d3bbfcb231` ran 1,391 PHPUnit tests / 13,271 assertions / 13 skipped, all passing; the aggregate workflow failed only because Pint requested import ordering in `PersonalFinancePageReadToolProvider.php`. That import-order correction is included in commit `39f266da00f99fffdd5715da19dec40d6fed6a55`. The `951b2c3` pipeline was in progress when these records were written; exact-head results for the current code must be checked before accepting the tranche.
- `development` last verified at `2a1cd998d9b73cb9dd65a94399a58e061b574783`; `main` at `0339f608ea334db1a9d4c89b1adb380a08eaf424`. Neither branch was changed. PR #166 remains OPEN / Draft / unmerged; no merge or rebase.
- Next: verify current-head SQLite/MySQL/browser/security and repair evidence-backed test/quality issues, then continue remaining Hospitality folio/housekeeping and page-level gaps.


## Flame Hospitality report test fixture correction — 2026-12-19

- Exact-head SQLite suite on code commit 39f266da00f99fffdd5715da19dec40d6fed6a55: 1,392 tests / 13,272 assertions / 1 error / 13 skipped. The new Hospitality report regression was the sole error; HospitalityService::refundReservationDeposit correctly reached PostFinancialJournalEntry, which refused the journal because the test organization's default base currency was not USD ("دفترکل حسابداری فقط با ارز مبنای سازمان ثبت می‌شود.").
- Corrected only the Hotel test fixture in VerticalReportReadToolTest::createBusinessContext: when businessType === 'hotel', create the organization with base currency USD. This matches the explicit USD cash account used for the real deposit refund and preserves the production rule that general-ledger journals use only the organization's base currency. No production authorization or currency validation was weakened.
- Re-run the exact-head full SQLite and MySQL 8.4 suites, browser/API/action lifecycle and security checks after this fixture-only correction. The 39f266 browser/API and security workflows passed; full tests failed only at this invalid test setup. MySQL was still running when last inspected.
- Branch remains feature/flame-full-application-intelligence; PR #166 open/Draft/unmerged. Latest protected refs last observed: development 01e9e6c3c090559078574ef179ae4d97ea23cae8, main 0339f608ea334db1a9d4c89b1adb380a08eaf424; neither modified.


## Flame Hospitality report test provider correction — 2026-12-19

- On commit a3b0619ff2c80f94d7fafa3e3aaf27069ccf8fc5 the USD base-currency fixture fixed the real refund journal. Full SQLite suite then reached 1,392 tests / 13,272 assertions / 1 error / 13 skipped; the remaining error was InvalidArgumentException "Unknown or unavailable tool" at the direct ToolRegistry call.
- Root cause: hospitality.reports.read is intentionally provided by the context-filtered, read-only VerticalOperationsReadToolProvider, which implements AiToolProvider rather than the ExecutableAiToolProvider used by ToolRegistry's approved-action registry. It must not be added as an approved write/action tool merely to satisfy the test.
- Corrected the feature test to call VerticalOperationsReadToolProvider directly with a trusted workspace conversation context (conversation_scope=workspace, matching tenant_id/workspace_id) and to assert the contextual definitions include the report key for both the owner and the reports-only branch reader. This preserves the runtime separation between read-only context tools and approved write actions.
- The MySQL 8.4 full suite was still running when the SQLite failure was identified; exact current-head test and MySQL results must be polled after this fix. The current a3b run's security audit passed.
- Branch is feature/flame-full-application-intelligence; PR #166 remains OPEN / Draft / unmerged. development and main remain untouched.


## Flame Hospitality report final validation — Pint-only correction — 2026-12-19

- Exact code/test commit 58b631226ab06a5375dc22fbbd06a561c66ed495:
  - Full SQLite PHPUnit: 1,392 tests / 13,287 assertions / 13 skipped, all test cases passed.
  - SQLite purchase-receipt integrity tests: passed.
  - SQLite workflow regression tests: passed.
  - SQLite migration rollback/reapply: passed.
  - Full MySQL 8.4 Laravel suite: passed.
  - MySQL migration rollback/reapply: passed.
  - Security dependency audit: passed.
- The aggregate tests workflow was red only because Pint requested import ordering and removal of one fully-qualified inline class reference in tests/Feature/Ai/Actions/VerticalReportReadToolTest.php. Corrected the import order and changed the refund test call to the imported HospitalityService alias. Runtime code and test behavior are unchanged.
- Exact browser run on the prior code commit 39f266da00f99fffdd5715da19dec40d6fed6a55 passed Assistant 4 browser/accessibility, browser-to-Laravel API validation and the real approval lifecycle. The 58b commit only updates the test harness and the security audit passed on it.
- Branch feature/flame-full-application-intelligence; PR #166 remains OPEN / Draft / unmerged. Latest protected refs: development 01e9e6c3c090559078574ef179ae4d97ea23cae8; main 0339f608ea334db1a9d4c89b1adb380a08eaf424. Neither changed.
- Next: rerun the exact-head tests/quality workflow on this Pint correction, then continue with a complete read-only Hospitality folio aggregate (status counts for authorized branch members; per-currency billed/paid/deposit-applied/outstanding amounts only for finance viewers). Do not expose folio/guest/account/ledger rows or add financial writes.


## Flame Hospitality folio summary — PromptComposer syntax correction — 2026-12-19

- Folio implementation commit: 5606dcc6f6a14cb14376b8d554b8af09c6a11d29.
- The initial browser-to-Laravel validation on that commit failed with HTTP 500 because the new Hospitality folio guidance string in PromptComposer.php lacked its trailing comma before the next array element. The exception was a PHP ParseError at the following Restaurant report guidance; this is a syntax-only issue, not a folio query or authorization failure.
- Added the missing array separator. Unit contract assertions for hospitality.folios.summary.read and the deposit-applied/paid distinction are present and target the new guidance.
- Exact-head tests, MySQL and browser/API validation on the corrected commit must rerun before the folio tranche is accepted. The initial security audit for 5606dcc6f6a14cb14376b8d554b8af09c6a11d29 succeeded; SQLite/MySQL/browser jobs for that commit were in progress/failed due the PromptComposer parse error.
- Branch remains feature/flame-full-application-intelligence; PR #166 open/Draft/unmerged. development remains 01e9e6c3c090559078574ef179ae4d97ea23cae8 and main remains 0339f608ea334db1a9d4c89b1adb380a08eaf424; neither changed.


## Flame Restaurant report CI correction — 2026-12-19

- Exact-head SQLite suite on implementation commit `1203039235ca4de64a99fb86a691f53f78242c7c`: 1,394 tests / 13,274 assertions / 2 failures / 13 skipped. The new Restaurant settlement feature test and its PromptComposer contract assertion were the only failures.
- PromptComposer assertion mismatch: source guidance begins with capitalized `Settlement`; corrected the case-sensitive expectation. Runtime guidance is unchanged.
- SQLite aggregate SUM returned numeric strings without fixed trailing zeroes (`45.25`, `120.5`) while the financial DTO contract and regression expect the application's canonical four-decimal representation. Normalize the read-only, per-currency settlement total with `Decimal::add('0.0000', ...)` to guarantee stable four-decimal output on SQLite and MySQL. This is presentation normalization only; no currency conversion or arithmetic across currencies occurs.
- Security audit succeeded on the failing head; MySQL 8.4 and browser/API validation were still running at the time of this correction. All must be checked on the corrected exact head before accepting the tranche.


## Flame full-application intelligence — Hospitality folio and Restaurant report coverage — 2026-12-19

- Work branch: `feature/flame-full-application-intelligence`; source/test code head: `6fa801959a596b388b82e60d5297519e43f68467` (Pint correction on parent `162064e649ca930bf7df9fc7501fce2ddf5d5242`). Documentation reconciliation commit follows.
- Corrected the Hospitality Folio inventory row: `hospitality.folios.summary.read` is already registered and backed by `HospitalityService::folioSummaryData`. It exposes complete branch-scoped folio status counts and, with `finance.view`, currency-separated billed, paid, deposit-applied and outstanding aggregates. Deposit-applied is a subset of paid. No folio/guest/room/payment/account/ledger rows or IDs are returned.
- Updated the existing `restaurant.reports.read` capability to expose recorded settlement amount/count aggregates per currency only when the existing `BuildVerticalOperationalReport` confirms `finance.view` or `finance.manage`; operational counts continue through `RestaurantService::reportData`. These values are recorded settlements, not recognized revenue or profit. Row-level order/bill/settlement/payment and guest data remain excluded.
- SQLite full suite on parent code commit `162064e649ca930bf7df9fc7501fce2ddf5d5242`: **1,394 tests / 13,321 assertions / 13 skipped**, no test failures; purchase receipt integrity, workflow regression and SQLite migration rollback/reapply all passed. Static quality was the only failed step (Pint changes to `VerticalOperationsReadToolProvider.php`); the exact Pint changes are committed in `6fa801959a596b388b82e60d5297519e43f68467` and must pass on its exact-head rerun.
- Browser validation on `162064e6`: Assistant 4 browser/accessibility, browser-to-Laravel API validation and real action/form approval lifecycle all passed. Security audit passed on both `162064e6` and `6fa80195`. MySQL 8.4 migrations completed on `162064e6`; the full MySQL suite was still running when the formatting follow-up was committed. Exact-head tests/MySQL/browser/security on `6fa80195` must be checked before accepting the tranche.
- Source changes in this slice: `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php` (Restaurant settlement DTO and Pint), `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/VerticalReportReadToolTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. Inventories now correctly record existing Hospitality folio coverage and Restaurant finance-gated settlement aggregates. Restaurant adds no new key; the folio read was already in the 169-key inventory.
- Latest protected refs at this checkpoint: `development` `3b5810e1dfbca3ff2209b3325673b1f877240deb`; `main` `0339f608ea334db1a9d4c89b1adb380a08eaf424`. PR #166 remains OPEN / Draft / unmerged. Neither protected branch was changed; no merge or rebase.
- Next: verify every exact-head 6fa80195 workflow; then continue the remaining safe page/domain coverage. No full-application completion or owner-side WAMP acceptance is claimed.


## Workspace settings read capability — 2026-12-19

- Added `workspace.settings.summary.read` in `WorkspaceSettingsReadToolProvider`, registered through `ActionsServiceProvider`.
- The reader is available only in a trusted active business Workspace conversation and rechecks Tenant/Workspace identity plus `WorkspaceAuthorization::assertCanManage` (`workspace.manage`) on preview.
- Output is limited to Workspace display name, slug, type and owner-only `can_archive`. Organization legal/tax identifiers, contacts, addresses, billing data and internal IDs are excluded. No rename/archive/restore execution path is exposed.
- Added `WorkspaceSettingsReadToolTest`: owner success and output minimization; ordinary Workspace member cannot discover or read it; mismatched active Workspace context fails closed.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and PromptComposer guidance. The page inventory now separates Organization editing (human-only) from the Workspace settings read.
- Source/test commits: provider `ce39c552d03f1819d08711e5cec899138ad5aeca`; test `b571387ed5f72e8c2e60bc5b8b406c8f074fa941` with explicit active-context pin `b571387ed5f72e8c2e60bc5b8b406c8f074fa941`; ActionsServiceProvider registration `178224a2961e54ceb2c9b92206d8fcef5b9fdc09`; final test naming and PromptComposer/doc reconciliation culminate at branch HEAD `a151803d0f1ee2942f29610d6afedfda9d993a71`.
- Exact-head CI for `a151803d0f1ee2942f29610d6afedfda9d993a71` was queued/in progress at checkpoint time: Tests `50477786825`, MySQL 8.4 `50477786797`, Security Audit `50477786794`, Browser/API `50477786789`. No pass is claimed until all report completion on this exact SHA.
- Latest protected refs: `development` `ed8c1e52d4dffffed4293c93ff3bad62ffa79143`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged; the feature branch remains diverged from `development`. No protected branch was changed.
- Count reconciliation issue remains: existing catalog, operation matrix, page inventory and previous checkpoint contain inconsistent historical source-key totals. Do not report a new aggregate count until counts are regenerated from all currently registered providers.
- Next: inspect exact-head CI and fix only evidence-backed failures; reconcile provider key/write counts and the remaining workspace/settings page operations; continue the next bounded safe capability with service-level authorization and regressions. Local WAMP acceptance remains owner-side and pending.


## Flame continuation — personal finance planning status actions — 2026-12-19

- Working branch: \`feature/flame-full-application-intelligence\`; base target: \`development\`; PR #166 remains OPEN / Draft / unmerged.
- Added two owner-only approval-gated operations: \`personal.finance.budget.status.update\` and \`personal.finance.goal.status.update\`. Both accept only active/inactive transitions for the authenticated owner's private personal workspace, require an exact selector plus expected current state, show a fresh preview, and require explicit owner approval.
- Budget status uses \`SetFinancialBudgetStatus\` with an expected-state check under the locked budget row. Savings-goal status uses \`SetPersonalSavingGoalStatus\` with an expected-state check under lock, exact personal Tenant/Workspace ownership, finance entitlement/permission recheck and an audit event.
- The actions change planning metadata only. They do not change budget/goal amounts, financial accounts, transactions, ledger entries, deposits, balances or move funds. Stale expected state is rejected.
- Regression test added to \`PersonalFinanceActionLifecycleTest\` for catalog exposure, pending-before-approval, completed status changes, audit events and unchanged ledger count.
- Static provider inventory is updated from 209 to **211 unique keys across 28 providers**, with 90 read-only and 119 approval-gated writes plus one form-draft and one navigation helper. This is a source inventory; per-user catalog filtering/cap still applies.
- Code files: \`PersonalFinanceActionToolProvider.php\`, \`SetFinancialBudgetStatus.php\`, \`SetPersonalSavingGoalStatus.php\`, \`PromptComposer.php\`; regression: \`PersonalFinanceActionLifecycleTest.php\`; docs: \`ACTION_CATALOG.md\`, \`OPERATION_COVERAGE_MATRIX.md\`, \`PAGE_CAPABILITY_INVENTORY.md\`.
- Tests have not yet been executed for this new tranche. Run exact-head SQLite feature tests, full PHPUnit, Pint/static quality, OpenAPI/contract checks, MySQL 8.4 suite and the dedicated browser/API workflows. Do not mark the branch green until exact-head results finish.
- Last observed protected branch refs before this tranche: \`development\` \`5e7530d7eb21a9bf0223f4d984ecbeec33f855ff\`; \`main\` \`0339f608ea3055254128e7008210a1311838a14d\`. Neither was modified.
- At the same checkpoint the feature was 1,328 commits ahead / 1,041 behind current development (merge-base \`0339f608ea334db1a9d4c89b1adb380a08eaf424\`). Do not merge, rebase or retarget to resolve this divergence. The user requested implementation and local testing, not integration.
- Owner-side WAMP acceptance remains pending. Keep payments, settlements, tax/legal submission, security credentials, account deletion and externally consequential actions under their established manual/explicit-confirmation boundaries.

**Next:** run the new feature test and exact-head CI; fix only evidence-backed failures, then continue with the next safe capability.


## Flame continuation — isolated personal account action provider — 2026-12-19

- Recovered the oversized PersonalFinanceActionToolProvider.php after exact-head CI exposed a PHP parse error introduced while adding the three account actions. The provider was restored to the previously validated clean revision 20732672f333473e7195c513b4b9e191b0f8d548 (commit 9a6c539...). The new account operations were moved into a dedicated provider, avoiding another large-file rewrite.
- New provider: app/Ai/Actions/Providers/PersonalFinanceAccountActionToolProvider.php, registered in ActionsServiceProvider.php.
- New keys: personal.finance.account.create, personal.finance.account.update, personal.finance.account.status.update. Each is private owner-only, requires finance.manage and the active Personal Finance entitlement, and follows preview -> explicit approval -> execution -> audit/idempotency. Create accepts name/type/currency only; update changes display name only; status toggles active/inactive only. Rename/status require the model-only expected_revision from the account read and recheck it in the domain service lock.
- personal.finance.accounts.read now returns expected_revision to the model alongside its opaque selector. Institution name, reference hint, bank account number and credentials are not exposed; private bank metadata is only loaded internally to compute the fingerprint and preserve existing values during a rename.
- The actions do not create or reverse ledger transactions, change balances, initiate payments, transfer funds or perform settlement. Account deletion remains unavailable.
- Regression tests added: account creation/rename/deactivation only after owner approval, revision token availability, privacy minimization, audit events and unchanged ledger count; PromptComposer contract asserts the new account guidance.
- Documentation inventory is updated to **214 unique source keys across 29 providers**, with **90 read-only** and **122 approval-gated business-write definitions**, plus one form-draft and one navigation helper. Runtime remains filtered by trusted context and the configured 192-definition / 192,000-byte model catalog cap.
- Files in this tranche: PersonalFinanceAccountActionToolProvider.php, ActionsServiceProvider.php, PersonalFinancePageReadToolProvider.php, PromptComposer.php, PersonalFinanceActionLifecycleTest.php, PersonalFinancePageReadToolTest.php, PromptComposerVerticalGuidanceTest.php, and the three Flame inventories.
- CI on the preceding personal-finance-status code revision exposed a parse error in the first account-provider insertion. That oversized provider was restored and split. The new independent provider and tests still require a fresh exact-head SQLite/MySQL/static/browser/API/security run; no final green result is claimed.
- development and main remain protected and untouched. PR #166 stays OPEN / Draft / unmerged. Branch divergence prevents safe integration; no merge or rebase is attempted.
- Local WAMP acceptance remains pending. Keep payments, settlements, tax/legal submissions, credentials/security changes, account deletion and externally consequential operations outside generic AI execution.

**Next:** run the dedicated Personal Finance lifecycle/read/prompt tests and exact-head CI; fix only failures confirmed by logs, then continue with the next safe operation family.


## Flame CI acceptance checkpoint — 2026-12-19

- **Branch:** \`feature/flame-full-application-intelligence\`
- **Verified application/test head:** \`7ef7957a908b94b9a10614284fd732eb084eebe9\`
- **PR:** #166, OPEN / Draft / unmerged / mergeable=false, target \`development\`.
- **Branch relationship:** diverged from current \`development\`; latest compare reports 1,361 commits ahead / 1,043 behind with merge-base \`0339f608ea334db1a9d4c89b1adb380a08eaf424\`. Do not merge, rebase or retarget.
- **Protected refs:** the last verified \`main\` ref remains \`0339f608ea3055254128e7008210a1311838a14d\`; \`development\` is read-only and its current tip is taken from the live PR base SHA when continuing. Neither branch was changed by this work.
- **SQLite:** full PHPUnit suite passed; purchase-receipt integrity, workflow regression and migration rollback/reapply passed; SQLite loyalty regression passed.
- **MySQL 8.4:** migrations, complete Laravel suite and rollback/reapply passed.
- **Security:** Composer and npm dependency audit passed.
- **Quality:** PHP formatting/static checks, TypeScript/ESLint, OpenAPI lint, frontend contract suite and frontend build passed after correcting the Personal Finance page-read test import order.
- **Not verified by this run:** live Qwen inference, live Piper/Faster-Whisper voice, authenticated AI staging/load tests (secret-gated); owner-side WAMP acceptance and visual interaction remain pending.
- **Current feature scope:** 214 source keys across 29 providers (90 read-only, 122 approval-gated writes, one form-draft and one navigation helper); runtime remains context/permission filtered and capped at 192 definitions / 192,000 bytes.
- **Personal Finance private actions:** account create/display-name rename/active status; budget and goal create/status; recurring income/expense reminder create, limited metadata update, pause/resume and due-occurrence review. All use owner-only private scope and preview/explicit approval; account/ledger/transaction mutation and money movement remain unavailable.
- **Recent isolated provider change:** personal account writes live in \`PersonalFinanceAccountActionToolProvider.php\`; the original \`PersonalFinanceActionToolProvider.php\` was restored from the clean status-action version after a PHP parse regression, preventing future account additions from inflating the large provider file.
- **Owner testing:** local WAMP preview and manual acceptance remain pending. Do not claim user-side acceptance from CI.
- **Next:** continue with safe metadata-only updates to budgets/goals after inspecting their authoritative page/domain contracts; add exact owner, stale-revision, audit and no-ledger regressions. Keep account deletion, transaction posting/reversal, payments, settlement, transfer, tax/legal submission and credentials/security under manual or explicit confirmation boundaries.



## Flame continuation — private budget and savings-goal metadata updates — 2026-12-19

- Added personal.finance.budget.update and personal.finance.goal.update in the dedicated PersonalFinancePlanningActionToolProvider.
- Only name and target_amount are editable. Budget category, currency, date range, branch and active state are preserved. Goal linked account, target date and active state are preserved.
- personal.finance.budgets.read and personal.finance.goals.read now return model-only selector_id and opaque expected_revision values computed from the current record. The provider verifies the exact authenticated owner/private conversation; preview and explicit owner approval are mandatory.
- New domain services UpdatePersonalFinancialBudget and UpdatePersonalSavingGoal recheck Tenant/Workspace permission and entitlement, lock the exact record, compare the complete fingerprint, validate positive fixed-point DECIMAL amounts, write the update and record financial.budget.updated / financial.saving_goal.updated audit events. Concurrent edits invalidate the revision.
- These metadata changes never create ledger entries, transactions, deposits, payments, transfers or balance changes. No money movement has been added.
- Regression covers tool discovery, selector/revision output, stale-revision rejection, pending-before-approval, successful approved updates, preserved linked fields, audit events and unchanged ledger count.
- New source keys: 2 approval-gated actions. Source inventory moves from 214 to 216 unique keys across 30 providers (90 read-only, 124 approval-gated writes, one form-draft and one navigation helper); runtime context/permission filtering and the configured 192-definition / 192,000-byte limit remain unchanged.
- Recovery before test/doc commit: tree restored from feature commit b6be8321dd7fb6aedf2f37fe2032d3922f740909 in commit ddee21390cc6febcab4b11661ca732650d751b1b. development and main were not touched.
- Exact-head tests, Pint/static quality, OpenAPI/contract, MySQL and browser/API validation are pending; no test pass is claimed until these complete.


## Flame CI and Personal Finance update follow-up — 2026-12-19

- Feature head with implementation/tests/docs: f544ae08137240b0d60294bd7f3479a3c1c0dd66.
- Security audit run 50517777776 completed successfully: Composer and npm dependency audits passed.
- MySQL 8.4 run 50517777676 has completed migrations and is running the complete Laravel suite; migration rollback/reapply remains queued.
- Full tests run 50517777671 is queued/pending with no jobs exposed yet; an earlier run on recovery commit ddee21390cc6febcab4b11661ca732650d751b1b is still running static quality after the full SQLite suite, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply all passed. Those earlier results do not replace exact-head validation for f544ae0.
- ai-browser-validation passed on recovery commit ddee213; the f544ae0 push has not yet produced a corresponding browser run. Exact-head browser/API validation remains a release gate.
- No local Windows/WAMP validation or owner-side microphone acceptance has been run. Live Qwen/Piper/Faster-Whisper workflows are secret-gated/skipped in the general CI and are not claimed as passed.
- Current source inventory after the two new planning operations is 216 keys / 30 providers: 90 read-only, 124 approval-gated business writes, one form-draft and one navigation helper. Runtime definitions remain permission/context filtered and capped at 192 / 192,000 bytes.
- Development and main remain untouched; PR #166 remains OPEN / Draft / unmerged.


## Exact-head SQLite regression correction — 2026-12-19

- Exact-head full SQLite suite for implementation/test commit f544ae08137240b0d60294bd7f3479a3c1c0dd66 completed 1,435 tests / 13,771 assertions / 13 skipped, with one error in the newly added PersonalFinanceActionLifecycleTest.
- Root cause was test setup only: the concurrent-edit fixture saved a tenant-scoped FinancialBudget after intentionally clearing CurrentTenant, triggering the model's active-tenant guard before the action lifecycle ran. The fixture now temporarily sets the correct personal Tenant for that write and restores the context immediately afterward. Production authorization behavior was not weakened.
- MySQL 8.4 exact-head run was still executing at the time of this correction; it may report the same fixture error. Re-run SQLite and MySQL on the corrected commit; do not claim a pass based on the earlier SHA.
- Security audit on f544ae08137240b0d60294bd7f3479a3c1c0dd66 passed. Live inference/voice were skipped by secret-gated workflow conditions; WAMP acceptance remains owner-side.

## Tenant-scoped assertion correction — 2026-12-19

- Follow-up fixture review found the private budget/goal lifecycle test also needed its Personal Finance Tenant active for LedgerEntry baseline queries and Eloquent `fresh()` assertions; otherwise TenantScope intentionally returns no row when CurrentTenant is null.
- The test now activates the authenticated owner's personal Tenant/Workspace after private tool read-back, retains that test context through scoped assertions, and performs the concurrent fixture write inside that same scope. The AI action still receives the unmodified private conversation context with null tenant/workspace markers; no production authorization changes.
- Previous exact-head test on 96302517de257d8cbff6db72928a9411376e1963 was still running when this test-only correction was prepared; new exact-head SQLite/MySQL/security CI will be the acceptance source.

## Audit metadata contract correction — 2026-12-19

- Exact-head SQLite suite at `eefb0063f6556cea458d53fba76d1317df1ae075` completed 1,435 tests / 13,776 assertions / 13 skipped, with one error in the new budget/goal update lifecycle: generic audit normalization expected a workspace `role` field and did not normalize `changed_fields` for the new event keys.
- Added explicit audit normalization for `financial.budget.updated` and `financial.saving_goal.updated`; the allowlist accepts only `name` and `target_amount`, rejects empty/unknown field sets and stores no financial values or personal details. Regression now checks the exact stored audit metadata.
- The failing exact-head test confirms the earlier tenant-scope fixture correction worked: the lifecycle proceeded through successful budget domain update and reached audit writing. No production authorization or money-movement behavior was changed.
- Re-run SQLite, MySQL and security workflows on the new exact head; no pass is claimed yet.

## Exact-head CI and formatting follow-up — 2026-12-19

- Implementation and audit behavior are at `d53251897a3cfa0e47bd4a7e0892104028f58216`.
- Exact-head run `50519091681`: full SQLite PHPUnit suite passed **1,435 tests / 13,795 assertions / 13 skipped**; purchase-receipt integrity tests passed; workflow regression tests passed; SQLite migrations rolled back and reapplied successfully. Frontend dependencies installed and Wayfinder generation passed.
- The same run failed only at `composer ci:check:static` because Pint requires reordered imports and imported Tenant/Workspace types in the new test PHPDoc. The test/import/docblock-only correction is included in this commit; production behavior was not changed. OpenAPI, frontend contract/build and loyalty steps were skipped after this formatting gate.
- Exact-head security audit run `50519091470`: **success** (Composer and npm dependency audits).
- MySQL 8.4 run `50519091442`: schema migrations passed; complete Laravel suite was still running; rollback/reapply had not started at this checkpoint update.
- Live Qwen, authenticated staging, browser/API and Persian Piper/Faster-Whisper workflows were skipped by current secret/trigger gates; no live inference or voice acceptance is claimed. Local Windows/WAMP acceptance remains outstanding.
- Source inventory: 216 keys / 30 providers (90 reads, 124 approval-gated writes, one form-draft helper, one navigation helper); runtime limit stays 192 definitions / 192,000 bytes.
- `development` and `main` untouched; PR #166 open/Draft/unmerged. Do not merge or rebase.

## Personal Finance custom category creation — 2026-12-19

- Added `personal.finance.category.create` as an owner-only private action. Input is limited to income/expense type and a 1–120 character name; safe icon/color defaults are supplied by the existing domain service.
- Preview checks exact private Tenant/Workspace scope and case-insensitive duplicates. Execution uses `CreateFinancialCategory`, which rechecks owner/workspace-wide finance permissions, locks the workspace, synchronizes the chart of accounts and records the existing audit event. Explicit approval is mandatory.
- Regression covers tool discovery, no category creation while pending, approved creation, duplicate rejection and unchanged ledger count.
- Inventory becomes 217 unique keys / 30 providers: 90 read-only, 125 approval-gated writes, one form-draft and one navigation helper. Runtime cap stays 192 definitions / 192,000 bytes.
- Exact-head CI for this new operation is pending. Previous 572c26d baseline: SQLite suite 1,435 tests / 13,795 assertions / 13 skipped, Pint/static, OpenAPI, frontend contract/build and Loyalty passed; security audit passed. MySQL 8.4 had migrations passed and Laravel suite still running at last poll.
- `development` and `main` untouched; PR #166 open/Draft/unmerged. Do not merge or rebase.

## Category creation static-quality correction — 2026-12-19

- The category lifecycle regression completed successfully in the exact-head SQLite run for `3b419d3592082a7624933d0b938c6a87c6a0725f`; static quality then failed only on Pint formatting in the touched provider and one unused test import.
- Applied the Pint-reported import/PHPDoc/spacing corrections, removed the unused FinancialCategory test import, and added explicit PromptComposer guidance plus unit assertions for owner-approved metadata-only category creation.
- This is a formatting/prompt-contract correction; the category domain service, scope checks, duplicate policy and action execution remain unchanged. Exact-head tests/static/security/MySQL must rerun.

## Exact-head CI result — 2026-12-19

- Latest code/test commit: `08cf3d9e19283be46b6920deb3ee7d6616e83874` on `feature/flame-full-application-intelligence`.
- GitHub Actions `tests` run `50521104192`: successful. Full SQLite PHPUnit suite and Personal Finance lifecycle/category regressions passed; Pint/static quality, OpenAPI, frontend contract, frontend build, Loyalty regression and SQLite migration rollback/reapply passed.
- Security audit run `50521104231`: successful.
- MySQL 8.4 run `50521104207`: at the last verified poll, migrations had passed and the full Laravel suite was still running; rollback/reapply was pending. Do not mark the MySQL lane green until its final status is observed.
- New personal category action: `personal.finance.category.create`; owner-only private scope, income/expense enum, case-insensitive duplicate preview check, safe server defaults, explicit approval, existing domain service and audit integration. Regression checks pending-vs-approved creation, duplicate rejection and unchanged Ledger count.
- Inventory: 217 source keys / 30 providers (90 read-only, 125 approval-gated writes, one form-draft and one navigation helper); runtime output cap remains 192 definitions / 192,000 bytes.
- Windows/WAMP owner acceptance and live Qwen/Piper/Faster-Whisper checks are not claimed. `development` and `main` remain untouched; PR #166 stays open/Draft/unmerged. Do not merge or rebase.
- Next: confirm MySQL final result, then continue closing safe read/action gaps from the 131-page inventory.

## Final verification — 2026-12-19

- Current branch: `feature/flame-full-application-intelligence`.
- Latest branch HEAD: `0c098aa00392c4853f1165bbdf42e72ecfd25a15` (documentation/checkpoint-only commit).
- Latest code/test commit: `08cf3d9e19283be46b6920deb3ee7d6616e83874`.
- GitHub Actions run `50521104192` — **success**: full SQLite PHPUnit suite; purchase receipt integrity; workflow regression; SQLite migration rollback/reapply; Wayfinder generation; static quality/Pint; OpenAPI lint; frontend contract tests; frontend build; loyalty regression.
- GitHub Actions run `50521104207` — **success**: MySQL 8.4 migrations, complete Laravel suite, and MySQL migration rollback/reapply.
- GitHub Actions run `50521104231` — **success**: Composer and npm dependency security audits.
- GitHub Actions run `50521104195` — **success**: browser/API validation.
- Delivered Personal Finance capabilities: custom category create; budget/goal create and status; revision-checked limited name/target edits; account create/rename/status; recurring reminder create/update/pause/resume and due-occurrence review. All writes remain owner-only, private-conversation scoped, previewed and explicitly approved.
- Category creation accepts only income/expense and a name; safe defaults and duplicate rejection are server-side. Budget/goal edits are limited to name and target amount; linked/category/date/currency/status fields remain unchanged.
- No transaction posting/reversal, transfer, deposit, payment, settlement, ledger mutation or balance change has been added. Those and other sensitive external side effects remain outside Flame's autonomous write scope.
- Source inventory: **217 keys / 30 providers** — 90 read-only, 125 approval-gated writes, one form-draft helper, one navigation helper. Runtime tool-definition cap: 192 / 192,000 bytes.
- Windows/WAMP user acceptance and live Qwen/Piper/Faster-Whisper with real configured secrets remain unverified; no claim is made for those environments.
- `development` HEAD remains `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed.
- PR #166 remains OPEN / Draft / unmerged. Branch comparison remains highly divergent from development (ahead 1,375 / behind 1,043); do not merge or rebase without explicit owner authorization.
- Next: continue closing low-risk gaps in the route/page capability inventory and expand dedicated regression coverage. Full CRUD parity across all 131 inventoried pages is not claimed.

## Flame continuation — Workspace knowledge source catalog — 2026-12-19

- **Branch:** `feature/flame-full-application-intelligence`.
- **Implementation/test head at checkpoint:** `251e2a361cb6ad648d545cef659c65b07bed504f`. The current branch tip may move with this checkpoint-only update.
- **New provider:** `app/Ai/Actions/Providers/WorkspaceKnowledgeSourcesReadToolProvider.php`, registered in `ActionsServiceProvider.php`.
- **New tool:** `workspace.knowledge.sources.read` — bounded read-only catalog of the authenticated active business Workspace's document sources. It filters by source status and caps each response at 20 items (the underlying manager list is itself capped at 100).
- **Privacy/security boundary:** returns only source title, MIME type, status, bounded size/chunk count and lifecycle timestamps. It omits original filenames, source IDs, checksums, storage paths, raw metadata, processing diagnostics and document contents. The response explicitly marks metadata as `untrusted_source_metadata`. Access requires the trusted Workspace conversation, matching active Tenant/Workspace, non-archived business Workspace and `workspace.view`; the existing `KnowledgeSourceManager` performs its own active-membership check. There is no ingest, update or delete operation in this tool.
- **Regression:** added `tests/Feature/Ai/Actions/WorkspaceKnowledgeSourcesReadToolTest.php` for tool discovery, bounded output, omitted sensitive fields/content, untrusted metadata marker, private-scope rejection, mismatched active context and non-member denial.
- **Documentation:** refreshed `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md`. Reconciled source inventory is now **218 keys / 31 tagged providers**: **91 read-only**, **125 approval-gated business writes**, one form-draft helper and one navigation helper. Runtime remains filtered by trusted context and capped at 192 definitions / 192,000 bytes. The 131-page inventory is a route/controller/operation-family map, not a claim of full CRUD coverage.
- **Exact-head CI (SHA `251e2a361cb6ad648d545cef659c65b07bed504f`):** Tests run `50523107690` is pending; MySQL 8.4 run `50523107669` is queued; security audit run `50523107677` is in progress. No result is claimed until these runs complete. The last completed security audit on the preceding test revision passed, but the latest regression change still needs the exact-head run.
- **Local validation:** PHP/Composer/frontend suites and Windows/WAMP user acceptance have not been run in this GitHub-only environment. Do not equate source review or queued CI with a passing test.
- **Earlier baseline:** before this new capability, exact-head run `50521104192` passed the SQLite/Laravel tests, static/Pint, OpenAPI, frontend contracts/build and Loyalty regression; MySQL run `50521104207`, security audit `50521104231` and browser/API run `50521104195` also passed on the then-current code revision. Those passes do not certify the newly added provider.
- **Protected branches:** `development` remains `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- **Integration:** PR #166 remains OPEN / Draft / unmerged. The branch is still highly diverged from current `development`; do not merge, rebase or retarget as part of this task.
- **Next:** observe exact-head CI, fix only evidence-backed failures, then continue with explicit-consent memory/source-management contracts and additional low-risk read coverage. Keep destructive source lifecycle, sensitive memory operations, financial settlement/payment and credential/security actions outside generic autonomous execution until their own approval, authorization and audit contracts are proven.


## Flame knowledge catalog priority and isolation follow-up — 2026-12-19

- **Latest implementation/test commit before this checkpoint:** `e7503e0dc50cd1b7519812a48692a3971c511352`.
- Registered `WorkspaceKnowledgeSourcesReadToolProvider` immediately after `NavigationToolProvider` in the core tool-provider tag, ahead of optional business providers. This protects the safe knowledge catalog from being dropped first when the model's definition/byte budget is reached; it does not raise the runtime cap.
- Extended `WorkspaceKnowledgeSourcesReadToolTest` to cover non-member denial and to assert that the knowledge catalog remains present with a deliberately small two-definition model catalog budget.
- The latest exact-head GitHub Actions snapshot for implementation/test SHA `e7503e0dc50cd1b7519812a48692a3971c511352`: tests run `50523277096` pending; MySQL 8.4 run `50523277099` queued; security audit `50523277071` pending. These statuses are superseded by any later run on the next branch head; no pass is claimed yet.
- Provider inventory remains **218 / 31**: **91 read-only**, **125 approval-gated writes**, one form-draft and one navigation helper.
- Current relationship to protected refs at the time of this update: `development` `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` `0339f608ea3055254128e7008210a1311838a14d`. The branch is diverged (1,394 ahead / 1,043 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`). No merge, rebase or protected-branch update was performed.
- **Next:** wait for exact-head SQLite/MySQL/static/security workflows to finish, inspect failing job logs if any, correct only verified issues, then continue with explicit-consent memory/knowledge operations that retain owner, scope, revision, audit and deletion safeguards.


## Flame knowledge catalog authorization hardening — 2026-12-19

- **Latest implementation/test commit:** `649c4a4f7bb82d70ec378b9fa3a3e2ebf6c6ba69`.
- Hardened provider discovery: `WorkspaceKnowledgeSourcesReadToolProvider::definitions()` now calls `AiWorkspaceAccess::canView()` against the authenticated user and current Tenant/Workspace. A non-member is not shown the tool at all, rather than relying only on a later preview denial. Preview still rechecks scope and delegates to `KnowledgeSourceManager::list()`, which independently authorizes access.
- New regression coverage verifies the provider returns no definition to a non-member, while existing tests cover the registry denial, private conversation scope, mismatched active Workspace, metadata minimization and low-budget tool priority.
- Exact-head CI for SHA `649c4a4f7bb82d70ec378b9fa3a3e2ebf6c6ba69`: tests `50523443914` pending; security audit `50523443907` queued; MySQL 8.4 `50523443916` queued. Earlier exact-head security run `50523277071` passed on the preceding code revision, but the latest access-hardening change is awaiting its own checks.
- **Latest observed refs:** feature head `649c4a4f7bb82d70ec378b9fa3a3e2ebf6c6ba69`; `development` `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Compare to current development: diverged, 1,398 ahead / 1,043 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- No development/main commits, branch retarget, rebase or merge were performed. PR #166 remains draft and unmerged.
- **Next:** verify the exact-head CI results, then continue with the next low-risk capability gap. Keep private memory content and destructive knowledge lifecycle operations behind explicit user consent, narrow scope and audited approval.


## Flame private-memory search capability — 2026-12-19

- **Feature branch tip before this checkpoint:** `92a048410b7361eb549ddf070a06775cb7a260f9`; **latest application/test revision:** `0272ac10d912d1b29815019551dd81ba6ebbc131`.
- **New provider:** `app/Ai/Actions/Providers/PersonalMemorySearchToolProvider.php`, registered as a core read provider after navigation and Workspace knowledge discovery.
- **New tool:** `personal.memory.search`. It is only defined when the authenticated actor's ID matches the trusted user ID, conversation scope is private, all Tenant/Workspace context fields are null, and no active Tenant/Workspace is set. It calls `MemoryService::list($actor, 'private')`, which independently limits results to the owner's unexpired private memories.
- **Boundaries:** search only title/content; query length 2–200; at most five results; at most 1,000 content characters per memory; no IDs, owner IDs, tenant/workspace IDs or consent timestamps in the result. Result includes `trust_boundary=untrusted_memory_data`. No Workspace conversation can discover this tool, and it has no create/update/delete path.
- **Regression:** added `tests/Feature/Ai/PersonalMemorySearchToolTest.php` for owner-only results, cross-user isolation, bounded excerpts, private-only discovery, mismatched actor denial and rejection of model-supplied selectors/unknown arguments.
- **Documentation:** refreshed Action Catalog, Operation Coverage Matrix and Page Capability Inventory. Current source-level inventory is **219 keys / 32 tagged providers**: **92 read-only**, **125 approval-gated business writes**, one temporary form-draft and one authorized navigation helper. The runtime catalog still applies the 192-definition / 192,000-byte cap and per-conversation scope filtering.
- **Exact application/test commit CI:** run `50523694280` security audit passed; run `50523694283` PHP/quality job is in progress; run `50523694296` MySQL 8.4 job is in progress; run `50523694275` browser/API approval lifecycle is in progress. Gated live-Qwen/Piper/Faster-Whisper jobs were skipped by their workflow conditions; no live voice/model acceptance is claimed.
- **Local validation:** Windows/WAMP owner acceptance and local PHP/Composer/frontend execution remain outstanding. GitHub CI is the only validation currently running for these additions.
- **Latest observed refs:** feature branch `92a048410b7361eb549ddf070a06775cb7a260f9`; `development` `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains diverged: 1,406 ahead / 1,043 behind, common base `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains OPEN / Draft / unmerged. No change, merge, rebase or retarget on either protected branch was performed.
- **Next:** inspect exact-run results and failure logs, repair only verified issues, then continue with the next low-risk assistant capability. Persistent memory writes and deletion stay outside generic autonomous execution until explicit-consent, approval, owner verification and audit guarantees are complete.


## Flame Workspace knowledge search — 2026-12-19

- **Branch:** `feature/flame-full-application-intelligence`.
- **Current branch head:** `81814c6a465f29e71d3c4c60ef6c204cb575001b` (includes final import-order correction in the new regression test).
- **Latest source implementation commit:** `1392f0e22a008dac92a3f5b2df71d94aae9990b6`.
- **New provider:** `app/Ai/Actions/Providers/WorkspaceKnowledgeSearchToolProvider.php`, registered next to the core navigation and knowledge tools in `ActionsServiceProvider.php`.
- **New tool:** `workspace.knowledge.search` — only available in a trusted, active, non-archived business Workspace with `workspace.view`. Rechecks the same membership through `AiWorkspaceAccess` and `KnowledgeRetrievalService`. It searches only ready, retained source chunks and returns at most five excerpts (each snippet at most 360 characters).
- **Output privacy boundary:** only Workspace name, result count, source title, snippet, chunk reference and `untrusted_source_data` marker. Source IDs, chunk IDs, original filenames, checksums, storage paths, raw metadata and complete document contents are excluded. It is read-only and has no execute/write path.
- **Regression:** new `tests/Feature/Ai/Actions/WorkspaceKnowledgeSearchToolTest.php` covers owner discovery/search, source attribution, snippet bounds, forbidden identifiers/filenames, private-scope and non-member denial, and invalid/model-supplied scope arguments. Imports in `WorkspaceKnowledgeSourcesReadToolTest.php` were also reordered after CI found an `ordered_imports` issue in the service provider / test changes.
- **Documentation:** refreshed `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. The current source inventory is **220 keys across 33 tagged providers**: **93 read-only**, **125 approval-gated business writes**, one temporary form-draft and one authorized navigation helper. Runtime remains filtered by trusted context and capped at 192 definitions / 192,000 bytes. The 131-page inventory is not proof of complete CRUD coverage.
- **Latest exact-head CI for `81814c6a465f29e71d3c4c60ef6c204cb575001b`:** tests run `50524267398` pending; security audit `50524267335` in progress; MySQL 8.4 run `50524267351` queued. Do not mark the branch green until these complete.
- **Prior verified CI on source revision `0272ac10d912d1b29815019551dd81ba6ebbc131`:** security audit and real Laravel browser/approval lifecycle both passed; static/quality job failed only on `ordered_imports` in `ActionsServiceProvider.php`, which was corrected and the new exact-head tests have been queued. That earlier browser pass did not include Workspace knowledge search.
- **Latest observed refs:** `development` `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development is diverged: **1,415 ahead / 1,043 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains OPEN / Draft / unmerged. No commits, merges, rebases or retargeting were made on `development` or `main`.
- **Next:** inspect exact-head test, MySQL and security results; repair only confirmed failures. Continue with consented, audit-backed private-memory note actions only after extending the generic action lifecycle without weakening its current approval, idempotency, owner and scope guarantees. Also complete live local-model/voice and Windows/WAMP user acceptance before declaring readiness.


## Flame Workspace knowledge query capability — 2026-12-19

- **Feature branch head at this checkpoint:** `81814c6a465f29e71d3c4c60ef6c204cb575001b`.
- **Source implementation commit:** `1392f0e22a008dac92a3f5b2df71d94aae9990b6`.
- **New provider:** `app/Ai/Actions/Providers/WorkspaceKnowledgeSearchToolProvider.php`, registered in the priority core read-tool group in `ActionsServiceProvider.php`.
- **New tool:** `workspace.knowledge.search`, read-only and available only for a trusted, active, non-archived business Workspace with `workspace.view`. Rechecks the current Workspace with `AiWorkspaceAccess` and uses `KnowledgeRetrievalService`, which independently checks membership and only searches ready, retained document chunks.
- **Output constraints:** maximum five matches; at most 360 characters per snippet; returns only Workspace name, result count, source title, snippet, chunk reference and `untrusted_source_data` marker. Source/document IDs, filenames, checksums, storage paths, raw metadata and complete content are stripped. Private conversation and non-member discovery is denied.
- **Regression:** added `tests/Feature/Ai/Actions/WorkspaceKnowledgeSearchToolTest.php` covering successful source-attributed search, snippet bounds, forbidden identifier and filename omission, private conversation and non-member denial, and invalid/extra scope arguments.
- **Import order:** corrected the `ordered_imports` issue discovered by the failed quality run on SHA `0272ac10d912d1b29815019551dd81ba6ebbc131`; the latest test file import list was also sorted on SHA `81814c6a465f29e71d3c4c60ef6c204cb575001b`.
- **Inventory/documents:** `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md` now state **220 keys across 33 tagged providers**, **93 read-only**, **125 approval-gated writes**, one form-draft and one navigation helper. The runtime 192-definition / 192,000-byte cap is unchanged.
- **Exact latest-head CI:** run `50524267398` tests is pending; run `50524267335` security audit passed; run `50524267351` MySQL 8.4 is in progress. Browser validation run `50524180022` is in progress on implementation commit `1392f0e22a008dac92a3f5b2df71d94aae9990b6`. No overall green status is claimed yet.
- **Protected branches / integration:** `development` is `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` is `0339f608ea3055254128e7008210a1311838a14d`. Feature compare to development: diverged, 1,415 ahead / 1,043 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Do not merge or rebase.
- **Next:** inspect exact-head CI and repair confirmed failures. Then assess private memory note creation as a distinct approval-backed workflow; keep the existing private-memory read-only tool separate. Complete live local-model/voice and local Windows/WAMP user acceptance before declaring the branch ready.


## Latest CI observation — 2026-12-19

- At this update, the feature branch tip was `d121a9e48afbb8d31f0570c55f69215e2040bc81`; source code remained at `1392f0e22a008dac92a3f5b2df71d94aae9990b6`, with import-order-only test corrections at `81814c6a465f29e71d3c4c60ef6c204cb575001b`.
- **Passed:** security audit `50524267335` on `81814c6a465f29e71d3c4c60ef6c204cb575001b`; AI browser/API approval lifecycle `50524180022` on source revision `1392f0e22a008dac92a3f5b2df71d94aae9990b6`.
- **Still running:** quality/full tests `50524267398`; MySQL 8.4 `50524267351`. The quality job had reached the main `quality` step and was not yet complete when checked.
- The previous exact-head quality failure on `0272ac10d912d1b29815019551dd81ba6ebbc131` was an import-order style failure only; service-provider imports were sorted in `e3380fc4d733ed1c6a6b783b25871aab9d9c2949`, and the affected knowledge-source test imports were sorted in `81814c6a465f29e71d3c4c60ef6c204cb575001b`. The new exact-head quality workflow is the authoritative confirmation.
- Do not mark the overall task complete until the full tests and MySQL run complete successfully, live model/voice acceptance is verified, and local Windows/WAMP user acceptance is done.


## Flame source-title management and current CI checkpoint — 2026-12-19

- Branch: feature/flame-full-application-intelligence.
- Latest branch head at this checkpoint: 6e6c27c2c5b2a383dd01b3b355f466c2e7106dcc.
- Added workspace.knowledge.source.title.update to WorkspaceKnowledgeSourceManagementToolProvider. It changes only the human-readable title of a ready/failed source, requires workspace.manage, a current content-bound source revision and separate approval of an exact old/new-title preview. Encrypted file path, file checksum, chunk rows and document content are not modified.
- KnowledgeSourceManager now serializes title update, delete and failed-document reprocess using one per-source lifecycle cache lock. Each mutation rechecks the current source revision under a database row lock. Delete remains cleanup-aware; reprocess remains limited to failed PDF/image local jobs and preserves the encrypted upload.
- Added two regression tests: approved title changes preserve checksum, storage path and chunk count; a stale approved title change is rejected. WorkspaceKnowledgeSourceManagementToolTest currently has seven unique test methods after removing a duplicate pair that had caused the previous PHP quality and MySQL jobs to fail with Cannot redeclare.
- Provider source inventory is now 230 unique keys across 36 providers: 94 read-only, 134 approval-gated writes, one temporary form-draft and one navigation helper. Updated Action Catalog, Operation Coverage Matrix and Page Capability Inventory.
- Latest exact-head CI for 6e6c27c2c5b2a383dd01b3b355f466c2e7106dcc: tests run 50528469334 in progress; security audit run 50528469333 in progress; MySQL 8.4 run 50528469321 in progress. No final result is claimed yet.
- Previous tests run 50528187481 and MySQL run 50528187543 failed because WorkspaceKnowledgeSourceManagementToolTest had duplicate declarations of the two title update methods; those duplicate methods were removed in commit 6e6c27c2c5b2a383dd01b3b355f466c2e7106dcc. Those failures do not establish any MySQL schema issue; they failed while loading PHP test classes.
- Browser validation run 50528079329 passed on source commit b37f316b3a24f32b476485750384c30e2406eab4 after the source-management provider was normalized. The earlier ParseError was at line 284 of the pre-normalized WorkspaceKnowledgeSourceManagementToolProvider; the canonical provider rewrite removed that broken duplicate source. A browser run on the title-update-only test changes is not required, but rerun browser/API if later app runtime files change.
- Last observed protected refs: development 509d29f64eb01c2ac112a4fc832494fa960ce25f; main 0339f608ea3055254128e7008210a1311838a14d. Development advanced independently since previous checkpoint; no commit or update was made by this work on development or main. Feature vs development: diverged, 1,485 ahead / 1,058 behind, merge base 0339f608ea3055254128e7008210a1311838a14d.
- PR #166 remains OPEN / Draft / unmerged. Do not merge, rebase or retarget it.
- Local Windows/WAMP handoff remains deferred until exact-head PHP/SQLite, MySQL, static/format, browser/API and security workflows pass. Live local model/voice and WAMP acceptance remain outstanding.
- Next: inspect the new exact-head tests and MySQL outcomes. If green, run remaining browser/static checks, review changed files and Checkpoint, then prepare a safe separate feature-branch checkout for the user rather than altering the current local development working tree.


## Flame shared Workspace memory search and current handoff checkpoint — 2026-12-19

- **Branch:** `feature/flame-full-application-intelligence`.
- **Current branch HEAD before this checkpoint commit:** `30ee6d7339767507bbbc176547e2ad47ac22dea1` (the latest code/test revision is `40588085512d8e52d676aea2115c07e97bb269b6`; subsequent commits were documentation only).
- **New capability:** `workspace.memory.search`, provided by `WorkspaceMemorySearchToolProvider`. It is read-only, scoped to a trusted active business Workspace with `workspace.view`, and independently rechecks active tenant/workspace IDs, user identity, business workspace status and membership.
- **Confidentiality:** `MemoryService::list($user, 'workspace')` is the authoritative read boundary. Ordinary Workspace members receive normal-sensitivity memories only; confidential memories are included only after `workspace.manage` is checked again. Results are capped at five excerpts of 800 characters and marked `untrusted_memory_data`. The provider has no write operation; its execute method explicitly rejects writes.
- **Registration:** provider registered as a singleton and placed in the core tool-provider group in `ActionsServiceProvider.php`.
- **Regression coverage:** `tests/Feature/Ai/Actions/WorkspaceMemorySearchToolTest.php` has five tests: manager sees normal/confidential notes, long excerpt truncation/result limit, regular member sees only normal notes, private/non-member/mismatched context denial, and invalid/extra arguments rejected. One test also confirms the key is exposed through `ToolRegistry::availableTo()`.
- **Knowledge source lifecycle:** `WorkspaceKnowledgeSourceManagementToolProvider` is normalized to one canonical class and has one each of list/delete/reprocess/title-update methods. Operations are manager-only; delete, failed PDF/image retry and title metadata update use the current content/lifecycle revision and preview/approval. All three mutations serialize through one per-source lifecycle cache lock and use a database row lock/revision recheck. Title changes do not touch stored file bytes, checksum or searchable chunks.
- **Workspace memory writes:** `workspace.memory.create/update/delete` require `workspace.manage`, explicit consent where content changes, exact preview approval and atomic content-bound revision checks. Confidential notes remain manager-only.
- **Private memory writes:** `personal.memory.create/update/delete` remain private-owner-only with consent, exact approval and current revision checks. Private and Workspace scopes are kept separate.
- **Current source catalog:** **231 keys across 37 providers** — **95 read-only**, **134 approval-gated writes**, one temporary form-draft helper and one navigation helper. Runtime availability remains trusted-context/permission filtered and capped at 192 definitions / 192,000 bytes. This is not a claim of full CRUD across the 131-page inventory.
- **Exact latest CI for source/test commit `40588085512d8e52d676aea2115c07e97bb269b6`:** security audit `50530906268` **success**; MySQL 8.4 `50530906250` **in progress**; tests `50530906253` **pending**. Browser/API approval validation `50530843202` **success** on executable provider/registration revision `2504a94013f06ed4a250e24ab467f1bbde1ed85c`. Do not claim full exact-head tests or complete CI green until the pending test run and MySQL run finish.
- **Previous confirmed formatting failure:** test quality run `50528469334` on SHA `6e6c27c2c5b2a383dd01b3b355f466c2e7106dcc` failed only because Pint requested import spacing and a fully qualified class import correction in `WorkspaceKnowledgeSourceManagementToolTest.php`. Corrected in `35a3e7858ed7e4318b3637c086ab818aed6e20a6`; current exact-head workflow is the authoritative recheck.
- **Protected refs at the previous verified fetch:** `development` `509d29f64eb01c2ac112a4fc832494fa960ce25f`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development was diverged: **1,486 ahead / 1,058 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. Refresh these values before any future handoff or integration decision. Do not merge or rebase.
- PR #166 remains OPEN / Draft / unmerged.
- **Local handoff:** user’s existing WAMP checkout is `C:\\wamp64\\www\\lenya` and is on `development`; preserve it. When exact-head tests, MySQL, browser/API, security and static checks are green, create a separate branch checkout directory such as `C:\\wamp64\\www\\lenya-flame-full-application-intelligence` rather than switching or resetting the existing working tree. Verify PHP 8.4, Composer, Node/npm, environment file, migrations, queue worker and local AI/voice prerequisites there. Windows/WAMP user acceptance has not been run by this work.
- **Next:** inspect run `50530906253` and `50530906250`; repair only confirmed errors. Then check duplicate method/import counts, run exact-head static/Pint and browser/API validation on the latest executable revision, and update this checkpoint with actual results. Next feature gap candidates are Workspace memory administration beyond bounded search/approved CRUD, knowledge-source upload/content replacement, and AI runtime/configuration controls. Keep risky financial writes and external side effects outside autonomous scope.


## Flame exact-head CI and local acceptance handoff — 2026-12-19

- **Code/test HEAD verified:** `6f27087159d521c6c58061f698dd424f4d2e6849`.
- **Current catalog:** **232 source-level keys across 37 providers** — **96 read-only**, **134 approval-gated writes**, one temporary form-draft helper and one navigation helper. Runtime remains filtered by trusted context and permissions and capped at 192 definitions / 192,000 bytes. This is not a claim of full CRUD coverage across the 131-page inventory.
- **New safe diagnostics:** `workspace.ai.configuration.read` exposes only the manager-authorized runtime driver, configured/automatic model selection, bounded token limits and boolean ASR/TTS/live voice/document-sandbox readiness. It never returns endpoints, hostnames, file paths, tokens, API keys, headers or secrets, and execution is rejected as a read-only tool.
- **Shared memory search:** `workspace.memory.search` requires trusted active business Workspace + `workspace.view`; members receive normal notes only and confidential notes are included only after a manager-permission recheck. Search output is capped to five excerpts of 800 characters and marked untrusted.
- **Memory lifecycle:** private-owner and Workspace-manager create/update/delete actions are consent/approval gated, scope-isolated, encrypted at rest and revision-checked. Workspace mutations require `workspace.manage`; confidential notes remain manager-only.
- **Knowledge source lifecycle:** manager-only bounded catalog, confirmed deletion, failed local PDF/image retry and title-only metadata update; each mutation uses a content/lifecycle revision and a per-source lifecycle lock, with database row-lock revalidation. Title-only changes preserve file bytes, checksum and chunks.
- **Exact-head CI for `6f27087159d521c6c58061f698dd424f4d2e6849`:**
  - Tests / quality run `50532549396`, job `155923021330`: **success**. PHPUnit: **1,465 tests**, **14,080 assertions**, **13 skipped**; quality/static step completed successfully.
  - MySQL 8.4 run `50532549416`, job `155922124771`: **success**.
  - Security audit run `50532549347`, job `155922110273`: **success**.
  - AI browser/API approval lifecycle run `50532549382`, job `155922109891`: **success**.
  - Live Qwen inference, Piper/Whisper round trip and gated external staging-load checks were **skipped** by CI; no live-service verification is claimed.
- **Local status:** CI is green, but Windows/WAMP user acceptance has not been run. A separate local acceptance guide is added at `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`. It uses a fresh checkout directory and a dedicated test database; it must not switch, reset or overwrite `C:\\wamp64\\www\\lenya`.
- **Protected refs refreshed:** `development` = `509d29f64eb01c2ac112a4fc832494fa960ce25f`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains diverged: **1,507 ahead / 1,058 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was changed.
- **PR #166:** OPEN / Draft / unmerged; head = `6f27087159d521c6c58061f698dd424f4d2e6849`, base = `development`. Do not merge or rebase.
- **Next / local handoff:** use the new LOCAL-ACCEPTANCE guide. Clone the feature branch into `C:\\wamp64\\www\\lenya-flame-full-application-intelligence`, configure a separate database `lenya_flame_test`, then install dependencies, migrate only that test database, build frontend and start a local queue worker. Preserve the existing development checkout and its database. Confirm PHP CLI/Apache versions, Composer, Node/npm, local Ollama and optional Voice services on the target PC. Keep live external services disabled unless explicitly configured and approved.
- **Completion definition:** do not call the branch 100% complete or locally accepted until the user has verified login, dashboard, AI chat/tool calls, memory isolation, document upload/search/reprocess, approvals, queues and optional voice on the Windows/WAMP checkout.


## Documentation handoff ref confirmation — 2026-12-19

- Current branch tip after the acceptance-guide/checkpoint documentation commit: `5854b2292115de3cabdb066c5ea3aed8b10555ae`.
- Latest code/test revision remains `6f27087159d521c6c58061f698dd424f4d2e6849`; the newer commit only adds the two checkpoint updates and `LOCAL-ACCEPTANCE.md`.
- PR #166 currently follows branch tip `5854b2292115de3cabdb066c5ea3aed8b10555ae` and remains OPEN / Draft / unmerged.
- Latest compare with `development`: **1,508 ahead / 1,058 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- No further code changes were made after the successful exact-head CI. Windows/WAMP user acceptance remains the only outstanding release gate for the isolated local handoff described above.


## Flame plain-text knowledge ingestion handoff — 2026-12-19

- Feature branch code/test commit: `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5`; branch: `feature/flame-full-application-intelligence`.
- Added `workspace.knowledge.source.create_text`: manager-only active business Workspace, `workspace.manage`, explicit `confirm_ingest=true`, separate approval, content-free preview, 2,400 Unicode characters / 9,600 UTF-8 bytes, encrypted action arguments and encrypted knowledge-source storage with searchable chunk indexing.
- Added feature tests for approval gating, manager-only access, preview privacy, encrypted storage/indexing and size/confirmation failures; added PromptComposer contract assertions. Exact-head tests and four GitHub Actions jobs were still in progress at the last check: tests `50550380427`, MySQL `50550380682`, security `50550380450`, browser/API `50550380477`. No passing claim until results complete.
- Inventory: 233 keys / 37 providers (96 reads, 135 approved writes, one form draft, one navigation helper). Not full CRUD parity.
- Protected refs unchanged: development `da090896ae49c07d472dd3ad81214db5a6338152`; main `0339f608ea3055254128e7008210a1311838a14d`. PR #166 open/draft/unmerged. Divergence: 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Local WAMP and live voice/model acceptance remain pending.
- Next: validate exact-head Actions results; fix failures, then continue closing audited capability gaps.


## Flame text-ingestion regression handoff — 2026-12-19

- Current implementation/test commit: `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9` on `feature/flame-full-application-intelligence`. The regression verifies the pending chat response is content-free, persisted action arguments are encrypted at rest, and the stored preview contains only Workspace/title/size metadata.
- Input bound is 2,400 characters / 9,600 bytes because the shared tool-schema validator caps strings at 4,096 characters and serialized arguments at 16 KiB. Do not raise this tool limit without changing/reviewing the validator limits.
- Exact-head CI is pending: tests `50550527770`, MySQL 8.4 `50550527710`, security audit `50550527704`; no browser/API run was present in the last exact-head query. Older `e6adad39...` workflow results do not validate this latest commit.
- Inventory: 233 keys / 37 providers (96 reads, 135 approval-gated writes, 1 draft helper, 1 navigation helper). The 131-page inventory is not full CRUD parity.
- development `da090896ae49c07d472dd3ad81214db5a6338152` and main `0339f608ea3055254128e7008210a1311838a14d` remain untouched; PR #166 open/draft/unmerged; branch divergence 1,510 ahead / 1,060 behind. No merge or rebase.
- WAMP and live voice/model acceptance remain pending. Next: verify this exact commit's CI and resolve failures, then continue remaining audited gaps.


## Flame PromptComposer syntax fix handoff — 2026-12-19

- Current code/test commit: `86159f8b11b9f833ef622e1809cc0e02d7b9a362`.
- Previous exact-head test commit `8edd0fb0...` failed because PromptComposer had a missing comma between adjacent system-prompt array strings; CI reported PHP ParseError at line 19 with cascading test failures. Do not represent that run as green.
- `86159f8b11b9f833ef622e1809cc0e02d7b9a362` adds the missing comma. Its exact-head CI was queued/in progress at last poll: tests `50550796197`; MySQL `50550796192`; browser/API `50550796209`; security `50550796185`. Wait for these exact runs before marking success.
- Text ingest implementation stays manager-only, approval-gated, encrypted, preview-content-free, capped at 2,400 chars / 9,600 bytes. Inventory 233 keys /37 providers, not full CRUD parity.
- development `da090896ae49c07d472dd3ad81214db5a6338152` and main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open/draft/unmerged. Divergence 1,510 ahead /1,060 behind. No merge/rebase.
- WAMP and live voice/model acceptance pending. Next: verify exact-head CI then continue knowledge read guidance/page gaps.


## Flame source-title and date-regression handoff — 2026-12-19

- Latest code/test commit: `e5884b3485ed4315341d2e000b2e67006338ed73`.
- Preview now uses `source_title` to avoid collision with the generic action title; the sanitized approval summary explicitly names the intended source but excludes its content. Regression verifies the title is visible and text is hidden in both pending response and stored preview.
- Regression also verifies indexed knowledge chunk content is encrypted at rest (raw DB ciphertext differs from source text; decrypted model cast returns the original).
- Prior exact-head commit `86159f8b...` ran 1,467 tests / 14,049 assertions: 5 failures / 13 skipped. One was the newly introduced title expectation and is fixed. Four were date-boundary failures in cheque-aging/reminder and hospitality/restaurant report tests due app-timezone test fixtures and organization-timezone calculations near midnight; only those test methods now freeze time at noon.
- New exact-head CI queued at 23:01:38Z: tests `50551184948`, security `50551184969`, browser/API `50551184980`, MySQL `50551184935`. Await actual results.
- The 2,400-character / 9,600-byte bound, manager-only Workspace scope, separate explicit approval, encrypted action/source/chunk content and content-free preview remain in place. Binary upload/content replacement still open.
- Inventory 233 tools / 37 providers; not full CRUD parity. development `da090896ae49c07d472dd3ad81214db5a6338152` and main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open/draft/unmerged, no merge/rebase; divergence 1,510 ahead /1,060 behind.
- WAMP/live model/voice acceptance pending. Next: verify exact-head workflows and continue remaining read-only knowledge-search/page gaps.


## Flame knowledge-search handoff — 2026-12-19

- Current code/test commit: `08d81e011c57f408b0d65114d509e4f538d77898`.
- PromptComposer now directs Flame to use the existing read-only `workspace.knowledge.search` tool only when registered, with focused 2–500 character queries and at most five short results (default three). Titles/excerpts remain untrusted data; identify source titles; hide internal refs/IDs/files/checksums/paths; never imply excerpts are complete documents.
- New contract assertions and operation matrix documentation added. Existing tool still enforces active Workspace membership, read permission and bounded source attribution.
- Text ingest remains manager-only, separately approval-gated and limited to 2,400 chars / 9,600 bytes; action args, source file and indexed chunks are encrypted; approval summary shows source title but not document content. Binary upload/content replacement not provided.
- Four near-midnight tests now pin time to noon in only the affected methods. The preceding `86159f8b...` run failed with five tests (one title-display assertion plus four date rollover failures). Fixes are included in `e5884b3485ed4315341d2e000b2e67006338ed73`, but e588 exact-head runs were not confirmed green.
- Exact-head CI for this commit queued/running at 23:03:29Z: tests `50551373332`, security `50551373380`, browser/API `50551373330`, MySQL `50551373419`.
- Inventory 233 tool keys /37 providers; not full CRUD parity for all 131 pages. development `da090896ae49c07d472dd3ad81214db5a6338152`, main `0339f608ea3055254128e7008210a1311838a14d` unchanged; PR #166 open/draft/unmerged; divergence 1,510 ahead /1,060 behind; no merge/rebase.
- WAMP/live model/voice acceptance pending. Next: verify exact-head CI and continue remaining capability gaps.


## Flame text-source replacement handoff — 2026-12-19

- Latest code/test SHA: `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` on `feature/flame-full-application-intelligence`.
- Added manager-only `workspace.knowledge.source.replace_text` for ready TXT/Markdown/CSV. Requires active business Workspace, `workspace.manage`, `confirm_replace=true`, exact source timestamp/revision and separate explicit approval. Preserves source ID/title, caps at 2,400 characters / 9,600 bytes, encrypts source file and search chunks, excludes new content from preview and reports old-file cleanup via `cleanup_pending`. PDF/image replacement and binary upload remain unsupported.
- Tests verify no mutation before approval, content-free preview/chat response, encrypted action arguments/file/chunks, approved replacement, stable source ID/title, old source cleanup, stale revision rejection, missing confirmation, size limit and manager-only access. Prompt contract tests and catalog/coverage/page inventory updated to **234 keys / 37 providers** (96 reads, 136 approved writes, one form draft, one navigation helper).
- Exact-head CI for `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` all passed: SQLite/quality `50553978026` (1,469 tests / 14,164 assertions / 13 skipped; integrity/workflow/migration/static/API contract/frontend build success; separate loyalty job skipped), MySQL 8.4 `50553978042` (1,468 passed / 1 skipped), browser/API `50553978096` (success), security `50553978063` (success). Live Qwen/Piper/Whisper and external staging load were skipped.
- `development` `da090896ae49c07d472dd3ad81214db5a6338152` and `main` `0339f608ea3055254128e7008210a1311838a14d` unchanged. Comparison: 1,523 ahead / 1,060 behind (diverged). PR #166 OPEN / Draft / unmerged, base development. No merge/rebase.
- Windows/WAMP local acceptance and live model/voice acceptance remain pending. Do not alter existing `C:\\wamp64\\www\\lenya` development checkout.
- Next: continue binary document ingestion and versioning only after safe separate file lifecycle design; audit remaining page/action gaps and prepare isolated WAMP acceptance.


## Flame PDF/image version promotion handoff — 2026-12-19

- Estimated overall Flame completion: **66%**. This is a working estimate, not a test-based completeness metric. The source inventory is now **235 unique model-facing keys across 37 providers** (96 reads, 137 approval-gated business writes, one form-draft helper and one navigation helper). The 131-page map is not full CRUD parity.
- Code/test commit: `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`. Current feature branch/PR head after the documentation updates: `2f9fd6ee24ca36698d4c95a94fdbceaf58bc2fdb`. Code and tests were committed before the documentation-only updates.
- Added domain method `KnowledgeSourceManager::promoteDocumentVersionIfRevision` and manager-only action `workspace.knowledge.source.promote_version`. It accepts an already-uploaded, fully processed candidate only; it does not upload binaries. Both documents must be ready, have current exact revisions, belong to the same PDF/image family, have distinct content checksums, and contain searchable chunks. Execution verifies the two encrypted local files by decrypting them and comparing SHA-256 checksums, then atomically marks the old source `superseded`, retains its encrypted bytes/chunks, and activates the candidate as the next version with the canonical title.
- The management catalog now returns `version_number` and `is_current_version`, supports `status=superseded`, and remains manager-only. Previous versions are retained for history but excluded from current knowledge retrieval. Upload still uses the normal authenticated Workspace knowledge UI.
- Added two feature tests: approved PDF promotion/history retention and rejection of missing confirmation, stale candidate revision and cross-family replacement. Extended the manager-only discovery test to assert that regular members cannot discover version promotion.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md` to reflect 235 keys and the new operation. Local Windows/WAMP acceptance was not run and remains pending.
- Exact-code-head GitHub Actions for `979a6759d6a1b827f8a92eaa10279b2ec538ac0d` at last inspection: tests run `50558988528` pending (no job payload yet); browser/API `50558988529` in progress, job `156004940064`; security `50558988550` in progress, job `156004942880`; MySQL `50558988559` queued, job `156004943155`. No passing result is claimed for this new code yet.
- PR #166 remains **OPEN / Draft / unmerged**, base `development`. Branch comparison is diverged: **1,528 commits ahead / 1,070 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge, rebase or change to `development` or `main` was performed. Never merge without explicit user authorization.
- Next: inspect the four exact-code-head workflow results and fix any failures; then continue the remaining audited page/action gaps, investigate a bounded approval-safe binary-ingestion design, and keep AI runtime/voice configuration writes and local WAMP acceptance explicitly pending.

## Flame approved PDF/image version restoration handoff — 2026-12-19

- Added `KnowledgeSourceManager::restoreDocumentVersionIfRevision` and manager-only action `workspace.knowledge.source.restore_version` to `WorkspaceKnowledgeSourceManagementToolProvider`.
- Restore requires a ready active version and a superseded historical version from the same version-group UUID, exact current timestamp/HMAC revision for both sources, explicit confirmation and a separate action approval. Execution shares the document lifecycle lock with promotion, locks both rows in deterministic order, verifies both retained encrypted files against their SHA-256 checksums and verifies both encrypted searchable indexes exist.
- Restore appends a new version number rather than moving the sequence backwards; the historical file is reactivated under its canonical title and records `restored_from_version_number`. The former active source becomes superseded. No encrypted file or chunk is deleted.
- Tests: extended the promotion flow to restore version 1 as version 3 after promoting version 2; verifies active/superseded metadata and both retained files/chunk sets. Added rejection coverage for missing confirmation and unrelated version-group ID. Non-manager discovery checks now exclude both promote and restore actions.
- Latest exact code/test commit: `5868be44bac908dc8a262646699e71711f272174`. CI for this exact commit has been queued: workflows `50559354315` (security), `50559354316` (MySQL) and `50559354339` (tests); at last inspection security was in progress, MySQL queued and the test job had not yet been created. Do not claim these checks green until fetched.
- Earlier promotion-only code/test SHA `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`: security and browser/API succeeded, MySQL was cancelled, and the full SQLite quality job remained in progress. This is not a complete green CI run.
- Branch remains `feature/flame-full-application-intelligence`; PR #166 open/Draft/unmerged, base `development`. Current divergence at latest ref inspection: **1,554 ahead / 1,070 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. Observed refs: feature `44bd3ac2947fda29f83659514ff9d627a0659f91`, development `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1`, main `0339f608ea3055254128e7008210a1311838a14d`. `main` remains unchanged; no branch update was made by this task outside the feature branch., merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; `development` and `main` were not changed.
- Local Windows/WAMP, live Qwen/Piper/Faster-Whisper and the remaining 131-page CRUD/action gaps remain pending. Next: verify all exact-head workflows for `5868be44bac908dc8a262646699e71711f272174`, resolve failures, then continue remaining audited page/action gaps and isolated WAMP acceptance.

## Latest CI correction — 2026-12-19

- SQLite full-suite run `50559354339` on the prior code/test SHA `5868be44bac908dc8a262646699e71711f272174` failed because the provider catalog had a missing comma between the promotion and restore tool definition arrays. The resulting `ParseError` at `WorkspaceKnowledgeSourceManagementToolProvider.php:504` prevented the provider from loading and caused cascaded tool-registration failures. This was the common root cause of the 55 assertion failures and 180 errors; do not treat them as independent feature regressions.
- Fixed the array separator in `app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php`. Fix commit and latest code/test SHA: `c0cf31d80640eb2a1051a68b499023e8b051ddfd`.
- Fresh exact-head CI is running for the fix SHA: `50559747907` tests, `50559747944` real AI browser/API and approval lifecycle, `50559747965` MySQL 8.4 and `50559748050` security. At last inspection all four were in progress; no green result is claimed yet.
- Previous failed SQLite totals: 1,472 tests, 11,515 assertions, 180 errors, 55 failures, 13 skipped. Fix the syntax error first, then inspect the fresh runs for independent failures. The previous MySQL attempt on the pre-fix SHA was cancelled.


## Flame knowledge version history read handoff — 2026-12-19

- Added manager-only read tool `workspace.knowledge.source.history.read` to `WorkspaceKnowledgeSourceManagementToolProvider`; it reads a maximum of 20 entries for a selected source and is scoped to the authenticated active business Workspace plus the source retention window.
- Added `KnowledgeSourceManager::listVersionHistoryForManagement`. It resolves version group UUID internally and never returns it. Non-versioned source returns one history entry; promoted/restored histories include grouped versions. Response contains only source ID, canonical title, MIME type, status, version number, current-version flag, lifecycle timestamps and opaque management revision.
- No original filename, checksum, raw metadata, storage path, encrypted file or document content is returned. Non-manager discovery remains denied.
- Tests extend catalog security test for single-entry history, promotion/restore test for multi-version history, safe output, and non-manager access.
- Latest feature branch code HEAD recorded: `8c8751dfb6b9905f3071369a680b684cf1774724`. CI for this latest code is not yet complete; earlier SHA `79da30be2b7f84cae5d75bb76a8059cafa51a730` was cancelled when this feature was added. Do not claim latest-head tests green until fresh SQLite, MySQL 8.4, security and browser/API/accessibility workflows finish.
- PR #166 remains open / Draft / unmerged, based on `development`. Never merge or rebase without explicit authorization. Main/development remain outside this task's edits.
- Next: verify current feature-head CI; fix failures, then continue remaining audited page/action gaps and isolated Windows/WAMP acceptance.


## Flame continuation checkpoint — 2026-12-19/20

- Current task branch: `feature/flame-full-application-intelligence`.
- Current feature HEAD: `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`. PR #166 remains OPEN / Draft / UNMERGED, base `development`.
- Reference state at this checkpoint: `development` = `4abfec3d804688cd7e00721346ae2904976e0114`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison is diverged: 1,576 ahead / 1,140 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; no update to `main` or `development`.
- Flame source inventory: **237 unique keys / 37 providers** (97 read-only, 138 approval-gated business writes, one temporary form-draft helper, one authorized navigation helper). This remains a source-level count, not full CRUD parity for all 131 pages or a guarantee every definition appears in a single model turn.
- Knowledge-document lifecycle now includes manager-only catalog, safe version-history read, approval-gated PDF/image promotion and restoration. Version history read is bounded (1–20), Workspace/retention scoped and returns safe metadata only; no filename, storage path, checksum, raw metadata or document content is exposed. Promotion/restoration verify two current revisions and encrypted-file integrity; prior source/chunks remain encrypted and retained.
- A faulty intermediate history-tool edit had malformed/truncated the Provider file. The file is now restored from the last verified promotion/restore implementation and the history constant, route, definition and preview method were re-added at the correct positions. The current Provider is 77,629 bytes / 1,495 lines, one class, 9 definitions, with no known malformed revision-pattern line. Do not reapply the previous range-replacement patch.
- Latest exact-head CI for `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`: `50561720901` browser/API/approval lifecycle (in progress; job `156013585790`, frontend/browser dependencies installing), `50561720922` MySQL 8.4 (in progress/queued), `50561720932` full tests (queued), `50561720870` security audit (Composer/npm audits completed successfully; cleanup was still running). Do not mark the branch green until all exact-head workflows finish.
- Latest completed browser run against the preceding malformed-history build failed because the provider catalog could not parse at its history definition; this is superseded by the restored Provider in the current HEAD. The earlier SQLite run also found a test preview assertion accessing the wrong response shape; it was corrected to read the persisted `AiActionRun::preview`. Re-run current exact-head tests to validate both corrections.
- Updated/current files across this tranche: `app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php`, `app/Ai/Knowledge/KnowledgeSourceManager.php`, `tests/Feature/Ai/Actions/WorkspaceKnowledgeSourceManagementToolTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, Flame checkpoint documents and `LOCAL-ACCEPTANCE.md`.
- Estimated overall Flame completion: **67%** (rough working estimate only; not a measured metric). Remaining high-priority work: current-head CI and fixes; remaining audited page/action gaps; a safe, authenticated binary-ingestion path if product policy permits; runtime/voice operator integration checks; isolated Windows/WAMP local acceptance. Do not claim full CRUD parity or local readiness yet.
- Next: collect all four workflows for current HEAD and fix any failures; then continue from this checkpoint without repeating completed lifecycle work.


## Flame continuation checkpoint — cost-center rename and CI rerun (2026-12-20)

- Active task branch: `feature/flame-full-application-intelligence`.
- Latest code/test commit at checkpoint creation: `68e1b533124b29d0a8827f64185911d8e51544d8`. Documentation updates follow as separate commits; inspect the branch ref before resuming.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Latest comparison before these docs commits: **1,590 ahead / 1,140 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. `main` and `development` were not modified by this task; no merge or rebase was performed.
- Provider inventory: **238 unique keys / 37 providers** (97 read-only, 139 approval-gated business writes, one temporary form-draft helper, one authorized navigation helper). This is a static source count; it is not proof of full CRUD across all 131 pages or of every key being sent to a single model turn. Runtime catalog remains bounded at 192 definitions / 192,000 bytes.
- New capability: `finance.cost_center.update` allows only a cost-center display-name change. It requires `finance.manage`, an active Workspace, the latest selector/revision from the directory and separate action approval. Preview is read-only. Execution calls `SetFinancialReferenceStatus::renameCostCenter`, rechecks active membership, branch access and revision under Workspace/cost-center row locks, and records `financial.cost_center.renamed`. Cost-center code, branch, balances, transactions and ledger entries are unchanged. Delete/code/branch reassignment remain unavailable.
- Regression: `tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php` now covers the approved rename lifecycle after status change, preservation of code/branch/status, stale-revision rejection and existing non-member denial.
- Knowledge-source features already present on this branch: manager-only bounded catalog/history, approved plain-text source lifecycle, PDF/image promotion and restoration with dual source revisions, encrypted-file checksum checks, retained prior encrypted versions/chunks and separate approvals. Binary upload itself still uses the authenticated Workspace UI.
- Latest exact code/test CI on `68e1b533124b29d0a8827f64185911d8e51544d8`: tests run `50562721092` / quality job `156016699181` in progress (full SQLite PHPUnit suite); MySQL run `50562721177` / job `156016700821` in progress (MySQL 8.4 migration step); security run `50562721136` completed successfully (Composer and npm dependency audits). A separate browser workflow was not triggered for this test-only fix commit. The preceding code commit `7623997cfcf1653da37ae7e92bf9457bab983255` has browser run `50562569559`; Assistant4 browser/accessibility and browser-to-Laravel API steps passed, and the real approval-lifecycle step was still running at last inspection.
- Previous SQLite failure on `7623997...` was a PHP parse error in the cost-center test file caused by a doubled namespace escape. Fixed in `68e1b533...`; the exact-head test run must confirm the fix and all rename tests.
- Updated in this tranche: `app/Services/Financial/SetFinancialReferenceStatus.php`, `app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php`, `tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php`, action catalog, operation matrix and page inventory.
- Estimated overall Flame completion: **68%** (rough working estimate, not a measured metric). Remaining work includes exact-head CI completion/fixes, remaining audited page/action gaps, safe authenticated PDF/image upload design, live runtime/voice integration checks and isolated Windows/WAMP acceptance. Full 131-page CRUD parity and local readiness are not claimed.
- Next: collect final SQLite/MySQL and browser job results; repair any failures, then resume from this checkpoint without redoing the knowledge-version lifecycle or cost-center rename work.


## Flame audit-event correction — 2026-12-20

- Latest code/test commit: `d85c0faf82cd79e2e4641994a524c6f2913f6a15`. It includes the cost-center rename workflow, the allowlisted audit event `financial.cost_center.renamed`, bounded audit metadata normalization for `name_before` / `name_after`, and a regression assertion that the audit row is created with the correct subject and safe metadata.
- SQLite run on preceding commit `68e1b533124b29d0a8827f64185911d8e51544d8` completed 1,473 tests / 14,264 assertions but found one error: the new event key was missing from `RecordAuditEvent::SUBJECT_TYPES` and `METADATA_KEYS`. The cost-center write and audit are in one transaction, so the unsupported audit event caused the transaction to roll back. Added the subject mapping, exact metadata allowlist, and validation that both names are non-empty strings no longer than 120 characters.
- Latest exact-head CI for `d85c0faf82cd79e2e4641994a524c6f2913f6a15`: security run `50563031043` succeeded (Composer + npm dependency audits); MySQL 8.4 run `50563031034` / job `156017716670` is in progress (container and PHP setup succeeded; migration step pending/in progress); full SQLite tests run `50563031121` is pending/queued. Browser approval lifecycle previously passed on code commit `7623997cfcf1653da37ae7e92bf9457bab983255` (run `50562569559`); browser has not yet been rerun on this latest audit-only code/test change.
- Current task branch remains `feature/flame-full-application-intelligence`; PR #166 is OPEN / Draft / UNMERGED, base `development`. Never merge or rebase without explicit authorization. `main` remains unchanged, and `development` was not modified.
- Source inventory remains 238 keys / 37 providers (97 reads, 139 approval-gated business writes, one form-draft helper, one navigation helper). Estimated overall Flame completion remains 68% as a rough estimate; this is not full CRUD parity or local readiness.
- Next: collect the exact-head MySQL and SQLite outcomes, fix any remaining failures, and then continue the audited 131-page operation gaps and isolated Windows/WAMP acceptance.


## Cross-database audit assertion correction — 2026-12-20

- Cost-center domain/service and audit allowlist are validated by the MySQL 8.4 run. The complete MySQL suite reached **1,471 passed, 1 failed, 1 skipped (13,722 assertions)**; the sole failure was only the new audit test comparing JSON object key order. MySQL's JSON column returned the same `name_before` / `name_after` values in a different key order, which is not semantically significant.
- Fixed the regression to assert each decoded metadata field independently rather than comparing PHP associative arrays by insertion order. Test-only fix commit: `efdb3567b30471ecc979001ed197e6cffaebb270`.
- Fresh exact-head workflows for `efdb3567b30471ecc979001ed197e6cffaebb270`: tests `50563525462` (pending), MySQL 8.4 `50563525470` (in progress), security audit `50563525468` (in progress). Do not mark the suite green until these finish.
- The previous exact-head SQLite suite `50563031121` was still running when last inspected; no pass/fail result is claimed for it yet.
- No production code change was needed for this correction; the audit event is allowlisted, validated and recorded inside the same transaction as the cost-center rename.
