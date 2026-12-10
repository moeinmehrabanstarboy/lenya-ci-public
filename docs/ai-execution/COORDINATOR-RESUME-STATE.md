# Coordinator AI Integration — Resume Checkpoint

**Date:** 2026-12-10  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Active branch:** `coordinator/ai-integration-final-2026-12-10`  
**Integration target:** `development`  
**Release branch:** `main` (must remain untouched)

## Authorization and branch policy
The project owner explicitly authorized the coordinator to continue work on coordinator-owned branches. This branch is the sole active coordinator AI integration branch for this task. Existing `ai-*`, `verify/*`, and `security/*` refs remain frozen and preserved. The owner has now explicitly requested final integration into `development`; that does not authorize changes to `main`, and the integration must pass the gates below before merging.

## Current live repository state (2026-12-10)
- Coordinator head before this checkpoint: `98110d82370c1fa79064843d2daf87f6b88ab983`.
- `development` head observed: `c1c85b59cce3e2b320b32216f29637b7051c577a`.
- `main` head observed: `e8a458e96ed9d49595469aaa0a87c5961a044729`; do not modify it.
- PR #102 is now marked Ready for Review (not merged), base `development`, head `98110d82370c1fa79064843d2daf87f6b88ab983`, 471 commits ahead / 0 behind, 175 changed files, 22,138 additions / 39 deletions. This is a large integration and must not be merged on a green check alone.
- Existing PRs #80, #81, #83, #84, #90, #91 and #101 remain open/preserved. All source/verification branches remain preserved.

## Four-assistant requirements extracted
The controlling contract is `docs/ai-execution/INTEGRATION-CONTRACTS-v1.md`. It defines Local-first/self-hosted Persian AI; Laravel is the authority for identity, Tenant, Workspace, membership and permissions; model/browser-supplied identity and authority are untrusted; no arbitrary SQL/Shell/URL/DB access; writes require Preview → Approval bound to a snapshot/hash → Execute with idempotency; Private conversations/memory are isolated from Workspace context; AI failure must not break ordinary Lenya workflows.

### Assistant 1 — Core / Chat / Runtime
Required: authenticated conversation bootstrap/CRUD; Private and Workspace scopes; durable messages and request status; client request idempotency/replay; SSE lifecycle; cancellation, concurrency and rate controls; injectable local runtime/Ollama adapter with health/readiness and fail-closed endpoint policy; optional extension/route discovery; safe logging/correlation; graceful operation without optional modules; API and runtime documentation.
Source evidence: `assistant-1/START-HERE.md`, `CORE-API-CONTRACT.md`, `STATUS.md`. Status claims 95% Core implementation readiness, not final acceptance. The Core API contract documents server-resolved context and excludes authority-bearing user/tenant/workspace IDs from request input.

### Assistant 2 — Tools / Actions / Forms
Required: versioned bounded Tool Registry; validated schemas and fail-closed unknown tools; read-only previews; persisted Action lifecycle; approval bound to authenticated user/workspace/action/snapshot/hash/expiry; authorization recheck; idempotent/concurrency-safe execution; encrypted form drafts, partial validation, update and server-side preview; real service-layer tool adapters and audit trail.
Source evidence: `assistant-2/START-HERE.md`, `TOOL-REGISTRY-v1.md`, `FORM-REGISTRY-v1.md`, `STATUS.md`. Status claims 82% module readiness and 70% integration readiness; real UI/Core round-trip and full suite remain pending.

### Assistant 3 — Memory / Knowledge / RAG / Navigation
Required: Private memory by authenticated owner independent of active Workspace; Workspace memory by active membership and permission; explicit consent, sensitivity, expiry and encrypted storage; private document ingestion with strict format/size/encoding limits; scoped retrieval and lifecycle cleanup; untrusted-source labeling and citation provenance; allowlisted same-origin navigation with server authorization.
Source evidence: `assistant-3/START-HERE.md`, `API-AND-SECURITY.md`, `STATUS.md`. Status claims 94% module readiness and 60% integration readiness; live Knowledge Provider → Core Chat → Citation → History/Replay E2E and final security QA remain pending.

