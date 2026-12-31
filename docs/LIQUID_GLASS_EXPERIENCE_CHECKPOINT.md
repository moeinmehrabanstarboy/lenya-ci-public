# Lenya Liquid Glass Experience — Development Checkpoint

- Updated: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-liquid-glass-experience`
- Branch base / latest observed `origin/development` at mission start: `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`
- Latest observed `main` at mission start: `0339f608ea3055254128e7008210a1311838a14d` (not modified).
- Latest product/test HEAD before this checkpoint refresh: `235795aef87ecded2df8064b7bb8d0fffc794754` (Docs browser test retains the search reference through delayed navigation).
- Latest observed `development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`; latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current compare: 78 commits ahead and 6 behind current `development`; original mission base remains `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`. No synchronization, merge, rebase or cherry-pick was performed.

## Mission status

- Completed: Stages 1–6 — shared material system, shared primitives, authenticated shell, dashboard, responsive/mobile foundations and cross-product coverage including auth, settings, docs, public articles, admin, finance, operations, workspace-specialist, AI and Flame.
- In progress: Stage 7 — automated and manual validation. The repository inventory covers 180 React page files, but no claim is made that every page has been visually inspected in a browser.
- No backend/business logic, route, permission, tenant data contract or AI/WebGL runtime was intentionally changed.

## Delivered in Stage 1

- Added `resources/css/liquid-glass-system.css` with role-specific material tokens for controls, surfaces, panels and floating layers; separate light/dark glass tuning; layered ambient cyan/blue/violet lighting; highlight, reflection, border and shadow tokens; motion timing/easing; responsive blur; reduced-motion support; and a fallback for browsers without backdrop filtering.
- Loaded the new stylesheet from `resources/css/app.css`.
- Applied the ambient shell class to the existing shared header-layout shell in `resources/js/components/app-shell.tsx`; no routing, state, permission, tenant or backend behavior changed.
- Added a contract to `tests/Frontend/DesignSystem/lenya-design-system.test.mjs` for the foundational tokens, theme variants, responsive/reduced-motion behavior and fallback.
- The base is deliberately additive: semantic product colors and existing feature data remain the source of truth; material utilities are role-specific instead of applying one generic blur to every surface.

## Files changed

- `resources/css/liquid-glass-system.css` (new)
- `resources/css/app.css`
- `resources/js/components/app-shell.tsx`
- `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md` (append-only mission handoff)
- `docs/LIQUID_GLASS_EXPERIENCE_CHECKPOINT.md` (this file)

## Stage 1 commits

- `36c844cc97b4d9fad434b1b7f4ccb8b670e5f905` — add shared Liquid Glass material foundations.
- `d5108280c88ed45302e38d8efd4096d04bfeeef5` — load the foundation stylesheet.
- `5949c03a44c7ff98bf8d7263f7096d6bf6fc9d46` — apply the ambient shell class.
- `fb6f699249904da7a96c8817720379d213c9d066` — add design-system contract coverage.

## Validation status

- Latest implementation commit with code/test changes: `e51d9389758102bd077d7c28938a45fd50321bb9`; latest branch commit before this checkpoint refresh: `caef0e8e1527f80b68306bfb09b515fcfe6a66f6`.
- Static source audit at this commit: all seven Liquid Glass stylesheet layers are imported by `resources/css/app.css`; the new/extended Liquid Glass CSS files have balanced brace counts; the design-system contract contains seven Liquid Glass regression cases. These are source inspections, not an executed test suite.
- GitHub Actions on `e51d9389758102bd077d7c28938a45fd50321bb9`:
  - `security-audit` run `52863356514`: **success**. Both Composer and npm dependency-audit steps completed successfully.
  - `tests` run `52863356490`: **pending** at the last poll; the workflow returned no job records yet. No frontend/PHP test pass is claimed.
  - `operations-mysql` run `52863356508`: **in progress**. MySQL 8.4 service setup, PHP installation and migrations completed successfully; the full Laravel suite was still running. No suite conclusion is claimed.
- Local execution is not available in this session: a branch clone attempt failed because `github.com` could not be resolved. Consequently Node contracts, TypeScript, Oxfmt, production build and local PHPUnit were not executed here.
- No real browser instance is available for visual acceptance in this session. RTL/LTR, Light/Dark, desktop/tablet/mobile, touch, keyboard, WCAG 2.2 AA and GPU/performance review remain unverified.
- Do not infer success from pending or in-progress workflows.

## Remaining validation work

- Execute `npm run test:frontend:contracts`, `npm run check`, `npm run types:check`, `npm run build`, `npm run format:check:changed` and targeted Laravel/PHP suites in a network-enabled checkout.
- Resolve the pending `tests` workflow and complete the running MySQL 8.4 workflow; investigate and fix evidence-backed failures, then rerun the affected checks.
- Browser acceptance still required for the AppShell, settings/auth/public/article/admin/finance/specialist pages and AI/Flame overlay across RTL/LTR, Light/Dark, desktop/tablet/mobile, touch, keyboard and reduced-motion.
- WCAG 2.2 AA contrast/focus/semantics, dependency/XSS/CSRF checks beyond the successful dependency audit, CSS rendering, bundle/performance/GPU compositing and memory remain unverified.

## Architectural decisions

- Keep application behavior, Laravel routes/controllers, server validation, Inertia navigation, permissions, role/tenant boundaries, AI/Flame and real server-provided data untouched.
- Extend the existing Lenya design system instead of replacing its semantic color tokens.
- Use distinct material roles: controls are tighter/less blurred; content surfaces use moderate blur; panels and floating surfaces use deeper blur, specular highlights and layered shadow.
- Prefer CSS layered gradients and semantic data-slot selectors for shared components. Avoid changing business behavior in primitive TSX files unless a stable styling hook is required.
- Preserve the existing 44px interactive target contract, keyboard focus, reduced motion, RTL and LTR.

## Stop/resume protocol

On every continuation: re-read this file, re-check the branch ref and compare with `development`, inspect current changes/commit list, then continue from the first incomplete stage. Never rewrite a newer branch head or discard user commits. Keep `main` untouched. Do not merge, rebase, cherry-pick or open a PR without explicit authorization.

## Exact next action

Continue Stage 7 from the current `feature/lenya-liquid-glass-experience` ref without synchronizing with `development`: poll runs `52863356490` (tests) and `52863356508` (MySQL), inspect any failure logs/steps, correct only verified failures, and rerun affected workflows. Then execute frontend contracts, TypeScript, Oxfmt, build and targeted PHP checks in a network-enabled checkout; finish with real browser/accessibility/performance acceptance and update both checkpoints with exact results.


## Stage 2 — shared primitives (2026-12-30)

- Implementation HEAD before this checkpoint refresh: `51a149488194b33cc2ed43d264655536d2e31021`.
- Added `resources/css/liquid-glass-components.css` and loaded it after the existing stylesheets from `resources/css/app.css`.
- Shared Button now has layered specular sheen, refined border/shadow, lift on hover, physical press response, semantic focus ring and reduced-motion behavior without changing its variants or event semantics.
- Shared inputs, textareas and Select triggers use the control material with hover/focus/invalid/disabled states. The project’s required 44px target contract remains in place.
- Shared Cards, Dialogs, Sheets, Dropdowns, Select popups, tooltips and Sonner toasts now use role-specific surface/panel/floating materials, layered gradients, specular highlights, shadow depth and backdrop saturation. Dialog/sheet overlays add restrained blur; mobile dialogs respect viewport and safe-area bounds.
- Checkbox, radio and toggle controls receive bounded press feedback and selected-state depth. No React primitive logic, server validation, permission flow, route, or tenant logic was modified.
- Added regression assertions to the existing design-system contract for the material selectors, press/focus feedback, invalid states, safe areas, reduced motion and fallback handling.
- Files changed in Stage 2: `resources/css/liquid-glass-components.css` (new), `resources/css/app.css`, `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`.
- Stage 2 commits: `bb2a400d4dc358dec9667e4c4fd41104f5bc24a3` (shared primitive styles), `a88de1e0e96ea6361fb4d1641458e9fa43e8e42a` (stylesheet import), `51a149488194b33cc2ed43d264655536d2e31021` (contract coverage).
- Branch compare: 9 commits ahead, 0 behind the initial development base. Current observed development remains `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- Exact-HEAD Actions at the last poll: tests run `52861654574`, security audit `52861654512`, and MySQL run `52861654496` all pending. No passing result is claimed. Local Node tests, TypeScript, Oxfmt, build and visual browser review have not been run.
- Next: Stage 3 — refine the shared authenticated shell, header, workspace rail, command/notification surfaces and mobile dock with floating spatial layers, preserving collapse, navigation, workspace-switch and notification behavior.


