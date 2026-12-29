# موجودی صفحات و مسیرهای Lenya

**مبنای استخراج:** درخت شاخه `development` در نقطه آغاز مأموریت، Commit `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`.
**آخرین تطبیق:** 2026-12-17؛ تطبیق با Tree کامل شاخه مأموریت (HEAD قبل از ثبت این مستندات: `dc2d0dedd4490428ad6a2c66055b993e0bee827b`). این فهرست Static است و معادل Routeهای runtime لاراول نیست.

## خلاصه موجودی

- صفحات React/TypeScript شناسایی‌شده: **132**
- فایل‌های Route شناسایی‌شده: **29**
- اعلان‌های مستقیم `Route::...` در اسکن اولیه: **545**
- کامپوننت‌های React/TypeScript ثبت‌شده: **93**
- صفحه‌های پذیرفته‌شده به‌عنوان بازطراحی کامل: **0 از 132**
- `dashboard.tsx` یک برش بصری مقدماتی دریافت کرده، اما تا بررسی مرورگر، نقش‌ها، RTL و responsive تکمیل‌شده محسوب نمی‌شود.

عدد اعلان‌های static جایگزین `php artisan route:list` نیست. گروه‌ها، prefixها، middlewareها، registrarها و Routeهای داینامیک باید در runtime resolve شوند.

## فهرست فایل‌های Route

- `routes/advanced-finance.php`
- `routes/ai.php`
- `routes/ai/actions.php`
- `routes/ai/core.php`
- `routes/ai/knowledge.php`
- `routes/ai/ui.php`
- `routes/ai/voice.php`
- `routes/api-tokens.php`
- `routes/api.php`
- `routes/business-finance.php`
- `routes/console.php`
- `routes/data-exchange.php`
- `routes/gaming.php`
- `routes/growth.php`
- `routes/hospitality.php`
- `routes/loyalty.php`
- `routes/manufacturing.php`
- `routes/operations.php`
- `routes/payments.php`
- `routes/payroll.php`
- `routes/personal-finance-recurring.php`
- `routes/projects.php`
- `routes/restaurant.php`
- `routes/settings.php`
- `routes/sms.php`
- `routes/store-catalog.php`
- `routes/vertical-reports.php`
- `routes/web.php`
- `routes/webhooks.php`

## وضعیت تک‌تک صفحات

وضعیت «در انتظار بازطراحی» به معنای حذف یا ناقص‌بودن قابلیت نیست؛ فقط نشان می‌دهد مهاجرت بصری و پذیرش آن در این مأموریت انجام نشده است. در هر صفحه باید وابستگی‌های واقعی از Route، Controller، Policy، داده‌ها و API استخراج شوند؛ هیچ مجوز یا رفتار سرور از روی نام صفحه حدس زده نمی‌شود.

