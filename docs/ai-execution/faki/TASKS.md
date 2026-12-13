# FAKI — Task Register

Status values: `TODO`, `IN_PROGRESS`, `BLOCKED`, `DONE`, `VERIFIED`.

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| F-001 | Verify official repository and write access | VERIFIED | `moeinmehrabanstarboy/lenya-ci-public`; repository access verified |
| F-002 | Verify development base commit | VERIFIED | `15092388a9464a4b58dc6d9e97e67c75087ace08` |
| F-003 | Confirm FAKI branch was absent before assignment | VERIFIED | Checked before branch creation |
| F-004 | Create FAKI branch from exact development HEAD | VERIFIED | Exact base recorded in STATUS/CHECKPOINT |
| F-005 | Review merged Juliet work and current development implementation | VERIFIED | PR #132 merged; historical branch retained |
| F-006 | Preserve exact original reference asset in FAKI folder | VERIFIED | Same Git blob and SHA-256 assertion |
| F-007 | Register FAKI branch in repository governance | VERIFIED | AGENTS.md and branch-governance.md updated |
| F-008 | Create durable FAKI recovery records | VERIFIED | STATUS, CHECKPOINT, ROADMAP, TASKS, DECISIONS, CHANGELOG, TEST-REPORT, SESSION-LOG and RESUME-GUIDE |
| F-009 | Update assistant identity from Lenya to FAKI | VERIFIED | Greeting/header/voice/accessibility labels; Lenya brand kept |
| F-010 | Preserve the three conversation modes | VERIFIED | Frontend contracts and authenticated browser mode switching |
| F-011 | Keep transcripts/text hidden in audio modes | VERIFIED | Frontend contract, mode-specific UI behavior and private audio tests |
| F-012 | Add FAKI frontend contract tests | VERIFIED | Six contracts passed; add waveform-icon regression in the current commit |
| F-013 | Add FAKI browser and responsive regression | VERIFIED | Desktop geometry and tablet/mobile overflow checks passed |
| F-014 | Add FAKI Actions workflow | VERIFIED | Dedicated workflow created and executed |
| F-015 | Exact-head frontend / TypeScript / format checks | IN_PROGRESS | Passed in run 49152974949 before formatter auto-commit; verify latest PR rerun |
| F-016 | Exact-head browser / screenshot / SSIM | VERIFIED | PR run 49152979556; SSIM 0.99014 ≥ 0.98 |
| F-017 | MySQL and private voice persistence/access | VERIFIED | MySQL 8.4 and private audio jobs passed |
| F-018 | Relevant broader security, browser and dependency regressions | IN_PROGRESS | Full repo workflows still being inspected; security audit conditionally skipped in this PR |
| F-019 | Review changes and open PR to development | IN_PROGRESS | PR #137 is open as Draft; 22 files in compare |
| F-020 | Merge PR into development after acceptance criteria pass | TODO | Do not merge while fresh required checks are pending |
| F-021 | Retain FAKI source branch and main boundary | VERIFIED | FAKI branch retained; main SHA unchanged |
