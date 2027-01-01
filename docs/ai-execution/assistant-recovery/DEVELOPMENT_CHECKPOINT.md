# Lenya Assistant Recovery & Floating UX — Development Checkpoint

**Updated:** 2026-12-31  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/lenya-assistant-recovery-experience`  
**Current implementation HEAD before checkpoint update:** `b7be48e374eeb428d71fd62bd00bab779724cbf5`  
**Base branch:** `development`  
**Base SHA:** `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`  
**Current development HEAD:** `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`

## Latest evidence from the owner's WAMP environment

- A direct Ollama `/api/chat` request with `qwen3.5:4b` returned `READY` and `done: true`.
- PHP `LocalModelRuntime::stream()` also returned a `READY` chunk and completed.
- The real Flame request was rejected by Ollama with HTTP 400 when sent with 51 tools and a payload size of 87,509 bytes.
- The fallback request without tools was also rejected with HTTP 400 at 50,972 bytes.
- The original `PromptComposer` system instruction array was about 48,148 characters before message history/context. This is the evidence-backed cause of the no-tools request still being too large for the configured 8,192-token local context. The exact Ollama response body was not logged and is not needed to establish that the static system prompt was oversized.

## Implemented on this branch

### Runtime and prompt recovery

- [x] Keep safe HTTP status classification and privacy-safe runtime diagnostics.
- [x] Reduce the always-on system contract to globally relevant privacy, scope, approval, anti-fabrication and final-response rules.
- [x] Include domain-specific finance, knowledge, hotel, restaurant, gaming, payroll, personal-finance, manufacturing and other guidance only when the current user request matches that domain.
- [x] Keep the final-response contract as the final system instruction.
- [x] Limit the total prompt to a configurable 18,000-character budget by default; history and context share the remaining budget and the current user message is preserved.
- [x] Add `AI_MAX_PROMPT_CHARS` and `AI_MAX_SYSTEM_PROMPT_CHARS` configuration.
- [x] Filter model-visible tools by request intent; send no tool schemas for greetings/general capability questions and at most 12 relevant definitions by default.
- [x] For capability questions, provide a compact summary of only the permission-filtered tool areas without sending their full schemas.
- [x] Retain the one-time fail-closed no-tools retry only when a tool-enabled request is rejected before emitting output or executing a tool.
- [x] Preserve approval gates; the no-tools fallback cannot claim live/private data access or completed actions.

### Floating assistant UI

- [x] Redesign the floating panel with layered glass surfaces, responsive layout, quick-start prompts and clearer service status.
- [x] Add an actionable retry card and retain the full-page assistant error presentation.
- [x] Add keyboard focus and reduced-motion states.

## Changed files

- `app/Ai/Core/Runtime/OllamaChatRuntime.php`
- `app/Ai/Core/Orchestration/PromptComposer.php`
- `app/Ai/Core/Orchestration/Orchestrator.php`
- `app/Ai/Core/Gateway/ChatGateway.php`
- `config/ai.php`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `tests/Unit/Ai/OllamaChatRuntimeTest.php`
- `tests/Unit/Ai/PromptComposerTest.php`
- `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`
- `tests/Feature/Ai/CoreChatApiTest.php`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`
- this checkpoint

## Tests and CI

- [x] Added unit coverage for HTTP request rejection, compact topic-scoped prompts, prompt/history/context budgeting and capability summaries.
- [x] Added feature coverage for a tool-schema rejection falling back safely, and for generic capability questions sending zero unrelated tool definitions.
- [x] Updated vertical prompt guidance tests to verify relevance rather than asserting all unrelated policies appear in every request.
- [x] Added frontend contract checks for the floating retry UI, quick-start prompts and valid React fragment grouping.
- [ ] Automated tests have not yet been reported as passing on the latest HEAD.
- [ ] Latest HEAD CI run/status lookup returned no run yet. Earlier runs were superseded/cancelled as newer commits were pushed; they are not sign-off.
- [ ] No local WAMP browser retest has yet been performed against this branch.
- Local checkout/test execution was unavailable in this session, so no local pass is claimed.

## Next validation

1. Re-check GitHub Actions for the latest branch HEAD and fix any concrete failure.
2. Pull this branch into WAMP and send `سلام` and `چه کارهایی می‌توانی انجام بدهی؟`; the request should carry no tool schemas and a compact system prompt.
3. Test a tool-dependent request such as a finance/stock/report query; verify only relevant tool definitions are sent and any tool-required action still needs its normal preview and explicit approval.
4. Check logs for `ai.runtime.http_failed`, `ai.runtime.request_rejected` and `ai.runtime.tools_disabled_for_turn` if any failure persists.
5. Verify text, voice-message and live-voice modes, responsive layout, keyboard focus and retry behavior.
6. Hand off for review. Do not merge without separate explicit authorization.

## Governance

- All work remains on `feature/lenya-assistant-recovery-experience`.
- `development` remains at `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`.
- `main` was not modified.
- No PR was opened and no branch was merged.


