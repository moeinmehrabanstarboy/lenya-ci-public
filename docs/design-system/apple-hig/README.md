# Lenya Design System — Apple HIG Inspired

## مأموریت
ساخت زبان طراحی واحد برای کل Lenya، با الهام از اصول Apple Human Interface Guidelines و حفظ هویت مستقل، فارسی/RTL، قابلیت‌های SaaS و معماری فعلی.

## مرزهای اجرایی
- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه: `feature/lenya-apple-hig-design-system-2026-12-13`
- مبنا: `development`
- مقصد ادغام: فقط Pull Request به `development`؛ ادغام نیازمند تأیید مالک است.
- `main` در تمام مدت دست‌نخورده می‌ماند.
- هیچ شاخه یا PR دیگری حذف، بازنویسی یا تصرف نمی‌شود.

## اصول طراحی
Simplicity، Clarity، Consistency، Predictability، Fluidity، Feedback، Accessibility، کاهش بار شناختی و Delight. زیبایی باید از سلسله‌مراتب، خوانایی، فضای تنفس، بازخورد دقیق و رفتار قابل پیش‌بینی به‌دست آید؛ نه از تزئینات سنگین.

## منابع مرجع
1. [Apple Human Interface Guidelines](https://developer.apple.com/design/human-interface-guidelines/)
2. [Apple HIG — Foundations](https://developer.apple.com/design/human-interface-guidelines/foundations)
3. [Apple HIG — Layout](https://developer.apple.com/design/human-interface-guidelines/layout)
4. [Apple HIG — Materials](https://developer.apple.com/design/human-interface-guidelines/materials)
5. [Apple HIG — Progress indicators](https://developer.apple.com/design/human-interface-guidelines/progress-indicators)
6. [Apple HIG — Right to left](https://developer.apple.com/design/human-interface-guidelines/right-to-left)
7. [Apple HIG — Feedback](https://developer.apple.com/design/human-interface-guidelines/feedback)
8. [منبع مکمل تحلیل Apple.com در GitHub](https://github.com/VoltAgent/awesome-design-md/blob/main/design-md/apple/DESIGN.md)

HIG رسمی مرجع تعیین‌کننده است. سند GitHub فقط تحلیل ثانویه زبان بصری Apple.com است و نباید بی‌واسطه به SaaS مدیریتی تعمیم داده شود. استفاده از سایر Design Systemها به‌عنوان زبان بصری مستقل مجاز نیست.

## معماری فعلی که باید حفظ شود
Laravel 13، Inertia 3، React 19، TypeScript، Tailwind CSS 4، Radix UI/shadcn primitives، Lucide و Vite Plus. نسخه‌ها از فایل‌های `composer.json` و `package.json` در مبنای کار استخراج شده‌اند؛ ارتقای وابستگی در دامنه این مرحله نیست. فونت فارسی موجود Yekan حفظ می‌شود.

## ماتریس تطبیق HIG
- HIG-APPLICATION-MATRIX.md: تبدیل دستورالعمل‌های رسمی Apple به قواعد اجرایی و شواهد تست مخصوص Lenya، SaaS و RTL.

## ساختار
- `DESIGN-TOKENS.md`: توکن‌های پایه و معنایی
- `MOTION-SYSTEM.md`: حرکت، Loading و Reduced Motion
- `COMPONENT-INVENTORY.md`: فهرست کامپوننت‌ها و مهاجرت
- `ROUTE-INVENTORY.md`: صفحات و مسیرها
- `ROADMAP.md` و `TASKS.md`: مراحل و وضعیت وظایف
- `STATUS.md` و `CHECKPOINT.md`: وضعیت واقعی و نقطه ادامه
- `DECISIONS.md`: تصمیم‌های تثبیت‌شده
- `TEST-REPORT.md` و `CHANGELOG.md`: شواهد تست و تغییرات

## اصل مهاجرت
توکن‌ها و ابزارهای جدید در مرحله اول opt-in هستند. هیچ صفحه‌ای صرفاً با تعریف توکن یا استایل عمومی Completed نمی‌شود. هر صفحه پس از تطبیق بصری، بررسی لینک/تعامل، حالت‌های Loading/Empty/Error/Success، RTL، نمایشگرها، دسترس‌پذیری و حفظ کنترل دسترسی تکمیل خواهد شد.

