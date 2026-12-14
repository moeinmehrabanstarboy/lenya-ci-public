# Test Report

## Baseline (development)
Commit: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`

در GitHub Actions آخرین وضعیت قابل مشاهده روی این SHA:
- `tests`: success
- `security-audit`: success
- `ai-browser-validation`: success
- `operations-mysql`: success

این نتایج فقط وضعیت مبنای development هستند؛ تست تغییرات شاخه Apple HIG نیستند.

## Branch changes
- CSS foundations: در همین Commit اولیه اضافه می‌شود.
- Node contract test: در همین Commit اولیه اضافه می‌شود.
- Build، TypeScript، full frontend contracts، Laravel tests، Pint، browser/visual regression، responsive/RTL و security: هنوز اجرا نشده‌اند.

## محدودیت اجرایی
اتصال GitHub برای ثبت تغییرات در مخزن موجود است، اما محیط محلی WAMP/Windows کاربر از این محیط قابل اجرا نیست؛ بنابراین هیچ ادعایی درباره اجرای محلی Laravel، MySQL یا مرورگر روی دستگاه کاربر ثبت نمی‌شود.

## Acceptance record
هر آزمایش باید با SHA دقیق، فرمان، Exit Code و خلاصه نتیجه ثبت شود. تست ناموفق خارج از دامنه نیز باید مستند شود، نه حذف یا مخفی.
