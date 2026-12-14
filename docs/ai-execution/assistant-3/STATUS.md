## Development integration update — 2026-12-12

This note describes the integrated `development` branch. The historical source-branch/PR details below remain unchanged and do not imply those branches were merged.

- The real Workspace RAG path is integrated on `development`: `KnowledgeSourceManager` ingestion, registered `KnowledgeContextProvider`, authenticated Workspace context restoration, Chat SSE, Citation event, private provenance persistence, History and idempotent replay are covered by `KnowledgeLifecycleTest::test_real_workspace_knowledge_provider_flows_through_chat_citation_history_and_replay`.
- That integration test uses a fake model runtime by design; live Qwen inference/tool calls pass separately. A combined live-Qwen-plus-real-RAG model run remains a useful final acceptance test.
- The full SQLite PHPUnit suite passed and Security Audit passed. The overall tests workflow remains red only on the Growth date/time frontend contract. Full MySQL 8.4 is blocked by the Growth migration's overlong index identifier.
- The 1,000-VU mock harness validates the load generator only; real staging capacity remains unverified.

---
# وضعیت دستیار سوم — Memory, Knowledge, RAG و Navigation

- **State:** MODULE VALIDATED; LIVE PROVIDER-TO-CHAT E2E AND FINAL SECURITY QA PENDING.
- **Updated:** 2026-12-09
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Branch:** `ai-200-assistant-3-memory-rag`
- **Latest code/test HEAD:** `9598d96d2c230af2500ffd79477cacd23a9259e9`
- **Latest verified docs checkpoint:** `56e98ef66138abd7371cb0b43b6635d0955d1f42` (STATUS/WORKLOG/Handshake and shared-contract documentation; no runtime behavior change)
- **Dedicated CI on code/test HEAD:** [Run 48080465980 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080465980)
- **Full MySQL 8.4 on code/test HEAD:** [Run 48080465896 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080465896)
- **PR:** [#81 — Draft](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/81)؛ باز و ادغام‌نشده.
- **Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`
- **Branch comparison:** 48 commits ahead / 203 commits behind `development`؛ diverged. هیچ Rebase/Merge انجام نشده است.
- **Overall completion estimate:** **94% module readiness**؛ مرحله Live E2E با Provider واقعی و امنیت/Integration نهایی همچنان باز است. این عدد تأیید آمادگی Production نیست.

## درصد واقعی بر اساس حوزه

| حوزه | تکمیل | توضیح |
|---|---:|---|
| Private / Workspace Memory | 99% | CRUD، رضایت، رمزنگاری، انقضا؛ Private بر اساس User مستقل از Tenant/Workspace و Workspace بر اساس عضویت/Permission |
| Memory Context Provider | 95% | Scope تفکیک‌شده؛ Private بدون Workspace فعال؛ Workspace با تطبیق Context و مجوز |
| Knowledge ingestion | 98% | TXT/MD/CSV، UTF-8 سخت‌گیرانه، رمزنگاری فایل/Chunk، chunking، API upload/list/delete و پاک‌سازی |
| RAG retrieval & citations | 95% | Retrieval محلی HMAC و Citation provenance پیاده‌سازی شده؛ Core query/Citation/history/replay bridge نیز در شاخه A1 پیاده‌سازی و با Provider آزمایشی تست شده است؛ Provider واقعی در Chat E2E هنوز نیازمند تست مشترک است |
| Navigation Registry | 96% | Allowlist ثابت، Permission و URL داخلی؛ Feature test و API fragment |
| Expiry / lifecycle | 98% | انقضا در Retrieval و پاک‌سازی idempotent فایل/Chunk/Memory |
| API / contracts / docs | 99% | API fragments و قرارداد v1؛ سه Interface مشترک از نظر محتوا با نسخه Core یکسان‌سازی شد؛ Handshake با وضعیت واقعی بازنویسی شد |
| Integration & final QA | 60% | Core bridge و مصرف‌کننده UI با قرارداد Citation سازگارند؛ اتصال واقعی Knowledge Provider و آزمون E2E چهارشاخه روی Candidate هنوز باقی است |

## تحویل‌های نهایی این شاخه

- Private Memory فقط متعلق به `user_id` احراز‌شده است؛ CRUD و تزریق مکالمه خصوصی به CurrentTenant/CurrentWorkspace نیاز ندارد.
- Workspace Memory با Tenant/Workspace جاری، عضویت فعال و Permissionهای واقعی محدود می‌شود.
- داده Private و Workspace هیچ‌گاه در یک Context مکالمه با هم ترکیب نمی‌شوند.
- حساسیت `restricted` و مقادیر نامعتبر رد می‌شوند؛ محتوا با Encrypted Cast ذخیره می‌شود.
- Knowledge Source و Chunkها در Storage خصوصی و دیتابیس به‌صورت رمز‌شده ذخیره می‌شوند؛ ورودی فقط TXT/MD/CSV با UTF-8 معتبر و سقف ۵ MB است.
- Retrieval از HMAC token index محدود به Workspace فعال و فقط Sourceهای ready، non-deleted و non-expired استفاده می‌کند.
- Citationها source/checksum/chunk provenance و `trust_boundary=untrusted_source_data` دارند.
- Prompt injection در اسناد/حافظه به‌عنوان داده غیرقابل‌اعتماد برچسب می‌خورد.
- Navigation فقط از Targetهای allowlisted با Permission سمت Backend ساخته می‌شود.
- سه تست HTTP برای Private Memory و یک تست HTTP برای چرخه عمر Knowledge (upload/query/delete و attribution) اضافه شدند.

## CI و آزمون‌ها

**Dedicated Assistant 3 روی Code/Test HEAD `30ab8f2ccdf9529f125bcea4265ba845201e1859`:** [Run 48080465980 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080465980) — PASS
- Memory Isolation + HTTP CRUD/Auth/Owner isolation: **14 tests / 41 assertions — PASS**
- Knowledge Lifecycle/RAG + HTTP ingest/query/delete/Citation provenance: **12 tests / 44 assertions — PASS**
- Navigation Registry: **1 test / 92 assertions — PASS**
- مجموع اختصاصی: **27 tests / 177 assertions — PASS**
- PHP syntax و Laravel Pint روی 24 فایل: **PASS**
- SQLite migration rollback/reapply: **PASS**

**Full Laravel suite روی MySQL 8.4:** [Run 48080465896](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080465896) — PASS
- Migrationهای کامل روی MySQL 8.4: PASS
- **937 passed / 1 skipped / 7,296 assertions**
- Rollback و اجرای مجدد 3 Migration آخر: PASS

**Full suite عمومی SQLite:** [Run 48080466169](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080466169) — FAILURE
- **700 tests / 5,406 assertions / 5 errors / 15 failures / 13 skipped**
- خطاها در ProjectAccounting/Audit و تست‌های Financial/Manufacturing/Operations هستند؛ از جمله تفاوت قالب Decimal در SQLite و خطاهای اعتبارسنجی/audit پروژه. هیچ‌یک به فایل‌های تحت مالکیت Assistant 3 مربوط نیست.
- Full Laravel suite همان کد روی MySQL 8.4 سبز است؛ SQLite failure به‌عنوان PASS گزارش نشده است.

**Security Audit:** روی PR #81 به علت Draft بودن skipped است؛ Security Audit برای این Checkpoint سبز اعلام نمی‌شود. تست MySQL و تست اختصاصی ماژول سبز هستند، اما SQLite کامل همچنان red است.

## وضعیت Cross-branch و شکاف‌های واقعی

- **Resolved on Assistant 1 Core:** شاخه فعلی Core (`9f8965b5660c720b5c176c189f885b344ba70d0f`) مقدار `user_message` را از پیام ذخیره‌شده، صرفاً به‌عنوان Query غیرقابل‌اعتماد منتقل می‌کند؛ Providerهای Knowledge/Memory به‌شکل optional load می‌شوند؛ Orchestrator از Workspace results حداکثر سه Citation event می‌سازد؛ Gateway Citation را normalize و همراه provenance خصوصی persist می‌کند؛ History و idempotent replay آن را بازمی‌گردانند.
- تست Core این مسیر را با `FakeKnowledgeContextProvider` از trusted context تا Citation SSE، metadata، History و replay پوشش می‌دهد؛ تست Private نیز جداسازی RAG Workspace را کنترل می‌کند.
- **Resolved on Assistant 4 UI source:** `use-ai-chat` Citation event را normalize/dedupe می‌کند و History را از `message.citations` یا metadata می‌خواند؛ فیلدهای `title`, `excerpt`, `page`, `sourceType` با Core match هستند.
- **Remaining:** اتصال واقعی `KnowledgeContextProvider` به Chat با Source/Chunk واقعی هنوز یک تست واحد ندارد؛ تست‌های Assistant 3 ingestion/retrieval و Core bridge فعلاً جدا هستند. باید در شاخه Integration Candidate آزمایش شود.
- **Shared contracts:** `INTEGRATION-CONTRACTS-v1.md` در چهار شاخه identical است و سه PHP interface در شاخه A3 با نسخه Core دقیقاً همسان شده‌اند.
- **Base drift:** شاخه 54 Commit جلو و 203 Commit عقب از development است؛ ادغام فقط از طریق Candidate مستقل انجام می‌شود.

## Commitهای مهم

- `7cd86a3` — Private/Workspace Memory و جداسازی اولیه مالک
- `df9018a` — ذخیره رمز‌شده اسناد و Retrieval مبتنی بر HMAC
- `6e526a3` — APIهای Memory/Knowledge/Navigation و Provider
- `eba920d` — Workflow مستقل Memory/RAG
- `15de4ee` — ظرفیت Chunk و اعتبارسنجی Scope
- `d0ec19e` — اتصال Provider بازیابی RAG به Context Workspace
- `bd41658` — اصلاح Private Memory مستقل از Tenant/Workspace و تست‌های جدید
- `ab27a4f` — تست HTTP چرخه عمر Knowledge
- `9598d96` — اصلاح Pint و اعتبارسنجی نهایی کد

## NEXT ACTION

1. در شاخه Integration، KnowledgeSourceManager واقعی و KnowledgeContextProvider واقعی را به CoreChatApiTest/ChatGateway وصل کن و Citation تا History/replay را با داده واقعی تست کن.
2. اجرای مسیر Citation در UI و allowlisted Navigation را روی Candidate بررسی کن.
3. Security Audit روی PR غیر Draft و Full Suite SQLite را پس از اصلاح ریشه‌ای خطاهای پایه اجرا کن.
4. تست MySQL 8.4 و rollback/reapply migrations را پس از جمع‌شدن همه شاخه‌ها تکرار کن.

**وضعیت ادغام:** ماژول مستقل و قرارداد Core/UI آماده Integration هستند، اما ۱۰۰٪ نیستند تا Provider واقعی در Chat E2E، security audit و full-suite QA روی Candidate موفق شوند. PR #81 فعلاً Draft و ادغام‌نشده می‌ماند.

**قانون شاخه:** هیچ Merge/Rebase/Cherry-pick به `development` یا `main` انجام نشده و انجام نخواهد شد مگر با دستور صریح مالک. هیچ شاخه‌ای حذف نشده است.
