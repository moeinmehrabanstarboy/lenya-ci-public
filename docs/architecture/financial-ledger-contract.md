# Lenya — قرارداد هسته مالی و دفترکل مشترک

## مالکیت و محدوده

این قرارداد متعلق به Core Backend است. همه ماژول‌های محصول باید از سرویس دفترکل مشترک استفاده کنند و نباید دفترکل یا منطق محاسبه مانده مستقل بسازند.

## سرویس‌های اصلی

- `CreateFinancialAccount`: ساخت حساب مالی در Workspace.
- `CreateFinancialCategory`: ساخت دسته درآمد یا هزینه.
- `CreateCostCenter`: ساخت مرکز هزینه در سطح Workspace و در صورت نیاز Branch.
- `RecordFinancialTransaction`: ثبت درآمد، هزینه یا انتقال وجه.
- `ReverseFinancialTransaction`: برگشت ثبت‌شده با ایجاد ثبت معکوس؛ ویرایش یا حذف ثبت قطعی مجاز نیست.
- `BuildFinancialReport`: گزارش تجمیعی بر اساس داده‌های دفترکل.
- `CreateFinancialBudget` و `ListWorkspaceBudgets`: بودجه‌بندی Workspace.
- `RecordAuditEvent`: ثبت رویدادهای حساس مالی با Metadata محدود و پالایش‌شده.

## قرارداد ثبت تراکنش

ورودی سرویس `RecordFinancialTransaction::execute(Workspace $workspace, User $actor, array $data)`:

| Field | Required | Meaning |
|---|---|---|
| `type` | yes | `income`, `expense`, یا `transfer` |
| `amount` | yes | مبلغ مثبت با حداکثر چهار رقم اعشار |
| `currency` | yes | کد سه‌حرفی بزرگ؛ باید با حساب(ها) سازگار باشد |
| `financial_account_id` | حسب نوع | حساب مبدأ یا حساب دریافت/پرداخت |
| `destination_account_id` | برای انتقال | حساب مقصد متفاوت از حساب مبدأ |
| `category_id` | برای درآمد/هزینه | دسته فعال و هم‌نوع با تراکنش |
| `cost_center_id` | اختیاری | مرکز هزینه فعال و سازگار با شعبه |
| `branch_id` | اختیاری | شعبه فعال همان Workspace |
| `description` | اختیاری | توضیح با طول محدود |
| `occurred_at` | yes | زمان وقوع |
| `idempotency_key` | yes | کلید یکتا با ۱۶ تا ۶۴ نویسه از مجموعه مجاز |

### قواعد مالی

- مبالغ با Decimal دقیق و بدون محاسبات float ذخیره می‌شوند.
- برای هر ثبت، دو خط دفترکل با مبلغ یکسان و سمت Debit/Credit مخالف ساخته می‌شود.
- انتقال بین دو حساب فقط با ارز یکسان مجاز است.
- دسته درآمد فقط برای درآمد و دسته هزینه فقط برای هزینه پذیرفته می‌شود.
- حساب، دسته، مرکز هزینه و شعبه باید به همان Workspace و Tenant تعلق داشته باشند.
- حساب غیرفعال برای ثبت جدید قابل استفاده نیست.
- ثبت قطعی قابل ویرایش یا حذف نیست؛ اصلاح از مسیر Reverse و ثبت جایگزین انجام می‌شود.
- برگشت یک ثبت فقط یک بار مجاز است.
- مانده حساب از خطوط دفترکل محاسبه می‌شود؛ ستون مانده قابل‌ویرایش و مستقل منبع حقیقت نیست.
- ارزهای متفاوت در گزارش‌ها با هم جمع نمی‌شوند.

## تطبیق گزارش دسته‌بندی با دفترکل دوبل

