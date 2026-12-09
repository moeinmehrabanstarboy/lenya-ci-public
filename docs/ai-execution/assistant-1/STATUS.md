# Assistant 1 — Core Runtime Status

**Status:** CORE CODE ACCEPTANCE COMPLETE ON INTEGRATION CANDIDATE — FULL SQLITE/MYSQL, STATIC, SECURITY AND ASSISTANT VALIDATIONS GREEN; TARGET HARDWARE MODEL/LOAD GATES BLOCKED  
**Updated:** 2026-12-09  
**Branch:** `ai-200-assistant-1-core-runtime`  
**Latest code commit:** `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`  
**Last code/CI-validated HEAD:** `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96` (Core-focused SQLite, static/frontend, Security, Non-Moadian and Payment workflows passed; full branch SQLite and MySQL are tracked separately)  
**Latest WORKLOG:** updated through the current documentation checkpoint; verify the current branch HEAD on Resume.  
**Pinned base:** `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`  
**Branch comparison at 2026-12-09 audit:** 240 commits ahead / 203 behind; diverged  
**Progress estimate:** 100% Core code implementation and CI acceptance on the integration candidate. The Assistant 1 source PR remains unmerged; promotion is through final Integration PR #90 after remaining stages. Live model/hardware, production topology and 1–200-user capacity are NOT ACCEPTED.

## Delivered by Assistant 1

- Immutable shared contracts: `AiContextProvider`, `AiToolProvider`, and `AiVoiceProvider`.
- Core persistence for conversations/messages/UUID requests, request status, cancellation, idempotency and safe replay; Workspace authorization also enforces Tenant membership, active Workspace membership, `workspace.view` and non-archived state.
- Session-authenticated API, CSRF-safe v1 error envelope, private-owner and active-Workspace membership isolation, request correlation and rate limiting.
- SSE Gateway with typed Runtime chunks, persisted responses, action previews, per-conversation lifecycle locks and a shared-cache capacity semaphore.
- Orchestrator and bounded Prompt/Context/history/tool payloads. Only registered `AiToolProvider::preview()` is called; Core does not approve or execute business writes.
- Replaceable local Runtime adapter, Ollama NDJSON streaming, terminal-stream validation, health/readiness and local/private endpoint allowlist with redirects disabled.
- Local Model Router with shared-cache round-robin across configured local Ollama replicas, readiness across the pool and failover only before the first output chunk. A partial response is never restarted on another replica.
- Optional Context/Tool/Voice provider discovery and optional Actions/Knowledge/Voice Route fragments; Core text chat remains functional when extensions are absent.
- Automatic Workspace RAG query propagation, normalized Citation SSE events, durable citation metadata, History/replay support and server-side provenance filtering; Private conversations remain isolated from Workspace RAG.
- Operational docs for API, Runtime, configuration, local model setup and staged load testing.

## Deliverables

| Deliverable | Current state |
|---|---|
| Core bootstrap and Conversation CRUD | Implemented |
| Message persistence and SSE Streaming | Implemented |
| Private / Workspace server authorization | Implemented; focused isolation tests authored |
| Gateway, Orchestrator and Prompt/Context composer | Implemented |
| Local Runtime adapter and Model Router | Implemented; no production model selected |
| Idempotency, status recovery and cancellation | Implemented |
| Concurrency gate, shared locks and rate limits | Implemented; shared production Cache not validated |
| Optional Extension and Route loader | Implemented |
| Redacted logs and request correlation | Implemented |
| Runtime unavailable / optional-module failure behavior | Implemented |
| API and deployment documentation | Implemented |
| Focused Core tests | 56 methods authored; dedicated AI Core SQLite regression workflow passed |
| Static analysis, security audit and GitHub Actions | Dedicated static/frontend workflow passed; Pint passed on 48 files; Security Audit passed with 0 Composer advisories and 0 npm vulnerabilities; full SQLite suite remains red outside AI Core |
| Real model benchmark and 200-active-user load test | Pending |
| Current-development reconciliation and final four-assistant contract QA | Pending |

## Focused tests authored

**57 test methods across 7 files:**
- Feature: `CoreChatApiTest` — 25
- Unit: `AiExtensionRegistryTest` — 7
- Unit: `PromptComposerTest` — 3
- Unit: `RuntimeConcurrencyGateTest` — 3
- Unit: `RuntimeEndpointPolicyTest` — 4
- Unit: `OllamaChatRuntimeTest` — 9
- Unit: `LocalModelRouterTest` — 6

The Bootstrap capability assertions were aligned with the actual extension-count contract. New tests cover incomplete Ollama streams, terminal payloads without a newline, local-replica round-robin, pre-output failover, no restart after partial output, multi-replica health, and rejection of public Runtime endpoints.

**Execution status on current code HEAD `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`:** Dedicated AI Core run `48421211296` passed **57 focused methods / 432 assertions**: CoreChatApiTest 25 / 139 assertions, extension registry 7 /20, prompt composer 3 /10, concurrency gate 3 /208, endpoint policy 4 /14, Ollama runtime 9 /17 and model router 6 /24. The run's AI Core static/frontend job passed. Security Audit `48421211225`, Non-Moadian SQLite suites and migration rollback/reapply `48421211155`, Payment/Vandar `48421211350` and Assistant 2 validation `48421211258` passed. Full branch SQLite run `48421211244` reports 730 tests, 5 errors, 15 failures and 13 skipped, all remaining errors/failures in Project Accounting, Financial, Manufacturing and Operations; no Core failure remains after the test-cascade correction in `13734e8`. MySQL 8.4 full Laravel suite passed in Assistant 2 validation workflow `48421211258` on the same exact A1 code HEAD: 967 passed, 1 skipped, 7,549 assertions; all migrations and rollback/reapply passed. The separate `operations-mysql` run `48421211262` was cancelled, but a second complete MySQL 8.4 job succeeded. These checks are GitHub Actions evidence, not local WAMP/live model/load tests.

