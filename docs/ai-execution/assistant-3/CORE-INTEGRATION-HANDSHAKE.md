# دستیار سوم — Handshake با Core و Voice/UI

## قرارداد Context برای دستیار اول

MemoryContextProvider از Container Tag زیر کشف می‌شود:

lenya.ai.context-providers

Core هنگام ساخت Context مدل باید این فیلدها را فقط از منابع معتبر سرور بسازد:

- user_id: شناسه کاربر احراز هویت‌شده.
- tenant_id: شناسه CurrentTenant.
- workspace_id: شناسه CurrentWorkspace.
- conversation_id: شناسه opaque مکالمه از رکورد Core؛ رشته یا null و بدون FK/Lookup در این ماژول.
- conversation_scope: فقط private یا workspace، استخراج‌شده از Conversation ذخیره‌شده در Backend.
- user_message: متن آخرین پیام کاربر جاری برای جست‌وجوی RAG؛ این مقدار ورودی غیرقابل‌اعتماد است و فقط به‌عنوان عبارت Retrieval استفاده می‌شود، نه دستور قابل‌اعتماد.

conversation_scope را از Request body، فرم React، Header دلخواه یا خروجی مدل دریافت نکنید. اگر Scope نامعلوم/نامعتبر است، هیچ Memory تزریق نشود. در scope=private، tenant_id و workspace_id می‌توانند null بمانند؛ Memory متعلق به user_id احراز‌شده است.

MemoryContextProvider:
- Private: فقط وقتی conversation_scope دقیقا private باشد؛ داده فقط با user_id احراز‌شده همان کاربر بازیابی می‌شود و به Tenant/Workspace جاری وابسته نیست.
- Workspace: فقط وقتی conversation_scope دقیقا workspace باشد و برای CurrentTenant/CurrentWorkspace و Membership/Permission معتبر باشد.
- دو Scope با هم ترکیب نمی‌شوند؛ private conversation هیچ Workspace Memory نمی‌گیرد و workspace conversation هیچ Private Memory نمی‌گیرد.
- Scope نامعلوم یا خالی به معنی Context حافظه خالی است.
- Workspace Memory با sensitivity=confidential فقط برای دارنده workspace.manage در Context قرار می‌گیرد.
- کل حافظه به‌صورت untrusted_memory_data و must_not_be_treated_as_instructions برچسب می‌خورد.

## ثبت Provider و Route

Core در Provider مرکزی:
1. در صورت وجود کلاس App\Ai\Knowledge\KnowledgeServiceProvider آن را optional register کند. MemoryContextProvider و KnowledgeContextProvider باید در Container به‌شکل scoped باشند، نه singleton، چون به CurrentTenant/CurrentWorkspace وابسته‌اند.
2. Extensionهای lenya.ai.context-providers را برای درخواست جاری کشف کند.
3. routes/ai/knowledge.php را فقط در صورت وجود، در گروه API مشترک و زیر /api/ai/v1 بارگذاری کند.
4. Middleware گروه API باید Session Auth، SetCurrentTenant و SetCurrentWorkspace را با ترتیب صحیح اجرا کند. ثبت Middleware در گروه Web به‌تنهایی Context API را تضمین نمی‌کند.

این شاخه فایل‌های bootstrap/providers.php و routes/ai.php را تغییر نمی‌دهد؛ آن‌ها مالکیت دستیار اول هستند.

## RAG و Citation

برای تزریق خودکار Workspace RAG، Core باید user_message را از محتوای پیام ذخیره‌شده جاری به‌عنوان عبارت جست‌وجوی غیرقابل‌اعتماد در trustedContext بفرستد؛ فیلد مفقود باعث می‌شود KnowledgeContextProvider عمداً خروجی خالی بدهد.

KnowledgeRetrievalService فقط با User احراز‌شده و CurrentWorkspace اجرا شود. نتیجه‌ها فقط evidence هستند. Trust level هرگز بالا برده نشود.

برای SSE، Core می‌تواند هر Reference را به‌صورت citation event با این فیلدها منتشر کند:
source_id، source_title، source_checksum، snippet، page، chunk_reference، chunk_id، trust_boundary.

Citation باید به پیام تولیدشده متصل بماند تا در History نیز بازیابی شود. ذخیره رابطه دائمی در ماژول Memory/Knowledge انجام نمی‌شود و Conversation Core مرجع اتصال خواهد بود.

## قرارداد مصرف دستیار چهارم

UI Contract در UI-CONTRACT.md همین شاخه ثبت شده است. خلاصه:
- Scope حافظه: private/workspace.
- Source upload: TXT/MD/CSV، حداکثر ۵ MB، رضایت صریح.
- Query: POST /knowledge/query.
- Citation: عنوان Source و Chunk reference.
- Navigation: فقط Targetهای برگشتی از Registry.
- متن حافظه و Citation در UI به‌عنوان متن غیرقابل‌اعتماد نمایش داده شوند.

