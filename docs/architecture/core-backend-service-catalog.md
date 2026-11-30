# Lenya — فهرست سرویس‌ها و قراردادهای Backend

این سند فهرست اجرایی سرویس‌ها و Routeهای Core موجود در شاخه `ai-core-platform` است. این فهرست برای اتصال ماژول‌های محصول به هسته مشترک تهیه شده و به معنی فعال بودن پرداخت آنلاین یا کامل بودن همه تصمیم‌های محصول نیست.

## ۱. مرز احراز هویت و Tenant

تمام Routeهای زیر از گروه `auth` استفاده می‌کنند. در صورت فعال بودن `AUTH_EMAIL_VERIFICATION_REQUIRED`، Middleware تأیید ایمیل نیز اعمال می‌شود. هیچ کنترل امنیتی نباید صرفاً به وضعیت دکمه یا Props رابط کاربری متکی باشد.

| Method | Path | Route name | کاربرد |
|---|---|---|---|
| POST | `/tenant/switch` | `tenant.switch` | تغییر Tenant فعال؛ محدودیت ۱۰ درخواست در دقیقه |
| GET | `/workspaces/business` | `workspaces.business.create` | فرم ایجاد Business Workspace |
| POST | `/workspaces/business` | `workspaces.business.store` | ایجاد Business Workspace؛ مالک Tenant و Entitlement لازم است؛ محدودیت ۵ درخواست در دقیقه |

سرویس‌های پایه:
- `App\\Services\\Tenancy\\ProvisionPersonalTenant`: ایجاد Tenant و Workspace شخصی هنگام Provision کاربر.
- `App\\Services\\Tenancy\\SwitchCurrentTenant`: اعتبارسنجی عضویت در Tenant مقصد، تغییر Tenant فعال و چرخش Session.
- `App\\Support\\Tenancy\\CurrentTenant`: مرجع Tenant فعال سمت سرور؛ شناسه ارسالی کاربر مرز امنیتی محسوب نمی‌شود.
- `App\\Services\\Workspaces\\CreateBusinessWorkspace`: ایجاد Workspace، Organization و عضویت مالک در یک گردش‌کار کنترل‌شده.
- `App\\Services\\Subscriptions\\EntitlementService`: کنترل ظرفیت ساخت Workspace در Backend.

## ۲. Organization، Branch و عضویت Workspace

| Method | Path | Route name | کاربرد |
|---|---|---|---|
| GET | `/workspaces/{workspace}/organization` | `workspaces.organization.edit` | خواندن اطلاعات Organization |
| PUT | `/organizations/{organization}` | `organizations.update` | ویرایش Organization؛ مالک Workspace، قفل تراکنشی و allow-list فیلدها |
| GET | `/workspaces/{workspace}/branches` | `workspaces.branches.index` | فهرست شعب |
| POST | `/workspaces/{workspace}/branches` | `workspaces.branches.store` | ساخت شعبه |
| PUT | `/branches/{branch}` | `branches.update` | ویرایش شعبه |
| DELETE | `/branches/{branch}` | `branches.destroy` | حذف شعبه با کنترل وابستگی‌ها و شعبه اصلی |
| GET | `/invitations/{token}` | `invitations.show` | نمایش امن دعوت‌نامه و اطلاعات پالایش‌شده |
| POST | `/invitations/{token}/accept` | `invitations.accept` | پذیرش دعوت منطبق با ایمیل؛ محدودیت ۵ درخواست در دقیقه |
| GET | `/workspaces/{workspace}/members` | `workspaces.members.index` | اعضا، دعوت‌ها و Audit Trail |
| POST | `/workspaces/{workspace}/members` | `workspaces.members.store` | ایجاد دعوت‌نامه؛ محدودیت ۵ درخواست در دقیقه |
| DELETE | `/workspaces/{workspace}/invitations/{invitation}` | `workspaces.invitations.destroy` | لغو دعوت‌نامه؛ محدودیت ۱۰ درخواست در دقیقه |
| PATCH | `/workspaces/{workspace}/members/{user}` | `workspaces.members.update` | تغییر نقش یا وضعیت عضو؛ محدودیت ۲۰ درخواست در دقیقه |
| DELETE | `/workspaces/{workspace}/members/{user}` | `workspaces.members.destroy` | حذف عضویت؛ محدودیت ۲۰ درخواست در دقیقه |

