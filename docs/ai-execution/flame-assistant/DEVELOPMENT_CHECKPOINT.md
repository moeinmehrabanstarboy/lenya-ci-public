# Flame AI Assistant — Development Checkpoint

**Updated:** 2026-12-16  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/flame-ai-assistant`  
**Base branch:** `development`  
**Verified base SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Current code status:** implementation in progress; no PR opened; no merge performed.

## Assignment

Integrate the owner-approved transparent Glyph Flame into Lenya's global AI launcher and align the existing `/ai` experience and floating chat panel with that visual identity. The final reference asset is `glyph_flame_energy_orbit_gentle_wakeup.html`. Preserve its sleeping eyes, gentle wake/blinks, travelling orbit, delayed halo, glyph flame, color cycle, microphone and voice waves.

## Repository state verified before implementation

- Repository and write access verified through GitHub.
- Read `AGENTS.md`, `docs/coordination/branch-governance.md`, and the root development checkpoint.
- The previous FAKI AI experience already provides authenticated chat, local runtime status, tools, memory, conversation history, text, voice-message and live-voice flows. Reuse these contracts; do not create a second AI runtime.
- The global launcher is `resources/js/components/ai/assistant-host.tsx`; its chat panel is `assistant-floating-panel.tsx`.
- The full experience is `resources/js/components/ai/lenya-ai-experience.tsx` with styles in the matching `.css` file.
- The existing AI page uses `AssistantChat`, `AssistantComposer`, `useAiChat`, `usePushToTalk` and `useLiveVoice`.
- Branch governance was updated first on `development` to register this owner-assigned, narrowly-scoped workstream. Those commits are part of the branch base; no application code was changed on `development`.
- Created `feature/flame-ai-assistant` from the exact latest `development` HEAD after the governance updates. GitHub compare reported identical refs (0 ahead / 0 behind).
- `main` was not modified.

## Completed

- [x] Verified current GitHub repository, branch and root checkpoint.
- [x] Registered the exact owner-assigned branch and scope in `AGENTS.md` and `docs/coordination/branch-governance.md` on `development`.
- [x] Created `feature/flame-ai-assistant` from the verified latest `development`.
- [x] Inspected the existing launcher, floating chat, AI page, chat component, composer, and final flame source.

## In progress / next

1. Port the final canvas flame into a reusable React component with cleanup, responsive sizing, reduced-motion handling, keyboard interaction, transparent background and the original wake/orbit/halo/mic timing.
2. Replace only the actual AI launcher MessageCircle icon in `assistant-host.tsx`; keep other message icons untouched.
3. Connect the flame microphone control to the existing voice-message composer and preserve its explicit user-initiated microphone permission flow.
4. Redesign the floating panel around the flame while preserving the existing `AssistantChat` backend and history.
5. Replace the old character visual in `/ai` with the flame while retaining navigation, tools, memory, all three chat modes and workspace scope.
6. Connect the flame's visual state to actual runtime, chat, voice recording, processing and speaking status, rather than decorative timers.
7. Add focused frontend contract tests and perform repository-supported type/build/contract/browser checks. Record only commands actually run and their actual results.

## Files expected to change

- `resources/js/components/ai/flame-assistant-visual.tsx` (new)
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/lenya-ai-experience.tsx`
- `resources/js/components/ai/lenya-ai-experience.css`
- focused tests under `tests/Frontend` and/or `tests/Browser`
- this checkpoint and `docs/DEVELOPMENT_CHECKPOINT.md`

## Test and validation log

- GitHub branch comparison at creation: `development...feature/flame-ai-assistant` — identical, 0 ahead / 0 behind.
- Automated code tests: not yet run (implementation not yet started).
- Browser/WAMP manual verification: not run.
- Security review: pending.

## Constraints / safeguards

- All feature implementation and its recovery records stay on `feature/flame-ai-assistant`.
- Do not commit implementation directly to `development` or `main`.
- Do not alter unrelated FAKI work, other assistant branches, non-AI MessageCircle icons or AI backend contracts.
- Do not use paid/external inference services or commit credentials.
- No hidden microphone activation; audio capture begins only through the user's explicit control.
- Preserve all existing branch refs. No force-push, reset, rebase or history rewrite.
- Do not open or merge a PR unless the owner explicitly requests that next step. Never merge without explicit owner approval.
- Keep `main` untouched.

**Exact next action:** implement the reusable React flame component from the final HTML reference, then wire it into the existing launcher and chat status callbacks.


## Implementation progress — 2026-12-16

**Last functional implementation commit:** `9554ff86166b694d24fd9f4316c72e9663cd0709`.

### Implemented on this branch

- [x] New reusable, transparent React canvas flame visual derived from the final owner-provided HTML.
- [x] Preserved the glyph fire, live color cycle, sleeping eyes, soft wake/blinks, travelling energy orbit, delayed halo and animated microphone waves.
- [x] Added animation cleanup, ResizeObserver cleanup, page-visibility pause/resume and reduced-motion behavior.
- [x] Replaced only the global AI launcher icon; unrelated MessageCircle icons are unchanged.
- [x] Floating flame opens the existing chat panel; clicking it again closes the panel and returns the flame to sleep.
- [x] Floating panel uses the existing AssistantChat and offers text, voice-message and live-voice modes.
- [x] Microphone under the flame now sends hold/release/cancel events to the existing usePushToTalk hook. Recording starts only from the user's press gesture; release finishes capture and uses the existing local transcription/submission path.
- [x] Runtime availability, chat sending, voice recording, transcription, live thinking/speaking and errors are forwarded to the flame's visual status.
- [x] Replaced the previous illustrated character in `/ai` with the same flame component; preserved the existing navigation and AssistantChat implementation.
- [x] Added six frontend integration contract tests and included them in `test:frontend:contracts`.

### Changed files

- `resources/js/components/ai/flame-assistant-visual.tsx` (new)
- `resources/js/components/ai/flame-assistant-visual.css` (new)
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css` (new)
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/lenya-ai-experience.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs` (new)
- `package.json`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`

### Actual validation state

- GitHub compare: feature branch is 16 commits ahead of its recorded `development` base and 0 commits behind at the last comparison before the microphone refinements. Re-check after checkpoint updates.
- Initial push-triggered `tests` / `security-audit` runs were cancelled by later pushes while implementation was still changing; they are not passing results.
- The latest microphone and contract-test commits have not yet been validated by a completed CI run.
- Browser/WAMP interaction, microphone permissions and laptop-local model behavior have not been manually verified.
- No tests are claimed as passed.

### Next actions

1. Re-check exact feature HEAD and compare against `development`.
2. Run the full push/PR checks on a stable head, including the dedicated AI browser/accessibility workflow.
3. Fix any concrete failures and rerun checks on the final exact head.
4. Update this checkpoint with actual results and prepare the feature branch for owner-side local testing.

**Governance:** no PR has been merged. Do not merge this branch or change `main` without explicit owner approval.


## Verification and handoff update — 2026-12-16

**Validated implementation HEAD:** `532f6f24b9c3b99238301a253583ad1ac6101b3b`  
**Feature base:** `development` at `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Latest GitHub compare at this validation point:** 49 commits ahead, 0 behind.  
**PR:** #159, draft, open, not merged.

### Full implementation scope confirmed

- Reusable canvas flame copied from the supplied final HTML behavior, preserving the glyph fire, blue/violet/magenta/red/orange color cycle, sleeping eyes, the gentle 2.38 s wake/blink sequence, 1.15 s travelling orbit, delayed halo, rotating energy rings, particles and microphone waves.
- Transparent background is preserved. The glow remains in the flame itself; the orbit's colored halo starts only after the orbit reaches its resting position.
- Reduced-motion handling now skips the animated wake/orbit, freezes rotating nodes, softens flame motion and disables CSS voice waves; renderer pauses offscreen tabs and releases its animation frame, observer and event listeners.
- Only the global AI launcher is replaced. Other chat/message icons are untouched. The full `/ai` page does not display a duplicate global launcher and begins in the sleeping state.
- Floating panel is RTL, responsive and glass-styled; retains the existing AI chat, text / voice-message / live-voice selectors, history and existing routes.
- Flame microphone pointer/keyboard hold and release are bridged into the established `usePushToTalk` hook. The composer selects voice-message mode before recording starts, and the actual permission/error path remains with the existing hook.
- Real runtime readiness, initial loading, chat sending, voice capture/transcription, live thinking/speaking and error states propagate to the visual flame.
- No second AI runtime, new API or new permission path was introduced.

### Changed application and test files

- `resources/js/components/ai/flame-assistant-visual.tsx` (new)
- `resources/js/components/ai/flame-assistant-visual.css` (new)
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css` (new)
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/lenya-ai-experience.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs` (new, six contracts)
- `package.json`
- root and detailed checkpoints

### Actual CI results at validated implementation HEAD

**Passed**
- `assistant-4-validation`: owned frontend formatter and remaining scoped checks — success.
- `assistant1-core-validation`: AI Core static/frontend checks — success.
- `assistant1-core-validation`: AI Core SQLite regression tests — success.
- Security audit (push and PR) — success.
- `assistant1-non-moadian-review`: non-Moadian feature suites on SQLite — success.
- `wamp-ai-setup-validation`: PowerShell and WAMP setup/contracts — success.
- `assistant-2-validation`: static quality (PHP, ESLint, TypeScript, Oxfmt) and security jobs — success.

**Still running / not yet confirmed**
- `ai-browser-validation`: real Laravel AI browser and approval lifecycle; currently reached Assistant 4 browser/accessibility tests, no final conclusion captured yet.
- `ai-persian-voice-validation`: live Piper + Faster-Whisper round trip; dependency setup has not completed in the last poll.
- Full `tests` push/PR quality workflow; current PR quality job has started, no final conclusion captured yet.

**Infrastructure failures, not application test failures**
- MySQL and payment workflow jobs fail during container initialization, before checkout or test execution. The CI log identifies Docker image/container pull authentication/rate-limit setup as the blocker. Their dependent migrations/payment tests therefore did not execute.
- Do not record those jobs as application tests passing.

### Design references consulted

- Apple HIG — Motion: https://developer.apple.com/design/human-interface-guidelines/motion
- Apple HIG — Accessibility: https://developer.apple.com/design/human-interface-guidelines/accessibility
- OpenAI Voice experience: https://help.openai.com/en/articles/20001274-chatgpt-voice
- Raycast settings / keyboard-first quick access: https://manual.raycast.com/settings

Applied decisions: keep custom motion purposeful and gesture-consistent; let users cancel; communicate runtime state through more than motion alone; honor reduced-motion settings; keep text and voice modes inside the same conversation experience.

### Remaining work / owner acceptance

1. Poll the current browser, live Persian voice and PR quality checks; address any concrete new failure.
2. Run the final tests again if code changes are required and refresh this checkpoint with their exact results.
3. Manual acceptance on the owner's local WAMP machine remains necessary for visual fit, real microphone permissions, local Qwen/Ollama availability, conversation continuity and small-screen layout. CI's WAMP setup contract passing does not substitute for this local acceptance.
4. Once the branch is ready, owner may pull `feature/flame-ai-assistant` for local testing. Do not merge this PR unless explicitly requested.

### Governance confirmation

- Implementation stayed on `feature/flame-ai-assistant`.
- Its base remains the latest recorded `development` commit `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`; no commits were made to `main`.
- PR #159 is draft/open and unmerged.
- No branch was merged, rebased, force-pushed, deleted or history-rewritten.


## Floating FAKI modal and flame visual refinement — 2026-12-16

### Current source state
- **Branch:** `feature/flame-ai-assistant`
- **Application/test code HEAD:** `f7da6c89209de9df0199fb38cb858c061cdafecf`
- **Base:** `development` at `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- **PR:** #159, Draft, open, not merged.
- **Compare at this checkpoint:** 93 commits ahead of `development`, 0 behind.

### Work completed
- Flame slightly enlarged; launcher composition now gives the flame/orbit and microphone dedicated vertical breathing room, including a mobile-specific layout.
- Rebuilt both eyes from one mirrored canvas path, adjusted their position and proportions for launcher/hero sizes, refined the cool-white/cyan iris treatment, and added a calm curved sleeping expression. Existing wake/sleep animation lifecycle remains.
- Floating assistant is rendered through a React portal attached to `document.body`, with a full-viewport dim/blur overlay and a high stacking layer so it covers the application navbar, menu and page elements.
- Dialog is centered with safe-area padding on mobile and desktop, body scroll is locked while open, Escape closes it, and keyboard focus is constrained to the modal.
- Removed the duplicate toolbar from the floating chat only. The standalone `/ai` page retains its normal toolbar and features.
- Message history uses the available panel height; the composer starts at one line and expands as text is typed, with internal scrolling after its 176px limit.
- Added frontend contract coverage for modal stacking/centering, toolbar visibility, responsive flame/eye geometry, and the expanding composer.

### Files changed in this refinement
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `resources/js/components/ai/flame-assistant-visual.css`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

### CI and test evidence
- At preceding candidate `d712af1024c219196b51211b9ffe10339009d888`, security audit completed successfully (run `49912044970`); the full SQLite test workflow and dedicated AI browser/voice/WAMP workflows were still running when newer commits superseded that candidate.
- Candidate `9a65fe144b3d155fcce0635b25f9369ef4183014` exposed Oxfmt differences in changed AI files. Those formatter diffs were applied in subsequent commits (`56f40cf`, `656d0cc`, `c6b346f`, `746462b`), and the adaptive-composer contract was corrected to assert `textarea.scrollHeight`.
- **Current code HEAD `f7da6c89209de9df0199fb38cb858c061cdafecf`:** push-triggered `tests` run `49912909516` pending; `operations-mysql` run `49912909557` queued; `security-audit` run `49912909694` pending at the last poll. These are not passes yet.
- No local WAMP/browser execution was available from this environment. Owner-side visual acceptance, mobile positioning, actual local model availability and microphone permissions remain unverified.

### Next action
1. Poll the three workflows for exact HEAD `f7da6c89209de9df0199fb38cb858c061cdafecf`; fix any actionable failure and rerun checks on the final head.
2. Confirm dedicated FAKI browser, TypeScript/build, frontend-contract, responsive visual and AI voice checks on the final head.
3. Refresh this checkpoint and the local handoff with final CI results.
4. Owner can then pull `feature/flame-ai-assistant` for WAMP testing. Do not merge PR #159 without explicit permission.

**Governance:** edits remained on `feature/flame-ai-assistant`; `development` and `main` were not changed. PR #159 remains Draft/open/unmerged.


## Audio and live-voice contrast refinement — 2026-12-16

### Source state
- **Branch:** `feature/flame-ai-assistant`
- **Application/test code HEAD:** `b8fc38b3c8ab7b29f351a71be2c824ec55eff8f9`
- **Base:** `development` at `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- **PR:** #159, Draft, open, not merged.
- **Compare before this checkpoint:** 101 commits ahead, 0 behind.

### Work completed
- The floating dialog now carries its own `.dark` root class. This matters because the dialog is rendered in a portal under `document.body`, outside the application's normal dark-theme wrapper; Tailwind dark variants now apply inside the portal.
- Audio-message bubbles have separate, high-contrast user/assistant surfaces, readable status text and native audio controls configured for dark color-scheme.
- Voice-message mode has a distinct blue/cyan identity; recording switches to a clear rose/red state, and transcription/requesting gets a violet state.
- Live-voice stage has a dedicated dark-blue surface and readable foregrounds, with cyan for ready/listening, rose for user recording and violet for FAKI speaking/thinking. Transcript editor, stage labels and action buttons have explicit high-contrast colors.
- Added stable data attributes for experience mode, recorder status, live-voice status and audio message role so styles target the actual interaction state.
- Added regression contracts for audio message surfaces, native player scheme and live/recording state colors.

### Files changed in this refinement
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/assistant-message.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

### Validation state at last poll for exact code HEAD
- `tests` push run `49913667007`: pending.
- `operations-mysql` push run `49913666832`: queued.
- `security-audit` push run `49913666914`: in progress.
- PR validation: browser run `49913680170` in progress; AI Persian voice run `49913680248` queued; FAKI frontend and responsive/MySQL jobs in run `49913680255` queued; Assistant 4 formatter run `49913681668` queued; payment run `49913680323` in progress.
- These results are not passes yet. No local browser/WAMP or actual-screen color acceptance is claimed.

### Next action
1. Poll the current code SHA workflows and address any formatter, frontend-contract, TypeScript, build, browser or visual failure.
2. Update this checkpoint and local handoff with results from the final tested head.
3. Keep PR #159 Draft and unmerged until the owner explicitly directs otherwise.

**Governance:** this work remains on `feature/flame-ai-assistant`; `development` and `main` were not changed.


## Inner toolbar removal and compact composer — 2026-12-16

**Latest code candidate:** `2ca0c47a6018fbdccbdaa070c6d49757996c3def` on `feature/flame-ai-assistant`.

### Completed
- Set `hideHeader` on the full `/ai` page AssistantChat, matching the floating-panel implementation. The repeated model-status toolbar, scope selector, refresh, memory, forms, history and new-conversation controls are no longer rendered inside this chat surface.
- Preserved the outer floating panel identity/mode/close header; this is a separate header and was not in the supplied redundant toolbar.
- Reduced welcome top offset from a fixed 96px to a responsive clamp to use the message viewport more effectively.
- Refined composer with a smaller translucent surface, 40px initial textarea, 144px auto-grow cap, internal textarea scrolling, 36px mic/send buttons and smaller helper text.
- Existing text send, keyboard shortcuts, microphone hold/release, audio-message and live-voice state paths were retained.
- Updated `tests/Frontend/AI/flame-assistant-contract.test.mjs` to cover both header suppression paths and the responsive composer.

### Commits and files
- UI commit: `3682f996911a0467840608110302c83a12edec6d`.
- Test-regex correction: `b340c078da6abb249717b91a5fa07d4e9b564185`.
- Oxfmt correction: `2ca0c47a6018fbdccbdaa070c6d49757996c3def`.
- Files: `resources/js/components/ai/lenya-ai-experience.tsx`, `resources/js/components/ai/assistant-composer.tsx`, `resources/js/components/ai/assistant-floating-panel.css`, `resources/js/components/ai/lenya-ai-experience.css`, `tests/Frontend/AI/flame-assistant-contract.test.mjs`.

### Validation status
- Fifteen focused static source assertions passed when reviewing the changed contract/source.
- Current exact-head jobs at time of this update: `tests` run `49922741119`, `operations-mysql` run `49922741106`, `security-audit` run `49922741048` — still running; check final outcomes before calling this slice CI-complete.
- Earlier candidate `3682f99` had a malformed regex in its new test; fixed in `b340c07`. The b340 candidate exposed one Oxfmt formatting issue in the test file; fixed in `2ca0c47`.
- Older AI browser run `49916609888` failed on fixture composer mounting and has not been rerun against this code. Current `tests` push workflow skips its Assistant4 browser job because the branch is not in that workflow's allowlist.
- Manual WAMP, microphone permission and local Qwen/Ollama tests are still pending.

**Governance:** feature work only on `feature/flame-ai-assistant`; latest verified `development` SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed; PR #159 remains Draft/open/unmerged.


## Focus keyboard contract correction and validation — 2026-12-16

**Application/test code commit:** `540fcf7db37f47558c0f137af5233439434e289d` on `feature/flame-ai-assistant`.

- Updated the old Assistant4 frontend contract to assert the real `handleKeyDown` keyboard listener in the floating modal. The prior assertion referenced `closeOnEscape`, which is not the callback name used by the current panel.
- The contract verifies initial composer focus, focusable controls and disabled-state filtering, Escape handling, focus wrapping at first/last item, cleanup listener registration, and focus restoration to the launcher.
- Exact-head CI: security run `49925016145` passed. Tests run `49925016077` was still in full SQLite PHPUnit stage; MySQL run `49925016084` was still in the complete Laravel/MySQL suite. Await final outcomes.
- The earlier `ca2c9d4` frontend contract run exposed the stale listener-name assertion; corrected on `540fcf7`. The current tests workflow skips AI browser validation for this branch; previous browser fixture failure `49916609888` is still not revalidated.
- Toolbar removal and compact composer changes remain as recorded above; application code was not changed in this focus-test correction.
- PR #159 remains Draft/open/unmerged. `development` and `main` were not changed.

**Next:** finish exact-head CI, then owner-side isolated WAMP/browser acceptance before merge review.


## Exact-head CI results — 2026-12-16

**Application/test code:** `540fcf7db37f47558c0f137af5233439434e289d`.

- Tests run `49925016077`: **success** — full SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality/format check, OpenAPI lint, frontend contracts, build, and SQLite loyalty regression.
- MySQL run `49925016084`: **success** — MySQL 8.4 migrations, full Laravel suite and rollback/reapply.
- Security audit `49925016145`: **success**.
- AI browser validation remains open: the Assistant4 browser job was skipped on this feature branch; older run `49916609888` failed to find the fixture composer. Local browser/WAMP acceptance is required.
- PR #159 remains Draft/open/unmerged; `development` and `main` are unchanged. No merge authorized or performed.

**Next:** user-side isolated preview and manual visual/mic/local-model acceptance.


## Persistent flame launcher and angular visor eyes — 2026-12-16

### Source state
- Branch: `feature/flame-ai-assistant`.
- Parent HEAD before this change: `39b73b49e355f9cff4211c9282d9db84e26fe506`.
- PR #159 remains Draft/open/unmerged and targets `development`.
- This update does not modify `development` or `main`.

### Changes
- The same flame launcher is now rendered inside the floating dialog overlay while the dialog is open, at the same fixed viewport coordinates as the normal launcher (bottom-right). It is layered above the panel and backdrop.
- Clicking that flame invokes the existing close/toggle path, closes the dialog and restores the application without requiring the header X button. The X button, Escape and backdrop dismissal remain as fallbacks.
- The dialog's accessible root now contains both the chat panel and the flame launcher; the keyboard focus cycle includes the launcher so the visible close control is reachable by keyboard as well.
- The backdrop blur is painted by a non-interactive pseudo-layer, not the overlay ancestor, so it does not capture fixed-position descendants or shift the launcher's established position.
- Replaced rounded white cartoon eyes and circular pupils with narrow angular cyan visor slits, sharper brow geometry and matching sharp sleeping eyelids. Wake/sleep timing and reduced-motion behavior are preserved.
- Added regression contracts for the persistent launcher, focus containment and the angular eye treatment.

