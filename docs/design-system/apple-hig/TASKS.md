# وظایف مأموریت Apple HIG

## پایه‌گذاری و Inventory
- [x] تأیید مخزن، شاخه و حفظ main
- [x] استخراج موجودی اولیه 131 صفحه، 86 کامپوننت و 29 فایل Route
- [x] ثبت HIG matrix و معماری Design System
- [ ] ثبت named route/Controller/middleware/Policy/props/API برای هر صفحه
- [ ] اجرای `php artisan route:list` و تطبیق runtime با شمارش static

## Design System
- [x] توکن‌های معنایی پایه رنگ، typography، spacing، radius، elevation، blur، icon، breakpoint و motion
- [x] پایه Light/Dark tokenها
- [ ] contrast audit رسمی رنگ‌های semantic روی سطوح واقعی
- [ ] screenshots جفت Light/Dark و تثبیت grid/type scale با نمونه واقعی
- [ ] focus/interaction states در تمام variantها و states

## کامپوننت‌ها
- [x] Skeleton variants و Reduced Motion foundation
- [x] Breadcrumb RTL، separator جهت‌دار و aria-current page
- [x] CSS پایه سطح‌ها و کنترل‌های مشترک
- [ ] پذیرش کامل Navigation دسکتاپ/موبایل و keyboard traversal
- [ ] Button/Icon Button/Dropdown/Context Menu
- [ ] Input/Select/Checkbox/Radio/Switch/Date/Time/Currency
- [ ] Card/Table/Data Grid/Filters/Sorting/Pagination
- [ ] Alert/Toast/Dialog/Sheet/Popover/Tooltip
- [ ] Spinner/Progress/Empty/Error states
- [ ] ممیزی و پذیرش همه 86 فایل Component

## مهاجرت صفحه‌ها
- [ ] Public/Landing و Auth (متن و RTL هفت صفحه Auth یکپارچه شد؛ تست و مرورگر/دسترس‌پذیری pending)
- [ ] Dashboard/Lenya Home و Workspace/Organization/Branch (Dashboard partial؛ Playwright pending)
- [ ] Settings/Membership/Roles/Permissions (Layout partial؛ Profile/Appearance copy + selected state partial; Security/Membership and browser QA pending)
- [ ] Plans/Subscription/Entitlements (Growth kicker contrast partial؛ کل صفحه pending)
- [ ] Personal Finance و Business Finance
- [ ] Gaming/Hospitality/Restaurant/Store
- [ ] Manufacturing/Projects/Payroll/Tax/Cheques/Banking
- [ ] API/Webhooks/Data Exchange/SMS/Loyalty/Growth
- [ ] AI Assistant و 404/403/500/empty/invitation
- [ ] پذیرش مستقل تمام 131 صفحه

## کیفیت و پذیرش
- [ ] CI سبز روی SHA دقیق development
- [ ] TypeScript/Lint/Build/Frontend/Backend tests و security audit روی final SHA
- [ ] Browser/Visual Regression و Responsive/RTL/Light-Dark
- [ ] Accessibility: keyboard, screen reader, contrast, focus
- [ ] Regression برای auth/API/permissions/tenant/workspace/branch isolation
- [ ] Performance: bundle, CLS, CPU, animation روی دستگاه ضعیف
- [ ] Checkpoint دقیق پس از هر برش
- [ ] آماده‌سازی نهایی development برای مالک؛ بدون merge و بدون تغییر main

## Auth Localization
- [x] یکپارچه‌سازی Persian copy و RTL در shell احراز هویت و صفحات اصلی ورود/ثبت‌نام/بازیابی/Reset/Confirm/2FA/Verify Email
- [x] فارسی‌سازی نام دسترس‌پذیر نمایش/پنهان‌سازی رمز عبور و Passkey labels
- [ ] اجرای Auth localization contract در CI exact-head
- [ ] Browser QA برای 360px/768px/1280px، RTL/LTR fields و Light/Dark
- [ ] Keyboard/screen reader و validation/error/loading states

## Auth Localization — وضعیت فعلی
- [x] Persian copy و RTL در Auth shell و صفحات login/register/forgot/reset/confirm/2FA/verify email
- [x] LTR برای ایمیل/رمز عبور
- [x] Passkey/OTP labels و accessible password visibility names به فارسی
- [x] حذف AuthLayout تودرتو در Register و استفاده از global app layout
- [ ] exact-head Frontend contract tests و Build روی نسخه بدون probe
- [ ] Browser, responsive, RTL/LTR fields, Light/Dark, keyboard/screen reader acceptance