- هر ردیف ژورنال که از کدینگ متصل به یک دسته درآمد یا هزینه استفاده می‌کند، `category_id` همان دسته را هنگام ثبت در `ledger_lines` ذخیره می‌کند؛ دسته ثبت قطعی به تاریخ ثبت وابسته است و از نگاشت بعدی کدینگ دوباره حدس زده نمی‌شود.
- حساب کدینگ متصل به دسته باید از نظر `account_type` و `normal_side` با نوع همان دسته سازگار باشد؛ یک حساب کدینگ نیز نمی‌تواند هم‌زمان به حساب مالی و دسته متصل شود. دسته باید هنگام ثبت فعال و در همان Tenant/Workspace باشد.
- سرویس ثبت ژورنال، `financial_category_id` نگاشت اولیه و قفل‌شده را با مقدار نهایی‌شده مقایسه می‌کند؛ تغییر هم‌زمان نگاشت موجب رد کل ثبت می‌شود.
- گزارش دسته‌ها، درآمد را بر اساس سمت بستانکار و هزینه را بر اساس سمت بدهکار مثبت می‌سنجد؛ سمت مقابل اثر منفی دارد. برگشت ژورنال با خطوط معکوس‌شده به‌صورت طبیعی از جمع دسته کم می‌کند.
- اجرای بودجه نیز از همین snapshot دسته و سمت خطوط استفاده می‌کند: بدهکار دسته هزینه مثبت و بستانکار آن منفی است؛ ثبت‌های `journal` و `reversal` با همین قاعده وارد Actual می‌شوند. مبالغ با ارز بودجه و بازه زمانی محلی سازمان تطبیق داده می‌شوند.
- برای ژورنال‌های تاریخی که پیش از ذخیره `category_id` نوشته شده‌اند، گزارش فقط در صورت وجود نگاشت دسته روی حساب کدینگ از آن نگاشت به‌عنوان fallback استفاده می‌کند. این fallback داده تاریخی دفترکل را تغییر نمی‌دهد.

## قرارداد idempotency

- کلید در سطح Tenant و Workspace یکتا است.
- هش درخواست به actor و فیلدهای canonical تراکنش متصل می‌شود.
- تکرار همان کلید با همان payload، همان ثبت قبلی را بازمی‌گرداند.
- استفاده مجدد از همان کلید برای payload متفاوت رد می‌شود.
- کلید برای تمام نوشتن‌های جدید الزامی است؛ null فقط برای داده‌های تاریخی باقی‌مانده از قبل قابل مشاهده است.
- درخواست‌کننده باید کلید را تا پایان چرخه Retry همان عملیات حفظ کند و برای یک عملیات جدید کلید تازه بسازد.
- قفل Workspace و Unique Constraint دیتابیس از ثبت هم‌زمان تکراری جلوگیری می‌کنند.

### الگوهای کلید در عملیات مشترک

برای جلوگیری از تولید دو ثبت مالی برای یک عملیات کسب‌وکار، کلیدهای داخلی از شناسه منبع مشتق می‌شوند:

| Operation | Idempotency key |
|---|---|
| ثبت وجه سفارش فروش | `sha256("operations.sale:" + saleOrderId)` |
| برگشت خرید دارای اثر مالی | `sha256("operations.purchase-return:" + purchaseReturnId)` |
| برگشت فروش دارای اثر مالی | `sha256("operations.sale-return:" + saleReturnId)` |
| حرکت صندوق | `sha256("operations.cash-movement:" + requestIdempotencyKey)` |

این مقادیر باید دقیقاً در همان تراکنش دیتابیس عملیات والد استفاده شوند؛ بررسی وضعیت سفارش/مرجوعی و ثبت مالی نباید در دو تراکنش مستقل انجام شود.

## دسترسی و مالکیت

