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

## 2026-12-11 — افزودن ابزار خواندن کارکنان شعبه در development

- Branch: `development`
- Feature commit: `6a9822341204d8e6461939d581c266fce664a653` — ثبت ابزار `workspace.branch.staff.read` و اتصال به سرویس رسمی `ManageBranchMembers::listing`.
- Test commit: `9d6f23a55b055293555d375959244803aa9d7317` — تست مالک Workspace، عضو شعبه، منع مشاهده شعبه دیگر و عدم افشای email/user_id.
- Documentation commit: `24d02bae8cb9416ddaad82784c45a8b8a0228079`.
- Follow-up commits: `ed93a4403ee80df263b92a06bb288d2d5eaab661` برای مرتب‌سازی PHPDoc و `ba05fe456f49234325aeeadec08957403ea8fa78` برای محدودسازی طول رشته‌های خروجی مطابق Schema.
- رفتار امنیتی: شناسه شعبه فقط در Tenant و Workspace معتبر resolve می‌شود؛ سرویس اصلی محدوده دسترسی مدیران و اعضای شعبه را دوباره کنترل می‌کند. خروجی حداکثر ۲۰ عضو فعال دارد و فقط name/role/status/is_default را برمی‌گرداند.
- سطح داده: ایمیل، شناسه کاربر و سایر فیلدهای تماس در DTO ابزار وجود ندارند.
- GitHub Actions برای SHA کد `ba05fe45` آغاز شده؛ CI نهایی تا اتمام runهای آخر تأییدشده محسوب نمی‌شود.
- NEXT_ACTION: تکمیل بررسی CI روی HEAD جدید توسعه‌یافته، رفع خطاهای احتمالی و سپس گسترش ابزارهای واقعی با سرویس‌های مجاز باقیمانده.

## 2026-12-11 — افزودن فرم و Action ویرایش محدود مشخصات شعبه

- Branch: `development`
- Feature commit: `1954de7153842286c349e9d26ab5a407516758ff` — تعریف Tool با سطح ریسک medium و نیازمند Approval، اتصال Preview/Execute به سرویس رسمی `UpdateBranch`.
- Form commit: `ca617841af26484c40627730ae29275273280a3b` — افزودن Form رسمی `workspace.branch.update`.
- Test commit: `fb8018378b67cbe56ca5c26dd0928bae93127b95` — آزمون چرخه فرم: عدم تغییر قبل از Approval، نمایش سه تغییر مجاز، Approval، اجرای تکرارپذیر و عدم تغییر کد/وضعیت/شعبه اصلی؛ پنهان‌سازی برای نقش فاقد مجوز.
- Documentation commits: `f02efe5da1acab2c8836d8c0ac8b04b51498c1b6`, `eb8100def060c54a4f8fedf9ed9e70378251412e`, `972ad2b51789b7a0e81d3ed018217e096d3454f0`.
- Scope restriction: فقط name/province/city؛ هیچ داده تماس، کد شعبه، تغییر وضعیت یا انتقال main-branch از مسیر AI قابل اجرا نیست.
- اجرای نهایی به ActionLifecycle و UpdateBranch service سپرده شده؛ Preview صرفاً خواندن است و Snapshot قبل از Execute دوباره اعتبارسنجی می‌شود.
- CI روی SHA کد `fb8018378b67cbe56ca5c26dd0928bae93127b95`: Security Audit سبز؛ Tests و MySQL در حال اجرا/صف.
- NEXT_ACTION: تکمیل CI و ثبت نتیجه دقیق؛ سپس ادامه گسترش Tools/Forms از سرویس‌های مجاز موجود.

## 2026-12-12 — افزودن دایرکتوری شعب Workspace و تأیید CI

- Branch: `development`
- Feature commit: `ed51af623f5df29cd511ec6eecf47952844a6b74` — ابزار Read-only با کلید `workspace.branches.read`.
- Test commit: `b96917a4ee9ebffaf943ec5aa1ef083647de0451` — جداسازی داده شعب میان دو Workspace یک Tenant، عدم افشای contact data و رد کاربر خارج از scope.
- Documentation commits: `f80146be56dde7b2c247270f50c089d552581871`, `a13d7ebb33f0b2be5402c9771ec365d050e1d992`.
- Scope: فقط Tenant/Workspace/Organization جاری و فقط `branches.view`; حداکثر ۱۰۰ شعبه و DTO بدون تلفن/ایمیل/نشانی/کدپستی.
- Verified CI on code/test SHA `b96917a4`:
  - Tests run `48933431125`: success; SQLite Full Suite, Regression, migration rollback/reapply, static quality, OpenAPI, frontend contracts/build, browser/Axe and real Action/Form E2E, live Qwen Persian + function calling + Workspace RAG/Citation/History/Replay, Piper/Whisper round-trip.
  - MySQL 8.4 run `48933431091`: success; migrations, complete Laravel suite, rollback/reapply.
  - Security Audit run `48933431107`: success.
- The following documentation checkpoint commit: `90a691dd4a0662bf863658827643a44b5221d35a`.
- Gated authenticated staging load was skipped; no production 1,000-VU capacity claim is made.
- NEXT_ACTION: connect `workspace.branches.read` with `workspace.branch.update` form UX so the model selects a branch by visible name while the server rechecks branch scope and approval Snapshot before mutation.



## 2026-12-12 — گزارش دوره‌ای پروژه و اعمال سیاست ریسک در Backend

- **Branch:** `development` — مخزن `moeinmehrabanstarboy/lenya-ci-public`.
- **Project period report:** ابزار Read-only جدید `projects.period.report.read@1.0.0` با ورودی بازه‌ی حداکثر ۳۶۶ روز، مجوزهای هم‌زمان `projects.view` و `finance.view` و DTO حداکثر ۵۰ پروژه به `ActionsToolProvider` افزوده شد. پیاده‌سازی فقط `ProjectAccountingService::periodReport` را فراخوانی می‌کند و منطق Ledger، ارز یا Branch Authorization را تکرار نمی‌کند.
- **Test:** `ProjectPeriodReportReadToolTest` مسیرهای واقعی پروژه و Ledger را در دو شعبه می‌سازد؛ عضو شعبه فقط پروژه‌ی شعبه مجاز را می‌بیند، مالک هر دو را می‌خواند، کاربر فاقد `finance.view` رد می‌شود، بازه معکوس/بیش از ۳۶۶ روز رد می‌شود و تعداد Ledger قبل/بعد از Read ثابت می‌ماند.
- **Currency correction:** اجرای اولیه‌ی تست با USD/EUR شکست خورد، چون سرویس رسمی ایجاد پروژه عمداً ارز هر پروژه را با ارز پایه Organization یکسان می‌خواهد. تست به‌جای تغییر اعتبارسنجی کسب‌وکار، ارز واقعی Organization را از DB می‌خواند؛ هر دو پروژه همان ارز را دارند و هیچ جمع پولی تجمیعی ساخته نمی‌شود. شرح ابزار و سند گزارش نیز با این invariant هماهنگ شدند.
- **Backend risk enforcement:** کلاس `ToolRiskPolicy` اضافه شد. فقط ریسک‌های `low` و `medium` از مرز Approval/Execute می‌گذرند؛ مقدار `high`، `critical`، نامعتبر یا فاقد فیلد ریسک Fail-closed است. کنترل در `ActionLifecycleService::approve/execute` و `ToolRegistry::execute` انجام می‌شود، بنابراین مسیر مستقیم API یا Registry نمی‌تواند محدودیت UI را دور بزند. Preview همچنان برای نمایش اثر عمل پرریسک ممکن است؛ اجرا تا زمان عرضه‌ی step-up authorization مجاز نیست.
- **Security tests:** تست‌های جدید Approval پرریسک از Backend، فراخوانی مستقیم Registry، رکوردی که وضعیت Approved آن از قبل ذخیره شده و تعریف Tool بدون risk را پوشش می‌دهند. Writeهای کم/متوسط قبلی حفظ شده‌اند.
- **Forms documentation:** جدول `FORM-REGISTRY-v1.md` با سه فرم واقعی `projects.project.create`، `workspace.branch.create` و `workspace.branch.update` هماهنگ شد. فیلدهای فرم ویرایش شعبه اکنون `branch_name` و `branch_code` (در صورت ابهام نام) را توصیف می‌کنند؛ هیچ فرم اجرایی حذف نشد.
- **Important commits:** ابزار و تست پروژه: `9abd90d60e69a578c58ca29895715a9aa05491d7`, `19c51bdc4af6ad7db7346af8d67867d82646ba97`; contract/doc: `a83436442df1f6e85c060b07e1faf3059549afa6`, `2560cf65c3eafe4b4d102e9532a296d86db19523`, `37981e9d2ec66a99ea3d38d6e5c808adbfa4252c`; test fixture correction: `453f3598783d793e6899cba69043e4076a212635`; tool description invariant: `8b6043c4e888f6bc89482be35460840582345028`. Risk policy, lifecycle/registry enforcement, security tests and related documentation are present on the same development history.
- **SQLite and quality CI:** run `48935620386`, quality job `150508138664`, passed on behavior-equivalent SHA `453f3598783d793e6899cba69043e4076a212635`: full SQLite suite **1,138 tests / 9,408 assertions / 13 skipped / 0 failures**; SQLite regression tests; migration rollback/reapply; static quality; OpenAPI lint; frontend contract tests; frontend build; loyalty regression all passed.
- **Security Audit:** run `48935264409` passed on SHA `8601610892612263e108dbe1152f2eda011608a5`, after backend risk enforcement was included.
- **Not yet green on the latest feature set:** the MySQL 8.4 run `48935620384` was cancelled during final rollback/reapply after a later push; live Qwen, Browser/Axe and Piper/Whisper jobs in `48935620386` were also cancelled by later pushes. They must be retried on the tested feature SHA. The old MySQL failure was the now-corrected USD/EUR fixture; do not report MySQL post-fix as passed until a full rerun succeeds.
- **Capacity:** gated authenticated staging load was skipped; no production 1,000-VU claim. `periodReport` materializes all grouped project rows before provider DTO truncation, so performance at very large Workspace scale remains to measure.
- **Progress:** A2 module readiness estimated at **88%**, integration acceptance at **82%**. The estimates exclude the still-pending MySQL/live/browser reruns, complete step-up auth for High/Critical, further vertical/service catalog coverage and real authenticated capacity measurement.
- **Main safety:** `main` remains at `e8a458e96ed9d49595469aaa0a87c5961a044729`; no merge, rebase or force-push to main and no branch/PR deletion.
- **Checkpoint:** `STATUS.md` refreshed for this phase in commit `fbd272004aae7c0baa72dec5467ee66b08752f7f`. Historical entries in this WORKLOG are retained; this entry is append-only.
- **NEXT_ACTION:** retry the cancelled Qwen Persian, Browser/Axe, Piper/Whisper, MySQL 8.4 and Security jobs on the tested code SHA; inspect MySQL rollback/reapply; then continue only with additional non-duplicative, permission-backed Tool/Form paths.