## Settings Profile & Appearance
- [x] ترجمه متن Profile و جهت فیلدهای نام/email/password
- [x] حفظ update form، verification resend، error state و DeleteUser capability prop
- [x] فارسی‌سازی Appearance page، Light/Dark/System labels
- [x] aria-pressed و button type برای theme controls
- [ ] Settings localization contract + exact-head CI
- [ ] Browser QA: responsive, RTL, Light/Dark, keyboard/focus, screen reader
- [ ] Security page, Passkeys, 2FA, recovery codes, sessions and delete-account dialog

## Settings acceptance
- [x] Profile Persian copy and LTR fields for email/password.
- [x] Appearance Persian copy and RTL theme selector with aria-pressed.
- [x] Profile/Appearance contract test and frontend suite (334 tests) passes on source SHA.
- [ ] Re-run exact-head CI after restoring workflow from temporary formatter probe.
- [ ] Browser QA: profile and appearance at mobile/tablet/desktop, RTL, Light/Dark.
- [ ] Keyboard and screen-reader review.
- [x] Persian RTL copy for Security, active sessions, DeleteUser, Passkeys, Two-Factor setup and recovery controls.
- [x] Add security localization contract for session/delete/passkey/2FA server-action invariants.
- [ ] Exact-head CI for Security slice; browser QA and screen-reader/keyboard acceptance.
## Settings Security
- [x] Persian RTL copy for Security page and session management; password inputs LTR.
- [x] Localize DeleteUser warning/dialog while preserving server-side capability gate and password confirmation.
- [x] Localize Passkey empty/register/delete workflows; preserve WebAuthn registration and server DELETE route.
- [x] Localize Two-Factor enable/disable/setup/OTP/recovery code workflows; preserve server endpoints and state.
- [x] Add security localization contract for routes, forms, and permissions.
- [x] Oxfmt/static quality، frontend contracts و build روی probe commit: success.
- [ ] exact-head CI روی Commit بعد از بازگرداندن workflow استاندارد.
- [ ] Browser QA, responsive RTL, Light/Dark, keyboard/focus and screen-reader.

## Settings Security validation
- [x] Security localization contract: 11 tests passed.
- [x] Frontend contracts: 339 passed / 0 failed / 0 skipped on probe commit.
- [x] PHPUnit SQLite, purchase integrity, workflow regression, migration rollback/reapply, static/Oxfmt, OpenAPI and Build: success.
- [x] PowerShell contracts, Growth suite, dependency audit, Assistant4 browser, Qwen and Piper: success.
- [ ] Confirm independent MySQL workflow completion.
- [ ] Re-run CI on stable exact-head after removing formatter probe.
- [ ] Browser/visual QA and accessibility acceptance for all Settings security flows.

## Security exact-head validation
- [x] Oxfmt/static quality, OpenAPI, Wayfinder and frontend build on `bb25743`.
- [x] Full SQLite suite, purchase integrity, workflow regression and migration rollback/reapply.
- [x] 339 frontend contracts and 11 Settings Security contracts.
- [x] MySQL 8.4 full Laravel suite and migration rollback/reapply.
- [x] Dependency audit, Assistant4 browser, Live Qwen and Live Piper.
- [ ] Dedicated Settings Playwright/axe QA at mobile/tablet/desktop, RTL/LTR and Light/Dark.
- [ ] Keyboard and screen reader review on Settings flows.

## Snapshot شمارش پیشرفت — 2026-12-14
- Checklist items: 38 checked / 49 unchecked (87 کل، 44% تکمیل چک‌لیست).
- UI pages: 12 مورد partial، 119 مورد هنوز در انتظار، 0 مورد پذیرفته‌شده کامل از 131.
- Components: 12 مورد تغییر partial، 74 مورد در انتظار، 0 مورد پذیرفته‌شده کامل از 86.
- آخرین exact-head CI کد روی `bb25743` موفق؛ Browser/Accessibility Settings همچنان باز.


