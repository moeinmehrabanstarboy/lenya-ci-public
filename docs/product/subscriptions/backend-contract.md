# Lenya — قرارداد Backend اشتراک‌ها

## وضعیت فعلی

این قرارداد رفتار فعلی Backend در شاخه `development` و شاخه‌های توسعه وابسته را توصیف می‌کند. وجود Adapter و مسیر کد به‌معنای فعال بودن پرداخت Production نیست؛ فعال‌سازی واقعی همچنان به تأیید مالک، تنظیم Merchant و Sandbox معتبر وابسته است.

## مدل و سرویس‌ها

- `Plan` و `PlanEntitlement`: کاتالوگ پلن‌ها و قابلیت‌های قابل تنظیم.
- `Subscription`: یک اشتراک برای هر Tenant، همراه وضعیت و بازه زمانی.
- `SubscriptionEvent`: تاریخچه تغییرناپذیر چرخه اشتراک.
- `EntitlementService`: اعمال سهمیه ساخت Workspace و حالت فقط‌خواندنی سمت سرور.
- `ChangeSubscriptionPlan`: تغییر پلن پس از مجوز معتبر؛ فراخوانی درگاه در Adapterهای مستقل انجام می‌شود.
- `ApplySubscriptionProviderTransition`: ثبت تغییر وضعیت Provider و رویداد تغییرناپذیر اشتراک در همان تراکنش.
- Adapterهای Vandar و Stripe: Checkout، Callback، تمدید، بازپرداخت و تطبیق پرداخت؛ هر مسیر Production نیازمند پیکربندی و تأیید Provider است.
- `ManageSubscriptionCancellation`: زمان‌بندی لغو در پایان دوره و بازگرداندن لغو پیش از پایان دوره.
- `subscriptions:expire`: پردازش اشتراک‌های پایان‌یافته و ثبت وضعیت نهایی.

## Routeهای اشتراک

| Method | Path | Name | دسترسی / کنترل |
|---|---|---|---|
| GET | `/pricing` | `pricing.index` | عمومی؛ معرفی و مقایسه پلن‌ها پیش از ثبت‌نام |
| GET | `/plans` | `plans.index` | کاربر واردشده با Tenant فعال |
| GET | `/api/subscription/current` | `subscription.current` | Tenant فعال؛ محدودیت ۶۰ درخواست در دقیقه |
| POST | `/plans/checkout` | `payments.checkout` | مالک Tenant؛ Vandar؛ محدودیت ۵ درخواست در دقیقه |
| POST | `/plans/checkout/stripe` | `payments.stripe.checkout` | مالک Tenant؛ Stripe؛ محدودیت ۵ درخواست در دقیقه |
| POST | `/plans/checkout/direct-debit` | `payments.vandar.direct-debit.checkout` | مالک Tenant؛ مجوز برداشت صریح؛ محدودیت ۵ درخواست در دقیقه |
| POST | `/subscription/downgrade` | `subscription.downgrade` | مالک Tenant؛ انتخاب صریح Workspaceهای باقی‌مانده؛ محدودیت ۵ درخواست در دقیقه |
| POST | `/subscription/cancellation` | `subscription.cancellation.schedule` | مالک Tenant فعال؛ محدودیت ۵ درخواست در دقیقه |
| POST | `/subscription/cancellation/resume` | `subscription.cancellation.resume` | مالک Tenant فعال؛ محدودیت ۵ درخواست در دقیقه |
| GET | `/payments/vandar/callback` | `payments.vandar.callback` | Callback محدودشده؛ تأیید تراکنش در Backend |
| GET | `/payments/vandar/authorization/callback` | `payments.vandar.authorization.callback` | Callback مجوز برداشت؛ تأیید سرور |
| POST | `/payments/vandar/withdrawal/notify` | `payments.vandar.withdrawal.notify` | اعلان Provider؛ کنترل و تطبیق برداشت |
| POST | `/webhooks/stripe` | `webhooks.stripe` | امضای Webhook Stripe؛ بدون CSRF؛ محدودیت نرخ |
| POST | `/payments/{payment}/refund` | `payments.refund` | مسیر احراز هویت‌شده؛ مجوز و وضعیت سند در Backend بررسی می‌شود |
| GET | `/payments/success` | `payments.success` | بازگشت مرورگر؛ صرفاً هدایت به صفحه پلن‌ها و نه اثبات پرداخت |

