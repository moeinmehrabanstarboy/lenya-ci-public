# WORKLOG — دستیار چهارم

این فایل تاریخچه append-only است. هر رکورد باید UTC، Code SHA، تغییرات، Deliverableهای تکمیل‌شده و NEXT_ACTION را ثبت کند.

## 2026-12-07 — ایجاد مأموریت مستقل v2
- Branch: ai-200-assistant-4-ui-voice
- Base: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- مأموریت پایدار UI/Voice و مرزهای فایل ثبت شد.
- قرارداد Integration v1 و Interfaceهای مشترک در شاخه موجود است.
- پیشرفت اجرایی: 0٪.
- NEXT_ACTION: مطابق STATUS.md.

## 2026-12-07 — تکمیل بازنویسی مأموریت مستقل v2 و پروتکل Resume

- شرح وظایف ثابت در START-HERE کامل و اختصاصی این دستیار ثبت شد.
- PROMPT.md برای شروع سریع ایجاد شد و دستیار را ملزم می‌کند قبل از توسعه شرح وظایف کامل را بخواند.
- STATUS.md چک‌لیست Deliverableها، درصد واقعی و NEXT_ACTION دقیق را نگه می‌دارد.
- قرارداد INTEGRATION-CONTRACTS-v1 و Interfaceهای مشترک در هر چهار شاخه همسان ثبت شدند.
- پروتکل توقف: Commit کد، سپس Commit جداگانه STATUS و ثبت WORKLOG؛ قبل از توقف GitHub HEAD بررسی شود.
- پروتکل Resume: خواندن START-HERE/STATUS/WORKLOG، بررسی HEAD و Commitهای بعد از آخرین Code SHA، بازیابی تغییرات و ادامه دقیق از NEXT_ACTION؛ شروع از صفر ممنوع.
- استقلال: وابستگی به شاخه دیگر با Adapter و Contract test حل می‌شود؛ انتظار برای Merge ممنوع.
- وضعیت پیاده‌سازی اجرایی همچنان 0٪ است؛ فقط مأموریت و اسناد هماهنگی آماده شده‌اند.
- تست‌های امنیتی، بار و CI جامع برای QA نهایی موکول شده‌اند.
- NEXT_ACTION: مطابق STATUS.md همین شاخه.

## 2026-12-08 — Commit کد UI foundation
- Branch: ai-200-assistant-4-ui-voice
- Code SHA: 2bbd47a9be53d1aae6dcdb80af6672661c37b59b
- صفحه مستقل Inertia در resources/js/pages/ai/index.tsx و Route fragment در routes/ai/ui.php اضافه شد.
- پنل شناور به‌صورت Shell محدود در App/Settings layout chain متصل شد؛ Layout و Sidebar عمومی تغییر نکردند.
- Chat API client، SSE parser، hook تاریخچه/گفتگو، Composer، نمایش Citation، Preview Action و Form Draft اضافه شدند.
- Interfaceهای مشترک app/Ai/Contracts و Providerهای سایر دستیارها تغییر نکردند.
- تست‌ها هنوز اجرا نشده‌اند؛ Workflow run برای این Commit مشاهده نشد.
- پیشرفت محافظه‌کارانه: 18٪.
- NEXT_ACTION: Push-to-talk و Local Voice backend را بساز؛ سپس Feature/Contract tests و مستندات را اضافه کن.