## Read-only comparison with `main` (2026-12-31)

**Refs inspected:**
- `main`: `0339f608ea3055254128e7008210a1311838a14d`
- `development`: `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`
- recovery branch before this checkpoint update: `ec4943b401a2c29d6ca33a98cfeb2b84c4c8904e`

**Findings:**
- `PromptComposer.php` on main is 4,540 source characters / 90 lines; on development it is 51,725 source characters / 158 lines. The development system prompt contains detailed instructions for many product domains on every turn, including a generic greeting.
- `ActionsServiceProvider.php` on main tags 2 tool providers (`ActionsToolProvider`, `FormsToolProvider`); development tags 38 providers, including separate Finance, Payroll, Personal Finance, Projects, Manufacturing, Hospitality/Restaurant/Gaming, integrations, knowledge, memory, subscription and workflow providers.
- The main `ActionsToolProvider.php` has 18 statically declared tool keys; the development version has 56, before adding tools from the other providers.
- Main config defaults to at most 32 tool definitions / 24,000 definition bytes. Development config defaults to 192 / 192,000. The owner's real logs confirm that 51 tool definitions were sent (87,509-byte request payload).
- `OllamaChatRuntime.php` and `LocalModelRouter.php` are byte-identical between main and development at the refs inspected. Both branches also use the same default model-discovery behavior, 8,192 context-token setting and 1,024 max output-token setting.
- Main's smaller system prompt and smaller tool catalog explain why its legacy assistant can fit the same local runtime more reliably. The development request is too large for the model's configured context in the evidenced case; its no-tools retry still carries the oversized system prompt (50,972-byte payload, HTTP 400).
- The precise Ollama HTTP 400 error body was not logged, so context overflow is a strongly supported diagnosis, not a verbatim provider-confirmed error. The runtime itself has not been proven faulty by this comparison.

**Decision and safety:**
- Do not copy the old main behavior wholesale: it has fewer product tools and a more restrictive tool catalog, which would discard newer capabilities.
- Keep the recovery implementation on this feature branch: request-scoped domain guidance, a total prompt budget, request-relevant tool schemas, and compact permission-filtered capability summaries.
- `main` was read only. No checkout, commit, push, merge, rebase, PR or file change was made to it.


## Post-comparison compatibility fixes and CI status

- [x] Keep `flame.express`-style avatar tools only for explicit Flame/avatar requests, not generic capability questions.
- [x] Preserve the generic `forms.draft.create` tool for write-intent requests so forms can collect missing fields without executing.
- [x] Keep up to the configured bounded number of generic write tools available when the user explicitly asks for unspecified independent operations; server-side preview/approval is unchanged.
- [x] Match legacy/test aliases `workspace.finance.*` and `workspace.inventory.*` for finance/inventory read requests, in addition to modern domain namespaces.
- [x] Prevent generic report keywords from injecting unrelated Store/Payroll/Restaurant/Project instructions into a specific hotel/vertical prompt.
- [x] Restrict avatar expression tools to requests that mention Flame/Visi/emotional expression.

**CI evidence on the prior implementation HEAD `69b0b422e0da9ac09f1bd46f53455a4b40446c58`:**
- `security-audit` succeeded.
- SQLite `tests` failed: 2,465 tests, 1 error and 6 failures. Five identified failures were tied to the new request-scoped prompt/tool filtering (vertical guidance, Flame expression, cross-domain read tools, form draft and multi-action previews). Payroll validation failures were also reported.
- MySQL suite failed: 2,454 passed, 8 failed, 3 skipped. It repeated the AI-related failures and also reported Payroll cost-center and Platform background settings failures.
- These results were from a prior head and are not a final result for the latest fixes.

**Latest validation HEAD:** `7f1b82641dca753041bc4226d5fe0355b99753e0`
- Tests run `53054367757`: pending at last check.
- Operations-MySQL run `53054367714`: in progress at last check.
- Security-audit run `53054367690`: in progress at last check.
- Local and owner's WAMP browser tests have not yet been run on this latest HEAD.


## Continued recovery work — 2026-12-31

### Additional CI-driven fixes

- [x] Registered `FlameServiceProvider` in `bootstrap/providers.php`. It was present in the repository but not loaded by Laravel, so `flame.express` never entered the authorized tool catalog. This explains the CI regression where the model-visible tool list did not contain the avatar expression tool.
- [x] Changed tool selection to place definitions matching the detected request domain ahead of fallback write tools. This prevents a generic collection of write schemas from consuming the 12-tool request budget before the requested `workspace.branch.create` or `workspace.create_report` tool can be sent.
- [x] Added explicit supplier/party intent mapping to `operations.party.*`, separate from inventory/store intent.
- [x] Removed the broad cross-domain reservation tool selection. A hotel reservation/report query now receives the hotel vertical tools instead of unrelated restaurant and gaming tool schemas.
- [x] Removed broad cross-domain report-tool injection when a request already identifies a domain. Finance, Store, Hotel, Restaurant, Gaming, Projects and Payroll use their corresponding domain prefixes.
- [x] Updated the multi-action regression prompt to explicitly name the branch and supplier domains, keeping multi-domain preview support while no longer relying on a domain-ambiguous request to infer arbitrary writes.
- [x] Confirmed by source-level selection simulation that the hotel reservation report prompt includes the hospitality period-report guidance and remains within the 9,000-character system prompt limit.

