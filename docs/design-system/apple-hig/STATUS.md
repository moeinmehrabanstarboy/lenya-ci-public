# وضعیت مأموریت Apple HIG

**آخرین به‌روزرسانی:** 2026-12-14  
**شاخه:** `development`  
**Commit بررسی‌شده Security:** `f1bb027838a92636317bdb9975cc718ed964ce1d`  
**وضعیت:** در حال اجرا؛ پایه Design System و چند برش محدود UI پیاده‌سازی شده‌اند.  
**صفحات کامل و پذیرفته‌شده:** 0 از 131 — هیچ صفحه‌ای تا دریافت شواهد کامل Completed نیست.

## انجام‌شده
- فهرست اولیه 131 صفحه، 86 component file و 29 route file.
- HIG application matrix و design tokens پایه Light/Dark.
- Shared UI CSS، navigation surfaces، Breadcrumb RTL، Skeleton variants و Reduced Motion.
- Dashboard اولیه؛ regression نشانگر reveal رفع شده و نیازمند بازآزمایی Playwright است.
- Auth shell فارسی/RTL و هفت صفحه احراز هویت ترجمه شدند؛ Quality/Frontend contracts/Build روی f8a7189 موفق شدند؛ browser acceptance باز است.
- Profile و Appearance فارسی/RTL شدند؛ source CI آن‌ها موفق شده؛ browser acceptance باز است.
- Security، DeleteUser، Sessions، Passkeys و Two-Factor فارسی/RTL شدند؛ Quality، Backend، Frontend contracts و Build در CI والد موفق‌اند؛ browser QA اختصاصی pending.
- Password visibility screen-reader labels فارسی شدند؛ آزمون screen reader و keyboard traversal pending.
- اصلاح کنتراست kicker صفحه Growth plans با semantic success token؛ QA کامل pending.
- Checkpoint ریشه و مستندات بازیابی.

## شمارش و وضعیت
| دارایی | تعداد | وضعیت |
|---|---:|---|
| صفحات React | 131 | موجودی کامل اولیه؛ مهاجرت/پذیرش نهایی انجام نشده |
| کامپوننت‌ها | 86 | موجودی کامل اولیه؛ 0 پذیرفته‌شده |
| فایل‌های Route | 29 | موجودی static؛ runtime route:list باز |
| اعلان‌های static Route | 545 | نیازمند تطبیق با Laravel runtime |
| صفحات کامل | 0 | هیچ صفحه‌ای Completed نیست |

## وضعیت فازها
- Inventory: فهرست اولیه ثبت شده؛ route/controller/policy mapping و route:list باز.
- HIG Matrix: ماتریس اجرایی ثبت شده؛ ارزیابی سراسری هنوز باز.
- Design System: توکن‌های پایه در کد؛ contrast و paired Light/Dark visuals باز.
- Components: Breadcrumb/Skeleton و استایل پایه partial؛ 0 از 86 پذیرفته‌شده.
- Pages: Dashboard/Auth/Settings/Growth plans برش‌های محدود؛ 0 صفحه کامل و پذیرفته‌شده.
- Motion: Reduced Motion پایه؛ مرور واقعی مرورگر باز.
- Copy/Content: ممیزی کامل متن‌ها انجام نشده.
- Behavior/QA: تست‌های قراردادی موجود؛ regression/permissions/browser سراسری باز.

## تست
- روی `a43ea791`: PHPUnit و migrations و OpenAPI lint موفق؛ static quality و format موفق؛ frontend contracts با 322/323 شکست assertion داشت. Build skipped.
- روی `b3b0362`: MySQL/Growth/PowerShell contracts/dep audit موفق؛ quality به‌خاطر format شکست خورد؛ Fakap Playwright دو مورد failure داشت که علت و اصلاح‌شان در Checkpoint ثبت شده.
- Runهای source feature branch، جایگزین exact-head development نیستند.
- تست‌های skipped هرگز success محسوب نمی‌شوند.

## اقدام بعدی
CI برش اصلاحی را دقیقاً روی SHA جدید development بررسی کن؛ سپس route runtime، مرورگر RTL/responsive، کنتراست و صفحه‌به‌صفحه مهاجرت را ادامه بده.


