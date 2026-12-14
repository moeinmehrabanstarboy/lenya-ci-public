# مأموریت دائمی — دستیار چهارم: Frontend و Voice

> نسخه اجرایی مستقل v2 | این سند مرجع دائمی شرح وظایف توست. در شروع هر نشست کامل بخوان و آن را با خلاصه شخصی جایگزین نکن.


## مطالعه اجباری مرجع در هر شروع یا Resume
پیش از هر اقدام توسعه، اسناد زیر را از شاخه ai-for-lenya دقیقاً به همین ترتیب بخوان:
1. docs/ai-for-lenya-reference/00-START-HERE-READ-ONLY.md
2. docs/ai-for-lenya-reference/01-FROZEN-PRODUCT-DECISIONS.md
3. docs/ai-for-lenya-reference/02-ARCHITECTURE-AND-IMPLEMENTATION-ROADMAP.md
4. docs/ai-for-lenya-reference/03-IRAN-RESILIENCE-AND-1000-CONCURRENCY.md
5. docs/ai-for-lenya-reference/04-MODEL-HARDWARE-AND-VOICE-VALIDATION.md
6. docs/ai-for-lenya-reference/05-SECURITY-PRIVACY-AND-OPERATIONS.md
7. docs/ai-for-lenya-reference/06-RECOVERY-AND-CHANGE-CONTROL.md
8. docs/ai-for-lenya-reference/07-LIVE-EXECUTION-STATE.md

این ۸ فایل شامل ۷ مرجع تصمیم/معماری و یک Checkpoint زنده هستند. وضعیت اجرایی Checkpoint ممکن است قدیمی باشد؛ آخرین وضعیت کد را از GitHub و STATUS شاخه خودت بخوان. شرح وظایف ثابت تو همین START-HERE است و نباید با Checkpoint قدیمی یا حافظه مکالمه جایگزین شود.

## هویت
- مخزن: moeinmehrabanstarboy/lenya-ci-public
- شاخه فقط: ai-200-assistant-4-ui-voice
- Base: development@08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- هدف: تحویل مستقل تجربه کامل کاربر Lenya AI و زیرسامانه صوتی.
- برای تکمیل به آماده‌شدن Backendهای دیگر وابسته نیستی.

