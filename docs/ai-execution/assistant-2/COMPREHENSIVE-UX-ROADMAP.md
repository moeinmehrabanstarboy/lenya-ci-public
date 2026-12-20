# نقشه اجرایی مأموریت جامع تجربه کاربری Lenya

**شاخه:** `feature/lenya-comprehensive-ux-experience`  
**مبنای شروع:** `3fb61c6efa47cc7ff718a757d24ddfe5050c822c`  
**وضعیت:** در حال توسعه؛ هیچ‌یک از دامنه‌های محصول تا پذیرش انتها‌به‌انتها کامل تلقی نمی‌شود.

## قاعده پذیرش

- «زیرساخت موجود» به معنی تکمیل مأموریت نیست؛ باید با رفتار واقعی، مجوز، ذخیره‌سازی، تست و بررسی صفحه تأیید شود.
- هر قابلیت فقط وقتی Complete می‌شود که کد آن به مسیر واقعی محصول متصل، تست مناسب اجرا و نتیجه روی SHA دقیق ثبت شود.
- آیتم‌های skipped، تست‌های اجرا‌نشده، نتیجه CI متعلق به SHA قدیمی و بررسی صرفاً static، قبولی محسوب نمی‌شوند.
- دسترس‌پذیری، RTL/LTR، امنیت tenant، reduced motion و سازگاری موبایل در همه زیرسیستم‌ها معیار مشترک‌اند.

## ماتریس پوشش ۳۸ بخش مأموریت

| # | دامنه | وضعیت فعلی | معیار خروج |
|---:|---|---|---|
| 1 | Git isolation، branch و checkpoint | ✅ شاخه مستقل ساخته شده؛ checkpoint ثبت شده | Branch اختصاصی، history قابل بازیابی، عدم تغییر main/development |
| 2 | هویت بصری و Design System | 🟡 توکن‌ها و CSS پایه از قبل وجود دارد؛ مهاجرت/پذیرش سراسری باز | توکن‌ها و اجزای مشترک با نمونه‌های واقعی و Light/Dark پذیرفته شوند |
| 3 | Contextual Assistance | ⬜ باز | راهنمای مبتنی بر route/feature، کنترل نمایش، ثبت پیشرفت و دسترسی مجدد |
| 4 | Progressive Onboarding | 🟡 Stepper فضای کاری موجود است؛ onboarding حساب و ذخیره عمومی باز | مراحل کوتاه، قابل رد/ادامه، persisted و plan-aware |
| 5 | Motion & Micro-interactions | 🟡 Reduced-motion و motion token موجود؛ pressed feedback افزوده شد | stateهای کامل کنترل‌ها، تست reduced-motion و performance |
| 6 | Instant Feedback | 🟡 Sonner/اعلان‌ها موجودند؛ یکپارچه‌سازی عملیات سراسری باز | success/error/loading/retry و حفظ داده در خطا |
| 7 | Unified Drag & Drop | ⬜ باز | reorder/resize، ذخیره مستقل کاربر، undo و جایگزین صفحه‌کلید |
| 8 | Smart Navigation | 🟡 ناوبری permission-aware و command center موجود است | recent/pinned/search/collapse پایدار و نقش‌محور |
| 9 | Bulk Actions | ⬜ باز | انتخاب صفحه/فیلتر، preview، مجوز، نتیجه per-item و undo |
| 10 | Accessibility / WCAG 2.2 AA | 🟡 focus، بعضی semanticها و reduced-motion موجودند | ممیزی صفحه‌خوان، keyboard، contrast، zoom، dialogs و touch targets |
| 11 | Smart Forms | 🟡 فرم‌ها و Form Registry موجودند؛ موتور مرکزی سراسری باز | client/server parity، فارسی‌سازی، draft recovery و فرم چندمرحله‌ای مناسب |
| 12 | Undo / Redo | ⬜ باز | history محدود و قابل اعتماد برای عملیات reversible واقعی |
| 13 | Agentic UX / AI-native | 🟡 AI action workflow موجود است؛ UI شفاف پیشرفت و تأیید باز | plan/step/status/stop/preview/approval و fallback دستی |
| 14 | Adaptive Experience | ⬜ باز | ترجیحات، نقش، دستگاه و workspace بدون مخفی‌کردن قابلیت‌ها |
| 15 | Breadcrumbs & Pinned Items | 🟡 Breadcrumb موجود است؛ pin manager و recent items باز | مسیر قابل فهم و ذخیره سنجاق‌های کاربر |
| 16 | Unified Search & Feature Discovery | 🟡 Command Center و Docs search موجود؛ جست‌وجوی مجاز سراسری و Hub باز | index چنددامنه‌ای permission-aware و feature discovery واقعی |
| 17 | Admin Feature Adoption | 🟡 Platform Intelligence و feature.used موجود؛ گزارش per-account کامل نیست | checklist هر کاربر، last-used/count، filters و export |
| 18 | Dashboard Layout Builder & Theme | 🟡 پنج پالت light/dark و ذخیره per-user روی backend/local افزوده شد؛ layout builder باز و CI برش جدید در صف است | widget CRUD/reorder/resize/profile، مرورگر و CI exact-head پالت |
| 19 | Inline Editing & Quick Actions | ⬜ ممیزی و پیاده‌سازی سراسری باز | ویرایش درجا با مجوز و حفظ عملیات قابل دسترس |
| 20 | Advanced Forms & Tables | 🟡 primitives موجودند؛ قابلیت‌های resize/reorder/import/pagination باز | جدول بزرگ، موبایل، keyboard و تست import preview |
| 21 | Unified Notification Center | 🟡 inbox اعلان پلتفرم موجود است؛ انواع رویداد و ترجیحات باز | دسته‌بندی، جست‌وجو، آرشیو، retry و deduplication |
| 22 | Collaboration | ⬜ باز | presence/ownership/assignment/review فقط در دامنه‌های دارای همکاری |
| 23 | Full Internationalization (fa/en/zh/fr/ru) | ⬜ ممیزی و پیاده‌سازی مرکزی باز | ترجمه همه صفحات و پیام‌های سرور، RTL/LTR و عدم hard-code |
| 24 | Date/Time & Timezone | 🟡 Persian Calendar و timezone فعالیت موجودند؛ یکپارچه‌سازی همه ورودی/خروجی باز | شمسی در فارسی، میلادی در چهار زبان، UTC backend و timezone-aware UI |
| 25 | Mobile-first & Responsive Workspace | 🟡 navigation موبایل موجود؛ پذیرش تمام 131 صفحه باز | safe area، tables، touch و gesture alternatives |
| 26 | Performance UX | 🟡 loading/route transition/PWA foundations موجود؛ baseline جامع باز | حفظ loading فعلی، کاهش CLS، cache freshness، image/virtualization |
| 27 | Privacy Dashboard & Security | 🟡 settings امنیت و analytics consent موجود؛ privacy hub کامل باز | sessions/export/delete transparency و re-auth برای اقدام حساس |
| 28 | Learning Center & Product Tours | 🟡 Docs موجود؛ guided tours و feature spotlight باز | محتوای نسخه‌دار، قابل جست‌وجو و نمایش غیرمزاحم |
| 29 | Cognitive UX / Progressive Complexity | ⬜ ممیزی سراسری باز | سلسله‌مراتب، اصطلاحات سازگار و progressive disclosure بدون مخفی‌سازی |
| 30 | Clipboard, Deep Links & Sharing | 🟡 Clipboard helper موجود؛ feedback، deep-link و read-only share باز | کپی با feedback، لینک امن و بازیابی حذف |
| 31 | UX Analytics & Session Privacy | 🟡 Platform Intelligence event pipeline موجود؛ replay/heatmap و شاخص‌های تکمیلی باز | consent، masking، retention و access-control |
| 32 | Shared Architecture & Services | 🟡 UserPreferenceService و ذخیره account-scoped palette افزوده شد؛ سایر preferenceها و form/layout/motion services باز | یک source of truth با قرارداد و تست مشترک برای locale/layout/onboarding |
| 33 | Unit / Integration / E2E | 🟡 مجموعه تست بزرگ موجود؛ coverage اختصاصی این مأموریت در حال اضافه‌شدن | tests روی exact head و browser acceptance |
| 34 | Security & Tenant Isolation | 🟡 guardها و policyهای موجود؛ regression این مأموریت باز | عدم cross-user/tenant leak، whitelist و server validation |
| 35 | Visual QA و Route Inventory | 🟡 inventory اولیه 131 صفحه و 86 component موجود | route:list runtime، ماتریس 131 صفحه و مرورگر در breakpointها |
| 36 | Localization of backend errors/validation | ⬜ باز | ترجمه خطاهای Laravel و API با زبان فعال |
| 37 | Offline / Recovery / Network | 🟡 PWA foundations موجود؛ queue/retry/recovery عمومی باز | وضعیت اتصال، retry idempotent و عدم نمایش cache به‌عنوان داده تازه |
| 38 | Final acceptance & handoff | ⬜ باز | تمام دامنه‌ها evidence-backed، CI exact-head، checkpoint و آماده بررسی مالک |

