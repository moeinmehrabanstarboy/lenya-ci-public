# دفتر پذیرش ۱۳۱ صفحهٔ Lenya

- تاریخ ثبت: 2026-12-29
- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه: `development`
- مبنای کد هنگام ثبت گیت: `846b14ccea87f6fe2fdba5820d6ad65d1b5ca871`
- دامنه: دقیقاً ردیف‌های ۱ تا ۱۳۱ از `docs/UI_PAGE_INVENTORY.md`. ردیف ۱۳۲ (`resources/js/pages/workspaces/webhooks/index.tsx`) خارج از درخواست ۱۳۱‌صفحه‌ای نگه داشته شد.
- توجه: شمارش static قبلی Inventory برابر ۱۳۲ بود و Tree فعلی ۱۶۹ فایل `.tsx` زیر `resources/js/pages/` دارد؛ این اعداد با دامنهٔ ۱۳۱‌صفحه‌ای این پذیرش یکی نیستند.

## شواهد فنی موجود

- هر ۱۳۱ مسیر درخواستی در Tree شاخهٔ `development` پیدا شد؛ هیچ مسیر مفقودی در مقایسهٔ موجودی با Tree مشاهده نشد.
- گیت جدید `tests/Frontend/DesignSystem/ui-page-inventory.test.mjs`، تعداد و توالی ۱ تا ۱۳۱، یکتایی مسیرها، وجود فایل‌ها و خارج‌بودن ردیف ۱۳۲ از دامنه را می‌آزماید. همچنین در صورت تولید artifact، تعداد Routeها و نبود مقصد Controller نامعتبر را بررسی می‌کند.
- CI run [52609438993](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52609438993) روی SHA کد `88d7c3658371e809dbbd3d5ecf73f8e3e53612b6` موفق شد: SQLite PHPUnit، تست‌های receipt/workflow، rollback/reapply مهاجرت‌ها، static quality، OpenAPI lint، Frontend contracts و Build همگی موفق بودند. Browser subjob موجود (Assistant4) نیز موفق بود، اما آزمون ۱۳۱ صفحه نبود.
- artifact همان CI، `755` تعریف Route با `0` مقصد Controller/Method حل‌نشده گزارش کرد. تعداد Routeهای بدون Controller برابر ۷ است (مسیرهای framework/closure) و این بررسی مجوز یا Tenant Isolation را اثبات نمی‌کند.
- MySQL 8.4 run [52609443291](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52609443291) موفق شد؛ مبنای آن commit مستنداتیِ بعدی با همان کد محصول بود.
- Security audit run [52609659906](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52609659906) ناموفق بود: دو هشدار High برای `egulias/email-validator 4.0.5`، یک Medium برای `league/commonmark 2.11.1` و یک Low برای `nette/utils 4.1.6`؛ سه dependency متروک نیز گزارش شدند.
- CI مربوط به گیت جدید روی SHA `846b14ccea87f6fe2fdba5820d6ad65d1b5ca871` هنگام ثبت این دفتر در حال اجرا بود: tests run `52611837756`، formatter `52611837669` و Security Audit `52611837685`.

## دروازه‌های پذیرش و وضعیت

