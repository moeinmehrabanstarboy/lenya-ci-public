# گزارش QA و وضعیت اتصال — Personal Finance

## وضعیت فعلی صفحات

| صفحه | وضعیت اتصال | رفتار اصلی |
|---|---|---|
| داشبورد | متصل به Backend | خلاصه دفترکل، حساب‌ها و بودجه‌های فضای شخصی |
| حساب‌ها | متصل به Backend | ایجاد، ویرایش و تغییر وضعیت حساب |
| تراکنش‌ها | متصل به Backend | ثبت درآمد، هزینه و انتقال، فیلتر و برگشت تراکنش |
| بودجه‌ها | متصل به Backend | ایجاد، آرشیو و محاسبه مصرف از دفترکل |
| اهداف پس‌انداز | متصل به Backend | اتصال به حساب، نمایش مانده واقعی و آرشیو هدف |
| تقویم مالی | متصل به Backend | رویدادهای دفترکل، موعد هدف و بازه بودجه |
| گزارش‌ها | متصل به Backend | بازه زمانی، تفکیک ارز، روند و خروجی CSV |
| تکرارشونده‌ها | Backend API آماده؛ UI همچنان Prototype | Rule، preview موعد، ویرایش، مکث/ادامه/لغو و ثبت reviewed/skipped؛ بدون اجرای خودکار Ledger |

صفحات متصل باید برچسب «متصل به دفتر مالی» داشته باشند. صفحه تکرارشونده‌ها باید به‌وضوح «نمونه نمایشی» بماند تا هیچ قاعده دوره‌ای یا پرداختی عملیاتی فرض نشود.

## کنترل‌های UX و دسترس‌پذیری

- ناوبری درون امور مالی شخصی با `Link` از Inertia انجام می‌شود تا صفحه‌ها بدون بارگذاری کامل جابه‌جا شوند.
- ۱۲ کنترل native در صفحات حساب، تراکنش، بودجه، هدف و تکرارشونده‌ها focus قابل مشاهده برای صفحه‌کلید دارند؛ ورودی‌های کامپوننت مشترک نیز focus داخلی دارند.
- شاخص‌های پیشرفت نام دسترس‌پذیر و وابسته به بودجه، هدف یا دسته مربوط دارند.
- تقویم با نخستین روز دارای رویداد باز می‌شود و تغییر فهرست رویدادها را برای فناوری‌های کمکی اعلام می‌کند.
- مبالغ هر ارز جدا نمایش داده می‌شوند؛ UI ارزهای متفاوت را با هم جمع نمی‌کند.
- فرم‌های زنده وضعیت پردازش و خطاهای اعتبارسنجی Backend را نمایش می‌دهند.
- هیچ عملیات موفقی بدون پاسخ موفق Backend اعلام نمی‌شود؛ نمونه‌های تکرارشونده فقط state محلی صفحه را تغییر می‌دهند.
- مرور خواندنی کد Backend: کنترلرها فضای `personal` همان Tenant فعال را resolve می‌کنند؛ `FinancialAccountAuthorization` عضویت فعال و نقش owner/manager را بررسی می‌کند؛ مدل‌های مالی Tenant Scope دارند و سرویس‌های مالی گزارش، حساب‌ها، بودجه، تراکنش و هدف را به Workspace شناخته‌شده محدود می‌کنند.

## مرز تغییرات این شاخه

این workstream فقط صفحات React، کیت UI، تست‌های Frontend و مستندات Personal Finance را تغییر می‌دهد. Route، Controller، Model، Service، Middleware، Policy، Migration و داده‌های دیتابیس در این شاخه دست‌کاری نمی‌شوند.

## دستورات QA

```bash
node --test tests/Frontend/PersonalFinance/contract.test.mjs
node --test tests/Frontend/WorkstreamThree/ux-contract.test.mjs
npm run types:check
npm run check
npm run build
```

## وضعیت اجرای تست