| # | صفحه | حوزه | وضعیت | وابستگی‌ها | کارهای پذیرش باز |
|---:|---|---|---|---|---|
| 1 | `resources/js/pages/admin/growth/agent/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 2 | `resources/js/pages/admin/growth/campaigns/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 3 | `resources/js/pages/admin/growth/content/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 4 | `resources/js/pages/admin/growth/dashboard.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 5 | `resources/js/pages/admin/growth/demos/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 6 | `resources/js/pages/admin/growth/experiments/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 7 | `resources/js/pages/admin/growth/industries/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 8 | `resources/js/pages/admin/growth/leads/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 9 | `resources/js/pages/admin/growth/media/index.tsx` | admin/growth | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 10 | `resources/js/pages/admin/growth/plans/index.tsx` | admin/growth | اصلاح کنتراست partial؛ بازطراحی و QA کامل pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 11 | `resources/js/pages/ai/index.tsx` | ai/index.tsx | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 12 | `resources/js/pages/auth/confirm-password.tsx` | auth/confirm-password.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 13 | `resources/js/pages/auth/forgot-password.tsx` | auth/forgot-password.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 14 | `resources/js/pages/auth/login.tsx` | auth/login.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 15 | `resources/js/pages/auth/register.tsx` | auth/register.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 16 | `resources/js/pages/auth/reset-password.tsx` | auth/reset-password.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 17 | `resources/js/pages/auth/two-factor-challenge.tsx` | auth/two-factor-challenge.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 18 | `resources/js/pages/auth/verify-email.tsx` | auth/verify-email.tsx | متن فارسی/RTL و Layout یکپارچه شد؛ exact-head CI و QA مرورگر pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 19 | `resources/js/pages/dashboard.tsx` | dashboard.tsx | برش بصری اولیه + اصلاح reveal؛ پذیرش نهایی نشده | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 20 | `resources/js/pages/invitations/show.tsx` | invitations/show.tsx | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 21 | `resources/js/pages/plans/index.tsx` | plans/index.tsx | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 22 | `resources/js/pages/settings/appearance.tsx` | settings/appearance.tsx | صفحه و کنترل تم فارسی/RTL شد؛ Settings Browser/axe و responsive smoke passed؛ snapshot و screen-reader pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 23 | `resources/js/pages/settings/profile.tsx` | settings/profile.tsx | برچسب‌ها و فرم پروفایل فارسی/RTL شد؛ Settings Browser/axe و responsive smoke passed؛ full-state/visual QA pending | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 24 | `resources/js/pages/settings/security.tsx` | settings/security.tsx | Security/نشست‌ها/تغییر رمز فارسی و RTL شد؛ contract tests 11/11 و Settings Browser pass؛ live 2FA/WebAuthn states و screen-reader pending | SecurityController، session DELETE routes، policies و props حفظ؛ ردیابی runtime کامل هنوز لازم است | Responsive، RTL/LTR fields، Light/Dark، loading/empty/error، keyboard، screen reader و حفظ منطق |
| 25 | `resources/js/pages/verticals/gaming/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 26 | `resources/js/pages/verticals/gaming/live/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 27 | `resources/js/pages/verticals/gaming/reports/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 28 | `resources/js/pages/verticals/gaming/reservations/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 29 | `resources/js/pages/verticals/gaming/services/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 30 | `resources/js/pages/verticals/gaming/sessions/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 31 | `resources/js/pages/verticals/gaming/stations/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 32 | `resources/js/pages/verticals/gaming/tariffs/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 33 | `resources/js/pages/verticals/gaming/waitlist/index.tsx` | verticals/gaming | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 34 | `resources/js/pages/verticals/hospitality/check-in/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 35 | `resources/js/pages/verticals/hospitality/folio/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 36 | `resources/js/pages/verticals/hospitality/housekeeping/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 37 | `resources/js/pages/verticals/hospitality/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 38 | `resources/js/pages/verticals/hospitality/live/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 39 | `resources/js/pages/verticals/hospitality/rates/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 40 | `resources/js/pages/verticals/hospitality/reports/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 41 | `resources/js/pages/verticals/hospitality/reservations/create.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 42 | `resources/js/pages/verticals/hospitality/reservations/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 43 | `resources/js/pages/verticals/hospitality/room-types/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 44 | `resources/js/pages/verticals/hospitality/rooms/index.tsx` | verticals/hospitality | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 45 | `resources/js/pages/verticals/personal-finance/accounts/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 46 | `resources/js/pages/verticals/personal-finance/budgets/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 47 | `resources/js/pages/verticals/personal-finance/calendar/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 48 | `resources/js/pages/verticals/personal-finance/goals/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 49 | `resources/js/pages/verticals/personal-finance/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 50 | `resources/js/pages/verticals/personal-finance/recurring/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 51 | `resources/js/pages/verticals/personal-finance/reports/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 52 | `resources/js/pages/verticals/personal-finance/transactions/index.tsx` | verticals/personal-finance | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 53 | `resources/js/pages/verticals/restaurant/billing/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 54 | `resources/js/pages/verticals/restaurant/floor/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 55 | `resources/js/pages/verticals/restaurant/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 56 | `resources/js/pages/verticals/restaurant/live/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 57 | `resources/js/pages/verticals/restaurant/menu/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 58 | `resources/js/pages/verticals/restaurant/orders/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 59 | `resources/js/pages/verticals/restaurant/reports/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 60 | `resources/js/pages/verticals/restaurant/reservations/index.tsx` | verticals/restaurant | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 61 | `resources/js/pages/verticals/store/customers/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 62 | `resources/js/pages/verticals/store/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 63 | `resources/js/pages/verticals/store/inventory/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 64 | `resources/js/pages/verticals/store/live/customers/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 65 | `resources/js/pages/verticals/store/live/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 66 | `resources/js/pages/verticals/store/live/inventory/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 67 | `resources/js/pages/verticals/store/live/orders/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 68 | `resources/js/pages/verticals/store/live/products/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 69 | `resources/js/pages/verticals/store/live/purchase-payments/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 70 | `resources/js/pages/verticals/store/live/purchases/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 71 | `resources/js/pages/verticals/store/live/sales/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 72 | `resources/js/pages/verticals/store/live/suppliers/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 73 | `resources/js/pages/verticals/store/products/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 74 | `resources/js/pages/verticals/store/purchases/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 75 | `resources/js/pages/verticals/store/reports/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 76 | `resources/js/pages/verticals/store/returns/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 77 | `resources/js/pages/verticals/store/sales/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 78 | `resources/js/pages/verticals/store/suppliers/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 79 | `resources/js/pages/verticals/store/variants/index.tsx` | verticals/store | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 80 | `resources/js/pages/welcome.tsx` | welcome.tsx | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 81 | `resources/js/pages/workspaces/api-tokens/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 82 | `resources/js/pages/workspaces/bank-reconciliation/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 83 | `resources/js/pages/workspaces/branches/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 84 | `resources/js/pages/workspaces/branches/members/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 85 | `resources/js/pages/workspaces/branches/reports/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 86 | `resources/js/pages/workspaces/branches/transfers/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 87 | `resources/js/pages/workspaces/budgets/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 88 | `resources/js/pages/workspaces/cheques/aging.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 89 | `resources/js/pages/workspaces/cheques/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 90 | `resources/js/pages/workspaces/cheques/print.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 91 | `resources/js/pages/workspaces/cheques/reminders.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 92 | `resources/js/pages/workspaces/create.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 93 | `resources/js/pages/workspaces/data-exchange/import.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 94 | `resources/js/pages/workspaces/data-exchange/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 95 | `resources/js/pages/workspaces/financial-accounts/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 96 | `resources/js/pages/workspaces/financial-analytics/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 97 | `resources/js/pages/workspaces/financial-balances/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 98 | `resources/js/pages/workspaces/financial-module-unavailable.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 99 | `resources/js/pages/workspaces/financial-payables/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 100 | `resources/js/pages/workspaces/financial-receivables/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 101 | `resources/js/pages/workspaces/financial-reports/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 102 | `resources/js/pages/workspaces/ledger/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 103 | `resources/js/pages/workspaces/loyalty/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 104 | `resources/js/pages/workspaces/loyalty/member.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 105 | `resources/js/pages/workspaces/manufacturing/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 106 | `resources/js/pages/workspaces/manufacturing/order.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 107 | `resources/js/pages/workspaces/members/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 108 | `resources/js/pages/workspaces/operations/cash-register/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 109 | `resources/js/pages/workspaces/operations/catalog/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 110 | `resources/js/pages/workspaces/operations/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 111 | `resources/js/pages/workspaces/operations/inventory/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 112 | `resources/js/pages/workspaces/operations/parties/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 113 | `resources/js/pages/workspaces/operations/pos/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 114 | `resources/js/pages/workspaces/operations/purchasing/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 115 | `resources/js/pages/workspaces/operations/sales/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 116 | `resources/js/pages/workspaces/organization/edit.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 117 | `resources/js/pages/workspaces/payroll/components.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 118 | `resources/js/pages/workspaces/payroll/contract-revisions.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 119 | `resources/js/pages/workspaces/payroll/corrections/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 120 | `resources/js/pages/workspaces/payroll/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 121 | `resources/js/pages/workspaces/payroll/reports/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 122 | `resources/js/pages/workspaces/payroll/slips/show.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 123 | `resources/js/pages/workspaces/payroll/time-entries/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 124 | `resources/js/pages/workspaces/projects/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 125 | `resources/js/pages/workspaces/projects/report.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 126 | `resources/js/pages/workspaces/projects/show.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 127 | `resources/js/pages/workspaces/settings/edit.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 128 | `resources/js/pages/workspaces/sms/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 129 | `resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 130 | `resources/js/pages/workspaces/tax-invoices/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 131 | `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |
| 132 | `resources/js/pages/workspaces/webhooks/index.tsx` | workspaces | در انتظار بازطراحی | Route/Controller/Policy/Props و API واقعی باید هنگام مهاجرت ردیابی شود | Responsive، RTL، Light/Dark، حالات، دسترس‌پذیری و حفظ منطق |

## دروازه پذیرش هر صفحه

1. نگاشت Route، Controller، middleware، Policy و props واقعی.
2. حفظ API، احراز هویت، اعتبارسنجی، منطق فرم، Navigation و نقش‌ها.
3. مرور بصری دسکتاپ/تبلت/موبایل؛ RTL و اسکرول بدون overflow ناخواسته.
4. Light/Dark؛ حالات loading، empty، error، success و disabled.
5. کیبورد، focus، نام دسترس‌پذیر، کنتراست و reduced motion.
6. تست‌های قراردادی و regression متناسب با صفحه.

## اقدام بعدی

از پوسته مشترک، Breadcrumb، Skeleton و داشبورد فعلی شروع شده است. گام بعد: اجرای Route Inventory در runtime و سپس مهاجرت صفحه‌به‌صفحه بر اساس اولویت و وابستگی؛ هر صفحه تا داشتن شواهد تست و بازبینی واقعی Pending می‌ماند.

## بروزرسانی Settings — 2026-12-14

- settings/profile.tsx: متن‌های فارسی و RTL؛ فیلد name راست‌به‌چپ و email/password چپ‌به‌راست؛ عملیات فرم و verification حفظ شده‌اند. DeleteUser هنوز ترجمه/QA نشده است.
- settings/appearance.tsx: عنوان، توضیح و مسیر breadcrumb فارسی.
- components/appearance-tabs.tsx: روشن/تاریک/پیروی از سیستم، RTL و وضعیت منتخب با aria-pressed.
- وضعیت هر دو صفحه: partial؛ مرورگر، responsive، Dark/Light و keyboard/screen-reader acceptance هنوز باز است.

## ممیزی پذیرش ۱۳۱ صفحه — 2026-12-29

- دامنهٔ درخواست مالک دقیقاً ردیف‌های ۱ تا ۱۳۱ است؛ ردیف ۱۳۲ (`workspaces/webhooks/index.tsx`) خارج از این دامنه باقی می‌ماند.
- هر ۱۳۱ مسیر در Tree فعلی `development` موجود است؛ Tree فعلی ۱۶۹ فایل TSX صفحه دارد و موجودی قدیمی ۱۳۲ صفحه را ثبت کرده است.
- گیت اختصاصی موجودی به `test:frontend:contracts` اضافه شد: توالی ۱ تا ۱۳۱، یکتایی، وجود فایل‌ها و سلامت مقصدهای Controller در Runtime inventory را بررسی می‌کند.
- CI روی کد پایه: SQLite/PHPUnit، frontend contracts/build، static quality، OpenAPI و MySQL 8.4 موفق؛ Runtime Route inventory تعداد ۷۵۵ Route و صفر مقصد Controller/Method حل‌نشده داشت.
- Security Audit به‌دلیل advisories در `egulias/email-validator 4.0.5`، `league/commonmark 2.11.1` و `nette/utils 4.1.6` ناموفق است.
- **این نتایج به‌معنی پذیرش کامل UX هر صفحه نیست.** نگاشت مستقل Route/Policy، مجوز و Tenant، مرورگر سه breakpoint، RTL/LTR، Light/Dark، حالت‌ها، keyboard، screen reader و WCAG 2.2 AA برای هر ۱۳۱ صفحه همچنان باز است. دفتر کامل شواهد: `docs/UX_131_PAGE_ACCEPTANCE_CHECKPOINT.md`.


## پذیرش ۱۳۱ صفحه — پیگیری 2026-12-29

- گزارشگر runtime برای ارتباط Routeهای Laravel و صفحه‌های Inertia در `scripts/qa/export-inertia-page-route-inventory.php` اضافه شد. گزارش شامل Controller/Action، Middleware مؤثر، محل منبع و نشانه‌های مجوز است؛ صفحه‌های بدون اتصال مستقیم جدا و باز ثبت می‌شوند.
- CI اکنون تولید JSON نگاشت صفحه‌ها را اجباری می‌کند و تست‌ها در صورت نبود artifact شکست می‌خورند.
- خطای اجرای اولِ گزارشگر در خلاصهٔ صفحه‌های unmapped رفع شد؛ commit: `95379babd315d675dd741b474c14673c78fbfdb9`.
- آسیب‌پذیری‌های گزارش Composer با ارتقای lockfile به `egulias/email-validator 4.0.7`، `league/commonmark 2.12.1` و `nette/utils v4.1.7` رفع شد. Security Audit روی کد معادل موفق است.
- **پذیرش نهایی صفحه‌ها همچنان باز است** تا خروجی Route map، مجوز/tenant، مرورگر سه breakpoint، RTL/LTR، تم، keyboard، screen reader و WCAG 2.2 AA برای هر صفحه مستند شود.
- ماتریس ردیف‌های ۱ تا ۱۳۱ تغییر نکرده و صفحهٔ ۱۳۲ هنوز خارج از دامنهٔ این درخواست است.