### Assistant 4 — Frontend / UX / Voice
Required: Inertia AI page and floating panel; same-origin session/CSRF API client; chat/history/SSE/retry/stop; clear Private/Workspace scope; Action/Form preview and approval UI; Citation/Source rendering as inert text; allowlisted navigation; RTL/responsive/keyboard/focus/scroll; explicit push-to-talk with cancellation and no auto-submit; local ASR/TTS adapter with bounded upload, local/private endpoint allowlist, no redirects and no default audio retention.
Source evidence: `assistant-4/START-HERE.md`, `VOICE-AND-UI.md`, `STATUS.md`. Status claims 90% implementation readiness and 70% integration/final QA readiness; real browser/device/axe tests and actual Persian ASR/TTS quality tests remain pending.

## Capability-to-code audit — initial evidence
The candidate diff contains the expected modules and route fragments:
- Core: `app/Ai/Core/**`, `app/Http/Controllers/Ai/Core/**`, `app/Models/AiConversation.php`, `AiMessage.php`, `routes/ai/core.php`, `config/ai.php`.
- Actions/Forms: `app/Ai/Actions/**`, `app/Ai/Forms/**`, `app/Http/Controllers/Ai/Actions/**`, `routes/ai/actions.php`.
- Memory/Knowledge: `app/Ai/Memory/**`, `app/Ai/Knowledge/**`, `app/Http/Controllers/Ai/Knowledge/**`, `routes/ai/knowledge.php`.
- UI/Voice: `resources/js/components/ai/**`, `resources/js/hooks/ai/**`, `resources/js/lib/ai/**`, `resources/js/pages/ai/**`, `app/Ai/Voice/**`, `routes/ai/ui.php`, `routes/ai/voice.php`.
This establishes presence, not correctness of every acceptance criterion. Detailed source review and cross-module live E2E remain open.

## Exact-candidate CI evidence
For coordinator head `98110d82370c1fa79064843d2daf87f6b88ab983`:
- `tests`: success; all 19 steps completed including full SQLite suite, migrations rollback/reapply, static checks, OpenAPI lint, frontend contract tests and frontend build.
- `operations-mysql`: success; MySQL 8.4 full suite: 1,045 passed, 1 skipped, 7,992 assertions; migration rollback/reapply passed.
- `assistant1-core-validation`: success.
- `assistant3-memory-rag`: success.
- `assistant4-validation`: success.
- `assistant1-non-moadian-review`: success.
- `payment-gateway`: success.
- `security-audit`: skipped (not a pass).
- `assistant-2-validation`: cancelled (not a pass).
The run set did not automatically rerun after PR #102 was marked Ready; a new commit/push is needed to obtain fresh exact-head checks. Do not infer security or A2 validation from other jobs.

## Open engineering and acceptance gates
1. Full source-level review of authorization and tenancy in Core, Action preview/approve/execute, Memory/Knowledge CRUD/query, Voice endpoints and UI routes.
2. Run Security Audit on a non-Draft PR head and inspect its report; skipped is not success.
3. Re-run dedicated Assistant 2 validation and inspect why the previous job was cancelled.
4. Add/verify an unmocked browser-to-real-API Action/Form preview → approve → execute lifecycle test, including snapshot invalidation, idempotency and cross-workspace denial.
5. Add/verify real Knowledge Provider → Core Chat → Citation SSE → persisted History/replay test, including Private conversation exclusion.
6. Fix and rerun any full-suite SQLite regressions; preserve MySQL 8.4 evidence.
7. Run browser/axe/responsive/focus/scroll tests against the integrated app.
8. Benchmark actual Persian ASR/TTS provider/model on target hardware; adapter unit tests do not prove Persian quality or latency.
9. Run a realistic 1,000-concurrent-user test and report P95/P99, error rates and resource saturation. The contract's earlier 200-user capacity statement is not proof of 1,000-user capacity.
10. After all gates pass, merge reviewed PR #102 into `development` only; keep `main` untouched. Prepare the local delivery instructions after checking the exact resulting development SHA.

## Owner-controlled boundaries
- `main` remains untouched.
- Preserve all historical/source branches and PRs; no branch deletion, force-push, rename or rewrite.
- No merge until all required checks and security review are complete.
- Source branches remain frozen; all coordinator remediation stays on this authorized branch.

## Resume instruction
Fetch the live coordinator, development and main refs first. Continue from the open gates above; do not repeat already-green tests without a reason. Any code fix must be committed to this coordinator branch, followed by exact-head CI and a new checkpoint. Do not report 100% until every applicable gate has evidence.
