# Checkpoint — Choslo / Hospitality Reservation Booking Wizard

**آخرین به‌روزرسانی:** 2026-12-17  
**مخزن:** `moeinmehrabanstarboy/lenya-ci-public`  
**شاخه مأموریت:** `feature/reservation-booking-wizard`  
**شاخه پایه:** `development`  
**SHA پایه و HEAD هنگام ایجاد شاخه:** `cad7bb05e3c98a4560d5e224953330982dc0d569`  
**main هنگام شروع:** `6f878f5185a94fc7e0757593202f8948fccdd7bd` — بدون تغییر.

## وضعیت Git و حاکمیت
- شاخه از آخرین development در زمان شروع ساخته شد.
- Branch authorization دقیق در `AGENTS.md` و `docs/coordination/branch-governance.md` ثبت شده است.
- Root checkpoint به مأموریت جدید اشاره می‌کند.
- آخرین commit ثبت‌شده در این مرحله: `d09219e5aef8d7f115a1b08c8c955f13d479eade`.
- تمام commitها فقط روی `feature/reservation-booking-wizard` هستند؛ هیچ تغییری روی development یا main انجام نشده است.
- هیچ PR یا Merge انجام نشده است؛ ادغام نیازمند اجازه صریح جداگانه است.

## معماری رزرو تأییدشده
- صفحه اجرایی فعلی: `resources/js/pages/verticals/hospitality/live/index.tsx`؛ صفحه reservations فعلی به همین صفحه compatibility-export می‌کند.
- UI فعلی فرم تک‌صفحه‌ای و باز/بسته‌شونده دارد.
- تقویم مشترک فارسی برای تک‌تاریخ‌ها در `resources/js/components/ui/persian-date-picker.tsx` و تبدیل شمسی/Gregorian در `resources/js/lib/persian-calendar.js` وجود دارد.
- ظرفیت از `GET /workspaces/{workspace}/branches/{branch}/hospitality/availability` دریافت می‌شود. `HospitalityService::availability` اعتبارسنجی تاریخ، تعداد مهمان، ظرفیت، اتاق‌های آماده/اشغال، overlap و تعرفه معتبر را انجام می‌دهد.
- ایجاد رزرو از `POST /.../hospitality/reservations` استفاده می‌کند. `HospitalityService::createReservation` تراکنش، scope، permission، محاسبه دقیق قیمت، مالیات، پیش‌پرداخت، قفل اتاق/تعرفه، overlap، payload hash و idempotency را اعمال می‌کند.
- مدل فعلی فقط یک اتاق، یک نرخ و یک `guest_count` دارد. تفکیک بزرگسال/کودک/سن و رزرو چنداتاقی در schema/API موجود نیست؛ رابط نباید این قابلیت‌ها را وانمود کند.
- تاریخ‌های API در قالب ISO Gregorian `YYYY-MM-DD` باقی می‌مانند؛ فقط نمایش UI شمسی است.

## کارهای تکمیل‌شده
- اتصال GitHub، شاخه‌ها، HEADهای development/main، root checkpoint، AGENTS و branch governance بررسی شدند.
- شاخه اختصاصی از development HEAD `cad7bb05e3c98a4560d5e224953330982dc0d569` ساخته شد.
- شاخه جدید مطابق governance در AGENTS و Branch Governance مجاز شد.
- Root checkpoint برای مأموریت به‌روز شد.
- تجربه عمومی رزرو جاباما/جاجیگا به‌عنوان مرجع کلی تقویم بازه‌ای، نمایش تاریخ/نفرات و کاهش گام‌های ورودی بررسی شد؛ طراحی اختصاصی Lenya خواهد بود.

## کارهای نیمه‌تمام / باز
- صفحه مستقل wizard و route کنترلر/روت.
- calendar range واقعی با انتخاب ورود/خروج، محدوده بصری، روزهای گذشته غیرفعال و تعداد شب‌ها.
- مرحله تعداد مهمان، اتاق آزاد و تعرفه معتبر؛ بروزرسانی ظرفیت بعد از تغییر تعداد.
- مرحله رزروکننده و بازبینی قیمت؛ نمایش برآورد واضح و تأکید بر قیمت نهایی سرور.
- ثبت نهایی با idempotency موجود و حفظ state در بازگشت/خطا.
- اتصال CTA اصلی و نگه‌داشتن فرم قدیمی به‌عنوان fallback بسته.
- تست‌های قراردادی جدید، اجرای CI دقیق روی HEAD نهایی، build/type-check، security و بررسی responsive/accessibility.