سرویس‌های اصلی:
- `CreateBranch`, `UpdateBranch`, `DeleteBranch`: چرخه عمر شعبه؛ Workspace قفل می‌شود تا تغییر هم‌زمان شعبه اصلی ناسازگار نشود.
- `UpdateOrganization`: مالکیت Workspace، تراکنش، قفل ردیف، allow-list و Audit با Metadata پالایش‌شده.
- `ManageWorkspaceMembers`: افزودن، تغییر و حذف عضویت؛ نقش مالک قابل حذف یا تغییر نیست.
- `CreateWorkspaceInvitation`, `AcceptWorkspaceInvitation`, `RevokeWorkspaceInvitation`: چرخه دعوت با توکن تصادفی ۶۴ نویسه‌ای و ذخیره SHA-256، تطبیق ایمیل، انقضای ۷۲ ساعته، پذیرش و لغو تراکنشی.
- `ListWorkspaceAuditEvents`, `RecordAuditEvent`: خواندن و ثبت رخدادهای حساس.

### نقش‌ها و حالت فقط‌خواندنی

- نقش‌های فعلی Workspace: `owner`, `manager`, `member`. نقش‌های قابل پیکربندی و ماتریس Permission مستقل هنوز وجود ندارند.
- مالک Workspace مدیریت Organization، شعب، اعضا و دعوت‌ها را انجام می‌دهد؛ قابلیت‌های مالی/عملیاتی هر ماژول در Authorization سمت سرور کنترل می‌شوند.
- در Workspace خارج از سهمیه، ساخت دعوت جدید و افزایش دسترسی عضو مسدود است. پذیرش دعوت معتبر ایجادشده پیش از کاهش پلن ممکن است، ولی همه نوشتن‌های بعدی همچنان فقط‌خواندنی می‌مانند.
- در Workspace فقط‌خواندنی، تنزل نقش، غیرفعال‌کردن و حذف عضو و لغو دعوت معلق مجاز است؛ افزودن مستقیم عضو، ارتقای نقش و فعال‌سازی مجدد عضویت مسدود است.
- اولین شعبه به‌طور خودکار شعبه اصلی است. شعبه اصلی فعلی نمی‌تواند بدون ارتقای شعبه جایگزین از این وضعیت خارج شود.

## ۳. حسابداری و دفترکل مشترک Workspace

| Method | Path | Route name | کاربرد |
|---|---|---|---|
| GET | `/workspaces/{workspace}/financial-accounts` | `workspaces.financial-accounts.index` | فهرست حساب‌ها و مانده دفترکل |
| POST | `/workspaces/{workspace}/financial-accounts` | `workspaces.financial-accounts.store` | ساخت حساب مالی |
| PATCH | `/workspaces/{workspace}/financial-accounts/{account}` | `workspaces.financial-accounts.update` | ویرایش فیلدهای مجاز حساب |
| PATCH | `/workspaces/{workspace}/financial-accounts/{account}/status` | `workspaces.financial-accounts.status` | فعال/غیرفعال کردن حساب |
| GET | `/workspaces/{workspace}/ledger` | `workspaces.ledger.index` | دفترکل با فیلتر و صفحه‌بندی |
| POST | `/workspaces/{workspace}/ledger` | `workspaces.ledger.store` | ثبت درآمد، هزینه یا انتقال؛ کلید idempotency اجباری |
| POST | `/workspaces/{workspace}/ledger/{entry}/reverse` | `workspaces.ledger.reverse` | برگشت ثبت قطعی |
| POST | `/workspaces/{workspace}/financial-categories` | `workspaces.financial-categories.store` | ایجاد دسته درآمد/هزینه |
| PATCH | `/workspaces/{workspace}/financial-categories/{category}` | `workspaces.financial-categories.status` | تغییر وضعیت دسته |
| POST | `/workspaces/{workspace}/cost-centers` | `workspaces.cost-centers.store` | ایجاد مرکز هزینه |
| PATCH | `/workspaces/{workspace}/cost-centers/{costCenter}` | `workspaces.cost-centers.status` | تغییر وضعیت مرکز هزینه |
| GET | `/workspaces/{workspace}/budgets` | `workspaces.budgets.index` | فهرست بودجه‌ها و Actual |
| POST | `/workspaces/{workspace}/budgets` | `workspaces.budgets.store` | ایجاد بودجه |
| PATCH | `/workspaces/{workspace}/budgets/{budget}` | `workspaces.budgets.status` | فعال/بایگانی کردن بودجه |
| GET | `/workspaces/{workspace}/financial-reports` | `workspaces.financial-reports.index` | گزارش مالی |
| GET | `/workspaces/{workspace}/financial-reports/export` | `workspaces.financial-reports.export` | خروجی CSV خصوصی و بدون Cache |

