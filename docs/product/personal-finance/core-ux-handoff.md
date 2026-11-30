# Core Personal Finance — Frontend Handoff

## پیاده‌سازی حاضر
- Inertia entrypoint: resources/js/pages/personal-finance/index.tsx
- تجربه مستقل: resources/js/components/personal-finance/PersonalFinanceDemo.tsx
- یک صفحه با هشت بخش داخلی: نمای کلی، حساب‌ها، تراکنش‌ها، بودجه‌ها، اهداف پس‌انداز، قواعد تکرارشونده، تقویم مالی و گزارش‌ها.
- جست‌وجوی تراکنش، فیلتر نوع، نمایش وضعیت‌های قطعی/در انتظار/برگشت‌خورده، فرم ورود اطلاعات نمونه و تقویم انتخاب روز در state محلی ارائه شده‌اند.

## مرز داده و ایمنی
- همه نام‌ها، مانده‌ها، مبلغ‌ها، دسته‌ها و رویدادها نمونه و غیرواقعی‌اند.
- هیچ API، پرداخت، انتقال، ledger mutation، ذخیره دائمی یا local/session storage اجرا نمی‌شود.
- عملیات ثبت حساب، تراکنش، بودجه، هدف و اجرای recurrence تا وجود قرارداد Backend غیرفعال‌اند.
- ارز و timezone در صفحه فرض نشده‌اند؛ مبالغ فقط به‌عنوان عدد نمونه نشان داده می‌شوند.
- داده فرم فقط برای نمایش UX در حافظه صفحه است و هیچ نتیجه موفقیت یا ذخیره‌شدن ادعا نمی‌شود.

## نیاز Backend پیش از اتصال واقعی
1. Route محافظت‌شده GET /personal-finance که صفحه Inertia personal-finance/index را رندر کند و entitlement مالی شخصی را سمت سرور بررسی کند.
2. قرارداد personal financial accounts و منبع حقیقت balance (ledger-derived یا snapshot reconciled).
3. Transaction contract برای income/expense/transfer، Decimal، currency، effective date، category، source/destination account، status، idempotency key و audit.
4. Budget contract با دوره، timezone، دسته و روش محاسبه مصرف.
5. Savings goal contract با هدف، مشارکت‌ها، موعد و ارز.
6. Recurring rule contract با cadence، next occurrence، pause/cancel، جلوگیری از اجرای تکراری و audit.
7. Calendar/reminder read contract با timezone و DST.
8. Reports contract با بازه، grouping، currency و محدودیت حجم query.

## پیشنهاد مسیر توسعه بعدی
بعد از تأیید مالک Backend، هشت بخش داخلی را می‌توان به routeهای مجزا یا داده Inertia واحد متصل کرد. هیچ‌یک از این endpointها در این شاخه ساخته نشده است.
