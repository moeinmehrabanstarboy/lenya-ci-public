# Motion, Loading & Feedback System

## قواعد اصلی
- اولویت با محتوای آماده است؛ برای جذابیت، بارگذاری مصنوعی اضافه نشود.
- Motion فقط opt-in و برای تغییر حالت قابل فهم باشد.
- transitionها محدود به propertyهای مشخص مانند opacity، transform، color و border باشند؛ از `transition: all` پرهیز شود.
- حرکت تزئینی در `prefers-reduced-motion: reduce` خاموش شود.
- focus و تغییر حالت بدون انیمیشن نیز باید قابل درک باشند.

## ورود محتوا
کلاس‌های پایه در `resources/css/lenya-design-system.css`:
- `lenya-motion-enter`: fade + translate عمودی 6px، مدت 220ms.
- `lenya-motion-fade`: fade کوتاه 180ms.
- `lenya-motion-stagger`: ترتیب محدود و فقط برای مجموعه کوچک؛ تأخیر با `--lenya-motion-index` تعیین می‌شود.

این کلاس‌ها به‌صورت خودکار به همه صفحات اضافه نشده‌اند. هنگام مهاجرت هر صفحه، از یک الگوی ورود در هر سطح استفاده کن و از زنجیره انیمیشن‌های تکراری بپرهیز.

## Loading intelligence
| موقعیت | رفتار |
|---|---|
| صفحه آماده و داده موجود | نمایش فوری |
| ساختار صفحه در انتظار | Skeleton مطابق شکل محتوا |
| انتظار کوتاه یک عمل محدود | Spinner کوچک در کنترل مربوط |
| عملیات دارای پیشرفت قابل اندازه‌گیری | Progress determinate واقعی |
| عملیات طولانی با پیشرفت ناشناخته | وضعیت indeterminate همراه متن |
| خطای شبکه/سرور | پیام روشن + Retry امن |
| Refresh داده موجود | حفظ داده قبلی در صورت معتبر بودن |

## Skeleton
کلاس‌های شکل‌محور:
- `lenya-skeleton--text`
- `lenya-skeleton--avatar`
- `lenya-skeleton--card`
- `lenya-skeleton--row`

هر skeleton باید اندازه واقعی یا نزدیک محتوا را رزرو کند تا Layout Shift کاهش یابد. برای نمودار، جدول، پروفایل و فرم الگوی تخصصی در مرحله مهاجرت افزوده می‌شود.

## Micro-interactions
- Button: pressed feedback کوتاه؛ هنگام loading دوباره submit نشود.
- Select/Tabs: state selected واضح و keyboard accessible.
- Dialog/Sheet: focus trap، restore focus، ESC و scroll lock.
- Toast/Alert: کوتاه، قابل فهم و متناسب با اهمیت؛ خطاهای مهم فقط به toast وابسته نباشند.
- Form: خطا نزدیک ورودی و حفظ داده در صورت validation.
- Destructive: تأیید روشن و مشخص‌کردن اثر واقعی عملیات.

## Reduced Motion
CSS پایه زیر `prefers-reduced-motion: reduce` انیمیشن‌های opt-in را غیرفعال می‌کند. در پیاده‌سازی React نیز تایمر، observer، audio graph و animation loop باید cleanup شوند و وضعیت معنادار بدون حرکت باقی بماند.

## Performance
از blur بزرگ، 3D، loop دائمی، اندازه‌گیری layout در هر frame و JS animation غیرضروری پرهیز شود. فقط حرکت ضروری با CSS transform/opacity انجام شود؛ CPU و FPS روی دستگاه ضعیف سنجیده شود.
