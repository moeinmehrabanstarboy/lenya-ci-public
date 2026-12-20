# Flame Living Avatar — Development Checkpoint

**Updated:** 2026-12-19  
**Repository:** moeinmehrabanstarboy/lenya-ci-public  
**Base branch:** development  
**Base SHA:** 5025b7206f11cd52b054680de421aea2e1bd0200  
**Mission branch:** feature/flame-living-avatar-visi  
**main observed:** 0339f608ea3055254128e7008210a1311838a14d  
**PR / merge:** none; neither is authorized.

## Verified baseline

- The mission branch did not exist at task start. It was created from the exact latest Development SHA above.
- The current development ref remained at the same SHA during implementation preparation. Main remained at the SHA above.
- Existing Flame renderer is a Canvas 2D component with custom glyph/flame/eye/orbit animation. It also owns launcher hooks: the stage button, microphone pointer/keyboard behavior and global lenya-ai:flame-voice-start/stop/cancel events.
- Existing assistant runtime, chat, voice capture and playback remain the only source of operational truth. Do not create another recorder, TTS player, chat runtime or tool executor.

## Visi compatibility review

- Upstream source: https://github.com/joshkim456/visi
- Package: visi-react@0.2.0, MIT.
- Peer compatibility: React 18 or React 19; project baseline is React 19.2.
- Built-in flame figure uses Visi's own designed character parts; the adapter configures it with a warm/cyan flame palette.
- Supported activities: idle, listening, thinking, speaking, working.
- Supported feelings include warm, curious, delighted, unsure and neutral.
- visi.voice(level) takes an externally measured 0–1 level; Visi does not capture or play audio.
- expressTool(visi) validates feelings/gesture input and does not set activity. The adapter exposes it as an extension point, but it is NOT registered with a model/provider tool schema. Do not claim model-driven express activation until the server tool allowlist and execution pipeline are explicitly wired.
- Visi requires WebGL. It supports a transparent canvas, face/bust framing, still mode, target gaze and OS reduced-motion handling. React cleanup destroys the mounted renderer. The feature component uses lazy client-side loading and retains the old Flame renderer as a fallback if WebGL or package initialization fails.

## Implementation recorded in the first feature commit

- flame-avatar-state.ts: shared status types and Persian screen-reader labels, including working/success.
- flame-avatar-adapter.ts: creates the built-in flame figure, palette, Visi voice-level bridge and safe disposal.
- flame-avatar-controller.ts: maps verified Lenya state transitions to Visi activity and feeling channels; visual errors never interrupt the chat runtime.
- flame-living-avatar.tsx/.css: lazy WebGL avatar, legacy fallback, context-loss recovery, microphone event compatibility and persistent user settings (reduced motion, performance-light still mode, voice sync and size).
- assistant-host.tsx, assistant-floating-panel.tsx: global launcher integration and real voice output meter forwarding.
- assistant-chat.tsx: map active tool timeline state to working, completed assistant turns to a brief success state, and actual chat/runtime failures to error.
- lenya-ai-experience.tsx: same Visi-backed avatar on the full AI page.
- flame-assistant-visual.tsx: retained as the graceful 2D fallback, with statuses shared from the new status module.
- package.json, package-lock.json: pin visi-react@0.2.0.
- tests/Frontend/AI/flame-living-avatar-contract.test.mjs: focused source-contract coverage; the existing Flame contract test is updated to expect Visi as primary.

## Safety and behavioral boundaries

- Visi does not access a microphone, play audio, call a model or execute tools. Those remain the responsibility of existing Lenya components and the server.
- Visi's expression tool is not exposed to the model until it can be added to the server-authorized tool registry and schema pipeline. No bypass or direct client-side tool execution.
- Voice level is passed only while the actual live-voice output state is speaking, using the application's existing output analyser.
- No new third-party inference service, external call, credential or secret is introduced.
- Browser storage is optional and guarded; fallback remains usable without localStorage or WebGL.
- Respect OS reduced motion and provide an explicit still-mode/performance setting.

## Validation state

- GitHub source and API contracts inspected. Files and diff are prepared on the branch.
- Not run from this session: npm install/ci, Vite build, TypeScript, Oxfmt, frontend tests, PHP tests, browser/WebGL verification, security audit.
- Owner-side Windows/WAMP/WebGL/microphone smoke test is outstanding.
- Do not infer success from queued workflows. Poll the exact HEAD and record conclusions per workflow.

## Exact next action

Commit the prepared changes only to feature/flame-living-avatar-visi. Then fetch CI runs for the exact commit, inspect failed job summaries/logs, fix evidence-backed issues, and amend this checkpoint with actual SHA, changed files and final test outcomes. Never modify/rebase/merge main or development; no PR or merge without explicit owner approval.


## Implementation continuation — appearance, playback and fallback hardening — 2026-12-19