## Auth Localization — وضعیت این برش
- محتوای Login/Register/Forgot/Reset/Confirm/2FA/Verify Email فارسی شد.
- RTL در shell، LTR در ایمیل/رمز، labels برای Passkey/OTP، status semantics و فرم‌های موجود حفظ شدند.
- تست قراردادی جدید به `npm run test:frontend:contracts` اضافه شده است.
- Oxfmt و CI exact-head این برش هنوز باید اجرا و تأیید شوند؛ visual/browser acceptance باز است.


## نتیجه CI تشخیصی Auth — Commit `2a10b6b`
- PHPUnit کامل، integrity، workflow regression، migration rollback/reapply، Wayfinder، Oxfmt/static quality و OpenAPI lint: success.
- Frontend contracts: 330/331 passed؛ فقط تست Shell به‌خاطر فرض یک‌خطی بودن lang/dir fail شد. Assertion اصلاح شده.
- Frontend build به علت failure تست skipped شد و هنوز success نیست.
- PowerShell contracts، Fakap browser Playwright، Growth frontend build/types، Growth backend tests، Growth MySQL migrations، Dependency audit: success.
- MySQL مستقل و چند job زنده در آخرین بررسی pending/in progress بودند.
- Workflow formatting probe موقت در commit تشخیصی است؛ برگرداندن آن در commit اصلاحی الزامی است.

## Settings Profile/Appearance — وضعیت
- Profile fields فارسی شدند، name RTL و email/password LTR است.
- ProfileController، resend verification، error handling و DeleteUser permission prop حفظ شدند.
- Appearance content و breadcrumb فارسی؛ Light/Dark/System labels و aria-pressed اضافه شد.
- این دو صفحه هنوز فقط partial هستند؛ visual/keyboard/browser/Light-Dark acceptance pending است.
- Security, Passkeys, 2FA and DeleteUser copy remain pending.

## آخرین تست Settings — Commit a831399
- Quality success؛ Frontend contracts: 334 passed / 0 failed؛ Frontend build success.
- PHPUnit SQLite: 1,217 tests / 10,170 assertions / 13 skipped.
- MySQL 8.4 full Laravel suite و migration rollback/reapply success.
- PowerShell contracts، Growth backend/frontend/MySQL، dependency audit، Assistant4 browser، Live Qwen و Live Piper success.
- Probe موقت Oxfmt برای دریافت canonical format در workflow است؛ باید بلافاصله حذف شود.
- Profile/Appearance فقط partial؛ browser, RTL/responsive/Light-Dark, keyboard and screen-reader audit باز.
## آخرین نقطه بازیابی
- Commit: 0cf5d290bf6b243a1729ef84392d01154a9b46aa
- Workflow probe حذف و baseline workflow restore شده است.
- Settings Profile/Appearance partial؛ Auth/appearance RTL foundations در جا هستند.
- Exact-head CI روی 0cf5 باید تکمیل شود؛ نتایج source SHA a831399 به‌عنوان evidence قبلی باقی می‌مانند، نه substitute for exact-head.


## Settings Security — وضعیت این برش
- عناوین Security، مدیریت نشست و فرم تغییر رمز فارسی شدند؛ ورودی‌های امنیتی LTR هستند.
- لغو نشست و خروج همه دستگاه‌ها همچنان با DELETE route و تأیید رمز کار می‌کنند.
- حذف حساب، همچنان server permission-gated و نیازمند رمز عبور است؛ هشدار برگشت‌ناپذیری واضح شده.
- Passkeys و Two-Factor UI ترجمه شدند؛ register/delete/enable/disable/confirmation/recovery flows حفظ شده‌اند.
- تست قراردادی جدید security-localization اضافه شده است.
- هیچ صفحه Settings هنوز پذیرفته‌شده کامل نیست؛ browser/accessibility QA pending.