## Stage 3 — authenticated application shell (2026-12-30)

- Implementation HEAD before this checkpoint refresh: `a18862efbea2b20f61ba5f972150fb1864b4da80`.
- Added `resources/css/liquid-glass-shell.css`, imported after the shared component styles from `resources/css/app.css`.
- Applied spatial glass layers to the sticky top navigation, page-context header, workspace selector/tenant/user controls, workspace rail and context card, current navigation group/item, command center sheet/hero/search/result cards, notification trigger/menu/rows and the floating mobile dock.
- Desktop navigation and workspace rail use different transparency, blur and edge-highlight levels; the command center and notifications use floating materials; the mobile dock has a higher-depth floating treatment, touch press feedback and safe-area-aware insets.
- Reduced-motion and no-backdrop-filter fallbacks are included. Existing responsive navigation visibility and grid/position rules remain authoritative.
- No navigation component, Inertia state, workspace switching, permission filtering, sidebar collapse logic, command action, notification state or API behavior was changed.
- Files changed in Stage 3: `resources/css/liquid-glass-shell.css` (new), `resources/css/app.css`, `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`.
- Stage 3 commits: `66df93049cd21110be19dae9410a8db421e16737`, `9df5c23b7edaf4bc902400c62224d4c31e6f05f0`, `a18862efbea2b20f61ba5f972150fb1864b4da80`.
- Branch compare: 14 commits ahead, 0 behind initial development base. Current observed development base remains `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`; main remains `0339f608ea3055254128e7008210a1311838a14d`.
- CI: exact current HEAD `a18862ef...` has tests run `52861867216` pending, MySQL run `52861867215` pending and security audit `52861867267` queued. Stage 1 tests/MySQL runs were cancelled while subsequent commits superseded them; Stage 1 security audit succeeded. Stage 2 security audit succeeded, tests run was cancelled, and MySQL run remained in progress at the last poll. These outcomes do not establish full validation.
- Local frontend contract execution, PHP suite, TypeScript, Oxfmt, production build and visual/browser review remain unverified.
- Next: Stage 4 dashboard surfaces (hero, workspace cards, statistics, activity/profile, filters, tables, empty/loading states) using layered card roles and existing real data.


## Stage 4 — dashboard surfaces (2026-12-30)

- Implementation HEAD before this checkpoint refresh: `70ea6af43a13e555505df842f1248ab93e9d091e`.
- Added `resources/css/liquid-glass-dashboard.css` and imported it from `resources/css/app.css`.
- Applied distinct dashboard materials to the hero and its actions, account/plan strip, statistic cards, workspace directory toolbar/search/sort/filters/cards, empty/security surfaces, personal profile, achievement controls, active workspace summaries, quick access and activity calendar.
- Kept dashboard information hierarchy and actual server-owned data intact. Activity calendar intensity levels, selected-day outline, selected achievements and current filter state are styled via existing semantic attributes rather than recalculated or fabricated.
- Mobile adjustments retain the existing dashboard grid and container queries while tuning ambient lighting/material strength for small screens. Focus-visible, reduced-motion and unsupported-backdrop-filter fallback are included.
- No dashboard TSX, data contract, filter/search/sort behavior, layout-builder state, Inertia prop, route or server logic was changed.
- Files changed in Stage 4: `resources/css/liquid-glass-dashboard.css` (new), `resources/css/app.css`, `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`.
- Stage 4 commits: `7af86bb2fdfa4085e04e8fdf75c4763ba60c6d3b`, `8ec010d58d5c087eda959d3b7f4f048e3f3dd322`, `70ea6af43a13e555505df842f1248ab93e9d091e`.
- Repository-level source inspection check: dashboard CSS has balanced braces (0 net), the four Liquid Glass stylesheets are imported, and the dashboard contract now contains the Stage 4 assertions. This is a static source check, not an executed frontend test.
- Exact-HEAD Actions for `70ea6af43a13e555505df842f1248ab93e9d091e`: tests run `52862129128` pending, MySQL run `52862129034` pending, security audit run `52862129106` queued. No test/build/security pass is claimed from those in-progress states. Earlier Stage 3 runs were pending at last poll.
- Current observed development remains `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`; main remains `0339f608ea3055254128e7008210a1311838a14d`. Compare before checkpoint refresh: 19 commits ahead, 0 behind. Neither base branch was modified.
- Local Node/PHP tests, TypeScript, Oxfmt, production build and visual/browser review remain unverified.
- Next: Stage 5 mobile-first refinement across responsive shell/panels/forms/tables/drawers and safe-area handling without reducing glass fidelity or changing desktop behavior.


## Stage 5 — responsive and mobile-first Liquid Glass (2026-12-30)

