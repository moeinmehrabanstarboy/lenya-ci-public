# FAKI — Test Report

## Latest confirmed FAKI workflow evidence

### Dedicated push workflow — run 49152974949

The push workflow executed from commit `62cf715cdeb396359f8e8eb6a949d8cc9ef9b2ed`. All four dedicated FAKI jobs passed:

- Frontend formatter and verification.
- Frontend checks/lint.
- TypeScript.
- FAKI UI contracts.
- Production asset build.
- MySQL 8.4 voice persistence and ownership.
- Private voice reply persistence/access isolation.
- Authenticated Playwright desktop, mode switching, tablet/mobile checks.
- SSIM visual regression and evidence upload.

The formatter step applied canonical formatting and pushed commit `d45aac1aa044f415ad4fe67cabb4275725d0aab1` to the FAKI branch. That commit is a formatting-only follow-up; no behavior or contracts were intentionally changed.

### PR visual and backend evidence — run 49152979556

- MySQL 8.4 voice persistence/ownership: passed.
- Private voice reply persistence/access isolation: passed.
- Authenticated browser screenshot and visual comparison: passed.
- SSIM: **0.99014** at 1680×936, DPR 1 (required ≥0.98).
- Visual artifact included reference/current/overlay/difference/report and geometry/browser evidence.

### Formatter race and recovery

- PR frontend job `151203895737` and broad quality job `151203896831` reported two FAKI formatting differences while the push workflow was creating the canonical formatter commit `d45aac1...`.
- The PR frontend failure was a branch-update timing race: its formatter diff matched the exact CSS and browser-test formatting later recorded in `d45aac1...`.
- A rerun of the failed PR frontend job was requested as `151204973385`; confirm its final state after the latest synchronization commit.
- No formatter or test has been disabled or weakened.

## FAKI-specific test coverage

| Area | Coverage | Latest evidence |
|---|---|---|
| Assistant identity vs Lenya brand | React source contract | Passed in dedicated workflow before autoformat |
| Text Chat / Voice Message / Live Voice | Mode wiring + browser switching | Passed |
| Hidden voice transcript and message body | Component contract + audio UI/access checks | Passed |
| Central speech bubble | Real assistant text binding; generic audio guidance in voice modes; full greeting visibility | Passed in browser visual workflow |
| Reference integrity | Exact source SHA-256 | Passed |
| Desktop geometry | 1680×936 / DPR 1; frame, sidebar, stage, chat panel | Passed |
| Responsive | 1024×768 and 390×844, no horizontal overflow | Passed |
| Frontend | formatter, lint/check, TypeScript, contracts, production build | Passed on pre-autoformat commit; fresh PR rerun required |
| Voice persistence | MySQL 8.4 | Passed |
| Private voice reply | Ownership/access isolation | Passed |
| Visual similarity | SSIM ≥0.98 | **0.99014 — passed** |

## Broader repository CI status

- Full SQLite/quality workflow `49152979522` reached the changed-file formatting check and failed on the same pre-autoformat FAKI CSS/browser diff during the branch update. The run is not an overall pass.
- Other PR workstreams are independently validating the full MySQL suite, AI browser lifecycle and payment integration. Their results must be inspected separately before claiming whole-repository CI is green.
- The security-audit job was skipped by workflow conditions; this is not a successful dependency or penetration audit.
- Automated checks do not certify local WAMP, microphone, Ollama/Qwen, RAG/citations or the owner's hardware performance.

## Historical inherited evidence

PR #132 previously reported the Juliet baseline results (SSIM 0.99945, 294 legacy frontend contracts, MySQL/SQLite suite results, private voice access checks and WER 0.333). These remain historical baseline evidence and are not represented as a new FAKI exact-HEAD run.


## Shared Live Voice legacy contract correction

The broad frontend contract job reported 294/295 passing. Its sole failed assertion was in `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`: it still expected `LENYA / LIVE VOICE` and `نوبت لنیا`. The current assistant identity is FAKI, so the existing assertions were updated to expect `FAKI / LIVE VOICE` and `نوبت فاکی`. The assertions for turn ownership, microphone state, transcript hiding, confirmation and accessibility remain intact. A FAKI contract test now explicitly prevents the legacy labels from returning. Fresh full-suite validation is pending.


