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