**Previous candidate evidence:** PR #90 exact head `678d48542995dce2856f31f2f4b577e1d5afd179` had a green full SQLite suite (1,043 tests /8,460 assertions /13 skipped) and full MySQL 8.4 suite (1,042 passed /1 skipped /7,972 assertions). It predates the new A1 authorization patch; revalidate the final candidate after propagating the change.

**New Workspace access regression:** `ConversationAccess` now requires active Tenant membership, active Workspace membership, `workspace.view`, and non-archived Workspace. Core test validates allowed custom viewer, denied role without Workspace view permission, and database cascade when Tenant membership is removed. Initial test assumed an orphan Workspace pivot would remain; GitHub Actions showed the FK cascade removes it, so the assertion was corrected in `13734e8`.

## Branch and CI verification

- Latest Core code commit: `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`; latest A1 documentation HEAD is updated in this checkpoint.
- A1 source PR #83 remains open and unmerged; GitHub reports mergeable=true. No direct merge into development is intended before final four-assistant integration.
- Candidate PR #90 full SQLite suite `48422121898`, job `148725910337`: **1,044 tests, 8,465 assertions, 13 skipped — PASS**.
- Candidate PR #90 MySQL 8.4 suite `48422108987`, job `148725860789`: **1,043 passed, 1 skipped, 7,977 assertions — PASS**; migrations and rollback/reapply passed.
- Candidate full workflow also passed SQLite purchase-receipt integrity, workflow regression, migrations rollback/reapply, static quality, OpenAPI lint, frontend contract tests, Vite build and separate loyalty regression.
- Candidate A1 Core validation `48422121892`: CoreChatApiTest 25 /147 assertions; Unit tests 32 /299 assertions; Core static/frontend checks PASS.
- Candidate Security Audit `48422121914`, Non-Moadian SQLite+migrations `48422121864`, Payment/Vandar `48422122020`, Assistant3 Memory/RAG `48422121885`, Assistant4 UI/Voice `48422122152` all PASS. Assistant2 dedicated quality/security/payment steps passed; its redundant MySQL subjob was still running when this status was written, but candidate full MySQL already passed.
- Candidate exact HEAD: `da535bdbcd542d210310936c010d8cad00784dd5`; PR #90 remains open, mergeable and unmerged.
- A1 source branch wide SQLite workflow earlier reported 5 errors/15 failures in Projects, Financial, Manufacturing and Operations, outside A1 scope. These failures do not remain in the fully integrated Candidate: complete Candidate SQLite suite is green.
- No local WAMP, live Ollama target service, real ASR/TTS engine or 1–200-user capacity benchmark was run. Cloud CI must not be presented as local/hardware proof.
- `development` remains `8132e62810546ea866bd04ae9f0a5273017fde23`. No merge/rebase/force-push performed by Assistant 1.
- `main` advanced externally from `3e94414c49caefcf777af38e15e54ad2e9843e0a` to `29c04b6812e835c779dab25c741801f5c885afb4` (21 fast-forward commits, 2026-12-09; latest includes Persian calendar/i18n and UI formatting work). No Assistant 1 operation targeted `main`; it was not reverted or altered by this mission.


## Remaining acceptance gates

1. Live Ollama health/generation smoke with the selected target model is pending on the owner's real local/target host; this environment cannot access that local service.
2. Validate shared lock-capable Cache, PHP-FPM, proxy, workers, Runtime topology and model replicas in a production-like environment.
3. Benchmark staged 1–200 active users and record TTFT, P50/P95/P99, tokens/sec, failures, CPU/RAM/VRAM, DB/FPM saturation, cache locks and model queue behavior.
4. Production model/license/quantization selection requires Persian quality, latency and resource testing on target hardware.
5. The final cross-assistant Integration PR must still pass complete scenarios for A2 tools/actions/forms, A3 Memory/RAG, A4 UI/Voice, citation replay and isolation.
6. Actual ASR/TTS service benchmarks, Persian recognition/synthesis quality, microphone permission and browser/device accessibility runs are outstanding.
7. Only final Integration PR #90 may promote the approved unified result to `development`; preserve source branches/PRs. No change to `main`.


## Branch safety

Only `ai-200-assistant-1-core-runtime` has been modified by Assistant 1. `development`, `main` and all other assistant branches remain untouched. No pull request has been merged. Do not mark this branch READY_TO_MERGE until the exact candidate head has passed the required CI, security and integration QA gates.

## NEXT_ACTION

Assistant 1 code implementation is accepted at 100% on Candidate PR #90 head `da535bdbcd542d210310936c010d8cad00784dd5`: full SQLite/MySQL 8.4, migrations, Core-focused tests, static/frontend, Security, payment, Non-Moadian, A3 and A4 validation passed. Continue Stage 2 / Assistant 3 Memory/RAG on `ai-200-assistant-3-memory-rag` after reading its STATUS/WORKLOG and verifying its live branch/PR refs. Keep Ollama target-hardware smoke and 1–200-user benchmark separately BLOCKED; do not claim production-ready. No merge to development or change to main.
