# گزارش QA و وضعیت تکمیل UX عمودی‌های Lenya

**شاخه کاری:** `ai-business-ux-completion`  
**دامنه:** فروشگاه، رستوران/کافه، Gaming Center، Hospitality و Personal Finance  
**وضعیت:** اصلاحات Frontend و اتصال زنده Store ثبت شده‌اند. CI روی commit `3d2a3bf3d81671a55951e400cebbb1dc42f792b5` موفق است: ۱۵۶ تست Laravel با ۹۶۱ assertion و ۶۹ تست قرارداد Frontend؛ صفر شکست و صفر skip. Build تولید در ۱۶٫۲۰ ثانیه موفق شد. MySQL 8.4 run شماره ۱۳۸ با migration، build و ۲۰ تست عملیات/۵۰ assertion موفق شد؛ ممیزی امنیت وابستگی‌ها run شماره ۵۸۳ نیز موفق است. بازبینی مرورگر واقعی هنوز لازم است.

## وضعیت عملیاتی صفحات

- صفحات live فروشگاه از مسیرهای Workspace-scoped به Shared Operations متصل‌اند: کاتالوگ، انبار، خرید/دریافت، سفارش فروش، POS و طرف‌های تجاری. POS درآمد را در Ledger مشترک ثبت می‌کند و دریافت خرید موجودی را افزایش می‌دهد. پرداخت/بدهی تأمین‌کننده و سند مالی خرید هنوز API ندارد؛ قیمت‌گذاری، بارکد و تنوع نیز پوشش داده نشده‌اند. Prototypeهای قدیمی برای حفظ قراردادهای UX باقی مانده‌اند.
- Restaurant، Gaming و Hospitality همچنان برای گردش واقعی به APIهای تخصصی Backend نیاز دارند؛ صفحات نمونه آن‌ها نباید عملیات واقعی معرفی شوند.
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

### تکمیل‌های اخیر در فرم‌ها و داشبوردها

- تعداد مهمان در فرم رزرو نمونه اقامتگاه به عدد صحیح ۱ تا ۲۰ محدود شده است؛ تغییر/تمدید تاریخ براساس وضعیت مجاز کنترل و پیش از تأیید نهایی دوباره بررسی می‌شود.
- در ۷ صفحهٔ عمودی کسب‌وکار، ۴۴ کنترل native نشانگر فوکوس قابل مشاهده دارند.
- در ۵ صفحهٔ فرم‌محور امور مالی شخصی، ۱۲ کنترل native دیگر نشانگر فوکوس دارند؛ کامپوننت Input مشترک از قبل focus داخلی دارد.
- در داشبوردهای چهار عمودی، دکمه‌های غیرفعال دلیل قابل مشاهده دارند و از طریق `aria-describedby` به توضیح وابستگی Backend متصل‌اند.
- کارت‌های میز در داشبورد رستوران به‌عنوان اطلاعات غیرتعاملی گروه‌بندی شده‌اند، نه دکمه‌های غیرفعال.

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
- GitHub Actions tests run شماره ۵۴۷ (`46491919497`) روی commit `650a485af30a3b2b2893455938af6988bf157f6a` موفق است؛ job `ci` بدون شکست کامل شد.
- `composer ci:check` موفق شد: Pint، `npm run check:fix`، `npm run check`، `npm run types:check`، ۱۴۸ تست Laravel با ۸۲۶ assertion و ۶۷ تست قرارداد Frontend؛ صفر شکست و صفر skip.
- ممیزی وابستگی‌های Composer و npm در run شماره ۵۲۸ (`46491919503`) موفق است.
- Build تولید Vite از طریق GitHub Actions با موفقیت کامل شده است (۱۹٫۰۱ ثانیه).
- این محیط clone محلی WAMP و مرورگر پروژه را در اختیار ندارد؛ آزمون بصری واقعی، RTL، responsive، keyboard navigation و کاربردپذیری باید روی clone انجام شوند.

## باقی‌مانده‌های مهم

1. Restaurant، Gaming و Hospitality تا تحویل APIهای تخصصی همچنان Prototype هستند؛ در Store نیز پرداخت خرید، سند مالی خرید، قیمت‌گذاری و تنوع کالا باقی است.
2. تست‌های دسترس‌پذیری و snapshot‌های UI هنوز باید در مرورگر واقعی کنترل شوند.
3. قراردادهای اتصال هر عمودی نیازمند هماهنگی scope، مجوز، state machine، currency، timezone، idempotency و audit با مالکان Core و Operations است.
4. Recurring در Personal Finance برای عملیاتی شدن به طراحی و پیاده‌سازی Backend، زمان‌بندی امن و تست idempotency نیاز دارد.

