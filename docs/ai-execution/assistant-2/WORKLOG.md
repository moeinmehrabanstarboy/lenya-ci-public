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