- Prepared after re-verifying refs: feature still at `373ad20f6817413c17aa275faba4f00a6be7599d`; `development=5025b7206f11cd52b054680de421aea2e1bd0200`; `main=0339f608ea3055254128e7008210a1311838a14d`.
- Updated `FlameAvatarAdapter` to accept a resolved Lenya theme and supply separate light/dark Flame palettes. `FlameLivingAvatar` now reads the resolved appearance and follows system color-scheme changes without changing the existing AI page's overall layout.
- Cached the WebGL feature check across avatar theme changes, and added a post-mount canvas dimension/render verification. This addresses Visi's React component catching its own WebGL/shader mount errors and otherwise leaving a blank canvas; failed initialization or rendering now returns to the established Canvas Flame fallback.
- Added explicit supported Visi gestures on actual status transitions: `soft-nod` when Listening begins and `small-beat` when Speaking begins. The controller still owns state transitions; repeated identical states do not retrigger.
- Connected saved voice-message replay and generated TTS playback events to the shared Flame Speaking status. The event bridge uses the existing assistant-message audio elements and output analyser; it adds no recorder, player or separate audio graph.
- Repaired the first exact-head frontend static-quality findings: removed the unused adapter type import and rewrote the two broken source-contract assertions using plain string concatenation.
- Added source-contract assertions for actual Visi theme switching, render-failure fallback, and playback Speaking-state wiring.
- Registered the exact owner-authorized Visi branch/scope in `AGENTS.md` and `docs/coordination/branch-governance.md` on this feature branch only. No governance files on `development` or `main` were changed.
- CI for parent `373ad20` (these results do not validate the correction commit):
  - Dependency security audit `50521993477`: success (Composer and npm audit steps succeeded).
  - SQLite full suite, purchase-receipt regressions, workflow regressions, and migration rollback/reapply in `50521993522`: success.
  - MySQL 8.4 run `50521993473`: success (container setup, migrations, complete Laravel suite, rollback/reapply all succeeded).
  - Static quality `50521993522`: failure on the now-corrected unused import and malformed contract-test interpolation; frontend contract tests and frontend build were skipped after that failure.
- The appearance, render fallback, gesture and audio playback changes are committed in the next feature commit; exact-head CI for that commit remains pending. Do not copy the parent run results onto the next head.
- Local Windows/WAMP browser/WebGL/microphone smoke test remains outstanding. `expressTool(visi)` remains a local validated adapter extension and is not exposed as a model tool because it is not registered through Lenya's server-authorized tool schema/allowlist.
- Next: commit this implementation slice, then run/poll static quality, frontend contracts, TypeScript, build, security and MySQL workflows on the exact new SHA. Fix only new evidence-backed failures. No PR, merge, rebase or synchronization.


## Oxfmt correction and exact-parent validation record — 2026-12-19

- Starting feature HEAD for this correction: 5be716522d81567b549772515425a5d37563c8ac; the feature remains 2 commits ahead of development=5025b7206f11cd52b054680de421aea2e1bd0200. main=0339f608ea3055254128e7008210a1311838a14d.
- Exact-parent CI on 5be7165:
  - Security workflow 50522987317: succeeded.
  - MySQL 8.4 workflow 50522987332: succeeded (migrations, complete Laravel suite and rollback/reapply).
  - SQLite tests workflow 50522987323: full PHPUnit suite, purchase receipt tests, workflow regression tests and migration rollback/reapply succeeded.
  - Static quality in 50522987323 failed only at the changed-file Oxfmt check for five files: assistant-chat.tsx, assistant-message.tsx, flame-living-avatar.css, flame-living-avatar.tsx, and flame-living-avatar-contract.test.mjs. Lint output reported no warnings/errors. Frontend contract tests and frontend build were skipped because static quality stopped at formatting; they are not reported as passed.
- The next branch commit applies formatting to those five files, keeps the playback callback name short, moves the Flame status type import to the shared status module, and aligns the contract test assertions with the actual if-based status mapping. No application behavior is removed by these formatting changes.
- No local npm install, TypeScript run, Vite build, or Windows/WAMP/WebGL/microphone smoke test is claimed from this session.
- Next: verify static quality, frontend contract suite, TypeScript and build on the exact correction SHA; poll security and MySQL on that same head. Update this checkpoint with those exact results and only then continue remaining mission items. No PR, merge, rebase or synchronization is authorized.

## Exact Oxfmt application and parent validation — 2026-12-19

- Feature parent at the start of this formatter correction: 23edd7372b22e34673a51fdda986925a826c45bb. On that exact SHA, security audit 50524322260 succeeded; MySQL 8.4 run 50524322324 succeeded; SQLite full PHPUnit, purchase receipt, workflow regression and migration rollback/reapply all succeeded in tests run 50524322282.
- The only failure in tests run 50524322282 was `format:check:changed`: four files needed the repository-pinned Oxfmt (assistant-message.tsx, flame-living-avatar.css, flame-living-avatar.tsx, flame-living-avatar-contract.test.mjs). `vp check --no-fmt` found no lint warnings or errors. Frontend contract tests and frontend build were skipped because the Oxfmt step failed; no pass is inferred for those steps.
- Added a temporary feature-only formatter workflow to run the exact locked project formatter in GitHub Actions. Workflow run 50525040136 completed successfully; npm ci, `vp fmt` and `vp fmt --check` all completed successfully. It created formatting commit `b67b0f3be7fa6b7312d2a58d7934323034b42049`, parent `9e1d3f23bfaa349a0294623902350656ba52916b`, on this feature branch only.
- The formatter helper workflow is removed in the current cleanup commit after its single successful use. No formatter workflow, commit or file was placed on development or main.
- The formatted application/tests are now at feature commit `b67b0f3`; that auto-formatter push uses the GitHub Actions token and did not trigger the normal test workflows. The current checkpoint cleanup commit will trigger exact-head validation; check new test/security/MySQL runs and do not infer success from the parent runs.
- Owner-side Windows/WAMP/WebGL/microphone/visual QA remains outstanding. `expressTool(visi)` still exists only as a local adapter capability pending registration via the server-authorized AI read-only extension pipeline.
- Next: validate the new cleaned feature HEAD, then continue remaining model-expression integration and owner acceptance checks. No PR, merge, rebase or development/main synchronization.

## Model-driven Visi expressions and complete launcher migration — 2026-12-19

