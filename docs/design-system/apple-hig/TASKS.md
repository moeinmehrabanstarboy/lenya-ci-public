# وظایف مأموریت

## پایه‌گذاری
- [x] مخزن و HEAD شاخه development تأیید شود.
- [x] شاخه اختصاصی از development ساخته شود.
- [x] درخت پروژه و تعداد صفحات/کامپوننت‌ها/Routeها استخراج شود.
- [x] نسخه‌های واقعی وابستگی‌ها و Theme/فونت بررسی شود.
- [x] شاخه در AGENTS.md و branch-governance.md ثبت شود.
- [x] مستندات مأموریت و Checkpoint در شاخه Commit شود.
- [x] عدد Route static با فایل routes/settings.php تصحیح شود.

## استانداردهای طراحی
- [ ] ماتریس HIG به الگوهای Lenya و RTL تبدیل شود.
- [ ] توکن‌های رنگ، تایپوگرافی، فاصله، Radius، Border، Elevation و Breakpoint نهایی شوند.
- [ ] تم روشن و تیره در کنار هم تطبیق داده شوند.
- [ ] قواعد Focus، کنتراست، کیبورد و Reduced Motion آزموده شوند.

## کامپوننت‌ها
- [ ] Sidebar، Top Navigation، Mobile Navigation و Breadcrumb
- [ ] Button، Icon Button، Dropdown و Context Menu
- [ ] Input، Select، Checkbox، Radio، Switch، Date/Time و Currency Input
- [ ] Card، Table، Data Grid، Filters، Sorting و Pagination
- [ ] Alert، Toast، Dialog، Sheet، Popover و Tooltip
- [x] Skeleton پایه با variantهای text/avatar/card/row پیاده‌سازی شد؛ تست بصری و پذیرش CI pending است.
- [ ] Spinner، Progress، Empty و Error states
- [ ] تمام اجزای اختصاصی در Component Inventory تعیین تکلیف شوند.

## مهاجرت محصول
- [ ] Public/Landing و Auth
- [ ] Lenya Home و Workspace/Organization/Branch
- [ ] Settings، Membership، Roles و Permissions
- [ ] Plans، Subscription و Entitlements
- [ ] Personal Finance و Business Finance
- [ ] Gaming
- [ ] Hospitality
- [ ] Restaurant/Cafe
- [ ] Store/Inventory/POS
- [ ] Manufacturing و Projects
- [ ] Payroll، Tax Invoices، Cheques و Banking
- [ ] API، Webhooks، Data Exchange، SMS و Loyalty
- [ ] Growth
- [ ] AI Assistant
- [ ] صفحات 404، ممنوع، خطا، خالی و دعوت‌نامه

## کنترل کیفیت
- [ ] Route runtime export با `php artisan route:list` ذخیره شود.
- [ ] لینک‌های داخلی و مقصدهای URL مستقیم بررسی شوند؛ دو مقصد لینک مخزن legacy در AppSidebar و AppHeader اصلاح شدند.
- [ ] مالک/اپراتور و سایر نقش‌ها با تست‌های منفی کنترل شوند.
- [ ] Tenant/Workspace/Branch isolation بررسی شود.
- [ ] تست‌های Node، TypeScript، Laravel و Frontend اجرا شوند؛ Backend CI قبلی موفق، static quality به علت هشدار تست جدید شکست خورده و اصلاح شده است.
- [ ] Playwright/Browser و Screenshot Regression اجرا شوند.
- [ ] تست Responsive، RTL، Scroll، Reduced Motion و کنتراست انجام شود.
- [ ] Bundle، CLS، CPU و انیمیشن اندازه‌گیری شوند.
- [ ] GitHub Actions روی SHA دقیق شاخه سبز باشد.
- [ ] Pull Request به development آماده شود؛ بدون ادغام و بدون تغییر main.
