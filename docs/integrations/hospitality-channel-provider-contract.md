# قرارداد اتصال کانال‌های فروش و رزرو هتل Lenya

وضعیت: **قرارداد معماری؛ هیچ Provider خارجی در این نسخه متصل یا تأییدشده نیست.**

این سند مرز اتصال Lenya به Channel Manager، OTA، سامانه رزرو مستقیم و سامانه‌های مدیریت فروش را مشخص می‌کند. قرارداد مستقل از Vendor است؛ مسیرها، امضاها، مدل موجودی و رفتار Retry واقعی هر Provider باید پیش از فعال‌سازی در Adapter اختصاصی همان Provider تطبیق داده شود.

## ۱. مرز اتصال و مالکیت داده

- Lenya مرجع نهایی موجودی اتاق، ظرفیت، نرخ، محدودیت اقامت، وضعیت رزرو، مهمان، پیش‌پرداخت، Folio و دفترکل هر Workspace است.
- Provider خارجی فقط از طریق Adapter مجاز است. Controller یا صفحه UI نباید مستقیماً API یک OTA را فراخوانی کند.
- یک Channel Manager ترجیحاً نقطه اتصال تعدادی کانال فروش باشد؛ اتصال مستقیم به چند OTA بدون قرارداد، مجوز و نگاشت مستقل برای هر کانال فرض نمی‌شود.
- داده‌های رزرو ورودی ابتدا در Inbox/Quarantine ثبت، امضا و اعتبارسنجی می‌شوند. فقط پس از تطبیق Workspace، شعبه، Room Type، تقویم، نرخ و ارز می‌توانند به گردش رزرو Lenya برسند.
- رزرو تأییدشده Lenya از مسیر `hospitality.reservation.confirmed` و تغییر/لغو از رویدادهای موجود Webhook منتشر می‌شوند. ارسال رویداد خروجی به معنی وجود اتصال دوطرفه یا تأیید Provider نیست.
- هیچ اتصال مستقیم به حساب کاربری یا اطلاعات ورود OTA مجاز نیست. API Key، token و signing secret فقط در Secret Store/Environment رمزگذاری‌شده نگهداری می‌شوند و هرگز به مرورگر، گزارش سلامت یا Checkpoint بازگردانده نمی‌شوند.

## ۲. نگاشت مدل Lenya

| مفهوم خارجی | مرجع موجود در Lenya | قاعده نگاشت |
|---|---|---|
| Property / Hotel | Workspace + شعبه | یک اتصال به یک Workspace و شعبه مشخص محدود شود؛ اتصال چندشعبه‌ای باید هر شعبه را صریحاً نگاشت کند. |
| Room Type | `hospitality_room_types` | نگاشت با شناسه پایدار خارجی به کد داخلی همان Workspace؛ نام نمایشی کلید تطبیق نیست. |
| Physical Room | `hospitality_rooms` | برای OTA عموماً موجودی Room Type منتشر می‌شود، نه اتاق فیزیکی؛ نگاشت اتاق فقط برای Providerهایی که تخصیص اتاق می‌خواهند. |
| Rate Plan | `hospitality_room_rates` | نرخ فعال، بازه اعتبار، حداقل شب، بیشینه ظرفیت و ارز باید بررسی شود. |
| Availability | رزروهای فعال و ظرفیت اتاق | Lenya مرجع موجودی است؛ مقدار قابل فروش باید از موجودی واقعی منهای رزروهای هم‌پوشان، محدودیت و Hold محاسبه شود. |
| Reservation | `hospitality_reservations` | شناسه خارجی در جدول نگاشت جداگانه ذخیره می‌شود؛ شناسه Provider هرگز جایگزین ID داخلی نیست. |
| Lifecycle | `hospitality_reservation_events` | هر Confirm/Modify/Cancel دارای revision، idempotency key، payload hash و Actor/Source باشد. |
| Deposit | سند پیش‌پرداخت و `hospitality_reservation_deposit_refunds` | مبلغ و ارز Snapshot؛ دریافت/استرداد فقط از حساب/درگاه مجاز و گردش دفترکل. |
| Stay / Folio | `hospitality_stays`, `hospitality_folios`, `hospitality_folio_items` | OTA نباید مستقیماً Check-in، Check-out یا تسویه Folio را اجرا کند مگر قرارداد تجاری مستقل و مجوز صریح تعریف شود. |

