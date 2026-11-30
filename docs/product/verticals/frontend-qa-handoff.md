# گزارش QA و وضعیت تکمیل UX عمودی‌های Lenya

**شاخه کاری:** `ai-business-ux-completion`  
**دامنه:** فروشگاه، رستوران/کافه، Gaming Center، Hospitality و Personal Finance  
**وضعیت:** اصلاحات Frontend ثبت شده‌اند. آخرین CI کامل قابل مشاهده روی commit `d91e9dc164efaf9a3a914206ac41f49c27756f15` موفق است: ۶۶ تست قرارداد Frontend و ۱۴۸ تست Laravel با ۸۲۶ assertion؛ صفر شکست/skip. Build تولید و ممیزی امنیت وابستگی‌ها نیز موفق‌اند. بازبینی مرورگر واقعی هنوز لازم است.

## وضعیت عملیاتی صفحات

- صفحات کسب‌وکار فروشگاه، رستوران/کافه، گیم‌نت و Hospitality فعلاً Prototype هستند. داده‌ها و تغییر وضعیت‌های آن‌ها محلی و نمونه‌اند؛ تا اتصال Backend، عملیات مالی، موجودی، رزرو، نشست و تسویه واقعی انجام نمی‌شود.
- صفحات گزارش چهار عمودی بازه‌های نمونه مستقل دارند. شاخص مالی بدون ارز و قرارداد محاسباتی معتبر ساخته نمی‌شود؛ خروجی‌هایی که به API سرور وصل نیستند غیرفعال می‌مانند.
- در Personal Finance، داشبورد، حساب‌ها، تراکنش‌ها، بودجه‌ها، اهداف پس‌انداز، تقویم و گزارش‌ها به Backend متصل‌اند؛ تکرارشونده‌ها Prototype محلی باقی می‌مانند.
- Shared Operations Backend از طریق PR شماره ۷ ادغام شده و routeهای عمومی Workspace برای کالا/خدمات، انبار، خرید/دریافت، فروش/POS و صندوق موجودند. این قابلیت عمومی جایگزین APIهای اختصاصی رستوران/گیم‌نت/اقامتگاه نیست؛ این شاخه کد Backend آن را تغییر نمی‌دهد.
- صفحات مشتریان، تأمین‌کنندگان، تنوع کالا، خدمات گیم‌نت و نرخ‌های اقامتگاه نیز در تست‌های قرارداد و مرور دسترس‌پذیری پوشش داده شده‌اند.

## کنترل‌های UX و دسترس‌پذیری

- فیلترهای انتخابی با `aria-pressed` وضعیت فعال خود را منتقل می‌کنند.
- در ۷ صفحه، ۴۴ کنترل native نشانگر فوکوس قابل مشاهده دارند؛ تست قرارداد این پوشش را بررسی می‌کند.
- چهار داشبورد عمودی برای کنترل‌های غیرفعال، توضیح قابل مشاهده و `aria-describedby` دارند؛ کاشی‌های میز رستوران به‌عنوان اطلاعات غیرتعاملی ارائه می‌شوند.
- جست‌وجو و فرم‌ها باید label قابل‌فهم داشته باشند؛ کدها و شناسه‌های لاتین با جهت مستقل خوانده می‌شوند.
- جدول‌های پهن در container اسکرول‌پذیر قرار می‌گیرند و Empty State علت خالی بودن و راه پاک‌کردن فیلتر را نشان می‌دهد.
- گزارش‌های نمونه فقط یک live region کوتاه برای اعلام بازه فعال دارند؛ کل کارت‌ها و نمودارها به‌صورت یکپارچه و پرتکرار برای صفحه‌خوان اعلام نمی‌شوند.
- ناوبری Personal Finance از Inertia Link استفاده می‌کند؛ شاخص‌های پیشرفت نام اختصاصی و معنادار دارند.
- تقویم زنده Personal Finance نخستین روز دارای رویداد را انتخاب می‌کند و فهرست رویدادهای روز را اعلام می‌کند.