## Assistant 2 UX — operational payment and report tours — 2026-12-26

- Code/test SHA: `a4f5f5606c93c4de485569af64d9908b5b9112a5`.
- The existing Store purchase payment page now has three route-specific contextual targets: overview, eligible order list (including an empty-state target), and payment entry form.
- The shared OperationalReportsPage now uses an opt-in vertical context. Store, Restaurant, Gaming and Hospitality report wrappers opt into distinct overview/filter/results targets; other uses of the shared report component remain unaffected.
- Contextual guide resolution now recognizes the report subroutes for Restaurant, Gaming and Hospitality rather than falling back to the generic workspace guide.
- Frontend contract coverage validates the real Laravel GET/POST payment endpoints, four branch/workspace report GET endpoints, article and guide resolution, wrapper-specific live target wiring, and negative nested export/payment routes.
- No payment ledger, business operations, database, permissions or persistence logic was changed.
- Formatter, frontend contracts/build, SQLite, MySQL 8.4, migration rollback/reapply, Security Audit and browser/Axe are still pending on the final code/test SHA; results from superseded/cancelled SHAs are not claimed.
- Changed code/test files are recorded in `COMPREHENSIVE-UX-ROADMAP.md`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No PR/merge/rebase/force-push.
- NEXT_ACTION: verify exact-head CI, then continue UX coverage for remaining operation subpages and permission-backed in-form guidance.


## Assistant 2 UX — permission-aware Procurement guide — 2026-12-26

- Implemented and committed on `development`; exact code/test SHA: `2001239527e7f0b1dd4029829274b623ed07435e`.
- New contextual guide ID `procurement` is registered in the UserPreferenceService allow-list and resolved before the general operations guide.
- Added four route-specific targets: overview, create-request action, request form and requests list.
- The four-step guide respects the page's `permissions.canRequest`: users without request permission receive only overview and request-list steps, so the tour never directs them toward an unavailable action.
- Added complete Persian, English, Chinese, French and Russian strings for the new guide.
- Expanded frontend tests for guide registration, route resolution, target wiring, permission-aware step counts and locale completeness.
- No procurement workflow, approval, budget, supplier-award, purchase conversion or authorization behavior changed.
- Exact code/test SHA CI: formatter **passed**, security audit **passed**, general tests **pending**, MySQL 8.4 **in progress** at documentation time. No full suite or build acceptance is claimed.
- Changed files: UserPreferenceService, procurement page, contextual article routes, contextual guide routes, ContextualHelp, locale catalogue and contextual-help frontend tests. The prior Store payments/reports work remains documented in the roadmap.
- Local WAMP and browser/mobile/keyboard/screen-reader/Axe acceptance remain outstanding.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR/merge/rebase/force-push.
- NEXT_ACTION: check exact SHA test/MySQL outcomes and continue the remaining operational subpages plus in-form contextual assistance.


## Assistant 2 UX — Store catalog Spotlight regression correction — 2026-12-26

- Active branch: `development`. Base HEAD: `9ecb3524429eb27f8c1d07bc9c8f6eaaef0c6921`; the protected `main` branch was not inspected or modified during this slice.
- Exact-head CI run `51983927616` completed backend/quality work but failed one frontend contract: 735/736 passed. The failure was a contradictory test assertion at `contextual-help.test.mjs:2235`.
- The same contract already listed `/workspaces/{workspace}/store/products` as a positive Spotlight case, and the live page alias resolves to `OperationsLivePage section="catalog"`; its three expected `operations-catalog-*` targets are registered and rendered. A later negative assertion incorrectly expected `null`.
- Corrected the contract to assert the separate Store landing targets, the exact catalog targets for the product directory, and no inherited catalog Spotlight on a nested product route. No production UI or business behavior changed.
- Files changed: `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Before this correction, exact-head Security Audit `51983932512` passed and MySQL 8.4 `51983930001` passed. The frontend contract job in Tests run `51983927616` failed only on the stale Spotlight expectation; browser/voice stages were skipped after the quality failure. The corrected HEAD must rerun the complete workflow; no pass is claimed yet.
- No changes to financial logic, AI/Flame, database schema, dependencies, `main`, Industry Pack branch or PR state. No merge, rebase or force-push.
- NEXT_ACTION: verify exact corrected HEAD CI and then continue remaining non-duplicative operational subpage and permission-aware in-form contextual assistance coverage; complete keyboard, screen-reader, mobile and browser acceptance.



## Assistant 2 UX — Procurement form guidance and accessible field descriptions — 2026-12-26

- Active branch: `development`. Base HEAD: `750458485f80ac9a5798574208905e6bccbc0843`.
- Added four locale keys in fa/en/zh/fr/ru for the receiving warehouse, policy-required/optional budget choice, and draft-versus-submission lifecycle. The text is displayed inline in the request form, not hidden behind a tooltip.
- Added stable IDs and `aria-describedby` relationships for warehouse and budget guidance. The labels now explicitly reference their select controls. The budget select's native `required` state follows the current persisted procurement policy (`policy.requireBudget)); it does not change server authorization or workflow state.
- Added a visible form-level note distinguishing creation of a draft from the separate submit-for-approval action.
- Added frontend contract coverage for five-locale key completeness, locale resolution, inline rendering, accessible descriptions and policy-dependent native required state.
- Files changed: `resources/js/pages/workspaces/procurement/index.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Validation is pending for the new exact HEAD. The preceding Store catalog Spotlights correction (`75045848`) has tests, MySQL, Security Audit and formatter workflows queued/running; do not treat these as passes until exact-head workflow completion.
- No changes to procurement backend routes, request posting/approval lifecycle, database schema, permissions, financial ledger, AI services, `main`, Industry Pack or PR state. No merge, rebase or force-push.
- NEXT_ACTION: verify formatter, frontend contracts/build, SQLite and MySQL CI for this change; fix only reproduced failures, then continue remaining non-report operational subpages and in-form guidance.




## Assistant 2 UX — Hospitality reservation wizard Spotlight contract correction — 2026-12-26

- Active branch: `development`; base HEAD: `ad7812c58b59c91a4d35795c45c5bfb611867ff0`.
- Exact-head CI run `52013588544`: SQLite PHPUnit, purchase-receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality and OpenAPI lint all passed. Security Audit run `52013593037` passed on the same HEAD.
- The frontend contract suite reported 736 passes and one failure. Investigation found a contradictory test: the same suite correctly expected the dedicated Hospitality reservation-wizard targets for `/workspaces/{workspace}/branches/{branch}/hospitality/reservations/new`, then incorrectly expected `null` in a later negative assertion. The route registry has an exact wizard route with three corresponding live targets; nested wizard step URLs remain excluded.
- Updated the failing assertion to require the exact three wizard targets. This changes only the test contract; no production route, guide resolution, reservation, availability, pricing, accounting or persistence behavior changed.
- Roadmap updated: contextual assistance now records the dedicated reservation wizard; CI row records exact SHA results and the single frontend contract failure accurately.
- Changed files in this correction: `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- MySQL 8.4 run `52013590853` was still running its full Laravel suite at this checkpoint; no MySQL pass is claimed. Frontend build was skipped because the contract command failed.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push was performed.
- NEXT_ACTION: synchronize this exact checkpoint, then verify the complete frontend contracts/build, SQLite and MySQL on the docs-synced HEAD; fix only reproducible regressions and continue non-duplicative operational UX coverage.



## Assistant 2 UX — Localized cash-register form guidance — 2026-12-26

- Active branch: `development`; base HEAD: `93240d4d59fccfdc21061e2fdb53ca26bd5e609e`.
- Added five-locale inline guidance for opening a cash shift, recording receipts/payments, and entering the closing cash count. The copy explains the operational distinction between the opening balance and later movement entries, warns that movements affect the ledger, and explains that closing preserves the recorded history and any count difference.
- Added optional `describedBy` support to the reusable operations `Field` and `SelectField` helpers. Existing validation error IDs remain in `aria-describedby`; guidance IDs are appended rather than replacing them.
- Connected all three opening-shift fields and all six movement fields to their respective notes. Closing-balance inputs announce the shared close note and preserve their dynamic validation error association.
- Added frontend source contracts for five-locale key completeness, localized rendering, and the control-to-guidance ID relationships.
- No cash-register API, posting, ledger, idempotency, confirmation, permission, database, or balance calculation behavior changed.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- The preceding corrected Wizard run `52014905986` and MySQL run `52014906102` were still in progress on code/test SHA `743d7a7` when this slice began; this implementation commit is tested independently. Do not treat unfinished jobs on the previous SHA as passes.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push was performed. No changes were made to the Industry Pack branch.
- Local WAMP, real-browser, mobile, keyboard, screen-reader and Axe acceptance remain outstanding.
- NEXT_ACTION: capture the new exact-head formatter, frontend contracts/build, SQLite, MySQL 8.4 and Security results; repair only evidence-backed failures, then continue remaining operational forms and final accessibility acceptance.



## Assistant 2 UX — CI outcomes and formatter race — 2026-12-26

- Current code/test SHA: `8cc1be70d6d062aab02dc04e8b00b1aa509fae72`; current branch checkpoint base: `02d8772280b6825b792ca8f49bfca4f65269249e`.
- The corrected Hospitality-wizard run `52014905986` quality job completed successfully, including full SQLite PHPUnit, receipt-integrity, workflow-regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and SQLite loyalty regression. Live Qwen3.5 inference/tool-call and Piper/Faster-Whisper round-trip jobs also passed. The overall workflow was canceled when a later commit superseded it; Assistant 4 browser/Axe and MySQL jobs were canceled, so neither is claimed as passed on that SHA.
- On `8cc1be7`, Security Audit `52015548208` passed. MySQL 8.4 run `52015545976` completed migration execution successfully and was running the full Laravel suite at the latest check. Tests run `52015543016` started its full SQLite PHPUnit suite; exact-head frontend contracts/build are still pending.
- Primary frontend formatter validation `52015477370` succeeded and all matched files passed formatting. The separate `ai-context-panel-format` workflow `52015477294` formatted its checkout, but its formatter commit push was rejected because another workflow had already advanced `development` to `8cc1be7` (non-fast-forward). The rejected commit was not applied; there was no force-push or branch reset. This is a concurrent formatter race, not a reported application/test failure.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge was performed.
- NEXT_ACTION: complete exact-head tests and MySQL, then decide whether the stale formatting workflow needs a safe rerun/rebase via a fresh development-triggered change; do not force-push. Preserve final browser/keyboard/mobile/screen-reader acceptance as pending until actually run.



## Assistant 2 UX — Shared development formatter concurrency guard — 2026-12-26

