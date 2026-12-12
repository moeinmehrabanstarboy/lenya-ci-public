## Development integration update — 2026-12-12

This note describes the integrated `development` branch. The historical source-branch/PR details below remain unchanged and do not imply those branches were merged.

- Local-only production Runtime is enforced: the external API driver and its credentials/configuration were removed; unsupported drivers fail closed. Regression test verifies no outbound HTTP.
- Live Qwen3.5:4b inference and function-call tests passed in GitHub Actions run [48906986012](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906986012).
- The complete SQLite PHPUnit suite and migration rollback/reapply passed. The overall workflow has one remaining non-AI frontend contract failure in three Growth date/time pages; the AI-owned tests are not the failing assertion.
- Security Audit passed in run [48906986009](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906986009). Full MySQL 8.4 is blocked before test execution by a Growth migration's overlong index identifier.
- The 1,000-VU local mock harness passed; this proves generator/session isolation and cleanup only, not application capacity. Target WAMP and real staging capacity remain unverified.

---
# Assistant 1 — Core Runtime Status

**Status:** CORE, STATIC, SECURITY AND MYSQL 8.4 VALIDATION GREEN — FULL SQLITE BASELINE, LIVE MODEL AND LOAD TESTS STILL BLOCK FINAL ACCEPTANCE  
**Updated:** 2026-12-09  
**Branch:** `ai-200-assistant-1-core-runtime`  
**Latest code commit:** `9f8965b5660c720b5c176c189f885b344ba70d0f`  
**Last code/CI-validated HEAD:** `94e660f66de1ae6c94f634ff22310e8f1dd99450` (subsequent commits update STATUS/WORKLOG only)  
**Latest WORKLOG commit:** `b4ede545069c85ce7f9a9955cbdf2dfc643af770`  
**Pinned base:** `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`  
**Branch comparison at 2026-12-09 audit:** 240 commits ahead / 203 behind; diverged  
**Progress estimate:** 95% Core implementation readiness; 80% merge readiness. These are engineering estimates, not test results, production-readiness claims, or capacity certification.

## Delivered by Assistant 1

- Immutable shared contracts: `AiContextProvider`, `AiToolProvider`, and `AiVoiceProvider`.
- Core persistence for conversations/messages/UUID requests, request status, cancellation, idempotency and safe replay.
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

**56 test methods across 7 files:**
- Feature: `CoreChatApiTest` — 24
- Unit: `AiExtensionRegistryTest` — 7
- Unit: `PromptComposerTest` — 3
- Unit: `RuntimeConcurrencyGateTest` — 3
- Unit: `RuntimeEndpointPolicyTest` — 4
- Unit: `OllamaChatRuntimeTest` — 9
- Unit: `LocalModelRouterTest` — 6

The Bootstrap capability assertions were aligned with the actual extension-count contract. New tests cover incomplete Ollama streams, terminal payloads without a newline, local-replica round-robin, pre-output failover, no restart after partial output, multi-replica health, and rejection of public Runtime endpoints.

**Execution status on current branch HEAD `94e660f66de1ae6c94f634ff22310e8f1dd99450`:** Dedicated AI Core run `48089687255` passed all 56 focused methods: CoreChatApiTest 24, extension registry 7, prompt composer 3, concurrency gate 3, endpoint policy 4, Ollama runtime 9 and model router 6. The same run passed AI Core static/frontend checks. MySQL 8.4 full suite `48089687499` passed 966 tests, 1 skipped and 7,544 assertions; migration rollback/reapply passed. Security Audit `48089687375`, Non-Moadian review `48089687417`, Payment/Vandar `48089687453` and operations/MySQL validation passed. Full SQLite run `48089687242` remains red: 729 tests, 5 errors, 15 failures and 13 skipped; failures are in Project Accounting, Financial, Manufacturing and Operations, with no AI Core failure reported. These checks ran in GitHub Actions; no local WAMP, live Ollama or production-like load test was executed.

## Branch and CI verification

- Latest Core code commit: `9f8965b5660c720b5c176c189f885b344ba70d0f`; validation workflow commit: `6423d6e75dc24b1f91a93dafdbe32ff602180040`.
- Latest Worklog commit: `490279cda0bb44b1f6cf90511e2879309da45d25`.
- Current change set contains 57 paths and remains within Assistant 1 ownership: Core, shared AI contracts, AI bootstrap/config/routes, AI migration, focused tests, independent Core validation workflow and Assistant 1 documentation.
- No UI, Voice, Actions, Memory, Knowledge or Navigation implementation from another assistant branch was taken over.
- Direct push filters do not include this feature branch; PR event workflows run for PR #83. Security Audit intentionally skips Draft PRs.
- PR #83 is open, ready for review and unmerged. GitHub reports mergeable=true. Current-head Core tests/static `48089687255`, MySQL 8.4 full suite `48089687499`, Payment/Vandar `48089687453`, Non-Moadian review `48089687417`, and Security Audit `48089687375` passed. Full SQLite suite `48089687242` remains red only in Project Accounting, Financial, Manufacturing and Operations.
- Current `development` remains at `8132e62810546ea866bd04ae9f0a5273017fde23`; comparison is 240 ahead / 203 behind. `main` remains at `ec9e39e6d5ddc27091ce63eb21d246a198b039e1`. No merge, rebase or force-push was performed.

## Remaining acceptance gates

1. Coordinate the 5 Project Accounting errors and 15 Financial/Manufacturing/Operations failures with their owning branches; do not change those modules here.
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

Coordinate external SQLite failures and complete the combined four-assistant integration run. No merge or change to `development`/`main` without explicit user instruction.