## Settings Security — نتیجه CI روی commit `f1bb027`
- Quality success: PHPUnit 1,217 / 10,170 assertions / 13 skipped؛ purchase integrity، workflow regression، migration rollback/reapply، Wayfinder، Oxfmt/static quality، OpenAPI، Frontend contracts 339/339، Build و loyalty regression همه success.
- Security localization contracts: 11/11 pass.
- PowerShell/frontend contract، Growth backend/frontend/MySQL، dependency audit، Assistant4 browser، Live Qwen و Live Piper success.
- MySQL مستقل در آخرین بررسی هنوز in progress بود.
- Generic format jobs و gated AI staging load skipped هستند و pass محسوب نمی‌شوند.
- Workflow موقت Oxfmt در Commit f1bb برای استخراج canonical format استفاده شده؛ در Commit تثبیت به baseline بازمی‌گردد.
- تمام Settings Security/Passkeys/2FA/Delete Account هنوز از منظر مرورگر و accessibility نهایی پذیرفته نشده‌اند.


## آخرین وضعیت ثبت‌شده — Commit `bb25743` / Checkpoint `20c7eb3`
- آخرین اعتبارسنجی exact-head روی `bb25743` موفق بود: Quality، MySQL 8.4، migrations rollback/reapply، 339 frontend contracts، 11 Security contracts، Build، OpenAPI، Wayfinder و Dependency audit همگی success.
- AI browser، Qwen و Piper integration jobs نیز success بودند.
- تعداد صفحات فهرست‌شده: 131؛ 12 صفحه دست‌کم یک تغییر partial دارند و 119 صفحه هنوز در انتظار بازطراحی‌اند.
- صفحات کامل و پذیرفته‌شده: 0 از 131؛ Browser/Accessibility acceptance برای Settings باز است.
- کامپوننت‌ها: 86؛ 12 فایل تغییر partial دارند و 74 فایل هنوز در انتظار ارزیابی/مهاجرت‌اند؛ هیچ‌کدام پذیرش کامل ندارند.
- چک‌لیست‌های ثبت‌شده: 38 مورد checked از 87 مورد (تقریباً 44%). این نسبت صرفاً پیشرفت آیتم‌های چک‌لیست است و معادل پیشرفت کل مأموریت نیست.
- اقدام بعدی: Playwright/axe QA اختصاصی برای Settings در موبایل/تبلت/دسکتاپ، RTL/LTR، Light/Dark، keyboard/focus و screen reader؛ سپس مهاجرت صفحه‌به‌صفحه.


## Latest Settings Browser QA — Commit 3b77c41
- Browser: 8/8 Playwright tests, 57 assertions, zero failures or skips.
- axe serious/critical WCAG 2.1 A/AA checks passed for tested Profile, Appearance and Security fixture states.
- Responsive horizontal-overflow checks passed at 375px, 768px and 1440px.
- Real contrast failures found in the initial run were fixed in account deletion warning, inactive Appearance labels and Passkey authenticator badge; axe checks were not weakened.
- Quality passed: 1,217 SQLite tests / 10,170 assertions / 13 skipped; 339 frontend contracts; Oxfmt/static quality (269 files, no lint warnings/errors); OpenAPI, Wayfinder, Build, purchase integrity, workflow regression, migrations and loyalty regression.
- Dependency audit, Assistant4 browser, Live Qwen and Live Piper succeeded.
- Generic format, format-commit and gated AI staging load were skipped.
- Browser uses mock props and does not submit mutations. Live WebAuthn, 2FA OTP/recovery, session revoke and account deletion, screenshots and manual screen-reader review remain open.
- Settings pages have a successful browser smoke pass but remain partial; accepted pages remain 0/131.


## Follow-on Settings interaction QA — Commit `c46cc07` (validation pending)
- Added demo-only recovery-code and 2FA setup/OTP fixture states using real components.
- Added two Playwright interaction tests for reveal/hide recovery codes and QR/manual-key → OTP → back navigation. OTP is filled only with demo digits and never submitted.
- Added screenshot files as CI artifacts with seven-day retention; no reference baseline/pixel diff yet.
- Existing no-mutation request guard and serious/critical axe thresholds remain unchanged.
- Exact-head browser and standard CI are queued; no success claim until results complete.
- Reconciled inventory: 131 pages (119 waiting / 12 partial / 0 accepted); 86 components (74 waiting / 12 partial / 0 accepted).
- Reconciled checklist before this stage: 44 checked / 53 unchecked = 97 total (~45%); stale 42/52 entry is superseded.