### Most recent CI observations

Earlier CI at `7f1b82641dca753041bc4226d5fe0355b99753e0` still failed with:
- unknown/unavailable `workspace.branch.create` and `workspace.create_report` selection when the tool cap was consumed by generic write definitions;
- missing `flame.express` because `FlameServiceProvider` was not registered;
- the multi-action regression's domain-ambiguous sample;
- Payroll test issues unrelated to the assistant recovery changes.

Latest implementation HEAD: `e238c21aeaf7195e967521438813fc305b214e74`.
- Tests run `53055585303`: pending at last check (job not allocated yet).
- Operations-MySQL run `53055585260`: in progress; container initialization had started.
- Security-audit run `53055585235`: in progress.
- No current-head test conclusion is claimed until these runs finish.
- Local PHP/WAMP execution and live Ollama verification remain pending because the local WAMP environment is controlled by the owner.

### Changed files in this continuation

- `bootstrap/providers.php`
- `app/Ai/Core/Orchestration/Orchestrator.php`
- `app/Ai/Core/Orchestration/PromptComposer.php`
- `tests/Feature/Ai/MultiActionPreviewOrchestrationTest.php`
- this checkpoint

### Current handoff

1. Re-check the three CI runs above; inspect logs for any remaining failure and fix only evidence-backed regressions.
2. On WAMP, pull this feature branch and send `سلام`, `چه کارهایی می‌توانی انجام بدهی؟`, a hotel-reservation report request, a finance/inventory read request, and a branch-plus-supplier preview request.
3. Confirm generic greeting/capability requests send zero tool schemas, domain requests send only matched schemas, and writes remain approval-gated.
4. Do not merge this branch without separate explicit authorization.


### Final safety refinement on implementation HEAD `1efad9e6c25f82e09628a28f33e6e7472fee852f`

- [x] Inventory selection now uses specific `operations.inventory.*`, `operations.product.*`, `operations.purchase.*`, `operations.sale.*`, `operations.warehouse.*`, `store.*` and `workspace.inventory.*` prefixes instead of the broad `operations.*` namespace.
- [x] Read-only requests now exclude all definitions marked write or approval-required, even when they belong to the same domain.
- [x] Removed generic fallback write schemas. Only definitions matching the detected domain plus the non-executing form-draft helper are exposed for a write-intent turn. If the requested write has no recognized domain, the model must ask for clarification instead of receiving arbitrary business-write tools.
- [x] Added `test_read_only_inventory_request_does_not_send_write_tool_schemas` to `CoreChatApiTest`.
- [x] Supplier/party and inventory intents are independent selectors; a stock inquiry no longer includes unrelated party-management tools.
- [x] Matching write schemas are prioritized by explicit domain selection before any non-executing form helper; no unrelated write catalog is appended.

**CI for the current implementation HEAD:**
- Tests run `53055803051`: pending at last check.
- Operations-MySQL run `53055803112`: in progress; container initialization had started.
- Security-audit run `53055803059`: in progress.
- Earlier runs were cancelled when a newer commit was pushed; they are not final results.


### System-prompt budget enforcement

- [x] Reduced the always-on instruction set to the minimal global safety/privacy/approval contract.
- [x] Made broad product-area and multi-domain guidance optional; add it only for a matching request.
- [x] Keep record-scope and vertical privacy guidance with the corresponding domain instructions.
- [x] Added a regression assertion that a configured 3,500-character system-prompt ceiling is respected while the total message ceiling remains 6,000 characters and the current user input is preserved.
- [x] Source-level size check for the test case: critical instructions + final contract are approximately 2,785 characters, below the 3,500-character cap.

**Latest implementation HEAD:** `b7be48e374eeb428d71fd62bd00bab779724cbf5`.
- Tests run `53056140631`: pending at last check.
- Operations-MySQL run `53056140634`: queued at last check.
- Security-audit run `53056140607`: in progress at last check.
- Live Ollama/WAMP verification remains pending; no local pass is claimed.


## Inventory tool discovery and local latency improvements — 2026-12-31

**Starting branch HEAD:** `a34ecc5447eb7ea6f951e108f1123b4856164598`

### Root cause and safety
- The extension registry applied its global tool count/byte ceiling while walking providers, before request-intent selection in the Orchestrator. A late-registered inventory/report tool could therefore be omitted before the user request was considered.
- The same ordering could omit the non-executing `forms.draft.create` helper. The latest CI SQLite log at implementation parent `b7be48e...` independently showed an AI form-draft request failing with `unknown_tool`; this aligns with the catalog-ordering defect.
- The stock-report wording is ranked toward the read-only inventory balance tool first and its aggregate report tool second. It does not expose write tools to read-only turns.
- No permissions were weakened. Providers still decide whether a tool is included for the authenticated workspace role and scope, and previews still validate through their existing provider/domain authorization.

