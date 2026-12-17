# مأموریت دستیار اول — Lenya SPA + PWA

## منبع مأموریت
متن کامل مأموریت مالک با عنوان «Lenya SPA + PWA Transformation» منبع اصلی الزامات محصول و پذیرش است. این سند راهنمای اجرایی و خلاصه‌ای برای Resume است؛ جزئیات فایل اصلی را حذف یا تضعیف نمی‌کند.

## مخزن و مرز تغییر
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Base: آخرین SHA تأییدشده `origin/development` در زمان آغاز مأموریت.
- Branch اختصاصی: `feature/lenya-spa-pwa-platform`
- تمام Commitهای این مأموریت فقط روی همین شاخه.
- `development` و `main` در طول مأموریت read-only هستند.
- هیچ Merge، PR merge، cherry-pick، rebase، force push یا انتقال commit به شاخه‌های اصلی بدون دستور صریح مالک مجاز نیست.
- هیچ Route، صفحه، قابلیت، API، مجوز یا عملیات موجود حذف یا تضعیف نشود.

## هدف فنی
تکامل تدریجی معماری موجود، نه بازنویسی آن:
**Laravel 13 + Inertia 3 + React 19 + Vite Plus + PWA + IndexedDB + explicit sync contracts**

تحویل باید شامل SPA navigation بهینه، PWA قابل نصب، App Shell آفلاین، ذخیره محلی scoped، صف عملیات با وضعیت‌های صریح، sync قابل retry و idempotent، UX اپلیکیشنی، حفظ کامل امکانات موجود و راهنمای WAMP باشد.

## اصول امنیت و داده
1. Cache Service Worker فقط برای منابع ثابت و نسخه‌دار مجاز است.
2. HTML خصوصی، پاسخ‌های Inertia، API، authentication/session، مالی، پرداخت، رزرو و داده tenant/workspace به‌صورت پیش‌فرض Network Only هستند.
3. هیچ داده محلی بدون scope کاربر + tenant + workspace خوانده یا نمایش داده نشود.
4. Token، cookie، password، session secret و داده احراز هویت هرگز در IndexedDB یا Cache API ذخیره نشود.
5. عملیات فقط پس از اعتبارسنجی مجدد سرور و policy اجرا شوند. کلید idempotency سمت سرور لازم است.
6. تا وقتی endpoint و قرارداد idempotency/conflict سمت سرور برای یک عملیات مشخص اثبات نشده، آن عملیات فقط Online باقی می‌ماند.
7. تأیید قطعی رزرو، پرداخت، موجودی، سطح دسترسی و اقدامات حساس مدیریتی هرگز به‌صورت آفلاین پذیرفته نشود.
8. خروج از حساب یا تغییر scope باید داده‌های قبلی را غیرقابل دسترس و طبق سیاست پاک‌سازی حذف کند.

## روش اجرا
- پیش از هر مرحله Resume: GitHub refs، HEAD شاخه اختصاصی، development، main، diff و همین پوشه را بخوان.
- از آخرین commit واقعی ادامه بده؛ checkpoint مرجع کمکی است و GitHub تاریخچه مرجع نهایی.
- ابتدا Inventory موجود را با درخت واقعی Git تطبیق بده.
- هر تغییر کوچک و مستقل باشد؛ پس از هر برش، commit و checkpoint به‌روز شود.
- وابستگی جدید فقط با توجیه سازگاری/امنیت/نگهداری افزوده شود.
- تست‌ها در هر مرحله اجرا شوند؛ تست اجرا‌نشده یا unsupported هرگز pass اعلام نشود.
- در پایان نسخه آماده تست مالک ارائه شود؛ ادغام ممنوع تا مجوز مستقل مالک.

## معیار پذیرش
جزئیات کامل معیارهای SPA، PWA، Offline، Sync، امنیت، عملکرد، cross-browser، تست و handoff در متن اصلی مأموریت مالک آمده است. خلاصه معیارها در `ROADMAP.md` و وضعیت هر مورد در `TASKS.md` و `TEST-REPORT.md` نگهداری می‌شود.
