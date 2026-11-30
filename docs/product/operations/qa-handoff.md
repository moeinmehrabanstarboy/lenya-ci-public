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
