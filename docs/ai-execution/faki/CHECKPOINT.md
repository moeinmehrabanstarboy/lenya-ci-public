# FAKI — Recovery Checkpoint

## Checkpoint identity

- Date: 2026-12-13
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-ai-experience-faki`
- Integration branch: `development`
- Base at branch creation: `15092388a9464a4b58dc6d9e97e67c75087ace08`
- Audited branch HEAD: `d45aac1aa044f415ad4fe67cabb4275725d0aab1`
- PR: #137 (Draft) → `development`
- `main`: unchanged
- Current stage: final exact-head validation and PR review

## Completed

1. Verified official repository and write access.
2. Created the FAKI branch from the verified `development` HEAD.
3. Confirmed PR #132 integrated the core Juliet AI experience in `development`; the old Juliet branch is historical and remains preserved.
4. Registered FAKI's branch scope in `AGENTS.md` and `docs/coordination/branch-governance.md`.
5. Added all durable FAKI recovery files.
6. Preserved the approved 1680×936 reference using the exact same Git blob as the original reference.
7. Updated assistant identity, greeting, chat header, voice status and accessible labels to FAKI while retaining Lenya product branding.
8. Connected the central speech bubble to actual assistant text replies and kept audio-mode guidance generic.
9. Added FAKI frontend and authenticated Playwright tests plus a dedicated GitHub Actions workflow.
10. FAKI visual regression passed with SSIM 0.99014; screenshot, geometry, overlay and difference/report were uploaded as a workflow artifact.
11. FAKI MySQL 8.4 voice persistence/ownership and private voice reply access jobs passed.
12. FAKI frontend formatter, lint/check, TypeScript, UI contracts and production build passed in the dedicated push workflow. The formatter then created canonical commit `d45aac1aa044f415ad4fe67cabb4275725d0aab1`.

## Validation details and caveats

- Push workflow run `49152974949` executed from the pre-autoformat commit `62cf715cdeb396359f8e8eb6a949d8cc9ef9b2ed`; all four FAKI jobs completed successfully.
- The run's formatter step committed the canonical formatting changes as `d45aac1aa044f415ad4fe67cabb4275725d0aab1`.
- PR run `49152979556` has successful MySQL, private voice access and visual jobs; the visual score was 0.99014.
- Its frontend formatter job `151203895737` ran against the pre-format tree during the concurrent branch update and reported the exact formatting changes later committed by the push workflow. A rerun was requested (job `151204973385`); verify its conclusion before treating the PR frontend check as green.
- The broad repository quality job also reported the same FAKI CSS/browser formatting during the update race. Do not weaken or remove formatter checks; verify on a fresh PR synchronization commit.
- Local WAMP, audio devices, Ollama/Qwen, RAG/citations and hardware performance cannot be certified from hosted CI.

## Current Git safeguards

- FAKI work remains on `feature/lenya-ai-experience-faki`.
- `development` is the integration target; merge only after required checks pass.
- `main` remains unchanged.
- Never force-push, rewrite history or delete old branches.
- Connector access does not expose the owner's local uncommitted changes; do not claim the local tree is clean.

## Exact next action

Finish the current FAKI test/checkpoint documentation commit. Verify the resulting new push and PR runs on the exact new HEAD. Resolve only failures shown by those fresh logs, then inspect the final 22-file PR diff and merge to `development` after the PR gates are satisfied.

## Resume procedure

Read `STATUS.md`, `CHECKPOINT.md`, `TASKS.md`, `TEST-REPORT.md` and `RESUME-GUIDE.md`. Fetch current branch and development refs, compare exact heads, inspect the latest FAKI Actions run and PR jobs, then continue from the first genuinely incomplete task.


## 2026-12-13 — Final validation checkpoint

- Current audited FAKI HEAD before the shared VAD-contract update: `851f09724a219e54a685fbaa52feb7238fd98bdd`.
- Development synchronization: merge commit `7857c8828253cec08050caefa201a9f2b186df3c`; current development head `d61a14b97975001745cdbad1e0c01b19c4c4ac47`; FAKI was 30 ahead / 0 behind.
- Live Persian HTTP aggregate WER 0.316; WebSocket WER 0.250; overlap, replay rejection and disconnect/reconnect passed.
- Real AI browser UI/accessibility, SSE/API, action/form lifecycle passed.
- Shared Assistant 4 Frontend VAD assertions still need a full rerun after aligning them with the final-decode VAD behavior.
- Security audit is skipped while PR #137 remains Draft; run it after marking PR ready once other checks pass.
- `main` SHA remains `e8a458e96ed9d49595469aaa0a87c5961a044729`.


## 2026-12-13 — Exact-head validation and formatter synchronization checkpoint

- Current FAKI branch HEAD: `baed7fd32bd08329b2ca62c55e5d373fae81923c`.
- Development HEAD: `d61a14b97975001745cdbad1e0c01b19c4c4ac47`; FAKI compares 32 ahead / 0 behind.
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; unchanged.
- Development business-code generator integration was preserved by normal merge commit `7857c8828253cec08050caefa201a9f2b186df3c`; real action browser expectations now verify automatic `BR-<digits>` codes and no longer provide a manual code.
- WebSocket ASR fix was proven by real Piper/Faster-Whisper: HTTP aggregate WER 0.316; WebSocket WER 0.250, overlap=true, replay_rejected=true and disconnect/reconnect passed.
- Real AI browser job passed 11/11 accessibility scenarios, SSE/API and action/form approval.
- Shared Assistant 4 VAD tests were aligned to final VAD enabled (partial 400/120 ms; final 600/400 ms). Oxfmt then made canonical line wraps in `baed7fd3`.
- All PR workflows for `baed7fd3` were marked `action_required` because the head moved via the GitHub Actions bot. Add a regular manual docs checkpoint commit after `baed7fd3`, then validate the exact new PR head.
- The full SQLite suite's previous 293/295 result came solely from the now-updated VAD expectations. Fresh SQLite/MySQL/Faki/Browser/Persian runs remain required.
- Security audit remains skipped while PR #137 is Draft. Convert it to ready only after required test suites pass; then wait for the real audit result.
- Do not merge until exact-head checks and the security audit pass. Keep `main` untouched and all branches preserved.

## 2026-12-13 — DOM-driven React interface follow-up (PR #145)

- Active repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/faki-dynamic-react-interface`.
- Integration PR: #145 → `development` (Draft, open).
- Feature HEAD at checkpoint: `3b6ec447f45cc9868ba664ea63cf891f1ef1ccd6`.
- Development HEAD: `b449e2a968fca404c2b336e6453143e465cd4b78`; comparison 22 ahead / 0 behind.
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; unchanged.
- Removed the full-page reference image from runtime rendering and removed the hidden/transparent overlays. The reference asset remains only in the documentation and regression inputs.
- Sidebar options are React buttons/links. Tools use the permission-filtered tools API; Memory opens the existing memory/knowledge manager; Automation filters write tools and preserves preview/explicit approval; settings route to existing settings.
- Existing conversation modes, composer, history, messages, audio privacy and action/form lifecycle are retained.
- A per-Workspace ref guard prevents repeated tool/form catalogue requests when the catalogue is empty or unavailable.
- Latest exact-head CI run at this checkpoint: FAKI push workflow 49174743548 and PR FAKI run 49174750035 are queued; AI browser 49174750094 and general tests 49174750058 are queued/pending; operations MySQL 49174750036 is queued. Security audit 49174750062 is skipped because PR #145 is Draft.
- Do not report the code as validated or merge-ready until those exact-head checks finish. Convert PR #145 to Ready only after other required checks pass so that the independent security audit executes.
- No force-push, history rewrite, branch deletion or change to `main`.

