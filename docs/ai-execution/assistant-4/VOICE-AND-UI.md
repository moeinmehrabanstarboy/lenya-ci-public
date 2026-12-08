# UI و Voice — دستیار چهارم

## Routeهای متعلق به این ماژول

- صفحه Inertia: `GET /ai` با component برابر `ai/index`.
- Fragment صفحه: `routes/ai/ui.php`؛ Core loader آن را جداگانه زیر Web/Auth group بارگذاری می‌کند.
- Fragment صوت: `routes/ai/voice.php`؛ Core loader آن را زیر API prefix و Middleware مشترک بارگذاری می‌کند.
- Endpoint پایه API: `/api/ai/v1`.

این ماژول `routes/ai.php`، `routes/api.php`، `routes/web.php`، `bootstrap/providers.php` یا Layout/Sidebar عمومی را تغییر نمی‌دهد.

## Chat client

- فهرست و ساخت مکالمه: `GET/POST /conversations`.
- دریافت/حذف مکالمه: `GET/DELETE /conversations/{conversation}`.
- ارسال پیام: `POST /conversations/{conversation}/messages` با `content` و `client_request_id`.
- جریان SSE از eventهای نسخه v1 شامل `message.delta`، `extension.started`، `action.preview_ready`، `citation`، `message.completed` و `error` استفاده می‌کند.
- تمام درخواست‌ها same-origin، دارای Session و CSRF هستند؛ هیچ درخواست AI به دامنه خارجی ارسال نمی‌شود.

## Push-to-talk

- مرورگر فقط در اثر نگه‌داشتن دکمه میکروفون `getUserMedia` را فراخوانی می‌کند.
- رهاکردن دکمه ضبط را متوقف می‌کند؛ لغو، تمام Trackهای MediaStream را می‌بندد.
- متن تشخیص‌داده‌شده فقط وارد Composer می‌شود و بدون اقدام جداگانه کاربر ارسال نخواهد شد.
- در هنگام بسته‌بودن Composer یا ارسال پیام، ضبط غیرفعال است.
- Audio در برنامه یا دیتابیس نگهداری نمی‌شود؛ فایل موقت مرورگر فقط به endpoint محلی ارسال می‌شود و سمت PHP از فایل موقت آپلود استفاده می‌کند.

## Local ASR/TTS

متغیرهای محیطی سمت سرور:

- `AI_VOICE_ASR_URL=http://127.0.0.1:8001/v1/audio/transcriptions`
- `AI_VOICE_TTS_URL=http://127.0.0.1:8002/v1/audio/speech`
- `AI_VOICE_TIMEOUT=60`
- `AI_VOICE_CONNECT_TIMEOUT=5`
- `AI_VOICE_ALLOWED_HOSTS=localhost,whisper,tts` (فقط نام میزبان‌های دقیقاً مورداعتماد مدیر؛ جداشده با کاما)

Endpoint می‌تواند از loopback، شبکه خصوصی RFC1918، IPv6 loopback/ULA یا نام میزبان دقیقاً موجود در `AI_VOICE_ALLOWED_HOSTS` استفاده کند. نام‌های DNS عمومی، suffixهای عمومی/داخلی مانند `.internal` یا `.lan` و hostnameهای تک‌برچسبِ تعریف‌نشده به‌طور خودکار پذیرفته نمی‌شوند؛ wildcard پشتیبانی نمی‌شود. URL عمومی رد می‌شود و redirect دنبال نمی‌شود. این allowlist تنظیم مدیریتی است و نباید از ورودی کاربر یا مدل ساخته شود. سرویس ASR باید Multipart field برابر `file` و خروجی JSON با `text` یا `transcript` بپذیرد. سرویس TTS باید JSON شامل `input`، `language` و `format` بپذیرد و صوت WAV برگرداند.

هیچ مدل یا Runtime مشخصی از پیش قطعی نیست؛ Whisper/Faster-Whisper و TTS فارسی باید با Benchmark و بررسی مجوز انتخاب شوند.

## قرارداد Voice

- `POST /voice/transcriptions`: Multipart `audio`؛ خروجی JSON حاوی `data.transcript`.
- `POST /voice/speech`: JSON با `text`؛ خروجی باینری `audio/wav` و `Cache-Control: no-store`.
- `DELETE /voice/sessions/{session}`: پایان idempotent نشست stateless؛ Audio persist نمی‌شود.

## وضعیت

این پیاده‌سازی Adapter محلی و UI را فراهم می‌کند، نه خود ASR/TTS model server را. نبود endpoint محلی باید با خطای امن 503 نمایش داده شود. تست کیفیت فارسی، WER، تلفظ، سرعت و ظرفیت صوتی برای مرحله Benchmark/QA باقی می‌ماند.
