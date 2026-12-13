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
| F-015 | Exact-head frontend / TypeScript / format checks | VERIFIED | FAKI workflow 49179006153 and general tests 49179006129 passed on exact head `b6706777`. |
| F-016 | Exact-head browser / geometry / responsive validation | VERIFIED | FAKI workflow 49179006153: authenticated DOM browser and 1680×936/tablet/mobile checks passed. Artifact 16703476016. |
| F-017 | MySQL and private voice persistence/access | VERIFIED | FAKI run 49179006153 and operations MySQL 49179006231 passed on MySQL 8.4. |
| F-018 | Full SQLite/MySQL, browser, Persian voice and security regression | VERIFIED | Runs 49179006129, 49179006231, 49179006155, 49179006142 and push audit 49179002636 all passed. PR-level security audit remains pending after Ready. |
| F-019 | Review changes and open PR to development | VERIFIED | Follow-up PR #145 is open against `development`, Draft, mergeable; branch is 53 ahead / 0 behind. |
| F-020 | Merge PR into development after acceptance criteria pass | IN_PROGRESS | Exact-head checks and push audit passed; mark PR #145 Ready, confirm PR-level audit, then merge to development. |
| F-021 | Retain FAKI source branch and main boundary | VERIFIED | Feature and historical branches retained; `main` SHA e8a458e96ed9d49595469aaa0a87c5961a044729 unchanged. |
| F-022 | Real Persian WebSocket ASR/TTS overlap and replay safety | VERIFIED | WER 0.250 ≤0.55; overlap=true; replay_rejected=true; disconnect/reconnect passed |
| F-023 | Preserve automatic business-resource code generation after development sync | VERIFIED | Real actions browser contract expects generated BR-numeric code; manual code field removed |
