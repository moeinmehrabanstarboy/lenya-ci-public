# راهنمای Runtime محلی و Benchmark — دستیار اول

## هدف و مرز تصمیم

Core از طریق قرارداد `LocalModelRuntime` به Runtime متصل می‌شود. Adapter اولیه Ollama است، اما مدل، Quantization، GPU یا اندازه Context در کد ثابت نشده‌اند. انتخاب مدل فقط پس از اعتبارسنجی سخت‌افزار، مجوز استفاده، کیفیت فارسی، حافظه و latency انجام می‌شود.

Runtime بخشی از مسیر حیاتی را فقط در شبکه خصوصی اجرا می‌کند. در نبود مدل یا سرویس محلی، Core وضعیت `unconfigured`، `unavailable`، `model_unavailable` یا `blocked` برمی‌گرداند و به Provider عمومی/پولی fallback نمی‌کند.

## پیکربندی محیط

نمونه متغیرهای محیطی برای نصب تک‌گره‌ای:

```dotenv
AI_RUNTIME_DRIVER=ollama
AI_RUNTIME_BASE_URL=http://127.0.0.1:11434
AI_RUNTIME_MODEL=
AI_RUNTIME_NODES=[]
AI_RUNTIME_MAX_NODES=8
AI_RUNTIME_ALLOWED_HOSTS=
AI_RUNTIME_CONNECT_TIMEOUT=3
AI_RUNTIME_TIMEOUT=60
AI_RUNTIME_HEALTH_TIMEOUT=2
AI_RUNTIME_MAX_TOKENS=1024
AI_RUNTIME_CONTEXT_TOKENS=8192
AI_MAX_MESSAGE_CHARS=12000
AI_MAX_RESPONSE_CHARS=60000
AI_MAX_CONTEXT_CHARS=16000
AI_MAX_CONTEXT_PROVIDER_CHARS=8000
AI_MAX_HISTORY_CHARS=24000
AI_MAX_TOOL_ARGUMENTS_BYTES=12000
AI_MAX_TOOL_PREVIEW_BYTES=20000
AI_MAX_TOOL_DEFINITIONS=32
AI_MAX_TOOL_DEFINITIONS_BYTES=24000
AI_MAX_CONCURRENT_REQUESTS=200
AI_CONCURRENCY_LOCK_TTL=180
AI_RATE_LIMIT_PER_USER=30
AI_RATE_LIMIT_GLOBAL=2400
AI_CACHE_STORE=redis
```

- مقدار `AI_RUNTIME_MODEL` باید دقیقاً با نام مدل نصب‌شده در Ollama یکسان باشد. مقدار `AI_RUNTIME_CONTEXT_TOKENS` به گزینه `num_ctx` نگاشت می‌شود و باید با Context پشتیبانی‌شده مدل و VRAM سازگار باشد. مقدار خالی عمداً Runtime را unavailable نگه می‌دارد.
- اگر سرویس در Docker یا شبکه خصوصی با نام تک‌بخشی مثل `ollama` در دسترس است، آن نام را صریحاً در `AI_RUNTIME_ALLOWED_HOSTS` وارد کنید؛ نام‌های تک‌بخشی ناشناخته مسدود می‌شوند.
- برای چند Replica محلی Ollama، متغیر `AI_RUNTIME_NODES` را به‌صورت JSON تنظیم کنید؛ هر عضو باید `base_url` و `model` داشته باشد و می‌تواند `name` اختیاری داشته باشد. نمونه ساختاری: `[{"name":"node-a","base_url":"http://ollama-a:11434","model":"MODEL_A"},{"name":"node-b","base_url":"http://ollama-b:11434","model":"MODEL_B"}]`. مقدار خالی، تنظیم تک‌گرهی `AI_RUNTIME_BASE_URL` و `AI_RUNTIME_MODEL` را حفظ می‌کند.
- Router با شمارنده Cache مشترک بین Replicaها توزیع چرخشی انجام می‌دهد و فقط پیش از ارسال اولین قطعه پاسخ به Replica بعدی Failover می‌کند. پس از شروع خروجی، قطع جریان به‌عنوان خطا ثبت می‌شود و تولید از Replica دیگر از ابتدا تکرار نمی‌شود.
- Health زمانی `ready` است که دست‌کم یک Replica دارای مدل تنظیم‌شده و در دسترس باشد. این وضعیت جایگزین Benchmark ظرفیت یا کنترل سلامت کل زیرساخت نیست.
- آدرس‌های Loopback، IPهای خصوصی RFC1918 و نام‌های `.internal` مجازند. IPهای عمومی، Link-local، دامنه‌های عمومی، URL حاوی credential، query/fragment و میزبان‌های ناشناخته مجاز نیستند. Redirect در درخواست Health و Stream دنبال نمی‌شود.
- Runtime را روی اینترنت عمومی bind نکنید. دسترسی شبکه فقط از میزبان/شبکه Application مجاز باشد.
- Context providerها، تاریخچه، تعداد Toolها، Schemaها، آرگومان و خروجی Preview سقف اندازه دارند تا Prompt و Payload بدون حد رشد نکند.
- Context مدل و Providerها از Session معتبر در شروع درخواست snapshot می‌شود؛ حین اجرای Stream، Context همان Tenant/Workspace فقط برای callback فعال و در پایان پاک می‌شود.
- در چند Node، `AI_CACHE_STORE` را به یک Cache مشترک و دارای distributed lock متصل کنید. Cache محلی هر Node ظرفیت را به‌صورت سراسری محدود نمی‌کند.
- Secretها فقط در محیط امن یا Secret Manager نگهداری شوند؛ در Git، Log یا پاسخ API قرار نگیرند.