### Files changed
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`
- `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/ai-execution/flame-assistant/DEVELOPMENT_CHECKPOINT.md`
- `docs/ai-execution/flame-assistant/LOCAL-TESTING-HANDOFF.md`

### Validation
- Source transformation guards passed: all expected change anchors were found and rewritten.
- Repository Node contract suite, Oxfmt, TypeScript/Vite build and GitHub CI: pending on the resulting branch commit.
- Manual Windows/WAMP visual test remains necessary to confirm the launcher stays at the exact familiar screen position with the owner’s page chrome and zoom settings.

### Next action
1. Run the new exact-head tests and formatting/build checks; fix any real failure on this branch.
2. On WAMP, open FAKI, close it by clicking the flame in the bottom-right, then reopen it. Verify the flame stays at its established bottom-right position, is not dimmed by the backdrop, and both pointer and keyboard focus work.
3. Keep PR #159 Draft and unmerged until the owner explicitly decides otherwise.


## Fixed launcher baseline while the dialog is open — 2026-12-16

- Follow-up to the persistent-launcher change: the launcher microphone rail is collapsed while the modal is open. This keeps the canvas stage at the same fixed bottom-right viewport coordinates and prevents the expanded voice control from lifting the flame by its own height.
- The standard composer and the three in-panel modes remain available; the launcher microphone remains available again when the panel closes.
- The visibility prop is accessibility-aware: the hidden launcher mic is removed from keyboard focus and the accessibility tree while the dialog is open.
- Parent HEAD: `4bdeb3c4f8a2c344970924d237e39448f72556e0`. Exact resulting branch HEAD and CI conclusions are recorded after the update.
- Manual WAMP visual acceptance is still required for actual viewport/safe-area behavior.


## JSX formatting and launcher layer contract — 2026-12-16

- Normalized the AssistantLauncher JSX indentation after the two UI slices and replaced the conditional utility-class string with an explicit numeric zIndex style (2 above the modal while open, 80 in its normal closed state).
- Added a stable frontend contract for the open/closed launcher stacking level.
- Source parent: e93d94d71abb7e89aea3a3304fc02fbc8a8ce944.
- Exact-head formatting, frontend contracts, build, MySQL and security validation remain pending on the resulting commit. Earlier exact-head CI from 540fcf7 is green but does not validate these changes.
- Manual WAMP visual acceptance remains open. PR #159 remains Draft/open/unmerged; no changes to development or main.


## Latest recorded state — 2026-12-16

- Feature branch: feature/flame-ai-assistant.
- Latest application/test code commit: 1fcb3cbfed62b4ea5d535e696538e20ed281a354.
- Changes since 39b73b49: persistent flame launcher in the floating modal, accessible dialog/focus scope including the launcher, blur pseudo-layer, angular cyan visor eyes, launcher microphone rail collapsed while open to preserve exact flame position, normalized JSX formatting and expanded regression assertions.
- Exact-head CI snapshot for code commit 1fcb3cbfed62b4ea5d535e696538e20ed281a354:
  - tests run 49936204764: pending (the prior run on e93d94d is still executing quality/SQLite PHPUnit; this latest run has not started its quality job yet).
  - operations-mysql run 49936204730: in progress.
  - security-audit run 49936204766: success.
  - AI browser validation remains skipped by the branch filter; do not treat as passed.
- Manual Windows/WAMP visual and interaction acceptance is still outstanding. Required acceptance: flame remains at bottom-right at the same position while FAKI is open; clicking it closes the panel; X/Escape/backdrop remain available; the visor eyes read clearly at launcher size.
- Governance: PR #159 remains Draft/open/unmerged and targets development. development SHA e83adac55c9f29788949b6dc11d39f3e59a690e9 and main SHA 6f878f5185a94fc7e0757593202f8948fccdd7bd were unchanged in this review. No merge or main/development write was performed.
- Next: wait for exact-head tests and MySQL run conclusions; repair only concrete failures on feature/flame-ai-assistant; then pull the latest feature branch into the owner's local checkout for WAMP confirmation. Never merge PR #159 without explicit permission.




## FAKI wake/sleep transition refinement — 2026-12-17

**Application/test commit:** `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` on `feature/flame-ai-assistant`.

### Implementation
- The floating panel and flame launcher are now kept mounted in the same portal tree. Opening/closing changes visibility and interaction state instead of unmounting and recreating the canvas; the flame can therefore finish its wake and sleep animation without a visual reset.
- Opening the panel animates the backdrop and panel with opacity/transform transitions; closing reverses them smoothly. The flame remains fixed in its established bottom-right position and above the panel.
- Keyboard Escape, backdrop and X close paths remain available. While closed, dialog semantics, focus handling and body scroll locking are inactive; the hidden panel is inert and excluded from accessibility navigation.
- Reduced-motion preferences use short transitions; canvas animation still respects the existing reduced-motion behavior.
- Wake sequence now reaches the awake state over about 1.22 seconds and sleep eases over 820ms.
- Eye geometry is larger and more legible at launcher size, with a higher-contrast cyan visor edge, defined inner aperture/core and a sharper sleeping eyelid.
- Backdrop blur is lighter to reduce the transition's rendering cost.

### Files changed
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/flame-assistant-visual.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`

### Validation snapshot
- GitHub Actions for code commit `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` at checkpoint creation: tests run `49937789489` — in progress; operations-MySQL run `49937789412` — in progress; security-audit run `49937789488` — in progress.
- No exact-head job is reported as passed until GitHub reports success.
- Dedicated AI browser automation remains unverified on this branch; owner-side WAMP interaction/visual acceptance is still required.

### Governance and next action
- PR #159 remains Draft/open/unmerged and targets `development`.
- Last verified `development` SHA: `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` SHA: `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed.
- Poll exact-head CI, repair only concrete failures on this feature branch, then update the owner's isolated WAMP preview for manual acceptance. Never merge without explicit owner approval.


## SSR-safe persistent portal follow-up — 2026-12-17

**Application/test correction:** `6f763a70ca20eced49172495770460d73fbb445a`.
- Added a client-mount readiness guard before creating the `document.body` portal. This preserves the always-mounted flame/panel behavior after hydration while avoiding a server-render reference to `document`.
- Added a static regression assertion for the hydration guard.
- Exact-head push workflows: tests run `49937995553` pending; operations-MySQL run `49937995456` pending; security-audit run `49937995525` in progress. Recheck their completed conclusions before reporting.
- The previous code commit `b2fb20f7c73ae13eb9ad62aa3e6af3964a9f9f2b` had full tests and MySQL runs still executing at last poll; its security audit passed. It is superseded by this correction.
- Manual WAMP visual/interaction acceptance and dedicated AI browser validation are still not completed.
- PR #159 remains Draft/open/unmerged. `development` and `main` remain unchanged.


## Final focus-contract alignment for SSR-safe portal — 2026-12-17

- Test-only follow-up commit: `314d39b016b51600fdbea41618bc9022246719ed`.
- Updated the frontend contract to assert the current focus-effect guard `if (!open || !portalReady) return;` after the client-hydration safeguard was introduced.
- This commit contains no application behavior change; the animation and persistent portal code remain at `6f763a70ca20eced49172495770460d73fbb445a`.
- Exact-head push workflows for `314d39b016b51600fdbea41618bc9022246719ed` had not appeared in the Actions listing at the time of this checkpoint update. The previous application commit's runs: tests `49937995553` pending; MySQL `49937995456` in progress; security audit `49937995525` success. Check the latest head for newly registered workflows before reporting final validation.
- PR #159 remains Draft/open/unmerged. Latest verified `development` SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9`; `main` SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd`. Neither branch was changed.
- Manual WAMP acceptance and AI browser validation remain open.


## CI poll update — 2026-12-17

- Exact application/test commit: `314d39b016b51600fdbea41618bc9022246719ed`.
- Security audit run `49938160244`: **success**.
- Tests run `49938160324`: **in progress**; quality job `153919310655` is currently running the full SQLite PHPUnit suite. Purchase/workflow/migration checks, static quality, OpenAPI lint, frontend contracts and build have not started yet in this job.
- MySQL run `49938160212`: **in progress**; MySQL 8.4 migrations are currently running. Complete Laravel suite and rollback/reapply checks have not started yet.
- AI browser job is **skipped** by branch filter, so it remains an owner-side WAMP acceptance item.
- At this poll, no test or MySQL conclusion is available. Do not mark the branch CI-complete yet.
- No branch governance changes: PR #159 remains Draft/open/unmerged; development SHA `e83adac55c9f29788949b6dc11d39f3e59a690e9` and main SHA `6f878f5185a94fc7e0757593202f8948fccdd7bd` remain unchanged.


## Synchronization and browser QA recovery — 2026-12-17

- Feature source HEAD before synchronization: `9f106e97a4fa4faa1fe62120a8648acc72931a75`.
- Latest development HEAD merged into the candidate: `8a1e3cb34df6353b6d6f3d6cf56e535425a8da96`.
- Development has 74 commits since the prior Flame base `bb76ade874a4b9d08e62ba0cee5b72af07856ae3`; all Hospitality/Reservation lifecycle implementation, tests, migration, scheduler, and performance documentation are retained.
- Both overlapping files were reconciled: `docs/DEVELOPMENT_CHECKPOINT.md` preserves the full append-only histories from both branches; `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` combines the development-side Hospitality refresh/folio tests and the feature-side focus-management assertions.
- Browser QA failure on prior candidate `3012ee1cfdc0d3780e51f5d37a50b35305b9b1f4` was a stale fixture locator/name assumption: the test queried a duplicate composer ID globally although the full AI page and hidden floating panel are both mounted in this fixture; it also expected the hidden label text despite the textarea's explicit accessible name `نوشتن پیام برای فاکی`. The test now scopes to `.lenya-ai-experience__chat-panel` and uses the actual textbox accessible name.
- Latest pre-sync validations on `3012ee1`: SQLite full suite/build/contracts/static/OpenAPI/loyalty success; security success; core AI SQLite/static checks success; non-Moadian success; payment success; live Persian Piper/Whisper/WebSocket replay-protection success; FAKI frontend/type/contracts/build, 1680x936 visual SSIM, private-voice isolation and MySQL 8.4 voice/chat tests success. Browser validation failed only for the fixture assumptions above.
- Full MySQL 8.4 operations suite was still running at synchronization time. Re-run all affected CI on the synchronized candidate before merging.
- Owner-side Windows/WAMP visual test, microphone permission and local Qwen/Ollama inference are still outstanding.
- `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

**Next:** complete CI on the synchronized candidate, fix any remaining actual failures, then merge PR #159 into `development` using the verified head SHA.


## Latest development synchronization — 2026-12-17

- Feature source immediately before synchronization: `ca31f58b4a973a2c6ccb49684f5da2e8ccf972b9`.
- Latest development incorporated: `e6c1c17d56ab5e86c1cedae1afa7f201335f1dd4`.
- Two-parent synchronization commit on this feature branch: `291b6036d80bac308de8773845f3f595f233f5af`; first parent is the Flame feature and second parent is latest development.
- Development-side paths explicitly retained: `app/Http/Controllers/Workspaces/ShowWorkspaceBranchesController.php`, `resources/js/pages/workspaces/branches/index.tsx`, and `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`.
- Root checkpoint histories were merged append-only from the common ancestor; no development or feature history was discarded.
- PR #159 now targets the current development tip. The compare is `ahead 180 / behind 0`, and GitHub reports the PR mergeable after synchronization.
- The latest development change includes the merged branch-management UI and its tests/checkpoint. `main` remains unchanged at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.

## Browser QA findings and current candidate — 2026-12-17

- The full Assistant 4 browser/accessibility job succeeded on candidate `c013120d8a896add42a98c795e2c2166a721e152`.
- The first real action/form browser attempt revealed the isolated QA server's 30-request AI throttle was exhausted by the single full-flow test. Only the Laravel test-server step in `.github/workflows/ai-browser-validation.yml` now sets `AI_RATE_LIMIT_PER_USER=120`; the production default (30) is unchanged.
- The form lifecycle now validates an approved update of the branch created by the preceding step, rather than trying to create a second branch in a quota-limited workspace. It checks that preview does not mutate data, then verifies persistence after explicit approval and execution.
- The real API browser test now navigates with Playwright's `domcontentloaded` event (and explicit 60-second timeout) and separately waits for the required UI controls; this avoids the observed flaky wait for the full `load` event while Vite optimizes dependencies.
- Candidate `c013120` passed WAMP setup/contracts, Core AI, Non-Moadian, security, payment and several frontend/visual suites; its API browser navigation still timed out. That test correction is included in `291b603`.
- **Current validation target:** the final documented candidate produced after this checkpoint update. Do not mark CI complete until the full SQLite, MySQL 8.4, security, real API/action browser, frontend/type/build, WAMP-contract and dependent feature workflows finish successfully.
- Owner-side Windows/WAMP visual review, microphone permission and local Qwen/Ollama inference remain manual acceptance items.
- PR #159 is open, ready for review, not yet merged. Owner has explicitly authorized this specific merge into `development`; no authorization exists to merge anything into `main`.

**Next:** complete CI on the documented candidate; fix only evidence-backed failures; then merge PR #159 into the current `development` SHA and verify the resulting merge commit.

## Final merge and CI verification — 2026-12-17

- PR #159 merged successfully into `development`.
- Feature head: `28d46c5392e4522cffc6f073928e1f8f06666c3b`.
- Latest development baseline integrated: `e6c1c17d56ab5e86c1cedae1afa7f201335f1dd4`.
- Verified merge commit: `2d0c1ea66f7355d1d7625806d95c84475ac6a1bf`.
- Final current-head CI is green across SQLite, MySQL 8.4, security, payment, AI browser/API/form lifecycle, WAMP setup/contracts, Persian voice/WebSocket, Assistant 2, FAKI, Juliet, Core AI and Non-Moadian.
- Exact run identifiers and detailed suite results are recorded in `docs/DEVELOPMENT_CHECKPOINT.md`.
- `main` remains untouched at `6f878f5185a94fc7e0757593202f8948fccdd7bd`.
- No merge, rebase or direct update was performed on `main`.

### Manual acceptance still required

The repository has been merged and CI-tested, but the user's own Windows machine has not been accessed from this session. The remaining local checks are: visual review of the Flame launcher/panel on WAMP, microphone permission and audio capture, and local Ollama/Qwen inference. The current WAMP database must remain intact; do not copy it into a new preview database or run destructive migrations.

**Local branch update:** follow the PowerShell handoff in `LOCAL-TESTING-HANDOFF.md` to fast-forward `C:\\wamp64\\www\\lenya` to `origin/development`.

## Launcher drag, expression and ember treatment — 2026-12-17

- Added persistent free-position Drag & Drop to the floating Flame launcher; the browser stores the last location and restores it after reload/navigation. Movement is clamped so the launcher stays within viewport margins. Pointer capture keeps a simple click working, and a completed drag cannot accidentally open the assistant.
- Added Alt + arrow keyboard movement (Shift for a larger step) and a restrained wiggle while dragging; reduced-motion users do not receive the wiggle.
- Replaced the heavy angular visor with two smooth cyan light slits and a minimal highlight, keeping wake/sleep behavior intact.
- Replaced the fixed glyph matrix with rising ember glyphs. Characters are emitted close to the flame core, travel upward, fan out laterally, rotate slightly, then shrink and fade.
- Updated the frontend contract test. Exact-head CI and owner-side WAMP visual acceptance are pending; do not infer success before those results are available.


### Drag affordance follow-up — 2026-12-17

- Launcher-specific drag title/keyboard hints are omitted from the non-draggable full-page hero variant.
- The frontend contract checks `touch-action: none` against the visual CSS file.


### Real-browser drag acceptance — 2026-12-17

- Added Playwright coverage for moving the floating flame, click suppression after drag, persisted localStorage coordinates, reload restoration and normal click activation after repositioning.
- Exact-head CI is pending; WAMP desktop/mobile visual acceptance remains owner-side.


### Frontend assertion correction — 2026-12-17

- The keyboard shortcut assertion now checks the FlameVisual source, not the launcher host, matching the runtime declaration.


### Playwright reload fixture correction — 2026-12-17

- Corrected the drag persistence test's reload sequence: Inertia rewrites the fixture URL to `/dashboard`, so the test restores the static fixture URL with `launcher=true` before the full document reload.
- This addresses a test harness routing issue; verify the drag/reload assertion again on the resulting exact commit.


### Static-quality cleanup — 2026-12-17

- Removed the now-unused `flameTime` variable left behind after the old glyph matrix was replaced by the ember particle stream. This resolves the single `eslint(no-unused-vars)` failure seen on the first full exact-candidate quality run.
- Re-run static checks, frontend contracts/build, and exact-head CI after this change.
- Browser regression evidence on the immediately preceding app-code candidate: all 13 Assistant 4 browser/accessibility tests passed, including the drag/reload/click scenario; the real Laravel AI API and action/form lifecycle tests passed. Security and Persian voice workflows passed. MySQL full suite and the overall tests workflow were still pending/in progress at checkpoint time.


## Current development/WAMP handoff — 2026-12-17

- Application HEAD: `80edf02be98feafc30e96ca14b8326f47430119c` on `development`.
- Removed obsolete `flameTime` after CI static quality found the no-unused-vars warning. Drag implementation, simplified eyes and ember particle stream are present at this HEAD.
- The previous exact app candidate passed 13 browser/accessibility tests including drag persistence, real Laravel AI API/form/action lifecycle, Persian voice and security. The MySQL 8.4 full suite passed on the prior candidate. The exact-head test workflow following the lint cleanup was in progress at the time this note was written; confirm its conclusion before treating the full build as green.
- The owner should fast-forward the existing `C:\\wamp64\\www\\lenya` checkout from `origin/development` using the clean-tree guard and `git pull --ff-only` in `LOCAL-TESTING-HANDOFF.md`. Do not clone over the existing project, overwrite uncommitted changes, switch `main`, or alter the local database.
- Manual WAMP drag/touch/viewport/reload testing remains pending. Exact local acceptance result and local HEAD should be recorded after the owner tests.


## Flame launcher inertia and wall-bounce physics — 2026-12-17

- Implemented on `development` from the previously verified persistent drag-and-drop launcher.
- Commit sequence: `d137454c76d2f97dcc5d20d0ca61aee5d35058d4` (velocity sampling and inertia), `7cb31aa13e3383ae8c78d202ee19c9838fe304a4` (cancel active throw when grabbed), `2c3f23eb5af2e512748852f391aa8ff3d2208cbb` (flight styling), `13822a0beee89e4ec0d66ca0e1361cffa56d5fca` (frontend contract).
- Pointer movement now records smoothed velocity in CSS pixels/second. Release below 520 px/s settles in place. Faster releases are capped at 2200 px/s, animate with requestAnimationFrame, bounce from viewport bounds using 0.58 restitution and lose speed through frame-rate-adjusted friction. Motion preference disables throwing; a pointer grab cancels the current animation. The settled location is written to the existing persistent-position key.
- Added a restrained glow/tilt while in flight and a reduced-motion CSS fallback.
- Changed files: `resources/js/components/ai/assistant-host.tsx`, `resources/js/components/ai/assistant-floating-panel.css`, `tests/Frontend/AI/flame-assistant-contract.test.mjs`.
- Exact-head CI: tests `49961297816` pending, security `49961297854` in progress, MySQL `49961297900` in progress at the time of this note. Do not mark validation complete until all relevant checks conclude successfully.
- Manual Windows/WAMP review still required: slow drop, high-speed release, wall/corner bounces, interruption by re-grabbing, reload persistence, touch and reduced-motion behavior.
- Latest branch state at this note: `development` = `13822a0beee89e4ec0d66ca0e1361cffa56d5fca`; `main` = `6f878f5185a94fc7e0757593202f8948fccdd7bd` (unchanged). No merge was performed.
- Next: poll exact-head CI, fix only concrete failures, and then hand off the updated development branch for WAMP testing.


## Flame launcher microphone cleanup and verified local-test candidate — 2026-12-17

