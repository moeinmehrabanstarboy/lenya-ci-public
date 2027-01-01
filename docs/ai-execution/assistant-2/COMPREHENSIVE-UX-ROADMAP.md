# نقشه اجرایی مأموریت جامع تجربه کاربری Lenya

**شاخه فعال:** `development` (شاخه مأموریت با تصمیم مالک روی development ادامه دارد)  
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
| 1 | Git isolation، branch و checkpoint | ✅ با تصمیم اصلاحی مالک، مأموریت روی `development` ادامه دارد؛ `main` در SHA محافظت‌شده باقی مانده و Checkpoint به‌روز می‌شود | فقط `development`؛ بدون تغییر `main` و بدون ادغام/PR تازه بدون اجازه صریح |
| 2 | هویت بصری و Design System | 🟡 توکن‌ها و CSS پایه از قبل وجود دارد؛ مهاجرت/پذیرش سراسری باز | توکن‌ها و اجزای مشترک با نمونه‌های واقعی و Light/Dark پذیرفته شوند |
| 3 | Contextual Assistance | 🟡 Route-aware contextual Sheet with account-scoped dismissal; live targets now cover finance, payroll, workspace/branch/project, operations/manufacturing, Procurement (four-step role-aware request creation and tracking), Store (catalog/purchases/payment/operational reports), the dedicated Hospitality reservation wizard, and operational reports for Restaurant, Hospitality and Gaming; guide dismissals remain server-persisted and Procurement is allow-listed. Procurement request form now includes five-locale warehouse, policy-dependent budget and draft-versus-submission guidance tied to controls with `aria-describedby`; cash-register opening, movement and closing flows expose five-locale notes associated with their inputs; Party create/edit forms now explain customer/supplier/both classification in five locales and announce the guidance from all eight fields; warehouse create/edit explains branch assignment and location immutability in five locales and associates the note with both fields; catalog product create/edit explains item type, stock tracking, base units and explicit pricing in five locales, tied to all eight inputs; unit definition and product-specific conversion now have five-locale explanations of dimensions, UCUM consistency, base-unit factor semantics and purpose, linked to all ten controls; purchase/sales/POS order drafts now explain party, warehouse, currency, product/unit/quantity/price and weight semantics in five locales, linked to the four header selectors and nine dynamic line controls; inventory adjustment/transfer/stocktake guidance reaches all 21 fixed and dynamic form controls; purchase receipt and purchase/sales return guidance is linked to all 16 weight, quantity, refund, account, category and reason controls while preserving row-level validation errors; standalone draft-weight corrections now explain gross/tare vs direct net and server calculation in five locales, linked to all five row-scoped controls. The Store purchase-payment Spotlight hides its entry step when the server-provided canPay capability is false. Inventory Spotlights preserve overview/navigation for read-only users. Inventory write guidance is hidden whenever the server denies canManageInventory, on both Operations and Store Inventory routes. For read-only users, Operations Parties/Catalog/Sales and their Store aliases (Products, Purchases, Sales, Returns, Orders, Customers and Suppliers) hide only the disabled primary write target; safe overview and navigation targets remain. | Continue remaining non-report operational subpages and in-form help; complete exact-head CI/build and real browser, mobile, keyboard, screen-reader and WCAG acceptance. |
| 4 | Progressive onboarding | 🟡 Per-user persisted four-step checklist, dismissible contextual help, RTL/LTR five-locale copy and event-driven completion after real product actions; automatic and manual completion now use the same consent-aware feature event; Workspace guidance adapts to subscription mode (personal-only, create-allowed, quota-full) with five localized descriptions. | Complete plan-aware step behavior for remaining onboarding contexts, run exact-head funnel/frontend tests, and finish browser/mobile/keyboard/screen-reader acceptance. |
| 5 | Motion & Micro-interactions | 🟡 Reduced-motion و motion token موجود؛ pressed feedback افزوده شد | stateهای کامل کنترل‌ها، تست reduced-motion و performance |
| 6 | Instant Feedback | 🟡 Sonner/اعلان‌ها موجودند؛ polling اعلان‌ها با visibility و single-flight کنترل می‌شود؛ یکپارچه‌سازی عملیات سراسری باز | success/error/loading/retry و حفظ داده در خطا |
| 7 | Unified Drag & Drop | 🟡 Profile card (`dashboard-profile-card`) and User Activity Calendar (`.uac-card`) are both dashboard-layout widgets using one drag handle, drop/reorder engine, per-profile width, and keyboard/touch-compatible up/down controls; both expose `data-dashboard-reveal` and are observed by the same MutationObserver lifecycle for `is-dashboard-visible`; drops are now rejected when editing is inactive or saving. Source-level contracts added. | Extend the reusable reordering pattern to further card collections only where product semantics require it; validate pointer/touch/mobile reordering, layout persistence and reveal behavior in a real browser. |
| 8 | Smart Navigation | 🟡 Permission-aware navigation and Command Center include account-scoped pin/recent/popular shortcuts, safe Ctrl/Cmd+K, and branch setup guards; desktop and mobile dock now share the same per-user pinned/recent preferences, with mobile resolving shortcuts only from the active authorized catalog; dashboard, current destination, recent list and fallback are deduplicated and capped at three items; workspace switching now exposes aria-busy during the guarded transition; parent route highlighting normalizes trailing slashes/query strings and matches complete path segments only; Command Center search results expose aria-busy while loading, with existing dialog focus management and live result announcements. | Finish cross-surface route highlighting and keyboard/browser/device acceptance; inspect legacy AppSidebar/AppHeaderLayout mount points before any cleanup (not selected by the active app bootstrap). |
| 9 | Bulk Actions | 🟡 Shared selection/confirmation in announcements, members/invitations and project CSV; announcement inbox supports recipient-scoped per-item bulk read and reversible archive with mandatory security protection; shared selection caps are announced accessibly only when more eligible items remain. Exact-head test contract for the renamed announcement eligible-ID set was corrected and awaits rerun | Extend bulk actions to files, documents, tools, users/reports; add cross-domain undo with explicit compensation semantics |
| 10 | Accessibility / WCAG 2.2 AA | 🟡 focus، semanticها و reduced-motion پایه موجودند؛ regression contract محاسبه‌ای برای کنتراست متن و focus در پنج انتخاب پالت و دو حالت Light/Dark اضافه شد؛ target size انتخاب‌گر پالت (۴٫۲۵rem) و focus-visible نیز assert می‌شوند؛ exact-head CI این برش هنوز pending است | ممیزی جامع contrast در همه componentها، zoom/reflow، dialogها، صفحه‌خوان، keyboard و touch targets در همه صفحات؛ اجرای واقعی مرورگر و ثبت WCAG acceptance |
| 11 | Smart Forms | 🟡 AI Form Draft دارای اعتبارسنجی required سمت کاربر، focus/ARIA خطاها، autosave با debounce، preview صف‌شده پس از autosave، نگاشت خطای سمت سرور و پیام‌های پنج‌زبانه است؛ فیلدهای متنی/انتخاب/چک‌باکس و دکمه‌های save/preview اکنون حداقل ۴۴px هستند؛ راهنمای موجودی آغازین، گردش صندوق و موجودی پایانی و نیز راهنمای تعدیل، انتقال و موجودی‌گیری انبار و نیز دریافت و مرجوعی خرید/فروش، اصلاح وزن ردیف سند (ناخالص/ظرف/خالص) و نیز نقش طرف تجاری در فرم‌های ایجاد/ویرایش و راهنمای نام/شعبه انبار و نوع/واحد/موجودی/ویژگی‌های کالا نیز با `aria-describedby` به فیلدهای مرتبط متصل‌اند | بررسی focus برای خطاهای async، فرم‌های پیچیده چندمرحله‌ای و جدول‌های قابل ویرایش؛ اجرای تست‌های قرارداد و مرورگر در پنج locale |
| 12 | Undo / Redo | 🟡 چیدمان داشبورد از history محدود ۲۰ مرحله‌ای و میانبرهای Ctrl/Cmd+Z و Redo استفاده می‌کند؛ resize هم وارد history می‌شود | گسترش به عملیات reversible واقعی در سایر ماژول‌ها |
| 13 | Agentic UX / AI-native | 🟡 AI action workflow موجود است؛ UI شفاف پیشرفت و تأیید باز | plan/step/status/stop/preview/approval و fallback دستی |
| 14 | Adaptive Experience | 🟡 Account-scoped comfortable/compact density is persisted, exposed through Inertia, and selectable in Settings / Appearance; comfortable remains the default; source contract parser correction is ready for exact-head CI. Compact changes dashboard section spacing only, preserving content, type size and control targets. | Finish role/device/workspace-aware adaptation and cross-page responsive/accessibility acceptance |
| 15 | Breadcrumbs & Pinned Items | 🟡 Breadcrumb و پین/اخیر/پرتکرار حساب‌محور در Command Center موجودند؛ Recent Items در Sidebar نیز از مسیرهای مجاز ساخته و از آیتم‌های pin/صفحه فعال deduplicate می‌شود | مسیر چندسطحی، مدیریت مستقل همه صفحات/ابزارها/فایل‌ها و پذیرش موبایل/کیبورد |
| 16 | Unified Search & Feature Discovery | 🟡 Command Center و Docs search موجود؛ جست‌وجوی مجاز سراسری و Hub باز | index چنددامنه‌ای permission-aware و feature discovery واقعی |
| 17 | Admin Feature Adoption | 🟡 Customer 360 includes all/new/active-consented/consented cohorts, daily sign-up and consented-activity trend, active-plan distribution as of report end date, and current business workspace-profile aggregates restricted to active memberships and enabled analytics-consenting members. Five-locale UI, aggregate-only output and unknown-value fallback are implemented; the latest cohort/plan/profile slice passed exact-head SQLite, MySQL, Frontend and security CI. Wider allow-listed telemetry coverage and full page/browser acceptance remain open. | Complete allow-listed event coverage, broader cohort dimensions and admin aggregate trends; verify privacy, tenancy, five-locale UI and browser/accessibility acceptance |
| 18 | Dashboard Layout Builder & Theme | 🟡 پروفایل‌های per-user، reorder، مخفی‌سازی مجاز، اندازه نیم‌عرض/تمام‌عرض per-profile، Undo/Redo و پنج پالت light/dark پیاده‌سازی شده‌اند | browser acceptance، تست دقیق ذخیره/بازیابی اندازه، و ادامه پذیرش سراسری Theme/Responsive |
| 19 | Inline Editing & Quick Actions | 🟡 اقدام سریع Tenant با pending/result feedback پنج‌زبانه؛ ویرایش درجا نام مرحله WBS و اکنون نام شعبه با مسیر PUT موجود، مجوز branches.manage، اعتبارسنجی سمت سرور و بازخورد دسترس‌پذیر پنج‌زبانه اضافه شده‌اند؛ فرم تغییر نام اکنون توضیح پنج‌زبانه و متصل به فیلد درباره اثر محدود تغییر دارد؛ سایر فیلدها و دامنه‌ها و پذیرش مرورگر باز است | ویرایش درجا با مجوز، ذخیره و خطای قابل بازیابی، حفظ عملیات قابل دسترس و پذیرش صفحه‌به‌صفحه |
| 20 | Advanced Forms & Tables | 🟡 The live-ledger financial category table now has an independently scrollable viewport, sticky header, section association for assistive technology and a mobile card fallback; its UI and currency values are localized across fa/en/zh/fr/ru. | Complete reusable table primitives for resize/reorder/import/pagination; verify large datasets, mobile, keyboard, and import preview |
| 21 | Unified Notification Center | 🟡 30-second notification polling pauses while hidden and refreshes immediately on return; Notification bell and announcements inbox are localized in fa/en/zh/fr/ru; recipient-scoped search, archive/restore, read states, category filters/preferences and reversible bulk read/archive are connected. Category filters retain mandatory security notices; backend bulk actions recheck recipient ownership and reject security items. | Complete urgency/category analytics, retry/live activity, deduplication and safe integration of allowlisted database notifications |
| 22 | Collaboration | 🟡 تخصیص مسئول به مراحل WBS پروژه با عضویت فعال، مجوز projects.view، محدوده شعبه، ثبت ممیزی و انتقال مسئول هنگام ساخت نسخه جدید WBS اضافه شد؛ presence، گفت‌وگو، review و چرخه مالکیت همکاری هنوز باز است | presence/ownership/assignment/review فقط در دامنه‌های دارای همکاری |
| 23 | Full Internationalization (fa/en/zh/fr/ru) | 🟡 Customer 360 و Admin Intelligence overview/customer list، Legacy AppSidebar، فهرست فضاهای کاری، تنظیمات Workspace، گزارش مالی، فرم ایجاد پروژه، راهنمای پیش‌نیازهای آن و فهرست پروژه‌ها با سرستون‌ها، وضعیت‌ها، صفحه‌بندی و تاریخ locale-aware پنج‌زبانه، فرم ویرایش مرحله WBS و گام چهارم راهنمای Workspace به دیکشنری مرکزی fa/en/zh/fr/ru متصل‌اند؛ 66 tracked features، 73 workspace profiles و 15 modules ترجمه شده‌اند. صفحه مدیریت شعب، پوسته گزارش آن، گردش‌کار انتقال موجودی و مدیریت اعضای شعب نیز به دیکشنری مرکزی پنج‌زبانه متصل‌اند؛ Unmigrated Intelligence sections intentionally retain Persian fallback؛ سایر صفحات، پیام‌های API و پذیرش کامل RTL/LTR همچنان بازند | Localize remaining pages/server messages; complete RTL/LTR QA and remove hard-coded user copy |
| 24 | Date/Time & Timezone | 🟡 Persian Calendar و timezone فعالیت موجودند؛ فهرست پروژه‌ها از formatLocaleDate مشترک و تقویم شمسی/میلادی بر اساس زبان استفاده می‌کند؛ یکپارچه‌سازی همه ورودی/خروجی باز | تقویم شمسی در فارسی و تاریخ Gregorian locale-aware در چهار زبان برای تاریخچه انتقال شعب نیز افزوده شد؛ سایر ورودی/خروجی‌های تاریخ، UTC backend و timezone-aware UI |
| 25 | Mobile-first & Responsive Workspace | 🟡 فهرست پروژه‌ها اکنون در موبایل و تبلت به کارت‌های دارای انتخاب گروهی، وضعیت، کارفرما/پیمانکار، تاریخ و نمایش بودجه با مجوز تبدیل می‌شود؛ جدول عریض فقط در نمایشگرهای بزرگ فعال است؛ پذیرش تمام 131 صفحه باز | safe area، tables، touch و gesture alternatives و مرورگر در همه صفحات |
| 26 | Performance UX | 🟡 loading/route transition/PWA foundations موجود؛ baseline جامع باز | حفظ loading فعلی، کاهش CLS، cache freshness، image/virtualization |
| 27 | Privacy Dashboard & Security | 🟡 settings امنیت و analytics consent موجود؛ privacy hub کامل باز | sessions/export/delete transparency و re-auth برای اقدام حساس |
| 28 | Learning Center & Product Tours | 🟡 کتابخانه عمومی ۲۹ مقاله منتشرشده، جست‌وجوی چندواژه‌ای، TOC، مقالات مرتبط و بازخورد فعال‌اند؛ Contextual Help صفحه اعضای Tenant را اکنون مستقیماً به مقاله منتشرشده «اعضا و دسترسی‌ها» متصل می‌کند؛ Tour این صفحه یک گام چهارم اختصاصی دارد و سایر راهنماها سه‌مرحله‌ای می‌مانند | نسخه‌بندی معتبر براساس release واقعی، تکمیل راهنماهای سطح عملیات/فرم و پوشش کامل پنج‌زبانه/صفحه‌خوان |
| 29 | Cognitive UX / Progressive Complexity | 🟡 فرم ساخت کمپین Growth فیلدهای ضروری را در اولویت نمایش می‌دهد؛ UTMهای اختیاری در یک disclosure بومی و قابل‌دسترسی، بسته به‌صورت پیش‌فرض و بدون حذف از payload قرار گرفته‌اند | ممیزی سراسری همه فرم‌ها، اصطلاحات، سلسله‌مراتب، هشدار قبل از مخفی‌سازی/از دست‌رفتن داده و progressive disclosure صفحه‌به‌صفحه |
| 30 | Clipboard, Deep Links & Sharing | 🟡 Shared Clipboard hook is SSR-safe and protects copied-state ordering under concurrent calls; Feature Discovery copies allow-listed same-origin internal links with localized success/failure feedback | Public read-only sharing with a separate scoped grant, expiry/revocation and access review; never treat an authenticated internal link as a public share |
| 31 | UX Analytics & Session Privacy | 🟡 Platform Intelligence event pipeline موجود؛ replay/heatmap و شاخص‌های تکمیلی باز | consent، masking، retention و access-control |
| 32 | Shared Architecture & Services | 🟡 UserPreferenceService اکنون palette، راهنمای dismissal و وضعیت onboarding را account-scoped ذخیره می‌کند؛ locale/layout/form/motion services باز | گسترش allow-list با schema/versioning و قرارداد یکپارچه ترجیحات |
| 33 | Unit / Integration / E2E | 🟢 Exact validation SHA `07e8948`: full SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, production build and loyalty regression passed. Assistant4 Browser/Axe, real browser-to-Laravel API and action/form lifecycle E2E passed. MySQL 8.4 full Laravel suite and rollback/reapply passed. Security Audit passed. Live Piper/Qwen were skipped in the manual run; preceding push run `8deaa7c` passed real Persian Piper/Whisper and Qwen3.5 inference/tool calls. This weight-edit guidance slice requires fresh exact-head Oxfmt, SQLite/frontend/build, Browser/Axe, MySQL and Security validation. | Verify exact-head CI for weight edit guidance; continue remaining operational forms and owner WAMP/mobile/keyboard/screen-reader acceptance |
| 34 | Security & Tenant Isolation | 🟡 guardها و policyهای موجود؛ regression این مأموریت باز | عدم cross-user/tenant leak، whitelist و server validation |
| 35 | Visual QA و Route Inventory | 🟡 inventory اولیه 131 صفحه و 86 component موجود | route:list runtime، ماتریس 131 صفحه و مرورگر در breakpointها |
| 36 | Localization of backend errors/validation | 🟡 Laravel validation catalog in five locales, AI schema error mapping and token-authenticated API locale middleware have been added; broader API/controller error coverage remains | Translate all backend and API errors with account/workspace locale |
| 37 | Offline / Recovery / Network | 🟡 PWA has a data-free offline fallback localized in fa/en/zh/fr/ru via an allow-listed device locale preference; connection/install/update status is localized and stale information is flagged. Offline queues, idempotent retries and broader recovery remain open | وضعیت اتصال، retry idempotent و عدم نمایش cache به‌عنوان داده تازه |
| 38 | Final acceptance & handoff | ⬜ باز | همه دامنه‌ها evidence-backed، CI exact-head، WAMP/browser/RTL/accessibility QA و checkpoint قابل اتکا |

