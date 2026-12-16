# Lenya Design System — Apple HIG Inspired

## مأموریت
ساخت زبان طراحی واحد برای Lenya با الهام از Apple Human Interface Guidelines و حفظ هویت مستقل، فارسی/RTL، قابلیت‌های SaaS و معماری فعلی.

## مرزهای اجرایی
- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه مجاز این مأموریت: `development`
- همه تغییرات این مأموریت مستقیماً روی development ثبت می‌شوند، طبق دستور مالک.
- `main` دست‌نخورده می‌ماند.
- هیچ شاخه یا Pull Requestی Merge نمی‌شود؛ تاریخچه شاخه‌های منبع حفظ خواهد شد.

## اصول طراحی
Simplicity، Clarity، Consistency، Predictability، Fluidity، Feedback، Accessibility، کاهش بار شناختی و Delight. زیبایی باید از سلسله‌مراتب، خوانایی، فضای تنفس، بازخورد دقیق و رفتار قابل پیش‌بینی به‌دست آید؛ نه از تزئینات سنگین.

## منابع مرجع
1. [Apple Human Interface Guidelines](https://developer.apple.com/design/human-interface-guidelines/)
2. [Foundations](https://developer.apple.com/design/human-interface-guidelines/foundations)
3. [Layout](https://developer.apple.com/design/human-interface-guidelines/layout)
4. [Materials](https://developer.apple.com/design/human-interface-guidelines/materials)
5. [Right to left](https://developer.apple.com/design/human-interface-guidelines/right-to-left)
6. [Accessibility](https://developer.apple.com/design/human-interface-guidelines/accessibility)
7. [Dark Mode](https://developer.apple.com/design/human-interface-guidelines/dark-mode)
8. [Supplementary Apple.com design analysis](https://github.com/VoltAgent/awesome-design-md/blob/main/design-md/apple/DESIGN.md)

HIG رسمی مرجع تعیین‌کننده است؛ تحلیل GitHub منبع ثانویه است و نباید بی‌واسطه به SaaS مدیریتی تعمیم داده شود.

## معماری فعلی که باید حفظ شود
Laravel 13، Inertia 3، React 19، TypeScript، Tailwind CSS 4، Radix UI/shadcn primitives، Lucide و Vite Plus. فونت فارسی Yekan حفظ می‌شود.

## مستندات
- `docs/DEVELOPMENT_CHECKPOINT.md`: Checkpoint اصلی و نقطه بازیابی
- `docs/UI_PAGE_INVENTORY.md`: موجودی تک‌تک صفحات و وضعیت بازطراحی
- `docs/HIG-APPLICATION-MATRIX.md`: ماتریس HIG
- `docs/design-system/apple-hig/DESIGN-TOKENS.md`: توکن‌ها
- `docs/design-system/apple-hig/COMPONENT-INVENTORY.md`: موجودی کامپوننت‌ها
- `docs/design-system/apple-hig/MOTION-SYSTEM.md`: Motion و Loading
- `docs/design-system/apple-hig/STATUS.md`, `TASKS.md`, `TEST-REPORT.md`, `CHANGELOG.md`: وضعیت، کارها و شواهد

## اصل مهاجرت
توکن‌ها و ابزارهای جدید در مرحله اول opt-in هستند. هیچ صفحه‌ای صرفاً با تعریف توکن یا استایل عمومی Completed نمی‌شود. هر صفحه پس از تطبیق بصری، بررسی لینک/تعامل، حالات Loading/Empty/Error/Success، RTL، نمایشگرها، دسترس‌پذیری و حفظ کنترل دسترسی تکمیل خواهد شد.
