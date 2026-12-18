# Flame — Route Catalog

**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Working branch:** `feature/flame-full-application-intelligence`  
**Source revision audited:** `0328bdb8316baf70e33794f1ac34082f3ecb23de`  
**Audit date:** 2026-12-18

## Scope and counting rules

This catalog records the explicit destinations exposed by `App\Ai\Knowledge\NavigationTargetRegistry`, not every Laravel HTTP route or every React page.

- Explicit registered destinations: **89** (75 Workspace destinations and 14 private-account destinations), matching the current `NavigationTargetRegistry` constants.
- The pre-existing static page inventory records 131 React pages, 29 route files and 545 direct `Route::...` declarations. Those are source-level counts, not a runtime `php artisan route:list` export.
- A destination is exposed only when the exact Laravel named route exists. Generated URLs must remain internal paths; protocol-relative and external URLs are rejected.
- Several target keys intentionally point to the same named route with different route parameters, such as the Store and Operations tabs.

## Workspace destinations

Workspace targets are resolved for the authenticated user and current active Workspace. The registry checks Workspace visibility, role-based permission, business-profile applicability and named-route existence. Vertical destinations additionally resolve a branch through the matching Hospitality, Restaurant or Gaming service. The destination page still runs its own middleware, policy and controller authorization.