- Removed the decorative horizontal mic-stand path segment \`M51 58h18\` from \`resources/js/components/ai/flame-assistant-visual.tsx\`. The curved holder and vertical stem remain; the colored line below the microphone is gone.
- Corrected launcher pointer-up state so \`setDragging(false)\` always runs, including when a fast release starts inertia.
- Updated the browser drag test to wait for \`data-throwing='false'\` before checking the final resting position and its localStorage value.
- Updated the frontend contract for the current z-index rule while dragging and added a regression assertion that the SVG no longer contains \`M51 58h18\`.
- App/test commit sequence: \`688485e58844b2e62c783bcd65f20c1fa4fc028a\` (pointer-up state), \`e3227245bc2c2473865bbea9e0dc3f8a53e6c64c\` (mic underline removal), \`7bb32f702603c91e62053615e9c519ee212fd7e3\` (contract), \`493068c822b78ecc3fc985f5c05918716e059ee3\` (z-index contract), \`a15417d2eb8d643458abafe8d206cd8d9e434684\` (wait for inertia settlement).
- The first complete test run exposed an isolated CI-only 429 in the real action/form browser lifecycle. Added \`AI_RATE_LIMIT_PER_USER: '120'\` only to the test workflow's isolated Laravel API server in \`.github/workflows/tests.yml\`; production throttling and runtime application configuration are unchanged. Initial run \`49962308642\` failed; corrected full run on \`0258b54d4c673f2b15fc3cfeb542e9a765a66bb5\`, run \`49962932820\`, completed **successfully**.
- Corrected full tests \`49962932820\`: quality/SQLite full suite, purchase receipt, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build and loyalty regression — **success**; Assistant 4 browser/axe tests **13/13**, real API/action/form lifecycle **success**; live Qwen3.5 inference **success**; Persian Piper/Faster-Whisper round trip **success**.
- Related successful validations on application candidate \`a15417d2eb8d643458abafe8d206cd8d9e434684\`: AI browser \`49962308632\`, Persian voice \`49962308635\`, security audit \`49962308696\`, frontend format \`49962308646\`, and operations MySQL 8.4 \`49962308652\` — all **success**. Staging load testing was skipped by its explicit workflow guard and is not reported as passed.
- Latest branch head when this checkpoint was prepared: \`0258b54d4c673f2b15fc3cfeb542e9a765a66bb5\` on \`development\`. \`main\` remains unchanged at \`6f878f5185a94fc7e0757593202f8948fccdd7bd\`. No PR/branch merge was performed.
- No database migration or production rate-limit change was made. Manual owner-side WAMP visual acceptance remains pending.
- Next: fast-forward the existing Windows checkout from \`origin/development\` using the clean-tree guard and \`git pull --ff-only\`; then verify the mic underline is gone after waking the flame and test slow/fast drag, wall bounces, interruption by re-grabbing, reload persistence, touch and reduced-motion behavior. Preserve the existing local database.


## Flame launcher mic visibility regression and fix — 2026-12-17

- Root cause: \`AssistantLauncher\` passed \`showMicrophone={!open}\` into \`FlameAssistantVisual\`. The first flame click sets both \`awake=true\` and \`open=true\`, so the microphone visibility condition became false immediately even though the flame was awake. The second click closes the assistant and sets \`awake=false\`.
- Fixed by binding \`showMicrophone={awake}\`, matching the existing visual visibility contract \`active && showMicrophone\`. First flame click wakes the flame, opens the assistant and reveals the microphone rail; the next flame click closes/sleeps the assistant and hides the microphone again. Existing panel open/close and mic push-to-talk callbacks are preserved.
- Added frontend contract coverage for the awake-state binding and toggle path.
- Added real Playwright browser coverage: \`shows the microphone after waking the flame and hides it on the next flame click\`.
- Code/test commits: \`c2ada06270ac34616d25b6fe93b9e9290262c15d\` (runtime fix), \`7d3a09a79f6c506d31fc3d6df766dfa39e0f78f8\` (frontend contract), \`b9ecd25d654a16b85647e07cbc6b7f3d83496fa3\` (browser regression). The development frontend formatter completed successfully and produced formatting-only commit \`faaa07f334cb80309382277e8a7c64a918b4c9ef\`.
- Browser workflow run \`49963909976\` on code candidate \`b9ecd25d654a16b85647e07cbc6b7f3d83496fa3\`: Assistant 4 browser/axe **14 passed, 0 failed**; the newly added microphone toggle test passed; real browser-to-Laravel API and action/form lifecycle passed. The entire AI browser workflow completed successfully.
- Security audit \`49963909654\`, Persian voice workflow \`49963909686\`, and development frontend format \`49963909846\` on the same candidate completed successfully.
- Full tests workflow \`49964172593\` on formatter-updated head \`faaa07f334cb80309382277e8a7c64a918b4c9ef\` is in progress; the quality job is running the full SQLite PHPUnit suite. Operations MySQL 8.4 run \`49963909668\` has passed migrations and is still running the full Laravel suite. Do not report either full-suite workflow as green until completed.
- Latest branch state when checkpoint was written: \`development\` = \`faaa07f334cb80309382277e8a7c64a918b4c9ef\`; \`main\` remains unchanged at \`6f878f5185a94fc7e0757593202f8948fccdd7bd\`. No merge or PR operation was performed.
- No database migration or production configuration change was made. Manual Windows/WAMP verification remains pending.
- Next: verify completion of the full SQLite and MySQL runs, then fast-forward the existing Windows checkout from \`origin/development\` using the clean-tree guard and \`git pull --ff-only\`. Test: click Flame once to show the mic, click again to hide it, and confirm the mic control can still invoke push-to-talk when shown. Preserve the existing local database.

## Shared server upload storage quota — 2026-12-18

- Implementation commit: `af124380c4b0f1f1862ef6124c0ce57e9bd73683` on `development`; latest branch HEAD after the repository frontend formatter: `dde0fa7812fa49c6d95d8efb24777dda85ec941a`.
- Added a configurable shared server-wide quota with a default of 200 MiB (`209715200` bytes). Persisted private Project documents and Growth media share the same capacity; this is not a per-file or per-Tenant quota.
- Added a singleton lock row and `ServerUploadQuota`. Project uploads, Growth uploads, Growth media deletion and scheduled media pruning acquire the same row lock inside a database transaction. Usage is summed from persisted `size_bytes` metadata while the lock is held, serializing concurrent mutations.
- The existing per-file caps remain: Project documents 20 MiB and Growth media 10 MiB. Existing MIME/type restrictions and private local-disk behavior remain in place. The Growth media library now displays used, available and total server storage.
- Added `ServerUploadQuotaTest` to verify combined Project+Growth accounting and rejection beyond remaining capacity; added a Growth endpoint test confirming rejection occurs before file or audit-record persistence.
- Code files: `app/Services/Storage/ServerUploadQuota.php`, `config/upload.php`, `database/migrations/2026_12_18_235500_create_server_upload_quota_locks_table.php`, ProjectAccountingService, GrowthMediaController, PruneGrowthMediaAssets, `ServerUploadQuotaTest`, GrowthMediaLibraryTest and `resources/js/pages/admin/growth/media/index.tsx`.
- Exact-head CI for code commit `af12438...`: Growth backend tests and Growth dependency security audit passed. Main SQLite PHPUnit suite was still running. Growth TypeScript and MySQL Growth migrations/tests were still running. The initial operations-MySQL and dependency-audit workflows were cancelled when the frontend formatter produced `dde0fa7...`; the formatter workflow succeeded. These outcomes do not constitute a complete green run for the current HEAD.
- Next: trigger/collect exact-head CI on `dde0fa7...`, fix any real failure and rerun. Then continue the remaining Flame dashboard/domain-read gaps. No local PHP/PHPUnit run is claimed.
- Branch safety: development only; `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not changed. No merge or PR operation was performed.

## Flame Store / Operations dashboard summary and cross-DB regression fixes — 2026-12-19

- Base HEAD: `9fe8f254b339d6a789566b30ac83b5c76bb3db04` on `development`; `main` remains `0339f608ea3055254128e7008210a1311838a14d` and was not changed.
- Added `store.dashboard.summary.read` (`store.view`) and `operations.dashboard.summary.read` (`operations.view`) to `ActionsToolProvider`. Both share a read-only helper that delegates to the existing `SharedOperationsService::pageData('inventory')` and `pageData('purchasing')` paths used by the UI dashboard.
- The output contains bounded KPI counts, permission capability booleans and allowlisted recent sales, purchases and stock-movement summaries. Order rows omit amounts, customers/suppliers, payment information, actor identity and database/ledger IDs. Stock movement output omits internal selectors. The product-catalog count is Workspace-wide as in the existing dashboard; warehouse, stock, order and movement counts remain within the user's assigned branch scope.
- Added regression coverage for owner-level Store and Operations summaries, privacy allowlisting, branch-only order/warehouse visibility and the Workspace-wide product catalog count. PromptComposer guidance explicitly tells Flame how to interpret the tool and what must not be inferred.
- Fixed two cross-DB/test-quality defects found by the previous exact-head run: `LocalBusinessCohortCommandTest` restores its fixture Tenant context and uses Pint-sorted imports; `RewardRedemptionServiceTest` now verifies JSON snapshot values without relying on database JSON-object key ordering.
- Exact-head baseline validation at `9fe8f254...`: full SQLite PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply passed. Assistant4 browser, live Qwen3.5 Persian tool calls, Piper/Faster-Whisper round trip and dependency security audit passed. MySQL 8.4 migrations and rollback/reapply passed; full MySQL Laravel suite had 1,367 passes, 1 skip and one failure in `RewardRedemptionServiceTest` caused only by JSON object key order. Static quality reported only import ordering and an extra blank line in `LocalBusinessCohortCommandTest`. Both defects are corrected in this commit.
- New Store/Operations dashboard tools and their regression test are new on this commit; they still require exact-head SQLite/MySQL 8.4, static/OpenAPI/frontend and browser/API CI before being considered verified. No local PHP/PHPUnit run is claimed.
- Changed code: `app/Ai/Actions/Providers/ActionsToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/WorkspaceOperationalReadToolsTest.php`, `tests/Feature/LocalBusinessCohortCommandTest.php`, `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`.
- Next: run and review all exact-head workflows; fix concrete failures and rerun. Continue auditing remaining vertical and financial dashboards with their existing profile, permission and branch boundaries. Keep financial writes, settlement, cash/payment and irreversible actions behind explicit approvals.
- Branch safety: development only; keep `main` untouched. No merge or PR operation was performed.

## Store / Operations dashboard PHP string syntax correction — 2026-12-19

- Follow-up to `25caf696ca532697edcc1512dfffdd8340e4ef07`: the exact-head document-intelligence workflow caught an unescaped English apostrophe in two PHP single-quoted strings. `ActionsToolProvider.php` and `PromptComposer.php` now use apostrophe-free wording while preserving the branch-scope guidance.
- The exact-head knowledge lifecycle worker tests passed, and the isolated worker image/network-disabled smoke test passed; the Laravel chat-citation integration failed because PromptComposer could not parse. This correction addresses that identified parse error. Re-run all exact-head tests and browser/API validation before marking green.
- The dashboard tools remain read-only and preserve the existing SharedOperationsService branch/Workspace boundaries; no financial amount or customer/party data is exposed.
- Next: validate PHP syntax and full CI after the correction, then continue remaining dashboard/domain capability gaps.
- `main` remains unchanged; only `development` is updated. No merge or PR operation was performed.


## Flame knowledge-version handoff — 2026-12-20

- Current implementation is on `development`, code/test HEAD `a80b3922b9a577d7453feac5745302129a548d0c`.
- Manager-only `workspace.knowledge.sources.manage.read` returns up to 20 safe source descriptors with version number, active flag and opaque revision; no filenames/checksums/storage paths/document bytes.
- Manager-only `workspace.knowledge.source.promote_version` links an independently uploaded and fully ready PDF/image candidate to an existing current PDF/image source. It requires exact revisions for both source rows, like-for-like file family, explicit confirmation plus separate approval, checksum/decryption verification and non-empty indexes. It preserves superseded encrypted files/chunks and changes retrieval to the current ready source only. Normal binary upload remains through the authenticated Workspace UI.
- API exposes safe version metadata; PromptComposer prevents pretending that JSON tools accept binary data and requires the manager to identify the exact candidate after upload and processing.
- Regression tests cover manager-only discovery, private catalog field minimization, no change before approval, approved transition to version 2, retention of prior encrypted file/chunks, search behavior before/after promotion, stale revision, missing confirmation and PDF/image family mismatch.
- Exact-head SQLite suite passed: 1,431 tests, 12,976 assertions, 13 skipped. Static/Pint, OpenAPI, frontend contract/build, SQLite migration rollback/reapply and workflow/purchase/loyalty regressions passed. Security audit passed. Piper/Whisper passed. Qwen3.5 and MySQL full-suite results were still pending at last checkpoint.
- Next: verify MySQL 8.4 full suite and the remaining live/browser jobs, then continue remaining audited development tasks. Preserve `development` only; no main/feature integration without the user's explicit permission.

## Full application intelligence — implementation handoff (2026-12-17)

The focused mission checkpoint is now maintained at \`docs/ai-execution/flame-assistant/FULL-APPLICATION-INTELLIGENCE-CHECKPOINT.md\`. It records the active branch/base, delivered scope, changed files, exact GitHub Actions run IDs and pending work. Resume from that document rather than repeating the navigation/provider implementation.

**Latest implementation state at checkpoint:** application code \`5d9da1e6fb9c51651d842ed60c1383c06fdd938c\`; AI browser workflow configuration commit \`82ab5ae15ad0a4a207ea80f2baf9c49214e365c3\`; full mission checkpoint commit \`fa9ee729d1a9cb5343cb715fa1669a190e4c563a\`. Check the live feature branch before continuing.

**Validation at last poll:** Security Audit passed on the application code SHA; SQLite, MySQL 8.4 and dedicated AI browser/API/action validation were running. No full-suite pass is claimed yet.

**Governance:** remain on \`feature/flame-full-application-intelligence\`; no PR or merge; do not touch \`development\` or \`main\`; no change to any Flame visual or animation source.



## Full application intelligence — Store reference-data continuation (2026-12-17)

- Active work branch: feature/flame-full-application-intelligence.
- Code/test candidate: 787deaaf64f314caa0946028056f96df9d0fe31d.
- Added a dedicated Store reference-data read service and store.reference_data.read tool for scoped branches, warehouses, categories and measurement units.
- The tool returns only bounded, non-sensitive reference fields and reuses the existing current-workspace/branch visibility checks.
- Added integration coverage for the new tool and corrected a stale variant test fixture expectation.
- Exact-head tests 50188377345, MySQL 50188377630 and security 50188377657 were pending/in progress/queued at the time of this update. Do not treat them as green yet.
- Current branch remains divergent from development (250 ahead / 374 behind at last comparison). No merge, rebase or PR state change; main untouched.
- Next: verify exact-head CI, then continue Store sales/purchase reads only after field-level finance/party privacy review; keep high-impact financial actions behind separate explicit controls.


## Flame full application intelligence — Store order reads (2026-12-17)

- Code/test SHA: 597b9d6bfbb7cd44b0b7c10f47b992e07d5d4142.
- Added privacy-safe store.orders.read for up to 50 sales or purchase status summaries, filtered to the authorized workspace and branches. The tool excludes party identities/contact, item prices, totals, payments and financial accounts.
- Added actual draft sale/purchase integration fixtures and sensitive-field assertions.
- ActionsToolProvider: 21 definitions (18 read / 3 write); aggregate catalog: 81 source keys / 57 executable writes.
- The latest exact-head CI for the order-read SHA has not yet been confirmed; do not infer success from preceding commits.
- Continue on feature/flame-full-application-intelligence only. PR #166 remains Draft/unmerged. Do not modify development or main.


## Flame full application intelligence — model catalog and page map (2026-12-18)

- Current implementation head at this update: `f9762b91e925e41a153e883bb8c6c3333eaed0d8`.
- Model-facing catalog default: 128 tools / 96,000 bytes; omission is logged. Per-turn read-only orchestration budget: five sequential calls, one tool per model response.
- Prompt explicitly directs the model to treat the current permission/profile-filtered tool catalog as authoritative, reason across all registered domains and report missing capabilities rather than guessing.
- Added ApplicationCapabilityContextProvider with the currently authorized page keys/labels and limited non-sensitive Workspace metadata; private and Workspace page maps are isolated. Signed URLs, IDs and permission internals are never passed to the model.
- Store sales/purchase order summaries exclude internal order IDs, party data and financial values.
- Latest exact-head CI: security audit success; SQLite workflow pending/not started; MySQL 8.4 in progress at migration step. Do not mark as green yet.
- Feature branch is 280 ahead / 377 behind development; PR #166 stays Draft and unmerged. Do not rebase or merge. Development and main remain untouched.
- Remaining: validate actual tool payload against Ollama context window, complete CI, continue page-by-page audit of 131 React page modules and add safe missing data/actions.


## Flame full application intelligence — page map expansion (2026-12-18)

- Code/test SHA: `040adbcee85b9e369c260a52017f8fd4c521fcee`.
- NavigationTargetRegistry now exposes 74 Workspace destinations + 11 private-account destinations (85 total), with role/permission and active-profile checks; branch destinations use branch access services.
- Added Store orders/customers/suppliers/reports/purchase-payments, Operations catalog/parties/cash-register/POS, Payroll components/time-entries/corrections/contract-revisions, and Hospitality/Restaurant/Gaming reports.
- ApplicationCapabilityContextProvider passes only the target keys/labels and limited non-sensitive Workspace information to the model. The context carries no URL or internal identifier.
- Exact-head CI for 040adbcee85b9e369c260a52017f8fd4c521fcee: tests pending, security pending, MySQL 8.4 in progress. No green claim.
- Feature branch remains 293 ahead / 377 behind development; PR #166 Draft/unmerged. Do not merge/rebase or modify development/main.
- Remaining: exact CI, verify Ollama context fit, and continue auditing all 131 pages for actual read/write operation coverage; high-risk financial/security/legal/external side effects remain controlled.


## Flame full application intelligence — party directory and CI repair (2026-12-18)

- Latest source fix: `f16e4b19ecac6c656c645bc05389b017baab572f`.
- Added privacy-safe `operations.party.directory.read`, backed by `partyDirectoryData`; paginated at 20 rows; scope/profile/permission/branch checks are performed by the existing domain service.
- Only opaque party selector/revision, name, code, type and status are returned. Phone/email/address/contact data are excluded; prompt blocks showing internal selectors to the user.
- ActionsToolProvider: 22 definitions (19 read / 3 write); aggregate catalog 82 keys / 57 writes.
- Prior SQLite suite on `040adb...` failed (1,275 tests, 65 errors, 27 failures, 13 skipped). Root cause: missing closing bracket in the `workspace.operations_parties` NavigationTargetRegistry row caused a ParseError and cascaded provider failures. Fixed in `f16e4b...`.
- Previous MySQL full suite was cancelled after migration rollback/reapply step succeeded; security audit succeeded. Latest exact-head CI remains pending/queued and must be rerun.
- Feature branch 305 ahead / 382 behind development (`62a69a2190423e3609352297ee76c9794338b092`); PR #166 remains Draft/unmerged. Do not merge/rebase; development/main untouched.
- Continue 131-page operation audit; navigation count is not full read/write coverage. Verify runtime token/context fit.


## Flame full application intelligence — Store order line continuation (2026-12-18)

- Added `store.order.items.read` for exact authorized sales/purchase order numbers; returns at most 100 product lines with name/SKU/unit and ordered/returned quantities only. Party identity/contact, prices, totals, payment, financial account and internal IDs are excluded.
- Prompt tells the model to first use `store.orders.read`, then the detail tool with the exact visible order number and kind.
- ActionsToolProvider: 23 definitions (20 read / 3 write); aggregate source catalog 83 keys / 57 executable writes.
- Fixed two test-fixture problems found after the SQLite run on `f16e4b...`: trusted conversation mock must be bound before resolving the registry; navigation chat fixture explicitly persists `commercial.retail` profile. The profile/permission checks themselves were not relaxed.
- Latest code/test SHA `9b668d7259e15c336a110fd55034337632e87518`: tests pending, MySQL 8.4 in progress, dependency audit success. Browser validation on prior PromptComposer SHA `6f7ee15...` still in progress; browser/API validation on `f16e4b...` succeeded but predates order-line code.
- Feature branch is 325 ahead / 387 behind development (`0d380039c9049e5cabeafcb65cf4c86e3da3a961`). PR #166 remains Draft/unmerged. Do not rebase/merge or modify development/main.
- Remaining: exact-head CI, verify Ollama context-token fit, and continue auditing all 131 page modules for actual data/read/write capability rather than equating navigation with operation coverage.

## مأموریت Flame — پوشش هوشمندی کل برنامه (به‌روزرسانی 2026-12-18)

- مخزن: moeinmehrabanstarboy/lenya-ci-public؛ شاخه کاری مجاز: feature/flame-full-application-intelligence.
- آخرین HEAD: 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e.
- development در آخرین بررسی: be814f8f9654555beff6e98c1fbcca921deab261؛ main: 0339f608ea3055254128e7008210a1311838a14d و در این مأموریت بدون تغییر.
- PR #166 باز، Draft و Unmerged؛ base=development، head همان HEAD بالا. مقایسه feature با development: 588 ahead / 432 behind، diverged؛ merge-base=0339f608ea3055254128e7008210a1311838a14d. هیچ merge/rebase/cherry-pick انجام نشود.
- ممیزی صفحه‌ای: 131 صفحه React/TypeScript فهرست و به ماتریس عملیات متصل شده‌اند؛ ماژول مشترک Payroll components جداگانه ثبت شده و جزو شمارش 131 صفحه نیست.
- کاتالوگ فعلی: 108 کلید ابزار / 67 عملیات نوشتنی. ActionsToolProvider: 38 (29 read / 9 write)؛ SharedOperationsAction: 22 write؛ VerticalOperationsAction: 24 write؛ ProjectAccounting: 3 write؛ Manufacturing: 4 write؛ LoyaltyAction: 4 write؛ PayrollAction: 2 (1 read / 1 write)؛ providerهای read/navigation/form نیز در Action Catalog شمارش شده‌اند.
- برش‌های تکمیل‌شده: owner-scoped private finance reads؛ bounded business financial-account directory و create/update/activate-deactivate با approval و SHA-256 revision fingerprint؛ income/expense category read/create؛ budget read/create/status با جلوگیری از بازه‌های فعال هم‌پوشان؛ active workspace-member directory بدون contact data؛ branch-transfer status read-only؛ Payroll component directory بدون amounts/formulas؛ Restaurant dining-table update و available/out_of_service transition؛ Gaming station update و maintenance transition. Vertical records read اکنون selectorهای model-only برای area/table/station دارد و PromptComposer نحوه استفاده از آن‌ها و محدودیت default accessible branch را توضیح می‌دهد.
- مرزهای محافظت‌شده: personal-finance writes تا طراحی lifecycle مستقل owner-scope فعال نیستند؛ ledger posting/reversal، payments/refunds/settlement، tax/fiscal submission، حساسیت‌های payroll/HR، membership/security/credential تغییرات، branch transfer state transitions و hard-delete همچنان انسانی/دامنه‌محور باقی می‌مانند. هیچ hard-delete ابزارمحوری اضافه نشده است.
- فایل‌های اصلی تغییرکرده: ActionsToolProvider.php, VerticalOperationsActionToolProvider.php, VerticalOperationsReadToolProvider.php, PersonalFinancePageReadToolProvider.php, PayrollActionToolProvider.php, FinancialAccount.php, UpdateFinancialAccount.php, SetFinancialAccountStatus.php, تست‌های Feature در tests/Feature/Ai/Actions/, PromptComposer.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md و checkpointهای Flame.
- تست‌های افزوده/تغییریافته شامل private-finance page reads، financial-account directory/lifecycle، budget/category lifecycle، workspace member directory، branch transfer read، payroll component read، Restaurant/Gaming table/station lifecycle و PromptComposer guidance هستند.
- CI قبلی روی b30f838aef155b9b069d391e0be6e9a9e2eb34b5 قبل از اجرای تست‌ها به‌علت doubled namespace separators در فایل تست‌ها شکست خورد؛ import/namespaceهای هفت فایل تست اصلاح شدند. روی HEAD فعلی 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e: tests run 50209515570 pending، MySQL run 50209515536 pending، security audit 50209515597 pending؛ browser validation run 50209511393 روی SHA قبلی 68cd46432ccc76b6fa6fc49e605d9af37df3342f در حال اجراست. هنوز هیچ نتیجه‌ای را green یا تست نهایی محسوب نکن.
- تست محلی WAMP، browser RTL/responsive، full SQLite + MySQL 8.4، PHP syntax/static، frontend build/contracts و security regression نهایی باقی است. طبق درخواست مالک، اجرای کامل نهایی پس از تثبیت توسعه انجام شود؛ CI خودکار را مانیتور کن و هر شکست واقعی را اصلاح کن.
- اقدام بعدی: منتظر نتیجه exact-head CI؛ دریافت logهای شکست؛ اصلاح علت واقعی؛ سپس اجرای نهایی full test matrix و ثبت نتایج. PR همچنان Draft/unmerged بماند.

قواعد ثابت: main دست‌نخورده؛ development فقط خواندنی در این مأموریت feature؛ هیچ merge/rebase/cherry-pick بدون اجازه صریح؛ checkpoint بعد از هر tranche به‌روز شود.

## Flame continuation checkpoint — 2026-12-18 (latest)

- Working branch: `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint documentation: `e75240daddf821ed39c687ee0b7e9069f8e31b8a`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 is open, Draft, unmerged; head matches feature HEAD, base is development.
- Branch compare is diverged: 603 commits ahead / 436 behind; merge base remains main SHA `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase or cherry-pick; do not write to development or main.
- Catalog is now 110 source-level tool keys / 69 executable writes. VerticalOperationsActionToolProvider has 26 approved workflow writes. Page inventory is correct at 131 route-page modules plus one shared Payroll components module (132 TSX/JSX files total).
- Latest tranche: `restaurant.modifier_group.create` and `restaurant.modifier.create` added using RestaurantService domain methods and existing preview/approval/idempotency/audit lifecycle. Modifier group selection bounds and modifier active-group/decimal-price validations remain in the domain service. `vertical.records.read` now returns model-only `selector_id` / `group_selector_id` for modifier group/modifier selection. PromptComposer instructs the model to read the modifier group selector first and never show internal IDs.
- Tests added/extended in `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php` to verify preview does not mutate, approval before execution, read-back selectors, currency scope and replay safety. Full test execution is intentionally deferred until implementation is complete, per owner instruction.
- Files changed in latest tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`, `app/Ai/Actions/Providers/VerticalOperationsReadToolProvider.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, and checkpoint files.
- GitHub CI automatically triggered on exact HEAD `e75240d...`: tests run `50211149508` pending; MySQL `50211149244` in progress; browser validation `50211149254` in progress; security audit `50211149249` pending. A tests run `50211082363` on the immediately previous SHA was also in progress when last checked. Do not mark any of these green until completed.
- Outstanding work remains broad: continue page/domain reconciliation, add safe domain-backed read/write coverage, keep destructive/high-impact/financial/security actions human-gated, and finish the full SQLite + MySQL 8.4 + PHP/static + frontend + browser + security matrix only after development is complete. Local WAMP smoke test remains outstanding.
- Next action: continue auditing page-level operation families and add the next safe, bounded domain workflows; update this checkpoint after each tranche. Keep PR #166 Draft/unmerged.

## Latest restaurant modifier lifecycle — 2026-12-18

- Added `restaurant.menu_modifier.transition` for reversible modifier-group active/inactive and modifier available/unavailable transitions. It uses `RestaurantService::transitionMenuState`, requires restaurant.manage, exact selector/revision, preview/approval, trusted idempotency, domain locking and audit.
- The modifier group and modifier selectors are model-only; PromptComposer now directs the assistant to use `vertical.records.read` first and never expose internal selectors.
- Current catalog: 111 keys / 70 executable writes; VerticalOperationsActionToolProvider: 27 writes.
- Feature HEAD before checkpoint update: `2779335788d80dac2fed941260c8e7190e8f300d`. `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare: 613 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Test added to `VerticalOperationsActionToolProviderTest.php` for group/modifier creation, read selectors, approved deactivation/unavailability, currency scope and idempotent replay. Full tests remain deferred to the end.
- Exact-head CI for `2779335788...`: tests run `50211390400` pending, MySQL `50211390481` pending, browser validation `50211390458` queued. Runs for earlier SHAs were cancelled by newer pushes; none are final pass results.
- Latest touched files also include `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Next: continue auditing page-specific operation families and add safe domain-backed capabilities; retain all human-only risk gates. Run complete SQLite/MySQL 8.4, PHP/static, frontend and browser/security checks only after feature development is complete.

## Gaming tariff workflow tranche — 2026-12-18

- Added `gaming.tariff.update` and `gaming.tariff.status.set` through `GamingCenterService::updateTariff` / `setTariffStatus`. Only branch-owned tariffs are mutable; global Workspace tariffs are rejected by preview. Both require `gaming.manage`, exact selector/revision, preview, approval, idempotency, domain audit and currency revalidation.
- Gaming catalog read now exposes model-only tariff selector/revision/branch_id. Inactive tariffs are included only in management context so authorized managers can reactivate them; other readers continue to see active tariffs only.
- Added Feature test for create preview non-mutation, approved update, approved deactivation and inactive read-back. Test execution is deferred until the end of the development mission.
- Catalog is now 113 keys / 72 executable writes; VerticalOperationsActionToolProvider has 29 writes. Page inventory remains 131 route pages + one shared Payroll module.
- Feature HEAD before checkpoint documentation: `5c24dad2cae5d06bf241fd1f7effb494018e98e7`. development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare 626 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Exact-head CI for `07716075...` (before the test formatting commit): tests `50211726370` pending, MySQL `50211726403` queued, security `50211726442` queued. Browser validation `50211668957` was running on previous SHA `325c68b...`. These are not final test results.
- Files changed in this tranche: `GamingCenterService.php`, `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, action/operation/page coverage docs and checkpoints.
- Next: continue auditing the 131 route pages and available domain service methods, integrate only bounded reversible/approval-gated operations, and keep payment/settlement/session lifecycle/financial posting/security/destructive actions human-gated. Final SQLite/MySQL/PHP/static/frontend/browser/security matrix remains outstanding.