### Implemented
- Added `AiToolIntentMatcher` so request intent is used both before the registry's global count/byte limit and again when selecting the model-visible request tools.
- Prioritize inventory/stock/warehouse read schemas for stock queries; prioritize report schemas next; reserve a slot for form drafts on write-intent turns.
- Expanded matching for Persian inventory, warehouse, sales/purchase and report phrasing. Persian multi-domain requests connected with «و» now receive multi-domain guidance.
- Cache the exact permission-filtered tool/provider snapshot for the current request so the later preview does not call every provider's `definitions()` a second time.
- Reduced local inference prefill defaults: history 20→10 messages; prompt budget 18,000→14,000 characters; provider context 8,000→5,000; context 16,000→10,000; history 24,000→8,000; output 1,024→512 tokens; request tool schemas 12→8.
- Added Ollama `keep_alive=10m` to avoid unloading the local model between nearby requests.
- Added privacy-safe timing diagnostics for context preparation, catalog building, prompt composition, first runtime chunk and read-tool preview. Logs include only durations/counts/tool key; they do not include prompts, audio, user content, arguments or business results.

### Tests added/updated
- Added tests for Persian inventory prioritization, read-only write-tool exclusion, multi-domain matching and form-draft retention.
- Added registry regression coverage proving a relevant inventory read tool survives a global catalog limit of one, a form draft survives a small catalog on explicit write intent, and preview reuses the already built request catalog.
- Added runtime payload assertion for the configured Ollama keep-alive value.
- CI status for this new commit: pending; local WAMP latency and business-workspace permission behavior still require confirmation on the owner's machine.

### WAMP handoff
- Pull `feature/lenya-assistant-recovery-experience`, clear Laravel config, then test `گزارش موجودی انبار رو چک کن` in a workspace conversation.
- Review privacy-safe timing lines `ai.orchestration.prepared`, `ai.runtime.first_chunk` and `ai.tool_preview.completed` to identify whether delay is provider preparation, model prefill/inference or tool execution.
- A private-scope conversation still cannot read workspace stock; the active workspace and user role must grant the required `store.view` permission. No shortcut around this check is introduced.
- `main` and `development` remain untouched; no PR or merge is authorized by this work.


## Workspace tool availability and intent hardening — 2027-01-01

### Access root cause
- The AI chat hook initialized every new conversation with `private` scope. The server correctly returns no business Workspace tool definitions for a private conversation, even if the user has an active Workspace.
- The full assistant page and floating panel both display the scope selector; existing private conversations remain private and are never silently upgraded. New conversations now initialize to the current Workspace when one is active and the instance is not private-locked. The private choice remains manually selectable; no-workspace and private-locked instances remain private.
- Actual tool availability continues to require active Tenant and Workspace membership, Workspace profile access, and each tool's declared permissions (for inventory, `store.view`). No permission check is bypassed.

### Matching fixes
- Persian `چک کن` no longer activates cheque-management tools or cheque-specific prompt guidance. Cheque intent requires a cheque-specific term such as `سررسید چک`, `چک صیادی` or `چک برگشتی`.
- Exact `store.inventory.read` is ranked ahead of other inventory reads for inventory-balance questions.
- The per-request provider snapshot cache is bounded to the latest 16 request IDs.

### Diagnostics
- The safe orchestration log now includes conversation scope, a boolean for active Workspace context, and the selected tool keys alongside preparation timings. It does not record IDs, prompts, user content, arguments or business result data.

### Tests
- Added PHP regression coverage for Persian stock-query tool ordering, cheque-vs-verb disambiguation and global catalog limits.
- Added frontend contract coverage for workspace-default new chats, private fallback and continued scope selection.
- Commit 9c77b4e CI: security audit succeeded; SQLite quality reported 2,472 tests with 1 unrelated Payroll error and 2 unrelated Payroll/BranchOperationTransfer failures; live Qwen/Piper tests were skipped. Operations-MySQL was still running when this checkpoint was prepared.

### Manual WAMP validation
- Create a new conversation after updating the branch; with an active Workspace it should default to Workspace. Existing private conversations stay private.
- Test: `گزارش موجودی انبار رو چک کن`.
- Check `ai.orchestration.prepared` for `conversation_scope=workspace`, `has_workspace_context=true`, and the selected `store.inventory.read` tool. If it is absent despite Workspace scope, verify the current user's Store profile access and `store.view` permission.
- Inspect `ai.runtime.first_chunk` and `ai.tool_preview.completed` to distinguish local model latency from domain service latency.


