# Tool Registry v1 — دستیار دوم

## قرارداد اتصال
این ماژول فقط از Interface ثابت `App\\Ai\\Contracts\\AiToolProvider` استفاده می‌کند. Provider از طریق Tag زیر کشف می‌شود:

- `lenya.ai.tool-providers`
- Provider اختصاصی: `App\\Ai\\Actions\\ActionsServiceProvider`
- Route fragment: `routes/ai/actions.php`؛ Prefix و middleware فقط توسط Core loader اعمال می‌شود.

هیچ Interface مشترک، `bootstrap/providers.php`، `routes/ai.php` یا Provider مرکزی در این شاخه تغییر نمی‌کند.

## قالب تعریف Tool
هر تعریف شامل key یکتا، version سه‌قسمتی، شرح، operation، permissionهای لازم، scope، sensitivity، نیاز Approval، timeout، rate-limit و Schema ورودی/خروجی است. Tool ناشناخته، تعریف تکراری، نسخه نامعتبر و Schema ناقص fail-closed هستند.

Schema validator فقط subset کنترل‌شده JSON Schema را می‌پذیرد: object، array، string، integer، number، boolean، required، properties، enum، min/max، pattern، date/email و محدودیت اندازه/عمق. کلید اضافی به‌صورت پیش‌فرض رد می‌شود.

Rate limit در Backend و بر اساس User/Workspace/Tool اعمال می‌شود؛ Preview و Execute quota جداگانه دارند. بازبینی داخلی Snapshot هنگام اجرای Action سهمیه Preview را مصرف نمی‌کند.

## Context قابل اعتماد
`trustedContext` باید توسط Core/Middleware از Session Auth و Context سمت سرور ساخته شود و حداقل این موارد را نگه دارد:

- `user`: مدل احرازشده `App\\Models\\User`
- `tenant`: مدل Tenant فعال
- `workspace`: مدل Workspace فعال
- `request_id`: شناسه درخواست

شناسه Tenant/Workspace ارسالی مدل یا JSON مرورگر هرگز منبع حقیقت نیست. Permissionها با عضویت فعال Tenant، عضویت فعال Workspace، نقش و `WorkspacePermission` اصلی Lenya بررسی می‌شوند. مجوزها هنگام Preview، Approval، خواندن Action و Execute دوباره بررسی می‌شوند.

## Catalog فعال — ۱۷ ابزار

| Tool | نوع | Permission | سرویس/مرز مسئول |
|---|---|---|---|
| `finance.report.read@1.0.0` | Read | `finance.view`, `reports.view`; فقط owner/admin | `BuildFinancialReport` |
| `finance.analytics.read@1.0.0` | Read | `finance.view`, `reports.view` | `FinancialDocumentService::analytics` |
| `finance.budgets.read@1.0.0` | Read | `finance.view`; فقط owner/admin | `ListWorkspaceBudgets` |
| `workspace.audit.read@1.0.0` | Read | `members.view` | `ListWorkspaceAuditEvents` |
| `vertical.report.read@1.0.0` | Read | `workspace.view` | `BuildVerticalOperationalReport`; سرویس مجوز عمودی/شعبه را اعمال می‌کند |
| `projects.list.read@1.0.0` | Read | `projects.view` | `ProjectAccountingService::pageData` |
| `projects.period.report.read@1.0.0` | Read | `projects.view` + `finance.view` | `ProjectAccountingService::periodReport`; branch-scoped, maximum 366 days and 50 returned projects |
| `projects.project.create@1.0.0` | Write + Approval | `projects.manage` | `ProjectAccountingService::createProject` |
| `manufacturing.orders.read@1.0.0` | Read | `manufacturing.view` | `ManufacturingService::pageData` |
| `workspace.branch.create@1.0.0` | Write + Approval | `branches.manage` | `CreateBranch` |
| `workspace.branch.update@1.0.0` | Write + Approval | `branches.manage` | `UpdateBranch`؛ resolve نام/کد از دایرکتوری مجاز، فقط نام/استان/شهر قابل‌ویرایش |
| `store.inventory.read@1.0.0` | Read | `store.view` | `SharedOperationsService::pageData(..., 'inventory')` |
| `operations.inventory.read@1.0.0` | Read | `operations.view` | `SharedOperationsService::pageData(..., 'inventory')` |
| `workspace.tax.submissions.read@1.0.0` | Read | `tax_invoices.view` | محدود به Tenant/Workspace و شعبه فعال؛ فقط وضعیت و metadata عملیاتی |
| `workspace.payroll.runs.read@1.0.0` | Read | `payroll.view` | `PayrollAuthorization::branchScope`; بدون هویت کارکنان یا اطلاعات حقوق |
| `workspace.branch.staff.read@1.0.0` | Read | `branches.view` + سرویس branch scope | `ManageBranchMembers::listing`; بدون شناسه و ایمیل کارکنان |
| `workspace.branches.read@1.0.0` | Read | `branches.view` | `WorkspaceAuthorization` + `Branch`; فقط دایرکتوری محدود همان سازمان، بدون داده تماس |