## برش پیاده‌سازی — Theme Palette، Contextual Assistance و Onboarding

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

### Contextual Assistance
- `resources/js/components/contextual-help.tsx` در هر دو گونه AppShell نصب است و routeهای داشبورد، ظاهر، دستیار، مالی، workspace، ادمین و عمومی را به راهنمای کوتاه وصل می‌کند.
- Radix Sheet با focus management/keyboard، progressbar، نکات و مرحله‌های کوتاه، لینک مرکز آموزش و کنترل راهنمای دستی دارد.
- auto-open فقط یک مرتبه در هر session و فقط در dashboard است؛ dismissal از طریق `user_preferences` برای همان حساب ذخیره می‌شود.
- Feature test و frontend contract در `ContextualHelpPreferenceTest.php` و `contextual-help.test.mjs` اضافه شده‌اند.

### Progressive Onboarding
- `resources/js/components/progressive-onboarding-checklist.tsx` روی داشبورد شخصی نصب شده است.
- چهار مرحله profile، appearance، workspace و learning به مقصدهای موجود در محصول لینک می‌شوند.
- کاربر هر مرحله را complete، skip یا reset می‌کند؛ پیشرفت با progressbar و وضعیت قابل صفحه‌خوان ارائه می‌شود.
- وضعیت هر مرحله با کلید مستقل در `user_preferences` ذخیره می‌شود تا به‌روزرسانی هم‌زمان مرحله‌های دیگر را overwrite نکند.
- Feature test و frontend contract برای ذخیره، رد وضعیت نامعتبر و جداسازی حساب‌ها افزوده شده‌اند.
- این پیاده‌سازی هنوز هوشمندی بر مبنای تشخیص واقعی تکمیل تسک، تطبیق پلن/نقش و مرورگر acceptance ندارد.


## Development continuation — 2026-12-20

This section records work performed after the original isolated-branch implementation was ported to the owner-designated `development` branch. The source branch `feature/lenya-comprehensive-ux-experience` remains read-only; it is diverged from current development and is not the active integration target.

- Current post-format application/test candidate: `9c74c79d1a3f8888f1a50aefe9a73a2105f26612`.
- Completed this slice: all 13 platform-administration navigation labels, the two current-state indicators, and collapsed/visible admin labels now resolve through the central five-locale dictionary.
- Updated the frontend contract to require all 15 keys in each of fa/en/zh/fr/ru and to reject legacy hard-coded Persian admin menu labels.
- The development frontend formatter run `50698242213` succeeded and produced the Oxfmt-only follow-up commit. Tests, MySQL and security checks for the post-format candidate are still pending/queued; no success claim is made.
- This slice does not complete global internationalization: workspace navigation group labels, product pages, server validation errors, date/time coverage across all forms, and all other page content still require audit and translation.
- Next: collect exact-head checks, then continue with the remaining Smart Forms/client-server validation and broader locale coverage.


## Development continuation — AI Form Draft client validation — 2026-12-20

- Added required-field validation before requesting a server preview; required text fields also reject whitespace-only values.
- Kept the preview action enabled so invalid input produces field-level feedback instead of a disabled dead end.
- Added first-invalid-field focus, `aria-required`, inline `aria-invalid` / `aria-describedby`, and one accessible summary announcement.
- Preserved entered values on validation/API failure and clear only the corrected field's error.
- The AI form wrapper messages are now available in fa/en/zh/fr/ru and the form direction follows the selected locale.
- Registered `tests/Frontend/AI/form-draft-validation.test.mjs` in the frontend contracts script. Exact-head tests/build/browser/security results are not yet confirmed green.
- Remaining for this feature: translate server-provided form labels/titles/options and server validation responses; evaluate whether common validation primitives should be extracted for non-AI product forms; add autosave/draft recovery only with safe persistence semantics.


## Continuation log — branch controls and notification localization — 2026-12-20

- Source development HEAD for this slice: `b65c2270553b91135632498ab5debcac787dc560`. Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; `feature/lenya-comprehensive-ux-experience` remains separate and unchanged at `ed56c82064201c54685eb77673d851bdc564baf7`.
- Localized `WorkspaceBranchSwitcher`, `WorkspaceOnboardingStepper` and `BranchCard`: five-locale labels, status, accessible names, count formatting, RTL/LTR container and locale-aware address punctuation. Existing permissions, business vertical detection and main-branch deletion guard were preserved.
- Localized `NotificationCenter`: five-locale unread counter/aria label, menu title, mark-all-read, empty state, view-all, overflow count, locale-aware date/time and menu direction. Existing polling and read-all route remain intact.
- Added/registered regression contracts: `tests/Frontend/Workspaces/branch-components-localization.test.mjs` and `tests/Frontend/Announcements/notification-center-localization.test.mjs`.
- Activity calendar, branch-control and notification-center slices are source-reviewed; formatter/test/security/MySQL results must still be verified at the post-format exact HEAD. This log does not claim CI success.


## Continuation log — notification dropdown direction correction — 2026-12-20

- Code HEAD associated with this correction: `8ebbc7fe70cd1ad8f417b7948e4519ff2887e92e` (the latest checkpoint commit only updates documentation).
- The notification dropdown's text direction is now applied to an inner wrapper with both `dir` and `lang`, rather than passing unsupported attributes directly to the Radix dropdown content component.
- Contract test updated accordingly. Exact-head formatter, tests, MySQL and security are pending/in progress; no full acceptance claimed.
- Next: verify current GitHub Actions and continue remaining page-level translations and the broader 38-point UX roadmap.


## Continuation log — command center descriptions — 2026-12-20

- Source HEAD before this roadmap update: `fa07b23921a8a3e8163d5971d65db9ac62ada09b`.
- Added translated descriptions for command-center groups 01–04 and shortcut entries 001–026 across fa/en/zh/fr/ru. Optional description keys now flow through the existing shortcut model; untranslated entries retain their Persian-only fallback rather than showing blank descriptions for other locales.
- The existing workspace-navigation contract was extended to assert the added dictionary keys across all five locales. Exact-head CI is not yet recorded as passing in this log.


## Continuation log — full command-center descriptions and tenancy test fixture — 2026-12-20

