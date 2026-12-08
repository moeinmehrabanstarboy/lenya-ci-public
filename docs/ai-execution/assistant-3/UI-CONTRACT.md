# دستیار سوم — قرارداد اتصال رابط کاربری

## حافظه و Scope

در UI دو محدوده مستقل و واضح ارائه شود:
- «حافظه خصوصی من» با scope=private: متعلق به حساب کاربر واردشده و مستقل از Workspace انتخاب‌شده.
- «حافظه فضای کاری» با scope=workspace: دانش مشترک همان Workspace.

قواعد UI:
- Scope جاری باید واضح باشد و هنگام جابه‌جایی Conversation اشتباه نشود.
- نمایش Workspace Memory فقط بعد از دریافت داده مجاز از Backend انجام شود.
- ایجاد، ویرایش و حذف Workspace Memory فقط برای کاربری با workspace.manage در دسترس است.
- sensitivity=confidential فقط برای مدیر مجاز نمایش داده شود؛ به UI اعتماد نکنید و فیلتر سمت Backend مرجع نهایی است.
- هر ذخیره یا ویرایش باید checkbox/consent صریح داشته باشد.
- Private Memory نباید در صفحه اعضای Workspace یا ابزارهای مدیریت اعضا ظاهر شود و برای CRUD آن نیازی به Context فعال Tenant/Workspace نیست.
- پیش‌فرض انقضا: ۹۰ روز Private و ۱۸۰ روز Workspace، با انتخاب کاربر بین ۱ تا ۳۶۵ روز.
- source_id و conversation_id رشته opaque هستند؛ UI آن‌ها را decode یا resolve نکند.

## Endpointهای Memory

- GET /api/ai/v1/memory?scope=private|workspace
- POST /api/ai/v1/memory
- PATCH /api/ai/v1/memory/{id}
- DELETE /api/ai/v1/memory/{id}?scope=private|workspace

فیلدهای اصلی: title، content، consent، source_type، source_id، source_title، sensitivity، expires_in_days و conversation_id (برای Private در صورت نیاز).

## منابع دانش

- GET /api/ai/v1/knowledge/sources
- POST /api/ai/v1/knowledge/sources با multipart file، consent و title اختیاری
- DELETE /api/ai/v1/knowledge/sources/{id}

فرمت قابل ارسال فقط TXT/MD/CSV متنی با UTF-8 معتبر (BOM اختیاری) و سقف فایل ۵ MB است؛ فایل Legacy با Encoding نامعتبر رد می‌شود. پردازش هر فایل حداکثر ۱۴۰۰ Chunk با اندازه ۴۰۹۶ نویسه و هم‌پوشانی ۲۵۶ نویسه تولید می‌کند. نمایش خطا باید برای فرمت/اندازه/MIME نامعتبر روشن باشد. وضعیت‌های منبع: pending، processing، ready، deleting، deleted. UI نباید فایل خام یا storage_path را مستقیماً دریافت کند.

## جست‌وجو و Citation

POST /api/ai/v1/knowledge/query:
{
  "query": "عبارت جست‌وجو",
  "limit": 5
}

هر Citation شامل source_id، source_title، source_checksum، snippet، page، chunk_reference، chunk_id و trust_boundary است. UI باید منبع، عنوان و مرجع Chunk را در کنار متن پاسخ نمایش دهد. برای فایل‌های متنی فعلی page ممکن است null باشد.

Snippet را به‌عنوان متن عادی غیرقابل‌اعتماد رندر کنید؛ HTML یا Markdown فعال نسازید، Tool call یا لینک فعال از متن Citation استخراج نکنید.

## Navigation

GET /api/ai/v1/navigation/targets فهرست Targetهای مجاز کاربر جاری را می‌دهد. UI فقط Target برگشتی را نمایش می‌دهد. URL دلخواه ساخته‌شده توسط مدل، query string آزاد یا لینک خارجی را به‌عنوان Navigation داخلی اجرا نکنید.

Registry علاوه بر داشبورد و امور مالی، Targetهای فروشگاه و کاتالوگ، عملیات/انبار، رستوران، مرکز بازی، هتل/اقامتگاه، تولید/کارخانه، پروژه‌ها، چک، صورتحساب مالیاتی و گزارش‌های مجاز را نیز براساس Permission کاربر فهرست می‌کند.

هر Target شامل key، label، route_name، url نسبی، scope و required_permission است. route_name/parameters برای نمایش/دیباگ قرارداد هستند؛ Permission در Backend همچنان مرجع نهایی است.

## خطاها

Envelope:
- موفق: data، meta.request_id، errors=[]
- خطا: data=null، meta.request_id، errors[{code,message,details?}]

request_id برای پشتیبانی و عیب‌یابی امن است؛ متن کامل حافظه، فایل یا Prompt نباید در Log رابط کاربری ثبت شود.


## قرارداد نمایش و نگهداری Citation

رویداد SSE با نام `citation` به پیام Assistant جاری متصل می‌شود. شکل قابل مصرف در رابط:
- `id`: شناسه یکتای Citation در محدوده پیام.
- `title`: عنوان منبع.
- `excerpt`: متن Snippet.
- `page`: شماره صفحه یا null.
- `sourceType`: برای اسناد RAG مقدار `knowledge`.

Backend باید provenance را نیز کنار Citation نگه دارد: `source_id`, `source_checksum`, `chunk_reference`, `chunk_id` و `trust_boundary=untrusted_source_data`. UI این مقادیر را داده می‌داند و هرگز آن‌ها را به دستور، HTML یا Tool call تبدیل نمی‌کند.

لینک داخلی Citation به‌طور پیش‌فرض وجود ندارد. فقط در صورت داشتن شناسه Navigation Target مجاز که مستقلاً از `GET /navigation/targets` برگشته و با همان شناسه تطبیق داده شده باشد، UI می‌تواند لینک هم‌مبدأ بسازد؛ URL ساخته‌شده توسط مدل یا محتوای Source مجاز نیست.

**ماندگاری:** Core باید Citationهای پاسخ را در `AiMessage.metadata.citations` ذخیره کند، در پاسخ History با کلید سطح‌بالای `citations` ارائه دهد و در idempotent replay نیز دوباره در اختیار Client بگذارد. Client فعلی هنگام normalize پیام History از `value.citations` می‌خواند و رویدادهای جاری `citation` را جداگانه به پیام فعال اضافه می‌کند.