## Single-domain stock snapshot fast path — 2027-01-01
- Added a guarded direct-read path for exact, single-domain inventory snapshot requests. It is considered only when the authenticated, permission-filtered catalogue includes the exact `store.inventory.read` key, marked read-only and not approval-required.
- The direct preview still calls the registered provider's normal preview path, so the provider's independent workspace and `store.view` authorization checks remain in force. It uses no arguments, matching the tool's empty input schema.
- The result is size-limited and treated as untrusted reference data. The local model is then invoked once, without tool schemas, to compose the answer. Writes, comparisons, multi-domain requests, and vague inventory questions remain on the normal tool-selection path.
- Added matcher tests proving the fast path is available only for a single-domain inventory snapshot and rejects write intent, comparison requests, missing tools and non-read schemas.
- Fixed a duplicate PHPUnit method name caught by CI on commit 0dc0f38b; no branch outside this feature branch was changed.


## Preview authorization revalidation and inventory fast-read coverage — 2027-01-01

- Cached tool metadata is now revalidated by calling only the cached provider's current `definitions($trustedContext)` before preview. If membership, role, Workspace profile or declared permission has been revoked during model inference, the provider no longer returns the tool and execution fails closed. Ambiguous keys remain rejected. This avoids re-walking unrelated providers while closing the stale-catalog permission window.
- Added regression coverage for revocation between catalogue construction and preview, and updated the cached-provider test to assert the one relevant provider is rechecked.
- The explicit inventory fast path now rejects date-range and branch-filtered requests because the registered `store.inventory.read` schema has no filter parameters; those requests remain on the normal model/tool path. Its progress event has a stable id and Persian activity label for the UI.
- Fixed global-catalog ranking so a matching, approval-gated domain write tool is retained ahead of the optional form helper when the catalog ceiling is very small. The normal request selector still reserves room for form drafts when the selected tool budget allows it.
- Added a feature integration test using the real Workspace context and registered Actions provider. It verifies a permitted stock snapshot is read before inference and the model receives the actual result in one tool-free model pass.
- Latest CI before this commit: security audit for `7c7dd58` succeeded; tests and MySQL were still running. No claim is made for live Ollama/Piper tests; the environment gates those jobs.


## Deterministic inventory access guidance — 2027-01-01
- The matcher now separately identifies a strict single-domain inventory snapshot request, even when the caller has no authorized inventory tool.
- For that exact read intent only, if the permission-filtered catalog does not contain `store.inventory.read`, Orchestrator returns an immediate, deterministic Persian explanation instead of sending the request to a model that could make up tool availability.
- Private conversations are told to switch to the current Workspace or start a Workspace conversation. Workspace conversations without the read tool are told that the Store module or the user's inventory-view permission must be checked. No business data is read, and no permission is granted by this fallback.
- The direct read fast path still requires the exact allowed, read-only, non-approval `store.inventory.read` definition and still uses normal provider preview checks.
- Added matcher coverage for exact snapshot intents vs write, date-range and multi-domain requests, plus a feature test verifying private-scope guidance does not call the runtime.


## Lean inventory snapshot preparation — 2027-01-01

- Strict single-domain inventory snapshot requests now bypass history, Memory, Knowledge/RAG and other context providers. The only required setup is the active Workspace's permission-filtered tool catalog and the Store inventory preview.
- A private-scope stock snapshot request returns the Workspace-scope guidance before querying history, loading context providers, discovering tools or invoking the local model.
- A Workspace stock snapshot request with no permitted `store.inventory.read` returns the missing-module/permission explanation before context preparation and model inference.
- When the read tool is allowed, the existing direct preview still revalidates the cached provider permission, emits the inventory activity label, then sends a compact request and factual inventory result to one final model pass with no tool schemas.
- CI on commit `1a69949` ran 2,479 tests; the inventory write-priority test failed because a broad `operations.warehouse.create` schema shared the same priority as `operations.inventory.adjust.create`. One Payroll error and two Payroll/BranchOperationTransfer failures also remained. The priority fix is now more specific: wording about stock/on-hand inventory prioritizes `operations.inventory.*` schemas above broader warehouse writes. Newest test run on `484f09c` was in progress; security audit succeeded.
- Added assertions that both private fallback and allowed direct inventory reads skip unrelated context providers.


## Deterministic stock report response — 2027-01-01

- For the strict, single-domain inventory snapshot intent, the authorized Store provider result is now formatted directly into a Persian report. No model inference is needed to repeat server-computed counts and stock quantities.
- The response includes workspace name, registered product/warehouse counts, stock-line count, up to 10 bounded product/warehouse balance rows, reserved and available quantities, and a truncation notice when applicable. It does not include financial amounts, internal IDs or customer data.
- The read remains gated by the exact `store.inventory.read` permission-filtered definition and preview-time provider revalidation. Private, unfiltered/multi-domain and date/branch-filtered requests keep their distinct safe behavior or normal tool/model flow.
- The Workspace integration test now asserts zero model calls and the deterministic report text. This is the lowest-latency path for this exact report; other AI requests continue using the local model and normal orchestration.