- Code HEAD for this checkpoint: `2720c5059c1fee799e20c15712c4e9804f191ef9` (roadmap/checkpoint commits after the code changes only update documentation).
- All 103 shortcut descriptions in the Command Center now use translation keys in fa/en/zh/fr/ru. Group descriptions cover numeric groups 01–11 and 14 plus the restaurant, gaming, hospitality and rental groups. The navigation contract verifies presence in all five dictionaries.
- The full SQLite suite had previously exposed two test errors following HTTP requests, where the test called tenant-scoped model/service code after the scoped current-tenant context had been cleared. The two test methods now explicitly restore the tenant context; no production tenancy protections or service logic were changed. Verify this fix on the exact current SHA.
- Latest exact-head CI before docs updates: security queued, tests pending, MySQL pending. Previous formatter passed on the preceding UI code SHA; no final green suite is claimed.
- Next: verify current test/MySQL/security workflows, then continue remaining product-page/server-message translations and the shared Smart Forms/accessibility work.


## Continuation log — settings security and avatar localization — 2026-12-20/21

- Code HEAD: `3c7d6164fc6d3ce244637498b27e9c35eee1e99b` (roadmap/checkpoint commits after the code change are docs-only).
- Security, sessions, account deletion, MFA, passkeys and avatar gallery are now localized in five languages; profile/privacy/feedback and shared settings shell were completed in the preceding slice. The security and settings localization contracts are updated and registered.
- The settings Playwright failure was isolated to the visible recovery-code toggle text; the localized description was restored in code. The latest Playwright run and SQLite/MySQL acceptance must be verified; no final green suite is claimed.
- Next: refresh exact-head results, fix only evidence-backed regressions, and continue the remaining product-page/server-message localization and broader UX roadmap.


## Continuation log — announcements inbox localization — 2026-12-20

- Current code SHA: `6fb0c47ca87df26d45e14e25091ca502d016ca16`.
- Announcements inbox page now fully uses selected locale/direction and locale-aware dates/counts; all visible interface copy is provided in five locale dictionaries. Laravel success flashes and pagination labels now have five language catalogs.
- Added and registered the announcements localization contract; permission and per-user read boundaries are unchanged.
- Formatter passed on implementation commit; exact-head SQLite/MySQL/security remain pending/in progress. No final acceptance claim.


## Continuation log — Personal Finance shared shell and overview localization — 2026-12-20

- Added five-locale shared Finance shell and overview copy, RTL/LTR direction, locale-aware dates/numbers, and exact BigInt currency formatting. Previous default Persian amount formatter is preserved.
- Regression contracts now check the new dashboard labels and date handling. Exact large-amount formatter test is registered.
- Formatter passed; SQLite and MySQL are active; security audit passed. Remaining Finance subpages and sample fixture localization are open.


## Development continuation — permission-aware project bulk export — 2026-12-23

- Active branch: `development`; this remains the owner-designated work branch. The historical source branch `feature/lenya-comprehensive-ux-experience` is read-only and is not an integration target.
- Projects list now uses the shared `useBulkSelection`, `BulkActionToolbar` and `BulkActionConfirmDialog` primitives. Selection is scoped to the current workspace/current page and capped at 50.
- Added a reviewed CSV export endpoint. The service revalidates the active tenant, workspace, project permission and branch access for every requested ID. Mixed, foreign-workspace, foreign-tenant or unknown IDs fail closed instead of returning partial data.
- Financial columns are selected as SQL NULL unless the actor has `finance.view`; no client-side hiding is trusted for export authorization.
- CSV output is UTF-8 with BOM, locale-specific headers in fa/en/zh/fr/ru, private/no-store caching and formula-injection protection for string cells.
- Regression coverage added for a successful authorized export, the CSV response body, and rejection of an ID from another workspace. The registered frontend bulk-action contract now checks Projects wiring and all five locale dictionaries.
- Exact-HEAD formatter, PHP/TypeScript quality, frontend contracts/build, SQLite, MySQL and browser results are pending for the resulting commit. No test is claimed passing in this entry.
- Next: verify every exact-HEAD workflow; continue adding safe bulk operations to remaining eligible modules and broaden page-level keyboard/responsive acceptance.


## Smart Navigation — route-visit recording and adoption audit — 2026-12-23

- Active branch: `development`; base HEAD `82fc764b474bbb23f7610fd4023e5de2f2d77394`. Historical branch `feature/lenya-comprehensive-ux-experience` is not the active work target.
- Recent/pinned/frequent shortcut data is already persisted per account through `UserPreferenceService`; server validation rejects external URLs, query/fragment paths and traversal, and limits stored entries.
- Command Center used to record a shortcut at click time, even before an Inertia navigation completed; sidebar and mobile-dock visits were not recorded through that handler.
- The current implementation now observes the rendered Inertia pathname and records only when it matches an existing permission-filtered shortcut. Duplicate rerenders do not increment usage; branch-bound destinations are not recorded while branch setup is required. Search/filter query changes do not create extra visits.
- Added a frontend contract to ensure usage recording stays out of the click handler and remains attached to route changes.
- Admin Feature Adoption was verified in `PlatformIntelligenceMetrics::customerProfile` and `resources/js/pages/admin/intelligence/customer.tsx`: the per-account checklist includes catalog features, counts, first/last use, unknown feature keys, consent gating, and audited admin access. Remaining work is wider consented event coverage and cohort/aggregate filters, not creation of the customer report.
- Exact-head formatting, SQLite/MySQL, static quality, frontend contracts, build, and browser validation must be rechecked after this commit. No unrun test is recorded as passing.


## Smart Navigation — Recent Items in Workspace sidebar — 2026-12-23

- The Workspace sidebar now shows the account's latest permitted shortcut destinations from the existing navigation preference store.
- Recent items are filtered through the active permission-aware shortcut catalogue; stale/unavailable paths are omitted.
- Pinned destinations and the active page are excluded from the Recent list to avoid duplicates.
- Recent and pinned links use the same Inertia navigation and branch-setup guard; collapsed sidebar mode retains accessible item titles.
- Shortcut usage continues to be recorded by the shared route observer only after a successful rendered route, avoiding click-time double counts.
- The existing Command Center remains the management surface for pin/unpin; its recent and frequent sections remain available.
- Exact-HEAD tests and browser validation remain pending.


## Notification Center — recipient-scoped search and archive — 2026-12-23

- Added `archived_at` to the per-user `platform_announcement_user` delivery record; the announcement itself remains shared and unchanged.
- The inbox supports search over title/body and All, Unread and Archived views. Search is applied only after filtering by the authenticated recipient; archived deliveries are excluded from active inbox views.
- Archive and restore endpoints update only the current user's delivery row. They do not change `read_at`, and an account cannot archive an announcement delivered only to another account.
- Bulk mark-read and mark-all-read skip archived announcements. The shared unread count and header dropdown now exclude archived deliveries.
- Search, filters, empty states and archive/restore feedback are translated across fa/en/zh/fr/ru.
- Regression tests cover recipient-only search, per-recipient archive/restore, read-state preservation and attempts to archive another account's announcement.
- Exact-HEAD frontend/PHP/MySQL/security/browser validation remains pending; no result is claimed as passing until the new commit completes CI.


## Notification settings — account-scoped delivery preferences — 2026-12-23

- Added account settings for optional product, workspace and billing announcement categories, stored per account with enabled defaults.
- Security-category announcements remain mandatory and are never user-configurable; publishing delivers them to all accounts even when optional categories are disabled.
- Announcement publishing, inbox cards, header dropdown and admin history now carry allow-listed category data.
- Added localized category and settings copy for fa/en/zh/fr/ru, feature tests, frontend contracts and a Settings browser scenario.
- The Settings browser follow-up also removes the Cancel button's conflicting custom click handler so Radix closes the controlled dialog through its root state callback; no destructive request is sent.
- Exact-HEAD validation is pending. Other previously identified WCAG/mobile, SPA navigation, adaptive UX, undo/redo and telemetry gaps remain open.


## Notification preferences — CI regression follow-up — 2026-12-23

- CI on `5c7a9d969b09ab6608139f15a6642e8f7d4ed34f` confirmed the security audit and focused Growth/MySQL migrations pass, while finding five quality/test defects: TypeScript dynamic-form-error indexing, an over-escaped frontend regex, one Pint control-structure style violation, a strict-order assertion against MySQL JSON keys, and a Settings browser failure where Cancel did not close the delete-account dialog.
- The TypeScript form error access now uses a typed read-only error map and renders form-level and category-level errors accessibly.
- Frontend contract checks now use literal source assertions instead of fragile escaped regular expressions.
- Growth announcement controller branches now follow the repository's Pint style.
- The account-preference feature test normalizes JSON map keys before strict value comparison, matching MySQL's JSON object semantics while still comparing every value.
- Delete-account Cancel now explicitly closes the controlled dialog and resets only local form state. It never submits the delete request.
- These corrections require exact-HEAD CI confirmation. Broader WCAG/mobile, SPA navigation, adaptive UX, undo/redo and telemetry gaps remain open.


## Settings dialog and route-contract follow-up — 2026-12-23

- The Settings browser run on `ce107df2064ee8f6f7fa84296c96c4339c64929f` completed 11/12: the Cancel action still failed to close the controlled account-deletion dialog. The notification-preferences browser scenario itself passed.
- The account-deletion confirmation now delegates open/close state to Radix (uncontrolled root) and uses the native `DialogClose` primitive for Cancel. Form errors/data reset on the normal close callback only; while deletion is processing, the Cancel control remains disabled.
- The notification-settings frontend contract now checks the actual Laravel route literal without a leading slash.
- These fixes remain pending exact-head browser/frontend CI. Do not mark the dialog or notification-settings validation accepted until CI passes.


## Dialog import correction — 2026-12-23

- Playwright on `d183e18b2d4bfa4eba9c306f711872fcb276584d` exposed a runtime ReferenceError: `DialogClose is not defined`. The DialogClose JSX had been restored with the native uncontrolled Radix pattern, but the named component import was omitted.
- Restored the `DialogClose` import. The next Settings browser run must exercise the actual close action before this is accepted.


## Account deletion dialog follow-up — 2026-12-23

- Playwright on `d0dddd2ef9269186debe1166f0b1c61b46e44b14` passed 11/12. The account deletion Cancel dialog remained visible; the notification category preferences test passed.
- The Cancel control now renders Radix's native `DialogClose` button (no custom Button/Slot child). Non-destructive form-state reset is moved to `DialogContent.onCloseAutoFocus`, and the Dialog root no longer has a custom state callback. Re-validate with Playwright.
- Cross-domain frontend contract suite on d0 reports 13 failures in legacy source-string checks across announcements, bulk actions, money input, calendars, security settings, shared operations and personal-finance charts. Static TypeScript/Pint/OpenAPI and all SQLite checks before frontend contract tests passed. These contracts are being updated only where assertions no longer describe the current implementation; functional behavior must remain covered.


## UX mission audit and continuation — 2026-12-23

### وضعیت کلان مأموریت

این ماتریس، وضعیت واقعی شاخهٔ فعال را نشان می‌دهد؛ زیرساخت موجود به‌تنهایی به معنی تکمیل سراسری نیست.

**پیاده‌سازی‌های پایهٔ موجود و متصل به محصول**
- Design System پایه، پالت‌های روشن/تاریک و پنج رنگ، ترجیح حساب‌محور ظاهر.
- Contextual Help و چک‌لیست Onboarding با ذخیرهٔ per-account.
- Dashboard Layout Builder با reorder، پنهان‌سازی و اندازه‌های قابل ذخیره و history محدود.
- Smart Navigation مجوزمحور، Command Center، pinned/recent/frequent و ثبت route visit.
- Notification Center و inbox با خواندن، جست‌وجو، archive/restore و ترجیحات category.
- Bulk selection / confirmation و خروجی CSV پروژه با کنترل مجوز و tenant در سرور.
- زیرساخت ترجمهٔ پنج زبان و RTL/LTR در بخش‌های زیادی از Settings، Navigation، Notifications، AI Forms و Personal Finance.
- اعتبارسنجی مشترک در چند فرم، قالب پولی با پیام locale-aware و نگاشت بخشی از خطاهای سرور.
- Persian/Gregorian calendar، نگهداری تاریخ استاندارد و قالب‌بندی timezone-aware در صفحات منتخب.
- گزارش Feature Adoption حساب‌محور در Platform Intelligence و بخش‌هایی از Security/Privacy.

**نیمه‌تمام و نیازمند گسترش**
- پوشش کامل فرم‌ها/جداول، autosave و draft recovery، ورودی‌های شرطی و چندمرحله‌ای.
- Drag & Drop در همهٔ سطوح مجاز، جایگزین‌های لمسی/صفحه‌کلید و Undo/Redo فراتر از layout.
- تکمیل پنج‌زبانه‌سازی تمام صفحات و خطاهای backend/API؛ حذف متن ثابت و مرور RTL/LTR.
- WCAG 2.2 AA در تمام صفحات و Dialogها، screen reader، contrast، zoom و touch targets.
- Search/Discovery چنددامنه‌ای با فیلترهای مجوز و preview؛ گسترش bulk actions به فایل‌ها، اسناد و سایر جدول‌ها.
- تجربهٔ موبایل، عملکرد/offline/cache، پوشش جامع privacy، اعلان‌های زنده و retry.
- Agentic UX با plan/step/stop/preview/approval و پوشش telemetry با consent و masking.