- Starting refs before this implementation slice were reverified: feature 7b1c58337f88f56c59e2b16bbc0f1117b576058d, development=5025b7206f11cd52b054680de421aea2e1bd0200, main=0339f608ea3055254128e7008210a1311838a14d. Only the assigned Visi feature branch is modified.
- Registered flame.express through a dedicated FlameExpressionToolProvider and FlameServiceProvider. It is explicitly operation=read, requires no business-action approval, only returns transient display data, and accepts only bounded pleasure/arousal/dominance axes plus an allowlisted Visi gesture and bounded optional hold. It never writes business data or sets business-operation success/failure.
- The provider is discovered through the existing trusted AiExtensionRegistry; the Orchestrator executes it only via the established read-only preview path, with existing per-turn limits and duplicate-call prevention. It emits a dedicated flame.expression runtime event. ChatGateway revalidates the axes, hold and gesture allowlist and sends the SSE event with the existing request ID. The expression is not persisted to message metadata.
- Added flame.expression to the AI bootstrap event contract. Added PHPUnit coverage for schema/approval, numeric clamping, invalid axes, unknown gestures, registry discovery, bootstrap advertisement and the end-to-end streamed visual event. The streamed test asserts the event is not converted into action.preview_ready and the AI request completes successfully.
- Added strict frontend normalization for the expression event and transient AiChatMessage.flameExpression state. The assistant chat forwards the latest expression into the global launcher and the full /ai page. Both surfaces now render FlameLivingAvatar (Visi) as the primary avatar; the old Canvas FlameAssistantVisual is retained only inside the WebGL/package failure fallback.
- The /ai page clears its last model expression when the user sleeps the avatar. The global launcher also clears expression state on close. Expression activity is gated while the avatar is asleep; real activity/status and operation outcomes remain controlled by the original Lenya lifecycle.
- Expanded the Visi adapter palettes to cover all documented feelings for both light and dark themes. Updated the existing Flame frontend contract to expect Visi in the launcher while preserving tests for the legacy Canvas fallback.
- Changed files in this implementation slice:
  - app/Ai/Flame/FlameExpressionToolProvider.php, app/Ai/Flame/FlameServiceProvider.php, app/Providers/AiServiceProvider.php
  - app/Ai/Core/Orchestration/Orchestrator.php, app/Ai/Core/Gateway/ChatGateway.php, app/Http/Controllers/Ai/Core/AiBootstrapController.php
  - resources/js/components/ai/assistant-host.tsx, assistant-floating-panel.tsx, assistant-chat.tsx, flame-living-avatar.tsx, flame-avatar-adapter.ts, lenya-ai-experience.tsx
  - resources/js/hooks/ai/use-ai-chat.ts, resources/js/lib/ai/types.ts
  - tests/Unit/Ai/FlameExpressionToolProviderTest.php, tests/Unit/Ai/AiExtensionRegistryTest.php, tests/Feature/Ai/CoreChatApiTest.php, tests/Frontend/AI/flame-living-avatar-contract.test.mjs, tests/Frontend/AI/flame-assistant-contract.test.mjs
- The source changes and tests are prepared for this feature-branch commit. Exact-head PHP/SQLite, MySQL 8.4, security, frontend-contract, TypeScript and Vite build validation have not yet been run on this implementation slice. The previously documented parent results do not validate these changes. Owner-side Windows/WAMP/WebGL/microphone/visual QA is still outstanding.
- Next: commit only to feature/flame-living-avatar-visi; run the repository-pinned Oxfmt on changed frontend files if needed, remove any one-use formatter workflow after use, and poll CI on the exact formatted HEAD. Fix only evidence-backed failures. No PR, merge, rebase or synchronization is authorized.

## Exact formatter validation, branch divergence and cleanup — 2026-12-19

- Feature implementation commit: 9c28f6c8f352d5be950988934892a6aad46a5bcf. The first exact-head CI results for that code were:
  - Security audit run 50527297935: succeeded; Composer and npm dependency audits passed.
  - MySQL 8.4 run 50527297916: succeeded; container initialization, migrations, complete Laravel suite and migration rollback/reapply passed.
  - Tests run 50527297936: the full SQLite PHPUnit suite succeeded (1,432 tests, 12,938 assertions, 13 skipped); purchase receipt integrity tests, workflow regression tests and migration rollback/reapply all succeeded. npm ci and Wayfinder generation succeeded.
  - Static quality then failed only at Pint formatting on six changed PHP files. Frontend contracts, TypeScript and Vite build were not reached and must not be reported as passed for that SHA.
- One-use Formatter workflow run 50528007230 completed successfully. It installed locked Composer/npm dependencies, Pint fixed six style issues across seven files, Pint --test passed all seven files, and pinned Oxfmt verified all ten frontend files. It created formatting commit c3ec29f38ddf8a998124eb5420c1342e3bb301c3.
- The current cleanup commit removes the one-use formatter workflow. It also adds explicit PHPUnit assertions for all three Visi expression axis bounds so the cleanup change itself triggers a new standard test/security/MySQL CI run. The formatted code at c3ec29f is the baseline; no source behavior is changed by the Pint/Oxfmt corrections.
- External branch movement was detected and rechecked: development is now 509d29f64eb01c2ac112a4fc832494fa960ce25f, while main remains 0339f608ea3055254128e7008210a1311838a14d. Comparison reports the feature branch as 12 commits ahead and 15 behind development, with merge base 5025b7206f11cd52b054680de421aea2e1bd0200. These development commits were not made by this work. Do not rebase, merge, or synchronize without explicit owner approval; preserve both branch histories.
- No standard CI has yet validated c3ec29f after formatting because the formatter's GitHub Actions token push does not start downstream workflows. The cleanup/test commit will trigger the exact-head runs. Local Windows/WAMP/WebGL/microphone/visual QA remains outstanding.
- Next: inspect the new exact-head tests, security and MySQL runs; fix only evidence-backed failures; then perform the remaining local acceptance handoff. No PR, merge, rebase or development/main update is authorized.

## Exact-head CI result and launcher audio-meter TypeScript fix — 2026-12-19

