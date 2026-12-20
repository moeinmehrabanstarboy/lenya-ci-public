# Checkpoint توسعه Lenya — Apple HIG Redesign

**به‌روزرسانی:** 2026-12-14  
**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مجاز این مأموریت:** `development`  
**HEAD قبل از برش اصلاحی:** `a43ea791f923cad4b279a3b8bc074ce7a3bcf9a0`  
**HEAD اولیه مأموریت:** `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`  
**SHA شاخه main در آخرین بررسی:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

## وضعیت Git و حاکمیت
- همه Commitهای مأموریت فقط روی `development` ثبت شده‌اند.
- Commitهای توسعه: `c8ff2c011d27f29ffab6a8b9bc4d11413d8d8275` (پایه Design System/Inventory)، `b3b0362812775b17fdfe58d2b5afc8e140e96794` (Auth/Settings)، `a43ea791f923cad4b279a3b8bc074ce7a3bcf9a0` (پروب تشخیصی Oxfmt).
- Commit `a43ea79` به‌صورت موقت یک گام تشخیصی در `.github/workflows/tests.yml` داشت تا خروجی canonical Oxfmt از CI دریافت شود. در برش اصلاحی، workflow به نسخه قبل از پروب بازگردانده می‌شود؛ نباید تغییری دائمی در CI باقی بماند.
- شاخه منبع `feature/lenya-apple-hig-design-system-2026-12-13` با HEAD `ec0ab875e4715debe273510175b2ede66912d49f` برای ممیزی/بازیابی حفظ شده و Merge یا بازنویسی نشده است.
- هیچ Merge یا Pull Requestی انجام نشده است. هیچ Force Push/Reset مخرب انجام نشده است.
- دستور حاکمیتی موجود در `AGENTS.md` و `docs/coordination/branch-governance.md` برای همین مأموریت، ادامه مستقیم روی `development` را به‌عنوان دستور خاص مالک ثبت می‌کند. این استثنا مربوط به Apple HIG redesign است و دامنه شاخه‌های سایر دستیاران را تغییر نمی‌دهد.

## موجودی تأییدشده
- درخت Git هنگام ممیزی اولیه: 1,960 ورودی.
- صفحات React/TypeScript: 131.
- فایل‌های کامپوننت: 86.
- فایل‌های Route: 29.
- اعلان‌های مستقیم `Route::...` در اسکن static: 545.
- 545 تعداد اعلان‌های static است، نه تعداد Routeهای نهایی Laravel؛ اجرای runtime `php artisan route:list` هنوز باید در CI/محیط Laravel استخراج و با Inventory تطبیق داده شود.
- پشته حفظ‌شده: Laravel 13، Inertia 3، React 19، TypeScript، Tailwind CSS 4، Radix UI/shadcn، Lucide و Vite Plus. فونت فارسی Yekan حفظ می‌شود.

## پیاده‌سازی انجام‌شده
- توکن‌های semantic افزایشی برای Light/Dark، رنگ، typography، spacing، radius، elevation، blur، icon size، breakpoint و motion.
- CSS پایه مشترک برای سطح‌ها، کنترل‌ها، focus، disabled، reduced motion و Skeleton.
- Navigation مشترک با active state، surface و transitionهای سبک‌تر.
- Breadcrumb RTL، جهت separator و aria-current page.
- Skeletonهای شکل‌محور text/avatar/card/row.
- برش اولیه Dashboard؛ نوار حساب به سازوکار reveal بازگردانده می‌شود تا Regression مرورگر رفع شود.
- پوسته Auth مشترک با عنوان صفحه labelشده و ظاهر هماهنگ؛ فرم‌ها و منطق ورود/ثبت‌نام تغییر داده نشده‌اند.
- Layout تنظیمات حساب با navigation فارسی و `aria-current`؛ Routeها و فرم‌های profile/security/appearance حفظ شده‌اند.
- متن kicker در صفحه مدیریت پلن‌های Growth به توکن semantic success تغییر کرده تا کنتراست WCAG بهبود یابد؛ منطق Growth تغییر نکرده است.
- تست‌های قرارداد Design System، Core Workspace و Auth/Settings.

## وضعیت پذیرش صفحات و کامپوننت‌ها
- صفحات کامل و پذیرش‌شده: **0 از 131**.
- Dashboard: برش بصری اولیه و اصلاح reveal؛ پذیرش responsive/RTL/Light-Dark/keyboard/visual regression هنوز باز است.
- Auth: فقط پوسته مشترک؛ هر صفحه و فرم به‌صورت مستقل باید بررسی و آزمون شود.
- Settings: فقط Layout و navigation مشترک؛ فرم‌های پروفایل، امنیت، passkey، 2FA و ظاهر هنوز نیازمند مهاجرت/آزمون هستند.
- Growth plans: فقط اصلاح کنتراست یک متن؛ صفحه تکمیل‌شده محسوب نمی‌شود.
- Breadcrumb/Skeleton: foundation partial؛ هیچ‌کدام پذیرش کامل component-level نگرفته‌اند.
- کامپوننت‌های کاملاً مهاجرت‌یافته و پذیرفته‌شده: 0 از 86.

## نتایج CI واقعی

### Commit `c8ff2c0`
- Quality run `49379045688`: شکست فقط در format check؛ چهار فایل نیازمند Oxfmt بودند.
- Dependency audit run `49379045552`: success.
- این run را green حساب نکن.

### Commit `b3b0362`
- Quality run `49379500333`: شکست در format check سه فایل تازه Auth/Settings و Design System.
- MySQL/Growth run `49379500350`: backend tests، frontend build/types و dependency audit موفق.
- MySQL workflow run `49379500605`: success.
- PowerShell/frontend contract run `49379500427`: success.
- Assistant4 browser، Live Qwen و Live Piper در همان اجرای بررسی‌شده success.
- Workspace dashboard/pricing Playwright run `49379500431`: شکست در دو مورد؛ timeout به‌علت حذف شدن `data-dashboard-reveal` از نوار حساب (Regression این مأموریت) و کنتراست ناکافی `#009966` در kicker صفحه Growth plans. هر دو در برش اصلاحی اصلاح شده‌اند؛ نتیجه بازآزمایی هنوز وجود ندارد.
- برخی jobهای جداگانه AI staging و format در آن run skipped بودند؛ موفق محسوب نمی‌شوند.

### Commit تشخیصی `a43ea79`
- PHPUnit کامل، purchase receipt integrity، workflow regression و rollback/reapply migrations موفق.
- Wayfinder generation، lint/static quality و OpenAPI contract lint موفق؛ پروب Oxfmt نسخه canonical سه فایل CSS/TSX را تولید کرد.
- Frontend contract tests: 322 passed / 1 failed. شکست فقط assertion تست Auth/Settings بود که JSX را به‌صورت تک‌خطی فرض کرده بود؛ assertion اصلاح شده است.
- Build پس از failure تست Frontend skipped شد؛ success محسوب نمی‌شود.
- Assistant4 browser، Live Qwen و Live Piper موفق؛ format/format-commit و AI staging load در این run skipped.
- این run به‌علت workflow probe و تست شکست‌خورده، پذیرش نهایی نیست.

## فایل‌های اصلی این برش
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/UI_PAGE_INVENTORY.md`
- `docs/HIG-APPLICATION-MATRIX.md`
- `docs/design-system/apple-hig/*`
- `resources/css/lenya-design-system.css`
- `resources/css/app-ui-system.css`
- `resources/css/app-navigation.css`
- `resources/css/dashboard-experience.css`
- `resources/js/layouts/auth/auth-simple-layout.tsx`
- `resources/js/layouts/settings/layout.tsx`
- `resources/js/pages/dashboard.tsx`
- `resources/js/pages/admin/growth/plans/index.tsx`
- `resources/js/components/breadcrumbs.tsx`
- `resources/js/components/ui/breadcrumb.tsx`
- `resources/js/components/ui/skeleton.tsx`
- `tests/Frontend/DesignSystem/*`
- `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`

## موانع و موارد باز
- Route runtime export با `php artisan route:list` هنوز ایجاد/مقایسه نشده است.
- مرورگر واقعی و screenshot regression برای همه 131 صفحه انجام نشده است.
- Responsive/RTL و Light/Dark بصری، contrast audit سراسری، screen reader، keyboard traversal و test cross-tenant/workspace/branch کامل نشده‌اند.
- TypeScript/build روی Commit نهایی برش اصلاحی باید دوباره سبز شود.
- هیچ صفحه‌ای پیش از شواهد تست و بازبینی واقعی Completed اعلام نشود.

## اقدام دقیق بعدی
1. ref جاری development و main را دوباره بخوان.
2. CI را روی Commit اصلاحی exact-head بررسی کن؛ به‌خصوص quality/frontend contracts/build و Fakap dashboard Playwright.
3. اگر تستی شکست خورد، log دقیق را بررسی و فقط علت واقعی را اصلاح کن.
4. Route runtime list را در CI/محیطی با Composer dependencies استخراج و به `docs/design-system/apple-hig/ROUTE-INVENTORY.md` اضافه کن.
5. مرورگر RTL/Responsive/Light-Dark Dashboard و Auth/Settings را اجرا کن.
6. سپس صفحه‌ها را با اولویت Auth/Settings، Workspace/Home و صفحات مالی، عمودی و اداری مرحله‌ای مهاجرت بده.
7. این Checkpoint، STATUS، TASKS، TEST-REPORT و CHANGELOG پس از هر برش به‌روز شوند.

**قواعد:** فقط `development`؛ `main` کاملاً دست‌نخورده؛ هیچ Merge یا PR بدون اجازه مالک؛ حفظ تمام شاخه‌های تاریخی؛ عدم force push، reset مخرب و حذف تغییرات ناشناخته.


## ادامه مأموریت — برش فارسی‌سازی Auth (2026-12-14)

**HEAD پیش از اصلاح Auth و بازیابی قالب:** `2a10b6bb24bf7dab6dab0fdf67fa28c0160d0513`.  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ بدون تغییر.

### تغییرات اجرایی این برش
- Auth shell اکنون `lang="fa"` و `dir="rtl"` دارد.
- Login، ثبت‌نام، فراموشی رمز، Reset، Confirm، 2FA و Verify Email فارسی‌سازی شدند؛ ایمیل و رمز در جهت LTR باقی می‌مانند.
- برچسب‌های Passkey، وضعیت بارگذاری، OTP و Recovery Code فارسی شدند.
- پیام وضعیت به‌صورت status announcement و رنگ semantic success نمایش داده می‌شود.
- Verify Email دیگر main تودرتو در Auth shell ندارد و صفحه عنوان/توضیح مستقل دارد.
- دسترس‌پذیری دکمه نمایش/پنهان‌سازی رمز عبور فارسی شده است.
- Route helpers، form payloads، validation errors، reset behavior، tab order، Passkey options، 2FA state و resend/logout actions حفظ شده‌اند.
- تست قراردادی جدید `tests/Frontend/Auth/auth-localization.test.mjs` به frontend contract script اضافه شده است.

### کیفیت و شواهد آخرین Commit تأییدشده
Commit `37a0a786299274c42c6f0ba8037198296bd1f620`:
- Full SQLite PHPUnit، purchase integrity، workflow regression و migration rollback/reapply: success.
- MySQL run `49381787165`: success.
- Growth backend + frontend build/types + MySQL migrations: success.
- Dependency vulnerability audit: success.
- Workspace dashboard/pricing Playwright `49381786978`: success؛ Regression reveal و کنتراست برطرف شد.
- Assistant4 browser و Live Qwen: success؛ Live Piper در آخرین بررسی هنوز in progress بود.
- Quality: failed فقط روی قالب‌بندی `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`؛ static lint، PHP suite و Wayfinder قبلاً از مراحل خود عبور کردند. پس از شکست format، OpenAPI/Frontend contract/Build skipped شدند؛ نباید سبز گزارش شوند.

### کار جاری و اقدام بعدی
1. اجرای Oxfmt canonical روی فایل‌های Auth، CSS و تست‌های جدید از طریق اجرای تشخیصی محدود CI؛ خروجی دقیق فایل‌ها از لاگ استخراج شود.
2. workflow موقت تشخیصی بلافاصله در Commit بعدی به نسخه پایه بازگردد؛ probe دائمی نماند.
3. تست Auth localization، تست Design System، Frontend contracts، TypeScript و Build روی exact final development SHA سبز شوند.
4. نتیجه browser برای Auth و screenshot responsive/RTL/Light-Dark هنوز open است.
5. این صفحات حتی پس از عبور تست قراردادی نیز Completed اعلام نشوند تا مرورگر و accessibility audit انجام شود.

قواعد ثابت: فقط development، main دست‌نخورده، بدون Merge/PR، حفظ همه شاخه‌های تاریخی.


## نتیجه اجرای تشخیصی Auth — 2026-12-14

- Commit اجرا: `2a10b6bb24bf7dab6dab0fdf67fa28c0160d0513`.
- HEAD توسعه پیش از اصلاح نهایی Auth؛ این Commit شامل یک probe موقت Oxfmt در workflow است. در Commit بعدی باید workflow دقیقاً به نسخه پایه `0b943a07c8041c9459d4b635e399c07bc3244e53` بازگردد.
- PHPUnit کامل، purchase integrity، workflow regression، rollback/reapply migrations، Wayfinder، Oxfmt/static quality و OpenAPI contract lint: success.
- frontend contract tests: 330 passed / 1 failed. شکست فقط assertion تست Shell بود که `lang="fa"` و `dir="rtl"` را در یک خط فرض می‌کرد؛ تست به بررسی مستقل دو ویژگی تغییر کرده است.
- Build پس از failure تست Frontend skipped شد؛ success محسوب نمی‌شود.
- PowerShell/frontend contract run `49383022858`: success.
- Fakap Workspace Dashboard Playwright run `49383022824`: success.
- Growth frontend build/types، backend tests، MySQL migrations و dependency audit: success.
- Security audit run `49383022942`: success.
- MySQL run `49383023044` و Live Qwen/Assistant4 browser در آخرین poll هنوز در جریان بودند؛ وضعیت نهایی باید جداگانه بررسی شود.
- Formatter خروجی canonical 12 فایل را تولید کرده است. فایل‌ها از لاگ Action استخراج شده‌اند؛ در Commit اصلاحی workflow به baseline بازگردانده می‌شود.

### اصلاحات Auth پس از اجرای تشخیصی
- Assertion Shell جداگانه `lang="fa"` و `dir="rtl"` را بررسی می‌کند تا به line wrapping وابسته نباشد.
- Register از فراخوانی داخلی AuthLayout خارج شده و از AuthLayout پیش‌فرض `app.tsx` به‌همراه `Register.layout` استفاده می‌کند؛ Form، route و payload دست‌نخورده هستند.
- تست قرارداد اکنون عدم تودرتویی AuthLayout و حفظ `store.form()` را بررسی می‌کند.

## نقطه ادامه
1. نسخه canonical فایل‌های Oxfmt را در درخت Git بنشان و workflow probe را حذف کن.
2. exact-head CI را روی Commit بدون probe اجرا کن؛ باید Frontend contract tests و Build نیز success شوند.
3. اگر تست شکست خورد، بر اساس log همان SHA اصلاح کن.
4. سپس QA واقعی Auth در مرورگر، موبایل، RTL/LTR، Light/Dark، focus و screen reader انجام شود.


## Settings — برش پروفایل و ظاهر (2026-12-14)

**مبنای این برش:** `f8a71894493f6f7b1701fe445b23098105546a9d` روی `development`.

### تغییرات
- صفحه Profile فارسی و RTL شد؛ نام فارسی/RTL و ایمیل/رمز عبور LTR باقی می‌مانند.
- برچسب‌های Name/Email/Current password/Save به فارسی تبدیل شدند؛ پیام تأیید ایمیل با `role=status` و `aria-live=polite` اعلام می‌شود.
- مسیر `ProfileController.update.form()`، مقادیر `auth.user`، validation errors، ارسال مجدد verification و شرط `canDeleteAccount` حفظ شدند.
- صفحه Appearance و مسیر breadcrumb فارسی شدند.
- کلیدهای Light/Dark/System به «روشن/تاریک/پیروی از سیستم» تبدیل شدند؛ هر گزینه `aria-pressed`، `type=button` و آیکون تزئینی `aria-hidden` دارد.
- منطق `useAppearance()` و `updateAppearance(value)` تغییری نکرده است.
- DeleteUser، Security page، Passkeys و Two-Factor management هنوز در انتظار مهاجرت اختصاصی‌اند؛ صفحه Profile هنوز Completed نیست.

### CI قبلی روی Commit `f8a7189`
- Quality: success.
- SQLite PHPUnit: 1,217 tests / 10,170 assertions / 13 skipped؛ job success.
- Frontend contract tests: 332 passed / 0 failed.
- Wayfinder, static quality/Oxfmt, OpenAPI lint, frontend build: success.
- Fakap dashboard/pricing Playwright: success.
- Dependency audit: success.
- Assistant4 browser, Live Qwen and Live Piper: success.
- MySQL run `49384283793`: MySQL 8.4 migrations success؛ complete Laravel suite در آخرین poll هنوز in progress بود و باید دوباره بررسی شود.
- AI staging-load و generic format jobs در workflow skipped بودند؛ نباید به‌عنوان success ثبت شوند.

### کارهای باز
- تست دقیق profile/appearance localization contracts پس از Commit این slice.
- Build/TypeScript/Lint و browser QA روی exact Settings SHA.
- Light/Dark screenshots، keyboard/focus، screen reader، responsive/RTL.
- Delete account confirmation UI، Passkeys، Two-Factor setup/recovery و Active sessions در مرحله Security باقی می‌مانند.

## Settings — گزارش نهایی این برش (2026-12-14)

**آخرین Commit بررسی‌شده:** `a831399e3e1a68518e00a5b2a11c1969169350c6`

### تغییرات
- Profile: کپی فارسی/RTL، جهت LTR ایمیل و رمز، وضعیت تأیید ایمیل و labelها؛ Form و route اصلی حفظ شد.
- Appearance: صفحه فارسی و RTL؛ انتخاب روشن/تاریک/سیستم فارسی؛ aria-pressed، type=button و آیکون تزئینی مخفی از screen reader.
- فرم Profile همچنان ProfileController.update.form()، default values، validation errors، resend verification و شرط canDeleteAccount را مصرف می‌کند.
- منطق theme همان useAppearance() و updateAppearance(value) است.
- صفحه‌های Profile و Appearance partial هستند، نه Completed؛ DeleteUser هنوز در انتظار ترجمه/QA است.

### CI واقعی روی Commit a831399
- Quality job: success.
- PHPUnit SQLite: 1,217 tests، 10,170 assertions، 13 skipped؛ job success.
- Purchase receipt integrity، workflow regression، migration rollback/reapply: success.
- Frontend contract tests: 334 passed، 0 failed.
- Oxfmt/static quality، Wayfinder، OpenAPI lint، Frontend Build: success.
- PowerShell/frontend contract job: success.
- MySQL 8.4 کامل: migration و complete Laravel test suite و rollback/reapply: success.
- Growth backend، Growth frontend build/types، Growth MySQL migrations، Growth dependency audit: success.
- Dependency vulnerability audit: success.
- Assistant4 browser، Live Qwen و Live Piper/Faster-Whisper: success.
- Gated AI staging-load و generic format/format-commit jobs: skipped؛ success حساب نشده‌اند.
- این CI اجرای مرورگر برای Settings profile/appearance نیست؛ Responsive/RTL/Light-Dark و keyboard/screen-reader acceptance این دو صفحه همچنان باز است.

### گام بعدی
1. Oxfmt canonical را اعمال و tests workflow را از probe موقت به blob اصلی 0b943a07c8041c9459d4b635e399c07bc3244e53 بازگردان.
2. exact-head CI را روی Commit بدون probe اجرا کن.
3. Settings security را با حفظ route/props/chisel markers، session revocation، Passkeys و 2FA ترجمه کن.
4. مرورگر واقعی Settings را در RTL/LTR، موبایل/دسکتاپ، Light/Dark و keyboard بررسی کن.

## Checkpoint تثبیت پس از Settings — 2026-12-14

- آخرین Commit توسعه: `0cf5d290bf6b243a1729ef84392d01154a9b46aa`.
- Commit قبلی Settings و تست‌ها: `a831399e3e1a68518e00a5b2a11c1969169350c6`.
- Workflow استاندارد به blob اصلی `0b943a07c8041c9459d4b635e399c07bc3244e53` بازگشت؛ هیچ probe موقتی باقی نمانده است.
- Oxfmt canonical روی فایل Settings contract test اعمال شد؛ سایر فایل‌های Settings با Oxfmt برابر بودند.
- تست‌های منبع Settings روی a831399: 334 passed / 0 failed، Build success، PHPUnit SQLite success، MySQL 8.4 success، Growth/PowerShell/Security/AI checks success.
- تست دقیق HEAD 0cf5 پس از بازگرداندن workflow در حال اجراست؛ وضعیت نتیجه باید از check-runs این SHA خوانده شود.
- main: `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ بدون تغییر.

### ادامه بعدی
1. CI دقیق 0cf5 را تا پایان بررسی کن و failureهای احتمالی را از log همان SHA جداگانه رفع کن.
2. امنیت Settings: صفحه Security، Passkeys، Two-Factor، Recovery Codes، مدیریت نشست‌ها و حذف حساب را فارسی و RTL کن؛ تمام route/form/chisel contracts را حفظ کن.
3. Browser QA برای Profile/Appearance و سپس Security را اجرا کن.
4. route:list runtime و مهاجرت صفحه‌به‌صفحه ادامه پیدا کند؛ هیچ صفحه/کامپوننت بدون شواهد کامل پذیرفته نشود.


## Settings Security — برش فارسی‌سازی و حفاظت از جریان‌های حساس (2026-12-14)

**HEAD مبنا:** `76039a888e10e4fb2449d336965a76408c74572a`.  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ بدون تغییر.

### تغییرات این برش
- Security page: عنوان‌ها، رمز عبور، نشست‌های فعال، دستگاه‌ها، خاتمه نشست و خروج از همه دستگاه‌ها فارسی و RTL شدند؛ فیلدهای رمز LTR هستند.
- Delete account: هشدار برگشت‌ناپذیری، Dialog تأیید، وضعیت عدم مجوز در Workspace و ورودی رمز فارسی شدند؛ `canDeleteAccount` و `ProfileController.destroy.form()` حفظ شدند.
- Two-factor: عنوان‌ها، توضیحات، enable/disable، QR، کلید دستی، OTP، کدهای بازیابی، regenerate و وضعیت‌ها فارسی شدند.
- Passkeys: Empty state، ثبت کلید، نام‌گذاری، حذف و پیام‌های پشتیبانی مرورگر فارسی شدند؛ APIهای ثبت و حذف حفظ شدند.
- Session revoke/global sign-out همچنان DELETE routeهای قبلی و تأیید رمز عبور را مصرف می‌کنند.
- Markerهای `@chisel-passkeys` و `@chisel-2fa` و شکل Props دست‌نخورده هستند.
- تست قراردادی جدید `tests/Frontend/Settings/security-localization.test.mjs` رفتار server-side را قفل می‌کند و به frontend contracts اضافه شده است.

### اعتبارسنجی پیش از Commit این برش
- Commit پایدار والد: `0cf5d290bf6b243a1729ef84392d01154a9b46aa`.
- Quality، Oxfmt/static quality، OpenAPI، Frontend contracts و Build در run `49387023572`: success.
- MySQL run `49387023495`: success.
- Dependency audit run `49387023438`: success.
- Assistant4 browser در آخرین poll هنوز in progress؛ Qwen/Piper success.
- این شواهد متعلق به والد است؛ Commit امنیت باید exact-head دوباره بررسی شود.

### نقطه ادامه
1. Oxfmt canonical این فایل‌ها از probe موقت CI استخراج شود.
2. workflow به blob استاندارد `0b943a07c8041c9459d4b635e399c07bc3244e53` بازگردد؛ probe نباید باقی بماند.
3. Frontend contracts، TypeScript، Build، PHPUnit، MySQL و Security audit روی exact final development SHA سبز شوند.
4. مرورگر Security در موبایل/تبلت/دسکتاپ، RTL، Light/Dark، keyboard، focus و screen reader بررسی شود.
5. این صفحه‌ها تا انجام Browser/Accessibility acceptance کامل اعلام نشوند.

قواعد ثابت: فقط `development`؛ `main` دست‌نخورده؛ هیچ Merge/PR؛ حفظ شاخه‌های تاریخی؛ عدم force push/reset مخرب.


## Settings Security — نتیجه CI و تثبیت workflow (2026-12-14)

**Commit بررسی‌شده:** `f1bb027838a92636317bdb9975cc718ed964ce1d`  
**برچسب وضعیت:** تست‌های کد موفق؛ browser QA اختصاصی Security هنوز باز.

### نتایج واقعی اجرای Quality روی f1bb027
- Full SQLite PHPUnit: 1,217 tests، 10,170 assertions، 13 skipped؛ job success.
- Purchase receipt integrity: success.
- SQLite workflow regression: success.
- SQLite migration rollback/reapply: success.
- Wayfinder generation: success.
- Canonical Oxfmt extraction برای 10 فایل: success.
- Static quality و lint: success، 267 فایل بدون lint warning/error.
- Public OpenAPI lint: success.
- Frontend contract tests: 339 passed، 0 failed، 0 skipped.
- Security-specific frontend contract tests: 11 passed، 0 failed، 0 skipped.
- Frontend build: success.
- SQLite loyalty regression: success.
- Assistant4 browser، Live Qwen و Live Piper/Faster-Whisper: success.
- PowerShell/frontend contract: success.
- Growth backend، Growth frontend build/types، Growth MySQL migrations و Growth dependency audit: success.
- Dependency vulnerability audit: success.
- Generic format/format-commit و gated authenticated AI staging load: skipped، success حساب نشده‌اند.
- MySQL مستقل run `49388366752` در آخرین poll هنوز in progress بود؛ نتیجه نهایی باید جداگانه بررسی شود.

### تثبیت فایل‌های قالب و CI
- Oxfmt canonical برای package.json، Security page، DeleteUser، Two-Factor، Passkeys، recovery/setup و test جدید از لاگ Action استخراج شده است.
- در Commit تثبیت، `.github/workflows/tests.yml` به blob اصلی `0b943a07c8041c9459d4b635e399c07bc3244e53` بازمی‌گردد؛ probe تشخیصی باقی نمی‌ماند.
- پس از Commit تثبیت، exact-head CI با workflow استاندارد باید دوباره اجرا شود؛ نتایج f1bb شواهد والد هستند و جایگزین exact-head نخواهند بود.

### باقی‌مانده‌های مأموریت
- Security، Passkeys، 2FA و Delete Account هنوز Browser/visual acceptance ندارند.
- Responsive/RTL و Light/Dark screenshot، keyboard/focus، screen-reader و contrast review اختصاصی Settings باز هستند.
- فهرست runtime `php artisan route:list` هنوز باید در محیط Laravel استخراج و با Route Inventory تطبیق شود.
- هیچ‌یک از 131 صفحه به‌عنوان Completed پذیرفته نشده است.

قواعد حاکمیتی: فقط `development`؛ `main` دست‌نخورده؛ Merge/PR فقط با اجازه صریح؛ شاخه‌های تاریخی حفظ شوند.


## Checkpoint تثبیت Security — exact-head تأییدشده (2026-12-14)

**آخرین Commit توسعه:** `bb2574316695f44e21338ec5c9c41075a0d1f366`  
**والد:** `f1bb027838a92636317bdb9975cc718ed964ce1d`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Workflow:** `.github/workflows/tests.yml` به blob استاندارد `0b943a07c8041c9459d4b635e399c07bc3244e53` بازگشته است؛ probe موقت باقی نمانده.

### تست‌های exact-head روی bb25743

Tests workflow run `49389630443`:
- Full SQLite PHPUnit: 1,217 tests، 10,170 assertions، 13 skipped؛ job success.
- Purchase receipt integrity: success.
- SQLite workflow regression: success.
- SQLite migration rollback/reapply: success.
- Wayfinder generation: success.
- Oxfmt/static quality: success.
- Public OpenAPI contract lint: success.
- Frontend contract tests: 339 passed، 0 failed، 0 skipped.
- Settings Security localization tests: 11 passed، 0 failed، 0 skipped.
- Frontend build: success.
- SQLite loyalty regression: success.
- Assistant4 browser: success.
- Live Qwen3.5 Persian inference/tool calls: success.
- Live Piper/Faster-Whisper round trip: success.
- Gated authenticated AI staging load، generic `format` و `format-commit`: skipped؛ پاس محسوب نشده‌اند.

Independent MySQL run `49389630410`:
- MySQL 8.4 migrations: success.
- Complete Laravel suite against MySQL 8.4: success.
- Latest MySQL migration rollback/reapply: success.

Dependency security audit run `49389630495`: success.

### ارزیابی پذیرش UI
- رفتارهای حساس Security/Privacy با contract tests پوشش داده شده‌اند؛ هیچ backend route، permission gate، payload یا chisel marker تغییر نکرده است.
- Browser QA اختصاصی Settings/Security هنوز اجرا نشده است؛ Playwright مرورگر داشبورد روی این Commit trigger نشده، چون مسیرهای تغییرکرده خارج از triggerهای workflow داشبورد هستند.
- Responsive/RTL و Light/Dark، keyboard/focus، screen reader، contrast و snapshot مرورگر برای Settings هنوز pending است.
- صفحات پذیرفته‌شده کامل: **0 از 131**؛ تست‌های قراردادی به‌تنهایی پذیرش بصری یک صفحه محسوب نمی‌شوند.

### اقدام بعدی
1. ساخت Settings Browser QA مبتنی بر Playwright برای Profile، Appearance، Security، Delete Account confirmation، Passkeys و 2FA در fixture مستقل با داده‌های mock؛ بدون اتصال به سرویس زنده یا تغییر دسترسی واقعی.
2. تست موبایل/تبلت/دسکتاپ، overflow، RTL/LTR input، Light/Dark و axe WCAG A/AA.
3. CI دقیق این test suite را روی development سبز کن و نتیجه را در Checkpoint ثبت کن.
4. سپس از Settings به صفحات Workspace/Home و سایر دسته‌ها برو؛ هر صفحه با حفظ route/props/permissions و شواهد مستقل پذیرش شود.

**قواعد:** فقط development؛ main دست‌نخورده؛ هیچ Merge/PR؛ حفظ شاخه‌های تاریخی؛ عدم force push/reset مخرب.


## Snapshot پیشرفت مأموریت — 2026-12-14
- شاخه development در زمان ثبت: `20c7eb3d0b693c35431826c020b4be9ae5953c04`؛ این Commit فقط Checkpoint/مستندات را ثبت کرده است.
- `main` در تمام بررسی‌ها ثابت و بدون تغییر: `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`.
- Inventory: 131 صفحه؛ 12 صفحه با تغییرات partial و 119 صفحه در انتظار بازطراحی؛ 0 صفحه پذیرش کامل.
- Components: 86 فایل؛ 12 فایل دست‌کم تغییر partial دارند و 74 فایل هنوز در انتظار ارزیابی/مهاجرت‌اند؛ 0 پذیرفته‌شده کامل.
- TASKS checklist: 38 checked / 49 unchecked = 87 مدخل؛ تقریباً 44% از آیتم‌های چک‌لیست تکمیل شده‌اند. این عدد با پیشرفت کلی کل پروژه برابر نیست.
- آخرین تست exact-head مربوط به Commit `bb25743`: Quality و MySQL مستقل و Dependency audit همگی success؛ جزئیات کامل در بخش قبلی این فایل.
- اقدام بعدی: ساخت و اجرای Playwright/axe Settings QA؛ تا قبل از آن هیچ صفحه Settings به Completed تغییر وضعیت نمی‌دهد.


## Settings Browser QA — exact-head result (2026-12-14)
Latest code commit: 3b77c41f978cc744223c54da4c62a84cc6bdb986; parent: 8305303e0e78b69fb112274d50806c36e299b87e.
Development at validation: 3b77c41f978cc744223c54da4c62a84cc6bdb986. Main remained untouched at 07fe48ae9e334db1a9d4c89b1adb380a08eaf424.

### Browser QA implementation
- Added tests/Browser/Settings harness, fixture, README, eight Playwright tests and a dedicated settings-browser workflow.
- The fixture mounts real Inertia Profile, Appearance and Security modules using deterministic mock props.
- The request guard rejects observed POST/PUT/PATCH/DELETE requests. No account deletion, session revocation, passkey registration/removal or 2FA enable/disable was submitted.
- Coverage: RTL/lang and active navigation; profile field direction; account deletion permission gate/dialog; Light/Dark/System; keyboard password visibility; session layout; Passkey confirmation/register form visibility; no horizontal overflow at 375/768/1440; serious/critical axe WCAG 2.1 A/AA.

### First browser run and correction
- Commit 8305303, run 49393344353: 8 subtests, 4 passed / 4 failed. Real contrast findings: account warning 4.36:1, inactive appearance label 4.41:1 and authenticator badge 4.34:1.
- Commit 3b77c41 fixed those three color values: warning text text-red-700; inactive appearance label text-neutral-600; authenticator badge text-foreground. Axe thresholds were not reduced.

### Exact-head CI on 3b77c41
Settings Browser run 49394245546: 8/8 tests passed, 57 assertions, 0 failures and 0 skips. Setup, SQLite fixture, Wayfinder, npm dependencies, Playwright/axe/Chromium and Vite startup all succeeded. Axe serious/critical WCAG 2.1 A/AA checks passed for tested states. Responsive overflow passed at 375px, 768px and 1440px.

Tests workflow run 49394245233: 1,217 SQLite PHPUnit tests / 10,170 assertions / 13 skipped; purchase integrity, workflow regression, migration rollback/reapply, Wayfinder, Oxfmt/static quality, OpenAPI, 339 Frontend contracts, frontend build and loyalty regression all passed. Static quality found no warnings or lint errors in 269 files. Assistant4 browser, Live Qwen3.5 Persian and Live Piper/Faster-Whisper passed. Security audit run 49394245235 passed.

Generic format, format-commit and gated authenticated AI staging-load jobs were skipped; they are not reported as passed. MySQL 8.4 full suite and migration rollback/reapply last passed on the earlier stable commit bb25743; this Settings presentation-only diff did not trigger a new MySQL run.

### Acceptance boundary and next step
- Browser checks use mock fixtures. No live WebAuthn registration/deletion, 2FA QR/OTP/recovery submission, session revoke or account deletion was performed.
- Axe asserts serious/critical violations only; minor/moderate findings still require review. No screenshot baseline/pixel diff or manual screen-reader audit has been performed.
- Profile, Appearance and Security have a successful browser smoke/accessibility pass but remain partial. Fully accepted pages: 0/131.
- Next: extend isolated mocked states for 2FA OTP/recovery and passkey registration/removal; add visual snapshots; perform full keyboard and screen-reader review; then continue Workspace/Home and remaining page families.

Governance: development only; main untouched; no merges/PRs; no force push/reset; preserve historical branches.


## Follow-on Settings interaction QA — in progress (2026-12-14)

**Latest code/test commit:** `c46cc0769c36e6f74d130b227fe79fc2568efe96`  
**Parent:** `06517ca0145b249a6c5594e203297337c1e3bb3c`  
**Current development at start of validation:** `c46cc0769c36e6f74d130b227fe79fc2568efe96`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`, untouched.

### Scope added
- Extended `tests/Browser/Settings/harness.tsx` with real `TwoFactorRecoveryCodes` and `TwoFactorSetupModal` components, supplied only fixed demo values.
- Added two Playwright scenarios:
  1. Reveal/hide recovery codes, LTR code list, visible regenerate control, and hidden state.
  2. Open mock QR/manual setup, proceed to the OTP confirmation screen, verify LTR and 6-digit enablement, then return without submitting.
- Existing mutation guard remains active. No account, passkey, session, password, or two-factor server mutation is intended or submitted.
- Added deterministic full-page PNG captures and a 7-day GitHub Actions screenshot artifact upload for profile, appearance, security, dark appearance, mock 2FA recovery, 2FA setup and filled-but-unsubmitted OTP states.

### Validation state
- Settings browser run for exact commit `c46cc07`: queued at checkpoint time; results are not yet known.
- The previous exact-head `3b77c41` baseline remains validated: Settings Browser 8/8 / 57 assertions, full Quality success, and dependency audit success.
- New target is 10 browser tests, plus screenshot artifact presence. Do not mark the new 2FA scenarios as passed until the run actually finishes.
- If the 2FA UI test or WCAG scan fails, fix the component/fixture/test; do not lower axe thresholds or remove the no-mutation request guard.

### Progress count reconciliation
The current `TASKS.md` checklist before this follow-on slice has 44 checked / 53 unchecked = 97 items (about 45%). Earlier appended values of 42/52 were inconsistent and are superseded by this reconciled count. Page inventory is 131 total: 119 waiting, 12 partial, 0 fully accepted. Component inventory is 86 total: 74 waiting, 12 partial, 0 fully accepted.

### Next action
1. Inspect the Settings browser job for `c46cc07`; fix any fixture/test/accessibility defects.
2. Confirm screenshot artifact and exact-head main CI; record all actual outcomes here and in `TEST-REPORT.md`.
3. Then continue keyboard/screen-reader evidence and move to the remaining Workspace/Home page family.

**Governance:** development only; no main change; no merge/PR; no force push/reset.


## Correction cycle for mocked 2FA browser tests — 2026-12-14

### First run on `c46cc0769c36e6f74d130b227fe79fc2568efe96`
Settings Browser run `49399230198`:
- 10 tests: 7 passed / 3 failed / 0 skipped.
- Fail 1: initial navigation received the Vite welcome fallback while dependency optimization/HMR was changing. This is a startup race; no component exception was reported in that attempt.
- Fail 8: the recovery-code button was not found through its accessible-name locator. Added an initial screenshot and detailed rendered-content assertion; use the stable `aria-controls="recovery-codes-section"` hook while retaining a text assertion.
- Fail 9: `getByLabel("کلید راه‌اندازی")` matched both the readonly input and the copy button because the copy button's accessible name contains that phrase. Replaced with the exact input selector `input[aria-label="کلید راه‌اندازی"]`.
- Screenshot artifact `settings-browser-screenshots-49399230198` uploaded successfully (artifact ID `16811213228`); incomplete run produced only `appearance-dark.png`, so it is not a full visual evidence set.

### Corrective commit
- `88ca0d113837d706204deab569108de5d0a1d960`: added a bounded retry for the transient Vite fallback, warms both the HTML fixture and module entry before browser tests, uses a stable recovery toggle selector, adds rendered-content diagnostics and captures the initial recovery state.
- Exact-head rerun `49400505753` was queued at checkpoint time. No pass claim yet.
- Current code and docs remain on development only. Main remains `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`.

### Next action
Inspect run `49400505753`; resolve any residual 2FA fixture, OTP, accessibility or screenshot issues. Verify the artifact contains the expected visual captures and that no mutating request was made. Then update TEST-REPORT and TASKS with actual results.


## Resume checkpoint — Settings browser stabilization on development (2026-12-14)

**Latest code HEAD verified:** `0f9bc756bd29cdf53368c2302cdf4449c2268b55` (`development`).
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`; compare against `main` is identical (0 ahead / 0 behind). No merge or PR was performed.

### Work since the previous checkpoint
- The previous exact-head run on `88ca0d1` completed with Settings Browser failure (3/10 failures) and Quality failure caused by the unformatted browser test file; MySQL and security audit passed.
- Browser failures were traced to Vite serving its fallback page during dependency optimization, a contrast issue in the delete-account dialog description, and a brittle recovery-code accessible-name locator.
- The current development branch includes follow-up fixes: the delete-account description uses foreground text; the recovery-code test uses the stable `aria-controls` hook; and the Settings HTML fixture is served separately by PHP on port 4175 while Vite serves the TSX module on port 4174. The retry/warm-up race was removed.
- The Settings workflow now formats the browser test in the CI workspace and uploads the canonical formatted source for synchronization. No production mutation is exercised by the fixture.

### Exact-head validation in progress for `0f9bc75`
- Settings Browser run `49403590938`: in progress; fixture startup completed and Playwright suite is running.
- Main Tests run `49403590927`: in progress. At checkpoint time, the Piper/Faster-Whisper round-trip job succeeded; SQLite PHPUnit and other browser/live inference jobs were still running. Generic `format` and `format-commit` plus gated authenticated staging load were skipped, not passed.
- Independent MySQL run `49403590944`: in progress; migrations completed and full Laravel suite running.
- Security audit run `49403590923`: success.
- Do not report the branch as fully green until every required run above reaches a terminal conclusion and all failures are inspected.

### Next action
1. Poll runs `49403590938`, `49403590927`, and `49403590944` to completion; inspect exact failing job logs if any.
2. Verify Settings screenshots artifact and that the mutation guard observed no POST/PUT/PATCH/DELETE request.
3. If CI formatting remains the only failure, retrieve the canonical formatted test source from the Settings workflow artifact/log and commit that source on `development`; rerun exact-head Quality and Settings Browser.
4. Update `STATUS.md`, `TASKS.md`, and `TEST-REPORT.md` with actual final results, then resume keyboard/screen-reader evidence and the next page family.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; preserve historical branches.


## Resume checkpoint — Dashboard / Workspace directory design slice (2026-12-14)

**Code HEAD at completion of this slice:** `0e61fbc4ec18e11ad215e81226bcd9cfd319b51f` on `development`.
**Previous durable checkpoint:** `b768852df921a685924ac63ec42a86b71cee0465`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged). No merge, PR or main-branch write was performed.

### User's updated execution order
Complete page and component design/development first. Defer the consolidated test suite and the planned security review to the final phase. Do not start manual tests during intermediate design slices. GitHub Actions that may be automatically triggered by branch commits are not counted as deliberate validation; inspect and report them only in the final validation phase.

### Completed in this slice
- Reworked `resources/js/pages/dashboard.tsx`: added responsive workspace toolbar, shared search matching for personal/owned/collaborative workspaces, result count, explicit no-results state and reset action.
- Shared workspaces now follow the selected name/branch-count sorting mode.
- Refined `resources/js/components/workspaces/core/WorkspaceCard.tsx` visual hierarchy and spacing.
- Refined `WorkspaceQuotaNotice.tsx`, `WorkspaceOwnershipRequests.tsx`, `WorkspaceTenantSwitcher.tsx` and `WorkspaceEmptyState.tsx` with dashboard-scoped presentation classes.
- Extended `resources/css/dashboard-experience.css` with responsive toolbar, results, card, quota, ownership, tenant and empty-state styling.
- Existing route targets, capability-based links, restore action, tenant switch endpoint and ownership-transfer password confirmation were preserved; no intentional business/API/security behavior change was made.

### Files changed
- `resources/js/pages/dashboard.tsx`
- `resources/js/components/workspaces/core/WorkspaceCard.tsx`
- `resources/js/components/workspaces/core/WorkspaceQuotaNotice.tsx`
- `resources/js/components/workspaces/core/WorkspaceOwnershipRequests.tsx`
- `resources/js/components/workspaces/core/WorkspaceTenantSwitcher.tsx`
- `resources/js/components/workspaces/core/WorkspaceEmptyState.tsx`
- `resources/css/dashboard-experience.css`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- No manual tests were run in this intermediate slice, by explicit user instruction.
- No visual acceptance, keyboard/screen-reader acceptance, or security review is claimed.
- The previous CI runs documented above belong to the Settings stabilization slice and are not validation of the Dashboard changes.
- Final phase must run formatting/type/build, frontend contracts, PHPUnit/SQLite, MySQL/migrations where applicable, Playwright/axe, responsive/RTL/Light-Dark, screenshot review and the security review; record exact results and failures.

### Next action
Continue the next page/component family from the existing 131-page inventory and HIG matrix. Keep all work on `development`, update this checkpoint after each substantial slice, and defer final tests/security review until the design/development inventory is complete.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Workspace onboarding and branch management design (2026-12-14)

**Code HEAD at completion of this slice:** `1e3f9647abfa5776aeb0d4d7b356fb3907241183` on `development`.
**Previous code slice:** `0e61fbc4ec18e11ad215e81226bcd9cfd319b51f`.
**main HEAD:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged on recheck).

### Completed in this slice
- Redesigned `resources/js/pages/workspaces/create.tsx` presentation: token-based hero, page hierarchy, stepper, section cards, review summary and form actions. Existing six-step state machine, validation and POST route were preserved.
- Updated `resources/js/components/workspaces/core/OrganizationSection.tsx` and `WorkspaceOnboardingStepper.tsx` with reusable onboarding classes.
- Refined `resources/js/pages/workspaces/branches/index.tsx` presentation for header, quota, feedback, create/edit form, filters, branch list, pagination and delete confirmation. Existing actions and endpoints were not intentionally changed.
- Refined `resources/js/components/workspaces/core/BranchCard.tsx`.
- Promoted shared quota and empty-state styling to `resources/css/app-ui-system.css`, preventing reusable components from depending on Dashboard-only stylesheet imports.
- Continued the previous Dashboard/Workspace directory slice; no new API, data model, route or permission behavior was introduced.

### Additional files changed
- `resources/js/pages/workspaces/create.tsx`
- `resources/js/components/workspaces/core/OrganizationSection.tsx`
- `resources/js/components/workspaces/core/WorkspaceOnboardingStepper.tsx`
- `resources/js/pages/workspaces/branches/index.tsx`
- `resources/js/components/workspaces/core/BranchCard.tsx`
- `resources/css/app-ui-system.css`
- `resources/js/components/workspaces/core/WorkspaceQuotaNotice.tsx`
- `resources/js/components/workspaces/core/WorkspaceEmptyState.tsx`
- `resources/css/dashboard-experience.css`

### Validation status
- No manual tests were run in this intermediate slice, by explicit user instruction.
- No browser, responsive, keyboard, screen-reader or security acceptance is claimed.
- Final validation must include the onboarding step transitions and server validation mapping, branch CRUD/filters/pagination and main-branch replacement behavior, along with the full project regression and security review.
- Preserve the no-mutation boundary for test fixtures; do not execute live create/delete/ownership operations during visual QA.

### Next action
Continue through the remaining Workspace management pages from `ROUTE-INVENTORY.md` (members, organization settings, workspace settings and branch sub-pages), then move to the next page family. Keep tests and the planned security review for the final phase only.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Workspace administration and branch subpages (2026-12-14)

**Code HEAD at completion:** `cccb1deb05ca0cca900a43b8ec6a5ba7cc77208d` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).

### Completed in this slice
- Refined `resources/js/pages/workspaces/organization/edit.tsx` and `settings/edit.tsx` using shared token-based page headers, form surfaces and review cards.
- Refined `resources/js/pages/workspaces/members/index.tsx`: member administration header, invitation/role panels, member rows, status feedback and empty states.
- Refined branch subpages:
  - `resources/js/pages/workspaces/branches/members/index.tsx`
  - `resources/js/pages/workspaces/branches/transfers/index.tsx`
  - `resources/js/pages/workspaces/branches/reports/index.tsx`
- Extended `resources/css/app-ui-system.css` with reusable Workspace organization/settings/member and branch subpage styles.
- No route, endpoint, data contract or authorization behavior was intentionally changed.

### Files changed in this slice
- `resources/js/pages/workspaces/organization/edit.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `resources/js/pages/workspaces/members/index.tsx`
- `resources/js/pages/workspaces/branches/members/index.tsx`
- `resources/js/pages/workspaces/branches/transfers/index.tsx`
- `resources/js/pages/workspaces/branches/reports/index.tsx`
- `resources/css/app-ui-system.css`

### Validation status
- No manual tests were run in this intermediate slice per the updated execution order.
- No visual, responsive, keyboard, screen-reader or security acceptance is claimed.
- Final tests must explicitly cover member role/assignment workflows, branch member actions, branch transfer state transitions and report filters. Security review must include authorization boundaries and tenant/workspace/branch isolation.

### Next action
Continue the Workspace inventory (remaining branch routes, workspace settings and financial workspace pages) before the final test/security phase. Maintain the current branch and checkpoint; do not merge.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Financial workspace foundations (2026-12-14)

**Code HEAD at completion:** `a6be962bf177ae7e049c1337720e9bb16753973f` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).

### Completed in this slice
- Updated `resources/css/workspace-command-page.css` to override legacy green-gradient Workspace headers and heavy shadows with neutral Lenya token surfaces, borders, typography, focus and reduced-motion behavior.
- Updated `resources/css/financial-command-page.css` to replace the legacy green finance hero, ring decoration and high-elevation card treatment with shared Lenya tokens.
- Added the financial command-page layer to:
  - `resources/js/pages/workspaces/financial-accounts/index.tsx`
  - `resources/js/pages/workspaces/budgets/index.tsx`
  - `resources/js/pages/workspaces/financial-reports/index.tsx`
- The existing ledger page already uses the financial command-page class and inherits the updated shared surface rules.
- No financial calculations, data contracts, routes, exports, or permission checks were intentionally changed.

### Files changed
- `resources/css/workspace-command-page.css`
- `resources/css/financial-command-page.css`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`

### Validation status
- No manual tests were run in this intermediate slice.
- No financial, responsive, visual, keyboard or security acceptance is claimed.
- Final tests must cover financial calculations, multi-currency presentation, ledger transactions/reversals, budget state, reports/export, and permission-scoped access. Security review must include tenant/workspace/branch isolation and financial action authorization.

### Next action
Continue the remaining financial workspace pages (balances, analytics, payables, receivables, cheques, bank reconciliation and tax invoices), then move to the remaining verticals. Keep all tests and the security review in the final phase.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Financial page family consolidation (2026-12-14)

**Code HEAD at completion:** `dd670129a9358ece4ee58a203c9fd5624ee8d2e2` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).

### Completed
- Applied the shared financial command-page styling to:
  - `resources/js/pages/workspaces/cheques/index.tsx`
  - `resources/js/pages/workspaces/cheques/aging.tsx`
  - `resources/js/pages/workspaces/cheques/reminders.tsx`
  - `resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx`
  - `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`
- The existing financial balances, analytics, payables, receivables, bank reconciliation and tax invoice pages already use the shared finance command class and inherit the neutral token overrides.
- The cheque print page remains intentionally separate to preserve its print-specific output.
- Shared finance CSS now removes legacy gradient hero styling and heavy shadow treatments in favor of Lenya semantic surfaces, while preserving route, financial and permission logic.

### Files changed in this slice
- `resources/css/workspace-command-page.css`
- `resources/css/financial-command-page.css`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/cheques/index.tsx`
- `resources/js/pages/workspaces/cheques/aging.tsx`
- `resources/js/pages/workspaces/cheques/reminders.tsx`
- `resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`

### Validation status
- No manual tests were run in this intermediate slice per the requested order.
- No financial or tax acceptance is claimed.
- Final tests must cover cheque lifecycle, tax invoice submission/schema/reconciliation actions, fiscal-memory assignment, bank reconciliation, multi-currency reports, and authorization. Do not trigger external tax submissions or financial postings during visual QA.

### Next action
Continue the remaining Workspace page inventory and vertical product pages. Run the full consolidated test and security phase only after all design/development slices are complete.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Projects, manufacturing, payroll and operations (2026-12-14)

**Code HEAD at completion:** `3b0e3fd67b2057f42c0f75d98cbe7e959ba35431` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).

### Completed
- Unified all Workspace command-page headers on neutral Lenya token surfaces in `resources/css/workspace-command-page.css`; the previous green gradient/decorative rings are disabled for the remaining command pages.
- Applied the Workspace command shell to:
  - `resources/js/pages/workspaces/projects/show.tsx`
  - `resources/js/pages/workspaces/projects/report.tsx`
  - `resources/js/pages/workspaces/manufacturing/order.tsx`
  - `resources/js/pages/workspaces/payroll/index.tsx`
  - `resources/js/pages/workspaces/payroll/reports/index.tsx`
  - `resources/js/pages/workspaces/payroll/components.tsx`
  - `resources/js/pages/workspaces/payroll/contract-revisions.tsx`
  - `resources/js/pages/workspaces/payroll/corrections/index.tsx`
  - `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- Existing project overview and manufacturing overview already use the shared shell and now inherit the neutral header.
- Updated `resources/css/operations-workspace.css` to normalize operations live header, module navigation, cards, forms, line items, tables and feedback using Lenya tokens.
- Refined `resources/js/pages/workspaces/operations/index.tsx` dashboard header and prerequisite-guide panel. Seven child operations pages share the updated `OperationsLivePage` component.
- Payslip detail/print-oriented screen remains intentionally separate from the command-page styling.

### Files changed
- `resources/css/workspace-command-page.css`
- `resources/js/pages/workspaces/projects/show.tsx`
- `resources/js/pages/workspaces/projects/report.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/payroll/index.tsx`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `resources/js/pages/workspaces/payroll/components.tsx`
- `resources/js/pages/workspaces/payroll/contract-revisions.tsx`
- `resources/js/pages/workspaces/payroll/corrections/index.tsx`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `resources/css/operations-workspace.css`
- `resources/js/pages/workspaces/operations/index.tsx`

### Validation status
- No manual tests were run in this intermediate slice per the requested order.
- No payroll, project, manufacturing or operations acceptance is claimed.
- Final tests must include project workflows, manufacturing order and inventory posting, payroll calculations/corrections, branch/tenant permissions, and operations purchase/sales/POS/cash-register state transitions. Security review must include role and cross-branch isolation.

### Next action
Continue the remaining page inventory (remaining Workspace modules, vertical products, public/auth pages and admin Growth/AI) before final tests and security review. Keep all work on `development`.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Store, vertical live pages and Personal Finance (2026-12-14)

**Code HEAD at completion:** `b19bedb3c81d1840d4f1d65e47435bc9bc9ad453` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).

### Completed
- Store overview `resources/js/pages/verticals/store/live/index.tsx` and purchase payment `.../store/live/purchase-payments/index.tsx` now use the shared Workspace command shell.
- Store's catalog, inventory, purchasing, sales, customers and orders modules reuse `OperationsLivePage`, which inherits the updated Operations token styles.
- Gaming live overview, Hospitality live overview, Restaurant live overview and Restaurant orders pages now use the shared Workspace command shell.
- Personal Finance shared shell `resources/js/components/verticals/personal-finance/finance-kit.tsx` now provides token-based brand, nav, selected navigation, page header and footer styles for eight personal finance pages.
- Dedicated re-export pages and existing business logic were not rewritten; no financial calculations or access checks were intentionally changed.

### Files changed
- `resources/js/pages/verticals/store/live/index.tsx`
- `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `resources/js/pages/verticals/restaurant/live/index.tsx`
- `resources/js/pages/verticals/restaurant/orders/index.tsx`
- `resources/js/components/verticals/personal-finance/finance-kit.tsx`
- `resources/css/app-ui-system.css`

### Validation status
- No manual tests were run in this intermediate slice per the requested order.
- No vertical business-flow, financial, visual or accessibility acceptance is claimed.
- Final tests must cover Store purchases/payments/stock, Gaming sessions/stations/reservations, Hospitality rooms/reservations/check-in/folio, Restaurant orders/floor/billing and Personal Finance ledger/budgets/goals/recurring. Security review must include workspace/branch scope and payment/stock action authorization.

### Next action
Continue the remaining pages: other Store/vertical subpages, public/auth, admin Growth and AI. Keep tests and security review deferred until all design/development is complete.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Public/admin/navigation and remaining shells (2026-12-14)

**Code HEAD at completion:** 6ab7701b304a2489a6feeadb931b7e1ac01b4796 on development.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Static React page inventory:** 131 page files (per docs/design-system/apple-hig/ROUTE-INVENTORY.md).

### Completed in this slice
- Growth admin secondary pages now use the shared page shell: agent, campaigns, content, demos, experiments, industries, leads, media and plans.
- Shared Workspace shell applied to API tokens, data exchange/import, loyalty/member, SMS, webhooks and invitation acceptance.
- Shared Workspace shell applied to Gaming reservations and waitlist, Restaurant reservations, Store variants and the reusable operational reports component. Re-export pages remain attached to their canonical live Workspace components.
- Authentication page shell gained consistent styling for native inputs, links, validation messages and compact-screen panel spacing. Existing .lenya-auth-shell and auth page structure are preserved.
- Public landing header gained a real mobile menu with accessible state, Escape-key dismissal and touch target sizing. Existing desktop links and login/register/dashboard destinations remain unchanged.
- Application sidebar now uses token-based surface, active-row and focus styles; the sidebar class is preserved on its mobile Sheet. The generic Platform caption was localized.
- AI assistant CSS now provides full keyboard focus and reduced-motion behavior while preserving its intentional full-screen dark experience.
- Removed a duplicate flex/gap spacing declaration from the operations dashboard to avoid compounding the existing Tailwind space-y spacing.

### Files changed
- resources/js/pages/admin/growth/agent/index.tsx
- resources/js/pages/admin/growth/campaigns/index.tsx
- resources/js/pages/admin/growth/content/index.tsx
- resources/js/pages/admin/growth/demos/index.tsx
- resources/js/pages/admin/growth/experiments/index.tsx
- resources/js/pages/admin/growth/industries/index.tsx
- resources/js/pages/admin/growth/leads/index.tsx
- resources/js/pages/admin/growth/media/index.tsx
- resources/js/pages/admin/growth/plans/index.tsx
- resources/js/pages/verticals/gaming/reservations/index.tsx
- resources/js/pages/verticals/gaming/waitlist/index.tsx
- resources/js/pages/verticals/restaurant/reservations/index.tsx
- resources/js/pages/verticals/store/variants/index.tsx
- resources/js/components/verticals/reports/operational-reports-page.tsx
- resources/js/pages/workspaces/api-tokens/index.tsx
- resources/js/pages/workspaces/data-exchange/index.tsx
- resources/js/pages/workspaces/data-exchange/import.tsx
- resources/js/pages/workspaces/loyalty/index.tsx
- resources/js/pages/workspaces/loyalty/member.tsx
- resources/js/pages/workspaces/sms/index.tsx
- resources/js/pages/workspaces/webhooks/index.tsx
- resources/js/pages/invitations/show.tsx
- resources/js/components/landing/header.tsx
- resources/js/components/app-sidebar.tsx
- resources/js/components/nav-main.tsx
- resources/js/components/ui/sidebar.tsx
- resources/js/components/ai/lenya-ai-experience.css
- resources/css/app-ui-system.css
- resources/css/lenya-design-system.css
- resources/css/operations-workspace.css

### Validation status
- No tests, builds, browser checks, accessibility scans or security review were run in this implementation slice per the requested order.
- Do not claim all 131 screens visually accepted: implementation shell coverage is broad, but complete per-page visual QA is still outstanding.
- Final stage must run the full project build/type/lint, frontend tests, PHP tests, migration/database variants, browser/Playwright/accessibility checks and security review, then record each actual result here.

### Next action
Continue the final static inventory reconciliation for remaining exceptions (especially special print screens and pages that intentionally reuse shared live components). Once design/development is complete, run the consolidated tests followed by the defensive security review. Do not start that final phase until implementation inventory is complete.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — 131-page inventory reconciliation and print preview refinement (2026-12-14)

**Code HEAD at completion:** a209f6f39411155544ea94c84910322a98a33c48 on development.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Static React inventory:** 131 page files. Git comparison from the initial development checkpoint shows 58 directly changed page files; the 73 unchanged files were reviewed and classified as existing shared-layout users, canonical re-export pages, or dedicated shell/print pages. No page was deleted or route rewritten as part of this styling pass.

### Completed in this slice
- Reconciled the remaining 75 pages that were not directly changed in the prior code comparison:
  - Auth pages use the shared Lenya auth layout and now inherit the native-control/focus refinements.
  - Settings pages use the shared Lenya settings layout.
  - AI page re-exports the customized Lenya AI experience.
  - Plans page uses the shared Workspace command shell.
  - Gaming and Hospitality legacy route files mostly re-export the canonical live pages; their live pages use the shared Workspace/Operations shell. Reports reuse OperationalReportsPage.
  - Personal Finance pages all use the shared FinanceShell.
  - Restaurant and Store aliases reuse canonical live operations pages; reports reuse OperationalReportsPage.
  - Remaining Workspace financial pages already use the shared financial command CSS; Operations children reuse OperationsLivePage; Manufacturing/Projects use Workspace command shell.
- Added screen-only preview styling to `resources/js/pages/workspaces/cheques/print.tsx` and `resources/js/pages/workspaces/payroll/slips/show.tsx`, preserving existing `print:` utility classes and page-specific print sizing.
- Corrected the Operations dashboard shell CSS to avoid duplicate spacing next to the existing `space-y` utility.
- Updated `docs/design-system/apple-hig/TASKS.md` and `STATUS.md` to reflect the full static inventory review.

### Additional files changed in this slice
- `resources/js/pages/workspaces/cheques/print.tsx`
- `resources/js/pages/workspaces/payroll/slips/show.tsx`
- `resources/css/app-ui-system.css`
- `resources/css/operations-workspace.css`

### Validation status
- No tests, builds, browser checks, accessibility scans or security review were run, per the user's explicit requested order.
- Static inventory reconciliation is complete; full visual review is not complete and no page acceptance is claimed.
- Final stage remains: format/type/lint/build checks; frontend and PHP regression suites; migration/database variants; Playwright responsive/RTL/Light-Dark; accessibility/keyboard/reduced-motion; then security review for auth, tenant/workspace/branch isolation, financial and operational mutations, uploads/exports, AI and external integrations.
- Any external/live side effects in tests must be mocked or sandboxed; do not trigger real financial postings, provider submissions or production mutations.

### Next action
Continue design-only review of remaining shared UI components and page-level exceptions. Once implementation design is complete, proceed with the consolidated testing stage and then the defensive security review. Do not merge or create a PR without explicit authorization.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Global shared controls and UI primitives (2026-12-14)

**Code HEAD at completion:** 5d2bf8ad77adfee994acf2e51f99d3271a34e80a on development.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Page inventory:** 131 React page files; 58 directly changed in this styling pass and 73 retained on existing shared shells, canonical re-exports, or specialized templates after static review.

### Completed in this slice
- Updated resources/css/app-ui-system.css to standardize interactive shared controls:
  - button, input, select trigger and toggle radii use Lenya control tokens;
  - buttons and toggles have minimum 44px interaction geometry;
  - inputs and select triggers have a minimum 44px height;
  - checkbox glyphs are slightly enlarged without turning the glyph itself into a giant control;
  - select and dialog surfaces use semantic border/radius tokens;
  - native range sliders use the semantic interactive color;
  - reduced-motion preferences disable shared control transitions/animations.
- The cheque and payroll slip pages have screen-only previews; the actual print layout is kept separate with existing print utility classes and paper sizing.
- Inventory reconciliation now classifies all 131 page entries and their shared route/component behavior.

### Files changed in this slice
- resources/css/app-ui-system.css

### Validation status
- No build, lint, type check, tests, browser checks, accessibility scan or security review has been run, per the user's instruction to complete design/development first.
- These global CSS changes affect every use of shared controls and must receive final responsive, keyboard, reduced-motion and regression checks.
- Do not claim final completion until the consolidated tests and security review are actually run and recorded.

### Next action
Continue design-only review of remaining shared UI components and route exceptions. Once implementation design is complete, run the consolidated project validation suite, then the defensive security review; update this checkpoint with actual outcomes. Keep main untouched and do not merge.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Persian calendar and modal dismiss controls (2026-12-14)

**Code HEAD at completion:** 2b70d8180d821abfa01a276353e14adefe07b3f1 on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).

### Completed in this slice
- Updated `resources/js/components/ui/persian-date-picker.tsx` so month navigation, date cells, Today/Close actions and the calendar trigger have 44px minimum targets.
- Updated `resources/js/components/ui/dialog.tsx` and `sheet.tsx` to mark their internal dismiss buttons with stable data slots.
- Updated `resources/css/app-ui-system.css` to give Dialog/Sheet dismiss buttons 44px square hit areas, token radii and visible focus rings with reduced-motion support.
- These are presentation-only changes. Calendar range behavior, date parsing/formatting, Dialog/Sheet open state, form actions and endpoints were not intentionally changed.

### Files changed
- `resources/js/components/ui/persian-date-picker.tsx`
- `resources/js/components/ui/dialog.tsx`
- `resources/js/components/ui/sheet.tsx`
- `resources/css/app-ui-system.css`

### Validation status
- No tests, builds, browser checks, accessibility scans or security reviews were run in this slice.
- Final QA must verify date-picker selection and range boundaries, keyboard navigation, modal/sheet close behavior, focus return and 44px target interaction at small breakpoints.

### Next action
Continue the final design-only shared-component review and reconcile any additional remaining UI primitives. Keep the final test and security stage deferred until implementation is complete.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Shared primitive details and Persian calendar surface (2026-12-14)

**Code HEAD at completion:** feba7308b2e442d08da6198651313fe411a6f87f on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).

### Completed in this slice
- Updated `resources/css/money-input.css`: moved the money input shell to neutral Lenya surface/border/radius tokens; removed the decorative glow; added 44px native input height, including compact density; focus uses the semantic interactive token.
- Updated `resources/js/components/ui/input-otp.tsx` to use 44px one-time-code slots.
- Updated `resources/css/app-ui-system.css` to provide 44px minimum targets for ToggleGroup, NavigationMenu triggers/links and breadcrumbs, plus consistent surfaces for shared Cards, Dropdowns, Sheets, Dialogs, tooltips and alerts.
- Updated `resources/js/components/ui/persian-date-picker.tsx` and `app-ui-system.css` to apply token-based calendar popover/header styling and explicit focus feedback. Month navigation, date cells, Today/Close and calendar trigger use 44px minimum target geometry.
- Added 44px target and visible focus styles for internal Dialog/Sheet dismiss buttons through named data slots in:
  - `resources/js/components/ui/dialog.tsx`
  - `resources/js/components/ui/sheet.tsx`
- No data logic, validation boundaries, date conversion, monetary parsing, form submissions or business routes were intentionally changed.

### Files changed
- `resources/css/money-input.css`
- `resources/js/components/ui/input-otp.tsx`
- `resources/js/components/ui/persian-date-picker.tsx`
- `resources/js/components/ui/dialog.tsx`
- `resources/js/components/ui/sheet.tsx`
- `resources/css/app-ui-system.css`

### Validation status
- No tests, builds, browser checks, accessibility scans or security reviews were run in this slice, per the requested order.
- Final QA must verify money entry formatting/compact mode, OTP input, toggle group selection, navigation menu, Persian datepicker selection/range/keyboard, and Dialog/Sheet close/focus return at responsive breakpoints.
- Avoid claiming HIG acceptance before keyboard and screen-reader testing confirms the new target geometry and focus states.

### Next action
Continue design-only review of shared primitives and remaining exception pages. When development is complete, run the consolidated test stage, followed by the defensive security review. Keep main untouched and do not merge without explicit permission.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Shared navigation and motion refinements (2026-12-14)

**Code HEAD at completion:** 55ac42f4b04c74a1527d031a5252b3710646ce45 on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).

### Completed in this slice
- Updated `resources/css/app-ui-system.css` to normalize NavigationMenu content/viewport surfaces, keyboard focus rings, hover/active states, breadcrumb target height and reduced-motion behavior for OTP caret blink and menu animation.
- Existing menu links and destinations, breadcrumb hrefs, OTP input behavior and authentication state were not changed.
- This is the final shared primitive presentation pass currently in progress; final page-by-page visual QA and validation remain outstanding.

### Files changed
- `resources/css/app-ui-system.css`

### Validation status
- No tests, builds, browser checks, accessibility scans or security reviews were run in this slice.
- Final stage must verify NavigationMenu focus/keyboard interactions, breadcrumb navigation, OTP entry, and reduced-motion behavior.

### Next action
Continue the final visual/source review of shared page components; then complete the full test suite followed by the defensive security review. Preserve the user's requested execution order and keep main untouched.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Actual public landing, Growth pages and content artifact previews (2026-12-14)

**Code HEAD at completion:** 41fc1d2d09f502229515c8e38e75a44818536839 on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Change comparison from the initial development checkpoint:** 108 tracked files total; 58 React page source files directly modified, 16 Blade view files modified, 10 CSS stylesheets modified. The 131-page React inventory remains reconciled; page count is not a visual acceptance score.

### Critical route/source clarification
- `routes/web.php` maps `/` to `LandingController`.
- `app/Http/Controllers/LandingController.php` renders `landing.index` using `resources/views/layouts/landing.blade.php` and Blade partials.
- Therefore the React `resources/js/pages/welcome.tsx` is not the canonical public homepage. The actual Blade homepage has now been included in this design pass.
- Dynamic public industry pages are rendered by `GrowthLandingPageController` using `resources/views/growth/landing-page.blade.php`.

### Completed in this slice
- Updated the actual public layout `resources/views/layouts/landing.blade.php` with the Lenya public-site body scope, semantic inline canvas/selection/focus variables and a keyboard skip-to-main link.
- Scoped Blade sections with the shared public classes:
  - `resources/views/landing/partials/header.blade.php`
  - `hero.blade.php`, `stats.blade.php`, `ecosystem.blade.php`, `features.blade.php`, `solutions.blade.php`, `flow-demo.blade.php`, `architecture.blade.php`, `steps.blade.php`, `faq.blade.php`, `cta.blade.php`, `footer.blade.php`
- Updated `resources/css/landing-experience.css` to normalize the real landing page's header, hero preview, stats, ecosystem, feature/industry cards, solution cards, flow, architecture, FAQ, CTA, footer and portalled solutions mega-menu using Lenya tokens. The mega-menu panel is moved to `document.body`; the body itself has the `lenya-public-site` class, so the scoped portalled-panel selectors continue to match.
- Updated dynamic `resources/views/growth/landing-page.blade.php` with scoped Growth public classes and `resources/css/growth-landing.css` with token-based header, hero, content cards, request section, lead form, validation feedback, success dialog and consent banner styles.
- Normalized the reusable public Blade button sizes (44px/48px) and header auth/dashboard actions.
- Added a keyboard skip link and ensured mobile section navigation links receive 44px touch targets.
- Repaired three literal backslash-n text sequences embedded in `resources/views/growth/content-artifact.blade.php` inline CSS; they now become real CSS line breaks. Improved only the screen toolbar/frame and keyboard focus; `@media print`, A4 dimensions, page breaks and poster/catalog print layout remain unchanged.
- No public routes, controller queries, lead submission endpoints, CSRF fields, media URLs, experiment selection, consent storage/tracking event logic or business behavior were changed.

### Files changed in this slice
- `resources/views/layouts/landing.blade.php`
- `resources/views/landing/partials/header.blade.php`
- `resources/views/landing/partials/hero.blade.php`
- `resources/views/landing/partials/stats.blade.php`
- `resources/views/landing/partials/ecosystem.blade.php`
- `resources/views/landing/partials/features.blade.php`
- `resources/views/landing/partials/solutions.blade.php`
- `resources/views/landing/partials/flow-demo.blade.php`
- `resources/views/landing/partials/architecture.blade.php`
- `resources/views/landing/partials/steps.blade.php`
- `resources/views/landing/partials/faq.blade.php`
- `resources/views/landing/partials/cta.blade.php`
- `resources/views/landing/partials/footer.blade.php`
- `resources/views/components/landing/button.blade.php`
- `resources/views/growth/landing-page.blade.php`
- `resources/views/growth/content-artifact.blade.php`
- `resources/css/landing-experience.css`
- `resources/css/growth-landing.css`

### Validation status
- No tests, builds, browser checks, accessibility scans or security reviews were run in this slice, per the user's explicit requested order.
- Static source checks confirmed the three escaped CSS newline sequences were removed and print rules for A4 portrait/zero page margin, poster/catalog sizing, and screen toolbar hiding remained present.
- This is not a substitute for browser/print verification. Final checks must cover:
  - true `/` Blade public landing, mobile and desktop menu, industry preview selection, FAQ accordions, flow demo, scroll progress and reduced motion;
  - published Growth landing routes, CSRF-protected lead form, field errors/status feedback, success dialog and opt-in consent/tracking behavior (use sandbox/mocks, no live contact submissions);
  - generated artifact screen toolbar, poster/catalog previews and print/PDF page dimensions.
- Do not claim the pages have passed visual or accessibility QA yet.

### Next action
Continue design-only reconciliation of any remaining shared component or page exceptions. Once implementation design is complete, run the consolidated build/type/lint, PHP/frontend/browser/accessibility test stage, followed by the defensive security review. Do not execute live lead submissions, financial postings, provider submissions or production mutations during QA.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Authenticated app chrome, navigation and skip links (2026-12-14)

**Code HEAD at completion:** ed01c90cdd690086fab808c26fd2ed7e6ef855f2 on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Change comparison from initial development checkpoint:** 115 changed files total; 58 React page source files, 16 Blade views and 11 CSS files. This is a changed-file count, not a percent-complete or acceptance metric.

### Completed in this slice
- Refined `resources/js/components/app-top-navigation.tsx` and `resources/css/app-navigation.css`: selected navigation links, command center trigger, tenant selector and user menu controls now use 44px targets and token focus treatment.
- Added accessible skip-to-main navigation on the authenticated app header. Updated `resources/js/components/app-content.tsx` so both sidebar and header content variants expose a focusable `#main-content` landmark target.
- Refined `resources/js/components/app-sidebar-header.tsx` and `resources/css/app-ui-system.css` to align the top bar and SidebarTrigger with neutral Lenya navigation surfaces and focus states.
- Updated `resources/js/components/workspaces/core/WorkspaceSwitcher.tsx` and `WorkspaceBranchSwitcher.tsx` to use 44px native select controls with token border/surface/focus styles.
- Localized account menu labels in `resources/js/components/user-menu-content.tsx` and aligned icon/text spacing for RTL.
- Updated command shortcut copy to indicate both Ctrl and Command (⌘) key variants.
- No tenant/workspace/branch switching endpoints, route destinations, branch-setup gating, or capability checks were changed.

### Files changed in this slice
- `resources/js/components/app-top-navigation.tsx`
- `resources/js/components/app-content.tsx`
- `resources/css/app-navigation.css`
- `resources/js/components/app-sidebar-header.tsx`
- `resources/js/components/user-menu-content.tsx`
- `resources/css/app-ui-system.css`
- `resources/js/components/workspaces/core/WorkspaceSwitcher.tsx`
- `resources/js/components/workspaces/core/WorkspaceBranchSwitcher.tsx`

### Validation status
- No tests, builds, browser checks, keyboard scans, screen-reader reviews or security reviews were run in this slice, per the user's requested execution order.
- Final browser QA must verify skip-link focus/landmark navigation, app header at 320px–desktop widths, command-center focus/escape/return, tenant/workspace/branch selectors, user menu and RTL breadcrumbs.
- No production/user tenant mutation has been triggered.

### Next action
Continue design-only review of any remaining shared app layout and page-family exceptions. After the implementation inventory is complete, run the consolidated project test/build/accessibility phase followed by the defensive security review. Keep `main` untouched and do not merge.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Alternate authenticated header and portal-layer fixes (2026-12-14)

**Code HEAD at start of checkpoint:** 61e77ba56a29a43371df7fa2f870f8d12deea7cf on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Changes since prior code checkpoint `ed01c90cdd690086fab808c26fd2ed7e6ef855f2`:** 17 commits; 8 files in the compare result (includes checkpoint/status/task docs).

### Completed in this slice
- Finished the alternate authenticated `AppHeader` layout and its CSS:
  - 44px mobile menu, desktop links, external link icons and profile trigger;
  - moved the mobile Sheet to the right for RTL and gave its portalled content a direct `lenya-legacy-app-header-sheet` class;
  - tokenized its portalled Sheet surface, links, focus/hover behavior;
  - added a skip-to-main link and kept the shared `#main-content` target from `AppContent`;
  - localized dashboard/documentation/menu labels, added accessible labels/current-page semantics and a stable navigation key;
  - removed the inert Search button, which had no action, rather than leaving a dead control in the tab order.
- Aligned alternate desktop active state and underline with the semantic Lenya interactive token.
- Fixed the public landing solutions mega-menu portal styles. Its panel is moved to `document.body` by `resources/js/landing.ts`; the public body has `lenya-public-site`, so the token and reduced-motion selectors now correctly use `body.lenya-public-site .solution-menu-*`.
- Confirmed the real public Blade layout loads `app.css`, `landing.css`, then `landing-experience.css`; the semantic landing overrides are loaded after the original landing motion stylesheet.
- Static checks on the latest fetched sources: changed CSS brace balances are zero; the alternate header no longer contains the inert Search control and includes the skip link, RTL right-side sheet and desktop navigation label.

### Files changed since prior checkpoint
- `resources/js/components/app-header.tsx`
- `resources/css/app-navigation.css`
- `resources/css/landing-experience.css`
- `resources/css/growth-landing.css`
- `resources/views/growth/landing-page.blade.php`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`

### Validation status
- No local build, lint, type checks, tests, browser checks, accessibility scans or security review have been run in this slice.
- GitHub Actions runs on the prior code head were repeatedly superseded as development commits were pushed. A current-head run set existed on `61e77ba` with tests and browser jobs pending and security audit in progress; these must be rechecked after the checkpoint commit.
- No production actions or live workspace/tenant switching were triggered.

### Next action
Continue static design reconciliation for remaining shared UI components and route exceptions, then stop code changes before the final test stage. Once implementation is complete, run the consolidated build/type/lint, frontend/PHP, responsive/browser/keyboard/accessibility tests, then the defensive security review. Preserve `main` and do not merge.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Authentication layout variants and global document theme (2026-12-14)

**Code HEAD at implementation completion:** 60515efd15ff91d732c212bd18168a7cafcf2208 on `development`.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Changes since prior code checkpoint `61e77ba56a29a43371df7fa2f870f8d12deea7cf`:** 7 files in the compare result (includes checkpoint/task/status docs).

### Completed in this slice
- Updated `resources/js/layouts/auth/auth-card-layout.tsx` to reuse the Lenya auth shell, frame, brand mark and panel/heading styling. Added a descriptive label for its home link and a labelled auth title.
- Updated `resources/js/layouts/auth/auth-split-layout.tsx` to use the same semantic shell and responsive panel; replaced the older hard-coded zinc/white split treatment with tokenized neutral surfaces and brand color. The mobile form remains a full-width centered panel, and desktop split remains two-column.
- Updated `resources/css/lenya-design-system.css` with the Card/Split variant tokens and semantic logo mark color. Existing simple-auth variant remains canonical and unchanged.
- Updated `resources/views/app.blade.php`:
  - removed duplicate Blade `@class(['dark' => ...])` directive that emitted duplicate `class` attributes on the document root;
  - switched the initial HTML background from hard-coded light/dark OKLCH values to `var(--lenya-color-canvas)`, which follows the active theme tokens.
- No login/register/reset/confirm/two-factor/passkey form logic, endpoints, validation rules or CSRF handling were changed.

### Files changed in this slice
- `resources/js/layouts/auth/auth-card-layout.tsx`
- `resources/js/layouts/auth/auth-split-layout.tsx`
- `resources/css/lenya-design-system.css`
- `resources/views/app.blade.php`

### Validation status
- Static source checks confirmed the three auth layouts use the shared design language, the duplicate root dark class is gone, and the changed CSS brace balance is zero.
- No build, type-check, tests, browser checks, keyboard/screen-reader scans or security reviews have been run in this slice.
- Final authentication QA must cover light/dark modes, RTL layout, mobile safe-area/scrolling, password visibility, passkey/2FA, recovery-code toggle, error/status feedback and tab order.

### Next action
Continue the final static review of remaining shared UI components and route exceptions. Once implementation design is complete, run the consolidated build/type/lint, frontend/PHP and browser/accessibility tests, then the defensive security review. Keep `main` untouched and do not merge.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Shared auth/account controls and remaining UI primitives (2026-12-14)

**Code HEAD at implementation completion:** 1201643f91a71cd66199a21e20264a2266040e60 on development.
**main HEAD rechecked:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 (unchanged).
**Files changed since the preceding auth-layout checkpoint 976d657ee2e7a5a6ad509965a896de640bb26534:** 19 source/CSS files in the direct compare, plus no route/controller/business-logic changes.

### Completed in this slice
- Updated common account/security UI:
  - password-input.tsx: 44px visibility control, logical pe-12 and end-0/rounded inline-end positioning for RTL and LTR fields.
  - input-error.tsx: semantic danger token; text-link.tsx and heading.tsx: shared text/focus hierarchy.
  - appearance-tabs.tsx: semantic surface/active states with 44px targets.
  - app-logo.tsx: semantic brand mark and RTL-aligned wordmark.
  - passkey-verify.tsx and alert-error.tsx: localized fallback/error copy.
  - delete-user.tsx: semantic warning/blocked-state classes only; deletion eligibility and confirmation flow unchanged.
  - manage-passkeys.tsx, passkey-item.tsx, passkey-register.tsx: tokenized list, empty state and registration form surface/responsive rows.
  - two-factor-recovery-codes.tsx: scrollIntoView chooses instant behavior for reduced-motion users.
  - two-factor-setup-modal.tsx: manual setup-key copy control uses 44px target and semantic border/focus.
- Updated UI primitives:
  - spinner.tsx: Persian accessible status label and reduced-motion animation suppression.
  - navigation-menu.tsx: reduced-motion chevron transition suppression.
  - sheet.tsx: localized close label.
  - app-ui-system.css: passkey/security surfaces; semantic form/heading/brand/appearance colors; SelectItem and scroll controls get 44px targets; Sheet overlay/content and Select portal animations/transitions are disabled for reduced-motion users.
- Previously reviewed shared components remain covered by earlier checkpoint slices: OTP slots, Persian calendar, Dialog/Sheet dismiss targets, cards, dropdown, navigation menu, workspace/branch/tenant switches, sidebar, public mobile menu and route shells.
- No account deletion, ownership transfer, passkey registration/removal, 2FA enable/disable, recovery-code generation, route, request payload, validation or CSRF behavior was intentionally changed.

### Files changed since preceding checkpoint
- resources/css/app-ui-system.css
- resources/js/components/alert-error.tsx
- resources/js/components/app-logo.tsx
- resources/js/components/app-top-navigation.tsx
- resources/js/components/appearance-tabs.tsx
- resources/js/components/delete-user.tsx
- resources/js/components/heading.tsx
- resources/js/components/input-error.tsx
- resources/js/components/manage-passkeys.tsx
- resources/js/components/passkey-item.tsx
- resources/js/components/passkey-register.tsx
- resources/js/components/passkey-verify.tsx
- resources/js/components/password-input.tsx
- resources/js/components/text-link.tsx
- resources/js/components/two-factor-recovery-codes.tsx
- resources/js/components/two-factor-setup-modal.tsx
- resources/js/components/ui/navigation-menu.tsx
- resources/js/components/ui/sheet.tsx
- resources/js/components/ui/spinner.tsx

### Validation status
- Static source checks: changed CSS brace balances are zero; RTL/LTR password control uses logical padding/placement; Sheet and select portal style hooks are present; reduced-motion behavior is in place for recovery reveal, spinner, navigation chevron and Sheet/Select overlays; no routes/controllers or auth handlers were edited in this slice.
- Current HEAD 1201643 GitHub Actions:
  - Security audit run 49416379144: in progress at last poll.
  - Tests run 49416379043: in progress; format, gated staging-load and format-commit jobs were skipped (not passed); live Piper, Qwen3.5, assistant browser and quality jobs were still running.
  - Workspace browser run 49416379036: in progress.
  - Settings browser run 49416379021: pending with no jobs at last poll.
- No local build/type/lint, PHP/frontend suite, complete browser checks, screen-reader/keyboard audit or security review has been independently run from this session.
- Do not claim visual/accessibility acceptance until the current-head workflows and final manual/browser coverage complete.

### Next action
Finish the remaining static pass over workspace/dashboard shared components and route exceptions, then stop implementation. Recheck exact HEAD and poll current-head CI. Once the source inventory is complete and no more code edits are needed, run the consolidated project validation stage followed by the defensive security review. Keep main unchanged; no merge/PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Dashboard landmark and workspace copy refinement (2026-12-14)

**Development HEAD before this checkpoint update:** `81bf28a4d69fd7566c72de34a605adf989eb3b8e` on `development`.
**Latest source-code HEAD:** `ebed75327860bc0255d4b6a949df5eba440cd3fb`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous implementation checkpoint:** `1201643f91a71cd66199a21e20264a2266040e60`.

### Completed since the previous implementation checkpoint
- Continued the shared UI and vertical refinement already underway on `development`: semantic finance select surfaces, personal-finance shell tokens, workflow-return banner surface scoping, manufacturing prerequisite guide/status surfaces.
- In `resources/js/pages/dashboard.tsx`, replaced the nested page-level `<main>` with a `<div>`. The authenticated `AppContent` already owns the main landmark, so this removes invalid nested main landmarks while preserving the dashboard wrapper class, RTL direction, CSS hooks and page content.
- In `resources/js/components/workspaces/core/WorkspaceOwnershipRequests.tsx`, localized the ownership-transfer success feedback from mixed Persian/English wording to «مالکیت فضای کاری به شما منتقل شد».
- Updated `docs/design-system/apple-hig/TASKS.md` and `STATUS.md` with the dashboard semantic refinement and its still-pending acceptance criteria.

### Files changed since the previous implementation checkpoint
- `resources/css/app-ui-system.css`
- `resources/css/financial-command-page.css`
- `resources/js/components/verticals/personal-finance/finance-select.tsx`
- `resources/js/components/workspaces/WorkflowReturnBanner.tsx`
- `resources/js/components/workspaces/manufacturing/prerequisite-guide-dialog.tsx`
- `resources/js/pages/dashboard.tsx`
- `resources/js/components/workspaces/core/WorkspaceOwnershipRequests.tsx`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation and workflow status
- Static source review only for this slice: confirmed the authenticated shell renders the actual main landmark through `AppContent`, the dashboard now avoids nesting another main landmark, and the dashboard CSS/RTL wrapper remains intact.
- No local build, lint, type-check, tests, browser checks, keyboard/screen-reader review or security review were run by this session; these remain deferred until implementation is complete as requested.
- GitHub Actions automatically triggered by source pushes (not manually started as the final validation stage):
  - On `e69ca50170ae27d586918a879c2649278d49f02c`: workspace browser success; security audit success; tests failed; Settings browser failed. Failure causes remain to be diagnosed during final validation.
  - On `cb0a1c7305177c2580665ecf9398535016865074`: workspace browser and tests were still in progress at last poll; security audit run was cancelled after a newer push.
  - On `ebed75327860bc0255d4b6a949df5eba440cd3fb`: tests pending and security audit in progress at last poll.
- The latest docs-only commits advanced `development` to `81bf28a4d69fd7566c72de34a605adf989eb3b8e`; no workflow result is being claimed for that docs-only HEAD.

### Next action
Continue the static design reconciliation across remaining dashboard/workspace/organization/branch page exceptions and shared components. Keep all page acceptance states pending until route/role/props mapping and responsive, RTL, Light/Dark, keyboard and screen-reader coverage are evidenced. After implementation work is complete, run the consolidated build/type/lint, frontend/backend, browser/accessibility and defensive security validation on the exact final development SHA. Keep `main` unchanged; do not merge or create a PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Application-wide main landmark reconciliation (2026-12-14)

**Development HEAD before this checkpoint update:** `f392d06658eccf4cc2fbfb2434c10fad9b9fe79f` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous implementation checkpoint HEAD:** `81bf28a4d69fd7566c72de34a605adf989eb3b8e`.
**Compare result:** 69 commits ahead from the previous checkpoint; 69 changed paths in the compare result (66 page files, one workspace component, and two design/status docs plus this checkpoint).

### Completed in this slice
- Audited the Inertia layout resolver and confirmed the default authenticated route chain is `AppLayout` → `AppSidebarLayout` → `AppContent`, where `AppContent` already renders the page's main landmark.
- Replaced redundant page-level `<main>` wrappers with neutral `<div>` wrappers in 66 authenticated React pages. Existing class names, page content, RTL direction, responsive utility classes, and print-preview class names were preserved.
- Retained the standalone public landing page main landmark; auth and AI entry pages without nested main wrappers were not modified.
- Included the cheque and payroll print preview wrappers after confirming the print CSS does not depend on the element selector.
- Continued Persian UI terminology cleanup in `WorkspaceCard.tsx` and `WorkspaceOwnershipRequests.tsx`.
- Updated the HIG task and status documents. Page visual/design acceptance remains pending; this landmark correction does not mark any page as fully redesigned.

### Files changed since the previous implementation checkpoint

**Workspace and finance/payroll/project/branch pages**
- `resources/js/pages/workspaces/api-tokens/index.tsx`
- `resources/js/pages/workspaces/bank-reconciliation/index.tsx`
- `resources/js/pages/workspaces/branches/index.tsx`
- `resources/js/pages/workspaces/branches/members/index.tsx`
- `resources/js/pages/workspaces/branches/reports/index.tsx`
- `resources/js/pages/workspaces/branches/transfers/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/cheques/aging.tsx`
- `resources/js/pages/workspaces/cheques/index.tsx`
- `resources/js/pages/workspaces/cheques/print.tsx`
- `resources/js/pages/workspaces/cheques/reminders.tsx`
- `resources/js/pages/workspaces/create.tsx`
- `resources/js/pages/workspaces/data-exchange/import.tsx`
- `resources/js/pages/workspaces/data-exchange/index.tsx`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/financial-analytics/index.tsx`
- `resources/js/pages/workspaces/financial-balances/index.tsx`
- `resources/js/pages/workspaces/financial-module-unavailable.tsx`
- `resources/js/pages/workspaces/financial-payables/index.tsx`
- `resources/js/pages/workspaces/financial-receivables/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `resources/js/pages/workspaces/loyalty/index.tsx`
- `resources/js/pages/workspaces/loyalty/member.tsx`
- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/organization/edit.tsx`
- `resources/js/pages/workspaces/payroll/components.tsx`
- `resources/js/pages/workspaces/payroll/contract-revisions.tsx`
- `resources/js/pages/workspaces/payroll/corrections/index.tsx`
- `resources/js/pages/workspaces/payroll/index.tsx`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `resources/js/pages/workspaces/payroll/slips/show.tsx`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `resources/js/pages/workspaces/projects/index.tsx`
- `resources/js/pages/workspaces/projects/report.tsx`
- `resources/js/pages/workspaces/projects/show.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `resources/js/pages/workspaces/sms/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/fiscal-memories/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/submissions/show.tsx`
- `resources/js/pages/workspaces/webhooks/index.tsx`

**Admin Growth, invitation/plans and vertical pages**
- `resources/js/pages/admin/growth/agent/index.tsx`
- `resources/js/pages/admin/growth/campaigns/index.tsx`
- `resources/js/pages/admin/growth/content/index.tsx`
- `resources/js/pages/admin/growth/dashboard.tsx`
- `resources/js/pages/admin/growth/demos/index.tsx`
- `resources/js/pages/admin/growth/experiments/index.tsx`
- `resources/js/pages/admin/growth/industries/index.tsx`
- `resources/js/pages/admin/growth/leads/index.tsx`
- `resources/js/pages/admin/growth/media/index.tsx`
- `resources/js/pages/admin/growth/plans/index.tsx`
- `resources/js/pages/invitations/show.tsx`
- `resources/js/pages/plans/index.tsx`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `resources/js/pages/verticals/gaming/reservations/index.tsx`
- `resources/js/pages/verticals/gaming/waitlist/index.tsx`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `resources/js/pages/verticals/restaurant/live/index.tsx`
- `resources/js/pages/verticals/restaurant/orders/index.tsx`
- `resources/js/pages/verticals/restaurant/reservations/index.tsx`
- `resources/js/pages/verticals/store/live/index.tsx`
- `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
- `resources/js/pages/verticals/store/variants/index.tsx`

**Shared component and documentation**
- `resources/js/components/workspaces/core/WorkspaceCard.tsx`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source review: all 131 React page inventory entries were traversed by their page-family paths for page-level main wrappers; 66 redundant authenticated wrappers were corrected. The standalone public `welcome.tsx` main landmark remains intentional.
- No local build, lint, type-check, tests, browser checks, keyboard/screen-reader review or security review were run in this slice, per the requested order.
- GitHub Actions automatically triggered during the commit stream; the latest observed run set at the time of inspection was attached to source HEAD `4548a1942eb34241b44e400db525adab6bf75263`: security audit and workspace browser were in progress, tests pending, Growth validation queued. These are not final exact-HEAD validation results.

### Next action
Continue the design implementation and static reconciliation for the remaining shared UI components and page-family exceptions. Next prioritize a page-by-page visual/system pass on workspace and vertical modules, while recording route/Controller/middleware/Policy/props/API mapping and preserving all server behavior. Do not mark pages accepted from structural changes alone. After implementation is complete, run the consolidated exact-final-SHA build/type/lint, frontend/backend, browser/accessibility and defensive security validation. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Command-page touch target alignment (2026-12-14)

**Development HEAD before this checkpoint update:** `ba28942bc4ae6a858560ff170c4dc2e5b590247e`.
**Latest source-code HEAD:** `34d32f9028a345e6515c115112abea2acc63b5c3`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `f392d06658eccf4cc2fbfb2434c10fad9b9fe79f`.

### Completed in this slice
- Raised mobile buttons in `workspace-command-page.css` and `financial-command-page.css` from 2.65rem (42.4px) to 2.75rem (44px).
- Raised financial header navigation links and finance prerequisite links from 2.45rem / 2.55rem to the shared 2.75rem (44px) minimum.
- Kept the shared CSS token surfaces and existing responsive layout behavior intact.
- Updated `TASKS.md` and `STATUS.md` to record the touch-target alignment and pending verification.

### Files changed since the previous implementation checkpoint
- `resources/css/workspace-command-page.css`
- `resources/css/financial-command-page.css`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source review confirms the three undersized control declarations now resolve to 44px. No test/build/browser/accessibility/security checks were run by this session; those remain deferred until implementation is complete.
- GitHub Actions automatically triggered during the commit stream. At last poll, source HEAD `34d32f9028a345e6515c115112abea2acc63b5c3` had Settings Browser pending, Tests queued, Security Audit and Workspace Browser in progress. These are not final exact-HEAD results.

### Next action
Continue the systematic HIG review of shared command-page components and page-family exceptions, especially status, alert, filter, pagination, table and responsive interaction surfaces. Preserve route/permission/API/business behavior. Run the consolidated tests and defensive security review only after design/development is complete. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Shared Toggle and command-page touch geometry (2026-12-14)

**Development HEAD before this checkpoint update:** `6ea29f0247f9e05a13d3400bce994adea639f4b1`.
**Latest source-code HEAD:** `a42bc9065c07d83e32248a280e9cfd0e8f3f02f9`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `ba28942bc4ae6a858560ff170c4dc2e5b590247e`.

### Completed in this slice
- Raised the shared standalone Toggle and ToggleGroup base minimum height from 40px to 44px in `resources/css/app-ui-system.css`. The ToggleGroup-specific rule already had 44px; the base rule now aligns both primitives.
- Previous command-page slice raised workspace/finance mobile buttons, finance header navigation links and finance prerequisite links to 44px.
- Updated HIG task/status documentation. No control values, state handling, callbacks, routes or business logic changed.

### Files changed since the previous implementation checkpoint
- `resources/css/workspace-command-page.css`
- `resources/css/financial-command-page.css`
- `resources/css/app-ui-system.css`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source review confirms the targeted touch controls now use 44px minimum geometry.
- No local build, lint, type-check, tests, browser checks, keyboard/screen-reader review or security review were run by this session; those remain deferred until implementation is complete.
- GitHub Actions automatically triggered on source HEAD `a42bc9065c07d83e32248a280e9cfd0e8f3f02f9`: Tests pending, Security Audit and Workspace Browser in progress, Settings Browser pending at last poll. These are not final exact-HEAD validation results.

### Next action
Continue the systematic review of shared controls and page-family exceptions. Audit remaining status/alert, filter, pagination, table and responsive interaction surfaces against the same token and 44px geometry; then continue visual redesign and route/props mapping. Run the consolidated tests and defensive security review only after design/development is complete. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Workspace member status contrast correction (2026-12-14)

**Development HEAD before this checkpoint update:** `e855f1183506ea519ce26850706accfbe92850b1`.
**Latest source-code HEAD:** `e1b8ae54c63ad95da7d3ea5162f88e17f071f502`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `6ea29f0247f9e05a13d3400bce994adea639f4b1`.

### Completed in this slice
- Fixed the workspace members header live-status text color in `workspace-command-page.css`: replaced a hard-coded pale-on-dark color inherited from the retired green hero with `var(--lenya-color-content-secondary)` for the neutral light/dark surface.
- Updated the HIG task/status documents. No member state, live-region, role or permission behavior changed.

### Files changed since the previous implementation checkpoint
- `resources/css/app-ui-system.css`
- `resources/css/workspace-command-page.css`
- `resources/css/financial-command-page.css`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source review found and corrected the remaining high-specificity legacy color override on the neutral workspace member header.
- No local build, lint, type-check, tests, browser checks, contrast measurements, keyboard/screen-reader review or security review were run by this session; those remain deferred until implementation is complete.
- GitHub Actions automatically triggered on source HEAD `e1b8ae54c63ad95da7d3ea5162f88e17f071f502`: Security Audit in progress; Tests, Settings Browser and Workspace Browser pending at last poll. These are not final exact-HEAD validation results.

### Next action
Continue the static design-system audit of shared status/alert, filter, pagination, table and responsive interaction surfaces. Measure and resolve remaining hard-coded colors or undersized targets without changing product behavior. Then complete page-family redesign and route/props mapping before final tests and defensive security review. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Branch pagination control refinement (2026-12-14)

**Development HEAD before this checkpoint update:** `66f016982c700f6a6d048009ebc8cffbf54e8de7`.
**Latest source-code HEAD:** `956defe02d05355831d3d7b8c63ff8f51cd28e1a`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `e855f1183506ea519ce26850706accfbe92850b1`.

### Completed in this slice
- Added semantic styling for `.workspace-branches-pagination` links in `app-ui-system.css`: inline-flex alignment, 44px minimum height, token-based border/radius/text colors, and interactive hover state.
- Preserved the existing previous/next Inertia URLs and `preserveScroll` behavior.
- Updated HIG task/status documentation.

### Files changed since the previous implementation checkpoint
- `resources/css/app-ui-system.css`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source review confirms branch pagination links now meet the 44px target and use semantic token colors.
- No local build, lint, type-check, tests, browser checks, contrast measurements, keyboard/screen-reader review or security review were run by this session; those remain deferred until implementation is complete.
- GitHub Actions automatically triggered on source HEAD `956defe02d05355831d3d7b8c63ff8f51cd28e1a`: Workspace Browser and Security Audit in progress; Tests and Settings Browser pending at last poll. These are not final exact-HEAD validation results.

### Next action
Continue the systematic HIG review of shared status/alert, filter, pagination, table and responsive interaction surfaces, then continue page-family redesign and route/props mapping. Preserve all server behavior. Run the consolidated tests and defensive security review only after design/development is complete. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Shared Checkbox hit-area refinement (2026-12-14)

**Development HEAD before this checkpoint update:** `cdd273a8e988b3ac79ed3698ad17a7cf63e60faf`.
**Latest source-code HEAD:** `f1254242958d6f37cd38d2e23654c7f682fb74a4`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `66f016982c700f6a6d048009ebc8cffbf54e8de7`.

### Completed in this slice
- Expanded the shared Radix Checkbox root to a 44px square interactive hit target while keeping its visual checkbox at 18px, centered through a pseudo-element.
- Applied semantic border/surface/interactive tokens for unchecked, checked and indeterminate visuals; the check mark uses the canvas token to remain theme-aware.
- Retained existing Radix checked/disabled/invalid/focus semantics and did not change form state or callbacks.
- Static CSS validation: balanced brace count (0 difference) and verified the final checkbox selector block after edits.
- Updated HIG task/status documentation; form-row alignment and keyboard/screen-reader verification remain pending.

### Files changed since the previous implementation checkpoint
- `resources/css/app-ui-system.css`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source/CSS review only; no local build, lint, type-check, tests, browser checks, keyboard/screen-reader review or security review were run by this session.
- GitHub Actions automatically triggered on source HEAD `f1254242958d6f37cd38d2e23654c7f682fb74a4`: Workspace Browser and Security Audit in progress; Tests and Settings Browser pending at last poll. These are not final exact-HEAD validation results.

### Next action
Continue the shared UI primitive review (radio, switch, segmented controls, date/calendar, select, dialogs/sheets and alerts), then review page-family surfaces and route/props mapping. Verify component layout impacts before acceptance. Run consolidated tests and defensive security review only after design/development is complete. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Workspace lifecycle confirmation dialogs (2026-12-14)

**Development HEAD before this checkpoint update:** `e4f0339959d123faf6fef6406da2af83aea68aca`.
**Latest source-code HEAD:** `a5ccb2bc72612d2fbccc228e05556d0da0faea7d`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `cdd273a8e988b3ac79ed3698ad17a7cf63e60faf`.

### Completed in this slice
- Replaced the browser-native restore confirmation in `WorkspaceCard.tsx` with the shared Dialog, DialogTitle and DialogDescription primitives.
- Replaced the browser-native archive confirmation in `workspaces/settings/edit.tsx` with the same shared Dialog primitives.
- Preserved permission guards, endpoint paths, request payloads, preserve-scroll behavior, pending state, and the original warning that archived data is retained. Opening or dismissing either dialog does not send a mutation request.
- Static source review confirms neither component retains `window.confirm` and both dialogs provide accessible title/description structure.
- Updated HIG task/status documentation; focus management, Escape, keyboard and screen-reader behavior remain pending browser QA.

### Files changed since the previous implementation checkpoint
- `resources/css/app-ui-system.css`
- `resources/js/components/workspaces/core/WorkspaceCard.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static source inspection only. No local build, lint, type-check, tests, browser checks, keyboard/screen-reader review or security review were run by this session.
- GitHub Actions automatically triggered on source HEAD `a5ccb2bc72612d2fbccc228e05556d0da0faea7d`: Security Audit and Tests in progress at last poll; Workspace Browser from the immediately preceding source commit was still in progress. These are not final exact-HEAD validation results.

### Next action
Continue replacing remaining browser-native confirmations and reviewing shared dialogs/alerts where this improves consistency without changing mutation semantics. Then continue the visual/page-family pass and route/props mapping. Run the consolidated tests and defensive security review only after design/development is complete. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Checkbox invalid-state visibility (2026-12-14)

**Development HEAD before this checkpoint update:** `6b072dc370e074c722874bd8d6bd6b50538d1c62`.
**Latest source-code HEAD:** `fa1033534dfb1fe56c7dbc4970774784703647f3`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Previous checkpoint implementation HEAD:** `e4f0339959d123faf6fef6406da2af83aea68aca`.

### Completed in this slice
- Added visible semantic danger-token styling to the shared Checkbox pseudo-element for `aria-invalid=true`, including checked and indeterminate states. This ensures invalid state remains visible after the visual box was moved from the native root border to the centered pseudo-element.
- Preserved Radix root focus/disabled behavior, `aria-invalid` semantics, form values and callbacks.
- Updated HIG task/status documentation.

### Files changed since the previous implementation checkpoint
- `resources/css/app-ui-system.css`
- `resources/js/components/workspaces/core/WorkspaceCard.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status
- Static CSS/source review only. No local build, lint, type-check, tests, browser checks, contrast measurements, keyboard/screen-reader review or security review were run by this session.
- GitHub Actions automatically triggered on source HEAD `fa1033534dfb1fe56c7dbc4970774784703647f3`: Security Audit in progress; Tests, Workspace Browser and Settings Browser pending at last poll. These are not final exact-HEAD validation results.

### Next action
Continue shared component/page-family review. Audit native radio/checkbox hit areas and remaining confirmation flows, then finish the responsive, RTL, Light/Dark, keyboard and screen-reader implementation pass before final consolidated tests and defensive security review. Keep `main` unchanged; no merge or PR.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — Final validation results and blockers (2026-12-15)

**Latest source-code HEAD:** `534582349f133d37256064641fe6e1451f9dad84` on `development`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Final validation workflow:** [run 49425104214](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49425104214) — completed with **failure**.
**Security audit:** [run 49425104200](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49425104200) — **success**.

### Changes since the previous checkpoint
- `resources/css/app.css`: darkened the light-theme muted foreground token to improve WCAG AA contrast.
- `resources/css/app-ui-system.css`: strengthened the workspace destructive-warning text contrast by mixing the danger token with the content token.
- `resources/js/components/app-header.tsx`:
  - removed an unused `index` map parameter which failed the static lint gate;
  - attempted Oxfmt normalization in two commits, including the single-argument map callback style.
- Source commits in this slice: `83c19c996282fe0ed18812c765d4b73765ca3dd8`, `3af8507897ee317360bb775f864b4e2a44698652`, `f66805b46d83beae609ffe7262315b8525c1f0fb`, `cf80b5a48dbe137fbe7f886211e9251349319000`, `534582349f133d37256064641fe6e1451f9dad84`.

### Final CI results on HEAD `534582349f`
- **Passed:** full SQLite PHPUnit suite.
- **Passed:** SQLite purchase-receipt integrity tests.
- **Passed:** SQLite workflow regression tests.
- **Passed:** migration rollback/reapply verification.
- **Passed:** real Qwen3.5 Persian generation and function-call tests.
- **Passed:** real Persian Piper + Faster-Whisper round-trip test.
- **Passed:** dependency/security audit.
- **Failed:** static quality gate. `vp check --no-fmt` passed with no lint warnings/errors, but `npm run format:check:changed` still reports Oxfmt formatting issues in `resources/js/components/app-header.tsx`. Because this gate failed, OpenAPI lint, frontend contract tests, frontend build and the separate SQLite loyalty regression job were skipped.
- **Failed:** Assistant 4 browser/axe job. The first subtest, “clearly discloses externally approved API processing”, timed out waiting for the composer label `پیام خود را بنویسید`; diagnostic reported `composerCount: 0` on `/ai`. The remaining visible browser/axe subtests passed, including the axe scan, but the job as a whole failed.

### Remaining work / next action
1. Run the exact Oxfmt 0.76 formatter against `resources/js/components/app-header.tsx`, inspect its diff, apply only the formatter output and rerun `format:check:changed`.
2. Diagnose why the approved-external-processing Assistant 4 fixture renders no composer. Inspect the runtime/rendered page and test preconditions; fix the root cause without weakening the assertion or bypassing accessibility checks.
3. Rerun the full CI workflow on the resulting development HEAD. Confirm OpenAPI lint, frontend contracts, production build and remaining regression jobs now execute and pass.
4. Only after all required gates pass, prepare the local-run instructions/package. Current branch is **not yet validated for local handoff**; do not describe it as a tested release.

**Governance:** development only; `main` unchanged; no merge/PR; no force push/reset; no production mutation or public release.


## Resume checkpoint — CI revalidation and local handoff (2026-12-15)

**Development HEAD at checkpoint:** `09880de0e560eaefda0967db51b84a195b82a3df`.
**main HEAD rechecked:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` (unchanged).
**Current full test run:** [49437965790](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437965790) — in progress on the exact development HEAD above.
**Related run:** [operations-mysql 49437896949](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437896949) — in progress on `660e5a2`.
**Security audit:** [49437896974](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437896974) — success on `660e5a2`.
**Formatter:** [ai-context-panel-format 49437896948](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437896948) — success on `660e5a2`; its formatter commit is `09880de0e560eaefda0967db51b84a195b82a3df`.

### Completed since the prior checkpoint
- Normalized the affected `app-header.tsx` formatting and added it to the existing pinned Oxfmt formatter workflow.
- Stabilized Assistant4 browser setup by explicitly selecting text mode before checking the composer; retained the real composer/accessibility assertion and added mode diagnostics.
- Assistant4 browser/axe and real Laravel-backed AI browser workflows passed on the preceding run.
- Fixed the dashboard frontend contract regression: the test had expected an outdated one-line object expression, while the component correctly used a wrapped multi-line expression. The test now asserts the current predicate semantics. The subsequent formatter workflow applied Oxfmt to the changed test file.
- Prior exact results from the preceding cycle: full SQLite suite, OpenAPI lint, static checks and other regression groups passed; the frontend contract test failed on the stale dashboard assertion. That failure is addressed in the current HEAD but awaits the new full run.
- MySQL 8.4 full Laravel suite and migration rollback/reapply passed on an earlier source commit; the latest MySQL run above is still active.

### Current changed source / workflow commits
- `660e5a2dacd4b3d68854ff5549b48c579d733d1d`: dashboard contract assertion update.
- `09880de0e560eaefda0967db51b84a195b82a3df`: formatter-generated normalization of the dashboard test file.
- Earlier in this validation slice: Assistant4 text-mode precondition/diagnostics and workflow scope updates, all on `development`.

### Remaining validation and local handoff
1. Poll run `49437965790` until complete. If it fails, inspect the first failing step and fix the source/test root cause without weakening assertions.
2. Poll `49437896949` until MySQL migration and full-suite checks complete.
3. Re-run security audit against the final exact HEAD if the final HEAD changes after the last successful audit.
4. Confirm the final exact HEAD has successful static checks, OpenAPI lint, frontend contracts, production build, SQLite loyalty regression, Assistant4 browser/axe, Qwen/Persian voice checks, MySQL suite and security audit.
5. Update this checkpoint with final exact SHA and actual results. Only then mark the branch ready for local checkout. Do not merge or modify main.
6. Local target is Windows/WAMP. Existing guide: `docs/ai-execution/WAMP-LOCAL-AI-SETUP.md`; setup script: `scripts/setup-wamp-ai.ps1`. The script preserves existing `.env` and database settings, does not reset/migrate the database, and can skip optional Voice via `-SkipVoice`. Local AI requires Ollama/model installation; Voice dependencies/models are optional and downloaded separately. Do not include secrets or model weights in Git.

**Governance:** development only; main untouched; no merge/PR; no force push/reset; no production mutation or public release.


## تحویل محلی — نتایج نهایی اعتبارسنجی (2026-12-15)

این بخش، وضعیت «در حال اجرا»ی مندرج در بخش پیشین را به‌روزرسانی می‌کند. هیچ تغییری روی `main` انجام نشده است.

- **HEAD شاخه development هنگام ثبت این اصلاحیهٔ مستندات:** `792e5bfad84513b227955a7d648a15be10f0548a`؛ commitهای بعدی این اصلاحیه نیز فقط مستندات را تغییر می‌دهند.
- **آخرین کد منبع تأییدشده با مجموعهٔ کامل تست‌های اصلی:** `09880de0e560eaefda0967db51b84a195b82a3df`.
- **تست اصلی:** [run 49437965790](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437965790) روی SHA بالا، completed/success. همهٔ مراحل job کیفیت موفق شدند: full SQLite PHPUnit، purchase receipt integrity، workflow regression، migration rollback/reapply، Wayfinder، static quality، OpenAPI contract lint، frontend contract tests، frontend production build و SQLite loyalty regression.
- jobهای مستقل format/format-commit، live voice، live Qwen، Assistant4 browser و gated staging load در همین run به‌صورت skipped بودند و success محسوب نشده‌اند.
- **MySQL 8.4:** [run 49437896949](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437896949) روی `660e5a2dacd4b3d68854ff5549b48c579d733d1d`، completed/success؛ initialize، migrations، complete Laravel suite و rollback/reapply همگی موفق.
- **Security audit:** [run 49437896974](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49437896974) روی همان `660e5a2`، completed/success. مقایسهٔ Git نشان داد تنها تغییر از `660e5a2` تا `09880de`، قالب‌بندی فایل تست `tests/Frontend/CoreWorkspace/core-workspace.test.mjs` (+6/-2) بوده؛ فایل برنامه و dependency manifestها تغییر نکرده‌اند.
- Commit `0d6564b` پس از کد آزموده‌شده فقط `docs/DEVELOPMENT_CHECKPOINT.md` را تغییر داده است. Commitهای مستندسازی تحویل نیز فایل‌های docs را تغییر می‌دهند، نه source/runtime.
- مسیر اجرای محلی و دستورهای clone/update امن در `docs/LOCAL-DEVELOPMENT-HANDOFF.md` اضافه شد. راهنمای Windows/WAMP و setup script موجود نیز حفظ شده‌اند.
- این محیط به شبکهٔ GitHub از shell محلی دسترسی نداشت؛ بنابراین clone/build در دستگاه Windows کاربر اجرا نشد. آماده‌سازی محلی به معنی ادعای تست روی لپ‌تاپ کاربر نیست.

### وضعیت تحویل

- **آماده برای checkout روی سیستم محلی و شروع بازبینی UI.**
- این وضعیت به معنی تکمیل پذیرش ۱۳۱ صفحه/۸۶ کامپوننت نیست؛ طبق inventory فعلی، پذیرش بصری سراسری هنوز باز است. پس از تست مالک، ایرادها بر اساس شواهد مرورگر روی همین `development` اصلاح می‌شوند.
- `main` بدون تغییر؛ هیچ Merge یا PR انجام نشده؛ هیچ Force Push، reset مخرب، حذف branch یا انتشار production انجام نشده است.

**اقدام بعدی:** مالک، نسخهٔ `development` را طبق `docs/LOCAL-DEVELOPMENT-HANDOFF.md` روی WAMP دریافت و روی دیتابیس محلی جداگانه اجرا کند؛ سپس یافته‌های بازبینی را ثبت کند تا توسعهٔ UI از همان نقطه ادامه یابد.


## Dashboard premium iOS-inspired — پیاده‌سازی و اعتبارسنجی (2026-12-15)

**شاخه:** `development`
**آخرین HEAD هنگام ثبت checkpoint:** `601f055e0997125d01ca33677d5da96918f5037e`
**آخرین commit پیاده‌سازی:** `b996706d9983dfe19877ea4298b757e6e87617a6`
**Commit بعدی formatter:** `601f055e0997125d01ca33677d5da96918f5037e` — فقط قالب‌بندی `tests/Frontend/DesignSystem/lenya-design-system.test.mjs` را تغییر داده است (۸ اضافه / ۳ حذف)؛ کد Dashboard و CSS را تغییر نداده است.
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### تغییرات Dashboard
- Hero به ترکیب responsive دو ستونه تبدیل شد: پیام/اقدام اصلی و کارت «نمای کلی حساب».
- کارت خلاصه، تعداد فضای کاری، تعداد کسب‌وکارها، مجموع شعب، فضای انتخاب‌شده و نام پلن را از props واقعی tenancy می‌خواند؛ نمودار یا دادهٔ ساختگی اضافه نشده است.
- چهار Stat tile با toneهای معنایی، radius/spacing هماهنگ و الگوی iOS-inspired ارتقا یافت.
- toolbar جست‌وجو، فیلترهای segmented و کارت‌های فضاها بازپیرایی شدند.
- در عرض‌های کوچک Hero تک‌ستونه می‌شود؛ reduced motion حفظ شده است.
- هیچ route، endpoint، role/capability، tenant/workspace switching، دادهٔ سرور، فرم یا mutation تغییر نکرده است.
- Liquid Glass یا blur به محتوای آماری اضافه نشده؛ Hero و کارت حساب سطوح solid/خوانا دارند. مرجع رسمی: Apple HIG Materials و Layout.

### فایل‌های تغییرکرده
- `resources/js/pages/dashboard.tsx`
- `resources/css/dashboard-experience.css`
- `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`
- `docs/design-system/apple-hig/TASKS.md`
- `docs/design-system/apple-hig/STATUS.md`

### شواهد CI روی تغییر Dashboard
- Formatter run `49444089665`: success. Commit خودکار formatter فقط فایل تست Design System را در `601f055` مرتب کرد.
- Security audit run `49444089683` روی `b996706`: success.
- Full tests run `49444089603` روی `b996706`: هنگام commit formatter اجرای قدیمی در وضعیت cancelled/in-progress بود؛ job quality هنوز نتیجهٔ نهایی نداشت.
- Full tests جدید `49444155821` روی `601f055`: در آخرین بررسی pending و هنوز jobها شروع نشده بودند.
- MySQL run [49444089606](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089606) روی `b996706`: migration در MySQL 8.4 موفق؛ complete Laravel suite در آخرین poll هنوز `in_progress` بود.
- Dashboard Playwright run [49444089645](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089645) روی `b996706`: **completed/success**؛ setup، migration SQLite، Wayfinder، Vite fixture server و Playwright dashboard/pricing/accessibility همگی موفق.
- Settings browser run [49444089660](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089660): setup و format fixture و آماده‌سازی Vite موفق؛ Playwright responsive/RTL/accessibility هنوز `in_progress` و QA مکمل است.
- تست‌های CI، screenshots، responsive RTL/LTR، Light/Dark، keyboard و screen-reader هنوز نهایی/تأیید نشده‌اند.

### ادامه دقیق کار
1. وضعیت runهای `49444155821`، `49444089606`، `49444089645` و `49444089660` را روی exact SHA بررسی کن.
2. در صورت شکست frontend contract، type-check یا build، log همان job را بخوان و فقط علت واقعی را در `development` اصلاح کن.
3. اگر Playwright dashboard موفق شد screenshots و axe نتیجه را بررسی و در STATUS ثبت کن؛ در صورت شکست viewport/layout/contrast، علت را اصلاح و دوباره اجرا کن.
4. روی لپ‌تاپ مالک: `git pull --ff-only origin development`، سپس `npm run build` و refresh صفحهٔ `/dashboard`. این محیط به localhost لپ‌تاپ دسترسی ندارد.
5. Dashboard تا دریافت شواهد مرورگر واقعی و تأیید مالک، `partial` باقی بماند.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون Merge/PR؛ بدون force push/reset مخرب؛ هیچ commit روی شاخهٔ main انجام نشود.


### تکمیل QA مرورگر Dashboard
- در آخرین بازبینی، job `Workspace dashboard and pricing Playwright QA` در run `49444089645` با وضعیت `completed/success` تمام شد.
- این نتیجه تأیید می‌کند fixture با Laravel/SQLite و Vite ساخته شد و تست‌های مرورگر Dashboard/Pricing/Accessibility موفق بوده‌اند.
- این موفقیت پذیرش دستی مالک در `127.0.0.1:8000`، تست روی دستگاه WAMP، بررسی همه صفحات/تم‌ها، یا پایان مأموریت کل ۱۳۱ صفحه نیست.

**HEAD زمان ثبت این update:** `377e9c40be7c204f78e003f92327b1c1d75b8d20`; **main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` و unchanged.


## Dashboard premium iOS-inspired — قالب‌بندی نهایی و CI (2026-12-15)

**HEAD کد/شاخه development هنگام ثبت این بخش:** `2615bab3ec08feaac1a8008b790dc096cf44dbb7`
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.
**Commit پیاده‌سازی:** `b996706d9983dfe19877ea4298b757e6e87617a6`.
**Commit workflow formatter:** `a0257fe916a3505570548da09b49880a801c20e9` — فقط workflow را برای فرمت همین دو فایل Dashboard و اجرای CI گسترش داد.
**Commit Oxfmt:** `2615bab3ec08feaac1a8008b790dc096cf44dbb7` — Oxfmt رسمی پروژه CSS و TSX داشبورد را قالب‌بندی کرد؛ منطق/رفتار تغییر نکرد.

### CI نهایی تا این لحظه
- Formatter run [49444762950](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444762950): **completed/success**؛ npm ci، اجرای Oxfmt و commit formatting روی development موفق.
- Full test run [49444869264](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444869264) روی exact SHA `2615bab`: **in_progress** در آخرین poll. Setup PHP/Node، Composer، Laravel environment و validation tooling با موفقیت عبور کرده؛ ادامهٔ PHPUnit، static checks، OpenAPI، frontend contracts و build در صف job هستند.
- MySQL run [49444089606](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089606) روی `b996706`: **completed/success**؛ MySQL 8.4 migrations، complete Laravel suite و migration rollback/reapply موفق.
- Dashboard browser run [49444089645](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089645) روی `b996706`: **completed/success**؛ Playwright Dashboard/Pricing و accessibility موفق.
- Settings browser run [49444089660](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089660) روی `b996706`: **completed/success**؛ Settings RTL، responsive و accessibility موفق.
- Security audit run [49444089683](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49444089683) روی `b996706`: **completed/success**.
- Test runهای `49444089603` و `49444155821` به علت commitهای formatter لغو شدند و نباید success تلقی شوند؛ اجرای جاری `49444869264` جایگزین آن‌هاست.
- jobهای مستقل Qwen/Piper/Assistant4 و gated AI load که در اجرای جاری skipped هستند، موفق محسوب نمی‌شوند.

### وضعیت دقیق Dashboard
- Hero دو ستونهٔ responsive، کارت نمای کلی حساب مبتنی بر دادهٔ واقعی tenancy، چهار Stat tile tone-coded، نوار فیلتر segmented و toolbar مرتب‌تر پیاده شد.
- منطق و routeها/permissionها/tenant selection/form payloadها/server data untouched ماندند.
- Liquid Glass/blur به کارت‌های محتوایی اضافه نشد؛ سطوح داده solid/خوانا هستند.
- Playwright/axe dashboard موفق است؛ Settings browser نیز موفق است.
- پذیرش دستی مالک در Windows/WAMP و بررسی واقعی در `127.0.0.1:8000/dashboard` هنوز انجام نشده است. من به localhost دستگاه مالک دسترسی ندارم.
- وضعیت Dashboard همچنان `partial` است تا تأیید مالک و بررسی دستی Light/Dark و اندازه‌های نمایشگر انجام شود؛ این به معنی تکمیل همهٔ ۱۳۱ صفحه نیست.

### اقدام بعدی
1. اجرای `49444869264` را تا پایان کامل پیگیری کن؛ اگر static quality/OpenAPI/frontend contracts/build شکست خورد، log همان step را بخوان و علت واقعی را روی development اصلاح کن.
2. مطمئن شو تغییرات formatter روی exact SHA `2615bab` در تست contracts و build تأیید می‌شوند.
3. مالک روی لپ‌تاپ از `git pull --ff-only origin development` استفاده کند، سپس `npm ci` (در صورت نصب‌نشدن dependencyها)، `npm run build` و صفحهٔ Dashboard را refresh کند.
4. نتایج بصری/تعامل واقعی مالک را ثبت و ایرادهای باقیمانده را روی همین development رفع کن.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ هیچ PR یا Merge؛ بدون force push/reset مخرب؛ بدون انتشار production.


## Dashboard premium iOS-inspired — footer و قراردادهای موجود (2026-12-15)

**HEAD کد/شاخه development:** `59dfdd96a940652fdc2e99e818f734633d0de0f0`
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.
**زنجیرهٔ مهم:** `b996706` پیاده‌سازی Hero/metrics؛ `a0257fe` گسترش workflow formatter؛ `2615bab` Oxfmt TSX/CSS؛ `09ba17e` کنتراست فیلترهای selected در Light/Dark؛ `ec10424` بازگرداندن footer زمینه حساب؛ `59dfdd9` Oxfmt نهایی footer و TSX/CSS.

### علت شکست و اصلاح
- Full test run روی `2615bab` تمام PHPUnit SQLite، purchase integrity، workflow regression، migration rollback/reapply، static quality و OpenAPI lint را با موفقیت گذراند؛ frontend contracts با assertion مشخص شکست خورد: `Dashboard is missing dashboard-hero-footer`.
- علت: برش قبلی Hero، footer موجود در قرارداد workspace را حذف کرده بود؛ این یک regression واقعی در قرارداد UI بود، نه مشکل مجوز/endpoint/backend.
- footer سه‌قسمتی دوباره اضافه شد: فضای حساب، فضای کاری فعال و پلن جاری. دو ردیف تکراری از کارت آمار حذف شدند و آمار عددی در کارت باقی ماند.
- test contract جدید برای footer اضافه شد؛ تست قدیمی CoreWorkspace حفظ شده و ضعیف نشده است.
- فیلتر selected در تم تاریک هم از متن سفید روی زمینه آبی روشن به متن interactive روی interactive-soft تبدیل شد؛ تست قراردادی این توکن‌ها را بررسی می‌کند.

### وضعیت اجرای نسخه فعلی
- Formatter run [49445437268](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437268) روی `ec10424`: **completed/success**؛ Oxfmt روی فایل‌های تغییرکرده موفق و commit قالب‌بندی فقط فاصله‌ها/line wrapping را اصلاح کرد.
- Full tests [49445514031](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445514031) روی exact SHA `59dfdd96a940652fdc2e99e818f734633d0de0f0`: در آخرین poll **pending** بود؛ پس از اتمام run قدیمی `49445247420` اجرا می‌شود.
- Run قدیمی [49445247420](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445247420) روی `141cc27`: full SQLite PHPUnit و migration checks و static quality و OpenAPI از stepهای خود عبور کردند؛ frontend contract قدیمی به دلیل footer حذف‌شده fail کرد. در نسخهٔ فعلی footer برگشته و run جدید باید آن را تأیید کند.
- Dashboard Playwright run [49445437225](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437225) روی `ec10424`: setup موفق، browser dependency setup و Playwright در جریان در آخرین poll.
- Settings browser run [49445437191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437191) روی `ec10424`: در جریان در آخرین poll.
- MySQL run [49445437185](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437185) روی `ec10424`: در حال اجرای MySQL 8.4 migration/suite.
- Security audit [49445437435](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437435) روی `ec10424`: success.
- اجرای پیشین dashboard/pricing Playwright در `49444089645` و Settings browser در `49444089660` موفق بودند، اما پیش از footer correction بودند.

### فایل‌های کد/تست مرتبط
- `resources/js/pages/dashboard.tsx`
- `resources/css/dashboard-experience.css`
- `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`
- formatter workflow `.github/workflows/ai-context-panel-format.yml`

### اقدام بعدی
1. اجرای `49445514031` را تا پایان پیگیری کن؛ به‌ویژه تست‌های frontend contracts، production build و loyalty regression.
2. منتظر نتیجهٔ browser و MySQL روی برش footerدار بمان؛ اگر fail شد، از همان log و screenshot نتیجه را بررسی و علت واقعی را اصلاح کن.
3. از دستگاه مالک هنوز `127.0.0.1:8000/dashboard` را نمی‌توانم بررسی کنم؛ مالک باید `git pull --ff-only origin development` و سپس `npm run build` را اجرا کند و Dashboard را در مرورگر تأیید کند.
4. Dashboard تا پذیرش دستی مالک و بررسی Light/Dark و اندازه‌های نمایشگر partial می‌ماند.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون merge/PR؛ بدون force push/reset مخرب؛ بدون انتشار production.


## آخرین وضعیت CI و مرورگر Dashboard — footer-restored (2026-12-15)

**development HEAD هنگام ثبت:** `75615ccfdac866f05d451bc11766eee7746f5cfb`
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — unchanged.
**آخرین source code SHA:** `59dfdd96a940652fdc2e99e818f734633d0de0f0`; HEAD جاری فقط checkpoint docs را بعد از آن به‌روز کرده است.

### نتایج تأییدشده
- Dashboard/Workspace/Pricing/Accessibility Playwright: [run 49445437225](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437225) روی `ec104249`: **completed/success**؛ setup، migration SQLite، Wayfinder، نصب وابستگی‌ها، Vite fixture server و Playwright کامل شدند.
- Settings RTL/responsive/accessibility Playwright: [run 49445437191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437191) روی `ec104249`: **completed/success**؛ شامل اجرای responsive/accessibility و upload screenshots.
- Formatter: [run 49445437268](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437268) روی `ec104249`: **completed/success**؛ Oxfmt روی footer-restored TSX/CSS موفق شد و commit `59dfdd9` فقط قالب‌بندی همان دو فایل را انجام داد.
- Security audit: [run 49445437435](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437435) روی `ec104249`: **completed/success**.

### تست‌های هنوز باز
- Full SQLite run [49445514031](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445514031) روی exact source `59dfdd9`: در آخرین poll in progress؛ PHPUnit کامل SQLite در حال اجرا بود، سپس purchase integrity، workflow regression، migration rollback/reapply، static quality، OpenAPI، frontend contract tests، production build و loyalty regression اجرا خواهند شد.
- MySQL 8.4 run [49445437185](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437185) روی `ec10424`: migration موفق؛ complete Laravel suite در حال اجرا بود و نتیجهٔ نهایی هنوز ثبت نشده بود.
- تست‌های live Qwen/Piper و assistant4 که skipped هستند success محسوب نمی‌شوند.
- Build production روی exact source `59dfdd9` هنوز به مرحلهٔ خود در job اصلی نرسیده است؛ تا نتیجه نیامده سبز اعلام نشود.

### وضعیت کاربر/سیستم محلی
- این محیط نمی‌تواند به `127.0.0.1:8000` روی لپ‌تاپ مالک دسترسی داشته باشد؛ build یا بازبینی در WAMP کاربر ادعا نشده است.
- برای دریافت نسخهٔ جدید باید مالک در مسیر پروژه، روی شاخه development و working tree تمیز، `git pull --ff-only origin development` اجرا کند و سپس frontend build را اجرا کند.
- Node مورد استفاده CI نسخهٔ 22 است؛ Node 24 دستگاه مالک ممکن است کار کند، اما برای parity بهتر Node 22 ترجیح دارد.
- Dashboard هنوز partial است تا build نهایی، مرور دستی مالک، Light/Dark و اندازه‌های display تأیید شوند.

**اقدام بعدی:** اجرای `49445514031` و `49445437185` را تا پایان بررسی کن؛ در صورت failure log همان step را بخوان، سپس Checkpoint را با نتیجهٔ نهایی exact-SHA به‌روز کن. فقط development؛ main دست‌نخورده، بدون PR/merge.


## نتیجهٔ اصلی frontend CI و production build — Dashboard premium (2026-12-15)

**کد منبع آزموده‌شده:** `59dfdd96a940652fdc2e99e818f734633d0de0f0`
**HEAD توسعه هنگام ثبت:** `2be188ae8fed965d963aead54d68c8f1b0cfe142` — این HEAD فقط Checkpoint مستندات را بعد از source SHA آزموده‌شده تغییر داده.
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### مراحل موفق روی exact source SHA
Full tests [49445514031](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445514031):
- Full SQLite PHPUnit: success.
- SQLite purchase receipt integrity: success.
- SQLite workflow regression: success.
- SQLite migrations rollback/reapply: success.
- PHP/Node setup و Composer install: success.
- Frontend dependencies و Wayfinder definitions: success.
- Static quality: success.
- Public OpenAPI contract lint: success.
- Frontend contract tests: success — footer contract restoration، live tenancy metrics، selected-filter token/contrast assertions شامل هستند.
- Frontend production build: success.
- SQLite loyalty regression: در آخرین poll هنوز in_progress بود؛ به‌محض تکمیل نتیجهٔ کل run را recheck کن. skipped jobهای live Qwen/Piper و assistant4 یا staging load، successful محسوب نمی‌شوند.

### شواهد مستقل مکمل
- MySQL 8.4 run [49445437185](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437185) روی `ec10424`: **completed/success**؛ migrations، complete Laravel suite و rollback/reapply موفق.
- Dashboard/Workspace/Pricing/Accessibility Playwright [49445437225](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437225) روی `ec10424`: **completed/success**.
- Settings RTL/responsive/accessibility Playwright [49445437191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437191) روی `ec10424`: **completed/success**.
- Security audit [49445437435](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437435) روی `ec10424`: **completed/success**.
- Formatter [49445437268](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437268) روی `ec10424`: **completed/success**؛ commit `59dfdd9` فایل‌های Dashboard TSX/CSS را فقط format کرد.

### وضعیت دقیق تحویل
- Dashboard از نظر کد، قراردادهای frontend، static quality، OpenAPI و production build تأیید شده است.
- Browser QA روی همان footer-restored UI پیش از format-only commit موفق شد.
- تنها step باز در suite اصلی، SQLite loyalty regression است؛ باید تا complete شدن بررسی شود.
- روی لپ‌تاپ مالک build یا مرور دستی `127.0.0.1:8000/dashboard` انجام نشده؛ من به localhost دستگاه او دسترسی ندارم.
- پذیرش بصری دستی در دستگاه مالک، Light/Dark، viewportهای موبایل/تبلت/دسکتاپ و تأیید نهایی مالک همچنان لازم است. Dashboard در STATUS برابر partial می‌ماند تا این بازبینی واقعی انجام شود.

### اقدام بعدی
1. اجرای `49445514031` را تا پایان loyalty regression پیگیری و نتیجهٔ نهایی run را همین‌جا ثبت کن.
2. مالک در لپ‌تاپ از شاخهٔ development به‌روز شود و build محلی/مرورگر را اجرا کند.
3. بعد از دریافت screenshot یا شرح ایرادهای محلی، فقط همان بخش‌ها را روی development اصلاح کن.

**حاکمیت:** فقط `development`؛ main `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` دست‌نخورده؛ بدون PR یا Merge؛ بدون force push/reset مخرب؛ بدون انتشار production.


## تأیید نهایی CI برای Dashboard — 2026-12-15

- **Source SHA:** `59dfdd96a940652fdc2e99e818f734633d0de0f0`; full run [49445514031](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445514031) **completed/success**.
- Full SQLite PHPUnit، purchase integrity، workflow regression، migrations rollback/reapply، static quality، OpenAPI lint، frontend contracts، frontend production build و loyalty regression همگی موفق.
- MySQL 8.4 run [49445437185](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437185) **completed/success**: migration، full Laravel suite و rollback/reapply موفق.
- Dashboard/Pricing/Accessibility Playwright [49445437225](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437225) **success**.
- Settings RTL/responsive/accessibility Playwright [49445437191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437191) **success**.
- Security audit [49445437435](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437435) **success**.
- آخرین توسعه در `development` و Checkpoint ادامه دارد؛ `main` همچنان `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` و دست‌نخورده است.
- **Remaining:** کاربر باید `git pull --ff-only origin development` و `npm run build` را در WAMP اجرا کند و Dashboard را شخصاً در viewportهای mobile/tablet/desktop، RTL، Light/Dark، keyboard و reduced motion ببیند. هیچ دسترسی به localhost دستگاه مالک وجود ندارد.
- Dashboard تنها پس از بازبینی و تأیید مالک می‌تواند Completed شود؛ این نتیجه، پذیرش ۱۳۱ صفحه/۸۶ کامپوننت یا کل مأموریت HIG نیست.


## حذف راهنماهای شناسه‌های خودکار — 2026-12-15

شاخه: development  
HEAD مبنا: 290079bd8699e42a104bb121ab164e830eff0260  
main: 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 — بدون تغییر و خارج از دامنه این اصلاح.  
هدف: حذف توضیحاتی که صرفاً به کاربر می‌گویند شناسه/کد یک منبع به‌صورت خودکار ساخته می‌شود؛ نمایش خود شناسه‌های ایجادشده و راهنمایی‌های عملیاتیِ واقعاً لازم حفظ می‌شوند.

### اصلاحات رابط کاربری
- گیم‌نت: توضیحات تولید خودکار کد/شناسه ایستگاه، تعرفه، بسته زمانی و خدمت جانبی حذف شدند.
- عملیات مشترک: توضیحات تولید خودکار شناسه طرف تجاری، واحد اندازه‌گیری، SKU کالا/خدمت و انبار حذف شدند.
- هتلداری: توضیح تولید خودکار شناسه نوع اتاق حذف شد.
- تولید: توضیحات شناسه خط تولید و ایستگاه کاری حذف شد؛ در راهنمای ساخت ایستگاه کاری نیز فقط دستور عملی ساخت از کارت همان خط باقی ماند.
- پروژه‌ها و مالی: توضیحات شناسه پروژه و مرحله حذف شد؛ راهنمای مرکز هزینه فقط اقدام لازم برای انتخاب/ثبت مرکز هزینه را نگه می‌دارد.
- توضیحات مستقل از شناسه‌سازی خودکار، مثل انتخاب شعبه، مجوزها و هشدارهای مربوط به داده/عملیات، حفظ شدند.

### صحت تولید کد و آزمون نگهبان
- منطق سرور دست‌نخورده است: مولد شناسه در تراکنش اجرا می‌شود و کد ایستگاه با پیشوند نوع دستگاه و scope همان شعبه ساخته می‌شود.
- تست Feature موجود test_station_and_tariff_codes_are_generated_per_device_type_and_branch همچنان قرارداد تولید کد انواع ایستگاه و جداسازی شعبه‌ها را پوشش می‌دهد.
- تست Frontend جدید tests/Frontend/Workspaces/automatic-resource-codes.test.mjs اضافه و به npm run test:frontend:contracts متصل شد تا این متن‌های راهنما دوباره وارد UI نشوند و قرارداد تولید کد شعبه‌ای حفظ شود.
- اجرای تست‌های CI روی Commit این برش پس از ثبت تغییرات باید بررسی و نتیجه در checkpoint بعدی ثبت شود؛ در این نقطه نتیجه‌ای ادعا نشده است.

### فایل‌های تغییرکرده
- resources/js/pages/verticals/gaming/live/index.tsx
- resources/js/components/workspaces/operations/operations-live-page.tsx
- resources/js/pages/verticals/hospitality/live/index.tsx
- resources/js/pages/workspaces/manufacturing/index.tsx
- resources/js/pages/workspaces/projects/index.tsx
- resources/js/pages/workspaces/projects/show.tsx
- tests/Frontend/Workspaces/automatic-resource-codes.test.mjs
- package.json
- docs/DEVELOPMENT_CHECKPOINT.md

### اقدام بعدی
1. اجرای npm run test:frontend:contracts و php artisan test tests/Feature/Gaming/GamingSessionWorkflowTest.php --filter=test_station_and_tariff_codes_are_generated_per_device_type_and_branch روی همین SHA.
2. اجرای formatter و npm run build؛ سپس نتیجهٔ CI کامل را بررسی کن.
3. اگر تستی شکست خورد، فقط علت واقعی را در همین شاخه اصلاح و این checkpoint را به‌روز کن.

حاکمیت: فقط development؛ بدون commit/push/merge روی main؛ بدون PR یا Merge؛ بدون force push/reset مخرب.


## اصلاح نمایش فرم اصلاح نتیجه نشست گیم‌نت — 2026-12-15

**شاخه:** `development`  
**HEAD کد اصلاح رابط:** `9054fe9ff4cc1522fcc45cad1ce2e366d3906c30`  
**HEAD تست قرارداد:** `78882016f44fea66842f6803fb5d3ab2be78e21f`  
**HEAD قبل از ثبت این checkpoint:** `78882016f44fea66842f6803fb5d3ab2be78e21f`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — در این کار تغییری نکرده است.

### اصلاح انجام‌شده
- فرم «برنده اصلاح‌شده / بازنده اصلاح‌شده / دلیل اصلاح» دیگر به‌صورت باز و دائمی زیر نتیجه هر نشست نمایش داده نمی‌شود.
- فرم در بارگذاری اولیه مخفی است؛ دکمه «اصلاح نتیجه» آن را باز می‌کند و دکمه در حالت باز به «بستن فرم اصلاح» تغییر می‌کند.
- وضعیت باز/بسته برای هر نشست جدا نگهداری می‌شود و با `aria-expanded` و `aria-controls` دسترس‌پذیر است.
- پس از ثبت موفق اصلاح، فرم بسته می‌شود؛ در صورت خطای سرور باز می‌ماند تا کاربر بتواند ورودی را اصلاح کند.
- نمایش امکان اصلاح همچنان به مجوز `canCorrectMatchResults` و فعال‌بودن ثبت نتایج وابسته است.
- خلاصه نتیجه معتبر سرور و تاریخچه اصلاحات حفظ شده‌اند؛ عملیات اصلاح سمت سرور و تاریخچه append-only تغییری نکرده‌اند.

### فایل‌های تغییرکرده
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### بررسی و تست
- بررسی قرارداد در سورس: state فرم، حالت مخفی اولیه، ARIA state، toggle مستقل نشست و بسته‌شدن پس از `onSuccess` همگی در بررسی مستقیم تطبیق داده شدند.
- تست نگهبان جدید در `vertical-contract.test.mjs` اضافه شد تا بازبودن دائمی فرم و نبودن رفتار collapse دوباره وارد UI نشود.
- اجرای واقعی Node/TypeScript و نتیجه CI هنوز تأیید نشده است. هنگام ثبت این checkpoint، workflowهای commit تست در حال صف/اجرا بودند:
  - [tests — 49530410832](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49530410832): pending
  - [operations-mysql — 49530410810](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49530410810): in_progress
  - [security-audit — 49530410664](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49530410664): in_progress

### اقدام بعدی
1. CI مربوط به `78882016f44fea66842f6803fb5d3ab2be78e21f` را تا پایان بررسی کن؛ به‌خصوص frontend contracts، production build، PHPUnit و MySQL.
2. اگر formatter روی فایل‌ها commit قالب‌بندی جداگانه ساخت، HEAD و نسخه نهایی فایل را دوباره بررسی و همین checkpoint را با SHA جدید همگام کن.
3. در صورت شکست تست، علت را از log همان step پیدا و فقط روی `development` اصلاح کن.
4. بررسی بصری نهایی روی WAMP مالک هنوز انجام نشده است؛ پس از دریافت نسخه به‌روز، فرم باید ابتدا مخفی باشد، با دکمه باز شود و بعد از اصلاح موفق بسته شود.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ بدون force-push/reset مخرب یا انتشار production.


## تکمیل markup اصلاح نتیجه و قالب‌بندی — 2026-12-15

**شاخه:** `development`  
**آخرین commit کد و قالب‌بندی:** `ed2a526769ef44dd4dd2cf4c04a797f2f90d1b4f`  
**commit اصلاح ساختار JSX:** `addb6e21a1739c901b7d3fe7832b21d099f963d2`  
**تست قرارداد:** `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### وضعیت نهایی رابط
- اصلاح‌کننده نتیجه به‌صورت یک فرم مخفی در DOM می‌ماند تا `aria-controls` هدف معتبر داشته باشد.
- دکمهٔ «اصلاح نتیجه» فرم را باز/بسته می‌کند و مقدار `aria-expanded` با وضعیت واقعی همگام است.
- فرم در بارگذاری اولیه مخفی است؛ پس از ثبت موفق نیز با reset شدن state بسته می‌شود.
- history نتیجه و محدودیت مجوز backend دست‌نخورده هستند.

### بررسی‌ها و CI
- اجرای formatter روی فایل TSX و commit قالب‌بندی خودکار: [49530683245](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49530683245) **success**.
- بررسی مستقیم قراردادهای state/hidden/ARIA/toggle/close-after-success: همه تطبیق داده شدند.
- اجرای tests.yml روی exact source commit `ed2a526769ef44dd4dd2cf4c04a797f2f90d1b4f` در زمان ثبت این یادداشت **pending** است؛ هنوز نتیجهٔ تست نهایی وجود ندارد.
- یک اجرای پیشین formatter روی JSX قبل از اصلاح ساختار خطای parser را گزارش کرد؛ markup در commit `addb6e2` اصلاح شد و اجرای formatter بعدی موفق شد. آن failure تاریخی نباید به‌عنوان نتیجهٔ تست نسخه نهایی تلقی شود.

### فایل‌های کد/تست
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اقدام بعدی
1. اجرای tests روی `ed2a526` را تا پایان دنبال کن و frontend contracts، production build، PHPUnit و migration checks را بررسی کن.
2. اگر تست شکست خورد، log همان step را بخوان، علت را روی `development` اصلاح و checkpoint را دوباره sync کن.
3. بازبینی واقعی در مرورگر WAMP مالک هنوز انجام نشده است؛ نتیجهٔ مورد انتظار: ابتدا فقط دکمه دیده شود، فرم با کلیک باز و پس از اصلاح موفق دوباره مخفی شود.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ بدون force-push/reset مخرب یا انتشار production.


## تایمر زنده و محاسبهٔ لحظه‌ای عملیات زمان‌محور — 2026-12-15

**شاخه:** `development`  
**HEAD والد:** `8c01607f34666e919dfd7aab66ae6a4328288bda`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**هدف:** نمایش بی‌نیاز از Refresh برای مدت سپری‌شدهٔ فرایندهای زمان‌محور؛ محاسبه بر مبنای timestamp ثبت‌شدهٔ سرور، نه زمان بازشدن صفحه.

### پیاده‌سازی
- کامپوننت مشترک `LiveElapsedTime` هر ثانیه فقط نمایش را تازه می‌کند؛ مقدار مبنا از snapshot مدت سرور می‌آید و هیچ درخواست شبکه‌ای در هر ثانیه ارسال نمی‌شود.
- گیم‌نت: تایمر و برآورد مبلغ زنده روی کارت ایستگاه و فهرست نشست‌ها نمایش داده می‌شود. محاسبه از snapshot تعرفه/بسته همان نشست، حداقل واحد، واحد صورتحساب، precision و rounding policy ارز استفاده می‌کند. فقط کاربران دارای مجوز مشاهده مالی مبلغ را می‌بینند.
- هتلداری: مدت اقامت از `checked_in_at` تا اکنون زنده است و پس از `checked_out_at` ثابت می‌ماند. مبلغ folio/نرخ شبانه تغییر خودکار نمی‌کند.
- تولید: مدت اجرای هر عملیات از `started_at` محاسبه و با `completed_at` متوقف می‌شود. ثبت هزینه و دفتر مالی خودکار یا تغییری نکرده‌اند.
- رستوران: زمان سپری‌شده در وضعیت فعلی صف آشپزخانه از آخرین رویداد وضعیت معتبر محاسبه می‌شود؛ قیمت آیتم‌ها ثابت می‌ماند.
- حقوق و دستمزد و ثبت‌های تاریخی با مدت دستی، تایمر باز ندارند و به‌زور به تایمر زنده تبدیل نشده‌اند.

### محافظت‌های صحت و مالی
- تایمر مرورگر صرفاً presentation است؛ مرجع شروع/پایان و محاسبه نهایی نشست گیم‌نت همچنان backend است.
- پیش‌نمایش هزینه هیچ پرداخت، صورتحساب، ledger entry یا mutation سروری ایجاد نمی‌کند.
- دادهٔ snapshot تعرفه/قیمت فقط تحت `canViewFinance` از backend ارسال می‌شود.
- هزینه‌های هتلداری/رستوران/تولید به‌صورت مصنوعی ثانیه‌ای افزایش داده نمی‌شوند.

### فایل‌های تغییرکرده
- `resources/js/components/workspaces/core/LiveElapsedTime.tsx` (جدید)
- `resources/js/lib/gaming-billing-preview.ts` (جدید)
- `app/Services/Gaming/GamingCenterService.php`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `app/Services/Hospitality/HospitalityService.php`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `app/Services/Manufacturing/ManufacturingService.php`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `app/Services/Restaurant/RestaurantService.php`
- `resources/js/pages/verticals/restaurant/orders/index.tsx`
- `tests/Frontend/Workspaces/live-elapsed-time.test.mjs` (جدید)
- `package.json`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی
- تست قراردادی جدید به `npm run test:frontend:contracts` متصل شده و آزمون اجرایی BigInt پیش‌نمایش قیمت (واحد تعرفه، حداقل واحد، اضافه‌زمان بسته و گردکردن ارز) نیز به آن افزوده شده است.
- CI، formatter، production build و تست‌های PHP برای این برش هنوز در انتظار اجرای commit هستند؛ نتیجه‌ای به‌عنوان موفق اعلام نشده است.
- بررسی بصری روی مرورگر WAMP مالک نیز هنوز انجام نشده است.

### اقدام بعدی
1. اجرای full CI روی commit این برش را تا پایان بررسی کن؛ به‌خصوص frontend contracts، TypeScript، production build، PHPUnit و MySQL.
2. هر خطا را از log همان step اصلاح کن و checkpoint را با SHA/نتیجهٔ واقعی به‌روز کن.
3. پس از تأیید CI، مالک نسخه را روی WAMP به‌روزرسانی و تایمرها/برآورد گیم‌نت را در صفحات مربوط بررسی کند.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ بدون force-push/reset مخرب یا انتشار production.


## پوشش فرمت خودکار فایل‌های تایمر زنده — 2026-12-15

- CI روی برش اولیهٔ تایمر، پیش از رسیدن به تست‌های قرارداد و build، در `format:check:changed` گزارش داد که Oxfmt باید روی فایل‌های جدید/به‌روزشدهٔ تایمر اجرا شود.
- workflow موجود `.github/workflows/ai-context-panel-format.yml` قبلاً فقط برخی از فایل‌های gaming/hospitality را پوشش می‌داد و component مشترک، billing helper، صف رستوران، صفحهٔ سفارش تولید و تست اختصاصی را هدف نمی‌گرفت.
- path filter و target list همان workflow گسترش یافت تا این پنج مسیر نیز با نسخهٔ pinned `vite-plus` قالب‌بندی و verify شوند؛ workflow فقط روی `development` commit formatter می‌کند و سپس `tests.yml` را روی همان شاخه dispatch می‌کند.
- این تغییر فقط پوشش formatter را اضافه می‌کند؛ هیچ منطق برنامه/مالی یا branch دیگری تغییر نکرد.
- اعتبارسنجی formatter برای فایل‌های جدید هنوز منتظر اجرای workflow پس از این commit است. CI کامل روی SHA نهایی formatter نیز باید دوباره بررسی شود.

- برای اجرای formatter پس از این اصلاح، خود فایل workflow نیز به push path filter افزوده شد؛ نتیجهٔ اجرا هنوز باید بررسی شود.

- اجرای formatter بعد از گسترش targetها برای عیب‌یابی متوقف شد؛ به‌روزرسانی بعدی workflow نام دقیق فایل را قبل از فراخوانی Oxfmt چاپ می‌کند تا علت خروج غیرصفر به‌طور قطعی مشخص شود.

- علت دقیق شکست formatter run `49534966937` شناسایی شد: ویرگول‌های انتهای مسیرهای تازه به‌عنوان بخشی از رشتهٔ Bash array تفسیر می‌شدند. پنج ورودی به‌صورت عنصر مستقل بدون ویرگول اصلاح شدند؛ run بعدی باید آن‌ها را با Oxfmt قالب‌بندی کند.


## پوشش شیفت صندوق و توقف عملیات تولید — 2026-12-15

- صندوق عملیات: شیفت‌های مالی از `opened_at` تا `closed_at`/اکنون مدت می‌گیرند؛ شیفت باز تایمر زنده دارد و شیفت بسته ثابت می‌ماند. داده همچنان فقط برای مجازهای مشاهده مالی خوانده می‌شود.
- تولید: تایمر عملیات از شروع تا تکمیل محاسبه می‌شود، اما دوره‌های توقف و ادامهٔ سفارش (`status_pause` / `status_resume`) از زمان اجرای فعال کسر می‌شوند؛ در وضعیت سفارش متوقف، تایمر UI نیز می‌ایستد. در صورت لغو، مبنا `cancelled_at` است.
- کامپوننت مشترک تایمر در تغییر وضعیت running/stopped مدت جمع‌شده را حفظ می‌کند و با snapshot تازهٔ سرور دوباره همگام می‌شود.
- آزمون قراردادی به‌روزرسانی شد تا تایمر صندوق و کسر توقف‌های تولید را محافظت کند.
- این اصلاحات روی HEAD `0c70f228` انجام شده‌اند؛ formatter/CI روی commit جدید هنوز باید اجرا و تأیید شوند.


## رفع شکست تست‌های قرارداد و آخرین بررسی CI — 2026-12-15

**شاخه:** `development`  
**HEAD ورودی:** `180e52884ecf70e3631204bfc6a43f8c7354d3b7`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### نتایج واقعی روی نسخه قبلی
- Formatter run `49536685331` روی commit `5c6b658`: **success**.
- MySQL run `49536685522` روی همان commit: **success**.
- Security audit run `49536685394` روی همان commit: **success**.
- تست‌های SQLite روی commit قالب‌بندی‌شدهٔ `180e528`: PHPUnit، purchase integrity، workflow regression، migration rollback/reapply، static quality و OpenAPI **success**.
- همان اجرا در frontend contract tests شکست خورد؛ run: [49536814775](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49536814775).
- علت‌های مشخص‌شده: سه قرارداد قدیمی به شکل exact import/شرط قدیمی وابسته بودند؛ چند regex پس از قالب‌بندی Oxfmt با line-wrap تطبیق نداشتند؛ assertion تایمر و تفریق توقف نیز شکل نهایی کد را پوشش نمی‌دادند. منطق اصلی PHP/فرانت‌اند در این شکست‌ها گزارش خطای static یا PHPUnit نداشت.
- اصلاحات تستی حاضر: import مبتنی بر helper با regex گروهی، کنترل کامل قرار گرفتن تمام ستون‌های مالی در spread مجوزدار، و regex مقاوم به line-wrap برای فرم نتیجه؛ تست تایمر/preview نیز با ساختار واقعی interval، optional-chain و عبارت‌های مالی/توقف هماهنگ شده است.
- این به‌روزرسانی هنوز اجرا نشده؛ نتیجه‌ای برای آن پیشاپیش اعلام نمی‌شود.

### فایل‌های تست تغییرکرده
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `tests/Frontend/Workspaces/live-elapsed-time.test.mjs`

### اقدام بعدی
1. اجرای formatter و tests روی commit جدید را بررسی کن.
2. هر شکست تازه را از log همان test اصلاح کن؛ production build فقط پس از عبور contract tests تأیید می‌شود.
3. بازبینی مرورگر WAMP و همگام‌سازی محلی همچنان باز است.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون merge یا PR.


## گسترش تایمر زنده به صف انتظار و خانه‌داری — 2026-12-15

**شاخه:** `development`  
**HEAD والد:** `078ad60d349e89f4c1f47a77b572b120075b76c0`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — دست‌نخورده.

### قابلیت‌های افزوده‌شده
- صف گیم‌نت: مدت انتظار از `joined_at` تا شروع نشست (یا وضعیت نهایی ثبت‌شده) محاسبه می‌شود. در وضعیت‌های `waiting`، `ready` و `assigned` تایمر زنده است؛ با `in_session`/وضعیت نهایی متوقف می‌شود.
- صف انتظار رستوران: زمان انتظار از `joined_at` زنده است و در وضعیت‌های `waiting` و `ready` ادامه می‌یابد؛ لغو با زمان رویداد مربوط freeze می‌شود.
- خانه‌داری هتل: تایمر از نخستین رویداد انتقال به `in_progress` شروع می‌شود، در `inspection` همچنان ادامه دارد و با `completed_at` ثابت می‌شود. برای کارهای قدیمی که رویداد شروع واقعی ندارند، تایمر مصنوعی ساخته نمی‌شود.
- هر سه قابلیت از همان `LiveElapsedTime` مشترک و timestampهای سمت سرور استفاده می‌کنند؛ به ازای هر ثانیه درخواست شبکه‌ای جدید ارسال نمی‌شود.
- formatter workflow برای صفحه‌های جدید صف گیم‌نت و رزرو/صف رستوران نیز trigger/target دریافت کرد.
- تست‌های قراردادی برای شروع/توقف تایمرها و محاسبه‌ی backend اضافه شدند.

### فایل‌های تغییرکرده
- `app/Services/Gaming/GamingCenterService.php`
- `resources/js/pages/verticals/gaming/waitlist/index.tsx`
- `app/Services/Restaurant/RestaurantService.php`
- `resources/js/pages/verticals/restaurant/reservations/index.tsx`
- `app/Services/Hospitality/HospitalityService.php`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `tests/Frontend/Workspaces/live-elapsed-time.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی پیش از این برش
- تست‌های SQLite، frontend contract، production build، static quality، OpenAPI و loyalty روی `078ad60d`: **success** (run `49565856013`).
- formatter، security audit و MySQL روی والد `296648ce`: **success**.
- تست‌ها و formatter این برش هنوز در انتظار اجرا هستند و موفق اعلام نمی‌شوند.

### اقدام بعدی
1. formatter و CI را روی commit جدید بررسی کن.
2. خطاهای جدید را از logs اصلاح کن؛ build و تست‌های MySQL/SQLite را روی همان commit نهایی کنترل کن.
3. بازبینی مرورگر WAMP و همگام‌سازی محلی همچنان باز است.

**حاکمیت:** فقط `development`؛ بدون تغییر `main`؛ بدون merge یا PR.


## پایداری assertion پس از Oxfmt — 2026-12-15

- بازبینی فایل‌های قالب‌بندی‌شده نشان داد Oxfmt شرط running صف رستوران را روی چند خط شکسته است؛ assertion مربوط به آن با `\s*` نسبت به line-wrap مقاوم شد.
- این تغییر فقط تست است؛ منطق تایمرها تغییر نکرده است.
- formatter و CI برای این اصلاح مجدداً اجرا خواهند شد.


## انعطاف تست‌های تایمر در برابر line-wrap کامپوننت‌ها — 2026-12-15

- بازبینی نسخه‌ی قالب‌بندی‌شده نشان داد Oxfmt فراخوانی `includes` در صف گیم‌نت و شرط وضعیت خانه‌داری را چندخطی می‌کند.
- assertionها اکنون whitespace و trailing comma را می‌پذیرند؛ منطق تولیدی دست نخورده است.
- این اصلاح نیز باید از formatter و contract tests عبور کند؛ نتیجه‌ی آن هنوز باز است.


## اصلاح آخرین assertion چندخطی تایمر خانه‌داری — 2026-12-15

- Oxfmt شرط نمایش `task.elapsed_seconds !== null` را به دو خط شکسته بود؛ assertion متناظر به `\s*` تغییر کرد تا پس از قالب‌بندی نیز معتبر بماند.
- فقط تست و Checkpoint تغییر کرده‌اند؛ منطق زمان‌سنج بدون تغییر است.
- CI قبلی هنوز در حال اجرا بود و نتیجه‌ی قراردادها/ساخت برای این اصلاح مجدداً بررسی می‌شود.


## وضعیت آماده برای دریافت محلی و بازبینی — 2026-12-15

**شاخه:** `development`  
**آخرین commit کد تأییدشده:** `463379adc3e1008f7046be6afe1860602bb0afd6`  
**SHA شاخه main هنگام این بررسی:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — در این مأموریت تغییر نکرده است.  
**نتیجه:** <strong>آمادهٔ دریافت محلی و بازبینی بصری</strong>؛ ادغام یا انتشار انجام نشده است.

### CI روی commit دقیق `463379a`
- `tests` — run [49570402270](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49570402270): **success**
  - PHPUnit کامل SQLite: success
  - purchase integrity و workflow regression: success
  - migration rollback/reapply: success
  - static quality و OpenAPI: success
  - frontend contract tests: success
  - production frontend build: success
  - loyalty regression: success
  - browser E2E، بررسی axe و چرخهٔ واقعی action/form: success
  - آزمون واقعی Persian Qwen tool-calls و Piper/Whisper round-trip: success
- `operations-mysql` — run [49570402279](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49570402279): **success**؛ migration و کل Laravel suite روی MySQL 8.4 و rollback/reapply موفق.
- `security-audit` — run [49570402213](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49570402213): **success**؛ Composer و npm audits موفق.
- `development-frontend-format` — run [49570402063](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49570402063): **success**؛ Oxfmt روی development موفق.
- بارگذاری staging احراز هویت‌شده به‌علت نیاز به تنظیمات/دسترسی staging در این run به‌صورت gated و skipped باقی مانده؛ این مورد را تست موفق staging محسوب نکن.

### قابلیت‌های زمان‌محور حاضر در شاخه
- گیم‌نت: تایمر زنده نشست، نمایش زمان روی کارت ایستگاه و فهرست نشست‌ها و پیش‌نمایش مبلغ بر مبنای snapshot تعرفه/بسته، فقط برای دارای مجوز مالی.
- صف انتظار گیم‌نت و رستوران: زمان انتظار زنده از timestamp ورود و توقف با وضعیت نهایی.
- هتلداری: مدت اقامت و زمان کار خانه‌داری زنده، توقف در خروج/تکمیل.
- تولید: تایمر عملیات؛ دوره‌های توقف سفارش از زمان فعال کسر می‌شود و هنگام توقف تایمر می‌ایستد.
- عملیات/صندوق: مدت شیفت باز زنده و ثابت‌شدن مدت پس از بستن.
- رستوران: زمان سپری‌شده در وضعیت فعلی سفارش زنده.
- تایمرها از snapshot سمت سرور شروع می‌شوند و برای هر ثانیه polling شبکه ایجاد نمی‌کنند؛ مبلغ نهایی و ثبت‌های مالی فقط در backend باقی می‌ماند.

### فایل‌ها و دامنهٔ این برش
- کامپوننت مشترک `resources/js/components/workspaces/core/LiveElapsedTime.tsx`
- محاسبهٔ پیش‌نمایش گیم‌نت `resources/js/lib/gaming-billing-preview.ts`
- سرویس‌ها و صفحات Gaming، Hospitality، Manufacturing، Restaurant، Operations و صف انتظار.
- تست‌های `tests/Frontend/Workspaces/live-elapsed-time.test.mjs` و قراردادهای موجود.
- workflow قالب‌بندی توسعه و این Checkpoint.

### باقی‌مانده
1. کاربر روی سیستم محلی، فقط در صورت clean بودن working tree، آخرین `origin/development` را با fast-forward دریافت کند.
2. `composer install` و `npm ci` و `npm run build` را در محیط محلی اجرا و دیتابیس را مطابق تنظیمات محلی بررسی کند.
3. بازبینی بصری/عملکردی واقعی تایمرها را در صفحات گیم‌نت، صف‌ها، هتلداری، تولید و شیفت صندوق انجام دهد؛ مخصوصاً تغییر وضعیت pause/resume و refresh/بازگشت زبانه.
4. هر ایراد مشاهده‌شده با مسیر صفحه، مراحل بازتولید و تصویر/لاگ به development برگردانده شود.

**دستور محلی امن (پس از اطمینان از clean بودن working tree):**
```powershell
git switch development
git fetch origin development
git status --short
git pull --ff-only origin development
composer install
npm ci
npm run build
php artisan optimize:clear
php artisan serve --host=127.0.0.1 --port=8000
```

**حاکمیت:** فقط `development`؛ بدون commit/push/merge/rebase روی `main`؛ بدون ادغام PR؛ بدون اجرای migration روی داده‌های واقعی در این مرحله.


## اصلاح محاسبه تناسبی مبلغ نشست گیم‌نت — 2026-12-15

**شاخه:** `development`  
**والد:** `b3f759412b2aea1298f7fd33324353e0e53a0636`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### علت قطعی خطا
- در `endSession` مدت نشست بر واحد تعرفه تقسیم و با `ceil` رو به بالا گرد می‌شد؛ همچنین `minimum_units_snapshot` کف یک یا چند واحد کامل را تحمیل می‌کرد.
- برای نرخ ساعتی ۱٬۵۰۰٬۰۰۰ ریال، نشست ۲۹ ثانیه‌ای به اشتباه یک ساعت کامل (۱٬۵۰۰٬۰۰۰ ریال) محاسبه می‌شد.
- پیش‌نمایش زنده همان `ceil` و حداقل واحد را تکرار می‌کرد.

### قانون جدید
- تعرفهٔ عادی: مبلغ = نرخ یک واحد × ثانیه‌های واقعی استفاده ÷ ثانیه‌های همان واحد؛ سپس فقط یک‌بار مطابق دقت و سیاست گردکردن ارز سازمان گرد می‌شود. برای صفر ثانیه مبلغ صفر است.
- `minimum_units` قدیمی دیگر کف صورتحساب ایجاد نمی‌کند؛ فیلد در ذخیره‌سازی برای سازگاری باقی می‌ماند اما در محاسبه مصرف نمی‌شود و ورودی گمراه‌کننده‌اش از فرم تعرفه حذف شده است.
- قیمت پایهٔ بسته زمانی ثابت می‌ماند؛ اضافه‌زمان پس از پایان بسته با نسبت ثانیه‌های واقعی محاسبه می‌شود.
- Backend با `Decimal::multiply` و تقسیم صحیح رشته‌ای، و پیش‌نمایش با `BigInt` همان نسبت را محاسبه می‌کنند؛ هر دو فقط در precision و rounding policy ارز سازمان گرد می‌شوند.

### نمونه گزارش‌شده
- تعرفه: ۱٬۵۰۰٬۰۰۰ ریال برای ۶۰ دقیقه؛ مدت: ۲۹ ثانیه.
- مبلغ خام: ۱۲٬۰۸۳٫۳۳۳...؛ با precision صفر و half-up برای IRR: **۱۲٬۰۸۳ ریال** (`12083.0000`).
- مبلغ قبلی اشتباه: ۱٬۵۰۰٬۰۰۰ ریال.

### آزمون‌های افزوده/اصلاح‌شده
- Feature test: شروع نشست، گذشت دقیق ۲۹ ثانیه، پایان نشست، تطبیق مدت، charge_amount، bill و bill item با ۱۲٬۰۸۳ ریال؛ حتی با snapshot حداقل ۱۰۰ واحد، کف اعمال نمی‌شود.
- Frontend runtime test: صفر ثانیه، ۲۹ ثانیه، یک ساعت کامل، ۶۱ ثانیه، بی‌اثر بودن minimum_units، اضافه‌زمان بسته و گردکردن half-up/half-even.
- تست موجود بسته زمانی اصلاح شده تا اضافه‌زمان ۳۰ دقیقه برای تعرفه ۱۰ به‌ازای ۶۰ دقیقه، ۵ محاسبه شود، نه ۱۰.
- CI، formatter، SQLite/PHPUnit، frontend contracts/build، MySQL و security audit برای commit این اصلاح هنوز باید اجرا شوند.

### فایل‌ها
- `app/Services/Gaming/GamingCenterService.php`
- `resources/js/lib/gaming-billing-preview.ts`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Feature/Gaming/GamingSessionWorkflowTest.php`
- `tests/Frontend/Workspaces/live-elapsed-time.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اقدام بعدی
1. اجرای formatter و CI کامل روی commit جدید.
2. اصلاح هر خطای گزارش‌شده و ثبت نتیجه واقعی در Checkpoint.
3. پس از تأیید CI، به‌روزرسانی WAMP و مقایسه مبلغ لایو/نهایی در تست کنترل‌شده.

**حاکمیت:** فقط `development`؛ بدون تغییر `main`؛ بدون merge یا PR؛ بدون migration تغییردهنده داده در این برش.


## اصلاح escape خطای نحوی در آزمون محاسبه تناسبی — 2026-12-15

- CI روی commit قالب‌بندی‌شده `d0c44bc` شروع PHPUnit را با `syntax error, unexpected token \\\ ` در خط ۱۵۱ فایل `GamingSessionWorkflowTest.php` متوقف کرد؛ همین syntax error باعث توقف suite MySQL نیز شد.
- علت: نام کلاس `Schema` در تست با دو جداکنندهٔ namespace ثبت شده بود. دو نام `InvalidArgumentException` در helper جدید backend هم به یک جداکننده اصلاح شدند.
- الگوی regex مبلغ در TypeScript نیز از دو backslash به escape صحیح نقطهٔ اعشار تغییر کرد؛ assertion تست متناظر اصلاح شد.
- نتیجهٔ قبلی formatter موفق بود؛ تست‌های PHP در آن run هنوز اجرا نشده بودند. پس از این اصلاح commit، PHPUnit، frontend contracts/build، MySQL و security audit دوباره بررسی می‌شوند.


## اصلاح دادهٔ تست صدور فاکتور اپراتور پس از حذف حداقل واحد — 2026-12-15

- PHPUnit روی commit `e1410b2` تمام suite را اجرا کرد اما تست مجوز دریافت وجه یک انتظار legacy داشت: `activeSessionFixture` را بدون گذشت زمان بلافاصله می‌بست و همچنان انتظار مبلغ یک واحد کامل را داشت.
- خود منطق جدید درست عمل کرد و مبلغ صفر برای مدت صفر برگرداند؛ تست دسترسی اپراتور برای حفظ هدفش به‌روزرسانی شد تا قبل از پایان، `started_at` را یک ساعت عقب ببرد و صورتحساب ۱۰ واحدی واقعی بسازد.
- انتظار مجوز/پرداخت همان است؛ فقط دادهٔ زمانی fixture اصلاح شد. منطق محصول به حداقل‌واحد قدیمی برگردانده نشده است.
- CI جدید باید SQLite، MySQL، frontend contract/build، formatter و security را روی HEAD تازه تأیید کند.


- Static quality run `49581746850` found only a Pint `fully_qualified_strict_types` style issue on the regression test's Schema reference; it was changed to a normal `use Illuminate\\Support\\Facades\\Schema` import. Business logic and expected values did not change.


## انتقال تاریخچه گیم‌نت به گزارش‌ها و نمایش مرحله‌ای نشست‌های تکمیل‌شده — 2026-12-15

**شاخه:** `development`  
**HEAD ورودی:** `8fd203d50b4b187a33ec85205975cee85bc5cd69`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — در این تغییر دست‌نخورده می‌ماند.

### تغییرات
- دو پنل «تاریخچه نشست‌ها» و «تاریخچه ایستگاه‌ها» از صفحه عملیات زنده گیم‌نت برداشته می‌شوند تا نشست‌های فعال، پایان نشست و دریافت وجه بدون اسکرول غیرضروری در دسترس باشند.
- داده‌های رویداد از payload صفحه عملیات حذف و در گزارش گیم‌نت، با محدودسازی tenant/workspace/branch و فیلتر بازه گزارش خوانده می‌شوند.
- تاریخچه نشست‌ها اکنون نشست‌های تکمیل‌شده را بر اساس `ended_at DESC` مرتب می‌کند؛ ۵ نشست آخر در بارگذاری اولیه نمایش داده می‌شود.
- «۱۰ نشست قبلی» تعداد موارد بارگذاری‌شده را هر بار ۱۰ مورد افزایش می‌دهد و «تمام نشست‌ها» فهرست کامل بازه را بارگذاری می‌کند. بازگشت به «۵ نشست اخیر» نیز در دسترس است.
- رویدادهای تغییر وضعیت نشست‌ها در بخش بازشونده و تاریخچه ایستگاه‌ها در پنل دارای اسکرول داخلی نمایش داده می‌شوند.
- مبلغ نشست فقط برای کاربری برگردانده و نمایش داده می‌شود که مجوز مالی دارد؛ بدون این مجوز هیچ فیلد مبلغ در پاسخ تاریخچه قرار نمی‌گیرد.
- تست‌های feature و frontend contract برای ترتیب جدیدترین نشست، سقف ۵ مورد اولیه، بارگذاری همه موارد، انتقال تاریخچه و اعتبارسنجی حد نمایش اضافه/به‌روزرسانی شده‌اند.

### فایل‌های تغییرکرده
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `app/Services/Gaming/GamingCenterService.php`
- `app/Services/Workspaces/BuildVerticalOperationalReport.php`
- `app/Http/Controllers/Workspaces/VerticalOperationalReportController.php`
- `resources/js/components/verticals/reports/operational-reports-page.tsx`
- `tests/Feature/VerticalReports/OperationalReportsTest.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی
- CI روی این commit پس از push شاخه اجرا می‌شود؛ نتایج formatter، frontend contract/build، PHPUnit، MySQL و security audit هنوز تأیید نشده‌اند.
- تست محلی WAMP و بازبینی بصری مرورگر در این محیط اجرا نشده‌اند.

### اقدام بعدی
1. اجرای CI روی commit جدید و اصلاح هر شکست از log واقعی.
2. بازبینی نهایی report page در مرورگر محلی، مخصوصاً ۵ نشست اولیه، «۱۰ نشست قبلی»، «تمام نشست‌ها» و بازنشانی به ۵ مورد.
3. ثبت نتایج قطعی CI در همین Checkpoint.

**حاکمیت:** فقط `development`؛ بدون commit/push/merge/rebase روی `main`؛ بدون PR یا ادغام؛ بدون تغییر داده عملیاتی.


## تأیید نهایی انتقال تاریخچه گیم‌نت و آزمون‌های نسخهٔ قالب‌بندی‌شده — 2026-12-15

**شاخه:** `development`  
**آخرین commit کد و رابط کاربری:** `f06e375df7b65fcbab0e5a138af7425eaff2c56e`  
**commit والدِ اصلاح قالب‌بندی:** `69d910c524a8798542544965b2b7edbd5623737f`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### نتیجهٔ نهایی روی HEAD دقیق `f06e375`
- workflow تست `49590083171`: **success**.
- PHPUnit کامل روی SQLite: **success**.
- SQLite purchase receipt integrity: **success**.
- SQLite workflow regression: **success**.
- migration rollback/reapply روی SQLite: **success**.
- static quality شامل Pint و بررسی TypeScript/فرانت‌اند: **success**.
- lint قرارداد عمومی OpenAPI: **success**.
- frontend contract tests: **success**.
- production frontend build: **success**.
- SQLite loyalty regression: **success**.
- workflow قالب‌بندی توسعه `49589821075`: **success**؛ Oxfmt فایل گزارش مشترک را قالب‌بندی کرد و commit قالب‌بندی فقط روی `development` ثبت شد.
- security audit `49588854176`: **success** روی commit `69d910c`؛ تغییرات بعدی صرفاً formatter/workflow بوده و dependencyها یا منطق PHP را تغییر نداده‌اند.
- MySQL 8.4 workflow `49588854075`: **success** روی commit `69d910c`؛ migration، suite کامل Laravel و rollback/reapply موفق.
- در workflow پیشین `49588854124`، آزمون مرورگر Assistant4 و axe، آزمون زندهٔ Persian Piper/Faster-Whisper و Qwen3.5 همگی **success** بودند؛ تنها failure آن اجرا عدم تطبیق Oxfmt فایل گزارش مشترک بود که با افزودن آن فایل به workflow formatter و اجرای مجدد formatter برطرف شد.

### وضعیت قابلیت
- تاریخچه نشست‌ها و ایستگاه‌ها از صفحه عملیات زنده خارج شده و به گزارش گیم‌نت منتقل شده‌اند.
- نشست‌های تکمیل‌شده با زمان پایان نزولی مرتب می‌شوند؛ جدیدترین نشست در ردیف اول و با برچسب «آخرین نشست» مشخص است.
- بارگذاری اولیه ۵ مورد است؛ «۱۰ نشست قبلی» تعداد را ده مورد افزایش می‌دهد و «تمام نشست‌ها» همه نشست‌های تکمیل‌شده در بازهٔ گزارش را می‌آورد. امکان بازگشت به ۵ نشست اخیر نیز وجود دارد.
- تاریخچه رویدادهای تغییر وضعیت نشست در بخش بازشونده قرار دارد و فهرست رویدادهای ایستگاه ارتفاع مستقل/اسکرول داخلی دارد.
- تمام queryها branch/tenant/workspace-scoped هستند و مقادیر مالی فقط با مجوز مالی در payload قرار می‌گیرند.
- صفحه عملیات زنده دیگر query یا payload رویدادهای تاریخچه را دریافت نمی‌کند.

### فایل‌های اصلی این تغییر
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `app/Services/Gaming/GamingCenterService.php`
- `app/Services/Workspaces/BuildVerticalOperationalReport.php`
- `app/Http/Controllers/Workspaces/VerticalOperationalReportController.php`
- `resources/js/components/verticals/reports/operational-reports-page.tsx`
- `tests/Feature/VerticalReports/OperationalReportsTest.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`

### باقی‌مانده
1. بازبینی بصری روی WAMP محلی کاربر، به‌ویژه در مسیرهای Gaming Sessions و Gaming Reports.
2. کنترل تعاملی تعداد ۵، افزایش ۱۰تایی، «تمام نشست‌ها»، بازگشت به ۵ مورد، فیلتر بازه تاریخ و حالت کاربر بدون مجوز مالی.
3. در صورت مشاهده ایراد بصری یا کاربردی، ثبت مراحل بازتولید و ادامهٔ اصلاح روی `development`.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ بدون تغییر داده عملیاتی.


## تکمیل مسیر بازگشت به صفحه اصلی دسته‌بندی‌های اقامت‌داری و گیم‌نت — 2026-12-15

**شاخه:** `development`  
**HEAD ورودی:** `023f58b904e6bedc5ad262c814d816bb38bc20cb`  
**Commitهای این برش:** `a2cd8faeed59661e2c383b37be7f5851159f2f6d` و `8aaa6613c74be52759f7d59ad28ead4023384377`  
**main هنگام شروع:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### تغییرات
- کامپوننت مشترک `VerticalHomeLink` برای نمایش لینک واضح و یکپارچه به صفحه اصلی هر دسته‌بندی اضافه شد.
- در منوی صفحات عملیاتی اقامت‌داری، لینک «صفحه اصلی اقامت‌داری» به مسیر اصلی همان workspace و branch اضافه شد.
- در منوی صفحات عملیاتی گیم‌نت، لینک «داشبورد گیم‌نت» به مسیر اصلی همان workspace و branch اضافه شد.
- لینک بازگشت رزروها و صف انتظار گیم‌نت با همان کامپوننت مشترک یکدست شد.
- صفحه گزارش گیم‌نت و اقامت‌داری نیز مقصد بازگشت صحیح را از route نام‌گذاری‌شده سمت سرور دریافت می‌کند؛ لینک عمومی «خانه Lenya» حفظ شده است.
- مسیرهای GET، کنترل دسترسی، داده‌های عملیاتی و منطق مالی تغییر نکردند.

### فایل‌های تغییرکرده
- `resources/js/components/verticals/vertical-home-link.tsx` (جدید)
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `resources/js/pages/verticals/gaming/reservations/index.tsx`
- `resources/js/pages/verticals/gaming/waitlist/index.tsx`
- `resources/js/components/verticals/reports/operational-reports-page.tsx`
- `app/Http/Controllers/Workspaces/VerticalOperationalReportController.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی
- آزمون قراردادی فرانت‌اند برای لینک بازگشت صفحات تو‌در‌تو اضافه شد.
- اجرای محلی تست/formatter در این محیط انجام نشد؛ دسترسی شبکه برای clone مخزن برقرار نبود. نتیجه CI پس از ثبت commit باید از اجرای واقعی بررسی شود.
- بازبینی تعاملی نهایی مسیرهای اقامت‌داری، گیم‌نت و گزارش‌ها در WAMP کاربر همچنان باقی است.

### اقدام بعدی
1. اجرای frontend contract tests، formatter، TypeScript/build و آزمون‌های مرتبط CI روی HEAD جدید.
2. بازبینی مسیرهای رزرو، صورتحساب، خانه‌داری و گزارش‌های اقامت‌داری و صفحات نشست‌ها، ایستگاه‌ها، رزروها، صف انتظار و گزارش‌های گیم‌نت.
3. بررسی چیدمان لینک در اندازه کوچک و RTL در WAMP.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ هیچ تغییر برگشت‌ناپذیر یا داده عملیاتی انجام نشد.


## کارت‌های جمع‌شونده برای فرم‌های عملیاتی اقامت‌داری — 2026-12-15

**شاخه توسعه:** `development`  
**HEAD کد اعتبارسنجی‌شده:** `f33ea98775f058377cd311a9520c0ee57bb7274a`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### تغییرات انجام‌شده
- کامپوننت مشترک `TaskDisclosure` در `resources/js/components/workspaces/core/TaskDisclosure.tsx` ساخته شد.
- کارت‌های «تعریف نوع اتاق»، «ثبت اتاق فیزیکی»، «تعریف تعرفه اتاق»، «ثبت رزرو» و «ایجاد وظیفه خانه‌داری» در حالت اولیه جمع و مخفی هستند.
- کلیک روی کل ردیف عنوان/توضیح/آیکون، فرم همان مأموریت را باز و بسته می‌کند؛ کنترل با صفحه‌کلید و focus ring نیز فراهم است.
- تعداد موارد ثبت‌شده یا وضعیت مرتبط در خلاصه کارت نمایش داده می‌شود. در صورت خطای اعتبارسنجی، کارت مربوطه باز می‌شود.
- فرم‌های موجود، فیلدها، payloadها، routeها، کنترل دسترسی و منطق ثبت تغییر نکرده‌اند. فهرست اتاق‌ها، تعرفه‌ها و صف وظایف همچنان در دسترس می‌ماند.
- شماره اتاق همچنان در محدوده هر شعبه یکتا است: کنترل سمت سرویس حفظ شده و ایندکس یکتای دیتابیس `hosp_rooms_number_unique` نیز روی `tenant_id, workspace_id, branch_id, room_number` وجود دارد؛ تغییری در منطق بک‌اند یا migration انجام نشد.
- قرارداد قدیمی تست سوییچر شعبه اصلاح شد تا حضور `VerticalHomeLink` پیش از سوییچر در صفحات گیم‌نت و اقامت‌داری را هم پوشش دهد.

### فایل‌های تغییرکرده
- `resources/js/components/workspaces/core/TaskDisclosure.tsx` (جدید)
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `resources/js/pages/verticals/gaming/live/index.tsx` (فقط قالب‌بندی Oxfmt)
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### commitهای این برش
- `d26dfeb81c0c3883a639dc87332864794fc0e8ac` — کامپوننت جمع‌شونده
- `f1ef9fa968bda79a34b5cd14b2433e0657009416` — تبدیل فرم‌های عملیاتی
- `de75330b990fb83e06b39e66c4f435842c0dc4c2` — تست قرارداد فرم‌ها و یکتایی اتاق
- `367131f3aeb543206e923882b99d3747dde54f55` و `2b238a9020902be4c3478cbeda0a8da5acec5857` — تنظیم مسیرها و targetهای formatter
- `581176586997afef4a9695e5063fa857bf68bc8f` — اصلاح مرز JSX کارت رزرو
- `aef486f072ff9ee744b0086745bed5ac2ccebd5e` — قالب‌بندی Oxfmt
- `f33ea98775f058377cd311a9520c0ee57bb7274a` — اصلاح قرارداد قدیمی سوییچر شعبه

### اعتبارسنجی روی HEAD بالا
- workflow قالب‌بندی فرانت‌اند `49607967003`: موفق.
- workflow تست `49607966906`: موفق؛ شامل PHPUnit کامل SQLite، یکپارچگی خرید، regression گردش‌کار، rollback/reapply مهاجرت‌ها، static quality، OpenAPI lint، تست‌های قراردادی فرانت‌اند، build فرانت‌اند و loyalty regression.
- آزمون مرورگر و Axe، آزمون inference/function calls مدل Qwen و round-trip فارسی Piper/Faster-Whisper در همان workflow: موفق.
- security audit `49607967261`: موفق.
- workflow MySQL 8.4 با شناسه `49607966999`: موفق؛ migrationها، suite کامل Laravel و rollback/reapply مهاجرت‌ها روی MySQL 8.4 تأیید شد.
- یک اجرای موقت پیش از اصلاح قرارداد قدیمی CoreWorkspace شکست خورد؛ آزمون روی HEAD نهایی `f33ea98` پس از اصلاح موفق شد.
- بازبینی بصری و تعاملی روی WAMP محلی کاربر در این محیط انجام نشده است.

### اقدام بعدی
1. کاربر شاخه `development` را روی WAMP به‌روز کند و کارت‌ها را در نمایش RTL دسکتاپ و موبایل بررسی کند.
2. باز و بسته‌شدن هر پنج فرم، بازشدن خودکار در خطای اعتبارسنجی و ثبت اتاق با شماره تکراری در همان شعبه را در دیتابیس محلی بررسی کند.
3. در صورت مشاهده ایراد بصری یا تعاملی در WAMP، مرحله بازتولید را ثبت و روی `development` اصلاح کند.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ هیچ داده عملیاتی یا migration تغییری نکرده است.


## یکسان‌سازی کارت‌های فرم‌دار در داشبوردهای کسب‌وکار — 2026-12-15

**شاخه:** `development`  
**HEAD ورودی:** `d1b8ee1764d282791aef83c98789c74ad6375bd8`  
**main هنگام شروع:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### پیاده‌سازی
- کامپوننت مشترک `BusinessTaskCard` اضافه شد. محتوا را به‌صورت بازگشتی بررسی می‌کند و تنها وقتی کارت حاوی فرم واقعی HTML است آن را به کارت جمع‌شونده تبدیل می‌کند.
- کارت‌های بدون فرم همان ظاهر و رفتار عادی خود را حفظ می‌کنند؛ کارت‌های آماری و فهرست‌های فاقد فرم به‌اشتباه جمع نمی‌شوند.
- عنوان و توضیح موجود کارت برای ردیف باز/بسته‌شدن استفاده می‌شود و محتوای فرم تا زمان درخواست کاربر مخفی است.
- فرم‌های داخل `TaskDisclosure` موجود دوباره در disclosure دیگری پیچیده نمی‌شوند.
- با وجود خطای اعتبارسنجی Inertia در صفحه، کارت‌های فرم‌دار باز می‌شوند تا پیام خطا و فیلدهای مربوطه پنهان نمانند.
- این الگو در صفحات عملیات زنده گیم‌نت، رزروها و صف انتظار، اقامت‌داری، رستوران، فروشگاه، تولید و عملیات مشترک Workspace فعال شد.
- endpointها، payloadها، قواعد اعتبارسنجی، سطح دسترسی، منطق مالی و دیتابیس تغییر نکردند.

### صفحات تحت پوشش
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `resources/js/pages/verticals/gaming/reservations/index.tsx`
- `resources/js/pages/verticals/gaming/waitlist/index.tsx`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `resources/js/pages/verticals/restaurant/live/index.tsx`
- `resources/js/pages/verticals/restaurant/reservations/index.tsx`
- `resources/js/pages/verticals/store/variants/index.tsx`
- `resources/js/pages/verticals/store/live/purchase-payments/index.tsx`
- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/components/workspaces/operations/operations-live-page.tsx`

### فایل‌های مشترک و تست
- `resources/js/components/workspaces/core/BusinessTaskCard.tsx` (جدید)
- `resources/js/components/workspaces/core/TaskDisclosure.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی
- تست قراردادی برای اطمینان از استفاده صفحات کسب‌وکار از wrapper مشترک و تشخیص کارت‌های حاوی فرم اضافه شد.
- نتیجه formatter، تست‌های CI، build و امنیت پس از اجرای workflow ثبت می‌شود.
- بازبینی ظاهری دسکتاپ/موبایل و RTL در WAMP محلی کاربر لازم است.

### اقدام بعدی
1. اجرای formatter و CI کامل روی commit این برش.
2. بازبینی کارت‌های چندفرمی، فرم‌های داخل پرونده‌ها و بازشدن خودکار در خطای اعتبارسنجی روی WAMP.
3. در صورت مشاهده کارت تو در تو یا فرم نامناسب برای جمع‌شدن، فقط همان ساختار با حفظ الگوی مشترک اصلاح شود.


### تکمیل رفتار کارت و حفظ عملیات سربرگ
- در کارت‌های فرم‌دار، عناصر عملیاتی موجود در `CardHeader` (مانند دکمه ویرایش یا افزودن) از کنترل باز/بسته‌شدن جدا نگه داشته می‌شوند و همچنان قابل کلیک هستند.
- محتوای عنوان و توضیح از سربرگ قبلی استخراج می‌شود و سربرگ اصلی حتی در ساختارهای JSX تو‌در‌تو دوباره نمایش داده نمی‌شود.
- فقط خطاهای اعتبارسنجی رندرشده در همان کارت باعث بازشدن خودکار آن کارت می‌شوند؛ خطای یک فرم دیگر، همه کارت‌های صفحه را باز نمی‌کند.
- نمایش `CardContent` و wrapperهای درونی به‌صورت بازگشتی حفظ می‌شود تا فرم‌ها و کامپوننت‌های داخل آن‌ها جابه‌جا یا حذف نشوند.


## پوشش سراسری کارت‌های عملیاتی فرم‌دار — ادامه تا 2026-12-15

**HEAD ورودی این مرحله:** `6bd295b4446c13ff712025fb1e193bd7cac9ff50`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### دامنهٔ تکمیل‌شده تا این checkpoint
- primitive مشترک `Card` اکنون فرم‌های درون کارت را شناسایی می‌کند؛ کارت‌های فاقد فرم ظاهر عادی خود را حفظ می‌کنند.
- پوشش workspace به شعب، اعضای شعبه، انتقال موجودی، بودجه‌ها، چک‌ها، یادآوری چک، Import/Export، حساب‌ها، دفترکل، وفاداری، حقوق و دستمزد، پیامک، فاکتور مالیاتی و وب‌هوک گسترش یافته است.
- بخش‌های عملیاتی قبلی شامل گیم‌نت، اقامت‌داری، رستوران، فروشگاه و تولید نیز از همان الگو استفاده می‌کنند.
- سربرگ فرم‌ها، توضیح و دکمه‌های عملیاتی خارج از کنترل کلیک باز/بسته‌شدن نگه داشته می‌شوند.
- خطاهای رندرشده در خود کارت باعث بازشدن همان کارت می‌شوند؛ خطای یک فرم نباید تمام کارت‌های صفحه را باز کند.
- تست‌های قراردادی برای wrapper سراسری، TaskDisclosure و صفحه‌های کسب‌وکار به‌روز شده‌اند.

### اصلاح CI
- `resources/js/components/ui/card.tsx` از targetهای formatter حذف شد؛ Oxfmt آن را با پیام ignored/excluded رد می‌کند.
- فهرست مسیرهای formatter و هر دو آرایهٔ target با تمام فایل‌های اجرایی تغییرکرده از مقایسهٔ `0c3caeb` تا HEAD تکمیل شدند.

### فایل‌های پوشش‌داده‌شده در این مرحله
- `resources/js/components/workspaces/core/BusinessTaskCard.tsx`
- `resources/js/components/workspaces/core/BusinessTaskSection.tsx`
- `resources/js/components/workspaces/core/OrganizationSection.tsx`
- `resources/js/components/workspaces/core/TaskDisclosure.tsx`
- `resources/js/pages/workspaces/api-tokens/index.tsx`
- `resources/js/pages/workspaces/bank-reconciliation/index.tsx`
- `resources/js/pages/workspaces/branches/index.tsx`
- `resources/js/pages/workspaces/branches/members/index.tsx`
- `resources/js/pages/workspaces/branches/reports/index.tsx`
- `resources/js/pages/workspaces/branches/transfers/index.tsx`
- `resources/js/pages/workspaces/budgets/index.tsx`
- `resources/js/pages/workspaces/cheques/aging.tsx`
- `resources/js/pages/workspaces/cheques/index.tsx`
- `resources/js/pages/workspaces/cheques/reminders.tsx`
- `resources/js/pages/workspaces/data-exchange/import.tsx`
- `resources/js/pages/workspaces/data-exchange/index.tsx`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `resources/js/pages/workspaces/financial-analytics/index.tsx`
- `resources/js/pages/workspaces/financial-balances/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `resources/js/pages/workspaces/loyalty/index.tsx`
- `resources/js/pages/workspaces/members/index.tsx`
- `resources/js/pages/workspaces/payroll/components.tsx`
- `resources/js/pages/workspaces/payroll/contract-revisions.tsx`
- `resources/js/pages/workspaces/payroll/index.tsx`
- `resources/js/pages/workspaces/sms/index.tsx`
- `resources/js/pages/workspaces/tax-invoices/index.tsx`
- `resources/js/pages/workspaces/webhooks/index.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`

### وضعیت آزمون
- workflow تست و build کامل روی HEAD جدید باید پس از اصلاح formatter نهایی شود.
- بازبینی تعاملی RTL در WAMP محلی هنوز لازم است.

### اقدام بعدی
1. اجرای مجدد formatter، تست‌های قراردادی، build، security audit و MySQL روی HEAD تازه.
2. بازبینی بصری فرم‌های چندگانه، header actionها، کارت‌های تو‌در‌تو و validation error.
3. به‌روزرسانی نتیجهٔ واقعی CI در checkpoint پس از پایان آن.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون merge.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge؛ هیچ داده عملیاتی یا migration تغییری نکرده است.

- صفحات «حافظه‌های مالیاتی» و «نمایش ارسال فاکتور» نیز به لیست formatter و پوشش کارت‌های فرم‌دار اضافه شدند.

## یکپارچه‌سازی کارت‌های فرم‌دار — ادامه تا 2026-12-15

**شاخه:** `development`  
**HEAD کدنویسی هنگام ثبت:** `e7a9fe58118d889fccb29763d53ae7a96ba0f348`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**سیاست ادغام:** هیچ PR یا merge انجام نشده است.

### کارهای تکمیل‌شده در این ادامه
- کارت‌های فرم‌دار با primitive مشترک `Card` و `BusinessTaskCard` به الگوی باز/بسته‌شونده یکسان متصل شدند؛ کارت فاقد فرم ظاهر عادی خود را حفظ می‌کند.
- برای کارت‌هایی که فرم HTML بیرون از کارت قرار دارد اما فیلدهای فرم درون کارت‌اند، prop صریح `forceCollapsible` افزوده شد؛ `OrganizationSection` در ساخت فضای کاری و ویرایش سازمان از آن استفاده می‌کند.
- کارت ساخت پیش‌نویس اصلاحیه حقوق، فیلترهای گزارش حقوق، ثبت ورودی کارکرد و فرم تنظیمات فضای کاری به `BusinessTaskSection` منتقل شدند.
- فرم‌های زمینه‌ای لغو/رد اصلاحیه و رد ورودی کارکرد به `TaskDisclosure` بازطراحی شدند؛ هنگام بازشدن فرم، بدنه برای ورود دلیل در ابتدا باز است.
- کارت‌های فرم‌دار امور مالی شخصی و پرداختنی‌ها نیز در آزمون قراردادی به استفاده از `SectionCard` یا `Card` مشترک مقید شدند.
- خطای JSX فرم ایجاد دسته‌بندی دفترکل برطرف شد و شرط مجوز `canManageWorkspaceWide` روی همان فرم حفظ شد.
- تشخیص خطای اعتبارسنجی کارت از کارت‌های تو‌در‌تو عبور نمی‌کند تا خطای یک فرم، کارت والد را بی‌دلیل باز نکند.
- import استفاده‌نشده `Filter` در گزارش‌های مالی حذف شد.

### فایل‌های کدنویسی مستقیم این مرحله
- `resources/js/components/ui/card.tsx`
- `resources/js/components/workspaces/core/BusinessTaskCard.tsx`
- `resources/js/components/workspaces/core/OrganizationSection.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/payroll/corrections/index.tsx`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`

### ثبت‌های شاخه
- `a452d858b6dcf0e59c3e0852f5625a9f70840788` — حفظ مجوز فرم دفترکل، مرز خطای کارت‌های تو‌در‌تو و حذف import بلااستفاده.
- `9411c90e78593d4b56cdb43deba21d4747caf38a` و `6986fe00bb0a074a735e150481f2e3818b491200` — commitهای خودکار formatter روی `development`.
- `f96e919ac48d7a499ff6d67875099025aace8ac3` — پوشش فرم‌های جامانده حقوق و تنظیمات.
- `e7a9fe58118d889fccb29763d53ae7a96ba0f348` — جمع‌شدن کارت‌های سازمانی داخل فرم والد.

### نتیجه آزمون در لحظه ثبت
- Security audit روی `e7a9fe58118d889fccb29763d53ae7a96ba0f348`: موفق.
- Formatter روی `e7a9fe58118d889fccb29763d53ae7a96ba0f348`: در حال اجرا.
- اجرای کامل MySQL روی `e7a9fe58118d889fccb29763d53ae7a96ba0f348`: در حال اجرا.
- workflow تست کامل روی `e7a9fe58118d889fccb29763d53ae7a96ba0f348`: در صف؛ اجرای قبلی روی commitهای واسط با push بعدی لغو شده است.
- اجرای formatter و security روی commitهای قبلی این زنجیره موفق بوده‌اند؛ نتیجه آن‌ها جایگزین تست commit نهایی محسوب نمی‌شود.
- اجرای دستی مرورگر در WAMP/RTL روی لپ‌تاپ کاربر انجام نشده است.

### اقدام بعدی
1. پیگیری workflowهای formatter، security، MySQL و تست کامل روی آخرین commit کدنویسی؛ رفع هر خطای واقعی و ثبت نتیجه.
2. تطبیق دوباره HEAD و وضعیت `main` و تکمیل checkpoint پس از پایان CI.
3. بازبینی بصری باز/بسته‌شدن، فرم‌های چندگانه، خطاهای اعتبارسنجی و RTL در WAMP محلی.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون merge.

## ادامهٔ یکپارچه‌سازی کارت‌های فرم‌دار — به‌روزرسانی 2026-12-15

**شاخه:** `development`  
**آخرین commit کدنویسی و قالب‌بندی‌شده:** `5db91c70b3d276289f195c3e656f1c24557431a0`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — دست‌نخورده.  
**سیاست:** بدون PR و بدون merge.

### ادامهٔ کار نسبت به checkpoint قبلی
- تمام کارت‌های متکی به `Card` مشترک، وقتی در درخت فرزندان خود فرم HTML دارند، به `TaskDisclosure` تبدیل می‌شوند؛ کارت‌های بدون فرم ظاهر معمولی قبلی را حفظ می‌کنند.
- `Card.forceCollapsible` و `BusinessTaskCard.forceCollapsible` برای کارت‌هایی اضافه شدند که کنترل‌های فرم داخل کارت‌اند اما عنصر `<form>` در والد صفحه است. این حالت در `OrganizationSection` استفاده شده است.
- فرم‌های ساخت/ویرایش سازمان، فرم تنظیمات فضای کاری، ثبت کارکرد، فیلتر گزارش حقوق، اصلاح حقوق و فرم‌های لغو/رد آن‌ها به رفتار جمع‌شونده یکسان منتقل شدند.
- امور مالی شخصی و پرداختنی‌ها نیز در آزمون قراردادی به کارت مشترک مقید شده‌اند.
- `TaskDisclosure` با `forceMount` محتوای بسته را mount‌شده نگه می‌دارد تا مقادیر فرم‌های uncontrolled با بستن کارت پاک نشوند.
- فرم ایجاد دسته‌بندی دفترکل مجوز `canManageWorkspaceWide` را حفظ می‌کند؛ خطاهای فرم تو‌در‌تو نیز کارت والد را بی‌دلیل باز نمی‌کنند.
- formatter خودکار، قالب‌بندی فایل‌های مشترک و تست‌ها را کامل کرد.

### فایل‌های مهم تغییرکرده
- `resources/js/components/ui/card.tsx`
- `resources/js/components/workspaces/core/BusinessTaskCard.tsx`
- `resources/js/components/workspaces/core/TaskDisclosure.tsx`
- `resources/js/components/workspaces/core/OrganizationSection.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/payroll/corrections/index.tsx`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`

### ثبت‌های مرتبط در development
- `a452d858b6dcf0e59c3e0852f5625a9f70840788` — اصلاح مجوز دفترکل و خطاهای کارت تو‌در‌تو.
- `f96e919ac48d7a499ff6d67875099025aace8ac3` — گسترش پوشش حقوق و تنظیمات.
- `e7a9fe58118d889fccb29763d53ae7a96ba0f348` — کارت‌های فرم سازمان.
- `4b55d63261b327556c1a3b75507024e7137fcc0f` — قالب‌بندی مؤلفه‌های کارت.
- `11643be8297028fc6eb2711ee7a24f746b3a183b` — حفظ مقادیر فرم هنگام بستن کارت.
- `5db91c70b3d276289f195c3e656f1c24557431a0` — commit خودکار formatter.

### آزمون‌ها و وضعیت واقعی
- Security audit روی `11643be8297028fc6eb2711ee7a24f746b3a183b`: موفق.
- Formatter روی همان commit: موفق؛ تغییرات قالب‌بندی در `5db91c70b3d276289f195c3e656f1c24557431a0` ثبت شد.
- PHPUnit کامل SQLite: موفق.
- SQLite purchase receipt integrity: موفق.
- آزمون زندهٔ Piper/Faster-Whisper فارسی: موفق.
- اجرای کامل MySQL روی `11643be8297028fc6eb2711ee7a24f746b3a183b`: در حال اجرا هنگام ثبت این checkpoint.
- regressionهای SQLite در مرحلهٔ اجرا هستند.
- اجرای تازهٔ tests روی `5db91c70b3d276289f195c3e656f1c24557431a0` در صف است؛ اجرای قبلی شامل jobهای browser/Qwen بود که هنگام ثبت commit قالب‌بندی جدید لغو و با HEAD جدید دوباره صف‌بندی شدند.
- بازبینی تعاملی ظاهری/RTL در WAMP محلی کاربر هنوز انجام نشده است.

### اقدام بعدی
1. پیگیری اجرای MySQL و regressionهای SQLite و workflow تست روی `5db91c70b3d276289f195c3e656f1c24557431a0`.
2. بررسی نتیجهٔ static quality، frontend contract tests و build؛ رفع خطاهای واقعی و اجرای مجدد روی HEAD نهایی.
3. به‌روزرسانی این checkpoint با نتایج نهایی و کنترل دوبارهٔ SHA شاخه‌ها.
4. بررسی بصری باز/بسته‌شدن، فرم‌های چندگانه، ماندگاری مقدارها و RTL در WAMP محلی.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون merge.

## نتیجهٔ نهایی یکپارچه‌سازی کارت‌های فرم‌دار — 2026-12-15

**شاخهٔ کد تأییدشده:** `development`  
**HEAD کد/تست‌شده:** `5915ddc35fe223b1f3d70834206de0d0821e85ea`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Merge / PR:** انجام نشده است.

### اصلاح نهایی بعد از checkpoint قبلی
- import جاافتادهٔ `BusinessTaskSection` در `resources/js/pages/workspaces/cheques/index.tsx` اضافه شد؛ خطاهای TypeScript مربوط به چهار استفادهٔ این صفحه رفع شدند.
- تست قراردادی کارت‌های سازمان به‌جای وابستگی به JSX تک‌خطی، با regex مقاوم در برابر قالب‌بندی چندخطی، `forceCollapsible` را بررسی می‌کند. شکست قبلی فقط از assertion شکننده بود؛ خودِ رفتار کارت درست بود.
- formatter خودکار آخرین commit را بررسی و با موفقیت تکمیل کرد؛ تغییر اضافی نیاز نبود.

### وضعیت CI روی HEAD کد `5915ddc35fe223b1f3d70834206de0d0821e85ea`
همهٔ workflowهای مرتبط با همین commit موفق شدند:
- Security audit: موفق.
- Formatter: موفق.
- تست‌های کامل SQLite / PHPUnit: موفق.
- SQLite purchase receipt integrity: موفق.
- SQLite workflow regression: موفق.
- SQLite migration rollback/reapply: موفق.
- TypeScript و static quality checks: موفق.
- OpenAPI lint: موفق.
- Frontend contract tests: **361 تست، 361 موفق، صفر شکست**.
- Frontend production build: موفق.
- SQLite loyalty regression: موفق.
- Browser / Assistant 4 و axe validation: موفق.
- Piper و Faster-Whisper round-trip فارسی: موفق.
- Qwen3.5 Persian inference و tool calls: موفق.
- Operations MySQL 8.4، تست کامل Laravel و migration rollback/reapply: موفق.

### نتیجهٔ کار UI
- کارت‌های فرم‌دار از primitive مشترک `Card` و `BusinessTaskCard` استفاده می‌کنند و با رفتار یکسان باز/بسته می‌شوند.
- کارت‌های بدون فرم ظاهر عادی خود را حفظ می‌کنند.
- فرم‌های سازمانی که فرم اصلی در والد است با `forceCollapsible` پوشش داده شده‌اند.
- فرم‌های باقی‌ماندهٔ حقوق و دستمزد، گزارش‌ها، تنظیمات، چک‌ها، امور مالی شخصی و پرداختنی‌ها پوشش داده شده‌اند.
- محتوای بستهٔ فرم‌ها mount باقی می‌ماند تا مقدارهای uncontrolled از بین نروند.
- خطاهای validation فقط کارت مربوطه را باز می‌کنند؛ کارت‌های تو‌در‌تو به‌اشتباه والد را باز نمی‌کنند.
- شرط مجوز فرم دسته‌بندی دفترکل حفظ شده است.

### فایل‌های مهم در این مجموعه
- `resources/js/components/ui/card.tsx`
- `resources/js/components/workspaces/core/BusinessTaskCard.tsx`
- `resources/js/components/workspaces/core/TaskDisclosure.tsx`
- `resources/js/components/workspaces/core/OrganizationSection.tsx`
- `resources/js/pages/workspaces/cheques/index.tsx`
- `resources/js/pages/workspaces/ledger/index.tsx`
- `resources/js/pages/workspaces/financial-reports/index.tsx`
- `resources/js/pages/workspaces/payroll/corrections/index.tsx`
- `resources/js/pages/workspaces/payroll/reports/index.tsx`
- `resources/js/pages/workspaces/payroll/time-entries/index.tsx`
- `resources/js/pages/workspaces/settings/edit.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `.github/workflows/ai-context-panel-format.yml`

### کار باقی‌مانده
- بازبینی تعاملی ظاهری/RTL و نگه‌داری مقدار فرم‌ها روی WAMP محلی کاربر هنوز از این محیط انجام نشده است و باید پس از pull کردن development بررسی شود.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون merge.



## اصلاح باز/بسته‌نشدن کارت‌های فرم‌دار — 2026-12-15

**شاخه:** development  
**HEAD قبل از اصلاح:** 4dcf0fd28975f19e2a5ee9e6f03c67ee153d5e05  
**main:** 07fe48ae9e334db1a9d4c89b1adb380a08eaf424 — بدون تغییر.  
**Merge / PR:** انجام نشده است.

### علت ریشه‌ای
- TaskDisclosure برای حفظ state فیلدها از CollapsibleContent با forceMount استفاده می‌کرد.
- در Radix Collapsible، forceMount باعث present ماندن محتوا می‌شود؛ در این وضعیت محاسبه داخلی hidden آن نیز محتوا را باز نگه می‌دارد. چون فرم باید برای حفظ مقدارها mount بماند، صرف اتکا به پنهان‌سازی داخلی Radix کافی نبود و کارت در حالت بسته همچنان دیده می‌شد.

### اصلاح انجام‌شده
- ویژگی hidden={!isOpen} به CollapsibleContent افزوده شد تا وضعیت واقعی کارت بر نمایش محتوا اعمال شود.
- ویژگی aria-hidden={!isOpen} اضافه شد تا محتوای بسته از درخت دسترس‌پذیری نیز کنار برود.
- forceMount حفظ شد؛ بنابراین فرم از DOM حذف نمی‌شود و مقدارهای uncontrolled هنگام بستن کارت باقی می‌مانند.
- تست قراردادی برای الزام هم‌زمان حفظ mount و پنهان‌سازی حالت بسته اضافه شد.

### فایل‌های تغییرکرده
- resources/js/components/workspaces/core/TaskDisclosure.tsx
- tests/Frontend/BusinessVerticals/vertical-contract.test.mjs

### نتیجهٔ تست
- تست‌های CI، TypeScript، formatter و build باید روی commit نهایی این اصلاح اجرا و نتیجهٔ واقعی در همین checkpoint ثبت شود.
- بازبینی تعاملی محلی در WAMP هنوز توسط کاربر انجام نشده است.

### اقدام بعدی
1. اجرای workflowهای development و بررسی نتیجهٔ تست قراردادها، TypeScript، formatter و build.
2. در صورت موفقیت، کنترل نهایی SHA شاخه‌ها و ثبت نتیجهٔ CI.
3. بررسی دستی باز و بسته‌شدن کارت و ماندگاری مقادیر فرم پس از دریافت آخرین development در WAMP.

**حاکمیت:** فقط development؛ main دست‌نخورده؛ بدون PR یا merge.

### Snapshot وضعیت CI هنگام آخرین بررسی — 2026-12-15
- Security audit روی commit کد/تست 01974c1dc54988e6109865263a137587ea05022d: موفق.
- Operations MySQL روی همان commit: در حال اجرا؛ هنوز نتیجه نهایی ثبت نشده است.
- workflow اصلی tests روی همان commit: در صف اجرا.
- workflow formatter روی همان commit: در صف؛ اجرای formatter مربوط به commit کد 76a4b61935a200129f433fcb8897ee4ac031f5e7 هنوز در حال اجرا بود.
- تا لحظه ثبت این وضعیت، شکست جدیدی از این workflowها گزارش نشده؛ موفقیت نهایی تست‌ها هنوز تأیید نشده است.
- commit 346bc45d6b9682e7111198197cae989ff5a2cb14 فقط checkpoint را پس از تغییرات کد/تست به‌روزرسانی کرده و تغییر اجرایی دیگری ندارد.

### به‌روزرسانی اجرایی CI پس از بررسی دقیق Radix — 2026-12-15
**آخرین HEAD شاخه هنگام ثبت:** `29f70badc85f1ecbd53c2f281d3fc83ed2e12d13`  
**commit کد اصلاح:** `76a4b61935a200129f433fcb8897ee4ac031f5e7`  
**commit تست قراردادی:** `01974c1dc54988e6109865263a137587ea05022d`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

- منبع کامپوننت Radix Collapsible بررسی شد: وقتی `forceMount` فعال است، محتوا در حالت بسته نیز present باقی می‌ماند؛ ویژگی `hidden={!isOpen}` صریح در `CollapsibleContent` نمایش را با state واقعی کنترل می‌کند، بی‌آنکه فرم unmount شود.
- Security audit برای commit تست 01974c1: موفق.
- اجرای formatter برای commit 01974c1: در حال اجرا؛ نتیجه نهایی ثبت نشده.
- اجرای Operations MySQL برای commit 01974c1: migrationهای MySQL 8.4 موفق؛ suite کامل Laravel در حال اجرا.
- اجرای workflow اصلی tests برای commit تست 01974c1: در صف.
- اجرای tests برای commit کد 76a4: suite کامل PHPUnit SQLite، purchase receipt integrity، SQLite workflow regression و migration rollback/reapply موفق؛ static quality در حال اجرا.
- تا لحظهٔ این ثبت، failure تازه‌ای در workflowهای جاری مشاهده نشد؛ نتیجه نهایی build/TypeScript/contract test و MySQL هنوز تأیید نشده است.
- آزمون تعاملی مرورگر روی WAMP محلی کاربر از این محیط انجام نشده است؛ بعد از pull کردن development باید کلیک باز/بسته و ماندگاری مقدار فرم به‌صورت واقعی بررسی شود.

**اقدام بعدی:** پیگیری workflowهای 01974c1، بررسی هر commit احتمالی formatter روی development، و ثبت نتیجه نهایی فقط پس از تکمیل اجراها.

**حاکمیت:** فقط development؛ main دست‌نخورده؛ بدون PR یا merge.

### Snapshot جدید تست‌ها — 2026-12-15
- در workflow tests روی commit کد `76a4b61935a200129f433fcb8897ee4ac031f5e7`، موارد زیر موفق شدند: full SQLite PHPUnit، purchase receipt integrity، SQLite workflow regression، migration rollback/reapply، static quality، OpenAPI lint و frontend contract tests.
- همان workflow در مرحلهٔ Build frontend است؛ این اجرای قدیمی‌تر، assertion افزوده‌شده در commit تست `01974c1dc54988e6109865263a137587ea05022d` را شامل نمی‌شود.
- workflow اصلی tests روی commit تست `01974c1dc54988e6109865263a137587ea05022d` هنوز در صف است؛ اجرای formatter برای همین commit هنوز ادامه دارد.
- اجرای MySQL 8.4 روی commit تست `01974c1dc54988e6109865263a137587ea05022d`: migrationها موفق و تست کامل Laravel در حال اجراست.
- Security audit روی `01974c1dc54988e6109865263a137587ea05022d` موفق است.
- تا این snapshot، خطای شکست جدیدی گزارش نشده است. build frontend، formatter و suite کامل MySQL/تست نهایی هنوز نتیجه نهایی ندارند.

### نتیجه نهایی CI اصلاح کارت‌های فرم‌دار — 2026-12-15
**شاخه:** development  
**HEAD قبل از ثبت این نتیجه:** `21e03e4f4d0849c0281c3c865d92e7d3aa821bb2`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**commit دقیق کد/تست اعتبارسنجی‌شده:** `01974c1dc54988e6109865263a137587ea05022d`.

همه workflowهای مرتبط روی commit `01974c1dc54988e6109865263a137587ea05022d` با موفقیت تکمیل شدند:
- Security audit / Dependency vulnerability audit: موفق.
- Formatter اختصاصی development / Oxfmt: موفق؛ مرحلهٔ commit formatter نیز موفق.
- Full SQLite PHPUnit suite: موفق.
- SQLite purchase receipt integrity: موفق.
- SQLite workflow regression: موفق.
- SQLite migration rollback/reapply: موفق.
- Static quality checks: موفق.
- OpenAPI lint: موفق.
- Frontend contract tests: موفق.
- Frontend production build: موفق.
- SQLite loyalty regression: موفق.
- Operations MySQL 8.4: migrations، full Laravel suite و migration rollback/reapply همگی موفق.
- Assistant4 browser و axe validation: موفق.
- Persian Piper / Faster-Whisper round-trip: موفق.
- Qwen3.5 Persian inference و tool calls: موفق.

### وضعیت نسخهٔ قابل دریافت محلی
- مقایسهٔ commit `01974c1` تا HEAD فعلی نشان داد تنها فایل تغییرکرده در commitهای بعدی `docs/DEVELOPMENT_CHECKPOINT.md` بوده است؛ کد اجرایی نهایی دقیقاً همان کد CI-تأییدشده است.
- اصلاح UI در `resources/js/components/workspaces/core/TaskDisclosure.tsx` شامل `forceMount` همراه با `hidden={!isOpen}` و `aria-hidden={!isOpen}` است؛ تست قراردادی همین رفتار را الزام می‌کند.
- نسخه برای دریافت و بررسی محلی روی `development` آماده است. اجرای تعاملی روی مرورگر و WAMP لپ‌تاپ کاربر هنوز باید روی همان سیستم انجام شود.

**اقدام بعدی:** دریافت fast-forward شاخهٔ development در `C:\\wamp64\\www\\lenya`، نصب dependencyهای frontend از lockfile، اجرای `npm run build` و بررسی دستی کارت‌ها.

**حاکمیت:** فقط development؛ main دست‌نخورده؛ بدون PR یا merge.

## انتقال پایان/تسویه نشست گیم‌نت از کارت ایستگاه — 2026-12-15

**شاخه:** `development`  
**HEAD کد/تست نهایی:** `6a29bd5425e359779ed3a7ffa70d7e1e6fc138f7`  
**commit قبل از فرمت نهایی:** `6faa8c58270ce71efe25248e5a5e338f31c0b919`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Merge / PR:** انجام نشده است.

### شرح تغییر
- در کارت هر ایستگاه دارای نشست فعال، دکمهٔ «توقف و پایان نشست» اضافه شد؛ بنابراین اپراتور برای پایان کار لازم نیست به پایین صفحه و فهرست نشست‌ها برود.
- دکمه پنجرهٔ Dialog راست‌به‌چپ و واکنش‌گرا را باز می‌کند و اطلاعات نشست، زمان زنده و برآورد لحظه‌ای هزینه را نشان می‌دهد.
- پیش از پایان، امکان افزودن خدمت جانبی و در دستگاه‌های billiard/playstation ثبت برنده و بازنده در همان پنجره در دسترس است.
- پایان نشست از همان endpoint فعلی Backend، با revision و idempotency key انجام می‌شود. محاسبه زمان و مبلغ نهایی همچنان سمت سرور باقی مانده است.
- پس از پاسخ سرور، پنجره باز می‌ماند و اطلاعات به‌روزشدهٔ صورتحساب، اقلام، مبلغ پرداخت‌شده و مانده را نمایش می‌دهد؛ پرداخت جزئی یا تسویه کامل در همان پنجره انجام می‌شود.
- پنجره پس از افزودن خدمت، پایان نشست یا پرداخت به کمک حفظ state باز می‌ماند تا گردش کار بین مراحل قطع نشود.
- کنترل دسترسی فعلی حفظ شده: پایان فقط با مجوز مدیریت، و پرداخت فقط با مجوز دریافت وجه در دسترس است؛ انتخاب حساب و دسته درآمد برای کاربران دارای مجوز مدیریت مالی الزامی باقی مانده است.
- برای کاربر فاقد مجوز مشاهده مالی، مبلغ‌ها در UI نمایش داده نمی‌شود و Backend همچنان مرجع محاسبه و اعتبارسنجی است.
- قرارداد تست فرانت‌اند برای وجود کنترل در کارت ایستگاه، Dialog، مسیرهای endpoint و حفظ state تقویت شد.

### فایل‌های تغییرکرده
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- همین checkpoint برای ثبت نتیجه و تحویل کار.

### نتایج واقعی اعتبارسنجی
- روی HEAD نهایی `6a29bd5425e359779ed3a7ffa70d7e1e6fc138f7`، workflow اجرای کامل tests با موفقیت تمام شد:
  - Full SQLite PHPUnit: موفق.
  - SQLite purchase receipt integrity: موفق.
  - SQLite workflow regression: موفق.
  - SQLite migration rollback/reapply: موفق.
  - Static quality checks: موفق.
  - OpenAPI lint: موفق.
  - Frontend contract tests: **361 موفق، صفر شکست**.
  - Frontend production build: موفق.
  - SQLite loyalty regression: موفق.
- روی commit قبل از فرمت نهایی `6faa8c58270ce71efe25248e5a5e338f31c0b919`:
  - Formatter توسعه: موفق.
  - Security/dependency audit: موفق.
  - Operations MySQL 8.4: migrations، full Laravel suite و migration rollback/reapply: موفق.
- مقایسهٔ `6faa8c5` تا `6a29bd5` نشان داد commit نهایی فقط تغییرات قالب‌بندی formatter در همان دو فایل بالا دارد؛ کد اجرایی جدید دیگری به آن افزوده نشده است.
- آزمون تعاملی واقعی روی WAMP/مرورگر لپ‌تاپ کاربر از این محیط قابل اجرا نبود؛ بنابراین ظاهر نهایی و کلیک‌های واقعی در سیستم محلی هنوز باید بررسی شوند. workflow مرورگر مستقل در اجرای نهایی این مأموریت اجرا نشده/skip بوده و نباید به‌عنوان آزمون بصری این صفحه تلقی شود.

### وضعیت تحویل
- نسخهٔ آمادهٔ دریافت برای آزمایش محلی روی `development` است.
- در local repo کاربر، پیش از pull باید `git status --short --branch` بررسی شود؛ هیچ فایل محلی را reset، stash یا حذف نکن.
- پس از تأیید working tree تمیز، دریافت با fast-forward و اجرای `npm ci`، `npm run build` و `php artisan optimize:clear` انجام شود.
- آزمایش سناریو: شروع یک نشست آزمایشی روی ایستگاه آزاد؛ کلیک دکمه توقف در همان کارت؛ افزودن خدمت آزمایشی در صورت نیاز؛ ثبت پایان؛ کنترل بازشدن مرحله تسویه؛ ثبت پرداخت یا تسویه کامل و تأیید آزادشدن ایستگاه و به‌روزشدن صورتحساب از Backend.

**اقدام بعدی:** دریافت HEAD نهایی `6a29bd5425e359779ed3a7ffa70d7e1e6fc138f7` در `C:\\wamp64\\www\\lenya` و آزمون دستی همین مسیر در مرورگر محلی. هر خطای واقعی حاصل از آزمایش محلی باید با همین checkpoint و روی development ادامه یابد.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge.


## اصلاح گردش پایان نشست و ثبت روش دریافت وجه — 2026-12-15

**شاخه:** `development`  
**HEAD پایه:** `d9b1902c1d3975121592daba35baba4e5894cd81`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Merge / PR:** انجام نشده است.

### علت‌های فنی بررسی‌شده
- پایان نشست، endpoint مستقل از پرداخت است: Backend وضعیت نشست را `completed` می‌کند و فاکتور را می‌سازد؛ پرداخت فقط با endpoint پرداخت صورتحساب ثبت می‌شود. بنابراین نمایش «پرداخت‌نشده» بعد از پایان نشست تا زمان ثبت وجه، وضعیت حسابداری صحیح است.
- فهرست داده‌ی صفحه فقط ۱۰۰ نشست آخر به‌علاوه نشست‌های فعال را برمی‌گرداند. نشست فعال پس از پایان از بخش active خارج می‌شد و ممکن بود با عبور از پنجره‌ی ۱۰۰تایی از props صفحه حذف شود؛ پنجره‌ی بازشده هم نشست را صرفاً با شناسه از همین آرایه پیدا می‌کرد.
- اطلاعات روش دریافت در رکورد پرداخت از حساب مالی انتخاب‌شده (نوع cash/bank/wallet/other) قابل بازیابی است؛ UI قبلی فقط مبلغ و سند دفترکل را نشان می‌داد و نوع/نام حساب را نمایش نمی‌داد.

### اصلاحات این برش
- نگهداری Snapshot محلی نشست انتخاب‌شده و همگام‌سازی آن با props پاسخ Inertia پس از افزودن خدمت، پایان نشست و پرداخت.
- پاک‌سازی هم‌زمان شناسه و Snapshot پنجره هنگام بستن.
- اضافه‌شدن آخرین ۱۰۰ نشست تکمیل‌شده به payload عملیاتی، مستقل از ۱۰۰ نشست اخیر، تا نشست تازه‌پایان‌یافته پس از انتقال وضعیت از active از دست نرود.
- نمایش روشن «روش دریافت وجه و حساب مقصد» در پنجره‌ی تسویه و مشخص‌کردن نوع حساب در گزینه‌ها: نقدی، حساب بانکی، کیف پول و سایر.
- اضافه‌شدن روش دریافت و نام حساب مقصد به سابقه‌ی هر پرداخت برای کاربران دارای مجوز مشاهده مالی؛ برای کاربران فاقد مجوز، جزئیات مالی همچنان پنهان می‌ماند.
- توسعه تست Feature برای چرخه پایان نشست → فاکتور پرداخت‌نشده → تسویه و نمایش روش دریافت؛ توسعه تست قراردادی فرانت‌اند برای نگهداری نشست و کنترل‌های روش پرداخت.

### فایل‌های تغییرکرده
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `app/Services/Gaming/GamingCenterService.php`
- `tests/Feature/Gaming/GamingSessionWorkflowTest.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی
- وضعیت اجرای تست‌ها و build این برش پس از commit در ادامه‌ی همین Checkpoint ثبت خواهد شد.
- آزمون تعاملی روی مرورگر و WAMP محلی کاربر از این محیط قابل اجرا نیست؛ باید پس از دریافت نسخه‌ی جدید روی سیستم محلی آزمایش شود.

**اقدام بعدی:** اجرای CI روی HEAD جدید؛ بررسی SQLite PHPUnit، تست Feature گیم‌نت، تست‌های قراردادی Frontend، build، formatter، MySQL و Security audit. سپس دریافت fast-forward روی `C:\\wamp64\\www\\lenya` و آزمون سناریوی PC در همان پنجره.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge.


## رفع صفحه سفید پایان نشست و تثبیت مسیر پرداخت در بخش نشست‌ها — 2026-12-15

**شاخه:** `development`  
**HEAD پایه:** `f4a50823ca42917fbe1b964582b06e82541b5682`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Merge / PR:** انجام نشده است.

### بررسی و علت‌یابی
- ذخیره نتیجه برنده/بازنده برای نشست‌های بیلیارد و پلی‌استیشن در Backend با تست Feature موجود موفق است؛ پایان نشست PC نیز فاکتور را ایجاد و ایستگاه را آزاد می‌کند.
- CI روی commit قالب‌بندی‌شده `f4a50823` فقط به‌دلیل یک assertion حساس به whitespace در تست Frontend شکست خورد؛ formatter عبارت `account.type` را به چند خط شکسته بود. خود تست‌های Backend، تست‌های workflow و MySQL روی برش قبلی موفق بودند.
- برای حذف ریسک تغییر ناگهانی شاخه رندر پنجره حین refresh Inertia، Snapshot نشست انتخاب‌شده اکنون نسبت به نسخه prop موقت اولویت دارد.
- بعد از پاسخ موفق پایان نشست، پنجره بسته می‌شود و کاربر مستقیم به صفحه نشست‌ها می‌رود؛ همان‌جا نشست تکمیل‌شده با فاکتور پرداخت‌نشده و کنترل ثبت پرداخت نمایش داده می‌شود. هیچ پرداخت خودکاری انجام نمی‌شود و ثبت وجه همچنان فقط با اقدام صریح کاربر و کنترل‌های مالی فعلی صورت می‌گیرد.
- صفحه نشست‌ها به شناسه پایدار `gaming-sessions` مجهز شد تا پس از هدایت، به فهرست پرداخت هدایت/اسکرول شود.

### فایل‌های تغییرکرده
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Feature/Gaming/GamingSessionWorkflowTest.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- همین Checkpoint.

### تست‌های افزوده/اصلاح‌شده
- تست UI قرارداد: Snapshot اولویت‌دار، بستن Dialog پس از موفقیت، هدایت به صفحه نشست‌ها، ماندگاری بخش پرداخت در نشست‌ها و نوع حساب دریافت.
- تست Feature PC: پس از پایان و ایجاد فاکتور پرداخت‌نشده، صفحه Inertia عملیات باید بدون خطا render شود.
- تست Feature بیلیارد و پلی‌استیشن: پس از ثبت برنده/بازنده و پایان نشست، صفحه Inertia باید بدون خطا render شود.
- assertion مربوط به نوع حساب در تست UI برای line wrapping formatter مقاوم شد.

### اعتبارسنجی
- CI جدید برای این commit پس از ثبت اجرا می‌شود؛ نتایج SQLite PHPUnit، workflow regression، Frontend contracts، production build، MySQL 8.4، formatter و security audit باید پیش از تحویل محلی ثبت شوند.
- اجرای واقعی مرورگر و WAMP کاربر از این محیط ممکن نیست؛ پس از دریافت باید مسیر PC و بیلیارد/PlayStation در مرورگر محلی تأیید شود.

**اقدام بعدی:** اجرای CI روی HEAD جدید و اصلاح هر شکست؛ سپس دریافت fast-forward در `C:\\wamp64\\www\\lenya` و آزمون سناریوی stop → ثبت نتیجه (در صورت نیاز) → انتقال به نشست‌ها → پرداخت فاکتور.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge.

- پوشش تست مسیر دقیق هدایت پس از پایان نیز افزوده شد: route `workspaces.gaming.sessions` پس از پایان PC و پس از ثبت نتیجه بیلیارد/پلی‌استیشن باید با موفقیت render شود.


## رفع صفحه سفید پایان نشست با هدایت اتمیک به فهرست پرداخت — 2026-12-15

**شاخه:** `development`  
**HEAD پایه:** `d91a725da1ce414c55aa36c10d0cbec068dca4fd`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Merge / PR:** انجام نشده است.

### اصلاح
- علت ناپایداری مسیر رابط کاربری، ترکیب `preserveState: true` با شروع یک `router.visit` دوم داخل callback موفق درخواست پایان بود؛ این کار می‌توانست Dialog و صفحهٔ قبلی را در طول دو انتقال Inertia نگه دارد.
- Backend اکنون پاسخ پایان نشست را مستقیماً به Route رسمی `workspaces.gaming.sessions` هدایت می‌کند؛ بنابراین فقط یک انتقال Inertia رخ می‌دهد و state صفحهٔ عملیات به صفحهٔ نشست‌ها نشت نمی‌کند.
- فرانت‌اند دیگر درخواست navigation دوم ایجاد نمی‌کند؛ بعد از بارگذاری موفق صفحهٔ نشست‌ها فقط ناحیهٔ `gaming-sessions` را به دید می‌آورد.
- منطق ثبت برنده/بازنده، افزودن خدمات جانبی، محاسبه سمت سرور و ثبت وجه تغییر نکرده است.
- فاکتور بعد از اتمام همچنان عمداً `open` و پرداخت‌نشده می‌ماند؛ این وضعیت خطا نیست. صفحهٔ نشست‌ها باید فاکتور را برای ثبت پرداخت صریح نشان دهد.
- تست‌های Feature اکنون مقصد Redirect PC و بیلیارد/PlayStation و وجود فاکتور `open` را بررسی می‌کنند. تست قراردادی فرانت‌اند نیز نبود navigation دوم و preserveState در handler پایان را الزام می‌کند.

### فایل‌های تغییرکرده
- `app/Http/Controllers/Workspaces/GamingCenterController.php`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Feature/Gaming/GamingSessionWorkflowTest.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اعتبارسنجی
- اجرای CI برای commit اصلاحی پس از ثبت تغییرات در حال انتظار است.
- آزمون تعاملی روی مرورگر/WAMP محلی کاربر از این محیط قابل اجرا نیست؛ باید پس از دریافت نسخهٔ جدید در سیستم محلی تأیید شود.

**اقدام بعدی:** اجرای کامل workflowهای tests، MySQL 8.4، formatter و security audit؛ سپس pull کردن fast-forward شاخهٔ development و آزمون PC، بیلیارد و پلی‌استیشن از پنجرهٔ پایان تا صفحهٔ پرداخت.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge.


## آخرین نقطه ادامه — پایان نشست گیم‌نت — 2026-12-15 22:08 UTC

**شاخه:** `development`  
**آخرین HEAD بررسی‌شده:** `b77b882752bc7fedc98791e6011ed043537c7249`  
**زنجیره اصلاح:** `d91a725` → `50402774` → `73020131` → `23607e1c` → `b77b8827`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — تأییدشده بدون تغییر.  
**Merge / PR:** هیچ‌کدام ایجاد یا ادغام نشده‌اند.

### وضعیت دقیق کار
- پایان نشست اکنون از Backend مستقیماً به route نام‌گذاری‌شده `workspaces.gaming.sessions` Redirect می‌کند.
- handler فرانت‌اند پایان نشست دیگر `preserveState` و navigation دوم `router.visit` ندارد؛ بعد از بارگذاری موفق صفحه نشست‌ها صرفاً روی `#gaming-sessions` اسکرول می‌کند.
- پایان نشست، ثبت برنده/بازنده (برای بیلیارد و پلی‌استیشن)، ایجاد فاکتور، و ثبت پرداخت همچنان عملیات تفکیک‌شده‌اند.
- فاکتور دارای مبلغ مثبت پس از پایان باید `open` باشد؛ پرداخت فقط با اقدام صریح اپراتور ثبت می‌شود.
- آخرین commit قالب‌بندی `b77b8827` فقط import مربوط به Controller را در تست قرارداد به شکل چندخطی تغییر داد؛ Oxfmt و مرحله ثبت commit موفق شدند.

### تست‌ها و CI
- `tests` روی commit `7302013178a8968616e685a7fbd4932822210eb2`:
  - Full SQLite PHPUnit: موفق.
  - SQLite purchase-receipt integrity: موفق.
  - SQLite workflow regression: موفق.
  - SQLite migration rollback/reapply: موفق.
  - Static quality checks و Frontend build: در آخرین بررسی در حال اجرا.
- `operations-mysql` روی همان commit:
  - اجرای migrationهای MySQL 8.4: موفق.
  - Full Laravel suite روی MySQL 8.4: در آخرین بررسی در حال اجرا.
- `security-audit` روی `73020131` و `23607e1c`: موفق.
- Formatter روی `23607e1c`: موفق؛ commit قالب‌بندی روی development با موفقیت ثبت شد.
- اجرای مجدد `tests` روی HEAD نهایی `b77b8827`: ایجاد شده و در آخرین بررسی pending بود؛ باید نتیجهٔ آن بازبینی شود.
- اجرای Browser/WAMP واقعی در سیستم محلی کاربر از این محیط انجام نشده است.

### فایل‌های این اصلاح
- `app/Http/Controllers/Workspaces/GamingCenterController.php`
- `resources/js/pages/verticals/gaming/live/index.tsx`
- `tests/Feature/Gaming/GamingSessionWorkflowTest.php`
- `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### اقدام بعدی
1. وضعیت نهایی runهای `49658642038` (SQLite/static/build)، `49658642056` (MySQL 8.4) و `49659255288` (tests روی HEAD قالب‌بندی‌شده) را بررسی و نتیجه را همین‌جا ثبت کن.
2. اگر تستی شکست خورد، job log و گام شکست را بررسی و فقط همان مشکل را روی `development` رفع کن.
3. پس از تأیید CI، کاربر می‌تواند HEAD فعلی development را با fast-forward دریافت و سناریوهای PC، بیلیارد و پلی‌استیشن را در مرورگر WAMP آزمایش کند.

**حاکمیت:** فقط `development`؛ `main` دست‌نخورده؛ بدون PR یا merge.


### تکمیل وضعیت اجرای CI — 2026-12-15 22:10 UTC
- اجرای `development-frontend-format` با شناسه `49658876298` روی commit `23607e1c`: موفق؛ Oxfmt و commit قالب‌بندی به `b77b8827` هر دو موفق.
- اجرای `security-audit` با شناسه `49658876243` روی `23607e1c`: موفق.
- اجرای `tests` با شناسه `49658642038` روی `73020131`: مراحل full SQLite PHPUnit، purchase-receipt integrity، workflow regression، rollback/reapply migration، static quality، OpenAPI lint، Frontend contracts، frontend build و loyalty regression همگی موفق شدند. اجرای workflow پس از پایان این مراحل در cleanup متوقف و به‌عنوان cancelled ثبت شد؛ هیچ گام تستی شکست نخورده بود.
- اجرای `operations-mysql` با شناسه `49658642056` روی `73020131`: migrationهای MySQL 8.4 موفق؛ full Laravel suite هنوز در حال اجرا بود.
- اجرای مجدد `tests` با شناسه `49659255288` روی commit `b77b8827`: از صف خارج شد؛ full SQLite PHPUnit در آخرین بررسی در حال اجرا بود.
- آخرین HEAD قبل از این ثبت: `534f85f3b4c8bd12140250d26821327794360c3d`. این به‌روزرسانی فقط مستندات Checkpoint را تغییر می‌دهد.
- `main` همچنان روی `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` بدون تغییر؛ هیچ PR یا merge انجام نشده است.

## مأموریت اصلاح فرم رزرو هتل و راهنمای ساخت حساب مالی — 2026-12-15

**دستیار:** مونرو  
**شاخه اختصاصی:** `feature/hotel-reservation-payment-account-guide`  
**مبنای شاخه هنگام ایجاد:** `development` در commit `6a29bd5425e359779ed3a7ffa70d7e1e6fc138f7`  
**آخرین HEAD توسعه در زمان ثبت این checkpoint:** `d9b1902c1d3975121592daba35baba4e5894cd81`  
**HEAD کد این مأموریت پیش از ثبت checkpoint:** `a385a57fb7dac0416aac2f8763cca11875915a75`  
**main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.  
**Merge / Rebase / PR:** انجام نشده است.

### وضعیت اجرا
- شاخه از آخرین `development` موجود هنگام شروع ساخته شد. پس از ساخت شاخه، development فقط با یک commit مستندسازی جلو رفت؛ مقایسهٔ commitها نشان می‌دهد از زمان ایجاد شاخه، تنها فایل تغییرکرده روی development برابر `docs/DEVELOPMENT_CHECKPOINT.md` بوده و فایل اجرایی دیگری تغییر نکرده است.
- برای جلوگیری از حذف وضعیت مأموریت اخیر گیم‌نت، آخرین نسخهٔ checkpoint در development پیش از افزودن این بخش به شاخه اختصاصی منتقل شد؛ محتوای مأموریت‌های قبلی نگه داشته شد.
- پیاده‌سازی فرم پیش‌پرداخت و مسیر راهنمای حساب انجام شده، اما این مأموریت هنوز **آمادهٔ ادغام اعلام نمی‌شود**؛ اجرای تست‌های خودکار و تست تعاملی باقی مانده است.

### شرح تغییرات انجام‌شده
- فرم رزرو فقط یک `MoneyInput` برای پیش‌پرداخت دارد؛ نمایش تکراری مبلغ از پیش‌نمایش پایه حذف شد.
- `showTomanEquivalent` فعال است. مقدار ورودی بدون تبدیل، در واحد اصلی فضای کاری به `deposit_amount` فرستاده می‌شود؛ تبدیل نمایشی تومان از پیاده‌سازی موجود `MoneyInput` و منطق عددصحیح آن استفاده می‌کند و منطق تبدیل موازی یا ممیز شناور جدیدی اضافه نشده است.
- فهرست حساب‌های قابل انتخاب با ارز فضای کاری و محدودهٔ شعبه (حساب همان شعبه یا حساب سراسری) فیلتر می‌شود. در صورت وجود حساب، انتخاب عادی نمایش داده می‌شود و Popup راهنما نمایش داده نمی‌شود.
- در حالت نبود حساب سازگار، پیام راهنما و دکمهٔ بازکردن Dialog نمایش داده می‌شود. Dialog از primitive موجود Radix استفاده می‌کند تا Escape، کنترل فوکوس و بستن استاندارد را حفظ کند؛ اندازه برای موبایل و دسکتاپ محدود شده است.
- پیش از انتقال، تاریخ‌ها، اتاق و تعرفه، اطلاعات مهمان، نرخ مالیات، مبلغ و حساب پیش‌پرداخت در `sessionStorage` همان تب ذخیره می‌شود. پیش‌نویس اعتبارسنجی ساختاری دارد، پس از ۳۰ دقیقه منقضی می‌شود و بعد از بازیابی حذف می‌شود.
- پس از بازگشت، اتاق و تعرفه با درخواست تازهٔ بررسی ظرفیت اعتبارسنجی می‌شوند؛ انتخاب قبلی فقط در صورت موجودبودن مجدد حفظ می‌شود. حساب تازه‌ساخته‌شده در صورت حضور در فهرست فعال و سازگار خودکار انتخاب می‌شود؛ در غیر این صورت کاربر پیام مناسب می‌بیند و می‌تواند حساب دیگری انتخاب کند.
- ایجاد حساب از همان مسیر موجود `workspaces.financial-accounts.index/store` استفاده می‌کند. مسیر بازگشت فقط در صورت مطابقت با همان workspace، مسیر رزرو و شعبهٔ فعال پذیرفته می‌شود؛ scheme، host، userinfo و fragment رد می‌شوند تا open redirect ایجاد نشود.
- صفحهٔ حساب‌های مالی، پس از ساخت حساب یا لغو ساخت، لینک واضح بازگشت به فرم رزرو نشان می‌دهد. جریان معمول ساخت حساب بدون `return_to` رفتار قبلی `back()` را حفظ می‌کند.
- بازگشت فرم را ارسال نمی‌کند. ثبت رزرو فقط با اقدام کاربر انجام می‌شود و کنترل‌های موجود سمت سرور و idempotency حفظ شده‌اند.
- اگر کاربر مجوز عملیات مالی نداشته باشد، ثبت پیش‌پرداخت با پیام دسترسی متوقف می‌شود و Popup ساخت حساب به‌اشتباه او را وارد مسیر غیرقابل‌دسترسی نمی‌کند.
- انتخاب حسابی که از فهرست فعال/مجاز خارج شود در UI پاک می‌شود؛ اعتبارسنجی نهایی همچنان در Backend انجام می‌شود.

### فایل‌های تغییرکرده
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `app/Http/Controllers/Workspaces/WorkspaceFinancialAccountController.php`
- `resources/js/pages/workspaces/financial-accounts/index.tsx`
- `tests/Frontend/Financial/money-input.test.mjs`
- `tests/Feature/Financial/FinancialAccountTest.php`
- `docs/DEVELOPMENT_CHECKPOINT.md` — همین بخش به انتهای checkpoint اضافه شده است.

### Commitهای این مأموریت
- `c5a3ba8bfc600aeaf8e357e6a87e6d299dd0910a` — پیاده‌سازی اولیهٔ فیلد یکتا، راهنما، حفظ پیش‌نویس و تست‌ها.
- `31179753e0f48b293e52beb8bf226530ecb1381b` — کنترل مجوز پیش‌پرداخت و اصلاح قرارداد تست/اعتبارسنجی مسیر بازگشت.
- `a385a57fb7dac0416aac2f8763cca11875915a75` — بهبود واکنش‌گرایی Dialog و راهنمای دسترسی در صفحه حساب‌ها.
- Commit به‌روزرسانی checkpoint پس از این بخش ثبت می‌شود؛ HEAD نهایی شاخه در GitHub باید پس از update بررسی شود.

### نتایج واقعی تست و اعتبارسنجی
- تست جدید فرانت‌اند به `tests/Frontend/Financial/money-input.test.mjs` افزوده شده است؛ **اجرا نشده**.
- تست یکپارچهٔ PHP برای بازگشت امن، ایجاد حساب IRR و ردکردن URL خارجی به `tests/Feature/Financial/FinancialAccountTest.php` افزوده شده است؛ **اجرا نشده**.
- `fetch_commit_workflow_runs` برای commit کد نتیجه‌ای برنگرداند و status check ثبت‌شده‌ای برای commit شاخه موجود نبود. علت قابل مشاهده: workflow اصلی `tests.yml` شاخه‌های `main`، `development`، `feat/**` و چند شاخهٔ مشخص را پوشش می‌دهد، اما نام شاخهٔ این مأموریت `feature/**` است؛ بنابراین push فعلی CI خودکار را فعال نکرده است.
- تلاش برای clone شاخه به محیط موقت جهت اجرای تست محلی با خطای DNS در دسترسی به `github.com` متوقف شد. در این محیط تست‌های PHPUnit، TypeScript، frontend contract، build و مرورگر اجرا نشدند.
- بررسی ایستای امنیتی انجام شد: مسیر بازگشت به همان workspace و branch فعال محدود است؛ مسیر خارجی پذیرفته نمی‌شود؛ پیش‌نویس فقط در sessionStorage و با عمر محدود نگه داشته می‌شود؛ بازگشت موجب submit خودکار یا ثبت تراکنش نمی‌شود. این بررسی جایگزین تست اجرایی یا audit وابستگی‌ها نیست.
- هیچ تستی که اجرا نشده، موفق اعلام نشده است.

### کارهای باقی‌مانده
1. اجرای `npm run test:frontend:contracts` و تأیید تست جدید و قراردادهای موجود.
2. اجرای `npm run types:check`، `npm run check` و `npm run format:check:changed`؛ رفع خطاهای واقعی و ثبت نتیجه.
3. اجرای `npm run build`.
4. اجرای تست‌های مرتبط PHP، حداقل `tests/Feature/Financial/FinancialAccountTest.php` و `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php`.
5. اجرای audit وابستگی‌های Composer و npm و بررسی مجوزهای عملیات مالی.
6. آزمون تعاملی در مرورگر روی حالت بدون حساب، یک حساب، چند حساب، لغو ساخت، ایجاد حساب، حساب غیرفعال/حذف‌شده، و نمایش موبایل/دسکتاپ؛ کنترل فوکوس و Escape نیز بررسی شود.
7. پس از اتمام، نتایج واقعی همین بخش تکمیل و checkpoint دوباره به‌روز شود.

**اقدام بعدی دقیق:** به آخرین HEAD همین شاخه برگرد، فایل‌های تغییرکرده را بازبینی کن، سپس تست‌های frontend و PHP و TypeScript/build را در محیطی که dependencyها در دسترس‌اند اجرا کن؛ بر اساس خروجی واقعی رفع اشکال کن. تا زمان تأیید تست‌ها، شاخه فقط برای ادامهٔ توسعه و بازبینی فنی نگه داشته شود.

**حاکمیت:** فقط `feature/hotel-reservation-payment-account-guide`؛ به `development` یا `main` merge/rebase نشود؛ `main` دست‌نخورده بماند؛ PR ساخته نشود مگر با اجازهٔ صریح مالک.


## پیگیری و اعتبارسنجی نهایی مأموریت رزرو هتل — 2026-12-15

**شاخه اختصاصی:** `feature/hotel-reservation-payment-account-guide`  
**آخرین commit کد و تست تأییدشده در CI:** `ffb1f80cf911656b6eff623f23323ab841435d93`  
**HEAD شاخه پیش از این ثبت Checkpoint:** `ffb1f80cf911656b6eff623f23323ab841435d93`  
**آخرین HEAD شاخه development هنگام این بررسی:** `f4a50823ca42917fbe1b964582b06e82541b5682`  
**HEAD شاخه main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.

### وضعیت شاخه و مقایسه با development
- شاخهٔ این مأموریت از merge-base برابر `6a29bd5425e359779ed3a7ffa70d7e1e6fc138f7` مستقل مانده است.
- مقایسهٔ فعلی با development: این شاخه ۹ commit جلو و ۳ commit عقب است. تغییرات توسعه پس از merge-base مربوط به گیم‌نت و Checkpoint آن هستند: `app/Services/Gaming/GamingCenterService.php`، `resources/js/pages/verticals/gaming/live/index.tsx`، `tests/Feature/Gaming/GamingSessionWorkflowTest.php`، `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs` و `docs/DEVELOPMENT_CHECKPOINT.md`.
- این تغییرات در حوزهٔ مأموریت حاضر نیستند؛ برای حفظ جدایی شاخه و جلوگیری از تغییرات خارج از دامنه، هیچ merge، rebase یا cherry-pick انجام نشده است.
- شاخهٔ main تغییر نکرده و هیچ PR یا mergeای ساخته/اجرا نشده است.

### اصلاحات تکمیلی پس از Checkpoint اولیه
- بازیابی پیش‌نویس تا زمان موفقیت بررسی دوبارهٔ ظرفیت، اطلاعات ذخیره‌شده را حفظ می‌کند. در شکست درخواست ظرفیت، داده‌های بازیابی‌شده از بین نمی‌روند و با بارگذاری دوباره امکان تلاش مجدد وجود دارد.
- پس از بازیابی موفق، کلید پیش‌نویس از sessionStorage و پارامترهای موقت از نشانی صفحه پاک می‌شوند؛ پیش‌نویس خراب، منقضی یا غیرقابل‌خواندن نیز به‌صورت امن مدیریت می‌شود.
- تست قراردادی فرانت‌اند به‌جای بررسی رشتهٔ escape‌شده، خودِ بخش پیش‌نمایش پایه را کنترل می‌کند تا عدم تکرار مبلغ پیش‌پرداخت را واقعی‌تر بررسی کند؛ همچنین ارسال مقدار اصلی ارز فضای کاری را کنترل می‌کند.
- مسیرهای CI برای `feature/**` به workflowهای `tests.yml`، `operations-mysql.yml` و `security-audit.yml` اضافه شدند. Workflow فرمت نیز شاخهٔ اختصاصی این مأموریت را پوشش می‌دهد تا formatter و تست‌ها روی push اجرا شوند.
- بازبینی منطق سرور تأیید کرد پیش از ثبت دفترکل، حساب پیش‌پرداخت باید متعلق به tenant و workspace جاری، فعال، هم‌ارز ارز رزرو و متعلق به همان شعبه یا سراسری باشد؛ مجوز `finance.manage` نیز سمت سرور اعمال می‌شود.
- در تست یکپارچهٔ ساخت حساب، دو خطای مربوط به بازیابی رکورد و نوع شیء نتیجه اصلاح شدند؛ نسخهٔ نهایی تست داخل اجرای کامل PHPUnit با موفقیت گذشت.

### نتایج نهایی CI روی commit کد `ffb1f80cf911656b6eff623f23323ab841435d93`
- **SQLite PHPUnit:** موفق — ۱٬۲۱۹ تست، ۱۰٬۲۵۳ assertion، ۱۳ مورد Skip؛ بدون خطا.
- **تست‌های رگرسیون SQLite:** موفق؛ تست‌های یکپارچگی مالی/عملیاتی، جریان Hospitality، migration rollback/reapply و Loyalty تکمیل شدند. تست Loyalty نیز ۸ مورد و ۵۷ assertion موفق داشت.
- **Static quality و PHPStan / TypeScript:** موفق.
- **Frontend contract tests:** موفق.
- **Build فرانت‌اند:** موفق.
- **OpenAPI lint:** موفق.
- **فرمت Frontend با Oxfmt:** موفق؛ اجرای formatter در شاخهٔ اختصاصی با موفقیت انجام شد.
- **MySQL 8.4:** موفق — ۱٬۲۱۸ تست موفق، ۱ مورد Skip و ۹٬۷۲۰ assertion؛ migrationها و rollback/reapply نیز موفق بودند.
- **Security audit:** موفق؛ ممیزی وابستگی‌های Composer و npm هر دو بدون شکست workflow تمام شدند.

### اجرای CI و پیوندها
- Tests / SQLite / Frontend / Build: [run 49651501358](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49651501358)
- MySQL 8.4: [run 49651501501](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49651501501)
- Security audit: [run 49651501417](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49651501417)
- Frontend formatter: [run 49650721999](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49650721999)

### موارد باقی‌مانده برای آزمون روی سیستم محلی
- اجرای تعاملی با دادهٔ واقعی محلی از این محیط ممکن نیست. پس از checkout شاخه روی WAMP، مسیرهای زیر باید در مرورگر کنترل شوند: رزرو با پیش‌پرداخت و بدون حساب سازگار؛ نمایش و بستن Dialog با Escape و کنترل فوکوس؛ انتقال به ساخت حساب؛ بازگشت با حفظ نام/تماس مهمان، تاریخ‌ها، تعداد نفرات، اتاق/تعرفه و مبلغ؛ انتخاب خودکار حساب تازه‌ساخته‌شده؛ رد حساب غیرفعال، ارز ناسازگار یا شعبهٔ نامعتبر؛ حالت بدون مجوز مالی؛ و نمایش موبایل/دسکتاپ.
- پس از آزمون دستی، هر باگ جدید فقط روی همین شاخه رفع و دوباره تست می‌شود. در حال حاضر هیچ مورد CI باز یا شکست‌خورده‌ای برای commit تأییدشده باقی نمانده است.

**وضعیت پس از ادغام:** ادغام با `development` انجام شد. تست‌های CI commit ادغام در این لحظه هنوز pending/in progress هستند؛ نتایج CI شاخهٔ مبدأ پیش از ادغام موفق بودند.

**اقدام بعدی:** پس از ادغام، روی سیستم محلی شاخه `development` را با `git pull --ff-only origin development` به‌روز کنید (فقط در صورت clean بودن working tree)، سپس `composer install`، `npm ci`، `php artisan migrate` و `npm run build` را اجرا کرده و سناریوهای رزرو/پیش‌پرداخت را در مرورگر آزمایش کنید.

**حاکمیت:** ادغام feature به `development` انجام شده است؛ `main` دست‌نخورده مانده و هیچ PR ساخته نشده است.


## ثبت ادغام مأموریت رزرو هتل در development — 2026-12-15

- **Merge commit:** `b09bb0c9577f7f0b12e85767d61e4173388685e7`
- **والد اول (development پیش از ادغام):** `4b50cb72d0d86dc32de070d6e8d849d791df217b`
- **والد دوم (شاخه مأموریت):** `cf90d0405f9358ad3af8fd01e0a8b3699f480b60`
- ادغام با merge commit دووالدی انجام شد؛ هیچ rebase یا force push استفاده نشد.
- تغییرات Gaming و Checkpointهای تازهٔ development حفظ شدند؛ تغییرات رزرو هتل و workflowهای CI از شاخهٔ مأموریت نیز وارد شدند.
- شاخهٔ feature دست‌نخورده باقی مانده و همچنان برای مرجع و بازبینی در دسترس است.
- **main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — تأیید شد که تغییر نکرده است.
- **CI شاخهٔ مبدأ پیش از ادغام:** SQLite/full tests، MySQL 8.4، frontend/static/build، formatter و security audit همگی موفق بودند.
- **CI commit ادغام:** Security audit موفق شد؛ workflowهای tests و MySQL 8.4 در صف/حال اجرا بودند و formatter توسعه نیز در حال اجرا بود. نتیجهٔ نهایی این اجراها باید جداگانه بررسی شود؛ نتیجهٔ pending/in progress موفق تلقی نمی‌شود.
- آزمون تعاملی نهایی روی WAMP محلی کاربر همچنان باقی است.

**اقدام محلی:** در `C:\\wamp64\\www\\lenya` ابتدا `git status --short` را بررسی کنید؛ اگر working tree پاک است، `git switch development` و سپس `git pull --ff-only origin development` اجرا شود. پس از دریافت، `composer install`، `npm ci`، `php artisan migrate` و `npm run build` و آزمون دستی رزرو/پیش‌پرداخت انجام شوند.


## پیگیری گیم‌نت پس از تغییرات هم‌زمان development — 2026-12-15 22:12 UTC

- پس از commit `b77b8827`، شاخه `development` با merge commit `b09bb0c9577f7f0b12e85767d61e4173388685e7` از `feature/hotel-reservation-payment-account-guide` جلو رفت. این merge را دستیار این مأموریت ایجاد نکرده و آن را نیز revert نکرده است.
- مقایسهٔ diff نشان داد merge مذکور فایل‌های `app/Http/Controllers/Workspaces/GamingCenterController.php`، `resources/js/pages/verticals/gaming/live/index.tsx` و تست‌های Gaming را تغییر نداده است؛ تغییرات مربوط به Workflowها، فرم رزرو هتل، حساب‌های مالی و Checkpoint هستند.
- commit بعدی `02744d85d1165bccee0d9e02b4c5ef1702e253da` فقط Checkpoint را دربارهٔ merge به‌روز کرده است؛ در نتیجه کد گیم‌نت همان کدِ تست‌شده در `b77b8827` باقی مانده است.
- روی `b77b8827`، job کیفیت شامل full SQLite PHPUnit، purchase receipt integrity، workflow regression، migration rollback/reapply، static quality، OpenAPI lint، Frontend contracts، frontend build و loyalty regression با نتیجهٔ موفق پایان یافت؛ workflow کلی به علت push هم‌زمان بعدی در سطح run به `cancelled` تغییر کرد.
- MySQL 8.4 کامل روی `73020131` موفق شد: migrationها، full Laravel suite و rollback/reapply موفق.
- Security audit روی `b09bb0c` موفق است.
- روی merge فعلی `b09bb0c`: اجرای formatter و MySQL full suite ادامه دارد؛ اجرای tests نیز در حال اجراست. نتایج این سه workflow باید پیش از تأیید کامل HEAD جدید بررسی شود.
- `main` همچنان `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` و بدون تغییر است. هیچ PR یا merge توسط این مأموریت ایجاد نشده است.

**نقطهٔ ادامه:** ابتدا وضعیت workflowهای `49659820719` (formatter)، `49659820741` (MySQL) و `49659820684` (tests) را بررسی کن. اگر branch باز هم جلو رفته بود، پیش از هر write diff را بررسی کن. تنها در صورت شکست تست، کد مربوط را روی `development` اصلاح کن. آزمون تعاملی WAMP هنوز توسط کاربر باید انجام شود.


### Snapshot تازهٔ CI پس از merge — 2026-12-15 22:14 UTC
- روی `b09bb0c`: `development-frontend-format` موفق؛ `security-audit` موفق؛ تست Piper/Faster-Whisper موفق.
- روی همان commit: `tests`، job کیفیت/SQLite PHPUnit، Browser QA و Qwen هنوز در حال اجرا؛ `operations-mysql` پس از موفقیت migrationهای MySQL 8.4 در full Laravel suite بود.
- تست‌ها روی `b77b8827` از نظر job کیفیت کامل و موفق شدند (Full SQLite PHPUnit، تست مالی، regression، migration rollback/reapply، static quality، OpenAPI lint، Frontend contracts، build و loyalty). run به‌علت push هم‌زمان merge جدید، در سطح workflow به cancelled تغییر کرد؛ job کیفیت موفق بود.
- MySQL 8.4 روی `73020131` با full Laravel suite، migrationها و rollback/reapply موفق بود.
- آخرین HEAD مستندات این بخش `71cb498b53e1749cc4bb59f58e25c8312132be7b` است؛ این commit صرفاً Checkpoint را تکمیل می‌کند. کد گیم‌نت پس از `b77b8827` در merge خارجی تغییر نکرده است.
- `main` ثابت: `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`.


## ادغام مأموریت Martens در development — 2026-12-15

- شاخه مبدأ: `feature/martens-auto-rent-income-payment`، HEAD هنگام ادغام: `92f28a3d218a2dc0f90edd4a214426d42e62c0c9`.
- شاخه مقصد: `development`، HEAD پیش از ادغام: `9647091e156d59da7d51e0b32135f7e3bc7ea4dd`.
- PR: #156؛ تغییرات آن در merge commit با دو والد (development و feature) وارد شده است.
- روش: merge commit؛ بدون rebase و بدون force update.
- فایل‌های کد ادغام‌شده: Controller، GamingCenterService، رابط مشترک نشست‌های گیم‌نت، تست Feature و قرارداد Frontend. نسخه‌های feature در فایل‌های مشترک شامل اصلاحات هم‌زمان development درباره انتقال نشست تکمیل‌شده، snapshot دیالوگ، و تست‌های رگرسیون بودند؛ تغییرات مستقل development در سایر فایل‌ها با استفاده از درخت development حفظ شدند.
- دسته درآمد از UI و payload انتخاب حذف شده است؛ Controller شناسه دسته از درخواست نمی‌پذیرد و Service دسته سیستمی «اجاره دریافتی» را به‌صورت workspace-scoped تعیین و در اولین پرداخت در صورت نیاز آماده می‌کند. انتخاب حساب، مبلغ، پرداخت جزئی/کامل، مجوزها، ارز، شعبه و idempotency حفظ شده‌اند.
- تست‌های Feature و Frontend گسترش یافته‌اند؛ با این حال اجرای تست محلی WAMP/مرورگر انجام نشده و GitHub Actions برای HEAD دقیق feature هیچ check/run ثبت نکرده بود. بنابراین موفقیت تست‌های پس از ادغام هنوز اثبات نشده است.
- `main` در تمام این عملیات بدون تغییر باقی می‌ماند.
- اقدام بعدی: اجرای CI روی commit ادغام‌شده، رسیدگی به شکست‌های واقعی و سپس آزمون دستی روی WAMP.



### ثبت شناسه نهایی ادغام Martens
- Merge commit: `40b1be8275dcd30dd7f15402c23915563d38094e`.
- والد اول (development پیش از ادغام): `9647091e156d59da7d51e0b32135f7e3bc7ea4dd`.
- والد دوم (feature مارتنز): `92f28a3d218a2dc0f90edd4a214426d42e62c0c9`.
- PR #156 در GitHub به‌عنوان merged بسته شده است.
- در زمان ثبت این یادداشت، ۹ check برای merge commit ایجاد شده بود؛ نتیجه نهایی آن‌ها هنوز در دسترس نبود.


## ادغام انتخاب خودکار تعرفه ایستگاه‌های گیم‌نت در development — 2026-12-15

- **Merge commit:** `a7775953c3325f6ce9bbbe6b781ec95a5df45186`
- **والد اول:** `f3d1e1b010266800a0f7cd0d3e43fb2dbdaab453` (development پیش از ادغام، شامل ادغام Martens).
- **والد دوم:** `60cbdb5d1f6cd3c503c26ad1a849e3af8cb0becf` (HEAD شاخهٔ `feat/stations-tariff-selection`).
- **PR منبع:** #157؛ چون تغییرات بعدی development فایل‌های مشترک گیم‌نت را تغییر داده بودند، تعارض‌ها با حفظ نسخهٔ جاری development حل و سپس ادغام دووالدی انجام شد.
- کدهای مستقل development، از جمله پرداخت درآمد اجاره، دریافت وجه نشست، Snapshot دیالوگ پایان نشست، تغییرات رزرو هتل، حساب‌های مالی و workflowها حفظ شدند.
- در نبود تعرفهٔ فعال سازگار، کارت ایستگاه راهنمای ایجاد تعرفه نشان می‌دهد؛ با یک تعرفه، همان تعرفه خودکار انتخاب می‌شود؛ با چند تعرفه، انتخاب صریح لازم است.
- سرور هنگام نبود `tariff_id` فقط در صورت وجود دقیقاً یک تعرفهٔ فعال سازگار برای tenant/workspace/device و شعبهٔ جاری یا تعرفهٔ سراسری آن را انتخاب می‌کند؛ حالت صفر یا چند تعرفه با خطای اعتبارسنجی رد می‌شود. شناسهٔ صریح نیز در سمت سرور از نظر tenant، workspace، فعال‌بودن، نوع دستگاه و محدودهٔ شعبه اعتبارسنجی می‌شود.
- تست‌های Feature و Frontend برای حالت صفر/یک/چند تعرفه، ناسازگاری نوع دستگاه و تعرفهٔ شعبهٔ دیگر به تست‌های موجود development اضافه شدند. fixture ساخت شعبهٔ آزمایشی نیز با تنظیم `CurrentTenant` اصلاح شد.
- **CI شاخهٔ مبدأ:** run `49661465230`، job کیفیت موفق؛ Full SQLite PHPUnit، تست‌های regression، migration rollback/reapply، static quality، OpenAPI lint، Frontend contracts و build همگی موفق. سایر jobهای شرطی در آن run اجرا نشدند.
- **CI merge commit:** در زمان ثبت این Checkpoint هنوز نتیجهٔ نهایی بررسی نشده است؛ pending/in progress موفق تلقی نمی‌شود.
- **main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — تأیید شد که تغییری نکرده است.
- آزمون تعاملی روی WAMP محلی کاربر هنوز انجام نشده است.

**اقدام بعدی:** اجرای CI همین merge commit را بررسی کن؛ شکست واقعی را فقط در development اصلاح و Checkpoint را دوباره به‌روز کن. پس از pull محلی، حالات صفر/یک/چند تعرفه و شروع نشست را در مرورگر آزمایش کن.


## رفع باگ پایان نشست و ثبت پرداخت در پنجرهٔ نشست گیم‌نت — 2026-12-15

- **شاخه:** `development`
- **Commit کد:** `01c84f9df8ef51397b7bf87bae730f75ebf46b1c`
- **Commit والد:** `f781a762e27fd2ff1f0f3218289c09739929c2b4`
- **ریشهٔ باگ:** پنجرهٔ نشست از `stationSessionDialogSnapshot` استفاده می‌کرد، اما callback پایان نشست Snapshot را با پاسخ سرور جایگزین نمی‌کرد. پس از پایان موفق، پنجره هنوز وضعیت `active` را می‌دید و وارد بخش صورتحساب/پرداخت نمی‌شد.
- **اصلاح:** تابع `rememberSessionFromResponse` اکنون نشست تازه را برمی‌گرداند؛ callback پایان نشست آن را ثبت و وجود وضعیت `completed` و صورتحساب را تأیید می‌کند. در صورت نبودن اطلاعات تازه در پاسخ اولیه، فقط `sessions` از سرور دوباره بارگذاری می‌شود.
- پس از ثبت پرداخت، ماندهٔ صورتحساب از Snapshot تازهٔ سرور خوانده می‌شود. اگر مانده صفر باشد، پیام موفقیت تسویه نمایش داده و پنجره بسته می‌شود؛ پرداخت جزئی پنجره را باز نگه می‌دارد و ماندهٔ جدید را نمایش می‌دهد.
- **تست اضافه‌شده:** Frontend contract برای refresh وضعیت بعد از پایان نشست، نمایش فاکتور و بستن پنجره پس از تسویهٔ کامل.
- **تست محلی WAMP/مرورگر:** هنوز اجرا نشده است.
- **CI روی commit کد:** در انتظار/در حال اجرا؛ نتیجهٔ pending موفق محسوب نمی‌شود.
- **main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ بدون تغییر.

**آزمون دستی لازم:** نشست فعال را پایان بده؛ باید وضعیت completed و فاکتور نهایی در همان پنجره دیده شود. پرداخت جزئی باید ماندهٔ جدید را نمایش دهد. پرداخت کامل باید پیام موفقیت بدهد، پنجره را ببندد و کاربر را به فهرست نشست‌ها برگرداند.


## رفع سفید شدن صفحه هنگام توقف و پایان نشست گیمینگ — 2026-12-15

- **شاخه:** `development`
- **آخرین Commit کد و تست:** `8717a3474a7e62734d275a365f67234d8c93168b`
- **ریشهٔ فنی اصلاح‌شده:** endpoint پایان نشست پس از تکمیل تراکنش، خودش به صفحهٔ مدیریت نشست‌ها Redirect می‌کند. callback موفقیت در رابط کاربری، در حالت نبود Snapshot کامل، یک `router.reload()` تو‌در‌تو آغاز می‌کرد؛ در نتیجه چرخهٔ ناوبری Inertia دو مرحله‌ای و وابسته به Snapshot قدیمی پنجره بود. مدیریت خطا نیز فقط اعتبارسنجی را پوشش می‌داد و برای پاسخ HTTP و خطای شبکه handler مشخص نداشت. این مسیر با یک ناوبری واحد و callbackهای صریح جایگزین شد.
- **اصلاح رابط کاربری:** پس از موفقیت سرور، پنجره بسته می‌شود، پیام موفقیت فارسی روی صفحه باقی می‌ماند و فهرست نشست‌ها در دید کاربر قرار می‌گیرد. تا پایان درخواست، دکمه قفل و حالت «در حال پایان نشست…» نشان داده می‌شود. برای خطای اعتبارسنجی، 419، 409، سایر پاسخ‌های HTTP و خطای شبکه پیام فارسی تنظیم شده و پنجره/ورودی‌های کاربر حفظ می‌شوند.
- **منطق سرور:** `GamingCenterService::endSession` دست‌کاری نشد؛ بازبینی کد نشان داد عملیات در `DB::transaction` انجام می‌شود، نشست و ردیف‌های مرتبط قفل می‌شوند، revision و idempotency اعتبارسنجی می‌شوند، مبلغ و مدت محاسبه و فاکتور ایجاد می‌شود، ایستگاه آزاد و رویداد/audit ثبت می‌شود. تست‌ها صحت همین مسیر را تأیید کردند.
- **تست‌های افزوده/اصلاح‌شده:** درخواست پایان تکراری با همان کلید، فقط یک نشست/فاکتور تولید می‌کند؛ سناریوی بستهٔ زمانی ۹۰ دقیقه‌ای و دو خدمت جانبی، مبلغ‌ها و ردیف‌های فاکتور را بررسی می‌کند. قراردادهای Frontend برای callback موفقیت، حفظ پنجره در خطا، guard ارسال تکراری و حالت در حال پردازش به‌روز شدند. assertionهای قدیمی و حساس به line-break/ویرگول Oxfmt نیز با قالب فعلی هم‌راستا شدند.
- **فایل‌های تغییرکرده نسبت به نقطهٔ شروع بررسی:**
  - `resources/js/pages/verticals/gaming/live/index.tsx`
  - `tests/Feature/Gaming/GamingSessionWorkflowTest.php`
  - `tests/Frontend/BusinessVerticals/vertical-contract.test.mjs`
  - `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`
  - `tests/Frontend/Workspaces/automatic-resource-codes.test.mjs`
  - این Checkpoint
- **CI نهایی:** tests run `49671837185` — موفق؛ Full SQLite PHPUnit، تست‌های فاکتور/Regression، migration rollback/reapply، static quality، OpenAPI lint، Frontend contracts و frontend build همگی موفق.
- **MySQL:** run `49671837267` — موفق؛ migrations روی MySQL 8.4، کل Laravel suite و rollback/reapply موفق.
- **Formatter:** run `49671837165` — موفق.
- **امنیت:** run `49671837239` — audit وابستگی‌های Composer و npm موفق.
- **main:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424` — بدون تغییر.
- **محدودیت باقیمانده:** اجرای تعاملی روی مرورگر/WAMP سیستم کاربر از محیط CI ممکن نبود؛ تست build و قرارداد خودکار جای تست دستی در مرورگر را نمی‌گیرد.

**اقدام بعدی برای تست محلی:** در پوشهٔ پروژهٔ WAMP، شاخهٔ `development` را با `origin/development` همگام کن؛ سپس وابستگی‌ها/assetها را طبق اسکریپت‌های همین مخزن به‌روز و صفحهٔ مدیریت نشست‌ها را آزمایش کن. سناریوهای لازم: پایان بدون خدمت، یک و چند خدمت جانبی، مدت کوتاه و طولانی، خطای HTTP/شبکه، دوبارکلیک/درخواست تکراری، صحت مبلغ فاکتور و آزادشدن ایستگاه. هر خطای واقعی مرورگر یا پاسخ Network را در Checkpoint بعدی ثبت کن.


## تلاش ادغام development به main و مانع امنیتی — 2026-12-16

- **PR:** #158 — مبدأ `development`، مقصد `main`؛ در وضعیت Draft نگه داشته شد.
- **HEAD شاخه‌ها پیش از ثبت این یادداشت:** development=`efb9614738c36977e0ec22363a4ae7f9c5839963`؛ main=`07fe48ae9e334db1a9d4c89b1adb380a08eaf424`.
- **مقایسه:** 666 commit در development و 1 commit یکتا در main نسبت به merge-base=`9a2d5dfe78c617566c88bd812be6adb8f7cadc10`. GitHub برای PR وضعیت `mergeable=true` گزارش کرد؛ تعارض ادغامی گزارش نشد.
- **وضعیت ادغام:** انجام نشده؛ main بدون تغییر است.
- **مانع CI روی HEAD قبلی PR:** run `49889605226`، job `Dependency vulnerability audit`، step `Audit Composer dependencies` با شکست پایان یافت. Composer audit تعداد 34 advisory در 7 بستهٔ `symfony/error-handler`، `symfony/http-foundation`، `symfony/http-kernel`، `symfony/mailer`، `symfony/mime`، `symfony/routing` و `symfony/serializer` گزارش کرد: 12 high، 17 medium و 5 low. مرحلهٔ npm به‌دلیل شکست Composer اجرا نشد.
- **وابستگی‌ها:** نسخهٔ ثبت‌شده در `composer.lock` برای بسته‌های Symfony برابر `v8.2.1` است. Symfony نسخهٔ اصلاحی `8.2.2` را در 2026-12-16 منتشر کرده است: https://symfony.com/blog/symfony-8-2-2-released
- **آخرین کد/تست تأییدشده پیش از این audit:** `8717a3474a7e62734d275a365f67234d8c93168b`؛ workflowهای tests، MySQL 8.4، formatter و security-audit در آن اجرا موفق بودند. HEAD فعلی پیش از این یادداشت فقط تغییر مستنداتی `efb9614738c36977e0ec22363a4ae7f9c5839963` را افزوده بود؛ این HEAD جدید با audit شکست‌خورده بررسی شد.
- **محدودیت محیط:** clone محلی برای اجرای Composer به‌علت عدم دسترسی DNS به `github.com` انجام نشد؛ بنابراین هیچ به‌روزرسانی dependency یا تست محلی ادعا نمی‌شود.
- **اقدام بعدی:** روی `development`، `composer.lock` را به نسخه‌های اصلاح‌شدهٔ سازگار Symfony به‌روزرسانی کن؛ سپس composer audit، تست‌های کامل، MySQL 8.4، formatter و سایر checkهای لازم را روی HEAD نهایی اجرا کن. فقط پس از موفقیت checkها، PR #158 را با merge commit ادغام کن.
- **حاکمیت:** هیچ تغییر مستقیمی روی `main`، هیچ force-push/rebase و هیچ merge انجام نشده است.


## رفع هشدارهای Composer و آماده‌سازی ادغام development به main — 2026-12-16

### وضعیت شاخه و PR
- شاخهٔ فعال توسعه: `development`.
- **Commit کد و وابستگی‌های اصلاح‌شده:** `f5aec73397043dbbd949e00ff706e8f04679c643`.
- **Commit قبلی Checkpoint و workflow نگهداری:** `4724384503393098b87e47fc8de3e23b02c27697`.
- **PR ادغام:** #158، مبدأ `development`، مقصد `main`؛ در 2026-12-16 از Draft به Ready for review تغییر کرد؛ هنوز merge نشده است.
- **HEAD شاخه main در آخرین بررسی:** `07fe48ae9e334db1a9d4c89b1adb380a08eaf424`؛ بدون تغییر.
- مقایسهٔ تاریخچه قبل از ادغام: `development` دارای 666 commit و `main` دارای 1 commit یکتای جلوتر از merge-base بود؛ GitHub تعارض ادغامی گزارش نکرد.
- هیچ force-push، rebase، reset یا بازنویسی تاریخی انجام نشده است.

### اصلاح امنیتی
- Workflow نگهداری به‌صورت محدود و guardشده برای اجرای خودکار روی `development` فعال شد؛ job فقط روی `development` یا شاخهٔ مجاز قدیمی اجرا می‌شود.
- Composer با دستور `composer update 'symfony/*' --with-all-dependencies --no-interaction --prefer-dist --no-scripts` اجرا شد.
- هفت بستهٔ آسیب‌پذیر Symfony به نسخهٔ اصلاحی `v8.2.2` رسیدند: `symfony/error-handler`، `symfony/http-foundation`، `symfony/http-kernel`، `symfony/mailer`، `symfony/mime`، `symfony/routing` و `symfony/serializer`.
- فقط `composer.lock` در commit ارتقای وابستگی تغییر کرد؛ manifest پروژه `composer.json` تغییر نکرد.
- `composer audit --locked --no-interaction --abandoned=report` موفق شد.
- `composer install` و تست واحد `tests/Unit/Ai/OllamaChatRuntimeTest.php` موفق شدند.
- CI امنیتی Composer و npm روی commit `f5aec733` موفق است؛ هشدارهای قبلی Composer دیگر در audit جدید گزارش نشدند.

### شواهد CI روی commit کد `f5aec73397043dbbd949e00ff706e8f04679c643`
- `ai-dependency-security-refresh` run **49891203601**: موفق.
- `security-audit` با `workflow_dispatch` run **49891283697**: موفق؛ Composer و npm audit هر دو موفق.
- `tests` run **49891288420**: موفق؛ Full SQLite PHPUnit، تست‌های receipt و regression، migration rollback/reapply، static quality، OpenAPI lint، Frontend contracts، build و loyalty regression موفق.
- `operations-mysql` run **49891301487**: موفق؛ migrations روی MySQL 8.4، Full Laravel suite و rollback/reapply موفق.
- `assistant-2-validation` run **49891296737**: موفق؛ quality، payment، security و MySQL موفق.
- `assistant1-non-moadian-review` run **49891292944**: موفق.
- `ai-browser-validation` run **49891316163**: موفق.
- `ai-persian-voice-validation` run **49891310947**: موفق.
- `ai-live-validation` run **49891305963**: موفق.
- رویداد جدید `pull_request/ready_for_review` برای Security Audit در run **49892308975** هنگام ثبت این Checkpoint هنوز در حال اجرا بود؛ نتیجهٔ آن تا زمان تکمیل نباید موفق فرض شود.
- لینک‌های runها:
  - tests: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49891288420
  - MySQL 8.4: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49891301487
  - security audit: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49891283697
  - PR ready-for-review security audit: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49892308975

### اقدام باقی‌مانده و تحویل محلی
1. نتیجهٔ run **49892308975** را بررسی کن؛ نتیجهٔ action_required اجرای قبلی Draft به‌عنوان موفق در نظر گرفته نشود.
2. سر PR #158 و SHA دقیق head را دوباره بخوان؛ فقط اگر head همان SHA بررسی‌شده است و هیچ check الزامی در حال اجرا/ناموفق نیست، PR را با روش `merge` ادغام کن.
3. پس از ادغام، SHA شاخهٔ `main` و merge commit را از GitHub دوباره بخوان و تأیید کن که `main` به commit ادغام اشاره می‌کند.
4. روی سیستم WAMP کاربر، پس از اطمینان از پاک‌بودن working tree، remote را fetch و به `main` switch کن؛ سپس فقط fast-forward pull انجام بده. آزمون دستی WAMP/مرورگر هنوز توسط مالک انجام نشده است.

**حاکمیت:** فقط `development` تغییر داده شد تا این مرحله؛ `main` تا ادغام موفق PR #158 بدون تغییر باقی بماند. هیچ branch دیگری ادغام یا حذف نشده است.


## وضعیت پس از ادغام development به main — 2026-12-16

### ادغام تأییدشده
- **PR:** #158 — بسته‌شده و `merged=true`.
- **Merge commit:** `9a74d143c1aa892bc9c6a792a49ed66e0fa71b9b`.
- **زمان ادغام:** 2026-12-16 20:05:57 UTC.
- **شاخهٔ مبدأ در زمان ادغام:** `development` در `676968b29e458c878ffb747ef86a79e405ef1a3b`.
- **شاخهٔ مقصد:** `main`.

### تغییر خودکار پس از ادغام
- Workflow موجود `assistant-2-frontend-format` بلافاصله پس از ادغام روی `main` اجرا شد و commit قالب‌بندی خودکار ساخت:
  - **SHA:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`
  - **پیام:** `style(fakap): apply Oxfmt to dashboard and pricing UI [assistant2-frontend-format]`
  - **نویسنده:** `github-actions[bot]`
  - **والد:** merge commit `9a74d143c1aa892bc9c6a792a49ed66e0fa71b9b`
  - **دامنه:** 49 فایل CSS/TSX/HTML/test که workflow با Oxfmt قالب‌بندی کرد.
- این commit توسط workflow مجاز `assistant-2-frontend-format.yml` با اجرای formatter ساخته و روی `main` push شد؛ دستیار توسعه مستقیماً روی `main` commit یا push نکرد.
- در آخرین بررسی، HEAD شاخهٔ `main` برابر `6f878f5185a94fc7e0757593202f8948fccdd7bd` و HEAD شاخهٔ `development` برابر `676968b29e458c878ffb747ef86a79e405ef1a3b` بود.
- لینک commit قالب‌بندی: https://github.com/moeinmehrabanstarboy/lenya-ci-public/commit/6f878f5185a94fc7e0757593202f8948fccdd7bd

### CI پس از ادغام
- **Security Audit** روی merge commit `9a74d143...`: run `49892620448` — موفق.
- **Frontend formatter** روی merge commit `9a74d143...`: run `49892620428` — موفق؛ commit خودکار فوق را ایجاد کرد.
- **Tests** روی merge commit `9a74d143...`: run `49892620434` — شکست در step `Run static quality checks`، زیرمرحلهٔ `format:check:changed`. علت مستند لاگ: 49 فایل در commit ادغام پیش از اجرای formatter خودکار، قالب‌بندی Oxfmt را نداشتند. Full SQLite PHPUnit، تست‌های receipt و regression، migration rollback/reapply و مراحل پیش از static quality موفق بودند. پس از شکست، مراحل بعدی skipped شدند.
- **اقدام formatter بعد از شروع tests:** لاگ run `49892620428` تأیید می‌کند Oxfmt روی 49 فایل اجرا، commit `6f878f5185a94fc7e0757593202f8948fccdd7bd` ساخته و به `main` push شد. بنابراین خطای format در run مربوط به merge commit پیش از این commit قالب‌بندی رخ داده است؛ نتیجهٔ کامل tests روی HEAD فعلی `6f878f5` هنوز در GitHub ثبت/تأیید نشده است.
- **MySQL 8.4** روی merge commit `9a74d143...`: run `49892620455`. Migrationهای MySQL موفق بودند؛ در آخرین ثبت، Full Laravel suite هنوز در حال اجرا بود و نتیجهٔ نهایی نامشخص است.
- لینک اجراها:
  - tests: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49892620434
  - MySQL 8.4: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49892620455
  - security-audit: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49892620448
  - formatter: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49892620428

### وضعیت دریافت محلی
- **نسخهٔ فعلی main برای دریافت:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- Checkpoint توسعه روی شاخهٔ `development` ثبت شده است؛ این یادداشت را به main انتقال نده مگر با مجوز تازه.
- آزمون تعاملی محلی در WAMP کاربر هنوز توسط خود کاربر انجام نشده است.
- برای دریافت روی سیستم کاربر، در `C:\\wamp64\\www\\lenya` ابتدا `git status --short` را بررسی کن؛ فقط در صورت clean بودن working tree، `git fetch origin`، `git switch main`، `git pull --ff-only origin main` و سپس `git rev-parse HEAD` اجرا شود. SHA مورد انتظار در زمان ثبت این یادداشت `6f878f5185a94fc7e0757593202f8948fccdd7bd` است.
- اگر working tree کثیف باشد، switch/pull نکن؛ تغییرات محلی را ابتدا ذخیره/commit کن.
- پس از دریافت، backup پایگاه دادهٔ محلی پیش از اجرای migration تهیه شود؛ سپس در صورت نیاز محیط توسعه، `composer install --no-interaction`، `npm ci`، `php artisan migrate` و `npm run build` اجرا و سناریوهای گیمینگ، رزرو/پرداخت، داشبورد و ورود بررسی شوند.

**حاکمیت:** ادغام PR #158 با اجازهٔ صریح مالک انجام شد. پس از آن فقط workflow formatter موجود، commit قالب‌بندی خودکار روی `main` تولید کرده است. تغییرات توسعهٔ بعدی و به‌روزرسانی همین Checkpoint فقط روی `development` انجام شوند. هیچ force-push، rebase یا بازنویسی تاریخی انجام نشده است.


## درخواست تکمیل رابط شعله و خوانایی حالت‌های صوتی — 2026-12-16

### وضعیت مخزن و محدودیت شاخه
- شاخهٔ جاری مجاز برای توسعه طبق دستور مالک: `development`؛ آخرین SHA مبنای PR #159 برابر `f09302e96c3c4c9c4998e4ff9d6117b58664fc75` است.
- کد رابط شعله و پنجرهٔ شناور فعلاً روی `feature/flame-ai-assistant` قرار دارد؛ فایل `resources/js/components/ai/flame-assistant-visual.tsx` روی `development` وجود ندارد.
- PR #159 از `feature/flame-ai-assistant` به `development`، در حال حاضر Draft/open/unmerged است؛ HEAD برابر `1da1a4e79aa31a919ea863e615d2a5b17a8ff277`، 118 commit جلوتر و 0 عقب‌تر از development.
- طبق قانون دائمی مالک، توسعه فقط روی `development` انجام شود و ادغام PR یا انتقال این مجموعه تغییرات بدون اجازهٔ صریح انجام نشود. «ادامه بده» اجازهٔ ادغام محسوب نمی‌شود.
- در این مرحله هیچ commit/push/merge روی `main` انجام نشده است.

### اصلاحات درخواست‌شده که روی شاخهٔ feature موجودند
- فاصلهٔ بیشتر بین شعله، حلقهٔ مداری و میکروفون؛ بزرگ‌تر شدن محدود شعله؛ بازطراحی چشم‌های متقارن و حالت خواب.
- پنجرهٔ FAKI به‌صورت Portal به `document.body` متصل شده و لایهٔ overlay/مرکزچینی/قفل اسکرول و focus management دارد.
- تم تاریک مستقل روی پنجرهٔ شناور فعال شده تا چون Portal بیرون از ریشهٔ تم برنامه است، variantهای تیره درست اعمال شوند.
- پیام صوتی کاربر و پاسخ صوتی FAKI سطوح آبی مجزا و player با `color-scheme: dark` دارند.
- وضعیت‌های صوتی از هم قابل تشخیص‌اند: آماده/شنیدن فیروزه‌ای، ضبط کاربر صورتی/قرمز، پردازش یا پاسخ فاکی بنفش؛ پنل live voice، textarea، وضعیت‌ها و دکمه‌ها نیز رنگ متن و پس‌زمینهٔ مستقل دارند.
- حالت انتخابی چت و وضعیت میکروفون/گفتار از طریق data attributeها به CSS وصل شده‌اند.

### شواهد CI روی HEAD دقیق PR #159
موفق:
- `assistant-4-validation` run **49916609893**؛ شامل formatter اختصاصی Assistant 4.
- `assistant1-core-validation` run **49916610110**؛ SQLite و static/frontend checks.
- `Faki AI Experience Validation` run **49916609891**؛ frontend، TypeScript/build، persistence/ownership در MySQL 8.4، private voice isolation و visual/responsive در 1680×936.
- `ai-persian-voice-validation` run **49916609897**.
- `wamp-ai-setup-validation` run **49916609895**.
- `operations-mysql` run **49916610105**.
- `payment-gateway` run **49916609941**.
- `security-audit` run **49916609892** و push security run **49916603128**.
- `assistant1-non-moadian-review` run **49916610042** و `Juliet AI Experience Validation` run **49916610064**.

ناموفق و نیازمند اصلاح:
- `tests` push run **49916603102** و PR run **49916610359**: تست قرارداد شمارهٔ 99 در `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs:2243` هنوز وجود `querySelector<HTMLTextAreaElement>('textarea')` را مستقیماً در floating panel انتظار دارد؛ این assertion با ساختار فعلی focus management هماهنگ نیست و باید قرارداد تست با رفتار واقعی/رفتن focus به textarea تطبیق داده شود.
- `ai-browser-validation` run **49916609888**: هر 11 تست مرورگر در انتظار نمایش textarea با برچسب «پیام خود را بنویسید» timeout شدند؛ علت اولیهٔ mount/fixture هنوز ریشه‌یابی نشده و باید پیش از تحویل محلی اصلاح شود.
- `assistant-2-validation` run **49916609848** در آخرین poll هنوز در حال اجرا بود؛ نتیجهٔ نهایی در این یادداشت ادعا نمی‌شود.

### فایل‌های رابط در شاخهٔ feature
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `resources/js/components/ai/flame-assistant-visual.css`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/assistant-message.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

### اقدام بعدی
1. تا دریافت اجازهٔ مشخص برای استثنا از قانون توسعهٔ فقط روی `development`، هیچ تغییر دیگری روی `feature/flame-ai-assistant` انجام نشود و PR #159 ادغام نشود.
2. پس از تعیین مسیر مجاز توسط مالک، تست قرارداد focus اصلاح و علت عدم mount شدن صفحه در browser fixture ریشه‌یابی شود.
3. همان HEAD نهایی باید frontend contracts، browser/accessibility، TypeScript/build، static checks و تست‌های MySQL/SQLite را سبز کند.
4. سپس handoff دقیق محلی با SHA نهایی و دستورات دریافت امن در WAMP به‌روز شود. آزمون بصری واقعی روی سیستم مالک هنوز انجام نشده است.

**حاکمیت:** این یادداشت فقط روی `development` ثبت شده است. `main` دست‌نخورده است؛ هیچ merge/rebase/force-push یا تغییر در PR #159 انجام نشده است.


## برداشت خط مبنای عملکرد کل اپلیکیشن — 2026-12-16

### وضعیت Git و شاخه
- شاخه پیش از گزارش: `development` در `e83adac55c9f29788949b6dc11d39f3e59a690e9`.
- گزارش با commit `1623f6f8834ee2540c82b44080d598622d43aa17` فقط روی `development` ثبت شد.
- در زمان این به‌روزرسانی، HEAD شاخه `development` برابر `1623f6f8834ee2540c82b44080d598622d43aa17` است.
- `main` در زمان بررسی روی `6f878f5185a94fc7e0757593202f8948fccdd7bd` بود و در این مأموریت تغییر داده نشد.
- PR #159 همچنان Draft/open/unmerged است؛ head مشاهده‌شده هنگام بررسی `7c1efa5ea5042fbc540ee9d7cd72046f4f33b042` بود. Checkpoint قدیمی SHA دیگری برای این PR داشت؛ این اختلاف در گزارش ثبت می‌شود و هیچ ادغام/انتقالی انجام نشد.
- برای commit مبنای `e83adac55c9f29788949b6dc11d39f3e59a690e9` اجرای push در GitHub Actions یافت نشد؛ این commit تغییر مستنداتی بود.

### کارهای انجام‌شده
- موجودی کامل Git tree شاخه بررسی شد: 1,583 فایل tracked، حجم 25,550,334 bytes (24.37 MiB).
- شمارش و توزیع فایل‌های PHP، TSX، صفحات React، Controllerها، Modelها، Migrationها، تست‌ها، workflowها و وابستگی‌ها ثبت شد.
- 29 فایل route بررسی شد؛ 552 محل تعریف route در سورس شمرده شد. این عدد با تعداد نهایی routeهای resolveشده توسط Artisan یکسان فرض نشده است.
- فایل‌های TSX بزرگ، فایل‌های عمومی، فونت، وضعیت build output، Service Worker و تنظیمات cache/session/queue بررسی شدند.
- ابزارهای benchmark موجود بررسی شدند: اسکریپت WAMP فعلی Ollama را benchmark می‌کند و Load harness موجود محدود به AI staging است؛ هیچ‌کدام در این اجرا بنچمارک جامع وب نیستند.
- گزارش تفصیلی در `docs/performance/PERFORMANCE_BASELINE_2026-12-16.md` ثبت شد.

### نتایج و محدودیت‌های واقعی
- این اجرا ممیزی ایستا بود؛ build نهایی Vite در این محیط ساخته نشد.
- حجم chunkهای JS/CSS و gzip/Brotli، زمان پاسخ HTTP، P50/P95/P99، تعداد/زمان SQL queryها، LCP/INP/CLS و ظرفیت هم‌زمانی هنوز اندازه‌گیری نشده‌اند.
- دلیل: محیط WAMP کاربر روی `127.0.0.1:8000` از محیط ابزار قابل دسترسی نیست؛ URL استقرار/staging نیز برای آزمون ارائه نشده است. هیچ ترافیک آزمایشی به سرور خارجی ارسال نشد.
- اجرای Load test موجود نیازمند staging جداگانه و تنظیم مجاز است؛ اجرا نشد.
- هیچ کد اجرایی برنامه، تنظیم production، dependency، migration یا رفتار کاربر تغییر نکرد؛ فقط مستندات baseline/checkpoint اضافه شدند.

### فایل‌های تغییرکرده
- `docs/performance/PERFORMANCE_BASELINE_2026-12-16.md` — گزارش خط مبنای ایستا.
- `docs/DEVELOPMENT_CHECKPOINT.md` — همین ثبت وضعیت.

### تست‌ها
- شمارش استاتیک Git tree و route source انجام شد.
- تست build، تست مرورگر و آزمون بار در این مأموریت اجرا نشدند؛ علت/محدودیت در گزارش آمده است.

### اقدام بعدی
- برای تکمیل baseline runtime، روی ماشین WAMP خود کاربر باید route:list، build output و اندازه gzip/Brotli جمع‌آوری شود؛ سپس درخواست‌های صفحات اصلی با session معتبر زمان‌گیری و SQL query telemetry به تفکیک route ثبت شود.
- قبل از تغییرات بهینه‌سازی، یک baseline قابل تکرار از همان DB/data و نسخه PHP/Node/Composer محیط مقصد بایگانی شود.
- توسعه بعدی فقط روی `development`؛ `main` بدون اجازهٔ ادغام صریح دست‌نخورده بماند. PR #159 ادغام نشود.


## مأموریت دیوید — چرخه کامل رزرو تا خروج میهمان (2026-12-16)

- **شاخه اختصاصی:** `feature/reservation-checkin-checkout-lifecycle`
- **شاخه مبنا:** `development`
- **HEAD مبنا هنگام ایجاد شاخه:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- **HEAD اولیه شاخه مأموریت:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- **شاخه main هنگام شروع:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`
- **وضعیت حاکمیتی:** فقط شاخه مأموریت مجاز به تغییر است. `development` و `main` نباید تغییر کنند؛ PR یا ادغام بدون اجازه جداگانه ممنوع است.
- **وضعیت شروع:** شاخه ایجاد و تأیید شد. بررسی معماری واقعی Hospitality، Controller/Routes، schema جداول اقامت، پرداخت و فاکتور، UI مشترک، migrationها و تست‌های موجود انجام شد.
- **یافته ریشه‌ای اولیه:** `checkOut()` در حال حاضر پیش از تسویه نهایی، اقامت را completed می‌کند و اتاق را به cleaning می‌برد؛ سپس فقط پس از خروج، اجازه پرداخت به `settleFolio()` داده می‌شود. این ترتیب با الزام تسویه پیش از خروج تعارض دارد و اولویت اصلاح است.
- **قابلیت‌های موجود که باید حفظ شوند:** تراکنش و قفل ردیف رزرو/اتاق/فاکتور، revision و idempotency، نرخ snapshot، تمدید فعلی که اقلام accommodation در folio باز را به‌روزرسانی می‌کند، ثبت پرداخت در `hospitality_folio_payments`، دفترکل دوبل، Audit، Tenant/Workspace/Branch scoping و صفحه React مشترک.
- **کارهای انجام‌شده:** ایجاد شاخه؛ ثبت مأموریت در `AGENTS.md` و `docs/coordination/branch-governance.md`؛ بررسی اولیه Checkpoint و ساختار پروژه.
- **کارهای نیمه‌تمام:** طراحی و اجرای تغییر ترتیب شناسایی درآمد/تسویه/خروج، اصلاح پرداخت قبل از خروج، وضعیت due-for-checkout زمان‌بندی‌شده، ثبت عامل پذیرش/خروج و تاریخچه تمدید، UI و تست رگرسیون.
- **کارهای شروع‌نشده:** migrationهای سازگار با داده قدیمی، command و Scheduler، UI کامل، audit امنیتی نهایی و تست دقیق تمام سناریوها.
- **فایل‌های تغییرکرده:** `AGENTS.md`، `docs/coordination/branch-governance.md`، `docs/DEVELOPMENT_CHECKPOINT.md` و checkpoint اختصاصی این مأموریت.
- **Migration:** هنوز هیچ Migration اجرایی ساخته نشده است.
- **تست‌ها:** هنوز اجرا نشده‌اند؛ هیچ نتیجه موفقی ادعا نمی‌شود.
- **وضعیت Git:** تغییرات فقط روی شاخه مأموریت Commit می‌شوند؛ Push شاخه مأموریت در صورت امکان. هیچ تغییری روی main/development انجام نشده است.
- **آخرین نقطه توقف:** بررسی ترتیب فعلی عملیات `checkOut()` و `settleFolio()` و شناسایی نقص تسویه بعد از خروج.
- **اقدام دقیق بعدی:** schema و جزئیات کامل `HospitalityService` و تست‌های Billing را دوباره از همین branch بخوان؛ سپس helper مشترک شناسایی فاکتور را طراحی کن تا پرداخت در زمان اقامت بتواند بدهی را در دفترکل ثبت و تسویه کند و خروج تنها پس از مانده صفر، رزرو معتبر و تأیید مجاز انجام شود. هم‌زمان lock order و idempotency را با تست رقابت پوشش بده.
- **محدودیت‌های باز:** مدل تاریخ ورود/خروج فعلاً date-only است؛ سیاست ساعت ورود/خروج هتل در تنظیمات فعلی هنوز مشخص نشده و نباید ساعت یا تعرفه قراردادی از طرف خود فرض شود. Scheduler فعلی Hospitality وجود ندارد.


## به‌روزرسانی میان‌دوره‌ای دیوید — 2026-12-16

### وضعیت واقعی شاخه
- شاخهٔ مأموریت: `feature/reservation-checkin-checkout-lifecycle`
- شاخهٔ مبنا: `development` در `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- آخرین commit عملیاتی پیش از این checkpoint: `e72533a5a350a2e0d5444a6c4ac9f4995a6616ba`
- HEAD شاخهٔ `development` در آخرین بررسی: `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- HEAD شاخهٔ `main` در آخرین بررسی: `6f878f5185a94fc7e0757593202f8948fccdd7bd`
- هیچ commit، push یا merge روی `main` یا `development` انجام نشده است.

### پیاده‌سازی انجام‌شده
- سرویس تشخیص فاکتور اقامت از مسیر خروج جدا و قابل استفاده در مسیر پرداخت شد.
- پرداخت فاکتور برای اقامت فعال و پیش از خروج قابل ثبت است؛ ارقام از ماندهٔ واقعی فاکتور و دفترکل سرور محاسبه می‌شوند.
- خروج نهایی تا تسویهٔ کامل ماندهٔ فاکتور رد می‌شود و ردشدن در همان تراکنش، تغییر وضعیت اتاق/اقامت ایجاد نمی‌کند.
- زمان ورود/خروج رزرو، عامل ثبت پذیرش و خروج و ساختار تاریخچهٔ رویداد/تمدید به migration افزوده شد.
- پذیرش بر اساس تاریخ/زمان محلی سازمان بررسی می‌شود؛ سابقهٔ پذیرش و تمدید در ساختار قابل ممیزی نگهداری می‌شود.
- اصلاح کاربر برای بازپرداخت لغو رزرو انجام شد: ورودی مبلغ در رابط حذف شده، مبلغ قابل استرداد read-only نشان داده می‌شود و سرور کل ماندهٔ ثبت‌شده را بازپرداخت می‌کند.
- API دیگر مبلغ بازپرداخت را از کلاینت نمی‌پذیرد. مبلغ کل از `deposit_refundable_amount` خوانده شده و پس از موفقیت صفر می‌شود. کلید تکرارپذیری بدون وابستگی به مبلغ محاسبه می‌شود تا replay همان درخواست امن باقی بماند.
- تست Billing به سناریوی مبلغ کل خودکار، نادیده‌گرفتن مبلغ ارسالی قدیمی/دستکاری‌شده، جلوگیری از بازپرداخت دوم و حفظ مبلغ در Inertia تغییر کرد.

### فایل‌های تغییرکرده
- `app/Services/Hospitality/HospitalityService.php`
- `app/Http/Controllers/Workspaces/HospitalityController.php`
- `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php`
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/reservation-checkin-checkout-lifecycle/DEVELOPMENT_CHECKPOINT.md`

### Migration و تست
- Migration افزوده شده؛ روی محیط واقعی یا CI هنوز اجرای موفق آن تأیید نشده است.
- تست Billing اصلاح شده اما نتیجهٔ نهایی تست روی HEAD عملیاتی هنوز تأیید نشده است.
- اجراهای CI مربوط به commitهای قبل‌تر به علت pushهای متوالی لغو شدند؛ این لغو، شکست تست محسوب نمی‌شود و موفقیت هم نیست.
- برای HEAD `e72533a5a350a2e0d5444a6c4ac9f4995a6616ba` در زمان ثبت این checkpoint:
  - tests run: `49917582388` — pending
  - security-audit run: `49917582286` — in_progress
  - operations-mysql run: `49917582291` — in_progress
- هیچ تستی تا این لحظه موفق اعلام نمی‌شود.

### باقی‌مانده و اقدام بعدی
1. اجرای کامل تست‌ها و Migration روی دقیق‌ترین HEAD و بررسی لاگ هر شکست.
2. تکمیل و تست scheduler منطقه‌زمان‌آگاه برای تبدیل وضعیت به `checkout_due` و `awaiting_settlement` بدون ثبت خروج واقعی.
3. تکمیل وضعیت‌های UI، اطلاعات زمان باقی‌مانده، عامل پذیرش/خروج و نمایش سابقهٔ تمدید.
4. بررسی مجدد ترتیب قفل‌ها، وضعیت folio پس از اعمال پیش‌پرداخت و ماندهٔ واقعی قابل پرداخت، سپس تست سناریوهای هم‌زمان.
5. تکمیل تست تمدید از هر دو مسیر رزرو و پذیرش، تداخل، مجوز، replay و فاکتور.
6. اجرای نهایی formatter، PHP tests، MySQL tests، frontend type/build و security audit؛ فقط نتایج واقعی ثبت شوند.

**آخرین نقطهٔ توسعه:** اصلاح بازپرداخت پیش‌پرداخت لغو رزرو و حذف ورودی مبلغ از UI/API؛ پس از تثبیت checkpoint، ابتدا CI مربوط به HEAD جدید را بررسی کن و بر اساس اولین شکست واقعی ادامه بده.


## Checkpoint تازه — مأموریت دیوید / چرخه رزرو تا خروج (2026-12-16، وضعیت موقت CI)

- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه اختصاصی: `feature/reservation-checkin-checkout-lifecycle`
- HEAD کد در زمان این checkpoint: `4bf2d95b2f7df4ae252191ab0b907d7a3a841776`
- شاخه مبنا: `development`؛ merge-base هنگام ایجاد شاخه: `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- HEAD فعلی `development`: `bb76ade874a4b9d08e62ba0cee5b72af07856ae3`
- HEAD فعلی `main`: `6f878f5185a94fc7e0757593202f8948fccdd7bd`
- وضعیت ادغام: هیچ PR یا merge انجام نشده؛ شاخه‌های `development` و `main` مستقیماً تغییر نکرده‌اند.

### پیاده‌سازی موجود روی شاخه
- پرداخت فاکتور در طول اقامت فعال است؛ خروج واقعی فقط پس از شناسایی مالی فاکتور، تسویه کامل مانده و تأیید مسئول مجاز ثبت می‌شود.
- پیش‌پرداخت رزرو هنگام شناسایی فاکتور فقط یک‌بار اعمال می‌شود؛ مانده از مقادیر واقعی دفترکل/فاکتور سمت سرور محاسبه می‌شود.
- پرداخت‌های جزئی، replay/idempotency و افزودن خدمت یا تمدید پس از پرداخت با سند افزایشی دفترکل پوشش داده شده‌اند؛ سوابق پرداخت قبلی بازنویسی نمی‌شوند.
- پذیرش و خروج، عامل ثبت‌کننده و سوابق رخداد دارند؛ ساعت ورود/خروج با منطقه زمانی سازمان اعتبارسنجی می‌شود.
- تمدید تاریخ خروج، تداخل رزرو و تعرفه شبانه را اعتبارسنجی می‌کند و سابقه زمان قبلی/جدید، علت و کاربر ثبت‌کننده را نگه می‌دارد.
- زمان‌بند سرور هر دقیقه رزرو پذیرش‌نشده منقضی و اقامت سررسیدشده را به `checkout_due` یا `awaiting_settlement` می‌برد؛ هرگز خروج واقعی، آزادسازی اتاق یا تسویه خودکار انجام نمی‌دهد.
- برای کارکنان فعال شعبه و مدیران مجاز فضای کاری، اعلان پایدار دیتابیسی زمان خروج ذخیره می‌شود؛ صفحه رزرو/اقامت نیز وضعیت را هر ۶۰ ثانیه تازه می‌کند.
- بازپرداخت رزرو لغوشده یا منقضی‌شده مبلغ دستی نمی‌خواهد؛ سرور تمام مانده قابل‌استرداد را از رکورد معتبر می‌خواند و پرداخت تکراری را idempotent رد می‌کند.
- نرخ محدودسازی درخواست‌ها برای هر عملیات Hospitality مستقل است تا درخواست پرداخت، پذیرش و خروج در یک bucket مشترک یکدیگر را مسدود نکنند.

### فایل‌های تغییرکرده
- `AGENTS.md` و `docs/coordination/branch-governance.md`
- `app/Http/Controllers/Workspaces/HospitalityController.php`
- `app/Notifications/HospitalityCheckoutDueNotification.php` (جدید)
- `app/Providers/AppServiceProvider.php`
- `app/Services/Hospitality/HospitalityService.php`
- `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php` (جدید و additive)
- `resources/js/pages/verticals/hospitality/live/index.tsx`
- `routes/console.php` و `routes/hospitality.php`
- `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`
- `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php`
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`
- این دو فایل Checkpoint.

### نتیجه واقعی CI تا زمان ثبت
- روی HEAD `4bf2d95b2f7df4ae252191ab0b907d7a3a841776`:
  - `tests` run `49928196908`: در حال اجرا؛ هنوز موفق/ناموفق نهایی نیست.
  - `operations-mysql` run `49928196808`: در حال اجرا؛ هنوز موفق/ناموفق نهایی نیست.
  - `security-audit` run `49928196813`: موفق.
- تأییدهای قبلی که نباید با CI فعلی اشتباه شوند:
  - روی HEAD `e9caec9dd580a1b29a5cec4a347d46154dc8473f`: کل PHPUnit و تست‌های workflow/SQLite migration rollback-reapply موفق شدند؛ Static فقط به‌دلیل فرمت فایل React متوقف شد.
  - Oxfmt رسمی مخزن در run `49927918999` موفق شد و UI و تست قرارداد را قالب‌بندی کرد؛ commit قالب‌بندی `a44fd41ba0c2805e5a675ac689c6fcde96a51e92` است.
  - اجرای کامل MySQL 8.4 و rollback/reapply روی commit بک‌اند `0f69f514ff8828b075557b1a5a88ee088ff27107` در run `49925892578` موفق بود؛ اجرای جدید برای HEAD فعلی در حال انجام است.
- در نتیجه، تا پایان runهای فعلی، شاخه هنوز به‌عنوان تحویل نهایی/سبز اعلام نمی‌شود.

### محدودیت‌های شناخته‌شده
- در مدل فعلی تعرفه، نرخ ساعتی خروج دیرهنگام تعریف نشده است؛ تمدید صرفاً به‌اندازه چند ساعت/در همان شب پذیرفته نمی‌شود و برای جلوگیری از قیمت‌گذاری ساختگی، تمدید باید حداقل یک شب کاملِ قابل تعرفه اضافه کند.
- تنظیمات سیاست ساعت پیش‌فرض ورود/خروج هتل در معماری فعلی وجود ندارد؛ ساعت‌های اختیاری رزرو استفاده می‌شوند و ساعت فرضی قراردادی ساخته نشده است.
- اعلان خروج در جدول اعلان‌های Laravel و کارت/بنر Hospitality ذخیره و نمایش داده می‌شود؛ مرکز اعلان عمومی سراسری با زنگ اعلان جدیدی در این مأموریت ساخته نشده است.
- تست CI جایگزین تست بصری واقعی در مرورگر محلی روی موبایل/دسکتاپ نیست.

### اقدام بعدی دقیق
1. وضعیت نهایی runهای `49928196908` و `49928196808` را بررسی کن؛ در صورت شکست، فقط اولین خطای واقعی را از log بخوان و روی همین شاخه اصلاح کن.
2. نتیجه TypeScript/Oxfmt، تست قرارداد فرانت‌اند و `npm run build` را از CI تأیید کن.
3. پس از سبزشدن همه بررسی‌ها، همین Checkpoint و root checkpoint را با commit نهایی/نتایج به‌روزرسانی کن.
4. سپس دستور دریافت شاخه در سیستم محلی را اجرا کن؛ قبل از migration از دیتابیس نسخه پشتیبان بگیر و برای آزمون از کپی دیتابیس/نام دیتابیس جدا استفاده کن؛ از `migrate:fresh` استفاده نکن.

### دستورالعمل ادامه روی سیستم محلی Windows/WAMP
- مسیر شناخته‌شده مخزن محلی: `C:\\wamp64\\www\\lenya`.
- ابتدا `git status --porcelain` را بررسی کن؛ اگر تغییر محلی وجود دارد، قبل از switch/pull آن را commit یا stash کن.
- سپس `git fetch origin` و شاخه اختصاصی بالا را checkout کن و فقط با `git pull --ff-only origin feature/reservation-checkin-checkout-lifecycle` به‌روز کن.
- قبل از تغییر دیتابیس، از دیتابیس فعلی SQL backup بگیر و یک دیتابیس آزمایشی جدا بساز؛ `.env` آزمایشی را به همان دیتابیس کپی‌شده متصل کن.
- سپس `composer install --no-interaction`، `npm ci`، `php artisan migrate` و `npm run build` را اجرا کن. migration روی دیتابیس واقعی/اصلی بدون backup و انتخاب صریح دیتابیس آزمایشی اجرا نشود.
- برای آزمودن scheduler در ترمینال جداگانه `php artisan schedule:work` را اجرا کن؛ برنامه وب در `http://127.0.0.1:8000` با `php artisan serve --host=127.0.0.1 --port=8000` بالا می‌آید.

**آخرین نقطه توسعه:** پیاده‌سازی و regression contract polling انجام شده؛ کد فرانت‌اند به‌وسیله Oxfmt رسمی قالب‌بندی شده؛ CI دقیق commit `4bf2d95b2f7df4ae252191ab0b907d7a3a841776` در جریان است. ادامه کار باید با بررسی همین runها باشد، نه شروع دوباره از ابتدا.


## دیوید — نقطه تحویل نهایی و آماده‌سازی نسخه محلی (2026-12-17)

این بخش جدیدترین وضعیت معتبر مأموریت است و گزارش‌های قدیمی‌تر را برای وضعیت فعلی جایگزین می‌کند.

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **شاخه مأموریت:** `feature/reservation-checkin-checkout-lifecycle`
- **والد commit نهایی Checkpoint:** `ec937f34b77dc608534de9186883441ac51812eb`
- **آخرین HEAD کد و آزمون:** `f38aa2e35b46508680c2b7d0607a30395669c05f`؛ Checkpointهای این ثبت با commitهای بعدی جلوتر خواهند رفت.
- **آخرین HEAD کاملاً سبز پیش از اصلاح جدید:** `b59c6183a3207d301f1d52a52695c847732c4d84`؛ CI کد جدید `352c3a510e1c3be972c535e91482b2680d606e6c` هنوز در حال تکمیل است.
- **آخرین commit پیش از این Checkpoint:** `docs(hospitality): clarify checkpoint parent and resume HEAD source [skip ci]`
- **Integration merge commit:** `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd` — دارای دو والد (HEAD پیشین development و HEAD شاخه David).
- **HEAD فعلی main در زمان ثبت:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`
- شاخهٔ David با merge commit واقعی `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd` در `development` ادغام شد.
- root Checkpoint در merge، هم بخش David و هم Performance Baseline شاخه development را حفظ کرده است؛ دو گزارش مستقل بعدی performance نیز روی development ثبت شده‌اند.
- شاخهٔ feature با HEAD `9f1f5f5e054eb4d7d49c2ff343df5a689a671028` برای audit/recovery حفظ شده است.
- `main` در SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` باقی ماند و تغییر نکرد. هیچ force-push، rebase، reset یا حذف شاخه‌ای انجام نشده است.

### قابلیت‌های تحویل‌شده

- چرخهٔ پذیرش و اقامت با اعتبارسنجی منطقه زمانی و ثبت عامل.
- زمان‌بند سرور برای انقضای رزرو پذیرش‌نشده و علامت‌گذاری پایان زمان اقامت؛ بدون خروج خودکار و بدون آزادسازی خودکار اتاق.
- تمدید با کنترل تداخل و تاریخچه؛ ثبت هزینه‌های جدید پس از پرداخت‌های قبلی به‌صورت سند افزایشی.
- پرداخت در طول اقامت، اعمال یک‌باره پیش‌پرداخت، محاسبهٔ مانده در سرور، جلوگیری از پرداخت تکراری و الزام تسویه پیش از خروج.
- بازپرداخت خودکار کل ماندهٔ قابل‌استرداد رزرو لغوشده/منقضی‌شده؛ فرم بدون ورودی مبلغ و سابقهٔ دفترکل قابل ممیزی.
- وضعیت‌های UI، شمارنده زمان، اطلاعات کاربر ثبت‌کننده و refresh دوره‌ای؛ محدودیت نرخ مستقل برای عملیات Hospitality.
- رزرو بازه‌های آینده روی اتاقی که اکنون `occupied` است، فقط در صورت نداشتن هم‌پوشانی؛ check-in همچنان تا `ready` شدن عملیاتی اتاق متوقف می‌ماند و رزرو آینده مانع تمدید متداخل اقامت قبلی می‌شود.

### فایل‌های اصلی

`AGENTS.md`, `app/Http/Controllers/Workspaces/HospitalityController.php`, `app/Notifications/HospitalityCheckoutDueNotification.php`, `app/Providers/AppServiceProvider.php`, `app/Services/Hospitality/HospitalityService.php`, `database/migrations/2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php`, `docs/coordination/branch-governance.md`, `docs/reservation-checkin-checkout-lifecycle/DEVELOPMENT_CHECKPOINT.md`, `resources/js/pages/verticals/hospitality/live/index.tsx`, `routes/console.php`, `routes/hospitality.php`, `tests/Feature/Hospitality/HospitalityBillingWorkflowTest.php`, `tests/Feature/Hospitality/HospitalityReservationWorkflowTest.php`, `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`.

### نتیجهٔ نهایی CI روی HEAD کد دقیق

- Tests run `49937932462`: **success** — PHPUnit SQLite، purchase integrity، Hospitality workflow regression، SQLite migration rollback/reapply، static quality، Wayfinder، OpenAPI lint، frontend contracts، frontend build و SQLite loyalty regression.
- Operations MySQL run `49937932335`: **success** — Migration، کل Laravel suite و rollback/reapply روی MySQL 8.4.
- Security audit run `49937932440`: **success**.
- این سه run همگی روی HEAD دقیق `b59c6183a3207d301f1d52a52695c847732c4d84` اجرا شده‌اند و آن SHA کاملاً سبز است.
- اصلاح رزرو اتاق اشغال و آزمون رگرسیون آن در commitهای `0b75be666a5e291870327559a71bd6db0b59508c` و `352c3a510e1c3be972c535e91482b2680d606e6c` ثبت شده‌اند.
- CI روی SHA دقیق `f38aa2e35b46508680c2b7d0607a30395669c05f` کاملاً **success** است: Tests run `49942015986` (کل SQLite PHPUnit، purchase integrity، Hospitality workflow regression، SQLite rollback/reapply، static quality/Pint، Wayfinder، OpenAPI lint، frontend contracts، Vite build و SQLite loyalty regression)؛ Operations MySQL run `49942016042` (migration، کل Laravel suite روی MySQL 8.4 و rollback/reapply)؛ Security audit run `49942016000`. هر سه run روی همین SHA اجرا و با موفقیت تمام شده‌اند.

### مقایسه با development و نکتهٔ مستنداتی پیش از ادغام

- مقایسهٔ قبل از ادغام: feature در برابر development برابر 68 commit جلو و 3 commit عقب بود؛ merge-base برابر `f09302e96c3c4c9c4998e4ff9d6117b58664fc75` بود. اختلاف سه commit صرفاً مستنداتی بود و در merge، مستندات performance و گزارش David هر دو حفظ شدند.
- سه commit جدید development فقط مستندات baseline عملکرد و checkpoint شعله را اضافه کرده‌اند؛ کد اجرایی feature از آن‌ها عقب نیست.
- `docs/DEVELOPMENT_CHECKPOINT.md` در merge با تلفیق هر دو گزارش مستقل، هم بخش David و هم Performance Baseline را حفظ کرد. `AGENTS.md` و `docs/coordination/branch-governance.md` نیز assignment دیوید را در development ثبت دارند.
- ادغام مستقیم با اجازهٔ صریح مالک انجام شد؛ PR ساخته نشد. `main` همچنان `6f878f5185a94fc7e0757593202f8948fccdd7bd` است و دست‌نخورده باقی مانده است.

### محدودیت‌های باقی‌مانده

- تعرفه ساعتی late checkout در تنظیمات فعلی وجود ندارد؛ تمدید کمتر از یک شب کامل پذیرفته نمی‌شود.
- ساعات پیش‌فرض ورود/خروج در سازمان تعریف نشده‌اند؛ زمان‌ها اختیاری باقی مانده‌اند.
- مرکز اعلان عمومی سراسری در محدوده این مأموریت توسعه داده نشده است.
- بازبینی بصری مرورگر روی سیستم محلی هنوز باید انجام شود.

### تحویل امن روی Windows / WAMP

برای دست‌نخوردن پروژه و worktreeهای فعلی در `C:\\wamp64\\www\\lenya`، شاخهٔ آزمایشی را در مسیر مستقل زیر clone کن:

`C:\\wamp64\\www\\lenya-hospitality-test`

```powershell
$repo = "https://github.com/moeinmehrabanstarboy/lenya-ci-public.git"
$branch = "feature/reservation-checkin-checkout-lifecycle"
$target = "C:\\wamp64\\www\\lenya-hospitality-test"
$source = "C:\\wamp64\\www\\lenya"

if (Test-Path $target) {
    throw "Destination already exists. Do not overwrite it."
}

git clone --single-branch --branch $branch $repo $target
if ($LASTEXITCODE -ne 0) { throw "Git clone failed." }

Copy-Item "$source\\.env" "$target\\.env"
Set-Location $target
```

در محیط clone، دیتابیس فعلی را backup بگیر و یک دیتابیس مستقل `lenya_hospitality_test` بساز؛ backup را فقط به همان دیتابیس تست import کن. در فایل `.env` داخل clone، `DB_DATABASE=lenya_hospitality_test` و `APP_URL=http://127.0.0.1:8001` را تنظیم کن. پیش از migration، `php artisan tinker --execute="dump(DB::connection()->getDatabaseName());"` باید `lenya_hospitality_test` را برگرداند. سپس `composer install --no-interaction`، `npm ci`، `php artisan config:clear`، `php artisan migrate` و `npm run build` را اجرا کن. اجرای `migrate:fresh` ممنوع است. در دو ترمینال جدا `php artisan schedule:work` و `php artisan serve --host=127.0.0.1 --port=8001` را اجرا کن؛ آدرس آزمایش `http://127.0.0.1:8001` است.

**آخرین نقطه توسعه:** چرخهٔ رزرو تا خروج با merge commit `3f6ae81d42145e1f4b211dde3770d4eb9fe556bd` در development ادغام شد. CI روی HEAD کد `f38aa2e35b46508680c2b7d0607a30395669c05f` کاملاً سبز است. هر دو بخش David و Performance Baseline در root Checkpoint حفظ شده‌اند. اقدام بعدی دریافت آخرین `development` در clone مستقل و بازبینی روی WAMP است. شاخه `main` تغییر نکرده است.


## بررسی راهکارهای انتقال سریع‌تر داده — 2026-12-16

**Commit مبنای بررسی:** `bb76ade874a4b9d08e62ba0cee5b72af07856ae3`  
**Commit ثبت گزارش:** `ca8446a2f0cccec8c305b64f108e18fc18b965fd` — فقط روی `development`.  
**main هنگام بررسی:** `6f878f5185a94fc7e0757593202f8948fccdd7bd`؛ بدون تغییر.

### یافته‌های تأییدشده
- نسخه‌های lock‌شده Inertia: React/Core `3.11.0` و Laravel adapter `v3.8.0`.
- `HandleInertiaRequests::share()` چندین بخش داده شامل tenant/workspace/عضویت/permission/entitlement/transfer را قبل از return آماده می‌کند؛ `tenancy` یک prop سطح‌بالای بزرگ است.
- Import/Export API از پاسخ `202 Accepted`، status URL و مسیر download مستقل استفاده می‌کند؛ download خصوصی با `private, no-store` محافظت شده است.
- `public/.htaccess` در repo فقط rewrite rules دارد؛ وضعیت Gzip/Brotli و cache در وب‌سرور یا CDN واقعی هنوز نامعلوم است.
- cache پیش‌فرض config برابر database است؛ env نمونه نیز cache/session/queue را database و broadcast را log نشان می‌دهد. runtime مقصد باید مستقل بررسی شود.
- پنل دستیار در `assistant-host.tsx` import ایستا دارد و نامزد dynamic import است.
- `@laravel/multiplex` ابزار TUI اجرای هم‌زمان commandهای ترمینال است، نه بهینه‌ساز انتقال شبکه.

### تغییرات و تست‌ها
- فقط سند `docs/performance/DATA_TRANSFER_OPTIMIZATION_REVIEW_2026-12-16.md` اضافه شد.
- کد اجرایی، dependency، migration، تنظیم runtime، route behavior، permissions یا data flow تغییر نکرد.
- تست اپلیکیشن اجرا نشد؛ این برش مستندسازی/ممیزی است. اعداد runtime هنوز ثبت نشده‌اند چون WAMP محلی در محیط ممیزی قابل دسترسی نبود.

### اقدام بعدی
1. baseline واقعی bytes/TTFB/query/build روی WAMP کاربر ثبت شود.
2. در صورت شروع پیاده‌سازی، ابتدا shared props و lazy/deferred/partial reload روی `development` با تست tenant isolation و permission invalidation اصلاح شود.
3. سپس compression/cache/code splitting به‌صورت مرحله‌ای با before/after benchmark اجرا شود.
4. SSE/Broadcasting فقط وقتی اضافه شود که polling واقعی برای وضعیت Export/Import اندازه‌گیری و تأیید شود.

**قواعد:** فقط `development`؛ `main` دست‌نخورده؛ هیچ PR یا شاخه‌ای ادغام نشود؛ حفظ شاخه‌های تاریخی؛ عدم force push/reset مخرب.


---

## مأموریت دیترویت — پرداخت نهایی تجربه مدیریت شعب (شروع 2026-12-16 16:56 -08:00)

- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه اختصاصی: `feature/branches-management-polish`
- شاخه پایه: `development`
- HEAD پایه هنگام ایجاد شاخه: `8a1e3cb34df6353b6d6f3d6cf56e535425a8da96`
- HEAD شاخه اختصاصی پس از ایجاد، پیش از اولین Commit اجرایی: `8a1e3cb34df6353b6d6f3d6cf56e535425a8da96`
- SHA شاخه `main` در آغاز مأموریت: `6f878f5185a94fc7e0757593202f8948fccdd7bd`؛ تغییر داده نشده است.
- دامنه: انیمیشن باز/بسته شدن فرم ایجاد/ویرایش، بستن با کلیک بیرون و Escape، Toast موفقیت سه‌ثانیه‌ای، نمایش کوچک ظرفیت و تعداد واقعی شعب فعال.
- ساختار موجود بررسی شد: صفحه `resources/js/pages/workspaces/branches/index.tsx`، کنترلر `ShowWorkspaceBranchesController`، مسیر ثبت `StoreBranchController` و سرویس `CreateBranch`. منطق مجوز، اعتبارسنجی، قفل تراکنش، ساخت کد خودکار و enforcement سهمیه در این برش دست‌نخورده می‌ماند.
- نکته دامنه‌ای مهم: `EntitlementService::workspaceBranchQuota()` عمداً شعب غیرفعال را هم در سهمیه مصرف‌شده حساب می‌کند و `assertCanCreateBranch()` نیز همین منطق را اجرا می‌کند. برای جلوگیری از نمایش نادرست، شمار شعب فعال جداگانه از جدول شعب در کنترلر محاسبه می‌شود؛ نشانگر ظرفیت از مصرف واقعی سهمیه استفاده می‌کند و هر دو عدد با برچسب جدا نمایش داده می‌شوند.
- الهام طراحی بررسی شد: Apple Human Interface Guidelines — Motion (حرکت هدفمند، کوتاه، قابل کاهش)، Shopify Polaris — Toast (پیام کوتاه و غیرمسدودکننده)، Material Design 3 — Snackbar (اعلان polite، عدم جابه‌جایی focus، نمایش یک پیام در هر لحظه).
- فایل‌های اجرایی این برش: `resources/js/pages/workspaces/branches/index.tsx`، `app/Http/Controllers/Workspaces/ShowWorkspaceBranchesController.php`، `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`.
- این Commit از شاخه پایه مستقل است و هنوز هیچ PR یا ادغامی ساخته/انجام نشده است.

### وضعیت پیاده‌سازی
- پنل بازشونده: پیاده‌سازی شده در کد این برش با انیمیشن grid-height/opacity/translate، Escape، pointer-down بیرون و reduced-motion.
- پیام موفقیت ثبت شعبه: Toast منفرد با `role=status` و `aria-live=polite`؛ پیام ۳۰۰۰ میلی‌ثانیه کامل قابل مشاهده می‌ماند، خروج از ۳۰۰۰ms آغاز و پس از transition در ۳۳۰۰ms حذف می‌شود. Toast جدید، پیام قبلی را جایگزین می‌کند و روی هم انباشته نمی‌شوند.
- ظرفیت: شمارش شعب فعال از Backend؛ نمایش جداگانه ظرفیت مصرف‌شده مطابق منطق واقعی entitlement.
- تست قرارداد frontend: به‌روزرسانی شده؛ اجرای آن در CI روی HEAD نهایی باید تأیید شود.

### تست‌ها و اقدام بعدی
- اجرای محلی به‌دلیل نبود دسترسی شبکه shell به GitHub انجام نشد. در CI روی Commit `0859bd286a9a4afdb99278bd3731b8cd62de55f9`: PHPUnit کامل SQLite، تست‌های receipt و workflow regression و rollback/reapply مهاجرت‌ها موفق شدند؛ PHP lint و TypeScript/lint scanner موفق شدند؛ npm ci در گزارش خود ۰ آسیب‌پذیری نشان داد. Static quality شکست خورد چون Oxfmt همین دو فایل فرانت‌اند را نیازمند قالب‌بندی تشخیص داد. MySQL 8.4 migration موفق شد و suite کامل MySQL در زمان بررسی در حال اجرا بود. Security audit جداگانه به advisory سطح High برای Guzzle 8.7.0 شکست خورد.
- اقدام بعدی: اصلاح قالب‌بندی Oxfmt در صفحه و تست قرارداد، ثبت Commit روی همین شاخه و اجرای مجدد CI روی SHA نهایی؛ سپس ثبت نتیجه نهایی MySQL و Frontend contract/build.
- موانع باقیمانده: QA واقعی pointer/Escape و motion در مرورگر، تست واکنش‌گرا RTL در موبایل/تبلت/دسکتاپ، و تأیید screen reader/keyboard. این موارد تا اجرای واقعی Completed اعلام نمی‌شوند.
- محدودیت: به‌روزرسانی بین‌جلسه‌ای شمار ظرفیت از طریق Inertia partial reload هر ۱۵ ثانیه انجام می‌شود؛ عملیات ثبت/ویرایش نیز از پاسخ Inertia همان عملیات داده تازه دریافت می‌کند.

**قواعد:** فقط `feature/branches-management-polish` برای این مأموریت؛ `development` و `main` کاملاً دست‌نخورده؛ هیچ PR یا ادغامی بدون اجازه صریح؛ عدم force push، reset، rebase یا حذف شاخه‌ها.


### بازبینی کد و CI — 2026-12-16 (منطقه زمانی اجرای مالک: UTC-08:00)

- Commit نخست: `0279d400ca1ad637fa550db1eaa2b6ce5dfe1362`.
- بازبینی کد نشان داد که در نسخه نخست، رنگ نشانگر «شعب فعال» از `branchQuota.used` محاسبه می‌شد؛ این دو معیار یکسان نیستند، چون سهمیه همه شعب غیرفعال را نیز می‌شمارد. در اصلاح بعدی، سبز/زرد/قرمز نشانگر اصلی دقیقاً از `activeBranchCount` با مرزهای ۰–۵، ۶–۷ و ۸ به بالا محاسبه می‌شود و مصرف واقعی entitlement در نشانگر ثانویه جداگانه می‌آید.
- زمان Toast اصلاح شد تا پیام سه ثانیه کامل قابل مشاهده بماند؛ شروع خروج در ۳۰۰۰ms و حذف پس از پایان transition در ۳۳۰۰ms انجام می‌شود.
- CI روی SHA نخست: `operations-mysql` run `49946604775` و `tests` run `49946605081` در زمان بررسی هنوز در حال اجرا بودند. jobهای AI/browser/format-gated در همان workflow skipped بودند و success محسوب نمی‌شوند.
- `security-audit` run `49946604470` شکست خورد، نه به‌علت تغییر UI، بلکه به‌علت advisory با شدت High برای نسخه قفل‌شده `guzzlehttp/guzzle 8.7.0` (affected range `>=8.0.0,<8.8.1`, advisory `PKSA-m2sm-vwsc-j9wy`, GHSA `GHSA-jxpx-53gf-mvvw`). این نسخه در `composer.lock` پیش از اجرای این مأموریت وجود داشته و تغییر dependency خارج از دامنه UI فعلی است؛ مورد امنیتی باز محسوب می‌شود و نباید در گزارش نهایی سبز اعلام شود.
- لاگ امنیتی همچنین سه پکیج abandoned را گزارش کرد؛ آن‌ها علت exit code نبودند. به‌علت شکست audit در مرحله Composer، npm audit در همان run اجرا نشد.
- هیچ نتیجه نهایی تست PHP/Frontend/Build/MySQL روی SHA نخست در این ثبت موجود نیست؛ پس از تکمیل runها، نتایج دقیق آن‌ها باید اضافه شود.
- اقدام بعدی: تکمیل این اصلاح UI، اجرای formatter/tests/build از طریق CI روی HEAD جدید و بازبینی نتایج دقیق runها؛ سپس تصمیم‌گیری جداگانه درباره remediation نسخه Guzzle، بدون دست‌کاری `main` یا `development`.


### نتیجه CI اولیه و اصلاح قالب‌بندی — 2026-12-16 (UTC-08:00)

- در CI روی `0859bd286a9a4afdb99278bd3731b8cd62de55f9`:
  - full SQLite PHPUnit: موفق
  - SQLite purchase receipt integrity: موفق
  - SQLite workflow regression: موفق
  - migration rollback/reapply: موفق
  - PHP lint و TypeScript/static lint scanner: موفق
  - Oxfmt changed-files check: ناموفق؛ دو فایل `resources/js/pages/workspaces/branches/index.tsx` و `tests/Frontend/CoreWorkspace/core-workspace.test.mjs` نیازمند formatting بودند.
  - به‌دلیل شکست static quality، frontend contract tests و frontend build در آن run اجرا نشدند.
  - MySQL 8.4 migration: موفق؛ suite کامل MySQL در حال اجرا بود و اجرای مجدد روی Commit قالب‌بندی‌شده برای تأیید exact-head لازم است.
- اصلاح جاری فقط قالب‌بندی JSX تو‌در‌تو و فاصله‌های اضافه تست frontend را تغییر می‌دهد؛ منطق اجرایی جدیدی اضافه یا حذف نمی‌شود.
- Guzzle: `composer.lock` شامل `guzzlehttp/guzzle 8.7.0` است. advisory گزارش‌شده نسخه‌های `>=8.0.0,<8.8.1` را affected می‌داند. در بررسی Packagist، آخرین نسخه منتشرشده قابل مشاهده `8.8.0` بود، پس آن هم در بازه آسیب‌پذیر قرار می‌گیرد؛ ارتقای صوری به نسخه منتشرنشده یا استثنا کردن advisory انجام نشده است. این gate امنیتیِ موجود در dependency baseline و مانع باز است.
- Commit پیشین این مرحله: `0859bd286a9a4afdb99278bd3731b8cd62de55f9`.


---

## جمع‌بندی وضعیت پس از اجرای formatter canonical — 2026-12-16

- شاخه: `feature/branches-management-polish`
- شاخه پایه: `development` با SHA فعلی بررسی‌شده `8a1e3cb34df6353b6d6f3d6cf56e535425a8da96`
- `main` با SHA فعلی بررسی‌شده `6f878f5185a94fc7e0757593202f8948fccdd7bd`؛ دست‌نخورده.
- HEAD قبل از این ثبت: `6328714657bca9abb978236d41d92c8f4d2d0f95`
- اجرای formatter در GitHub Actions، run `49948358793`: موفق. نصب وابستگی‌ها، اجرای `vp fmt`، اجرای `vp fmt --check` روی هر دو فایل فرانت‌اند و پاک‌سازی workflow موقت موفق بودند.
- فایل کمکی `.github/workflows/branch-management-format-export.yml` حذف شد و `.github/workflows/tests.yml` به محتوای پیش از آزمایش formatter بازگردانده شد. هر دو فایل در درخت نهایی نباید تغییر باقی‌مانده داشته باشند.
- CI مربوط به MySQL 8.4، run `49947669734` روی SHA `9e73c4892eeb8567099946df974f683154ba79da`: **موفق**. مراحل migration، suite کامل Laravel و rollback/reapply آخرین migrationها همگی موفق شدند. پس از آن فقط قالب‌بندی canonical و پاک‌سازی فایل‌های کمکی انجام شد؛ برای اطمینان، CI روی HEAD جدید نیز پیگیری می‌شود.
- روی SHA `9e73c489...` تست‌های کامل PHPUnit/SQLite، receipt integrity، workflow regression و rollback/reapply موفق بودند؛ job اصلی فقط به‌دلیل Oxfmt شکست خورد و در نتیجه frontend contract و build در همان run اجرا نشدند. علت قالب‌بندی با formatter واقعی مخزن رفع شده است؛ اجرای دوباره تست‌ها روی HEAD جدید در جریان این تحویل پیگیری می‌شود.
- یک regression assertion اضافه می‌شود تا منطق رنگ `شعب فعال` فقط از `activeBranchCount` استفاده کند و از `branchQuota.used/remaining` که شعب غیرفعال را هم در سهمیه می‌شمارد مستقل بماند.
- Security audit، run `49947669879`: شکست به‌علت advisory سطح High برای `guzzlehttp/guzzle 8.7.0` از dependency baseline شاخه پایه؛ npm audit در همان job به‌علت توقف در مرحله Composer اجرا نشد. در مسیر `npm ci` گزارش zero vulnerabilities دیده شد. این هشدار در این مأموریت پنهان یا suppress نمی‌شود و ارتقا به نسخه منتشرنشده نیز انجام نشده است.
- QA دستی مرورگر، بررسی واقعی صفحه‌خوان، اندازه‌های موبایل/تبلت و تعامل زنده هنوز انجام نشده‌اند؛ job مرورگر در CI skipped بود. این موارد نباید Completed تلقی شوند.
- اقدام بعدی: تأیید CI پس از Commit این regression test و checkpoint روی exact HEAD (SQLite، frontend contract/build، MySQL و security audit)، سپس ثبت SHAها و نتایج نهایی همین فایل.
- تاریخچه شامل چند Commit موقت برای اجرای formatter از GitHub Actions است؛ درخت نهایی باید فقط تغییرات چهار فایل مأموریت را داشته باشد. هیچ PR یا ادغامی ساخته نشده است.

**محدودیت دائمی:** فقط `feature/branches-management-polish`؛ هیچ تغییری روی `development` یا `main`؛ بدون PR یا merge بدون اجازه صریح؛ بدون force push، reset، rebase یا حذف شاخه‌ها.


### اصلاح خطای TypeScript پیش از ادغام — 2026-12-16

- در CI روی HEAD قبلی `d3065c0032fc152f74cb2748d47b3eb689296192`:
  - MySQL 8.4 کامل: موفق (run `49948646310`).
  - Oxfmt و lint scanner: موفق.
  - TypeScript `tsc --noEmit`: ناموفق با `TS2353` در `resources/js/pages/workspaces/branches/index.tsx:211`؛ گزینه `preserveState` عضو نوع `ReloadOptions<RequestPayload>` برای `router.reload` نیست.
  - full SQLite PHPUnit و migration rollback/reapply قبل از رسیدن به static quality موفق شدند؛ frontend contract و build به علت fail شدن static quality اجرا نشدند.
  - security audit همچنان به advisory High در `guzzlehttp/guzzle 8.7.0` شکست خورد؛ وابستگی در baseline شاخه پایه است و در این اصلاح UI تغییر داده نمی‌شود.
- اصلاح: گزینه ناسازگار `preserveState` از `router.reload` حذف شد. Inertia `reload` برای reload جاری state صفحه را حفظ می‌کند؛ `preserveScroll` و partial reload محدود به `branchQuota` و `activeBranchCount` باقی مانده‌اند.
- این اصلاح لازم است تا خطای TypeScript رفع شود؛ ادغام به `development` تا تأیید exact-head CI بعد از همین Commit انجام نمی‌شود.


### تکمیل اصلاح TypeScript Inertia reload — 2026-12-16

- در CI exact-head روی `6974d434d2a30d19f5bec4f4aeeccf15c99b91cf`:
  - full SQLite PHPUnit و suiteهای افزودهٔ Assistant 2/receipt/migration موفق شدند.
  - PHP lint، lint scanner و Oxfmt موفق شدند.
  - TypeScript `tsc --noEmit` خطای `TS2561` داد: `preserveScroll` نیز برای `ReloadOptions<RequestPayload>` در نسخه نصب‌شده قابل قبول نیست.
  - بنابراین هر دو گزینهٔ `preserveState` و `preserveScroll` از `router.reload` حذف می‌شوند. API reload در این نسخه خودش state و scroll جاری را برای reload همان صفحه حفظ می‌کند؛ گزینهٔ partial reload `only: ['branchQuota', 'activeBranchCount']` باقی می‌ماند.
  - MySQL و تست‌های PR همچنان در حال اجرا بودند؛ نتیجه نهایی exact-head پس از این اصلاح دوباره بررسی می‌شود.
- Security audit مستقل همچنان به advisory High برای Guzzle 8.7.0 (وابستگی baseline) شکست می‌خورد و npm audit در همان job اجرا نمی‌شود.
- Commit پیش از اصلاح: `6974d434d2a30d19f5bec4f4aeeccf15c99b91cf`.

---

## نتیجه نهایی مأموریت مدیریت شعب — ادغام در development

- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه کاری: `feature/branches-management-polish`
- Commit نهایی شاخه کاری: `28cb1fc05fafd10cb71ce57183affa18e54c453d`
- PR: [#160](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/160)
- روش ادغام: Squash
- وضعیت PR: `closed / merged`
- SHA ادغام: `3546793c86cd521714489aac82d2e8818b636d1d`
- HEAD فعلی `development`: `3546793c86cd521714489aac82d2e8818b636d1d`
- HEAD فعلی `main`: `6f878f5185a94fc7e0757593202f8948fccdd7bd`؛ دست‌نخورده باقی مانده است.
- شاخه کاری `feature/branches-management-polish` پس از ادغام حذف نشده و برای مرجع حفظ شده است.

### نتیجه نهایی CI روی Commit شاخه کاری `28cb1fc...`

- workflow اصلی Tests روی Push، run `49952198006`: **success**.
  - Full SQLite PHPUnit: موفق
  - SQLite purchase receipt integrity: موفق
  - SQLite workflow regression: موفق
  - SQLite migration rollback/reapply: موفق
  - Frontend dependencies و Wayfinder: موفق
  - PHP lint / ESLint و static checks: موفق
  - TypeScript `tsc --noEmit`: موفق
  - Oxfmt changed-files check: موفق
  - OpenAPI lint: موفق
  - Frontend contract tests: موفق
  - Frontend build: موفق
  - SQLite loyalty regression: موفق
- تست‌های PR، run `49952206429`: **success**.
- اعتبارسنجی Assistant 2، run `49952206285`:
  - Quality (شامل frontend contract و build): **success**
  - Payment gateway: **success**
  - MySQL 8.4: **success**
  - Security: **failure** به‌علت advisory ثبت‌شده در بخش زیر.
- MySQL operations، run `49952206283`: **success**.
  - MySQL 8.4 migrations: موفق
  - Complete Laravel suite against MySQL 8.4: موفق
  - Latest MySQL migrations rollback/reapply: موفق
- Payment gateway workflow، run `49952206653`: **success**.
- Non-Moadian feature suites، run `49952206803`: **success**.

### مورد امنیتی باز

- Security audit، runهای `49952198086` و `49952206280`: **failure** در مرحله Composer audit.
- علت: advisory با شدت High برای `guzzlehttp/guzzle 8.7.0`، شناسه `PKSA-m2sm-vwsc-j9wy` / `GHSA-jxpx-53gf-mvvw`؛ این نسخه در dependency baseline موجود بوده و در مأموریت مدیریت شعب تغییر نکرده است.
- به‌دلیل توقف Composer audit، مرحله npm audit در همان job اجرا نشده است؛ در نصب frontend با `npm ci` گزارش zero vulnerabilities ثبت شد.
- این هشدار عمداً suppress نشده و باید جداگانه با نسخهٔ واقعاً patched و تست سازگاری رفع شود. این مورد مانع موفقیت functional CI نیست، اما وضعیت security audit را سبز نمی‌کند.

### محدودیت QA دستی

- QA دستی مرورگر برای کلیک بیرون، Escape، رفتار reduced-motion، صفحه‌خوان و اندازه‌های موبایل/تبلت/دسکتاپ در این محیط انجام نشده است. هیچ‌یک به‌عنوان تست موفق اعلام نمی‌شوند و بهتر است در نسخهٔ محلی کاربر بررسی شوند.

### وضعیت نهایی

- قابلیت مدیریت شعب در `development` ادغام شده است.
- PR شمارهٔ 160 بسته و ادغام‌شده است.
- تمام تست‌های کاربردی/Frontend و suite کامل SQLite و MySQL روی Commit نهایی شاخه موفق شدند.
- هشدار High مربوط به Guzzle و QA دستی مرورگر همچنان موارد پیگیری هستند.
- `main` بدون تغییر باقی مانده است.

**ادامه کار:** هر توسعه بعدی فقط طبق مأموریت جدید و پس از بررسی Checkpoint و HEAD فعلی انجام شود. برای این مأموریت ادغام دیگری باقی نمانده است.


## Owner-assigned Flame AI Assistant workstream — 2026-12-16

- **Feature branch:** `feature/flame-ai-assistant`, created from `development` after the branch registry and `AGENTS.md` were updated for this owner-assigned scope.
- **Verified base SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`.
- **Recovery checkpoint:** `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`.
- **Scope:** integrate the owner-provided `glyph_flame_energy_orbit_gentle_wakeup.html` flame as the global AI launcher and visual identity for the existing `/ai` experience, preserving existing chat, workspace, tools, history and voice contracts.
- **Initial inspection:** the existing launcher is `resources/js/components/ai/assistant-host.tsx`; floating chat uses `assistant-floating-panel.tsx` and `AssistantChat`; full-screen AI uses `lenya-ai-experience.tsx` and its CSS; actual text/voice flows are owned by `AssistantChat` and `AssistantComposer`.
- **Implementation state:** started; no application-code change or test run recorded yet.
- **Next:** port flame visual to a lifecycle-safe React canvas component, wire the floating launcher and microphone to existing AI components, align `/ai`, then add and run focused tests and supported project checks.
- **Governance:** feature work only on `feature/flame-ai-assistant`; no direct feature commits to `development`/ `main`; no PR or merge without explicit request; `main` untouched.


## Flame AI Assistant — implementation checkpoint update — 2026-12-16

- Work branch: `feature/flame-ai-assistant`; based on development governance commit `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`.
- Detailed recovery record: `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`.
- Implemented the reusable transparent glyph flame, sleep/wake eyes, travelling ring with delayed halo, responsive voice waves, cleanup and reduced-motion support.
- Replaced only the real global AI launcher; connected flame press/release to the existing `usePushToTalk` and voice composer. No microphone capture occurs without the user's press.
- Floating panel and full `/ai` experience now use the flame visual and existing `AssistantChat`/AI endpoints. Text, voice-message, live-voice, history, tools and workspace handling stay in existing code.
- Added real runtime/chat/composer status callbacks and frontend integration contract tests.
- Functional implementation at the time of this note: `9554ff86166b694d24fd9f4316c72e9663cd0709`; feature validation and additional checkpoint commits follow.
- Current test state: initial push runs were cancelled as newer commits superseded them; no complete CI result is yet claimed. Run stable-head frontend/backend/static/security and dedicated AI browser/accessibility validation before handoff.
- Manual WAMP acceptance, browser microphone permissions and local model behavior remain outstanding.
- The feature branch remains separate; no PR merge or change to `main` has been performed.


## Flame AI Assistant — final implementation and verification handoff (2026-12-16)

- **Feature branch:** `feature/flame-ai-assistant`
- **Validated implementation HEAD:** `532f6f24b9c3b99238301a253583ad1ac6101b3b`
- **Base:** `development` at `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`; verified compare was 49 ahead / 0 behind.
- **Detailed recovery log:** `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`
- Delivered a reusable transparent glyph flame, gentle sleeping/waking eyes, travelling energy orbit with delayed halo, voice waves and lifecycle-safe canvas renderer.
- Replaced only the global AI launcher. The floating panel and full `/ai` view reuse the current `AssistantChat`, authenticated APIs, workspace scope, history, tools and text/voice flows.
- The flame mic is a user-operated hold/release control bridged to the existing `usePushToTalk` hook; no hidden or automatic capture.
- Status changes are connected to real runtime, chat, transcription and live-voice states.
- **Passed at the validated implementation HEAD:** Assistant 4 formatting validation; AI Core static/frontend and SQLite tests; security audits; non-Moadian SQLite suites; WAMP PowerShell/setup contracts; Assistant 2 static quality and security.
- **Pending at last poll:** full browser/accessibility lifecycle test, Piper/Faster-Whisper live round trip, and the full push/PR quality test runs.
- **Infrastructure blockers:** MySQL/payment jobs fail at container initialization (Docker image pull/auth/rate-limit), before those application tests execute. These are not recorded as code-test passes.
- Owner-side manual WAMP test with the actual local model and browser microphone permissions remains outstanding.
- Draft PR #159 is open against `development`, not merged. `main` remains untouched.


## FAKI floating window and flame visual refinement — 2026-12-16

- Feature branch: `feature/flame-ai-assistant`; application/test code HEAD at checkpoint time: `f7da6c89209de9df0199fb38cb858c061cdafecf`; base development SHA: `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`.
- PR #159 remains Draft/open/unmerged. The feature branch compares 93 commits ahead and 0 behind development at this checkpoint.
- Refined flame size, orbit/microphone separation and mirrored eye placement/design, including a closed-eye expression for the sleeping state.
- Floating FAKI modal is rendered in a body-level portal with a high z-index, full-screen overlay, centered mobile layout, page scroll lock, Escape/backdrop close and keyboard focus containment. It now covers the global navbar/menu as well as page content.
- Removed the duplicate chat toolbar from the floating modal only; the full `/ai` page toolbar remains. Chat history space expanded and the text composer remains one line until the user types, then grows up to 176px.
- Changed files are recorded in `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`; local setup/acceptance steps are in `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`.
- Current-head CI at last poll: `tests` run `49912909516` pending; `operations-mysql` run `49912909557` queued; `security-audit` run `49912909694` pending. An intermediate Oxfmt failure was corrected after the failed run; current-head validation remains pending.
- No local WAMP browser/microphone acceptance is claimed. Next: poll final-head CI, fix/retest any failure, then hand the feature branch to the owner for local validation.
- Governance: `development` and `main` were not changed; PR #159 was not merged.


## FAKI audio/live voice color contrast refinement — 2026-12-16

- Feature branch: `feature/flame-ai-assistant`; code HEAD at this update: `b8fc38b3c8ab7b29f351a71be2c824ec55eff8f9`; base development SHA: `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`.
- PR #159 remains Draft/open/unmerged. The branch was 101 commits ahead and 0 behind development at the last compare before this documentation update.
- Fixed portal theme inheritance by adding the dark theme root class to the body-level floating dialog.
- Added distinct audio message bubble surfaces and dark native audio controls. Voice-message control colors separate ready/listening (cyan), recording (rose) and transcription (violet). Live-voice surfaces, labels, transcript editing and actions now use the same accessible high-contrast state palette.
- Added frontend regression contracts for audio bubbles, native media controls and recording/live voice state colors.
- Detailed implementation/checkpoint: `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`; local Windows handoff: `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`.
- At last poll: tests run `49913667007` pending, operations-MySQL run `49913666832` queued, security run `49913666914` in progress; PR browser/voice/FAKI visual and formatter runs queued or in progress. No success is claimed before final results.
- Local WAMP acceptance remains outstanding. `development` and `main` were not changed and PR #159 remains unmerged.


## FAKI inner-toolbar removal and compact composer — 2026-12-16

- **Branch:** `feature/flame-ai-assistant`; **tested code candidate:** `2ca0c47a6018fbdccbdaa070c6d49757996c3def`.
- **UI commit:** `3682f996911a0467840608110302c83a12edec6d`; test-contract correction: `b340c078da6abb249717b91a5fa07d4e9b564185`; Oxfmt follow-up: `2ca0c47a6018fbdccbdaa070c6d49757996c3def`.
- Removed the redundant inner `AssistantChat` toolbar from both the floating chat and the full `/ai` page using the existing `hideHeader` contract. The outer floating-panel header and its close/mode controls remain.
- Freed message-view height; changed the full-page welcome top spacing from a fixed 96px to responsive `clamp(1.5rem, 5vh, 3.25rem)`.
- Redesigned the text composer as a compact translucent, rounded input surface; textarea starts at 40px, grows to 144px then scrolls internally. Mic/send buttons are 36px. Existing Enter/Shift+Enter, push-to-talk, voice-message and live-voice behavior remain.
- Changed files: `resources/js/components/ai/lenya-ai-experience.tsx`, `resources/js/components/ai/assistant-composer.tsx`, `resources/js/components/ai/assistant-floating-panel.css`, `resources/js/components/ai/lenya-ai-experience.css`, `tests/Frontend/AI/flame-assistant-contract.test.mjs`.
- Added/updated contracts for toolbar visibility, responsive welcome spacing and the compact composer. Direct static source review passed 15 focused assertions; this is not a substitute for the repository CI suite.
- Exact-head CI for code candidate `2ca0c47`: tests run `49922741119`, operations-MySQL run `49922741106`, security run `49922741048`. Their results were still running at this checkpoint update; no final green status is claimed here.
- Earlier candidate `3682f99` failed static quality due a malformed test regex; fixed in `b340c07`. Candidate `b340c07` then failed Oxfmt on the new contract test only; corrected in `2ca0c47`. The current exact-head workflow is responsible for validating those fixes.
- Prior AI browser run `49916609888` on an older head failed while waiting for the fixture composer to mount; it has not been revalidated on this UI candidate and remains a separate outstanding browser risk. Current push workflow's Assistant4 browser job is skipped by its branch condition.
- Local Windows/WAMP visual, microphone and local Qwen/Ollama acceptance have not been performed. Follow the isolated preview worktree instructions in `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`.
- PR #159 remains Draft/open/unmerged. `development` was at `e83adac55c9f29788949b6dc11d39f3e59a690e9` and `main` at `6f878f5185a94fc7e0757593202f8948fccdd7bd` when checked; neither was modified. Do not merge without explicit owner approval.


## Focus contract correction and exact-head validation — 2026-12-16

- **Feature branch:** `feature/flame-ai-assistant`; **application/test code commit:** `540fcf7db37f47558c0f137af5233439434e289d`.
- Updated `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`: the focus contract now checks the actual panel's `handleKeyDown` listener, not the obsolete `closeOnEscape` callback name. The actual component still implements initial composer focus, Escape close, visible focusable filtering, Tab/Shift+Tab wrapping, and listener cleanup.
- The preceding exact-head test on `ca2c9d4` failed only at this listener-name assertion. It was corrected in `540fcf7`; no production focus implementation was weakened or bypassed.
- Exact-head push checks for `540fcf7`: security audit run `49925016145` — success; full tests run `49925016077` — still running in full SQLite PHPUnit stage at checkpoint time; MySQL 8.4 run `49925016084` — still running the complete Laravel suite. Do not mark the branch fully CI-green until these latest runs conclude. Previous candidate runs were cancelled by newer pushes and do not count as final failures/passes.
- Repository-pinned Oxfmt verified both affected contract files in run `49924375772` before the final one-line listener-name correction. The current full CI includes the exact new content and reruns static formatting.
- Current `tests.yml` workflow skips its `assistant4-browser` job on this branch due to its branch allowlist. Older AI browser run `49916609888` failed waiting for the fixture composer to mount and has not been revalidated after the current changes. This remains an open browser-validation item, separate from the toolbar/composer static contracts.
- Preview handoff is documented below. Manual WAMP visual acceptance, microphone permissions and local Qwen/Ollama availability remain unverified.
- PR #159 remains Draft/open/unmerged. Latest verified `development`: `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main`: `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed; no merge was performed.
- **Next action:** poll exact-head runs `49925016077` and `49925016084`; repair any concrete failure on `feature/flame-ai-assistant`, refresh this checkpoint, then perform isolated local WAMP acceptance before asking for merge permission.


## Exact-head CI completed — 2026-12-16

- Validated application/test code commit: `540fcf7db37f47558c0f137af5233439434e289d`.
- `tests` run `49925016077` — **success**. Passed: AI load-test tooling validation, full SQLite PHPUnit, purchase receipt integrity, workflow regression tests, migration rollback/reapply, static quality (including changed-file formatting), OpenAPI lint, frontend contract suite, frontend build, and separate SQLite loyalty regression.
- `operations-mysql` run `49925016084` — **success**. Passed MySQL 8.4 migrations, full Laravel test suite and migration rollback/reapply.
- `security-audit` run `49925016145` — **success**.
- Browser caveat: `assistant4-browser` was skipped by the branch condition; older AI browser fixture run `49916609888` did not find the fixture composer. Do not infer browser acceptance from green static/frontend contracts.
- Local WAMP visual acceptance, mic permissions and Qwen/Ollama availability remain pending. The separate worktree preview procedure in `LOCAL-TESTING-HANDOFF.md` is ready; use a separate preview database.
- Current documentation-only commit will follow this code commit; it does not change application/test content. PR #159 remains Draft/open/unmerged. Latest `development` SHA: `e83adac55c9f29788949b6dc11d39f3e59a690e9`; latest `main` SHA: `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither changed.
- Next: owner pulls the isolated preview, visually checks dashboard `/dashboard` and `/ai`, confirms microphone and local model behavior, then decides whether to authorize PR merge. No merge is performed by this checkpoint.


## Persistent flame launcher and angular visor eyes — 2026-12-16

### Source state
- Branch: `feature/flame-ai-assistant`.
- Parent HEAD before this change: `39b73b49e355f9cff4211c9282d9db84e26fe506`.
- PR #159 remains Draft/open/unmerged and targets `development`.
- This update does not modify `development` or `main`.

### Changes
- The same flame launcher is now rendered inside the floating dialog overlay while the dialog is open, at the same fixed viewport coordinates as the normal launcher (bottom-right). It is layered above the panel and backdrop.
- Clicking that flame invokes the existing close/toggle path, closes the dialog and restores the application without requiring the header X button. The X button, Escape and backdrop dismissal remain as fallbacks.
- The dialog's accessible root now contains both the chat panel and the flame launcher; the keyboard focus cycle includes the launcher so the visible close control is reachable by keyboard as well.
- The backdrop blur is painted by a non-interactive pseudo-layer, not the overlay ancestor, so it does not capture fixed-position descendants or shift the launcher's established position.
- Replaced rounded white cartoon eyes and circular pupils with narrow angular cyan visor slits, sharper brow geometry and matching sharp sleeping eyelids. Wake/sleep timing and reduced-motion behavior are preserved.
- Added regression contracts for the persistent launcher, focus containment and the angular eye treatment.

### Files changed
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`
- `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`

### Validation
- Source transformation guards passed: all expected change anchors were found and rewritten.
- Repository Node contract suite, Oxfmt, TypeScript/Vite build and GitHub CI: pending on the resulting branch commit.
- Manual Windows/WAMP visual test remains necessary to confirm the launcher stays at the exact familiar screen position with the owner’s page chrome and zoom settings.

### Next action
1. Run the new exact-head tests and formatting/build checks; fix any real failure on this branch.
2. On WAMP, open FAKI, close it by clicking the flame in the bottom-right, then reopen it. Verify the flame stays at its established bottom-right position, is not dimmed by the backdrop, and both pointer and keyboard focus work.
3. Keep PR #159 Draft and unmerged until the owner explicitly decides otherwise.


## Fixed launcher baseline while the dialog is open — 2026-12-16

- Follow-up to the persistent-launcher change: the launcher microphone rail is collapsed while the modal is open. This keeps the canvas stage at the same fixed bottom-right viewport coordinates and prevents the expanded voice control from lifting the flame by its own height.
- The standard composer and the three in-panel modes remain available; the launcher microphone remains available again when the panel closes.
- The visibility prop is accessibility-aware: the hidden launcher mic is removed from keyboard focus and the accessibility tree while the dialog is open.
- Parent HEAD: `4bdeb3c4f8a2c344970924d237e39448f72556e0`. Exact resulting branch HEAD and CI conclusions are recorded after the update.
- Manual WAMP visual acceptance is still required for actual viewport/safe-area behavior.


## JSX formatting and launcher layer contract — 2026-12-16

- Normalized the AssistantLauncher JSX indentation after the two UI slices and replaced the conditional utility-class string with an explicit numeric zIndex style (2 above the modal while open, 80 in its normal closed state).
- Added a stable frontend contract for the open/closed launcher stacking level.
- Source parent: e93d94d71abb7e89aea3a3304fc02fbc8a8ce944.
- Exact-head formatting, frontend contracts, build, MySQL and security validation remain pending on the resulting commit. Earlier exact-head CI from 540fcf7 is green but does not validate these changes.
- Manual WAMP visual acceptance remains open. PR #159 remains Draft/open/unmerged; no changes to development or main.


## Latest recorded state — 2026-12-16

- Feature branch: feature/flame-ai-assistant.
- Latest application/test code commit: 1fcb3cbfed62b4ea5d535e696538e20ed281a354.
- Changes since 39b73b49: persistent flame launcher in the floating modal, accessible dialog/focus scope including the launcher, blur pseudo-layer, angular cyan visor eyes, launcher microphone rail collapsed while open to preserve exact flame position, normalized JSX formatting and expanded regression assertions.
- Exact-head CI snapshot for code commit 1fcb3cbfed62b4ea5d535e696538e20ed281a354:
  - tests run 49936204764: pending (the prior run on e93d94d is still executing quality/SQLite PHPUnit; this latest run has not started its quality job yet).
  - operations-mysql run 49936204730: in progress.
  - security-audit run 49936204766: success.
  - AI browser validation remains skipped by the branch filter; do not treat as passed.
- Manual Windows/WAMP visual and interaction acceptance is still outstanding. Required acceptance: flame remains at bottom-right at the same position while FAKI is open; clicking it closes the panel; X/Escape/backdrop remain available; the visor eyes read clearly at launcher size.
- Governance: PR #159 remains Draft/open/unmerged and targets development. development SHA e83adac55c9f29788949b6dc11d39f3e59a690e9 and main SHA 6f878f5185a94fc7e0757593202f8948fccdd7bd were unchanged in this review. No merge or main/development write was performed.
- Next: wait for exact-head tests and MySQL run conclusions; repair only concrete failures on feature/flame-ai-assistant; then pull the latest feature branch into the owner's local checkout for WAMP confirmation. Never merge PR #159 without explicit permission.


## FAKI wake/sleep transition refinement — 2026-12-17

**Application/test commit:** `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` on `feature/flame-ai-assistant`.

### Implementation
- The floating panel and flame launcher are now kept mounted in the same portal tree. Opening/closing changes visibility and interaction state instead of unmounting and recreating the canvas; the flame can therefore finish its wake and sleep animation without a visual reset.
- Opening the panel animates the backdrop and panel with opacity/transform transitions; closing reverses them smoothly. The flame remains fixed in its established bottom-right position and above the panel.
- Keyboard Escape, backdrop and X close paths remain available. While closed, dialog semantics, focus handling and body scroll locking are inactive; the hidden panel is inert and excluded from accessibility navigation.
- Reduced-motion preferences use short transitions; canvas animation still respects the existing reduced-motion behavior.
- Wake sequence now reaches the awake state over about 1.22 seconds and sleep eases over 820ms.
- Eye geometry is larger and more legible at launcher size, with a higher-contrast cyan visor edge, defined inner aperture/core and a sharper sleeping eyelid.
- Backdrop blur is lighter to reduce the transition's rendering cost.

### Files changed
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

### Validation snapshot
- GitHub Actions for code commit `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` at checkpoint creation: tests run `49937789489` — in progress; operations-MySQL run `49937789412` — in progress; security-audit run `49937789488` — in progress.
- No exact-head job is reported as passed until GitHub reports success.
- Dedicated AI browser automation remains unverified on this branch; owner-side WAMP interaction/visual acceptance is still required.

### Governance and next action
- PR #159 remains Draft/open/unmerged and targets `development`.
- Last verified `development` SHA: `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` SHA: `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed.
- Poll exact-head CI, repair only concrete failures on this feature branch, then update the owner's isolated WAMP preview for manual acceptance. Never merge without explicit owner approval.


## SSR-safe persistent portal follow-up — 2026-12-17

**Application/test correction:** `6f763a70ca20eced49172495770460d73fbb445a`.
- Added a client-mount readiness guard before creating the `document.body` portal. This preserves the always-mounted flame/panel behavior after hydration while avoiding a server-render reference to `document`.
- Added a static regression assertion for the hydration guard.
- Exact-head push workflows: tests run `49937995553` pending; operations-MySQL run `49937995456` pending; security-audit run `49937995525` in progress. Recheck their completed conclusions before reporting.
- The previous code commit `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` had full tests and MySQL runs still executing at last poll; its security audit passed. It is superseded by this correction.
- Manual WAMP visual/interaction acceptance and dedicated AI browser validation are still not completed.
- PR #159 remains Draft/open/unmerged. `development` and `main` remain unchanged.


## Final focus-contract alignment for SSR-safe portal — 2026-12-17

- Test-only follow-up commit: `314d39b016b51600fdbea41618bc9022246719ed`.
- Updated the frontend contract to assert the current focus-effect guard `if (!open || !portalReady) return;` after the client-hydration safeguard was introduced.
- This commit contains no application behavior change; the animation and persistent portal code remain at `6f763a70ca20eced49172495770460d73fbb445a`.
- Exact-head push workflows for `314d39b016b51600fdbea41618bc9022246719ed` had not appeared in the Actions listing at the time of this checkpoint update. The previous application commit's runs: tests `49937995553` pending; MySQL `49937995456` in progress; security audit `49937995525` success. Check the latest head for newly registered workflows before reporting final validation.
- PR #159 remains Draft/open/unmerged. Latest verified `development` SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed.
- Manual WAMP acceptance and AI browser validation remain open.


## CI poll update — 2026-12-17

- Exact application/test commit: `314d39b016b51600fdbea41618bc9022246719ed`.
- Security audit run `49938160244`: **success**.
- Tests run `49938160324`: **in progress**; quality job `153919310655` is currently running the full SQLite PHPUnit suite. Purchase/workflow/migration checks, static quality, OpenAPI lint, frontend contracts and build have not started yet in this job.
- MySQL run `49938160212`: **in progress**; MySQL 8.4 migrations are currently running. Complete Laravel suite and rollback/reapply checks have not started yet.
- AI browser job is **skipped** by branch filter, so it remains an owner-side WAMP acceptance item.
- At this poll, no test or MySQL conclusion is available. Do not mark the branch CI-complete yet.
- No branch governance changes: PR #159 remains Draft/open/unmerged; development SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9` and main SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` remain unchanged.




## درخواست تکمیل رابط شعله و خوانایی حالت‌های صوتی — 2026-12-16

### وضعیت مخزن و محدودیت شاخه
- شاخهٔ جاری مجاز برای توسعه طبق دستور مالک: `development`؛ آخرین SHA مبنای PR #159 برابر `f09302e96c3c4c9c4998e4ff9d6117b58664fc75` است.
- کد رابط شعله و پنجرهٔ شناور فعلاً روی `feature/flame-ai-assistant` قرار دارد؛ فایل `resources/js/components/ai/flame-assistant-visual.tsx` روی `development` وجود ندارد.
- PR #159 از `feature/flame-ai-assistant` به `development`، در حال حاضر Draft/open/unmerged است؛ HEAD برابر `1da1a4e79aa31a919ea863e615d2a5b17a8ff277`، 118 commit جلوتر و 0 عقب‌تر از development.
- طبق قانون دائمی مالک، توسعه فقط روی `development` انجام شود و ادغام PR یا انتقال این مجموعه تغییرات بدون اجازهٔ صریح انجام نشود. «ادامه بده» اجازهٔ ادغام محسوب نمی‌شود.
- در این مرحله هیچ commit/push/merge روی `main` انجام نشده است.

### اصلاحات درخواست‌شده که روی شاخهٔ feature موجودند
- فاصلهٔ بیشتر بین شعله، حلقهٔ مداری و میکروفون؛ بزرگ‌تر شدن محدود شعله؛ بازطراحی چشم‌های متقارن و حالت خواب.
- پنجرهٔ FAKI به‌صورت Portal به `document.body` متصل شده و لایهٔ overlay/مرکزچینی/قفل اسکرول و focus management دارد.
- تم تاریک مستقل روی پنجرهٔ شناور فعال شده تا چون Portal بیرون از ریشهٔ تم برنامه است، variantهای تیره درست اعمال شوند.
- پیام صوتی کاربر و پاسخ صوتی FAKI سطوح آبی مجزا و player با `color-scheme: dark` دارند.
- وضعیت‌های صوتی از هم قابل تشخیص‌اند: آماده/شنیدن فیروزه‌ای، ضبط کاربر صورتی/قرمز، پردازش یا پاسخ فاکی بنفش؛ پنل live voice، textarea، وضعیت‌ها و دکمه‌ها نیز رنگ متن و پس‌زمینهٔ مستقل دارند.
- حالت انتخابی چت و وضعیت میکروفون/گفتار از طریق data attributeها به CSS وصل شده‌اند.

### شواهد CI روی HEAD دقیق PR #159
موفق:
- `assistant-4-validation` run **49916609893**؛ شامل formatter اختصاصی Assistant 4.
- `assistant1-core-validation` run **49916610110**؛ SQLite و static/frontend checks.
- `Faki AI Experience Validation` run **49916609891**؛ frontend، TypeScript/build، persistence/ownership در MySQL 8.4، private voice isolation و visual/responsive در 1680×936.
- `ai-persian-voice-validation` run **49916609897**.
- `wamp-ai-setup-validation` run **49916609895**.
- `operations-mysql` run **49916610105**.
- `payment-gateway` run **49916609941**.
- `security-audit` run **49916609892** و push security run **49916603128**.
- `assistant1-non-moadian-review` run **49916610042** و `Juliet AI Experience Validation` run **49916610064**.

ناموفق و نیازمند اصلاح:
- `tests` push run **49916603102** و PR run **49916610359**: تست قرارداد شمارهٔ 99 در `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs:2243` هنوز وجود `querySelector<HTMLTextAreaElement>('textarea')` را مستقیماً در floating panel انتظار دارد؛ این assertion با ساختار فعلی focus management هماهنگ نیست و باید قرارداد تست با رفتار واقعی/رفتن focus به textarea تطبیق داده شود.
- `ai-browser-validation` run **49916609888**: هر 11 تست مرورگر در انتظار نمایش textarea با برچسب «پیام خود را بنویسید» timeout شدند؛ علت اولیهٔ mount/fixture هنوز ریشه‌یابی نشده و باید پیش از تحویل محلی اصلاح شود.
- `assistant-2-validation` run **49916609848** در آخرین poll هنوز در حال اجرا بود؛ نتیجهٔ نهایی در این یادداشت ادعا نمی‌شود.

### فایل‌های رابط در شاخهٔ feature
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `resources/js/components/ai/flame-assistant-visual.css`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/assistant-message.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

### اقدام بعدی
1. تا دریافت اجازهٔ مشخص برای استثنا از قانون توسعهٔ فقط روی `development`، هیچ تغییر دیگری روی `feature/flame-ai-assistant` انجام نشود و PR #159 ادغام نشود.
2. پس از تعیین مسیر مجاز توسط مالک، تست قرارداد focus اصلاح و علت عدم mount شدن صفحه در browser fixture ریشه‌یابی شود.
3. همان HEAD نهایی باید frontend contracts، browser/accessibility، TypeScript/build، static checks و تست‌های MySQL/SQLite را سبز کند.
4. سپس handoff دقیق محلی با SHA نهایی و دستورات دریافت امن در WAMP به‌روز شود. آزمون بصری واقعی روی سیستم مالک هنوز انجام نشده است.

**حاکمیت:** این یادداشت فقط روی `development` ثبت شده است. `main` دست‌نخورده است؛ هیچ merge/rebase/force-push یا تغییر در PR #159 انجام نشده است.


## برداشت خط مبنای عملکرد کل اپلیکیشن — 2026-12-16

### وضعیت Git و شاخه
- شاخه پیش از گزارش: `development` در `e83adac55c9f29788949b6dc11d39f3e59a690e9`.
- گزارش با commit `1623f6f8834ee2540c82b44080d598622d43aa17` فقط روی `development` ثبت شد.
- در زمان این به‌روزرسانی، HEAD شاخه `development` برابر `1623f6f8834ee2540c82b44080d598622d43aa17` است.
- `main` در زمان بررسی روی `6f878f5185a94fc7e0757593202f8948fccdd7bd` بود و در این مأموریت تغییر داده نشد.
- PR #159 همچنان Draft/open/unmerged است؛ head مشاهده‌شده هنگام بررسی `7c1efa5ea5042fbc540ee9d7cd72046f4f33b042` بود. Checkpoint قدیمی SHA دیگری برای این PR داشت؛ این اختلاف در گزارش ثبت می‌شود و هیچ ادغام/انتقالی انجام نشد.
- برای commit مبنای `e83adac55c9f29788949b6dc11d39f3e59a690e9` اجرای push در GitHub Actions یافت نشد؛ این commit تغییر مستنداتی بود.

### کارهای انجام‌شده
- موجودی کامل Git tree شاخه بررسی شد: 1,583 فایل tracked، حجم 25,550,334 bytes (24.37 MiB).
- شمارش و توزیع فایل‌های PHP، TSX، صفحات React، Controllerها، Modelها، Migrationها، تست‌ها، workflowها و وابستگی‌ها ثبت شد.
- 29 فایل route بررسی شد؛ 552 محل تعریف route در سورس شمرده شد. این عدد با تعداد نهایی routeهای resolveشده توسط Artisan یکسان فرض نشده است.
- فایل‌های TSX بزرگ، فایل‌های عمومی، فونت، وضعیت build output، Service Worker و تنظیمات cache/session/queue بررسی شدند.
- ابزارهای benchmark موجود بررسی شدند: اسکریپت WAMP فعلی Ollama را benchmark می‌کند و Load harness موجود محدود به AI staging است؛ هیچ‌کدام در این اجرا بنچمارک جامع وب نیستند.
- گزارش تفصیلی در `docs/performance/PERFORMANCE_BASELINE_2026-12-16.md` ثبت شد.

### نتایج و محدودیت‌های واقعی
- این اجرا ممیزی ایستا بود؛ build نهایی Vite در این محیط ساخته نشد.
- حجم chunkهای JS/CSS و gzip/Brotli، زمان پاسخ HTTP، P50/P95/P99، تعداد/زمان SQL queryها، LCP/INP/CLS و ظرفیت هم‌زمانی هنوز اندازه‌گیری نشده‌اند.
- دلیل: محیط WAMP کاربر روی `127.0.0.1:8000` از محیط ابزار قابل دسترسی نیست؛ URL استقرار/staging نیز برای آزمون ارائه نشده است. هیچ ترافیک آزمایشی به سرور خارجی ارسال نشد.
- اجرای Load test موجود نیازمند staging جداگانه و تنظیم مجاز است؛ اجرا نشد.
- هیچ کد اجرایی برنامه، تنظیم production، dependency، migration یا رفتار کاربر تغییر نکرد؛ فقط مستندات baseline/checkpoint اضافه شدند.

### فایل‌های تغییرکرده
- `docs/performance/PERFORMANCE_BASELINE_2026-12-16.md` — گزارش خط مبنای ایستا.
- `docs/DEVELOPMENT_CHECKPOINT.md` — همین ثبت وضعیت.

### تست‌ها
- شمارش استاتیک Git tree و route source انجام شد.
- تست build، تست مرورگر و آزمون بار در این مأموریت اجرا نشدند؛ علت/محدودیت در گزارش آمده است.

### اقدام بعدی
- برای تکمیل baseline runtime، روی ماشین WAMP خود کاربر باید route:list، build output و اندازه gzip/Brotli جمع‌آوری شود؛ سپس درخواست‌های صفحات اصلی با session معتبر زمان‌گیری و SQL query telemetry به تفکیک route ثبت شود.
- قبل از تغییرات بهینه‌سازی، یک baseline قابل تکرار از همان DB/data و نسخه PHP/Node/Composer محیط مقصد بایگانی شود.
- توسعه بعدی فقط روی `development`؛ `main` بدون اجازهٔ ادغام صریح دست‌نخورده بماند. PR #159 ادغام نشود.


## Synchronization before FAKI Flame merge — 2026-12-17

- Owner explicitly resumed and authorized completing the merge of PR #159 into `development`.
- Verified common ancestor: `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`.
- Latest source refs before synchronization: `development` = `bb76ade874a4b9d08e62ba0cee5b72af07856ae3`; `feature/flame-ai-assistant` = `76ce1759cbe4be314443abf72f4b254c4b40f961`.
- Development-only changes since the common ancestor were limited to this checkpoint and `docs/performance/PERFORMANCE_BASELINE_2026-12-16.md`. Both are being preserved in the feature-side merge tree.
- The feature branch contained a one-off formatter workflow added solely to format the Flame contract and dispatch validation. The formatter run completed successfully; that temporary workflow is removed from the resulting tree by restoring the common-ancestor `.github/workflows/tests.yml`. The actual formatted contract remains.
- The root checkpoint additions from both branches are retained below/in sequence; the Flame-specific checkpoint and local handoff remain in `docs/ai-execution/flame-assistant/`.
- Full SQLite/MySQL/security/browser validation of the synchronized merge candidate is pending. No claim of green CI is made here.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

**Current action:** create a two-parent synchronization commit with `feature/flame-ai-assistant` as first parent and `development` as second parent; after CI, complete PR #159 into `development`.


## Flame AI Assistant — synchronization with latest development before PR #159 merge — 2026-12-17

- Owner explicitly authorized completing PR #159 into `development`.
- Latest development parent brought into this candidate: `8a1e3cb34df6353b6d6f3d6cf56e535425a8da96` (74 commits after prior base `bb76ade874a4b9d08e62ba0cee5b72af07856ae3`).
- Feature source parent: `9f106e97a4fa4faa1fe62120a8648acc72931a75`; feature work and all 74 newer development commits are preserved.
- The current overlapping source paths were reconciled without dropping either side: root checkpoint retains the full development and Flame append-only histories; `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` retains both the development hospitality refresh regression and the Flame focus-management regression assertions.
- Browser CI on prior candidate exposed stale Assistant 4 fixture assumptions; browser helper was corrected on the feature branch to scope composer lookup to the full-page chat and use its actual accessible textbox name. This corrected fixture is included in this candidate.
- All SQLite tests/build, static/frontend/OpenAPI checks, security, payment, core AI, non-Moadian, FAKI frontend/visual/accessibility snapshot, FAKI MySQL voice/chat checks and live Persian voice round-trip were green on the pre-sync feature candidate. Re-run validation against the synchronized candidate before merging.
- Manual owner-side WAMP, microphone-permission and local Qwen/Ollama acceptance remain outstanding.
- `main` remains untouched at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

**Next:** run current-head SQLite/MySQL/security/AI browser/FAKI checks, address only actual failures, then merge PR #159 into `development`.


## Flame AI Assistant — final synchronization checkpoint — 2026-12-17

- Authorized PR: #159, `feature/flame-ai-assistant` → `development`.
- Feature source before synchronization: `ca31f58b4a973a2c6ccb49684f5da2e8ccf972b9`.
- Latest development baseline integrated as the second parent: `e6c1c17d56ab5e86c1cedae1afa7f201335f1dd4`.
- Two-parent feature synchronization commit: `291b6036d80bac308de8773845f3f595f233f5af`.
- Preserved development work includes the branch management controller/UI and frontend regression tests; root checkpoint content keeps both append-only histories.
- Browser-test corrections include an isolated AI rate-limit override for CI only, a real branch-update form lifecycle after explicit approval, and resilient Playwright document-ready navigation. Production rate limiting is unchanged.
- At the time this checkpoint was written, PR #159 was open, mergeable, and ahead 180 / behind 0 relative to development. The merge itself had not yet been performed.
- Manual local WAMP/visual/microphone/local-model acceptance remains the user's local verification step.
- `main` remains untouched at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

See `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md` and `LOCAL-TESTING-HANDOFF.md` for current CI and the safe Windows update procedure.

**Next:** verify all CI on the candidate with this checkpoint, merge PR #159 into development only, then append the verified merge SHA and final results here.

## Final Flame AI Assistant merge — 2026-12-17

- PR #159: **merged and closed** — `feature/flame-ai-assistant` → `development`.
- Feature head merged: `28d46c5392e4522cffc6f073928e1f8f06666c3b`.
- Development baseline before merge: `e6c1c17d56ab5e86c1cedae1afa7f201335f1dd4`.
- Merge commit: `2d0c1ea66f7355d1d7625806d95c84475ac6a1bf`.
- Merge parents: development first, feature branch second.
- Development included the latest branch-management UI/controller/frontend regression work and retained both checkpoint histories.
- Main was not modified; verified SHA remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

### Final CI results on feature head `28d46c5`

All listed workflows completed successfully:

- Tests run `49953546277`: full SQLite PHPUnit, purchase receipt integrity, workflow regression, SQLite migration rollback/reapply, static checks, OpenAPI lint, frontend contracts, production build and loyalty regression — **success**.
- Operations MySQL run `49953546325`: MySQL 8.4 migrations, complete Laravel suite and migration rollback/reapply — **success**.
- AI browser run `49953546333`: Assistant 4 browser/accessibility, real Laravel API, form preview, explicit approval and execution lifecycle — **success**.
- Security audit run `49953546285` — **success**.
- Assistant 2 run `49953546402`: quality, security, payment and MySQL — **success**.
- Assistant 4 validation run `49953546471` — **success**.
- Assistant 1 Core run `49953546372` and Non-Moadian run `49953546286` — **success**.
- Payment gateway run `49953546360` — **success**.
- WAMP setup/contracts run `49953546310` — **success** (PowerShell parsing, private CPython runtime, safe setup smoke test and WAMP contracts).
- Persian voice run `49953546481` — **success** (Piper/Whisper, WebSocket round trip and replay protection).
- FAKI run `49953546371` and Juliet run `49953546280` — **success** (frontend, voice isolation, MySQL checks and visual/responsive validation).

Gated live staging inference/load checks were skipped by their workflow guards; they are not reported as passed. Owner-side local WAMP visual review, microphone-permission verification and local Qwen/Ollama inference remain manual acceptance tasks.

### Repository state after merge

- `development` merge commit: `2d0c1ea66f7355d1d7625806d95c84475ac6a1bf`.
- `main`: unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- No other PR or branch was merged by this operation.
- The safe local Windows update instructions are in `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`.

**Next:** update the existing WAMP checkout by fast-forwarding local `development` to `origin/development`; keep the current local database intact and perform manual AI/microphone acceptance separately.

## Hospitality local schema mismatch — 2026-12-17

- Symptom reported on the local hospitality landing page: MySQL error 1054 because the query selects `hospitality_reservations.arrival_time` and `departure_time`, while the connected local database does not have those columns.
- Root cause confirmed from the current `development` tree: the original migration `2026_12_01_175000_create_hospitality_domain_tables.php` creates `arrival_date` and `departure_date`; the later additive migration `2026_12_16_230000_add_hospitality_lifecycle_audit_and_time.php` adds the two nullable time columns and the related stay lifecycle schema. The service and controller correctly depend on the newer schema; removing the fields from the query or adding a silent fallback would hide an unapplied migration and break the check-in/checkout time policy.
- MySQL 8.4 CI on integrated code HEAD `2d0c1ea66f7355d1d7625806d95c84475ac6a1bf`: run `49954579985` succeeded for migrations, the complete Laravel MySQL suite, and migration rollback/reapply. This supports that the migration is valid on a clean MySQL database.
- No application-code change is indicated by this error alone. Local resolution is to update the existing checkout to `origin/development`, confirm the active database name, run `php artisan migrate` (never `migrate:fresh`), clear application caches, and verify both columns exist. Do not run migration commands until the intended local database has been confirmed.
- Local database access is not available from this repository review, so application of the migration and a browser re-test remain pending on the user's WAMP machine.
- Separate CI note: run `49954580073` had an unrelated Assistant4 browser failure because the branch-list request returned HTTP 429 instead of 200; it does not concern Hospitality or the MySQL migration. The dedicated MySQL workflow above passed.
- Development HEAD at the start of this diagnosis: `16334127581a63b6f0f70d206084ad1857f64887`. Main remains untouched at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.


## Flame launcher Drag & Drop, face and burning-glyph refinement — 2026-12-17

- Implemented directly on `development` after re-reading the latest branch and both root/Flame checkpoints. Starting application/test HEAD: `51dc6902544528a6fa858f58c1822d8326eee72a`; current `main` remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- Launcher position is stored under `lenya.ai.flame-launcher.position.v1` in browser localStorage, restored on mount, clamped to viewport gutters on drag and window resize, and preserved as the launcher moves with the existing persistent portal across panel open/close and Inertia page navigation.
- Pointer drag starts only from the flame stage (not the microphone control), uses pointer capture on the flame button so a non-drag press still opens the assistant, suppresses the click after an actual drag, and supports keyboard repositioning using Alt + arrow keys (Shift + arrow for larger steps).
- While dragging, the flame stage performs a restrained side-to-side wiggle; `prefers-reduced-motion` disables the wiggle. Touch input uses pointer events and the stage's `touch-action: none`.
- Simplified both eyes to smooth cyan light slits with a minimal luminous core; retained the existing wake/sleep timing and reduced-motion behavior.
- Replaced the rigid row/column code matrix with individual glyph embers emitted near the flame core; they rise, gain outward lateral drift, rotate gently, shift hue and shrink/fade as they burn out. Particle count is bounded.
- Updated frontend regression contracts for persistent position, pointer/click behavior, keyboard movement, wiggle/reduced-motion, simplified eyes and ember trajectories.
- Application paths: `resources/js/components/ai/assistant-host.tsx`, `resources/js/components/ai/flame-assistant-visual.tsx`, `resources/js/components/ai/flame-assistant-visual.css`, `resources/js/components/ai/assistant-floating-panel.css`; tests: `tests/Frontend/AI/flame-assistant-contract.test.mjs`.
- CI validation on the resulting exact commit is pending. Local WAMP visual acceptance (drag on desktop/touch, reload persistence, mobile edge clamping and animation review) remains pending and must not be reported as passed until the owner runs it.
- This is a direct additive update to `development`; no feature branch or PR was created. No merge operation was performed. `main` remains untouched.


### Drag-and-drop contract follow-up — 2026-12-17

- Accessibility hint and keyboard shortcuts are now exposed only for the floating launcher variant; the full-page hero flame is not advertised as draggable.
- Corrected the regression contract to read the touch-action declaration from the visual stylesheet rather than the TSX source.


### Browser coverage follow-up — 2026-12-17

- Added a real Playwright regression test for the floating flame: drag to a new viewport location, verify that a drag does not activate the launcher, confirm the localStorage position, reload and verify the restored coordinates, then confirm a normal click still opens the assistant.
- The exact-head browser, frontend, build, MySQL and security workflows must be checked before declaring this work CI-green.


### Regression contract source alignment — 2026-12-17

- Moved the Alt+Arrow keyboard-shortcut assertion to the FlameVisual component contract, where the launcher-only accessibility shortcut is declared. This corrects the test source reference without changing runtime behavior.


### Drag browser fixture reload correction — 2026-12-17

- The first Playwright drag run confirmed the launcher moved and stored its position, but the reload assertion timed out because the Inertia fixture replaces the static fixture URL with `/dashboard` during boot. A browser reload then requested that simulated app route instead of the static fixture file.
- The E2E now restores the fixture URL (preserving the `launcher=true` mode) with same-origin history state before triggering a full document reload. This keeps localStorage intact while ensuring the harness reconstructs the launcher after reload.
- The first run's 12 other Assistant 4 browser/accessibility tests passed; the new drag test failed only at the fixture reload locator. Re-run the exact-head browser test after this correction.


### Static-quality correction — 2026-12-17

- Exact code validation found a single lint-blocking no-unused-vars warning in `resources/js/components/ai/flame-assistant-visual.tsx`: the old `flameTime` local remained after replacing the glyph matrix with ember particles.
- Removed that obsolete declaration; no drawing behavior depends on it. Re-run static quality, frontend contracts, build, and the full exact-head test workflow.
- On the app-code candidate before this cleanup, the browser suite passed all 13 tests including drag/reload/click persistence, real Laravel AI API browser validation and action approval lifecycle passed, voice validation passed, and security audit passed. MySQL 8.4 migration passed and the full Laravel suite was still running. The CI static step failed only on the unused variable warning; later dependent OpenAPI/frontend/build stages were skipped.
- Formatter commit `1334dc91648a3e495f16827bd1cf6de672f4d767` changed only formatting in the new Playwright browser test; it did not alter application behavior.


## Local WAMP handoff for Flame launcher — 2026-12-17

- Application commit: `80edf02be98feafc30e96ca14b8326f47430119c` on `development`.
- Implemented: persistent free-position Drag & Drop with viewport clamping, click suppression, keyboard movement, subtle drag wiggle, simplified glowing eyes, and rising ember-like glyphs. Removed the stale `flameTime` lint warning.
- Validation evidence before this documentation update: 13/13 Assistant 4 browser/accessibility tests passed including drag/reload/click; real browser-to-Laravel API and action/form lifecycle passed; security and Persian voice passed on the predecessor. MySQL 8.4 suite passed on the previous candidate. Exact-head tests after the lint fix were running; do not mark the overall suite/build green until completed.
- Safe WAMP update procedure, startup and manual acceptance steps are in `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`, section “Current WAMP test handoff”.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`. No merge/rebase/write was made to `main`.


## Flame launcher inertia and wall-bounce physics — 2026-12-17

- Implemented on `development`, based on the verified launcher drag implementation at `38a1d62c9c6775c9cbd3e77c3546328a7f58a6fe`.
- New application commit: `d137454c76d2f97dcc5d20d0ca61aee5d35058d4`; follow-up grab-interruption fix: `7cb31aa13e3383ae8c78d202ee19c9838fe304a4`; flight feedback CSS: `2c3f23eb5af2e512748852f391aa8ff3d2208cbb`; frontend contract: `13822a0beee89e4ec0d66ca0e1361cffa56d5fca`.
- Drag samples are smoothed into a release velocity. A low-speed release remains in place; a faster release starts bounded inertia, clamps to viewport edges, bounces with restitution 0.58 and slows through frame-rate-adjusted friction. Reduced-motion preference disables the throw. Grabbing a moving launcher cancels the active physics frame. Final resting position is persisted using the existing localStorage key.
- Added a subtle flight glow/tilt and disabled it for reduced-motion users.
- Files changed: `resources/js/components/ai/assistant-host.tsx`, `resources/js/components/ai/assistant-floating-panel.css`, `tests/Frontend/AI/flame-assistant-contract.test.mjs`.
- Exact-head CI for `13822a0beee89e4ec0d66ca0e1361cffa56d5fca`: tests run `49961297816` pending; security audit `49961297854` in progress; operations MySQL `49961297900` in progress at checkpoint time. No suite is reported green until completed. Prior candidate `80edf02` had a failing quality job and Assistant 4 action/form E2E step; those findings are separate from this new candidate and must be inspected if they recur.
- Local WAMP visual acceptance (slow drop, fast toss, repeated edge bounces, grab-during-flight, reload persistence, mobile/reduced-motion) remains pending.
- Current `development` HEAD: `13822a0beee89e4ec0d66ca0e1361cffa56d5fca`. `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`. No PR was merged and no main operation was performed.
- Next: verify exact-head CI, correct any evidence-backed formatting/test failures, then provide the owner the updated WAMP fast-forward instructions.


## Flame launcher microphone cleanup and final CI — 2026-12-17

- Removed the decorative horizontal mic-stand path segment \`M51 58h18\` from \`resources/js/components/ai/flame-assistant-visual.tsx\`. The curved holder and vertical stem remain; the colored line below the microphone is gone.
- Corrected launcher pointer-up state so \`setDragging(false)\` always runs, including when a fast release starts inertia.
- Updated the browser drag test to wait for \`data-throwing='false'\` before checking the final resting position and its localStorage value.
- Updated the frontend contract for the current z-index rule while dragging and added a regression assertion that the SVG no longer contains \`M51 58h18\`.
- App/test commit sequence: \`688485e58844b2e62c783bcd65f20c1fa4fc028a\` (pointer-up state), \`e3227245bc2c2473865bbea9e0dc3f8a53e6c64c\` (mic underline removal), \`7bb32f702603c91e62053615e9c519ee212fd7e3\` (contract), \`493068c822b78ecc3fc985f5c05918716e059ee3\` (z-index contract), \`a15417d2eb8d643458abafe8d206cd8d9e434684\` (wait for inertia settlement).
- The first complete test run exposed an isolated CI-only 429 in the real action/form browser lifecycle. Added \`AI_RATE_LIMIT_PER_USER: '120'\` only to the test workflow's isolated Laravel API server in \`.github/workflows/tests.yml\`; production throttling and runtime application configuration are unchanged. Initial run \`49962308642\` failed; corrected full run on \`0258b54d4c673f2b15fc3cfeb542e9a765a66bb5\`, run \`49962932820\`, completed **successfully**.
- Corrected full tests \`49962932820\`: quality/SQLite full suite, purchase receipt, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and loyalty regression — **success**; Assistant 4 browser/axe tests **13/13**, real API/action/form lifecycle **success**; live Qwen3.5 inference **success**; Persian Piper/Faster-Whisper round trip **success**.
- Related successful validations on application candidate \`a15417d2eb8d643458abafe8d206cd8d9e434684\`: AI browser \`49962308632\`, Persian voice \`49962308635\`, security audit \`49962308696\`, frontend format \`49962308646\`, and operations MySQL 8.4 \`49962308652\` — all **success**. Staging load testing was skipped by its explicit workflow guard and is not reported as passed.
- Current branch head when this checkpoint was prepared: \`0258b54d4c673f2b15fc3cfeb542e9a765a66bb5\` on \`development\`. \`main\` remains unchanged at \`6f878f5185a94fc7e0757593202f8948fccdd7bd\`. No PR/branch merge was performed.
- No database migration or production rate-limit change was made. Manual owner-side WAMP visual acceptance remains pending.
- Next: fast-forward the existing Windows checkout from \`origin/development\` using the clean-tree guard and \`git pull --ff-only\`; then verify the mic underline is gone after waking the flame and test slow/fast drag, wall bounces, interruption by re-grabbing, reload persistence, touch and reduced-motion behavior. Preserve the existing local database.


## Flame launcher microphone visibility toggle fix — 2026-12-17

- Root cause: \`AssistantLauncher\` passed \`showMicrophone={!open}\` into \`FlameAssistantVisual\`. The first flame click sets both \`awake=true\` and \`open=true\`, so the microphone visibility condition became false immediately even though the flame was awake. The second click closes the assistant and sets \`awake=false\`.
- Fixed by binding \`showMicrophone={awake}\`, matching the existing visual visibility contract \`active && showMicrophone\`. First flame click wakes the flame, opens the assistant and reveals the microphone rail; the next flame click closes/sleeps the assistant and hides the microphone again. Existing panel open/close and mic push-to-talk callbacks are preserved.
- Added frontend contract coverage for the awake-state binding and toggle path.
- Added real Playwright browser coverage: \`shows the microphone after waking the flame and hides it on the next flame click\`.
- Code/test commits: \`c2ada06270ac34616d25b6fe93b9e9290262c15d\` (runtime fix), \`7d3a09a79f6c506d31fc3d6df766dfa39e0f78f8\` (frontend contract), \`b9ecd25d654a16b85647e07cbc6b7f3d83496fa3\` (browser regression). The development frontend formatter completed successfully and produced formatting-only commit \`faaa07f334cb80309382277e8a7c64a918b4c9ef\`.
- Browser workflow run \`49963909976\` on code candidate \`b9ecd25d654a16b85647e07cbc6b7f3d83496fa3\`: Assistant 4 browser/axe **14 passed, 0 failed**; the newly added microphone toggle test passed; real browser-to-Laravel API and action/form lifecycle passed. The entire AI browser workflow completed successfully.
- Security audit \`49963909654\`, Persian voice workflow \`49963909686\`, and development frontend format \`49963909846\` on the same candidate completed successfully.
- Full tests workflow \`49964172593\` on formatter-updated head \`faaa07f334cb80309382277e8a7c64a918b4c9ef\` is in progress; the quality job is running the full SQLite PHPUnit suite. Operations MySQL 8.4 run \`49963909668\` has passed migrations and is still running the full Laravel suite. Do not report either full-suite workflow as green until completed.
- Latest branch state when checkpoint was written: \`development\` = \`faaa07f334cb80309382277e8a7c64a918b4c9ef\`; \`main\` remains unchanged at \`6f878f5185a94fc7e0757593202f8948fccdd7bd\`. No merge or PR operation was performed.
- No database migration or production configuration change was made. Manual Windows/WAMP verification remains pending.
- Next: verify completion of the full SQLite and MySQL runs, then fast-forward the existing Windows checkout from \`origin/development\` using the clean-tree guard and \`git pull --ff-only\`. Test: click Flame once to show the mic, click again to hide it, and confirm the mic control can still invoke push-to-talk when shown. Preserve the existing local database.


## Measurement units catalog — CI fixes and development sync (2026-12-17)

- Open PR: #161, source `feature/measurement-units-catalog` → `development`. It remains unmerged until exact-head CI is green.
- Feature head synchronized: `b21733cdbfff0ddfd68d182e7342872b00e6d455`; latest development parent: `98d41d8216759401049ef89228854164c6185a29`. The sync commit uses both parents so no feature changes are lost.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

### Delivered
- Workspace-scoped catalog with 29 standard SI/UCUM units across mass, count, packaging, volume, length and area.
- Product-specific conversion records for packaging and non-universal count units; exact-decimal quantity and price/valuation conversion.
- Unit use in product create/edit, purchase/sales lines, inventory adjustments, transfers, stocktakes and reports.
- Historical unit IDs retained. Legacy aliases resolve to canonical meanings; historical document quantity/unit/factor snapshots are immutable.
- System defaults are protected from editing/deactivation.
- Migration includes SQLite trigger suspension/restoration around affected table rebuilds, including rollback.
- Upload size guard is a shared production method using `UploadedFile::getSize()`; unit tests cover over-limit, exact 10 MiB, empty and unknown sizes without creating large files.

### Latest fixes based on CI evidence
- Removed a duplicate `MeasurementUnitCatalog` import in `SharedOperationsService.php`. The duplicate caused PHP class-loading failure when the integrated AI actions provider resolved this service, stopping both PHPUnit Quality and the MySQL test job before rollback/re-apply checks.
- Unit conversion now uses `Decimal::multiplyDivide()` to avoid intermediate rounding; purchase/sales unit pricing and inventory valuation use the same exact arithmetic.
- Diagnostic markers were removed from production and tests. The full-service upload-limit feature test was replaced by small focused unit tests for the shared guard.

### CI evidence
- Candidate `228031e`: dependency audit **success**; Quality and MySQL jobs **failure** because the duplicate import caused a PHP process termination at `AiExtensionRegistryTest::test_optional_extension_discovery_handles_the_integrated_provider_set`. The MySQL job failed at the same PHP test before it reached migration rollback/re-apply; it was not a migration failure.
- Candidate `b21733c` contains the duplicate-import fix. Its exact-head CI is pending/running at checkpoint time. No pass is claimed yet.
- Skipped browser/live voice/staging jobs are not counted as passed unless their actual workflow result is `success`.

### Latest development work preserved
- Synchronized newest development commits, including the microphone-toggle fix and the updated AI browser/contract tests, plus the workflow and Flame WAMP handoff updates.
- Copied latest versions of `.github/workflows/tests.yml`, `assistant-host.tsx`, `assistant4.browser.test.mjs`, `flame-assistant-contract.test.mjs`, the Flame checkpoint and local handoff.
- Keep the existing database during local testing; manual WAMP acceptance is still required after merge.

### Next
1. Inspect Quality, SQLite, MySQL rollback/re-apply, security, payment and frontend build on the synchronized feature head.
2. Resolve remaining failures and ensure the PR is mergeable against current `development`.
3. Merge PR #161 into `development` only after all required checks are green.
4. Record the merge SHA and provide the Windows fast-forward/update commands for the existing checkout.
5. Never modify or merge into `main`.

## Measurement units catalog — sale snapshot argument fix and exact-head CI rerun (2026-12-17)

- Feature branch exact HEAD: `c6d59ddc819d1531931b83664d8d828299ab2c52`.
- Base `development`: `98d41d8216759401049ef89228854164c6185a29`; branch is 63 commits ahead and 0 behind. The PR remains #161, targeting only `development`.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

### Corrections committed on the feature branch
- `dd235fe33a31e6849fa44e7de010b1875cb2b7a2`: corrected the `postSale()` → `applyStock()` positional argument list. A missing nullable currency argument shifted entered quantity, entered unit ID and conversion factor into the wrong parameters. This caused MySQL composite-FK failures when posting sales and corrupted immutable unit snapshots. The call now explicitly supplies the null currency slot before the entered-quantity snapshot.
- `c6d59ddc819d1531931b83664d8d828299ab2c52`: aligned the inherited Flame frontend contract test with the current awake-state microphone visibility binding (`showMicrophone={awake}` this does not change application runtime behavior.

### Previous exact-head CI evidence (before these two corrections)
- Quality run `49969509775`: full SQLite PHPUnit **success** (1,237 tests / 10,484 assertions / 13 skipped), purchase receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality and OpenAPI lint **success**; frontend contracts **388 passed / 1 failed** because the inherited Flame test expected the obsolete `showMicrophone={!open}` binding. Build was skipped after that failure.
- MySQL run `49969509784`: MySQL 8.4 migrations and measurement-unit migration rollback/reapply **success**; complete Laravel suite **1,224 passed / 12 failed**. All 12 failures shared the same positional argument shift in sale stock movement insertion, now corrected in `dd235fe`.
- Security audit run `49969509788`: **success**.
- Earlier candidate `b21733cdbfff0ddfd68d182e7342872b00e6d455` had additional stale test expectations; those were corrected on later feature commits and are not the current branch contents.

### Exact-head CI after corrections
- Push tests run: `49971812740` (queued/pending at checkpoint time).
- Push MySQL 8.4 run: `49971812791` (in progress).
- Push security audit: `49971812796` (in progress).
- PR tests run: `49971816725` (in progress).
- PR MySQL 8.4 run: `49971816565` (in progress).
- PR security audit: `49971816596` (in progress).
- PR payment gateway: `49971816599` (in progress).
- Assistant 2 validation: `49971816842` (in progress).
- Assistant 1 non-Moadian review: `49971816582` (in progress).
- No success is claimed for any run still pending/in progress. The gated AI staging load, live inference, voice and browser jobs that are skipped by workflow guards are not counted as passed.

### Next actions
1. Poll the exact-head runs above and inspect any failing job logs.
2. Confirm the full SQLite suite, MySQL 8.4 full suite + rollback/reapply, frontend contracts, frontend build, static quality and security audit are successful on exact HEAD `c6d59dd`.
3. If any test fails, fix the actual cause on this feature branch and rerun exact-head CI.
4. Only after all required checks are green, merge PR #161 into `development`; never target or modify `main`.
5. Record the real merge SHA and final development SHA, then give the owner safe Windows fast-forward instructions. Preserve the existing local database; manual WAMP browser acceptance remains pending.

## Measurement unit catalog — PR #161 merged into development (2026-12-17)

- Pull request: #161, `feature/measurement-units-catalog` → `development`.
- Merge commit: `419101b48083c711b79231d2306513a00ddefb0d`.
- Feature branch head at merge: `41df52134434a293a272a589d7be479c1d95f82d`.
- Development parent before merge: `98d41d8216759401049ef89228854164c6185a29`.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`. No operation was performed on `main`.

### Delivered and corrected
- Workspace-scoped default catalog of 29 standard SI/UCUM measurement units spanning mass, count, packaging, volume, length and area.
- Exact-decimal standard conversion and product-specific conversion records for packaging and non-universal count units.
- Integrated unit selection and immutable quantity/unit/conversion-factor snapshots across products, purchases/sales, adjustments, transfers, stocktakes and reports.
- Historical unit IDs and legacy aliases preserved; standard system units are protected from editing/deactivation.
- Fixed sale posting's positional `applyStock()` argument list so entered quantity/unit/factor snapshots are passed in the correct slots. This resolved the MySQL composite-FK failure and prevents corrupted snapshots.
- Updated the inherited Flame microphone contract assertion to the existing `showMicrophone={awake}` runtime binding.
- Ran Oxfmt on the two CI-flagged files and verified `vp fmt --check`; temporary formatter workflow was removed after its successful run.

### Exact feature-head CI evidence before merge
All validation below ran against feature HEAD `41df52134434a293a272a589d7be479c1d95f82d`:
- Tests workflow `49973081606`: **success** — full SQLite PHPUnit suite; receipt and workflow regression suites; SQLite migration rollback/reapply; static quality; OpenAPI lint; frontend contracts; frontend build; loyalty regression.
- Assistant 2 validation `49973097226`: **success** — Assistant 2 Actions/Forms SQLite tests; static quality; frontend contracts/build; security; payment; complete MySQL 8.4 Laravel suite and MySQL migration rollback/reapply.
- Operations MySQL `49973085069`: **success** — MySQL 8.4 migrations, complete Laravel suite and migration rollback/reapply.
- Security audit `49973088088`: **success**.
- Payment gateway `49973090950`: **success**.
- Assistant 1 non-Moadian review `49973093914`: **success**.
- The one-off formatter `49973027377`: **success**.
- Gated staging load, live inference, voice and browser checks were skipped by their workflow guards; they are not reported as passed. Manual Windows/WAMP visual and workflow acceptance remains pending.

### Post-merge verification
- PR #161 reports merged with merge SHA `419101b48083c711b79231d2306513a00ddefb0d`.
- Development push validation was started on the merge commit: tests `49973883316` (queued at checkpoint time), operations MySQL `49973883381` (in progress), security audit `49973883309` (in progress), and development frontend format `49973883335` (in progress). These post-merge runs must be inspected to completion; pre-merge exact-head CI evidence is recorded separately above.
- Preserve the existing local database. No local or production migration was run by this GitHub merge operation.
- Next: verify post-merge development CI and give the owner the fast-forward commands for the existing Windows checkout; then run the manual WAMP acceptance steps for catalog creation, product-specific conversions and purchase/sale/stocktake snapshots.


## Housekeeping UX redesign — Chosi (2026-12-17)

- Scope: hospitality housekeeping form, task queue and vertical subnavigation. All writes are on `development`; no PR or merge operation was performed.
- Base development HEAD: `cad7bb05e3c98a4560d5e224953330982dc0d569`.
- Base `main`: `6f878f5185a94fc7e0757593202f8948fccdd7bd` (unchanged).
- Frontend change: task creation now uses two explicit steps (room/type, then title/description/priority); server validation errors return the user to the relevant step.
- Frontend change: rooms already occupied or carrying an active housekeeping task are excluded from the new-task room picker, preventing avoidable duplicate-task submissions. Backend validation remains authoritative.
- Frontend change: queue now supports text search, task-type filter, status filters and count summaries; empty filtered results include a one-click filter reset. The combined operations page retains the all-status default; the dedicated housekeeping page opens on active tasks.
- Frontend change: housekeeping/reservation/folio navigation is grouped as a semantic nav and marks the active subpage with `aria-current`.
- Preserved: existing POST/PATCH endpoints, idempotency keys, optimistic revision checks, branch/tenant scoping, assignment membership validation, task status transitions, inspection reason requirement, and task event history.
- Added frontend contract test: `tests/Frontend/Hospitality/housekeeping-ux.test.mjs`; wired into `test:frontend:contracts`.
- Files changed: `resources/js/pages/verticals/hospitality/live/index.tsx`, `package.json`, `tests/Frontend/Hospitality/housekeeping-ux.test.mjs`, `docs/DEVELOPMENT_CHECKPOINT.md`.
- Tests: not yet executed in this environment; exact-head GitHub Actions validation must be inspected after the commit. No local browser/WAMP test is claimed.
- Next: inspect Actions for the new exact development HEAD; correct any formatter/type/frontend contract failure, then run WAMP browser acceptance for two-step creation, room eligibility, filters, assignment, inspection and completion.
- Governance: `main` unchanged; no branches deleted, no force push/reset, no merge/PR.


### Contract-test correction after initial commit review
- Review caught that the test incorrectly expected the page to concatenate the base URL at the call site; the page intentionally uses the shared `post()` helper, which prefixes the workspace/branch base URL.
- The assertion now checks the `post('/housekeeping/tasks')` call and the shared `router.post(base + path)` helper separately.
- Correction commit: pending CI; no test pass is claimed until the new exact development head completes validation.

### CI progress after route-contract correction — 2026-12-17
- Current development HEAD: `5fdd55e055ca2a2dddf7edd1fe2574fecadf4239`; application UX commit: `03ca56f61833b60d4ab55b017adfb510a800b1df`; route-contract assertion correction: `5fdd55e055ca2a2dddf7edd1fe2574fecadf4239`.
- The new frontend contract initially asserted a literal `base + '/housekeeping/tasks'` at the page call site. Review confirmed the page intentionally uses its shared `post('/housekeeping/tasks')` helper, which prefixes `base + path`. The test now checks the helper call and URL-prefix behavior separately.
- Exact corrected-head security audit run `50106994242`: **success**.
- Exact corrected-head tests run `50106994385`: **pending** at checkpoint time.
- Exact corrected-head operations MySQL run `50106994300`: **in progress** at checkpoint time.
- Older application-head tests run `50106822432`: still in progress at checkpoint time; results are not used to declare the corrected HEAD green. Older MySQL run `50106822500` was cancelled after the branch advanced.
- WAMP AI setup contracts on application commit `03ca56f` (run `50106822433`) and Growth validation (run `50106822498`) completed successfully; these are supporting workflows and do not replace the exact corrected-head tests/MySQL validation.
- Frontend formatter run `50106822417`: pinned Oxfmt formatting step succeeded. Its formatter-only local commit was rejected by Git as non-fast-forward after newer commits reached `development`; no formatter commit was pushed and no remote code was changed by that failed step.
- No production/database migration was run. Manual WAMP visual acceptance for two-step task creation, filters, room eligibility, assignment, inspection and completion remains pending.
- `main` remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`; no PR or merge operation was performed.
- Next: inspect corrected-head tests and MySQL run results; fix only evidence-backed failures, update this checkpoint, then perform manual WAMP acceptance.


### Formatter recovery on the latest development tree
- The previous formatter run `50106822417` completed Oxfmt and per-target checks, then failed only because its local commit was based on the earlier SHA `03ca56f` while the remote branch had advanced. The stale formatter commit was rejected as non-fast-forward; no formatter changes were pushed.
- Added a harmless code comment to the current housekeeping page to trigger the same formatter workflow against the current development tree. Oxfmt will commit only via the repository workflow's normal fast-forward push.
- No reset, force push, or merge was used. `main` remains unchanged.


## Reservation booking wizard — Choslo status handoff (2026-12-17)

- Repository: `moeinmehrabanstarboy/lenya-ci-public`; task branch: `feature/reservation-booking-wizard`.
- Exact task-branch HEAD: `abc7f5ca25efa4a792e468bc54107be052487ead` (`test(hospitality): correct whitespace regex escapes`).
- Current `development` HEAD when recorded: `0a87d8fbb6b8bb0aa04176ffdcc7239ec2dcd60b`; current `main` HEAD: `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- Branch comparison against `development`: task branch is 56 commits ahead and 4 behind; the tree comparison reports 13 changed files. The task branch is therefore not a fast-forward candidate.
- No pull request exists for this task branch. No merge, rebase, force-push, or branch deletion was performed.
- Implemented scope recorded in `docs/reservation-booking-wizard/DEVELOPMENT_CHECKPOINT.md`: standalone multi-step reservation wizard; Persian two-month date-range calendar; nightly capacity API and blocked-night handling; guest-count/room/rate selection; guest details and price review; submit through existing reservation endpoint with idempotency; old single-page form retained as fallback; frontend contract and server feature coverage.
- Exact-HEAD CI on `abc7f5c`: tests run `50104027055` **success** (full SQLite PHPUnit, purchase/workflow regressions, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build, loyalty regression); MySQL 8.4 run `50104026875` **success** (migrations, complete Laravel suite, rollback/reapply); security audit `50104027047` **success** (Composer and npm dependency audits).
- Browser/axe, live inference, staging load and voice jobs were skipped by their workflow guards; they are not counted as passed. Manual RTL/mobile/desktop/keyboard/screen-reader browser acceptance remains pending.
- The task-specific checkpoint has older intermediate CI notes and should be reconciled with the exact-HEAD run results before any future handoff.
- Governance: `main` remains untouched. Per the current workflow, future development changes are to be made only on `development`; no PR or branch is to be merged without the owner's explicit instruction.
- Next: perform owner-side browser acceptance of the wizard (date-range selection and departure-day edge case, blocked nights, guest capacity, room/rate availability, validation recovery, idempotent submission, RTL/responsive/keyboard behavior). Then review the integration strategy against the latest development tree; do not merge automatically.


### Housekeeping route-state refinement — 2026-12-17
- Reset housekeeping search/type/status filters when the Inertia page mode changes. This prevents a filter selected on the dedicated housekeeping page from hiding history when navigating back to combined operations, and restores the dedicated page's active-task default.
- Base for this refinement: development `8a95c904d01f057285b38d942b842e8e1cd5029f`; `main` remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- Existing booking, room, task, assignment, inspection and audit APIs remain unchanged.
- Exact MySQL 8.4 run on the previous corrected code head `5fdd55e055ca2a2dddf7edd1fe2574fecadf4239` completed successfully, including full Laravel suite and migration rollback/reapply. Exact-head security audit also succeeded. Full SQLite/quality/frontend contract/build validation is still pending.
- This page update intentionally triggers the repository's Oxfmt workflow again on the current development tree; its commit must be a fast-forward from the new branch head.

### Housekeeping disclosure route-state fix — Chosi (2026-12-17)
- Root cause: Hospitality subpages re-export the same live React page. The shared TaskDisclosure reads defaultOpen only during its first mount, so navigating between page modes can preserve the previous disclosure's open/closed state.
- Fix: the housekeeping task disclosure is keyed by pageMode, so it remounts when Inertia changes between the combined operations page and the dedicated housekeeping page. The dedicated page opens the form by default; the combined page starts closed. Manual toggling remains available.
- Also reset the two-step task form to step 1 when the page mode changes, alongside the existing search/type/status filter reset.
- Added frontend contract assertions for the page-mode key, default-open contract and step reset. No change to TaskDisclosure shared behavior, server endpoints, authorization, idempotency, task revisions, status transitions or audit events.
- Files changed: resources/js/pages/verticals/hospitality/live/index.tsx, tests/Frontend/Hospitality/housekeeping-ux.test.mjs, docs/DEVELOPMENT_CHECKPOINT.md.
- Formatter baseline: Oxfmt succeeded on page and housekeeping contract test in run 50108176927; formatter commit 901f85e40242b81a4bd7e2343ad9923b20fcbabd. The formatter workflow now includes the contract test in its push trigger and both target lists (config commit b07c84effb718b5a35cc29c9f94595a43326ff09).
- At this checkpoint, corrected-route behavior is committed to development only after CAS verification; exact-head CI must be checked before declaring the implementation complete. Manual WAMP visual acceptance remains pending.
- main remains 6f878f5185a94fc7e0757593202f8948fccdd7bd; no PR or merge operation was performed.


### Validation-aware step reset — 2026-12-17
- Follow-up to the route-state fix: a navigation reset now returns the task wizard to step 1 only when no housekeeping validation error is present. This prevents a direct page response containing a title/description error from being reset away from the second step.
- The reset effect declares its validation dependency explicitly and retains the page-mode filter reset behavior.
- The housekeeping UX contract test now asserts validation-aware reset semantics.
- Base: `ca8bc43c7c8d1a6a973ff53684ba344df0bfc283`; `main` unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- New exact-head CI is required; no pass is claimed for this follow-up yet.

### Frontend contract formatting correction — Chosi (2026-12-17)
- Exact tests run `50108803452` on formatted application head `901f85e40242b81a4bd7e2343ad9923b20fcbabd`: SQLite PHPUnit, receipt integrity, workflow regressions, SQLite migration rollback/reapply, static quality and OpenAPI lint all succeeded. Frontend contract suite completed **390 passed / 2 failed**.
- Both failing test cases were static assertions requiring single-line JSX `aria-current` expressions. Oxfmt correctly wrapped those attributes across multiple lines. The failures were in the test regexes, not runtime behavior or TypeScript compilation.
- Corrected the step-1, step-2 and active-submenu assertions to allow whitespace/newlines around JSX expressions. The actual `aria-current` behavior and application code are unchanged by this test-only correction.
- New exact-head CI must confirm the corrected contract suite and frontend build on the current development branch. No green status is claimed until then.

## Choslo — Hospitality Reservation Booking Wizard (2026-12-17)

- شاخه مأموریت `feature/reservation-booking-wizard` از development HEAD `cad7bb05e3c98a4560d5e224953330982dc0d569` ایجاد شد.
- main در SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` باقی مانده است.
- استثنای owner-assigned این مأموریت در `AGENTS.md` و `docs/coordination/branch-governance.md` در شاخه مأموریت ثبت شده است.
- دامنه: UI چندمرحله‌ای رزرو روی همان Hospitality availability/createReservation موجود؛ هیچ منطق ظرفیت، قیمت، permission، ledger یا idempotency جایگزین نمی‌شود.
- در schema فعلی فقط یک اتاق/تعرفه و تعداد کل مهمان پشتیبانی می‌شود؛ UI تفکیک بزرگسال/کودک یا چند اتاق را جعل نمی‌کند.
- جزئیات و گام بعد در `docs/reservation-booking-wizard/DEVELOPMENT_CHECKPOINT.md` نگهداری می‌شود.


## Choslo — Hospitality Reservation Booking Wizard progress (2026-12-17)

- Implementation HEAD under validation: edab29eec1015b75367596f89472ed690c35e804.
- Branch feature/reservation-booking-wizard was cut from development cad7bb05e3c98a4560d5e224953330982dc0d569; comparison reports 21 commits ahead / 0 behind at this point.
- main remains 6f878f5185a94fc7e0757593202f8948fccdd7bd. No changes to development or main, and no PR/merge.
- Branch governance exception is registered in AGENTS.md and docs/coordination/branch-governance.md; a dedicated checkpoint exists under docs/reservation-booking-wizard/.
- Added separate Inertia route/page at /workspaces/{workspace}/branches/{branch}/hospitality/reservations/new; primary reservations CTA now opens the Wizard, with the old single-form workflow retained behind a collapsed fallback.
- Wizard now has Jalali range selection, guest count, server availability, filtering to rooms with at least one valid rate for the full selected stay, room/rate choice, reserver info, review and estimate, and final confirmation.
- Final POST uses existing HospitalityController::storeReservation / HospitalityService::createReservation; idempotency key is stable per identical payload. Existing backend capacity, scoped permission, rate validation, transaction, overlap and decimal-price protections remain authoritative.
- Current schema supports one room, one rate and total guest count only; no unsupported adult/child split or multiple room UI was added.
- Temporary Oxfmt workflow was used and removed. Formatter job 50097392189 succeeded; formatter output is committed in the feature branch.
- Security audit run 50097679860 on implementation/test commit edab29e: success.
- Full tests run 50097679962 and MySQL run 50097680046 on edab29e: queued/pending at checkpoint update. Earlier runs on different intermediate SHAs were cancelled or in progress; they are not final acceptance evidence.
- No local browser/device QA has been run in this session. Responsive/keyboard/screen-reader manual verification remains open.
- Files changed: AGENTS.md, docs/coordination/branch-governance.md, both checkpoints, app/Http/Controllers/Workspaces/HospitalityController.php, routes/hospitality.php, resources/js/pages/verticals/hospitality/live/index.tsx, resources/js/pages/verticals/hospitality/reservations/create.tsx, tests/Frontend/Hospitality/reservation-booking-wizard.test.mjs, package.json.
- Next: wait for exact implementation HEAD CI jobs 50097679962 / 50097680046; fix any reported failures; repeat final tests after fixes; do not merge without explicit owner approval.

## Choslo — calendar capacity API and Feature test (2026-12-17)

- HEAD قبل از این برش: `5987b09cf89a487a87283847e7c44f0a79752554`.
- API فقط‌خواندنی `GET .../availability/calendar` در همان scope احراز هویت Workspace و Branch اضافه شد. پاسخ، شب‌هایی را که هیچ اتاق فعال با ظرفیت لازم آزاد نیست در قالب ISO برمی‌گرداند.
- وضعیت هر شب بر پایه بازه نیمه‌باز محاسبه می‌شود: روز ورود شب را اشغال می‌کند، روز خروج شب اقامت بعدی نیست و مسدود نمی‌شود.
- API تقویم صرفاً راهنمای UI است؛ اعتبارسنجی قطعی بازه و ایجاد رزرو همچنان توسط availability و createReservation موجود انجام می‌شود.
- تست Feature دو رزرو در هر دو اتاق fixture را ثبت می‌کند و انتظار دارد شب‌های ۵ و ۶ دسامبر مسدود و روز خروج ۷ دسامبر قابل انتخاب بماند.
- فایل‌های این برش: HospitalityService, HospitalityController, routes/hospitality.php, HospitalityReservationWorkflowTest و هر دو Checkpoint.
- CI اجرای این تست روی commit این برش هنوز در انتظار است؛ اجرای محلی در این محیط انجام نشده است.
- main در SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` دست‌نخورده است؛ هیچ commit روی development یا ادغام انجام نشده است.


## Choslo — blocked-night calendar integration (2026-12-17)

- Current feature branch code/documentation HEAD before checkpoint refresh: 4310c082cd2dc7cf62e9bfecca2fda6eb2a75354. Base: development cad7bb05e3c98a4560d5e224953330982dc0d569. Compare: 36 commits ahead, 0 behind.
- Owner-authored commit c1ef4084ce4a095e481e4c7413c045c81b527a59 added GET /hospitality/availability/calendar and HospitalityService::calendarAvailability, plus a Feature test. Changes were preserved and integrated with the Wizard.
- Wizard Jalali range calendar now fetches blocked nights from the branch-scoped endpoint using visible two-month interval and current guest count. Fully booked nights are disabled; the final checkout date may still be selected when the prior stay nights are available, respecting half-open reservation semantics.
- Calendar displays loading/error status and a distinct visual legend for blocked nights. The final complete-stay availability endpoint remains authoritative before room/rate selection and the reservation create transaction remains authoritative at submit.
- Added frontend contract tests for the new route, payload, disabled state and checkout-day semantics. Corrected the route assertion to read routes/hospitality.php rather than the UI page.
- Oxfmt workflow run 50099503847: success; it formatted/verified reservation wizard source and contract test. Temporary formatter workflow was removed in commit 4310c082cd2dc7cf62e9bfecca2fda6eb2a75354.
- Security audit run 50099443603 on test/code commit dc26db5d72d1d8a783f9b373b24376faf4b3c4fe: success.
- Full tests run 50099443145 on dc26db5d72d1d8a783f9b373b24376faf4b3c4fe: in progress; full SQLite PHPUnit step still executing. Static quality, frontend contracts, build and later stages have not been verified yet.
- MySQL run 50099443237 on the same code/test commit: in progress; MySQL 8.4 migrations executing. Full MySQL suite and rollback/reapply remain pending.
- No local browser/device, visual RTL, responsive, keyboard or screen-reader QA has been performed.
- Current feature branch HEAD 4310c082 contains the same functional code/test content as dc26 plus formatter verification and removal of the temporary workflow. main remains 6f878f5185a94fc7e0757593202f8948fccdd7bd; development remains cad7bb05e3c98a4560d5e224953330982dc0d569. Neither has been changed. No PR or merge.
- Current changed files include AGENTS.md, HospitalityController.php, HospitalityService.php, root and mission checkpoints, branch-governance.md, package.json, Hospitality live page, new reservation wizard page, routes/hospitality.php, HospitalityReservationWorkflowTest.php and the new frontend contract test.
- Next: collect final quality/frontend contract/build and MySQL results from runs 50099443145 and 50099443237; fix failures if any; rerun affected CI on the final code. Then do browser QA (or report honestly if unavailable). Do not merge without explicit owner approval.

## Reservation booking wizard — Choslo integration (2026-12-17)

- Owner explicitly authorized integration of `feature/reservation-booking-wizard` into `development`.
- Exact source HEAD: `abc7f5ca25efa4a792e468bc54107be052487ead`; exact target HEAD before integration: `6ec57265bf56caa450bdcb7f1a45fceb544165ba`.
- PR #162 targets `development`. Both workstreams advanced from common base `cad7bb05e3c98a4560d5e224953330982dc0d569`, producing conflicts in the Hospitality live page, frontend contract script, and root checkpoint.
- Resolved without dropping concurrent work: merged non-overlapping housekeeping and reservation edits in the Hospitality live page; combined both frontend contract suites; retained the housekeeping checkpoint and reservation history.
- The latest housekeeping frontend contract correction at `6ec57265bf56caa450bdcb7f1a45fceb544165ba` is preserved as the first parent. The merge commit has `development` first and the exact reservation feature HEAD second. No force-push or history rewrite is used.
- Source-head validation: SQLite/full quality workflow `50104027055` **success**; MySQL 8.4 workflow `50104026875` **success**; dependency audit `50104027047` **success**.
- Browser/axe, staging load, live inference, and voice jobs were skipped by their workflow guards. Manual wizard RTL, responsive, keyboard and screen-reader acceptance remains pending.
- Integrated-head CI must complete before this is described as fully validated.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Preserve the source branch for audit/recovery.


### Final integration record — 2026-12-17

- PR #162 (`feature/reservation-booking-wizard` → `development`) is **merged and closed**.
- Merge commit: `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`; first parent `6ec57265bf56caa450bdcb7f1a45fceb544165ba`, second parent (source feature HEAD) `abc7f5ca25efa4a792e468bc54107be052487ead`.
- The source branch is retained at `abc7f5ca25efa4a792e468bc54107be052487ead`; no force-push, rebase or history rewrite was used.
- Verified compare: `feature/reservation-booking-wizard` is an ancestor of `development` (0 commits ahead / 12 behind at verification).
- Post-merge checks on exact merge commit `9ede1fc`: tests `50109896545` pending/queued; MySQL 8.4 `50109896358` in progress; security audit `50109896207` in progress; frontend format `50109896234` in progress; WAMP AI setup contracts `50109896356` in progress; Growth validation `50109896354` in progress. No integrated-head pass is claimed yet.
- Source-head CI before integration remains green: tests `50104027055`, MySQL `50104026875`, security `50104027047`.
- Manual browser acceptance for reservation calendar, RTL/responsive layouts, keyboard and screen-reader behavior remains pending.
- `main` is unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

### Chosi — exact integrated-head CI progress (2026-12-17)
- Current development HEAD at checkpoint: `d7055dfa80a72c83a71ac5252cd757437cfe4dfa`; this is documentation-only after the application merge `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`. No Hospitality application code changed in the docs-only follow-up.
- On exact application merge commit `9ede1fc`: security audit `50109896207` **success**; frontend Oxfmt `50109896234` **success**; WAMP AI setup contracts `50109896356` **success**; Growth validation `50109896354` **success**.
- Integrated tests run `50109896545`: full SQLite PHPUnit still **in progress**; Qwen3.5 model pull/version verification **success**, real Persian generation/function-call test **in progress**; Persian Piper/Faster-Whisper round trip **success**; Assistant4 browser fixture bootstrapped and real Laravel API server startup **in progress**. Staging load remains skipped by its workflow guard.
- Integrated MySQL 8.4 run `50109896358`: migrations **success**; complete Laravel suite **in progress**. Do not report the full MySQL run as green until the suite and rollback/reapply finish.
- Manual owner-side WAMP acceptance of the housekeeping form/submenu, assignment, inspection and completion remains pending. Browser/axe checks are AI Assistant 4 tests and do not replace the manual Hospitality workflow acceptance.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`; no further merge, release or change to `main` was performed.
- Next: collect final quality/SQLite/frontend contract/build, complete MySQL and browser run results for exact merge commit `9ede1fc`; fix only evidence-backed failures on `development`, update this checkpoint, then give safe WAMP fast-forward instructions.


### Choslo — integrated-head CI checkpoint (2026-12-17, live run)
- Development application merge SHA: `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`; latest development HEAD when recorded: `f2cec11b9b62cc4feb11ec1128c184639123813a` (documentation-only update after merge). Main remains `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- PR #162 is merged and closed. The feature source branch remains preserved at `abc7f5ca25efa4a792e468bc54107be052487ead`; no source-branch deletion, force push or history rewrite.
- Exact merge-head security audit `50109896207`: **success**.
- Exact merge-head frontend Oxfmt `50109896234`: **success**, including the development-only formatter commit step.
- Exact merge-head Growth validation `50109896354`: **success**.
- Exact merge-head WAMP AI setup contracts `50109896356`: **success**.
- Exact merge-head test workflow `50109896545`: still **in progress**. Confirmed successes so far: full SQLite PHPUnit suite; SQLite purchase receipt integrity; SQLite workflow regression tests; SQLite migration rollback/reapply; PHP/Node dependency installation; Wayfinder generation. Static quality is running; OpenAPI lint, frontend contract suite, frontend build and loyalty regression remain pending at this checkpoint.
- Exact merge-head MySQL 8.4 workflow `50109896358`: migrations **success**; complete Laravel suite **in progress**; MySQL migration rollback/reapply pending.
- AI-only jobs in the general tests workflow: Persian Piper/Faster-Whisper round trip **success**; Assistant 4 browser/axe and real AI API/action-form lifecycle **success**; Qwen3.5 live inference still **in progress**; staging load was skipped by its guard. These AI jobs are not Hospitality Wizard browser acceptance.
- Manual Choslo acceptance remains pending: actual reservation workflow in the Windows/WAMP browser; test two-month Jalali range, blocked-night handling, valid checkout-day selection, guest-count changes, room/rate validation, step recovery after server errors, idempotent retry, RTL/mobile/desktop, keyboard and screen-reader behavior.
- No database or production migration was run manually. No code change was made to resolve any CI issue in this checkpoint update.
- Next: poll `50109896545` and `50109896358` to completion; inspect logs for any failures; update this checkpoint with final outcomes. Then carry out or record owner-side WAMP acceptance. `main` must stay untouched.

### Chosi — exact integrated CI result and contract matcher fix (2026-12-17)
- Exact application merge commit under test: `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`; latest development HEAD before this test-only correction: `3c5ac6d2d405e4223dd642c93c0baca4ea738a22` (documentation-only commit after the merge).
- Test run `50109896545`: SQLite full PHPUnit, receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality and OpenAPI lint **success**. Frontend contract suite **407 passed / 1 failed**; frontend build was skipped because the contract suite stopped the quality job.
- The only failed assertion was in `tests/Frontend/Hospitality/housekeeping-ux.test.mjs`: it expected the maintenance description requirement as the single-line text `taskType === 'maintenance' &&`. Oxfmt wrapped the equivalent JSX expression across lines in the integrated page. Runtime validation still checks `taskType === 'maintenance'` together with a trimmed non-empty description; the issue is the contract regex's whitespace assumption.
- Corrected that assertion to allow whitespace/newlines between `taskType`, `===`, the maintenance literal and `&&`. This is a test-only adjustment; no application behavior changed.
- MySQL 8.4 run `50109896358`: full Laravel suite **success** and MySQL migrations plus rollback/reapply **success**.
- Exact merge-head security `50109896207`, frontend Oxfmt `50109896234`, WAMP AI setup contracts `50109896356`, Growth validation `50109896354`, Persian Qwen3.5 inference/function calls, Persian Piper/Whisper round trip, and Assistant 4 browser/axe plus real AI action/form lifecycle all **success**.
- Corrected frontend contracts must be rerun and the frontend build must pass on the new development head before the integrated branch is called fully green. Manual Windows/WAMP Hospitality housekeeping and reservation acceptance remains pending.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`; no merge, rebase or release action was performed in this correction.


### Choslo + Chosi integrated CI — corrected development head (2026-12-17)
- Current application/test HEAD: `c05e57dc43d06ccdd27f5a24f92d610816c27110`; `main` unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- Tests workflow `50111119676` on `c05e57d`: **success**. Full SQLite PHPUnit, receipt integrity, workflow regression tests, SQLite migration rollback/reapply, frontend dependencies, Wayfinder, static quality, OpenAPI lint, frontend contracts, frontend build and SQLite loyalty regression all passed.
- Frontend contract suite: **408 passed / 0 failed**. The previously failing housekeeping test only assumed a single-line expression; commit `c05e57d` changed its matcher to tolerate Oxfmt whitespace/newlines. No application runtime code was changed by this correction.
- Security audit `50111118903`: **success**.
- Development frontend formatter `50111118908`: **success**, including the development-only formatter workflow.
- AI/browser supporting checks in `50111119676`: Assistant 4 browser/axe and browser-to-real-Laravel action/form lifecycle **success**; Live Qwen3.5 inference/tool calls **success**; Persian Piper/Faster-Whisper round trip **success**. Authenticated staging load was skipped by its guard. These AI tests are not Hospitality Wizard browser acceptance.
- MySQL 8.4 merge-head workflow `50109896358`: full Laravel suite and migration rollback/reapply **success**. Re-run after the test-only correction, `50111118913`, had successful MySQL migrations and its complete Laravel suite was still **in progress** when recorded; rollback/reapply was pending. No new failure observed.
- Choslo PR #162 merge SHA remains `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`; source branch remains preserved. The post-merge code is validated by the green exact-head quality/build tests.
- Outstanding manual acceptance: run the booking flow in Windows/WAMP (Jalali two-month calendar, disabled blocked nights and checkout boundary, guest count and availability, room/rate filtering, validation/error recovery, retry/idempotency, RTL responsive keyboard/screen-reader review). CI Assistant 4 browser tests do not cover this.
- Next: confirm the rerun MySQL 8.4 suite `50111118913` reaches completion and migration rollback/reapply succeeds; if it is still running, retain its state accurately. Then provide Windows fast-forward instructions for the owner's existing clean checkout; preserve the local database. No merge is pending or requested.


### Choslo — completed automated validation and owner promotion (2026-12-17)
- Final application/test code commit: `c05e57dc43d06ccdd27f5a24f92d610816c27110`.
- Tests workflow `50111119676`: **success** — full SQLite PHPUnit, receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts (`408 passed / 0 failed`), frontend build and loyalty regression.
- MySQL 8.4 workflow `50111118913`: **success** — migrations, complete Laravel suite, and MySQL migration rollback/reapply.
- Security audit `50111118903`: **success**. Frontend Oxfmt `50111118908`: **success**.
- Supporting Assistant 4 browser/axe, AI browser-to-Laravel action/form lifecycle, Qwen3.5 inference/tool calls, and Persian Piper/Faster-Whisper round trip: **success**. Authenticated staging load was skipped by its guard; these checks do not substitute for Hospitality reservation-wizard browser acceptance.
- PR #162 Choslo wizard merge SHA: `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`; source branch retained.
- Owner promotion PR #163 was created and merged by the assistant through the connected GitHub integration after the owner explicitly requested promotion. GitHub reports the merge actor as `moeinmehrabanstarboy`; merge time `2026-12-17T17:21:34Z`; merge commit `17131a8ca855bab4df546c1dd823e725ec40f938`. The merge used GitHub's normal PR merge operation; no force-push, rebase, or direct branch-ref update to `main` was used.
- Formatter-only commit `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` followed the promotion on `main`; the same commit was subsequently fast-forwarded to `development` with expected old SHA `36cc1e31e772d5d6213330295d54806328aa9cba`. A later checkpoint-only commit on `development` records the promotion. At the time of this correction `development` is one documentation commit ahead of `main`; no code divergence exists.
- Remaining manual owner-side acceptance: test the Jalali two-month range, blocked nights and checkout-day boundary, capacity refresh after guest-count changes, room/rate choice, error recovery, idempotent retry, RTL/mobile/desktop, keyboard and screen-reader behavior in Windows/WAMP. No local or production database was modified by these changes.
- Next: update the owner's existing clean WAMP checkout with a fast-forward, preserve its database, and perform the above manual acceptance. No branch or PR merge is pending.


## Platform Missions & Rewards — تحلیل و طراحی (2026-12-17)

- طراحی محصول در `docs/product/platform-missions-and-rewards.md` ثبت شد.
- Commit سند: `cf2a7ad33c1ed3b3d388bc5024e25df07491968e`.
- شاخه: `development`. HEAD فعلی هنگام ثبت Checkpoint: `cf2a7ad33c1ed3b3d388bc5024e25df07491968e`.
- دامنه پیشنهادی سند: مأموریت و کیف امتیاز سراسری برای حساب `User` در Lenya؛ این دامنه از Loyalty فعلی Workspace جدا نگه داشته می‌شود.
- یافته کلیدی: Loyalty فعلی با `tenant_id`، `workspace_id` و `party_id` کار می‌کند و صفحه پروفایل موجود، پروفایل عضو باشگاه مشتری در Workspace است، نه کیف امتیاز سراسری User.
- الگوهای قابل استفاده از Loyalty فعلی: دفتر append-only، idempotency، تاریخ انقضا، برگشت امتیاز، سطح‌ها و بازخرید؛ جداول/مالکیت موجود نباید بدون تصمیم محصول با هویت سراسری کاربر ادغام شوند.
- مأموریت‌های MVP پیشنهادی: تأیید ایمیل، تکمیل پروفایل، اولین رزرو تکمیل‌شده، بازخورد معتبر، دعوت دوست پس از رزرو تکمیل‌شده و فروشگاه کوچک مزایا.
- فایل‌های application تغییر نکرده‌اند؛ فقط سند طراحی و این Checkpoint ثبت می‌شوند.
- تست نرم‌افزاری اجرا نشده است؛ تغییرات این برش مستنداتی هستند.
- تصمیم باز پیش از پیاده‌سازی: تعیین نهایی مخاطب (کاربر سراسری Lenya یا مشتریان یک Workspace) و محل/دامنه مصرف امتیاز.
- `main` در بررسی پیش از این سند روی `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` بود؛ این کار هیچ commit یا تغییری روی `main` انجام نداد.
- اقدام بعدی: پس از تعیین دامنه هویت و اعتبار امتیاز، inventory رویدادهای واقعی ثبت‌نام/تأیید هویت/رزرو/پرداخت/تکمیل اقامت/لغو/استرداد/بازخورد را انجام بده و سپس طراحی schema و API را نهایی کن.


## ادغام development به main — PR #163 تکمیل شد (2026-12-17)

- مالک پروژه صریحاً درخواست ادغام `development` به `main` کرد.
- PR #163 با عنوان `Merge validated development into main — 2026-12-17` از `development` به `main` ساخته و با روش **Merge Commit** ادغام شد.
- SHA مبدا هنگام ایجاد PR: `36cc1e31e772d5d6213330295d54806328aa9cba`.
- SHA مقصد قبل از ادغام: `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- Merge commit: `17131a8ca855bab4df546c1dd823e725ec40f938`; والد اول main قبلی و والد دوم SHA مبدا development است. PR #163 در GitHub بسته و merged گزارش شده است.
- commit خودکار formatter پس از ادغام: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`؛ فقط سه فایل رابط Assistant 4 را قالب‌بندی کرد. همین commit با fast-forward و expected SHA قبلی `36cc1e31e772d5d6213330295d54806328aa9cba` به `development` منتقل شد؛ force-push یا بازنویسی تاریخچه انجام نشد.
- اعتبارسنجی پیش از ادغام روی کد application HEAD `c05e57dc43d06ccdd27f5a24f92d610816c27110`: تست SQLite/کیفیت/build و 408 تست قرارداد frontend در run `50111119676` موفق؛ MySQL 8.4 و rollback/reapply در run `50111118913` موفق؛ security run `50111118903` و frontend formatter run `50111118908` موفق.
- بررسی post-merge روی merge commit `17131a8`: security run `50112694929` موفق شد؛ تست کامل run `50112695047` و MySQL run `50112694982` هنگام آخرین بررسی هنوز در حال اجرا بودند.
- روی formatter HEAD `1e5ca76`، security run `50113019471` موفق است؛ tests `50113019491`، MySQL `50113019601`، Growth `50113019480`، settings browser `50113019473`، FAKAP browser `50113019742`، AI browser `50113019470` و Persian voice `50113019458` هنگام آخرین poll در حال اجرا بودند. این وضعیت‌ها تا مشاهده نتیجه نهایی نباید موفق فرض شوند.
- آخرین refs هنگام تهیه این checkpoint: `main` روی `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`. `development` شامل commitهای مستنداتی بعدی است؛ compare فعلی فقط مسیرهای مستنداتی را نشان می‌دهد و هیچ فایل اجرایی‌ای جلوتر از main ندارد. سند طراحی `docs/product/platform-missions-and-rewards.md` در commit جداگانه پس از promotion ایجاد شده و عمداً در این ادغام به main منتقل نشده است.
- کاربر پذیرش دستی UI در Windows/WAMP (رزرو، تقویم، RTL، responsive و جریان‌های عملیاتی) را هنوز باید انجام دهد؛ CI جایگزین این پذیرش نیست.
- وضعیت ادغام: **تکمیل‌شده**. PR یا merge دیگری برای انتقال کد این مجموعه باز نیست. `main` با force-push/rebase/reset تغییر نکرده است.


## نتیجه بررسی‌های پس از ادغام PR #163 — وضعیت دقیق (2026-12-17)

- main اکنون روی `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` قرار دارد؛ merge commit ادغام `17131a8ca855bab4df546c1dd823e725ec40f938` و commit formatter پس از آن `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` است.
- اجرای tests روی merge commit اولیه 17131a8 با شکست static-format متوقف شد: سه فایل assistant-floating-panel.css، assistant-host.tsx، flame-assistant-visual.tsx از Oxfmt عبور نکردند. این سه فایل در commit formatter 1e5ca76 قالب‌بندی شدند.
- تکرار تست روی HEAD قالب‌بندی‌شده 1e5ca76، run 50113019491، هنگام آخرین poll هنوز در مرحله static quality بود؛ تا اتمام run نتیجه نهایی ادعا نمی‌شود.
- اجرای MySQL 8.4 روی merge commit 17131a8، run 50112694982، در آخرین بررسی هنوز در تست کامل Laravel بود؛ اجرای دوباره روی 1e5ca76، run 50113019601، نیز هنوز در تست کامل Laravel بود. migration آغازین هر دو اجرا موفق بود؛ rollback/reapply تا پایان suite pending است.
- امنیت روی 17131a8 و 1e5ca76 موفق است (runs 50112694929, 50113019471). روی 1e5ca76، Settings browser، Growth validation و Persian voice موفق شدند (runs 50113019473, 50113019480, 50113019458). AI browser نیز در اجرای tests موفق شد.
- FAKAP workspace browser run 50113019742 روی 1e5ca76 failure دارد: axe تضاد رنگی متن‌های بسیار روشن با پس‌زمینه سفید را در کارت‌های Workspace داشبورد گزارش کرده است (حدود 1.01–1.09 در برابر حداقل 4.5). این یک ایراد دسترس‌پذیری واقعی در داشبورد است؛ نباید به‌عنوان pass ثبت شود و نیازمند اصلاح مستقل روی development و اجرای مجدد browser QA است.
- آخرین توسعه در checkpoint فعلی `e0bb5390bbe1c88c5362ac1789d208fb404026bc` است. اختلاف development با main صرفاً مستندات بعد از ترویج است؛ کد اجرایی ادغام‌شده در main موجود است. سند طراحی مأموریت‌ها نیز به‌صورت مستند جدا در development باقی مانده و در محدوده PR #163 نبود.
- وضعیت ادغام: PR #163 merged/closed و تمام کد application از SHA مبدا 36cc1e31e772d5d6213330295d54806328aa9cba به main منتقل شده است. کار باقیمانده، تکمیل بررسی‌های CI پس از merge و رسیدگی جداگانه به ایراد کنتراست داشبورد است؛ نه خود ادغام.

## اصلاح قراردادهای فرانت‌اند پس از ادغام — CI مجدد در انتظار (2026-12-17)

- تست نهایی روی HEAD قالب‌بندی‌شده 1e5ca76، run 50113019491، به‌دلیل 5 assertion قدیمی شکست خورد؛ هیچ failure از اجرای PHPUnit SQLite یا static quality گزارش نشد. frontend build به‌علت توقف در مرحله contract tests اجرا نشد.
- علت‌ها: (1) `aria-keyshortcuts` در JSX چندخطی شده بود؛ (2،3) خروجی `SectionCard` در finance-kit با `return (` و خط بعدی `<Card` فرمت شده بود؛ (4) assignment متغیر confirmation در organization/edit چندخطی بود؛ (5) selector CSS `.workspace-command-page > :is(...)` بعد از formatter newline/indent گرفت.
- فقط تست‌های قرارداد اصلاح شدند و به whitespace/newline مقاوم شدند؛ هیچ منطق اجرایی production دستکاری نشد. commits: `5fb40abbab0d2ee11fbceb476ba0c4075d335c1f` (AI launcher), `0861fa6bc74eb9df67fc1b061873e700860cbb28` (BusinessVerticals), `0d7e3fccedb3e10417e29044ffcc22852e7f039b` (CoreWorkspace).
- آخرین HEAD development هنگام ثبت: `0d7e3fccedb3e10417e29044ffcc22852e7f039b`; main: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`. تست‌های مربوطه در توسعه فقط با commits جدیدتر روی development قرار دارند؛ هنوز به main منتقل نشده‌اند.
- CI روی HEAD `0d7e3fccedb3e10417e29044ffcc22852e7f039b`: security run `50114225985` success؛ tests run `50114225928` pending؛ operations MySQL run `50114225888` in progress (migration و سپس suite کامل Laravel/rollback-reapply)؛ formatter run `50114225978` pending. هیچ pass برای تست یا MySQL این HEAD ادعا نمی‌شود.
- FAKAP workspace browser run `50113019742` همچنان failure مستقل کنتراست داشبورد را نشان می‌دهد: متن‌های بسیار روشن روی زمینه سفید. این مورد در این تغییر test-only اصلاح نشده است.
- اقدام بعدی: تکمیل runهای بالا؛ اگر تست/formatter/MySQL روی exact HEAD سبز شدند، PR پیگیری برای انتقال اصلاحات تستی development به main ساخته و با روش merge عادی ادغام شود. ایراد کنتراست FAKAP باید به‌عنوان کار مستقل باقی بماند.

## Missions Acquisition & Trial Rewards — بازتعریف دامنه محصول (2026-12-17)

- درخواست مالک روشن کرد این قابلیت **موتور جذب مشتری و تبدیل به خریدار** است: ادمین مأموریت و امتیاز تعریف می‌کند؛ کاربر با تکمیل معتبر امتیاز می‌گیرد و برای دریافت دسترسی موقت نرم‌افزار/مزایا خرج می‌کند.
- سند قبلی به‌طور کامل با مشخصات جدید جایگزین شد: `docs/product/platform-missions-and-rewards.md`.
- Commit بازنگری سند: `fba0c5c1b5c603324eb44d46f6fe31896aac173e`.
- دامنه کیف امتیاز: حساب سراسری `User`؛ با Loyalty مشتریان Workspace کاملاً جدا.
- یافته اتصال پلن: پلن‌ها و امکانات در `plans` / `plan_entitlements`؛ `subscriptions` یکتا برای Tenant؛ `EntitlementService` مرجع مجوز امکانات؛ `ChangeSubscriptionPlan` جریان تغییر اشتراک موجود.
- تصمیم معماری: Trial پاداشی باید به شکل Temporary Reward Grant مستقل و زمان‌دار روی Tenant شخصی کاربر اعمال شود؛ نباید payment جعلی یا subscription پولی جدید/تمدید خودکار ایجاد کند. پس از پایان grant، دسترسی به اشتراک پایه برگردد.
- نردبان اقتصادی: یک جایزه ورودی قابل‌دستیابی از مأموریت‌های عادی؛ پلن Growth در MVP با امتیاز کامل قابل دریافت نباشد و امتیاز فقط با سقف مشخص تخفیف جزئی روی خرید پولی بدهد. پنل باید حداکثر امتیاز ممکن و آستانه جوایز را محاسبه کند.
- مأموریت‌های نمونه: تأیید ایمیل/موبایل، تکمیل پروفایل، ساخت و راه‌اندازی فضای کاری، فعالیت واقعی محصول، دعوت کاربر جدید؛ مأموریت مدرک هویتی و ویدئو فقط بعد از تأیید معتبر امتیاز می‌گیرند.
- حریم خصوصی: اصل مدرک و ویدئو تا حد ممکن توسط سرویس احراز هویت نگهداری شود؛ در صورت ضرورت ذخیره در Lenya، private encrypted storage، مجوز حداقلی، audit دسترسی، لینک موقت و حذف زمان‌بندی‌شده الزامی است. پردازش فنی چهره برای شناسایی می‌تواند داده بیومتریک حساس ایجاد کند؛ پیش از فعال‌سازی باید DPIA و بررسی حقوقی انجام شود. منابع رسمی در سند درج شده‌اند.
- فایل‌های application، migration و tests در این برش تغییر نکرده‌اند. فقط سند محصول تغییر کرده است؛ تست نرم‌افزاری اجرا نشده است.
- HEAD development هنگام ثبت این Checkpoint: `fba0c5c1b5c603324eb44d46f6fe31896aac173e`. main در بررسی: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737` و هیچ تغییری روی main انجام نشده است.
- گام بعدی توسعه: فاز صفر — inventory رویدادهای واقعی، دسترسی ادمین، مالکیت Tenant شخصی، و تحلیل ادغام Temporary Grant در EntitlementService؛ سپس migration/serviceهای فاز ۱.
- هیچ PR یا merge انجام نشده است.


## Latest development → main promotion — PR #164 (2026-12-17)

- Owner explicitly authorized promotion of the latest `development` branch to `main`.
- Source HEAD at PR creation: `4e4d2d7674c03cbb9bd32792a6ec425c8022ae6d`.
- `main` HEAD before merge: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`.
- PR #164: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/164 — merged and closed with GitHub's normal **Merge Commit** method.
- Merge commit on `main`: `8cc39cf55bc68e36d044fd6fe85d7056b8beff03`.
- Exact changed-file scope was five files: this checkpoint, `docs/product/platform-missions-and-rewards.md`, and three frontend contract tests. No application runtime files were included.
- Latest code/test commit in the PR: `0d7e3fccedb3e10417e29044ffcc22852e7f039b`. Its four exact-commit workflows completed successfully: tests `50114225928`, MySQL 8.4 `50114225888`, security audit `50114225985`, and frontend formatter `50114225978`.
- The two commits after that code/test commit were documentation-only (`fba0c5c` product design and `4e4d2d7` checkpoint refresh).
- Post-merge Actions lookup did not return runs for merge SHA `8cc39cf`; post-merge CI is not claimed as passed.
- Automated owner-side browser acceptance for reservation flows, Jalali calendar, RTL/responsive, keyboard and screen-reader behavior in Windows/WAMP remains pending.
- Post-merge compare showed `development` is fully contained in `main`; `main` is one merge commit ahead solely because the merge commit is recorded on the target branch. No force-push, rebase, reset, squash or source-branch deletion occurred.

**Next:** retain `development` as the working branch; verify post-merge CI when Actions results are available, complete owner-side WAMP acceptance, and continue the Platform Missions & Rewards implementation from the documented Phase 0 inventory.

## Full application intelligence workstream — 2026-12-17

- Dedicated branch: \`feature/flame-full-application-intelligence\`, based on \`0339f608ea3055254128e7008210a1311838a14d\`.
- Detailed checkpoint: \`docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md\`.
- Implemented profile/permission-filtered navigation, signed owner-only private account navigation, three privacy-bounded vertical read tools (Hospitality/Restaurant/Gaming), and an isolated personal-finance read tool built on existing report services.
- Reused current Core AI runtime, service layer, Workspace permissions, vertical branch authorization, and Action approval lifecycle. No unrestricted DB, shell, arbitrary URL or general-purpose executor was added.
- Flame visual files and rendering were not changed.
- Application candidate \`5d9da1e6fb9c51651d842ed60c1383c06fdd938c\`: Security Audit run \`50125627484\` passed; SQLite Tests run \`50125627599\` and MySQL 8.4 run \`50125627616\` were still in progress at the last poll. Dedicated AI browser/API run \`50126117027\` started after the workflow was enabled for this exact feature branch and remained in progress.
- No local WAMP acceptance yet. Full application access is still in progress; additional bounded vertical data coverage and final CI are outstanding.
- \`development\` and \`main\` were both last verified unchanged at \`0339f608ea3055254128e7008210a1311838a14d\`. No PR/merge occurred.

## Flame full-application intelligence — catalog and registry integration update (2026-12-17)

- Dedicated branch: `feature/flame-full-application-intelligence`; base `0339f608ea3055254128e7008210a1311838a14d`. Current application-code baseline in this tranche: `c1122b266fc4eefea6650462b80640b24c24c5e6`.
- Branch compare at the start of this checkpoint refresh: 35 commits ahead of `development`, 0 behind. `main` compares identical to the base SHA `0339f608ea3055254128e7008210a1311838a14d`; no changes were made to `development` or `main`.
- Added `docs/flame/ROUTE_CATALOG.md`: all 69 destinations explicitly registered in `NavigationTargetRegistry` (58 Workspace, 11 personal-account), including permission/profile/branch constraints. This does not claim coverage of every Laravel route or all 131 React pages; runtime `php artisan route:list` export remains outstanding.
- Added `docs/flame/ACTION_CATALOG.md`: 18 `ActionsToolProvider` definitions (15 read, 3 write), plus 6 conditional source-level tools; 24 distinct tool keys total. Only three actual business writes are currently executable and approval-gated. Other forms create temporary drafts rather than saved records.
- Added `tests/Feature/Ai/Extensions/ToolProviderIntegrationTest.php` to exercise model-facing `AiExtensionRegistry` tool definitions and read previews in private/personal-finance and Workspace/Hospitality scopes. Test is committed; exact-head CI is the validation source.
- Current candidate before this checkpoint refresh: `e677d97004e1c3e0c765a146b71f20d3ffd3fb56`.
- Security Audit run `50126231281`: success. Tests run `50126231624`: in progress (SQLite PHPUnit running at last poll; subsequent frontend/build checks pending). MySQL 8.4 run `50126231256`: in progress (migrations succeeded; full Laravel suite running). Dedicated AI browser/API/action run `50126117027`: in progress (browser/accessibility step running; API/action lifecycle steps not yet run).
- Live Qwen/Persian voice jobs skipped by workflow conditions are not counted as passes. Windows/WAMP visual and microphone acceptance remains pending.
- The current orchestrator permits bounded sequential reads but rejects multiple tool calls in one response and does not yet provide a durable multi-step write workflow. Remaining writes for sales, purchases, customers, suppliers, invoices, payments, receipts, reservations and stock operations are not registered.
- No Flame glyph/canvas/shape/color/animation/launcher visual source was changed in this tranche. No PR or merge was opened/performed.
- Detailed operational handoff: `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.

**Next:** complete exact-head CI and browser/API/action runs; inspect and correct only evidenced failures; expand bounded read tools and inventory missing module actions from their real domain services; then design/test durable multi-step write execution. Keep all work on the dedicated feature branch.

## Flame full-application intelligence resume — 2026-12-17
- Work remains isolated on `feature/flame-full-application-intelligence`; PR #166 is Draft and unmerged.
- Latest application/test formatting repair commit before the mission checkpoint refresh: `648597eaca3faf051100ed07c4287a5d0b2966f5`. The mission-specific checkpoint is `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md` and is authoritative for CI run IDs, completed work and remaining release gates.
- Formatter-only issues reported by the prior exact-head CI were corrected across seven PHP files. Exact-head CI has been re-triggered; full SQLite, MySQL, browser/API/action, live Qwen and Persian voice checks are pending or in progress. No queued/skipped/cancelled job is considered passed.
- `development` and `main` remain unchanged at `0339f608ea3055254128e7008210a1311838a14d`; do not merge without explicit owner authorization. Flame visual source remains untouched.


## Flame full application intelligence — resume update (2026-12-17)
- Continue on feature/flame-full-application-intelligence only. PR #166 remains Draft and unmerged.
- Latest implementation/test commit: 8970a7f8dc920d6b972ca83238b4c3d568aa3362. Latest operation matrix commit before this root checkpoint update: 81ae7994229a0fc00d2bf7d893c4ebd71589c7d2.
- Added SharedOperationsActionToolProvider with five approved tools: party, category, warehouse, unit and product creation. Added lifecycle/permission tests. The action catalog now records 29 source-level keys and 8 executable writes.
- Added docs/flame/OPERATION_COVERAGE_MATRIX.md as the domain-by-domain source of truth for remaining operations. Full application coverage is still incomplete.
- Exact-head PR checks for SQLite, MySQL, browser/API/action, Persian voice, Qwen and security are pending/queued. Do not treat skipped/cancelled/queued as passed.
- development remains at 0339f608ea3055254128e7008210a1311838a14d; main and development compare identical. Neither branch has been modified.
- Keep Flame appearance untouched. Do not merge without explicit owner authorization.
- Mission checkpoint: docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md.


## Flame CI refresh — 2026-12-17
- PR #166 remains Draft and unmerged. Current feature branch code is 8970a7f8dc920d6b972ca83238b4c3d568aa3362; later commits are documentation/checkpoint-only. Current PR head before this checkpoint update: 7de918a86de736cef0cc0fc52903c48b40081f72.
- Validation run set on implementation commit 8970a7f8dc920d6b972ca83238b4c3d568aa3362 was cancelled after documentation-only branch updates; these runs are not passes.
- Latest checks on the current PR head: tests 50131887370 pending, security audit 50131887557 queued, browser validation 50131887503 queued, AI Core 50131887371 queued, Assistant 2 50131887284 queued, Assistant 3 50131887242 pending, Juliet validation 50131887352 pending. No current-head green result is recorded.
- Full details remain in docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md.


## مأموریت مستقل فعال — Flame Full Application Intelligence (2026-12-17)

- مخزن: `moeinmehrabanstarboy/lenya-ci-public`
- شاخه کاری: `feature/flame-full-application-intelligence`
- شاخه پایه PR: `development`
- PR #166 عمداً Draft و ادغام‌نشده است.
- در آخرین بررسی، `development` و `main` هر دو روی `0339f608ea3055254128e7008210a1311838a14d` بودند؛ این مأموریت هیچ تغییری روی آن دو شاخه نداده است.
- آخرین commit کد/تست این tranche: `c076c0bb3b4f71a764c80f0031c6074c9f6c3da2`. آخرین checkpoint مأموریت: `16d3fd956e94333e49eecab7aba918dc38094113`.
- وضعیت قابلیت‌ها: 31 کلید ابزار منبع، 10 عملیات نوشتنی؛ 7 عملیات Shared Operations شامل ایجاد طرف تجاری/دسته‌بندی/انبار/واحد/کالا و پیش‌نویس خرید/فروش.
- CI قبلی روی HEAD قبلی formatting، fixture تست واحد اندازه‌گیری و در نتیجه SQLite/MySQL را شکست داد؛ دو ایراد قالب‌بندی و fixture اصلاح شده‌اند. تست‌های دقیق HEAD جدید هنوز باید اجرا و تأیید شوند؛ هیچ نتیجه‌ای پیشاپیش Pass تلقی نشود.
- فایل‌های تغییرکرده این tranche: `app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php`, `tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.
- گام بعد: تأیید CI exact-head؛ سپس ادامه عملیات کامل Shared Operations و ماژول‌های باقی‌مانده طبق ماتریس پوشش. تست‌های مجوز مثبت/منفی، جداسازی tenant/workspace/branch، idempotency و approval برای هر عملیات لازم است.
- ظاهر، رنگ، انیمیشن، میکروفون و لانچر شعله دست‌نخورده بماند.
- هیچ ادغامی انجام نشود؛ `development` و `main` دست‌نخورده بمانند تا مجوز صریح مالک.
- مرجع جزئیات و ادامه کار: `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.


## مأموریت مستقل فعال — Flame Full Application Intelligence (ادامه 2026-12-17)

- شاخه کاری: `feature/flame-full-application-intelligence`؛ PR #166 باز، Draft و ادغام‌نشده.
- آخرین وضعیت بررسی‌شده پیش از ثبت این checkpoint: `development` و `main` هر دو روی `0339f608ea3055254128e7008210a1311838a14d`؛ هیچ تغییری روی آن‌ها اعمال نشده است.
- در این tranche ارائه‌دهنده عملیات مشترک بازسازی شد و ۷ ابزار اضافه شد: پنج تغییر وضعیت طرف تجاری/دسته‌بندی/انبار/واحد/کالا و دو ویرایش دسته‌بندی و انبار. همراه با پنج عملیات setup و دو پیش‌نویس خرید/فروش، مجموع عملیات نوشتنی Shared Operations برابر ۱۴ است.
- مجموع فعلی کاتالوگ: ۳۸ کلید ابزار منبع و ۱۷ عملیات نوشتنی. این اعداد به معنی پوشش کامل نرم‌افزار نیستند.
- تست‌ها به‌روزرسانی شده‌اند، اما اجرای موفق exact-head هنوز تأیید نشده است. آخرین CI مشاهده‌شده فقط چند check queued داشت؛ نتیجه queued/skipped/cancelled به معنی pass نیست.
- فایل‌های تغییرکرده: `app/Ai/Actions/Providers/SharedOperationsActionToolProvider.php`, `tests/Feature/Ai/Actions/SharedOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, checkpoint مأموریت شعله.
- اقدام بعدی: poll و اصلاح CI exact-head؛ سپس ابزارهای update/conversion کالا و واحد، عملیات انبارداری با سیاست ریسک مستقل، خریدوفروش و سایر ماژول‌ها طبق ماتریس.
- ظاهر، رنگ، انیمیشن، میکروفون و لانچر شعله دست‌نخورده بماند.
- هیچ ادغامی انجام نشود؛ `development` و `main` تا اجازه صریح مالک دست‌نخورده بمانند.
- مرجع جزئیات: `docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md`.


## Flame full-application intelligence — Store reference read continuation (2026-12-17)

- Active feature branch: `feature/flame-full-application-intelligence`; PR #166 remains Draft/open/unmerged.
- Latest application code/test candidate: `787deaaf64f314caa0946028056f96df9d0fe31d`. Latest dedicated Flame mission checkpoint: `9a7f2f547e5ab55e5c0909aa20771c85915a52f9`; latest assistant checkpoint: `f476ee3d6a63b35bbb8daf49157c5dfaae7c7b58`.
- Added `StoreCatalogExtensionService::referenceData` and `store.reference_data.read` for up to 100 active branches, accessible warehouses, active categories and active measurement units. It is read-only, scope-checked and excludes customer/contact data, order records, inventory balances/movements, price lists and financial data.
- Fixed the variant test expectation: persisted attribute value is `آبی`, not the display label `رنگ آبی`. Added integration assertions for bounded Store reference data and sensitive-field exclusion.
- Exact candidate `fa3f9d0a...` had one matching test-only failure on SQLite and MySQL; security audit succeeded. Re-run set for code/test candidate `787deaaf...`: SQLite tests `50188377345` pending, MySQL 8.4 `50188377630` in progress, security audit `50188377657` success at last poll. Do not mark the candidate green until all exact-head checks pass.
- Coverage accounting in Flame docs is updated to 80 source-level keys / 57 executable writes; Store variant/reference reads do not increase write count. The 131-page inventory is still not fully covered.
- At last GitHub comparison, the feature branch was 255 commits ahead / 374 behind `development` (diverged). `development` is `225aa24bec00c5439fe859d3db302cc4d62b42f3`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Development is 374 commits ahead of main; no main changes were made by this mission.
- No merge, rebase, force-push, PR transition or change to `development`/`main` was performed. Continue only on the assigned feature branch and keep PR #166 Draft until owner authorization.
- Next: complete exact-head CI, then add further Store page reads only through existing domain services with field-level finance/customer privacy. Continue page-by-page reconciliation and preserve explicit approval, idempotency, audit and role/tenant/branch checks for writes.


## Flame full application intelligence — model catalog and authorized page map (2026-12-18)

- Active mission branch: `feature/flame-full-application-intelligence`; current implementation SHA at update time: `f9762b91e925e41a153e883bb8c6c3333eaed0d8`.
- Added Store reference data and privacy-safe sales/purchase order status read tools. Order summaries omit internal order IDs, party identity/contact, line data, amounts, unit prices, payments and financial accounts.
- Raised model-facing tool catalog defaults to 128 definitions / 96,000 bytes and per-turn read-only calls to five sequential calls; added explicit omitted-catalog logging and regression coverage beyond the previous 32-tool default.
- Prompt now treats the current permission/profile-filtered tool list as authoritative across all Lenya domains and reports unsupported data categories rather than guessing.
- Added ApplicationCapabilityContextProvider: sends only authorized navigation page keys/labels and limited non-sensitive Workspace metadata. Private and Workspace scopes are isolated. No signed URLs, internal IDs, membership rows, credentials or permission internals are included.
- Exact-head CI for `f9762b91...`: security audit success; SQLite tests pending/not started; MySQL 8.4 in progress at migrations. Further commits after this SHA require fresh CI. No green claim until all required checks pass.
- At the last compare: feature branch 280 ahead / 377 behind `development` (`fac514adcd9efd83d06ef1cd3f821c55c0901e1f`). PR #166 remains Draft/open/unmerged with stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; no `development` or `main` modifications.
- Outstanding: confirm model catalog token/context fit, complete CI, continue controller/service/policy reconciliation across all 131 page modules, and implement/test the remaining safe reads and approval-gated actions. Flame visual/animation/microphone/launcher remain unchanged.


## Flame assistant — model context and expanded page map (2026-12-18)

- Active mission branch: `feature/flame-full-application-intelligence`; latest verified code/test head at update time: `040adbcee85b9e369c260a52017f8fd4c521fcee`.
- Tool catalog defaults: 128 definitions / 96,000 bytes, with omitted-definition logging; sequential read-only calls per turn: 5. Prompt treats registered tools as authoritative and preserves approval boundaries.
- ApplicationCapabilityContextProvider supplies scoped private/Workspace metadata and authorized page keys/labels only.
- NavigationTargetRegistry expanded to 85 destinations (74 Workspace + 11 private account), filtered by permission, Workspace profile and branch access. Added Store orders/customers/suppliers/reports/purchase-payments; Operations catalog/parties/cash register/POS; Payroll components/time entries/corrections/contract revisions; and three vertical report destinations.
- Exact-head validation at 040adbcee85b9e369c260a52017f8fd4c521fcee: tests pending, security pending, MySQL 8.4 in progress. Previous SHA success does not validate this latest change.
- Feature branch diverged from development by 293 ahead / 377 behind at last compare; development `fac514adcd9efd83d06ef1cd3f821c55c0901e1f`. PR #166 remains Draft/unmerged and has stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge; no development/main modifications.
- Remaining: exact CI and browser/static checks, model context-window validation, and controller/service/policy audit for the 131-page baseline. Navigation destination mapping is not the same as read/write feature completion.


## Flame assistant — party directory and navigation syntax repair (2026-12-18)

- Current mission branch: `feature/flame-full-application-intelligence`; latest source fix: `f16e4b19ecac6c656c645bc05389b017baab572f`.
- Added `operations.party.directory.read` using `SharedOperationsService::partyDirectoryData`, with 20-row pagination, profile-specific permission exposure, and existing tenant/workspace/branch guards. Output excludes phone/email/address/contact data; opaque party_id/revision are for tool arguments only.
- ActionsToolProvider has 22 definitions (19 read / 3 write); aggregate source catalog 82 keys / 57 executable writes.
- The previous SQLite run at `040adb...` reported 1,275 tests, 10,215 assertions, 65 errors, 27 failures, 13 skips. Root cause was a missing closing bracket in `NavigationTargetRegistry.php` for `workspace.operations_parties`; this produced a ParseError and caused downstream registry/provider failures. Corrected in `f16e4b...`.
- Previous MySQL run was cancelled after rollback/reapply migrations succeeded; previous security audit succeeded. Latest exact-head checks after this syntax fix and party directory are still pending/queued; no green claim.
- Latest compare: 305 ahead / 382 behind development (`62a69a2190423e3609352297ee76c9794338b092`). PR #166 remains Draft/open/unmerged, stale base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase or changes to development/main.
- Outstanding: verify full CI, continue 131-page operation coverage, test the party directory on branch-restricted roles, and measure tool/context payload against local model window.


## Flame assistant — Store order-line intelligence and test fixtures (2026-12-18)

- Active branch: `feature/flame-full-application-intelligence`; current code/test candidate: `9b668d7259e15c336a110fd55034337632e87518`.
- Added `store.order.items.read` for exact authorized sales/purchase order numbers. Output is capped at 100 items and includes product name/SKU/unit and ordered/returned quantities; no party identity/contact, unit prices, totals, payments, financial accounts or internal IDs.
- Tool prompt sequence: `store.orders.read` then `store.order.items.read` using exact visible order number/kind. `ActionsToolProvider` has 23 definitions (20 reads / 3 writes); aggregate catalog 83 keys / 57 writes.
- Fixed two test-only issues found after the previous SQLite run: bind mocked trusted conversation before resolving `AiExtensionRegistry`; explicitly set `commercial.retail` in the navigation chat fixture. No permission checks were loosened.
- Latest CI for `9b668d...`: tests pending; MySQL 8.4 in progress; dependency audit success. Browser validation on prior prompt SHA is in progress. Earlier browser/API/approval lifecycle on `f16e4b...` passed but predates the new detail tool.
- Latest compare: 325 ahead / 387 behind development (`0d380039c9049e5cabeafcb65cf4c86e3da3a961`). PR #166 remains Draft/open/unmerged with stale base SHA `0339f608ea3055254128e7008210a1311838a14d`. No rebase/merge; no development/main changes.
- Outstanding: exact-head tests/MySQL/browser validation, measure actual model context payload vs Ollama context window, and continue 131-page operation audit. High-impact payments/posting/refunds/settlement, fiscal credentials/submission, payroll payment, secret rotation, external messaging and destructive actions remain approval-gated or human-controlled.

## مأموریت Flame — پوشش هوشمندی کل برنامه (به‌روزرسانی 2026-12-18)

- مخزن: moeinmehrabanstarboy/lenya-ci-public؛ شاخه کاری مجاز: feature/flame-full-application-intelligence.
- آخرین HEAD: 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e.
- development در آخرین بررسی: be814f8f9654555beff6e98c1fbcca921deab261؛ main: 0339f608ea3055254128e7008210a1311838a14d و در این مأموریت بدون تغییر.
- PR #166 باز، Draft و Unmerged؛ base=development، head همان HEAD بالا. مقایسه feature با development: 588 ahead / 432 behind، diverged؛ merge-base=0339f608ea3055254128e7008210a1311838a14d. هیچ merge/rebase/cherry-pick انجام نشود.
- ممیزی صفحه‌ای: 131 صفحه React/TypeScript فهرست و به ماتریس عملیات متصل شده‌اند؛ ماژول مشترک Payroll components جداگانه ثبت شده و جزو شمارش 131 صفحه نیست.
- کاتالوگ فعلی: 108 کلید ابزار / 67 عملیات نوشتنی. ActionsToolProvider: 38 (29 read / 9 write)؛ SharedOperationsAction: 22 write؛ VerticalOperationsAction: 24 write؛ ProjectAccounting: 3 write؛ Manufacturing: 4 write؛ LoyaltyAction: 4 write؛ PayrollAction: 2 (1 read / 1 write)؛ providerهای read/navigation/form نیز در Action Catalog شمارش شده‌اند.
- برش‌های تکمیل‌شده: owner-scoped private finance reads؛ bounded business financial-account directory و create/update/activate-deactivate با approval و SHA-256 revision fingerprint؛ income/expense category read/create؛ budget read/create/status با جلوگیری از بازه‌های فعال هم‌پوشان؛ active workspace-member directory بدون contact data؛ branch-transfer status read-only؛ Payroll component directory بدون amounts/formulas؛ Restaurant dining-table update و available/out_of_service transition؛ Gaming station update و maintenance transition. Vertical records read اکنون selectorهای model-only برای area/table/station دارد و PromptComposer نحوه استفاده از آن‌ها و محدودیت default accessible branch را توضیح می‌دهد.
- مرزهای محافظت‌شده: personal-finance writes تا طراحی lifecycle مستقل owner-scope فعال نیستند؛ ledger posting/reversal، payments/refunds/settlement، tax/fiscal submission، حساسیت‌های payroll/HR، membership/security/credential تغییرات، branch transfer state transitions و hard-delete همچنان انسانی/دامنه‌محور باقی می‌مانند. هیچ hard-delete ابزارمحوری اضافه نشده است.
- فایل‌های اصلی تغییرکرده: ActionsToolProvider.php, VerticalOperationsActionToolProvider.php, VerticalOperationsReadToolProvider.php, PersonalFinancePageReadToolProvider.php, PayrollActionToolProvider.php, FinancialAccount.php, UpdateFinancialAccount.php, SetFinancialAccountStatus.php, تست‌های Feature در tests/Feature/Ai/Actions/, PromptComposer.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md و checkpointهای Flame.
- تست‌های افزوده/تغییریافته شامل private-finance page reads، financial-account directory/lifecycle، budget/category lifecycle، workspace member directory، branch transfer read، payroll component read، Restaurant/Gaming table/station lifecycle و PromptComposer guidance هستند.
- CI قبلی روی b30f838aef155b9b069d391e0be6e9a9e2eb34b5 قبل از اجرای تست‌ها به‌علت doubled namespace separators در فایل تست‌ها شکست خورد؛ import/namespaceهای هفت فایل تست اصلاح شدند. روی HEAD فعلی 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e: tests run 50209515570 pending، MySQL run 50209515536 pending، security audit 50209515597 pending؛ browser validation run 50209511393 روی SHA قبلی 68cd46432ccc76b6fa6fc49e605d9af37df3342f در حال اجراست. هنوز هیچ نتیجه‌ای را green یا تست نهایی محسوب نکن.
- تست محلی WAMP، browser RTL/responsive، full SQLite + MySQL 8.4، PHP syntax/static، frontend build/contracts و security regression نهایی باقی است. طبق درخواست مالک، اجرای کامل نهایی پس از تثبیت توسعه انجام شود؛ CI خودکار را مانیتور کن و هر شکست واقعی را اصلاح کن.
- اقدام بعدی: منتظر نتیجه exact-head CI؛ دریافت logهای شکست؛ اصلاح علت واقعی؛ سپس اجرای نهایی full test matrix و ثبت نتایج. PR همچنان Draft/unmerged بماند.

قواعد ثابت: main دست‌نخورده؛ development فقط خواندنی در این مأموریت feature؛ هیچ merge/rebase/cherry-pick بدون اجازه صریح؛ checkpoint بعد از هر tranche به‌روز شود.

## Flame continuation checkpoint — 2026-12-18 (latest)

- Working branch: `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint documentation: `e75240daddf821ed39c687ee0b7e9069f8e31b8a`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 is open, Draft, unmerged; head matches feature HEAD, base is development.
- Branch compare is diverged: 603 commits ahead / 436 behind; merge base remains main SHA `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase or cherry-pick; do not write to development or main.
- Catalog is now 110 source-level tool keys / 69 executable writes. VerticalOperationsActionToolProvider has 26 approved workflow writes. Page inventory is correct at 131 route-page modules plus one shared Payroll components module (132 TSX/JSX files total).
- Latest tranche: `restaurant.modifier_group.create` and `restaurant.modifier.create` added using RestaurantService domain methods and existing preview/approval/idempotency/audit lifecycle. Modifier group selection bounds and modifier active-group/decimal-price validations remain in the domain service. `vertical.records.read` now returns model-only `selector_id` / `group_selector_id` for modifier group/modifier selection. PromptComposer instructs the model to read the modifier group selector first and never show internal IDs.
- Tests added/extended in `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php` to verify preview does not mutate, approval before execution, read-back selectors, currency scope and replay safety. Full test execution is intentionally deferred until implementation is complete, per owner instruction.
- Files changed in latest tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`, `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, and checkpoint files.
- GitHub CI automatically triggered on exact HEAD `e75240d...`: tests run `50211149508` pending; MySQL `50211149244` in progress; browser validation `50211149254` in progress; security audit `50211149249` pending. A tests run `50211082363` on the immediately previous SHA was also in progress when last checked. Do not mark any of these green until completed.
- Outstanding work remains broad: continue page/domain reconciliation, add safe domain-backed read/write coverage, keep destructive/high-impact/financial/security actions human-gated, and finish the full SQLite + MySQL 8.4 + PHP/static + frontend + browser + security matrix only after development is complete. Local WAMP smoke test remains outstanding.
- Next action: continue auditing page-level operation families and add the next safe, bounded domain workflows; update this checkpoint after each tranche. Keep PR #166 Draft/unmerged.

## Latest restaurant modifier lifecycle — 2026-12-18

- Added `restaurant.menu_modifier.transition` for reversible modifier-group active/inactive and modifier available/unavailable transitions. It uses `RestaurantService::transitionMenuState`, requires restaurant.manage, exact selector/revision, preview/approval, trusted idempotency, domain locking and audit.
- The modifier group and modifier selectors are model-only; PromptComposer now directs the assistant to use `vertical.records.read` first and never expose internal selectors.
- Current catalog: 111 keys / 70 executable writes; VerticalOperationsActionToolProvider: 27 writes.
- Feature HEAD before checkpoint update: `2779335788d80dac2fed941260c8e7190e8f300d`. `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare: 613 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Test added to `VerticalOperationsActionToolProviderTest.php` for group/modifier creation, read selectors, approved deactivation/unavailability, currency scope and idempotent replay. Full tests remain deferred to the end.
- Exact-head CI for `2779335788...`: tests run `50211390400` pending, MySQL `50211390481` pending, browser validation `50211390458` queued. Runs for earlier SHAs were cancelled by newer pushes; none are final pass results.
- Latest touched files also include `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Next: continue auditing page-specific operation families and add safe domain-backed capabilities; retain all human-only risk gates. Run complete SQLite/MySQL 8.4, PHP/static, frontend and browser/security checks only after feature development is complete.

## Gaming tariff workflow tranche — 2026-12-18

- Added `gaming.tariff.update` and `gaming.tariff.status.set` through `GamingCenterService::updateTariff` / `setTariffStatus`. Only branch-owned tariffs are mutable; global Workspace tariffs are rejected by preview. Both require `gaming.manage`, exact selector/revision, preview, approval, idempotency, domain audit and currency revalidation.
- Gaming catalog read now exposes model-only tariff selector/revision/branch_id. Inactive tariffs are included only in management context so authorized managers can reactivate them; other readers continue to see active tariffs only.
- Added Feature test for create preview non-mutation, approved update, approved deactivation and inactive read-back. Test execution is deferred until the end of the development mission.
- Catalog is now 113 keys / 72 executable writes; VerticalOperationsActionToolProvider has 29 writes. Page inventory remains 131 route pages + one shared Payroll module.
- Feature HEAD before checkpoint documentation: `5c24dad2cae5d06bf241fd1f7effb494018e98e7`. development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare 626 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Exact-head CI for `07716075...` (before the test formatting commit): tests `50211726370` pending, MySQL `50211726403` queued, security `50211726442` queued. Browser validation `50211668957` was running on previous SHA `325c68b...`. These are not final test results.
- Files changed in this tranche: `GamingCenterService.php`, `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, action/operation/page coverage docs and checkpoints.
- Next: continue auditing the 131 route pages and available domain service methods, integrate only bounded reversible/approval-gated operations, and keep payment/settlement/session lifecycle/financial posting/security/destructive actions human-gated. Final SQLite/MySQL/PHP/static/frontend/browser/security matrix remains outstanding.

## Flame exact-head continuation — 2026-12-18

- Feature branch: `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint writes: `d536b1f307973e70110fdc902200ce9fbe5ad0ee`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare feature vs development: 676 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Reconciled catalog: **120 distinct tool keys / 75 executable writes**; `VerticalOperationsActionToolProvider` has 32 write definitions. Page inventory remains 131 route pages plus one shared Payroll module.
- Latest capabilities: Restaurant modifier group/modifier create; reversible category/item/modifier state transitions; attach active modifier groups to menu items; kitchen progression only submitted→confirmed→preparing→ready (no completion/cancellation). Gaming branch tariff update/status; bounded Gaming aggregate reports read (93-day cap, reports.view, finance totals gated by finance.view); Gaming pending reservation confirmation with compatible available station selector and server-side overlap/session/waitlist rechecks.
- Latest modified files include `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `GamingCenterService.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Tests added for Gaming reports aggregate/date bounds, reservation confirmation and station assignment, branch tariff update/deactivation/inactive read-back, Restaurant menu state transitions, modifier group creation/attachment and kitchen progression. Full tests remain intentionally deferred until implementation is complete.
- Exact-head CI for `d536b1f...`: tests run `50213115792` pending; browser validation `50213115734` in progress; security audit `50213115823` in progress; MySQL `50213115721` in progress. Prior SHA runs were cancelled by newer pushes; do not treat them as final pass results.
- Outstanding: continue audit across all page families and integrate safe domain-backed capabilities. Keep payment/settlement, session start/end, reservation cancellation/no-show, external effects, tax, payroll compensation, credentials/security, bulk data and destructive operations human-gated. Final SQLite + MySQL 8.4 + PHP/static + frontend + browser/security matrix remains outstanding.
- PR #166 remains Draft/unmerged; do not merge. main and development remain untouched.

## Exact-head handoff — 2026-12-18 (latest)

- Feature branch `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint writes: `49f08ea7065ccef90f6a44f4589e400fc212ca9f`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare: 705 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Catalog: **124 distinct tool keys / 79 executable writes**; `VerticalOperationsActionToolProvider` has 36 approved writes. Page inventory remains 131 route pages + one shared Payroll module.
- Latest added operations: Hospitality housekeeping task assignment by exact unique active branch-staff name (server resolves user ID); Gaming waitlist waiting→ready→assigned; Gaming reservation confirm/arrive (arrive only within scheduled window); Gaming aggregate reports read (93-day cap, reports.view, financial totals finance.view); Gaming branch tariff update/status; Restaurant menu state, modifier create/attach, and non-terminal kitchen order progression.
- Latest modified files: `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Feature tests added for housekeeping assignment, Gaming waitlist assignment, reservation confirm/arrival, aggregate reports, branch tariff update/status, Restaurant menu/modifier lifecycle and kitchen progression. Full tests remain deferred until implementation is complete.
- Exact-head CI for `49f08ea...`: tests run `50213802438` pending; MySQL `50213802501` queued; browser validation `50213802485` in progress; security audit `50213802450` pending. Previous SHA runs were cancelled by newer pushes; none are final verification.
- Remaining work: continue 131-page domain/route reconciliation, implement safe remaining reads and reversible operations where domain contracts support them, maintain human-only gates for payments/settlement, session lifecycle, cancellation/no-show, external effects, tax, payroll, credentials/security, bulk data and destructive operations. Final SQLite + MySQL 8.4 + PHP/static + frontend + browser/security matrix is still outstanding.
- PR #166 stays Draft/unmerged. Do not modify or merge `development` or `main`.

## Hospitality assignment continuation — 2026-12-18

- Feature HEAD before checkpoint writes: `88b820d8f5d0fa37945f65d5ed49ac9b1b524515`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 open Draft/unmerged. Feature compare 710 ahead / 436 behind, diverged; merge base main. No merge/rebase/cherry-pick.
- Catalog: 124 distinct tool keys / 79 writes; VerticalOperationsActionToolProvider 36 writes; page inventory 131 route pages + shared Payroll module.
- Added `hospitality.housekeeping.task.assign`: open task, expected revision, exact unique active branch-staff name; account ID is resolved server-side and never returned. Preview/approval/idempotency and domain membership revalidation remain in place. Task title is intentionally not exposed.
- Feature tests added for housekeeping assignment, Gaming waitlist readiness/assignment, reservation confirm/arrival, Gaming aggregate reports/date bounds, Gaming tariff update/status, Restaurant menu/modifier lifecycle and kitchen progression. Full tests are now being prepared for final verification; they have not been marked passed.
- Exact-head CI for `88b820d...`: tests `50213929548` pending; MySQL `50213929428` queued; browser validation `50213929436` in progress; security audit `50213929459` in progress. Previous security run `50213802450` passed on prior SHA `49f08ea...` only.
- Outstanding: final SQLite + MySQL 8.4, PHP syntax/static, frontend build/contracts, browser validation and security regression; inspect logs and fix any failures before declaring complete. Keep PR Draft/unmerged.

## Verification repair — 2026-12-18

- Feature HEAD before checkpoint writes: `e5b4419689a9500977eab5d3fe3ddd3da907cd34`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged; PR #166 open Draft/unmerged.
- Previous full SQLite suite `50213929548` failed before PHPUnit execution because `VerticalOperationsActionToolProvider.php` had malformed duplicated input-schema text appended after the class (`ParseError: Unmatched ']'`). The schema block was reconstructed inside `inputSchema`, the duplicate waitlist schema removed, and the malformed tail removed. This is a verified source-level correction, not yet a passing test result.
- Current exact-head CI for `e5b4419...`: tests run `50214639980` pending; MySQL `50214639977` in progress; browser validation `50214640004` in progress; security audit `50214639966` queued. Older successful security run `50214579553` was on prior SHA `72e14bf...`, not exact current HEAD.
- Catalog: 124 distinct keys / 79 writes; VerticalOperationsActionToolProvider 36 writes. Latest tests cover all recent Restaurant, Gaming and Hospitality operations; full matrix remains outstanding.
- Next: inspect exact-head CI results, fix any failures, then rerun full SQLite/MySQL/PHP/static/frontend/browser/security checks until exact source code passes. Keep PR Draft/unmerged and do not touch development/main.


## Flame continuation and verification repair — 2026-12-18

- Working branch: `feature/flame-full-application-intelligence`. Latest feature HEAD at this checkpoint entry: `dcdc40b238478d7c8e12a9bc299e185ce10991c4`.
- Protected refs rechecked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 remains open, Draft, unmerged, target `development`. Never merge/rebase/cherry-pick or write to development/main without explicit owner approval.
- Feature vs development remains diverged: 733 commits ahead / 436 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not treat this branch as merge-ready.
- Verified inventory: 131 route/page modules are mapped to route/controller/operation families; this is not full service-level coverage or AI enablement for every operation. Action catalog is 123 model-facing keys, 78 approval-gated business writes, 35 vertical write definitions, plus one temporary form-draft capability (not a business write). Per-user tools remain filtered by profile, tenant, branch and permission.
- Latest code fix: `hospitality.rate.create` had a registered action but no matching input schema, which caused the vertical write catalog construction to fail. The schema was restored and a regression test added to validate that every registered vertical write has a strict object schema, disallows extra properties and declares required/properties fields.
- Latest execution fix: `VerticalOperationsActionToolProvider::execute()` now retains the trusted Tenant object when destructuring workspace scope. This fixes three execution paths that referenced Tenant while creating approved previews/results (housekeeping assignment, modifier-group attachment and branch tariff status). No authorization gates were relaxed.
- Latest test corrections: Gaming waitlist transition fixtures now include the required expected status and only schema-allowed fields; gaming read test accounts for the separately permission-gated aggregate report; branch-transfer fixture explicitly creates its branch; Restaurant dining-table event test distinguishes `dining_table_updated` from `dining_table` events.
- Changed files in this tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`; `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`; `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`; `tests/Feature/Ai/Actions/BranchTransferReadToolTest.php`; `docs/flame/ACTION_CATALOG.md`; `docs/flame/OPERATION_COVERAGE_MATRIX.md`; `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; Flame checkpoints.
- Prior exact-head full SQLite run `50215495893` on code SHA `96a65bce94cdf0ee1797e1ac5a71ed9ce09bbe5a` completed failed: 1,308 tests, 11,842 assertions, 7 errors, 2 failures and 13 skipped. Failures identified: dropped Tenant context in execution; required expected-status mismatch for gaming waitlist; missing branch in branch-transfer fixture; outdated gaming tool count; event type count expectation. These have been addressed in the current branch; revalidation is running.
- Current full tests run `50216330720` on exact code/test SHA `dcdc40b238478d7c8e12a9bc299e185ce10991c4`: in progress (quality job; PHPUnit stage not yet reported at checkpoint time).
- Current MySQL run `50216330754` on the same SHA: in progress. Container setup, PHP installation and MySQL 8.4 migrations completed; full Laravel suite is running; migration rollback/reapply remains after suite.
- Current dependency security audit `50216330736` on the same SHA: **success**.
- Browser workflow `50216316629` is running on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`. A source comparison confirms there are no `app/` changes between that SHA and current code/test SHA `dcdc40b...`; only the three test files changed afterward. Browser/Vite and Laravel fixture setup completed; browser/accessibility tests are running. Record its result separately from exact-commit CI.
- No exact-HEAD full test or MySQL result is green yet. Browser, security and static/build signals must not be conflated. Local WAMP smoke test remains outstanding.
- Remaining work: finish exact-SHA SQLite tests, MySQL 8.4 full suite and migration rollback/reapply; inspect and repair any real failures; verify PHP/static/frontend contracts and browser/API lifecycle; continue service-level coverage across the 131-page inventory; export a runtime `php artisan route:list` inventory; then perform the final validation matrix. Keep payments/settlement, hotel check-in/out/refunds, gaming session lifecycle, cancellation/no-show, external effects, credentials/security, public publishing, payroll/HR-sensitive data, bulk operations and hard-delete under human/domain-specific gates. No generic SQL/shell or unrestricted CRUD action.
- Next action: inspect run `50216330720` and `50216330754` until completion; correct any failing test or domain issue and rerun against the new exact head. Then continue the next bounded domain-coverage tranche. PR #166 stays Draft/unmerged.


## Verification update — 2026-12-18 (run 50216958123)

- Tested source/test SHA: `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.
- Full SQLite PHPUnit suite: **success** (all 1,308 tests completed without the two previous waitlist fixture errors). SQLite purchase-receipt integrity tests: **success**. SQLite workflow regression suite is still running; migration rollback/reapply, static quality, OpenAPI lint, frontend contract/build and loyalty regression remain pending at this checkpoint timestamp.
- Security dependency audit run `50216958062`: **success** on the same SHA.
- MySQL 8.4 run `50216958125`: setup and application install succeeded; migrations and complete Laravel suite are in progress. No MySQL pass is claimed yet.
- Browser/accessibility/API/action/form lifecycle run `50216316629`: **success** on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`; diff comparison confirms no `app/` code changes between that and `eafd1105...`, only test-file changes.
- The two SQLite errors from prior run `50216330720` were fixed in commit `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: the generic catalog-preview test no longer uses a fabricated gaming waitlist ID; the foreign-branch gaming waitlist test now expects rejection during preview, where the provider correctly verifies branch/revision/status before persisting a preview. The service guard was not relaxed.
- Next: wait for all remaining exact run `50216958123` steps and MySQL run `50216958125`; fix any actual failures and rerun. Branch remains not merge-ready until all required validation and gap work are completed.


## Static-format repair and new exact-head CI — 2026-12-18

- Run `50216958123` on SHA `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: full SQLite PHPUnit suite **success**; receipt integrity and workflow regression suite **success**; SQLite migration rollback/reapply **success**. The job then failed at changed-file Pint because the latest test file needed ordered imports, Carbon/provider aliases and method spacing. The failure was formatting-only; frontend/static checks after that step did not run.
- Formatting was corrected in commit `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd` (same test logic, imports/aliases and spacing only).
- New exact-head CI on `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd`: tests run `50217376219` in progress; security run `50217376105` queued; MySQL 8.4 run `50217376216` pending. Prior security run `50216958062` on eafd was successful.
- MySQL run `50216958125` for eafd had reached the full Laravel suite; it is superseded by the exact-head 98ee run and is not final validation.
- The 131-page inventory and 123-key catalog are documented; all 131 routes/page modules are mapped to route/controller/operation families but many are partial, human-only or not yet service-tested. Personal Finance private writes remain unavailable: current private-scope tools are read-only; any write support needs a distinct owner-scoped approval lifecycle and must not weaken workspace permission guards. Ledger postings/reversals remain human-controlled.
- Next: verify current Pint pass, SQLite migrations/frontend checks, new MySQL 8.4 suite and final browser/API validation on unchanged app source; then continue service-level coverage with the next low-risk domain tranche. No merge.


## Store variant lifecycle tranche — 2026-12-18

- Code revision under test: `9e7e320810cf2646363cd70a3097b2b7faf6b35d`. Documentation-only follow-up commits advanced branch HEAD to `d756a0711782de34ce05c6f2d938a6ae12d6c425`; they do not change app/test source. Latest branch HEAD and the PR head were rechecked.
- Added three approval-gated Store tools in `ActionsToolProvider`: `store.variant.create`, `store.variant.update`, and `store.variant.status.set`. They delegate to existing `StoreCatalogExtensionService` methods and are gated by `operations.manage`, active `commercial.retail` profile, current Tenant/Workspace context, preview, explicit approval, server-derived idempotency and expected revision for update/status.
- Creation requires an active base product and relies on server-generated SKU. Update changes only variant name/barcode/bounded attributes and preserves domain rules for operational history. Status is reversible active/inactive. Output is allowlisted to variant identity, SKU/barcode, attributes, status and revision; no stock balances, movements, price lists, finance data or hard delete.
- Added regression test `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`: preview non-mutation, create/approve/execute/replay, update with revision, reversible status transition and replay, output minimization, no delete tool, and non-member denial.
- Added database safeguard to ensure parent-name + variant-label does not exceed the 180-character persisted name limit; the provider validates during preview and domain service rechecks during execution.
- Docs updated: `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, `docs/flame/ROUTE_CATALOG.md`. Current source inventory is 126 model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 vertical write tools; one form draft remains non-business.
- CI for tested code SHA `9e7e320...`: browser/API workflow `50218881347` **success**; security audit `50218881355` **success**. SQLite workflow `50218881305`: full PHPUnit **success**, purchase-receipt integrity **success**, workflow regression **in progress**; migration rollback/reapply and frontend/static/OpenAPI/build steps pending. MySQL 8.4 workflow `50218881366`: setup and migrations **success**, complete Laravel suite **in progress**, rollback/reapply pending. Do not mark the new Store tranche fully verified until both workflows finish.
- Previous pre-Store baseline code SHA `fb641d97527c0f5ec456ad01b9d90b652ec92653` was green for SQLite, frontend/static/TypeScript/OpenAPI, browser/API and security; MySQL 8.4 validated the matching PHP code revision `98ee06cd...` (the subsequent fb641 delta was only TypeScript interface typing).
- Protected branch checks: `development` remains `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged, base `development`. Never merge without explicit permission.
- Remaining gaps: all 131 page modules are mapped to route/controller/operation families but many are not service-level covered or AI-enabled; personal finance writes remain unavailable pending a separate owner-scoped lifecycle; Store order/customer full details, pricing, reservations, POS settlement and financial operations stay restricted. Runtime route:list export and final exact-head validation remain outstanding.
- Next: finish run `50218881305` and MySQL run `50218881366`; fix any actual failures and repeat exact-head CI. Then continue the next bounded module tranche with service-level authorization/privacy/revision/idempotency tests. Do not merge.


## Store profile discovery guard and exact-head rerun — 2026-12-18

- Latest code commit: `0328bdb8316baf70e33794f1ac34082f3ecb23de`. Documentation follow-up commits after that code commit: `9c9c455907bc198dac355f95e55555b1bc1f4dc6` (Action Catalog), `f27c1e0096d6289f782e7f903762615714770d25` (Operation Matrix), `07beb8bb1c344c9875952d80e35e74dca0a03aff` (Page Inventory), `a12071dce9eabc1d40679f3835127e41da08f6c6` (Route Catalog).
- Added contextual profile filter to `ActionsToolProvider::definitions($trustedContext)`: all nine Store-specific tools (catalog, inventory, order reads, reference data, variants and variant writes) are removed from the model's available tool list unless `WorkspaceProfileAccess::assertSupportsModule($workspace, 'store')` succeeds for the active Workspace + Tenant + subscription. The same guard still remains on preview and execute; permissions and domain methods are unchanged. This avoids advertising irrelevant Store tools to non-Store profiles.
- Added `test_store_variant_tools_are_hidden_from_non_store_workspace_profiles` using `commercial.restaurant`, and retained the non-member denial test. An extra unrelated positive tool assertion was deliberately removed to keep the regression focused on Store visibility.
- Store variant actions remain: create under active parent with server-generated SKU; update name/barcode/bounded attributes with revision; reversible active/inactive status with revision. Each operation uses `operations.manage`, Store profile, non-mutating preview, explicit approval, server-derived idempotency, domain audit. No hard-delete, balance, movement, price-list or finance output.
- Changed files in current Store tranche: `app/Ai/Actions/Providers/ActionsToolProvider.php`; `app/Services/Operations/StoreCatalogExtensionService.php`; `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`; docs `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, `ROUTE_CATALOG.md`; plus the three checkpoint files.
- CI for Store PHP/test source SHA `9e7e320810cf2646363cd70a3097b2b7faf6b35d`: full SQLite PHPUnit, receipt integrity and workflow regression passed but the job failed at Pint formatting on `ActionsToolProvider.php`; corrected import order/DocBlocks and formatting in `f6c37a3f61290de86ff64ddd3bf5e60cffe5f1c8`. MySQL 8.4 run `50218881366`, browser/API run `50218881347`, and dependency security run `50218881355` all succeeded on the prior Store code revision.
- Profile filter code commit `67db33f6ff444efebdeef352d64c0f9801a3681a`; profile regression tests `c0ea72a61017e3bf51d9c28280463708374c5523` and `291ab0d544780f6e93387a4e54f035324f2d0969`; Store allowlist formatting commit `0328bdb8316baf70e33794f1ac34082f3ecb23de`.
- Fresh exact-code-head CI for `0328bdb...`: tests `50220214697`, MySQL 8.4 `50220214734`, browser validation `50220214732`, dependency security `50220214793`. All were queued/pending at the most recent poll; no green claim is made for this exact head yet. Earlier tests `50220081297` and MySQL `50220081302` for pre-format-filter commit `291ab0d...` were still in progress at last poll; security `50220081289` succeeded. Browser run `50220056337` for source commit `67db33f...` was still running. Continue polling the newest exact-head CI and inspect failure logs before changes.
- Source inventory after Store tranche: 126 distinct model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 profile-scoped vertical write tools; one form-draft capability is not a business write. All 131 pages are mapped to route/controller/operation families, but this is not complete service-level test coverage or AI enablement for every operation.
- Protected branch refs last checked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. PR #166 is OPEN / Draft / unmerged, target `development`. Never merge without explicit permission.
- Next: confirm Pint and `StoreVariantActionToolTest` on exact SHA `0328bdb...`; wait for full SQLite and MySQL 8.4 suites, migration rollback/reapply, frontend/type checks, browser/API and security. Fix any actual failure and rerun. Then continue the next bounded module capability tranche. Personal Finance private writes, settlement, destructive operations, external side effects, customer PII and sensitive security/HR actions remain restricted pending dedicated authorization and audit designs.


## Latest continuation checkpoint — sequential workflows and project reads — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`.
- Feature source HEAD before this checkpoint commit: `c028dfef72fc9cc00237281d3201085cc73145d2`.
- Current `development` observed: `d41b1e37acb6deb693ea607923c74f790ad33976`.
- Current `main` observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: diverged, 816 commits ahead / 525 behind; merge base remains `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase or cherry-pick.
- PR #166: OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Project Accounting reads added in the preceding tranche: `projects.wbs.read` and `projects.progress.report.details.read`, with strict service-scoped output. Prior CI diagnostics on SHA `505272b88bd759a943bedf4daaa8e67b28e9e49f` identified three missing test imports and one test expectation missing `finance.manage`; these were corrected in the later test source. Earlier SQLite/MySQL suite results apply only to that prior SHA and do not validate current source.
- Sequential workflow implementation now includes: `ai_action_workflows`, `ai_action_workflow_steps`, `ai_action_workflow_events`; encrypted step arguments/bindings/results; event append-only model behavior and restrictive event FKs; scoped 2–8 step plan validation; typed required-scalar dependencies from earlier completed steps; individual ActionLifecycleService preview/approval/execution for every child step; durable parent ID bound to the parent action public ID; GET/status, approve, execute and cancel endpoints; Flame chat step UI and reload recovery.
- Workflow concurrency hardening: row-locked current-step preparation, execution state revalidation, serialized cancellation, stale completion protection, and interrupted-step reconciliation. Cancelled/expired child actions cannot be silently retried; workflow cancellation stops only future steps and does not reverse completed business effects.
- Added regression test `tests/Feature/Ai/Actions/WorkflowSequenceLifecycleTest.php` covering dependent project-create → daily-log flow, individual approval, binding of project_id, parent idempotency, scope isolation, invalid read-tool/binding rejection and cancel semantics.
- Updated `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, and the local testing checklist with the workflow capability and boundaries.
- No tests, builds, browser/API runs, migration rollbacks, static analysis or local WAMP acceptance were run in this tranche, intentionally deferred until all development is complete. Any `[skip ci]` commits in this continuation deliberately defer automatic workflows; no pass is claimed.
- Changed implementation/test files in this continuation: `database/migrations/2026_12_18_190000_create_ai_action_workflow_tables.php`, `app/Ai/Actions/Models/AiActionWorkflow.php`, `AiActionWorkflowStep.php`, `AiActionWorkflowEvent.php`, `app/Ai/Actions/AiActionWorkflowService.php`, `app/Ai/Actions/Providers/WorkflowSequenceToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, `app/Http/Controllers/Ai/Actions/WorkflowController.php`, `routes/ai/actions.php`, `resources/js/lib/ai/types.ts`, `resources/js/lib/ai/client.ts`, `resources/js/hooks/ai/use-ai-chat.ts`, `resources/js/components/ai/action-preview-card.tsx`, `workflow-sequence-card.tsx`, and `tests/Feature/Ai/Actions/WorkflowSequenceLifecycleTest.php`.
- Remaining work: continue operational capability coverage across the 131 mapped page modules; reconcile static tool counts and runtime route list; add any remaining safe read/draft workflows and authorization/privacy regressions. After implementation, run one complete exact-head matrix: SQLite PHPUnit, MySQL 8.4 PHPUnit, migration rollback/reapply, Pint/PHP static quality, OpenAPI lint, frontend contracts/typecheck/build, browser/API/accessibility, and security dependency checks. Then keep PR #166 Draft/unmerged for owner-side WAMP acceptance.
- Protected branches `development` and `main` were not written.

 
## Retry safety clarification — 2026-12-18

- Workflow retry is now limited to a child preview failure that has no persisted child action. A child action that is failed, cancelled or expired cannot be re-executed from the old snapshot; the user must prepare a new workflow for a new attempt.
- The current-step API exposes `can_retry` only for the no-child-action preview-failure case; the Flame UI already consumes this server flag.
- Manufacturing reference selector read and its regression test were added in the preceding tranche. The integration test checks selector matching independent of result ordering and verifies tenant/branch/internal balance/costing/finance fields are absent. Tests remain deferred; no pass is claimed.
- Full final validation remains deferred until all 131-page operation coverage and documentation reconciliation are complete.


## Manufacturing reference selectors and workflow retry safety — 2026-12-18

- Current work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `2aab34ee692a46a10a9e3fcd072b5f0168760e23`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Branch comparison at checkpoint: `diverged`, 820 ahead / 525 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch observations: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to either protected branch.
- Added the read-only `manufacturing.reference_data.read` tool. It reuses `ManufacturingService::pageData` and returns bounded active products, accessible warehouses, work centers, work stations and BOM headers with model-only selectors. Output excludes tenant/workspace/branch identifiers, inventory balances, costing, financial accounts, ledger mappings, capacity override internals and employee details. Rows without valid product unit selectors are not exposed; each section is capped at 50.
- Added a feature regression test for selector accuracy across a product, warehouse, work center, station and approved BOM, order-independent selector matching, and output minimization. Added non-member denial coverage. PromptComposer, Action Catalog, Operation Matrix, Page Inventory and local testing documentation were updated.
- Tightened workflow retry semantics: a step can be prepared again only when a preview failed before creating a child action. Existing child actions that are failed, cancelled or expired cannot be retried under the old snapshot/idempotency key; a new workflow is required.
- Prior Project Accounting and sequential workflow regression tests remain authored but unexecuted. All tests, migrations, static checks, frontend builds, browser/API validation and security suite remain intentionally deferred to the single final verification phase. No current-head test pass is claimed.
- Remaining implementation: finish the safe operation audit over the 131 mapped page modules, reconcile model-facing catalog/route coverage, and document excluded human-only operations. Then run one final exact-HEAD full matrix (SQLite and MySQL 8.4 suites, migration rollback/reapply, Pint/PHP checks, OpenAPI, frontend/type/contract/build, browser/API/accessibility and dependency security). Owner-side WAMP acceptance remains after that phase.


## Workflow dependency validation and manufacturing-reference continuation — 2026-12-18

- Branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `9920235cae51b31f4fb859810c8d8e3f672eaf8b`.
- PR #166 remains OPEN / Draft / unmerged, target `development`.
- Branch comparison: `diverged`, 824 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- Sequential workflow hardening: data bindings can populate only required child input properties, and only from required scalar outputs of an earlier completed step with a compatible type. Optional child arguments cannot be filled through workflow bindings.
- Added workflow regression assertions for rejection of optional binding targets, encrypted-at-rest child arguments and append-only workflow audit events. Existing lifecycle coverage still checks dependent project creation → daily-log creation, separate approvals, cancellation without reversing completed effects, idempotent parent execution and scope isolation.
- Manufacturing reference selector read and its regression test remain in place. The reference directory is bounded and excludes inventory balances, finance, costing, branch IDs, internal tenant/workspace identifiers and staff details. Production-order write capability remains governed by the currently registered action catalog; the reader itself does not grant create/reserve/schedule/issue/post operations.
- Tests have not been run, as requested; no full-suite, migration, static, build, browser or security result is claimed for current HEAD. Commits in this tranche use `[skip ci]` to defer validation to the consolidated final phase.
- Next: continue auditing mapped page operations for safe, domain-backed read/draft/update coverage; keep settlement, posting, payroll PII, tax filing, credentials/security, external effects, publish, bulk and destructive operations under dedicated human gates. After implementation completes, run the exact-HEAD full test and security matrix, then keep PR Draft/unmerged for local WAMP acceptance.


## Project progress report detail read and current continuation — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `9798b69ceb46900f2249d39307cc4f995bd42b24`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. No merge/rebase/cherry-pick.
- Latest comparison: `diverged`, 826 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed.
- Added `projects.progress.report.details.read` in ActionsToolProvider and a scoped `ProjectAccountingService::assistantProgressReportDetails` service method. It requires the exact project and report selectors from existing authorized reads, reuses project branch visibility, validates report ownership, caps stage detail at 50 rows, omits submitter/approver IDs and tenant/workspace ownership values, and includes financial progress only with `finance.view`.
- Added a regression assertion to the existing Project Accounting lifecycle feature test for stage-level readback, the financial permission path and output minimization. PromptComposer, operation coverage and page inventory were updated.
- Workflow sequence validation now requires dependency bindings to target required child inputs only; a regression test rejects a binding to the optional `workforce_count` input. Workflow tests also assert encrypted child arguments and append-only event behavior.
- Manufacturing reference selector read and its branch/member/privacy regression coverage remain in place.
- Tests, migrations, static checks, browser/API, frontend builds and security workflows remain deliberately deferred. No current-head verification pass is claimed.
- Remaining implementation is the safe page/operation audit across 131 mapped modules, with explicit human-only exclusions retained. Final exact-head verification (SQLite, MySQL 8.4, migration rollback/reapply, Pint/PHP, OpenAPI, frontend/type/build, browser/API/accessibility and dependency security) is one consolidated phase after implementation completion. PR #166 stays Draft/unmerged for local WAMP acceptance.


## Project progress report stage-detail reader — 2026-12-18

- Added `projects.progress.report.details.read` to the registered read catalog. It accepts a project and report selector already obtained from authorized project reads, reuses the Project Accounting service's tenant/workspace/branch visibility checks, validates that the report belongs to the project, and returns at most 50 stage items.
- Financial progress is included only with `finance.view`; submitter/approver identities and internal tenant/workspace IDs are excluded. The detail endpoint queries only the selected report rather than loading the full project dashboard.
- Added regression assertions for stage details, financial output and minimized fields, plus denial for a user without tenant membership. No tests have been executed; this remains pending the single final verification phase.


## Workflow interruption recovery regression and Project Reporting read — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `356564ca19b9b28760e1cc32c96a19cd371e8eb2`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Branch comparison: `diverged`, 832 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`; no protected ref was written.
- Project Reporting: added `projects.progress.report.details.read` and `ProjectAccountingService::assistantProgressReportDetails`. It queries only the selected authorized project/report (not the full dashboard), validates project and report ownership and branch visibility, caps stage rows at 50, filters financial progress by `finance.view`, and excludes submitter/approver identities and internal ownership metadata. Tests and prompt/catalog/matrix/inventory documentation were added.
- Workflow safety: dependency bindings now target required child inputs only. Existing child actions in failed/cancelled/expired state cannot be retried under the old snapshot. Preview-only failures without a child action may prepare a fresh child preview.
- Workflow regression coverage now includes: parent idempotency, per-step approval, typed required-scalar binding, optional-target rejection, read-tool rejection, tenant/user scope, cancellation without reversing completed business effects, encrypted step arguments, immutable event mutation/deletion rejection, and interrupted-step reconciliation without re-execution.
- Manufacturing reference selector read remains available for products, warehouses, work centers, work stations and BOMs; selectors are internal only, and the reader does not grant stock movement, order scheduling, material issue, output posting or costing operations.
- All new test coverage is authored but has not been run. No current-HEAD test, build, migration, browser/API, static or security pass is claimed; the full matrix remains deferred to one consolidated final phase.
- Next: continue auditing the 131 mapped pages for safe domain-backed reads/draft/update coverage and keep sensitive financial posting, payments/settlement, HR PII, tax filing, credentials/security, external effects, publishing and destructive/bulk operations under dedicated human gates.


## Flame Manufacturing production-execution tranche — 2026-12-18

- Active work branch: feature/flame-full-application-intelligence. Latest verified implementation commit before this checkpoint update: 4efa895f144e00c5aba623e9bc384139803113e3 (permission correction); preceding implementation commit: a83ff4d7de1f00975d3b6e1cb870c6229f11d0b1.
- PR #166 remains OPEN / Draft / unmerged, with base development. Latest comparison: diverged, 835 commits ahead / 525 behind, merge base 0339f608ea3055254128e7008210a1311838a14d. No merge or rebase was performed.
- Protected refs remained unchanged: development d41b1e37acb6deb693ea607923c74f790ad33976; main 0339f608ea3055254128e7008210a1311838a14d. No commit, push, merge, rebase or direct update was made to either protected branch.
- Added seven real, approval-gated production-order tools to ManufacturingActionToolProvider, backed by existing ManufacturingService methods: capacity-aware scheduling; material reservation; start/pause/resume; finance-gated completion; finance-gated material consumption; finance-gated production output; and per-operation start/complete. Cancellation is not exposed.
- All new order actions require manufacturing.view and manufacturing.manage because their preview reads the existing scoped order-details service. Material consumption, output and completion additionally require finance.manage. ActionLifecycle keeps per-action preview, snapshot approval, freshness checking and idempotent execution; a workflow parent does not approve any child.
- manufacturing.order.details.read now provides bounded, model-only material and operation selector IDs and reserved material quantities. It still excludes operator identities, finance amounts/accounts, ledger links and event IDs. Selectors are exact same-order follow-up inputs and must not be shown to users.
- Intentionally not exposed: production cancellation, WIP reversal, direct-cost posting, employee/operator time logs, BOM approval, costing-policy changes and ledger-account mapping changes. These remain human-controlled.
- The manufacturing page inventory remains a 131-module route/controller/operation-family inventory, not a claim that all 131 pages are operationally complete. Manufacturing index and order pages now document the newly available actions, but their overall page status remains partial pending full page-level operation verification.
- Tool inventory after this tranche: 135 distinct source-level model-facing keys and 90 approval-gated business writes. This is a source inventory count, not per-user availability. The catalog and operation matrix were reconciled to the registered provider inventory.
- Changed implementation/test/documentation paths: app/Ai/Actions/Providers/ManufacturingActionToolProvider.php; app/Ai/Actions/Providers/ActionsToolProvider.php; app/Ai/Core/Orchestration/PromptComposer.php; tests/Feature/Ai/Actions/ManufacturingActionToolProviderTest.php; tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php; docs/flame/ACTION_CATALOG.md; docs/flame/OPERATION_COVERAGE_MATRIX.md; docs/flame/PAGE_CAPABILITY_INVENTORY.md.
- Tests: regression coverage has been authored/extended for exact tool registration, role filtering, bounded model-only selectors, independent pending previews and no business side effects during preview. These tests have NOT been executed. No PHP, Laravel, Pint, TypeScript, build, migration, MySQL, SQLite, browser/API or security run is claimed for this tranche; all remain for the one consolidated final test phase.
- Static review found and corrected the read-permission requirement: every new order action explicitly requires manufacturing.view as well as manufacturing.manage; financially sensitive actions also require finance.manage. The test asserts these permission sets.
- Next action: continue auditing the remaining page/module operations against their real domain services; then complete corresponding registered tools, tests and inventory updates. Keep the final test matrix deferred until implementation coverage is complete.


## Flame Manufacturing BOM operation draft — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: e64de15127718719373f25a7d07dc8c30d5cc20a adds the BOM operation preview/action and its regression coverage.
- Added manufacturing.bom.operation.draft.create, backed by ManufacturingService::addBomOperation. A dedicated service preview checks active Workspace membership, workspace-wide manager role, draft BOM ownership, active work center, branch visibility and optional station membership in that center. User-facing preview includes labels only.
- Tool permission is manufacturing.view + manufacturing.manage; labor and overhead rates are fixed at zero so this operation cannot create costing data. The action is separately previewed and approved; it does not approve the BOM or affect stock.
- Updated tool registration/permission assertions and the Manufacturing order-read feature fixture to create a pending action preview while the BOM is still draft, without executing the business mutation. Tests have NOT been run.
- Files changed in the implementation commit: app/Services/Manufacturing/ManufacturingService.php, app/Ai/Actions/Providers/ManufacturingActionToolProvider.php, tests/Feature/Ai/Actions/ManufacturingActionToolProviderTest.php, tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php.
- This documentation commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and the three durable checkpoints.
- Current source inventory count: 136 distinct model-facing tool keys, 91 approval-gated business writes. The 131 page-module inventory remains a route/controller/operation-family map; no claim that all 131 modules are fully operational.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No changes were made to development or main.
- Current-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing the remaining mapped modules for real domain-backed read/write gaps. Maintain human-only limits for payment/settlement, HR-sensitive records, tax submission, credentials, external communications, publication and destructive/bulk actions.


## Flame Workspace ledger read tranche — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 0427c2a4a1def3947df128057cfba60d2eb40255 adds the new ledger reader, provider registration and regression coverage.
- Added finance.ledger.entries.read through WorkspaceLedgerReadToolProvider and ReadWorkspaceLedgerEntries. The service reuses FinancialAccountAuthorization and requires finance.view; it applies Tenant/Workspace pinning, active membership, branch-scope and financial-account branch checks.
- Filters: from/to (maximum 93 days), entry type, branch, account, bounded text search and limit (maximum 30). Results include bounded entry headers and up to 40 debit/credit lines each. Account/cost-center labels are suppressed outside the actor's branch scope.
- Output excludes database entry/line/creator/tenant/workspace IDs, reversal foreign keys, idempotency keys/hashes and all mutation controls. The tool is read-only and cannot post, edit, reverse, settle or reconcile.
- Test added: WorkspaceLedgerReadToolTest covers filtered read, header/line allowlisting, internal-field minimization, range rejection and denial without Tenant membership. Tests have NOT been run.
- Implementation paths: app/Services/Financial/ReadWorkspaceLedgerEntries.php; app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceLedgerReadToolTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 137 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is still a route/controller/operation-family map and not a claim of full CRUD coverage on every page.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Current-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing mapped Workspace accounting/payables/receivables, bank reconciliation and cheque operations for safe read gaps; keep posting, settlement, imports and financial reversals behind their dedicated human flows.


## Flame Workspace bank reconciliation aggregate read — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: ac6dd8f466704f1ee9f7cbb84fc19cee01e1f57b adds finance.bank.reconciliation.summary.read through WorkspaceLedgerReadToolProvider and FinancialDocumentService::assistantBankReconciliationSummary.
- Follow-up refactor commit: 36a3a327742e3578b6774edfb8797ea6cac04e65 injects FinancialDocumentService into the provider; no service locator is used in the read dispatch.
- The new read requires finance.view and reuses FinancialDocumentService::workspace plus its server-derived financial branch scope. Optional account filtering is validated against active Tenant/Workspace ownership and branch visibility.
- The service defaults to the last 30 days, caps any requested date range at 93 days, and returns aggregate counts for unmatched/matched/ignored statuses plus absolute transaction totals grouped by currency. It does not return individual bank statement rows, descriptions, external references, cheque numbers, match identities, or database IDs.
- The action does not import CSV, match or allocate transactions, ignore/restore rows, post journals or settle documents. Those remain human-operated.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php. It creates a bank CSV fixture, verifies aggregate totals and sensitive-field exclusion, checks non-member denial and rejects a date range above 93 days. Tests have NOT been run.
- Implementation paths: app/Services/Financial/FinancialDocumentService.php; app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 138 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is still a page-module map; the new bank summary does not make the entire page operationally complete.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing safely bounded financial-document and receivable/payable read surfaces; individual payment/settlement, imports, reconciliation mutations, cheque instruments and all irreversible financial actions remain human-controlled until separately designed and approved.


## Flame Workspace payables/receivables read tranche — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 8567e028b6ca29045606677f51dad0704d4e87c4 adds finance.payables.read and finance.receivables.read via WorkspaceFinancialDocumentsReadToolProvider.
- Both tools call FinancialDocumentService::assistantFinancialDocumentsRead, which reuses the service's finance.view Workspace authorization and server-derived financial branch scope. User results are capped at 30 documents and can be filtered by document number, status and limit.
- DTO allowlist: document number, issue date, due date, currency, total amount, settled amount, remaining amount and status. Supplier/customer identities, contact information, payment rows, notes, internal IDs, account IDs, journal IDs and creator IDs are excluded.
- Payroll-linked payables are always excluded with payroll_slip_id IS NULL; financial view permission does not override payroll privacy. No financial payment/collection/settlement/post/edit/reversal operation is exposed.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceFinancialDocumentsReadToolTest.php. It creates a supplier receipt and a posted sale through existing Operations services, checks returned payables/receivables summaries and forbidden-field exclusion, and denies a user without Tenant membership. Tests have NOT been run.
- Implementation paths: app/Services/Financial/FinancialDocumentService.php; app/Ai/Actions/Providers/WorkspaceFinancialDocumentsReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceFinancialDocumentsReadToolTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 140 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is a traceability map and is not a claim that every page has complete CRUD operations.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing module gaps against their real domain services; maintain human-only boundaries for payments, external submission, publication, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame Workspace cost-center operations — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 1b25430a3391332c96c8773ef0cd3e69d981fa51 adds the cost-center reader/provider/actions and regression test.
- Follow-up fix: a485bc2406ef2fe184db07c5e00ba30298a6c7f5 captures expectedRevision inside the SetFinancialReferenceStatus transaction closure and removes unused imports.
- Added finance.cost_centers.read, finance.cost_center.create and finance.cost_center.status.set through WorkspaceCostCenterToolProvider. The reader calls ListWorkspaceCostCenters, enforces finance.view and branch visibility, and returns at most 50 names/codes/statuses/branch labels.
- selector_id and expected_revision are model-only and are not user-facing. Shared centers are visible alongside branch centers assigned to the current user; branch-owned centers remain scope-filtered.
- Create uses CreateCostCenter; status uses SetFinancialReferenceStatus. Both require finance.manage and server-side membership, active Workspace, entitlement and branch checks. Every write has its own action preview and explicit approval. No delete action exists.
- Status writes use a revision fingerprint generated by the directory and recomputed inside the locked domain transaction; stale revisions are rejected.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php. It covers bounded/minimized read, preview without mutation, approved create, approved status update, stale-revision rejection and outsider denial. Tests have NOT been run.
- Files changed: app/Services/Financial/ListWorkspaceCostCenters.php; app/Services/Financial/SetFinancialReferenceStatus.php; app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php; plus this PromptComposer/catalog/matrix/inventory/checkpoint update.
- Current source inventory count: 143 distinct model-facing tool keys, 93 approval-gated business writes. The 131-page inventory remains a traceability map and is not a claim that every page is complete.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Exact-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain pending until implementation coverage is complete.
- Next: continue auditing the remaining mapped modules for real domain-backed gaps, preserving human-only boundaries for ledger posting, financial settlement, cheques, tax submissions, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame model tool-catalog capacity correction — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Current source inventory at this point: 143 distinct model-facing keys, 93 approval-gated business writes.
- Audit found a runtime exposure mismatch: AiExtensionRegistry defaulted to 128 definitions / 96,000 bytes, below the newly registered source inventory, so later providers could be silently omitted from the model's available tool list.
- Updated config/ai.php and .env.example defaults to AI_MAX_TOOL_DEFINITIONS=192 and AI_MAX_TOOL_DEFINITIONS_BYTES=192000. Updated ACTION_CATALOG.md to warn hosts with explicit environment overrides to raise them to these values.
- Added a unit regression assertion in tests/Unit/Ai/AiExtensionRegistryTest.php that catalog defaults are at least 143 definitions and 192,000 bytes. Tests have NOT been run.
- This change does not add tool keys or business operations; it makes the already-registered 143-key inventory available subject to the user's real permissions/profile and configured byte limit.
- Any deployment with cached configuration or an explicit lower AI_MAX_TOOL_DEFINITIONS / AI_MAX_TOOL_DEFINITIONS_BYTES value must clear/rebuild configuration and set the variables at the updated values before the newly registered tools are visible.
- Next: continue auditing remaining finance and non-finance page operations, then run all current-head validation as the final stage.


## Flame financial category status operations — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 9a5922b760caff81a6e70955a32676a4c28e817c adds finance.category.status.set, active/inactive category filtering and revision-aware status execution.
- Follow-up hardening commit: 1c5de864d1dbb45a61e08e44658d17db9858a9c0 adds a current-Workspace recheck at execution, fixes a redundant directory limit and adds the missing DB facade import in tests.
- finance.categories.read now returns active and inactive income/expense categories, optional type/status filters, system flags and a SHA-256 expected_revision for each row. category_id and expected_revision are model-only and must never be presented to users.
- finance.category.status.set is a new ActionsToolProvider write requiring finance.manage plus workspace-wide financial-reference authorization. Preview checks the exact current revision. Execution calls SetFinancialReferenceStatus::setCategoryStatus, which rechecks the revision again inside the locked domain transaction and records the existing financial.category.status_changed audit event.
- System categories are blocked from deactivation both during preview and inside the domain service. No delete or arbitrary category edit is exposed.
- Regression coverage added to tests/Feature/Ai/Actions/FinancialBudgetActionLifecycleTest.php: active/inactive listing, approved deactivate/reactivate, stale revision rejection and system-category protection. Tests have NOT been run.
- Updated source count: 144 distinct model-facing tool keys and 94 approval-gated business writes (ActionsToolProvider now 42 definitions: 29 reads and 13 writes). The default catalog capacity remains 192 definitions / 192,000 bytes.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Full exact-head validation, Pint/PHP checks, SQLite/MySQL migration tests, frontend build, API/UI tests and security scans remain pending until implementation coverage is complete.
- Next: continue auditing mapped modules for real domain-backed gaps, preserve human-only boundaries for ledger posting, financial settlement, cheques, tax submissions, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame Data Exchange status read — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 186453c827c6754ddfa6b209a6f4358f64e1b1dc adds data.exchange.status.read through WorkspaceDataExchangeStatusReadToolProvider and ReadWorkspaceDataExchangeStatus.
- Test correction commit: 35200c041c8c1eddf275c7d5ba50aaca95a7eb83 corrects the import fixture: DataImportService::upload stores status uploaded and does not dispatch PrepareDataImportJob until the mapping/validation workflow proceeds. The test now asserts the real uploaded status rather than expecting an untriggered job.
- The service reuses DataImportService::dashboard and DataExportService::dashboard, preserving active Tenant/Workspace membership, WorkspaceWideAccess, operations.view, export finance visibility and branch filtering. The provider is restricted to owner/admin/manager roles.
- The returned DTO contains up to 10 recent import and export job summaries per direction: resource, format, status, bounded row counters and timestamps. File names, private paths, raw payloads, column mappings, error messages, internal IDs, idempotency metadata and download URLs are omitted.
- The tool does not upload, map, validate, confirm, create, download or delete imports/exports. Bulk data operations remain user-controlled.
- Regression test added: tests/Feature/Ai/Actions/DataExchangeStatusReadToolTest.php. It creates an uploaded import and queued export using existing domain services, verifies limited status fields and sensitive metadata exclusion, checks non-member denial, and ensures non-workspace-wide roles do not receive the tool. Tests have NOT been run.
- Implementation files: app/Services/DataExchange/ReadWorkspaceDataExchangeStatus.php; app/Ai/Actions/Providers/WorkspaceDataExchangeStatusReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/DataExchangeStatusReadToolTest.php.
- Documentation/checkpoint updates cover PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 145 distinct model-facing tool keys, 94 approval-gated business writes. The model catalog default is 192 definitions / 192,000 bytes. This status reader does not convert either Data Exchange page into full operational coverage.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Exact-head tests, Pint/PHP checks, SQLite/MySQL migration tests, frontend build, API/UI tests and security scans remain pending until implementation coverage is complete.
- Next: continue auditing mapped modules for safe domain-backed gaps; bulk import/export, file downloads, credentials, external communications, destructive operations, payroll-sensitive records and mass exports remain human-controlled.


## Flame Webhook delivery status read and bank-date validation fix — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Current branch HEAD at this checkpoint update: `09e440aa71a9b2545a4f4a4f1f953a7276bc1409`. Bank-date parser correction: `de255ba34cf290c03dd92edf75e0377609edb43c`. Invalid-calendar regression test: `4503d98802d5d41539689610c05b6bcfdf2f4973`; its class-reference correction: `9e1c0c77753ad1c203fc2d9a8babbbfdfce1c275`.
- Branch comparison: diverged, 865 commits ahead / 552 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase, cherry-pick or reconcile this divergence automatically.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `development` HEAD is `eb7541c463c7d7c9c0441e571d211e3347750f64`; `main` HEAD is `0339f608ea3055254128e7008210a1311838a14d`. No commits were made to either branch.
- Added `integrations.webhook.delivery.summary.read`, provided by `WorkspaceWebhookStatusReadToolProvider` and backed by `WebhookService::assistantDeliveryStatusSummary`. It returns aggregate counts for the last 30 days across queued/sending/retrying/delivered/failed/other. Access is limited to the active Workspace and owner/admin/manager users with `operations.view`. Endpoint names/URLs, event subscriptions, signing secrets, payloads, response codes, error text and per-delivery IDs are excluded. It cannot create, disable, rotate, retry, delete or send Webhooks.
- Regression test `tests/Feature/Ai/Actions/WebhookDeliveryStatusReadToolTest.php` covers counts, privacy exclusions, nonmember denial and role filtering. PromptComposer guidance and `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php` now describe and assert the capability. Tests are NOT yet confirmed passing.
- CI on pre-correction SHA `c0a721e1654079d9bce3b9a743ce4d2099fa8885` exposed a PHP ParseError at `FinancialDocumentService.php:2341` during Wayfinder. Commit `de255ba34cf290c03dd92edf75e0377609edb43c` fixes the escaped `Throwable` token and date regex in `normalizeAssistantBankDate`, so valid `YYYY-MM-DD` dates match and malformed calendar dates are rejected through validation.
- Added an invalid-calendar regression test to `WorkspaceBankReconciliationSummaryReadTest`. Neither this test nor the new Webhook read test has been locally run.
- Inventory now records **146 distinct model-facing tool keys** and **94 approval-gated business writes**. The 131-page inventory is a route/operation traceability map, not proof of complete CRUD coverage on every page.
- Exact-head push workflows for `09e440aa71a9b2545a4f4a4f1f953a7276bc1409`: `tests` run `50394921309` queued; `security-audit` run `50394921265` queued; `operations-mysql` run `50394921278` pending. No result has been counted as a pass. Earlier security success was only for pre-correction SHA `c0a721e` and is not acceptance of current source.
- Relevant changed files include `app/Services/Financial/FinancialDocumentService.php`, `tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php`, `app/Services/Integrations/WebhookService.php`, `app/Ai/Actions/Providers/WorkspaceWebhookStatusReadToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, `tests/Feature/Ai/Actions/WebhookDeliveryStatusReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Next: continue auditing mapped modules for safe domain-backed capabilities. After implementation coverage is complete, run the consolidated exact-head tests, builds, migration/database variants, browser/API/accessibility checks and security review. Keep payroll-sensitive operations, payment/settlement, tax submissions, credentials, destructive/bulk actions and external effects human-controlled.


## Flame SMS delivery status summary — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Current branch HEAD after this tranche's documentation: `343263d229747b06a54de04f83ef16907f619292`. SMS domain summary service: `eea4b5997ca774a24aafdf741d096a03e10d2924`; provider: `19dd34f150458af91faeb7e36ae50cc5d39ece0b`; tool registration: `a8e9c04460a7eaa9984425aebd349dffc22999c9`; regression tests: `8352ee869c895c86a786bab3af0c5580aa2bf91d`; PromptComposer guidance: `b32c3bd4165ff6fa4e985f3b95291d353160ef15`; prompt regression assertions: `d36c6c450044f8bafc5cc21026d71638a0abd592`.
- Branch comparison: diverged, 878 commits ahead / 552 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase, cherry-pick or reconcile this divergence automatically.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `development` HEAD is `eb7541c463c7d7c9c0441e571d211e3347750f64`; `main` HEAD is `0339f608ea3055254128e7008210a1311838a14d`. No commits were made to either branch.
- Added `integrations.sms.delivery.summary.read`, provided by `WorkspaceSmsStatusReadToolProvider`, backed by `SmsService::assistantDeliveryStatusSummary`. It counts only aggregate statuses over the last 30 days: queued, sending, retrying, sent, delivered, failed and other. The domain service enforces current Tenant membership, `operations.view` and WorkspaceWideAccess; the provider also requires a trusted active business Workspace and restricts roles to owner/admin/manager.
- The SMS summary does NOT reuse the existing dashboard payload, because that payload includes recipient names and phone numbers, consent details, per-message rows and provider error metadata. The new method returns only Workspace name, fixed period, total count and status counts. Recipient identity, phone, message body, consent records, provider IDs, response codes and error text are excluded. It does not change consent, edit templates, configure providers or send messages.
- Regression test `tests/Feature/Ai/Actions/WorkspaceSmsStatusReadToolTest.php` checks aggregate counts, 30-day cutoff, unknown-status bucketing, privacy exclusions, tenant membership and role filtering. PromptComposer guidance and its unit test also cover this tool. Neither feature/unit test has been confirmed passing.
- Push triggered on tool test commit `8352ee869c895c86a786bab3af0c5580aa2bf91d` produced runs `50395492291` (operations-mysql), `50395492306` (tests), `50395492404` (security-audit), all cancelled while newer branch commits superseded the push. They are not test failures and are not passes. Runs for PromptComposer/test commit `d36c6c450044f8bafc5cc21026d71638a0abd592`: `50395553303` (security-audit), `50395553260` (operations-mysql), `50395553253` (tests) were in progress at last check. No results have been counted as passed.
- Inventory now records **147 distinct model-facing tool keys** and **94 approval-gated business writes**. The 131-page inventory is a route/operation traceability map, not proof of complete CRUD coverage on every page.
- Files changed in this tranche: `app/Services/Integrations/SmsService.php`, new `app/Ai/Actions/Providers/WorkspaceSmsStatusReadToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, new `tests/Feature/Ai/Actions/WorkspaceSmsStatusReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Next: continue auditing mapped modules for safe domain-backed capabilities. After implementation coverage is complete, run the consolidated exact-head tests, builds, migration/database variants, browser/API/accessibility checks and security review. Keep SMS sending, consent/template/configuration changes, API token issuance/revocation, Webhook mutation/retry, payment/settlement, tax submissions, payroll-sensitive operations, credentials, destructive/bulk actions and external effects human-controlled.


## Flame CI correction — duplicate SMS provider registration — 2026-12-18

- Code correction commit: `7e6d886932302189698bdc2257a7b7c3af60d893` removes the duplicate `WorkspaceSmsStatusReadToolProvider` import, singleton binding and ToolRegistry tag from `app/Ai/Actions/ActionsServiceProvider.php`. One import, binding and tag remain.
- The CI run group for PromptComposer/test commit `d36c6c450044f8bafc5cc21026d71638a0abd592` failed before PHPUnit, migrations or vulnerability scanning could proceed: `composer install` invoked Laravel package discovery, which threw a FatalError because the SMS provider class was imported twice. The MySQL rollback/reapply step then also failed at bootstrap for the same reason. This is a registration defect introduced by the duplicate update, not evidence that Composer dependencies themselves are vulnerable.
- Failed runs attributable to that same bootstrap error: security audit `50395553303`; operations MySQL `50395553260`; tests `50395553253`. No test or migration result from these jobs is accepted as a pass or code-level failure beyond the bootstrap issue.
- New exact-head CI for `7e6d886932302189698bdc2257a7b7c3af60d893`: browser `50396037977`, MySQL `50396038010`, security audit `50396037965`, tests `50396038007`; all were in progress at checkpoint time.
- Branch comparison immediately before this checkpoint commit: diverged, 882 ahead / 552 behind `development`, merge base `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. `development` is `eb7541c463c7d7c9c0441e571d211e3347750f64`, `main` is `0339f608ea3055254128e7008210a1311838a14d`; neither branch was modified.
- Current source inventory remains 147 model-facing keys / 94 approval-gated business writes. No test has yet been reported green for the new SMS/Webhook status features.
- Next: verify current-head workflows after the duplicate registration fix. Continue adding domain-backed, privacy-minimized capabilities and leave full final validation until implementation coverage is completed.


## Flame continuation — API token status and duplicate tool-key correction — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`. Code/documentation head immediately before this checkpoint update: `bafcef7e25f624a13cb545e2b7ce1909d84dbdcf`.
- PR #166 remains OPEN / Draft / unmerged. Its base is `development`; current head before this checkpoint was `bafcef7e25f624a13cb545e2b7ce1909d84dbdcf`. Do not merge it.
- Branch comparison immediately before this checkpoint: diverged, 899 commits ahead / 560 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`; `development` head `42666bfca6e11ae7452a7dbaeac2399ff6c994f6`. The current `main` baseline is still `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to `development` or `main`; no merge, rebase or cherry-pick was performed.
- Flame inventory after this tranche: **148 distinct registered model-facing tool keys** and **94 approval-gated business writes**. The increase from 147 is one read-only API-token lifecycle summary. The 131-page/module inventory remains a traceability baseline, not a claim that every route or page is fully operational.
- Completed API-token read capability: registered `integrations.api_tokens.status.summary.read` in `ActionsServiceProvider`, backed by the already-existing `ApiTokenService::assistantStatusSummary`. It is restricted to an active business Workspace, owner/admin roles and `operations.view`. Only aggregate lifecycle counts are returned. Token names, prefixes, scopes, one-time secrets, hashes, IDs and creator details are excluded. Issuing, revealing, rotating and revoking credentials remain user-controlled.
- Added regression coverage in `tests/Feature/Ai/Actions/WorkspaceApiTokenStatusReadToolTest.php` for lifecycle counts, 30-day windows, secret/identifier exclusion, outsider denial, manager role filtering, and refusal to execute writes. Added prompt guidance and unit assertions in `PromptComposer.php` and `PromptComposerVerticalGuidanceTest.php`.
- Corrected an independent catalog blocker: `ActionsToolProvider::definitions()` contained two definitions for `projects.progress.report.details.read`. The obsolete second schema described a nested report object that did not match `ProjectAccountingService::assistantProgressReportDetails()`; removed that duplicate and kept the flat schema matching the service result. Added a registry-wide unique-key regression assertion to the API-token status feature test. This fixes the duplicate-key root cause seen in the earlier CI logs, but the fix is **not yet confirmed by a new CI run**.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md` to record the API-token summary and the 148/94 inventory.
- Files changed in this continuation:
  - `app/Ai/Actions/ActionsServiceProvider.php`
  - `app/Ai/Actions/Providers/ActionsToolProvider.php`
  - `app/Ai/Core/Orchestration/PromptComposer.php`
  - `tests/Feature/Ai/Actions/WorkspaceApiTokenStatusReadToolTest.php` (new)
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
  - `docs/flame/ACTION_CATALOG.md`
  - `docs/flame/OPERATION_COVERAGE_MATRIX.md`
  - `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- CI evidence on the previous code head `9aabc2b19ec48cb1cfe3be389d991417dc9a1834` (before the duplicate schema removal):
  - Security audit run `50397350119`: **success**.
  - SQLite full suite run `50397350128`: **failure**, 1,348 tests, 11,161 assertions, 104 errors, 31 failures, 13 skipped. Logs repeatedly identify `Duplicate AI tool key [projects.progress.report.details.read]`; do not count this as a pass.
  - Browser validation run `50397350098`: **failure** at the real action/form preview-to-approval lifecycle, timing out waiting for the operation preview region. The same run's setup, browser/accessibility checks and browser-to-Laravel API validation completed successfully; request logs show the duplicate tool-key exception as the cause of the failed lifecycle.
  - MySQL 8.4 run `50397350123`: initial migrations succeeded; the full suite was cancelled; rollback of the latest three migrations succeeded; reapplying migrations then failed in `2026_12_16_230000_add_standard_measurement_units` with `Unable to seed standard unit SYS-AREA-M2 for workspace 2`. This is a separate migration idempotency/data-preservation issue and remains open.
- No workflow run or combined status is currently returned for the latest code head `bafcef7e25f624a13cb545e2b7ce1909d84dbdcf`. The local execution environment has no Composer executable and cannot reach GitHub over the network, so no local PHP/JS suite is claimed as executed. All new tests remain pending remote validation.
- Next actions:
  1. Obtain fresh CI results for the latest code head; specifically run the new API-token status test, PromptComposer guidance test, core AI action/form tests and full SQLite suite.
  2. Verify browser approval lifecycle again after duplicate-key removal.
  3. Investigate and repair the MySQL migration rollback/reapply failure without deleting historical unit rows or breaking references; add rollback/reapply coverage.
  4. Continue remaining safe page/domain coverage, then run consolidated SQLite/MySQL tests, static checks, frontend build, browser/API/accessibility checks and security audit.
  5. Keep payment/settlement, external message sending, tax submission, credential writes, destructive/bulk operations and sensitive HR data behind explicit human-controlled flows.
- Branch safety: all changes in this continuation target only `feature/flame-full-application-intelligence`. Keep `main` and `development` untouched. Do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Hospitality and Restaurant operational aggregate reports — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Branch head immediately before this checkpoint update: `16489c40da191828d17f580ac5943120ee93d4d5`.
- PR #166 remains OPEN / Draft / unmerged. Do not merge it.
- Branch comparison immediately before this checkpoint: diverged, 973 commits ahead / 631 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`; `development` head `a372b998118dc2ad8f7fea869e4653ab6d45b693`. `main` is still at the merge-base baseline `0339f608ea3055254128e7008210a1311838a14d`; comparison showed the feature branch ahead 973 / behind 0 relative to main. No changes were made to `development` or `main`; no merge, rebase or cherry-pick was performed.
- Flame inventory after adding the two aggregate report tools: **154 distinct source-level model-facing keys**, **94 approval-gated business writes**, **131 audited page modules**. These counts describe the source inventory, not per-user availability or complete CRUD coverage.
- Added `hospitality.reports.read` in `VerticalOperationsReadToolProvider`, backed by `HospitalityService::reportData`. The provider exposes it only for an active Hospitality profile/branch when the current active Workspace role has `reports.view`; the domain service independently rechecks active membership, branch access and that permission. The required strict inclusive date-only range is non-reversed and no longer than 93 days. Output contains only room operational-status counts, reservation-status counts, actual check-in/check-out counts and housekeeping task-status counts. Guest identities/contacts, private notes, room numbers, reservation IDs, folio/deposit amounts and payment records are excluded.
- Added `restaurant.reports.read` in `VerticalOperationsReadToolProvider`, backed by `RestaurantService::reportData`. It independently rechecks active Workspace membership, branch access and `reports.view`, and accepts a strict inclusive range up to 93 days. It returns order counts by status/channel, reservation counts by status, waitlist counts by status and a clearly-labelled current table-status snapshot. Guest identities/contacts, private notes, order contents, bills, settlement and payment records are excluded.
- Added three feature tests in `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`: populated Hotel report output and privacy/93-day bound; populated Restaurant report output and privacy/93-day bound; and report-tool filtering for a non-report-authorized member. Broad word-based forbidden checks were tightened so the tests check actual sensitive values and data keys rather than harmless explanatory privacy text.
- Added model guidance and unit assertions in `app/Ai/Core/Orchestration/PromptComposer.php` and `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. The assistant is instructed to use the reports only when present in the current catalog, respect exact branch/date scope, limit to 93 days and not infer financial or guest-level facts.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md` for both reports and the 154/94 inventory.
- Files changed in this tranche:
  - `app/Services/Hospitality/HospitalityService.php`
  - `app/Services/Restaurant/RestaurantService.php`
  - `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
  - `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
  - `app/Ai/Core/Orchestration/PromptComposer.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
  - `docs/flame/ACTION_CATALOG.md`
  - `docs/flame/OPERATION_COVERAGE_MATRIX.md`
  - `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
  - `docs/DEVELOPMENT_CHECKPOINT.md`
- Baseline CI already completed successfully on the immediately preceding capability head `b24218986b6094ec5d177adea50a2352ebb5bb67` (which includes API token status, duplicate-key correction, Hotel/Restaurant/Gaming availability, 152 tools / 94 writes):
  - SQLite full suite, purchase receipt integrity, workflow regression, migration rollback/reapply, Static Quality, OpenAPI lint, frontend contract tests and frontend build: **success**.
  - MySQL 8.4 full Laravel suite and migration rollback/reapply: **success**.
  - Security Audit: **success**.
  - Browser validation after availability changes: **success** (Wayfinder, browser/accessibility, browser-to-Laravel API and approval lifecycle).
- The two report services, provider wiring, model guidance, report feature tests and documentation were added after that validated baseline. Their exact-head SQLite/MySQL/Static Quality/Security results are **pending** and must not be inferred from the previous CI. The runtime environment used for this task does not provide a local Composer execution path; no local PHPUnit/TypeScript result is claimed.
- Next actions:
  1. Run fresh CI on the report tranche head: SQLite full suite, MySQL 8.4 full suite and migration rollback/reapply, Static Quality, OpenAPI lint, frontend contract/build and Security Audit.
  2. Fix any report fixture/schema or role/branch regression surfaced by those exact-head tests; do not broaden report output to personal or financial details.
  3. Continue auditing safe missing page/domain capability families, prioritizing real domain-service reads/writes with preview/approval/idempotency and tests; keep billing, settlement, payment, guest/player PII, payroll-sensitive records, credentials, tax submission and external side effects human-controlled.
  4. Keep final validation on the exact final feature head and record all results here. Do not merge PR #166 or reconcile its divergence automatically.
- Branch safety: all changes in this tranche target only `feature/flame-full-application-intelligence`. Keep `main` and `development` untouched. Do not merge PR #166.


## Flame report permission defense-in-depth test — 2026-12-18

- Latest code/test head before this checkpoint update: `dc0fd20a32b1fb139eefa0381956d527dbadca1b`.
- Added direct domain-service denial assertions to `test_hospitality_and_restaurant_reports_are_not_exposed_without_reports_permission`. In addition to verifying that a member without `reports.view` never receives either report tool in the model catalog, the test now directly invokes `HospitalityService::reportData` and `RestaurantService::reportData` and requires both to throw `AuthorizationException`. This verifies the domain service is not relying on the model-facing catalog filter for authorization.
- Report output tests were narrowed to sensitive values and actual data keys; generic words such as “payment”, “contact”, “folio” and “settlement” were removed from forbidden-string checks because those terms also appear in explanatory privacy notices and do not indicate leaked records.
- Current inventory remains **154 model-facing source keys / 94 approval-gated business writes / 131 page modules**. PR #166 remains OPEN / Draft / unmerged.
- Exact-head CI for `dc0fd20a32b1fb139eefa0381956d527dbadca1b`: Security Audit was reported successful. SQLite and MySQL workflow results were not confirmed from the latest polling response when this checkpoint was written; they remain **pending/unverified** for the report tranche. Do not copy the previously green baseline results from `b24218986b6094ec5d177adea50a2352ebb5bb67` as proof that the new report tools passed.
- Next: obtain exact-head SQLite full-suite, MySQL 8.4 full-suite/migration rollback-reapply, Static Quality, OpenAPI/frontend and browser results; fix any issues on this feature branch; then continue auditing remaining page capability gaps. Preserve report privacy and the human approval boundaries.
- Branch safety unchanged: only `feature/flame-full-application-intelligence` is in scope. Do not modify `main` or `development`, and do not merge PR #166.


## Flame continuation — Manufacturing employee and cost detail — 2026-12-18

- Feature branch: `feature/flame-full-application-intelligence`. Code/test commits: `fe96e0539a3b1dd86c18eba505fb2c6d5795f298` and `55e2fa0ee31d76fc07f6740dc1eabf8ab39aca55`. The branch also received concurrent Store-report and branch-report work; those changes were preserved. Current source head when this checkpoint was prepared: `e433ccbde80fc1af7cde4e19194a89909f557b81`.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; `development` at `a3a2691f2adeec31faef0f23136e15e65030bed2`. No changes were made to either branch. No merge, rebase or cherry-pick was performed.
- Expanded `manufacturing.order.details.read` in `app/Ai/Actions/Providers/ActionsToolProvider.php`. The base tool still requires `manufacturing.view`. An optional `employees` section now requires `PayrollAuthorization::assertBranchAccess(..., 'payroll.view', order.branch_id)` and returns eligible operator names plus bounded operation time summaries. An optional `financial` section is included only when the existing ManufacturingService confirms `finance.view`; it returns direct-cost totals/by-type/entries, planned and actual conversion costs, variance, WIP debit/credit/balance and bounded WIP entry unit-cost/value/reversal details.
- Output is a strict allowlist capped at 100 employee/time-log/cost/WIP rows. Private time-log notes, contact information, user IDs, account selectors, source IDs, ledger links and raw service payloads are not included. Field-level visibility does not grant any write permission.
- Added regression fixtures/assertions in `tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php`: owner with Payroll/Finance access gets the authorized name/time/cost/WIP fields; ordinary Workspace member gets neither optional section; time-log note and raw source/ledger identifiers are absent.
- Updated `PromptComposer.php`, `PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md` so tool discovery, model guidance and page inventory agree.
- Concurrent database reliability fix preserved: commit `bd71c9abd3b4970c095f89c832b3e6ac486e7813` makes the inventory-valuation/WIP migration retry-safe by checking for already-added columns/table before creation and dropping only present columns on rollback. Commit `e433ccbde80fc1af7cde4e19194a89909f557b81` formats that migration; both remain in branch history.
- Exact-head CI observed on `e433ccbde80fc1af7cde4e19194a89909f557b81`: tests run `50411898683` pending; MySQL 8.4 run `50411898685` in progress; Security Audit `50411899109` in progress. These are not passes yet. Previous workflow runs were cancelled when later commits superseded them; cancellation is not a pass/failure. Browser validation run `50411868014` was on an earlier head and is not exact-head evidence.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not mark the manufacturing changes verified until the exact current-head test, MySQL/migration rollback-reapply, browser/API/accessibility, static-quality and Security Audit results are reviewed.
- Next: inspect the latest workflow job logs and fix any failures on this feature branch; then continue detailed, permission-aware reads across Payroll/HR (including compensation only with `payroll.compensation.view`), Finance, Projects, Growth/Admin, Store and remaining vertical pages. Keep payments/settlement, external effects, credential/security changes, destructive actions and legally binding approvals on their existing explicit approval/human-controlled lifecycle.
- Branch safety: keep `main` and `development` unchanged. Do not merge PR #166 or reconcile branch divergence automatically.


## Flame continuation — branch/store/manufacturing aggregate reports and CI corrections — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Latest code/test head immediately before this checkpoint update: `b1dde61688547aa29a8c2b007f86937b4232e30a`.
- PR #166 remains OPEN / Draft / unmerged. It is not ready to merge. Branch comparison immediately before this checkpoint: diverged, 1,027 commits ahead / 644 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`; `development` head `6c7131bd42d9c79f3080024317c34171805ac35c`. Do not rebase, merge, cherry-pick or reconcile this divergence automatically.
- No changes were made to `main` or `development`. Their refs were not updated by this work.
- Current documented inventory: **157 distinct source-level model-facing tool keys**, **94 approval-gated business writes**, **131 audited page modules**. These counts describe the source inventory, not per-user availability or full CRUD completion on every page. The default catalog capacity remains 192 definitions.
- Newly delivered read capabilities in this continuation:
  - `integrations.api_tokens.status.summary.read`: aggregate lifecycle counts only, owner/admin and operations.view; no token names, prefixes, scopes, one-time secrets, hashes, IDs or creator details. Credential issue/reveal/rotate/revoke remain human-controlled.
  - `workspace.branch.reports.read`: uses `BuildOrganizationBranchReport`, caps reports at 93 days / 50 branches, respects report-viewer, organization-manager and assigned branch-manager scope, and includes financial aggregates only where the domain service confirms finance.view. No branch PII, contact/address details, transaction rows or internal IDs.
  - `store.reports.read`: uses `BuildVerticalOperationalReport::execute('store', ...)`, requires a Store-supported Workspace profile and authorized report/operations/branch-manager scope, caps the range at 93 days, and emits four metrics, up to 31 daily sales counts and up to eight top-selling product aggregates. Financial totals require domain-confirmed finance.view/finance.manage. The figure is gross posted sales; returns are not deducted, and must not be called net sales. No order rows, customer PII or payment details.
  - `manufacturing.dashboard.summary.read`: uses `ManufacturingService::pageData` and returns schedule counts, up to 20 authorized work-center aggregates and a 14-day aggregate capacity forecast. Optional conversion costs appear only when the service confirms finance.view. Production-order rows, employee identities/time logs, BOM component rows, account IDs, WIP ledger rows and internal selectors are excluded.
- PromptComposer guidance and prompt regression assertions were updated for branch reports, Store reports and manufacturing summary; model guidance explicitly distinguishes gross Store sales from net sales and avoids treating capacity as a production completion guarantee.
- The manufacturing dashboard has regression tests for bounded output, manufacturing.view eligibility, and omission of conversion-cost amounts for a member without finance.view. The Store report denial test was corrected: built-in `member` legitimately has operations.view, so the prior assertion that it must be denied was invalid. The test now uses a user without active Tenant/Workspace membership and asserts fail-closed behavior.
- Registry integrity correction retained: the duplicate `projects.progress.report.details.read` schema was removed, leaving one nested schema matching `ProjectAccountingService::assistantProgressReportDetails`; a unique-key regression assertion remains.
- MySQL migration recovery correction retained: `database/migrations/2026_12_06_090000_add_inventory_valuation_and_manufacturing_wip_ledger.php` now guards already-existing columns/table before adding schema and drops only columns that exist during rollback. This is intended to tolerate interrupted non-transactional MySQL DDL without overwriting existing valuation data.
- Files changed in the latest continuation include:
  - `app/Ai/Actions/Providers/ActionsToolProvider.php`
  - `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`
  - `app/Ai/Actions/ActionsServiceProvider.php` (superseded standalone branch reader registration removed)
  - `app/Ai/Core/Orchestration/PromptComposer.php`
  - `database/migrations/2026_12_06_090000_add_inventory_valuation_and_manufacturing_wip_ledger.php`
  - `tests/Feature/Ai/Actions/WorkspaceApiTokenStatusReadToolTest.php`
  - `tests/Feature/Ai/Actions/WorkspaceBranchReportReadToolTest.php`
  - `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`
  - `tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
  - `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`
  - This checkpoint.
- CI evidence and limitations:
  - An earlier SQLite full-suite run on code head `fbb7e82c1cd64ead2ecc6b79b07686ccfe2a8f70` completed 1,368 tests / 12,885 assertions / 13 skipped, with one failure caused by the incorrect Store test assumption about the built-in member role. The test was corrected to use an outsider lacking active Tenant/Workspace membership. This earlier run is not a pass.
  - Security Audit run `50412742983` completed **successfully** on the prior code head `29965edfce40858e321d29467edfc25f04f3a53a`; it is not exact-head evidence for `b1dde616...`.
  - MySQL 8.4 run `50412102213` on an earlier head completed initial migrations and the targeted migration rollback/reapply step successfully; the full suite was cancelled/superseded, not passed.
  - Exact current-head workflows for `b1dde616...`: tests `50412913907` pending; MySQL `50412913873` queued; security audit `50412913925` queued at last poll. No result from those runs is counted as a pass yet.
  - The earlier browser validation run failed before the duplicate tool key was fixed; it must be rerun on a later exact head to confirm real preview/approval lifecycle and accessibility behavior.
  - Local PHPUnit/PHP/Composer execution was not performed in this GitHub editing session; do not claim local tests passed.
- Next:
  1. Poll the exact-head runs `50412913907`, `50412913873`, `50412913925` and inspect logs for any failure. A new code commit may supersede them; always query the current PR head first.
  2. Confirm Store outsider test, all three manufacturing dashboard tests, prompt guidance tests, full SQLite suite, MySQL 8.4 suite and rollback/reapply, frontend build/static quality, and browser/API/accessibility.
  3. Continue the page-by-page gap audit, prioritizing safe domain-backed aggregate/read tools. Keep payment/settlement, real external sends, tax submissions, credential/security mutations, destructive/bulk actions and sensitive HR writes behind their existing human-controlled and explicit approval boundaries.
- Safety/branch invariants: work only on `feature/flame-full-application-intelligence` for this explicit task; do not modify `main` or `development`; do not merge PR #166 or reconcile the branch divergence without explicit permission.


## Flame continuation — Payroll employee, compensation and payslip reads — 2026-12-19

- Work continued only on `feature/flame-full-application-intelligence`. Source head when this checkpoint was prepared: `6a5e3727fcf87d41e98c7934e2acecd92b4cfc2b`. PR #166 remains OPEN / Draft / unmerged against `development`.
- Branch refs observed: `main` `0339f608ea3055254128e7008210a1311838a14d`; `development` `0e967a73e2824b18cb5230a17a7e052abdbbc73f`. Neither branch was changed by this continuation. No merge, rebase or cherry-pick was performed.
- Existing Manufacturing employee/time/cost reads and Store/branch/Growth additions from earlier checkpoint entries were preserved.
- Added `workspace.payroll.employees.read` in `PayrollActionToolProvider`: returns up to 100 employee codes/names/status/hire/termination dates and branch/cost-center labels, using `payroll.view` plus exact Tenant/Workspace and PayrollAuthorization branch scope.
- Added `workspace.payroll.employee.details.read`: exact employee-code lookup returns bounded contract/job/date/status data. It conditionally appends per-contract salary/currency/pay frequency/weekly hours only after a separate `payroll.compensation.view` check, and appends contact/birth-date/has-identity-number fields only after a separate `payroll.manage` check. A full national identity number, fingerprint and internal database IDs are never returned.
- Added `workspace.payroll.employee.slips.read`: requires `payroll.compensation.view`, returns at most 20 slips from calculated/approved/posted/locked runs, preserving each currency and lifecycle status. It exposes original and effective totals after posted correction lines, bounded earning/deduction lines, and aggregate attendance/leave/overtime minutes. It excludes calculation snapshots/hashes, correction reasons, time-entry notes, employee contact/identity data, journal/ledger IDs and internal row IDs.
- The payslip effective-net computation applies posted earning adjustments as additions and posted deduction/tax/employee-insurance adjustments as subtractions; employer insurance changes the employer-cost total but not employee net pay. No unlike currencies are aggregated.
- Added feature coverage in `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php` for owner access to employee/contract/compensation/payslip amounts, privacy exclusions, an explicit custom branch-reader role that cannot see another branch, absence of optional compensation/personal fields without their permissions, and filtering for users without `payroll.view`.
- Added PromptComposer guidance and regression assertions for the new payroll tools and their distinct permission levels.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. The catalog now records 161 distinct model-facing keys, 94 approval-gated business writes, and five PayrollActionToolProvider definitions (four reads, one approved write). These are source inventory counts, not a claim that all Payroll routes are complete.
- Code commits: employee/contract reader `35a275505de2f520e448480b21a6c3156fa91179`; employee privacy/branch test `b2122298dc67a29d3134cc42b2b141347b75906c`; payslip reader `b40cc2727afeec53067e7a3f18fb37dbbae3d1bd`; payslip regression `5e7fb03704b39f8a7968669de2999bc762cc3367`. Prompt, test and docs follow-ons are in the commits immediately after those. Exact current feature branch head: `6a5e3727fcf87d41e98c7934e2acecd92b4cfc2b`.
- CI at checkpoint time: tests `50416272173`, MySQL `50416272107`, Security Audit `50416272114` queued/pending on head `6addc16b79bc5e4f8121cc0f13564e5b87fcd72d` (includes both code and test files plus prompt assertions); browser validation `50416267333` in progress on `41500a3c29a40c60fe410ecfa4124d3c9ed40523`. No run is treated as passed until its final status is reviewed. Older workflow runs cancelled by newer pushes do not count as passes/failures.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not claim test or static validation success for the Payroll employee/payslip tranche until exact-head CI logs are reviewed.
- Next: inspect the SQLite quality/test and MySQL 8.4 jobs/logs on the newest code/test head, fix any failures on this feature branch, then continue with remaining Payroll period/run/report reads and the other gaps in Finance, Projects, Store, Growth/Admin and page-specific tools. Keep payroll calculation, approval, corrections, contract changes, ledger posting and disbursement behind the current reviewer/human-controlled lifecycle.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Payroll run amount visibility — 2026-12-19

- Start-of-work branch head was `8b2a2176502f95af425738f04c4951981153ef97` on `feature/flame-full-application-intelligence`; current feature head before this documentation/prompt follow-on was `d5505df47bd78c7f6888a5ef2a0cc1ca6305a0d8`.
- Fixed a PHP syntax issue in the payroll-run optional compensation gate: the catch now uses the already-imported `AuthorizationException` class name.
- Extended `workspace.payroll.runs.read` without creating another tool key. Base status/period/branch-label/employee-count/currency metadata remains available to `payroll.view`; optional `financial_totals` contains gross, deductions, tax, employee/employer insurance and net only after a separate `payroll.compensation.view` check and the same exact branch scope. Internal branch IDs are removed before output.
- Added regression coverage in `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`: an owner sees the amounts and currency; a custom branch-limited `payroll.view` role sees the approved run status but does not receive any financial totals or sentinel amount values.
- Files in this tranche: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, `docs/DEVELOPMENT_CHECKPOINT.md`.
- Current status at preparation: the run-total code commit is `8b2a2176502f95af425738f04c4951981153ef97`, the syntax correction commit is `3c0049e2c2a698af907a9cc381ecb91023dfbdac`, and the branch-scope regression commit is `d5505df47bd78c7f6888a5ef2a0cc1ca6305a0d8`. The current CI set on `d5505df...` is pending for tests `50416659693`, MySQL `50416659705` and Security Audit `50416659708`; browser validation `50416624422` is still running on the earlier code-only head `3c0049e...`. No current Payroll tranche is marked green until exact-head tests/MySQL/security/browser results finish and are inspected.
- `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; `development` was observed at `1992b58fa53fe7875f57976507654fcb4a958541`. Neither branch was changed. PR #166 remains OPEN / Draft / unmerged.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not claim local validation success.
- Next: review the exact-head CI results, correct any failure without hiding it, then continue with remaining Payroll reports/period reads and the outstanding Finance, Projects, Store, Growth/Admin and page-specific operation coverage.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Payroll period directory read — 2026-12-19

- Current branch at start of this tranche: `a57e60b1d533d305ce61ed04b5820debaf59ee9f` on `feature/flame-full-application-intelligence`. Work remains isolated to the feature branch.
- Added `workspace.payroll.periods.read` to `PayrollActionToolProvider`. It requires `payroll.view` and returns up to 100 period code/title/date range/frequency/payable date/status/lock timestamp fields plus a branch-scoped run count. Period rows are workspace-level operational metadata; run counts use the exact branch scope from `PayrollAuthorization::branchScope`.
- Added dispatch and output schema; the reader accepts no arbitrary filters and exposes no compensation values, employee identities, internal IDs or write operations.
- Updated `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php` definition count and discovery assertion. Updated `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php` to verify owner and branch-reader period visibility/count and absence for members without `payroll.view`.
- Updated PromptComposer guidance and unit assertions so Flame uses the period directory for date/frequency/status metadata and understands that run counts are branch-filtered.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. The catalog source inventory is now 162 unique model-facing keys, 94 approval-gated business writes, and six PayrollActionToolProvider definitions (five reads, one approved write).
- Current CI before the documentation/prompt follow-on has not yet been reviewed on the newest test head. Exact-head test/MySQL/security/browser results must be inspected after the final commits; no successful test claim is made here. Local PHP/PHPUnit was not run in this GitHub editing session.
- Next: inspect the latest test and MySQL workflow results, fix any failure on the feature branch, then continue with remaining Payroll reports and other Finance/Projects/Store/Growth/Admin/page gaps. Keep payroll calculations, approvals, corrections, posting, disbursement, and contract lifecycle writes human/reviewer-controlled.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile branch divergence automatically.


## Flame continuation — Fix SQLite Payroll reader regressions — 2026-12-19

- Start-of-fix feature head: `64f03823462db6fa8c126d78d0047cd60469220a`. Latest feature head after fixes: `e7d2d53470a436e73b50012ae82f683600606823`.
- Exact SQLite CI run `50417022855` on commit `9bc277bb6bef97a575c82dbfd31a362636494e57` ran 1,379 tests / 13,002 assertions, 13 skipped, with 1 error and 3 failures:
  1. `PayrollActionToolProvider` referenced the DB facade without importing it (`Class App\\Ai\\Actions\\Providers\\DB not found`, around line 431).
  2. `PayrollActionToolProviderTest::test_employee_reads_are_limited_to_the_payroll_reader_branch_scope` and `PayrollTimeEntrySummaryReadToolTest::test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope` both assumed that CreateBusinessWorkspace seeded a main branch. The fixture does not guarantee one; those tests now create their own explicit branches using `CreateBranch`.
  3. `PromptComposerVerticalGuidanceTest` still asserted the former wording for Payroll access; it now matches the complete employee/contract/payslip/run branch-scope statement.
- Fix commits on the same feature branch:
  - `b96556d78e5151e35cbccbf2efeb64279dec19dc` — import `Illuminate\\Support\\Facades\\DB`.
  - `8a33f90da03e196153495c1ec192fd8e314c6ac3` — explicitly create primary and secondary branches in the employee scope fixture.
  - `d8480339b0f74daa56a16a9d4990aad3204a07b0` — explicitly create the run-reader test branch and use its model key in scope/membership fields.
  - `e7d2d53470a436e73b50012ae82f683600606823` — align the prompt unit assertion.
- Updated source/test files in this fix tranche:
  - `app/Ai/Actions/Providers/PayrollActionToolProvider.php`
  - `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php`
  - `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`
  - `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
- The earlier MySQL 8.4 run `50417022799` completed migration execution successfully, but its full Laravel suite was still running when later commits superseded it; no MySQL suite pass is claimed.
- New exact-head CI for `e7d2d53470a436e73b50012ae82f683600606823`: tests run `50417581394` pending; MySQL run `50417581412` pending; Security Audit run `50417581387` queued. Browser run `50417564141` is in progress on the earlier code-only commit `b96556d...`. None is a final pass yet.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. Current refs at checkpoint preparation: `main` `0339f608ea3055254128e7008210a1311838a14d`; `development` `a52d37cfcad70f1915b0bcdd3d650f72fdc31982`. No changes were made to either branch. No merge, rebase or cherry-pick was performed.
- Local PHP/PHPUnit was not run in this GitHub editing session. Do not claim verification until exact-head SQLite, MySQL 8.4, migration rollback/reapply, static/frontend, browser/accessibility and security jobs finish.
- Next: inspect the new exact-head tests and MySQL run, correct any new failure on this feature branch, then continue with the Payroll issued-slip aggregate report through a reusable Decimal-safe service rather than introducing SQL floating-point sums. After that continue remaining Finance, Projects, Store, Growth/Admin and page-specific gaps.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166 or reconcile its divergence automatically.


## Flame continuation — Correct payroll period fixture expectation — 2026-12-19

- On feature head `e7d2d53470a436e73b50012ae82f683600606823`, MySQL 8.4 ran 1,379 tests; 1,377 passed, 1 skipped and one failed assertion. The failure was in `PayrollTimeEntrySummaryReadToolTest`: its fixture creates the PayrollPeriod with `status=draft`, but the new period-directory assertion expected `approved`. The reader correctly returned the stored draft status.
- Fixed only the incorrect test expectation to `draft`; no runtime code change was required for this failure.
- MySQL migrations and migration rollback/reapply both completed successfully on that run. Full MySQL suite remains failed solely by this assertion; this is not recorded as a green suite.
- SQLite run `50417581394` on the same head was still in progress at the time of this note; its final result must be inspected separately.
- Test fix commit: `40cdbb07414014de147cc7ae48a4af3f9c82b1d3`. Current code, tests and docs remain on `feature/flame-full-application-intelligence`; no changes to `main` or `development`.
- Next: append this actual-status expectation fix to this checkpoint, inspect the new exact-head SQLite/MySQL 8.4/security runs, and only then attach the prepared Payroll finalized-report tranche. The finalized-report work exists as a detached commit `40106a5390e69aba28702a0f09c56d4191bf8a52` parented to the previous feature head; it has not moved the branch ref.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166.


## Flame continuation — Complete vertical business dashboard report aggregates — 2026-12-19

- Base feature head verified before this tranche: `330d91bc187c9f4ec3fa378ce5b0462c05e1e6a1` on `feature/flame-full-application-intelligence`.
- Exact-head baseline validation on that head: SQLite full tests `50420449179` SUCCESS; MySQL 8.4 full tests plus migration rollback/reapply `50420449174` SUCCESS; Security Audit `50420449239` SUCCESS. Browser and optional live staging/inference jobs were skipped, so no browser/live inference pass is claimed.
- Audited the business report services and found `BuildVerticalOperationalReport` already calculates `breakdown` and `details` for Store, Restaurant, Gaming and Hospitality, but `ActionsToolProvider::previewVerticalReport` discarded them.
- Extended the existing `vertical.report.read` schema and mapper to return KPI cards, daily trend points, up to 8 top-product/item/station/room-type aggregate rows, up to 20 detail aggregates where supported (for example restaurant order-channel counts), and a bounded `financial_note` from the domain report.
- The mapper allowlists only `name` and `quantity` per aggregate. It does not expose product IDs, order/guest/customer/player rows, settlement rows, payment identifiers, internal IDs or private notes.
- Aligned the vertical report window to 93 calendar days inclusive (maximum difference 92 days), matching the existing report-page contract and keeping the daily trend bounded.
- Expanded `VerticalReportReadToolTest` to assert the complete safe DTO and 93-day range acceptance/rejection. Expanded PromptComposer guidance and prompt regression assertions so Flame reads KPI/trend/breakdown/details and honors `can_view_financials` plus `financial_note`.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md` for the four vertical business dashboards.
- The main workspace route `dashboard.tsx` remains a tenancy/workspace switcher (not an active business dashboard). Its visual inventory still lists the broader UI redesign work separately; no UI page has been marked as redesigned by this data-contract change.
- The prepared Payroll finalized-report improvement `f9c04dc6545bb5d79f6e62b91f1bfe9fbf846bb1` remains detached and unmerged/unattached; it is not part of this vertical dashboard tranche.
- `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; `development` was observed at `7a7bcf3a438f2b229112cff4e6594f97f635bd54`. Neither ref was changed. PR #166 remains OPEN / Draft / unmerged.
- Next: run exact-head SQLite, MySQL 8.4, migration rollback/reapply, static checks and Security Audit; repair any issues. Then continue remaining Operations, Finance, Projects, Store, Manufacturing and profile-specific dashboard gaps and separately tracked visual page-inventory work.
- Branch safety: keep `main` and `development` untouched; do not merge PR #166.



## Flame continuation — Correct static formatting after vertical dashboard report — 2026-12-19

- On feature head `b940139891de92aebbb2e6367f54ac583f10018a`, the static quality step failed before PHPUnit. The reported issues were formatting only: redundant return PHPDoc, use of already-imported `LengthAwarePaginator`, PHPDoc spacing, prompt-array indentation and extra blank lines at file ends.
- No runtime assertion or migration failure was reported by this SQLite job; PHPUnit was not reached because `composer ci:check:static` exited first.
- The MySQL 8.4 job for this head remained in the full Laravel suite; it is superseded by the style-fix commit and must be re-run against the next head.
- Applied only the formatter-required changes to `ActionsToolProvider.php`, `PromptComposer.php`, `VerticalReportReadToolTest.php` and `PromptComposerVerticalGuidanceTest.php`. No business logic was changed in this formatting repair.
- Next: verify current head, commit the style repair on this feature branch, then inspect exact-head SQLite/MySQL 8.4, Security Audit and browser validation. Continue with the Operations dashboard summary after the vertical dashboard change passes.
- Branch safety: keep `main` and `development` untouched; PR #166 remains unmerged and must not be merged without explicit permission.


## Flame continuation — Shared Operations dashboard summary reads — 2026-12-19

- Prepared on feature head `ea0304278d23b694677e224840ece3706ed140e7` after the vertical dashboard DTO and formatting repairs.
- Added `store.dashboard.summary.read` (`store.view`) and `operations.dashboard.summary.read` (`operations.view`) to `ActionsToolProvider`. Both map to a single read-only helper and share an output schema.
- The helper reuses the same `SharedOperationsService::pageData('inventory')` and `pageData('purchasing')` paths as `SharedOperationsController::dashboard`, so visible warehouse/stock/sales/purchase/movement/party metrics retain the existing branch scope. Product catalog counts remain Workspace-wide, as in the underlying controller.
- Output contains operational metric counts, capability booleans, up to five recent sales and purchases (order number/status/timestamps only), and up to six stock movements (movement type/product label/quantity/unit/warehouse label/timestamp only). It excludes party/customer identities, money/unit prices, payment data, actor details and internal IDs.
- Added feature tests for dashboard KPI/activity mapping and branch-only access; added PromptComposer guidance/assertions; updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md`. Catalog inventory rises to 164 source-level keys.
- Exact-head baseline validation on `ea030427...` was in progress: Security `50422424343` SUCCESS, browser `50422424287` SUCCESS; SQLite `50422424290` and MySQL 8.4 `50422424374` remained in progress at last poll. This Operations tranche requires a fresh exact-head CI run.
- Next: run exact-head SQLite, MySQL 8.4 (including migration rollback/reapply), Security Audit and browser validation. Repair failures; then continue Finance, Projects, Manufacturing, Hospitality, Restaurant and Store dashboard gaps.
- Branch safety: keep `main` and `development` untouched; PR #166 remains OPEN / Draft / unmerged.


## Flame continuation — Project portfolio dashboard summary — 2026-12-19

- Prepared on feature head `86f142240197b040ad3b762b9219ea18ad666925` after the shared Operations dashboard summary and vertical report DTO additions.
- Added `ProjectAccountingService::dashboardSummary`, reusing the existing service context (Tenant, Workspace profile, `projects.view`) and the same branch visibility rules as `pageData`. It aggregates project status distribution, overdue projects, projects ending within 30 days, contract statuses, progress-report statuses and up to five recent project metadata rows.
- Added read-only `projects.dashboard.summary.read` to `ActionsToolProvider`, requiring `projects.view`. It returns only status/count/date metadata, deliberately excluding budget amounts, valuation/payment data, client/contractor identities, contract terms, journals and internal IDs. Financial questions remain on dedicated finance-gated readers.
- Added two feature tests: workspace owner portfolio totals for overdue and ending-soon projects, and a branch-only reader who sees exactly the assigned branch's projects. Added PromptComposer guidance/assertions and updated Action Catalog, coverage matrix and page capability inventory; source key count becomes 165.
- Current branch head at preparation: `86f142240197b040ad3b762b9219ea18ad666925`. SQLite, Security and browser checks for shared Operations dashboard run are SUCCESS; MySQL 8.4 full suite is still running on that same head. This project-summary tranche remains detached until that MySQL run and its rollback/reapply step finish, to avoid cancelling the in-progress baseline validation.
- After attaching, rerun SQLite, MySQL 8.4 (including rollback/reapply), Security Audit and browser validation. No local PHP/PHPUnit run is claimed.
- Branch safety: `main` and `development` remain untouched; PR #166 remains OPEN / Draft / unmerged.


## Flame continuation — Decimal-safe finalized payroll report — 2026-12-18

- Working branch: \`feature/flame-full-application-intelligence\`; baseline HEAD before this tranche: \`11a9345f46669e1515836519a705255f598c3809\`.
- Added read-only \`workspace.payroll.finalized.report.read\` under \`payroll.compensation.view\`. It reuses the existing report-page query and Decimal-safe aggregation; it does not introduce a second calculation path.
- Reads only issued payslips in locked payroll runs and locked periods, incorporates posted correction lines, groups by workspace/branch/cost center, keeps currency totals separate, and accepts a maximum of 93 calendar days inclusive.
- Output is capped at 100 grouped rows and 20 currency totals. Employee names/rows, dimension and database IDs, slip line details, correction reasons, calculation snapshots and journal links are excluded. PayrollAuthorization rechecks the active Tenant/Workspace and branch scope.
- Added regression coverage for exact Decimal addition, two currencies, branch-only report visibility and internal-identifier minimization. Added PromptComposer guidance and updated the Action Catalog, operation matrix and page inventory.
- Exact-head validation on baseline \`11a9345f...\`: SQLite full PHPUnit, purchase receipt integrity, workflow regression and migration rollback/reapply passed; MySQL 8.4 full suite and migration rollback/reapply passed; Assistant 4 browser/accessibility, browser-to-Laravel API and action/form approval lifecycle passed; Security Audit passed. \`composer ci:check:static\` alone failed on an import-order issue in \`ProjectAccountingService.php\`; that formatter-only issue is corrected in this tranche. Frontend contract/build and separate Loyalty tests were skipped after the static step failed; live inference/load testing remained skipped by environment gates.
- New exact-head CI must run after this commit. No local PHP/PHPUnit run is claimed.
- Changed files: Payroll report controller/provider, PromptComposer, Payroll provider and prompt regression tests, Action Catalog, operation matrix, page inventory, and ProjectAccountingService import formatting; this checkpoint is appended to the repo and Flame handoff files.
- Next: verify all exact-head checks; then continue remaining dashboard and page-level capability gaps. Human approval remains mandatory for payroll calculation, approval, posting, disbursement, corrections, contract lifecycle, and external/legal side effects.
- Branch safety: keep \`main\` and \`development\` untouched; PR #166 remains OPEN / Draft / unmerged. This continuation is not merge authorization.



## Flame exact-head CI review — 2026-12-18

- Tested code commit: \`028c86b897a85d4edcb6130e6daa68dd034299e2\` on \`feature/flame-full-application-intelligence\`.
- SQLite full PHPUnit suite, SQLite purchase receipt integrity, workflow regression and migration rollback/reapply all passed. Frontend dependencies and Wayfinder generation passed.
- Assistant 4 browser/accessibility, browser-to-Laravel API, and action/form approval lifecycle passed.
- Composer/npm dependency security audit passed.
- MySQL 8.4 schema migrations passed; the complete MySQL Laravel suite and MySQL rollback/reapply were still running/pending at the last check. Do not mark the MySQL suite green until the workflow reports success.
- Static quality gate failed only on formatting in \`PayrollActionToolProvider.php\` and \`WorkspacePayrollReportController.php\`: PHPDoc spacing, string concatenation spacing, import order, and redundant blank lines. No application/test failure was reported by that step. A formatting-only correction is prepared on the same feature branch; exact-head static validation must be rerun.
- Since static quality failed, OpenAPI lint, frontend contract tests, frontend build and Loyalty regression stages were skipped. Live Qwen/Piper/Whisper and gated authenticated AI load tests remained environment-gated/skipped.
- Current code SHA under review: \`028c86b897a85d4edcb6130e6daa68dd034299e2\`. Next: commit formatting correction using an expected-HEAD lease, rerun exact-head validation, then continue adding finance-authorized project portfolio metrics.
- \`main\` and \`development\` were not changed. PR #166 remains OPEN / Draft / unmerged; no merge authorization has been granted.



## Flame latest CI correction — 2026-12-18

- Formatting-only commit \`e7152b464b17a17679a87abb70585ef09ea10b14\` fixed all reported style issues except one import-order difference in \`WorkspacePayrollReportController.php\`: Pint requires \`User\` before \`Workspace\`. This is corrected in the immediately following feature-branch commit.
- On \`e7152b4\`, exact-head SQLite full PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply passed. Assistant 4 browser/accessibility, browser-to-Laravel API and action/form lifecycle passed. Composer/npm security audits passed.
- Static quality reported exactly one remaining style issue (the import order above). Frontend contract/build steps were skipped because the static gate failed.
- MySQL 8.4 migrations passed on the earlier code commit; the latest exact-head MySQL suite remains in progress and its final outcome must be checked before declaring MySQL green.
- Next: verify static on the import-order correction and finish exact-head MySQL/browser runs; then continue finance-gated project portfolio dashboard metrics.
- \`main\` unchanged; \`development\` is not being edited; PR #166 stays open/draft/unmerged.



## Flame full-application intelligence — Payroll time-entry detail tranche — 2026-12-19

- Repository: `moeinmehrabanstarboy/lenya-ci-public`; work branch: `feature/flame-full-application-intelligence`.
- Current application-code commit: `7714a290cf10220e79ce101736d1638a447c8ff7` (parent `d2041520ff042b9dc6f4b48737d46dbe39fd1402`). This tranche adds `workspace.payroll.time.entries.read` to `PayrollActionToolProvider`.
- The new reader reuses `PayrollTimeEntryService::pageData`, requires `payroll.view`, rechecks the exact branch scope, and returns at most 100 privacy-minimized records from the existing 250-row page sample. Notes, reviewer notes, internal IDs, contact data and compensation values are excluded. Leave pay is represented as paid/unpaid/not-applicable to avoid conflating non-leave records with unpaid leave.
- Added a regression test with two branches and a branch-only reader; the test checks cross-branch isolation, permitted record fields and exclusion of private notes. Updated the PromptComposer contract test and Payroll provider definition-count assertion.
- Updated Flame inventories: catalog count **167** distinct model-facing keys / **94** approval-gated writes; PayrollActionToolProvider now has **8** definitions (7 reads / 1 approved write).
- Source/test files: `app/Ai/Actions/Providers/PayrollActionToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php`, `tests/Feature/Ai/Actions/PayrollActionToolProviderTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. Documentation files: the three `docs/flame/` inventories plus this checkpoint.
- Test status: exact-head GitHub CI has been triggered for the code commit; results must be polled before acceptance. No local PHPUnit/WAMP result is claimed here.
- PR #166 remains OPEN / Draft / unmerged. Do not merge, rebase or cherry-pick automatically. `development` was last verified at `a14407a2d27e10a62b0741a39b0893875205ca70`; `main` at `0339f608ea3055254128e7008210a1311838a14d`. Neither branch is changed by this tranche.
- Next: verify exact-head SQLite/MySQL, browser/API and security jobs; repair only evidence-backed failures; continue remaining page/domain gaps while keeping finance, payroll approval and external effects fail-closed.


## Flame CI correction — PromptComposer separator — 2026-12-19

- Source/test candidate `7714a290cf10220e79ce101736d1638a447c8ff7` failed full SQLite PHPUnit because the newly inserted Payroll time-entry guidance line in `PromptComposer.php` lacked its trailing array comma. The resulting ParseError was at line 64 and caused dependent AI API assertions to fail; this was a syntax-only defect, not a permission/data regression.
- Corrected the missing separator in the follow-up commit. The new time-entry reader regression must be verified on the exact corrected head; no SQLite/MySQL/browser green result is claimed until those jobs complete.
- Continue to keep PR #166 Draft/unmerged and leave `development` and `main` untouched.


## Flame full-application intelligence — Personal account balance read — 2026-12-19

- Work branch: `feature/flame-full-application-intelligence`; implementation commit: `175c5137f8631476e7ed8ad38f12dc76bbd8f40c`; inventory/checkpoint branch head before this update: `9ae884954ce2e1e6e233953272a4f95e771bd221`.
- Extended the existing `personal.finance.accounts.read` in `PersonalFinancePageReadToolProvider`. It now reads posted ledger balance per account plus `has_transactions`, reusing the debit-positive/credit-negative LedgerLine convention already used by the personal account UI.
- The query is explicitly constrained to the authenticated owner’s personal Tenant/Workspace and the tool remains available only in the owner’s private conversation. Every account retains its own currency; no cross-currency sum is emitted. Institution names, bank reference hints, credentials and payment details remain excluded.
- Regression added to `PersonalFinancePageReadToolTest`: USD income/expense netting, separate EUR balance, untouched zero-balance account, and no leakage of institution/reference fields. PromptComposer guidance updated to keep these reads private and currency-separated.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md`. This extends an existing key and does not change the model tool count or add write capability.
- Files changed in the implementation commit: `app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/PersonalFinancePageReadToolTest.php`. Inventory docs updated in the following docs commit.
- Verification required: check the exact implementation-commit CI for SQLite PHPUnit, MySQL 8.4, browser/API/action validation and security before marking this tranche complete. No local WAMP/phpunit result is claimed.
- PR #166 stays OPEN / Draft / unmerged. `development` and `main` remain untouched; do not merge or rebase. Next: continue auditing mapped page/domain capabilities and complete the remaining safe reads, then run consolidated full validation.


## Flame full-application intelligence — Workspace financial account balances — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation commit: `b43d9f6dcdb82871e8733dfdc45a1029627c5e98`; regression-test commit: `9cd60ecbcdd735f58c9b30edeacd48622079e94f`; inventory commit: `ce9438a744391eb26725b4d0d6e3195b5ceab1b5`.
- Extended the existing `finance.accounts.read` contract with posted balance and `has_transactions` per visible account. It explicitly rechecks `finance.view`, active Tenant/Workspace membership and `FinancialAccountAuthorization::branchScope`; the balance aggregation only sees the returned account IDs.
- Account balances use the debit-positive/credit-negative ledger-line convention and remain associated with their own currency. No mixed-currency totals are computed. Institution names, bank numbers, reference hints and ledger links remain excluded. Account create/update/status continue to use separate approved actions; no payment/transfer/posting action was added.
- Regression changes: `FinancialAccountDirectoryReadToolTest` verifies an income+expense USD net balance, and a branch-only reader sees only the one assigned branch account (not another branch or a workspace-wide account). The test also retains bank/reference privacy exclusions.
- Source and tests changed: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/FinancialAccountDirectoryReadToolTest.php`. Inventory changes: `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Exact-head CI is required to accept this tranche. Prior code commit CI for `175c5137f8631476e7ed8ad38f12dc76bbd8f40c` still needs its SQLite/MySQL final status checked; the newer account balance source/test commits trigger a fresh exact-head set.
- PR #166 remains OPEN / Draft / unmerged. `development` and `main` were last verified unchanged at `a14407a2d27e10a62b0741a39b0893875205ca70` and `0339f608ea3055254128e7008210a1311838a14d`, respectively. Do not merge or rebase.
- Next: verify current branch CI and continue remaining page/domain gaps. Keep approval, currency separation, branch, tenant and field-level privacy boundaries fail-closed.


## Flame full-application intelligence — Financial account and personal transaction detail — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; current head before checkpoint: `cc259953b6b7620c253f1b04a1a372feaac7a43d`.
- Private personal finance: `personal.finance.accounts.read` includes the authenticated owner's posted balance per account and `has_transactions`; `personal.finance.transactions.read` now includes the display name of the linked personal account. Both remain private-conversation-only and owner-scoped. Balances remain per-account currency; institution/reference/payment data and internal selectors are not exposed in user-facing content.
- Workspace finance: `finance.accounts.read` includes posted balance and `has_transactions` per visible account. It explicitly rechecks `finance.view`, active Tenant/Workspace membership and assigned branch scope; the ledger aggregation is restricted to account IDs already visible to that reader. Each balance remains attached to its currency. Bank institution, account number and reference hints remain excluded. Account create/update/status continue through separate approved actions.
- Regression coverage added: private USD/EUR account balance calculation and no-transaction distinction; workspace financial account income/expense netting; branch-only reader visibility excludes both another branch and workspace-wide accounts; personal transaction read returns linked account label without account IDs/reference values.
- Implementation commits: `175c5137f8631476e7ed8ad38f12dc76bbd8f40c` (personal balances), `b43d9f6dcdb82871e8733dfdc45a1029627c5e98` (workspace balances), `0c255637ac6ba96308e1661dd24bf89f719b6aff` (personal transaction account label). Format correction: `5c9b69b94b00696e7ed2176c0bc5a558397d4e99` fixed a style-only blank-line difference found after the SQLite suite passed; `cc259953b6b7620c253f1b04a1a372feaac7a43d` sorted the newly added model import in `ActionsToolProvider.php`.
- Tests: on implementation commit `175c513`, full SQLite PHPUnit executed 1,387 tests / 13,197 assertions / 13 skipped, with no PHPUnit errors or failures; the job then failed the changed-file style check for `PersonalFinancePageReadToolProvider.php`. That formatting issue was fixed in `5c9b69b`. Subsequent exact-head CI for the Workspace account balance and transaction-account-label commits is being rerun; latest outcomes must be polled before acceptance. No local WAMP/phpunit result is claimed.
- Docs updated: Flame Action Catalog, Operation Coverage Matrix and Page Capability Inventory. This adds no tool key and no new write operation.
- PR #166 remains OPEN / Draft / unmerged. `development` last verified at `a14407a2d27e10a62b0741a39b0893875205ca70`; `main` at `0339f608ea3055254128e7008210a1311838a14d`. Do not merge or rebase. Next: verify current-head SQLite/MySQL/browser/security and keep advancing the remaining domain/page gaps.


## Flame CI correction — finance.accounts.read PromptComposer separator — 2026-12-19

- Exact browser-to-Laravel failure observed on commit `0c255637ac6ba96308e1661dd24bf89f719b6aff`: `PromptComposer.php:26` ParseError, expected `]` after the Workspace financial account guidance line. The missing trailing array comma caused authenticated AI API responses to return 500; the Assistant 4 browser/accessibility subset itself passed.
- Added the missing comma after the `finance.accounts.read` guidance string. No tool behavior or access policy changed in this correction.
- Current branch head before correction: `b6d98506fe30539160b2a40c7a00250f6dca8cbb`; the correction commit follows below. Re-run full SQLite, browser/API/action lifecycle, MySQL 8.4 and security jobs on the corrected exact head. Do not treat older partial/superseded workflow results as final.
- PR #166 remains OPEN / Draft / unmerged; `development` and `main` were not modified. No merge/rebase performed.


## Flame full-application intelligence — cheque summary finance gate — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation parent: `b84611b98edc4107b88b84e86ac87d0de7ce6110`.
- Extended `finance.cheques.summary.read` with optional `sampled_amount_totals_by_currency`. The existing `ChequeManagementService::pageData` still performs `cheques.view`, branch visibility and payroll-cheque visibility filtering over at most 25 rows. The AI layer independently checks `finance.view` with `FinancialAccountAuthorization` and re-applies that service's assigned branch scope before aggregating amounts.
- Totals are explicitly sample-only and grouped by currency with `Decimal::add`; no mixed-currency totals or full Workspace-total claims. No row amounts, cheque numbers, bank/party identities, account IDs, references or notes are returned. Without `finance.view`, the optional amount field is omitted entirely.
- Regression test added: two currencies remain separate (USD 150.2500, EUR 75.5000), sensitive cheque fields are absent, and a branch member with `cheques.view` but no `finance.view` receives no sampled amount aggregate.
- Files changed: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`, and the three Flame inventory documents.
- Exact-head GitHub Actions for implementation commit `b84611b98edc4107b88b84e86ac87d0de7ce6110` were queued/in progress at checkpoint time; results must be polled before acceptance. No local test result is claimed.
- PR #166 stays OPEN / Draft / unmerged. `development` and `main` were untouched. Do not merge/rebase; continue the remaining safe page/domain gaps and final validation.


## Flame full-application intelligence — cheque ageing read — 2026-12-19

- Work branch: `feature/flame-full-application-intelligence`; implementation commit: `885870e369b20f2f965427681f99cd5f84015b7c`; documentation checkpoint commit follows.
- Added `finance.cheques.aging.summary.read` to `ActionsToolProvider`, backed by the existing complete `ChequeManagementService::agingData` method. The service applies active Tenant/Workspace membership, `cheques.view`, assigned branch scope and restricted payroll-cheque visibility before generating full cursor-based aggregates.
- Counts by direction/currency/status/due bucket are available with `cheques.view`. Bucket amount totals and weighted maturity amounts/dates are included only after a separate `FinancialAccountAuthorization::assertCanView` check and a fresh finance branch-scope resolution. No row-level cheque data, number, bank/party names, account IDs, references, notes, reminders, holder information or user IDs are returned.
- Added feature coverage to `ChequeSummaryReadToolTest`: multi-currency bucket and weighted-maturity aggregates, exclusion of settled/cleared cheques, and a branch member with `cheques.view` but without `finance.view` receives no amount values. Added PromptComposer guidance and a contract-test assertion.
- Updated source catalogue to 168 total source-level model-facing keys, 94 approval-gated business writes, and 44 ActionsToolProvider definitions (31 read / 13 write). No new write action was added.
- Files changed: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`; plus the three Flame inventories.
- Exact-head CI for source commit `885870e369b20f2f965427681f99cd5f84015b7c` must be checked before accepting this tranche. Earlier CI on commit `b84611b98edc4107b88b84e86ac87d0de7ce6110` was still running when the ageing work was started. No local PHPUnit/WAMP result is claimed.
- PR #166 remains OPEN / Draft / unmerged. `development` and `main` were not modified. Do not merge or rebase. Next: poll exact-head workflows, repair only evidence-backed failures, then continue remaining page/domain gaps and consolidated validation.


## Flame full-application intelligence — cheque reminder summary — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation commit: `63698f9f2afaff2dc0d9dcdc738fec5c0a59f0e2`.
- Added `finance.cheques.reminders.summary.read`, backed by `ChequeManagementService::remindersPageData`. It inherits service-enforced `cheques.view`, assigned-branch, restricted payroll-cheque and actor-specific reminder-inbox scope.
- The DTO returns only reminder counts by status and due window plus sampled inbox/unread counts. It excludes reminder title/body/note, cheque number/ID, party/bank names, account IDs, amount, references and row-level reminder/inbox data. No reminder mutation is exposed.
- Feature regression creates reminders in two branches and gives a reader access to only one; it verifies the other branch is absent and private note/number/bank/party data never appears. PromptComposer guidance and its contract test were updated.
- Inventory count is now 169 source-level keys (94 approval-gated business writes); ActionsToolProvider has 45 definitions (32 read / 13 write).
- Files changed in the code commit: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/ChequeSummaryReadToolTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. Docs: Action Catalog, Operation Coverage Matrix, Page Capability Inventory and these Checkpoints.
- Exact-head CI is required to accept the cheque aging/reminder tranches. The previous cheque aging implementation commit was `885870e369b20f2f965427681f99cd5f84015b7c`; current exact-head jobs should be polled after this checkpoint update. No local WAMP/phpunit result is claimed.
- PR #166 remains OPEN / Draft / unmerged. `development` and `main` were not changed. Do not merge or rebase. Next: verify current-head SQLite/MySQL/browser/security and continue remaining page/domain gaps.

 
## Flame cheque permission / PromptComposer CI correction — 2026-12-19

- Exact-head failure on cheque-aging source commit 885870e369b20f2f965427681f99cd5f84015b7c: PromptComposer array missed commas after both cheque-aging and cheque-reminder guidance strings, causing a ParseError at the next finance-category line and cascading 500s. The browser's Assistant 4 accessibility subtest passed; browser-to-Laravel API validation failed because PromptComposer did not parse.
- The cheque service requires finance.view plus cheques.view: ChequeManagementService::scope calls FinancialAccountAuthorization::assertCanView(..., 'cheques.view'), which checks finance.view first. WorkspacePermissionCatalog::normalize also auto-adds/requires finance.view whenever cheques.view is granted. The previous cheque tests seeded invalid custom role fixtures by inserting cheques.view alone directly into workspace_roles.
- All three model-facing cheque read definitions now declare both finance.view and cheques.view, matching the domain service. Test fixtures now use the valid permission pair and verify branch-scoped sample amounts, full ageing amounts and reminder counts.
- Fixed both missing PromptComposer commas and added prompt contract assertions for the paired cheque permissions.
- Exact-head tests on 885870e recorded 1,390 tests / 12,924 assertions / 6 errors / 21 failures / 13 skipped, mostly from the ParseError plus invalid cheque permission fixtures. Full tests and browser/API validation must rerun on this correction; no new green status is claimed here.
- The development SHA last verified before this correction was 2a1cd998d9b73cb9dd65a94399a58e061b574783; main was 0339f608ea3055254128e7008210a1311838a14d. Neither branch is changed. PR #166 remains Draft/open/unmerged.

 
## Flame SQLite regression correction — personal transaction account labels — 2026-12-19

- Exact-head full SQLite result on commit 135608d7b8c8c8dfb6994ec54eae185cedbe3adf: 1,391 tests, 13,248 assertions, 2 failures, 0 errors, 13 skipped. Security audit and browser/API validation succeeded on this head; MySQL 8.4 was still running.
- Failure 1: the PromptComposer unit contract still expected an older wording for cheque weighted-maturity finance gating after the permission contract was clarified. Updated the assertion to match the current currency-separated, finance-branch-rechecked guidance.
- Failure 2: the personal transaction account label mapper used a collection firstWhere operator on eager-loaded ledger lines and returned an empty label. Replaced that relationship extraction with one bounded, explicitly tenant/workspace-scoped join over the account-linked ledger lines for the sampled 30 entries; only the account display name is returned. Internal entry/account IDs remain absent from the DTO, and bank/reference fields remain excluded.
- Re-run full SQLite, browser/API/action lifecycle, MySQL and security on the new exact head; no passing status is claimed until these complete.


## Flame full-application intelligence — CI style-only correction — 2026-12-19

- Branch head reviewed before the correction: `9086835edc8373896ca0d3a73d1b473b6f1b70d3`; PR #166 remained OPEN / Draft / unmerged.
- Exact-head GitHub Actions on `9086835`: full SQLite PHPUnit suite passed; purchase-receipt and workflow regression suites passed; SQLite migrations rolled back/reapplied successfully; full MySQL 8.4 Laravel suite and migration verification passed; real Assistant 4 browser/accessibility, browser-to-Laravel API and approval lifecycle passed; security audit passed.
- The aggregate `tests` workflow was marked failure only at the final changed-PHP-file formatting gate. Pint identified two PHPDoc formatting differences in `PersonalFinancePageReadToolProvider.php` (tag alignment/spacing); the functional tests had already passed. Corrected those PHPDoc blocks without changing runtime behavior.
- Next: rerun CI on the formatting-only commit, then continue the remaining Hospitality report finance gap: reuse the existing `BuildVerticalOperationalReport::execute('hospitality', ...)` aggregate output for per-currency folio/deposit/payment totals only when the domain service confirms `finance.view`/finance.manage; preserve exact report branch, date range and no guest/folio/payment row exposure. Add feature coverage for multi-currency totals, no-finance redaction and cross-branch exclusion before updating inventories.
- `development` remained `2a1cd998d9b73cb9dd65a94399a58e061b574783`; `main` remained `0339f608ea334db1a9d4c89b1adb380a08eaf424`. Neither branch was changed; no merge/rebase performed.


## Flame full-application intelligence — Hospitality report finance and refund reconciliation — 2026-12-19

- Branch: `feature/flame-full-application-intelligence`; implementation commits: `b5cc40e9e25ac08a0ffe70e65b5ff1fe8060ce93` (Hospitality financial read wiring) and `951b2c33bc6eb1342d5933a1140d0a8ac20cff7f` (deposit-refund reconciliation in the report builder). The follow-up test/guidance commit is `39f266da00f99fffdd5715da19dec40d6fed6a55`.
- `hospitality.reports.read` reuses `BuildVerticalOperationalReport::execute('hospitality', ...)` for financial values; `HospitalityService::reportData` remains authoritative for operational counts. Both are pinned to the same resolved branch and inclusive 93-day range.
- Financial rows distinguish gross recorded deposits/payments, immutable deposit refunds and net recorded cash movement per currency. Refunds are queried from `hospitality_reservation_deposit_refunds` by Tenant/Workspace/branch/refunded_at; net is computed using `Decimal::subtract`. No mixed-currency sum is emitted and net cash flow is not recognized revenue/profit.
- The provider emits totals only if the domain builder confirms `finance.view` or `finance.manage`. A reports-only role gets an empty financial totals array and no amount fields. No guest/contact/room/reservation/folio/payment/account/ledger information is emitted.
- Feature test added to `VerticalReportReadToolTest`: branch A USD/EUR deposits and payments, a real domain-service deposit refund, branch B distractor amounts, currency-separated gross/refund/net totals, privacy checks and finance-less reader redaction.
- PromptComposer guidance and its unit contract test updated. Action Catalog, Operation Coverage Matrix and Page Capability Inventory reconciled.
- Exact-head tests on `8e96ce2b26fb5fcd313ecba7b0b0e4d3bbfcb231` ran 1,391 PHPUnit tests / 13,271 assertions / 13 skipped, all passing; the aggregate workflow failed only because Pint requested import ordering in `PersonalFinancePageReadToolProvider.php`. That import-order correction is included in commit `39f266da00f99fffdd5715da19dec40d6fed6a55`. The `951b2c3` pipeline was in progress when these records were written; exact-head results for the current code must be checked before accepting the tranche.
- `development` last verified at `2a1cd998d9b73cb9dd65a94399a58e061b574783`; `main` at `0339f608ea334db1a9d4c89b1adb380a08eaf424`. Neither branch was changed. PR #166 remains OPEN / Draft / unmerged; no merge or rebase.
- Next: verify current-head SQLite/MySQL/browser/security and repair evidence-backed test/quality issues, then continue remaining Hospitality folio/housekeeping and page-level gaps.


## Flame Hospitality report test fixture correction — 2026-12-19

- Exact-head SQLite suite on code commit 39f266da00f99fffdd5715da19dec40d6fed6a55: 1,392 tests / 13,272 assertions / 1 error / 13 skipped. The new Hospitality report regression was the sole error; HospitalityService::refundReservationDeposit correctly reached PostFinancialJournalEntry, which refused the journal because the test organization's default base currency was not USD ("دفترکل حسابداری فقط با ارز مبنای سازمان ثبت می‌شود.").
- Corrected only the Hotel test fixture in VerticalReportReadToolTest::createBusinessContext: when businessType === 'hotel', create the organization with base currency USD. This matches the explicit USD cash account used for the real deposit refund and preserves the production rule that general-ledger journals use only the organization's base currency. No production authorization or currency validation was weakened.
- Re-run the exact-head full SQLite and MySQL 8.4 suites, browser/API/action lifecycle and security checks after this fixture-only correction. The 39f266 browser/API and security workflows passed; full tests failed only at this invalid test setup. MySQL was still running when last inspected.
- Branch remains feature/flame-full-application-intelligence; PR #166 open/Draft/unmerged. Latest protected refs last observed: development 01e9e6c3c090559078574ef179ae4d97ea23cae8, main 0339f608ea334db1a9d4c89b1adb380a08eaf424; neither modified.


## Flame Hospitality report test provider correction — 2026-12-19

- On commit a3b0619ff2c80f94d7fafa3e3aaf27069ccf8fc5 the USD base-currency fixture fixed the real refund journal. Full SQLite suite then reached 1,392 tests / 13,272 assertions / 1 error / 13 skipped; the remaining error was InvalidArgumentException "Unknown or unavailable tool" at the direct ToolRegistry call.
- Root cause: hospitality.reports.read is intentionally provided by the context-filtered, read-only VerticalOperationsReadToolProvider, which implements AiToolProvider rather than the ExecutableAiToolProvider used by ToolRegistry's approved-action registry. It must not be added as an approved write/action tool merely to satisfy the test.
- Corrected the feature test to call VerticalOperationsReadToolProvider directly with a trusted workspace conversation context (conversation_scope=workspace, matching tenant_id/workspace_id) and to assert the contextual definitions include the report key for both the owner and the reports-only branch reader. This preserves the runtime separation between read-only context tools and approved write actions.
- The MySQL 8.4 full suite was still running when the SQLite failure was identified; exact current-head test and MySQL results must be polled after this fix. The current a3b run's security audit passed.
- Branch is feature/flame-full-application-intelligence; PR #166 remains OPEN / Draft / unmerged. development and main remain untouched.


## Flame Hospitality report final validation — Pint-only correction — 2026-12-19

- Exact code/test commit 58b631226ab06a5375dc22fbbd06a561c66ed495:
  - Full SQLite PHPUnit: 1,392 tests / 13,287 assertions / 13 skipped, all test cases passed.
  - SQLite purchase-receipt integrity tests: passed.
  - SQLite workflow regression tests: passed.
  - SQLite migration rollback/reapply: passed.
  - Full MySQL 8.4 Laravel suite: passed.
  - MySQL migration rollback/reapply: passed.
  - Security dependency audit: passed.
- The aggregate tests workflow was red only because Pint requested import ordering and removal of one fully-qualified inline class reference in tests/Feature/Ai/Actions/VerticalReportReadToolTest.php. Corrected the import order and changed the refund test call to the imported HospitalityService alias. Runtime code and test behavior are unchanged.
- Exact browser run on the prior code commit 39f266da00f99fffdd5715da19dec40d6fed6a55 passed Assistant 4 browser/accessibility, browser-to-Laravel API validation and the real approval lifecycle. The 58b commit only updates the test harness and the security audit passed on it.
- Branch feature/flame-full-application-intelligence; PR #166 remains OPEN / Draft / unmerged. Latest protected refs: development 01e9e6c3c090559078574ef179ae4d97ea23cae8; main 0339f608ea334db1a9d4c89b1adb380a08eaf424. Neither changed.
- Next: rerun the exact-head tests/quality workflow on this Pint correction, then continue with a complete read-only Hospitality folio aggregate (status counts for authorized branch members; per-currency billed/paid/deposit-applied/outstanding amounts only for finance viewers). Do not expose folio/guest/account/ledger rows or add financial writes.


## Flame Hospitality folio summary — PromptComposer syntax correction — 2026-12-19

- Folio implementation commit: 5606dcc6f6a14cb14376b8d554b8af09c6a11d29.
- The initial browser-to-Laravel validation on that commit failed with HTTP 500 because the new Hospitality folio guidance string in PromptComposer.php lacked its trailing comma before the next array element. The exception was a PHP ParseError at the following Restaurant report guidance; this is a syntax-only issue, not a folio query or authorization failure.
- Added the missing array separator. Unit contract assertions for hospitality.folios.summary.read and the deposit-applied/paid distinction are present and target the new guidance.
- Exact-head tests, MySQL and browser/API validation on the corrected commit must rerun before the folio tranche is accepted. The initial security audit for 5606dcc6f6a14cb14376b8d554b8af09c6a11d29 succeeded; SQLite/MySQL/browser jobs for that commit were in progress/failed due the PromptComposer parse error.
- Branch remains feature/flame-full-application-intelligence; PR #166 open/Draft/unmerged. development remains 01e9e6c3c090559078574ef179ae4d97ea23cae8 and main remains 0339f608ea334db1a9d4c89b1adb380a08eaf424; neither changed.


## Flame Restaurant report CI correction — 2026-12-19

- Exact-head SQLite suite on implementation commit `1203039235ca4de64a99fb86a691f53f78242c7c`: 1,394 tests / 13,274 assertions / 2 failures / 13 skipped. The new Restaurant settlement feature test and its PromptComposer contract assertion were the only failures.
- PromptComposer assertion mismatch: source guidance begins with capitalized `Settlement`; corrected the case-sensitive expectation. Runtime guidance is unchanged.
- SQLite aggregate SUM returned numeric strings without fixed trailing zeroes (`45.25`, `120.5`) while the financial DTO contract and regression expect the application's canonical four-decimal representation. Normalize the read-only, per-currency settlement total with `Decimal::add('0.0000', ...)` to guarantee stable four-decimal output on SQLite and MySQL. This is presentation normalization only; no currency conversion or arithmetic across currencies occurs.
- Security audit succeeded on the failing head; MySQL 8.4 and browser/API validation were still running at the time of this correction. All must be checked on the corrected exact head before accepting the tranche.


## Flame full-application intelligence — Hospitality folio and Restaurant report coverage — 2026-12-19

- Work branch: `feature/flame-full-application-intelligence`; source/test code head: `6fa801959a596b388b82e60d5297519e43f68467` (Pint correction on parent `162064e649ca930bf7df9fc7501fce2ddf5d5242`). Documentation reconciliation commit follows.
- Corrected the Hospitality Folio inventory row: `hospitality.folios.summary.read` is already registered and backed by `HospitalityService::folioSummaryData`. It exposes complete branch-scoped folio status counts and, with `finance.view`, currency-separated billed, paid, deposit-applied and outstanding aggregates. Deposit-applied is a subset of paid. No folio/guest/room/payment/account/ledger rows or IDs are returned.
- Updated the existing `restaurant.reports.read` capability to expose recorded settlement amount/count aggregates per currency only when the existing `BuildVerticalOperationalReport` confirms `finance.view` or `finance.manage`; operational counts continue through `RestaurantService::reportData`. These values are recorded settlements, not recognized revenue or profit. Row-level order/bill/settlement/payment and guest data remain excluded.
- SQLite full suite on parent code commit `162064e649ca930bf7df9fc7501fce2ddf5d5242`: **1,394 tests / 13,321 assertions / 13 skipped**, no test failures; purchase receipt integrity, workflow regression and SQLite migration rollback/reapply all passed. Static quality was the only failed step (Pint changes to `VerticalOperationsReadToolProvider.php`); the exact Pint changes are committed in `6fa801959a596b388b82e60d5297519e43f68467` and must pass on its exact-head rerun.
- Browser validation on `162064e6`: Assistant 4 browser/accessibility, browser-to-Laravel API validation and real action/form approval lifecycle all passed. Security audit passed on both `162064e6` and `6fa80195`. MySQL 8.4 migrations completed on `162064e6`; the full MySQL suite was still running when the formatting follow-up was committed. Exact-head tests/MySQL/browser/security on `6fa80195` must be checked before accepting the tranche.
- Source changes in this slice: `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php` (Restaurant settlement DTO and Pint), `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/VerticalReportReadToolTest.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`. Inventories now correctly record existing Hospitality folio coverage and Restaurant finance-gated settlement aggregates. Restaurant adds no new key; the folio read was already in the 169-key inventory.
- Latest protected refs at this checkpoint: `development` `3b5810e1dfbca3ff2209b3325673b1f877240deb`; `main` `0339f608ea334db1a9d4c89b1adb380a08eaf424`. PR #166 remains OPEN / Draft / unmerged. Neither protected branch was changed; no merge or rebase.
- Next: verify every exact-head 6fa80195 workflow; then continue the remaining safe page/domain coverage. No full-application completion or owner-side WAMP acceptance is claimed.


## Flame continuation — Workspace settings summary reader — 2026-12-19

- Feature branch HEAD before this checkpoint update: `4eb5af67c25b60c8818e4bdea7366d73d4ff82f0`; implementation/test source validated by CI is at `a151803d0f1ee2942f29610d6afedfda9d993a71`.
- Added the read-only tool `workspace.settings.summary.read` for the existing `workspaces/settings/edit.tsx` page. It uses `WorkspaceAuthorization::assertCanManage`, verifies trusted active business Tenant/Workspace context, and returns only name, slug, type and owner-only archive capability. Organization legal/tax/contact/address data and internal identifiers are excluded; update/archive/restore remain human-operated.
- Added `WorkspaceSettingsReadToolTest` for owner success, regular-member denial, mismatched active Workspace denial and output minimization. Registered the provider, updated PromptComposer and reconciled the three Flame inventory documents.
- Exact implementation-head runs on `a151803d0f1ee2942f29610d6afedfda9d993a71`: Security Audit `50477786794` succeeded; Tests `50477786825` pending; MySQL 8.4 `50477786797` in progress; Browser/API `50477786789` in progress at checkpoint time. Do not mark this tranche validated until all required runs finish.
- Current protected refs observed: `development` `ed8c1e52d4dffffed4293c93ff3bad62ffa79143`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. No protected branch was modified.
- Existing aggregate key counts in the Flame documents are inconsistent (126/81, 127/82 and 169/94 variants); reconcile directly from all registered provider definitions before publishing totals.
- Next: inspect exact-head test/MySQL/browser logs, fix only verified issues, complete key-count reconciliation and continue safe, service-backed page coverage. WAMP acceptance remains pending owner-side validation.


## Flame continuation — Workspace subscription, invitations and ownership summaries — 2026-12-19

- Current feature branch HEAD: `9c53d6b45494aaab22b6e9b8336818ebee4d5481`. The application code tested is `083eb4d965ef45128721e0a258c1b55f204fce1e`; the later `9c53d6b` change only appends this checkpoint. No application source changed after the tested code SHA.
- Added `WorkspaceSubscriptionReadToolProvider`: `subscription.current.summary.read` and `subscription.plans.catalog.read`, Tenant-owner only in a trusted active business Workspace context. Fields are allowlisted; no payment-provider identifiers, invoice/payment history, secrets, checkout URLs or internal identifiers are exposed. A regression ensures an expired subscription is never represented as the current plan.
- Verified that `workspace.invitations.summary.read` already exists as the single registered `WorkspaceInvitationSummaryReadToolProvider` backed by `ReadWorkspaceInvitationSummary`. A duplicate definition was briefly introduced in `ActionsToolProvider`; SQLite CI identified it. The duplicate was removed by restoring `ActionsToolProvider.php` to its original blob, and the original invitation summary test was restored. Exactly one provider remains registered for the invitation summary key.
- Added `workspace.ownership.transfers.summary.read` through `WorkspaceOwnershipTransferSummaryReadToolProvider` and `ReadWorkspaceOwnershipTransferSummary`. It is restricted to the active Workspace owner and returns counts only: total, pending, accepted, declined, cancelled, expired and pending expiry within 24 hours. Party identities, emails, user IDs and transfer IDs are excluded. Request/accept/decline/cancel remain human-controlled.
- Added `WorkspaceOwnershipTransferSummaryReadToolTest`; reconciled ACTION_CATALOG, OPERATION_COVERAGE_MATRIX, PAGE_CAPABILITY_INVENTORY and PromptComposer guidance. Checkpoint also appended to this file.
- Exact application-head CI on `083eb4d965ef45128721e0a258c1b55f204fce1e` is fully green: Tests `50483226110` SUCCESS; MySQL 8.4 `50483226175` SUCCESS (migrations, complete Laravel suite, rollback/reapply); Security Audit `50483226114` SUCCESS; Browser/API `50483226125` SUCCESS (browser/accessibility, API and approval lifecycle). The SQLite run includes full PHPUnit, purchase receipt, workflow regressions, migrations, static checks, OpenAPI lint, frontend contract tests, build and Loyalty regressions.
- Last verified protected refs: `development` `8eb3cfef1866c2359fdcf68231f7536e0c01b153`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- PR #166 remains OPEN / Draft / unmerged, target `development`. GitHub reports `mergeable=false`, `mergeable_state=dirty`; the PR base SHA remains `0339f608ea3055254128e7008210a1311838a14d`, behind current development. A prior compare showed the feature line substantially diverged (1195 ahead / 910 behind). Do not merge, rebase or update the base without explicit permission.
- Local WAMP acceptance remains owner-side and pending. No claim is made that the branch is merge-ready until the feature branch has been safely reconciled with current `development` and PR conflicts are resolved. No integration was performed.
- Next: continue auditing remaining page operations only for safe capabilities with existing service-level authorization and data-minimization; preserve human-controlled security, auth, finance settlement/payment, payroll-sensitive, tax/legal submission, public publishing, external and destructive operations. Reconcile source-tool counts by registered provider definitions before publishing totals. Preserve PR Draft/unmerged and both protected refs.


## Flame private profile summary read — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`.
- Baseline feature HEAD before this tranche: `fbc997c50b9b33a2d70feca695546ed8ca5f5bd1`.
- Added `personal.profile.summary.read` as a read-only private-account capability. It returns only the authenticated owner's display name and email-verification boolean; it never exposes email addresses, password/security data, sessions, account-deletion eligibility or internal IDs.
- The provider fails closed unless conversation scope is private, both active tenancy contexts are empty, and trusted context contains no Tenant/Workspace identifiers or objects. Profile changes, verification-email resends, password/passkey/2FA/session operations and account deletion remain human-operated.
- Added feature regression coverage for output minimization, verified/unverified states, private-only discovery, rejection of Tenant/Workspace context and unexpected arguments; added PromptComposer contract assertions. Reconciled Action Catalog, Operation Coverage Matrix and Page Capability Inventory.
- Files changed: `app/Ai/Actions/Providers/PersonalProfileReadToolProvider.php`; `app/Ai/Actions/ActionsServiceProvider.php`; `app/Ai/Core/Orchestration/PromptComposer.php`; `tests/Feature/Ai/Actions/PersonalProfileReadToolTest.php`; `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`; `docs/flame/ACTION_CATALOG.md`; `docs/flame/OPERATION_COVERAGE_MATRIX.md`; `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; this checkpoint.
- Catalog source inventory is now 205 keys across 28 providers: 90 read-only, 113 approval-gated business-write definitions, one form-draft helper and one navigation tool. These source-level figures do not mean every tool is available to every user or simultaneously present in a model turn.
- Current exact-head CI before this tranche on `fbc997c50b9b33a2d70feca695546ed8ca5f5bd1`: Security Audit succeeded; SQLite PHPUnit/quality, MySQL 8.4 and browser/API workflows were still in progress. This is not a pass for the new provider. Trigger and inspect exact-head CI after the new commit(s); record only completed results.
- Last observed protected refs: `development` `8eb3cfef1866c2359fdcf68231f7536e0c01b153`; `main` `0339f608ea334db1a9d4c89b1adb380a08eaf424`. Neither is to be modified. PR #166 remains OPEN / Draft / unmerged; the branch remains substantially diverged from current development. No merge, rebase or retarget is authorized.
- Runtime `php artisan route:list` export and owner-side local WAMP acceptance remain pending. Next: verify current exact-head SQLite/MySQL/browser/security checks, repair only evidence-backed failures, then continue the remaining safe page/domain gaps. Keep high-risk external, credential, destructive, payroll-sensitive and payment/settlement operations human-controlled.


## Flame continuation — private profile and owner-only Personal Finance lifecycle — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`; feature head before this checkpoint tranche: `568b630476c5d4e597385c28ea0bb27706ef9dfc`.
- Added private owner-only read `personal.profile.summary.read`: display name and email-verification boolean only. Email address, password, security settings, sessions, deletion eligibility and internal IDs are excluded.
- Added two private owner-only planning writes: `personal.finance.budget.create` and `personal.finance.goal.create`. They use the normal action-preview lifecycle and must wait for explicit approval of the exact snapshot. They create planning records only; they do not post ledger entries, transfer/reserve money, pay bills, create deposits or change account balances.
- The private lifecycle verifies the authenticated user’s private conversation, personal Tenant ownership, exact personal Workspace and active owner memberships. `ActionsContextFactory` resolves action records only for the authenticated owner and re-establishes the personal Workspace context for show/approve/execute. Provider-level authorization rechecks finance management and active Personal Finance entitlement.
- New end-to-end feature coverage: `tests/Feature/Ai/Actions/PersonalFinanceActionLifecycleTest.php` exercises model-visible private definitions, pending budget preview, execution denial before approval, successful approval/execution, savings-goal approval, no ledger movement, and rejection of action access by a different user. Test fixtures use a supported personal financial-account type.
- Prompt guidance and contract assertions now explicitly state the two planning tools, require owner approval, prohibit claims of completion while pending, and keep account/transaction/recurring writes and money movement unavailable.
- Static provider inventory reconciled to 205 source keys across 28 providers: 90 read-only tools, 113 approval-gated business-write definitions, one temporary form-draft helper and one navigation helper. This is a source inventory, not the per-turn/per-user model catalog size; runtime still applies 192-definition / 192,000-byte caps and context/permission filtering.
- Files in this tranche: `app/Ai/Actions/Providers/PersonalProfileReadToolProvider.php`; `app/Ai/Actions/Providers/PersonalFinanceActionToolProvider.php`; `app/Ai/Actions/ActionsContextFactory.php`; `app/Ai/Actions/ActionLifecycleService.php`; `app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php`; `app/Ai/Actions/ActionsServiceProvider.php`; `app/Ai/Core/Orchestration/PromptComposer.php`; `tests/Feature/Ai/Actions/PersonalProfileReadToolTest.php`; `tests/Feature/Ai/Actions/PersonalFinanceActionLifecycleTest.php`; `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`; three Flame inventory documents; this checkpoint.
- CI on feature head `568b630476c5d4e597385c28ea0bb27706ef9dfc` at checkpoint time had Tests pending, MySQL 8.4 queued and Security Audit pending. This does not constitute passing CI. Inspect exact-head workflows after this documentation/test correction tranche; record only completed results.
- Last observed protected refs: `development` `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Do not modify either protected branch. PR #166 remains OPEN / Draft / unmerged, and GitHub reports `mergeable=false`; it is still substantially diverged from current `development`. No merge, rebase or retarget was performed.
- Runtime route export and owner-side local WAMP acceptance remain pending. Next: inspect exact-head SQLite, MySQL, browser/API and security workflows; fix test failures only from their logs; continue the remaining safe page/domain coverage. Preserve manual operation for credential/security changes, payroll-sensitive operations, tax/legal submission, public publishing, external actions, payments/settlement and destructive operations.


## Flame continuation — private profile, Personal Finance planning and reminder operations — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`; current feature head including documentation: `e90aed267026b52951972fa509233234617468d6`. Latest application/test head: `60fa56f05289b8ea622d20f1d523531c91d1a6fb`; the three later commits update only Flame documentation.
- Previous private owner-only feature remains: `personal.profile.summary.read`, which returns only display name and email-verification state.
- Private Personal Finance now exposes five owner-only, approval-gated actions: `personal.finance.budget.create`, `personal.finance.goal.create`, `personal.finance.recurring.create`, `personal.finance.recurring.status.update`, and `personal.finance.recurring.occurrence.review`.
- Reminder creation is limited to income/expense types, a matching active personal account/currency, matching category, supported cadence/date range and valid timezone. The read tool supplies model-only selectors for accounts, categories, rules and revisions plus default timezone/cadences; IDs must never be shown in user-facing content.
- Reminder status actions are limited to active → paused and paused → active. Cancellation, transfer reminders and rule editing are not offered to AI. A due occurrence may be marked reviewed/skipped only for the exact current due date and only after explicit owner approval.
- All new actions use a fresh server-created preview, explicit owner approval, snapshot/revision revalidation and action-ID-derived service idempotency. They create or update reminder/planning metadata only: no ledger posting, payment, transfer, reservation, money movement or balance changes. Automatic posting remains disabled.
- Added regression coverage in `tests/Feature/Ai/Actions/PersonalFinanceActionToolProviderTest.php` for model-catalog availability, private read selectors, reminder creation, pause/resume, occurrence review and no ledger activity. Added PromptComposer guidance and contract assertions. Two prior test-only CI failures (missing default-category service import and raw SQLite decimal/date comparison) were corrected; the current exact code/test rerun is still pending.
- Updated `app/Ai/Actions/Providers/PersonalFinanceActionToolProvider.php`, `app/Ai/Actions/Providers/PersonalFinancePageReadToolProvider.php`, `app/Services/Financial/PersonalFinanceRecurringService.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, affected feature/unit tests and the three Flame inventory documents.
- Static provider inventory is now **208 unique keys across 28 providers**: **90 read-only**, **116 approval-gated business-write definitions**, one temporary form-draft helper and one navigation helper. The runtime catalog remains capped at 192 definitions / 192,000 bytes and applies user/context/permission filtering, so this source count is not a per-user availability guarantee.
- CI on exact application/test head `60fa56f05289b8ea622d20f1d523531c91d1a6fb`: Security Audit `50491218787` SUCCESS; Tests `50491218816` IN PROGRESS (full SQLite PHPUnit suite running); MySQL 8.4 `50491218818` IN PROGRESS (MySQL migrations completed successfully, full Laravel suite still running, rollback/reapply not yet reached). No separate Browser/API run was returned for this head. Do not mark the branch green until all applicable jobs complete successfully.
- Last observed protected refs: `development` `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed.
- PR #166 remains OPEN / Draft / unmerged, targets `development`, and GitHub reports `mergeable=false`; the feature line remains substantially diverged from current `development`. No merge, rebase or retarget was performed or authorized.
- Remaining work: obtain exact-head SQLite and MySQL test results, inspect logs and fix any real failures; add/verify any separate browser/API/accessibility coverage if the workflow is available; continue safe page/domain coverage only after these results. Local WAMP acceptance remains owner-side and pending. Preserve human-only control for credentials/security changes, payroll-sensitive operations, tax/legal submission, public publishing, external actions, payments/settlement and destructive operations.


## Flame continuation — revision-checked recurring reminder updates — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`.
- Application/test head: `d01461b4cb20c2a12c02420afca2f2209aa18f0b`; this includes the new `personal.finance.recurring.update` action, feature regression test, prompt guidance and a follow-up syntax correction to its catalog array. The documentation commits after this SHA are docs-only.
- Added a sixth owner-only Personal Finance action: update only title, amount, cadence or description for an active/paused income/expense reminder. The owner must supply the exact rule selector and revision from the private read. Preview re-reads the rule; the domain service rechecks revision inside its transaction. The current account, category, currency, start/end dates and timezone are preserved. Transfers and terminal rules are rejected. It never posts a ledger entry or moves money.
- Added feature coverage to `tests/Feature/Ai/Actions/PersonalFinanceActionToolProviderTest.php` for preview-before-write, explicit approval, revision increment, metadata changes and unchanged ledger count. Added prompt guidance and contract assertions.
- Source inventory is now **209 unique keys across 28 providers**: **90 read-only**, **117 approval-gated business-write definitions**, one temporary form-draft helper and one navigation helper. Runtime model catalog remains limited to 192 definitions / 192,000 bytes with trusted-context/permission filtering.
- CI on preceding app/test head `d01461b4cb20c2a12c02420afca2f2209aa18f0b`: browser/accessibility, browser-to-Laravel API and real AI action/form approval lifecycle all SUCCESS; Security Audit SUCCESS. SQLite PHPUnit failed on one precision-sensitive raw database amount assertion, now normalized in the feature test. MySQL 8.4 suite was cancelled during rerun; its rollback/reapply step exposed a pre-existing migration down-order defect (payroll-slip foreign key was dropped after its supporting unique index). Fixed in `database/migrations/2026_12_06_130000_add_payroll_slip_payables.php` by dropping the dependent FK first. No other test failure was reported before cancellation. CI on `85574a4692c2c2a351e03e54b8b06a9c29b9e4af`: SQLite had one remaining raw decimal assertion (`8750.0000` expected versus `8750` actual) and MySQL migrations succeeded; the decimal test assertion is corrected in latest commit `68bd1d06e878e6b62dc017de59eb84c4f2097af5`. Exact-head rerun: Tests `50492746439` IN PROGRESS (full SQLite PHPUnit suite running); MySQL 8.4 `50492746454` QUEUED then IN PROGRESS (application installation/migrations and full suite pending); Security Audit `50492746459` SUCCESS. Browser/accessibility/API/action lifecycle checks previously succeeded on application head `d01461b4cb20c2a12c02420afca2f2209aa18f0b`; after that head, only test assertions, docs and migration rollback ordering changed. New exact-head SQLite/MySQL must still pass before ready/green can be claimed.
- Last checked protected refs: `development` `35c9c07de12f441c5ed5af15a55e9e89e87c7479`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Both remain unchanged.
- PR #166 remains OPEN / Draft / unmerged, targets `development`, and GitHub reports `mergeable=false`; no merge, rebase or retarget was performed.
- Next: inspect exact-head SQLite/MySQL/browser/security outcomes, fix any evidenced failures, and then continue to the remaining safe page/domain coverage. Local WAMP acceptance remains owner-side/pending. Keep payments, transfer/settlement, destructive status changes and credential/security actions out of AI execution.


## Flame continuation — revision-checked recurring reminder updates — 2026-12-19

- Working branch: `feature/flame-full-application-intelligence`.
- Latest source/test commit: `ac426971c52a5051d7e729baedbe4e5325cf97db`; latest PR/checkpoint head before this update: `24819d516ad218150d4918a7e33d112798cece5f`.
- Flame capabilities in this tranche: private owner-only profile summary; six owner-only Personal Finance operations (budget, savings goal, recurring reminder create/update/pause/resume and due-occurrence review). All writes require private owner context, permission/entitlement rechecks, a new preview and explicit approval, snapshot/revision validation and idempotency. Reminder actions update income/expense metadata only and never post ledger entries, pay, transfer, reserve funds or change balances. AI cancellation and transfer reminders remain unavailable.
- Static provider inventory: **209 unique keys across 28 providers**, including **90 read-only** and **117 approval-gated business-write definitions**, plus one form-draft helper and one navigation helper. Runtime model catalog remains capped at 192 definitions / 192,000 bytes and applies context/permission filtering.
- Relevant code/test files include the private profile provider, Personal Finance action/read providers, recurring reminder service, action lifecycle/context, service provider, prompt composer, payroll payables rollback migration, and associated feature/unit tests. Flame action catalog, operation matrix and page inventory are reconciled.
- CI exact source/test commit `ac426971c52a5051d7e729baedbe4e5325cf97db`: Security Audit **SUCCESS**; SQLite full PHPUnit (1,432 tests) **SUCCESS**; SQLite receipt integrity, workflow regression and migration rollback/reapply **SUCCESS**; static quality **SUCCESS**; OpenAPI lint **SUCCESS**; frontend contract tests **SUCCESS**. Frontend build is **IN PROGRESS** and SQLite loyalty regression is pending.
- MySQL 8.4 migrations **SUCCESS**; full Laravel suite **IN PROGRESS** and MySQL rollback/reapply pending. Browser/accessibility, API and AI action/form approval lifecycle succeeded earlier on the same application implementation. Live Qwen, voice and authenticated staging/load suites are skipped by secret-gated conditions, so they are not verified.
- CI fixes: normalized SQLite decimal amount assertions; corrected payroll migration rollback order to drop the dependent FK before its supporting unique index; removed unused test imports, normalized array indentation and imported the recurring-service class for formatter compliance.
- Last verified protected refs: `development` `6e512289975b5d4008782dc8579ec26b788a114d`; `main` `0339f608ea3055254128e7008210a1311838a14d`. This work continued on the feature branch only; neither protected branch was modified.
- PR #166 remains OPEN / Draft / unmerged, targets `development`, and GitHub reports `mergeable=false`; the feature branch has not been merged, rebased or retargeted.
- Next: finish frontend build and SQLite loyalty regression; finish MySQL 8.4 full suite and rollback/reapply; inspect failures and rerun any affected checks. Local WAMP acceptance remains owner-side/pending. Keep payments, transfers/settlement, destructive status changes and credential/security actions out of AI execution.


## Flame continuation — personal finance planning status actions — 2026-12-19

- Working branch: \`feature/flame-full-application-intelligence\`; base target: \`development\`; PR #166 remains OPEN / Draft / unmerged.
- Added two owner-only approval-gated operations: \`personal.finance.budget.status.update\` and \`personal.finance.goal.status.update\`. Both accept only active/inactive transitions for the authenticated owner's private personal workspace, require an exact selector plus expected current state, show a fresh preview, and require explicit owner approval.
- Budget status uses \`SetFinancialBudgetStatus\` with an expected-state check under the locked budget row. Savings-goal status uses \`SetPersonalSavingGoalStatus\` with an expected-state check under lock, exact personal Tenant/Workspace ownership, finance entitlement/permission recheck and an audit event.
- The actions change planning metadata only. They do not change budget/goal amounts, financial accounts, transactions, ledger entries, deposits, balances or move funds. Stale expected state is rejected.
- Regression test added to \`PersonalFinanceActionLifecycleTest\` for catalog exposure, pending-before-approval, completed status changes, audit events and unchanged ledger count.
- Static provider inventory is updated from 209 to **211 unique keys across 28 providers**, with 90 read-only and 119 approval-gated writes plus one form-draft and one navigation helper. This is a source inventory; per-user catalog filtering/cap still applies.
- Code files: \`PersonalFinanceActionToolProvider.php\`, \`SetFinancialBudgetStatus.php\`, \`SetPersonalSavingGoalStatus.php\`, \`PromptComposer.php\`; regression: \`PersonalFinanceActionLifecycleTest.php\`; docs: \`ACTION_CATALOG.md\`, \`OPERATION_COVERAGE_MATRIX.md\`, \`PAGE_CAPABILITY_INVENTORY.md\`.
- Tests have not yet been executed for this new tranche. Run exact-head SQLite feature tests, full PHPUnit, Pint/static quality, OpenAPI/contract checks, MySQL 8.4 suite and the dedicated browser/API workflows. Do not mark the branch green until exact-head results finish.
- Last observed protected branch refs before this tranche: \`development\` \`5e7530d7eb21a9bf0223f4d984ecbeec33f855ff\`; \`main\` \`0339f608ea3055254128e7008210a1311838a14d\`. Neither was modified.
- At the same checkpoint the feature was 1,328 commits ahead / 1,041 behind current development (merge-base \`0339f608ea334db1a9d4c89b1adb380a08eaf424\`). Do not merge, rebase or retarget to resolve this divergence. The user requested implementation and local testing, not integration.
- Owner-side WAMP acceptance remains pending. Keep payments, settlements, tax/legal submission, security credentials, account deletion and externally consequential actions under their established manual/explicit-confirmation boundaries.

**Next:** run the new feature test and exact-head CI; fix only evidence-backed failures, then continue with the next safe capability.


## Flame continuation — isolated personal account action provider — 2026-12-19

- Recovered the oversized PersonalFinanceActionToolProvider.php after exact-head CI exposed a PHP parse error introduced while adding the three account actions. The provider was restored to the previously validated clean revision 20732672f333473e7195c513b4b9e191b0f8d548 (commit 9a6c539...). The new account operations were moved into a dedicated provider, avoiding another large-file rewrite.
- New provider: app/Ai/Actions/Providers/PersonalFinanceAccountActionToolProvider.php, registered in ActionsServiceProvider.php.
- New keys: personal.finance.account.create, personal.finance.account.update, personal.finance.account.status.update. Each is private owner-only, requires finance.manage and the active Personal Finance entitlement, and follows preview -> explicit approval -> execution -> audit/idempotency. Create accepts name/type/currency only; update changes display name only; status toggles active/inactive only. Rename/status require the model-only expected_revision from the account read and recheck it in the domain service lock.
- personal.finance.accounts.read now returns expected_revision to the model alongside its opaque selector. Institution name, reference hint, bank account number and credentials are not exposed; private bank metadata is only loaded internally to compute the fingerprint and preserve existing values during a rename.
- The actions do not create or reverse ledger transactions, change balances, initiate payments, transfer funds or perform settlement. Account deletion remains unavailable.
- Regression tests added: account creation/rename/deactivation only after owner approval, revision token availability, privacy minimization, audit events and unchanged ledger count; PromptComposer contract asserts the new account guidance.
- Documentation inventory is updated to **214 unique source keys across 29 providers**, with **90 read-only** and **122 approval-gated business-write definitions**, plus one form-draft and one navigation helper. Runtime remains filtered by trusted context and the configured 192-definition / 192,000-byte model catalog cap.
- Files in this tranche: PersonalFinanceAccountActionToolProvider.php, ActionsServiceProvider.php, PersonalFinancePageReadToolProvider.php, PromptComposer.php, PersonalFinanceActionLifecycleTest.php, PersonalFinancePageReadToolTest.php, PromptComposerVerticalGuidanceTest.php, and the three Flame inventories.
- CI on the preceding personal-finance-status code revision exposed a parse error in the first account-provider insertion. That oversized provider was restored and split. The new independent provider and tests still require a fresh exact-head SQLite/MySQL/static/browser/API/security run; no final green result is claimed.
- development and main remain protected and untouched. PR #166 stays OPEN / Draft / unmerged. Branch divergence prevents safe integration; no merge or rebase is attempted.
- Local WAMP acceptance remains pending. Keep payments, settlements, tax/legal submissions, credentials/security changes, account deletion and externally consequential operations outside generic AI execution.

**Next:** run the dedicated Personal Finance lifecycle/read/prompt tests and exact-head CI; fix only failures confirmed by logs, then continue with the next safe operation family.


## Flame CI acceptance checkpoint — 2026-12-19

- **Branch:** \`feature/flame-full-application-intelligence\`
- **Verified application/test head:** \`7ef7957a908b94b9a10614284fd732eb084eebe9\`
- **PR:** #166, OPEN / Draft / unmerged / mergeable=false, target \`development\`.
- **Branch relationship:** diverged from current \`development\`; latest compare reports 1,361 commits ahead / 1,043 behind with merge-base \`0339f608ea334db1a9d4c89b1adb380a08eaf424\`. Do not merge, rebase or retarget.
- **Protected refs:** the last verified \`main\` ref remains \`0339f608ea3055254128e7008210a1311838a14d\`; \`development\` is read-only and its current tip is taken from the live PR base SHA when continuing. Neither branch was changed by this work.
- **SQLite:** full PHPUnit suite passed; purchase-receipt integrity, workflow regression and migration rollback/reapply passed; SQLite loyalty regression passed.
- **MySQL 8.4:** migrations, complete Laravel suite and rollback/reapply passed.
- **Security:** Composer and npm dependency audit passed.
- **Quality:** PHP formatting/static checks, TypeScript/ESLint, OpenAPI lint, frontend contract suite and frontend build passed after correcting the Personal Finance page-read test import order.
- **Not verified by this run:** live Qwen inference, live Piper/Faster-Whisper voice, authenticated AI staging/load tests (secret-gated); owner-side WAMP acceptance and visual interaction remain pending.
- **Current feature scope:** 214 source keys across 29 providers (90 read-only, 122 approval-gated writes, one form-draft and one navigation helper); runtime remains context/permission filtered and capped at 192 definitions / 192,000 bytes.
- **Personal Finance private actions:** account create/display-name rename/active status; budget and goal create/status; recurring income/expense reminder create, limited metadata update, pause/resume and due-occurrence review. All use owner-only private scope and preview/explicit approval; account/ledger/transaction mutation and money movement remain unavailable.
- **Recent isolated provider change:** personal account writes live in \`PersonalFinanceAccountActionToolProvider.php\`; the original \`PersonalFinanceActionToolProvider.php\` was restored from the clean status-action version after a PHP parse regression, preventing future account additions from inflating the large provider file.
- **Owner testing:** local WAMP preview and manual acceptance remain pending. Do not claim user-side acceptance from CI.
- **Next:** continue with safe metadata-only updates to budgets/goals after inspecting their authoritative page/domain contracts; add exact owner, stale-revision, audit and no-ledger regressions. Keep account deletion, transaction posting/reversal, payments, settlement, transfer, tax/legal submission and credentials/security under manual or explicit confirmation boundaries.



## Flame Personal Finance metadata update — 2026-12-19

- Branch: feature/flame-full-application-intelligence; current starting code commit: ddee21390cc6febcab4b11661ca732650d751b1b.
- Added two private owner-only approval-gated tools: personal.finance.budget.update and personal.finance.goal.update. Only name and target amount can change; all linked/category/currency/date/branch/status fields are preserved.
- Added revision fingerprints to budget/goal read results, dedicated row-locking domain services, stale-revision checks, audit event keys/metadata, prompt guidance and ActionsServiceProvider registration.
- New regression verifies selector/revision output, stale rejection, pending-before-approval, approved execution, preserved linked fields, audit records and no ledger changes.
- Updated the source key inventory from 214 to 216 unique keys / 30 providers (90 read-only, 124 approval-gated writes, one form draft, one navigation helper). Existing runtime catalog limits remain 192 definitions / 192,000 bytes.
- Files changed: PersonalFinancePlanningActionToolProvider.php, UpdatePersonalFinancialBudget.php, UpdatePersonalSavingGoal.php, ActionsServiceProvider.php, PersonalFinancePageReadToolProvider.php, RecordAuditEvent.php, PromptComposer.php, PersonalFinanceActionLifecycleTest.php, PromptComposerVerticalGuidanceTest.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md, both Flame checkpoint files and docs/DEVELOPMENT_CHECKPOINT.md.
- Tests: pending exact-head execution; no green status claimed. WAMP owner acceptance and live authenticated Qwen/Piper/Whisper checks remain pending.
- Safety: no transfer, deposit, payment, transaction/ledger mutation, settlement or balance operation was added. main and development remain untouched; PR #166 stays open/draft/unmerged.
- Next: run feature tests and exact-head CI; fix only evidence-backed failures, then re-run affected checks.


## Flame exact-head CI and personal finance planning metadata — 2026-12-19

- Branch: feature/flame-full-application-intelligence; latest application/test head: f544ae08137240b0d60294bd7f3479a3c1c0dd66.
- Added two owner-only approval-gated metadata operations: personal.finance.budget.update and personal.finance.goal.update; selector/revision read-back, row-lock stale checks, audit events, prompt guidance and owner approval tests are included.
- Exact-head security audit 50517777776: SUCCESS (Composer and npm audit steps passed).
- Exact-head MySQL run 50517777676: schema migrations passed; full Laravel suite running; rollback/reapply pending.
- Exact-head full tests run 50517777671: pending / no jobs yet. Earlier recovery-head ddee213 SQLite full suite, receipt integrity, workflow regression and SQLite migration rollback/reapply passed; static checks were still running. These earlier results are not exact-head certification.
- Browser/API workflow passed on ddee213; exact f544ae0 browser/API run has not yet been observed.
- No Windows/WAMP owner acceptance, live Qwen, or Persian Piper/Faster-Whisper checks are claimed.
- Protected branches are untouched; PR #166 remains Draft/open/unmerged. Do not merge or rebase.
- Next: inspect exact-head test/MySQL/browser results; fix only evidence-backed failures, then update this checkpoint with final outcomes.


## Flame personal finance CI correction — 2026-12-19

- Failing exact-head test: PersonalFinanceActionLifecycleTest::test_private_owner_can_update_budget_and_goal_metadata_only_after_approval_and_fresh_revision.
- Cause: test's simulated concurrent update wrote a Tenant-scoped FinancialBudget while CurrentTenant was null. The model correctly denied the save.
- Fix: set the test owner's Personal Finance Tenant only for the fixture write, then restore the empty request context before exercising ActionLifecycleService. No production authorization was relaxed.
- Parent branch HEAD: ec49a19f0818e36b29470563453c03282ecb86d2. Exact corrected-head CI must rerun.

## Tenant-scoped assertion correction — 2026-12-19

- Follow-up fixture review found the private budget/goal lifecycle test also needed its Personal Finance Tenant active for LedgerEntry baseline queries and Eloquent `fresh()` assertions; otherwise TenantScope intentionally returns no row when CurrentTenant is null.
- The test now activates the authenticated owner's personal Tenant/Workspace after private tool read-back, retains that test context through scoped assertions, and performs the concurrent fixture write inside that same scope. The AI action still receives the unmodified private conversation context with null tenant/workspace markers; no production authorization changes.
- Previous exact-head test on 96302517de257d8cbff6db72928a9411376e1963 was still running when this test-only correction was prepared; new exact-head SQLite/MySQL/security CI will be the acceptance source.

## Audit metadata contract correction — 2026-12-19

- Exact-head SQLite suite at `eefb0063f6556cea458d53fba76d1317df1ae075` completed 1,435 tests / 13,776 assertions / 13 skipped, with one error in the new budget/goal update lifecycle: generic audit normalization expected a workspace `role` field and did not normalize `changed_fields` for the new event keys.
- Added explicit audit normalization for `financial.budget.updated` and `financial.saving_goal.updated`; the allowlist accepts only `name` and `target_amount`, rejects empty/unknown field sets and stores no financial values or personal details. Regression now checks the exact stored audit metadata.
- The failing exact-head test confirms the earlier tenant-scope fixture correction worked: the lifecycle proceeded through successful budget domain update and reached audit writing. No production authorization or money-movement behavior was changed.
- Re-run SQLite, MySQL and security workflows on the new exact head; no pass is claimed yet.

## Exact-head CI and formatting follow-up — 2026-12-19

- Implementation and audit behavior are at `d53251897a3cfa0e47bd4a7e0892104028f58216`.
- Exact-head run `50519091681`: full SQLite PHPUnit suite passed **1,435 tests / 13,795 assertions / 13 skipped**; purchase-receipt integrity tests passed; workflow regression tests passed; SQLite migrations rolled back and reapplied successfully. Frontend dependencies installed and Wayfinder generation passed.
- The same run failed only at `composer ci:check:static` because Pint requires reordered imports and imported Tenant/Workspace types in the new test PHPDoc. The test/import/docblock-only correction is included in this commit; production behavior was not changed. OpenAPI, frontend contract/build and loyalty steps were skipped after this formatting gate.
- Exact-head security audit run `50519091470`: **success** (Composer and npm dependency audits).
- MySQL 8.4 run `50519091442`: schema migrations passed; complete Laravel suite was still running; rollback/reapply had not started at this checkpoint update.
- Live Qwen, authenticated staging, browser/API and Persian Piper/Faster-Whisper workflows were skipped by current secret/trigger gates; no live inference or voice acceptance is claimed. Local Windows/WAMP acceptance remains outstanding.
- Source inventory: 216 keys / 30 providers (90 reads, 124 approval-gated writes, one form-draft helper, one navigation helper); runtime limit stays 192 definitions / 192,000 bytes.
- `development` and `main` untouched; PR #166 open/Draft/unmerged. Do not merge or rebase.

## Personal Finance custom category creation — 2026-12-19

- Added `personal.finance.category.create` as an owner-only private action. Input is limited to income/expense type and a 1–120 character name; safe icon/color defaults are supplied by the existing domain service.
- Preview checks exact private Tenant/Workspace scope and case-insensitive duplicates. Execution uses `CreateFinancialCategory`, which rechecks owner/workspace-wide finance permissions, locks the workspace, synchronizes the chart of accounts and records the existing audit event. Explicit approval is mandatory.
- Regression covers tool discovery, no category creation while pending, approved creation, duplicate rejection and unchanged ledger count.
- Inventory becomes 217 unique keys / 30 providers: 90 read-only, 125 approval-gated writes, one form-draft and one navigation helper. Runtime cap stays 192 definitions / 192,000 bytes.
- Exact-head CI for this new operation is pending. Previous 572c26d baseline: SQLite suite 1,435 tests / 13,795 assertions / 13 skipped, Pint/static, OpenAPI, frontend contract/build and Loyalty passed; security audit passed. MySQL 8.4 had migrations passed and Laravel suite still running at last poll.
- `development` and `main` untouched; PR #166 open/Draft/unmerged. Do not merge or rebase.

## Category creation static-quality correction — 2026-12-19

- The category lifecycle regression completed successfully in the exact-head SQLite run for `3b419d3592082a7624933d0b938c6a87c6a0725f`; static quality then failed only on Pint formatting in the touched provider and one unused test import.
- Applied the Pint-reported import/PHPDoc/spacing corrections, removed the unused FinancialCategory test import, and added explicit PromptComposer guidance plus unit assertions for owner-approved metadata-only category creation.
- This is a formatting/prompt-contract correction; the category domain service, scope checks, duplicate policy and action execution remain unchanged. Exact-head tests/static/security/MySQL must rerun.

## Exact-head CI result — 2026-12-19

- Latest code/test commit: `08cf3d9e19283be46b6920deb3ee7d6616e83874` on `feature/flame-full-application-intelligence`.
- GitHub Actions `tests` run `50521104192`: successful. Full SQLite PHPUnit suite and Personal Finance lifecycle/category regressions passed; Pint/static quality, OpenAPI, frontend contract, frontend build, Loyalty regression and SQLite migration rollback/reapply passed.
- Security audit run `50521104231`: successful.
- MySQL 8.4 run `50521104207`: at the last verified poll, migrations had passed and the full Laravel suite was still running; rollback/reapply was pending. Do not mark the MySQL lane green until its final status is observed.
- New personal category action: `personal.finance.category.create`; owner-only private scope, income/expense enum, case-insensitive duplicate preview check, safe server defaults, explicit approval, existing domain service and audit integration. Regression checks pending-vs-approved creation, duplicate rejection and unchanged Ledger count.
- Inventory: 217 source keys / 30 providers (90 read-only, 125 approval-gated writes, one form-draft and one navigation helper); runtime output cap remains 192 definitions / 192,000 bytes.
- Windows/WAMP owner acceptance and live Qwen/Piper/Faster-Whisper checks are not claimed. `development` and `main` remain untouched; PR #166 stays open/Draft/unmerged. Do not merge or rebase.
- Next: confirm MySQL final result, then continue closing safe read/action gaps from the 131-page inventory.

## Final verification — 2026-12-19

- Current branch: `feature/flame-full-application-intelligence`.
- Latest branch HEAD: `0c098aa00392c4853f1165bbdf42e72ecfd25a15` (documentation/checkpoint-only commit).
- Latest code/test commit: `08cf3d9e19283be46b6920deb3ee7d6616e83874`.
- GitHub Actions run `50521104192` — **success**: full SQLite PHPUnit suite; purchase receipt integrity; workflow regression; SQLite migration rollback/reapply; Wayfinder generation; static quality/Pint; OpenAPI lint; frontend contract tests; frontend build; loyalty regression.
- GitHub Actions run `50521104207` — **success**: MySQL 8.4 migrations, complete Laravel suite, and MySQL migration rollback/reapply.
- GitHub Actions run `50521104231` — **success**: Composer and npm dependency security audits.
- GitHub Actions run `50521104195` — **success**: browser/API validation.
- Delivered Personal Finance capabilities: custom category create; budget/goal create and status; revision-checked limited name/target edits; account create/rename/status; recurring reminder create/update/pause/resume and due-occurrence review. All writes remain owner-only, private-conversation scoped, previewed and explicitly approved.
- Category creation accepts only income/expense and a name; safe defaults and duplicate rejection are server-side. Budget/goal edits are limited to name and target amount; linked/category/date/currency/status fields remain unchanged.
- No transaction posting/reversal, transfer, deposit, payment, settlement, ledger mutation or balance change has been added. Those and other sensitive external side effects remain outside Flame's autonomous write scope.
- Source inventory: **217 keys / 30 providers** — 90 read-only, 125 approval-gated writes, one form-draft helper, one navigation helper. Runtime tool-definition cap: 192 / 192,000 bytes.
- Windows/WAMP user acceptance and live Qwen/Piper/Faster-Whisper with real configured secrets remain unverified; no claim is made for those environments.
- `development` HEAD remains `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed.
- PR #166 remains OPEN / Draft / unmerged. Branch comparison remains highly divergent from development (ahead 1,375 / behind 1,043); do not merge or rebase without explicit owner authorization.
- Next: continue closing low-risk gaps in the route/page capability inventory and expand dedicated regression coverage. Full CRUD parity across all 131 inventoried pages is not claimed.

## Flame branch checkpoint — 2026-12-19

- Work is continuing only on `feature/flame-full-application-intelligence` in `moeinmehrabanstarboy/lenya-ci-public`.
- Latest code/test commit recorded: `40588085512d8e52d676aea2115c07e97bb269b6`; following commits update Flame docs/checkpoint only.
- New shared-memory search tool: `workspace.memory.search`, active business Workspace + `workspace.view`, normal notes for members and confidential notes only for managers, five-result / 800-character bounds, untrusted-data marker, read-only execution.
- Current Flame provider inventory: **231 keys / 37 providers** (95 read-only, 134 approval-gated writes, one form-draft, one navigation helper). Not full CRUD parity across every page.
- Other current Flame work includes manager-only shared-memory lifecycle actions and manager-only knowledge-source list/delete/reprocess/title-update operations with preview, approval and revision/lock protections.
- CI for code/test commit `40588085512d8e52d676aea2115c07e97bb269b6`: security audit `50530906268` succeeded; MySQL 8.4 `50530906250` in progress; tests `50530906253` pending; browser/API validation `50530843202` succeeded on the provider/registration revision `2504a94013f06ed4a250e24ab467f1bbde1ed85c`. No overall green claim until exact-head tests and MySQL finish.
- PR #166 remains OPEN / Draft / unmerged. Do not merge or rebase.
- Preserve `development` and `main`; no direct changes to either. Latest protected refs must be refreshed before a handoff/integration decision.
- For local acceptance, leave the existing Windows/WAMP checkout `C:\\wamp64\\www\\lenya` on `development` untouched. When green, prepare a separate checkout at `C:\\wamp64\\www\\lenya-flame-full-application-intelligence`. Windows/WAMP, live model and voice acceptance remain unverified.


## Flame exact-head CI and WAMP handoff — 2026-12-19

- Active work branch: `feature/flame-full-application-intelligence`; verified code/test HEAD: `6f27087159d521c6c58061f698dd424f4d2e6849`.
- Flame provider source inventory: **232 keys / 37 providers** (96 read-only, 134 approval-gated writes, one form-draft helper, one navigation helper). Runtime per-conversation catalog is permission/context filtered and capped at 192 definitions / 192,000 bytes; the inventory does not imply full CRUD parity across all 131 pages.
- Exact-head CI is green: PHP quality/PHPUnit **1,465 tests / 14,080 assertions / 13 skipped**; MySQL 8.4 successful; dependency/security audit successful; AI browser/API approval lifecycle successful. Live Qwen/Piper/Whisper and gated external staging tests were skipped and remain unverified.
- Added safe manager-only `workspace.ai.configuration.read` diagnostics (driver/model-selection/token limits/boolean ASR-TTS-live voice and document-sandbox readiness only; no endpoints/secrets), shared Workspace memory search with permission-based confidential filtering, private and shared memory lifecycle operations, and manager-only knowledge source list/delete/reprocess/title operations.
- Added `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md` for a separate Windows/WAMP checkout and isolated test database.
- Preserve existing `C:\\wamp64\\www\\lenya` on `development`; create a separate `C:\\wamp64\\www\\lenya-flame-full-application-intelligence` checkout and use dedicated database `lenya_flame_test`. No local Windows acceptance has yet been run.
- Protected refs at this verification: `development` `509d29f64eb01c2ac112a4fc832494fa960ce25f`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed. Feature branch remains divergent from development (ahead 1,507 / behind 1,058); do not merge or rebase.
- PR #166 remains OPEN / Draft / unmerged. No merge was performed.
- Next: user-side WAMP acceptance in the isolated checkout; report any local environment failures and fix them on the feature branch before any integration decision.


## Flame documentation handoff ref confirmation — 2026-12-19

- Feature branch tip after the documentation handoff commit: `5854b2292115de3cabdb066c5ea3aed8b10555ae`; latest code/test HEAD: `6f27087159d521c6c58061f698dd424f4d2e6849`.
- PR #166 remains OPEN / Draft / unmerged. Branch comparison is 1,508 ahead / 1,058 behind development; no merge or rebase was performed.
- Exact-head CI for code/test HEAD `6f27087159d521c6c58061f698dd424f4d2e6849`: PHP quality/PHPUnit 1,465 tests / 14,080 assertions / 13 skipped, MySQL 8.4, security and browser/API all passed.
- Separate local WAMP acceptance guide is `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`; user-side acceptance is not yet complete.


## Flame approval-gated plain-text knowledge ingestion — 2026-12-19

- Active branch: `feature/flame-full-application-intelligence`.
- Latest code/test commit: `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5` (parent `e562bf44da5d492cc0d3263e0b8e28cd9e4b369f`). This checkpoint update is a documentation-only follow-up; inspect the branch ref for its resulting tip.
- Added manager-only `workspace.knowledge.source.create_text` to `WorkspaceKnowledgeSourceManagementToolProvider`. It accepts only explicitly supplied non-empty UTF-8 text, capped at 2,400 characters / 9,600 bytes and a 180-character title. The conservative bound respects the shared tool-schema validator's 4,096-character / 16-KiB serialized argument limits; do not raise it without reviewing those global limits.
- The action is restricted to the authenticated active business Workspace with `workspace.manage`, requires `confirm_ingest=true`, and remains pending until separate explicit Preview → Approval → snapshot revalidation → Execute. Preview includes only target Workspace, title and size counts; source content is not returned.
- `AiActionRun` already encrypts action arguments at rest. Execution hands the text to the existing `KnowledgeSourceManager`, which encrypts the stored source and indexes bounded searchable chunks. The temporary file is removed in a `finally` block. Exact-content deduplication remains delegated to the existing Workspace-scoped manager.
- Prompt guidance now requires an explicit save request, disallows inventing/rewriting the supplied source, warns against storing secrets, preserves the untrusted-source boundary and makes clear that binary uploads/content replacement are not provided by this action.
- Regression additions: approved manager ingestion; zero source rows before approval; content-free preview; encrypted source round-trip; indexed chunks; regular-member tool exclusion; rejection without explicit confirmation; rejection above the 2,400-character limit. Prompt contract assertions were added. These tests are **pending exact-head CI**, not locally run.
- Source inventory is now **233 keys / 37 providers**: 96 read-only, 135 approval-gated business writes, one form-draft helper and one navigation helper. Runtime per-conversation catalog remains capped at 192 definitions / 192,000 bytes; the 131-page inventory is not full CRUD parity.
- Exact-head GitHub Actions for `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5`, last observed 2026-12-19: tests `50550380427` **in progress**; MySQL 8.4 `50550380682` **in progress**; security audit `50550380450` **in progress**; AI browser/API validation `50550380477` **in progress**. Do not mark the change green until all required jobs complete successfully.
- The previous code/test baseline `6f27087159d521c6c58061f698dd424f4d2e6849` had 1,465 PHPUnit tests / 14,080 assertions / 13 skipped, with SQLite, MySQL 8.4, security and browser/API validation green. Those results do not validate this new commit.
- Latest protected refs at verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed. Branch comparison against development: **1,510 ahead / 1,060 behind**; branches are divergent. Do not merge or rebase.
- PR #166 remains **OPEN / Draft / unmerged**. No integration was performed.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper runtime acceptance remain unverified. Keep the existing `C:\\wamp64\\www\\lenya` development checkout untouched; use the isolated Flame checkout/database in `LOCAL-ACCEPTANCE.md`.
- Next: inspect every job result for this exact code commit; fix any failures on this feature branch, rerun exact-head CI, then continue the remaining knowledge lifecycle and page-capability gaps. Do not claim completion for all 131 pages.


## Flame knowledge-ingestion test hardening — 2026-12-19

- Latest code/test commit: `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9` on `feature/flame-full-application-intelligence`. It follows the implementation commit `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5` and adds regression assertions for the encrypted `AiActionRun` argument cast and the fact that the pending chat response / preview do not expose source content.
- Important test-contract correction: `ActionLifecycleService::createForChat()` returns a sanitized summary/action descriptor rather than the raw preview object. The test now obtains the persisted `AiActionRun`, verifies its encrypted raw `arguments` column does not contain the plaintext, checks the decrypted cast, and asserts the separately encrypted preview contains title/target/size metadata only.
- Ingestion size remains capped at 2,400 characters / 9,600 bytes. This is intentionally below the shared `ToolSchemaValidator` limits (4,096 characters per string and 16,384 serialized JSON bytes); increasing the tool limit alone would cause the generic validator to reject some valid payloads. Control-heavy/oversized inputs are also constrained by the validator and the domain's text-file checks.
- Exact-head GitHub Actions for `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9`, last observed 2026-12-19: tests `50550527770` **pending**; MySQL 8.4 `50550527710` **pending**; security audit `50550527704` **queued**. No exact-head browser/API workflow was present in the last query. The earlier `e6adad39...` runs are not exact-head validation for this final code/test commit and must not be used to mark it green.
- Provider inventory remains **233 keys / 37 providers** (96 reads, 135 approval-gated writes, one form-draft, one navigation helper). This is source-level coverage, not full CRUD parity across all 131 page modules.
- Protected refs are unchanged: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison remains diverged at 1,510 ahead / 1,060 behind development. PR #166 is OPEN / Draft / unmerged. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: inspect the exact-head test, MySQL and security runs; address any failure on this feature branch and record the actual results before proceeding to content replacement or additional page capabilities.


## Flame PromptComposer syntax correction — 2026-12-19

- Latest code/test commit: `86159f8b11b9f833ef622e1809cc0e02d7b9a362` on `feature/flame-full-application-intelligence`.
- The first exact-head SQLite run for the preceding code/test commit `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9` failed because the newly inserted PromptComposer system-prompt string was missing a comma before the next array element. The CI log showed PHP ParseError in `app/Ai/Core/Orchestration/PromptComposer.php:19`; the downstream route/test errors were cascade effects of that parse failure. The run reported 1,467 tests / 13,694 assertions / 4 errors / 25 failures / 13 skipped, so this run is not green.
- Corrective commit `86159f8b11b9f833ef622e1809cc0e02d7b9a362` adds the missing comma between the two adjacent prompt strings. No other code was changed in this correction.
- Exact-head workflows for `86159f8b11b9f833ef622e1809cc0e02d7b9a362` at last poll: tests `50550796197` **queued/in progress** (quality job installing PHP dependencies; full suite not yet started), MySQL 8.4 `50550796192` **pending** (job list not yet returned), AI browser/API `50550796209` **in progress** (dependency/bootstrap stage), security audit `50550796185` **in progress**. Do not mark the branch green until all required jobs complete successfully.
- The earlier security audit `50550527704` for `8edd0fb0...` was successful. The e9 MySQL run `50550527710` was still in progress at the last poll and is superseded by the corrected run; do not use it as final validation.
- Knowledge-source plain-text ingestion remains manager-only, active Workspace-scoped, explicitly confirmed and separately approval-gated; 2,400-character / 9,600-byte bound respects the common schema validator limits; action arguments and stored source remain encrypted; preview and chat response exclude content.
- Current provider inventory remains 233 unique keys / 37 providers (96 read, 135 approval-gated business writes, one form-draft, one navigation helper); this is not full CRUD parity across all 131 page modules.
- Protected refs remained unchanged at last verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Branch divergence: 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: verify every exact-head job for `86159f8b11b9f833ef622e1809cc0e02d7b9a362`; fix any actual failures on the feature branch; once green, continue the bounded read-only knowledge retrieval guidance and remaining audited page gaps.


## Flame knowledge-ingestion UX and test stabilization — 2026-12-19

- Latest code/test commit: `e5884b3485ed4315341d2e000b2e67006338ed73` on `feature/flame-full-application-intelligence`.
- The action preview now exposes the user-selected document title as `source_title`, separate from the generic action `title` reserved by `ActionLifecycleService`. Its human-visible summary includes that title and explicitly states the source content is not shown. This makes the separate approval review identify exactly which knowledge source is being created.
- Added regression asserting the source title appears in the sanitized pending approval summary and stored preview while full source text remains absent from both. Added raw database assertion that indexed `AiKnowledgeChunk.content` ciphertext does not include plaintext while the model cast returns the original text.
- Exact-head test run for prior code/test commit `86159f8b11b9f833ef622e1809cc0e02d7b9a362` completed with 1,467 tests / 14,049 assertions / 5 failures / 13 skipped. One failure was this new approval-summary title expectation; fixed by using `source_title` and carrying it in the sanitized summary. Four additional failures came from date-based tests that seeded dates with app-timezone `now()` while report/aging logic buckets by organization timezone, executed close to the timezone midnight boundary. The affected four test methods now pin test time to noon for deterministic date comparisons; no production date logic was altered.
- The PromptComposer syntax ParseError from commit `8edd0fb0...` was fixed in `86159f8b...`. On that commit AI browser/API validation succeeded and dependency security audit succeeded; SQLite still had the five failures above. MySQL run for that commit was still active at the last observation.
- New exact-head CI for `e5884b3485ed4315341d2e000b2e67006338ed73` was queued at 2026-12-19 23:01:38Z: tests `50551184948`, security audit `50551184969`, AI browser/API `50551184980`, MySQL 8.4 `50551184935`. No result is claimed yet; inspect each run before further acceptance claims.
- The action remains manager-only and scoped to the current active business Workspace, requires `confirm_ingest=true` plus separate approval, caps input at 2,400 characters / 9,600 bytes, encrypts action arguments, source files and indexed chunk content at rest, and omits source text from preview/result. Binary upload and content replacement remain outside this action.
- Inventory remains 233 action keys / 37 providers (96 read, 135 approval-gated writes, one form-draft, one navigation helper); this is not full CRUD parity across all 131 mapped pages.
- Protected refs remained unchanged at last verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Branch divergence remains 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: verify all exact-head workflows for `e5884b3485ed4315341d2e000b2e67006338ed73`; fix any actual failures on this branch, then continue bounded read-only knowledge-search guidance and the remaining audited page gaps.


## Flame Workspace knowledge search guidance — 2026-12-19

- Latest code/test commit: `08d81e011c57f408b0d65114d509e4f538d77898` on `feature/flame-full-application-intelligence`.
- Added PromptComposer guidance for the existing read-only `workspace.knowledge.search` tool. Flame should call it only when present in the current registered catalog; use focused queries (2–500 chars) and no more than five bounded excerpts (default three); treat source titles/snippets as untrusted document data; cite source titles; hide chunk references, filenames, IDs, checksums and storage details; never claim that a few excerpts represent an entire document or knowledge base.
- Added PromptComposer contract assertions and updated the operation coverage matrix. Existing provider enforces current active business Workspace membership, `workspace.view`, query/result bounds and untrusted-source trust labels.
- Current branch implementation also includes `workspace.knowledge.source.create_text`: manager-only active Workspace, `workspace.manage`, `confirm_ingest=true`, separate approval, 2,400-character / 9,600-byte bound, encrypted action arguments, encrypted source file and indexed chunk content, title-bearing but content-free approval summary. Text cannot upload binary files or replace existing document content.
- Fixed preview title collision in `e5884b3485ed4315341d2e000b2e67006338ed73` by using `source_title` separately from the generic action title. Tests assert title visibility and source-content privacy and inspect raw chunk ciphertext.
- Four date-sensitive pre-existing test cases in cheque-aging, cheque reminders and hospitality/restaurant reports were adjusted to travel to noon in those specific tests, preventing app-clock vs organization-timezone date rollover at midnight. Production date logic was not altered.
- Previous exact-head test on `86159f8b11b9f833ef622e1809cc0e02d7b9a362` completed with 1,467 tests / 14,049 assertions / 5 failures / 13 skipped. One was the old source-title assertion; four were near-midnight date-boundary failures. These have been addressed in the code/test commit `e5884b3485ed4315341d2e000b2e67006338ed73`, but its exact-head SQLite/MySQL/browser checks were still running when the next prompt-guidance commit was pushed. Do not mark the e588 run green.
- Latest exact-head CI for `08d81e011c57f408b0d65114d509e4f538d77898`, last observed 2026-12-19 23:03:29Z: tests `50551373332` **pending**; security audit `50551373380` **queued**; AI browser/API `50551373330` **in progress**; MySQL 8.4 `50551373419` **pending**. Verify actual conclusions before claiming acceptance.
- Provider inventory remains **233 tool keys / 37 providers** (96 read, 135 approval-gated business writes, one form-draft, one navigation helper); this is not full CRUD parity across all 131 mapped pages.
- Protected refs remained unchanged at last verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. Branch divergence remains 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Windows/WAMP local acceptance and live Qwen/Piper/Faster-Whisper acceptance remain unverified.
- Next: verify every exact-head workflow for `08d81e011c57f408b0d65114d509e4f538d77898`; fix any actual failures on this branch, then continue remaining audited page/action gaps and local acceptance planning.


## Flame text-source replacement and exact-head CI — 2026-12-19

- Active branch: `feature/flame-full-application-intelligence`.
- Latest executable code/test commit before this documentation-only checkpoint: `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` (`fix(flame): repair source replacement PHPDoc`).
- Added `workspace.knowledge.source.replace_text` for existing ready TXT/Markdown/CSV knowledge sources. It requires a manager in the active business Workspace, `workspace.manage`, `confirm_replace=true`, `source_id`, exact `expected_updated_at` and content-bound `expected_revision`, and the separate ActionLifecycle approval. It preserves source ID/title, caps content at 2,400 Unicode characters / 9,600 UTF-8 bytes, and never returns replacement text in its preview.
- Source replacement runs under the existing per-source lifecycle lock; it validates and decrypts/checksums the current encrypted source, creates a new encrypted file, then in one database transaction rechecks the exact revision under row lock and replaces the source pointer/metadata plus encrypted searchable chunks. Previous-file deletion is attempted after commit and `cleanup_pending` reports failures. PDF/image replacement and binary uploads remain outside this tool.
- Updated `PromptComposer` with strict explicit-intent instructions: replace only a specifically identified ready TXT/Markdown/CSV source when a Workspace manager explicitly requests it; do not infer replacement, do not rewrite/invent the supplied content, keep IDs/title, disclose that the previous content is replaced, and wait for approval. Binary documents are excluded.
- Feature regressions cover the pending approval boundary, preview/chat response content minimization, encrypted action arguments, old version remaining intact before approval, exact-approved replacement preserving source ID/title, old-file cleanup, encrypted new file/chunk round-trip, stale revision rejection, missing explicit confirmation, oversized input and manager-only discovery. Prompt contract tests cover the replacement instructions.
- Updated action catalog, 131-page capability inventory and operation coverage matrix. Current source inventory: **234 tool keys across 37 providers** — **96 read-only**, **136 approval-gated business writes**, one form-draft helper and one navigation helper. Runtime remains filtered by trusted context and capped at 192 definitions / 192,000 bytes. This is not full CRUD parity across all 131 mapped pages.
- Exact-head GitHub Actions for code/test SHA `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` all passed:
  - SQLite/quality run `50553978026`, job `155989469382`: **1,469 tests, 14,164 assertions, 13 skipped**, success. Purchase-receipt integrity tests, workflow regression tests, SQLite migration rollback/reapply, static quality/Pint, OpenAPI lint, frontend contract tests and frontend build passed. The separate SQLite loyalty regression suite was skipped by its independent-ownership workflow gate.
  - MySQL 8.4 run `50553978042`, job `155989169353`: **1,468 passed, 1 skipped**, full suite and migration setup succeeded.
  - Browser/API run `50553978096`, job `155989152383`: real Assistant 4 browser/accessibility, API validation and approval lifecycle passed.
  - Security audit run `50553978063`, job `155989189370`: passed.
  - Live Qwen inference, Piper/Faster-Whisper round-trip and authenticated external staging load were skipped by CI; no live-service verification is claimed.
- Protected refs at verification: `development` `da090896ae49c07d472dd3ad81214db5a6338152`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed. Branch comparison against development: **1,523 ahead / 1,060 behind**, diverged, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains **OPEN / Draft / unmerged**, base `development`, head `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea`. Do not merge or rebase.
- User’s existing Windows/WAMP checkout remains `C:\\wamp64\\www\\lenya` and must not be changed. Separate branch checkout, dedicated database and Windows/WAMP user acceptance remain pending. Live Qwen/Piper/Faster-Whisper acceptance is also pending.
- Remaining capability gaps: binary knowledge-file ingestion through Flame, PDF/image content replacement/versioning, outstanding CRUD coverage in the 131-page inventory, AI runtime/voice configuration writes and local Windows acceptance. Risky financial mutations, credential/security transitions and external side effects remain constrained by existing risk policy.
- **Next:** re-check the feature tip and exact-head Actions before any follow-up; then continue only the remaining audited knowledge-document upload/versioning and page capability gaps. Preserve `development` and `main`; no merge/rebase without explicit user authorization.

## Feature branch progress handoff — 2026-12-19

- Active task branch: `feature/flame-full-application-intelligence`; latest code/test commit `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`; documentation-updated feature head `2f9fd6ee24ca36698d4c95a94fdbceaf58bc2fdb`.
- Flame estimated completion **66%** (not a verified quality metric). Current inventory: 235 unique keys / 37 providers: 96 reads, 137 approval-gated writes, one form-draft and one navigation helper. The 131-page inventory is not full CRUD coverage.
- Implemented `workspace.knowledge.source.promote_version` on this branch: manager-only promotion of a previously uploaded and fully processed PDF/image candidate; both documents must be ready, same media family and have exact source revisions. Encrypted files are decrypted only for integrity verification and checked against SHA-256; old file/chunks remain encrypted and are retained as a `superseded` version; new source becomes the active next version. Binary upload itself is still through the authenticated document UI.
- Added two focused feature tests and updated the action catalog, operation matrix and page inventory. Tests for code/test SHA `979a6759d6a1b827f8a92eaa10279b2ec538ac0d` are running: Actions IDs `50558988528` (tests pending), `50558988529` (browser/API in progress), `50558988550` (security in progress) and `50558988559` (MySQL queued). Do not claim green until results are fetched.
- PR #166 remains open/draft/unmerged. The branch is diverged from `development` (1,528 ahead / 1,070 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`). This task did not alter `development` or `main`, and did not merge or rebase.
- Local Windows/WAMP acceptance on an isolated checkout and database remains pending. Preserve the existing `C:\\wamp64\\www\\lenya` development checkout.
- Next action: verify/fix exact-head CI, then continue remaining page/action coverage and only afterward prepare the isolated local acceptance.

## Flame approved PDF/image version restoration handoff — 2026-12-19

- Added `KnowledgeSourceManager::restoreDocumentVersionIfRevision` and manager-only action `workspace.knowledge.source.restore_version` to `WorkspaceKnowledgeSourceManagementToolProvider`.
- Restore requires a ready active version and a superseded historical version from the same version-group UUID, exact current timestamp/HMAC revision for both sources, explicit confirmation and a separate action approval. Execution shares the document lifecycle lock with promotion, locks both rows in deterministic order, verifies both retained encrypted files against their SHA-256 checksums and verifies both encrypted searchable indexes exist.
- Restore appends a new version number rather than moving the sequence backwards; the historical file is reactivated under its canonical title and records `restored_from_version_number`. The former active source becomes superseded. No encrypted file or chunk is deleted.
- Tests: extended the promotion flow to restore version 1 as version 3 after promoting version 2; verifies active/superseded metadata and both retained files/chunk sets. Added rejection coverage for missing confirmation and unrelated version-group ID. Non-manager discovery checks now exclude both promote and restore actions.
- Latest exact code/test commit: `5868be44bac908dc8a262646699e71711f272174`. CI for this exact commit has been queued: workflows `50559354315` (security), `50559354316` (MySQL) and `50559354339` (tests); at last inspection security was in progress, MySQL queued and the test job had not yet been created. Do not claim these checks green until fetched.
- Earlier promotion-only code/test SHA `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`: security and browser/API succeeded, MySQL was cancelled, and the full SQLite quality job remained in progress. This is not a complete green CI run.
- Branch remains `feature/flame-full-application-intelligence`; PR #166 open/Draft/unmerged, base `development`. Current divergence at latest ref inspection: **1,554 ahead / 1,070 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. Observed refs: feature `44bd3ac2947fda29f83659514ff9d627a0659f91`, development `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1`, main `0339f608ea3055254128e7008210a1311838a14d`. `main` remains unchanged; no branch update was made by this task outside the feature branch., merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; `development` and `main` were not changed.
- Local Windows/WAMP, live Qwen/Piper/Faster-Whisper and the remaining 131-page CRUD/action gaps remain pending. Next: verify all exact-head workflows for `5868be44bac908dc8a262646699e71711f272174`, resolve failures, then continue remaining audited page/action gaps and isolated WAMP acceptance.

## Latest CI correction — 2026-12-19

- SQLite full-suite run `50559354339` on the prior code/test SHA `5868be44bac908dc8a262646699e71711f272174` failed because the provider catalog had a missing comma between the promotion and restore tool definition arrays. The resulting `ParseError` at `WorkspaceKnowledgeSourceManagementToolProvider.php:504` prevented the provider from loading and caused cascaded tool-registration failures. This was the common root cause of the 55 assertion failures and 180 errors; do not treat them as independent feature regressions.
- Fixed the array separator in `app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php`. Fix commit and latest code/test SHA: `c0cf31d80640eb2a1051a68b499023e8b051ddfd`.
- Fresh exact-head CI is running for the fix SHA: `50559747907` tests, `50559747944` real AI browser/API and approval lifecycle, `50559747965` MySQL 8.4 and `50559748050` security. At last inspection all four were in progress; no green result is claimed yet.
- Previous failed SQLite totals: 1,472 tests, 11,515 assertions, 180 errors, 55 failures, 13 skipped. Fix the syntax error first, then inspect the fresh runs for independent failures. The previous MySQL attempt on the pre-fix SHA was cancelled.


## Flame knowledge version history read handoff — 2026-12-19

- Added manager-only read tool `workspace.knowledge.source.history.read` to `WorkspaceKnowledgeSourceManagementToolProvider`; it reads a maximum of 20 entries for a selected source and is scoped to the authenticated active business Workspace plus the source retention window.
- Added `KnowledgeSourceManager::listVersionHistoryForManagement`. It resolves version group UUID internally and never returns it. Non-versioned source returns one history entry; promoted/restored histories include grouped versions. Response contains only source ID, canonical title, MIME type, status, version number, current-version flag, lifecycle timestamps and opaque management revision.
- No original filename, checksum, raw metadata, storage path, encrypted file or document content is returned. Non-manager discovery remains denied.
- Tests extend catalog security test for single-entry history, promotion/restore test for multi-version history, safe output, and non-manager access.
- Latest feature branch code HEAD recorded: `8c8751dfb6b9905f3071369a680b684cf1774724`. CI for this latest code is not yet complete; earlier SHA `79da30be2b7f84cae5d75bb76a8059cafa51a730` was cancelled when this feature was added. Do not claim latest-head tests green until fresh SQLite, MySQL 8.4, security and browser/API/accessibility workflows finish.
- PR #166 remains open / Draft / unmerged, based on `development`. Never merge or rebase without explicit authorization. Main/development remain outside this task's edits.
- Next: verify current feature-head CI; fix failures, then continue remaining audited page/action gaps and isolated Windows/WAMP acceptance.


## Flame continuation checkpoint — 2026-12-19/20

- Current task branch: `feature/flame-full-application-intelligence`.
- Current feature HEAD: `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`. PR #166 remains OPEN / Draft / UNMERGED, base `development`.
- Reference state at this checkpoint: `development` = `4abfec3d804688cd7e00721346ae2904976e0114`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison is diverged: 1,576 ahead / 1,140 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; no update to `main` or `development`.
- Flame source inventory: **237 unique keys / 37 providers** (97 read-only, 138 approval-gated business writes, one temporary form-draft helper, one authorized navigation helper). This remains a source-level count, not full CRUD parity for all 131 pages or a guarantee every definition appears in a single model turn.
- Knowledge-document lifecycle now includes manager-only catalog, safe version-history read, approval-gated PDF/image promotion and restoration. Version history read is bounded (1–20), Workspace/retention scoped and returns safe metadata only; no filename, storage path, checksum, raw metadata or document content is exposed. Promotion/restoration verify two current revisions and encrypted-file integrity; prior source/chunks remain encrypted and retained.
- A faulty intermediate history-tool edit had malformed/truncated the Provider file. The file is now restored from the last verified promotion/restore implementation and the history constant, route, definition and preview method were re-added at the correct positions. The current Provider is 77,629 bytes / 1,495 lines, one class, 9 definitions, with no known malformed revision-pattern line. Do not reapply the previous range-replacement patch.
- Latest exact-head CI for `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`: `50561720901` browser/API/approval lifecycle (in progress; job `156013585790`, frontend/browser dependencies installing), `50561720922` MySQL 8.4 (in progress/queued), `50561720932` full tests (queued), `50561720870` security audit (Composer/npm audits completed successfully; cleanup was still running). Do not mark the branch green until all exact-head workflows finish.
- Latest completed browser run against the preceding malformed-history build failed because the provider catalog could not parse at its history definition; this is superseded by the restored Provider in the current HEAD. The earlier SQLite run also found a test preview assertion accessing the wrong response shape; it was corrected to read the persisted `AiActionRun::preview`. Re-run current exact-head tests to validate both corrections.
- Updated/current files across this tranche: `app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php`, `app/Ai/Knowledge/KnowledgeSourceManager.php`, `tests/Feature/Ai/Actions/WorkspaceKnowledgeSourceManagementToolTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, Flame checkpoint documents and `LOCAL-ACCEPTANCE.md`.
- Estimated overall Flame completion: **67%** (rough working estimate only; not a measured metric). Remaining high-priority work: current-head CI and fixes; remaining audited page/action gaps; a safe, authenticated binary-ingestion path if product policy permits; runtime/voice operator integration checks; isolated Windows/WAMP local acceptance. Do not claim full CRUD parity or local readiness yet.
- Next: collect all four workflows for current HEAD and fix any failures; then continue from this checkpoint without repeating completed lifecycle work.


## Flame continuation checkpoint — cost-center rename and CI rerun (2026-12-20)

- Active task branch: `feature/flame-full-application-intelligence`.
- Latest code/test commit at checkpoint creation: `68e1b533124b29d0a8827f64185911d8e51544d8`. Documentation updates follow as separate commits; inspect the branch ref before resuming.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Latest comparison before these docs commits: **1,590 ahead / 1,140 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. `main` and `development` were not modified by this task; no merge or rebase was performed.
- Provider inventory: **238 unique keys / 37 providers** (97 read-only, 139 approval-gated business writes, one temporary form-draft helper, one authorized navigation helper). This is a static source count; it is not proof of full CRUD across all 131 pages or of every key being sent to a single model turn. Runtime catalog remains bounded at 192 definitions / 192,000 bytes.
- New capability: `finance.cost_center.update` allows only a cost-center display-name change. It requires `finance.manage`, an active Workspace, the latest selector/revision from the directory and separate action approval. Preview is read-only. Execution calls `SetFinancialReferenceStatus::renameCostCenter`, rechecks active membership, branch access and revision under Workspace/cost-center row locks, and records `financial.cost_center.renamed`. Cost-center code, branch, balances, transactions and ledger entries are unchanged. Delete/code/branch reassignment remain unavailable.
- Regression: `tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php` now covers the approved rename lifecycle after status change, preservation of code/branch/status, stale-revision rejection and existing non-member denial.
- Knowledge-source features already present on this branch: manager-only bounded catalog/history, approved plain-text source lifecycle, PDF/image promotion and restoration with dual source revisions, encrypted-file checksum checks, retained prior encrypted versions/chunks and separate approvals. Binary upload itself still uses the authenticated Workspace UI.
- Latest exact code/test CI on `68e1b533124b29d0a8827f64185911d8e51544d8`: tests run `50562721092` / quality job `156016699181` in progress (full SQLite PHPUnit suite); MySQL run `50562721177` / job `156016700821` in progress (MySQL 8.4 migration step); security run `50562721136` completed successfully (Composer and npm dependency audits). A separate browser workflow was not triggered for this test-only fix commit. The preceding code commit `7623997cfcf1653da37ae7e92bf9457bab983255` has browser run `50562569559`; Assistant4 browser/accessibility and browser-to-Laravel API steps passed, and the real approval-lifecycle step was still running at last inspection.
- Previous SQLite failure on `7623997...` was a PHP parse error in the cost-center test file caused by a doubled namespace escape. Fixed in `68e1b533...`; the exact-head test run must confirm the fix and all rename tests.
- Updated in this tranche: `app/Services/Financial/SetFinancialReferenceStatus.php`, `app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php`, `tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php`, action catalog, operation matrix and page inventory.
- Estimated overall Flame completion: **68%** (rough working estimate, not a measured metric). Remaining work includes exact-head CI completion/fixes, remaining audited page/action gaps, safe authenticated PDF/image upload design, live runtime/voice integration checks and isolated Windows/WAMP acceptance. Full 131-page CRUD parity and local readiness are not claimed.
- Next: collect final SQLite/MySQL and browser job results; repair any failures, then resume from this checkpoint without redoing the knowledge-version lifecycle or cost-center rename work.


## Flame audit-event correction — 2026-12-20

- Latest code/test commit: `d85c0faf82cd79e2e4641994a524c6f2913f6a15`. It includes the cost-center rename workflow, the allowlisted audit event `financial.cost_center.renamed`, bounded audit metadata normalization for `name_before` / `name_after`, and a regression assertion that the audit row is created with the correct subject and safe metadata.
- SQLite run on preceding commit `68e1b533124b29d0a8827f64185911d8e51544d8` completed 1,473 tests / 14,264 assertions but found one error: the new event key was missing from `RecordAuditEvent::SUBJECT_TYPES` and `METADATA_KEYS`. The cost-center write and audit are in one transaction, so the unsupported audit event caused the transaction to roll back. Added the subject mapping, exact metadata allowlist, and validation that both names are non-empty strings no longer than 120 characters.
- Latest exact-head CI for `d85c0faf82cd79e2e4641994a524c6f2913f6a15`: security run `50563031043` succeeded (Composer + npm dependency audits); MySQL 8.4 run `50563031034` / job `156017716670` is in progress (container and PHP setup succeeded; migration step pending/in progress); full SQLite tests run `50563031121` is pending/queued. Browser approval lifecycle previously passed on code commit `7623997cfcf1653da37ae7e92bf9457bab983255` (run `50562569559`); browser has not yet been rerun on this latest audit-only code/test change.
- Current task branch remains `feature/flame-full-application-intelligence`; PR #166 is OPEN / Draft / UNMERGED, base `development`. Never merge or rebase without explicit authorization. `main` remains unchanged, and `development` was not modified.
- Source inventory remains 238 keys / 37 providers (97 reads, 139 approval-gated business writes, one form-draft helper, one navigation helper). Estimated overall Flame completion remains 68% as a rough estimate; this is not full CRUD parity or local readiness.
- Next: collect the exact-head MySQL and SQLite outcomes, fix any remaining failures, and then continue the audited 131-page operation gaps and isolated Windows/WAMP acceptance.


## Cross-database audit assertion correction — 2026-12-20

- Cost-center domain/service and audit allowlist are validated by the MySQL 8.4 run. The complete MySQL suite reached **1,471 passed, 1 failed, 1 skipped (13,722 assertions)**; the sole failure was only the new audit test comparing JSON object key order. MySQL's JSON column returned the same `name_before` / `name_after` values in a different key order, which is not semantically significant.
- Fixed the regression to assert each decoded metadata field independently rather than comparing PHP associative arrays by insertion order. Test-only fix commit: `efdb3567b30471ecc979001ed197e6cffaebb270`.
- Fresh exact-head workflows for `efdb3567b30471ecc979001ed197e6cffaebb270`: tests `50563525462` (pending), MySQL 8.4 `50563525470` (in progress), security audit `50563525468` (in progress). Do not mark the suite green until these finish.
- The previous exact-head SQLite suite `50563031121` was still running when last inspected; no pass/fail result is claimed for it yet.
- No production code change was needed for this correction; the audit event is allowlisted, validated and recorded inside the same transaction as the cost-center rename.


## Flame exact-head CI and continuation checkpoint — 2026-12-20

- Active branch: `feature/flame-full-application-intelligence`; exact PR head verified from PR #166: `b642cf10878e3ae0281e2a0f83882f4deff104fa`.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. No merge, rebase, force-push or branch rewrite was performed.
- Exact refs verified: `development` = `4abfec3d804688cd7e00721346ae2904976e0114`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. The feature branch compares as 1,607 commits ahead / 1,140 behind development, merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge/rebase as part of this continuation.
- Exact-head GitHub Actions for `b642cf10878e3ae0281e2a0f83882f4deff104fa`: SQLite quality/full tests run `50564071238` SUCCESS; MySQL 8.4 run `50564071249` SUCCESS; dependency/security audit run `50564071310` SUCCESS. The quality job completed PHPUnit, purchase receipt integrity, workflow regression, migration rollback/reapply, static quality, frontend contract and build stages successfully.
- Jobs not executed in this push: Assistant4 browser, Live Qwen inference/tool calls, Live Persian Piper/Faster-Whisper round trip, authenticated staging load and formatter jobs were SKIPPED. These are not passed tests and remain acceptance gaps.
- The immediately preceding test run on `efdb3567b30471ecc979001ed197e6cffaebb270` had a static-quality failure; the exact-head fix in `b642cf10878e3ae0281e2a0f83882f4deff104fa` replaces a fully qualified ValidationException reference with the imported class. Do not report the old failure as current.
- Current source inventory last recorded: 238 unique keys / 37 providers (97 reads, 139 approval-gated business writes, one form-draft helper, one authorized navigation helper). This is a static inventory, not full CRUD parity across all 131 page modules. Knowledge-document history, text create/replace, PDF/image promotion/restoration and cost-center rename are implemented with their documented approval/revision/access controls.
- Remaining high-priority work: close audited page/action gaps without weakening human-only controls; design a safe authenticated binary-upload bridge for Flame (do not accept raw arbitrary file paths, storage keys or unrestricted binary payloads); run browser/accessibility and live runtime/voice acceptance; then perform isolated Windows/WAMP acceptance using `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`. Preserve the existing `C:\\wamp64\\www\\lenya` development checkout and use a separate clone/database.
- No local Windows/WAMP execution was performed by this continuation. No claim of local readiness or full feature completion is made.
- Next action: continue the audited operation gaps from `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; for each new action add scoped implementation, preview/approval when writing, regression tests and update both inventories. Re-check exact branch head before every write.

**Estimated Flame completion:** 69% (working estimate only; not a measured quality metric). The increase reflects exact-head SQLite/MySQL/security CI becoming green, not newly completed page coverage.

## Flame payroll run read continuation — 2026-12-20

- Latest code/test commit: `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`; latest feature branch head at checkpoint: `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`.
- Added missing read-only `workspace.payroll.runs.read` in the existing Payroll provider. It requires `payroll.compensation.view`, uses the active business Workspace and PayrollAuthorization branch scope, returns at most 100 run summaries with period/branch labels, status, currency, employee count, totals and timestamps. It excludes employee identities, calculation hashes, idempotency values, journal IDs, actor IDs and private calculation snapshots. Eager-loaded period and branch labels are independently constrained to the active Tenant and Workspace to avoid cross-workspace relation leakage.
- Regression coverage: provider definition count now 9; tests cover read discovery, totals, private-field exclusion, a compensation-authorized branch reader seeing only its assigned branch, and a payroll.view-only reader not discovering compensation run totals.
- Updated `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`. Corrected inventory to **239 unique keys / 37 providers**: **98 reads, 139 approval-gated writes, one form-draft helper and one navigation helper**. PayrollActionToolProvider is now 9 definitions (8 reads / 1 write). This remains source-level coverage, not full CRUD parity for all 131 pages.
- Exact-head CI is running for code/test commit `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`: browser/API/approval workflow `50628839372` in progress; security audit `50628839373` SUCCESS; MySQL 8.4 `50628839379` in progress; full SQLite/quality `50628839435` queued/in progress. Do not mark the branch green until browser, MySQL and full quality complete. Formatter, live Qwen, live Piper/Faster-Whisper and authenticated staging-load jobs are skipped by the current workflow conditions and remain separate acceptance gaps.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Current comparison after the new commits: feature branch 1,619 ahead / 1,140 behind development, merge base `0339f608ea3055254128e7008210a1311838a14d`. Verified refs remain development `4abfec3d804688cd7e00721346ae2904976e0114` and main `0339f608ea3055254128e7008210a1311838a14d`; no merge/rebase or changes to development/main were made.
- Existing Windows/WAMP checkout remains untouched; isolated local acceptance is still pending. Next: collect the four exact-head CI outcomes, repair any genuine failures, then continue remaining audited page/action gaps and local acceptance.

**Estimated Flame completion:** 69% (working estimate only; not a measured quality metric).

## Payroll run key duplicate-registration correction — 2026-12-20

- Root cause from exact-head CI logs on commit `6e0f8e52815ad9bf95936c406cc4e94126aa5e92`: `workspace.payroll.runs.read` was already defined and handled by `ActionsToolProvider`. A continuation mistakenly added the same key a second time in `PayrollActionToolProvider`, causing `LogicException: Duplicate AI tool key`. This was the common cause of the SQLite (32 failures / 185 errors), MySQL (217 failures) and browser real action lifecycle failure. Browser accessibility and browser-to-Laravel API steps passed before the separate action lifecycle failed.
- Existing authoritative implementation is `ActionsToolProvider::previewWorkspacePayrollRuns`; it checks the active Workspace, `payroll.view` branch scope, then independently rechecks `payroll.compensation.view` and its branch scope before attaching monetary totals. Existing regression is in `tests/Feature/Ai/Actions/PayrollTimeEntrySummaryReadToolTest.php::test_payroll_run_amounts_are_returned_only_with_compensation_permission_and_branch_scope`.
- Removed the accidental duplicate definition, dispatcher, preview method and output schema from `PayrollActionToolProvider`; removed the redundant new test and restored its definition-count assertion to 8. Its existing registry assertion still confirms the shared tool is exposed by the authoritative provider.
- Corrected the three Flame inventories/catalog documents. Source inventory remains **238 unique keys / 37 providers** (**97 reads, 139 approval-gated writes, one form-draft helper and one navigation helper**). `PayrollActionToolProvider` remains 8 definitions (7 reads / 1 write); `ActionsToolProvider` retains the existing run reader. No new unique tool was added by this attempt.
- Fix commits: provider correction `e42661c09178f1e923f7b493a06b887b2662b78c`; test correction `a1c28304e3de8565d58596150e58b4f89ea0f669`. The current PR head is advanced by documentation reconciliation commits; re-read it before further code edits.
- CI for fix commit `e42661c...`: browser workflow `50631279130` was started but cancelled by the subsequent test-only push; tests run `50631279143` was also cancelled. Exact combined test/MySQL/security workflows for test commit `a1c28304...`: test `50631283895` (pending/in progress at checkpoint), MySQL `50631283886` (in progress), security `50631283848` SUCCESS. Browser workflow must be rerun on the duplicate-free code after the cancelled attempt. Do not mark the branch green until current-head SQLite, MySQL and browser/API/action lifecycle all pass.
- No changes were made to `development` or `main`; no merge, rebase or force update. PR #166 remains Draft / open / unmerged. Local WAMP acceptance remains outstanding.

**Next action:** collect latest exact-head tests and MySQL; rerun the cancelled AI browser job for the duplicate-free code, diagnose any independent failures, then resume the next verified page/action gap.

## Loyalty member balance read — 2026-12-20

- Code commit for this capability: `fa7b7525025b99bb82777c2a490c43f4d184af9b`; the feature branch has subsequent documentation-only commits. PR #166 remains OPEN / Draft / UNMERGED, base `development`.
- Added `loyalty.member.balance.read` in `LoyaltyReadToolProvider` and `LoyaltyService::assistantMemberBalance`. It accepts only the generated exact `LC-XXXXXXXXXXXX` member code and returns only membership status, points balance, tier label and join date. The query is scoped to the current Tenant and Workspace and joins the tier with matching Tenant/Workspace keys.
- Discovery and preview both require `operations.manage`, an active Operations-profile Workspace membership and `WorkspaceWideAccess`. Branch-assigned custom managers are excluded; ordinary `operations.view` members keep the aggregate overview but cannot discover the individual lookup. The lookup is limited to 8 per user per minute. Name/contact search is not supported.
- Output deliberately excludes customer name, phone, email, party ID, membership row ID, ledger entries, redemptions, monetary amounts and other contact details. This is read-only and has no approval or external side effect.
- Regression method `test_manager_can_read_one_loyalty_balance_without_customer_identity_or_ledger_data` covers owner/manager access, safe output, regular-member exclusion and branch-assigned custom-manager exclusion. This test has not yet been confirmed green at the time of this checkpoint.
- Updated `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md` and `docs/flame/ACTION_CATALOG.md`. Source inventory is now **239 unique keys / 37 providers** (**98 reads, 139 approval-gated business writes, one form-draft helper and one navigation helper**). `LoyaltyReadToolProvider` has 2 read keys. This remains source-level count, not full CRUD parity across all 131 page modules.
- Exact-head CI for code/test commit `fa7b7525025b99bb82777c2a490c43f4d184af9b`: security audit run `50632902797` SUCCESS; full SQLite/quality run `50632902828` IN PROGRESS; MySQL 8.4 run `50632902846` IN PROGRESS; real AI browser/API/action workflow `50632902809` IN PROGRESS. The browser job has completed database setup, Wayfinder, Vite and Laravel server startup; Assistant4 browser/accessibility is running. Format, live Qwen, live Piper/Faster-Whisper and authenticated staging-load jobs are skipped by the current workflow conditions and remain separate acceptance gaps.
- Local Windows/WAMP acceptance remains outstanding; preserve the existing `C:\\wamp64\\www\\lenya` development checkout and use the isolated clone/database instructions in `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`.
- No change, merge, rebase or force update to `development` or `main`. Verified refs: development `4abfec3d804688cd7e00721346ae2904976e0114`, main `0339f608ea3055254128e7008210a1311838a14d`. Feature branch remains 1,637 ahead / 1,140 behind development with merge base `0339f608ea3055254128e7008210a1311838a14d`.

**Estimated Flame completion:** 70% (working estimate only, not a measured acceptance metric). The increase reflects one additional read capability and updated inventory; full 131-page CRUD parity and local readiness are not claimed.

**Next action:** collect all four exact-head CI workflows; fix the precise failing test or implementation if any; then continue the remaining audited page/action gaps and isolated Windows/WAMP acceptance.

## Store price-list read and cross-database test correction — 2026-12-20

- Current code change commits: Store domain reader `f477542568c7fb7a69fb94ff293c4ac76348d6a8`; provider registration `d2b77b8ca9b611af13e1185b4bedd171dfc19fbc`; branch/privacy/finance regression `083d3acc494ac32648210f6372401f26ad367adb`; provider import-order correction `a640a8aaed10ac8187184cf70566e5acea590f43`; cross-database Decimal assertion correction `288626d5a5e9cbac7af2cc4c4299490fe566bde6`. Latest docs-only reconciliation follows these changes.
- Added read-only `store.price_lists.read` in `VerticalOperationsReadToolProvider`, backed by `StoreCatalogExtensionService::assistantPriceLists`. It is available only under the existing Store profile/report-access gate, active Tenant/Workspace membership and branch scope. Output is bounded to 20 lists and 50 product entries per list, with list metadata and SKU/name only. Unit prices are selected and returned only with separate `finance.view` or `finance.manage`; internal identifiers, customer/contact information, payment records and stock quantities are excluded. List mutations and reservation lifecycle remain UI/human operated.
- Regression verifies Workspace-wide owner access, branch-reader list filtering (own branch plus global list only), unit-price inclusion for Finance-authorized owner and removal for an operations-only branch reader, omission of internal selectors, and rejection of caller-controlled arguments. SQLite initially found only a formatting-scale assertion mismatch (`1250.5000` versus database-normalized `1250.5`); the test now uses exact Decimal comparison rather than string scale. No production calculation change was needed.
- Updated Store page inventory, operation matrix and action catalog. Source inventory is now **240 unique keys / 37 providers** (**99 reads, 139 approval-gated business writes, one form-draft helper and one navigation helper**). `VerticalOperationsReadToolProvider` contains 16 reads; `LoyaltyReadToolProvider` contains 2 reads. This is a source count, not full CRUD parity or a guarantee all definitions fit one conversation.
- Exact-head tests are running on `288626d5a5e9cbac7af2cc4c4299490fe566bde6`: SQLite quality run `50634980515`; MySQL 8.4 run `50634980524`; security audit run `50634980487`. Security audit was still running when checkpointed; SQLite was at dependency installation and MySQL was queued. The preceding code commit `a640a8aa...` had security SUCCESS and browser/API/accessibility/action lifecycle SUCCESS; its SQLite suite had one test-only Decimal-scale assertion failure. MySQL on that superseded commit was cancelled during migration rollback/reapply after a later push; do not mark it as a pass. Browser workflow on the code commit passed all browser, accessibility, API and approval lifecycle steps.
- Formatter/live Qwen/live Piper-FasterWhisper/authenticated staging-load jobs are skipped by the current CI conditions. These remain unverified. Local Windows/WAMP acceptance remains outstanding; preserve `C:\\wamp64\\www\\lenya` and use the isolated clone/database instructions in `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Current refs: development `4abfec3d804688cd7e00721346ae2904976e0114`, main `0339f608ea3055254128e7008210a1311838a14d`. Feature branch comparison at this update: 1652 ahead / 1140 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`. Main remains 1140 commits behind development with no independent divergence; this task did not modify main or development. No merge, rebase or force update occurred.

**Estimated Flame completion:** 71% (working estimate, not a measured acceptance metric). This reflects the new Store price-list read and continued source inventory closure; full page CRUD coverage, live runtime/voice acceptance and local readiness are not claimed.

**Next:** finish exact-head SQLite/MySQL/security CI and fix only any verified failures; then continue the next audited page/action gaps and isolated Windows/WAMP acceptance.

## Store price-list permission-boundary audit correction — 2026-12-20

- The Store list reader's final discovery gate is deliberately separate from `store.reports.read`: it requires Store profile plus `operations.view` or an active branch membership, matching `StoreCatalogExtensionService::context`. A `reports.view`-only Workspace role retains the aggregate `store.reports.read` tool but does not discover or call `store.price_lists.read`.
- The preview path rechecks the same gate before the domain service. The new regression creates a reports-only member without branch assignment and asserts aggregate reports remain visible while price-list read is absent and direct preview is denied. Branch-assigned operations readers remain constrained to their branches plus global price lists; financial item prices stay restricted to `finance.view` / `finance.manage`.
- Latest code/test head at this audit: `914f8258f72938e8126c42a20c0e1dc2b4cead48`. The preceding exact code/test commit `288626d5a5e9cbac7af2cc4c4299490fe566bde6` passed the complete SQLite quality suite and security audit; its MySQL 8.4 run was still in progress at last read. The reports-only gate correction and added regression are newer and do **not** yet have exact-head Actions results; do not treat the previous CI as validating the new gate change.
- Commit metadata/PR checks for the newest Gate/Regression commits currently show no attached status checks. Available GitHub Actions connector is read-only for workflow dispatch; local WAMP acceptance was not run and the existing checkout remains untouched.

**Next:** run/obtain exact-head SQLite, MySQL 8.4 and real browser/API checks for the reports-only gate correction; investigate the repository's workflow trigger configuration rather than claiming validation. Continue only after verified results.


## Store stock-reservation aggregate read — 2026-12-20

- Added `StoreCatalogExtensionService::assistantStockReservationSummary` and model-facing read `store.stock.reservations.summary.read` in the existing Store read provider.
- It reports only counts, grouped by authorized branch: total reservation records and reserved/released/consumed lifecycle counts. It does not expose reservation/order/product/warehouse identifiers, quantities, stock balances, customer/contact data or financial values. The query is Tenant/Workspace constrained, joins reservations to their warehouse by Tenant/Workspace identity, then reapplies the same branch visibility contract as the Store catalog reads. Global/no-branch warehouses are labelled `همه شعب`.
- The output is capped at 50 branch groups. Caller-selected filters are rejected. Discovery and execution reuse the Store profile plus `operations.view` or active branch-membership gate; reservation mutations remain outside the AI action surface.
- Added regression `test_store_stock_reservation_summary_is_bounded_and_count_only` covering discovery, empty bounded output, no caller filters and sensitive-field exclusion. This test currently has not yet been confirmed green against exact-head CI.
- Provider source inventory is now **241 unique keys / 37 providers** (**100 reads, 139 approval-gated business writes, one form-draft helper and one navigation helper**). `VerticalOperationsReadToolProvider` now has 17 reads. This is a static source count, not full CRUD parity across all 131 page modules.
- Latest PR #166 head at checkpoint: `ad0508ae1823bba35caf1cf3ddbe59b9df2bf7cf`; base `development`; state `open`; Draft `true`; merged `false`.
- No exact-head push workflow run was returned at checkpoint time; trigger configuration and the latest GitHub Actions branch list must be inspected before claiming validation.
- Feature/development comparison: 1664 ahead / 1140 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`; development `4abfec3d804688cd7e00721346ae2904976e0114`.
- Main/development comparison: main `0339f608ea3055254128e7008210a1311838a14d`, development `development`, 1140 ahead / 0 behind. No changes were made to development or main. PR #166 remains unmerged; no merge/rebase/force update was performed.
- Existing Windows/WAMP checkout remains untouched and local acceptance is pending. Use the separate clone/database instructions in `docs/ai-execution/flame-assistant/LOCAL-ACCEPTANCE.md`.

**Estimated Flame completion:** 72% (rough working estimate, not a measured acceptance metric). The increase reflects the additional Store read and page/action inventory closure; full page CRUD parity, live runtime/voice acceptance and local readiness are not claimed.

**Next:** verify exact-head SQLite, MySQL 8.4, security and browser/API workflows for this new read; correct any genuine failures; then continue the next audited page-operation gaps and isolated Windows/WAMP acceptance.

## Store stock-reservation summary implementation — exact-head handoff — 2026-12-20

- Latest PR #166 head at this checkpoint: `73ebcd3a9f5f6568233ee0a745b6136c5917443a`; base `development`; state `open`; Draft `true`; merged `false`.
- Added `StoreCatalogExtensionService::assistantStockReservationSummary` and read tool `store.stock.reservations.summary.read`. The output is bounded to 50 branch groups and contains only total, reserved, released and consumed reservation-record counts. It uses active Tenant/Workspace constraints, joins warehouse identity by Tenant/Workspace, reapplies the existing Store branch scope, and includes only aggregate branch labels. It does not reveal reservation/order/product/warehouse identifiers, quantities, stock balances, customer details or money values.
- Discovery and preview both require the Store profile plus `operations.view` or an active branch assignment, using the established Store read gate. No caller-supplied branch selector/filter is accepted. Release/consume and inventory mutations remain outside the AI action surface.
- Added `test_store_stock_reservation_summary_is_bounded_and_count_only` to validate tool discovery, empty response, fixed-argument contract and private-field exclusion. Exact-head test results must be collected before claiming acceptance; do not reuse prior commits' green results as validation for this new tool.
- Static provider inventory: **241 unique keys / 37 providers** (**100 reads, 139 approval-gated business writes, 1 form-draft helper, 1 navigation helper**). `VerticalOperationsReadToolProvider` has 17 read keys. This is not a measured page-completion metric or full CRUD parity across all 131 pages.
- Exact-head push workflows returned at checkpoint:
- No exact-head push workflow runs were returned yet. Inspect branch workflow triggers/runs before claiming validation.
- Feature/development comparison: 1665 ahead / 1140 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`; development `4abfec3d804688cd7e00721346ae2904976e0114`.
- Main/development comparison: main `0339f608ea3055254128e7008210a1311838a14d`; development `development`; main has 1140 ahead / 0 behind. No edits to development or main; no merge, rebase or force update. PR remains unmerged.
- Existing WAMP checkout remains untouched; local acceptance is pending and must use the dedicated clone/database guide.

**Estimated Flame completion:** 72% (rough working estimate only). The update reflects another bounded Store read, not full application operation coverage.

**Next action:** collect/fix exact-head SQLite, MySQL 8.4, security and browser/API results; expand the reservation regression with persisted test records if the existing Store stock fixtures can be reused safely; then continue only the next audited page-operation gaps.

## Requested merge to development — blocked by GitHub merge conflicts — 2026-12-20

- User explicitly requested merging PR #166 into `development`. PR target is confirmed as `development`; no retargeting occurred.
- PR #166 current head: `d2738af4c0f3d8d2a7e563e5dad260a86eb648dd`; current state `open`; Draft `false`; merged `false`; GitHub mergeable `false`. It was changed from Draft to Ready-for-review as the necessary first step for the requested merge.
- A merge attempt using merge-commit method and expected head `d2738af4c0f3d8d2a7e563e5dad260a86eb648dd` was rejected by GitHub with HTTP 405: **Pull Request has merge conflicts**. No merge commit was created and neither target branch changed.
- Current branch refs verified via GitHub: `development=4abfec3d804688cd7e00721346ae2904976e0114`; `main=0339f608ea3055254128e7008210a1311838a14d`. Feature vs development comparison: 1666 ahead / 1140 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`, 173 changed files. The PR metadata still reports the historical base SHA `0339f608ea3055254128e7008210a1311838a14d`; the actual live `development` ref is the separately verified SHA above. This divergence is the reason the PR is not safely mergeable.
- Latest exact head remains `d2738af4c0f3d8d2a7e563e5dad260a86eb648dd`. The most recent all-green test/MySQL/security workflows visible for the feature branch ran on `c5b82154cb698fe7e90b9be20792a965405eadfd`, five commits behind the PR head; those five commits are documentation/checkpoint-only. Do not describe the exact PR head as freshly tested. Browser validation last passed on an earlier code tree; it should be rerun after conflict resolution.
- `main` remains unchanged. `development` remains unchanged. No force update, rebase or manual ref move was attempted. PR #166 remains open and ready for review, but unmerged.

**Next action:** resolve the real three-way conflicts by integrating the current `development` tree into the feature branch while preserving both sides' changes, rerun SQLite/MySQL/security/browser validation on the resulting head, then retry the PR merge into `development`. Do not push to `main`.

## Final merge retry and three-way conflict inventory — 2026-12-20

- Head immediately before this checkpoint update: `d2ca23f060ff050ac5ef0cfd5f087a7b3ecea3bb`. PR #166 targets `development`, is OPEN and Ready-for-review (`draft=false`), not merged, and GitHub reports `mergeable=false`.
- Retried GitHub merge-commit operation using expected head `d2ca23f060ff050ac5ef0cfd5f087a7b3ecea3bb`; GitHub rejected it with HTTP 405: **Pull Request has merge conflicts**. No merge commit or target-ref update occurred.
- Live branch refs: `development=4abfec3d804688cd7e00721346ae2904976e0114`; `main=0339f608ea3055254128e7008210a1311838a14d`. Tree comparison against merge base `0339f608ea3055254128e7008210a1311838a14d`: feature is **1667 commits ahead / 1140 behind** development; PR diff contains **173 changed files**. Both branches have touched **22 of the same files** since that base, including core AI lifecycle/provider/orchestration, knowledge manager, loyalty, financial/project services, assistant chat components/hooks, tests and checkpoints. Some overlapping blobs are identical, but several large files differ on both sides; blindly selecting either version would risk dropping the other branch's changes.
- Latest all-green tests/MySQL/security workflows remain on `c5b82154cb698fe7e90b9be20792a965405eadfd`, five documentation-only commits behind the PR head at that time. The exact current PR head has no check runs attached because recent commits are docs/checkpoints only. Do not equate older green runs with validation after conflict resolution.
- No safe automated three-way resolution is available through the current GitHub operations used here; local Git network access is unavailable in this environment. Therefore PR #166 remains open and ready, without changing `development` or `main`, until overlapping changes can be reconciled and validated. No force push, rebase or manual ref move was performed.

**Next action:** perform a real three-way merge of `development` into the feature branch with all overlapping file histories preserved; resolve the core AI/provider and workflow diffs (do not blindly take either side), run SQLite/MySQL/security/browser validation on the merged tree, then retry merging PR #166 into `development`. Never alter `main`.
