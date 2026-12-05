# وضعیت مأموریت دستیار سوم — داده مشتری، وفاداری و یکپارچه‌سازی‌ها

**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مجاز:** `assistant-3-customer-data-integrations`  
**شاخه مبنا در ایجاد:** `development@7eb2e93f94b959acce905d9d2f8a082d5eddf240`  
**آخرین HEAD کدِ اعتبارسنجی‌شده:** `81d514d8d19040fc6818dce84675fdd0f3d6805f` (تغییرات گزارش وفاداری بعدی هنوز تست نشده‌اند)  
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
| باشگاه مشتریان و وفاداری | ۷۰٪ | برنامه، سطح‌ها، عضویت، دفتر امتیاز append-only، امتیاز فروش، مصرف/بازگردانی امتیاز، مرجوعی نسبی، پاداش، کمپین و انقضا پیاده شده‌اند؛ تست مرجوعی چندمرحله‌ای با امتیاز مصرف‌شده، ایجاد بدهی منفی و جبران آن با امتیاز فروش بعدی روی MySQL 8.4 موفق است؛ گزارش‌های مالی/تحلیلی و سناریوهای هم‌زمانی دفتر هنوز نیازمند تکمیل‌اند. |
| پیامک و رضایت | ۷۸٪ | Provider contract و HTTP adapter عمومی، رمزنگاری گیرنده/متن، قالب‌ها، صف، retry، سقف روزانه، رضایت تراکنشی/بازاریابی و callback امضاشده وجود دارد؛ تست رد امضای نامعتبر، callback معتبر و idempotency موفق است؛ Provider اختصاصی هر سرویس ایرانی و همه‌ی رویدادهای کسب‌وکار نیاز به تکمیل دارد. |
| وزن‌کشی دستی | ۸۵٪ | وزن ناخالص/ظرف/خالص، تبدیل g/kg، ثبت اپراتور/زمان، اثر مقدار واقعی بر سند و snapshot نهایی پیاده شده؛ فرم ویرایش تمام سناریوهای سند پیش‌نویس و تست گردش کامل خرید/فروش نیازمند تکمیل است. |
| ورود Excel/CSV | ۷۰٪ | Reader محدودشده CSV/XLSX، نگاشت ستون، preview، dry-run، تشخیص تکراری، سیاست skip/update/reject، تأیید صریح، Job و گزارش ردیفی وجود دارد؛ Adapterهای Party و Product پوشش داده شده‌اند؛ تست Feature کامل Dry Run، گزارش ردیفی و Confirm روی SQLite/MySQL موفق است؛ Adapterهای سایر منابع، بارگذاری حجیم و بازیابی Worker Import هنوز نیازمند تکمیل‌اند. |
| خروجی Excel/CSV | ۷۵٪ | خروجی صف‌شده، چند Sheet، ستون/فیلتر، Party/Product/Inventory/Sales/Purchase/Ledger، Bundle، دانلود خصوصی و پاک‌سازی فایل منقضی اضافه شده؛ تست انقضا، دانلود خصوصی، حذف فایل منقضی و بازیابی Export متوقف‌شده روی SQLite/MySQL موفق است؛ تست حجم بالا، مجوز هر Adapter و بازیابی هم‌زمان چند Worker نیازمند تکمیل است. |
| API v1 | ۷۸٪ | توکن Bearer هش‌شده، Scope، لغو، انقضا، last-used، Audit و endpointهای Party/Product/Sales و Import/Export پیاده شده؛ تست هش توکن، Scope نامعتبر، Workspace دیگر، لغو فوری، انقضا و لغو عضویت Workspace افزوده شده؛ Pagination و idempotency نوشتن Party با replay پاسخ و رد payload متعارض روی SQLite/MySQL تست شده‌اند؛ branch-level policy و تکمیل انطباق OpenAPI هنوز باقی است. |
| Webhook | ۷۵٪ | HMAC، timestamp، deduplication، صف/retry، retry دستی محدود، HTTPS/443، allowlist دقیق، DNS resolution و pinning، IPv4 عمومی و redirect خاموش پیاده شده؛ تست HMAC خروجی با بدنه دقیق و timestamp، backoff پاسخ 503، سقف سه retry دستی، deduplication، allowlist رویداد و Tenant isolation روی SQLite/MySQL موفق است؛ تست‌های concurrency، DNS rebinding/redirect و ارسال با Provider واقعی هنوز لازم‌اند. |
| اتصال رویدادها | ۶۵٪ | فروش/مرجوعی، دریافت خرید، وفاداری، پرداخت دریافتنی/پرداختنی، سررسیدها و رخدادهای اقامت به Webhook وصل شده‌اند؛ SMS تنها با تطبیق یکتای Party و رضایت معتبر تراکنشی ارسال می‌شود. ثبت‌نام/تأیید هویت و رویدادهای دیگر هنوز کامل نیست. |

