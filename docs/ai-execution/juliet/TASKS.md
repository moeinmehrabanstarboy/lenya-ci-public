# Juliet — Task Register

Status values: Not Started · In Progress · Completed · Blocked

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| J-001 | Verify repository access and development baseline | Completed | Repository and write access verified; development HEAD 1a055fb3b576d4f8981b8d3f47810f20e152dc8a |
| J-002 | Create or resume Juliet branch from development | Completed | feature/lenya-ai-experience-juliet; 51 commits ahead / 0 behind at checkpoint |
| J-003 | Register branch authorization in AGENTS.md | Completed | Existing governance record retained |
| J-004 | Register branch in branch-governance.md | Completed | Existing governance record retained |
| J-005 | Add mission checkpoint documents | Completed | STATUS, TASKS, ROADMAP, DECISIONS, CHANGELOG, TEST, reference and visual reports maintained |
| J-006 | Add exact reference image to repository | Completed | Original WebP 1680×936, 274,366 bytes; SHA-256 verified and original preserved |
| J-007 | Inspect AI page, chat, history and voice contracts | Completed | Page, chat/composer, chat hook, push-to-talk, live-voice hook, voice controller, routes and conversation access reviewed |
| J-008 | Write measured reference layout specification | Completed | Browser-measured 1680×936/DPR1 geometry recorded in visual-regression/geometry.json and comparison-report.md |
| J-009 | Build visual regression harness | Completed | Authenticated Playwright capture, overlay, difference map, SSIM report and artifact upload pass in run 49074131668 |
| J-010 | Reconstruct dashboard shell | Completed | Character-centered /ai shell and reference-based background integrated |
| J-011 | Integrate Text Chat | Completed | Existing chat/send/history contracts retained; mode switching and frontend contract tests pass |
| J-012 | Integrate Voice Message | Completed | Transcript-free push-to-talk presentation, saved assistant WAV audio and history replay; private-access and MySQL 8.4 tests pass |
| J-013 | Integrate Live Voice | In Progress | UI mode and existing WebSocket/audio pipeline integrated; real local ASR/TTS/WebSocket end-to-end session still requires environment validation |
| J-014 | Avatar mouth animation | In Progress | SVG mouth animation is driven by actual output-audio analysis; live local audio and interruption/cleanup behavior need runtime verification |
| J-015 | Responsive and performance refinement | In Progress | Browser assertions pass at 1680×936, 1024×768 and 390×844; device performance/resource profiling remains |
| J-016 | Full test and security audit | In Progress | Exact-head frontend, TypeScript, build, UI, browser, MySQL and private voice access checks pass; broader tenant/workspace and live-session audit remains |
| J-017 | Prepare reviewed PR to development | Not Started | No PR opened yet; create after remaining validation and keep merge owner-controlled |

## Current verified CI

- Workflow: Juliet AI Experience Validation.
- Successful run: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49074131668
- Tested commit: 20acd12f92c4146965ed62c42989f2449fa5fcad.
- Evidence-only commit subsequently added: bb19001703bf0d6e6730d49122a7fcb32a84893b.
- Visual SSIM: 0.99945; required threshold: 0.98.

## Resume instruction

Continue on feature/lenya-ai-experience-juliet only. Preserve the reference image and all existing features. Do not claim local speech-service verification, broad tenant/workspace audit, performance profiling or final integration readiness until those checks have actual evidence. Never merge into development or main without required owner approval.