## Shared browser transcript assertion correction

The broad frontend suite still failed one existing contract (294/295 passed). The failing FAKI-aware frontend contract reads `tests/Browser/Assistant4/assistant4.browser.test.mjs`, which still expected the old assistant persona text `Lenya replies`. The user-facing product brand, navigation labels and Lenya branding remain unchanged; only the assertion describing the assistant's reply is now updated to `FAKI replies`. The FAKI contract checks that this new phrase exists and the legacy phrase is absent. The FAKI workflow now triggers on and formats both shared Assistant 4 regression files, ensuring the cross-workstream contract is validated on push and PR.


## Shared Assistant 4 browser accessibility selectors

The real Assistant 4 browser suite previously failed all 11 subtests because its reusable fixture still queried the old accessible region name `گفتگوی Lenya AI`. The current assistant chat correctly exposes `گفتگوی فاکی، دستیار هوشمند Lenya`. Updated the two shared browser selectors to match the current accessible name and added FAKI source-contract assertions. Other Lenya product/brand references and the remaining browser/accessibility assertions remain unchanged. The full browser workflow must be rerun before this issue can be called resolved.


## Browser strict-mode duplication

After the shared Assistant 4 region selector was corrected, 9/11 browser scenarios passed. The two remaining cases queried assistant text globally; the same text is deliberately present in the central FAKI speech bubble and the chat message article. The tests now scope history confirmation and long-response scrolling assertions to `getByRole('article', { name: 'پاسخ فاکی' })`, preserving the central dynamic bubble while precisely testing the chat panel. A FAKI contract assertion ensures these browser checks remain scoped. Fresh browser validation is pending.


## Browser-to-Laravel API identity correction

The dedicated Assistant 4 browser/accessibility stage passed all 11/11 scenarios on the latest completed run. The subsequent real browser-to-Laravel API stage then timed out because `tests/Browser/Assistant4/assistant4.real-api.browser.test.mjs` still queried the former region name `گفتگوی Lenya AI`. The real actions browser also contained the same stale region locator. Both are now updated to `گفتگوی فاکی، دستیار هوشمند Lenya`.

The deterministic QA response also previously emitted `پاسخ آزمایشی لنیا`; the shared `FakeAiRuntime`, the API browser assertions, and the CoreChatApiTest stored-message expectation now consistently use `پاسخ آزمایشی فاکی`. The product brand remains Lenya. The dedicated FAKI workflow now monitors/formats these shared browser/API tests and runs CoreChatApiTest against MySQL 8.4. Fresh PR browser/API, action/form approval, and CoreChatApiTest validation are pending.


## Real API browser duplicate-response selector

The real API browser test reached the real Laravel conversation endpoint, received the SSE response, and persisted the assistant answer; its only failure was Playwright strict mode because `پاسخ آزمایشی فاکی` is intentionally mirrored in both the central stage bubble and the right-side message article. The visibility assertion is now scoped to `getByRole('article', { name: 'پاسخ فاکی' })`. The later history-detail API assertion remains unchanged and continues to verify stored assistant content. Fresh browser/API and approval-lifecycle validation is pending.


## Live WebSocket Persian ASR regression

The real HTTP Piper→Faster-Whisper round-trip passed with aggregate WER 0.158, while the WebSocket path repeatedly returned truncated/hallucinated final text (latest WER 1.000; an earlier attempt reached 4.667). The inspected difference was the decode policy: the HTTP endpoint uses VAD for final ASR, while `transcribe_pcm(partial=False)` disabled VAD and decoded trailing silence as speech. The WebSocket final decode now also uses VAD, with a 600 ms silence boundary and 400 ms speech padding to retain final Persian syllables. Partial decoding keeps its lower-latency 400/120 ms profile. The ASR prompt and reference utterance now include the FAKI persona while retaining Lenya as the product name. WER threshold remains 0.55 and has not been relaxed. Fresh real Piper/Whisper and WebSocket overlap/replay validation is pending.


## 2026-12-13 — Verified WebSocket Persian ASR correction

Latest real Piper/Faster-Whisper run on FAKI validation head `851f09724a219e54a685fbaa52feb7238fd98bdd`:

