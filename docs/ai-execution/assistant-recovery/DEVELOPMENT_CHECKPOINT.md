# Lenya Assistant Recovery & Floating UX — Development Checkpoint

**Updated:** 2026-12-31  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/lenya-assistant-recovery-experience`  
**Current HEAD before checkpoint update:** `69b0b422e0da9ac09f1bd46f53455a4b40446c58`  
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
