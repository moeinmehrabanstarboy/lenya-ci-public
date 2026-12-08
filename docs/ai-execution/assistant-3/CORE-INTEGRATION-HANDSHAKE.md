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