مهاجرت پایه فعلی برای رزرو، کلید idempotency را در محدوده Tenant/Workspace/Branch یکتا می‌کند و قیمت، مالیات، کل مبلغ و ارز را نگه می‌دارد. اما ستون/جدول نگاشت شناسه رزرو خارجی، Channel Account، Inbox رویداد خارجی، Outbox وضعیت همگام‌سازی و شناسه پیام Provider هنوز در این Schema دیده نشده‌اند. برای یکپارچگی واقعی باید Migration افزایشی و محدود به همین دامنه ساخته شود؛ افزودن ستون‌های بی‌معنا به جدول رزرو یا استفاده از `idempotency_key` داخلی برای ذخیره شناسه OTA ممنوع است.

## ۳. قرارداد عملیات کانال

هر Adapter باید نگاشت و قابلیت‌های پشتیبانی‌شده را اعلام کند و برای عملیات زیر رفتار مشخص داشته باشد:

1. **Connection validation**: بررسی اعتبارنامه، حساب Property، مجوزهای API و قابلیت‌های واقعی Provider بدون ارسال سفارش/رزرو مالی.
2. **Metadata sync**: دریافت/همگام‌سازی Property، Room Type، Rate Plan، ظرفیت، منطقه زمانی و ارزهای پشتیبانی‌شده.
3. **Availability / Rates / Inventory (ARI)**: انتشار بازه‌ای، با revision یا sequence؛ درخواست قدیمی نباید موجودی جدیدتر را بازنویسی کند.
4. **Reservation create**: ثبت Inbox خام و شناسه خارجی؛ اعتبارسنجی قبل از ایجاد رزرو داخلی؛ بررسی هم‌پوشانی زیر قفل اتاق/Room Type؛ عدم پذیرش مجدد همان رویداد.
5. **Reservation modify**: کنترل revision و تفاوت Snapshot؛ اصلاح تاریخ یا نوع اتاق فقط از سرویس رسمی رزرو و با قفل ظرفیت انجام شود.
6. **Reservation cancel**: دلیل و Snapshot جریمه/مبلغ قابل استرداد مستقل ثبت شود؛ لغو کانال به معنی ارسال خودکار Refund نیست.
7. **Status acknowledgement**: نتیجه پردازش با correlation ID و Provider event ID پاسخ داده شود. پاسخ موفق فقط بعد از Commit رزرو/رویداد داخلی ارسال شود.
8. **Reconciliation**: اختلاف بین رزروهای Provider و Lenya به‌صورت گزارش قابل بررسی ارائه شود؛ هیچ عملیات اصلاح خودکار روی دفترکل یا رزروهای مالی بدون تأیید مجاز نیست.

### قرارداد تبادل پیشنهادی (Canonical Envelope)

```json
{
  "schema_version": "1",
  "provider": "provider_adapter_key",
  "connection_id": "opaque-connection-id",
  "event_id": "provider-event-id",
  "event_type": "reservation.created",
  "occurred_at": "2026-01-01T10:00:00Z",
  "provider_property_id": "external-property-id",
  "provider_reservation_id": "external-reservation-id",
  "provider_revision": "provider-sequence-or-version",
  "idempotency_key": "stable-provider-event-key",
  "correlation_id": "request-correlation-id",
  "data": {}
}
```

این Envelope قرارداد داخلی پیشنهادی است، نه فرمت API یک Vendor. Adapter باید payload واقعی Vendor را به این ساختار تبدیل کند، امضا و زمان را پیش از ذخیره بررسی کند و داده خام حساس را رمزگذاری یا حداقل‌سازی کند.

## ۴. قیود رزرو و جلوگیری از Overbooking