- HTTP Piper→Whisper aggregate WER: **0.316** (acceptance ≤0.55).
- Live WebSocket WER: **0.250** (acceptance ≤0.55).
- Final ASR latency: **12,789 ms** for the measured 9.39-second audio.
- Partial transcript emitted before final ASR.
- `asr_tts_overlap=true`.
- `replay_rejected=true`.
- Disconnect during concurrent ASR/TTS and subsequent session reconnect passed.

The fix enables VAD in final WebSocket decoding while keeping a 600 ms silence boundary and 400 ms speech padding. Partial decoding keeps the 400/120 ms profile. The WER threshold remains 0.55.

## Shared frontend VAD contract update

The general frontend-contract suite reported 293/295 because two Assistant 4 tests still asserted the previous `vad_filter=partial` policy. Both tests are retained and updated to assert VAD is enabled for both partial and final decoding, with separate 400/120 ms partial and 600/400 ms final settings. The full SQLite and frontend suite must be rerun before sign-off.


## Exact-head formatter and regression checkpoint — 2026-12-13

- Shared Assistant 4 VAD assertions now check final VAD enabled, final silence/padding settings 600/400 ms, partial settings 400/120 ms, standard beam size 5 for final and beam size 1 for partial.
- GitHub Actions applied canonical Oxfmt changes in commit `baed7fd32bd08329b2ca62c55e5d373fae81923c`; its only changed file was `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` and the patch was two line-wrap changes.
- PR checks for the bot-authored formatting commit returned `action_required`, so a new normal manual synchronization commit is required to re-run checks.
- No tests or quality thresholds were removed. The VAD contract's WER acceptance remains 0.55.
- Latest proven real Persian test: HTTP WER 0.316, WebSocket WER 0.250, ASR/TTS overlap true, replay rejected, disconnect/reconnect true.
- Latest proven browser path: 11/11 accessibility scenarios, SSE/API response and real action/form preview→approval→execute passed.
- Full SQLite run 49165304125 reported 293/295 on the older contract source; the only two failures were the now-updated VAD assertions. A full rerun against the post-format manual-sync head is pending.
- A skipped security audit is not a pass; run it after PR #137 is marked ready and all required jobs pass.

## 2026-12-13 — DOM-driven React interface follow-up (PR #145)

### Scope implemented on the active feature branch

- Runtime rendering of `/images/lenya-ai-experience-reference.webp` was removed from the React shell. The canonical reference stays in documentation and is not embedded as a page background.
- Navigation controls are React buttons/links with active-state feedback, visible labels/icons and keyboard-focus styling.
- The tools panel calls the existing authenticated `/api/ai/v1/tools` endpoint. The server-side ToolRegistry filters definitions through the current user, tenant, workspace and permission context before they are returned.
- The automation panel lists only write operations, flags approval-required tools and states that mutations require preview and explicit approval. It does not execute actions just by displaying them.
- The existing form-draft, preview, approval and execution lifecycle remains in AssistantChat; the existing memory/knowledge panel remains the data interface for memory.
- A per-Workspace guard prevents repeated tool/form catalogue requests after empty results or errors.
- The central stage is React/SVG/CSS, the mode controls are visible buttons, and the real chat header/composer/message region are no longer hidden under a screenshot overlay.

### Exact-head validation state

- Feature HEAD at this checkpoint: `3b6ec447f45cc9868ba664ea63cf891f1ef1ccd6`.
- FAKI push workflow run 49174743548: queued at last inspection.
- FAKI PR workflow run 49174750035: queued at last inspection.
- AI browser workflow run 49174750094: queued at last inspection.
- General tests run 49174750058: pending at last inspection.
- Operations MySQL run 49174750036: queued at last inspection.
- Security audit run 49174750062: **skipped because PR #145 remains Draft**; this is not a successful audit.
- No exact-head completion claim is made from the previous PR #137 SSIM result. SSIM is informational for this DOM-driven build; live DOM structure, accessibility, interactions, geometry, responsive behavior and runtime errors are the acceptance gates.

### Acceptance gates still open

