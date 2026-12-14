## طراحی مرحله‌ای رابط Live Voice — 2026-12-12

- رابط صوتی از کارت وضعیت ساده به صحنهٔ مکالمه تبدیل شد: نشانگر مرکزی متحرک، مسیر چهارمرحله‌ای «اتصال ← نوبت شما ← بازبینی ← نوبت لنیا» و دستور اصلی متناسب با وضعیت فعلی.
- روشن/خاموش‌بودن میکروفون همیشه به‌صورت متنی و دیداری مشخص است؛ میکروفون فقط در مرحلهٔ «صحبت شما» فعال می‌شود.
- متن موقت و متن نهاییِ در انتظار تأیید از هم جدا نمایش داده می‌شوند؛ برچسب «پیش‌نویس ارسال‌نشده» و دکمهٔ «ارسال به دستیار» مرز نهایی ارسال را روشن می‌کنند.
- کنترل‌های «شروع صحبت»، «پایان صحبت»، «توقف پاسخ» و «قطع پاسخ و صحبت جدید» بر اساس مالک نوبت نمایش داده می‌شوند؛ حرکت‌های تزئینی برای تنظیم کاهش حرکت سیستم غیرفعال می‌شوند.
- این تغییر فقط لایهٔ رابط را بازطراحی می‌کند و پروتکل WebSocket، قراردادهای API، منطق تشخیص گفتار و کنترل‌های دسترسی را تغییر نمی‌دهد.
- تأیید نهایی دستگاه هدف همچنان به آزمون واقعی میکروفون، مرورگر، اندازه‌های صفحه و دسترس‌پذیری نیاز دارد.

---

## به‌روزرسانی تجربهٔ گفتار — 2026-12-12

- طرح Live Voice به گفت‌وگوی نوبت‌محور تغییر کرده است: میکروفون در حالت آماده خاموش است؛ کاربر «شروع صحبت» و «پایان صحبت» را جداگانه انتخاب می‌کند.
- متن ASR ابتدا به پیش‌نویس قابل ویرایش می‌رود و فقط با «ارسال به دستیار» به مکالمه تبدیل می‌شود؛ سکوت و مکث هیچ پیامی ارسال نمی‌کند.
- وضعیت‌های «نوبت شما»، «در حال تبدیل»، «بازبینی متن»، «نوبت لنیا» و «پاسخ صوتی» تفکیک شده‌اند؛ توقف پاسخ و قطع پاسخ برای صحبت جدید کنترل مستقل دارند.
- پروتکل WebSocket به فرمان utterance.finish و تأیید utterance.finished گسترش یافته است.
- کد و تست‌ها برای اجرا آمادهٔ اعتبارسنجی هستند؛ تا پیش از سبزشدن CI و آزمون واقعی میکروفون/مدل محلی، این تغییر را تأییدشدهٔ نهایی تلقی نکنید.

---

## Development integration update — 2026-12-12

This note describes the integrated `development` branch. The historical source-branch/PR details below remain unchanged and do not imply those branches were merged.

- Live Persian Piper/Faster-Whisper and WebSocket validation passed in [run 48906340247](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906340247): WER 0.316 across three synthetic phrases, average TTS 79 ms and ASR 3,398 ms on the GitHub runner.
- WebSocket ASR/TTS overlap, replay rejection, disconnect during overlap and successful reconnect passed. A 15-second ping heartbeat now prevents the 30-second idle timeout during long local inference; timer cleanup is covered.
- Browser/axe validation and real Action/Form browser lifecycle E2E passed in run [48906986012](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906986012).
- The WER/latency figures are CI-host measurements, not WAMP target-hardware acceptance. Real microphone/device QA and target-hardware ASR/TTS benchmark remain pending.
- The 1,000-VU mock harness is not proof of product capacity.

---
# STATUS — Assistant 4 / Frontend, UX and Voice

- **STATE:** IMPLEMENTATION AND DEDICATED CI GREEN; LIVE ASR/TTS AND BROWSER/ACCESSIBILITY QA PENDING
- **LATEST WORKLOG COMMIT:** `790c92d7cd240aa7aee31b0065a2636798a7437f`
- **UPDATED:** 2026-12-09
- **BRANCH:** `ai-200-assistant-4-ui-voice`
- **CODE / CI HEAD:** `9e598b8f2070700b4fa3205258646e283050ab58`
- **DEVELOPMENT HEAD OBSERVED:** `8132e62810546ea866bd04ae9f0a5273017fde23`
- **BRANCH COMPARISON:** 54 commits ahead / 203 commits behind; diverged
- **PR:** #80, open Draft, unmerged; GitHub reports mergeable
- **IMPLEMENTATION READINESS:** 90% (not production acceptance)
- **INTEGRATION / FINAL QA READINESS:** 70%

