# FAKI — Session Log

## 2026-12-13 — Session 1: repository audit and mission bootstrap

- Read the complete FAKI mission prompt supplied by the owner.
- Confirmed official repository `moeinmehrabanstarboy/lenya-ci-public` and write/admin permission.
- Verified base branch `development` at `15092388a9464a4b58dc6d9e97e67c75087ace08`.
- Confirmed `feature/lenya-ai-experience-faki` was absent and created it from the exact development SHA.
- Confirmed PR #132 is merged and reviewed the source status/test documents.
- Compared old Juliet branch with current development: 0 commits ahead, 49 behind.
- Reviewed current AI experience component, CSS, chat, voice composer, message audio, hook, browser test and Juliet workflow.
- No local WAMP, Ollama, microphone or user working-tree state was inspected.
- End of bootstrap: durable records prepared; next step is governance/reference bootstrap commit, then the FAKI identity/code/test commit.


## 2026-12-13 — Session 1 continuation: FAKI identity and regression harness

- Updated page title and accessible character description to identify FAKI while preserving Lenya product branding.
- Updated the idle assistant greeting, active chat header, voice status and message-audio accessible labels to use FAKI.
- Added independent FAKI frontend identity/mode/reference contracts.
- Added the FAKI Playwright browser/visual/responsive script and dedicated FAKI Actions workflow.
- Workflow SHA-256 verification checks that the reference file remains the approved original.
- Source implementation commit: `5987c62f195792c7a57b17e80cfb88590d929b82`.
- Checkpoint commit: `d696f448488b1a2a55ff39d94166ca13c5505edb`.
- Next: verify workflow structure, inspect exact branch diff, run exact-head Actions and correct any failures.


## 2026-12-13 — Session 2: visual and CI hardening

- Audited current branch head `d45aac1aa044f415ad4fe67cabb4275725d0aab1`, PR #137, development and main refs.
- Confirmed branch is ahead of development and has no divergence behind it.
- Confirmed FAKI visual run generated SSIM 0.99014 and uploaded the visual artifact.
- Confirmed FAKI MySQL 8.4 and private audio access jobs passed.
- Investigated broad formatter failures; the reported diffs matched formatter changes committed by FAKI push workflow during a concurrent PR run.
- Re-ran the failed PR frontend job and added a dedicated assertion for the Live Voice waveform icon.
- Updated the exact remaining work: fresh PR synchronization checks, broad full-suite/security review and eventual merge to development.


## 2026-12-13 — Session 2 continuation: shared contract and PR synchronization

- Confirmed the FAKI dedicated push workflow passed all four jobs on commit `110ca24dc8b5a34f368bac3fd5fbbb0079003`; the workflow's canonical formatter then committed the one-line formatting adjustment as `3ff8aaf94e63fc9b4c9a7718ec98521879fb17a0`.
- Confirmed visual SSIM 0.99014, MySQL 8.4 voice tests and private voice access passed.
- Investigated broad frontend suite result: 294/295 contracts passed; the sole failure expected the old `LENYA / LIVE VOICE` and `نوبت لنیا` strings after the assistant had been renamed to FAKI.
- Updated the shared Live Voice test expectations without removing or weakening the assertions; expanded FAKI contracts to guard against reintroducing the old labels.
- Next: a new post-format commit triggers fresh push and PR checks; inspect full SQLite/MySQL, browser, Persian voice, security and payment jobs before PR readiness.


## 2026-12-13 — Session 2 continuation: shared browser test alignment

- Inspected the exact failing line in `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`; it reads a shared Assistant 4 Playwright source file.
- Confirmed the product labels such as "Lenya Smart Assistant" and the "Lenya" brand should remain; only the assistant reply identity phrase in the browser contract was stale.
- Updated `tests/Browser/Assistant4/assistant4.browser.test.mjs` from "Lenya replies" to "FAKI replies".
- Added FAKI assertions for the shared browser test source, and added both shared Assistant 4 test files to FAKI workflow event-path and formatter lists.
- Next: run latest FAKI frontend and broad SQLite contracts on the resulting commit, then complete visual/MySQL/browser PR gates.


## 2026-12-13 — Session 2 continuation: shared browser region locator

- The AI browser workflow failed 11/11 Assistant 4 browser scenarios because the shared fixture locator expected `گفتگوی Lenya AI` while the implemented region is `گفتگوی فاکی، دستیار هوشمند Lenya`.
- Updated the exact two stale selectors in `tests/Browser/Assistant4/assistant4.browser.test.mjs`; unrelated Lenya brand/product text was intentionally retained.
- Added FAKI contract assertions for the current region accessible name and absence of the old one.
- Next: rerun the real browser/accessibility workflow against the updated FAKI head, then validate browser-to-Laravel AI and action/form approval lifecycle if the job proceeds.


## 2026-12-13 — Session 2 continuation: duplicate text selectors

- Updated the region accessible-name selectors; browser validation moved from 0/11 to 9/11 passing.
- The remaining two failures were strict-mode violations because the same assistant text appears in both the central stage bubble and the right-panel assistant article.
- Scoped history confirmation and long-response scrolling assertions to the `پاسخ فاکی` article so they verify the intended chat panel without removing the stage bubble.
- Added a FAKI frontend contract guarding the scoped browser selector; rerun the real browser/accessibility workflow.


## 2026-12-13 — Session 2 continuation: real API and action QA selectors