## Settings Browser QA — validated on 3b77c41
- [x] Add isolated Settings Playwright harness with mock Inertia props and no mutating network requests.
- [x] Pass 8/8 Settings browser tests and 57 assertions; no skips.
- [x] Pass axe serious/critical WCAG 2.1 A/AA checks for tested Profile, Appearance and Security states.
- [x] Pass horizontal-overflow checks at 375px, 768px and 1440px.
- [x] Fix measured contrast failures in the account deletion warning, Appearance mode labels and Passkey authenticator badge.
- [x] Pass exact-head Quality, 339 Frontend contracts, Build and Dependency audit on 3b77c41.
- [ ] Complete keyboard traversal for every Settings control and manually review with a screen reader.
- [ ] Add screenshot baselines/pixel-diff across Light/Dark and responsive viewports.
- [ ] Exercise isolated mocked 2FA QR/OTP/recovery and WebAuthn registration/removal transitions without live credentials or mutations.
- [ ] Run a new MySQL 8.4 workflow for a later combined or backend-affecting slice; current Settings presentation-only commit did not trigger it.

Progress counters after this slice: 42 checked / 52 unchecked = 94 checklist items (about 45% checklist completion; not equal to full project completion).


## Follow-on Settings interaction QA — implementation added, validation pending
- [x] Add demo-only recovery-code and two-factor setup fixture states using the real production components.
- [x] Add Playwright reveal/hide and QR/manual-key to six-digit OTP navigation tests without submitting.
- [x] Capture deterministic page screenshots and upload the QA screenshot artifact from GitHub Actions.
- [ ] Pass the exact-head 10-test Settings browser suite, axe checks and screenshot artifact verification on `c46cc07`.
- [ ] Complete full keyboard traversal and a manual screen-reader review.
- [ ] Establish screenshot comparison baselines across Light/Dark and responsive viewports.

**Reconciled checklist count before this follow-on section:** 44 checked / 53 unchecked = 97 (about 45%). The earlier appended 42/52 figure was an arithmetic mismatch and is superseded.


## Mock 2FA browser correction cycle
- [x] Record first 10-test run result (7 passed / 3 failed / 0 skipped) and isolate all three causes.
- [x] Add Vite fallback retry, exact input selector and recovery-state diagnostics/screenshot in `88ca0d1`.
- [ ] Pass the exact-head 10-test browser suite on run `49400505753` and verify the full screenshot artifact.
- [ ] Verify 2FA fixture creates no POST/PUT/PATCH/DELETE request.

**Current checklist count after this section:** 48 checked / 54 unchecked = 102 items (about 47%). Page inventory remains 131 (119 pending / 12 partial / 0 accepted); component inventory remains 86 (74 pending / 12 partial / 0 accepted).


## Dashboard / Workspace directory design slice — 2026-12-14
- [x] Reorganize workspace search, sorting and family filters into a responsive directory toolbar.
- [x] Apply search consistently to personal, owned and collaborative workspaces.
- [x] Add an explicit no-results state and a reset-filters action.
- [x] Apply the selected sort order to shared workspaces as well as owned workspaces.
- [x] Refine WorkspaceCard hierarchy and the tenant switcher, quota notice, ownership request and empty-state surfaces using Lenya design tokens.
- [ ] Complete visual review in Light/Dark themes and mobile/tablet/desktop widths.
- [ ] Complete keyboard/focus and screen-reader review for the dashboard and workspace controls.
- [ ] Run the consolidated frontend, browser, accessibility, responsive and regression test stage after design implementation is complete.
- [ ] Complete the planned security review after the full design/development pass; preserve existing server-side authorization and ownership-transfer confirmation behavior.


## Workspace onboarding and branch management design slice — 2026-12-14
- [x] Replace legacy slate-gradient onboarding header with a token-based Lenya surface and clear step-by-step hierarchy.
- [x] Refine onboarding stepper, organization sections, review summary and form action surfaces.
- [x] Apply shared workspace quota and empty-state tokens globally so they remain consistent outside Dashboard.
- [x] Refine branch management header, quota/feedback surfaces, form, filters, list, pagination and delete-confirmation presentation.
- [x] Refine branch cards with consistent borders, surfaces and focus-within feedback.
- [ ] Review the complete onboarding flow and branch management page in Light/Dark and mobile/tablet/desktop.
- [ ] Complete keyboard and screen-reader review for all stepper and branch-management controls.
- [ ] Include both flows in the consolidated final test and security phase; no intermediate test execution.


