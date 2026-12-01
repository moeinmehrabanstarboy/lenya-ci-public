# وابستگی‌های Backend برای تکمیل ماژول‌های تخصصی و UX

**مالک Frontend:** دستیار شماره ۲ — شاخه `ai-business-ux-completion`  
**مبنای بررسی:** HEAD شاخه در تاریخ 2026-11-30  
**هدف:** تبدیل صفحه‌های عمودی از Prototype به گردش کار واقعی بدون ساخت Ledger یا منطق مالی موازی.

## وضعیت موجود قابل اثبات

### عملیات مشترک موجود

در `routes/operations.php` و `SharedOperationsController` این قابلیت‌ها وجود دارند:

- طرف‌های تجاری و وضعیت آن‌ها
- ایجاد کالا/خدمت و دسته‌بندی
- ایجاد انبار، تعدیل و انتقال موجودی
- سفارش خرید، دریافت خرید و برگشت خرید
- سفارش فروش، نهایی‌سازی فروش، برگشت فروش
- فروش POS
- افتتاح شیفت صندوق، گردش صندوق و بستن شیفت

`SharedOperationsService` زمینه Tenant و Workspace را از سرور اعتبارسنجی می‌کند، نوشتن‌ها را تراکنشی انجام می‌دهد، قفل ردیفی و idempotency را در عملیات حساس به کار می‌برد و برای اثرات مالی از `RecordFinancialTransaction` مشترک استفاده می‌کند. این سرویس نباید در عمودی‌ها با Ledger یا محاسبات مالی موازی جایگزین شود.

### محدودیت اتصال فعلی

- صفحه‌های `resources/js/pages/verticals/**` فعلاً به routeهای اختصاصی متصل نشده‌اند؛ routeهای عملیاتی موجود زیر `/workspaces/{workspace}/operations/{section}` صفحه‌های مشترک Workspace را render می‌کنند.
- قرارداد محصول فعلی کالا را با SKU، نام، نوع، واحد، دسته و `track_inventory` می‌سازد؛ barcode، variants/attributes، قیمت‌گذاری و موجودی رزروشده قرارداد تخصصی ندارند.
- Personal Finance حساب، تراکنش، بودجه، هدف، تقویم و گزارش Backend دارد؛ صفحه `personal-finance/recurring` طبق QA handoff هنوز Prototype محلی است.
- چهار عمودی هنوز در سطح domain سرویس/API مستقل خود را ندارند. صفحه‌های فعلی داده نمونه دارند و نباید success یا ذخیره دائمی را القا کنند.

## ماتریس وابستگی به دستیار شماره ۱

| عمودی | قابل استفاده مجدد از Shared Operations | API/قرارداد تخصصی موردنیاز |
|---|---|---|
| فروشگاه | طرف حساب، کاتالوگ پایه، انبار، خرید/دریافت/مرجوعی، فروش/POS، صندوق و ثبت مالی موجود | تنوع و ویژگی کالا، barcode، قیمت/واحد قیمت معتبر، موجودی به تفکیک Branch و رزرو موجودی؛ قراردادهای read/detail و pagination برای صفحات عمودی |
| رستوران | کاتالوگ پایه و فروش/POS و حسابداری مشترک | منو و افزودنی‌ها، سالن/میز و وضعیت میز، چرخه سفارش و صف آشپزخانه، رزرو/صف انتظار، صورتحساب و تسویه سفارش |
| گیم‌نت | کاتالوگ خدمات و ثبت فروش/درآمد از مسیر مالی مشترک | ایستگاه و نوع دستگاه، وضعیت عملیاتی، شروع/پایان نشست، تعرفه و snapshot قیمت، کنترل هم‌زمانی نشست، صف/رزرو و محاسبه هزینه قابل ممیزی |
| هتل/اقامتگاه | کاتالوگ خدمات و اثر مالی از مسیر Ledger مشترک | نوع اتاق، اتاق و وضعیت خانه‌داری، availability و جلوگیری از هم‌پوشانی رزرو، رزرو، check-in/check-out، folio و ثبت هزینه خدمات |
| امور مالی شخصی | سرویس‌های فعلی دفترکل شخصی | قواعد تکرارشونده، preview موعد بعدی، مکث/فعال‌سازی/لغو و اجرای امن زمان‌بندی‌شده با timezone و idempotency؛ هیچ پرداخت خودکاری بدون تصمیم محصول و تأیید مستقل اضافه نشود |