- درخواست availability صرفاً Snapshot اطلاع‌رسانی است؛ تنها عملیات Commit رزرو مرجع نهایی ظرفیت محسوب می‌شود.
- Adapter باید یک عملیات hold کوتاه‌مدت و اتمیک برای نوع اتاق/بازه تاریخ استفاده کند یا معادل قابل اثبات Provider را پیاده کند. در غیر این صورت ایجاد رزرو خارجی در رقابت با رزرو مستقیم Lenya می‌تواند Overbooking ایجاد کند و اتصال تا رفع این محدودیت نباید فعال شود.
- عملیات داخلی زیر یک ترتیب قفل ثابت انجام شود: اتصال/نگاشت → Room Type یا منبع موجودی → رزروهای هم‌پوشان → رزرو/رویداد. تمام Queryها Tenant، Workspace و Branch را مقید کنند.
- اگر Provider فقط Room Type-level availability دارد، مقدار ارسال‌شده باید ظرفیت تجمیعی همان Room Type باشد؛ اتاق فیزیکی به‌عنوان موجودی مستقل منتشر نشود.
- ارسال ARI از Outbox دارای revision انجام شود. فقط آخرین revision ارسال‌نشده معتبر است؛ پاسخ دیررس به revision قدیمی نباید وضعیت همگام‌سازی revision جدید را Complete نشان دهد.
- نبود نگاشت اتاق/نرخ/ارز یا ابهام در نوع اتاق باید رویداد را به حالت نیازمند بررسی ببرد، نه اینکه نزدیک‌ترین رکورد با نام مشابه را انتخاب کند.

## ۵. Idempotency، Retry و Webhook

- کلید یکتا باید حداقل شامل `provider + connection + provider_event_id` باشد؛ قید یکتای دیتابیس تضمین نهایی است.
- payload hash برای تشخیص استفاده دوباره یک کلید با محتوای متفاوت ذخیره شود. تکرار عین رویداد، نتیجه قبلی را بازمی‌گرداند؛ کلید تکراری با payload متفاوت Conflict است.
- Outbox و تغییر مدل رزرو در یک تراکنش Commit شوند. انتشار به Provider پس از Commit از طریق Queue انجام شود؛ شکست شبکه نباید تراکنش رزرو یا دفترکل را Rollback کند.
- Retry فقط برای خطاهای موقت (timeout، 429، 5xx، قطع ارتباط) با exponential backoff، jitter و سقف تلاش انجام شود. خطای اعتبارنامه، Mapping و Schema دائمی است و باید نیازمند اقدام اپراتور شود.
- قبل از Retry بررسی شود Provider idempotency واقعی را پشتیبانی می‌کند یا خیر. در نبود آن، عملیات مبهم پس از timeout نباید کورکورانه دوباره Create شود؛ ابتدا با external reference وضعیت Provider استعلام شود.
- پیام ورودی فقط پس از اعتبارسنجی HMAC یا روش رسمی امضای Provider پذیرفته شود. timestamp window، replay protection، اندازه بدنه، Content-Type، rotation کلید و محدودیت نرخ الزامی‌اند.
- Redirect و مقصدهای شبکه کنترل‌نشده پذیرفته نشوند. خروجی به Provider باید از allow-list میزبان دقیق، HTTPS، DNS validation/pinning و timeout استفاده کند.
- متن خطا و payload شامل نام، ایمیل، تلفن، اطلاعات پرداخت یا Secret نباید در لاگ عمومی ثبت شود.

## ۶. قرارداد کانال‌های فروش غیرهتلی

برای کانال فروش بیرونی، اتصال باید با Adapter جدا از OTA رزرو هتل انجام شود. هر کانال باید قابلیت‌های واقعی خودش را اعلام کند:

- Product/SKU mapping و واحد سنجش؛
- Warehouse/Branch mapping؛
- Price list، ارز، مالیات و تخفیف؛
- سفارش، قلم‌ها، مشتری، آدرس و زمان تحویل؛
- رزرو/آزادسازی موجودی و وضعیت Fulfilment؛
- لغو، برگشت، Refund و کارمزد Provider؛
- External order ID، Event ID، Revision و idempotency.