## Mock 2FA browser test correction — exact rerun pending
- First 10-test run on c46cc07: 7 pass / 3 fail / 0 skipped.
- Diagnosed: transient Vite fallback during optimizer reload; recovery toggle locator could not find the control; setup key accessible-name selector matched both input and copy button.
- Correction commit 88ca0d1 adds bounded Vite fallback retry/warm-up, recovery toggle CSS hook plus diagnostics/screenshot, and exact readonly-input selector.
- Run 49400505753 queued. The 2FA workflow is not complete until the rerun and screenshot artifact are verified.


## Dashboard / Workspace directory — implementation progress
- Workspace directory controls now have a distinct responsive toolbar: search, sort, family filters, result count and reset action.
- Search matching is shared across personal, owned and collaborative workspaces; shared workspace results now respect the selected sort order.
- Filtered-empty results have a dedicated explanatory state rather than appearing as empty workspace-family groups.
- Workspace cards, tenant switcher, quota notice, ownership-transfer request panel and empty state now consume the dashboard's Lenya token styling.
- Existing routes, capability checks, tenant switching, restore flow, ownership-transfer confirmation/password requirement and server mutation handlers were not intentionally changed.
- No manual test suites were run in this design slice. Full validation and the planned security review are deferred to the final phase per the updated execution order.
- Inventory totals remain unchanged; this is a partial implementation, not page acceptance.


## Workspace onboarding and branch management — implementation progress
- Business workspace creation now uses a calm token-based header, clearer step hierarchy, consistent section surfaces and a structured review summary.
- The six-step flow, existing form field mapping, local validation, server validation routing, and final POST target were preserved.
- Branch management now has a consistent page header, quota/feedback surfaces, form panel, filter toolbar, list, pagination and delete-confirmation surface.
- Branch card styling was normalized without changing route destinations or capability-controlled actions.
- Shared quota notice and empty-state styling was moved to global app UI tokens so those reusable components are not dependent on Dashboard-only CSS.
- No manual test suites or security review were run in this intermediate slice; they remain deferred to the final phase.


## Workspace administration and branch subpages — implementation progress
- Organization settings now use shared token surfaces for page header, sections, review values and form layout.
- Workspace settings and archive confirmation area use consistent surface and warning styling.
- Workspace member administration has consistent page header, invite/role panels, member rows, activity/history surfaces and empty states.
- Branch member management, branch transfers and branch reports now use consistent responsive page/panel/card/filter surfaces.
- Existing member role controls, branch assignments, transfer actions, report filters, endpoints and server capability checks were left intact.
- No manual test suites or security review were run; all validation remains deferred to the final phase.


## Financial workspace foundations — implementation progress
- Shared finance command pages now use Lenya token surfaces rather than the legacy green gradient, decorative rings and elevated shadows.
- Financial accounts, budgets and financial reports pages use the shared command-page layer; the ledger page inherits the same updated shared styles.
- Forms, navigation links, cards and report surfaces were normalized without intentionally changing financial calculations, data contracts, endpoints or permission logic.
- Remaining financial pages are still pending; no page is marked accepted.
- No manual test suites or security review were run in this intermediate slice, per the updated execution order.


## Financial page family consolidation — implementation progress
- Shared finance styling now reaches balances, analytics, payables, receivables, bank reconciliation, tax invoices, cheque register/aging/reminders and fiscal-memory administration.
- Tax invoice submission history now uses the same finance command surface.
- The cheque print route remains a dedicated print layout rather than inheriting the interactive app shell.
- Financial behavior, export URLs, form actions, posting routes and capability checks were not intentionally changed.
- No manual tests or security review were run; they remain deferred until design/development is complete.


## Projects, manufacturing, payroll and operations — implementation progress
- Project detail/report pages and manufacturing order detail now use the shared Workspace command shell. Existing project and manufacturing overview pages inherit the unified token header override.
- Payroll pages for index, reports, payroll components, contract revisions, corrections and time entries now use the shared Workspace shell. The payslip print-oriented detail view remains separate.
- Operations live pages share a token-based neutral header, module navigation, form surfaces, line-item cards, tables and feedback; the operations dashboard received a matching page header and prerequisite-guide panel.
- Existing domain workflows, route destinations, posting actions and capability gates were not intentionally changed.
- No manual tests or security review were run; all validation remains deferred to the final phase.


