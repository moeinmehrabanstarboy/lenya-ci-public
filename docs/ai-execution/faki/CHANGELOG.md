# FAKI — Changelog

## 2026-12-13 — Mission bootstrap

- Verified the official public repository and write permission.
- Verified `development` HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`.
- Created `feature/lenya-ai-experience-faki` from that exact commit.
- Confirmed earlier Lenya AI work was merged through PR #132; preserved the historical Juliet branch and source reference.
- Reviewed the current AI experience, three-mode UI, assistant voice composer, message audio component and inherited Juliet visual workflow.
- Recorded the FAKI mission boundaries and recovery plan.
- Exact FAKI implementation tests have not yet been run; inherited Juliet test evidence is not represented as a FAKI exact-head pass.


## 2026-12-13 — FAKI identity and dedicated regression harness

- Registered the exact FAKI branch and scope in AGENTS.md and branch-governance.md.
- Added the original reference image's same Git blob under `docs/ai-execution/faki/reference/`; the original Juliet asset remains unchanged.
- Updated assistant-facing titles, greeting, active-chat header, spoken-status text and accessibility labels to FAKI while retaining Lenya product branding.
- Added FAKI frontend contracts for persona/brand separation, three modes, hidden audio transcripts, responsive rules and source-image SHA-256.
- Added a FAKI Playwright script for authenticated desktop geometry, FAKI greeting, mode switching, tablet and mobile overflow.
- Added a FAKI-specific Actions workflow based on the integrated Juliet validation pipeline with FAKI-specific branch, reference and output paths.
- Implementation commit: `5987c62f195792c7a57b17e80cfb88590d929b82`.
- Exact-head test execution remains pending.
