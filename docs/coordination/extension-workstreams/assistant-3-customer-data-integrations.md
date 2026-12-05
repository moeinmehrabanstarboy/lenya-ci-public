# وضعیت مأموریت دستیار سوم — داده مشتری، وفاداری و یکپارچه‌سازی‌ها

**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مجاز:** `assistant-3-customer-data-integrations`  
**شاخه مبنا در ایجاد:** `development@7eb2e93f94b959acce905d9d2f8a082d5eddf240`  
**آخرین HEAD کدِ اعتبارسنجی‌شده:** `241f5423b59edefe1ce6b28bd234b93743df4e3d`  
**PR:** #63 — باز و Draft؛ چهار Workflow اصلی روی HEAD کد موفق‌اند  
**وضعیت:** CI کد فعلی سبز است؛ هنوز تست محلی، بازبینی نهایی و تکمیل سناریوهای باقیمانده لازم است.

## 1. محدوده و قواعد مالکیت

تمام تغییرات این مأموریت فقط در `assistant-3-customer-data-integrations` انجام می‌شود. Commit توسعه‌ای جدید به‌صورت Merge Commit دووالدی فقط به شاخه کاری منتقل شد؛ `development` و `main` تغییر نکرده‌اند.

- `development`: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`
- `main`: `b76c84292493a9a5f5baa17396952be5247ae864`
- شاخه کاری نسبت به development: بیش از ۳۰۰ Commit جلوتر و صفر Commit عقب‌تر؛ تاریخچه همگام و بدون Force Push است.
- PR #63 باز، Mergeable و عمداً Draft است؛ هیچ Merge به development یا main انجام نشده است.

تغییر توسعه‌ای همگام‌شده شامل امکان ساخت اولین کالای فروشگاه با تعریف مستقیم واحد اندازه‌گیری، تست رگرسیون آن و پوشش آن در SQLite CI است.

## 2. وضعیت قابلیت‌ها

درصدها برآورد تکمیل پیاده‌سازی هستند، نه تأیید نهایی محصول. هیچ موردی ۱۰۰٪ اعلام نشده است.

| قابلیت | تکمیل پیاده‌سازی | وضعیت و باقی‌مانده |
|---|---:|---|
| باشگاه مشتریان و وفاداری | ۷۰٪ | برنامه، سطح‌ها، عضویت، دفتر امتیاز append-only، امتیاز فروش، مصرف/بازگردانی امتیاز، مرجوعی نسبی، پاداش، کمپین و انقضا پیاده شده‌اند؛ تست‌های مرجوعی چندمرحله‌ای، بدهی امتیاز و گزارش‌ها نیازمند تکمیل‌اند. |
| پیامک و رضایت | ۷۸٪ | Provider contract و HTTP adapter عمومی، رمزنگاری گیرنده/متن، قالب‌ها، صف، retry، سقف روزانه، رضایت تراکنشی/بازاریابی و callback امضاشده وجود دارد؛ تست رد امضای نامعتبر، callback معتبر و idempotency موفق است؛ Provider اختصاصی هر سرویس ایرانی و همه‌ی رویدادهای کسب‌وکار نیاز به تکمیل دارد. |
| وزن‌کشی دستی | ۸۵٪ | وزن ناخالص/ظرف/خالص، تبدیل g/kg، ثبت اپراتور/زمان، اثر مقدار واقعی بر سند و snapshot نهایی پیاده شده؛ فرم ویرایش تمام سناریوهای سند پیش‌نویس و تست گردش کامل خرید/فروش نیازمند تکمیل است. |
| ورود Excel/CSV | ۷۰٪ | Reader محدودشده CSV/XLSX، نگاشت ستون، preview، dry-run، تشخیص تکراری، سیاست skip/update/reject، تأیید صریح، Job و گزارش ردیفی وجود دارد؛ Adapter فعلاً Party و Product است و Adapterهای سایر منابع باید بر اساس نیاز تکمیل شوند. |
| خروجی Excel/CSV | ۷۵٪ | خروجی صف‌شده، چند Sheet، ستون/فیلتر، Party/Product/Inventory/Sales/Purchase/Ledger، Bundle، دانلود خصوصی و پاک‌سازی فایل منقضی اضافه شده؛ تست حجم بالا، مجوز هر Adapter و بازیابی Worker نیازمند تکمیل است. |
| API v1 | ۷۸٪ | توکن Bearer هش‌شده، Scope، لغو، انقضا، last-used، Audit و endpointهای Party/Product/Sales و Import/Export پیاده شده؛ تست هش توکن، Scope نامعتبر، Workspace دیگر، لغو فوری، انقضا و لغو عضویت Workspace افزوده شده؛ branch visibility، pagination/idempotency و OpenAPI نهایی هنوز نیازمند پوشش کامل‌اند. |
| Webhook | ۷۵٪ | HMAC، timestamp، deduplication، صف/retry، retry دستی محدود، HTTPS/443، allowlist دقیق، DNS resolution و pinning، IPv4 عمومی و redirect خاموش پیاده شده؛ تست صف، deduplication، allowlist رویداد و جداسازی Tenant موفق است؛ تست ارسال واقعی، امضای درخواست خروجی و retry دستی هنوز لازم است. |
| اتصال رویدادها | ۶۵٪ | فروش/مرجوعی، دریافت خرید، وفاداری، پرداخت دریافتنی/پرداختنی، سررسیدها و رخدادهای اقامت به Webhook وصل شده‌اند؛ SMS تنها با تطبیق یکتای Party و رضایت معتبر تراکنشی ارسال می‌شود. ثبت‌نام/تأیید هویت و رویدادهای دیگر هنوز کامل نیست. |

**برآورد کل توسعه محصول: ۷۲٪.** این درصد، درصد پیاده‌سازی است و نباید با تضمین کیفیت یا آمادگی Production اشتباه گرفته شود.

## 3. فایل‌ها و اجزای اصلی

### Loyalty
- `app/Services/Loyalty/LoyaltyService.php`
- `app/Http/Controllers/Workspaces/LoyaltyController.php`
- `resources/js/pages/workspaces/loyalty/index.tsx`
- `routes/loyalty.php`
- `app/Console/Commands/ExpireLoyaltyPoints.php`
- `app/Jobs/AwardLoyaltyCampaignJob.php`

### SMS و یکپارچه‌سازی
- `app/Services/Integrations/SmsProvider.php`
- `app/Services/Integrations/HttpSmsProvider.php`
- `app/Services/Integrations/SmsService.php`
- `app/Jobs/SendSmsJob.php`
- `app/Http/Middleware/VerifySmsDeliveryReportSignature.php`
- `app/Http/Controllers/Api/V1/SmsDeliveryReportController.php`
- `app/Services/Integrations/WebhookService.php`
- `app/Services/Integrations/WebhookUrlPolicy.php`
- `app/Http/Controllers/Api/V1/PublicWebhookController.php`
- `resources/js/pages/workspaces/sms/index.tsx`
- `resources/js/pages/workspaces/webhooks/index.tsx`

### وزن و عملیات
- `app/Support/Operations/WeightMeasurement.php`
- `app/Services/Operations/SharedOperationsService.php`
- `app/Http/Controllers/Workspaces/SharedOperationsController.php`
- `resources/js/components/workspaces/operations/operations-live-page.tsx`

### Import/Export
- `app/Services/DataExchange/SpreadsheetReader.php`
- `app/Services/DataExchange/SpreadsheetWriter.php`
- `app/Services/DataExchange/DataImportService.php`
- `app/Services/DataExchange/DataExportService.php`
- Adapterهای Party/Product/Inventory/Sales/Purchase/Ledger
- `app/Jobs/PrepareDataImportJob.php`
- `app/Jobs/ProcessDataImportJob.php`
- `app/Jobs/CreateDataExportJob.php`
- `app/Console/Commands/RecoverStuckDataExports.php`
- `app/Console/Commands/PruneExpiredDataExports.php`

### API و مستندات
- `app/Services/Integrations/ApiTokenService.php`
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Http/Middleware/RequireApiScope.php`
- `app/Http/Controllers/Api/V1/PublicApiController.php`
- `app/Http/Controllers/Workspaces/ApiTokenController.php`
- `routes/api.php`
- `routes/api-tokens.php`
- `docs/api/v1/openapi.yaml`

