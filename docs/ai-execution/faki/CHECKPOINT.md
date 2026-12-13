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
