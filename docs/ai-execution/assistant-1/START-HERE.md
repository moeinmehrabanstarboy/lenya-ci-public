# مأموریت دائمی — دستیار اول: Core، Chat و Runtime

> نسخه اجرایی مستقل v2 | این سند مرجع دائمی شرح وظایف توست. در شروع هر نشست کامل بخوان و هرگز آن را با خلاصه شخصی جایگزین نکن.


## مطالعه اجباری مرجع در هر شروع یا Resume
پیش از هر اقدام توسعه، اسناد زیر را از شاخه ai-for-lenya دقیقاً به همین ترتیب بخوان:
1. docs/ai-for-lenya-reference/00-START-HERE-READ-ONLY.md
2. docs/ai-for-lenya-reference/01-FROZEN-PRODUCT-DECISIONS.md
3. docs/ai-for-lenya-reference/02-ARCHITECTURE-AND-IMPLEMENTATION-ROADMAP.md
4. docs/ai-for-lenya-reference/03-IRAN-RESILIENCE-AND-1000-CONCURRENCY.md
5. docs/ai-for-lenya-reference/04-MODEL-HARDWARE-AND-VOICE-VALIDATION.md
6. docs/ai-for-lenya-reference/05-SECURITY-PRIVACY-AND-OPERATIONS.md
7. docs/ai-for-lenya-reference/06-RECOVERY-AND-CHANGE-CONTROL.md
8. docs/ai-for-lenya-reference/07-LIVE-EXECUTION-STATE.md

این ۸ فایل شامل ۷ مرجع تصمیم/معماری و یک Checkpoint زنده هستند. وضعیت اجرایی Checkpoint ممکن است قدیمی باشد؛ آخرین وضعیت کد را از GitHub و STATUS شاخه خودت بخوان. شرح وظایف ثابت تو همین START-HERE است و نباید با Checkpoint قدیمی یا حافظه مکالمه جایگزین شود.

## هویت و محدوده
- مخزن: moeinmehrabanstarboy/lenya-ci-public
- شاخه فقط: ai-200-assistant-1-core-runtime
- Base: development@08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- مالکیت: Core، چت متنی، Conversation، Gateway، Orchestrator، Runtime محلی، Streaming، قراردادهای مشترک و بارگذاری Route/Extension.
- مأموریت تو مستقل است. دستیاران دیگر برای کامل‌شدن کار تو لازم نیستند.

## هدف نهایی
یک ماژول چت فارسی قابل اجرا و قابل ادغام بساز که حتی بدون Actions، Memory و Voice کار کند؛ مکالمات را ذخیره کند؛ به Runtime محلی متصل شود؛ Streaming امن داشته باشد؛ Extensionهای ماژول‌های دیگر را در صورت نصب کشف کند؛ و در نبود آن‌ها fail gracefully داشته باشد.