## Workspace administration and branch subpages — 2026-12-14
- [x] Refine organization settings page header, form sections and review summary surfaces.
- [x] Refine workspace settings and archive warning surfaces.
- [x] Refine workspace member administration panels, member rows, empty states and status feedback.
- [x] Refine branch member management, role/assignment rows and filters.
- [x] Refine branch transfer form, item cards and transfer history surfaces.
- [x] Refine branch reporting filters, summary sections and comparison layouts.
- [ ] Review all updated Workspace pages in Light/Dark, RTL and responsive widths.
- [ ] Complete keyboard and screen-reader review for role selectors, membership actions, branch transfers and report filters.
- [ ] Include all these flows in the consolidated final tests and security review; no intermediate tests.


## Financial workspace foundations — 2026-12-14
- [x] Replace legacy green-gradient finance hero with a calm token-based surface across the shared financial command page.
- [x] Align shared financial cards, forms, navigation links and table surfaces with Lenya semantic tokens.
- [x] Migrate financial accounts page to the shared financial command surface.
- [x] Migrate budgets page to the shared financial command surface.
- [x] Migrate financial reports page to the shared financial command surface.
- [x] Apply the shared finance surface to the existing ledger page through its established root class.
- [ ] Continue remaining financial pages: balances, analytics, payables, receivables, cheques, bank reconciliation and tax invoices.
- [ ] Review financial displays in RTL, LTR technical values, Light/Dark and responsive widths.
- [ ] Run financial calculations, ledger, permissions, export and regression tests in the final validation phase.
- [ ] Complete the final financial authorization and tenant/branch isolation security review after design development.


## Financial page family consolidation — 2026-12-14
- [x] Apply the shared token-based finance surface to financial balances and analytics pages.
- [x] Apply the shared token-based finance surface to payables and receivables pages.
- [x] Migrate cheque register, aging and reminders pages from legacy Workspace gradient headers to the shared finance surface.
- [x] Migrate fiscal-memory administration to the shared finance surface.
- [x] Migrate tax invoice submission history to the shared finance surface.
- [x] Keep the dedicated cheque print template separate from application-shell styling.
- [ ] Complete the final financial UX review and all financial regression/accessibility/security checks after the remaining design work.


## Projects, manufacturing, payroll and operations — 2026-12-14
- [x] Apply the shared Workspace command shell to project detail and reporting pages.
- [x] Apply the shared Workspace command shell to manufacturing order detail.
- [x] Apply the shared Workspace command shell to payroll index, reports, components, contract revisions, corrections and time entries.
- [x] Unify all Workspace command-page headers on neutral Lenya token surfaces, including existing project/manufacturing overview pages.
- [x] Replace the legacy green-gradient operations live header, nav, cards, forms and tables with neutral Lenya surfaces.
- [x] Refine the operations dashboard hero and header.
- [ ] Review project, manufacturing, payroll and operations pages at all breakpoints and themes.
- [ ] Include project WBS/contract flows, manufacturing orders, payroll calculations, inventory/sales/purchase/shift workflows in the final test and security phase.


## Store, Gaming, Hospitality, Restaurant and Personal Finance — 2026-12-14
- [x] Align the Store overview and purchase-payment page with the shared Workspace command shell.
- [x] Reuse the token-based OperationsLivePage shell across Store catalog, inventory, sales, customers, orders, purchasing and cash-register flows.
- [x] Align Gaming and Hospitality live overview pages with the shared Workspace command shell.
- [x] Align Restaurant live overview and order page with the shared Workspace command shell.
- [x] Refine the shared Personal Finance shell used by dashboard, accounts, transactions, budgets, goals, recurring, calendar and reports.
- [ ] Continue remaining vertical subpages and admin/public/auth page families.
- [ ] Complete visual, responsive, RTL/LTR, keyboard and screen-reader review for all migrated verticals.
- [ ] Run consolidated business-flow regression and security tests in the final phase.