## Inventory report correctness hardening — 2027-01-01

- The Store inventory provider now includes the product's authorized unit name/symbol in each bounded balance row and in its output schema.
- The direct report formatter joins each balance row to the same scoped warehouse list using its internal warehouse selector on the server. It now prints the actual branch label associated with that warehouse, plus the stock unit on on-hand, reserved and available quantities.
- The Workspace end-to-end integration fixture now creates a real product, branch and warehouse and posts a test-only inbound stock movement through SharedOperationsService. It asserts the zero-model-call report returns the actual product, warehouse, branch, 12.0000 on-hand, 0.0000 reserved and 12.0000 available values with the unit label.
- The earlier empty-inventory path remains covered by the existing Store read-tool tests.
- CI on 966f99a: security audit passed; Tests workflow remained queued and Operations-MySQL remained in progress at checkpoint update. No live WAMP/Ollama latency claim is made.


## Intent-specific inventory write routing and private-scope test correction — 2027-01-01

- CI for 966f99a found two AI-related test failures. Inventory write priority was still too broad: a transfer schema could precede an adjustment schema for «اصلاح موجودی». The private-scope CoreChat test also still expected a Workspace read schema to be sent to a private conversation, contrary to the corrected security boundary.
- Added an operation-specific inventory write matcher: adjustment/اصلاح/تعدیل → operations.inventory.adjust; transfer/انتقال/جابجایی → operations.inventory.transfer; stocktake/شمارش/انبارگردانی → operations.inventory.stocktake. Each exact intent now outranks other inventory writes at the global catalog cap.
- Extended regression coverage so the adjustment case includes a competing transfer tool and added an explicit transfer-vs-adjustment catalog test.
- Updated the old private-conversation test to assert the correct behavior: no Workspace tool schemas are exposed, the local model is not called, and the user is told to use a Workspace conversation. An authorized Workspace inventory integration test separately proves the read-only path.
- CI on 966f99a: 2,481 tests, 28,751 assertions, 1 Payroll error and 4 failures. The two AI failures are addressed in this commit; Payroll and BranchOperationTransfer failures are unrelated to assistant recovery. Security audit on b1655b0 succeeded; new tests/MySQL are in progress.


## Inventory command/read intent precision — 2027-01-01

- Write intent no longer treats bare nouns such as “transfer”, “adjustment”, “stocktake” or “inventory count” as commands. It now requires an explicit action verb or Persian command phrase. This prevents a read request about stock after a previous transfer from exposing write schemas.
- The direct snapshot shortcut is also disabled for transfer/adjustment/stocktake history language; such questions stay on the normal read/tool path rather than returning a current snapshot that answers a different question.
- Added a regression test that a historical transfer mention selects the read-only stock tool and never selects a transfer write tool or the direct snapshot path.
- Latest known status before this commit: security audit for 06d8a08 passed; the tests workflow remained queued behind the previous quality job; MySQL was running. No local Ollama/WAMP timing claim is made.


## Performance optimization audit — 2026-12-31