- The real Assistant 4 browser/accessibility suite passed 11/11 on the most recent run after scoping duplicate text locators to the chat article.
- The next real browser-to-Laravel API stage failed only while waiting for the old region name `گفتگوی Lenya AI`.
- Updated the real API and real actions browser selectors to the FAKI accessible region name, preserving the Lenya product label.
- Aligned the deterministic FakeAiRuntime response and CoreChatApiTest stored message assertion to `پاسخ آزمایشی فاکی`.
- Extended FAKI CI paths/formatter/Pint and MySQL backend test coverage to include the real API/actions browser tests and CoreChatApiTest/FakeAiRuntime.
- Next: rerun FAKI push/PR checks; verify real API SSE, persistent history, real actions and approval lifecycle. If all pass, review the final diff and resolve PR #137 into development, keeping main untouched.


## 2026-12-13 — Session 2 continuation: real API response duplicate locator

- The real browser-to-Laravel API request succeeded: the conversation endpoint returned 201, the message endpoint returned 200 with `text/event-stream`, and the controller logged a completed request.
- The API browser assertion failed only because the assistant answer appears in both the central stage bubble and the chat message article.
- Scoped that visibility assertion to the `پاسخ فاکی` article; preserved the direct API detail/history storage verification.
- Next: rerun browser API and real actions/form approval lifecycle; verify full SQLite and MySQL jobs; then review PR #137.


## 2026-12-13 — Session 2 continuation: WebSocket ASR final decode

- Audited the completed real Persian voice workflow: the standard Piper→Whisper endpoint passed with WER 0.158, but WebSocket final ASR repeatedly returned short/truncated output (WER 4.667 in the first attempt and 1.000 on retry).
- Compared the HTTP endpoint and live decoder: HTTP final ASR uses Faster-Whisper VAD; WebSocket final decode disabled VAD while receiving one second of trailing silence.
- Re-enabled VAD on final WebSocket decode and gave final utterances 400 ms speech padding with a 600 ms silence boundary; partial ASR remains lower-latency at 400/120 ms.
- Aligned the ASR prompt and generated WebSocket reference text to the FAKI assistant persona without removing the Lenya brand term.
- The WER threshold remains 0.55. Next action is to verify the real round-trip, concurrency, overlap, disconnect cleanup and ticket replay rejection on the new PR head.


## 2026-12-13 — Session continuation: final voice fix and shared contracts

- Re-enabled VAD for final WebSocket decode with 600 ms silence boundary / 400 ms speech padding; partial remains 400/120 ms.
- Live voice validation passed: HTTP aggregate WER 0.316, WebSocket WER 0.250, ASR/TTS overlap, replay rejection and disconnect/reconnect all passed.
- Synced current development business-code generator into FAKI using a normal two-parent merge commit; no force push and no branch deletion.
- Fixed the real action browser test to expect generated `BR-<digits>` codes, removed manual code input in its form flow and preserved the FAKI accessible region.
- The broad frontend suite then failed two contracts that still required the old VAD-only-partial policy. Both assertions are updated to the validated final VAD policy; the next full suite run must verify the shared contracts and MySQL.
- Security audit remains skipped because the PR is Draft; mark ready only after required test suites are green.


## 2026-12-13 — Session continuation: final Oxfmt and CI synchronization

- Confirmed current head `baed7fd32bd08329b2ca62c55e5d373fae81923c` was produced by the FAKI push formatter from `e6f96aee`.
- Audited its only changed file: two canonical Oxfmt line wraps in the Assistant 4 VAD contract tests.
- Confirmed earlier shared-contract failure was exactly 293/295 with only those two stale VAD-policy expectations; tests are now updated and formatted.
- Confirmed latest real Persian Piper/Whisper WebSocket WER 0.250, overlap/replay/disconnect checks passed, and real browser accessibility 11/11 plus SSE/API/action/form flow passed on the preceding validation head.
- PR check runs on bot head are `action_required`; next step is a standard manual follow-up commit, then full SQLite/MySQL/browser/Persian check refresh.
- Security audit must run after PR leaves Draft. Do not merge until audit and fresh suite pass.


## 2026-12-13 — FAKI dynamic React follow-up completion

- Continued only on `feature/faki-dynamic-react-interface`; no image output was generated or delivered.
- Confirmed the source screenshot is not rendered by the runtime `/ai` page. The live menu, icons, settings link, cards, central SVG/React stage, conversation controls and panels are DOM-driven.
- Fixed catalogue API parsing, stale-response rejection, pre-paint Workspace reset and the forms-panel close race.
- Confirmed the form panel remains open while the Workspace forms catalogue loads; the shared real-browser approval lifecycle passes end-to-end.
- Exact-head FAKI, Juliet, general SQLite, operations MySQL, authenticated AI browser, Persian voice and push security jobs passed on `b6706777aada6572628d6b031bbe6724c7533491`.
- PR #145 remains Draft pending one final PR-level security audit. The successful push audit does not replace checking the PR-level audit after Ready.
- Development is 0 commits behind the feature base; main remains untouched.


## 2026-12-13 — PR #145 merged and verified

- Confirmed PR #145 was Ready, mergeable, all required checks green and no open review threads.
- Merged to development using normal merge commit `bf685de07c0391f3892194845e40644ecc6695ce`; no force-push or branch deletion.
- Rechecked post-merge development CI: security 49181100633, formatter 49181100617, MySQL 49181100616, browser 49181100590, Persian voice 49181100602 and tests/Qwen3.5 49181100583 all passed.
- Confirmed feature branch remains available at `a89266ea52d6cfa180e050edc9de14e048966de4` and main remains unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`.
- No image was generated or delivered. The runtime interface is built from React/HTML/CSS/SVG.
- Outstanding only: owner-machine local WAMP/microphone/Ollama/RAG and performance acceptance before any main release.