**بخش‌های عمدتاً باز**
- Adaptive Experience محصولی و مبتنی بر نقش/دستگاه.
- Inline Editing / Quick Create به‌صورت سراسری.
- Live Presence، Change Ownership، Task Assignment و Review/Approval.
- ممیزی سراسری Cognitive UX و Progressive Complexity.
- Session Replay/Heatmaps و funnel/time-on-task با طراحی رضایت، retention و کنترل دسترسی.
- پذیرش انتها‌به‌انتها در تمام routeها، اندازه‌نمایشگرها و زبان‌ها.

### آخرین ممیزی CI و تست قراردادها

- آخرین HEAD بررسی‌شده پیش از این اصلاح: `77cf110e23ff3dfb2c98441522b85d0b64083fec` روی `development`.
- آزمون workflow شمارهٔ `51364041710`: از ۶۲۴ قرارداد فرانت‌اند، ۶۱۱ موفق و ۱۳ ناموفق؛ مرحلهٔ ساخت frontend به علت شکست قراردادها اجرا نشد.
- شکست‌ها با کد واقعی تطبیق داده شدند: نام متغیر readiness در Announcement، دانلود CSV با anchor هم‌مبدأ، ترجمهٔ کلیدهای پویا، نام helper تقویم، regexهای over-escaped، comma formatter، callbackهای onError، کلیدهای ترجمهٔ عملیات، aria labels نمودار و شناسهٔ واقعی فیلد مقدار.
- Commit تستی `1a3a05d3e845ad35d2e936bc35e7de6d8bd0b7bb` فقط قراردادهای فرانت‌اند را به رفتار واقعی به‌روزرسانی می‌کند؛ منطق محصول یا تست‌های امنیت/مجوز حذف یا تضعیف نشده‌اند.
- MySQL workflow `51364046915` و Security Audit workflow `51364053506` روی HEAD قبلی موفق بودند. نتیجهٔ آن‌ها جایگزین اجرای مجدد روی SHA جدید نیست.
- Browser acceptance برای رفتار Cancel در پنجرهٔ حذف حساب روی نسخهٔ فعلی هنوز تأیید نشده است؛ نتیجهٔ قدیمی ۱۱/۱۲ روی SHA قدیمی ملاک پذیرش نیست.

### اقدام بعدی

1. ثبت commitهای این برش روی `development` و اجرای مجدد CI روی SHA دقیق.
2. رسیدگی به هر failure واقعی تازه؛ سپس اجرای Settings Playwright برای تأیید بسته‌شدن Dialog با Cancel.
3. ادامه از دامنه‌های ناقص ماتریس، به‌ترتیب: Smart Forms و دسترس‌پذیری، Drag/Undo، Search/Discovery و bulk actions، پنج‌زبانه‌سازی و mobile/performance، سپس Agentic UX و analytics/privacy.
4. به‌روزرسانی همین ماتریس با شواهد هر SHA؛ هیچ دامنه‌ای پیش از تست واقعی Complete اعلام نشود.

`main` در SHA `0339f608ea3055254128e7008210a1311838a14d` باقی می‌ماند. هیچ PR، merge یا تغییر مستقیمی روی `main` انجام نشده است.

## Account deletion Cancel — state-controlled dialog follow-up — 2026-12-23

- The native Radix close primitive remained visibly open in the 11/12 Playwright run, so the delete-account dialog now has explicit controlled open state.
- Cancel is a non-submitting button that sets the controlled state to false. It never calls the account deletion route; the local password draft/errors reset on the dialog's normal close autofocus lifecycle.
- The browser QA must verify hidden state and zero mutation requests on the new SHA before marking this behavior complete.
- Exact-head CI is pending; main remains untouched.
## Account deletion dialog — form and modal controls separated — 2026-12-23

- Settings browser QA on `a88f3cd20979bdbd0ad04ec7dc6157ba79ab888f` still failed 1/12 because Cancel did not close the dialog, despite a direct native button close handler.
- Cancel and Confirm now live in DialogFooter outside the `<form>`. Cancel is a Radix `DialogClose` button; Confirm submits the isolated form by HTML `form` association. This keeps DELETE reachable only through the confirmation path and avoids form event handling around Cancel.
- Processing state still disables Cancel and prevents Escape/outside dismissal while an active delete is underway.
- Exact-head browser/axe and full CI remain required before acceptance.
## Account deletion Cancel — capture-phase close fallback — 2026-12-23

- Moving the Cancel footer outside the form did not resolve Playwright (11/12 on `934d28a6afba512e28c13188f459869c954348d4`).
- Added capture-phase click handling at DialogContent, targeting only the explicit cancel button and closing controlled state before child event handlers. Processing guard remains; no destructive path is connected to Cancel.
- Exact-head browser/axe verification remains required.

## Accessibility — skip-to-main focus handoff — 2026-12-23

- Both authenticated navigation header variants provide a localized skip-to-main link; RTL/LTR placement uses logical inline-start.
- The common `AppContent` exposes the `#main-content` target as focusable (`tabIndex={-1}`) for sidebar, header and standalone variants.
- Added a visible focus outline to the destination so keyboard users can identify the handoff after activating the skip link. Reduced-motion handling for the link remains unchanged.
- The LTR/navigation contract now verifies all three target variants and the focus indicator. Exact-head test/browser results remain pending.
- This is one focused WCAG improvement, not completion of the full 2.2 AA audit.


## PWA Offline / Update / Install — five-locale status surface — 2026-12-23

- PWA status previously hard-coded Persian copy and forced RTL even though the application supports fa/en/zh/fr/ru.
- Online/offline notice, service-worker update, reload action, install prompt and iOS install guide now use the selected account locale and direction.
- The offline notice now explicitly warns that displayed data may be stale and distinguishes server-dependent actions from locally visible content.
- Status prompts are politely announced and the PWA contract verifies all keys exist in each of the five locale dictionaries.
- This improves the status surface only. Offline fallback navigation, queued mutation retries and recovery across the rest of the product remain open.


## Static offline fallback — localized, data-free recovery page — 2026-12-23

- The Service Worker still returns only the static offline.html for failed full-document navigation. It does not cache authenticated HTML, Inertia page props, API responses, or mutation results.
- The authenticated PWA status persists only the normalized locale code (fa, en, zh, fr, ru) in localStorage. The static fallback checks the exact allow-list and defaults to Persian if storage is blocked or malformed.
- The fallback sets the correct language tag and text direction, and localizes its title, status heading, explanation, retry button and permitted-local-draft hint using textContent only.
- Automated contracts verify all five dictionary entries, storage validation, fallback behavior, keyboard focus styling, polite status semantics and absence of account/session payloads.
- This closes localization of the static offline surface, not general offline operation queues or idempotent recovery.


## Contextual help — interactive spotlight behavior — 2026-12-23

- The existing route-aware contextual help now offers a step-specific “spotlight this section” action.
- A static allow-list maps each guide context and step to a target name. Until the page-target markers are attached in the next slice, the feature safely falls back to the page heading/main target.
- Activation closes the help sheet, scrolls to the target, transfers focus for keyboard users, applies a visible outline/halo for 2.6 seconds and restores any temporary tabindex change.
- Scroll respects prefers-reduced-motion and the visible action/feedback is translated across fa/en/zh/fr/ru.
- Frontend contract checks cover the action wiring, allow-list, focus handoff, cleanup and reduced-motion style.
- Exact-head browser acceptance remains pending; this is not full completion of contextual help across all routes.


## CI verification follow-up — 2026-12-23

- Contextual-help step spotlight is wired to real targets across dashboard, appearance, AI, workspace index, admin and Feature Discovery; finance currently uses the safe page-heading/main fallback until finance-specific target IDs are added.
- The Personal Finance contract test now asserts the relative translation keys consumed by the page's `t(...)` helper rather than searching for fully-qualified keys that are resolved centrally by that helper.
- Assistant 4 browser form-draft coverage now accepts the accessible manual-save or autosave status message, and still asserts a server PATCH occurred and that saving/previewing a draft does not execute another operation.
- Earlier exact-head checks: MySQL and frontend formatting passed; Security Audit failed on the medium transitive `spomky-labs/pki-framework 1.6.4` advisory; SQLite/frontend contract and Assistant 4 browser had the two test-contract failures described above. A stable patched upstream release must be verified before dependency remediation.
- Contextual help remains 🟡 because finance and remaining route inventory need target IDs, operation-level guidance and full browser coverage.


## Contextual Assistance / Learning Center — target coverage correction — 2026-12-23

- Rechecked the actual page sources and contextual-help frontend contracts: the Personal Finance overview, transactions and reports pages already expose `finance-overview`, `finance-transactions` and `finance-reports`. These targets are present in the 21-target contract inventory; no duplicate page attributes were added.
- Row 3 is now explicit that the remaining contextual-help work is operation-level guidance, broader route inventory and browser/screen-reader acceptance, not missing finance markers.
- Row 28 now distinguishes the completed three-step route-aware Spotlight tour from the still-open versioned/searchable Learning Center and operation-linked help content.


## Clipboard helper — reliability and feedback verification — 2026-12-23

- Hardened the shared clipboard hook against missing `navigator` and unavailable Clipboard API. Failures are returned as `false`, without throwing in SSR/unsupported contexts or producing console noise.
- Added request sequencing so stale overlapping write completions cannot replace the last requested copied value.
- Feature Discovery already validates its copied internal URLs as same-origin and announces success/failure in all five locales; its existing tests continue to cover the UI outcome and locale coverage.
- This improves clipboard reliability but does not implement a public read-only share grant. Secure public sharing still needs independent access scope, expiry, revocation and tests.


## Notification inbox — category filter with mandatory security visibility — 2026-12-23

- Added a recipient-scoped category query filter for all/product/workspace/billing/security and preserved it through search, unread/archive view changes and pagination.
- Selecting product, workspace or billing also retains security announcements in the result. Selecting Security shows security notices only. The All option shows every category.
- The security visibility guarantee applies to unread, all and archived views because category predicates are layered onto the existing recipient and archive/view query.
- The global unread count remains global, so selecting a category does not make the application badge appear as though other unread messages vanished.
- Added a feature regression covering billing + mandatory security, security-only view and all-category views, plus frontend contract and fa/en/zh/fr/ru label coverage.
- Exact base HEAD: 2ec279c09ca67e961687d3b31fd790a63bab2cc5. Before this slice, current-head Security Audit `51473757229` failed on the known medium PKSA-5fcg-ymjr-sx1z dependency advisory; MySQL `51473753704` was in progress and Tests `51473750319` pending. Re-run all validation on the new exact head.
- `main` was re-read as 0339f608ea3055254128e7008210a1311838a14d and remains unchanged. No PR or merge.


## Notification Center — category-filter exact-head validation checkpoint — 2026-12-23

- Category filter is committed and Oxfmt has produced current `development` HEAD `86ccb8093b9919ddcd1168e88887a18f2893d7fd`.
- The category-filter security invariant is recorded in Row 21: product/workspace/billing filters continue to include mandatory security messages; selecting Security shows security-only; All shows every category.
- Oxfmt completed successfully. Full tests and MySQL are still pending/in progress on the exact head; Security Audit fails on the documented medium transitive Composer advisory. Keep this item 🟡 until exact-head tests and MySQL complete, and until the upstream security advisory has a stable patched release.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge was performed.


## Announcements — reversible bulk archive with security guard — 2026-12-23

- Announcement inbox bulk selection now offers both “mark selected read” and “archive selected”. The set is limited to eligible unread, non-security announcements in the current recipient inbox; security announcements remain visible and are excluded from the selection.
- A separate confirmation dialog explains the reversible outcome. The result summary distinguishes archived counts from read counts.
- Added throttled authenticated `PATCH /announcements/archive-selected`. Each ID is rechecked under row lock against the signed-in recipient record, and outcomes are reported per item as updated/unchanged/failed.
- The backend refuses security-category announcements even for forged direct requests. Already archived deliveries are idempotently reported unchanged; IDs belonging to another user fail without mutation.
- Bulk mark-read now applies the same server-side security-category guard. Single-item actions retain their existing behavior.
- All five PHP and frontend locale dictionaries include the archive confirmation, warning and result copy.
- Added feature regression for recipient isolation, stale already-archived rows and mandatory security protection on both archive and bulk-read endpoints.
- Undo remains a separate explicit restore action per archived announcement; no database content is deleted.


