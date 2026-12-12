# Action Lifecycle v1 — دستیار دوم

## جریان اجرایی

1. درخواست Preview با Tool key، آرگومان‌های Schema-validated و Idempotency key دریافت می‌شود.
2. Backend از Context معتبر Session، Tenant و Workspace استفاده می‌کند؛ مقادیر مدل/مرورگر برای Scope پذیرفته نمی‌شوند.
3. Tool فقط وضعیت فعلی را می‌خواند و Preview می‌سازد. هیچ عملیات Write در مرحله Preview اجرا نمی‌شود.
4. Action با وضعیت `pending_approval` و Snapshot hash ذخیره می‌شود.
5. کاربر Snapshot hash را در درخواست Approval ارسال می‌کند؛ تأیید به همان User، Workspace، Tool version و Snapshot متصل است.
6. Execute داخل تراکنش و با قفل ردیف Action انجام می‌شود. Permission مجدداً بررسی و Preview تازه با Snapshot تأییدشده مقایسه می‌شود.
7. اگر داده مؤثر تغییر کرده باشد، Approval قبلی باطل و وضعیت به `pending_approval` برمی‌گردد.
8. اگر Snapshot یکسان باشد، فقط Provider اجرایی ثبت‌شده می‌تواند Service واقعی Lenya را فراخوانی کند.
9. نتیجه و رویدادهای Append-only در همان تراکنش ثبت می‌شوند؛ تکرار Execute برای Action تکمیل‌شده همان نتیجه قبلی را بازمی‌گرداند.

## وضعیت‌ها

- `pending_approval`
- `approved`
- `executing` (داخل تراکنش اجرای هم‌زمان)
- `completed`
- `failed` (قابل تلاش مجدد در بازه Approval معتبر)
- `expired`

Preview پانزده دقیقه و Approval پنج دقیقه اعتبار دارد. هر Tool نرخ فراخوانی مختص خود را از Registry می‌گیرد؛ کنترل نرخ Preview و Execute جداگانه است و بازبینی داخلی Snapshot در زمان Execute سهمیه Preview کاربر را مصرف نمی‌کند.

## سیاست ریسک در Backend

- ساخت Preview برای Writeهای پرریسک مجاز است تا اثر عملیات قابل مشاهده باشد؛ اما این به معنی مجوز Approval یا اجرا نیست.
- مرز Approval و Execute در Backend فقط ریسک‌های `low` و `medium` را می‌پذیرد. `high`، `critical`، مقدار ناشناخته/نامعتبر و حتی تعریف فاقد فیلد `risk` به‌صورت پیش‌فرض High در نظر گرفته می‌شوند و با `AuthorizationException` رد می‌شوند.
- همین سیاست هم در `ActionLifecycleService::approve/execute` و هم در `ToolRegistry::execute` اعمال می‌شود؛ بنابراین فراخوانی مستقیم API یا Registry نمی‌تواند محدودیت رابط کاربری را دور بزند.
- رکورد Action که قبلاً به‌صورت تأییدشده ذخیره شده باشد نیز هنگام Execute دوباره با ریسک فعلی Tool سنجیده می‌شود. بازیابی نتیجه Action تکمیل‌شده فقط نتیجه قبلی را می‌خواند و اجرای تازه‌ای انجام نمی‌دهد.
- در حال حاضر مسیر step-up authorization جداگانه برای High/Critical تعریف نشده است؛ بنابراین این سطح ریسک تا زمان طراحی و آزمون مسیر مجازسازی قوی‌تر، fail-closed باقی می‌ماند.

Action در وضعیت `pending_approval`، `approved` یا `failed` تا پیش از آغاز اجرای مؤثر قابل لغو است. لغو تکراری همان نتیجه را برمی‌گرداند؛ Action تکمیل‌شده، منقضی یا در حال اجرا قابل لغو نیست.

## ذخیره‌سازی و حفاظت

- آرگومان‌ها، Preview و نتیجه با Laravel encrypted cast رمزنگاری‌شده در سطح برنامه ذخیره می‌شوند.
- Idempotency key خام ذخیره نمی‌شود؛ HMAC آن نگهداری می‌شود.
- Snapshot hash شامل Tool key/version، User، Tenant، Workspace، آرگومان‌ها و Preview نرمال‌شده است.
- Action و Form Draft دارای Foreign Key مرکب به همان Workspace/Tenant هستند.
- رویدادهای AI در جدول اختصاصی Append-only ذخیره می‌شوند تا بدون دستکاری Audit catalog مشترک محصول، تاریخچه محدود و قابل پیگیری ایجاد شود.
- عملیات CreateBranch از سرویس موجود Lenya عبور می‌کند؛ هیچ منطق ساخت شعبه در AI تکرار نشده است.
- `workspace.branch.update` نام شعبه را از دایرکتوری `workspace.branches.read` در Tenant/Workspace/Organization جاری resolve می‌کند؛ برای نام تکراری `branch_code` نیز لازم است. شناسه داخلی Branch در ورودی/Preview مدل افشا نمی‌شود.
- این Action فقط `name`، `province` و `city` را به سرویس اصلی `UpdateBranch` می‌فرستد؛ `branch_code` فقط کلید تطبیق است و قابل تغییر نیست. وضعیت، شعبه اصلی و اطلاعات تماس نیز از مسیر AI قابل تغییر نیستند.
- فرم ویرایش شعبه نیز فقط Draft می‌سازد؛ تغییر واقعی تنها پس از Preview، تأیید Snapshot و اجرای Action انجام می‌شود.

## API

- `POST /actions/preview`
- `GET /actions/{action}`
- `POST /actions/{action}/approve`
- `POST /actions/{action}/execute`
- `POST /actions/{action}/cancel`

هر پاسخ از envelope قرارداد v1 استفاده می‌کند و خطاهای داخلی یا Payload رمزگشایی‌شده خام لاگ نمی‌شوند.