## Delivered

- Dedicated `/ai` Inertia page and app-wide floating AssistantShell on regular and settings layouts, with a separate full-page experience.
- Same-origin, session/CSRF-aware API client for bootstrap, conversation CRUD/history, messages/SSE, memory, knowledge, navigation, forms, form drafts, action approval/execution, ASR and TTS.
- Streaming parser supports incremental SSE, multiple data lines, terminal dispatch, request cancellation and safe error envelopes.
- Chat hook covers persisted history, new/select/delete conversation, private/workspace scope, retry, request idempotency, action/form/citation normalization, timeline and error states.
- Composer supports Enter/Shift+Enter, Stop, explicit Push-to-talk, cancellation and transcript insertion without automatic message submission.
- Citation display treats source excerpts as inert text; links are allowed only through a returned server-side navigation target validated as same-origin.
- Action UI requires explicit review/approval and snapshot hash; high-risk/unknown cases fail closed. Form draft creation, updates and server preview are separate from action execution.
- Context panel exposes Memory and Knowledge source/query operations behind the real API client.
- Voice adapter enforces local/private endpoint allowlist, rejects public and unlisted metadata endpoints, disables redirects, bounds uploads, accepts WAV TTS only, and avoids persisting audio. Browser audio playback is only prepared after a user click; native controls retain playback control.
- Floating panel supports Escape, focus entry/restore, ARIA labels, RTL, scroll-follow and responsive sizing.

## Deliverables and evidence

| Area | Status | Evidence / remaining gate |
|---|---:|---|
| AI page and floating shell | 95% | Mounted by `resources/js/app.tsx`; browser visual QA pending |
| Chat, History, SSE, retry/stop | 90% | Dedicated frontend contracts pass; combined live chat QA pending |
| RTL, responsive, scroll and keyboard | 85% | Static contracts and code review; browser/device and axe audit pending |
| Actions, approval and forms | 85% | Client uses server snapshot/idempotency and separate draft preview; integration with A2 on candidate pending |
| Memory, Knowledge and citations | 85% | API calls and citation/history normalizers present; complete A3→Core→UI E2E pending |
| Push-to-talk and TTS UI | 95% | Explicit capture, cancel/cleanup, manual synthesis/playback; real browser microphone QA pending |
| Local ASR/TTS adapter | 80% | Provider and 8 unit tests; actual ASR/TTS services/model and Persian quality benchmark unavailable |
| API client, types and docs | 95% | TypeScript and lint/check workflow pass |

## GitHub Actions — exact code head

- **Assistant 4 dedicated validation:** [Run 48085350937 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48085350937)
  - `LocalVoiceProviderTest`: **8 passed / 16 assertions**.
  - Frontend contract suite `vertical-ux-contract.test.mjs`: **27 passed / 0 failed**.
  - PHP Pint: **7 files PASS**.
  - Frontend formatter: PASS.
  - `npm run check -- --no-fmt`: PASS.
  - `npm run types:check` / `tsc --noEmit`: PASS.
  - `npm run build` / Vite production build: PASS.
- **Full MySQL 8.4 suite:** [Run 48085350852 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48085350852): **918 passed / 1 skipped / 7,132 assertions**; latest migrations rollback/reapply passed.
- **Full SQLite suite:** [Run 48085351444 — FAILURE](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48085351444): **681 tests / 5,239 assertions / 5 errors / 15 failures / 13 skipped**. Errors/failures are in Project Accounting/Audit, Financial, Manufacturing and Operations, not Assistant 4-owned tests.
- Payment Gateway and Assistant 1 non-Moadian review: PASS.
- Security Audit: skipped because PR #80 is Draft; no Security Audit PASS is claimed.
- Assistant 2 validation: cancelled in this run; Assistant 2 has its own focused CI failures and will be repaired/verified during Integration.

## Remaining acceptance gates

