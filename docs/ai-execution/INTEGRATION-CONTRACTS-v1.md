# LENYA AI — قرارداد یکپارچه‌سازی مستقل چهار شاخه (v1)

تاریخ: 2026-12-07  
Base: development@08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98  
ظرفیت هدف محصول: حداقل ۱۰۰۰ کاربر هم‌زمان AI (ظرفیت اثبات‌نشده تا اجرای Load Test)

## اصل استقلال
هر دستیار باید تمام Deliverableهای مالکیت خودش را در شاخه خودش به ۱۰۰٪ برساند. هیچ دستیار منتظر Merge یا کد دستیار دیگر نمی‌ماند. اتصال فقط بر اساس API، Schema، Route fragment، Container Tag و Interfaceهای همین سند است.

## اصول ثابت
- Local-first / Self-hosted، زبان اصلی فارسی، بدون API پولی AI یا وابستگی Runtime به اینترنت خارجی.
- Laravel مرجع نهایی Auth، Tenant، Workspace، Membership، Permission و قواعد تجاری است.
- مدل غیرقابل اعتماد است؛ SQL/Shell دلخواه، Route/URL دلخواه، دسترسی مستقیم به DB و اجرای مستقیم عملیات Write ممنوع.
- عملیات Write فقط از Backend مجاز و با Preview → Approval متصل به Snapshot → Execute؛ Idempotency الزامی.
- مکالمه Private و حافظه Workspace دارای Scope جدا هستند؛ مدیر Workspace دسترسی ضمنی به مکالمات خصوصی اعضا ندارد.
- خرابی AI نباید عملیات عادی غیر AI Lenya را متوقف کند.
- ظرفیت ۱۰۰۰ کاربر هم‌زمان هدف محصول است، نه ادعای ظرفیت فعلی؛ فقط Load Test واقعی با گزارش P95/P99، نرخ خطا و منابع مصرفی می‌تواند آن را تأیید کند.

## قرارداد HTTP
Base path: /api/ai/v1. از Session Auth و Middlewareهای معتبر Lenya استفاده شود. Tenant و Workspace فقط از Context سمت سرور resolve شوند. هویت و مجوز ارسالی مدل/مرورگر قابل اعتماد نیست.

JSON success:
{"data": {}, "meta": {"request_id": "uuid"}, "errors": []}

JSON error:
{"data": null, "meta": {"request_id": "uuid"}, "errors": [{"code": "stable_code", "message": "Safe message"}]}

### دستیار ۱ — Core/Chat
- GET /bootstrap
- GET/POST /conversations
- GET/DELETE /conversations/{conversation}
- POST /conversations/{conversation}/messages
- client_request_id برای جلوگیری از ارسال تکراری الزامی است.
- SSE eventها: message.started, message.delta, extension.started, action.preview_ready, citation, message.completed, error.

### دستیار ۲ — Actions/Tools/Forms
- GET /tools
- POST /actions/preview
- GET /actions/{action}
- POST /actions/{action}/approve
- POST /actions/{action}/execute
- GET /forms و GET /forms/{formKey}
- POST /forms/{formKey}/drafts
- PATCH /form-drafts/{draft}
- POST /form-drafts/{draft}/preview
- Approval به User، Workspace، Action، Snapshot/hash و expiry متصل باشد. تغییر Snapshot تأیید قبلی را باطل می‌کند. Execute باید Idempotent و مقاوم به اجرای هم‌زمان باشد.

### دستیار ۳ — Memory/Knowledge/Navigation
- GET/POST /memory
- DELETE /memory/{memory}
- GET/POST /knowledge/sources
- DELETE /knowledge/sources/{source}
- POST /knowledge/query
- GET /navigation/targets
- Query باید Source reference قابل نمایش برگرداند و فقط از Scope مجاز retrieval کند.

### دستیار ۴ — Voice
- POST /voice/transcriptions (Multipart؛ فقط بعد از اقدام صریح کاربر)
- POST /voice/speech
- DELETE /voice/sessions/{session}
- Audio به‌صورت پیش‌فرض پس از پردازش نگهداری نشود.