## برش پیاده‌سازی فعلی — Theme Palette

- Hook: `resources/js/hooks/use-lenya-palette.ts`.
- UI: `resources/js/components/appearance-palette.tsx` در Settings / Appearance.
- CSS: `resources/css/lenya-theme-palettes.css`.
- Bootstrap: `resources/js/app.tsx`.
- Contract: `tests/Frontend/DesignSystem/theme-palette.test.mjs`؛ در `test:frontend:contracts` ثبت شده.
- Default پالت فعلی را حفظ می‌کند؛ orange/blue/green/red توکن‌های primary/ring/sidebar/interactive در light/dark دارند.
- UserPreferenceService در جدول user_preferences ترجیح palette را account-scoped نگه می‌دارد؛ Inertia prop از backend hydrate می‌کند و localStorage/cookie نمایش فوری و fallback را حفظ می‌کنند.
- API فقط مقادیر allow-list شده را می‌پذیرد، CSRF/auth/throttle دارد و وضعیت شکست sync به کاربر اعلام می‌شود.
- نتیجه CI و آزمون مرورگر روی exact-head هنوز باید تأیید شود؛ این برش به‌تنهایی تکمیل Dashboard Layout Builder یا کل Theme Customization نیست.

## ترتیب ادامه

1. تکمیل و رفع خطاهای CI برش Theme Palette.
2. ارزیابی کنتراست و پایداری theme در Light/Dark.
3. طراحی persistence مشترک user preferences برای locale، layout، onboarding و accessibility.
4. Contextual Assistance و onboarding.
5. Forms/feedback/undo و سپس navigation/search/bulk.
6. Localization/date-time و Responsive/Accessibility.
7. Analytics/admin adoption، Privacy و تست انتها‌به‌انتها.
8. پذیرش تمام صفحات و مستندسازی شواهد نهایی.

تمام توسعه فقط روی همین شاخه انجام می‌شود. هیچ merge یا PR بدون اجازه صریح مالک مجاز نیست.
