# خط مبنای عملکرد Lenya — 2026-12-16

## دامنه و اعتبار اندازه‌گیری
- شاخه: `development`
- Commit مبنا هنگام برداشت: `e83adac55c9f29788949b6dc11d39f3e59a690e9`
- روش: خواندن کامل Git tree شاخه و تحلیل فایل‌های route، پیکربندی Laravel، Vite، فایل نمونه محیط و ساختار تست‌ها.
- این گزارش «ممیزی ایستا و موجودی مخزن» است؛ **بنچمارک زمان اجرا نیست**. هیچ درخواست بار یا ترافیک آزمایشی به محیط واقعی ارسال نشده است.

## موجودی کل مخزن

| شاخص | مقدار |
|---|---:|
| فایل‌های tracked (blob) | 1,583 |
| حجم کل محتوای tracked | 25,550,334 bytes (24.37 MiB) |
| فایل‌های PHP | 990 |
| فایل‌های TSX | 238 |
| صفحات React در `resources/js/pages` | 131 |
| فایل‌های JS/TS/TSX زیر `resources/js` | 263 |
| فایل‌های CSS زیر `resources/css` | 12 |
| Controllerها | 100 |
| Modelها | 92 |
| Migrationها | 216 |
| فایل‌های تست زیر `tests/` | 261 |
| فایل‌های route | 29 |
| محل‌های تعریف Route در کد منبع | 552 |
| GitHub Actions workflowها | 28 |
| وابستگی‌های npm: runtime / dev | 34 / 5 |
| وابستگی‌های Composer: runtime / dev | 9 / 9 |

**دقت شمارش routeها:** عدد 552 تعداد محل‌های تعریف route در فایل‌های منبع است، نه تعداد قطعی routeهای resolveشده توسط Laravel. حلقه‌ها و routeهای تولیدشده در زمان اجرا می‌توانند تعداد نهایی `php artisan route:list` را بیشتر کنند.

## توزیع حجم فایل‌های tracked

| مسیر | تعداد فایل | حجم |
|---|---:|---:|
| `docs/` | 166 | 7,640,196 bytes |
| `resources/` | 296 | 5,796,893 bytes |
| `app/` | 487 | 5,332,850 bytes |
| `tests/` | 261 | 3,436,490 bytes |
| `database/` | 222 | 949,392 bytes |
| `review-snapshots/` | 18 | 834,101 bytes |
| `public/` | 8 | 287,657 bytes |

حجم Git repository شامل مستندات، تست‌ها، تصاویر مرجع و فایل‌های lock است؛ بنابراین **24.37 MiB حجم دانلود اپلیکیشن برای کاربر نیست**.

## فایل‌ها و ماژول‌های بزرگ قابل بررسی

بزرگ‌ترین فایل‌های رابط کاربری از نظر اندازه سورس:

| فایل | اندازه |
|---|---:|
| `resources/js/components/workspaces/operations/operations-live-page.tsx` | 325,792 bytes |
| `resources/js/pages/workspaces/manufacturing/index.tsx` | 303,895 bytes |
| `resources/js/pages/verticals/restaurant/live/index.tsx` | 303,427 bytes |
| `resources/js/pages/workspaces/projects/show.tsx` | 282,613 bytes |
| `resources/js/pages/verticals/gaming/live/index.tsx` | 266,205 bytes |
| `resources/js/pages/verticals/hospitality/live/index.tsx` | 215,448 bytes |

این مقادیر اندازه فایل TSX خام هستند و **اندازه chunk نهایی یا حجم انتقالی مرورگر نیستند**. باید پس از build و بررسی manifest/chunk graph مشخص شود کدام قسمت‌ها در بار اولیه وارد می‌شوند.

## فایل‌های قابل ارائه به کاربر
- کل فایل‌های tracked در `public/`: 287,657 bytes.
- تصویر `public/images/lenya-ai-experience-reference.webp`: 274,366 bytes؛ حدود 95.4٪ حجم فعلی `public/`.
- فونت `resources/fonts/Yekan.ttf`: 51,652 bytes.
- در Git tree این commit فایل `public/build/manifest.json` یا خروجی build وجود ندارد؛ build output در این برداشت اندازه‌گیری نشده است.
- فایل Service Worker یا Web App Manifest در tree پیدا نشد.
- فایل `public/.htaccess` قوانین rewrite دارد؛ در آن تنظیم فشرده‌سازی Brotli/Gzip یا cache headers مشاهده نشد. پیکربندی CDN یا reverse proxy خارج از مخزن قابل مشاهده نیست.

