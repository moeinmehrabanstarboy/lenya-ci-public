# STATUS — دستیار اول / Core Runtime

- STATE: NOT_STARTED
- BRANCH: ai-200-assistant-1-core-runtime
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: none
- LAST_STATUS_UPDATE: initial
- CURRENT_PHASE: شروع
- COMPLETION: 0٪ (پیاده‌سازی اجرایی؛ ساخت شاخه/مستندات به درصد محصول اضافه نمی‌شود)

## NEXT_ACTION
قرارداد v1 و اسناد مرجع را بخوان؛ Auth/Tenant/Queue/Route را یک مرور کوتاه انجام بده؛ سپس Conversation CRUD و endpoint ارسال پیام با Runtime adapter قابل تزریق را پیاده کن.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| Conversation API و Persistence | شروع نشده | 0٪ |
| Gateway و Orchestrator | شروع نشده | 0٪ |
| Runtime محلی و Health | شروع نشده | 0٪ |
| SSE و Request Idempotency | شروع نشده | 0٪ |
| Extension/Route Loader | شروع نشده | 0٪ |
| Logging/Observability | شروع نشده | 0٪ |
| مستندات و تست‌های حوزه | شروع نشده | 0٪ |

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل بازیابی ثبت شد | اولین Vertical Slice چت |

## الزام به‌روزرسانی
هر ۱ تا ۳ واحد کاری منطقی: Commit کد، سپس Commit جداگانه STATUS. در STATUS آخرین Code SHA، Deliverableها، فایل‌های بعدی، تست‌های نوشته/اجرا/موکول‌شده و یک NEXT_ACTION دقیق را ثبت کن. قبل از هر توقف اجباری Checkpoint باید روی GitHub باشد.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی کن و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
