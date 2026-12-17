# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION IMPLEMENTED — STATIC QA FIX PUSHED / CI RE-RUN REQUIRED  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Base SHA:** `dde626971bcd499065f0e8e3212116a949aecd3e`  
**Latest code:** پس از ثبت commit fix از SHA واقعی GitHub خوانده شود.  
**Observed development:** `4e4d2d7674c03cbb9bd32792a6ec425c8022ae6d`  
**Observed main:** `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`

## پیشرفت
| حوزه | وضعیت |
|---|---|
| بررسی GitHub refs و Checkpoint | انجام شد |
| Inventory صفحه/کامپوننت/Route | تطبیق اولیه انجام شد؛ اسناد قدیمی‌اند |
| بررسی Laravel/Inertia/React/Vite و SSR | انجام شد |
| تحقیق رسمی استانداردهای PWA و مرورگر | انجام شد؛ مرجع در DECISIONS/CHANGES باید تکمیل شود |
| Manifest و آیکون‌ها | پیاده‌سازی شد؛ ابعاد PNG بررسی شد |
| Service Worker امن و cache allowlist | پیاده‌سازی شد؛ CI هنوز باید green شود |
| Offline document fallback | پیاده‌سازی شد |
| registration / install / update UI | پیاده‌سازی اولیه شد |
| SPA navigation و data loading | بررسی اولیه؛ optimization pending |
| IndexedDB و draft storage | شروع نشده |
| Offline queue و sync engine | شروع نشده |
| UX اتصال/همگام‌سازی/به‌روزرسانی | اتصال و Update ابتدایی پیاده‌سازی؛ sync pending |
| امنیت، عملکرد و browser QA | CI security pass روی SHA قبلی؛ exact latest CI pending |
| WAMP handoff | راهنمای اولیه ایجاد شد؛ تست owner-side pending |

## اجرای CI روی SHA قبلی
- SQLite suite/migrations/integrity/workflow regression: success.
- Security audit: success.
- Static quality: failed only due lint warnings in the new registration/test files; fixed in the next commit.
- MySQL 8.4 run `50117452436`: in progress at last poll; re-check required.
- Local tests/browser/device acceptance not yet performed.

## محدودیت اجرایی
دسترسی مستقیم git clone از container ممکن نبود؛ از GitHub API برای بررسی و commitها استفاده می‌شود. هیچ ادعای اجرای محلی نداریم.

## NEXT_ACTION
بعد از تأیید CI برای fix commit، IndexedDB scoped draft storage را با versioned stores، TTL و پاکسازی logout/account change پیاده‌سازی کن؛ هیچ داده حساس یا operation replay خودکار ذخیره نشود.