## Bulk archive — JSX dialog grouping correction — 2026-12-23

- Two sibling confirmation dialogs now share a JSX Fragment inside the existing authenticated-view conditional; this fixes the Oxfmt parser failure without changing the operation logic.
- The item selector remains limited to unread non-security deliveries; server-side ownership, lock, idempotency and security-category guards remain authoritative.
- Validation is pending on the correction commit; retain Yellow status until the formatter, frontend contracts, TypeScript, SQLite/MySQL and browser jobs complete.


## Customer 360 localization and exact-head test repair — 2026-12-24

- Customer 360 account details, connected organization/subscription summaries, activity, adoption summaries, known role/module/event/subscription labels and workspace profile labels now use the central fa/en/zh/fr/ru registry.
- The page root uses the selected account locale for `lang` and `dir`; date and date-time display use the central locale-aware formatters. Number formatting follows the same locale.
- Added 80 translated keys per supported language for the Customer 360 profile/metadata surface, in addition to the earlier adoption-view copy; the focused frontend contract checks every key in all five dictionaries.
- Static unrecognized values remain visible as their original value, so the UI does not invent translations for unknown dynamic catalog entries. Product names and private/customer-defined names are not rewritten.
- Exact-head CI evidence is recorded in `docs/DEVELOPMENT_CHECKPOINT.md`. Full MySQL 8.4 passed on `14fa754c`; SQLite/static quality passed; one stale frontend source assertion failed and the build was skipped. The assertion has been corrected on `b9c53056`; rerun on the new exact head is pending.
- Security audit is still blocked by the known medium transitive Composer advisory; no suppression or unverified dependency update was applied.



## Customer 360 — stable workspace profile metadata and module localization — 2026-12-24

- The account profile API now returns `profile_id`, `profile_name_en`, `profile_module_keys` and `licensed_module_keys`. Existing `profile_name`, `profile_modules` and `licensed_modules` fields remain present for compatibility.
- The Customer 360 workspace profile card resolves profile names and both module chip groups through the active fa/en/zh/fr/ru locale.
- Added localized labels for 73 named workspace profiles and all 15 profile module keys, including `project_accounting`. The frontend contract reads the real PHP catalogs and verifies all profile/module/tracked-feature keys in every locale.
- The backend feature test asserts stable identifiers as well as legacy display fields.
- Oxfmt succeeded on candidate `c66042b0` and produced `67bad140`. Exact-head tests remained pending and MySQL 8.4 was still at migrations; Security Audit failed on the existing medium transitive Composer advisory. These must be rechecked before accepting this slice.



## Exact-head acceptance — 2026-12-24 — `3456db9`

- SQLite: 1,941 tests, 23,466 assertions, 13 skipped. Purchase receipt integrity, workflow regression, migration rollback/reapply, static quality and OpenAPI lint passed.
- Frontend: 638 contracts passed, zero failed/skipped; production build passed.
- Loyalty regression: 9 tests, 58 assertions passed.
- MySQL 8.4: full Laravel suite 1,939 passed, 22,802 assertions, 2 skipped; migration rollback/reapply passed.
- Security: Composer and npm audit passed after Composer resolved `spomky-labs/pki-framework 1.6.5`, the stable advisory fix.
- Formatter: Oxfmt succeeded; its style-only commit is the current exact-head candidate.
- AI browser, live Qwen/Piper and authenticated staging load jobs were skipped on this exact-head Tests workflow. Separate predecessor SHA AI browser/voice/live jobs had passed; they are not substitutes for current exact-head browser acceptance.
- Overall mission remains partial: the root Admin Intelligence page, aggregate/cohort adoption analytics, broader event coverage, Learning Center depth, remaining route/page migrations and browser/accessibility acceptance remain open.



## Admin Intelligence localization follow-up — 2026-12-24

- Overview and customer list use the selected account locale (fa/en/zh/fr/ru), including localized navigation/section labels, dates, date-times, numbers and direction/lang attributes.
- Unmigrated sections keep their Persian fallback rather than showing partially translated or mixed-language UI.
- Exact-head tests on `92ffeed3` had 640/641 contracts pass. The sole failure expected a one-line expression and was incompatible with Oxfmt's valid multiline formatting.
- The focused contract now verifies selected-locale resolution and supported-section scope independently from line wrapping; exact-head CI must confirm it.


## Customer 360 cohort filters — 2026-12-24

- Added all/new/active-consented/consented cohort selection and a date range to Customer 360; all counts are aggregate and overlap by design.
- Active cohort membership uses only consented telemetry within the selected dates. Unobserved activity is not inferred as non-use. Individual Customer 360 export remains unavailable.
- The five locale dictionaries include filter labels, metric labels and methodology copy; responsive filters/cards are covered by a frontend source contract.
- Admin Feature Adoption remains 🟡 because broader event coverage and plan/workspace dimensions are still open.


## Workspace Directory — locale and direction correction — 2026-12-24

- The authenticated workspace directory previously hard-coded Persian copy and RTL direction despite the five-locale application shell.
- Added centralized fa/en/zh/fr/ru messages for the page title, heading, explanation, available count, authorized-list label, active/current/switching actions and empty state.
- The page now derives its direction from `localeDirection`, localizes personal/business workspace types and built-in workspace roles, and keeps unknown/custom role labels visible without inventing a translation.
- Workspace switching endpoint, eligibility checks, active-membership projection and duplicate-request guard were not changed.
- Added a registered frontend contract checking all 13 new keys in all five dictionaries, selected-locale direction and translation use.
- Exact-head CI for the new commit is pending; local browser/manual verification is not available in this repository-only editing session. Do not mark the global i18n domain complete.


## Tenant member quick-action feedback — 2026-12-24