### Resume procedure for PR #145

1. Read this section plus `STATUS.md`, `ROADMAP.md` and `TEST-REPORT.md`.
2. Fetch the latest branch ref and PR #145 head; do not assume the SHA above is still current.
3. Compare `feature/faki-dynamic-react-interface` against `development`; require behind_by = 0.
4. Inspect the latest exact-head FAKI workflow, AI browser, tests, MySQL, Persian voice and formatter jobs.
5. Fix only failures shown by those logs, preserve all previous capabilities, and re-run.
6. Mark PR #145 ready only after required checks pass; then verify the actual dependency/security audit result.
7. Merge to `development` only after all gates pass. Keep `main` unchanged pending owner-machine acceptance.


## Authoritative checkpoint — 2026-12-13, exact head `b6706777aada6572628d6b031bbe6724c7533491`

- Branch: `feature/faki-dynamic-react-interface`; PR #145 → `development`, Open/Draft.
- `development`: `b9a4b3f635aa04f77ce4ef4f700ce9f7ab8b3738`; branch is 53 ahead / 0 behind.
- `main`: `e8a458e96ed9d49595469aaa0a87c5961a044729`; unchanged.
- Exact-head FAKI run 49179006153: all jobs passed (frontend, DOM browser, MySQL 8.4 and private voice isolation).
- Exact-head Juliet run 49179006122: all jobs passed.
- Exact-head general tests 49179006129: full SQLite/static/frontend/build suite passed.
- Exact-head AI browser 49179006155: real authenticated browser/API/SSE and action/form approval lifecycle passed.
- Exact-head operations MySQL 49179006231: full MySQL 8.4 suite and migration rollback/reapply passed.
- Assistant 2 49179006193, Assistant 4 49179006163, Assistant 1 review 49179006208, payment 49179006119 and Persian voice 49179006142 passed.
- Push-triggered dependency/security audit 49179002636 passed. PR-level audit remained skipped because the PR is Draft.
- Runtime reference screenshot is comparison-only; navigation, tools, memory, automation, chat modes and chat panel are real React/HTML/CSS/SVG.
- Fixed the form catalogue loading race: catalogue state updates no longer trigger navigation-effect reruns that close the forms panel.
- Next: mark PR Ready, wait for the PR-level security audit, review exact diff and merge to development only. Do not touch main.


## Final integration checkpoint — 2026-12-13

- PR #145 was merged into `development` with normal merge commit `bf685de07c0391f3892194845e40644ecc6695ce`.
- PR feature head: `a89266ea52d6cfa180e050edc9de14e048966de4`.
- Feature branch `feature/faki-dynamic-react-interface` remains preserved.
- Post-merge workflows on development all passed:
  - Security audit: 49181100633.
  - AI context-panel formatter: 49181100617.
  - MySQL 8.4 full Laravel suite + rollback/reapply: 49181100616.
  - Real AI browser, SSE/API and approval lifecycle: 49181100590.
  - Persian voice HTTP/WebSocket/replay protection: 49181100602.
  - SQLite, frontend contracts, static quality, build and Qwen3.5: 49181100583.
- `main` remains unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`.
- Runtime `/ai` is DOM-driven React/HTML/CSS/SVG; no screenshot overlay is rendered.
- The remaining gate is owner-machine WAMP/microphone/Ollama/RAG/performance acceptance before any release to main.
