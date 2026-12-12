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

## الگوی جدید گفت‌وگوی صوتی نوبت‌محور

جلسهٔ Live دیگر به‌صورت پیوسته میکروفون را به سرویس نمی‌فرستد و سکوت را پایان پیام تلقی نمی‌کند. چرخهٔ کاربر صریح است:

1. شروع جلسه و دریافت اجازهٔ میکروفون.
2. انتخاب «شروع صحبت»؛ فقط از این لحظه ترک ورودی میکروفون فعال و فریم‌های PCM ارسال می‌شوند. در حالت انتظار و پس از پایان صحبت، ترک ورودی غیرفعال است.
3. انتخاب «پایان صحبت»؛ کلاینت فرمان utterance.finish می‌فرستد و سرور ASR را تا پایان نوبت جمع‌بندی می‌کند.
4. نمایش متن نهایی در بخش بازبینی؛ متن قابل ویرایش است و هنوز به چت ارسال نشده است.
5. «ارسال به دستیار» برای ثبت نوبت؛ یا «ادامه صحبت» برای افزودن بخش دیگر به همان پیش‌نویس.
6. پس از پاسخ متنی/صوتی، نوبت دوباره به کاربر برمی‌گردد. «توقف پاسخ» و «قطع پاسخ و صحبت جدید» برای کنترل پاسخ در دسترس‌اند.

مکث و سکوت دیگر فرمان ارسال نیست. سقف ۱۵ ثانیه‌ای هر قطعه فقط برای محدودکردن اندازهٔ پردازش باقی مانده و در صورت رسیدن به آن، قطعهٔ تشخیص‌داده‌شده به پیش‌نویس نوبت افزوده می‌شود؛ ارسال نهایی همچنان به تأیید کاربر نیاز دارد.

فرمان WebSocket utterance.finish قطعهٔ باز را نهایی می‌کند و رخداد utterance.finished را پس از اتمام کارهای ASR همان لحظه برمی‌گرداند تا متن ناقص وارد مرحلهٔ بازبینی نشود.

## وضعیت

این پیاده‌سازی Adapter محلی و UI را فراهم می‌کند، نه خود ASR/TTS model server را. نبود endpoint محلی باید با خطای امن 503 نمایش داده شود. تست کیفیت فارسی، WER، تلفظ، سرعت و ظرفیت صوتی برای مرحله Benchmark/QA باقی می‌ماند.


### انتقال متن موقت ASR و ترتیب پایان نوبت

- نتیجهٔ ASR موقت اکنون در task مستقل همان شناسه ارسال می‌شود؛ پاک‌شدن بافر/شناسهٔ utterance هنگام پایان دستی باعث حذف نتیجهٔ درحال‌پردازش نمی‌شود.
- task نهایی ASR منتظر task موقت همان لحظه می‌ماند تا `transcript.partial` پیش از `transcript.final` برسد. انتظار در task پس‌زمینه انجام می‌شود و حلقهٔ دریافت WebSocket برای درخواست TTS مسدود نمی‌شود.
- Push-to-talk در وضعیت‌های انتظار اجازه، ضبط و تبدیل گفتار، راهنمای زندهٔ مشخص دارد. دکمهٔ شروع جلسه فقط زمانی نمایش داده می‌شود که جلسه فعال نیست؛ نام‌های دسترس‌پذیر با متن نمایشی منطبق‌اند.
- این اصلاح پس از شناسایی شکست CI در سناریوی ASR کند اضافه شد؛ اجرای مجدد Piper/Whisper و Browser QA روی HEAD جدید لازم است.


### اصلاح تکمیل partial ASR — 2026-12-12

- VAD برای partial transcript اکنون یک دنبالهٔ سکوت کوتاه فقط در نسخهٔ تحلیلی waveform می‌بیند و `min_silence_duration_ms` کوتاه‌تر دارد؛ نمونهٔ اصلی PCM و مسیر ASR نهایی بدون padding باقی می‌ماند.
- تست مرورگر پس از barge-in رخداد `speech.started` نوبت دوم را مطابق پروتکل شبیه‌سازی می‌کند.
- قراردادهای frontend برای دکمهٔ شروع جلسه و پایان جلسه با UI جدید هماهنگ شدند؛ assertionهای قدیمی toggle حذف شدند.
- اجرای دوبارهٔ Piper/Whisper، Browser QA و قراردادهای frontend روی HEAD جدید لازم است.


### تنظیم decoding و latency گفتار فارسی — 2026-12-12

- پروفایل decoding در ASR مستقیم و WebSocket یکسان شد: `temperature=0.0`، `condition_on_previous_text=False` و یک prompt کوتاهِ عمومی برای واژگان کسب‌وکاری فارسی.
- ASR نهایی با beam size 5 باقی می‌ماند؛ partial با beam size 1 سبک‌تر شده تا فقط پیش‌نمایش بماند و هزینهٔ پردازش موازی کاهش یابد.
- pre-roll آغاز گفتار از ۳۲۰ به ۸۰۰ میلی‌ثانیه افزایش یافت تا هجاهای کم‌انرژی ابتدای جمله حذف نشوند. آستانهٔ انرژی و شرط شش فریم آغاز گفتار تغییر نکرده‌اند.
- تولید partial به حداقل ۳٫۵ ثانیه صوت و فاصلهٔ ۴ ثانیه‌ای محدود شد تا قفل مدل ASR کمتر بین پردازش‌های تکراری جابه‌جا شود.
- benchmark قبلی WebSocket نوسان WER بین ۰٫۵۰۰ تا ۰٫۷۰۸ و latency نهایی حدود ۹٫۶ تا ۲۰٫۷ ثانیه نشان داد؛ بنابراین کیفیت/سرعت نهایی هنوز تأییدشده نیست و باید با CI جدید سنجیده شود.
