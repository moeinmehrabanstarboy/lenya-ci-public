# وظایف مأموریت Apple HIG

## پایه‌گذاری و Inventory
- [x] تأیید مخزن، development و عدم تغییر main
- [x] استخراج موجودی اولیه 131 صفحه، 86 کامپوننت و 29 فایل Route
- [x] ثبت HIG matrix و معماری Design System
- [ ] تکمیل وابستگی هر صفحه: named route، Controller، middleware، Policy، props/API و نقش‌های مجاز
- [ ] اجرای `php artisan route:list` و تطبیق با شمارش static

## Design System
- [x] پایه semantic tokens برای رنگ، typography، spacing، shapes، elevation، motion و breakpoints
- [x] پایه Light/Dark tokens
- [ ] سنجش contrast و screenshots جفت Light/Dark
- [ ] تثبیت grid، type scale و rules پس از بررسی واقعی صفحه‌ها
- [ ] مستندسازی interaction/focus states با شواهد مرورگر

## کامپوننت‌ها
- [x] Skeleton variants و fallback با Reduced Motion
- [x] Breadcrumb RTL و aria-current page
- [ ] ناوبری دسکتاپ و موبایل: تست واقعی keyboard/permission/current-route
- [ ] Button/Icon Button/Dropdown/Context Menu
- [ ] Input/Select/Checkbox/Radio/Switch/Date/Time/Currency
- [ ] Card/Table/Data Grid/Filters/Sorting/Pagination
- [ ] Alert/Toast/Dialog/Sheet/Popover/Tooltip
- [ ] Spinner/Progress/Empty/Error states
- [ ] تکمیل ممیزی تمام 86 فایل کامپوننت

## مهاجرت صفحه‌ها
- [ ] Public/Landing و Auth
- [ ] Dashboard/Lenya Home و Workspace/Organization/Branch
- [ ] Settings/Membership/Roles/Permissions
- [ ] Plans/Subscription/Entitlements
- [ ] Personal Finance و Business Finance
- [ ] Gaming/Hospitality/Restaurant/Store
- [ ] Manufacturing/Projects/Payroll/Tax/Cheques/Banking
- [ ] API/Webhooks/Data Exchange/SMS/Loyalty/Growth
- [ ] AI Assistant و وضعیت‌های 404/403/500/empty/invitation
- [ ] پذیرش تک‌تک 131 صفحه با شواهد

## کیفیت و پذیرش
- [ ] GitHub Actions سبز روی SHA دقیق development
- [ ] TypeScript/Lint/Build/Frontend/Backend tests و security audit روی development
- [ ] Browser/Visual Regression، Responsive، RTL، Light/Dark
- [ ] Accessibility: keyboard, screen reader, contrast, focus
- [ ] Regression برای auth/API/permissions/tenant/workspace/branch isolation
- [ ] Performance: bundle, CLS, CPU, animation and low-end device behavior
- [ ] مستندات و Checkpoint دقیق بعد از هر برش
- [ ] آماده‌سازی نهایی development برای مالک؛ بدون merge و بدون تغییر main
