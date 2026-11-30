# QA Handoff — Core Personal Finance

## مسیرها
- resources/js/pages/personal-finance/index.tsx
- resources/js/components/personal-finance/PersonalFinanceDemo.tsx
- docs/product/personal-finance/core-ux-handoff.md
- tests/Frontend/PersonalFinance/contract.test.mjs

## جریان‌های پوشش داده‌شده
- ناوبری میان هشت حوزه مالی در یک تجربه RTL واکنش‌گرا.
- جست‌وجوی تراکنش با شرح، دسته، حساب و شناسه.
- فیلتر درآمد، هزینه و انتقال.
- نمایش وضعیت قطعی، در انتظار و برگشت‌خورده.
- ورود اطلاعات نمونه با فیلدهای نوع، مقدار، تاریخ، شرح، دسته و حساب.
- مرور حساب‌ها، بودجه، هدف‌های پس‌انداز، قواعد دوره‌ای، تقویم و گزارش نمونه.

## محدودیت‌ها
- تمام داده‌ها نمونه‌اند و صفحه هیچ عملیات مالی واقعی یا ذخیره‌سازی دائمی انجام نمی‌دهد.
- route فعلی /personal-finance در Backend هنوز تعریف نشده؛ برای مشاهده در مرورگر نیاز به اتصال شاخه development است.
- تست‌های Node فقط قرارداد فایل‌ها و عدم وجود API/storage را بررسی می‌کنند.
- اجرای npm scripts و تست بصری باید در checkout محلی انجام شود.

## آخرین وضعیت CI
- GitHub Actions workflow tests، run شماره 144 روی commit 6a27dd273b17b6f772b5b34a3345d2bb054b5cee: موفق.
- در این اجرا npm run build، npm run check، npm run types:check و npm run test:frontend:contracts در زنجیره Composer اجرا شدند؛ تست قرارداد PersonalFinance نیز موفق بود.
- Security audit، run شماره 125 روی همین commit: موفق.
- تست‌های بصری و کاربردپذیری در مرورگر واقعی هنوز دستی باقی مانده‌اند.