- Active branch: `development`; starting HEAD: `1bc7c80394d711b2139415651cbb87d882e933d7`; implementation slice HEAD: `6458f8baa0285a3010afda4a199c993748154393`.
- The Tenant Members status action now disables concurrent status changes, announces the in-progress state, and exposes localized success/error feedback through polite/assertive live regions.
- Added the three feedback strings to fa/en/zh/fr/ru.
- Kept the existing server-owned authorization and mutation boundary: authenticated PATCH route, status allow-list, active Tenant-owner requirement, target-owner/self protections, disabled-account guard, transaction/locking and audit event are unchanged.
- Added and registered `tests/Frontend/Tenancy/tenant-members-quick-actions.test.mjs`, covering UI feedback, all five locales and the existing server-side guardrails.
- Exact-head CI for `6458f8b`: Tests, Security Audit, Growth validation, WAMP AI setup and frontend formatter were queued/pending when checkpointing began. No test/build/browser pass is claimed yet; poll the exact SHA and fix only evidence-backed failures.
- This is one completed quick-action slice, not completion of broad Inline Editing & Quick Actions. `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge was performed.


## Project WBS inline editor — five-locale and direction support — 2026-12-24

- Active branch: `development`; implementation slice HEAD before test registration: `946e414bb4126c4394648441b49a89dae05fc700`; latest application/test registration: `926bf70b63a6614a893a77f4f5e6c11a3ce6bac6`.
- The existing inline WBS stage editor now uses centralized fa/en/zh/fr/ru copy for its edit action, immutable stage-code explanation, form name, title/parent/weight/budget/date labels, save and cancel.
- The budget label interpolates the existing project currency. The edit form follows `localeDirection` without changing the enclosing page's legacy layout.
- The existing edit permission gate (`canManage`), draft-revision requirement, draft-stage restriction, PATCH endpoint, idempotency key and server validation remain unchanged.
- Added and registered `tests/Frontend/Workspaces/project-stage-inline-editor.test.mjs`, checking that the edit form stays permission-gated, uses the existing persistence route, follows locale direction and has all eleven keys exactly once in every locale.
- Exact-head workflows for the latest application/test head were queued/in progress during this update; earlier pushes were cancelled as newer commits arrived. Do not treat cancelled runs as passing. Exact-head formatter, Tests, MySQL and Security results remain to be collected.
- This is a focused editor/i18n completion, not global project-page localization or completion of all Inline Editing & Quick Actions.

## Contextual Assistance — Tenant Members route and tour — 2026-12-24

- Application baseline before final test-only formatter commit: 22b21196d71aecad5e6cad0a27411e0c35ea0e21; formatter-only descendant: 59de9f3809fc7210895a6487abc09021c8c263fd.
- /tenant/members now resolves to the Workspace contextual guide and links directly to the published members-and-access article. The four-step guide is scoped to the Tenant Members route only; all other workspace routes keep the existing three-step tour.
- Added a real workspace-members Spotlight target to both the populated member list and the empty state, so the step remains resolvable regardless of list state.
- Added the fourth step title and description in fa/en/zh/fr/ru and extended the contextual-help contract to cover the route, published article, target, step scope, and exact five-locale key counts. The target contract now covers 22 actual elements.
- Source/locale inspection: 17 focused assertions passed before the final route-scope correction; current test contract and exact-head CI are the acceptance authority.
- Exact application/test SHA 22b21196: Security Audit and frontend formatter passed; formatter generated test-only Oxfmt commit 59de9f3. The Tests workflow was cancelled by that formatter commit. Exact formatter SHA 59de9f3: Security Audit passed and frontend formatter passed; Tests are pending and Operations/MySQL is running at checkpoint time.
- The previous 926bf70 Tests run is still executing and is not a substitute for the current route-guide SHA. No full test or browser pass is claimed yet.
- No permissions, account membership semantics, API endpoints, database state, or article publication status changed. No public release, PR, merge or main change.


## Workspace Branch Cards — permission-aware inline rename — 2026-12-24

- Branch cards now expose a separate inline name editor only when the page grants `canManageBranches`; the existing full branch editor and delete action remain available and are disabled while the inline editor is open.
- The editor submits only the trimmed `name` through the existing `PUT /branches/{branch}` route. No new endpoint, migration, permission rule or branch business rule was introduced.
- The existing UpdateBranchController authorizes `branches.manage` before validation; the existing UpdateBranch service scopes workspace/organization to the current Tenant, locks records, and writes the established audit event.
- Added accessible field naming, required/max-150 client constraints, pending state, cancel, validation/network feedback, and success announcement. Ten new messages are defined in fa/en/zh/fr/ru.
- Added frontend contract and two route-level feature regressions (authorized rename + audit, and empty-name rejection without mutation); registered the contract in `test:frontend:contracts`.
- Exact-head CI is pending; browser interaction and local WAMP acceptance are not claimed.


## Assistant 2 UX — Branch rename operation guidance — 2026-12-24

- Starting development HEAD: `d70be403e6c9e28d45d99a219b9f1347f85b8788`; protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Branch Cards inline rename now explains the exact operation scope: only the display name changes; branch code and existing records remain unchanged.
- The hint is localized in fa/en/zh/fr/ru and is associated with the rename input through `aria-describedby`; an active validation error is included in the same description relationship.
- Added frontend contract assertions for the visible hint, assistive-technology association and all-five-locale dictionary coverage.
- No endpoint, permission, authorization, persistence, audit, schema or branch behavior changed.
- Exact-head CI is pending; local WAMP/browser validation is unavailable in this repository-only editing session. Do not mark the slice accepted until exact-head contracts, formatter, security and applicable test workflows pass.
- Next: collect exact-head CI and continue remaining operation-level help, page-level responsive/accessibility acceptance and route inventory. No PR or merge; `main` untouched.


## Assistant 2 UX — Branch operation-specific Spotlight — 2026-12-25

- Active branch: `development`. Route implementation commit: `2b464862d653a3d2e28f79f3eaa0d0bb15d43b3f`; route-contract commit: `af3a55f3e805b1ba7492847d3371dbe3fef2e9b2`.
- Added operation-specific Spotlight resolution for the workspace branch directory, branch-member details, branch-transfer details and branch reports.
- Reused the existing live page targets (`workspace-overview`, `workspace-actions`, `workspace-list`, `workspace-members`) rather than introducing synthetic or hidden targets.
- Extended the executable contextual-help route contract with four real page-source checks and a negative boundary case to ensure a nested branch detail URL does not incorrectly inherit the branch-directory spotlight.
- No backend authorization, persistence, route behavior or branch mutation logic changed.
- Validation: the updated Node contract has not yet been executed locally. CI for exact head `af3a55f3e805b1ba7492847d3371dbe3fef2e9b2` must confirm frontend contracts, formatter, build, database and security checks. Browser/keyboard/screen-reader review remains outstanding.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- Next: collect exact-head CI and continue operation-specific guide coverage for remaining high-use workspace flows, then perform browser and accessibility acceptance.


## Assistant 2 UX — Workspace Members route-aware Spotlight — 2026-12-25

- Active branch: `development`. Implementation commits: `c431aa5e92d2e3b3b8fc450c10435be3cc1f72a6`, `ae8d9bde8a6a8bf4a4bf5c43cd0058a1de8eb8c2`, `07348baab876f0673d3398cce3e2c4483a69f04b`, `36e613ea6b93f255cf77722894042b411d7cc43d`; test commits: `cfe1c855b25470f203cd9afe637dccb6b46682e5`, `03d60312c6367652f7bf7984aa8b4fba690c9db3`.
- Added a route-specific two-step tour for `/workspaces/{workspace}/members`: Workspace heading and actual member roster. Added the matching DOM markers to the existing page.
- The tour now derives the displayed step count from the resolved route targets (while preserving the dedicated four-step Tenant Members tour). Route changes within the same Workspace guide reset the current step, preventing stale indexes and repeated fallback highlights.
- Extended the registered contextual-help contract with route/query matching, actual page target checks, non-matching segment boundaries and the route-reset/step-count behavior.
- No role, permission, invitation, membership, persistence or backend operation behavior changed.
- Validation: no local project test/build or browser session was available in this repository-only environment. Exact-head CI is required; no passing result is claimed for this increment. Keyboard/screen-reader/mobile acceptance remains open.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- Next: collect exact-head checks and continue operation-specific help for the remaining high-use workspace flows, then perform page-level browser and WCAG acceptance.


## Assistant 2 UX — Project detail contextual Spotlight — 2026-12-25

- Active branch: `development`. Route resolver commit: `496a10ae3c53c8ccb95490893673212cf0ea923a`; live page target commit: `190ab7cd2748654d12e82bed7fa8893961b5ce34`; route-contract commit: `f0bfa733f7d143a4b5366aeb4cfc5828c59f3ad1`.
- Added a route-specific three-step guide for `/workspaces/{workspace}/projects/{project}`: project overview, WBS and periodic progress report.
- Attached the Spotlight markers to the real project header and the actual WBS/progress CardHeaders; the guide remains available even when form controls are hidden by role permissions.
- Added an executable resolver test with query-string handling and checks for all three real DOM targets. Added negative cases proving the project-list route and similarly named project archive paths do not inherit detail-page Spotlights.
- Existing project data, business actions, endpoint behavior and authorization were not changed.
- Validation: the current frontend contract, formatter, build, PHP/DB and browser checks have not run in this repository-only environment. Exact-head CI is required; no passing result is claimed. Visual/mobile/keyboard/screen-reader review remains outstanding.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- Next: expand operation guidance to the project index and continue page-level browser/WCAG acceptance after exact-head CI.


## Assistant 2 UX — Project directory contextual Spotlight — 2026-12-25

- Active branch: `development`. Route-registry correction commit: `ec6d9c6c64ecb877c00fa3743e6af399c14cb786`; project-directory page target commit: `cbe3b5309d31e3b6038c4cb5076cca4471d8ebde`; route-contract commit: `ce3dfe4afc5d7cc69367b10760d4536518c060eb`.
- Added a separate two-step guide for the exact `/workspaces/{workspace}/projects` directory route: page overview and project list. Targets are attached to the always-present page header and list heading, so the guide works for both read-only and manage-capable users.
- Kept project detail as a separate exact one-segment route with its own overview/WBS/progress targets. Nested archive-like paths do not inherit detail Spotlights.
- Rebuilt the Spotlight registry to remove a duplicate object property and normalize branch-route regular expressions; branch and project route contracts are now explicit and segment-safe.
- Extended the registered contextual-help resolver test with the project list/detail routes, query-string handling, and negative nested-path assertions.
- Validation: the updated Node contract, Oxfmt, frontend build, PHP/DB and browser checks have not run here. Exact-head CI is required; no passing result is claimed.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- Next: collect exact-head checks and continue the remaining mission domains; complete visual/mobile/keyboard/screen-reader acceptance.


## Assistant 2 UX — Workspace directory tour correction — 2026-12-25

- Active branch: `development`. Route mapping commit: `96d8b6eaa9325cb731f02cb982d730041d3e9c59`; contract commit: `f7c15a3548c7b12c2fe0b4d8563049216965f222`.
- The exact `/workspaces` directory route now resolves to its three actual page targets: overview, actions and workspace list. This prevents the generic four-step Workspace tour from requesting a members target that does not exist on the directory page.
- Query strings and trailing-slash normalization remain handled by the shared resolver; a Workspace detail URL does not inherit the directory tour.
- No workspace switching, membership, authorization or persistence behavior changed.
- Exact-head tests/build/browser checks remain unverified; no pass is claimed until CI and manual acceptance.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.


## Assistant 2 UX — Dedicated notification settings guide — 2026-12-25

- Active branch: `development`. Commits: locale copy `3a45e0eeded1e5d027ef5c3f9c934ac4fb4b3070`, guide identity/resolver `89969f44f89239db4eec3abe2f3a126d8f7cd3ce`, server dismissal allow-list `3ca9c52f23b617e6864eefd338a7e8dde7d15594`, live page targets `637295da776713d747d73209e4322bc770a35928`, route mapping `6adcdb9838c9111145d35f7fac3dc71bde5a1759`, frontend contract `780fefe42d2a7625603e06629ececc3a32c68bf3`.
- Added a distinct `notifications` guide identity to the contextual-help component and server-side dismissal allow-list.
- Added complete title, description, tips and three step copy in all five supported locales (fa/en/zh/fr/ru). The notification settings route resolves to its two actual targets: page overview and preference categories.
- Added real data-tour markers to the notification settings page and registered route/page/locale assertions in the frontend contextual-help contract.
- Required security notifications are described as mandatory; the guide does not suggest disabling or bypassing them. No notification delivery, preference persistence or server-side notification policy changed.
- Validation: source-level checks confirm all nine guide keys exist in each of five locale dictionaries, the server allow-list contains the ID, and the page contains both referenced targets. The actual frontend test/build, PHP/DB suite, formatter and browser/keyboard/screen-reader checks have not run here; exact-head CI remains required.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- Next: collect exact-head CI and continue route-aware guidance/accessibility improvements across remaining page families.


## Assistant 2 UX — Announcements inbox guide — 2026-12-25

- Active branch: `development`. Commits: five-language copy `48bd6976db06e18679fd748b0f1f82909e88a7f8`, guide identity/resolver/targets `7b240f5eeff24b8ec2f1542252809b23290e413c`, server dismissal allow-list `9100b533f2865475e65427545c4db74384514bfb`, live page markers/content wrapper `7450bf26d763a59a408448b780a7d233dde88aae`, route mapping `727b18c4db69bd3fbfeb60524f96b1ca5dd0f34e`, frontend contract `fbc35cbc4745e7be939fad4bf7d5aadef208f649`.
- Added a dedicated `announcements` guide identity, three-step five-language copy and server-side persisted dismissal support.
- Added real page targets for the announcements overview and the inbox content region. The inbox target wraps filters, bulk actions, empty state and setup notice, so it remains present even when there are no messages or setup is incomplete.
- Added route resolution and frontend contract assertions for the page, both live targets, and all five locale dictionaries. Security announcements remain non-archivable and cannot be selected in bulk; the guide explicitly preserves this behavior.
- No delivery, read/archive, filtering, bulk operation or persistence rules changed.
- Validation: source inspection confirms the two targets, guide identity, server allow-list and all nine translation keys in each of five locales. This is not test execution. Exact-head frontend test/build/formatter, PHP/DB and browser/accessibility checks remain pending.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- Next: exact-head CI and continue remaining route-aware guidance and WCAG acceptance.


## Assistant 2 UX — Personal Finance contextual tour — 2026-12-25

- Added operation-aware Spotlight destinations to the existing Personal Finance routes: overview, accounts, transactions, reports, budgets, goals, recurring reminders and calendar.
- Destination anchors are attached to existing controls and real content containers. Result-list targets are rendered for both populated and empty states. Guide resolution is exact-path and does not apply to download URLs or similarly named routes.
- Added executable route and page-source assertions covering all eight pages and negative path-boundary cases.
- Updated the budget-history test to reflect the existing typed snapshot undo/redo implementation; updated the Tenant Members step-count assertion to be formatting tolerant without weakening route-specific step semantics.
- Application behavior and API contracts remain unchanged. Exact-head test/build/browser acceptance is still required; this is a completed implementation slice, not final UX mission acceptance.



## Assistant 2 UX — Growth contextual tour coverage — 2026-12-25

- The Growth dashboard, CRM lead-management and plan-management routes now each resolve to three route-specific contextual Spotlight targets.
- Targets are attached to visible page overview, KPI/trend, search/filter, list/kanban and storage-capacity content; CRM's list and Kanban alternatives share the same semantic target so the tour works in either view.
- Added executable contracts covering all target elements and preventing similar nested action routes from inheriting the parent page tour.
- No Growth business rule or persistence behavior changed. Exact-head tests and real-browser accessibility/responsive acceptance remain open.



## Assistant 2 UX — Growth admin route coverage — 2026-12-26

- Contextual Spotlight now covers all primary Growth admin pages: dashboard, leads, plans, campaigns, content studio, industries, experiments, synthetic-data demos, marketing Agent and private media.
- Each page has precise, operation-aware DOM targets attached to the existing overview, create/list, search, data-scope, sandbox-history or upload/library elements.
- The seven additional route families are exact-match only. Their nested spend/report/preview/edit/download pages do not inherit an index tour.
- Resolver and live-page source assertions were added. Browser-visible target verification, responsive behavior, accessibility and final five-locale acceptance remain open.



## Assistant 2 UX — Progressive campaign setup — 2026-12-26

- Reduced initial cognitive load in Growth campaign creation by grouping optional UTM Source/Medium/Campaign fields under a native `details/summary` disclosure, collapsed by default.
- Required campaign name/objective/channel and the existing budget, currency and date controls remain visible. UTM inputs remain mounted and submitted unchanged when collapsed; no campaign payload or backend behavior changed.
- The summary is keyboard-operable by native browser semantics, has a minimum 44px target and visible focus styling. A frontend contract verifies all three UTM fields remain optional and inside the disclosure.
- This advances item 29 but does not close its global cognitive UX audit. Exact-head tests/build and visual/browser acceptance are still required.


## Assistant 2 UX — Dedicated business-vertical guides — 2026-12-26

- Added dedicated route-resolved Contextual Help identities for the live Store dashboard and branch-scoped Restaurant, Hospitality and Gaming dashboards. Store guidance also covers its already-targeted catalog, inventory, purchase, sales and directory subpages; the other three guides remain exact-root matches until their subpages have dedicated Spotlight targets.
- Added three-step guidance, practical preflight tips and complete fa/en/zh/fr/ru copy for each vertical. Guidance covers catalog/inventory and purchase/sale verification; restaurant menu/floor, kitchen queue and billing; hospitality availability/reservations/check-in/out/housekeeping/folios; and gaming stations/tariffs/sessions/reservations/waitlist/settlement.
- Added all four guide IDs to the account-scoped dismissal allow-list. The existing preference endpoint remains the only persistence mechanism.
- Added route and boundary contracts, five-locale key assertions through the shared guide contract, real Laravel GET route definition checks, and a backend regression for per-account dismissal persistence.
- Existing Spotlight DOM targets and route registry are reused; no operational or financial business logic changed.
- Exact-head tests/build and visual/browser/mobile/keyboard/screen-reader acceptance remain pending. No UI acceptance is inferred from source contracts alone.


## Assistant 2 UX — Procurement contextual Spotlights — 2026-12-26

- Implementation/test branch: `development`; exact feature/test SHA: `77e53ea6a3839b9ddf68b37e2c983da51337b8df`.
- Connected the existing `/workspaces/{workspace}/operations/procurement` GET page to the existing Operations contextual guide and added three exact-route Spotlight targets: page overview, permission-aware action area and request list.
- The targets are attached to existing page elements or a layout-neutral wrapper. No procurement request, approval, budget, accounting, route authorization or persistence logic changed.
- Added executable contracts for the real nested Laravel GET route, article/guide resolution, Spotlight-to-live-DOM mapping and exclusion of nested request-action URLs.
- Changed files:
  - `resources/js/lib/contextual-article-routes.ts`
  - `resources/js/pages/workspaces/procurement/index.tsx`
  - `tests/Frontend/DesignSystem/contextual-help.test.mjs`
  - `docs/ai-execution/assistant-2/COMPREHENSIVE-UX-ROADMAP.md`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- Automated CI was triggered for the feature/test SHA. Do not mark the change accepted until formatter, frontend contracts/build, SQLite, MySQL 8.4 and Security Audit are checked against the final documentation-synced HEAD. Local WAMP/browser, responsive and screen-reader acceptance have not been performed.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push was performed.
- Next: collect final exact-head CI results, resolve any reproducible failure, then continue remaining operational subpages and cross-module form guidance.


## Assistant 2 UX — Store payment and operational report guidance — 2026-12-26

- Active branch: `development`. Feature/test head before documentation synchronization: `a4f5f5606c93c4de485569af64d9908b5b9112a5`.
- Store purchase payments: added route-specific Spotlights for the existing `/workspaces/{workspace}/store/purchase-payments` page (overview, eligible order list, payment form). The payment form target is only present when an eligible payment form is rendered; the guide can report it unavailable when no order is payable. No payment, accounting, validation or authorization behavior changed.
- Operational reports: generalized the shared report page with an optional vertical-specific guide context. The store, restaurant, gaming and hospitality report wrappers now opt in separately; non-report pages using the same component remain unchanged. Each report route exposes overview, date filters and report results targets.
- Updated contextual guide resolution so branch-scoped Restaurant/Gaming/Hospitality report routes use the correct vertical guide. Added exact-route Spotlight mappings and route-boundary exclusions.
- Expanded frontend contracts to cover the existing Laravel GET/POST payment endpoints, all four real operational report GET routes, guide/article resolution, live target wiring and nested export/payment URL isolation.
- Changed implementation/test files:
  - `resources/js/lib/contextual-article-routes.ts`
  - `resources/js/lib/contextual-help-routes.ts`
  - `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
  - `resources/js/components/verticals/reports/operational-reports-page.tsx`
  - `resources/js/pages/verticals/store/reports/index.tsx`
  - `resources/js/pages/verticals/restaurant/reports/index.tsx`
  - `resources/js/pages/verticals/gaming/reports/index.tsx`
  - `resources/js/pages/verticals/hospitality/reports/index.tsx`
  - `tests/Frontend/DesignSystem/contextual-help.test.mjs`
