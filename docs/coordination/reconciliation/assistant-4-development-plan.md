# طرح تطبیق شاخه دستیار چهارم با development

> این سند فقط برنامهٔ بازبینی و حل تعارض است. هیچ Merge، Rebase، Cherry-pick، Force-push یا تغییر در development/main با این سند انجام نشده است.

## وضعیت مرجع هنگام تهیهٔ سند

- شاخهٔ مالک تغییرات UX: `assistant-4-operations-vertical-ux`
- شاخهٔ مقصد: `development`
- نقطهٔ مشترک تأییدشده: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- HEAD فعلی development در آخرین بررسی: `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`
- HEAD دستیار چهارم در آخرین بررسی: `a22d94cc2e33e9b8f3842affdd15d52231112bc0`
- وضعیت GitHub compare: `diverged`، حدود 318 commit جلو و 163 commit عقب، 59 فایل متفاوت.
- PR #67: باز، Draft، ادغام‌نشده و `mergeable=false`.

اعداد بالا snapshot زمان تهیهٔ سند هستند؛ پیش از هر عملیات integration باید HEAD دو شاخه دوباره خوانده شود.

## فایل‌های مشترک

پنج مسیر از هر دو شاخه نسبت به نقطهٔ مشترک تغییر کرده‌اند:

1. `.github/workflows/tests.yml`
2. `app/Services/Audit/RecordAuditEvent.php`
3. `app/Services/Operations/SharedOperationsService.php`
4. `tests/Feature/Operations/SharedOperationsServiceTest.php`
5. `tests/Feature/Operations/StoreVerticalRoutesTest.php`

## ماتریس حل تعارض

### 1. `.github/workflows/tests.yml`

**تغییرات development که باید حفظ شوند**
- ورودی push برای شاخهٔ `assistant-2-manufacturing-costing`.

**تغییرات Assistant 4 که باید حفظ شوند**
- jobهای formatter و quality متعلق به این شاخه.
- تست workflow دستور غذایی/موجودی Restaurant.
- جداشدن رگرسیون Loyalty از مسیر MySQL و اجرای مجزای SQLite آن.

**روش تطبیق**
- allowlist شاخهٔ تولید و jobهای Assistant 4 باید هم‌زمان در نسخهٔ نهایی باشند.
- شرط‌های رویداد/شاخه و وابستگی jobها دوباره بازبینی شوند؛ formatter موقت `verify/**` نباید از شاخهٔ اعتبارسنجی به PR محصول منتقل شود.

### 2. `app/Services/Audit/RecordAuditEvent.php`

**تغییرات مشترک**
- هر دو شاخه متد `execute` و map/constantهای نوع رویداد را تغییر داده‌اند.
- Assistant 4 متد `normalizeMetadata` و اعتبارسنج `restaurantMenuEntityExists()` را اضافه/تغییر داده است.
- development نگاشت رویدادهای Manufacturing و کلیدهای metadata مربوط به تولید را اضافه کرده است.

**روش تطبیق**
- event subject types و metadata allowlistهای Manufacturing و Restaurant باید additive ترکیب شوند.
- validator اختصاصی Restaurant حفظ شود.
- قبل از پذیرش، آزمون‌های ثبت رویداد برای هر دو حوزه و رد metadata ناشناخته اجرا شوند.

### 3. `app/Services/Operations/SharedOperationsService.php`

**نقاط تغییر مشترک در هر دو شاخه که حل دستی می‌خواهند**
- `receiveManufacturingStock`
- `adjustInventory`
- `returnSale`

