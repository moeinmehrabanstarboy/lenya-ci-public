# استانداردهای مشترک UX و قرارداد اتصال عمودی‌ها

این سند مکمل مشخصات فروشگاه، رستوران/کافه، گیم‌نت و هتل است. تمام APIها، فیلدها و مجوزهای ذکرشده در اسناد عمودی پیشنهادند و قرارداد نهایی محسوب نمی‌شوند.

## اصول ناوبری
- عمودی باید در محدوده Workspace کسب‌وکار و شعبه فعال انتخاب‌شده نمایش داده شود.
- انتخاب شعبه و بازه زمانی باید در صفحات عملیاتی قابل مشاهده باشد.
- این شاخه route یا selector واقعی اضافه نمی‌کند؛ مسیریابی تا زمان هماهنگی با هسته صرفاً پیشنهاد مستند است.
- صفحات مستقل prototype نباید به‌عنوان قابلیت متصل به دیتابیس معرفی شوند.

## الگوی صفحه
1. عنوان، توضیح کوتاه و برچسب «نمونه».
2. انتخاب بازه زمانی/شعبه در صورت نیاز (صرفاً UI نمایشی).
3. شاخص‌های کلیدی با تعریف و واحد روشن.
4. جست‌وجو، فیلتر و مرتب‌سازی.
5. جدول/کارت عملیات با empty/loading/error.
6. جزئیات یا فرم در پنل مستقل.
7. تأیید برای عملیات مخرب و پیام روشن برای محدودیت prototype.

## قواعد داده و اعداد
- قیمت و مبالغ به شکل رشته/Decimal انتقال داده شوند؛ محاسبات مالی حساس در مرورگر انجام نشوند.
- واحد ارز، timezone، مالیات، گرد کردن و بازه گزارش باید از قرارداد رسمی دریافت شوند.
- شناسه Tenant/Workspace/Branch در رابط کاربر به‌عنوان کنترل امنیتی تلقی نشوند.
- هیچ داده شخصی حساس واقعی در mock، URL، console یا screenshot استفاده نشود.
- مقادیر نمونه با برچسب «نمونه» و در صورت امکان با fixture ثابت نگهداری شوند.

## وضعیت‌های استاندارد
- Loading: skeleton یا progress قابل دسترس؛ جلوگیری از پرش.
- Empty: علت نبود داده و اقدام بعدی.
- Error: متن قابل فهم، حفظ ورودی‌ها و امکان retry.
- Success: فقط پس از تأیید سرور؛ در prototype صرفاً پیام «نمایشی» مجاز است.
- Disabled: علت محدودیت نزدیک کنترل توضیح داده شود.
- Conflict: نسخه تازه داده و راه refresh/بازبینی پیشنهاد شود.

## دسترس‌پذیری و RTL
- ساختار heading ترتیبی، label متصل به ورودی، متن جایگزین و aria-label معتبر.
- تمام عملیات با صفحه‌کلید قابل دسترسی و focus-visible روشن باشد.
- رنگ به‌تنهایی وضعیت را منتقل نکند.
- محتوای لاتین مانند ایمیل، SKU و کدها با dir=ltr یا isolate نمایش داده شود.
- در موبایل جدول باید به کارت یا ناحیه اسکرول قابل فهم تبدیل شود.
- پیام‌های موفقیت/خطا باید screen reader friendly باشند.

## قرارداد اتصال پیشنهادی
برای هر عملیات این موارد ثبت شوند: نام صفحه، هدف کاربر، عملیات، فیلدها، فیلترها، مرتب‌سازی، pagination، وضعیت‌ها، خطاهای دامنه‌ای، scope داده، مجوز پیشنهادی، نیاز idempotency، نیاز optimistic concurrency و audit.

## الزامات Backend برای بازبینی عامل هسته
- شناسایی Tenant/Workspace/Branch صرفاً از context معتبر سمت سرور، نه از ورودی قابل اعتماد کلاینت.
- کنترل مجوز در هر درخواست و هر شناسه منبع.
- validation سمت سرور و پاسخ خطای ساخت‌یافته.
- transaction و قفل/نسخه برای عملیات هم‌زمان حساس.
- audit برای تغییر موجودی، سفارش، نشست، رزرو، نرخ، وجه و وضعیت مهمان.
- idempotency برای ایجاد سفارش، شروع نشست، رزرو و پرداخت.
- pagination و محدودیت اندازه خروجی.
- سیاست دسترسی و نگهداری داده شخصی.

## مرز این workstream
هیچ تغییر در route، controller، model، service، middleware، policy، database، migration، shared layout/type/global CSS، package manifest یا lockfile مجاز نیست. هر نیاز به این موارد فقط به‌صورت پیشنهاد مستند ثبت می‌شود.

## نقشه prototypeهای پیاده‌سازی‌شده

صفحات زیر در همین workstream ساخته شده‌اند و تا زمان تعریف routeهای واقعی صرفاً entry pointهای مستقل Inertia/React هستند:

| عمودی | صفحه نمونه | مسیر فایل |
|---|---|---|
| فروشگاه | نمای کلی | `resources/js/pages/verticals/store/index.tsx` |
| فروشگاه | کاتالوگ کالا و خدمات | `resources/js/pages/verticals/store/products/index.tsx` |
| فروشگاه | تنوع‌ها و ویژگی‌های کالا | `resources/js/pages/verticals/store/variants/index.tsx` |
| فروشگاه | گردش موجودی و انبار | `resources/js/pages/verticals/store/inventory/index.tsx` |
| فروشگاه | فروش و صندوق | `resources/js/pages/verticals/store/sales/index.tsx` |
| فروشگاه | خرید و سفارش‌های تأمین | `resources/js/pages/verticals/store/purchases/index.tsx` |
| فروشگاه | دفتر مشتریان | `resources/js/pages/verticals/store/customers/index.tsx` |
| فروشگاه | دفتر تأمین‌کنندگان | `resources/js/pages/verticals/store/suppliers/index.tsx` |
| فروشگاه | گزارش فروش و موجودی | `resources/js/pages/verticals/store/reports/index.tsx` |
| کافه/رستوران | داشبورد عملیات | `resources/js/pages/verticals/restaurant/index.tsx` |
| کافه/رستوران | سالن و وضعیت میزها | `resources/js/pages/verticals/restaurant/floor/index.tsx` |
| کافه/رستوران | منو و افزودنی‌ها | `resources/js/pages/verticals/restaurant/menu/index.tsx` |
| کافه/رستوران | سفارش‌ها و صف آماده‌سازی | `resources/js/pages/verticals/restaurant/orders/index.tsx` |
| کافه/رستوران | رزرو میز و صف انتظار | `resources/js/pages/verticals/restaurant/reservations/index.tsx` |
| کافه/رستوران | گزارش شیفت و خدمات | `resources/js/pages/verticals/restaurant/reports/index.tsx` |
| گیم‌نت | داشبورد مرکز | `resources/js/pages/verticals/gaming/index.tsx` |
| گیم‌نت | ایستگاه‌ها و تجهیزات | `resources/js/pages/verticals/gaming/stations/index.tsx` |
| گیم‌نت | پایش نشست‌ها | `resources/js/pages/verticals/gaming/sessions/index.tsx` |
| گیم‌نت | رزرو و صف انتظار | `resources/js/pages/verticals/gaming/reservations/index.tsx` |
| گیم‌نت | تعرفه‌ها و بسته‌های زمانی | `resources/js/pages/verticals/gaming/tariffs/index.tsx` |
| گیم‌نت | کاتالوگ خدمات جانبی | `resources/js/pages/verticals/gaming/services/index.tsx` |
| گیم‌نت | گزارش استفاده و عملکرد | `resources/js/pages/verticals/gaming/reports/index.tsx` |
| هتل/اقامتگاه | داشبورد اقامتگاه | `resources/js/pages/verticals/hospitality/index.tsx` |
| هتل/اقامتگاه | اتاق‌ها و وضعیت اقامت | `resources/js/pages/verticals/hospitality/rooms/index.tsx` |
| هتل/اقامتگاه | انواع اتاق و ظرفیت | `resources/js/pages/verticals/hospitality/room-types/index.tsx` |
| هتل/اقامتگاه | نرخ‌گذاری فصلی و طرح اقامت | `resources/js/pages/verticals/hospitality/rates/index.tsx` |
| هتل/اقامتگاه | رزروها و پذیرش | `resources/js/pages/verticals/hospitality/reservations/index.tsx` |
| هتل/اقامتگاه | برنامه ورود و خروج | `resources/js/pages/verticals/hospitality/check-in/index.tsx` |
| هتل/اقامتگاه | خانه‌داری و نگهداری | `resources/js/pages/verticals/hospitality/housekeeping/index.tsx` |
| هتل/اقامتگاه | گزارش اشغال و اقامت | `resources/js/pages/verticals/hospitality/reports/index.tsx` |

| فروشگاه | مرجوعی و بازپرداخت | `resources/js/pages/verticals/store/returns/index.tsx` |
| کافه/رستوران | صورتحساب و تسویه | `resources/js/pages/verticals/restaurant/billing/index.tsx` |
| گیم‌نت | صف انتظار حضوری | `resources/js/pages/verticals/gaming/waitlist/index.tsx` |
| هتل/اقامتگاه | صورت‌حساب و خدمات مهمان | `resources/js/pages/verticals/hospitality/folio/index.tsx` |

### محدودیت ناوبری
این فایل‌ها عمداً به route یا navigation موجود متصل نشده‌اند؛ تعریف route، مجوز، داده اولیه Inertia و اتصال API در مالکیت هسته است. جدول زیر صرفاً پیشنهاد نام‌گذاری برای بررسی آینده است و هیچ‌یک route ثبت‌شده محسوب نمی‌شوند.

| عمودی | مسیرهای پیشنهادی (غیرواقعی/ثبت‌نشده) |
|---|---|
| فروشگاه | `/business/store`, `/business/store/products`, `/business/store/variants`, `/business/store/inventory`, `/business/store/sales`, `/business/store/purchases`, `/business/store/customers`, `/business/store/suppliers`, `/business/store/returns`, `/business/store/reports` |
| کافه/رستوران | `/business/restaurant`, `/business/restaurant/floor`, `/business/restaurant/menu`, `/business/restaurant/orders`, `/business/restaurant/reservations`, `/business/restaurant/billing`, `/business/restaurant/reports` |
| گیم‌نت | `/business/gaming`, `/business/gaming/stations`, `/business/gaming/sessions`, `/business/gaming/reservations`, `/business/gaming/tariffs`, `/business/gaming/services`, `/business/gaming/waitlist`, `/business/gaming/reports` |
| هتل/اقامتگاه | `/business/hospitality`, `/business/hospitality/rooms`, `/business/hospitality/room-types`, `/business/hospitality/rates`, `/business/hospitality/reservations`, `/business/hospitality/check-in`, `/business/hospitality/housekeeping`, `/business/hospitality/folio`, `/business/hospitality/reports` |

### محدودیت تعاملی
جست‌وجو، فیلتر، پاک‌کردن فیلتر و حالت‌های empty در صفحات نمونه در مرورگر کار می‌کنند. هر عملیات تغییردهنده داده، export، refresh از سرور، تسویه، رزرو یا کنترل تجهیزات غیرفعال است تا UI هیچ اثر واقعی را القا نکند.