### مرزهای مهم داده
- ابزار گزارش مالی فقط برای owner/admin قابل مشاهده است؛ تا زمانی که Service گزارش، محدودسازی شعبه را خودش تضمین نکند، این محدودیت حذف نمی‌شود.
- بودجه مالی نیز فقط برای owner/admin ارائه می‌شود؛ Service فعلی branch-scope کامل ندارد.
- گزارش‌های عمودی از سرویس موجود استفاده می‌کنند؛ داده خام و رکوردهای خارج از محدوده مجاز serialize نمی‌شوند.
- موجودی از سرویس Operations می‌گذرد و فقط انبارها/موجودی‌های مجاز شعبه را برمی‌گرداند؛ خروجی به ۱۰۰ انبار و ۲۰ ردیف موجودی محدود است.
- ابزار Tax فقط شمارش وضعیت و حداکثر ۳۰ خلاصه عملیاتی را برمی‌گرداند؛ شناسه‌های مالیاتی، UID فاکتور، payload، گواهی، credential و snapshot افشا نمی‌شوند.
- ابزار Payroll فقط وضعیت دوره، نام شعبه و تعداد کارکنان را نشان می‌دهد؛ نام، قرارداد، حقوق ناخالص/خالص، مالیات، بیمه و snapshot محاسبات افشا نمی‌شوند.
- ابزار گزارش دوره‌ای پروژه فقط برای عضوی در دسترس است که هم‌زمان `projects.view` و `finance.view` داشته باشد؛ سرویس اصلی محدوده شعبه را اعمال می‌کند، بازه به ۳۶۶ روز و خروجی به ۵۰ پروژه محدود است و مبالغ هر ارز جدا باقی می‌مانند. سرویس فعلی همه ردیف‌های تجمیعی دوره را پیش از محدودسازی DTO برمی‌گرداند؛ ظرفیت این query در Workspaceهای بسیار بزرگ هنوز نیازمند Load Test واقعی است.

## عملیات Write و چرخه تأیید
Writeهای ثبت‌شده در این نسخه:
- `workspace.branch.create` از `CreateBranch` عبور می‌کند؛ Preview سازمان و Workspace فعال، داده‌های شعبه و شعبه اصلی‌ای را که ممکن است demote شود نمایش می‌دهد.
- `projects.project.create` از `ProjectAccountingService` عبور می‌کند؛ مقدار مالی یا بودجه از مدل دریافت نمی‌کند و بعد از Approval به‌صورت مقدار پیش‌فرض امن ثبت می‌شود.

تمام Writeهای فعلی نیازمند Approval صریح Snapshot هستند. Execute مجوز را دوباره بررسی می‌کند، Preview را مجدداً می‌سازد و اگر اثر مؤثر تغییر کرده باشد Approval قبلی را باطل می‌کند. مدل یا کلاینت نمی‌تواند SQL، Shell، URL یا Route دلخواه اجرا کند.

سیاست ریسک در Backend fail-closed است: فقط `low` و `medium` از مرز Approval/Execute عبور می‌کنند. `high`، `critical`، ریسک ناشناخته/نامعتبر و تعریف فاقد `risk` به‌صورت High رد می‌شوند. این کنترل در `ActionLifecycleService::approve/execute` و نیز `ToolRegistry::execute` تکرار شده است؛ بنابراین اتکا به UI نیست. برای High/Critical فعلاً step-up authorization وجود ندارد و این عملیات تا طراحی مسیر قوی‌تر غیرفعال می‌ماند.

## Timeout و عملیات طولانی
- `timeout_ms` برای هر Tool اجباری و در محدوده ۱۰۰ تا ۳۰٬۰۰۰ میلی‌ثانیه اعتبارسنجی می‌شود.
- در نسخه فعلی این مقدار metadata قرارداد است و هنوز deadline اجرایی مستقل برای قطع یک Tool synchronous یا Queue/Job پیگیری‌پذیر برای عملیات طولانی اعمال نشده است.
- بنابراین هیچ ادعایی درباره تضمین hard timeout یا اجرای async برای Toolها مطرح نیست. افزودن این قابلیت باید با سازگاری PHP/FPM/Windows، transaction و زیرساخت Queue موجود طراحی و تست شود؛ استفاده از `set_time_limit` یا signal handler به‌عنوان تضمین عمومی پذیرفته نیست.

## ممنوعیت‌ها
هیچ SQL، Shell، URL یا Route آزاد در Tool قابل اجرا نیست. ابزار جدید فقط با Service/Permission واقعی Lenya و Schema allowlist‌شده ثبت می‌شود. Preview برای عملیات Write نباید اجرا یا تغییری در داده ایجاد کند.
