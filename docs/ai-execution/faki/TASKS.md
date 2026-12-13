# FAKI — Task Register

Status values: `TODO`, `IN_PROGRESS`, `BLOCKED`, `DONE`, `VERIFIED`.

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| F-001 | Verify official repository and write access | VERIFIED | `moeinmehrabanstarboy/lenya-ci-public`; GitHub repository metadata reports push/admin permission |
| F-002 | Verify development base commit | VERIFIED | `15092388a9464a4b58dc6d9e97e67c75087ace08` |
| F-003 | Confirm FAKI branch was absent before assignment | VERIFIED | Branch listing did not include FAKI before it was created |
| F-004 | Create FAKI branch from exact development HEAD | VERIFIED | `feature/lenya-ai-experience-faki` created from `15092388a9464a4b58dc6d9e97e67c75087ace08` |
| F-005 | Review merged Juliet work and current development implementation | VERIFIED | PR #132 merged; old Juliet branch has 0 ahead / 49 behind |
| F-006 | Preserve exact original reference asset in FAKI folder | VERIFIED | FAKI path uses the same Git blob as the preserved Juliet source; SHA-256 assertion added |
| F-007 | Register FAKI branch in repository governance | VERIFIED | AGENTS.md and branch-governance.md updated on the FAKI branch |
| F-008 | Create all durable FAKI recovery records | DONE | All nine required mission records created |
| F-009 | Update assistant identity from Lenya to FAKI without renaming the product | DONE | Greeting, active header, spoken-status and accessibility labels use FAKI; Lenya logo/brand remains |
| F-010 | Preserve the three existing conversation modes | TODO | Text Chat, Voice Message and Live Voice |
| F-011 | Verify hidden transcripts and audio-only history behavior | TODO | Never expose transcript/body in audio modes |
| F-012 | Add FAKI frontend contract tests | DONE | `tests/Frontend/Faki/experience-shell.test.mjs` committed; execution pending |
| F-013 | Add FAKI browser and responsive regression | DONE | `tests/Browser/Faki/ai-experience.visual.mjs` committed; execution pending |
| F-014 | Add FAKI Actions workflow | DONE | `.github/workflows/faki-ai-experience.yml` committed; exact-head run pending |
| F-015 | Run exact-head frontend / TypeScript / format checks | TODO | Record actual FAKI SHA and result |
| F-016 | Run exact-head browser / screenshot / SSIM checks | TODO | Save reference/current/overlay/difference/report |
| F-017 | Run exact-head MySQL and Laravel voice tests | TODO | Include private audio ownership and Workspace access |
| F-018 | Run relevant security and dependency checks | TODO | Do not claim a broad penetration assessment from automated checks |
| F-019 | Review changes and open PR to development | TODO | Never commit to main |
| F-020 | Merge PR into development after acceptance criteria pass | TODO | Mission permits integration after tests pass |
| F-021 | Retain FAKI source branch and main boundary | IN_PROGRESS | Preserve all branches; main untouched |
