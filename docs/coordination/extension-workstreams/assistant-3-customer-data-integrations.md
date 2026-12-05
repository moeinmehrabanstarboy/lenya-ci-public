# وضعیت مأموریت دستیار سوم — داده مشتری، وفاداری و یکپارچه‌سازی‌ها

**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مجاز:** `assistant-3-customer-data-integrations`  
**شاخه مبنا در ایجاد:** `development@7eb2e93f94b959acce905d9d2f8a082d5eddf240`  
**آخرین HEAD دارای شواهد تست ثبت‌شده:** `81d514d8d19040fc6818dce84675fdd0f3d6805f` (قدیمی‌تر از تغییرات این مأموریت در این نوبت).  
**وضعیت کد فعلی:** تغییرات بعد از آن SHA هنوز تست، Build یا CI نشده‌اند؛ طبق درخواست کاربر، اعتبارسنجی اجرایی تا پایان توسعه به تعویق افتاده است. هیچ ادعای سبز بودن CI برای HEAD فعلی وجود ندارد.  
**PR:** #63 — باز، Draft و Mergeable؛ Merge انجام نشده است.

## 1. محدوده و قواعد مالکیت

تمام تغییرات این مأموریت فقط در `assistant-3-customer-data-integrations` انجام می‌شود. Commit توسعه‌ای جدید به‌صورت Merge Commit دووالدی فقط به شاخه کاری منتقل شد؛ `development` و `main` تغییر نکرده‌اند.

