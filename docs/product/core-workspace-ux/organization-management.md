# Organization Management

## رابطه با Workspace و Tenant
- Organization برای Workspace تجاری در همان Transaction ایجاد Workspace ساخته می‌شود؛ ایجاد جداگانه و بدون Workspace مسیر عمومی ندارد.
- `CreateBusinessWorkspace` ابتدا مالک Tenant و Entitlement ایجاد Workspace را کنترل می‌کند، سپس Workspace و Organization و عضویت Owner را در یک Transaction ایجاد می‌کند.
- Migration اولیه Organization از قبل `UNIQUE(workspace_id)` دارد؛ بنابراین هر Workspace حداکثر یک Organization خواهد داشت.
- Migration `2026_12_01_184000_enforce_single_organization_per_workspace` پیش از افزودن قید، تکراری‌های فعلی را بررسی می‌کند و اگر قید Unique متناظر از قبل وجود داشته باشد، ایندکس تکراری ایجاد نمی‌کند.
- هر Branch با FK مرکب به همان Tenant/Workspace/Organization محدود است؛ Organization نیز Tenant و Workspace مربوط خود را نگه می‌دارد.
- عضویت شعبه به‌جای حساب یا عضویت موازی، روی User اصلی و عضویت فعال Tenant/Workspace سوار می‌شود.
- خروج یا حذف دسترسی Workspace به حذف فیزیکی pivot منجر نمی‌شود؛ رکورد غیرفعال باقی می‌ماند تا سابقه شعبه‌ای حفظ شود. دعوت مجدد می‌تواند عضویت Workspace را فعال کند، اما عضویت‌های شعبه‌ای قبلی تا واگذاری مجدد غیرفعال می‌مانند.

## اطلاعات قابل ویرایش
`name`, `legal_name`, `business_type`, `registration_number`, `tax_id`, `email`, `phone`, `website`, `country_code`, `province`, `city`, `address`, `postal_code`, `timezone`, `currency`, `status`

## مجوز و یکپارچگی
- صفحه و endpoint ویرایش، عضویت فعال Tenant و نقش مجاز مدیریت Workspace را در Backend کنترل می‌کنند.
- `UpdateOrganization` فیلدهای مجاز را allowlist می‌کند؛ `tenant_id` و `workspace_id` قابل تغییر از payload نیستند.
- ویرایش، ابتدا Workspace و سپس Organization را در Transaction قفل می‌کند و رویداد Audit با فهرست فیلدهای تغییرکرده ثبت می‌شود.
- `timezone` و `currency` در دیتابیس مقادیر محلی غیرتهی هستند؛ ورودی خالی به معنی «بدون تغییر» تفسیر می‌شود.
- ارز باید کد سه‌حرفی باشد. در صورت وجود آیتم‌های منوی رستوران، تغییر مستقیم ارز مسدود می‌شود؛ تبدیل ارز و قیمت‌ها به فرایند رسمی و Auditشده نیاز دارد.

## وضعیت Organization
- وضعیت‌های `active` و `inactive` پشتیبانی می‌شوند.
- Organization غیرفعال، ایجاد/ویرایش شعبه، انتساب یا فعال‌سازی کارکنان، انتقال کارمند و ایجاد/درخواست/تأیید/ارسال انتقال جدید را متوقف می‌کند.
- انتقال موجودی که پیش از غیرفعال‌سازی به مرحله ارسال رسیده، می‌تواند دریافت و تکمیل شود تا مانده‌ی انبار واسط گیر نکند.
- مسیرهای Operations مشترک، Restaurant و Gaming وضعیت Organization را در سمت سرور بررسی می‌کنند.

## حذف و حفظ سوابق
- Organization دارای Branch یا رکوردهای عملیاتی/مالی نباید با حذف آبشاری حذف شود.
- سوابق مالی، انبار، سفارش و انتقال با تغییر ساده‌ی Tenant/Workspace/Organization بازنویسی نمی‌شوند.
- حذف یا ادغام Organization نیازمند فرایند مجزا، انتقال مالکیت و قواعد حفظ تاریخچه است؛ endpoint حذف مستقیم ارائه نشده است.

## Frontend
- صفحه فعلی از اطلاعات واقعی Organization در Inertia استفاده می‌کند.
- فرم در RTL و گروه‌بندی هویت، تماس، نشانی، اطلاعات حقوقی و تنظیمات محلی طراحی شده است.
- خطاهای Validation زیر فیلدها نمایش داده می‌شوند؛ مقدارهای null به مقدار ساختگی تبدیل نمی‌شوند.
- رابط کاربری نقش‌ها را منعکس می‌کند، اما کنترل امنیت فقط در Backend انجام می‌شود.

## تست و محدودیت
- تست‌های lifecycle سازمان/شعبه شامل ایجاد یک Organization برای Workspace و رد ایجاد Organization دوم توسط DB است.
- تست‌های Tenant/Workspace authorization و Audit در تست‌های Feature مرتبط قرار دارند.
- قید یکتایی Workspace/Organization در Migration اولیه موجود است و Migration تکمیلی آن را پیش‌بررسی می‌کند؛ اجرای نهایی Migrationها و تست‌های MySQL روی آخرین SHA هنوز به‌صورت قابل اتکا تأیید نشده است.
- گردش‌کار تغییر مالکیت سازمان یا ادغام چند Organization، صدور خروجی داده، و تبدیل ارز رسمی در این محدوده پیاده‌سازی نشده‌اند.
