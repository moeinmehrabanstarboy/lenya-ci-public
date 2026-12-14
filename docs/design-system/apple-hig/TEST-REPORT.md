# Test Report

## Baseline (development)
Commit: `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`

در GitHub Actions آخرین وضعیت قابل مشاهده روی این SHA:
- `tests`: success
- `security-audit`: success
- `ai-browser-validation`: success
- `operations-mysql`: success

این نتایج فقط وضعیت مبنای development هستند؛ تست تغییرات شاخه Apple HIG نیستند.

## Branch changes — Commit `26553004e429f56aa3229013d67396494b5f6263`
- CSS foundations و import آن در app.css ثبت شده‌اند.
- تست Node قرارداد Design System به `test:frontend:contracts` افزوده شده است.
- push trigger در workflowهای tests و security-audit برای همین شاخه به‌صورت دقیق اضافه شده است.
- نتیجه تست شاخه هنوز در GitHub Actions تأیید نشده است.
- Build، TypeScript، full frontend contracts، Laravel tests، Pint، browser/visual regression، responsive/RTL و security: تا زمان اجرای workflow pending هستند.

## محدودیت اجرایی
محیط این اجرا Git، Node 22 و PHP 8.4 دارد، اما Composer نصب نیست و دسترسی DNS به GitHub از Container در دسترس نبود؛ بنابراین clone پروژه و اجرای وابستگی‌ها/Build محلی ممکن نشد. هیچ ادعایی درباره اجرای محلی Laravel، MySQL یا مرورگر روی دستگاه کاربر ثبت نمی‌شود. تست معتبر باید از Actions روی SHA دقیق همین شاخه بیاید.

## Acceptance record
هر آزمایش باید با SHA دقیق، فرمان، Exit Code و خلاصه نتیجه ثبت شود. تست ناموفق خارج از دامنه نیز باید مستند شود، نه حذف یا مخفی.