قرارداد فعلی Import سفارش فروش/خرید، هر ردیف را یک پیش‌نویس تک‌قلمی می‌سازد و گروه‌بندی چند ردیف در یک سفارش چندقلمی ندارد. این قابلیت نباید به‌عنوان اتصال کامل Marketplace معرفی شود. پیش از پذیرش سفارش واقعی چندقلمی، باید Batch/Document Group، نگاشت کد SKU، کنترل قیمت و مالیات، تخصیص انبار، وضعیت تحویل، کارمزد کانال و تسویه مالی پیاده‌سازی و آزمون شود. Import فعلی فقط Draft ایجاد می‌کند؛ فروش قطعی، کسر موجودی، دریافت وجه یا سند حسابداری را از طریق فایل خارجی اجرا نمی‌کند.

## ۷. Outbox عملیات کانال‌های فروش

برای عملیات خروجی کانال‌های فروش، یک Outbox داخلی با جدول `commerce_channel_operations` و سرویس `CommerceChannelOperationService` فراهم شده است. این زیرساخت انتقال واقعی به Provider نیست؛ فقط اجرای آیندهٔ Adapterها را با محدوده، Retry و Audit کنترل می‌کند.

- عملیات فعلی قابل‌مدل‌سازی عبارت‌اند از `catalog.publish`، `inventory.publish`، `orders.pull`، `orders.cancel`، `orders.refund` و `settlements.pull`. هر Adapter تنها قابلیت‌هایی را می‌تواند اجرا کند که در `capabilities()` اعلام کرده است.
- هر عملیات در Tenant، Workspace و Branch مشخص ذخیره می‌شود. کلید یکتا در محدوده Workspace و Provider همراه با SHA-256 payload hash، تکرار عین درخواست را به همان شناسه قبلی متصل می‌کند؛ استفاده از کلید برای محتوای متفاوت Conflict است.
- Payload قبل از ذخیره با کلید برنامه رمزگذاری می‌شود؛ Cursor ادامه صفحه نیز رمزگذاری‌شده می‌ماند. Payload، Cursor، پاسخ خام، Secret و متن Exception در Audit یا داشبورد سلامت منتشر نمی‌شوند.
- Worker پیش از هر فراخوانی Provider مجدداً فعال بودن Workspace/سازمان، وضعیت اشتراک، عضویت درخواست‌کننده، مجوز ماژول، دسترسی Branch و قابلیت Adapter را بررسی می‌کند. لغو عضویت یا دسترسی بعد از صف‌شدن، عملیات را با خطای غیرحساس `operation_scope_unavailable` متوقف می‌کند؛ عملیات مالی `orders.refund` و `settlements.pull` علاوه بر مجوز فروش به پشتیبانی Finance در پروفایل و `finance.manage` نیاز دارند.
- پردازش با قفل ردیف، Lease پانزده‌دقیقه‌ای و Processing Token انجام می‌شود. Worker قدیمی پس از انقضای Lease نمی‌تواند پاسخ دیررس خود را روی تلاش جدید بنویسد. Job یکتا نیز از صف‌شدن هم‌زمان چند Job برای یک شناسه جلوگیری می‌کند.
- شکست‌های موقت با کد عمومی، تلاش محدود و backoff افزایشی تا سقف یک ساعت زمان‌بندی می‌شوند. شکست نهایی، Provider پیکربندی‌نشده یا قابلیت پشتیبانی‌نشده به‌صورت وضعیت پایدار و Audit ثبت می‌شود.
- فرمان `commerce-channels:recover-operations` هر پنج دقیقه عملیات موعدرسیده و Lease منقضی را بازیابی می‌کند. داشبورد سلامت فقط شمارش صف‌ها، تلاش‌های موعدرسیده، پردازش‌های قدیمی و شکست‌های ۲۴ ساعت اخیر را نشان می‌دهد؛ اجرای واقعی Scheduler/Worker همچنان باید در محیط مقصد پایش شود.
- عملیات Provider باید همان `idempotency_key` داخلی را در درخواست بیرونی به کلید Idempotency Provider نگاشت کند. اگر Provider چنین تضمینی ندارد، Adapter باید پس از نتیجه مبهم ابتدا وضعیت سفارش/تراکنش بیرونی را استعلام کند و نباید Refund/Create را کورکورانه تکرار کند.
- این Outbox هنوز Channel Account، نگاشت واقعی SKU/انبار/نرخ، نگاشت شناسه سفارش بیرونی و Inbox رویدادهای ورودی را به‌عنوان اتصال عملیاتی کامل فراهم نمی‌کند. تا وقتی Adapter اختصاصی، Secret معتبر و Sandbox Contract Test تأیید نشده باشد، هیچ کانالی Connected یا Delivery Verified محسوب نمی‌شود.

