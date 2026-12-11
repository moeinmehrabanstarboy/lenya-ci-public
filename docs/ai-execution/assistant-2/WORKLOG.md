# WORKLOG — دستیار دوم

این فایل تاریخچه append-only است. هر رکورد باید UTC، Code SHA، تغییرات، Deliverableهای تکمیل‌شده و NEXT_ACTION را ثبت کند.

## 2026-12-07 — ایجاد مأموریت مستقل v2
- Branch: ai-200-assistant-2-tools-forms
- Base: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- مأموریت پایدار Tools/Actions/Forms و مرزهای مالکیت ثبت شد.
- قرارداد Integration v1 و Interfaceهای مشترک در شاخه موجود است.
- پیشرفت اجرایی: 0٪.
- NEXT_ACTION: مطابق STATUS.md.

## 2026-12-07 — تکمیل بازنویسی مأموریت مستقل v2 و پروتکل Resume

- شرح وظایف ثابت در START-HERE کامل و اختصاصی این دستیار ثبت شد.
- PROMPT.md برای شروع سریع ایجاد شد و دستیار را ملزم می‌کند قبل از توسعه شرح وظایف کامل را بخواند.
- STATUS.md چک‌لیست Deliverableها، درصد واقعی و NEXT_ACTION دقیق را نگه می‌دارد.
- قرارداد INTEGRATION-CONTRACTS-v1 و Interfaceهای مشترک در هر چهار شاخه همسان ثبت شدند.
- پروتکل توقف: Commit کد، سپس Commit جداگانه STATUS و ثبت WORKLOG؛ قبل از توقف GitHub HEAD بررسی شود.
- پروتکل Resume: خواندن START-HERE/STATUS/WORKLOG، بررسی HEAD و Commitهای بعد از آخرین Code SHA، بازیابی تغییرات و ادامه دقیق از NEXT_ACTION؛ شروع از صفر ممنوع.
- استقلال: وابستگی به شاخه دیگر با Adapter و Contract test حل می‌شود؛ انتظار برای Merge ممنوع.
- وضعیت پیاده‌سازی اجرایی همچنان 0٪ است؛ فقط مأموریت و اسناد هماهنگی آماده شده‌اند.
- تست‌های امنیتی، بار و CI جامع برای QA نهایی موکول شده‌اند.
- NEXT_ACTION: مطابق STATUS.md همین شاخه.

## 2026-12-07 — Code checkpoint 0917b421bd7d75380cb3afd6d1fe413a9c772bea

- Branch: ai-200-assistant-2-tools-forms.
- Tool Registry و Schema validator محدود با fail-closed، جلوگیری از کلید تکراری، محدودیت ورودی و خروجی، عمق و اندازه JSON اضافه شد.
- Permission guard عضویت فعال Tenant/Workspace و Permissionهای اصلی Workspace را بررسی می‌کند.
- ابزار finance.report.read به Service واقعی BuildFinancialReport وصل شد؛ به دلیل نبود branch-scope کامل در Base این شاخه، نقش‌های مجاز به owner/admin محدود شدند.
- Provider، Route fragment، تست‌های Unit و مستند Tool Registry اضافه شدند.
- تست‌ها نوشته شده‌اند اما هنوز اجرا نشده‌اند؛ برای SHA این Commit هیچ Push workflow run از GitHub برگشت داده نشد.
- Deliverables پیشرفت: Registry 35٪، Read-only 20٪، Action 0٪، Approval 0٪، Idempotency 0٪، Forms 0٪، Audit integration 15٪، API/Docs/tests 20٪.
- NEXT_ACTION: Action persistence و Preview/Approval/Execute، سپس write tool محدود به سرویس CreateBranch و اتصال Form Registry.


## 2026-12-08 — تکمیل vertical slice اولیه Actions و Forms

- Code commits:
  - 15bf8927b505cc8177aa8f31dac72792f70f204d — Action persistence، encrypted payloads، scoped events و ExecutableAiToolProvider.
  - 4a984a816fb118de043536e585f76890a4c501f2 — API اجرای Write پس از Approval و workspace.branch.create متصل به CreateBranch.
  - 16a6356f00233839fb083783388cb782ac7ab679 — Form Registry، Draft رمزنگاری‌شده و endpointهای فرم.
  - 3d856a6acb822babda86d3bd636a7d2729d251b5 — نمایش اثر تغییر شعبه اصلی و تکمیل missing_fields.
  - d724930e1401a1fbd2238dc823c3301e1b369efe — تست‌های Feature و idempotency نسخه‌دار.
  - 689e4a34e9e4a0bc10f17bd65d3f82055746c5ea — نگاشت ValidationError به API envelope استاندارد 422.
  - 1387f77bfcfc60867f9c1cedb6804dad810cc6a4 — کنترل مجدد Permission در Approval و خواندن Action.
  - 5641c220a0a8ce35ad30681103a4e6e9d9e78c01 — لغو Action، کنترل نرخ Tool و اصلاح Idempotency Draft.
  - 07b79a6fc7e8a3f0b656b18e32f468f58b80c5fc — افزودن تست برای تغییر Snapshot و عدم مصرف سهمیه Preview توسط revalidation.
  - 4a7c4f164c9388d463fe09de9ae61908095694d0 — اصلاح تست rate-limit و fail-closed برای Context کنترل نرخ.