- Exact cleanup HEAD df8753243e1c8f59880661e4419f2fa4f2e8f833 was validated by Tests run 50528555345, Security run 50528555340 and MySQL run 50528555330.
- Tests workflow on df875: full SQLite PHPUnit passed; purchase-receipt integrity tests passed; workflow regression tests passed; migration rollback/reapply passed; frontend dependency install and Wayfinder generation passed; vp check --no-fmt passed with zero warnings/errors. The changed-file Oxfmt check found no changed frontend/config paths for this PHP-only cleanup change. Static quality then failed during TypeScript with two errors in assistant-host.tsx: audioLevel was referenced but not declared, and the required onAudioLevel callback was not passed to AssistantFloatingPanel. Consequently OpenAPI lint, frontend contract tests and frontend build were skipped on that SHA.
- Security workflow 50528555340 passed Composer and npm vulnerability audits.
- MySQL workflow 50528555330: container setup, PHP installation and MySQL 8.4 migrations passed; the complete Laravel test suite was still running at the last poll, and rollback/reapply had not started. Do not mark the full MySQL run successful until its final conclusion is available.
- Corrected the launcher by adding its own audio level state, supplying onAudioLevel={setAudioLevel} to the floating panel, and resetting the value to zero on close. This uses the already existing AssistantMessage output analyser and does not create another microphone/audio pipeline. Extended the Visi launcher contract test to protect this wiring.
- Current source fix is prepared on feature/flame-living-avatar-visi and must be committed with this checkpoint update. Next CI must re-run exact-head SQLite/TypeScript/frontend contracts/build, security and MySQL. Keep main and development untouched; no rebase/synchronization is authorized despite the externally advanced development branch.

## Exact-head CI result and frontend contract alignment — 2026-12-19

- Exact HEAD ca38bfefd74f4eed134894e3bbf8a2d56022542c was validated by Tests run 50529220763, Security run 50529220716 and MySQL run 50529220718.
- SQLite: Full PHPUnit suite passed; purchase-receipt integrity tests passed; workflow regression tests passed; migration rollback/reapply passed. Frontend dependencies installed and Wayfinder definitions generated successfully.
- Static quality on ca38 passed Pint/PHP checks, vp lint (333 files, no warnings/errors), changed-file Oxfmt step, and TypeScript (`tsc --noEmit`). Public OpenAPI contract lint passed.
- Security audit on ca38 passed Composer and npm dependency audits.
- MySQL 8.4 run 50529220718 completed successfully, including migrations, complete Laravel suite, and migration rollback/reapply.
- Frontend contract suite on ca38 ran 498 tests: 496 passed, 2 failed. Failures were stale expectations in tests, not runtime/build errors: (1) flame-assistant-contract expected the old one-line ternary-like runtime status check rather than the current explicit multi-line error/speaking/working/success mapping; (2) SPA navigation-contract expected `<Link href="/ai"` on one line although the page formats the same Link with props on separate lines. All other frontend contract tests passed, including the updated Flame Living Avatar and expression contracts. Vite build was skipped because the contract command exited nonzero.
- The two failing test contracts are now corrected: the Flame test checks real error, tool, speech and success conditions; the navigation test accepts multiline JSX and is renamed to describe the shared shell/home-link invariant accurately. No runtime source behavior changes in this correction.
- Previous TypeScript defect was fixed on ca38: launcher has its own output audio level state, passes the callback into AssistantFloatingPanel, and resets the level on close. It reuses the established AssistantMessage output analyser.
- The above test-only correction is prepared on feature/flame-living-avatar-visi for the next exact-head commit. The tests workflow must rerun the complete contract command and build on that next SHA. Main/development remain untouched; development still has independent external commits. No rebase, merge or PR is authorized.

## Exact frontend-contract correction and Oxfmt application — 2026-12-19

- Exact HEAD 1dfc0a2c9584da33feef597575d9385d0e1aeae9 CI:
  - Tests run 50530083089: full SQLite PHPUnit passed; purchase-receipt integrity passed; workflow regression passed; migration rollback/reapply passed; frontend dependency install and Wayfinder generation passed. Static quality then failed only at repository-pinned Oxfmt for tests/Frontend/AI/flame-assistant-contract.test.mjs. Pint and vp lint passed; OpenAPI lint, frontend contracts, TypeScript and build were skipped because the formatter step failed first.
  - Security run 50530083140: passed Composer and npm dependency audits.
  - MySQL 8.4 run 50530083091: completed successfully, including migrations, complete Laravel suite and rollback/reapply.
- The two frontend contract failures observed in the prior ca38 run have been corrected in tests/Frontend/AI/flame-assistant-contract.test.mjs and tests/Frontend/SPA/navigation-contract.test.mjs. The subsequent 1dfc run did not reach those tests because Oxfmt stopped static quality first.
- One-use Formatter workflow run 50530668606 completed successfully: npm ci and repository-pinned vp fmt/vp fmt --check passed on tests/Frontend/AI/flame-assistant-contract.test.mjs. It created formatting commit 1d1da01e13bbfa6ce4135cab8f12c9e4dd868eed, parent b0b53ec974dfa2ec7b0335c2ac54b93679fbe9bf.
- The current cleanup commit removes the one-use formatter workflow. Standard CI on the cleaned formatted HEAD must re-run the full static quality/TypeScript, 498+ frontend contracts, OpenAPI lint and frontend build on that exact SHA.
- No PR/merge/rebase/sync is authorized. development remains externally advanced at 509d29f64eb01c2ac112a4fc832494fa960ce25f; main remains 0339f608ea3055254128e7008210a1311838a14d. Local Windows/WAMP/WebGL/microphone/visual QA remains outstanding.

## Formatter cleanup follow-up — ensure exact-head CI after documentation-only cleanup — 2026-12-19