## 2026-12-08 — Push-to-talk و Local Voice adapter
- Branch: ai-200-assistant-4-ui-voice
- Code SHA: 08225c8102427c2b22bc5e9ce0d70011e0bd753b
- use-push-to-talk.ts اضافه شد؛ getUserMedia فقط پس از نگه‌داشتن دکمه/کنترل صریح کاربر فراخوانی می‌شود.
- ضبط با رهاکردن، لغو یا خروج کامپوننت متوقف می‌شود و MediaStream trackها بسته می‌شوند.
- Transcript به Composer افزوده می‌شود و auto-submit ندارد.
- LocalVoiceProvider مطابق AiVoiceProvider با endpoint allowlist محلی/خصوصی، عدم دنبال‌کردن redirect و ASR/TTS local HTTP adapter اضافه شد.
- VoiceController با validation، پاسخ safe envelope، log redacted، عدم نگهداری Audio و پاسخ TTS با no-store اضافه شد.
- VoiceServiceProvider و tag lenya.ai.voice-providers، config/ai_voice.php و routes/ai/voice.php اضافه شدند.
- VOICE-AND-UI.md جزئیات راه‌اندازی endpointهای محلی و محدودیت‌های Benchmark را مستند می‌کند.
- تست‌های Unit/Frontend هنوز اضافه یا اجرا نشده‌اند؛ Workflow run برای Commit کد گزارش نشد.
- پیشرفت محافظه‌کارانه: 29٪.
- NEXT_ACTION: TTS playback با شروع دستی کاربر؛ سپس Frontend/Voice Contract tests و اجرای TypeScript/build.


## 2026-12-08 — TTS playback، تست‌ها و CI remediation
- Code SHA: c6fd14abf7e72090b7be9a7a27f6dbcf9eb909c9: TTS only after user click, native audio controls, Audio URL cleanup, frontend contracts, PHP LocalVoiceProvider tests.
- Code SHA: aa3cd5450a98856e0b566508e702af5f628f31a4: corrected static assertions to match template-literal API paths.
- Code SHA: 982082eb8e9ab1c06a4c833e86110a35e5916733: added full-page link in floating panel, restricted local TTS response to WAV, and fixed PTT cancellation during permission prompt.
- Code SHA: 1c8a9b4427cf606f8650c782b437cfc88d920f0f: Pint style-only fixes to shared interface docblocks and own Provider/Tests; no interface signatures or semantics changed.
- PR: #80 (draft) to development; mergeable true on last inspection; deliberately not merged.
- CI from PR run at head aa3cd545: SQLite non-Moadian feature suites passed; SQLite migrations rollback/reapply passed; dependency security audits passed; static quality failed on five Pint formatting issues. Frontend contract and build steps were skipped due static-check failure. Payment/MySQL jobs were cancelled in that run. No CI run was returned for the later HEAD; reopen PR to re-trigger.
- Tests written: tests/Frontend/Assistant4/vertical-ux-contract.test.mjs; tests/Unit/Ai/Voice/LocalVoiceProviderTest.php.
- Tests for our new module are not yet confirmed executed.
- Conservative completion estimate: 36%.
- NEXT_ACTION: reopen draft PR #80 (do not merge) to trigger the full validation workflow on current HEAD; fix any remaining static/type/frontend/PHP issues.


## 2026-12-09 — ارزیابی کامل A4 و ثبت شواهد واقعی CI

