# Tool Registry v1 — دستیار دوم

## قرارداد اتصال
این ماژول فقط از Interface ثابت App\Ai\Contracts\AiToolProvider استفاده می‌کند. Provider از طریق Tag زیر کشف می‌شود:

- lenya.ai.tool-providers
- Provider اختصاصی: App\Ai\Actions\ActionsServiceProvider
- Route fragment: routes/ai/actions.php؛ Prefix و middleware فقط توسط Core loader اعمال می‌شود.

هیچ Interface مشترک، bootstrap/providers.php، routes/ai.php یا Provider مرکزی در این شاخه تغییر نمی‌کند.

## قالب تعریف Tool
هر تعریف شامل key یکتا، version سه‌قسمتی، شرح، operation، permissionهای لازم، scope، sensitivity، نیاز Approval، timeout، rate-limit و Schema ورودی/خروجی است. Tool ناشناخته، تعریف تکراری، نسخه نامعتبر و Schema ناقص fail-closed هستند.

Schema validator فقط subset کنترل‌شده JSON Schema را می‌پذیرد: object، array، string، integer، number، boolean، required، properties، enum، min/max، pattern، date/email و محدودیت اندازه/عمق. کلید اضافی به‌صورت پیش‌فرض رد می‌شود.

Rate limit در Backend و بر اساس User/Workspace/Tool اعمال می‌شود؛ Preview و Execute quota جداگانه دارند. بازبینی داخلی Snapshot هنگام اجرای Action سهمیه Preview را مصرف نمی‌کند.

## Context قابل اعتماد
trustedContext باید توسط Core/Middleware از Session Auth و Context سمت سرور ساخته شود و حداقل این موارد را نگه دارد:

- user: مدل احرازشده App\Models\User
- tenant: مدل Tenant فعال
- workspace: مدل Workspace فعال
- request_id: شناسه درخواست

شناسه Tenant/Workspace ارسالی مدل یا JSON مرورگر هرگز منبع حقیقت نیست. Permissionها با عضویت فعال Tenant، عضویت فعال Workspace، نقش و WorkspacePermission اصلی Lenya بررسی می‌شوند. مجوزها هنگام Preview، Approval، خواندن Action و Execute دوباره بررسی می‌شوند.

## Toolهای فعال

### finance.report.read@1.0.0
- سرویس واقعی: App\Services\Financial\BuildFinancialReport
- مجوزها: finance.view و reports.view
- عملیات: فقط Read؛ بدون Approval و بدون Mutation
- ورودی مجاز: from، to، branch_id
- خروجی: summary و categories با Schema محدود
- به دلیل محدودیت branch-scope در نسخه پایه این شاخه، فعلاً فقط نقش‌های owner و admin مجازند. نقش‌های دیگر از فهرست Tool حذف می‌شوند.

گزارش از منطق محاسباتی موجود Lenya عبور می‌کند؛ این ماژول Ledger یا محاسبه مالی را بازنویسی نمی‌کند.

### workspace.branch.create@1.0.0
- سرویس واقعی: App\Services\Workspaces\CreateBranch
- مجوز: branches.manage
- عملیات: Write؛ Approval الزامی؛ Idempotency الزامی
- ورودی: name و code اجباری؛ اطلاعات تماس، نشانی، کشور، شهر، وضعیت و is_main اختیاری.
- Preview: سازمان و Workspace فعال، داده‌های شعبه، وضعیت فعال/غیرفعال و شعبه اصلی فعلی که ممکن است demote شود را نشان می‌دهد.
- Execute: تنها پس از تأیید همان Snapshot؛ Service اصلی Lenya مسئول lock، entitlement، permission، transaction و Audit باقی می‌ماند.
- فقط فضای کاری تجاری فعال پذیرفته می‌شود؛ Actionهای Workspace شخصی یا آرشیوشده fail-closed هستند.
- اگر داده مؤثر از Preview تا Execute تغییر کند، Approval قبلی باطل می‌شود و Preview جدید لازم است.

## Toolهای در صف توسعه
گسترش ابزارهای واقعی Workspace، فروشگاه/موجودی، رستوران، گیمینگ، اقامتگاه، تولید/پروژه، Payroll/Tax و گزارش‌ها هنوز کامل نشده است. هر ابزار تنها پس از یافتن Service و Permission واقعی به Registry اضافه می‌شود؛ منطق کسب‌وکار در این شاخه تکرار نمی‌شود.

## ممنوعیت‌ها
هیچ SQL، Shell، URL یا Route آزاد در Tool قابل اجرا نیست. ابزار جدید فقط با Service/Permission واقعی Lenya و Schema allowlist‌شده ثبت می‌شود. Preview برای عملیات Write نباید اجرا یا تغییری در داده ایجاد کند. timeout در تعریف Tool metadata است؛ timeout اجرایی و صف‌کردن عملیات طولانی تا تکمیل زیرساخت و تست مربوطه یک Deliverable باز محسوب می‌شود.