## ۸. تفکیک Secret، Tenant و مجوز

- هر Connection باید Tenant، Workspace و در صورت نیاز Branch scope مستقل داشته باشد. کلید Provider فقط به یک اتصال محدود شود.
- مدیر Workspace فقط اتصال‌های همان Workspace را مدیریت می‌کند؛ Platform Admin به داده خام مهمان یا Secretها دسترسی ضمنی ندارد.
- عملیات اتصال، چرخش Secret، غیرفعال‌سازی، Sync دستی، Retry، Mapping change و ورود رزرو خارجی Audit شود.
- سطح دسترسی جدا برای View، Manage Connection، Approve Conflict و Finance Refund لازم است.
- گزارش سلامت باید تعداد صف، آخرین Sync موفق، سن قدیمی‌ترین پیام، خطای دسته‌بندی‌شده و وضعیت Retry را ارائه کند؛ Secret، URL حساس، Guest Data و payload کامل را نمایش ندهد.

## ۹. مراحل فعال‌سازی واقعی

1. مالک محصول یک Provider/Channel Manager را انتخاب و قرارداد فنی رسمی، Sandbox، محدوده کشور/Property و مجوزهای API را ارائه کند.
2. Adapter اختصاصی با ماتریس قابلیت‌ها و Contract Test همان Sandbox ساخته شود.
3. Migration افزایشی برای Connection، Mapping، Inbox، Outbox و reconciliation لازم طراحی و با قیود Tenant/Workspace/Branch اجرا شود.
4. تست امضای Webhook، replay، duplicate، out-of-order events، رقابت رزرو مستقیم/کانال، ARI revisions، partial failure، cancel/refund، ارز/مالیات و قطع Worker انجام شود.
5. ابتدا محیط Sandbox و یک Workspace/Branch آزمایشی فعال شود؛ سپس پس از تأیید مالک محصول، انتشار عملیاتی انجام شود.

## ۱۰. وضعیت فعلی Lenya

- موجود: گردش رزرو داخلی، availability، rate snapshots، revision، idempotency، reservation event/audit، لغو، پیش‌پرداخت، ثبت Refund در دفترکل و رویدادهای Webhook خروجی.
- موجود: Webhook خروجی عمومی با امضا، Idempotency-Key، صف و retry کنترل‌شده؛ این زیرساخت به‌تنهایی Adapter OTA یا همگام‌سازی ARI نیست.
- موجود: Outbox عملیات کانال فروش با Payload رمزگذاری‌شده، idempotency، Worker یکتا، Lease/processing token، بازیابی زمان‌بندی‌شده، کنترل مجدد مجوز در زمان اجرا و داشبورد سلامت صف؛ این زیرساخت هنوز Adapter زنده/نگاشت سفارش/موجودی/اتصال Provider محسوب نمی‌شود.
- موجود: Import پیش‌نویس فروش/خرید و Adapterهای عمومی Import/Export؛ Import فروش یک سفارش Draft تک‌قلمی به‌ازای هر ردیف ایجاد می‌کند.
- **هنوز موجود/اثبات‌شده نیست:** Provider اختصاصی OTA/Channel Manager، دریافت/ارسال رزرو واقعی، ARI دوطرفه، Channel Mapping، Inbox/Outbox رزرو خارجی، اتصال Marketplace فروش و تسویه کارمزد کانال.
- بنابراین هیچ سرویس خارجی به‌عنوان متصل، قابل‌رزرو یا تأییدشده اعلام نمی‌شود؛ انتخاب Provider و دسترسی Sandbox شرط ادامه پیاده‌سازی اختصاصی است.
