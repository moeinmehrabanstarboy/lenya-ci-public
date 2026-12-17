# Route & Page Inventory

## دامنه استخراج
- 29 فایل PHP زیر `routes/`
- 132 صفحه React در `resources/js/pages/`
- 545 اعلان مستقیم `Route::...` در اسکن متنی اولیه روی فایل‌های Route
- این شمارش static است، نه جایگزین `php artisan route:list`. Prefix، middleware، group، macro و route registrar باید در runtime resolve شوند.
- تطبیق کامل Tree شاخه مأموریت در 2026-12-17: **132 صفحه، 93 کامپوننت و 29 فایل Route**.
- Laravel runtime `php artisan route:list --json` روی کد SHA `46bb243`: **592 Route و صفر مقصد Controller/Action نامعتبر**. این بررسی اثبات صحت Policy یا Tenant Isolation نیست.

## فایل‌های Route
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

## Route family — تعداد اعلان مستقیم و مسئولیت
| فایل | تعداد | حوزه |
|---|---:|---|
| `routes/advanced-finance.php` | 64 | چک، صورتحساب مالیاتی، پرداختنی/دریافتنی، تطبیق بانکی و تحلیل مالی |
| `routes/ai/actions.php` | 11 | ابزارها، پیش‌نمایش، تأیید و اجرای Action، فرم‌ها و Draft |
| `routes/ai/core.php` | 9 | Bootstrap، Runtime، گفت‌وگو، پیام و لغو درخواست |
| `routes/ai/knowledge.php` | 9 | حافظه، منابع دانش، پرس‌وجو و مقصدهای ناوبری |
| `routes/ai/ui.php` | 1 | صفحه دستیار |
| `routes/ai/voice.php` | 6 | جلسه صوتی، تبدیل گفتار، تولید صدا و فایل صوتی پیام |
| `routes/api-tokens.php` | 3 | مدیریت توکن‌های API |
| `routes/api.php` | 28 | API نسخه ۱، داده‌های Workspace، Import/Export و Webhooks |
| `routes/business-finance.php` | 2 | پرداخت خریدهای فروشگاه |
| `routes/data-exchange.php` | 8 | ورود/خروج داده و تأیید Import |
| `routes/gaming.php` | 29 | گیم‌نت، ایستگاه، تعرفه، نشست، رزرو، صف و پرداخت |
| `routes/growth.php` | 49 | صفحات عمومی راهکار، لید، کمپین، آزمایش، محتوا و پنل Growth |
| `routes/hospitality.php` | 21 | هتل، اتاق، نرخ، رزرو، ورود/خروج، Folio و خانه‌داری |
| `routes/loyalty.php` | 12 | وفاداری، اعضا، سطح‌ها، پاداش و کمپین |
| `routes/manufacturing.php` | 24 | تولید، مراکز کاری، BOM، سفارش، مواد و WIP |
| `routes/operations.php` | 34 | عملیات فروشگاه، طرف حساب، کاتالوگ، انبار، خرید، فروش و صندوق |
| `routes/payments.php` | 9 | Checkout، بازپرداخت و Callback/Webhook درگاه |
| `routes/payroll.php` | 33 | حقوق، کارکنان، قرارداد، دوره، محاسبه و فیش |
| `routes/personal-finance-recurring.php` | 6 | قواعد و occurrence تراکنش‌های تکرارشونده |
| `routes/projects.php` | 28 | پروژه، قرارداد، WBS، پیشرفت، گردش مالی و اسناد |
| `routes/restaurant.php` | 35 | میز، سفارش، آشپزخانه، رزرو، منو، انبار و پرداخت |
| `routes/settings.php` | 10 | پروفایل، امنیت، گذرواژه، نشست‌ها، ظاهر و passkey discovery |
| `routes/sms.php` | 8 | تنظیمات، قالب، رضایت و ارسال پیامک |
| `routes/store-catalog.php` | 11 | محصول، تنوع، فهرست قیمت و رزرو موجودی |
| `routes/web.php` | 89 | صفحه اصلی، داشبورد، مالی شخصی، اشتراک، Workspace، شعبه و اعضا |
| `routes/webhooks.php` | 6 | مدیریت endpoint و تلاش مجدد تحویل Webhook |
| `routes/ai.php` | 0 | فایل ترکیبی/ورودی گروه‌ها؛ مسیرهای فرزند در فایل‌های ai/* شمرده شده‌اند |
| `routes/console.php` | 0 | Console scheduling/commands؛ صفحه HTTP نیست |
| `routes/vertical-reports.php` | 0 | اعلان مستقیم تشخیص‌داده‌نشده؛ نام‌گذاری/group باید runtime بررسی شود |

## مرزهای دسترسی قابل مشاهده در سورس
- `routes/web.php`: گروه اصلی با `auth` و در صورت فعال بودن، `verified`.
- بخش Personal Finance در گروه `entitlement.personal-finance`.
- Routeهای Workspace/Branch زیر گروه dashboard middleware تعریف شده‌اند؛ کنترل policy و مالکیت مدل باید در Controller/Middleware/Policy هم بررسی شود.
- `routes/api.php`: `api.token`، `throttle:120,1` و scopeهای صریح مثل `api.scope:products:read` و `api.scope:webhooks:manage`.
- AI: مسیرهای Core، Action، Knowledge و Voice در فایل‌های مجزا؛ مجوز tenant/workspace و مالکیت conversation/audio باید تا لایه Controller و query دنبال شوند.
- Payment callback/webhookها الگوی CSRF/throttle اختصاصی دارند؛ مسیرهای checkout کاربر احراز هویت‌شده می‌خواهند.
- این خلاصه، ممیزی نهایی دسترسی نیست؛ هر مسیر نیازمند تست مستقیم غیرمجاز و cross-workspace است.

## فهرست کامل صفحات React
- `resources/js/pages/admin/growth/agent/index.tsx`
- `resources/js/pages/admin/growth/campaigns/index.tsx`
- `resources/js/pages/admin/growth/content/index.tsx`
- `resources/js/pages/admin/growth/dashboard.tsx`
- `resources/js/pages/admin/growth/demos/index.tsx`
- `resources/js/pages/admin/growth/experiments/index.tsx`
- `resources/js/pages/admin/growth/industries/index.tsx`
- `resources/js/pages/admin/growth/leads/index.tsx`
- `resources/js/pages/admin/growth/media/index.tsx`
- `resources/js/pages/admin/growth/plans/index.tsx`
- `resources/js/pages/ai/index.tsx`
- `resources/js/pages/auth/confirm-password.tsx`
- `resources/js/pages/auth/forgot-password.tsx`
- `resources/js/pages/auth/login.tsx`
- `resources/js/pages/auth/register.tsx`
- `resources/js/pages/auth/reset-password.tsx`
- `resources/js/pages/auth/two-factor-challenge.tsx`
- `resources/js/pages/auth/verify-email.tsx`
- `resources/js/pages/dashboard.tsx`
- `resources/js/pages/invitations/show.tsx`
- `resources/js/pages/plans/index.tsx`
- `resources/js/pages/settings/appearance.tsx`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/pages/settings/security.tsx`
- `resources/js/pages/verticals/gaming/index.tsx`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `resources/js/pages/verticals/gaming/reports/index.tsx`
- `resources/js/pages/verticals/gaming/reservations/index.tsx`
- `resources/js/pages/verticals/gaming/services/index.tsx`
- `resources/js/pages/verticals/gaming/sessions/index.tsx`
- `resources/js/pages/verticals/gaming/stations/index.tsx`
- `resources/js/pages/verticals/gaming/tariffs/index.tsx`
- `resources/js/pages/verticals/gaming/waitlist/index.tsx`
- `resources/js/pages/verticals/hospitality/check-in/index.tsx`
- `resources/js/pages/verticals/hospitality/folio/index.tsx`
- `resources/js/pages/verticals/hospitality/housekeeping/index.tsx`
- `resources/js/pages/verticals/hospitality/index.tsx`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `resources/js/pages/verticals/hospitality/rates/index.tsx`
- `resources/js/pages/verticals/hospitality/reports/index.tsx`
- `resources/js/pages/verticals/hospitality/reservations/create.tsx`
- `resources/js/pages/verticals/hospitality/reservations/index.tsx`
- `resources/js/pages/verticals/hospitality/room-types/index.tsx`
- `resources/js/pages/verticals/hospitality/rooms/index.tsx`
- `resources/js/pages/verticals/personal-finance/accounts/index.tsx`
- `resources/js/pages/verticals/personal-finance/budgets/index.tsx`
- `resources/js/pages/verticals/personal-finance/calendar/index.tsx`
- `resources/js/pages/verticals/personal-finance/goals/index.tsx`
- `resources/js/pages/verticals/personal-finance/index.tsx`
- `resources/js/pages/verticals/personal-finance/recurring/index.tsx`
- `resources/js/pages/verticals/personal-finance/reports/index.tsx`
- `resources/js/pages/verticals/personal-finance/transactions/index.tsx`
- `resources/js/pages/verticals/restaurant/billing/index.tsx`
- `resources/js/pages/verticals/restaurant/floor/index.tsx`
- `resources/js/pages/verticals/restaurant/index.tsx`
- `resources/js/pages/verticals/restaurant/live/index.tsx`
- `resources/js/pages/verticals/restaurant/menu/index.tsx`
- `resources/js/pages/verticals/restaurant/orders/index.tsx`
- `resources/js/pages/verticals/restaurant/reports/index.tsx`
- `resources/js/pages/verticals/restaurant/reservations/index.tsx`
- `resources/js/pages/verticals/store/customers/index.tsx`
- `resources/js/pages/verticals/store/index.tsx`
- `resources/js/pages/verticals/store/inventory/index.tsx`
- `resources/js/pages/verticals/store/live/customers/index.tsx`
- `resources/js/pages/verticals/store/live/index.tsx`
- `resources/js/pages/verticals/store/live/inventory/index.tsx`
- `resources/js/pages/verticals/store/live/orders/index.tsx`
- `resources/js/pages/verticals/store/live/products/index.tsx`
- `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
- `resources/js/pages/verticals/store/live/purchases/index.tsx`
- `resources/js/pages/verticals/store/live/sales/index.tsx`
- `resources/js/pages/verticals/store/live/suppliers/index.tsx`
- `resources/js/pages/verticals/store/products/index.tsx`
- `resources/js/pages/verticals/store/purchases/index.tsx`
- `resources/js/pages/verticals/store/reports/index.tsx`
- `resources/js/pages/verticals/store/returns/index.tsx`
- `resources/js/pages/verticals/store/sales/index.tsx`
- `resources/js/pages/verticals/store/suppliers/index.tsx`
- `resources/js/pages/verticals/store/variants/index.tsx`
- `resources/js/pages/welcome.tsx`
- `resources/js/pages/workspaces/api-tokens/index.tsx`
- `resources/js/pages/workspaces/bank-reconciliation/index.tsx`
- `resources/js/pages/workspaces/branches/index.tsx`
- `resources/js/pages/workspaces/branches/members/index.tsx`
- `resources/js/pages/workspaces/branches/reports/index.tsx`
- `resources/js/pages/workspaces/branches/transfers/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/cheques/aging.tsx`
- `resources/js/pages/workspaces/cheques/index.tsx`
- `resources/js/pages/workspaces/cheques/print.tsx`
- `resources/js/pages/workspaces/cheques/reminders.tsx`
- `resources/js/pages/workspaces/create.tsx`
- `resources/js/pages/workspaces/data-exchange/import.tsx`
- `resources/js/pages/workspaces/data-exchange/index.tsx`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/financial-analytics/index.tsx`
- `resources/js/pages/workspaces/financial-balances/index.tsx`
- `resources/js/pages/workspaces/financial-module-unavailable.tsx`
- `resources/js/pages/workspaces/financial-payables/index.tsx`
- `resources/js/pages/workspaces/financial-receivables/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `resources/js/pages/workspaces/loyalty/index.tsx`
- `resources/js/pages/workspaces/loyalty/member.tsx`
- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/members/index.tsx`
- `resources/js/pages/workspaces/operations/cash-register/index.tsx`
- `resources/js/pages/workspaces/operations/catalog/index.tsx`
- `resources/js/pages/workspaces/operations/index.tsx`
- `resources/js/pages/workspaces/operations/inventory/index.tsx`
- `resources/js/pages/workspaces/operations/parties/index.tsx`
- `resources/js/pages/workspaces/operations/pos/index.tsx`
- `resources/js/pages/workspaces/operations/purchasing/index.tsx`
- `resources/js/pages/workspaces/operations/sales/index.tsx`
- `resources/js/pages/workspaces/organization/edit.tsx`
- `resources/js/pages/workspaces/payroll/components.tsx`
- `resources/js/pages/workspaces/payroll/contract-revisions.tsx`
- `resources/js/pages/workspaces/payroll/corrections/index.tsx`
- `resources/js/pages/workspaces/payroll/index.tsx`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `resources/js/pages/workspaces/payroll/slips/show.tsx`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `resources/js/pages/workspaces/projects/index.tsx`
- `resources/js/pages/workspaces/projects/report.tsx`
- `resources/js/pages/workspaces/projects/show.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `resources/js/pages/workspaces/sms/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`
- `resources/js/pages/workspaces/webhooks/index.tsx`

## فیلدهای تکمیل‌نشده برای هر مقصد
برای هر Route باید نام واقعی route، URL تولیدشده، Inertia page، Controller، middleware/policy، roleهای مجاز، نقاط ورود از UI، وضعیت لینک، و نتیجه درخواست مستقیم ثبت شود. هیچ‌کدام صرفاً از نام فایل حدس زده نمی‌شوند.

## قواعد
- مقصد و HTTP verb حفظ شود مگر باگ واقعی و تصمیم ثبت‌شده وجود داشته باشد.
- تمام لینک‌های نمایشی باید مقصد معتبر و رفتار مشخص داشته باشند.
- مخفی‌سازی لینک در UI جایگزین authorization سرور نیست.
- برای routeهای پارامتری و query-driven از fixture واقعی یا seed مجاز در QA استفاده شود؛ داده آزمایشی به محیط واقعی تزریق نشود.
