# LENYA AI — معماری و نقشه اجرایی

> شناسه: LENYA-AI-REFERENCE-2026-12-04 / ARCH-1.0  
> وضعیت: مرجع فنی ثابت؛ تغییر دامنه فقط با تأیید مالک محصول  
> این سند برای مطالعه و توسعه مستقل است و نباید با محصول اجرایی ادغام شود.

## ۱. اصول معماری

1. Local-first: پردازش اصلی مدل و صوت در زیرساخت تحت کنترل Lenya انجام شود.
2. Laravel remains source of truth: منطق تجاری، محاسبات و مجوزها در Backend فعلی باقی بمانند.
3. Model is untrusted: خروجی مدل فقط پیشنهاد/داده ورودی است و باید اعتبارسنجی شود.
4. Tool-based execution: مدل فقط ابزارهای ثبت‌شده را فراخوانی کند.
5. Tenant isolation: هر درخواست با Context احرازشده سرور محدود شود.
6. No paid AI API: هیچ API پولی یا وابستگی خارجی اجباری در مسیر تولید وجود نداشته باشد.
7. Replaceable runtime: مدل و موتور اجرا قابل تعویض باشند، بدون تغییر منطق تجاری.
8. Observable operation: هر درخواست و اجرا شناسه پیگیری و وضعیت نهایی داشته باشد.

## ۲. معماری مفهومی

```text
Lenya React / Inertia UI
  ├─ Global Assistant Panel
  ├─ Full Assistant Page
  ├─ Text Chat
  ├─ Push-to-talk Voice
  └─ Live Voice UI
          |
          v
Laravel AI Gateway
  ├─ Authentication / Tenant / Workspace Context
  ├─ Conversation Manager
  ├─ Orchestrator
  ├─ Local Model Router
  ├─ Form Registry / Form Filling Engine
  ├─ Navigation Registry
  ├─ Tool Registry
  ├─ Memory Service
  ├─ Approval Manager
  ├─ Execution Manager
  ├─ Voice Gateway
  ├─ Usage / Quota Manager
  └─ Audit / Observability
          |
          +------ Local Inference Nodes (vLLM / llama.cpp / tested runtime)
          |
          +------ Local Speech Nodes (ASR / TTS)
          |
          +------ Existing Lenya Business Services
                    ├─ Finance / Ledger
                    ├─ Sales / Purchasing
                    ├─ Inventory
                    ├─ Payroll / Tax / Checks
                    ├─ Manufacturing / Projects
                    ├─ Customer / Messaging
                    └─ Hospitality / Restaurant / Gaming / Store
```

این نمودار معماری هدف است؛ به معنی وجود فعلی سرویس‌ها نیست.

## ۳. مرز مسئولیت‌ها

### Frontend
- صفحه مستقل و پنل شناور.
- حفظ مکالمه در جابه‌جایی صفحات.
- نمایش مراحل پردازش و Toolها.
- فرم تکمیل‌شده و پیش‌نمایش عملیات.
- تأیید یا رد عملیات.
- کنترل میکروفون و پخش صوت.
- نمایش خطا و بازیابی وضعیت.

### Laravel AI Gateway
- احراز هویت از مسیر فعلی Lenya.
- استخراج Tenant، Workspace، Branch و User از Context معتبر سرور.
- کنترل Permission قبل از هر Tool.
- مدیریت درخواست، مکالمه، Context و حافظه.
- اعتبارسنجی ورودی و خروجی ابزار.
- مدیریت Approval، Idempotency و Audit.
- مدیریت صف، محدودیت مصرف و شناسه پیگیری.
- اتصال به موتورهای مدل و صوت محلی.

### Local Model Router
- انتخاب مدل محلی براساس وظیفه.
- بررسی سلامت و ظرفیت هر Replica.
- رعایت سقف Context.
- کنترل Timeout و Retry.
- جلوگیری از ارسال داده حساس به خارج.
- جلوگیری از ارسال درخواست به مدل ناسازگار با ابزار یا قالب خروجی.
- Failover فقط به مدل محلیِ قبلاً تأییدشده.

### Business Services
- محاسبات مالی و قواعد تجاری را انجام می‌دهند.
- مدل حق تغییر منطق یا اجرای SQL مستقیم ندارد.
- عملیات ثبت‌شده از همان سرویس‌های واقعی ماژول‌ها عبور می‌کند.
- عملیات قطعی باید Idempotency و Audit داشته باشد.

## ۴. قرارداد ابزارها (Tool Registry)

هر ابزار باید حداقل این مشخصات را داشته باشد:

- نام یکتا و نسخه قرارداد.
- توضیح روشن و محدود.
- Schema ورودی.
- Schema خروجی.
- Permission لازم.
- عملیات Read یا Write.
- Workspace/Branch scope.
- حساسیت داده.
- نیاز به تأیید.
- Timeout و محدودیت فراخوانی.
- رفتار Idempotency.
- ثبت Audit.
- تست قرارداد.

ابزارها فقط از API یا Serviceهای معتبر Lenya استفاده کنند. مدل نباید URL، Route یا SQL دلخواه را مستقیماً اجرا کند.

نمونه‌های مفهومی:
- search_customers
- search_products
- get_inventory
- get_financial_report
- create_invoice_draft
- validate_invoice
- navigate_to_registered_route

این نام‌ها نمونه‌اند و تا زمان ممیزی کد موجود نباید به‌عنوان API واقعی تلقی شوند.

## ۵. Form Registry و تکمیل فرم

هر فرم پشتیبانی‌شده باید قرارداد ماشینی داشته باشد:

- شناسه و نسخه فرم.
- ماژول مالک و Route ثبت‌شده.
- فهرست فیلدها و نام فارسی.
- نوع داده.
- اجباری/اختیاری.
- منبع گزینه‌ها.
- قواعد اعتبارسنجی.
- وابستگی فیلدها.
- فیلدهای محاسباتی و فقط‌خواندنی.
- حساسیت داده.
- Permission.
- روش ایجاد Draft و نهایی‌سازی.

جریان اجرا:

درخواست کاربر → تشخیص فرم → استخراج اطلاعات → جست‌وجوی مجاز → پرکردن فیلدها → پرسیدن موارد ناقص → اعتبارسنجی Backend → Preview → تأیید → اعتبارسنجی مجدد → اجرای سرویس واقعی → ثبت نتیجه و Audit.

فیلد محاسباتی مانند مبلغ نهایی، مالیات، مانده موجودی یا جمع سند باید توسط Backend محاسبه شود، نه توسط مدل.

## ۶. Navigation Registry

- فهرست مسیرهای مجاز و نام‌های قابل تشخیص.
- مسیر و پارامترها از Registry معتبر.
- مجوز مشاهده Route و رکورد قبل از هدایت.
- حفظ Draft و Context در زمان تغییر صفحه.
- عدم اجرای URL ساخته‌شده آزادانه توسط مدل.
- فیلترها و Queryها فقط با Schema مجاز.

## ۷. حافظه و RAG

- مکالمات در محدوده دسترسی کاربر.
- حافظه مشترک فقط برای دانش مجاز Workspace.
- اسناد بازیابی‌شده به‌عنوان داده غیرقابل اعتماد تلقی شوند.
- هر حافظه دارای منبع، تاریخ، Workspace، سطح حساسیت و قابلیت انقضا باشد.
- Prompt Injection در اسناد و محتوا نباید دستور اجرایی ایجاد کند.
- بازیابی باید پیش از ارائه نتیجه، مجوز و Scope را اعمال کند.
- پایگاه داده یا موتور Vector جدید فقط پس از اثبات ضرورت و آزمون بار انتخاب شود.

## ۸. تصمیم فناوری

- Backend محصول: Laravel موجود.
- Frontend محصول: React + TypeScript + Inertia موجود.
- دیتابیس تراکنشی: MySQL موجود.
- Queue/Cache: ابتدا زیرساخت موجود بررسی شود؛ افزودن Redis یا سرویس دیگر فقط با نیاز اثبات‌شده.
- مدل: Local LLM؛ خانواده Qwen یکی از نامزدهای Benchmark، نه انتخاب نهایی.
- Model serving: vLLM نامزد اصلی GPU؛ llama.cpp برای اجرای فشرده؛ Ollama برای توسعه و آزمایش.
- ASR: Whisper/Faster-Whisper نامزد آزمایش.
- TTS: مدل فارسی با مجوز تجاری سازگار، پس از تست تلفظ و ممیزی مجوز.
- LibreChat: فقط محیط تحقیق/نمونه‌سازی؛ ادغام مستقیم فعلاً تأیید نشده است.

## ۹. فازهای اجرایی

### فاز ۰ — ممیزی وضع موجود
بررسی ساختار واقعی شاخه توسعه Lenya، احراز هویت، Tenant، Workspace، Permission، Serviceها، Routeها، فرم‌ها، صف و تست‌ها.

خروجی: فهرست قراردادهای موجود و شکاف‌ها.

### فاز ۱ — آزمایش مدل
اجرای Benchmark فارسی، Tool Calling، استخراج فیلد، سرعت و مصرف حافظه.

خروجی: گزارش انتخاب مدل با شواهد.

### فاز ۲ — زیرساخت محلی
نصب runtime، ذخیره مدل‌ها، سرویس سلامت، نسخه‌بندی و اجرای بدون اینترنت خارجی.

خروجی: endpoint داخلی پایدار مدل.

### فاز ۳ — هسته متنی
AI Gateway، Conversation Manager، Orchestrator، Router و مانیتورینگ.

خروجی: چت متنی محلی.

### فاز ۴ — امنیت و ابزارها
Tool Registry، Permission، Audit، Idempotency و تست Tenant Isolation.

خروجی: ابزارهای Read-only امن.

### فاز ۵ — Navigation و حافظه
Route Registry، Workspace Memory و RAG کنترل‌شده.

خروجی: دستیار آگاه به زمینه مجاز.

### فاز ۶ — فرم‌ها و عملیات
Form Registry، Draft، جمع‌آوری اطلاعات، Preview، Approval و Execution.

خروجی: دستیار اجرایی Advanced.

### فاز ۷ — صوت
Push-to-talk، ASR، TTS و سپس Live Voice.

خروجی: صوت فارسی محلی ارزیابی‌شده.

### فاز ۸ — ظرفیت و پایداری
Load Test، Scale-out، چند Replica، Failover و استقرار پشتیبان.

خروجی: ظرفیت اثبات‌شده.

### فاز ۹ — انتشار
ممیزی امنیت، تست بار نهایی، بازیابی، مستندات عملیات و Runbook.

خروجی: نسخه انتشارپذیر.

## ۱۰. ترتیب غیرقابل جابه‌جایی

قبل از اتمام ممیزی و Benchmark، انتخاب قطعی مدل، تعداد GPU، تعداد سرور، معماری Kubernetes یا ادغام LibreChat ممنوع است. قبل از موفقیت تست امنیت و بار، دستیار نباید برای کاربران واقعی فعال شود.