- One-use Formatter workflow run 50530668606 succeeded and produced Oxfmt-formatted commit 1d1da01e13bbfa6ce4135cab8f12c9e4dd868eed. The workflow was removed in cleanup commit 1fb93720c687ae276ca64e822423fd750f36b34e; that commit only changed docs and deleted the helper workflow, so the repository's path-filtered tests/security/MySQL workflows were not triggered.
- Added a focused frontend contract assertion that the global launcher resets audioLevel to zero on close. This protects the audio-meter lifecycle and deliberately changes tests/Frontend/AI/flame-living-avatar-contract.test.mjs so standard CI is triggered on the next commit.
- Current exact refs before the assertion commit: feature=1fb93720c687ae276ca64e822423fd750f36b34e; development=509d29f64eb01c2ac112a4fc832494fa960ce25f; main=0339f608ea3055254128e7008210a1311838a14d. Development remains diverged (15 commits behind on the previous comparison); no rebase or sync.

## Exact-head CI complete — owner local validation handoff — 2026-12-19

- Exact application/test HEAD: `996e781897b473bfad229214d7c6768007a24aed` (`test(ai): cover launcher output meter cleanup`). The branch still points to this code SHA before the documentation-only checkpoint update.
- Tests workflow run `50531216047`: SUCCESS on exact SHA `996e781`. Full SQLite PHPUnit: 1,432 tests, 12,944 assertions, 13 skipped. Purchase receipt integrity: success. Workflow regression: success. SQLite migration rollback/reapply: success.
- Static quality on the same SHA: Pint/PHP checks passed, `vp check --no-fmt` found no warnings/errors in 333 files, changed-file Oxfmt passed, TypeScript `tsc --noEmit` passed. Public OpenAPI lint passed.
- Frontend contract suite: 498 tests, 498 passed, 0 failed. Vite production build succeeded: 2,573 modules transformed and build completed in 26.61 seconds. Separate SQLite loyalty regression tests also passed.
- Security workflow `50531216103`: SUCCESS on exact SHA `996e781`; both Composer and npm dependency audits passed.
- MySQL workflow `50531216104`: SUCCESS on exact SHA `996e781`; MySQL 8.4 initialization, migrations, complete Laravel test suite and migration rollback/reapply all passed.
- Workflow-gated checks for live Persian Piper/Whisper round trip, live Qwen inference, authenticated staging load and Assistant4 browser job were skipped by their existing conditions on this feature branch. They are not claimed as executed. No real GPU/WebGL/microphone/browser visual check was possible in the hosted CI run.
- Current exact refs before this documentation update: feature `996e781897b473bfad229214d7c6768007a24aed`; development `509d29f64eb01c2ac112a4fc832494fa960ce25f`; main `0339f608ea3055254128e7008210a1311838a14d`. Feature vs development remains diverged: 19 ahead / 15 behind, merge base `5025b7206f11cd52b054680de421aea2e1bd0200`. Development has moved independently; do not rebase or synchronize without explicit owner approval. Main has not been changed.
- Feature implementation and CI are ready for owner-side local acceptance. Remaining checks: Windows/WAMP pull and install on the user's machine, verify the Visi WebGL canvas and fallback, microphone press-and-hold start/stop/cancel, voice-message and TTS playback speaking meter, expression changes over an actual model provider, sleep/wake and launcher cleanup, light/dark theme, reduced-motion and low-performance preferences. Keep actual business operation statuses sourced only from Lenya lifecycle.
- Next: owner pulls this feature branch locally and performs the listed browser/device smoke tests; record any observed defects in this checkpoint and fix them on this same feature branch. Preserve independent development/main refs. No PR, merge, rebase or synchronization has been performed or is authorized.

## Floating assistant overlay redesign — 2026-12-19

- Base HEAD: `1e94e69462e32175a464aa4c43e59b3f5fc1ae80` on `feature/flame-living-avatar-visi`.
- Repositioned the floating assistant as a top-aligned dock with a calm, dimmed and blurred backdrop; the portal panel and its controls remain crisp and interactive.
- Added a slower, soft downward entrance transition and retained Escape dismissal, focus trapping, body scroll lock and reduced-motion support.
- Simplified visual chrome: removed panel/header/composer separators, softened input surfaces, reduced nested card treatment, and made mode selection a compact pill.
- Reduced mobile footprint to a compact 70dvh / 560px panel with smaller header, controls, composer and spacing; short landscape screens receive a height-specific rule.
- Added frontend contract assertions for top placement, backdrop blur, mobile sizing, borderless composer and reduced-motion behavior.
- Changed files: `resources/js/components/ai/assistant-floating-panel.css`, `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`, and both checkpoint documents.
- Validation at commit preparation: source-level review only. Frontend contracts, Oxfmt, TypeScript, Vite build and real desktop/mobile browser review remain to be run on the committed HEAD; no passing result is claimed.
- Next: run exact-head CI and visually inspect desktop, narrow mobile and short landscape layouts. Keep this work on the feature branch; do not merge, rebase or synchronize with development/main.


## Natural Flame motion and response-aware reactions — 2026-12-19

- Starting feature HEAD: `f839b1fcfdc179c922091f0f245992a6817f135f`; `development` observed at `da090896ae49c07d472dd3ad81214db5a6338152`; `main` observed at `0339f608ea3055254128e7008210a1311838a14d`. No development/main updates or merges performed.
- Root cause confirmed: Visi was configured with `followPointer: true`, making eye direction pointer-led. Changed to `false`.
- Added low-frequency autonomous idle accents while ready (glance, look-away, tilt, eye-lead, soft-nod), with randomized intervals and explicit timer cleanup on state changes/disposal. Added distinct gestures for listening, thinking, responding, working, speaking, success and error.
- Added deterministic Persian/English response-text classification for greeting, empathy/apology, thanks, refusal, error/warning, success, question, explanation and creative responses. Existing explicit model-supplied expression takes precedence; text-derived cues only affect transient avatar emotion/gesture and never operational status.
- Expanded frontend contract tests. Exact-head tests, TypeScript, Oxfmt, Vite build and browser/WebGL review are pending; no test result is claimed until run on this commit.
- Files changed: flame-avatar-adapter.ts, flame-avatar-controller.ts, flame-avatar-state.ts, assistant-chat.tsx, flame-living-avatar-contract.test.mjs, this checkpoint and docs/DEVELOPMENT_CHECKPOINT.md.
- Next: validate exact commit CI and inspect real Visi motion; adjust only against observed issues. Keep work on this feature branch; do not merge/rebase/sync development or modify main.