## Store, Gaming, Hospitality, Restaurant and Personal Finance — implementation progress
- Store overview and purchase-payment page now inherit the neutral shared Workspace shell; operational Store modules reuse the updated OperationsLivePage and Operations CSS.
- Gaming and Hospitality live overview pages and Restaurant live overview/orders pages now use the shared command-page shell.
- Personal Finance's eight pages share an updated FinanceShell with token-based brand, navigation, active state, page header and footer styling.
- Existing route re-exports, business calculations, state transitions and authorization checks were not intentionally changed.
- No manual tests or security review were run; all validation remains deferred until the end of design/development.


## Public, admin, navigation and remaining vertical/workspace shells — implementation progress
- The statically inventoried surface remains 131 React page files. All primary route families now have a shared or dedicated presentation layer; some page files intentionally re-export canonical live components, and dedicated print screens retain their print-specific layout.
- Growth admin secondary pages now share token-based headers and normalized content surfaces; the Growth dashboard uses the same neutral palette.
- Workspace API tokens, data exchange/import, loyalty/member, SMS, webhooks and invitation acceptance now use the shared Workspace command surface.
- Gaming reservations/waitlist, Restaurant reservations, Store variants and shared operational reports use the same token-based command-page system.
- Public landing navigation now has a functional mobile menu with keyboard dismissal and proper touch target sizing. Authentication native controls and the application sidebar use the Lenya design tokens.
- The AI assistant keeps its separate dark visual identity; keyboard focus and reduced-motion handling were improved.
- No route, form endpoint, financial logic, inventory mutations, tenant switching, or authorization behavior was intentionally changed.
- No tests or security review were run in this implementation slice. Final QA and security remain outstanding and are not claimed as passed.


## Final page inventory reconciliation — implementation status
- Reconciled the static React inventory of 131 pages against actual page source and shared entry points.
- 58 page source files have direct presentation edits in this development slice. The remaining 73 are not unaccounted work: they use existing shared layouts/components, canonical re-export paths, or intentionally specialized print/auth/settings shells.
- The special cheque and payroll document previews now have token-based on-screen framing; physical print output remains separated through screen-only CSS and existing print classes.
- This is implementation and static source reconciliation only. It does not claim per-page visual acceptance, successful builds, functional regression results or security acceptance.


## Global shared components — implementation progress
- Shared buttons, form inputs, select triggers, toggles, checkboxes, select/dialog surfaces and native range inputs now use the Lenya control geometry, semantic radii, focus system and reduced-motion behavior.
- Standard interactive targets now have a 44px minimum where practical; checkbox glyph sizing remains compact while its label can retain a comfortable hit area.
- The full static page inventory is reconciled: 131 pages total, 58 directly changed page files, and 73 unchanged files classified as existing shared-shell/re-export/specialized layout pages.
- Visual QA and regression/security acceptance remain outstanding; no test suite has been run yet.


## Date picker and modal dismiss controls — implementation progress
- Persian calendar prev/next, day cells, Today/Close and calendar-trigger buttons now use 44px minimum geometry.
- Shared Radix Dialog and Sheet close controls now have named data slots, 44px touch targets, semantic radius and visible Lenya focus indicators.
- No date selection, calendar boundaries, dialog state, sheet behavior, or form submission logic was changed.
- No tests or accessibility scans were run; validation remains for the final phase.


## Shared primitive details — implementation progress
- MoneyInput's shell was migrated from the older tinted gradient/high shadow to the Lenya neutral surface and border system; the native amount input is 44px high in standard and compact densities.
- InputOTP slots now use 44px geometry; segmented ToggleGroup items, NavigationMenu triggers/links and breadcrumbs receive consistent minimum interaction height.
- Persian calendar popover/header use Lenya semantic surfaces and focus styles; date navigation, day selection, Today/Close and calendar trigger are sized for touch.
- The UI primitive pass is implementation-only. No tests, builds, accessibility checks or security review have been run.


## Remaining shared menu and motion behavior — implementation progress
- NavigationMenu popovers and viewports now use Lenya surface/border/shadow tokens, with visible keyboard focus.
- OTP caret blinking and navigation-menu animation are disabled under reduced-motion preferences.
- Breadcrumb links/current-page containers have 44px target geometry.
- No navigation route, menu item, OTP value behavior or breadcrumb destination was changed; final testing is still pending.


