# Business Workspace Onboarding

## جریان کاربر
1. بررسی امکان ایجاد فضای کسب‌وکار و سهمیه اشتراک.
2. ورود نام Workspace.
3. ورود اطلاعات هویتی سازمان.
4. ورود راه‌های تماس.
5. ورود نشانی و کد کشور.
6. ورود اختیاری منطقه زمانی و ارز.
7. بازبینی خلاصه و ارسال نهایی به `POST /workspaces/business`.

## قرارداد فرم
کلیدهای payload حفظ شده‌اند:
- `name`
- `organization.name`, `organization.legal_name`, `organization.business_type`
- `organization.registration_number`, `organization.tax_id`
- `organization.email`, `organization.phone`, `organization.website`
- `organization.country_code`, `organization.province`, `organization.city`
- `organization.address`, `organization.postal_code`
- `organization.timezone`, `organization.currency`

هیچ فیلد یا endpoint جدیدی ایجاد نشده است. مقادیر country_code، timezone و currency از ابتدا خالی هستند تا مقدار نادرست یا منطقه‌ای به‌صورت ضمنی تحمیل نشود.

## Acceptance Criteria
- گام‌ها با Stepper قابل جابه‌جایی‌اند و state فرم از بین نمی‌رود.
- ارسال فقط از مرحله بازبینی انجام می‌شود و تا پایان درخواست غیرفعال است.
- خطاهای Validation سرور بر اساس کلید فیلد به مرحله مرتبط برمی‌گردند.
- خطای ظرفیت/پلن مسیر `/plans` دارد.
- فرم فقط با Inertia و endpoint موجود کار می‌کند.

## Empty State و خطا
- در صورت نداشتن مجوز ساخت، فرم نمایش داده نمی‌شود و توضیح محدودیت و لینک پلن‌ها جایگزین می‌شود.
- خطای نام Workspace به مرحله اول، خطاهای هویتی به مرحله دوم، خطاهای تماس به مرحله سوم، خطاهای نشانی به مرحله چهارم و خطاهای تنظیمات محلی به مرحله پنجم منتقل می‌شوند.
- اگر مقدار اختیاری وارد نشده باشد، در بازبینی «وارد نشده» نمایش داده می‌شود.
- خطاهای Validation زیر فیلد مربوط و پیام خلاصه خطا قابل مشاهده‌اند.

## محدودیت‌ها
- اعتبارسنجی قطعی همچنان در Backend است.
- مرحله‌بندی صرفاً ارائه بصری فرم واحد است؛ payload و endpoint تغییر نمی‌کنند.
- هیچ پیش‌فرض جدیدی برای ارز، کشور، مالیات یا منطقه زمانی ساخته نمی‌شود.
