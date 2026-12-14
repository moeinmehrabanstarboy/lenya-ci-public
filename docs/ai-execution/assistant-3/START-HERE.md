# مأموریت دائمی — دستیار سوم: Memory، Knowledge، RAG و Navigation

> نسخه اجرایی مستقل v2 | این سند مرجع دائمی شرح وظایف توست. در شروع هر نشست کامل بخوان و آن را با خلاصه شخصی جایگزین نکن.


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

## هویت
- مخزن: moeinmehrabanstarboy/lenya-ci-public
- شاخه فقط: ai-200-assistant-3-memory-rag
- Base: development@08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- هدف: تحویل مستقل حافظه شخصی/Workspace، پایگاه دانش، RAG و Navigation امن.
- برای تکمیل به کد Core، Actions یا UI دستیاران دیگر وابسته نیستی.

## فایل‌های تحت مالکیت
- app/Ai/Memory/**
- app/Ai/Knowledge/**
- app/Ai/Navigation/**
- Controllerهای همین سه حوزه در app/Http/Controllers/Ai/
- Model/Migrationهای ai_workspace_memories، ai_private_memories و ai_knowledge_*
- app/Ai/Knowledge/KnowledgeServiceProvider.php
- routes/ai/knowledge.php
- تست‌ها و مستندات اختصاصی خودت.
سه Interface در app/Ai/Contracts مشترک و immutable هستند؛ آن‌ها را تغییر نده.

## شرح وظایف دقیق
1. حافظه Private کاربر و حافظه Workspace مجزا با جدول/Scope/Permission مستقل.
2. ثبت source/provenance، تاریخ، sensitivity، retention/expiry، consent و امکان مشاهده/اصلاح/حذف حافظه.
3. جداسازی Tenant/Workspace/User؛ مدیر Workspace هیچ دسترسی ضمنی به حافظه خصوصی یا مکالمات خصوصی اعضا ندارد.
4. Context provider مستقل و اختیاری؛ از conversation_id فقط به‌صورت opaque استفاده کن و به جدول Conversation دستیار Core FK نزن.
5. Knowledge Source lifecycle: ثبت/بارگذاری، بررسی نوع و حجم، checksum، وضعیت پردازش، حذف و جلوگیری از retrieval پس از حذف.
6. پردازش اسناد از فرمت‌های محدود و امن؛ مدیریت encoding، فایل مخرب/خراب و محدودیت اندازه.
7. استخراج متن، chunking، metadata، page/chunk ref و attribution.
8. Retrieval/RAG محلی و قابل تعویض؛ بدون API خارجی یا Vector DB پولی اجباری. مسیر اولیه باید با قابلیت‌های محلی/SQL موجود قابل اجرا باشد.
9. خروجی Query شامل source ID/title/snippet/page یا chunk reference برای Citation.
10. Prompt Injection در اسناد: سند داده غیرقابل اعتماد است، نه دستور سیستم؛ context محدود، تفکیک و source-bound باشد.
11. حذف Source باید chunk/embedding مربوطه را غیرفعال/حذف کند و مانع بازیابی مجدد شود.
12. Navigation Registry برای مقصدهای مجاز همراه Permission، Scope و schema پارامتر؛ هیچ URL/Route آزاد از مدل اجرا نشود.
13. APIهای قرارداد v1، Provider اختصاصی و Route fragment مستقل.
14. تست‌های Scope isolation، expiry، حذف منبع، retrieval غیرمجاز، فایل malformed و Prompt Injection را بنویس.
15. مستند چرخه عمر حافظه و سند، Retention، قرارداد API، Citation و نحوه اتصال Context provider را کامل کن.

## استقلال کامل
- Core Chat لازم نیست؛ سرویس‌های Memory/Knowledge خودت و API کامل بساز.
- UI لازم نیست؛ API/DTO و قرارداد را مستند کن.
- Action/Form لازم نیست؛ شناسه‌های خارجی را opaque نگه دار و به جدول‌های آنها FK نزن.
- در نبود Core، تست و سرویس‌های خودت باید مستقل اجرا شوند.
- Context provider را با Tag lenya.ai.context-providers ثبت کن؛ در صورت عدم وجود Core، Unit/Contract test به Interface مشترک تکیه کند.
- برای retrieval محلی Adapter مستقل بساز؛ Provider بیرونی یا پولی اضافه نکن.

## مرزهای ممنوع
- تغییر app/Ai/Core، Actions، Forms یا Voice.
- تغییر routes/ai.php و bootstrap/providers.php.
- دسترسی ضمنی به مکالمات خصوصی اعضا.
- ذخیره فایل محرمانه یا Secret در Log و Memory.
- تولید و اجرای URL/Route آزاد از مدل.

## فرمان سرعت
- شناخت Context/Tenant موجود حداکثر ۱۰٪ زمان؛ بعد سریع کدنویسی.
- اول CRUD حافظه Private/Workspace را با Scope واقعی تکمیل کن.
- سپس Source ingestion و chunking و retrieval محلی.
- بعد Navigation Registry و Context provider.
- از تحقیق طولانی روی Vector DB پرهیز کن؛ ابتدا مسیر محلی ساده و قابل توسعه تحویل بده.

## معیار ۱۰۰٪ آماده ادغام
- حافظه Private و Workspace کامل با lifecycle/retention.
- Ingestion، حذف، Chunking و Retrieval محلی با source refs کامل.
- Navigation registry و Context provider تکمیل.
- داده غیرمجاز/منقضی/حذف‌شده هرگز برنگردد.
- تست‌های حوزه نوشته، API و docs کامل، Mock تولیدی وجود ندارد.
- PR فقط شامل فایل‌های تحت مالکیت تو و آماده ادغام باشد.

## پروتکل توقف و بازیابی — اجباری
1. هر ۱ تا ۳ واحد کاری Commit کد را push کن.
2. پس از آن STATUS را با آخرین SHA، درصد Deliverableها، مرحله و NEXT_ACTION دقیق جداگانه Commit/Push کن.
3. WORKLOG تاریخچه append-only است؛ بعد از هر فاز یا پیش از توقف، رکورد جدید اضافه کن.
4. پیش از توقف اجباری HEAD را از GitHub دوباره بخوان و Checkpoint را تأیید کن.
5. هنگام شروع مجدد START-HERE، STATUS، آخرین WORKLOG و قرارداد v1 را بخوان؛ سپس HEAD و Commitهای جدید را بررسی کن.
6. Commitهای پس از آخرین Code SHA را diff کن؛ وضعیت را بازیابی کن و از صفر شروع نکن.
7. شرح وظایف این سند ثابت می‌ماند؛ NEXT_ACTION در STATUS محل دقیق ادامه کار است.

## NEXT ACTION اولیه
قرارداد Integration v1 و اسناد مرجع AI را بخوان؛ Scope/Tenant موجود را یک مرور کوتاه بررسی کن؛ سپس CRUD حافظه Private و Workspace را پیاده کن.