## Actual public landing, dynamic Growth pages and generated artifacts — implementation progress
- Corrected scope: the canonical public homepage is a Blade page rendered by `LandingController` and `resources/views/layouts/landing.blade.php`; the React `welcome.tsx` page is not the true root.
- Actual Blade landing sections now have token-based neutral surfaces, consistent typographic hierarchy, responsive cards, focus states and reduced-motion behavior. Existing sections, data and demo interactions were preserved.
- Dynamic public industry pages now use token-based page/header/section/card styling; the lead form, field validation, feedback, success dialog and consent banner were normalized.
- The solutions mega-menu is moved to `document.body` at runtime; its CSS uses the public site's root scope, so its portalled panel remains styled. Existing menu logic, route links and click/Escape close behavior were not rewritten.
- Added a public skip-to-main link and raised the public Blade button/header action targets to 44px.
- Generated poster/catalog preview toolbar and outer screen frame were refined, literal escaped newline characters in inline CSS were converted to actual line breaks, and focus states were added. Print-specific page size, poster/catalog measurements and print hiding rules were left untouched.
- No landing route, lead POST, CSRF field, consent storage, tracking events, public media URL, experiment selection, or server rendering logic was changed.
- No tests, builds, browser checks or security review have been run in this design slice.


## Authenticated application chrome — implementation progress
- The shared authenticated app header now has 44px top navigation links, command-center, tenant and user targets; tenant/user focus rings use semantic tokens.
- WorkspaceSwitcher and WorkspaceBranchSwitcher now use semantic surface, border, focus and 44px native select controls.
- Sidebar-layout top bar and SidebarTrigger use the same semantic navigation styling.
- Authenticated pages have a skip link to the actual main landmark rendered by SidebarInset/AppContent, with a focusable target.
- User account actions are localized in Persian and use consistent RTL icon spacing; command shortcut copy now documents Ctrl/⌘ + K.
- Workspace/tenant/branch switching requests and role/capability gates were not changed.
- No tests or accessibility scans have been executed; final browser verification remains outstanding.


## Alternate authenticated header and portal-layer reconciliation — implementation progress
- Both authenticated app header layouts now use semantic surface, border, active-state and focus styles with 44px touch targets.
- The legacy AppHeader mobile sheet opens from the right in RTL, carries an independent styling class after portal rendering, and has accessible menu/user labels and current-page semantics.
- Removed its nonfunctional search button instead of leaving an inert action in the tab order. Existing dashboard, documentation and repository links remain available; their destinations are unchanged.
- Fixed public solutions mega-menu selectors to scope from `body.lenya-public-site`, the real portal root. The panel/item/close controls retain the token surfaces, focus affordances and reduced-motion treatment after portal relocation.
- No tests or accessibility scans have been run; final browser verification remains outstanding.


## Authentication shell variants and global theme root — implementation progress
- AuthSimple, AuthCard and AuthSplit now share the same Lenya auth brand/panel/heading/control vocabulary; the split variant uses responsive tokenized surfaces rather than its old hard-coded zinc panel.
- Split-layout brand marks use the semantic interactive token in both desktop and mobile layouts.
- The global Inertia Blade document no longer emits duplicate `class` attributes for dark mode; its initial HTML background now resolves from `--lenya-color-canvas` for both light and dark themes.
- Authentication routes, form payloads, validation, password/passkey/two-factor behavior and CSRF flows were not changed.
- No tests or accessibility scans have been run; final auth browser QA remains outstanding.


## Shared auth and remaining UI primitives — implementation progress
- Shared password visibility controls use logical end positioning/padding and 44px targets for both RTL and LTR forms.
- InputError, TextLink, Heading, AppLogo and AppearanceToggleTab now use semantic Lenya color/typography/surface tokens; appearance tabs have 44px targets.
- Account-deletion warning/blocked states, passkey list/empty/registration forms and two-factor setup copy controls use semantic colors and consistent geometry.
- Passkey fallback text, generic errors, spinner status and Sheet close label are localized.
- Recovery-code reveal scrolling now uses instant behavior under reduced motion. Spinner animation and navigation chevron respect reduced motion, and Sheet overlay/content plus Select portal/item transitions are disabled when requested.
- Select menu items and scroll controls now have 44px minimum height.
- No account deletion, ownership transfer, passkey, 2FA, recovery-code generation, validation, or routing behavior was intentionally changed.
- No tests or accessibility scans have been run in this implementation slice.


