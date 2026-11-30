# تحویل QA — عملیات مشترک

## محدوده تحویل‌شده

- [x] نمای کلی عملیات — `resources/js/pages/workspaces/operations/index.tsx`
- [x] طرف حساب‌ها — `resources/js/pages/workspaces/operations/parties/index.tsx`
- [x] کالا و خدمات — `resources/js/pages/workspaces/operations/catalog/index.tsx`
- [x] انبار و موجودی — `resources/js/pages/workspaces/operations/inventory/index.tsx`
- [x] خرید و دریافت — `resources/js/pages/workspaces/operations/purchasing/index.tsx`
- [x] فروش و سفارش‌ها — `resources/js/pages/workspaces/operations/sales/index.tsx`
- [x] POS — `resources/js/pages/workspaces/operations/pos/index.tsx`
- [x] صندوق و شیفت — `resources/js/pages/workspaces/operations/cash-register/index.tsx`
- [x] کیت اختصاصی — `resources/js/components/workspaces/operations/operations-kit.tsx`
- [x] تست قراردادی Node — `tests/Frontend/SharedOperations/contract.test.mjs`

## تست‌ها

دستورهای موردنظر در محیط توسعه:

```bash
npm run types:check
npm run check
npm run build
node --test tests/Frontend/SharedOperations/contract.test.mjs
```

تست Node مستقل از ابزار CI است و باید جداگانه اجرا شود. در گزارش PR فقط نتایجی را که GitHub Actions واقعاً اجرا و ثبت کرده تأیید کنید؛ وجود فایل تست به معنی اجرای آن نیست.

## محدودیت‌های Prototype

- داده‌های طرف حساب، اقلام، سفارش، موجودی، گردش نقدی و شیفت ساختگی‌اند.
- state محلی است و با بارگذاری مجدد صفحه پاک می‌شود.
- هیچ fetch، axios، localStorage، sessionStorage، IndexedDB، API یا اتصال پایگاه داده‌ای وجود ندارد.
- هیچ route یا controller یا policy اضافه نشده است؛ مسیرهای ناوبری پیشنهاد UX هستند و در صورت بازدید مستقیم تا اتصال توسط هسته ممکن است در برنامه موجود نباشند.
- POS فقط سبد و مرحله پرداخت نمایشی دارد؛ هیچ پرداخت، دریافت وجه یا عملیات کارت‌خوان انجام نمی‌شود.
- اعداد نمونه واحد پولی ندارند؛ ارز، مالیات، گرد کردن، واحد تجاری و سیاست قیمت حدس زده نشده‌اند.
- دریافت خرید و فروش به‌طور خودکار داده انبار یا حساب مالی را تغییر نمی‌دهند.
- کیت رابط به مسیر مختص همین حوزه محدود است و Shared Global Component جدید ایجاد نمی‌کند.

## موارد نیازمند بررسی دستی

- بازبینی بصری در مرورگر واقعی در اندازه موبایل، تبلت و دسکتاپ.
- پیمایش کامل با صفحه‌کلید و بررسی ترتیب Tab، focus-visible و خروج از پنل‌ها/فرم‌ها.
- بررسی screen reader و نام قابل دسترس فیلدها، پیام‌ها و جدول‌ها.
- آزمون کاربردپذیری با کاربر واقعی برای یافتن بار شناختی و ابهام در وضعیت‌ها.
- بررسی contrast در تم روشن/تاریک و وضعیت‌های رنگی.
- ارزیابی رفتار مسیرهای ناوبری پس از تعریف routeهای واقعی؛ در این PR route ایجاد نشده است.

## تصمیم‌های موردنیاز مالک برای مرحله اتصال

1. تعیین واژگان نهایی Parties و نقش‌های مشتری/تأمین‌کننده.
2. تعیین قواعد SKU، بارکد، تنوع، دسته‌بندی و واحد اندازه‌گیری.
3. تعیین مدل مفهومی انبارها، محل‌ها و انواع گردش.
4. تعیین چرخه عمر خرید، دریافت جزئی، مرجوعی و اصلاح سفارش.
5. تعیین وضعیت‌های فروش، تحویل، برگشت و مرجوعی.
6. تعیین نیازهای دستگاهی و عملیاتی POS، بدون فرض درگاه یا سخت‌افزار.
7. تعیین سیاست صندوق و شیفت، وجه شمارش‌شده و اختلاف.
8. تعیین ارز، مالیات، واحد مبلغ و قالب تاریخ/عدد، پیش از هر نمایش پولی واقعی.

## کنترل محدوده

تمام فایل‌های این مأموریت باید فقط زیر این مسیرها باشند:

- `resources/js/components/workspaces/operations/**`
- `resources/js/pages/workspaces/operations/**`
- `docs/product/operations/**`
- `tests/Frontend/SharedOperations/**`

هیچ تغییر Backend، schema، route، migration، مالی، layout، app entrypoint، CSS سراسری، package یا CI workflow مجاز نیست.

## تکمیل دامنه عمودی‌ها و جریان‌های تعاملی

این Pull Request علاوه بر هشت صفحه عملیات مشترک، چهار تجربه عمودی زیر را نیز پوشش می‌دهد:

- فروشگاه: کالا و تنوع، سفارش خرید چندقلمی، دریافت جزئی/کامل، فروش سریع، تحویل و مرجوعی قلم‌محور.
- رستوران/کافه: سالن و میز، منو و افزودنی، سفارش و صف آماده‌سازی، رزرو، ثبت حضور و لغو دلیل‌دار.
- گیم‌نت: وضعیت ایستگاه، نشست نمونه، رزرو/صف و تخصیص ایستگاه سازگار با نوع دستگاه.
- هتل/اقامتگاه: نوع اتاق، اتاق‌ها و رزرو، پذیرش/خروج نمونه، خانه‌داری، بازرسی و نگهداری.

