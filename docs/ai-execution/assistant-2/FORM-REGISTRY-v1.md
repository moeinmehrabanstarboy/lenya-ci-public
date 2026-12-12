# Form Registry v1 — دستیار دوم

## فرم‌های ثبت‌شده

| Form key | Tool key | نسخه | رفتار |
|---|---|---|---|
| workspace.branch.create | workspace.branch.create | 1.0.0 | تکمیل فرم ایجاد شعبه |
| workspace.branch.update | workspace.branch.update | 1.0.0 | انتخاب شعبه با نام از دایرکتوری مجاز؛ کد فقط برای نام‌های تکراری؛ ویرایش فقط نام/استان/شهر پس از تأیید |

فرم فقط از Registry ثابت Backend ارائه می‌شود؛ کلاینت یا مدل نمی‌تواند Route، Service، Validation Rule یا Permission دلخواه ثبت کند.

فرم ویرایش شعبه فقط `branch_id` را اجباری می‌کند؛ حداقل یکی از `name`، `province` یا `city` باید پیش از Preview وارد شود. کد، وضعیت، شعبه اصلی و اطلاعات تماس در فرم و Tool allowlist نشده‌اند.

## Draft

- Draft با شناسه عمومی UUID و Scope دقیق User/Tenant/Workspace نگهداری می‌شود.
- داده فیلدها در دیتابیس به‌صورت encrypted cast ذخیره می‌شوند.
- کلید Idempotency به‌صورت HMAC ذخیره می‌شود؛ مقدار خام آن نگهداری نمی‌شود.
- عمر Draft برابر ۲۴ ساعت است.
- فیلدهای ناقص مجازند؛ هر مقدار واردشده با Schema همان فیلد اعتبارسنجی می‌شود.
- کلید ناشناخته و مقدار ناسازگار fail-closed است.
- فیلد اجباری را نمی‌توان با null پاک کرد.

## Preview و Approval

- Preview فقط وقتی مجاز است که تمام فیلدهای اجباری تکمیل شده باشند.
- Preview از ActionLifecycleService و Tool رسمی استفاده می‌کند.
- فرم پس از Preview قفل و غیرقابل ویرایش می‌شود؛ برای تغییر، Draft جدید ساخته شود.
- Preview فقط Action با وضعیت pending_approval تولید می‌کند.
- ثبت عملیات نیازمند فراخوانی صریح endpoint تأیید و سپس Execute است.
- تکمیل فرم، ساخت Draft یا مشاهده Preview هرگز عملیات را اجرا نمی‌کند.

## امنیت

- فرم‌ها فقط وقتی به کاربر نمایش داده می‌شوند که Tool متناظر در Workspace فعال مجاز باشد.
- عملیات هر Draft فقط در Scope سازنده آن قابل مشاهده و تغییر است.
- هیچ FK به Conversation/Memories یا ماژول دستیار دیگر وجود ندارد.
