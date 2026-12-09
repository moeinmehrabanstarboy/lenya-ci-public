# وضعیت دستیار سوم — Memory, Knowledge, RAG و Navigation

- **State:** STAGE 2 ACCEPTED — MODULE, E2E, FULL SQLITE/MYSQL, SECURITY AND CROSS-ASSISTANT CI PASS ON CANDIDATE.
- **Updated:** 2026-12-09
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Branch:** `ai-200-assistant-3-memory-rag`
- **Latest code/test HEAD:** `4efd2532c822084f53dadb017eb683f3b9821256`
- **Latest verified docs checkpoint:** `56e98ef66138abd7371cb0b43b6635d0955d1f42` (STATUS/WORKLOG/Handshake and shared-contract documentation; no runtime behavior change)
- **Dedicated CI on code/test HEAD:** [Run 48080465980 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080465980)
- **Full MySQL 8.4 on code/test HEAD:** [Run 48080465896 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48080465896)
- **PR:** [#81 — Draft](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/81)؛ باز و ادغام‌نشده.
- **Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`
- **Branch comparison:** 48 commits ahead / 203 commits behind `development`؛ diverged. هیچ Rebase/Merge انجام نشده است.
- **Overall completion estimate:** **100% dedicated module implementation and tests**; final integrated acceptance remains pending the updated PR #90 full matrix. Live production provider/model and hardware benchmarks remain separate operational gates.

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


## 2026-12-09 — Durable expiration cleanup and CI hardening

- A3 code/test commit:  afc6ecbe2bf951a8c740ca9c0f56909f01b1ad65.
- Registered the existing idempotent command ai:knowledge-prune-expired in Laravel Scheduler daily at 05:45 with withoutOverlapping(120).
- Added PruneExpiredAiKnowledgeTest: verifies expired Private/Workspace memory rows are physically removed; expired Knowledge Source chunks and storage file are removed; source status becomes deleted and storage path cleared; active data remains; rerunning is safe; scheduler event exists exactly once.
- Hardened A3 Workflow in follow-up commit 4efd2532c822084f53dadb017eb683f3b9821256: added routes/console.php to push/PR path filters, explicitly runs the new test file, includes routes/console.php in Pint.
- Dedicated A3 CI exact SHA: 29 tests /192 assertions PASS; 26 files Pint PASS; all syntax and migration rollback/reapply PASS.
- Payment/Vandar Pint and tests: 40/237 PASS after removing the extra blank line in routes/console.php.
- A3 full PR SQLite remains red only in Project Accounting/Audit, Financial, Manufacturing and Operations (5 errors, 15 failures); MySQL full source-branch result is pending.
- Propagated the A3 schedule/test/workflow to Candidate PR #90 with additive route modification; preserved the Candidate's existing schedule entries.
- Candidate new HEAD: 014780e1dca1e22b006c68b8e072cab14e3fc508; PR #90 open/mergeable/unmerged. Full SQLite/MySQL/A1/A2/A3/A4/Security/Payment/Non-Moadian CI started.

## CURRENT A3 CI AND NEXT ACTION

- Dedicated A3 PR run 48423836935 and push run 48423825400: 29 tests /192 assertions PASS (Memory 14/41; Knowledge 12/44; Navigation 1/92; Prune 2/15). Syntax/Pint 26 files PASS; two AI migrations rollback/reapply PASS.
- Payment/Vandar run 48423836760: 40 tests /237 assertions PASS; Payment Pint including routes/console.php PASS.
- Non-Moadian run 48423836703 PASS.
- A3 full SQLite run 48423836953: 702 tests /5,421 assertions /5 errors /15 failures /13 skipped. Errors/failures are Project Accounting/Audit, Financial, Manufacturing and Operations outside A3 ownership; all A3 dedicated tests pass.
- A3 full MySQL 8.4 run 48423836792 was in progress at checkpoint time; no completion claim.
- Candidate exact-head CI at 014780e is running: tests 48424149402, MySQL push 48424149321, security push 48424149348, non-Moadian push 48424149448, PR A1 48424161632, PR A2 48424161464, PR A3 48424161529, PR A4 48424161422, PR Security 48424161449, PR Payment 48424161541, PR MySQL 48424161364.
- NEXT: inspect exact-head Candidate CI. Do not mark Stage 2 accepted until Candidate tests, MySQL and security are verified. Preserve development and main.


## STAGE 2 ACCEPTANCE — VERIFIED ON CANDIDATE PR #90

- Current Candidate HEAD: 014780e1dca1e22b006c68b8e072cab14e3fc508; PR #90 remains open, mergeable and unmerged.
- Full SQLite run 48424149402 (push) and PR run 48424161735: **1,046 tests /8,480 assertions /13 skipped — PASS**. All 20 steps passed, including SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contract tests, Vite build, loyalty regression, workflow and purchase receipt integrity.
- Full MySQL 8.4 PR run 48424161364, job 148733146023: **1,045 passed /1 skipped /7,992 assertions — PASS**. All 11 steps passed, including MySQL migrations and rollback/reapply.
- Candidate Security Audit run 48424161449: PASS.
- Candidate A1 Core run 48424161632: both Core SQLite and static/frontend jobs PASS.
- Candidate A3 run 48424161529: 13/13 workflow steps PASS, including explicit expired-memory/knowledge prune test, PHP syntax/Pint and migration rollback/reapply.
- Candidate A4 run 48424161422: both frontend formatter and AI UI/Voice validation passed.
- Candidate A2 run 48424161464: quality (16/16), security (10/10) and payment (11/11) passed; its redundant dedicated MySQL step was still running when recorded. Candidate's full MySQL suite above is green.
- Candidate Payment run 48424161541: PASS.
- Candidate Non-Moadian run 48424161423: PASS.
- A3 dedicated code validation at 4efd253: 29 tests /192 assertions PASS; 26 files Pint PASS; two AI migrations rollback/reapply PASS.
- A3 Payment/Vandar run 48423836760: 40 tests /237 assertions PASS; Non-Moadian PASS.
- A3 full source PR SQLite run 48423836953 still shows 5 errors/15 failures in Project Accounting/Audit, Financial, Manufacturing, Operations (outside A3 ownership). These do not remain in Candidate's full suite. Separate A3 source-branch MySQL run was cancelled; Candidate MySQL 8.4 full suite is the integration acceptance evidence.
- PR #81 remains Draft and its own Security Audit skipped. Candidate PR #90 Security Audit passed on the exact accepted HEAD.
- Next: Stage 3 / Assistant 4.