تست قراردادی عمودی‌ها در فایل مستقل tests/Frontend/BusinessVerticals/vertical-contract.test.mjs است و از تست مشترک فراخوانی می‌شود.

دستور اجرای مستقل:
node --test tests/Frontend/BusinessVerticals/vertical-contract.test.mjs

دستور اجرای تجمیعی:
node --test tests/Frontend/SharedOperations/contract.test.mjs

قراردادهای API و محدودیت‌های Prototype در اسناد docs/product/verticals/store.md، restaurant-cafe.md، gaming-center.md و hospitality.md مستند شده‌اند. قراردادهای فروش، POS، صندوق و شیفت مشترک نیز در sales-pos-cash-register.md تکمیل شده‌اند.

## گردش‌های حساس و کنترل نمونه

- دریافت خرید کامل/جزئی فقط پس از تأیید صریح انجام می‌شود.
- مرجوعی خرید وضعیت لغو سفارش نیست؛ دلیل مرجوعی لازم است و موجودی/وجه تغییر نمی‌کند.
- تحویل فروش و ثبت مرجوعی نیازمند تأیید هستند؛ مرجوعی فروش به دلیل و وضعیت تحویل معتبر نیاز دارد.
- POS سهم روش‌های پرداخت نمونه را جداگانه نشان می‌دهد؛ هیچ پرداخت، کارت‌خوان یا درخواست بانکی ایجاد نمی‌شود.
- افتتاح شیفت، گردش نقدی و بستن شیفت قبل از تغییر state محلی تأیید می‌شوند.
- صف گیم‌نت فقط ایستگاه سازگار با نوع دستگاه درخواست‌شده را در فهرست نمونه پیشنهاد می‌کند؛ تخصیص دستگاه یا شروع نشست واقعی انجام نمی‌شود.
- تکمیل وظیفه خانه‌داری به‌تنهایی اتاق را آماده فروش اعلام نمی‌کند.

## وضعیت واقعی بررسی خودکار — 2026-11-30

آخرین اجرای CI قابل مشاهده برای commit شاخه، مرحله Setup را با موفقیت گذراند و نتایج زیر را ثبت کرد:

- **Build:** موفق؛ Wayfinder route/action types تولید شدند و Vite build تکمیل شد.
- **Pint و Check:** مراحل قبل از Type Check موفق شدند؛ npm run check:fix و npm run check اجرا شدند.
- **Type Check:** ناموفق، اما خطاهای گزارش‌شده فقط در فایل‌های خارج از محدوده این مأموریت هستند:
  - resources/js/pages/verticals/personal-finance/accounts/index.tsx در خطوط 102، 106 و 344: نام route تعریف نشده است.
  - resources/js/pages/verticals/personal-finance/transactions/index.tsx در خطوط 144، 168، 179، 190 و 552: route تعریف نشده است و یک فراخوانی post روی مقدار void انجام می‌شود.
- در خروجی TypeScript برای صفحات Shared Operations و Business Verticals این مأموریت خطایی گزارش نشد.
- چون Type Check با خطا متوقف شد، اجرای php artisan test و npm run test:frontend:contracts در همین CI به مرحله اجرا نرسیدند. تست Node مستقل نیز روی آخرین commit هنوز نتیجه Passed ثبت‌شده ندارد.
- یک اجرای پیشین Node، پیش از اصلاح matcherهای تست، 29 تست موفق و 5 تست ناموفق گزارش کرد. matcherها اصلاح شده‌اند، اما اجرای مجدد آن‌ها روی نسخه فعلی هنوز لازم است.
- **Security Audit:** آخرین اجرای ثبت‌شده برای commit جاری موفق است.
- بررسی مرورگر واقعی، موبایل، صفحه‌کلید، screen reader و Contrast هنوز انجام نشده است.

### اقدام لازم از مالک/مسئول هسته

مسئول Core باید خطاهای route helper در صفحات Personal Finance و نوع‌بندی فراخوانی router.post را در مسیرهای متعلق به همان workstream اصلاح کند. این فایل‌ها خارج از محدوده مجاز دستیار ۲ هستند و از این شاخه تغییر نمی‌کنند. پس از رفع خطا، CI کامل را دوباره اجرا کنید تا تست‌های PHP و قراردادهای Frontend نیز اجرا شوند.

Pull Request شماره ۵ هنوز Draft است. شاخه ai-shared-operations-ux نسبت به development در حال حاضر عقب‌ماندگی قابل توجهی دارد؛ هیچ merge یا rebase خودکاری انجام نشده و همگام‌سازی/ادغام نیازمند اجازه مالک محصول است.

## کنترل نهایی محدوده این مأموریت

تمام تغییرات PR باید فقط در مسیرهای مجاز Shared Operations، Vertical Experiences، مستندات محصول و تست‌های Frontend باقی بمانند. route، controller، service، مدل، migration، schema، policy، هسته مالی، Tenant/Workspace/Branch، اشتراک، مجوزها، layout، TypeScript مشترک، app entrypoint، CSS سراسری، package manifest، lockfile و CI workflow عمداً تغییر نمی‌کنند.

این QA handoff وضعیت واقعی اجرا را ثبت می‌کند؛ وجود تست یا مستندات به معنی عبور از CI یا تأیید کاربردپذیری دستی نیست.