## قراردادهای لازم برای همه عمودی‌ها

1. Controller/routeهای محافظت‌شده برای صفحات عمودی که Workspace و نوع کسب‌وکار را از context معتبر سرور resolve کنند.
2. داده اولیه صفحه شامل Workspace، Branch فعال/مجاز، مجوزهای مؤثر و داده صفحه‌بندی‌شده؛ شناسه Tenant یا Workspace ارسالی مرورگر مرجع امنیت نباشد.
3. پاسخ‌های mutation با پیام/وضعیت معتبر؛ Frontend فقط بعد از پاسخ موفق سرور success نمایش دهد و خطاهای validation/domain را حفظ کند.
4. عملیات حساس دارای idempotency، optimistic concurrency یا قفل مناسب، audit و transaction باشند.
5. برای همه اثرات مالی، همان سرویس مالی و حساب‌های مجاز Workspace استفاده شود. هیچ عمودی جدول Ledger یا منطق بدهکار/بستانکار اختصاصی ایجاد نکند.
6. تعریف currency، rounding، timezone، tax، cancellation/refund و policyهای تجاری باید صریح و تأییدشده باشد؛ Frontend نباید مقدار پیش‌فرض تجاری اختراع کند.
7. خطاهای قابل انتظار شامل دسترسی غیرمجاز، Workspace/Branch خارج از scope، موجودی ناکافی، منبع غیرفعال، تعارض نسخه، عملیات تکراری و transition نامعتبر، پاسخ قابل نمایش داشته باشند.

## کارهای دستیار شماره ۲ پس از تثبیت قراردادها

- اتصال فرم‌ها و فهرست‌ها با Inertia `useForm/router` به routeهای تأییدشده.
- تبدیل state نمونه به props واقعی؛ حذف داده‌های fixture از مسیرهای عملیاتی.
- نگه‌داشتن دموها فقط در محیط/حالت مشخص‌شده و با برچسب روشن.
- تکمیل loading، empty، error، validation، success، confirmation و disabled reason.
- اتصال ناوبری عمودی به routeهای واقعی Workspace و Branch.
- افزودن Frontend contract tests برای payload، خطا، scope و عدم نمایش success کاذب.
- اجرای QA مرورگر برای RTL، موبایل/تبلت، keyboard و focus.

## معیار پذیرش ادغام دو workstream

- هر سناریوی کاربر از صفحه عمودی آغاز شود و تا نتیجه ذخیره‌شده و قابل مشاهده در Backend ادامه یابد.
- برای Store خرید/دریافت باعث تغییر موجودی شود و فروش/مرجوعی از مسیر Shared Operations و Ledger مشترک عبور کند.
- برای Restaurant سفارش تا صورتحساب و تسویه؛ برای Gaming شروع تا پایان نشست؛ برای Hospitality رزرو تا خروج مهمان، همگی با تست Feature و Frontend پوشش داشته باشند.
- Personal Finance recurring تا وقتی Scheduler و idempotency و تست اجرا نشده‌اند، قابلیت واقعی معرفی نشود.
- تست‌های جداسازی Tenant/Workspace/Branch و مجوز برای هر endpoint اجرا شوند.
- هیچ‌یک از این تغییرات از طریق merge به شاخه دیگر انجام نشود؛ ادغام فقط با تأیید مالک پروژه انجام شود.

## شواهد مبنای این سند

- `routes/operations.php`
- `app/Http/Controllers/Workspaces/Operations/SharedOperationsController.php`
- `app/Services/Operations/SharedOperationsService.php`
- `docs/product/verticals/frontend-qa-handoff.md`
- `docs/product/personal-finance/qa-handoff.md`