**برآورد کل توسعه محصول: ۷۸٪.** این درصد، درصد پیاده‌سازی است و نباید با تضمین کیفیت یا آمادگی Production اشتباه گرفته شود.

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

روی کد HEAD `81d514d8d19040fc6818dce84675fdd0f3d6805f` هر چهار Workflow مربوط به PR #63 موفق شدند:

- **Tests:** موفق؛ SQLite regression، rollback/reapply، Static Quality، Frontend Contract و Build همگی سبز.
- **MySQL 8.4:** Migration، اجرای کامل Laravel و rollback/reapply موفق؛ **۵۶۰ تست موفق، ۱ تست Skip، ۳۹۴۲ Assertion**.
- **Security Audit:** موفق برای وابستگی‌های Composer و npm.
- **Payment Gateway:** Migration، تست‌های Vandar و بررسی قالب‌بندی موفق.

### پوشش جدید Data Exchange
- چهار تست Feature: CSV Party upload/mapping، Dry Run با شمارنده و گزارش ردیفی، جلوگیری از Confirm پیش از اعتبارسنجی، Confirm و پردازش واقعی ردیف معتبر.
- Export: ساخت فایل، دانلود مجاز پیش از انقضا، رد دانلود منقضی، حذف فایل خصوصی و ثبت وضعیت expired.
- بازیابی Export: تشخیص claim قدیمی و قرار دادن Job مجدد در صف.
- تمام این سناریوها روی SQLite و MySQL 8.4 موفق شدند.

### پوشش جدید وفاداری
- مرجوعی چندمرحله‌ای، برگشت متناسب امتیاز کسب‌شده و بازگردانی متناسب امتیاز مصرف‌شده.
- ایجاد مانده منفی پس از مرجوعی خریدی که امتیاز آن قبلاً در خرید دیگر خرج شده بود.
- تسویه مانده منفی با امتیاز کسب‌شده از فروش بعدی.
- انقضای امتیاز به‌صورت append-only و جلوگیری از انقضای دوباره.
- سناریوهای جدید در MySQL 8.4 موفق‌اند.

### پوشش جدید Webhook
- امضای HMAC خروجی با `timestamp.body` و همان بدنه JSON ارسال‌شده.
- Retry backoff برای پاسخ 503 و کنترل پنجره اول 60 ثانیه.
- سه retry دستی مجاز و رد تلاش چهارم، همراه با Audit.
- deduplication، allowlist رویداد و جلوگیری از ثبت Delivery برای Tenant دیگر.
- شش تست Feature Webhook در SQLite و MySQL 8.4 موفق‌اند.

### پوشش جدید API
- Pagination پایدار با metadata صفحه، تعداد و اندازه صفحه.
- replay درخواست ایجاد Party با همان Idempotency-Key و بازگرداندن همان شناسه.
- رد payload متفاوت برای کلید تکراری با پاسخ 409 و عدم ایجاد رکورد دوم.
- محدودیت Scope، hash توکن، لغو فوری، انقضا و تعلیق عضویت Workspace همچنان تست می‌شوند.

### اصلاح‌های واقعی حین تست
1. import جاافتاده Jobهای Prepare/Process Import و Create Export اضافه شد.
2. دسترسی به فیلتر `branch_id` در Export بدون مقدار پیش‌فرض اصلاح شد.
3. تعارض property تکراری `$afterCommit` با Trait لاراول `Queueable` در شش Job برطرف شد؛ تنظیم after-commit اکنون با API خود Trait انجام می‌شود.
4. dispatch صف Data Exchange به Bus facade منتقل شد تا queued jobها از مسیر قابل آزمون و یکسان عبور کنند.

**شناسه Workflowهای موفق روی کد بالا:**
- Tests: `47485278746`
- MySQL 8.4: `47485278709`
- Payment Gateway: `47485278789`
- Security Audit: `47485278717`

تست محلی در این نشست اجرا نشده؛ checkout محلی در دسترس نبود. شواهد بالا از GitHub Actions هستند و تأیید نهایی محلی همچنان بر عهده کاربر است.

## 6. امنیت و ریسک‌های باز