- Base HEAD: `24ffffd0443ed795c1023d87ce24da3367abe5fe`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- The failed secondary formatter run `52015477294` was not a formatting/code defect: it had checked out event SHA `4bfb417` while the primary development formatter pushed `8cc1be7`; the stale push was rejected as non-fast-forward.
- Updated `.github/workflows/ai-context-panel-format.yml` to share concurrency group `development-frontend-format` with `.github/workflows/development-frontend-format.yml` and to explicitly checkout the latest `development` tip with full history when its serialized job starts. This prevents a queued formatter from formatting an obsolete event snapshot and racing the other development formatter.
- No application files or test logic changed. The workflow path is not a trigger path for the full product test workflow; exact-head test/MySQL runs on code SHA `8cc1be7` remain undisturbed.
- No force-push, rebase, merge or PR was performed. No main modifications.
- NEXT_ACTION: verify this workflow change's formatter run succeeds/no-ops with shared concurrency; verify the active exact-head SQLite/Frontend and MySQL jobs; continue UX implementation only after the current test snapshot reaches a result.



## Assistant 2 UX — Party create/edit form guidance — 2026-12-26

- Active branch: `development`; base HEAD: `720391b4873674789ba722854b0f79c908aeb915`.
- Added one shared five-locale guidance message for Party creation and editing. It explains customer/supplier/both classification, that Both appears in both lists, and that phone/email are optional but should contain verified contact details.
- Added separate create/edit note IDs to avoid duplicate IDs when the create panel and edit panel are both present. Linked all 4 fields in each form (name, type, phone, email) through the shared `describedBy` property; validation errors continue to be combined by the reusable Field/SelectField components.
- Added frontend contract coverage for five-locale completeness, rendering in both forms, and all 8 field-to-note relationships.
- No party API, permission, deduplication, optimistic concurrency, idempotency, persistence or server-validation behavior changed.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Previous exact code/test SHA `8cc1be7` passed MySQL 8.4 migrations, full Laravel suite and migration rollback/reapply; SQLite PHPUnit, receipt integrity, workflow regression, SQLite rollback/reapply, static quality, OpenAPI, frontend contracts, frontend build and loyalty regression; Security Audit also passed. Browser/Axe was skipped because that run was workflow_dispatch, not a development push.
- Formatter concurrency fix is commit `720391b`; serialized AI-context formatter run `52016483861` passed and did not add a competing formatting commit.
- NEXT_ACTION: verify Oxfmt and push-triggered CI on this Party slice; specifically confirm Assistant 4 Browser/Axe runs on development and complete local WAMP/mobile/keyboard/screen-reader acceptance.



## Assistant 2 UX — Browser/Axe job enabled for manual development validation — 2026-12-26

- Active branch: `development`; base HEAD: `a39ff20865cc5336b4298c918aff74ef94279a54`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated `.github/workflows/tests.yml` so the `assistant4-browser` Playwright/Axe job runs not only for selected PRs and development pushes, but also for a manual `workflow_dispatch` explicitly targeting `refs/heads/development`.
- Reason: push CI on Party slice `fc1e472` started the browser job but a formatter-generated workflow_dispatch run claimed the test concurrency group before the browser step; the push browser job was canceled before Chromium/install/axe execution. The subsequent workflow_dispatch run skipped Browser/Axe due the previous event condition. This change makes manual development validation run the same browser job instead of silently skipping it.
- Formatter race remediation verified: primary formatter run `52016985676` passed and applied only a formatting commit `a39ff20865cc5336b4298c918aff74ef94279a54` changing `resources/js/lib/locale.ts`; secondary formatter run `52016985594` passed on the shared concurrency group and did not add another commit. Branch tip stayed at `a39ff20`.
- Security Audit on `a39ff20` passed; MySQL full suite and the tests workflow_dispatch on that exact head were in progress/queued at the time of this change. Earlier code SHA `8cc1be7` had full successful MySQL, SQLite PHPUnit, receipt/workflow integrity, migrations, static checks, OpenAPI, frontend contracts/build, and loyalty regression.
- This workflow-only change triggers a new development push test run; Browser/Axe should now execute. It does not change application behavior.
- NEXT_ACTION: verify latest push-triggered quality, Browser/Axe, MySQL and Security; update checkpoint with exact SHA/job outcomes. Continue UX work only after CI stabilizes.



## Assistant 2 UX — Localized warehouse form guidance — 2026-12-26

- Active branch: `development`; base HEAD: `0d6410995a8e38f6850dbcb4eb8f28daaccb007e`.
- Exact prior-head CI run `52017379693` completed successfully on `0d641099`: full SQLite PHPUnit, purchase-receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and SQLite loyalty regression all passed. Browser/Axe, unmocked browser-to-Laravel API, real action/form lifecycle E2E, authenticated load-session provisioning and isolated runner validation all passed. Live Piper/Faster-Whisper and Qwen3.5 generation/tool-call jobs passed.
- Full MySQL 8.4 migrations, Laravel suite and rollback/reapply passed on application-equivalent commit `a39ff208` (the later `0d641099` commit changed only test-workflow condition and docs). Security Audit also passed on `a39ff208`.
- Added five-locale warehouse form note explaining clear naming, selecting an active permitted branch and the existing immutability of warehouse location after operational history exists.
- Associated the note with both warehouse name and branch controls using `describedBy`. Existing validation errors remain combined by the shared Field/SelectField helpers.
- Added frontend source contracts for five-locale completeness, one rendered note and both field relationships.
- No warehouse API, branch permission, validation, location-freeze, inventory, database, or persistence logic changed.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Protected main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push.
- NEXT_ACTION: verify exact-head formatter, frontend contract/build, SQLite, Browser/Axe, MySQL and Security checks for this warehouse UX slice; continue remaining operational forms and owner-side WAMP/mobile/keyboard/screen-reader review.



## Assistant 2 UX — Catalog product form guidance — 2026-12-26

- Active branch: `development`; base HEAD: `80e1acc68e44476e88ab09d4ad65c8aae3d40dc6`.
- Exact-head CI on `80e1acc` completed successfully: Security Audit; MySQL 8.4 migrations, full Laravel suite and rollback/reapply; SQLite PHPUnit, purchase receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and loyalty regression; Assistant 4 Browser/Axe, unmocked browser-to-Laravel API, real action/form lifecycle E2E, authenticated load-session provisioning and isolated runner validation. The separate Piper/Whisper and Qwen3.5 jobs had passed on the preceding full push run `0d641099`; on this workflow_dispatch run those live AI jobs were skipped.
- Added five-locale product create/edit guidance explaining product vs. service, service auto-disabling inventory tracking, enabling stock tracking and selecting a base unit, optional barcode, one `name=value` per line for attributes, and explicit price/currency entry on an order or price list (catalog stores no default price/currency).
- Associated the note with six Field/SelectField controls (barcode, name, type, base unit, category and inventory tracking), plus both description/attributes textareas. Existing textarea validation-error IDs remain included in `aria-describedby`.
- Added source contracts for five-locale completeness, one rendered note, all eight field associations and preservation of both textarea error IDs.
- No catalog API, barcode validation, type transitions, stock behavior, pricing, unit conversion, persistence or permissions behavior changed.
- Files changed in this slice: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- The warehouse-guidance exact-head validation encountered only an Oxfmt formatting failure in the new locale text on pre-format `62ee842`; formatter fixed this in `80e1acc`, and the entire exact-head suite then passed. No runtime failure was found.
- Protected main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push.
- NEXT_ACTION: verify exact-head CI on this catalog guidance commit; continue remaining operational forms and owner-side WAMP/mobile/keyboard/screen-reader review.



## Assistant 2 UX — Catalog unit and product-specific conversion guidance — 2026-12-26

- Active branch: `development`; base HEAD: `cce9f4b93e9af0a17f1b2e90f9764d961b5295e9`.
- Added two five-locale guides (fa/en/zh/fr/ru):
  - Unit definition: choose the real physical dimension; use a factor relative to the dimension's base unit; do not assume one global conversion for packaging/local units; optional UCUM code must match the dimension.
  - Product-specific conversion: select the active product, source unit and actual purchase/sales/consumption/inventory purpose; clarify that the factor is the number of base inventory units in one source unit, with a same-product carton example; avoid mixing unrelated dimensions.
- Linked all 6 unit fields and all 4 product-conversion fields through their own note IDs using the existing shared `describedBy` support. Existing field validation IDs remain composed by the reusable Field/SelectField helpers.
- Added frontend source contracts for both keys in every supported locale, single rendering of each note, unique IDs and all 10 field associations.
- No UCUM registry, dimension validation, conversion factor calculation, product inventory, purchase/sales posting, persistence, price, ledger or server validation behavior changed.
- Files changed in this slice: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Exact baseline SHA `cce9f4b93e9af0a17f1b2e90f9764d961b5295e9`: full SQLite PHPUnit, purchase receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI, frontend contracts, frontend build and SQLite loyalty regression all passed. Browser/Axe, browser-to-Laravel API and action/form E2E passed. Security Audit passed. MySQL 8.4 migrations passed; its complete Laravel suite was still in progress at the last verification and is not reported as passed.
- Protected main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push.
- NEXT_ACTION: verify Oxfmt and exact-head SQLite/frontend/build, Browser/Axe, MySQL and Security for this slice; complete remaining contextual assistance and owner WAMP/mobile/keyboard/screen-reader acceptance.



## Assistant 2 UX — Purchase, sales and POS order draft guidance — 2026-12-26

- Active branch: `development`; base HEAD: `aef73d7e415bc16982f41ee973b90ce631b770c7`.
- Added two five-locale (fa/en/zh/fr/ru) notes for the shared purchase/sales/POS order draft:
  - Header note: supplier vs customer by document direction, physical receipt/issue warehouse, three-letter ISO 4217 currency, and POS price-list validity tied to the same warehouse/currency; selecting a list locks line prices, otherwise each price is entered explicitly.
  - Per-line note: active product/service, dimension-compatible or product-specific unit conversions for the document purpose, positive quantity, unit price per selected unit and document currency, price-list lock behavior, and server-side net-weight calculation for g/kg lines.
