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

## Monica — GitHub-style user activity calendar — 2026-12-19

- Dedicated branch: `feature/github-style-user-activity`.
- Branch creation base: `development` commit `a14407a2d27e10a62b0741a39b0893875205ca70`. Latest observed `development`: `2a1cd998d9b73cb9dd65a94399a58e061b574783`.
- Latest observed protected `main`: `0339f608ea3055254128e7008210a1311838a14d`; no commit or ref update was made on `main`.
- Current implementation HEAD before this checkpoint refresh: `7a0f84076b5cf1228c7442dffb674390199f46e7`.
- Implemented: append-only audit-to-activity projection inside the existing audit transaction; per-user timezone snapshots; unique source and SHA-256 dedupe keys; ignored non-user/system delivery events; historical backfill of successful user-attributed audit events in 500-row batches; authenticated, user-scoped calendar and daily-details endpoints; private no-store API responses; 100-event daily response cap; streak and summary calculations; Persian/RTL dashboard contribution calendar with 30/90/365-day filters, five activity levels, accessible day selection, event-type/time details, loading/error/empty states, responsive internal scrolling and reduced-motion handling.
- UI mounted after the dashboard account/plan overview and before workspace summary. No heavy dependency added.
- Migration: `database/migrations/2026_12_19_010000_create_user_activity_events_table.php`. It adds `users.activity_timezone`, creates `user_activity_events`, indexes user/date/type queries, and backfills from `audit_events` without copying metadata, amounts, subject IDs or other source payloads.
- Added tests: `tests/Feature/UserActivity/UserActivityCalendarTest.php`, `tests/Unit/UserActivity/ActivityStreakCalculatorTest.php`, and `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`; the frontend contract is registered in `package.json`.
- Implementation files changed: `AGENTS.md`, `docs/coordination/branch-governance.md`, `app/Services/Audit/RecordAuditEvent.php`, `app/Services/UserActivity/RecordUserActivityEvent.php`, `app/Services/UserActivity/ActivityStreakCalculator.php`, `app/Services/UserActivity/BuildUserActivityCalendar.php`, `app/Http/Controllers/UserActivity/UserActivityController.php`, `app/Http/Controllers/UserActivity/UpdateUserActivityTimezoneController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `database/migrations/2026_12_19_010000_create_user_activity_events_table.php`, `routes/web.php`, `resources/js/components/UserActivityCalendar.tsx`, `resources/css/user-activity-calendar.css`, `resources/js/pages/dashboard.tsx`, `package.json`, and the three tests listed above.
- Validation history: Security audit passed at earlier exact heads. MySQL 8.4 migration at `285d4392e8b8e4cb1f9a0aa1068a37795edd593d` failed before schema application because global built-in classes were imported using ineffective unqualified `use DateTimeZone;`/related statements. This has been corrected across all affected new PHP files in `6d037d153bc79760e85e890d1f2a028d45181b65` using fully qualified global class references. The run on that intermediate commit was cancelled after a later push.
- Further corrections: commit `694201e5874130bc5085387a103404aaff5e0e8b` adds private `no-store` API headers and bounds daily details; commit `becad719c87ff37340f6ce526420ae57585bee0e` preserves each historical event's recorded timezone when showing its local time; commit `fbc44860b6af1dc8a18f4fe427834f78e50ef16f` uses quartile-based intensity levels, matching GitHub's relative contribution-level model; commit `917e73cbe95d5e799d7b769b7f3622310f00ac2d` fixes frontend contract-test scoping and expected API fields; commit `480490ac5016225563a7c72fc9e93c6c0faa7f03` makes date-range day counts DST-safe and adds a Europe/Berlin transition test; commit `8a69c0b10376975e21e5aae570cf2b834ac53bb3` excludes every audited `rejected`, delivery-failed, expired or integrity-failed outcome from both live activity capture and historical backfill, with regression coverage.
- Security audit passed for exact code commit `becad719c87ff37340f6ce526420ae57585bee0e` (run `50438460654`). This is not the final exact HEAD because the quartile-level refinement followed it.
- The frontend contract test was corrected on `917e73cbe95d5e799d7b769b7f3622310f00ac2d`: the controller source is now declared inside its test scope, and the expected daily-detail fields include the stored event timezone. Security audit passed at that exact code head (run `50438733340`).
- Exact code HEAD `8a69c0b10376975e21e5aae570cf2b834ac53bb3` failed the full MySQL Laravel suite with 6 failures, 1 skipped and 1,375 passed. The failure log identified: (1) one remaining unqualified `DateTimeImmutable` in the streak calculator fallback branch; (2) one remaining unqualified `DateTimeZone::ALL_WITH_BC` in the timezone preference controller; (3) two tests expecting `private, no-store` while Laravel correctly emitted `no-store, private`. MySQL migration/backfill succeeded and rollback/reapply succeeded on that head. Its security audit passed.
- These exact failures were corrected on `29c08050888b3b37f35e1ec2a98a3a7f3c43d04a`: both built-in PHP class references are fully qualified, cache-control assertions match the emitted header ordering, and frontend contract checks guard against these namespace regressions. Later runs on this code were superseded by tenant-isolation work before their full suites completed.
- Multi-tenant isolation was added on `9c75b5fd07838c85ecf72d48f33d11f68b028e54`: activity rows now persist a `tenant_id` FK; historical backfill, idempotency keys and runtime capture include tenant identity; all three summary/streak queries and daily details are scoped to `CurrentTenant`; and a feature test exercises one user with memberships in two tenants. The controller's daily-details method now explicitly receives the active tenant context (fix on `c798e90c159bb63a9611f87ee585c49d632e6b97`). The dashboard calendar remounts on tenant switch using `tenancy.currentTenant.id` (fix on `357b12275b5886ded907bafedf32860c556d394d`).
- Code HEAD `357b12275b5886ded907bafedf32860c556d394d` validation: `operations-mysql` run `50439854803` completed successfully on MySQL 8.4. Full Laravel suite: 1,382 passed, 1 skipped, 0 failed (11,538 assertions). Migration/backfill succeeded; rollback of the latest three migrations and reapply succeeded. `security-audit` run `50439854858` completed successfully. In `tests` run `50439854812`, the full SQLite PHPUnit suite, purchase-receipt integrity tests, SQLite workflow regressions, and SQLite migration rollback/reapply all completed successfully. Frontend dependency installation and Wayfinder generation also completed. Static quality then failed only because Oxfmt required formatting in `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`; Pint reported no changed PHP file required verification, and `vp check --no-fmt` passed across 313 files. OpenAPI, frontend contracts, Vite build and loyalty regression were skipped after static quality failed. The test file formatting was corrected on `5ca9220965125f9572d215ca2a6c2fd9507d3e3a`.
- The Oxfmt issue could not be resolved by manual line wrapping alone; the exact repository config is `vite.config.ts` with `printWidth: 80`. A narrowly scoped `.github/workflows/user-activity-frontend-format.yml` was added. It only runs for `feature/github-style-user-activity` when the activity contract or that workflow changes, checks the exact branch head, runs the repository-pinned `vp fmt` and `vp fmt --check`, commits only the formatted activity contract to the same feature branch, then dispatches the full test, MySQL and security workflows. It does not write to development or main. Formatter run `50441778794` succeeded, produced code commit `d40283aaf46fc65a979e897a6b2a23dd1b9f0acf` (`style(activity): apply pinned Oxfmt formatter`), and dispatched exact-head validations.
- Code HEAD `d40283aaf46fc65a979e897a6b2a23dd1b9f0acf` completed MySQL 8.4 Migration, full Laravel suite and rollback/reapply successfully; Security Audit succeeded. Its general SQLite/Frontend workflow ran 481 frontend contracts: the three new UserActivity tests passed (dashboard mount, five-level Persian calendar, privacy), while seven failures were found elsewhere. Six are independent existing module/SPA contracts (Announcements, Plans/Subscriptions, customer plan comparison, Points retention, route-transition shell); the seventh was the dashboard’s static `is-dashboard-visible` class, introduced by this workstream's dashboard edit.
- The dashboard's WorkspaceGroup visibility behavior was reconciled in `7b5d688f7d833345b4456d9c501968437c9ab9a2`: initial page load uses IntersectionObserver, but groups recreated under active search/filter receive `is-dashboard-visible` immediately. This preserves first-load reveal while preventing filtered groups from remaining hidden. The CoreWorkspace contract was updated to assert this conditional behavior, resolving the conflict between its previous always-visible expectation and the SPA loading contract.
- The activity-only CI workflow `.github/workflows/user-activity-frontend-format.yml` performs PHP Composer install, Wayfinder generation, npm install, pinned Oxfmt + check, all three UserActivity frontend contract tests, and a real `vp build`. It was broadened in commit `d7699be7f96100cec8028f27c01d2287dcb02445` to format the three changed frontend targets (activity contract, CoreWorkspace contract and dashboard page), and then commits only their formatter output before dispatching full tests/MySQL/security workflows. Run `50443417601` passed setup, Composer, Wayfinder, npm, Oxfmt, targeted activity contracts, Vite build, formatter commit and dispatch. The Oxfmt formatter output commit is `7a0f84076b5cf1228c7442dffb674390199f46e7`; it only changed `resources/js/pages/dashboard.tsx` (15 additions, 5 deletions).
- Exact code head `1b8b1eaaadec5229b83e38835e2383e4b99efd0e` had passed the scoped activity Oxfmt/test/Vite workflow and security audit. Its general SQLite/Frontend run was pending while the prior MySQL run was cancelled after the subsequent workflow/code push. Current exact code HEAD `7a0f84076b5cf1228c7442dffb674390199f46e7`: `tests` run `50443575159` is queued; `operations-mysql` run `50443578234` is in progress at container initialization; `security-audit` run `50443580905` is in progress. The branch-scoped Oxfmt + 3 targeted activity tests + Vite build completed successfully before this formatter-output commit; the latest full CI must still confirm SQLite/Laravel, the full front-end contracts, and DB rollback/reapply.
- Full frontend contract run on code HEAD `1b8b1eaaadec5229b83e38835e2383e4b99efd0e` reported seven failures: six from independent Announcements/Plans/Subscriptions/Points/SPA contract areas and one dashboard WorkspaceGroup reveal contract. The dashboard failure is directly addressed by the conditional reveal behavior and updated CoreWorkspace contract above; verify it in the new exact-head run. Do not change unrelated modules to silence their tests as part of this mission. Prior code heads `d40283aaf46fc65a979e897a6b2a23dd1b9f0acf` and `1b8b1eaaadec5229b83e38835e2383e4b99efd0e` had successful MySQL migration/backfill, full Laravel suite and rollback/reapply; the exact last MySQL suite produced 1,382 passed, 1 skipped and 0 failed (11,538 assertions).
- Local PHP/PHPUnit/Vite execution is not available in this remote session; GitHub Actions is the validation source. The scoped activity Oxfmt, all three activity frontend contracts, and the Vite production build have passed. Earlier full MySQL and SQLite backend suites and migration rollback/reapply passed. For current HEAD, wait on runs `50443575159`, `50443578234`, and `50443580905`; inspect the dashboard/CoreWorkspace test and list any remaining unrelated suite failures accurately. Do not PR/merge.
- Next: inspect the three exact-HEAD workflow outcomes and logs; fix any reproducible issue on this feature branch; then update this checkpoint with final results. Recheck current `main` and `development` refs. Do not rebase or merge; do not open a PR unless separately requested.

## Monica — continuation: conditional workspace reveal and final CI — 2026-12-19

- Dedicated branch: `feature/github-style-user-activity`; current branch HEAD read from GitHub: `d29e32cb0a85307bde388a77fad26dfed3f65741`.
- `main` ref read at checkpoint: `0339f608ea3055254128e7008210a1311838a14d` (unchanged by this workstream). `development` ref read at checkpoint: `01e9e6c3c090559078574ef179ae4d97ea23cae8` (no direct writes by this workstream).
- The activity calendar implementation and tenant-isolation work remain on this feature branch. The branch-scoped formatter workflow was expanded to format the activity contract, CoreWorkspace contract and dashboard page with repository-pinned Oxfmt; its PHP/Wayfinder/npm setup, Oxfmt check, three activity tests and Vite production build completed successfully on the preceding exact code head.
- Dashboard WorkspaceGroup visibility was refined: initial page load uses IntersectionObserver, while groups recreated after active workspace filtering/search receive immediate visibility. The CoreWorkspace contract was updated to accept Oxfmt's wrapped JSX prop formatting.
- Most recent workflow states observed for the current branch:
  - tests: run `50444310322`, head `d29e32cb0a85307bde388a77fad26dfed3f65741`, status `in_progress`, conclusion `pending`.
  - operations-mysql: run `50444312080`, head `d29e32cb0a85307bde388a77fad26dfed3f65741`, status `in_progress`, conclusion `pending`.
  - security-audit: run `50444313750`, head `d29e32cb0a85307bde388a77fad26dfed3f65741`, status `completed`, conclusion `success`.
  - user-activity-frontend-format: run `50444218579`, head `d29e32cb0a85307bde388a77fad26dfed3f65741`, status `completed`, conclusion `success`.
- Latest observed job/step summaries: `{"tests":[{"name":"quality","status":"in_progress","conclusion":null,"steps":[{"name":"Set up job","status":"completed","conclusion":"success"},{"name":"Checkout code","status":"completed","conclusion":"success"},{"name":"Setup PHP","status":"completed","conclusion":"success"},{"name":"Setup Node","status":"completed","conclusion":"success"},{"name":"Install PHP dependencies","status":"completed","conclusion":"success"},{"name":"Prepare Laravel environment","status":"completed","conclusion":"success"},{"name":"Export runtime Laravel route inventory","status":"completed","conclusion":"success"},{"name":"Upload runtime Laravel route inventory","status":"completed","conclusion":"success"},{"name":"Validate AI load-test tooling on development","status":"completed","conclusion":"success"},{"name":"Run full SQLite PHPUnit suite","status":"completed","conclusion":"success"},{"name":"Run SQLite purchase receipt integrity tests","status":"completed","conclusion":"success"}]},{"name":"format","status":"completed","conclusion":"skipped"},{"name":"assistant4-browser","status":"completed","conclusion":"skipped"},{"name":"format-commit","status":"completed","conclusion":"skipped"},{"name":"Gated authenticated AI staging load","status":"completed","conclusion":"skipped"},{"name":"Live Qwen3.5 Persian inference and tool calls","status":"completed","conclusion":"skipped"},{"name":"Live Persian Piper and Faster-Whisper round trip","status":"completed","conclusion":"skipped"}],"operations-mysql":[{"name":"mysql","status":"in_progress","conclusion":null,"steps":[{"name":"Set up job","status":"completed","conclusion":"success"},{"name":"Initialize containers","status":"completed","conclusion":"success"},{"name":"Checkout code","status":"completed","conclusion":"success"},{"name":"Setup PHP","status":"completed","conclusion":"success"},{"name":"Install PHP application","status":"completed","conclusion":"success"},{"name":"Run migrations against MySQL 8.4","status":"completed","conclusion":"success"}]}],"security-audit":[{"name":"Dependency vulnerability audit","status":"completed","conclusion":"success","steps":[{"name":"Set up job","status":"completed","conclusion":"success"},{"name":"Checkout code","status":"completed","conclusion":"success"},{"name":"Setup PHP","status":"completed","conclusion":"success"},{"name":"Setup Node","status":"completed","conclusion":"success"},{"name":"Audit Composer dependencies","status":"completed","conclusion":"success"},{"name":"Audit npm dependencies","status":"completed","conclusion":"success"},{"name":"Post Setup Node","status":"completed","conclusion":"success"},{"name":"Post Checkout code","status":"completed","conclusion":"success"},{"name":"Complete job","status":"completed","conclusion":"success"}]}],"user-activity-frontend-format":[{"name":"format-and-validate","status":"completed","conclusion":"success","steps":[{"name":"Set up job","status":"completed","conclusion":"success"},{"name":"Checkout feature branch","status":"completed","conclusion":"success"},{"name":"Guard the assigned branch and current head","status":"completed","conclusion":"success"},{"name":"Setup PHP","status":"completed","conclusion":"success"},{"name":"Install PHP application","status":"completed","conclusion":"success"},{"name":"Generate Wayfinder TypeScript definitions","status":"completed","conclusion":"success"},{"name":"Setup Node","status":"completed","conclusion":"success"},{"name":"Install frontend dependencies","status":"completed","conclusion":"success"},{"name":"Apply pinned Oxfmt to the user activity contract","status":"completed","conclusion":"success"},{"name":"Run user activity frontend contract tests","status":"completed","conclusion":"success"},{"name":"Build frontend with Vite","status":"completed","conclusion":"success"},{"name":"Commit only the formatter output on the assigned branch","status":"completed","conclusion":"success"},{"name":"Dispatch full validation for the exact formatted branch head","status":"completed","conclusion":"success"},{"name":"Post Setup Node","status":"completed","conclusion":"success"},{"name":"Post Checkout feature branch","status":"completed","conclusion":"success"},{"name":"Complete job","status":"completed","conclusion":"success"}]}]}`.
- Earlier exact-head evidence remains: MySQL 8.4 full Laravel suite and rollback/reapply passed; SQLite suite, receipt tests, SQLite workflow regressions and SQLite migration rollback/reapply passed; the activity-specific frontend contracts, Oxfmt and Vite build passed. A prior full frontend contract run showed failures in unrelated Announcements/Plans/Subscriptions/Points/SPA tests; the dashboard WorkspaceGroup failure from the old static-visibility contract is the one addressed in this continuation. Recheck the new CoreWorkspace test and remaining full frontend contract failures before calling this workstream fully green.
- Next action: inspect the latest `tests` and MySQL run logs for the current exact code HEAD; confirm the CoreWorkspace contract passes; if only unrelated modules remain red, record their exact failure names without changing unrelated workstreams. Refresh this checkpoint after the runs complete.
- No PR, merge, rebase or write to `main` was performed. Do not PR/merge without separate explicit owner permission.

## Monica — final implementation and validation record — 2026-12-19

- Feature branch: `feature/github-style-user-activity`.
- Code commit tested by the final full workflows: `d29e32cb0a85307bde388a77fad26dfed3f65741`.
- Branch HEAD after the latest checkpoint update: `78c3993dbd958064d561df9724ba5b06bbb1a50c` (documentation-only commit after the tested code head).
- Branch was originally created from `development` commit `a14407a2d27e10a62b0741a39b0893875205ca70`; compare against that exact base reports 49 commits ahead and 0 behind.
- Latest observed `development`: `01e9e6c3c090559078574ef179ae4d97ea23cae8`. Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`. This workstream made no writes, commits, pushes, merges or rebases to `main` or `development`.
- MySQL 8.4 workflow `50444312080` on code head `d29e32cb0a85307bde388a77fad26dfed3f65741`: success. Migration and historical backfill succeeded; full Laravel suite: 1,382 passed, 1 skipped, 0 failed (11,538 assertions); latest three migrations rolled back and reapplied successfully.
- Security audit workflow `50444313750` on the same code head: success. Composer and npm dependency audits both completed successfully.
- General SQLite/Frontend workflow `50444310322` on the same code head: overall failure only at the repository-wide frontend contract step. SQLite full PHPUnit suite succeeded: 1,383 passed, 13 skipped, 0 failed (12,118 assertions). SQLite receipt integrity, workflow regression and migration rollback/reapply steps succeeded. Static quality and public OpenAPI lint succeeded.
- Repository-wide frontend contracts: 481 tests total, 475 passed, 6 failed, 0 skipped. The three Activity Calendar contracts passed (dashboard mount, five-level Persian calendar and privacy); the CoreWorkspace dashboard family-filter test passed after the conditional reveal correction. The six remaining failures are in unrelated modules and were not introduced or changed by this workstream:
  1. `announcement page payloads do not shadow the global notification prop`
  2. `published plan cards use server entitlements and the final subscription offer`
  3. `subscription owners can schedule end-of-period cancellation and resume renewal`
  4. `customer plan comparison exposes licensed modules, quotas and tax presentation`
  5. `points and evidence retention are scheduled and evidence is stored on the private local disk`
  6. `route transitions provide feedback without remounting the shared app shell`
