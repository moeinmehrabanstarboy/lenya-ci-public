# Changelog

## 2026-12-13 — شروع مأموریت
- شاخه اختصاصی از development ساخته شد.
- موجودی اولیه درخت، صفحه‌ها، کامپوننت‌ها، Routeها و زیرساخت UI استخراج شد.
- تصمیم‌های اولیه HIG، RTL، Theme، Motion و حفظ قابلیت‌ها ثبت شد.
- هنوز مهاجرت صفحات یا بازطراحی کامپوننت‌های محصول انجام نشده است.

## Commit 2655300 — Design foundations
- توکن‌های مرکزی افزایشی و opt-in برای light/dark، رنگ معنایی، Typography، spacing، shapes، elevation، motion و breakpoint اضافه شدند.
- کلاس‌های پایه focus، motion و skeleton شکل‌محور اضافه شدند؛ Reduced Motion رعایت شد.
- تست قراردادی Node و ثبت آن در frontend contracts انجام شد.
- Branch governance و AGENTS برای مأموریت Apple HIG ثبت شدند.

## Commit b3cb957 — CI triggers
- Triggerهای push تست و امنیت فقط برای شاخه اختصاصی مأموریت افزوده شدند.
- Workflow امنیتی روی HEAD شاخه موفق شد.
- اجرای تست‌های Backend موفق بود؛ static quality در تست Node جدید پنج هشدار no-floating-promises پیدا کرد و مراحل Frontend/build اجرا نشدند.

## برش بعدی — Skeleton و Navigation
- Skeleton مشترک به variantهای text/avatar/card/row و fallback قابل استفاده با Reduced Motion تبدیل شد.
- لینک مخزن در AppSidebar و AppHeader به مخزن رسمی جاری Lenya اصلاح و برچسب فارسی AppSidebar تصحیح شد.
- تست قرارداد برای Skeleton، توکن‌های کامل‌تر و مقصد لینک‌ها گسترش یافت؛ Promiseهای callback تست با `void test(...)` مدیریت شدند.
- Route Inventory از روی درخت واقعی کامل شد: `routes/settings.php` و ۱۰ اعلان آن اضافه شدند؛ total static declarations = 545.