- **Code/CI HEAD:** `9e598b8f2070700b4fa3205258646e283050ab58`; تغییر فعلی این checkpoint فقط STATUS/WORKLOG است.
- **UI source review:** `/ai` page و AssistantShell واقعاً به Inertia app/layout متصل‌اند؛ API client و useAiChat برای conversation CRUD/history، SSE، retry/stop، memory/knowledge, navigation, forms/actions, citations و voice به endpointهای same-origin متصل هستند.
- **Frontend validation:** run `48085350937` PASS؛ frontend static contract suite تعداد 27 تست و 0 شکست؛ formatter و Pint روی 7 فایل PHP موفق؛ `npm run check -- --no-fmt` و `npm run types:check` / `tsc --noEmit` موفق؛ Vite production build موفق.
- **Voice PHP tests:** `LocalVoiceProviderTest` تعداد 8 تست و 16 assertion موفق؛ موارد public endpoint/metadata host/redirect/WAV و endpoint محلی پوشش داده شده‌اند.
- **MySQL 8.4 full suite:** run `48085350852` موفق؛ 918 پاس، یک Skip، 7,132 assertion؛ rollback/reapply مهاجرت‌های اخیر موفق.
- **Full SQLite suite:** run `48085351444` شکست: 681 تست، 5,239 assertion، 5 error، 15 failure و 13 skipped. خطاها در Project Accounting/Audit و شکست‌ها در Financial/Manufacturing/Operations هستند؛ نه تست اختصاصی A4.
- **Security:** Security Audit run `48085351071` به علت Draft بودن PR #80 skipped؛ هیچ ادعای PASS وجود ندارد.
- **UX verification limits:** browser/device E2E، visual inspection واقعی، axe accessibility و permission/recording test در مرورگر اجرا نشده‌اند.
- **Voice verification limits:** LocalVoiceProvider adapter و تست‌های fake HTTP وجود دارند، اما ASR/TTS model server، Persian WER/quality benchmark و performance روی سخت‌افزار هدف هنوز نصب/اجرا نشده‌اند.
- **Action/Form:** UI به APIهای approval/execute با snapshot hash و form draft/update/preview متصل است؛ integration Candidate با Assistant 2 برای تأیید endpoint response و backend واقعی لازم است.
- **Citation:** UI فیلدهای title/excerpt/page/sourceType را normalize و نمایش می‌دهد؛ navigation فقط از target سروری مجاز و same-origin استفاده می‌کند.
- **Progress:** 90% implementation readiness؛ 70% integration/final QA readiness. این اعداد تست مرورگری/Voice/Production را پوشش‌داده‌شده فرض نمی‌کنند.
- **Git safety:** PR #80 همچنان Draft و باز است؛ شاخه‌های source، development و main دست‌نخورده‌اند؛ merge/rebase/force push یا حذف Branch انجام نشده است.
- **NEXT ACTION:** انتقال source به Candidate مستقل پس از A1/A3، سپس Integration با A2 Tools/Forms و اجرای E2E/Browser/Security suite.


## 2026-12-12 — بازطراحی جریان مکالمهٔ صوتی

- عیب تجربهٔ قبلی: دریافت پیوستهٔ PCM در تمام جلسه، ابهام در پایان مکث/جمله و ارسال خودکار متن نهایی‌شده توسط VAD.
- تغییر UX: جریان نوبت‌محور با دکمه‌های «شروع صحبت»، «پایان صحبت»، «ارسال به دستیار»، «ادامه صحبت»، «توقف پاسخ» و «قطع پاسخ و صحبت جدید».
- PCM فقط در بازه‌ای که کاربر صریحاً شروع کرده ارسال می‌شود. متن نهایی ابتدا در پیش‌نویس بازبینی/ویرایش می‌شود.
- تغییر پروتکل WebSocket: فرمان utterance.finish نوبت صوتی باز را می‌بندد؛ سرور پس از اتمام ASR رخداد utterance.finished را می‌فرستد.
- تست‌های مرورگر و round-trip صوتی برای مرز دستی نوبت به‌روزرسانی شدند. اجرای CI/مدل واقعی روی دستگاه کاربر پس از این commit باقی است.


## 2026-12-12 — اصلاح انتقال ASR موقت و راهنمای Push-to-talk

- نتیجهٔ ASR موقت اکنون در task مستقل همان شناسه ارسال می‌شود؛ پاک‌شدن بافر/شناسهٔ utterance هنگام پایان دستی باعث حذف نتیجهٔ درحال‌پردازش نمی‌شود.
- task نهایی ASR منتظر task موقت همان لحظه می‌ماند تا `transcript.partial` پیش از `transcript.final` برسد. انتظار در task پس‌زمینه انجام می‌شود و حلقهٔ دریافت WebSocket برای درخواست TTS مسدود نمی‌شود.
- Push-to-talk در وضعیت‌های انتظار اجازه، ضبط و تبدیل گفتار، راهنمای زندهٔ مشخص دارد. دکمهٔ شروع جلسه فقط زمانی نمایش داده می‌شود که جلسه فعال نیست؛ نام‌های دسترس‌پذیر با متن نمایشی منطبق‌اند.
- این اصلاح پس از شناسایی شکست CI در سناریوی ASR کند اضافه شد؛ اجرای مجدد Piper/Whisper و Browser QA روی HEAD جدید لازم است.


### اصلاح تکمیل partial ASR — 2026-12-12