## 4. Migrationهای افزوده‌شده

- `2026_12_04_110000_create_customer_data_integration_modules.php`
- `2026_12_04_111000_create_api_idempotency_keys_table.php`
- `2026_12_04_112000_extend_data_exchange_tracking.php`
- `2026_12_04_113000_add_customer_integration_history_and_delivery_constraints.php`
- `2026_12_04_114000_add_webhook_manual_retry_counter.php`
- `2026_12_04_115000_add_data_import_error_message.php`
- `2026_12_04_116000_add_delivery_claim_timestamps.php`
- `2026_12_04_117000_add_export_processing_claim.php`
- `2026_12_04_118000_enforce_global_sms_provider_message_ids.php`

Migration اصلی برای self-FK دفتر امتیاز و مسیر SQLite که Triggerها را حفظ می‌کند اصلاح شده است. در Migration شماره ۱۱۸، وجود شناسه‌های تکراری Provider پیش از ساخت Unique بررسی و در صورت وجود، Migration متوقف می‌شود تا داده‌ها بی‌صدا حذف نشوند.

## 5. تست و CI — شواهد تأییدشده

روی کد HEAD `241f5423b59edefe1ce6b28bd234b93743df4e3d` چهار Workflow مربوط به PR #63 موفق شدند:

- **Tests:** موفق؛ SQLite regression، rollback/reapply، Static Quality، Frontend Contract و Build همگی سبز.
- **MySQL 8.4:** Migration، اجرای کامل Laravel و rollback/reapply موفق؛ **۵۴۹ تست موفق، ۱ تست Skip، ۳۸۶۰ Assertion**.
- **Security Audit:** موفق برای وابستگی‌های Composer و npm.
- **Payment Gateway:** Migration، تست‌های Vandar و بررسی قالب‌بندی موفق.