## فایل‌های تغییرکرده
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/reservation-booking-wizard/DEVELOPMENT_CHECKPOINT.md`

## تست‌ها و نتایج واقعی
- جست‌وجوی branch/ref و تأیید پایه development: موفق.
- بررسی controller/service/UI/test فعلی Hospitality: موفق.
- بررسی Persian date picker/calendar helpers موجود: موفق.
- تست اجرای محلی هنوز انجام نشده است.
- بررسی وب منابع عمومی فقط برای الگوهای عمومی UX بوده است؛ هیچ کد یا محتوای آن‌ها کپی نمی‌شود.

## اقدام دقیق بعدی
1. ساخت صفحه Inertia مستقل برای wizard با همان pageData موجود.
2. افزودن route GET و primary CTA از صفحه عملیات رزرو.
3. پیاده‌سازی calendar range و fetch ظرفیت از endpoint فعلی.
4. اتصال POST به createReservation موجود و ایجاد تست قراردادی.
5. اجرای CI exact-head و اصلاح تمام شکست‌ها.

**قواعد:** فقط `feature/reservation-booking-wizard`؛ هیچ commit روی development یا main؛ main دست‌نخورده؛ هیچ PR/merge بدون اجازه صریح؛ preserve تمام refهای تاریخی.


## برش پیاده‌سازی Wizard — 2026-12-17

HEAD کد در حال اعتبارسنجی: edab29eec1015b75367596f89472ed690c35e804  
آخرین commit ثبت Checkpoint ریشه: d3572b4775176314e5c5d75d91c7a94fdf9db6d3

### کد و اتصال‌ها
- صفحه جدید: resources/js/pages/verticals/hospitality/reservations/create.tsx.
- Route جدید: GET /workspaces/{workspace}/branches/{branch}/hospitality/reservations/new.
- Controller جدید: HospitalityController::reservationWizardPage که HospitalityService::pageData موجود را مصرف می‌کند.
- CTA اصلی در صفحه عملیات رزرو به Wizard وصل شد؛ فرم تک‌صفحه‌ای قدیمی به fallback جمع‌شده تبدیل شد.
- تقویم بازه‌ای شمسی دوماهه با range highlight، روز جاری، غیرفعال‌سازی روزهای گذشته و محاسبه تعداد شب‌ها پیاده شد.
- مرحله جزئیات اقامت، تعداد کل مهمان، ساعت‌های اختیاری، ظرفیت زنده، انتخاب فقط اتاق‌هایی با تعرفه معتبر، و انتخاب یک تعرفه پیاده شد.
- اطلاعات رزروکننده و بازبینی به تفکیک نمایش داده می‌شوند؛ برآورد مبلغ در موبایل و دسکتاپ قابل مشاهده است و محاسبه قطعی صریحاً بر عهده سرور باقی می‌ماند.
- Submit به مسیر ثبت موجود متصل است و کلید idempotency برای payload یکسان حفظ می‌شود. در خطا، مرحله مرتبط باز می‌شود و داده‌های client state از بین نمی‌روند.
- فرم قدیمی به عنوان مسیر جایگزین حفظ شد؛ هیچ PII از Wizard در localStorage/sessionStorage یا URL ذخیره نمی‌شود.

### فایل‌های تغییرکرده
- AGENTS.md
- docs/coordination/branch-governance.md
- docs/DEVELOPMENT_CHECKPOINT.md
- docs/reservation-booking-wizard/DEVELOPMENT_CHECKPOINT.md
- app/Http/Controllers/Workspaces/HospitalityController.php
- routes/hospitality.php
- resources/js/pages/verticals/hospitality/live/index.tsx
- resources/js/pages/verticals/hospitality/reservations/create.tsx
- tests/Frontend/Hospitality/reservation-booking-wizard.test.mjs
- package.json

### تست و شواهد
- Oxfmt روی فایل‌های فرانت‌اند: success، workflow run 50097392189.
- Security/dependency audit روی implementation HEAD edab29e: success، run 50097679860.
- Full quality/test run 50097679962: pending.
- MySQL validation run 50097680046: pending.
- CIهای قدیمی‌تر روی SHAهای متفاوت cancelled/in progress بوده‌اند و final pass محسوب نمی‌شوند.
- تست مرورگر واقعی، ابعاد موبایل/دسکتاپ، keyboard و screen reader هنوز اجرا نشده‌اند.

### اقدام بعدی
1. نتیجه jobهای exact HEAD edab29e را بررسی کن.
2. خروجی واقعی static quality، frontend contracts، TypeScript/build و PHPUnit را استخراج کن.
3. هر failure را در همین شاخه اصلاح و CI کامل را دوباره اجرا کن.
4. branch main untouched بماند و هیچ ادغام/PR merge بدون دستور جداگانه مالک انجام نشود.

وضعیت: پیاده‌سازی اولیه آمادهٔ اعتبارسنجی CI است؛ هنوز merge-ready اعلام نمی‌شود تا تست‌ها و QA مرورگر تکمیل شوند.

## API ظرفیت شبانه برای تقویم رزرو — 2026-12-17

**HEAD پیش از تغییر:** `5987b09cf89a487a87283847e7c44f0a79752554`

- endpoint خواندنی `GET /availability/calendar` در گروه route احراز هویت‌شده Workspace/Branch پیاده شد.
- سرویس شب‌هایی را که هیچ اتاق فعال با ظرفیت کافی آزاد نیست برمی‌گرداند.
- روز خروج مطابق بازه نیمه‌باز رزرو از شبِ آن روز جدا است و به‌صورت نادرست به‌عنوان شبِ اشغال مسدود نمی‌شود.
- تست Feature برای اشغال دو اتاق در یک بازه و assert کردن روزهای بدون ظرفیت افزوده شد.
- API فقط راهنمای تقویم است؛ ظرفیت کل بازه، تعرفه معتبر، هم‌پوشانی و ثبت نهایی همچنان در مسیرهای فعلی سرور تأیید می‌شوند.
- تست هنوز روی این commit اجرا نشده است؛ نتیجه واقعی پس از CI ثبت می‌شود.


## اتصال ظرفیت شبانه به تقویم — 2026-12-17

**HEAD فعلی شاخه پیش از ثبت این checkpoint:** 4310c082cd2dc7cf62e9bfecca2fda6eb2a75354

- commit صاحب مخزن c1ef4084ce4a095e481e4c7413c045c81b527a59 endpoint فقط‌خواندنی `GET /availability/calendar`، متد `HospitalityService::calendarAvailability` و تست Feature را به همین شاخه اضافه کرد؛ این تغییر حفظ و با Wizard یکپارچه شد.
- صفحه Wizard با هر تغییر ماه قابل‌مشاهده یا تعداد مهمان، بازه دو ماهه را از API تقویم درخواست می‌کند.
- شب‌هایی که هیچ اتاقی با ظرفیت لازم آزاد نیست در تقویم با وضعیت مجزا نمایش داده و غیرفعال می‌شوند.
- انتخاب روز خروج از شب‌های قبل تفکیک شده است: روز خروج می‌تواند خودش شب مسدود داشته باشد و همچنان خروج معتبر باشد، به شرطی که همه شب‌های قبل از آن در بازه اقامت ظرفیت داشته باشند. منطق نیمه‌باز `[arrival, departure)` رعایت می‌شود.
- در صورت خطای API تقویم پیام هشدار نشان داده می‌شود و بررسی کامل ظرفیت قبل از انتخاب اتاق و تعرفه دوباره با endpoint اصلی انجام می‌شود.
- تست‌های قراردادی فرانت‌اند برای فراخوانی endpoint، فیلتر شب‌های مسدود، غیرفعال شدن روزها و استثنای روز خروج اضافه شد. Assertion مسیر API تصحیح شد تا فایل `routes/hospitality.php` را بررسی کند.
- تست Feature سمت سرور دو اتاق را برای بازه ۵ تا ۷ دسامبر ۲۰۲۶ رزرو می‌کند و انتظار دارد فقط شب‌های ۵ و ۶ دسامبر مسدود باشند؛ روز ۷ دسامبر (خروج) مسدود نیست.
- Oxfmt workflow run `50099503847`: success. فایل موقت formatter حذف شده است.
- Security audit run `50099443603`: success.
- Full quality/test run `50099443145`: in progress؛ Full SQLite PHPUnit هنوز در حال اجرا است. نتایج static quality، frontend contracts و build هنوز اعلام نشده‌اند.
- MySQL run `50099443237`: in progress؛ migrationهای MySQL 8.4 در حال اجرا هستند و full suite/rollback هنوز pending است.
- تست مرورگر واقعی و QA بصری RTL/mobile/desktop/keyboard/screen-reader هنوز انجام نشده است.
- main روی `6f878f5185a94fc7e0757593202f8948fccdd7bd` و development روی `cad7bb05e3c98a4560d5e224953330982dc0d569` باقی مانده‌اند؛ no PR/merge.
- اقدام بعدی: تکمیل خواندن خروجی دو run فوق، اصلاح failureها در همین شاخه و اجرای مجدد تست‌های مربوطه. سپس وضعیت merge-readiness گزارش شود؛ ادغام نیازمند اجازه صریح است.


## Final integration record — 2026-12-17

- PR #162, `feature/reservation-booking-wizard` → `development`: **merged and closed**.
- Merge commit: `9ede1fc921502ef63c73a1ddd15968cbadbdf12e`.
- Parents: development `6ec57265bf56caa450bdcb7f1a45fceb544165ba`; feature `abc7f5ca25efa4a792e468bc54107be052487ead`.
- The feature branch remains preserved for audit/recovery. The merge retains the independent housekeeping updates and both frontend contract suites.
- Source-head validation: SQLite/full quality, MySQL 8.4 full suite and migration rollback/reapply, and Composer/npm dependency audit all passed (runs `50104027055`, `50104026875`, `50104027047`).
- Post-merge exact-head validation on `9ede1fc`: tests `50109896545` queued; MySQL `50109896358`, security audit `50109896207`, frontend formatter `50109896234`, WAMP AI setup validation `50109896356`, and Growth validation `50109896354` in progress. Do not mark the integrated branch fully validated until these conclude.
- Manual browser acceptance remains pending: Jalali arrival/departure selection and checkout-day boundary, blocked nights, capacity/rates, validation recovery, idempotency, RTL/mobile/desktop, keyboard and screen-reader.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`; source branch remains available.