1. تست سراسری Tenant/Workspace/Branch برای تمام APIها، Import/Export و Webhook هنوز کامل نیست. Party و Product در ساختار فعلی کاتالوگ Workspace هستند و `branch_id` مستقل ندارند؛ endpoint طرف‌حساب برای توکن دارای محدودیت شعبه فعلاً fail-closed است تا داده ناخواسته افشا نشود.
2. تست هم‌زمانی Claim پیامک/Webhook/Export و بازیابی Worker متوقف‌شده باید با چند Worker واقعی و MySQL 8.4 گسترش یابد.
3. callback پیامک به تست تکرار، رویدادهای خارج از ترتیب و انتقال‌های چندباره وضعیت نیاز دارد.
4. Provider پیامک فعلاً عمومی است؛ اتصال اختصاصی و پیکربندی عملیاتی Providerهای منتخب و secrets محیطی باقی است. هیچ Secret واقعی نباید Commit شود.
5. Import/Export باید با فایل‌های بزرگ از نظر حافظه، مدت اجرا، گزارش خطا، حذف امن فایل و بازیابی Worker آزمون شود.
6. وفاداری به پوشش کامل کمپین‌ها، پاداش‌ها، گزارش‌های مالی و هم‌زمانی تغییر مانده نیاز دارد.
7. Webhook هنوز به تست‌های مقاوم در برابر DNS rebinding، redirect غیرمجاز، خطاهای طولانی و concurrency نیاز دارد؛ تست HMAC و backoff فعلی جایگزین تست ارسال عملیاتی با Endpoint واقعی نیست.
8. مستندات OpenAPI باید با تمام endpointها، Scopeها، پاسخ‌های خطا، Pagination و idempotency تطبیق نهایی داده شوند.
9. تست محلی در این نشست اجرا نشده است؛ فقط GitHub Actions تأیید شده‌اند.

## 7. توسعه جدید — گزارش تحلیلی وفاداری

در دو Commit جدید، بدون اجرای تست (طبق اولویت فعلی توسعه امکانات)، گزارش تحلیلی وفاداری به داشبورد افزوده شد:

- مانده خالص امتیاز اعضا و تعداد اعضای دارای مانده منفی.
- پنج مشتری برتر بر اساس مبلغ خرید مادام‌العمر.
- توزیع اعضای فعال بر اساس سطح وفاداری، با دسته «بدون سطح».
- تفکیک دفتر امتیاز بر اساس نوع رویداد، تعداد ثبت‌ها و مجموع تغییر امتیاز.
- تمام Queryها به Tenant و Workspace جاری محدود هستند و Joinها کلیدهای Tenant/Workspace را نیز تطبیق می‌دهند.
- UI فارسی گزارش در صفحه باشگاه مشتریان اضافه شده است.

Commitها:
- `572a0edf193adbdb411a77f32ea0adf8fec607b1` — محاسبات گزارش وفاداری
- `9bc6a92033798d62ebd4c035f1e29ed469c54a81` — نمایش گزارش وفاداری
- `9d4de5b5a56f6e2c3d1b52f28d48d098fb8bb9be` — گزارش توزیع سطح اعضا
- `18501596b9f4554c23ef1c90421c84ec28be0c30` — نمایش توزیع سطح اعضا

این Commitها هنوز اعتبارسنجی نشده‌اند؛ تست‌ها عمداً به مرحله پایانی موکول شده‌اند.

## 8. NEXT ACTION — ادامه الزامی

1. تکمیل تست‌های Branch visibility و Scope برای تمام APIهای فهرست/جزئیات، و همگام‌سازی OpenAPI با پاسخ واقعی.
2. تکمیل تست concurrency و recovery برای Claim پیامک، Webhook، Import و Export در MySQL 8.4.
3. افزودن تست callback پیامک برای replay، ترتیب معکوس و وضعیت نهایی Delivery.
4. تکمیل اتصال Providerهای واقعی پیامک و همه رویدادهای کسب‌وکار با رعایت رضایت Party.
5. گسترش تست‌های حجیم Import/Export و بازیابی Workerهای متوقف‌شده.
6. تکمیل گزارش‌های Loyalty، کمپین‌ها و آزمون هم‌زمانی دفتر امتیاز.
7. پس از تست محلی و تأیید کاربر، PR را از Draft خارج کن؛ این شاخه را خودت Merge نکن.

**آخرین کار تکمیل‌شده:** پوشش Feature برای Import/Export، سناریوهای چندمرحله‌ای Loyalty و بدهی امتیاز، HMAC و backoff و سقف retry دستی Webhook، Pagination و Idempotency API؛ رفع تعارض Queueable و باگ‌های Import/Export؛ چهار Workflow موفق روی MySQL 8.4 و SQLite.
**بازبینی زنده ۲۰۲۶-۱۲-۰۵:** HEAD کد آزموده‌شده `81d514d8d19040fc6818dce84675fdd0f3d6805f`؛ مقایسه شاخه با `development@d811ca0c6881a2ab9281a9a030ce6f978f34e58a` برابر ۳۵۰ جلو و صفر عقب؛ PR #63 باز، Draft، mergeable و unmerged؛ `main@b76c84292493a9a5f5baa17396952be5247ae864` و development بدون تغییر.