| Target key | Label | Laravel route | Required permission | Branch module | Extra route parameters |
|---|---|---|---|---|---|
| `dashboard` | داشبورد | `dashboard` | `workspace.view` | — | — |
| `workspace.settings` | تنظیمات فضای کاری | `workspaces.settings.edit` | `workspace.manage` | — | — |
| `workspace.organization` | اطلاعات سازمان | `workspaces.organization.edit` | `workspace.manage` | — | — |
| `workspace.branches` | شعب | `workspaces.branches.index` | `branches.view` | — | — |
| `workspace.branch_reports` | گزارش شعب | `workspaces.branch-reports.index` | `reports.view` | — | — |
| `workspace.members` | اعضای فضای کاری | `workspaces.members.index` | `members.view` | — | — |
| `workspace.financial_accounts` | حساب‌های مالی | `workspaces.financial-accounts.index` | `finance.view` | — | — |
| `workspace.financial_reports` | گزارش‌های مالی | `workspaces.financial-reports.index` | `finance.view` | — | — |
| `workspace.ledger` | دفتر حساب | `workspaces.ledger.index` | `finance.view` | — | — |
| `workspace.budgets` | بودجه‌ها | `workspaces.budgets.index` | `finance.view` | — | — |
| `workspace.financial_balances` | مانده‌های مالی | `workspaces.financial-balances.index` | `finance.view` | — | — |
| `workspace.financial_analytics` | تحلیل‌های مالی | `workspaces.financial-analytics.index` | `reports.view` | — | — |
| `workspace.payables` | بدهی‌ها و پرداختنی‌ها | `workspaces.financial-payables.index` | `finance.view` | — | — |
| `workspace.receivables` | مطالبات و دریافتنی‌ها | `workspaces.financial-receivables.index` | `finance.view` | — | — |
| `workspace.bank_reconciliation` | مغایرت‌گیری بانکی | `workspaces.bank-reconciliation.index` | `finance.view` | — | — |
| `workspace.cheques` | چک‌ها و عملیات بانکی | `workspaces.cheques.index` | `cheques.view` | — | — |
| `workspace.tax_invoices` | صورتحساب‌های مالیاتی | `workspaces.tax-invoices.index` | `tax_invoices.view` | — | — |
| `workspace.tax_fiscal_memories` | حافظه‌های مالیاتی | `workspaces.tax-invoices.fiscal-memories.index` | `tax_invoices.view` | — | — |
| `workspace.payroll` | حقوق و دستمزد | `workspaces.payroll.index` | `payroll.view` | — | — |
| `workspace.payroll_reports` | گزارش حقوق و دستمزد | `workspaces.payroll.reports.index` | `payroll.view` | — | — |
| `workspace.store` | فروشگاه | `workspaces.store.vertical` | `store.view` | — | — |
| `workspace.store_inventory` | موجودی فروشگاه | `workspaces.store.vertical` | `store.view` | — | `page=inventory` |
| `workspace.store_products` | کالاهای فروشگاه | `workspaces.store.vertical` | `store.view` | — | `page=products` |
| `workspace.store_sales` | فروش فروشگاه | `workspaces.store.vertical` | `store.view` | — | `page=sales` |
| `workspace.store_purchases` | خرید فروشگاه | `workspaces.store.vertical` | `store.view` | — | `page=purchases` |
| `workspace.store_catalog` | کاتالوگ کالا | `workspaces.store-catalog.index` | `store.view` | — | — |
| `workspace.operations` | عملیات و انبار | `workspaces.operations.dashboard` | `operations.view` | — | — |
| `workspace.operations_inventory` | موجودی و انبار | `workspaces.operations.index` | `operations.view` | — | `section=inventory` |
| `workspace.operations_sales` | فروش عملیاتی | `workspaces.operations.index` | `operations.view` | — | `section=sales` |
| `workspace.operations_purchasing` | خرید عملیاتی | `workspaces.operations.index` | `operations.view` | — | `section=purchasing` |
| `workspace.manufacturing` | تولید و کارخانه | `workspaces.manufacturing.index` | `manufacturing.view` | — | — |
| `workspace.projects` | پروژه‌ها | `workspaces.projects.index` | `projects.view` | — | — |
| `workspace.projects_reports` | گزارش دوره‌ای پروژه‌ها | `workspaces.projects.reports.period` | `projects.view` | — | — |
| `workspace.restaurant` | رستوران | `workspaces.restaurant.entry` | `restaurant.view` | — | — |
| `workspace.gaming` | مرکز بازی | `workspaces.gaming.entry` | `gaming.view` | — | — |
| `workspace.hospitality` | هتل و اقامتگاه | `workspaces.hospitality.entry` | `hospitality.view` | — | — |
| `workspace.hospitality.reservations` | رزروهای اقامتگاه | `workspaces.hospitality.reservations` | `hospitality.view` | `hospitality` | — |
| `workspace.hospitality.folio` | صورتحساب اقامت | `workspaces.hospitality.folio` | `hospitality.view` | `hospitality` | — |
| `workspace.hospitality.housekeeping` | خانه‌داری اقامتگاه | `workspaces.hospitality.housekeeping` | `hospitality.view` | `hospitality` | — |
| `workspace.hospitality.rooms` | اتاق‌های اقامتگاه | `workspaces.hospitality.rooms` | `hospitality.view` | `hospitality` | — |
| `workspace.hospitality.room_types` | انواع اتاق | `workspaces.hospitality.room-types` | `hospitality.view` | `hospitality` | — |
| `workspace.hospitality.rates` | نرخ‌های اقامت | `workspaces.hospitality.rates` | `hospitality.view` | `hospitality` | — |
| `workspace.hospitality.check_in` | پذیرش و ورود مهمان | `workspaces.hospitality.check-in` | `hospitality.view` | `hospitality` | — |
| `workspace.restaurant.menu` | منوی رستوران | `workspaces.restaurant.menu` | `restaurant.view` | `restaurant` | — |
| `workspace.restaurant.floor` | سالن و میزها | `workspaces.restaurant.floor` | `restaurant.view` | `restaurant` | — |
| `workspace.restaurant.billing` | صندوق رستوران | `workspaces.restaurant.billing` | `restaurant.view` | `restaurant` | — |
| `workspace.restaurant.orders` | سفارش‌های رستوران | `workspaces.restaurant.orders.page` | `restaurant.view` | `restaurant` | — |
| `workspace.restaurant.kitchen` | صف آشپزخانه | `workspaces.restaurant.kitchen.queue` | `restaurant.view` | `restaurant` | — |
| `workspace.restaurant.reservations` | رزروهای رستوران | `workspaces.restaurant.reservations.page` | `restaurant.view` | `restaurant` | — |
| `workspace.gaming.sessions` | جلسات مرکز بازی | `workspaces.gaming.sessions` | `gaming.view` | `gaming` | — |
| `workspace.gaming.stations` | ایستگاه‌های بازی | `workspaces.gaming.stations` | `gaming.view` | `gaming` | — |
| `workspace.gaming.tariffs` | تعرفه‌های مرکز بازی | `workspaces.gaming.tariffs` | `gaming.view` | `gaming` | — |
| `workspace.gaming.reservations` | رزروهای مرکز بازی | `workspaces.gaming.reservations.page` | `gaming.view` | `gaming` | — |
| `workspace.gaming.waitlist` | فهرست انتظار مرکز بازی | `workspaces.gaming.waitlist.page` | `gaming.view` | `gaming` | — |
| `workspace.api_tokens` | توکن‌های API | `workspaces.api-tokens.index` | `workspace.manage` | — | — |
| `workspace.webhooks` | وب‌هوک‌ها | `workspaces.webhooks.index` | `workspace.manage` | — | — |
| `workspace.data_exchange` | ورود و خروج داده | `workspaces.data-exchange.index` | `workspace.manage` | — | — |
| `workspace.sms` | پیامک‌ها | `workspaces.sms.index` | `workspace.manage` | — | — |