- `development`: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`
- `main`: `b76c84292493a9a5f5baa17396952be5247ae864`
- آخرین مقایسه: شاخه کاری ۵۰۵ Commit جلوتر و صفر Commit عقب‌تر از `development` است؛ شاخه‌های `development` و `main` در این مرحله تغییر داده نشده‌اند.
- PR #63 باز، Mergeable و عمداً Draft است؛ هیچ Merge به development یا main انجام نشده است.

تغییر توسعه‌ای همگام‌شده شامل امکان ساخت اولین کالای فروشگاه با تعریف مستقیم واحد اندازه‌گیری، تست رگرسیون آن و پوشش آن در SQLite CI است.

## 2. وضعیت قابلیت‌ها

درصدها برآورد تکمیل پیاده‌سازی هستند، نه تأیید نهایی محصول. هیچ موردی ۱۰۰٪ اعلام نشده است.

| قابلیت | تکمیل پیاده‌سازی | وضعیت و باقی‌مانده |
|---|---:|---|
| باشگاه مشتریان و وفاداری | ۸۲٪ | برنامه، سطح‌ها، عضویت، دفتر امتیاز append-only، امتیاز فروش، مصرف/بازگردانی، مرجوعی نسبی، پاداش و کمپین موجودند؛ در این نوبت گزارش اعضا/سطوح/گردش امتیاز و عملکرد کمپین، کنترل فعال‌سازی پاداش، لغو امن کمپین، Import عضو و Export اعضا و دفتر امتیاز اضافه شده‌اند. سناریوهای هم‌زمانی و تست این تغییرات هنوز باز است. |
| پیامک و رضایت | ۸۲٪ | Provider contract و HTTP adapter عمومی، رمزنگاری گیرنده/متن، قالب، صف/retry، رضایت و callback امضاشده موجودند؛ گزارش تحویل بر اساس دسته پیام اضافه شده و اثرهای جانبی داخلی عملیات شعبه‌ای با کنترل مجوز مبدأ هماهنگ شده‌اند. Provider اختصاصی پس از انتخاب سرویس‌دهنده و تست callbackهای خارج از ترتیب باقی است. |
| وزن‌کشی دستی | ۸۵٪ | وزن ناخالص/ظرف/خالص، تبدیل g/kg، ثبت اپراتور/زمان، اثر مقدار واقعی بر سند و snapshot نهایی پیاده شده؛ فرم ویرایش تمام سناریوهای سند پیش‌نویس و تست گردش کامل خرید/فروش نیازمند تکمیل است. |
| ورود Excel/CSV | ۸۰٪ | Reader محدودشده CSV/XLSX، نگاشت، Preview، Dry Run، تشخیص تکراری، سیاست skip/update/reject، تأیید صریح و بازیابی Worker موجود است؛ Adapterهای Party، Product و Loyalty Member ثبت شده‌اند. فایل حجیم و تست‌های رگرسیون Adapter جدید هنوز باید در مرحله نهایی اعتبارسنجی شوند. |
| خروجی Excel/CSV | ۸۴٪ | خروجی صف‌شده، چند Sheet، فیلتر و دانلود خصوصی موجود است؛ Adapterهای Loyalty Member و دفتر گردش امتیاز نیز افزوده شده‌اند. خروجی دفتر امتیاز فاقد شماره تماس/ایمیل و Metadata داخلی است و دسترسی branch-scoped به آن مسدود می‌ماند. تست فایل بزرگ و مجوز تمام Adapterها هنوز لازم است. |
| API v1 | ۸۲٪ | توکن Bearer هش‌شده، Scope، لغو، انقضا، last-used، Audit، Party/Product/Sales و Import/Export وجود دارند؛ OpenAPI برای پاسخ‌های Import/Export/Webhook و Callback پیامک تکمیل‌تر شده و منبع Import عضو وفاداری به Catalog افزوده شده است. تطبیق ماشینی همه مسیرها/خطاها و تست HEAD فعلی باقی است. |
| Webhook | ۸۰٪ | HMAC، timestamp، deduplication، صف/retry، retry دستی محدود، HTTPS/443، allowlist دقیق، DNS resolution/pinning، IPv4 عمومی و redirect خاموش موجودند؛ رویداد برگشت فروش نیز به مسیر ارسال متصل شد. تست concurrency، DNS rebinding/redirect و تحویل با Endpoint واقعی هنوز لازم‌اند. |
| اتصال رویدادها | ۷۶٪ | فروش، برگشت فروش، دریافت خرید، رخدادهای مالی/سررسید، اقامت و عضویت وفاداری به Webhook متصل‌اند؛ SMS با رضایت و تطبیق معتبر مخاطب کنترل می‌شود. رویدادهای ثبت‌نام/تأیید هویت و تکمیل فهرست رویدادها باقی است. |

**برآورد به‌روزشده تکمیل پیاده‌سازی این Workstream: حدود ۸۲٪.** این فقط تخمین پیشرفت کد است؛ تست، Build و آمادگی Production را تأیید نمی‌کند.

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

1. ساختار داده Party و Product هنوز `branch_id` مستقل ندارد. در پیاده‌سازی فعلی، API خواندن/ساخت Party و خواندن Product، Importهای Workspace-wide، خروجی Party/Product/Bundle و داشبورد/عملیات SMS، Webhook و Loyalty برای اعضای دارای تخصیص فعال شعبه با پاسخ 403 یا خطای مجوز بسته‌اند. خروجی Inventory/Sales/Purchase/Ledger همچنان از فیلتر شعبه استفاده می‌کند. تست سراسری این سیاست و بررسی نقش‌های سفارشی در مرحله نهایی باقی است.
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

### 7.1 گزارش عملکرد کمپین‌ها

- داشبورد تعداد اعضای یکتایی را که واقعاً پاداش کمپین دریافت کرده‌اند، از دفتر امتیاز استخراج می‌کند.
- مجموع امتیازهای صادرشده برای هر کمپین فقط از رکوردهای `campaign_bonus` محاسبه می‌شود.
- Query تجمیعی به‌صورت یک‌باره و با محدودیت Tenant/Workspace اجرا می‌شود؛ برای فهرست ۵۰ کمپین Query جداگانه برای هر کمپین ساخته نمی‌شود.
- تعداد اعضا بر اساس `DISTINCT membership_id` محاسبه می‌شود تا شمارش تکراری رخ ندهد.
- صفحه وفاداری تعداد دریافت‌کنندگان و مجموع امتیاز صادرشده را کنار وضعیت و فیلتر مخاطب کمپین نمایش می‌دهد.

Commitها:
- `2cfc15f7b3aa93a5981886d20ab5d24ec56e4be7` — تجمیع امن عملکرد کمپین
- `9d879af51db73c3e1a9898f0e80ceb33d1045408` — نمایش عملکرد کمپین

این تغییرها نیز هنوز تست یا Build نشده‌اند؛ اعتبارسنجی به مرحله پایانی مأموریت موکول است.

## 8. توسعه جدید — سیاست دسترسی داده‌های Workspace-wide

در چند Commit جدید یک کنترل مشترک `WorkspaceWideAccess` ایجاد و به ماژول‌های داده‌ای بدون مالکیت شعبه‌ای متصل شد:

- API فهرست و ایجاد Party و فهرست Product برای کاربر دارای تخصیص فعال شعبه، پاسخ 403 با کد `branch_scope_unsupported` می‌دهد.
- Import و تمام مسیرهای مشاهده/تأیید/پردازش آن برای کاربر محدود به شعبه مسدود شده‌اند؛ اعتبار دسترسی مالک Import در زمان اجرای Worker نیز دوباره بررسی می‌شود.
- Export از Parties، Products و Bundle برای کاربر محدود به شعبه مسدود است؛ فهرست منابع UI نیز این گزینه‌ها را پنهان می‌کند و مجوز پیش از ساخت، وضعیت‌خوانی، دانلود و اجرای Job دوباره ارزیابی می‌شود.
- SMS، Webhook و Loyalty که داده یا رخدادهای کل Workspace را پوشش می‌دهند برای کاربر محدود به شعبه بسته شده‌اند؛ عملیات سیستمی مورد اعتماد برای پردازش رویدادها از مسیر خود باقی مانده است.
- OpenAPI با رفتار جدید 403 و محدودیت منبع‌های فاقد `branch_id` هماهنگ شده است.

این تغییرها پیاده‌سازی شده‌اند؛ طبق دستور کاربر در این مرحله هیچ تست یا Build اجرا نشده و همه اعتبارسنجی‌ها به مرحله پایانی منتقل شده‌اند.

### 8.1 هدف‌گیری کمپین وفاداری

- Migration جدید `audience_filters` را به کمپین‌ها اضافه می‌کند.
- مدیر می‌تواند سطح‌های فعال، حداقل خرید مادام‌العمر و حداقل مانده امتیاز را برای مخاطبان انتخاب کند.
- Service شناسه سطح‌ها را مجدداً در محدوده Tenant/Workspace و فعال‌بودن بررسی می‌کند.
- Job صدور امتیاز فقط عضویت‌های فعال منطبق با فیلترها را پردازش می‌کند و کلید idempotency هر عضویت حفظ شده است.
- شرایط مخاطب در داشبورد کمپین نمایش داده می‌شود.

### 8.2 Lease و بازیابی Workerها

- Migration جدید ستون `processing_at` را برای Import اضافه می‌کند.
- Jobهای Prepare/Process با قفل ردیف Claim می‌شوند؛ Lease در هر batch تمدید و در تکمیل/خطا آزاد می‌شود.
- فرمان `integrations:recover-stuck-deliveries` با زمان‌بندی هر ۱۵ دقیقه SMS و Webhookهای ارسال‌گیرکرده و Importهای بدون heartbeat را بازیابی می‌کند.
- بازیابی ارسال‌ها با همان کلید Idempotency انجام می‌شود؛ تعداد تلاش SMS و سقف تلاش endpoint وب‌هوک نیز رعایت می‌شود.
- دسترسی Tenant در Workerهای Import و Export هنگام اعتبارسنجی مجوز مجدداً تنظیم و پس از آن پاک می‌شود.

### 8.3 پالایش دید شعبه‌ای در Data Exchange

- تاریخچه Import برای کاربران branch-scoped پنهان است.
- تاریخچه Export منابع Parties، Products و Bundle نیز از این کاربران پنهان می‌شود؛ منابع فاقد مالکیت شعبه‌ای در فهرست گزینه‌ها نمایش داده نمی‌شوند.

### 8.4 اصلاح Tenant Scope در Workerها و Scheduler

- Job اعطای امتیاز کمپین، پیش از خواندن مدل `Workspace`، Tenant استخراج‌شده از رکورد کمپین را در `CurrentTenant` تنظیم می‌کند و در `finally` پاک می‌کند.
- فرمان انقضای امتیاز برای هر Tenant پیش از خواندن `Workspace` زمینه را فعال می‌کند؛ پاک‌سازی زمینه حتی هنگام `continue` یا exception انجام می‌شود.
- فرمان یادآوری سررسید مالی نیز همین الگو را برای query مدل Workspace به کار می‌برد.
- وضعیت کمپین در صورت حذف Tenant/Workspace یا غیرفعال‌بودن برنامه وفاداری از حالت active خارج می‌شود تا Job موفقِ بدون اعطای امتیاز، کمپین معلق باقی نگذارد.

### 8.5 سخت‌سازی Provider پیامک و Import/Export

- Provider عمومی SMS فقط به URL از نوع HTTPS روی پورت 443 و میزبان دقیق ثبت‌شده در `SMS_ALLOWED_HOSTS` درخواست می‌فرستد؛ IP، localhost، دامنه‌های داخلی، credential در URL و Redirect رد می‌شوند.
- تنظیم میزبان مجاز در `config/services.php` و `.env.example` ثبت شده است. فقط `generic_http` در حال حاضر Adapter واقعی دارد؛ Provider تجاری اختصاصی بدون تعیین سرویس‌دهنده پیاده‌سازی‌شده فرض نمی‌شود.
- خروجی CSV/XLSX در برابر فرمول‌های صفحه‌گسترده که با whitespace/control character شروع می‌شوند هم خنثی می‌شود.
- رقابت دو آپلود هم‌زمان با `Idempotency-Key` یکسان، در خطای قید یکتا به رکورد قبلی هم‌محتوا برمی‌گردد؛ فایل موقت درخواست دوم حذف می‌شود.
- اسکن روزانه انقضای امتیاز، lotهایی را که قبلاً entry انقضا گرفته‌اند از candidateها کنار می‌گذارد.

### 8.6 تکمیل قراردادهای API

- Routeهای موجود در `routes/api.php` از نظر Path و HTTP Method با OpenAPI تطبیق داده شدند؛ endpoint پیش‌نمایش Import نیز به مستندات افزوده شده است.
- هنوز بررسی نهایی Schema فیلدها، مثال پاسخ‌ها، Scope و کدهای خطا لازم است؛ تطبیق Path/Method به‌تنهایی تضمین قرارداد کامل نیست.

### 8.7 Fencing token برای پردازش Import/Export

- Migration جدید `processing_token` با ۶۴ کاراکتر تصادفی برای هر Claim ایجاد می‌کند؛ timestamp به‌تنهایی دیگر معیار مالکیت نیست.
- Worker اعتبارسنجی Import فقط batchهایی را ثبت می‌کند که token فعلی را در قفل ردیف تأیید کنند؛ تکمیل و پاک‌سازی Lease نیز با همان token شرطی شده است.
- Worker اجرای Import پیش از هر ردیف والد Import را قفل می‌کند، token را کنترل می‌کند و فقط در صورت حفظ مالکیت، رکورد عملیاتی و ردیف Import را در یک تراکنش تغییر می‌دهد.
- Worker Export در هر ۵۰۰ ردیف heartbeat می‌زند؛ ذخیره فایل نهایی، ثبت خطا و تغییر وضعیت همگی با token فعلی fence شده‌اند.
- Recovery، token قدیمی را پیش از صف‌بندی مجدد حذف می‌کند؛ failure hookهای Queue فقط رکورد فاقد Lease را Fail می‌کنند.
- timeout Jobهای Prepare/Process Import با مهلت یک‌ساعته Lease همسو شده است.

### 8.8 جلوگیری از گم‌شدن callback پیامک

- گزارش امضاشدهٔ Provider ابتدا در جدول `sms_delivery_reports` با unique provider message ID ثبت می‌شود؛ بنابراین callback زودرس قبل از ذخیره شناسه در پیام گم نمی‌شود.
- پس از ثبت شناسه Provider، گزارش pending فوراً اعمال می‌شود؛ Job صفی و فرمان recovery هر دو مسیر تلاش مجدد هستند.
- callbackهای تکراری با `insertOrIgnore` و قفل ردیف idempotent شده‌اند؛ وضعیت delivered با failure دیررس تنزل نمی‌یابد.
- فرمان `sms:prune-delivery-reports` روزانه گزارش‌های قدیمی‌تر از ۹۰ روز را پاک می‌کند.
- Controller مدیریت Webhook عمومی نیز برای توکن‌های branch-scoped پیش از هر عملیات، پاسخ 403 با کد `branch_scope_unsupported` می‌دهد.

### 8.9 هم‌زمانی و حفاظت Provider

- Import و Export هنگام بررسی و درج Idempotency، ردیف Workspace را قفل می‌کنند تا درخواست‌های موازی با کلید یا فایل یکسان دو رکورد نسازند.
- Import با کلید تکراری و فایل همسان، رکورد قبلی را بازمی‌گرداند؛ فایل موقت درخواست تکراری پاک می‌شود. کلید یکسان برای محتوای متفاوت خطای اعتبارسنجی می‌دهد.
- Provider پیامک علاوه بر HTTPS/allowlist، به IPv4 عمومی resolve و با `CURLOPT_RESOLVE` pin می‌شود؛ Redirect، IP و دامنه‌های داخلی رد می‌شوند.
- نگاشت Import در تراکنش قفل‌شده و در محدوده tenant/workspace به‌روزرسانی می‌شود؛ Leaseهای قبلی پاک می‌شوند.
- heartbeat با بررسی token مالکیت تأیید می‌شود و صفر بودن affected rows به علت دقت timestamp به‌اشتباه به‌عنوان از دست‌رفتن Lease تفسیر نمی‌شود.

## 8.10 حفظ مجوز عملیات شعبه‌ای در رویدادهای یکپارچه‌سازی

- مسیرهای ثبت دریافت خرید، نهایی‌سازی فروش و برگشت فروش ابتدا مجوز عملیات مبدأ و شعبه مربوط را در `SharedOperationsService` بررسی می‌کنند.
- پس از عبور از همان کنترل، فراخوانی‌های داخلی SMS و Webhook با پرچم `trustedOperation` انجام می‌شوند؛ این پرچم فقط کنترل مجوز مجددِ عملیات سراسری را برای رویداد داخلی رد می‌کند و عضویت فعال Tenant/Workspace همچنان الزامی است.
- اعطای امتیاز فروش و اصلاح امتیاز برگشت فروش نیز همین مسیر داخلی را دارند؛ کنترل‌های عادی صفحات و درخواست‌های کاربر برای وفاداری همچنان بدون تغییر و با مجوز کامل اجرا می‌شوند.
- رضایت تراکنشی پیامک، تنظیم فعال‌بودن پیامک و وضعیت Endpointهای Webhook همچنان توسط سرویس‌های خودشان بررسی می‌شود.
- هدف این اصلاح جلوگیری از شکست تراکنش مجاز شعبه‌ای به‌علت ارزیابی دوباره مجوز Workspace-wide در اثر جانبی داخلی است؛ داده یک شعبه دیگر برای عامل قابل خواندن یا ویرایش نمی‌شود.

Commitها:
- `b54f0e2b0cff5a7f40102492ab10ebcc5a11c0a4` — پشتیبانی از رویداد مورداعتماد در سرویس وفاداری
- `aa2049e17b5a4aeaf03d675abc051e2531a3e82e` — استفاده از مسیر مورداعتماد پس از مجوزدهی عملیات شعبه

این اصلاح فقط با بازبینی ایستا بررسی شده و هنوز تست اجرایی ندارد.

## 8.11 تکمیل Webhook برگشت فروش

- رویداد `sale.returned` که از قبل در Allowlist سرویس و Enum مستندات OpenAPI تعریف شده بود، به مسیر ثبت برگشت فروش متصل شد.
- شناسه برگشت به‌عنوان source ID استفاده می‌شود تا تحویل Webhook برای هر برگشت، مستقل و idempotent باشد.
- Payload شامل شناسه و شماره فروش، شناسه برگشت، مشتری، مبلغ برگشت، ارز، وجود/عدم وجود سند مالی و زمان ثبت برگشت است.
- رویداد بعد از احراز مجوز شعبه‌ای عملیات مبدأ و از مسیر داخلی مورداعتماد صف می‌شود.

Commit:
- `2b06976080dc31162b9aa2f8dd0ee7af45ccf67a` — اتصال Webhook رویداد برگشت فروش

تست ارسال و deduplication این رویداد هنوز اجرا نشده است.

## 8.12 تکمیل retry و بازیابی Queue

- Recovery فرمان یکپارچه، علاوه بر `sending`های منقضی، پیامک‌های `retrying` رهاشده، Webhookهای `retrying` با موعد گذشته و تحویل‌های `queued` قدیمی را نیز بازیابی می‌کند.
- failure hook پیامک فقط پس از مصرف چهار تلاش و در وضعیت `retrying` مجاز به ثبت شکست است؛ failure hook Webhook نیز سقف پیکربندی‌شدهٔ Endpoint را رعایت می‌کند و پیش از آن وضعیت را نهایی نمی‌کند.
- Jobهای بازیابی‌شده فقط پس از commit تراکنش تغییر وضعیت صف‌بندی می‌شوند تا Queue هم‌زمان/Sync قبل از آزادشدن قفل دیتابیس اجرا نشود.
- بازیابی Export نیز Job را بعد از commit رهاسازی Lease dispatch می‌کند.

## 8.13 مدیریت وضعیت پاداش‌های وفاداری

- پاداش‌ها از داشبورد وفاداری قابل فعال/غیرفعال‌سازی هستند.
- تغییر وضعیت با قفل ردیف همان پاداش انجام می‌شود تا با فرایند مصرف پاداش رقابت ناسازگار نداشته باشد.
- فعال‌سازی مجدد پاداش منقضی یا دارای سقف مصرف تکمیل‌شده رد می‌شود؛ غیرفعال‌سازی همواره امکان‌پذیر است.
- رویدادهای فعال/غیرفعال‌سازی در Audit ثبت می‌شوند و شناسه پاداش به Tenant/Workspace جاری محدود است.
- UI وضعیت فعال‌بودن و تعداد مصرف را در کنار کنترل تغییر وضعیت نشان می‌دهد.

Commitها:
- `08e1f2db1dc337581daeca0b5cc036a4efef8511` — منطق تغییر وضعیت پاداش با قفل ردیف
- `4b7bc2f0859e4f9aa7e62211e0b09156f8506da9` — endpoint تغییر وضعیت
- `30458b36e96f2f1cf0bc08ef9a7fac54840bb8b4` — Route مدیریت وضعیت پاداش
- `a7f45a5cb8e664a9de7cc0f2a7727aadc7b46a4c` — کنترل مدیریت پاداش در داشبورد

تست و Build این قابلیت هنوز اجرا نشده‌اند.

## 8.14 لغو امن کمپین فعال

- مدیر مجاز می‌تواند کمپین فعال را از داشبورد لغو کند؛ کمپین لغوشده در مسیر فعال‌سازی/اجرای مجدد قرار نمی‌گیرد.
- لغو و هر اعطای امتیاز در سطح ردیف کمپین همگام می‌شوند؛ Worker پیش از هر اعطای امتیاز وضعیت فعال را با `lockForUpdate` بررسی می‌کند.
- پس از Commit لغو، اعطای امتیاز به اعضای بعدی انجام نمی‌شود.
- Worker فقط در صورت موفقیت واقعی انتقال وضعیت از `active`، رویداد تکمیل/انقضا را Audit می‌کند؛ لغو هم‌زمان به‌اشتباه تکمیل ثبت نمی‌شود.
- کنترل لغو فقط برای کمپین‌های فعال ارائه می‌شود و endpoint در محدوده Tenant/Workspace و مجوز مدیر فضای کاری است.

Commitها:
- `874eb203b13918bf00772e7f000f365d8c6952a5` — لغو امن و کنترل وضعیت در Worker
- `497ed401497867c4d7f4ba6ca3f610bf7eb2913b` — endpoint لغو
- `39d6fbcad32b82113cae57acddb5bb9691e71b2f` — Route لغو کمپین
- `9182fd790196e7060ff7666884e9288ceec47993` — کنترل لغو در داشبورد

تست هم‌زمانی لغو با Worker هنوز اجرا نشده است.

### تکمیل بهینه‌سازی لغو کمپین

- Worker در ابتدای هر batch وضعیت کمپین را بررسی می‌کند و در صورت لغو، پردازش chunkهای بعدی را متوقف می‌کند.
- بررسی قفل‌شده پیش از اعطای امتیاز هر عضو حفظ شده است؛ بنابراین لغو در میانه یک batch نیز مانع اعطای امتیاز به اعضای بعدی می‌شود.
- این بهینه‌سازی علاوه بر ایمنی، از خواندن و پردازش بی‌فایده batchهای بعد از لغو جلوگیری می‌کند.

Commit:
- `78212e72112a490397c4b85d6e3b0702da90d297` — توقف سریع batchهای کمپین لغوشده

این رفتار نیز هنوز با تست هم‌زمانی تأیید نشده است.

## 8.15 تکمیل قراردادهای پاسخ OpenAPI

- Response schemaهای واقعی برای وضعیت Import، پیش‌نمایش Import، پاسخ تأیید و Dry Run، وضعیت Export و پاسخ‌های فهرست/ایجاد/غیرفعال‌سازی/Retry وب‌هوک تعریف شد.
- مدل وضعیت Import شامل همه شمارنده‌ها از جمله `rows_skipped` است.
- مدل Preview با ساختار واقعی `headers`، `sample_rows`، `fields`، `required_fields`، `mapping` و `duplicate_policy` هماهنگ شد.
- مدل ساخت Webhook فقط فیلدهای واقعاً برگشتی را دارد؛ Secret فقط یک‌بار در پاسخ ایجاد است و در فهرست Endpointها نیست.
- محدودیت‌های `maxItems` و `maxLength` برای ایجاد Endpoint، و تعداد/طول نگاشت‌های Import با Controller تطبیق داده شدند.

Commitها:
- `338c6b241346b835a4330884117e51ab5bc61809` — تعریف Schema پاسخ‌های API
- `284e56eead4414444553317e089b47e5a13ed3ee` — هماهنگ‌سازی Schema وب‌هوک با اعتبارسنجی

اعتبارسنجی خودکار YAML و تطبیق ماشینی OpenAPI با مسیرها هنوز به مرحله نهایی موکول است.

## 8.16 گزارش تحویل پیامک بر اساس نوع

- گزارش تجمیعی پیام‌های تراکنشی و بازاریابی به داشبورد SMS افزوده شد.
- برای هر گروه، تعداد کل، تحویل‌شده، ناموفق و در انتظار نمایش داده می‌شود.
- وضعیت‌های queued/retrying/sending/sent به‌عنوان در انتظار گزارش تحویل شمارش می‌شوند؛ delivered و failed جدا هستند.
- گزارش از یک Query گروه‌بندی‌شده با فیلتر Tenant/Workspace محاسبه می‌شود و متن رمز‌شده پیام و شماره تماس را افشا نمی‌کند.
- صفحه در حالت بدون داده، پیام خالی مناسب نمایش می‌دهد.

Commitها:
- `9f80ec8278ce6412486e4fc7f06b1c480a050ace` — تجمیع گزارش تحویل پیامک
- `b94769650e4eaa3f5288946a7c4972df04f73bf5` — نمایش گزارش در داشبورد SMS

این قابلیت هنوز تست و Build نشده است.

## 8.17 Adapter ورود اعضای باشگاه مشتریان

- نوع منبع `loyalty_members` به Import CSV/XLSX افزوده شد و در Catalog رابط کاربری و API ظاهر می‌شود.
- نگاشت فقط `party_id` می‌پذیرد؛ اعتبارسنجی، وجود مشتری فعال و نوع `customer/both` را در همان Tenant و Workspace بررسی می‌کند.
- عضویت تکراری با سیاست `skip` رد نمی‌شود و شمارنده Skipped می‌گیرد؛ `reject` خطای تکراری ثبت می‌کند؛ `update` عضو غیرفعال را از مسیر سرویس اصلی وفاداری دوباره فعال می‌کند و عضو فعال را بدون تغییر Skipped می‌سازد.
- ایجاد عضویت و فعال‌سازی مجدد به `LoyaltyService::enroll` واگذار شده تا منطق Member Number، Audit و اثرهای جانبی موجود حفظ شود.
- پردازش Import همچنان از قفل ردیف Party در سرویس وفاداری و تراکنش اتمیک ردیف Import استفاده می‌کند؛ این منبع نیز workspace-wide است و برای کاربر branch-scoped fail-closed باقی می‌ماند.

Commitها:
- `1839225d52e4e8c8067b3daa84edd827cdfd5367` — Adapter ورود اعضای وفاداری
- `7c4a17e12dd260ab5b24dbb9b360633f546a4b3e` — ثبت Adapter در Registry
- `5c13f5f344942ad47fd39a47407aa753ab322806` — برچسب منبع در Catalog
- `3e0654287fe76b4e173490b95d069e197673e7a2` — اصلاح گزارش ردیف‌های عضو فعال تکراری
- `d6e91b66169088572b9de5da124401dc0a0ec735` — افزودن منبع به Schemaهای Import
- `af59045a6b3982397f53517d957c77beabda08e4` — توضیح سیاست دسترسی workspace-wide در OpenAPI

این Adapter هنوز تست Feature و Build نشده است.

## 8.18 Adapter خروجی اعضای باشگاه مشتریان

- خروجی CSV/XLSX فهرست عضویت‌های وفاداری با نام مشتری، شماره عضویت، سطح، وضعیت، مانده امتیاز، مجموع امتیاز کسب/مصرف‌شده و مبلغ خرید مادام‌العمر در دسترس Workspace-wide قرار گرفت.
- شماره تلفن و ایمیل در این خروجی قرار نمی‌گیرند.
- Joinهای Party و Tier با تطبیق هم‌زمان شناسه، Tenant و Workspace انجام می‌شوند و ستون‌ها به‌صورت صریح انتخاب می‌شوند.
- دسترسی شعبه‌ای برای این منبع fail-closed است: منبع در فهرست خروجی اعضای محدود به شعبه نمایش داده نمی‌شود و درخواست مستقیم نیز رد می‌شود.
- Schemaهای OpenAPI فهرست منابع خروجی و توضیح محدودیت شعبه به‌روز شدند.

Commitها:
- `7c8e211dedf294c6761dc0bd90140de9b04e04df` — Adapter خروجی اعضای وفاداری
- `d17c1c85eb0b4a545e7cb8ebb1ea48f2a9afab25` — ثبت Adapter خروجی در Registry
- `641714fcc4f3a0ce44eab5c2e918c2da4ba47cc7` — انتخاب صریح ستون‌های خروجی
- `cb3c068c4b2191d6c5a752199b8fc18f46a6fd02` — اعمال محدودیت شعبه در سرویس Export
- `c882011eae68940739844517133561ae7bd7c58d` — افزودن منبع خروجی به OpenAPI

این Adapter هنوز تست Feature و Build نشده است.

## 8.19 Adapter خروجی دفتر گردش امتیاز

- منبع `loyalty_points_ledger` برای خروجی CSV/XLSX ثبت شد و در فهرست منابع Export و OpenAPI در دسترس Workspace-wide است.
- خروجی شامل شناسه ردیف دفتر، شماره عضویت، نام مشتری، نوع رویداد، تغییر امتیاز، مانده پس از رویداد، نوع/شناسه منبع، شناسه رکورد برگشتی، تاریخ انقضا و `occurred_at` است.
- Join عضویت و Party با تطبیق Tenant و Workspace انجام می‌شود؛ فیلتر تاریخ بر اساس زمان وقوع رویداد است.
- اطلاعات تماس، `metadata` داخلی و اطلاعات رمزنگاری‌شده از خروجی حذف شده‌اند.
- دسترسی شعبه‌ای برای دفتر امتیاز fail-closed است و نام منبع از فهرست و تاریخچه خروجی کاربران محدود به شعبه حذف می‌شود.
- این Adapter به‌صورت خودکار در Export چندشیتی Workspace Bundle نیز قرار می‌گیرد؛ Bundle برای کاربران محدود به شعبه همچنان ممنوع است.

Commitها:
- `56f4ba41a978819aae18ae6a6b14866f1dbf39c0` — Adapter دفتر گردش امتیاز
- `babde3eee5c640803de3074c0e70967ce3a5b603` — ثبت Adapter در Registry
- `009e3ff6b6d9042c9e0e19d1477ff5ad0fa9b167` — سیاست دسترسی شعبه‌ای
- `79a56f52a0d432e00cb3f458eeb12b62508ee189` — شناسه رکورد و زمان وقوع و ارجاع برگشت
- `0bb9c368fed96fa69c488f6a3881f52c27b53e4b` — مستندسازی منبع Export در OpenAPI

این Adapter هنوز تست Feature و Build نشده است.

## 8.20 انتشار رویدادهای چرخه امتیاز وفاداری

- سه Webhook جدید در Allowlist و OpenAPI تعریف و به مسیر واقعی دفتر امتیاز وصل شدند: `loyalty.points.earned`، `loyalty.points.redeemed` و `loyalty.return.adjusted`.
- رخداد کسب امتیاز با شناسه فروش، رخداد مصرف با شناسه Redemption و اصلاح مرجوعی با شناسه Return به‌عنوان Source ID منتشر می‌شوند؛ کلید idempotency تحویل برای هر Endpoint مستقل می‌ماند.
- Payload فقط شناسه‌های عملیاتی، شماره عضویت، تغییر امتیاز، مانده، مبلغ/ارز یا مرجع فروش/مرجوعی را دارد؛ شماره تماس، ایمیل و Metadata دفتر امتیاز منتشر نمی‌شود.
- صف ارسال از `afterCommit` استفاده می‌کند و پیش از Commit شدن تراکنش دفتر امتیاز Job ارسال نمی‌شود.
- مصرف امتیاز در عملیات شعبه‌ای پس از مجوزدهی مبدأ، مسیر داخلی مورداعتماد را اجرا می‌کند و کنترل Tenant/Workspace و رضایت/تنظیمات سایر یکپارچه‌سازی‌ها حفظ می‌شود.

Commitها:
- `de204b6ba5696b6c0ff6d0bcd756c6b8fce4a3d5` — اتصال رویدادهای کسب/مصرف/اصلاح امتیاز
- `cf88357a95f12cdeca028f53848dc3cf645b6a5b` — حفظ مجوز عملیات شعبه در مصرف امتیاز
- `86a78f94b13f35ba1afd5ef71461e2a7eea27d94` — افزودن رخدادها به Allowlist
- `8b9135e904f9276502fada80c9a919fb90275fc1` — مستندسازی رخدادها در OpenAPI
- `c43c2f106f56544dedf356de9d09aa06ca023931` — دقیق‌سازی نام رویداد مرجوعی
- `f0c893fa32f3cfbf8d0c08f40aa77e43db4309e3` — به‌روزرسانی Allowlist
- `2600051d65e92e4d80c6762aeedb63372df1844d` — به‌روزرسانی OpenAPI

تست ترتیب رخداد، idempotency تحویل چند Endpoint و هم‌زمانی تراکنش هنوز اجرا نشده است.

## 8.21 جلوگیری از فیلتر شعبه گمراه‌کننده در Export

- برای منابع فاقد مالکیت شعبه‌ای شامل Party، Product، Loyalty Member، Loyalty Points Ledger و Workspace Bundle، ارسال فیلتر `branch_id` از سمت سرور رد می‌شود.
- رابط کاربری با انتخاب این منابع، انتخابگر شعبه را پنهان و توضیح می‌دهد که خروجی در سطح کل Workspace است؛ تغییر منبع نیز انتخاب قبلی شعبه را پاک می‌کند.
- برای Exportهای دارای مالکیت شعبه‌ای، اعتبار شعبه فعال و عضویت در محدوده مجاز همچنان کنترل می‌شود.
- OpenAPI نیز محدودیت `branch_id` را صریحاً مستند می‌کند.

Commitها:
- `f67b058d4e05a711f55486931c90266aa960f16a` — رد فیلتر شعبه برای منابع workspace-wide
- `070386da92288c2e3dba0527d6c19dc52371c361` — هماهنگ‌سازی رابط کاربری
- `e028dbe5eda7e6f7637cf0acf312d89038e70326` — مستندسازی محدودیت در OpenAPI

این مسیر هنوز تست Feature و Build نشده است.

## 9. NEXT ACTION — ادامه الزامی

1. بازبینی نهایی رفتارهای لبه‌ای در workerهای هم‌زمان و callbackها، و تکمیل آزمون‌های رگرسیون متناظر.
2. تطبیق Schema، مثال پاسخ‌ها، Scope و کدهای خطا در OpenAPI با تمام مسیرهای جاری.
3. ثبت قرارداد واقعی Provider پیامک پس از انتخاب سرویس‌دهندهٔ تجاری؛ در حال حاضر فقط Adapter عمومی HTTP قابل تنظیم است.
4. اجرای پایانی تست SQLite/MySQL 8.4، Build/TypeScript، Static Analysis، Security Audit و GitHub Actions؛ گزارش نتایج و سپس انتظار برای تست محلی و تأیید کاربر. این شاخه به‌صورت خودکار Merge نمی‌شود و `main` دست‌نخورده می‌ماند.

**آخرین کارهای تکمیل‌شده در این نوبت:** گزارش‌های وفاداری و کمپین، مدیریت وضعیت پاداش، لغو امن کمپین و توقف Worker پس از لغو، گزارش تحویل پیامک، رویداد Webhook برگشت فروش، سازگارسازی رویدادهای داخلی با مجوز شعبه‌ای، و تکمیل مدل پاسخ‌های OpenAPI. تست، Build و اعتبارسنجی خودکار هنوز اجرا نشده‌اند.
