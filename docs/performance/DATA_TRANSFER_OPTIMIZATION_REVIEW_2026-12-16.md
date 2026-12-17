# بررسی راهکارهای انتقال سریع‌تر داده در Lenya

**تاریخ بررسی:** 2026-12-16  
**شاخه بررسی‌شده:** `development`  
**Commit مبنا:** `bb76ade874a4b9d08e62ba0cee5b72af07856ae3`  
**main هنگام بررسی:** `6f878f5185a94fc7e0757593202f8948fccdd7bd` — بدون تغییر  
**نوع کار:** ممیزی فنی و پیشنهاد معماری؛ هیچ کد اجرایی یا تنظیم عملیاتی تغییر نکرده است.

## جمع‌بندی اجرایی

راه بهتر و سریع‌تر وجود دارد؛ اما برای Lenya، اولویت با **کم‌کردن داده‌های غیرضروری، محاسبه‌نکردن داده‌های استفاده‌نشده، جلوگیری از ارسال دوبارهٔ داده‌های ثابت و کش کنترل‌شده** است. تغییر پروتکل یا ساخت Codec اختصاصی در این مرحله بازده اثبات‌شده‌ای ندارد.

ترتیب پیشنهادی:

1. بازطراحی shared props در Inertia با Lazy/Optional/Deferred/Once و تفکیک propهای بزرگ.
2. Partial reload برای به‌روزرسانی فقط دادهٔ تغییرکرده.
3. کش context محاسبه‌شدهٔ کاربر/tenant با کلید و invalidation امن؛ Redis فقط پس از تأیید محیط مقصد.
4. Brotli/Gzip و HTTP caching درست برای assetها و پاسخ‌های مناسب.
5. Lazy-load کردن قابلیت‌های سنگین فرانت‌اند، به‌خصوص پنل دستیار.
6. ارسال رویداد برای وضعیت کارهای زمان‌بر به‌جای polling مکرر، فقط در صورت وجود polling واقعی.
7. HTTP/2 یا HTTP/3 در لایهٔ میزبانی/CDN، پس از اندازه‌گیری در محیط واقعی.

هیچ درصد صرفه‌جویی یا زمان پاسخ ساختگی گزارش نمی‌شود؛ اندازه‌گیری runtime هنوز انجام نشده است.

## شواهد مستقیم از مخزن

### 1. Inertia و داده‌های مشترک

نسخه‌های lock‌شده:
- `@inertiajs/react`: `3.11.0`
- `@inertiajs/core`: `3.11.0`
- `inertiajs/inertia-laravel`: `v3.8.0`

در `app/Http/Middleware/HandleInertiaRequests.php`، متد `share()` پیش از برگرداندن props، این داده‌ها را آماده می‌کند:
- فهرست Tenantها؛
- Personal Workspace؛
- فضاهای کاری، سازمان، شمار شعب و وضعیت آرشیو؛
- Snapshot اشتراک، quotaها و featureها؛
- نقش‌های عضویت شعب و نام مالک Workspaceها؛
- محاسبه تعداد زیادی از capability/permission flagها برای هر Workspace؛
- انتقال‌های مالکیت در انتظار.

این مسیر چندین کوئری و پردازش collection دارد. داده‌های بالا در یک prop سطح‌بالای `tenancy` قرار گرفته‌اند. در نتیجه، تفکیک granular داده‌ها برای reload انتخابی دشوارتر می‌شود. در حال حاضر `auth.user` نیز به شکل خود مدل User به shared props داده می‌شود؛ projection صریح فیلدهای موردنیاز می‌تواند حجم و سطح دادهٔ منتشرشده به مرورگر را محدود کند.

**نتیجه:** بزرگ‌ترین فرصت شناخته‌شده در سطح برنامه، تبدیل محاسبهٔ eager این context به ارزیابی lazy و تفکیک داده‌های واقعاً عمومیِ layout از داده‌های مختص صفحه است. صرفاً قرار دادن یک closure دور متغیری که قبلاً محاسبه شده کافی نیست؛ خود query و ساخت collection باید داخل callback lazy/deferred قرار گیرد.

### 2. چرخهٔ انتقال Import/Export

