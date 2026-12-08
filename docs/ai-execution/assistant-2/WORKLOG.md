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