## ریسک هم‌پوشانی با workstream دیگر

شاخه `ai-shared-operations-ux` (PR شماره ۵) و شاخه `ai-business-ux-completion` (PR شماره ۱۱) هر دو تعدادی از مسیرهای `resources/js/pages/verticals/**` را تغییر داده‌اند. در ادغام نهایی باید diff هر فایل مشترک بررسی و تغییرهای هر دو طرف حفظ شوند؛ ادغام خودکار یا cherry-pick دسته‌جمعی بدون reconciliation توصیه نمی‌شود. دستیار شماره ۲ روی شاخه دیگر commit یا فایل تغییر نداده است.


## وضعیت جدید اتصال فروشگاه در شاخه دستیار شماره ۲

اتصال Frontend فروشگاه به APIهای Shared Operations موجود انجام شده است:

- /workspaces/{workspace}/store داشبورد زنده فروشگاه است.
- products به catalog، inventory به inventory، purchases به purchasing، sales به pos، orders به sales و customers/suppliers به parties نگاشت می‌شوند.
- دسترسی خواندن از عضویت فعال Workspace و دسترسی نوشتن از نقش owner/manager در SharedOperationsService کنترل می‌شود.
- POS فروش را با حساب و دسته درآمد همان Workspace به دفترکل مشترک متصل می‌کند.
- خرید و دریافت فعلاً پیش‌نویس خرید و گردش موجودی را پشتیبانی می‌کند؛ payable، پرداخت تأمین‌کننده و سند مالی خرید در API فعلی پوشش داده نشده است.

موارد بعدی که هنوز نیازمند Backend هستند:
- Restaurant: منو با دسته/افزودنی، سفارش، میز، وضعیت آشپزخانه و تسویه.
- Gaming: دستگاه، تعرفه زمان‌محور، نشست با ساعت سرور، پایان و تسویه.
- Hospitality: نوع اتاق، availability lock، رزرو، check-in/out، folio و صورتحساب.
- Store: پرداخت/بدهی خرید و سند مالی خرید؛ همچنین variant/barcode/price-list/branch stock در مدل عملیات فعلی نیست.

## وضعیت جدید Backend رستوران — ۲۰۲۶/۱۲/۰۱

