# WORKLOG — دستیار سوم

این فایل تاریخچه append-only است. هر رکورد باید UTC، Code SHA، تغییرات، Deliverableهای تکمیل‌شده و NEXT_ACTION را ثبت کند.

## 2026-12-07 — ایجاد مأموریت مستقل v2
- Branch: ai-200-assistant-3-memory-rag
- Base: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- مأموریت پایدار Memory/Knowledge/RAG/Navigation ثبت شد.
- قرارداد Integration v1 و Interfaceهای مشترک در شاخه موجود است.
- پیشرفت اجرایی: 0٪.
- NEXT_ACTION: مطابق STATUS.md.

## 2026-12-07 — تکمیل بازنویسی مأموریت مستقل v2 و پروتکل Resume

- شرح وظایف ثابت در START-HERE کامل و اختصاصی این دستیار ثبت شد.
- PROMPT.md برای شروع سریع ایجاد شد و دستیار را ملزم می‌کند قبل از توسعه شرح وظایف کامل را بخواند.
- STATUS.md چک‌لیست Deliverableها، درصد واقعی و NEXT_ACTION دقیق را نگه می‌دارد.
- قرارداد INTEGRATION-CONTRACTS-v1 و Interfaceهای مشترک در هر چهار شاخه همسان ثبت شدند.
- پروتکل توقف: Commit کد، سپس Commit جداگانه STATUS و ثبت WORKLOG؛ قبل از توقف GitHub HEAD بررسی شود.
- پروتکل Resume: خواندن START-HERE/STATUS/WORKLOG، بررسی HEAD و Commitهای بعد از آخرین Code SHA، بازیابی تغییرات و ادامه دقیق از NEXT_ACTION؛ شروع از صفر ممنوع.
- استقلال: وابستگی به شاخه دیگر با Adapter و Contract test حل می‌شود؛ انتظار برای Merge ممنوع.
- وضعیت پیاده‌سازی اجرایی همچنان 0٪ است؛ فقط مأموریت و اسناد هماهنگی آماده شده‌اند.
- تست‌های امنیتی، بار و CI جامع برای QA نهایی موکول شده‌اند.
- NEXT_ACTION: مطابق STATUS.md همین شاخه.

---

## 2026-12-07 — وضعیت توسعه و یکپارچه‌سازی

- **Checkpoint code HEAD:** `d0ec19edce8523ad9195f2bf749ddae4b1f78e41`
- **Completion:** 85% overall؛ Core/UI wiring و QA چهار‌دستیار باز است.
- **Implemented:** Private/Workspace Memory با encryption/consent/expiry، Workspace Knowledge ingestion و HMAC lexical retrieval، citations، pruning command، Navigation allowlist، scoped Context providers، API contracts.
- **Recent hardening:** strict UTF-8، private/workspace conversation context isolation، confidential memory visibility، HMAC token index، secure local source storage، branch-independent route targets، service-boundary scope validation، chunk capacity alignment to 5 MB.
- **New RAG context bridge:** `KnowledgeContextProvider` فقط در `conversation_scope=workspace` با `user_message` به‌عنوان عبارت جست‌وجوی غیرقابل‌اعتماد، حداکثر سه Citation را به Context اضافه می‌کند؛ private conversation هیچ Workspace Knowledge دریافت نمی‌کند.
- **Verified at 15358c7:** dedicated CI PASS: Memory 8/14, Knowledge 8/19, Navigation 1/92; PHP syntax/Pint and migration rollback/reapply PASS.
- **Pending:** Re-run all dedicated checks against the latest HEAD after the chunk capacity and KnowledgeContextProvider changes.
- **Coordination:** Draft PR #81 remains open, base=development. Core integration handoff tracked in Issue #82. UI contract was posted on Assistant 4 PR #80.
- **NEXT ACTION:** poll latest own-branch CI; fix own-module failures; request Assistant 1/4 handshake confirmation; only then move from module-complete to integration-ready.