- Added a unique guidance note to each dynamic line and linked product, unit, quantity, unit-price, weight method, weight unit, gross, tare and net inputs (9 controls). Linked order party, warehouse, currency and POS price-list controls (4 controls) to the shared header note. The POS price-list selector now has a stable DOM ID.
- Passed current normalized workspace locale into the shared Lines editor; existing validation errors remain combined by the Field/SelectField helpers' `aria-describedby` behavior.
- Added frontend source contracts for 10 locale entries (2 keys in each of 5 locales), note rendering, 4 header links, 9 line links and the price-list/locale wiring.
- No order submission payload, idempotency key, stock reservation, price-list matching, currency conversion, unit conversion arithmetic, weight calculations, ledger, permissions, server validation or persistence behavior changed.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`, `docs/ai-execution/assistant-2/WORKLOG.md`, and `docs/DEVELOPMENT_CHECKPOINT.md`.
- Current CI baseline on `aef73d7`: Security Audit passed; exact-head SQLite/frontend/Browser/Axe and MySQL workflows were in progress when this order-help slice was created. Previous pre-format SHA `3aa82dc` passed SQLite PHPUnit, receipt integrity, workflow regression and migration rollback/reapply but failed the locale changed-file Oxfmt check; Oxfmt corrected it in `aef73d7`. Do not count incomplete/superseded workflows as passes.
- Protected main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push.
- NEXT_ACTION: verify formatter and full exact-head SQLite/frontend/build, Browser/Axe, MySQL and Security; continue remaining operational forms and owner-side WAMP/accessibility review.



## Assistant 2 UX — Inventory transaction guidance and order-line contract correction — 2026-12-26

- Active branch: `development`; base HEAD: `66fb117fe67a095737c0e3084e3deb21c655d71b`.
- Completed the existing five-locale inventory adjustment, transfer and stocktake guidance so it is announced by every related control:
  - Adjustment: 9 controls (product, warehouse, direction, opening/valuation method, unit, quantity, unit cost, currency and reason).
  - Transfer: 6 controls (product, source/destination warehouses, unit, quantity and reason).
  - Stocktake: 2 header controls plus 4 dynamic per-row controls (product, unit, counted quantity and row note). Added the previously missing stable dynamic ID for the unit selector.
- Added unique note IDs and `describedBy` associations; existing shared Field/SelectField helpers continue to combine these guidance IDs with validation error IDs.
- The previous exact-head frontend run on `66fb117` had 742 passes and one failure in the order draft help contract. The production JSX has nine correct dynamic line references written as a multiline expression, but the test searched for a flattened literal. Updated the assertion to match the actual JSX expression with whitespace-tolerant regex.
- Added frontend source contracts for the three inventory guides, five-locale completeness, 9/6/6 associations, stable per-row IDs and the dynamic order line guidance count.
- Verified CI on base `66fb117`: SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality and OpenAPI passed; frontend contracts alone had the one assertion failure noted above, so build/loyalty were skipped. Assistant4 Browser/Axe, unmocked API and action/form lifecycle E2E passed. MySQL 8.4 full Laravel suite and rollback/reapply passed. Security Audit passed.
- No inventory quantity, stock ledger, valuation, transfer atomicity, stocktake calculation, idempotency, permissions or persistence logic changed.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, roadmap, worklog and checkpoint.
- NEXT_ACTION: verify formatter and full exact-head SQLite/frontend contracts/build/loyalty, Browser/Axe, MySQL and Security; continue receipt/return form accessibility and owner WAMP/mobile/keyboard/screen-reader acceptance.



## Assistant 2 UX — Purchase receipt and purchase/sales return guidance — 2026-12-26

- Active branch: `development`; base HEAD: `5f5f452eb25434d29f4f2005b3646638491d910a`.
- Reused the existing fa/en/zh/fr/ru receipt, purchase-return and sales-return notes; added row-scoped note IDs.
- Purchase receipt: all six dynamic line controls (weight method, weight unit, gross, tare, net and ordinary quantity) now reference the row's note through the shared `describedBy` helper path; shared Field/SelectField helpers continue preserving validation messages.
- Purchase return and sales return: line quantity, refund amount, financial account, category and reason controls now reference their row's localized guidance note via merged `aria-describedby` arrays. Existing conditional validation-error IDs are retained.
- Added frontend source contracts for all three keys in five locales, one row-scoped note each, six receipt associations, five purchase-return associations, five sales-return associations and eight validation-error ID checks.
- No receipt quantity/weight conversion, remaining quantity, refund calculation, financial account/category rules, idempotency, ledger posting, authorization or persistence logic changed.
- Exact baseline `5f5f452` passed SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI, frontend contracts, production build, loyalty regression, Browser/Axe, unmocked browser-to-Laravel API/action/form E2E, full MySQL 8.4 Laravel suite plus rollback/reapply, and Security Audit. Manual run skipped live Piper/Qwen; the preceding push run on `8deaa7c` passed real Persian Piper/Whisper and Qwen3.5 before the formatter-only successor.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, roadmap, worklog and checkpoint.
- NEXT_ACTION: verify exact-head formatter, SQLite/frontend/build, Browser/Axe, MySQL and Security; continue remaining contextual form coverage and owner WAMP/mobile/keyboard/screen-reader acceptance.



## Assistant 2 UX — Standalone weight-edit form guidance — 2026-12-26

- Active branch: `development`; base HEAD: `07e89484a684d850fa73a7e59e179b8856b37f52`.
- Added a five-locale (fa/en/zh/fr/ru) note to the reusable purchase/sales `WeightEditCard`. It distinguishes gross-minus-tare from direct-net entry, states that gross and tare use the same unit and tare cannot exceed gross, and clarifies that the server calculates the net/document quantity.
- Connected all five row-scoped controls (method, unit, gross, tare, net) to a unique `weight-edit-${item.id}-guidance` note using the existing `describedBy` helper path. Existing client validation and field errors remain intact.
- Added frontend source contracts for locale coverage, one note, five dynamic control associations, stable row-scoped field IDs and continued validation references.
- No weight arithmetic, request payload, server-side calculation, persistence, ledger, permissions or receipt/sales order logic changed.
- Exact baseline SHA `07e8948` passed full SQLite quality/build/loyalty, Browser/Axe, unmocked browser-to-Laravel API and action/form lifecycle E2E, full MySQL 8.4 suite plus migration rollback/reapply, and Security Audit. Piper/Qwen were skipped in the manual validation run; preceding push SHA `8deaa7c` passed live Persian Piper/Whisper and Qwen3.5 inference/tool-call tests.
- Files changed: `resources/js/components/workspaces/operations/operations-live-page.tsx`, `resources/js/lib/locale.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`, roadmap, worklog and this checkpoint.
- Protected main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push.
- NEXT_ACTION: verify exact-head formatter, SQLite/frontend/build, Browser/Axe, MySQL and Security; continue remaining operational subpages and owner-side WAMP/accessibility review.


## Assistant 2 UX — Resume verification checkpoint — 2026-12-26

- Reconciled remote development at `4bab722070b865a994a3d6d30b4acd6dfee16aa3`; implementation parent `546ab5035b53a591124bf19f09c1f47272a26d1d` contains the localized standalone weight-edit guidance. Oxfmt completed successfully.
- Security Audit on exact HEAD succeeded (run `52029317629`). MySQL 8.4 migrations succeeded; the complete Laravel suite remained in progress and rollback/reapply was pending (run `52029315574`). Main tests workflow was pending with no jobs reported yet (run `52029313446`). No exact-HEAD full test/build/browser success is claimed.
- Previous completed baseline `07e89484` passed the recorded SQLite/frontend/build/Browser-Axe/MySQL/Security suites, but is not treated as validation of the current HEAD.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push. Local WAMP and owner-side mobile/keyboard/screen-reader review remain pending.
- NEXT: poll exact-HEAD tests/MySQL, inspect and fix only evidence-backed failures, then continue remaining operational contextual guidance and browser/accessibility acceptance.


## Assistant 2 UX — POS receiving-account guidance association — 2026-12-26

- On `development`, added a stable note ID to the localized POS receiving-account hint and connected the account selector through the existing `SelectField.describedBy` API. Existing validation-error descriptions continue to be merged by the shared field component.
- Added a frontend source contract asserting the note ID and selector association. The receiving-account hint is already present in all five supported locales; no new copy or locale changes were required.
- No POS pricing, amount calculation, posting, account eligibility, permission or persistence behavior changed.
- Implementation commit: `5e09b517ca42d3899ad2766e5d64bee93afad622`; contract test commit: `8f8a5cfafd46e60076cea710f470228fb23d017f`.
- Tests have not yet been executed for these exact commits in this environment. NEXT: verify formatter, frontend contract, build, Browser/Axe, MySQL and security workflows for the new head; then continue audit of remaining operational forms.


## 2026-12-26 — Hospitality route aliases and regex correction

- Branch: `development`.
- Base HEAD: `6706a85bc2f6bd7095e5687a796df487a44424ff`.
- Initial code/test commit: `53db37d1bad35b5c0a096fa28e546eed3b0a0fcc`.
- CI formatter log for the initial commit exposed a malformed escaped regex. Corrected the regex literal and committed the correction as `7230b65a1ae8a891c4b4faaef9ddade3215cb06d`; source was fetched again to verify that the pattern now uses normal escaped-slash syntax. Formatter on that corrected SHA succeeded and produced Oxfmt commit `f56cb172f35ca4e46a74374233d278498b5d37e1`.
- Four shared-page aliases (`check-in`, `rates`, `rooms`, `room-types`) now resolve to the Hospitality help guide and its existing overview/metrics/navigation targets. Added exact regression coverage for Laravel route registration, resolver behavior, DOM target existence and nested-route isolation.
- Changed files: `resources/js/lib/contextual-help-routes.ts`, `resources/js/lib/contextual-article-routes.ts`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`.
- Initial SHA formatter failed; security audit on it succeeded; corrected SHA formatter passed. Exact frontend/PHP/DB/browser acceptance on latest formatted HEAD remains unverified.
- NEXT_ACTION: inspect the latest Tests/MySQL/Security results; fix only reproducible regressions; then continue remaining operational contextual guidance and owner browser/accessibility acceptance.


## 2026-12-26 — Permission-aware operational contextual guidance

- Branch: `development`; base: `661a7d5aeedbc8b19e44ff830734a15165c66db5`; code/test commit: `99ac0aa665f270adc271438b3f75858f0f6bc82a`.
- Extended `resolveContextualSpotlightTargets` with optional page capability context and connected `ContextualHelp` to the current page's `canManage` flag.
- For read-only users, Restaurant Reservations skips the disabled create card; Hospitality Reservation Wizard exposes only its overview; Gaming Reservations and Waitlist skip create/action targets and retain read-only records/queue targets. Managers retain all prior targets; undefined permission data preserves default behavior.
- Added regression assertions for all four route/permission combinations and for wiring the page permission into the resolver.
- Changed files: `resources/js/lib/contextual-article-routes.ts`, `resources/js/components/contextual-help.tsx`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`.
- No backend authorization, page visibility, business workflows or persistence changed.
- Exact-head CI results pending.
- NEXT_ACTION: poll formatter, tests/build/Browser-Axe, MySQL and Security; continue page-level form accessibility and RTL/mobile acceptance.


## 2026-12-26 — Gaming station and role-aware operation guidance

- Development HEAD before documentation sync: `d03d48971919bb9f65cc0a3be83657e3accd1cf4`; main remains protected at `0339f608ea3055254128e7008210a1311838a14d`.
- Permission-aware Spotlight resolver now consumes current page `canManage` and suppresses disabled create/action targets for read-only staff across Restaurant Reservations, Hospitality Reservation Wizard, Gaming Reservations, Gaming Waitlist and Gaming Stations.
- Localized station status guidance in five locales; associated to station selection, destination state and reason with one stable `role="note"` ID. Localized station creation guidance in five locales; associated to name, device type and capacity. Server validation bounds (capacity 1–50, name max 120) were checked before writing the explanatory copy.
- No backend validation, authorization, operational transition, persistence or billing logic changed.
- Regression contracts added to `tests/Frontend/DesignSystem/contextual-help.test.mjs` for route-role combinations, locale completeness, DOM note presence and exact control associations.
- Formatter succeeded on implementation commit `93ecc1752be97952bdbaf641bd3bfb6080ee94b8` and created formatting commit `d03d48971919bb9f65cc0a3be83657e3accd1cf4`. Security Audit on exact formatted HEAD passed. Tests are pending; MySQL 8.4 is in progress. No exact-head full-suite/build/browser pass is claimed yet.
- Files changed in the implementation slice: `resources/js/lib/contextual-article-routes.ts`, `resources/js/components/contextual-help.tsx`, `resources/js/lib/locale.ts`, `resources/js/pages/verticals/gaming/live/index.tsx`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`.
- NEXT_ACTION: poll the new exact-head tests/MySQL, record actual conclusions, then continue incomplete UX domains and manual owner acceptance.