در `routes/api.php` و `app/Http/Controllers/Api/V1/PublicApiController.php`:
- ساخت Import و Export پاسخ `202 Accepted` و `status_url` می‌دهد؛
- Import مسیر preview و mapping دارد؛
- تأیید Import وضعیت `queued` برمی‌گرداند؛
- Export مسیر status و download جداگانه دارد؛
- Download با `Cache-Control: private, no-store` ارسال می‌شود؛
- فایل ورودی فعلی حداکثر 10 MiB است.

این تفکیک lifecycle برای کارهای طولانی مفید است. اگر UI برای پیگیری وضعیت، مرتب status endpoint را poll کند، می‌توان پس از بررسی رفتار واقعی فرانت‌اند، SSE یک‌طرفه یا Laravel Broadcasting/WebSocket را برای اعلان تغییر وضعیت سنجید. لازم نیست فایل یا دادهٔ نهایی از WebSocket عبور کند؛ فایل همچنان از مسیر download مجاز دریافت شود.

### 3. فشرده‌سازی و cache سرور

- `public/.htaccess` در مخزن قوانین rewrite دارد؛ در آن تنظیم صریح Brotli/Gzip یا Cache-Control دیده نمی‌شود.
- این موضوع ثابت نمی‌کند Apache، reverse proxy یا CDN محیط عملیاتی فشرده‌سازی ندارد؛ تنظیمات بیرون از مخزن باید روی دستگاه مقصد بررسی شود.
- `config/cache.php` و `.env.example` مقدار پیش‌فرض `CACHE_STORE=database` دارند.
- `.env.example` همچنین `QUEUE_CONNECTION=database`، `SESSION_DRIVER=database` و `BROADCAST_CONNECTION=log` دارد. این‌ها فقط مقادیر نمونه‌اند، نه اثبات تنظیم runtime.
- Redis در config پشتیبانی شده ولی از این فایل‌ها نمی‌توان فعال بودن Redis در WAMP یا Production را نتیجه گرفت.

### 4. حجم JavaScript اولیه

در `resources/js/components/ai/assistant-host.tsx`، پنل `AssistantFloatingPanel` با import ایستا وارد می‌شود، درحالی‌که Launcher تا زمان کلیک پنل را نمایش نمی‌دهد. این یک نامزد روشن برای dynamic import/React lazy loading است تا وابستگی‌های پنل فقط هنگام بازشدن دریافت شوند. مقدار صرفه‌جویی باید با build واقعی اندازه‌گیری شود.

نکته: پکیج `@laravel/multiplex` که در lockfile هست، ابزار TUI برای اجرای هم‌زمان چند command در ترمینال است؛ پروتکل یا وسیلهٔ multiplex کردن درخواست‌های شبکه نیست و راهکار انتقال داده محسوب نمی‌شود.

## راهکارهای پیشنهادی و محدودیت هرکدام

### اولویت A — Inertia Lazy/Optional/Deferred/Once

- داده‌های پایه و لازم برای اولین نمایش صفحه را نگه داریم.
- queryهای سنگین و داده‌هایی که پایین صفحه یا فقط در پنجره/بخش خاص لازم‌اند، با callback lazy یا `Inertia::defer()` بعد از نمایش اولیه بارگذاری شوند.
- داده‌هایی که در یک صفحه لازم نیستند، optional باشند و فقط با درخواست مشخص دریافت شوند.
- داده‌های نسبتاً ثابت و امن را، پس از تعیین سیاست refresh، با once props در ناوبری‌های بعدی دوباره ارسال نکنیم.
- prop بزرگ `tenancy` به چند prop مستقل مانند context فعلی، فهرست Tenantها، فهرست Workspaceها، entitlement/subscription و pending transfers تقسیم شود؛ سپس layout فقط موارد لازم را درخواست کند.
- برای partial reload، فقط props تغییرکرده با `only` درخواست شوند. این قابلیت روی همان page component کاربرد دارد.

**قید امنیتی:** مجوز واقعی همیشه در سرور بررسی شود. UI capability flag مجوز امنیتی نیست. cache یا once نباید بعد از تغییر Tenant، نقش، عضویت، اشتراک، انتقال مالکیت یا ورود/خروج کاربر، دادهٔ قدیمی را معتبر جلوه دهد. دادهٔ خصوصی هرگز در cache عمومی/CDN قرار نگیرد.

### اولویت B — Cache امن context