- Tenant از CurrentTenant سمت سرور استخراج می‌شود؛ شناسه ارسالی کاربر مرز امنیتی محسوب نمی‌شود.
- Workspace باید متعلق به Tenant فعال باشد.
- فقط عضو فعال با نقش مجاز مالی می‌تواند عملیات را انجام دهد.
- کنترل entitlement و حالت Read-only در Backend انجام می‌شود.
- شناسه Branch، Account، Category و Cost Center باید در همان Workspace اعتبارسنجی شود.
- Audit برای ثبت، برگشت و تغییر وضعیت منابع مالی نگهداری می‌شود؛ Metadata نباید مبلغ یا داده شخصی غیرضروری را افشا کند.

## Routeهای فعلی

- `GET /workspaces/{workspace}/financial-accounts`
- `POST /workspaces/{workspace}/financial-accounts`
- `PATCH /workspaces/{workspace}/financial-accounts/{account}`
- `PATCH /workspaces/{workspace}/financial-accounts/{account}/status`
- `GET /workspaces/{workspace}/ledger`
- `POST /workspaces/{workspace}/ledger`
- `POST /workspaces/{workspace}/ledger/{entry}/reverse`
- `POST /workspaces/{workspace}/financial-categories`
- `POST /workspaces/{workspace}/cost-centers`
- `GET /workspaces/{workspace}/budgets`
- `POST /workspaces/{workspace}/budgets`
- `PATCH /workspaces/{workspace}/budgets/{budget}`
- `GET /workspaces/{workspace}/financial-reports`
- `GET /workspaces/{workspace}/financial-reports/export`

همه Routeها در گروه احراز هویت قرار دارند و مجوز منبع در Backend بررسی می‌شود. برای ثبت از endpoint دفترکل، `idempotency_key` الزامی است.

## نکات اتصال برای ماژول‌های محصول

ماژول فروشگاه، رستوران، گیم‌نت و هتل باید:
1. عملیات تجاری خود را در تراکنش دیتابیس با ثبت مالی متناظر هماهنگ کند.
2. کلید idempotency پایدار برای هر عملیات والد تولید کند.
3. از ایجاد مستقیم LedgerEntry یا LedgerLine خودداری کند.
4. شناسه حساب، دسته و شعبه را از منابع مجاز همان Workspace بگیرد.
5. شکست ثبت مالی را به شکست کامل عملیات والد تبدیل کند؛ وضعیت نیمه‌کاره مجاز نیست.
6. از تغییر یا حذف ثبت قطعی جلوگیری کند و برای اصلاح از سرویس Reverse استفاده کند.

## چندارزی اسناد مالی و تطبیق بانکی

- مبلغ سند، ارز سند و نرخ تبدیل سند به ارز پایه سازمان مستقل از مبلغ واقعی حساب بانکی/صندوق نگهداری می‌شوند.
- پرداختنی‌ها و دریافتنی‌ها علاوه بر snapshot سند، `account_amount`، `account_currency` و `account_exchange_rate` را روی پرداخت ثبت می‌کنند. برای حساب هم‌ارز سند یا ارز پایه، مبلغ حساب به‌صورت قطعی از snapshot موجود محاسبه می‌شود؛ برای ارز سوم، مبلغ واقعی حساب و نرخ تبدیل آن به ارز پایه باید صریحاً ارسال شوند.
- مانده سند با مبلغ ارز سند کاهش می‌یابد؛ سمت نقد/بانک دفترکل با معادل پایهٔ مبلغ واقعی حساب ثبت می‌شود. از نرخ بازار یا تبدیل ضمنی استفاده نمی‌شود.
- ورود صورت‌حساب بانکی صرفاً دادهٔ تطبیق ایجاد می‌کند و خودش ثبت دفترکل نمی‌سازد. تطبیق به حساب و ارز یکسان، مبلغ signed دقیق، محدوده Tenant/Workspace/Branch و ثبت دفترکل مجاز نیاز دارد. برای پرداخت‌های ارز سوم از snapshot مبلغ حساب استفاده می‌شود؛ دادهٔ تاریخیِ بدون snapshot از fallback سازگار با مقدار قدیمی استفاده می‌کند.
- تسویهٔ تکی و چندسندی چک از همان مسیر پرداختنی/دریافتنی استفاده می‌کند. در تسویهٔ چندسندی، مبلغ و نرخ حساب برای هر تخصیص مستقل ثبت می‌شود و جمع تطبیق صورت‌حساب در ارز واقعی حساب انجام می‌گیرد.
- برگشت ثبت‌شده با سند معکوس انجام می‌شود و سوابق اصلی حذف یا ویرایش نمی‌شوند. برگشت اختصاصی تسویهٔ چک فقط در صورت تطبیق دقیق شناسه پرداخت، حساب، ارز، مبلغ signed، شماره چک، سند مرتبط و رویداد immutable تسویه می‌تواند شواهد بانکی مستقیم همان چک را حفظ کند؛ محافظت عمومی از سایر تطبیق‌های بانکی برقرار است.
- ارزهای متفاوت در گزارش‌ها جدا می‌مانند، مگر آنکه یک گزارش صریحاً snapshot و نرخ تبدیل ثبت‌شده را برای ارز پایه استفاده کند.