1. Run browser-based end-to-end tests for desktop/mobile layout, keyboard/focus, mic permission denial/cancel, stop/retry, citation rendering and form/action approval.
2. Run an accessibility audit (axe or equivalent) and inspect real visual overflow, scroll and responsive behavior.
3. Connect and benchmark real local Persian ASR/TTS engines on the target machine; record WER/quality, latency and resource use. This is currently blocked by absent local service/hardware.
4. Integrate with A1 Core, A3 Memory/RAG and A2 Tools/Forms on a dedicated Integration candidate; run full real API E2E.
5. Re-run Security Audit on a non-Draft integration PR and the full repository test matrix.

## Branch safety

Only Assistant 4-owned STATUS documentation is being refreshed at this checkpoint. The feature code head remains `9e598b8f2070700b4fa3205258646e283050ab58`. No merge/rebase/force push or branch deletion has been performed. `development` and `main` remain untouched.

## NEXT ACTION

Integrate the verified UI/Voice source into the isolated Integration candidate after A1 and A3, then resolve the Assistant 2 endpoint/contract gaps and run browser/API/security QA. Do not mark the module 100% until those gates are executed.


### پایدارسازی تشخیص گفتار فارسی — 2026-12-12

- پروفایل decoding در ASR مستقیم و WebSocket یکسان شد: `temperature=0.0`، `condition_on_previous_text=False` و یک prompt کوتاهِ عمومی برای واژگان کسب‌وکاری فارسی.
- ASR نهایی با beam size 5 باقی می‌ماند؛ partial با beam size 1 سبک‌تر شده تا فقط پیش‌نمایش بماند و هزینهٔ پردازش موازی کاهش یابد.
- pre-roll آغاز گفتار از ۳۲۰ به ۸۰۰ میلی‌ثانیه افزایش یافت تا هجاهای کم‌انرژی ابتدای جمله حذف نشوند. آستانهٔ انرژی و شرط شش فریم آغاز گفتار تغییر نکرده‌اند.
- تولید partial به حداقل ۳٫۵ ثانیه صوت و فاصلهٔ ۴ ثانیه‌ای محدود شد تا قفل مدل ASR کمتر بین پردازش‌های تکراری جابه‌جا شود.
- benchmark قبلی WebSocket نوسان WER بین ۰٫۵۰۰ تا ۰٫۷۰۸ و latency نهایی حدود ۹٫۶ تا ۲۰٫۷ ثانیه نشان داد؛ بنابراین کیفیت/سرعت نهایی هنوز تأییدشده نیست و باید با CI جدید سنجیده شود.


### کاهش هزینهٔ ASR موقت در هر نوبت — 2026-12-12

- بر اساس CI، WER مستقیم فارسی به `0.158` و WER نهایی WebSocket به `0.417` رسید؛ هر دو زیر آستانهٔ ۰٫۵۵ هستند.
- latency نهایی WebSocket در همان اجرا حدود `20.1s` بود، زیرا یک نوبت می‌توانست چند partial task متوالی بسازد و ASR نهایی پشت آخرین task منتظر بماند.
- زمان‌بندی partial اکنون به حداکثر یک اجرا در هر utterance محدود شده است؛ partial فقط پیش‌نمایش است، متن نهایی همچنان با decoding دقیق‌تر beam=5 تولید می‌شود.
- معیار پذیرش بعدی: حفظ WER زیر ۰٫۵۵، یک partial در هر نوبت و کاهش latency نهایی نسبت به ۲۰ ثانیه. نتیجه هنوز در انتظار CI جدید است.


### آخرین benchmark تاییدشدهٔ Piper/Whisper — 2026-12-12

- ASR مستقیم: WER برابر `0.105`، میانگین Piper حدود `75ms` و میانگین ASR حدود `3793ms`.
- WebSocket زنده: WER نهایی برابر `0.208`، latency پایان نوبت `6634ms`، یک partial در هر نوبت، overlap واقعی ASR/TTS و replay rejection موفق.
- partial با WER برابر `0.792` فقط یک پیش‌نمایش موقت است و به‌عنوان متن نهایی ارسال نمی‌شود؛ WER پذیرش مربوط به transcript نهایی است.
- این اعداد از یک اجرای CI روی Piper/Whisper محلی CPU به دست آمده‌اند و benchmark عملکرد همهٔ دستگاه‌های کاربر محسوب نمی‌شوند.
