# LENYA AI — Master Orchestration State

**Updated (UTC): 2026-12-09T23:11:48.252Z**

## Mission snapshot

- Mission: `LENYA-AI-UNIFIED`
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Status: **IN PROGRESS**
- Active stage: **3 — Assistant 4 Frontend / UX / Voice**
- Active branch: `ai-200-assistant-4-ui-voice`
- Active branch HEAD: `984bed2ec32f86cc2f1756502980917d3d79ae71`
- Latest A4 feature commit: `bb69b5767e2c1adc84636ce63c60289a32e0ec90`
- Latest A4 workflow/test commit: `984bed2ec32f86cc2f1756502980917d3d79ae71`
- A4 source PR #80: open Draft, unmerged.
- A4 validation mirror PR #91: open Draft, validation-only, unmerged; branch `verify/assistant4-browser-qa-2026-12-09` points to the exact A4 HEAD.
- Final-so-far candidate PR #90: open, mergeable, unmerged; Candidate HEAD `014780e1dca1e22b006c68b8e072cab14e3fc508`.
- `development`: `a425389ce5b5b74296b17941b9c98b21623370e9`.
- `main`: `394252a6ce51542bc50d41fa0722941f31daacd2`; external movement observed, main untouched.nally 191 commits ahead of development and remains untouched.
- Overall formal progress: **73%** (weighted estimate); A4 stage remains **70%** until latest browser/axe + quality gates pass.ns **70%** because the new browser/axe suite has not executed.


## Latest recovery checkpoint — 2026-12-09T23:55:05.208Z

- Source A4 branch `ai-200-assistant-4-ui-voice` HEAD: `984bed2ec32f86cc2f1756502980917d3d79ae71`.
- Integrated verification branch `verify/assistant4-browser-candidate-2026-12-09` HEAD: `61895e1cf01584250f674b715777972612a16e04`.
- Current `development`: `a425389ce5b5b74296b17941b9c98b21623370e9`; current `main`: `394252a6ce51542bc50d41fa0722941f31daacd2` (main advanced externally and was not modified).
- Candidate PR #90 remains open/unmerged at `014780e1dca1e22b006c68b8e072cab14e3fc508`; A4 PR #80 remains draft/open at `984bed2ec32f86cc2f1756502980917d3d79ae71`; PR #91 remains validation-only and must not be merged.
- On prior exact candidate `eb1c550`, the full SQLite suite, receipt/workflow regressions and migration rollback/reapply passed. The static linter reported zero warnings/errors; Oxfmt identified only `resources/js/components/ai/assistant-chat.tsx`, now formatted.
- axe page and floating panel scans passed. The browser suite still failed because auto-scroll was measured after user interactions that could intentionally change scroll position. The assertion has been moved to the completion of the final SSE line before those interactions.
- ResizeObserver now observes the inner chat-content wrapper and follows appended stream content only while the user remains near the bottom. A stable non-submit Stop/send button prevents duplicate submission on Stop.
- Exact-head CI for `61895e1`: security audit passed; tests, MySQL 8.4 and Non-Moadian jobs are in progress. Do not promote/merge until their final check conclusions are green.
- Progress remains **73% overall / 70% Assistant 4**. Live ASR/TTS and Persian quality/device checks plus 1–200 active-user benchmarking remain unavailable in this hosted environment.

## Accepted stages and preserved deliverables

### Assistant 1 — accepted for code integration

Core chat/runtime, authenticated API, Private/Workspace scope, membership/permission checks, idempotency/replay, SSE, endpoint allowlisting, focused test suite and candidate validation are accepted for software integration. Live local Ollama/model and 1–200 active-user benchmarking remain separate hardware gates.

### Assistant 3 — accepted for module and real provider-to-chat E2E

Private/Workspace Memory, Knowledge ingestion/retrieval, Citation provenance, Navigation allowlist and expiry lifecycle are accepted. The real integration test is `KnowledgeLifecycleTest::test_real_workspace_knowledge_provider_flows_through_chat_citation_history_and_replay`; source ingestion, `KnowledgeContextProvider`, Core Chat/Gateway, Citation SSE, history and replay are real. Only model transport is replaced by a deterministic fake.

### Assistant 2 — preserved and validated in Candidate

Tool Registry, schema validation, Permission Guard, read-only tools, action lifecycle, snapshot approval, expiry, idempotency, Forms and service-backed actions remain in Candidate and passed dedicated Candidate validation. Final UI/API action and form round-trip remains part of final integration.