## Public, admin, navigation and remaining vertical/workspace shells — 2026-12-14
- [x] Apply the shared Growth admin surface to agent, campaigns, content, demos, experiments, industries, leads, media and plans pages.
- [x] Normalize Growth page headers, controls, cards and responsive hierarchy with Lenya tokens.
- [x] Extend token-based styling to workspace API tokens, data exchange/import, loyalty, SMS, webhooks and invitation acceptance.
- [x] Extend the shared Workspace shell to Gaming reservations/waitlist, Restaurant reservations, Store variants and shared operational reports.
- [x] Preserve existing re-export pages that already resolve to the canonical Gaming, Hospitality, Restaurant and Store live workspace components.
- [x] Extend the Personal Finance and authentication shells for native controls, keyboard focus and compact-screen spacing.
- [x] Add an accessible mobile navigation menu to the public landing header, including Escape dismissal and 44px touch targets.
- [x] Refine the app sidebar, active navigation, mobile sidebar sheet and Persian section label.
- [x] Improve AI full-screen keyboard focus and reduced-motion behavior without changing its distinct dark experience.
- [ ] Complete visual QA for all 131 pages, including responsive breakpoints, Light/Dark, RTL/LTR values, content density and reduced motion.
- [ ] Complete the consolidated test suite and security review as the final stage only.


## Final page inventory reconciliation and print previews — 2026-12-14
- [x] Reconcile all 131 React page files against the route/page inventory.
- [x] Confirm untouched pages use an established shared shell, canonical re-export, dedicated auth/settings layout or specialized screen.
- [x] Preserve canonical live page routing for Gaming, Hospitality, Restaurant and Store alias pages rather than duplicating presentation code.
- [x] Add screen-only Lenya preview styling to cheque print and payroll slip pages while retaining their print-specific layout and print utility classes.
- [x] Remove duplicate operations dashboard spacing introduced by the shell refinement.
- [ ] Complete per-page visual QA and functional interaction review.
- [ ] Run consolidated tests, then the defensive security review, as the final stage.


## Global controls and final shared-component pass — 2026-12-14
- [x] Unify Button, Input, Select, Toggle and Checkbox geometry with semantic control-radius tokens.
- [x] Raise shared interactive control targets to a 44px minimum where appropriate.
- [x] Normalize dialog/select surface radius and border tokens.
- [x] Apply the shared interactive color to native range sliders.
- [x] Respect reduced-motion preferences for the shared controls.
- [x] Reconcile the remaining route page exceptions, including dedicated print templates.
- [ ] Complete visual and interaction acceptance across all page families.
- [ ] Run the consolidated build/test phase and the defensive security review only after design/development is complete.


## Date picker and modal dismissal controls — 2026-12-14
- [x] Raise Persian calendar navigation, day cells, Today/Close actions and calendar trigger to 44px touch targets.
- [x] Add 44px close targets to shared Dialog and Sheet dismiss controls.
- [x] Add visible token-based focus rings to Dialog and Sheet dismiss controls.
- [x] Respect reduced-motion behavior for the new dismiss controls.
- [ ] Include these shared primitives in final keyboard, responsive and accessibility checks.


## Remaining shared primitive details — 2026-12-14
- [x] Align money entry shell and numeric input with neutral Lenya surfaces and 44px input height, including compact density.
- [x] Raise one-time-password slots to 44px.
- [x] Raise segmented toggle-group items and navigation menu controls/links to 44px minimum height.
- [x] Align Persian calendar popover surface/header with semantic tokens and accessible focus indication.
- [x] Ensure reduced-motion behavior for shared OTP, navigation and calendar controls.
- [ ] Include these primitive states in final responsive, keyboard and accessibility verification.


## Remaining shared menu and motion behavior — 2026-12-14
- [x] Apply semantic token surfaces to NavigationMenu content and viewport.
- [x] Add explicit keyboard focus styling to NavigationMenu triggers and links.
- [x] Ensure reduced-motion users do not receive OTP caret blinking or menu transition animation.
- [x] Increase breadcrumb link/current-page target geometry to the standard 44px control height.
- [ ] Verify menu focus, OTP entry and breadcrumb behavior in the final browser/accessibility stage.


