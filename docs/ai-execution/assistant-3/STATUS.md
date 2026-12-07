# STATUS — دستیار سوم / Memory، Knowledge و RAG

- STATE: NOT_STARTED
- BRANCH: ai-200-assistant-3-memory-rag
- BASE_SHA: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- LAST_CODE_COMMIT: none
- LAST_STATUS_UPDATE: initial
- CURRENT_PHASE: شروع
- COMPLETION: 0٪

## NEXT_ACTION
قرارداد v1 را بخوان؛ Scope/Tenant موجود را یک مرور کوتاه بررسی کن؛ سپس CRUD حافظه Private و Workspace را با جداسازی مستقل پیاده کن.

## Deliverables
| مورد | وضعیت | درصد |
|---|---|---:|
| Private/Workspace Memory | شروع نشده | 0٪ |
| Source lifecycle و امن‌سازی فایل | شروع نشده | 0٪ |
| Text extraction و Chunking | شروع نشده | 0٪ |
| Local Retrieval / RAG | شروع نشده | 0٪ |
| Citation و Source attribution | شروع نشده | 0٪ |
| Navigation Registry | شروع نشده | 0٪ |
| Context Provider | شروع نشده | 0٪ |
| Module tests و Docs | شروع نشده | 0٪ |

## Checkpoint log
| UTC | Code SHA | Status | خلاصه | NEXT_ACTION |
|---|---|---|---|---|
| 2026-12-07 | none | آماده‌سازی | مأموریت مستقل و پروتکل بازیابی ثبت شد | Private/Workspace Memory |

## الزام به‌روزرسانی
هر ۱ تا ۳ کار منطقی: Commit کد، سپس Commit جداگانه STATUS. آخرین Code SHA، Deliverableها، فایل بعدی، تست‌های نوشته‌شده/اجراشده/موکول‌شده و یک NEXT_ACTION دقیق ثبت شود. قبل از توقف اجباری Checkpoint باید روی GitHub ثبت شود.

## بازیابی
در Resume، این فایل را با HEAD واقعی GitHub تطبیق بده. Commitهای پس از آخرین Code SHA را بررسی و اگر STATUS عقب مانده آن را از روی diff ترمیم کن. شروع مجدد از صفر ممنوع است.