- contextهای محاسبه‌شده را در صورت اثبات هزینهٔ بالا cache کنیم.
- کلید cache باید حداقل هویت کاربر و Tenant را جدا کند و تغییرات role/membership/entitlement را با version یا invalidation پوشش دهد.
- پس از switch tenant/workspace، تغییر عضویت/permission، تغییر subscription و پایان انتقال مالکیت، cache مربوط باید invalidate شود.
- Redis تنها در صورتی انتخاب شود که روی محیط مقصد نصب، در دسترس و پایدار باشد؛ قبل از آن بنچمارک database cache در برابر Redis لازم است.

### اولویت C — فشرده‌سازی و HTTP caching

- برای فایل‌های متنی build مانند JS/CSS، Brotli و fallback مناسب Gzip را در لایهٔ وب‌سرور یا CDN فعال و با headerهای واقعی تأیید کنیم.
- فایل‌های hashed و immutable خروجی Vite می‌توانند cache طولانی‌مدت داشته باشند؛ HTML و پاسخ‌های وابسته به کاربر سیاست جداگانه لازم دارند.
- JSONهای پویا فقط وقتی از آستانهٔ اندازه عبور می‌کنند فشرده شوند؛ تصویر/ویدئو/ZIP و فایل‌های از قبل فشرده را دوباره فشرده نکنیم.
- `Accept-Encoding`, `Content-Encoding` و `Vary: Accept-Encoding` باید هماهنگ باشند تا cache نسخهٔ فشرده را به client ناسازگار تحویل ندهد.
- برای پاسخ‌های GET مناسب، ETag و conditional request می‌تواند در صورت تغییرنکردن داده، بدنهٔ پاسخ را دوباره ارسال نکند.
- پاسخ‌های شخصی‌سازی‌شده و دانلودهای خصوصی به هیچ وجه public-cache نشوند؛ `private, no-store` فعلی export download باید حفظ شود.

### اولویت D — انتقال زندهٔ وضعیت

- SSE برای اعلان یک‌طرفهٔ سرور به مرورگر (مثلاً پیشرفت Export) مناسب است.
- WebSocket برای تبادل دوطرفهٔ پیوسته مناسب‌تر است؛ برای صفحات عادی CRUD جایگزین HTTP/Inertia نیست.
- Laravel Broadcasting می‌تواند polling مداوم برای تغییر وضعیت را کاهش دهد، اما نیازمند queue، broadcast driver، channel authorization و زیرساخت اجراست.
- در lock فعلی، Reverb و کلاینت Echo/Pusher مشاهده نشدند و نمونهٔ محیط broadcast روی `log` است؛ بنابراین این مسیر فعلاً قابلیت فعال‌شدهٔ پروژه نیست.
- Laravel همچنین streamed response و streamed JSON دارد که برای خروجی‌های بسیار بزرگ می‌تواند مصرف حافظه را کاهش دهد. انتخاب stream باید با مرورگر و سرور مقصد تست شود.

### اولویت E — HTTP/2 و HTTP/3

- HTTP/2 چند درخواست را روی یک اتصال multiplex می‌کند.
- HTTP/3 بر QUIC/UDP تکیه دارد و می‌تواند زمان راه‌اندازی اتصال و اثر packet loss روی streamهای مستقل را بهتر کند.
- این انتخاب در Apache/CDN/reverse proxy انجام می‌شود، نه با تغییر controllerهای Laravel.
- روی `127.0.0.1` یا WAMP محلی، احتمالاً بهینه‌سازی payload و query بسیار اثرگذارتر از تغییر HTTP protocol است؛ اثر HTTP/3 فقط باید روی hostname واقعی و شبکهٔ واقعی سنجیده شود.

### مواردی که فعلاً توصیه نمی‌شوند

- ساخت Codec اختصاصی: هزینهٔ توسعه، تست، سازگاری و نگهداری دارد و دلیلی برای برتری آن نسبت به Brotli/Gzip اندازه‌گیری نشده است.
- جایگزینی تمام JSONها با Protobuf/MessagePack: قبل از اثبات bottleneck در serialization/size، پیچیدگی و هزینهٔ تغییر را افزایش می‌دهد.
- WebSocket برای تمام درخواست‌های برنامه: برای CRUD معمولی مزیت مشخصی ندارد و زیرساخت/مجوزدهی/اتصال دائم را پیچیده می‌کند.
- فعال‌کردن cache عمومی روی props کاربران، Tenantها یا مجوزها: ریسک نشت داده و stale authorization ایجاد می‌کند.