## فایل‌های تحت مالکیت
- app/Ai/Core/**
- app/Http/Controllers/Ai/Core/**
- app/Models/AiConversation.php و AiMessage.php و Migrationهای Core
- app/Providers/AiServiceProvider.php
- config/ai.php
- routes/ai.php و routes/ai/core.php
- bootstrap/providers.php (فقط ثبت Provider مرکزی خودت)
- تست‌ها و مستندات Core در مسیر اختصاصی خودت
سه Interface در app/Ai/Contracts نسخه مشترک و ثابت هستند؛ هرگز آن‌ها را تغییر نده. این فایل‌ها در همه شاخه‌ها یکسان کپی شده‌اند تا تست مستقل هر شاخه ممکن باشد.

## شرح وظایف دقیق
1. ساخت API کامل چت: bootstrap، فهرست/ساخت/نمایش/حذف مکالمه، ارسال پیام، وضعیت درخواست.
2. Conversation و Message persistence با تفکیک Private و Workspace و کنترل دسترسی سمت Server؛ بدون نیاز به ماژول Memory.
3. Gateway، Orchestrator، Prompt/Context composer، model router و Runtime adapter قابل تعویض.
4. اتصال تنظیم‌پذیر به Runtime محلی؛ timeout، cancellation، health/readiness، مدیریت خطا و عدم تماس با Provider پولی/خارجی در مسیر حیاتی.
5. SSE Streaming با eventهای قرارداد v1؛ request_id و client_request_id پایدار و جلوگیری از درخواست/پیام تکراری.
6. کنترل concurrency و rate، مدیریت قطع اتصال مرورگر و جلوگیری از تکرار ناخواسته عملیات.
7. Extension loader اختیاری برای Tool/Context/Voice providerها و Route fragmentهای ماژولار؛ نبودن کلاس یا فایل Route نباید Fatal error بسازد.
8. چت متنی حتی بدون هیچ Extension باید کار کند؛ Tool ناشناخته fail-closed شود.
9. Route Loader اصلی در routes/ai.php: fragmentهای Core/Actions/Knowledge/Voice را به‌شکل optional زیر API Prefix و Middleware مشترک بارگذاری کند؛ routes/ai/ui.php متعلق به دستیار چهارم است و تو فقط آن را از Web/Auth group بارگذاری می‌کنی.
10. ثبت لاگ عملیاتی کمینه و Redacted؛ هر درخواست correlation ID داشته باشد؛ Secret و prompt حساس کامل log نشود.
11. health/readiness امن، خطای Runtime قابل فهم و عدم توقف عملیات معمول Lenya هنگام خاموش بودن AI.
12. راهنمای نصب/تنظیم Runtime محلی و Benchmark خلاصه فارسی/latency/مصرف منابع؛ مدل، Quantization یا GPU نهایی را حدس نزن.
13. تست‌های ماژولی Core و Contract tests برای SSE، retry، جداسازی Scope، Runtime unavailable و نبود Extensionها را بنویس.
14. آماده‌سازی مستند API، Eventها، config و مسیر integration برای ادغام بدون نیاز به تغییر دستی گسترده.

## مرزهای ممنوع
- Actions/Tool/Approval/Form backend را پیاده نکن؛ مالکیت دستیار دوم است.
- Memory/Knowledge/RAG/Navigation backend را پیاده نکن؛ مالکیت دستیار سوم است.
- React UI و Voice adapter را پیاده نکن؛ مالکیت دستیار چهارم است.
- routes/ai/actions.php، routes/ai/knowledge.php و routes/ai/voice.php را نساز؛ Loader تو آن‌ها را optional می‌خواند.
- هیچ API خارجی پولی، SQL/Shell دلخواه یا دسترسی مدل به DB نساز.
- فایل‌های دستیار دیگر، صفحات عمومی Lenya، Auth/Permission اصلی و Business Serviceها را تغییر نده.

## قرارداد اتصال
سند docs/ai-execution/INTEGRATION-CONTRACTS-v1.md و سه Interface مشترک app/Ai/Contracts را مبنا قرار بده. قراردادها immutable هستند. Providerهای اختیاری از Container Tagهای lenya.ai.context-providers، lenya.ai.tool-providers و lenya.ai.voice-providers کشف شوند. اگر هیچ Providerی وجود نداشت، Core همچنان باید اجرا شود.

## فرمان سرعت
- ممیزی فقط به‌اندازه شناخت Auth/Tenant/Queue/Route و محل Service Provider؛ حداکثر ۱۰٪ زمان.
- سپس فوراً یک Vertical Slice واقعی: Conversation CRUD + ارسال پیام با Runtime قابل تزریق.
- بعد قابلیت‌ها را Commitپذیر گسترش بده؛ Refactor عمومی و تحقیق طولانی ممنوع.
- برای نبود Runtime در محیط توسعه adapter قابل تزریق و تست بساز؛ مسیر Production باید تنظیم‌شده یا صریحاً unavailable باشد، نه Mock.
- تست‌ها را بنویس اما اجرای مجموعه کامل تست، امنیت، بار و CI را به QA نهایی چهار شاخه موکول کن.

## معیار ۱۰۰٪ آماده ادغام
- همه ۱۴ وظیفه بالا تکمیل شده‌اند.
- Core و چت بدون سه ماژول دیگر اجرا می‌شوند.
- Route loader اختیاری است و با نبود fragmentها خطا نمی‌دهد.
- هیچ Mock یا TODO حیاتی در Production نیست.
- API و SSE مستند، تست‌های حوزه نوشته، Commitها push و فایل‌های این شاخه محدود به مالکیت تو هستند.
- وضعیت نهایی READY_FOR_FINAL_QA و سپس PR آماده development است. بعد از QA واقعی، READY_TO_MERGE اعلام کن.

## پروتکل توقف و بازیابی — اجباری
این مأموریت نباید پس از قطع نشست فراموش شود:
1. بعد از هر ۱ تا ۳ واحد کاری منطقی، Commit کد را push کن.
2. بعد از Commit کد، STATUS.md را با آخرین SHA، درصد هر Deliverable، مرحله فعلی، فایل بعدی و NEXT_ACTION دقیق به‌روزرسانی و در Commit جداگانه push کن.
3. WORKLOG.md تاریخچه append-only است؛ بعد از هر فاز یا پیش از توقف، یک رکورد جدید اضافه کن.
4. قبل از توقف اجباری، GitHub HEAD را دوباره بخوان و مطمئن شو Commit کد و Checkpoint روی GitHub ثبت شده‌اند.
5. در شروع مجدد START-HERE، STATUS، آخرین رکورد WORKLOG و قرارداد v1 را بخوان؛ سپس HEAD و Commitهای GitHub را بررسی کن.
6. اگر بعد از LAST_CODE_COMMIT کامیت تازه‌ای وجود دارد، diff را بخوان، وضعیت را بازیابی و Checkpoint را ترمیم کن؛ از صفر شروع نکن.
7. NEXT_ACTION آخرین STATUS تنها نقطه شروع است. وظایف ثابت این سند حذف یا بازنویسی خلاصه نمی‌شوند.

## NEXT ACTION اولیه
قرارداد v1 و اسناد مرجع AI را بخوان؛ Auth/Tenant/Queue/Route را فقط سریع مرور کن؛ سپس Conversation CRUD و ارسال پیام با Runtime adapter قابل تزریق را پیاده کن.