## 2026-12-26 — Operational 44px touch targets

- Branch: `development`; implementation/test commit: `99f4655e5435223aa9bf25f8cc02044fd32a7ed0`.
- Updated 18 fixed-height inputs/selects in Gaming live operations, 35 in Restaurant live operations and 33 in Hospitality live operations from 40px to 44px. The Hospitality legacy-form disclosure summary was raised from 40px minimum to 44px minimum.
- Added a frontend source contract for these three pages. During review, identified that its authored tag/whitespace regexes contain doubled backslashes and therefore do not reliably detect the intended controls. This is an open test-quality defect and must be fixed before claiming this contract passes.
- No server behavior, business validation, payloads, disabled state, accounting, operational transitions or persistence changed.
- Formatter: run `52033068961` in progress. Security Audit on exact implementation SHA succeeded. Tests pending and MySQL 8.4 in progress; no full-suite/build result claimed yet.
- Files: `resources/js/pages/verticals/gaming/live/index.tsx`, `resources/js/pages/verticals/restaurant/live/index.tsx`, `resources/js/pages/verticals/hospitality/live/index.tsx`, `tests/Frontend/DesignSystem/contextual-help.test.mjs`.
- NEXT_ACTION: verify formatter push; repair test regex using single escaped `\w` and `\s` patterns, add the dedicated reservation/waitlist page targets, rerun exact-head tests/build/MySQL/Security and continue manual accessibility review.


## 2026-12-26 — 44px targets extended to reservation workflows; contract repaired

- Branch: `development`; initial live-page touch-target commit: `99f4655e5435223aa9bf25f8cc02044fd32a7ed0`; dedicated reservation-page/test correction commit: `4bc331400a1f7675cbdd759faaaca145fdc13929`; Oxfmt output: `a38d8cdf7a4988b15a67a397c0130f3f10c5b52d`.
- Extended 40px-to-44px sizing to Restaurant Reservations (14 controls), Gaming Reservations (12), Gaming Waitlist (8), and Hospitality Reservation Wizard (one select and one return Link). Earlier live-page slice included Gaming (18), Restaurant (35), Hospitality (33) plus one legacy disclosure summary.
- Corrected over-escaped tag/whitespace regexes in the source-contract test. The test now inspects seven pages, rejecting 40px `h-10` / `min-h-10` interactive targets and disclosure summaries.
- Static re-fetch/source scan confirms no remaining 40px interactive controls in the four newly updated dedicated pages. The frontend test has not executed yet on the current head; static source inspection is not a test pass.
- No server behavior, validation, workflow, request payload, permission, booking/payment/accounting or persistence logic changed.
- Oxfmt completed successfully for `4bc3314`. Exact formatted HEAD `a38d8cd` Tests and Security are pending, MySQL 8.4 is in progress; no full-suite/build result claimed.
- NEXT_ACTION: poll exact-head tests/build/MySQL/Security; fix actual failures; continue the remaining 131-page touch/keyboard/RTL/accessibility audit and owner WAMP/browser review.


## Assistant 2 UX — financial workflow 44px continuation — 2026-12-26

- Base development HEAD: `aebe6b8a7cd5d3734622843f57ab3e2bed9d7b4d`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated 51 existing 40px controls to 44px across:
  - Financial reports: 2 controls (branch selector, export link).
  - Financial payables: 6 controls (empty-state link and payment/exchange/note fields).
  - Financial receivables: 7 controls (empty-state link, payment fields, receive/reversal actions).
  - Cheques: 34 controls (calendar override, print settings, filters, book/cheque forms, date inputs and settlement exchange-rate field).
  - Tax invoices: 2 controls (branch and cancellation selectors).
- Extended `tests/Frontend/DesignSystem/contextual-help.test.mjs` to scan all five pages together with the existing live, reservation and financial-accounts pages. The audit recognizes native `a` links and `PersianDateInput` in addition to the prior interactive tags.
- No payment, cheque lifecycle, tax submission, accounting, validation, authorization, request payload or persistence logic changed.
- Exact-head validation remains pending until formatter, frontend contracts/build, SQLite/MySQL, Browser/Axe and Security workflows finish. No passing result is claimed from source edits alone.
- NEXT_ACTION: verify exact-head CI and continue remaining UX page/touch-target coverage; retain owner-side WAMP, mobile, keyboard and screen-reader acceptance as final gates.


## Assistant 2 UX — Growth admin touch-target pass — 2026-12-26

- Base HEAD: `fb767b996aeb38c42d174bc036ed74c50923a48e`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated 32 controls from `h-10` to `h-11` across Growth Dashboard (4), Campaigns (14), Content (4), Industries (2), Experiments (6), and Media (2).
- Extended `tests/Frontend/DesignSystem/contextual-help.test.mjs` so its shared touch-target audit scans all six Growth routes.
- Only existing control target sizing changed. Growth calculations, budget/spend lifecycle, campaign attribution, experiment allocation, permissions, validation, and persistence were not modified.
- Exact-head Oxfmt, frontend contracts/build, Browser/Axe, MySQL and Security are still required; no test result is claimed from source edits.
- NEXT_ACTION: continue the shared admin/workspace page touch-target inventory and verify exact-head CI.


## Assistant 2 UX — workspace, announcement and privacy touch-target pass — 2026-12-26

- Base HEAD: `58a2e6413b8fcba6b4f2fc8ed1baf8f82e617552`; protected main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated four existing 40px interactive targets: workspace member role selector (1), announcement category filter (1), and account privacy links (2).
- Extended `tests/Frontend/DesignSystem/contextual-help.test.mjs` to scan Workspace Members, Announcement Inbox and Account Privacy in the 44px contract.
- No role assignment, notification filtering, route authorization, privacy policy, validation or persistence behavior changed.
- Exact-head formatter, tests/build, Browser/Axe, MySQL and Security must still be verified.
- NEXT_ACTION: continue the residual page inventory and cross-page keyboard/focus review.


## Assistant 2 UX — manufacturing/project detail touch-target pass — 2026-12-26

- Base HEAD: `2be63fcbb552f864ec74019deb16569c2f2a7640`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Changed six remaining 40px selectors to 44px: three on Manufacturing, one on Manufacturing Order, and two on Project Details.
- Added all three pages to `tests/Frontend/DesignSystem/contextual-help.test.mjs` touch-target coverage.
- No production workflow, project-stage, BOM, costing, permission, validation or persistence logic changed.
- Exact-head formatter, frontend suite/build, Browser/Axe, MySQL and Security validation remain required.
- NEXT_ACTION: continue the residual route inventory and review keyboard/focus behavior.


## Assistant 2 UX — AI composer touch-target pass — 2026-12-26

- Base HEAD: `8c32204308abf3447642aa37d8cf9776c8af6945`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated the message composer textarea and live-voice control to `min-h-11`, meeting the 44px target.
- Added `assistantComposer` to the shared touch-target contract.
- No message submission, draft, voice-session, permission or transport behavior changed.
- Exact-head frontend formatter/contracts/build and Browser/Axe/Security results remain to be verified.
- NEXT_ACTION: continue the component-level accessibility inventory.


## Assistant 2 UX — Manufacturing order permission-aware Spotlight — 2026-12-26

- Route: `/workspaces/{workspace}/manufacturing/orders/{order}`.
- Users with `canManage=false` now see only order overview and production-progress Spotlights; the schedule-editing target is suppressed. Managers and unspecified capabilities retain the original three targets.
- The resolver uses the existing page permission prop and current DOM target IDs. No backend authorization, manufacturing workflow or persistence behavior changed.
- Added regression assertions for default, manager and read-only behavior. Route implementation commit: `708bc7c92dfff23d3296c35d24e0ccb6f0bf6eb2`.
- Exact-head formatter, frontend contracts/build, Browser/Axe, MySQL and Security still require confirmation.
- NEXT_ACTION: continue the remaining contextual-assistance route/role coverage.


## Assistant 2 UX — Project detail permission-aware Spotlight — 2026-12-26

- Route: `/workspaces/{workspace}/projects/{project}`.
- Users with `canManage=false` see project overview and progress Spotlights; the WBS editing target is suppressed. Managers and unspecified capabilities retain all three current targets.
- Added regression assertions for default, manager and read-only behavior, with checks against the three real target IDs.
- No project authorization, WBS, progress, approval, finance, validation or persistence logic changed.
- Route implementation and test commits are recorded in the sequential development history. Exact-head formatter and CI validation remain required.
- NEXT_ACTION: continue the remaining contextual-assistance permission map.


## Assistant 2 UX — Branch Members permission-aware Spotlight — 2026-12-26

- Route: `/branches/{branch}/members`.
- Users with `canManage=false` now receive only the member-list Spotlight; the add-member action is hidden from the guide. Manager and unspecified-capability behavior preserves the original target list.
- Added frontend regression assertions for default, manager and read-only behavior and confirmed the underlying DOM targets.
- No branch membership permissions, role assignments, elevated-role checks or persistence behavior changed.
- Exact-head formatter, frontend suite/build, Browser/Axe, MySQL and Security still need verification.
- NEXT_ACTION: continue the residual permission-aware route coverage.


## Assistant 2 UX — Store payments and Payroll reports touch-target pass — 2026-12-26

- Base HEAD: `ec6ee47a58bb9166bce73ed2abaa19070f60c756`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated three Store purchase-payment controls and seven Payroll Reports controls from 40px to 44px.
- Extended `tests/Frontend/DesignSystem/contextual-help.test.mjs` to scan both real routes in the shared touch-target audit.
- This is sizing-only. Payment processing, payroll calculation, report filtering/export, validation, authorization and persistence remain unchanged.
- Exact-head Oxfmt, frontend suite/build, Browser/Axe, MySQL and Security still require verification.
- NEXT_ACTION: continue the residual 131-page responsive and accessibility scan.


