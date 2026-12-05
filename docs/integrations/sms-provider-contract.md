# قرارداد اتصال سرویس‌دهنده پیامک Lenya

این قرارداد برای Adapter عمومی HTTP است. تا زمانی که نام Provider تجاری انتخاب نشده، هیچ endpoint یا قالب اختصاصی برای یک شرکت خاص فرض نمی‌شود.

## ۱. تنظیمات سرور

مقادیر زیر فقط در Environment سرور تنظیم شوند و هرگز در مخزن یا پاسخ API قرار نگیرند:

- `SMS_ENABLED=true`
- `SMS_PROVIDER=generic_http`
- `SMS_API_URL=https://sms-provider.example/api/messages`
- `SMS_ALLOWED_HOSTS=sms-provider.example` — نام میزبان دقیق، بدون wildcard و جداشده با کاما
- `SMS_API_KEY=...`
- `SMS_SENDER_ID=...`
- `SMS_DLR_SECRET=...` — Secret مستقل برای امضای گزارش تحویل
- `SMS_TIMEOUT=10`

Adapter فقط HTTPS روی پورت ۴۴۳، میزبان دقیقاً مجاز، IPv4 عمومی و cURL DNS pinning را می‌پذیرد؛ اطلاعات ورود در URL، Query، Fragment، Redirect و Proxy محیطی پذیرفته نمی‌شوند. مقدار `SMS_ENABLED` به‌صورت پیش‌فرض خاموش است.

## ۲. درخواست ارسال

Lenya یک درخواست POST با JSON و Bearer Token به `SMS_API_URL` می‌فرستد:

```http
Authorization: Bearer <SMS_API_KEY>
Accept: application/json
Content-Type: application/json
Idempotency-Key: <stable-key>
```

```json
{
  "to": "+491234567890",
  "from": "LENYA",
  "text": "پیام تراکنشی",
  "idempotency_key": "stable-key"
}
```

Provider باید کلید Idempotency را برای جلوگیری از ارسال تکراری رعایت کند. پاسخ موفق باید JSON شامل یکی از دو فیلد `message_id` یا `id` با مقدار رشته یا عدد صحیح باشد؛ شناسه پس از تبدیل به رشته و حذف فاصله‌های ابتدا/انتها به ۱۲۰ نویسه محدود می‌شود. پاسخ HTTP ناموفق باعث retry کنترل‌شده Job می‌شود.

## ۳. گزارش تحویل (DLR)

Provider باید پس از مشخص‌شدن نتیجه، به این مسیر POST بزند:

`/api/v1/sms/delivery-report`

بدنه JSON:

```json
{
  "message_id": "provider-message-id",
  "status": "delivered",
  "status_code": 200
}
```

`status` فقط `delivered` یا `failed` است؛ `status_code` اختیاری و بین 100 تا 599 است.

Headers اجباری:

- `X-Sms-Timestamp`: زمان Unix برحسب ثانیه
- `X-Sms-Signature`: HMAC-SHA256 هگزادسیمال

امضا به این صورت محاسبه می‌شود:

```text
hex(HMAC-SHA256(SMS_DLR_SECRET, timestamp + "." + raw_request_body))
```

سرور اختلاف زمان بیش از ۳۰۰ ثانیه، امضای نامعتبر یا Secret خالی را رد می‌کند. گزارش ابتدا به‌صورت idempotent ذخیره می‌شود و سپس Job اعمال وضعیت را انجام می‌دهد؛ اگر پیام هنوز در دیتابیس موجود نباشد، Worker بازیابی گزارش معلق را دوباره بررسی می‌کند.

## ۴. نکات تحویل به Provider

- شناسه `message_id` باید در پاسخ ارسال و callback دقیقاً یکسان باشد.
- Callback باید با همان بایت‌های بدنه خام امضا شود؛ تغییر فاصله‌گذاری یا ترتیب/محتوای JSON پس از امضا باعث رد درخواست می‌شود.
- Callback تکراری باید قابل ارسال مجدد باشد؛ ثبت گزارش و اعمال آن idempotent است.
- Provider نباید Secret امضا را در URL، Query String یا بدنه گزارش ارسال کند.
- پیش از فعال‌سازی، قرارداد request/response و callback واقعی Provider باید در محیط آزمایشی آن تطبیق داده شود.

## ۵. وضعیت فعلی

قرارداد عمومی و کنترل‌های شبکه/امضا در کد پیاده‌سازی شده‌اند. اتصال اختصاصی، نام فیلدهای واقعی و تأیید تحویل باید پس از انتخاب Provider تجاری در محیط Sandbox آن اعتبارسنجی شود.