- رفتارهای اضافه‌شده:
  - Action با وضعیت pending_approval و Snapshot hash ذخیره می‌شود.
  - Approval به User/Workspace/Tool version/hash و expiry وصل است؛ بازبینی در Execute داده مؤثر را دوباره بررسی می‌کند.
  - تغییر Preview بعد از تأیید، Approval قبلی را باطل می‌کند.
  - Execute از قفل ردیف، تراکنش و idempotency استفاده می‌کند؛ نتیجه Action تکمیل‌شده در retry دوباره ساخته نمی‌شود.
  - مجوز در Approval، Find و Execute مجدداً بررسی می‌شود؛ کاربر با عضویت لغوشده نباید نتیجه یا عملیات قبلی را دریافت کند.
  - لغو Action برای وضعیت‌های مجاز افزوده شد؛ لغو تکراری idempotent است.
  - rate limit مجزای Preview و Execute از مشخصات Registry اعمال می‌شود.
  - workspace.branch.create فقط پس از Approval و از طریق سرویس واقعی CreateBranch اجرا می‌شود؛ منطق اصلی ایجاد شعبه کپی نشده است.
  - اثر demotion شعبه اصلی و اطلاعات شعبه در Preview نمایش داده می‌شود.
  - Form Registry فقط فرم‌های allowlist را ارائه می‌دهد؛ Draft با encrypted cast، فیلدهای ناقص، Validation جزئی، TTL، HMAC idempotency و Preview کار می‌کند.
  - Form preview فقط Action pending_approval می‌سازد و اجرای خودکار ندارد؛ PATCH پس از Preview ممنوع است.
  - Idempotency فرم با initial_fields_hash از تغییر داده‌های Draft جدا شده است.

- تست‌های نوشته‌شده:
  - 6 تست Unit در ToolSchemaValidatorTest.
  - 8 تست Feature در ActionLifecycleTest.
  - 4 تست Feature در FormDraftWorkflowTest.
  - مجموع: 18 تست نوشته‌شده، اجرا نشده.

- CI:
  - برای push روی شاخه هنوز workflow run قابل مشاهده نبود.
  - CI سبز اعلام نمی‌شود؛ Draft PR و تست دقیق روی MySQL 8.4/SQLite/PHP static/Security Audit لازم است.
  - Benchmark و تست ۲۰۰ کاربر فعال انجام نشده‌اند.

- وضعیت شاخه در آخرین بررسی: ai-200-assistant-2-tools-forms روی 4a7c4f164c9388d463fe09de9ae61908095694d0؛ development روی 8132e62810546ea866bd04ae9f0a5273017fde23؛ 25 ahead و 203 behind، diverged.
- هیچ Merge/Force push/Rebase به development یا main انجام نشد. هیچ شاخه دیگری تغییر نکرد.
- پیشرفت اجرایی تخمینی: 42٪؛ به دلیل فقط یک Read tool و یک فرم/Write tool، عدم اجرای تست‌ها و باقی‌ماندن CI، MySQL concurrency، گسترش پوشش ماژول‌ها و QA ظرفیت.
- NEXT_ACTION: ثبت Draft PR به development، اجرای CI واقعی و رفع خطاهای دقیق همان HEAD؛ سپس گسترش Catalog واقعی ابزارها و Forms.


## 2026-12-09 — تکمیل رفع خطاهای اختصاصی و اجرای CI دستیار دوم