سرویس‌های اصلی:
- `CreateFinancialAccount`, `UpdateFinancialAccount`, `SetFinancialAccountStatus`
- `CreateFinancialCategory`, `CreateCostCenter`, `SetFinancialReferenceStatus`
- `RecordFinancialTransaction`, `ReverseFinancialTransaction`
- `CreateFinancialBudget`, `ListWorkspaceBudgets`, `SetFinancialBudgetStatus`
- `BuildFinancialReport`
- `FinancialAccountAuthorization`
- `RecordAuditEvent`

### قرارداد دفترکل

- هر تراکنش قطعی دو خط Debit/Credit متوازن با مبلغ Decimal دقیق ایجاد می‌کند؛ پول با Float محاسبه نمی‌شود.
- مقدار پول در Schema با دقت ثابت `DECIMAL(20,4)` نگهداری می‌شود.
- ثبت قطعی قابل ویرایش/حذف نیست؛ اصلاح از مسیر Reverse با ثبت معکوس انجام می‌شود.
- `idempotency_key` برای تمام نوشتن‌های جدید اجباری است. Retry با همان کلید و Payload همان ثبت را برمی‌گرداند؛ استفاده دوباره از کلید با Payload متفاوت رد می‌شود.
- حساب، دسته، مرکز هزینه و شعبه باید به همان Tenant/Workspace تعلق داشته باشند؛ ارز حساب‌ها با تراکنش سازگار باشد.
- مانده حساب از خطوط دفترکل محاسبه می‌شود، نه از ستون مانده قابل‌ویرایش.
- ماژول‌های محصول نباید مستقیماً `LedgerEntry` یا `LedgerLine` بسازند؛ باید سرویس `RecordFinancialTransaction` را در همان تراکنش دیتابیس عملیات والد فراخوانی کنند.
- قرارداد ورودی، قواعد Debit/Credit و الگوی کلید عملیات مشترک در `docs/architecture/financial-ledger-contract.md` آمده است.

## ۴. امور مالی شخصی

همه Routeهای شخصی به Workspace شخصی Tenant فعال متصل‌اند؛ جداکردن داده‌های شخصی از Business Workspace در Backend انجام می‌شود.

| Method | Path | Route name |
|---|---|---|
| GET | `/personal-finance` | `personal-finance.index` |
| GET | `/personal-finance/accounts` | `personal-finance.accounts.index` |
| POST | `/personal-finance/accounts` | `personal-finance.accounts.store` |
| PATCH | `/personal-finance/accounts/{account}` | `personal-finance.accounts.update` |
| PATCH | `/personal-finance/accounts/{account}/status` | `personal-finance.accounts.status` |
| GET | `/personal-finance/transactions` | `personal-finance.transactions.index` |
| POST | `/personal-finance/transactions` | `personal-finance.transactions.store` |
| POST | `/personal-finance/transactions/{entry}/reverse` | `personal-finance.transactions.reverse` |
| POST | `/personal-finance/categories` | `personal-finance.categories.store` |
| GET | `/personal-finance/budgets` | `personal-finance.budgets.index` |
| POST | `/personal-finance/budgets` | `personal-finance.budgets.store` |
| PATCH | `/personal-finance/budgets/{budget}/status` | `personal-finance.budgets.status` |
| GET | `/personal-finance/goals` | `personal-finance.goals.index` |
| POST | `/personal-finance/goals` | `personal-finance.goals.store` |
| PATCH | `/personal-finance/goals/{goal}/status` | `personal-finance.goals.status` |
| GET | `/personal-finance/reports` | `personal-finance.reports.index` |
| GET | `/personal-finance/reports/export` | `personal-finance.reports.export` |
| GET | `/personal-finance/calendar` | `personal-finance.calendar.index` |

این صفحات و عملیات از سرویس‌های مالی مشترک، دفترکل و گزارش استفاده می‌کنند؛ منطق دفترکل مستقل برای Personal Finance وجود ندارد.

