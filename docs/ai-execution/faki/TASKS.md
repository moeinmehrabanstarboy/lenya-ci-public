# FAKI — Task Register

Status values: `TODO`, `IN_PROGRESS`, `BLOCKED`, `DONE`, `VERIFIED`.

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| F-001 | Verify official repository and write access | VERIFIED | `moeinmehrabanstarboy/lenya-ci-public`; GitHub repository metadata reports push/admin permission |
| F-002 | Verify development base commit | VERIFIED | `15092388a9464a4b58dc6d9e97e67c75087ace08` |
| F-003 | Confirm FAKI branch was absent before assignment | VERIFIED | Branch listing did not include FAKI before it was created |
| F-004 | Create FAKI branch from exact development HEAD | VERIFIED | `feature/lenya-ai-experience-faki` created from `15092388a9464a4b58dc6d9e97e67c75087ace08` |
| F-005 | Review merged Juliet work and current development implementation | VERIFIED | PR #132 merged; old Juliet branch has 0 ahead / 49 behind |
| F-006 | Preserve exact original reference asset in FAKI folder | IN_PROGRESS | Original blob and recorded SHA-256 identified; add byte-identical blob path |
| F-007 | Register FAKI branch in repository governance | IN_PROGRESS | Update AGENTS.md and branch-governance.md in bootstrap commit |
| F-008 | Create all durable FAKI recovery records | IN_PROGRESS | STATUS, CHECKPOINT, ROADMAP, TASKS, DECISIONS, CHANGELOG, TEST-REPORT, SESSION-LOG, RESUME-GUIDE |
| F-009 | Update assistant identity from Lenya to FAKI without renaming the product | TODO | Keep logo, product label and Lenya brand |
| F-010 | Preserve the three existing conversation modes | TODO | Text Chat, Voice Message and Live Voice |
| F-011 | Verify hidden transcripts and audio-only history behavior | TODO | Never expose transcript/body in audio modes |
| F-012 | Add FAKI frontend contract tests | TODO | FAKI-specific identity, brand and three-mode assertions |
| F-013 | Add FAKI browser and responsive regression | TODO | 1680×936, 1024×768 and 390×844 |
| F-014 | Add FAKI Actions workflow | TODO | Frontend, production build, Playwright, MySQL voice persistence/access |
| F-015 | Run exact-head frontend / TypeScript / format checks | TODO | Record actual FAKI SHA and result |
| F-016 | Run exact-head browser / screenshot / SSIM checks | TODO | Save reference/current/overlay/difference/report |
| F-017 | Run exact-head MySQL and Laravel voice tests | TODO | Include private audio ownership and Workspace access |
| F-018 | Run relevant security and dependency checks | TODO | Do not claim a broad penetration assessment from automated checks |
| F-019 | Review changes and open PR to development | TODO | Never commit to main |
| F-020 | Merge PR into development after acceptance criteria pass | TODO | Mission permits integration after tests pass |
| F-021 | Retain FAKI source branch and main boundary | IN_PROGRESS | Preserve all branches; main untouched |