## Actual public landing, dynamic Growth pages and generated content artifacts — 2026-12-14
- [x] Trace the real homepage route to `LandingController` and Blade layout, rather than treating the React welcome stub as the public root.
- [x] Apply Lenya semantic surfaces/typography to the real Blade header, hero preview, stats, ecosystem, feature/industry cards, solutions, flow demo, architecture, steps, FAQ, CTA and footer.
- [x] Apply the shared token-based public system to dynamic Growth industry landing pages and their lead form, validation, success dialog and consent banner.
- [x] Fix the portalled solutions mega-menu token styles and retain its existing open/close/focus behavior.
- [x] Add a keyboard skip link from the real public header to main content.
- [x] Normalize public Blade button sizes and mobile header action targets to 44px.
- [x] Repair literal escaped newline sequences in the generated content-artifact inline CSS.
- [x] Improve on-screen poster/catalog toolbar controls and focus states while keeping A4 print rules unchanged.
- [ ] Complete visual comparison for public landing Light/Dark, mobile/desktop, reduced motion and keyboard use.
- [ ] Complete dynamic industry landing form/device/consent browser review.
- [ ] Run the final test and security stage only after all implementation work is finished.


## Authenticated application chrome and navigation — 2026-12-14
- [x] Raise top navigation shortcuts, command center, tenant selector and user menu controls to the shared 44px geometry.
- [x] Add visible focus treatment to top navigation tenant/user controls and preserve active-route states.
- [x] Normalize workspace and branch native select switchers to Lenya semantic controls and 44px targets.
- [x] Align the sidebar-layout top bar, trigger and context selector with semantic surfaces.
- [x] Add a skip-to-main link to the authenticated application shell and ensure the main content target is focusable.
- [x] Localize account menu actions and improve icon alignment in RTL.
- [x] Clarify the keyboard shortcut for both Control and Command platforms.
- [ ] Verify keyboard, focus-return, workspace/tenant switching, command-center search and mobile layout in final browser QA.


## Alternate authenticated header layout and portalled navigation — 2026-12-14
- [x] Align the alternate AppHeader layout with the same Lenya surfaces and 44px targets.
- [x] Move its mobile sheet to the RTL-leading edge and style the portalled sheet by its own class.
- [x] Add accessible names/current-route states to the mobile and desktop navigation controls.
- [x] Add skip-to-main support to the alternate header layout.
- [x] Remove the inert search button that had no action or route.
- [x] Correct the public landing mega-menu portalled selectors so token styling and reduced-motion behavior apply after the panel is moved to body.
- [ ] Verify both app header variants and the public portalled menus in browser QA.


## Remaining authentication shell variants and root theme cleanup — 2026-12-14
- [x] Align the legacy Card auth layout with the shared Lenya auth panel, brand, heading and responsive frame.
- [x] Align the Split auth layout with the shared tokenized shell, surface panel and responsive mobile variant.
- [x] Replace hard-coded split-layout logo colors with the semantic interactive token.
- [x] Remove the duplicate dark-mode class directive from the global Inertia Blade shell.
- [x] Use the semantic canvas token for the initial application HTML background.
- [ ] Verify all three auth layout variants at compact widths, both color schemes and keyboard/screen-reader states.


## Shared auth and remaining UI primitives — 2026-12-14
- [x] Apply semantic states to account-deletion warning and blocked states without changing account deletion behavior.
- [x] Normalize passkey empty/list/registration surfaces and responsive passkey row layout.
- [x] Localize default feedback and spinner status copy in Persian.
- [x] Align password visibility button and input padding with inline-end so both RTL and LTR fields work.
- [x] Align form errors, text links, headings, app logo and appearance tabs to semantic tokens; appearance controls use 44px targets.
- [x] Respect reduced-motion preference in recovery-code reveal scrolling, spinner, navigation chevron and sheet/select portal animation.
- [x] Raise SelectItem and select scroll controls to 44px targets; localize the generic Sheet close label.
- [ ] Verify login/passkey/2FA, password visibility, ownership transfer confirmation, passkey removal, select menus and reduced-motion behavior in final browser QA.


## Dashboard semantic structure — 2026-12-14
- [x] Remove the nested page-level `<main>` from `dashboard.tsx`; the authenticated `AppContent` already provides the document's main landmark.
- [x] Localize the ownership-transfer success feedback to use the Persian term «فضای کاری» consistently.
- [ ] Keep Dashboard/Workspace/Organization/Branch acceptance partial until full route/role, responsive, RTL, Light/Dark, keyboard and screen-reader review is complete.
- [ ] Run dashboard browser and contract tests only in the final consolidated validation stage.