| معیار | نتیجه | توضیح |
|---|---|---|
| موجودبودن ۱۳۱ فایل فهرست‌شده | <badge color="success">Pass</badge> | ۱۳۱ از ۱۳۱ مسیر موجود |
| یکتایی/ترتیب فهرست در تست خودکار | <badge color="warning">در انتظار CI</badge> | تست جدید اضافه شده؛ اجرای مخصوص SHA جدید هنوز نهایی نشده |
| کامپایل و Frontend contracts | <badge color="success">Pass روی کد پایه</badge> | اجرای موفق روی SHA کد قبلی؛ گیت جدید هنوز در حال اجرا |
| وجود مقصدهای Controller/Method در Runtime | <badge color="success">Pass ساختاری</badge> | ۷۵۵ Route، صفر unresolved؛ Policy را پوشش نمی‌دهد |
| نگاشت مستقل هر صفحه به Route، Controller، middleware و Policy | <badge color="warning">باز</badge> | بررسی ۱۳۱ مسیر به‌صورت one-to-one ثبت نشده |
| تست مجوز و مرزبندی Tenant برای هر صفحه | <badge color="warning">باز</badge> | نیازمند تست مستقیم role/workspace/branch |
| مرور Desktop/Tablet/Mobile و overflow | <badge color="warning">باز</badge> | شواهد مرورگر برای هر ۱۳۱ صفحه موجود نیست |
| RTL/LTR و Light/Dark برای هر صفحه | <badge color="warning">باز</badge> | بررسی دیداری صفحه‌به‌صفحه لازم است |
| حالت‌های loading/empty/error/success/disabled | <badge color="warning">باز</badge> | شواهد اختصاصی صفحه‌ای کامل نیست |
| Keyboard/focus/labels/contrast/reduced motion | <badge color="warning">باز</badge> | پوشش خودکار مشترک به معنی قبولی هر صفحه نیست |
| Screen reader و WCAG 2.2 AA | <badge color="warning">باز</badge> | پذیرش جامع و دستی انجام نشده |
| Security audit | <badge color="danger">Fail</badge> | advisories قفل Composer باید رفع و دوباره بررسی شوند |

## نتیجه

**وضعیت کل مجموعه: پذیرش نهایی نشده (Partial / Blocked).**  
۱۳۱ فایل درخواستی موجودند و گیت‌های عمومی Build/Frontend/SQLite/MySQL روی کد پایه موفق بوده‌اند؛ بااین‌حال، هیچ ادعای کاذبی دربارهٔ پذیرش دیداری/دسترسی‌پذیری تک‌تک صفحات ثبت نمی‌شود. «پذیرش نهایی» تنها بعد از تکمیل نگاشت Route/Policy و آزمون‌های مرورگر، responsive، RTL/LTR، theme، keyboard و screen-reader برای هر ۱۳۱ صفحه قابل اعلام است.

## ماتریس صفحه‌به‌صفحه