- **Code HEAD:** `00d17880bc70962644ab32a8e2c12a24a0843329`
- **Dedicated Assistant 2 CI:** run `48404101003` موفق؛ 37 تست اختصاصی Unit/Feature با 130 assertion.
- **MySQL 8.4:** همان Run تعداد 947 تست موفق، 1 Skip و 7,249 assertion؛ rollback/reapply مهاجرت‌های اخیر موفق.
- **Operations/MySQL validation:** run `48404101128` موفق، 947 پاس، 1 Skip، 7,249 assertion.
- **Security:** job اختصاصی A2 موفق؛ Payment/Vandar run `48404101165` موفق.
- **Static/Frontend:** PHPStan بدون warning/lint روی 199 فایل؛ Pint روی 34 فایل؛ frontend Node tests تعداد 193 پاس؛ build انجام شد.
- **اصلاح تست Manufacturing:** Facade دیتابیس به تست import شد و BOM قبل از ایجاد Production Order به‌درستی Approve شد؛ رفتار سرویس یا Assertion حذف نشد.
- **اصلاح تست Forms:** آرایه چهارعضوی helper به‌شکل درست destructure شد؛ FormDraftWorkflowTest اکنون در CI موفق است.
- **اصلاح قرارداد DECIMAL:** مقدار planned/produced quantity در ManufacturingOrdersReadTool به رشته 4 رقم اعشار normalize می‌شود تا تفاوت SQLite و MySQL باعث تغییر قرارداد ابزار نشود. تست Manufacturing read tool نیز اکنون سبز است.
- **Full SQLite suite عمومی:** run `48404101203` شکست: 710 تست، 5,360 assertion، 5 error، 15 failure و 13 skipped. پنج Error در ProjectAccountingWorkflowTest (تکرار شناسه صورت‌وضعیت، درصد Audit مرحله پروژه، و مبلغ Release تضمین) است. 15 failure شامل 2 Financial، 10 Manufacturing و 3 Operations بوده و عمدتاً نمایش DECIMAL در SQLite را به‌صورت عدد به‌جای رشته چهاررقمی نشان می‌دهد. خطاها خارج از تست‌های اختصاصی A2 هستند و برای پذیرش کل Candidate هنوز باید ریشه‌یابی شوند.
- **PRها:** PR اصلی #84 همچنان حفظ است؛ PR #89 برای انتقال A2 به integration candidate باز است و هنوز ادغام نشده.
- **Progress:** حدود 82% آمادگی ماژول/70% یکپارچگی؛ این مرحله به‌عنوان 100% ثبت نمی‌شود تا A2 UI/API E2E و full-suite QA موفق شوند.
- **NEXT ACTION:** ادغام PR #89 فقط پس از تطبیق SHAها در Candidate؛ اجرای واقعی RAG→Chat→Citation→History/Replay و Action/Form approval در Candidate؛ سپس رفع خطاهای Full SQLite و تکرار تست.


## 2026-12-11 — ابزارهای خواندنی، API E2E و رقابت هم‌زمان Action

