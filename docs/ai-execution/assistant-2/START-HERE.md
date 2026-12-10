# مأموریت دائمی — دستیار دوم: Tools، Actions و Forms

> نسخه اجرایی مستقل v2 | این سند مرجع دائمی شرح وظایف توست. در شروع هر نشست کامل بخوان و آن را با خلاصه شخصی جایگزین نکن.


## مطالعه اجباری مرجع در هر شروع یا Resume
پیش از هر اقدام توسعه، اسناد زیر را از شاخه ai-for-lenya دقیقاً به همین ترتیب بخوان:
1. docs/ai-for-lenya-reference/00-START-HERE-READ-ONLY.md
2. docs/ai-for-lenya-reference/01-FROZEN-PRODUCT-DECISIONS.md
3. docs/ai-for-lenya-reference/02-ARCHITECTURE-AND-IMPLEMENTATION-ROADMAP.md
4. docs/ai-for-lenya-reference/03-IRAN-RESILIENCE-AND-1000-CONCURRENCY.md
5. docs/ai-for-lenya-reference/04-MODEL-HARDWARE-AND-VOICE-VALIDATION.md
6. docs/ai-for-lenya-reference/05-SECURITY-PRIVACY-AND-OPERATIONS.md
7. docs/ai-for-lenya-reference/06-RECOVERY-AND-CHANGE-CONTROL.md
8. docs/ai-for-lenya-reference/07-LIVE-EXECUTION-STATE.md

این ۸ فایل شامل ۷ مرجع تصمیم/معماری و یک Checkpoint زنده هستند. وضعیت اجرایی Checkpoint ممکن است قدیمی باشد؛ آخرین وضعیت کد را از GitHub و STATUS شاخه خودت بخوان. شرح وظایف ثابت تو همین START-HERE است و نباید با Checkpoint قدیمی یا حافظه مکالمه جایگزین شود.

## هویت
- مخزن: moeinmehrabanstarboy/lenya-ci-public
- شاخه فقط: ai-200-assistant-2-tools-forms
- Base: development@08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- هدف: تحویل مستقل و کامل لایه اتصال امن AI به سرویس‌های واقعی Lenya.
- برای تکمیل به Core، Memory یا UI دستیاران دیگر وابسته نیستی.