| # | صفحه | حوزه | فایل | وضعیت فایل | Route/Policy | مرورگر/WCAG | نتیجه |
|---:|---|---|---|---|---|---|---|
| 1 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/agent/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 2 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/campaigns/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 3 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/content/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 4 | `dashboard.tsx` | admin/growth | `resources/js/pages/admin/growth/dashboard.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 5 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/demos/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 6 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/experiments/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 7 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/industries/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 8 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/leads/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 9 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/media/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 10 | `index.tsx` | admin/growth | `resources/js/pages/admin/growth/plans/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 11 | `index.tsx` | ai/index.tsx | `resources/js/pages/ai/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 12 | `confirm-password.tsx` | auth/confirm-password.tsx | `resources/js/pages/auth/confirm-password.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 13 | `forgot-password.tsx` | auth/forgot-password.tsx | `resources/js/pages/auth/forgot-password.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 14 | `login.tsx` | auth/login.tsx | `resources/js/pages/auth/login.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 15 | `register.tsx` | auth/register.tsx | `resources/js/pages/auth/register.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 16 | `reset-password.tsx` | auth/reset-password.tsx | `resources/js/pages/auth/reset-password.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 17 | `two-factor-challenge.tsx` | auth/two-factor-challenge.tsx | `resources/js/pages/auth/two-factor-challenge.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 18 | `verify-email.tsx` | auth/verify-email.tsx | `resources/js/pages/auth/verify-email.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 19 | `dashboard.tsx` | dashboard.tsx | `resources/js/pages/dashboard.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 20 | `show.tsx` | invitations/show.tsx | `resources/js/pages/invitations/show.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 21 | `index.tsx` | plans/index.tsx | `resources/js/pages/plans/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 22 | `appearance.tsx` | settings/appearance.tsx | `resources/js/pages/settings/appearance.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 23 | `profile.tsx` | settings/profile.tsx | `resources/js/pages/settings/profile.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 24 | `security.tsx` | settings/security.tsx | `resources/js/pages/settings/security.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 25 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 26 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/live/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 27 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 28 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/reservations/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 29 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/services/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 30 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/sessions/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 31 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/stations/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 32 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/tariffs/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 33 | `index.tsx` | verticals/gaming | `resources/js/pages/verticals/gaming/waitlist/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 34 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/check-in/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 35 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/folio/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 36 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/housekeeping/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 37 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 38 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/live/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 39 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/rates/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 40 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 41 | `create.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/reservations/create.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 42 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/reservations/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 43 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/room-types/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 44 | `index.tsx` | verticals/hospitality | `resources/js/pages/verticals/hospitality/rooms/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 45 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/accounts/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 46 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/budgets/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 47 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/calendar/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 48 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/goals/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 49 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 50 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/recurring/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 51 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 52 | `index.tsx` | verticals/personal-finance | `resources/js/pages/verticals/personal-finance/transactions/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 53 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/billing/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 54 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/floor/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 55 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 56 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/live/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 57 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/menu/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 58 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/orders/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 59 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 60 | `index.tsx` | verticals/restaurant | `resources/js/pages/verticals/restaurant/reservations/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 61 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/customers/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 62 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 63 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/inventory/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 64 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/customers/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 65 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 66 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/inventory/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 67 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/orders/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 68 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/products/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 69 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/purchase-payments/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 70 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/purchases/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 71 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/sales/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 72 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/live/suppliers/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 73 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/products/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 74 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/purchases/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 75 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 76 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/returns/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 77 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/sales/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 78 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/suppliers/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 79 | `index.tsx` | verticals/store | `resources/js/pages/verticals/store/variants/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 80 | `welcome.tsx` | welcome.tsx | `resources/js/pages/welcome.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 81 | `index.tsx` | workspaces | `resources/js/pages/workspaces/api-tokens/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 82 | `index.tsx` | workspaces | `resources/js/pages/workspaces/bank-reconciliation/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 83 | `index.tsx` | workspaces | `resources/js/pages/workspaces/branches/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 84 | `index.tsx` | workspaces | `resources/js/pages/workspaces/branches/members/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 85 | `index.tsx` | workspaces | `resources/js/pages/workspaces/branches/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 86 | `index.tsx` | workspaces | `resources/js/pages/workspaces/branches/transfers/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 87 | `index.tsx` | workspaces | `resources/js/pages/workspaces/budgets/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 88 | `aging.tsx` | workspaces | `resources/js/pages/workspaces/cheques/aging.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 89 | `index.tsx` | workspaces | `resources/js/pages/workspaces/cheques/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 90 | `print.tsx` | workspaces | `resources/js/pages/workspaces/cheques/print.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 91 | `reminders.tsx` | workspaces | `resources/js/pages/workspaces/cheques/reminders.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 92 | `create.tsx` | workspaces | `resources/js/pages/workspaces/create.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 93 | `import.tsx` | workspaces | `resources/js/pages/workspaces/data-exchange/import.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 94 | `index.tsx` | workspaces | `resources/js/pages/workspaces/data-exchange/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 95 | `index.tsx` | workspaces | `resources/js/pages/workspaces/financial-accounts/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 96 | `index.tsx` | workspaces | `resources/js/pages/workspaces/financial-analytics/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 97 | `index.tsx` | workspaces | `resources/js/pages/workspaces/financial-balances/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 98 | `financial-module-unavailable.tsx` | workspaces | `resources/js/pages/workspaces/financial-module-unavailable.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 99 | `index.tsx` | workspaces | `resources/js/pages/workspaces/financial-payables/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 100 | `index.tsx` | workspaces | `resources/js/pages/workspaces/financial-receivables/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 101 | `index.tsx` | workspaces | `resources/js/pages/workspaces/financial-reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 102 | `index.tsx` | workspaces | `resources/js/pages/workspaces/ledger/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 103 | `index.tsx` | workspaces | `resources/js/pages/workspaces/loyalty/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 104 | `member.tsx` | workspaces | `resources/js/pages/workspaces/loyalty/member.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 105 | `index.tsx` | workspaces | `resources/js/pages/workspaces/manufacturing/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 106 | `order.tsx` | workspaces | `resources/js/pages/workspaces/manufacturing/order.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 107 | `index.tsx` | workspaces | `resources/js/pages/workspaces/members/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 108 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/cash-register/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 109 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/catalog/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 110 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 111 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/inventory/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 112 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/parties/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 113 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/pos/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 114 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/purchasing/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 115 | `index.tsx` | workspaces | `resources/js/pages/workspaces/operations/sales/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 116 | `edit.tsx` | workspaces | `resources/js/pages/workspaces/organization/edit.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 117 | `components.tsx` | workspaces | `resources/js/pages/workspaces/payroll/components.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 118 | `contract-revisions.tsx` | workspaces | `resources/js/pages/workspaces/payroll/contract-revisions.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 119 | `index.tsx` | workspaces | `resources/js/pages/workspaces/payroll/corrections/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 120 | `index.tsx` | workspaces | `resources/js/pages/workspaces/payroll/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 121 | `index.tsx` | workspaces | `resources/js/pages/workspaces/payroll/reports/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 122 | `show.tsx` | workspaces | `resources/js/pages/workspaces/payroll/slips/show.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 123 | `index.tsx` | workspaces | `resources/js/pages/workspaces/payroll/time-entries/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 124 | `index.tsx` | workspaces | `resources/js/pages/workspaces/projects/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 125 | `report.tsx` | workspaces | `resources/js/pages/workspaces/projects/report.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 126 | `show.tsx` | workspaces | `resources/js/pages/workspaces/projects/show.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 127 | `edit.tsx` | workspaces | `resources/js/pages/workspaces/settings/edit.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 128 | `index.tsx` | workspaces | `resources/js/pages/workspaces/sms/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 129 | `index.tsx` | workspaces | `resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 130 | `index.tsx` | workspaces | `resources/js/pages/workspaces/tax-invoices/index.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |
| 131 | `show.tsx` | workspaces | `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx` | درخت مخزن: موجود | بررسی مستقل باز | آزمون دیداری مستقل باز | جزئی / پذیرش نهایی نشده |