- Exact-head CI is pending for the code/test head. Formatter, frontend contracts/build, SQLite, MySQL 8.4 full suite and rollback/reapply, Security Audit and browser/Axe acceptance must be confirmed before claiming final acceptance.
- Browser/device/screen-reader acceptance and local WAMP validation have not been performed. No local deployment is claimed.
- Protected `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR, merge, rebase or force-push was performed.
- Next: collect the exact-head CI result, correct any reproducible failure, then continue remaining operational subpages and in-form contextual help.


## Assistant 2 UX — permission-aware Procurement guide — 2026-12-26

- Code/test head: `2001239527e7f0b1dd4029829274b623ed07435e` on `development`.
- Added a dedicated `procurement` contextual guide. Route resolution now chooses it before the broader operations guide, and the guide ID is added to the server-side user-preference allow-list.
- Procurement's four-step tour is permission-aware:
  - Overview and request list remain available to readers.
  - The create-request action and form steps are shown only when the page props do not explicitly deny `canRequest`.
  - Readers without request permission receive the overview and request-list steps only; the tour does not point them at a hidden form.
- Added real target anchors to the existing create-request action area and request form; the existing overview and request-list targets remain unchanged. No request creation, budget reservation, approval, supplier award or purchase-order conversion logic changed.
- Added Persian, English, Chinese, French and Russian guide title/description/tips plus all four step title/description messages.
- Tests cover guide registration, route resolution, the four exact target IDs, permission-aware step count, and locale completeness.
- Changed files:
  - `app/Services/UserPreferences/UserPreferenceService.php`
  - `resources/js/pages/workspaces/procurement/index.tsx`
  - `resources/js/lib/contextual-article-routes.ts`
  - `resources/js/lib/contextual-help-routes.ts`
  - `resources/js/components/contextual-help.tsx`
  - `resources/js/lib/locale.ts`
  - `tests/Frontend/DesignSystem/contextual-help.test.mjs`
- CI snapshot for this exact code/test SHA: frontend formatting **success**; dependency security audit **success**; main tests **pending**; MySQL 8.4 **in progress**. No full test/build or MySQL pass is claimed until those exact runs complete.
- Prior in-scope change on the same development history: Store purchase payments and Store/Restaurant/Gaming/Hospitality operational report Spotlights.
- Browser, mobile, keyboard, screen-reader, Axe and local WAMP acceptance remain outstanding.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No PR, merge, rebase or force-push was performed.
- Next: verify current tests and MySQL result, resolve any reproducible issue, then continue remaining operational subpages and in-form guidance.


## Store catalog Spotlight — route-specific regression guard (2026-12-26)

- The Store landing route keeps only `store-overview`, `store-metrics` and `store-sections`.
- The Store product directory resolves to the three live catalog targets from `OperationsLivePage section="catalog"`; it must not be mistaken for the Store landing page.
- The frontend contract now checks both exact target sets and asserts that nested product routes do not inherit the directory tour. This fixes a contradictory test expectation only; no runtime behavior was changed.
- Exact corrected-HEAD CI is pending; do not mark the broader contextual-assistance workstream complete from this contract alone.



## Assistant 2 UX — POS finalization account accessibility — 2026-12-26

- Added a stable `pos-finalization-account-hint` note ID and connected the POS receiving-account selector to it through the shared `SelectField.describedBy` API. The shared field helper continues to combine hint and validation-error IDs.
- Added a frontend source contract for the selector/note association. The existing localized hint is present in all five supported locales.
- No POS financial/accounting behavior changed.
- Implementation: `5e09b517ca42d3899ad2766e5d64bee93afad622`; contract test: `8f8a5cfafd46e60076cea710f470228fb23d017f`; checkpoint sync: `efdfbb62b4b479bbda50b841719279b5a3279ba6`.
- CI for the code/test SHA: Security Audit succeeded. MySQL 8.4 was still running migrations; full suite and rollback/reapply had not started. Main tests and formatter were queued with no jobs yet. Documentation-only commits after that SHA do not count as exact-HEAD validation.
- NEXT: wait for all exact-code checks, address only reproducible failures, and continue the outstanding 38-domain UX roadmap. Real WAMP/browser/mobile/keyboard/screen-reader acceptance remains mandatory before handoff.


## Assistant 2 UX — Hospitality shared-page route aliases — 2026-12-26

- چهار مسیر GET واقعی Hospitality یعنی `check-in`، `rates`، `rooms` و `room-types` همگی صفحه زنده مشترک را از `HospitalityController::show` ارائه می‌کنند.
- Resolver راهنمای زمینه‌ای اصلاح شد تا این مسیرها به راهنمای Hospitality بروند، نه راهنمای عمومی Workspace.
- Spotlightهای دقیق این چهار مسیر به سه هدف واقعی و موجود صفحه مشترک متصل شدند: overview، metrics و navigation؛ هیچ DOM هدف تکراری یا بخش ساختگی اضافه نشد.
- قرارداد frontend، ثبت مسیر Laravel، انتخاب راهنما، هر سه Spotlight، وجود هدف‌ها در DOM و عدم نشت به مسیر ناشناخته تو‌در‌تو را بررسی می‌کند.
- Commit کد/تست اولیه: `53db37d1bad35b5c0a096fa28e546eed3b0a0fcc`. CI همان SHA خطای escape در regex گزارش کرد؛ اصلاح در commit `7230b65a1ae8a891c4b4faaef9ddade3215cb06d` و formatter موفق در `f56cb172f35ca4e46a74374233d278498b5d37e1` ثبت شد.
- منطق کسب‌وکار، رزرو، check-in، نرخ، اتاق، حسابداری، مجوز و persistence تغییر نکرد.
- اجرای دقیق تست‌ها و CI روی HEAD فعلی و پذیرش واقعی مرورگر/موبایل/صفحه‌کلید/صفحه‌خوان همچنان باز است.
- NEXT: تأیید formatter، frontend contracts/build، SQLite/MySQL، Security و Browser/Axe روی HEAD فعلی؛ سپس ادامه پوشش فرم‌ها و زیرصفحه‌های عملیاتی باقی‌مانده.


## Assistant 2 UX — Permission-aware operational Spotlights — 2026-12-26

- Contextual Spotlight now receives the page-level `canManage` capability instead of resolving route targets without permission context.
- Read-only users no longer get directed to action/create targets on Restaurant Reservations, Hospitality Reservation Wizard, Gaming Reservations and Gaming Waitlist. Each route keeps its overview and useful read-only records/queue targets; Hospitality wizard reduces to its safe overview step.
- Managers retain the existing full target sequences. Missing permission data preserves the existing default behavior rather than assuming read-only.
- Added behavior contracts for all four routes, checking both read-only and manager paths, plus a source contract ensuring the active permission is passed from the page.
- Commit: `99ac0aa665f270adc271438b3f75858f0f6bc82a`.
- Tests/Formatter/Build/Security/MySQL exact-head workflows have just been triggered; no success is claimed yet.
- No role checks, route guards, API authorization, business rules or persistence behavior were changed; this adjusts only the contextual help targets.
- NEXT: inspect exact-head CI and continue remaining UX page/form coverage and accessibility acceptance.


## Assistant 2 UX — Gaming operational guidance and permission-scoped Spotlights — 2026-12-26

- Branch: `development`; current formatted code/test head: `d03d48971919bb9f65cc0a3be83657e3accd1cf4`.
- Read-only Spotlight scoping now avoids directing users without `canManage` to disabled create/action forms on Restaurant Reservations, Hospitality Reservation Wizard, Gaming Reservations, Gaming Waitlist and Gaming Stations. Manager targets remain unchanged; unspecified permission retains the default guide.
- Gaming station status guidance is available in fa/en/zh/fr/ru and linked with `aria-describedby` to station, destination-status and reason controls. Station creation guidance is also localized in all five locales and linked to station name, device type and capacity.
- Hospitality shared-page aliases `check-in`, `rates`, `rooms` and `room-types` resolve to the Hospitality guide and existing live targets.
- Added frontend regression contracts for Hospitality aliases, permission-aware route targets, localized Gaming station creation/status notes and all field associations.
- Implementation commits: `99ac0aa665f270adc271438b3f75858f0f6bc82a`, `35b0e4f3d512471d7a32e8e3e2270dcb3f943b7e`, `eeda7a934af724065aba686e06d2e4aa2ccc0d74`, `93ecc1752be97952bdbaf641bd3bfb6080ee94b8`; Oxfmt output: `d03d48971919bb9f65cc0a3be83657e3accd1cf4`.
- Latest exact-head CI: Oxfmt/Frontend Formatter success; Security Audit success; Tests workflow queued/pending; MySQL 8.4 in progress (initial job steps still running). No full test/build success is claimed yet.
- No backend authorization, gaming state transitions, capacity validation, tariff/session or payment logic changed.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no PR or merge.
- NEXT: finish exact-head SQLite/frontend/build, Browser/Axe (where workflow gate permits), MySQL 8.4 and migration rollback/reapply; fix only evidence-backed failures, then continue remaining UX scopes and owner WAMP/mobile/keyboard/screen-reader acceptance.


## Assistant 2 UX — 44px operational touch-target pass — 2026-12-26

- Standardized 40px controls to 44px in the live Gaming, Restaurant and Hospitality operation pages: 18 Gaming controls, 35 Restaurant controls and 33 Hospitality controls; the Hospitality legacy-form disclosure summary is also now at least 44px.
- The change is limited to sizing classes on existing interactive controls; no form payloads, validation, disabled states, route behavior, pricing, accounting or persistence changed.
- Added a regression contract intended to reject remaining 40px fixed-height controls on those three pages. Review found its tag/whitespace regexes were over-escaped in the authored test source; fix this contract before treating the test as meaningful.
- Implementation/test commit: `99f4655e5435223aa9bf25f8cc02044fd32a7ed0`.
- Formatter run `52033068961` is processing this head; Security Audit succeeded; Tests are pending; MySQL 8.4 is running. Exact-head test/build acceptance is not yet available.
- NEXT: wait for formatter output, correct and execute the contract, then extend the 44px audit to dedicated reservation/waitlist pages and owner-side mobile/browser checks.


## Assistant 2 UX — 44px touch targets across core hospitality, restaurant and gaming workflows — 2026-12-26

- Standardized 40px controls to 44px in seven real operational screens: Gaming live, Restaurant live, Hospitality live, Restaurant Reservations, Gaming Reservations, Gaming Waitlist and Hospitality Reservation Wizard.
- Updated counts in the added slice: 18 Gaming live controls, 35 Restaurant live controls, 33 Hospitality live controls plus the legacy disclosure summary, 14 Restaurant reservation controls, 12 Gaming reservation controls, 8 Gaming waitlist controls and 2 Hospitality wizard controls.
- Corrected the frontend contract's regex escaping and expanded it to inspect all seven pages for remaining `h-10` / `min-h-10` interactive controls and undersized disclosure summaries.
- Implementation commits: `99f4655e5435223aa9bf25f8cc02044fd32a7ed0`; dedicated reservation-page and corrected-contract commit: `4bc331400a1f7675cbdd759faaaca145fdc13929`; Oxfmt commit: `a38d8cdf7a4988b15a67a397c0130f3f10c5b52d`.
- Runtime business logic, validation, disabled states, request payloads, accounting, booking state transitions, permissions and persistence are unchanged.
- Oxfmt completed successfully on `4bc3314` and produced `a38d8cd`. Tests, MySQL 8.4 and Security workflows have started for the formatted head; no exact-head success is claimed until each job completes.
- NEXT: inspect exact-head SQLite/frontend build/MySQL/Security outcomes, fix reproducible failures, then continue the 44px audit on remaining pages and real mobile/keyboard/screen-reader acceptance.


## Assistant 2 UX — Financial workflow touch targets — 2026-12-26

- Standardized 51 undersized interactive controls to a minimum 44px target across five additional financial pages: reports (2), payables (6), receivables (7), cheques (34), and tax invoices (2).
- The pass changes only existing control sizing classes. Payment, cheque, tax submission, accounting, validation, authorization, payload, and persistence behavior are unchanged.
- Expanded the registered 44px source contract to cover these five screens plus the existing operations, reservation, and financial-accounts pages. The contract now recognizes native links and the shared PersianDateInput control as interactive targets.
- Exact-head formatter, frontend contracts, production build, Browser/Axe, MySQL, and Security results must be checked before this slice is accepted. Static source changes are not a test pass.
- NEXT: poll the exact development HEAD CI; continue the remaining route inventory, responsive/keyboard review, and owner-side WAMP/mobile/screen-reader acceptance.


## Assistant 2 UX — Growth administration touch targets — 2026-12-26

- Standardized 32 remaining 40px controls to 44px across six Growth administration routes: dashboard (4), campaigns and spend management (14), content publishing (4), industries (2), experiments (6), and media (2).
- Expanded the shared 44px source contract to cover all six routes. Existing Growth forms, filters and actions retain their current validation, permissions, submission and persistence behavior.
- This is a sizing-only change; campaign budgets, attribution, spend/reversal, content publishing, industry configuration, experiment allocation and media retention rules are unchanged.
- Exact-head formatter, frontend contracts, production build, Browser/Axe, MySQL and Security checks remain required; source inspection alone is not a pass.
- NEXT: continue the page inventory into remaining shared admin/workspace routes and close exact-head validation gaps.


## Assistant 2 UX — Workspace, announcement and privacy touch targets — 2026-12-26

- Raised four existing 40px interactive targets to 44px: workspace member role selector (1), announcement category filter (1), and account-privacy navigation links (2).
- Extended the shared 44px contract to cover the real Workspace Members, Announcement Inbox and Account Privacy pages.
- Only CSS size utilities changed. Member role assignment, announcement category filtering, privacy/security routes, access checks and persistence remain unchanged.
- Exact-head formatting, frontend suite/build, Browser/Axe, MySQL and Security checks are required before acceptance.


## Assistant 2 UX — Manufacturing and project detail touch targets — 2026-12-26

- Standardized six remaining 40px controls to 44px across Manufacturing (3 selectors), Manufacturing Order (1 selector), and Project Details (2 selectors).
- Extended the shared 44px source contract to cover all three existing pages.
- Only control height utilities changed. Work-center selection, BOM/product assignment, project stage assignment, validation, permissions, costing and persistence remain unchanged.
- Exact-head formatting, frontend contracts/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — AI composer touch targets — 2026-12-26

- Raised the AI assistant composer textarea and live-voice action from 40px to the 44px minimum.
- Added the shared AI composer to the existing 44px regression contract.
- The change affects only minimum-height utilities; message submission, draft handling, voice session state, permissions and transport remain unchanged.
- Exact-head formatting, frontend contracts/build, browser/Axe and security validation remain required.


## Assistant 2 UX — Permission-aware Manufacturing order guidance — 2026-12-26

- Manufacturing order Spotlight now hides the schedule-editing target when the page explicitly reports `canManage=false`; read-only staff retain the order overview and production-progress targets.
- Managers and pages with unspecified permission retain the original three-step Spotlight.
- The change uses the existing page capability and live DOM targets. No Manufacturing authorization, scheduling, production, materials, cost or persistence behavior changed.
- Added a route/role regression contract to the shared contextual-help frontend test.
- Exact-head formatter, frontend tests/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Permission-aware Project detail guidance — 2026-12-26

- Project detail Spotlight now hides the WBS-editing target when the page explicitly reports `canManage=false`; read-only staff retain the project overview and progress information.
- Managers and pages with unspecified permission retain the original three-step Spotlight.
- The resolver uses the existing page capability and existing DOM target IDs. No project authorization, stage, WBS, progress approval or persistence behavior changed.
- Added a route/role regression contract to the shared contextual-help frontend test.
- Exact-head formatting, frontend tests/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Permission-aware Branch Members guidance — 2026-12-26

- Branch Members Spotlight now suppresses the add-member action target when the page explicitly reports `canManage=false`; the member list remains the read-only destination.
- Managers and pages with unspecified permission retain the original route target set.
- Added a route/role regression contract against the real `/branches/{branch}/members` route and verifies the manager-only form and read-only list target IDs exist.
- This changes only contextual navigation. Branch membership authorization, role assignment, elevated-role restrictions and persistence remain unchanged.
- Exact-head formatting, frontend tests/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Store payment and Payroll report touch targets — 2026-12-26

- Standardized ten remaining 40px controls to 44px: three payment-entry controls on Store purchase payments (financial account, category, note) and seven filters/actions on Payroll Reports (date range, grouping, branch, cost center, apply, export).
- Added both live routes to the shared 44px source contract.
- Only existing control sizing utilities changed. Payment processing, payroll calculations, filters, permissions, report data and persistence are unchanged.
- Exact-head formatting, frontend suite/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Branch operation permission-aware guidance — 2026-12-26

- Branch Members read-only Spotlight now retains both the branch overview and the member list while suppressing the add-member form.
- Branch Transfers Spotlight now uses the page's explicit `canCreate` capability; users without create permission see overview and transfer history, not the creation form. Managers/eligible creators and unspecified capability retain existing behavior.
- Passed `canCreate` from Inertia page props into the shared contextual resolver and added default/allowed/denied regression contracts against real DOM targets.
- No server authorization, branch membership, transfer state machine, inventory, approval or persistence behavior changed.
- Exact-head formatting, frontend contracts/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Workspace configuration touch targets — 2026-12-26

- Raised two remaining 40px selectors to 44px: workspace branding logo variant and industry-pack settings fields.
- Added both real pages to the shared 44px source contract.
- Only existing sizing utilities changed. Branding upload/activation, industry-pack configuration, permissions, validation and persistence behavior remain unchanged.
- Exact-head formatting, frontend contracts/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Workspace branding and industry-pack Spotlights — 2026-12-26

- Added an optional `tourTarget` prop to the shared collapsible `OrganizationSection` card and surfaced it as a stable `data-lenya-tour-target` anchor; existing consumers remain unchanged when the prop is omitted.
- Workspace Branding now has page overview, brand profile and logo/assets targets. Read-only users receive overview and assets only; the profile form target is reserved for managers.
- Workspace Industry Pack now has stable targets for overview, status, required modules, capabilities, connected integrations, role permissions and history. Manager Spotlight uses only always-rendered overview/status/integrations/role-matrix/history sections; the read-only Spotlight additionally directs users to required modules and capabilities. Conditional settings and optional-module panels are intentionally not used as required targets.
- Added exact route/article/guide and manager/read-only target regression coverage, including assertions that each target is attached to a real page element and the shared card root.
- No server authorization, workspace branding, logo upload, industry-pack configuration, subscription, role, or persistence behavior changed.
- Exact-head formatting, frontend contracts/build, Browser/Axe, MySQL and Security checks remain required before this UX slice is accepted.


## Assistant 2 UX — Shared menu and toggle touch targets — 2026-12-26

- Extended the shared 44px baseline beyond buttons, inputs and select triggers to Dropdown Menu actions, checkbox/radio choices and submenu triggers; Select options and overflow controls; Navigation Menu triggers/links; and Toggle/ToggleGroup items.
- Added a shared design-system regression test that locks each primitive family to the 44px minimum.
- Changes are sizing-only. Menu selection, keyboard navigation, item semantics, toggle state and application behavior are unchanged.
- Exact-head formatting, frontend contracts/build, Browser/Axe, MySQL and Security validation remain required.


## Assistant 2 UX — Locale-aware Feature Discovery search — 2026-12-26

- Extracted Feature Discovery search normalization into a focused reusable utility.
- Search now normalizes Unicode compatibility forms, Arabic/Persian Yeh and Kaf variants, Arabic tatweel/diacritics, zero-width and bidi formatting characters, and Latin combining accents while preserving ordinary word boundaries.
- Added behavioral regression coverage for Persian keyboard variants, hidden formatting characters, Arabic vowel marks and accented Latin terms.
- Corrected the Feature Discovery test module's missing strict-assert import so its assertions execute rather than failing with an undefined identifier.
- Search ranking, route catalogue, permissions, shortcuts, pin/recent preferences and telemetry behavior remain unchanged.
- Exact-head formatting, frontend contracts/build, Browser/Axe, MySQL and Security checks remain required.


## Assistant 2 UX — Branch reporting contextual Spotlights — 2026-12-26

- Replaced generic workspace navigation labels on the branch reports page with report-specific overview, filters and results targets.
- Matched the exact workspace branch-report route to those three existing live elements; the route continues to resolve to the published financial reports article.
- Added a regression contract for route resolution, article selection, real Laravel GET route registration and all three rendered target IDs.
- The change is limited to contextual guidance anchors. Report query, filtering, aggregation, branch isolation, financial visibility, export and pagination remain unchanged.
- Exact-head formatter, frontend contracts/build, Browser/Axe and Security validation remain required.


## Assistant 2 UX — Workspace Organization configuration Spotlights — 2026-12-26

- Added a route-specific Workspace Organization Spotlight for overview, identity/legal details, contact, address, local/currency policy, status, review summary and final save.
- Attached the overview to the real page header, six section IDs to the shared collapsible OrganizationSection cards, and the final target to the existing submit button.
- Kept the guide scoped to the real `/workspaces/{workspace}/organization` GET route and the published workspace/branch article.
- Added regression coverage for guide/article resolution, exact route registration, every rendered target and the controller's existing `assertCanManage` guard.
- No server authorization, organization fields, validation, currency policy, rounding, status, update payload or persistence behavior changed.
- Exact-head formatting, frontend contracts/build, Browser/Axe and Security validation remain required.


## Assistant 2 UX — Workspace Settings contextual Spotlights — 2026-12-26

- Added safe route-specific guidance for the workspace overview, copy-link action, rename form and save action.
- Excluded workspace archiving from the Spotlight because it is a destructive owner-only action; its existing confirmation and server capability gate remain unchanged.
- Added regression coverage for guide/article resolution, exact GET route, existing management authorization, owner-only archive rendering and all four real DOM targets.
- No archive, rename, URL generation, validation, permission or persistence behavior changed.
- Exact-head formatting, frontend contracts/build, Browser/Axe and Security validation remain required.


## Assistant 2 UX — Workspace Members RBAC Spotlight and selector sizing — 2026-12-27

- Added a dedicated, role-gated fourth contextual-help step for the Workspace Members RBAC panel. The target is emitted only when the server-provided `canManageRoles === true`; absent/false capability keeps the read-only three-step route.
- The RBAC section is a real `data-lenya-tour-target` anchor. Existing invitation/member targets remain unchanged; no role or permission server policy is altered.
- Added localized step copy in fa/en/zh/fr/ru and an executable resolver regression for default, denied and allowed capability states.
- Raised the two native member role/status selectors from 36px to 44px and locked their sizing with a shared Design System contract.
- Exact-head formatting, frontend contracts/build, browser/Axe and MySQL/security validation remain pending. No PR or merge; protected `main` unchanged.


## Assistant 2 UX — Frontend contract and destructive feedback accessibility follow-up — 2026-12-27

- The workspace Spotlight permission assertion now accepts the trailing comma in the real multiline resolver call; it still checks the active management capability mapping and role-specific capability.
- Fixed a low-contrast destructive AlertDescription by removing the `/80` opacity utility. Added a contrast regression using the actual Light/Dark semantic surface tokens and retained the white-on-destructive Button variant.
- The targeted calculation confirms all checked AlertDescription combinations at or above 4.56:1 and destructive Button label combinations at or above 4.76:1.
- The 4 frontend failures in the earlier run are now individually addressed (three stale source contracts, one test regex issue caused by trailing commas). Exact-head test/build/browser/axe/MySQL validation is pending on the updated source.
- No backend authorization, financial calculations, or persisted application data changed. No PR merge; `main` remains untouched.
