# STATUS — دستیار چهارم / Frontend و Voice

- STATE: IN_PROGRESS
- BRANCH: ai-200-assistant-4-ui-voice
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: 08225c8102427c2b22bc5e9ce0d70011e0bd753b
- LAST_STATUS_UPDATE: 2026-12-08
- CURRENT_PHASE: Push-to-talk و Local Voice adapter
- COMPLETION: 29٪ (پیاده‌سازی کد اولیه؛ اتصال سرور صوت، تست و QA هنوز تأیید نشده است)

## NEXT_ACTION
قابلیت پخش پاسخ TTS را با اقدام صریح کاربر به پیام‌های دستیار اضافه کن (بدون پخش خودکار و با توقف/cleanup URL صوتی). سپس تست‌های Frontend AI را در tests/Frontend/Assistant4 اضافه کن: route/component ownership، push-to-talk explicit-only، عدم auto-submit متن ASR، SSE parsing، citation/action/form states، no-store/CSRF client. برای LocalVoiceProvider تست Unit بنویس تا URL عمومی و redirect رد شوند و URL خصوصی با Http fake قابل استفاده باشد. پس از تست‌ها TypeScript/build و قراردادهای Frontend را اجرا کن و خطاها را برطرف کن. Core loader مسیرهای خود را فعلاً در دستیار اول دنبال کن؛ فایل‌های مرکزی را دست نزن.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| صفحه AI و پنل شناور | پیاده‌سازی اولیه؛ route fragment و Shell اضافه شده؛ نیازمند تأیید Core loader و تست UI | 65٪ |
| Composer/History/Streaming | API Client، SSE parser، گفتگوها، ارسال، توقف، Retry و فرم Composer اولیه | 40٪ |
| RTL/Responsive/Scroll/Accessibility | جهت RTL، breakpoints، scroll-follow، keyboard basics، focus restore و ARIA اولیه | 45٪ |
| Action/Approval و Form UI | Preview/checkbox approval، سطح‌بندی high-risk، Draft، فیلدهای فرم و validation hints | 30٪ |
| Citation/Knowledge UI | نمایش Citation/Snippet و Tool timeline اولیه؛ Source navigation هنوز متصل نیست | 20٪ |
| Voice UI/Push-to-talk | دکمه نگه‌داشتنی، permission/error، stop/cancel، cleanup، transcript وارد Composer بدون auto-send | 70٪ |
| Local ASR/TTS Adapter | Provider interface binding، private endpoint guard، ASR/TTS HTTP adapter، controller، routes و config؛ بدون موتور مدل/Benchmark | 70٪ |
| API Client/Docs/Module tests | Chat/Voice endpoint client و مستند Voice؛ تست ماژولی هنوز اجرا/ثبت نشده | 30٪ |

## آخرین کد ثبت‌شده
- Commit: 08225c8102427c2b22bc5e9ce0d70011e0bd753b
- پیام: feat(ai-for-lenya): add explicit push-to-talk and local voice adapter
- تغییرات: use-push-to-talk، Composer، Voice Client، LocalVoiceProvider، VoiceServiceProvider، VoiceController، config/ai_voice.php، routes/ai/voice.php و VOICE-AND-UI.md.
- Push-to-talk فقط پس از pointer/keyboard action کاربر میکروفون را فعال می‌کند؛ با رهاکردن/لغو ضبط متوقف شده و MediaStream trackها بسته می‌شوند.
- متن ASR فقط به Composer افزوده می‌شود و ارسال پیام جداگانه نیازمند اقدام کاربر است.
- Audio در دیتابیس/فایل دائمی این ماژول ذخیره نمی‌شود؛ فایل Upload موقت در جریان درخواست استفاده می‌شود.
- LocalVoiceProvider redirect را دنبال نمی‌کند و endpoint عمومی را رد می‌کند؛ URLهای local/private باید توسط مدیر محیط تنظیم شوند.
- مدل ASR/TTS نصب، انتخاب یا Benchmark نشده است؛ ظرفیت/کیفیت صوت اثبات نشده است.
- Route fragments: routes/ai/ui.php و routes/ai/voice.php؛ Loader مرکزی دستیار اول باید آن‌ها را در گروه صحیح بارگذاری کند.
- فایل‌های shared contracts، routes/ai.php، routes/api.php، routes/web.php، bootstrap/providers.php و Layout/Sidebar عمومی تغییر نکرده‌اند.

## تست‌ها
- نوشته‌شده: تست ماژولی AI/Voice هنوز اضافه نشده است.
- اجراشده: هیچ تست CI/Workflow برای Commitهای UI/Voice از fetch_commit_workflow_runs دریافت نشد؛ تست محلی هم اجرا نشده است.
- موکول‌شده: TypeScript/build، Frontend contracts، PHP Unit/Feature tests، SSE edge cases، RTL/Responsive/Scroll، permission و integration با Backendهای دیگر.
- Backend branches دستیاران ۱ تا ۳ هنگام ممیزی در STATUS برابر NOT_STARTED بودند؛ بنابراین API واقعی و Core loader هنوز در این شاخه قابل تأیید نیستند.

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل بازیابی ثبت شد | AI UI + floating panel + API client |
| 2026-12-08 | 2bbd47a9be53d1aae6dcdb80af6672661c37b59b | UI foundation | صفحه AI، پنل شناور، API client، SSE، History و کارت‌های اولیه Action/Form/Citation ثبت شد | Push-to-talk + Local Voice backend |
| 2026-12-08 | 08225c8102427c2b22bc5e9ce0d70011e0bd753b | Voice foundation | Push-to-talk صریح، local ASR/TTS adapter، Controller/Provider/Route fragment و مستندات ثبت شد؛ هیچ تستی هنوز اجرا نشده | TTS playback + AI/Voice tests |

## الزام به‌روزرسانی
هر ۱ تا ۳ کار منطقی: Commit کد، سپس Commit جداگانه STATUS. آخرین Code SHA، Deliverableها، درصد واقعی، فایل بعدی، تست‌های نوشته‌شده/اجراشده/موکول‌شده و یک NEXT_ACTION دقیق را ثبت کن. قبل از توقف اجباری Checkpoint باید روی GitHub ثبت شود.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