## اقدام بعدی

1. دریافت نتیجهٔ CI گیت جدید روی SHA `846b14c` و رفع هر خطای واقعی.
2. تولید ماتریس مستقل Route → Inertia Page → Controller → Middleware → Policy برای ۱۳۱ صفحه.
3. اجرای Browser/Axe و آزمون responsive/RTL/theme/keyboard برای هر route با داده و نقش واقعی؛ صفحات فاقد محیط/دادهٔ امن به‌عنوان Blocked ثبت شوند.
4. رفع advisories وابستگی‌ها و اجرای مجدد Security Audit.
5. تکمیل و امضای پذیرش هر صفحه فقط بعد از وجود شواهد همان صفحه.


## Follow-up — validation correction — 2026-12-29

- Growth validation run `52611837764` identified four `no-floating-promises` warnings on the new page-inventory test registrations. All four registrations were corrected to use top-level `await` in commit `8f1ad6ad4351d7501dbbde4b4750de09e2102e4f`.
- Formatter run `52612335891` passed. Full tests run `52612336037` is queued and MySQL 8.4 run `52612336001` is in progress on the corrected SHA; no final result is claimed yet.
- Security audit run `52612345879` failed on the corrected SHA because the existing locked dependency advisories remain.
- This is a technical inventory gate only. It does not replace per-page browser, RBAC/tenant or WCAG verification.


## Follow-up — runtime mapping exporter and security remediation — 2026-12-29

- Added runtime exporter `scripts/qa/export-inertia-page-route-inventory.php`. It records the 131 requested page components, direct Laravel Route → Inertia render links, methods, route URI/name, controller/action, route/effective middleware, source file/line, and authorization evidence signals.
- Pages without a direct route link are separately classified as `render_source_only` or `unmapped`; those are not treated as accepted. CI exports a JSON artifact and the frontend test now fails if either runtime route inventory is absent instead of silently skipping.
- First strict exporter execution found an error in the unmapped summary (`Undefined array key acceptance_status`); fixed with a deterministic inline projection in `95379babd315d675dd741b474c14673c78fbfdb9`. New exact-SHA tests are pending at run `52615584892`.
- Composer audit remediation: `egulias/email-validator 4.0.7`, `league/commonmark 2.12.1`, `nette/utils v4.1.7`. Security Audit `52614979848` succeeded on the equivalent application/dependency SHA `6d0d946`; Growth validation `52614455080` also passed its security, backend, frontend and MySQL validations.
- Frontend formatter `52614964475` passed. Strict quality `52614974133` failed only at the exporter error noted above; its earlier PHP syntax check, runtime controller inventory and dependency setup passed.
- **No page is marked fully accepted from this work alone.** All rows 1–131 remain Partial pending route coverage artifact, page-specific policy/tenant tests and actual browser/Axe/responsive/RTL/theme/keyboard/screen-reader evidence.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; PR #182 remains unmerged.

