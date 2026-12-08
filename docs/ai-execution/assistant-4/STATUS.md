# STATUS — دستیار چهارم / Frontend و Voice

- STATE: IN_PROGRESS
- BRANCH: ai-200-assistant-4-ui-voice
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: 2bbd47a9be53d1aae6dcdb80af6672661c37b59b
- LAST_STATUS_UPDATE: 2026-12-08
- CURRENT_PHASE: UI foundation — صفحه مستقل، پنل شناور و Chat API client
- COMPLETION: 18٪ (تخمین محافظه‌کارانه؛ تست و اتصال Backend واقعی هنوز تأیید نشده است)

## NEXT_ACTION
ماژول Voice را مستقل بساز: Push-to-talk با فعال‌سازی فقط در رویداد صریح کاربر، توقف/لغو ضبط و cleanup کامل MediaStream؛ سپس LocalVoiceProvider، VoiceServiceProvider، VoiceController، config/ai_voice.php و routes/ai/voice.php را بر اساس AiVoiceProvider پیاده کن. هیچ Provider خارجی یا URL عمومی مجاز نیست. بعد از این Vertical Slice تست‌های قرارداد و مستندات را اضافه کن.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| صفحه AI و پنل شناور | پیاده‌سازی اولیه؛ نیازمند تست UI و تأیید مسیر مرکزی Route | 60٪ |
| Composer/History/Streaming | API Client، SSE parser، گفتگوها، ارسال، توقف و Retry اولیه | 35٪ |
| RTL/Responsive/Scroll/Accessibility | جهت RTL، breakpoints، scroll-follow، keyboard basics و ARIA اولیه | 40٪ |
| Action/Approval و Form UI | Preview/checkbox approval، Draft، validation hints و Preview request | 25٪ |
| Citation/Knowledge UI | نمایش Citation/Snippet و Tool timeline اولیه؛ Source navigation هنوز متصل نیست | 15٪ |
| Voice UI/Push-to-talk | شروع نشده | 0٪ |
| Local ASR/TTS Adapter | شروع نشده | 0٪ |
| API Client/Docs/Module tests | Chat client اولیه موجود؛ مستندات و تست‌های حوزه هنوز نوشته نشده‌اند | 15٪ |

## آخرین کد ثبت‌شده
- Commit: 2bbd47a9be53d1aae6dcdb80af6672661c37b59b
- فایل‌ها: resources/js/lib/ai/**, resources/js/hooks/ai/**, resources/js/components/ai/**, resources/js/pages/ai/index.tsx, resources/js/app.tsx, routes/ai/ui.php, app/Http/Controllers/Ai/Voice/AiPageController.php
- صفحه: /ai
- Route fragment: routes/ai/ui.php؛ Loader مرکزی دستیار اول باید آن را زیر Web/Auth group ثبت کند.
- API prefix: /api/ai/v1
- API client روی قرارداد Integration v1 استوار است؛ Mock/Fixture تولیدی اضافه نشده است.
- App entry فقط Shell دستیار را به Layoutهای App و Settings متصل می‌کند؛ Layout و Sidebar عمومی تغییر نکرده‌اند.

## تست‌ها
- نوشته‌شده: هنوز تست ماژولی AI اضافه نشده است.
- اجراشده: هیچ تستی اجرا نشده است؛ ابزار GitHub در این Commit Workflow run قابل مشاهده‌ای برنگرداند.
- موکول‌شده: TypeScript/build، Frontend contract tests، تست‌های Feature/Voice، RTL/Responsive/Scroll و امنیت به فاز تست/QA بعدی.
- محدودیت: Backend شاخه‌های دیگر در این لحظه آماده نیست؛ اتصال واقعی API هنوز از طریق CI/محیط محلی تأیید نشده است.

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل بازیابی ثبت شد | AI UI + floating panel + API client |
| 2026-12-08 | 2bbd47a9be53d1aae6dcdb80af6672661c37b59b | UI foundation | صفحه AI، پنل شناور، API client، SSE، History و کارت‌های اولیه Action/Form/Citation ثبت شد؛ تست هنوز اجرا نشده | Push-to-talk + Local Voice backend |

## الزام به‌روزرسانی
هر ۱ تا ۳ کار منطقی: Commit کد، سپس Commit جداگانه STATUS. آخرین Code SHA، Deliverableها، درصد واقعی، فایل بعدی، تست‌های نوشته‌شده/اجراشده/موکول‌شده و یک NEXT_ACTION دقیق را ثبت کن. قبل از توقف اجباری Checkpoint باید روی GitHub ثبت شود.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