## خارج از دامنه

اتصال مستقیم و زنده به بانک‌ها، ارسال مالیات/صورتحساب رسمی به سامانه‌های دولتی، قواعد قانونی تأییدنشده و دریافت خودکار نرخ لحظه‌ای ارز همچنان به قرارداد محصول، تأیید مالک و اتصال رسمی مستقل نیاز دارند. هیچ نرخ، نتیجهٔ پذیرش یا پاسخ provider از دادهٔ ساختگی استنتاج نمی‌شود.


## Shared personal/business financial identity

- Each financial account in the personal workspace is the canonical identity of the person's account. Its `financial_accounts.shared_account_id` points to itself.
- A business workspace uses a workspace/branch-local alias with the same `shared_account_id` when it records against that canonical account. The alias is a ledger mapping, not a second real bank account or a separate balance.
- Ledger entries and account foreign keys remain workspace-scoped. The personal dashboard aggregates through this identity link instead of moving business ledger records into the personal workspace.
- Personal finance aggregation includes the personal workspace and active business workspaces where the current user has an active owner membership. A user's employee/member access to someone else's business does not expose that business in their personal dashboard.
- Existing legacy accounts are linked automatically only when institution name, reference hint, account type and currency identify exactly one personal account. Ambiguous or incomplete records remain separate until explicitly reconciled.
- All totals and balances remain grouped by currency. No implicit foreign-exchange conversion is performed.


## بستن دوره حسابداری Workspace

- بستن دوره فقط برای مدیر مالی با دسترسی Workspace-wide مجاز است؛ کاربر محدود به شعبه نمی‌تواند یک Snapshot سراسری ایجاد کند.
- تاریخ شروع/پایان بر اساس منطقه زمانی Organization تفسیر و به بازه UTC نیمه‌باز برای خواندن دفترکل تبدیل می‌شود.
- Workspace در تراکنش بستن دوره قفل می‌شود. تمام مسیرهای اصلی ثبت مالی و بستن دوره همین قفل را رعایت می‌کنند تا ثبت جدید در حین Snapshot از قلم نیفتد.
- هر ثبت دوره باید حداقل دو خط داشته باشد، فقط سمت بدهکار/بستانکار معتبر داشته باشد و جمع دو سمت دقیقاً برابر باشد. توازن به تفکیک ارز بررسی می‌شود؛ نرخ‌های ارز مختلف با هم جمع نمی‌شوند.
- Snapshot شامل بازه، شمار ثبت‌ها/خطوط، جمع بدهکار/بستانکار به تفکیک ارز و هش SHA-256 از داده canonical است.
- دوره‌های بسته‌شده تغییر یا حذف نمی‌شوند و بازه‌های هم‌پوشان مجاز نیستند. تکرار همان idempotency key/payload همان Snapshot را برمی‌گرداند؛ استفاده از همان key برای بازه دیگر رد می‌شود.
- پس از بستن، ثبت و ژورنال جدید با تاریخ داخل دوره بسته و نیز برگشت‌هایی که تاریخ ثبتشان داخل دوره بسته باشد رد می‌شوند. برگشت سند قدیمی در یک دوره باز مجاز است و اثر مالی آن در همان دوره جدید ثبت می‌شود.
- قفل بانک و دوره حسابداری مستقل‌اند و هر دو باید برای ثبت/برگشت مرتبط رعایت شوند؛ بستن دوره حسابداری، Snapshot تطبیق بانکی را جایگزین نمی‌کند.
- هنوز هیچ سیاست قانونی/مالیاتی کشور خاص، اظهارنامه رسمی یا تصمیم درباره نگهداری اسناد قانونی از طریق این Snapshot استنتاج نمی‌شود.