## Assistant 2 UX — Branch Members and Transfers Spotlights — 2026-12-26

- Branch Members read-only view now keeps overview and members while suppressing the form target controlled by `canManage`.
- Branch Transfers now consumes the page's dedicated `canCreate` capability; only users allowed to create see the transfer-creation Spotlight, while read-only users are guided to overview and history.
- Extended `ContextualHelpPageProps` and the resolver permission contract with optional `canCreate`, passed through from Inertia.
- Regression tests cover default, allowed and denied behavior and verify the corresponding real page anchors.
- No backend authorization, transfer, inventory, approvals, or persistence logic changed. Exact-head tests/build/browser/MySQL/security remain to be verified.
- NEXT_ACTION: continue the remaining route-role inventory and real browser acceptance.


## Assistant 2 UX — Workspace branding and industry-pack touch-target pass — 2026-12-26

- Base HEAD: `5911c3468078287bb8f672dd316cdecf739201ed`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Updated the branding logo-variant select and industry-pack setting select from 40px to 44px.
- Extended `tests/Frontend/DesignSystem/contextual-help.test.mjs` to audit both actual pages.
- No branding upload, pack configuration, permission, validation or persistence behavior changed.
- Exact-head frontend formatter/contracts/build, Browser/Axe, MySQL and Security still require confirmation.
- NEXT_ACTION: continue the residual route/component inventory.


## Assistant 2 UX — Workspace Branding and Industry Pack contextual targets — 2026-12-26

- Added optional `tourTarget` to shared `OrganizationSection`; target is placed on its actual collapsible Card root and omitted for existing sections that do not opt in.
- Workspace Branding targets: overview, profile, logo/assets. Read-only users see overview and assets; manager users see the profile form step too.
- Industry Pack targets: overview, status, integrations, role permissions and history for all users; managers use that set, while read-only users are additionally directed to required modules and capabilities. Conditional schema settings and optional-module panels are not required Spotlight targets.
- Added route/article/help-guide and role-aware resolver tests plus assertions for actual page and shared component target wiring.
- No backend authorization, branding, upload, industry-pack installation/configuration, or persistence changed.
- Exact-head Oxfmt, frontend suite/build, Browser/Axe, MySQL and Security validation remain required.
- NEXT_ACTION: continue the remaining workspace/admin route and accessible interaction audit.


## Assistant 2 UX — Shared menu, navigation and toggle targets — 2026-12-26

- Added 44px minimum height to Dropdown Menu item, checkbox item, radio item and submenu trigger.
- Added 44px minimum height to SelectItem and both Select overflow controls.
- Added 44px minimum height to Navigation Menu triggers and links.
- Added 44px minimum height and width to the shared Toggle base so ToggleGroup items inherit the target.
- Extended `lenya-design-system.test.mjs` to assert source-level sizing contracts for all affected shared primitives.
- No item behavior, selection semantics, keyboard handling, state, routes or business logic changed.
- Exact-head formatting, frontend tests/build, Browser/Axe, MySQL and Security still require verification.
- NEXT_ACTION: continue the shared component accessibility inventory and route-level visual acceptance.


## Assistant 2 UX — Feature Discovery search normalization — 2026-12-26

- Moved local Feature Discovery text normalization into `resources/js/lib/search-normalization.ts`.
- Normalization now equates Arabic/Persian Yeh and Kaf, removes tatweel/diacritics and invisible direction/zero-width characters, and strips Latin combining accents while preserving word spaces.
- Added runtime tests for Persian keyboard differences, zero-width non-joiner, Arabic vowel marks and French accented words.
- Added the missing `node:assert/strict` and TypeScript imports to the Feature Discovery accessibility test so assertions execute.
- Search matching uses the same normalization for query, group title/description, item title/description and keywords. No permissions, route list, ranking, pin or usage behavior changed.
- Exact-head Oxfmt, frontend suite/build, Browser/Axe, MySQL and Security remain to be verified.
- NEXT_ACTION: continue the remaining search, responsive and accessibility gaps.


## Assistant 2 UX — Branch report route-specific Spotlight — 2026-12-26

- Replaced generic workspace targets on the branch report page with dedicated overview, filters and results IDs.
- Updated the exact `/workspaces/{workspace}/branch-reports` resolver entry and retained the existing `financial-reports-and-data` article mapping.
- Added frontend coverage for resolver output, article slug, Laravel GET route existence and the three real page targets.
- No report filters, queries, aggregation, permission, tenant isolation, export or persistence behavior changed.
- Exact-head formatting, frontend suite/build, Browser/Axe and Security still require verification.
- NEXT_ACTION: continue the remaining route-specific guide and accessibility audit.


## Assistant 2 UX — Workspace Organization contextual guidance — 2026-12-26

- Workspace Organization route now has a dedicated Spotlight for the existing header, identity/legal, contact, address, local/monetary policy, status, review and save steps.
- Reused the optional `OrganizationSection.tourTarget` on all six collapsible sections; added a stable target to the existing save button.
- Added exact route/article/help-guide regression coverage and verifies that the page remains guarded by the controller's existing `assertCanManage` authorization.
- No backend access control, organization validation, currencies, rounding policy, status or persistence changed.
- Exact-head Oxfmt, frontend suite/build, Browser/Axe and Security checks remain required.
- NEXT_ACTION: continue the workspace/admin contextual coverage and final keyboard/mobile acceptance.


## Assistant 2 UX — Workspace Settings route-aware guidance — 2026-12-26

- Workspace Settings now has four Spotlight targets: page overview, copy internal link, rename form and save.
- Deliberately excluded workspace archiving from guided actions; it is destructive and remains owner-only behind its existing confirmation dialog.
- Added test fixtures and route/article/help assertions, including controller `assertCanManage`, owner-only archive gating and all real target IDs.
- No workspace data, archive flow, permission, update, validation or persistence behavior changed.
- Exact-head Oxfmt, frontend suite/build, Browser/Axe and Security must still be verified.
- NEXT_ACTION: continue the remaining workspace/admin contextual coverage and final keyboard/mobile acceptance.


## Assistant 2 UX — Permission-aware Hospitality reservation wizard Spotlight — 2026-12-29

- Latest formatted code SHA: `88d7c3658371e809dbbd3d5ecf73f8e3e53612b6` (Oxfmt-only child of test commit `7f6d416fb257667494355151c5b923b86aa25b4f`); active branch: `development`.
- Audited the real Hospitality reservation wizard: it displays a read-only notice and disables reservation progression when `canManage=false`, but the route resolver previously continued to spotlight all three wizard stages.
- Scoped the read-only Spotlight to `hospitality-reservation-wizard-overview` only. Users with `canManage=true`, and the legacy unspecified-capability case, retain the existing three-step tour.
- Added regression assertions for all three permission states and the wizard's actual `canManage` guard.
- Source commit: `a4e189c94cf15366c02a3a2315d596b05ccddc51`; test commit: `7f6d416fb257667494355151c5b923b86aa25b4f`. Checkpoint updated in `docs/DEVELOPMENT_CHECKPOINT.md`.
- Exact-head formatter run `52609262485` passed and generated `88d7c36`; tests run `52609438993` is queued and MySQL run `52609443291` is in progress. Security audit runs `52609262503` and `52609450437` failed on locked Composer advisories: two high alerts for `egulias/email-validator 4.0.5`, one medium alert for `league/commonmark 2.11.1`, and one low alert for `nette/utils 4.1.6`. No dependency files were changed in this UX slice.
- Continue exact-head tests and MySQL verification, then address remaining operational guide coverage and the broader keyboard, screen-reader, mobile and WCAG acceptance inventory.


## Assistant 2 UX — 131-page technical acceptance gate — 2026-12-29

- Owner-requested scope was reconciled to rows 1–131 of `docs/UI_PAGE_INVENTORY.md`; row 132 (`resources/js/pages/workspaces/webhooks/index.tsx`) remains outside this specific scope. Current tree has 169 TSX page modules; the static inventory has 132 rows.
- Verified all 131 scoped paths are present in the current `development` tree.
- Added `tests/Frontend/DesignSystem/ui-page-inventory.test.mjs` and wired it into `test:frontend:contracts`. It checks exact 1–131 scope, order, unique paths, file existence, exclusion of row 132, and generated Runtime Route Inventory integrity when available.
- Commits: test `2d681bf7e1104164cba7184fc4e6350af07baac8`; package test wiring `846b14ccea87f6fe2fdba5820d6ad65d1b5ca871`.
- Existing baseline CI: tests run `52609438993` passed on code SHA `88d7c3658371e809dbbd3d5ecf73f8e3e53612b6`; SQLite/PHPUnit, migration rollback/reapply, frontend contracts, static quality, OpenAPI and frontend build passed. MySQL run `52609443291` passed on a docs-only descendant with identical product code. Runtime artifact counted 755 routes and zero unresolved controller/method targets. Assistant4 Browser subjob passed but is not 131-page browser acceptance.
- Security audit `52609659906` failed due to two High advisories on `egulias/email-validator 4.0.5`, one Medium on `league/commonmark 2.11.1`, one Low on `nette/utils 4.1.6`, and three abandoned packages.
- New exact-SHA CI for `846b14c` was pending at ledger creation: tests `52611837756`, formatter `52611837669`, security audit `52611837685`, Growth validation `52611837764`, WAMP AI setup `52611837663`.
- **Acceptance remains Partial / Blocked**, not complete: per-page route-to-controller-policy mapping, role/tenant tests, actual 3-breakpoint browser review, RTL/LTR, Light/Dark, page states, keyboard/focus, screen reader and WCAG 2.2 AA are not yet independently evidenced for all 131 pages. Detailed ledger is `docs/UX_131_PAGE_ACCEPTANCE_CHECKPOINT.md`.
- Main remains `0339f608ea3055254128e7008210a1311838a14d`; no merge/rebase or change to main.
- NEXT_ACTION: poll exact-SHA gates; then map each listed Inertia page to runtime route/middleware/controller/policy and add targeted browser/authorization evidence without marking pages complete prematurely.


## Assistant 2 UX — 131-page inventory lint correction — 2026-12-29

- CI Growth validation `52611837764` found four `no-floating-promises` warnings in the new `ui-page-inventory.test.mjs`: each `node:test` registration returns a Promise and must be awaited.
- Fixed all four registrations with top-level `await test(...)`. Code commit: `8f1ad6ad4351d7501dbbde4b4750de09e2102e4f`.
- Formatter run `52612335891` passed. Tests `52612336037` remain queued and MySQL 8.4 `52612336001` remains in progress on the fixed source SHA. Security audit `52612345879` failed on the same SHA because the existing Composer advisories persist.
- Acceptance remains Partial / Blocked; visual/browser/WCAG and per-page policy evidence remains outstanding. The durable checkpoint and ledger were refreshed.
- NEXT_ACTION: poll the exact SHA test/MySQL runs, resolve evidence-backed issues, then continue route/controller/policy mapping and per-page browser/accessibility verification.


