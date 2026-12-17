# وضعیت اجرایی — Lenya SPA + PWA

**Status:** BASELINE AUDIT COMPLETE — IMPLEMENTATION IN PROGRESS  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Base SHA:** `dde626971bcd499065f0e8e3212116a949aecd3e`  
**Latest commit:** برابر آخرین SHA شاخه در GitHub؛ پس از هر commit این فایل به‌روز شود.

## پیشرفت
| حوزه | وضعیت |
|---|---|
| بررسی GitHub refs و Checkpoint | انجام شد |
| Inventory صفحه/کامپوننت/Route | تطبیق اولیه انجام شد؛ مستند قدیمی است |
| بررسی معماری Laravel/Inertia/React/Vite | انجام شد |
| تحقیق رسمی استانداردهای PWA و مرورگر | آغاز شد |
| SPA navigation و data loading | بررسی اولیه؛ بهینه‌سازی هنوز انجام نشده |
| Manifest و Service Worker | شروع نشده |
| Offline app shell | شروع نشده |
| IndexedDB و draft storage | شروع نشده |
| Offline queue و sync engine | شروع نشده |
| UX نصب/اتصال/به‌روزرسانی | شروع نشده |
| امنیت، عملکرد و browser QA | شروع نشده |
| WAMP handoff | شروع نشده |

## محدودیت اجرایی
در این محیط، اتصال مستقیم Git از container به github.com برقرار نشد. تغییرات از طریق GitHub API انجام می‌شوند. تست محلی هنوز اجرا نشده؛ نتیجه‌های CI فقط پس از مشاهده workflow مربوط به SHA دقیق شاخه ثبت می‌شوند.

## NEXT_ACTION
Manifest و Service Worker را با allowlist سخت برای فایل‌های static بساز؛ پاسخ HTML خصوصی، درخواست‌های Inertia و API را cache نکن. سپس registration و status UI را به app root وصل کن.