- VAD برای partial transcript اکنون یک دنبالهٔ سکوت کوتاه فقط در نسخهٔ تحلیلی waveform می‌بیند و `min_silence_duration_ms` کوتاه‌تر دارد؛ نمونهٔ اصلی PCM و مسیر ASR نهایی بدون padding باقی می‌ماند.
- تست مرورگر پس از barge-in رخداد `speech.started` نوبت دوم را مطابق پروتکل شبیه‌سازی می‌کند.
- قراردادهای frontend برای دکمهٔ شروع جلسه و پایان جلسه با UI جدید هماهنگ شدند؛ assertionهای قدیمی toggle حذف شدند.
- اجرای دوبارهٔ Piper/Whisper، Browser QA و قراردادهای frontend روی HEAD جدید لازم است.


## 2026-12-12 — پایدارسازی decoding و latency گفتار فارسی — 2026-12-12

- پروفایل decoding در ASR مستقیم و WebSocket یکسان شد: `temperature=0.0`، `condition_on_previous_text=False` و یک prompt کوتاهِ عمومی برای واژگان کسب‌وکاری فارسی.
- ASR نهایی با beam size 5 باقی می‌ماند؛ partial با beam size 1 سبک‌تر شده تا فقط پیش‌نمایش بماند و هزینهٔ پردازش موازی کاهش یابد.
- pre-roll آغاز گفتار از ۳۲۰ به ۸۰۰ میلی‌ثانیه افزایش یافت تا هجاهای کم‌انرژی ابتدای جمله حذف نشوند. آستانهٔ انرژی و شرط شش فریم آغاز گفتار تغییر نکرده‌اند.
- تولید partial به حداقل ۳٫۵ ثانیه صوت و فاصلهٔ ۴ ثانیه‌ای محدود شد تا قفل مدل ASR کمتر بین پردازش‌های تکراری جابه‌جا شود.
- benchmark قبلی WebSocket نوسان WER بین ۰٫۵۰۰ تا ۰٫۷۰۸ و latency نهایی حدود ۹٫۶ تا ۲۰٫۷ ثانیه نشان داد؛ بنابراین کیفیت/سرعت نهایی هنوز تأییدشده نیست و باید با CI جدید سنجیده شود.


## 2026-12-12 — محدودسازی partial تکراری و اندازه‌گیری latency — 2026-12-12

- بر اساس CI، WER مستقیم فارسی به `0.158` و WER نهایی WebSocket به `0.417` رسید؛ هر دو زیر آستانهٔ ۰٫۵۵ هستند.
- latency نهایی WebSocket در همان اجرا حدود `20.1s` بود، زیرا یک نوبت می‌توانست چند partial task متوالی بسازد و ASR نهایی پشت آخرین task منتظر بماند.
- زمان‌بندی partial اکنون به حداکثر یک اجرا در هر utterance محدود شده است؛ partial فقط پیش‌نمایش است، متن نهایی همچنان با decoding دقیق‌تر beam=5 تولید می‌شود.
- معیار پذیرش بعدی: حفظ WER زیر ۰٫۵۵، یک partial در هر نوبت و کاهش latency نهایی نسبت به ۲۰ ثانیه. نتیجه هنوز در انتظار CI جدید است.


## 2026-12-12 — benchmark جدید ASR زنده — 2026-12-12

- ASR مستقیم: WER برابر `0.105`، میانگین Piper حدود `75ms` و میانگین ASR حدود `3793ms`.
- WebSocket زنده: WER نهایی برابر `0.208`، latency پایان نوبت `6634ms`، یک partial در هر نوبت، overlap واقعی ASR/TTS و replay rejection موفق.
- partial با WER برابر `0.792` فقط یک پیش‌نمایش موقت است و به‌عنوان متن نهایی ارسال نمی‌شود؛ WER پذیرش مربوط به transcript نهایی است.
- این اعداد از یک اجرای CI روی Piper/Whisper محلی CPU به دست آمده‌اند و benchmark عملکرد همهٔ دستگاه‌های کاربر محسوب نمی‌شوند.
