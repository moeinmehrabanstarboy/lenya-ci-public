# وضعیت دستیار سوم — Memory & RAG

- **State:** IN PROGRESS — آماده برای یکپارچه‌سازی با Core و QA نهایی
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Branch:** `ai-200-assistant-3-memory-rag`
- **Last code commit before this status update:** `d0ec19edce8523ad9195f2bf749ddae4b1f78e41`
- **Overall completion:** **85%**
- **PR:** [#81 — Draft](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/81)؛ ادغام نشده است.

## درصد واقعی بر اساس حوزه

| حوزه | تکمیل | توضیح |
|---|---:|---|
| Private / Workspace Memory | 95% | CRUD، رضایت، انقضا، رمزنگاری و جداسازی User/Tenant/Workspace؛ تست‌های امنیتی |
| Memory Context Provider | 90% | Contextهای private و workspace کاملاً جدا؛ ثبت Scoped؛ اتصال Core هنوز لازم است |
| Knowledge ingestion | 90% | TXT/MD/CSV، UTF-8 سخت‌گیرانه، ذخیره رمز‌شده، chunking و پاک‌سازی |
| RAG retrieval & citations | 85% | جست‌وجوی lexical با HMAC، Scope محدود Workspace و attribution؛ تزریق خودکار Context تازه افزوده شده و CI آن در انتظار است |
| Navigation Registry | 95% | allowlist ثابت، کنترل Permission، URL داخلی و Routeهای عمودی؛ تست اختصاصی |
| Expiry / lifecycle | 95% | انقضای منطقی در Retrieval و پاک‌سازی idempotent فایل/Chunk/Memory |
| API / contracts / docs | 95% | Fragment، Provider، قرارداد Core/UI و Handshake ثبت شده‌اند |
| Integration & final QA | 45% | Core loader/Conversation wiring و مصرف کامل UI در شاخه‌های مالکانشان انجام نشده؛ تست جامع چهار دستیار باقی است |

## CI و آزمون‌ها

آخرین اجرای کامل موفق روی Commit `15358c7`:
- Memory Isolation: **8 tests / 14 assertions — PASS**
- Knowledge Lifecycle/RAG: **8 tests / 19 assertions — PASS**
- Navigation Registry: **1 test / 92 assertions — PASS**
- PHP syntax و Laravel Pint `--test`: **PASS**
- Rollback و Reapply دو Migration این ماژول: **PASS**

پس از آن، ظرفیت Chunk با سقف فایل ۵ MB هم‌راستا شد، Scopeهای Memory در مرز Service اعتبارسنجی شدند، و `KnowledgeContextProvider` برای تزریق Citationهای Workspace به Context اضافه شد. آزمون این تغییرات جدید هنوز باید روی HEAD فعلی تأیید شود.

اجرای جامع قبلی مخزن با خطاهای شناخته‌شده در تست‌های مالی/پروژه‌های خارج از مالکیت این شاخه مواجه شده بود؛ نتیجه نهایی همان اجرا، نتیجه CI اختصاصی این ماژول محسوب نمی‌شود.

## Commitهای مهم

- `7cd86a3` — Private/Workspace Memory و جداسازی مالک
- `df9018a` — ذخیره رمز‌شده اسناد و Retrieval مبتنی بر HMAC
- `6e526a3` — APIهای Memory/Knowledge/Navigation و Provider
- `c11d07e` — قراردادهای Core/UI/Security
- `5a48404` — جداسازی دقیق Scope و قید DB مالکیت Private Memory
- `6a46046` — Scoped Context Provider و محرمانگی حافظه
- `80d3d4c` — اعتبارسنجی سخت‌گیرانه UTF-8
- `eba920d` — Workflow مستقل تست Memory/RAG
- `264ba16`، `e2783f2`، `aed8f5b`، `083221c` — تثبیت Pint، گسترش Navigation و محافظت Route
- `15de4ee` — ظرفیت واقعی Chunk و اعتبارسنجی Scope در Service
- HEAD قبلی این Status شامل Provider و تست تزریق خودکار RAG به Context Workspace نیز هست.

## وابستگی‌های بین‌دستیار

1. **Assistant 1 / Core:** باید KnowledgeServiceProvider و `routes/ai/knowledge.php` را زیر `/api/ai/v1` و گروه Auth/Tenant/Workspace بارگذاری کند؛ API middlewareهای `SetCurrentTenant` و `SetCurrentWorkspace` لازم‌اند.
2. Core باید `conversation_scope` را از Conversation ذخیره‌شده بسازد، نه از Request؛ مقدار `user_message` فقط برای جست‌وجوی غیرقابل‌اعتماد RAG به Extension Context داده شود.
3. **Assistant 4 / UI:** باید UI-CONTRACT.md را برای Scopeهای حافظه، آپلود، Citationهای inert و Navigation allowlist مصرف کند.
4. پس از ادغام مالکان، QA یکپارچه چهار دستیار لازم است. این شاخه تا آن زمان Draft می‌ماند.

## NEXT ACTION

اجرای Workflow اختصاصی روی HEAD فعلی و رفع هر خطای متعلق به فایل‌های این شاخه؛ سپس تأیید handshake با Assistant 1 و Assistant 4، و به‌روزرسانی STATUS با SHA و نتیجه نهایی CI. هیچ شاخه‌ای حذف یا ادغام نشده است.