تست‌های جدید که در اجرای کامل MySQL تأیید شدند:
- API: توکن فقط به Workspace خودش دسترسی دارد؛ Scope نامعتبر رد می‌شود؛ انقضای توکن و تعلیق عضویت Workspace دسترسی را فوراً قطع می‌کند.
- SMS: رضایت لغوشده ارسال را متوقف می‌کند؛ آخرین رضایت معتبر ملاک است؛ callback با امضای نامعتبر رد و callback معتبر به‌صورت idempotent ثبت می‌شود.
- Webhook: جلوگیری از ثبت Delivery تکراری، رد Event خارج از allowlist و جلوگیری از ثبت رویداد برای Workspace متعلق به Tenant دیگر.
- Store: اولین کالا بدون واحد ازپیش‌ساخته‌شده ثبت می‌شود و واحد جدید همراه محصول ایجاد می‌گردد.

اصلاح Middleware API، Tenant را در هر درخواست از روی توکن معتبر بازیابی و در `finally` پاک‌سازی می‌کند؛ در نتیجه درخواست API مستقل از درخواست قبلی است و Context بین درخواست‌ها نشت نمی‌کند.

یک تست آزمایشی سقف retry دستی Webhook باعث خاتمه غیرعادی PHP worker شد؛ آن تست حذف شد و منطق موجود retry تغییر نکرد. تست‌های پایدار Webhook همچنان سبز هستند. محدودیت retry دستی باید با تست مستقل و کنترل‌شده دوباره پوشش داده شود.

**شکاف پوشش کشف‌شده در بازبینی زنده:** در شاخه فعلی تست Feature اختصاصی برای مسیرهای Data Import/Export وجود ندارد؛ بنابراین Dry Run/Confirm، انقضای دانلود، پاک‌سازی فایل و بازیابی Export هنوز فقط از روی کد بازبینی شده‌اند و نباید «تست‌شده» تلقی شوند.