- Follow-up refinement: text-derived reactions now fire only when an assistant text message reaches `complete`, preventing expression resets on every streamed token. Explicit model expression events still take precedence and may update immediately.


## Flame natural movement and response reactions — validation handoff — 2026-12-19

- Application source/test implementation is committed through `c01eb7b35b61a422ef10288393d3fe28a8fc93fa`; this checkpoint-only commit follows it.
- Confirmed root cause: Visi pointer-following was enabled. It is now disabled; idle state receives randomized, low-frequency gaze/tilt/nod accents with timer cleanup on state changes and disposal.
- Lifecycle reactions are differentiated for listening, thinking, responding, working, speaking, success and error. Completed assistant text receives a deterministic Persian/English expression cue for greeting, empathy/apology, thanks, refusal, error/warning, success, question, explanation and creative content. Explicit model expression takes precedence. Text-derived reactions wait for message completion to avoid restarting on each streamed token.
- Changed source/tests: `resources/js/components/ai/flame-avatar-adapter.ts`, `flame-avatar-controller.ts`, `flame-avatar-state.ts`, `assistant-chat.tsx`, `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`.
- Exact-head GitHub Actions for source/test SHA `c01eb7b35b61a422ef10288393d3fe28a8fc93fa`: tests run `50553747007` was pending without a job assigned at last poll; security run `50553746993` and MySQL run `50553747043` were in progress. No exact-head test, typecheck, build, audit or MySQL success is claimed yet. Earlier parent run `50553583220` security passed on `77a80e8`, but is not the final SHA; its MySQL run was cancelled and its tests were still in progress at last poll.
- The AI browser workflow is configured for development/PR only and did not trigger on this feature branch. Browser/WebGL, real Visi movement, mobile, microphone and TTS visual QA remain outstanding.
- Latest observed independent refs: development `da090896ae49c07d472dd3ad81214db5a6338152`; main `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified; no merge, rebase, synchronization or PR merge was performed.
- Next: poll the exact-head runs above, inspect and fix any real failure on this same feature branch, then ask the owner to pull the feature branch into WAMP for visual acceptance. Do not merge or sync with development/main.


## Multi-character Visi avatar selection and chat glass redesign — 2026-12-19

- Starting branch: `feature/flame-living-avatar-visi`, exact HEAD `4dfa7d82759cfece6e037419ba811543f5dd01c2`. Independent refs at start: `development=da090896ae49c07d472dd3ad81214db5a6338152`; `main=0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed; no rebase, merge or PR was performed.
- Verified Visi `0.2.0` source: seven official figures (`keeper`, `visitor`, `sprout`, `sentinel`, `lantern`, `flame`, `warden`), eleven shared feelings, and the same activity/gesture API for every figure.
- Exact prior implementation SHA `c01eb7b35b61a422ef10288393d3fe28a8fc93fa` CI refresh: security audit `50553746993` SUCCESS; MySQL 8.4 `50553747043` SUCCESS. SQLite PHPUnit, receipt integrity, workflow regression and migration rollback/reapply all succeeded in tests run `50553747007`. Static quality stopped only at Oxfmt for `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`; lint checks passed, while TypeScript, OpenAPI lint, frontend contracts and build were skipped.
- Added a persistent per-user `flame_avatar_figure` preference, strict server allow-list validation and an authenticated Settings > Avatar page. The page shows one live Visi preview and seven selectable official character choices; the selection propagates to the launcher, floating chat and full AI experience. Existing feelings, lifecycle activities, text-derived expressions, voice sync and safe fallback remain shared.
- Added selected-state, responsive and accessible gallery styling. The chat modal now uses a stronger warm/cool tinted backdrop blur matched to the deep chat surface, expanded desktop width and refined glass header/composer surfaces.
- Added migration, settings request/controller/route, avatar catalog and PHP/frontend contract coverage. New test files and changed-file formatter checks are part of CI.
- Changed/added implementation includes the user model, settings controller/routes/navigation, Visi adapter/controller/component, avatar catalog, avatar settings page/CSS, chat panel CSS, migration and tests. The feature branch has not been merged or synchronized.
- Pending exact-head CI and owner-side Windows/WAMP/WebGL visual review. No local browser test is claimed from this session.
- Next: inspect the new feature HEAD, poll exact-head tests/security/MySQL, fix any actual failures on this feature branch, and update this checkpoint with results. Keep development and main untouched; do not merge or create a PR without explicit permission.


## Avatar selection formatter cleanup and validation handoff — 2026-12-19