Routeهای پرداخت در `routes/payments.php` و routeهای اشتراک در `routes/web.php` تعریف شده‌اند. هیچ‌یک از پارامترهای Tenant/Plan ارسالی مرورگر به‌تنهایی مجوز محسوب نمی‌شوند؛ Controller مالک Tenant و وضعیت Plan را از Context/Database سمت سرور بررسی می‌کند.

هر دو عملیات لغو فقط از طریق Backend مجوزسنجی می‌شوند. تغییر Tenant، نبود عضویت مالک، نبود اشتراک فعال یا نداشتن تاریخ پایان دوره باعث رد درخواست می‌شود.

## رفتار چرخه لغو

1. لغو پایان‌دوره‌ای فقط برای اشتراک فعال با `ends_at` معتبر و آینده پذیرفته می‌شود.
2. ثبت دوباره همان لغو بدون ایجاد رویداد تکراری، همان وضعیت را برمی‌گرداند.
3. لغو زمان‌بندی‌شده، وضعیت اشتراک را تا پایان دوره فعال نگه می‌دارد.
4. امکان بازگرداندن لغو فقط پیش از پایان دوره و در زمانی که اشتراک هنوز فعال است وجود دارد.
5. فرمان ساعتی `subscriptions:expire` وضعیت نهایی را تعیین می‌کند:
   - `active` → `expired` برای پایان عادی دوره.
   - `active` → `canceled` برای لغو زمان‌بندی‌شده.
6. تغییر وضعیت و رویداد اشتراک و Audit در یک تراکنش انجام می‌شود تا شکست میانی باعث وضعیت نیمه‌کاره نشود.

## وضعیت Provider و سیاست تجاری

قابلیت‌های زیر در کد و تست‌های Mock/Adapter پیاده‌سازی شده‌اند، اما فعال‌سازی Production به تصمیم مالک و تأیید ارائه‌دهنده وابسته است:

- Checkout سمت سرور و ایجاد Payment.
- اعتبارسنجی Callback و امضای Stripe؛ برای Vandar استعلام مستقیم وضعیت تراکنش/برداشت مبنای تأیید است.
- ثبت پرداخت موفق/ناموفق، Deduplication و Replay Protection.
- تمدید، لغو، بازگشت از لغو، انقضا، بازپرداخت و Reconciliation.
- تاریخچه PaymentEvent و SubscriptionEvent؛ تاریخچه رویدادها در MySQL/SQLite در سطح دیتابیس Append-only است.

موارد زیر همچنان نیازمند تصمیم صریح مالک هستند:

- انتخاب نهایی Provider و Merchant فعال.
- کشور/حوزه قضایی، ارز و قیمت هر پلن، مالیات، Trial، تخفیف و سیاست Refund.
- انتخاب سقف عددی منصفانه برای اعضا، شعب و مصرف؛ سهمیه‌های تأییدنشده نباید فعال شوند.
- اطلاعات Sandbox معتبر، قرارداد Callback و مجوز فعال‌سازی Production.

هیچ Redirect مرورگر یا ورودی Frontend به‌تنهایی وضعیت پرداخت موفق را اثبات نمی‌کند. فعال‌سازی و تمدید باید بر تأیید مستقل Provider تکیه کنند. برای Stripe، بازپرداخت جزئی با مبلغ تجمعی Charge ثبت می‌شود و تنها وقتی مبلغ تجمعی برابر مبلغ واقعی برداشت‌شده باشد وضعیت پرداخت `refunded` می‌شود. مبلغ واقعی برداشت‌شده ممکن است شامل مالیات و بیشتر از قیمت پایه پلن باشد.


## کاتالوگ فعلی و مدیریت تجاری پلن‌ها

کاتالوگ جدید شامل فضای شخصی رایگان و سه پلن تجاری `start` (یک فضای کسب‌وکاری)، `growth_3` (سه فضا) و `professional` (پنج فضا) است. پلن `enterprise` در صفحه به‌عنوان پیشنهاد اختصاصی و تماس با پشتیبانی نمایش داده می‌شود، اما `is_published=false` باقی می‌ماند تا وارد Checkout عمومی نشود.