## Follow-up — route provenance and 131-page browser harness — 2026-12-29

- Source HEAD when recorded: `b958488a0f9f7a47e284b7cdc9198dc6353328d8` on `development`.
- The runtime route exporter now reports the concrete middleware appended to Laravel's `web` middleware group, sourced from `bootstrap/app.php`. The test asserts that page routes carry both `SetCurrentTenant` and `SetCurrentWorkspace`. This is evidence of request-context middleware only; individual policies/service authorization and cross-tenant non-disclosure still require tests.
- Module re-export aliases are now classified separately from directly registered Laravel routes. Alias-only modules link to a canonical page without fabricating route rows; the legacy Welcome module remains separately documented.
- Added a generic source contract requiring every route-aware Contextual Spotlight target to exist on a real JSX page/shared component anchor.
- Added a Chromium module smoke harness for the exact 131 inventory modules using Vite's real module loader. It validates module imports/default exports, desktop/mobile fixture metadata and Axe on a standalone RTL fixture. It does not mount each page or prove its production-props, permissions, responsive states or per-page WCAG compliance.
- Exact-head CI on `b958488`: Security Audit `52622840192` passed; formatter `52622769174` passed on its code parent `b9377cb` and wrote the Oxfmt-only descendant; Tests `52622833047` was pending; MySQL 8.4 `52622836618` was in progress with migrations not yet complete. Earlier runs were cancelled by concurrent branch updates and are not accepted as passes.
- Acceptance remains **PARTIAL / BLOCKED**. All 131 pages still need page-specific policy/tenant, real browser rendering, RTL/LTR, theme, responsive, keyboard, screen-reader and WCAG evidence.


## Follow-up — runtime mapping and request-context evidence — 2026-12-29

- Latest inspected commit: `b8502bf89fad776a050e3b40156822405f133184`; branch `development`; main remained `0339f608ea3055254128e7008210a1311838a14d`.
- Runtime page-route artifact `18187886895` (Tests run `52623868845`) confirms: scope 131; direct route-linked pages 114; route mapping rows 121; module aliases 25 (9 route-linked alias modules, 16 alias-only); legacy Welcome page 1; unresolved render targets 0; out-of-scope targets 38; dynamic prefixes 2.
- The parser bug that truncated `SetCurrentTenant` was corrected in `b8502bf`. The artifact now shows all 121 actual route rows inheriting `EnsureAccountIsActive`, `SetUserLocale`, `SetCurrentTenant`, and `SetCurrentWorkspace`.
- A module re-export is not fabricated into an additional Laravel route. Alias-only files are reported separately and linked to their canonical component.
- Format run `52623868855` and Security Audit `52623876162` succeeded. Test run `52623868845` and MySQL run `52623869138` were still active at checkpoint time; MySQL migrations passed, while suite and rollback checks had not yet completed.
- The Chromium harness imports the 131 page modules and checks their exports; Axe applies to the standalone RTL fixture only. It does not yet prove production page rendering or WCAG compliance of every page.
- Existing feature tests already cover workspace route authentication, tenant isolation, branch membership isolation, module permissions and industry-specific branch access. These remain supplemental evidence and are not represented as full per-page acceptance.
- Acceptance remains **PARTIAL / BLOCKED** pending page-specific authorization, production rendering, responsive/RTL/theme, keyboard/screen-reader and WCAG 2.2 AA evidence. Main is untouched and PR #182 is not merged.
