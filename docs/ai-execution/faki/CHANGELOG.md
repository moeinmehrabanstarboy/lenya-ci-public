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


## 2026-12-13 — Visual validation, formatter recovery and PR review

- Connected the central speech bubble to the latest assistant text reply; voice modes continue to show generic guidance only.
- Preserved the original reference title and waveform and limited dynamic overlay to the inner text area.
- Refined the two-line FAKI greeting and added browser assertions against clipping/overflow.
- Recorded SSIM 0.99014 at 1680×936, above the 0.98 threshold.
- Dedicated MySQL 8.4, private audio access, frontend/TypeScript/build and browser jobs passed.
- GitHub Actions applied canonical frontend formatting in commit `d45aac1aa044f415ad4fe67cabb4275725d0aab1`.
- Opened PR #137 as Draft to `development`; `main` remains untouched.
- A PR formatter run overlapped the auto-format commit and reported the pre-format tree; the frontend job was re-run and fresh commit-level checks are being started.
- Added a regression assertion that the Live Voice waveform icon remains imported and rendered.


## 2026-12-13 — Shared Live Voice contract alignment

- Updated the existing Assistant 4 Live Voice regression contract to expect the FAKI assistant persona, preserving all prior ownership, microphone, transcript-hiding, confirmation and accessibility assertions.
- Updated the FAKI contract test to verify both the new FAKI label and removal of the legacy assistant label; no test cases were removed.
- The broad frontend suite previously reported 294/295 passing with the only failure being the legacy `LENYA / LIVE VOICE` / `نوبت لنیا` expectations. The expectations were updated to FAKI and are awaiting a fresh full-suite result.
- The prior PR formatter failures were branch-update races: PR snapshots were created while the push workflow applied canonical formatting. The latest FAKI branch contains the formatter's output; a new post-format commit is being used to obtain clean exact-head PR runs.


## 2026-12-13 — Shared browser transcript assertion correction

- Updated the exact shared Assistant 4 browser-test transcript assertion from "Lenya replies" to "FAKI replies"; Lenya product/brand references remain untouched.
- Added FAKI contract assertions that the shared browser test uses FAKI and does not retain the old assistant-persona phrase.
- Added both shared Assistant 4 frontend/browser contract files to FAKI workflow path filters and formatter verification lists.
- This addresses the remaining 294/295 full-suite failure without deleting or weakening any test.


## 2026-12-13 — Shared browser accessibility selector alignment

- Corrected the two shared Assistant 4 Playwright selectors that queried the obsolete `گفتگوی Lenya AI` region name.
- Selectors now match the implemented accessible name `گفتگوی فاکی، دستیار هوشمند Lenya`; the product brand remains Lenya.
- Added FAKI frontend contracts confirming the new accessible region name is present and the legacy selector is absent.
- Rerun the full real browser/accessibility suite; do not mark it passed until all scenarios complete successfully.


## 2026-12-13 — Browser chat-message scoping

- Scoped the history confirmation and long streamed-response assertions to the semantic `article: پاسخ فاکی` message container.
- This resolves strict-mode ambiguity caused by identical assistant text in the central speech bubble and the right-side chat message.
- Preserved the dynamic central bubble and the original chat message; no UI capability or test assertion was removed.
- Added a FAKI source-contract assertion protecting the scoped selectors.


## 2026-12-13 — Real API and action browser identity alignment

- Updated both real API and real actions browser fixtures to locate the accessible FAKI chat region, retaining Lenya in the product/brand name.
- Updated the deterministic FakeAiRuntime assistant response from the former persona label to FAKI and aligned the real API browser and CoreChatApiTest persistence assertions.
- Added FAKI cross-contract assertions for the real API/actions browser selectors and deterministic FAKI response.
- Added the shared browser files and fake runtime/CoreChatApiTest to FAKI workflow event filters and formatter/Pint verification.
- Added a CoreChatApiTest run to the FAKI MySQL 8.4 backend job.


## 2026-12-13 — Real API browser message scoping

- Scoped the real API SSE response visibility assertion to the semantic `article: پاسخ فاکی` message container to avoid duplicate central-bubble matches.
- Kept the authenticated API response status, SSE content-type, conversation list, detail/history persistence and stored-content assertions unchanged.
- Added a FAKI contract protecting the scoped API browser selector.


## 2026-12-13 — WebSocket Persian ASR decode correction

- Re-enabled VAD for final WebSocket ASR to match the successful HTTP Faster-Whisper path and prevent trailing-silence hallucination.
- Kept a 600 ms silence boundary and expanded final speech padding to 400 ms; partial decoding retains its 400/120 ms low-latency profile.
- Added FAKI as an ASR prompt/reference name while retaining Lenya as the product/brand term.
- Kept the WER acceptance threshold at 0.55; no test threshold was relaxed.
- Re-run real WebSocket ASR/TTS overlap and ticket replay-protection validation.


## 2026-12-13 — Final VAD contract and live voice result

- Real WebSocket Persian ASR now passes at WER 0.250 (threshold ≤0.55); HTTP Piper→Whisper aggregate WER 0.316.
- Verified ASR/TTS overlap, one-use replay rejection and disconnect/reconnect cleanup.
- Updated both shared frontend VAD contracts to match final VAD enabled with wider speech padding; no tests removed or weakened.
- Development business-code generator integration was merged into the FAKI branch without force-push; real action tests now check auto-generated `BR-<digits>` values.


## 2026-12-13 — Formatter synchronization after VAD contract fix

- Oxfmt's canonical output was applied to the two VAD contract assertions in `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`.
- The formatter-only commit `baed7fd3` contains no runtime code changes.
- GitHub marked the checks on the Bot-authored head as `action_required`; a normal follow-up commit is being prepared to trigger fresh checks.
- The successful live Persian and browser results are retained in TEST-REPORT; the full SQLite suite must be revalidated after the two stale assertions were corrected.


## 2026-12-13 — DOM-driven FAKI interface and exact-head verification

- Replaced the runtime screenshot shell with real React/HTML/CSS/SVG navigation and panels; the canonical source remains comparison-only.
- Matched sidebar navigation icon mapping to the supplied reference while retaining functional controls.
- Fixed tools/forms API catalogue parsing and per-Workspace request guards.
- Added sequence/version guards so stale Workspace/scope responses cannot overwrite current catalogues.
- Moved Workspace catalogue invalidation to `useLayoutEffect` so old context data is cleared before paint.
- Fixed the form-panel close race by removing catalogue loading state/length from the navigation effect dependency list and guarding explicit form loading.
- Updated Juliet browser tests and shared formatting contracts to reflect the DOM-driven interface without removing behavioral assertions.
- Exact-head FAKI, Juliet, SQLite, MySQL 8.4, Laravel browser, Persian voice and push security checks passed (see TEST-REPORT.md).


## 2026-12-13 — FAKI DOM-driven interface merged

- Merged PR #145 into development using normal merge commit `bf685de07c0391f3892194845e40644ecc6695ce`.
- Replaced runtime screenshot shell with real React/HTML/CSS/SVG navigation and functional panels.
- Preserved existing chat, tool/form approval, memory/knowledge, Text Chat, Voice Message and Live Voice behavior.
- Added Workspace/scope catalogue isolation and fixed the form panel closing during catalogue loading.
- Exact-head FAKI/Juliet/general SQLite/MySQL/browser/Persian voice and security checks passed before merge.
- Post-merge development security, formatting, SQLite, MySQL 8.4, browser, Persian voice and Qwen3.5 checks passed.
- Kept the feature branch and historical branches; main remains unchanged.