- Implementation HEAD before this checkpoint refresh: `b3ed236fa753d0bfb1878669915b85c8d5873d7a`.
- Added `resources/css/liquid-glass-responsive.css` and imported it after the dashboard layer in `resources/css/app.css`.
- Refined mobile/compact command center sizing and scrolling, dialog widths/heights, sheet side/bottom layouts, dropdown/select/popover bounds, notification menu sizing, input sizing, textareas, interactive targets, mobile page padding, dock clearance, toast safe-area offset and narrow-screen header/dock spacing.
- Mobile text/date/search/select inputs use a 16px font size to avoid browser auto-zoom. Interactive controls preserve or exceed 44px targets and have touch-specific press feedback.
- Added the explicit `data-side={side}` attribute to the shared Sheet content primitive. This makes its already-selected side available to responsive CSS without changing the open/close state, portal, navigation or business behavior.
- Existing mobile Dock and workspace rail responsive breakpoints remain authoritative. Safe-area insets, dynamic viewport height, coarse-pointer behavior, reduced-motion and unsupported-backdrop-filter fallback are covered.
- Stage 5 files changed: `resources/css/liquid-glass-responsive.css` (new), `resources/css/app.css`, `resources/js/components/ui/sheet.tsx`, `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`.
- Stage 5 commits: `d6fc250b916e717551830222f77b9d1a810b577f`, `035b3b340009150fdfb213457a685c128c32edf7`, `159d0096dabd0e87d5698800e2fd500bba3649a0`, `1b4238df34eb75d9f86f9eb7c6e8e473e65c14bc`, `24d7e0d3345d45d28eac9af051a4134b01cc2832`, `b3ed236fa753d0bfb1878669915b85c8d5873d7a`.
- Static source checks: responsive CSS has balanced braces; app stylesheet imports the responsive layer; Sheet exposes `data-side`; contract source includes the matching assertion. These are source inspections, not an executed test suite.
- Exact-HEAD Actions: security run `52862422293`, MySQL run `52862422233`, tests run `52862422248` were pending at the last poll. No pass is claimed.
- Development drift: `development` advanced from the mission base `64fc653eaccf9cd228c98ce4066a4f86be7f2de8` to `720b61babe3417fa68e2c9b4464b2db5aac28284` via three commits: `928f42bd26439b00ad9f818279ca001310f7166b` (duplicate app sidebar fix, `resources/js/app.tsx`), `3a791aef3662f11c3f291cff7ead5c130a341da2` (checkpoint documentation), and `720b61babe3417fa68e2c9b4464b2db5aac28284` (Club navigation regression contract). The mission branch does not contain those commits; no merge/rebase/cherry-pick or other sync was attempted.
- Current compare before this checkpoint refresh: mission branch 27 commits ahead and 3 behind current development. `main` remains `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed by this mission.
- Local frontend/PHP tests, TypeScript, Oxfmt, production build, browser acceptance and accessibility/performance audits remain outstanding.
- Next: Stage 6 — product-wide page audit and migration of authenticated, settings, finance, specialist, public, auth and admin surfaces. Start with a route/style inventory, then apply shared material roles through CSS without changing page behavior.

## Stage 6 — product-wide page coverage and AI/Flame (2026-12-30)

- Implementation HEAD before the atomic checkpoint refresh: e51d9389758102bd077d7c28938a45fd50321bb9.
- Repository inventory at this point: 180 React page files and 34 CSS files. Page groups: admin 20, AI 1, announcements 1, articles 2, auth 7, club 7, dashboard 1, docs 2, features 1, invitations 1, missions 1, plans 2, settings 7, tenancy 1, verticals 55, welcome 1, workspaces 70.
- Added resources/css/liquid-glass-page-coverage.css: role-based surfaces for authenticated/public backgrounds, auth shells and panels, settings rail, docs header/navigation/cards, public article shell, admin/intelligence hero surfaces and specialist headers for financial/growth contexts. Added semantic class hooks to resources/js/layouts/public-article-layout.tsx only; no route or rendering logic was changed.
- Added resources/js/components/ai/liquid-glass-ai.css, imported after the existing component styles by both lenya-ai-experience.tsx and assistant-floating-panel.tsx. The dedicated AI shell, sidebar/nav, mode Dock, speech bubble, chat panel, floating Flame panel, mode controls and avatar settings now use layered spatial glass while preserving the original dark AI color identity and 3D avatar scene.
- Added resources/css/liquid-glass-specialist.css with high-specificity role-aware overlays for operations pages, financial command and personal-finance screens, workspace command/onboarding, admin console, intelligence center and growth-agent surfaces. This specifically handles existing local CSS rules that otherwise override generic material selectors.
- Shared base components continue to cover the 55 vertical pages and most workspace pages without duplicating styles per route; lenya-club.css already had its own separate Liquid Glass implementation and was not rewritten.
- No backend/controller/routes, server validation, permissions, role/tenant logic, business data contracts, Inertia page props, AI API behavior or WebGL/Visi runtime logic was changed.
- Stage 6 files changed: resources/css/liquid-glass-page-coverage.css (new), resources/css/liquid-glass-specialist.css (new), resources/css/app.css, resources/js/layouts/public-article-layout.tsx, resources/js/components/ai/liquid-glass-ai.css (new), resources/js/components/ai/lenya-ai-experience.tsx, resources/js/components/ai/assistant-floating-panel.tsx, tests/Frontend/DesignSystem/lenya-design-system.test.mjs.
- Stage 6 commits: 84e74f4377ae29f08d09d60f2f2e545289e6f5d1, c56da0ba99ac1516ca5616a201a574d616896570, 449db4ff2775d9d9b1ef0f3bb893c4ed044b2636, 3125435152963c8271e2f7646ae93ca0b60e4a49, d873e4e7f8bdeb1835de5b0a5b713c9657ae114f, a87817688b0b592996a8352bb7adb21b005fa17b, 820aea898c65ce65c6f9d6d0157300ef03bd3cba, 0f8e16a314a0f31c4669c7d0122182e8ac33bf03, aad26a2583be884d1298c9acb3b10aa1b8d94e11, e51d9389758102bd077d7c28938a45fd50321bb9.
- Source checks at exact implementation HEAD: AI CSS fetched with expected 19,460 characters and balanced braces; page-coverage and specialist CSS brace balance was 0; app.css imports all seven Liquid Glass layers; both AI components import the dedicated AI material; test source includes Stage 6 AI/Flame and specialist coverage assertions. These are static source inspections, not an executed local test suite.
- Exact-HEAD Actions for e51d9389758102bd077d7c28938a45fd50321bb9: tests run 52863356490 pending; MySQL run 52863356508 in progress; security audit run 52863356514 completed successfully. Only the security audit is green; no tests/build pass is claimed.
- Concurrent development drift from the mission base consists of six commits: 928f42bd26439b00ad9f818279ca001310f7166b (duplicate app sidebar fix), 3a791aef3662f11c3f291cff7ead5c130a341da2 (checkpoint), 720b61babe3417fa68e2c9b4464b2db5aac28284 (Club regression contract), 377d9105ddc169b1c381aa868bc94ac00757cca7 (fix Club contract parsing), a424437b7efec8ca5fef1174da50d5ef9bc14298 (repository Oxfmt), and 0304f2c805c1b399cf6a7bb1fc02e967c5869e9a (Club validation checkpoint).
- Current observed development: 0304f2c805c1b399cf6a7bb1fc02e967c5869e9a; mission branch compares 39 commits ahead and 6 behind. This drift is intentionally not synchronized; no merge/rebase/cherry-pick has been done.
- Current observed main: 0339f608ea3055254128e7008210a1311838a14d, unchanged.
- Next: Stage 7 final validation. Page-by-page visual/browser acceptance remains outstanding and must not be reported as completed.

## Stage 7 — validation and evidence-backed test correction (2026-12-30)

- Latest product implementation HEAD: e51d9389758102bd077d7c28938a45fd50321bb9.
- Current branch HEAD: d6ecba06ddb2a4874c5b7e441ab9d23059135415.
- tests.yml was extended on this feature branch only:
  - 80eec299686a61bec1b711e6fa4ec236bfd23920: run vp fmt --check for changed frontend files since mission base, then generate Wayfinder and run quality checks.
  - 31d513aa4d3838f591e5d2a295824459d6b9824a: run npm run types:check after Wayfinder generation.
  These workflow steps do not write formatter output or push to other branches.
- Exact PHP failure from implementation run 52863356490: the full SQLite PHPUnit suite completed 2,426 tests / 28,382 assertions with 2 failures and 37 skips. Both failures were in ChequeManagementTest and only compared SQLite numeric-column string representations (440 / 550) to fixed-scale strings (440.0000 / 550.0000). The corresponding test file blob was identical on the mission base, the feature branch and current development (7ff881014f78d2142bd45a704642d6484f3536ea), so the assertion mismatch predates the Liquid Glass work.
- Corrected only those two test assertions in tests/Feature/Financial/ChequeManagementTest.php to compare numeric values using assertEqualsWithDelta(..., 0.0001). No financial service, schema, backend logic or production behavior changed. Fix commit: d6ecba06ddb2a4874c5b7e441ab9d23059135415.
- Actions after the test-only fix, exact HEAD d6ecba06ddb2a4874c5b7e441ab9d23059135415:
  - tests run 52864895954: pending; no job result returned at last poll.
  - operations-mysql run 52864896013: in progress; service container initialization was in progress; full suite not yet started.
  - security-audit run 52864896088: in progress; Composer audit step succeeded and npm audit was still running.
- Previous security audit run 52863356514 on implementation HEAD e51d9389758102bd077d7c28938a45fd50321bb9 completed successfully (Composer and npm audit both successful).
- Previous tests run 52864546406 on workflow-only HEAD 31d513aa4d3838f591e5d2a295824459d6b9824a was in progress at the last poll; it is superseded by the new exact-HEAD run. The old implementation test run was cancelled after the failure above.
- Local execution limitation remains: a container clone attempt failed DNS resolution for github.com; local PHPUnit, frontend contracts, TypeScript, Oxfmt and Vite build were not run. No browser runtime is available in this session.
- The CI source audit for the 131-page acceptance inventory reported 820 registered routes, 0 unresolved controller actions, 114 mapped pages, 17 unmapped module/page aliases, 16 alias-only mappings, 1 intentionally legacy-unrouted welcome page, and 0 unresolved render targets. This does not constitute visual inspection of all 180 React pages.
- Browser visual acceptance, RTL/LTR, Light/Dark, desktop/tablet/mobile, touch/keyboard, screen reader, WCAG 2.2 AA, performance/GPU and memory checks remain outstanding.
- Current development: 0304f2c805c1b399cf6a7bb1fc02e967c5869e9a; current main: 0339f608ea3055254128e7008210a1311838a14d. Feature branch is 46 ahead / 6 behind current development. Neither base branch has been changed or synchronized.
- Exact next action: poll runs 52864895954, 52864896013, and 52864896088; inspect failed steps, correct only verified issues on this feature branch, then update both checkpoints with final outcomes. Do not merge or rebase.


## Stage 6 extension — marketing and pricing (2026-12-30)

- Added `resources/css/liquid-glass-marketing.css` (545 lines) and loaded it from `resources/css/app.css`.
- Applied separate marketing material roles to the landing header/navigation, hero/CTA surfaces, mobile navigation, public plans/cards, plan comparison, FAQ disclosure panels and trust/feature surfaces; maintained the existing content and plan data contracts.
- Updated `resources/js/pages/plans/public.tsx` with semantic styling hooks for the public FAQ and plan surfaces; no price calculation, billing interval, subscription state, plan permission or registration behavior changed.
- Added marketing/pricing regression assertions in `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`; later assertion correction ensures the reduced-motion media query is tested as a literal source fragment.
- Stage 6 marketing commits: `68fa497148ef388380e560bec5029a8b4209b4c8`, `d44814b429c347f8cd386c0ea4635495967ea200`, `c3b0a085b1597d8f5c719b556232f44c6840c8a2`, `ce0dc373e956b36f2a6a654e0d9470ac47c530ad`.
- Branch-specific browser QA activation commits: `82cf6559196aff268c0204b6bf173639dcad6da4`, `765f3c8596bd2a51e5ac69a3a2a6bfc8ea1dcf4d`, `fe115515ee112adafa677da6c354a08f309499f9`, `184d4c6645174d5ee834ab2006df04e877e2057c`, `6dbfe8933b6341b7d9c246872fd7f92c4146c6d5`, `aafec065ea8216b8762905604d6d72b0892970b2`.
- Five existing read-only/QA workflow groups were enabled for this mission branch only: 131-page Axe/keyboard acceptance, Settings browser, Workspace/Dashboard/Pricing browser, Docs browser and AI browser. UX131 concurrency is branch-specific. We did not enable the Faki/PWA workflow because it contained auto-format/push behavior targeting another branch.

## Stage 7 — browser QA findings and evidence-backed corrections (2026-12-30)

- First browser results exposed the following:
  - FAKAP run `52865553483`: 9/11 subtests passed. Axe found the dashboard brand link's accessible name omitted visible `LENYA WORKSPACE OS`; the compact-sidebar locator used an outdated label.
  - Docs run `52865559611`: 6/7 subtests passed; first navigation to `/docs` timed out while waiting for `DOMContentLoaded`; later Docs scenarios passed.
  - AI run `52865566151`: 13/14 subtests passed. The test looked for localStorage key `lenya.ai.flame-launcher.position.v1`, while the current launcher implementation uses `...position.v2`.
  - Settings run `52865545946`: 9/12 subtests passed. Long confirmation dialogs clipped their footer actions because the shared glass dialog/sheet surface used `overflow:hidden`.
- Corrected only verified issues:
  - `resources/js/components/app-top-navigation.tsx`: accessible name now contains the visible brand text before the translated dashboard action. Commit `d2f04edcc60b3ed0f29dca84cc4977ce1bd5ede7`.
  - `tests/Browser/Fakap/fakap.browser.test.mjs`: updated the stale collapse-button locator to the real accessible label `جمع‌کردن سایدبار`. Commit `78eab9d04fb20b5ae00653a533248e50c41c4fd0`.
  - `tests/Browser/Assistant4/assistant4.browser.test.mjs`: updated the launcher-position key assertion from v1 to v2, matching current production code. Commit `35a77e559ae791309a03da18dd52471a7c6c5536`.
  - `tests/Browser/Docs/docs.browser.test.mjs`: navigation now waits for initial response commit and then explicitly waits for visible `.lenya-docs` shell, so slow DOM resource completion does not mask shell availability. Commit `d3d1bbcca85d29b3cf5653dc3b30f266983d2bef`.
  - `resources/css/liquid-glass-components.css`: Dialog and Sheet surfaces now have viewport-bounded max-height, vertical scrolling, overscroll containment and stable scrollbar gutter; reflection pseudo-elements retain rounded corners. Commit `aed8edfd4429da81d861441c56689a0900d80b98`.
  - `tests/Frontend/DesignSystem/lenya-design-system.test.mjs`: added contract checks for overlay scrollability and viewport bounds. Commit `8b5f9a5908541c905c30bc12a12fb759277cd882`.
- Latest exact branch HEAD: `8b5f9a5908541c905c30bc12a12fb759277cd882`. Current observed `development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`; current `main`: `0339f608ea3055254128e7008210a1311838a14d`; compare 66 ahead / 6 behind. No merge, sync, rebase, cherry-pick or PR.
- CI status at last poll:
  - Dependency audit `52866379626`: **success** (Composer and npm audit).
  - Core tests/quality `52866379584`: in progress; quality job had started, Oxfmt/TypeScript/frontend contracts/build still to complete; separate legacy format job is intentionally skipped because it is restricted to two unrelated Assistant 4 PR heads. Liquid Glass branch-specific Oxfmt and TypeScript checks run inside quality.
  - MySQL 8.4 `52866379705`: in progress during service container initialization; full migrations/test suite not yet reported.
  - Workspace/Dashboard/Pricing browser rerun `52866370583`: in progress.
  - Settings browser rerun `52866370679`: pending.
  - UX131 page acceptance `52866370546`: in progress.
  - AI browser rerun `52866191040`: in progress.
  - Docs browser rerun `52866198112`: in progress.
  - Earlier failed runs remain failed and are recorded as superseded; no success is claimed until the replacement run completes.
- Local test/build execution remains blocked by DNS resolution when trying to clone GitHub. Hosted GitHub Actions provide the current test evidence; no local Node/PHP/TypeScript/Oxfmt/Vite run is claimed.
- Full visual acceptance for all 180 React pages, manual desktop/tablet/mobile matrix, LTR matrix, WCAG contrast/screen-reader review beyond Axe smoke, GPU/memory/performance review remain outstanding.

## Latest status — 2026-12-30

- Progress estimate: 80% overall. Stages 1–6 are implemented; Stage 7 validation is in progress and the mission is not complete.
- Latest code/test HEAD checked: `235795aef87ecded2df8064b7bb8d0fffc794754`.
- Latest `development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`; latest `main`: `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed. Branch is 78 ahead / 6 behind development; no sync, merge, rebase, cherry-pick or PR.
- Exact-HEAD security audit `52868184048`: success (Composer and npm audit).
- Exact-HEAD Docs browser `52868184021`: in progress.
- Exact-HEAD full tests `52868184018`: pending at last poll.
- Exact-HEAD MySQL 8.4 `52868184146`: in progress; earlier MySQL run `52866807851` had one visible failed case, `BankReconciliationTest::ignored bank transaction can be restored with complete audit history`, but was cancelled before a completed suite result. Root cause remains unverified and is a validation blocker.
- Settings browser `52867635581`: success on commit `2deee4693994afab009f7328985331a81bfdb9d3`.
- Workspace/dashboard/pricing browser `52866938331`: success on commit `7569448081003c7a1000c60186ed54c339a770f4`.
- UX 131-page acceptance `52867642912`: in progress on older commit `1827fc934a3ea350ed6091061ed1cdb091a5cd90`; result is not yet a current-HEAD pass.
- Docs browser test fixes since previous checkpoint: `cbf8e5ab352666e849a2a637218c8f0993eb2c3e` stabilizes theme/search/navigation/feedback assertions; `2269a2644cb62a3a4f05db68fa2ea246bdcf3c62` waits for Inertia initialization; `235795aef87ecded2df8064b7bb8d0fffc794754` keeps the search locator through delayed navigation. The previous Docs run exposed a real async-hydration race and a stale locator failure; fresh exact-HEAD run is pending/in progress.
- The Docs UI feature code was not changed during this remediation; only its browser readiness and test interactions were adjusted. Backend business logic and permissions were not altered.
- Local test/build/browser execution remains unavailable because the session cannot resolve GitHub for a local clone. Hosted Actions are the only current executable test evidence.
- Remaining: obtain full exact-HEAD SQLite and MySQL results; complete Docs browser suite; complete current-HEAD UX131 browser acceptance; investigate the one historical MySQL BankReconciliationTest failure; run AI browser validation, full TypeScript/Oxfmt/Vite checks, broader desktop/tablet/mobile, LTR/RTL, accessibility, performance/GPU and memory checks. Full visual review of all 180 React pages has not been completed.

