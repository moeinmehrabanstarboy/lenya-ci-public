# STATUS — دستیار چهارم / Frontend و Voice

- STATE: IN_PROGRESS
- BRANCH: ai-200-assistant-4-ui-voice
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: 1c8a9b4427cf606f8650c782b437cfc88d920f0f
- LAST_STATUS_UPDATE: 2026-12-08
- CURRENT_PHASE: UI/Voice vertical slice + CI style remediation
- COMPLETION: 36٪ (قابلیت‌های اصلی UI و Voice اولیه نوشته شده‌اند؛ اتصال Backend، تست‌های جامع و QA هنوز تأیید نشده است)

## NEXT_ACTION
۱) PR #80 را با HEAD فعلی دوباره برای CI فعال کن (بستن و بازگشایی همان PR؛ ادغام ممنوع) و نتیجه Static checks، Frontend contracts، Build، PHP Unit و Security را بررسی کن.
۲) هر خطای تازه را فقط در محدوده AI UI/Voice اصلاح و دوباره CI را اجرا کن.
۳) API payloadهای واقعی را پس از آماده‌شدن شاخه‌های دستیاران ۱ تا ۳ تطبیق بده؛ Backend آن‌ها را بازنویسی نکن.
۴) تعامل پیش‌نمایش فرم و Navigation/Citation را مطابق contractهای واقعی کامل کن؛ سپس UX/Responsive/Accessibility و امنیت را در QA انتهایی بررسی کن.
۵) مدل‌های محلی ASR/TTS را انتخاب و Benchmark کن؛ تا زمان نصب/تست مدل، LocalVoiceProvider صرفاً Adapter است.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| صفحه AI و پنل شناور | صفحه مستقل، route fragment، پنل شناور و لینک به صفحه کامل؛ نیازمند تأیید Core loader | 70٪ |
| Composer/History/Streaming | API Client، SSE parser، گفتگوها، ارسال، stop/retry و History اولیه؛ تست قراردادی در انتظار CI | 45٪ |
| RTL/Responsive/Scroll/Accessibility | RTL، breakpoints، scroll-follow، keyboard basics، focus restore و ARIA اولیه؛ QA تصویری نهایی باقی است | 45٪ |
| Action/Approval و Form UI | Preview/checkbox approval، high-risk fail-closed، Draft، فیلدها و validation؛ preview response و API واقعی نیازمند تکمیل | 30٪ |
| Citation/Knowledge UI | نمایش Citation/Snippet و Tool timeline اولیه؛ Source navigation هنوز متصل نیست | 20٪ |
| Voice UI/Push-to-talk | ضبط صریح press-and-hold، توقف/لغو و cleanup، افزودن transcript بدون auto-send، TTS با کلیک و کنترل پخش native | 85٪ |
| Local ASR/TTS Adapter | Provider interface، URL allowlist محلی/خصوصی، عدم دنبال‌کردن redirect، WAV-only، Controller، Route و config؛ موتور/Benchmark نصب نشده | 75٪ |
| API Client/Docs/Module tests | Chat/Voice Client، مستندات و تست‌های Frontend/PHP نوشته شده؛ اجرای تست‌های خود ما هنوز تأیید نشده | 45٪ |

## آخرین کد ثبت‌شده
- Commit: 1c8a9b4427cf606f8650c782b437cfc88d920f0f
- پیام: style(ai-for-lenya): apply PHP contract formatting
- Commitهای قابلیت:
  - 2bbd47a9be53d1aae6dcdb80af6672661c37b59b — UI foundation
  - 08225c8102427c2b22bc5e9ce0d70011e0bd753b — Push-to-talk + local voice adapter
  - c6fd14abf7e72090b7be9a7a27f6dbcf9eb909c9 — TTS playback + tests
  - aa3cd5450a98856e0b566508e702af5f628f31a4 — اصلاح assertionهای مسیر API
  - 982082eb8e9ab1c06a4c833e86110a35e5916733 — UX پنل و سخت‌سازی خروجی WAV
  - 1c8a9b4427cf606f8650c782b437cfc88d920f0f — رفع قالب‌بندی Pint
