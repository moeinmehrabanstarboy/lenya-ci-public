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