## Flame exact-head continuation — 2026-12-18

- Feature branch: `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint writes: `d536b1f307973e70110fdc902200ce9fbe5ad0ee`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare feature vs development: 676 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Reconciled catalog: **120 distinct tool keys / 75 executable writes**; `VerticalOperationsActionToolProvider` has 32 write definitions. Page inventory remains 131 route pages plus one shared Payroll module.
- Latest capabilities: Restaurant modifier group/modifier create; reversible category/item/modifier state transitions; attach active modifier groups to menu items; kitchen progression only submitted→confirmed→preparing→ready (no completion/cancellation). Gaming branch tariff update/status; bounded Gaming aggregate reports read (93-day cap, reports.view, finance totals gated by finance.view); Gaming pending reservation confirmation with compatible available station selector and server-side overlap/session/waitlist rechecks.
- Latest modified files include `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `GamingCenterService.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Tests added for Gaming reports aggregate/date bounds, reservation confirmation and station assignment, branch tariff update/deactivation/inactive read-back, Restaurant menu state transitions, modifier group creation/attachment and kitchen progression. Full tests remain intentionally deferred until implementation is complete.
- Exact-head CI for `d536b1f...`: tests run `50213115792` pending; browser validation `50213115734` in progress; security audit `50213115823` in progress; MySQL `50213115721` in progress. Prior SHA runs were cancelled by newer pushes; do not treat them as final pass results.
- Outstanding: continue audit across all page families and integrate safe domain-backed capabilities. Keep payment/settlement, session start/end, reservation cancellation/no-show, external effects, tax, payroll compensation, credentials/security, bulk data and destructive operations human-gated. Final SQLite + MySQL 8.4 + PHP/static + frontend + browser/security matrix remains outstanding.
- PR #166 remains Draft/unmerged; do not merge. main and development remain untouched.

## Exact-head handoff — 2026-12-18 (latest)

- Feature branch `feature/flame-full-application-intelligence`; latest verified HEAD before checkpoint writes: `49f08ea7065ccef90f6a44f4589e400fc212ca9f`.
- `development`: `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main`: `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare: 705 ahead / 436 behind, diverged; merge base remains main. No merge/rebase/cherry-pick.
- Catalog: **124 distinct tool keys / 79 executable writes**; `VerticalOperationsActionToolProvider` has 36 approved writes. Page inventory remains 131 route pages + one shared Payroll module.
- Latest added operations: Hospitality housekeeping task assignment by exact unique active branch-staff name (server resolves user ID); Gaming waitlist waiting→ready→assigned; Gaming reservation confirm/arrive (arrive only within scheduled window); Gaming aggregate reports read (93-day cap, reports.view, financial totals finance.view); Gaming branch tariff update/status; Restaurant menu state, modifier create/attach, and non-terminal kitchen order progression.
- Latest modified files: `VerticalOperationsActionToolProvider.php`, `VerticalOperationsReadToolProvider.php`, `VerticalOperationsActionToolProviderTest.php`, `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and checkpoint documents.
- Feature tests added for housekeeping assignment, Gaming waitlist assignment, reservation confirm/arrival, aggregate reports, branch tariff update/status, Restaurant menu/modifier lifecycle and kitchen progression. Full tests remain deferred until implementation is complete.
- Exact-head CI for `49f08ea...`: tests run `50213802438` pending; MySQL `50213802501` queued; browser validation `50213802485` in progress; security audit `50213802450` pending. Previous SHA runs were cancelled by newer pushes; none are final verification.
- Remaining work: continue 131-page domain/route reconciliation, implement safe remaining reads and reversible operations where domain contracts support them, maintain human-only gates for payments/settlement, session lifecycle, cancellation/no-show, external effects, tax, payroll, credentials/security, bulk data and destructive operations. Final SQLite + MySQL 8.4 + PHP/static + frontend + browser/security matrix is still outstanding.
- PR #166 stays Draft/unmerged. Do not modify or merge `development` or `main`.

## Hospitality assignment continuation — 2026-12-18

- Feature HEAD before checkpoint writes: `88b820d8f5d0fa37945f65d5ed49ac9b1b524515`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 open Draft/unmerged. Feature compare 710 ahead / 436 behind, diverged; merge base main. No merge/rebase/cherry-pick.
- Catalog: 124 distinct tool keys / 79 writes; VerticalOperationsActionToolProvider 36 writes; page inventory 131 route pages + shared Payroll module.
- Added `hospitality.housekeeping.task.assign`: open task, expected revision, exact unique active branch-staff name; account ID is resolved server-side and never returned. Preview/approval/idempotency and domain membership revalidation remain in place. Task title is intentionally not exposed.
- Feature tests added for housekeeping assignment, Gaming waitlist readiness/assignment, reservation confirm/arrival, Gaming aggregate reports/date bounds, Gaming tariff update/status, Restaurant menu/modifier lifecycle and kitchen progression. Full tests are now being prepared for final verification; they have not been marked passed.
- Exact-head CI for `88b820d...`: tests `50213929548` pending; MySQL `50213929428` queued; browser validation `50213929436` in progress; security audit `50213929459` in progress. Previous security run `50213802450` passed on prior SHA `49f08ea...` only.
- Outstanding: final SQLite + MySQL 8.4, PHP syntax/static, frontend build/contracts, browser validation and security regression; inspect logs and fix any failures before declaring complete. Keep PR Draft/unmerged.

## Verification repair — 2026-12-18

- Feature HEAD before checkpoint writes: `e5b4419689a9500977eab5d3fe3ddd3da907cd34`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged; PR #166 open Draft/unmerged.
- Previous full SQLite suite `50213929548` failed before PHPUnit execution because `VerticalOperationsActionToolProvider.php` had malformed duplicated input-schema text appended after the class (`ParseError: Unmatched ']'`). The schema block was reconstructed inside `inputSchema`, the duplicate waitlist schema removed, and the malformed tail removed. This is a verified source-level correction, not yet a passing test result.
- Current exact-head CI for `e5b4419...`: tests run `50214639980` pending; MySQL `50214639977` in progress; browser validation `50214640004` in progress; security audit `50214639966` queued. Older successful security run `50214579553` was on prior SHA `72e14bf...`, not exact current HEAD.
- Catalog: 124 distinct keys / 79 writes; VerticalOperationsActionToolProvider 36 writes. Latest tests cover all recent Restaurant, Gaming and Hospitality operations; full matrix remains outstanding.
- Next: inspect exact-head CI results, fix any failures, then rerun full SQLite/MySQL/PHP/static/frontend/browser/security checks until exact source code passes. Keep PR Draft/unmerged and do not touch development/main.


## Flame continuation and verification repair — 2026-12-18

- Working branch: `feature/flame-full-application-intelligence`. Latest feature HEAD at this checkpoint entry: `dcdc40b238478d7c8e12a9bc299e185ce10991c4`.
- Protected refs rechecked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 remains open, Draft, unmerged, target `development`. Never merge/rebase/cherry-pick or write to development/main without explicit owner approval.
- Feature vs development remains diverged: 733 commits ahead / 436 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not treat this branch as merge-ready.
- Verified inventory: 131 route/page modules are mapped to route/controller/operation families; this is not full service-level coverage or AI enablement for every operation. Action catalog is 123 model-facing keys, 78 approval-gated business writes, 35 vertical write definitions, plus one temporary form-draft capability (not a business write). Per-user tools remain filtered by profile, tenant, branch and permission.
- Latest code fix: `hospitality.rate.create` had a registered action but no matching input schema, which caused the vertical write catalog construction to fail. The schema was restored and a regression test added to validate that every registered vertical write has a strict object schema, disallows extra properties and declares required/properties fields.
- Latest execution fix: `VerticalOperationsActionToolProvider::execute()` now retains the trusted Tenant object when destructuring workspace scope. This fixes three execution paths that referenced Tenant while creating approved previews/results (housekeeping assignment, modifier-group attachment and branch tariff status). No authorization gates were relaxed.
- Latest test corrections: Gaming waitlist transition fixtures now include the required expected status and only schema-allowed fields; gaming read test accounts for the separately permission-gated aggregate report; branch-transfer fixture explicitly creates its branch; Restaurant dining-table event test distinguishes `dining_table_updated` from `dining_table` events.
- Changed files in this tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`; `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`; `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`; `tests/Feature/Ai/Actions/BranchTransferReadToolTest.php`; `docs/flame/ACTION_CATALOG.md`; `docs/flame/OPERATION_COVERAGE_MATRIX.md`; `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; Flame checkpoints.
- Prior exact-head full SQLite run `50215495893` on code SHA `96a65bce94cdf0ee1797e1ac5a71ed9ce09bbe5a` completed failed: 1,308 tests, 11,842 assertions, 7 errors, 2 failures and 13 skipped. Failures identified: dropped Tenant context in execution; required expected-status mismatch for gaming waitlist; missing branch in branch-transfer fixture; outdated gaming tool count; event type count expectation. These have been addressed in the current branch; revalidation is running.
- Current full tests run `50216330720` on exact code/test SHA `dcdc40b238478d7c8e12a9bc299e185ce10991c4`: in progress (quality job; PHPUnit stage not yet reported at checkpoint time).
- Current MySQL run `50216330754` on the same SHA: in progress. Container setup, PHP installation and MySQL 8.4 migrations completed; full Laravel suite is running; migration rollback/reapply remains after suite.
- Current dependency security audit `50216330736` on the same SHA: **success**.
- Browser workflow `50216316629` is running on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`. A source comparison confirms there are no `app/` changes between that SHA and current code/test SHA `dcdc40b...`; only the three test files changed afterward. Browser/Vite and Laravel fixture setup completed; browser/accessibility tests are running. Record its result separately from exact-commit CI.
- No exact-HEAD full test or MySQL result is green yet. Browser, security and static/build signals must not be conflated. Local WAMP smoke test remains outstanding.
- Remaining work: finish exact-SHA SQLite tests, MySQL 8.4 full suite and migration rollback/reapply; inspect and repair any real failures; verify PHP/static/frontend contracts and browser/API lifecycle; continue service-level coverage across the 131-page inventory; export a runtime `php artisan route:list` inventory; then perform the final validation matrix. Keep payments/settlement, hotel check-in/out/refunds, gaming session lifecycle, cancellation/no-show, external effects, credentials/security, public publishing, payroll/HR-sensitive data, bulk operations and hard-delete under human/domain-specific gates. No generic SQL/shell or unrestricted CRUD action.
- Next action: inspect run `50216330720` and `50216330754` until completion; correct any failing test or domain issue and rerun against the new exact head. Then continue the next bounded domain-coverage tranche. PR #166 stays Draft/unmerged.


## Verification update — 2026-12-18 (run 50216958123)

- Tested source/test SHA: `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.
- Full SQLite PHPUnit suite: **success** (all 1,308 tests completed without the two previous waitlist fixture errors). SQLite purchase-receipt integrity tests: **success**. SQLite workflow regression suite is still running; migration rollback/reapply, static quality, OpenAPI lint, frontend contract/build and loyalty regression remain pending at this checkpoint timestamp.
- Security dependency audit run `50216958062`: **success** on the same SHA.
- MySQL 8.4 run `50216958125`: setup and application install succeeded; migrations and complete Laravel suite are in progress. No MySQL pass is claimed yet.
- Browser/accessibility/API/action/form lifecycle run `50216316629`: **success** on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`; diff comparison confirms no `app/` code changes between that and `eafd1105...`, only test-file changes.
- The two SQLite errors from prior run `50216330720` were fixed in commit `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: the generic catalog-preview test no longer uses a fabricated gaming waitlist ID; the foreign-branch gaming waitlist test now expects rejection during preview, where the provider correctly verifies branch/revision/status before persisting a preview. The service guard was not relaxed.
- Next: wait for all remaining exact run `50216958123` steps and MySQL run `50216958125`; fix any actual failures and rerun. Branch remains not merge-ready until all required validation and gap work are completed.


## Static-format repair and new exact-head CI — 2026-12-18

- Run `50216958123` on SHA `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: full SQLite PHPUnit suite **success**; receipt integrity and workflow regression suite **success**; SQLite migration rollback/reapply **success**. The job then failed at changed-file Pint because the latest test file needed ordered imports, Carbon/provider aliases and method spacing. The failure was formatting-only; frontend/static checks after that step did not run.
- Formatting was corrected in commit `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd` (same test logic, imports/aliases and spacing only).
- New exact-head CI on `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd`: tests run `50217376219` in progress; security run `50217376105` queued; MySQL 8.4 run `50217376216` pending. Prior security run `50216958062` on eafd was successful.
- MySQL run `50216958125` for eafd had reached the full Laravel suite; it is superseded by the exact-head 98ee run and is not final validation.
- The 131-page inventory and 123-key catalog are documented; all 131 routes/page modules are mapped to route/controller/operation families but many are partial, human-only or not yet service-tested. Personal Finance private writes remain unavailable: current private-scope tools are read-only; any write support needs a distinct owner-scoped approval lifecycle and must not weaken workspace permission guards. Ledger postings/reversals remain human-controlled.
- Next: verify current Pint pass, SQLite migrations/frontend checks, new MySQL 8.4 suite and final browser/API validation on unchanged app source; then continue service-level coverage with the next low-risk domain tranche. No merge.


## Store variant lifecycle tranche — 2026-12-18

- Code revision under test: `9e7e320810cf2646363cd70a3097b2b7faf6b35d`. Documentation-only follow-up commits advanced branch HEAD to `d756a0711782de34ce05c6f2d938a6ae12d6c425`; they do not change app/test source. Latest branch HEAD and the PR head were rechecked.
- Added three approval-gated Store tools in `ActionsToolProvider`: `store.variant.create`, `store.variant.update`, and `store.variant.status.set`. They delegate to existing `StoreCatalogExtensionService` methods and are gated by `operations.manage`, active `commercial.retail` profile, current Tenant/Workspace context, preview, explicit approval, server-derived idempotency and expected revision for update/status.
- Creation requires an active base product and relies on server-generated SKU. Update changes only variant name/barcode/bounded attributes and preserves domain rules for operational history. Status is reversible active/inactive. Output is allowlisted to variant identity, SKU/barcode, attributes, status and revision; no stock balances, movements, price lists, finance data or hard delete.
- Added regression test `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`: preview non-mutation, create/approve/execute/replay, update with revision, reversible status transition and replay, output minimization, no delete tool, and non-member denial.
- Added database safeguard to ensure parent-name + variant-label does not exceed the 180-character persisted name limit; the provider validates during preview and domain service rechecks during execution.
- Docs updated: `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, `docs/flame/ROUTE_CATALOG.md`. Current source inventory is 126 model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 vertical write tools; one form draft remains non-business.
- CI for tested code SHA `9e7e320...`: browser/API workflow `50218881347` **success**; security audit `50218881355` **success**. SQLite workflow `50218881305`: full PHPUnit **success**, purchase-receipt integrity **success**, workflow regression **in progress**; migration rollback/reapply and frontend/static/OpenAPI/build steps pending. MySQL 8.4 workflow `50218881366`: setup and migrations **success**, complete Laravel suite **in progress**, rollback/reapply pending. Do not mark the new Store tranche fully verified until both workflows finish.
- Previous pre-Store baseline code SHA `fb641d97527c0f5ec456ad01b9d90b652ec92653` was green for SQLite, frontend/static/TypeScript/OpenAPI, browser/API and security; MySQL 8.4 validated the matching PHP code revision `98ee06cd...` (the subsequent fb641 delta was only TypeScript interface typing).
- Protected branch checks: `development` remains `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged, base `development`. Never merge without explicit permission.
- Remaining gaps: all 131 page modules are mapped to route/controller/operation families but many are not service-level covered or AI-enabled; personal finance writes remain unavailable pending a separate owner-scoped lifecycle; Store order/customer full details, pricing, reservations, POS settlement and financial operations stay restricted. Runtime route:list export and final exact-head validation remain outstanding.
- Next: finish run `50218881305` and MySQL run `50218881366`; fix any actual failures and repeat exact-head CI. Then continue the next bounded module tranche with service-level authorization/privacy/revision/idempotency tests. Do not merge.