### Candidate PR #90 — exact HEAD `014780e1`

- SQLite full suite: **1,046 tests / 8,480 assertions / 13 skipped — PASS**.
- MySQL 8.4 full suite: **1,045 passed / 1 skipped / 7,992 assertions — PASS**.
- Migration rollback/reapply: PASS.
- Security audit: zero Composer advisories and zero npm vulnerabilities.
- A1/A2/A3/A4 dedicated validations, Payment/Vandar and Non-Moadian checks: PASS.
- Static analysis: no warnings/lint errors in 213 files; frontend tests: 211 passed / 0 failed; production build passed.
- Candidate remains open and unmerged. Candidate results are not a substitute for new A4 browser tests.

## Assistant 4 — current state

### Delivered on source branch

- Existing AI page, floating assistant shell, authenticated API client, Chat/History/SSE/retry/stop, citation/history normalization, Action preview, Forms, Memory/Knowledge client, explicit push-to-talk, cancellation and local voice adapter.
- Fixed the floating launcher’s `aria-controls` so it only references the panel while the panel exists.
- Added a Vite-served Inertia fixture mounting the actual `ai/index` page and `AssistantShell`.
- Added Playwright tests for RTL, desktop/mobile overflow, floating panel bounds, Chat streaming, inert citation rendering, Action preview/approval, Form draft save and preview, stopping an in-flight response, microphone permission denial, permission-release race, explicit recording/transcription without automatic message send, Escape/focus restoration, and axe WCAG 2.1 A/AA scans of the page and floating panel.
- Added `test:browser:assistant4` package script and browser QA workflow using pinned Playwright 1.65.2 and `@axe-core/playwright` 4.14.1.
- Integrated a browser job into `.github/workflows/assistant4-validation.yml`.

### Git commits

| Commit | Description |
|---|---|
| `bb69b5767e2c1adc84636ce63c60289a32e0ec90` | Browser fixture/tests, axe tests, package script, launcher ARIA fix, browser workflow |
| `f8e3be2dfcd61a61c8a656d39cb26cfd0ef5d2d6` | Add browser/axe QA job to Assistant 4 validation workflow |

### Validation truth

- Candidate A4 exact-head workflow at `014780e1` passed (voice tests, frontend contracts, formatter, PHP/TS checks and build).
- Previous A4 source HEAD `82d0ea805a25cef6abb6f98de76970a7e4bfd062` full SQLite run `48403098163` failed: **681 tests / 5,239 assertions / 5 errors / 15 failures / 13 skipped**. Errors/failures are the existing Project Accounting / Financial / Manufacturing / Operations test baseline and decimal representation expectations. The later exact Candidate full SQLite suite passed.
- **No GitHub Actions run is currently associated with the new A4 SHA `f8e3be2d`.** Therefore the new Playwright suite, axe scan, and latest exact-head A4 workflow are **NOT RUN / NOT VERIFIED**. They are not reported as passing.
- Live ASR/TTS services, Persian recognition quality/latency and actual target-device microphone checks remain unverified.

## Branch safety

- No merge, rebase, force-push, reset, deletion, or history rewrite was performed.
- All existing source, integration, verification and frozen branches remain preserved.
- PR #91 is an exact-head validation mirror only; do not merge it.
- PR #80 remains the canonical A4 source proposal.
- PR #90 remains the integrated Candidate; do not merge until A4 Stage 3 acceptance and final integration gates.
- `development` and `main` were not modified by this mission. `main` has external movement and must remain untouched.

## Blockers

1. A fresh exact-head GitHub Actions run for `f8e3be2d` is missing. All browser/axe and latest A4 quality results remain unverified.
2. Actual local ASR/TTS and target microphone/audio hardware are unavailable here.
3. No 1–200 active-user model/runtime benchmark has been run.
4. Final integration branch `ai-integration/final-unified` is not yet created; mission requires it only after Assistant 4 acceptance.

## Next action

Obtain an exact-head run for `f8e3be2dfcd61a61c8a656d39cb26cfd0ef5d2d6`. Review the browser job, axe violations, formatter, TypeScript and build outputs. Fix any defects on `ai-200-assistant-4-ui-voice` only. Do not raise progress until those runs are green. Then perform the real local ASR/TTS checks if the target service/device can be reached, accept Stage 3 only when justified, and create the final integration branch from the latest verified development head.