## برنامهٔ اجرای قابل‌اندازه‌گیری

### مرحلهٔ 0 — Baseline runtime

روی WAMP مقصد و با دادهٔ آزمایشی یکسان ثبت شود:
- اندازه response خام و transferred، تعداد درخواست‌ها و TTFB برای Dashboard، navigation و چند صفحهٔ پرتکرار؛
- تعداد query و زمان مجموع DB برای هر درخواست؛
- حجم build/chunkهای JS/CSS و اندازهٔ فشردهٔ Brotli/Gzip؛
- LCP/INP/CLS و تجربهٔ ناوبری سرد/گرم.

در حال حاضر این شاخص‌های runtime موجود نیستند؛ محیط WAMP محلی از محیط ممیزی GitHub قابل دسترسی نیست. برای همین در این گزارش عددی برای درصد بهبود ادعا نمی‌شود.

### مرحلهٔ 1 — کوچک‌سازی پاسخ Inertia

- اندازه‌گیری اندازه و تعداد queryهای `HandleInertiaRequests`.
- شناسایی مصرف‌کنندگان propهای مشترک.
- تفکیک `tenancy` به props مستقل.
- تبدیل queryها و محاسبات غیرضروری به lazy/deferred/optional.
- استفاده از partial reload برای تغییرات همان صفحه و once فقط برای دادهٔ امن با invalidation روشن.
- حفظ فرم‌ها، permission gates، tenancy isolation و رفتارهای پس از switch.

### مرحلهٔ 2 — Cache، asset delivery و compression

- آزمایش cache با database و Redis (در صورت فراهم بودن Redis).
- فعال‌سازی Brotli/Gzip در لایهٔ قابل‌کنترل محیط مقصد.
- بررسی ETag/Cache-Control برای routeهای GET مجاز.
- dynamic import برای پنل دستیار و مقایسهٔ chunkها.

### مرحلهٔ 3 — live progress و فایل‌های بزرگ

- ابتدا اندازه و cadence درخواست‌های واقعی status endpoint بررسی شود.
- فقط اگر polling قابل توجه بود، SSE یا Broadcasting اضافه شود.
- اگر محدودیت 10 MiB در آینده مانع شد، upload مستقیم امن و resumable/chunked با checksum ارزیابی شود؛ فعلاً ضرورتی برای تغییر lifecycle upload دیده نشد.

## معیار پذیرش

بهینه‌سازی زمانی پذیرفته شود که در مقایسهٔ before/after:
- bytes انتقالی، تعداد درخواست یا TTFB واقعاً کمتر شده باشد؛
- زمان query/CPU به شکل ناخواسته افزایش نیابد؛
- خطاهای مجوزدهی، دسترسی cross-tenant و دادهٔ stale رخ ندهد؛
- تست‌های Feature/Frontend/Browser روی `development` موفق باشند؛
- مسیر بازگشت روشن و تغییرات محدود باشند.

## منابع رسمی

- Inertia v3 — Partial Reloads: https://inertiajs.com/docs/v3/data-props/partial-reloads
- Inertia v3 — Deferred Props: https://inertiajs.com/docs/v3/data-props/deferred-props
- Inertia v3 — Once Props: https://inertiajs.com/docs/v3/data-props/once-props
- Laravel 13 — Cache: https://laravel.com/php/docs/cache
- Laravel 13 — HTTP Responses / streamed responses: https://laravel.com/php/docs/13.x/responses
- Laravel 13 — Broadcasting: https://laravel.com/php/docs/broadcasting
- MDN — HTTP Compression: https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Compression
- MDN — HTTP Conditional Requests: https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Conditional_requests
- MDN — HTTP/2 and HTTP/3 messages: https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Messages
- Vite — Features and dynamic imports: https://vite.dev/guide/features
- Laravel Multiplex (terminal TUI, not a network transport): https://github.com/laravel/multiplex

---

**نتیجه:** برای Lenya مسیر برتر فعلاً «Inertia selective/lazy data + safe cache + Brotli/Gzip + code splitting» است. بعد از اندازه‌گیری WAMP می‌توان به جای حدس، هر مرحله را با صرفه‌جویی واقعی و هزینهٔ CPU مقایسه کرد.