- The broad frontend workflow skips its final Vite build when any contract fails. The branch-scoped Activity workflow `50444218579` ran the pinned Oxfmt check, all three Activity frontend contract tests and the production Vite build successfully. It also verified Composer install, Wayfinder generation and npm dependencies.
- Result: the Activity Calendar implementation, its own backend/frontend contracts, tenant isolation, MySQL and SQLite persistence/rollback checks, security audit and focused frontend production build are validated. The repository-wide frontend contract suite remains not fully green because of the six independent failures above; do not describe the whole repository suite as passing.
- Files changed for the mission: `AGENTS.md`, `.github/workflows/user-activity-frontend-format.yml`, `docs/coordination/branch-governance.md`, `docs/DEVELOPMENT_CHECKPOINT.md`, `app/Services/Audit/RecordAuditEvent.php`, `app/Services/UserActivity/RecordUserActivityEvent.php`, `app/Services/UserActivity/ActivityStreakCalculator.php`, `app/Services/UserActivity/BuildUserActivityCalendar.php`, `app/Http/Controllers/UserActivity/UserActivityController.php`, `app/Http/Controllers/UserActivity/UpdateUserActivityTimezoneController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `database/migrations/2026_12_19_010000_create_user_activity_events_table.php`, `routes/web.php`, `resources/js/components/UserActivityCalendar.tsx`, `resources/css/user-activity-calendar.css`, `resources/js/pages/dashboard.tsx`, `package.json`, `tests/Feature/UserActivity/UserActivityCalendarTest.php`, `tests/Unit/UserActivity/ActivityStreakCalculatorTest.php`, `tests/Frontend/UserActivity/activity-calendar-contract.test.mjs`, and `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`.
- No PR was opened and no merge, rebase or integration was performed. Keep the work on this feature branch until the owner explicitly requests the next integration step.


## Monica — continuation audit and branch reconciliation boundary — 2026-12-19 UTC

- Rechecked the live refs before this continuation. Feature HEAD: `69841b8a71393324c519ff3c0f7b26c7e311e23d`; implementation code head validated by CI: `d29e32cb0a85307bde388a77fad26dfed3f65741`. Latest `development`: `01e9e6c3c090559078574ef179ae4d97ea23cae8`. Latest `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Current GitHub compare `development...feature/github-style-user-activity`: diverged; feature is 50 commits ahead and 14 behind; merge base remains `a14407a2d27e10a62b0741a39b0893875205ca70`. This branch is suitable for isolated local review, but it is not currently a clean up-to-date integration candidate.
- No merge, rebase, force update, PR, or write was made to `development` or `main`. Do not reconcile the 14 newer development commits into this branch without explicit authorization; keep all further mission work on the assigned feature branch.
- Revalidated exact workflow records for implementation commit `d29e32cb0a85307bde388a77fad26dfed3f65741`: activity-specific formatter/contracts/Vite build succeeded (run `50444218579`); MySQL 8.4 migration, full Laravel suite and rollback/reapply succeeded (run `50444312080`); Composer/npm security audit succeeded (run `50444313750`). Full SQLite suite and migration rollback/reapply also succeeded in tests run `50444310322`; its only failed step was the repository-wide frontend contract suite.
- Full frontend contracts on that head: 481 total, 475 passed, 6 failed. All three Activity Calendar contracts passed, as did the corrected CoreWorkspace filter contract. The six remaining failures are the already-listed unrelated Announcements, Plans/Subscriptions, Points-retention and shared route-transition contracts; do not report the repository-wide frontend suite as green.
- Source-level continuation audit: activity capture is invoked inside the same DB transaction as its source audit event; calendar and day-detail reads scope both authenticated user and active tenant; event detail payload excludes audit IDs, subject IDs, metadata and financial values; migration backfill is chunked by 500 using the source audit ID alias. No additional application-code change was justified by this audit.
- Changed files in this continuation: `docs/DEVELOPMENT_CHECKPOINT.md` only.
- Browser/manual verification and local WAMP acceptance have not been performed in this GitHub-only session. The branch is ready for local feature review, not claimed fully validated in a real browser and not claimed merge-ready while it is 14 commits behind development.
- Next: check out `feature/github-style-user-activity` for local testing. If integration becomes necessary later, treat reconciliation with the then-current `development` as a separately authorized task. Main remains untouched; no merge.
