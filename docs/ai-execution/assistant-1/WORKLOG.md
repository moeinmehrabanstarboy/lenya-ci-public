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


## 2026-12-08 — Resume، بازبینی Core و تکمیل Local Model Router

**Branch:** `ai-200-assistant-1-core-runtime`  
**Code HEAD:** `b0e7b7359d313d1138cb0458279d78225deb8a2c`  
**Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`  
**Common base:** `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`

- مأموریت ثابت، قرارداد v1، هفت سند مرجع، STATUS و تاریخچه قبلی مطالعه و وضعیت واقعی Branch/HEAD بازیابی شد.
- کد Core در برابر Context فعلی Tenancy و Middlewareهای `development` به‌صورت فقط‌خواندنی بررسی شد؛ هیچ Merge/Rebase یا تغییری روی شاخه‌های دیگر انجام نشد.
- اختلاف Branch با development در زمان بررسی: 186 commits ahead و 203 commits behind؛ وضعیت diverged است و ادغام عجولانه انجام نشد.
- ناسازگاری Bootstrap test با قرارداد خروجی capability count اصلاح شد.
- پایان ناقص Ollama stream بدون terminal `done=true` دیگر به‌عنوان پاسخ موفق پذیرفته نمی‌شود؛ خروجی نهایی بدون newline همچنان پشتیبانی و پوشش تستی دارد.
- `LocalModelRouter` اضافه شد: پیکربندی Pool محلی Ollama، سقف تعداد Nodeها، توزیع چرخشی با Cache مشترک، بررسی سلامت همه Replicaها و failover فقط پیش از ارسال اولین قطعه خروجی.
- تست‌های مستقل Router برای failover، جلوگیری از تکرار پاسخ ناقص، Round-robin، Health چندReplica، رد Endpoint عمومی و سازگاری تک‌گرهی اضافه شدند.
- پیکربندی و مستندات API/Runtime برای `AI_RUNTIME_NODES` و `AI_RUNTIME_MAX_NODES` به‌روزرسانی شد.
- مجموع تست‌های Core هدفمند: 56 متد در 7 فایل؛ این تست‌ها نوشته و بازبینی منبع شده‌اند اما هنوز اجرا نشده‌اند.
- هیچ مدل نهایی، Quantization، GPU یا ظرفیت Production حدس زده یا انتخاب نشده است. ظرفیت واقعی 200 کاربر، Cache چندNode، Benchmark و پذیرش سخت‌افزار همچنان نیازمند آزمون واقعی است.
- GitHub Actions هنوز برای این Branch به‌صورت push اجرا نمی‌شود؛ Pull Request آزمایشی به development لازم است تا workflowهای PR فعال شوند.

**Progress estimate:** 92% implementation readiness؛ نه نتیجه تست و نه تأیید ظرفیت.  
**NEXT_ACTION:** ثبت STATUS جدید، ایجاد Draft PR بدون ادغام، اجرای CI مربوط به SQLite/MySQL و رفع خطاهای واقعی؛ سپس Security Audit، بررسی mergeability و QA ظرفیت در محیط مناسب.


## 2026-12-08 — CI remediation checkpoint

- Re-verified Draft PR #83 against `development`: code head `4232d44ede6fe07ea7487c1cdc01e1e93f417d58`, development head `8132e62810546ea866bd04ae9f0a5273017fde23`, 55 changed paths, GitHub reports mergeable but merge state remains unstable. The refs are diverged (223 commits ahead / 203 behind); no merge, rebase or force-push was performed.
- Fixed the registered-tool preview tuple unpacking bug (`911d948`), returned a stable 404 envelope for missing message conversations (`05a27e8`), corrected context assertions to inspect the actual prompt context string (`3f31013`), and fixed the missing `CurrentWorkspace` import in the context test (`4232d44`).
- Applied the eight Pint formatting corrections reported by the preceding CI attempt across the Core Gateway, Orchestrator, Runtime, service provider and AI tests.
- Latest SQLite quality run `48085221687` / job `147543773857`: 729 tests, 5 errors, 15 failures, 13 skipped. The remaining reported errors are in Project Accounting; remaining failures are in Financial, Manufacturing and Operations. No AI Core test appears among the remaining failures after the AI fixes.
- Non-Moadian SQLite validation `48085221629` completed successfully.
- MySQL 8.4 run `48085221581` / job `147543972842` was still running at this checkpoint. Payment/Vandar validation for the latest candidate was also not yet complete.
- Security Audit remains skipped because PR #83 is Draft. The latest full-suite failure prevented the static-quality step from being reached, so the formatting corrections still need an independent green static check.
- No production Ollama model, shared production cache, production topology or real 200-user benchmark has been validated in this GitHub-only environment. No claim of production capacity is made.
- `development`, `main` and other assistant branches remain untouched; PR #83 has not been merged.


## 2026-12-08 — RAG/Citation integration and independent validation

- Closed the Assistant 3 handshake gap: Core now passes the persisted current message as `user_message` and the opaque persisted `conversation_id` to Context providers. The raw query is for retrieval only and is not copied into the model prompt.
- Orchestrator now sends only provider-produced context to PromptComposer; authority-bearing Core context is kept server-side. Internal `source_id`, `chunk_id`, and Memory `conversation_id` are stripped from prompt context.
- Workspace-only Knowledge results are converted to normalized Citation SSE events before model output. Private conversations do not emit Workspace RAG citations.
- Citation display data is persisted in `AiMessage.metadata.citations`; original source/chunk provenance is retained in server-side `citation_provenance`, filtered from public history and SSE metadata. Citations are included in History and idempotent replay.
- Added `FakeKnowledgeContextProvider` and end-to-end coverage for workspace RAG query propagation, private-scope isolation, prompt privacy, SSE citations, provenance persistence, history retrieval and idempotent replay.
- Added `.github/workflows/assistant1-core-validation.yml` so AI Core tests and static/frontend checks run independently of unrelated full-suite failures.
- Dedicated validation run `48087847778`: AI Core SQLite regression tests passed (CoreChatApiTest plus six Unit suites); static/frontend checks passed, including Pint on 48 PHP files and frontend changed-file formatting checks.
- Full repository test workflow `48087847281` remains red: 729 tests, 5 errors, 15 failures, 13 skipped. All reported errors are in Project Accounting; failures are in Financial, Manufacturing and Operations. No AI Core failures were reported. These files remain outside Assistant 1 ownership and were not changed.
- Non-Moadian SQLite validation `48087847302` passed. MySQL 8.4 run `48087847299` and Payment/Vandar run `48087847330` were still in progress at this checkpoint.
- Security Audit is skipped while PR #83 is Draft. PR #83 remains Draft, mergeable but unstable; comparison is 236 commits ahead / 203 behind against `development`. No merge, rebase or force-push was performed.
- Real Ollama model validation, shared production cache, production topology and actual 200-user load testing remain external-environment gates.


## 2026-12-08 — final CI/security checkpoint before integration handoff

- Marked PR #83 Ready for Review to unlock the repository Security Audit. This changes review state only; the PR remains open and unmerged.
- Security Audit run 48089310825 passed. composer audit --locked reported no security vulnerability advisories; npm audit --audit-level=high found 0 vulnerabilities.
- MySQL 8.4 full-suite run 48087847299 (rerun attempt 2, job 147555643890) passed: 966 tests passed, 1 skipped, 7,544 assertions. The workflow also rolled back the latest three migrations and reapplied migrations successfully.
- Payment/Vandar run 48088509258 passed.
- Non-Moadian SQLite run 48088509185 passed.
- Dedicated AI Core run 48088509200 passed both jobs: feature/unit regression tests and static/frontend checks.
- Full SQLite run 48088509323 remains red with 729 tests, 5 errors, 15 failures and 13 skipped. The five errors are in Project Accounting; failures are in Financial, Manufacturing and Operations. These are outside Assistant 1 ownership and were not modified. The complete MySQL suite passes.
- PR #83 is Ready for Review, open, and not merged. GitHub reports mergeable=true / mergeable_state=clean; comparison is 238 commits ahead / 203 behind development. main remains at ec9e39e6d5ddc27091ce63eb21d246a198b039e1; development remains at 8132e62810546ea866bd04ae9f0a5273017fde23.
- Cross-assistant contract review: the integration contract document is identical across the four AI branches; the three shared interface files differ only in PHPDoc spacing on Assistant 3. Core now implements the RAG query and Citation event/history/replay handshake. The four Draft/Review PRs have not been merged together, so a combined post-merge integration run remains outstanding.
- No production Ollama model or real 200-user benchmark was run; no local model server, production hardware or shared cache environment was available. No production capacity claim is made.


## 2026-12-09 — ارزیابی دقیق مأموریت و اعتبارسنجی Core روی HEAD فعلی

- **Branch HEAD:** `94e660f66de1ae6c94f634ff22310e8f1dd99450`
- **Code HEAD:** `9f8965b5660c720b5c176c189f885b344ba70d0f` (تغییرات بعدی روی این شاخه صرفاً مستندات/اعتبارسنجی بوده‌اند).
- **development HEAD:** `8132e62810546ea866bd04ae9f0a5273017fde23`; شاخه Core در مقایسه فعلی 240 commit جلو و 203 commit عقب است.
- **Dedicated Core CI روی HEAD فعلی:** run `48089687255` — هر 56 تست Core در 7 فایل موفق: 24 Feature و 32 Unit؛ Static/Frontend checks نیز موفق.
- **MySQL 8.4 کامل روی HEAD فعلی:** run `48089687499` — 966 passed، 1 skipped، 7,544 assertions؛ migration rollback/reapply موفق.
- **Security Audit:** run `48089687375` موفق؛ Non-Moadian review `48089687417` و Payment/Vandar `48089687453` نیز موفق.
- **Full SQLite عمومی:** run `48089687242` همچنان 729 تست، 5 error، 15 failure و 13 skipped دارد. خطاها در Project Accounting و شکست‌ها در Financial/Manufacturing/Operations هستند؛ هیچ تست AI Core در فهرست شکست‌ها نیست. این شکست‌ها به‌عنوان سبز ثبت نشده‌اند.
- **Core/RAG handshake بازبینی شد:** Core پیام ذخیره‌شده را صرفاً به‌عنوان `user_message` غیرقابل‌اعتماد به Context Provider می‌دهد؛ Retrieval فقط در Workspace conversation فعال است؛ Citation event نرمال‌سازی می‌شود، public citation و provenance جداگانه ذخیره می‌شوند، History و idempotent replay Citation را بازمی‌گردانند و Private conversation از Workspace RAG جدا می‌ماند. تست اختصاصی این جریان در CoreChatApiTest وجود دارد.
- **محدودیت‌های باز:** مدل Ollama واقعی، سخت‌افزار/Cache تولیدی و Benchmark ظرفیت 1–200 کاربر در این محیط اجرا نشده‌اند؛ Clone محلی به علت عدم resolve شدن github.com ممکن نشد. هیچ ادعای ظرفیت یا اجرای محلی ثبت نمی‌شود.
- **پیشرفت منصفانه:** 95% آمادگی پیاده‌سازی Core؛ مرحله هنوز 100% پذیرفته‌شده نیست تا آزمون Runtime/ظرفیت واقعی و Integration چهار دستیار تکمیل شود.
- **ایمنی Git:** development، main و شاخه‌های دیگر تغییری نکرده‌اند؛ هیچ merge/rebase/force-push یا حذف شاخه انجام نشده است.
- **NEXT_ACTION:** ادامه مرحله سوم پس از تکمیل بازبینی Memory/RAG؛ در Integration نهایی PRها روی شاخه کاندید مستقل و فقط بعد از رفع خطاهای test و سازگاری بررسی شوند.


## 2026-12-09 — Workspace authorization hardening and exact-head CI

**Branch:** `ai-200-assistant-1-core-runtime`  
**Latest code HEAD:** `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`

- Hardened `ConversationAccess`: Workspace conversations are visible only with a matching current Tenant, active `tenant_user`, active `workspace_user`, explicit `workspace.view` permission, and a non-archived Workspace. Private conversation owner access remains unchanged.
- Added Core regression coverage for a custom Workspace Viewer role (allow), a custom Reports-only role without `workspace.view` (deny), and a Tenant membership removal.
- First attempt at the new test expected an orphan Workspace membership row after deleting the Tenant pivot. GitHub Actions showed the relational cascade deletes the Workspace membership as well. The assertion was corrected to assert that the database removed the dependent Workspace pivot. No production code was weakened.
- Final Core focused workflow `48421211296` passed: **25 CoreChatApi feature tests /139 assertions** and **32 Core unit tests /293 assertions** (Registry 7, PromptComposer 3, ConcurrencyGate 3, EndpointPolicy 4, OllamaRuntime 9, ModelRouter 6). Total: **57 tests /432 assertions**.
- A1 static/frontend/format workflow passed. Security Audit `48421211225` passed. Non-Moadian SQLite + migrations `48421211155` passed. Payment/Vandar `48421211350` passed. Assistant 2 validation `48421211258` passed (not accepted as A1 module scope).
- Full old-branch SQLite workflow `48421211244`: 730 tests, 5 errors, 15 failures, 13 skipped. Remaining failures are in Project Accounting (5 errors), Financial, Manufacturing and Operations (15 failures). No Core failure remains. Those modules are outside Assistant 1 ownership and are not changed here.
- MySQL 8.4 run `48421211262`: migrations passed; complete Laravel suite still running at time of this log entry. No MySQL pass is claimed yet.
- Prior integrated candidate PR #90 head `678d485...` had green full SQLite (1,043/8,460/13 skipped) and MySQL 8.4 (1,042/7,972/1 skipped) workflows, but it does not yet include this authorization patch and must be revalidated afterward.
- PR #83 is open and unmerged. `development`, `main`, A2/A3/A4 branches and PR #90 candidate are unchanged. No force push, rebase or merge.
- Live Ollama service/model, 1–200-user load benchmark, shared production cache topology, and real hardware remain unverified.
- **NEXT_ACTION:** wait for exact-head MySQL 8.4 result, propagate the A1 authorization patch to an isolated validation copy of the integrated candidate and rerun full SQLite/MySQL/security; then complete formal Stage 1 acceptance before Assistant 3.


## 2026-12-09 — A1 full MySQL confirmation and patch propagated to integration candidate

- A1 source branch latest doc HEAD before this status correction: `745ae11a9e5896e21575e600094698895d7b0d0b`; latest code remains `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`.
- Core-focused SQLite: 57 tests /432 assertions PASS; AI Core static/frontend PASS.
- Security Audit `48421211225`, Non-Moadian SQLite + migrations `48421211155`, Payment/Vandar `48421211350` PASS.
- Full MySQL 8.4 suite PASS in run `48421211258`, job `148722841462`: 967 passed, 1 skipped, 7,549 assertions; all migrations and rollback/reapply passed. The parallel `operations-mysql` run `48421211262` was cancelled, but the complete MySQL matrix job above succeeded on the same SHA.
- Full branch SQLite run `48421211244`: 730 tests, 5 errors, 15 failures, 13 skipped; remaining failures/errors are Project Accounting, Financial, Manufacturing and Operations, no Core failure. Keep these out of A1 scope.
- Propagated the A1 authorization change to integration candidate branch `verify/lenya-ai-four-assistants-2026-12-09` without overwriting candidate-specific tests. Candidate commit: `da535bdbcd542d210310936c010d8cad00784dd5`; PR #90 updated, open and unmerged.
- Candidate code change consists of `ConversationAccess.php` plus insertion of the new Workspace authorization regression test into existing Candidate `CoreChatApiTest.php`. Existing Candidate RAG E2E tests were preserved.
- Candidate PR #90 exact-head CI is currently running: tests `48422121898`, A3 validation `48422121885`, payment `48422122020`, security `48422121914`, MySQL `48422121841`, A1 Core `48422121892`, non-Moadian `48422121864`, A4 validation `48422122152`, A2 validation `48422121876`. Push-triggered runs `48422108995`, `48422108978`, `48422108987` are also active; Security push run `48422109008` passed.
- No merge, rebase or change to development/main. Source branches A2/A3/A4 preserved.
- Remaining hardware gates: target Ollama/model smoke, shared cache/PHP-FPM/worker production topology, staged 1–200 user benchmark; no production readiness/capacity claim.
- NEXT_ACTION: inspect exact candidate CI on `da535bdb`; resolve actual candidate regressions and formally accept A1 code stage before starting Assistant 3.


## 2026-12-09 — Assistant 1 code acceptance on integrated candidate

- Candidate PR #90 exact HEAD: `da535bdbcd542d210310936c010d8cad00784dd5`; A1 authorization patch and regression test are included.
- Full SQLite run `48422121898`, job `148725910337`: **1,044 tests /8,465 assertions /13 skipped — PASS**. All workflow steps passed: purchase receipt, workflow regression, migrations rollback/reapply, static quality, OpenAPI lint, frontend contracts, Vite production build and loyalty regression.
- Full MySQL 8.4 push run `48422108987`, job `148725860789`: **1,043 passed /1 skipped /7,977 assertions — PASS**; full migration apply and rollback/reapply succeeded.
- Candidate Core run `48422121892`: Core feature 25/147 assertions, units 32/299 assertions, Core static/frontend PASS.
- Candidate Security `48422121914`, Non-Moadian `48422121864`, Payment `48422122020`, A3 Memory/RAG `48422121885`, A4 UI/Voice `48422122152` all passed.
- A3 end-to-end source test `test_real_workspace_knowledge_provider_flows_through_chat_citation_history_and_replay` exists and passed in KnowledgeLifecycleTest; it exercises source→provider→Chat→Citation→History/Replay. Action lifecycle tests also include persisted preview/explicit approval/idempotent execution and revoked membership checks.
- Assistant 1 code implementation and candidate CI acceptance are **100% complete**. This does not certify local/hardware operation: live Ollama model smoke, shared production cache/worker topology and staged 1–200-user load testing remain NOT RUN/BLOCKED.
- PR #83 and PR #90 remain open/unmerged. No changes were made to `development` or `main` by Assistant 1.
- During the audit, `main` advanced externally from `3e94414` to `29c04b6` by 21 commits. The latest commit is authored as Moein Mehraban and adds Persian-calendar tests; no mission action changed `main`, and none of those commits was reverted.
- **NEXT_ACTION:** proceed to Stage 2 — inspect A3 STATUS/WORKLOG/current SHA, then complete outstanding Memory/RAG gaps on `ai-200-assistant-3-memory-rag`.
