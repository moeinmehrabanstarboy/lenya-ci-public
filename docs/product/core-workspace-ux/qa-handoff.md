# Core Workspace UX — QA Handoff

## محدوده
- Dashboard و جابه‌جایی Tenant
- Business Workspace onboarding
- Organization، Branches، Members، Invitations و Plans با قراردادهای فعلی
- کامپوننت‌های resources/js/components/workspaces/core/**
- تست‌های tests/Frontend/CoreWorkspace/**

## فرمان‌های بررسی
```bash
npm run types:check
npm run check
npm run build
node --test tests/Frontend/CoreWorkspace/*.test.mjs
```

## سناریوهای تست
- جابه‌جایی Tenant با دو Tenant یا بیشتر؛ حالت تنها یک Tenant؛ خطای پاسخ سرور.
- Dashboard با subscription موجود، ناموجود، بدون سهمیه و بدون Workspace.
- راه‌اندازی کسب‌وکار: تلاش برای پرش به مرحله آخر بدون نام Workspace یا نام سازمان، حفظ داده فرم و بازگشت از خطای Backend.
- جلوگیری از submit چندباره.
- سازمان با فیلدهای null، خطاهای Validation و خلاصه قبل از ذخیره.
- شعب: ایجاد، جست‌وجو، فیلتر، ویرایش، حذف شعبه غیر اصلی و ممنوعیت حذف شعبه اصلی.
- اعضا و دعوت‌ها: نقش‌های پشتیبانی‌شده، پذیرش با ایمیل مطابق، لغو دعوت و وضعیت خالی.
- بررسی RTL، صفحه‌کلید، focus-visible، responsive و screen reader.

## محدودیت‌های QA
- تست استاتیک Node قراردادها را می‌سنجد؛ جایگزین تست مرورگر و E2E نیست.
- اجرای npm run types:check، npm run check و npm run build باید در checkout واقعی با dependencyهای نصب‌شده انجام شود.
- هیچ فرمانی که در محیط واقعی اجرا نشده، موفق اعلام نمی‌شود.
- این شاخه route، policy، controller، model، migration، types مشترک، CSS سراسری یا workflow را تغییر نمی‌دهد.