## یافته‌های پیکربندی که باید در محیط مقصد تأیید شوند
در `.env.example` فعلی:
- `CACHE_STORE=database`
- `SESSION_DRIVER=database`
- `QUEUE_CONNECTION=database`

این‌ها مقادیر نمونه‌اند، نه اثبات تنظیمات سرور Production. در `config/cache.php` نیز driver پیش‌فرض cache برابر database است، مگر محیط مقصد آن را override کند.

فایل `resources/views/app.blade.php` ورودی CSS و JS برنامه و مؤلفه صفحه جاری را به Vite می‌دهد. در `resources/js/app.tsx`، `AssistantShell` از layout پیش‌فرض فراخوانی می‌شود و آن ماژول در حال حاضر `AssistantFloatingPanel` را با import ایستا وارد می‌کند؛ این یک نامزد بررسی برای code splitting است، اما مقدار صرفه‌جویی فقط با bundle analysis قابل اثبات است.

میان‌افزار `app/Http/Middleware/HandleInertiaRequests.php` اطلاعات Tenant، Workspace، عضویت‌ها، دسترسی‌ها و subscription را به props مشترک اضافه می‌کند و چند کوئری در آن انجام می‌شود. بدون ثبت QueryExecuted و اندازه‌گیری درخواست واقعی، این مشاهده به‌تنهایی اثبات کندی نیست.

## وضعیت ابزارهای تست موجود
- `scripts/benchmark-wamp-ai.ps1` سخت‌افزار و latency تولید مدل Ollama محلی را اندازه می‌گیرد؛ ابزار بنچمارک صفحات وب Lenya نیست.
- `tests/Load/Ai/` بارگذاری API دستیار AI را پوشش می‌دهد. اجرای واقعی آن به staging مجزا، کاربران آزمایشی و allowlist صریح محدود شده است. این آزمون در این مأموریت اجرا نشده است.
- آزمون‌های Browser فعلی سناریوهای Assistant 4، Settings و FAKAP را پوشش می‌دهند؛ گزارش Core Web Vitals یا بنچمارک جامع همه صفحات از آن‌ها استخراج نشده است.

## اندازه‌گیری‌های زمان اجرا — هنوز ثبت نشده

| شاخص | وضعیت | علت |
|---|---|---|
| حجم build نهایی JS/CSS | ثبت نشده | خروجی `npm run build` برای commit مبنا در این محیط در دسترس نبود |
| حجم اولیه و مجموع transfer، gzip و Brotli | ثبت نشده | نیازمند build و تحلیل chunkهاست |
| TTFB و زمان پاسخ صفحات/API | ثبت نشده | محیط WAMP کاربر `127.0.0.1:8000` از محیط این برداشت قابل دسترسی نیست و URL محیط عملیاتی ارائه نشده است |
| P50 / P95 / P99 درخواست‌ها | ثبت نشده | نیازمند اجرای درخواست‌های تکراری به محیط هدف است |
| تعداد و زمان مجموع SQL query به تفکیک صفحه | ثبت نشده | نیازمند instrumentation امن `DB::listen` یا APM روی برنامه در حال اجراست |
| LCP / INP / CLS | ثبت نشده | نیازمند اجرای مرورگر روی build و دادهٔ واقعی صفحه است |
| ظرفیت هم‌زمانی و نرخ خطا | ثبت نشده | نیازمند آزمون مرحله‌ای روی staging مجاز و مانیتورینگ سرور است |

اعداد زمان اجرا عمداً خالی گذاشته شده‌اند؛ از اندازه سورس یا وضعیت CI نمی‌توان latency یا Core Web Vitals را استنتاج کرد.

## اقدام بعدی برای تکمیل Baseline واقعی
1. `php artisan route:list --json` برای تعداد واقعی routeهای resolveشده.
2. `npm ci` و `npm run build`، سپس اندازه هر فایل در `public/build/assets` و مجموع gzip/Brotli.
3. ثبت درخواست‌های سرد و گرم برای `/up`، `/login`، `/dashboard` و صفحات اصلی هر vertical؛ صفحات محافظت‌شده با session معتبر و بدون ثبت cookie یا secret در گزارش.
4. ثبت تعداد query، زمان مجموع و slow queryها به تفکیک درخواست با instrumentation فقط محلی/محافظت‌شده.
5. اجرای Lighthouse/Performance trace برای viewport موبایل و دسکتاپ و ثبت LCP/INP/CLS.
6. اجرای آزمون بار محدود فقط روی staging جداگانه، پس از بررسی ظرفیت و مجوز؛ نه روی Production.

تا اجرای موارد بالا، این سند خط مبنای ایستای مخزن و فهرست صریح داده‌های runtime مفقود است.