## Exact next action

Poll exact-HEAD runs `52868184018`, `52868184146`, and `52868184021`; inspect complete logs for failures. Re-run UX131 against the latest branch HEAD after these checks, then complete AI browser and remaining cross-device/accessibility/performance checks. Investigate the BankReconciliationTest case on the same current revision before declaring backend validation complete. Keep `development` and `main` untouched; do not merge/rebase/cherry-pick/open a PR.


## Latest continuation checkpoint — 2026-12-31 00:49 UTC

### Git state
- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-liquid-glass-experience`.
- Code HEAD before this checkpoint update: `2f46a780ad41878b589a94547243e9e9784275b4`.
- Mission base / merge base: `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`.
- Latest observed `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 98 commits ahead and 40 commits behind `development`; no rebase, merge, cherry-pick, PR creation or PR merge has been performed. `main` and `development` remain untouched by this mission.
- Merge-preparation blocker: both branches changed `resources/css/app.css` and `docs/DEVELOPMENT_CHECKPOINT.md` since the common base. `development` also contains 40 later commits (including calendar Liquid Glass work). This feature branch must not be described as merge-ready until the two overlapping files and the 40-commit divergence are reconciled under explicit authorization.

### Implementation completed / corrected in this continuation
- Liquid Glass foundations, shared materials, responsive layers, application shell, dashboard, specialist workspaces, AI/Flame, landing and public pricing layers remain implemented from Stages 1–6.
- Public landing and pricing gained role-specific semantic hooks and a dedicated `liquid-glass-marketing.css` layer, including mobile navigation, ecosystem surfaces, pricing cards, comparison and FAQ.
- Shared user identity supports `showName`; the compact top-navigation avatar uses `showName={false}` so the button's accessible name is not contradicted by clipped visible text. Other `UserInfo` call sites retain their default visible name.
- Logo text is hidden from assistive technology as visual decoration and a stable `sr-only` label supplies `LENYA WORKSPACE OS`.
- Data Exchange record text now uses semantic foreground colors; payables aging and payroll employee tables are keyboard-scrollable labelled regions.
- Ignore/restore bank transaction operations now lock the corresponding bank-account row inside the existing transaction before validating branch scope. This fixes the MySQL regression's explicit row-lock expectation without changing financial calculations or permission rules.
- The formatter assertion using an over-escaped JSX closing-tag regex was replaced with literal string assertions. The Liquid Glass formatter artifact marker now uses a correctly written SHA line.