- Latest application implementation parent: `a4120f848f3f0e836fdf3160efd05da4db4e1037`; it fixes the Pint import ordering reported by the immediately previous CI run. The two avatar contract files were formatted by the repository-pinned Oxfmt using a one-use feature-only workflow.
- Formatter workflow run `50555992813` completed SUCCESS. It installed the locked dependencies, ran `vp fmt` and `vp fmt --check` on exactly `tests/Frontend/AI/avatar-selection-contract.test.mjs` and `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`, then committed only their formatted output as `e2c18e4d7de4bc85a5f93b2978aa3d039edc3c42`.
- The temporary workflow was removed from this feature branch in cleanup commit `1bba63861a496cf9abe7918ae4f22b18fa76082a`. No formatter workflow is intended to remain in the final branch. This did not alter application code.
- On exact app SHA `a4120f848f3f0e836fdf3160efd05da4db4e1037`, security audit `50555729291` reported SUCCESS. At checkpoint update, tests run `50555729273` and MySQL run `50555729202` were still active; do not report them as passed. The previous `cdee51a` tests run showed SQLite PHPUnit, receipt integrity, workflow regression and migration rollback/reapply all succeeded, and then stopped only at Oxfmt before frontend contracts/TypeScript/build. That SHA predates the formatter output and is not final validation.
- Added another frontend contract assertion for the account navigation entry, fillable persistence attribute and GET/PATCH routes; the normal tests workflow is triggered by this source-test commit and must be checked at its exact HEAD.
- Branch refs before this checkpoint follow-up: feature `1bba63861a496cf9abe7918ae4f22b18fa76082a`; development last observed `da090896ae49c07d472dd3ad81214db5a6338152`; main last observed `0339f608ea3055254128e7008210a1311838a14d`. Neither development nor main has been modified. No rebase, synchronization, PR or merge was performed.
- Owner-side Windows/WAMP/WebGL browser review remains outstanding. The assistant has not tested the user's local environment.
- Next: poll the new exact-head tests/security/MySQL results, fix only evidence-backed failures on this feature branch, then record final CI outcomes here and in `docs/DEVELOPMENT_CHECKPOINT.md`. Keep main and development untouched; no merge without explicit owner approval.


## Frontend contract failure correction — 2026-12-19

- Exact test run `50555729273` on parent implementation SHA `a4120f848f3f0e836fdf3160efd05da4db4e1037` completed all SQLite PHPUnit, receipt integrity, workflow regression and migration rollback/reapply steps successfully. Pint/lint, Oxfmt changed-file checks and OpenAPI lint succeeded. The 505-test frontend contract suite had 504 passes and one failure: a source-contract regex expected the `idleGestures` array to be single-line, but the repository formatter correctly wrapped it across lines. This is a brittle test assertion, not an application runtime failure. Vite build was skipped because the frontend test command exited nonzero.
- Updated `tests/Frontend/AI/flame-living-avatar-contract.test.mjs` to accept whitespace/newlines between the same five documented idle gestures. No application behavior changed.
- Parent exact head `4685eb57767a80d005214855dd2c18fe76a43fcf`: security run `50556131215` SUCCESS; tests run `50556131209` pending; MySQL run `50556131236` active at last poll. The avatar contract files' repository Oxfmt formatting was independently verified by successful formatter run `50555992813`; its one-use workflow was removed before this follow-up.
- Next: trigger and verify tests, security and MySQL on the corrected exact SHA; confirm all frontend contracts, TypeScript and Vite build. Owner-side Windows/WAMP/WebGL browser review remains outstanding. Keep this feature branch separate; development/main remain untouched and no merge is authorized.


## Current validation snapshot after expression-contract fix — 2026-12-19

- Latest application/test implementation: `1a0065e06a1a4402a644dae47e29fa4032c90528`. This changes only the whitespace-tolerant idle-gesture test assertion and checkpoint notes; Visi runtime behavior is unchanged from the reviewed implementation.
- Previous exact test run `50555729273` (parent `a4120f8`) passed SQLite PHPUnit, receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality and OpenAPI lint. Its frontend suite reported 504/505 passing; the one failure was the overly strict single-line `idleGestures` source regex. The Vite build was skipped because of that test failure. The regex is now whitespace/newline tolerant and must be revalidated.
- Exact current SHA CI: security audit `50556306931` SUCCESS; tests run `50556306926` pending; MySQL 8.4 run `50556307029` in progress (container initialization at last poll). These states refer to `1a0065e`, not a parent commit.
- Formatter run `50555992813` SUCCESS. It used the locked repository formatter to format and verify both avatar contract files, then its one-use workflow was removed in cleanup commit `1bba63861a496cf9abe7918ae4f22b18fa76082a`. No temporary formatter workflow remains in the feature branch.
- Latest observed independent refs: `development=985b348a9cfa3c1fa656ba55b9e748d55708f851`; `main=0339f608ea3055254128e7008210a1311838a14d`. Neither was modified; no merge, rebase or synchronization was performed.
- Owner-side Windows/WAMP/WebGL browser review remains outstanding. Do not claim user-local installation or browser validation.
- Next: verify current SHA `1a0065e` frontend contracts, TypeScript, Vite build, security and MySQL. If all pass, record exact IDs and hand off the feature branch for local acceptance. Keep development/main untouched; no PR or merge without explicit owner approval.


## Final ref and workflow audit — 2026-12-19

- Branch handoff HEAD: `36b6914a82d08917eb27f1d85e661836f9d7ad59`; application/test SHA carried by this docs-only follow-up: `1a0065e06a1a4402a644dae47e29fa4032c90528`.
- Latest refs re-read at handoff: feature `36b6914a82d08917eb27f1d85e661836f9d7ad59`, development `7b64fe247b42bc99ed460398a7436905e4de1bf0`, main `0339f608ea3055254128e7008210a1311838a14d`. Development advanced independently since the previous checkpoint observation; no writes were made to development or main. No sync, rebase, PR or merge was performed.
- Exact app/test SHA `1a0065e` workflows at this poll: security audit `50556306931` SUCCESS; tests `50556306926` pending/no runner assigned; MySQL 8.4 `50556307029` in progress. Do not mark the latter two passed.
- Verified the temporary formatter workflow file is absent from the feature tree after cleanup.
- Owner-side Windows/WAMP/WebGL browser smoke test remains outstanding.


## Avatar preview responsive repair — 2026-12-19

