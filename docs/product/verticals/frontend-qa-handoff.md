# گزارش بازبینی کیفیت Frontend عمودی‌های Lenya

**شاخه:** `another-ai`  
**دامنه:** فقط صفحات React و مستندات عمودی‌های فروشگاه، کافه/رستوران، گیم‌نت و هتل/اقامتگاه  
**وضعیت:** بازبینی در حال انجام؛ این سند تأیید Production یا اتصال Backend نیست.

## یافته مهم CI

آخرین اجرای قابل بازیابی در تاریخ 2026-11-30 روی commit `9eef0f89dc85b823cbfa9384bbe28548e2c33f7f`:
- workflow امنیت وابستگی‌ها موفق بود.
- workflow تست‌ها در مرحله Setup Application متوقف شد؛ مرحله Run CI Checks اجرا نشد.
- Build چهار خطای parser در فایل‌های زیر گزارش کرد:
  - `resources/js/pages/verticals/gaming/waitlist/index.tsx`
  - `resources/js/pages/verticals/hospitality/folio/index.tsx`
  - `resources/js/pages/verticals/restaurant/billing/index.tsx`
  - `resources/js/pages/verticals/store/returns/index.tsx`
- علت در diff همان commit: فراخوانی فشرده `useMemo(() => items.filter(...), [state, query])` پرانتز بسته‌کننده callback/filter را کم داشت.
- نسخه فعلی این چهار فایل در HEAD شاخه `another-ai` ساختار چندخطی `filter((row) => { ... })` دارد. اجرای CI شماره ۹۲ روی commit `e12fa79e51d59f025140ed69c0ded5773b0646f9` در تاریخ 2026-11-30 با موفقیت تمام شد؛ مراحل Setup Application و Run CI Checks هر دو موفق بودند. ممیزی امنیتی اجرای شماره ۷۳ نیز موفق بود.

## کنترل‌های بازبینی

### رفتار و صداقت Prototype
- تمام داده‌ها باید ثابت، ساختگی و با برچسب «نمونه نمایشی» باشند.
- عملیات ایجاد/ویرایش/حذف، پرداخت، تسویه، بازپرداخت، رزرو، شروع/پایان نشست و کنترل تجهیزات تا اتصال Backend باید غیرفعال بمانند.
- هیچ پیام موفقیت نباید ذخیره‌سازی یا عملیات سرور را القا کند.
- مقادیر مالی صرفاً نمایشی‌اند؛ ارز، مالیات، گردکردن و محاسبه قطعی نباید در کلاینت فرض شوند.

### دسترس‌پذیری و RTL
- هر input/select باید label یا aria-label معنادار داشته باشد.
- فیلترهای انتخابی باید `aria-pressed` یا معنای دسترس‌پذیر معادل داشته باشند.
- شناسه‌ها، SKU و کدهای لاتین باید جهت خواندن مستقل از متن RTL داشته باشند.
- جدول‌ها در viewport کوچک باید در container اسکرول‌پذیر با حداقل عرض قابل فهم قرار بگیرند.
- وضعیت Empty باید علت و راه خروج از فیلتر را نشان دهد.
- focus-visible و ترتیب heading باید در بازبینی مرورگری کنترل شوند.

### قرارداد اتصال پیشنهادی (غیرنهایی)
برای اتصال آینده هر صفحه، پیش از کدنویسی Backend باید این موارد با مالک هسته توافق شوند:
1. منبع scope از context معتبر سرور؛ هرگز اعتماد به Tenant/Workspace/Branch ارسالی از مرورگر.
2. مجوز لازم برای مشاهده و هر عملیات تغییردهنده.
3. schema پاسخ، فیلدهای قابل جست‌وجو، sort و pagination.
4. state machine و انتقال‌های مجاز وضعیت.
5. خطاهای دامنه‌ای، conflict و retry.
6. idempotency و audit برای عملیات مالی/موجودی/رزرو/نشست.
7. قالب مبلغ به‌صورت decimal/string همراه با currency و timezone رسمی.

## محدودیت‌ها و خارج از محدوده
این workstream هیچ route، controller، model، service، middleware، policy، migration، type مشترک، layout مشترک، CSS سراسری، package manifest یا lockfile را تغییر نمی‌دهد. این گزارش صرفاً یافته‌ها و پیشنهادهای Frontend را ثبت می‌کند.

## گام بعدی
- بازبینی RTL، Responsive و Keyboard Navigation در مرورگر واقعی همچنان نیازمند بررسی دستی است؛ CI جایگزین آزمون بصری/کاربردپذیری نیست.
- استاندارد زیبایی بصری، کاهش بار شناختی، هیک/فیتس، پیشگیری از خطا و معیار پذیرش صفحه در `docs/product/verticals/shared-operations-ux.md` اضافه شد.
- اجرای CI شماره ۹۲ روی commit `e12fa79e51d59f025140ed69c0ded5773b0646f9` موفق است؛ این نتیجه برای commit بعدیِ مستند UX به‌صورت خودکار تضمین نمی‌شود.