### Verified test evidence
- SQLite full Laravel suite on commit `66b0a4ee0aa54a70438087af533ce686516e9bf2`: passed, 2,426 tests, 28,390 assertions, 37 skipped.
- SQLite purchase-receipt integrity tests: passed (6 tests, 56 assertions).
- SQLite workflow regression tests: passed.
- SQLite migration fresh / rollback / reapply sequence: passed.
- The same overall `tests` workflow failed after those PHP checks at Oxfmt because the malformed Regex in `lenya-design-system.test.mjs` could not be parsed. The test was repaired in `7c64c751637acb8ef5282bb90fd7ed04aa8cd9f5`; workflow marker fix is `2f46a780ad41878b589a94547243e9e9784275b4`. Exact-HEAD TypeScript, frontend contracts and production build therefore remain unverified until the new queued run completes.
- Security audit on `7c64c751637acb8ef5282bb90fd7ed04aa8cd9f5`: passed (Composer and npm audit).
- Workspace/dashboard/pricing Playwright acceptance on `0be3ea14f90944d60f40b8d6cfe2f33997d872d7`: passed.
- AI browser and approval lifecycle after the Flame storage-key v2 correction on `35a77e559ae791309a03da18dd52471a7c6c5536`: passed.
- Docs browser acceptance on `235795aef87ecded2df8064b7bb8d0fffc794754`: passed.
- Settings browser acceptance on `2deee4693994afab009f7328985331a81bfdb9d3`: passed.
- Previous UX131 run on `62d77f455a05aefcd7a548f7c6e4eff0c01509fe`: all 131 pages mounted, zero browser/runtime errors, zero horizontal overflow and zero route guard failures, but 244 repeated Axe `label-content-name-mismatch` violations came from the compact user trigger. The avatar-only change is in `0be3ea14f90944d60f40b8d6cfe2f33997d872d7`; UX131 run `52872689063` is still in progress and must be inspected before accepting the fix.
- MySQL 8.4 run `52872844677` on `7c64c751637acb8ef5282bb90fd7ed04aa8cd9f5`: migrations passed; full Laravel suite is still running. The three-step rollback/reapply remains pending after the full suite.
- SQLite suite run `52873186604` at `2f46a780ad41878b589a94547243e9e9784275b4`: queued/pending at last poll.
- No local clone/build/browser execution was available in this session; hosted GitHub Actions is the source of executable evidence.