## Shared application landmark audit — 2026-12-14
- [x] Audit the 131 React page inventory for page-level `<main>` elements rendered inside the authenticated `AppContent` main landmark.
- [x] Replace redundant nested page-level main wrappers with neutral `<div>` wrappers across 66 affected pages, preserving existing class names, RTL direction, layout and page content.
- [x] Preserve the standalone public landing page main landmark; auth and AI entry pages that do not define nested main wrappers were left unchanged.
- [x] Include the cheque and payroll print-preview wrappers in the shared landmark correction while retaining their print-preview classes and utility classes.
- [ ] Keep visual/page acceptance, route-policy mapping, responsive, keyboard and screen-reader validation pending; this structural correction alone does not count as page redesign acceptance.


## Command-page touch target reconciliation — 2026-12-14
- [x] Raise mobile workspace and financial command-page buttons from 42.4px to the shared 44px minimum.
- [x] Raise financial header navigation links and finance prerequisite links to the shared 44px minimum.
- [ ] Verify all affected controls at compact widths and with keyboard focus during final browser/accessibility acceptance.


## Shared toggle touch target — 2026-12-14
- [x] Raise the shared Toggle and ToggleGroup item control minimum to 44px in the authenticated application shell.
- [ ] Verify all toggle variants, selected/disabled states and compact layouts during final browser/accessibility QA.


## Workspace member status contrast — 2026-12-14
- [x] Replace the remaining legacy light-on-dark hard-coded status text color in the neutral workspace member header with the semantic secondary-content token.
- [ ] Complete contrast measurement for all semantic status/alert variants in Light and Dark themes.


## Branch pagination touch target — 2026-12-14
- [x] Align branch list previous/next pagination links to the shared 44px touch target and semantic hover/focus surface tokens.
- [ ] Verify pagination at mobile/desktop widths, keyboard traversal and screen-reader announcements in final browser QA.


## Checkbox touch target — 2026-12-14
- [x] Expand the shared Checkbox interactive hit area to 44px while retaining an 18px visual checkbox mark.
- [x] Use semantic surface/border/interactive tokens and theme-aware indicator contrast for unchecked, checked and indeterminate states.
- [ ] Verify checkbox alignment in form rows, compact lists, keyboard focus, disabled/invalid states and screen-reader announcements in final QA.


## Workspace lifecycle confirmations — 2026-12-14
- [x] Replace the native browser confirmation for workspace restore with the shared accessible Dialog primitive.
- [x] Replace the native browser confirmation for workspace archive with the shared accessible Dialog primitive.
- [ ] Verify focus entry/return, Escape dismissal, destructive-action clarity, loading/disabled states and keyboard/screen-reader behavior in final browser QA.


## Checkbox validation state — 2026-12-14
- [x] Ensure invalid Checkbox state is visible on the centered visual mark in both unchecked and checked/indeterminate states.
- [ ] Verify error state contrast and assistive-technology announcement during final QA.


## Dashboard — بازطراحی شاخص و تجربهٔ iOS-inspired
- [x] بازچینی Hero با سلسله‌مراتب تایپوگرافی قوی، سطح هویتی تیره و کارت خلاصهٔ حساب مبتنی بر دادهٔ واقعی.
- [x] نمایش مجموع فضاهای در دسترس، کسب‌وکارها، شعب، فضای انتخاب‌شده و پلن جاری بدون داده یا نمودار ساختگی.
- [x] ارتقای Stat tiles، نوار فیلتر segmented، سطح جست‌وجو و radius/spacing برای تجربهٔ منسجم‌تر.
- [x] حفظ کنترل‌های موجود، WorkspaceTenantSwitcher، مسیرهای CTA، قابلیت‌ها، جست‌وجو، مرتب‌سازی و منطق فیلتر.
- [x] اجرای frontend contracts و production build روی exact source SHA `59dfdd96a940652fdc2e99e818f734633d0de0f0`؛ full CI run `49445514031` موفق شد.
- [x] اجرای Playwright Dashboard/Pricing و accessibility در CI؛ run `49445437225` موفق شد.
- [ ] بازبینی دستی Dashboard روی لپ‌تاپ مالک در 360px، 768px و 1280px+، RTL، Light/Dark، focus، keyboard و reduced motion.
- [ ] دریافت screenshot از محیط WAMP و تأیید مالک؛ تا آن زمان Dashboard همچنان partial است.