## Dashboard structural and copy refinement — 2026-12-14
- `dashboard.tsx` now renders its page content inside a neutral wrapper instead of a nested `<main>` landmark; `AppContent` remains the single main landmark in the authenticated shell.
- Workspace ownership-transfer success feedback now uses consistent Persian terminology («فضای کاری»).
- No route, tenancy, role/capability, ownership-transfer, request payload, or mutation behavior changed.
- Static source review confirms the dashboard wrapper change is limited to semantic structure and retains the existing dashboard CSS class and RTL direction. Tests and browser/accessibility QA remain deferred to the final validation stage.


## Shared application landmark audit — 2026-12-14
- Static inspection of the page layout resolver confirmed that the default authenticated pages render through `AppLayout` → `AppSidebarLayout` → `AppContent`, which already supplies the main landmark.
- Replaced nested page-level `<main>` wrappers in 66 React pages with neutral `<div>` wrappers while preserving their existing class names, RTL attributes, contents and CSS hooks. This includes workspace/finance/payroll/project/tax/branch pages, admin Growth pages, invitation/plans and affected vertical pages.
- The standalone public `welcome.tsx` main landmark was retained because that route bypasses the authenticated shell. Auth and AI entry pages without nested main wrappers were not changed.
- Cheque and payroll print preview wrappers retain their `lenya-print-preview` classes and print utility classes; no print styling selectors were found that depend on the `main` element.
- Two additional workspace UI copy strings were localized from mixed English/Persian terminology to «فضای کاری».
- No route, controller, permissions, API, form payload, tenant/workspace mutation or business logic was changed. No tests or browser/accessibility acceptance were run; all page redesign acceptance remains pending.


## Command-page touch target reconciliation — 2026-12-14
- Workspace and financial command-page mobile buttons now retain the shared 44px minimum target instead of shrinking below it.
- Financial header navigation links and prerequisite links also use the 44px minimum.
- No route, form behavior, permission, API or business logic changed. Responsive and keyboard verification remains pending for the final validation stage.


## Shared toggle touch target — 2026-12-14
- Shared Toggle and ToggleGroup item controls now use the same 44px minimum height as the other interactive primitives. The ToggleGroup-specific rule already enforced 44px; the shared base rule no longer leaves the standalone Toggle at 40px.
- No interaction state, value, callback, or business behavior changed. Browser and accessibility verification remains pending.


## Workspace member status contrast — 2026-12-14
- Fixed the workspace members header live-status text to use `--lenya-color-content-secondary`; the previous hard-coded pale text was inherited from the retired dark-green hero and could be low-contrast on the neutral Lenya surface.
- No member permissions, status updates, or live-region behavior changed. Full contrast measurement remains pending.


## Branch pagination touch target — 2026-12-14
- Added a shared style for `.workspace-branches-pagination` links: 44px minimum height, inline-flex alignment, semantic border/text colors and interactive hover state. Existing link destinations and Inertia preserve-scroll behavior are unchanged.
- Final responsive, keyboard and screen-reader QA remains pending.


## Checkbox touch target — 2026-12-14
- Shared Checkbox now exposes a 44px square interactive hit target while preserving the familiar compact 18px visual mark via a centered pseudo-element.
- Checked and indeterminate states use the semantic interactive token; the check mark uses the canvas token so it adapts to light/dark theme contrast. Disabled/focus behavior remains on the existing Radix root.
- No form values, state handling, callbacks or server behavior changed. Visual alignment, keyboard and screen-reader verification remain pending.


## Workspace lifecycle confirmations — 2026-12-14
- Workspace restore and archive actions now use the shared Dialog, DialogTitle and DialogDescription primitives instead of browser-native `window.confirm` prompts.
- The original restore/archive endpoints, permission guards, preserved-data messaging, pending state and mutation callbacks remain unchanged. The archive action still requires an explicit confirmation; no archive or restore request is sent merely by opening or dismissing the dialog.
- Focus management, Escape dismissal, keyboard and screen-reader behavior remain pending final browser QA.


