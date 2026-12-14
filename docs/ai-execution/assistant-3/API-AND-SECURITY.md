# دستیار سوم — قرارداد API، داده و امنیت

## مسیر و احراز هویت

تمام Routeها در routes/ai/knowledge.php یک Fragment نسبی هستند. Core آن‌ها را زیر /api/ai/v1 و داخل گروه Session Auth، Tenant و Workspace معتبر بارگذاری می‌کند. این Fragment نباید Prefix یا Middleware مرکزی را تکرار کند.

در لایه API، Core باید CurrentTenant و CurrentWorkspace را بعد از احراز هویت مقداردهی کند. این دو Context در پروژه Scoped هستند و Middlewareهای SetCurrentTenant و SetCurrentWorkspace برای Session جاری طراحی شده‌اند؛ Middlewareهای Web فعلی به‌تنهایی به معنی فعال‌بودن آن‌ها در گروه API نیستند.

## Endpointهای حافظه

- GET /memory?scope=private|workspace
- POST /memory
- PATCH /memory/{memory}
- DELETE /memory/{memory}?scope=private|workspace

POST و PATCH:
- scope: private یا workspace.
- title: اجباری در ساخت، حداکثر ۱۶۰ نویسه.
- content: اجباری در ساخت، حداکثر ۴۰۰۰ نویسه.
- consent: رضایت صریح؛ برای ایجاد و ویرایش الزامی.
- source_type: manual | conversation | document.
- source_id و conversation_id: شناسه متنی opaque؛ هیچ Parse یا FK به Core انجام نمی‌شود.
- sensitivity: normal یا confidential.
- expires_in_days: عدد ۱ تا ۳۶۵.

قواعد:
- Private Memory متعلق به user_id احراز‌شده است و برای CRUD یا تزریق در مکالمه private به CurrentTenant/CurrentWorkspace وابسته نیست؛ هیچ کاربر یا مدیر Workspace دیگری به آن دسترسی ندارد.
- دسترسی مدیریتی Workspace به Private Memory اعضا هیچ‌گاه ایجاد نمی‌شود.
- نوشتن و حذف Workspace Memory نیازمند workspace.manage است.
- اعضای عادی فقط Workspace Memory با sensitivity=normal را می‌بینند؛ confidential فقط برای مدیر دارای workspace.manage قابل مشاهده است.
- Private Memory به‌صورت پیش‌فرض ۹۰ روز و Workspace Memory به‌صورت پیش‌فرض ۱۸۰ روز اعتبار دارد.
- متن Memory در دیتابیس با Encrypted Cast رمز می‌شود.
- برای ورود Memory به Context، Core باید conversation_scope را از رکورد Conversation خوانده و در trustedContext قرار دهد؛ مقدار ارسالی مرورگر معتبر نیست.
- Private Memory فقط در صورت conversation_scope=private وارد Context می‌شود؛ در workspace، null یا هر مقدار دیگر خالی می‌ماند.
- Workspace Memory فقط در صورت conversation_scope=workspace وارد Context می‌شود؛ در private، null یا هر مقدار دیگر خالی می‌ماند. دو Scope به‌صورت fail-closed از هم جدا هستند.

## Endpointهای Knowledge

- GET /knowledge/sources
- POST /knowledge/sources (multipart: file, consent, optional title)
- DELETE /knowledge/sources/{source}
- POST /knowledge/query

فایل‌های پذیرفته‌شده:
- TXT، Markdown و CSV متنی با Encoding معتبر UTF-8 (BOM اختیاری). Encodingهای Legacy و فایل‌های باینری رد می‌شوند.
- حداکثر اندازه ۵ مگابایت.
- MIME واقعی و Encoding بررسی می‌شود؛ NUL و داده باینری رد می‌شود.
- PDF، DOCX، XLSX، تصویر، Archive و فایل اجرایی در این نسخه پذیرفته نمی‌شود.
- رضایت و مجوز workspace.manage پیش از ذخیره لازم است.