- **Final code head:** \`a0a56856e5444a72253a0b78781af59db0e3ccd9\`
- **Repository:** \`moeinmehrabanstarboy/lenya-ci-public\`
- **Branch:** \`ai-200-assistant-2-tools-forms\`
- **Draft PR #119:** head A2 → \`integration/lenya-ai-four-assistants-2026-12-09\`; open, unmerged.
- **Previous PRs preserved:** #84 remains Draft to development; #89 remains the earlier PR merged into the isolated candidate.
- **Branch safety:** development was observed at \`e2c9d4825e8662f03d1b7064074656503aa83258\`, main at \`e8a458e96ed9d49595469aaa0a87c5961a044729\`, and the integration candidate at \`b13adc507392a862c30462c43826ded41c9dc9b6\`. No write was performed to development or main.

### Code commits added since the earlier A2 candidate snapshot

- \`ced3f902\` — scoped inventory and tax read tools.
- \`42b18104\` — integration PR/security workflow coverage.
- \`133f5078\` and \`5b6ecdc3\` — Pint formatting and test corrections.
- \`30094751\` — payroll run status reader with PayrollAuthorization branch scope.
- \`c8cd8ab8\` — verified Composer security patches in composer.json/lock only.
- \`319a3b8c\` — authenticated HTTP API contract test, formatter target filtering and independent dependency audits.
- \`854d0053\` — Oxfmt helper formatting correction.
- \`42ca3fb0\` — independent MySQL concurrent Action execution test and worker.
- \`a0a56856\` — test database cleanup after concurrent workers.

### Additional read-only integrations

- \`store.inventory.read\` — \`store.view\`, existing SharedOperationsService, bounded inventory.
- \`operations.inventory.read\` — \`operations.view\`, same real operations service and branch scope.
- \`workspace.tax.submissions.read\` — \`tax_invoices.view\`, only status/operational metadata.
- \`workspace.payroll.runs.read\` — \`payroll.view\`, PayrollAuthorization branch scope and no compensation/employee identity output.

### E2E and concurrency

- \`ActionApiContractTest\` exercised authenticated HTTP tool/form discovery and the branch Write lifecycle at \`/api/ai/v1\`. It asserted no branch row exists before Approval and that the approved Execute completes and creates the branch.
- \`WorkspaceOperationalReadToolsTest\` covers the new inventory/tax read tools and fail-closed membership checks.
- \`ActionLifecycleConcurrencyTest\` starts two independent PHP processes with a synchronization barrier against one approved Action. Both workers returned the same completed result; one branch was created and only one start/completed event pair was written.
- The first MySQL concurrency run exposed test data leaking into later tests because the separate worker class did not explicitly truncate its DB state in tearDown. Added the same DatabaseTruncation teardown pattern used by the existing independent-process concurrency tests; the full run then passed. No assertion was weakened.

### Final CI evidence

- **Run 48710056209 — PASS** on code HEAD \`a0a56856...\`:
  - MySQL 8.4: **713 passed, 1 skipped, 5,344 assertions**; the concurrency test passed; migrations rollback/reapply passed.
  - A2 SQLite: **40 passed, 1 skipped, 165 assertions**; the MySQL-only concurrency test is the expected skip; SQLite migrations rollback/reapply passed.
  - Security: Composer audit and npm audit passed.
  - Quality: PHP/static checks, Pint, ESLint, TypeScript, Oxfmt, frontend contracts and build passed.
  - Payment: gateway test suite and formatting passed.
- **Pint run 48710056215 — PASS**; no automatic formatting commit required.

### Open gates and handoff

- Candidate-level full Core Chat/Citations/History/Replay and A4 rendered UI round-trip are not yet certified.
- Last known general full SQLite suite baseline (run 48404101203, 2026-12-09) had 5 errors and 15 failures outside A2 in Project Accounting and shared Financial/Manufacturing/Operations DECIMAL serialization; it has not been rerun on the current candidate.
- No local WAMP run, 1,000-active-user load/soak, production model benchmark, voice capacity or backup-restore drill is claimed.
- PR #119 is Draft only; no merge to integration, development or main was performed.
- **Next action:** run Candidate-level integration checks and coordinate the known cross-module SQLite failures with their owning assistants; wait for the owner’s local WAMP verification and explicit approval before any promotion.


## 2026-12-11 — Provider fail-closed hardening and current integration validation

- **Code-tested HEAD:** `1921a50176ca69026d8937e8591ead90cca305c0`
- **Draft PR:** #119 → `integration/lenya-ai-four-assistants-2026-12-09`; open, Draft, unmerged.
- **Branch comparison:** 16 commits ahead / 0 behind the integration candidate; merge base `b13adc507392a862c30462c43826ded41c9dc9b6`; 16 changed files confined to the A2 PR delta.
- **Fail-closed provider behavior:** `ActionsToolProvider::definitions()` returns no definitions without a valid trusted actor/tenant/workspace context and filters definitions through `ToolPermissionGuard`. Preview and Execute resolve the trusted context and re-check permissions. The private server registry uses the explicit internal catalog-discovery context to retain schema registration while public discovery remains permission-filtered.
- **Context source review:** HTTP actions/forms use `ActionsContextFactory` to obtain the authenticated actor and active server-side tenant/workspace. Core chat creates trusted context from the authenticated actor and authorized conversation. User-supplied message text is not used to select the permission-bearing actor or workspace.
- **Branch/data scope review:** inventory delegates to `SharedOperationsService::pageData(..., 'inventory')`; tax summaries are tenant/workspace and branch-scoped and omit taxpayer identifiers, invoice payloads, certificates and credentials; payroll summaries use `PayrollAuthorization::branchScope` and omit employee identities and compensation data.
- **Current source CI:** run `48714166868` (push) and PR merge-candidate run `48714174247` completed. A2 SQLite tests passed (40 passed, 1 MySQL-only skip, 165 assertions); quality/static/frontend/build passed; Composer/npm audits passed; Payment suite/format passed; MySQL migrations and rollback/reapply passed.
- **Full MySQL:** 1,042 passed, 1 skipped, 2 failed (7,962 assertions). Both failures are outside the A2 changed-file set:
  - `tests/Unit/Ai/AiExtensionRegistryTest.php:19` expects no Voice provider, while the combined candidate registers `LocalVoiceProvider`.
  - `tests/Feature/Ai/CoreChatApiTest.php:68` expects `tool_extensions=0`, while optional providers are registered in the candidate.
- **Coordination:** documented these two exact owner-side test expectation failures in PR #119 comment `7618212349`. A2 will not edit another assistant's test/provider registration, weaken assertions, or disable valid extensions to manufacture a green run.
- **Older full-suite run:** `48710056209` was green on older code HEAD `a0a56856...`; it is historical only and does not supersede current CI.
- **Branch safety:** no merge/rebase/force push to `development` or `main`; no branches deleted. Keep PR #119 Draft until owner-side Core/A4 tests and candidate-wide acceptance gates pass.
- **Remaining:** owner-side Core/A4 tests, full candidate SQLite baseline rerun (old 2026-12-09 baseline had 5 errors and 15 failures outside A2), Core Chat/citation/history/replay + rendered A4 UI round-trip, and owner local WAMP verification. No 1,000-user load, production model benchmark, live voice capacity or backup/restore drill is claimed.
- **Progress:** A2 module implementation 95%; current merge readiness 82%, blocked by cross-assistant contract tests and candidate/local acceptance. No 100% completion or merge-ready certification is claimed.