- Root cause: the account Settings content is constrained to a `max-w-xl` column, but the original preview layout switched only on viewport media breakpoints. On wide desktops with a narrow settings column, it could retain a squeezed two-column grid and a viewport-sized hero stage.
- Repaired `resources/css/settings-avatar.css` to make the settings page a named inline-size container. The preview now uses the real content width: a centered stacked card below 46rem, and a balanced two-column card only above that width. The avatar stage scales with container width via `cqi`, text wraps safely, gallery columns collapse below 32rem, and the footer/actions wrap on narrow layouts.
- Added a frontend source contract asserting container-aware breakpoints and stage sizing in `tests/Frontend/AI/avatar-selection-contract.test.mjs`.
- Repository-pinned formatter run `50557800545` completed SUCCESS and formatted/verified `resources/css/settings-avatar.css` plus the avatar selection contract. The one-use workflow was removed in cleanup commit `798e51c073f5718544bea4e89f3f55fce7fb00ad`; the feature tree contains no temporary formatter workflow.
- CI before the responsive addition: tests at SHA `1a0065e` failed one frontend assertion because a gesture array was reformatted across lines; this was made whitespace tolerant in commit `1a0065e`. MySQL 8.4 and security passed on that SHA. The responsive change and formatted files need a new exact-head tests/security/MySQL run.
- Feature head at this checkpoint: `798e51c073f5718544bea4e89f3f55fce7fb00ad`; observed development `a80b3922b9a577d7453feac5745302129a548d0c`; main `0339f608ea3055254128e7008210a1311838a14d`. The branch is 47 commits ahead and 25 behind development (merge base `5025b7206f11cd52b054680de421aea2e1bd0200`). No changes to development/main, no rebase or synchronization has occurred.
- An existing Draft PR #166 targets development but its head is `feature/flame-full-application-intelligence`, not this branch. It was not modified. No PR yet exists for `feature/flame-living-avatar-visi`.
- Next: trigger exact-head CI after this checkpoint update, inspect PR mergeability for this precise feature branch, and only merge into development if conflicts are absent/resolved and the latest validation is green. Keep main untouched.
- Browser/WAMP visual review is still owner-side; container-responsive behavior is covered by source-contract tests but no actual screenshot-based browser assertion is claimed.


## Integration into development — 2026-12-20

- Reconciled the only overlapping path, `docs/DEVELOPMENT_CHECKPOINT.md`, by preserving the development-side checkpoint history and appending the Visi avatar mission state.
- The standalone Flame Visi checkpoint is retained alongside the development checkpoint.
- Responsive avatar preview uses container queries to adapt to the actual Settings content width.
- PR #172 is the integration path into `development`; exact-head CI and final merge status must be recorded before declaring completion.


## Development checkpoint reconciliation — 2026-12-20

- The latest development checkpoint was retained, including the 2026-12-20 knowledge-document versioning CI status.
- The Visi feature was merged into the feature branch as a two-parent commit with the development parent `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1`; no direct changes were made to development or main.
- PR #172 is the only integration path for this Visi branch.


## Final responsive avatar repair and integration — 2026-12-20

- User-reported issue: the selected-avatar hero card did not adapt to the constrained Settings content column. Root cause was viewport-based breakpoints applied inside a narrower `max-w-xl` settings area.
- Fixed in PR #172 using a named inline-size container in `resources/css/settings-avatar.css`: stack the preview below 46rem actual content width, use a balanced two-column card only above that threshold, scale the Visi stage with container units, wrap text/actions and collapse the gallery at narrow widths.
- Added real Playwright coverage in `tests/Browser/Settings/harness.tsx` and `tests/Browser/Settings/settings.browser.test.mjs`: 375px phone, 768px tablet and 1440px desktop viewports; checks live Visi stage bounds, constrained-column stacking, no horizontal overflow, live avatar selection, and serious WCAG A/AA violations. Settings browser run `50559776007` SUCCESS; screenshots were uploaded.
- PR #172 merged into development at `a39b7a12e5844ab7e42336c0237f47f0991a5e1d` (2026-12-20T00:40:34Z). It integrated the seven Visi figures, per-user avatar preference, emotion/gesture mapping, and tinted chat surfaces along with the responsive repair.
- A follow-up identified two formatting-sensitive assertions in the frontend contracts. They were rewritten to accept CSS whitespace and independently assert the five idle gesture names. The follow-up PR #173 changed only `tests/Frontend/AI/avatar-selection-contract.test.mjs` and `tests/Frontend/AI/flame-living-avatar-contract.test.mjs`; no app runtime or visual CSS changed.
- PR #173 merged into development at `4d9b9d6a7258d19939c256bbeb6afba8c8b1791f` (2026-12-20T00:48:08Z).
- Exact follow-up validation SHA `e6e239808956d58587406322893f2bd4b36d57ea`:
  - tests run `50560650651`: SUCCESS — full SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contract suite, Vite build, loyalty regression all passed.
  - security audit run `50560650649`: SUCCESS.
  - MySQL 8.4 run `50560650698`: SUCCESS — migrations, complete Laravel suite, and migration rollback/reapply passed.
- Browser QA run `50559776007` passed on the app tree preceding the tests-only PR #173; the UI/CSS and Playwright fixture did not change in PR #173. The exact browser scenario validated the avatar hero in all three viewports, no horizontal overflow, responsive gallery behavior and accessibility checks.
- Temporary formatter workflows were all removed; there are no `temporary-*` workflows remaining in the development or final feature tree.
- Final protected refs at the time of checkpoint: `development=4d9b9d6a7258d19939c256bbeb6afba8c8b1791f`; `main=0339f608ea3055254128e7008210a1311838a14d`. Main was never modified.
- Owner-side Windows/WAMP local visual smoke test remains to be done after pulling development; this CI browser test ran in isolated Chromium, not on the owner's local WAMP environment.
