# LENYA AI — قرارداد یکپارچه‌سازی مستقل چهار شاخه (v1)

تاریخ: 2026-12-07
Base: development@08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
ظرفیت هدف نسخه جاری: ۲۰۰ کاربر فعال هم‌زمان AI

اصل استقلال: هر دستیار همه Deliverableهای مالکیت خودش را مستقل و تا ۱۰۰٪ تکمیل می‌کند. هیچ‌کس منتظر Merge یا کد دیگری نمی‌ماند. اتصال فقط بر اساس API، Schema، Route fragment، Container Tag و Interfaceهای همین سند است.

اصول ثابت:
- Local-first/Self-hosted، فارسی، بدون API پولی AI یا وابستگی Runtime به اینترنت خارجی.
- Laravel مرجع Auth، Tenant، Workspace، Membership، Permission و قواعد تجاری.
- مدل غیرقابل اعتماد است؛ SQL/Shell، URL/Route دلخواه، دسترسی مستقیم DB و Write مستقیم ممنوع.
- عملیات Write فقط Preview → Approval متصل به Snapshot → Execute؛ Idempotency الزامی.
- مکالمه Private و حافظه Workspace مجزا؛ مدیر Workspace دسترسی ضمنی به مکالمات خصوصی ندارد.
- خرابی AI نباید عملیات عادی Lenya را متوقف کند.
- ظرفیت ۲۰۰ تا Load Test نهایی اثبات‌شده نیست.

HTTP: Base path برابر /api/ai/v1 است. Session Auth موجود Lenya را مصرف کن؛ Tenant/Workspace فقط از Context سمت سرور resolve شوند. قالب موفق: {"data":{},"meta":{"request_id":"uuid"},"errors":[]} و قالب خطا: {"data":null,"meta":{"request_id":"uuid"},"errors":[{"code":"stable_code","message":"Safe message"}]}.

دستیار ۱ Core/Chat:
GET /bootstrap؛ GET/POST /conversations؛ GET/DELETE /conversations/{conversation}؛ POST /conversations/{conversation}/messages. پیام client_request_id دارد. SSE eventها: message.started, message.delta, extension.started, action.preview_ready, citation, message.completed, error.

دستیار ۲ Actions/Tools/Forms:
GET /tools؛ POST /actions/preview؛ GET /actions/{action}؛ POST /actions/{action}/approve؛ POST /actions/{action}/execute؛ GET /forms؛ GET /forms/{formKey}؛ POST /forms/{formKey}/drafts؛ PATCH /form-drafts/{draft}؛ POST /form-drafts/{draft}/preview. Approval به User، Workspace، Action، Snapshot/hash و expiry متصل باشد.

دستیار ۳ Memory/Knowledge/Navigation:
GET/POST /memory؛ DELETE /memory/{memory}؛ GET/POST /knowledge/sources؛ DELETE /knowledge/sources/{source}؛ POST /knowledge/query؛ GET /navigation/targets. خروجی RAG Source reference دارد.

دستیار ۴ Voice:
POST /voice/transcriptions (Multipart و فقط با اقدام کاربر)؛ POST /voice/speech؛ DELETE /voice/sessions/{session}. Audio پیش‌فرض نگهداری نشود.

Interfaceهای یکسان در app/Ai/Contracts:
- AiContextProvider::buildContext(array $trustedContext): array
- AiToolProvider::definitions(array $trustedContext): array و preview(string $toolKey, array $arguments, array $trustedContext): array
- AiVoiceProvider::transcribe(string $audioPath, array $options = []): array و synthesize(string $text, array $options = []): iterable|string

Container tags: lenya.ai.context-providers، lenya.ai.tool-providers، lenya.ai.voice-providers. Preview هرگز Write اجرا نمی‌کند. trustedContext فقط از سرور است.

Route ownership:
- دستیار ۱ مالک routes/ai.php، routes/ai/core.php، routes/ai/ui.php، bootstrap/providers.php و Provider مرکزی است. Core loader fragmentهای core/actions/knowledge/voice را زیر API prefix و ui را زیر Web/Auth به صورت optional بارگذاری کند.
- دستیار ۲ فقط routes/ai/actions.php و Provider خودش را ایجاد می‌کند.
- دستیار ۳ فقط routes/ai/knowledge.php و Provider خودش را ایجاد می‌کند.
- دستیار ۴ فقط routes/ai/voice.php و routes/ai/ui.php و Provider خودش را ایجاد می‌کند.
- Providerها: App\Ai\Actions\ActionsServiceProvider، App\Ai\Knowledge\KnowledgeServiceProvider، App\Ai\Voice\VoiceServiceProvider.
- دستیاران ۲ تا ۴ routes/ai.php و bootstrap/providers.php را تغییر ندهند.
- Route fragmentها فقط Route نسبی تعریف کنند، Prefix/Middleware مرکزی را تکرار نکنند.

مالکیت فایل:
- دستیار۱: app/Ai/Core/**، app/Ai/Contracts/**، app/Http/Controllers/Ai/Core/**، Conversation Models/Migrations، app/Providers/AiServiceProvider.php، config/ai.php، routes/ai.php، routes/ai/core.php، routes/ai/ui.php، bootstrap/providers.php.
- دستیار۲: app/Ai/Actions/**، app/Ai/Forms/**، Controller/Model/Migrationهای همین حوزه، routes/ai/actions.php، Provider خودش.
- دستیار۳: app/Ai/Memory/**، app/Ai/Knowledge/**، app/Ai/Navigation/**، Controller/Model/Migrationهای همین حوزه، routes/ai/knowledge.php، Provider خودش.
- دستیار۴: resources/js/pages/ai/**، resources/js/components/ai/**، resources/js/hooks/ai/**، resources/js/lib/ai/**، app/Ai/Voice/**، Controllerهای Voice، routes/ai/voice.php، routes/ai/ui.php، Provider خودش.
- جدول‌های مستقل: Core ai_conversations/ai_messages؛ Actions ai_action_*/ai_form_*؛ Knowledge ai_workspace_memories/ai_private_memories/ai_knowledge_*؛ Voice ترجیحاً بدون جدول دائمی. از FK به جدول حوزه دیگر اجتناب کن.

اگر endpoint/provider دیگری آماده نیست، طبق قرارداد Adapter و Contract test بساز؛ Mock فقط در تست. تکمیل و PR به آماده‌شدن شاخه دیگر وابسته نیست. ترتیب Merge پس از QA مشترک: Core، Actions/Forms، Memory/Knowledge، UI/Voice. اسناد مرجع وارد محصول نمی‌شوند؛ main دست‌نخورده می‌ماند.
