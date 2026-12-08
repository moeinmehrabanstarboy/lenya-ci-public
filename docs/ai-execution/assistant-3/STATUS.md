# وضعیت دستیار سوم — Memory, Knowledge, RAG و Navigation

- **State:** IN PROGRESS — ماژول مستقل QA سبز است؛ یکپارچه‌سازی End-to-End و QA چنددستیار باز است.
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Branch:** `ai-200-assistant-3-memory-rag`
- **Latest implementation/contract commit:** `93f7440d0efee384320650d130e862be4da91ea1`
- **Latest code commit:** `bd41658c5ac5cbc0de40f78cfa98cdaa3d960353`
- **Latest verified dedicated CI HEAD:** `3069aec7ece43c7e15f66b8c3a45b5396cecb1be`
- **Dedicated CI:** [Run](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48075400695) — PASS
- **PR:** [#81 — Draft](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/81)؛ باز و ادغام‌نشده.
- **Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`
- **Branch comparison:** 39 commits ahead / 203 commits behind `development`؛ شاخه‌ها diverged هستند. Rebase/Merge انجام نشده است.
- **Overall completion estimate:** **89%** (برآورد ماژول و قرارداد، نه گواهی Production یا ظرفیت).

## درصد واقعی بر اساس حوزه

| حوزه | تکمیل | توضیح |
|---|---:|---|
| Private / Workspace Memory | 98% | CRUD، رضایت، رمزنگاری، انقضا؛ Private بر اساس User مستقل از Tenant/Workspace و Workspace بر اساس عضویت/Permission |
| Memory Context Provider | 95% | Scope تفکیک‌شده؛ Private بدون Workspace فعال؛ Workspace با تطبیق Context و مجوز |
| Knowledge ingestion | 95% | TXT/MD/CSV، UTF-8 سخت‌گیرانه، رمزنگاری فایل/Chunk، chunking و حذف |
| RAG retrieval & citations | 85% | Retrieval محلی HMAC، attribution و Provider خودکار نوشته شده؛ Core هنوز Query و Citation را به جریان Chat وصل نکرده |
| Navigation Registry | 95% | Allowlist ثابت، Permission و URL داخلی؛ تست اختصاصی |
| Expiry / lifecycle | 95% | انقضا در Retrieval و پاک‌سازی idempotent فایل/Chunk/Memory |
| API / contracts / docs | 98% | API fragment، Provider، UI/Core contract و Handshake به‌روز |
| Integration & final QA | 40% | Provider/Route پایه در Core و مصرف اولیه Citation در UI وجود دارد؛ تزریق خودکار RAG، Citation SSE/History و QA چهار شاخه هنوز کامل نیست |

## تغییرات قطعی در این Checkpoint

- Private Memory فقط به `user_id` احراز‌شده وابسته است؛ CRUD و تزریق آن در Conversation خصوصی به CurrentTenant/CurrentWorkspace نیاز ندارد.
- Workspace Memory همچنان به Tenant/Workspace جاری، عضویت فعال و Permissionهای واقعی وابسته است.
- داده Private و Workspace هیچ‌گاه در یک Context مکالمه با هم ترکیب نمی‌شوند.
- حساسیت `restricted` و مقادیر نامعتبر رد می‌شوند؛ محتوا با Encrypted Cast ذخیره می‌شود.
- دو تست جدید برای CRUD و تزریق Private Memory بدون Context فعال Tenant/Workspace اضافه شده‌اند.
- قرارداد Citation شکل UI، provenance، SSE، History و idempotent replay را مشخص می‌کند.
- اصلاح Tree بعد از مستندات با Commit `93f7440` انجام شد؛ کنترل مجدد ثابت کرد کد `bd41658` و مستندات به‌روزشده هر دو در HEAD نهایی حضور دارند.

## CI و آزمون‌ها

**Workflow اختصاصی Assistant 3 روی HEAD فعلی:** [Run 48076023380](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48076023380) — PASS  
**Workflow اختصاصی Push:** [Run 48076011261](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48076011261) — PASS

- Memory Isolation: **11 tests / 21 assertions — PASS**
- Knowledge Lifecycle/RAG: **11 tests / 28 assertions — PASS**
- Navigation Registry: **1 test / 92 assertions — PASS**
- مجموع تست‌های اختصاصی: **23 tests / 141 assertions — PASS**
- PHP syntax و Laravel Pint برای فایل‌های تحت مالکیت: **PASS**
- SQLite migration rollback/reapply: **PASS**

**MySQL 8.4:** اجرای کامل Migrationها روی HEAD کد `bd41658` و Full Laravel suite و rollback/reapply موفق بود ([Run 48074000334](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48074000334)). اجرای تکراری MySQL روی HEAD جدید `93f7440` در زمان به‌روزرسانی این Checkpoint هنوز در مرحله Full Laravel suite است ([Run 48076023444](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48076023444))؛ تا پایان آن PASS جدید ادعا نمی‌شود.

**Full suite عمومی SQLite روی HEAD فعلی:** 696 تست، 5370 Assertion، 5 Error و 15 Failure. خطاها در ProjectAccounting/Audit و تست‌های Financial/Manufacturing/Operations هستند (از جمله مقادیر Decimal با قالب SQLite) و به فایل‌های تحت مالکیت این شاخه مربوط نیستند. این Suite را PASS گزارش نمی‌کنیم.

**سایر CI:** Payment Gateway روی HEAD فعلی موفق است؛ Assistant 1 non-Moadian review موفق است؛ Assistant 2 validation لغو شده و Security Audit برای PR اجرا نشده (skipped).

## شکاف‌های واقعی یکپارچه‌سازی

1. **Assistant 1 / Core:** Provider و Route fragment در شاخه Core ثبت شده‌اند؛ اما ChatGateway هنوز `user_message` را در `trustedContext` قرار نمی‌دهد، بنابراین KnowledgeContextProvider خروجی خالی می‌دهد. Core باید پیام ذخیره‌شده جاری را صرفاً به‌عنوان Query غیرقابل‌اعتماد بفرستد.
2. **Citation SSE/History:** Orchestrator فعلی فقط Citation eventهای Runtime را عبور می‌دهد و از `knowledge_context.results` رویداد تولید نمی‌کند. Core باید فیلدهای UI را map کند، provenance را نگه دارد، در `AiMessage.metadata.citations` ذخیره کند و در History/replay قابل بازیابی سازد.
3. **Assistant 4 / UI:** Client فعلی رویداد `citation` را مصرف می‌کند و در History از `message.citations` می‌خواند. UI باید با قرارداد جدید source metadata و Citationهای inert را مصرف کند؛ End-to-End در runtime واقعی هنوز تأیید نشده است.
4. **QA نهایی:** تست Integration خصوصی/Workspace بین سه شاخه، نمایش Citation در UI و تست کامل چهار دستیار لازم است. انتخاب مدل، Benchmark ظرفیت و تست 1000 کاربر در مراجع محصول جداگانه هستند و توسط این شاخه تأیید نشده‌اند.

HEAD مشاهده‌شده هنگام این بازبینی:
- Assistant 1 Core: `1e956d561c5a5f3b7473b541ed2d5fdb8049f374`
- Assistant 4 UI: `f875abcf96cf5b1f716e9211ce1f1df54c5afae1`

جزئیات payload مورد انتظار در `CORE-INTEGRATION-HANDSHAKE.md` و `UI-CONTRACT.md` ثبت شده است. این شاخه فایل‌های Core یا UI مالکین دیگر را تغییر نمی‌دهد.

## Commitهای مهم

- `7cd86a3` — Private/Workspace Memory و جداسازی اولیه مالک
- `df9018a` — ذخیره رمز‌شده اسناد و Retrieval مبتنی بر HMAC
- `6e526a3` — APIهای Memory/Knowledge/Navigation و Provider
- `eba920d` — Workflow مستقل Memory/RAG
- `15de4ee` — ظرفیت Chunk و اعتبارسنجی Scope
- `d0ec19e` — اتصال Provider بازیابی RAG به Context Workspace
- `bd41658` — اصلاح Private Memory مستقل از Tenant/Workspace و تست‌های جدید
- `93f7440` — تثبیت Tree نهایی، تکمیل Handshake و Checkpoint

## NEXT ACTION

1. دریافت و بررسی نتیجه اجرای MySQL 8.4 روی HEAD `93f7440`.
2. تأیید Core-side برای `user_message`, Citation SSE, persistence و replay.
3. تأیید مصرف UI در Assistant 4 و تست Citation inert/allowlist.
4. اجرای End-to-End وقتی شاخه‌های مالکان Core/UI برای integration آماده شوند.
5. فقط پس از موفقیت تست‌های Integration و تأیید سازگاری با Base فعلی، آماده‌سازی نسخه نهایی PR؛ PR تا دستور مالک Draft می‌ماند.

**قانون شاخه:** هیچ Merge/Rebase/Cherry-pick به `development` یا `main` انجام نشده و انجام نخواهد شد مگر با دستور صریح مالک. هیچ شاخه‌ای حذف نشده است.