### Remaining blockers before merge review
1. Obtain exact-current-HEAD Oxfmt success, TypeScript check, frontend contracts and production build.
2. Complete MySQL 8.4 suite including the bank ignore/restore lock regression and migration rollback/reapply.
3. Complete UX131 on the avatar-only trigger; address any remaining serious/critical Axe findings rather than suppressing them.
4. Confirm browser acceptance for current code across mobile/tablet/desktop and LTR/RTL with both light/dark themes. Workspace, Docs, Settings and AI have prior successful runs at the SHAs above; rerun only if their source dependencies change.
5. Finish performance/GPU/backdrop-filter/memory review and visual review of the remaining UI page inventory (the UX131 suite currently covers 131 real page components; the full 180-page visual inventory is not yet signed off).
6. Resolve the 40-commit `development` divergence and overlapping `app.css` / `DEVELOPMENT_CHECKPOINT.md` changes only after explicit authorization for the required synchronization operation. Do not touch `main`.

### Exact next action
- Poll `tests` run `52873186604`, MySQL run `52872844677`, and UX131 run `52872689063`.
- If Oxfmt succeeds, continue through TypeScript, frontend contracts and production build; if it fails, fix the reported source and rerun.
- Inspect the UX131 artifact and verify that the 244 repeated user-trigger label violations are gone; fix remaining product issues and rerun.
- Record final results and the final code SHA in both checkpoints. Keep all work on this branch; do not merge/rebase/cherry-pick/open a PR.


## Liquid Glass continuation — 2026-12-31, five-mode acceptance and QA remediation

- **Mission branch:** `feature/lenya-liquid-glass-experience`
- **Current code/test HEAD:** `1f8934b828c696725301553608dd7dbb85f0edf6`
- **Mission merge-base:** `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`
- **Latest observed `development`:** `54cf249b9dc224f629bd1161842a4693dd1ee416`
- **Latest observed `main`:** `0339f608ea3055254128e7008210a1311838a14d` (untouched).
- **Divergence:** 122 commits ahead / 40 behind `development`. Current overlapping changed paths against the common base: `docs/DEVELOPMENT_CHECKPOINT.md`, `resources/css/app.css`, `tests/Frontend/SPA/navigation-contract.test.mjs`. No merge, rebase, cherry-pick, PR or main-branch operation was performed.

### Work completed since the previous checkpoint
- Compact account/avatar trigger now renders a decorative icon without visible initials when the adjacent name is hidden; the accessible trigger retains a single meaningful name. Page-action control foreground contrast was raised in dark mode.
- Persian workspace-profile search normalization now removes Unicode combining marks via `\p{M}` and strips directional marks/ZWNJ; a regression contract covers those characters.
- Corrected frontend contract-test issues found by CI: Node test Promises are awaited; workspace-profile href/JSX assertions use literal strings; malformed/over-escaped financial route assertion removed; shared-operations finance permission assertion reads the loaded component; supplier-credit-note test now loads its controller and UI source.
- Liquid Glass design-system tests now validate dedicated glass materials on floating navigation and mobile Dock surfaces rather than incorrectly banning all gradients/blur; dashboard ambient resize animation is accepted with reduced-motion coverage; dashboard builder assertion escapes were corrected.
- Active Growth plan status now uses `--lenya-color-success`.
- UX131 acceptance expanded from two to **five per-page Axe configurations**: desktop RTL/light, desktop LTR/dark, mobile LTR/dark, mobile RTL/light, and tablet RTL/light. The run is expected to collect five Axe summaries for every real page.
- The workflow's formatter-commit step remains branch-only and guarded by exact event SHA, exact remote HEAD and allowlisted paths. A stale formatter artifact cannot overwrite later branch commits.

### Verified results (do not generalize beyond the listed SHAs)
- MySQL 8.4 at `cc7cfee4f4100a5e34c470130c2dcd0b4235821e`: **2,423 passed, 3 skipped, 27,956 assertions**; MySQL migrations and rollback/reapply passed.
- SQLite at the same `cc7cfee` run: full PHPUnit, purchase-receipt integrity, workflow regression and migration rollback/reapply passed. Oxfmt, TypeScript, Static Quality and public OpenAPI lint passed.
- Frontend contracts at `cc7cfee`: **941/1,005 passed; 64 failed**, so production build and later dependent steps were skipped. The failures include pre-existing contracts against unchanged application/test files and a small number of mission-touched contracts; those touched assertions have since been repaired, but exact-HEAD rerun is still required.
- Security audit at `1f8934b`, run `52935411643`: **success**.
- Dashboard/pricing/Workspace Playwright run at `c07aa36b`, run `52934537724`: **success**.
- Prior UX131 run at `50ed0be` passed 131/131 mounts, with zero browser/runtime errors, zero horizontal overflow, zero route-guard failures and zero Axe violations using the earlier two-scan matrix. It is superseded for the new five-scan matrix by run `52935411677`, currently in progress on `1f8934b`.
- Current exact-HEAD runs on `1f8934b`: Tests `52935411653` pending; MySQL `52935411689` in progress; UX131 `52935411677` in progress; security `52935411643` success. Do not report pending/in-progress checks as passed.
- Hosted GitHub Actions are the available execution evidence; local clone/browser/build was not available in this session.