## Checkbox validation state — 2026-12-14
- Added semantic danger-token border treatment for invalid Checkbox state, including checked and indeterminate visuals; the focus ring and existing `aria-invalid` semantics remain intact.
- No form validation logic changed. Contrast and announcement verification remain pending.


## Dashboard — ارتقای بصری iOS-inspired
- Hero اکنون ترکیب دو ستونه با تمرکز روشن بر پیام، context فعال و یک کارت حساب داده‌محور است؛ در تبلت/موبایل به تک‌ستونه بازچینی می‌شود.
- عددها صرفاً از tenancy فعلی محاسبه می‌شوند؛ هیچ مقدار فعالیت، رشد یا درصد ساختگی اضافه نشده است.
- چهار شاخص با toneهای معنایی، سطوح مرتب و کنترل‌های segmented برای فیلترها برجسته‌تر شده‌اند.
- راهنمای الهام‌گیری: سلسله‌مراتب، شعاع‌های هماهنگ، فضای تنفس و وضوح از Apple HIG؛ material شیشه‌ای فقط به‌صورت محدود و در navigation مناسب است، بنابراین در content panel داشبورد از blur/glass استفاده نشده است.
- **وضعیت:** پیاده‌سازی کد انجام‌شده؛ build/contract CI و مرورگر/اسکرین‌شات محلی هنوز باید تأیید شوند. Dashboard تکمیل‌شده محسوب نمی‌شود.


## Dashboard — گزارش نهایی CI و تحویل مرورگر (2026-12-15)
- Full suite run [49445514031](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445514031) روی source SHA `59dfdd96a940652fdc2e99e818f734633d0de0f0`: **completed/success**.
- SQLite PHPUnit، purchase integrity، workflow regression، rollback/reapply migrations، static quality، OpenAPI lint، frontend contracts، production build و loyalty regression: همگی success.
- MySQL 8.4 run [49445437185](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437185) روی کد معادل `ec10424`: **completed/success**؛ migration، suite کامل و rollback/reapply موفق.
- Dashboard/Pricing/Accessibility Playwright [49445437225](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437225): success.
- Settings RTL/responsive/accessibility Playwright [49445437191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437191): success.
- Security audit [49445437435](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49445437435): success.
- **Manual owner acceptance is still open:** no local-browser access to owner WAMP; no screenshot or visual sign-off from the laptop has been received.
- Status remains partial until owner verifies local layout/themes/keyboard interaction. Other 130 pages and remaining design system components are not declared accepted by this dashboard slice.


## Workspace navigation scrollbar refinement — 2026-12-30
- Replaced the completely hidden workspace-navigation scrollbar with a thin native scrollbar, rounded transparent track, semantic interactive-color thumb, and restrained hover/focus/active feedback.
- The scrollbar follows the workspace shell's locale-aware `dir`: Persian RTL places it at the left edge of the right-hand sidebar; LTR keeps its natural right-side placement. Navigation content direction and ordering remain unchanged.
- Native scrolling and contained overscroll remain in place. The existing reduced-motion rule continues to disable smooth scrolling and transitions for users who request reduced motion.
- Updated the frontend navigation contract to reject hidden scrollbars and require the semantic scrollbar styling and locale-aware shell direction.
- Manual browser verification at desktop RTL/LTR, light/dark themes, and expanded/collapsed sidebar states remains pending.


## Global viewport scrollbar refinement — 2026-12-30
- Added a shared viewport scrollbar stylesheet, loaded globally by `resources/css/app.css`, so the main page scrollbar now shares the same thin, rounded, theme-aware visual treatment as the workspace navigation.
- The root document's existing locale `dir` determines physical placement: RTL uses the left edge of the viewport, while LTR retains the right edge. No page content direction or layout order is changed.
- Added a stable gutter, softly graded WebKit thumb, transparent track, hover/active feedback, Firefox thin-scrollbar colors, and smooth scrolling with an explicit reduced-motion override.
- Extended the design-system contract to verify stylesheet loading, native scrollbar appearance, reduced-motion handling, and theme tokens.
- Browser screenshot and physical placement verification remain pending.