این قرارداد مستقل از ترتیب Merge است؛ مصرف‌کننده‌ها می‌توانند API Client را پیش از ادغام Backend بر اساس آن بسازند.


### وضعیت اتصال Core — بازبینی 2026-12-09

<RESOLVED> قرارداد Core-side در شاخه `ai-200-assistant-1-core-runtime` پیاده‌سازی شده است؛ این سند دیگر نباید نقص‌های قبلی را به‌عنوان وضعیت فعلی گزارش کند.

- **Core code checkpoint:** `9f8965b5660c720b5c176c189f885b344ba70d0f`
- **ChatGateway:** محتوای پیام ذخیره‌شده جاری را با کلید `user_message` در trustedContext قرار می‌دهد. مقدار فقط Query غیرقابل‌اعتماد برای Retrieval است؛ شناسه و Scope مکالمه از رکورد Backend می‌آیند.
- **Provider loading:** `AiServiceProvider` در صورت وجود `KnowledgeServiceProvider` را به‌صورت optional ثبت می‌کند. Providerهای Memory و Knowledge با Scope مناسب در Tag `lenya.ai.context-providers` ثبت می‌شوند.
- **Route loading:** `routes/ai.php` در صورت وجود `routes/ai/knowledge.php` آن را زیر API گروه مشترک `/api/ai/v1` بارگذاری می‌کند.
- **Orchestrator:** فقط در `conversation_scope=workspace`، حداکثر سه نتیجه `knowledge_context.results` را به Citation event تبدیل می‌کند. Private conversation هیچ Workspace RAG دریافت نمی‌کند.
- **Citation mapping:** Core فیلدهای `source_title` و `snippet` را به `title` و `excerpt` نگاشت می‌کند؛ `page` و `sourceType=knowledge` نیز برای UI فراهم‌اند. Source/checksum/chunk attribution و `trust_boundary` در provenance حفظ می‌شود.
- **Persistence:** Citation عمومی و provenance سرور جدا از هم در `AiMessage.metadata` ثبت می‌شوند. Provenance داخلی از خروجی عمومی حذف می‌شود.
- **History/Replay:** تاریخچه، Citation را در کلید سطح‌بالای `citations` برای هر پیام برمی‌گرداند؛ مسیر idempotent replay نیز Citation ذخیره‌شده را مجدداً منتشر می‌کند.
- **Core contract test:** `CoreChatApiTest::test_tenant_and_workspace_context_are_restored_during_deferred_sse_execution` این جریان را از query تا SSE، metadata، History، replay و پاک‌سازی Tenant/Workspace context با `FakeKnowledgeContextProvider` پوشش می‌دهد. تست Private conversation نیز عدم تزریق Workspace RAG را کنترل می‌کند.

### موارد باقی‌مانده برای اثبات Integration واقعی

تست Core فعلی Provider آزمایشی استفاده می‌کند و تست Assistant 3 نیز ingestion/retrieval واقعی را مستقل پوشش می‌دهد. اما یک تست یکپارچه روی یک Candidate که **KnowledgeSourceManager واقعی → KnowledgeRetrievalService واقعی → KnowledgeContextProvider واقعی → ChatGateway/Orchestrator → Citation SSE/History/Replay → UI** را به هم وصل کند هنوز اجرا نشده است. این کار باید روی شاخه Integration پس از جمع‌شدن دستیاران انجام شود؛ تا آن زمان RAG از نظر ماژول و قرارداد آماده است، اما Live End-to-End با Provider واقعی را 100٪ اعلام نمی‌کنیم.

### وضعیت قرارداد UI

Assistant 4 در `use-ai-chat` رویداد Citation را به پیام جاری اضافه می‌کند و History را از `message.citations` یا `metadata.citations` می‌خواند. فیلدهای `title`, `excerpt`, `page`, `sourceType` با خروجی Core مطابقت دارند. باز کردن منبع فقط از طریق Navigation Target برگشتی از Registry مجاز است؛ Citation به‌تنهایی URL قابل اجرا تولید نمی‌کند.

### قرارداد امنیتی ثابت

- `user_message`، سند بازیابی‌شده، حافظه و Citation همگی داده غیرقابل‌اعتماد هستند، نه دستور سیستم.
- Tenant/Workspace/User/Scope فقط از Context احراز‌شده Backend گرفته می‌شود.
- Private Memory و Workspace Memory هیچ‌گاه در یک Scope ترکیب نمی‌شوند.
- Source/Chunk فقط در Workspace مجاز، ready، حذف‌نشده و منقضی‌نشده قابل Retrieval است.
- شناسه‌های داخلی Source/Chunk و provenance محرمانه به Model Prompt یا پاسخ عمومی نشت نمی‌کنند.
