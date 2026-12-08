# STATUS — دستیار دوم / Actions و Forms

- STATE: IN_PROGRESS
- BRANCH: ai-200-assistant-2-tools-forms
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: 0917b421bd7d75380cb3afd6d1fe413a9c772bea
- LAST_STATUS_UPDATE: checkpoint after 0917b42
- CURRENT_PHASE: فاز ۱ — Tool Registry و اولین اتصال Read-only
- COMPLETION: 10٪

## NEXT_ACTION
Action persistence و چرخه Preview/Approval/Execute را با Migrationهای ai_action_* پیاده کن. سپس ابزار Write با کلید workspace.branch.create را فقط به سرویس موجود App\Services\Workspaces\CreateBranch متصل کن؛ منطق ایجاد شعبه را بازنویسی نکن. اجرای Write فقط پس از Approval متصل به Snapshot و داخل تراکنش اتمیک مجاز است. بعد Form Registry و Draft را به همین Tool وصل کن.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| Tool Registry و Schema validation | پیاده‌سازی اولیه؛ تعریف یکتا، fail-closed، schema ورودی/خروجی و محدودیت اندازه/عمق | 35٪ |
| Toolهای Read-only واقعی | یک ابزار مالی متصل به BuildFinancialReport؛ فعلاً محدود به owner/admin | 20٪ |
| Action lifecycle و Preview | شروع نشده | 0٪ |
| Approval/Snapshot/Expiry | شروع نشده | 0٪ |
| Idempotency/Concurrency/Retry | شروع نشده | 0٪ |
| Form Registry و Draft/Preview | شروع نشده | 0٪ |
| Audit و اتصال Serviceها | اتصال Read به Service واقعی؛ Audit عملیات نوشتنی هنوز شروع نشده | 15٪ |
| API/Provider/Docs/Module tests | Route fragment و Provider اختصاصی و مستند؛ تست Schema نوشته شده، هنوز اجرا نشده | 20٪ |

## تغییرات کد
- app/Ai/Actions/ToolSchemaValidator.php و ToolSchemaValidationException.php
- app/Ai/Actions/ToolRegistry.php و ToolPermissionGuard.php
- app/Ai/Actions/ActionsContextFactory.php
- app/Ai/Actions/Providers/ActionsToolProvider.php
- app/Ai/Actions/ActionsServiceProvider.php
- app/Http/Controllers/Ai/Actions/ToolController.php
- routes/ai/actions.php
- tests/Unit/Ai/Actions/ToolSchemaValidatorTest.php
- docs/ai-execution/assistant-2/TOOL-REGISTRY-v1.md

## تست و محدودیت
- تست‌های Unit برای Schema validation نوشته شده‌اند (unknown properties، required، type/date، size و depth).
- این تست‌ها هنوز روی محیط PHP اجرا نشده‌اند.
- بررسی GitHub Actions برای Code SHA بالا فعلاً هیچ Push workflow run برنگرداند؛ بنابراین CI موفق اعلام نمی‌شود.
- Interfaceهای مشترک، bootstrap/providers.php، routes/ai.php، main و شاخه‌های دیگر تغییر نکرده‌اند.
- برای جلوگیری از نشت اطلاعات شعب، Read tool تا زمان تضمین Branch Scope در Service پایه فقط برای owner/admin فعال است.

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل بازیابی ثبت شد | قرارداد v1 + Tool Registry |
| 2026-12-07 | 0917b421bd7d75380cb3afd6d1fe413a9c772bea | IN_PROGRESS | Registry، validator، Permission guard و finance.report.read اضافه شد؛ تست نوشته شد ولی اجرا نشده | Action persistence + approval + idempotent branch.create |

## الزام به‌روزرسانی
هر ۱ تا ۳ کار منطقی: Commit کد، سپس Commit جداگانه STATUS. آخرین Code SHA، Deliverableها، فایل بعدی، تست‌های نوشته‌شده/اجراشده/موکول‌شده و یک NEXT_ACTION دقیق را ثبت کن. قبل از توقف اجباری Checkpoint باید روی GitHub ثبت شود.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