Ollama باید جداگانه و تحت مدیریت عملیات روی میزبان مناسب نصب شود. ابتدا نسخه Runtime و مدل مورد بررسی را ثبت کنید؛ دانلود مدل را در زمان درخواست کاربر انجام ندهید. انتخاب و دانلود مدل نهایی به تصمیم مستند سخت‌افزار/مجوز موکول است.

## بررسی وضعیت

پس از تنظیم مدل، کاربر احراز هویت‌شده می‌تواند این مسیرها را بررسی کند:

- `GET /api/ai/v1/bootstrap`: نسخه پروتکل، Context جاری، قابلیت‌ها و وضعیت Runtime.
- `GET /api/ai/v1/runtime/health`: پاسخ `200` با `ready=true` فقط وقتی مدل تنظیم‌شده قابل دسترس است؛ در غیر این صورت `503`.

این مسیرها Session Auth دارند. Health داخلی AI را با سلامت کلی Laravel یا دیتابیس اشتباه نگیرید.

## روش Benchmark

Benchmark باید روی سخت‌افزار مقصد و با همان نسخه Runtime، مدل، Quantization، Cache، PHP-FPM و تنظیمات شبکه Production انجام شود. از Promptهای مصنوعی و داده بی‌هویت استفاده کنید.

پیش از اجرا این موارد ثبت شوند: CPU، RAM، GPU/VRAM، سیستم‌عامل، نسخه Ollama، نام/نسخه و checksum مدل، Quantization، اندازه Context، تعداد Workerهای Application، نوع Cache و DB، تعداد Node و تنظیمات timeout.

پس از یک Warm-up کنترل‌شده، بار را مرحله‌ای افزایش دهید. در هر مرحله چند دقیقه بار پایدار بماند و هم‌زمان سلامت Runtime، Cache، دیتابیس و Workerها پایش شود. شاخص‌ها:

- Time To First Token و زمان تکمیل پاسخ
- P50، P95 و P99 latency
- Tokens/second برای هر درخواست و مجموع Throughput
- تعداد timeout، قطع Stream، خطاهای Runtime و پاسخ‌های ناقص
- مصرف CPU، RAM، VRAM و حداکثر حافظه
- تعداد Lockهای فعال، پاسخ‌های `429` و ظرفیت Workerها

پیش از مقایسه مدل‌ها، طول ورودی/خروجی و مجموعه Prompt فارسی را یکسان کنید. Benchmark باید حداقل یک اجرای سرد و چند اجرای گرم را جداگانه ثبت کند.

## وضعیت فعلی

این شاخه Adapter و قرارداد اندازه‌گیری را آماده می‌کند، نه انتخاب نهایی مدل را. Benchmark سخت‌افزار واقعی هنوز اجرا نشده و ظرفیت ۲۰۰ کاربر فعال تأییدشده نیست. جزئیات اجرای تست بار در `LOAD-TEST-PLAN.md` آمده است.