## Store profile discovery guard and exact-head rerun — 2026-12-18

- Latest code commit: `0328bdb8316baf70e33794f1ac34082f3ecb23de`. Documentation follow-up commits after that code commit: `9c9c455907bc198dac355f95e55555b1bc1f4dc6` (Action Catalog), `f27c1e0096d6289f782e7f903762615714770d25` (Operation Matrix), `07beb8bb1c344c9875952d80e35e74dca0a03aff` (Page Inventory), `a12071dce9eabc1d40679f3835127e41da08f6c6` (Route Catalog).
- Added contextual profile filter to `ActionsToolProvider::definitions($trustedContext)`: all nine Store-specific tools (catalog, inventory, order reads, reference data, variants and variant writes) are removed from the model's available tool list unless `WorkspaceProfileAccess::assertSupportsModule($workspace, 'store')` succeeds for the active Workspace + Tenant + subscription. The same guard still remains on preview and execute; permissions and domain methods are unchanged. This avoids advertising irrelevant Store tools to non-Store profiles.
- Added `test_store_variant_tools_are_hidden_from_non_store_workspace_profiles` using `commercial.restaurant`, and retained the non-member denial test. An extra unrelated positive tool assertion was deliberately removed to keep the regression focused on Store visibility.
- Store variant actions remain: create under active parent with server-generated SKU; update name/barcode/bounded attributes with revision; reversible active/inactive status with revision. Each operation uses `operations.manage`, Store profile, non-mutating preview, explicit approval, server-derived idempotency, domain audit. No hard-delete, balance, movement, price-list or finance output.
- Changed files in current Store tranche: `app/Ai/Actions/Providers/ActionsToolProvider.php`; `app/Services/Operations/StoreCatalogExtensionService.php`; `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`; docs `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, `ROUTE_CATALOG.md`; plus the three checkpoint files.
- CI for Store PHP/test source SHA `9e7e320810cf2646363cd70a3097b2b7faf6b35d`: full SQLite PHPUnit, receipt integrity and workflow regression passed but the job failed at Pint formatting on `ActionsToolProvider.php`; corrected import order/DocBlocks and formatting in `f6c37a3f61290de86ff64ddd3bf5e60cffe5f1c8`. MySQL 8.4 run `50218881366`, browser/API run `50218881347`, and dependency security run `50218881355` all succeeded on the prior Store code revision.
- Profile filter code commit `67db33f6ff444efebdeef352d64c0f9801a3681a`; profile regression tests `c0ea72a61017e3bf51d9c28280463708374c5523` and `291ab0d544780f6e93387a4e54f035324f2d0969`; Store allowlist formatting commit `0328bdb8316baf70e33794f1ac34082f3ecb23de`.
- Fresh exact-code-head CI for `0328bdb...`: tests `50220214697`, MySQL 8.4 `50220214734`, browser validation `50220214732`, dependency security `50220214793`. All were queued/pending at the most recent poll; no green claim is made for this exact head yet. Earlier tests `50220081297` and MySQL `50220081302` for pre-format-filter commit `291ab0d...` were still in progress at last poll; security `50220081289` succeeded. Browser run `50220056337` for source commit `67db33f...` was still running. Continue polling the newest exact-head CI and inspect failure logs before changes.
- Source inventory after Store tranche: 126 distinct model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 profile-scoped vertical write tools; one form-draft capability is not a business write. All 131 pages are mapped to route/controller/operation families, but this is not complete service-level test coverage or AI enablement for every operation.
- Protected branch refs last checked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. PR #166 is OPEN / Draft / unmerged, target `development`. Never merge without explicit permission.
- Next: confirm Pint and `StoreVariantActionToolTest` on exact SHA `0328bdb...`; wait for full SQLite and MySQL 8.4 suites, migration rollback/reapply, frontend/type checks, browser/API and security. Fix any actual failure and rerun. Then continue the next bounded module capability tranche. Personal Finance private writes, settlement, destructive operations, external side effects, customer PII and sensitive security/HR actions remain restricted pending dedicated authorization and audit designs.


## Latest continuation checkpoint — sequential workflows and project reads — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`.
- Feature source HEAD before this checkpoint commit: `c028dfef72fc9cc00237281d3201085cc73145d2`.
- Current `development` observed: `d41b1e37acb6deb693ea607923c74f790ad33976`.
- Current `main` observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development: diverged, 816 commits ahead / 525 behind; merge base remains `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase or cherry-pick.
- PR #166: OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Project Accounting reads added in the preceding tranche: `projects.wbs.read` and `projects.progress.report.details.read`, with strict service-scoped output. Prior CI diagnostics on SHA `505272b88bd759a943bedf4daaa8e67b28e9e49f` identified three missing test imports and one test expectation missing `finance.manage`; these were corrected in the later test source. Earlier SQLite/MySQL suite results apply only to that prior SHA and do not validate current source.
- Sequential workflow implementation now includes: `ai_action_workflows`, `ai_action_workflow_steps`, `ai_action_workflow_events`; encrypted step arguments/bindings/results; event append-only model behavior and restrictive event FKs; scoped 2–8 step plan validation; typed required-scalar dependencies from earlier completed steps; individual ActionLifecycleService preview/approval/execution for every child step; durable parent ID bound to the parent action public ID; GET/status, approve, execute and cancel endpoints; Flame chat step UI and reload recovery.
- Workflow concurrency hardening: row-locked current-step preparation, execution state revalidation, serialized cancellation, stale completion protection, and interrupted-step reconciliation. Cancelled/expired child actions cannot be silently retried; workflow cancellation stops only future steps and does not reverse completed business effects.
- Added regression test `tests/Feature/Ai/Actions/WorkflowSequenceLifecycleTest.php` covering dependent project-create → daily-log flow, individual approval, binding of project_id, parent idempotency, scope isolation, invalid read-tool/binding rejection and cancel semantics.
- Updated `PromptComposer.php`, `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, and the local testing checklist with the workflow capability and boundaries.
- No tests, builds, browser/API runs, migration rollbacks, static analysis or local WAMP acceptance were run in this tranche, intentionally deferred until all development is complete. Any `[skip ci]` commits in this continuation deliberately defer automatic workflows; no pass is claimed.
- Changed implementation/test files in this continuation: `database/migrations/2026_12_18_190000_create_ai_action_workflow_tables.php`, `app/Ai/Actions/Models/AiActionWorkflow.php`, `AiActionWorkflowStep.php`, `AiActionWorkflowEvent.php`, `app/Ai/Actions/AiActionWorkflowService.php`, `app/Ai/Actions/Providers/WorkflowSequenceToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, `app/Http/Controllers/Ai/Actions/WorkflowController.php`, `routes/ai/actions.php`, `resources/js/lib/ai/types.ts`, `resources/js/lib/ai/client.ts`, `resources/js/hooks/ai/use-ai-chat.ts`, `resources/js/components/ai/action-preview-card.tsx`, `workflow-sequence-card.tsx`, and `tests/Feature/Ai/Actions/WorkflowSequenceLifecycleTest.php`.
- Remaining work: continue operational capability coverage across the 131 mapped page modules; reconcile static tool counts and runtime route list; add any remaining safe read/draft workflows and authorization/privacy regressions. After implementation, run one complete exact-head matrix: SQLite PHPUnit, MySQL 8.4 PHPUnit, migration rollback/reapply, Pint/PHP static quality, OpenAPI lint, frontend contracts/typecheck/build, browser/API/accessibility, and security dependency checks. Then keep PR #166 Draft/unmerged for owner-side WAMP acceptance.
- Protected branches `development` and `main` were not written.

 
## Retry safety clarification — 2026-12-18

- Workflow retry is now limited to a child preview failure that has no persisted child action. A child action that is failed, cancelled or expired cannot be re-executed from the old snapshot; the user must prepare a new workflow for a new attempt.
- The current-step API exposes `can_retry` only for the no-child-action preview-failure case; the Flame UI already consumes this server flag.
- Manufacturing reference selector read and its regression test were added in the preceding tranche. The integration test checks selector matching independent of result ordering and verifies tenant/branch/internal balance/costing/finance fields are absent. Tests remain deferred; no pass is claimed.
- Full final validation remains deferred until all 131-page operation coverage and documentation reconciliation are complete.


## Manufacturing reference selectors and workflow retry safety — 2026-12-18

- Current work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `2aab34ee692a46a10a9e3fcd072b5f0168760e23`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Branch comparison at checkpoint: `diverged`, 820 ahead / 525 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch observations: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to either protected branch.
- Added the read-only `manufacturing.reference_data.read` tool. It reuses `ManufacturingService::pageData` and returns bounded active products, accessible warehouses, work centers, work stations and BOM headers with model-only selectors. Output excludes tenant/workspace/branch identifiers, inventory balances, costing, financial accounts, ledger mappings, capacity override internals and employee details. Rows without valid product unit selectors are not exposed; each section is capped at 50.
- Added a feature regression test for selector accuracy across a product, warehouse, work center, station and approved BOM, order-independent selector matching, and output minimization. Added non-member denial coverage. PromptComposer, Action Catalog, Operation Matrix, Page Inventory and local testing documentation were updated.
- Tightened workflow retry semantics: a step can be prepared again only when a preview failed before creating a child action. Existing child actions that are failed, cancelled or expired cannot be retried under the old snapshot/idempotency key; a new workflow is required.
- Prior Project Accounting and sequential workflow regression tests remain authored but unexecuted. All tests, migrations, static checks, frontend builds, browser/API validation and security suite remain intentionally deferred to the single final verification phase. No current-head test pass is claimed.
- Remaining implementation: finish the safe operation audit over the 131 mapped page modules, reconcile model-facing catalog/route coverage, and document excluded human-only operations. Then run one final exact-HEAD full matrix (SQLite and MySQL 8.4 suites, migration rollback/reapply, Pint/PHP checks, OpenAPI, frontend/type/contract/build, browser/API/accessibility and dependency security). Owner-side WAMP acceptance remains after that phase.


## Workflow dependency validation and manufacturing-reference continuation — 2026-12-18

- Branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `9920235cae51b31f4fb859810c8d8e3f672eaf8b`.
- PR #166 remains OPEN / Draft / unmerged, target `development`.
- Branch comparison: `diverged`, 824 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- Sequential workflow hardening: data bindings can populate only required child input properties, and only from required scalar outputs of an earlier completed step with a compatible type. Optional child arguments cannot be filled through workflow bindings.
- Added workflow regression assertions for rejection of optional binding targets, encrypted-at-rest child arguments and append-only workflow audit events. Existing lifecycle coverage still checks dependent project creation → daily-log creation, separate approvals, cancellation without reversing completed effects, idempotent parent execution and scope isolation.
- Manufacturing reference selector read and its regression test remain in place. The reference directory is bounded and excludes inventory balances, finance, costing, branch IDs, internal tenant/workspace identifiers and staff details. Production-order write capability remains governed by the currently registered action catalog; the reader itself does not grant create/reserve/schedule/issue/post operations.
- Tests have not been run, as requested; no full-suite, migration, static, build, browser or security result is claimed for current HEAD. Commits in this tranche use `[skip ci]` to defer validation to the consolidated final phase.
- Next: continue auditing mapped page operations for safe, domain-backed read/draft/update coverage; keep settlement, posting, payroll PII, tax filing, credentials/security, external effects, publish, bulk and destructive operations under dedicated human gates. After implementation completes, run the exact-HEAD full test and security matrix, then keep PR Draft/unmerged for local WAMP acceptance.


## Project progress report detail read and current continuation — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `9798b69ceb46900f2249d39307cc4f995bd42b24`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. No merge/rebase/cherry-pick.
- Latest comparison: `diverged`, 826 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed.
- Added `projects.progress.report.details.read` in ActionsToolProvider and a scoped `ProjectAccountingService::assistantProgressReportDetails` service method. It requires the exact project and report selectors from existing authorized reads, reuses project branch visibility, validates report ownership, caps stage detail at 50 rows, omits submitter/approver IDs and tenant/workspace ownership values, and includes financial progress only with `finance.view`.
- Added a regression assertion to the existing Project Accounting lifecycle feature test for stage-level readback, the financial permission path and output minimization. PromptComposer, operation coverage and page inventory were updated.
- Workflow sequence validation now requires dependency bindings to target required child inputs only; a regression test rejects a binding to the optional `workforce_count` input. Workflow tests also assert encrypted child arguments and append-only event behavior.
- Manufacturing reference selector read and its branch/member/privacy regression coverage remain in place.
- Tests, migrations, static checks, browser/API, frontend builds and security workflows remain deliberately deferred. No current-head verification pass is claimed.
- Remaining implementation is the safe page/operation audit across 131 mapped modules, with explicit human-only exclusions retained. Final exact-head verification (SQLite, MySQL 8.4, migration rollback/reapply, Pint/PHP, OpenAPI, frontend/type/build, browser/API/accessibility and dependency security) is one consolidated phase after implementation completion. PR #166 stays Draft/unmerged for local WAMP acceptance.


## Project progress report stage-detail reader — 2026-12-18

- Added `projects.progress.report.details.read` to the registered read catalog. It accepts a project and report selector already obtained from authorized project reads, reuses the Project Accounting service's tenant/workspace/branch visibility checks, validates that the report belongs to the project, and returns at most 50 stage items.
- Financial progress is included only with `finance.view`; submitter/approver identities and internal tenant/workspace IDs are excluded. The detail endpoint queries only the selected report rather than loading the full project dashboard.
- Added regression assertions for stage details, financial output and minimized fields, plus denial for a user without tenant membership. No tests have been executed; this remains pending the single final verification phase.


## Workflow interruption recovery regression and Project Reporting read — 2026-12-18

- Work branch: `feature/flame-full-application-intelligence`; pre-checkpoint HEAD: `356564ca19b9b28760e1cc32c96a19cd371e8eb2`.
- PR #166 remains OPEN / Draft / unmerged, target `development`. Never merge without explicit owner approval.
- Branch comparison: `diverged`, 832 ahead / 525 behind, merge base `0339f608ea3055254128e7008210a1311838a14d`.
- Protected branch refs: `development` = `d41b1e37acb6deb693ea607923c74f790ad33976`; `main` = `0339f608ea3055254128e7008210a1311838a14d`; no protected ref was written.
- Project Reporting: added `projects.progress.report.details.read` and `ProjectAccountingService::assistantProgressReportDetails`. It queries only the selected authorized project/report (not the full dashboard), validates project and report ownership and branch visibility, caps stage rows at 50, filters financial progress by `finance.view`, and excludes submitter/approver identities and internal ownership metadata. Tests and prompt/catalog/matrix/inventory documentation were added.
- Workflow safety: dependency bindings now target required child inputs only. Existing child actions in failed/cancelled/expired state cannot be retried under the old snapshot. Preview-only failures without a child action may prepare a fresh child preview.
- Workflow regression coverage now includes: parent idempotency, per-step approval, typed required-scalar binding, optional-target rejection, read-tool rejection, tenant/user scope, cancellation without reversing completed business effects, encrypted step arguments, immutable event mutation/deletion rejection, and interrupted-step reconciliation without re-execution.
- Manufacturing reference selector read remains available for products, warehouses, work centers, work stations and BOMs; selectors are internal only, and the reader does not grant stock movement, order scheduling, material issue, output posting or costing operations.
- All new test coverage is authored but has not been run. No current-HEAD test, build, migration, browser/API, static or security pass is claimed; the full matrix remains deferred to one consolidated final phase.
- Next: continue auditing the 131 mapped pages for safe domain-backed reads/draft/update coverage and keep sensitive financial posting, payments/settlement, HR PII, tax filing, credentials/security, external effects, publishing and destructive/bulk operations under dedicated human gates.


## Flame Manufacturing production-execution tranche — 2026-12-18

- Active work branch: feature/flame-full-application-intelligence. Latest verified implementation commit before this checkpoint update: 4efa895f144e00c5aba623e9bc384139803113e3 (permission correction); preceding implementation commit: a83ff4d7de1f00975d3b6e1cb870c6229f11d0b1.
- PR #166 remains OPEN / Draft / unmerged, with base development. Latest comparison: diverged, 835 commits ahead / 525 behind, merge base 0339f608ea3055254128e7008210a1311838a14d. No merge or rebase was performed.
- Protected refs remained unchanged: development d41b1e37acb6deb693ea607923c74f790ad33976; main 0339f608ea3055254128e7008210a1311838a14d. No commit, push, merge, rebase or direct update was made to either protected branch.
- Added seven real, approval-gated production-order tools to ManufacturingActionToolProvider, backed by existing ManufacturingService methods: capacity-aware scheduling; material reservation; start/pause/resume; finance-gated completion; finance-gated material consumption; finance-gated production output; and per-operation start/complete. Cancellation is not exposed.
- All new order actions require manufacturing.view and manufacturing.manage because their preview reads the existing scoped order-details service. Material consumption, output and completion additionally require finance.manage. ActionLifecycle keeps per-action preview, snapshot approval, freshness checking and idempotent execution; a workflow parent does not approve any child.
- manufacturing.order.details.read now provides bounded, model-only material and operation selector IDs and reserved material quantities. It still excludes operator identities, finance amounts/accounts, ledger links and event IDs. Selectors are exact same-order follow-up inputs and must not be shown to users.
- Intentionally not exposed: production cancellation, WIP reversal, direct-cost posting, employee/operator time logs, BOM approval, costing-policy changes and ledger-account mapping changes. These remain human-controlled.
- The manufacturing page inventory remains a 131-module route/controller/operation-family inventory, not a claim that all 131 pages are operationally complete. Manufacturing index and order pages now document the newly available actions, but their overall page status remains partial pending full page-level operation verification.
- Tool inventory after this tranche: 135 distinct source-level model-facing keys and 90 approval-gated business writes. This is a source inventory count, not per-user availability. The catalog and operation matrix were reconciled to the registered provider inventory.
- Changed implementation/test/documentation paths: app/Ai/Actions/Providers/ManufacturingActionToolProvider.php; app/Ai/Actions/Providers/ActionsToolProvider.php; app/Ai/Core/Orchestration/PromptComposer.php; tests/Feature/Ai/Actions/ManufacturingActionToolProviderTest.php; tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php; docs/flame/ACTION_CATALOG.md; docs/flame/OPERATION_COVERAGE_MATRIX.md; docs/flame/PAGE_CAPABILITY_INVENTORY.md.
- Tests: regression coverage has been authored/extended for exact tool registration, role filtering, bounded model-only selectors, independent pending previews and no business side effects during preview. These tests have NOT been executed. No PHP, Laravel, Pint, TypeScript, build, migration, MySQL, SQLite, browser/API or security run is claimed for this tranche; all remain for the one consolidated final test phase.
- Static review found and corrected the read-permission requirement: every new order action explicitly requires manufacturing.view as well as manufacturing.manage; financially sensitive actions also require finance.manage. The test asserts these permission sets.
- Next action: continue auditing the remaining page/module operations against their real domain services; then complete corresponding registered tools, tests and inventory updates. Keep the final test matrix deferred until implementation coverage is complete.


## Flame Manufacturing BOM operation draft — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: e64de15127718719373f25a7d07dc8c30d5cc20a adds the BOM operation preview/action and its regression coverage.
- Added manufacturing.bom.operation.draft.create, backed by ManufacturingService::addBomOperation. A dedicated service preview checks active Workspace membership, workspace-wide manager role, draft BOM ownership, active work center, branch visibility and optional station membership in that center. User-facing preview includes labels only.
- Tool permission is manufacturing.view + manufacturing.manage; labor and overhead rates are fixed at zero so this operation cannot create costing data. The action is separately previewed and approved; it does not approve the BOM or affect stock.
- Updated tool registration/permission assertions and the Manufacturing order-read feature fixture to create a pending action preview while the BOM is still draft, without executing the business mutation. Tests have NOT been run.
- Files changed in the implementation commit: app/Services/Manufacturing/ManufacturingService.php, app/Ai/Actions/Providers/ManufacturingActionToolProvider.php, tests/Feature/Ai/Actions/ManufacturingActionToolProviderTest.php, tests/Feature/Ai/Actions/ManufacturingOrdersReadToolTest.php.
- This documentation commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and the three durable checkpoints.
- Current source inventory count: 136 distinct model-facing tool keys, 91 approval-gated business writes. The 131 page-module inventory remains a route/controller/operation-family map; no claim that all 131 modules are fully operational.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No changes were made to development or main.
- Current-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing the remaining mapped modules for real domain-backed read/write gaps. Maintain human-only limits for payment/settlement, HR-sensitive records, tax submission, credentials, external communications, publication and destructive/bulk actions.


## Flame Workspace ledger read tranche — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 0427c2a4a1def3947df128057cfba60d2eb40255 adds the new ledger reader, provider registration and regression coverage.
- Added finance.ledger.entries.read through WorkspaceLedgerReadToolProvider and ReadWorkspaceLedgerEntries. The service reuses FinancialAccountAuthorization and requires finance.view; it applies Tenant/Workspace pinning, active membership, branch-scope and financial-account branch checks.
- Filters: from/to (maximum 93 days), entry type, branch, account, bounded text search and limit (maximum 30). Results include bounded entry headers and up to 40 debit/credit lines each. Account/cost-center labels are suppressed outside the actor's branch scope.
- Output excludes database entry/line/creator/tenant/workspace IDs, reversal foreign keys, idempotency keys/hashes and all mutation controls. The tool is read-only and cannot post, edit, reverse, settle or reconcile.
- Test added: WorkspaceLedgerReadToolTest covers filtered read, header/line allowlisting, internal-field minimization, range rejection and denial without Tenant membership. Tests have NOT been run.
- Implementation paths: app/Services/Financial/ReadWorkspaceLedgerEntries.php; app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceLedgerReadToolTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 137 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is still a route/controller/operation-family map and not a claim of full CRUD coverage on every page.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Current-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing mapped Workspace accounting/payables/receivables, bank reconciliation and cheque operations for safe read gaps; keep posting, settlement, imports and financial reversals behind their dedicated human flows.


## Flame Workspace bank reconciliation aggregate read — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: ac6dd8f466704f1ee9f7cbb84fc19cee01e1f57b adds finance.bank.reconciliation.summary.read through WorkspaceLedgerReadToolProvider and FinancialDocumentService::assistantBankReconciliationSummary.
- Follow-up refactor commit: 36a3a327742e3578b6774edfb8797ea6cac04e65 injects FinancialDocumentService into the provider; no service locator is used in the read dispatch.
- The new read requires finance.view and reuses FinancialDocumentService::workspace plus its server-derived financial branch scope. Optional account filtering is validated against active Tenant/Workspace ownership and branch visibility.
- The service defaults to the last 30 days, caps any requested date range at 93 days, and returns aggregate counts for unmatched/matched/ignored statuses plus absolute transaction totals grouped by currency. It does not return individual bank statement rows, descriptions, external references, cheque numbers, match identities, or database IDs.
- The action does not import CSV, match or allocate transactions, ignore/restore rows, post journals or settle documents. Those remain human-operated.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php. It creates a bank CSV fixture, verifies aggregate totals and sensitive-field exclusion, checks non-member denial and rejects a date range above 93 days. Tests have NOT been run.
- Implementation paths: app/Services/Financial/FinancialDocumentService.php; app/Ai/Actions/Providers/WorkspaceLedgerReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 138 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is still a page-module map; the new bank summary does not make the entire page operationally complete.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing safely bounded financial-document and receivable/payable read surfaces; individual payment/settlement, imports, reconciliation mutations, cheque instruments and all irreversible financial actions remain human-controlled until separately designed and approved.


## Flame Workspace payables/receivables read tranche — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 8567e028b6ca29045606677f51dad0704d4e87c4 adds finance.payables.read and finance.receivables.read via WorkspaceFinancialDocumentsReadToolProvider.
- Both tools call FinancialDocumentService::assistantFinancialDocumentsRead, which reuses the service's finance.view Workspace authorization and server-derived financial branch scope. User results are capped at 30 documents and can be filtered by document number, status and limit.
- DTO allowlist: document number, issue date, due date, currency, total amount, settled amount, remaining amount and status. Supplier/customer identities, contact information, payment rows, notes, internal IDs, account IDs, journal IDs and creator IDs are excluded.
- Payroll-linked payables are always excluded with payroll_slip_id IS NULL; financial view permission does not override payroll privacy. No financial payment/collection/settlement/post/edit/reversal operation is exposed.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceFinancialDocumentsReadToolTest.php. It creates a supplier receipt and a posted sale through existing Operations services, checks returned payables/receivables summaries and forbidden-field exclusion, and denies a user without Tenant membership. Tests have NOT been run.
- Implementation paths: app/Services/Financial/FinancialDocumentService.php; app/Ai/Actions/Providers/WorkspaceFinancialDocumentsReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceFinancialDocumentsReadToolTest.php.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 140 distinct model-facing tool keys, 91 approval-gated business writes. The 131-page inventory is a traceability map and is not a claim that every page has complete CRUD operations.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain deferred until implementation coverage is complete.
- Next: continue auditing module gaps against their real domain services; maintain human-only boundaries for payments, external submission, publication, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame Workspace cost-center operations — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 1b25430a3391332c96c8773ef0cd3e69d981fa51 adds the cost-center reader/provider/actions and regression test.
- Follow-up fix: a485bc2406ef2fe184db07c5e00ba30298a6c7f5 captures expectedRevision inside the SetFinancialReferenceStatus transaction closure and removes unused imports.
- Added finance.cost_centers.read, finance.cost_center.create and finance.cost_center.status.set through WorkspaceCostCenterToolProvider. The reader calls ListWorkspaceCostCenters, enforces finance.view and branch visibility, and returns at most 50 names/codes/statuses/branch labels.
- selector_id and expected_revision are model-only and are not user-facing. Shared centers are visible alongside branch centers assigned to the current user; branch-owned centers remain scope-filtered.
- Create uses CreateCostCenter; status uses SetFinancialReferenceStatus. Both require finance.manage and server-side membership, active Workspace, entitlement and branch checks. Every write has its own action preview and explicit approval. No delete action exists.
- Status writes use a revision fingerprint generated by the directory and recomputed inside the locked domain transaction; stale revisions are rejected.
- Regression test added: tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php. It covers bounded/minimized read, preview without mutation, approved create, approved status update, stale-revision rejection and outsider denial. Tests have NOT been run.
- Files changed: app/Services/Financial/ListWorkspaceCostCenters.php; app/Services/Financial/SetFinancialReferenceStatus.php; app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php; plus this PromptComposer/catalog/matrix/inventory/checkpoint update.
- Current source inventory count: 143 distinct model-facing tool keys, 93 approval-gated business writes. The 131-page inventory remains a traceability map and is not a claim that every page is complete.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Exact-head tests, Pint/PHP checks, SQLite/MySQL migrations, frontend builds, browser/API and security workflows remain pending until implementation coverage is complete.
- Next: continue auditing the remaining mapped modules for real domain-backed gaps, preserving human-only boundaries for ledger posting, financial settlement, cheques, tax submissions, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame model tool-catalog capacity correction — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Current source inventory at this point: 143 distinct model-facing keys, 93 approval-gated business writes.
- Audit found a runtime exposure mismatch: AiExtensionRegistry defaulted to 128 definitions / 96,000 bytes, below the newly registered source inventory, so later providers could be silently omitted from the model's available tool list.
- Updated config/ai.php and .env.example defaults to AI_MAX_TOOL_DEFINITIONS=192 and AI_MAX_TOOL_DEFINITIONS_BYTES=192000. Updated ACTION_CATALOG.md to warn hosts with explicit environment overrides to raise them to these values.
- Added a unit regression assertion in tests/Unit/Ai/AiExtensionRegistryTest.php that catalog defaults are at least 143 definitions and 192,000 bytes. Tests have NOT been run.
- This change does not add tool keys or business operations; it makes the already-registered 143-key inventory available subject to the user's real permissions/profile and configured byte limit.
- Any deployment with cached configuration or an explicit lower AI_MAX_TOOL_DEFINITIONS / AI_MAX_TOOL_DEFINITIONS_BYTES value must clear/rebuild configuration and set the variables at the updated values before the newly registered tools are visible.
- Next: continue auditing remaining finance and non-finance page operations, then run all current-head validation as the final stage.


## Flame financial category status operations — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 9a5922b760caff81a6e70955a32676a4c28e817c adds finance.category.status.set, active/inactive category filtering and revision-aware status execution.
- Follow-up hardening commit: 1c5de864d1dbb45a61e08e44658d17db9858a9c0 adds a current-Workspace recheck at execution, fixes a redundant directory limit and adds the missing DB facade import in tests.
- finance.categories.read now returns active and inactive income/expense categories, optional type/status filters, system flags and a SHA-256 expected_revision for each row. category_id and expected_revision are model-only and must never be presented to users.
- finance.category.status.set is a new ActionsToolProvider write requiring finance.manage plus workspace-wide financial-reference authorization. Preview checks the exact current revision. Execution calls SetFinancialReferenceStatus::setCategoryStatus, which rechecks the revision again inside the locked domain transaction and records the existing financial.category.status_changed audit event.
- System categories are blocked from deactivation both during preview and inside the domain service. No delete or arbitrary category edit is exposed.
- Regression coverage added to tests/Feature/Ai/Actions/FinancialBudgetActionLifecycleTest.php: active/inactive listing, approved deactivate/reactivate, stale revision rejection and system-category protection. Tests have NOT been run.
- Updated source count: 144 distinct model-facing tool keys and 94 approval-gated business writes (ActionsToolProvider now 42 definitions: 29 reads and 13 writes). The default catalog capacity remains 192 definitions / 192,000 bytes.
- Documentation/checkpoint commit updates PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Full exact-head validation, Pint/PHP checks, SQLite/MySQL migration tests, frontend build, API/UI tests and security scans remain pending until implementation coverage is complete.
- Next: continue auditing mapped modules for real domain-backed gaps, preserve human-only boundaries for ledger posting, financial settlement, cheques, tax submissions, credentials, destructive operations, payroll-sensitive records and mass exports.


## Flame Data Exchange status read — 2026-12-18

- Active branch: feature/flame-full-application-intelligence.
- Implementation commit: 186453c827c6754ddfa6b209a6f4358f64e1b1dc adds data.exchange.status.read through WorkspaceDataExchangeStatusReadToolProvider and ReadWorkspaceDataExchangeStatus.
- Test correction commit: 35200c041c8c1eddf275c7d5ba50aaca95a7eb83 corrects the import fixture: DataImportService::upload stores status uploaded and does not dispatch PrepareDataImportJob until the mapping/validation workflow proceeds. The test now asserts the real uploaded status rather than expecting an untriggered job.
- The service reuses DataImportService::dashboard and DataExportService::dashboard, preserving active Tenant/Workspace membership, WorkspaceWideAccess, operations.view, export finance visibility and branch filtering. The provider is restricted to owner/admin/manager roles.
- The returned DTO contains up to 10 recent import and export job summaries per direction: resource, format, status, bounded row counters and timestamps. File names, private paths, raw payloads, column mappings, error messages, internal IDs, idempotency metadata and download URLs are omitted.
- The tool does not upload, map, validate, confirm, create, download or delete imports/exports. Bulk data operations remain user-controlled.
- Regression test added: tests/Feature/Ai/Actions/DataExchangeStatusReadToolTest.php. It creates an uploaded import and queued export using existing domain services, verifies limited status fields and sensitive metadata exclusion, checks non-member denial, and ensures non-workspace-wide roles do not receive the tool. Tests have NOT been run.
- Implementation files: app/Services/DataExchange/ReadWorkspaceDataExchangeStatus.php; app/Ai/Actions/Providers/WorkspaceDataExchangeStatusReadToolProvider.php; app/Ai/Actions/ActionsServiceProvider.php; tests/Feature/Ai/Actions/DataExchangeStatusReadToolTest.php.
- Documentation/checkpoint updates cover PromptComposer, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and all three durable checkpoints.
- Current source inventory count: 145 distinct model-facing tool keys, 94 approval-gated business writes. The model catalog default is 192 definitions / 192,000 bytes. This status reader does not convert either Data Exchange page into full operational coverage.
- PR #166 remains Draft/open/unmerged. Do not merge or rebase. No updates to development or main.
- Exact-head tests, Pint/PHP checks, SQLite/MySQL migration tests, frontend build, API/UI tests and security scans remain pending until implementation coverage is complete.
- Next: continue auditing mapped modules for safe domain-backed gaps; bulk import/export, file downloads, credentials, external communications, destructive operations, payroll-sensitive records and mass exports remain human-controlled.


## Flame Webhook delivery status read and bank-date validation fix — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Current branch HEAD at this checkpoint update: `09e440aa71a9b2545a4f4a4f1f953a7276bc1409`. Bank-date parser correction: `de255ba34cf290c03dd92edf75e0377609edb43c`. Invalid-calendar regression test: `4503d98802d5d41539689610c05b6bcfdf2f4973`; its class-reference correction: `9e1c0c77753ad1c203fc2d9a8babbbfdfce1c275`.
- Branch comparison: diverged, 865 commits ahead / 552 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase, cherry-pick or reconcile this divergence automatically.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `development` HEAD is `eb7541c463c7d7c9c0441e571d211e3347750f64`; `main` HEAD is `0339f608ea3055254128e7008210a1311838a14d`. No commits were made to either branch.
- Added `integrations.webhook.delivery.summary.read`, provided by `WorkspaceWebhookStatusReadToolProvider` and backed by `WebhookService::assistantDeliveryStatusSummary`. It returns aggregate counts for the last 30 days across queued/sending/retrying/delivered/failed/other. Access is limited to the active Workspace and owner/admin/manager users with `operations.view`. Endpoint names/URLs, event subscriptions, signing secrets, payloads, response codes, error text and per-delivery IDs are excluded. It cannot create, disable, rotate, retry, delete or send Webhooks.
- Regression test `tests/Feature/Ai/Actions/WebhookDeliveryStatusReadToolTest.php` covers counts, privacy exclusions, nonmember denial and role filtering. PromptComposer guidance and `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php` now describe and assert the capability. Tests are NOT yet confirmed passing.
- CI on pre-correction SHA `c0a721e1654079d9bce3b9a743ce4d2099fa8885` exposed a PHP ParseError at `FinancialDocumentService.php:2341` during Wayfinder. Commit `de255ba34cf290c03dd92edf75e0377609edb43c` fixes the escaped `Throwable` token and date regex in `normalizeAssistantBankDate`, so valid `YYYY-MM-DD` dates match and malformed calendar dates are rejected through validation.
- Added an invalid-calendar regression test to `WorkspaceBankReconciliationSummaryReadTest`. Neither this test nor the new Webhook read test has been locally run.
- Inventory now records **146 distinct model-facing tool keys** and **94 approval-gated business writes**. The 131-page inventory is a route/operation traceability map, not proof of complete CRUD coverage on every page.
- Exact-head push workflows for `09e440aa71a9b2545a4f4a4f1f953a7276bc1409`: `tests` run `50394921309` queued; `security-audit` run `50394921265` queued; `operations-mysql` run `50394921278` pending. No result has been counted as a pass. Earlier security success was only for pre-correction SHA `c0a721e` and is not acceptance of current source.
- Relevant changed files include `app/Services/Financial/FinancialDocumentService.php`, `tests/Feature/Ai/Actions/WorkspaceBankReconciliationSummaryReadTest.php`, `app/Services/Integrations/WebhookService.php`, `app/Ai/Actions/Providers/WorkspaceWebhookStatusReadToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, `tests/Feature/Ai/Actions/WebhookDeliveryStatusReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Next: continue auditing mapped modules for safe domain-backed capabilities. After implementation coverage is complete, run the consolidated exact-head tests, builds, migration/database variants, browser/API/accessibility checks and security review. Keep payroll-sensitive operations, payment/settlement, tax submissions, credentials, destructive/bulk actions and external effects human-controlled.


## Flame SMS delivery status summary — 2026-12-18

- Active branch: `feature/flame-full-application-intelligence`.
- Current branch HEAD after this tranche's documentation: `343263d229747b06a54de04f83ef16907f619292`. SMS domain summary service: `eea4b5997ca774a24aafdf741d096a03e10d2924`; provider: `19dd34f150458af91faeb7e36ae50cc5d39ece0b`; tool registration: `a8e9c04460a7eaa9984425aebd349dffc22999c9`; regression tests: `8352ee869c895c86a786bab3af0c5580aa2bf91d`; PromptComposer guidance: `b32c3bd4165ff6fa4e985f3b95291d353160ef15`; prompt regression assertions: `d36c6c450044f8bafc5cc21026d71638a0abd592`.
- Branch comparison: diverged, 878 commits ahead / 552 behind `development`; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not merge, rebase, cherry-pick or reconcile this divergence automatically.
- PR #166 remains OPEN / Draft / unmerged, based on `development`. `development` HEAD is `eb7541c463c7d7c9c0441e571d211e3347750f64`; `main` HEAD is `0339f608ea3055254128e7008210a1311838a14d`. No commits were made to either branch.
- Added `integrations.sms.delivery.summary.read`, provided by `WorkspaceSmsStatusReadToolProvider`, backed by `SmsService::assistantDeliveryStatusSummary`. It counts only aggregate statuses over the last 30 days: queued, sending, retrying, sent, delivered, failed and other. The domain service enforces current Tenant membership, `operations.view` and WorkspaceWideAccess; the provider also requires a trusted active business Workspace and restricts roles to owner/admin/manager.
- The SMS summary does NOT reuse the existing dashboard payload, because that payload includes recipient names and phone numbers, consent details, per-message rows and provider error metadata. The new method returns only Workspace name, fixed period, total count and status counts. Recipient identity, phone, message body, consent records, provider IDs, response codes and error text are excluded. It does not change consent, edit templates, configure providers or send messages.
- Regression test `tests/Feature/Ai/Actions/WorkspaceSmsStatusReadToolTest.php` checks aggregate counts, 30-day cutoff, unknown-status bucketing, privacy exclusions, tenant membership and role filtering. PromptComposer guidance and its unit test also cover this tool. Neither feature/unit test has been confirmed passing.
- Push triggered on tool test commit `8352ee869c895c86a786bab3af0c5580aa2bf91d` produced runs `50395492291` (operations-mysql), `50395492306` (tests), `50395492404` (security-audit), all cancelled while newer branch commits superseded the push. They are not test failures and are not passes. Runs for PromptComposer/test commit `d36c6c450044f8bafc5cc21026d71638a0abd592`: `50395553303` (security-audit), `50395553260` (operations-mysql), `50395553253` (tests) were in progress at last check. No results have been counted as passed.
- Inventory now records **147 distinct model-facing tool keys** and **94 approval-gated business writes**. The 131-page inventory is a route/operation traceability map, not proof of complete CRUD coverage on every page.
- Files changed in this tranche: `app/Services/Integrations/SmsService.php`, new `app/Ai/Actions/Providers/WorkspaceSmsStatusReadToolProvider.php`, `app/Ai/Actions/ActionsServiceProvider.php`, new `tests/Feature/Ai/Actions/WorkspaceSmsStatusReadToolTest.php`, `app/Ai/Core/Orchestration/PromptComposer.php`, `tests/Unit/Ai/Core/Orchestration/PromptComposerVerticalGuidanceTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md` and `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Next: continue auditing mapped modules for safe domain-backed capabilities. After implementation coverage is complete, run the consolidated exact-head tests, builds, migration/database variants, browser/API/accessibility checks and security review. Keep SMS sending, consent/template/configuration changes, API token issuance/revocation, Webhook mutation/retry, payment/settlement, tax submissions, payroll-sensitive operations, credentials, destructive/bulk actions and external effects human-controlled.


