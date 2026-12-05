# وضعیت مأموریت دستیار سوم — داده مشتری، وفاداری و یکپارچه‌سازی‌ها

**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مجاز:** `assistant-3-customer-data-integrations`  
**شاخه مبنا در ایجاد:** `development@7eb2e93f94b959acce905d9d2f8a082d5eddf240`  
**آخرین HEAD:** `e38379d73e31ea78b2fe831a68dc74c9a5ad3267`  
**PR:** #63 — باز و Draft؛ CI نسخه جدید در صف/حال اجرا  
**وضعیت:** قابلیت‌های اصلی پیاده‌سازی شده‌اند؛ تکمیل نهایی به عبور CI تازه و پوشش سناریوهای باقی‌مانده وابسته است.

## 1. محدوده و قواعد مالکیت

تمام تغییرات این مأموریت فقط در `assistant-3-customer-data-integrations` انجام می‌شود. Commit توسعه‌ای جدید به‌صورت Merge Commit دووالدی فقط به شاخه کاری منتقل شد؛ `development` و `main` تغییر نکرده‌اند.

- `development`: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`
- `main`: `b76c84292493a9a5f5baa17396952be5247ae864`
- شاخه کاری نسبت به development: ۲۸۶ Commit جلوتر، صفر Commit عقب‌تر؛ تاریخچه همگام و بدون Force Push است.
- PR #63 به‌روز و باز است؛ عمداً Draft باقی مانده و تا پایان CI و بازبینی نهایی ادغام نمی‌شود.

تغییر توسعه‌ای همگام‌شده شامل امکان ساخت اولین کالای فروشگاه با تعریف مستقیم واحد اندازه‌گیری، تست رگرسیون آن و پوشش آن در SQLite CI است.

## 2. وضعیت قابلیت‌ها

درصدها برآورد تکمیل پیاده‌سازی هستند، نه تأیید نهایی محصول. هیچ موردی ۱۰۰٪ اعلام نشده است.

| قابلیت | تکمیل پیاده‌سازی | وضعیت و باقی‌مانده |
|---|---:|---|
| باشگاه مشتریان و وفاداری | ۷۰٪ | برنامه، سطح‌ها، عضویت، دفتر امتیاز append-only، امتیاز فروش، مصرف/بازگردانی امتیاز، مرجوعی نسبی، پاداش، کمپین و انقضا پیاده شده‌اند؛ تست‌های مرجوعی چندمرحله‌ای، بدهی امتیاز و گزارش‌ها نیازمند تکمیل‌اند. |
| پیامک و رضایت | ۷۵٪ | Provider contract و HTTP adapter عمومی، رمزنگاری گیرنده/متن، قالب‌ها، صف، retry، سقف روزانه، رضایت تراکنشی/بازاریابی و callback امضاشده وجود دارد؛ Provider اختصاصی هر اپراتور/سرویس ایرانی، تست callback و همه‌ی رویدادهای کسب‌وکار نیاز به تکمیل دارد. |
| وزن‌کشی دستی | ۸۵٪ | وزن ناخالص/ظرف/خالص، تبدیل g/kg، ثبت اپراتور/زمان، اثر مقدار واقعی بر سند و snapshot نهایی پیاده شده؛ فرم ویرایش تمام سناریوهای سند پیش‌نویس و تست گردش کامل خرید/فروش نیازمند تکمیل است. |
| ورود Excel/CSV | ۷۰٪ | Reader محدودشده CSV/XLSX، نگاشت ستون، preview، dry-run، تشخیص تکراری، سیاست skip/update/reject، تأیید صریح، Job و گزارش ردیفی وجود دارد؛ Adapter فعلاً Party و Product است و Adapterهای سایر منابع باید بر اساس نیاز تکمیل شوند. |
| خروجی Excel/CSV | ۷۵٪ | خروجی صف‌شده، چند Sheet، ستون/فیلتر، Party/Product/Inventory/Sales/Purchase/Ledger، Bundle، دانلود خصوصی و پاک‌سازی فایل منقضی اضافه شده؛ تست حجم بالا، مجوز هر Adapter و بازیابی Worker نیازمند تکمیل است. |
| API v1 | ۷۸٪ | توکن Bearer هش‌شده، Scope، لغو، انقضا، last-used، Audit و endpointهای Party/Product/Sales و Import/Export پیاده شده؛ تست هش توکن، Scope نامعتبر، Workspace دیگر، لغو فوری، انقضا و لغو عضویت Workspace افزوده شده؛ branch visibility، pagination/idempotency و OpenAPI نهایی هنوز نیازمند پوشش کامل‌اند. |
| Webhook | ۷۵٪ | HMAC، timestamp، deduplication، صف/retry، retry دستی محدود، HTTPS/443، allowlist دقیق، DNS resolution و pinning، IPv4 عمومی و redirect خاموش پیاده شده؛ تست ارسال/امضا/retry و عملیات واقعی محیطی لازم است. |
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

- روی SHA `7fd2599b46b006cb27822f54856e449cfed1852b` شش اجرای Push/PR برای Tests، MySQL 8.4، Security Audit و Payment Gateway موفق شدند.
- اصلاح Middleware API برای بازسازی Tenant از توکن در هر درخواست و پاک‌سازی Context در `finally`، مشکل درخواست متوالی را برطرف کرد.
- در همگام‌سازی اخیر، تست ساخت اولین کالای فروشگاه با واحد جدید و کنترل ورودی واحد به فرم عملیات اضافه شد.
- روی SHA `b36dc8e37eb03f238424444a31b107cf1ddb3fb5` SQLite regression tests موفق شدند؛ Static Quality فقط به‌دلیل یک خط فاصله‌گذاری در تست جدید رد شد و در `cf2e36f4d1ae14cfd600947b2c565ce5444cef24` اصلاح شد.
- روی SHA نهایی فعلی `e38379d73e31ea78b2fe831a68dc74c9a5ad3267` اجرای تازه Tests و MySQL 8.4 در صف/حال اجراست؛ نتیجه‌ای برای این SHA هنوز اعلام نشده است.

- CI روی SHA `ada098a081518def745eba249c1aacb974fe4753`: مرحله‌ی `vp check --no-fmt` موفق شد؛ مرحله‌ی `vp fmt --check` فقط فایل `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs` را به‌دلیل فرمت رد کرد. این مورد در Commit بعدی باید با Oxfmt واقعی رفع شود.
- روی SHAهای قدیمی‌تر، Security Audit موفق گزارش شده است؛ این موفقیت به HEAD فعلی قابل تعمیم نیست و باید مجدداً اجرا شود.
- روی SHA `6fc68d8f...`، Migration مرحله‌ی MySQL 8.4 اجرا شد و شکست Job در مرحله‌ی اجرای کامل PHPUnit رخ داد؛ PHP در تست جدید Webhook با `Premature end of PHP process` متوقف شد، چون صف واقعی در حالت sync اجرا می‌شد. تست با `Queue::fake()` اصلاح شده است؛ اجرای کامل MySQL روی اصلاح جدید هنوز تأیید نشده است.
- اجرای Payment Gateway روی SHA قدیمی `6fc68d8f...` موفق بود؛ برای HEAD فعلی نتیجه‌ی تازه لازم است.
- تست‌های Unit وزن و تست‌های Feature جدید Webhook ایجاد شده‌اند. تست Webhook شامل duplicate event، event allowlist و جداسازی Tenant است.
- Build فرانت‌اند، TypeScript، تست کامل MySQL 8.4 و Security Audit باید روی HEAD نهایی اجرا و تأیید شوند.
- تست محلی در این نشست اجرا نشده؛ دسترسی checkout محلی وجود ندارد و شواهد تست فقط از GitHub Actions گزارش می‌شود.

## 6. امنیت و ریسک‌های باز

1. تست سراسری Tenant/Workspace/Branch برای تمام APIها، Import/Export و Webhook هنوز کامل نیست.
2. تست هم‌زمانی Claim پیامک/Webhook/Export و رفتار Worker متوقف‌شده باید روی MySQL 8.4 اجرا شود.
3. callback پیامک باید انتقال وضعیت نهایی را idempotent نگه دارد و رویدادهای تکراری/با ترتیب معکوس را آزمایش کند.
4. Integration پیامک تنها با رضایت معتبر همان Party فعال می‌شود؛ مهمان اقامت بدون تطبیق یکتای Party و رضایت تراکنشی پیامک نمی‌گیرد.
5. Provider پیامک فعلاً عمومی است؛ Secret واقعی در Git قرار نمی‌گیرد و برای استفاده واقعی باید تنظیم محیطی معتبر ارائه شود.
6. Import/Export باید در داده‌های بزرگ از نظر حافظه، مدت اجرا، گزارش خطا، حذف امن فایل و بازیابی Worker تست شود.
7. Campaign/Rewards، انقضای امتیاز و مرجوعی چندمرحله‌ای به تست مالی/دفتر امتیاز بیشتری نیاز دارند.
8. شاخه ۲۸ Commit از development عقب است و PR #63 به همین دلیل فعلاً Mergeable نیست؛ بعد از سبز شدن CI باید تغییرات development فقط به شاخه کاری همگام شود و مجدداً تست شود.

## 7. NEXT ACTION — ادامه الزامی

1. اجرای `vp fmt --write` روی فایل قرارداد Vertical در CI برای استخراج diff دقیق؛ اعمال فرمت واقعی روی همین شاخه.
2. تکرار Tests تا عبور از lint، formatter، frontend contracts و Build.
3. اجرای MySQL 8.4 روی آخرین SHA و رفع خطاهای کامل PHPUnit.
4. اجرای مجدد Security Audit و Payment Gateway روی آخرین SHA.
5. افزودن تست‌های SMS callback، API token/scope، Import dry-run/confirm، Export expiry/recovery و Loyalty return/expiry.
6. تکمیل بررسی امنیت SSRF/DNS pinning، consent، محدودیت نرخ و Tenant isolation.
7. پس از سبز شدن همه‌ی تست‌ها، همگام‌سازی کنترل‌شده‌ی development به همین شاخه، حل conflictها و تکرار CI.
8. فقط پس از تکمیل و بازبینی، PR را از Draft خارج کن؛ این شاخه را خودت Merge نکن.

**آخرین کار تکمیل‌شده:** اصلاح چرخه عمر توکن API و Tenant Context، افزودن تست انقضا و لغو عضویت، همگام‌سازی توسعه‌ای بدون Force، و افزودن جریان ساخت اولین کالای فروشگاه با واحد جدید.  
**اولین اقدام بعدی:** تکمیل CI روی HEAD فعلی، رفع هر خطای تازه، سپس افزودن تست‌های باقی‌مانده SMS callback، Import/Export recovery و سناریوهای مرجوعی/انقضای وفاداری.