## ۵. پلن و چرخه اشتراک

| Method | Path | Route name | کاربرد |
|---|---|---|---|
| GET | `/plans` | `plans.index` | مقایسه پلن‌های فعال و سهمیه |
| POST | `/subscription/cancellation` | `subscription.cancellation.schedule` | زمان‌بندی لغو در پایان دوره؛ محدودیت ۵ درخواست در دقیقه |
| POST | `/subscription/cancellation/resume` | `subscription.cancellation.resume` | بازگرداندن لغو پیش از پایان دوره؛ محدودیت ۵ درخواست در دقیقه |

سرویس‌ها:
- `ChangeSubscriptionPlan`: تغییر پلن فقط با کاربر مالک Tenant فعال؛ این سرویس پرداخت را انجام یا تأیید نمی‌کند.
- `EntitlementService`: سهمیه Business Workspace و تعیین Workspaceهای دارای مجوز نوشتن.
- `ManageSubscriptionCancellation`: زمان‌بندی و بازگرداندن لغو.
- `subscriptions:expire`: فرمان زمان‌بندی‌شده ساعتی برای تبدیل اشتراک پایان‌یافته به `expired` یا `canceled`.
- `SubscriptionEvent`: تاریخچه تغییرناپذیر چرخه اشتراک.

سیاست فعلی:
- پلن شخصی: فقط امور مالی شخصی، صفر Business Workspace.
- پلن کسب‌وکار: امور مالی شخصی و یک Business Workspace.
- پلن توسعه: چند Business Workspace؛ در کد فعلی سقف عددی مشخص نشده است.
- Workspaceهای مازاد پس از کاهش پلن حذف نمی‌شوند؛ Workspaceهای قدیمی‌تر طبق ترتیب ثابت، تا سقف سهمیه نوشتن دارند و بقیه فقط‌خواندنی‌اند.

## ۶. اتصال Shared Operations به حسابداری

Routeهای عملیات مشترک در `routes/operations.php` با همان Middleware احراز هویت گروه اصلی محافظت می‌شوند. سرویس `SharedOperationsService` مسئول طرف‌حساب‌ها، کاتالوگ، انبار، خرید، فروش، مرجوعی‌ها، POS و صندوق است.

تمام اثرهای مالی عملیات مشترک باید از `RecordFinancialTransaction` عبور کنند. کلیدهای پایدار از شناسه عملیات والد ساخته می‌شوند تا ثبت مالی تکراری نشود. ماژول‌های عمودی Store، Restaurant، Gaming و Hospitality باید از همین سرویس و قرارداد استفاده کنند، نه از دفترکل موازی.

## ۷. مواردی که هنوز نیازمند تصمیم محصول‌اند

- درگاه پرداخت، Checkout میزبانی‌شده، تأیید Webhook، قیمت، دوره صورتحساب، مالیات، Trial، تمدید خودکار و تمدید پس از انقضا.
- متریک‌های مصرف و آستانه‌های Fair Use، سهمیه مشترک منابع، و سقف نهایی پلن توسعه/شعب/اعضا؛ تا تعیین متریک و عدد، محدودیت ساختگی فعال نمی‌شود.
- ماتریس Permission قابل پیکربندی برای نقش‌های آینده؛ در حال حاضر نقش‌ها ثابت و مجوزها در هر دامنه کنترل می‌شوند.
- سیاست انتقال مالکیت، بستن Tenant، نگهداری قانونی یا ناشناس‌سازی برای حذف فیزیکی کاربران متصل به Tenant.
- تطبیق بانکی، نرخ تبدیل چندارزی، مالیات/صورتحساب رسمی و گزارش‌های تحلیلی پیشرفته.

## ۸. شواهد تست آخرین تحویل

روی آخرین Commit این شاخه:
- ۱۸۷ تست Laravel و ۱٬۰۶۴ assertion موفق.
- ۴۹ تست قرارداد Frontend موفق.
- ۲۰ تست MySQL 8.4 و ۵۰ assertion موفق؛ Migrationها و Shared Operations روی MySQL 8.4 اجرا شده‌اند.
- ممیزی آسیب‌پذیری وابستگی‌های Composer و npm موفق.

این شواهد به معنی تأیید Production یا انجام تست روی دیتابیس واقعی مالک پروژه نیستند.
