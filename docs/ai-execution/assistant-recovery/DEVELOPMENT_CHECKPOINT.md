# Lenya Assistant Recovery & Floating UX — Development Checkpoint

**Updated:** 2026-12-31  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/lenya-assistant-recovery-experience`  
**Base branch:** `development`  
**Base SHA:** `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`  
**Latest implementation commit at checkpoint creation:** `e4d6c5016cc26adcf425d343055e82e7870578a2`

## Reported issue

Flame's floating chat returned the generic Persian `runtime_unavailable` message although a direct Ollama chat request and a PHP `LocalModelRuntime::stream()` smoke test both returned `READY`.

## Evidence and diagnosis

- The owner's direct model test used a simple prompt without tools.
- The Orchestrator sends the registered tool catalog with its first local-model request on each turn.
- `OllamaChatRuntime` previously mapped every non-404 HTTP response to `runtime_unavailable`, concealing an HTTP 400/413/422 request/schema rejection as a generic service outage.
- The precise HTTP status from the owner's WAMP machine has not yet been captured. Safe diagnostics now record only HTTP status, model label, message/tool counts and payload byte count; prompt text, tool arguments and provider response body are not logged.
- If the initial request is rejected before any chunk is emitted, Orchestrator retries exactly once without tools. The fallback is instructed never to claim live/private data access or completed actions. Tool-dependent requests must report that tools are unavailable rather than inventing results.

## Implemented

- [x] Identify HTTP 400/413/422 as `runtime_request_rejected`; keep 404 model errors and other network/server failures distinct.
- [x] Add privacy-safe runtime rejection telemetry.
- [x] Add a single no-tools fallback only before output or tool execution.
- [x] Preserve approval gates and all existing tool execution rules; fallback performs no operation.
- [x] Add regression tests for the runtime rejection classification and API/orchestrator fallback.
- [x] Redesign the floating panel's empty state, quick-start actions, status bar and retry card.
- [x] Add responsive styles, visible keyboard focus and reduced-motion handling.
- [x] Add frontend contract coverage for the retry and quick-start surface.

## Files changed

- `app/Ai/Core/Runtime/OllamaChatRuntime.php`
- `app/Ai/Core/Orchestration/Orchestrator.php`
- `app/Ai/Core/Gateway/ChatGateway.php`
- `tests/Unit/Ai/OllamaChatRuntimeTest.php`
- `tests/Feature/Ai/CoreChatApiTest.php`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

## Test and CI status

- New tests were authored, but have not yet been reported as passing.
- No local repository checkout is available in this run to execute PHP, Node, formatting or build commands locally.
- GitHub Actions on the latest branch HEAD is the next authoritative test signal.
- The owner's WAMP browser flow has not yet been re-tested.

## Next steps

1. Run targeted PHP runtime and core-chat tests, the frontend contract suite, formatting, type checking and build through GitHub Actions.
2. Inspect failures and correct them on this branch, then re-run checks on the final HEAD.
3. In the owner's WAMP browser, send a plain text prompt. If the tool catalog is rejected, inspect for `ai.runtime.request_rejected` and `ai.runtime.tools_disabled_for_turn`; generic conversation should still answer, while tool-backed claims/actions must be declined honestly.
4. Verify text, voice-message and live-voice modes, responsive layout, keyboard focus and retry behavior.
5. Hand off the branch for review. Do not merge without separate explicit authorization.

## Governance

- All work is confined to `feature/lenya-assistant-recovery-experience`.
- `main` was not modified.
- `development` was not modified after the branch was created.
- No PR was opened and no branch was merged.