اولین برش قابل آزمون Backend رستوران در شاخه \`development\` اضافه شده است:

- Migration \`2026_12_01_170000_create_restaurant_domain_tables.php\`: دسته و آیتم منو، سالن، میز، سفارش، snapshot سطر سفارش و رویدادهای چرخه سفارش؛ FKهای مرکب Tenant/Workspace/Branch و حذف محدودکننده برای حفظ تاریخچه.
- \`RestaurantService\` و \`RestaurantController\`: بررسی Tenant فعال، Workspace کسب‌وکار، نوع سازمان رستوران/کافه، Branch فعال، عضویت و نقش؛ کنترل Entitlement برای نوشتن.
- مسیرهای محافظت‌شده زیر \`/workspaces/{workspace}/branches/{branch}/restaurant\`:
  - \`GET /data\` دریافت منو، میزها و سفارش‌های شعبه
  - \`POST /menu/categories\` و \`POST /menu/items\`
  - \`POST /dining/areas\` و \`POST /dining/tables\`
  - \`POST /orders\`
  - \`PATCH /orders/{order}/status\`
- سفارش‌های سالن، بیرون‌بر و ارسال؛ گروه افزودنی با حداقل/حداکثر انتخاب، کنترل تعلق گزینه به آیتم منو و snapshot نام/مبلغ/ارز افزودنی؛ snapshot نام/قیمت/ارز آیتم؛ idempotency کلید سفارش در محدوده Branch؛ revision و کنترل تعارض برای تغییر وضعیت؛ ثبت دلیل اجباری برای لغو.
- وضعیت سفارش: \`submitted → confirmed → preparing → ready → completed\` و لغو از وضعیت‌های مجاز؛ میز پس از تکمیل به \`awaiting_payment\` می‌رود و خودکار آزاد نمی‌شود.
- رویدادهای منو، سالن، میز و سفارش در Audit ثبت می‌شوند.
- شواهد: اجرای کامل Laravel روی MySQL 8.4 در Commit \`4e84dca11bf67fbf4a9d14e81e5fcb7ebfb67f1e\`: **۲۲۸ تست و ۱۴۵۰ assertion موفق**.

### محدودیت‌های صریح این برش

این Backend هنوز تکمیل ماژول رستوران نیست. رزرو و صف انتظار، مسیریابی ایستگاه آشپزخانه و KDS، افزودن اقلام به سفارش باز، صورتحساب، مالیات، تخفیف، تسویه و اتصال UI باقی‌اند. تا تعیین سیاست محصول، نرخ مالیات، گرد کردن مبلغ، تخفیف، پرداخت و تسویه پیاده‌سازی نشده‌اند. Frontend باید این endpoint را از مسیر داده واقعی متصل کند و صفحه Prototype را به‌عنوان قابلیت زنده معرفی نکند.

## وضعیت جدید Backend گیم‌نت — ۲۰۲۶/۱۲/۰۱

اولین برش عملیاتی گیم‌نت در شاخه `development` اضافه شده است:

- Migration `2026_12_01_172000_create_gaming_center_tables.php`: ایستگاه‌ها، نشست‌ها و رویدادهای نشست با کلیدهای مرکب Tenant/Workspace/Branch، FKهای محدودکننده و کلید یکتای idempotency.
- `GamingCenterService` و `GamingCenterController`: resolve کردن Tenant فعال، Workspace کسب‌وکار، نوع فعالیت گیم‌نت، Branch فعال، عضویت و نقش؛ کنترل entitlement برای نوشتن.
- مسیرهای محافظت‌شده زیر `/workspaces/{workspace}/branches/{branch}/gaming`:
  - `GET /data` فهرست ایستگاه‌ها، نشست‌ها و زمان سپری‌شده مبتنی بر ساعت سرور
  - `POST /stations` ایجاد ایستگاه
  - `POST /stations/{station}/sessions` شروع نشست idempotent
  - `PATCH /sessions/{session}/end` پایان نشست با revision مورد انتظار و کلید idempotency
- شروع و پایان نشست در تراکنش انجام می‌شود؛ قفل Workspace و ایستگاه مانع شروع هم‌زمان چند نشست روی یک ایستگاه می‌شود؛ وضعیت ایستگاه و نشست با هم تغییر می‌کنند.
- زمان شروع/پایان و مدت نشست فقط از سرور محاسبه می‌شوند؛ تکرار درخواست همان نتیجه قبلی را می‌دهد و استفاده مجدد از کلید برای payload متفاوت رد می‌شود.
- مجوز فعلی از `operations.view` و `operations.manage` نقش Workspace استفاده می‌کند؛ عضو می‌تواند مشاهده کند ولی نمی‌تواند ایستگاه یا نشست ایجاد کند.
- رویدادهای ایجاد ایستگاه و شروع/پایان نشست از مسیر allowlist مرکزی Audit ثبت می‌شوند.
- شواهد: workflow `operations-mysql` روی commit `a0edae789a741a378b36747f505c1d71a7c14a0f` موفق شد؛ **۲۵۲ تست و ۱۷۱۰ assertion** روی MySQL 8.4.

### محدودیت‌های صریح این برش

این هنوز تکمیل ماژول گیم‌نت نیست: مدیریت وضعیت تعمیر/خارج از سرویس ایستگاه، تعرفه و بسته زمانی، رزرو و صف انتظار، خدمات جانبی، صورتحساب و تسویه و گزارش‌های تحلیلی باقی‌اند. عمداً هیچ نرخ، مالیات، گردکردن یا مبلغی اختراع نشده و هیچ پرداخت خودکاری ثبت نمی‌شود. مدت نشست واقعی است، اما تا تعریف سیاست تعرفه و تأیید محصول، مبلغ قابل پرداخت یا سند مالی ایجاد نمی‌شود.
