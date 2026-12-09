# Assistant 1 — Core Runtime Status

**Status:** CORE FOCUSED SQLITE, STATIC, SECURITY, NON-MOADIAN AND PAYMENT VALIDATION GREEN — FULL BRANCH SQLITE HAS OUT-OF-SCOPE FAILURES; MYSQL 8.4 GREEN; LIVE MODEL AND LOAD TESTS PENDING  
**Updated:** 2026-12-09  
**Branch:** `ai-200-assistant-1-core-runtime`  
**Latest code commit:** `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`  
**Last code/CI-validated HEAD:** `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96` (Core-focused SQLite, static/frontend, Security, Non-Moadian and Payment workflows passed; full branch SQLite and MySQL are tracked separately)  
**Latest WORKLOG:** updated through the current documentation checkpoint; verify the current branch HEAD on Resume.  
**Pinned base:** `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`  
**Branch comparison at 2026-12-09 audit:** 240 commits ahead / 203 behind; diverged  
**Progress estimate:** 95% Core implementation readiness; 80% merge readiness. These are engineering estimates, not test results, production-readiness claims, or capacity certification.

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

- Latest Core code commit and Core CI target: `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96`.
- Current branch HEAD is a later documentation checkpoint; the current branch HEAD is authoritative for latest STATUS/WORKLOG content.
- Current change set contains 57 paths and remains within Assistant 1 ownership: Core, shared AI contracts, AI bootstrap/config/routes, AI migration, focused tests, independent Core validation workflow and Assistant 1 documentation.
- No UI, Voice, Actions, Memory, Knowledge or Navigation implementation from another assistant branch was taken over.
- Direct push filters do not include this feature branch; PR event workflows run for PR #83. Security Audit intentionally skips Draft PRs.
- PR #83 is open, ready for review and unmerged. Current A1 branch code HEAD `13734e88a31c3d5f8e792ccabfcb577ac6b1ed96` passed focused Core tests/static (run `48421211296`), MySQL 8.4 full suite (run `48421211258`, job `148722841462`: 967 passed, 1 skipped, 7,549 assertions), Security Audit (`48421211225`), Non-Moadian review (`48421211155`) and Payment/Vandar (`48421211350`). Full branch SQLite suite (`48421211244`) remains red only in Project Accounting, Financial, Manufacturing and Operations: 5 errors, 15 failures, 13 skipped. No Core failure remains.
- Current `development` remains at `8132e62810546ea866bd04ae9f0a5273017fde23`; comparison was 240 ahead / 203 behind at the audit. `main` remains at `3e94414c49caefcf777af38e15e54ad2e9843e0a`. No merge, rebase or force-push was performed.

## Remaining acceptance gates

1. Coordinate the 5 Project Accounting errors and 15 Financial/Manufacturing/Operations failures with their owning branches; do not change those modules here. Re-run the full SQLite suite on the integrated candidate after propagating the Core patch.
2. Re-run the full SQLite suite after those owners fix their failures; retain the green AI Core, MySQL, Static and Security checks.
3. Complete a combined integration run after Assistant 2/3/4 PRs are integrated into an approved candidate.
4. Select and benchmark the production Ollama model only with the actual target hardware, shared cache and runtime environment; run staged 1–200 active-user load tests.
5. Reconcile this branch against current development only on the dedicated Integration branch; keep this source branch and main unchanged.
5. Validate the shared lock-capable Cache, PHP-FPM, proxy, worker and Runtime topology in a production-like environment.
6. Select a model, version, quantization and hardware only after license and Persian quality/latency benchmarking.
7. Execute staged 1–200 active-user load tests and record TTFT, P50/P95/P99, tokens/sec, failures, CPU/RAM/VRAM, DB/FPM saturation and lock behavior.
8. Complete cross-assistant contract checks and the final privacy/security audit.

## Branch safety

Only `ai-200-assistant-1-core-runtime` has been modified by Assistant 1. `development`, `main` and all other assistant branches remain untouched. No pull request has been merged. Do not mark this branch READY_TO_MERGE until the exact candidate head has passed the required CI, security and integration QA gates.

## NEXT_ACTION

Validate the A1 Workspace authorization patch on the integrated candidate PR #90 at `da535bdbcd542d210310936c010d8cad00784dd5`. Exact-head full SQLite, MySQL 8.4, security, static/build, A2/A3/A4 dedicated tests are currently running. If those pass, formally accept Assistant 1 code implementation and keep real Ollama/model hardware and 1–200-user benchmark as separate production-operational blockers. Do not edit Project/Financial/Manufacturing/Operations from A1 ownership; do not merge to `development` or change `main`.