| `workspace.payroll_components` | اجزای حقوق و دستمزد | `workspaces.payroll.components.index` | `payroll.view` | — | — |
| `workspace.payroll_time_entries` | کارکرد و ورود زمان | `workspaces.payroll.time-entries.index` | `payroll.view` | — | — |
| `workspace.payroll_corrections` | اصلاحات حقوق و دستمزد | `workspaces.payroll.corrections.index` | `payroll.view` | — | — |
| `workspace.payroll_contract_revisions` | بازنگری قراردادهای پرسنلی | `workspaces.payroll.contract-revisions.index` | `payroll.view` | — | — |
| `workspace.store_orders` | سفارش‌های فروشگاه | `workspaces.store.vertical` | `store.view` | store | page=orders |
| `workspace.store_customers` | مشتریان فروشگاه | `workspaces.store.vertical` | `store.view` | store | page=customers |
| `workspace.store_suppliers` | تأمین‌کنندگان فروشگاه | `workspaces.store.vertical` | `store.view` | store | page=suppliers |
| `workspace.store_reports` | گزارش‌های فروشگاه | `workspaces.store.reports` | `reports.view` | store | — |
| `workspace.store_purchase_payments` | پرداخت‌های خرید فروشگاه | `workspaces.store.purchase-payments.index` | `finance.view` | store | — |
| `workspace.loyalty` | باشگاه مشتریان و وفاداری | `workspaces.loyalty.index` | `operations.view` | operations | — |
| `workspace.operations_catalog` | کاتالوگ عملیات | `workspaces.operations.index` | `operations.view` | operations, inventory | section=catalog |
| `workspace.operations_parties` | اشخاص و طرف‌های حساب | `workspaces.operations.parties.index` | `operations.view` | projects, operations, inventory | — |
| `workspace.operations_cash_register` | صندوق و شیفت‌ها | `workspaces.operations.index` | `operations.view` | operations | section=cash-register |
| `workspace.operations_pos` | فروش نقطه‌ای | `workspaces.operations.index` | `operations.view` | operations | section=pos |
| `workspace.hospitality_reports` | گزارش‌های اقامتگاه | `workspaces.hospitality.reports` | `hospitality.view` | hospitality | — |
| `workspace.restaurant_reports` | گزارش‌های رستوران | `workspaces.restaurant.reports` | `restaurant.view` | restaurant | — |
| `workspace.gaming_reports` | گزارش‌های مرکز بازی | `workspaces.gaming.reports` | `gaming.view` | gaming | — |