## ترتیب قفل پرداخت بدهی/طلب و بستن صندوق

- تمام مسیرهای مالی که ممکن است خطوط دفترکل یا Snapshot صندوق را تغییر دهند، باید درون تراکنش ابتدا ردیف Workspace همان Tenant را با `lockForUpdate` قفل کنند.
- این ترتیب برای ثبت تراکنش، ثبت ژورنال، برگشت، ثبت سند پرداختنی، پرداخت پرداختنی، دریافت دریافتنی، بستن دوره حسابداری و بستن شیفت صندوق مشترک است.
- `FinancialDocumentService::payPayable` و `receiveReceivable` پیش از قفل سند AP/AR و حساب نقدی/بانکی، قفل Workspace را می‌گیرند؛ سپس ثبت ژورنال و ردیف پرداخت را در همان تراکنش نهایی می‌کنند.
- قفل Workspace نقطهٔ سریال‌سازی بین پرداخت و بستن شیفت است: اگر پرداخت زودتر قفل را بگیرد، ثبت دفترکل پیش از Snapshot بسته‌شدن قابل مشاهده است؛ اگر بستن شیفت زودتر قفل را بگیرد، Snapshot با ماندهٔ زمان بستن ذخیره و پرداخت بعد از آن در دفترکل ثبت می‌شود.
- رگرسیون‌های MySQL با دو پردازش و اتصال مستقل، رقابت پرداخت تأمین‌کننده/دریافت مشتری با بستن شیفت را پوشش می‌دهند. این تست‌ها نوشته شده‌اند اما تا مرحلهٔ نهایی اجرا نشده‌اند.


## تاریخ مؤثر پرداخت‌های AP/AR و idempotency

- اگر پرداخت بدهی `paid_at` یا دریافت طلب `received_at` داشته باشد، زمان ابتدا با منطقه زمانی Workspace تفسیر و به لحظه UTC canonical تبدیل می‌شود.
- هش payload شامل لحظه UTC صریح است. فرمت‌ها/offsetهای مختلفی که به یک لحظه واحد اشاره کنند، یک Retry یکسان‌اند؛ زمان متفاوت با همان کلید idempotency رد می‌شود.
- اگر تاریخ از درخواست حذف شده باشد، سیستم زمان جاری را برای ثبت ژورنال و ردیف Payment انتخاب می‌کند، اما `null` بودن ورودی در هش حفظ می‌شود. در نتیجه Retry دقیق همان payload، حتی با عبور زمان، همان Payment را برمی‌گرداند و به خاطر ساعت جدید رد نمی‌شود.
- زمان مؤثر در Payment row به UTC ذخیره می‌شود؛ زمان محلی نرمال‌شده به سرویس ژورنال فرستاده می‌شود تا تبدیل به UTC فقط یک‌بار انجام شود.
- آزمون `tests/Feature/Financial/FinancialAccountTest.php::test_ap_ar_payment_idempotency_includes_normalized_effective_timestamp` هر دو مسیر AP و AR، offset معادل، تاریخ متفاوت و Retry بدون تاریخ را پوشش می‌دهد. آزمون هنوز اجرا نشده است.