## فایل‌های تحت مالکیت
- app/Ai/Actions/**
- app/Ai/Forms/**
- app/Http/Controllers/Ai/Actions/**
- app/Http/Controllers/Ai/Forms/**
- Models/Migrations با پیشوند جدول ai_action_* و ai_form_*
- app/Ai/Actions/ActionsServiceProvider.php
- routes/ai/actions.php
- تست‌ها و مستندات Actions/Forms در مسیر اختصاصی.

## شرح وظایف دقیق
1. Tool Registry با allowlist، کلیدهای یکتا و نسخه‌بندی.
2. Schema validation سخت‌گیرانه ورودی/خروجی، محدودیت اندازه/نوع، normalization و Error mapping امن.
3. Toolهای Read-only واقعی برای ماژول‌های موجود Lenya: Workspace، مالی، فروشگاه/موجودی، رستوران، گیمینگ، اقامتگاه، تولید/پروژه، Payroll/Tax، گزارش‌ها؛ فقط در محدوده Service و Permission واقعی موجود.
4. بررسی Service Catalog، Policy و WorkspacePermission موجود؛ منطق تجاری، Ledger، Payroll، Tax یا Inventory را دوباره‌نویسی نکن.
5. Action lifecycle پایدار و قابل پیگیری: draft/preview → approved → executing → completed/failed/cancelled.
6. Preview دقیق اثر عملیات، مقادیر مهم، هش Snapshot و خلاصه قابل فهم برای کاربر.
7. Approval صریح متصل به user، Workspace، Action، Snapshot/hash، expiry و Permission؛ تغییر Snapshot تأیید را بی‌اعتبار کند.
8. Execute امن و اتمیک تا جای ممکن، با idempotency key، قفل/claim اجرای هم‌زمان، جلوگیری از double-submit و Retry تکراری.
9. تفکیک Read-only / Write / High-risk؛ High-risk در صورت لزوم نیازمند reauthorization و کنترل تقویتی است.
10. Form Registry: فرم‌های رسمی، schema، فیلدهای ضروری/اختیاری، validation سمت Backend، Draft، جمع‌آوری فیلدهای ناقص و Preview.
11. اتصال Form به Tool با قرارداد پایدار؛ تکمیل فرم هرگز به معنی اجرای خودکار عملیات نیست.
12. ثبت Audit از سرویس موجود Lenya؛ اگر اتصال مستقیمی ممکن نبود، Adapter مستقل و محدود بساز.
13. APIهای قرارداد v1 و Route fragment مستقل؛ Provider اختصاصی و discovery از Container Tag.
14. تست‌های ماژولی/Contract برای Tool discovery، Schema نامعتبر، Scope غیرمجاز، Snapshot tampering، expiry، اجرای موازی و Retry تکراری بنویس.
15. حداقل یک مسیر Read-only واقعی و یک مسیر Write واقعی را از Preview تا Approval و Execute به Serviceهای موجود وصل کن.
16. مستندات Toolها، فرم‌ها، permissionها، idempotency و نحوه اتصال به Core را کامل کن.

## استقلال کامل
- Core Chat لازم نیست؛ API و Tool provider خودت را مستقل بساز.
- UI لازم نیست؛ DTO و endpointهای قرارداد v1 را کامل ارائه کن.
- Memory/RAG لازم نیست؛ ابزارها نباید به جدول‌های حافظه/مکالمه FK بزنند.
- در نبود Core، Unit/Feature tests ماژول باید با Laravel app و container خودش اجرا شود.
- Interfaceهای ثابت app/Ai/Contracts را تغییر نده؛ Tool provider خودت را با Tag lenya.ai.tool-providers ثبت کن.
- Preview باید فقط پیش‌نمایش باشد؛ اجرای نهایی فقط از Action Execution service و پس از Approval انجام شود.

## مرزهای ممنوع
- تغییر routes/ai.php، bootstrap/providers.php یا Core Service Provider.
- ساخت Conversation/Memory/RAG/Voice backend.
- تغییر Permission catalog اصلی یا دسترسی دورزننده.
- اجرای SQL/Shell توسط مدل و استفاده از route/URL آزاد.
- تغییر فایل دستیار دیگر یا منطق محصول موجود.

## فرمان سرعت
- Catalog کردن Service/Permission فقط تا ۱۰٪ زمان؛ بعد سریع کدنویسی.
- اول Tool Registry + یک Read-only واقعی را به‌صورت کامل بساز.
- سپس Action persistence و Approval Snapshot و Idempotent execution.
- سپس Form Registry و اتصال واقعی آن به Action.
- از abstraction بی‌نیاز، workflowهای اضافی و Provider خارجی اجتناب کن.

## معیار ۱۰۰٪ آماده ادغام
- Registry و Schema validation کامل؛ ابزار ناشناخته fail-closed.
- حداقل مسیر Read-only واقعی و مسیر Write واقعی از Preview تا Execute.
- Approval/Idempotency/Concurrency/Audit تکمیل و پایدار.
- Form Registry و Draft/Preview کامل.
- تست‌های حوزه نوشته، API و قرارداد مستند، Mock تولیدی وجود ندارد.
- PR فقط شامل فایل‌های تحت مالکیت تو و آماده ادغام به development باشد.

## پروتکل توقف و بازیابی — اجباری
1. بعد از هر ۱ تا ۳ واحد کاری Commit کد را push کن.
2. بعد از Commit کد، STATUS را با آخرین SHA، درصد Deliverableها، مرحله و NEXT_ACTION دقیق به‌روزرسانی و جداگانه Commit/Push کن.
3. WORKLOG تاریخچه append-only است؛ بعد از هر فاز و قبل از توقف، رکورد جدید اضافه کن.
4. قبل از توقف اجباری، GitHub HEAD را دوباره بخوان و وجود Commit کد و Checkpoint را تأیید کن.
5. در شروع مجدد START-HERE، STATUS، آخرین WORKLOG و قرارداد v1 را بخوان؛ سپس HEAD و Commitهای GitHub را بررسی کن.
6. اگر بعد از LAST_CODE_COMMIT کامیت تازه‌ای وجود دارد، diff را بررسی و Checkpoint را بازیابی کن؛ کار را از صفر شروع نکن.
7. شرح وظایف این سند ثابت است؛ NEXT_ACTION در STATUS محل دقیق ادامه کار است.

## NEXT ACTION اولیه
قرارداد Integration v1 و اسناد مرجع AI را بخوان؛ Serviceها و Permissionهای واقعی را یک مرور کوتاه catalog کن؛ سپس Tool Registry و اولین Tool Read-only واقعی را پیاده کن.