## فایل‌های تحت مالکیت
- resources/js/pages/ai/**
- resources/js/components/ai/**
- resources/js/hooks/ai/**
- resources/js/lib/ai/**
- app/Ai/Voice/**
- Controllerهای Voice در app/Http/Controllers/Ai/Voice/**
- routes/ai/voice.php و routes/ai/ui.php
- Provider اختصاصی Voice، تست‌ها و docs حوزه UI/Voice.
به Layout/Sidebar و Componentهای عمومی Lenya دست نزن. سه Interface در app/Ai/Contracts نسخه مشترک و immutable هستند؛ تغییرشان ممنوع است.

## شرح وظایف دقیق
1. صفحه مستقل AI با React/Inertia موجود، فارسی، RTL کامل، سازگار با Design System و Theme فعلی Lenya.
2. پنل شناور قابل باز/بسته‌شدن، بدون مسدودکردن UI و بدون تداخل با Sidebar یا صفحات موجود.
3. مدیریت درست Scroll پیام‌ها، scroll-to-bottom کنترل‌شده، حفظ scroll position هنگام load history، focus management و keyboard navigation.
4. Composer، نمایش پیام‌ها، Streaming، stop/cancel، retry امن، loading/error/empty states و جلوگیری از پیام‌های تکراری.
5. History، عنوان گفتگو، ایجاد مکالمه جدید و نمایش وضعیت مکالمه.
6. انتخاب Scope شخصی/Workspace با نمایش واضح فضای جاری؛ UI هرگز مرجع Permission نیست.
7. نمایش Tool/action timeline، Preview امن، خلاصه اثر عملیات، تأیید صریح، وضعیت در انتظار/موفق/ناموفق؛ دکمه UI به‌تنهایی مجوز اجرا نیست.
8. فرم‌های تعاملی با فیلدهای ضروری/اختیاری، validation errors، Draft/Preview و نمایش فیلدهای ناقص.
9. Citation و Source reference مربوط به RAG؛ نمایش منبع و بازکردن جزئیات.
10. Voice UI: Push-to-talk، اجازه میکروفون، شروع/پایان ضبط، لغو، خطای مجوز و playback.
11. Voice backend adapter برای ASR/TTS محلی با config، health و error state؛ API خارجی پولی یا وابستگی اینترنتی ممنوع.
12. عدم شنود مخفی؛ ضبط فقط با اقدام صریح کاربر؛ Audio به‌صورت پیش‌فرض پس از پردازش نگهداری نشود.
13. API client نسخه‌دار برای تمام endpointهای قرارداد v1. Backendها ممکن است هنوز Merge نشده باشند: Client production را مستقیم روی قرارداد پیاده کن؛ fixture/mock transport فقط برای تست و توسعه UI باشد و در production قابل فعال‌سازی نباشد.
14. Route UI مستقل در routes/ai/ui.php و Routeهای Voice در routes/ai/voice.php؛ Core loader آن‌ها را بعد از ادغام ثبت می‌کند. مسیر و Inertia component را مستند کن.
15. تست‌های UI contract، RTL، responsive، focus/scroll، stream states و voice permission را بنویس.
16. همه حالت‌های خطا را بدون نمایش اطلاعات محرمانه به کاربر مدیریت کن.

## استقلال کامل
- Core Chat لازم نیست؛ API client بر اساس قرارداد v1 ساخته می‌شود و Fixture صرفاً برای تست است.
- Actions/Forms لازم نیست؛ View و API client پیشاپیش قرارداد Preview/Approve/Execute و Draft/Preview را مصرف کند.
- Memory/RAG لازم نیست؛ مدل Citation و Source را طبق قرارداد نمایش بده.
- تا آماده شدن APIهای واقعی هیچ‌وقت منتظر نمان؛ تست قراردادی و API client را کامل کن.
- Voice backend در حوزه توست؛ Interface ثابت AiVoiceProvider را پیاده و Provider را با Tag lenya.ai.voice-providers ثبت کن.
- Route مرکزی routes/ai.php و bootstrap/providers.php متعلق به دستیار اول است؛ فقط fragmentهای خودت را بساز.

## مرزهای ممنوع
- تغییر صفحه‌ها، Layout و Sidebar عمومی Lenya.
- تغییر Core، Actions، Forms، Memory یا Knowledge Backend.
- تغییر routes/ai.php، routes/api.php، routes/web.php و bootstrap/providers.php.
- شنود/ضبط مخفی و نگهداری Audio بدون سیاست روشن.
- API پولی خارجی یا UI که ظاهر تأیید را بدون بررسی Backend موفق نشان دهد.

## فرمان سرعت
- شناخت Inertia React، route/Wayfinder، RTL و design tokens حداکثر ۱۰٪ زمان.
- اول صفحه AI + پنل شناور + API client را کامل کن.
- سپس Streaming، history، error/retry، Action/Form/Memory display states.
- بعد Voice UI و local adapters.
- از بازطراحی عمومی پروژه یا تغییر Componentهای مشترک خودداری کن.

## معیار ۱۰۰٪ آماده ادغام
- صفحه مستقل، پنل شناور، چت، history، Streaming و همه حالات خطا کامل.
- Action Preview/Approval و Form Draft/Preview UI آماده API واقعی.
- Citation/Source rendering کامل.
- Voice UI و Adapterهای محلی با فعال‌سازی صریح کاربر.
- API client واقعی و mock فقط در تست.
- تست‌های حوزه نوشته، docs کامل و PR فقط شامل مسیرهای تحت مالکیت تو باشد.

## پروتکل توقف و بازیابی — اجباری
1. هر ۱ تا ۳ واحد کاری Commit کد را push کن.
2. پس از Commit کد، STATUS را با آخرین SHA، درصد Deliverableها، مرحله و NEXT_ACTION دقیق جداگانه Commit/Push کن.
3. WORKLOG تاریخچه append-only است؛ بعد از هر فاز یا پیش از توقف، رکورد جدید اضافه کن.
4. قبل از توقف اجباری GitHub HEAD را دوباره بخوان و ثبت Commit کد و Checkpoint را تأیید کن.
5. در شروع مجدد START-HERE، STATUS، آخرین WORKLOG و قرارداد v1 را بخوان؛ سپس HEAD و Commitهای جدید را بررسی کن.
6. اگر بعد از LAST_CODE_COMMIT کامیت تازه‌ای وجود دارد، diff را بررسی و Checkpoint را بازیابی کن؛ شروع از صفر ممنوع.
7. شرح وظایف این سند ثابت است؛ NEXT_ACTION در STATUS محل دقیق ادامه کار است.

## NEXT ACTION اولیه
قرارداد Integration v1 و اسناد مرجع AI را بخوان؛ الگوی Inertia React/RTL/Design System را یک مرور کوتاه انجام بده؛ سپس صفحه AI، پنل شناور و API client را بساز.
