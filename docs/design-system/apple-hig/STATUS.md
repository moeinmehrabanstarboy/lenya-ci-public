# وضعیت مأموریت Apple HIG

**آخرین به‌روزرسانی:** 2026-12-14  
**شاخه توسعه:** `development`  
**Commit مبنای انتقال این برش:** `9a2d5dfe78c617566c88bd812be6adb8f7cadc10`  
**وضعیت:** در حال اجرا — برش Design System و Shared UI foundation ثبت می‌شود.  
**پیشرفت:** فقط پایه‌گذاری و نخستین بازطراحی محدود انجام شده؛ کل مأموریت تکمیل نشده است.

## تکمیل‌شده در این برش
- موجودی اولیه 131 صفحه، 86 فایل کامپوننت، 29 فایل Route و 545 اعلان static ثبت شد.
- ماتریس Apple HIG برای SaaS فارسی/RTL تدوین شد.
- توکن‌های افزایشی semantic برای Light/Dark، رنگ، تایپوگرافی، فاصله، شکل، elevation، motion و breakpoint در کد اضافه شد.
- Shared UI CSS و navigation surfaces بهبود یافت.
- Breadcrumb در RTL و aria-current page بهبود یافت.
- Skeleton variantهای text/avatar/card/row و Reduced Motion دریافت کرد.
- داشبورد یک برش بصری اولیه دریافت کرد؛ هنوز پذیرش کامل نشده است.
- تست قراردادی Design System به مجموعه frontend contract اضافه شد.
- دو لینک مقصد Repository قدیمی به مخزن رسمی جاری Lenya اصلاح شد.

## موجودی
| دارایی | تعداد | وضعیت |
|---|---:|---|
| صفحات React | 131 | فهرست شده؛ 130 در انتظار و Dashboard نیمه‌کاره |
| فایل‌های Component | 86 | فهرست شده؛ هیچ‌کدام هنوز مهاجرت کامل و بصری‌پذیرفته نشده |
| فایل‌های Route | 29 | فهرست شده؛ runtime map باز |
| اعلان‌های static Route | 545 | تخمینی static، نه تعداد نهایی Laravel |
| صفحات بازطراحی کامل | 0 | هنوز هیچ صفحه‌ای Completed نیست |

## وضعیت فازها
- Inventory: فهرست اولیه کامل؛ ردیابی دقیق Controller/Policy/API و route:list باز.
- HIG Matrix: تدوین شده؛ ارزیابی مستندات در برابر معیارهای اجرایی باز.
- Design System: پایه Tokens و CSS اضافه شده؛ بررسی بصری رنگ/کنتراست/Light-Dark باز.
- Shared Components: Breadcrumb/Skeleton و استایل‌های پایه partial؛ سایر کنترل‌ها باز.
- Pages: Dashboard partial؛ باقی صفحات pending.
- Motion: Reduced Motion در CSS پایه لحاظ شده؛ بررسی مرورگر باز.
- Copy/Content، جامعیت رفتار و QA نهایی: pending.

## تست
شواهد منبع پیش از انتقال: Quality run `49373942167` و Security audit `49373941957` روی SHA `ec0ab875e4715debe273510175b2ede66912d49f` موفق بودند. Frontend contracts و build نیز در quality موفق بودند. تست‌های ویژه Browser/AI/Voice در همان run skipped بودند. CI روی Commit انتقال‌یافته development باید جداگانه green شود.

## اقدام بعدی
CI دقیق development را بررسی کن؛ سپس Route runtime map و مرورگر واقعی را تکمیل و Dashboard/Navigation را از نظر responsive، RTL، keyboard، reduced motion و permissions بپذیر؛ بعد صفحات را به‌صورت مرحله‌ای مهاجرت بده.