## Assistant 2 UX — Runtime page mapping + dependency audit remediation — 2026-12-29

- Branch: `development`; current source HEAD: `95379babd315d675dd741b474c14673c78fbfdb9`; main untouched at `0339f608ea3055254128e7008210a1311838a14d`.
- Added runtime Inertia page-to-route exporter and CI artifact step. It captures page component → route(s), methods, controller/action, effective middleware, source lines and static authorization call signals. Pages without direct links remain explicitly source-only/unmapped.
- Enforced route inventory and page-map JSON artifacts in the frontend contract test instead of allowing a skip when missing.
- Fixed actual CI failure: `Undefined array key acceptance_status` while summarizing unmapped pages; corrected inline status projection. Commit `95379babd315d675dd741b474c14673c78fbfdb9`.
- Security fix commit `9f376f78e7fc6d763e83dca23f073be22e906411`: Composer lock only changed 3 vulnerable packages to `egulias/email-validator 4.0.7`, `league/commonmark 2.12.1`, `nette/utils v4.1.7`; `composer.json` and content hash remained unchanged. Security Audit `52614979848` passed on SHA `6d0d946` and audit `52614455068` passed on `9f376f7`.
- Growth validation `52614455080` passed: dependency security audit, backend tests, MySQL 8.4 migrations/tests, frontend build/type checks.
- Formatter run `52614964475` passed. Full quality run `52614974133` failed at page exporter because the unmapped-page summary read a field that had not been propagated into a copied array; fixed. Fresh tests `52615584892` and security `52615592483` are pending/in progress on current SHA `95379ba`.
- Earlier full quality job `52613650771` on `ce3817a` completed all PHPUnit, migrations, frontend, static and OpenAPI steps successfully, but overall workflow was cancelled because optional AI/browser jobs were cancelled; not exact-current-HEAD acceptance.
- Acceptance remains Partial/Blocked; the 131-page runtime artifact and per-page policy/browser/accessibility evidence are the next gates. No merge/rebase; PR #182 remains open; main unchanged.

## Continuation — UX route provenance, target integrity and browser smoke — 2026-12-29

- Branch: `development`; source HEAD at this update: `b958488a0f9f7a47e284b7cdc9198dc6353328d8`.
- Added inherited `web`-group middleware provenance to the runtime Inertia page-route exporter; the test now asserts `SetCurrentTenant` and `SetCurrentWorkspace` are inherited by mapped page routes. This is not a substitute for authorization/tenant isolation tests.
- Corrected route alias semantics: re-export-only page modules no longer receive synthetic duplicate Laravel route rows. They are tracked separately with their canonical component and remain explicitly classified.
- Added a registry-driven test that checks every route Spotlight target resolves to a JSX anchor in real page/shared UI sources.
- Added a real Chromium/Vite module-import smoke test over the 131 requested page modules, with fixture RTL metadata, desktop/mobile viewport change and Axe on the fixture. The test only imports modules; it does not render each real Inertia page or claim page-specific WCAG compliance.
- Validation at this source head: Security Audit `52622840192` **success**; formatter `52622769174` **success** on parent `b9377cb` (current source includes only its Oxfmt descendant); Tests `52622833047` **pending**; MySQL 8.4 `52622836618` **in progress**, migration step running, test/rollback steps pending.
- Next: inspect the fresh artifact after exact-head CI, complete route-to-policy and tenant/branch isolation assertions, render real pages with role-scoped fixtures, then perform responsive, RTL/LTR, theme, keyboard, screen-reader and WCAG 2.2 AA review. Keep the 131-page ledger Partial until those checks are evidenced.
- `main` remains unchanged; no merge or PR integration.


## Assistant 2 UX — exact runtime map and inherited web middleware — 2026-12-29

- Branch `development`, source SHA `b8502bf89fad776a050e3b40156822405f133184`; main unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- Corrected the middleware class import normalization that previously truncated `SetCurrentTenant`; exact runtime artifact `18187886895` confirms all 121 emitted UI page-route rows inherit account-active, locale, current-tenant and current-workspace middleware.
- Runtime map: 131 requested pages; 114 direct route-linked modules; 121 route rows; 25 aliases (9 with their own direct route, 16 resolved by canonical re-export only); one legacy Welcome module without current route; zero unresolved Inertia render targets; 38 out-of-scope render targets; two dynamic prefixes.
- Route/tenant middleware contract assertions now apply to each emitted page route. Existing tenant isolation, branch-membership and module permission feature tests are documented as supporting tests, not as evidence that all page actions have passed policy tests.
- Formatter `52623868855` and Security Audit `52623876162` passed. Qwen3.5 real inference/tool-call and Piper/Faster-Whisper round-trip jobs passed. Full Tests `52623868845` remained in progress (SQLite PHPUnit and browser jobs); MySQL `52623869138` migrations passed while the MySQL suite and rollback/reapply remained in progress.
- Browser acceptance currently imports all 131 modules and validates module exports; the Axe check applies to a standalone fixture. Real production page rendering and individual WCAG checks remain outstanding.
- Acceptance remains Partial / Blocked; next: complete the exact-head CI suite, then use route/controller/service mapping for page-scoped policy tests and real rendered browser fixtures.

## Assistant 2 UX — 131-page route acceptance continuation — 2026-12-29

- Latest development HEAD: 1baa0ccd1ca6a5cd36c5470bb0f3b98ed65443ee; code HEAD for pending CI: 9ca3e8496671a337c73bd434f7f9145a00cabe29. Main unchanged: 0339f608ea3055254128e7008210a1311838a14d.
- Runtime artifact 18188762185 (run 52625529870, source fa05266) records 114 direct route-linked modules, 16 alias-only, 1 legacy Welcome module, 25 aliases total (9 with their own route), 121 mappings, 0 unresolved literal targets, 38 valid out-of-scope targets and 2 dynamic prefixes.
- Found and fixed a missed Workspace profile boundary for the branch-scoped Hospitality reports route in f47070c; the security regression test now checks a retail workspace is forbidden from workspaces.hospitality.reports.
- Page-route frontend contracts validate account-active, locale, current tenant/workspace web middleware, authentication/guest, Vertical profile/entitlement gates, platform-admin route boundary and route identity/parameters. Existing feature tests cover workspace route guards, tenant isolation, branch membership isolation and profile-family enforcement.
- Added tests/Feature/Landing/PublicLandingPageTest.php to verify the current / route renders Blade landing.index with RTL markup, a skip link, main landmark and reduced-motion behavior; legacy welcome.tsx is not the active homepage.
- The page ledger was rewritten for all 131 rows: direct runtime route, canonical alias or legacy home replacement. 131 Chromium module imports are wired into CI; Axe currently checks only its dedicated fixture, not every rendered page.
- Exact-code CI on 9ca3e849: Security Audit 52626937148 success; Tests 52626928884 queued; MySQL 8.4 52626928910 in progress. Full Tests and a fresh page-route artifact must finish on a code head after the Hospitality reports fix.
- Do not mark the 131 pages finally accepted yet. Real page mounting with role-scoped fixtures, production props, responsive/theme/RTL/LTR, keyboard/screen-reader and page-specific WCAG 2.2 AA remain outstanding. No merge and no main changes.


## UX 131 continuation — verified state — 2026-12-29

- Active branch: `development`. Code HEAD at this checkpoint: `125fe455c8f8aab62cf3f933d6ed3c47303911ae`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not changed.
- The 131-page browser workflow was upgraded from module-only checks to mount the real Inertia page modules inside the same shared application layouts and wrappers used by `resources/js/app.tsx`. It supplies isolated synthetic auth, workspace, branch, account, permission and Inertia props; maps each page to its runtime Laravel route (or canonical alias route); blocks every non-read-only HTTP method and every off-origin request; checks RTL/light desktop, LTR/dark mobile, RTL/light tablet, and runs per-page Axe scans on desktop/mobile.
- The first real-mount run `52631100355` on code SHA `2f057ad` produced an evidence artifact but exposed bad fixture coverage and an invalid Axe invocation. Its count of 90 mounted pages / 44 Axe violations is historical only; it is not acceptance evidence for current HEAD.
- Run `52633695447` on `98978744577f6c862a6525fa18a74b7fbf0f3e87` completed failed with 0 mounts because the new test referenced an undefined `routePage` variable for all 131 rows. The route evidence reference was corrected in `125fe455` to use the page's actual `routeEvidence` record. The corresponding exact-HEAD rerun `52634068289` is in progress at checkpoint time; SQLite migrations and runtime route inventory passed, TypeScript-derived fixture generation passed, pinned Playwright/Axe and Chromium installs passed, Vite fixture server started, and the 131-page browser loop is running. No 131-page pass is claimed yet.
- Security Audit `52634068330` on `125fe455` succeeded. Tests `52634068401` and MySQL 8.4 `52634068356` were queued/in progress at checkpoint time; no full suite or MySQL rollback/reapply pass is claimed.
- UX fixes committed on `development` include: removal of invalid `aria-expanded` from the Persian date text input while retaining it on the calendar trigger; keyboard-scrollable and named data-table regions across Growth, financial analytics, loyalty, payroll and SMS pages; explicit label for Growth Leads stage filtering; removal of dangling payroll `aria-controls`; valid definition-list child markup for tax-invoice fiscal assignment; and improved light/dark warning/error/status contrast on Growth, hospitality reservation, branches, invitation and data-import surfaces.
- The runtime route map continues to separate 114 direct route-linked modules, 16 alias-only modules and one legacy Welcome module; alias-only pages must use their canonical component/route rather than fabricated Laravel routes. The accepted scope remains inventory rows 1–131 only; row 132 `workspaces/webhooks/index.tsx` is outside this task.
- Acceptance is **PARTIAL / BLOCKED**. Per-page real render success, all responsive and theme variants, route/service authorization and tenant/branch isolation, keyboard/screen-reader checks, and WCAG 2.2 AA must be evidenced before any row is marked accepted. Use the latest uploaded workflow artifact, not historical fixture counts, to select the next fixes.
- PR #182 remains open and unmerged. Do not merge, rebase or change `main` without explicit authorization.


## UX 131 continuation — verified checkpoint — 2026-12-29

