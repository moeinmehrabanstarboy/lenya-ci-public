# Assistant 1 — Core Runtime Status

**Status:** READY FOR DRAFT PR CI — NOT MERGE-READY  
**Updated:** 2026-12-08  
**Branch:** `ai-200-assistant-1-core-runtime`  
**Code HEAD:** `b0e7b7359d313d1138cb0458279d78225deb8a2c`  
**Latest WORKLOG commit:** `1a00d30a5486b833cb4ea344ed27724256a5953a`  
**Pinned base:** `08648a8bdb49b4ad0114a30cb33eb8ee81b7ac98`  
**Development HEAD observed:** `8132e62810546ea866bd04ae9f0a5273017fde23`  
**Branch comparison at checkpoint:** 186 commits ahead / 203 behind; diverged  
**Progress estimate:** 92% implementation readiness. This is not a test result, production-readiness claim, or capacity certification.

## Delivered by Assistant 1

- Immutable shared contracts: `AiContextProvider`, `AiToolProvider`, and `AiVoiceProvider`.
- Core persistence for conversations/messages/UUID requests, request status, cancellation, idempotency and safe replay.
- Session-authenticated API, CSRF-safe v1 error envelope, private-owner and active-Workspace membership isolation, request correlation and rate limiting.
- SSE Gateway with typed Runtime chunks, persisted responses, action previews, per-conversation lifecycle locks and a shared-cache capacity semaphore.
- Orchestrator and bounded Prompt/Context/history/tool payloads. Only registered `AiToolProvider::preview()` is called; Core does not approve or execute business writes.
- Replaceable local Runtime adapter, Ollama NDJSON streaming, terminal-stream validation, health/readiness and local/private endpoint allowlist with redirects disabled.
- Local Model Router with shared-cache round-robin across configured local Ollama replicas, readiness across the pool and failover only before the first output chunk. A partial response is never restarted on another replica.
- Optional Context/Tool/Voice provider discovery and optional Actions/Knowledge/Voice Route fragments; Core text chat remains functional when extensions are absent.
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
| Focused Core tests | 56 test methods authored; execution pending |
| Static analysis, security audit and GitHub Actions | Pending |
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

**Execution status:** These tests are authored and source-reviewed, not executed. No PHPUnit, Pint, PHPStan, MySQL, SQLite or frontend command has been run from this GitHub-only environment.

## Branch and CI verification

- Latest code commit: `b0e7b7359d313d1138cb0458279d78225deb8a2c`.
- Latest Worklog commit: `1a00d30a5486b833cb4ea344ed27724256a5953a`.
- Current change set contains 55 paths and remains within Assistant 1 ownership: Core, shared AI contracts, AI bootstrap/config/routes, AI migration, focused tests and Assistant 1 documentation.
- No UI, Voice, Actions, Memory, Knowledge or Navigation implementation from another assistant branch was taken over.
- Dedicated branch push is not included in the repository's current `tests.yml` or `security-audit.yml` push filters; combined status checks were empty for the previous code head.
- A Draft PR to `development` is the next validation step. The PR workflow should run the SQLite quality suite and MySQL 8.4 suite; Security Audit is configured to skip Draft PRs and must run after the review state changes.
- Current `development` was observed at `8132e62810546ea866bd04ae9f0a5273017fde23`; comparison is 186 ahead / 203 behind. No merge, rebase or force-push was performed.

## Remaining acceptance gates

1. Open a Draft PR targeting `development` solely to activate CI; do not merge it.
2. Run and fix the complete SQLite test/quality workflow and MySQL 8.4 migration/full-suite workflow.
3. Run Security Audit and any required PHP formatting/static analysis on the exact candidate head.
4. Review PR mergeability and resolve any integration conflicts only on the dedicated feature branch or a separately approved integration branch. Do not modify `development` or `main` directly.
5. Validate the shared lock-capable Cache, PHP-FPM, proxy, worker and Runtime topology in a production-like environment.
6. Select a model, version, quantization and hardware only after license and Persian quality/latency benchmarking.
7. Execute staged 1–200 active-user load tests and record TTFT, P50/P95/P99, tokens/sec, failures, CPU/RAM/VRAM, DB/FPM saturation and lock behavior.
8. Complete cross-assistant contract checks and the final privacy/security audit.

## Branch safety

Only `ai-200-assistant-1-core-runtime` has been modified by Assistant 1. `development`, `main` and all other assistant branches remain untouched. No pull request has been merged. Do not mark this branch READY_TO_MERGE until the exact candidate head has passed the required CI, security and integration QA gates.

## NEXT_ACTION

Create a Draft PR from `ai-200-assistant-1-core-runtime` to `development` with an explicit no-merge validation scope. Inspect the new PR checks and fix any failures before progressing to Security Audit and the final capacity/production gates.
