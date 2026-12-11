# Form Registry v1 — دستیار دوم

## فرم‌های ثبت‌شده

| Form key | Tool key | نسخه | رفتار |
|---|---|---|---|
| `workspace.branch.create` | `workspace.branch.create` | 1.0.0 | تکمیل فرم ایجاد شعبه |
| `projects.project.create` | `projects.project.create` | 1.0.0 | تکمیل فرم ایجاد پروژه |

فرم فقط از Registry ثابت Backend ارائه می‌شود؛ کلاینت یا مدل نمی‌تواند Route، Service، Validation Rule یا Permission دلخواه ثبت کند. فرم فقط هنگامی فهرست می‌شود که Tool متناظر در Workspace فعال برای همان کاربر مجاز باشد.

## فیلدها

### ایجاد شعبه
- ضروری: `name`, `code`
- اختیاری: `phone`, `email`, `country_code`, `province`, `city`, `address`, `postal_code`, `is_main`, `status`
- ثبت نهایی از `CreateBranch` عبور می‌کند.

### ایجاد پروژه
- ضروری: `code`, `title`
- اختیاری: `branch_id`, `client_party_id`, `contractor_party_id`, `location`, `starts_on`, `ends_on`
- ثبت نهایی از `ProjectAccountingService` عبور می‌کند؛ فرم امکان تعیین مبلغ مالی را به مدل نمی‌دهد.

## Draft
- Draft با شناسه عمومی UUID و Scope دقیق User/Tenant/Workspace نگهداری می‌شود.
- داده فیلدها در دیتابیس به‌صورت encrypted cast ذخیره می‌شوند.
- کلید Idempotency به‌صورت HMAC ذخیره می‌شود؛ مقدار خام آن نگهداری نمی‌شود.
- عمر Draft برابر ۲۴ ساعت است.
- فیلدهای ناقص مجازند؛ هر مقدار واردشده با Schema همان فیلد اعتبارسنجی می‌شود.
- کلید ناشناخته و مقدار ناسازگار fail-closed است.
- فیلد اجباری را نمی‌توان با null پاک کرد.
- Idempotency یک Draft به درخواست اولیه متصل است؛ تغییرات بعدی Draft باعث ایجاد Draft تکراری در Retry همان درخواست نمی‌شوند.

## Preview و Approval
- Preview فقط وقتی مجاز است که تمام فیلدهای اجباری تکمیل شده باشند.
- Preview از ActionLifecycleService و Tool رسمی استفاده می‌کند.
- فرم پس از Preview قفل و غیرقابل ویرایش می‌شود؛ برای تغییر، Draft جدید ساخته شود.
- Preview فقط Action با وضعیت `pending_approval` تولید می‌کند.
- ثبت عملیات نیازمند فراخوانی صریح endpoint تأیید و سپس Execute است.
- تکمیل فرم، ساخت Draft یا مشاهده Preview هرگز عملیات را اجرا نمی‌کند.

## API و Scope
- `GET /forms`
- `GET /forms/{formKey}`
- `POST /forms/{formKey}/drafts`
- `PATCH /form-drafts/{draft}`
- `POST /form-drafts/{draft}/preview`
- عملیات هر Draft فقط در Scope سازنده آن قابل مشاهده و تغییر است.
- هیچ FK به Conversation/Memories یا ماژول دستیار دیگر وجود ندارد.

## رابط کاربری
این شاخه قرارداد API و Backend فرم را ارائه می‌دهد؛ رندر فرم و تعامل UI در مرز مالکیت دستیار چهارم قرار دارد. Backend مستقل از UI قابل تست و استفاده است.
