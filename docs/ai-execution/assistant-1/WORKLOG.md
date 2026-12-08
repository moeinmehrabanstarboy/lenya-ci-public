# WORKLOG — دستیار اول

این فایل تاریخچه append-only مأموریت است. هر رکورد: UTC، HEAD/Code SHA، کار انجام‌شده، فایل‌ها و NEXT_ACTION.

## 2026-12-07 — ایجاد مأموریت مستقل v2
- Branch: ai-200-assistant-1-core-runtime
- Base: 08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98
- مأموریت پایدار Core/Chat/Runtime و مرزهای مالکیت ثبت شد.
- قرارداد Integration v1 در شاخه موجود است.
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

## 2026-12-07 — Core Runtime implementation checkpoint

**Branch:** `ai-200-assistant-1-core-runtime`  
**HEAD at checkpoint:** `9e3495aa5b2239a3b4d4a32a3ac70d8e8afedeb4`

- Added the Core persistence/Gateway/Orchestrator/Runtime vertical slice: conversations, durable requests, idempotent SSE, request status, cancellation and safe replay.
- Added private-owner and active-Workspace authorization; Tenant/Workspace context is rehydrated only for deferred stream execution and always cleared afterwards.
- Added typed local Runtime chunks, Ollama NDJSON streaming, local endpoint restrictions, readiness checks, tool definition discovery and read-only `AiToolProvider::preview` bridging.
- Added request rate limits, a shared-cache 200-slot semaphore, per-conversation locks, response/context/history/tool payload caps and redacted operational logs.
- Added focused Feature/Unit tests (36 methods) and the API/runtime/load-test documents.
- Reconciled the error envelope with frozen v1 `{code, message}` shape. Core does not create Assistant 2's `GET /tools` or execute business writes.
- Verification limitation: PHP/PHPUnit/Pint/analysis and a real 200-user load test were not run in this environment. No Actions run exists for this branch push; comprehensive QA remains assigned to the final four-assistant phase.
- Current `development` is 203 commits ahead of this branch. No merge, rebase or write to another branch was performed.

**Next:** continue targeted implementation review, then hand off the focused tests/runtime deployment and final capacity/security verification to the integration QA phase.

## 2026-12-07 — Session, tenancy, runtime and API hardening

**Code HEAD before this documentation checkpoint:** `f1e711302776b74f450af03ff0aafadfe5cc99eb`

- Moved the API error envelope outside the `web` middleware boundary so Session and CSRF failures use the stable v1 JSON error shape; kept UI route fragments separate under `web` + `auth`.
- Disabled HTTP redirects for local model Health and streaming calls; tightened the local endpoint allowlist and blocked URL query/fragment/embedded credentials.
- Restored the validated Tenant/Workspace models only while the deferred SSE callback is running, then cleared both contexts in `finally`.
- Revalidated conversation visibility after acquiring its lifecycle lock; Workspace-scoped reads now include both tenant and workspace IDs. Private conversations no longer persist a tenant foreign key.
- Added a tenant/workspace/order index for conversation pagination, a 200-slot semaphore test, Workspace member isolation tests, and exact v1 error-envelope assertions.
- Updated Core API, local Runtime and load-test documentation. No PR or merge was created.

Verification remains pending: no PHP/PHPUnit/Pint/analysis or real Runtime/load test was executed. Current `development` is 203 commits ahead of this branch; branch reconciliation is intentionally deferred.

## 2026-12-07 — Runtime, scope and capacity hardening

**Code HEAD at checkpoint:** `f51c06ac52530802f7e37872f683cc8b4cf91b61`

- Isolated private conversations from the active Workspace/Tenant context. Only an authenticated Workspace-scope conversation restores the validated Tenant/Workspace models around the deferred SSE callback; both are cleared in `finally`.
- Distributed-lock backend failures now return the stable `503 capacity_backend_unavailable` response and release any previously acquired conversation lock. Global concurrency remains a configurable shared-cache semaphore defaulted to 200 slots; capacity is not certified.
- Enforced idempotency payload equality: same request UUID + same content replays; same UUID + changed content returns `409 idempotency_key_conflict`. Blank/whitespace-only messages are rejected.
- Preserved text content emitted alongside a Runtime tool call, bounded Prompt/Context/history and tool payloads, and explicitly configured Ollama `num_ctx`. Local Runtime redirects remain disabled and public/untrusted hosts are rejected.
- Added/updated focused Feature and Unit coverage. The current test source contains 48 test methods across 6 focused files (24 Feature and 24 Unit); method-name static scan found 0 duplicate test names.
- Static source review only. PHP lint, PHPUnit, Pint/static analysis, live Ollama and 200-user load testing have not run in this environment. No claim of passing tests or certified throughput is made.

**Next:** final four-assistant integration must reconcile the moving `development` branch, execute the complete CI/security suite and benchmark the chosen model on production-equivalent hardware.