### Current stage and remaining work
- Stages 1–6 infrastructure/shared styling and broad page-level coverage have been implemented; Stage 7 verification is in progress. **Mission estimate: 85%** (not a sign-off; visual review of the complete page inventory and full performance matrix are incomplete).
- Remaining: exact-HEAD SQLite/frontend contracts/production build; exact-HEAD MySQL suite and rollback/reapply; completion and inspection of the five-mode 131-page Axe report; remaining desktop/tablet/mobile and light/dark RTL/LTR visual acceptance; review of the full 180-page inventory; GPU/compositing/backdrop-filter and memory/performance profiling.
- Do not infer completion of the full 180-page visual review from 131 successful React mounts.
- Do not synchronize the 40-commit divergence or resolve the three overlapping files without explicit authorization. Keep `main` untouched.

### Exact next action
1. Poll `52935411653`, `52935411677` and `52935411689` for the exact HEAD `1f8934b`.
2. Inspect all five Axe summaries and fix genuine product/accessibility failures; do not suppress rules or mark incomplete checks as passed.
3. When frontend contracts pass, confirm the production build and remaining CI jobs; update this checkpoint with the exact final SHA and results.
4. Finish the 180-page visual and performance review. Keep all work on this mission branch and do not merge/rebase/cherry-pick/open a PR.

 
## Liquid Glass continuation — verified findings and accessibility remediation — 2026-12-31T09:14:57.460Z