## مرزهای رعایت‌شده

این workstream فقط صفحات React عمودی‌ها، کامپوننت اختصاصی Personal Finance، تست‌های Frontend و اسناد UX را تغییر می‌دهد. هیچ Controller، Model، Service، Route، Middleware، Policy، Migration، جدول دیتابیس، فایل تنظیمات ایمیل یا lockfile تغییر نکرده است. تنها تغییر خارج از صفحات و تست‌ها، افزودن تست قراردادی `WorkstreamThree` به اسکریپت `test:frontend:contracts` در `package.json` است. این شاخه به `main` یا `development` merge نشده و آن‌ها را مستقیماً تغییر نداده است؛ ادغام مستقل Shared Operations در PR شماره ۷ انجام شده است.

## دستورات QA

```bash
node --test tests/Frontend/BusinessVerticals/vertical-contract.test.mjs
node --test tests/Frontend/PersonalFinance/contract.test.mjs
node --test tests/Frontend/WorkstreamThree/ux-contract.test.mjs
npm run test:frontend:contracts
npm run types:check
npm run check
npm run build
```

## وضعیت اجرای تست و محدودیت‌ها

- GitHub Actions تست‌ها روی Push به `main` و `development` یا Pull Request اجرا می‌شوند؛ Push مستقیم به شاخه اختصاصی به‌تنهایی trigger نیست.
- Workflow ممیزی امنیتی روی Push به `development` و Pull Request به `development` اجرا می‌شود.
- GitHub Actions tests run شماره ۵۳۳ (`46491074851`) روی commit `d91e9dc164efaf9a3a914206ac41f49c27756f15` موفق است؛ job `ci` بدون شکست کامل شد.
- `composer ci:check` موفق شد: Pint، `npm run check:fix`، `npm run check`، `npm run types:check`، ۱۴۸ تست Laravel با ۸۲۶ assertion و ۶۶ تست قرارداد Frontend؛ صفر شکست و صفر skip.
- ممیزی وابستگی‌های Composer و npm در run شماره ۵۱۴ (`46491074944`) موفق است.
- Build تولید Vite از طریق GitHub Actions با موفقیت کامل شده است (۱۴٫۴۵ ثانیه).
- این محیط clone محلی WAMP و مرورگر پروژه را در اختیار ندارد؛ آزمون بصری واقعی، RTL، responsive، keyboard navigation و کاربردپذیری باید روی clone انجام شوند.

## باقی‌مانده‌های مهم

1. صفحات عمودی کسب‌وکار تا تحویل Backend همچنان Prototype هستند و نباید عملیات واقعی معرفی شوند.
2. تست‌های دسترس‌پذیری و snapshot‌های UI هنوز باید در مرورگر واقعی کنترل شوند.
3. قراردادهای اتصال هر عمودی نیازمند هماهنگی scope، مجوز، state machine، currency، timezone، idempotency و audit با مالکان Core و Operations است.
4. Recurring در Personal Finance برای عملیاتی شدن به طراحی و پیاده‌سازی Backend، زمان‌بندی امن و تست idempotency نیاز دارد.

## هم‌پوشانی workstreamهای Frontend

PR شماره ۵ در شاخه `ai-shared-operations-ux` نیز تعدادی از فایل‌های React عمودی Store / Restaurant / Gaming / Hospitality را تغییر می‌دهد. PR شماره ۱۱ (این شاخه) هم بخشی از همین مسیرها را اصلاح کرده است. هنگام integration باید تغییرات فایل‌های مشترک با diff واقعی و موردی reconcile شوند؛ cherry-pick یا merge کامل یک شاخه روی دیگری بدون بررسی ممکن است تغییرات UX را از بین ببرد. هیچ فایلی در شاخه دستیار دیگر تغییر داده نشده است.
