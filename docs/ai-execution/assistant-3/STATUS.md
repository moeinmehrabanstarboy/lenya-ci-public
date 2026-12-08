# وضعیت دستیار سوم — Memory, Knowledge, RAG و Navigation

- **State:** IN PROGRESS — ماژول مستقل از نظر کد و CI آماده بازبینی است؛ اتصال End-to-End با Core/UI هنوز باز است.
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Branch:** `ai-200-assistant-3-memory-rag`
- **Latest code/test HEAD:** `9598d96d2c230af2500ffd79477cacd23a9259e9`
- **Latest verified documentation checkpoint:** `7abaa965727834837827a9e481b0dd86898a1ef7` (فقط STATUS/WORKLOG docs پس از Code HEAD)
- **Dedicated CI at latest checkpoint:** [Run 48079515352 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48079515352)
- **Full MySQL 8.4 at latest checkpoint:** [Run 48079515288 — PASS](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48079515288)
- **PR:** [#81 — Draft](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/81)؛ باز و ادغام‌نشده.
- **Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`
- **Branch comparison:** 48 commits ahead / 203 commits behind `development`؛ diverged. هیچ Rebase/Merge انجام نشده است.
- **Overall completion estimate:** **92%**؛ ماژول مستقل تکمیل و تست شده، اما یکپارچه‌سازی Cross-branch هنوز کامل نشده است. این عدد تأیید آمادگی Production یا ظرفیت ۱۰۰۰ کاربر نیست.

## درصد واقعی بر اساس حوزه

| حوزه | تکمیل | توضیح |
|---|---:|---|
| Private / Workspace Memory | 99% | CRUD، رضایت، رمزنگاری، انقضا؛ Private بر اساس User مستقل از Tenant/Workspace و Workspace بر اساس عضویت/Permission |
| Memory Context Provider | 95% | Scope تفکیک‌شده؛ Private بدون Workspace فعال؛ Workspace با تطبیق Context و مجوز |
| Knowledge ingestion | 98% | TXT/MD/CSV، UTF-8 سخت‌گیرانه، رمزنگاری فایل/Chunk، chunking، API upload/list/delete و پاک‌سازی |
| RAG retrieval & citations | 90% | Retrieval محلی HMAC، attribution و Provider خودکار کامل؛ اتصال live Chat و Citation SSE/History به Core وابسته است |
| Navigation Registry | 96% | Allowlist ثابت، Permission و URL داخلی؛ Feature test و API fragment |
| Expiry / lifecycle | 98% | انقضا در Retrieval و پاک‌سازی idempotent فایل/Chunk/Memory |
| API / contracts / docs | 99% | API fragment، Provider، UI/Core contract و Handshake به‌روز |
| Integration & final QA | 45% | Core provider/route load و UI citation consumer وجود دارد؛ RAG live injection، Citation persistence/replay و E2E هنوز ناقص است |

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

**Dedicated Assistant 3 روی آخرین Checkpoint:** [Run 48079515352](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48079515352) — PASS
- Memory Isolation + HTTP CRUD/Auth/Owner isolation: **14 tests / 41 assertions — PASS**
- Knowledge Lifecycle/RAG + HTTP ingest/query/delete/Citation provenance: **12 tests / 44 assertions — PASS**
- Navigation Registry: **1 test / 92 assertions — PASS**
- مجموع اختصاصی: **27 tests / 177 assertions — PASS**
- PHP syntax و Laravel Pint روی 24 فایل: **PASS**
- SQLite migration rollback/reapply: **PASS**

**Full Laravel suite روی MySQL 8.4:** [Run 48079515288](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48079515288) — PASS
- Migrationهای کامل روی MySQL 8.4: PASS
- **937 passed / 1 skipped / 7,296 assertions**
- Rollback و اجرای مجدد 3 Migration آخر: PASS

**Full suite عمومی SQLite:** [Run 48079515419](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48079515419) — FAILURE
- **700 tests / 5,406 assertions / 5 errors / 15 failures / 13 skipped**
- خطاها در ProjectAccounting/Audit و تست‌های Financial/Manufacturing/Operations هستند؛ از جمله تفاوت قالب Decimal در SQLite و خطاهای اعتبارسنجی/audit پروژه. هیچ‌یک به فایل‌های تحت مالکیت Assistant 3 مربوط نیست.
- Full Laravel suite همان کد روی MySQL 8.4 سبز است؛ SQLite failure به‌عنوان PASS گزارش نشده است.

**سایر CI روی Checkpoint فعلی:** Payment Gateway PASS؛ Assistant 1 non-Moadian review PASS؛ Assistant 2 validation cancelled؛ Security Audit skipped. Security Audit مستقلِ مخزن در این Checkpoint PASS ادعا نمی‌شود.

## شکاف‌های واقعی Cross-branch

آخرین بازبینی شاخه‌های مالکان:
- Assistant 1 Core: `b3243a7e86d182f7cbaa3d54a9f063540bf44ce0`
- Assistant 4 UI: `f26e5ac6a73baf228077bb873a615191be441b39`

1. **RAG live injection:** Core هنوز فیلد `user_message` را در `trustedContext` قرار نمی‌دهد. مقدار محلی پیام ذخیره‌شده موجود است، اما به Provider Extension نمی‌رسد؛ بنابراین `KnowledgeContextProvider` خروجی خالی می‌دهد. Core باید فقط متن پیام ذخیره‌شده را به‌عنوان query غیرقابل‌اعتماد منتقل کند.
2. **Citation SSE:** Orchestrator فقط Citation eventهای Runtime را عبور می‌دهد؛ از `knowledge_context.results` رویداد Citation تولید و به فیلدهای UI (`title`, `excerpt`, `page`, `sourceType`) map نمی‌کند.
3. **Citation persistence/history/replay:** Core هنوز Citationها را در `AiMessage.metadata.citations` ذخیره، در History با کلید سطح‌بالای `citations` ارائه یا در idempotent replay بازپخش نمی‌کند. UI از `message.citations` سطح‌بالا می‌خواند.
4. **E2E و پایه شاخه:** تست Integration خصوصی/Workspace، نمایش Citation در UI و تأیید سازگاری PR با Base فعلی هنوز انجام نشده است. شاخه 203 Commit از development عقب است و diverged؛ این اختلاف بدون دستور مالک تغییر نمی‌کند.

Handshake، payload و مرزهای trust در `CORE-INTEGRATION-HANDSHAKE.md` و `UI-CONTRACT.md` مستند شده و درخواست تکمیل Core-side در PR #81 ثبت است.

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

1. تأیید Core-side برای `user_message` به‌عنوان query غیرقابل‌اعتماد.
2. تکمیل Citation SSE mapping، provenance، persistence در History و replay توسط مالک Core.
3. تأیید مصرف UI و لینک‌های allowlisted توسط Assistant 4.
4. اجرای End-to-End چهار شاخه و بازبینی امنیتی نهایی.
5. تعیین تکلیف base drift/branch reconciliation با هماهنگ‌کننده، بدون ادغام تا دستور صریح مالک.

**وضعیت ادغام:** ماژول مستقل از نظر آزمون اختصاصی و Full MySQL 8.4 تأیید شده و آماده بازبینی است؛ اما کل مأموریت هنوز ۱۰۰٪ و merge-ready نیست، چون Core/UI handshake و QA یکپارچه باز است. PR #81 Draft می‌ماند.

**قانون شاخه:** هیچ Merge/Rebase/Cherry-pick به `development` یا `main` انجام نشده و انجام نخواهد شد مگر با دستور صریح مالک. هیچ شاخه‌ای حذف نشده است.