**Inspected branch HEAD:** `57287f34435244324d760b7a78fb56d7f2ad1730`  
**Base refs rechecked:** `development` = `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Both remained unchanged. The feature branch was 53 commits ahead of development and 0 behind at audit time.

### Existing optimizations confirmed in source
- Request-scoped tool intent matcher and ordering; only up to the configured eight relevant tool definitions are passed to a normal model request.
- Tool provider snapshot is reused within the request for preview, with the selected provider's current definitions revalidated before execution.
- Single-domain inventory snapshots use a deterministic, authorized direct-read response without model inference.
- The single-domain inventory path skips history, Memory, Knowledge/RAG and other context providers.
- Prompt/history/context limits are configured; runtime uses a 512-token output cap, 8,192-token context, configurable thinking, streaming, and a 10-minute model keep-alive.
- SSE is already wired end-to-end: the runtime streams Ollama chunks, the gateway emits SSE frames and flushes them, and response headers include no-cache/no-transform and X-Accel-Buffering=no. There is no obvious intentional wait-for-complete-response layer in this path.

### Remaining measured-risk areas (not yet benchmarked on owner WAMP)
1. **Context providers run for almost every non-inventory request.** The registry invokes all tagged context providers. Workspace turns can trigger Memory database reads, lexical Knowledge retrieval (querying up to 250 candidate chunks and scoring them), Application Capability/navigation generation plus an organization query, and the form catalog. Greetings and simple conversational messages do not need all of these. Introduce a request-aware context policy; do not skip Knowledge for genuine document questions or bypass workspace/memory authorization.
2. **All tagged tool providers are asked for definitions before tool intent filtering.** The registry walks the full provider list and calls each provider's `definitions()`, then ranks/caps the returned catalog. This can create avoidable database/permission-query work. Add an optional provider capability/intent declaration and invoke only matching providers plus mandatory core providers. Keep authorization checks inside each provider and revalidate the selected provider before preview; do not cache permission decisions across requests.
3. **No final Ollama performance telemetry is recorded.** The runtime currently parses response text/tool calls but ignores Ollama's terminal usage metrics: total/load duration, prompt token count/evaluation duration, cached prompt token count, output token count and generation duration. Capture these as privacy-safe numeric metrics and calculate prompt-eval and generation tokens/second. This is the first change recommended because it identifies whether time is spent loading, prefill, or token generation.
4. **Tool loops can require multiple full inference passes.** A tool call is followed by another model pass with the collected result in the conversation. Keep deterministic fast paths for common, well-defined read questions, and improve provider outputs so one tool can answer a well-scoped query; do not combine dependent writes or skip explicit approval.
5. **Tool schemas and context still contribute to prompt prefill.** Keep schemas minimal but precise, retain only request-relevant definitions, reduce history/context by intent, and avoid unnecessary context-window increases. Lower output limits only for response classes with a tested completeness bound.
6. **Hardware/model fit remains unverified.** Run `ollama ps` during inference and record processor split, context allocation and whether the model is already loaded. A/B test the current 4B model against a smaller model on the same Persian prompts, tool-selection cases and factual tasks before changing the default. Do not assume the Intel integrated GPU accelerates inference; use observed Ollama processor data.
7. **Concurrency needs a deliberate local policy.** Ollama's parallel requests consume additional context/memory and may queue on constrained hardware. Benchmark one in-flight model request first; do not raise parallelism merely because the application request limit is high.

### Recommended implementation order
- P0: add terminal Ollama metrics and stage timing, without logging prompts, user content, audio, arguments or business data.
- P1: add intent-aware context-provider selection, with dedicated tests for greetings, workspace data queries, memory questions and knowledge/document requests.
- P1: add intent-aware tool-provider discovery to avoid calling irrelevant providers; preserve permission revalidation and ambiguity rejection.
- P2: expand direct deterministic read paths only for high-frequency, exact, read-only requests that already have a safe authorized provider result.
- P2: benchmark model sizes, keep-alive and local concurrency on the owner's hardware; make any default change only from measured quality/latency results.
- P3: inspect actual browser first-token rendering and WAMP/Apache buffering only if server-side first-token metrics are fast but the UI still appears delayed.

### Evidence and status
- No performance benchmark was available in this session; no speedup is claimed.
- Latest CI associated with inspected HEAD `57287f34435244324d760b7a78fb56d7f2ad1730`: `security-audit` succeeded; `tests` was pending with no job allocated at inspection time; `operations-mysql` was in progress.
- No application source was modified by this audit.
- Next step: implement P0 telemetry, then P1 provider/context short-circuiting on this feature branch and compare timings using identical WAMP requests.
- No PR or merge was created. `main` and `development` remain untouched.


### Concurrent development update observed after this audit
- At the initial ref check, `development` was `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`. Before the audit handoff, it advanced to `00c345cc2ed8f91b665e0c5b18b85080782c2629` through two commits: `891fc3d` (progressive workspace task forms) and `00c345c` (assistant Live Voice/test formatting).
- Those two commits touch progressive form UI/styles and frontend test contracts; they do not overlap the AI runtime/orchestration files inspected in this performance audit.
- The feature branch remains based on `bf6b51e` and is now 55 commits ahead / 2 commits behind current `development`. It is therefore diverged. No merge, rebase, cherry-pick or sync was performed. Resolve this divergence only under a separate explicit instruction.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`.


## Intent-aware context provider routing — 2027-01-01