- [ ] FAKI formatter, frontend checks, TypeScript, FAKI contracts and production build on the final head.
- [ ] FAKI DOM-driven Playwright desktop/tablet/mobile and navigation panel checks on the final head.
- [ ] MySQL 8.4 persistence and private voice ownership/access isolation on the final head.
- [ ] Broad repository quality/SQLite/MySQL and real AI browser/API/action approval lifecycle.
- [ ] Mark PR ready only after the above required checks are green; then obtain a non-skipped dependency/security audit.
- [ ] Merge PR #145 to `development` only after every required gate passes. Keep `main` unchanged.

Hosted checks do not replace owner-machine verification of local WAMP, microphone permissions, Ollama/Qwen, Persian speech quality, RAG/citations and laptop resource usage.


## Exact-head final validation — 2026-12-13

Validated commit: `b6706777aada6572628d6b031bbe6724c7533491` on `feature/faki-dynamic-react-interface`.

| Workflow | Run | Final result |
|---|---:|---|
| FAKI AI Experience Validation | 49179006153 | **PASS** — frontend, formatter/lint, TypeScript, FAKI contracts, production build, authenticated DOM-driven 1680×936 + responsive browser, MySQL 8.4 voice persistence/ownership and private voice isolation |
| Juliet AI Experience Validation | 49179006122 | **PASS** — DOM-driven responsive browser, frontend checks, MySQL 8.4 and private audio isolation |
| General repository tests | 49179006129 | **PASS** — complete SQLite PHPUnit, receipt/workflow/loyalty regressions, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts and production build |
| Real Laravel AI browser | 49179006155 | **PASS** — authenticated accessibility/UI, Laravel API/SSE, write tool preview/approval/execute and form draft/preview/approval/execute |
| Operations MySQL | 49179006231 | **PASS** — migrations, complete Laravel suite on MySQL 8.4 and migration rollback/reapply |
| Assistant 2 | 49179006193 | **PASS** |
| Assistant 4 | 49179006163 | **PASS** |
| Assistant 1 non-Moadian review | 49179006208 | **PASS** |
| Payment gateway | 49179006119 | **PASS** |
| Persian voice | 49179006142 | **PASS** |
| Dependency/security audit (push event) | 49179002636 | **PASS** |

Additional exact-head facts:
- FAKI browser artifact: `faki-ai-visual-regression`, artifact ID `16703476016`.
- Authenticated screenshot and geometry capture completed; the live page uses real React/DOM controls. The approved screenshot is not part of runtime rendering.
- Sidebar/menu interaction, tools/memory/automation panels, settings link and all three conversation modes are covered by browser/contract tests.
- The form-panel regression was fixed: asynchronous catalogue loading no longer retriggers the navigation effect and closes the panel.
- Workspace/scope request invalidation is covered: old tools/forms results cannot overwrite the active context; reset occurs before paint.

Security note:
- Push-triggered dependency/security audit passed on the exact feature head.
- PR-level security job was skipped because PR #145 was Draft. Marking the PR Ready is still required to obtain the PR-level result; a skipped job must not be reported as a pass.

Owner-machine release gates not covered by GitHub Actions: local WAMP, microphone permissions, local Ollama/Qwen model behavior, real laptop resource usage and owner acceptance of RAG/citations.


## Post-merge development verification — 2026-12-13

Merge commit: `bf685de07c0391f3892194845e40644ecc6695ce`; feature source head: `a89266ea52d6cfa180e050edc9de14e048966de4`.

| Workflow | Run | Post-merge result |
|---|---:|---|
| Dependency/security audit | 49181100633 | **PASS** |
| AI context-panel format | 49181100617 | **PASS** |
| Operations MySQL 8.4 | 49181100616 | **PASS** — complete Laravel suite and migration rollback/reapply |
| Real AI browser | 49181100590 | **PASS** — authenticated accessibility, API/SSE and action/form approval lifecycle |
| Persian voice validation | 49181100602 | **PASS** — Piper/Whisper and WebSocket ASR/TTS/replay-protection |
| General tests | 49181100583 | **PASS** — full SQLite, workflow/receipt regression, static checks, OpenAPI, frontend contracts/build, Qwen3.5 and Assistant 4 browser |

The PR #145 pre-merge audit and all feature-specific workflows also passed on `a89266ea52d6cfa180e050edc9de14e048966de4`. Automated validation on development is complete. Local WAMP, microphone, Ollama/Qwen performance and RAG/citation acceptance remain owner-machine release gates.