تست محلی در این نشست اجرا نشده؛ checkout محلی در دسترس نبود. شواهد بالا از GitHub Actions روی HEAD کد ذکرشده است.

## 6. امنیت و ریسک‌های باز

1. تست سراسری Tenant/Workspace/Branch برای تمام APIها، Import/Export و Webhook هنوز کامل نیست.
2. تست هم‌زمانی Claim پیامک/Webhook/Export و رفتار Worker متوقف‌شده باید روی MySQL 8.4 اجرا شود.
3. callback پیامک باید انتقال وضعیت نهایی را idempotent نگه دارد و رویدادهای تکراری/با ترتیب معکوس را آزمایش کند.
4. Integration پیامک تنها با رضایت معتبر همان Party فعال می‌شود؛ مهمان اقامت بدون تطبیق یکتای Party و رضایت تراکنشی پیامک نمی‌گیرد.
5. Provider پیامک فعلاً عمومی است؛ Secret واقعی در Git قرار نمی‌گیرد و برای استفاده واقعی باید تنظیم محیطی معتبر ارائه شود.
6. Import/Export باید در داده‌های بزرگ از نظر حافظه، مدت اجرا، گزارش خطا، حذف امن فایل و بازیابی Worker تست شود.
7. Campaign/Rewards، انقضای امتیاز و مرجوعی چندمرحله‌ای به تست مالی/دفتر امتیاز بیشتری نیاز دارند.
8. شاخه کاری اکنون با development همگام است و صفر Commit عقب‌ماندگی دارد؛ بااین‌حال PR تا بازبینی نهایی و تأیید تست محلی Draft می‌ماند.

## 7. NEXT ACTION — ادامه الزامی

1. تکمیل تست‌های Import dry-run/confirm و Export expiry/recovery روی SQLite و MySQL.
2. افزودن سناریوهای Loyalty برای مرجوعی چندمرحله‌ای، بدهی امتیاز، انقضا و بازیابی دفتر امتیاز.
3. افزودن تست‌های Webhook برای HMAC خروجی، SSRF/DNS pinning، backoff و سقف retry دستی بدون اجرای واقعی شبکه.
4. تکمیل پوشش API برای Branch visibility، pagination و idempotency.
5. تکمیل Providerهای پیامک متناسب با سرویس‌های واقعی و تست تمام رویدادهای کسب‌وکار.
6. تکمیل تست هم‌زمانی Claim پیامک/Webhook/Export و بازیابی Worker متوقف‌شده.
7. بازبینی نهایی مجوزها، Tenant isolation و مستندات OpenAPI.
8. پس از انجام تست محلی و تأیید کاربر، PR را از Draft خارج کن؛ این شاخه را خودت Merge نکن.

**آخرین کار تکمیل‌شده:** افزودن تست callback امضاشده SMS، پوشش چرخه عمر توکن API، اصلاح ثبت اولین کالای فروشگاه با واحد جدید، همگام‌سازی تاریخچه و سبز شدن چهار Workflow روی HEAD کد.  
**بازبینی زنده ۲۰۲۶-۱۲-۰۴:** HEAD شاخه `5dd9f33e442acfc6bfbee7877d99334b338ded46`؛ مقایسه با `development@d811ca0c6881a2ab9281a9a030ce6f978f34e58a` برابر ۳۰۳ جلو و صفر عقب؛ PR #63 باز، Draft و mergeable؛ `main@b76c84292493a9a5f5baa17396952be5247ae864` بدون تغییر. چهار Workflow موفق روی کد `241f5423b59edefe1ce6b28bd234b93743df4e3d`: Tests `47478792357`، MySQL `47478792359`، Payment Gateway `47478792286` و Security Audit `47478792309`. Commit مستندات جدید باعث اجرای مجدد Tests با وضعیت queued شده و هنوز نتیجه نهایی آن در دسترس نیست. 
**اولین اقدام بعدی:** تکمیل تست‌های Import/Export و Loyalty edge cases و پوشش کامل‌تر Webhook/API.
