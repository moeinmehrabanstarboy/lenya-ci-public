# Assistant 1 — Core Runtime Status

**Status:** IN_PROGRESS — Core implementation substantially complete; verification and capacity certification pending  
**Updated:** 2026-12-07  
**Branch:** `ai-200-assistant-1-core-runtime`  
**Latest code/documentation parent:** `e64b6c1c97c418e9ebab60ecac3f7ec7adecbb7d`  
**Pinned base:** `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Current development HEAD (read-only):** `8132e62810546ea866bd04ae9f0a5273017fde23`  
**Progress estimate:** 84% (implementation estimate only; not a test or capacity result)

## Completed

- Preserved the immutable shared contracts: `AiContextProvider`, `AiToolProvider`, and `AiVoiceProvider`.
- Added Core conversation/message/request persistence, UUID idempotency, ownership and Workspace membership scoping.
- Added Session-authenticated API routes, CSRF/session-safe v1 error envelopes, request correlation IDs and per-user/global rate limits.
- Added SSE Gateway, typed Runtime chunks, Orchestrator, request status/recovery/cancellation, safe replay, and conversation lifecycle locks.
- Added bounded Prompt/Context/history, local Ollama streaming, model readiness, private-network-only endpoint policy, disabled redirects and fail-closed behavior.
- Added optional extension discovery and read-only registered-tool preview via `AiToolProvider::preview`; no business writes or Actions-owned API routes are implemented in Core.
- Added a shared-cache semaphore defaulted to 200 active Runtime slots and per-Conversation serialization.
- Added operational logging with no prompt/message-body logging, plus API/runtime/benchmark/load-test documentation.

## Focused tests authored

36 test methods in 5 test files: 19 Feature and 17 Unit.
- Feature: `CoreChatApiTest` — auth/error envelope, bootstrap/readiness, idempotency/SSE, private and Workspace isolation, cancellation/expiry, action-preview replay, capacity limits and validation.
- Unit: extension registry/tool safety, Prompt budgets, concurrency locks and Runtime endpoint policy.

## Verification status

- PHP syntax/lint, PHPUnit, Pint, static analysis and runtime integration have **not** been executed in this session; the connected GitHub access did not provide an executable project checkout.
- No GitHub Actions run is associated with this branch's current push; the branch is not included in the repository's push trigger. No PR was opened because final comprehensive QA is deferred to the four-assistant phase.
- Static source checks were performed on changed Core and test files, but are not a replacement for executing the test suite.
- The 200-slot semaphore and its focused test are implemented; actual capacity for 200 active users is **not certified**. No approved model/hardware benchmark or load test has been executed.

## Remaining

1. Execute PHP lint, focused PHPUnit, full PHPUnit, Pint and security/static analysis in the project environment.
2. Select/configure and validate the approved local model and shared lock-capable cache backend.
3. Run staged load tests through 200 users; record P50/P95/P99, TTFT, tokens/sec, failure rate and CPU/RAM/VRAM/DB/FPM saturation.
4. Complete cross-assistant provider/route integration and final security audit; only then determine PR/merge readiness.

## Branch safety

Only `ai-200-assistant-1-core-runtime` has been written by Assistant 1. `development`, `main` and every other branch remain unchanged by this work. The branch is behind the moving `development` branch; do not infer merge readiness from implementation progress.