- PR پیش‌نویس: #80 → development؛ merge نشده و باید draft بماند تا QA و هماهنگی نهایی.
- فایل‌های تغییر‌یافته شامل app/Ai/Voice، Controller/route fragment، config، React components/hooks/client، صفحه /ai، تست‌های Assistant4 و docs.
- فقط فایل‌های قرارداد مشترک از پیش موجود، در Commit اخیر با قالب‌بندی Pint اصلاح شده‌اند؛ امضاها و رفتار Interfaceها بدون تغییرند.
- فایل‌های مرکزی routes/ai.php، routes/api.php، routes/web.php، bootstrap/providers.php و Layout/Sidebar عمومی تغییر نکرده‌اند.

## تست‌ها و CI
- نوشته‌شده:
  - tests/Frontend/Assistant4/vertical-ux-contract.test.mjs شامل تست‌های static قرارداد AI UI، SSE، Push-to-talk، عدم auto-submit، TTS دستی، Preview/Form و LocalVoice.
  - tests/Unit/Ai/Voice/LocalVoiceProviderTest.php شامل URL عمومی، local ASR، WAV TTS، رد non-WAV و عدم دنبال‌کردن redirect.
- اجراشده:
  - PR #80 در Commit قبلی، SQLite non-Moadian feature suites موفق و SQLite rollback/reapply موفق.
  - Security dependency audit موفق.
  - Static checks در اولین اجرا شکست خورد: فقط ۵ ایراد Pint در DocBlockها، hex case، new parentheses و line formatting؛ اصلاح قالب‌بندی در 1c8a9b4427cf606f8650c782b437cfc88d920f0f ثبت شده است.
- اجرا نشده/نیازمند CI دوباره:
  - تست‌های Frontend contract و Vite build در Run قبلی به علت شکست Static checks اجرا نشدند.
  - تست‌های LocalVoiceProviderTest هنوز گزارش Run ندارند.
  - TypeScript/ESLint/format، full PHP suite، MySQL کامل، و visual browser checks روی HEAD اصلاح‌شده هنوز سبز نشده‌اند.
- Workflow runهای قبلی مربوط به HEAD قدیمی‌تر از اصلاحات هستند؛ بعد از Push توسط GitHub connector Run جدید به‌صورت خودکار برنگشت. PR باید reopen شود تا دوباره اجرا شوند.

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت و پروتکل Resume ثبت شد | AI UI + floating panel + API client |
| 2026-12-08 | 2bbd47a9be53d1aae6dcdb80af6672661c37b59b | UI foundation | صفحه AI، پنل شناور، API client، SSE، History و کارت‌های اولیه Action/Form/Citation | Push-to-talk + Local Voice |
| 2026-12-08 | 08225c8102427c2b22bc5e9ce0d70011e0bd753b | Voice foundation | Push-to-talk صریح، local ASR/TTS adapter، Controller/Provider/Route fragment و مستندات | TTS + tests |
| 2026-12-08 | c6fd14abf7e72090b7be9a7a27f6dbcf9eb909c9 | TTS + tests | TTS با تولید صوت پس از کلیک، Frontend contract tests و PHP LocalVoiceProvider tests | CI + Pint remediation |
| 2026-12-08 | 1c8a9b4427cf606f8650c782b437cfc88d920f0f | CI remediation | اصلاح قالب‌بندی Pint فقط؛ رفتار Interfaceهای مشترک ثابت ماند | اجرای مجدد CI روی HEAD جدید و رفع نتایج |

## الزام به‌روزرسانی
هر ۱ تا ۳ کار منطقی: Commit کد، سپس Commit جداگانه STATUS. آخرین Code SHA، Deliverableها، درصد واقعی، فایل بعدی، تست‌های نوشته‌شده/اجراشده/موکول‌شده و یک NEXT_ACTION دقیق را ثبت کن. قبل از توقف اجباری Checkpoint باید روی GitHub ثبت شود.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