- Active branch: `development`. Code and CI commits through this checkpoint: `4f96f05dfeb4f0839294cdd38faf261bd0b349f8`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no commit, push, merge, or direct edit was made to `main`.
- PR #182 remains open and unmerged. No PR or branch was merged.
- Committed work since the previous UX checkpoint:
  - `125fe455`: fixed browser test route lookup to use the current page's route evidence.
  - `037cdc0b`: recorded the initial 131-page browser acceptance checkpoint.
  - `b6ff0729` / `817106f1`: added component error stack reporting and one-page diagnostic mode.
  - `78a3e066`: supplied navigation usage metadata required by the real app shell.
  - `80dddc67`: made fixture merging preserve type-compatible synthetic base props when generated fixture values have incompatible shapes.
  - `0f7ef60e`: added representative personal and archived workspace fixtures.
  - `454cd2b9`: aligned Chromium's timezone with the synthetic account timezone, preventing an attempted timezone PATCH during read-only acceptance.
  - `8f1f7eef`: restored the full 131-page run after single-page diagnosis.
  - `ed0f86a6`: separated contextual-help sheet scrolling content from a persistent footer so help links remain fully visible and tappable.
  - `a650fb2d`: repository formatter normalized the contextual-help JSX.
  - `4f96f05d`: changed the development frontend formatter's push guard to fast-forward-only; when remote development has advanced beyond the checked-out `GITHUB_SHA`, it now stops instead of rebasing or force-pushing.
- Files touched during this continuation: `tests/Browser/UX131/harness.ts`, `tests/Browser/UX131/ux131.browser.test.mjs`, `.github/workflows/ux131-acceptance.yml`, `resources/js/components/contextual-help.tsx`, and `.github/workflows/development-frontend-format.yml`; formatter changes to the contextual-help file are included in `a650fb2d`.
- Acceptance workflow history:
  - Older full attempts exposed fixture/test-harness issues, not 131 distinct product failures: an undefined route variable, missing navigation usage data, incompatible workspace fixture shapes, and a synthetic timezone mismatch. Those causes were corrected in the commits above.
  - Focused Chromium diagnostic `52636685886` on `454cd2b9` succeeded for the real dashboard component: desktop RTL/light, mobile LTR/dark, and tablet RTL/light all mounted; no browser errors, execution errors, horizontal overflow, blocked mutation requests, or blocked external requests. Axe found one desktop target-size issue in the contextual-help documentation link; the footer layout was then revised in `ed0f86a6` and formatted in `a650fb2d`, pending full-suite verification.
  - Full 131-page browser acceptance run `52637323750` on `ed0f86a6` is in progress at checkpoint time. It must complete and its artifact must be inspected before any page is marked accepted. The last full attempt `52637195626` on `8f1f7eef` was cancelled during browser dependency installation and provides no acceptance result.
  - Historical partial run `52634068289` examined 131 inventory rows but mounted only 9 because the shared fixture had not yet been corrected. Its Axe findings included an auth-brand accessible-name mismatch; treat this as an outstanding review item, not final 131-page evidence.
- Runtime route coverage remains 114 direct route-linked modules, 16 alias-only modules and one legacy Welcome module for the 131-row scope. Alias-only entries must use their canonical component/route. Inventory row 132, `workspaces/webhooks/index.tsx`, remains outside scope.
- Verified CI as of checkpoint: security audit `52637645411` succeeded on `4f96f05d`; frontend formatter/validation `52637637319` succeeded on `4f96f05d`. General test run `52637401142` and MySQL 8.4 run `52637404847` are still in progress on code-equivalent `a650fb2d`. No full test-suite or MySQL rollback/reapply success is claimed yet.
- Acceptance status: **PARTIAL / IN PROGRESS**. Still required: inspect the full 131-page report, fix page mount or Axe findings, rerun browser acceptance to a clean result, validate keyboard/screen-reader behavior and route/service/tenant/branch isolation, and verify all relevant test and migration workflows.
- Next action: inspect artifact from `52637323750` when it completes; use exact page-path evidence to fix the remaining issues, then rerun the 131-page workflow. Keep changes on `development`; do not merge PR #182 or change `main` without explicit permission.


## UX 131 continuation — acceptance gates and latest run — 2026-12-29

- Active branch: development. Code HEAD for this checkpoint: 14e040526f320e200e9eaf28bd0c37aaff80d2bf. Protected main remains 0339f608ea3055254128e7008210a1311838a14d; no commit, push, merge, or direct edit was made to main.
- PR #182 remains open and unmerged. No PR or branch was merged.
- Changes committed after the previous checkpoint:
  - c92f758c: removed all 10 lint warnings from the UX131 harness/exporter and page inventory contract: unnecessary template-literal backtick escapes, unhandled Promise, default sort comparisons, and TypeScript system method references.
  - 2ac75997: repository Oxfmt output for the corrected UX131 tooling.
  - 5d8ecdbd: fixed auth-brand accessible-name mismatch by including visible “Lenya” text in its link name.
  - adc35794: repaired the auth-brand regression test implementation after the first draft contained a malformed regex literal.
  - 9e2ef2b0: repository Oxfmt output for that contract test.
  - 7cbdaf6f: improved workspace switcher accessible labels with workspace name, tenant name and workspace type; added full-width 44px focus-visible touch targets to Industry Pack and Branding navigation links.
  - d21b51c7: supplied tenantName in the real browser fixture's availableWorkspaces data to match the actual Inertia contract.
  - 14e04052: made full 131-page browser acceptance strict: exact 114 direct routes / 16 aliases / 1 legacy page, 131 mounts, two Axe scans per page, zero browser/execution errors, zero horizontal overflow, and zero WCAG 2.2 AA Axe violations are now required.
- The 131-page route and authorization inventory still covers exactly rows 1–131; row 132 resources/js/pages/workspaces/webhooks/index.tsx remains outside scope.
- Browser evidence history:
  - The earlier partial report from 52634068289 mounted only 9 of 131 pages because navigation fixtures were incomplete. Its 14 Axe violations were all the repeated label-content-name-mismatch on seven auth pages, each in desktop and mobile. The visible Lenya brand is now included in the accessible name, with a regression contract.
  - Focused dashboard diagnostic 52636685886 succeeded for desktop RTL/light, mobile LTR/dark and tablet RTL/light, with no browser errors, overflow, blocked mutations or off-origin requests. Its contextual-help touch-target finding was addressed by the fixed footer, full-width documentation links and scrollable content committed in ed0f86a6.
  - Full run 52639431826 on 5d8ecdbd was cancelled when a later development commit arrived during the browser loop. Its artifact did not contain page-acceptance.json; no page count or acceptance result is claimed from that run.
  - Current full browser run 52640129428 on 14e04052 is in progress at the 131-page mount/Axe stage. Its result and uploaded artifact have not yet been inspected.
- CI for exact code SHA 14e04052: Security Audit 52640136400 succeeded. General tests 52640129381 are running (full SQLite suite plus Assistant 4 browser, speech round-trip and live inference jobs). MySQL 8.4 52640129371 is running the complete Laravel suite. No full-suite or MySQL rollback/reapply success is claimed yet.
- MySQL run 52639580071 on 9e2ef2b0 was cancelled while its complete MySQL test suite was running; the always-run migration rollback/reapply step then failed with an existing-table error. This was an interrupted run and is not treated as a completed migration regression result. The clean exact-head run 52640129371 is the current evidence source.
- Acceptance status remains PARTIAL / IN PROGRESS. Still required: inspect the latest 131-page artifact, fix every page mount/Axe/overflow issue, rerun until strict gates pass on a stable SHA, and complete route/service authorization, tenant/branch isolation, keyboard/focus and manual screen-reader acceptance. Automated Axe does not replace manual assistive-technology testing.
- Next action: wait for current jobs to report their actual outcomes, inspect the per-page artifact from 52640129428, fix exact page-path findings, then rerun strict acceptance without pushing unrelated changes during the run. Keep all work on development; do not merge PR #182 or change main without explicit permission.


## UX 131 continuation — test fixes and active acceptance — 2026-12-30

- Active branch: `development`. Current code head before this checkpoint: `689b38d61836236e79cb78c0a94ab0d7dc4ddaa8`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no change was made to main. PR #182 remains open and unmerged.
- New UX/test commits since the prior checkpoint:
  - `11177c3a`: TypeScript fixture generation now emits valid JSON for string-backed import fields including `source_data` and `errors`, rather than the generic Persian sample string.
  - `579f939f`: fixed the Spotlight registry contract test to locate the shared operational-report helper by its actual `const reportTourTarget = (...)` declaration; the test also verifies its three real JSX anchors and all four vertical wrappers (gaming, hospitality, restaurant, store).
  - `194cc478`: replaced a hard-coded Persian accessible name on the Personal Finance monthly-trend scroll region with the existing localized `trend.title` translation key, preserving the region landmark without embedding Persian text in the page component.
  - `689b38d6`: repository Oxfmt only reformatted the Personal Finance region element; it did not alter behavior.
- Verified from current source: all three shared report Spotlight anchor expressions are present; each of the four wrappers supplies its corresponding `contextualTour`; the Personal Finance reports page contains no Arabic/Persian script literals and uses the localized region label.
- Previous broad contract run `52644558047` (head `19bfed99`) reported 774/776 frontend contracts passing. The two failing cases were the report Spotlight matcher (it searched for a function declaration although the implementation is a const arrow function) and the hard-coded Persian region label. Both causes are corrected in `579f939f` and `194cc478`; the exact-head full tests run `52646140976` on `689b38d6` is currently in progress, with the full SQLite PHPUnit stage running. Do not mark the two contracts green until this workflow completes.
- Browser acceptance: run `52645957451` on `194cc478` has completed setup (isolated SQLite migrations, runtime Laravel route export, TypeScript-derived props, Playwright/Axe install, Chromium and Vite startup) and is in the per-page browser mount/Axe stage for all 131 inventory entries. Its current step has not yet produced a final report artifact; no page-level pass is claimed yet. Run `52644973980` on `11177c3a` was cancelled when the branch advanced and its artifact contained only route inventory and generated props, not a page acceptance report.
- Prior fully populated report `52640129428` was from an older fixture revision: 131 rows examined, 107 mounted, 24 fixture/render failures, 144 Axe violations, zero browser errors and zero horizontal overflow. Those historical values are not accepted as current results. Follow-up fixes since then include route-aware fixture merging, personal/archived workspace records, browser timezone, valid import JSON fixtures, and the previous 12 named keyboard-scrollable regions, contrast fixes and fiscal definition-list fixes.
- MySQL 8.4 run `52646144053` on `689b38d6` has passed initial migrations and is currently running the complete Laravel test suite; migration rollback/reapply remains pending. Security audit `52646147308` on the same head succeeded. The general tests workflow `52646140976` is in progress (SQLite PHPUnit and Assistant 4 browser jobs). No full-suite or MySQL rollback/reapply success is claimed yet.
- Acceptance status remains **PARTIAL / IN PROGRESS**. Next action: inspect the final per-page artifact from `52645957451` after completion; apply only evidence-backed mount/Axe fixes, then rerun the 131-page workflow on a stable development head. Finish test and migration workflows, update this checkpoint with actual results, and complete route/service authorization, tenant/branch isolation, keyboard/focus and manual screen-reader acceptance. Automated Axe does not replace manual assistive-technology testing.
- Continue only on `development`. Do not merge PR #182, rebase or change `main` without explicit authorization.
