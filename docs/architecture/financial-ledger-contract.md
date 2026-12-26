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