## Flame CI correction — duplicate SMS provider registration — 2026-12-18

- Code correction commit: `7e6d886932302189698bdc2257a7b7c3af60d893` removes the duplicate `WorkspaceSmsStatusReadToolProvider` import, singleton binding and ToolRegistry tag from `app/Ai/Actions/ActionsServiceProvider.php`. One import, binding and tag remain.
- The CI run group for PromptComposer/test commit `d36c6c450044f8bafc5cc21026d71638a0abd592` failed before PHPUnit, migrations or vulnerability scanning could proceed: `composer install` invoked Laravel package discovery, which threw a FatalError because the SMS provider class was imported twice. The MySQL rollback/reapply step then also failed at bootstrap for the same reason. This is a registration defect introduced by the duplicate update, not evidence that Composer dependencies themselves are vulnerable.
- Failed runs attributable to that same bootstrap error: security audit `50395553303`; operations MySQL `50395553260`; tests `50395553253`. No test or migration result from these jobs is accepted as a pass or code-level failure beyond the bootstrap issue.
- New exact-head CI for `7e6d886932302189698bdc2257a7b7c3af60d893`: browser `50396037977`, MySQL `50396038010`, security audit `50396037965`, tests `50396038007`; all were in progress at checkpoint time.
- Branch comparison immediately before this checkpoint commit: diverged, 882 ahead / 552 behind `development`, merge base `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. `development` is `eb7541c463c7d7c9c0441e571d211e3347750f64`, `main` is `0339f608ea3055254128e7008210a1311838a14d`; neither branch was modified.
- Current source inventory remains 147 model-facing keys / 94 approval-gated business writes. No test has yet been reported green for the new SMS/Webhook status features.
- Next: verify current-head workflows after the duplicate registration fix. Continue adding domain-backed, privacy-minimized capabilities and leave full final validation until implementation coverage is completed.


## Flame continuation — Decimal-safe finalized payroll report — 2026-12-18

- Working branch: \`feature/flame-full-application-intelligence\`; baseline HEAD before this tranche: \`11a9345f46669e1515836519a705255f598c3809\`.
- Added read-only \`workspace.payroll.finalized.report.read\` under \`payroll.compensation.view\`. It reuses the existing report-page query and Decimal-safe aggregation; it does not introduce a second calculation path.
- Reads only issued payslips in locked payroll runs and locked periods, incorporates posted correction lines, groups by workspace/branch/cost center, keeps currency totals separate, and accepts a maximum of 93 calendar days inclusive.
- Output is capped at 100 grouped rows and 20 currency totals. Employee names/rows, dimension and database IDs, slip line details, correction reasons, calculation snapshots and journal links are excluded. PayrollAuthorization rechecks the active Tenant/Workspace and branch scope.
- Added regression coverage for exact Decimal addition, two currencies, branch-only report visibility and internal-identifier minimization. Added PromptComposer guidance and updated the Action Catalog, operation matrix and page inventory.
- Exact-head validation on baseline \`11a9345f...\`: SQLite full PHPUnit, purchase receipt integrity, workflow regression and migration rollback/reapply passed; MySQL 8.4 full suite and migration rollback/reapply passed; Assistant 4 browser/accessibility, browser-to-Laravel API and action/form approval lifecycle passed; Security Audit passed. \`composer ci:check:static\` alone failed on an import-order issue in \`ProjectAccountingService.php\`; that formatter-only issue is corrected in this tranche. Frontend contract/build and separate Loyalty tests were skipped after the static step failed; live inference/load testing remained skipped by environment gates.
- New exact-head CI must run after this commit. No local PHP/PHPUnit run is claimed.
- Changed files: Payroll report controller/provider, PromptComposer, Payroll provider and prompt regression tests, Action Catalog, operation matrix, page inventory, and ProjectAccountingService import formatting; this checkpoint is appended to the repo and Flame handoff files.
- Next: verify all exact-head checks; then continue remaining dashboard and page-level capability gaps. Human approval remains mandatory for payroll calculation, approval, posting, disbursement, corrections, contract lifecycle, and external/legal side effects.
- Branch safety: keep \`main\` and \`development\` untouched; PR #166 remains OPEN / Draft / unmerged. This continuation is not merge authorization.



## Flame exact-head CI review — 2026-12-18

- Tested code commit: \`028c86b897a85d4edcb6130e6daa68dd034299e2\` on \`feature/flame-full-application-intelligence\`.
- SQLite full PHPUnit suite, SQLite purchase receipt integrity, workflow regression and migration rollback/reapply all passed. Frontend dependencies and Wayfinder generation passed.
- Assistant 4 browser/accessibility, browser-to-Laravel API, and action/form approval lifecycle passed.
- Composer/npm dependency security audit passed.
- MySQL 8.4 schema migrations passed; the complete MySQL Laravel suite and MySQL rollback/reapply were still running/pending at the last check. Do not mark the MySQL suite green until the workflow reports success.
- Static quality gate failed only on formatting in \`PayrollActionToolProvider.php\` and \`WorkspacePayrollReportController.php\`: PHPDoc spacing, string concatenation spacing, import order, and redundant blank lines. No application/test failure was reported by that step. A formatting-only correction is prepared on the same feature branch; exact-head static validation must be rerun.
- Since static quality failed, OpenAPI lint, frontend contract tests, frontend build and Loyalty regression stages were skipped. Live Qwen/Piper/Whisper and gated authenticated AI load tests remained environment-gated/skipped.
- Current code SHA under review: \`028c86b897a85d4edcb6130e6daa68dd034299e2\`. Next: commit formatting correction using an expected-HEAD lease, rerun exact-head validation, then continue adding finance-authorized project portfolio metrics.
- \`main\` and \`development\` were not changed. PR #166 remains OPEN / Draft / unmerged; no merge authorization has been granted.



## Flame latest CI correction — 2026-12-18

- Formatting-only commit \`e7152b464b17a17679a87abb70585ef09ea10b14\` fixed all reported style issues except one import-order difference in \`WorkspacePayrollReportController.php\`: Pint requires \`User\` before \`Workspace\`. This is corrected in the immediately following feature-branch commit.
- On \`e7152b4\`, exact-head SQLite full PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply passed. Assistant 4 browser/accessibility, browser-to-Laravel API and action/form lifecycle passed. Composer/npm security audits passed.
- Static quality reported exactly one remaining style issue (the import order above). Frontend contract/build steps were skipped because the static gate failed.
- MySQL 8.4 migrations passed on the earlier code commit; the latest exact-head MySQL suite remains in progress and its final outcome must be checked before declaring MySQL green.
- Next: verify static on the import-order correction and finish exact-head MySQL/browser runs; then continue finance-gated project portfolio dashboard metrics.
- \`main\` unchanged; \`development\` is not being edited; PR #166 stays open/draft/unmerged.



## Flame continuation — Workspace settings summary reader — 2026-12-19

- Feature branch HEAD before this checkpoint update: `4eb5af67c25b60c8818e4bdea7366d73d4ff82f0`; implementation/test source validated by CI is at `a151803d0f1ee2942f29610d6afedfda9d993a71`.
- Added the read-only tool `workspace.settings.summary.read` for the existing `workspaces/settings/edit.tsx` page. It uses `WorkspaceAuthorization::assertCanManage`, verifies trusted active business Tenant/Workspace context, and returns only name, slug, type and owner-only archive capability. Organization legal/tax/contact/address data and internal identifiers are excluded; update/archive/restore remain human-operated.
- Added `WorkspaceSettingsReadToolTest` for owner success, regular-member denial, mismatched active Workspace denial and output minimization. Registered the provider, updated PromptComposer and reconciled the three Flame inventory documents.
- Exact implementation-head runs on `a151803d0f1ee2942f29610d6afedfda9d993a71`: Security Audit `50477786794` succeeded; Tests `50477786825` pending; MySQL 8.4 `50477786797` in progress; Browser/API `50477786789` in progress at checkpoint time. Do not mark this tranche validated until all required runs finish.
- Current protected refs observed: `development` `ed8c1e52d4dffffed4293c93ff3bad62ffa79143`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged. No protected branch was modified.
- Existing aggregate key counts in the Flame documents are inconsistent (126/81, 127/82 and 169/94 variants); reconcile directly from all registered provider definitions before publishing totals.
- Next: inspect exact-head test/MySQL/browser logs, fix only verified issues, complete key-count reconciliation and continue safe, service-backed page coverage. WAMP acceptance remains pending owner-side validation.


## Flame Personal Finance metadata update — 2026-12-19

- Branch: feature/flame-full-application-intelligence; current starting code commit: ddee21390cc6febcab4b11661ca732650d751b1b.
- Added two private owner-only approval-gated tools: personal.finance.budget.update and personal.finance.goal.update. Only name and target amount can change; all linked/category/currency/date/branch/status fields are preserved.
- Added revision fingerprints to budget/goal read results, dedicated row-locking domain services, stale-revision checks, audit event keys/metadata, prompt guidance and ActionsServiceProvider registration.
- New regression verifies selector/revision output, stale rejection, pending-before-approval, approved execution, preserved linked fields, audit records and no ledger changes.
- Updated the source key inventory from 214 to 216 unique keys / 30 providers (90 read-only, 124 approval-gated writes, one form draft, one navigation helper). Existing runtime catalog limits remain 192 definitions / 192,000 bytes.
- Files changed: PersonalFinancePlanningActionToolProvider.php, UpdatePersonalFinancialBudget.php, UpdatePersonalSavingGoal.php, ActionsServiceProvider.php, PersonalFinancePageReadToolProvider.php, RecordAuditEvent.php, PromptComposer.php, PersonalFinanceActionLifecycleTest.php, PromptComposerVerticalGuidanceTest.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md, both Flame checkpoint files and docs/DEVELOPMENT_CHECKPOINT.md.
- Tests: pending exact-head execution; no green status claimed. WAMP owner acceptance and live authenticated Qwen/Piper/Whisper checks remain pending.
- Safety: no transfer, deposit, payment, transaction/ledger mutation, settlement or balance operation was added. main and development remain untouched; PR #166 stays open/draft/unmerged.
- Next: run feature tests and exact-head CI; fix only evidence-backed failures, then re-run affected checks.


## Flame exact-head CI and personal finance planning metadata — 2026-12-19

- Branch: feature/flame-full-application-intelligence; latest application/test head: f544ae08137240b0d60294bd7f3479a3c1c0dd66.
- Added two owner-only approval-gated metadata operations: personal.finance.budget.update and personal.finance.goal.update; selector/revision read-back, row-lock stale checks, audit events, prompt guidance and owner approval tests are included.
- Exact-head security audit 50517777776: SUCCESS (Composer and npm audit steps passed).
- Exact-head MySQL run 50517777676: schema migrations passed; full Laravel suite running; rollback/reapply pending.
- Exact-head full tests run 50517777671: pending / no jobs yet. Earlier recovery-head ddee213 SQLite full suite, receipt integrity, workflow regression and SQLite migration rollback/reapply passed; static checks were still running. These earlier results are not exact-head certification.
- Browser/API workflow passed on ddee213; exact f544ae0 browser/API run has not yet been observed.
- No Windows/WAMP owner acceptance, live Qwen, or Persian Piper/Faster-Whisper checks are claimed.
- Protected branches are untouched; PR #166 remains Draft/open/unmerged. Do not merge or rebase.
- Next: inspect exact-head test/MySQL/browser results; fix only evidence-backed failures, then update this checkpoint with final outcomes.


## Flame personal finance CI correction — 2026-12-19

- Failing exact-head test: PersonalFinanceActionLifecycleTest::test_private_owner_can_update_budget_and_goal_metadata_only_after_approval_and_fresh_revision.
- Cause: test's simulated concurrent update wrote a Tenant-scoped FinancialBudget while CurrentTenant was null. The model correctly denied the save.
- Fix: set the test owner's Personal Finance Tenant only for the fixture write, then restore the empty request context before exercising ActionLifecycleService. No production authorization was relaxed.
- Parent branch HEAD: ec49a19f0818e36b29470563453c03282ecb86d2. Exact corrected-head CI must rerun.

## Tenant-scoped assertion correction — 2026-12-19

- Follow-up fixture review found the private budget/goal lifecycle test also needed its Personal Finance Tenant active for LedgerEntry baseline queries and Eloquent `fresh()` assertions; otherwise TenantScope intentionally returns no row when CurrentTenant is null.
- The test now activates the authenticated owner's personal Tenant/Workspace after private tool read-back, retains that test context through scoped assertions, and performs the concurrent fixture write inside that same scope. The AI action still receives the unmodified private conversation context with null tenant/workspace markers; no production authorization changes.
- Previous exact-head test on 96302517de257d8cbff6db72928a9411376e1963 was still running when this test-only correction was prepared; new exact-head SQLite/MySQL/security CI will be the acceptance source.

## Audit metadata contract correction — 2026-12-19

- Exact-head SQLite suite at `eefb0063f6556cea458d53fba76d1317df1ae075` completed 1,435 tests / 13,776 assertions / 13 skipped, with one error in the new budget/goal update lifecycle: generic audit normalization expected a workspace `role` field and did not normalize `changed_fields` for the new event keys.
- Added explicit audit normalization for `financial.budget.updated` and `financial.saving_goal.updated`; the allowlist accepts only `name` and `target_amount`, rejects empty/unknown field sets and stores no financial values or personal details. Regression now checks the exact stored audit metadata.
- The failing exact-head test confirms the earlier tenant-scope fixture correction worked: the lifecycle proceeded through successful budget domain update and reached audit writing. No production authorization or money-movement behavior was changed.
- Re-run SQLite, MySQL and security workflows on the new exact head; no pass is claimed yet.

## Exact-head CI and formatting follow-up — 2026-12-19

- Implementation and audit behavior are at `d53251897a3cfa0e47bd4a7e0892104028f58216`.
- Exact-head run `50519091681`: full SQLite PHPUnit suite passed **1,435 tests / 13,795 assertions / 13 skipped**; purchase-receipt integrity tests passed; workflow regression tests passed; SQLite migrations rolled back and reapplied successfully. Frontend dependencies installed and Wayfinder generation passed.
- The same run failed only at `composer ci:check:static` because Pint requires reordered imports and imported Tenant/Workspace types in the new test PHPDoc. The test/import/docblock-only correction is included in this commit; production behavior was not changed. OpenAPI, frontend contract/build and loyalty steps were skipped after this formatting gate.
- Exact-head security audit run `50519091470`: **success** (Composer and npm dependency audits).
- MySQL 8.4 run `50519091442`: schema migrations passed; complete Laravel suite was still running; rollback/reapply had not started at this checkpoint update.
- Live Qwen, authenticated staging, browser/API and Persian Piper/Faster-Whisper workflows were skipped by current secret/trigger gates; no live inference or voice acceptance is claimed. Local Windows/WAMP acceptance remains outstanding.
- Source inventory: 216 keys / 30 providers (90 reads, 124 approval-gated writes, one form-draft helper, one navigation helper); runtime limit stays 192 definitions / 192,000 bytes.
- `development` and `main` untouched; PR #166 open/Draft/unmerged. Do not merge or rebase.

## Personal Finance custom category creation — 2026-12-19

- Added `personal.finance.category.create` as an owner-only private action. Input is limited to income/expense type and a 1–120 character name; safe icon/color defaults are supplied by the existing domain service.
- Preview checks exact private Tenant/Workspace scope and case-insensitive duplicates. Execution uses `CreateFinancialCategory`, which rechecks owner/workspace-wide finance permissions, locks the workspace, synchronizes the chart of accounts and records the existing audit event. Explicit approval is mandatory.
- Regression covers tool discovery, no category creation while pending, approved creation, duplicate rejection and unchanged ledger count.
- Inventory becomes 217 unique keys / 30 providers: 90 read-only, 125 approval-gated writes, one form-draft and one navigation helper. Runtime cap stays 192 definitions / 192,000 bytes.
- Exact-head CI for this new operation is pending. Previous 572c26d baseline: SQLite suite 1,435 tests / 13,795 assertions / 13 skipped, Pint/static, OpenAPI, frontend contract/build and Loyalty passed; security audit passed. MySQL 8.4 had migrations passed and Laravel suite still running at last poll.
- `development` and `main` untouched; PR #166 open/Draft/unmerged. Do not merge or rebase.

## Category creation static-quality correction — 2026-12-19

- The category lifecycle regression completed successfully in the exact-head SQLite run for `3b419d3592082a7624933d0b938c6a87c6a0725f`; static quality then failed only on Pint formatting in the touched provider and one unused test import.
- Applied the Pint-reported import/PHPDoc/spacing corrections, removed the unused FinancialCategory test import, and added explicit PromptComposer guidance plus unit assertions for owner-approved metadata-only category creation.
- This is a formatting/prompt-contract correction; the category domain service, scope checks, duplicate policy and action execution remain unchanged. Exact-head tests/static/security/MySQL must rerun.

## Exact-head CI result — 2026-12-19

- Latest code/test commit: `08cf3d9e19283be46b6920deb3ee7d6616e83874` on `feature/flame-full-application-intelligence`.
- GitHub Actions `tests` run `50521104192`: successful. Full SQLite PHPUnit suite and Personal Finance lifecycle/category regressions passed; Pint/static quality, OpenAPI, frontend contract, frontend build, Loyalty regression and SQLite migration rollback/reapply passed.
- Security audit run `50521104231`: successful.
- MySQL 8.4 run `50521104207`: at the last verified poll, migrations had passed and the full Laravel suite was still running; rollback/reapply was pending. Do not mark the MySQL lane green until its final status is observed.
- New personal category action: `personal.finance.category.create`; owner-only private scope, income/expense enum, case-insensitive duplicate preview check, safe server defaults, explicit approval, existing domain service and audit integration. Regression checks pending-vs-approved creation, duplicate rejection and unchanged Ledger count.
- Inventory: 217 source keys / 30 providers (90 read-only, 125 approval-gated writes, one form-draft and one navigation helper); runtime output cap remains 192 definitions / 192,000 bytes.
- Windows/WAMP owner acceptance and live Qwen/Piper/Faster-Whisper checks are not claimed. `development` and `main` remain untouched; PR #166 stays open/Draft/unmerged. Do not merge or rebase.
- Next: confirm MySQL final result, then continue closing safe read/action gaps from the 131-page inventory.

## Final verification — 2026-12-19

- Current branch: `feature/flame-full-application-intelligence`.
- Latest branch HEAD: `0c098aa00392c4853f1165bbdf42e72ecfd25a15` (documentation/checkpoint-only commit).
- Latest code/test commit: `08cf3d9e19283be46b6920deb3ee7d6616e83874`.
- GitHub Actions run `50521104192` — **success**: full SQLite PHPUnit suite; purchase receipt integrity; workflow regression; SQLite migration rollback/reapply; Wayfinder generation; static quality/Pint; OpenAPI lint; frontend contract tests; frontend build; loyalty regression.
- GitHub Actions run `50521104207` — **success**: MySQL 8.4 migrations, complete Laravel suite, and MySQL migration rollback/reapply.
- GitHub Actions run `50521104231` — **success**: Composer and npm dependency security audits.
- GitHub Actions run `50521104195` — **success**: browser/API validation.
- Delivered Personal Finance capabilities: custom category create; budget/goal create and status; revision-checked limited name/target edits; account create/rename/status; recurring reminder create/update/pause/resume and due-occurrence review. All writes remain owner-only, private-conversation scoped, previewed and explicitly approved.
- Category creation accepts only income/expense and a name; safe defaults and duplicate rejection are server-side. Budget/goal edits are limited to name and target amount; linked/category/date/currency/status fields remain unchanged.
- No transaction posting/reversal, transfer, deposit, payment, settlement, ledger mutation or balance change has been added. Those and other sensitive external side effects remain outside Flame's autonomous write scope.
- Source inventory: **217 keys / 30 providers** — 90 read-only, 125 approval-gated writes, one form-draft helper, one navigation helper. Runtime tool-definition cap: 192 / 192,000 bytes.
- Windows/WAMP user acceptance and live Qwen/Piper/Faster-Whisper with real configured secrets remain unverified; no claim is made for those environments.
- `development` HEAD remains `5025b7206f11cd52b054680de421aea2e1bd0200`; `main` HEAD remains `0339f608ea3055254128e7008210a1311838a14d`. Neither branch was changed.
- PR #166 remains OPEN / Draft / unmerged. Branch comparison remains highly divergent from development (ahead 1,375 / behind 1,043); do not merge or rebase without explicit owner authorization.
- Next: continue closing low-risk gaps in the route/page capability inventory and expand dedicated regression coverage. Full CRUD parity across all 131 inventoried pages is not claimed.

## Flame plain-text knowledge ingestion handoff — 2026-12-19

- Feature branch code/test commit: `e6adad39aeaa49fd3469d79ed0be95e01c13b3d5`; branch: `feature/flame-full-application-intelligence`.
- Added `workspace.knowledge.source.create_text`: manager-only active business Workspace, `workspace.manage`, explicit `confirm_ingest=true`, separate approval, content-free preview, 2,400 Unicode characters / 9,600 UTF-8 bytes, encrypted action arguments and encrypted knowledge-source storage with searchable chunk indexing.
- Added feature tests for approval gating, manager-only access, preview privacy, encrypted storage/indexing and size/confirmation failures; added PromptComposer contract assertions. Exact-head tests and four GitHub Actions jobs were still in progress at the last check: tests `50550380427`, MySQL `50550380682`, security `50550380450`, browser/API `50550380477`. No passing claim until results complete.
- Inventory: 233 keys / 37 providers (96 reads, 135 approved writes, one form draft, one navigation helper). Not full CRUD parity.
- Protected refs unchanged: development `da090896ae49c07d472dd3ad81214db5a6338152`; main `0339f608ea3055254128e7008210a1311838a14d`. PR #166 open/draft/unmerged. Divergence: 1,510 ahead / 1,060 behind development. Do not merge or rebase.
- Local WAMP and live voice/model acceptance remain pending.
- Next: validate exact-head Actions results; fix failures, then continue closing audited capability gaps.


## Flame text-ingestion regression handoff — 2026-12-19

- Current implementation/test commit: `8edd0fb0cd2cd551de88f656dc99d3e9e0c136e9` on `feature/flame-full-application-intelligence`. The regression verifies the pending chat response is content-free, persisted action arguments are encrypted at rest, and the stored preview contains only Workspace/title/size metadata.
- Input bound is 2,400 characters / 9,600 bytes because the shared tool-schema validator caps strings at 4,096 characters and serialized arguments at 16 KiB. Do not raise this tool limit without changing/reviewing the validator limits.
- Exact-head CI is pending: tests `50550527770`, MySQL 8.4 `50550527710`, security audit `50550527704`; no browser/API run was present in the last exact-head query. Older `e6adad39...` workflow results do not validate this latest commit.
- Inventory: 233 keys / 37 providers (96 reads, 135 approval-gated writes, 1 draft helper, 1 navigation helper). The 131-page inventory is not full CRUD parity.
- development `da090896ae49c07d472dd3ad81214db5a6338152` and main `0339f608ea3055254128e7008210a1311838a14d` remain untouched; PR #166 open/draft/unmerged; branch divergence 1,510 ahead / 1,060 behind. No merge or rebase.
- WAMP and live voice/model acceptance remain pending. Next: verify this exact commit's CI and resolve failures, then continue remaining audited gaps.


## Flame PromptComposer syntax fix handoff — 2026-12-19

- Current code/test commit: `86159f8b11b9f833ef622e1809cc0e02d7b9a362`.
- Previous exact-head test commit `8edd0fb0...` failed because PromptComposer had a missing comma between adjacent system-prompt array strings; CI reported PHP ParseError at line 19 with cascading test failures. Do not represent that run as green.
- `86159f8b11b9f833ef622e1809cc0e02d7b9a362` adds the missing comma. Its exact-head CI was queued/in progress at last poll: tests `50550796197`; MySQL `50550796192`; browser/API `50550796209`; security `50550796185`. Wait for these exact runs before marking success.
- Text ingest implementation stays manager-only, approval-gated, encrypted, preview-content-free, capped at 2,400 chars / 9,600 bytes. Inventory 233 keys /37 providers, not full CRUD parity.
- development `da090896ae49c07d472dd3ad81214db5a6338152` and main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open/draft/unmerged. Divergence 1,510 ahead /1,060 behind. No merge/rebase.
- WAMP and live voice/model acceptance pending. Next: verify exact-head CI then continue knowledge read guidance/page gaps.


## Flame source-title and date-regression handoff — 2026-12-19

- Latest code/test commit: `e5884b3485ed4315341d2e000b2e67006338ed73`.
- Preview now uses `source_title` to avoid collision with the generic action title; the sanitized approval summary explicitly names the intended source but excludes its content. Regression verifies the title is visible and text is hidden in both pending response and stored preview.
- Regression also verifies indexed knowledge chunk content is encrypted at rest (raw DB ciphertext differs from source text; decrypted model cast returns the original).
- Prior exact-head commit `86159f8b...` ran 1,467 tests / 14,049 assertions: 5 failures / 13 skipped. One was the newly introduced title expectation and is fixed. Four were date-boundary failures in cheque-aging/reminder and hospitality/restaurant report tests due app-timezone test fixtures and organization-timezone calculations near midnight; only those test methods now freeze time at noon.
- New exact-head CI queued at 23:01:38Z: tests `50551184948`, security `50551184969`, browser/API `50551184980`, MySQL `50551184935`. Await actual results.
- The 2,400-character / 9,600-byte bound, manager-only Workspace scope, separate explicit approval, encrypted action/source/chunk content and content-free preview remain in place. Binary upload/content replacement still open.
- Inventory 233 tools / 37 providers; not full CRUD parity. development `da090896ae49c07d472dd3ad81214db5a6338152` and main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open/draft/unmerged, no merge/rebase; divergence 1,510 ahead /1,060 behind.
- WAMP/live model/voice acceptance pending. Next: verify exact-head workflows and continue remaining read-only knowledge-search/page gaps.


## Flame knowledge-search handoff — 2026-12-19

- Current code/test commit: `08d81e011c57f408b0d65114d509e4f538d77898`.
- PromptComposer now directs Flame to use the existing read-only `workspace.knowledge.search` tool only when registered, with focused 2–500 character queries and at most five short results (default three). Titles/excerpts remain untrusted data; identify source titles; hide internal refs/IDs/files/checksums/paths; never imply excerpts are complete documents.
- New contract assertions and operation matrix documentation added. Existing tool still enforces active Workspace membership, read permission and bounded source attribution.
- Text ingest remains manager-only, separately approval-gated and limited to 2,400 chars / 9,600 bytes; action args, source file and indexed chunks are encrypted; approval summary shows source title but not document content. Binary upload/content replacement not provided.
- Four near-midnight tests now pin time to noon in only the affected methods. The preceding `86159f8b...` run failed with five tests (one title-display assertion plus four date rollover failures). Fixes are included in `e5884b3485ed4315341d2e000b2e67006338ed73`, but e588 exact-head runs were not confirmed green.
- Exact-head CI for this commit queued/running at 23:03:29Z: tests `50551373332`, security `50551373380`, browser/API `50551373330`, MySQL `50551373419`.
- Inventory 233 tool keys /37 providers; not full CRUD parity for all 131 pages. development `da090896ae49c07d472dd3ad81214db5a6338152`, main `0339f608ea3055254128e7008210a1311838a14d` unchanged; PR #166 open/draft/unmerged; divergence 1,510 ahead /1,060 behind; no merge/rebase.
- WAMP/live model/voice acceptance pending. Next: verify exact-head CI and continue remaining capability gaps.


## Flame text-source replacement handoff — 2026-12-19

- Latest code/test SHA: `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` on `feature/flame-full-application-intelligence`.
- Added manager-only `workspace.knowledge.source.replace_text` for ready TXT/Markdown/CSV. Requires active business Workspace, `workspace.manage`, `confirm_replace=true`, exact source timestamp/revision and separate explicit approval. Preserves source ID/title, caps at 2,400 characters / 9,600 bytes, encrypts source file and search chunks, excludes new content from preview and reports old-file cleanup via `cleanup_pending`. PDF/image replacement and binary upload remain unsupported.
- Tests verify no mutation before approval, content-free preview/chat response, encrypted action arguments/file/chunks, approved replacement, stable source ID/title, old source cleanup, stale revision rejection, missing confirmation, size limit and manager-only access. Prompt contract tests and catalog/coverage/page inventory updated to **234 keys / 37 providers** (96 reads, 136 approved writes, one form draft, one navigation helper).
- Exact-head CI for `3ffc1b6e0eb89aeeee2e5501c43fd2302afeb9ea` all passed: SQLite/quality `50553978026` (1,469 tests / 14,164 assertions / 13 skipped; integrity/workflow/migration/static/API contract/frontend build success; separate loyalty job skipped), MySQL 8.4 `50553978042` (1,468 passed / 1 skipped), browser/API `50553978096` (success), security `50553978063` (success). Live Qwen/Piper/Whisper and external staging load were skipped.
- `development` `da090896ae49c07d472dd3ad81214db5a6338152` and `main` `0339f608ea3055254128e7008210a1311838a14d` unchanged. Comparison: 1,523 ahead / 1,060 behind (diverged). PR #166 OPEN / Draft / unmerged, base development. No merge/rebase.
- Windows/WAMP local acceptance and live model/voice acceptance remain pending. Do not alter existing `C:\\wamp64\\www\\lenya` development checkout.
- Next: continue binary document ingestion and versioning only after safe separate file lifecycle design; audit remaining page/action gaps and prepare isolated WAMP acceptance.


## Flame PDF/image version promotion handoff — 2026-12-19

- Estimated overall Flame completion: **66%**. This is a working estimate, not a test-based completeness metric. The source inventory is now **235 unique model-facing keys across 37 providers** (96 reads, 137 approval-gated business writes, one form-draft helper and one navigation helper). The 131-page map is not full CRUD parity.
- Code/test commit: `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`. Current feature branch/PR head after the documentation updates: `2f9fd6ee24ca36698d4c95a94fdbceaf58bc2fdb`. Code and tests were committed before the documentation-only updates.
- Added domain method `KnowledgeSourceManager::promoteDocumentVersionIfRevision` and manager-only action `workspace.knowledge.source.promote_version`. It accepts an already-uploaded, fully processed candidate only; it does not upload binaries. Both documents must be ready, have current exact revisions, belong to the same PDF/image family, have distinct content checksums, and contain searchable chunks. Execution verifies the two encrypted local files by decrypting them and comparing SHA-256 checksums, then atomically marks the old source `superseded`, retains its encrypted bytes/chunks, and activates the candidate as the next version with the canonical title.
- The management catalog now returns `version_number` and `is_current_version`, supports `status=superseded`, and remains manager-only. Previous versions are retained for history but excluded from current knowledge retrieval. Upload still uses the normal authenticated Workspace knowledge UI.
- Added two feature tests: approved PDF promotion/history retention and rejection of missing confirmation, stale candidate revision and cross-family replacement. Extended the manager-only discovery test to assert that regular members cannot discover version promotion.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md` to reflect 235 keys and the new operation. Local Windows/WAMP acceptance was not run and remains pending.
- Exact-code-head GitHub Actions for `979a6759d6a1b827f8a92eaa10279b2ec538ac0d` at last inspection: tests run `50558988528` pending (no job payload yet); browser/API `50558988529` in progress, job `156004940064`; security `50558988550` in progress, job `156004942880`; MySQL `50558988559` queued, job `156004943155`. No passing result is claimed for this new code yet.
- PR #166 remains **OPEN / Draft / unmerged**, base `development`. Branch comparison is diverged: **1,528 commits ahead / 1,070 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge, rebase or change to `development` or `main` was performed. Never merge without explicit user authorization.
- Next: inspect the four exact-code-head workflow results and fix any failures; then continue the remaining audited page/action gaps, investigate a bounded approval-safe binary-ingestion design, and keep AI runtime/voice configuration writes and local WAMP acceptance explicitly pending.

