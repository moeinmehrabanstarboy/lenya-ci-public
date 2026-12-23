# Checkpoint — Workspace Sidebar Redesign

- Date: 2026-12-18
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `development`
- Implementation commit: `0de30a640c92cbffd553bbe897d659e4340f91cb`
- Main observed during this work: `0339f608ea3055254128e7008210a1311838a14d` (not modified).

## Delivered
- Reworked `resources/js/components/app-workspace-navigation.tsx` into a contextual workspace rail with brand identity, active-workspace card, navigation overview, command-center entry, grouped navigation, active-route treatment, and branch summary.
- Added explicit React-controlled group expansion with `aria-expanded` / `aria-controls`; the active route's group is opened when navigation changes.
- Reused the existing `buildShortcutGroups` permission-aware source of truth, Inertia links/prefetch, and branch-setup dialog behavior.
- Connected the sidebar command trigger to the existing shared Command Center state in `app-sidebar-layout.tsx`.
- Added isolated styles in `resources/css/app-workspace-sidebar.css`; semantic design tokens, RTL, collapsed rail, responsive breakpoint, focus-visible and reduced-motion behavior are retained.
- Expanded `tests/Frontend/SPA/navigation-contract.test.mjs` for the new navigation architecture.
- No AI/Flame source, styles, or behavior were changed.

## Files
- `resources/js/components/app-workspace-navigation.tsx`
- `resources/js/layouts/app/app-sidebar-layout.tsx`
- `resources/css/app-workspace-sidebar.css` (new)
- `tests/Frontend/SPA/navigation-contract.test.mjs`
- This checkpoint file.

## Validation
- GitHub Actions for implementation commit `0de30a640c92cbffd553bbe897d659e4340f91cb` were observed queued/pending/in-progress at the last poll: security-audit, tests, operations-mysql, fakap-workspace-browser, settings-browser. No result is claimed as passing.
- Local Node tests, TypeScript, build, and visual/manual browser review have not been run in this environment.
- A prior line in `docs/DEVELOPMENT_CHECKPOINT.md` incorrectly called `006b1936a25bca8fa366bfcbc29a14f6ec359a71` the final HEAD. The actual starting branch HEAD for this task was `dab0ab3f738f8062fab452582ac8fd0beab4a553`; this companion checkpoint records the reconciliation without rewriting the large historical checkpoint file.

## Next
1. Poll CI on the latest development HEAD and fix only evidence-backed failures.
2. Verify keyboard traversal, group expand/collapse, active route behavior, RTL, dark/light themes, narrow viewport and collapsed rail in a real browser.
3. Keep AI/Flame paths untouched.
4. Work only on `development`; do not merge or modify `main` without explicit authorization.


## اصلاح شلوغی، انیمیشن زیرمنو و اسکرول نامرئی — 2026-12-18

- مبنای این مرحله: `8dffb5394a8d2669a91ca8e42d7c98b003bdbfce` روی `development`.
- گروه‌ها به آکاردئون تک‌باز تبدیل شدند؛ هم‌زمان فقط یک دسته باز است و با تغییر مسیر، دستهٔ مرتبط باز می‌شود.
- توضیحات ثانویه و شمارنده‌های تکراری از ردیف دسته‌ها حذف شدند.
- باز و بسته‌شدن زیرمنوها با انیمیشن ارتفاع شبکه‌ای، محوشدن و جابه‌جایی کوتاه انجام می‌شود؛ hover آیکون‌ها و آیتم‌ها نیز بازخورد ظریف دارد.
- نوار اسکرول در WebKit، Firefox و حالت سازگار MS مخفی است؛ خود اسکرول حفظ می‌شود.
- reduced-motion رعایت شده است.
- تست‌های قراردادی برای آکاردئون تک‌باز، پنل انیمیشنی و scrollbar نامرئی به‌روز شدند.
- تست واقعی هنوز اجرا نشده؛ نتیجه CI باید روی commit نهایی بررسی شود.
- AI/Flame بدون تغییر؛ main دست‌نخورده؛ بدون ادغام.


### تکمیل دسترس‌پذیری و اعتبارسنجی ساختاری
- پنل بسته با `visibility: hidden` از ترتیب فوکوس و دسترس‌پذیری بصری خارج می‌شود و هنگام بازشدن با همان گذار نرم ظاهر می‌شود.
- پارامتر بلااستفادهٔ map حذف شد.
- تست قراردادی اکنون به‌جای قرارداد قدیمی `hidden`، آکاردئون انیمیشنی و مخفی‌بودن scrollbar را بررسی می‌کند.
- CI برای commit پیاده‌سازی قبلی هنوز در این لحظه run تازه‌ای گزارش نکرده است؛ تست‌های محلی/مرورگر اجرا نشده‌اند.

- در پنل بسته، لینک‌ها و دکمه‌های زیرمنو با `tabIndex=-1` از ترتیب پیمایش صفحه‌کلید خارج می‌شوند؛ با بازشدن گروه دوباره قابل پیمایش‌اند.


## وضعیت نهایی این دور اصلاح — 2026-12-17

- آخرین commit کد: `d3ac071191d0a62b755163f7985d430c56236f87`.
- شاخه فعال: `development`.
- تغییر نهایی دسترس‌پذیری: لینک‌ها و دکمه‌های داخل گروه بسته با `tabIndex=-1` از ترتیب Tab خارج می‌شوند؛ تست قراردادی تعداد هر دو مورد را بررسی می‌کند.
- بررسی ساختاری فایل‌ها از GitHub انجام شد؛ اجرای محلی Node/TypeScript/build/browser در این محیط در دسترس نبود.
- برای commit نهایی، GitHub Actions هنوز run قابل مشاهده‌ای برنگرداند؛ بنابراین نتیجه تست سبز تأیید نشده است.
- آخرین main مشاهده‌شده: `0339f608ea3055254128e7008210a1311838a14d`؛ بدون تغییر.
- کارهای باقی‌مانده: اجرای `npm run test:frontend` (یا اسکریپت متناظر پروژه)، typecheck/build و مرور واقعی باز/بسته‌شدن گروه‌ها، فوکوس صفحه‌کلید و اسکرول در مرورگر.


## Sidebar active-location polish — 2026-12-18

- Previous development HEAD: fa06aa9ad127955ebd0a4fc7f213f7d3ee14425c; active-location implementation commit: 3a374e355f6f6e2226a2132ebfcf10b0628c9aa6.
- Removed the “ناوبری هوشمند” label and redundant navigation counts; retained the command-center search.
- Route matching now requires an exact path or a slash-delimited child path.
- Current group and destination have clear active styling and semantic location markers.
- Updated files: app-workspace-navigation.tsx, app-workspace-sidebar.css, navigation-contract.test.mjs, and both development checkpoint documents.
- Tests updated but not executed in this environment; browser verification remains pending.
- AI/Flame untouched; main untouched; no merge.


## Platform announcements — 2026-12-18 (backend foundation)

- Base HEAD: `5a5f39fe09a21e52eff15ad834e8271422e527cb`; main observed as `0339f608ea3055254128e7008210a1311838a14d`.
- Added platform-admin-only publishing routes under the existing `EnsureGrowthPlatformAdmin` protected admin route group.
- Added persistent announcement and per-user recipient/read-state tables.
- Added admin publisher controller and authenticated inbox/read actions.
- Inertia shares a lightweight unread count and five recent announcements for the global header.
- Recipients are inserted in bounded batches (500) to avoid loading all users at once.
- Frontend surfaces and automated validation are the next step; no test result claimed yet.
- AI/Flame and main remain untouched; no merge.


## Announcement inbox UI — 2026-12-18

- Added a header bell dropdown with unread badge, recent items, mark-all-read action, and a 30-second Inertia refresh to surface new announcements without a full page reload.
- Added the announcements inbox to the sidebar with an unread count; platform admins also see a shortcut to the protected publishing screen.
- Added user inbox and platform-admin composer/history pages with distinct unread/read cards, empty states, timestamps, and pagination.
- Added frontend contract coverage to the package frontend-contract test script.
- UI implementation commit follows backend foundation `fa16653107d47661e8e2f0d24cb2e81ac15eaf1c`; test/build/browser execution still pending.


## Announcement feature — verified handoff

- Latest implementation HEAD: `a56971b78f01d8bf09c765edc8ef65f8eeafafc6` on `development`.
- Feature scope: platform-admin text publishing, per-user persistent inbox/read state, global header bell with unread badge and 30-second Inertia polling, sidebar entry/count, and admin publishing shortcut.
- New persistence: `platform_announcements` and `platform_announcement_user`; recipients are populated in batches of 500.
- Added user inbox and admin composer/history pages, routes, controllers, model, and frontend contract test registered in `test:frontend:contracts`.
- GitHub Actions snapshot at handoff: tests pending; frontend format, security audit, browser and database workflows running/in progress. No passing result is claimed yet.
- Local PHP migration, frontend contract suite, TypeScript check, build, and browser validation remain outstanding.
- Main last observed at `0339f608ea3055254128e7008210a1311838a14d`; unchanged. No merge.
- AI/Flame files were not included in the changed-file set.


## Local announcement migration / blank-page resilience — 2026-12-18

- Starting development HEAD: `67c02b5d41679ec2c728c9ac3d76f6de99a4c6b8`; main observed as `0339f608ea3055254128e7008210a1311838a14d`.
- Root-cause evidence: global Inertia shared props queried `platform_announcement_user` unconditionally for every authenticated request. A local database missing the new migration therefore returned a server error before the admin announcement page could render; the admin index also queried announcement tables directly.
- Added schema readiness checks to global announcement props and the admin announcement index. If either announcement table is absent, global props safely return an empty notification state and the admin page renders an explicit migration instruction instead of a blank 500 page. Publishing is disabled until schema is ready.
- Extended announcement contract test to assert schema guards and the setup-required UI.
- Changed files: `app/Http/Middleware/HandleInertiaRequests.php`, `app/Http/Controllers/Growth/PlatformAnnouncementController.php`, `resources/js/pages/admin/growth/announcements/index.tsx`, `tests/Frontend/Announcements/contract.test.mjs`, and this checkpoint.
- Tests/build/browser were not executable from this GitHub-only environment; no passing result is claimed. Run frontend contracts, PHP tests, typecheck and build in CI/local.
- AI/Flame untouched. Work remains on `development`; `main` unchanged; no merge.


## Announcement inbox blank-page fix — 2026-12-17

- Base checkpoint implementation HEAD: `0de30a640c92cbffd553bbe897d659e4340f91cb` on `development`.
- Confirmed root cause for `/announcements`: `AnnouncementInboxController::index` queried `platform_announcement_user` and `platform_announcements` without checking whether the migrations had been applied. The global Inertia middleware guard did not protect this page-specific controller.
- Added schema readiness checks for both tables before any inbox query. When tables are absent, the controller returns a valid empty Inertia payload and `setupRequired=true`, rather than throwing a missing-table exception.
- Added an explicit Persian setup notice on the inbox page with the `php artisan migrate` command. Normal inbox behavior remains unchanged once both tables exist.
- Added schema-guard and setup-notice assertions to `tests/Frontend/Announcements/contract.test.mjs`.
- Commits: controller fix `4b793df90203ec4aebf0438b510b3ac8c013e96d`; inbox UI `9ba600c5e51f3c4c335bb877e0b51ac5a7d45410`; contract test `8e59cd22781f10e1db21939e7583d7e95322ee34`.
- This checkpoint update is being committed separately after the implementation.
- Tests and browser verification have not been run in this environment. No passing result is claimed; run frontend contracts, PHP tests, typecheck/build, and verify `/announcements` locally.
- AI/Flame source and behavior untouched. All changes remain on `development`; `main` remains untouched; no merge.
- Next: verify CI for the final checkpoint commit, then pull `origin/development` locally and confirm both the missing-migration fallback and the normal migrated inbox.


### Final source validation correction — 2026-12-17

- Rechecked the committed PHP and test sources after the first pass and corrected escaping in the generated controller namespace/imports and JavaScript regex assertions.
- Final controller source correction commit: `8ecaa601e27dd7f1f426eb468bfb6ff0780ef27f`.
- Final contract test source correction commit: `60f00d86238430517e2ff380926cc3887f3b7513`.
- The earlier intermediate commits are superseded by these corrections. The final implementation behavior remains the same: safe empty inbox + migration guidance when either table is missing.
- Local execution is still unavailable here; do not treat source review as a passing test.


### Contract assertion alignment — 2026-12-17

- Adjusted the inbox contract assertion to match the controller's actual tenant-safe join alias `recipient.user_id`.
- Updated contract test commit: `0aad9b1757844549aca156ed68363cd42e8499b1`.
- This is a source-level correction only; no local test result is claimed.


## Announcement blank-page root cause — 2026-12-17

- Verified development HEAD before changes: `be814f8f9654555beff6e98c1fbcca921deab261`; main observed as `0339f608ea3055254128e7008210a1311838a14d`.
- Root cause in both `/announcements` and `/admin/growth/announcements`: `resources/js/app.tsx` already applies the persistent global layout `[AppLayout, AssistantShell]` to all standard pages, while both announcement page components wrapped their own content in another `AppLayout`. This duplicated the shell and could leave these pages blank/broken.
- Removed the redundant page-level `AppLayout` wrappers from both announcement pages; they now use the single global layout and retain their page content and props.
- Added a frontend contract test ensuring both announcement pages do not reintroduce a nested `AppLayout`.
- Implementation commits: `a6b924f990f73e3fb2bfec6a2ee7fc6d9790e507`, `86e97a99bdcbc2a0befdcf7eb4aef360eb4b375d`; contract test commit: `b8d4c11ad92ad51f004ff08e744455f254f86c9f`.
- Tests/build/browser validation have not run in this GitHub-only environment. CI must be checked before claiming the fix passed.
- No workspace data, database records, migrations, or AI/Flame code were changed. Main untouched; no merge.
- Next: inspect the final development head and CI, then ask for local browser confirmation only if needed.


## AI operational-coverage continuation and CI repair — 2026-12-18

- Active development branch: `development`. Code commit before this checkpoint update: `826bb98a9975d58a6919124379721d318497510e`.
- Protected main observed unchanged at `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains open and unmerged; do not merge it.
- Reconciled the separate `feature/flame-full-application-intelligence` branch against `development`: GitHub compare reports **diverged**, 801 commits ahead / 436 behind, with 82 changed files. The feature branch is not a safe fast-forward/cherry-pick target and its full history is not being transplanted. Keep it as a separate open draft until an explicitly authorized integration plan exists. No work was committed to that branch in this continuation.
- The development tree already contains the baseline AI action lifecycle, action registry, core workspace tools, navigation, memory/knowledge, and form-draft services. It does not contain the feature branch's separated vertical read provider/test suite; that gap must be addressed with development-native, isolated changes rather than importing the unrelated branch wholesale.
- CI failure diagnosis on prior development HEAD `b8d4c11ad92ad51f004ff08e744455f254f86c9f`: PHP formatting had no changed files; static quality failed because all three top-level async tests in `tests/Frontend/Announcements/contract.test.mjs` left the Promise returned by `test()` unhandled. Changed all three declarations to `void test(...)` in commit `826bb98a9975d58a6919124379721d318497510e`; assertion logic and application behavior are unchanged.
- Changed files in this continuation: `tests/Frontend/Announcements/contract.test.mjs`; this checkpoint.
- Exact-head CI for `826bb98a9975d58a6919124379721d318497510e`: tests run `50278229802`, MySQL 8.4 run `50278229891`, security audit `50278229830`. They were queued at the last inspection; **no passing result is claimed yet**.
- Separate latest feature-branch signals (not applicable as validation of development): tests run `50265859982` failed at changed-PHP formatting in `VerticalOperationsActionToolProviderTest.php`; MySQL 8.4 and security audit succeeded for that exact feature head `aca7881bdc28be27468d42f97ec5ce34a8b91011`. Browser did not run on that latest head. Earlier feature code/test runs reported a missing safe selector for restaurant reservation/waitlist reads; the feature branch subsequently added selectors and a privacy-focused test, but its latest tests remain blocked at formatting.
- Next actions: verify exact-head development CI; inventory the current development route/page graph and AI action registry against service methods/permissions; add only bounded, auditable operational operations on `development`, with server-side authorization, non-mutating preview, explicit approval, revision/idempotency and focused regression tests. Keep payments, settlements, payroll-sensitive records, security credentials, external side effects, destructive actions and bulk operations under dedicated human/domain controls. Update this checkpoint after each verified tranche.


## Flame application-intelligence continuation and Inertia v3 type repair — 2026-12-18

- Working branch: `development`. Source baseline before this checkpoint update: `cfab4e8972a884af7001c0da718b452b0706cbdc`.
- Flame read capability added on development: `manufacturing.order.details.read`. It reads through the existing `ManufacturingService::orderDetails`, rechecks active tenant/workspace membership, `manufacturing.view` and branch visibility, and returns bounded order/material/operation data only. Finance/account fields, operator identities and internal events are excluded. Regression coverage includes successful scoped reads and denial for a non-member.
- Earlier fixes: `ToolSchemaValidator` now accepts standard JSON Schema plain regex patterns as well as delimited regex patterns and validates RFC3339 `date-time`; the project-creation preview test now asserts its real payload contract instead of expecting a nonexistent `operation` field.
- Inertia v3 CI follow-up: `router.reload()` already preserves component state and scroll by default; removed unsupported `preserveScroll` from the reload options while retaining it on the explicit `router.patch` read-all action. The announcement frontend contract now covers both behaviors.
- Files in this checkpoint tranche: `app/Ai/Actions/ToolSchemaValidator.php`, `tests/Unit/Ai/Actions/ToolSchemaValidatorTest.php`, `tests/Feature/Ai/Actions/ProjectAccountingActionToolProviderTest.php`, `app/Ai/Actions/Providers/ActionsToolProvider.php`, `tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php`, `resources/js/components/notification-center.tsx`, `tests/Frontend/Announcements/contract.test.mjs`, and this checkpoint.
- Verified on the source candidate before the notification type fix: full SQLite PHPUnit suite, purchase-receipt integrity tests, SQLite workflow regression tests, SQLite migration rollback/reapply, browser/API/action approval lifecycle, AI document parser/knowledge lifecycle, and security audit all succeeded. The static job then exposed the single TypeScript error in `notification-center.tsx`; frontend contract/build steps were skipped after that failure.
- MySQL 8.4 migrations succeeded on the previous candidate; full MySQL Laravel suite was still running at the last poll. No MySQL pass is claimed yet.
- Latest `main` observed: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). Feature branch `feature/flame-full-application-intelligence` was not modified; PR #166 remains open Draft/unmerged. No merge, rebase or cherry-pick.
- Outstanding: run exact-head CI after the Inertia v3 typing correction; verify MySQL 8.4, PHP/static, OpenAPI, frontend contracts/build, browser/API and security; local WAMP visual smoke testing remains owner-side. Then continue the bounded project-details read capability using `ProjectAccountingService::dashboard` with finance, contract, payment, document and partner data excluded from the model DTO.


## Oxfmt correction and final verification continuation — 2026-12-18

- Working branch: \`development\`. Pre-format HEAD: \`655af9e369acca781cf422db7471487bdf8ff00b\`.
- Exact-head CI for \`655af9e...\`: SQLite full PHPUnit, purchase-receipt integrity, workflow regression and migration rollback/reapply all succeeded. MySQL 8.4 full Laravel suite and migration rollback/reapply succeeded. Security audit, Assistant 4 browser/axe, real browser-to-Laravel API/action/form lifecycle, Persian Piper/Whisper and live Qwen3.5 Persian generation/function-call tests succeeded.
- The aggregate \`tests\` workflow failed only at Oxfmt changed-file formatting for \`resources/js/components/notification-center.tsx\` and \`tests/Frontend/Announcements/contract.test.mjs\`; the static check stopped before TypeScript, OpenAPI, frontend contract and build steps. The earlier Inertia v3 type error is addressed in source, but exact-head typecheck has not yet been reached.
- Reformatted the two files to the repository Vite+ formatter settings (\`printWidth: 80\`, \`tabWidth: 4\`, \`singleQuote: true\`, \`semi: true\`, \`singleAttributePerLine: false\`). \`router.reload\` retains default state/scroll preservation; explicit read-all PATCH still uses \`preserveScroll: true\`.
- Updated files: \`resources/js/components/notification-center.tsx\`, \`tests/Frontend/Announcements/contract.test.mjs\`, and this checkpoint.
- Next: rerun exact-head CI and confirm Oxfmt, TypeScript, OpenAPI, frontend contracts/build, SQLite, MySQL, browser/API and security. Do not mark the frontend candidate merge-ready until all exact-head checks pass.
- \`main\` remains \`0339f608ea3055254128e7008210a1311838a14d\`; feature branch \`feature/flame-full-application-intelligence\` remains untouched at \`aca7881bdc28be27468d42f97ec5ce34a8b91011\`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.


## Local review-account provisioning — 2026-12-18

- Working branch: development; implementation baseline was 89dc3c01b3474cb76cc162ffe05f37e9fb10533d.
- Added app/Console/Commands/CreateLocalReviewUsers.php with the local-only command: php artisan lenya:seed-review-users --password=...
- The command provisions five idempotent test identities: Personal plan owner, Business plan owner, Growth plan owner, one shared branch employee, and a platform-admin account.
- Business account receives one real Business workspace and a main branch. Growth account receives two Growth workspaces and a main branch in each. The same employee identity is added as an active employee branch member to all three business branches, with matching tenant and workspace memberships and quota checks.
- Every identity receives its own personal tenant/workspace. The employee and platform-admin accounts retain the default Personal subscription; the other three owners are assigned the exact legacy plan codes personal, business, and growth.
- The requested plan codes are historical active plans and are no longer the published public catalog; the current published catalog is separately defined as start, growth_3, professional, and unpublished enterprise. The command deliberately uses the exact three legacy codes requested for compatibility testing.
- Platform admin is registered through the existing GROWTH_PLATFORM_ADMIN_IDS allowlist. In local, the command safely merges the test admin ID into .env and clears config cache; in testing, it only updates the in-memory config.
- The command refuses to run outside local / testing, accepts the password at invocation (no shared password is hardcoded in application code), verifies email locally, and is re-runnable without duplicating test tenants, workspaces, branches, or memberships.
- Added tests/Feature/LocalReviewUsersCommandTest.php to cover account plans, password hashing, business workspace counts, all three employee branch memberships, admin allowlist registration, and idempotent reruns.
- PHP syntax checks (php -l) passed for both newly authored PHP files in the tool container. Full Laravel / MySQL / SQLite tests and the local WAMP command have not been executed here.
- Exact-head CI for test commit 1eba42a308b4921704d20996f4296bfd96abefe3 was pending for tests and in progress for security-audit and operations-mysql at last inspection; no passing result is claimed.
- Latest main observed: 0339f608ea3055254128e7008210a1311838a14d (unchanged). All commits are on development; no merge, rebase, or cherry-pick was performed.
- Next: inspect exact-head CI results, correct any evidence-backed failures, then run the command locally after pulling origin/development and php artisan migrate.


### CI status refresh — 2026-12-18

- Rechecked the implementation/test commit 1eba42a308b4921704d20996f4296bfd96abefe3.
- security-audit completed successfully.
- tests remained pending and operations-mysql remained in progress at the latest poll; no passing result is claimed for either.
- The checkpoint-only follow-up commit does not change application code or the test implementation.


## Frontend contract corrections and local review credential output hardening — 2026-12-18

- Resumed from actual development HEAD `1af3f12417302fc3ceec4885402209a6c013ae51`; main remained `0339f608ea3055254128e7008210a1311838a14d`, feature branch remained `aca7881bdc28be27468d42f97ec5ce34a8b91011`, and PR #166 remained Draft/open/unmerged.
- Exact-head test run for local review provisioning completed SQLite PHPUnit, MySQL 8.4 full Laravel suite and migration rollback/reapply, security audit, browser/accessibility, Persian speech round-trip and live Qwen3.5 inference successfully. The aggregate Frontend contract suite then reported exactly three stale assertions:
  1. Announcement contract assumed the PATCH options occupied one line; it is now multiline after formatting.
  2. Workspace navigation contract expected the removed `isCurrentOrParentUrl` helper instead of the current path-aware `isActive` matcher and `aria-current`.
  3. Design-system contract rejected the bounded `lenya-page-enter` animation even though it is scoped to the content pane and disabled under reduced-motion preferences.
- Updated those assertions to test the current implementation and its reduced-motion behavior.
- Hardened `lenya:seed-review-users`: shared local password is no longer echoed to console output; the feature test asserts it is absent from both first and idempotent subsequent runs.
- Added a development-only Oxfmt workflow. It formats only changed frontend files on `development`, verifies the formatter output, commits that output back to `development` with a normal fast-forward push, then dispatches tests, MySQL and security validation on the formatted head. It cannot write to `main` or any other branch.
- Pending exact-head CI after this change: PHP/static, Oxfmt, TypeScript, all Frontend contracts, frontend build, MySQL, browser/API, live inference and security.


## Project details read capability — 2026-12-18

- Exact starting HEAD: `8c84ef4d52dd4014c8fd0b9101ec61a7d2cfb2f6`. At that HEAD, full SQLite/PHPUnit, purchase receipt, SQLite workflow, migration rollback/reapply, static/Oxfmt, TypeScript, OpenAPI, Frontend contracts, frontend build, loyalty regression, full MySQL 8.4 Laravel suite, MySQL migrations rollback/reapply, and security audit all completed successfully.
- Added read-only tool `projects.project.details.read` in `ActionsToolProvider`. It accepts a positive `project_id`, requires `projects.view`, and calls the existing `ProjectAccountingService::dashboard` so workspace membership, project visibility and branch scope are rechecked by the domain layer.
- The model receives an explicit allowlisted DTO only: project code/title/status/location/date range; physical progress and period end; delayed flag/planned end; up to 50 WBS stages with bounded title/status/date/weight fields. Full dashboard payload is never passed through. Financial values/accounts, partner details, contracts, documents, valuation/payment data, ledger entries, and logs are omitted.
- Added feature coverage to the existing project read suite for the authorized DTO shape, privacy exclusions, and denial for a user without tenant membership.
- Pending exact-head CI for this project-details addition: SQLite full suite, static/Pint, MySQL 8.4 and migration rollback/reapply, Frontend/API/browser and Security.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; feature branch remains `aca7881bdc28be27468d42f97ec5ce34a8b91011`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.
- Next: verify the exact-head CI results, fix only evidence-backed failures, then continue with the next project accounting read capability.


## Project daily logs read capability and prior CI verification — 2026-12-18

- Prior exact-head commit `6830b6a6b6547f4947d83dd6ecb51b247cfb6997` completed all validation: SQLite full PHPUnit, purchase-receipt integrity, SQLite workflow regressions, SQLite migration rollback/reapply, PHP/Pint/static checks, TypeScript, OpenAPI lint, frontend contracts, frontend build, loyalty regression, MySQL 8.4 full Laravel suite and MySQL migration rollback/reapply, browser/accessibility, real browser-to-Laravel API/action approval lifecycle, document-intelligence contracts, and security audit.
- Added `projects.daily.logs.read` as a read-only workspace tool requiring `projects.view`. It reuses `ProjectAccountingService::dashboard` and relies on its tenant/workspace/project/branch checks, but maps the raw 100-record daily-log sample into a strict DTO with only date, bounded work description, issues, weather and workforce count. It excludes tenant/workspace/project/stage IDs, creator identity, database timestamps, idempotency key and payload hash.
- Input requires `project_id`; optional `limit` is bounded from 1 to 50. Output caps text fields, caps returned records to 50, reports the known sample count and a conservative truncation flag when the domain service reaches its 100-record ceiling.
- Feature tests cover newest-first order, output-field allowlist, text truncation, requested limit/truncation behavior, and denial for a user without tenant membership.
- Pending exact-head CI after this change: SQLite/PHPUnit, static/Pint, TypeScript/OpenAPI/frontend contracts/build, MySQL 8.4, browser/API and Security.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; feature branch remains `aca7881bdc28be27468d42f97ec5ce34a8b91011`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.
- Next: verify this exact-head CI, then continue with the next missing project operation only after review of its domain authorization and approval requirements.


## Daily log read CI result and Pint formatting correction — 2026-12-18

- Exact candidate HEAD before formatting-only correction: `38d4e12e2d17f6f5c0a65148ab33fe539696acc2`.
- Verified CI results on that candidate:
  - Full SQLite PHPUnit suite, purchase receipt integrity, SQLite workflow regressions and SQLite migration rollback/reapply: success.
  - MySQL 8.4 migrations, full Laravel suite and migration rollback/reapply: success.
  - Browser/accessibility, real browser-to-Laravel API and action approval lifecycle: success.
  - AI document Laravel/parser contract jobs: success.
  - Security audit: success.
  - The aggregate test workflow failed only at Pint `no_extra_blank_lines` in `tests/Feature/Ai/Actions/ProjectListReadToolTest.php`; one additional blank line immediately before the first daily-log fixture call is removed below. Static check stopped before downstream OpenAPI/Frontend checks on this candidate.
- Updated file for this correction: `tests/Feature/Ai/Actions/ProjectListReadToolTest.php`; no behavior or assertions changed.
- Next: rerun exact-head tests, confirm Pint/OpenAPI/frontend contracts/build and all other workflows on the new commit. Do not mark the candidate ready for merge until exact-head CI is green.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; feature branch remains `aca7881bdc28be27468d42f97ec5ce34a8b91011`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.


## Daily log write approval lifecycle regression test — 2026-12-18

- Baseline HEAD: `544ce35659f02a9afdd1ae693e815abfd3be2c81`; all CI on that head passed: full SQLite suite plus receipt/workflow/migration tests, Pint/static, TypeScript, OpenAPI, frontend contracts/build, loyalty regression, MySQL 8.4 full Laravel suite and migration rollback/reapply, browser/accessibility, live Persian Qwen3.5 inference/function calls, Piper/Whisper round trip, document intelligence contracts, and security audit.
- Confirmed the repository already has a profile-scoped, approval-required write tool `projects.daily_log.create` in `ProjectAccountingActionToolProvider`; no duplicate write tool was added.
- Expanded `ProjectAccountingActionToolProviderTest` to exercise a real project and the complete write lifecycle: preview creates no daily-log row, an unapproved execution is rejected, explicit approval allows execution, trusted action identity supplies the service idempotency key, and replay returns the same result without duplicate daily logs.
- Files changed in this tranche: `tests/Feature/Ai/Actions/ProjectAccountingActionToolProviderTest.php` and this checkpoint only. No application behavior changed.
- Next: run exact-head CI (SQLite/PHPUnit, static/Pint, OpenAPI, frontend contract/build, MySQL 8.4, browser/API, document intelligence and security). Resolve only observed failures, then consider strengthening preview validation for the daily-log target and continue with the next project operation.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; feature branch remains `aca7881bdc28be27468d42f97ec5ce34a8b91011`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.


## Daily log write lifecycle and MySQL verification — 2026-12-18

- Exact candidate HEAD before import-order correction: `e50998892ddee48a902fd8f4f5efd3139f4ef597`.
- Verified CI results on that candidate:
  - Full SQLite PHPUnit (including the new daily-log approval/replay regression), purchase-receipt integrity, SQLite workflow regressions and SQLite migration rollback/reapply: success.
  - MySQL 8.4 migrations, full Laravel suite and migration rollback/reapply: success.
  - Assistant 4 browser/axe, real browser-to-Laravel API and action/form approval lifecycle: success.
  - Live Persian Qwen3.5 inference/function calls and Persian Piper/Faster-Whisper round trip: success.
  - Security audit: success.
  - Aggregate `tests` workflow stopped at Pint import ordering in `ProjectAccountingActionToolProviderTest.php`; no behavior/test failure was reported and downstream OpenAPI/Frontend checks were skipped on this candidate. Imports are reordered below.
- Updated file for this correction: `tests/Feature/Ai/Actions/ProjectAccountingActionToolProviderTest.php`; no runtime code changed.
- Next: rerun exact-head tests and confirm Pint, TypeScript, OpenAPI, Frontend contracts/build plus all existing SQLite/MySQL/browser/model/security checks. The new approved daily-log write lifecycle must remain green.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; feature branch remains `aca7881bdc28be27468d42f97ec5ce34a8b91011`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.


## WBS revision creation tool and approval lifecycle tests — 2026-12-18

- Baseline HEAD: `24d482e340a6d9105180318df10b42bf61e3686f`; exact-head CI fully passed: SQLite full PHPUnit/receipt/workflow/migration tests, Pint/static, TypeScript, OpenAPI, all frontend contracts/build, loyalty regression, MySQL 8.4 full Laravel suite plus migration rollback/reapply, Browser/axe/API/action lifecycle, Persian Qwen3.5 inference/function calls, Persian Piper/Whisper round trip, and security audit.
- Added approval-gated write tool `projects.wbs.revision.create` to `ProjectAccountingActionToolProvider`. It requires `projects.manage`, trusted workspace scope, explicit preview/approval, and an action-derived idempotency key. It creates a draft WBS revision using the existing domain service and clones the latest approved stages when present; it does not approve the revision/stages, change budgets, or post costs.
- Extended output schema with `wbs_revision` kind and `draft_created` status. The provider continues to apply the shared workspace/profile permission guard and output allowlist.
- Feature tests cover tool/profile/permission registration, preview without writes, no execution before approval, approval actor tracking, draft-only persisted result, and replay without duplicate revision.
- Pending exact-head CI after this change: SQLite/PHPUnit, static/Pint, OpenAPI/frontend contracts/build, MySQL 8.4, browser/API, document intelligence and Security.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; feature branch remains `aca7881bdc28be27468d42f97ec5ce34a8b91011`; PR #166 remains Draft/open/unmerged. No merge, rebase or cherry-pick.
- Next: verify this exact-head CI, then continue with draft WBS stage updates only after preserving existing budgets for callers without finance-view/manage access and validating stage/revision ownership.


## All business-profile review workspaces and branch staff — 2026-12-18

- Working branch: development. Baseline before this tranche: 0606bc0957df1f9934ed62dc0191d53cb8daa8a7.
- Extended app/Console/Commands/CreateLocalReviewUsers.php to enumerate WorkspaceProfileCatalog::all() and create one real Growth-plan business Workspace for every catalog profile, with one active main Branch each.
- The catalog contains 14 entries: 13 concrete occupation profiles across commercial, industrial and contracting families, plus the generic commercial.legacy / other-commercial compatibility profile. The command intentionally includes all 14 catalog entries.
- Each generated Organization receives the matching profile's canonical business_type, industry_type or contracting_type values. Workspaces are owned by the existing review.growth@lenya.test account on its legacy Growth plan; the plan's business_workspaces entitlement is multi. Each workspace has one branch, staying within the per-workspace branch quota.
- The single review.branch@lenya.test employee account is attached with active tenant membership, active workspace membership and the employee branch role in all 14 profile branches. It remains attached to the existing Business-plan review workspace branch too (15 employee branch memberships total).
- The previous command's two reserved Growth placeholder workspaces are safely repurposed as the first two catalog profiles when found; no workspaces or branches are deleted. Re-running the command reuses canonical profile IDs/slugs and does not create duplicates.
- The command's summary now prints all profile names, profile IDs, Workspace IDs and Branch IDs. It does not print the password; the password is supplied using the --password option.
- Updated tests/Feature/LocalReviewUsersCommandTest.php to assert all catalog profile IDs, organization profile attributes, one active main branch per profile workspace, employee memberships across all 14 profiles plus the separate Business test workspace, and rerun idempotency.
- Source review confirmed the profile migration makes Organization.business_type nullable and adds nullable industry_type / contracting_type, allowing industrial, contracting and generic legacy profile records to be represented correctly.
- Exact-head CI for implementation commit 24c81e7e495744678e3cc1a6cd0ebeac67d0bd4c: security-audit and operations-mysql were in progress; tests were pending at the latest poll. No passing result is claimed yet. PHP/Laravel test execution and local WAMP seeding have not been performed in this GitHub-only environment.
- Latest development HEAD: 24c81e7e495744678e3cc1a6cd0ebeac67d0bd4c. Latest main observed: 0339f608ea3055254128e7008210a1311838a14d (unchanged). All changes are on development; no merge, rebase or cherry-pick.
- Next: verify exact-head CI and address only failures confirmed by its logs; then run git pull --ff-only origin development, php artisan migrate, and php artisan lenya:seed-review-users --password=12345678 on the local WAMP checkout.


## SPA route loading and motion system — 2026-12-18

- Starting development HEAD: `9f06937f4d7d0c37368dca818e92efee7f2844da`; main observed at `0339f608ea3055254128e7008210a1311838a14d` and was not modified.
- Root cause: `AppContent` already toggled `is-page-entering`, but no matching route-entry animation was defined. Inertia's built-in progress UI was disabled, and no replacement route feedback existed.
- Added a lightweight Inertia lifecycle indicator for cross-path GET navigation only. Same-path query/partial reloads and POST/PUT/PATCH/DELETE mutations do not trigger the global route bar. Older cancelled visits cannot hide a newer visit's progress.
- Added short, staggered page-entry animation after the new page payload is ready. Existing content remains visible while the next payload is requested; no full-screen blocking loader or forced remount was introduced.
- Navigation progress is exposed with `aria-busy`; the visual indicator is decorative. `prefers-reduced-motion` disables movement. Route transitions into/out of the AI/Flame workspace remain excluded so its motion model is unchanged.
- Existing shape-aware Skeleton components and reduced-motion-safe shimmer remain the per-section loading mechanism; this global layer does not replace them with inaccurate generic placeholders.
- Changed files: `resources/js/components/app-content.tsx`, `resources/css/app.css`, new `resources/css/route-transition.css`, `tests/Frontend/SPA/navigation-contract.test.mjs`, and this checkpoint.
- Contract assertions updated. Local Node, TypeScript, Vite build, and browser validation have not been run in this GitHub-only environment. Exact-head GitHub Actions validation is pending.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`; all changes are restricted to `development`. No merge, rebase, or cherry-pick.
- Next: verify exact-head CI and visually review slow/fast route changes, browser back/forward, RTL, dark/light themes, keyboard focus, and reduced-motion settings.


### SPA transition refinement — 2026-12-18

- Follow-up base HEAD: `709dcd02b1e4f99e213cf02dd1ff272094d2bee2`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d` and unchanged.
- Scoped the route progress indicator to the content root (absolute positioning) so it cannot be trapped beneath the sticky application header's stacking context.
- Excluded both current Flame pages and destination `/ai` paths from global navigation progress as well as page-entry animation. Added the current component to the listener effect dependencies to avoid stale route context.
- Restored regression assertions for the existing branch setup navigation dialog.
- Validation at this point: implementation source and contracts updated; exact-head CI for the prior commit had formatter success and security audit success, but test and MySQL workflows were still running. Browser workflows were still in progress against the pre-format implementation commit. This follow-up must receive fresh exact-head checks.
- Updated files: `resources/js/components/app-content.tsx`, `resources/css/route-transition.css`, `tests/Frontend/SPA/navigation-contract.test.mjs`, and this checkpoint.
- Main untouched; no merge.


### Route loading test hardening — 2026-12-18

- Rechecked the latest branch before this update: `2db435bf9eb53e26d8827c88cc8b0a7e2332b45d`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Replaced a malformed test-regex literal with a direct source-contract assertion for the `/ai` path exclusion and asserted that the progress indicator is absolutely scoped to the content root beneath the sticky header.
- No application behavior changed in this test-only hardening step.
- Exact-head test/build/browser checks for this follow-up remain pending; do not report the implementation as fully verified until they complete.
- Main untouched; no merge.


### Simplified route exclusion and contract assertions — 2026-12-18

- Base HEAD before this correction: `e49cbbb8adfd8b0ad1fb701f7f7939f509ce5213`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- Replaced the regular-expression Flame destination check with explicit `/ai` and `/ai/*` path checks. Updated tests to assert these source conditions directly.
- Replaced a double-escaped CSS regex assertion with a direct check for the absolute content-scoped progress indicator. This addresses the formatter failure seen in the prior iteration and makes the assertion unambiguous.
- Exact-head formatting and test/build/browser validation remain required. No local execution is claimed.
- Main untouched; no merge.


### Shared operational-card entrance cascade — 2026-12-18

- Base HEAD: `dec90a8a300830acb8b099c9b2d0162a5223bf12`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`.
- Extended the route-entry treatment from the page container to the shared UI card primitive (`data-slot='card'`). Cards in operational grids now enter with a restrained 32ms stagger, so icons and content within each card appear as one coherent unit rather than flashing into view all at once.
- The implementation is global and opt-in during a route change; no page-specific data or component rewrites are required. Reduced-motion continues to disable all movement.
- Updated the SPA contract test to protect the shared-card cascade.
- Exact-head formatting, frontend tests, build, MySQL and browser validation remain pending.
- Main untouched; no merge.


### Shared-card test assertion precision — 2026-12-18

- Base HEAD: `06278a03304082387be315e16c9830990cd87e41`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`.
- Replaced an over-escaped selector regex with a direct source-string assertion for `[data-slot='card']`, ensuring the regression test verifies the exact shared-card selector used by the route motion stylesheet.
- The previous exact-head formatter succeeded. Its automatic style commit cancelled the in-flight full test and MySQL jobs; they must complete on the updated head before claiming full validation.
- Main untouched; no merge.


### Align route-entry cleanup with the longest stagger — 2026-12-18

- Base HEAD: `fc919fda00061992981f76cb43bad87343849258`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`.
- Extended the route-entry state cleanup window to 600ms. The longest shared-card stagger completes by 540ms (160ms delay + 380ms animation), so the route class now remains active until every card has finished entering.
- Added a contract assertion for the cleanup duration. No change to navigation filtering, page routing, or Flame exclusion.
- Exact-head formatting, frontend tests/build, MySQL and browser validation must be rechecked after this commit.
- Main untouched; no merge.


### RTL-aware route progress — 2026-12-18

- Base HEAD: `c1749f226e737920bf77351ae48fe915fbc15a0a`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`.
- Changed the progress-bar origin to logical inline-start and added a mirrored sweep for `:dir(rtl)`. LTR retains its existing left-to-right animation; RTL now sweeps from the right edge toward the left.
- Added SPA contract assertions for the logical origin and RTL keyframes. Reduced-motion mode remains static in either direction.
- This is the last planned implementation refinement; exact-head formatting, frontend tests/build, MySQL and browser checks will be verified after it lands.
- Main untouched; no merge.


## Local 10-business review cohort — 2026-12-18

- Work remains on development; latest observed main is 0339f608ea3055254128e7008210a1311838a14d and was not modified.
- Added app/Console/Commands/CreateLocalBusinessCohort.php (lenya:seed-business-cohort) in implementation commit 74f4bb9f31493fcafe230c590fc41ddd142a4a66.
- Added tests/Feature/LocalBusinessCohortCommandTest.php in test commit c1749f226e737920bf77351ae48fe915fbc15a0a.
- The command is restricted to local and testing, accepts a hidden interactive password prompt (or --password), enforces a minimum of eight characters, never prints the password, and uses one transaction with retry protection.
- It provisions 10 distinct owner accounts on the legacy business plan. Each owner receives exactly one business Workspace, one active main Branch, one separate ordinary Workspace member, and one separate Branch employee (30 accounts total).
- Profiles intentionally cover 4 commercial, 3 industrial and 3 contracting activities: retail, restaurant, cafe, gaming center, factory, workshop, production unit, independent contractor, contracting company and project team.
- The member and employee each retain their own Personal tenant/plan; both are active Workspace members, while only the employee is assigned the employee branch role. The per-workspace quota remains within the legacy Business plan limits.
- Seeding is idempotent. Existing generated records are checked for expected profile/roles; unexpected conflicting roles or profile attributes fail closed. No existing workspace, branch or user is deleted. Re-running intentionally resets the cohort accounts' passwords to the supplied local review password.
- Test coverage checks all 10 plan owners, one Workspace and active main Branch per owner, canonical profile assignments, member and employee memberships/roles, password hashes, no plaintext password output, and rerun idempotency.
- Exact-head GitHub Actions for test commit c1749f226e737920bf77351ae48fe915fbc15a0a: security-audit queued, tests pending, and operations-mysql queued at last inspection. No passing result is claimed. Local WAMP database execution and browser sign-in checks have not been performed; the user must run the command locally.
- Next: verify CI against the checkpoint commit, fix only evidence-backed failures, then provide the local command and 30 deterministic emails. Do not merge. AI/Flame files were not touched.


### Business cohort assertion refinement — 2026-12-18

- Follow-up test commit: 75a9b530cdf296860c8fa5462d573402f35b79c7.
- Expanded the cohort feature test to assert the structured Organization profile attributes for every seeded activity and verify that each member/employee account retains its own Personal subscription.
- Exact-head Actions at the last poll: security-audit in progress, operations-mysql in progress, tests pending. The initial runs for the immediately preceding test commit were cancelled by the subsequent push; do not treat cancellation as a test failure or success.
- The latest validation head is 75a9b530cdf296860c8fa5462d573402f35b79c7. No PHP test, MySQL, or local WAMP result is yet claimed.


### Route progress positioning and reduced-motion polish — 2026-12-18

- Base HEAD: `949ef34f8e3c0f1a378c3847b3b5e8aeb06dc731`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`.
- Explicitly set the shared `.lenya-app-content` root to `position: relative` so the absolute route progress indicator is anchored correctly in both sidebar and header shells. SidebarInset already had this behavior; the header shell did not.
- Disabled the progress indicator's opacity transition under `prefers-reduced-motion: reduce`, so reduced-motion mode also avoids the 150ms fade.
- Added a route contract assertion for the shared positioning root.
- At the last CI check: security audit succeeded on user code commit `75a9b530`; full Laravel tests and MySQL were running on that commit. Browser QA for route implementation commit `824dc81e` remained in progress. Frontend formatting on `824dc81e` passed formatting but the workflow's auto-push was rejected because newer commits had landed on `development` concurrently. This is a push race, not a formatter error.
- This refinement requires a fresh exact-head formatter, tests, MySQL and security validation. Browser checks should include both sidebar and header shells, RTL and reduced-motion.
- Main untouched; no merge.


### Final SPA loading/motion handoff — 2026-12-18

- Implementation is on `development`: `resources/js/components/app-content.tsx`, `resources/css/app.css`, new `resources/css/route-transition.css`, and `tests/Frontend/SPA/navigation-contract.test.mjs`.
- Behavior: Inertia GET route changes show a thin route progress bar while keeping the current page rendered; after the destination payload arrives, the new page enters with a restrained fade/translate and staggered shared-card cascade. Same-path query/partial reloads and non-GET mutations do not show the global route bar. Cancelled stale visits cannot clear a newer visit's progress.
- Flame/AI routes are excluded from both global route progress and page-entry animation. The route indicator is anchored to the shared content root for sidebar and header shells. RTL uses a mirrored progress sweep. `prefers-reduced-motion` disables the motion and progress fade.
- The route-entry state lasts 600ms; the shared-card cascade completes by 540ms (160ms delay + 380ms animation).
- Validation for the final code tree: frontend Oxfmt passed on the parent code tree; the CI formatter auto-commit `4f8d3e4638d3ea206999c9c49948760706b9d966` applies only Oxfmt changes to the route stylesheet and SPA contract test. Security audit passed on that exact head. Full Laravel/SQLite tests and MySQL 8.4 workflow were still in progress at the last poll; do not claim them as passing. Dashboard/pricing and Settings browser QA were also in progress against the preceding code-equivalent head `b1883305d92ac4719a6cb5b6a3dd61ef8eb21720`.
- Local WAMP runtime and visual verification have not been performed in this environment.
- Latest observed development code head before this checkpoint-only commit: `4f8d3e4638d3ea206999c9c49948760706b9d966`. Main remains `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase/cherry-pick.
- Next: inspect final Laravel/MySQL/Playwright results, fix only evidence-backed failures, then verify the route transitions on local WAMP with RTL/LTR, sidebar/header, back/forward and reduced-motion.


## Local business cohort password reset — 2026-12-18

- Rechecked the latest repository state before this change. All code remains on development; main was observed at 0339f608ea3055254128e7008210a1311838a14d and was not changed.
- Investigated the login contract: the UI submits the account email; Fortify uses email as its username; User::password uses Laravel's hashed cast. The cohort seeder writes the supplied password through this cast. Source review does not establish whether the local database was seeded, whether the attempted email matches the cohort list, or what password value was actually persisted on the user's WAMP machine.
- Added app/Console/Commands/ResetLocalBusinessCohortPasswords.php with command lenya:reset-business-cohort-passwords. It is local/testing-only, accepts a secure hidden prompt or --password, requires at least eight characters, checks that the exact expected set of all 30 cohort users exists before changing anything, performs the password and remember-token updates in a transaction, and never prints the password. It does not create/delete users or touch workspaces, tenants, plans, branches or memberships.
- Added tests/Feature/LocalBusinessCohortPasswordResetCommandTest.php. Coverage includes all 30 password hashes, remember-token rotation, successful email/password login through the actual login route, no plaintext password output, and fail-closed behavior when even one cohort account is missing.
- Implementation commit: c46d98c32f02aea009ae21c575d3fcb774e8d98f. Test commit: a93e64b0b4bd81a6eab79689ebe9e07863c09e4f. Removed an unused import in follow-up commit 3c18c17de85e48213ad3c5b7be872bb536a756d9.
- Exact-head GitHub Actions on 3c18c17de85e48213ad3c5b7be872bb536a756d9: tests pending, security-audit queued, operations-mysql queued at last inspection. Earlier test and MySQL runs for the immediate parent were canceled by subsequent pushes. No pass is claimed yet.
- Local WAMP authentication has not been tested or modified from this environment. If all 30 accounts already exist locally, run the reset-only command. If the cohort has not been created or is incomplete, run lenya:seed-business-cohort with the desired password first; that command idempotently creates missing cohort records and also resets the supplied passwords. Never delete or recreate existing workspace data as a password fix.
- Main untouched; no merge; AI/Flame untouched.


## Local cohort login mismatch — targeted diagnosis and repair — 2026-12-18

- Rechecked the live branch refs before modifying code: `development` was at `887ad05133e7df9f3edf46cff1aa4ab1e7894f08`; `main` was read-only observed at `0339f608ea3055254128e7008210a1311838a14d`. All work in this section is on `development`; no main operation was performed.
- Authentication source review confirms the login form submits an email, Fortify uses `email` as its username and lowercases usernames, and the User model applies Laravel's `hashed` cast to passwords. The cohort seeder and reset command both assign passwords through that cast. Repository source cannot establish whether the user's local WAMP database contains the cohort rows or the password currently stored there.
- CI at the pre-fix code head `3c18c17de85e48213ad3c5b7be872bb536a756d9` exposed a test-harness issue: both cohort tests used `Artisan::output()`, which was empty in that test execution although the commands returned success. The assertions stopped before the password-reset test reached its actual HTTP login assertion. The same run also had one unrelated existing AI accounting action expectation mismatch (`draft_created` expected, `created` returned). The workflow reported 1,298 passing tests and 3 failures; do not attribute the unrelated AI failure to login.
- Updated `tests/Feature/LocalBusinessCohortCommandTest.php` and `tests/Feature/LocalBusinessCohortPasswordResetCommandTest.php` to capture console output with Symfony `BufferedOutput`. Test passwords are generated per run instead of hard-coding a shared credential. The cohort test checks the hashed password after both initial seed and idempotent rerun.
- Extended `app/Console/Commands/ResetLocalBusinessCohortPasswords.php` with optional `--email=`. It can reset only one exact allow-listed cohort account (`review.business.NN`, `review.member.NN`, or `review.employee.NN`, where NN is 01–10), or preserve the all-30 mode when the option is omitted. Email validation happens before requesting a hidden password. Unsupported addresses are rejected. A missing selected account fails closed and directs the operator to run `lenya:seed-business-cohort`; the command does not create/delete records.
- Single-account reset runs transactionally, updates only that account's hashed password and remember token, and does not change any other account, workspace, organization, branch, subscription or membership.
- Added tests for single-account reset isolation, missing-account fail-closed behavior, and rejecting emails outside the cohort. Existing all-30 completeness protection and actual Fortify HTTP-login coverage remain.
- Implementation/test commits on development: `3945ad4a6e4097f14deb910e647bcf9274a5be03`, `d21a631683dbd8c0486339596739eff01bd39961`, `10b58517c795dc3723dcf165af3f99ae1190cbab`, `3cb88b27e821691deb8ac156c683c83845f81935`, `2759c8b2cf22164dd8acab409de6bc2a030911f0`, `e76827671063cb00701cf66bd65681fe9443ed11`, and `7a5fc68c480771c90939ff219a8fac9588bbb1ed`.
- At checkpoint update time, latest code commit `7a5fc68c480771c90939ff219a8fac9588bbb1ed` had a new security-audit queued and tests/MySQL workflows pending. A prior security audit on `2759c8b2cf22164dd8acab409de6bc2a030911f0` succeeded; its test/MySQL runs were cancelled by the subsequent commits. No final CI pass is claimed.
- Local PHP/WAMP execution and the user's actual login have not been performed from this environment. No claim is made that the local database was changed.
- Next: poll exact-head GitHub Actions for the current development commit; then provide the local, non-destructive seed or one-account reset command based on the user's actual cohort email. Do not run `migrate:fresh`, `db:wipe`, or delete/recreate user/workspace data.
- AI/Flame source was not modified. No merge was performed.


## Site-wide skeleton / shimmer loading UX — 2026-12-18

- Rechecked live refs before this work: starting HEAD `22613671de418e0bbd3092faac5529c49ec5542c` on `development`; `main` was `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged.
- Added a shared route-loading surface to `AppContent`, used by the persistent authenticated shell (including workspaces/settings) and explicitly wrapped public welcome + authentication layouts.
- Cross-path same-origin GET navigation now shows a refined theme-aware progress beam immediately; after 180ms, a destination-shaped shimmer skeleton appears. Fast visits avoid a one-frame skeleton flash. Previous content remains mounted underneath until the Inertia visit resolves.
- Added five reusable page skeleton families: overview/dashboard, table/list, form, detail and feed. Path matching selects the closest layout, with table/list as a safe fallback for other operational pages.
- Progress indicator and shimmer are RTL aware, light/dark-token aware, responsive, accessible (`aria-busy`, live status and decorative hidden visuals) and respect `prefers-reduced-motion`.
- Flame/AI routes are deliberately excluded from the new global skeleton/progress and entrance layer to preserve the existing assistant interaction and motion design.
- Added `tests/Frontend/SPA/loading-experience.test.mjs` to the frontend contract suite.
- Files changed for the feature:
  - `resources/js/components/app-content.tsx`
  - `resources/js/components/ui/page-loading-skeleton.tsx` (new)
  - `resources/js/layouts/auth-layout.tsx`
  - `resources/js/pages/welcome.tsx`
  - `resources/css/route-transition.css`
  - `resources/css/loading-experience.css` (new)
  - `resources/css/app.css`
  - `tests/Frontend/SPA/loading-experience.test.mjs` (new)
  - `package.json`
- Initial implementation commit: `bceb51e618d5be517aafad0c272fb9a26f3e20fa`; follow-up TypeScript fix for standalone wrapper props: `968e901188db7a1e011f691a8ea04e03a5b8bd4d`; formatter-only Oxfmt commit: `07a50d7c21a35de78a73f92b0f7df34d2c16e62b`; final formatted code commit at this checkpoint: `fa2d0da8c3074e4f58f5c19ffe5b3ea5a79d1a3e`.
- Validation:
  - Oxfmt / changed-frontend formatting on the initial implementation and final TypeScript-fix commit: success.
  - Security audit passed on `07a50d7c21a35de78a73f92b0f7df34d2c16e62b`; a fresh audit on final formatted code commit `fa2d0da8c3074e4f58f5c19ffe5b3ea5a79d1a3e` was still running at last poll.
  - Settings RTL/responsive/accessibility Playwright QA passed against code-equivalent pre-format implementation commit `bceb51e618d5be517aafad0c272fb9a26f3e20fa`.
  - WAMP AI setup validation workflow passed against that same code-equivalent implementation.
  - Dashboard/pricing Playwright QA was still running against the pre-format implementation when last checked; no pass is claimed yet.
  - Full SQLite PHPUnit and MySQL 8.4 suite for the final formatted commit were pending/in progress at last poll. On the prior candidate, the full tests had one known unrelated failure in `ProjectAccountingActionToolProviderTest` (expected `draft_created`, got `created`); AI logic is outside this UI change and was not modified.
  - The Growth-specific workflow exposed older, unrelated checks on its candidate: a Pint style issue in `PlatformAnnouncementController.php` and TypeScript check before the standalone props fix. The component type error was fixed using `React.ComponentPropsWithoutRef<'main'>`; Growth-specific workflow was not yet re-run on the final UI commit.
  - No local WAMP build or visual/manual browser session has been run from this environment.
- Latest observed code commit: `fa2d0da8c3074e4f58f5c19ffe5b3ea5a79d1a3e` on `development`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase or cherry-pick.
- Next: complete exact-head SQLite/MySQL/security and browser QA; then user can pull `development` locally and run the frontend build. These UI-only changes introduce no database migration.


### Browser fixture compatibility and final validation follow-up — 2026-12-18

- A Fakap browser run on the code-equivalent UI revision initially failed before rendering any page. The captured exception was `Cannot read properties of undefined (reading 'unreadCount')` in the shared notification center because the isolated Fakap Inertia fixture omitted the globally shared `announcements` prop.
- Corrected only `tests/Browser/Fakap/harness.tsx` to include the expected empty shape `announcements: { unreadCount: 0, recent: [] }`; no production notification logic or workspace data was changed.
- Fixture repair commit: `459b726f452155796d6dbcf8104d8c8bc376555c`.
- On the final UI code commit `fa2d0da8c3074e4f58f5c19ffe5b3ea5a79d1a3e`, the fresh Security audit passed. The formatter passed on the TypeScript-fix commit and produced the final Oxfmt-only code commit. The Settings browser run passed on code-equivalent source.
- For fixture repair commit `459b726f452155796d6dbcf8104d8c8bc376555c`: security audit passed; Fakap dashboard/pricing browser QA was still running after dependency installation and Vite startup; full SQLite/PHPUnit and MySQL 8.4 validation were still in progress/pending at last poll.
- The previous Fakap failure is recorded as a test-fixture bootstrap issue, not as evidence of a skeleton-rendering defect. Do not mark the rerun passed until its workflow result completes.
- Latest development code + fixture HEAD at this checkpoint: `459b726f452155796d6dbcf8104d8c8bc376555c`. Main remains `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase or cherry-pick.
- Local WAMP visual confirmation remains outstanding. The changes are frontend/test-only; no migration is required.


## Layout-faithful, DOM-driven loading and page motion refinement — 2026-12-18

- Rechecked GitHub refs before the refinement: `development` started at `cac41196a21aa5ad733ac413d15b030c73443252`; `main` was `0339f608ea3055254128e7008210a1311838a14d`. All work stayed on development; no merge/rebase/cherry-pick.
- Replaced the generic fixed five-template loading overlay in `AppContent` with an in-place snapshot shimmer over the currently rendered page DOM. After 260ms of a qualifying cross-path GET visit, actual visible text, buttons, form controls, cards, rows, lists and media are visually masked/shimmered in their existing DOM nodes. The current content's real count, dimensions, spacing and exact arrangement remain in place while the Inertia destination response is pending. No destination-shaped fake arrangement is guessed before its payload exists.
- When the incoming page is mounted, the new `resources/js/lib/page-motion.ts` measures actual visible semantic elements with `getBoundingClientRect()`, groups them by visual rows, and calculates order from their real X/Y position. It sorts RTL rows from right to left and LTR rows from left to right. Motion uses a 760ms transform-only entrance, 96ms row stagger, 48ms column stagger and a maximum 720ms delay. The count is determined by the actual DOM, not a fixed number of skeleton blocks or CSS nth-child rules.
- The outer page entrance is now slower and restrained (620ms) and does not fade text. Element entrance uses opacity 1 in both keyframes; this was changed after the browser accessibility audit showed that opacity fades could lower text contrast during animation.
- Dashboard reveal now observes actual current items, computes stagger by their visual rows and RTL/LTR order, and uses a MutationObserver to include cards inserted later by search/filter changes. WorkspaceGroup no longer force-marks itself visible. Workspace card wrappers are registered as reveal targets. The observer starts items shortly before they enter the viewport (`rootMargin: 0px 0px 420px 0px`).
- Route progress was lengthened to a 2.2s RTL-aware sweep, with reduced-motion support. Flame/AI routes remain excluded from global route motion.
- Corrected workspace navigation accessible names discovered by Playwright: the active-workspace state is exposed as a labeled image role, and the command-center trigger supplies an explicit aria-label only when collapsed (expanded mode uses its visible text).
- Added/updated contract coverage for actual DOM geometry, row/column stagger, RTL order, dynamic dashboard mutations, live-DOM shimmer and reduced-motion behavior.
- Files changed in this refinement:
  - `resources/js/components/app-content.tsx`
  - `resources/js/lib/page-motion.ts` (new)
  - `resources/css/route-transition.css`
  - `resources/css/loading-experience.css`
  - `resources/css/app-navigation.css`
  - `resources/js/pages/dashboard.tsx`
  - `resources/css/dashboard-experience.css`
  - `resources/js/components/app-workspace-navigation.tsx`
  - `tests/Frontend/SPA/loading-experience.test.mjs`
  - `tests/Frontend/SPA/navigation-contract.test.mjs`
- Implementation history: geometry-driven motion commit `9337233b7bc83d1575243fc71a5c409e0e29ebb8`; Oxfmt commit `9b31ad214c46e3a57fd910528965a56ab2fb1e80`; test contract correction `75a7e80978becf2a2516e366007afe279235e9d8`; viewport/dashboard and nav a11y fix `c3453fb758b19c1ff14c25cc95258663370471a8`; Oxfmt `aba04aab80cfa772fdbf75000ca4099c88533c2f`; contrast-safe transform-only motion `8fdb847100773abdabebd661684f9a1fcae19801`; final loading contract regex correction `15c5a944f79bb5ac668f3d0fc06d422d553fd11f`.
- Validation on the latest production-code-equivalent revision:
  - Frontend Oxfmt / changed-file format succeeded on `15c5a944f79bb5ac668f3d0fc06d422d553fd11f` (run `50361609975`).
  - Security audit succeeded on `15c5a944f79bb5ac668f3d0fc06d422d553fd11f` (run `50361610112`).
  - Dashboard, pricing, responsiveness and serious accessibility browser QA passed on code-equivalent production source `8fdb847100773abdabebd661684f9a1fcae19801` (run `50361547519`). The subsequent `15c5a944` commit changed only the loading contract test assertion, not production files.
  - Settings RTL/responsive/accessibility QA had one remaining, unrelated borderline contrast issue in an appearance-mode setting: foreground `#717172` on `#f5f5f5` measured 4.47:1 against a 4.5:1 target (run `50361547440`). This was not changed as part of the loading motion task.
  - Full SQLite PHPUnit suite on `15c5a944f79bb5ac668f3d0fc06d422d553fd11f` (run `50361610017`) was still executing at checkpoint time. Static quality, OpenAPI lint, frontend contracts, build and SQLite loyalty tests had not yet run because the job was still in its full PHPUnit step. Do not mark the suite as passed.
  - MySQL 8.4 validation on `15c5a944f79bb5ac668f3d0fc06d422d553fd11f` (run `50361610026`) had passed migrations and was still running the full Laravel suite; do not mark it as passed.
  - No local WAMP run or manual visual confirmation has been performed from this environment.
- Latest observed code/test HEAD: `15c5a944f79bb5ac668f3d0fc06d422d553fd11f` on `development`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: collect the final SQLite/MySQL results, inspect any failures, and then user can pull development for the real visual comparison on WAMP. This is frontend-only; no database migration is required.


### Final CI result update for DOM-driven loading motion — 2026-12-18

- Final code/test head at validation: `15c5a944f79bb5ac668f3d0fc06d422d553fd11f` on development.
- Confirmed successful checks on this exact head:
  - Changed-frontend Oxfmt: success, run `50361609975`.
  - Dependency security audit: success, run `50361610112`.
- Dashboard, pricing and accessibility Playwright QA passed on code-equivalent production source `8fdb847100773abdabebd661684f9a1fcae19801`, run `50361547519`. The descendant `15c5a944` changes only a frontend contract-test regex, not production behavior.
- Settings browser QA run `50361547440` failed one unrelated existing contrast assertion: `#717172` foreground on `#f5f5f5` background was 4.47:1 versus the 4.5:1 threshold. No settings code was changed by this task.
- Full SQLite PHPUnit run `50361610017`: 1,305 tests, 11,430 assertions, 1 failure, 13 skipped. The sole failure is `Tests\\Feature\\Ai\\Actions\\ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently`, line 272: expected `draft_created`, actual `created`.
- MySQL 8.4 run `50361610026`: migrations succeeded; 1,303 tests passed, 1 skipped, 1 failure, 10,860 assertions. The same sole failure is the existing AI project-accounting WBS result expectation (`draft_created` expected, `created` returned). No AI/Flame or project-accounting code was touched by the loading-motion change.
- The previous dashboard browser run before the transform-only contrast fix failed due text contrast during opacity animation; the opacity fades were removed from both page-element and dashboard reveal motion, and the dashboard browser run above then passed.
- Final local WAMP rendering has not been run from this environment.
- Latest production code/test head: `15c5a944f79bb5ac668f3d0fc06d422d553fd11f`. Main remains `0339f608ea3055254128e7008210a1311838a14d`. The checkpoint-only update below is the only subsequent commit.
- Next: user can pull development for visual review. No database migration is needed. The known AI accounting test mismatch and the separate 4.47:1 Settings contrast finding remain recorded rather than being hidden or attributed to this animation task.


## Unified personal and owned-business finance — 2026-12-18

- Starting point: `development` HEAD `756354dccee2c9509b14e8291279068950d87f62`; `main` observed at `0339f608ea3055254128e7008210a1311838a14d`. No changes, commits, pushes, merges or rebases were made to `main`.
- Commits on `development` for this work: `241c46a` (shared-account column, canonical account model and owner workspace scope), `301add7` (creation/linking rules and report aggregation scope), `10f408f` (Gaming payment resolution and optional account UI), `aef06f9` (combined personal dashboard), `a216a0b` (combined personal account balances), `7f61603` (business transactions in the personal transaction list), `b707211` (Gaming auto-create integration test), `756354d` (dashboard lists included spaces). The repository also created an Oxfmt formatting commit `d6a41c6` after the dashboard change.
- New migration: `2026_12_18_190000_add_shared_financial_account_identity.php`. Personal accounts become canonical self-linked identities. A legacy business account is linked only when a unique personal match exists for institution, reference hint, type and currency; uncertain records remain unlinked.
- New service: `PersonalFinanceWorkspaceScope`. It includes the personal workspace and business workspaces with active owner membership for the current user only.
- Gaming payments by a finance manager can select a personal account. The service creates/reuses a branch-local alias for the ledger; if the user has no active account for the bill currency, a canonical personal bank account is created and then linked to the branch. Non-finance operators continue to use only an owner-configured branch destination.
- Personal dashboard reports, monthly trends, account balances, account index and transaction history now read across the owner-scoped workspace set. Account identity groups appear once; transactions display their source workspace; entries from business workspaces cannot be reversed from the personal-only transaction form. Multi-currency values remain separate.
- Files changed: migration above; `app/Models/FinancialAccount.php`; `app/Services/Financial/PersonalFinanceWorkspaceScope.php`; `app/Services/Financial/CreateFinancialAccount.php`; `app/Services/Financial/BuildFinancialReport.php`; `app/Services/Financial/BuildPersonalFinanceReport.php`; `app/Services/Gaming/GamingCenterService.php`; `app/Http/Controllers/Workspaces/GamingCenterController.php`; `resources/js/pages/verticals/gaming/live/index.tsx`; personal-finance dashboard, account and transaction controllers/pages; `tests/Feature/Gaming/GamingSessionWorkflowTest.php`; architecture documentation and this checkpoint.
- Integration test updated to pay an itemized Gaming bill without any existing financial account and assert that the personal canonical bank account, branch alias and consolidated personal-finance income/balance/transaction are created.
- Validation at checkpoint time: GitHub Security Audit run `7106` completed successfully for commit `b707211`. GitHub Tests run `7711` was queued/quality job in progress; Operations MySQL run `6369` was still in progress. No local WAMP run or local PHP/JS test was executed from this agent environment. The latest UI-only commit `756354d` was made after those runs, so a final validation run against the exact latest HEAD is still required.
- Known pre-existing test baseline recorded above remains: one unrelated AI idempotent WBS assertion mismatch; do not conflate it with this finance work unless the current workflow reproduces it.
- Next: inspect the latest GitHub Actions job results; resolve any failures in these changes; run focused Gaming and Personal Finance checks on the latest `development` head; refresh this checkpoint with exact outcomes. Do not merge this branch.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase or cherry-pick is authorized.


## Unified personal/business finance — latest checkpoint 2026-12-18

- Current starting HEAD before this checkpoint update: `d77b4d3e13aaa6dae002743c06a0e6099a05d216` on `development`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no operation has modified or merged into main.
- Feature commits for this work are recorded on development from `241c46a` through `d77b4d3`; the most recent functional/test commit is `d77b4d3`. Oxfmt produced the frontend formatting commit `c46bd33`.
- Data model: `financial_accounts.shared_account_id` identifies one canonical personal account. Business/branch entries use local ledger aliases that reference that canonical ID; an alias is not another bank asset or separate logical balance.
- Migration `2026_12_18_190000_add_shared_financial_account_identity.php` self-links existing personal accounts. It automatically links legacy business accounts only for a unique match on normalized institution, reference hint, type and currency. Incomplete/ambiguous accounts remain separate until owner explicitly links them.
- Gaming payment flow: finance managers can use a personal account or omit the account selection. If no active personal account exists for the bill currency, the canonical personal bank account is created, then a branch-scoped ledger alias is created/reused. Multiple candidate personal accounts require an explicit selection; an inactive existing account is not silently duplicated. Users without personal finance permission retain the scoped business/branch destination.
- Business account management UI supports selecting a personal account when creating a business account and explicitly linking an existing legacy business account. Server-side checks enforce active owner permission, canonical root, tenant, account type and currency.
- Personal finance aggregation uses the personal workspace plus all business workspaces where the current user has an active owner membership (including archived workspace history). Reports aggregate both income and expenses; balances and account cards group by canonical account; recent transactions show their originating workspace. Multi-currency values stay separated, with no implicit conversion. Personal-only reversal actions cannot reverse business ledger entries.
- New tests: Gaming workflow pays without a pre-existing account and asserts canonical account plus branch alias; FinancialAccount test covers automatic exact matching and explicit linking; PersonalFinanceDashboard test now covers two owned businesses, income 100 USD, expense 30 USD, one shared account with balance 70 USD, and workspace provenance.
- Exact changed files since initial head: `app/Http/Controllers/PersonalFinance/PersonalFinanceAccountController.php`, `PersonalFinanceTransactionController.php`, `ShowPersonalFinanceDashboardController.php`, `Workspaces/GamingCenterController.php`, `Workspaces/WorkspaceFinancialAccountController.php`; `app/Models/FinancialAccount.php`; `app/Services/Audit/RecordAuditEvent.php`; `app/Services/Financial/BuildFinancialReport.php`, `BuildPersonalFinanceReport.php`, `CreateFinancialAccount.php`, `PersonalFinanceWorkspaceScope.php`, `UpdateFinancialAccount.php`; `app/Services/Gaming/GamingCenterService.php`; migration above; `resources/js/pages/verticals/gaming/live/index.tsx`, personal-finance dashboard/accounts/transactions pages and business financial-account page; `tests/Feature/Financial/FinancialAccountTest.php`, `tests/Feature/Gaming/GamingSessionWorkflowTest.php`, `tests/Feature/PersonalFinance/PersonalFinanceDashboardTest.php`; architecture documentation and this checkpoint.
- Validation on functional/test commit `d77b4d3e13aaa6dae002743c06a0e6099a05d216`:
  - SQLite full suite: `1307 tests, 11506 assertions, 1 failure, 13 skipped`. The new two-business finance test passed; Gaming and financial account tests passed. The sole failure remains `ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently` (expected `draft_created`, actual `created`), a pre-existing unrelated WBS behavior.
  - MySQL 8.4 run `50381701037`: migration passed; full Laravel suite was still running when this checkpoint was written. Rollback/reapply was pending after the suite.
  - Security audit run `50381700974`: passed.
  - Oxfmt frontend formatting run `50379728964`: passed and generated `c46bd33`. The initial JSX parse error in business account edit form was fixed before that formatter run.
  - Full Vite production build has not yet been confirmed: the quality job stops at the unrelated baseline PHPUnit WBS failure before the frontend build step. No local WAMP/browser validation against `127.0.0.1:8000` was possible in this environment.
- Remaining: collect the final MySQL suite and rollback/reapply result; refresh this checkpoint with final outcomes; if MySQL exposes a feature regression, fix it on development and rerun. Do not merge this branch.


## Final validation update — 2026-12-18

- Checkpoint starting head: `8c1b27fd0b7e0cb1c3d7be92fd9d3a9db5529875` on `development`. `main` was verified at `0339f608ea3055254128e7008210a1311838a14d`; no writes were made to main.
- SQLite full suite on functional/test commit `d77b4d3e13aaa6dae002743c06a0e6099a05d216`: `1307 tests, 11506 assertions, 1 failure, 13 skipped`. Thus 1306 tests passed. The one failure is the same unrelated WBS assertion: expected `draft_created`, actual `created`.
- MySQL 8.4 full suite on the same functional/test commit: `1306 tests, 10935 assertions, 1 failure, 1 skipped`; 1305 passed. The one failure is the same unrelated WBS assertion; the relevant Gaming, FinancialAccount and PersonalFinance dashboard tests all passed on MySQL.
- MySQL migration validation: `Run migrations against MySQL 8.4` succeeded; `Verify latest MySQL migrations roll back and reapply` also succeeded. The new shared-account migration is therefore verified on MySQL 8.4.
- Security audit on commit `d77b4d3`: success. Previous assistant/browser, Persian voice round-trip and Qwen/tool-call validation jobs on the same test commit completed successfully; gated staging load was skipped as configured.
- The two-business acceptance scenario passed: one personal canonical account, two owner business workspaces, income 100 USD + expense 30 USD, one account balance 70 USD, and provenance for both businesses.
- Formatting: Oxfmt run `50379728964` succeeded and produced `c46bd33`. The later full test runs were triggered by the additional test and its assertion correction. Frontend production build remains unverified because the quality job stops at the unrelated WBS PHPUnit failure before reaching the frontend build step.
- No local WAMP/browser session was available from this GitHub-connected environment, so `http://127.0.0.1:8000/workspaces/64/branches/36/gaming` and `/personal-finance` still need a user-local end-to-end pass after pulling `development`.
- Current status: finance/Gaming feature work and targeted acceptance tests are complete; the remaining CI blocker is the unrelated WBS baseline test, and the remaining environment validation is the local WAMP/UI pass. No merge is performed or authorized.

## Announcement inbox blank-screen fix — 2026-12-18

- Starting development HEAD: `eb7541c463c7d7c9c0441e571d211e3347750f64`; implementation commit: `ff243b0e29103e3b652d25f783ab7ac72af8f3fd`.
- Root cause: both the user inbox and the platform-admin announcement history used the top-level Inertia prop `announcements`, which is already reserved by `HandleInertiaRequests` for the persistent header notification center shape `{ unreadCount, recent }`. Page props shadowed the shared prop, so `NotificationCenter` tried to read notification fields from a paginator and crashed the persistent React shell, blanking the whole page.
- Fixed the user inbox payload to use `inbox` and the admin history payload to use `announcementHistory`. The global `announcements` shared prop remains unchanged for the header, bell dropdown and sidebar count.
- Added a frontend regression contract that protects the global shared-prop namespace and verifies both page-specific payload names.
- Changed files:
  - `app/Http/Controllers/Announcements/AnnouncementInboxController.php`
  - `resources/js/pages/announcements/index.tsx`
  - `app/Http/Controllers/Growth/PlatformAnnouncementController.php`
  - `resources/js/pages/admin/growth/announcements/index.tsx`
  - `tests/Frontend/Announcements/contract.test.mjs`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- No database migration or stored-data change. AI/Flame source was not touched.
- Automated tests/build/browser checks have not been executed in this GitHub-only environment; no passing result is claimed. Run `npm run test:frontend:contracts`, `npm run types:check`, `npm run build`, and the local WAMP route check.
- `main` was verified at `0339f608ea3055254128e7008210a1311838a14d` and was not modified. No merge, rebase or cherry-pick.
- Next: verify exact-head CI and confirm both `/announcements` and `/admin/growth/announcements` in the local browser after pulling `development`.

### CI formatting correction — 2026-12-18

- Rechecked refs before continuing: development `2ae60264431cb10cb635e72aba9dfd2adaad23ce`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Growth backend validation confirmed 60/60 focused feature tests passed (659 assertions), but Laravel Pint rejected the pre-existing single-line conditional in `PlatformAnnouncementController.php`.
- Added braces and formatted the conditional; no runtime behavior or notification data contract changed.
- Formatting correction commit: `0c5e80fe3e14203570456d1bcd4262b1bf2a45f4`.
- The development frontend formatter had already succeeded and produced `2ae60264431cb10cb635e72aba9dfd2adaad23ce` from the implementation/checkpoint commits `ff243b0e29103e3b652d25f783ab7ac72af8f3fd` and `1f256c52eea6ca4ce131e11c8ed7e06753ed1fe5`.
- Exact-head security audit passed on the preceding checkpoint head. The full tests, SQLite suite, frontend contracts/build and other database/browser jobs were still running or pending; no full green result is claimed.
- Files changed in this correction: `app/Http/Controllers/Growth/PlatformAnnouncementController.php`, and this checkpoint.
- Next: verify current-head Pint, frontend contract/type/build, full SQLite and MySQL workflows. Local WAMP browser confirmation is not available from this environment.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged; all work stays on development; no merge.

### Validation results — announcement blank-screen fix — 2026-12-18

- Exact application/code head validated: `e198bb457ea72460cad58cad56c2d6659956d414`; parent implementation fixes are `ff243b0e29103e3b652d25f783ab7ac72af8f3fd`, frontend formatter output `2ae60264431cb10cb635e72aba9dfd2adaad23ce`, and PHP Pint correction `0c5e80fe3e14203570456d1bcd4262b1bf2a45f4`.
- Growth backend validation passed: 60 feature tests, 659 assertions; Laravel Pint passed after the conditional formatting correction.
- Growth frontend validation passed: production Vite build, TypeScript, and frontend checks.
- Growth dependency security audit passed; standalone dependency security audit on this exact head also passed.
- Real Persian Piper/Faster-Whisper round-trip validation passed.
- The complete SQLite PHPUnit suite and the generic MySQL 8.4 workflow were still running at checkpoint time; do not mark either as passed. Growth-specific MySQL migrations succeeded and the Growth behavior validation step was still running.
- Assistant 4 browser/axe and live Qwen3.5 inference workflows were still in progress; they are unrelated to the announcement fix.
- No local WAMP/browser session was available here. The actual `http://127.0.0.1:8000/announcements` visual check still needs to be confirmed after the user pulls the branch and rebuilds assets.
- No database migration or destructive data change is part of this fix. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase or cherry-pick.
- Next: collect the pending SQLite/MySQL outcomes and perform the local WAMP smoke test.

### Full-suite status update — 2026-12-18

- Rechecked exact validation runs on code head `e198bb457ea72460cad58cad56c2d6659956d414`.
- Generic SQLite quality workflow completed with `1307 tests, 11506 assertions, 1 failure, 13 skipped`. Its only failure is the existing unrelated `ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently`: expected `draft_created`, actual `created` at line 272. This test is outside announcement and Growth code; the full run stopped before frontend contract tests/build.
- Growth validation completed successfully on the exact code head: 60 Growth feature tests / 659 assertions; Pint; production build; TypeScript; frontend checks; dependency audit; and MySQL 8.4 migration + Growth validation all passed.
- The standalone security audit passed. Persian Piper/Faster-Whisper round-trip passed.
- Generic Operations MySQL full Laravel suite was still running after successful migration; no final result claimed. Assistant 4 browser/API and Qwen validation jobs were still running and are unrelated to the announcement fix.
- Local WAMP visual smoke test remains unperformed from this environment.
- Checkpoint-only commit `f104e825d9de73511a45c11d92f1fc2d2761931c` is the latest development branch head at this update. Main remains `0339f608ea3055254128e7008210a1311838a14d`; no merge.
- Next: collect the generic MySQL outcome and confirm the local WAMP route after the user updates their checkout.

## Cheque date picker modal focus — 2026-12-18

- Starting development HEAD: `3be1299a39cb92d54b93bbf4ec624a2ddc369321`; main observed at `0339f608ea3055254128e7008210a1311838a14d` and left untouched.
- The cheque issue-date and due-date fields now opt into the shared Persian calendar's centered modal presentation. The default popover remains unchanged for other date inputs.
- The modal is portaled to `document.body`, uses a full-screen dimmed/blurred backdrop, prevents background scrolling, supports Escape/backdrop dismissal and keyboard focus containment, and restores focus to the calendar trigger.
- Selecting a day or “today” commits the same canonical ISO date and smoothly fades/scales the calendar closed. Month navigation, date range limits and Persian calendar conversion remain shared with the existing picker.
- Changed files: `resources/js/components/ui/persian-date-picker.tsx`, `resources/js/pages/workspaces/cheques/index.tsx`, `tests/Frontend/PersianCalendar/component-contract.test.mjs`, and this checkpoint.
- Added a frontend contract test for the modal portal/backdrop/transition and both cheque date-field opt-ins.
- Tests, TypeScript, build and WAMP browser interaction have not been executed in this GitHub-connected environment. The exact-head GitHub Actions results must be checked after this commit; no passing result is claimed here.
- Active branch remains `development`; no merge, rebase or cherry-pick; `main` unchanged.
- Next: verify the exact-head frontend contract, TypeScript/build and browser workflows, then confirm the Persian calendar stays centered and fully visible on `/workspaces/64/cheques`.

### Date-versus-time prop contract hardening

- Follow-up source review moved `calendarPresentation` to the correct `PersianDateField` parameter/type; the time-only field retains its previous signature and behavior.
- Strengthened the frontend contract test so the modal presentation prop must be declared on the date field and absent from the time field.

## Primary platform administrator account and dashboard — 2026-12-18

- Starting development HEAD before this feature: 16d828ab93f9ed99aa25a5e328faaffcf9717b8b. Main remains 0339f608ea3055254128e7008210a1311838a14d; no write, merge, rebase or cherry-pick was performed on main.
- Main implementation commit: 42666bfca6e11ae7452a7dbaeac2399ff6c994f6. Frontend formatting commit: cd7dbbb8bf02168e4289bf61f3a7a81d6448c4c4. Dashboard stylesheet import correction: ff0acf25a4efdc54c9170e4a332eb467223b8fab. Frontend formatting commit after that fix: 3977d4925b1ddf61bac6fe8cc9a206f096d54ee4. Route-boundary documentation commit: 3be1299a39cb92d54b93bbf4ec624a2ddc369321. Later unrelated Cheque date-picker and formatter commits are retained on top of this work.
- Added local/testing-only Artisan command php artisan lenya:setup-platform-admin. It defaults to admin@lenya.test, creates the account with display name مدیر اصلی لنیا, sets email verification, and prompts for the password using a hidden prompt (the password is not embedded in source, echoed, or logged by the command). The User model's hashed password cast persists the password hash.
- The command fails closed if the email belongs to an existing non-admin user; it does not promote or alter that account. It preserves any existing GROWTH_PLATFORM_ADMIN_IDS entries, adds the new user ID, and clears cached configuration. It is forbidden outside local/testing.
- No tenant/workspace role or database migration was introduced. Platform authorization remains based on the existing immutable user-ID allowlist and EnsureGrowthPlatformAdmin middleware.
- Added a top-level GET /admin dashboard route protected by auth, EnsureGrowthPlatformAdmin, and the Growth admin throttle. Added an admin-only sidebar link. Dashboard data is platform-wide: users/new users, tenants, workspaces by type and active state, branches, configured platform admins, recent accounts and recent workspaces. Page is RTL, responsive and honors reduced-motion preferences.
- Changed files: app/Services/PlatformAdmin/PlatformAdminAllowlistFile.php; app/Console/Commands/SetupLocalPlatformAdmin.php; app/Http/Controllers/PlatformAdmin/PlatformAdminDashboardController.php; routes/growth.php; resources/js/components/app-workspace-navigation.tsx; resources/js/pages/admin/dashboard.tsx; resources/css/admin-dashboard-experience.css; package.json; tests/Feature/PlatformAdmin/PlatformAdminSetupCommandTest.php; tests/Feature/PlatformAdmin/PlatformAdminDashboardTest.php; tests/Frontend/PlatformAdmin/contract.test.mjs.
- SQLite full-suite validation on implementation commit 42666bfca6e11ae7452a7dbaeac2399ff6c994f6: 1312 tests, 11542 assertions, 1 failure, 13 skipped. Thus 1311 tests passed. The sole failure is the existing unrelated ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently assertion (expected draft_created, actual created). No PlatformAdmin test failed; all five new feature tests passed within that run.
- Growth validation on dashboard-fix code commit 3be1299a39cb92d54b93bbf4ec624a2ddc369321: 60 Growth feature tests passed (659 assertions); PHP Pint passed; production Vite build passed; TypeScript passed; frontend checks passed; Growth MySQL 8.4 migration and Growth validation passed. Standalone security audit also passed on this code line.
- Generic SQLite re-run and Operations MySQL workflow were still pending/cancelled at the latest poll; do not mark either as passed. The earlier full SQLite run result above is the only full-suite result currently verified.
- No local WAMP connection was available. The admin account has NOT been created in the user's local database yet; it will be created only when the user pulls development and runs the setup command interactively. No local browser smoke test has been performed.
- Next: user pulls development, runs php artisan lenya:setup-platform-admin and enters the requested initial password at the hidden prompt, then opens /admin. If local verification fails, inspect the exact command output without requesting the password.
- Development HEAD at checkpoint time: 6a6031eed56095d967b5a66a0b179e6005639245. Main was rechecked at 0339f608ea3055254128e7008210a1311838a14d and remains unchanged. No merge is performed or authorized.

### Modal keyboard focus boundary refinement

- The modal now wraps reverse keyboard traversal as well as forward traversal when focus starts on the dialog surface, so Shift+Tab cannot escape to elements behind the overlay.
- The Persian calendar contract test asserts this reverse-focus boundary alongside the modal/date-field contract.
- Frontend formatter succeeded on the preceding code head; full test, MySQL and security workflows were still pending/in progress at the last poll. This refinement requires fresh exact-head CI validation.


### Exact-head cheque calendar validation snapshot — 2026-12-18

- Calendar implementation and regression-test commit: `a01976cd8c5a3d3a1776797b48eafa2f5e09872a`.
- Exact-head frontend formatting workflow `50399681612`: **passed**.
- Exact-head full test workflow `50399681471`: **pending** at this checkpoint update; no test-suite pass is claimed.
- Exact-head Operations MySQL workflow `50399681487` and security audit `50399681518`: **in progress** at the last poll; no final conclusions are claimed.
- The frontend contract test covers modal portal/backdrop, both cheque date fields, correct prop ownership on the date field (not time field), and reverse focus trapping.
- No local WAMP browser session is accessible here. Visual interaction on `http://127.0.0.1:8000/workspaces/64/cheques` must still be confirmed in the user's local browser after pulling the branch and rebuilding assets.
- Development remains the only target branch. Main remains `0339f608ea3055254128e7008210a1311838a14d`; no merge or promotion was performed.

## Platform-admin tenant-free navigation / 403 regression — 2026-12-18

- Starting development HEAD: 7c8d0b2f3346fa70a1e529177d1909a43e643be0. Main remains 0339f608ea3055254128e7008210a1311838a14d and was not modified.
- Implementation commit: f3d929709947b52722cd6fea2db854f44daea05d. Frontend formatter commit: e7a48023aa5363924191e2155ccddbbcae3c2492. Test assertion refinement: 463e0286f7a21458255af0d2b99bdac2c296dc2c.
- Root-level platform-admin routes were missing from the tenant/workspace-context exemptions. Updated both SetCurrentTenant and SetCurrentWorkspace to treat /admin and /admin/* as platform-global routes, just like /admin/growth. Both middleware still clear request-local context before the early return and again in finally, preventing context leakage across long-running workers.
- The route's existing auth, EnsureGrowthPlatformAdmin, and growth-admin throttle are unchanged. Regular users remain denied; the fix does not add tenancy membership or broaden admin authorization.
- Added PlatformAdmin feature coverage for a tenantless Inertia visit and the full unauthenticated-intended-URL → login → /admin landing flow. Updated the frontend contract to protect the two middleware exemptions.
- Validation:
  - Frontend formatting workflow on implementation commit f3d9297 succeeded; Oxfmt commit e7a4802 is on top.
  - Security audit on e7a4802 succeeded.
  - The earlier full SQLite suite on f3d9297 completed with 1314 tests, 11554 assertions, 3 failures, 13 skipped. One failure is the existing unrelated WBS expectation (draft_created vs created); the two newly added tests failed at the Inertia test-helper assertion "Not a valid Inertia response", after the HTTP 200 and X-Inertia: true assertions had already passed. Those helper assertions were replaced with JSON-path assertions in commit 463e0286; this change is awaiting a fresh test run.
  - Full tests on 463e0286 are queued/pending at checkpoint time. Operations MySQL is in progress; security audit succeeded. No result is claimed for pending jobs.
- No local WAMP/browser connection is available. The first-click behavior still requires confirmation in the user's browser after pulling the latest development branch.
- Next: collect current tests and MySQL workflow results; if the JSON-path assertions pass, pull development and test login → /admin without a manual refresh. Do not merge this branch.
- Development HEAD at checkpoint time: 463e0286f7a21458255af0d2b99bdac2c296dc2c. Main was rechecked at 0339f608ea3055254128e7008210a1311838a14d and remains untouched.

### Admin login destination correction — 2026-12-18

- Added PlatformAdminLoginResponse and bound Fortify's LoginResponse in FortifyServiceProvider.
- For users whose IDs are in the existing GROWTH_PLATFORM_ADMIN_IDS allowlist, the default post-login destination is now /admin; ordinary users retain Fortify's configured dashboard destination. The response uses redirect()->intended(...) so an explicitly requested page (including an admin subpage) is preserved instead of being overwritten.
- Added an AuthenticationTest covering the default platform-admin landing; added another test ensuring a previously intended admin destination is preserved.
- Implementation commits: 73e61e0270071d81692cf145e8930ce3c2ff7c5a (initial platform-admin login landing) and 63872ac6ef9be1638b270a793d723cca4e7b6bca (preserve intended destination).
- Tenant/workspace context exemption and tenantless SPA/login-flow tests remain in f3d929709947b52722cd6fea2db854f44daea05d / 463e0286f7a21458255af0d2b99bdac2c296dc2c.
- Validation:
  - The full SQLite suite on 463e028 completed with 1314 tests, 11554 assertions, 1 failure and 13 skipped. The two platform-admin Inertia/login-flow tests passed after replacing the unsupported assertInertia helper use with JSON-path assertions. The only failure was the unrelated WBS assertion in ProjectAccountingActionToolProviderTest (expected draft_created, actual created).
  - Security audit succeeded on 73e61e0.
  - The full SQLite suite on 73e61e0 was in progress at checkpoint time. MySQL 8.4 migration/rollback validation had applied migrations and rollback/reapply passed, but the full MySQL suite was cancelled by the subsequent push. No final MySQL full-suite pass is claimed.
  - Fresh workflows for latest commit 63872ac were queued/pending at checkpoint time. Do not mark the latest login-response implementation or its added intended-destination test as passed until those workflows finish.
- No local WAMP/browser session is available. The final first-click login → /admin behavior remains to be verified on the user's machine after pulling the latest development.
- Current development HEAD: 63872ac6ef9be1638b270a793d723cca4e7b6bca. Main rechecked at 0339f608ea3055254128e7008210a1311838a14d and unchanged. No merge, rebase or cherry-pick.
- Next: collect CI for 63872ac; if green except the known WBS baseline, ask the user to pull development, run php artisan optimize:clear, npm run build, then sign in and open /admin. The admin account was already provisioned using the earlier setup command; do not recreate or reset it.


## Platform-admin login always opens the main control panel — 2026-12-18

- Starting development HEAD: `4556681bdf81c559e99c3de3a63cdc7fb5961f3e`; implementation commit: `85379d33467c007787ccb47cd40dbf7862643172`; regression-test commit: `ddbfe374e3adefd7fc170cda1ebfc1a231686911`.
- Root cause: `PlatformAdminLoginResponse` used `redirect()->intended($defaultRedirect)` for every account. Laravel's stored `url.intended` could therefore override the platform-admin fallback and send the admin to an old normal dashboard URL such as `/dashbord`.
- Platform admins now have their stale `url.intended` session value cleared and are redirected directly to the named `admin.dashboard` route. The configured Fortify/intended redirect behavior is unchanged for non-admin users.
- Authentication regression tests now cover a stale absolute `/dashbord` intended URL being ignored and removed, and confirm that even an intended admin subpage lands on the main `/admin` dashboard.
- Changed files: `app/Http/Responses/PlatformAdminLoginResponse.php`, `tests/Feature/Auth/AuthenticationTest.php`, and this checkpoint.
- Test execution and exact-head CI have not yet been verified for these commits; no new pass is claimed. Await the SQLite/full suite and security workflow, then rerun the focused authentication tests if the CI report is incomplete.
- No local WAMP/browser session is available here, so the first-login visual confirmation remains pending after the user's local checkout is updated.
- Development HEAD before this checkpoint update: `ddbfe374e3adefd7fc170cda1ebfc1a231686911`. Main remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged; all edits remain on development. No merge, rebase or cherry-pick.
- Next: collect exact-head CI and have the local WAMP checkout fast-forward to development, clear Laravel caches, rebuild assets, then verify sign-in lands directly on `/admin`.


## Platform-admin sidebar, editorial publishing studio and navigation-loading correction — 2026-12-18

- Starting development HEAD: `8001fcb151f05108de71fec4a20bafc310955498`. Main was rechecked at `0339f608ea3055254128e7008210a1311838a14d`; it remains untouched.
- The admin missions, mission-users and mission-user-detail pages were each wrapping themselves in a second `AppLayout` even though the global Inertia app already supplies the persistent layout. Removed those nested wrappers so the admin pages render inside one shared sidebar/shell.
- Added a dedicated platform-admin navigation group, visible only when the shared `growth.isPlatformAdmin` flag is true. It includes the global dashboard and the growth/admin destinations for missions, user points, articles, announcements, content, media, plans, leads, campaigns, experiments, demos, marketing agent and industries. Sidebar workspace values now tolerate a tenantless platform-admin session.
- Removed hover-prefetch from workspace-sidebar links and added a route-start guard that ignores Inertia prefetch visits. The actual navigation click remains responsible for route progress and page-element transitions.
- Added a platform article model, migration, platform-admin controller and public controller. Editorial routes under `/admin/growth/articles` remain inside the existing authenticated `EnsureGrowthPlatformAdmin` middleware group. Public readers can browse `/articles` and open published article slugs only.
- Added the editorial studio with draft/publish, edit, slug/category/summary, Markdown toolbar and preview, tags, cover-image upload, featured selection, article library, and public preview. Added separate public journal/listing/detail layouts. Markdown output strips raw HTML and disables unsafe links; public listing responses omit full article bodies.
- Added feature and frontend contract tests and registered the frontend contract in `test:frontend:contracts`.
- Changed/new files include: `routes/growth.php`, `app/Models/PlatformArticle.php`, `app/Http/Controllers/Growth/PlatformArticleAdminController.php`, `app/Http/Controllers/Growth/PublicArticleController.php`, `database/migrations/2026_12_18_234000_create_platform_articles_table.php`, `resources/js/pages/admin/missions/index.tsx`, `resources/js/pages/admin/missions/users.tsx`, `resources/js/pages/admin/missions/user.tsx`, `resources/js/components/app-workspace-navigation.tsx`, `resources/js/components/app-content.tsx`, `resources/js/app.tsx`, `resources/js/layouts/public-article-layout.tsx`, `resources/js/pages/admin/growth/articles/index.tsx`, `resources/js/pages/articles/index.tsx`, `resources/js/pages/articles/show.tsx`, `resources/css/app-workspace-sidebar.css`, `resources/css/article-content.css`, `tests/Feature/Growth/PlatformArticlesTest.php`, `tests/Frontend/Growth/platform-articles.test.mjs`, `tests/Frontend/SPA/navigation-contract.test.mjs`, `package.json`, and this checkpoint.
- Local PHP/Pest, frontend test and browser tests have not been executed in this environment. Exact-head GitHub Actions results must be collected after the implementation commit; no pass is claimed yet. The user's local WAMP browser is not accessible here.
- No schema migration was executed against the user's local database. After updating the local checkout, apply `php artisan migrate`, clear caches and rebuild frontend assets before opening the article studio.
- No merge, pull-request merge, rebase or change to `main` was performed. Keep all follow-up work on `development`.
- Next: collect exact-commit CI, fix any reported failures on `development`, and then verify the admin navigation and article publish → public view flow in the local WAMP browser.


## Validation follow-up — admin editorial studio and sidebar navigation — 2026-12-18

- Latest development HEAD before this checkpoint update: `414c4845445349dfe30c19b88d555a9536476400`.
- Main was rechecked at `0339f608ea3055254128e7008210a1311838a14d`; it remains unchanged. No merge, rebase, force-push or work on main.
- Follow-up commits on development:
  - `c797d7388452fbce07ee3b1961a62b09c220e04d`: repository Oxfmt formatting of the newly-added editorial and sidebar files; formatting validation passed.
  - `845f27bc9a2e57c8da01ad35fc7aa1cf10e13658`: fixed Persian/Arabic comma separators for article tags; the Growth feature-test run then passed all 63 tests and 680 assertions.
  - `414c4845445349dfe30c19b88d555a9536476400`: adjusted string concatenation to the repository Laravel Pint style after the previous run reported a single `concat_space` formatting issue.
- Exact-head CI for `414c484` as of this checkpoint:
  - Growth backend tests: **passed**; the three PlatformArticlesTest cases pass, and the complete Growth feature subset reports 63 passed / 680 assertions.
  - Laravel Pint: **passed** across 89 files.
  - Growth dependency security audit: **passed**.
  - Dependency vulnerability audit: **passed**.
  - Growth frontend build / Wayfinder / TypeScript / frontend checks: **passed** on `414c484`.
  - MySQL 8.4 migrations and Growth verification: still running; the previous run on `845f27b` showed migrations applied successfully but verification stopped at the tag-delimiter failure that was fixed in that commit. Await the fresh run.
  - Full SQLite quality suite and frontend contracts: still running on `414c484`. The previous run on `50ed06d` had 2 failures: the article tag-separator test (fixed in `845f27b`) and an unrelated pre-existing `ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently` mismatch (`draft_created` expected, `created` actual). Recheck the new full-suite result before deciding whether any new issue remains.
  - The earlier frontend-format workflow's push step failed because another concurrent commit moved the branch; the intended formatting changes were applied by the successful formatting run and exist in `c797d73`. This was a non-fast-forward race, not a formatter failure.
- The admin double-sidebar fix, admin-only navigation, removal of sidebar hover prefetch, route-loader prefetch guard, article publishing studio, public journal pages, content sanitization and feature tests remain implemented on development.
- No local WAMP or browser session is accessible here. The user's local database has not been migrated and local browser verification is still pending.
- Next: collect the still-running exact-head frontend / SQLite / MySQL checks. Then update the local WAMP checkout from `development`, run `php artisan migrate`, `php artisan optimize:clear`, and `npm run build`; verify admin sidebar, article publish → public view, and click-only transition behavior in the user's browser.


- CI status refresh after the checkpoint commit: the Growth frontend build, Wayfinder generation, TypeScript and frontend checks completed successfully on `414c484`. Growth backend tests and Pint also passed on that exact code commit. MySQL 8.4 verification and the broader full SQLite quality workflow were still running at the latest status check; no success or failure is claimed for those pending jobs.


- Final quality-suite update for code commit `414c4845445349dfe30c19b88d555a9536476400`: the full SQLite PHPUnit suite completed with 1,320 tests, 11,594 assertions, 13 skipped and **1 unrelated failure**. The only failure is `Tests\\Feature\\Ai\\Actions\\ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently`, which expects `draft_created` but receives `created`; this test is outside the article/navigation change and was not modified. The new `PlatformArticlesTest` cases passed in the full run.
- Final confirmed CI results at this update: Growth backend feature tests **passed** (63 tests / 680 assertions); Laravel Pint **passed** (89 files); Growth frontend build, Wayfinder, TypeScript and frontend checks **passed**; Growth dependency security audit and the general dependency vulnerability audit **passed**.
- MySQL 8.4 migration/verification is still in progress on the latest code run; do not treat it as passed until the verification step completes. The earlier `845f27b` run had successfully applied the MySQL migrations but stopped in verification on the Persian-tag delimiter assertion, which was corrected and passed in the later SQLite/Growth feature run.
- Current branch head before this checkpoint refresh: `134d9bcb8dfc172dd43db5cd77132cdbb5888bd3`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged. No merge or destructive operation performed.


## Article image delivery and editorial studio expansion — 2026-12-18

- Starting development HEAD for this task: `fc17fad94bc6af7a5c26bcdb0997a4d62c30a71c`.
- Implementation commit: `cda226c9c7ff1137cf4bd4977a55116b00d3f69c` — `feat(articles): fix cover media and expand editorial workflow`.
- Main was rechecked at `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged. No merge, rebase, force-push or direct main modification was performed.
- Image root cause at code level: legacy cover URLs were generated by `Storage::disk('public')->url(...)`, which depends on `APP_URL` and the public `/storage` symlink. This is fragile on local WAMP when the link is missing or the browser host differs from configured `APP_URL`. The exact local-machine cause was not observable from this environment.
- Legacy cover images now stream through Laravel routes for public articles and authenticated admin previews. The routes read from the configured disk via `readStream`, validate image MIME types, and set safe response headers; no public storage symlink or absolute `APP_URL` is needed for rendering.
- New cover and inline images upload into the existing private Growth Media Library (`local` disk). Drafts use the authenticated media preview endpoint; a cover/inline image is served publicly only when referenced by published content.
- Expanded publishing studio: recent media-library selection/upload, cover alt text and caption, inline image insertion, Markdown tools for headings/emphasis/lists/quotes/links/tables/code/dividers/images, live preview, draft/publish/schedule states, categories/tags, featured article, SEO title/description, canonical URL, social title/description, Open Graph/Twitter metadata, and revision history with restore.
- Scheduled posts are promoted by `articles:publish-scheduled` every minute through Laravel's scheduler. Local development needs `php artisan schedule:work` running for scheduled posts to publish automatically.
- Added revision-to-media references to retain images used by prior article versions. Media deletion and retention pruning protect media used by current articles, drafts and historical revisions.
- Added eight feature tests covering admin access, article publishing and sanitization, private image upload/publication gating, legacy image delivery without storage symlink, scheduled publication, revision restore/media retention, expired-media protection for draft articles, and draft privacy. Expanded the frontend contract suite to cover the editorial additions.
- Files changed in the implementation commit: `database/migrations/2026_12_18_235100_extend_platform_articles_editorial_features.php`, `app/Models/PlatformArticle.php`, `app/Models/PlatformArticleRevision.php`, `app/Http/Controllers/Growth/PlatformArticleAdminController.php`, `app/Http/Controllers/Growth/PublicArticleController.php`, `app/Http/Controllers/Growth/GrowthMediaController.php`, `app/Console/Commands/PruneGrowthMediaAssets.php`, `routes/growth.php`, `routes/console.php`, `resources/js/pages/admin/growth/articles/index.tsx`, `resources/js/pages/articles/index.tsx`, `resources/js/pages/articles/show.tsx`, `tests/Feature/Growth/PlatformArticlesTest.php`, and `tests/Frontend/Growth/platform-articles.test.mjs`.
- Tests for this new commit have not yet run; do not claim success until exact-commit CI confirms Pint, migrations on SQLite/MySQL, all eight article feature tests, frontend contracts, TypeScript and production build. Previous full-suite status from the prior task was one unrelated AI accounting assertion failure (`draft_created` expected, `created` actual).
- Local WAMP/browser access was unavailable. After fetching `development` locally, run `php artisan migrate`, `php artisan optimize:clear`, and `npm run build`; run `php artisan schedule:work` for schedule testing. Verify the cover image on admin and public pages, inline images, publish flow and scheduled publication.


## Remove duplicate platform Growth sidebars — 2026-12-18

- Starting development HEAD: `ce3dffa823b0e928435c5bf993a5c153ada13844`. Main remained `0339f608ea3055254128e7008210a1311838a14d`.
- Root cause: `resources/js/app.tsx` already installs the persistent `AppLayout` for authenticated Inertia pages, but all ten top-level Growth pages below also rendered their own `AppLayout`. Each inner wrapper mounted another complete app shell and sidebar inside the persistent shell.
- Removed the nested wrappers and their imports from:
  - `resources/js/pages/admin/growth/dashboard.tsx`
  - `resources/js/pages/admin/growth/content/index.tsx`
  - `resources/js/pages/admin/growth/media/index.tsx`
  - `resources/js/pages/admin/growth/plans/index.tsx`
  - `resources/js/pages/admin/growth/leads/index.tsx`
  - `resources/js/pages/admin/growth/campaigns/index.tsx`
  - `resources/js/pages/admin/growth/experiments/index.tsx`
  - `resources/js/pages/admin/growth/demos/index.tsx`
  - `resources/js/pages/admin/growth/industries/index.tsx`
  - `resources/js/pages/admin/growth/agent/index.tsx`
- The ten pages now render as content fragments inside the single persistent app shell. Existing Persian breadcrumbs were moved into a route-aware map in `resources/js/layouts/app-layout.tsx`; breadcrumbs remain visible without creating another sidebar.
- Added a frontend regression contract in `tests/Frontend/PlatformAdmin/contract.test.mjs` that checks all ten pages contain no nested `AppLayout`, checks that the global shell is installed once, and checks breadcrumb coverage for all ten paths.
- Implementation commit: `d7dd4df70b684a0612b894b77f71e94b3cbb6789`. Regression-test commit: `e940e095869429ad66312844557080b31a61a7e7`. The current development branch was verified as a descendant of the regression-test commit; subsequent unrelated commits did not modify these shell files.
- Validation at checkpoint time:
  - The frontend-format workflow on `e940e09` ran Oxfmt successfully, but its final push failed because concurrent commits advanced `development` during the job (non-fast-forward). A later formatter run on `fc8e7df` passed for its own mission-UI files; it did not re-run the full formatter on this sidebar change.
  - Security audit passed on descendant commit `b157c63c52ae806812f7a42fd7b45aa32bc33698`.
  - The full SQLite quality run on `b157c63` remained in progress at the last poll; exact-head tests on newer commits were pending or cancelled by subsequent pushes. No frontend contract, TypeScript, build, full SQLite or MySQL pass is claimed for this sidebar change yet.
  - No local WAMP/browser session is available here, so visual confirmation on the ten local URLs remains pending.
- Files changed: the ten page files above, `resources/js/layouts/app-layout.tsx`, `tests/Frontend/PlatformAdmin/contract.test.mjs`, and this checkpoint.
- No migration, database update or destructive operation. No merge, rebase or cherry-pick. All changes remain on `development`; `main` was not modified.
- Next: collect a stable exact-head frontend contract, TypeScript/build, SQLite/MySQL and security result after concurrent development pushes settle; then update the user's local WAMP checkout and visually verify each Growth route has one sidebar.
- Development HEAD before this checkpoint append: `07755ca64a836e68d657fa75de1e83b5bd17f36c`; main rechecked at `0339f608ea3055254128e7008210a1311838a14d`.


- Validation follow-up for article-editor code commit `cda226c9c7ff1137cf4bd4977a55116b00d3f69c`: the Growth backend and frontend build both failed because the media-library ternary in `PlatformArticleAdminController::index()` had a trailing comma after `->values()` before the `:` branch. This produced PHP ParseError at line 72; the frontend Wayfinder build failed when artisan route type generation parsed the same controller. The format workflow successfully ran Oxfmt checks but its auto-format push was rejected as non-fast-forward because another commit moved development.
- Fixed that syntax in `7bea5c965bd8672ad769a13700dae10f123516ee` (`fix(articles): correct media library index syntax`). Exact code fix is on development. At checkpoint time, only the dependency vulnerability audit was queued for this fix commit; PHP/TypeScript/MySQL checks had not rerun yet. Do not claim them passed until a fresh CI run confirms.
- Main was rechecked at `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged. No force-push, merge, or direct main modification.


## 2026-12-18 — تکمیل تنظیم پلن هدف و اثبات مأموریت‌ها

- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه توسعه: فقط `development`
- آخرین commit اجرایی این مأموریت پیش از به‌روزرسانی اسناد: `a87dc35f3eae41519eed89ffc7d93dafc678dba5`
- commit به‌روزرسانی مستندات محصول: `baac53941ee6784e36d2077c9ff6ef320042a3a2`
- `main` هنگام بازبینی روی `0339f608ea3055254128e7008210a1311838a14d` بود؛ اختلاف با development برابر 638 commit جلو و صفر commit عقب بود. هیچ commit، merge، rebase یا push مستقیمی به main انجام نشد.

### تکمیل‌شده

- علت محدودیت پلن هدف پیدا شد: فیلتر کد `business` در کوئری فهرست پلن‌ها و اعتبارسنجی/اعطای پاداش. این محدودیت حذف شد؛ انتخاب پلن اکنون به فعال‌بودن و داشتن حداقل یک entitlement وابسته است. سرویس دریافت پاداش همچنان سطح پلن را نسبت به اشتراک پایه کنترل می‌کند و پاداش در فضای شخصی کاربر اعمال می‌شود.
- فرم ایجاد/ویرایش پاداش پلن هدف را قابل انتخاب کرده و توضیح می‌دهد که پلن هدف یعنی مجموعه قابلیت‌هایی که برای مدت جایزه به فضای شخصی کاربر اعطا می‌شود.
- فرم مأموریت مدیر راهنمای گام‌به‌گام، عنوان مدرک، راهنمای محتوای مدرک و کانال‌های مجاز اثبات (تصویر/اسکرین‌شات، ویدئو، PDF و متن) را ثبت می‌کند. مقادیر در JSON موجود `requirements` ذخیره شده‌اند؛ migration جدید لازم نبود.
- صفحه مأموریت کاربر راهنمای مراحل و مدرک مورد انتظار را نمایش می‌دهد و ورودی‌ها را بر اساس کانال‌های مجاز همان مأموریت محدود می‌کند.
- backend نوع واقعی فایل را بررسی می‌کند؛ فایل‌ها رمزگذاری‌شده و در storage خصوصی ذخیره می‌شوند. مدیر مجاز می‌تواند تصویر/ویدئو را از route دارای مجوز، با audit و headerهای محافظتی پیش‌نمایش کند یا فایل را دانلود کند.
- رضایت نگهداری برای مدرک متنی و فایل الزامی شده است. نبود رضایت در backend رد می‌شود و زمان/نسخه رضایت برای هر نوع مدرک ثبت می‌شود.
- تست‌های رگرسیون برای پلن غیر Business، ویرایش پلن هدف، پلن غیرفعال، نوع مدرک غیرمجاز، مدرک متنی با/بدون رضایت و پیش‌نمایش خصوصی اضافه شدند.

### فایل‌های تغییرکرده

- `app/Http/Controllers/Growth/PlatformMissionsAdminController.php`
- `app/Http/Controllers/PlatformMissionsController.php`
- `app/Services/PlatformMissions/MissionSubmissionService.php`
- `app/Services/PlatformMissions/RewardRedemptionService.php`
- `resources/js/pages/admin/missions/index.tsx`
- `resources/js/pages/missions/index.tsx`
- `tests/Feature/PlatformMissions/MissionEvidenceStorageTest.php`
- `tests/Feature/PlatformMissions/PlatformMissionsAdminConfigurationTest.php`
- `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`
- `tests/Frontend/PlatformMissions/contract.test.mjs`
- `docs/product/platform-missions-and-rewards.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی و وضعیت تست

- Security Audit روی کد اجرایی `a87dc35`: موفق.
- Growth MySQL 8.4 migrations و تست‌های اختصاصی Growth روی `a87dc35`: موفق.
- عملیات MySQL 8.4 مخزن: migrationها موفق؛ اجرای کامل Laravel suite هنگام آخرین بررسی هنوز در حال اجرا بود.
- تست کامل SQLite قبلی روی commit پیش از اصلاحات نهایی: 1,333 تست، 11,681 assertion، 13 skipped، دو error و دو failure. دو مورد مربوط به همین تغییرات (کد پلن‌های آزمایشی تکراری و رضایت مدرک متنی) با commitهای بعدی اصلاح شدند؛ اجرای quality روی اصلاح نهایی هنوز در صف/در حال اجرا بود و نتیجه موفقی برای آن ثبت نشده است.
- همان اجرای قدیمی یک failure مستقل و خارج از این مأموریت داشت: `ProjectAccountingActionToolProviderTest::test_wbs_revision_creation_requires_explicit_approval_and_replays_idempotently`؛ مقدار مورد انتظار `draft_created` و مقدار واقعی `created` بود.
- Growth backend validation در Pint روی سه فایل خارج از محدوده مأموریت متوقف شد: `PlatformArticleAdminController.php`، `routes/console.php` و `PlatformArticlesTest.php`. کنترلر مأموریت دیگر در فهرست style issues نبود.
- Growth frontend production build و TypeScript گذشتند؛ مرحله lint به‌علت import استفاده‌نشده `Tag` در `resources/js/pages/admin/growth/articles/index.tsx` شکست خورد (خارج از محدوده این مأموریت).
- مرورگر محلی/WAMP در این محیط در دسترس نبود؛ تأیید بصری دستی در `http://127.0.0.1:8000/admin/growth/missions` و پنل کاربر هنوز انجام نشده است.

### ادامه کار

- نتیجه نهایی workflowهای تست روی HEAD اجرایی `a87dc35` را پس از اتمام اجرا ثبت کن؛ commit `baac539` فقط مستندات را تغییر داده است.
- خطاهای CI مربوط به فایل‌های مقاله/زمان‌بندی و تست مستقل AI را از این مأموریت جدا نگه دار؛ بدون مجوز، scope را به آن‌ها گسترش نده.
- پس از CI، فرم مأموریت/پاداش را در WAMP بررسی کن: انتخاب پلن غیر Business، ایجاد مأموریت تصویرمحور و متن‌محور، ارسال با/بدون رضایت، پیش‌نمایش مدرک توسط مدیر، تأیید/رد و اعطای امتیاز.
- همه تغییرات روی `development` باقی بمانند؛ merge یا تغییر `main` بدون اجازه صریح ممنوع است.


## Increase page-loading and entrance animation visibility — 2026-12-18

- Starting development HEAD: `1a4570d12de7192c2c15b161b559e2778f32d913`. Main was verified at `0339f608ea3055254128e7008210a1311838a14d` and left unchanged.
- Extended the shared page-entry animation:
  - element motion duration: 760ms → 980ms;
  - row stagger: 96ms → 112ms;
  - column stagger: 48ms → 60ms;
  - maximum stagger delay: 720ms → 900ms;
  - page-entry state lifetime: 1600ms → 2100ms.
- Extended the route shimmer cycle from 1.9s to 2.4s and the direction-aware progress sweep from 2.2s to 2.6s.
- Added minimum route feedback durations so fast server responses no longer make loading feedback disappear immediately: progress remains visible for at least 620ms; skeleton starts after a short 180ms grace period and, once shown, remains visible for at least 680ms. The route response/navigation itself is not delayed; only the visual handoff is allowed to finish.
- Kept loading event listeners mounted across Inertia page swaps by using a current-page ref. This prevents a React effect cleanup on component/path changes from cancelling the minimum-visibility timer. Flame/AI pages remain excluded, and the existing reduced-motion guard in `animatePageElements` is unchanged.
- Added/updated regression assertions for minimum route-feedback timing, shimmer/progress cycle durations, increased stagger/motion values, and page-entry lifetime.
- Changed files:
  - `resources/js/components/app-content.tsx`
  - `resources/js/lib/page-motion.ts`
  - `resources/css/loading-experience.css`
  - `resources/css/route-transition.css`
  - `tests/Frontend/SPA/loading-experience.test.mjs`
  - `tests/Frontend/SPA/navigation-contract.test.mjs`
  - this checkpoint.
- Implementation commits: `f0653158137941549f2112704fe29c5f5df1674a` (animation and timing update), `4c851ae870719dd8c30c642bef20c433814bce4a` (keep feedback listeners alive through page swaps), and `4caacf1ee0d535ee30004a567e6f222e5c85a3ef` (Oxfmt formatting).
- Validation:
  - The initial formatting attempt exposed malformed escaped line breaks in the newly added test assertions; those test files were rebuilt from the prior valid versions and corrected in the follow-up commit.
  - The frontend-format workflow then passed on commit `4c851ae`; its automated Oxfmt commit is `4caacf1`.
  - On `4caacf1`, the full tests workflow was pending, the security audit was in progress, and Operations MySQL 8.4 was in progress at checkpoint time. No full-suite, TypeScript, frontend-contract, build or MySQL pass is claimed yet.
  - No local WAMP/browser session is available here, so visual confirmation of the longer transitions remains pending.
- No migration or database changes. All implementation is on `development`; no merge, rebase or cherry-pick. Main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: collect exact-head tests, frontend contracts, TypeScript/build, security and MySQL results; fix any issues introduced by these timing changes; then verify a fast and a slow Inertia navigation in the local browser.
- Development HEAD before this checkpoint append: `4caacf1ee0d535ee30004a567e6f222e5c85a3ef`.

## Local user directory export — 2026-12-18

- Starting HEAD: \`6c7131bd42d9c79f3080024317c34171805ac35c\` on \`development\`; latest observed \`main\`: \`0339f608ea3055254128e7008210a1311838a14d\`. The immediately preceding development commit only hardened Growth article media delivery and editorial filters; this task does not touch those files.
- Added the local-only Artisan command \`php artisan lenya:export-users\`. It exports every registered user to a UTF-8/BOM CSV under \`storage/app/private/exports\`, chunked in batches of 250.
- CSV fields: user ID, name, email, email-verification state, creation date, platform-admin role, tenant roles (including personal ownership), workspace roles/status, and branch roles/status.
- Passwords, password hashes, remember tokens, two-factor secrets and recovery codes are not exported. Passwords are stored as one-way hashes and cannot be recovered; the CSV explicitly marks this. Local test-account passwords must be set or rotated using the existing local-only review-account commands rather than exposing real users' credentials.
- The command refuses non-local/non-testing environments, verifies required schema tables, writes only inside the private storage directory, uses a unique filename, restricts file mode where supported, escapes CSV values, and prefixes spreadsheet-formula-like cells to prevent formula injection. The generated export directory is git-ignored.
- Added \`tests/Feature/UserDirectoryExportCommandTest.php\` covering all-user output, platform and tenant roles, missing password-hash exposure, and spreadsheet formula escaping.
- Changed files: \`app/Console/Commands/ExportLocalUserDirectory.php\` (new), \`tests/Feature/UserDirectoryExportCommandTest.php\` (new), \`.gitignore\`, and this checkpoint.
- Validation at commit creation: tests are added but have not yet been executed against the local WAMP database. Run \`php artisan test --filter=UserDirectoryExportCommandTest\`, \`vendor/bin/pint --test app/Console/Commands/ExportLocalUserDirectory.php tests/Feature/UserDirectoryExportCommandTest.php\`, then \`php artisan lenya:export-users\` locally after \`php artisan migrate\`. No test pass is claimed here.
- Next: verify CI on the exact resulting development commit and have the local owner generate the CSV from the database containing the intended user population. Keep \`main\` unchanged; no merge or promotion.


## Missions and rewards administration refinement — 2026-12-18

- Starting HEAD: `9914128b3f35f356c84eb53f13fb540ec4c71d7c` on `development`.
- Protected `main` was verified at `0339f608ea3055254128e7008210a1311838a14d`; development was 650 commits ahead and zero behind. No main writes, merges, rebases, cherry-picks or force-pushes were performed.
- The admin review inbox is now a searchable Laravel paginator (10 per page) with a dedicated `submission_page` cursor, preserving the existing mission list's own pagination. Search covers submitter name, email and mission title; the former fixed 30-row limit is removed.
- Mission create/edit and reward create/edit expose schedule dates and global redemption/completion limits in collapsed advanced-settings sections. The primary form stays focused on essential content; optional campaign controls are available on demand.
- Reward update now validates schedule dates consistently with reward creation. Local date-time values are serialized in the application timezone for edit forms.
- Feature and frontend regression checks cover review pagination/search, scheduled mission creation, scheduled reward creation/editing and campaign capacities.
- Changed files: `app/Http/Controllers/Growth/PlatformMissionsAdminController.php`, `resources/js/pages/admin/missions/index.tsx`, `tests/Feature/PlatformMissions/PlatformMissionsAdminConfigurationTest.php`, `tests/Frontend/PlatformMissions/contract.test.mjs`, and this checkpoint.
- Validation is pending until exact-commit GitHub Actions complete. No local PHP, TypeScript, frontend or browser result is claimed from this environment.
- Next: verify PHP/Pint, MySQL and SQLite migration/test jobs, frontend contracts, TypeScript and production build; fix only failures attributable to this change. Then update the local WAMP checkout from `development` for browser acceptance.
- All work remains on `development`; no merge is authorized. `main` remains unchanged.


### Review inbox density refinement

- Pending-review cards are collapsed by default and show only mission, applicant, submission time and reward points. Evidence preview/download and approve/reject controls appear after opening a selected request.
- The disclosure control has a visible rotating chevron and keeps the evidence review workflow keyboard-accessible through native `details/summary` semantics.
- Removed a duplicate reward-form state key found during post-implementation source review before type checking.
- Added a frontend contract protecting the compact review-card behavior. Exact-head test/build/browser validation is still pending.


### Final source review and validation handoff — 2026-12-18

- Latest application/test HEAD before this checkpoint append: `2ec65cde2d983dff036b70f12978d1c1dc9d1284` on `development`.
- Latest `main` observed: `0339f608ea3055254128e7008210a1311838a14d`; `development` is 663 commits ahead and zero behind. No change or merge was made to main.
- Follow-up source review removed a duplicate `max_total_redemptions` key in reward edit state, changed the proof-review cards to collapsed-by-default native disclosures with a visible chevron, synchronized search input state with browser navigation, and made a one-time mission default to one completion per user.
- Source assertions confirm the fixed 30-row query limit is gone, review pagination uses its own `submission_page` cursor, schedule data is serialized for edit forms, the reward editor has no duplicate capacity key, and the queue cards render collapsed.
- New automated coverage includes:
  - Laravel feature tests for more-than-one-page review queues, user/email search, scheduled mission creation and scheduled reward creation/editing.
  - Frontend contracts for pagination, search, collapsed proof cards, schedule controls, filter-history synchronization and the one-time mission default.
- Exact-HEAD GitHub Actions and combined status lookup returned no workflow runs and no status checks for `2ec65cde2d983dff036b70f12978d1c1dc9d1284`. Therefore no automated test, Pint, TypeScript, build or security pass is claimed for this refinement.
- This environment cannot reach the user's WAMP browser or run the repository's PHP/Node toolchain. Local visual acceptance remains pending.
- Next: run the focused Platform Missions feature test, frontend contracts, Pint, TypeScript and production build in CI or on the local WAMP checkout; inspect the mission and reward create/edit forms, filter/paginate the review queue, open proof details, approve and reject submissions, and confirm schedule boundaries. Keep all work on `development`; no merge is authorized.


## Article image delivery and editorial studio follow-up — 2026-12-18

- Starting HEAD for this follow-up: `fc17fad94bc6af7a5c26bcdb0997a4d62c30a71c`. Latest verified development HEAD when this checkpoint was prepared: `b8fc8ab422b4e4c75bff672baa6f6cb4d7f36ec0`. Main remains `0339f608ea3055254128e7008210a1311838a14d`; no main changes or merges were made.
- The earlier article section documents the legacy cover-image root cause: storage URLs depended on `APP_URL` and the public storage symlink. This follow-up hardens the newer private-media path as well:
  - Published-reference lookup now checks the optional Growth landing-page table/column before querying it, so a partially migrated schema cannot break public image delivery.
  - Public and admin media previews stream from the private disk using `readStream`, with explicit inline content disposition, MIME type, no-sniff/CSP headers and cache policy.
  - Public media remains inaccessible while only referenced by a draft; it becomes available only when a published article/landing page references it.
  - Inline Markdown images are inserted as standalone blocks, matching the editor preview parser; public article list/detail images fall back gracefully if a URL is stale or unavailable.
- The editorial studio now adds direct image paste, drag/drop, multi-image upload, searchable media-library reuse, H3/strikethrough/checklist/callout/CTA blocks, editorial-readiness checklist, estimated reading time, search-result snippet preview, server-side article search/status filters, and duplicate-as-draft. Existing cover metadata, categories/tags, SEO/social fields, canonical URL, scheduling, revision history and restore remain available.
- Added a regression test that checks an inline media URL returns 404 while its article is a draft and streams the image with inline headers after publication. The frontend contract checks the new editor/media tools, search/filter/duplicate controls and public-image fallbacks.
- Additional changed files in this follow-up: `app/Http/Controllers/Growth/GrowthMediaController.php`, `app/Http/Controllers/Growth/PlatformArticleAdminController.php`, `resources/js/pages/admin/growth/articles/index.tsx`, `resources/js/pages/articles/index.tsx`, `resources/js/pages/articles/show.tsx`, `tests/Feature/Growth/PlatformArticlesTest.php`, `tests/Frontend/Growth/platform-articles.test.mjs`, and this checkpoint. No additional migration was introduced by this follow-up; the previously documented article/editorial migration must still be applied locally.
- Follow-up commits: `6c7131bd42d9c79f3080024317c34171805ac35c` (media delivery and admin filters), `9251b36fe5e58e8b5abd9e1e84fdcca4fc17aafc` (editor tools), `847369d8a26d515de21f65bf5124bd8005eb0bea` (public fallbacks and frontend contract), `bc7a463e65cfee6b3b2edf0576d6f1360638e613` (inline image regression), `c283ad03114afa160b318643f1a7cfacc7d28a02` (editor syntax correction), and `043e9bda8d1afe6a07ed3969d82091b8c0b240b2` (frontend assertion correction).
- Validation on code commit `043e9bda8d1afe6a07ed3969d82091b8c0b240b2`: dependency security audit **passed**; MySQL 8.4 migrations **passed**, with the complete MySQL Laravel suite still running; the full SQLite PHPUnit suite was still running. Frontend formatting ran Oxfmt and reported all matched files correctly formatted, but its generated formatting commit could not push because concurrent commits had advanced `development` (non-fast-forward). The test/build jobs have not yet produced a final pass. Do not claim full validation.
- No WAMP/browser session is available here. Local visual confirmation and the actual WAMP upload/storage configuration remain unverified. Next: collect the pending SQLite/MySQL suite results and frontend contracts/types/build; if the Oxfmt auto-push race persists, reapply the formatter output on the latest development head without rewriting history; then test cover and inline image display locally after `php artisan migrate`, `php artisan optimize:clear`, and `npm run build`.
- All work remains on `development`. Keep `main` unchanged; no merge is authorized.


## Article image delivery validation addendum — 2026-12-19

- Development HEAD before this checkpoint update: `864e380f79fe0cf88d1aef5cca5bd2b5f86d5dbd`. Main was verified at `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged. Work from other concurrent development tasks (currently billing/plan management) is preserved; no files from those tasks were modified here.
- The article media and publishing changes remain present on current development. Public cover and inline media stream from the private Growth media disk with MIME, inline disposition, no-sniff/CSP and cache headers. Draft media remains private; public access is gated by a published article/landing-page reference. Legacy cover images use Laravel streaming rather than an absolute APP_URL or a public storage symlink.
- Editorial studio additions remain: direct clipboard image paste, drag/drop, multiple image upload, searchable media library, standalone inline Markdown image blocks, callout/CTA/checklist/heading tools, alt text and caption, live preview, editorial-readiness checklist, estimated reading time, search snippet preview, server-side search/status filters, draft duplication, SEO/social metadata, canonical URL, scheduled publishing and revision restore.
- The strengthened regression test is in `tests/Feature/Growth/PlatformArticlesTest.php` in commit `41d44a87b144e554e1a2fc6b040d7bdc1c3ad737`. It now checks that published cover/inline image URLs are present in the public article page and that the streamed response body matches the stored image bytes; draft media still returns 404. Nine article feature test methods are present.
- Style follow-up `a5ba3ab4de5e02cc8f92a805a10f8f2aafbd63f4` addresses the three Pint findings reported by the Growth job: the article slug suffix increment, existing console-command increment spacing, and separation of the article test class trait/method. Frontend Oxfmt completed successfully on commit `57b2aa2a3a7f1dcc61a66b6ae31cb8447da67ef3`.
- Validation evidence: the Growth backend feature-test step passed on `d7aababf8fe10c8e7084f63067068a902cd5135d`; its Pint step identified the style issues later fixed in `a5ba3ab4`. The dependency security audit passed on `043e9bda8d1afe6a07ed3969d82091b8c0b240b2`, and the MySQL 8.4 migration step passed on that run. The later exact-head checks were repeatedly cancelled when concurrent billing commits advanced development. The strengthened byte-level assertions have not yet completed CI. At the time of this checkpoint, general tests were pending, MySQL validation was queued, and security audit was in progress for the latest observed development line. Do not claim a full-suite or exact-HEAD pass.
- A previous full SQLite suite had unrelated failures in mission submission consent fixtures and the AI WBS revision idempotency assertion (`draft_created` expected, `created` actual). These failures were outside article media/publishing and were not altered in this task.
- WAMP/browser testing is not available from this environment, so the exact local cause of the originally reported broken image still requires verification on the local installation. After pulling development, run `php artisan migrate`, `php artisan optimize:clear`, and `npm run build`; then inspect Network responses for the cover and inline `/growth/media/{id}/published-preview` requests. Do not create a public storage symlink as a workaround for the private-media routes.
- Continue collecting the latest Growth PHP/Pint, frontend build/TypeScript/contracts, SQLite and MySQL results. Keep all work on `development`; no merge is authorized.


## Shared subscription plan completion — 2026-12-19

- Application/test HEAD before this checkpoint update: `1992b58fa53fe7875f57976507654fcb4a958541` on `development`. `main` was verified at `0339f608ea3055254128e7008210a1311838a14d`; no main changes, merges or PR merges were made.
- Current public offer: Personal workspace and Personal Finance remain free and permanent. The published shared business plans are Start (1 business Workspace), Growth (3) and Professional (10); capacity is shared across commercial, industrial and contracting Workspace families. The 13 base modules are read from server entitlements and disclosed on the customer plan page. Enterprise remains a draft until monthly/yearly pricing, a finite Workspace limit and at least one enabled module are configured.
- The newer paid plans intentionally have no approved member/branch quotas yet. The page labels these as unconfigured rather than unlimited. Legacy Personal/Business/Growth plan copy and old member/branch limits are documented as historical, not presented as the current shared Workspace catalogue.
- Admin catalogue work adds separate quota/module and commercial settings at `/admin/growth/plans`: monthly/yearly amount, ISO currency, Stripe Price IDs, tax-inclusion disclosure, active and published flags. Only allowlisted Platform Admins can update the catalogue. Publishing a new offer requires both period prices, a finite Workspace capacity and a non-empty module set; deactivation/unpublishing stops new sales without mutating existing subscriptions.
- Billing integrity is protected at the Plan model and by migration `2026_12_18_235200_protect_plan_billing_terms.php`. Billing terms cannot be changed while a plan has active subscribers or unresolved payments (`pending`, `gateway_unknown`, `refund_pending`); the database guard covers direct SQL as well. Plan history cannot be deleted. Apply the migration with `php artisan migrate` before local acceptance.
- Customer plan page now shows configured monthly/yearly amounts, only calculates annual savings when the recorded annual amount is genuinely lower than 12 monthly payments, identifies actual module entitlements, tax display, workspace use and unset quotas, and discloses that Stripe uses the provider Price shown again in its secure Checkout. Stripe/Vandar provider amounts may differ from the local reference price; the difference must remain visible rather than being silently represented as the same amount.
- The owner-only subscription section exposes schedule-cancellation-at-period-end and resume-renewal actions using the existing backend routes/services. It makes clear cancellation is not immediate and access remains until the current paid period ends. Existing checkout, signed webhook/callback verification, renewal, direct-debit consent, refund, payment history and downgrade Workspace-retention logic remain environment-gated and server-authoritative.
- Canonical current plan names/descriptions were added for Start, Growth, Professional and Enterprise. Product documents were reconciled: `docs/product/plan-experience.md`, `docs/product/subscriptions/backend-contract.md`, and the legacy-contract notice in `docs/product/subscriptions-entitlements.md`.
- Changed application/UI/config/test files in this stream and parallel billing commits include:
  - `app/Http/Controllers/Growth/GrowthPlanCatalogController.php`, `app/Http/Controllers/Plans/ShowPlansController.php`, `app/Support/Plans/PlanPresentation.php`, `app/Models/Plan.php`, `routes/growth.php`, and migration `2026_12_18_235200_protect_plan_billing_terms.php`.
  - `resources/js/pages/admin/growth/plans/index.tsx`, `resources/js/pages/plans/index.tsx`, `package.json`.
  - `tests/Feature/Growth/GrowthPlanCatalogAdminTest.php`, `tests/Feature/Plans/PlansPageTest.php`, `tests/Frontend/Plans/plan-catalog-contract.test.mjs`, `tests/Frontend/Plans/plans-contract.test.mjs`.
  - Product docs listed above and this checkpoint.
- Coverage includes admin allowlist, finite quota/module edits, monthly/yearly prices, currency and Stripe Price IDs, tax/publication flags, blocked billing-term mutation with active subscribers or unresolved payments, direct SQL trigger rejection, safe unpublishing, incomplete Enterprise publication rejection, customer-facing module/tax/quota disclosure and owner cancellation/resume controls. The frontend contract suite includes both plan-specific contract files.
- Validation evidence and caveats:
  - On development commit `0e967a73e2824b18cb5230a17a7e052abdbbc73f`, the Growth feature run reported 74 passed and one failed because a new test incorrectly expected both the IRR minimum-price and inactive-publication errors from one request. The test was corrected in `477d54063ab89e4a29bd90159eace8b53c43b873` to assert the two validation rules independently.
  - On the subsequent Growth run for `477d540...`, all 75 Growth feature tests passed (810 assertions). The same job then failed Pint with four style findings: the extra separator in `GrowthPlanCatalogAdminTest.php` (fixed in `1992b58fa53fe7875f57976507654fcb4a958541`) and three findings in `PlatformArticleAdminController.php`, `routes/console.php`, and `PlatformArticlesTest.php` outside this subscription task.
  - Dependency security audit passed on `477d540...`. The operations MySQL suite and Growth MySQL/frontend type/build jobs were still running at last inspection. The general tests workflow was pending. New exact-HEAD workflows were triggered for `1992b58...`; do not infer their result from previous runs.
  - No local WAMP browser session or PHP/Node toolchain was available to this assistant, so local migration, visual and production-build acceptance have not been performed.
- Commercial decisions still required before live launch: approved monthly/yearly prices and currencies, member/branch quotas for new plans, tax policy and jurisdiction per provider, Stripe/Vandar merchant approval and credentials, Sandbox acceptance, trial/discount/refund policy, and explicit Production activation approval. No amount was invented and no live gateway or automatic charge flag was enabled.
- Next: collect the exact-`1992b58...` test, Growth, MySQL, TypeScript/build and security results; repair any billing-specific regression and the remaining task-relevant style findings; verify the migration and plan/cancellation screens locally after the owner pulls development. Keep all work on `development`; do not merge without explicit permission.


## Workspace access and local review cohort — 2026-12-19

- Current implementation base: `b35a7fced348b96d27a29e0c46a3fa50ea1f3d48`; latest branch HEAD before this checkpoint update: `04b8d8ba7dc844280f08bc1dc6a86ac54b7c001f`. The latter also contains a parallel PHP-formatting change for article publishing. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no change or merge was made to it.
- Workspace sidebar implementation is present in:
  - `app/Http/Middleware/HandleInertiaRequests.php`
  - `app/Services/Workspaces/SwitchCurrentWorkspace.php`
  - `app/Http/Controllers/Workspaces/SwitchCurrentWorkspaceController.php`
  - `resources/js/types/tenancy.ts`
  - `resources/js/components/app-workspace-navigation.tsx`
  - `resources/css/app-workspace-sidebar.css`
- `tenancy.availableWorkspaces` is a minimal, cross-Tenant projection. It only includes a non-archived Workspace when the authenticated user has both an active `workspace_user` membership and a matching `tenant_user` membership for the same Tenant. The payload contains only identifiers, names, type and role.
- The sidebar shows the authorized spaces in an RTL/collapsed-aware switcher. Existing `buildShortcutGroups` remains the source for route shortcuts inside the selected Workspace and uses the existing permission-derived navigation data.
- The switch endpoint validates both membership edges server-side and fails closed for missing, inactive, archived or foreign Workspaces. Cross-Tenant switching updates both session scope IDs and redirects to the dashboard so a route from the former Workspace is not reused. Existing TenantScope, SetCurrentTenant/SetCurrentWorkspace and WorkspaceAuthorization controls continue protecting direct URL access.
- Feature tests cover employee access to the assigned business Workspace, visibility of personal + assigned spaces but not unrelated spaces, and rejection when only Tenant membership exists without active Workspace membership. A frontend contract checks the sidebar switcher. The JSX whitespace-tolerant test selector was corrected after formatting changed JSX layout.
- Local review cohort: `php artisan lenya:seed-business-cohort` provisions 21 accounts: one platform admin, ten business owners spanning all ten configured commercial/industrial/contracting profiles, and ten separate employees. Each owner has one business Workspace, one active main branch and one employee. Employees also have their own personal tenant/workspace and are members only of their assigned business tenant/workspace/branch. The admin receives a personal Workspace too.
- IMPORTANT RESET SEMANTICS: `--reset` does **not** hard-delete old tenants/workspaces. The app deliberately keeps audit events append-only and uses restrictive Workspace foreign keys for audit/financial/operational history. Physical deletion would violate those invariants and fail with FK constraints. Instead, the command retires only deterministic `review.*@lenya.test` identities: sessions, password-reset tokens, passkeys and personal access tokens are invalidated where present; old email is moved to `retired-review-<id>@lenya.invalid`; a random hashed password replaces the old one; email verification and 2FA are cleared; remember tokens rotate; and their review Workspaces are archived. Immutable audit and history rows are preserved. Fresh accounts with the original review emails and new IDs are then provisioned. The command first checks that review Tenants/workspaces/branches have no non-cohort users; otherwise it aborts transactionally.
- The reset/reseed command is local/testing-only and never applies to normal users or other tenants. Its output includes the new admin user ID and a `GROWTH_PLATFORM_ADMIN_IDS=...` value with retired IDs excluded. Add that value to the local `.env` while preserving other legitimate admin IDs, then run `php artisan optimize:clear`.
- Latest code fix for the reset FK failure is commit `b35a7fced348b96d27a29e0c46a3fa50ea1f3d48`; it changes deletion into archive/retire and adds a regression test that verifies a fresh identity, preserved append-only audit events and archived historical Workspace. This exact run was cancelled by the subsequent parallel article-formatting commit. CI on the current head `04b8d8ba7dc844280f08bc1dc6a86ac54b7c001f` is currently in progress for PHP tests, MySQL operations and security audit; no final result is claimed yet.
- Previous exact-head test evidence on `a52d37cfcad70f1915b0bcdd3d650f72fdc31982`: 1350 tests, 11749 assertions, 7 errors and 2 failures. Seven errors were existing mission submission tests missing the new retention-policy consent. One unrelated AI project-accounting test expected `draft_created` but received `created`. The cohort reset test failure was our physical Workspace deletion against append-only audit FKs; fixed by the safe retirement/archive design in `b35a7f...`. The MySQL 8.4 migration step succeeded on that run, but rollback/reapply verification failed and the full MySQL suite was cancelled; investigate the migration rollback job logs on the next exact-head run.
- Changed files in this work stream:
  - `app/Http/Middleware/HandleInertiaRequests.php`
  - `app/Services/Workspaces/SwitchCurrentWorkspace.php`
  - `app/Http/Controllers/Workspaces/SwitchCurrentWorkspaceController.php`
  - `resources/js/types/tenancy.ts`
  - `resources/js/components/app-workspace-navigation.tsx`
  - `resources/css/app-workspace-sidebar.css`
  - `app/Console/Commands/CreateLocalBusinessCohort.php`
  - `tests/Feature/Workspaces/WorkspaceSwitchTest.php`
  - `tests/Feature/LocalBusinessCohortCommandTest.php`
  - `tests/Frontend/SPA/navigation-contract.test.mjs`
  - this checkpoint.
- Local WAMP database has not been accessed or changed by this assistant. The workbook attachment is an expected roster, not a live database export. Preserve the user's uncommitted local `package-lock.json`. Do not run `--reset` against production; the user should back up the local database before running it.
- Next: collect current exact-head CI results; repair only regressions introduced by this work and investigate the MySQL rollback/reapply error. Then the user can pull `development`, back up the local DB, run `php artisan migrate`, run `php artisan lenya:seed-business-cohort --reset` and enter the requested password in the hidden prompt. Update `.env` with the printed admin ID list, clear optimization cache, build assets and verify admin/owner/employee navigation and cross-account denial in the local browser. Keep `main` unchanged; no merge without explicit permission.


## Article autosave and final image-validation status — 2026-12-19

- Starting HEAD for this checkpoint update: `af3d2419475040f8bcde43210da56c8c9d183c49` on `development`. Protected `main` was verified at `0339f608ea3055254128e7008210a1311838a14d` and is unchanged. Concurrent Workspace/review work on development was preserved; this article task did not modify those files.
- Article image delivery and editorial features from the prior entries remain in the current branch:
  - New/private and legacy cover images stream through Laravel routes with their actual MIME and inline disposition; they do not depend on an `APP_URL`-generated storage URL or a public symlink.
  - Public inline and cover image endpoints validate the file and only expose media referenced by currently published content; draft assets remain private.
  - Regression tests check draft 404 behavior, public Inertia page props/body image URL, MIME/security headers, and equality of streamed response bytes to stored file bytes.
  - The article studio includes multiple-image upload, clipboard paste, drag/drop, searchable media library reuse, alt text/caption, expanded Markdown blocks, live preview, editorial readiness checklist, reading time, search snippet preview, search/status filters, draft duplication, SEO/social/canonical settings, scheduling and revision restore.
- Added safe autosave for an already-existing draft article:
  - Client waits 1.6 seconds after valid edits, then sends a cancellable PATCH request; it exposes saving/saved/error state and last-saved time.
  - It does not create revisions for each keystroke, does not auto-create a new article, and runs only while editing an existing draft.
  - Server validates the complete article payload, locks the row, rechecks that its current status is still `draft`, and returns 409 once published. This prevents a delayed autosave from silently overwriting a published article.
  - Added backend and frontend contract tests for the draft-only behavior, absence of per-keystroke revisions, and rejection after publication.
- Relevant commits: `423cb158e2f52c896a647e23633b37aa5faf71dc` (draft autosave and tests), `eaeb3aba2ebb9f9a045483e6b84c481e4e819cc7` (initial PHP style normalization), and `04b8d8ba7dc844280f08bc1dc6a86ac54b7c001f` (additional Pint formatting for the article controller and console routes). Frontend formatting commit: `294ec87aff382fcd7c1c738b19ab7270f2a8b922`.
- Validation evidence:
  - Growth backend feature tests passed on `eaeb3aba...`: 76 tests / 816 assertions, including the 10 `PlatformArticlesTest` cases at that commit, covering cover/inline bytes and draft autosave.
  - MySQL 8.4 Growth migrations and behavior verification passed on that same run.
  - Dependency security audit passed on `04b8d8ba...`.
  - Production Vite build completed successfully. TypeScript then failed only in unrelated plan/subscription files: `resources/js/pages/admin/growth/plans/index.tsx` uses `isPublished` although the form type exposes `is_published`; `resources/js/pages/plans/index.tsx` references `errors.subscription` on an untyped `FormDataErrors<{}>`. These were not modified in this article task.
  - Pint on `eaeb3aba...` reported style issues in `PlatformArticleAdminController.php`, `routes/console.php`, and an unrelated `GrowthPlanCatalogAdminTest.php`. The two relevant files were normalized in `04b8d8ba...`. The exact-head Growth runner was still stalled at checkout/in progress when this checkpoint was prepared, so a final Pint pass is not claimed. The unrelated plan-test spacing issue was intentionally left untouched.
  - A full general PHPUnit workflow was still in progress and has other unrelated workspace/billing/AI work; do not infer a full-suite result from the Growth feature pass.
- Current latest development HEAD for this checkpoint is `af3d2419475040f8bcde43210da56c8c9d183c49`; the exact-head article/Growth CI after the style cleanup has not completed yet. The last observed exact article code Growth run still showed the frontend build pass, unrelated plan TypeScript errors, successful Growth PHP test step, and successful MySQL migration/behavior step; final Pint confirmation is pending.
- No WAMP browser or local database session is available here. Local confirmation of the user's original article image and actual network response remains pending. After the user pulls `development`, run `php artisan migrate`, `php artisan optimize:clear`, and `npm run build`; verify both `/growth/media/{id}/published-preview` requests and existing `/articles/{slug}/cover` requests in the browser Network panel. Test draft autosave by editing a draft and confirm the saved state; then publish and confirm it no longer autosaves.
- Keep all work on `development`; no main changes or merge were made or authorized.


## Private full-page article preview — 2026-12-19

- Starting HEAD for this checkpoint update: `7260ee797bb258f0595987206468a5051196b7cd` on `development`. Protected `main` was verified at `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged. Concurrent tenancy-security commits after the article work were preserved.
- Added a full-page preview action for an article already saved as a draft or scheduled/published entry. The preview route is inside the existing authenticated `EnsureGrowthPlatformAdmin` admin route group and rate-limited; non-admin access is forbidden.
- The preview reuses the actual public `articles/show` page layout, metadata and article styling. It passes a private-preview flag, shows a clear private-preview banner, adds `noindex,nofollow`, and suppresses the canonical link so unpublished copies are not indexed or declared canonical.
- Both the cover and Markdown inline images are rewritten to authenticated private Growth media preview routes. The preview does not relax the public-media rule: the public image endpoint still returns 404 while the article remains a draft.
- Added regression coverage for platform-admin preview access, non-admin denial, private cover/inline image URLs in the preview payload, and continued 404 behavior on the public image endpoint. Added a frontend source contract for the preview route, button, banner and noindex behavior.
- Main article feature set remains: private/legacy streaming image delivery, multi-image upload, clipboard paste, drag/drop, searchable media library, alt/caption data, richer authoring toolbar, live Markdown preview, editorial-readiness checklist, estimated reading time, search snippet preview, server-side search/status filtering, draft duplication, SEO/social/canonical metadata, scheduling, revision history/restore and 1.6s debounced draft-only autosave guarded by a server-side row lock and status check.
- Latest article feature implementation commits: `423cb158e2f52c896a647e23633b37aa5faf71dc` (draft autosave), `04b8d8ba7dc844280f08bc1dc6a86ac54b7c001f` (PHP formatting for article code), and `fd81ad3271234ca12b448d7ea731c2d755b0a538` (private full-page preview). Frontend formatter commit: `0d274511523d14b70e1e3f06b8eef4ab0d7844bf`.
- Validation on preview commit `fd81ad3271234ca12b448d7ea731c2d755b0a538`:
  - Growth backend feature tests: **78 passed / 834 assertions**; the new preview, autosave, cover image and inline image regression tests all passed.
  - MySQL 8.4 migrations and Growth behavior verification: **passed**, including the migration/behavior verification step.
  - Production Vite build: **passed**.
  - Oxfmt frontend formatting: **passed**.
  - Growth dependency security audit: **passed** on the preview commit's CI lineage, and the latest development security audit also passed.
  - Pint's overall command remained failed only on two files outside this article change: `bootstrap/app.php` (`ordered_imports`) and `tests/Feature/Growth/GrowthPlanCatalogAdminTest.php` (`class_attributes_separation`). No article editor, article controller, image controller, article tests, or article route appeared in the remaining Pint findings.
  - TypeScript failed only on unrelated plan pages: `resources/js/pages/admin/growth/plans/index.tsx(281,46)` uses `isPublished` where the form type exposes `is_published`; `resources/js/pages/plans/index.tsx(434,72),(436,80),(474,80),(476,88)` references `errors.subscription` on `FormDataErrors<{}>`. These billing/plan files were not changed in this article task. The rest of the frontend checks were skipped by the workflow after TypeScript failed.
- The latest development HEAD for this checkpoint is `7260ee797bb258f0595987206468a5051196b7cd`; concurrent tenancy-security work after the preview commit is included. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and no merge was performed.
- Local WAMP/browser verification is not available in this environment. After pulling development, run `php artisan migrate`, `php artisan optimize:clear`, and `npm run build`; then test the original cover URL and an inline image in the browser Network panel, open the private full-page draft preview, verify non-admin denial, and confirm the draft autosave badge updates without generating a revision. Keep all work on `development`; no merge is authorized.

## Subscription catalog campaign and Flame allowance — 2026-12-19

- Starting verified development base: subscription catalog work continued on `development`; final UI formatter produced commit `61c3405cccc1ac6122784b327a0173682f6ef504`. The branch head was rechecked after formatting. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no main changes or merges were made.
- Published Iranian public pricing proposal is applied in the catalog: Personal free; Start 319,000 Toman/month and 3,300,000 Toman/year; Growth 590,000/month and 5,400,000/year; Professional 780,000/month and 7,800,000/year; Enterprise is a contact-led custom offer and stays unpublished for self-service checkout. Annual discount labels are computed from true monthly-vs-annual totals (about 14%, 24%, 17%).
- Business capacity is Start 1 Workspace, Growth 3, Professional 5. Per-Workspace seat quotas are 3, 10 and 30 members; branch quotas are 3, 5 and 5. The Growth/Professional seat limits were adopted as implementation defaults because the owner did not specify them. All three paid plans include the current 13 base modules, all configured roles, advanced reports, no subscription-level cap for transactions/docs/receipts/cheques/financial turnover, online support, and Flame without a plan-tier cap under the current policy.
- Public marketing route `GET /pricing` is available before login; public header and landing hero link to it. The public page shows five levels, monthly/yearly switch, full one-time annual payable amount, equivalent monthly amount, real annual saving, per-Workspace economic value, benefits and plan CTAs. The signed-in private subscription page also shows the same plan comparison language and updated annual savings logic.
- Personal Flame offer is implemented as 30 initial requests per user account with no recurring reset (the reset period was not specified). Added `ai_usage_counters`, the transactional quota service and ChatGateway enforcement. Idempotent retries are not counted twice; active non-Personal subscriptions are exempt from the Personal cap. This counter starts from rollout and does not backfill previous AI requests.
- Storage capacity remains intentionally absent from public claims. Internal 10/25/50 GB values are only proposals; server-side storage measurement and enforcement have not been implemented. Do not display or advertise these numbers until the feature is delivered and tested. Flame's broader service concurrency/security safeguards continue to apply even though paid plans have no subscription-level usage cap.
- Enterprise card presents custom capacities and suitability for organizations/accounting groups; the public CTA routes to authentication and the signed-in plan CTA is contact-led. No dedicated public Enterprise lead/contact form was found in the current routes; that sales-request workflow remains a follow-up.
- Payment provider Production activation remains gated; these catalog prices do not enable Vandar/Stripe live checkout. Merchant credentials, payment provider configuration, tax handling, refunds and jurisdiction still require separate approval.
- Files changed include the catalog finalization migration, `PlanPresentation`, public/private plan controllers and pages, `routes/web.php`, landing header/hero, plan admin UI, AI gateway/quota service/migration, plan and AI feature/contract tests, and product/backend-contract documents.
- Validation at checkpoint time: frontend Oxfmt workflow completed successfully and committed its style fix as `61c3405...`; Dependency vulnerability audit completed successfully on `61c3405...`. The full SQLite tests workflow remained in progress on `a0998a5...`; MySQL 8.4 migration verification remained in progress on `61c3405...`. No final green status is claimed for the full backend suite, full MySQL suite, or production build until those jobs complete. No local WAMP/browser run is available from this environment.
- Next: fetch the exact branch head and workflow runs; complete/preserve results for SQLite tests and MySQL migrations; fix only regressions introduced by this work; verify public route, all five plan prices/quotas, annual discount math, personal Flame 30-request enforcement, paid-plan exemption and idempotent retry; then update this checkpoint with final results. Keep changes on `development` only and do not merge.


## Workspace navigation, tenant isolation and review cohort — 2026-12-19

- Verified branch at checkpoint start: `development` HEAD `90f140603801fdc346d7ad0241797fb8f7183387`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No main changes or merges were performed.
- Cross-Tenant Workspace discovery is implemented in `app/Http/Middleware/HandleInertiaRequests.php` as `tenancy.availableWorkspaces`. It includes only non-archived Workspaces with both an active `workspace_user` row and an active `tenant_user` row for the authenticated user and the same Tenant. The payload is intentionally minimal (ids, display names, type, role).
- The RTL/collapsed-aware sidebar Workspace switcher is implemented in `resources/js/components/app-workspace-navigation.tsx` and `resources/css/app-workspace-sidebar.css`. It shows each accessible space, marks the active one, and posts to the guarded switch route. Switching is validated in `app/Services/Workspaces/SwitchCurrentWorkspace.php` against both active membership rows and an unarchived Workspace. Cross-Tenant switches update the tenant and workspace session values and return the user to the dashboard instead of reusing a stale URL.
- Existing direct-route security remains authoritative through `SetCurrentTenant`, `SetCurrentWorkspace`, tenant scoping, `WorkspaceAuthorization`, and branch membership checks. Branch-assigned users see only routes permitted by their membership and default active branch; unrelated users cannot discover or switch into a Workspace by guessing its ID.
- Sidebar route groups now include:
  - Core: dashboard, AI assistant, business Workspace creation (entitlement-controlled), current plans, public pricing comparison, announcements, missions/rewards.
  - Account: profile, security, appearance.
  - Workspace modules: personal finance, operations, store/catalog, manufacturing, projects, advanced financial/payroll/loyalty pages, restaurant, gaming and hospitality, plus Workspace/organization/branch/member/report management.
  - Integrations: API tokens, webhooks, data exchange and SMS. This group is gated by a server-derived `canUseWorkspaceWideOperations` capability; it is not shown to branch-only users.
  - Platform-admin links remain conditional on the authenticated account being in the existing Growth admin allowlist.
- Security hardening: `app/Services/Integrations/ApiTokenService.php` now enforces `WorkspaceWideAccess` in addition to the existing membership/permission checks. A branch-assigned employee cannot open the API token console through a direct URL even if ordinary operations-read access is granted. Integration routes retain their own server-side workspace-wide guard.
- Regression tests added/updated:
  - `tests/Feature/Workspaces/WorkspaceSwitchTest.php`: cross-Tenant authorized employee switching, only authorized Workspaces discoverable, and rejection where tenant membership exists without active Workspace membership.
  - `tests/Feature/Security/WorkspacePermissionEnforcementTest.php`: branch-assigned members do not receive workspace-wide integration capability.
  - `tests/Feature/Integrations/PublicApiTokenAccessTest.php`: owner can open the API token console; branch-only employee is forbidden.
  - `tests/Frontend/SPA/navigation-contract.test.mjs`: sidebar account, pricing, AI and integration links are present and grouped/gated.
- Review account provisioning: `app/Console/Commands/CreateLocalBusinessCohort.php` runs as `php artisan lenya:seed-business-cohort`. It creates 21 deterministic local review accounts: one platform admin, ten business owners covering all configured commercial/industrial/contracting profiles, and ten separate employees. Every business owner gets one business Workspace and one active main branch. Every employee has a separate personal Workspace and membership only in their assigned business Tenant/Workspace/branch. The admin receives a personal Workspace; platform-admin authorization still requires adding the command's printed ID to `GROWTH_PLATFORM_ADMIN_IDS` in local `.env`.
- All cohort passwords are set through the hidden Artisan prompt to `123456789`. The external workbook at `/mnt/data/lenya-review-accounts.xlsx` contains 21 login rows (emails, requested password, role, profile, Workspace/branch pairing) plus a setup guide. It is an expected roster, not a live database export.
- Safe reset semantics are intentionally non-destructive to business history. With `--reset`, only known legacy `review.*@lenya.test` accounts are targeted; the command checks that their Tenants/Workspaces/branches have no non-cohort users, archives old Workspaces, marks old branch/Workspace/Tenant membership rows inactive, invalidates sessions/reset tokens/passkeys/personal access tokens, sets `disabled_at`, replaces passwords and old emails, clears 2FA and rotates remember tokens. It preserves immutable audit/financial/operational records and provisions fresh identities using the original review email addresses. If an external membership is found, the transaction aborts rather than modifying the external user or data.
- Relevant implementation commits preserved on `development` include:
  - `2dfe2a2fad093ad4d4e15a0a9e2cef085e718717` and `dabbde3120fef0a834c950836d9e87c4ac43001e` — membership-filtered Workspace list and cross-Tenant switching.
  - `b35a7fced348b96d27a29e0c46a3fa50ea1f3d48` — archive/retire reset preserving immutable Workspace history.
  - `7111d264ddfd4a36fbafd119f8053010ced104c5` — idempotent seeder reactivates inactive Tenant membership.
  - `fe2997deed19c2338ded74276a48a125791f3ad8` — Data Exchange/SMS navigation and scoped capability.
  - `3565dc182473de8333e3294bba73eb69e0e9ee38` — AI/API/Webhook shortcuts, API token server guard and branch-member regression test.
  - `248fc93622b06759b3c2f749afa6db5d87886772` — account settings group.
  - `f8138228c55f9dba643dad63ba73b257d9fed5ed` — public pricing comparison shortcut.
- Changed files in this stream: `app/Http/Middleware/HandleInertiaRequests.php`, `app/Services/Workspaces/SwitchCurrentWorkspace.php`, `app/Http/Controllers/Workspaces/SwitchCurrentWorkspaceController.php`, `app/Services/Integrations/ApiTokenService.php`, `resources/js/types/tenancy.ts`, `resources/js/components/app-workspace-navigation.tsx`, `resources/js/components/app-top-navigation.tsx`, `resources/css/app-workspace-sidebar.css`, `app/Console/Commands/CreateLocalBusinessCohort.php`, `tests/Feature/Workspaces/WorkspaceSwitchTest.php`, `tests/Feature/Security/WorkspacePermissionEnforcementTest.php`, `tests/Feature/Integrations/PublicApiTokenAccessTest.php`, `tests/Feature/LocalBusinessCohortCommandTest.php`, `tests/Frontend/SPA/navigation-contract.test.mjs`, and this checkpoint.
- CI evidence on formatted commit `61c3405cccc1ac6122784b327a0173682f6ef504`:
  - Oxfmt formatter job succeeded (run `50422582661`, formatter later pushed only a formatting commit).
  - Composer and npm dependency vulnerability audits both succeeded (run `50422658844`).
  - MySQL 8.4 setup and application installation succeeded; migrations completed successfully. The complete MySQL Laravel suite was still running when last inspected; migration rollback/reapply verification was pending.
  - The full SQLite PHPUnit quality job was still executing on parent `a0998a5a9894fcdae46660a518481e1208a53b50`; the exact formatted-head tests workflow `50422653215` was queued/pending. Therefore no full PHP test pass is claimed yet.
  - The browser QA workflow has not completed against this exact workspace navigation change. No local WAMP browser or DB is available from this environment.
- User's local WAMP database was not changed. Before applying the review reset locally, take a DB backup and use a local/testing database only. After pulling development: run `php artisan migrate`; then `php artisan lenya:seed-business-cohort --reset` and type `123456789` in the hidden prompt; copy the printed `GROWTH_PLATFORM_ADMIN_IDS=...` value into local `.env` while preserving other active IDs; run `php artisan optimize:clear` and `npm run build`. Preserve the user's uncommitted local `package-lock.json`.
- Next: collect the pending SQLite PHPUnit, MySQL full-suite + migration rollback/reapply, and browser/accessibility results on the current head; fix only regressions introduced by this work. Then verify in WAMP with owner/admin/employee accounts and attempt direct access across unrelated Workspace IDs. Keep all work on `development`; keep `main` unchanged; no merge without explicit permission.

### Follow-up: align plan admin tests with the final catalog — 2026-12-19

- Current implementation HEAD before this checkpoint update: `9af7d45761c9561ca0a68b88ebd6a546f2ffb016` on `development`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- SQLite full suite on earlier `61c3405...` exposed a separate undefined-variable bug in `HandleInertiaRequests`; fixed closure capture of `$activeTenantId` in `38de3cd...`. This restores the intended already-scoped tenant ID in workspace summaries and does not widen access.
- Growth feature run on `38de3cd...` exposed six stale expectations that the Start plan had no initial price. Updated Growth catalog tests to assert the newly published Start default (3,190,000 IRR monthly / 33,000,000 IRR yearly), preserve those prices when a subscriber exists, and keep Enterprise draft-price expectations null. The first corrected run on `5299a9c...` reduced this to two incorrect Enterprise assertions; corrected those in `9af7d457...`.
- Validation: dependency security audit passed on `38de3cd...`; Growth backend tests on `5299a9c...` reached 76 passed / 2 failed, and the two remaining assertions are corrected on `9af7d457...`. Fresh full tests, Growth validation and MySQL runs for `9af7d457...` were triggered and are pending/in progress; no full-suite pass is claimed yet. Frontend formatter success remains confirmed from the preceding formatted commit `61c3405...`.
- Next: verify current workflow runs on `9af7d457...`, review the fresh Growth backend and full SQLite logs, confirm frontend Build/TypeScript and MySQL 8.4 migration/test/rollback steps; fix regressions before declaring done. Storage usage enforcement and a dedicated public Enterprise sales-lead flow remain follow-ups; don't advertise storage quota values until backend accounting/enforcement exists. Keep all work on `development`, and do not merge.


## Workspace/sidebar handoff — final CI cycle 2026-12-19

- Latest inspected `development` HEAD: `0902efbdc4d1faa6dc6fc0dcddb6db5f9caaecfa`; tree: `e722858b9b386c55a5f7f780a4be39a1908b5617`. Protected `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. No merge or PR merge has occurred.
- The sidebar/workspace isolation work remains verified on this HEAD:
  - Accessible Workspace inventory is limited to non-archived spaces with active Tenant and Workspace memberships for the same user and Tenant.
  - Server switching applies the same dual-membership checks and updates Tenant + Workspace session scope together.
  - Existing direct-route scoping, workspace authorization and branch membership checks remain enforced.
  - Sidebar has grouped core, account and workspace module routes; AI assistant, plan comparison, account profile/security/appearance, personal/business finance, sales/store, manufacturing, projects, payroll, restaurant, gaming, hospitality, reports, branch/member management, and conditionally exposed admin pages.
  - API tokens, webhooks, data exchange and SMS are in the separate workspace-wide integration group. `WorkspaceWideAccess` is enforced on the server and `ApiTokenService` blocks branch-only employees from direct API-token console access.
- The local review command provisions 21 accounts: one platform admin, ten business owners covering all configured business profiles, and ten separate branch employees. Each business owner has one business Workspace and one main branch. Each employee also has a personal Workspace and active membership only in their assigned business Tenant/Workspace/branch. All requested test passwords are `123456789`.
- `--reset` deliberately retires/archive old local review identities and spaces rather than physically deleting immutable workspace history. It invalidates auth artefacts, disables old accounts, retires their emails, deactivates memberships and preserves append-only audit/financial/operational records. It aborts transactionally if it detects an unexpected non-cohort tenant/workspace/branch member.
- Additional cross-workflow CI cleanups preserved on development:
  - `38de3cd9c6cb6f78879495c8a2a3a53b0cecea4a` fixes the missing `$activeTenantId` closure capture that caused 61 SQLite feature failures.
  - `c4f8fa7ed8fe2b0c6338d4adbfbe3752f1c4b77f` adds the missing Inertia assertion alias to the cohort feature test.
  - `000fd46567a3b7593775fd469629608f38ed4186` / `e7844d4f8c575d2e783432dd47414020266774a5` tidy Growth plan-test exception imports.
  - `593e24ce554c4c3b27708c87eed0fd1aebe8ca6a` removes the unused `Tag` import that failed Growth frontend lint.
  - `e5787089208f769120d263bcb24963d1db022455`, `ed84a899261b63e40d3f77763db6a17bdd995dc1`, and `c252e62b5ef3f1554598c3c45497bbf96421c1db` update mission retention-consent test data, preserve valid plan copy, and correct WBS draft status expectations, respectively.
  - Latest concurrent `development` commit `572b6e503a80dc8adb6ae156a8a60327c878906b` adds default plan-marketing copy; it does not touch workspace/sidebar/cohort files.
- CI on the current exact HEAD `0902efbdc4d1faa6dc6fc0dcddb6db5f9caaecfa`:
  - Runs `tests` (`50424552790`) and `operations-mysql` (`50424552734`) are queued/pending.
  - Security audit `50424553158` is queued.
  - Frontend format previously succeeded on `593e24ce...` (`50424153033`); Growth backend tests and Pint succeeded on that parent, while its production build succeeded and TypeScript/frontend checks were still running.
  - MySQL 8.4 migrations succeeded on parent `e7844d4...`; its complete Laravel suite had started but the job was superseded/canceled by subsequent branch updates. Do not claim a full MySQL suite pass.
  - The earlier full SQLite suite on `5299a9c...` completed with 1362 tests, 11936 assertions, 8 errors and 4 failures. The 61 missing-`$activeTenantId` failures were removed by the closure-capture fix; the cohort error was fixed by the Inertia alias; mission consent, plan-copy and WBS expectation issues were later addressed by the above parallel commits. A new complete SQLite run on latest HEAD is pending, so do not mark it green until its exact-commit job completes.
- External workbook `/mnt/data/lenya-review-accounts.xlsx` remains present and contains the 21 expected account logins/passwords, roles, profile/workspace/branch mapping and Persian setup guide. It is not a live export from the WAMP database.
- No local WAMP database was accessed or changed. Back up the local/testing database before running `php artisan migrate` and `php artisan lenya:seed-business-cohort --reset`; use the hidden prompt to enter `123456789`, copy the printed `GROWTH_PLATFORM_ADMIN_IDS=...` line into local `.env` while preserving other active IDs, then run `php artisan optimize:clear` and `npm run build`. Preserve the user's uncommitted local `package-lock.json`.
- Next: collect the exact-HEAD SQLite test, MySQL full-suite + migration rollback/reapply, browser QA and security results. Fix only workspace/cohort regressions with direct evidence. Then verify in WAMP with owner/admin/employee accounts and attempt direct access across unrelated Workspace IDs. Keep all work on `development`; leave `main` unchanged; no merge without explicit permission.


## Follow-up — article publishing, pricing copy and release validation — 2026-12-19

- Latest branch HEAD before this checkpoint entry: `09b56bbb1aed6e50544f8d7e56ae76fed7a52971` on `development`. This is a documentation-only checkpoint commit after code HEAD `0902efbdc4d1faa6dc6fc0dcddb6db5f9caaecfa`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge has occurred.
- Article publishing/image path: existing Growth validation run `50424153159` on parent `593e24ce554c4c3b27708c87eed0fd1aebe8ca6a` completed successfully for production Vite build, TypeScript, frontend checks, Growth backend tests, Pint, dependency audits, and MySQL 8.4 Growth migrations/triggers. The unused `Tag` import that had failed frontend lint was removed in `593e24ce...`.
- Follow-up fixes added after that validated parent:
  - `e5787089208f769120d263bcb24963d1db022455`: mission-submission test fixtures now explicitly consent to retention; a regression test still verifies that evidence text without consent is rejected. The service's consent requirement was not weakened.
  - `ed84a899261b63e40d3f77763db6a17bdd995dc1`: valid admin-authored plan copy is preserved; canonical Persian catalogue values are fallbacks for empty/corrupted copy only.
  - `c252e62b5ef3f1554598c3c45497bbf96421c1db`: WBS revision creation is reported as `draft_created` in the AI action result; the revision remains a draft and still requires explicit approval.
  - `572b6e503a80dc8adb6ae156a8a60327c878906b`: marketing copy for built-in subscription plans is refreshed.
  - `0902efbdc4d1faa6dc6fc0dcddb6db5f9caaecfa`: public pricing page tests cover plan prices/capacities and preserve administrator-customized copy.
- New migration `2026_12_19_000300_refresh_default_plan_marketing_copy.php` updates only fields that still exactly match known legacy built-in copy. It does not change prices, entitlements, subscriptions, or valid admin overrides. Its `down()` is intentionally a no-op so a rollback cannot overwrite administrator edits made after migration.
- Exact-code-head CI evidence for `0902efbdc4d1faa6dc6fc0dcddb6db5f9caaecfa`:
  - Security audit `50424553158`: passed (Composer and npm dependency audits).
  - MySQL 8.4 run `50424552734`: all migrations succeeded; the complete Laravel suite was still running when inspected. No full MySQL suite pass is claimed yet.
  - Full tests run `50424552790`: pending; no exact-head full SQLite result yet.
  - The earlier full SQLite run on parent `e7844d4...` had 7 mission-consent errors and 2 unrelated expectation failures (valid plan copy and WBS draft status). The above commits address those causes, but require a new full-suite result before declaring the suite green.
- Browser/AI approval workflow `50424384895` on `c252e62...` completed successfully. It is not a substitute for WAMP browser QA of the public article editor/pricing page.
- No local WAMP filesystem, database, or browser was accessed or changed. Before pulling on the user's PC, preserve the pre-existing uncommitted `package-lock.json` (and inspect any other dirty files); never use `git reset --hard`. Back up the local/testing database before applying migrations or running the review-cohort reset command. Do not run that reset against real or production data.
- Next: collect the final MySQL full-suite result and exact-head SQLite result; then perform the user's WAMP smoke test (article cover + inline image after publishing, public pricing/copy, workspace owner/admin/employee visibility and cross-workspace authorization). Keep all development on `development`, keep `main` unchanged, and do not merge without explicit permission.

## Local WAMP migration failure and cohort reset diagnostics — 2026-12-19

- Base `development` HEAD: `e5fd1794335ec8c0b51f9394f0187583745169f6`. Implementation commit: `4e5d993b0a6ec0fea40221dce71e5efa38b697ac`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge or PR merge was performed.
- User-reported local migration result: migrations `2026_12_18_235200`, `235300`, `235400`, `2026_12_19_000100` and `000200` completed. `000300_refresh_default_plan_marketing_copy` failed when changing the personal plan tagline because the existing `plans_protect_active_update` database trigger rejects semantic-field changes for plans with active subscribers. This is expected contract protection; the trigger must not be weakened or bypassed.
- Corrected the marketing migration to skip plans with currently active subscribers. `PlanPresentation` now maps only exact known built-in legacy tagline/description values to canonical display copy, so public/customer-facing pages can show the refreshed copy without updating a locked plan row. Any valid administrator-authored copy remains untouched. Inactive plans continue to receive the migration update.
- Added regression coverage:
  - `tests/Feature/Plans/PlanMarketingCopyMigrationTest.php` verifies an active personal plan is left unchanged while an inactive Start plan is refreshed.
  - `tests/Feature/Plans/PublicPlansPageTest.php` verifies canonical copy is rendered for an active plan whose stored fields remain legacy values.
- User-reported cohort reset result: `lenya:seed-business-cohort --reset` aborted and rolled back after detecting an unmanaged membership connected to a review-owned tenant/account. No account/workspace reset changes were committed by that transaction. The safety check remains strict; it will not archive workspaces or retire identities while another user is still a member.
- Improved the reset guard to report up to 20 bounded, read-only conflict details (membership table, Tenant/Workspace/Branch IDs and member email) before aborting. The regression test now verifies that the external member is identified in the output. This is diagnostic only; it does not remove any membership or disclose credentials.
- Validation at checkpoint time: GitHub Actions for implementation commit `4e5d993b0a6ec0fea40221dce71e5efa38b697ac` were queued/in progress: tests run `50425437516`, MySQL operations run `50425437459`, security audit `50425437551`. No passing result is claimed until these exact-commit runs finish. Local PHPUnit/Pint/TypeScript/build/browser tests were not run by the assistant.
- Local next step after pulling this commit: run `git pull --ff-only origin development`, then `php artisan migrate` again; the failed `000300` migration will be retried while the five successful migrations remain recorded. After migration succeeds, run `php artisan lenya:seed-business-cohort --reset` once more. It will now name any conflicting memberships; inspect the listed email and IDs before deciding whether that relationship is a stale test membership. Do not remove any membership or archive any workspace until its owner/access implications are confirmed.
- The assistant did not access the user's WAMP filesystem or database. The user's own command applied the five listed migrations; the sixth migration did not complete. Preserve all unrelated local records and `package-lock.json`. Keep all implementation on `development`, leave `main` unchanged, and do not merge without explicit permission.


## Pricing campaign and public plan comparison — 2026-12-19

- Starting development HEAD: `c47b579c0ee7bcc75da4ef0489ca32157b5f6d26`. Protected `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). All edits in this task were written only to `development`; no branch or PR was merged.
- Implemented and committed:
  - `7067ccaf9c9118f24fadc2dd7d47af280e5ea76a` — public pricing page campaign and value messaging.
  - `769f9d497a3bcf3ea8e11374de75d98f02726796` — frontend contract assertions for the new annual-savings, upgrade economics, comparison and FAQ sections.
  - `8f48187bdd3a98e4f05e454fc60886723b2e14bd` — product plan experience / pricing campaign documentation.
  - `5f6d1dadf46474061ed32bf4e0dc27c63f579c25` — subscription backend pricing presentation contract.
- Public page changes: clearer business-first hero; annual savings badge on the billing toggle and exact annual savings amount on the relevant plan cards in both toggle states; per-workspace unit-price comparison against the previous commercial tier as well as Start; incremental price vs previous tier for the extra workspaces; responsive feature/capacity comparison table; pre-purchase FAQ; Enterprise copy aligned to the account-first inquiry path.
- Campaign mathematics based on configured real prices:
  - Start: 319,000 monthly; 3,300,000 upfront yearly; 528,000 saved vs twelve monthly payments = 13.8% (displayed 14%).
  - Growth: 590,000 monthly; 5,400,000 upfront yearly; 1,680,000 saved = 23.7% (displayed 24%).
  - Professional: 780,000 monthly; 7,800,000 upfront yearly; 1,560,000 saved = 16.7% (displayed 17%).
  - Average cost per Workspace/month at full capacity: Start 319,000; Growth about 196,667 (about 38% lower vs Start); Professional 156,000 (about 21% lower vs Growth and 51% lower vs Start). These figures are explicitly described as unit economics at full capacity, not extra checkout discounts.
  - Upgrade comparison: Growth provides 2 more Workspaces than Start for 271,000 more monthly, or 175,000 more as an annual-billing monthly equivalent. Professional provides 2 more than Growth for 190,000 more monthly, or 200,000 more as an annual-billing monthly equivalent.
- No fake reference prices, false urgency, fabricated testimonials or unsupported popularity claims were added. Growth is identified as the balanced choice, not as a statistically proven best seller.
- Business plans continue to share all 13 base modules, roles, advanced reporting, online support, plan-uncapped documents/receipts/cheques/transactions and (for now) plan-uncapped Flame usage; Personal remains free with 30 initial non-recurring Flame requests. Existing DB price, entitlement and quota configuration remains unchanged by this campaign work.
- Storage limits are deliberately not advertised: 10/25/50 GB remain internal proposed values until per-Tenant storage measurement and server enforcement exist. Enterprise remains a custom/contact-led offer without public checkout; there is not yet a dedicated public sales inquiry form, so the current CTA asks the visitor to create an account and use online support.
- Source validation performed by refetching the exact committed public page and contract test and checking required copy/sections/absence of un-enforced storage figures. These were source-level checks only. The workflow run associated with the first UI commit showed cancelled test/security jobs and an in-progress frontend formatter at inspection; no test, build, format or browser pass is claimed for the final development HEAD. Local WAMP/Node/PHP execution was not available.
- Next: collect CI for the final code tree; resolve any formatter/type/test failures; run local/WAMP browser verification of `/pricing` in month/year modes and responsive comparison table; then separately implement measured per-Tenant storage enforcement and a real Enterprise inquiry route before publishing storage quotas or a direct sales-contact claim. Preserve local uncommitted changes. Continue on `development` only; keep `main` unchanged and do not merge without explicit permission.

## Reset of legacy branch review account — corrected implementation — 2026-12-19

- Starting branch HEAD for this correction: `9ea365f660788a12c88aed9d8cb03bed92667a8d`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- The user's local reset diagnostics identified the omitted deterministic legacy identity `review.branch@lenya.test`, present in Tenant 9 / Workspace 34 / Branch 18. The failed reset transaction did not change database records.
- Added this exact `.test` review identity to the `resetExistingReviewCohort()` allowlist, alongside the pre-existing review business/member/employee/admin identities. It will be retired using the same non-destructive semantics: auth artefacts revoked, identity disabled/renamed, memberships marked inactive, workspace and related history preserved.
- Added a feature-test scenario that creates this old branch reviewer as a tenant/workspace/main-branch member and verifies reset retires the identity and deactivates its three membership links while preserving workspace records.
- Implementation commit `9313348c0822f7da9ae13b8bfda586a6c903a137` was an intermediate attempt with the allowlist line placed in the admin upsert argument list; the mistake was caught by reviewing the committed Git diff before relying on any test result. It is superseded by `9ea365f660788a12c88aed9d8cb03bed92667a8d`, where the branch email is verified in the reset allowlist and the admin upsert remains unchanged. Do not use the intermediate commit as a testable release point.
- Current exact code commit: `9ea365f660788a12c88aed9d8cb03bed92667a8d`. Current test/security/MySQL workflows at inspection: tests `50426114452` pending; security audit `50426114530` pending; operations-MySQL `50426114439` queued. No test result is claimed yet.
- Next: collect CI for the exact corrected commit, then have the user pull `origin/development` and retry `php artisan lenya:seed-business-cohort --reset`. Because the local error named only this deterministic legacy review identity, it should now pass unless another unrelated membership exists; in that case, the fail-closed diagnostics must be reviewed rather than bypassed.
- The assistant did not modify the user's local database. No accounts or workspaces were manually deleted, no membership links were manually removed, and no existing business records were altered. Keep all work on `development`; leave `main` untouched; do not merge.

## Legacy review identity memberships in unrelated tenants — 2026-12-19

- Starting `development` code HEAD: `390b5f961cbe0c193d969fc2143fad8ed2f203e6`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- User's latest local reset output confirmed `review.branch@lenya.test` also had a tenant membership in Tenant 10, which is not owned/created by a known review account. The reset still correctly rolled back without changing any account or workspace.
- Updated `resetExistingReviewCohort()`:
  - Exact allowlisted legacy review accounts have their own Tenant/Workspace/Branch membership links deactivated globally, including a stale tenant membership in an unrelated tenant. The identities are then disabled/renamed as before. This affects only the deterministic old `review.*@lenya.test` user IDs; it does not archive or mutate another Tenant or its Workspace rows.
  - Only Tenants created by or personally owned by those review users are archived.
  - Existing fail-closed checks still prevent archiving a review-owned Tenant/Workspace if a different, non-cohort user has an **active** Tenant/Workspace/Branch membership there. Inactive historical membership rows no longer block an archive, because they do not grant active access and remain preserved.
- Added regression test `test_reset_deactivates_known_review_identity_in_an_unrelated_tenant_without_archiving_that_tenant`: a legacy branch review identity is attached to a separate non-cohort owner's personal Tenant; reset retires the review identity, makes only its Tenant membership inactive, leaves the external owner membership active, and leaves the external Workspace unarchived.
- Existing regression `test_reset_refuses_to_archive_a_review_tenant_that_has_an_unmanaged_member` continues to verify an unrelated active member in a managed review Tenant forces a complete rollback.
- Changed files: `app/Console/Commands/CreateLocalBusinessCohort.php`, `tests/Feature/LocalBusinessCohortCommandTest.php`. Implementation commit: `390b5f961cbe0c193d969fc2143fad8ed2f203e6`.
- Exact commit workflows at initial inspection: tests `50426607581`, MySQL operations `50426607542`, security audit `50426607649` were pending. No passing CI result is claimed yet; the user must pull the next commit before the local retry.
- Next: collect exact-commit CI results, then the user fast-forwards `development` and retries `php artisan lenya:seed-business-cohort --reset`. Expected behavior is that Tenant 10 remains intact while only the legacy review account's membership is retired. If another active non-cohort member is found inside one of the ten review-owned workspaces, the command still aborts and preserves everything.
- The assistant did not access or modify the user's WAMP database. Keep work on `development`; leave `main` untouched; no merge.

## Shared server upload storage quota — 2026-12-18

- Implementation commit: `af124380c4b0f1f1862ef6124c0ce57e9bd73683` on `development`; latest branch HEAD after the repository frontend formatter: `dde0fa7812fa49c6d95d8efb24777dda85ec941a`.
- Added a configurable shared server-wide quota with a default of 200 MiB (`209715200` bytes). Persisted private Project documents and Growth media share the same capacity; this is not a per-file or per-Tenant quota.
- Added a singleton lock row and `ServerUploadQuota`. Project uploads, Growth uploads, Growth media deletion and scheduled media pruning acquire the same row lock inside a database transaction. Usage is summed from persisted `size_bytes` metadata while the lock is held, serializing concurrent mutations.
- The existing per-file caps remain: Project documents 20 MiB and Growth media 10 MiB. Existing MIME/type restrictions and private local-disk behavior remain in place. The Growth media library now displays used, available and total server storage.
- Added `ServerUploadQuotaTest` to verify combined Project+Growth accounting and rejection beyond remaining capacity; added a Growth endpoint test confirming rejection occurs before file or audit-record persistence.
- Code files: `app/Services/Storage/ServerUploadQuota.php`, `config/upload.php`, `database/migrations/2026_12_18_235500_create_server_upload_quota_locks_table.php`, ProjectAccountingService, GrowthMediaController, PruneGrowthMediaAssets, `ServerUploadQuotaTest`, GrowthMediaLibraryTest and `resources/js/pages/admin/growth/media/index.tsx`.
- Exact-head CI for code commit `af12438...`: Growth backend tests and Growth dependency security audit passed. Main SQLite PHPUnit suite was still running. Growth TypeScript and MySQL Growth migrations/tests were still running. The initial operations-MySQL and dependency-audit workflows were cancelled when the frontend formatter produced `dde0fa7...`; the formatter workflow succeeded. These outcomes do not constitute a complete green run for the current HEAD.
- Next: trigger/collect exact-head CI on `dde0fa7...`, fix any real failure and rerun. Then continue the remaining Flame dashboard/domain-read gaps. No local PHP/PHPUnit run is claimed.
- Branch safety: development only; `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not changed. No merge or PR operation was performed.

## Flame Store / Operations dashboard summary and cross-DB regression fixes — 2026-12-19

- Base HEAD: `9fe8f254b339d6a789566b30ac83b5c76bb3db04` on `development`; `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not changed.
- Added `store.dashboard.summary.read` (`store.view`) and `operations.dashboard.summary.read` (`operations.view`) to `ActionsToolProvider`. Both share a read-only helper that delegates to the existing `SharedOperationsService::pageData('inventory')` and `pageData('purchasing')` paths used by the UI dashboard.
- The output contains bounded KPI counts, permission capability booleans and allowlisted recent sales, purchases and stock-movement summaries. Order rows omit amounts, customers/suppliers, payment information, actor identity and database/ledger IDs. Stock movement output omits internal selectors. The product-catalog count is Workspace-wide as in the existing dashboard; warehouse, stock, order and movement counts remain within the user's assigned branch scope.
- Added regression coverage for owner-level Store and Operations summaries, privacy allowlisting, branch-only order/warehouse visibility and the Workspace-wide product catalog count. PromptComposer guidance explicitly tells Flame how to interpret the tool and what must not be inferred.
- Fixed two cross-DB/test-quality defects found by the previous exact-head run: `LocalBusinessCohortCommandTest` restores its fixture Tenant context and uses Pint-sorted imports; `RewardRedemptionServiceTest` now verifies JSON snapshot values without relying on database JSON-object key ordering.
- Exact-head baseline validation at `9fe8f254...`: full SQLite PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply passed. Assistant4 browser, live Qwen3.5 Persian tool calls, Piper/Faster-Whisper round trip and dependency security audit passed. MySQL 8.4 migrations and rollback/reapply passed; full MySQL Laravel suite had 1,367 passes, 1 skip and one failure in `RewardRedemptionServiceTest` caused only by JSON object key order. Static quality reported only import ordering and an extra blank line in `LocalBusinessCohortCommandTest`. Both defects are corrected in this commit.
- New Store/Operations dashboard tools and their regression test are new on this commit; they still require exact-head SQLite/MySQL 8.4, static/OpenAPI/frontend and browser/API CI before being considered verified. No local PHP/PHPUnit run is claimed.
- Changed code: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/WorkspaceOperationalReadToolsTest.php`, `tests/Feature/LocalBusinessCohortCommandTest.php`, `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`.
- Next: run and review all exact-head workflows; fix concrete failures and rerun. Continue auditing remaining vertical and financial dashboards with their existing profile, permission and branch boundaries. Keep financial writes, settlement, cash/payment and irreversible actions behind explicit approvals.
- Branch safety: development only; keep `main` untouched. No merge or PR operation was performed.

## Store / Operations dashboard PHP string syntax correction — 2026-12-19

- Follow-up to `25caf696ca532697edcc1512dfffdd8340e4ef07`: the exact-head document-intelligence workflow caught an unescaped English apostrophe in two PHP single-quoted strings. `ActionsToolProvider.php` and `PromptComposer.php` now use apostrophe-free wording while preserving the branch-scope guidance.
- The exact-head knowledge lifecycle worker tests passed, and the isolated worker image/network-disabled smoke test passed; the Laravel chat-citation integration failed because PromptComposer could not parse. This correction addresses that identified parse error. Re-run all exact-head tests and browser/API validation before marking green.
- The dashboard tools remain read-only and preserve the existing SharedOperationsService branch/Workspace boundaries; no financial amount or customer/party data is exposed.
- Next: validate PHP syntax and full CI after the correction, then continue remaining dashboard/domain capability gaps.
- `main` remains unchanged; only `development` is updated. No merge or PR operation was performed.

## Frontend CI contract and local-test readiness — 2026-12-19

- Starting HEAD: `ce4b241416b58bb110e7b0b8ac2d6d03b2b85158`; main observed at `0339f608ea3055254128e7008210a1311838a14d` and remains outside this work.
- CI baseline on `ce4b241416b58bb110e7b0b8ac2d6d03b2b85158`: security audit, AI document intelligence, AI browser validation, and MySQL operations passed. Frontend contract suite reported 461/478 passing (17 failures), so the production bundle step was skipped.
- Corrected stale frontend contracts to match the actual current component/data structures, including Inertia announcement props, plan entitlement rendering, media guard formatting, Persian date picker guards, platform-admin navigation data, mission evidence authorization, and SPA listener/ARIA markup.
- Corrected real UI behavior: filtered Dashboard sections remount visible; the dashboard reveal remains transform-only with stable opacity; article and mission/reward datetime fields use the shared Persian date control; disabled calendar triggers do not advertise a dialog.
- Personal-plan wording now consistently exposes the approved initial 30 Flame requests.
- These edits have not yet been revalidated by CI. Next: verify this commit's frontend tests/build, fix any remaining exact-HEAD failures, then implement the still-missing per-Tenant plan storage allowance (distinct from the existing 200 MiB server-wide quota). Do not report the project version ready until CI and the WAMP smoke test are complete.

## Tenant storage quota CI correction — 2026-12-19

- Storage implementation commit: `aa320ac2b5c27304ea7278b659a6174cdc9f37fd`; frontend formatter commit: `17f06535fc6fccfdd8ff2f32800c45ac4be81fc1`.
- First CI run on the storage implementation found a migration bootstrap error: a redundant global `use Throwable;` import was treated as an error by Laravel's migration bootstrap. Removed the import; unqualified `Throwable` remains valid in the global migration namespace.
- Fix commit: `0cc58414ba8c3426098eabaf1e6549e03027ec4b` (current code HEAD before this checkpoint commit).
- Failed run references from `aa320ac2`: AI browser validation `50437226056`, AI document intelligence `50437226117`, and Workspace dashboard/pricing browser QA `50437226123` all stopped during migration bootstrap for the same import error. Security audit `50437226083` and MySQL operations `50437226060` were cancelled after upstream validation failed. Frontend formatting succeeded (`50437226105`). These are not feature-test assertion failures; the migration never completed.
- New exact-fix SHA workflows: security audit `50437503687` (queued), tests `50437503636` (pending), operations-mysql `50437503698` (queued). Await exact results before stating test status.
- Current implementation includes Tenant-level pooled limits, per-Tenant Enterprise overrides, Knowledge/Data Import/Project/Mission evidence storage accounting, legacy backfill, reservation integrity, and downgrade retention. The global ServerUploadQuota remains separate.
- Current limitation: no local WAMP/browser smoke test has run. After exact CI is green, sync this branch on the user's WAMP checkout, run migrations, build frontend, and verify /pricing, /plans, project document uploads, AI Knowledge, Data Import, mission evidence, and Enterprise admin allocation.
- `development` only. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge or PR was performed.

## Subscription plan storage quota regression follow-up — 2026-12-19

- Resumed from the pricing/plan implementation and the tenant-storage quota CI checkpoint. The current public pricing catalog already contains the five requested tiers, monthly/yearly billing amounts, and annual savings presentation; no pricing amounts were changed in this follow-up.
- Exact pre-fix CI on `0cc58414ba8c3426098eabaf1e6549e03027ec4b` exposed four MySQL test errors: missing plan quota rows for Plans created after the quota migration, a Growth test reading a tenant-scoped Subscription after switching the active tenant, two mission-evidence submissions blocked by the same missing Personal quota, and a project-upload fixture whose fake declared size did not match its physical bytes.
- Corrected canonical plan storage defaults in `Plan::created` (insert-once, only when the quota table exists), and added a safe canonical-tier fallback in `TenantStorageQuotaService` when an older/custom seeder omitted the row. Explicitly configured quota rows, including a null Enterprise plan-wide quota, remain authoritative; per-Tenant Enterprise overrides are unchanged.
- Corrected the Growth regression test to query the Subscription by explicit tenant ID without tenant global scopes, and changed the project PDF fixture to contain real PDF bytes so the persisted-size integrity check remains enabled and meaningful.
- Changed files: `app/Models/Plan.php`, `app/Services/Storage/TenantStorageQuotaService.php`, `tests/Feature/Growth/GrowthPlanCatalogAdminTest.php`, `tests/Feature/Subscriptions/TenantStorageQuotaTest.php`.
- Commits on `development`: `458d2ff0a8f79b8ee3663330783586310508b23e`, `d7d59753e2f7d852bf8929beb8c71432bf08a855`, `02ab4921788867293d09e27bc5c24daf210cee19`, `81e855bda7b2e4beb91b9bb3cd46ebb967ebc43b`. Earlier intermediate workflows were cancelled as newer commits superseded them.
- Exact-head security audit, SQLite tests and MySQL operations workflows for `81e855bda7b2e4beb91b9bb3cd46ebb967ebc43b` were pending/queued at checkpoint time (run IDs `50439719255`, `50439719251`, `50439719268`). No local WAMP/PHPUnit/browser test has been run from this remote session.
- Next: wait for the exact-head CI results; inspect and fix any remaining concrete failures, rerun exact-head validation, then update this checkpoint. After CI is green, sync `development` to the user's WAMP checkout, run migrations/build, and smoke-test pricing, plan checkout, storage limits and Enterprise allocation. Keep `main` untouched; no merge or PR was performed.

### Follow-up after full SQLite suite — 2026-12-19

- Growth backend validation on `3789d89d478b7ccd1b223e8866402395b0e39e0a`: feature tests passed; the first Pint run exposed one remaining fully-qualified service reference in the test file. Both references are now imported/shortened; Growth backend validation subsequently passed on this code line.
- Full SQLite suite on `3789d89d478b7ccd1b223e8866402395b0e39e0a`: 1,380 tests, 12,143 assertions, 2 errors. Both errors were mission-evidence video uploads using virtual-size fake files, so the submission was rejected before progress creation. Updated the two accepted-video fixtures to write actual 100 KiB content and explicitly retain the `video/mp4` test MIME. The quota-full rejection fixture remains intentionally oversized/virtual because it must be rejected before file persistence.
- Latest code commit on `development`: `b6d8a2d3f9467d6914b1b2f982af63c8eeffe0e3`. Files changed across this follow-up: `app/Models/Plan.php`, `app/Services/Storage/TenantStorageQuotaService.php`, `tests/Feature/Growth/GrowthPlanCatalogAdminTest.php`, `tests/Feature/Subscriptions/TenantStorageQuotaTest.php`, `tests/Feature/PlatformMissions/MissionEvidenceStorageTest.php`.
- On the latest code head, Growth backend tests passed on the immediately preceding code commit, and the security audit / frontend build / MySQL 8.4 / full SQLite workflows were still running or queued at checkpoint time. Latest workflow IDs: `50440116485` (security), `50440116331` (MySQL operations), `50440116451` (full tests). The full-suite rerun on `b6d8a2d3f9467d6914b1b2f982af63c8eeffe0e3` is required to confirm the two video fixture corrections.
- No local WAMP run or browser smoke test has been performed. Next: finish exact-head CI; fix any remaining concrete failure; then update this checkpoint and prepare the `development` branch for local WAMP sync. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched; no merge/PR.

## Plan-pricing and WAMP candidate continuation — 2026-12-19

- Current source/test candidate before this documentation update: `3c30a537b4cab6cbc615ef943bcd8f2c84601a0e` on `development`. The formatter-only commit immediately before it is `3b5810e1dfbca3ff2209b3325673b1f877240deb`; this branch contains the earlier storage/plan work and fixes described above.
- Fixed the dashboard workspace reveal by removing the static `is-dashboard-visible` class from the section so the IntersectionObserver can reveal it at the right scroll position. Updated stale text-based frontend contract assertions to match whitespace/layout refactors while preserving the underlying business guarantees: end-of-period cancellation access, null quota semantics, no live payment enablement, local-disk mission evidence deletion, and same-path SPA navigation.
- Added the missing `enterpriseTenants: []` prop to the Fakap browser harness. The first browser run on `34bfba63d43eb5c76efe43bc475d6b7f6d19d2f4` passed 7/10 scenarios; the 3 pricing-admin scenarios failed because the fixture omitted this required collection and the page read `enterpriseTenants.length`. This was a fixture mismatch against the real controller contract, not a production route regression. Exact browser rerun on `3c30a537b4cab6cbc615ef943bcd8f2c84601a0e` is run `50450134542` and was in progress at checkpoint time.
- Exact-head security audit on `3b5810e1dfbca3ff2209b3325673b1f877240deb`: success (run `50449889143`). No dependency manifests changed in `3c30a537b4cab6cbc615ef943bcd8f2c84601a0e`; a new exact-head security run `50450134532` was queued.
- MySQL 8.4 on `3b5810e1dfbca3ff2209b3325673b1f877240deb`: database migrations succeeded; the complete Laravel suite was still running (run `50449887251`). Exact-head MySQL run for `3c30a537b4cab6cbc615ef943bcd8f2c84601a0e` is pending as run `50450134537`.
- Frontend formatter/Oxfmt ran and passed; its guarded formatter commit is `3b5810e1dfbca3ff2209b3325673b1f877240deb`. One competing formatter attempt on the older `34bfba6` checkout lost a non-fast-forward push race because the successful formatter commit had already advanced `development`; it did not rewrite history or touch `main`.
- Test workflows: `50449885504` for `3b5810e1` was cancelled when the browser fixture fix `3c30a53` was pushed; the 3c30 exact-head tests run `50450134545` was pending behind the previous test run. The older 34bf run `50449857955` had progressed through static quality and was continuing its suite. Latest source/test validation must be read from runs attached to `3c30a537b4cab6cbc615ef943bcd8f2c84601a0e`, not inferred from older SHAs.
- Changed files in this continuation: `resources/js/pages/dashboard.tsx`; `tests/Frontend/Announcements/contract.test.mjs`; `tests/Frontend/Plans/plan-catalog-contract.test.mjs`; `tests/Frontend/Plans/plans-contract.test.mjs`; `tests/Frontend/PlatformMissions/contract.test.mjs`; `tests/Frontend/SPA/navigation-contract.test.mjs`; `tests/Browser/Fakap/harness.tsx`. The dashboard behavior fix is production code; the other changes update regression assertions/fixture data only.
- `docs/LOCAL-DEVELOPMENT-HANDOFF.md` still contains an older validated SHA/test report and must be refreshed once exact-head checks pass. The WAMP instructions remain non-destructive: clean worktree guard, origin verification, branch switch to `development`, `git pull --ff-only`, use an isolated local database, never run destructive database resets.
- No local WAMP server or PHP/browser smoke test has run in this remote session. Next: inspect exact-head test, MySQL 8.4, security and browser results; fix only concrete failures; update the handoff document and this checkpoint with final results; then give the user the short PowerShell sync/build steps. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge was performed.

## Final WAMP handoff candidate — 2026-12-19

- Exact current code/test head: `5f7f064272f5883068feadd3083b7f50117bea57` on `development`; exact repo branch verified before this docs update. `main` remains `0339f608ea3055254128e7008210a1311838a14d` and untouched.
- Full CI run `50451352769` completed successfully on the exact candidate SHA. Quality job: 1,381 PHPUnit tests, 12,159 assertions, 13 skipped; receipt integrity, workflow regressions, SQLite migration rollback/reapply, Wayfinder, static quality, OpenAPI lint, all 479 frontend contracts, Vite production build and loyalty regression all passed.
- The same run's Assistant 4 browser/axe job passed 14/14; browser-to-Laravel real API validation, real action/form lifecycle E2E and isolated AI load-runner checks passed. Live Qwen Persian inference/tool calls passed 4 tests / 33 assertions. Live Piper + Faster-Whisper Persian round trip passed 1 test / 23 assertions.
- Exact-head security audit `50451352705` and format check `50451352715` both succeeded.
- Exact-head MySQL 8.4 workflow `50451352724` completed successfully on `5f7f064272f5883068feadd3083b7f50117bea57`: migrations, the complete Laravel suite, and migration rollback/reapply all passed.
- Latest changed files in the final test/UI refinement: `resources/js/pages/dashboard.tsx` (runtime reveal state); `resources/js/pages/verticals/gaming/live/index.tsx` (formatter-only whitespace); `tests/Frontend/Plans/plan-catalog-contract.test.mjs`; `tests/Frontend/PlatformMissions/contract.test.mjs`; `tests/Frontend/SPA/navigation-contract.test.mjs`; earlier in this same continuation: `tests/Frontend/Announcements/contract.test.mjs`, `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`, `tests/Frontend/Plans/plans-contract.test.mjs`, `tests/Frontend/SPA/navigation-contract.test.mjs`, `tests/Browser/Fakap/harness.tsx`, `tests/Browser/Fakap/fakap.browser.test.mjs`. Quota and upload backend changes and their feature tests are documented in the preceding checkpoint entries.
- Updated `docs/LOCAL-DEVELOPMENT-HANDOFF.md` with the exact tested candidate, CI evidence, and safe PowerShell sync/install steps. Environment used by CI validates PHP `^8.3`, Node 22; user's previously reported WAMP PHP 8.4.15 / Composer 2.10.3 / Node 24.21 should be checked locally, using Node 22 if exact CI parity is required.
- Local WAMP/browser smoke test is not possible from this remote GitHub session. Next owner action: run the documented clean-tree-guarded PowerShell sync in `C:\\wamp64\\www\\lenya`, configure a dedicated local MySQL database in `.env`, run only `php artisan migrate --force` (never `migrate:fresh`/ `db:wipe`), then `npm run build` and `php artisan serve --host=127.0.0.1 --port=8000`. After local smoke test, report the actual output for any environment-specific issue.
- No PR, merge, force push, or action on `main` was performed.


## Monica — user activity calendar integrated into development — 2026-12-19

- Owner authorization: explicit request to merge `feature/github-style-user-activity` into `development`.
- Integration source feature HEAD before reconciliation: `9bd0c4e85a6e895efad2bcd63624c06a728423fd`; development HEAD used as integration base: `ed8c1e52d4dffffed4293c93ff3bad62ffa79143`.
- Reconciliation preserves the current development dashboard reveal/IntersectionObserver implementation and inserts the already validated `UserActivityCalendar` after the account/subscription summary. The development version of `tests/Frontend/CoreWorkspace/core-workspace.test.mjs` is retained to preserve the newer viewport-reveal contract; the activity-specific frontend contracts remain in their own test file.
- User Activity scope brought forward: atomically recorded successful audit-backed events, idempotency, tenant-scoped summaries/details, local-timezone snapshots, Persian five-level calendar, streaks, date-range controls and private daily details.
- Earlier exact activity validation: targeted Oxfmt/activity tests/Vite build succeeded; MySQL 8.4 migrations, Laravel suite and rollback/reapply succeeded; SQLite suite and rollback/reapply succeeded; Composer/npm security audit succeeded. A prior feature-branch all-front-end run had 6 unrelated failures because it was based on an older development snapshot; newer development versions of shared dashboard contracts are retained during reconciliation. Exact integration-head CI is required before claiming the merged tree passes.
- Follow-up is maintained on `development` only. Preserve the source branch for audit/recovery. `main` remains untouched. Do not force-push, rewrite history or delete branches.


## Monica — final merge confirmation — 2026-12-19

- Pull request: [#169](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/169) — **merged** into `development` using a merge commit; merge time reported by GitHub: `2026-12-19T10:53:42Z`.
- Merge commit: `e2eb5427059de3f2b4eba0424cc94c34e3ea18d4`.
- Source branch head merged: `765b94efe1f99fd3b2a3efc110708f340dcf9ad2`; its reconciliation commit has `feature/github-style-user-activity` and the then-current `development` head `ed8c1e52d4dffffed4293c93ff3bad62ffa79143` as parents. No development commits were dropped.
- Verified remote refs after merge: `development=e2eb5427059de3f2b4eba0424cc94c34e3ea18d4`; `main=0339f608ea3055254128e7008210a1311838a14d`. `main` is unchanged.
- The latest development versions of the dashboard reveal/IntersectionObserver behavior and the CoreWorkspace contract were retained; the activity calendar import, timezone prop and mount were integrated next to the account overview. The dedicated UserActivity frontend contract remains included.
- Post-merge GitHub Actions observed at the time of this checkpoint: security-audit: queued (run 50478609676); development-frontend-format: queued (run 50478609710); tests: queued (run 50478609697); fakap-workspace-browser: queued (run 50478609738); settings-browser: queued (run 50478609662); development-frontend-format: queued (run 50478609881); wamp-ai-setup-validation: pending (run 50478609660); Lenya Growth validation — development: queued (run 50478609747); guarded-dependency-refresh: completed/skipped (run 50478609668); operations-mysql: in_progress (run 50478609700). These are **not** claimed as passed; exact results must be checked before declaring the merged code fully validated.
- The earlier feature-branch evidence remains valid only for its tested code head: activity-specific formatting/contracts/Vite build passed; MySQL 8.4 and SQLite persistence/migration rollback suites passed; dependency audit passed. The integrated merge commit requires its own CI result.
- Source branch `feature/github-style-user-activity` is preserved for audit/recovery. All follow-up fixes are on `development` only. No force-push, rebase or history rewrite was performed. No operation was made on `main`.


## Personal dashboard profile redesign — 2026-12-19

- Mission base: development HEAD 7f0957b78b21335c655650c6dc1f6d5098724677. main remains 0339f608ea3055254128e7008210a1311838a14d and was not changed.
- Correction to the initial reconnaissance note: resources/js/components/UserActivityCalendar.tsx already exists on development and is already rendered by the dashboard. It is preserved without changing its source or styles; its existing date ranges, 5 activity levels, Persian dates, daily details, timezone, streak and summary behavior remain intact.
- Profile data is sourced from the authenticated Lenya auth.user only. The profile does not invent followers, handle, pronouns or location. Avatar uses the existing optional user.avatar value where present and otherwise derives initials; the email is displayed only after email verification. Membership date and local time use persisted user data and the shared timezone.
- Dashboard controller scopes workspace discovery to the active Tenant and active tenant_user + workspace_user membership for the authenticated user. Business cards additionally require a supported workspace profile, the primary module permission or branch-view permission when branch setup is required, and active subscription/profile module support. Archived, inaccessible and cross-tenant workspace rows are excluded.
- Activity insights and ranking join the calendar event table back to its source audit event and require the current user as actor. Only the existing audit-backed UserActivity events in the last 30 days are counted; ranking is limited to 4 permitted business workspaces. Growth percentages are intentionally omitted because no comparable baseline was verified.
- Achievements use only the authenticated user's completed user_mission_progress rows and actual mission metadata. No mock badges or fabricated levels are introduced; the UI has a real-data empty state and click-to-view details.
- New UI hierarchy: personal profile beside the existing contribution calendar, active business workspaces, recent insights, permission-filtered quick access from the existing shortcut catalog, and the existing account/subscription controls. Existing workspace listing, filters, quota notice and ownership transfer requests remain.
- Corrected the UserActivity migration Pint catch style to use catch (Exception) without importing the global Exception class. PHP turns the no-op global import warning into a fatal exception during migration loading.
- Files changed for this mission: app/Http/Controllers/DashboardController.php; routes/web.php; resources/js/pages/dashboard.tsx; resources/css/dashboard-profile.css; tests/Feature/DashboardTest.php; tests/Frontend/Dashboard/personal-profile-contract.test.mjs; package.json; database/migrations/2026_12_19_010000_create_user_activity_events_table.php; docs/DEVELOPMENT_CHECKPOINT.md.
- Tests and exact-head CI results will be added after this commit is validated. Local WAMP/browser visual inspection is not claimed from this remote GitHub session.
- No new branch or PR was created. No merge was performed. main remains untouched.


## Dashboard implementation validation follow-up — 2026-12-19

- Oxfmt completed successfully on the dashboard sources and created formatter commit f8be9ef259a36b5729b6b1af44f73c61db3a2771 on development. This is a formatter-only commit; the activity calendar source remains unchanged.
- The first exact-head test workflow reached the SQLite/browser jobs but failed during test environment migration loading because the global-namespace calendar migration contained a redundant use Exception import. PHP's warning-to-exception handler made this import fatal. The catch style itself (catch (Exception)) is the expected Pint style; this follow-up removes only the invalid import.
- One unused frontend count left behind by removal of the old hero summary and one unused controller model import were removed during the same follow-up.
- Exact CI rerun is required after this fix; previous cancelled/incomplete browser and MySQL jobs are not counted as passed.


## Dashboard timezone and module-guard hardening — 2026-12-19

- Follow-up review found that an unset user activity timezone could yield null as the first DateTimeZone candidate. The dashboard resolver now skips null/blank candidates and falls back through the app timezone to UTC.
- The active-branch module access guard now explicitly rejects a null primary module before calling WorkspaceProfileAccess, keeping both runtime and static-analysis contracts clear.
- No changes were made to UserActivityCalendar or its API.


## Personal dashboard redesign — exact validation checkpoint — 2026-12-19

- Implemented code candidate: 8c0b982a2d3e7f80706a70d47ba61d344783d48b on development. Checkpoint-only follow-up will not change application sources. main is still 0339f608ea3055254128e7008210a1311838a14d.
- Dashboard feature changes are in commits f1ccb04b4dc500690619afd9e30146eeacfa15e4 (implementation), f8be9ef259a36b5729b6b1af44f73c61db3a2771 (Oxfmt), 449f9116d813b34712690f3b4680c9d8e33b89ca (migration warning correction and cleanup), and 8c0b982a2d3e7f80706a70d47ba61d344783d48b (nullable timezone and module guard).
- Exact-head security audit run 50480202652: completed successfully.
- Frontend formatter run 50480077370: completed successfully on the latest frontend source change (commit 449f9116d813b34712690f3b4680c9d8e33b89ca). The 8c0b982 commit changes only the backend controller and checkpoint.
- Operations MySQL run 50480202645 on 8c0b982: MySQL 8.4 migrations passed; the complete Laravel suite was still in progress at checkpoint time; migration rollback/reapply had not run yet. Do not mark the workflow passed until the run concludes.
- Main tests run 50480202649 on 8c0b982: queued/pending with no job assigned at checkpoint time. No pass result is claimed.
- The previous browser run on 449f911 was affected by the temporary redundant global Exception import in the UserActivity migration. The import was removed in 8c0b982 while retaining the Pint-compatible catch (Exception) syntax. No browser validation is claimed for 8c0b982.
- The UserActivityCalendar component and its CSS/API were not modified. Component blob remains acd9000992402a576d1840d8db1cd9ea5f6b49a5.
- Exact GitHub profile HTML could not be retrieved by the web viewer. The design uses the recognizable profile identity + contribution-calendar arrangement, and does not import profile README, repositories or GitHub project activity.
- Not yet verified: completion of exact-head SQLite/frontend contracts/production build; full MySQL Laravel suite and rollback/reapply; browser/mobile visual QA. The local WAMP browser smoke test also remains unperformed from this remote session.
- No branches or PRs were created. No merge or force push was performed. main remains untouched.

## Personal dashboard — latest exact CI results — 2026-12-19

- Current application source candidate remains 8c0b982a2d3e7f80706a70d47ba61d344783d48b; the following development commit 44e43624dd034ae3d1b177ea879fe334cc0083cb updates only this checkpoint. There were no intervening application-code changes.
- MySQL 8.4 workflow run [50480202645](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50480202645) completed successfully on 8c0b982: schema migrations passed, the complete Laravel test suite passed, and latest migration rollback/reapply passed. All job cleanup steps passed.
- Dependency security audit [50480202652](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50480202652) completed successfully on 8c0b982.
- Oxfmt/frontend formatter run [50480077370](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50480077370) completed successfully for the latest frontend source change at 449f911. The subsequent 8c0b982 change is backend controller + checkpoint only.
- Main SQLite/frontend workflow [50480202649](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50480202649) is still pending with no jobs assigned; it is not counted as passed. No exact-head browser/mobile run has completed after the migration warning correction.
- Application review: user activity calendar component blob is unchanged (acd9000992402a576d1840d8db1cd9ea5f6b49a5); dashboard mission data and activity summary are user-scoped, workspace queries are tenant/membership/permission/entitlement constrained, and the unconfigured timezone path now safely falls back to app timezone/UTC.
- Remaining verification: obtain SQLite + frontend contracts + TypeScript + Vite build workflow result, then run browser visual review and the user-side WAMP smoke test. Do not claim completion until these pass.
- Latest branch refs at time of this entry: development 44e43624dd034ae3d1b177ea879fe334cc0083cb; main 0339f608ea3055254128e7008210a1311838a14d. No PR/merge/force push or main change.

## Lenya Intelligence Platform reconciled onto latest Development — 2026-12-19

- Latest Development parent: `8c0b982a2d3e7f80706a70d47ba61d344783d48b`. Intelligence source parent: `8b2e538fa8e062e7f69fefa09f2764d95f49fe01`. Shared ancestor: `7f0957b78b21335c655650c6dc1f6d5098724677`.
- The reconciliation preserves the newer personal-dashboard profile redesign from Development, including `DashboardController`, dashboard profile CSS, new dashboard tests and the current `resources/js/pages/dashboard.tsx`. It also preserves the UserActivity timezone, activity-event migration, API routes and frontend activity contracts.
- The latest Development `routes/web.php` is retained. The older feature-branch variant removed `DashboardController` and replaced its route with a bare Inertia render; that stale route change is intentionally not carried forward.
- The latest Development UserActivity migration is retained. The Intelligence merge adds consent sharing, plan comparison telemetry, Intelligence API/admin/export routes, Customer 360, metrics, privacy/feedback pages, Flame lifecycle telemetry and the aggregate-only audited CSV output.
- Tenant storage quota service, plan storage UI, storage migrations and their tests remain from Development. Intelligence changes to shared plans, event instrumentation, CSS and frontend contracts are integrated on top.
- Source validation evidence on the previous combined candidate: 1,391 SQLite PHPUnit tests, receipt integrity, workflow regression and SQLite migration rollback/reapply passed; MySQL 8.4 migrations and full Laravel suite passed; security audit passed. The combined static-quality stage exposed 15 Pint-only formatting issues across shared/new files. Those were corrected using the repository-pinned Pint on the feature candidate; the latest two-parent candidate requires its own CI result.
- Current integration uses Development as the first parent and the Intelligence feature as the second parent. `main` remains untouched. The feature source is preserved.



## Lenya Intelligence Platform — merge completed and post-merge verification — 2026-12-19

- Pull request #170, `feat(intelligence): integrate Lenya Intelligence Platform`, was merged into `development` with a merge commit (not squash/rebase): `ee328bb1d67bb0df7780e4038e057f1760cfd883`.
- Source branch retained for audit/recovery: `feature/lenya-intelligence-platform` at `e8a29d4a9daab93aae2d4f60d5912886fd0c727a`. PR #170 is closed and merged.
- Final refs verified after merge: `development` = `ee328bb1d67bb0df7780e4038e057f1760cfd883`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Main was not modified. No force-push was used.
- Exact feature-head validation before merge: SQLite/full test workflow `50488565417` succeeded (full PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, Vite build and loyalty regression); Assistant3 Memory-RAG workflow `50488563410` succeeded (memory isolation, knowledge ingestion/retrieval/citations/expiry, navigation registry, pruning, PHP syntax/Pint and migration rollback/reapply).
- Post-merge validation on the actual merge commit `ee328bb1d67bb0df7780e4038e057f1760cfd883`:
  - Tests workflow `50489074516`: success. Full SQLite PHPUnit, receipt/workflow regressions, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, Vite build, loyalty regression, Assistant4 browser/axe, Persian Piper-to-Whisper round trip and live Qwen3.5 Persian inference/tool-call tests passed.
  - MySQL 8.4 workflow `50489074564`: success. Migrations, complete Laravel test suite and migration rollback/reapply passed.
  - Dependency security audit `50489074624`: success.
  - Workspace/pricing browser QA `50489074621`: success.
  - Settings RTL/responsive/accessibility browser QA `50489074678`: success.
  - Real AI browser and approval lifecycle `50489074605`: success.
  - AI document intelligence `50489074672`: success.
  - Development frontend formatter runs `50489074524` and `50489074663`: success.
  - Lenya Growth validation `50489074604`: success.
- Formatting corrections were completed with repository-pinned Oxfmt and Pint. Both one-time helper workflows were removed before merge: `.github/workflows/lenya-intelligence-format-once.yml` and `.github/workflows/lenya-intelligence-pint-once.yml`. Neither is present in the merged PR tree.
- The integration preserves the latest Development dashboard/profile, UserActivityCalendar, tenant storage quota, routes and associated tests alongside the intelligence platform. CSV export uses a native download link; settings contrast and browser fixture contracts were corrected.
- No application follow-up is blocking the merge. The user-side WAMP/local smoke test is still a separate local verification and was not performed by this remote GitHub workflow.
- Next action: keep `main` untouched; continue any further development from the now-updated `development` head and preserve this checkpoint.




## Issue #82 — Assistant 3 Memory/RAG Core handshake re-verified — 2026-12-19

- Reviewed against the current `development` code at parent HEAD `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; no application-code changes were required.
- The open Issue #82 described the Core handshake for optional Assistant 3 Memory/RAG provider registration, authenticated API routes, Tenant/Workspace context, server-derived conversation scope, and untrusted citation provenance. The required implementation is already present on Development; the GitHub issue itself was left open and unchanged.
- Provider registration:
  - `app/Providers/AiServiceProvider.php` includes `KnowledgeServiceProvider::class` in the optional provider list and registers providers only when the class exists.
  - `app/Ai/Knowledge/KnowledgeServiceProvider.php` registers scoped Memory/Knowledge providers, tags them under `lenya.ai.context-providers`, and registers pruning/recovery commands.
- API route/middleware handshake:
  - `routes/ai.php` mounts Core, Actions, Knowledge and Voice route fragments under `/api/ai/v1` inside the session-backed `web` middleware group, then applies the AI API rate limiter and `AiApiSessionAuth`.
  - `bootstrap/app.php` appends `SetCurrentTenant` and `SetCurrentWorkspace` to the Web group after session setup. Thus AI API requests execute the same context middleware before the AI session-auth controller path; this is intentionally inherited through the outer `web` group, not duplicated in the nested group.
  - `routes/ai/knowledge.php` is mounted as a relative route fragment under the shared prefix, so its endpoints inherit the same middleware.
- Server-derived context and fail-closed scope:
  - `AiMessageController` resolves the conversation with `ConversationAccess::findFor` before calling `ChatGateway`.
  - `ChatGateway::runStream` builds trusted context from the authenticated User, current server Tenant/Workspace context, the persisted `AiConversation` row, and the persisted current user message. The `conversation_scope` is copied from that database record, not from request input or model output.
  - `AiExtensionRegistry::assertTrustedContext` re-fetches the persisted conversation via `ConversationAccess`, verifies User identity, scope, Tenant/Workspace IDs and object identity, and rejects incomplete or mismatched context before invoking any provider.
  - Private conversations require private scope and null Tenant/Workspace context. Workspace memory and RAG require Workspace scope and active server-authorized Tenant/Workspace access. Unknown or invalid scope fails closed.
- Untrusted provenance:
  - Memory results are tagged `untrusted_memory_data`; knowledge results are tagged `untrusted_source_data`.
  - Orchestrator removes internal source/chunk IDs before model prompt injection, while ChatGateway validates citations, stores provenance separately from public citation fields, and replays citations from stored metadata.
- Regression evidence in the current tree:
  - `tests/Feature/Ai/CoreChatApiTest.php::test_tenant_and_workspace_context_are_restored_during_deferred_sse_execution` proves request session context is restored for deferred SSE and cleared after stream completion.
  - `tests/Feature/Ai/KnowledgeLifecycleTest.php::test_real_workspace_knowledge_provider_flows_through_chat_citation_history_and_replay` exercises real ingestion/retrieval through ChatGateway, Citation SSE, History and idempotent replay, while asserting internal IDs/provenance are not exposed publicly.
  - `tests/Feature/Ai/MemoryIsolationTest.php` covers private-vs-workspace separation, invalid scope, user isolation, cross-Workspace denial and confidential-memory restrictions.
- The latest post-merge exact code-validation runs on the parent merge commit `ee328bb1d67bb0df7780e4038e057f1760cfd883` are already recorded above: full SQLite/static/frontend suite `50489074516`, MySQL 8.4 suite `50489074564`, security audit `50489074624`, AI document intelligence `50489074672`, and AI browser/approval validation `50489074605` all completed successfully. The current `35c9c07` development commit only updates checkpoint documentation after that tested merge; no application code changed after the validated merge commit.
- No code changes, new branch, PR, issue status mutation or merge were made in this re-verification. Next: continue from `development`; leave `feature/lenya-docs-platform` unintegrated unless explicit authorization is given. Keep `main` unchanged (`0339f608ea3055254128e7008210a1311838a14d` at verification time).


## Lenya Docs platform — initial implementation — 2026-12-19

- Mission branch: feature/lenya-docs-platform.
- Branch created directly from development HEAD 44e43624dd034ae3d1b177ea879fe334cc0083cb; initial tree 3822b827e2a2b23df0240cc8586bff80f5999ad1.
- Main observed before work: 0339f608ea3055254128e7008210a1311838a14d; no main changes made.
- Initial repository review: Laravel + Inertia React + TypeScript + Tailwind; public landing page is Blade. Existing route/controller/page families include profile/security, activity, workspaces/branches/members, AI conversations/knowledge/actions, plans/subscriptions, personal finance, business verticals, growth/loyalty, announcements and data-exchange/integration endpoints.
- Added public /docs and /docs/{slug} routes outside the authenticated application group, with a read-only request throttle.
- Added file-backed Markdown catalogue with explicit category/article metadata; rendered with Laravel CommonMark HTML stripping and unsafe-link rejection. Search fields are built from the same source content.
- Added standalone responsive Docs shell, category navigation, article layout, generated table of contents, code-copy controls, Persian/Arabic character normalization, English search, query URL support and Ctrl/Command+K plus / shortcuts.
- Added landing page navigation links for desktop and mobile.
- Initial guide coverage includes onboarding, account/security, activity, workspaces, member access, Flame, AI knowledge/actions, plans/subscriptions, personal finance, business operations, reports/data, loyalty/growth, announcements, API/data exchange and troubleshooting.
- Technical documentation created under docs/lenya-docs/. Route/page presence is distinguished from universal availability; role, entitlement, provider and browser verification remain explicit follow-up work.
- Feature tests added for guest access, article rendering, unknown slugs and query validation. PHP/Node tests, TypeScript, formatter, production build and visual browser review have not been executed in this GitHub-only environment. CI must be checked after push; no unrun test is reported as passing.
- All work remains isolated to this feature branch. No merge, rebase, cherry-pick or update to development or main.

### Next steps
1. Inspect CI on the feature commit and address evidence-backed failures.
2. Expand the feature inventory against every route/controller/page and validate role/entitlement access.
3. Add detailed guides for remaining specialist modules and screenshots after real UI verification.
4. Run PHP tests, frontend contracts, TypeScript, formatting, production build and browser checks for desktop/mobile, RTL, themes, keyboard and accessibility.
5. Keep all follow-up commits on feature/lenya-docs-platform; do not merge without explicit owner approval.


## Lenya Docs — specialist coverage and publication metadata — 2026-12-19

- Follow-up commit base: 8696ee115d110285cb715c1fb3a2cd019c1a1805.
- Expanded the catalogue to 13 categories and 21 public articles. Added route-backed guides for payroll, manufacturing, project accounting, tax invoices/cheques and controlled data import/export.
- Added explicit publication date, last-updated date, publication status and access scope to every catalogue definition. DocsCatalog now only serves entries marked published + public; direct article lookup rejects draft/private entries.
- Added feature coverage rows tied to routes/pages for payroll, manufacturing, project accounting, tax/cheques and import/export; customer CRM remains explicitly incomplete because customer-specific route/permission coverage still needs confirmation.
- Added a feature test for structured metadata, reading-time minimum and related-article target integrity. It has not yet been executed locally; the current GitHub Actions run is still in progress.
- At the time of this checkpoint update, CI for 8696ee115d110285cb715c1fb3a2cd019c1a1805: dependency security audit passed; quality/SQLite PHPUnit and MySQL 8.4 jobs were still in progress. Do not treat the whole run as green until all jobs conclude.
- The branch was created from development 44e43624dd034ae3d1b177ea879fe334cc0083cb. Development has since advanced independently to 8eb3cfef1866c2359fdcf68231f7536e0c01b153 (one checkpoint-only commit). GitHub comparison currently reports this feature as 1 commit ahead and 1 behind development. To preserve the mission's no-rebase/no-development-write rule, no synchronization was attempted. This divergence is recorded for owner review.
- Main remains 0339f608ea3055254128e7008210a1311838a14d. No action was made on main, and no integration was performed.


## Lenya Docs — CI formatting correction — 2026-12-19

- Latest feature commit before this correction: 546e01bb4777e7b3c7212ce5cc466b58030d7c0a.
- CI for parent commit 8696ee115d110285cb715c1fb3a2cd019c1a1805: full SQLite PHPUnit suite passed; SQLite purchase-receipt and workflow regression suites passed; SQLite migration rollback/reapply passed; MySQL 8.4 workflow passed; dependency security audit passed.
- The quality workflow did not complete successfully because its changed-PHP formatter check reported three style issues only: the empty DocsController constructor, DocsCatalog exception/unary formatting, and import ordering in routes/web.php. Later static quality steps were skipped after this failure. This was not a PHPUnit failure.
- Those formatter findings are being corrected in this follow-up. The new 546e01bb4777e7b3c7212ce5cc466b58030d7c0a tree was queued for security and MySQL workflows; no completed test result for that commit was available at checkpoint update.


## Lenya Docs — route import and formatter follow-up — 2026-12-19

- CI run 50481591583 for 8696ee115d110285cb715c1fb3a2cd019c1a1805: all SQLite PHPUnit tests passed, including then-existing docs guest-route/article tests; formatter alone failed with three style findings.
- The first formatting correction commit 48e0f0652b52d69270ef51cc8175f387aad616da is being amended by a subsequent fast-forward commit. During verification, the route import block was found to contain duplicated import declarations from the earlier reconstruction. routes/web.php has now been rebuilt from the exact mission fork-point file 44e43624dd034ae3d1b177ea879fe334cc0083cb, with only the DocsController import and public docs routes added; no newer development route changes were brought in.
- DocsCatalog exception formatting and unary-operator spacing have also been aligned with the formatter findings.
- CI for 48e0f0652b52d69270ef51cc8175f387aad616da: security, MySQL and tests runs were queued/pending at the time of this check. Results must be verified against the newest head, not inferred from queued jobs.


## Lenya Docs — customer, vertical and mission guides — 2026-12-19

- Follow-up parent: 9331653392fe287eb8f18e83632e4ce5610195b2 (catalog PHP formatter adjustment).
- Expanded public catalog from 21 to 28 articles and from 13 to 14 categories.
- Added separate guides for customer/business-party directory, store catalog and inventory, store purchasing and sales, restaurant operations, hospitality, gaming centers, and user missions/rewards.
- Feature evidence was checked against routes/operations.php, routes/store-catalog.php, routes/restaurant.php, routes/hospitality.php, routes/gaming.php, routes/loyalty.php, routes/web.php, routes/growth.php and relevant Inertia pages.
- Customer documentation is deliberately limited to the verified customer/supplier party directory. It does not claim a complete CRM timeline, automatic segmentation or customer follow-up feature without further verification.
- User mission guidance reflects the authenticated /missions flow, submission evidence/consent controls and rewards redemption; platform mission authoring/review is marked as admin-only.
- Feature tests now assert the 28 published public entries, metadata/related-link integrity, and that draft/private articles are excluded from both the public catalog and direct route access. These new assertions are pending exact-head CI.
- CI on parent 9331653392fe287eb8f18e83632e4ce5610195b2 at last check: dependency security audit passed; quality/SQLite full suite and MySQL 8.4 workflow were still in progress. No final result is inferred from an in-progress workflow.
- Mission branch remains independent; development and main were not updated by this feature work. main observed at 0339f608ea3055254128e7008210a1311838a14d. Development advanced independently from fork point 44e43624dd034ae3d1b177ea879fe334cc0083cb; no synchronization/rebase was attempted.



## Lenya Docs — operational guide deepening and exact-head validation — 2026-12-19

- Mission branch: `feature/lenya-docs-platform`.
- Branch head after the guide expansion commit: `a5aa53a9c892f39203dfe115efd5adca0cb9bb46` (`docs: deepen operational and sensitive workflow guides`); parent: `274d84be541533c18b4f27cafbc2bfa40a5312d7`.
- Base branch snapshot: `development=8eb3cfef1866c2359fdcf68231f7536e0c01b153`; mission fork point remains `44e43624dd034ae3d1b177ea879fe334cc0083cb`. Comparison is `feature/lenya-docs-platform` 18 commits ahead and 1 behind development. No rebase or synchronization was attempted.
- `main=0339f608ea3055254128e7008210a1311838a14d`; no write, merge, PR or update was performed on main or development.
- Expanded seven public Markdown guides: `ai-knowledge-and-actions.md`, `tax-invoices-and-cheques.md`, `api-and-data-exchange.md`, `payroll-and-workforce.md`, `hospitality-operations.md`, `gaming-center-operations.md` and `restaurant-operations.md`.
- Verified details now explained include Flame action preview/snapshot/risk gating and server-confirmed approval/execution; branch-scoped specialist workflows; payroll rule drafts, time-entry approval, period/run lifecycle and ledger posting; hospitality reservation/cancellation/refund/check-in/check-out/Folio/housekeeping; gaming session start/end/bills/settlement/result correction; restaurant menu/recipe/order/kitchen/bill workflows; workspace-scoped API token scopes and one-time secrets; webhook HTTPS/allowlist/secret rotation/delivery/retry controls; tax profile drafts, internal review, Sandbox and the explicit current UI limitation that live external invoice send is not enabled.
- Updated technical coverage, feature inventory, README and remaining-work documentation to reflect the expanded task guidance and remaining verification gaps.
- Latest exact application/test candidate commit `274d84be541533c18b4f27cafbc2bfa40a5312d7` adds refreshed dashboard/activity frontend contracts and a Docs Markdown security test that exercises raw HTML and unsafe `javascript:` links. The subsequent `a5aa53a` commit changes only Markdown and technical documentation.
- CI for exact test candidate `274d84b`: dependency security audit run `50487598512` completed successfully; SQLite full PHPUnit suite and SQLite purchase-receipt/workflow regression suites passed; SQLite migration rollback/reapply passed. The main tests job `50487598554` continued into frontend dependency installation and remaining static/type/frontend/build checks; these results were not yet available at checkpoint update.
- MySQL 8.4 run `50487598438`: migrations passed; complete Laravel suite remained in progress at checkpoint update.
- Docs browser/accessibility run `50487920746` targets exact latest docs commit `a5aa53a` and was in progress during dependency setup. An earlier Docs browser suite `50484919063` succeeded on the prior content candidate `01dcfa7fdf82b5ca4818046eaa8cf7d9b9b0e867`; the newer run must finish before the newest Markdown content is declared browser-verified.
- No local WAMP build, local browser test or owner-side smoke test is claimed from this remote GitHub session.
- Next: collect final results from runs `50487598554`, `50487598438` and `50487920746`; fix only concrete failures; update this checkpoint with completed results; continue remaining role/entitlement matrix, CRM evidence gap, manufacturing/project accounting guides and broken-link scan. Preserve feature-branch independence.



## Lenya Docs — exact data-exchange limits and role-backed import/export guidance — 2026-12-19

- Mission branch: `feature/lenya-docs-platform`.
- Starting HEAD for this continuation: `02ac7af00a05aafa56584f961eaa564f34c4777d` (`docs: detail built-in workspace module permissions`).
- Verified refs: `development=35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main=0339f608ea3055254128e7008210a1311838a14d`.
- GitHub comparison remains diverged: feature is 32 commits ahead and 89 behind development; merge base `44e43624dd034ae3d1b177ea879fe334cc0083cb`. No rebase or synchronization was attempted.
- No changes were made to `development` or `main`; no PR or merge was created.
- Source-backed Data Exchange facts verified from DataExchangeController, DataImportService, DataExportService, Import/Export adapter registries, SpreadsheetReader, SpreadsheetWriter, console scheduler and DataExchange/SpreadsheetReader tests:
  - Import adapters: parties, products and loyalty members; operations.manage write authority applies.
  - Import formats CSV, TXT (parsed as CSV) and XLSX; upload cap 10 MiB; 50,000 rows and 100 columns; valid UTF-8 CSV; XLSX must contain exactly one worksheet, expanded input archive cap 50 MiB, formula cells/macros/external links rejected.
  - Mapping requires at least one destination and supports up to 20 fields; duplicate policy is skip/update/reject. Dry Run is required; confirmation is allowed only after validated status and at least one valid row.
  - Import source files and row details are pruned on the scheduled 90-day retention policy. The temporary error-report file is deleted after sending the download response.
  - Export formats CSV/XLSX; export adapters enforce source-specific permissions and branch scope. Standard exports allow up to 40 selected columns; CSV and each XLSX worksheet are limited to 50,000 data rows. Workspace bundle is XLSX-only, capped at 20 sheets and 100 MiB expanded output.
  - Export download expiry is 24 hours; download rechecks active Workspace membership, module permission and branch scope; response is private/no-store. CSV/Spreadsheet writer neutralizes formula-like text prefixes.
- Updated `resources/docs/articles/data-import-export.md` to explain the exact limits, supported adapter categories, role requirements, dry-run/confirm, retention, private downloads and common errors.
- Updated `docs/lenya-docs/FEATURE-COVERAGE.md`, `COVERAGE-STATUS.md` and `REMAINING-WORK.md` to align the inventory with verified source.
- CI state at checkpoint update (do not infer green from earlier commits):
  - Security audit run `50490720233` on commit `79879b520d08a278ecf477438915936ed9a9a610` completed successfully.
  - SQLite/quality run `50490720214` on commit `79879b5` was in progress after starting full PHPUnit suite; MySQL 8.4 run `50490720287` on `79879b5` was in progress in complete Laravel suite.
  - Docs browser run `50490790929` for current starting head `02ac7af` was pending. Earlier browser run `50490635880` on `b1c0eda` was still in progress at last poll; its parent run on `b29e6e1` failed from a malformed browser test RegExp string, subsequently corrected in commit `79879b5` by using `page.waitForFunction` to compare the location hash.
  - Browser run `50489743253` on older commit `bee4fca` passed, but does not validate the current docs/test changes.
- No local WAMP build, owner-side browser smoke test or local PHP/Node test is claimed from this remote GitHub session.
- Next: verify current new HEAD and its browser/SQLite/MySQL/security workflows; inspect the full SQLite static quality output and fix only concrete failures; continue adapter-field and remaining role/entitlement verification; refresh this checkpoint with final outcomes. Preserve branch independence.



## Lenya Docs — Store, Personal Finance and Loyalty workflow deepening — 2026-12-19

- Follow-up parent: `bbf7227e48753901b3e56d44d3c6f5e9b3188b98`.
- Source checks: `SharedOperationsController`, `SharedOperationsService`, `StoreCatalogExtensionController`, `routes/operations.php`, `routes/store-catalog.php`, `LoyaltyController`, `LoyaltyService`, `routes/loyalty.php`, Personal Finance controllers/models/services and `entitlement.personal-finance` routes.
- Expanded `store-catalog-and-inventory.md`: product/service distinction (service cannot track inventory); units and purpose-based conversion; variants; price lists; warehouse/branch scoping; inbound/outbound and opening valuation rules; warehouse transfers; stocktakes (up to 100 items); sales-order stock reservation/release.
- Expanded `store-purchasing-and-sales.md`: purchase draft/receipt/partial receive and received-quantity return limits; sales draft/final posting/POS payment; returns limited to posted sales and unreturned quantity; cash shift, cash movements and close reconciliation.
- Expanded `personal-finance.md`: personal-owner entitlement boundary; account kinds and currencies; income/expense/transfer; immutable ledger and reversal workflow; categories, budgets, account-linked saving goals, recurring weekly/biweekly/monthly/yearly schedules with timezone preview and pause/resume/cancel; occurrence review/skip; calendar and CSV reports. The personal dashboard explicitly aggregates owned business spaces where authorized, while keeping currencies separate.
- Expanded `loyalty-and-growth.md`: workspace-scoped loyalty program; points-per-base-amount, point value and expiry; tiers by points/lifetime spend; party enrollment and status; reward validity/usage/discount controls; points awarded from posted sales and redeemed only on eligible draft sales; audience-filtered draft campaigns, queued awards/cancellation and daily expiry.
- No application code was changed in this follow-up; only public product-help articles and docs coverage/checkpoint files are updated.
- Last verified branch HEAD before this follow-up: `bbf7227e48753901b3e56d44d3c6f5e9b3188b98`; development and main were previously observed at `35c9c07de12f441c5ed5af15a55e9e89e87c7479` and `0339f608ea3055254128e7008210a1311838a14d`. Feature branch remains 33 ahead / 89 behind development; no synchronization/integration attempted.
- Local WAMP/build and manual role/vertical visual verification have not been performed from this remote session.
- Next: verify current-head browser QA and collect outstanding SQLite/MySQL/security results; then continue remaining role-by-route matrix and approved screenshot/visual QA without merging.



## Lenya Docs — conflict-resolved merge candidate prepared — 2026-12-19

- Source feature HEAD: `350668248268cf738e97c5d33396189c9a137e48`; destination Development HEAD: `6e512289975b5d4008782dc8579ec26b788a114d`; common ancestor: `44e43624dd034ae3d1b177ea879fe334cc0083cb`.
- Resolved the divergent branch tree without discarding recent Development work. The merged tree starts from current Development and adds the Docs branch's new controllers, catalogue, public pages, styles, guides, tests and workflow files.
- Combined `resources/js/app.tsx` retains Development's `initializePlatformIntelligenceTracking()` and adds the Docs layout resolver.
- Combined `routes/web.php` retains current Development dashboard/activity/Intelligence routes and adds only the public, throttled Docs routes plus the DocsController import.
- Four overlapping frontend contract tests were taken from current Development because their feature-branch copies reflected superseded dashboard/design-system contracts; this avoids reverting newer Development tests.
- `docs/DEVELOPMENT_CHECKPOINT.md` is reconciled as the latest Development checkpoint plus the Docs branch's append-only mission history.
- Main observed before merge: `0339f608ea3055254128e7008210a1311838a14d`; it is not part of this merge.
- The Docs branch exact-head validations before merge candidate: SQLite/static quality run `50494749650` passed; Docs browser `50494749575` passed; Oxfmt workflow `50494749512` passed; dependency security audit `50494749556` passed; MySQL 8.4 run `50494749538` was still running when the tree was prepared.
- Next: wait for MySQL 8.4 final result, verify destination and source refs remain unchanged, then create the two-parent merge commit with Development as first parent and feature source as second parent. Run full post-merge CI on the exact merge commit and record final merge SHA.



## Lenya Docs Platform — merged into Development — 2026-12-19

- Pull Request #171, [docs: add Lenya Docs center and product guides](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/171), was merged successfully into `development` at `2026-12-19T13:51:47Z`.
- Merge commit: `7f594888c67f060da8e76384eba88bdfd2435b6c`.
- First parent (Development before merge): `6e512289975b5d4008782dc8579ec26b788a114d`.
- Second parent (Docs feature branch): `350668248268cf738e97c5d33396189c9a137e48`.
- Feature branch remains preserved at `350668248268cf738e97c5d33396189c9a137e48`; PR #171 is closed and merged.
- Merge reconciliation was performed against the shared ancestor `44e43624dd034ae3d1b177ea879fe334cc0083cb`, retaining the newer Development sources. Current Development versions of four overlapping frontend contract tests were preserved; stale feature variants were not used.
- Shared `resources/js/app.tsx` retains Development's platform-intelligence initialization and adds the Docs layout resolver.
- Shared `routes/web.php` retains current Dashboard, UserActivity and Intelligence route definitions, and adds only the public, throttled Docs routes and `DocsController` import.
- `docs/DEVELOPMENT_CHECKPOINT.md` includes the Docs branch implementation history and this integration record.
- Main last observed after merge: `0339f608ea3055254128e7008210a1311838a14d`; it was not modified.

### Validation

- Exact Docs feature HEAD `350668248268cf738e97c5d33396189c9a137e48`:
  - SQLite full suite/static quality run `50494749650`: success.
  - Docs responsive/mobile/accessibility browser run `50494749575`: success.
  - Oxfmt format run `50494749512`: success.
  - Dependency security audit `50494749556`: success.
  - MySQL 8.4 run `50494749538`: success (migrations and full Laravel suite; final job completed successfully).
- Post-merge validation on `7f594888c67f060da8e76384eba88bdfd2435b6c`:
  - Workspace/pricing browser run `50495347057`: success.
  - Settings RTL/responsive/accessibility browser run `50495347055`: success.
  - WAMP AI setup validation `50495347082`: success.
  - Frontend Oxfmt `50495347029`: success.
  - SQLite/static quality run `50495347115` exposed two Pint-only spacing differences in `app/Services/Docs/DocsCatalog.php` (`!preg_match` and `!File::isFile`); the PHP unit/regression suites and SQLite migration rollback/reapply had reached/completed before static quality stopped. These two formatting changes were applied in the subsequent development commit below.
  - MySQL run `50495347138` was cancelled during startup and is not counted as passed.
- Follow-up formatting commit `5e7530d7eb21a9bf0223f4d984ecbeec33f855ff` was generated by the repository's pinned Oxfmt workflow and only changed six Docs UI/search source/test files.
  - Security audit `50495387925`: success.
  - MySQL `50495385909`: migrations passed; full Laravel suite/rollback was still in progress at the last poll and is not reported as passed.
  - Tests `50495383781`: in progress at the last poll.
- Pint-only correction commit: `82d4e0695a2bdb812a43ffb96a5ad54723e8ed3a`, changing only `app/Services/Docs/DocsCatalog.php` to match repository Pint spacing.
  - New exact-head runs were queued/pending at checkpoint update: tests `50495718660`, MySQL `50495718683`, security audit `50495718661`.
- Do not infer completion from pending/in-progress/cancelled runs. Poll the exact latest Development HEAD after this checkpoint commit and record final results.

### Latest state and next action

- Development parent for this checkpoint update: `82d4e0695a2bdb812a43ffb96a5ad54723e8ed3a`.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`.
- No force push was used. No local WAMP smoke test is claimed from this remote GitHub session.
- Next: confirm this checkpoint commit, poll exact-head SQLite/static/frontend build, MySQL 8.4, security and relevant browser workflows; fix only evidence-backed failures. Keep all further work on `development` and leave `main` unchanged.


## ColorTown native Android game — 2026-12-19

- Starting Development HEAD before this task: `5025b7206f11cd52b054680de421aea2e1bd0200`.
- Current implementation branch: `development`. Current application source commit: `38ea5d57a163a1e658b042556416a5ab20a3f1b0`; checkpoint update follows separately.
- Main was re-checked and remains `0339f608ea3055254128e7008210a1311838a14d`; no main changes, merge, PR merge or release publication were performed.
- Added a standalone native Android Studio project at repository root for ColorTown, package `com.colortown.app`, minSdk 24, targetSdk 35, Gradle Android plugin 8.7.3.
- Game catalogue contains 12 themed districts, with three emoji characters per district and three paintable areas per character (nine successful color matches complete one level). Themes: football, animals, vehicles, fruit, jobs, food, sports, space, family, nature, music and celebrations.
- Implemented English color names with Persian translations, color selection and correctness validation, progress/stars, unlockable sequential districts, local SharedPreferences persistence, and spoken color words via Android TextToSpeech.
- Android manifest declares no Internet permission and disables backup and cleartext traffic. The app is designed to work offline.
- Added Node source smoke tests at `tests/colortown/smoke.test.mjs`; local run passed: 12 districts, 3 characters per stage, 9 paints per level, saved offline progress, and no Internet permission. Android manifest XML parse passed.
- Added `.github/workflows/colortown-android.yml`, triggered only for relevant commits on `development` or manual dispatch. The workflow provisions Java 17, Android SDK 35 and Gradle 8.9, runs source checks, builds `assembleDebug`, calculates APK SHA-256, and uploads artifact `ColorTown-debug-apk` for 30 days.
- Files added: `settings.gradle.kts`, `build.gradle.kts`, `gradle.properties`, `app/build.gradle.kts`, `app/src/main/AndroidManifest.xml`, `app/src/main/java/com/colortown/app/MainActivity.java`, `tests/colortown/smoke.test.mjs`, `README-FA.md`, `.github/workflows/colortown-android.yml`.
- Container did not have Android SDK/Gradle; native APK compile has not been claimed locally. The first actual Android build must be verified via the GitHub Actions run on the application commit.
- APK will be debug-signed for direct install/testing, not release-signed for Play Store. Do not configure or publish a public release without explicit approval.
- Next: verify GitHub Actions run for app commit `38ea5d57a163a1e658b042556416a5ab20a3f1b0`; resolve any actual workflow/build failures; retrieve artifact, check ZIP/APK type and SHA-256, then provide the real installable APK. Keep `main` unchanged.


## ColorTown Android CI retry — 2026-12-19

- First workflow run `50528052138` failed before build: the pinned Android SDK setup action attempted to install the retired SDK package named `tools` (SDK Manager reported “Failed to find package 'tools'”).
- Corrected `.github/workflows/colortown-android.yml` to install only the supported `platform-tools` package through the action; Android platform 35 and build tools 35.0.0 are installed in the next explicit sdkmanager step.
- Retry workflow run: `50528116038`, associated with commit `63ba75e6acee87ad0cd7c0a5d8cbb595b7acd44d`.
- At checkpoint update time: checkout, Java 17, Android SDK setup, Android 35 package installation, Gradle 8.9 setup, and `tests/colortown/smoke.test.mjs` all succeeded. The `assembleDebug` step is still running; no APK artifact is claimed until the job reports success and its output is downloaded and verified.
- Current Development parent before this checkpoint update: `63ba75e6acee87ad0cd7c0a5d8cbb595b7acd44d`. Main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: inspect run `50528116038`; diagnose any actual Gradle/compiler failure; on success retrieve `ColorTown-debug-apk`, inspect package and checksum, then hand over the APK.


## ColorTown compiler fix and third APK build — 2026-12-19

- Reviewed run `50528116038` logs: Java compilation failed because `addCharacter(int)` declared local variable `expected` twice in the click listener. This was an actual compiler error, not an SDK or dependency issue.
- Fixed the listener variable name to `expectedColor` in `app/src/main/java/com/colortown/app/MainActivity.java`; committed as `29fe8ab76191e5a4d3d13bbeb2d5d3769d1a7e1c` on `development`.
- Third exact-source build run: `50528244470` (job `155908649479`). At this checkpoint, Android SDK setup, Android 35 platform/build-tools installation, Gradle 8.9 configuration, and the ColorTown Node source test all passed. The native `assembleDebug` step was in progress; the APK artifact is not yet confirmed.
- Source test output: “ColorTown source smoke tests passed: 12 districts, 3 characters per stage, 9 paints per level, saved offline progress and no Internet permission.”
- Main rechecked at `0339f608ea3055254128e7008210a1311838a14d`; unchanged.
- Next: inspect run `50528244470` until terminal; on success retrieve and verify the APK artifact and checksum. Do not mark the branch APK-ready or report an APK link until the binary has been downloaded and validated.


## ColorTown Android APK successfully built and verified — 2026-12-19

- Successful GitHub Actions run: `50528244470`, commit built: `29fe8ab76191e5a4d3d13bbeb2d5d3769d1a7e1c`; conclusion: `success`.
- All workflow steps succeeded: checkout, Java 17, Android SDK setup, Android 35 platform/build-tools, Gradle 8.9, Node smoke tests, `assembleDebug`, and artifact upload.
- Node test output: 12 districts, 3 characters per stage, 9 paints per level, saved offline progress and no Internet permission — passed.
- GitHub Actions artifact: `ColorTown-debug-apk`, ID `17325762856`, available at verification time, retention 30 days.
- Downloaded `ColorTown-debug.apk` (15,133 bytes). File identification reports Android package (APK) with APK Signing Block; internal ZIP integrity test passes; SHA-256 verified against the workflow-generated checksum: `bc2ca4aa2bd20a71927340147377c2796310e9350ff94f2ba4ea49ac75e9fc70`.
- APK copied to the user delivery path `/mnt/data/ColorTown-debug.apk` after verification.
- Current Development parent for this checkpoint update: `4cbfd644b1412632d29b69ab093e4ba7a520defa`; Main remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- The APK is a debug-signed test build intended for direct installation; it is not a Play Store release. No public Release was published and no merge or PR was performed.
- Next: install and manually test on a physical Android device; refine original character illustrations and coloring interactions based on feedback. Keep working only on `development`.


## Lenya Industry Pack continuation handoff — 2026-12-19

- This is a handoff note on `development` only. No application code from the separate mission branch was merged, cherry-picked, rebased or copied into this branch.
- The previous session's active mission branch was `feature/lenya-industry-pack-platform`. Its observed HEAD during this continuation is `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; at verification it was 55 commits ahead and 15 behind `development`. This divergent history must not be reconciled without explicit authorization.
- Added on the mission branch (not yet integrated): optional `branches` module selection with persisted `enabled_modules`, immutable configuration events, settings schema registry with strict enum/boolean validation, persisted reporting preferences, manager UI and routes, bounded semantic-version dependency ranges, and module enforcement on all branch-related web routes.
- Added regression coverage for optional-module access (including direct branch URLs), installation/configuration lifecycle, settings validation, manifest dependency ranges and workspace manager routes.
- Exact-head security audit for mission HEAD `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`: **success** (run `50535477515`).
- Exact-head MySQL 8.4 run `50535477530`: migrations passed; full Laravel suite was still in progress at checkpoint time.
- Exact-head test run `50535477517`: full SQLite PHPUnit suite was still in progress at checkpoint time. Do not claim either full suite green until terminal success is observed on this exact SHA.
- Previous SQLite run on parent `699b23acea823557034f9763a2d55751424e8e02` exposed three test errors and one outdated assertion. The causes were: Inertia collection assertion used `in_array`, tests queried tenant-scoped models after HTTP requests without restoring CurrentTenant, and workspace creation preview tests still expected branches to be required. These were corrected in the later mission commit `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; verify via exact-head CI.
- `development` before this handoff note: `509d29f64eb01c2ac112a4fc832494fa960ce25f`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- No local WAMP/browser visual test was run.
- Next: verify terminal CI results for mission HEAD `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`. Follow the standing rule to make all further source development on `development`; do not merge/rebase/cherry-pick the diverged mission branch or touch `main` without explicit authorization.


## Lenya Industry Pack CI result update — 2026-12-19

- Mission branch at verification: `feature/lenya-industry-pack-platform`, HEAD `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; 55 commits ahead / 16 behind the current `development`. This remains a separate, diverged workstream and must not be merged/rebased/cherry-picked without explicit authorization.
- Exact-head security audit run `50535477515`: **success** (Composer and npm audits passed).
- Exact-head SQLite suite in run `50535477517`: PHPUnit full suite **success** — 1,464 tests, 13,297 assertions, 13 skipped. Purchase receipt integrity and workflow regression suites passed. SQLite migration rollback/reapply passed.
- The same test workflow failed afterwards at static quality/format only: Pint reported two formatting issues in `tests/Feature/IndustryPacks/WorkspaceIndustryPackManagementTest.php` (extra blank lines) and `tests/Feature/Workspaces/BusinessWorkspaceCreationTest.php` (import order and extra blank line). Frontend/OpenAPI/format-dependent stages were skipped after that failure.
- Exact-head MySQL run `50535477530`: MySQL 8.4 migrations passed; the complete Laravel suite was still running when last checked. No success is claimed for the full MySQL suite.
- Latest mission SHA remains `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; no further source changes were made after that SHA.
- Next: obey the standing development-only rule. Obtain explicit authorization before continuing source fixes on a feature branch or integrating this diverged mission branch. If approved to continue on `development`, first design a safe reconciliation plan for the 55-ahead/16-behind history; do not merge/rebase automatically. Keep `main` unchanged.


## AI document versioning — checkpoint update 2026-12-20

- Active development branch: `development`. Current code/test HEAD: `a80b3922b9a577d7453feac5745302129a548d0c` (`test(ai): isolate superseded knowledge content search`).
- Added manager-only knowledge source catalog and approval-gated PDF/image document version promotion through the existing `ActionsToolProvider` and ActionLifecycleService. Binary upload remains exclusively in the authenticated Workspace knowledge UI; the AI action links a separately uploaded candidate only after processing has completed and status is `ready`.
- Manager-only catalog `workspace.knowledge.sources.manage.read` returns a bounded (maximum 20) active-business-Workspace list with safe title/MIME/status/counts/timestamps/version metadata and an opaque HMAC revision. It never returns original filenames, checksums, storage paths, ciphertext or internal version-group IDs.
- `workspace.knowledge.source.promote_version` requires `workspace.manage`, separate preview and explicit approval, exact current and candidate timestamps/revisions, and like-for-like PDF→PDF or supported-image→supported-image replacement. It validates encrypted files/checksums and both searchable indexes under a per-document cache lock and database row locks, preserves previous encrypted files and chunks as `superseded`, and activates the candidate with the next version number. Retrieval excludes the superseded source because it is no longer `ready`.
- The authenticated knowledge API now exposes only `version_number` and `is_current_version`. Prompt guidance explicitly requires normal authenticated file upload first, waiting for `ready`, selecting the exact candidate and getting approval; it prohibits claiming the JSON tool accepts binary bytes or guessing candidate identity.
- Changed files: `app/Ai/Knowledge/KnowledgeSourceManager.php`, `app/Http/Controllers/Ai/Knowledge/KnowledgeController.php`, `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/WorkspaceKnowledgeVersionToolTest.php`, `tests/Unit/Ai/Core/Orchestration/KnowledgeVersionPromptTest.php`.
- Exact-head CI for code/test SHA `a80b3922b9a577d7453feac5745302129a548d0c`:
  - SQLite/quality run `50557364991`, job `155999744124`: **1,431 tests, 12,976 assertions, 13 skipped, 0 failures**. Purchase-receipt integrity, SQLite workflow regression, migration rollback/reapply, static quality/Pint, OpenAPI lint, frontend contract tests, frontend build and separately owned SQLite loyalty regressions passed.
  - Security audit run `50557365044`, job `155999719683`: passed.
  - MySQL 8.4 run `50557364993`, job `155999807025`: migrations passed; full Laravel suite was still running at checkpoint time. Do not claim MySQL suite green until its exact-head job completes.
  - Tests workflow's live Persian Piper/Faster-Whisper round-trip `155999743718` passed. Live Qwen3.5 Persian generation/tool-call job `155999744045` was in progress. Assistant4 browser/API/action approval job `155999744017` had passed accessibility and unmocked API validation; final browser action/form E2E step was still being checked.
  - Authenticated external staging load is intentionally skipped by the CI environment; no external staging load result is claimed.
- Failure history on the way to this verified SQLite run: (1) the first assertion incorrectly searched for English “version 2” inside a Persian summary; fixed by asserting structured `next_version === 2`. (2) a retrieval assertion used overlapping words shared by the old and new PDFs; fixed by using the old-version-only query “blue signed”. The exact-head SQLite suite now passes with both fixes.
- `main` stayed at `0339f608ea3055254128e7008210a1311838a14d`; `feature/flame-full-application-intelligence` stayed at `d346be08246c21ad9b32f451885a106097677dad`. Neither was modified. No merge, cherry-pick, rebase or PR action occurred. PR #166 remains separate and unmerged.
- Local Windows/WAMP visual and user acceptance were not run. Existing `C:\\wamp64\\www\\lenya` checkout was not modified.
- Next: verify the exact-head MySQL full-suite/rollback result and final browser/Qwen job conclusions, then append their results. Continue remaining capability work only on `development`; keep `main` unchanged.


## AI document versioning — exact-head CI completion 2026-12-20

- Code/test commit verified: a80b3922b9a577d7453feac5745302129a548d0c on development. This is the source SHA tested by every result below; this checkpoint is a documentation-only follow-up.
- Exact-head SQLite/quality run 50557364991, job 155999744124: **1,431 tests, 12,976 assertions, 13 skipped, 0 failures**. Purchase-receipt integrity, SQLite workflow regression, SQLite migration rollback/reapply, static quality/Pint, OpenAPI lint, frontend contract tests, frontend build and separately owned SQLite loyalty regressions all passed.
- Exact-head MySQL 8.4 run 50557364993, job 155999807025: **1,430 passed, 1 skipped, 12,390 assertions**. MySQL 8.4 migrations and migration rollback/reapply passed.
- Exact-head browser/API run 50557364991, job 155999744017: Assistant 4 browser and axe page/floating-panel scans passed; authenticated browser chat reached the real Laravel API and persisted history; real workspace action/form Preview → Approval → Execute browser lifecycle passed.
- Exact-head live Qwen3.5 run 50557364991, job 155999744045: **4 tests, 33 assertions**, including real Persian generation and function-call/tool use; passed.
- Exact-head Piper/Faster-Whisper run 50557364991, job 155999743718: **1 test, 23 assertions**, real Persian Piper → Whisper round trip; passed.
- Exact-head dependency security audit run 50557365044, job 155999719683: passed.
- The authenticated external staging load job was intentionally skipped by its environment gate. No external staging load result is claimed.
- Final CI has no failing jobs. Formatting was exercised by static quality/Pint in the quality job.
- Latest source/test changes remain the commits through a80b3922b9a577d7453feac5745302129a548d0c; the two subsequent commits update only durable checkpoints.
- Confirmed protected references: main remains 0339f608ea3055254128e7008210a1311838a14d; feature/flame-full-application-intelligence remains d346be08246c21ad9b32f451885a106097677dad; PR #166 remains OPEN / Draft / unmerged. Neither main nor the feature branch was changed; no merge, cherry-pick or rebase occurred.
- Existing C:\\wamp64\\www\\lenya development checkout was not modified. Windows/WAMP local visual and user acceptance remain pending.
- Next: continue remaining audited capability gaps on development, then prepare isolated local Windows/WAMP acceptance. Never merge/rebase the separate feature branch or touch main without explicit authorization.


## Flame Visi responsive-avatar integration — 2026-12-20

- Feature branch `feature/flame-living-avatar-visi` was reconciled with current `development` commit `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1` by creating a two-parent merge commit on the feature branch only. Feature parent before reconciliation: `1785b535c37e86c37cc7863858b68a56afe11495`.
- PR #172 targets `development`: <https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/172>. PR #166 is a different branch and remains untouched.
- Reconciliation preserves the current development checkpoint and adds the standalone `docs/checkpoints/FLAME_LIVING_AVATAR.md` feature checkpoint. The only overlap detected was this checkpoint file; there were no overlapping application-code paths.
- The Visi avatar selection, user persistence, shared emotion/gesture behavior, frosted chat styling, and container-responsive Settings preview are included in the feature tree.
- Exact pre-reconciliation merge-commit CI (SHA `1785b535c37e86c37cc7863858b68a56afe11495`): security audit `50558054449` SUCCESS; tests `50558054453` pending; MySQL `50558054460` queued at last poll. These results are not final for the new merge commit.
- Current base `development` snapshot is `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No direct commit or write has been made to main or development.
- Next: verify current PR mergeability and exact-head CI on the reconciled feature commit; merge PR #172 into development only after required checks pass. Browser/WAMP visual review remains outstanding.


## Flame Visi responsive avatar — PR #172 merged (2026-12-20)

- Owner explicitly authorized merging `feature/flame-living-avatar-visi` into `development` after requesting the Settings avatar preview responsive repair.
- The responsive repair uses a named inline-size container in `resources/css/settings-avatar.css`: stacked preview for constrained Settings columns, balanced two-column layout only when the actual content container is wide enough, container-scaled avatar stage, safe text wrapping, collapsing gallery columns, and wrapping footer actions.
- Added responsive layout contract coverage in `tests/Frontend/AI/avatar-selection-contract.test.mjs`.
- PR #172 (base: `development`, head: `feature/flame-living-avatar-visi`) was successfully merged with a merge commit: `a39b7a12e5844ab7e42336c0237f47f0991a5e1d`.
- Post-merge workflow snapshot for that exact merge commit: tests, security-audit, operations-mysql, settings-browser, AI browser, WAMP validation, and other workflows were queued or in progress at the time of this checkpoint. No post-merge green result is claimed yet.
- Repository-pinned Oxfmt validation for the responsive CSS and frontend contract passed on the feature branch. Browser/WAMP visual review on the owner's local machine remains outstanding.
- Verification after merge: PR #172 is closed with `merged_at` set; `development` contains the merge commit and is one commit ahead of the feature branch. `main` remains at `0339f608ea3055254128e7008210a1311838a14d` and was not modified.
- Next: poll exact merge-commit CI, record final results, and have the owner pull `development` for local visual confirmation. Do not merge any other branch or modify `main`.


## Final responsive avatar repair and integration — 2026-12-20

- User-reported issue: the selected-avatar hero card did not adapt to the constrained Settings content column. Root cause was viewport-based breakpoints applied inside a narrower `max-w-xl` settings area.
- Fixed in PR #172 using a named inline-size container in `resources/css/settings-avatar.css`: stack the preview below 46rem actual content width, use a balanced two-column card only above that threshold, scale the Visi stage with container units, wrap text/actions and collapse the gallery at narrow widths.
- Added real Playwright coverage in `tests/Browser/Settings/harness.tsx` and `tests/Browser/Settings/settings.browser.test.mjs`: 375px phone, 768px tablet and 1440px desktop viewports; checks live Visi stage bounds, constrained-column stacking, no horizontal overflow, live avatar selection, and serious WCAG A/AA violations. Settings browser run `50559776007` SUCCESS; screenshots were uploaded.
- PR #172 merged into development at `a39b7a12e5844ab7e42336c0237f47f0991a5e1d` (2026-12-20T00:40:34Z). It integrated the seven Visi figures, per-user avatar preference, emotion/gesture mapping, and tinted chat surfaces along with the responsive repair.
- A follow-up identified two formatting-sensitive assertions in the frontend contracts. They were rewritten to accept CSS whitespace and independently assert the five idle gesture names. The follow-up PR #173 changed only `tests/Frontend/AI/avatar-selection-contract.test.mjs` and `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`; no app runtime or visual CSS changed.
- PR #173 merged into development at `4d9b9d6a7258d19939c256bbeb6afba8c8b1791f` (2026-12-20T00:48:08Z).
- Exact follow-up validation SHA `e6e239808956d58587406322893f2bd4b36d57ea`:
  - tests run `50560650651`: SUCCESS — full SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contract suite, Vite build, loyalty regression all passed.
  - security audit run `50560650649`: SUCCESS.
  - MySQL 8.4 run `50560650698`: SUCCESS — migrations, complete Laravel suite, and migration rollback/reapply passed.
- Browser QA run `50559776007` passed on the app tree preceding the tests-only PR #173; the UI/CSS and Playwright fixture did not change in PR #173. The exact browser scenario validated the avatar hero in all three viewports, no horizontal overflow, responsive gallery behavior and accessibility checks.
- Temporary formatter workflows were all removed; there are no `temporary-*` workflows remaining in the development or final feature tree.
- Final protected refs at the time of checkpoint: `development=4d9b9d6a7258d19939c256bbeb6afba8c8b1791f`; `main=0339f608ea3055254128e7008210a1311838a14d`. Main was never modified.
- Owner-side Windows/WAMP local visual smoke test remains to be done after pulling development; this CI browser test ran in isolated Chromium, not on the owner's local WAMP environment.

## Full application intelligence workstream — 2026-12-17

- Dedicated branch: \`feature/flame-full-application-intelligence\`, based on \`0339f608ea3055254128e7008210a1311838a14d\`.
- Detailed checkpoint: \`docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md\`.
- Implemented profile/permission-filtered navigation, signed owner-only private account navigation, three privacy-bounded vertical read tools (Hospitality/Restaurant/Gaming), and an isolated personal-finance read tool built on existing report services.
- Reused current Core AI runtime, service layer, Workspace permissions, vertical branch authorization, and Action approval lifecycle. No unrestricted DB, shell, arbitrary URL or general-purpose executor was added.
- Flame visual files and rendering were not changed.
- Application candidate \`5d9da1e6fb9c51651d842ed60c1383c06fdd938c\`: Security Audit run \`50125627484\` passed; SQLite Tests run \`50125627599\` and MySQL 8.4 run \`50125627616\` were still in progress at the last poll. Dedicated AI browser/API run \`50126117027\` started after the workflow was enabled for this exact feature branch and remained in progress.
- No local WAMP acceptance yet. Full application access is still in progress; additional bounded vertical data coverage and final CI are outstanding.
- \`development\` and \`main\` were both last verified unchanged at \`0339f608ea3055254128e7008210a1311838a14d\`. No PR/merge occurred.

## Flame full-application intelligence — catalog and registry integration update (2026-12-17)

- Dedicated branch: `feature/flame-full-application-intelligence`; base `0339f608ea3055254128e7008210a1311838a14d`. Current application-code baseline in this tranche: `c1122b266fc4eefea6650462b80640b24c24c5e6`.
- Branch compare at the start of this checkpoint refresh: 35 commits ahead of `development`, 0 behind. `main` compares identical to the base SHA `0339f608ea3055254128e7008210a1311838a14d`; no changes were made to `development` or `main`.
- Added `docs/flame/ROUTE_CATALOG.md`: all 69 destinations explicitly registered in `NavigationTargetRegistry` (58 Workspace, 11 personal-account), including permission/profile/branch constraints. This does not claim coverage of every Laravel route or all 131 React pages; runtime `php artisan route:list` export remains outstanding.
- Added `docs/flame/ACTION_CATALOG.md`: 18 `ActionsToolProvider` definitions (15 read, 3 write), plus 6 conditional source-level tools; 24 distinct tool keys total. Only three actual business writes are currently executable and approval-gated. Other forms create temporary drafts rather than saved records.
- Added `tests/Feature/Ai/Extensions/ToolProviderIntegrationTest.php` to exercise model-facing `AiExtensionRegistry` tool definitions and read previews in private/personal-finance and Workspace/Hospitality scopes. Test is committed; exact-head CI is the validation source.
- Current candidate before this checkpoint refresh: `e677d97004e1c3e0c765a146b71f20d3ffd3fb56`.
- Security Audit run `50126231281`: success. Tests run `50126231624`: in progress (SQLite PHPUnit running at last poll; subsequent frontend/build checks pending). MySQL 8.4 run `50126231256`: in progress (migrations succeeded; full Laravel suite running). Dedicated AI browser/API/action run `50126117027`: in progress (browser/accessibility step running; API/action lifecycle steps not yet run).
- Live Qwen/Persian voice jobs skipped by workflow conditions are not counted as passes. Windows/WAMP visual and microphone acceptance remains pending.
- The current orchestrator permits bounded sequential reads but rejects multiple tool calls in one response and does not yet provide a durable multi-step write workflow. Remaining writes for sales, purchases, customers, suppliers, invoices, payments, receipts, reservations and stock operations are not registered.
- No Flame glyph/canvas/shape/color/animation/launcher visual source was changed in this tranche. No PR or merge was opened/performed.
- Detailed operational handoff: `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.

**Next:** complete exact-head CI and browser/API/action runs; inspect and correct only evidenced failures; expand bounded read tools and inventory missing module actions from their real domain services; then design/test durable multi-step write execution. Keep all work on the dedicated feature branch.

## Flame full-application intelligence resume — 2026-12-17
- Work remains isolated on `feature/flame-full-application-intelligence`; PR #166 is Draft and unmerged.
- Latest application/test formatting repair commit before the mission checkpoint refresh: `648597eaca3faf051100ed07c4287a5d0b2966f5`. The mission-specific checkpoint is `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md` and is authoritative for CI run IDs, completed work and remaining release gates.
- Formatter-only issues reported by the prior exact-head CI were corrected across seven PHP files. Exact-head CI has been re-triggered; full SQLite, MySQL, browser/API/action, live Qwen and Persian voice checks are pending or in progress. No queued/skipped/cancelled job is considered passed.
- `development` and `main` remain unchanged at `0339f608ea3055254128e7008210a1311838a14d`; do not merge without explicit owner authorization. Flame visual source remains untouched.


## Flame full application intelligence — resume update (2026-12-17)
- Continue on feature/flame-full-application-intelligence only. PR #166 remains Draft and unmerged.
- Latest implementation/test commit: 8970a7f8dc920d6b972ca83238b4c3d568aa3362. Latest operation matrix commit before this root checkpoint update: 81ae7994229a0fc00d2bf7d893c4ebd71589c7d2.
- Added SharedOperationsActionToolProvider with five approved tools: party, category, warehouse, unit and product creation. Added lifecycle/permission tests. The action catalog now records 29 source-level keys and 8 executable writes.
- Added docs/flame/OPERATION_COVERAGE_MATRIX.md as the domain-by-domain source of truth for remaining operations. Full application coverage is still incomplete.
- Exact-head PR checks for SQLite, MySQL, browser/API/action, Persian voice, Qwen and security are pending/queued. Do not treat skipped/cancelled/queued as passed.
- development remains at 0339f608ea3055254128e7008210a1311838a14d; main and development compare identical. Neither branch has been modified.
- Keep Flame appearance untouched. Do not merge without explicit owner authorization.
- Mission checkpoint: docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md.


## Flame CI refresh — 2026-12-17
- PR #166 remains Draft and unmerged. Current feature branch code is 8970a7f8dc920d6b972ca83238b4c3d568aa3362; later commits are documentation/checkpoint-only. Current PR head before this checkpoint update: 7de918a86de736cef0cc0fc52903c48b40081f72.
- Validation run set on implementation commit 8970a7f8dc920d6b972ca83238b4c3d568aa3362 was cancelled after documentation-only branch updates; these runs are not passes.
- Latest checks on the current PR head: tests 50131887370 pending, security audit 50131887557 queued, browser validation 50131887503 queued, AI Core 50131887371 queued, Assistant 2 50131887284 queued, Assistant 3 50131887242 pending, Juliet validation 50131887352 pending. No current-head green result is recorded.
- Full details remain in docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md.


## مأموریت مستقل فعال — Flame Full Application Intelligence (2026-12-17)

- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه کاری: `feature/flame-full-application-intelligence`
- شاخه پایه PR: `development`
- PR #166 عمداً Draft و ادغام‌نشده است.
- در آخرین بررسی، `development` و `main` هر دو روی `0339f608ea3055254128e7008210a1311838a14d` بودند؛ این مأموریت هیچ تغییری روی آن دو شاخه نداده است.
- آخرین commit کد/تست این tranche: `c076c0bb3b4f71a764c80f0031c6074c9f6c3da2`. آخرین checkpoint مأموریت: `16d3fd956e94333e49eecab7aba918dc38094113`.
- وضعیت قابلیت‌ها: 31 کلید ابزار منبع، 10 عملیات نوشتنی؛ 7 عملیات Shared Operations شامل ایجاد طرف تجاری/دسته‌بندی/انبار/واحد/کالا و پیش‌نویس خرید/فروش.
- CI قبلی روی HEAD قبلی formatting، fixture تست واحد اندازه‌گیری و در نتیجه SQLite/MySQL را شکست داد؛ دو ایراد قالب‌بندی و fixture اصلاح شده‌اند. تست‌های دقیق HEAD جدید هنوز باید اجرا و تأیید شوند؛ هیچ نتیجه‌ای پیشاپیش Pass تلقی نشود.
- فایل‌های تغییرکرده این tranche: `app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php`, `tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.
- گام بعد: تأیید CI exact-head؛ سپس ادامه عملیات کامل Shared Operations و ماژول‌های باقی‌مانده طبق ماتریس پوشش. تست‌های مجوز مثبت/منفی، جداسازی tenant/workspace/branch، idempotency و approval برای هر عملیات لازم است.
- ظاهر، رنگ، انیمیشن، میکروفون و لانچر شعله دست‌نخورده بماند.
- هیچ ادغامی انجام نشود؛ `development` و `main` دست‌نخورده بمانند تا مجوز صریح مالک.
- مرجع جزئیات و ادامه کار: `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.


## مأموریت مستقل فعال — Flame Full Application Intelligence (ادامه 2026-12-17)

- شاخه کاری: `feature/flame-full-application-intelligence`؛ PR #166 باز، Draft و ادغام‌نشده.
- آخرین وضعیت بررسی‌شده پیش از ثبت این checkpoint: `development` و `main` هر دو روی `0339f608ea3055254128e7008210a1311838a14d`؛ هیچ تغییری روی آن‌ها اعمال نشده است.
- در این tranche ارائه‌دهنده عملیات مشترک بازسازی شد و ۷ ابزار اضافه شد: پنج تغییر وضعیت طرف تجاری/دسته‌بندی/انبار/واحد/کالا و دو ویرایش دسته‌بندی و انبار. همراه با پنج عملیات setup و دو پیش‌نویس خرید/فروش، مجموع عملیات نوشتنی Shared Operations برابر ۱۴ است.
- مجموع فعلی کاتالوگ: ۳۸ کلید ابزار منبع و ۱۷ عملیات نوشتنی. این اعداد به معنی پوشش کامل نرم‌افزار نیستند.
- تست‌ها به‌روزرسانی شده‌اند، اما اجرای موفق exact-head هنوز تأیید نشده است. آخرین CI مشاهده‌شده فقط چند check queued داشت؛ نتیجه queued/skipped/cancelled به معنی pass نیست.
- فایل‌های تغییرکرده: `app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php`, `tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, checkpoint مأموریت شعله.
- اقدام بعدی: poll و اصلاح CI exact-head؛ سپس ابزارهای update/conversion کالا و واحد، عملیات انبارداری با سیاست ریسک مستقل، خریدوفروش و سایر ماژول‌ها طبق ماتریس.
- ظاهر، رنگ، انیمیشن، میکروفون و لانچر شعله دست‌نخورده بماند.
- هیچ ادغامی انجام نشود؛ `development` و `main` تا اجازه صریح مالک دست‌نخورده بمانند.
- مرجع جزئیات: `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.


## Flame full-application intelligence — Store reference read continuation (2026-12-17)

- Active feature branch: `feature/flame-full-application-intelligence`; PR #166 remains Draft/open/unmerged.
- Latest application code/test candidate: `787deaaf64f314caa0946028056f96df9d0fe31d`. Latest dedicated Flame mission checkpoint: `9a7f2f547e5ab55e5c0909aa20771c85915a52f9`; latest assistant checkpoint: `f476ee3d6a63b35bbb8daf49157c5dfaae7c7b58`.
- Added `StoreCatalogExtensionService::referenceData` and `store.reference_data.read` for up to 100 active branches, accessible warehouses, active categories and active measurement units. It is read-only, scope-checked and excludes customer/contact data, order records, inventory balances/movements, price lists and financial data.
- Fixed the variant test expectation: persisted attribute value is `آبی`, not the display label `رنگ آبی`. Added integration assertions for bounded Store reference data and sensitive-field exclusion.
- Exact candidate `fa3f9d0a...` had one matching test-only failure on SQLite and MySQL; security audit succeeded. Re-run set for code/test candidate `787deaaf...`: SQLite tests `50188377345` pending, MySQL 8.4 `50188377630` in progress, security audit `50188377657` success at last poll. Do not mark the candidate green until all exact-head checks pass.
- Coverage accounting in Flame docs is updated to 80 source-level keys / 57 executable writes; Store variant/reference reads do not increase write count. The 131-page inventory is still not fully covered.
- At last GitHub comparison, the feature branch was 255 commits ahead / 374 behind `development` (diverged). `development` is `225aa24bec00c5439fe859d3db302cc4d62b42f3`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Development is 374 commits ahead of main; no main changes were made by this mission.
- No merge, rebase, force-push, PR transition or change to `development`/`main` was performed. Continue only on the assigned feature branch and keep PR #166 Draft until owner authorization.
- Next: complete exact-head CI, then add further Store page reads only through existing domain services with field-level finance/customer privacy. Continue page-by-page reconciliation and preserve explicit approval, idempotency, audit and role/tenant/branch checks for writes.


## Flame full application intelligence — model catalog and authorized page map (2026-12-18)

- Active mission branch: `feature/flame-full-application-intelligence`; current implementation SHA at update time: `f9762b91e925e41a153e883bb8c6c3333eaed0d8`.
- Added Store reference data and privacy-safe sales/purchase order status read tools. Order summaries omit internal order IDs, party identity/contact, line data, amounts, unit prices, payments and financial accounts.
- Raised model-facing tool catalog defaults to 128 definitions / 96,000 bytes and per-turn read-only calls to five sequential calls; added explicit omitted-catalog logging and regression coverage beyond the previous 32-tool default.
- Prompt now treats the current permission/profile-filtered tool list as authoritative across all Lenya domains and reports unsupported data categories rather than guessing.
- Added ApplicationCapabilityContextProvider: sends only authorized navigation page keys/labels and limited non-sensitive Workspace metadata. Private and Workspace scopes are isolated. No signed URLs, internal IDs, membership rows, credentials or permission internals are included.
- Exact-head CI for `f9762b91...`: security audit success; SQLite tests pending/not started; MySQL 8.4 in progress at migrations. Further commits after this SHA require fresh CI. No green claim until all required checks pass.
- At the last compare: feature branch 280 ahead / 377 behind `development` (`fac514adcd9efd83d06ef1cd3f821c55c0901e1f`). PR #166 remains Draft/open/unmerged with stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; no `development` or `main` modifications.
- Outstanding: confirm model catalog token/context fit, complete CI, continue controller/service/policy reconciliation across all 131 page modules, and implement/test the remaining safe reads and approval-gated actions. Flame visual/animation/microphone/launcher remain unchanged.


## Flame assistant — model context and expanded page map (2026-12-18)

- Active mission branch: `feature/flame-full-application-intelligence`; latest verified code/test head at update time: `040adbcee85b9e369c260a52017f8fd4c521fcee`.
- Tool catalog defaults: 128 definitions / 96,000 bytes, with omitted-definition logging; sequential read-only calls per turn: 5. Prompt treats registered tools as authoritative and preserves approval boundaries.
- ApplicationCapabilityContextProvider supplies scoped private/Workspace metadata and authorized page keys/labels only.
- NavigationTargetRegistry expanded to 85 destinations (74 Workspace + 11 private account), filtered by permission, Workspace profile and branch access. Added Store orders/customers/suppliers/reports/purchase-payments; Operations catalog/parties/cash register/POS; Payroll components/time entries/corrections/contract revisions; and three vertical report destinations.
- Exact-head validation at 040adbcee85b9e369c260a52017f8fd4c521fcee: tests pending, security pending, MySQL 8.4 in progress. Previous SHA success does not validate this latest change.
- Feature branch diverged from development by 293 ahead / 377 behind at last compare; development `fac514adcd9efd83d06ef1cd3f821c55c0901e1f`. PR #166 remains Draft/unmerged and has stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge; no development/main modifications.
- Remaining: exact CI and browser/static checks, model context-window validation, and controller/service/policy audit for the 131-page baseline. Navigation destination mapping is not the same as read/write feature completion.


## Flame assistant — party directory and navigation syntax repair (2026-12-18)

- Current mission branch: `feature/flame-full-application-intelligence`; latest source fix: `f16e4b19ecac6c656c645bc05389b017baab572f`.
- Added `operations.party.directory.read` using `SharedOperationsService::partyDirectoryData`, with 20-row pagination, profile-specific permission exposure, and existing tenant/workspace/branch guards. Output excludes phone/email/address/contact data; opaque party_id/revision are for tool arguments only.
- ActionsToolProvider has 22 definitions (19 read / 3 write); aggregate source catalog 82 keys / 57 executable writes.
- The previous SQLite run at `040adb...` reported 1,275 tests, 10,215 assertions, 65 errors, 27 failures, 13 skips. Root cause was a missing closing bracket in `NavigationTargetRegistry.php` for `workspace.operations_parties`; this produced a ParseError and caused downstream registry/provider failures. Corrected in `f16e4b...`.
- Previous MySQL run was cancelled after rollback/reapply migrations succeeded; previous security audit succeeded. Latest exact-head checks after this syntax fix and party directory are still pending/queued; no green claim.
- Latest compare: 305 ahead / 382 behind development (`62a69a2190423e3609352297ee76c9794338b092`). PR #166 remains Draft/open/unmerged, stale base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase or changes to development/main.
- Outstanding: verify full CI, continue 131-page operation coverage, test the party directory on branch-restricted roles, and measure tool/context payload against local model window.


## Flame assistant — Store order-line intelligence and test fixtures (2026-12-18)

- Active branch: `feature/flame-full-application-intelligence`; current code/test candidate: `9b668d7259e15c336a110fd55034337632e87518`.
- Added `store.order.items.read` for exact authorized sales/purchase order numbers. Output is capped at 100 items and includes product name/SKU/unit and ordered/returned quantities; no party identity/contact, unit prices, totals, payments, financial accounts or internal IDs.
- Tool prompt sequence: `store.orders.read` then `store.order.items.read` using exact visible order number/kind. `ActionsToolProvider` has 23 definitions (20 reads / 3 writes); aggregate catalog 83 keys / 57 writes.
- Fixed two test-only issues found after the previous SQLite run: bind mocked trusted conversation before resolving `AiExtensionRegistry`; explicitly set `commercial.retail` in the navigation chat fixture. No permission checks were loosened.
- Latest CI for `9b668d...`: tests pending; MySQL 8.4 in progress; dependency audit success. Browser validation on prior prompt SHA is in progress. Earlier browser/API/approval lifecycle on `f16e4b...` passed but predates the new detail tool.
- Latest compare: 325 ahead / 387 behind development (`0d380039c9049e5cabeafcb65cf4c86e3da3a961`). PR #166 remains Draft/open/unmerged with stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge; no development/main changes.
- Outstanding: exact-head tests/MySQL/browser validation, measure actual model context payload vs Ollama context window, and continue 131-page operation audit. High-impact payments/posting/refunds/settlement, fiscal credentials/submission, payroll payment, secret rotation, external messaging and destructive actions remain approval-gated or human-controlled.

## مأموریت Flame — پوشش هوشمندی کل برنامه (به‌روزرسانی 2026-12-18)

- مخزن: moeinmehrabanstarboy/lenya-ci-public؛ شاخه کاری مجاز: feature/flame-full-application-intelligence.
- آخرین HEAD: 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e.
- development در آخرین بررسی: be814f8f9654555beff6e98c1fbcca921deab261؛ main: 0339f608ea3055254128e7008210a1311838a14d و در این مأموریت بدون تغییر.
- PR #166 باز، Draft و Unmerged؛ base=development، head همان HEAD بالا. مقایسه feature با development: 588 ahead / 432 behind، diverged؛ merge-base=0339f608ea3055254128e7008210a1311838a14d. هیچ merge/rebase/cherry-pick انجام نشود.
- ممیزی صفحه‌ای: 131 صفحه React/TypeScript فهرست و به ماتریس عملیات متصل شده‌اند؛ ماژول مشترک Payroll components جداگانه ثبت شده و جزو شمارش 131 صفحه نیست.
- کاتالوگ فعلی: 108 کلید ابزار / 67 عملیات نوشتنی. ActionsToolProvider: 38 (29 read / 9 write)؛ SharedOperationsAction: 22 write؛ VerticalOperationsAction: 24 write؛ ProjectAccounting: 3 write؛ Manufacturing: 4 write؛ LoyaltyAction: 4 write؛ PayrollAction: 2 (1 read / 1 write)؛ providerهای read/navigation/form نیز در Action Catalog شمارش شده‌اند.
- برش‌های تکمیل‌شده: owner-scoped private finance reads؛ bounded business financial-account directory و create/update/activate-deactivate با approval و SHA-256 revision fingerprint؛ income/expense category read/create؛ budget read/create/status با جلوگیری از بازه‌های فعال هم‌پوشان؛ active workspace-member directory بدون contact data؛ branch-transfer status read-only؛ Payroll component directory بدون amounts/formulas؛ Restaurant dining-table update و available/out_of_service transition؛ Gaming station update و maintenance transition. Vertical records read اکنون selectorهای model-only برای area/table/station دارد و PromptComposer نحوه استفاده از آن‌ها و محدودیت default accessible branch را توضیح می‌دهد.
- مرزهای محافظت‌شده: personal-finance writes تا طراحی lifecycle مستقل owner-scope فعال نیستند؛ ledger posting/reversal، payments/refunds/settlement، tax/fiscal submission، حساسیت‌های payroll/HR، membership/security/credential تغییرات، branch transfer state transitions و hard-delete همچنان انسانی/دامنه‌محور باقی می‌مانند. هیچ hard-delete ابزارمحوری اضافه نشده است.
- فایل‌های اصلی تغییرکرده: ActionsToolProvider.php, VerticalOperationsActionToolProvider.php, VerticalOperationsReadToolProvider.php, PersonalFinancePageReadToolProvider.php, PayrollActionToolProvider.php, FinancialAccount.php, UpdateFinancialAccount.php, SetFinancialAccountStatus.php, تست‌های Feature در tests/Feature/Ai/Actions/, PromptComposer.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md و checkpointهای Flame.
- تست‌های افزوده/تغییریافته شامل private-finance page reads، financial-account directory/lifecycle، budget/category lifecycle، workspace member directory، branch transfer read، payroll component read، Restaurant/Gaming table/station lifecycle و PromptComposer guidance هستند.
- CI قبلی روی b30f838aef155b9b069d391e0be6e9a9e2eb34b5 قبل از اجرای تست‌ها به‌علت doubled namespace separators در فایل تست‌ها شکست خورد؛ import/namespaceهای هفت فایل تست اصلاح شدند. روی HEAD فعلی 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e: tests run 50209515570 pending، MySQL run 50209515536 pending، security audit 50209515597 pending؛ browser validation run 50209511393 روی SHA قبلی 68cd46432ccc76b6fa6fc49e605d9af37df3342f در حال اجراست. هنوز هیچ نتیجه‌ای را green یا تست نهایی محسوب نکن.
- تست محلی WAMP، browser RTL/responsive، full SQLite + MySQL 8.4، PHP syntax/static، frontend build/contracts و security regression نهایی باقی است. طبق درخواست مالک، اجرای کامل نهایی پس از تثبیت توسعه انجام شود؛ CI خودکار را مانیتور کن و هر شکست واقعی را اصلاح کن.
- اقدام بعدی: منتظر نتیجه exact-head CI؛ دریافت logهای شکست؛ اصلاح علت واقعی؛ سپس اجرای نهایی full test matrix و ثبت نتایج. PR همچنان Draft/unmerged بماند.

قواعد ثابت: main دست‌نخورده؛ development فقط خواندنی در این مأموریت feature؛ هیچ merge/rebase/cherry-pick بدون اجازه صریح؛ checkpoint بعد از هر tranche به‌روز شود.

## Flame continuation checkpoint — 2026-12-18 (latest)

- Working branch: `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint documentation: `e75240daddf821ed39c687ee0b7e9069f8e31b8a`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 is open, Draft, unmerged; head matches feature HEAD, base is development.
- Branch compare is diverged: 603 commits ahead / 436 behind; merge base remains main SHA `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase or cherry-pick; do not write to development or main.
- Catalog is now 110 source-level tool keys / 69 executable writes. VerticalOperationsActionToolProvider has 26 approved workflow writes. Page inventory is correct at 131 route-page modules plus one shared Payroll components module (132 TSX/JSX files total).
- Latest tranche: `restaurant.modifier_group.create` and `restaurant.modifier.create` added using RestaurantService domain methods and existing preview/approval/idempotency/audit lifecycle. Modifier group selection bounds and modifier active-group/decimal-price validations remain in the domain service. `vertical.records.read` now returns model-only `selector_id` / `group_selector_id` for modifier group/modifier selection. PromptComposer instructs the model to read the modifier group selector first and never show internal IDs.
- Tests added/extended in `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php` to verify preview does not mutate, approval before execution, read-back selectors, currency scope and replay safety. Full test execution is intentionally deferred until implementation is complete, per owner instruction.
- Files changed in latest tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`, `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, and checkpoint files.
- GitHub CI automatically triggered on exact HEAD `e75240d...`: tests run `50211149508` pending; MySQL `50211149244` in progress; browser validation `50211149254` in progress; security audit `50211149249` pending. A tests run `50211082363` on the immediately previous SHA was also in progress when last checked. Do not mark any of these green until completed.
- Outstanding work remains broad: continue page/domain reconciliation, add safe domain-backed read/write coverage, keep destructive/high-impact/financial/security actions human-gated, and finish the full SQLite + MySQL 8.4 + PHP/static + frontend + browser + security matrix only after development is complete. Local WAMP smoke test remains outstanding.
- Next action: continue auditing page-level operation families and add the next safe, bounded domain workflows; update this checkpoint after each tranche. Keep PR #166 Draft/unmerged.

## Latest restaurant modifier lifecycle — 2026-12-18

- Added `restaurant.menu_modifier.transition` for reversible modifier-group active/inactive and modifier available/unavailable transitions. It uses `RestaurantService::transitionMenuState`, requires restaurant.manage, exact selector/revision, preview/approval, trusted idempotency, domain locking and audit.
- The modifier group and modifier selectors are model-only; PromptComposer now directs the assistant to use `vertical.records.read` first and never expose internal selectors.
- Current catalog: 111 keys / 70 executable writes; VerticalOperationsActionToolProvider: 27 writes.
- Feature HEAD before checkpoint update: `2779335788d80dac2fed941260c8e7190e8f300d`. `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare: 613 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Test added to `VerticalOperationsActionToolProviderTest.php` for group/modifier creation, read selectors, approved deactivation/unavailability, currency scope and idempotent replay. Full tests remain deferred to the end.
- Exact-head CI for `2779335788...`: tests run `50211390400` pending, MySQL `50211390481` pending, browser validation `50211390458` queued. Runs for earlier SHAs were cancelled by newer pushes; none are final pass results.
- Latest touched files also include `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Next: continue auditing page-specific operation families and add safe domain-backed capabilities; retain all human-only risk gates. Run complete SQLite/MySQL 8.4, PHP/static, frontend and browser/security checks only after feature development is complete.

## Gaming tariff workflow tranche — 2026-12-18

- Added `gaming.tariff.update` and `gaming.tariff.status.set` through `GamingCenterService::updateTariff` / `setTariffStatus`. Only branch-owned tariffs are mutable; global Workspace tariffs are rejected by preview. Both require `gaming.manage`, exact selector/revision, preview, approval, idempotency, domain audit and currency revalidation.
- Gaming catalog read now exposes model-only tariff selector/revision/branch_id. Inactive tariffs are included only in management context so authorized managers can reactivate them; other readers continue to see active tariffs only.
- Added Feature test for create preview non-mutation, approved update, approved deactivation and inactive read-back. Test execution is deferred until the end of the development mission.
- Catalog is now 113 keys / 72 executable writes; VerticalOperationsActionToolProvider has 29 writes. Page inventory remains 131 route pages + one shared Payroll module.
- Feature HEAD before checkpoint documentation: `5c24dad2cae5d06bf241fd1f7effb494018e98e7`. development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare 626 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Exact-head CI for `07716075...` (before the test formatting commit): tests `50211726370` pending, MySQL `50211726403` queued, security `50211726442` queued. Browser validation `50211668957` was running on previous SHA `325c68b...`. These are not final test results.
- Files changed in this tranche: `GamingCenterService.php`, `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, action/operation/page coverage docs and checkpoints.
- Next: continue auditing the 131 route pages and available domain service methods, integrate only bounded reversible/approval-gated operations, and keep payment/settlement/session lifecycle/financial posting/security/destructive actions human-gated. Final SQLite/MySQL/PHP/static/frontend/browser/security matrix remains outstanding.

## Flame exact-head continuation — 2026-12-18

- Feature branch: `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint writes: `d536b1f307973e70110fdc902200ce9fbe5ad0ee`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare feature vs development: 676 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Reconciled catalog: **120 distinct tool keys / 75 executable writes**; `VerticalOperationsActionToolProvider` has 32 write definitions. Page inventory remains 131 route pages plus one shared Payroll module.
- Latest capabilities: Restaurant modifier group/modifier create; reversible category/item/modifier state transitions; attach active modifier groups to menu items; kitchen progression only submitted→confirmed→preparing→ready (no completion/cancellation). Gaming branch tariff update/status; bounded Gaming aggregate reports read (93-day cap, reports.view, finance totals gated by finance.view); Gaming pending reservation confirmation with compatible available station selector and server-side overlap/session/waitlist rechecks.
- Latest modified files include `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `GamingCenterService.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Tests added for Gaming reports aggregate/date bounds, reservation confirmation and station assignment, branch tariff update/deactivation/inactive read-back, Restaurant menu state transitions, modifier group creation/attachment and kitchen progression. Full tests remain intentionally deferred until implementation is complete.
- Exact-head CI for `d536b1f...`: tests run `50213115792` pending; browser validation `50213115734` in progress; security audit `50213115823` in progress; MySQL `50213115721` in progress. Prior SHA runs were cancelled by newer pushes; do not treat them as final pass results.
- Outstanding: continue audit across all page families and integrate safe domain-backed capabilities. Keep payment/settlement, session start/end, reservation cancellation/no-show, external effects, tax, payroll compensation, credentials/security, bulk data and destructive operations human-gated. Final SQLite + MySQL 8.4 + PHP/static + frontend + browser/security matrix remains outstanding.
- PR #166 remains Draft/unmerged; do not merge. main and development remain untouched.

## Exact-head handoff — 2026-12-18 (latest)

- Feature branch `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint writes: `49f08ea7065ccef90f6a44f4589e400fc212ca9f`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare: 705 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Catalog: **124 distinct tool keys / 79 executable writes**; `VerticalOperationsActionToolProvider` has 36 approved writes. Page inventory remains 131 route pages + one shared Payroll module.
- Latest added operations: Hospitality housekeeping task assignment by exact unique active branch-staff name (server resolves user ID); Gaming waitlist waiting→ready→assigned; Gaming reservation confirm/arrive (arrive only within scheduled window); Gaming aggregate reports read (93-day cap, reports.view, financial totals finance.view); Gaming branch tariff update/status; Restaurant menu state, modifier create/attach, and non-terminal kitchen order progression.
- Latest modified files: `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Feature tests added for housekeeping assignment, Gaming waitlist assignment, reservation confirm/arrival, aggregate reports, branch tariff update/status, Restaurant menu/modifier lifecycle and kitchen progression. Full tests remain deferred until implementation is complete.
- Exact-head CI for `49f08ea...`: tests run `50213802438` pending; MySQL `50213802501` queued; browser validation `50213802485` in progress; security audit `50213802450` pending. Previous SHA runs were cancelled by newer pushes; none are final verification.
- Remaining work: continue 131-page domain/route reconciliation, implement safe remaining reads and reversible operations where domain contracts support them, maintain human-only gates for payments/settlement, session lifecycle, cancellation/no-show, external effects, tax, payroll, credentials/security, bulk data and destructive operations. Final SQLite + MySQL 8.4 + PHP/static + frontend + browser/security matrix is still outstanding.
- PR #166 stays Draft/unmerged. Do not modify or merge `development` or `main`.

## Hospitality assignment continuation — 2026-12-18

- Feature HEAD before checkpoint writes: `88b820d8f5d0fa37945f65d5ed49ac9b1b524515`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 open Draft/unmerged. Feature compare 710 ahead / 436 behind, diverged; merge base main. No merge/rebase/cherry-pick.
- Catalog: 124 distinct tool keys / 79 writes; VerticalOperationsActionToolProvider 36 writes; page inventory 131 route pages + shared Payroll module.
- Added `hospitality.housekeeping.task.assign`: open task, expected revision, exact unique active branch-staff name; account ID is resolved server-side and never returned. Preview/approval/idempotency and domain membership revalidation remain in place. Task title is intentionally not exposed.
- Feature tests added for housekeeping assignment, Gaming waitlist readiness/assignment, reservation confirm/arrival, Gaming aggregate reports/date bounds, Gaming tariff update/status, Restaurant menu/modifier lifecycle and kitchen progression. Full tests are now being prepared for final verification; they have not been marked passed.
- Exact-head CI for `88b820d...`: tests `50213929548` pending; MySQL `50213929428` queued; browser validation `50213929436` in progress; security audit `50213929459` in progress. Previous security run `50213802450` passed on prior SHA `49f08ea...` only.
- Outstanding: final SQLite + MySQL 8.4, PHP syntax/static, frontend build/contracts, browser validation and security regression; inspect logs and fix any failures before declaring complete. Keep PR Draft/unmerged.

## Verification repair — 2026-12-18

- Feature HEAD before checkpoint writes: `e5b4419689a9500977eab5d3fe3ddd3da907cd34`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged; PR #166 open Draft/unmerged.
- Previous full SQLite suite `50213929548` failed before PHPUnit execution because `VerticalOperationsActionToolProvider.php` had malformed duplicated input-schema text appended after the class (`ParseError: Unmatched ']'`). The schema block was reconstructed inside `inputSchema`, the duplicate waitlist schema removed, and the malformed tail removed. This is a verified source-level correction, not yet a passing test result.
- Current exact-head CI for `e5b4419...`: tests run `50214639980` pending; MySQL `50214639977` in progress; browser validation `50214640004` in progress; security audit `50214639966` queued. Older successful security run `50214579553` was on prior SHA `72e14bf...`, not exact current HEAD.
- Catalog: 124 distinct keys / 79 writes; VerticalOperationsActionToolProvider 36 writes. Latest tests cover all recent Restaurant, Gaming and Hospitality operations; full matrix remains outstanding.
- Next: inspect exact-head CI results, fix any failures, then rerun full SQLite/MySQL/PHP/static/frontend/browser/security checks until exact source code passes. Keep PR Draft/unmerged and do not touch development/main.


## Flame continuation and verification repair — 2026-12-18

- Working branch: `feature/flame-full-application-intelligence`. Latest feature HEAD at this checkpoint entry: `dcdc40b238478d7c8e12a9bc299e185ce10991c4`.
- Protected refs rechecked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 remains open, Draft, unmerged, target `development`. Never merge/rebase/cherry-pick or write to development/main without explicit owner approval.
- Feature vs development remains diverged: 733 commits ahead / 436 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not treat this branch as merge-ready.
- Verified inventory: 131 route/page modules are mapped to route/controller/operation families; this is not full service-level coverage or AI enablement for every operation. Action catalog is 123 model-facing keys, 78 approval-gated business writes, 35 vertical write definitions, plus one temporary form-draft capability (not a business write). Per-user tools remain filtered by profile, tenant, branch and permission.
- Latest code fix: `hospitality.rate.create` had a registered action but no matching input schema, which caused the vertical write catalog construction to fail. The schema was restored and a regression test added to validate that every registered vertical write has a strict object schema, disallows extra properties and declares required/properties fields.
- Latest execution fix: `VerticalOperationsActionToolProvider::execute()` now retains the trusted Tenant object when destructuring workspace scope. This fixes three execution paths that referenced Tenant while creating approved previews/results (housekeeping assignment, modifier-group attachment and branch tariff status). No authorization gates were relaxed.
- Latest test corrections: Gaming waitlist transition fixtures now include the required expected status and only schema-allowed fields; gaming read test accounts for the separately permission-gated aggregate report; branch-transfer fixture explicitly creates its branch; Restaurant dining-table event test distinguishes `dining_table_updated` from `dining_table` events.
- Changed files in this tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`; `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`; `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`; `tests/Feature/Ai/Actions/BranchTransferReadToolTest.php`; `docs/flame/ACTION_CATALOG.md`; `docs/flame/OPERATION_COVERAGE_MATRIX.md`; `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; Flame checkpoints.
- Prior exact-head full SQLite run `50215495893` on code SHA `96a65bce94cdf0ee1797e1ac5a71ed9ce09bbe5a` completed failed: 1,308 tests, 11,842 assertions, 7 errors, 2 failures and 13 skipped. Failures identified: dropped Tenant context in execution; required expected-status mismatch for gaming waitlist; missing branch in branch-transfer fixture; outdated gaming tool count; event type count expectation. These have been addressed in the current branch; revalidation is running.
- Current full tests run `50216330720` on exact code/test SHA `dcdc40b238478d7c8e12a9bc299e185ce10991c4`: in progress (quality job; PHPUnit stage not yet reported at checkpoint time).
- Current MySQL run `50216330754` on the same SHA: in progress. Container setup, PHP installation and MySQL 8.4 migrations completed; full Laravel suite is running; migration rollback/reapply remains after suite.
- Current dependency security audit `50216330736` on the same SHA: **success**.
- Browser workflow `50216316629` is running on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`. A source comparison confirms there are no `app/` changes between that SHA and current code/test SHA `dcdc40b...`; only the three test files changed afterward. Browser/Vite and Laravel fixture setup completed; browser/accessibility tests are running. Record its result separately from exact-commit CI.
- No exact-HEAD full test or MySQL result is green yet. Browser, security and static/build signals must not be conflated. Local WAMP smoke test remains outstanding.
- Remaining work: finish exact-SHA SQLite tests, MySQL 8.4 full suite and migration rollback/reapply; inspect and repair any real failures; verify PHP/static/frontend contracts and browser/API lifecycle; continue service-level coverage across the 131-page inventory; export a runtime `php artisan route:list` inventory; then perform the final validation matrix. Keep payments/settlement, hotel check-in/out/refunds, gaming session lifecycle, cancellation/no-show, external effects, credentials/security, public publishing, payroll/HR-sensitive data, bulk operations and hard-delete under human/domain-specific gates. No generic SQL/shell or unrestricted CRUD action.
- Next action: inspect run `50216330720` and `50216330754` until completion; correct any failing test or domain issue and rerun against the new exact head. Then continue the next bounded domain-coverage tranche. PR #166 stays Draft/unmerged.


## Verification update — 2026-12-18 (run 50216958123)

- Tested source/test SHA: `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.
- Full SQLite PHPUnit suite: **success** (all 1,308 tests completed without the two previous waitlist fixture errors). SQLite purchase-receipt integrity tests: **success**. SQLite workflow regression suite is still running; migration rollback/reapply, static quality, OpenAPI lint, frontend contract/build and loyalty regression remain pending at this checkpoint timestamp.
- Security dependency audit run `50216958062`: **success** on the same SHA.
- MySQL 8.4 run `50216958125`: setup and application install succeeded; migrations and complete Laravel suite are in progress. No MySQL pass is claimed yet.
- Browser/accessibility/API/action/form lifecycle run `50216316629`: **success** on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`; diff comparison confirms no `app/` code changes between that and `eafd1105...`, only test-file changes.
- The two SQLite errors from prior run `50216330720` were fixed in commit `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: the generic catalog-preview test no longer uses a fabricated gaming waitlist ID; the foreign-branch gaming waitlist test now expects rejection during preview, where the provider correctly verifies branch/revision/status before persisting a preview. The service guard was not relaxed.
- Next: wait for all remaining exact run `50216958123` steps and MySQL run `50216958125`; fix any actual failures and rerun. Branch remains not merge-ready until all required validation and gap work are completed.


## Static-format repair and new exact-head CI — 2026-12-18

- Run `50216958123` on SHA `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: full SQLite PHPUnit suite **success**; receipt integrity and workflow regression suite **success**; SQLite migration rollback/reapply **success**. The job then failed at changed-file Pint because the latest test file needed ordered imports, Carbon/provider aliases and method spacing. The failure was formatting-only; frontend/static checks after that step did not run.
- Formatting was corrected in commit `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd` (same test logic, imports/aliases and spacing only).
- New exact-head CI on `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd`: tests run `50217376219` in progress; security run `50217376105` queued; MySQL 8.4 run `50217376216` pending. Prior security run `50216958062` on eafd was successful.
- MySQL run `50216958125` for eafd had reached the full Laravel suite; it is superseded by the exact-head 98ee run and is not final validation.
- The 131-page inventory and 123-key catalog are documented; all 131 routes/page modules are mapped to route/controller/operation families but many are partial, human-only or not yet service-tested. Personal Finance private writes remain unavailable: current private-scope tools are read-only; any write support needs a distinct owner-scoped approval lifecycle and must not weaken workspace permission guards. Ledger postings/reversals remain human-controlled.
- Next: verify current Pint pass, SQLite migrations/frontend checks, new MySQL 8.4 suite and final browser/API validation on unchanged app source; then continue service-level coverage with the next low-risk domain tranche. No merge.


## Store variant lifecycle tranche — 2026-12-18

- Code revision under test: `9e7e320810cf2646363cd70a3097b2b7faf6b35d`. Documentation-only follow-up commits advanced branch HEAD to `d756a0711782de34ce05c6f2d938a6ae12d6c425`; they do not change app/test source. Latest branch HEAD and the PR head were rechecked.
- Added three approval-gated Store tools in `ActionsToolProvider`: `store.variant.create`, `store.variant.update`, and `store.variant.status.set`. They delegate to existing `StoreCatalogExtensionService` methods and are gated by `operations.manage`, active `commercial.retail` profile, current Tenant/Workspace context, preview, explicit approval, server-derived idempotency and expected revision for update/status.
- Creation requires an active base product and relies on server-generated SKU. Update changes only variant name/barcode/bounded attributes and preserves domain rules for operational history. Status is reversible active/inactive. Output is allowlisted to variant identity, SKU/barcode, attributes, status and revision; no stock balances, movements, price lists, finance data or hard delete.
- Added regression test `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`: preview non-mutation, create/approve/execute/replay, update with revision, reversible status transition and replay, output minimization, no delete tool, and non-member denial.
- Added database safeguard to ensure parent-name + variant-label does not exceed the 180-character persisted name limit; the provider validates during preview and domain service rechecks during execution.
- Docs updated: `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, `docs/flame/ROUTE_CATALOG.md`. Current source inventory is 126 model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 vertical write tools; one form draft remains non-business.
- CI for tested code SHA `9e7e320...`: browser/API workflow `50218881347` **success**; security audit `50218881355` **success**. SQLite workflow `50218881305`: full PHPUnit **success**, purchase-receipt integrity **success**, workflow regression **in progress**; migration rollback/reapply and frontend/static/OpenAPI/build steps pending. MySQL 8.4 workflow `50218881366`: setup and migrations **success**, complete Laravel suite **in progress**, rollback/reapply pending. Do not mark the new Store tranche fully verified until both workflows finish.
- Previous pre-Store baseline code SHA `fb641d97527c0f5ec456ad01b9d90b652ec92653` was green for SQLite, frontend/static/TypeScript/OpenAPI, browser/API and security; MySQL 8.4 validated the matching PHP code revision `98ee06cd...` (the subsequent fb641 delta was only TypeScript interface typing).
- Protected branch checks: `development` remains `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged, base `development`. Never merge without explicit permission.
- Remaining gaps: all 131 page modules are mapped to route/controller/operation families but many are not service-level covered or AI-enabled; personal finance writes remain unavailable pending a separate owner-scoped lifecycle; Store order/customer full details, pricing, reservations, POS settlement and financial operations stay restricted. Runtime route:list export and final exact-head validation remain outstanding.
- Next: finish run `50218881305` and MySQL run `50218881366`; fix any actual failures and repeat exact-head CI. Then continue the next bounded module tranche with service-level authorization/privacy/revision/idempotency tests. Do not merge.


## Store profile discovery guard and exact-head rerun — 2026-12-18

- Latest code commit: `0328bdb8316baf70e33794f1ac34082f3ecb23de`. Documentation follow-up commits after that code commit: `9c9c455907bc198dac355f95e55555b1bc1f4dc6` (Action Catalog), `f27c1e0096d6289f782e7f903762615714770d25` (Operation Matrix), `07beb8bb1c344c9875952d80e35e74dca0a03aff` (Page Inventory), `a12071dce9eabc1d40679f3835127e41da08f6c6` (Route Catalog).
- Added contextual profile filter to `ActionsToolProvider::definitions($trustedContext)`: all nine Store-specific tools (catalog, inventory, order reads, reference data, variants and variant writes) are removed from the model's available tool list unless `WorkspaceProfileAccess::assertSupportsModule($workspace, 'store')` succeeds for the active Workspace + Tenant + subscription. The same guard still remains on preview and execute; permissions and domain methods are unchanged. This avoids advertising irrelevant Store tools to non-Store profiles.
- Added `test_store_variant_tools_are_hidden_from_non_store_workspace_profiles` using `commercial.restaurant`, and retained the non-member denial test. An extra unrelated positive tool assertion was deliberately removed to keep the regression focused on Store visibility.
- Store variant actions remain: create under active parent with server-generated SKU; update name/barcode/bounded attributes with revision; reversible active/inactive status with revision. Each operation uses `operations.manage`, Store profile, non-mutating preview, explicit approval, server-derived idempotency, domain audit. No hard-delete, balance, movement, price-list or finance output.
- Changed files in current Store tranche: `app/Ai/Actions/Providers/ActionsToolProvider.php`; `app/Services/Operations/StoreCatalogExtensionService.php`; `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`; docs `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, `ROUTE_CATALOG.md`; plus the three checkpoint files.
- CI for Store PHP/test source SHA `9e7e320810cf2646363cd70a3097b2b7faf6b35d`: full SQLite PHPUnit, receipt integrity and workflow regression passed but the job failed at Pint formatting on `ActionsToolProvider.php`; corrected import order/DocBlocks and formatting in `f6c37a3f61290de86ff64ddd3bf5e60cffe5f1c8`. MySQL 8.4 run `50218881366`, browser/API run `50218881347`, and dependency security run `50218881355` all succeeded on the prior Store code revision.
- Profile filter code commit `67db33f6ff444efebdeef352d64c0f9801a3681a`; profile regression tests `c0ea72a61017e3bf51d9c28280463708374c5523` and `291ab0d544780f6e93387a4e54f035324f2d0969`; Store allowlist formatting commit `0328bdb8316baf70e33794f1ac34082f3ecb23de`.
- Fresh exact-code-head CI for `0328bdb...`: tests `50220214697`, MySQL 8.4 `50220214734`, browser validation `50220214732`, dependency security `50220214793`. All were queued/pending at the most recent poll; no green claim is made for this exact head yet. Earlier tests `50220081297` and MySQL `50220081302` for pre-format-filter commit `291ab0d...` were still in progress at last poll; security `50220081289` succeeded. Browser run `50220056337` for source commit `67db33f...` was still running. Continue polling the newest exact-head CI and inspect failure logs before changes.
- Source inventory after Store tranche: 126 distinct model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 profile-scoped vertical write tools; one form-draft capability is not a business write. All 131 pages are mapped to route/controller/operation families, but this is not complete service-level test coverage or AI enablement for every operation.
- Protected branch refs last checked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. PR #166 is OPEN / Draft / unmerged, target `development`. Never merge without explicit permission.
- Next: confirm Pint and `StoreVariantActionToolTest` on exact SHA `0328bdb...`; wait for full SQLite and MySQL 8.4 suites, migration rollback/reapply, frontend/type checks, browser/API and security. Fix any actual failure and rerun. Then continue the next bounded module capability tranche. Personal Finance private writes, settlement, destructive operations, external side effects, customer PII and sensitive security/HR actions remain restricted pending dedicated authorization and audit designs.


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


## Flame continuation — API token status and duplicate tool-key correction — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`. Code/documentation head immediately before this checkpoint update: `bafcef7e25f624a13cb545e2b7ce1909d84dbdcf`.
- PR #166 remains OPEN / Draft / unmerged. Its base is `development`; current head before this checkpoint was `bafcef7e25f624a13cb545e2b7ce1909d84dbdcf`. Do not merge it.
- Branch comparison immediately before this checkpoint: diverged, 899 commits ahead / 560 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`; `development` head `42666bfca6e11ae7452a7dbaeac2399ff6c994f6`. The current `main` baseline is still `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to `development` or `main`; no merge, rebase or cherry-pick was performed.
- Flame inventory after this tranche: **148 distinct registered model-facing tool keys** and **94 approval-gated business writes**. The increase from 147 is one read-only API-token lifecycle summary. The 131-page/module inventory remains a traceability baseline, not a claim that every route or page is fully operational.
- Completed API-token read capability: registered `integrations.api_tokens.status.summary.read` in `ActionsServiceProvider`, backed by the already-existing `ApiTokenService::assistantStatusSummary`. It is restricted to an active business Workspace, owner/admin roles and `operations.view`. Only aggregate lifecycle counts are returned. Token names, prefixes, scopes, one-time secrets, hashes, IDs and creator details are excluded. Issuing, revealing, rotating and revoking credentials remain user-controlled.
- Added regression coverage in `tests/Feature/Ai/Actions/WorkspaceApiTokenStatusReadToolTest.php` for lifecycle counts, 30-day windows, secret/identifier exclusion, outsider denial, manager role filtering, and refusal to execute writes. Added prompt guidance and unit assertions in `PromptComposer.php` and `PromptComposerVerticalGuidanceTest.php`.
- Corrected an independent catalog blocker: `ActionsToolProvider::definitions()` contained two definitions for `projects.progress.report.details.read`. The obsolete second schema described a nested report object that did not match `ProjectAccountingService::assistantProgressReportDetails()`; removed that duplicate and kept the flat schema matching the service result. Added a registry-wide unique-key regression assertion to the API-token status feature test. This fixes the duplicate-key root cause seen in the earlier CI logs, but the fix is **not yet confirmed by a new CI run**.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md` to record the API-token summary and the 148/94 inventory.
- Files changed in this continuation:
  - `app/Ai/Actions/ActionsServiceProvider.php`
  - `app/Ai/Actions/Providers/ActionsToolProvider.php`
  - `app/Ai/Core/Orchestration/PromptComposer.php`
  - `tests/Feature/Ai/Actions/WorkspaceApiTokenStatusReadToolTest.php` (new)
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
  - `docs/flame/ACTION_CATALOG.md`
  - `docs/flame/OPERATION_COVERAGE_MATRIX.md`
  - `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- CI evidence on the previous code head `9aabc2b19ec48cb1cfe3be389d991417dc9a1834` (before the duplicate schema removal):
  - Security audit run `50397350119`: **success**.
  - SQLite full suite run `50397350128`: **failure**, 1,348 tests, 11,161 assertions, 104 errors, 31 failures, 13 skipped. Logs repeatedly identify `Duplicate AI tool key [projects.progress.report.details.read]`; do not count this as a pass.
  - Browser validation run `50397350098`: **failure** at the real action/form preview-to-approval lifecycle, timing out waiting for the operation preview region. The same run's setup, browser/accessibility checks and browser-to-Laravel API validation completed successfully; request logs show the duplicate tool-key exception as the cause of the failed lifecycle.
  - MySQL 8.4 run `50397350123`: initial migrations succeeded; the full suite was cancelled; rollback of the latest three migrations succeeded; reapplying migrations then failed in `2026_12_16_230000_add_standard_measurement_units` with `Unable to seed standard unit SYS-AREA-M2 for workspace 2`. This is a separate migration idempotency/data-preservation issue and remains open.
- No workflow run or combined status is currently returned for the latest code head `bafcef7e25f624a13cb545e2b7ce1909d84dbdcf`. The local execution environment has no Composer executable and cannot reach GitHub over the network, so no local PHP/JS suite is claimed as executed. All new tests remain pending remote validation.
- Next actions:
  1. Obtain fresh CI results for the latest code head; specifically run the new API-token status test, PromptComposer guidance test, core AI action/form tests and full SQLite suite.
  2. Verify browser approval lifecycle again after duplicate-key removal.
  3. Investigate and repair the MySQL migration rollback/reapply failure without deleting historical unit rows or breaking references; add rollback/reapply coverage.
  4. Continue remaining safe page/domain coverage, then run consolidated SQLite/MySQL tests, static checks, frontend build, browser/API/accessibility checks and security audit.
  5. Keep payment/settlement, external message sending, tax submission, credential writes, destructive/bulk operations and sensitive HR data behind explicit human-controlled flows.
- Branch safety: all changes in this continuation target only `feature/flame-full-application-intelligence`. Keep `main` and `development` untouched. Do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Hospitality and Restaurant operational aggregate reports — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Branch head immediately before this checkpoint update: `16489c40da191828d17f580ac5943120ee93d4d5`.
- PR #166 remains OPEN / Draft / unmerged. Do not merge it.
- Branch comparison immediately before this checkpoint: diverged, 973 commits ahead / 631 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`; `development` head `a372b998118dc2ad8f7fea869e4653ab6d45b693`. `main` is still at the merge-base baseline `0339f608ea3055254128e7008210a1311838a14d`; comparison showed the feature branch ahead 973 / behind 0 relative to main. No changes were made to `development` or `main`; no merge, rebase or cherry-pick was performed.
- Flame inventory after adding the two aggregate report tools: **154 distinct source-level model-facing keys**, **94 approval-gated business writes**, **131 audited page modules**. These counts describe the source inventory, not per-user availability or complete CRUD coverage.
- Added `hospitality.reports.read` in `VerticalOperationsReadToolProvider`, backed by `HospitalityService::reportData`. The provider exposes it only for an active Hospitality profile/branch when the current active Workspace role has `reports.view`; the domain service independently rechecks active membership, branch access and that permission. The required strict inclusive date-only range is non-reversed and no longer than 93 days. Output contains only room operational-status counts, reservation-status counts, actual check-in/check-out counts and housekeeping task-status counts. Guest identities/contacts, private notes, room numbers, reservation IDs, folio/deposit amounts and payment records are excluded.
- Added `restaurant.reports.read` in `VerticalOperationsReadToolProvider`, backed by `RestaurantService::reportData`. It independently rechecks active Workspace membership, branch access and `reports.view`, and accepts a strict inclusive range up to 93 days. It returns order counts by status/channel, reservation counts by status, waitlist counts by status and a clearly-labelled current table-status snapshot. Guest identities/contacts, private notes, order contents, bills, settlement and payment records are excluded.
- Added three feature tests in `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`: populated Hotel report output and privacy/93-day bound; populated Restaurant report output and privacy/93-day bound; and report-tool filtering for a non-report-authorized member. Broad word-based forbidden checks were tightened so the tests check actual sensitive values and data keys rather than harmless explanatory privacy text.
- Added model guidance and unit assertions in `app/Ai/Core/Orchestration/PromptComposer.php` and `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. The assistant is instructed to use the reports only when present in the current catalog, respect exact branch/date scope, limit to 93 days and not infer financial or guest-level facts.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md` for both reports and the 154/94 inventory.
- Files changed in this tranche:
  - `app/Services/Hospitality/HospitalityService.php`
  - `app/Services/Restaurant/RestaurantService.php`
  - `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
  - `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
  - `app/Ai/Core/Orchestration/PromptComposer.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
  - `docs/flame/ACTION_CATALOG.md`
  - `docs/flame/OPERATION_COVERAGE_MATRIX.md`
  - `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- Baseline CI already completed successfully on the immediately preceding capability head `b24218986b6094ec5d177adea50a2352ebb5bb67` (which includes API token status, duplicate-key correction, Hotel/Restaurant/Gaming availability, 152 tools / 94 writes):
  - SQLite full suite, purchase receipt integrity, workflow regression, migration rollback/reapply, Static Quality, OpenAPI lint, frontend contract tests and frontend build: **success**.
  - MySQL 8.4 full Laravel suite and migration rollback/reapply: **success**.
  - Security Audit: **success**.
  - Browser validation after availability changes: **success** (Wayfinder, browser/accessibility, browser-to-Laravel API and approval lifecycle).
- The two report services, provider wiring, model guidance, report feature tests and documentation were added after that validated baseline. Their exact-head SQLite/MySQL/Static Quality/Security results are **pending** and must not be inferred from the previous CI. The runtime environment used for this task does not provide a local Composer execution path; no local PHPUnit/TypeScript result is claimed.
- Next actions:
  1. Run fresh CI on the report tranche head: SQLite full suite, MySQL 8.4 full suite and migration rollback/reapply, Static Quality, OpenAPI lint, frontend contract/build and Security Audit.
  2. Fix any report fixture/schema or role/branch regression surfaced by those exact-head tests; do not broaden report output to personal or financial details.
  3. Continue auditing safe missing page/domain capability families, prioritizing real domain-service reads/writes with preview/approval/idempotency and tests; keep billing, settlement, payment, guest/player PII, payroll-sensitive records, credentials, tax submission and external side effects human-controlled.
  4. Keep final validation on the exact final feature head and record all results here. Do not merge PR #166 or reconcile its divergence automatically.
- Branch safety: all changes in this tranche target only `feature/flame-full-application-intelligence`. Keep `main` and `development` untouched. Do not merge PR #166.


## Flame report permission defense-in-depth test — 2026-12-18

- Latest code/test head before this checkpoint update: `dc0fd20a32b1fb139eefa0381956d527dbadca1b`.
- Added direct domain-service denial assertions to `test_hospitality_and_restaurant_reports_are_not_exposed_without_reports_permission`. In addition to verifying that a member without `reports.view` never receives either report tool in the model catalog, the test now directly invokes `HospitalityService::reportData` and `RestaurantService::reportData` and requires both to throw `AuthorizationException`. This verifies the domain service is not relying on the model-facing catalog filter for authorization.
- Report output tests were narrowed to sensitive values and actual data keys; generic words such as “payment”, “contact”, “folio” and “settlement” were removed from forbidden-string checks because those terms also appear in explanatory privacy notices and do not indicate leaked records.
- Current inventory remains **154 model-facing source keys / 94 approval-gated business writes / 131 page modules**. PR #166 remains OPEN / Draft / unmerged.
- Exact-head CI for `dc0fd20a32b1fb139eefa0381956d527dbadca1b`: Security Audit was reported successful. SQLite and MySQL workflow results were not confirmed from the latest polling response when this checkpoint was written; they remain **pending/unverified** for the report tranche. Do not copy the previously green baseline results from `b24218986b6094ec5d177adea50a2352ebb5bb67` as proof that the new report tools passed.
- Next: obtain exact-head SQLite full-suite, MySQL 8.4 full-suite/migration rollback-reapply, Static Quality, OpenAPI/frontend and browser results; fix any issues on this feature branch; then continue auditing remaining page capability gaps. Preserve report privacy and the human approval boundaries.
- Branch safety unchanged: only `feature/flame-full-application-intelligence` is in scope. Do not modify `main` or `development`, and do not merge PR #166.


## Flame continuation — Manufacturing employee and cost detail — 2026-12-18

- Feature branch: `feature/flame-full-application-intelligence`. Code/test commits: `fe96e0539a3b1dd86c18eba505fb2c6d5795f298` and `55e2fa0ee31d76fc07f6740dc1eabf8ab39aca55`. The branch also received concurrent Store-report and branch-report work; those changes were preserved. Current source head when this checkpoint was prepared: `e433ccbde80fc1af7cde4e19194a89909f557b81`.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; `development` at `a3a2691f2adeec31faef0f23136e15e65030bed2`. No changes were made to either branch. No merge, rebase or cherry-pick was performed.
- Expanded `manufacturing.order.details.read` in `app/Ai/Actions/Providers/ActionsToolProvider.php`. The base tool still requires `manufacturing.view`. An optional `employees` section now requires `PayrollAuthorization::assertBranchAccess(..., 'payroll.view', order.branch_id)` and returns eligible operator names plus bounded operation time summaries. An optional `financial` section is included only when the existing ManufacturingService confirms `finance.view`; it returns direct-cost totals/by-type/entries, planned and actual conversion costs, variance, WIP debit/credit/balance and bounded WIP entry unit-cost/value/reversal details.
- Output is a strict allowlist capped at 100 employee/time-log/cost/WIP rows. Private time-log notes, contact information, user IDs, account selectors, source IDs, ledger links and raw service payloads are not included. Field-level visibility does not grant any write permission.
- Added regression fixtures/assertions in `tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php`: owner with Payroll/Finance access gets the authorized name/time/cost/WIP fields; ordinary Workspace member gets neither optional section; time-log note and raw source/ledger identifiers are absent.
- Updated `PromptComposer.php`, `PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md` so tool discovery, model guidance and page inventory agree.
- Concurrent database reliability fix preserved: commit `bd71c9abd3b4970c095f89c832b3e6ac486e7813` makes the inventory-valuation/WIP migration retry-safe by checking for already-added columns/table before creation and dropping only present columns on rollback. Commit `e433ccbde80fc1af7cde4e19194a89909f557b81` formats that migration; both remain in branch history.
- Exact-head CI observed on `e433ccbde80fc1af7cde4e19194a89909f557b81`: tests run `50411898683` pending; MySQL 8.4 run `50411898685` in progress; Security Audit `50411899109` in progress. These are not passes yet. Previous workflow runs were cancelled when later commits superseded them; cancellation is not a pass/failure. Browser validation run `50411868014` was on an earlier head and is not exact-head evidence.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not mark the manufacturing changes verified until the exact current-head test, MySQL/migration rollback-reapply, browser/API/accessibility, static-quality and Security Audit results are reviewed.
- Next: inspect the latest workflow job logs and fix any failures on this feature branch; then continue detailed, permission-aware reads across Payroll/HR (including compensation only with `payroll.compensation.view`), Finance, Projects, Growth/Admin, Store and remaining vertical pages. Keep payments/settlement, external effects, credential/security changes, destructive actions and legally binding approvals on their existing explicit approval/human-controlled lifecycle.
- Branch safety: keep `main` and `development` unchanged. Do not merge PR #166 or reconcile branch divergence automatically.


## Flame continuation — branch/store/manufacturing aggregate reports and CI corrections — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Latest code/test head immediately before this checkpoint update: `b1dde61688547aa29a8c2b007f86937b4232e30a`.
- PR #166 remains OPEN / Draft / unmerged. It is not ready to merge. Branch comparison immediately before this checkpoint: diverged, 1,027 commits ahead / 644 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`; `development` head `6c7131bd42d9c79f3080024317c34171805ac35c`. Do not rebase, merge, cherry-pick or reconcile this divergence automatically.
- No changes were made to `main` or `development`. Their refs were not updated by this work.
- Current documented inventory: **157 distinct source-level model-facing tool keys**, **94 approval-gated business writes**, **131 audited page modules**. These counts describe the source inventory, not per-user availability or full CRUD completion on every page. The default catalog capacity remains 192 definitions.
- Newly delivered read capabilities in this continuation:
  - `integrations.api_tokens.status.summary.read`: aggregate lifecycle counts only, owner/admin and operations.view; no token names, prefixes, scopes, one-time secrets, hashes, IDs or creator details. Credential issue/reveal/rotate/revoke remain human-controlled.
  - `workspace.branch.reports.read`: uses `BuildOrganizationBranchReport`, caps reports at 93 days / 50 branches, respects report-viewer, organization-manager and assigned branch-manager scope, and includes financial aggregates only where the domain service confirms finance.view. No branch PII, contact/address details, transaction rows or internal IDs.
  - `store.reports.read`: uses `BuildVerticalOperationalReport::execute('store', ...)`, requires a Store-supported Workspace profile and authorized report/operations/branch-manager scope, caps the range at 93 days, and emits four metrics, up to 31 daily sales counts and up to eight top-selling product aggregates. Financial totals require domain-confirmed finance.view/finance.manage. The figure is gross posted sales; returns are not deducted, and must not be called net sales. No order rows, customer PII or payment details.
  - `manufacturing.dashboard.summary.read`: uses `ManufacturingService::pageData` and returns schedule counts, up to 20 authorized work-center aggregates and a 14-day aggregate capacity forecast. Optional conversion costs appear only when the service confirms finance.view. Production-order rows, employee identities/time logs, BOM component rows, account IDs, WIP ledger rows and internal selectors are excluded.
- PromptComposer guidance and prompt regression assertions were updated for branch reports, Store reports and manufacturing summary; model guidance explicitly distinguishes gross Store sales from net sales and avoids treating capacity as a production completion guarantee.
- The manufacturing dashboard has regression tests for bounded output, manufacturing.view eligibility, and omission of conversion-cost amounts for a member without finance.view. The Store report denial test was corrected: built-in `member` legitimately has operations.view, so the prior assertion that it must be denied was invalid. The test now uses a user without active Tenant/Workspace membership and asserts fail-closed behavior.
- Registry integrity correction retained: the duplicate `projects.progress.report.details.read` schema was removed, leaving one nested schema matching `ProjectAccountingService::assistantProgressReportDetails`; a unique-key regression assertion remains.
- MySQL migration recovery correction retained: `database/migrations/2026_12_06_090000_add_inventory_valuation_and_manufacturing_wip_ledger.php` now guards already-existing columns/table before adding schema and drops only columns that exist during rollback. This is intended to tolerate interrupted non-transactional MySQL DDL without overwriting existing valuation data.
- Files changed in the latest continuation include:
  - `app/Ai/Actions/Providers/ActionsToolProvider.php`
  - `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
  - `app/Ai/Actions/ActionsServiceProvider.php` (superseded standalone branch reader registration removed)
  - `app/Ai/Core/Orchestration/PromptComposer.php`
  - `database/migrations/2026_12_06_090000_add_inventory_valuation_and_manufacturing_wip_ledger.php`
  - `tests/Feature/Ai/Actions/WorkspaceApiTokenStatusReadToolTest.php`
  - `tests/Feature/Ai/Actions/WorkspaceBranchReportReadToolTest.php`
  - `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
  - `tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
  - `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
  - This checkpoint.
- CI evidence and limitations:
  - An earlier SQLite full-suite run on code head `fbb7e82c1cd64ead2ecc6b79b07686ccfe2a8f70` completed 1,368 tests / 12,885 assertions / 13 skipped, with one failure caused by the incorrect Store test assumption about the built-in member role. The test was corrected to use an outsider lacking active Tenant/Workspace membership. This earlier run is not a pass.
  - Security Audit run `50412742983` completed **successfully** on the prior code head `29965edfce40858e321d29467edfc25f04f3a53a`; it is not exact-head evidence for `b1dde616...`.
  - MySQL 8.4 run `50412102213` on an earlier head completed initial migrations and the targeted migration rollback/reapply step successfully; the full suite was cancelled/superseded, not passed.
  - Exact current-head workflows for `b1dde616...`: tests `50412913907` pending; MySQL `50412913873` queued; security audit `50412913925` queued at last poll. No result from those runs is counted as a pass yet.
  - The earlier browser validation run failed before the duplicate tool key was fixed; it must be rerun on a later exact head to confirm real preview/approval lifecycle and accessibility behavior.
  - Local PHPUnit/PHP/Composer execution was not performed in this GitHub editing session; do not claim local tests passed.
- Next:
  1. Poll the exact-head runs `50412913907`, `50412913873`, `50412913925` and inspect logs for any failure. A new code commit may supersede them; always query the current PR head first.
  2. Confirm Store outsider test, all three manufacturing dashboard tests, prompt guidance tests, full SQLite suite, MySQL 8.4 suite and rollback/reapply, frontend build/static quality, and browser/API/accessibility.
  3. Continue the page-by-page gap audit, prioritizing safe domain-backed aggregate/read tools. Keep payment/settlement, real external sends, tax submissions, credential/security mutations, destructive/bulk actions and sensitive HR writes behind their existing human-controlled and explicit approval boundaries.
- Safety/branch invariants: work only on `feature/flame-full-application-intelligence` for this explicit task; do not modify `main` or `development`; do not merge PR #166 or reconcile the branch divergence without explicit permission.


## Flame continuation — Payroll employee, compensation and payslip reads — 2026-12-19

- Work continued only on `feature/flame-full-application-intelligence`. Source head when this checkpoint was prepared: `6a5e3727fcf87d41e98c7934e2acecd92b4cfc2b`. PR #166 remains OPEN / Draft / unmerged against `development`.
- Branch refs observed: `main` `0339f608ea3055254128e7008210a1311838a14d`; `development` `0e967a73e2824b18cb5230a17a7e052abdbbc73f`. Neither branch was changed by this continuation. No merge, rebase or cherry-pick was performed.
- Existing Manufacturing employee/time/cost reads and Store/branch/Growth additions from earlier checkpoint entries were preserved.
- Added `workspace.payroll.employees.read` in `PayrollActionToolProvider`: returns up to 100 employee codes/names/status/hire/termination dates and branch/cost-center labels, using `payroll.view` plus exact Tenant/Workspace and PayrollAuthorization branch scope.
- Added `workspace.payroll.employee.details.read`: exact employee-code lookup returns bounded contract/job/date/status data. It conditionally appends per-contract salary/currency/pay frequency/weekly hours only after a separate `payroll.compensation.view` check, and appends contact/birth-date/has-identity-number fields only after a separate `payroll.manage` check. A full national identity number, fingerprint and internal database IDs are never returned.
- Added `workspace.payroll.employee.slips.read`: requires `payroll.compensation.view`, returns at most 20 slips from calculated/approved/posted/locked runs, preserving each currency and lifecycle status. It exposes original and effective totals after posted correction lines, bounded earning/deduction lines, and aggregate attendance/leave/overtime minutes. It excludes calculation snapshots/hashes, correction reasons, time-entry notes, employee contact/identity data, journal/ledger IDs and internal row IDs.
- The payslip effective-net computation applies posted earning adjustments as additions and posted deduction/tax/employee-insurance adjustments as subtractions; employer insurance changes the employer-cost total but not employee net pay. No unlike currencies are aggregated.
- Added feature coverage in `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php` for owner access to employee/contract/compensation/payslip amounts, privacy exclusions, an explicit custom branch-reader role that cannot see another branch, absence of optional compensation/personal fields without their permissions, and filtering for users without `payroll.view`.
- Added PromptComposer guidance and regression assertions for the new payroll tools and their distinct permission levels.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. The catalog now records 161 distinct model-facing keys, 94 approval-gated business writes, and five PayrollActionToolProvider definitions (four reads, one approved write). These are source inventory counts, not a claim that all Payroll routes are complete.
- Code commits: employee/contract reader `35a275505de2f520e448480b21a6c3156fa91179`; employee privacy/branch test `b2122298dc67a29d3134cc42b2b141347b75906c`; payslip reader `b40cc2727afeec53067e7a3f18fb37dbbae3d1bd`; payslip regression `5e7fb03704b39f8a7968669de2999bc762cc3367`. Prompt, test and docs follow-ons are in the commits immediately after those. Exact current feature branch head: `6a5e3727fcf87d41e98c7934e2acecd92b4cfc2b`.
- CI at checkpoint time: tests `50416272173`, MySQL `50416272107`, Security Audit `50416272114` queued/pending on head `6addc16b79bc5e4f8121cc0f13564e5b87fcd72d` (includes both code and test files plus prompt assertions); browser validation `50416267333` in progress on `41500a3c29a40c60fe410ecfa4124d3c9ed40523`. No run is treated as passed until its final status is reviewed. Older workflow runs cancelled by newer pushes do not count as passes/failures.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not claim test or static validation success for the Payroll employee/payslip tranche until exact-head CI logs are reviewed.
- Next: inspect the SQLite quality/test and MySQL 8.4 jobs/logs on the newest code/test head, fix any failures on this feature branch, then continue with remaining Payroll period/run/report reads and the other gaps in Finance, Projects, Store, Growth/Admin and page-specific tools. Keep payroll calculation, approval, corrections, contract changes, ledger posting and disbursement behind the current reviewer/human-controlled lifecycle.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Payroll run amount visibility — 2026-12-19

- Start-of-work branch head was `8b2a2176502f95af425738f04c4951981153ef97` on `feature/flame-full-application-intelligence`; current feature head before this documentation/prompt follow-on was `d5505df47bd78c7f6888a5ef2a0cc1ca6305a0d8`.
- Fixed a PHP syntax issue in the payroll-run optional compensation gate: the catch now uses the already-imported `AuthorizationException` class name.
- Extended `workspace.payroll.runs.read` without creating another tool key. Base status/period/branch-label/employee-count/currency metadata remains available to `payroll.view`; optional `financial_totals` contains gross, deductions, tax, employee/employer insurance and net only after a separate `payroll.compensation.view` check and the same exact branch scope. Internal branch IDs are removed before output.
- Added regression coverage in `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`: an owner sees the amounts and currency; a custom branch-limited `payroll.view` role sees the approved run status but does not receive any financial totals or sentinel amount values.
- Files in this tranche: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, `docs/DEVELOPMENT_CHECKPOINT.md`.
- Current status at preparation: the run-total code commit is `8b2a2176502f95af425738f04c4951981153ef97`, the syntax correction commit is `3c0049e2c2a698af907a9cc381ecb91023dfbdac`, and the branch-scope regression commit is `d5505df47bd78c7f6888a5ef2a0cc1ca6305a0d8`. The current CI set on `d5505df...` is pending for tests `50416659693`, MySQL `50416659705` and Security Audit `50416659708`; browser validation `50416624422` is still running on the earlier code-only head `3c0049e...`. No current Payroll tranche is marked green until exact-head tests/MySQL/security/browser results finish and are inspected.
- `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; `development` was observed at `1992b58fa53fe7875f57976507654fcb4a958541`. Neither branch was changed. PR #166 remains OPEN / Draft / unmerged.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not claim local validation success.
- Next: review the exact-head CI results, correct any failure without hiding it, then continue with remaining Payroll reports/period reads and the outstanding Finance, Projects, Store, Growth/Admin and page-specific operation coverage.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Payroll period directory read — 2026-12-19

- Current branch at start of this tranche: `a57e60b1d533d305ce61ed04b5820debaf59ee9f` on `feature/flame-full-application-intelligence`. Work remains isolated to the feature branch.
- Added `workspace.payroll.periods.read` to `PayrollActionToolProvider`. It requires `payroll.view` and returns up to 100 period code/title/date range/frequency/payable date/status/lock timestamp fields plus a branch-scoped run count. Period rows are workspace-level operational metadata; run counts use the exact branch scope from `PayrollAuthorization::branchScope`.
- Added dispatch and output schema; the reader accepts no arbitrary filters and exposes no compensation values, employee identities, internal IDs or write operations.
- Updated `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php` definition count and discovery assertion. Updated `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php` to verify owner and branch-reader period visibility/count and absence for members without `payroll.view`.
- Updated PromptComposer guidance and unit assertions so Flame uses the period directory for date/frequency/status metadata and understands that run counts are branch-filtered.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. The catalog source inventory is now 162 unique model-facing keys, 94 approval-gated business writes, and six PayrollActionToolProvider definitions (five reads, one approved write).
- Current CI before the documentation/prompt follow-on has not yet been reviewed on the newest test head. Exact-head test/MySQL/security/browser results must be inspected after the final commits; no successful test claim is made here. Local PHP/PHPUnit was not run in this GitHub editing session.
- Next: inspect the latest test and MySQL workflow results, fix any failure on the feature branch, then continue with remaining Payroll reports and other Finance/Projects/Store/Growth/Admin/page gaps. Keep payroll calculations, approvals, corrections, posting, disbursement, and contract lifecycle writes human/reviewer-controlled.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile branch divergence automatically.


## Flame continuation — Fix SQLite Payroll reader regressions — 2026-12-19

- Start-of-fix feature head: `64f03823462db6fa8c126d78d0047cd60469220a`. Latest feature head after fixes: `e7d2d53470a436e73b50012ae82f683600606823`.
- Exact SQLite CI run `50417022855` on commit `9bc277bb6bef97a575c82dbfd31a362636494e57` ran 1,379 tests / 13,002 assertions, 13 skipped, with 1 error and 3 failures:
  1. `PayrollActionToolProvider` referenced the DB facade without importing it (`Class App\\Ai\\Actions\\Providers\\DB not found`, around line 431).
  2. `PayrollActionToolProviderTest::test_employee_reads_are_limited_to_the_payroll_reader_branch_scope` and `PayrollTimeEntrySummaryReadToolTest::test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope` both assumed that CreateBusinessWorkspace seeded a main branch. The fixture does not guarantee one; those tests now create their own explicit branches using `CreateBranch`.
  3. `PromptComposerVerticalGuidanceTest` still asserted the former wording for Payroll access; it now matches the complete employee/contract/payslip/run branch-scope statement.
- Fix commits on the same feature branch:
  - `b96556d78e5151e35cbccbf2efeb64279dec19dc` — import `Illuminate\\Support\\Facades\\DB`.
  - `8a33f90da03e196153495c1ec192fd8e314c6ac3` — explicitly create primary and secondary branches in the employee scope fixture.
  - `d8480339b0f74daa56a16a9d4990aad3204a07b0` — explicitly create the run-reader test branch and use its model key in scope/membership fields.
  - `e7d2d53470a436e73b50012ae82f683600606823` — align the prompt unit assertion.
- Updated source/test files in this fix tranche:
  - `app/Ai/Actions/Providers/PayrollActionToolProvider.php`
  - `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php`
  - `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
- The earlier MySQL 8.4 run `50417022799` completed migration execution successfully, but its full Laravel suite was still running when later commits superseded it; no MySQL suite pass is claimed.
- New exact-head CI for `e7d2d53470a436e73b50012ae82f683600606823`: tests run `50417581394` pending; MySQL run `50417581412` pending; Security Audit run `50417581387` queued. Browser run `50417564141` is in progress on the earlier code-only commit `b96556d...`. None is a final pass yet.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. Current refs at checkpoint preparation: `main` `0339f608ea3055254128e7008210a1311838a14d`; `development` `a52d37cfcad70f1915b0bcdd3d650f72fdc31982`. No changes were made to either branch. No merge, rebase or cherry-pick was performed.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not claim verification until exact-head SQLite, MySQL 8.4, migration rollback/reapply, static/frontend, browser/accessibility and security jobs finish.
- Next: inspect the new exact-head tests and MySQL run, correct any new failure on this feature branch, then continue with the Payroll issued-slip aggregate report through a reusable Decimal-safe service rather than introducing SQL floating-point sums. After that continue remaining Finance, Projects, Store, Growth/Admin and page-specific gaps.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Correct payroll period fixture expectation — 2026-12-19

- On feature head `e7d2d53470a436e73b50012ae82f683600606823`, MySQL 8.4 ran 1,379 tests; 1,377 passed, 1 skipped and one failed assertion. The failure was in `PayrollTimeEntrySummaryReadToolTest`: its fixture creates the PayrollPeriod with `status=draft`, but the new period-directory assertion expected `approved`. The reader correctly returned the stored draft status.
- Fixed only the incorrect test expectation to `draft`; no runtime code change was required for this failure.
- MySQL migrations and migration rollback/reapply both completed successfully on that run. Full MySQL suite remains failed solely by this assertion; this is not recorded as a green suite.
- SQLite run `50417581394` on the same head was still in progress at the time of this note; its final result must be inspected separately.
- Test fix commit: `40cdbb07414014de147cc7ae48a4af3f9c82b1d3`. Current code, tests and docs remain on `feature/flame-full-application-intelligence`; no changes to `main` or `development`.
- Next: append this actual-status expectation fix to this checkpoint, inspect the new exact-head SQLite/MySQL 8.4/security runs, and only then attach the prepared Payroll finalized-report tranche. The finalized-report work exists as a detached commit `40106a5390e69aba28702a0f09c56d4191bf8a52` parented to the previous feature head; it has not moved the branch ref.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166.


## Flame continuation — Complete vertical business dashboard report aggregates — 2026-12-19

- Base feature head verified before this tranche: `330d91bc187c9f4ec3fa378ce5b0462c05e1e6a1` on `feature/flame-full-application-intelligence`.
- Exact-head baseline validation on that head: SQLite full tests `50420449179` SUCCESS; MySQL 8.4 full tests plus migration rollback/reapply `50420449174` SUCCESS; Security Audit `50420449239` SUCCESS. Browser and optional live staging/inference jobs were skipped, so no browser/live inference pass is claimed.
- Audited the business report services and found `BuildVerticalOperationalReport` already calculates `breakdown` and `details` for Store, Restaurant, Gaming and Hospitality, but `ActionsToolProvider::previewVerticalReport` discarded them.
- Extended the existing `vertical.report.read` schema and mapper to return KPI cards, daily trend points, up to 8 top-product/item/station/room-type aggregate rows, up to 20 detail aggregates where supported (for example restaurant order-channel counts), and a bounded `financial_note` from the domain report.
- The mapper allowlists only `name` and `quantity` per aggregate. It does not expose product IDs, order/guest/customer/player rows, settlement rows, payment identifiers, internal IDs or private notes.
- Aligned the vertical report window to 93 calendar days inclusive (maximum difference 92 days), matching the existing report-page contract and keeping the daily trend bounded.
- Expanded `VerticalReportReadToolTest` to assert the complete safe DTO and 93-day range acceptance/rejection. Expanded PromptComposer guidance and prompt regression assertions so Flame reads KPI/trend/breakdown/details and honors `can_view_financials` plus `financial_note`.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md` for the four vertical business dashboards.
- The main workspace route `dashboard.tsx` remains a tenancy/workspace switcher (not an active business dashboard). Its visual inventory still lists the broader UI redesign work separately; no UI page has been marked as redesigned by this data-contract change.
- The prepared Payroll finalized-report improvement `f9c04dc6545bb5d79f6e62b91f1bfe9fbf846bb1` remains detached and unmerged/unattached; it is not part of this vertical dashboard tranche.
- `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; `development` was observed at `7a7bcf3a438f2b229112cff4e6594f97f635bd54`. Neither ref was changed. PR #166 remains OPEN / Draft / unmerged.
- Next: run exact-head SQLite, MySQL 8.4, migration rollback/reapply, static checks and Security Audit; repair any issues. Then continue remaining Operations, Finance, Projects, Store, Manufacturing and profile-specific dashboard gaps and separately tracked visual page-inventory work.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166.



## Flame continuation — Correct static formatting after vertical dashboard report — 2026-12-19

- On feature head `b940139891de92aebbb2e6367f54ac583f10018a`, the static quality step failed before PHPUnit. The reported issues were formatting only: redundant return PHPDoc, use of already-imported `LengthAwarePaginator`, PHPDoc spacing, prompt-array indentation and extra blank lines at file ends.
- No runtime assertion or migration failure was reported by this SQLite job; PHPUnit was not reached because `composer ci:check:static` exited first.
- The MySQL 8.4 job for this head remained in the full Laravel suite; it is superseded by the style-fix commit and must be re-run against the next head.
- Applied only the formatter-required changes to `ActionsToolProvider.php`, `PromptComposer.php`, `VerticalReportReadToolTest.php` and `PromptComposerVerticalGuidanceTest.php`. No business logic was changed in this formatting repair.
- Next: verify current head, commit the style repair on this feature branch, then inspect exact-head SQLite/MySQL 8.4, Security Audit and browser validation. Continue with the Operations dashboard summary after the vertical dashboard change passes.
- Branch safety: keep `main` and `development` untouched; PR #166 remains unmerged and must not be merged without explicit permission.


## Flame continuation — Shared Operations dashboard summary reads — 2026-12-19

- Prepared on feature head `ea0304278d23b694677e224840ece3706ed140e7` after the vertical dashboard DTO and formatting repairs.
- Added `store.dashboard.summary.read` (`store.view`) and `operations.dashboard.summary.read` (`operations.view`) to `ActionsToolProvider`. Both map to a single read-only helper and share an output schema.
- The helper reuses the same `SharedOperationsService::pageData('inventory')` and `pageData('purchasing')` paths as `SharedOperationsController::dashboard`, so visible warehouse/stock/sales/purchase/movement/party metrics retain the existing branch scope. Product catalog counts remain Workspace-wide, as in the underlying controller.
- Output contains operational metric counts, capability booleans, up to five recent sales and purchases (order number/status/timestamps only), and up to six stock movements (movement type/product label/quantity/unit/warehouse label/timestamp only). It excludes party/customer identities, money/unit prices, payment data, actor details and internal IDs.
- Added feature tests for dashboard KPI/activity mapping and branch-only access; added PromptComposer guidance/assertions; updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md`. Catalog inventory rises to 164 source-level keys.
- Exact-head baseline validation on `ea030427...` was in progress: Security `50422424343` SUCCESS, browser `50422424287` SUCCESS; SQLite `50422424290` and MySQL 8.4 `50422424374` remained in progress at last poll. This Operations tranche requires a fresh exact-head CI run.
- Next: run exact-head SQLite, MySQL 8.4 (including migration rollback/reapply), Security Audit and browser validation. Repair failures; then continue Finance, Projects, Manufacturing, Hospitality, Restaurant and Store dashboard gaps.
- Branch safety: keep `main` and `development` untouched; PR #166 remains OPEN / Draft / unmerged.


## Flame continuation — Project portfolio dashboard summary — 2026-12-19

- Prepared on feature head `86f142240197b040ad3b762b9219ea18ad666925` after the shared Operations dashboard summary and vertical report DTO additions.
- Added `ProjectAccountingService::dashboardSummary`, reusing the existing service context (Tenant, Workspace profile, `projects.view`) and the same branch visibility rules as `pageData`. It aggregates project status distribution, overdue projects, projects ending within 30 days, contract statuses, progress-report statuses and up to five recent project metadata rows.
- Added read-only `projects.dashboard.summary.read` to `ActionsToolProvider`, requiring `projects.view`. It returns only status/count/date metadata, deliberately excluding budget amounts, valuation/payment data, client/contractor identities, contract terms, journals and internal IDs. Financial questions remain on dedicated finance-gated readers.
- Added two feature tests: workspace owner portfolio totals for overdue and ending-soon projects, and a branch-only reader who sees exactly the assigned branch's projects. Added PromptComposer guidance/assertions and updated Action Catalog, coverage matrix and page capability inventory; source key count becomes 165.
- Current branch head at preparation: `86f142240197b040ad3b762b9219ea18ad666925`. SQLite, Security and browser checks for shared Operations dashboard run are SUCCESS; MySQL 8.4 full suite is still running on that same head. This project-summary tranche remains detached until that MySQL run and its rollback/reapply step finish, to avoid cancelling the in-progress baseline validation.
- After attaching, rerun SQLite, MySQL 8.4 (including rollback/reapply), Security Audit and browser validation. No local PHP/PHPUnit run is claimed.
- Branch safety: `main` and `development` remain untouched; PR #166 remains OPEN / Draft / unmerged.


## Flame continuation — Decimal-safe finalized payroll report — 2026-12-18

- Working branch: \`feature/flame-full-application-intelligence\`; baseline HEAD before this tranche: \`11a9345f46669e1515836519a705255f598c3809\`.
- Added read-only \`workspace.payroll.finalized.report.read\` under \`payroll.compensation.view\`. It reuses the existing report-page query and Decimal-safe aggregation; it does not introduce a second calculation path.
- Reads only issued payslips in locked payroll runs and locked periods, incorporates posted correction lines, groups by workspace/branch/cost center, keeps currency totals separate, and accepts a maximum of 93 calendar days inclusive.
- Output is capped at 100 grouped rows and 20 currency totals. Employee names/rows, dimension and database IDs, slip line details, correction reasons, calculation snapshots and journal links are excluded. PayrollAuthorization rechecks the active Tenant/Workspace and branch scope.
- Added regression coverage for exact Decimal addition, two currencies, branch-only report visibility and internal-identifier minimization. Added PromptComposer guidance and updated the Action Catalog, operation matrix and page inventory.
- Exact-head validation on baseline \`11a9345f...\`: SQLite full PHPUnit, purchase receipt integrity, workflow regression and migration rollback/reapply passed; MySQL 8.4 full suite and migration rollback/reapply passed; Assistant 4 browser/accessibility, browser-to-Laravel API and action/form approval lifecycle passed; Security Audit passed. \`composer ci:check:static\` alone failed on an import-order issue in \`ProjectAccountingService.php\`; that formatter-only issue is corrected in this tranche. Frontend contract/build and separate Loyalty tests were skipped after the static step failed; live inference/load testing remained skipped by environment gates.
- New exact-head CI must run after this commit. No local PHP/PHPUnit run is claimed.
- Changed files: Payroll report controller/provider, PromptComposer, Payroll provider and prompt regression tests, Action Catalog, operation matrix, page inventory, and ProjectAccountingService import formatting; this checkpoint is appended to the repo and Flame handoff files.
- Next: verify all exact-head checks; then continue remaining dashboard and page-level capability gaps. Human approval remains mandatory for payroll calculation, approval, posting, disbursement, corrections, contract lifecycle, and external/legal side effects.
- Branch safety: keep \`main\` and \`development\` untouched; PR #166 remains OPEN / Draft / unmerged. This continuation is not merge authorization.



## Flame exact-head CI review — 2026-12-18

- Tested code commit: \`028c86b897a85d4edcb6130e6daa68dd034299e2\` on \`feature/flame-full-application-intelligence\`.
- SQLite full PHPUnit suite, SQLite purchase receipt integrity, workflow regression and migration rollback/reapply all passed. Frontend dependencies and Wayfinder generation passed.
- Assistant 4 browser/accessibility, browser-to-Laravel API, and action/form approval lifecycle passed.
- Composer/npm dependency security audit passed.
- MySQL 8.4 schema migrations passed; the complete MySQL Laravel suite and MySQL rollback/reapply were still running/pending at the last check. Do not mark the MySQL suite green until the workflow reports success.
- Static quality gate failed only on formatting in \`PayrollActionToolProvider.php\` and \`WorkspacePayrollReportController.php\`: PHPDoc spacing, string concatenation spacing, import order, and redundant blank lines. No application/test failure was reported by that step. A formatting-only correction is prepared on the same feature branch; exact-head static validation must be rerun.
- Since static quality failed, OpenAPI lint, frontend contract tests, frontend build and Loyalty regression stages were skipped. Live Qwen/Piper/Whisper and gated authenticated AI load tests remained environment-gated/skipped.
- Current code SHA under review: \`028c86b897a85d4edcb6130e6daa68dd034299e2\`. Next: commit formatting correction using an expected-HEAD lease, rerun exact-head validation, then continue adding finance-authorized project portfolio metrics.
- \`main\` and \`development\` were not changed. PR #166 remains OPEN / Draft / unmerged; no merge authorization has been granted.



## Flame latest CI correction — 2026-12-18

- Formatting-only commit \`e7152b464b17a17679a87abb70585ef09ea10b14\` fixed all reported style issues except one import-order difference in \`WorkspacePayrollReportController.php\`: Pint requires \`User\` before \`Workspace\`. This is corrected in the immediately following feature-branch commit.
- On \`e7152b4\`, exact-head SQLite full PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply passed. Assistant 4 browser/accessibility, browser-to-Laravel API and action/form lifecycle passed. Composer/npm security audits passed.
- Static quality reported exactly one remaining style issue (the import order above). Frontend contract/build steps were skipped because the static gate failed.
- MySQL 8.4 migrations passed on the earlier code commit; the latest exact-head MySQL suite remains in progress and its final outcome must be checked before declaring MySQL green.
- Next: verify static on the import-order correction and finish exact-head MySQL/browser runs; then continue finance-gated project portfolio dashboard metrics.
- \`main\` unchanged; \`development\` is not being edited; PR #166 stays open/draft/unmerged.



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
- The development SHA last verified before this correction was 2a1cd998d9b73cb9dd65a94399a58e061b574783; main was 0339f608ea3055254128e7008210a1311838a14d. Neither branch is changed. PR #166 remains Draft/open/unmerged.

 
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


## Flame continuation — Workspace settings summary reader — 2026-12-19

- Feature branch HEAD before this checkpoint update: `4eb5af67c25b60c8818e4bdea7366d73d4ff82f0`; implementation/test source validated by CI is at `a151803d0f1ee2942f29610d6afedfda9d993a71`.
- Added the read-only tool `workspace.settings.summary.read` for the existing `workspaces/settings/edit.tsx` page. It uses `WorkspaceAuthorization::assertCanManage`, verifies trusted active business Tenant/Workspace context, and returns only name, slug, type and owner-only archive capability. Organization legal/tax/contact/address data and internal identifiers are excluded; update/archive/restore remain human-operated.
- Added `WorkspaceSettingsReadToolTest` for owner success, regular-member denial, mismatched active Workspace denial and output minimization. Registered the provider, updated PromptComposer and reconciled the three Flame inventory documents.
- Exact implementation-head runs on `a151803d0f1ee2942f29610d6afedfda9d993a71`: Security Audit `50477786794` succeeded; Tests `50477786825` pending; MySQL 8.4 `50477786797` in progress; Browser/API `50477786789` in progress at checkpoint time. Do not mark this tranche validated until all required runs finish.
- Current protected refs observed: `development` `ed8c1e52d4dffffed4293c93ff3bad62ffa79143`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. No protected branch was modified.
- Existing aggregate key counts in the Flame documents are inconsistent (126/81, 127/82 and 169/94 variants); reconcile directly from all registered provider definitions before publishing totals.
- Next: inspect exact-head test/MySQL/browser logs, fix only verified issues, complete key-count reconciliation and continue safe, service-backed page coverage. WAMP acceptance remains pending owner-side validation.


## Flame continuation — Workspace subscription, invitations and ownership summaries — 2026-12-19

- Current feature branch HEAD: `9c53d6b45494aaab22b6e9b8336818ebee4d5481`. The application code tested is `083eb4d965ef45128721e0a258c1b55f204fce1e`; the later `9c53d6b` change only appends this checkpoint. No application source changed after the tested code SHA.
- Added `WorkspaceSubscriptionReadToolProvider`: `subscription.current.summary.read` and `subscription.plans.catalog.read`, Tenant-owner only in a trusted active business Workspace context. Fields are allowlisted; no payment-provider identifiers, invoice/payment history, secrets, checkout URLs or internal identifiers are exposed. A regression ensures an expired subscription is never represented as the current plan.
- Verified that `workspace.invitations.summary.read` already exists as the single registered `WorkspaceInvitationSummaryReadToolProvider` backed by `ReadWorkspaceInvitationSummary`. A duplicate definition was briefly introduced in `ActionsToolProvider`; SQLite CI identified it. The duplicate was removed by restoring `ActionsToolProvider.php` to its original blob, and the original invitation summary test was restored. Exactly one provider remains registered for the invitation summary key.
- Added `workspace.ownership.transfers.summary.read` through `WorkspaceOwnershipTransferSummaryReadToolProvider` and `ReadWorkspaceOwnershipTransferSummary`. It is restricted to the active Workspace owner and returns counts only: total, pending, accepted, declined, cancelled, expired and pending expiry within 24 hours. Party identities, emails, user IDs and transfer IDs are excluded. Request/accept/decline/cancel remain human-controlled.
- Added `WorkspaceOwnershipTransferSummaryReadToolTest`; reconciled ACTION_CATALOG, OPERATION_COVERAGE_MATRIX, PAGE_CAPABILITY_INVENTORY and PromptComposer guidance. Checkpoint also appended to this file.
- Exact application-head CI on `083eb4d965ef45128721e0a258c1b55f204fce1e` is fully green: Tests `50483226110` SUCCESS; MySQL 8.4 `50483226175` SUCCESS (migrations, complete Laravel suite, rollback/reapply); Security Audit `50483226114` SUCCESS; Browser/API `50483226125` SUCCESS (browser/accessibility, API and approval lifecycle). The SQLite run includes full PHPUnit, purchase receipt, workflow regressions, migrations, static checks, OpenAPI lint, frontend contract tests, build and Loyalty regressions.
- Last verified protected refs: `development` `8eb3cfef1866c2359fdcf68231f7536e0c01b153`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- PR #166 remains OPEN / Draft / unmerged, target `development`. GitHub reports `mergeable=false`, `mergeable_state=dirty`; the PR base SHA remains `0339f608ea3055254128e7008210a1311838a14d`, behind current development. A prior compare showed the feature line substantially diverged (1195 ahead / 910 behind). Do not merge, rebase or update the base without explicit permission.
- Local WAMP acceptance remains owner-side and pending. No claim is made that the branch is merge-ready until the feature branch has been safely reconciled with current `development` and PR conflicts are resolved. No integration was performed.
- Next: continue auditing remaining page operations only for safe capabilities with existing service-level authorization and data-minimization; preserve human-controlled security, auth, finance settlement/payment, payroll-sensitive, tax/legal submission, public publishing, external and destructive operations. Reconcile source-tool counts by registered provider definitions before publishing totals. Preserve PR Draft/unmerged and both protected refs.


## Flame private profile summary read — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`.
- Baseline feature HEAD before this tranche: `fbc997c50b9b33a2d70feca695546ed8ca5f5bd1`.
- Added `personal.profile.summary.read` as a read-only private-account capability. It returns only the authenticated owner's display name and email-verification boolean; it never exposes email addresses, password/security data, sessions, account-deletion eligibility or internal IDs.
- The provider fails closed unless conversation scope is private, both active tenancy contexts are empty, and trusted context contains no Tenant/Workspace identifiers or objects. Profile changes, verification-email resends, password/passkey/2FA/session operations and account deletion remain human-operated.
- Added feature regression coverage for output minimization, verified/unverified states, private-only discovery, rejection of Tenant/Workspace context and unexpected arguments; added PromptComposer contract assertions. Reconciled Action Catalog, Operation Coverage Matrix and Page Capability Inventory.
- Files changed: `app/Ai/Actions/Providers/PersonalProfileReadToolProvider.php`; `app/Ai/Actions/ActionsServiceProvider.php`; `app/Ai/Core/Orchestration/PromptComposer.php`; `tests/Feature/Ai/Actions/PersonalProfileReadToolTest.php`; `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`; `docs/flame/ACTION_CATALOG.md`; `docs/flame/OPERATION_COVERAGE_MATRIX.md`; `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; this checkpoint.
- Catalog source inventory is now 205 keys across 28 providers: 90 read-only, 113 approval-gated business-write definitions, one form-draft helper and one navigation tool. These source-level figures do not mean every tool is available to every user or simultaneously present in a model turn.
- Current exact-head CI before this tranche on `fbc997c50b9b33a2d70feca695546ed8ca5f5bd1`: Security Audit succeeded; SQLite PHPUnit/quality, MySQL 8.4 and browser/API workflows were still in progress. This is not a pass for the new provider. Trigger and inspect exact-head CI after the new commit(s); record only completed results.
- Last observed protected refs: `development` `8eb3cfef1866c2359fdcf68231f7536e0c01b153`; `main` `0339f608ea334db1a9d4c89b1adb380a08eaf424`. Neither is to be modified. PR #166 remains OPEN / Draft / unmerged; the branch remains substantially diverged from current development. No merge, rebase or retarget is authorized.
- Runtime `php artisan route:list` export and owner-side local WAMP acceptance remain pending. Next: verify current exact-head SQLite/MySQL/browser/security checks, repair only evidence-backed failures, then continue the remaining safe page/domain gaps. Keep high-risk external, credential, destructive, payroll-sensitive and payment/settlement operations human-controlled.


## Flame continuation — private profile and owner-only Personal Finance lifecycle — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`; feature head before this checkpoint tranche: `568b630476c5d4e597385c28ea0bb27706ef9dfc`.
- Added private owner-only read `personal.profile.summary.read`: display name and email-verification boolean only. Email address, password, security settings, sessions, deletion eligibility and internal IDs are excluded.
- Added two private owner-only planning writes: `personal.finance.budget.create` and `personal.finance.goal.create`. They use the normal action-preview lifecycle and must wait for explicit approval of the exact snapshot. They create planning records only; they do not post ledger entries, transfer/reserve money, pay bills, create deposits or change account balances.
- The private lifecycle verifies the authenticated user’s private conversation, personal Tenant ownership, exact personal Workspace and active owner memberships. `ActionsContextFactory` resolves action records only for the authenticated owner and re-establishes the personal Workspace context for show/approve/execute. Provider-level authorization rechecks finance management and active Personal Finance entitlement.
- New end-to-end feature coverage: `tests/Feature/Ai/Actions/PersonalFinanceActionLifecycleTest.php` exercises model-visible private definitions, pending budget preview, execution denial before approval, successful approval/execution, savings-goal approval, no ledger movement, and rejection of action access by a different user. Test fixtures use a supported personal financial-account type.
- Prompt guidance and contract assertions now explicitly state the two planning tools, require owner approval, prohibit claims of completion while pending, and keep account/transaction/recurring writes and money movement unavailable.
- Static provider inventory reconciled to 205 source keys across 28 providers: 90 read-only tools, 113 approval-gated business-write definitions, one temporary form-draft helper and one navigation helper. This is a source inventory, not the per-turn/per-user model catalog size; runtime still applies 192-definition / 192,000-byte caps and context/permission filtering.
- Files in this tranche: `app/Ai/Actions/Providers/PersonalProfileReadToolProvider.php`; `app/Ai/Actions/Providers/PersonalFinanceActionToolProvider.php`; `app/Ai/Actions/ActionsContextFactory.php`; `app/Ai/Actions/ActionLifecycleService.php`; `app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php`; `app/Ai/Actions/ActionsServiceProvider.php`; `app/Ai/Core/Orchestration/PromptComposer.php`; `tests/Feature/Ai/Actions/PersonalProfileReadToolTest.php`; `tests/Feature/Ai/Actions/PersonalFinanceActionLifecycleTest.php`; `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`; three Flame inventory documents; this checkpoint.
- CI on feature head `568b630476c5d4e597385c28ea0bb27706ef9dfc` at checkpoint time had Tests pending, MySQL 8.4 queued and Security Audit pending. This does not constitute passing CI. Inspect exact-head workflows after this documentation/test correction tranche; record only completed results.
- Last observed protected refs: `development` `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Do not modify either protected branch. PR #166 remains OPEN / Draft / unmerged, and GitHub reports `mergeable=false`; it is still substantially diverged from current `development`. No merge, rebase or retarget was performed.
- Runtime route export and owner-side local WAMP acceptance remain pending. Next: inspect exact-head SQLite, MySQL, browser/API and security workflows; fix test failures only from their logs; continue the remaining safe page/domain coverage. Preserve manual operation for credential/security changes, payroll-sensitive operations, tax/legal submission, public publishing, external actions, payments/settlement and destructive operations.


## Flame continuation — private profile, Personal Finance planning and reminder operations — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`; current feature head including documentation: `e90aed267026b52951972fa509233234617468d6`. Latest application/test head: `60fa56f05289b8ea622d20f1d523531c91d1a6fb`; the three later commits update only Flame documentation.
- Previous private owner-only feature remains: `personal.profile.summary.read`, which returns only display name and email-verification state.
- Private Personal Finance now exposes five owner-only, approval-gated actions: `personal.finance.budget.create`, `personal.finance.goal.create`, `personal.finance.recurring.create`, `personal.finance.recurring.status.update`, and `personal.finance.recurring.occurrence.review`.
- Reminder creation is limited to income/expense types, a matching active personal account/currency, matching category, supported cadence/date range and valid timezone. The read tool supplies model-only selectors for accounts, categories, rules and revisions plus default timezone/cadences; IDs must never be shown in user-facing content.
- Reminder status actions are limited to active → paused and paused → active. Cancellation, transfer reminders and rule editing are not offered to AI. A due occurrence may be marked reviewed/skipped only for the exact current due date and only after explicit owner approval.
- All new actions use a fresh server-created preview, explicit owner approval, snapshot/revision revalidation and action-ID-derived service idempotency. They create or update reminder/planning metadata only: no ledger posting, payment, transfer, reservation, money movement or balance changes. Automatic posting remains disabled.
- Added regression coverage in `tests/Feature/Ai/Actions/PersonalFinanceActionToolProviderTest.php` for model-catalog availability, private read selectors, reminder creation, pause/resume, occurrence review and no ledger activity. Added PromptComposer guidance and contract assertions. Two prior test-only CI failures (missing default-category service import and raw SQLite decimal/date comparison) were corrected; the current exact code/test rerun is still pending.
- Updated `app/Ai/Actions/Providers/PersonalFinanceActionToolProvider.php`, `app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php`, `app/Services/Financial/PersonalFinanceRecurringService.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, affected feature/unit tests and the three Flame inventory documents.
- Static provider inventory is now **208 unique keys across 28 providers**: **90 read-only**, **116 approval-gated business-write definitions**, one temporary form-draft helper and one navigation helper. The runtime catalog remains capped at 192 definitions / 192,000 bytes and applies user/context/permission filtering, so this source count is not a per-user availability guarantee.
- CI on exact application/test head `60fa56f05289b8ea622d20f1d523531c91d1a6fb`: Security Audit `50491218787` SUCCESS; Tests `50491218816` IN PROGRESS (full SQLite PHPUnit suite running); MySQL 8.4 `50491218818` IN PROGRESS (MySQL migrations completed successfully, full Laravel suite still running, rollback/reapply not yet reached). No separate Browser/API run was returned for this head. Do not mark the branch green until all applicable jobs complete successfully.
- Last observed protected refs: `development` `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed.
- PR #166 remains OPEN / Draft / unmerged, targets `development`, and GitHub reports `mergeable=false`; the feature line remains substantially diverged from current `development`. No merge, rebase or retarget was performed or authorized.
- Remaining work: obtain exact-head SQLite and MySQL test results, inspect logs and fix any real failures; add/verify any separate browser/API/accessibility coverage if the workflow is available; continue safe page/domain coverage only after these results. Local WAMP acceptance remains owner-side and pending. Preserve human-only control for credentials/security changes, payroll-sensitive operations, tax/legal submission, public publishing, external actions, payments/settlement and destructive operations.


## Flame continuation — revision-checked recurring reminder updates — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`.
- Application/test head: `d01461b4cb20c2a12c02420afca2f2209aa18f0b`; this includes the new `personal.finance.recurring.update` action, feature regression test, prompt guidance and a follow-up syntax correction to its catalog array. The documentation commits after this SHA are docs-only.
- Added a sixth owner-only Personal Finance action: update only title, amount, cadence or description for an active/paused income/expense reminder. The owner must supply the exact rule selector and revision from the private read. Preview re-reads the rule; the domain service rechecks revision inside its transaction. The current account, category, currency, start/end dates and timezone are preserved. Transfers and terminal rules are rejected. It never posts a ledger entry or moves money.
- Added feature coverage to `tests/Feature/Ai/Actions/PersonalFinanceActionToolProviderTest.php` for preview-before-write, explicit approval, revision increment, metadata changes and unchanged ledger count. Added prompt guidance and contract assertions.
- Source inventory is now **209 unique keys across 28 providers**: **90 read-only**, **117 approval-gated business-write definitions**, one temporary form-draft helper and one navigation helper. Runtime model catalog remains limited to 192 definitions / 192,000 bytes with trusted-context/permission filtering.
- CI on preceding app/test head `d01461b4cb20c2a12c02420afca2f2209aa18f0b`: browser/accessibility, browser-to-Laravel API and real AI action/form approval lifecycle all SUCCESS; Security Audit SUCCESS. SQLite PHPUnit failed on one precision-sensitive raw database amount assertion, now normalized in the feature test. MySQL 8.4 suite was cancelled during rerun; its rollback/reapply step exposed a pre-existing migration down-order defect (payroll-slip foreign key was dropped after its supporting unique index). Fixed in `database/migrations/2026_12_06_130000_add_payroll_slip_payables.php` by dropping the dependent FK first. No other test failure was reported before cancellation. CI on `85574a4692c2c2a351e03e54b8b06a9c29b9e4af`: SQLite had one remaining raw decimal assertion (`8750.0000` expected versus `8750` actual) and MySQL migrations succeeded; the decimal test assertion is corrected in latest commit `68bd1d06e878e6b62dc017de59eb84c4f2097af5`. Exact-head rerun: Tests `50492746439` IN PROGRESS (full SQLite PHPUnit suite running); MySQL 8.4 `50492746454` QUEUED then IN PROGRESS (application installation/migrations and full suite pending); Security Audit `50492746459` SUCCESS. Browser/accessibility/API/action lifecycle checks previously succeeded on application head `d01461b4cb20c2a12c02420afca2f2209aa18f0b`; after that head, only test assertions, docs and migration rollback ordering changed. New exact-head SQLite/MySQL must still pass before ready/green can be claimed.
- Last checked protected refs: `development` `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Both remain unchanged.
- PR #166 remains OPEN / Draft / unmerged, targets `development`, and GitHub reports `mergeable=false`; no merge, rebase or retarget was performed.
- Next: inspect exact-head SQLite/MySQL/browser/security outcomes, fix any evidenced failures, and then continue to the remaining safe page/domain coverage. Local WAMP acceptance remains owner-side/pending. Keep payments, transfer/settlement, destructive status changes and credential/security actions out of AI execution.


## Flame continuation — revision-checked recurring reminder updates — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`.
- Latest source/test commit: `ac426971c52a5051d7e729baedbe4e5325cf97db`; latest PR/checkpoint head before this update: `24819d516ad218150d4918a7e33d112798cece5f`.
- Flame capabilities in this tranche: private owner-only profile summary; six owner-only Personal Finance operations (budget, savings goal, recurring reminder create/update/pause/resume and due-occurrence review). All writes require private owner context, permission/entitlement rechecks, a new preview and explicit approval, snapshot/revision validation and idempotency. Reminder actions update income/expense metadata only and never post ledger entries, pay, transfer, reserve funds or change balances. AI cancellation and transfer reminders remain unavailable.
- Static provider inventory: **209 unique keys across 28 providers**, including **90 read-only** and **117 approval-gated business-write definitions**, plus one form-draft helper and one navigation helper. Runtime model catalog remains capped at 192 definitions / 192,000 bytes and applies context/permission filtering.
- Relevant code/test files include the private profile provider, Personal Finance action/read providers, recurring reminder service, action lifecycle/context, service provider, prompt composer, payroll payables rollback migration, and associated feature/unit tests. Flame action catalog, operation matrix and page inventory are reconciled.
- CI exact source/test commit `ac426971c52a5051d7e729baedbe4e5325cf97db`: Security Audit **SUCCESS**; SQLite full PHPUnit (1,432 tests) **SUCCESS**; SQLite receipt integrity, workflow regression and migration rollback/reapply **SUCCESS**; static quality **SUCCESS**; OpenAPI lint **SUCCESS**; frontend contract tests **SUCCESS**. Frontend build is **IN PROGRESS** and SQLite loyalty regression is pending.
- MySQL 8.4 migrations **SUCCESS**; full Laravel suite **IN PROGRESS** and MySQL rollback/reapply pending. Browser/accessibility, API and AI action/form approval lifecycle succeeded earlier on the same application implementation. Live Qwen, voice and authenticated staging/load suites are skipped by secret-gated conditions, so they are not verified.
- CI fixes: normalized SQLite decimal amount assertions; corrected payroll migration rollback order to drop the dependent FK before its supporting unique index; removed unused test imports, normalized array indentation and imported the recurring-service class for formatter compliance.
- Last verified protected refs: `development` `6e512289975b5d4008782dc8579ec26b788a114d`; `main` `0339f608ea3055254128e7008210a1311838a14d`. This work continued on the feature branch only; neither protected branch was modified.
- PR #166 remains OPEN / Draft / unmerged, targets `development`, and GitHub reports `mergeable=false`; the feature branch has not been merged, rebased or retargeted.
- Next: finish frontend build and SQLite loyalty regression; finish MySQL 8.4 full suite and rollback/reapply; inspect failures and rerun any affected checks. Local WAMP acceptance remains owner-side/pending. Keep payments, transfers/settlement, destructive status changes and credential/security actions out of AI execution.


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



## Flame Personal Finance metadata update — 2026-12-19

- Branch: feature/flame-full-application-intelligence; current starting code commit: ddee21390cc6febcab4b11661ca732650d751b1b.
- Added two private owner-only approval-gated tools: personal.finance.budget.update and personal.finance.goal.update. Only name and target amount can change; all linked/category/currency/date/branch/status fields are preserved.
- Added revision fingerprints to budget/goal read results, dedicated row-locking domain services, stale-revision checks, audit event keys/metadata, prompt guidance and ActionsServiceProvider registration.
- New regression verifies selector/revision output, stale rejection, pending-before-approval, approved execution, preserved linked fields, audit records and no ledger changes.
- Updated the source key inventory from 214 to 216 unique keys / 30 providers (90 read-only, 124 approval-gated writes, one form draft, one navigation helper). Existing runtime catalog limits remain 192 definitions / 192,000 bytes.
- Files changed: PersonalFinancePlanningActionToolProvider.php, UpdatePersonalFinancialBudget.php, UpdatePersonalSavingGoal.php, ActionsServiceProvider.php, PersonalFinancePageReadToolProvider.php, RecordAuditEvent.php, PromptComposer.php, PersonalFinanceActionLifecycleTest.php, PromptComposerVerticalGuidanceTest.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md, both Flame checkpoint files and docs/DEVELOPMENT_CHECKPOINT.md.
- Tests: pending exact-head execution; no green status claimed. WAMP owner acceptance and live authenticated Qwen/Piper/Whisper checks remain pending.
- Safety: no transfer, deposit, payment, transaction/ledger mutation, settlement or balance operation was added. main and development remain untouched; PR #166 stays open/draft/unmerged.
- Next: run feature tests and exact-head CI; fix only evidence-backed failures, then re-run affected checks.


## Flame exact-head CI and personal finance planning metadata — 2026-12-19

- Branch: feature/flame-full-application-intelligence; latest application/test head: f544ae08137240b0d60294bd7f3479a3c1c0dd66.
- Added two owner-only approval-gated metadata operations: personal.finance.budget.update and personal.finance.goal.update; selector/revision read-back, row-lock stale checks, audit events, prompt guidance and owner approval tests are included.
- Exact-head security audit 50517777776: SUCCESS (Composer and npm audit steps passed).
- Exact-head MySQL run 50517777676: schema migrations passed; full Laravel suite running; rollback/reapply pending.
- Exact-head full tests run 50517777671: pending / no jobs yet. Earlier recovery-head ddee213 SQLite full suite, receipt integrity, workflow regression and SQLite migration rollback/reapply passed; static checks were still running. These earlier results are not exact-head certification.
- Browser/API workflow passed on ddee213; exact f544ae0 browser/API run has not yet been observed.
- No Windows/WAMP owner acceptance, live Qwen, or Persian Piper/Faster-Whisper checks are claimed.
- Protected branches are untouched; PR #166 remains Draft/open/unmerged. Do not merge or rebase.
- Next: inspect exact-head test/MySQL/browser results; fix only evidence-backed failures, then update this checkpoint with final outcomes.


## Flame personal finance CI correction — 2026-12-19

- Failing exact-head test: PersonalFinanceActionLifecycleTest::test_private_owner_can_update_budget_and_goal_metadata_only_after_approval_and_fresh_revision.
- Cause: test's simulated concurrent update wrote a Tenant-scoped FinancialBudget while CurrentTenant was null. The model correctly denied the save.
- Fix: set the test owner's Personal Finance Tenant only for the fixture write, then restore the empty request context before exercising ActionLifecycleService. No production authorization was relaxed.
- Parent branch HEAD: ec49a19f0818e36b29470563453c03282ecb86d2. Exact corrected-head CI must rerun.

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

## Flame branch checkpoint — 2026-12-19

- Work is continuing only on `feature/flame-full-application-intelligence` in `moeinmehrabanstarboy/lenya-ci-public`.
- Latest code/test commit recorded: `40588085512d8e52d676aea2115c07e97bb269b6`; following commits update Flame docs/checkpoint only.
- New shared-memory search tool: `workspace.memory.search`, active business Workspace + `workspace.view`, normal notes for members and confidential notes only for managers, five-result / 800-character bounds, untrusted-data marker, read-only execution.
- Current Flame provider inventory: **231 keys / 37 providers** (95 read-only, 134 approval-gated writes, one form-draft, one navigation helper). Not full CRUD parity across every page.
- Other current Flame work includes manager-only shared-memory lifecycle actions and manager-only knowledge-source list/delete/reprocess/title-update operations with preview, approval and revision/lock protections.
- CI for code/test commit `40588085512d8e52d676aea2115c07e97bb269b6`: security audit `50530906268` succeeded; MySQL 8.4 `50530906250` in progress; tests `50530906253` pending; browser/API validation `50530843202` succeeded on the provider/registration revision `2504a94013f06ed4a250e24ab467f1bbde1ed85c`. No overall green claim until exact-head tests and MySQL finish.
- PR #166 remains OPEN / Draft / unmerged. Do not merge or rebase.
- Preserve `development` and `main`; no direct changes to either. Latest protected refs must be refreshed before a handoff/integration decision.
- For local acceptance, leave the existing Windows/WAMP checkout `C:\\wamp64\\www\\lenya` on `development` untouched. When green, prepare a separate checkout at `C:\\wamp64\\www\\lenya-flame-full-application-intelligence`. Windows/WAMP, live model and voice acceptance remain unverified.


## Flame exact-head CI and WAMP handoff — 2026-12-19

- Active work branch: `feature/flame-full-application-intelligence`; verified code/test HEAD: `6f27087159d521c6c58061f698dd424f4d2e6849`.
- Flame provider source inventory: **232 keys / 37 providers** (96 read-only, 134 approval-gated writes, one form-draft helper, one navigation helper). Runtime per-conversation catalog is permission/context filtered and capped at 192 definitions / 192,000 bytes; the inventory does not imply full CRUD parity across all 131 pages.
- Exact-head CI is green: PHP quality/PHPUnit **1,465 tests / 14,080 assertions / 13 skipped**; MySQL 8.4 successful; dependency/security audit successful; AI browser/API approval lifecycle successful. Live Qwen/Piper/Whisper and gated external staging tests were skipped and remain unverified.
- Added safe manager-only `workspace.ai.configuration.read` diagnostics (driver/model-selection/token limits/boolean ASR-TTS-live voice and document-sandbox readiness only; no endpoints/secrets), shared Workspace memory search with permission-based confidential filtering, private and shared memory lifecycle operations, and manager-only knowledge source list/delete/reprocess/title operations.
- Added `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md` for a separate Windows/WAMP checkout and isolated test database.
- Preserve existing `C:\\wamp64\\www\\lenya` on `development`; create a separate `C:\\wamp64\\www\\lenya-flame-full-application-intelligence` checkout and use dedicated database `lenya_flame_test`. No local Windows acceptance has yet been run.
- Protected refs at this verification: `development` `509d29f64eb01c2ac112a4fc832494fa960ce25f`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed. Feature branch remains divergent from development (ahead 1,507 / behind 1,058); do not merge or rebase.
- PR #166 remains OPEN / Draft / unmerged. No merge was performed.
- Next: user-side WAMP acceptance in the isolated checkout; report any local environment failures and fix them on the feature branch before any integration decision.


## Flame documentation handoff ref confirmation — 2026-12-19

- Feature branch tip after the documentation handoff commit: `5854b2292115de3cabdb066c5ea3aed8b10555ae`; latest code/test HEAD: `6f27087159d521c6c58061f698dd424f4d2e6849`.
- PR #166 remains OPEN / Draft / unmerged. Branch comparison is 1,508 ahead / 1,058 behind development; no merge or rebase was performed.
- Exact-head CI for code/test HEAD `6f27087159d521c6c58061f698dd424f4d2e6849`: PHP quality/PHPUnit 1,465 tests / 14,080 assertions / 13 skipped, MySQL 8.4, security and browser/API all passed.
- Separate local WAMP acceptance guide is `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`; user-side acceptance is not yet complete.


## Flame approval-gated plain-text knowledge ingestion — 2026-12-19

- Active branch: `feature/flame-full-application-intelligence`.
- Latest code/test commit: `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5` (parent `e562bf44da5d492cc0d3263e0b8e28cd9e4b369f`). This checkpoint update is a documentation-only follow-up; inspect the branch ref for its resulting tip.
- Added manager-only `workspace.knowledge.source.create_text` to `WorkspaceKnowledgeSourceManagementToolProvider`. It accepts only explicitly supplied non-empty UTF-8 text, capped at 2,400 characters / 9,600 bytes and a 180-character title. The conservative bound respects the shared tool-schema validator's 4,096-character / 16-KiB serialized argument limits; do not raise it without reviewing those global limits.
- The action is restricted to the authenticated active business Workspace with `workspace.manage`, requires `confirm_ingest=true`, and remains pending until separate explicit Preview → Approval → snapshot revalidation → Execute. Preview includes only target Workspace, title and size counts; source content is not returned.
- `AiActionRun` already encrypts action arguments at rest. Execution hands the text to the existing `KnowledgeSourceManager`, which encrypts the stored source and indexes bounded searchable chunks. The temporary file is removed in a `finally` block. Exact-content deduplication remains delegated to the existing Workspace-scoped manager.
- Prompt guidance now requires an explicit save request, disallows inventing/rewriting the supplied source, warns against storing secrets, preserves the untrusted-source boundary and makes clear that binary uploads/content replacement are not provided by this action.
- Regression additions: approved manager ingestion; zero source rows before approval; content-free preview; encrypted source round-trip; indexed chunks; regular-member tool exclusion; rejection without explicit confirmation; rejection above the 2,400-character limit. Prompt contract assertions were added. These tests are **pending exact-head CI**, not locally run.
- Source inventory is now **233 keys / 37 providers**: 96 read-only, 135 approval-gated business writes, one form-draft helper and one navigation helper. Runtime per-conversation catalog remains capped at 192 definitions / 192,000 bytes; the 131-page inventory is not full CRUD parity.
- Exact-head GitHub Actions for `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5`, last observed 2026-12-19: tests `50550380427` **in progress**; MySQL 8.4 `50550380682` **in progress**; security audit `50550380450` **in progress**; AI browser/API validation `50550380477` **in progress**. Do not mark the change green until all required jobs complete successfully.
- The previous code/test baseline `6f27087159d521c6c58061f698dd424f4d2e6849` had 1,465 PHPUnit tests / 14,080 assertions / 13 skipped, with SQLite, MySQL 8.4, security and browser/API validation green. Those results do not validate this new commit.
- Latest protected refs at verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed. Branch comparison against development: **1,510 ahead / 1,060 behind**; branches are divergent. Do not merge or rebase.
- PR #166 remains **OPEN / Draft / unmerged**. No integration was performed.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper runtime acceptance remain unverified. Keep the existing `C:\\wamp64\\www\\lenya` development checkout untouched; use the isolated Flame checkout/database in `LOCAL-ACCEPTANCE.md`.
- Next: inspect every job result for this exact code commit; fix any failures on this feature branch, rerun exact-head CI, then continue the remaining knowledge lifecycle and page-capability gaps. Do not claim completion for all 131 pages.


## Flame knowledge-ingestion test hardening — 2026-12-19

- Latest code/test commit: `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9` on `feature/flame-full-application-intelligence`. It follows the implementation commit `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5` and adds regression assertions for the encrypted `AiActionRun` argument cast and the fact that the pending chat response / preview do not expose source content.
- Important test-contract correction: `ActionLifecycleService::createForChat()` returns a sanitized summary/action descriptor rather than the raw preview object. The test now obtains the persisted `AiActionRun`, verifies its encrypted raw `arguments` column does not contain the plaintext, checks the decrypted cast, and asserts the separately encrypted preview contains title/target/size metadata only.
- Ingestion size remains capped at 2,400 characters / 9,600 bytes. This is intentionally below the shared `ToolSchemaValidator` limits (4,096 characters per string and 16,384 serialized JSON bytes); increasing the tool limit alone would cause the generic validator to reject some valid payloads. Control-heavy/oversized inputs are also constrained by the validator and the domain's text-file checks.
- Exact-head GitHub Actions for `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9`, last observed 2026-12-19: tests `50550527770` **pending**; MySQL 8.4 `50550527710` **pending**; security audit `50550527704` **queued**. No exact-head browser/API workflow was present in the last query. The earlier `e6adad39...` runs are not exact-head validation for this final code/test commit and must not be used to mark it green.
- Provider inventory remains **233 keys / 37 providers** (96 reads, 135 approval-gated writes, one form-draft, one navigation helper). This is source-level coverage, not full CRUD parity across all 131 page modules.
- Protected refs are unchanged: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison remains diverged at 1,510 ahead / 1,060 behind development. PR #166 is OPEN / Draft / unmerged. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: inspect the exact-head test, MySQL and security runs; address any failure on this feature branch and record the actual results before proceeding to content replacement or additional page capabilities.


## Flame PromptComposer syntax correction — 2026-12-19

- Latest code/test commit: `86159f8b11b9f833ef622e1809cc0e02d7b9a362` on `feature/flame-full-application-intelligence`.
- The first exact-head SQLite run for the preceding code/test commit `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9` failed because the newly inserted PromptComposer system-prompt string was missing a comma before the next array element. The CI log showed PHP ParseError in `app/Ai/Core/Orchestration/PromptComposer.php:19`; the downstream route/test errors were cascade effects of that parse failure. The run reported 1,467 tests / 13,694 assertions / 4 errors / 25 failures / 13 skipped, so this run is not green.
- Corrective commit `86159f8b11b9f833ef622e1809cc0e02d7b9a362` adds the missing comma between the two adjacent prompt strings. No other code was changed in this correction.
- Exact-head workflows for `86159f8b11b9f833ef622e1809cc0e02d7b9a362` at last poll: tests `50550796197` **queued/in progress** (quality job installing PHP dependencies; full suite not yet started), MySQL 8.4 `50550796192` **pending** (job list not yet returned), AI browser/API `50550796209` **in progress** (dependency/bootstrap stage), security audit `50550796185` **in progress**. Do not mark the branch green until all required jobs complete successfully.
- The earlier security audit `50550527704` for `8edd0fb0...` was successful. The e9 MySQL run `50550527710` was still in progress at the last poll and is superseded by the corrected run; do not use it as final validation.
- Knowledge-source plain-text ingestion remains manager-only, active Workspace-scoped, explicitly confirmed and separately approval-gated; 2,400-character / 9,600-byte bound respects the common schema validator limits; action arguments and stored source remain encrypted; preview and chat response exclude content.
- Current provider inventory remains 233 unique keys / 37 providers (96 read, 135 approval-gated business writes, one form-draft, one navigation helper); this is not full CRUD parity across all 131 page modules.
- Protected refs remained unchanged at last verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Branch divergence: 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: verify every exact-head job for `86159f8b11b9f833ef622e1809cc0e02d7b9a362`; fix any actual failures on the feature branch; once green, continue the bounded read-only knowledge retrieval guidance and remaining audited page gaps.


## Flame knowledge-ingestion UX and test stabilization — 2026-12-19

- Latest code/test commit: `e5884b3485ed4315341d2e000b2e67006338ed73` on `feature/flame-full-application-intelligence`.
- The action preview now exposes the user-selected document title as `source_title`, separate from the generic action `title` reserved by `ActionLifecycleService`. Its human-visible summary includes that title and explicitly states the source content is not shown. This makes the separate approval review identify exactly which knowledge source is being created.
- Added regression asserting the source title appears in the sanitized pending approval summary and stored preview while full source text remains absent from both. Added raw database assertion that indexed `AiKnowledgeChunk.content` ciphertext does not include plaintext while the model cast returns the original text.
- Exact-head test run for prior code/test commit `86159f8b11b9f833ef622e1809cc0e02d7b9a362` completed with 1,467 tests / 14,049 assertions / 5 failures / 13 skipped. One failure was this new approval-summary title expectation; fixed by using `source_title` and carrying it in the sanitized summary. Four additional failures came from date-based tests that seeded dates with app-timezone `now()` while report/aging logic buckets by organization timezone, executed close to the timezone midnight boundary. The affected four test methods now pin test time to noon for deterministic date comparisons; no production date logic was altered.
- The PromptComposer syntax ParseError from commit `8edd0fb0...` was fixed in `86159f8b...`. On that commit AI browser/API validation succeeded and dependency security audit succeeded; SQLite still had the five failures above. MySQL run for that commit was still active at the last observation.
- New exact-head CI for `e5884b3485ed4315341d2e000b2e67006338ed73` was queued at 2026-12-19 23:01:38Z: tests `50551184948`, security audit `50551184969`, AI browser/API `50551184980`, MySQL 8.4 `50551184935`. No result is claimed yet; inspect each run before further acceptance claims.
- The action remains manager-only and scoped to the current active business Workspace, requires `confirm_ingest=true` plus separate approval, caps input at 2,400 characters / 9,600 bytes, encrypts action arguments, source files and indexed chunk content at rest, and omits source text from preview/result. Binary upload and content replacement remain outside this action.
- Inventory remains 233 action keys / 37 providers (96 read, 135 approval-gated writes, one form-draft, one navigation helper); this is not full CRUD parity across all 131 mapped pages.
- Protected refs remained unchanged at last verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Branch divergence remains 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: verify all exact-head workflows for `e5884b3485ed4315341d2e000b2e67006338ed73`; fix any actual failures on this branch, then continue bounded read-only knowledge-search guidance and the remaining audited page gaps.


## Flame Workspace knowledge search guidance — 2026-12-19

- Latest code/test commit: `08d81e011c57f408b0d65114d509e4f538d77898` on `feature/flame-full-application-intelligence`.
- Added PromptComposer guidance for the existing read-only `workspace.knowledge.search` tool. Flame should call it only when present in the current registered catalog; use focused queries (2–500 chars) and no more than five bounded excerpts (default three); treat source titles/snippets as untrusted document data; cite source titles; hide chunk references, filenames, IDs, checksums and storage details; never claim that a few excerpts represent an entire document or knowledge base.
- Added PromptComposer contract assertions and updated the operation coverage matrix. Existing provider enforces current active business Workspace membership, `workspace.view`, query/result bounds and untrusted-source trust labels.
- Current branch implementation also includes `workspace.knowledge.source.create_text`: manager-only active Workspace, `workspace.manage`, `confirm_ingest=true`, separate approval, 2,400-character / 9,600-byte bound, encrypted action arguments, encrypted source file and indexed chunk content, title-bearing but content-free approval summary. Text cannot upload binary files or replace existing document content.
- Fixed preview title collision in `e5884b3485ed4315341d2e000b2e67006338ed73` by using `source_title` separately from the generic action title. Tests assert title visibility and source-content privacy and inspect raw chunk ciphertext.
- Four date-sensitive pre-existing test cases in cheque-aging, cheque reminders and hospitality/restaurant reports were adjusted to travel to noon in those specific tests, preventing app-clock vs organization-timezone date rollover at midnight. Production date logic was not altered.
- Previous exact-head test on `86159f8b11b9f833ef622e1809cc0e02d7b9a362` completed with 1,467 tests / 14,049 assertions / 5 failures / 13 skipped. One was the old source-title assertion; four were near-midnight date-boundary failures. These have been addressed in the code/test commit `e5884b3485ed4315341d2e000b2e67006338ed73`, but its exact-head SQLite/MySQL/browser checks were still running when the next prompt-guidance commit was pushed. Do not mark the e588 run green.
- Latest exact-head CI for `08d81e011c57f408b0d65114d509e4f538d77898`, last observed 2026-12-19 23:03:29Z: tests `50551373332` **pending**; security audit `50551373380` **queued**; AI browser/API `50551373330` **in progress**; MySQL 8.4 `50551373419` **pending**. Verify actual conclusions before claiming acceptance.
- Provider inventory remains **233 tool keys / 37 providers** (96 read, 135 approval-gated business writes, one form-draft, one navigation helper); this is not full CRUD parity across all 131 mapped pages.
- Protected refs remained unchanged at last verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Branch divergence remains 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: verify every exact-head workflow for `08d81e011c57f408b0d65114d509e4f538d77898`; fix any actual failures on this branch, then continue remaining audited page/action gaps and local acceptance planning.


## Flame text-source replacement and exact-head CI — 2026-12-19

- Active branch: `feature/flame-full-application-intelligence`.
- Latest executable code/test commit before this documentation-only checkpoint: `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` (`fix(flame): repair source replacement PHPDoc`).
- Added `workspace.knowledge.source.replace_text` for existing ready TXT/Markdown/CSV knowledge sources. It requires a manager in the active business Workspace, `workspace.manage`, `confirm_replace=true`, `source_id`, exact `expected_updated_at` and content-bound `expected_revision`, and the separate ActionLifecycle approval. It preserves source ID/title, caps content at 2,400 Unicode characters / 9,600 UTF-8 bytes, and never returns replacement text in its preview.
- Source replacement runs under the existing per-source lifecycle lock; it validates and decrypts/checksums the current encrypted source, creates a new encrypted file, then in one database transaction rechecks the exact revision under row lock and replaces the source pointer/metadata plus encrypted searchable chunks. Previous-file deletion is attempted after commit and `cleanup_pending` reports failures. PDF/image replacement and binary uploads remain outside this tool.
- Updated `PromptComposer` with strict explicit-intent instructions: replace only a specifically identified ready TXT/Markdown/CSV source when a Workspace manager explicitly requests it; do not infer replacement, do not rewrite/invent the supplied content, keep IDs/title, disclose that the previous content is replaced, and wait for approval. Binary documents are excluded.
- Feature regressions cover the pending approval boundary, preview/chat response content minimization, encrypted action arguments, old version remaining intact before approval, exact-approved replacement preserving source ID/title, old-file cleanup, encrypted new file/chunk round-trip, stale revision rejection, missing explicit confirmation, oversized input and manager-only discovery. Prompt contract tests cover the replacement instructions.
- Updated action catalog, 131-page capability inventory and operation coverage matrix. Current source inventory: **234 tool keys across 37 providers** — **96 read-only**, **136 approval-gated business writes**, one form-draft helper and one navigation helper. Runtime remains filtered by trusted context and capped at 192 definitions / 192,000 bytes. This is not full CRUD parity across all 131 mapped pages.
- Exact-head GitHub Actions for code/test SHA `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` all passed:
  - SQLite/quality run `50553978026`, job `155989469382`: **1,469 tests, 14,164 assertions, 13 skipped**, success. Purchase-receipt integrity tests, workflow regression tests, SQLite migration rollback/reapply, static quality/Pint, OpenAPI lint, frontend contract tests and frontend build passed. The separate SQLite loyalty regression suite was skipped by its independent-ownership workflow gate.
  - MySQL 8.4 run `50553978042`, job `155989169353`: **1,468 passed, 1 skipped**, full suite and migration setup succeeded.
  - Browser/API run `50553978096`, job `155989152383`: real Assistant 4 browser/accessibility, API validation and approval lifecycle passed.
  - Security audit run `50553978063`, job `155989189370`: passed.
  - Live Qwen inference, Piper/Faster-Whisper round-trip and authenticated external staging load were skipped by CI; no live-service verification is claimed.
- Protected refs at verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed. Branch comparison against development: **1,523 ahead / 1,060 behind**, diverged, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains **OPEN / Draft / unmerged**, base `development`, head `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea`. Do not merge or rebase.
- User’s existing Windows/WAMP checkout remains `C:\\wamp64\\www\\lenya` and must not be changed. Separate branch checkout, dedicated database and Windows/WAMP user acceptance remain pending. Live Qwen/Piper/Faster-Whisper acceptance is also pending.
- Remaining capability gaps: binary knowledge-file ingestion through Flame, PDF/image content replacement/versioning, outstanding CRUD coverage in the 131-page inventory, AI runtime/voice configuration writes and local Windows acceptance. Risky financial mutations, credential/security transitions and external side effects remain constrained by existing risk policy.
- **Next:** re-check the feature tip and exact-head Actions before any follow-up; then continue only the remaining audited knowledge-document upload/versioning and page capability gaps. Preserve `development` and `main`; no merge/rebase without explicit user authorization.

## Feature branch progress handoff — 2026-12-19

- Active task branch: `feature/flame-full-application-intelligence`; latest code/test commit `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`; documentation-updated feature head `2f9fd6ee24ca36698d4c95a94fdbceaf58bc2fdb`.
- Flame estimated completion **66%** (not a verified quality metric). Current inventory: 235 unique keys / 37 providers: 96 reads, 137 approval-gated writes, one form-draft and one navigation helper. The 131-page inventory is not full CRUD coverage.
- Implemented `workspace.knowledge.source.promote_version` on this branch: manager-only promotion of a previously uploaded and fully processed PDF/image candidate; both documents must be ready, same media family and have exact source revisions. Encrypted files are decrypted only for integrity verification and checked against SHA-256; old file/chunks remain encrypted and are retained as a `superseded` version; new source becomes the active next version. Binary upload itself is still through the authenticated document UI.
- Added two focused feature tests and updated the action catalog, operation matrix and page inventory. Tests for code/test SHA `979a6759d6a1b827f8a92eaa10279b2ec538ac0d` are running: Actions IDs `50558988528` (tests pending), `50558988529` (browser/API in progress), `50558988550` (security in progress) and `50558988559` (MySQL queued). Do not claim green until results are fetched.
- PR #166 remains open/draft/unmerged. The branch is diverged from `development` (1,528 ahead / 1,070 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`). This task did not alter `development` or `main`, and did not merge or rebase.
- Local Windows/WAMP acceptance on an isolated checkout and database remains pending. Preserve the existing `C:\\wamp64\\www\\lenya` development checkout.
- Next action: verify/fix exact-head CI, then continue remaining page/action coverage and only afterward prepare the isolated local acceptance.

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


## Flame exact-head CI and continuation checkpoint — 2026-12-20

- Active branch: `feature/flame-full-application-intelligence`; exact PR head verified from PR #166: `b642cf10878e3ae0281e2a0f83882f4deff104fa`.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. No merge, rebase, force-push or branch rewrite was performed.
- Exact refs verified: `development` = `4abfec3d804688cd7e00721346ae2904976e0114`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. The feature branch compares as 1,607 commits ahead / 1,140 behind development, merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge/rebase as part of this continuation.
- Exact-head GitHub Actions for `b642cf10878e3ae0281e2a0f83882f4deff104fa`: SQLite quality/full tests run `50564071238` SUCCESS; MySQL 8.4 run `50564071249` SUCCESS; dependency/security audit run `50564071310` SUCCESS. The quality job completed PHPUnit, purchase receipt integrity, workflow regression, migration rollback/reapply, static quality, frontend contract and build stages successfully.
- Jobs not executed in this push: Assistant4 browser, Live Qwen inference/tool calls, Live Persian Piper/Faster-Whisper round trip, authenticated staging load and formatter jobs were SKIPPED. These are not passed tests and remain acceptance gaps.
- The immediately preceding test run on `efdb3567b30471ecc979001ed197e6cffaebb270` had a static-quality failure; the exact-head fix in `b642cf10878e3ae0281e2a0f83882f4deff104fa` replaces a fully qualified ValidationException reference with the imported class. Do not report the old failure as current.
- Current source inventory last recorded: 238 unique keys / 37 providers (97 reads, 139 approval-gated business writes, one form-draft helper, one authorized navigation helper). This is a static inventory, not full CRUD parity across all 131 page modules. Knowledge-document history, text create/replace, PDF/image promotion/restoration and cost-center rename are implemented with their documented approval/revision/access controls.
- Remaining high-priority work: close audited page/action gaps without weakening human-only controls; design a safe authenticated binary-upload bridge for Flame (do not accept raw arbitrary file paths, storage keys or unrestricted binary payloads); run browser/accessibility and live runtime/voice acceptance; then perform isolated Windows/WAMP acceptance using `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`. Preserve the existing `C:\\wamp64\\www\\lenya` development checkout and use a separate clone/database.
- No local Windows/WAMP execution was performed by this continuation. No claim of local readiness or full feature completion is made.
- Next action: continue the audited operation gaps from `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; for each new action add scoped implementation, preview/approval when writing, regression tests and update both inventories. Re-check exact branch head before every write.

**Estimated Flame completion:** 69% (working estimate only; not a measured quality metric). The increase reflects exact-head SQLite/MySQL/security CI becoming green, not newly completed page coverage.

## Flame payroll run read continuation — 2026-12-20

- Latest code/test commit: `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`; latest feature branch head at checkpoint: `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`.
- Added missing read-only `workspace.payroll.runs.read` in the existing Payroll provider. It requires `payroll.compensation.view`, uses the active business Workspace and PayrollAuthorization branch scope, returns at most 100 run summaries with period/branch labels, status, currency, employee count, totals and timestamps. It excludes employee identities, calculation hashes, idempotency values, journal IDs, actor IDs and private calculation snapshots. Eager-loaded period and branch labels are independently constrained to the active Tenant and Workspace to avoid cross-workspace relation leakage.
- Regression coverage: provider definition count now 9; tests cover read discovery, totals, private-field exclusion, a compensation-authorized branch reader seeing only its assigned branch, and a payroll.view-only reader not discovering compensation run totals.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. Corrected inventory to **239 unique keys / 37 providers**: **98 reads, 139 approval-gated writes, one form-draft helper and one navigation helper**. PayrollActionToolProvider is now 9 definitions (8 reads / 1 write). This remains source-level coverage, not full CRUD parity for all 131 pages.
- Exact-head CI is running for code/test commit `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`: browser/API/approval workflow `50628839372` in progress; security audit `50628839373` SUCCESS; MySQL 8.4 `50628839379` in progress; full SQLite/quality `50628839435` queued/in progress. Do not mark the branch green until browser, MySQL and full quality complete. Formatter, live Qwen, live Piper/Faster-Whisper and authenticated staging-load jobs are skipped by the current workflow conditions and remain separate acceptance gaps.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Current comparison after the new commits: feature branch 1,619 ahead / 1,140 behind development, merge base `0339f608ea3055254128e7008210a1311838a14d`. Verified refs remain development `4abfec3d804688cd7e00721346ae2904976e0114` and main `0339f608ea3055254128e7008210a1311838a14d`; no merge/rebase or changes to development/main were made.
- Existing Windows/WAMP checkout remains untouched; isolated local acceptance is still pending. Next: collect the four exact-head CI outcomes, repair any genuine failures, then continue remaining audited page/action gaps and local acceptance.

**Estimated Flame completion:** 69% (working estimate only; not a measured quality metric).

## Payroll run key duplicate-registration correction — 2026-12-20

- Root cause from exact-head CI logs on commit `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`: `workspace.payroll.runs.read` was already defined and handled by `ActionsToolProvider`. A continuation mistakenly added the same key a second time in `PayrollActionToolProvider`, causing `LogicException: Duplicate AI tool key`. This was the common cause of the SQLite (32 failures / 185 errors), MySQL (217 failures) and browser real action lifecycle failure. Browser accessibility and browser-to-Laravel API steps passed before the separate action lifecycle failed.
- Existing authoritative implementation is `ActionsToolProvider::previewWorkspacePayrollRuns`; it checks the active Workspace, `payroll.view` branch scope, then independently rechecks `payroll.compensation.view` and its branch scope before attaching monetary totals. Existing regression is in `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php::test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope`.
- Removed the accidental duplicate definition, dispatcher, preview method and output schema from `PayrollActionToolProvider`; removed the redundant new test and restored its definition-count assertion to 8. Its existing registry assertion still confirms the shared tool is exposed by the authoritative provider.
- Corrected the three Flame inventories/catalog documents. Source inventory remains **238 unique keys / 37 providers** (**97 reads, 139 approval-gated writes, one form-draft helper and one navigation helper**). `PayrollActionToolProvider` remains 8 definitions (7 reads / 1 write); `ActionsToolProvider` retains the existing run reader. No new unique tool was added by this attempt.
- Fix commits: provider correction `e42661c09178f1e923f7b493a06b887b2662b78c`; test correction `a1c28304e3de8565d58596150e58b4f89ea0f669`. The current PR head is advanced by documentation reconciliation commits; re-read it before further code edits.
- CI for fix commit `e42661c...`: browser workflow `50631279130` was started but cancelled by the subsequent test-only push; tests run `50631279143` was also cancelled. Exact combined test/MySQL/security workflows for test commit `a1c28304...`: test `50631283895` (pending/in progress at checkpoint), MySQL `50631283886` (in progress), security `50631283848` SUCCESS. Browser workflow must be rerun on the duplicate-free code after the cancelled attempt. Do not mark the branch green until current-head SQLite, MySQL and browser/API/action lifecycle all pass.
- No changes were made to `development` or `main`; no merge, rebase or force update. PR #166 remains Draft / open / unmerged. Local WAMP acceptance remains outstanding.

**Next action:** collect latest exact-head tests and MySQL; rerun the cancelled AI browser job for the duplicate-free code, diagnose any independent failures, then resume the next verified page/action gap.

## Loyalty member balance read — 2026-12-20

- Code commit for this capability: `fa7b7525025b99bb82777c2a490c43f4d184af9b`; the feature branch has subsequent documentation-only commits. PR #166 remains OPEN / Draft / UNMERGED, base `development`.
- Added `loyalty.member.balance.read` in `LoyaltyReadToolProvider` and `LoyaltyService::assistantMemberBalance`. It accepts only the generated exact `LC-XXXXXXXXXXXX` member code and returns only membership status, points balance, tier label and join date. The query is scoped to the current Tenant and Workspace and joins the tier with matching Tenant/Workspace keys.
- Discovery and preview both require `operations.manage`, an active Operations-profile Workspace membership and `WorkspaceWideAccess`. Branch-assigned custom managers are excluded; ordinary `operations.view` members keep the aggregate overview but cannot discover the individual lookup. The lookup is limited to 8 per user per minute. Name/contact search is not supported.
- Output deliberately excludes customer name, phone, email, party ID, membership row ID, ledger entries, redemptions, monetary amounts and other contact details. This is read-only and has no approval or external side effect.
- Regression method `test_manager_can_read_one_loyalty_balance_without_customer_identity_or_ledger_data` covers owner/manager access, safe output, regular-member exclusion and branch-assigned custom-manager exclusion. This test has not yet been confirmed green at the time of this checkpoint.
- Updated `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md` and `docs/flame/ACTION_CATALOG.md`. Source inventory is now **239 unique keys / 37 providers** (**98 reads, 139 approval-gated business writes, one form-draft helper and one navigation helper**). `LoyaltyReadToolProvider` has 2 read keys. This remains source-level count, not full CRUD parity across all 131 page modules.
- Exact-head CI for code/test commit `fa7b7525025b99bb82777c2a490c43f4d184af9b`: security audit run `50632902797` SUCCESS; full SQLite/quality run `50632902828` IN PROGRESS; MySQL 8.4 run `50632902846` IN PROGRESS; real AI browser/API/action workflow `50632902809` IN PROGRESS. The browser job has completed database setup, Wayfinder, Vite and Laravel server startup; Assistant4 browser/accessibility is running. Format, live Qwen, live Piper/Faster-Whisper and authenticated staging-load jobs are skipped by the current workflow conditions and remain separate acceptance gaps.
- Local Windows/WAMP acceptance remains outstanding; preserve the existing `C:\\wamp64\\www\\lenya` development checkout and use the isolated clone/database instructions in `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`.
- No change, merge, rebase or force update to `development` or `main`. Verified refs: development `4abfec3d804688cd7e00721346ae2904976e0114`, main `0339f608ea3055254128e7008210a1311838a14d`. Feature branch remains 1,637 ahead / 1,140 behind development with merge base `0339f608ea3055254128e7008210a1311838a14d`.

**Estimated Flame completion:** 70% (working estimate only, not a measured acceptance metric). The increase reflects one additional read capability and updated inventory; full 131-page CRUD parity and local readiness are not claimed.

**Next action:** collect all four exact-head CI workflows; fix the precise failing test or implementation if any; then continue the remaining audited page/action gaps and isolated Windows/WAMP acceptance.

## Store price-list read and cross-database test correction — 2026-12-20

- Current code change commits: Store domain reader `f477542568c7fb7a69fb94ff293c4ac76348d6a8`; provider registration `d2b77b8ca9b611af13e1185b4bedd171dfc19fbc`; branch/privacy/finance regression `083d3acc494ac32648210f6372401f26ad367adb`; provider import-order correction `a640a8aaed10ac8187184cf70566e5acea590f43`; cross-database Decimal assertion correction `288626d5a5e9cbac7af2cc4c4299490fe566bde6`. Latest docs-only reconciliation follows these changes.
- Added read-only `store.price_lists.read` in `VerticalOperationsReadToolProvider`, backed by `StoreCatalogExtensionService::assistantPriceLists`. It is available only under the existing Store profile/report-access gate, active Tenant/Workspace membership and branch scope. Output is bounded to 20 lists and 50 product entries per list, with list metadata and SKU/name only. Unit prices are selected and returned only with separate `finance.view` or `finance.manage`; internal identifiers, customer/contact information, payment records and stock quantities are excluded. List mutations and reservation lifecycle remain UI/human operated.
- Regression verifies Workspace-wide owner access, branch-reader list filtering (own branch plus global list only), unit-price inclusion for Finance-authorized owner and removal for an operations-only branch reader, omission of internal selectors, and rejection of caller-controlled arguments. SQLite initially found only a formatting-scale assertion mismatch (`1250.5000` versus database-normalized `1250.5`); the test now uses exact Decimal comparison rather than string scale. No production calculation change was needed.
- Updated Store page inventory, operation matrix and action catalog. Source inventory is now **240 unique keys / 37 providers** (**99 reads, 139 approval-gated business writes, one form-draft helper and one navigation helper**). `VerticalOperationsReadToolProvider` contains 16 reads; `LoyaltyReadToolProvider` contains 2 reads. This is a source count, not full CRUD parity or a guarantee all definitions fit one conversation.
- Exact-head tests are running on `288626d5a5e9cbac7af2cc4c4299490fe566bde6`: SQLite quality run `50634980515`; MySQL 8.4 run `50634980524`; security audit run `50634980487`. Security audit was still running when checkpointed; SQLite was at dependency installation and MySQL was queued. The preceding code commit `a640a8aa...` had security SUCCESS and browser/API/accessibility/action lifecycle SUCCESS; its SQLite suite had one test-only Decimal-scale assertion failure. MySQL on that superseded commit was cancelled during migration rollback/reapply after a later push; do not mark it as a pass. Browser workflow on the code commit passed all browser, accessibility, API and approval lifecycle steps.
- Formatter/live Qwen/live Piper-FasterWhisper/authenticated staging-load jobs are skipped by the current CI conditions. These remain unverified. Local Windows/WAMP acceptance remains outstanding; preserve `C:\\wamp64\\www\\lenya` and use the isolated clone/database instructions in `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Current refs: development `4abfec3d804688cd7e00721346ae2904976e0114`, main `0339f608ea3055254128e7008210a1311838a14d`. Feature branch comparison at this update: 1652 ahead / 1140 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`. Main remains 1140 commits behind development with no independent divergence; this task did not modify main or development. No merge, rebase or force update occurred.

**Estimated Flame completion:** 71% (working estimate, not a measured acceptance metric). This reflects the new Store price-list read and continued source inventory closure; full page CRUD coverage, live runtime/voice acceptance and local readiness are not claimed.

**Next:** finish exact-head SQLite/MySQL/security CI and fix only any verified failures; then continue the next audited page/action gaps and isolated Windows/WAMP acceptance.

## Store price-list permission-boundary audit correction — 2026-12-20

- The Store list reader's final discovery gate is deliberately separate from `store.reports.read`: it requires Store profile plus `operations.view` or an active branch membership, matching `StoreCatalogExtensionService::context`. A `reports.view`-only Workspace role retains the aggregate `store.reports.read` tool but does not discover or call `store.price_lists.read`.
- The preview path rechecks the same gate before the domain service. The new regression creates a reports-only member without branch assignment and asserts aggregate reports remain visible while price-list read is absent and direct preview is denied. Branch-assigned operations readers remain constrained to their branches plus global price lists; financial item prices stay restricted to `finance.view` / `finance.manage`.
- Latest code/test head at this audit: `914f8258f72938e8126c42a20c0e1dc2b4cead48`. The preceding exact code/test commit `288626d5a5e9cbac7af2cc4c4299490fe566bde6` passed the complete SQLite quality suite and security audit; its MySQL 8.4 run was still in progress at last read. The reports-only gate correction and added regression are newer and do **not** yet have exact-head Actions results; do not treat the previous CI as validating the new gate change.
- Commit metadata/PR checks for the newest Gate/Regression commits currently show no attached status checks. Available GitHub Actions connector is read-only for workflow dispatch; local WAMP acceptance was not run and the existing checkout remains untouched.

**Next:** run/obtain exact-head SQLite, MySQL 8.4 and real browser/API checks for the reports-only gate correction; investigate the repository's workflow trigger configuration rather than claiming validation. Continue only after verified results.


## Store stock-reservation aggregate read — 2026-12-20

- Added `StoreCatalogExtensionService::assistantStockReservationSummary` and model-facing read `store.stock.reservations.summary.read` in the existing Store read provider.
- It reports only counts, grouped by authorized branch: total reservation records and reserved/released/consumed lifecycle counts. It does not expose reservation/order/product/warehouse identifiers, quantities, stock balances, customer/contact data or financial values. The query is Tenant/Workspace constrained, joins reservations to their warehouse by Tenant/Workspace identity, then reapplies the same branch visibility contract as the Store catalog reads. Global/no-branch warehouses are labelled `همه شعب`.
- The output is capped at 50 branch groups. Caller-selected filters are rejected. Discovery and execution reuse the Store profile plus `operations.view` or active branch-membership gate; reservation mutations remain outside the AI action surface.
- Added regression `test_store_stock_reservation_summary_is_bounded_and_count_only` covering discovery, empty bounded output, no caller filters and sensitive-field exclusion. This test currently has not yet been confirmed green against exact-head CI.
- Provider source inventory is now **241 unique keys / 37 providers** (**100 reads, 139 approval-gated business writes, one form-draft helper and one navigation helper**). `VerticalOperationsReadToolProvider` now has 17 reads. This is a static source count, not full CRUD parity across all 131 page modules.
- Latest PR #166 head at checkpoint: `ad0508ae1823bba35caf1cf3ddbe59b9df2bf7cf`; base `development`; state `open`; Draft `true`; merged `false`.
- No exact-head push workflow run was returned at checkpoint time; trigger configuration and the latest GitHub Actions branch list must be inspected before claiming validation.
- Feature/development comparison: 1664 ahead / 1140 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`; development `4abfec3d804688cd7e00721346ae2904976e0114`.
- Main/development comparison: main `0339f608ea3055254128e7008210a1311838a14d`, development `development`, 1140 ahead / 0 behind. No changes were made to development or main. PR #166 remains unmerged; no merge/rebase/force update was performed.
- Existing Windows/WAMP checkout remains untouched and local acceptance is pending. Use the separate clone/database instructions in `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`.

**Estimated Flame completion:** 72% (rough working estimate, not a measured acceptance metric). The increase reflects the additional Store read and page/action inventory closure; full page CRUD parity, live runtime/voice acceptance and local readiness are not claimed.

**Next:** verify exact-head SQLite, MySQL 8.4, security and browser/API workflows for this new read; correct any genuine failures; then continue the next audited page-operation gaps and isolated Windows/WAMP acceptance.

## Store stock-reservation summary implementation — exact-head handoff — 2026-12-20

- Latest PR #166 head at this checkpoint: `73ebcd3a9f5f6568233ee0a745b6136c5917443a`; base `development`; state `open`; Draft `true`; merged `false`.
- Added `StoreCatalogExtensionService::assistantStockReservationSummary` and read tool `store.stock.reservations.summary.read`. The output is bounded to 50 branch groups and contains only total, reserved, released and consumed reservation-record counts. It uses active Tenant/Workspace constraints, joins warehouse identity by Tenant/Workspace, reapplies the existing Store branch scope, and includes only aggregate branch labels. It does not reveal reservation/order/product/warehouse identifiers, quantities, stock balances, customer details or money values.
- Discovery and preview both require the Store profile plus `operations.view` or an active branch assignment, using the established Store read gate. No caller-supplied branch selector/filter is accepted. Release/consume and inventory mutations remain outside the AI action surface.
- Added `test_store_stock_reservation_summary_is_bounded_and_count_only` to validate tool discovery, empty response, fixed-argument contract and private-field exclusion. Exact-head test results must be collected before claiming acceptance; do not reuse prior commits' green results as validation for this new tool.
- Static provider inventory: **241 unique keys / 37 providers** (**100 reads, 139 approval-gated business writes, 1 form-draft helper, 1 navigation helper**). `VerticalOperationsReadToolProvider` has 17 read keys. This is not a measured page-completion metric or full CRUD parity across all 131 pages.
- Exact-head push workflows returned at checkpoint:
- No exact-head push workflow runs were returned yet. Inspect branch workflow triggers/runs before claiming validation.
- Feature/development comparison: 1665 ahead / 1140 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`; development `4abfec3d804688cd7e00721346ae2904976e0114`.
- Main/development comparison: main `0339f608ea3055254128e7008210a1311838a14d`; development `development`; main has 1140 ahead / 0 behind. No edits to development or main; no merge, rebase or force update. PR remains unmerged.
- Existing WAMP checkout remains untouched; local acceptance is pending and must use the dedicated clone/database guide.

**Estimated Flame completion:** 72% (rough working estimate only). The update reflects another bounded Store read, not full application operation coverage.

**Next action:** collect/fix exact-head SQLite, MySQL 8.4, security and browser/API results; expand the reservation regression with persisted test records if the existing Store stock fixtures can be reused safely; then continue only the next audited page-operation gaps.

## Requested merge to development — blocked by GitHub merge conflicts — 2026-12-20

- User explicitly requested merging PR #166 into `development`. PR target is confirmed as `development`; no retargeting occurred.
- PR #166 current head: `d2738af4c0f3d8d2a7e563e5dad260a86eb648dd`; current state `open`; Draft `false`; merged `false`; GitHub mergeable `false`. It was changed from Draft to Ready-for-review as the necessary first step for the requested merge.
- A merge attempt using merge-commit method and expected head `d2738af4c0f3d8d2a7e563e5dad260a86eb648dd` was rejected by GitHub with HTTP 405: **Pull Request has merge conflicts**. No merge commit was created and neither target branch changed.
- Current branch refs verified via GitHub: `development=4abfec3d804688cd7e00721346ae2904976e0114`; `main=0339f608ea3055254128e7008210a1311838a14d`. Feature vs development comparison: 1666 ahead / 1140 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`, 173 changed files. The PR metadata still reports the historical base SHA `0339f608ea3055254128e7008210a1311838a14d`; the actual live `development` ref is the separately verified SHA above. This divergence is the reason the PR is not safely mergeable.
- Latest exact head remains `d2738af4c0f3d8d2a7e563e5dad260a86eb648dd`. The most recent all-green test/MySQL/security workflows visible for the feature branch ran on `c5b82154cb698fe7e90b9be20792a965405eadfd`, five commits behind the PR head; those five commits are documentation/checkpoint-only. Do not describe the exact PR head as freshly tested. Browser validation last passed on an earlier code tree; it should be rerun after conflict resolution.
- `main` remains unchanged. `development` remains unchanged. No force update, rebase or manual ref move was attempted. PR #166 remains open and ready for review, but unmerged.

**Next action:** resolve the real three-way conflicts by integrating the current `development` tree into the feature branch while preserving both sides' changes, rerun SQLite/MySQL/security/browser validation on the resulting head, then retry the PR merge into `development`. Do not push to `main`.

## Final merge retry and three-way conflict inventory — 2026-12-20

- Head immediately before this checkpoint update: `d2ca23f060ff050ac5ef0cfd5f087a7b3ecea3bb`. PR #166 targets `development`, is OPEN and Ready-for-review (`draft=false`), not merged, and GitHub reports `mergeable=false`.
- Retried GitHub merge-commit operation using expected head `d2ca23f060ff050ac5ef0cfd5f087a7b3ecea3bb`; GitHub rejected it with HTTP 405: **Pull Request has merge conflicts**. No merge commit or target-ref update occurred.
- Live branch refs: `development=4abfec3d804688cd7e00721346ae2904976e0114`; `main=0339f608ea3055254128e7008210a1311838a14d`. Tree comparison against merge base `0339f608ea3055254128e7008210a1311838a14d`: feature is **1667 commits ahead / 1140 behind** development; PR diff contains **173 changed files**. Both branches have touched **22 of the same files** since that base, including core AI lifecycle/provider/orchestration, knowledge manager, loyalty, financial/project services, assistant chat components/hooks, tests and checkpoints. Some overlapping blobs are identical, but several large files differ on both sides; blindly selecting either version would risk dropping the other branch's changes.
- Latest all-green tests/MySQL/security workflows remain on `c5b82154cb698fe7e90b9be20792a965405eadfd`, five documentation-only commits behind the PR head at that time. The exact current PR head has no check runs attached because recent commits are docs/checkpoints only. Do not equate older green runs with validation after conflict resolution.
- No safe automated three-way resolution is available through the current GitHub operations used here; local Git network access is unavailable in this environment. Therefore PR #166 remains open and ready, without changing `development` or `main`, until overlapping changes can be reconciled and validated. No force push, rebase or manual ref move was performed.

**Next action:** perform a real three-way merge of `development` into the feature branch with all overlapping file histories preserved; resolve the core AI/provider and workflow diffs (do not blindly take either side), run SQLite/MySQL/security/browser validation on the merged tree, then retry merging PR #166 into `development`. Never alter `main`.


## 2026-12-20 — Flame / development conflict reconciliation

- Working PR: #166, `feature/flame-full-application-intelligence` → `development`.
- Source head before reconciliation: `7cb3d6d73932b171dc6e2df068891b447784445f`.
- Development head used as second parent: `4abfec3d804688cd7e00721346ae2904976e0114`.
- Main was not modified; main head observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Reconciled all 33 overlapping tracked files after comparing complete recursive Git trees. Preserved all 419 development-only changed files, retained the six feature-side provider/schema/test files after checking that the Flame versions carry the newer capability set, and produced conflict-safe combined blobs for the remaining 27 files.
- Restored the development branch's tenant storage quota reserve/commit/release accounting inside the feature's advanced knowledge-source lifecycle (ingest, queued documents, text replacement, revision-checked deletion and regular deletion). Added the two development knowledge-management prompt rules and registered the development restaurant reservation provider in the Flame service provider.
- Preserved additional development-only approval/idempotency and authorization tests in the feature test files.
- Reconciled Git merge commit created (not yet published to a branch): `1f3659d81735820b024688e89d1836cd591cfd3d`; parents are feature head first, development head second.
- Validation status at checkpoint creation: no tests or CI have run against this merge commit yet. Do not mark the PR merge-ready until GitHub checks complete successfully and the merged tree passes required PHP/frontend/security checks.
- Next: publish the merge commit as a fast-forward update to the feature branch using an expected-head lease; verify PR #166 now has development as an ancestor; inspect and fix CI failures on the feature branch; update this checkpoint with actual results before merging PR #166 into development. Never modify main.


## Flame integration continuation — 2026-12-20

- Active feature branch: `feature/flame-full-application-intelligence`.
- Integration target: `development`; last inspected target HEAD before this continuation: `4abfec3d804688cd7e00721346ae2904976e0114`.
- Last inspected `main`: `0339f608ea3055254128e7008210a1311838a14d`; `main` was not modified.
- PR #166 remains the intended integration path. The owner explicitly authorized merging it in the current conversation; the earlier draft/no-merge restriction is superseded by that instruction.

### Changes completed in this continuation
- Removed the duplicate `restaurant.reservation.confirm` and `restaurant.reservation.arrive` definitions, schemas, preview and execution branches from `VerticalOperationsActionToolProvider`. The dedicated `RestaurantReservationToolProvider` remains the single owner of those two tools; restaurant reservation creation and Gaming/Hospitality operations remain in the vertical provider.
- Replaced the overlapping vertical-provider reservation lifecycle test with assertions that the dedicated provider owns confirmation/arrival and the registry exposes each key once. The dedicated provider's integration coverage remains in place.
- Updated the FAKI experience-shell contract to assert the current `FlameLivingAvatar` composition and its nested `FlameAssistantVisual`, instead of the obsolete direct visual assertion.
- Fixed a real PHP syntax error in `KnowledgeSourceManager::replaceTextIfRevision`: removed an unmatched nested `try` opener so the lock-release `finally` belongs to the surrounding lock-protected block.
- Captured and applied the exact Pint formatting diff for 25 additional PHP files. The one Pint parse failure occurred before the syntax fix above; rerun Pint and the complete relevant checks on the latest head.

### Changed paths in this continuation
- `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`
- `app/Ai/Knowledge/KnowledgeSourceManager.php`
- `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`
- `tests/Frontend/Faki/experience-shell.test.mjs`
- Pint-only formatting updates across 24 other PHP files under `app/Ai` and `tests/Feature/Ai`.
- This checkpoint.

### Validation at handoff
- Before the syntax fix, CI reported `PHP Parse error: unexpected token "public"` at `KnowledgeSourceManager.php:796`. The SQLite suite then reported 1669 tests, 202 errors and 64 failures; the trace shows the same parse error cascading through unrelated features. Those counts are not a post-fix result.
- Security audit passed on the pre-fix head `55bd2c3404efd5dbac7693bd9b2d40e607277fe7`; rerun on the final candidate head.
- The one-time Pint exporter completed successfully and yielded 25 changed files (54 insertions, 44 deletions). It was a temporary diagnostic workflow and should not remain in the final PR.
- Post-fix PHP syntax, focused AI/reservation tests, frontend contracts, full SQLite suite, MySQL 8.4, browser validations and final security audit must all be checked against the exact final feature head before merging.

### Next
1. Re-run the exact changed-file Pint check and PHP syntax validation after the KnowledgeSourceManager fix.
2. Run focused reservation-provider and FAKI tests, then inspect and repair any independent failures from the fresh CI runs.
3. Refresh the PR base/head and required checks; merge PR #166 into `development` only after the final head is green and mergeability/base are revalidated.
4. Verify `main` remains at `0339f608ea3055254128e7008210a1311838a14d`; then update this checkpoint with the final merge SHA and actual test results.


## Flame formatter repair and merge preflight — 2026-12-20

- Feature branch: `feature/flame-full-application-intelligence`.
- Latest code/lint commit at this checkpoint update: `cb40677b6df39686395b6a88b97b0118ea62ea94`.
- PR: `#166`, base `development`, head `cb40677b6df39686395b6a88b97b0118ea62ea94`.
- Last verified `development` before the PR merge: `4abfec3d804688cd7e00721346ae2904976e0114`.
- Last verified `main`: `0339f608ea3055254128e7008210a1311838a14d`; `main` has not been modified.

### Work completed
- The Restaurant reservation confirmation and arrival tools have a single owner: `RestaurantReservationToolProvider`. Duplicate keys, schemas, preview and execution branches were removed from `VerticalOperationsActionToolProvider`; reservation creation and Gaming/Hospitality vertical tools remain available.
- Added a regression test asserting the dedicated provider owns confirmation/arrival and the registry has one definition per key.
- Updated the FAKI experience-shell contract to validate the current `FlameLivingAvatar` composition and nested `FlameAssistantVisual`.
- Fixed the unmatched nested `try` in `KnowledgeSourceManager::replaceTextIfRevision`. The current branch's PHP syntax checks and knowledge lifecycle suites passed in the last completed document-validation run.
- Preserved the concurrent owner commit `bc4996ac03228e7ab792b7b232485c1b6f4db162` (`fix(knowledge): scope quota rollback to replacement transaction`).
- Applied canonical Pint changes to all 42 PHP files reported by the complete changed-PHP static check (110 exact diff hunks). Each hunk's old/new line counts were validated, and each hunk was applied only after its old context exactly matched the current source.
- Removed the temporary `.github/workflows/flame-format-export.yml` workflow after using the CI output to capture the complete formatting patch. No formatter-export workflow remains in the feature branch.

### PHP files formatted in the latest commit
```
app/Ai/Actions/ActionLifecycleService.php
app/Ai/Actions/ActionsContextFactory.php
app/Ai/Actions/AiActionWorkflowService.php
app/Ai/Actions/Providers/LoyaltyActionToolProvider.php
app/Ai/Actions/Providers/LoyaltyReadToolProvider.php
app/Ai/Actions/Providers/ManufacturingActionToolProvider.php
app/Ai/Actions/Providers/PersonalFinanceAccountActionToolProvider.php
app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php
app/Ai/Actions/Providers/PersonalFinancePlanningActionToolProvider.php
app/Ai/Actions/Providers/PersonalMemoryActionToolProvider.php
app/Ai/Actions/Providers/PersonalMemorySearchToolProvider.php
app/Ai/Actions/Providers/ProjectAccountingActionToolProvider.php
app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php
app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php
app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceApiTokenStatusReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php
app/Ai/Actions/Providers/WorkspaceDataExchangeStatusReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceFinancialDocumentsReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceInvitationSummaryReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceKnowledgeSearchToolProvider.php
app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php
app/Ai/Actions/Providers/WorkspaceKnowledgeSourcesReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceMemoryActionToolProvider.php
app/Ai/Actions/Providers/WorkspaceMemorySearchToolProvider.php
app/Ai/Actions/Providers/WorkspaceOwnershipTransferSummaryReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceSmsStatusReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceSubscriptionReadToolProvider.php
app/Ai/Actions/Providers/WorkspaceWebhookStatusReadToolProvider.php
app/Ai/Core/Extensions/AiExtensionRegistry.php
app/Ai/Providers/GrowthPlatformAdminToolProvider.php
app/Models/FinancialAccount.php
app/Services/Audit/RecordAuditEvent.php
app/Services/DataExchange/ReadWorkspaceDataExchangeStatus.php
app/Services/Financial/ListWorkspaceCostCenters.php
app/Services/Financial/ReadWorkspaceLedgerEntries.php
app/Services/Financial/SetFinancialReferenceStatus.php
app/Services/Financial/SetPersonalSavingGoalStatus.php
app/Services/Gaming/GamingCenterService.php
app/Services/Loyalty/LoyaltyService.php
app/Services/Operations/StoreCatalogExtensionService.php
```

### Validation state before rerunning CI on the latest formatted head
- On the pre-format head `22294661a09f0a1b8fc041386a3191a198aed493`, AI Core SQLite regression tests passed.
- The static/format check on that same head failed only on 42 Pint style findings across the changed PHP set; those 42 files/110 hunks are the changes in the latest code commit. The formatter patch came from the failed check's exact Pint diff, not from suppressing the check.
- Security audit had passed on earlier candidate heads; it must pass again on the final candidate.
- The knowledge/document Laravel contract previously passed PHP syntax and lifecycle tests (19 tests/123 assertions, 4/28, and 2/15). Re-run against the final candidate.
- At the handoff point after `cb406...`, full CI has not yet been revalidated. All relevant required checks must be inspected against the exact final PR head; older runs do not count as final verification.

### Next actions
1. Run the full CI matrix on the latest feature head and ensure the changed-PHP Pint check passes; investigate and fix any remaining independent test failures.
2. Verify reservation-provider regression tests, FAKI frontend contracts, AI Core SQLite, knowledge lifecycle, MySQL 8.4, browser validations and security audit on the same final head.
3. Refresh PR #166, branch head, base `development`, compare status and review threads. The owner explicitly authorized merging this PR into `development` in the current conversation; merge only after required checks are green and mergeability/base are revalidated.
4. Verify the resulting merge is on `development` and `main` still equals `0339f608ea3055254128e7008210a1311838a14d`.


## Flame live-runtime CI model correction — 2026-12-20

- Feature branch: `feature/flame-full-application-intelligence`; PR #166 targets `development`.
- Latest implementation commit: `b046ed360cdf77b15b7e2daf4414a4c972402df4` (`fix(ai): use non-thinking Qwen instruct model in live validation`).
- Root cause confirmed from the preceding live Ollama run: the `qwen3:4b` thinking tag emitted internal reasoning in the user-visible answer despite `think=false`; the RAG test therefore failed its exact-value contract.
- Updated `.github/workflows/ai-live-validation.yml` to pull and verify the dedicated `qwen3:4b-instruct` model and set `AI_RUNTIME_CONTEXT_TOKENS=32768`. The latter accommodates the current PromptComposer system prompt size (about 51.7 KB) plus retrieved context within the model's context budget. The model tag is published in the official Ollama library.
- Validation:
  - On parent `b12173231f940deb0e63dd5a44051ecd93b1255d`, the complete SQLite suite and static/frontend quality job passed: 1,671 tests, 16,690 assertions, 13 skipped; PHP formatting, OpenAPI lint, frontend contracts, build, and the separate loyalty regression passed.
  - MySQL 8.4 validation on the same code tree passed: migrations, the complete Laravel suite, and migration rollback/reapply.
  - Dependency security audit passed on the same code tree.
  - On exact implementation commit `b046ed360cdf77b15b7e2daf4414a4c972402df4`, Ollama installation and exact `qwen3:4b-instruct` pull/verification passed. The live Persian/tool/RAG test step was still running when this checkpoint was written; no result is claimed yet.
  - Browser validation last passed on `bc6b368235537201f9f0199033fbf147b7694309`; the intervening changes are test formatting and the live-validation workflow only, not browser-facing application code.
- Branch safety: observed `development=4abfec3d804688cd7e00721346ae2904976e0114` and `main=0339f608ea3055254128e7008210a1311838a14d`; neither ref was changed in this continuation.
- PR #166 remains open and unmerged. Comparison against current development is 1,700 commits ahead / 0 behind with merge base `4abfec3d804688cd7e00721346ae2904976e0114`. GitHub had not yet returned a final mergeability result while checks were active.

**Next:** collect the exact-head live Ollama result; if green, refresh all PR checks and mergeability, then complete the PR integration into `development`. Never alter `main`.


## Flame full-application intelligence — PR #166 merged to development — 2026-12-20

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Source branch: `feature/flame-full-application-intelligence`, validated code/test head `bb6847ca78f55b5c6b04b7cb18204dbb8deeabe4`.
- Integration target: `development`, pre-merge head `4abfec3d804688cd7e00721346ae2904976e0114`.
- PR #166 was successfully merged with a merge commit: `30f92ff2ee383271d30364aac37eadf8fc37ab00`. Its parents are the pre-merge development head and the validated feature head. PR state is CLOSED / MERGED; base is `development`.
- Root-cause corrections completed:
  - The live CI workflow uses `qwen3:4b-instruct` with `AI_RUNTIME_CONTEXT_TOKENS=32768`. The previous `qwen3:4b` thinking tag emitted internal reasoning even with `think=false`; the instruct tag passed the live response and structured tool-call validations.
  - The Workspace RAG/citation integration test now keeps real Workspace ingestion, active-Workspace retrieval, trust-boundary citation emission, provenance persistence, conversation history and idempotent replay. Only the LLM generation boundary is deterministic in this test; real Qwen generation and tool-calling remain covered by separate live tests. This removes a long, unstable CPU model-prefill dependency without weakening the application RAG or authorization assertions.
  - Updated live-model test names to identify the exact Qwen instruct model and retained the canonical Pint format fix in `tests/Unit/Ai/PromptComposerTest.php`.
- Exact validated code/test head: `bb6847ca78f55b5c6b04b7cb18204dbb8deeabe4`. All four branch-push workflows for that exact SHA passed:
  - Tests / SQLite quality run `50676993799`: SUCCESS. Full SQLite PHPUnit: **1,671 tests, 16,690 assertions, 13 skipped, 0 failures**. SQLite purchase-receipt integrity and workflow-regression tests passed; migration rollback/reapply passed; static quality/Pint, OpenAPI lint, frontend contracts, frontend build and separately owned SQLite Loyalty regression passed.
  - Operations MySQL run `50676993796`: SUCCESS. MySQL 8.4 migrations passed; complete Laravel suite: **1,670 passed, 1 skipped, 16,100 assertions**; MySQL migration rollback/reapply passed.
  - Security audit run `50676993801`: SUCCESS. Composer and npm dependency audits passed.
  - Live AI validation run `50676993792`: SUCCESS. **4 tests, 32 assertions**. Real `qwen3:4b-instruct` Persian generation and structured tool call passed; Workspace RAG citation/history/replay integration passed (1 citation); unconfigured-runtime contract passed.
- Browser validation remains based on the successful AI browser run `50674034418` at `bc6b368235537201f9f0199033fbf147b7694309`. The complete diff from that browser-validated application tree to the final feature head contains only the live-validation workflow, checkpoint documentation and test files; no browser-facing application/UI source changed in that interval.
- Final branch verification immediately after merge: `development=30f92ff2ee383271d30364aac37eadf8fc37ab00`; `main=0339f608ea3055254128e7008210a1311838a14d`. Main was not modified.
- Owner-side Windows/WAMP visual and local acceptance were not run in this environment. The existing `C:\\wamp64\\www\\lenya` checkout was not modified; local acceptance remains a separate owner-side step.

**Next:** pull `origin/development` into the isolated local test checkout and perform the Windows/WAMP smoke test. Do not edit or merge `main`.


## Lenya Club personal experience — development continuation — 2026-12-20

- Implementation and CI repairs were applied only to `development`; current code/format head before this documentation commit: `0f8976af6a674dcf0bb23287d3d3d90db0d36684`.
- Added the authenticated Lenya Club personal area, XP/level/badge ledger, learning games, Flame idea lab, QR/poster tools, Growth administration routes and navigation.
- Preserved the newer Flame AI implementation already in development; reconciled rather than replaced shared AI components.
- Fixed Pint, TypeScript/Wayfinder breadcrumbs, SPA native-download contract, Assistant Composer voice callback compatibility, and duplicate stop-response announcement.
- Growth validation on `fa8a71376b593bd6c5781dd41de530bb9f337eec` passed: 81 tests / 873 assertions, Pint, production build, TypeScript, Growth security audit, and Growth MySQL migration/behavior checks. Live Qwen3.5 and Persian Piper/Whisper round-trip checks passed on that run.
- Exact current code head `0f8976af6a674dcf0bb23287d3d3d90db0d36684`: security audit `50685699578` passed; SQLite/full quality run `50685694672` was pending and MySQL run `50685697182` was in progress at checkpoint time. Exact-head browser/voice and full MySQL results remain to be collected; prior duplicate stop-announcement failure was repaired in `134be6d9518fdfa7fd83035383a3247c6c79505e`.
- New detailed handoff: `docs/checkpoints/LENYA_CLUB.md`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not changed. No branch or PR was merged.
- Next: collect exact-head tests/browser/MySQL results, fix only verified failures, update both checkpoints, and leave `main` untouched.

## Windows local frontend contract portability fix — 2026-12-20

- Reproduced local WAMP frontend-contract result: 507 passed, 1 failed. The only failure was the Personal Finance contract's raw-network guard incorrectly inspecting `recurring/index.tsx` on Windows.
- Root cause: `resolve()` produces Windows backslash paths, while the exclusion used `path.endsWith('/recurring/index.tsx')`; the recurring page is intentionally excluded from the generic raw-network guard because its preview endpoint uses the approved bounded fetch contract, which is independently asserted below.
- Changed the exclusion to compare the resolved recurring-page absolute path using `resolve(root, ...)`. No application runtime code was modified.
- Fix commit on `development`: `4eed08c78910b5d28dfd74603fe7b1a3710f0a08`.
- Local validation after this fix is pending: rerun the targeted Personal Finance contract, complete frontend contract suite, TypeScript check, and production build in the Windows/WAMP checkout.
- Database migration state from the local checkout has not yet been confirmed in this checkpoint; do not infer that pending migrations were applied merely from `migrate --pretend`.
- `main` remains untouched. No merge or rebase was performed.

**Next:** pull the latest `origin/development` fast-forward into the clean local checkout, confirm the migration status, then continue frontend contracts, TypeScript and production build. Preserve the existing local database and back it up before applying pending migrations.


## Lenya Club + Assistant 4 CI follow-up — 2026-12-20

- Current implementation/test head: `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`.
- Recent follow-up commits after the prior checkpoint: `4eed08c78910b5d28dfd74603fe7b1a3710f0a08` (Windows-safe Personal Finance contract path), `e271a8fdb50c8de7fb39f9fb0ba4bec9882ed488` (Assistant 4 cancellation handling and deterministic mobile search), `c94d0a6e1df44f58185f83aee64173b4d53d1b68` (wait for mobile history response), and `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4` (keep stream test request pending until Stop is clicked).
- Assistant 4 cancellation handling now identifies cancellation from the controller signal and avoids duplicate status presentation. Browser fixtures wait for the real search request response and keep the streaming response open long enough for deterministic Stop interaction.
- Exact-head security audit: SUCCESS (`50688239499`).
- Exact-head frontend formatter: SUCCESS (`50688239525`).
- Exact-head live Persian speech validation including local WebSocket round trip/replay protection: SUCCESS (`50688239538`).
- Exact-head Qwen3.5 Persian generation/function-call validation: SUCCESS (job in `50688239558`).
- Exact-head Assistant 4 browser/accessibility validation: SUCCESS, **14/14 tests passed**, including Axe (`50688239508`).
- Exact-head unmocked browser-to-Laravel AI API and real tool/form approval lifecycle: SUCCESS (`50688239508`).
- Exact-head SQLite quality run: SUCCESS (`50688239558`). Full Laravel suite **1,699 tests / 16,872 assertions / 13 skipped**; SQLite receipt integrity, workflow regression and migration rollback/reapply passed; static checks, OpenAPI lint, frontend contracts, production build and separate SQLite Loyalty regression passed.
- Exact-head MySQL 8.4 run `50688239528`: migrations passed; complete Laravel suite still running at checkpoint time. MySQL migration rollback/reapply is not yet reported as complete.
- Latest observed `development`: `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to `main`; no merge was performed.
- Owner-side Windows/WAMP visual/local acceptance remains outstanding; no local WAMP checkout was modified in this work.

**Next:** confirm MySQL full-suite and rollback/reapply results; fix only an evidenced failure, rerun on the resulting code head, then finalize this checkpoint. Keep `main` untouched.


## Final CI verification — 2026-12-20

- Application/test commit under validation: `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`.
- Checkpoint-only commit after successful validation: `7279d5abf09aa10bea6ec6ef745c0aa77bde640e`.
- SQLite full quality suite (`50688239558`): SUCCESS — **1,699 tests, 16,872 assertions, 13 skipped**. SQLite purchase-receipt integrity, workflow regression and migration rollback/reapply passed; static quality, OpenAPI lint, frontend contracts, production build and SQLite Loyalty regression passed.
- MySQL 8.4 suite (`50688239528`): SUCCESS — migrations passed; complete Laravel suite **1,698 passed, 1 skipped, 16,271 assertions**; final migration rollback and reapply passed.
- Assistant 4 browser + accessibility (`50688239508`): SUCCESS — **14/14 browser tests**, Axe page and floating-panel scans passed; unmocked browser-to-Laravel API and real tool/form approval lifecycle passed.
- Live Qwen3.5 Persian generation and function-call validation (job in `50688239558`): SUCCESS.
- Live Piper + Faster-Whisper Persian round trip and local WebSocket/replay-protection validation (`50688239538`): SUCCESS.
- Security audit (`50688239499`): SUCCESS.
- Frontend formatter (`50688239525`): SUCCESS.
- No outstanding CI failure remains on the validated application/test head.
- Remaining acceptance is owner-side Windows/WAMP local smoke testing only; this environment did not modify the local WAMP checkout.
- `development` before this documentation commit: `7279d5abf09aa10bea6ec6ef745c0aa77bde640e`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. No changes or merge were made to `main`; no PR or feature branch was merged.

**Next:** pull the current `origin/development` into the isolated Windows/WAMP checkout, review pending migrations before applying them (preserve/backup the existing local database), then run the dashboard/Club/Flame/QR/poster/game smoke tests. Keep `main` untouched.


## Flame retry request identity repair — 2026-12-20

- Work was performed only on `development`; no change was made to `main`, and no merge/rebase was performed.
- Root cause confirmed in `ChatGateway::replay`: a repeated `client_request_id` for a terminal failed/cancelled/expired request is deliberately replayed as an error instructing the client to issue a fresh ID. The frontend `useAiChat.retry()` previously reused the same `PendingRequest.requestId` unconditionally, so the retry repeated the terminal request forever.
- Updated `resources/js/hooks/ai/use-ai-chat.ts`: terminal SSE errors now rotate the client request ID before the next explicit retry; `request_in_progress` keeps the same idempotency key so an active request is not duplicated. An intentional local abort also prepares a fresh ID for the next retry. The local assistant message identity is retained so the retry replaces the same pending bubble.
- Added a frontend contract assertion in `tests/Frontend/AI/flame-assistant-contract.test.mjs` for terminal ID rotation and in-flight replay preservation.
- Commits: implementation `353a226e2fba3f00f82cebaf59c810fbb50d69c9`; regression contract `fb794b4512c1ae4395ccaa11a4de4ac167451486` (latest candidate when recorded).
- Validation is not yet complete: GitHub Actions for the candidate are pending/in progress — security audit run `50689283952`, tests run `50689283997`, frontend formatter run `50689283953`, and Operations MySQL run `50689283941`. No passing result is claimed. Local WAMP/browser reproduction and runtime smoke test remain pending.
- Next: collect exact-candidate CI results; repair only evidence-backed failures; then verify locally by sending a greeting, forcing/observing a terminal failure or cancellation, and pressing retry once. Confirm a fresh request is created and the assistant responds. Keep `main` untouched.


## Flame retry recovery — follow-up correction — 2026-12-20

- Re-inspected the current `development` implementation after the owner reported the issue persisted. The prior repair handled only terminal SSE errors observed by the client. It did not handle a transport/stream interruption after the server had already finalized the request but before the terminal SSE event reached the browser. In that case the catch path retained the old idempotency key and the next retry replayed the already-finalized request.
- Corrected `resources/js/hooks/ai/use-ai-chat.ts`: on any failed stream/request, prepare a fresh `client_request_id` for the next retry, except when the server explicitly returns `request_in_progress`; in-flight requests retain the same idempotency key to avoid duplicate generation. Abort already prepares a fresh key. This covers missing terminal events, stream_incomplete, HTTP/API failures, and terminal SSE failures.
- Updated regression contract `tests/Frontend/AI/flame-assistant-contract.test.mjs` to assert interrupted-stream recovery and the in-progress exception.
- Commits: hook `249980fff6edbe02f7c8c13e5dda9a09c5e0981b`; test `359fb33aac80354cd09abbc94c1c7311ef31940f` (current code head at time of checkpoint update).
- GitHub Actions lookup for the test commit returned no runs; therefore tests, formatting and security checks are NOT yet verified for this correction. No local WAMP/browser test is available from this environment.
- Owner-side validation must use freshly built frontend assets, not only a PHP server restart: fetch development, run the project's frontend build command (normally `npm ci` only if dependencies need installing, then `npm run build`), restart/refresh the app and clear browser cached assets if needed. Then send a new greeting and test retry after a simulated stream interruption. Preserve the existing database; do not run destructive migrations.
- Keep `main` untouched; no merge or rebase performed.


## Comprehensive UX Experience — ported to development — 2026-12-20

- Code commit on the required branch: `2ef159af45b89111cdaa9c323af8a63117c38d5a`.
- Parent development commit: `487e0ba6bc1a554d7523a246e6564c0a74234757`.
- The isolated UX work was originally based on `3fb61c6efa47cc7ff718a757d24ddfe5050c822c`. Before porting, both branch trees were compared against this common base. All 54 UX-changed paths were applied because the current development tree had not independently changed those paths; all 15 development-only paths (Flame/Club changes and related tests) were preserved. The only both-sided file was this checkpoint, which was retained from development and appended here.
- No merge, rebase or cherry-pick was performed. A new commit was created directly on `development`. The source feature branch `feature/lenya-comprehensive-ux-experience` remains at `ed56c82064201c54685eb77673d851bdc564baf7`; it was not updated.
- Included:
  - Per-account persisted theme palette preferences with allowed values and light/dark theme tokens.
  - Shared preference storage for palette, locale, onboarding steps and contextual-help dismissal.
  - Contextual help panels in application shells and a resumable dashboard onboarding checklist.
  - Five supported locales (fa, en, zh, fr, ru), account-scoped language selector, backend locale middleware, HTML language/direction, translated shared navigation labels, RTL/LTR shell and locale-aware dates.
  - Persian users retain the Solar Hijri date picker; LTR locales use native Gregorian date/time inputs while preserving ISO values.
  - Authenticated `GET /workspaces` directory lists only the already-authorized `tenancy.availableWorkspaces` projection and reuses the established membership-checked switch endpoint.
  - Feature and frontend contract coverage plus a strict formatter workflow scoped to `development`.
- Evidence from the exact source candidate `ed56c82064201c54685eb77673d851bdc564baf7` before port:
  - MySQL 8.4 migrations, full Laravel suite and migration rollback/reapply: SUCCESS.
  - SQLite full PHPUnit, receipt integrity, workflow regressions and migration rollback/reapply: SUCCESS.
  - Composer/npm security audit: SUCCESS.
  - PHP Pint: SUCCESS; VP static lint: no warnings/errors in 359 files.
  - The quality job stopped at Oxfmt `format:check:changed` for seven frontend files. OpenAPI lint, frontend contract tests and build were skipped as downstream steps. The seven canonical formatter changes were applied to the ported files.
- Validation for the new exact development commit `2ef159a` is pending GitHub Actions. Do not mark the port fully accepted until SQLite quality, frontend contracts, production build, OpenAPI, MySQL and security audit all pass on this exact development head.
- Checkpoint source refs: development before checkpoint update=`2ef159af45b89111cdaa9c323af8a63117c38d5a`; main=`0339f608ea3055254128e7008210a1311838a14d`; feature source=`ed56c82064201c54685eb77673d851bdc564baf7`. `main` remains unchanged and untouched.

### Next actions
1. Collect CI results for exact development code commit `2ef159a`.
2. Fix only failures proven by the CI logs, and rerun checks on the resulting development head.
3. Continue the UX roadmap on `development`, especially broader page-by-page localization, accessibility/responsive acceptance, undo/feedback patterns and analytics; do not treat the five-language foundation as full translation of every page.
4. Keep `main` untouched. No PR or branch merge is authorized.


## Lenya Club incremental integration — 2026-12-20

- Active branch: `development`.
- Source branch reviewed: `feature/lenya-club-personal-experience`, source HEAD `f222945dad04d96cee5d3dd9fe77fd88d2597ac9`.
- Integration strategy: the source branch was substantially stale/diverged (about 99 commits ahead and 1,733 behind at review time) and overlapped many current development paths. It was **not merged wholesale**. The baseline Club implementation was already on development; only the missing deltas were ported onto the then-current development tree.
- Code integration commit: `a62a8801bd554337e062313d67112917d28a067f` (parent `1249a355ce6f344fecf69e7f2ad1611e064aa0f0`). Frontend formatting follow-up: `7530720feffc5fdaf7b443689debd585f1931807`.
- Integrated: timezone-aware daily/weekly XP periods (ISO Monday) and 365-day local-calendar activity streak; server-verified XP-gated Visi avatars with thresholds following admin-configured levels and safe fallback thresholds; user-scoped recurring mission prioritization/progress values and UI progress bars; privacy-limited aggregate Club analytics and Club admin audit feed; regression tests; Windows/WAMP local acceptance checklist.
- Code files: `app/Ai/Flame/FlameAvatarCatalog.php`, `app/Http/Controllers/Settings/ProfileController.php`, `app/Services/LenyaClub/LenyaClubExperienceService.php`, `app/Http/Controllers/LenyaClubController.php`, `app/Http/Controllers/Growth/LenyaClubAdminController.php`, `resources/js/pages/club/index.tsx`, `resources/js/pages/settings/avatar.tsx`, `resources/js/pages/admin/growth/club/index.tsx`, `resources/css/settings-avatar.css`, `tests/Feature/LenyaClub/LenyaClubExperienceTest.php`, `tests/Feature/Settings/FlameAvatarPreferenceTest.php`, `tests/Frontend/AI/avatar-selection-contract.test.mjs`, and `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`.
- The development-only Oxfmt workflow generated the follow-up formatting commit `7530720...`; it reformatted the Club page, avatar settings, admin page, CSS and frontend avatar contract. No formatter-generated application logic change is intended.
- Exact-head CI for `7530720...` at checkpoint time: tests run `50696249009` pending; Operations MySQL run `50696251174` in progress; security audit run `50696253290` queued. Do not claim these passed until completed. Earlier exact-head runs on `a62a880...` were cancelled/replaced when the formatting workflow pushed `7530720...`.
- Local Windows/WAMP visual acceptance has not been run from this environment. Use the checklist in `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`; do not run destructive migrations against the existing local database.
- Current development head when this checkpoint was prepared: `7530720feffc5fdaf7b443689debd585f1931807`. Main observed: `0339f608ea3055254128e7008210a1311838a14d`; unchanged. No PR, merge commit, rebase or cherry-pick was performed. Keep `main` untouched.
- Next actions: collect exact-head tests/quality/frontend contracts/build, MySQL 8.4 and security results; repair only proven failures; then perform owner-side WAMP acceptance. Continue development only from the latest `development` tip and keep this checkpoint current.


## Comprehensive UX continuation — platform administration navigation localization — 2026-12-20

- Active working branch: `development`. Protected `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- Mission source branch: `feature/lenya-comprehensive-ux-experience`, observed HEAD `ed56c82064201c54685eb77673d851bdc564baf7`. Compared with development at review time it was diverged (25 commits ahead / 36 behind); it was inspected read-only and not used for new commits.
- Development base before this slice: `01cc427476a79292008443c0eda15f01cb115ef2`.
- Application change commit: `91bbcf9175d7f6fbbca64814834703dacf5a5b5a`; test corrections: `2827898b2be0fa1ea92db279e6ec7db777f6b495` and `b54726abdffc5f392258c04577cc1d20d33540cc`; repository Oxfmt commit: `9c74c79d1a3f8888f1a50aefe9a73a2105f26612`.
- Localized all 13 platform-admin menu labels through the central locale dictionary for fa/en/zh/fr/ru. Collapsed title tooltips and visible labels now use translated values. The active marker and current-location marker also use locale keys.
- Added 15 corresponding keys to each of the five locale dictionaries and extended `tests/Frontend/DesignSystem/ltr-navigation.test.mjs` to assert that every key exists in every locale and that legacy hard-coded Persian admin titles are not retained.
- Changed files in the application/test slice: `resources/js/components/app-workspace-navigation.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/ltr-navigation.test.mjs`.
- Formatter workflow for the pre-format candidate succeeded: run `50698242213`; it generated the Oxfmt-only follow-up commit above.
- Exact post-format candidate: `9c74c79d1a3f8888f1a50aefe9a73a2105f26612`. GitHub Actions at handoff: tests run `50698301247` pending; Operations MySQL run `50698303454` queued; security audit run `50698305830` queued. No pass is claimed until these checks finish on this exact code head.
- Local Node/PHP/browser execution was not performed in this environment; a public clone attempt could not resolve github.com. No local or WAMP acceptance is claimed.
- No migration, permission, tenant boundary, AI/Flame behavior, or main-branch change was made. No merge or PR was performed.
- Next: inspect exact-head CI results and fix only evidence-backed failures; then continue global navigation translation beyond the admin menu and implement the next Smart Forms/client-server validation slice. Broader page-by-page localization, accessibility/responsive acceptance, undo/feedback, analytics, privacy, and remaining UX roadmap are still incomplete.


## Comprehensive UX continuation — AI form draft validation and accessible feedback — 2026-12-20

- Active branch: `development`; exact code candidate before this documentation commit: `e3f859243e8fb4aa445012fc7e2b8105eddb2e2a`.
- Protected `main` was rechecked at `0339f608ea3055254128e7008210a1311838a14d`; unchanged. No PR, merge, rebase or cherry-pick.
- Mission source branch `feature/lenya-comprehensive-ux-experience` was inspected read-only and remains diverged from current development; do not use it as an active integration base.
- Completed incremental AI Form Draft UX:
  - Browser-side required validation runs before a preview request; blank and whitespace-only required strings are detected.
  - Preview remains clickable when fields are missing, so validation produces actionable feedback instead of a disabled dead end.
  - Errors are attached to individual controls; controls expose `aria-invalid`, `aria-describedby` and `aria-required`; focus moves to the first invalid field.
  - Entered values remain in component state after validation/API errors, and correcting a field clears only that field's error.
  - Duplicate summary announcements were removed when field-level errors are present.
  - Form direction follows the selected locale; the AI form's user-facing wrapper messages (18 keys) are present in fa/en/zh/fr/ru.
  - Existing server-side schema validation, trusted user/tenant/workspace scoping and draft-preview/approval lifecycle were retained; this change does not bypass server validation or execute an operation on preview.
- Changed files in this slice: `resources/js/components/ai/form-draft-card.tsx`, `resources/js/lib/locale.ts`, `package.json`, new `tests/Frontend/AI/form-draft-validation.test.mjs`.
- Code/test commits: `2de0f7dbc1fe67d5b7c6b488ba5a862def4f9b92`, `d5eadb6ae5171d9808cd9fd365c4afc381a56533`, `5d319da0534f910722b6162e95d2b772da2095fb`, `8a65ca3bff8d60dbf3d12e0d4944eade263a789b`; formatter-generated Oxfmt-only commit: `e3f859243e8fb4aa445012fc7e2b8105eddb2e2a`.
- The new frontend contract is registered in `test:frontend:contracts`; it checks client required validation, preview-button availability, focus and ARIA attributes, and all 18 message keys in each of the five locale dictionaries.
- CI on exact code head `e3f8592...`: tests run `50698766236` pending; Operations MySQL run `50698768802` queued; security audit run `50698771436` in progress. Oxfmt run `50698717259` succeeded on the immediate parent `8a65ca3...` and created the formatter-only commit. AI browser and Persian voice runs `50698717286` / `50698717332` still refer to the parent SHA, so they are not current-head acceptance. No test/build/security pass is claimed for `e3f8592...`.
- Local Node/PHP/browser execution was not performed because this environment could not resolve github.com for a public clone. No WAMP or visual acceptance is claimed.
- Still incomplete: server-provided form title/description/field labels/options and backend validation prose are not all localized; Smart Forms are not a shared engine for the entire product; autosave/draft recovery and multi-step flows are open. Full page-by-page localization, accessibility/responsive QA, drag/drop, bulk actions, undo/redo, adaptive UX, search/feature discovery, admin adoption reporting, privacy/analytics and final E2E acceptance remain open.
- Next: collect exact-head formatter/tests/security/AI-browser results; fix only evidence-backed failures, then continue localization of workspace navigation labels and extend Smart Forms validation parity without weakening server schema/authorization.


## UX continuation checkpoint — locale coverage and dashboard components — 2026-12-20

- Branch: `development`; exact source HEAD before this checkpoint commit: `4a85eb0c9a8564c74d0529dc3e7280296857087b`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Recent development commits: `4a85eb0` test(industry): fix tenant context and delivery run lifecycle assertions; `bed0b82` style(frontend): apply repository Oxfmt; `ff9a234` fix(i18n): pass locale to archived workspace group; `32e0567` fix(i18n): pass locale to restaurant navigation shortcut; `1ad096a` style(frontend): apply repository Oxfmt; `b084106` feat(i18n): localize progressive onboarding checklist; `a0582cf` style(frontend): apply repository Oxfmt; `f97b4f5` feat(i18n): localize branch setup guidance.
- Verified UX slices: dashboard=true, workspaceShortcutTitles=true, workspaceCards=true, branchSetup=true, progressiveOnboarding=true, activityCalendar=false.
- Exact-head CI snapshot: tests#50702926672=pending/pending; operations-mysql#50702926649=in_progress/pending; security-audit#50702926629=completed/success. Pending/in-progress jobs are not acceptance passes.
- Newly advanced scope in this continuation: five-locale Laravel validation catalogs and AI schema messages; token-authenticated API validation locale; workspace shortcut catalogue and RTL/LTR command center; dashboard labels/filters/date/number handling; workspace card, quota, account switcher and branch setup; progressive onboarding messages; activity calendar locale-adaptive weekday order, calendar system, event-category labels and interaction text (only marked complete when verified in source above).
- Remaining work: WorkspaceOwnershipRequests and other remaining dashboard child components; full product page localization and metadata; finish shared Smart Forms engine, accessibility and responsive acceptance; close drag/drop, bulk actions, undo/redo, adaptive UX, search discovery, inline edit, collaboration, privacy analytics, performance and offline recovery; visual/manual/browser QA and complete final acceptance.
- Local runtime tests were not run in this environment; use exact-head GitHub Actions and local WAMP acceptance. Do not mark pending CI as passing.
- Next: finish remaining dashboard child components, align contract tests, then run and verify exact-head frontend, PHP/feature, MySQL, security and browser acceptance before updating completion status.


## ColorTown native Android game — 2026-12-19

- Starting Development HEAD before this task: `5025b7206f11cd52b054680de421aea2e1bd0200`.
- Current implementation branch: `development`. Current application source commit: `38ea5d57a163a1e658b042556416a5ab20a3f1b0`; checkpoint update follows separately.
- Main was re-checked and remains `0339f608ea3055254128e7008210a1311838a14d`; no main changes, merge, PR merge or release publication were performed.
- Added a standalone native Android Studio project at repository root for ColorTown, package `com.colortown.app`, minSdk 24, targetSdk 35, Gradle Android plugin 8.7.3.
- Game catalogue contains 12 themed districts, with three emoji characters per district and three paintable areas per character (nine successful color matches complete one level). Themes: football, animals, vehicles, fruit, jobs, food, sports, space, family, nature, music and celebrations.
- Implemented English color names with Persian translations, color selection and correctness validation, progress/stars, unlockable sequential districts, local SharedPreferences persistence, and spoken color words via Android TextToSpeech.
- Android manifest declares no Internet permission and disables backup and cleartext traffic. The app is designed to work offline.
- Added Node source smoke tests at `tests/colortown/smoke.test.mjs`; local run passed: 12 districts, 3 characters per stage, 9 paints per level, saved offline progress, and no Internet permission. Android manifest XML parse passed.
- Added `.github/workflows/colortown-android.yml`, triggered only for relevant commits on `development` or manual dispatch. The workflow provisions Java 17, Android SDK 35 and Gradle 8.9, runs source checks, builds `assembleDebug`, calculates APK SHA-256, and uploads artifact `ColorTown-debug-apk` for 30 days.
- Files added: `settings.gradle.kts`, `build.gradle.kts`, `gradle.properties`, `app/build.gradle.kts`, `app/src/main/AndroidManifest.xml`, `app/src/main/java/com/colortown/app/MainActivity.java`, `tests/colortown/smoke.test.mjs`, `README-FA.md`, `.github/workflows/colortown-android.yml`.
- Container did not have Android SDK/Gradle; native APK compile has not been claimed locally. The first actual Android build must be verified via the GitHub Actions run on the application commit.
- APK will be debug-signed for direct install/testing, not release-signed for Play Store. Do not configure or publish a public release without explicit approval.
- Next: verify GitHub Actions run for app commit `38ea5d57a163a1e658b042556416a5ab20a3f1b0`; resolve any actual workflow/build failures; retrieve artifact, check ZIP/APK type and SHA-256, then provide the real installable APK. Keep `main` unchanged.


## ColorTown Android CI retry — 2026-12-19

- First workflow run `50528052138` failed before build: the pinned Android SDK setup action attempted to install the retired SDK package named `tools` (SDK Manager reported “Failed to find package 'tools'”).
- Corrected `.github/workflows/colortown-android.yml` to install only the supported `platform-tools` package through the action; Android platform 35 and build tools 35.0.0 are installed in the next explicit sdkmanager step.
- Retry workflow run: `50528116038`, associated with commit `63ba75e6acee87ad0cd7c0a5d8cbb595b7acd44d`.
- At checkpoint update time: checkout, Java 17, Android SDK setup, Android 35 package installation, Gradle 8.9 setup, and `tests/colortown/smoke.test.mjs` all succeeded. The `assembleDebug` step is still running; no APK artifact is claimed until the job reports success and its output is downloaded and verified.
- Current Development parent before this checkpoint update: `63ba75e6acee87ad0cd7c0a5d8cbb595b7acd44d`. Main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Next: inspect run `50528116038`; diagnose any actual Gradle/compiler failure; on success retrieve `ColorTown-debug-apk`, inspect package and checksum, then hand over the APK.


## ColorTown compiler fix and third APK build — 2026-12-19

- Reviewed run `50528116038` logs: Java compilation failed because `addCharacter(int)` declared local variable `expected` twice in the click listener. This was an actual compiler error, not an SDK or dependency issue.
- Fixed the listener variable name to `expectedColor` in `app/src/main/java/com/colortown/app/MainActivity.java`; committed as `29fe8ab76191e5a4d3d13bbeb2d5d3769d1a7e1c` on `development`.
- Third exact-source build run: `50528244470` (job `155908649479`). At this checkpoint, Android SDK setup, Android 35 platform/build-tools installation, Gradle 8.9 configuration, and the ColorTown Node source test all passed. The native `assembleDebug` step was in progress; the APK artifact is not yet confirmed.
- Source test output: “ColorTown source smoke tests passed: 12 districts, 3 characters per stage, 9 paints per level, saved offline progress and no Internet permission.”
- Main rechecked at `0339f608ea3055254128e7008210a1311838a14d`; unchanged.
- Next: inspect run `50528244470` until terminal; on success retrieve and verify the APK artifact and checksum. Do not mark the branch APK-ready or report an APK link until the binary has been downloaded and validated.


## ColorTown Android APK successfully built and verified — 2026-12-19

- Successful GitHub Actions run: `50528244470`, commit built: `29fe8ab76191e5a4d3d13bbeb2d5d3769d1a7e1c`; conclusion: `success`.
- All workflow steps succeeded: checkout, Java 17, Android SDK setup, Android 35 platform/build-tools, Gradle 8.9, Node smoke tests, `assembleDebug`, and artifact upload.
- Node test output: 12 districts, 3 characters per stage, 9 paints per level, saved offline progress and no Internet permission — passed.
- GitHub Actions artifact: `ColorTown-debug-apk`, ID `17325762856`, available at verification time, retention 30 days.
- Downloaded `ColorTown-debug.apk` (15,133 bytes). File identification reports Android package (APK) with APK Signing Block; internal ZIP integrity test passes; SHA-256 verified against the workflow-generated checksum: `bc2ca4aa2bd20a71927340147377c2796310e9350ff94f2ba4ea49ac75e9fc70`.
- APK copied to the user delivery path `/mnt/data/ColorTown-debug.apk` after verification.
- Current Development parent for this checkpoint update: `4cbfd644b1412632d29b69ab093e4ba7a520defa`; Main remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- The APK is a debug-signed test build intended for direct installation; it is not a Play Store release. No public Release was published and no merge or PR was performed.
- Next: install and manually test on a physical Android device; refine original character illustrations and coloring interactions based on feedback. Keep working only on `development`.


## Lenya Industry Pack continuation handoff — 2026-12-19

- This is a handoff note on `development` only. No application code from the separate mission branch was merged, cherry-picked, rebased or copied into this branch.
- The previous session's active mission branch was `feature/lenya-industry-pack-platform`. Its observed HEAD during this continuation is `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; at verification it was 55 commits ahead and 15 behind `development`. This divergent history must not be reconciled without explicit authorization.
- Added on the mission branch (not yet integrated): optional `branches` module selection with persisted `enabled_modules`, immutable configuration events, settings schema registry with strict enum/boolean validation, persisted reporting preferences, manager UI and routes, bounded semantic-version dependency ranges, and module enforcement on all branch-related web routes.
- Added regression coverage for optional-module access (including direct branch URLs), installation/configuration lifecycle, settings validation, manifest dependency ranges and workspace manager routes.
- Exact-head security audit for mission HEAD `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`: **success** (run `50535477515`).
- Exact-head MySQL 8.4 run `50535477530`: migrations passed; full Laravel suite was still in progress at checkpoint time.
- Exact-head test run `50535477517`: full SQLite PHPUnit suite was still in progress at checkpoint time. Do not claim either full suite green until terminal success is observed on this exact SHA.
- Previous SQLite run on parent `699b23acea823557034f9763a2d55751424e8e02` exposed three test errors and one outdated assertion. The causes were: Inertia collection assertion used `in_array`, tests queried tenant-scoped models after HTTP requests without restoring CurrentTenant, and workspace creation preview tests still expected branches to be required. These were corrected in the later mission commit `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; verify via exact-head CI.
- `development` before this handoff note: `509d29f64eb01c2ac112a4fc832494fa960ce25f`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- No local WAMP/browser visual test was run.
- Next: verify terminal CI results for mission HEAD `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`. Follow the standing rule to make all further source development on `development`; do not merge/rebase/cherry-pick the diverged mission branch or touch `main` without explicit authorization.


## Lenya Industry Pack CI result update — 2026-12-19

- Mission branch at verification: `feature/lenya-industry-pack-platform`, HEAD `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; 55 commits ahead / 16 behind the current `development`. This remains a separate, diverged workstream and must not be merged/rebased/cherry-picked without explicit authorization.
- Exact-head security audit run `50535477515`: **success** (Composer and npm audits passed).
- Exact-head SQLite suite in run `50535477517`: PHPUnit full suite **success** — 1,464 tests, 13,297 assertions, 13 skipped. Purchase receipt integrity and workflow regression suites passed. SQLite migration rollback/reapply passed.
- The same test workflow failed afterwards at static quality/format only: Pint reported two formatting issues in `tests/Feature/IndustryPacks/WorkspaceIndustryPackManagementTest.php` (extra blank lines) and `tests/Feature/Workspaces/BusinessWorkspaceCreationTest.php` (import order and extra blank line). Frontend/OpenAPI/format-dependent stages were skipped after that failure.
- Exact-head MySQL run `50535477530`: MySQL 8.4 migrations passed; the complete Laravel suite was still running when last checked. No success is claimed for the full MySQL suite.
- Latest mission SHA remains `d02dac4c5bad9626ae5a0616634f06e4bc2e2df2`; no further source changes were made after that SHA.
- Next: obey the standing development-only rule. Obtain explicit authorization before continuing source fixes on a feature branch or integrating this diverged mission branch. If approved to continue on `development`, first design a safe reconciliation plan for the 55-ahead/16-behind history; do not merge/rebase automatically. Keep `main` unchanged.


## AI document versioning — checkpoint update 2026-12-20

- Active development branch: `development`. Current code/test HEAD: `a80b3922b9a577d7453feac5745302129a548d0c` (`test(ai): isolate superseded knowledge content search`).
- Added manager-only knowledge source catalog and approval-gated PDF/image document version promotion through the existing `ActionsToolProvider` and ActionLifecycleService. Binary upload remains exclusively in the authenticated Workspace knowledge UI; the AI action links a separately uploaded candidate only after processing has completed and status is `ready`.
- Manager-only catalog `workspace.knowledge.sources.manage.read` returns a bounded (maximum 20) active-business-Workspace list with safe title/MIME/status/counts/timestamps/version metadata and an opaque HMAC revision. It never returns original filenames, checksums, storage paths, ciphertext or internal version-group IDs.
- `workspace.knowledge.source.promote_version` requires `workspace.manage`, separate preview and explicit approval, exact current and candidate timestamps/revisions, and like-for-like PDF→PDF or supported-image→supported-image replacement. It validates encrypted files/checksums and both searchable indexes under a per-document cache lock and database row locks, preserves previous encrypted files and chunks as `superseded`, and activates the candidate with the next version number. Retrieval excludes the superseded source because it is no longer `ready`.
- The authenticated knowledge API now exposes only `version_number` and `is_current_version`. Prompt guidance explicitly requires normal authenticated file upload first, waiting for `ready`, selecting the exact candidate and getting approval; it prohibits claiming the JSON tool accepts binary bytes or guessing candidate identity.
- Changed files: `app/Ai/Knowledge/KnowledgeSourceManager.php`, `app/Http/Controllers/Ai/Knowledge/KnowledgeController.php`, `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/WorkspaceKnowledgeVersionToolTest.php`, `tests/Unit/Ai/Core/Orchestration/KnowledgeVersionPromptTest.php`.
- Exact-head CI for code/test SHA `a80b3922b9a577d7453feac5745302129a548d0c`:
  - SQLite/quality run `50557364991`, job `155999744124`: **1,431 tests, 12,976 assertions, 13 skipped, 0 failures**. Purchase-receipt integrity, SQLite workflow regression, migration rollback/reapply, static quality/Pint, OpenAPI lint, frontend contract tests, frontend build and separately owned SQLite loyalty regressions passed.
  - Security audit run `50557365044`, job `155999719683`: passed.
  - MySQL 8.4 run `50557364993`, job `155999807025`: migrations passed; full Laravel suite was still running at checkpoint time. Do not claim MySQL suite green until its exact-head job completes.
  - Tests workflow's live Persian Piper/Faster-Whisper round-trip `155999743718` passed. Live Qwen3.5 Persian generation/tool-call job `155999744045` was in progress. Assistant4 browser/API/action approval job `155999744017` had passed accessibility and unmocked API validation; final browser action/form E2E step was still being checked.
  - Authenticated external staging load is intentionally skipped by the CI environment; no external staging load result is claimed.
- Failure history on the way to this verified SQLite run: (1) the first assertion incorrectly searched for English “version 2” inside a Persian summary; fixed by asserting structured `next_version === 2`. (2) a retrieval assertion used overlapping words shared by the old and new PDFs; fixed by using the old-version-only query “blue signed”. The exact-head SQLite suite now passes with both fixes.
- `main` stayed at `0339f608ea3055254128e7008210a1311838a14d`; `feature/flame-full-application-intelligence` stayed at `d346be08246c21ad9b32f451885a106097677dad`. Neither was modified. No merge, cherry-pick, rebase or PR action occurred. PR #166 remains separate and unmerged.
- Local Windows/WAMP visual and user acceptance were not run. Existing `C:\\wamp64\\www\\lenya` checkout was not modified.
- Next: verify the exact-head MySQL full-suite/rollback result and final browser/Qwen job conclusions, then append their results. Continue remaining capability work only on `development`; keep `main` unchanged.


## AI document versioning — exact-head CI completion 2026-12-20

- Code/test commit verified: a80b3922b9a577d7453feac5745302129a548d0c on development. This is the source SHA tested by every result below; this checkpoint is a documentation-only follow-up.
- Exact-head SQLite/quality run 50557364991, job 155999744124: **1,431 tests, 12,976 assertions, 13 skipped, 0 failures**. Purchase-receipt integrity, SQLite workflow regression, SQLite migration rollback/reapply, static quality/Pint, OpenAPI lint, frontend contract tests, frontend build and separately owned SQLite loyalty regressions all passed.
- Exact-head MySQL 8.4 run 50557364993, job 155999807025: **1,430 passed, 1 skipped, 12,390 assertions**. MySQL 8.4 migrations and migration rollback/reapply passed.
- Exact-head browser/API run 50557364991, job 155999744017: Assistant 4 browser and axe page/floating-panel scans passed; authenticated browser chat reached the real Laravel API and persisted history; real workspace action/form Preview → Approval → Execute browser lifecycle passed.
- Exact-head live Qwen3.5 run 50557364991, job 155999744045: **4 tests, 33 assertions**, including real Persian generation and function-call/tool use; passed.
- Exact-head Piper/Faster-Whisper run 50557364991, job 155999743718: **1 test, 23 assertions**, real Persian Piper → Whisper round trip; passed.
- Exact-head dependency security audit run 50557365044, job 155999719683: passed.
- The authenticated external staging load job was intentionally skipped by its environment gate. No external staging load result is claimed.
- Final CI has no failing jobs. Formatting was exercised by static quality/Pint in the quality job.
- Latest source/test changes remain the commits through a80b3922b9a577d7453feac5745302129a548d0c; the two subsequent commits update only durable checkpoints.
- Confirmed protected references: main remains 0339f608ea3055254128e7008210a1311838a14d; feature/flame-full-application-intelligence remains d346be08246c21ad9b32f451885a106097677dad; PR #166 remains OPEN / Draft / unmerged. Neither main nor the feature branch was changed; no merge, cherry-pick or rebase occurred.
- Existing C:\\wamp64\\www\\lenya development checkout was not modified. Windows/WAMP local visual and user acceptance remain pending.
- Next: continue remaining audited capability gaps on development, then prepare isolated local Windows/WAMP acceptance. Never merge/rebase the separate feature branch or touch main without explicit authorization.


## Flame Visi responsive-avatar integration — 2026-12-20

- Feature branch `feature/flame-living-avatar-visi` was reconciled with current `development` commit `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1` by creating a two-parent merge commit on the feature branch only. Feature parent before reconciliation: `1785b535c37e86c37cc7863858b68a56afe11495`.
- PR #172 targets `development`: <https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/172>. PR #166 is a different branch and remains untouched.
- Reconciliation preserves the current development checkpoint and adds the standalone `docs/checkpoints/FLAME_LIVING_AVATAR.md` feature checkpoint. The only overlap detected was this checkpoint file; there were no overlapping application-code paths.
- The Visi avatar selection, user persistence, shared emotion/gesture behavior, frosted chat styling, and container-responsive Settings preview are included in the feature tree.
- Exact pre-reconciliation merge-commit CI (SHA `1785b535c37e86c37cc7863858b68a56afe11495`): security audit `50558054449` SUCCESS; tests `50558054453` pending; MySQL `50558054460` queued at last poll. These results are not final for the new merge commit.
- Current base `development` snapshot is `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No direct commit or write has been made to main or development.
- Next: verify current PR mergeability and exact-head CI on the reconciled feature commit; merge PR #172 into development only after required checks pass. Browser/WAMP visual review remains outstanding.


## Flame Visi responsive avatar — PR #172 merged (2026-12-20)

- Owner explicitly authorized merging `feature/flame-living-avatar-visi` into `development` after requesting the Settings avatar preview responsive repair.
- The responsive repair uses a named inline-size container in `resources/css/settings-avatar.css`: stacked preview for constrained Settings columns, balanced two-column layout only when the actual content container is wide enough, container-scaled avatar stage, safe text wrapping, collapsing gallery columns, and wrapping footer actions.
- Added responsive layout contract coverage in `tests/Frontend/AI/avatar-selection-contract.test.mjs`.
- PR #172 (base: `development`, head: `feature/flame-living-avatar-visi`) was successfully merged with a merge commit: `a39b7a12e5844ab7e42336c0237f47f0991a5e1d`.
- Post-merge workflow snapshot for that exact merge commit: tests, security-audit, operations-mysql, settings-browser, AI browser, WAMP validation, and other workflows were queued or in progress at the time of this checkpoint. No post-merge green result is claimed yet.
- Repository-pinned Oxfmt validation for the responsive CSS and frontend contract passed on the feature branch. Browser/WAMP visual review on the owner's local machine remains outstanding.
- Verification after merge: PR #172 is closed with `merged_at` set; `development` contains the merge commit and is one commit ahead of the feature branch. `main` remains at `0339f608ea3055254128e7008210a1311838a14d` and was not modified.
- Next: poll exact merge-commit CI, record final results, and have the owner pull `development` for local visual confirmation. Do not merge any other branch or modify `main`.


## Final responsive avatar repair and integration — 2026-12-20

- User-reported issue: the selected-avatar hero card did not adapt to the constrained Settings content column. Root cause was viewport-based breakpoints applied inside a narrower `max-w-xl` settings area.
- Fixed in PR #172 using a named inline-size container in `resources/css/settings-avatar.css`: stack the preview below 46rem actual content width, use a balanced two-column card only above that threshold, scale the Visi stage with container units, wrap text/actions and collapse the gallery at narrow widths.
- Added real Playwright coverage in `tests/Browser/Settings/harness.tsx` and `tests/Browser/Settings/settings.browser.test.mjs`: 375px phone, 768px tablet and 1440px desktop viewports; checks live Visi stage bounds, constrained-column stacking, no horizontal overflow, live avatar selection, and serious WCAG A/AA violations. Settings browser run `50559776007` SUCCESS; screenshots were uploaded.
- PR #172 merged into development at `a39b7a12e5844ab7e42336c0237f47f0991a5e1d` (2026-12-20T00:40:34Z). It integrated the seven Visi figures, per-user avatar preference, emotion/gesture mapping, and tinted chat surfaces along with the responsive repair.
- A follow-up identified two formatting-sensitive assertions in the frontend contracts. They were rewritten to accept CSS whitespace and independently assert the five idle gesture names. The follow-up PR #173 changed only `tests/Frontend/AI/avatar-selection-contract.test.mjs` and `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`; no app runtime or visual CSS changed.
- PR #173 merged into development at `4d9b9d6a7258d19939c256bbeb6afba8c8b1791f` (2026-12-20T00:48:08Z).
- Exact follow-up validation SHA `e6e239808956d58587406322893f2bd4b36d57ea`:
  - tests run `50560650651`: SUCCESS — full SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contract suite, Vite build, loyalty regression all passed.
  - security audit run `50560650649`: SUCCESS.
  - MySQL 8.4 run `50560650698`: SUCCESS — migrations, complete Laravel suite, and migration rollback/reapply passed.
- Browser QA run `50559776007` passed on the app tree preceding the tests-only PR #173; the UI/CSS and Playwright fixture did not change in PR #173. The exact browser scenario validated the avatar hero in all three viewports, no horizontal overflow, responsive gallery behavior and accessibility checks.
- Temporary formatter workflows were all removed; there are no `temporary-*` workflows remaining in the development or final feature tree.
- Final protected refs at the time of checkpoint: `development=4d9b9d6a7258d19939c256bbeb6afba8c8b1791f`; `main=0339f608ea3055254128e7008210a1311838a14d`. Main was never modified.
- Owner-side Windows/WAMP local visual smoke test remains to be done after pulling development; this CI browser test ran in isolated Chromium, not on the owner's local WAMP environment.


## Lenya Industry Pack Platform — initial audit baseline — 2026-12-19

- Mission branch: `feature/lenya-industry-pack-platform`.
- Base / fork point: `5025b7206f11cd52b054680de421aea2e1bd0200` (exact latest `development` HEAD at branch creation).
- Initial compare: branch identical to `development`, 0 ahead / 0 behind.
- `main` last observed at `0339f608ea3055254128e7008210a1311838a14d`; no change made.
- Initial documentation-first audit created under `docs/industry-platform/`: source catalogue, feature inventory, Lenya coverage audit, gap matrix, proposed pack architecture, branding specification, roadmap, acceptance matrix and mission checkpoint.
- Holoo sources reviewed: official APEX occupation navigation; Store accounting catalogue (60 results); connected services/connected-product catalogue (20 results); official add-on list; individual product option pages for auto service, sports facilities, medical practice, beauty clinic, cafe, bread/grains, rental goods, scrap/recycling and insurance agency; company suite and Spad product-family listings.
- The 60 and 20 values are catalogue result counts, not counts of confirmed occupational products or supported APIs. Product-level kit eligibility depends on the selected software level.
- Lenya audit: static WorkspaceProfileCatalog has 14 profiles in 3 families and 13 canonical modules; workspace creation, tenant membership, family and module/entitlement checks already exist. Real implementations are present for store/operations, business finance, payroll, restaurant, gaming, hospitality, manufacturing and project accounting. A dedicated versioned Industry Pack registry/install lifecycle and Workspace business-branding aggregate were not found in the reviewed source tree.
- No application code changed in this audit commit. Tests have not been run for this documentation-only change; exact-head CI remains pending verification. No local WAMP test claimed.
- Next: exhaust catalogue pagination, product levels and Spad manuals; complete route/role/ledger gap mapping; implement the versioned data-only pack engine and Workspace branding with compatibility, tenant isolation and acceptance tests.
- All work remains on the mission branch. No merge or PR was created. `development` and `main` were not updated by this mission.


## Lenya Industry Pack Platform — implementation continuation — 2026-12-19

- Dedicated mission branch: `feature/lenya-industry-pack-platform`; base/fork point `5025b7206f11cd52b054680de421aea2e1bd0200`.
- Last implementation HEAD before this checkpoint commit: `f68773caa6448dc7181c23eccbaa745003a6f217`; compare was 25 ahead / 0 behind `development`.
- `development` remains `5025b7206f11cd52b054680de421aea2e1bd0200`; no changes were written to it. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no changes were written to it. No merge or PR merge occurred.
- Added the versioned data-only Industry Pack manifest/registry, Workspace installation/event lifecycle, legacy adoption migration, server-side manifest/tenant/entitlement authorization, pack manager screen, disable/reactivation and onboarding manifest preview.
- Added Workspace-scoped brand records/assets, secure private logo upload/streaming, audit/quota integration, brand settings UI and theme-aware branding in the Workspace shell.
- Disabled pack state now blocks backend family/module access and removes module entry points from the Workspace navigation while preserving the pack recovery/settings path.
- Tests added for registry validation, pack lifecycle, disabled-pack navigation/access, Workspace branding/media isolation and theme variants, and onboarding manifest preview.
- The manifest registry currently maps the existing 14 profiles; optional modules, route/navigation/report/settings contribution registries, compatible version ranges and the new occupational domain workflows remain incomplete.
- CI on the exact source candidate was not green-confirmed at checkpoint time: security audit and database/test workflows were pending/in progress. Do not claim test success until the latest exact HEAD is green. No local WAMP/browser verification is claimed.
- Continue from `docs/industry-platform/DEVELOPMENT_CHECKPOINT.md`; recheck live branch refs and exact-head CI first. Do not merge. Keep `development` and `main` unchanged pending explicit authorization.


## Lenya Industry Pack Platform — verified CI milestone — 2026-12-19

- Mission branch: `feature/lenya-industry-pack-platform`.
- Verified source HEAD: `f7d7e88825767a3468ae5ce5999e275e09f3712f`.
- Current `development`: `509d29f64eb01c2ac112a4fc832494fa960ce25f`; compare is 43 commits ahead / 15 behind. Do not silently merge or rebase this diverged history.
- `main`: `0339f608ea3055254128e7008210a1311838a14d`; unchanged.
- Exact-head GitHub Actions: tests `50530515365` passed; MySQL 8.4 `50530515301` passed; security audit `50530515334` passed.
- SQLite full PHPUnit suite: 1,452 tests, 1,451 passed, 1 skipped, 13,208 assertions. Purchase-receipt integrity tests, workflow regression tests, SQLite migration rollback/reapply and loyalty regression stage passed.
- MySQL 8.4.13 full Laravel suite: 1,451 passed, 1 skipped, 12,611 assertions; MySQL migration rollback/reapply passed.
- Quality pipeline passed: PHP static quality/format, OpenAPI lint, frontend contract tests, generated Wayfinder definitions and production frontend build.
- The security dependency audit passed for Composer and npm.
- The latest failures before this green HEAD were caused by incomplete report route contributions in the server-owned Industry Pack catalogue. Existing report routes for finance, branches, store, restaurant, gaming and hospitality were registered and exact-head CI then passed.
- No local WAMP migration, local browser run or visual acceptance has been performed. These remain separate owner-side checks.
- No PR was merged and no branch integration was performed.

## Next phase

1. Keep building reviewed optional module choices and role-specific permission matrices; current manifests use the existing profile module set as required modules and a bounded server-owned contribution catalogue.
2. Add a validated, server-owned Workspace settings-schema contribution contract before enabling per-pack custom settings.
3. Continue the official Holoo catalogue/product-level and Spad manual audit; map every claimed feature to an existing Lenya service, workflow and ledger entry before marking a vertical complete.
4. Implement missing occupational domains in independently tested slices. Clinical/beauty workflows remain gated behind privacy and legal/security design.
5. Run a real browser review for RTL, light/dark logos, responsive layouts, keyboard operation and tenant isolation; then test the branch in the owner's WAMP environment.
6. Plan explicit reconciliation with the 15 newer commits on `development`. Do not merge, rebase or rewrite history until an explicit integration instruction is received.

## Industry Pack mission continuation — 2026-12-19 (latest checkpoint)

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active mission branch: `feature/lenya-industry-pack-platform`.
- Latest code HEAD: `4a077c3c5bc8a21c2624e6b7bb6c753b4defffd7`.
- Current `development`: `da090896ae49c07d472dd3ad81214db5a6338152`.
- Current `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare with `development`: 69 ahead / 17 behind, diverged; merge base `5025b7206f11cd52b054680de421aea2e1bd0200`.
- No development/main commits, branch integration, merge, rebase or force update were performed.

### Delivered after the earlier green baseline
- Manifest now includes a server-derived built-in role permission matrix. It uses the existing WorkspacePermission policy and intersects grants with each pack's own server-owned permission contribution set.
- Manifest validation checks role keys, permission identifier lists, duplicates, and exact permission-set membership independent of list order.
- Added tests for role-specific grants, read-only member access, permission injection rejection and order-independent matching.
- Workspace onboarding now exposes optional modules declared by the selected Industry Pack. The selected values are checked against the selected server-owned manifest and flow into the same transaction that creates the Workspace and installs its pack.
- The onboarding review step displays the selected optional modules. Legacy clients that omit the optional_modules field retain the previous default-enabled option behaviour.
- Added tests for explicit empty selection, valid installation state, rejected unregistered module IDs, and legacy request compatibility.
- Corrected the legacy Workspace adoption migration's platform-version capture and added an idempotency test.
- Refreshed Holoo/Spad source notes and the APEX category discovery backlog. Newly discovered category labels remain research-only until product-level manuals confirm domain workflows.

### Exact-head validation
- Earlier verified full-green baseline remains `f7d7e88825767a3468ae5ce5999e275e09f3712f`; its prior test, MySQL 8.4 and dependency-audit successes do not automatically apply to newer code.
- Candidate `279ebc6b4d0cfa1eceb33e43b68b398a542e5ec6`: tests failed because Registry did not pass the new `role_permissions` field into manifest creation. This caused manifest-loading HTTP 500s across the suite.
- Candidate `848b0b1f2795c71f0c096d1318f461c250a400ea`: the Registry field was added, but tests still failed because strict comparison treated role permission list ordering as semantically significant. The cause was module ordering changing when optional modules were moved after required modules.
- Fixed role permission validation to compare sorted, unique string-permission sets while retaining strict role-key, list, type and membership validation; added tests for order variation and unregistered grants. The string-type check now runs before uniqueness checks.
- Latest exact-head runs for `4a077c3c5bc8a21c2624e6b7bb6c753b4defffd7` at checkpoint time:
  - Tests run `50552217267`: pending.
  - Security audit run `50552217256`: in progress.
  - MySQL 8.4 run `50552217294`: queued.
- Do not claim green CI until all latest exact-head workflows finish successfully. No local WAMP migration, production build outside CI, real-browser review or visual acceptance is claimed.

### Remaining work
1. Poll the exact latest-head test, MySQL 8.4 and security-audit runs; fix only evidence-backed failures.
2. Finish product-level Holoo catalogue pagination, each relevant software-level/kit matrix and detailed Spad/Help manual review.
3. Complete the requirements-to-route/role/permission/workflow/ledger matrix; current vertical coverage remains incomplete.
4. Implement missing occupational domain workflows only from verified requirements. Auto-service public order-page options currently evidence general accounting/inventory kits, not a fully specified repair-order lifecycle. Clinical/beauty records remain gated behind privacy and legal/security design.
5. Add industry-specific optional modules beyond the currently populated branches option only after source and entitlement review.
6. Run browser RTL, responsive, keyboard, accessibility and branded-theme acceptance, then test on the owner's WAMP environment.
7. Reconcile the 17 newer Development commits only through an explicit, reviewed plan; do not merge or rebase without permission.

## Industry Pack + Spad comparison continuation — 2026-12-19

- Code candidate validated by the branch tip at task continuation: `aba9bce83352a19aed3a90268f8051daf6565aba`.
- Branch: `feature/lenya-industry-pack-platform`.
- `development`: `da090896ae49c07d472dd3ad81214db5a6338152`.
- `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Latest comparison before documentation update: 72 ahead / 17 behind, diverged; merge base `5025b7206f11cd52b054680de421aea2e1bd0200`.
- The last two code commits were test-only corrections:
  - `fd7a92fb7553baef93381d77c05541b94d1e3eb1`: changed Collection assertions in `WorkspaceIndustryPackManagementTest` to `collect()->contains`.
  - `aba9bce83352a19aed3a90268f8051daf6565aba`: restored `CurrentTenant` in two Workspace onboarding tests before tenant-scoped installation queries.
- These correct the three concrete SQLite errors from earlier exact-head run `50552217267`: one Collection-vs-array TypeError and two missing tenant-scoped installation queries.
- Exact-head CI for `aba9bce83352a19aed3a90268f8051daf6565aba` at checkpoint:
  - Tests run `50552568472`: in progress (quality job; not yet green).
  - MySQL 8.4 run `50552568471`: in progress (full Laravel suite).
  - Security audit run `50552568437`: success.
- No local WAMP migration/browser smoke test is claimed.
- No `development` or `main` changes, merge, PR merge, rebase or force update.

### Spad evidence refresh
- Created `docs/industry-platform/SPAD-CAPABILITY-MAP.md` from the official 12-system menu and system product pages.
- Mapped accounting, treasury, payroll, both inventory systems, trade, fixed assets, both procurement systems, both production systems and Taxpayer workflow to concrete Lenya code evidence.
- Marked a dedicated fixed-asset register/depreciation/disposal lifecycle as **new implementation required**. The existing GL account code for fixed assets is not an asset register.
- Marked department-level procurement approvals, supplier evaluation and budget commitments as **existing purchasing foundation / dedicated workflow incomplete**.
- Recorded the valuation-method difference: Lenya's adopted moving weighted-average costing remains authoritative unless a separate finance-policy decision is made; do not silently import FIFO/LIFO or specific-lot valuation semantics.
- Official product page claims are not treated as a complete manual or proof of bundle eligibility/live integrations.

### Next
1. Poll the exact-head tests and MySQL 8.4 workflows and fix only log-confirmed errors.
2. Start the fixed-asset domain specification and migration/service design from the confirmed source requirements; add no unverified depreciation formula without the detailed jurisdictional policy.
3. Extend purchasing into a separate requisition/approval/supplier-evaluation workflow, reusing current POs, receiving and ledger services.
4. Continue detailed product/level option review and official Help/Spad manuals.
5. Keep real-browser RTL, responsive, keyboard, accessibility and owner's WAMP validation outstanding until actually executed.
6. Keep development/main untouched; do not reconcile the 17 behind commits without an explicit reviewed integration plan.


## Industry platform continuation — fixed assets V1 and procurement V1 — 2026-12-19/20

- Mission branch: \`feature/lenya-industry-pack-platform\`.
- Branch HEAD before this root checkpoint append: \`2af0d3d696d7ae6ee8e6f51ed42842288f12788d\`.
- \`development\`: \`7766a730eefefc40254e85b708f64104aa25b9a1\`.
- \`main\`: \`0339f608ea3055254128e7008210a1311838a14d\` (unchanged).
- Live compare: diverged, 141 ahead / 92 behind; merge base \`5025b7206f11cd52b054680de421aea2e1bd0200\`.
- No merge, rebase, PR merge or changes to \`development\` / \`main\`.

### Delivered candidate work
- Fixed assets V1: dedicated Workspace/Tenant-scoped register, identity/acquisition/cost/currency, branch/custodian/location, transfer and lifecycle statuses, append-only event history, composite branch scope and authorization checks, UI and feature tests. Depreciation, tax book, insurance, stocktake, impairment/revaluation and automatic ledger posting remain excluded pending approved finance policy.
- Procurement V1: scoped requisitions/items, versioned role-chain policy, retained approval rounds, sequential decisions, requester self-approval denial, branch isolation, stock snapshots, same-currency quotes, separate price/quality/delivery scores, award reason, budget commitment hold/release/re-hold, event history and transactional handoff to existing purchase orders. Existing receipts, inventory valuation, returns and ledger/payable services remain authoritative.
- Added procurement controller/routes/permissions/industry-pack contributions, Persian Inertia workspace page and entry link from Store purchasing.
- Added E2E procurement tests for policy/tenant checks, branch scope, approval→quote→award→PO conversion, conversion retry, and budget commitment release/re-hold/overrun/no-ledger-posting.
- Updated Spad map, gap matrix, roadmap, acceptance matrix, procurement domain spec and industry README.

### Test history / current proof
- Exact-head SQLite suite at \`452160e097dedff8c207c4d5689071f682c6a646\`: 1,484 tests, 13 skips, one error in the branch-scope test because \`pageData()\` mapped \`warehouse_id\` without selecting it. Fixed by adding \`requests.warehouse_id\` to the projection in commit \`f2c6bc994d6fc7cfc65c52d2a2d8593aba5aa8ae\`.
- Added budget commitment tests to the main procurement feature test class. Temporary duplicate test file was removed. Latest fixture import correction: \`233a89ef81463855c1bb3e78d2dd21af7918f0a2\`.
- Exact-head CI for \`233a89ef81463855c1bb3e78d2dd21af7918f0a2\`:
  - Tests run \`50561167337\`: pending / jobs not yet assigned when last checked.
  - MySQL 8.4 run \`50561167313\`: in progress at migration step.
  - Security audit run \`50561167396\`: success.
- Prior MySQL run \`50560379424\` passed migrations but was still in its full Laravel suite; it is not final current-head proof.
- No WAMP, production build outside CI, browser RTL/responsive/keyboard/accessibility or visual acceptance is claimed.

### Next actions
1. Poll exact-head SQLite and MySQL 8.4 results for \`233a89ef...\`; inspect logs, repair only evidence-backed failures and rerun.
2. Confirm frontend format, TypeScript and production build checks; complete browser RTL/responsive/keyboard/accessibility acceptance.
3. Add/verify commitment concurrency, ledger actual/reversal calculations, quote idempotency and stale-policy/revision tests.
4. Procurement gaps: request consolidation, richer stock refresh/shortage path, delivery acceptance, category/cost-centre crosswalk, explicit threshold/quorum rules and commitment reconciliation with paid/posted purchases.
5. Fixed-asset gaps: maintenance/insurance/stocktake, depreciation schedule, impairment/revaluation and a policy-controlled disposal/journal bridge.
6. Continue detailed Holoo/Spad product/manual validation and remaining route/role/ledger coverage mapping.
7. Keep this branch isolated; do not reconcile the 92 newer Development commits without explicit reviewed integration permission. Keep \`main\` unchanged.



Industry Pack Platform checkpoint refresh — 2026-12-20:
- Active mission branch: feature/lenya-industry-pack-platform; exact verified HEAD ce79ce7bf32f9736745bf76d6a0ef27a96d25339.
- Exact-head SQLite/full quality run 50637963705 SUCCESS; MySQL 8.4 run 50637963758 SUCCESS; Composer/npm security audit 50637963711 SUCCESS.
- CI includes full SQLite PHPUnit, procurement receipt/workflow regressions, migration rollback/reapply, Pint, OpenAPI, frontend contracts and production build; MySQL full Laravel suite and rollback/reapply; dependency security audits.
- Real-browser Assistant4 QA was skipped by its workflow gate; local WAMP, RTL/responsive/keyboard/accessibility and visual review have not been performed.
- Current domain gaps: rental goods, auto-service, sports, clinical/beauty, bakery, scrap/recycling, insurance, woodworking and distribution need evidenced requirements and/or new workflow implementation. Fixed-assets and organizational procurement have CI-verified V1 with clearly documented parity/policy gaps.
- Next: build an evidence-bounded Rental Goods V1 using existing Workspace/Branch/Operations/Financial primitives; keep Holoo software-level kit names/eligibility unasserted until the complete official matrix is available.
- Branch topology: feature 213 ahead / 97 behind development; merge base 5025b7206f11cd52b054680de421aea2e1bd0200. Only root docs/DEVELOPMENT_CHECKPOINT.md overlaps in the read-only changed-tree comparison; preserve both branch histories.
- development remains 4abfec3d804688cd7e00721346ae2904976e0114; main remains 0339f608ea3055254128e7008210a1311838a14d. No merge, rebase or changes to either branch.


## Industry Pack Platform mission status refresh — 2026-12-20 (head 145b2bb)

- Active feature branch: `feature/lenya-industry-pack-platform`.
- Latest code/docs head at this checkpoint: `145b2bb3a01ddfbfd3cdf1f17cdc71a5d709d166`.
- `development`: `4abfec3d804688cd7e00721346ae2904976e0114`; unchanged. `main`: `0339f608ea3055254128e7008210a1311838a14d`; unchanged.
- Comparison against development: 228 commits ahead / 97 behind; diverged from merge base `5025b7206f11cd52b054680de421aea2e1bd0200`.
- Read-only changed-tree comparison: 98 feature paths, 63 development paths; the only overlapping changed path is this root checkpoint file. No application source path overlap was found. Preserve both append-only histories during any future authorized integration.
- Exact predecessor `dbfb5af4d4d997084023d7ba97ea7f22fff29814`: full SQLite PHPUnit suite and SQLite migration rollback/reapply passed; security audit run `50662738773` passed. Static quality failed only on import ordering in `PlansPageTest.php` and `PublicPlansPageTest.php`; those import orders were corrected in commits `9540cf6cee9cd517afcdcca6b272a2b7ae2951aa` and `145b2bb3a01ddfbfd3cdf1f17cdc71a5d709d166`. MySQL 8.4 run `50662738858` was cancelled.
- Exact-head Actions/status for `145b2bb3a01ddfbfd3cdf1f17cdc71a5d709d166` were not returned by the connected GitHub workflow/status query at checkpoint time. Treat SQLite/static quality, MySQL and security as unverified on this latest head until exact-SHA runs are observed.
- Rental Goods V1 is implemented in branch code with five focused feature tests covering asset registration/booking idempotency/overlap, asset retirement protection, branch isolation, handover/return/ledger-balanced settlement and partial payment, and deposit refund idempotency. These tests passed as part of the full SQLite suite on predecessor `dbfb5af4...`; current-head CI remains pending/unverified.
- Platform scope delivered: 14 server-owned Industry Pack manifests and lifecycle/entitlement gates; Workspace branding/private logo assets; Fixed Assets V1 register/lifecycle; Procurement V1 requisition/approval/quote/budget/receiving and payable reconciliation; Rental Goods V1.
- Remaining acceptance: exact-head SQLite/static/frontend build, MySQL 8.4, Composer/npm audit; owner WAMP and real-browser RTL/responsive/keyboard/accessibility/visual acceptance; complete requirements-to-route/role/permission/workflow/ledger traceability. Additional occupational areas remain incomplete (auto-service, sports, clinical/beauty, bakery, scrap/recycling, insurance, woodworking and distribution). Fixed-asset depreciation/tax book/impairment/insurance/journal bridge remain gated on approved accounting policy. Vendor-specific Holoo/Spad software-level eligibility and full parity are not claimed.
- Opened Draft PR #174 to `development` for validation only: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/174. It is not merged; GitHub initially reported `mergeable=false`. Do not merge while scope/validation gates remain.
- No commits, merges, rebases, force updates or other changes were made to `development` or `main`.
- Next: obtain exact-head CI evidence (if Actions are not triggered by the app-authored commits, arrange a repository-owner-triggered run), complete browser/WAMP acceptance, close documented domain gaps, then prepare a reviewed integration plan preserving both root checkpoint histories. Merge only after all conditions are met and the owner has authorized that final integration.


## Industry Pack branch checkpoint correction — 2026-12-20 (pre-append head 51d87a3)

- Reconciled the earlier checkpoint entry with the subsequent mission documentation commits. Pre-append branch tip was `51d87a368d58cc1586f6431bdeee06426236192f`; latest application-code head remains `145b2bb3a01ddfbfd3cdf1f17cdc71a5d709d166`.
- At this pre-append tip, feature-vs-development comparison is `234 ahead / 97 behind`, still diverged from `5025b7206f11cd52b054680de421aea2e1bd0200`; `development` is still `4abfec3d804688cd7e00721346ae2904976e0114`.
- Rental Goods V1's five focused Feature tests were present and passed as part of the full SQLite suite on predecessor `dbfb5af4d4d997084023d7ba97ea7f22fff29814`; the later commits fixed only the two Pint import-order findings and synchronized documentation/checkpoints.
- Security audit succeeded on that predecessor; MySQL 8.4 was cancelled. No exact-head workflow/status was returned for application-code SHA `145b2bb...`; exact-head CI remains unverified.
- Updated mission documents: `docs/industry-platform/FEATURE-GAP-MATRIX.md`, `ACCEPTANCE-MATRIX.md`, `README.md`, `IMPLEMENTATION-ROADMAP.md`, and `DEVELOPMENT_CHECKPOINT.md`. Rental Goods is now recorded as V1 implemented with CI/browser/vendor-parity gates pending.
- Draft PR #174 remains open against `development`; no merge has occurred. The PR head automatically follows the mission branch. Preserve both append-only root-checkpoint histories in any later authorized integration.
- `development` and `main` were not changed.


## Rental dashboard summary metric correction — 2026-12-20

- Pre-append branch tip: `d0e3accf65d55e117328fddac65ff99534c619b4`; latest application-code head: `ae6d9d190d32edce0722c5199edfe30bc956c9bd`.
- At the pre-append tip, feature-vs-development is `242 ahead / 97 behind`, status `diverged`, merge base `5025b7206f11cd52b054680de421aea2e1bd0200`. `development` remains `4abfec3d804688cd7e00721346ae2904976e0114`.
- Fixed Rental Goods summary undercounting: capped page lists had incorrectly supplied headline metrics; totals/availability/bookings/active/overdue now query full tenant/Workspace/branch scope, and outstanding balances stream through the decimal accumulator. Added the sixth feature regression test with 201 assets while the visible list remains capped at 200.
- The six-test count is reflected in industry gap, acceptance, README and roadmap documents. Five earlier Rental tests were included in the passing SQLite suite on predecessor `dbfb5af4...`; the sixth test and aggregation correction were added later and have no confirmed exact-head CI run.
- Predecessor CI: SQLite full suite and migration rollback/reapply passed; Pint failed only on two import-order findings subsequently corrected in `9540cf6...` and `145b2bb...`; predecessor security audit passed; MySQL 8.4 run was cancelled. Workflow/status query on `ae6d9d...` returned no associated run/status, so current-head validation remains unverified.
- Draft PR #174 remains open for validation only. Feature branch remains divergent and is not ready to merge: current exact-head validation, owner WAMP/browser acceptance, wider route/role/permission/ledger traceability and remaining industry domains are incomplete.
- `development` was not changed and is still `4abfec3d804688cd7e00721346ae2904976e0114`. `main` was not changed; comparison still reports `0339f608ea3055254128e7008210a1311838a14d` as main and `1140` commits of development ahead, with zero behind.
- Preserve both append-only root checkpoint histories in a future integration. No merge, rebase or force update has been performed.


## Shared append-only checkpoint reconciliation — 2026-12-20

- This feature-branch checkpoint copy contains the common base followed by the exact append-only Development checkpoint tail and the exact append-only Industry Platform feature checkpoint tail. Neither tail was discarded, rewritten or summarized.
- This is a file-content conflict preparation only. No Development commit, merge, rebase or force update was performed.
- Common base: `5025b7206f11cd52b054680de421aea2e1bd0200`; Development checkpoint snapshot: `329cbee4d496b1a8b074a70ce4102e2417289f69`; previous feature checkpoint blob: `3df7a02544d20f7de54c051f6326968aa1a08001`.
- Reconstructed content lengths: base 272534, Development append 24096, feature append 27465; both source blobs were verified by recreating their Git blob hashes before this write.
- During later PR integration, retain both ordered histories and review the resulting root checkpoint. `main` remains untouched.


## Industry Pack Rental Goods route isolation and traceability — 2026-12-20

- Active feature branch: `feature/lenya-industry-pack-platform`; current development remains `4abfec3d804688cd7e00721346ae2904976e0114`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Latest Rental Goods code/test commits:
  - `ce198b58ee9b1f476895d2f7ef3dbbc1c7ae82ba`: compute summary counts from complete tenant/Workspace/branch scope, not bounded visible lists.
  - `c4e10e886b37840e8153700e13399cc5d2061937`: expanded the summary test to seed 201 assets, 101 confirmed bookings and 101 overdue active contracts; visible lists remain capped at 200/100/100 while metrics assert 201/101/101 and total receivable 505.0000.
  - `bac2245685ceccfd23ce3d75a2d24e632b5b35c2`: HTTP route-level tenant/Workspace/record isolation regression (non-member Forbidden; foreign Workspace Not Found; foreign asset update denied; persisted foreign row unchanged).
- Added `docs/industry-platform/TRACEABILITY-MATRIX.md` and linked it in the industry README. It maps platform, brand, fixed asset, procurement and rental implementation to routes, authorization, workflow tests, scope and ledger behaviour.
- Updated Rental Goods documentation to seven focused Feature tests. The newest aggregate test and route IDOR test have not yet been executed by CI.
- Root checkpoint histories were compared against common base `5025b7206f11cd52b054680de421aea2e1bd0200`; both base-to-development and base-to-feature files were strict append-only descendants. The branch copy now contains: common base + exact Development-only tail + exact Industry Platform-only tail + a reconciliation note. Both source blobs and the reconstructed final blob were SHA-verified. This resolves the overlapping root checkpoint content without merging branch histories or changing Development.
- Feature comparison at last read: 253 ahead / 97 behind Development; status diverged; mission remains on the feature branch. PR #174 remains Draft and unmerged.
- Latest exact-code workflow/status lookup for `bac2245685ceccfd23ce3d75a2d24e632b5b35c2` returned no Actions runs or commit statuses. Predecessor `dbfb5af4...` passed full SQLite and migration rollback/reapply; its static quality failure was only the two Plans import-order findings corrected in `9540cf6...` and `145b2bb...`; predecessor security audit passed; MySQL 8.4 was cancelled. No latest-head CI success is claimed.
- Owner WAMP/browser RTL/responsive/keyboard/accessibility acceptance, systematic role-by-route deny tests, MySQL high-contention reservation/financial retry tests, official product kit/manual research and remaining occupational domain work are still outstanding.
- `development` and `main` were not modified; no merge, rebase or force update has been performed.


## Industry Pack permission projection and rental validation update — 2026-12-20

- Active feature branch: `feature/lenya-industry-pack-platform`.
- Latest application/test code head at this checkpoint: `3f671e13e3a4db6acf214f3b3e6162d2e1d7cc08`.
- Latest mission Checkpoint append: `1ab20091ef59d8f31f00ef9e78b3521eaaaaabb9`.
- Mission branch remains 314 commits ahead / 97 behind `development`, diverged from `5025b7206f11cd52b054680de421aea2e1bd0200` at last comparison. Current `development` is `4abfec3d804688cd7e00721346ae2904976e0114`; current `main` is `0339f608ea3055254128e7008210a1311838a14d`.
- Added quota-aware read-only controls across Rental, Procurement, Industry Pack manager and Workspace branding. Read-only projections hide mutation controls, while server-side authorization remains authoritative.
- Fixed procurement PO conversion projection: now requires `procurement.manage` plus the profile-specific order permission. Added a custom UUID-keyed role regression with `store.manage` but without `procurement.manage`; it must not receive `canConvert=true`.
- Procurement Feature suite now has 17 authored methods; WorkspaceBrandTest 7; WorkspaceIndustryPackManagementTest 5; Rental workflow test 8. These newly authored quota/permission and rental tests have no confirmed exact-head CI result.
- Traceability/Acceptance documentation now covers the cross-module quota projection, procurement conversion permission pairing, Rental domain and test evidence.
- Exact-head workflow/status query for `3f671e13e3a4db6acf214f3b3e6162d2e1d7cc08` returned no Actions runs or commit statuses. No exact-head pass is claimed. Predecessor `dbfb5af4d4d997084023d7ba97ea7f22fff29814` passed full SQLite and migration rollback/reapply; its formatting-only failures were later corrected; security audit passed; MySQL 8.4 run was cancelled. No local PHPUnit/WAMP/browser acceptance is claimed.
- PR #174 remains open Draft against `development`; no merge has occurred.
- Root checkpoint still preserves the exact append-only Development and feature branch tails from the common merge base; this append extends only the feature branch's copy. `development` and `main` remain unchanged.
- Remaining before merge: obtain exact-head SQLite/static/frontend, MySQL 8.4, Composer/npm audit; owner WAMP and browser RTL/responsive/keyboard/accessibility tests; complete systematic role-by-route and high-contention MySQL testing; complete or explicitly defer remaining occupational-domain scope and vendor manuals; keep accounting-policy-dependent asset posting disabled.


## Industry Pack active/compatibility profile gate — 2026-12-20

- Latest application/test code commit: `f420a8c2c6481a6a1b5afe714f2b2de2ad747eee`; latest branch documentation tip before this append: `d121c17bdd743f26c2dd16b052e9846d37eab018`.
- Workspace profile inventory is 15 definitions: 14 active packs plus `commercial.legacy` compatibility. Existing Workspaces continue resolving the compatibility entry, but new Workspace creation must not accept it.
- Added selectable-only profile APIs and applied them to onboarding props, HTTP profile/pack validation and the domain provisioning service. Direct service calls and HTTP requests cannot create a new `commercial.legacy` Workspace.
- Added Registry Unit regression for exactly 14 selectable profiles and the single compatibility entry (Registry Unit test file now 21 methods). Added Workspace creation Feature regression for onboarding exclusion, HTTP rejection and direct domain-service rejection (BusinessWorkspaceCreationTest now 14 methods).
- Added and linked `docs/industry-platform/PROFILE-ROUTE-PERMISSION-MATRIX.md`, mapping all 15 profile definitions and 14 server-owned module contribution sets to routes, navigation, permissions and reports. The matrix explicitly distinguishes shared-module contributions from complete vertical parity.
- Updated Acceptance, Traceability, README, Feature Gap and Roadmap documentation. Import ordering and the Create Workspace controller method declaration were normalized after the new code changes.
- Branch at last verified comparison: 344 ahead / 97 behind `development`; diverged from merge base `5025b7206f11cd52b054680de421aea2e1bd0200`; only overlapping changed file remains this root Checkpoint. `development` remains `4abfec3d804688cd7e00721346ae2904976e0114`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Exact-head workflow/status lookup for `f420a8c...` returned no Actions runs or commit statuses. The latest profile tests and permission changes are unverified by CI; no local PHPUnit/WAMP test is claimed.
- PR #174 remains open Draft and unmerged. Do not merge or rebase. Keep both append-only root checkpoint tails.


## Lenya occupational platform continuation — 2026-12-20

### Authoritative mission branch snapshot
- All work in this update is confined to `feature/lenya-industry-pack-platform`, which the owner explicitly assigned for this mission.
- Latest mission implementation/test SHA before this checkpoint append: `493e0ecd428856955b439dda87abfff4ea5e30f4`. Latest feature tip immediately before this append: `04b4215759c815d5cbf6d4e0259a7623cf34c4e2` (mission checkpoint append).
- Latest comparison observed before this append: **566 ahead / 1,825 behind** `development`; merge base `5025b7206f11cd52b054680de421aea2e1bd0200`. `development` was `d74dae4bd3f858f6e08b00fd37ae1af1b165b1b5`.
- `main` remained `0339f608ea3055254128e7008210a1311838a14d`; `development` and `main` were not changed by this mission.
- PR #174 remains open Draft, unmerged and unmergeable. It points to `development`; no merge, rebase or force update was performed.
- Current-head Actions/status lookups returned no workflow run and no commit status. No pass is claimed.

### New occupational support
- The profile catalogue contains 65 definitions: 64 selectable profiles plus one compatibility-only `commercial.legacy` entry. 57 selectable profiles bind to 23 server-owned workflow domains; remaining profiles use the existing Store, Restaurant, Gaming, Hospitality and Rental engines.
- Expanded the shared server-owned workflow catalogue and profile-specific forms for auto service, sports facilities, administrative medical appointments, beauty clinic, bakery/grains, non-hazardous recycling, insurance policy/claim administration, wood/MDF, distribution, stone processing, retail/trade, contracting, print/copy, HVAC, catering, property, salons, car wash and after-sales.
- Added specialized record paths for confectionery batch production (only confectionery), insurance claim cases, distribution delivery stops (only distribution, not catering), salon service packages, car-wash membership cards and computer/mobile assembly jobs (only computer/mobile).
- Enforced server-side profile/type allowlists so the UI selector and service API cannot create unrelated trade or occupational record types.
- Kept Store, Inventory, Manufacturing, Operations, Project Accounting and Finance authoritative for their core stock and ledger data; the workflow layer stores specialist lifecycle, references and audit history rather than duplicating financial ledgers.

### Security, data and UX protections
- Medical appointments remain administrative-only with a system-generated generic title, no contact-name/phone fields, UUID-only opaque reference, fixed appointment-kind options and no clinical record, diagnosis, prescription or medical history.
- Currency service is a compliance/referral case log only; transaction amount, unit, quantity and currency are prohibited and no rate, exchange execution, cash movement or settlement is implemented.
- Recycling material groups are limited to paper, cardboard, glass, plastic and common non-hazardous metals. Sports betting is not supported. Wood/MDF and stone workflows do not expose machine settings, toolpaths or equipment commands.
- Workflow service rechecks tenant, Workspace, branch, membership, profile/plan entitlement, permissions, revision and item/branch-bound idempotency.
- Event history is append-only at the Eloquent model and SQLite/MySQL database-trigger layers. A Feature test attempts direct Query Builder update/delete and expects rejection.
- The generic RTL Workspace UI renders server-owned field/status labels and localized select options.

### Tests and official source comparison
- Workflow catalog Unit suite: **15 methods**. Workflow Feature suite: **22 methods**. Payroll schema Feature suite: **5 methods**.
- A data-driven Feature test exercises a create path for each of the 57 workflow-bound profiles; focused paths cover confectionery, claim cases, distribution stops, salon packages, wash-membership cards and computer/mobile assembly.
- Official evidence documentation now maps the 27 visible APEX occupational-menu categories and separately records standalone products. It includes current product-page capability observations for stone, currency exchange, confectionery, salon, car wash, property, auto parts, computer/mobile and iron, plus the 2026-12-20 APEX menu/Academy/official order-page verification.
- Product descriptions and order selectors are not full technical manuals or proof of software-level kit eligibility. Full vendor parity is not claimed.
- None of the current code tests or builds were run locally in this environment. No exact-head GitHub Actions run/status is available. The previously observed SQLite candidate failure, cancelled MySQL suite and payroll migration replay issue are recorded in the mission checkpoint; later fixes still await exact-head confirmation.

### Updated mission files
- `app/Support/IndustryWorkflows/IndustryWorkflowCatalog.php`
- `app/Support/Workspaces/WorkspaceProfileCatalog.php`
- `app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php`
- `resources/js/pages/workspaces/industry-workflows/index.tsx`
- `database/migrations/2026_12_20_170000_create_industry_workflow_domain.php`
- `tests/Unit/IndustryWorkflows/IndustryWorkflowCatalogTest.php`
- `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php`
- `tests/Feature/Payroll/PayrollFoundationSchemaTest.php`
- `docs/industry-platform/OCCUPATIONAL-DOMAIN-MATRIX.md`
- `docs/industry-platform/HOLoo-SOURCE-CATALOG.md`
- `docs/industry-platform/PROFILE-ROUTE-PERMISSION-MATRIX.md`
- `docs/industry-platform/FEATURE-GAP-MATRIX.md`
- `docs/industry-platform/LENYA-CURRENT-COVERAGE.md`
- `docs/industry-platform/ACCEPTANCE-MATRIX.md`
- `docs/industry-platform/TRACEABILITY-MATRIX.md`
- `docs/industry-platform/IMPLEMENTATION-ROADMAP.md`
- `docs/industry-platform/README.md`

### Remaining gates
1. Exact-head full SQLite/PHPUnit, Pint/static quality, OpenAPI/frontend contracts, Vite production build and Composer/npm audits.
2. Exact-head MySQL 8.4 migrations, full suite, rollback/reapply and high-contention/idempotency checks.
3. Systematic role-by-route deny-by-default review and owner WAMP/browser RTL, responsive, keyboard/focus, accessibility and visual acceptance.
4. Official manuals, edition-specific kit eligibility, provider/device integrations, specialist reporting and approved inventory/ledger handoffs.
5. Keep PR #174 Draft. No merge/rebase or change to `main` without explicit owner authorization.


## Profile-family and occupational verification continuation — 2026-12-20

### Git and PR snapshot
- All work remains on `feature/lenya-industry-pack-platform`, explicitly assigned for this mission.
- Latest profile-family test commit: `8261ec8d6bdcdc64d7703443470851046cdc9483`; latest feature tip immediately before this append: `0ec3815ef4ce7c5bc99c8fe9027e797e93b69d65` (mission checkpoint append).
- Latest compare observed: **569 ahead / 1,828 behind** `development`, merge base `5025b7206f11cd52b054680de421aea2e1bd0200`; `development` at `487e0ba6bc1a554d7523a246e6564c0a74234757`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Neither `main` nor `development` was changed.
- PR #174 remains open Draft, unmerged, not mergeable; no merge/rebase/force update was performed.
- Current-head Actions/status lookups returned no workflow run and no commit status. The latest candidate is not CI-verified.

### Additional profile validation
- Added `every_selectable_profile_resolves_to_a_supported_organization_type` to `tests/Unit/IndustryPacks/IndustryPackRegistryTest.php`.
- It iterates all 64 selectable profiles and verifies that commercial profiles map to `OrganizationBusinessType::options()`, industrial profiles map to `WorkspaceProfileCatalog::industryTypes()`, and contracting profiles map to `WorkspaceProfileCatalog::contractingTypes()`, with no conflicting family attributes.
- Current authored test inventory:
  - Industry Pack Registry Unit: **22 methods**.
  - Industry Workflow Catalog Unit: **15 methods**.
  - Industry Workflow Feature: **22 methods**, including a valid create path for each of the 57 workflow-bound profiles.
  - Payroll schema Feature: **5 methods**.
- Test counts are source inventory only; the full suites have not been executed on the current SHA.

### Current profile/domain state
- 65 profile definitions, 64 selectable, one compatibility-only; 57 bind to 23 workflow domains.
- New profile-specific record types remain restricted: confectionery `food_batch`; distribution `delivery_stop`; insurance `claim_case`; salon `service_package`; car-wash `wash_membership`; computer/mobile `assembly_job`.
- The delivery-stop record is explicitly under Distribution and not Catering; the test asserts this boundary.
- Occupational and source documentation is updated: 27 visible APEX occupational-menu categories and separately listed official products, including current product-page capability observations and explicit manual/edition/kit evidence gaps.

### Validation status and next action
- No local PHPUnit, MySQL, Pint, TypeScript/Vite, WAMP or browser test is claimed. The runtime has no source checkout and could not resolve github.com from the container.
- Exact-head CI is still mandatory: full SQLite suite, Pint/static/OpenAPI/frontend contracts, Vite build, Composer/npm audit, MySQL 8.4 migrations/full suite/rollback-reapply and high-contention tests.
- Browser/WAMP RTL/responsive/keyboard/accessibility acceptance, systematic role-by-route review, product manuals/kit eligibility and approved inventory/ledger handoffs remain open.
- PR #174 stays Draft; merge/rebase remains prohibited without explicit owner approval.


## Current Lenya industry-platform continuation — 2026-12-20

### Exact feature-branch state
- Work remains on `feature/lenya-industry-pack-platform`, the mission branch assigned by the repository owner.
- Latest implementation/test tip before this root checkpoint append: `22f08f14209d7028ecf0ac73f1eb2ac662adb4e0`; latest feature documentation append before this root update: `044b5a7b8ccfa02420d2a1658ef130ca07c98f1e`.
- At the latest verified comparison: **591 ahead / 1,828 behind** `development`, merge base `5025b7206f11cd52b054680de421aea2e1bd0200`; `development` observed at `487e0ba6bc1a554d7523a246e6564c0a74234757`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` and `main` have not been changed by this mission.
- PR #174 remains open Draft, unmerged and mergeable=false. Its base branch is `development`. No merge/rebase/force update was performed.
- GitHub Actions run and combined-status queries for the exact current code SHA returned no records. No current-head CI pass is claimed.

### Occupational support inventory
- 65 Workspace profile definitions: 64 selectable and one compatibility-only `commercial.legacy`.
- 57 selectable profiles map to 23 server-owned workflow domains; 17 modules are registered in the contribution catalogue.
- The 27 visible APEX occupational-menu categories are represented, with standalone official products and their evidence tracked separately.
- General catch-all templates remain available for general Store/trade, other services, other manufacturing and contracting/project administration. They permit a new occupation to use shared Workspace services without falsely claiming a bespoke specialist module or vendor parity.
- Profile-specific record type restrictions are server-enforced. Confectionery-only `food_batch`; distribution-only `delivery_stop`; insurance `claim_case`; salon `service_package`; car-wash `wash_membership`; and computer/mobile-only `assembly_job` have focused Unit/Feature coverage.
- Retail trade record types are restricted by the selected profile. Cross-trade submissions fail closed. Delivery stops are registered under Distribution and not Catering.
- The 64 selectable profile definitions were structurally compared with the organization type catalogues: 51 canonical commercial types, 10 industrial types and three contracting types, with no missing or conflicting family mapping. Registry Unit coverage now asserts bidirectional set equality for all three families.
- Store, Inventory, Manufacturing, Operations, Project Accounting and Finance remain authoritative for their core stock, project-accounting and ledger data; the workflow layer records occupational lifecycle and audit references rather than duplicate ledgers.

### Privacy and security
- Medical appointments remain administrative-only: fixed generic title, no patient contact-name/phone fields, UUID-only opaque reference, fixed appointment-kind options, and no diagnosis/prescription/clinical-history data.
- Free-form medical transition notes are now prohibited at both the HTTP controller and domain-service boundaries. The service normalizes an empty note to null before audit-event persistence; a Feature test checks both rejection paths and unchanged status/revision/event count.
- Currency-service cases are compliance/referral-only. No exchange rate, execution, cash movement or settlement; transaction amount, quantity, unit and currency are prohibited.
- Recycling excludes hazardous material categories; sports has no betting; MDF/stone workflows expose no equipment or machine-control instructions.
- Workflow records/events are tenant/Workspace/branch scoped, with membership, active-branch, entitlement, permission, revision and item/branch-bound idempotency checks.
- Audit events reject Eloquent update/delete and SQLite/MySQL triggers reject direct Query Builder update/delete.

### Authored test inventory (not yet executed on this HEAD)
- Industry Pack Registry Unit: **22 methods**.
- Industry Workflow Catalog Unit: **15 methods**.
- Industry Workflow Feature: **23 methods**.
- Payroll schema Feature: **5 methods**.
- All 57 workflow-bound profiles have data-driven valid-create coverage. Additional Feature coverage includes specialty record types, medical HTTP privacy, transition-note denial, tenant/branch isolation, idempotency and append-only event enforcement.
- PHP import order was textually checked in the newly touched workflow controller/service, catalog, migration, Registry/Workflow Unit, Workflow/Payroll Feature and Plans Feature files; two unsorted import groups were corrected. This is not a full Pint execution.

### Current verification boundary and required next work
- No local repository checkout is available in this runtime; container DNS could not resolve github.com. No local PHPUnit, MySQL, Pint, TypeScript/Vite, WAMP or browser test is claimed.
- Exact-head full SQLite/PHPUnit, Pint/static/OpenAPI/frontend contracts, Vite production build, Composer/npm audits, MySQL 8.4 migrations/full suite/rollback-reapply and high-contention/idempotency tests remain mandatory.
- Owner WAMP/browser RTL, responsive, keyboard/focus, accessibility and visual acceptance remain open.
- Systematic role-by-route deny-by-default review, official product manuals and exact software-level/kit eligibility, approved inventory/ledger handoffs, domain reports and provider/device integrations remain open.
- Both Checkpoint files are append-only resume references. Continue from this state without repeating completed work.
- Preserve PR #174 as Draft. No merge/rebase or change to `main` without explicit owner authorization.


## Current Lenya industry-platform continuation — 2026-12-20 (active branch access)

### Exact feature state
- Mission branch: `feature/lenya-industry-pack-platform`.
- Latest code/test commit before this append: `87eb5077e826b6d7dcc6b0450d6c2815e8fad0cb` (active branch membership denial regression); latest branch documentation tip before this append: `1ebe831134b9ea47a25463d1b09e368e7b46e584`.
- Latest comparison observed: **600 ahead / 1,828 behind** `development`, merge base `5025b7206f11cd52b054680de421aea2e1bd0200`; `development` at `487e0ba6bc1a554d7523a246e6564c0a74234757`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `development` and `main` were not modified.
- PR #174 remains open Draft, unmerged and unmergeable; no merge/rebase/force update was performed.
- Exact-head Actions/status lookups returned no workflow runs and no commit statuses. No exact-head CI pass is claimed.

### New active-branch authorization regression
- Added `test_workspace_member_without_active_branch_membership_cannot_read_workflow`: an active tenant/Workspace member without an active branch assignment receives HTTP 403 when reading a branch workflow; the test also asserts no workflow records or events are present.
- Branch scope comes from active branch memberships for non-owner/admin users. This regression explicitly covers the empty assignment set, ensuring Workspace membership alone does not grant branch data access.
- Existing tests also cover member read-only behavior, branch-viewer write denial, cross-branch item protection and revision/idempotency boundaries.

### Authored test inventory (not yet executed on this HEAD)
- Industry Pack Registry Unit: **22 methods**.
- Industry Workflow Catalog Unit: **15 methods**.
- Industry Workflow Feature: **24 methods**.
- Payroll schema Feature: **5 methods**.
- All 57 workflow-bound profiles have data-driven valid-create coverage. Feature coverage includes specialty record types, medical HTTP privacy and transition-note rejection, tenant/branch isolation, no-branch-membership denial, idempotency, localized read models and append-only event enforcement.
- README, coverage, acceptance, traceability, feature-gap and roadmap docs now describe the 24-method workflow Feature suite and active branch-membership requirement.

### Remaining verification
- No local PHPUnit, MySQL, Pint, TypeScript/Vite, WAMP or browser test is claimed. There is no local repository checkout in this runtime; container DNS could not resolve github.com.
- Exact-head full SQLite/PHPUnit, Pint/static/OpenAPI/frontend contracts, Vite production build, Composer/npm audits, MySQL 8.4 migrations/full suite/rollback-reapply and high-contention/idempotency tests remain mandatory.
- Owner WAMP/browser RTL, responsive, keyboard/focus, accessibility and visual acceptance remain open.
- Systematic role-by-route deny-by-default review, official product manuals/kit eligibility, approved inventory/ledger handoffs, domain reports and provider/device integrations remain open.
- Preserve PR #174 as Draft. No merge/rebase or change to `main` without explicit owner authorization.


## Resume checkpoint — 2026-12-20 (industry platform continued)

## Resume checkpoint — 2026-12-20 (industry platform continued)

### Verified branch snapshot
- Active branch: `feature/lenya-industry-pack-platform`.
- Source/code HEAD immediately before these checkpoint-only commits: `186b356cd67929bfa0cb1bf59922848a44d60a94`.
- Latest observed `development`: `969d4e4cae583fd088408d8dac0720e271d24310`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare with current `development`: **646 commits ahead / 1,836 behind**, diverged from merge base `5025b7206f11cd52b054680de421aea2e1bd0200`. Do not rebase or merge implicitly. A deliberate integration review is required.
- PR #174: open, Draft, unmerged, `mergeable=false`; URL: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/174. Its reported base SHA is `4abfec3d804688cd7e00721346ae2904976e0114`, older than the current `development` SHA observed above. Re-check PR base/head metadata before any future integration.
- `main` was not modified.

### Work completed since the earlier checkpoint
- Expanded the catalogue from 65 definitions (64 selectable plus legacy) to **73 definitions: 72 selectable and one compatibility-only**.
- Added eight bounded profile/type definitions: `commercial.china_crystal`, `commercial.kitchenware`, `commercial.baby_goods`, `commercial.sporting_goods`, `commercial.handicrafts`, `commercial.disposable_goods`, `commercial.animal_feed`, and `commercial.butcher`.
- Registered eight canonical organization business types and localized options. All 72 selectable profiles map to 59 commercial, 10 industrial and three contracting types.
- Bound 65 profiles to 23 server-owned workflow domains. Retail/food profiles are constrained by server-side allowlists: 32 profiles use `retail_trade`; five use `food_retail`.
- Strengthened scheduling collision detection across sports facility/instructor, medical practitioner, clinic room/specialist and salon staff resources. Adjacent back-to-back bookings remain valid.
- Strengthened insurance data integrity: policy references are unique per branch; claims must reference an existing same-branch policy and their reported date must lie within policy effective/expiry dates.
- Strengthened distribution child/parent integrity: a delivery stop can only be created for a draft/planned same-branch run; dispatch requires the complete contiguous stop sequence; stops progress only after dispatch; runs cannot close until all declared stops are delivered or returned; closed runs reject new stops.
- Added regressions for these controls and updated the PR description and occupational/source/acceptance/traceability/roadmap/checkpoint documentation.

### Current source test inventory — authored, not run on this exact HEAD
- Industry Pack Registry Unit: **22 methods**.
- Industry Workflow Catalog Unit: **16 methods**.
- Industry Workflow Feature: **28 methods**, including a create path for each of the 65 workflow-bound profiles.
- Payroll schema Feature: **5 methods**.
- These are authored test methods only. They are not a passing test result.

### Changed files in this continuation
- `app/Support/Workspaces/WorkspaceProfileCatalog.php`
- `app/Support/Workspaces/OrganizationBusinessType.php`
- `app/Support/IndustryWorkflows/IndustryWorkflowCatalog.php`
- `app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php`
- `tests/Unit/IndustryWorkflows/IndustryWorkflowCatalogTest.php`
- `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php`
- `docs/industry-platform/HOLoo-SOURCE-CATALOG.md`
- `docs/industry-platform/OCCUPATIONAL-DOMAIN-MATRIX.md`
- `docs/industry-platform/PROFILE-ROUTE-PERMISSION-MATRIX.md`
- `docs/industry-platform/FEATURE-GAP-MATRIX.md`
- `docs/industry-platform/README.md`
- `docs/industry-platform/ACCEPTANCE-MATRIX.md`
- `docs/industry-platform/TRACEABILITY-MATRIX.md`
- `docs/industry-platform/LENYA-CURRENT-COVERAGE.md`
- `docs/industry-platform/IMPLEMENTATION-ROADMAP.md`
- PR #174 description.

### Verification status and limitations
- Latest exact-head GitHub Actions run lookup and combined-status lookup returned **no runs and no commit statuses** for the branch SHA observed at this checkpoint.
- No local repository checkout is available in this runtime; the earlier container could not resolve `github.com`. Therefore no local PHPUnit, MySQL, Pint, TypeScript/Vite, Composer/npm audit, WAMP or browser test is claimed.
- Previous successful SQLite/MySQL/security CI evidence belongs to earlier source commits and is not evidence that these latest changes pass. A prior MySQL operations run was cancelled; exact-head MySQL verification remains open.
- Manufacturer-owned distribution product features were inspected and documented. Several detailed occupational product bodies/manuals remain unavailable; reseller pages are marked secondary evidence. Full edition/optional-kit eligibility is not verified.
- Exact-head testing, systematic role-by-route deny-by-default review, owner WAMP/browser RTL/accessibility acceptance, inventory/ledger handoffs, domain reports and real provider/mobile integrations remain open.

### Next safe action
1. Inspect latest branch/PR/checkpoint state again before editing.
2. Run exact-head full SQLite/PHPUnit, Pint/static/OpenAPI/frontend contracts, Vite build and Composer/npm audits in an environment with the repository checkout.
3. Run MySQL 8.4 full suite and migration rollback/reapply plus high-contention/idempotency tests.
4. Perform role-by-route and browser/WAMP acceptance; complete product-manual and approved accounting/inventory integration review.
5. Keep PR #174 Draft. Do not merge or rebase until the owner explicitly authorizes integration after review.



## Resume checkpoint — 2026-12-20 (latest industry workflow integrity)

### Latest source snapshot before this checkpoint append
- Feature branch: `feature/lenya-industry-pack-platform`.
- Latest source/docs HEAD before these two checkpoint commits: `4f2abde2d27a1a117acea134fac9aace8b2d4ad5`.
- Latest observed `development`: `49f636e810495da520745f08d4cdfe61c89d6516`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare: **667 ahead / 1,837 behind** `development`, diverged from merge base `5025b7206f11cd52b054680de421aea2e1bd0200`.
- PR #174 remains open Draft, unmerged, and `mergeable=false`. The updated PR body records current profile/test scope. Its reported base SHA remains `4abfec3d804688cd7e00721346ae2904976e0114`, which is older than the observed development tip; treat this as another integration checkpoint and re-fetch before any future action.
- No rebase/merge was made. `main` was not changed.

### Additional delivery cancellation integrity
- `distribution.delivery_stop` now has a terminal `cancelled` state reachable only from `pending`.
- A stop may be cancelled only while its parent delivery run is `draft` or `planned`; after dispatch, the stop lifecycle must progress through operational states instead.
- A draft/planned run may be cancelled only when there are no stops or every registered stop has already been cancelled. This prevents a cancelled parent run from retaining active pending child stops.
- Added Unit regression `delivery_stop_cancellation_is_an_explicit_pre_dispatch_terminal_state`.
- Added Feature regression `test_delivery_run_cancellation_requires_each_registered_stop_to_be_cancelled_first`.
- Current authored test inventory: Registry Unit **22**, Workflow Catalog Unit **17**, Workflow Feature **29**, Payroll schema Feature **5**.
- Previous distribution lifecycle regression remains: dispatch needs all declared contiguous stops; stops cannot advance before dispatch; delivered/returned run closure needs all stops terminal; closed runs reject new children.

### Latest verification and docs
- The exact-head Actions and combined-status lookups for `4f2abde` returned no workflow runs and no commit statuses. No exact-head passing status is claimed.
- README, acceptance, traceability, current-coverage, feature-gap, roadmap and profile matrix reflect 17 Workflow Catalog Unit methods and 29 Workflow Feature methods. Source and acceptance docs describe coordinated delivery cancellation.
- No local PHPUnit, MySQL, Pint, Vite, Composer/npm audit, WAMP or browser test was run; the earlier runtime still lacks a local repository checkout and could not resolve GitHub DNS.
- Exact-head tests/static audits/MySQL 8.4/concurrency, route-role denial review, owner WAMP/browser accessibility, detailed manufacturer manuals/kit mapping and approved inventory/ledger/provider integrations remain open.

### Next action
1. Inspect latest branch SHA, development SHA, PR #174, and both checkpoint tails.
2. Run the exact-head suite in a connected repository checkout; resolve failures based on logs, not assumptions.
3. Complete role-by-route, MySQL/high-contention and browser/WAMP acceptance.
4. Keep PR #174 Draft. No rebase or merge until explicit owner authorization.



### Resume checkpoint — 2026-12-20 (occupational lifecycle completion pass)

### Resume checkpoint — 2026-12-20 (occupational lifecycle completion pass)

#### Repository snapshot
- Active branch: `feature/lenya-industry-pack-platform`.
- Source HEAD immediately before these checkpoint appends: `578ec30b1c7d941d5ce739871b4d0bdf21f79c6b`.
- Latest observed `development`: `1ad096ae308a9abff9dfa52cce1d4aa802003432`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`; `main` was not modified.
- Feature comparison to `development`: **787 ahead / 1,972 behind**, diverged from merge base `5025b7206f11cd52b054680de421aea2e1bd0200`.
- PR #174: open, Draft, unmerged, `mergeable=false`; URL: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/174. PR base SHA remains `4abfec3d804688cd7e00721346ae2904976e0114`, older than the currently observed `development` tip. Do not treat it as an integration candidate without a fresh comparison and explicit plan.
- No rebase or merge was performed.

#### Work completed in this continuation
- Added revisioned `PATCH .../items/{item}/details` workflow endpoint with domain-schema validation, tenant/Workspace/branch scoping, permission checks, optimistic revisions, payload-bound Workspace-wide idempotency, linked-record and schedule revalidation, and immutable `details_updated` audit events.
- Audit event payload records only changed field keys; the UI presents localized labels. Read-only members and branch viewers do not receive raw `editableDetails` payloads and cannot PATCH records.
- Terminal detail edits are rejected generically wherever the server-owned transition graph has no outgoing state.
- Schedule updates are collision-checked; same-value updates are rejected as no-op; cancelling a booking releases the slot for rebooking; adjacent bookings remain valid.
- Auto-service stages require inspection/estimate, customer approval, technician/labour, final QC and delivery receipt/date evidence.
- Sports membership/facility-booking stages require member, booking and attendance references. Medical appointments remain administrative-only and require confirmation/attendance references; no patient contact or clinical data is stored. Beauty-clinic service start/completion requires consent and completion references only, never consent text or clinical notes.
- Bakery production/release/sale requires actual/waste/lot/date, QC and Store sales references. Non-hazardous recycling requires weigh ticket, grade, agreed rate and external settlement reference/date; no Lenya ledger posting is made by this workflow.
- Insurance policy/claim flow requires same-branch active policy at claim creation, policy-valid report date, unique branch policy/claim identifiers, insurer documentation before submission, insurer case reference before review, decision reference before closure. Claim identity and linked policy identity cannot be swapped after creation; administrative edits remain possible after the original policy expires, provided the original loss date remains within policy validity.
- MDF job flow requires work order, formula/waste estimate, quote, customer approval, Inventory material-issue reference, assembly/QC and delivery handover evidence; no machine-control or cutting-program data is exposed.
- Distribution run/stop lifecycle checks remain: complete contiguous child stop set before dispatch, stop progress only after dispatch, child-first pre-dispatch cancellation, terminal child resolution before parent close, and closed-run child rejection.
- Official source-to-code comparison was refreshed in `HOLoo-SOURCE-CATALOG.md` and `OCCUPATIONAL-DOMAIN-MATRIX.md`. Manufacturer evidence, reseller evidence and Lenya V1 coverage remain separate; no full vendor parity or kit eligibility is claimed.
- PR #174 body now reflects the latest scope, current SHA/topology and validation limitations.

#### Current profile/test inventory
- Workspace profiles: **73 definitions**, **72 selectable**, one compatibility-only legacy profile.
- Workflow bindings: **65 selectable profiles** across **23 server-owned domains**; 27 visible official Holoo APEX menu categories mapped separately from standalone product listings.
- Authored tests on source HEAD: Industry Pack Registry Unit **22**, Industry Workflow Catalog Unit **17**, Industry Workflow Feature **33**. A previous 34-method doc count was corrected against the current test source, which contains 33 methods.
- These are authored test method counts only, not passing test results.

#### Files changed in the continuation
- `app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php`
- `app/Support/IndustryWorkflows/IndustryWorkflowCatalog.php`
- `app/Http/Controllers/Workspaces/WorkspaceIndustryWorkflowController.php`
- `routes/industry-workflows.php`
- `resources/js/pages/workspaces/industry-workflows/index.tsx`
- `tests/Feature/IndustryWorkflows/WorkspaceIndustryWorkflowTest.php`
- `tests/Unit/IndustryWorkflows/IndustryWorkflowCatalogTest.php`
- `docs/industry-platform/README.md`
- `docs/industry-platform/ACCEPTANCE-MATRIX.md`
- `docs/industry-platform/TRACEABILITY-MATRIX.md`
- `docs/industry-platform/LENYA-CURRENT-COVERAGE.md`
- `docs/industry-platform/FEATURE-GAP-MATRIX.md`
- `docs/industry-platform/IMPLEMENTATION-ROADMAP.md`
- `docs/industry-platform/PROFILE-ROUTE-PERMISSION-MATRIX.md`
- `docs/industry-platform/HOLoo-SOURCE-CATALOG.md`
- `docs/industry-platform/OCCUPATIONAL-DOMAIN-MATRIX.md`
- PR #174 description.

#### Verification status
- Latest exact-SHA GitHub Actions lookups for both `push` and `pull_request` returned no workflow runs; combined status returned no commit statuses.
- No local repository checkout is available in this runtime. No PHPUnit, Pint/static analysis, TypeScript/Vite, Composer/npm audit, MySQL 8.4, WAMP, browser, RTL or accessibility test was run on this source HEAD.
- Earlier successful SQLite/MySQL/security CI results belong to predecessor commits and do not validate this latest work.
- The tests above are authored regressions only. The new policy-expiry edit regression, MDF full lifecycle, sports/medical/beauty reference-gate regression, schedule edit/cancel/rebook regression and all current source modifications remain unexecuted.
- Full official manuals, exact product edition/kit eligibility, approved inventory/ledger integration and owner browser/WAMP acceptance remain open.

#### Next actions
1. Re-fetch the latest branch, `development`, PR #174 and checkpoint state before any further edits.
2. Run exact-head SQLite/PHPUnit, Pint/static checks, frontend contracts, TypeScript/Vite build and Composer/npm audits in a connected repository checkout; resolve failures based on logs.
3. Run MySQL 8.4 full suite, migration rollback/reapply and high-contention/idempotency tests.
4. Review every write route for deny-by-default role/branch enforcement and carry out WAMP/browser RTL, responsive, keyboard and accessibility acceptance.
5. Continue source/kit research and specify inventory/ledger/provider handoffs; do not claim integrations until implemented and tested.
6. Keep PR #174 Draft. No rebase or merge until an explicit, reviewed integration decision is authorized by the owner.


## UX continuation checkpoint — notification center and branch management localization — 2026-12-20

- Verified source HEAD before this checkpoint update: `6ee985985b8a196d8bd4c83cc7e499c3691d3fc0`; live `development` at update time: `6ee985985b8a196d8bd4c83cc7e499c3691d3fc0`.
- Protected branch: `main` remains `0339f608ea3055254128e7008210a1311838a14d`. The mission branch `feature/lenya-comprehensive-ux-experience` remains untouched at `ed56c82064201c54685eb77673d851bdc564baf7`; no PR or branch merge was performed.
- New completed slice: `WorkspaceBranchSwitcher`, `WorkspaceOnboardingStepper` and `BranchCard` now consume the selected locale, render RTL/LTR direction, localize labels/status/aria text and step counts in fa/en/zh/fr/ru. Existing branch permission gates, vertical-specific links and main-branch deletion guard were preserved.
- New completed slice: `NotificationCenter` now uses locale-aware unread counters, accessible labels, date/time display, menu direction and empty-state/actions in five locales. The existing 30-second refresh, read-all PATCH and announcements links remain unchanged.
- Added and registered frontend contract tests: `tests/Frontend/Workspaces/branch-components-localization.test.mjs` and `tests/Frontend/Announcements/notification-center-localization.test.mjs`. Activity calendar and ownership transfer localization tests were also added in the preceding commits.
- Recent feature commits: `62fab78456def6e952d61409ce1a8ef06923547e` activity calendar localization; `4efd8e940ef0ab1a610186dbc44de1c9fb13c1ac` branch management controls localization; `ab152f326065a56d77193feb2c40b12d7f378093` notification center localization; `d977b44cde3eb8f663a70f1dbbc7d94fd5895a2f` notification locale dictionaries; `2c8656140feb7dc3184a650508fe79a29d330d07` notification contract; `6ee985985b8a196d8bd4c83cc7e499c3691d3fc0` contract runner registration.
- Exact-head CI snapshot at `6ee985985b8a196d8bd4c83cc7e499c3691d3fc0`: security audit `50705128665` completed successfully; frontend format runs `50705128641` and `50705128643` were in progress; tests `50705128585` were queued; MySQL had no visible run on this exact SHA at the snapshot. Formatter may create a follow-up commit, so re-check HEAD and rerun acceptance after it settles. Do not mark pending checks as passing.
- No local WAMP, PHPUnit, TypeScript/Vite, browser, RTL or accessibility acceptance was run in this runtime. GitHub Actions remains the current test source; local acceptance is still required.
- Remaining UX scope: broad page/component localization beyond the slices above; shared Smart Forms engine and form metadata; global notification categories/search/archive/retry/deduplication; accessibility WCAG 2.2 AA and 131-route responsive/browser review; drag/drop, bulk actions, undo/redo, adaptive UX, search discovery, inline edit, collaboration, privacy analytics, performance and offline recovery; full final acceptance.
- Next actions: re-fetch current branch/CI after formatter completion; fix any formatter/test failures; run exact-head tests, MySQL and security; continue the next incomplete UX slice; keep `main` and the separate mission branch untouched and do not merge.


## CI correction checkpoint — notification dropdown direction typing — 2026-12-20

- Code HEAD immediately before this checkpoint update: `68f3f1a9eb45ed7dcf88f80f8a34988ae60ef66e`; feature source branch remains `ed56c82064201c54685eb77673d851bdc564baf7`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- CI on preceding code SHA `6ee985985b8a196d8bd4c83cc7e499c3691d3fc0`: security audit passed; formatting passed; WAMP AI setup validation passed; broader test suite remained in progress. The Growth TypeScript/build job exposed a type error because Radix `DropdownMenuContent` does not accept a `dir` prop.
- Corrective commits: `b9e44fd6ca899426a0c1e8e9bd9854599b5996af` moved the direction and language attributes to an inner wrapper element; `68f3f1a9eb45ed7dcf88f80f8a34988ae60ef66e` aligned the notification contract test with that accessible wrapper. No notification routes, polling, read-all action or authorization logic changed.
- Current exact-head Actions at `68f3f1a9eb45ed7dcf88f80f8a34988ae60ef66e`: formatter run `50705458728` queued; tests `50705458778` pending; MySQL `50705458742` pending; security audit `50705458730` in progress. These are not passes; re-check their conclusions after completion.
- No local WAMP, PHP, TypeScript/Vite, browser, RTL or accessibility acceptance was run. Local acceptance and broad 131-route QA remain outstanding.
- Next: verify formatter and the exact-head type/test results, repair any additional real failures, then continue the remaining navigation descriptions and other open roadmap items.


## UX continuation checkpoint — command center descriptions — 2026-12-20

- Verified `development` HEAD before checkpoint: `706151f512e3f5bb0fe664d7b2100f75fce8da9c`; protected `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged); `feature/lenya-comprehensive-ux-experience` remains a separate branch and was not modified or merged.
- Completed this slice: added locale-aware description keys for command-center groups 01–04 and shortcut items 001–026 in fa/en/zh/fr/ru. The shortcut helper now resolves optional `descriptionKey` values via the locale dictionary; existing Persian fallback remains for items without translated descriptions. Navigation regression contract expanded to assert all new keys exist in each locale.
- Previously localized slices still present: dashboard and workspace/account cards, AI form required validation, branch selector/setup/cards/stepper, progressive onboarding, ownership transfer requests, activity calendar and notification center. Their acceptance remains subject to exact-head tests and browser/local QA.
- Exact-head Actions snapshot: security-audit#50706250095=completed/success; operations-mysql#50706247336=in_progress/pending; tests#50706244578=in_progress/pending. Formatter may create a follow-up commit; rerun/verify checks against the final current HEAD. No pending result is reported as passing.
- Not run locally: PHP/PHPUnit, frontend build/typecheck, browser, RTL/accessibility or WAMP acceptance.
- Next: verify current formatter, tests, security and MySQL workflows; inspect remaining shortcuts/groups and product pages for untranslated descriptions; then continue shared Smart Forms/accessibility and the open roadmap workstreams.


## UX continuation checkpoint — complete command-center descriptions and tenant test context — 2026-12-20

- Code HEAD immediately before this checkpoint update: `ddf64554f94767203814e283f3b2bb5704c89097`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `feature/lenya-comprehensive-ux-experience` remains separate at `ed56c82064201c54685eb77673d851bdc564baf7`. Neither branch was changed or merged in this slice.
- Completed navigation localization: all 103 shortcut items now have localized descriptions in fa/en/zh/fr/ru. Group descriptions now cover core/account, finance, operations, integrations, store, manufacturing, projects, business finance, loyalty, payroll, restaurant, gaming, hospitality, rental and administration. The shared shortcut helper resolves these keys through the current locale. Existing paths, permission gates, active-branch constraints and route behavior were preserved.
- Regression contract: `tests/Frontend/DesignSystem/workspace-navigation-localization.test.mjs` now verifies every localized description key in all five locale dictionaries and covers the full set of 103 shortcut item titles. The contract remains registered in `test:frontend:contracts`.
- Investigated two unrelated SQLite PHPUnit errors previously reported at code HEAD `706151f512e3f5bb0fe664d7b2100f75fce8da9c`: both followed HTTP requests that reset the scoped current-tenant context before direct model/service assertions. Added explicit `CurrentTenant::set($tenant)` in the affected test methods only; no tenancy enforcement or production service code was weakened. Commit: `ddf64554f94767203814e283f3b2bb5704c89097`.
- Latest exact-head CI for code SHA `ddf64554f94767203814e283f3b2bb5704c89097`: security audit `50707421313` queued; tests `50707421348` pending; MySQL `50707421289` pending. Previous code SHA `3bc4398d6ffd4888dfa139a351065f4ac0b6047d` had security success, while SQLite and MySQL were still in progress at the last snapshot. No pending result is reported as passing; re-check exact-head conclusions.
- Formatter passed for the preceding code head `bd75add0f3a052a39281f335bdbe6e0dbab0474c`; the latest tenant-only test commit did not alter frontend files. No local PHP, PHPUnit, TypeScript/Vite, browser, RTL or accessibility acceptance was run.
- Remaining UX scope: translate remaining product pages and server/API messages beyond the navigation slices; continue shared Smart Forms, WCAG 2.2 AA audit, responsive/browser review of 131 routes, dashboard layout builder, undo/redo, adaptive UX, search discovery, inline editing, notification categories/search/archive, collaboration, privacy analytics, performance and offline recovery.
- Next actions: verify test and MySQL outcomes on `ddf64554f94767203814e283f3b2bb5704c89097`; fix any remaining test fixture failures without weakening production tenant boundaries; continue the next incomplete UX roadmap slice; keep `main` and the separate mission branch untouched and do not merge.


## Industry Pack V1 integration and acceptance checkpoint — 2026-12-21 (UTC)

- Repository: `moeinmehrabanstarboy/lenya-ci-public`; working branch: `development`.
- Development source HEAD when prepared: `f3edd7b36cd078baa3518f8aa5449664575be539`. Industry Pack integration commit: `0c078014bd8218f00800353e0db1ee912d19dbf8` (`feat(industry): integrate industry platform V1 into development`), parent `126551c36b40214f57fa58be674f9f0be81f5fa0`.
- Source branch `feature/lenya-industry-pack-platform` was at `68b5966d392f3fa2d884e38c26e197e67bfe078a` at integration. Its 118 feature-diff paths (82 additions, 36 modifications) were integrated. Nine paths with independent Development changes were content-reconciled; two additional Development-side localization/contract support files were updated.
- Integration was a direct, non-merge commit on `development`. PR #174 remains open and Draft; it was not merged. Protected `main` was observed at `0339f608ea3055254128e7008210a1311838a14d` and remains unchanged.
- Integrated V1 scope: Industry Pack manifests/registry/install lifecycle; 72 selectable Workspace profiles plus one compatibility-only legacy profile; 65 profile-to-specialist-workflow bindings across 23 server-owned domains; Workspace branding/private logo assets; fixed-asset V1; procurement V1; rental-goods V1; and shared tenant/Workspace/branch-scoped specialist workflows with schema allowlists, revision checks, idempotency, append-only events and permission gates.
- Profile mappings and 27 visible Holoo APEX menu categories are documented separately from standalone product listings. Profile coverage is not full vendor parity: detailed manuals, edition/optional-kit eligibility and verified provider API contracts remain incomplete.
- Procurement feature coverage now includes quote expiry/currency/product/quantity/unit/completeness rejection, expired-award denial, and return → revisioned edit → resubmit with approval-round history. `ProcurementPolicyTest.php` has 17 test methods; `WorkspaceIndustryWorkflowTest.php` has 34; Rental has eight focused methods; fixed assets have six.
- Validation at this checkpoint preparation: security audit succeeded on exact source HEAD `f3edd7b36cd078baa3518f8aa5449664575be539` (run `50709436985`). SQLite tests `50709432098` were still preparing runtime route inventory; full PHPUnit had not started. MySQL 8.4 run `50709434455` was still preparing PHP before migrations. Frontend formatting had succeeded on predecessor `e7768cafb727ce13aa34726787366feffbd2ad7d` (run `50709347601`), not yet on this exact SHA. Earlier runs were cancelled by continuing Development commits; queued/in-progress/cancelled runs are not passing results. No local PHPUnit/Pint/TypeScript/WAMP run was performed in this runtime.
- Browser status: earlier Workspace dashboard/pricing Playwright acceptance succeeded on the integration predecessor `0c078014...`; later Settings RTL/accessibility tests were still in progress or cancelled on predecessor SHAs. Owner WAMP visual, responsive, keyboard and accessibility acceptance remains outstanding.
- Release gates still open: exact-head SQLite/PHPUnit; MySQL 8.4 full suite and migration rollback/reapply; exact-head PHP static/format and frontend contract/TypeScript/Vite checks; route-role security verification; owner WAMP RTL/responsive/keyboard/a11y acceptance; detailed manufacturer manuals and edition-kit traceability; and approved accounting/inventory/provider integration contracts.
- Scope deliberately excluded pending approved policy/contracts: fixed-asset depreciation/tax-book/automatic journals; clinical/treatment records; insurer policy issuance or premium rating; live currency execution; external integrations without verified vendor APIs; and MDF machine-control/toolpath data.
- Next: refresh `development` and workflow runs; finish exact-head CI and browser gates; fix only log-backed issues; then update both checkpoints again. Keep PR #174 Draft and request explicit owner approval before any merge. Never modify `main`.


## UX continuation checkpoint — settings security and avatar localization — 2026-12-20/21

- Code HEAD immediately before this checkpoint update: `3c7d6164fc6d3ce244637498b27e9c35eee1e99b`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; it was not modified. No branch or PR was merged.
- Completed settings localization: profile, privacy/analytics-consent, structured product feedback, shared settings sidebar/layout, breadcrumbs, security/password settings, active sessions, account deletion guard/dialog, 2FA setup/verification/recovery codes, passkey registration/removal, shared error title, and the Visi avatar gallery are now driven by fa/en/zh/fr/ru locale dictionaries with RTL/LTR direction and localized dates/numbers where applicable.
- Avatar figure titles/descriptions resolve by stable figure ID, while persisted figure values, XP unlock restrictions, PATCH `/settings/avatar`, and the account deletion/credential/session/2FA/passkey routes and confirmation gates remain unchanged.
- Added/updated contracts: `tests/Frontend/Settings/security-localization.test.mjs` now validates the security component routes/guards, MFA/passkey flows, absence of Persian hard-coded strings and locale-key presence; `tests/Frontend/Settings/settings-localization.test.mjs` now validates avatar figure mappings, progression and five-locale labels. Both remain registered in the frontend contract runner.
- Accessibility correction: Playwright exposed that the recovery-code toggle's visible label had been shortened to only “Show/Hide”. It now includes the localized recovery-code label as well, preserving the descriptive accessible/visible name. Code commit `1d4a98d3db3ea6048f4cb53f3f6dce78eecae7d0`; formatter-only commit `3c7d6164fc6d3ce244637498b27e9c35eee1e99b`.
- Validation snapshot at `3c7d6164fc6d3ce244637498b27e9c35eee1e99b`: frontend formatter passed on parent `1d4a98d3db3ea6048f4cb53f3f6dce78eecae7d0` (run `50709675589`); security audit passed on the exact current SHA (run `50709727794`). SQLite tests `50709723847` are pending and MySQL `50709725879` is in progress. Settings browser run `50709675581` is running on the immediate parent SHA and includes the recovery-label correction. Do not mark pending/in-progress checks green; refresh the exact-head runs after completion.
- A prior Settings Playwright run `50708890822` had 10/11 passing subtests; the only failure was the recovery-code toggle label. The correction above addresses that exact assertion; current Playwright rerun is still pending.
- No local WAMP, PHP, Node/Vite or user-device acceptance was run. Local browser/keyboard/RTL validation remains a release gate.
- Next actions: verify Playwright, SQLite and MySQL outcomes; fix any log-backed failures; then continue remaining product-page/server-message translations and broader 38-point UX gaps. Preserve the existing industry checkpoint and all unrelated branch/PR states.


## UX continuation checkpoint — announcements inbox localization — 2026-12-20

- Code commit: `2ded1c08ea75529beca490a6c39e0e249fdbc156`; formatting commit/current code HEAD: `6fb0c47ca87df26d45e14e25091ca502d016ca16`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge or PR was made.
- Completed the full user announcement inbox page in fa/en/zh/fr/ru: page title, heading, descriptions, unread/total counts, setup fallback text, unread/read states, mark actions, empty state, pagination names, locale-aware dates/numbers, and RTL/LTR document direction. Announcement title/body remain user-authored content and are rendered as text.
- Localized the mark-all-read server flash message through `lang/{fa,en,zh,fr,ru}/announcements.php`; added translated Laravel paginator labels in `lang/{fa,en,zh,fr,ru}/pagination.php`. Locale is set from the authenticated user's preference by `SetUserLocale`.
- Existing per-user read filtering, individual read route, mark-all-read route, preserve-scroll behavior and missing-table setup fallback remain unchanged.
- Added and registered `tests/Frontend/Announcements/announcements-page-localization.test.mjs`: five-locale dictionary coverage, RTL/LTR wiring, no hard-coded Persian page copy, user-scoped read routes, setup fallback, localized success flash and translated paginator files.
- Post-format verification: page has no hard-coded Persian text; locale wiring and all five server language files are present. Formatter workflow run `50710664493` completed successfully on the code commit; duplicate format workflow `50710664443` was still running at the last snapshot. On current HEAD `6fb0c47...`, security audit `50710716549` is in progress, MySQL `50710714282` is in progress, and SQLite/full tests `50710711943` are pending. Do not mark checks green until completed.
- No local WAMP/PHP/browser accessibility or multi-locale visual acceptance was run. Full product-wide localization and 38-point UX acceptance remain open.
- Next actions: verify exact-HEAD SQLite and MySQL tests, inspect any failures from their logs, complete security audit, then continue remaining product-page/server-message translations and notification center categories/search/archive/preferences.


## Industry Pack continuation checkpoint — 2026-12-21 (UTC)

- Repository: `moeinmehrabanstarboy/lenya-ci-public`. Active implementation branch remains `development`. Current HEAD at checkpoint preparation: `632496c330179bb1033fe14c980ce47a87b43590`. Its predecessor `b469f1915b02ed80646b5d1fa0f8013c1c8f0d8b` contains the Oxfmt-only correction to `tests/Frontend/PersonalFinance/contract.test.mjs`; the current follow-up commit has no file changes. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not modified. The source branch `feature/lenya-industry-pack-platform` remains at `68b5966d392f3fa2d884e38c26e197e67bfe078a`.
- Industry V1 was already integrated by content reconciliation into `development` at `0c078014bd8218f00800353e0db1ee912d19dbf8`; this integration commit is an ancestor of current `development`. The current branch is 87+ commits beyond that integration checkpoint. Do not merge the feature PR again: PR #174 remains open/Draft/unmerged and is not mergeable. Its divergent commit ancestry (feature 806 ahead / 2,065 behind at the latest full source-vs-development comparison) is not evidence that the implementation is missing.
- Revalidated matching blobs between source and `development`: `WorkspaceIndustryWorkflowService.php`, `IndustryWorkflowCatalog.php`, `WorkspaceProfileCatalog.php`, and `routes/industry-workflows.php`. The development UI and feature-test files have since evolved beyond the feature branch. The current development UI contains search, record-type/status filters and bounded pagination; the feature suite includes `test_specialist_workflow_read_model_filters_and_paginates_without_searching_private_details`.
- Delivered V1 inventory remains: 72 selectable Workspace profiles; 65 profile-to-workflow bindings across 23 server-owned domains; Industry Pack lifecycle/registry; Workspace branding/private logo handling; fixed assets V1; procurement V1; rental goods V1; and shared tenant/Workspace/branch-scoped specialist workflows with schema allowlists, revisions, idempotency, append-only events and permission gates. This is implemented V1, not full vendor parity.
- Current authored focused test inventory in `development`: Industry Workflow feature 34 methods; Procurement 17; Rental 8; Fixed Asset 6. These are counts of authored methods, not passing test results.
- CI blocker repaired: the invalid Inertia import regex in `tests/Frontend/PersonalFinance/contract.test.mjs` was corrected in commit `0ca7e2a81e26c19b1ace697e939b06cdacda20bd`; repository Oxfmt succeeded in run `50711937537` and wrote `b469f1915b02ed80646b5d1fa0f8013c1c8f0d8b`. Commit `632496c330179bb1033fe14c980ce47a87b43590` is a zero-file-change follow-up. Security audit run `50711988165` passed on the same code tree.
- Latest validation snapshot: tests run `50711983072` was pending; MySQL 8.4 run `50711985693` was in progress (container initialization). Previous runs were cancelled while the formatter advanced the branch and must not be reported as passes. Re-check the active exact-tree runs before acceptance. No local PHP/PHPUnit, MySQL, WAMP/browser, RTL, responsive, keyboard or accessibility acceptance was executed in this runtime.
- Remaining release gates: exact-tree SQLite/PHPUnit and MySQL 8.4 full suite plus migration rollback/reapply; verify format/security on the stabilized tree; owner WAMP RTL/responsive/keyboard/accessibility review; full manufacturer manual and edition/optional-kit traceability; and approved accounting/inventory/provider integration contracts. Do not claim depreciation, clinical records, insurance underwriting/premium rating, live currency execution, provider integrations or MDF machine-control.
- Next: refresh the current branch HEAD and Actions runs; resolve only failures supported by logs; finish the release-gate verification; maintain this checkpoint. Keep PR #174 Draft until its superseded status is resolved deliberately. Never modify `main` or perform a second integration of the Industry Pack branch.


## UX continuation checkpoint — Personal Finance shared shell and overview localization — 2026-12-20

- Code changes on `development`: `dac40b06dad59e15dfc9b9e5bcde6997da0a2f3e` exact locale-aware BigInt currency formatter and regression tests; `5c200bb3107b291d2f7c145ada0ad28818bbfeef` five-locale shared Finance shell; `11b04da09839a7aa76d98d9174bfb59205b3bbfc` five-locale Personal Finance overview dashboard; `632496c330179bb1033fe14c980ce47a87b43590` corrected contract-test regex after formatter diagnosis. Formatter commit: `b469f1915b02ed80646b5d1fa0f8013c1c8f0d8b`.
- Completed shared shell localization: eight navigation labels, document title suffix, brand subtitle, accessible nav label, live/demo status/copy, demo notice, footer, empty table state, progress label, sample chart legend/aria/time labels and disabled-action title. Locale-selected RTL/LTR direction and language are set at the FinanceShell root. Exported legacy Persian nav labels remain as fallback for external consumers; new locale keys are used in the shell.
- Completed Personal Finance overview localization: title/subtitle, income/expense/net metrics, period labels, workspace scopes, account types/status, shared accounts, budgets, transaction types/categories, empty/setup states and explanatory copy across fa/en/zh/fr/ru. Date and date-time display use locale calendar utilities. All fixed Persian strings were removed from the overview page; server-provided names/descriptions remain data as supplied.
- Added exact financial formatting API `formatDecimalAmountInLocale` and `formatCurrencyAmountInLocale` using the existing BigInt decimal scale; the old default Persian formatter remains intact for pages not yet localized. Added large-number and five-locale amount tests in `tests/Frontend/Financial/localized-finance-amount.test.mjs`, registered in frontend contract runner. Added/expanded Personal Finance localization contracts.
- Formatter run `50711937537` completed successfully on code tree `0ca7e2a...`; security audit `50711988165` completed successfully on `b469f191...`. SQLite/full tests `50711983072` are in progress and running full PHPUnit; MySQL 8.4 `50711985693` is in progress. Previous run `50711843442` failed only because a regex literal in a test was over-escaped; corrected and formatter subsequently passed. Current documentation commit is `fa28ac448085ae102aaef8a9d5eca8b16ea83b33` before this update; main remains `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- No local WAMP/PHP/browser visual acceptance ran. `finance-kit.tsx` still contains Persian sample fixture data and the `TypeBadge`'s demo type labels; several Personal Finance subpages still need full locale wiring. No WAMP, mobile, screen-reader or keyboard acceptance claimed.
- Next: check exact-tree SQLite/MySQL logs and rerun after format if required; localize remaining Personal Finance sample/demo subpages (accounts, transactions, budgets, goals, recurring, calendar, reports), then continue other uncovered product pages and final 38-point acceptance. Keep `main` untouched and do not merge any branch or PR.


## UX continuation checkpoint — cross-database idempotency and frontend contract recovery — 2026-12-21

- Active branch: `development`. Current application HEAD: `ba11da44def42a6fcc65bf31167dea1705978266`. Baseline before this continuation: `e7f75225f8c7b8972291624b641bc3fe339b010f`. The current branch was re-read before updating this checkpoint.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; it was not changed. The prior UX branch `feature/lenya-comprehensive-ux-experience` remains separate/read-only at `ed56c82064201c54685eb77673d851bdc564baf7`. No PR or merge was created.
- Production correction commit: `1aae49d7d30a33ce9103f6a3450c7cc7e7aa9d0c`. `WorkspaceIndustryWorkflowService` and `WorkspaceRentalService` now canonicalize nested associative payload keys before idempotency hashing while preserving list order; Rental replay no longer compares JSON object keys in storage-dependent order. This targets MySQL/SQLite replay divergence found in the prior MySQL run.
- Personal Finance improvements in that production slice: Goals and Reports progress indicators use locale dictionary keys; added `personalFinance.goals.progress` and `personalFinance.reports.expenseShare` to fa/en/zh/fr/ru. This is only the start of page-wide localization; Goals and Reports still contain Persian-only page copy and date/number formatting.
- Frontend contract updates: `39294d44a4d8a89e3cd2730221bff172f838dc57`, `3faad1d90496d2d4962a87ef737c26ba57670d1d`, and `f55ed3dd8ae8ac73cb3cc70812c862367d477e5e`; Oxfmt follow-up commits: `664ea40904a481981ea404010ff00837033a2f0b`, `3d243a649c80fad4b7e7fb423173b5b0ef124f7a`, `4f2da4fd688491158d8da7e904d37785addc4f39`, with final Oxfmt commit `ba11da44def42a6fcc65bf31167dea1705978266`.
- Updated frontend tests across AI avatar/settings, AI form validation, announcement inbox/notification center, Core Workspace, dashboard localization, Design System/navigation, rental form errors, finance amount/date/progress/accessibility, plan catalog, SPA shortcuts, activity calendar, branch localization, and Personal Finance shell live/demo disclosure. Assertions were changed to validate actual localized keys and multiline source structure rather than fixed Persian copy or brittle formatting. The Finance amount contract now imports the TypeScript source used by the app.
- Exact-HEAD validation at `ba11da44def42a6fcc65bf31167dea1705978266`: security audit run `50715446479` succeeded. SQLite/full tests run `50715441395` is in progress at the full SQLite PHPUnit suite. MySQL 8.4 run `50715443854` is in progress at the full Laravel MySQL suite; migrations reached completion before this step. Do not mark either full test suite green until the run concludes and its final logs are checked. Earlier tests on superseded commits were cancelled during formatter commits and are not acceptance evidence.
- Initial baseline run on `e7f7522...` had 34 frontend contract failures out of 567; the affected contracts have been revised, but exact-HEAD frontend contract/build results are still pending. Its SQLite PHPUnit and SQLite migration rollback/reapply steps passed. The earlier MySQL run exposed the idempotency ordering issue described above.
- Changed production files: `app/Services/IndustryWorkflows/WorkspaceIndustryWorkflowService.php`, `app/Services/Rental/WorkspaceRentalService.php`, `resources/js/pages/verticals/personal-finance/goals/index.tsx`, `resources/js/pages/verticals/personal-finance/reports/index.tsx`, `resources/js/lib/locale.ts`. Updated contract files include `tests/Frontend/AI/avatar-selection-contract.test.mjs`, `tests/Frontend/Announcements/announcements-page-localization.test.mjs`, `tests/Frontend/Announcements/notification-center-localization.test.mjs`, `tests/Frontend/Assistant2/extension-contract.test.mjs`, `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`, `tests/Frontend/Dashboard/dashboard-localization.test.mjs`, `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`, `tests/Frontend/DesignSystem/ltr-navigation.test.mjs`, `tests/Frontend/DesignSystem/workspace-navigation-localization.test.mjs`, `tests/Frontend/Financial/financial-module-contract.test.mjs`, `tests/Frontend/Financial/localized-finance-amount.test.mjs`, `tests/Frontend/PersianCalendar/component-contract.test.mjs`, `tests/Frontend/PersonalFinance/contract.test.mjs`, `tests/Frontend/PersonalFinance/localization-contract.test.mjs`, `tests/Frontend/Plans/plan-catalog-contract.test.mjs`, `tests/Frontend/SPA/navigation-contract.test.mjs`, `tests/Frontend/Settings/settings-localization.test.mjs`, `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`, `tests/Frontend/Workspaces/branch-components-localization.test.mjs`, and `tests/Frontend/WorkstreamThree/ux-contract.test.mjs`.
- Known UX/i18n remainder confirmed by source inspection: Goals and Reports have only initial translation coverage; the Personal Finance Calendar, Transactions and Recurring pages remain Persian-only. Monthly personal-finance reporting is currently grouped by the Solar Hijri calendar in `BuildPersonalFinanceReport`; for non-Farsi locales the backend month boundaries and period key must become Gregorian too, not just translate month names. No WAMP/browser visual acceptance was run.
- Next: finish and inspect the SQLite/MySQL runs on the exact code SHA, fix only evidence-backed failures, then implement full locale-aware Goals/Reports and Gregorian monthly grouping for LTR, followed by Calendar, Transactions and Recurring. Continue the 38-point UX roadmap and record test/browser evidence per subsystem. Keep `main` and the old feature branch untouched; do not merge.


## UX continuation checkpoint — frontend contract corrections and exact-head CI — 2026-12-21

- Active development branch HEAD before this documentation commit: a498e6349548900a2ee2842739fee25ce2ec7214. Application behavior is unchanged by this checkpoint update; CI currently validates that code/test tree.
- The frontend contract baseline on ba11da44def42a6fcc65bf31167dea1705978266 ran 569 tests: 551 passed and 18 failed. Investigation showed these were stale source contracts (hard-coded Persian copy, import assumptions, multiline calls/trailing commas and translated labels), not 18 distinct runtime defects.
- Updated the affected contracts on development in 5d25e301a54579e567dbe08faf8624cfd077ce64 and 4c457fbc12919d3a033c859be953009b5c3f7f97; Oxfmt produced the final formatted commit a498e6349548900a2ee2842739fee25ce2ec7214. The updated contract suite now checks actual locale keys, translated navigation and branch labels, localized dashboard breadcrumbs, current finance progress labels, date/amount formatting, and the real control routes.
- Oxfmt run 50716815363 completed successfully; its formatter job 156499747979 succeeded. The intermediate test run on 4c457fbc12919d3a033c859be953009b5c3f7 was cancelled when Oxfmt created a498e634...; it is not acceptance evidence.
- Exact current code/test SHA a498e6349548900a2ee2842739fee25ce2ec7214:
  - Security audit run 50716866990: success.
  - SQLite test run 50716862636: in progress at Run full SQLite PHPUnit suite. Preparation, dependencies, Laravel environment, route inventory export/upload and AI load-test tooling validation all succeeded. No failure step has been reported yet; subsequent receipt/workflow/migration tests, static checks, frontend contracts and frontend build have not run yet.
  - MySQL 8.4 run 50716864928: in progress at Run complete Laravel suite against MySQL 8.4. Container setup, PHP installation and MySQL migrations succeeded. Rollback/reapply and remaining steps have not run yet. No failure step has been reported yet.
  - Earlier full MySQL run 50715443854 on ba11da44... succeeded; earlier full SQLite PHP/migration suite on the same SHA succeeded, but frontend contracts failed as stated above.
- Source branch feature/lenya-comprehensive-ux-experience remains unchanged/read-only at ed56c82064201c54685eb77673d851bdc564baf7. Protected main remains 0339f608ea3055254128e7008210a1311838a14d; no PR or merge has been created.
- Next: finish and inspect the SQLite and MySQL workflows on the exact code/test SHA a498e634...; fix evidence-backed frontend failures and rerun formatter/CI as needed. Then complete full Personal Finance Goals/Reports localization and locale-aware Gregorian month grouping for en/zh/fr/ru, followed by Calendar, Transactions and Recurring localization. Continue the 38-point UX roadmap and record browser/WAMP evidence; no merge without explicit owner approval.


## UX continuation checkpoint — final seven frontend contract assertions — 2026-12-21

- Active branch: development. Current HEAD before this checkpoint-only commit: 2640c20378c19b86129dcc97121aa71d8118c23e. Protected main remains 0339f608ea3055254128e7008210a1311838a14 and has not been changed.
- Production changes are unchanged from 1aae49d7d30a33ce9103f6a3450c7cc7e7aa9d0c; commits 7bf5c46767ef1ebe28ec93cccb69e9e5cc2cb5b0 and 2640c20378c19b86129dcc97121aa71d8118c23e update frontend contract tests only (the latter is repository Oxfmt output).
- Exact backend/quality verification on a498e6349548900a2ee2842739fee25ce2ec7214:
  - Full SQLite PHPUnit, purchase receipt integrity, workflow regression and migration rollback/reapply: success.
  - SQLite frontend dependencies and Wayfinder generation: success.
  - Static quality and public OpenAPI lint: success.
  - MySQL 8.4 full Laravel suite and migration rollback/reapply: success (run 50716864928).
  - Security audit: success (run 50716866990).
  - Frontend contract test: 562/569 pass, 7 fail; build and loyalty regression were skipped because the frontend contract step failed.
- The seven remaining failed assertions were diagnosed against the actual current components and are formatting/whitespace-sensitive only; the rendered/source behavior already exists. They are:
  1. Announcement page direction/lang attributes are on separate JSX lines.
  2. Notification center wrapper attributes span multiple JSX lines.
  3. Command center keyboard shortcut label uses a multiline translate call.
  4. Goals progress label and its interpolation object are multiline.
  5. Goals Inertia import has no trailing comma after usePage.
  6. Avatar description dictionary key is split across lines inside the index access.
  7. Activity calendar aria-pressed expression is split across lines.
- The above test-only corrections are committed in 7bf5c46767ef1ebe28ec93cccb69e9e5cc2cb5b0; repository formatter produced 2640c20378c19b86129dcc97121aa71d8118c23e.
- CI state when this checkpoint was written:
  - Run 50718027176 (tests on 7bf5c467...) remained in progress at the full SQLite PHPUnit suite; no failure step had been reported.
  - Run 50718120127 (tests on formatted HEAD 2640c203...) was pending.
  - Run 50718123026 (MySQL on formatted HEAD) was in progress at MySQL migration setup.
  - Run 50718125903 (security audit on formatted HEAD) succeeded.
- Next: let the active exact-HEAD validation finish; verify the seven updated assertions, ensure frontend contracts reach 569/569, then verify Vite build and the remaining loyalty regression. Fix any genuine failures and rerun formatter plus CI. Continue full Personal Finance localization (Goals/Reports, Gregorian periods for en/zh/fr/ru, Calendar, Transactions, Recurring) only after the current CI baseline is stable. No merge or PR without explicit permission.


## Comprehensive UX mission — truthful progress snapshot — 2026-12-21

- Active branch: development. Current application/test HEAD before this documentation-only checkpoint: 7db86ae90b97f09c618f9c090da7607ff251368b. Protected main remains 0339f608ea3055254128e7008210a1311838a14d and has not been modified.
- Recent implementation history confirms the initial UX foundation was ported to development in 2ef159af45b89111cdaa9c323af8a63117c38d5a after a 54-path content reconciliation; source branch feature/lenya-comprehensive-ux-experience remains separate/read-only.
- Implemented foundations / meaningful partial coverage (not full product-wide acceptance):
  - Workspace/sidebar Smart Navigation redesign, route-aware active state, grouped/collapsible navigation, accessibility improvements and translated admin/navigation labels.
  - SPA route loading/progress and site-wide skeleton/shimmer/page-motion refinements; this does not yet satisfy every requested micro-interaction or offline/performance requirement.
  - Persistent per-user theme palette (light/dark and palette preferences), locale, onboarding progress and contextual-help dismissal preferences.
  - Contextual help panels in application shells and resumable dashboard onboarding checklist.
  - Five-locale foundation (fa/en/zh/fr/ru), account language preference, server locale middleware, document lang/dir, RTL/LTR shell and locale-aware date/time utilities. This is not complete localization of every product page or server-generated message.
  - AI form draft client required-field validation, field-level errors, focus movement, ARIA and retained input state; the shared Smart Forms engine, all-page server/client parity, draft recovery and multi-step workflows remain incomplete.
  - Platform announcements/inbox and notification bell/read state; inbox localization is implemented, but a complete unified notification center with full search/archive/preferences/live retry coverage is not done.
  - Personal Finance shared shell and overview localization in five languages, exact BigInt-based localized amount formatting, initial Goals/Reports progress keys, and initial user activity calendar accessibility/localization work. Goals/Reports still contain Persian-only page copy and Persian number/date formatting; backend monthly reporting still uses Solar Hijri periods for every locale. Calendar, Transactions and Recurring remain largely Persian-only.
  - Feature-specific accessibility work includes semantic labels, keyboard focus/invalid-field handling, ARIA states, reduced-motion and navigation focus order in affected components. A complete WCAG 2.2 AA audit across all pages/devices has not been performed.
- Not yet implemented end-to-end / major remaining areas:
  - Shared drag/drop infrastructure, Dashboard Layout Builder, per-user widget resizing/order/profiles and Undo.
  - General Bulk Actions across tables/files/projects/admin, robust per-item result reporting and reversible bulk operations.
  - Product-wide Undo/Redo history and recoverable deletion.
  - Complete Unified Search across permitted entities, pinned/recent items, Feature Discovery Hub and per-account admin feature-adoption checklist/reporting.
  - Full product-wide Smart Forms engine, autosave/draft recovery, conditional and multi-step forms, server-side localized validation parity; advanced table resizing/reordering/import-preview/virtualization.
  - Complete Agentic UX execution timeline/step approval and cross-screen AI-native actions; existing AI form preview alone does not satisfy this.
  - Complete collaboration/presence/task assignment/review, Privacy Dashboard/session export/deletion controls, and privacy-governed product analytics/session replay/heatmaps/funnels/admin adoption panel.
  - Five-locale localization of every page, message, form, notification, report and export; locale-aware Gregorian monthly reporting for en/zh/fr/ru; full localized Calendar, Transactions and Recurring pages.
  - Full responsive/mobile acceptance, offline-aware UX, background sync/cache recovery, virtual scrolling and measured performance budgets.
  - Learning Center/Product Tour/Feature Spotlight, smart clipboard and frequency-ranked command favorites.
  - Full WCAG 2.2 AA audit, screen-reader/keyboard/zoom/contrast tests, all themes/RTL/LTR/device combinations and real browser/WAMP acceptance.
- Estimated overall mission completion: approximately 15–20% by implementation breadth, not a test pass percentage. The estimate is deliberately conservative because the 38 mission sections are broad, many current foundations cover only selected screens, and the large remaining systems above are not built or accepted. Do not present this estimate as exact.
- Current exact HEAD CI:
  - Formatter run 50719645498 on parent 41b01d539caec050ccccc11b41858de0900578eb: success; it produced formatter commit 7db86ae90b97f09c618f9c090da7607ff251368b.
  - Security audit run 50719699035 on exact HEAD 7db86ae90b97f09c618f9c090da7607ff251368b: success.
  - Tests run 50719694213 on exact HEAD 7db86ae90b97f09c618f9c090da7607ff251368b: pending at snapshot time.
  - MySQL 8.4 run 50719696538 on exact HEAD 7db86ae90b97f09c618f9c090da7607ff251368b: in progress at snapshot time.
  - Previous frontend run on 2640c203... executed 569 contracts: 566 passed, 3 failed. The three remaining assertions were proven to be whitespace/format-sensitive: notification-center wrapper closing angle on a new line, multiline RTL arrow condition, and multiline activity-day click handler. These test patterns were updated in 41b01d539caec050ccccc11b41858de0900578eb; Oxfmt generated 7db86ae... . The exact-head rerun on 7db86ae is required before claiming 569/569.
  - The earlier MySQL run on 2640c203... reached the full Laravel suite and migration rollback/reapply; its full-suite step was externally cancelled during long execution, so it is not acceptance evidence. An earlier exact candidate a498e634... had MySQL suite and rollback/reapply success, but final acceptance must use the stabilized exact HEAD.
- Next: collect the pending SQLite tests and MySQL/security exact-head outcome; verify frontend contracts reach 569/569, Vite build and loyalty regression; fix only log-backed issues. Then implement locale-aware Gregorian monthly grouping on backend/frontend, complete Goals/Reports localization, then Calendar, Transactions and Recurring. Resume the remaining 38-point roadmap in order and update this checkpoint after each verified subsystem. No PR/merge is authorized; keep main untouched.


## UX branch integration attempt — 2026-12-20

- Requested source: `feature/lenya-comprehensive-ux-experience`; target: `development` only.
- GitHub compare at integration review: feature has 25 unique commits and is 303 commits behind development; merge base `3fb61c6efa47cc7ff718a757d24ddfe5050c822c`. Development compare base/head snapshot: `6f54da975e567a2f85bf73f770429dd8cfaa9d6b` / `ed56c82064201c54685eb77673d851bdc564baf7`.
- Opened PR #175 for controlled integration review: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/175. GitHub reports `mergeable=false`; 55 changed files, 4,265 additions, 101 deletions. No merge, rebase, force-push, or branch-ref update was performed.
- Existing development history/checkpoints already record substantial UX foundation work ported from this feature family. The 25 unique commits must be reconciled against current development to avoid duplicate or stale implementations.
- Next: inspect PR #175 changed-file patches against current development; selectively port only missing, compatible behavior onto a fresh integration branch based on current development, update tests and rerun exact-head CI. Merge only after conflict-free validation. Protected `main` remains untouched.


## UX branch reconciliation — final integration candidate — 2026-12-20

- Source branch: `feature/lenya-comprehensive-ux-experience`, HEAD `ed56c82064201c54685eb77673d851bdc564baf7`. Target baseline: `development`, HEAD `07fa7698d01cd5f3d218b9ea4e1a84c3e4b79183` when this audit branch was created. Source branch is 25 commits ahead and 304 commits behind; merge base `3fb61c6efa47cc7ff718a757d24ddfe5050c822c`.
- Reviewed all 55 paths in PR #175. The preference service, locale middleware, controllers, request validators, migration, preference feature tests, palette CSS, app bootstrap pieces, appearance palette/language selector, workspace directory and several shell pieces already exist on development; identical blobs were confirmed for the core preference service/middleware/migration/controllers/requests/tests and shared CSS/UI files.
- Other changed application paths on development are later/evolved versions rather than missing source implementations: locale dictionary is substantially more complete; contextual help, onboarding, dashboard, header, workspace navigation, Inertia sharing, routes and frontend contracts have newer development implementations. The source branch's differences in WorkspaceSwitcher/breadcrumb/settings appearance are formatting or older untranslated variants; development has localized/current variants. Persian date input changes are present in the current development implementation.
- `.github/workflows/assistant-2-ux-formatter-validation.yml` is a source-branch-only formatter diagnostic workflow and is intentionally not copied. The source branch checkpoint is historical; the comprehensive roadmap already exists on development and matches the source roadmap.
- Source branch CI evidence: full SQLite PHPUnit and migration rollback/reapply passed; MySQL 8.4 job passed; security audit passed. Its static-quality job failed only the Oxfmt changed-file check for seven listed front-end files (Pint and VP static checks passed); OpenAPI/frontend contract/build steps were skipped. These results are not represented as full acceptance of current development.
- Integration decision: do not replay 25 old commits over 304 newer development commits, do not overwrite any evolved files, and do not force-update either source or target. The effective application content is already present in development. This branch carries only this audit/handoff record so the final exact-current-development CI gate can run without reintroducing stale source files.
- PR #175 remains an unmerged historical comparison until this audit PR is accepted. `main` was observed unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no operation targets main.
- Next: run PR checks against the current development tree, resolve any exact-head failures, then merge this integration audit PR into development. Do not claim original feature ancestry was merged unless GitHub confirms it.



## UX branch reconciliation — merged outcome — 2026-12-20

- Reconciliation PR #176 was merged into `development`: merge commit `9614c4e6425a01a5a5e9241e2e21906c73ad7f57`. Its only tree change is the audited reconciliation record; no stale application files were copied over newer development code.
- Historical source PR #175 was closed as superseded, not merged. The 25-commit source branch remains preserved for traceability. The reason is documented: all application capabilities in its 55 changed paths are already represented in development as identical or evolved implementations; replaying it would risk regression.
- Verified `main` remains at `0339f608ea3055254128e7008210a1311838a14d`; comparison reports zero commits behind development from main (main remains an ancestor), and no operation targeted main.
- CI on reconciliation PR #176, run `50723137439`: security job succeeded; MySQL, quality/SQLite/frontend and payment jobs were still in progress at the last poll. Do not mark the entire run green until its final conclusion is checked. On the original feature head, a separate run had full SQLite PHPUnit and migration rollback/reapply successful, MySQL 8.4 successful, security audit successful; static quality stopped only at Oxfmt formatting in seven files, so frontend contracts/build were skipped. These earlier results are not a substitute for the current PR run.
- No local WAMP/browser acceptance was performed. Remaining action: inspect final run `50723137439` conclusion and address any exact-head failure on `development`; keep `main` unchanged.



## CI follow-up — corrected test-source syntax — 2026-12-20

- On the then-current development tree, PR #176 validation run `50723137439` passed security and the following quality-job steps: SQLite receipt integrity, SQLite migration rollback/reapply, and Assistant 2 Actions/Forms SQLite tests (290 tests / 3,754 assertions). The static-quality step then failed with three parser errors in two existing frontend contract tests; frontend contract execution and Vite build were skipped.
- Corrected the actual test-source defects on `development`:
  - `tests/Frontend/Financial/money-input.test.mjs`: fixed over-escaped regular-expression literals in the locale-aware MoneyInput contract.
  - `tests/Frontend/PersonalFinance/localization-contract.test.mjs`: replaced invalid escaped template-literal delimiters/interpolations with ordinary string concatenation.
- Commits: `f62070965ee2ec2ba8b4983e12a4d3c48059e8d8` and `7077c4ea2436b851922629edf56523fd37186e8b`.
- At last poll, the same PR run's MySQL 8.4 migrations had succeeded, while its full Laravel MySQL suite and payment gateway tests were still in progress. Security had succeeded. The fixed source head has not yet produced a new CI run in the available Actions results; do not claim the lint fixes or the remaining suites have passed until rerun evidence is available.
- Next: run/collect exact-development static quality, full frontend contracts and build, MySQL 8.4 suite/rollback-reapply, and payment suite. No WAMP/browser acceptance has been run. `main` remains unchanged.



## UX branch merge — exact-head follow-up after defensive CI fixes — 2026-12-20

- Integration outcome remains: PR #176 merged into `development` at `9614c4e6425a01a5a5e9241e2e21906c73ad7f57`; source PR #175 closed as superseded and source branch preserved. No stale UX application commits were replayed because the functional changes were already present in newer development code.
- Defensive CI corrections made directly on `development` after inspecting failed job logs:
  - `tests/Frontend/Financial/money-input.test.mjs`: corrected over-escaped regex assertion literals; commit `f62070965ee2ec2ba8b4983e12a4d3c48059e8d8`.
  - `tests/Frontend/PersonalFinance/localization-contract.test.mjs`: replaced invalid escaped template-string fragments with safe string concatenation; commit `7077c4ea2436b851922629edf56523fd37186e8b`.
  - `routes/web.php`: reordered Workspace controller imports to pass Pint `ordered_imports`; commit `b73a9220b923d0dee353f0b6e1103bf18a43b16a`.
- Exact development CI triggered for `b73a9220b923d0dee353f0b6e1103bf18a43b16a`:
  - Security/dependency audit run `50723506693`: success.
  - Main tests run `50723506643`: pending with no jobs returned at last poll; exact final SQLite/static/frontend-contract/build outcome is not yet available.
  - Operations MySQL run `50723506641`: in progress; setup complete and MySQL migrations step underway at last poll; full Laravel suite and rollback/reapply remain pending.
  - Growth validation run `50723506765`: dependency audit success; Growth backend feature tests success; PHP formatting on the Growth backend files success; frontend production build success; TypeScript step in progress; Growth MySQL migration/trigger/behavior validation in progress.
- Earlier PR #176 run `50723137439` was on the pre-fix snapshot. Its security job passed; its quality job failed on the two frontend test syntax issues now fixed; the payment job's 42 tests / 241 assertions passed but its separate Pint step flagged the import ordering now fixed; the MySQL full suite had not completed at the last poll. These earlier failures must not be reported as current-head failures, and these prior passes must not be represented as exact-current-head acceptance.
- No WAMP/local browser visual acceptance has run. Exact-current-head frontend contracts, TypeScript completion, full MySQL suite and rollback/reapply remain to be confirmed from current CI.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; comparison reports main is an ancestor of development with zero commits behind development. Keep main untouched.
- Next: collect terminal results of runs `50723506643`, `50723506641`, and `50723506765`; fix only evidence-backed failures on development; update this checkpoint with final exact-SHA results. Preserve original feature branch and do not claim that PR #175 itself was merged.



## Global locale-aware calendar policy — 2026-12-21

- Confirmed product rule: when the active interface language is Persian (fa), calendar presentation, date fields, date-time presentation, month labels and current-month summaries use the Solar Hijri calendar throughout the application. For English, Chinese, French and Russian, presentation uses the Gregorian calendar.
- API and database date values remain canonical Gregorian ISO (YYYY-MM-DD / ISO-8601 instants). The calendar system changes presentation and month-boundary interpretation, not stored values or integration payloads.
- Shared date controls already route date, datetime-local and time through PersianDateInput: fa gets the custom Solar Hijri picker, while non-Persian locales get native locale-aware Gregorian controls.
- Legacy date-display helpers in resources/js/lib/persian-calendar.js now read the active HTML lang attribute (with optional explicit locale override) and choose Persian calendar only for fa. This updates existing screens that still call formatPersianDate / formatPersianDateTime.
- BuildUserActivityCalendar now uses LocaleCalendar for currentMonthActivities, instead of assuming the Gregorian month start. A feature regression was added comparing the same activity events under Persian and English preferences.
- Files changed in implementation commit 6c84d0b0155084f800f7d87380836d0c44b03fd9:
  - resources/js/lib/persian-calendar.js
  - resources/js/lib/persian-calendar.d.ts
  - tests/Frontend/PersianCalendar/persian-calendar.test.mjs
  - app/Services/UserActivity/BuildUserActivityCalendar.php
  - tests/Feature/UserActivity/UserActivityCalendarTest.php
  - tests/Frontend/UserActivity/activity-calendar-contract.test.mjs
  - tests/Frontend/PersianCalendar/component-contract.test.mjs
- Follow-up: corrected the new frontend contract assertions to avoid over-escaped regular expressions. The code commit's CI runs were started: frontend format 50725358306, tests 50725358260, security 50725358259, operations MySQL 50725358314, and ColorTown Android 50725358288. These results must be checked on the exact final commit before declaring this work validated.
- Known remaining work: conduct a complete repository-wide sweep for direct Intl.DateTimeFormat('fa-IR'), toLocaleDateString('fa-IR'), and other hard-coded Persian-only date displays that bypass the shared date formatter. Replace only date/date-time display sites (not Persian number formatting or Tehran business-day calculations). Add focused coverage where these direct call sites remain. Also review monthly reports and dashboard summaries beyond User Activity for locale-aware month boundaries.
- No local WAMP/browser visual acceptance has been run. main remains unchanged at 0339f608ea3055254128e7008210a1311838a14d. Do not merge any branch or pull request without explicit permission.
- Exact next action: finish the hard-coded display sweep and monthly backend aggregation review, run exact-head frontend contracts/build, PHP formatting, SQLite/MySQL tests, security audit and then update this checkpoint with actual outcomes.


## UX mission continuation — five-locale reporting audit — 2026-12-20

- Active branch: `development`. This continuation follows the owner's clarification that this mission is being worked directly on `development`; no feature branch was changed or merged in this step.
- Development HEAD before this continuation: `1991ba90eaf5645b602fab29417e3b86941f4417`.
- Implementation commit: `48aad2b337e40e5eb0607217a13fdd7353b08961` — `test(personal-finance): cover locale-aware monthly reporting`.
- Main was re-read at `0339f608ea3055254128e7008210a1311838a14d`; no main operation was performed.
- Reviewed the current implementation rather than relying solely on historical checkpoint statements:
  - `LocaleCalendar` already selects Solar Hijri month bounds for `fa` and Gregorian month bounds for `en`, `zh`, `fr`, and `ru`.
  - Personal finance report filtering and current-month defaults use `LocaleCalendar` in `PersonalFinanceReportController`.
  - Monthly ledger aggregation in `BuildPersonalFinanceReport` uses locale-specific month bounds and exclusive timezone-aware periods.
  - Personal Finance dashboard period defaults use `LocaleCalendar`.
  - Report month labels use translated Solar Hijri month names for Persian and locale-aware Gregorian labels for the other four languages.
  - Goals use the shared `formatLocaleDate`; Calendar uses explicit locale-specific month/date handling; Transactions and Recurring use the shared legacy formatters which now read the active HTML language.
  - Existing unit/frontend coverage already exercises the five-locale calendar and date-display policy.
- Change in this continuation:
  - `tests/Feature/PersonalFinance/PersonalFinanceReportTest.php`: replaced the English-only monthly boundary test with a five-locale integration test. The same March 31 and April 1 ledger entries must aggregate into one Solar Hijri month (`1405-01`) for Persian, and two Gregorian months (`2026-03`, `2026-04`) for English, Chinese, French and Russian.
- Validation on exact implementation HEAD `48aad2b337e40e5eb0607217a13fdd7353b08961`:
  - Security/dependency audit run `50726480966`: SUCCESS.
  - Tests run `50726481005`: pending at checkpoint time; job list not yet returned.
  - Operations MySQL 8.4 run `50726480983`: in progress; container initialization underway, application migrations/full suite/rollback-reapply not yet reported.
  - Local tests, formatter and build were not run in this environment. A direct clone attempt failed because this execution environment could not resolve `github.com`; this is not a passing test result.
  - No visual WAMP/browser acceptance was performed.
- Global date audit status: the reviewed Personal Finance reporting/calendar surfaces are locale-aware; a complete repository-wide sweep of every page and report surface is still outstanding. Do not mark the global date audit complete yet.
- Mission status remains approximately 15–20% by implementation breadth as previously assessed; this is not a test percentage. Major systems still outstanding include shared drag/drop/layout builder, bulk actions, product-wide Undo/Redo, complete search/pinning/feature discovery and adoption analytics, smart forms across all pages, agentic workflows, notification center completion, collaboration, privacy controls, full localization, mobile/offline/performance acceptance, learning center, and complete WCAG 2.2 AA verification.
- Next action: collect terminal results for runs `50726481005` and `50726480983`; correct only failures evidenced by their logs. Then continue the repository-wide date-display audit and remaining mission work from the next incomplete subsystem. Preserve `main`; no PR or merge is authorized by this continuation.


## UX mission continuation — five-locale date-display sweep — 2026-12-20

- Active branch: `development`. Current reviewed HEAD before this checkpoint: `3278514e3ce0f9c08dcee7d450c7604d639a6b6c` (`style(frontend): apply repository Oxfmt`). The formatter commit is generated by the repository's frontend validation workflow and preserves the implementation commits below.
- Base at the start of this continuation: `1991ba90eaf5645b602fab29417e3b86941f4417`. The current `development` history is linear from that base; no merge/rebase was performed during this continuation.
- `main` was re-read at `0339f608ea3055254128e7008210a1311838a14d`; no operation was performed on `main`.
- Reviewed the existing locale calendar implementation rather than recreating it:
  - `LocaleCalendar` already defines Solar Hijri month boundaries for `fa` and Gregorian month boundaries for `en`, `zh`, `fr`, and `ru`.
  - Personal Finance reporting/controller/dashboard aggregation already routes through `LocaleCalendar`; date storage and API filters remain canonical ISO.
  - Shared frontend helpers `formatPersianDate` / `formatPersianDateTime` now choose the correct calendar from the active document language.
- Implemented and covered the remaining high-risk fixed-Persian date displays identified in this pass:
  - Personal Finance monthly report boundary integration test now compares all five supported locales: March 31 and April 1 aggregate into one Solar Hijri month for fa and two Gregorian months for en/zh/fr/ru.
  - Admin mission account ledger, public mission portal, payroll correction history, payroll slip date-times, restaurant reservations, gaming reservations and shared operational-report audit timestamps now use the shared active-locale date/time formatter.
  - Operational-report audit timestamps preserve the browser's resolved time zone; reservation and payroll flows preserve their existing workspace time zones; ISO date form values were not changed.
  - The operational report, reservation, payroll and mission date-display contracts have been extended to prevent direct fixed-`fa-IR` date formatting from returning.
- Source files changed in this pass:
  - `resources/js/pages/admin/missions/user.tsx`
  - `resources/js/pages/missions/index.tsx`
  - `resources/js/pages/workspaces/payroll/corrections/index.tsx`
  - `resources/js/pages/workspaces/payroll/slips/show.tsx`
  - `resources/js/pages/verticals/restaurant/reservations/index.tsx`
  - `resources/js/pages/verticals/gaming/reservations/index.tsx`
  - `resources/js/components/verticals/reports/operational-reports-page.tsx`
- Test files changed:
  - `tests/Feature/PersonalFinance/PersonalFinanceReportTest.php`
  - `tests/Frontend/PlatformMissions/contract.test.mjs`
  - `tests/Frontend/Financial/financial-module-contract.test.mjs`
  - `tests/Frontend/PersianCalendar/component-contract.test.mjs`
- Exact validation as of this checkpoint:
  - Frontend formatter/validation run `50727175527` on parent implementation commit `c730882f23e86aa119bf89b73c14e7b88a7cb65b`: SUCCESS; workflow applied the formatter-only commit `3278514e3ce0f9c08dcee7d450c7604d639a6b6c`.
  - Security/dependency audit run `50727299015` on exact current HEAD `3278514e3ce0f9c08dcee7d450c7604d639a6b6c`: SUCCESS.
  - MySQL 8.4 run `50727296261`: migrations SUCCESS; full Laravel test suite still IN_PROGRESS; rollback/reapply step not yet reached.
  - SQLite/quality run `50727293454`: quality job IN_PROGRESS; migration rollback/reapply, frontend contracts, static checks and frontend build not yet reported.
  - Earlier runs on pre-formatter code commits were cancelled when the formatter workflow created a successor commit; they are not counted as passing test results.
  - Local PHPUnit/npm/build were not run because this execution environment could not resolve `github.com` during clone. This is a blocker for local execution, not a test pass. No local WAMP/browser visual acceptance was performed.
- Date-audit coverage is materially improved, but do not claim a complete scan of every application page. The pages/reports above and high-risk date-related surfaces were checked; the public mission page and several older admin screens still have incomplete broader five-language copy, even though their date display now follows the active locale. Persian number formatting and ISO business-date input generation were intentionally left unchanged.
- Mission progress remains approximately 15–20% by implementation breadth (as previously assessed), not test completion. Major unfinished systems remain: complete product-wide Smart Forms, drag/drop and Dashboard Layout Builder, bulk actions, product-wide Undo/Redo, per-account feature adoption/usage completeness, unified app search/pinning/discovery, Agentic UX, notification preferences/retry/archive/live activity, collaboration, Privacy Dashboard completeness, full five-language copy coverage, mobile/offline/performance acceptance, Learning Center completeness and WCAG 2.2 AA verification.
- Next action: collect terminal results for runs `50727296261` and `50727293454` on `3278514e3ce0f9c08dcee7d450c7604d639a6b6c`; fix only evidence-backed failures. Then continue the per-account feature adoption report in the existing consent-gated Platform Intelligence / Customer 360 infrastructure. Preserve `main`; no PR or merge is authorized by this continuation.


## UX mission continuation — per-account feature adoption — 2026-12-20

- Active branch: `development`.
- Development code head before this checkpoint: `5a83f9002c0a2ac75d2b7c3f41eeb41162b1a6e3`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- Owner instruction for this continuation: defer all test and experiment execution until the complete feature-development phase is finished. No local or CI tests were deliberately executed for this work. Test code was added, but not run.
- Future code commits in this continuation used `[skip ci]` to avoid starting additional automatic validation workflows before the final test stage.
- Two Actions runs (`50727296261` MySQL and `50727293454` SQLite/quality) had already been started against the older commit `3278514e3ce0f9c08dcee7d450c7604d639a6b6c` before the owner's instruction. They are not validation of the feature-adoption commits. The available GitHub connection did not expose a workflow-cancel action; no new validation run was requested or counted.
- Implemented per-account feature adoption in Customer 360:
  - New shared registry: `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`.
  - `PlatformIntelligenceMetrics::customerProfile` now aggregates each account's structured `feature.used` events by feature key, with count, first use and last use, and returns catalog rows, unregistered keys and account-specific summary totals.
  - The aggregation uses the existing consent-filtered telemetry query and exposes only a consent boolean. Accounts without analytics consent receive no per-feature or unknown-key details.
  - Customer 360 now shows usage counts, last-use timestamps, observed feature count, tracked catalog size and unregistered feature keys.
  - Missing events are labelled `not_observed`, not `unused`; the UI explains that unobserved data is not proof that a feature was never used because tracking coverage remains partial.
- The initial registry contains 12 server-instrumented actions:
  - `workspace.personal.provision`, `workspace.business.create`, `workspace.branch.create`.
  - `workspace.member.add`, `workspace.member.update`, `workspace.member.remove`.
  - `financial.account.create`, `financial.category.create`, `financial.budget.create`, `financial.transaction.record`.
  - `personal-finance.saving-goal.create`, `gaming.payment.receive`.
- Added new consent-gated events to successful domain actions in:
  - `app/Services/Workspaces/ManageWorkspaceMembers.php`.
  - `app/Services/Financial/CreateFinancialAccount.php`.
  - `app/Services/Financial/CreateFinancialCategory.php`.
  - `app/Services/Financial/CreateFinancialBudget.php`.
  - `app/Services/Financial/RecordFinancialTransaction.php`.
  - `app/Services/Financial/CreatePersonalSavingGoal.php`.
  - Business workspace, personal workspace provisioning and branch creation already had structured events and are now included in the catalog.
- UI files updated:
  - `resources/js/pages/admin/intelligence/customer.tsx`.
  - `resources/css/lenya-intelligence.css`.
- Tests authored but deliberately not executed:
  - `tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php`: per-account counts, account isolation, consent gating and unknown feature keys.
  - `tests/Frontend/PlatformIntelligence/telemetry-contract.test.mjs`: Customer 360 consent/usage wiring and registry contract.
- Current verification status: code was reviewed through source reads only. No PHP, frontend, browser, database, security, migration, formatting or build test was executed for these changes. Treat the feature as implemented but unvalidated until the final test phase.
- Remaining coverage limitation: the feature registry is intentionally partial and includes only actions with structured instrumentation. It does not yet represent every product feature, and it must not be used to claim that all unobserved catalog entries were never used.
- Next development action: continue implementing the next uncompleted UX subsystem from the mission (prioritize shared workspace layout persistence and keyboard-accessible dashboard layout building, then continue remaining systems). Do not execute tests or experiments until all development tasks are complete. Preserve `main`; no PR or merge is authorized.


## UX mission continuation — personal dashboard layout builder and profiles — 2026-12-20

- Active branch: `development`.
- Development code head before this checkpoint: `f89acf1c5e07d42b95d57e4f69b26119f527799f`.
- Main was re-read at `0339f608ea3055254128e7008210a1311838a14d`; no operation was performed on `main`.
- Owner instruction remains in force: defer every test and experiment until all development work is complete. No tests, builds, formatters, static analysis, migrations, browser checks, security audits or CI runs were deliberately executed for this feature slice.
- The Personal Dashboard now uses a shared `DashboardLayoutBuilder` for six real content blocks:
  - Personal profile card (mandatory).
  - Activity calendar.
  - Progressive onboarding checklist.
  - Most active workspaces.
  - Dashboard insights.
  - Quick access.
- Layout behavior implemented:
  - Native drag-and-drop reordering with visual drag/drop feedback.
  - Keyboard and touch alternatives using move-up and move-down buttons.
  - Hide/show for permitted widgets; the profile identity card cannot be hidden.
  - Responsive 12-column desktop layout and stacked mobile layout.
  - Reduced-motion styling.
  - Reset active profile, revert unsaved changes, save, and save-state feedback.
- Multi-profile layout preferences:
  - Each account can store up to five named layout profiles.
  - Users can switch active profile, create a profile by copying the active layout, rename custom profiles, and delete custom profiles.
  - The default profile must always remain available and cannot be renamed or deleted.
  - Profile IDs, widget IDs, profile count, widget ordering and hidden-widget subsets are validated on the server against allow-lists.
  - Layout data is persisted under the existing per-user `user_preferences.dashboard_layout` key; no new migration was necessary.
- Backend files:
  - `app/Services/UserPreferences/UserPreferenceService.php`
  - `app/Http/Controllers/Settings/UpdateDashboardLayoutPreferenceController.php`
  - `routes/settings.php`
- Frontend and design files:
  - `resources/js/components/dashboard/dashboard-layout-builder.tsx`
  - `resources/js/pages/dashboard.tsx`
  - `resources/css/dashboard-experience.css`
  - `resources/js/lib/locale.ts`
- The dashboard layout controls and profile management labels are defined for all five supported locales: Persian, English, Chinese, French and Russian.
- Tests authored but deliberately not executed:
  - `tests/Feature/Settings/UserPreferenceTest.php`: multi-profile persistence, per-account isolation, default profile protection, duplicate widgets, forbidden hidden widgets and guest rejection.
  - `tests/Frontend/Dashboard/personal-profile-contract.test.mjs`: dashboard builder wiring, keyboard alternatives, per-account persistence contract, profile controls, reduced motion and five-locale labels.
- Current verification status: reviewed source and branch contents only. This feature is implemented but unvalidated until the final testing phase. No test or build result is claimed.
- Remaining limitation: this builder currently manages the six personal dashboard overview blocks. Extending the same workspace-layout service to additional permitted dashboard surfaces and other configurable panels remains future development work.
- Next development action: continue the remaining mission systems, beginning with broader shared layout/drag-drop integration for permitted workspace panels and UAC/profile cards, then bulk actions, smart forms, unified search/pinning, Undo/Redo, notifications, Agentic UX, accessibility/localization completion, privacy and analytics coverage. Continue to defer tests and experiments until the final phase.
- Preserve `main`; no branch or PR merge is authorized.


## UX mission continuation — permission-aware pinned and recent navigation — 2026-12-20

- Active branch: `development`.
- Development code head before this checkpoint: `b4b662480dc5e2ff2f7a6c4732d6272656381ee0`.
- Main was re-read at `0339f608ea3055254128e7008210a1311838a14d`; no operation was performed on `main`.
- Owner instruction remains in force: complete feature development before running tests or experiments. No tests, builds, formatters, static analysis, migrations, browser checks, security audits or CI runs were executed for this work. Test coverage has been authored only.
- Navigation preferences are stored per account through the existing `user_preferences` table and are automatically shared in `uxPreferences` by `HandleInertiaRequests`.
- New per-account navigation preference shape:
  - `pinned`: up to 12 internal shortcut paths.
  - `recent`: up to 8 recently selected shortcut paths.
  - `usage`: usage counters for up to 40 shortcut paths.
- Server-side safety and isolation:
  - `UserPreferenceService::isAllowedNavigationHref` accepts only bounded internal path syntax; external URLs, query strings, fragments, percent-encoded paths and path traversal are rejected.
  - Pin and usage updates are serialized under a user-row lock so parallel tabs do not overwrite each other's changes.
  - Per-account data remains separate; no workspace content or sensitive form data is stored.
  - Both mutation endpoints require authentication and apply throttling.
  - Frontend pinned/recent items are resolved against the current role- and workspace-permission-aware `buildShortcutGroups` catalogue. A stored path that is no longer available is omitted from the UI.
- Backend files:
  - `app/Services/UserPreferences/UserPreferenceService.php`
  - `app/Http/Controllers/Settings/UpdateNavigationShortcutPinController.php`
  - `app/Http/Controllers/Settings/RecordNavigationShortcutUseController.php`
  - `routes/settings.php`
- Frontend and visual files:
  - `resources/js/lib/navigation-preferences.ts`
  - `resources/js/components/app-top-navigation.tsx`
  - `resources/js/components/app-workspace-navigation.tsx`
  - `resources/js/lib/locale.ts`
  - `resources/css/app-navigation.css`
  - `resources/css/app-workspace-sidebar.css`
- UX behavior:
  - Command Center now shows pinned, recent and frequently used shortcuts when search is empty.
  - Shortcut cards include accessible pin/unpin controls.
  - Sidebar shows pinned shortcuts only when they are part of the current available navigation catalogue.
  - Successful command-center and sidebar shortcut selections record a bounded usage event; branch-setup-required actions do not count as navigation until the user can proceed.
  - Frequent shortcuts rank by per-account usage count; recent shortcuts preserve recency order; pinned shortcuts retain user selection but are ranked by usage.
  - All new labels, pin feedback and section names are translated in all five locales.
- Test code authored but not executed:
  - `tests/Feature/Settings/NavigationPreferenceTest.php`: pin/unpin, per-account isolation, recent ordering, usage counts, path rejection, server cap and guest access.
  - `tests/Frontend/DesignSystem/workspace-navigation-localization.test.mjs`: permission-aware filtering, same-origin/CSRF client requests, usage and pinned/recent/frequent UI, bounded preferences and five-locale labels.
- Current verification status: source review only. No test or build result is claimed.
- Remaining limitation: shortcut use tracking covers the shared command center and workspace sidebar shortcut links. Other product entry points (deep links, cards, notifications and inline actions) are not yet included in the shortcut-usage index.
- Next development action: proceed with the next mission subsystem: shared bulk-selection/action infrastructure for tables and item lists, while retaining per-item authorization, per-item results, previews for sensitive operations and undo only for operations proven reversible. Continue to defer tests and experiments until the final phase.
- Preserve `main`; no branch or PR merge is authorized.


---

# Checkpoint — UX mission continuation and shared product infrastructure

- Date: 2026-12-21
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `development`
- Implementation commit before this checkpoint update: `5f3bb00a911cbf30b621027210b6f9742683a2a8`
- Main observed during this work: `0339f608ea3055254128e7008210a1311838a14d` (not modified).
- No merge, pull request integration, or release action was performed.

## Delivered in this continuation

### Shared bulk-selection and safe bulk actions
- Added `resources/js/hooks/use-bulk-selection.ts` with scope-aware selection, automatic stale-ID pruning, a 50-item safety cap, eligible-ID filtering, clear/toggle-all operations, and derived selection state.
- Added `resources/js/components/workspaces/core/BulkActionConfirmDialog.tsx` with an item preview, pending-state locking, warning support, RTL/LTR direction, and localized number formatting.
- Reused the infrastructure for workspace members, branch members, workspace invitations, and announcement inbox.
- Workspace member and branch member bulk status actions preserve per-item authorization and server-side processing/result reporting.
- Added account-scoped bulk invitation revocation with a throttled route and per-invitation outcomes.
- Added account-scoped bulk announcement mark-as-read with a 50-item server cap, row-level locking, and per-announcement results.
- Improved shared toolbar accessible labels and responsive dialog styling in `resources/css/operations-workspace.css`.

### Dashboard undo/redo
- Added `resources/js/hooks/use-undo-redo.ts` with bounded history.
- Connected undo/redo to profile switching, profile edits, widget ordering/visibility, and profile creation/deletion in `resources/js/components/dashboard/dashboard-layout-builder.tsx`.
- Added keyboard shortcuts (Ctrl/Cmd+Z and Ctrl/Cmd+Shift+Z), disabled mutations while saving, and reset history after a successful save.
- Added five-locale labels for Undo, Redo and revert-to-saved-layout.

### Shared smart form validation
- Added `resources/js/lib/smart-form-validation.ts` and `resources/js/hooks/use-smart-form-validation.ts`.
- Supports required, email, phone, number/integer, min/max, text length, array item bounds, date ordering, and matching fields. Server validation remains authoritative.
- Connected to project creation, workspace invitations, custom role creation, and branch membership assignment.
- Added five-locale validation messages and localized field labels.
- Corrected the custom-role input duplicate value prop and kept the project empty-state guide control outside the label element.

### Feature usage telemetry
- Extended `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php` for role creation and project creation, and aligned personal-finance feature module identifiers.
- Added success-only feature events for workspace business creation, branch creation, invitation, member update/removal, custom-role creation, financial account and budget creation, project creation, savings goals, personal-finance transactions/categories, and gaming payment receipts.
- Client telemetry continues to require explicit analytics consent and uses the existing structured event endpoint; events are emitted from successful mutation callbacks rather than recording failed attempts.
- Existing admin customer profile already exposes per-account catalog usage, observed features, unknown feature keys and consent status; no duplicate report UI was introduced.

## Files changed in this continuation

- `resources/js/hooks/use-bulk-selection.ts`
- `resources/js/components/workspaces/core/BulkActionConfirmDialog.tsx`
- `resources/css/operations-workspace.css`
- `resources/js/pages/workspaces/members/index.tsx`
- `resources/js/pages/workspaces/branches/members/index.tsx`
- `resources/js/pages/announcements/index.tsx`
- `resources/js/components/workspaces/core/BulkActionToolbar.tsx`
- `app/Http/Controllers/Workspaces/WorkspaceMembersController.php`
- `app/Http/Controllers/Announcements/AnnouncementInboxController.php`
- `routes/web.php`
- `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
- `resources/js/lib/platform-intelligence.ts` (existing event helper reused; not rewritten)
- `resources/js/hooks/use-undo-redo.ts`
- `resources/js/components/dashboard/dashboard-layout-builder.tsx`
- `resources/js/lib/smart-form-validation.ts`
- `resources/js/hooks/use-smart-form-validation.ts`
- `resources/js/lib/locale.ts`
- `resources/js/pages/workspaces/projects/index.tsx`
- `resources/js/pages/workspaces/branches/index.tsx`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/create.tsx`
- `resources/js/pages/verticals/personal-finance/goals/index.tsx`
- `resources/js/pages/verticals/personal-finance/transactions/index.tsx`
- `resources/js/pages/verticals/gaming/live/index.tsx`

## Verification status

- Tests, type-check, lint and production build have intentionally **not** been run; keep them for the final testing phase as requested.
- GitHub source updates succeeded. This is not a claim that the modified project compiles or passes tests.
- No local runtime or CI result is available from this session.
- Current branch remains `development`; `main` remains untouched.

## Remaining work and next action

- Continue auditing the UX mission for the shared drag/drop interaction across dashboard profile cards and UAC cards, including correct handling of the `is-dashboard-visible` state.
- Continue wiring structured telemetry to additional successful product actions where a stable catalog feature exists; avoid treating navigation or failed actions as confirmed feature use.
- Review contextual help, progressive onboarding, and Feature Discovery Hub gaps without duplicating existing infrastructure.
- Keep automated tests and final build/type-check/lint in the final phase.
- Preserve `main`; no merge is authorized.


---

# Checkpoint — Onboarding automation and intelligence attribution continuation

- Date: 2026-12-21
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `development`
- Implementation HEAD before this checkpoint update: `76ab20061a19771af525ba89fafc0d0b87f5ef66`
- `main` observed: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- No merge, pull request integration, rebase, or release action was performed.

## Delivered since the previous checkpoint

### Success-based progressive onboarding
- Added `resources/js/lib/onboarding-progress.ts` with a same-origin CSRF-protected server update for the existing four onboarding steps, in-flight/session deduplication, and a custom event for live checklist synchronization.
- Automatically completes the profile step after a successful profile update.
- Automatically completes the appearance step after a theme selection or successful palette sync.
- Automatically completes the workspace step after successful business workspace creation.
- Automatically completes the learning step on entry to the documentation center.
- `resources/js/components/progressive-onboarding-checklist.tsx` now reflects automatic completion without a full page reload.
- Added cache invalidation when a user manually resets/skips a step, so a later real action can complete it again.
- Existing server-side `UpdateOnboardingStepRequest` remains the authority for allowed step IDs and states.

### Intelligence tracking correctness
- Removed the duplicate `module.viewed` tracker from `resources/js/layouts/app/app-sidebar-layout.tsx`; the app-wide consent-aware tracker initialized in `resources/js/app.tsx` remains the single source of module view tracking.
- Added Inertia component-name prefixes for the actual vertical page namespaces: personal finance, gaming, hospitality, restaurant, and store. This fixes module attribution for those vertical page visits.
- The previously added success-only feature events remain connected to workspace, member/role, branch, finance, project, personal finance, and gaming payment actions.

### UX coverage audit — existing infrastructure reused
- Verified that `PersonalProfileCard` (`profile-card`) and `UserActivityCalendar` (`uac-card`) are both rendered as items in the shared `DashboardLayoutBuilder`.
- The shared builder already handles drag/drop, accessible move-up/down controls, and per-widget layout state for both cards.
- Both cards use `data-dashboard-reveal`; the dashboard observer adds `is-dashboard-visible` when they enter view, with reduced-motion/fallback behavior. No duplicate drag/drop implementation was added.
- Verified that contextual help is mounted globally through `AppShell`, and the current guide resolver already covers dashboard, appearance, assistant, personal finance, admin, and workspace routes.
- Verified that the Command Center already provides the permission-aware grouped/searchable feature catalogue plus pinned, recent, and frequently used shortcuts. The workspace sidebar reuses only currently available pinned shortcuts.
- Existing per-account admin customer intelligence UI already reports consent state, catalog feature usage, observed/unknown features; no duplicate reporting UI was created.

## Additional files changed in this continuation

- `resources/js/lib/onboarding-progress.ts`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/components/appearance-tabs.tsx`
- `resources/js/components/appearance-palette.tsx`
- `resources/js/pages/workspaces/create.tsx`
- `resources/js/pages/docs/index.tsx`
- `resources/js/components/progressive-onboarding-checklist.tsx`
- `resources/js/layouts/app/app-sidebar-layout.tsx`
- `resources/js/lib/platform-intelligence.ts`

## Verification status

- Tests, type-check, lint and production build remain intentionally deferred to the final phase.
- No test or build success is claimed.
- GitHub file updates and commits were observed; local runtime/CI verification was not available.
- `main` remains untouched; active work remains on `development`.

## Next actions

- Continue the UX audit against actual Laravel route paths and actual Inertia page component namespaces; do not infer route paths from component folder names.
- Extend feature telemetry only for stable, catalogued actions emitted after successful mutations and only when the existing analytics consent is enabled.
- Review contextual help coverage for any real route that still resolves to the generic guide; expand server allowlists and translations only when adding a new guide ID.
- Keep all automated tests and final type-check/build/lint in the final phase.
- Preserve `main`; no merge is authorized.


---

# Checkpoint — Persian validation coverage and workspace finance telemetry

- Date: 2026-12-21
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `development`
- Implementation HEAD before this checkpoint update: `af42437a524b7fbf5efc76c3744e2ad74a518ead`
- `main` observed: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- No merge, pull request integration, rebase, or release action was performed.

## Delivered since the previous checkpoint

### Persian and Arabic digit handling
- `resources/js/lib/smart-form-validation.ts` now normalizes Persian and Arabic-Indic digits before phone, numeric, and date parsing.
- This avoids rejecting valid Persian-keyboard numeric/date input while keeping server validation authoritative.

### Broader smart-form adoption
- Added localized field labels in `resources/js/lib/locale.ts` for personal finance transactions in all five supported locales.
- Added validation to `resources/js/pages/verticals/personal-finance/transactions/index.tsx`: amount, source/destination account, category conditional on transaction type, currency, date/time, and description.
- Added invalid-state accessibility support to `resources/js/components/verticals/personal-finance/finance-select.tsx` for custom account selectors.
- Added validation to workspace financial account creation in `resources/js/pages/workspaces/financial-accounts/index.tsx`: account name/type/currency, bank/institution name, reference hint, branch and optional shared account identifiers.
- Changing financial account type or currency now clears an incompatible shared-account selection and its stale validation error.
- Added validation to workspace budget creation in `resources/js/pages/workspaces/budgets/index.tsx`: name, category, amount, currency, date range (including end-date ordering), and optional branch.
- Native browser validation is disabled only on the two new forms so the shared localized validator can provide consistent field feedback; backend validation remains unchanged.

### Workspace finance feature telemetry
- Added catalog entries for successful workspace ledger transaction creation, financial category creation, and cost-center creation.
- `resources/js/pages/workspaces/ledger/index.tsx` emits those events only from successful Inertia mutation callbacks.
- These events use the existing consent-gated feature event pipeline; the per-account Intelligence view can include them through the catalog.

### Contextual help route coverage
- `resources/js/components/contextual-help.tsx` now maps direct `/branches/{id}`, `/organizations/{id}`, invitation and ownership-transfer routes to the existing Workspace guide rather than the generic guide.
- No new guide ID or server-side allowlist change was necessary.

## Additional files changed in this continuation

- `resources/js/lib/smart-form-validation.ts`
- `resources/js/lib/locale.ts`
- `resources/js/pages/verticals/personal-finance/transactions/index.tsx`
- `resources/js/components/verticals/personal-finance/finance-select.tsx`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
- `resources/js/components/contextual-help.tsx`

## Verification status

- Automated tests, type-check, lint and production build remain deferred to the final phase as requested.
- No test/build success is claimed; latest changes have source review only.
- No local runtime or CI output is available from this session.
- `main` remains untouched; all implementation commits are on `development`.

## Next actions

- Continue extending the shared validation pattern only to high-value forms where it improves feedback without duplicating established domain rules.
- Continue checking telemetry catalog alignment and consent behavior, recording actions only after successful mutations.
- Perform the final test/type-check/lint/build pass together at the end and record actual outcomes.
- Preserve `main`; no merge is authorized.


---

## UX continuation checkpoint — localized branch management smart forms — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD immediately before this slice: `abdd55484c8502d63508554e6a93f324cce50d04`.
- Latest implementation HEAD before this checkpoint append: `fe809bb5c68d47ee54b68fa15c568a8697bd03f8`.
- Files changed:
  - `resources/js/lib/locale.ts`
  - `resources/js/pages/workspaces/branches/index.tsx`
- Implementation commits:
  - `81142eaa4e726df7662450e65460150959b994d5` — add branch field labels and form summary message in fa/en/zh/fr/ru.
  - `3a21c813ca2b23dc5c394d499383272df12d9db6` — integrate the shared smart-form validator into branch create/edit.
  - `c3632021d969018f35ce85ccb735b27827e1ef69` — localize the address label and clear stale server-side errors when a field changes.
  - `fe809bb5c68d47ee54b68fa15c568a8697bd03f8` — let the localized validator own client feedback and show the summary for client-side errors.
- Delivered:
  - Branch creation and editing now use `useSmartFormValidation`.
  - Client rules mirror the server rules in `StoreBranchController` and `UpdateBranchController`: required name (150 chars), optional phone (30), valid optional email (150), optional two-character country code, province/city (100), address (1000), and postal code (20).
  - Field validation runs on blur; edits clear stale client and server errors; server errors take display priority.
  - Submit prevents invalid requests, displays localized summary feedback, and moves focus to the first invalid control.
  - Browser-native validation is disabled for this form only, while semantic `required` attributes and authoritative server validation remain intact.
  - Branch field labels and the validation summary have entries in all five supported locales. Email uses LTR input direction while other fields follow the active locale direction.
- Verification:
  - Post-write GitHub source read confirms the hook, rules, all five translations, address validation, error clearing, focus handling, and `noValidate` wiring.
  - No tests, type-check, formatter, lint, build, migrations, browser checks, security audit, or CI were run. They remain deferred to the final phase as requested.
  - No test or build success is claimed.
- Known remaining scope:
  - The wider branch-management page still contains legacy Persian copy outside the form labels and this validation summary; complete page localization is not claimed.
  - Draft recovery/autosave and the rest of product-wide Smart Forms adoption remain open.
  - The overall mission remains incomplete; the broad status matrix in the previous UX snapshot is not a substitute for final acceptance.
- Branch safety:
  - All implementation commits in this slice target `development`.
  - `main` was observed at `0339f608ea3055254128e7008210a1311838a14d` via the comparison merge base and was not modified.
  - No PR, merge, rebase, or branch deletion was performed.
- Next action: continue auditing high-value forms and integrate the existing shared validator only where its constraints exactly match the authoritative server rules; keep all tests and experiments for the final phase.


---

## UX continuation checkpoint — shared smart forms, finance picker and account security — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active development branch: `development`.
- Latest implementation HEAD before this checkpoint documentation commit: `994376505efa9163a1a3aacadeca01bdc6d8b9df`.
- Previous detailed UX checkpoint commit: `f7970193375a4309a707ed258de8392f9e247805`.
- GitHub comparison at this checkpoint:
  - `development` exists and was the only write target.
  - Comparison against `main` reports merge base `0339f608ea3055254128e7008210a1311838a14d`, `development` is behind `main` by 3393 commits and ahead by 0 at the comparison point.
  - No main ref, commit, tree, file or PR was modified by this work. No synchronization from main was attempted.
  - No pull request, merge, rebase or branch deletion was performed.
- Files changed since the previous detailed checkpoint:
  - `resources/js/components/password-input.tsx`
  - `resources/js/components/verticals/personal-finance/financial-category-picker.tsx`
  - `resources/js/lib/locale.ts`
  - `resources/js/lib/smart-form-validation.ts`
  - `resources/js/pages/settings/profile.tsx`
  - `resources/js/pages/settings/security.tsx`
  - `resources/js/pages/workspaces/ledger/index.tsx`
  - `resources/js/components/progressive-onboarding-checklist.tsx` also appears in the GitHub comparison for this interval; it was not modified as part of the smart-form implementation slice documented below.
- Delivered in this slice:
  - Shared smart validation now supports exact decimal limits through `maxIntegerDigits` and `decimalPlaces`; its decimal parser accepts the literal decimal point and rejects unsupported precision. The server remains authoritative.
  - Branch create/edit uses the shared validator, server-matched lengths and email rules, localized labels and summary messages in fa/en/zh/fr/ru, blur validation, first-invalid focus, and stale server/client error clearing.
  - Workspace Ledger create flows for transactions, financial categories and cost centers use the shared validator. Conditional client rules require both accounts for transfers, a category for income/expense, and the relevant mandatory fields; currency/amount/date/description and optional references receive client feedback. Server validation and financial authorization were not changed.
  - Financial Category Picker has no nested HTML form: inline category creation is a keyboard-operable group with explicit action and Enter handling, shared name validation, focus/error association, localized search/empty state/add/save/icon/color labels, and active-locale case folding.
  - The category picker icon and color choices have descriptive accessible names; the selected state remains exposed with `aria-pressed`.
  - Profile settings moved from an uncontrolled Inertia `Form` to controlled `useForm` plus shared validation. Client rules mirror name/email length and required constraints; the current password is conditionally required exactly when the email input differs from the stored email. The same `PATCH /settings/profile` endpoint and onboarding completion event are preserved.
  - Security password update uses shared validation for required fields and password confirmation equality. The existing `PUT /settings/password` endpoint, server password policy, current-password verification, session revocation behavior and separate session-management forms are preserved. Password values are reset after success and server errors.
  - `PasswordInput` now accepts localized show/hide labels; the security page passes the labels for all five password inputs in the five supported locales.
  - Shared locale dictionary now includes form summary, category-picker, password visibility and relevant branch/ledger field messages for Persian, English, Chinese, French and Russian.
- Source verification performed after writes:
  - GitHub source was reread for the picker, profile page, security page, password input, locale dictionary, smart validator and ledger page.
  - Confirmed: one picker input/error ID each, no nested `form` in the picker, three shared validation hooks in Ledger, conditional transaction rules, three no-native-validation forms in Ledger, required/equality checks in profile/security, all 34 picker keys in each locale, and five locale entries for the password visibility and shared summary labels.
  - These are source inspection checks only. They are not compilation, test, browser, security or CI results.
- Verification status:
  - As requested, no tests, type-check, formatter, lint, production build, migrations, browser interaction checks, security audit or CI were run in this stage.
  - Do not claim that code compiles or tests pass until the final consolidated verification phase.
- Known limitations and remaining work:
  - The client-side password form validates required fields and confirmation equality. The configured `Password::default()` strength policy and current-password correctness remain server-enforced; no guessed client password-strength rule was introduced.
  - The broader profile and security screens contain other workflows beyond the profile/password forms; their full UI localization and complete smart-form coverage are not claimed.
  - The wider Ledger screen and all product-wide forms are not yet fully localized or migrated.
  - Autosave/draft recovery, cross-product form adoption, accessibility audit, five-locale page-completeness audit, and the remaining UX mission areas are still open.
  - The mission remains incomplete.
- Next action:
  - Continue auditing remaining high-impact settings and workspace forms against their exact server-side requests; add shared client validation only where the rules can be mirrored safely. Preserve the test/build phase for the end.


---

## UX continuation checkpoint — session revocation smart forms — 2026-12-21

- Active branch: `development`.
- Implementation HEAD before this checkpoint update: `76a981b0c9366b7f9841d6da178aeffb953c8947`.
- Only implementation file changed in this slice: `resources/js/pages/settings/security.tsx`.
- Delivered:
  - Replaced the two remaining uncontrolled Inertia forms for ending one session and logging out all sessions with a shared `CurrentPasswordConfirmationForm` component.
  - Both session operations now use `useForm` and `useSmartFormValidation` with a required current-password rule, blur feedback, pre-submit validation, accessible error association, and focus management.
  - The existing DELETE endpoints and server-side `current_password` validation remain unchanged. This only improves client feedback; it does not validate the actual password or grant additional permissions.
  - Password values are reset after success and server errors; the separate logout-all disabled state when there are no active sessions is preserved.
  - Show/hide password labels remain localized through the shared PasswordInput labels.
- Source checks after the update:
  - Two instances of the shared session confirmation component are present.
  - No old Inertia `Form` tags or import remain in the security screen.
  - The screen uses two shared validation hooks: one for password update and one inside the reusable session confirmation component.
  - Locale dictionary scan found no adjacent translation entries missing a comma.
  - These are source inspections only, not test or compile results.
- Branch safety:
  - Development HEAD at review: `76a981b0c9366b7f9841d6da178aeffb953c8947`.
  - GitHub comparison with `main`: merge base `0339f608ea3055254128e7008210a1311838a14d`; development is behind main by 3396 commits and ahead by 0 at this comparison point.
  - No operations were performed on `main`; no PR, merge, rebase or branch deletion was performed.
- Verification:
  - No tests, type-check, lint, formatter, build, migrations, browser checks, security audit or CI were run. They remain deferred to the final consolidated phase.
- Remaining:
  - The complete UX mission and comprehensive privacy/accessibility/localization audit remain open.
  - Continue checking other high-impact forms and security workflows; do not claim test success until the final phase.


---

## Identity access hardening — AI conversation, memory and request lifecycle — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active implementation branch: `development`
- Development HEAD before this slice: `abe36ae092abfe1ed17d2bb52b6079ca6cee27e8`
- Latest implementation/documentation HEAD for this slice: `cf14e6059d87187bb943f4279457eff404c507f9`
- Main observed after the slice: `0339f608ea3055254128e7008210a1311838a14d` (unchanged; no operation was performed on it).
- The separate `feature/lenya-identity-access-governance` branch remains unmerged and has independently advanced. At the latest comparison it is 171 commits ahead and 50 behind `development`, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, cherry-pick, merge, PR integration or force update was attempted.

### Delivered

- `ConversationAccess` now checks the persisted main-account state before exposing private or Workspace conversations. Workspace conversation access additionally requires `tenant_user.status=active` and active Workspace membership.
- A suspended Tenant member can still access separately scoped private conversations, but cannot enumerate, read or continue a Workspace conversation in that Tenant.
- `AiWorkspaceAccess` now requires an enabled main account and active Tenant + Workspace memberships before Workspace knowledge sources and retrieval are available.
- `MemoryService` rechecks persisted account state for every private and Workspace memory operation (list, read, create, update, revision-checked update/delete, and delete).
- AI request status polling and cancellation now resolve the owning conversation through `ConversationAccess` each time. A previously known request UUID does not bypass later Tenant suspension or account disable.
- Updated `docs/security/access-control-matrix.md` to replace the stale statement that Tenant membership had no status field and to document the AI conversation/knowledge/memory/request boundaries.
- Confirmed and reused the existing migration `2026_12_18_235300_add_status_to_tenant_user_table.php`; no new migration was required or added.

### Files changed in this slice

- `app/Ai/Core/Gateway/ConversationAccess.php`
- `app/Ai/Knowledge/AiWorkspaceAccess.php`
- `app/Ai/Memory/MemoryService.php`
- `app/Http/Controllers/Ai/Core/AiRequestController.php`
- `tests/Feature/Ai/MemoryIsolationTest.php`
- `tests/Feature/Ai/AiRequestIdentityAccessTest.php`
- `docs/security/access-control-matrix.md`
- This checkpoint file.

### Regression tests authored — not executed

- Disabled account cannot read or create private AI memory or query private conversations through direct service access.
- Suspended Tenant membership blocks Workspace AI memory while the independent Workspace pivot remains active; private conversation scope remains isolated and available.
- Suspended Tenant member cannot inspect or cancel an existing Workspace AI request.
- Disabled account cannot inspect an existing private AI request.

**Verification status:** no PHPUnit, PHP formatting/static analysis, frontend type-check, build, browser checks, migration execution, security scan or CI result was run for this slice. These remain pending for the final consolidated validation stage. The new tests are source additions only; no passing result is claimed.

### Safety and next action

- No migration was added or executed; no user, Tenant, Workspace, Branch, AI conversation, memory or request data was modified.
- No PR, merge, rebase, cherry-pick, release or branch deletion occurred.
- Continue the route-to-service authorization audit and review remaining account-data lifecycle boundaries on `development`. Run tests and full checks together at the final stage, record exact outcomes, and preserve `main`.


---

## Privacy identity export — implementation checkpoint — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active implementation branch: `development`
- Development HEAD before this slice: `2fe07cc9e85680e6af7b97aaeac78990e4e98ec0`
- Latest implementation HEAD before this checkpoint append: `6aaec4f1f63443e45d2bf6e0f3160c07a8f3fee9`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (unchanged; no write was made to main).
- The separate `feature/lenya-identity-access-governance` branch remains separate and unmerged. At this checkpoint it is 176 commits ahead and 60 behind `development`, with merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, cherry-pick, merge, PR integration or force update was attempted.

### Delivered

- Added `GET /settings/privacy/export` (`privacy.export`) under authenticated settings routes, requiring recent password confirmation via `RequirePassword` and limited to two requests per minute.
- Added a streamed JSON export scoped to the authenticated, enabled account. It includes:
  - Account profile metadata and 2FA-enabled state (not secrets).
  - Tenant membership history, tenants created by the account, and personal-Tenant ownership references.
  - Workspace and Branch membership history, including inactive status.
  - Allowlisted structured usage events only when the account has active analytics consent.
- Analytics export is limited to 10,000 events and reports total/exported counts and whether the result is truncated. It excludes session fingerprints and arbitrary event properties.
- The export explicitly excludes shared Workspace operational/financial records, audit details that may contain other people's data, AI conversation content, passwords, reset/API tokens, session identifiers, and 2FA secrets/recovery codes.
- The export response uses `Cache-Control: no-store, private` and `X-Content-Type-Options: nosniff`.
- The user row is locked in a transaction while membership and consented analytics data are assembled, serializing the export snapshot with the analytics-consent withdrawal transaction.
- Added the export section and download action to the Privacy settings page.
- Added the four `privacy.export.*` strings in all five supported locales (fa, en, zh, fr, ru).
- Updated `docs/security/access-control-matrix.md` with the route protection, export scope, exclusions, and explicit limitation that this is not a full erasure/anonymization workflow.

### Files changed in this slice

- `app/Http/Controllers/Settings/PrivacySettingsController.php`
- `routes/settings.php`
- `resources/js/pages/settings/privacy.tsx`
- `resources/js/lib/locale.ts`
- `tests/Feature/Settings/IntelligenceAnalyticsConsentTest.php`
- `docs/security/access-control-matrix.md`
- This checkpoint file.

### Regression tests authored — not executed

- Password-confirmed export includes only the subject account's profile, Tenant/Workspace/Branch memberships and consented allowlisted analytics.
- Other users' analytics, event properties and session fingerprints are not exposed.
- Personal-Tenant owner references are included even when another account originally created the Tenant.
- Analytics events are omitted when consent is disabled.
- Export requires recent password confirmation.
- Disabled accounts cannot export account data.

**Verification status:** PHPUnit, route middleware execution, PHP formatting/static analysis, frontend type-check, frontend contracts, production build, browser review, migration checks, security scan and CI have not been run for this slice. The tests are authored but not executed; no passing result is claimed. Full testing remains deferred to the final consolidated phase as requested.

### Remaining work / limitations

1. This export is a bounded identity and membership export, not a full copy of shared Workspace data or private AI content. Those are deliberately excluded to avoid disclosing other members' records.
2. Account anonymization and a complete erasure/retention workflow are not implemented. Physical deletion remains conservatively blocked while Tenant/Branch history or Tenant ownership references remain.
3. Continue the route-to-service authorization audit and review other account-data lifecycle boundaries; then perform the final MySQL/SQLite, PHPUnit, frontend, type-check, format, build, browser and security verification together and record exact outcomes.

### Safety

- No migration was added or executed.
- No user, Tenant, Workspace, Branch, analytics event or AI data was modified.
- No PR, merge, rebase, cherry-pick, release or branch deletion occurred.
- `main` remains unchanged. Continue development on `development`; do not integrate the divergent feature branch without explicit authorization.


---

## Account deletion safety — retained membership and ownership guard — 2026-12-21

- Active branch: `development`
- Development HEAD before this checkpoint append: `1beef683b899330823fc2e519fe0885538407166`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- The separate `feature/lenya-identity-access-governance` branch remains isolated; latest comparison is 194 commits ahead / 64 behind development with merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No merge, rebase, cherry-pick, PR integration or force update occurred.

### Delivered

- Replaced relation-only account deletion eligibility with explicit database checks for any retained `tenant_user`, `workspace_user` and `branch_memberships` rows, regardless of active/inactive status.
- Deletion is also blocked when the user is either `tenants.created_by` or `tenants.personal_owner_id`, including a personal Tenant created by a different account.
- The deletion decision and physical delete now execute in one transaction while the User row is locked. The guard raises a validation error before logout/deletion if any retained identity or ownership reference exists.
- Session invalidation and security logging happen only after the guarded deletion transaction succeeds.
- Added regression coverage for inactive Tenant membership history and a personal-Tenant owner reference whose creator is another user.
- Updated the security matrix to describe the expanded retention guard and its limits.

### Files changed in this slice

- `app/Http/Controllers/Settings/ProfileController.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `docs/security/access-control-matrix.md`
- This checkpoint file.

### Verification and remaining work

- Tests authored but not executed: inactive Tenant history blocks deletion; personal-owner reference blocks deletion when creator differs.
- PHPUnit, PHP formatting/static analysis, frontend type-check/build, browser checks, migration execution, security audit and CI remain deferred to the final consolidated phase. No passing result is claimed.
- Account anonymization and a complete legal-retention workflow remain unimplemented. The conservative deletion guard is not described as an erasure feature.
- No migration was added or executed. No Tenant, Workspace, Branch, membership or user data was modified.
- Continue the remaining route/service access review on `development`; run all tests and full verification together at the end. Preserve `main` and do not integrate the divergent feature branch without explicit authorization.


---

## Tenant membership administration — owner lifecycle checkpoint — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active development branch: `development`
- Development HEAD before this checkpoint append: `bd6832c46c960f2a5d84fcdb2607953b78992aaa`
- Main last observed: `0339f608ea3055254128e7008210a1311838a14d` (unchanged; no write to main).
- Separate `feature/lenya-identity-access-governance` branch remains unmerged and isolated. At this snapshot it is 207 commits ahead and 78 behind development, merge base `abdd55484c8502d63508554e6a93f324cce50d04`. No rebase, cherry-pick, merge, PR integration or force update was attempted.

### Delivered

- Added `ManageTenantMembers` service:
  - Lists active and inactive Tenant memberships for the selected Tenant, with member identity, disabled-account state, role and active/inactive Workspace membership counts.
  - Requires the persisted main account to be enabled and the actor to be an active Tenant owner.
  - Allows an active Tenant owner to suspend or restore a regular Tenant member.
  - Protects self-management and all Tenant owner memberships.
  - Prevents Tenant-level restoration when the target's main account is disabled.
  - Uses a transaction and deterministic User/pivot row locking before changing the Tenant membership state.
  - Updates only `tenant_user.status`; Workspace/Branch membership rows and their history remain unchanged.
- Added `TenantMembersController` and routes:
  - `GET /tenant/members` — `tenant.members.index`
  - `PATCH /tenant/members/{member}/status` — `tenant.members.status`, with a 15/minute throttle.
- Shared the active Tenant owner capability through Inertia as `tenancy.isTenantOwner`. The existing owner computation uses the Tenant relationship, whose pivot scope requires active membership.
- Added a Tenant-member management entry point to the Workspace directory and a new responsive RTL/LTR localized member directory at `resources/js/pages/tenancy/members/index.tsx`.
- Added 11 `tenant.members.*` translations across all five supported locales: Persian, English, Chinese, French and Russian.
- Added the `tenant.member.status_changed` audit event with allowlisted `status_before` and `status_after` metadata; the service records the transition in the append-only audit log.
- Updated `docs/security/access-control-matrix.md` with the Tenant-owner lifecycle, protection rules and the separation between Tenant, Workspace and Branch membership state.

### Files changed in this slice

- `app/Services/Tenancy/ManageTenantMembers.php`
- `app/Http/Controllers/Tenancy/TenantMembersController.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `app/Http/Middleware/HandleInertiaRequests.php`
- `routes/web.php`
- `resources/js/lib/locale.ts`
- `resources/js/pages/workspaces/index.tsx`
- `resources/js/pages/tenancy/members/index.tsx`
- `tests/Feature/Tenancy/TenantMembershipLifecycleTest.php`
- `docs/security/access-control-matrix.md`
- This checkpoint file.

### Regression tests authored — not executed

Six tests were added for:
1. Tenant owner suspend/restore while Workspace membership remains unchanged, including audit before/after state.
2. Non-owner cannot view or change Tenant membership.
3. Tenant owner cannot suspend themselves or another owner.
4. Disabled main account cannot be restored through Tenant member administration.
5. Suspended Tenant owner cannot view the member directory.
6. Disabled main account cannot access member administration through a stale in-memory User object.

**Verification status:** PHPUnit, PHP formatting/static analysis, frontend type-check/tests, production build, browser checks, migration execution, security audit and CI have not been run. Tests remain source additions only; no passing result is claimed. Run all tests together in the final validation phase, as requested.

### Remaining work

1. Continue route-to-controller/service authorization reconciliation and inspect remaining business modules for persisted account/Tenant/Workspace/Branch state checks.
2. Review Tenant-member lifecycle edge cases in the context of multiple owners, stale sessions and concurrent member status changes.
3. Complete any remaining account export/anonymization or retention-policy work only within the documented safe scope. Full anonymization and legally defined retention periods are not yet implemented.
4. At final validation, run the full SQLite/MySQL suites, membership concurrency coverage, route authorization tests, frontend type-check/tests, formatting/static analysis, production build and security checks; record actual commands and outcomes.

### Safety and branch discipline

- No migration was added or executed.
- No user, Tenant, Workspace, Branch, membership or business data was modified.
- No PR, merge, rebase, cherry-pick, release or branch deletion occurred.
- `main` remains unchanged. Continue implementation only on `development`; do not integrate the divergent feature branch without explicit owner authorization.


---

## UX continuation checkpoint — privacy consent, feedback and destructive-form safeguards — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD observed before this documentation write: `9ca28bfdd565956beb8547278458fae8616c329e`.
- Previous Checkpoint commit observed through the Checkpoint file history: `7033237d6b1b176d194dedf7dcbce7a3ffd94068`.
- Main/development comparison:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - Comparison from that main checkpoint to `development` reports `ahead` by 3499 commits and `behind` by 0 at this review point.
  - No write was sent to `main`. No merge, rebase, PR, cherry-pick or branch deletion was performed.
- This checkpoint section records only the UX changes below. The wider development comparison includes other concurrently developed AI, tenancy, financial and authorization work; those unrelated changes are not attributed to this UX slice.
- Files changed in this UX slice:
  - `resources/js/lib/locale.ts`
  - `resources/js/pages/settings/privacy.tsx`
  - `resources/js/pages/settings/feedback.tsx`
  - `resources/js/components/delete-user.tsx`
  - `resources/js/components/password-input.tsx`
  - `resources/js/pages/settings/profile.tsx`
- Delivered:
  - Privacy consent actions now share a single busy guard, preventing enable/disable requests from being submitted concurrently. Success and failure results are announced with appropriate live-region roles.
  - The privacy export action now programmatically associates its description, scope exclusions and re-authentication explanation with the action control.
  - Added the privacy consent and export re-authentication messages in all five supported locales (fa/en/zh/fr/ru).
  - The existing account export route remains protected by `RequirePassword` and a request throttle. The controller continues to stream a private, `no-store` JSON export and excludes shared operational/financial data, private AI conversations and authentication/recovery secrets.
  - Product feedback now uses `useSmartFormValidation` for the required 1–5 integer rating and category. Invalid controls receive focus, field errors are associated accessibly, server errors remain visible, and successful submission resets the form.
  - Account deletion retains its existing confirmation dialog, eligibility guard and server-side current-password verification. The password entry now uses the shared validator, a controlled dialog, duplicate-submit protection, accessible error display and password clearing after server rejection or dialog close. The `DELETE /settings/profile` endpoint and server rules were not changed.
  - `PasswordInput` now obtains default show/hide labels from the active locale, while still permitting explicit caller overrides. This also localizes password visibility controls on consumers that do not pass explicit labels.
  - Profile update clears the current-password confirmation field and returns focus to it when the server rejects that confirmation; other form values remain available for correction.
- Source verification performed:
  - Re-read the updated privacy, feedback, delete-user, password-input and profile files from GitHub.
  - Confirmed consent busy-state wiring and localized feedback; feedback validator and existing POST route; account-delete dialog, shared validator and existing DELETE route; locale-aware PasswordInput defaults; and current-password reset on rejected profile confirmation.
  - Confirmed the existing privacy export route still uses `RequirePassword` plus throttling, and the export controller returns `Cache-Control: no-store, private`.
  - These are source inspection checks only; no compilation or runtime behavior is claimed.
- Test/build status:
  - No PHPUnit, Vitest/Jest, type-check, lint, formatter, production build, migration, browser interaction, accessibility scan, security audit or CI command was run during this UX slice.
  - All tests remain deferred to the final consolidated phase as requested.
- Remaining work:
  - Complete the full five-locale review of auth screens and the broader product, not just settings controls.
  - Continue migrating remaining eligible forms to shared validation with exact server-rule parity.
  - Continue the still-open accessibility, adaptive experience, navigation/search, collaboration, analytics and performance tasks from the comprehensive UX mission.
  - The comprehensive UX mission is not complete and this branch is not ready for final acceptance.
- Next action: audit remaining major business and authentication forms for untranslated fixed copy, missing labels and required client validation, without changing existing endpoints or server authorization rules. Keep the full test/build pass for the final stage.


---

## UX continuation checkpoint — business workspace onboarding smart validation — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Implementation HEAD before this Checkpoint update: `9b1e689553b6e5c1da171bb5642d22d6ac863f04`.
- Previous Checkpoint blob read before update: `9c0a616721c152da3888c47814d2363ba42f6cce`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3506 commits ahead of that main checkpoint and 0 behind at this comparison.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/create.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Business workspace creation uses the shared `useSmartFormValidation` engine before the existing final POST.
  - Client field rules were compared with `StoreBusinessWorkspaceController`: required workspace name (150), selected workspace profile, organization name (150); optional legal name (200), registration number and tax ID (100), email (valid email and 150), phone (30), country code (exactly 2 chars when present), province/city (100), address (1000), currency (3 chars), and optional module count capped at 20.
  - Profile-family-specific fields are required only when a profile is actually selected and its family is commercial, industrial or contracting. The client no longer requires a business type merely because the empty form falls back to a commercial display family.
  - Timezone and website remain subject to their authoritative server rules rather than an invented or stricter client-side approximation.
  - Field-level validation runs on blur and error messages are connected to controls with IDs, `aria-invalid`, `aria-describedby` and alert semantics. Validation feedback is visible for the name, organization, contact, address and local settings fields.
  - Profile-dependent server/client errors are exposed on the workspace-profile selector; optional-module selection errors are linked to the optional-module fieldset and clear when selections change.
  - The six-step wizard validates the first required fields before moving forward, moves to the step containing the first invalid field on final submit, and focuses the first invalid control after both client and server rejection.
  - Existing `POST /workspaces/business` route, selected pack compatibility guard, server validation, feature-use recording and onboarding completion behavior are preserved.
  - Added 20 workspace-creation field labels to each supported locale (Persian, English, Chinese, French and Russian).
- Source verification:
  - Re-read the workspace creation page, its authoritative controller, locale dictionary and shared validator from GitHub after the write.
  - Confirmed the shared validator and submit gate, family-conditional requirements, existing server endpoint and server rule parity, visible profile and optional-module errors, all 20 translated field labels in each locale, and preservation of decimal validation support.
  - Source inspection only: these checks do not prove compilation, browser behavior or server execution.
- Test/build status:
  - No tests, type-check, lint, formatter, production build, migrations, browser checks, accessibility scan, security audit or CI were run. The complete test/build stage remains deferred as requested.
- Remaining work:
  - The wizard’s wider interface still contains Persian fixed copy; full five-locale localization of the page has not been completed.
  - The client intentionally does not replicate Laravel’s timezone or URL validators yet; those optional fields remain authoritatively validated on the server.
  - The overall UX mission remains incomplete; other workspace forms, accessibility, search/navigation, collaboration, analytics, adaptive behavior and performance UX remain open.
- Next action: continue auditing high-value workspace forms against their server controller/request rules and connect the shared validator where parity is safe. Keep tests and production build for the final consolidated phase.


---

## UX continuation checkpoint — organization, workspace settings, brand assets and API token forms — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Implementation HEAD before this Checkpoint update: `e89cd2a72db1cc98ffbf9013d33badd9c99cfab3`.
- Previous Checkpoint commit/blob reference in the prior section: `6acf7d01ec9adc46c10fb773ac9ddfdfcfd41b6e`.
- GitHub comparison at this review:
  - Merge base with `main`: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3520 commits ahead and 0 behind that main checkpoint.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion took place.
- Files changed in this slice:
  - `resources/js/pages/workspaces/organization/edit.tsx`
  - `resources/js/pages/workspaces/settings/edit.tsx`
  - `resources/js/pages/workspaces/branding/edit.tsx`
  - `resources/js/pages/workspaces/api-tokens/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Organization editing now uses the shared validator for server-matched name, legal name, business type length/required, registration number, tax ID, email, phone, country code, address, postal code, currency and decimal precision. Existing legacy business-type values are not pre-filtered by a new client enum; backend compatibility remains authoritative. URL and timezone rules are deliberately left to the server rather than approximated. The existing `PUT /organizations/{organization}` endpoint and destructive status-change confirmation remain intact.
  - Workspace settings now validate the display name (required, 1–150 chars), associate errors with the field and focus it after client/server rejection. The existing PATCH endpoint and archive confirmation flow were not changed.
  - Brand profile text now uses shared validation for optional display name (150), slogan (180) and description (1000), matching `WorkspaceBrandController::update`. Existing brand PATCH and independent logo upload POST endpoints remain unchanged.
  - Logo upload now provides immediate client feedback for a missing file, declared MIME types outside JPEG/PNG/WebP and files larger than 5 MiB. Empty browser MIME metadata is not rejected automatically. The server remains authoritative: it checks actual file MIME/header, dimensions and byte limits, then processes/re-encodes where supported. The file input is remounted after success to clear its displayed selection.
  - API token creation now validates name (required, max 100), selected scope count (1–20) and datetime input syntax. Per-scope server errors are surfaced at the scope group. Future expiration remains checked by the backend's `after:now` rule; the client does not guess a timezone or duplicate that rule.
  - API token one-time secret display and clipboard action remain unchanged. The secret is not added to form state or client logs; the original POST endpoint and server-generated secret flow are preserved.
  - Added brand field labels, logo file validation feedback and API token field labels for Persian, English, Chinese, French and Russian.
- Source verification performed:
  - Re-read the updated organization, workspace settings, branding and API token pages, their relevant controllers/services, and the locale dictionary from GitHub.
  - Confirmed use of the shared validator, unchanged endpoints, matching common field limits, brand file client checks, preserved server image inspection/re-encoding path, preserved one-time API token secret behavior, five locale entries for the new labels/messages and no adjacent locale dictionary entries missing a comma.
  - These checks are source inspection only; they do not establish type safety, build success or browser/runtime behavior.
- Test/build status:
  - No test suite, type-check, lint, formatter, production build, migration, browser interaction, accessibility scan, security audit or CI was run. All such verification remains deferred to the final consolidated phase as requested.
- Remaining:
  - The broader organization, settings, branding and API screens still contain fixed Persian UI copy; this slice localizes validation/error labels only, not the entire page.
  - Client validation intentionally leaves URL/timezone validation and future-expiry timezone comparison to the server.
  - Other workspace forms, data import/export, full accessibility, search/navigation, collaboration, analytics, adaptive experience, and performance UX remain open. The comprehensive mission is incomplete.
- Next action: inspect data-exchange/import and workspace invitation forms against their real server rules; implement client validation/accessible feedback without altering scope checks, tenant isolation, or sensitive data handling. Keep all tests for the final phase.


---

## UX continuation checkpoint — data exchange upload, import mapping and export filters — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Implementation HEAD before this Checkpoint update: `7b5d473a8e823fa7d43afc0c413081b395f7db8d`.
- Previous Checkpoint blob read before this update: `54f0db851cb7c81130a6b4f232b691c2d4ad6dc2`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3532 commits ahead and 0 behind that main checkpoint.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/data-exchange/index.tsx`
  - `resources/js/pages/workspaces/data-exchange/import.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Import upload validates that a file is selected, is non-empty, has a CSV/TXT/XLSX extension, and is no larger than 10 MiB before submission. The client deliberately does not trust or enforce browser MIME metadata; the existing server request remains authoritative with `mimes:csv,txt,xlsx` and `max:10240`. The upload error is now associated with the file input and the submit action can show the missing-file message.
  - Import resource selection uses the shared smart-form validator. Existing upload endpoint, multipart behavior and generated idempotency key are preserved.
  - Export filters use the shared validator for required resource/format, date syntax, `to >= from`, optional status length (32), optional positive integer branch ID, search length (120) and a maximum of 40 selected columns.
  - Export controls now display field-level errors, connect messages with ARIA descriptions, validate on blur and focus the first invalid input. Changing the resource clears dependent column/branch/format validation state.
  - Empty export column selection is permitted by the server and its export service falls back to all allowed columns. The UI submit action no longer blocks that valid server behavior.
  - Import review mapping validates each adapter-required target field, and optional targets may remain unmapped. Optional empty mapping values are omitted from the submitted map so the controller’s `mapping.* required` rule is satisfied for keys actually sent; required fields are still validated client-side and rechecked by the service.
  - Duplicate policy validation is connected to the three existing server-supported values (`skip`, `update`, `reject`). The existing mapping PATCH, Dry Run preparation and separate final confirmation action remain intact.
  - Server-matched data-exchange labels and upload error messages were added for Persian, English, Chinese, French and Russian.
- Source verification:
  - Re-read the updated upload/export page, import review page, locale dictionary, DataExchangeController, DataImportService and DataExportService from GitHub.
  - Confirmed: 10 MiB/extension client checks, unchanged upload/export routes and idempotency generation, field validation parity for export limits/date ordering, required-vs-optional mapping behavior, optional mapping omission, duplicate-policy rules, unchanged final Import confirmation and five locale entries for the new labels/messages.
  - Locale dictionary scan found no adjacent entries missing a comma.
  - These are source inspections only, not test/type-check/build or runtime results.
- Test/build status:
  - No tests, type-check, lint, formatter, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run. The consolidated test/build phase remains deferred to the end as requested.
- Remaining:
  - The wider data-exchange screens still contain Persian fixed UI copy; only the field/error labels added here are localized.
  - Import file security (actual content MIME, spreadsheet dimensions, macro/formula/external-link handling) remains enforced by existing server-side inspection; no client claim replaces it.
  - The comprehensive UX mission remains incomplete; other product forms, navigation/search, collaboration, accessibility, analytics, adaptive behavior and performance tasks remain open.
- Next action: continue reviewing remaining workspace forms and operational workflows against their server-side requests, preserving tenant/branch permissions and keeping tests for the final consolidated phase.


---

## UX continuation checkpoint — cheque reminders and branch inventory transfers — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active development branch: `development`.
- Latest development HEAD observed before this documentation commit: `d706a2e990eebbba933afa2fc55575067820d7c7`.
- Previous detailed checkpoint blob: `ccb52949254dc7c1f6e4e6042b415ae0804ad732`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3544 commits ahead and 0 behind at the review point.
  - No changes were sent to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/cheques/reminders.tsx`
  - `resources/js/pages/workspaces/branches/transfers/index.tsx`
  - `resources/js/lib/locale.ts`
  - `resources/js/lib/smart-form-validation.ts`
- Delivered:
  - Cheque reminder creation now uses the shared validator for required integer cheque ID, required date and optional note up to 255 characters. The existing `POST /workspaces/{workspace}/cheque-reminders`, permission gating, and server-side cheque status/branch checks are unchanged.
  - Added cheque reminder labels for cheque/date/note to all five supported locales.
  - Branch inventory transfer draft now uses a dynamic shared validation schema for destination branch, reason, optional notes and every item row. Product/source warehouse/destination warehouse are required positive integer IDs; quantity must be positive and limited to four decimal places.
  - Each transfer item has field-level accessible validation and server-error display. Cross-field service errors for the entire item row are announced once at the row group, made focusable, and not duplicated into all four controls.
  - The transfer draft form preserves `POST /branches/{branch}/transfers`, the `canCreate` guard and regenerated idempotency key.
  - The item add control is capped at the server-supported 100 rows; the UI always retains at least one row.
  - The server continues to enforce same-tenant/workspace/organization destination branch, actor authorization on both branches, active inventory-tracked products, active source/destination warehouses assigned to the respective branches, duplicate item tuples, positive decimal quantities and the 100-row ceiling. No authorization, inventory or financial server behavior was changed.
  - Shared decimal validation now accepts leading-zero quantities while still enforcing decimal places; this keeps values such as `0004.2500` compatible with the server's digit-based quantity rule.
  - Added branch transfer form field labels for all five locales.
- Source verification:
  - Re-read the transfer page, cheque reminder page, transfer controller, transfer service, shared validator and locale dictionary from GitHub.
  - Confirmed dynamic per-item field validation and ARIA error links, one row-level generic service error, valid remove-item handler syntax, unchanged POST/idempotency flow, controller 100-row and quantity rules, service branch-scoped warehouse checks and active-product checks, five-locale new labels, and no adjacent locale entries missing commas.
  - The branch-transfer page also received the repository Oxfmt formatting commit `d706a2e990eebbba933afa2fc55575067820d7c7`; this was formatting only.
  - All verification above is source inspection. No compilation or runtime behavior is claimed.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run during this slice.
  - The requested consolidated test/build phase remains deferred to the end.
- Remaining:
  - Full five-locale translation of all transfer/cheque screen static content remains open; the new field labels and validation messages are localized.
  - The wider UX mission remains incomplete, including remaining unconverted forms, collaboration, unified search/navigation, adaptive experience, accessibility audit, product-wide localization and performance UX.
- Next action: continue auditing remaining small and high-impact workspace workflows, especially cheque entry and bank reconciliation, and migrate forms only where client rules can safely mirror server constraints. Keep tests for the final consolidated phase.


---

## UX continuation checkpoint — bank reconciliation upload and multi-allocation validation — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Implementation HEAD before this Checkpoint update: `a79ada3be38c2dad1188678d9db3d4573133d0e5`.
- Previous Checkpoint blob: `cd5e003410432600aa86e53ed22f170bc434ea95`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3557 commits ahead and 0 behind that main checkpoint.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed:
  - `resources/js/pages/workspaces/bank-reconciliation/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Bank statement upload now uses the shared validator for the active bank account ID and immediately validates presence, non-zero file size, CSV/TXT extension and 5 MiB maximum size. The authoritative server request remains unchanged (`file|max:5120|mimes:csv,txt`); CSV headers, UTF-8, row-count ceiling, duplicate fingerprints and all transaction parsing remain server-side.
  - Account and file errors are connected to the actual controls with ARIA descriptions. The upload action remains clickable while invalid so a user can see the relevant field message; it is disabled only during submission. On success, the file form state and native file input are reset.
  - Manual ledger-entry matching rejects a non-positive/non-integer ID before sending; the backend remains authoritative for entry ownership, exact account, amount, currency, date, direction and branch permissions.
  - Ignore-reason validation now renders beside each transaction and enforces the existing 5–500 character rule before the POST. The server validation and audit path are unchanged.
  - Multi-document allocation now validates each dynamic ledger-entry ID as a positive integer and each amount as positive, up to 16 integer digits and four decimal places. Per-field server/client errors are linked with unique IDs containing the transaction and row IDs.
  - Existing exact-allocation behavior remains: duplicate ledger entry IDs are disallowed, 2–20 rows are required, the sum is calculated using integer BigInt units at the account currency precision and must equal the absolute bank transaction amount exactly before submission. Backend validation and reconciliation checks remain authoritative.
  - The original upload, allocation and ignore endpoints were not changed. Bank service/controller authorization, tenant/branch scoping, account status, ledger matching and exact reconciliation logic were not altered.
  - New bank-reconciliation labels and upload/validation messages were added in Persian, English, Chinese, French and Russian. Five missing commas in adjacent cheque locale entries were also repaired.
- Source verification:
  - Re-read the bank reconciliation page, locale dictionary, shared smart-form validator, AdvancedFinancialController and FinancialDocumentService from GitHub.
  - Confirmed the 5 MiB client/server match, CSV/TXT format, upload field linkage, positive ledger ID guard, ignore-reason bounds, 2–20 allocation range, 16/4 amount limits, unique allocation IDs, BigInt exact sum, unchanged endpoints and server checks.
  - Confirmed allocation error IDs are unique across multiple transaction cards and no adjacent locale dictionary entries remain missing commas.
  - Verification was source inspection only; compilation and runtime behavior are not claimed.
- Test/build status:
  - No tests, type-check, lint, formatter, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run in this slice. The complete test/build stage remains deferred as requested.
- Remaining:
  - The bank reconciliation page still contains older Persian fixed UI copy outside the new validation labels.
  - The complete cheque-entry form and other finance/operations forms remain unaudited or not yet migrated to shared validation.
  - The broader comprehensive UX mission remains incomplete.
- Next action: continue on the cheque register's new-cheque and cheque-book forms, matching every client rule against `WorkspaceChequeController` and `ChequeManagementService`, without changing existing ledger or settlement behavior. Keep the full test/build pass for the final consolidated phase.


---

## UX continuation checkpoint — cheque book and cheque registration form feedback — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Implementation HEAD before this Checkpoint update: `08bdd51d9cc0622107cc1f99d9e6f1fe3461736f`.
- Previous Checkpoint blob: `241d95498d0cc49342843a34abefc6dbf19de1ce`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3564 commits ahead and 0 behind that main checkpoint.
  - The commit after the cheque form edits was the repository Oxfmt formatting commit `08bdd51d9cc0622107cc1f99d9e6f1fe3461736f`; its diff changed only the cheque page formatting.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in the cheque form slice:
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - The cheque-book form keeps the shared validation schema and now has `noValidate`, field-level blur validation, field-specific error messages and ARIA associations for bank account, branch, bank name, safe account reference, series and number range.
  - Client-side cheque-book constraints now match the service: `last_number >= first_number`, the range may contain at most 10,000 leaves (`last - first <= 9999`), and the safe account reference may contain no more than four ASCII digits. The backend service still performs the definitive checks, branch/account ownership checks, active-account verification, overlapping range lock/check and audit event.
  - The cheque registration form keeps its existing shared validator and POST endpoint, and now has field-level error feedback, blur validation and ARIA associations for direction, outgoing cheque book, bank account, cheque number, bank, party, amount, currency, exchange rate, issue/due dates, payable/receivable references, reference text and notes.
  - Client validation now enforces the server's date relation that due date cannot precede issue date. The cheque number and currency inputs expose their existing exact server patterns. The idempotency-key generation/reset flow is preserved.
  - Existing service-side currency policy, exchange-rate requirements, precision checks, account/branch scope, outgoing cheque-book next-number enforcement, ledger-document linkage and ledger posting were not altered.
  - Added five-locale messages for the account-reference digit ceiling and maximum cheque-book range (fa/en/zh/fr/ru).
- Source verification:
  - Re-read the cheque page, WorkspaceChequeController, ChequeManagementService and locale dictionary after the Oxfmt commit.
  - Confirmed the book and cheque form IDs, `noValidate`, field error IDs, shared validation hooks, matching 10,000-leaf and four-digit account-reference rules, due/issue date ordering, unchanged endpoints and service-side checks.
  - Confirmed no duplicate static IDs in the cheque page and no adjacent locale dictionary entries missing commas.
  - These are source inspections only; they do not prove compilation or runtime behavior.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser checks, accessibility scan, security audit or CI were run. The complete consolidated verification phase remains deferred as requested.
- Remaining:
  - The cheque page's full static UI copy is not yet localized; only the new validation messages use the five locale dictionaries.
  - Print-layout, working-calendar, cheque-holder, cheque-transition, settlement-allocation and reversal forms still need a complete parity/field-feedback audit.
  - The comprehensive UX mission remains incomplete.
- Next action: inspect cheque settlement allocation and holder-transfer forms, validate their dynamic rows and conditional transfer types against the controller/service, and preserve the existing financial document and audit flows. Keep tests and production build for the final phase.


---

## UX continuation checkpoint — cheque holder transfer and multi-document settlement forms — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD at final source review: `707831a0f7ce7dd1a9b4f5cba07986f4db568051`.
- Previous Checkpoint blob: `cd9a232b66f71125c0984e4053239202035756f7`.
- Main/development comparison:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3572 commits ahead and 0 behind at this review.
  - The newest commit was the repository Oxfmt formatting commit; it changed formatting in the cheque page only, and the validation logic remained present after re-reading.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Holder transfer now shows field-level validation for holder name, optional reference, transfer type and optional note. The name must differ from the current holder (or workspace name fallback), compared case-insensitively. The reference may contain at most four ASCII digits, matching the service's privacy rule.
  - The outgoing-cheque transfer type is still forced to `endorsement`; incoming cheques retain the allowed choice between endorsement and custody. Existing `/cheques/{id}/holder` endpoint and service audit/history update remain unchanged.
  - Multi-document cheque settlement now uses the shared validator for each dynamic row: document IDs must be positive integers and amounts must be positive numbers within the configured currency precision (up to 16 integer digits and the account's exact decimal scale).
  - Row-count validation mirrors the controller/service range of 2–20 allocations. Duplicate documents are identified and reported on the corresponding document selector; the server's `distinct` rule remains authoritative.
  - Every document and amount input has a unique, transaction-scoped ID and accessible field error. Count errors are attached to a focusable group; aggregate allocation errors are programmatically associated with the amount inputs.
  - Exact sum comparison remains in integer `BigInt` units at the actual currency precision. The submit action still requires the allocation total to equal the cheque amount exactly; no rounding or float-based financial calculation was introduced.
  - Existing `/cheques/{id}/settle-allocations` endpoint and the server service's document ownership, status, same-branch/same-currency, remaining-balance, payroll access, ledger payment, cheque status and audit checks remain untouched.
  - Added translated allocation sum and unique-document validation messages for Persian, English, Chinese, French and Russian.
- Source verification:
  - Re-read the cheque page, locale dictionary, WorkspaceChequeController and ChequeManagementService from GitHub after the Oxfmt commit.
  - Confirmed dynamic shared-validation schema, 2–20 row limits, positive IDs, decimal precision parity, unique document detection, exact BigInt sum, row-level ARIA/error wiring, summary linkage, unchanged settlement endpoint and existing server ledger/audit flow.
  - Static duplicate-ID scan and locale comma scan passed; all new locale message keys are present in five languages.
  - This was source inspection only; compilation and runtime behavior are not claimed.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run. The consolidated test/build phase remains deferred as requested.
- Remaining:
  - Reverse-settlement form, print-layout form, working-calendar settings, cheque transitions and cheque filters still need a complete server-rule and field-feedback audit.
  - The overall comprehensive UX mission remains incomplete.
- Next action: inspect the cheque reversal reason and print-layout/working-calendar forms, connect the shared validator and field errors to the existing endpoints, and preserve ledger reversal and audit behavior. Keep all tests for the final consolidated phase.


---

## UX continuation checkpoint — cheque reversal, print layout and working calendar forms — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD at review: `a2daf397e6fa716b21b1ce7da60af35caa115d2b`.
- Previous Checkpoint commit reference: `371f08ced9b39b4678c3b868974231ca7ca2da54`.
- Previous Checkpoint blob: `16f2553cc5541769f73dbe5d29d5d3d9d81c159f`.
- Main/development comparison:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3579 commits ahead and 0 behind at this review.
  - The latest branch commit is a working-calendar validation-state fix; no unrelated change was attributed to this slice.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/pages/workspaces/cheques/aging.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Cheque print-layout settings now use the shared validator for template name (required, 1–80), paper size (required and constrained to A4/A5/LETTER), optional header (180) and footer (500). Field errors are shown and associated with their controls; invalid submission focuses the first field. The existing `/cheques/print-layout` POST endpoint and the nine existing print-option booleans remain unchanged.
  - Reverse-settlement reason now uses shared validation (required, 5–500 characters), field-level error feedback and focus recovery. The existing `/cheques/{id}/reverse-settlement` endpoint is unchanged. Service checks for cleared status, branch/payroll access, payment/document consistency, idempotent reversal, balanced reversal journal entry, immutable history and audit logging were not changed.
  - Working-week calendar settings now validate a selection of 1–7 distinct weekday values. The group exposes accessible error messaging and clears stale validation errors when weekday selections change. The existing `/cheques/working-calendar` endpoint and the server's workspace-wide finance-manager authorization, transaction lock, event history and audit logging remain unchanged.
  - Calendar date overrides now validate the date, required boolean working-day status and required label (1–120). Each field has blur validation, inline errors and accessible descriptions. The existing `/cheques/working-calendar/overrides` endpoint and server's date parsing, workspace-wide access checks, replace/reactivate behavior, audit and event history remain unchanged.
  - Added five-locale labels for reversal reason, print template fields and working-calendar fields (Persian, English, Chinese, French and Russian).
- Source verification:
  - Re-read the cheque page, cheque aging page, locale dictionary, shared validator, WorkspaceChequeController and ChequeManagementService from GitHub.
  - Confirmed rule parity for print layout, reversal reason, weekday count and date-override fields; confirmed unchanged endpoints and the relevant service safeguards.
  - Confirmed all new field labels exist in five locales, no adjacent locale dictionary entries are missing commas, and the cheque page contains no duplicate static IDs.
  - These are source inspections only; no compile/runtime claim is made.
- Test/build status:
  - No automated tests, type-check, lint, formatter command, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run. The consolidated verification phase remains deferred until the final stage as requested.
- Remaining:
  - Cheque register filters, status transitions and the full audit of event-history interactions still need attention.
  - The broader comprehensive UX mission remains incomplete.
- Next action: audit cheque filters and status-transition controls against controller request rules, then continue with other remaining finance/operations forms. Keep all tests for the final consolidated phase.


---

## UX continuation checkpoint — cheque register filters and status-transition safeguards — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD before this Checkpoint update: `5d244d97ca75869e16da28941554895a70d5fc54`.
- Previous Checkpoint commit reference: `2a632350e43790e8ac04e80fda36fc8d1b02cecb`.
- Previous Checkpoint blob: `426f7cff90e952bf84cbaf4a7ca67134d12c8f97`.
- Main/development comparison:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3583 commits ahead and 0 behind at this review.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Cheque-register filters now use the shared validator for search (max 100), positive integer branch ID, direction/status strings and page size. Direction/status/branch/page-size controls remain restricted to the server-supported choices. Field errors are connected to each control and invalid filters focus the first invalid field.
  - Filter submission now uses the existing Inertia form GET against the same cheque-register route, normalizes empty optional filters to null, converts branch/page-size values to numbers, resets page to 1, and preserves state/scroll. Controller validation remains authoritative for status/direction, branch scope, pagination and per-page choices.
  - Status-transition actions now share a page-level in-flight cheque ID. While one transition request is active, all transition buttons are disabled; the state resets on request finish, preventing accidental duplicate transition submissions. The status route, submitted status value, and server-side allowed transition logic remain unchanged.
  - Added five-locale labels for search, status and page size (fa/en/zh/fr/ru).
- Source verification:
  - Re-read the current cheque register page, cheque aging page, locale dictionary, WorkspaceChequeController and ChequeManagementService.
  - Confirmed filter validator rules, same GET path, normalized payload shape, transition request guard/onFinish reset, print/reversal/calendar validations from the previous slice, unchanged server reversal/ledger logic and five-locale keys.
  - Confirmed no duplicate static IDs in the cheque page and no adjacent locale dictionary entries missing commas.
  - These are source inspections only; they do not prove compilation, browser behavior or backend execution.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run. The consolidated verification phase remains deferred until the final stage as requested.
- Remaining:
  - Cheque register's full static UI localization, some other history/print/aging table interactions, and the broader cheque module UX are not complete.
  - Other workspace finance and operations forms remain to be audited and migrated; the comprehensive UX mission remains incomplete.
- Next action: continue with high-value financial/operations forms (e.g. financial account and receivable/payable screens), checking exact request rules and preserving ledger, tenant, branch and audit behavior. Keep all tests for the final consolidated phase.


---

## UX continuation checkpoint — financial account edit validation and accessibility — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD at source review: `7e3c85a488d50c895ba8024ad477f1654e0224b4`.
- Previous Checkpoint commit reference: `ee028b1cc7290927899e26aa1f1e046dae18c7e2`.
- Previous Checkpoint blob: `f7af76900642a676331d2c7c795c8d065a044c33`.
- Main/development comparison:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3587 commits ahead and 0 behind at this review.
  - The latest commit after the financial account edit was the repository Oxfmt formatting commit; re-read the current page and confirmed the form logic remained intact.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed:
  - `resources/js/pages/workspaces/financial-accounts/index.tsx`
- Delivered:
  - The edit-account form now has its own `useSmartFormValidation` instance with the same controller rules as create/update: required account name (120), valid type, three-character currency, optional bank/institution name (120), reference hint (32), and optional positive integer branch/shared-account IDs.
  - Edit submission validates before the existing PATCH and focuses the first invalid field. Field-level errors for name, type, currency, branch, shared-account link, institution and reference are announced and connected with ARIA descriptions.
  - Changing type or currency clears an incompatible shared-account selection and its stale errors, matching the backend requirement that a linked personal account must have identical type and currency.
  - Existing locks for account type, currency and branch remain disabled when a financial account already has transactions.
  - The create form, its existing shared validator, status confirmation/processing guard, create/update/status endpoints, route throttles, tenant/branch authorization, shared-account checks and audit service flows were preserved.
- Source verification:
  - Re-read the financial account page, WorkspaceFinancialAccountController, CreateFinancialAccount, UpdateFinancialAccount and web routes from GitHub.
  - Confirmed edit schema/field feedback, exact create/update endpoints, server length/format rules, transaction-locked fields, branch authorization, shared-account compatibility, audit event calls, and all three write routes retain `throttle:20,1`.
  - Confirmed no duplicate static IDs in the financial-account page.
  - Source inspection only; no compile or runtime claim is made.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run. The consolidated test/build phase remains deferred until the final stage as requested.
- Remaining:
  - Financial receivable/payable, fixed asset, bank reconciliation and other operations forms still require a broader validation/accessibility audit.
  - Full five-locale localization of the financial account page is not complete.
  - The comprehensive UX mission remains incomplete.
- Next action: audit fixed asset and financial receivable/payable workflows against controller/service rules, prioritizing high-impact creation/update forms and preserving ledger posting, authorization and audit history. Keep all tests for the final consolidated phase.


---

## UX continuation checkpoint — fixed asset registration and management forms — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Development HEAD at source review before this Checkpoint update: `b5f87799008dd0f2b8312ac8b2160c8fef79dbd2`.
- Previous Checkpoint blob: `b474117ba20611f076fd5c611fdaed850481e4df`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3596 commits ahead and 0 behind at this review.
  - No changes were sent to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed:
  - `resources/js/pages/workspaces/fixed-assets/index.tsx`
- Delivered:
  - Fixed-asset creation now uses the shared validator for required asset code (64), name (160), category (100), optional maker/model/serial (120), acquisition date, acquisition cost, currency (3 uppercase letters), source reference (150), optional branch/custodian IDs, location (160) and notes (2000).
  - Asset code is uppercased and checked against the service's exact allowed-character pattern before the existing POST. The service remains responsible for workspace uniqueness and authoritative validation.
  - Acquisition cost uses positive/zero-capable numeric validation with a maximum of 16 integer digits and four decimal places, matching the service's strict decimal parser. Currency remains a three-letter uppercase code. Optional branch and custodian IDs accept empty values and otherwise require positive integers.
  - All creation controls now display field-level client/server errors with ARIA associations and focus recovery. The create endpoint and success reset behavior remain unchanged.
  - Asset editing now validates editable metadata with the controller's exact max lengths; field errors are connected to their respective controls.
  - Asset transfer validates optional destination branch/custodian IDs, location (160) and required reason (500), with field-level errors and focus recovery. The server still checks the actor's source/destination branch authority, valid custodian membership and disposed-asset prohibition.
  - Status transition validates the allowed next status, required reason (500) and conditional disposal date. The date must be on or after the acquisition date, matching the service. The form keeps the existing transition endpoint and status-event behavior.
  - All four asset forms use `noValidate` with explicit field-level feedback. The existing controller, routes and service authorization, tenant/workspace scoping, revision increments and registered/updated/transferred/status_changed event recording were not changed.
- Source verification:
  - Re-read the current fixed-asset page, WorkspaceFixedAssetController, WorkspaceFixedAssetService and `routes/advanced-finance.php` from GitHub.
  - Confirmed controller max-length/date/decimal rules, service asset-code regex, 16-digit/four-decimal amount parser, branch and custodian authorization, disposed-date comparison, unchanged create/update/transfer/transition routes, and event-history calls.
  - Confirmed no duplicate static IDs in the fixed-asset page.
  - These are source inspections only; compile/runtime success is not claimed.
- Test/build status:
  - No automated tests, type-check, lint, formatter command, production build, migrations, browser interaction checks, accessibility scan, security audit or CI were run. The consolidated test/build phase remains deferred until the final stage as requested.
- Remaining:
  - Fixed-asset list filters still rely on their existing server sanitization and have not been migrated to the shared validator.
  - Search/filter copy and the overall page are not fully localized across all five locales.
  - Other finance and operations workflows remain to be audited; the comprehensive UX mission is not complete.
- Next action: continue with receivables and payables, identify writable forms and exact server rules, then connect shared validation and accessible errors without altering ledger postings, permissions or audit history. Keep the full test/build phase for the end.


---

## UX continuation checkpoint — branch transfers and financial payment validation — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active development branch: `development`.
- Latest implementation HEAD before this Checkpoint documentation update: `484ecc0452957f0907c9e1a4ffb00c79bb6852ed`.
- Previous Checkpoint blob read: `d6a5c49042fc12750a916977aa4d2ce829c44112`.
- Branch relationship:
  - Merge base with `main`: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3606 commits ahead and 0 behind at this review.
  - No write was performed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `resources/js/pages/workspaces/branches/transfers/index.tsx`
  - `resources/js/pages/workspaces/financial-receivables/index.tsx`
  - `resources/js/pages/workspaces/financial-payables/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - Branch transfer draft creation validates destination branch, reason (max 2000), notes (max 5000), each product and source/destination warehouse ID, and positive quantity up to four decimal places. Dynamic row fields receive field-level validation on blur and accessible error links.
  - Client-side transfer checks now mirror the service’s 100-item ceiling and duplicate combination rule (product + source warehouse + destination warehouse). The form exposes the item count, associates row-level service errors with the row’s product control, and retains server-side tenant/workspace/branch ownership, active product/warehouse, inventory tracking and duplicate checks.
  - Reject/cancel reason prompt values above 2000 characters are rejected locally, matching the controller. Existing request/approve/reject/ship/receive/complete/cancel endpoints and workflow controls remain unchanged.
  - Receivable collection now uses shared validation for amount (positive, <= remaining, up to 4 decimals), financial account (required positive integer), conditional exchange rate (required for non-base currency, positive, up to 4 decimals) and note (max 255). Field errors are associated with their inputs; returned server errors are retained per receivable card and focus moves to the failing field.
  - Existing receivable POST endpoint and per-attempt idempotency key generator are preserved. Account branch/currency checks, posting and journal creation remain server-authoritative.
  - Payable document posting validates its conditional exchange rate and surfaces server errors by field.
  - Payable payment validates amount, account, conditional exchange rate and note with field-level feedback; server errors are retained per payable card.
  - Existing payable payment retry protections remain intact: SHA-256 payload fingerprint, per-attempt idempotency key, sessionStorage retry identity, and success cleanup are unchanged. Existing posting/payment routes and journal behavior are preserved.
  - Added financial payment field labels and branch-transfer duplicate/limit/reason messages in fa/en/zh/fr/ru.
- Source verification performed after the implementation writes:
  - Re-read branch transfer, receivables, payables, locale, smart validator, AdvancedFinancialController and FinancialDocumentService from GitHub.
  - Confirmed client validation hooks and rules, matching controller/service limits, unchanged routes and idempotency flows, field-level server error rendering, five locale entries for the new keys, and no adjacent translation entries missing a comma.
  - These are source inspections only. No compiler, test runner or browser executed.
- Test/build status:
  - No tests, type-check, lint, formatter, production build, migrations, browser checks, accessibility scan, security audit or CI were run. The consolidated verification phase remains deferred until the end as requested.
- Remaining:
  - Other finance workflows (cheques, bank reconciliation, fixed-asset filters, budgets and other ledger/operations forms) still need review for missing shared validation and localized field feedback.
  - The two financial documents pages remain only partially localized; this slice localizes field labels/errors, not all static page copy.
  - The comprehensive UX mission remains incomplete.
- Next action: continue auditing the bank-reconciliation and cheque workflows for exact request rules, adding shared validation to editable fields while preserving statement import safety, reconciliation locks, ledger postings and audit events.


---

## UX continuation checkpoint — bank reconciliation actions and cheque form audit — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation HEAD before this Checkpoint documentation update: `8067f9c57a4f553d6e8308b65c13dba806b42a6c`.
- Bank action validation implementation commit: `2667b1e08d1680549320b31c3235e95e2182b2fb`.
- A subsequent formatting-only commit (`style(frontend): apply repository Oxfmt`) touched the same bank reconciliation page. Its diff only changed line wrapping/formatting; the action validation was re-read and confirmed intact. That formatting commit is not attributed to the functional change.
- Previous Checkpoint blob read: `ebd5e0f6de1972342f7126f933751eeb70679b64`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3610 commits ahead and 0 behind at this review.
  - No writes were sent to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Functional file changed in this slice:
  - `resources/js/pages/workspaces/bank-reconciliation/index.tsx`
- Delivered:
  - Manual bank transaction-to-ledger matching now uses the shared validator for a required positive integer ledger entry ID, with focus-on-error and an associated field-level accessible message.
  - Ignoring a bank transaction now uses the shared validator for a required 5–500 character reason, with field-level feedback and accessible error association.
  - Existing match and ignore POST endpoints and request payload field names remain unchanged.
  - Automatic cheque matching remains a server-driven action; restore behavior was not changed.
  - Bank statement CSV/TXT upload and multi-document allocation forms were already connected to shared validation and were left intact. The allocation component continues exact BigInt-based sum comparison, unique document checks and 2–20 item bounds.
- Cheque workflow audit:
  - Re-read `resources/js/pages/workspaces/cheques/index.tsx` and `WorkspaceChequeController.php`.
  - The visible print-layout, cheque-book, cheque-create, holder-transfer, settlement-reversal and settlement-allocation forms already use shared validation, accessible field errors and pre-submit guards.
  - Client-side checks additionally retain cheque-book number ordering/range, account-reference digit limits, cheque number format/currency format, holder-difference/reference constraints, exact allocation sum/unique document checks and reversal reason length.
  - Transition actions use fixed allowed statuses from the UI; the controller remains authoritative for the allowed status set and optional note.
  - No cheque page/controller/service modification was made in this audit slice.
- Source verification performed:
  - Re-read bank reconciliation page, cheque page, AdvancedFinancialController and locale dictionary from GitHub after writes.
  - Confirmed the action validator is connected, ledger-entry rule is positive integer, ignore reason is 5–500 chars, automatic cheque matching/restore and multi-allocation flows remain present, and the required field/validation locale keys exist for all five locales.
  - A formatting-only change was compared separately; it preserved the functional diff.
  - These are source inspection checks only, not compiler/test/runtime results.
- Test/build status:
  - No automated tests, type-check, lint, formatter command, production build, migrations, browser checks, accessibility scan, security audit or CI were run for this functional slice. The consolidated verification phase remains deferred until the end as requested.
- Remaining:
  - Cheque working-calendar and date-override flows need a separate page-level audit.
  - Other finance workflows (fixed-asset filters, budgets and other ledger/operations forms) remain to be reviewed.
  - The comprehensive UX mission remains incomplete.
- Next action: locate and audit cheque working-calendar and override pages against their controller rules; add shared validation only where not already present, and keep schedule adjustments, audit history and server-side workspace authorization intact.


---

## UX continuation checkpoint — cheque working calendar UI and audited history — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation HEAD before this Checkpoint documentation update: `7f90d7e61dc81563f195bd4fd88724ef24070a06`.
- Previous Checkpoint blob read: `bda1ccc9cc9ea42f2858ca1b98ca2b85aca1b5fb`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3619 commits ahead and 0 behind at this review.
  - No writes were directed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `app/Services/Financial/ChequeManagementService.php`
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/lib/locale.ts`
- Delivered:
  - The existing workspace working-calendar payload is now included in the cheque index page data. It exposes the configured flag, ISO weekday numbers, active date overrides, up to 100 audit events, last-updated time and a server-derived workspace-manager capability.
  - The cheque page now displays the shared working-day policy, weekly day selection, date override creation, active override list, and recent calendar audit history.
  - Weekly working-day form uses shared validation and the existing POST `/cheques/working-calendar`; the UI offers only the seven valid ISO weekday values and requires at least one.
  - Date override form uses shared validation for valid `Y-m-d` date and label (required, max 120), and posts to the existing `/cheques/working-calendar/overrides` endpoint.
  - An override can be disabled through the existing `/cheques/working-calendar/overrides/{id}/disable` route. The existing backend records a separate event and preserves history; the UI surfaces success/failure feedback.
  - Calendar editing is displayed only when the server-derived `workingCalendar.canManage` is true (workspace finance manager with no branch-scoped restriction). Other users receive a read-only notice. Creating a date exception is only offered after the weekly calendar has been configured.
  - The initial unconfigured behavior is explained: all seven calendar days remain working days until the calendar is configured. The existing next-working-day adjustment policy is also described.
  - Calendar event names, weekdays, policy copy, form actions and feedback were translated into Persian, English, Chinese, French and Russian.
  - Existing server routes, strict manager authorization, database locks, audit event writes, date validation, and event history service were reused; no controller rule, schema or migration was changed.
- Source verification performed:
  - Re-read the cheque page, ChequeManagementService, WorkspaceChequeController and locale dictionary from GitHub after writes.
  - Confirmed the page consumes `workingCalendar` from the service payload; payload manager capability is derived server-side; event history is limited to 100; both existing POST routes and the disable route are used; forms have shared validation; initial-day and override gating are represented; button props match the actual shared Button component; and all 31 new calendar translation keys have exactly five locale entries each.
  - Locale scan found no adjacent translation entries missing a comma.
  - These are source inspection checks only, not compilation or runtime proof.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser checks, accessibility scan, security audit or CI were run for this slice. Keep the consolidated verification phase for the end as requested.
- Remaining:
  - Cheque workflow forms were audited and the main create/book/print/holder/reversal/allocation forms already had shared validation. The separate reminder form and bank reconciliation actions are also now covered.
  - Other finance workflows (fixed-asset forms, budgets, bank reconciliation filters and other ledger/operations forms) remain for review.
  - The comprehensive UX mission remains incomplete.
- Next action: continue auditing fixed assets, budgets and other workspace operational forms against their server validation rules; prioritize forms lacking shared validation, and preserve ledger posting, branch scope, audit and idempotency behavior.


---

## UX continuation checkpoint — fixed assets, budgets and cash-register smart validation — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest reviewed HEAD before this Checkpoint documentation update: `0185a0433b492f09fbf54d9d873556f8a629edcf`.
- Previous Checkpoint blob: `f18b8e7d06d94535a739528b18d6d75b1b5a34ee`.
- Main/development comparison at review:
  - Merge base: `0339f608ea3055254128e7008210a1311838a14d`.
  - `development` was 3628 commits ahead and 0 behind at this review.
  - No write was performed to `main`; no PR, merge, rebase, cherry-pick or branch deletion occurred.
- Functional files changed in this slice:
  - `resources/js/pages/workspaces/budgets/index.tsx`
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`
- The operations component received a formatting-only Oxfmt commit after the functional implementation. The latest source was reread and the implemented cash validation and permission paths remained present.
- Fixed-asset audit:
  - Re-read `resources/js/pages/workspaces/fixed-assets/index.tsx` and its controller/service.
  - The page already uses four shared validation hooks for create, update, branch transfer and status transition flows. Its validation covers the server's common length, date, decimal, status and reason constraints; the service remains authoritative for lifecycle transitions, branch scope, valuation and audit events.
  - No fixed-asset source change was needed in this slice.
- Budget form improvement:
  - Budget target amount validation now mirrors `CreateFinancialBudget` lexical limits: 16 integer digits and 4 decimal places, in addition to the existing positive minimum.
  - Duplicate submit is blocked while the Inertia form is processing.
  - Client and server errors now focus the first invalid control inside the budget creation form.
  - Existing POST route, feature-use event, successful reset, category/branch scoping and server overlap conflict handling remain unchanged.
- Cash-register operations:
  - Extended shared `Field` and `SelectField` controls with optional IDs, blur callbacks, invalid-state attributes and inline accessible error rendering. Existing consumers without these props retain their prior behavior.
  - Added one shared dynamic validator to `OperationsLivePage` for opening a cash shift, recording a cash movement, and closing an open shift:
    - Open shift: required active financial-account identifier, optional positive branch identifier, and opening amount >= 0 with at most 4 decimals.
    - Movement: required open-shift identifier, fixed direction selection, positive amount with at most 4 decimals, required three-character uppercase currency, required category ID, and optional reason up to 180 characters.
    - Close shift: per-open-shift closing amount >= 0 with at most 4 decimals.
  - Added field-level ARIA associations, first-invalid focus, server field-error recovery and client-side duplicate-submit protection.
  - Currency input is normalized to three uppercase ASCII letters before submission; fixed direction options remain the existing in/out values.
  - Generated idempotency key creation remains at submit time and the existing cash movement payload and routes are preserved.
  - Corrected the shared operation sender's permission gate to honor the server-derived `canManageFinancials` capability for the cash-register section. Inventory and general operation permission checks remain as before; the controller/service still enforce financial permission and workspace/branch constraints.
  - Existing endpoints are unchanged: open shift, cash movement and close shift remain the same POST routes. Account/branch association, unique open-shift checks, ledger posting, idempotency uniqueness, row locks and audit events remain server-authoritative.
- Source verification performed:
  - Re-read OperationsLivePage, its shared field helpers, SharedOperationsController, SharedOperationsService, operations routes, budget page and fixed-asset page from GitHub.
  - Confirmed field schemas, all three cash forms use the new validator, field-level server errors are wired, the dedicated finance permission is honored, movement idempotency key is retained, original routes and server rules remain intact, budget decimal parity/recovery is present, and fixed-assets still has four shared validation hooks.
  - The repository Oxfmt commit was reviewed separately; it changed formatting in the operations component after the feature update, and the feature source remained intact.
  - These are source inspections only; they do not prove TypeScript compilation, browser behavior or database execution.
- Test/build status:
  - No tests, type-check, lint, formatter command, production build, migrations, browser checks, accessibility scan, security audit or CI were run. The consolidated verification phase remains deferred until the end as requested.
- Remaining:
  - The operations live page is a shared component for several workflows. Only cash-register flows were migrated in this slice; the other parties, catalog, purchasing, sales, inventory and POS flows still need an audited form-by-form review.
  - Budget status transitions and fixed-asset forms retain their existing shared validation; broader filter/search and data-table accessibility checks remain open.
  - The comprehensive UX mission remains incomplete.
- Next action: continue through the remaining OperationsLivePage forms, starting with parties/catalog and then inventory/purchasing/sales/POS, matching each UI flow to its controller/service rules before introducing client validation. Preserve stock, price-list, finance, tenant/branch permissions, idempotency and audit invariants.


---

## UX continuation checkpoint — OperationsLivePage smart forms — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`; active branch: `development`.
- Latest implementation commit: `f497146a9e4cde5b71126003b72644b231fcd49f`; subsequent formatting-only commit: `c1478b378b9b276f72e0b46b0377fb523f61d3b9`.
- Mission slice baseline HEAD: `67ba494ca516f6954ea2984f253982435e748109`.
- `main` is unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion occurred.
- Functional file changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`.
- Delivered:
  - Inventory adjustment, transfer and stocktake forms use the shared validation submit path, with inline errors, recovery clearing and first-invalid focus.
  - Adjustment validation skips fields hidden by the opening-valuation and direction choices.
  - Purchase, sales and POS draft forms validate common header fields and dynamic line items, including weight-entry modes.
  - Purchase receipt inputs have dynamic field validation for quantity and weight capture, and receipt submission validates those inputs before the existing confirmation and request.
  - Receipt quantity validation caps the entered quantity at the outstanding amount.
  - Draft order weight edits use shared validation with inline field feedback and first-invalid focus.
- Existing routes, payload structure, idempotency and server-side permission, branch, quantity, weight, ledger and transactional checks remain the source of truth; this slice changed no migrations or backend route contracts.
- Verification performed: GitHub source was re-read after feature writes and Oxfmt; receipt validation was checked to execute in the purchase-receiving handler (not the return handler). These are source inspections, not compile/runtime proof.
- Tests/build/security: no local tests, type-check, lint, browser checks, accessibility audit or production build have been run. Consolidated verification remains deferred to the final stage. At last observation, GitHub Actions for the newest branch state still had test/operations jobs pending; earlier superseded runs were cancelled, and prior security-audit failures remain to be investigated. Do not report tests or security as passed.
- Remaining: audit remaining purchase/sales returns, sale posting, settlement, payments and POS finalization; then continue the other mission areas: full contextual assistance/onboarding, general drag-and-drop/layout builder, universal bulk actions, complete navigation/pinning/unified search, feature-discovery/adoption admin reports, notifications/collaboration, WCAG 2.2 AA audit, complete five-language coverage, privacy dashboard, responsive/performance checks, analytics and final regression tests.
- Next action: continue the remaining purchase/sales return and payment actions against controller validation rules, preserving confirmations, idempotency, tenant and financial permission boundaries.


---

## UX continuation checkpoint — Operations forms, returns and security dependency — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active development branch HEAD: `63314c17b91da4f71f931912a065094a24068e7e`.
- Mission baseline checked at the start of this slice: `67ba494ca516f6954ea2984f253982435e748109`.
- Main branch remains untouched at `0339f608ea3055254128e7008210a1311838a14d`. No merge, PR, rebase, cherry-pick or branch deletion was performed.
- Files changed in this slice:
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`
  - `composer.lock`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Implemented on the shared Operations live page:
  - Inventory adjustment, transfer and stocktake submission now use shared validation, inline field errors and recovery clearing. Conditional adjustment fields hidden by the opening valuation or movement direction no longer block valid submission.
  - Purchase, sales and POS draft entry validates document headers and dynamic item rows, including product, unit, quantity, price and the supported weight-entry modes. Adding/removing rows clears stale indexed errors.
  - Purchase receipt values and weight-entry fields have dynamic validation; receipt quantities are capped against the outstanding purchase quantity and validated before the receive action proceeds.
  - Draft-order weight editing is connected to shared validation and focuses the first invalid field.
  - Purchase and sales returns now have dynamic client validation for reason, return quantity, refund amount and financial account/category when a financial refund is entered. The quantity constraints use the outstanding received/sold quantity; inline errors are wired to the corresponding inputs and financial errors clear when values change.
  - Existing confirmation, request endpoints, idempotency fields and server-side permission/quantity/transaction checks were preserved; no backend route, controller, migration or database schema was modified in this slice.
- Security dependency fix:
  - Updated `laravel/fortify` in `composer.lock` from `v1.44.0` to `v1.45.0`. The existing Composer constraint already accepts this version, so `composer.json` and its lock content hash were not changed.
  - GitHub `security-audit` completed successfully on parent commit `f62cedc29b67edaaebc7c2b4310f322d4548b2ef` after the dependency update.
  - A new security-audit run for current HEAD `63314c17b91da4f71f931912a065094a24068e7e` was queued at the last check; its final result must still be confirmed.
- Verification status:
  - Source and lock-file reads verified the edited paths and Fortify version.
  - No local install, test suite, type-check, lint, browser, accessibility scan or production build was run in this slice.
  - CI for current HEAD: security-audit and frontend-format jobs queued; tests pending at the last observation. Do not report them as passed until their completed conclusions are checked.
  - Prior format jobs for intermediate SHAs may have failed or been cancelled while successive commits were applied; only current-HEAD CI is authoritative.
- Remaining mission work:
  - Finish the form-by-form audit for sale posting, settlements, payment capture, POS finalization and remaining return/payment fields.
  - Complete general drag-and-drop/layout services, bulk actions, smart navigation/search/pins, contextual assistance and onboarding coverage, Feature Discovery and per-account admin usage reports, notification/collaboration workflows, comprehensive WCAG 2.2 AA coverage, full five-language translation audit, timezone/date handling, privacy dashboard, mobile and performance/offline work, analytics privacy controls and full regression verification.
- Next action: inspect current-HEAD CI, then continue auditing POS finalization and payment/settlement forms against their server-side rules. Preserve the server as source of truth and do not merge this work.


---

## UX continuation checkpoint — POS, payments, feature adoption — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation commit: `14a351f5f18be6afc1e1a7a7f37177ceb544557a`.
- Previous mission baseline inspected before this continuation: `67ba494ca516f6954ea2984f253982435e748109`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`. No merge, PR, rebase, cherry-pick or branch deletion was performed.
- Files changed in the continuation:
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `composer.lock`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- POS and sale finalization:
  - Replaced the ineffective global draft exchange-rate input with a per-order foreign-currency exchange-rate field.
  - Added shared validation for POS financial account and per-order exchange rate, inline errors, focus, duplicate-submit protection, and a positive finite POS amount check.
  - Existing confirmation and server-side financial/stock checks are preserved.
- Cheque settlement:
  - Added confirmation before simple ledger settlement, a page-level busy guard to prevent repeated posting, disabled/loading button state, and success/error feedback.
  - The existing settlement and allocation endpoints remain unchanged.
- Store purchase payments:
  - Added shared dynamic validation per purchase for amount (positive, max remaining balance, four decimal places), financial account, expense category and note.
  - Added inline/server field errors, recovery clearing, first-invalid focus, and a confirmation before posting the ledger payment.
  - Existing idempotency key and backend request contract are preserved.
- Feature adoption and analytics:
  - Extended the structured feature catalog from 17 to 27 entries.
  - Added consent-gated, success-only feature events for eight operations actions: inventory adjustment, inventory transfer, stocktake, purchase receipt, purchase return, sales return, sale finalization and POS finalization.
  - Added success-only tracking for store purchase payment and cheque ledger settlement.
  - Event tracking remains subject to the user's analytics consent enforced by the event recorder; failed/invalid submissions are not counted as successful feature use.
  - The per-account customer profile already displays usage counts, first/last use, unregistered event keys and a clear note that “not observed” is not proof of non-use because tracking coverage is partial.
- Security dependencies:
  - `laravel/fortify` is at `v1.45.0` (from `v1.44.0`).
  - `league/commonmark` is at `2.11.1` (from `2.10.11`) to resolve the memory-exhaustion advisory.
  - No `composer.json` constraint was changed; lock content hash was retained.
- Verification:
  - Source, catalog and lock files were re-read from the development branch after the edits.
  - Earlier current-branch security audit succeeded after the two dependency upgrades on `9d0159b0829df9ea2b02a7653d843b620fecbfdc`; the security audit also succeeded on formatter commit `257300d4be93b48f62ad5597ee645ba8defbd2d1`.
  - CI for current HEAD `14a351f5f18be6afc1e1a7a7f37177ceb544557a` was not complete at checkpoint time. Frontend-format was in progress, security audit queued, tests pending. Do not report current-HEAD CI as passed.
  - No local unit, integration, type-check, lint, browser, a11y or production build was run. Consolidated verification remains outstanding.
- Remaining mission work:
  - Expand and validate feature instrumentation across the rest of Lenya; the current catalog is 27 structured capabilities, not a complete inventory of every product function.
  - Build/complete the end-user Feature Discovery Hub and per-user feature checklist based on role, plan, entitlement and consent.
  - Continue contextual help and onboarding coverage, smart navigation/search/pins, universal drag-and-drop/layout builder, bulk actions, notifications/collaboration, WCAG 2.2 AA, complete five-language translation and RTL/LTR audit, timezone/date handling, Privacy Dashboard, responsive/performance/offline improvements, analytics privacy controls and final regression.
  - Complete form-by-form audit for remaining sales payments, other payment/settlement flows, bank reconciliation and return/void actions.
- Next action: verify CI for HEAD `14a351f5f18be6afc1e1a7a7f37177ceb544557a`, then continue feature adoption coverage and the remaining navigation/discovery UX work. Keep all development on `development`; do not merge.


---

## UX continuation checkpoint — Bulk actions and adoption telemetry — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation commit: `89d93144c59bdd2f0559f18070b02d6e84e32e67`.
- Mission base checked this continuation: `ab0e77f4e99a687d7934d9340a4ad93df43833bc`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `resources/js/pages/workspaces/members/index.tsx`
  - `resources/js/pages/workspaces/branches/members/index.tsx`
  - `resources/js/pages/announcements/index.tsx`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Bulk action coverage verified:
  - Reusable selection hook, toolbar and confirmation dialog already existed.
  - Workspace Members page supports bulk member status changes and bulk invitation revocation, with a per-item result report.
  - Branch Members page supports bulk status changes with a per-item result report.
  - Announcements inbox supports selecting unread items on the current page and marking up to 50 read, with preview/confirmation.
  - Selection is scoped to eligible items, is cleared when scope/page eligibility changes, and excludes unauthorized members / owner / current user as applicable. Selection cap is 50.
  - Projects page was inspected, but its current routes do not expose a safe project bulk mutation; no speculative destructive route was invented.
- Feature adoption telemetry:
  - Catalog now has 31 structured features.
  - Added four feature keys for workspace member bulk status, invitation bulk revoke, branch member bulk status and bulk announcement mark-read.
  - All four are recorded only after successful server response. Event recorder continues to enforce analytics consent.
  - Smart command navigation already supports grouped shortcuts, contextual availability, search, pin and recent usage; no duplicate Feature Discovery page was created in this slice.
- Verification:
  - Re-read latest branch, feature catalog and affected pages after writes; verified all four new keys exist in the catalog and their success handlers call the tracking service.
  - Current HEAD CI at `89d93144c59bdd2f0559f18070b02d6e84e32e67`: format job pending, security audit queued, tests pending at last check. Earlier intermediate runs were cancelled as newer commits superseded them. Do not report current-HEAD CI as passed.
  - No local tests, typecheck, lint, browser, a11y or production build was run; comprehensive testing remains deferred to the final stage.
- Remaining:
  - Extend adoption tracking to remaining product operations and feature discovery signals without collecting private content.
  - Expand bulk actions beyond current members, branch members and announcements where the backend already has safe operations; “select all filtered results” still needs deliberate server-side semantics and authorization.
  - Complete the remaining mission work: universal drag-and-drop/layout builder, contextual help/onboarding coverage, notifications/collaboration, WCAG 2.2 AA, five-language UI coverage, date/timezone audit, Privacy Dashboard, mobile/performance/offline work, and final regression.
  - Continue auditing financial payment, settlement and bank-reconciliation forms.
- Next action: continue the remaining financial/bank-reconciliation form audit and then extend bulk-action coverage only where existing backend semantics are established. Keep changes on `development`; do not merge.


---

## UX continuation checkpoint — Bank reconciliation confirmations and i18n — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation commit: `f5202510f8d8ef376f6e23b65731ac3a05fbac54`.
- Previous checkpoint commit: `3c6291de40ab27407a3f83a67d6ad89f8127dc10`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion occurred.
- Files changed in this slice:
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `resources/js/pages/workspaces/bank-reconciliation/index.tsx`
  - `resources/js/lib/locale.ts`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Bank reconciliation:
  - Manual ledger match, settled-cheque match, ignore, restore and multi-entry allocation now ask for confirmation before posting.
  - Allocation still requires at least two unique ledger entries, valid positive decimal amounts and an exact currency-precision total equal to the bank transaction. Existing client and server checks were preserved.
  - Successful file import, ledger match, cheque match, allocation, ignore and restore actions now record success-only usage events, subject to analytics consent.
  - Added six bank-reconciliation feature keys to the platform feature catalog.
- Internationalization:
  - Added five bank-action confirmation messages to all five supported locale dictionaries: Persian, English, Chinese, French and Russian.
  - Bank confirmation controls now use the central `translate()` service instead of hard-coded Persian messages.
  - Fixed a pre-existing malformed French translation entry where `ai.requiredFieldsSummary` had lost its value and the value was orphaned below the tenant member labels.
- Feature adoption:
  - The structured platform feature catalog now contains 37 keys, including operations, store payment, cheque settlement, bulk member/invitation/announcement actions and bank reconciliation.
  - Tracking remains success-only and consent-gated; it does not record transaction descriptions, reasons, ledger contents or file contents.
- Verification:
  - Re-read current branch, bank page, locale dictionaries and feature catalog after changes.
  - Confirmed all five locale dictionaries contain the five new bank confirmation keys; confirmed bank page uses translated prompts and all six success-only tracking calls.
  - Confirmed `main` remains unchanged.
  - CI for current HEAD `f5202510f8d8ef376f6e23b65731ac3a05fbac54`: frontend-format queued, security audit queued, tests pending at last check. Security audit passed on preceding commit `0d320fdf00737d562e62487c0d17a967bdcdb42a`; this is not a pass result for current HEAD.
  - No local tests, typecheck, lint, browser, a11y or production build were run. Consolidated verification remains deferred to the final stage.
- Remaining mission work:
  - Continue payment/settlement and bank-reconciliation coverage; review imports and other financial workflows end-to-end.
  - Expand feature adoption tracking for additional product areas without collecting private user content.
  - Complete contextual assistance/onboarding, responsive and performance work, drag-and-drop/layout builder, full bulk action coverage and filtered-result selection semantics, notification/collaboration flows, WCAG 2.2 AA, five-language UI coverage, timezone/date handling, privacy dashboard and final regression.
- Next action: verify CI for `f5202510f8d8ef376f6e23b65731ac3a05fbac54`, then continue the remaining settlement and notification UX gaps. Keep all development on `development`; do not merge.


---

## UX continuation checkpoint — payments, notifications and privacy controls — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest HEAD: `d867cefc328b795f176eef61327dbdc2daa09138` (`style(frontend): apply repository Oxfmt`).
- Previous checkpoint commit: `a50956cdab1f863565b49ed3437b8df97d8f3d15`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion was performed.
- Files changed since the previous checkpoint:
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/pages/workspaces/financial-receivables/index.tsx`
  - `resources/js/pages/workspaces/financial-payables/index.tsx`
  - `resources/js/pages/settings/privacy.tsx`
  - `resources/js/pages/settings/security.tsx`
  - `resources/js/components/notification-center.tsx`
  - `resources/js/lib/locale.ts`
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Cheque settlement:
  - Multi-document settlement and settlement reversal now require explicit confirmation before posting.
  - Confirmation messages are localized for Persian, English, Chinese, French and Russian.
  - Successful multi-document settlement and reversal record success-only feature usage events; catalogue keys were added.
  - Simple settlement confirmation and success/error feedback are also localized.
  - Existing exact allocation validation (unique documents, 2–20 allocations, precise decimal total) and server validation remain intact.
- Receivables and payables:
  - Receivable payment, payable posting and payable payment now require localized confirmation before financial posting.
  - Successful actions record success-only adoption events. Existing amount/balance, currency, account/category validation, permissions and idempotency behavior remain intact.
  - Added the corresponding three catalogue entries.
- Notification Center:
  - The “mark all read” action now has a busy flag, disables repeated submissions, and records adoption only after successful server response. It reuses the existing bulk-announcement event key.
- Privacy Dashboard:
  - Added direct, localized links to Security (active sessions, password, 2FA and passkeys) and Profile (account data and deletion eligibility).
  - Private data export now asks for confirmation before navigating to the export route; server-side re-authentication remains the authority.
  - Single-session revocation and revoking all sessions now require both current-password confirmation and a separate localized action confirmation. The “all sessions” prompt explicitly states the current session will also end.
  - Historical login audit is not yet a separate view; the existing Security page shows active sessions and last-active metadata.
- Localization and structure:
  - Added five-language copy for cheque settlement, financial payment confirmations, privacy controls, session revocation and private data export.
  - Fixed malformed pre-existing AI fallback translation values in French and Russian.
  - Structural scan of locale dictionaries found no multiline translation keys left without values.
- Feature adoption catalogue: currently 42 structured feature entries, including bank reconciliation, bulk actions, cheque settlement, receivables and payables. Event recording remains consent-gated and uses success callbacks only.
- Verification:
  - Oxfmt succeeded on the current development line, producing formatter commit `d867cefc328b795f176eef61327dbdc2daa09138`. Previous formatter “failures” on `b9a709c` and `3eb7651` were push rejections after the formatting check passed, caused by concurrent updates to development; not formatter syntax failures.
  - Security audit for current HEAD `d867cefc...` succeeded.
  - Tests and operations-MySQL workflows for current HEAD were still in progress at checkpoint time; do not report them as passed. Some superseded test/settings runs were cancelled when newer commits arrived.
  - No local test suite, typecheck, lint, browser run, WCAG scan or production build was executed in this slice. The consolidated verification stage remains outstanding.
- Remaining:
  - Add a dedicated historical login-activity view only if a reliable server-side auth event source exists; active session management already exists.
  - Continue the full five-language audit on remaining pages and messages.
  - Finish broader contextual help/onboarding, responsive/performance/offline, universal drag/drop/layout builder, bulk filtered-result semantics, collaboration/approval, notification retry/activity, WCAG 2.2 AA and feature discovery coverage.
  - Complete final regression and accessibility verification after development scope is complete.
- Next action: continue reviewing the notification and collaboration workflows and close any remaining safe UX gaps; keep all changes on `development`, do not merge.


---

## UX continuation checkpoint — project approvals and review flows — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation HEAD: `8bf095ea953e404b672797701b43a2b81efe8bf4`.
- Previous checkpoint commit: `73131990eaf4040c897f9eff2a441d541b683db0`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`. No merge, PR, rebase, cherry-pick or branch deletion occurred.
- Files changed since the prior checkpoint:
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `resources/js/lib/locale.ts`
  - `resources/js/pages/workspaces/projects/show.tsx`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Project review and approvals:
  - Contract revision approval now requires explicit confirmation.
  - Project stage-weight approval requires explicit confirmation; the existing `wbs_revision_id` payload was explicitly preserved so the current controller/service contract is unchanged.
  - Progress report approval now requires explicit confirmation.
  - Progress report rejection now uses localized reason prompt and minimum-length feedback, plus confirmation showing the report and reason.
  - Valuation approval now requires explicit confirmation before posting its ledger document.
  - All five actions record feature adoption only after a successful server response.
  - Added five project review/approval feature keys to the structured catalogue.
  - Controller/service audit confirms these operations retain workspace/project scope, role authorization, DB transactions, locking and project audit/event records. No backend route or migration was changed.
- Localization:
  - Added seven project review/approval messages to each of fa/en/zh/fr/ru.
  - Existing translation dictionary structural scan previously found no orphaned multiline keys; current additions are present in all five locale dictionaries.
- Feature catalogue currently contains 47 structured entries (includes the project approval/review actions).
- Current branch verification:
  - `development` HEAD: `8bf095ea953e404b672797701b43a2b81efe8bf4`.
  - `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
  - Changed project page, locale dictionary and feature catalogue were re-read from the branch after the implementation writes.
- CI for current HEAD:
  - Security audit: **success**.
  - Frontend Oxfmt: **success** on run `50956558083`; a duplicate formatter run remained in progress at last check.
  - Full tests: **pending** on run `50956557921`.
  - The Operations MySQL workflow was still running on a superseded parent commit and is not a pass result for current HEAD.
  - No local unit/integration suite, typecheck, browser, accessibility scan or production build was executed in this slice.
- Remaining mission work:
  - Generic live presence, task assignment and ownership transfer are not evidenced as complete in the project module; no speculative backend routes/models were introduced.
  - Continue coverage for collaboration/approvals across the rest of the product, feature discovery/reporting, and remaining UX mission requirements.
  - Complete WCAG 2.2 AA, full five-language page audit, timezone/date handling, universal drag-and-drop/layout builder, offline/performance work, privacy/login activity audit and final regression suite.
- Next action: continue the notification/collaboration audit and improve any remaining safe interactions; then proceed through outstanding accessibility and responsive/performance coverage. Keep development-only and do not merge.


---

## UX continuation checkpoint — CI defect repair and announcement read interactions — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest branch HEAD observed before this checkpoint: `c7118005f8cfec1e7a26bd10122cabe43f7e5dc6`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion occurred.
- CI failures reviewed from the earlier full-suite run:
  - Dashboard layout controller required a non-empty `hidden` array, rejecting the valid empty list. Changed the validation rule from `required|array` to `present|array` so the key is mandatory while an empty list remains valid.
  - Platform Intelligence test relied on a hard-coded feature usage array index. Changed it to locate the feature by `feature_key`.
  - Privacy export test expected a personal Tenant ownership row for a user whose fixture had no personal Tenant. Explicitly provisioned one and asserted its ID; production export scope remains unchanged.
  - Tax fiscal-memory fixture created the same unique workspace profile twice. Updated the helper to reuse the already-created profile in that scenario.
  - AI request identity fixture created a tenant-scoped Workspace before setting CurrentTenant. Established tenant context before model creation.
  - Tenant audit metadata test assumed JSON object key order; changed it to compare associative metadata independent of key order.
- Announcement inbox improvements:
  - Added explicit single-flight state for mark-all and single-item read actions.
  - Added disabled/loading accessibility state, success/error feedback with live regions, and success-only feature tracking.
  - Added structured feature key `workspace.announcement.mark_read` to the catalog (current catalog count observed: 52 entries, including work from other concurrent development since the prior checkpoint).
  - Added the single-read success/error translations to all five supported locales.
  - Added a frontend contract test verifying the read handlers, tracking keys, loading states and five-locale messages.
  - Existing selected-read and notification-center mark-all behavior is preserved.
- Current verification:
  - On parent `b5747b412c5f2fe9716c06452cae5e36d983481b`, frontend Oxfmt and security audit completed successfully. Full tests and Operations MySQL runs were cancelled when newer commits superseded that SHA.
  - Current HEAD `c7118005f8cfec1e7a26bd10122cabe43f7e5dc6`: security audit in progress, Operations MySQL pending, full tests pending at last check. These are not pass results.
  - No local PHPUnit, MySQL suite, TypeScript, frontend contract, browser, accessibility scan or production build was executed in this slice.
- Remaining:
  - Review fresh CI on current HEAD and repair any remaining deterministic test failures.
  - Project accounting has no evidenced project task/assignee/comment/presence routes; do not invent unsupported APIs. Continue checking existing safe collaboration flows elsewhere.
  - Continue WCAG 2.2 AA, five-locale page coverage, date/timezone review, shared drag-and-drop/layout builder, offline/performance work and privacy UX.
  - Revisit bank reconciliation and cheque settlement UI after the consolidated CI pass.
- Next action: continue auditing existing workspace collaboration and accessibility flows, then perform the consolidated final regression. Keep work on `development`; never merge.


---

## UX continuation checkpoint — Cheque workflow and status transitions — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation and formatter commit: `d96388e581469e80f10ac4b1c6a25b2f62a4d1f8`.
- Previous checkpoint content blob inspected: `8cd2d81f221749b4668d633f6c5aa531876d8b0e`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion occurred.
- Other concurrent `development` commits were preserved. Recent concurrent work covered dashboard undo/redo keyboard scope, 24px checkbox hit targets, visible focus, and associated accessibility contracts.
- Cheque workflow coverage verified on current branch:
  - Single cheque settlement has localized confirmation, success/error feedback and success-only telemetry.
  - Multi-document cheque settlement validates 2–20 unique document IDs, positive amounts, currency precision and exact sum equal to cheque amount; it confirms before posting and records success-only telemetry.
  - Settlement reversal requires a 5–500 character reason, confirms the accounting reversal before posting, reports server field errors and records success-only telemetry.
  - Simple settlement, multi-allocation and reversal feature keys already exist in the platform feature catalog.
- Additional cheque status transition implementation in this slice:
  - Added structured feature key `workspace.cheque.status.transition` to the catalog.
  - Status transitions now require a localized confirmation showing cheque number, current status and target status.
  - Current and target cheque status labels are translated in all five supported locales; the previous hard-coded Persian-only status label map was removed.
  - Success and failure feedback is shown after the server response; successful transitions alone emit the consent-gated feature event.
  - Existing allowed-transition validation, workspace/branch scope, audit log and event history in the server service were not changed.
- Files changed directly in this slice:
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `resources/js/lib/locale.ts`
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Current catalog count observed: 54 structured features, including parallel development work; do not treat this as a complete product capability inventory.
- Verification:
  - Re-read current branch, cheque page, locale dictionaries, catalog and checkpoint.
  - Verified all five locale dictionaries contain cheque status labels, transition confirmation and success/error messages.
  - Verified the cheque page uses translated status labels, asks for confirmation, calls consent-gated tracking only in the success handler, and exposes success/error feedback.
  - CI for current HEAD `d96388e581469e80f10ac4b1c6a25b2f62a4d1f8` at checkpoint time: security audit and Operations MySQL in progress; full tests pending. No current-HEAD CI pass is claimed.
  - No local unit, integration, MySQL, TypeScript, browser, a11y or production build was run in this slice; consolidated testing remains deferred to the final stage.
- Remaining:
  - Continue auditing other cheque actions (holder transfer, calendar changes, reminders) for confirmation, inline validation, duplicate-submit protection, translated status and consent-safe analytics.
  - Continue the remaining financial workflow audit (sales payments, remaining receivable/payable flows and bank reconciliation edge cases).
  - Complete contextual onboarding, full product adoption coverage, safe bulk action coverage, responsive/performance/offline improvements, date/timezone handling, privacy dashboard, five-locale coverage and WCAG 2.2 AA.
- Next action: inspect cheque holder transfer, working calendar changes and reminder mutations; continue only on `development` and do not merge.

---

## UX continuation checkpoint — Cheque reminders, holder transfer and calendar safeguards — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation and formatter commit: `e9a13b9b9899396daf7eeccbb645fc2aa3fec6ff`.
- Previous checkpoint content blob inspected: `d29275c2cc933bb14ee54d58daf6f6fdb936289d`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase, cherry-pick or branch deletion occurred.
- Other concurrent commits were preserved, including the finance contract test for cheque status transition safeguards.
- Cheque reminders:
  - Reminder creation retains shared form validation; success/error feedback is now localized and success-only tracking was added.
  - Completing and cancelling a pending reminder now require localized confirmation; a single-flight guard prevents duplicate requests.
  - Inbox mark-read now has a single-flight guard, disabled/busy state, success/error feedback and success-only tracking.
  - Reminder statuses and interactive labels are localized in all five supported locales.
  - Added structured feature keys for reminder create, complete, cancel and read.
- Holder transfer:
  - Existing server validation and eligibility rules remain unchanged.
  - Before submission, the user now sees cheque number, current holder, destination holder and transfer type in a localized confirmation.
  - Success/error feedback is surfaced; successful transfers alone emit the consent-gated feature event.
  - Added the structured feature key `workspace.cheque.holder.transfer`.
- Working calendar:
  - Disabling a calendar override now requires confirmation that shows the exception label and date and explains the fallback to the default calendar policy.
  - Successful disable actions are tracked only after server success and only when analytics consent permits.
  - Added the structured feature key `workspace.cheque.calendar.override.disable`.
- Files changed directly in this slice:
  - `app/Support/PlatformIntelligence/PlatformFeatureCatalog.php`
  - `resources/js/lib/locale.ts`
  - `resources/js/pages/workspaces/cheques/reminders.tsx`
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Current catalog count observed: 60 structured features, including parallel development work; it is not a complete inventory of all Lenya capabilities.
- Verification:
  - Re-read current branch, reminder and cheque pages, locale dictionaries, feature catalog and checkpoint.
  - Verified five-locale confirmation/status/feedback keys for reminder and holder/calendar actions, single-flight state, success-only event keys and corresponding feature catalog entries.
  - `main` remains unchanged.
  - Frontend format passed on parent `2cd77c09b42db2908939e24f5d85e1c58ca09a47`; CI for current HEAD `e9a13b9b9899396daf7eeccbb645fc2aa3fec6ff` has security audit and Operations MySQL queued and full tests pending at checkpoint time. No current-HEAD CI pass is claimed.
  - The earlier full test and Operations MySQL runs were cancelled when newer commits superseded their SHAs; consolidated final regression remains outstanding.
  - No local PHPUnit, MySQL suite, TypeScript, browser, a11y scan or production build was run in this slice.
- Remaining:
  - Continue the remaining financial workflow audit (sales payments, remaining receivable/payable flows and bank reconciliation edge cases).
  - Continue WCAG 2.2 AA, five-locale coverage, contextual onboarding, full product adoption coverage, safe bulk action coverage, responsive/performance/offline work, date/timezone handling and privacy UX.
- Next action: review current-HEAD CI, then continue with the remaining financial payment and receivable/payable forms. Keep all work on `development`; do not merge.


---

## UX continuation checkpoint — Five-locale purchase/operations feedback — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Latest implementation commit before this checkpoint: `941985aa48ad7b8589e874d2e9a9875705f175c0`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, PR, rebase or cherry-pick was performed.
- Files changed in this slice:
  - `resources/js/lib/locale.ts`
  - `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
  - `resources/js/components/workspaces/operations/operations-live-page.tsx`
  - `tests/Frontend/Financial/payables-contract.test.mjs`
  - `tests/Frontend/SharedOperations/contract.test.mjs`
  - `docs/DEVELOPMENT_CHECKPOINT.md` (this entry)
- Internationalization:
  - Added 14 keys to each of five locale dictionaries (fa, en, zh, fr, ru): purchase payment confirmation/success/failure and 11 shared operations status/validation messages.
  - Store purchase payment now uses translated confirmation and result messages. The existing positive amount, remaining balance, account/category, server-error, CSRF, permission and idempotency behavior remains unchanged.
  - Shared operations now uses localized processing, success, validation fallback, receipt quantity, POS positive amount, purchase/sales return quantity, finance and no-items feedback.
  - Repaired locale insertion placement so the multi-line `operations.cash.result.alreadyRecorded` value remains attached to its key in every locale. Re-read all five dictionaries and verified each new key appears exactly five times.
- Contract tests:
  - Added purchase payment locale coverage to `payables-contract.test.mjs`; verifies all three payment messages exist in all five languages and the page retains confirmation and its idempotency request key.
  - Added shared operations feedback locale coverage to `SharedOperations/contract.test.mjs`; verifies all 11 keys are consumed by the Operations page, exist in all five dictionaries, and the previous hard-coded generic Persian messages are absent.
  - Repository Oxfmt produced the current formatting commit `941985aa48ad7b8589e874d2e9a9875705f175c0`.
- CI at checkpoint:
  - Dependency security audit for current HEAD `941985aa48ad7b8589e874d2e9a9875705f175c0`: success.
  - Frontend format: the Oxfmt workflow generated the current format commit; the earlier formatting push rejection was due to a concurrent branch update, then the formatter was rerun on the later HEAD.
  - Full test workflow for current HEAD: pending/starting at last check.
  - Operations MySQL for current HEAD: in progress at last check.
  - Do not claim tests or MySQL passed until completed conclusions are read.
  - No local PHPUnit, MySQL suite, TypeScript, browser, accessibility scan or production build was run in this slice.
- Previously completed work retained:
  - Contextual help content and controls are localized across five languages, RTL/LTR-aware, manually reopenable and dismissal single-flight.
  - Onboarding checklist now synchronizes refreshed server preferences while preserving the step currently being submitted.
  - POS finalization uses per-order exchange rates and validates the POS account and positive amount.
  - Cheque settlement, allocation, reversal, payment forms and bank reconciliation have confirmation and success feedback protections.
- Remaining:
  - Complete the financial workflow audit and final tests.
  - Continue WCAG 2.2 AA, responsive/performance/offline UX, universal drag-and-drop/layout builder coverage, feature discovery and adoption analytics coverage, notification/collaboration, complete five-language UI audit, date/timezone handling and Privacy Dashboard.
- Next action: inspect current-HEAD CI results, then continue accessibility and feature discovery work. Keep all work on `development`; do not merge.


---

## UX continuation checkpoint — Accessible feature adoption dates — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Base HEAD before this slice: `04fdea6535af415259ae90285947a9f98d39acf8`.
- Feature implementation commit: `e7591f193ded53cf33382875bde553c5c33c0492`.
- Assertion correction: `436b315b6fdc17c85d36e531c0fb11465435da47`; Oxfmt formatting commit: `ebcdad574c965640d7b81c750b7187c1a580c5ff`.
- `main` was re-read at `0339f608ea3055254128e7008210a1311838a14d`; no files, refs, commits, or pull requests on `main` were changed.
- Feature adoption improvements:
  - Customer 360 now displays both first and last observed use timestamps for each catalog feature; the backend already supplied these fields, so no database or telemetry schema change was needed.
  - Added an accessible table caption and explicit column scopes to the feature usage table.
  - Existing consent gate and warning that an unobserved event is not proof of non-use remain unchanged.
- Files changed:
  - `resources/js/pages/admin/intelligence/customer.tsx`
  - `tests/Frontend/PlatformIntelligence/telemetry-contract.test.mjs`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- Tests:
  - Added a frontend contract verifying both dates and accessible table structure.
  - Registered `tests/Frontend/PlatformIntelligence/telemetry-contract.test.mjs` in `npm run test:frontend:contracts` so CI executes the added assertions.
  - No local PHP, Node, browser, or build execution is available through this GitHub-only operation.
  - Exact-head GitHub Actions results must be checked before declaring this slice validated.
- Remaining:
  - Broaden event coverage to all product features using explicit catalog entries and consent-gated tracking.
  - Add appropriate account/report filters and export coverage without exposing private data.
  - Continue WCAG 2.2 AA, five-locale coverage, adaptive UX, universal drag/drop/layout, inline editing, offline recovery, privacy dashboard and final page acceptance.
- Next action: inspect exact-head CI and continue with keyboard/screen-reader review of the feature adoption experience. Stay on `development`; no merge, rebase or cherry-pick.



---

## UX continuation checkpoint — Bulk action screen-reader selection feedback — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Base before this slice: `684b189886bc7339a2df6fd6dcaaabb9fa6a1918`.
- Bulk action implementation commit: `3651e5538607c9b9ced11fee545544724f94a162`.
- Oxfmt formatting commit: `77be54fb0ef1dbf859b309f3a4e830c1cd839e7d`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase, cherry-pick or PR operation was performed.
- Bulk Actions accessibility:
  - The shared `BulkActionToolbar` selection count now exposes `role="status"`, `aria-live="polite"` and `aria-atomic="true"`, so dynamic selection changes are announced to assistive technology.
  - Existing selected-item eligibility filtering, maximum selection limit, checkbox state and action callbacks were not changed.
  - Added a frontend contract for the live status behavior and registered the existing Bulk Actions contract file in `npm run test:frontend:contracts`.
- Files changed in this slice:
  - `resources/js/components/workspaces/core/BulkActionToolbar.tsx`
  - `tests/Frontend/BulkActions/bulk-action-confirm-dialog.test.mjs`
  - `package.json`
- Verification at checkpoint time:
  - Oxfmt workflow for implementation SHA `3651e5538607c9b9ced11fee545544724f94a162` completed successfully and produced formatting commit `77be54fb0ef1dbf859b309f3a4e830c1cd839e7d`.
  - Security audit for exact HEAD `77be54fb0ef1dbf859b309f3a4e830c1cd839e7d` succeeded (run `51208204634`).
  - Operations MySQL for exact HEAD is still in progress (run `51208200023`).
  - Full tests for exact HEAD are pending (run `51208195859`); no full-suite pass is claimed yet.
  - No local PHP, Node, browser, accessibility scan or production build was run in this GitHub-only environment.
- Remaining:
  - Validate the feature adoption timestamp assertions against backend data with an integration test.
  - Continue shared keyboard alternatives, full WCAG 2.2 AA checks, feature discovery/adoption coverage, universal layout/drag-drop, inline editing, offline recovery, five-locale coverage and privacy UX.
  - Finish final exact-HEAD full test, browser, MySQL and build checks after remaining implementation work.
- Next action: inspect current CI results, then add backend coverage for per-feature first/last-use aggregation. Keep working only on `development`; leave `main` untouched and do not merge.



---

## UX continuation checkpoint — Customer 360 date verification and Feature Discovery live results — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- HEAD before this checkpoint: `f73c53020e87bcbf63d8fc08b805ce9cce496805`.
- `main` was rechecked at `0339f608ea3055254128e7008210a1311838a14d`; no files, commits, refs, PRs or workflows on `main` were changed by this work.
- Customer 360 / feature adoption:
  - Implementation commit: `dac839175a0416817e5213dccb85cb66a4a65b02`.
  - `resources/js/pages/admin/intelligence/customer.tsx` now shows first and last observed use for registered and unregistered feature keys.
  - `tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php` now creates two distinct timestamps for one feature and verifies that the API returns the actual minimum and maximum observation times; existing consent-gating assertions remain.
  - No schema or migration change was required.
- Bulk Actions accessibility:
  - Implementation commit: `3651e5538607c9b9ced11fee545544724f94a162`; formatter commit: `77be54fb0ef1dbf859b309f3a4e830c1cd839e7d`.
  - Shared toolbar selection count announces changes through a polite atomic status region. Contract is registered in `test:frontend:contracts`.
- Feature Discovery accessibility/localization:
  - Implementation commit: `3c1f658da08a1c581156d83d4ad3592b7a6df02b`.
  - `resources/js/pages/features/index.tsx` computes the number of items visible after the active search and group filter and publishes it through `role="status"`, `aria-live="polite"` and `aria-atomic="true"`.
  - Added `featureDiscovery.visibleCount` translations for fa/en/zh/fr/ru in `resources/js/lib/locale.ts`.
  - Added `tests/Frontend/DesignSystem/feature-discovery-accessibility.test.mjs` and registered it in `npm run test:frontend:contracts`.
  - Oxfmt formatter commit: `f73c53020e87bcbf63d8fc08b805ce9cce496805`; the formatter run for the Feature Discovery change completed successfully (run `51209120289`).
- Files changed across these slices:
  - `resources/js/pages/admin/intelligence/customer.tsx`
  - `tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php`
  - `tests/Frontend/PlatformIntelligence/telemetry-contract.test.mjs`
  - `resources/js/components/workspaces/core/BulkActionToolbar.tsx`
  - `tests/Frontend/BulkActions/bulk-action-confirm-dialog.test.mjs`
  - `resources/js/pages/features/index.tsx`
  - `resources/js/lib/locale.ts`
  - `tests/Frontend/DesignSystem/feature-discovery-accessibility.test.mjs`
  - `package.json`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- CI evidence and limitations:
  - Security audit for Customer 360 implementation SHA `dac839175a0416817e5213dccb85cb66a4a65b02` succeeded (run `51208487345`).
  - In the tests workflow on that SHA (run `51208487267`), the full SQLite PHPUnit suite and SQLite purchase-receipt integrity step completed successfully; SQLite workflow regression tests were still running at the last inspection. The entire workflow has not yet been claimed successful.
  - MySQL workflow for that SHA was cancelled after later pushes advanced the branch (run `51208487409`).
  - Formatter on that SHA reported all matched files correctly formatted, but its push was rejected because another contributor advanced `development` before the formatter commit could be pushed (run `51208487331`). No force push or reset was used.
  - The Feature Discovery formatter run succeeded for implementation SHA `3c1f658da08a1c581156d83d4ad3592b7a6df02b` (run `51209120289`), resulting in HEAD `f73c53020e87bcbf63d8fc08b805ce9cce496805`.
  - For the exact current Feature Discovery HEAD, tests are pending (run `51209210440`), MySQL is running (run `51209214470`), and security audit is queued (run `51209218659`). Final results are not yet known.
  - No local PHP, Node, browser, accessibility scan or production build was run from this GitHub-only environment.
- Remaining:
  - Complete exact-HEAD CI and fix verified failures.
  - Expand consent-gated feature event coverage to remaining real product actions and add account/report filters without leaking private data.
  - Continue WCAG 2.2 AA, keyboard alternatives for layout changes, universal drag/drop/layout, generic Undo/Redo, inline editing, full five-locale audit, responsive/offline recovery, Privacy Dashboard, and full-page regression acceptance.
- Next action: review current Feature Discovery CI results, then continue accessibility coverage of navigation and keyboard-based layout alternatives. Stay exclusively on `development`; leave `main` unchanged and do not merge.



---

## UX continuation checkpoint — Command Center live search feedback — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- HEAD before this checkpoint: `fff22bd6a078c7dcda3a7a1408b451df23a99b74`.
- `main` was rechecked at `0339f608ea3055254128e7008210a1311838a14d`; it was not changed.
- Command Center / Smart Navigation:
  - Implementation commit: `afdad87acade12323d167612a51cb3f512b24a3a`.
  - `resources/js/components/app-top-navigation.tsx` now counts the shortcuts matching the active search query and announces that count while the user types through an atomic polite live region.
  - Added `navigation.searchResultCount` translations for fa/en/zh/fr/ru in `resources/js/lib/locale.ts`.
  - Added assertions to `tests/Frontend/DesignSystem/ltr-navigation.test.mjs`; this existing test is part of the frontend contract suite.
  - Formatter commit: `fff22bd6a078c7dcda3a7a1408b451df23a99b74`; formatter workflow succeeded (run `51209534767`).
- Dashboard layout keyboard support was checked in the existing code and not duplicated:
  - `resources/js/components/dashboard/dashboard-layout-builder.tsx` already exposes accessible Move Up/Move Down controls, boundary disabled states, live movement feedback, and Ctrl/Cmd+Z and Shift+Z undo/redo shortcuts.
  - `tests/Frontend/Dashboard/dashboard-layout-builder.test.mjs` already asserts these keyboard alternatives and translated labels.
- Previously completed slices remain:
  - Customer 360 first/last-use display and backend MIN/MAX integration coverage: `dac839175a0416817e5213dccb85cb66a4a65b02`.
  - Shared Bulk Actions screen-reader selection status: `3651e5538607c9b9ced11fee545544724f94a162`, formatted at `77be54fb0ef1dbf859b309f3a4e830c1cd839e7d`.
  - Feature Discovery filtered count live region and five-language labels: `3c1f658da08a1c581156d83d4ad3592b7a6df02b`, formatted at `f73c53020e87bcbf63d8fc08b805ce9cce496805`.
- Files changed across these slices:
  - `resources/js/pages/admin/intelligence/customer.tsx`
  - `tests/Feature/PlatformAdmin/PlatformIntelligenceAccessTest.php`
  - `tests/Frontend/PlatformIntelligence/telemetry-contract.test.mjs`
  - `resources/js/components/workspaces/core/BulkActionToolbar.tsx`
  - `tests/Frontend/BulkActions/bulk-action-confirm-dialog.test.mjs`
  - `resources/js/pages/features/index.tsx`
  - `resources/js/lib/locale.ts`
  - `tests/Frontend/DesignSystem/feature-discovery-accessibility.test.mjs`
  - `resources/js/components/app-top-navigation.tsx`
  - `tests/Frontend/DesignSystem/ltr-navigation.test.mjs`
  - `package.json`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- CI evidence and limitations:
  - Security audit for Customer 360 SHA `dac839175a0416817e5213dccb85cb66a4a65b02` succeeded (run `51208487345`).
  - In tests workflow for that SHA, full SQLite PHPUnit and SQLite purchase-receipt integrity steps succeeded; later workflow regression test had not completed before the run was cancelled after new commits (run `51208487267`).
  - Feature Discovery formatter run succeeded (run `51209120289`); security audit for formatted SHA `f73c53020e87bcbf63d8fc08b805ce9cce496805` succeeded (run `51209218659`). Tests were still running (run `51209210440`); its quality job was in the full SQLite PHPUnit step at last inspection. MySQL was cancelled after the next push (run `51209214470`).
  - Command Center commit `afdad87acade12323d167612a51cb3f512b24a3a`: security audit succeeded (run `51209534780`); formatter succeeded and created `fff22bd6a078c7dcda3a7a1408b451df23a99b74` (run `51209534767`). Its first test run was cancelled because formatting advanced the branch (run `51209534879`); test and MySQL workflows have been queued again for the formatted HEAD (runs `51209694465` and `51209698175`). Security audit for formatted HEAD is running (run `51209701968`).
  - A separate Settings browser workflow on parallel commit `74b69673d29740974ca19c5001b5eaf5b5c3a93e` failed (run `51208603745`): the account-delete dialog remained visible and Playwright timed out waiting for `getByRole('dialog')` to become hidden after 30 seconds. This is outside the files changed in the UX slices above and requires its owner to inspect the Radix dialog close path.
  - No local PHP, Node, browser, accessibility scan or production build was run from this GitHub-only environment.
- Remaining:
  - Complete exact-HEAD CI and fix verified failures.
  - Complete Unified Search beyond shortcut navigation (users, projects, files, conversations, settings and permitted content) with permission filtering.
  - Expand consent-gated feature event coverage and admin account/report filters without exposing private data.
  - Continue WCAG 2.2 AA, universal drag/drop/layout, generic Undo/Redo, inline editing, full five-locale audit, responsive/offline recovery, Privacy Dashboard and final page regression acceptance.


---

## UX continuation checkpoint — Unified Search integration and conversation deep links — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `development`.
- Backend Unified Search commit: `89eb143db39309c5f02db250ef6b23fbab70e505`.
- Command Center integration commit: `ad7214751971b2daa375f205e2b7d9ad01578f11`.
- `main` was rechecked at `0339f608ea3055254128e7008210a1311838a14d`; no files, commits, refs, PRs or workflows on `main` were changed.
- Unified Search now combines:
  - Published public documentation from `DocsCatalog`.
  - Projects and private project file metadata through the existing project/branch authorization service.
  - Workspace members only when the actor has `members.view`.
  - Conversation titles only through the existing `ConversationAccess` actor-scoped query.
  - The endpoint is authenticated and rate-limited; file paths, storage disks and hashes are not returned.
- Command Center integration:
  - Search input requests `GET /search?q=...` after a debounce.
  - Requests are cancelled on query change or close; rendered result links are restricted to safe internal paths.
  - Results include translated type labels, loading/error/empty states, and a live result-count announcement in fa/en/zh/fr/ru.
  - Existing local navigation shortcut search remains available.
- AI conversation navigation:
  - Search results navigate to `/ai?conversation={id}`.
  - The AI page uses its existing protected `selectConversation` method to fetch the conversation; the selector remains the authorization boundary.
  - This follow-up updates the deep-link effect to observe the current Inertia page URL, so selecting a different conversation while already on the AI page is handled too.
- Backend verification added in `tests/Feature/UnifiedSearchTest.php`:
  - Requires authentication.
  - Confirms actor-visible private conversation titles do not expose another user's private conversation.
  - Covers authorized project, file and workspace member result metadata, and checks that private storage paths/disk/hash fields are absent.
- Frontend contract added in `tests/Frontend/DesignSystem/unified-search.test.mjs`, registered in `npm run test:frontend:contracts`.
- CI at initial integration HEAD:
  - Security audit succeeded for `ad7214751971b2daa375f205e2b7d9ad01578f11` (run `51211727498`).
  - Formatter failed before formatting because the new frontend contract had a malformed quote escape on its same-origin assertion (run `51211727792`). This assertion is corrected in the current follow-up.
  - Full tests were pending (run `51211727829`); MySQL was in progress (run `51211727509`) at the last inspection.
  - No local PHP, Node, browser, accessibility scan or production build was run from this GitHub-only environment.
- Remaining:
  - Re-run formatter and validate the full current SHA across tests, MySQL and security.
  - Extend search only where there is an existing authorization contract; do not index private file contents, AI message bodies or import/export payloads.
  - Continue remaining WCAG 2.2 AA, universal layout/drag-drop, generic Undo/Redo, inline editing, offline recovery, privacy dashboard and responsive/five-locale page acceptance.
- Next action: validate the corrected Unified Search commit and continue the final accessibility and responsive acceptance work. Stay exclusively on `development`; leave `main` unchanged and do not merge.




---

## Unified Search follow-up — formatter correction and active-member filtering — 2026-12-22

- Base HEAD: `96849fedbd2f5c0e3c0434fdb0b4434eb8a56b1c`; this follow-up stays on `development`.
- Formatter run `51211727792` correctly caught malformed nested quote escaping in the Unified Search frontend contract (first pass). The first correction resolved that error; the formatter then found escaped template literals in the same locale assertion block. Those assertions are now plain string concatenation to avoid nested escaping.
- Deep-link behavior in `resources/js/components/ai/assistant-chat.tsx` now reads the reactive Inertia `page.url` and re-runs when navigation changes the conversation query parameter. IDs are restricted to positive numeric values of at most 15 digits.
- Hardened `UnifiedSearchService::searchPeople()` to include only active Workspace memberships via `wherePivot('status', 'active')`; a test fixture now verifies inactive Workspace members are not returned.
- Files changed in this follow-up:
  - `tests/Frontend/DesignSystem/unified-search.test.mjs`
  - `resources/js/components/ai/assistant-chat.tsx`
  - `app/Services/Search/UnifiedSearchService.php`
  - `tests/Feature/UnifiedSearchTest.php`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- CI:
  - Security audit for base HEAD `ad7214751971b2daa375f205e2b7d9ad01578f11` succeeded (run `51211727498`).
  - Formatter on base HEAD failed on the malformed nested quote / template literal assertions (runs `51211727792` and `51212007903`); this follow-up removes those syntax errors.
  - Full tests on base HEAD were queued but cancelled on the next push (run `51211727829`); MySQL was still in progress at last observation (run `51211727509`).
  - Exact current SHA must still pass formatter, full tests, MySQL and security before validation is complete.
- Next action: confirm formatter and test results for this follow-up, then continue remaining accessibility and responsive acceptance. `main` remains unchanged; do not merge.