**تغییرات توسعه/تولید در development که باید حفظ شوند**
- `canManageRequiredBranches`
- `assertBranchAccess`
- `reverseManufacturingOutputStock`
- `reverseManufacturingIssueStock`
- گسترش مسیر دریافت موجودی تولید، از جمله تغییرهای `receiveManufacturingStock).

**تغییرات Store/Restaurant/Shared Operations در Assistant 4 که باید حفظ شوند**
- به‌روزرسانی party/warehouse و وضعیت‌ها.
- انتقال، stocktake، اعمال موجودی و branch transfer.
- جریان‌های سفارش، فروش، دریافت خرید، برگشت خرید/فروش و صندوق.
- رزرو، آزادسازی، مصرف و انتقال وضعیت مواد اولیه سفارش Restaurant.
- اعتبارسنجی کلید درخواست و یکتایی اقلام سفارش.

**امضای حساس**
- متد `context()` باید هر دو مسیر مجوز `allowManufacturingPermission` و `allowRestaurantPermission` را نگه دارد.
- default-deny، tenant/workspace/branch scoping، transaction و lockهای انبار نباید با ساده‌سازی ادغام حذف یا ضعیف شوند.

**روش تطبیق**
- ابتدا تفاوت هر متد نسبت به merge-base استخراج شود؛ سپس منطق دو سمت، نه صرفاً نسخهٔ کامل یک فایل، ترکیب گردد.
- سه متد مشترک بالا به‌صورت خط‌به‌خط بازبینی شوند؛ در `returnSale` idempotency، موجودی، دفتر مالی و audit باید با هم حفظ شوند.
- تست‌های موجود برای Manufacturing و عملیات Store/Restaurant قبل و بعد از حل تعارض اجرا شوند.

### 4. `tests/Feature/Operations/SharedOperationsServiceTest.php`

**تست‌های مشترک که هر دو شاخه ویرایش کرده‌اند**
- `test_sale_finalization_is_single_use_and_sale_return_restores_stock`
- `test_pos_sale_and_sale_refund_use_the_existing_financial_ledger`

**تست‌های اختصاصی development که باید حفظ شوند**
- valuation کنترل‌شدهٔ موجودی افتتاحیهٔ legacy بدون تغییر quantity.
- سناریوهای ارز خارجی در بانک و فروش.

**تست‌های اختصاصی Assistant 4 که باید حفظ شوند**
- دریافت جزئی خرید.
- rollback ناسازگاری در برگشت خرید.
- ممیزی موجودی با محدودهٔ شعبه.

**روش تطبیق**
- assertions هر دو نسخه در دو تست مشترک تلفیق شوند؛ یکی از نسخه‌ها کامل جایگزین دیگری نشود.
- هر تست جدید باید setup و cleanup مستقل داشته باشد و fixtureهای مالی/انبار بین تست‌ها نشت نکنند.

### 5. `tests/Feature/Operations/StoreVerticalRoutesTest.php`

**تغییر مشترک development**
- `test_store_pos_sale_updates_inventory_and_posts_income_to_shared_ledger`.

**تغییرات Assistant 4 که باید حفظ شوند**
- تست‌های update و authorization مشتری/تأمین‌کننده.
- `test_store_customer_filter_is_applied_before_pagination_and_search_stays_server_side`.

**روش تطبیق**
- assertions فروش/POS و دفترکل از development حفظ شوند.
- تست‌های authorization و pagination سمت سرور Assistant 4 نیز حفظ شوند.
- آزمون نهایی باید ثابت کند فیلتر قبل از pagination اعمال می‌شود و دادهٔ branch/tenant از محدودهٔ دسترسی خارج نمی‌شود.

## ترتیب پیشنهادی اجرای ادغام در آینده

1. HEADهای فعلی `development` و شاخهٔ Assistant 4 و merge-base دوباره تثبیت شوند.
2. یک شاخهٔ candidate مستقل از HEAD فعلی `development` ساخته شود؛ شاخه‌های موجود حذف یا بازنویسی نشوند.
3. پنج فایل مشترک طبق ماتریس بالا دستی ترکیب شوند؛ از انتخاب کامل فایل یک سمت به‌عنوان راه‌حل تعارض خودداری شود.
4. تست‌های Feature مربوط به Manufacturing، Store، Restaurant، Gaming، Hospitality، Audit و Operations اجرا شوند.
5. frontend contracts، static checks، TypeScript، build، SQLite migrations و MySQL 8.4 کامل اجرا شوند.
6. diff candidate با هر دو شاخه بازبینی شود تا مسیرهای خارج از محدوده وارد ادغام نشده باشند.
7. PR #67 تا سبزشدن CI روی candidate و تأیید مالک Draft بماند.

## وضعیت اقدام

- این سند یک reconciliation plan است، نه یک merge commit.
- هیچ تغییری در `development` یا `main` اعمال نشده است.
- PR #67 عمداً Draft/unmerged باقی می‌ماند.
