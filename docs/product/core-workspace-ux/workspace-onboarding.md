# Business Workspace Onboarding

## جریان کاربر
1. بررسی سهمیه فعلی برای ایجاد فضای کسب‌وکار.
2. ورود نام Workspace و هویت سازمان.
3. ورود راه‌های تماس، نشانی و تنظیمات محلی اختیاری.
4. بازبینی خلاصه و ارسال به POST /workspaces/business.

## قرارداد فرم
کلیدهای payload موجود بدون تغییر حفظ می‌شوند: name، organization.name، organization.legal_name، organization.business_type، organization.registration_number، organization.tax_id، organization.email، organization.phone، organization.website، organization.country_code، organization.province، organization.city، organization.address، organization.postal_code، organization.timezone و organization.currency.

## رفتار فرم
- Stepper state فرم را حفظ می‌کند.
- رفتن به مراحل بعدی یا پرش مستقیم به مرحله‌های بعد، تا زمان تکمیل نام Workspace و نام سازمان به مرحله دارای فیلد ناقص هدایت می‌شود.
- خطاهای محلی زیر فیلد و خطاهای سرور از طریق Inertia نمایش داده می‌شوند.
- خطای سرور کاربر را به مرحله متناظر برمی‌گرداند.
- ثبت فقط در مرحله بازبینی و با دکمه دارای وضعیت processing امکان‌پذیر است.

## محدودیت‌ها
- هیچ endpoint، فیلد یا پیش‌فرض جدیدی اضافه نشده است.
- timezone، currency و country از روی موقعیت کاربر حدس زده نمی‌شوند.
- اعتبارسنجی قطعی، سهمیه و مجوزها همچنان با Backend است.