## هم‌پوشانی workstreamهای Frontend

PR شماره ۵ در شاخه `ai-shared-operations-ux` نیز تعدادی از فایل‌های React عمودی Store / Restaurant / Gaming / Hospitality را تغییر می‌دهد. PR شماره ۱۱ (این شاخه) هم بخشی از همین مسیرها را اصلاح کرده است. هنگام integration باید تغییرات فایل‌های مشترک با diff واقعی و موردی reconcile شوند؛ cherry-pick یا merge کامل یک شاخه روی دیگری بدون بررسی ممکن است تغییرات UX را از بین ببرد. هیچ فایلی در شاخه دستیار دیگر تغییر داده نشده است.


## اتصال زنده فروشگاه در شاخه دستیار شماره ۲

هفت مسیر فروشگاه به Shared Operations متصل شده‌اند: داشبورد، کاتالوگ، موجودی، خرید، POS، سفارش‌های فروش و طرف‌های تجاری. صفحات اجرایی در resources/js/pages/verticals/store/live/** هستند و Prototypeهای قبلی عمداً حفظ شده‌اند تا قراردادهای موجود حذف نشوند.

تست Feature جدید route mapping، مالک Workspace، عضو فقط‌خواندنی، منع عملیات نوشتن برای عضو و جداسازی Tenant را بررسی می‌کند. تست‌های موجود Shared Operations نیز دریافت خرید، تغییر موجودی، نهایی‌سازی POS، ثبت Ledger و برگشت فروش را در سطح Service پوشش می‌دهند.

محدودیت باقی‌مانده: پرداخت/بدهی خرید و سند مالی خرید در API فعلی وجود ندارد؛ گردش خرید فعلاً دریافت و موجودی را پوشش می‌دهد. Restaurant، Gaming و Hospitality همچنان منتظر APIهای تخصصی هستند.


## پیگیری تکمیلی روی development — ۲۰۲۶/۱۲/۰۱

این بخش وضعیت تغییرات UX ثبت‌شده مستقیم روی شاخه `development` را به گزارش‌های پیشین اضافه می‌کند؛ نتیجه‌های قدیمی‌تر بالا فقط وضعیت همان commitهای تاریخی را توصیف می‌کنند.

### تغییرات UX ثبت‌شده
- گزارش Personal Finance: برچسب نمودار ماهانه اکنون سال را نیز مشخص می‌کند و میله‌های درآمد/هزینه `role="img"` و `aria-label` شامل ماه و مبلغ دارند.
- FinanceShell: برچسب و توضیح کنار ناوبری میان صفحات متصل به دفتر مالی و صفحه‌های Prototype تمایز می‌گذارد؛ متن «اعداد نمونه‌اند» دیگر به صفحات live تعمیم داده نمی‌شود.
- Workspace Branches: درخواست حذف single-flight شده، وضعیت حذف/خطای آن اعلام می‌شود، تأیید درون‌صفحه‌ای به‌درستی به‌صورت group معنادهی شده و حالت بدون نتیجه فیلتر امکان پاک‌کردن جست‌وجو/فیلتر دارد.
- Shared Operations: ارسال Mutationهای POST/PATCH با guard هم‌زمانی مهار می‌شود؛ وضعیت پردازش اعلام و دکمه‌های نوشتن تا پاسخ سرور غیرفعال می‌شوند.
- WorkspaceCard: تمام Business Workspaceها به مسیر واقعی عملیات مشترک دسترسی دارند؛ Store همچنان CTA تخصصی خودش را دارد. برای Restaurant/Gaming/Hospitality لینک تخصصی اختراع نشده است.

### Commitهای UX مرتبط
- `7b6b5735` — دسترس‌پذیری و خوانایی نمودار ماهانه Personal Finance
- `a5014921` — تمایز صفحه‌های live از نمونه در FinanceShell
- `011c79c8` — حذف امن‌تر شعبه و Empty State فیلتر
- `6f8a88c3` — جلوگیری از ارسال دوباره Mutationهای Shared Operations
- `3477b649` — ورودی Workspace به عملیات مشترک کسب‌وکار
- `f946ad7c` — پایدارسازی تست قراردادی branch UX در برابر قالب‌بندی خودکار

### درخواست‌های هماهنگی Backend و Security
- Issue #15: route/props و APIهای دامنه‌ای Restaurant، Gaming، Hospitality، تکمیل Store و recurring؛ در بررسی routeها فقط Store عمودی Workspace-scoped موجود بود و سه عمودی دیگر entry route نداشتند.
- Issue #16: رفع آسیب‌پذیری High در `vite-plus`. در آخرین اجرای بررسی‌شده، تلاش ارتقا به `vite-plus@1.5.1` با peer-resolution conflict در `npm install` متوقف شد؛ تا نصب clean، audit و CI کامل سبز نشده‌اند، رفع آسیب‌پذیری تأییدشده محسوب نمی‌شود.

### وضعیت تست در آخرین بررسی
- اجرای PHP روی commit پیش از تست‌پایدارسازی branch: ۲۰۶ تست Laravel و ۱۳۳۹ assertion موفق شدند.
- یک تست قرارداد UI به علت فرض یک‌خطی بودن attributeهای JSX شکست خورد؛ تست با بررسی مستقل tokenها اصلاح شد.
- اجرای بعدی روی commit `0e7c9bc0` در مرحله Setup به `npm install` و تعارض dependency رسید؛ بنابراین آن اجرا به Build/TypeScript/Frontend contracts نرسید. تست‌های UX پس از اصلاح تست branch هنوز در یک اجرای clean و موفق تأیید نشده‌اند.
- ممیزی Security وابستگی‌ها نیز تا حل Issue #16 سبز نیست.
- هیچ مرورگر محلی/WAMP در این محیط در دسترس نبود؛ QA بصری RTL، responsive، keyboard و screen reader همچنان باید در clone محلی اجرا شود.

**یادآوری وضعیت محصول:** صفحات live Store و هفت صفحه اصلی Personal Finance به Backend متصل‌اند؛ recurring و صفحات Restaurant/Gaming/Hospitality هنوز Prototype هستند. Shared Operations نیز عملیات پایه مشترک را فراهم می‌کند، نه workflow کامل عمودی‌های تخصصی.

## تکمیل‌های UX بعدی روی development — ۲۰۲۶/۱۲/۰۱

### Workspace و عملیات زنده
- مدیریت شعب: حذف شعبه با single-flight guard، وضعیت در حال حذف/خطای قابل اعلام، شمارش نتایج جست‌وجو به‌صورت live و دکمه پاک‌کردن فیلترها در Empty State.
- اعضای Workspace: تغییر نقش/وضعیت با تأیید صریح؛ تغییر نقش به مدیر توضیح می‌دهد که دسترسی مدیریتی اعطا می‌شود، غیرفعال‌سازی توضیح می‌دهد که دسترسی قطع خواهد شد. تغییرات، حذف عضویت و لغو دعوت با قفل هم‌زمانی و بازخورد موفقیت/خطا کنترل می‌شوند.
- WorkspaceCard: فضای شخصی به صفحه واقعی /personal-finance هدایت می‌شود؛ حساب‌های مالی Workspace برای کارت کسب‌وکار حفظ شده است.
- بودجه Workspace: تاریخ پیش‌فرض شروع/پایان از تقویم محلی مرورگر ساخته می‌شود تا تفاوت UTC با منطقه زمانی کاربر تاریخ را جابه‌جا نکند.
- Shared Operations live: موفقیت mutationهای جانبی دیگر draft فرم‌های دیگر را پاک نمی‌کند؛ فقط submit فرم ایجاد draft خودش را پس از پاسخ موفق reset می‌کند.
- Shared Operations live: خطاهای Validation با role=alert و aria-live=assertive، وضعیت پردازش/موفقیت با status و aria-live=polite اعلام می‌شوند؛ لینک‌های ناوبری نشانگر فوکوس آشکار دارند.
- Personal Finance dashboard: شاخص‌های درآمد/هزینه/خالص، موجودی حساب، مصرف/سقف بودجه و مبلغ تراکنش با رقم فارسی و جداکننده هزارگان نمایش داده می‌شوند؛ بخش صحیح با BigInt قالب‌بندی می‌شود تا دقت مبالغ بزرگ از دست نرود.
- نمودار روند ماهانه Personal Finance سال را در برچسب نشان می‌دهد و میله‌های درآمد/هزینه برچسب دسترس‌پذیر شامل ماه و مبلغ دارند.
- FinanceShell بین صفحه‌های Live متصل به دفترکل و Prototype تکرارشونده‌ها پیام متناسب نشان می‌دهد؛ متن نمونه به صفحات Live نسبت داده نمی‌شود.

### Commitهای UX مرتبط
- 011c79c8 — حذف شعبه، قفل درخواست و حالت فیلتر خالی
- 139027e7 — حفظ پیش‌نویس‌ها در عملیات جانبی
- 0e7c9bc0 — هدایت فضای شخصی به Personal Finance
- 0fea7421 — تاریخ محلی برای فرم بودجه Workspace
- 406f9b24 — قالب‌بندی دقیق و فارسی مبالغ داشبورد شخصی
- a19a5f4a — تأیید و قفل تغییرات دسترسی اعضای Workspace
- 0f3fc340 — اعلان دسترس‌پذیر خطا در عملیات زنده و فوکوس ناوبری

### وضعیت QA و محدودیت
- تست‌های قراردادی برای تغییرات Branches، Members، WorkspaceCard، بودجه Workspace، Personal Finance dashboard و Shared Operations به پوشه‌های Frontend مربوطه افزوده شده‌اند.
- اجرای Clean CI هنوز سبز تأیید نشده است. در آخرین اجراهای بررسی‌شده، setup با ERESOLVE متوقف شد: package manifest نسخه vite-plus@1.5.1 می‌خواهد ولی lockfile نسخه 1.4.0 و graph ناسازگار Vitest را resolve می‌کند. Workflow ممیزی نیز هنوز advisory سطح High را گزارش می‌کند.
- Workflow بازسازی lockfile و اجرای مجدد tests/security در شاخه development توسط مالک Security در جریان است؛ تا زمان موفقیت clean install، Build، TypeScript، frontend contract tests و audit، ادعای CI سبز یا رفع آسیب‌پذیری نمی‌شود.
- بررسی بصری واقعی RTL، Responsive، keyboard و screen reader همچنان نیازمند مرورگر روی clone محلی است؛ این محیط به clone محلی WAMP/مرورگر پروژه دسترسی نداشت.

## وضعیت جدید Restaurant Backend و مسیر تحویل UI — ۲۰۲۶/۱۲/۰۱

### API موجود روی development
- Routeهای Workspace/Branch-scoped در `routes/restaurant.php` با GET داده‌های JSON و mutationهای ایجاد دسته منو، قلم منو، سالن، میز، سفارش و transition وضعیت سفارش اضافه شده‌اند.
- پاسخ GET شامل workspace/currency، شعبه، دسته‌ها و اقلام منو، سالن‌ها، میزها و سفارش‌های branch جاری با اقلام آن‌هاست.
- سرویس دامنه Tenant، Workspace، نوع سازمان restaurant/cafe، Branch فعال، عضویت و entitlement را بررسی می‌کند؛ write به owner/manager فعال محدود است.
- ایجاد سفارش idempotency دارد؛ transition وضعیت سفارش expected_revision و expected_status می‌خواهد و لغو بدون reason پذیرفته نمی‌شود.
- Feature Testهای Restaurant سناریوی ایجاد منو/میز/سفارش، retry idempotent، transition revision، cancellation reason و رد دسترسی member/branch خارجی را پوشش می‌دهند.

### وضعیت Frontend و مانع قابل‌حل
- این API هنوز به صفحه UI وصل نیست، چون route فعلی `GET .../restaurant/data` پاسخ JSON می‌دهد و route Inertia برای render صفحه Restaurant در Workspace/Branch وجود ندارد.
- CTA ورود به Restaurant در WorkspaceCard اضافه نشده است؛ نباید کاربر را به endpoint JSON هدایت کرد.
- دستیار شماره ۱ در Issue #15 درخواست route ورودی Workspace-level، route صفحه Inertia، props شعبه‌های مجاز/branch فعال و تست authorization را دریافت کرده است.
- تا تحویل route و props، صفحه‌های `resources/js/pages/verticals/restaurant/**` Prototype باقی می‌مانند. منو/سالن/سفارش/transition فعلی قابلیت اتصال دارند؛ رزرو، KDS بلادرنگ، modifier، وضعیت مستقل میز و تسویه هنوز API کامل ندارند.

### طرح Frontend بعد از تحویل Route
- ایجاد یک صفحه live branch-scoped با داده اولیه از props معتبر سرور و branch selector محدود به شعب فعال همان Workspace.
- نمایش منو/سالن/میزها/سفارش‌های واقعی از GET data.
- استفاده از Inertia router برای create menu category/item, dining area/table, order و transition.
- ارسال idempotency key برای ایجاد سفارش و transition، revision/status جاری برای انتقال وضعیت؛ مدیریت 409 با refresh داده و پیام تعارض.
- اعلام موفقیت فقط بعد از پاسخ سرور؛ فرم‌های loading/validation/error/empty جداگانه.
- عدم محاسبه totals/settlement در Client تا قرارداد مالی و Ledger مشترک آماده شود.