## Private-account destinations

Private destinations are available only when the authenticated user owns a valid personal Tenant and personal Workspace. The registry creates a relative signed URL for `personal-account.open` with a five-minute expiry. The gateway route is authenticated, uses `signed:relative`, applies a `10/minute` throttle and accepts only a restricted target-key format. The controller resolves the target against the fixed private destination list, verifies ownership again, switches to the user's own personal Tenant through `SwitchCurrentTenant`, and redirects to the internal named route.

| Target key | Label | Destination route | Gate |
|---|---|---|---|
| `personal.dashboard` | داشبورد شخصی | `dashboard` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance` | مدیریت مالی شخصی | `personal-finance.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.accounts` | حساب‌های شخصی | `personal-finance.accounts.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.transactions` | تراکنش‌های شخصی | `personal-finance.transactions.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.budgets` | بودجه‌های شخصی | `personal-finance.budgets.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.goals` | هدف‌های پس‌انداز | `personal-finance.goals.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.calendar` | تقویم مالی شخصی | `personal-finance.calendar.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.reports` | گزارش‌های مالی شخصی | `personal-finance.reports.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.finance.recurring` | تراکنش‌های دوره‌ای شخصی | `personal-finance.recurring.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.plans` | طرح‌ها و اشتراک‌ها | `plans.index` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.subscription` | اشتراک من | `subscription.current` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.profile` | پروفایل کاربری | `profile.edit` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.appearance` | تنظیمات ظاهر | `appearance.edit` | Own personal Tenant + personal Workspace; short-lived signed gateway |
| `personal.security` | امنیت حساب | `security.edit` | Own personal Tenant + personal Workspace; short-lived signed gateway; destination retains password confirmation |

## Runtime and security invariants

1. **No model-supplied URL:** the model selects an exact `target_key` from the generated enum. Arbitrary URLs and invented route names are not accepted.
2. **Re-check at preview time:** `NavigationToolProvider::preview` resolves the user's currently authorized targets again before returning the selected target.
3. **Workspace separation:** Workspace targets are derived from the current Tenant and Workspace; the route itself retains its independent authorization checks.
4. **Personal account separation:** private navigation is not a general Tenant switch. Only the user's own personal-account destinations are signed and offered.
5. **No direct write:** navigation returns a target event. It does not create, edit or delete a business record.
6. **Branch selection:** a branch-specific target is emitted only when the corresponding vertical service resolves a branch accessible to the current user.

## Coverage gaps

This is a **registered navigation catalog, not a complete application route inventory**.

- This catalog lists 89 explicit allowlisted navigation destinations; it is not intended to create one destination per React page. The canonical `PAGE_CAPABILITY_INVENTORY.md` maps all 131 route-page modules to route/controller/operation families. Full Laravel route declaration and middleware verification remains open.
- Administrative/Growth pages, authentication flows, parts of system settings, several module sub-pages and some API-only workflows are not represented as navigation targets.
- The underlying static inventory has not yet been regenerated with `php artisan route:list` on this branch. Runtime route names and middleware must be verified in an environment with the project's Composer dependencies.
- Do not automatically expose every named route. New destinations must declare a stable key, exact route name, business/profile constraints, route parameters and a real authorization permission. Route middleware remains authoritative.

## Source files

- `app/Ai/Knowledge/NavigationTargetRegistry.php`
- `app/Ai/Knowledge/NavigationToolProvider.php`
- `app/Http/Controllers/Ai/Knowledge/NavigationController.php`
- `app/Http/Controllers/Tenancy/OpenPersonalAccountPageController.php`
- `routes/ai/knowledge.php`
- `routes/web.php`
- `docs/design-system/apple-hig/ROUTE-INVENTORY.md` (static baseline; runtime export still pending)

**Completion status:** partial. The 89 registered destinations are cataloged here; full route coverage and runtime export remain open.