### Branch and integration state
- Active mission branch: `feature/lenya-liquid-glass-experience`.
- Latest code/test HEAD before this checkpoint refresh: `9bea1d4c0c3b6f370e6deaaf80ff76a6c291af59`.
- Mission merge base: `64fc653eaccf9cd228c98ce4066a4f86be7f2de8`.
- Current observed `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`; compare is **129 ahead / 40 behind**.
- Current observed `main`: `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- No merge, rebase, cherry-pick, PR creation or PR merge was performed. The 40-commit divergence and overlapping `resources/css/app.css` / global checkpoint remain integration blockers. Do not describe the branch as merge-ready until reconciliation is explicitly authorized and completed.

### Axe report analysis and product fixes
- Inspected artifact from UX131 run `52872689063` (HEAD `0be3ea14f90944d60f40b8d6cfe2f33997d872d7`): 131/131 pages mounted; zero browser errors, execution errors, horizontal overflow, keyboard-focus issues or route guard failures; 6,506 interactive-name candidates; one dashboard activity-calendar keyboard pass.
- Axe reported 245 serious violation instances: 244 repeated `label-content-name-mismatch` instances from the account-menu trigger and one `color-contrast` instance on the page-actions trigger in dark mode. The artifact showed these were two repeated root causes, not 245 independent defects.
- Fixed the account menu in `resources/js/components/app-top-navigation.tsx`: its visible localized label and accessible name/title now use the same translated label. The responsive button shows the avatar plus label on wider screens and a compact text label on narrow screens.
- Added all five translations in `resources/js/lib/locale.ts` (fa/en/zh/fr/ru).
- Fixed dark-mode page-actions label contrast in `resources/css/app-navigation.css` with an explicit high-contrast foreground for the dark theme.
- Added regression assertions in `tests/Frontend/DesignSystem/lenya-design-system.test.mjs` for the localized visible account label, all five translations, and dark-mode contrast hook.
- Fix commits: `5f9a0659e75b07cda391906a5f050aaf0d967ed4`, `228db2747e98829abbdff8b3be93b83d595ef2ae`, `27508b1ce92b538d12eee6c85b5885bb2ea9a2c9`, `9bea1d4c0c3b6f370e6deaaf80ff76a6c291af59`.

### Current CI evidence
- Exact code/test HEAD `9bea1d4c0c3b6f370e6deaaf80ff76a6c291af59`:
  - Security audit run `52937658717`: **success** (Composer and npm audits).
  - Core tests/quality run `52937658677`: pending; no result available yet.
  - MySQL 8.4 run `52937658712`: in progress during service initialization at last poll.
- UX131 run `52937622247` is in progress on source HEAD `27508b1ce92b538d12eee6c85b5885bb2ea9a2c9`, which contains the account-menu and contrast fixes. It had completed app setup/dependency preparation and was installing Chromium at last poll. It is not a pass until all five Axe scans per page complete.
- Settings browser run `52937622222` and workspace/dashboard/pricing browser run `52937622230` are in progress on the same source revision.
- A previous MySQL 8.4 run `52872844677` completed successfully, including the full Laravel suite and migration rollback/reapply; the current exact-HEAD MySQL run is still pending/in progress and must be inspected.
- The earlier static-quality failure on `52873186604` was in stale frontend contract sources. The currently fetched MoneyInput and SharedOperations contracts have corrected syntax; exact-current CI must confirm the full quality, TypeScript, frontend contracts and production build result.
- No current pending/in-progress run is counted as passing. Hosted Actions are the available execution evidence; local clone/test/build/browser execution remains blocked by GitHub DNS resolution in this session.

### Progress and remaining work
- Mission estimate: **86%**. Stages 1–6 are implemented; Stage 7 verification and merge preparation are not complete.
- Remaining: complete exact-current core tests/TypeScript/frontend contracts/build; complete MySQL and migration verification; inspect all five-mode UX131 Axe artifact and repair further genuine failures; finish Settings/Workspace browser runs; complete full 180-page visual review plus GPU/compositing/backdrop-filter/performance/memory review.
- Merge readiness is separately blocked by the 40-commit development divergence. Do not merge/rebase/cherry-pick or update `main` without explicit authorization.

### Next action
- Poll runs `52937658677`, `52937658712`, `52937622247`, `52937622222`, and `52937622230`; inspect logs/artifacts and correct only evidenced defects.
- Refresh this checkpoint with the final exact SHA and completed test results. Only after validation, prepare a documented synchronization/conflict plan for the 40 commits; wait for explicit authorization before any integration operation.

 
### Read-only merge-preparation inventory — 2026-12-31T09:18:58.614Z
- Comparing both sides from the common base `64fc653eaccf9cd228c98ce4066a4f86be7f2de8` identifies three files changed on both branches:
  1. `resources/css/app.css`: development adds `calendar-liquid-glass.css`; this branch adds the eight-file Liquid Glass layer stack. Preserve both import groups; the calendar-specific layer should load after the shared/base materials if it needs to override them.
  2. `tests/Frontend/SPA/navigation-contract.test.mjs`: development adds the Club breadcrumb-aware AppLayout contract; this branch replaces formatter-fragile workspace profile regex assertions with literal source checks. Retain both test intentions.
  3. `docs/DEVELOPMENT_CHECKPOINT.md`: both sides append recovery records. Preserve both histories and retain the exact source branch/commit/test evidence from each.
- Development-only changes to preserve during authorized synchronization include `resources/css/calendar-liquid-glass.css`, `resources/js/components/ui/persian-date-picker.tsx`, `resources/js/components/verticals/personal-finance/finance-kit.tsx`, `resources/js/pages/verticals/personal-finance/calendar/index.tsx`, the Persian calendar/personal finance/activity calendar contracts, and the Club route-layout handling in `resources/js/app.tsx`. The branch-governance and calendar workstream documentation should also be retained.
- All feature-only Liquid Glass CSS, AI/Flame presentation, accessibility fixes, tests and mission checkpoints must remain intact.
- This is a read-only conflict inventory only. No merge simulation was committed, and no synchronization, rebase, cherry-pick, PR creation or merge was performed.

 
### Settings visual evidence and latest CI progression — 2026-12-31T09:23:00.895Z
- Downloaded and inspected artifact `settings-browser-screenshots-52937622222` from the successful Settings browser run on UI source revision `27508b1ce92b538d12eee6c85b5885bb2ea9a2c9`.
- Representative screenshots reviewed: Settings profile/security, appearance dark theme, Visi avatar picker at 375px / 768px / 1440px, and the centered two-factor setup dialog with softened backdrop.
- Observed in these samples: the navigation and theme switcher remain legible; the avatar picker collapses to a single column on narrow screens and keeps the selected state visible; the two-factor dialog remains centered and visually separated from the dimmed/blurred page. This is a limited sample review, not sign-off of all 180 React page files.
- Current exact code/test-head run `52937658677`: full SQLite PHPUnit suite **success**; SQLite purchase-receipt integrity **success**; SQLite workflow regression step is now active. Frontend dependency install, format/Oxfmt, Wayfinder, TypeScript, static checks, frontend contracts and build are still pending.
- Current MySQL 8.4 run `52937658712`: migrations succeeded; complete Laravel suite still in progress; rollback/reapply has not started.
- Current UX131 run `52937622247` on UI revision `27508b1ce92b538d12eee6c85b5885bb2ea9a2c9`: browser setup, runtime route inventory, Wayfinder fixture generation, Chromium and Vite setup succeeded; the 131-page/five-mode Axe scan is still in progress. No Axe pass is claimed yet.
- Security audit `52937658717`, Settings browser `52937622222`, and Workspace/Dashboard/Pricing browser `52937622230`: success.
- Keep the full visual review, five-mode Axe completion, current-head MySQL suite, TypeScript/contracts/build and the 40-commit development divergence open until verified.

 
### UX131 direction/locale harness correction — 2026-12-31T09:25:34.033Z
- Code review found a test-validity issue in the five-mode browser suite: the prior LTR/Dark transitions changed `document.documentElement.dir/lang` only, while the Inertia fixture props remained fixed at `locale: 'fa'` and `direction: 'rtl'`. That meant the app shell could continue to render RTL despite the LTR label in the report. The earlier five-mode run is superseded for full LTR acceptance; no LTR pass is claimed from it.
- Updated `tests/Browser/UX131/harness.ts`: fixture locale/direction now follow the requested URL mode; the harness exposes `__lenyaUx131SetPresentation(direction, theme)`, updates the document theme/direction and remounts the Inertia App with matching initial page props.
- Updated `tests/Browser/UX131/ux131.browser.test.mjs`: the desktop LTR/dark, mobile LTR/dark and mobile RTL/light transitions now call that remount helper rather than mutating only the document element. Five Axe scans per page and the zero-violation assertion remain required.
- Commits: `45c99da1450e5b28977459ebcdc180aff442039d` (fixture/harness) and `e56754c251be8e4590ce7df970cf0854aa99fd8f` (browser test transitions).
- New exact-head Actions for code/test SHA `e56754c251be8e4590ce7df970cf0854aa99fd8f`: tests run `52939301512` pending; UX131 run `52939301505` pending; MySQL 8.4 run `52939301567` pending; security audit `52939301504` queued. Do not count these as passes until completed.
- Previous Actions from code/test SHA `9bea1d4c0c3b6f370e6deaaf80ff76a6c291af59` are superseded by this exact-head rerun. At the last completed poll, SQLite PHPUnit + receipt integrity + workflow regression + migration rollback/reapply passed; Oxfmt/format + Wayfinder generation passed; TypeScript was in progress. Previous MySQL suite and UX131 results were still in progress. Earlier Settings and Workspace/Dashboard/Pricing browser suites, plus the security audit, passed at their UI source revisions.
- Next: inspect the new exact-head run logs and the new UX131 artifact. Verify that the fixture's reported LTR modes are genuinely rendered with `locale: 'en'` and `direction: 'ltr'`; inspect five Axe summaries for all 131 pages and address any real violations. Complete TypeScript, static checks, frontend contracts, production build and MySQL suite/rollback.

 
## Liquid Glass experience — merged PR #210 (2026-12-31)
- Owner-authorized PR #210: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/210 — merged into `development`.
- Feature head at merge: `2c8d5b41a668032d25460af4012c04aa5d694665`; merge commit: `58a57911eaf9ee2a48c818ac841ee224689ce333`.
- Merge method: GitHub merge commit. Development was synchronized into the feature branch first; the merge commit has development as its second parent and the PR reports no conflicts.
- Resolved shared files while preserving both sides: `resources/css/app.css` (Liquid Glass and calendar imports), `tests/Frontend/SPA/navigation-contract.test.mjs` (Club layout and Liquid Glass contracts), and `docs/DEVELOPMENT_CHECKPOINT.md` (append-only histories).
- Preserved development-only calendar additions: calendar Liquid Glass stylesheet/import, Persian date picker, personal-finance calendar, Club AppLayout routing/tests, calendar CI workflow and governance docs.
- Original feature branch `feature/lenya-liquid-glass-experience` remains preserved. `main` remains at `0339f608ea3055254128e7008210a1311838a14d` and was not modified.
- Pre-merge validation evidence: security audit passed; Settings and Workspace/Dashboard/Pricing browser suites passed on earlier source revisions; full SQLite suite + receipt integrity + workflow regression + migration rollback/reapply passed on the preceding feature revision. A later frontend contract run reported 54 failures in 1,005 assertions (many against unrelated/missing development changes and two exact account-label assertions, which were fixed afterward). A separate dashboard/feature-discovery contract run failed on two existing assertions; payment formatting also failed in an independent Assistant 2 workflow. These failures were not hidden or represented as passes.
- Post-merge Actions for exact merge SHA `58a57911eaf9ee2a48c818ac841ee224689ce333` are queued/pending at checkpoint time: Tests `52941062238`, MySQL `52941062079`, UX131 `52941062030`, Security `52941061984`, Settings `52941062007`, Workspace `52941062001`, and frontend format `52941062009`. Do not claim post-merge validation complete until these finish.
- Next: poll exact merge-SHA Actions, repair genuine Liquid Glass/merge-introduced regressions on `development`, rerun affected validations, and update this checkpoint. No additional promotion to `main` is authorized.