- تست‌های Feature مربوط به حساب، تراکنش، بودجه، هدف، تقویم و گزارش در مخزن موجودند؛ این شاخه آن‌ها را تغییر نداده است.
- GitHub Actions روی مبنای `development` در commit پیش از این workstream موفق بود؛ Workflow تست برای Push به شاخه اختصاصی trigger نمی‌شود و با Pull Request اجرا خواهد شد.
- GitHub Actions tests run شماره ۵۴۷ (`46491919497`) روی commit `650a485af30a3b2b2893455938af6988bf157f6a` موفق است: ۶۷ تست قرارداد Frontend و ۱۴۸ تست Laravel با ۸۲۶ assertion؛ صفر شکست و صفر skip.
- ممیزی امنیتی run شماره ۵۲۸ (`46491919503`) موفق است و Build تولید Vite در CI موفق شد (۱۹٫۰۱ ثانیه).
- بازبینی واقعی در مرورگر، RTL در اندازه‌های مختلف، صفحه‌کلید و آزمون کاربردپذیری هنوز باید دستی انجام شود؛ محیط اجرای این کار clone محلی WAMP و مرورگر نداشت.

## موارد باقی‌مانده

1. صفحه تکرارشونده‌ها در Frontend هنوز Prototype است؛ Backend branch ai-business-modules اکنون قرارداد Rule/preview/update/status/review را دارد. تا اتصال و بررسی مستقل UI، صفحه نباید به‌عنوان تجربه کامل عملیاتی معرفی شود. اجرای Scheduler، پرداخت و ثبت خودکار Ledger در این نسخه وجود ندارد.
2. سیاست timezone، منطقه جغرافیایی و تقویم مورد استفاده باید در سطح محصول نهایی شود.
3. اتصال بانکی، import، پرداخت قبض، اعلان‌های واقعی، دسته‌بندی هوشمند، بدهی/طلب و دارایی‌های غیرنقدی خارج از این تحویل‌اند.


## شواهد CI شاخه مشترک در آخرین بررسی

- CI روی commit `3d2a3bf3d81671a55951e400cebbb1dc42f792b5` موفق است: ۱۵۶ تست Laravel با ۹۶۱ assertion و ۶۹ تست قرارداد Frontend؛ صفر شکست و صفر skip.
- Build تولید موفق است؛ ممیزی امنیت وابستگی‌ها run شماره ۵۸۳ موفق است.
- این نتیجه، وضعیت Prototype بودن صفحه تکرارشونده‌ها را تغییر نمی‌دهد؛ اجرای زمان‌بندی‌شده و idempotency همچنان وابستگی Backend است.


## قرارداد فعلی Backend تکرارشونده‌ها — ۲۰۲۶/۱۲/۰۱

این بخش فقط وضعیت توسعه Backend در شاخه ai-business-modules را ثبت می‌کند؛ هیچ تست یا ممیزی تازه‌ای در این workstream اجرا نشده است.

- GET /personal-finance/recurring: داده قواعد، موعدها، تاریخچه، حساب‌ها، دسته‌ها و timezone پیش‌فرض Workspace شخصی.
- POST /personal-finance/recurring: ایجاد Rule.
- PUT /personal-finance/recurring/{rule}: ویرایش Rule با expected_revision و idempotency_key؛ تاریخ شروع پس از ثبت occurrence قابل تغییر نیست.
- GET /personal-finance/recurring/{rule}/preview: پیش‌نمایش موعد بعدی و موعد پس از آن.
- PATCH /personal-finance/recurring/{rule}/status: pause/resume/cancel.
- POST /personal-finance/recurring/{rule}/occurrences: ثبت دستی reviewed یا skipped و جلو بردن موعد بعدی.
- تناوب‌های weekly، biweekly، monthly و yearly به‌صورت date-based و timezone-aware محاسبه می‌شوند؛ اجرای ساعت‌محور و DST مربوط به scheduler در این نسخه وجود ندارد.
- هیچ Scheduler، پرداخت، انتقال وجه یا Ledger posting خودکار در کار نیست؛ این ماژول فقط یادآور/پیش‌نویس دستی است.
- UI هنوز نیازمند اتصال به routeها و نمایش خطا/تعارض/وضعیت واقعی Backend توسط workstream Frontend است.