## Extension contracts
هر چهار شاخه همین سه Interface را با محتوای یکسان در app/Ai/Contracts نگه می‌دارند:
- App\Ai\Contracts\AiContextProvider: buildContext(array $trustedContext): array
- App\Ai\Contracts\AiToolProvider: definitions(array $trustedContext): array و preview(string $toolKey, array $arguments, array $trustedContext): array
- App\Ai\Contracts\AiVoiceProvider: transcribe(string $audioPath, array $options = []): array و synthesize(string $text, array $options = []): iterable|string

Container tags:
- lenya.ai.context-providers
- lenya.ai.tool-providers
- lenya.ai.voice-providers

Tool preview هرگز نباید Write را اجرا کند. فقط Action module چرخه Approval و Execute را کنترل می‌کند. trustedContext فقط از سرور ساخته می‌شود. سه Interface کپی‌شده در شاخه‌ها immutable هستند؛ تغییر آن‌ها فقط با هماهنگی مالک محصول/معمار ادغام مجاز است.

## Route و Provider
- دستیار ۱ مالک routes/ai.php، routes/ai/core.php، bootstrap/providers.php و Provider مرکزی است.
- دستیار ۴ مالک routes/ai/ui.php و routes/ai/voice.php.
- دستیار ۲ فقط routes/ai/actions.php و Provider خودش را ایجاد می‌کند.
- دستیار ۳ فقط routes/ai/knowledge.php و Provider خودش را ایجاد می‌کند.
- Core loader fragmentهای core/actions/knowledge/voice را به‌شکل optional زیر API prefix و Middleware مشترک بارگذاری کند؛ ui.php را جداگانه زیر Web/Auth group بارگذاری کند.
- Providerهای اختصاصی: App\Ai\Actions\ActionsServiceProvider، App\Ai\Knowledge\KnowledgeServiceProvider، App\Ai\Voice\VoiceServiceProvider.
- دستیاران ۲ تا ۴ bootstrap/providers.php و routes/ai.php را تغییر ندهند. Core Provider، Providerهای اختیاری را فقط در صورت موجودبودن ثبت کند.
- Route fragmentها فقط Route نسبی تعریف کنند؛ Prefix و Middleware مرکزی را تکرار نکنند.

## مرز فایل‌ها
- دستیار ۱: app/Ai/Core/**، app/Ai/Contracts/** (نسخه مرجع و ثابت)، app/Http/Controllers/Ai/Core/**، Conversation Models/Migrations، app/Providers/AiServiceProvider.php، config/ai.php، routes/ai.php، routes/ai/core.php، bootstrap/providers.php.
- دستیار ۲: app/Ai/Actions/**، app/Ai/Forms/**، Controller/Model/Migrationهای همین حوزه، routes/ai/actions.php، Provider خودش.
- دستیار ۳: app/Ai/Memory/**، app/Ai/Knowledge/**، app/Ai/Navigation/**، Controller/Model/Migrationهای همین حوزه، routes/ai/knowledge.php، Provider خودش.
- دستیار ۴: resources/js/pages/ai/**، resources/js/components/ai/**، resources/js/hooks/ai/**، resources/js/lib/ai/**، app/Ai/Voice/**، Controllerهای Voice، routes/ai/voice.php، routes/ai/ui.php، Provider خودش.
- نام جدول‌ها باید مستقل باشند: Core ai_conversations و ai_messages؛ Actions ai_action_* و ai_form_*؛ Knowledge ai_workspace_memories، ai_private_memories و ai_knowledge_*؛ Voice ترجیحاً بدون جدول دائمی.
- از Foreign Key به جدول‌های حوزه دستیار دیگر در branchهای مستقل اجتناب کن.

## قانون عدم انتظار
اگر Endpoint یا Provider شاخه دیگر هنوز موجود نیست، بر اساس قرارداد v1 یک Adapter/API client مستقل و Contract test بساز. Mock فقط در تست مجاز است. تکمیل ۱۰۰٪ و آماده‌سازی PR به آماده‌شدن شاخه دیگر وابسته نیست.

## ادغام
پس از QA مشترک: Core، Actions/Forms، Memory/Knowledge، UI/Voice. ترتیب ادغام وابستگی توسعه نیست. اسناد docs/ai-for-lenya-reference/** هرگز وارد محصول نمی‌شوند. main تا تأیید نهایی مالک محصول دست‌نخورده می‌ماند.