سه پلن تجاری هر ۱۳ ماژول پایه فعلی را دارند؛ `workspace_modules` و سهمیه‌ها همچنان از Entitlement سمت سرور خوانده می‌شوند. سهمیه‌های مصوب per-Workspace عبارت‌اند از: Start سه عضو و سه شعبه، Growth ده عضو و پنج شعبه، Professional سی عضو و پنج شعبه؛ تعداد اعضا مالک Workspace را نیز شامل می‌شود. سهمیه قدیمی `personal` فقط برای سازگاری تاریخی است و مجوز ایجاد فضای کسب‌وکار نمی‌دهد. کنترل نقش‌ها و دسترسی‌ها برای پلن‌های تجاری فعال است.

پنل مدیریت در مسیر `/admin/growth/plans` این دو عملیات مستقل را ارائه می‌دهد:
- `PATCH /admin/growth/plans/{plan}/quotas`: ظرفیت فضای کسب‌وکاری، سهمیه اختیاری اعضا/شعب و مجموعه ماژول‌های مجاز.
- `PATCH /admin/growth/plans/{plan}/commercial`: قیمت ماهانه/سالانه، کد ارز، Stripe Price IDهای ماهانه/سالانه، شمول مالیات، فعال بودن و انتشار کاتالوگ.

هر دو مسیر فقط در گروه `auth + EnsureGrowthPlatformAdmin + throttle:growth-admin` هستند و عملیات تغییر کاتالوگ Audit می‌شود. انتشار یک پلن به‌تنهایی Provider را فعال نمی‌کند. اگر مبلغی ثبت نشده باشد، کارت قیمت «به‌زودی اعلام می‌شود» را نشان می‌دهد و Checkout آن دوره در دسترس نیست.

تعریف قیمت از طریق Controller و Eloquent محافظت می‌شود. تغییر مبلغ، ارز، دوره، Stripe Price ID یا وضعیت شمول مالیات برای پلنی که اشتراک فعال یا Payment با وضعیت `pending`، `gateway_unknown` یا `refund_pending` دارد مسدود است. Migration `2026_12_18_235200_protect_plan_billing_terms.php` همین حفاظت را با Trigger در SQLite/MySQL برای تغییرات مستقیم SQL نیز اعمال می‌کند. خاموش‌کردن فروش جدید یا خارج‌کردن پلن از کاتالوگ، اشتراک‌های جاری را باطل نمی‌کند.

قیمت‌های مصوب کاتالوگ ایران (نمایش تومان) به‌ترتیب Start: ماهانه ۳۱۹٬۰۰۰ و سالانه ۳٬۳۰۰٬۰۰۰؛ Growth: ماهانه ۵۹۰٬۰۰۰ و سالانه ۵٬۴۰۰٬۰۰۰؛ Professional: ماهانه ۷۸۰٬۰۰۰ و سالانه ۷٬۸۰۰٬۰۰۰ هستند. معادل ماهانه پرداخت سالانه ۲۷۵٬۰۰۰، ۴۵۰٬۰۰۰ و ۶۵۰٬۰۰۰ تومان است؛ تخفیف واقعی سالانه به‌ترتیب حدود ۱۴٪، ۲۴٪ و ۱۷٪ است. مقدار `IRR` در DB به ریال و در UI به تومان نمایش داده می‌شود. اسناد، رسیدها، چک‌ها، تراکنش‌ها و گردش مالی سقف پلنی ندارند؛ Flame در پلن‌های تجاری فعلاً بدون سقف پلنی است و پلن شخصی ۳۰ درخواست اولیه برای هر حساب دارد؛ این سهمیه دوره‌ای بازنشانی نمی‌شود و در `ai_usage_counters` با قفل/شمارنده تراکنشی اعمال می‌شود. اشتراک تجاری فعال از سقف پلنی Flame مستثنا است. پشتیبانی برخط در همه پلن‌ها ارائه می‌شود. ظرفیت ذخیره‌سازی پیشنهادی داخلی ۱۰/۲۵/۵۰ گیگابایت است، اما تا ایجاد اندازه‌گیری و enforcement سمت سرور در صفحه فروش وعده داده نمی‌شود. هیچ کلید، Secret یا Token در فرم مدیریت ذخیره یا نمایش داده نمی‌شود.

## فعال‌سازی واقعی Provider

کدهای Adapter و Mock tests به‌معنای مجوز دریافت پول از مشتری نیستند. پیش از فعال‌سازی Production باید Provider/Merchant، کشور و حوزه قضایی، ارز، قیمت هر دوره، مالیات، Trial، تخفیف، Refund، قرارداد Callback و Sandbox معتبر توسط مالک تصویب شوند. مقدارهای محیط Production خاموش باقی می‌مانند تا این تأیید صریح انجام شود.