## Flame approved PDF/image version restoration handoff — 2026-12-19

- Added `KnowledgeSourceManager::restoreDocumentVersionIfRevision` and manager-only action `workspace.knowledge.source.restore_version` to `WorkspaceKnowledgeSourceManagementToolProvider`.
- Restore requires a ready active version and a superseded historical version from the same version-group UUID, exact current timestamp/HMAC revision for both sources, explicit confirmation and a separate action approval. Execution shares the document lifecycle lock with promotion, locks both rows in deterministic order, verifies both retained encrypted files against their SHA-256 checksums and verifies both encrypted searchable indexes exist.
- Restore appends a new version number rather than moving the sequence backwards; the historical file is reactivated under its canonical title and records `restored_from_version_number`. The former active source becomes superseded. No encrypted file or chunk is deleted.
- Tests: extended the promotion flow to restore version 1 as version 3 after promoting version 2; verifies active/superseded metadata and both retained files/chunk sets. Added rejection coverage for missing confirmation and unrelated version-group ID. Non-manager discovery checks now exclude both promote and restore actions.
- Latest exact code/test commit: `5868be44bac908dc8a262646699e71711f272174`. CI for this exact commit has been queued: workflows `50559354315` (security), `50559354316` (MySQL) and `50559354339` (tests); at last inspection security was in progress, MySQL queued and the test job had not yet been created. Do not claim these checks green until fetched.
- Earlier promotion-only code/test SHA `979a6759d6a1b827f8a92eaa10279b2ec538ac0d`: security and browser/API succeeded, MySQL was cancelled, and the full SQLite quality job remained in progress. This is not a complete green CI run.
- Branch remains `feature/flame-full-application-intelligence`; PR #166 open/Draft/unmerged, base `development`. Current divergence at latest ref inspection: **1,554 ahead / 1,070 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. Observed refs: feature `44bd3ac2947fda29f83659514ff9d627a0659f91`, development `b9baadd1589bb9bd9cba2076caa8b13ffdcc02c1`, main `0339f608ea3055254128e7008210a1311838a14d`. `main` remains unchanged; no branch update was made by this task outside the feature branch., merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; `development` and `main` were not changed.
- Local Windows/WAMP, live Qwen/Piper/Faster-Whisper and the remaining 131-page CRUD/action gaps remain pending. Next: verify all exact-head workflows for `5868be44bac908dc8a262646699e71711f272174`, resolve failures, then continue remaining audited page/action gaps and isolated WAMP acceptance.

