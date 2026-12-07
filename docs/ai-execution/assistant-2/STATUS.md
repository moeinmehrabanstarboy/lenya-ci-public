# STATUS — دستیار دوم / Actions و Forms

- STATE: NOT_STARTED
- BRANCH: ai-200-assistant-2-tools-forms
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: none
- LAST_STATUS_UPDATE: initial
- CURRENT_PHASE: شروع
- COMPLETION: 0٪

## NEXT_ACTION
قرارداد v1 را بخوان؛ Serviceها و Permissionهای واقعی را حداکثر یک مرور کوتاه catalog کن؛ سپس Tool Registry و اولین Tool Read-only واقعی را پیاده کن.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| Tool Registry و Schema validation | شروع نشده | 0٪ |
| Toolهای Read-only واقعی | شروع نشده | 0٪ |
| Action lifecycle و Preview | شروع نشده | 0٪ |
| Approval/Snapshot/Expiry | شروع نشده | 0٪ |
| Idempotency/Concurrency/Retry | شروع نشده | 0٪ |
| Form Registry و Draft/Preview | شروع نشده | 0٪ |
| Audit و اتصال Serviceها | شروع نشده | 0٪ |
| API/Provider/Docs/Module tests | شروع نشده | 0٪ |

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل بازیابی ثبت شد | Tool Registry + اولین Read-only Tool |

## الزام به‌روزرسانی
هر ۱ تا ۳ کار منطقی: Commit کد، سپس Commit جداگانه STATUS. آخرین Code SHA، Deliverableها، فایل بعدی، تست‌های نوشته‌شده/اجراشده/موکول‌شده و یک NEXT_ACTION دقیق را ثبت کن. قبل از توقف اجباری Checkpoint باید روی GitHub ثبت شود.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
