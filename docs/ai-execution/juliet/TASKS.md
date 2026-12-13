# Juliet — Task Register

Status values: Not Started · In Progress · Completed · Ready

| ID | Task | Status | Evidence / Notes |
|---|---|---|---|
| J-001 | Verify repository access and development baseline | Completed | Public repository and write access verified; development baseline 1a055fb3b576d4f8981b8d3f47810f20e152dc8a |
| J-002 | Create or resume Juliet branch from development | Completed | feature/lenya-ai-experience-juliet; validated HEAD is 114 commits ahead / 0 behind |
| J-003 | Register branch authorization in AGENTS.md | Completed | Exact branch and mission scope are registered |
| J-004 | Register branch in branch-governance.md | Completed | Existing governance record retained |
| J-005 | Add mission checkpoint documents | Completed | STATUS, TASKS, ROADMAP, DECISIONS, CHANGELOG, TEST-REPORT and visual/reference records maintained |
| J-006 | Add exact reference image to repository | Completed | Original WebP 1680×936, 274,366 bytes; SHA-256 verified and original preserved |
| J-007 | Inspect AI page, chat, history and voice contracts | Completed | Page, chat/composer, chat hook, push-to-talk, live-voice hook, voice controller, routes and conversation access reviewed |
| J-008 | Write measured reference layout specification | Completed | Browser-measured 1680×936/DPR1 geometry recorded |
| J-009 | Build visual regression harness | Completed | Authenticated Playwright capture, overlay, difference map, SSIM report and artifacts pass; SSIM 0.99945 |
| J-010 | Reconstruct dashboard shell | Completed | Character-centered /ai shell and reference-based background integrated |
| J-011 | Integrate Text Chat | Completed | Existing chat/send/history contracts retained; mode switching and frontend contract tests pass |
| J-012 | Integrate Voice Message | Completed | Transcript-free push-to-talk presentation, saved assistant WAV audio and history replay; private-access and MySQL 8.4 tests pass |
| J-013 | Improve and validate Persian Live Voice ASR | Completed | Concise domain prompt; final bounded PCM decoded without a second VAD trim; real Piper/Faster-Whisper WebSocket WER 0.333 (limit ≤0.55), direct WER 0.105; run 49116308037 |
| J-014 | Avatar mouth animation and audio lifecycle | Completed | SVG mouth follows actual assistant playback analysis; browser lifecycle/cleanup and visual contracts pass; run 49116308110 |
| J-015 | Responsive and performance refinement | In Progress | Browser geometry/responsive checks pass at 1680×936, 1024×768 and 390×844; physical-device CPU/memory profiling remains |
| J-016 | Full requested test and security regression | Completed | Exact-HEAD SQLite, MySQL 8.4, authenticated browser, Juliet visual, dependency audit, ticket protocol and private/workspace audio authorization checks all pass; see TEST-REPORT.md. Local WAMP/Ollama/RAG and broader manual assessment remain separate acceptance items |
| J-017 | Prepare reviewed PR to development | Ready | PR #132 is ready, mergeable and targets development; current owner instruction explicitly authorizes merge after green validation |
| J-018 | Owner-side local acceptance | In Progress | Actual local WAMP microphone/ASR/TTS, Ollama Qwen and RAG/citation acceptance remain pending |

## Current verified CI

- Validated code HEAD: 5cf34b62c245776b22a713f6181d057ff26307a.
- Real Persian speech: run 49116308037; WER 0.333 on live WebSocket and 0.105 on direct sample set.
- Full SQLite and frontend contracts: run 49116308092; 1,176 PHP tests (13 skipped), 294 frontend contracts passed.
- Full MySQL 8.4: run 49116308103; 1,175 passed (1 skipped), 9,265 assertions; rollback/reapply passed.
- Authenticated browser/API lifecycle: run 49116308125.
- Juliet frontend, MySQL/private voice, and visual comparison: run 49116308110 (4/4 jobs).
- Dependency audit: run 49116789281; Composer and npm report 0 vulnerabilities.
- Assistant 2: run 49116308171; Memory/RAG: run 49116308086.
- Visual SSIM: 0.99945; required threshold ≥0.98.

## Resume / governance instruction

Continue only on feature/lenya-ai-experience-juliet until PR #132 is integrated. Preserve the reference image and all existing features. The user requested integration into development after validation; main must remain untouched. Do not claim local-service, physical-device performance or broader manual penetration review from CI evidence alone.