- Added \`IntentAwareAiContextProvider\` as an opt-in contract; legacy context providers remain enabled by default unless they explicitly opt into intent selection.
- \`ApplicationCapabilityContextProvider\` now runs only for capability, page-map, navigation and menu questions.
- \`KnowledgeContextProvider\` now runs only for document, attachment, file, PDF, spreadsheet and knowledge retrieval questions in Workspace scope.
- \`MemoryContextProvider\` now runs only when the user explicitly asks to recall or save memory/past information.
- \`FormCatalogContextProvider\` now runs only for Workspace form/draft/template requests or explicit write-intent turns.
- Registry logs aggregate provider/selected/skipped counts and does not log the request text.
- Added a registry test proving an unrelated greeting skips an intent-aware memory provider, while a memory recall query selects it.
- Earlier security audit for commit \`57287f3\` succeeded. New source changes will trigger fresh security and quality workflows after this commit.


## Deterministic quick replies for low-risk conversation — 2027-01-01

- Added `AiQuickResponseMatcher` for exact, short, low-risk conversational inputs only: greetings, time-of-day greetings, thanks, farewells, a simple wellbeing question and assistant identity.
- The matcher runs at the beginning of Orchestrator, before history queries, context providers, tool catalogue discovery, prompt composition or model inference. A match streams one concise answer and ends the turn.
- Operational questions, mixed greetings plus requests, capability questions, yes/no/acknowledgement replies and approval-like phrases (including «بله»، «باشه»، «اوکی»، «انجام بده») deliberately do not match. They continue through the existing permission-aware flow; no business action can be triggered by the quick-response path.
- Added unit tests for accepted exact utterances and non-matching operational/approval-like phrases; added an API feature test proving an exact «سلام» response does not invoke the runtime, context provider or tool provider.
- Existing Ollama terminal metrics and intent-aware context-provider selection were already present at starting HEAD `f6c5cffcedabec39928e99f5330b74b59b54828e`; this change builds on them rather than duplicating them.
- Validation is pending on the new commit. This environment cannot run the owner's WAMP/PHP/Ollama stack; no local speedup or latency figure is claimed.
- Keep the existing tool permission revalidation, Workspace scoping, write previews and explicit approvals unchanged.
- No PR, merge, rebase or cherry-pick. Do not sync the branch with newer `development` without separate authorization.


### Follow-up validation snapshot — quick-reply implementation HEAD `a3dfc2a41e62f8eff1c30db37ddb53a0eb67a024`
- GitHub Actions `security-audit` run `53065711527`: completed successfully.
- GitHub Actions `tests` run `53065711545`: pending; the run had not allocated a job at the time of inspection.
- GitHub Actions `operations-mysql` run `53065711495`: in progress; job `164321133848` was initializing its containers. No test pass is claimed while these suites remain unfinished.
- The available PHP CLI in the assistant execution environment does not have `mbstring`; therefore local execution of the PHP matcher checks was not possible in that environment. This is not a project/WAMP test result.
- The branch currently remains based on the earlier development parent and is 61 commits ahead / 2 behind current `development` (`00c345cc2ed8f91b665e0c5b18b85080782c2629`). It is intentionally not synchronized because that requires a separate merge/rebase decision.
- Current `main`: `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- The new quick-reply unit and feature tests are committed but still await the current CI test result and an owner-side WAMP run.


## Silent predictive tool prefetch — 2027-01-01

- Added a debounced, background-only composer request after the user pauses typing. No progress text, spinner, percentage, toast or other prefetch UI is rendered.
- Client-side gates require a sufficiently long, multi-word text input; server-side intent matching skips greetings, generic text and inputs without a recognized tool domain.
- Added authenticated `POST /api/ai/v1/prefetch`. It does not create a conversation, invoke the LLM, run a tool preview or execute an operation.
- The prefetch endpoint prepares only the permission-filtered tool catalogue and short-lived provider mapping. It does not cache business records, Memory or Knowledge content.
- Cache entries expire after 12 seconds and are one-use. They are bound to the authenticated user, tenant, Workspace, conversation scope, optional existing conversation ID and SHA-256 of the exact trimmed message.
- On consumption, selected providers rebuild their current definitions. Expired, mismatched, revoked or malformed snapshots fall back to normal catalogue discovery; normal provider preview revalidation and all write approval gates remain unchanged.
- Added feature tests for no empty-conversation creation, exact-match reuse and mismatched-text rejection, plus a frontend contract test for silence/debounce/cancellation.
- Current branch HEAD at implementation start: `88d4defca1cce78709a9a1f865b702925d8de9ed`; `development` is `27969df32a1927b0be2df31f6de5fe28b8c8ad91` (62 ahead / 38 behind); `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No branch synchronization or merge is performed.
- Baseline CI on the parent is not green: the previous SQLite quality run reported 2,488 tests with 2 errors and 10 failures; the MySQL run reported 2,473 passed and 12 failures. Fresh CI is required; no pass is claimed yet.
- Owner-side WAMP and Ollama verification remain pending.


## Merge into development — 2027-01-01

- Explicit merge authorization was received. The feature branch `feature/lenya-assistant-recovery-experience` at `d4cca282d06b8f02348a8e2cd9120f198b2a13d1` is integrated into `development`; the merge commit is the current `development` HEAD.
- The merge preserves the 38 commits already present on development. Both branch histories are parents of the integration commit. The two sides had no overlapping changed file paths since merge base `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`; there were 35 feature-side added/modified paths and no deletions.
- `main` was not modified.
- CI on the feature source commit: security audit passed. SQLite quality suite failed (2,491 tests; 2 errors, 11 failures). The errors include a missing `Mockery` namespace import in `OllamaChatRuntimeTest` and a payroll contract test using an invalid effective date. Failures include AI tool-selection/context regressions, an inventory quantity-format expectation, one mismatched-prefetch regression assertion, one knowledge retrieval/citation scenario, plus payroll and branch-transfer test failures. These are recorded as unresolved; merge is not represented as test-clean.
- The MySQL workflow was still in progress at the last check and has no confirmed pass result.
- WAMP/PHP/Ollama runtime validation and real latency measurement remain pending.
- Next action: address AI-specific failures first (inventory intent matching, scoped capability/knowledge context, and prefetch token fallback), then rerun SQLite and MySQL CI on development. Preserve all progressive-form and sidebar changes already on development.