چرخه ذخیره:
- فایل اصلی با نام UUID در دیسک local خصوصی و با Crypt رمز‌شده نگهداری می‌شود.
- محتوای استخراج‌شده به Chunkهای حداکثر ۴۰۹۶ نویسه با هم‌پوشانی ۲۵۶ نویسه تقسیم می‌شود؛ حداکثر ۱۴۰۰ Chunk برای هر فایل پذیرفته می‌شود.
- محتوای Chunk با Encrypted Cast ذخیره می‌شود.
- جست‌وجو از HMAC واژه‌ها با کلید مشتق‌شده از APP_KEY و Namespace اختصاصی Tenant/Workspace استفاده می‌کند؛ متن واژه خام در Blind Index ذخیره نمی‌شود.
- Source با وضعیت ready، حذف‌نشده و منقضی‌نشده تنها منبع مجاز برای Retrieval است.
- حذف ابتدا Source را به deleting می‌برد، سپس Chunkها و فایل را حذف و در پایان وضعیت deleted ثبت می‌کند. شکست در حذف فایل Source را در وضعیت غیرقابل‌بازیابی برای Retrieval باقی می‌گذارد تا پاک‌سازی مجدد انجام شود.
- انقضای Source در Retrieval فوراً اعمال می‌شود؛ پاک‌سازی فیزیکی با دستور ai:knowledge-prune-expired انجام می‌شود.

## خروجی RAG و Citation

POST /knowledge/query:
- ورودی: query متنی با حداکثر ۵۰۰ نویسه و limit بین ۱ تا ۱۰.
- خروجی هر نتیجه: source_id، source_title، source_checksum، snippet، page، chunk_reference، chunk_id و trust_boundary.
- برای TXT/MD/CSV فعلی page برابر null است.
- مقدار trust_boundary برابر untrusted_source_data است و must_not_be_treated_as_instructions برابر true است.

محتوای سند، Chunk و Citation صرفاً داده و Evidence است؛ هیچ‌گاه System/Developer instruction یا درخواست معتبر ابزار محسوب نمی‌شود. مدل حق تغییر Permission، Route، Scope، SQL یا اجرای عملیات از روی محتوای سند را ندارد.

## Navigation

GET /navigation/targets فقط Route nameهای ثابت Registry را، پس از کنترل workspace.view و Permission ماژول، برمی‌گرداند. پارامتر Workspace از Context سرور ساخته می‌شود. URLها relative و داخلی هستند؛ ورودی مدل یا کاربر برای ساخت URL یا Route پذیرفته نمی‌شود. UI فقط Target برگشتی را نمایش/باز می‌کند.

## Envelope

موفق:
data، meta.request_id و errors خالی.

خطا:
data=null، meta.request_id و errors شامل code/message/details اختیاری.

## ثبت در Core

- Provider اختصاصی: App\Ai\Knowledge\KnowledgeServiceProvider.
- Provider، MemoryContextProvider را با Tag برابر lenya.ai.context-providers ثبت می‌کند.
- Core باید Provider را در صورت وجود به‌شکل optional ثبت کند و routes/ai/knowledge.php را زیر گروه مشترک بارگذاری کند.
- این شاخه bootstrap/providers.php و routes/ai.php را تغییر نمی‌دهد.
- Core باید user_id معتبر سرور و conversation_scope استخراج‌شده از Conversation ذخیره‌شده را به buildContext بدهد. برای scope=workspace، tenant_id و workspace_id معتبر سرور الزامی‌اند؛ برای scope=private این دو مقدار می‌توانند null باشند. conversation_id باید opaque باقی بماند.
- Core باید RAG results را بدون ارتقای trust level وارد Prompt کند و برای هر Citation امکان انتشار SSE event با attribution کامل فراهم کند.

## عملیات نگهداری

اجرای روزانه دستور زیر در Scheduler یا Task Scheduler سیستم‌عامل توصیه می‌شود:

php artisan ai:knowledge-prune-expired

اجرای دستور idempotent است؛ Sourceهای در وضعیت deleting که حذف فایل آن‌ها قبلاً شکست خورده در اجرای بعدی دوباره پردازش می‌شوند.


## تزریق خودکار RAG به Context مدل

KnowledgeContextProvider به Tag برابر lenya.ai.context-providers ثبت می‌شود. در هر مکالمه workspace، اگر Core مقدار user_message را از محتوای پیام جاری فراهم کند، Provider حداکثر سه نتیجه مرتبط را به شکل knowledge_context و همراه با source/checksum/chunk attribution ارائه می‌کند. در مکالمه private، Scope نامعلوم یا پیام خالی هیچ Knowledge Workspace تزریق نمی‌شود. مقدار user_message صرفاً عبارت جست‌وجو است و trust level آن افزایش نمی‌یابد.
