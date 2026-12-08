# Tool Registry v1 — دستیار دوم

## قرارداد اتصال
این ماژول فقط از Interface ثابت App\Ai\Contracts\AiToolProvider استفاده می‌کند. Provider از طریق Tag زیر کشف می‌شود:

- lenya.ai.tool-providers
- Provider اختصاصی: App\Ai\Actions\ActionsServiceProvider
- Route fragment: routes/ai/actions.php؛ Prefix و middleware فقط توسط Core loader اعمال می‌شود.

هیچ Interface مشترک، bootstrap/providers.php، routes/ai.php یا Provider مرکزی در این شاخه تغییر نمی‌کند.

## قالب تعریف Tool
هر تعریف شامل key یکتا، version سه‌قسمتی، شرح، operation، permissionهای لازم، scope، sensitivity، نیاز Approval، timeout و Schema ورودی/خروجی است. Tool ناشناخته، تعریف تکراری، نسخه نامعتبر و Schema ناقص fail-closed هستند.

Schema validator فقط subset کنترل‌شده JSON Schema را می‌پذیرد: object، array، string، integer، number، boolean، required، properties، enum، min/max، pattern، date/email و محدودیت اندازه/عمق. کلید اضافی به‌صورت پیش‌فرض رد می‌شود.

## Context قابل اعتماد
trustedContext باید توسط Core/Middleware از Session Auth و Context سمت سرور ساخته شود و حداقل این موارد را نگه دارد:

- user: مدل احرازشده App\Models\User
- tenant: مدل Tenant فعال
- workspace: مدل Workspace فعال
- request_id: شناسه درخواست

شناسه Tenant/Workspace ارسالی مدل یا JSON مرورگر هرگز منبع حقیقت نیست. Permissionها با عضویت فعال Tenant، عضویت فعال Workspace، نقش و WorkspacePermission اصلی Lenya بررسی می‌شوند.

## Tool فعال فعلی
finance.report.read@1.0.0

- سرویس واقعی: App\Services\Financial\BuildFinancialReport
- مجوزها: finance.view و reports.view
- عملیات: فقط Read؛ بدون Approval و بدون Mutation
- ورودی مجاز: from، to، branch_id
- خروجی: summary و categories با Schema محدود
- به دلیل محدودیت branch-scope در نسخه پایه این شاخه، فعلاً فقط نقش‌های owner و admin مجازند. نقش‌های دیگر از فهرست Tool حذف می‌شوند.

گزارش از منطق محاسباتی موجود Lenya عبور می‌کند؛ این ماژول Ledger یا محاسبه مالی را بازنویسی نمی‌کند.

## ممنوعیت‌ها
هیچ SQL، Shell، URL یا Route آزاد در Tool قابل اجرا نیست. ابزار جدید فقط با Service/Permission واقعی Lenya و Schema allowlist‌شده ثبت می‌شود. Preview برای عملیات Write نباید اجرا یا تغییری در داده ایجاد کند.
