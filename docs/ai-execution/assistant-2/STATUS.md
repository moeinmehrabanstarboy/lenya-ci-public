# STATUS — دستیار دوم / Actions و Forms

- STATE: IN_PROGRESS
- BRANCH: ai-200-assistant-2-tools-forms
- ORIGINAL_BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- CURRENT_DEVELOPMENT_SHA: 8132e62810546ea866bd04ae9f0a5273017fde23
- LAST_CODE_COMMIT: 4a7c4f164c9388d463fe09de9ae61908095694d0
- CURRENT_STATUS_UPDATE: checkpoint after action/form security and idempotency hardening
- CURRENT_PHASE: vertical slice ابزار، Action و فرم؛ آماده‌سازی اجرای CI روی PR
- COMPLETION: 42٪

## NEXT_ACTION
یک Draft PR به development بساز تا Workflowهای کیفیت، تست Laravel، مهاجرت MySQL 8.4 و Security Audit روی کد واقعی اجرا شوند. همه خطاهای همان SHA را رفع و Workflowها را دوباره اجرا کن. سپس پوشش Read-only را با Serviceهای واقعی Workspace/Store/Inventory و سایر Verticalهای موجود گسترش بده، فرم‌های متناسب را به Registry اضافه کن، و تست MySQL برای اجرای موازی، Retry، انقضا و جداسازی Tenant/Workspace را تکمیل کن. تا سبز شدن CI و تکمیل Deliverableهای مالکیت، READY_TO_MERGE اعلام نکن.

## Deliverables

| مورد | وضعیت | درصد |
|---|---|---:|
| Tool Registry و Schema validation | Provider discovery، کلید/نسخه یکتا، fail-closed، اعتبارسنجی ورودی/خروجی، محدودیت اندازه/عمق و کنترل نرخ per-tool پیاده شده؛ بررسی جامع Service/Permission همه ماژول‌ها باقی است | 65٪ |
| Toolهای Read-only واقعی | finance.report.read به BuildFinancialReport متصل است؛ به علت محدودیت branch-scope در مسیر مبنای قدیمی، فعلاً فقط owner/admin مجازند؛ سایر ابزارهای ماژول‌ها باقی است | 20٪ |
| Action lifecycle و Preview | ذخیره پایدار Action، preview خالص، API و اتصال workspace.branch.create به CreateBranch پیاده شده؛ سایر عملیات Write باقی است | 75٪ |
| Approval / Snapshot / Expiry | Approval به User/Workspace/Tool version/Snapshot متصل است؛ Preview پانزده دقیقه و Approval پنج دقیقه اعتبار دارد؛ مجوز و تغییر Snapshot مجدداً بررسی می‌شوند | 75٪ |
| Idempotency / Concurrency / Retry | HMAC idempotency، قید Unique، row lock و تراکنش، اجرای تکراری امن، retry کنترل‌شده و لغو پیاده شده؛ آزمون رقابت واقعی MySQL و سناریوهای شکست هنوز اجرا نشده‌اند | 60٪ |
| Form Registry و Draft / Preview | Registry و Draft رمزنگاری‌شده با فیلدهای ناقص، اعتبارسنجی جزئی، انقضا، Idempotency و Preview برای ایجاد شعبه پیاده شده؛ فرم‌های بیشتر و Data Source فیلدها باقی است | 40٪ |
| Audit و اتصال Serviceها | اجرای CreateBranch به Service واقعی و Audit موجود Lenya متصل است؛ Action Events اختصاصی Append-only ثبت می‌شوند؛ پوشش سایر عملیات و سیاست نگهداری هنوز باقی است | 50٪ |
| API / Provider / Docs / Module tests | Route fragment و Provider اختصاصی، قراردادهای Action/Form و تست‌های Unit/Feature نوشته شده‌اند؛ اجرای واقعی تست‌ها و رفع CI هنوز انجام نشده است | 65٪ |

## تغییرات کد و مسیرهای اصلی

- app/Ai/Actions/** — Registry، Schema validator، Permission Guard، Context، Action Lifecycle، Tool Provider، مدل‌ها، eventها و API helper.
- app/Ai/Forms/** — Form Registry، Draft service و مدل Draft.
- app/Http/Controllers/Ai/Actions/** — API ابزار، Action و فرم.
- database/migrations/2026_12_08_060000_create_ai_action_lifecycle_tables.php
- database/migrations/2026_12_08_061000_create_ai_form_drafts_table.php
- routes/ai/actions.php
- tests/Unit/Ai/Actions/ToolSchemaValidatorTest.php
- tests/Feature/Ai/Actions/ActionLifecycleTest.php
- tests/Feature/Ai/Forms/FormDraftWorkflowTest.php
- docs/ai-execution/assistant-2/**

## تست و اعتبارسنجی

تست نوشته‌شده، هنوز اجرا نشده:
- 6 تست Unit برای Schema validator.
- 8 تست Feature برای Action، Approval، Snapshot، لغو، rate limit، idempotency و لغو عضویت.
- 4 تست Feature برای Form، فیلدهای ناقص، اعتبارسنجی و replay idempotency.

نتیجه CI:
- تا این Checkpoint هیچ نتیجه سبز یا قرمز برای SHA نهایی اعلام نشده است.
- Push workflow run برای SHAهای قبلی نیز خالی بود؛ PR هنوز ایجاد نشده و CI باید پس از ایجاد Draft PR اجرا شود.
- PHP، Pint، PHPStan، مهاجرت SQLite/MySQL 8.4، تست کامل Laravel و Security Audit هنوز تأیید نشده‌اند.
- تست رقابت هم‌زمان MySQL، benchmark و ظرفیت ۲۰۰ کاربر فعال هنوز انجام نشده است.

## وضعیت شاخه و مرز ادغام

- HEAD کد: 4a7c4f164c9388d463fe09de9ae61908095694d0
- development HEAD هنگام این Checkpoint: 8132e62810546ea866bd04ae9f0a5273017fde23
- نسبت به development: 25 Commit جلو و 203 Commit عقب؛ وضعیت Git برابر diverged است.
- Merge، rebase، cherry-pick به development یا main انجام نشده است.
- main، شاخه‌های سایر دستیاران و منطق اصلی ماژول‌ها تغییر نکرده‌اند.
- Interfaceهای مشترک AI تغییر نکرده‌اند؛ فایل‌های کپی‌شده قرارداد در مبنای مستقل شاخه باقی مانده‌اند.
- شاخه‌های دیگر حذف یا جابه‌جا نشده‌اند.

## Checkpoint log

| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل Resume ثبت شد | قرارداد v1 + Tool Registry |
| 2026-12-08 | 0917b421bd7d75380cb3afd6d1fe413a9c772bea | IN_PROGRESS | Registry و finance.report.read اضافه شد؛ تست نوشته شد ولی اجرا نشده | Action persistence |
| 2026-12-08 | 4a7c4f164c9388d463fe09de9ae61908095694d0 | IN_PROGRESS | Action/Approval/Snapshot/Idempotency، branch.create، Form Draft، API، تست‌ها، rate-limit، cancel و hardening ثبت شد | Draft PR و CI واقعی |

## بازیابی و ادامه

در Resume، این فایل، WORKLOG و آخرین HEAD واقعی GitHub را بخوان. از NEXT_ACTION ادامه بده؛ شروع از صفر ممنوع. Commitهای کد و Checkpoint مستندات باید مستقل باشند. هیچ ادغامی بدون دستور مالک محصول انجام نشود.
