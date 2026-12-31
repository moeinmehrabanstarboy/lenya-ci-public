# Lenya Assistant Recovery & Floating UX — Development Checkpoint

**Updated:** 2026-12-31  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/lenya-assistant-recovery-experience`  
**Base branch:** `development`  
**Base SHA:** `bf6b51ea873cbf3859a2901bdeb74a7865a67d75`  
**Implementation HEAD:** `7f5c05f24ebb026680cab2f6818bfb791eae5073`  
**Checkpoint-only commit:** `f0a82c08061afdc8504480072074fa09284a923d`

## Reported issue

Flame's floating chat returned the generic Persian `runtime_unavailable` message although a direct Ollama chat request and a PHP `LocalModelRuntime::stream()` smoke test both returned `READY`.

## Evidence and diagnosis

- The owner's direct model test used a simple prompt without tools.
- The Orchestrator sends the registered tool catalog with its first local-model request on each turn.
- `OllamaChatRuntime` previously mapped every non-404 HTTP response to `runtime_unavailable`, concealing an HTTP 400/413/422 request/schema rejection as a generic service outage.
- The exact HTTP response from the owner's WAMP machine has not been captured. Safe diagnostics record HTTP status, model label, message/tool counts and payload byte count only; prompt text, tool arguments and provider response bodies are not logged.
- If the initial tool-enabled request is rejected before any chunk is emitted, Orchestrator retries exactly once without tools. The fallback explicitly forbids claims of live/private data access, fabricated records, or completed/approved actions.

## Implemented

- [x] Differentiate HTTP 400/413/422 request rejections from connectivity and other server errors.
- [x] Log connection failures and HTTP status safely without recording prompt text, tool arguments, or response bodies.
- [x] Map HTTP 401/403 to a distinct runtime authentication failure.
- [x] Add a single no-tools fallback only before output or tool execution and only for a rejected request.
- [x] Keep approval gates and all existing tool execution rules unchanged; the fallback performs no operation.
- [x] Add PHP regression tests for HTTP rejection classification and safe Orchestrator/API fallback.
- [x] Redesign only the floating panel's welcome, status, quick-start and retry surfaces.
- [x] Keep the full-page assistant error presentation unchanged.
- [x] Add responsive glass styling, clear focus-visible states and reduced-motion support.
- [x] Add frontend contracts for retry UI, quick-start actions and valid JSX fragment grouping.

## Files changed

- `app/Ai/Core/Runtime/OllamaChatRuntime.php`
- `app/Ai/Core/Orchestration/Orchestrator.php`
- `app/Ai/Core/Gateway/ChatGateway.php`
- `tests/Unit/Ai/OllamaChatRuntimeTest.php`
- `tests/Feature/Ai/CoreChatApiTest.php`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`
- this checkpoint

## Test and CI status

- Regression tests are authored; no local test run was possible because this environment could not resolve `github.com` for a checkout.
- On implementation HEAD `7f5c05f`, GitHub Actions run `53050419200` (`security-audit`) completed successfully.
- GitHub Actions run `53050419188` (`tests`) was pending at last check.
- GitHub Actions run `53050419161` (`operations-mysql`) was in progress at last check.
- These are not yet complete CI sign-off; fetch the latest run status before claiming test completion.
- Owner's WAMP browser flow has not yet been re-tested.

## Remaining

1. Re-check the three GitHub Actions runs above and repair any concrete regression on this branch.
2. On the owner's WAMP browser, send a normal text prompt. Inspect `ai.runtime.http_failed`, `ai.runtime.request_rejected`, `ai.runtime.tools_disabled_for_turn` or `ai.runtime.connection_failed` if the request still fails.
3. Verify that general chat can answer after a tool-schema rejection, while tool-backed requests honestly report unavailable tools.
4. Verify text, voice-message and live-voice modes, responsive layout, keyboard focus and retry behavior.
5. Hand off for review. Do not merge without separate explicit authorization.

## Governance

- All work is confined to `feature/lenya-assistant-recovery-experience`.
- `main` was not modified.
- `development` was not modified after branch creation.
- No PR was opened and no branch was merged.
