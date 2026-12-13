# FAKI — Task Register

Status values: `TODO`, `IN_PROGRESS`, `BLOCKED`, `DONE`, `VERIFIED`.

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| F-001 | Verify official repository and write access | VERIFIED | `moeinmehrabanstarboy/lenya-ci-public` |
| F-002 | Verify development base commit | VERIFIED | `15092388a9464a4b58dc6d9e97e67c75087ace08` |
| F-003 | Confirm FAKI branch was absent before assignment | VERIFIED | Checked before branch creation |
| F-004 | Create FAKI branch from exact development HEAD | VERIFIED | Base recorded in CHECKPOINT |
| F-005 | Review merged Juliet work and current development implementation | VERIFIED | PR #132 merged; historical branch retained |
| F-006 | Preserve exact original reference asset in FAKI folder | VERIFIED | Same Git blob and SHA-256 assertion |
| F-007 | Register FAKI branch in repository governance | VERIFIED | AGENTS.md and branch-governance.md |
| F-008 | Create durable FAKI recovery records | VERIFIED | STATUS, CHECKPOINT, ROADMAP, TASKS, DECISIONS, CHANGELOG, TEST-REPORT, SESSION-LOG and RESUME-GUIDE |
| F-009 | Update assistant identity from Lenya to FAKI | VERIFIED | Greeting/header/voice/accessibility labels; Lenya brand kept |
| F-010 | Preserve the three conversation modes | VERIFIED | Frontend contracts and authenticated browser mode switching |
| F-011 | Keep transcripts/text hidden in audio modes | VERIFIED | Frontend contract, mode-specific UI behavior and private audio checks |
| F-012 | Add FAKI frontend contract tests | VERIFIED | Six FAKI-specific UI contracts |
| F-013 | Add FAKI browser and responsive regression | VERIFIED | Desktop geometry and tablet/mobile overflow checks |
| F-014 | Add FAKI Actions workflow | VERIFIED | Dedicated workflow created and executed |
| F-015 | Exact-head frontend / TypeScript / format checks | IN_PROGRESS | FAKI frontend passed before formatter auto-commit; Oxfmt has canonically formatted the shared VAD contract; rerun PR after manual sync commit |
| F-016 | Exact-head browser / screenshot / SSIM | IN_PROGRESS | Prior SSIM 0.99014; latest-head image job rerunning |
| F-017 | MySQL and private voice persistence/access | VERIFIED | FAKI MySQL/CoreChat and private audio jobs passed; full-suite MySQL rerun pending |
| F-018 | Full SQLite/MySQL, browser, Persian voice and security regression | IN_PROGRESS | WebSocket voice WER 0.250; browser passed 11/11 + SSE/action flow; shared VAD contract fixed; exact-head SQLite/MySQL and security audit remain |
| F-019 | Review changes and open PR to development | IN_PROGRESS | PR #137 open; synced with development via merge commit |
| F-020 | Merge PR into development after acceptance criteria pass | TODO | Do not merge until exact-head suites and security audit pass |
| F-021 | Retain FAKI source branch and main boundary | VERIFIED | FAKI branch retained; main SHA unchanged |
| F-022 | Real Persian WebSocket ASR/TTS overlap and replay safety | VERIFIED | WER 0.250 ≤0.55; overlap=true; replay_rejected=true; disconnect/reconnect passed |
| F-023 | Preserve automatic business-resource code generation after development sync | VERIFIED | Real actions browser contract expects generated BR-numeric code; manual code field removed |