## Latest CI correction — 2026-12-19

- SQLite full-suite run `50559354339` on the prior code/test SHA `5868be44bac908dc8a262646699e71711f272174` failed because the provider catalog had a missing comma between the promotion and restore tool definition arrays. The resulting `ParseError` at `WorkspaceKnowledgeSourceManagementToolProvider.php:504` prevented the provider from loading and caused cascaded tool-registration failures. This was the common root cause of the 55 assertion failures and 180 errors; do not treat them as independent feature regressions.
- Fixed the array separator in `app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php`. Fix commit and latest code/test SHA: `c0cf31d80640eb2a1051a68b499023e8b051ddfd`.
- Fresh exact-head CI is running for the fix SHA: `50559747907` tests, `50559747944` real AI browser/API and approval lifecycle, `50559747965` MySQL 8.4 and `50559748050` security. At last inspection all four were in progress; no green result is claimed yet.
- Previous failed SQLite totals: 1,472 tests, 11,515 assertions, 180 errors, 55 failures, 13 skipped. Fix the syntax error first, then inspect the fresh runs for independent failures. The previous MySQL attempt on the pre-fix SHA was cancelled.


## Flame knowledge version history read handoff — 2026-12-19

- Added manager-only read tool `workspace.knowledge.source.history.read` to `WorkspaceKnowledgeSourceManagementToolProvider`; it reads a maximum of 20 entries for a selected source and is scoped to the authenticated active business Workspace plus the source retention window.
- Added `KnowledgeSourceManager::listVersionHistoryForManagement`. It resolves version group UUID internally and never returns it. Non-versioned source returns one history entry; promoted/restored histories include grouped versions. Response contains only source ID, canonical title, MIME type, status, version number, current-version flag, lifecycle timestamps and opaque management revision.
- No original filename, checksum, raw metadata, storage path, encrypted file or document content is returned. Non-manager discovery remains denied.
- Tests extend catalog security test for single-entry history, promotion/restore test for multi-version history, safe output, and non-manager access.
- Latest feature branch code HEAD recorded: `8c8751dfb6b9905f3071369a680b684cf1774724`. CI for this latest code is not yet complete; earlier SHA `79da30be2b7f84cae5d75bb76a8059cafa51a730` was cancelled when this feature was added. Do not claim latest-head tests green until fresh SQLite, MySQL 8.4, security and browser/API/accessibility workflows finish.
- PR #166 remains open / Draft / unmerged, based on `development`. Never merge or rebase without explicit authorization. Main/development remain outside this task's edits.
- Next: verify current feature-head CI; fix failures, then continue remaining audited page/action gaps and isolated Windows/WAMP acceptance.


## Flame continuation checkpoint — 2026-12-19/20

- Current task branch: `feature/flame-full-application-intelligence`.
- Current feature HEAD: `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`. PR #166 remains OPEN / Draft / UNMERGED, base `development`.
- Reference state at this checkpoint: `development` = `4abfec3d804688cd7e00721346ae2904976e0114`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Branch comparison is diverged: 1,576 ahead / 1,140 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. No merge/rebase; no update to `main` or `development`.
- Flame source inventory: **237 unique keys / 37 providers** (97 read-only, 138 approval-gated business writes, one temporary form-draft helper, one authorized navigation helper). This remains a source-level count, not full CRUD parity for all 131 pages or a guarantee every definition appears in a single model turn.
- Knowledge-document lifecycle now includes manager-only catalog, safe version-history read, approval-gated PDF/image promotion and restoration. Version history read is bounded (1–20), Workspace/retention scoped and returns safe metadata only; no filename, storage path, checksum, raw metadata or document content is exposed. Promotion/restoration verify two current revisions and encrypted-file integrity; prior source/chunks remain encrypted and retained.
- A faulty intermediate history-tool edit had malformed/truncated the Provider file. The file is now restored from the last verified promotion/restore implementation and the history constant, route, definition and preview method were re-added at the correct positions. The current Provider is 77,629 bytes / 1,495 lines, one class, 9 definitions, with no known malformed revision-pattern line. Do not reapply the previous range-replacement patch.
- Latest exact-head CI for `92b4a6ab3906b8e2f96a5faf9fa25f7dabb07969`: `50561720901` browser/API/approval lifecycle (in progress; job `156013585790`, frontend/browser dependencies installing), `50561720922` MySQL 8.4 (in progress/queued), `50561720932` full tests (queued), `50561720870` security audit (Composer/npm audits completed successfully; cleanup was still running). Do not mark the branch green until all exact-head workflows finish.
- Latest completed browser run against the preceding malformed-history build failed because the provider catalog could not parse at its history definition; this is superseded by the restored Provider in the current HEAD. The earlier SQLite run also found a test preview assertion accessing the wrong response shape; it was corrected to read the persisted `AiActionRun::preview`. Re-run current exact-head tests to validate both corrections.
- Updated/current files across this tranche: `app/Ai/Actions/Providers/WorkspaceKnowledgeSourceManagementToolProvider.php`, `app/Ai/Knowledge/KnowledgeSourceManager.php`, `tests/Feature/Ai/Actions/WorkspaceKnowledgeSourceManagementToolTest.php`, `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, Flame checkpoint documents and `LOCAL-ACCEPTANCE.md`.
- Estimated overall Flame completion: **67%** (rough working estimate only; not a measured metric). Remaining high-priority work: current-head CI and fixes; remaining audited page/action gaps; a safe, authenticated binary-ingestion path if product policy permits; runtime/voice operator integration checks; isolated Windows/WAMP local acceptance. Do not claim full CRUD parity or local readiness yet.
- Next: collect all four workflows for current HEAD and fix any failures; then continue from this checkpoint without repeating completed lifecycle work.


## Flame continuation checkpoint — cost-center rename and CI rerun (2026-12-20)

- Active task branch: `feature/flame-full-application-intelligence`.
- Latest code/test commit at checkpoint creation: `68e1b533124b29d0a8827f64185911d8e51544d8`. Documentation updates follow as separate commits; inspect the branch ref before resuming.
- PR #166 remains OPEN / Draft / UNMERGED, base `development`. Latest comparison before these docs commits: **1,590 ahead / 1,140 behind**, merge base `0339f608ea3055254128e7008210a1311838a14d`. `main` and `development` were not modified by this task; no merge or rebase was performed.
- Provider inventory: **238 unique keys / 37 providers** (97 read-only, 139 approval-gated business writes, one temporary form-draft helper, one authorized navigation helper). This is a static source count; it is not proof of full CRUD across all 131 pages or of every key being sent to a single model turn. Runtime catalog remains bounded at 192 definitions / 192,000 bytes.
- New capability: `finance.cost_center.update` allows only a cost-center display-name change. It requires `finance.manage`, an active Workspace, the latest selector/revision from the directory and separate action approval. Preview is read-only. Execution calls `SetFinancialReferenceStatus::renameCostCenter`, rechecks active membership, branch access and revision under Workspace/cost-center row locks, and records `financial.cost_center.renamed`. Cost-center code, branch, balances, transactions and ledger entries are unchanged. Delete/code/branch reassignment remain unavailable.
- Regression: `tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php` now covers the approved rename lifecycle after status change, preservation of code/branch/status, stale-revision rejection and existing non-member denial.
- Knowledge-source features already present on this branch: manager-only bounded catalog/history, approved plain-text source lifecycle, PDF/image promotion and restoration with dual source revisions, encrypted-file checksum checks, retained prior encrypted versions/chunks and separate approvals. Binary upload itself still uses the authenticated Workspace UI.
- Latest exact code/test CI on `68e1b533124b29d0a8827f64185911d8e51544d8`: tests run `50562721092` / quality job `156016699181` in progress (full SQLite PHPUnit suite); MySQL run `50562721177` / job `156016700821` in progress (MySQL 8.4 migration step); security run `50562721136` completed successfully (Composer and npm dependency audits). A separate browser workflow was not triggered for this test-only fix commit. The preceding code commit `7623997cfcf1653da37ae7e92bf9457bab983255` has browser run `50562569559`; Assistant4 browser/accessibility and browser-to-Laravel API steps passed, and the real approval-lifecycle step was still running at last inspection.
- Previous SQLite failure on `7623997...` was a PHP parse error in the cost-center test file caused by a doubled namespace escape. Fixed in `68e1b533...`; the exact-head test run must confirm the fix and all rename tests.
- Updated in this tranche: `app/Services/Financial/SetFinancialReferenceStatus.php`, `app/Ai/Actions/Providers/WorkspaceCostCenterToolProvider.php`, `tests/Feature/Ai/Actions/WorkspaceCostCenterToolProviderTest.php`, action catalog, operation matrix and page inventory.
- Estimated overall Flame completion: **68%** (rough working estimate, not a measured metric). Remaining work includes exact-head CI completion/fixes, remaining audited page/action gaps, safe authenticated PDF/image upload design, live runtime/voice integration checks and isolated Windows/WAMP acceptance. Full 131-page CRUD parity and local readiness are not claimed.
- Next: collect final SQLite/MySQL and browser job results; repair any failures, then resume from this checkpoint without redoing the knowledge-version lifecycle or cost-center rename work.


## Flame audit-event correction — 2026-12-20

- Latest code/test commit: `d85c0faf82cd79e2e4641994a524c6f2913f6a15`. It includes the cost-center rename workflow, the allowlisted audit event `financial.cost_center.renamed`, bounded audit metadata normalization for `name_before` / `name_after`, and a regression assertion that the audit row is created with the correct subject and safe metadata.
- SQLite run on preceding commit `68e1b533124b29d0a8827f64185911d8e51544d8` completed 1,473 tests / 14,264 assertions but found one error: the new event key was missing from `RecordAuditEvent::SUBJECT_TYPES` and `METADATA_KEYS`. The cost-center write and audit are in one transaction, so the unsupported audit event caused the transaction to roll back. Added the subject mapping, exact metadata allowlist, and validation that both names are non-empty strings no longer than 120 characters.
- Latest exact-head CI for `d85c0faf82cd79e2e4641994a524c6f2913f6a15`: security run `50563031043` succeeded (Composer + npm dependency audits); MySQL 8.4 run `50563031034` / job `156017716670` is in progress (container and PHP setup succeeded; migration step pending/in progress); full SQLite tests run `50563031121` is pending/queued. Browser approval lifecycle previously passed on code commit `7623997cfcf1653da37ae7e92bf9457bab983255` (run `50562569559`); browser has not yet been rerun on this latest audit-only code/test change.
- Current task branch remains `feature/flame-full-application-intelligence`; PR #166 is OPEN / Draft / UNMERGED, base `development`. Never merge or rebase without explicit authorization. `main` remains unchanged, and `development` was not modified.
- Source inventory remains 238 keys / 37 providers (97 reads, 139 approval-gated business writes, one form-draft helper, one navigation helper). Estimated overall Flame completion remains 68% as a rough estimate; this is not full CRUD parity or local readiness.
- Next: collect the exact-head MySQL and SQLite outcomes, fix any remaining failures, and then continue the audited 131-page operation gaps and isolated Windows/WAMP acceptance.


## Cross-database audit assertion correction — 2026-12-20

- Cost-center domain/service and audit allowlist are validated by the MySQL 8.4 run. The complete MySQL suite reached **1,471 passed, 1 failed, 1 skipped (13,722 assertions)**; the sole failure was only the new audit test comparing JSON object key order. MySQL's JSON column returned the same `name_before` / `name_after` values in a different key order, which is not semantically significant.
- Fixed the regression to assert each decoded metadata field independently rather than comparing PHP associative arrays by insertion order. Test-only fix commit: `efdb3567b30471ecc979001ed197e6cffaebb270`.
- Fresh exact-head workflows for `efdb3567b30471ecc979001ed197e6cffaebb270`: tests `50563525462` (pending), MySQL 8.4 `50563525470` (in progress), security audit `50563525468` (in progress). Do not mark the suite green until these finish.
- The previous exact-head SQLite suite `50563031121` was still running when last inspected; no pass/fail result is claimed for it yet.
- No production code change was needed for this correction; the audit event is allowlisted, validated and recorded inside the same transaction as the cost-center rename.


## 2026-12-20 — Conflict-safe merge checkpoint

- PR #166 / branch: `feature/flame-full-application-intelligence`, target `development`.
- Reconciled recursive-tree overlaps: 33 shared changed files; all 419 development-only changed files are preserved. Twenty-seven shared files have combined blobs; six capability-sensitive provider/schema/test files intentionally retain the feature version. Three test files were extended with development-specific approval/idempotency and access-guard coverage.
- Knowledge-source quota management restored from development while keeping Flame's revision-checked editing, version promotion/restoration, history and reprocessing behavior.
- Added development manager-only knowledge catalog and PDF/image promotion prompt rules. Added the restaurant reservation tool provider to Flame registration.
- Two-parent merge commit prepared: `1f3659d81735820b024688e89d1836cd591cfd3d` (feature parent `7cb3d6d73932b171dc6e2df068891b447784445f`; development parent `4abfec3d804688cd7e00721346ae2904976e0114`).
- At this checkpoint, the merge commit has not yet been published and no CI/test result exists for it. Earlier CI runs on older commits are not proof for this merged tree.
- Next action: fast-forward the feature branch under an expected-head check, then validate the exact commit via GitHub CI and fix any failures before merging the PR into development. Main remains untouched.
