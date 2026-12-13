# FAKI — Test Report

## Latest confirmed FAKI workflow evidence

### Dedicated push workflow — run 49152974949

The push workflow executed from commit `62cf715cdeb396359f8e8eb6a949d8cc9ef9b2ed`. All four dedicated FAKI jobs passed:

- Frontend formatter and verification.
- Frontend checks/lint.
- TypeScript.
- FAKI UI contracts.
- Production asset build.
- MySQL 8.4 voice persistence and ownership.
- Private voice reply persistence/access isolation.
- Authenticated Playwright desktop, mode switching, tablet/mobile checks.
- SSIM visual regression and evidence upload.

The formatter step applied canonical formatting and pushed commit `d45aac1aa044f415ad4fe67cabb4275725d0aab1` to the FAKI branch. That commit is a formatting-only follow-up; no behavior or contracts were intentionally changed.

### PR visual and backend evidence — run 49152979556

- MySQL 8.4 voice persistence/ownership: passed.
- Private voice reply persistence/access isolation: passed.
- Authenticated browser screenshot and visual comparison: passed.
- SSIM: **0.99014** at 1680×936, DPR 1 (required ≥0.98).
- Visual artifact included reference/current/overlay/difference/report and geometry/browser evidence.

### Formatter race and recovery

- PR frontend job `151203895737` and broad quality job `151203896831` reported two FAKI formatting differences while the push workflow was creating the canonical formatter commit `d45aac1...`.
- The PR frontend failure was a branch-update timing race: its formatter diff matched the exact CSS and browser-test formatting later recorded in `d45aac1...`.
- A rerun of the failed PR frontend job was requested as `151204973385`; confirm its final state after the latest synchronization commit.
- No formatter or test has been disabled or weakened.

## FAKI-specific test coverage

| Area | Coverage | Latest evidence |
|---|---|---|
| Assistant identity vs Lenya brand | React source contract | Passed in dedicated workflow before autoformat |
| Text Chat / Voice Message / Live Voice | Mode wiring + browser switching | Passed |
| Hidden voice transcript and message body | Component contract + audio UI/access checks | Passed |
| Central speech bubble | Real assistant text binding; generic audio guidance in voice modes; full greeting visibility | Passed in browser visual workflow |
| Reference integrity | Exact source SHA-256 | Passed |
| Desktop geometry | 1680×936 / DPR 1; frame, sidebar, stage, chat panel | Passed |
| Responsive | 1024×768 and 390×844, no horizontal overflow | Passed |
| Frontend | formatter, lint/check, TypeScript, contracts, production build | Passed on pre-autoformat commit; fresh PR rerun required |
| Voice persistence | MySQL 8.4 | Passed |
| Private voice reply | Ownership/access isolation | Passed |
| Visual similarity | SSIM ≥0.98 | **0.99014 — passed** |

## Broader repository CI status

- Full SQLite/quality workflow `49152979522` reached the changed-file formatting check and failed on the same pre-autoformat FAKI CSS/browser diff during the branch update. The run is not an overall pass.
- Other PR workstreams are independently validating the full MySQL suite, AI browser lifecycle and payment integration. Their results must be inspected separately before claiming whole-repository CI is green.
- The security-audit job was skipped by workflow conditions; this is not a successful dependency or penetration audit.
- Automated checks do not certify local WAMP, microphone, Ollama/Qwen, RAG/citations or the owner's hardware performance.

## Historical inherited evidence

PR #132 previously reported the Juliet baseline results (SSIM 0.99945, 294 legacy frontend contracts, MySQL/SQLite suite results, private voice access checks and WER 0.333). These remain historical baseline evidence and are not represented as a new FAKI exact-HEAD run.


## Shared Live Voice legacy contract correction

The broad frontend contract job reported 294/295 passing. Its sole failed assertion was in `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs`: it still expected `LENYA / LIVE VOICE` and `نوبت لنیا`. The current assistant identity is FAKI, so the existing assertions were updated to expect `FAKI / LIVE VOICE` and `نوبت فاکی`. The assertions for turn ownership, microphone state, transcript hiding, confirmation and accessibility remain intact. A FAKI contract test now explicitly prevents the legacy labels from returning. Fresh full-suite validation is pending.


## Shared browser transcript assertion correction

The broad frontend suite still failed one existing contract (294/295 passed). The failing FAKI-aware frontend contract reads `tests/Browser/Assistant4/assistant4.browser.test.mjs`, which still expected the old assistant persona text `Lenya replies`. The user-facing product brand, navigation labels and Lenya branding remain unchanged; only the assertion describing the assistant's reply is now updated to `FAKI replies`. The FAKI contract checks that this new phrase exists and the legacy phrase is absent. The FAKI workflow now triggers on and formats both shared Assistant 4 regression files, ensuring the cross-workstream contract is validated on push and PR.


## Shared Assistant 4 browser accessibility selectors

The real Assistant 4 browser suite previously failed all 11 subtests because its reusable fixture still queried the old accessible region name `گفتگوی Lenya AI`. The current assistant chat correctly exposes `گفتگوی فاکی، دستیار هوشمند Lenya`. Updated the two shared browser selectors to match the current accessible name and added FAKI source-contract assertions. Other Lenya product/brand references and the remaining browser/accessibility assertions remain unchanged. The full browser workflow must be rerun before this issue can be called resolved.


## Browser strict-mode duplication

After the shared Assistant 4 region selector was corrected, 9/11 browser scenarios passed. The two remaining cases queried assistant text globally; the same text is deliberately present in the central FAKI speech bubble and the chat message article. The tests now scope history confirmation and long-response scrolling assertions to `getByRole('article', { name: 'پاسخ فاکی' })`, preserving the central dynamic bubble while precisely testing the chat panel. A FAKI contract assertion ensures these browser checks remain scoped. Fresh browser validation is pending.


## Browser-to-Laravel API identity correction

The dedicated Assistant 4 browser/accessibility stage passed all 11/11 scenarios on the latest completed run. The subsequent real browser-to-Laravel API stage then timed out because `tests/Browser/Assistant4/assistant4.real-api.browser.test.mjs` still queried the former region name `گفتگوی Lenya AI`. The real actions browser also contained the same stale region locator. Both are now updated to `گفتگوی فاکی، دستیار هوشمند Lenya`.

The deterministic QA response also previously emitted `پاسخ آزمایشی لنیا`; the shared `FakeAiRuntime`, the API browser assertions, and the CoreChatApiTest stored-message expectation now consistently use `پاسخ آزمایشی فاکی`. The product brand remains Lenya. The dedicated FAKI workflow now monitors/formats these shared browser/API tests and runs CoreChatApiTest against MySQL 8.4. Fresh PR browser/API, action/form approval, and CoreChatApiTest validation are pending.


## Real API browser duplicate-response selector

The real API browser test reached the real Laravel conversation endpoint, received the SSE response, and persisted the assistant answer; its only failure was Playwright strict mode because `پاسخ آزمایشی فاکی` is intentionally mirrored in both the central stage bubble and the right-side message article. The visibility assertion is now scoped to `getByRole('article', { name: 'پاسخ فاکی' })`. The later history-detail API assertion remains unchanged and continues to verify stored assistant content. Fresh browser/API and approval-lifecycle validation is pending.


## Live WebSocket Persian ASR regression

The real HTTP Piper→Faster-Whisper round-trip passed with aggregate WER 0.158, while the WebSocket path repeatedly returned truncated/hallucinated final text (latest WER 1.000; an earlier attempt reached 4.667). The inspected difference was the decode policy: the HTTP endpoint uses VAD for final ASR, while `transcribe_pcm(partial=False)` disabled VAD and decoded trailing silence as speech. The WebSocket final decode now also uses VAD, with a 600 ms silence boundary and 400 ms speech padding to retain final Persian syllables. Partial decoding keeps its lower-latency 400/120 ms profile. The ASR prompt and reference utterance now include the FAKI persona while retaining Lenya as the product name. WER threshold remains 0.55 and has not been relaxed. Fresh real Piper/Whisper and WebSocket overlap/replay validation is pending.


## 2026-12-13 — Verified WebSocket Persian ASR correction

Latest real Piper/Faster-Whisper run on FAKI validation head `851f09724a219e54a685fbaa52feb7238fd98bdd`:

- HTTP Piper→Whisper aggregate WER: **0.316** (acceptance ≤0.55).
- Live WebSocket WER: **0.250** (acceptance ≤0.55).
- Final ASR latency: **12,789 ms** for the measured 9.39-second audio.
- Partial transcript emitted before final ASR.
- `asr_tts_overlap=true`.
- `replay_rejected=true`.
- Disconnect during concurrent ASR/TTS and subsequent session reconnect passed.

The fix enables VAD in final WebSocket decoding while keeping a 600 ms silence boundary and 400 ms speech padding. Partial decoding keeps the 400/120 ms profile. The WER threshold remains 0.55.

## Shared frontend VAD contract update

The general frontend-contract suite reported 293/295 because two Assistant 4 tests still asserted the previous `vad_filter=partial` policy. Both tests are retained and updated to assert VAD is enabled for both partial and final decoding, with separate 400/120 ms partial and 600/400 ms final settings. The full SQLite and frontend suite must be rerun before sign-off.


## Exact-head formatter and regression checkpoint — 2026-12-13

- Shared Assistant 4 VAD assertions now check final VAD enabled, final silence/padding settings 600/400 ms, partial settings 400/120 ms, standard beam size 5 for final and beam size 1 for partial.
- GitHub Actions applied canonical Oxfmt changes in commit `baed7fd32bd08329b2ca62c55e5d373fae81923c`; its only changed file was `tests/Frontend/Assistant4/vertical-ux-contract.test.mjs` and the patch was two line-wrap changes.
- PR checks for the bot-authored formatting commit returned `action_required`, so a new normal manual synchronization commit is required to re-run checks.
- No tests or quality thresholds were removed. The VAD contract's WER acceptance remains 0.55.
- Latest proven real Persian test: HTTP WER 0.316, WebSocket WER 0.250, ASR/TTS overlap true, replay rejected, disconnect/reconnect true.
- Latest proven browser path: 11/11 accessibility scenarios, SSE/API response and real action/form preview→approval→execute passed.
- Full SQLite run 49165304125 reported 293/295 on the older contract source; the only two failures were the now-updated VAD assertions. A full rerun against the post-format manual-sync head is pending.
- A skipped security audit is not a pass; run it after PR #137 is marked ready and all required jobs pass.


## Post-merge verification — 2026-12-13

### Integration record

- PR #137 merged successfully into `development`.
- Merge commit: `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`.
- PR head: `4c0894c2b18d066634be7ac4460530fa8a56a2e8`.
- Target branch: `development`.
- `main` remained at `e8a458e96ed9d49595469aaa0a87c5961a044729`.

### Pre-merge exact-head results

- Full SQLite test/quality workflow 49166626480 — success, including full PHPUnit, receipt/workflow regressions, migration rollback/reapply, static checks, OpenAPI and frontend contracts.
- FAKI workflow 49166625249 — success for formatter, frontend checks, TypeScript, FAKI contracts, production build, MySQL voice persistence/private ownership and visual regression.
- Visual similarity: **SSIM 0.99014** (required ≥0.98), 1680×936 / DPR 1.
- AI browser workflow 49166625124 — success; 11/11 UI/accessibility scenarios, real SSE/API and action/form approval lifecycle.
- Persian voice workflow 49166625135 — success; HTTP WER **0.105**, WebSocket WER **0.333**, ASR/TTS overlap true, one-use ticket replay rejected, disconnect/reconnect true.
- Full MySQL 8.4 workflow 49166625144 — success.
- Assistant 1 core/non-Moadian, Assistant 2, Assistant 3 Memory/RAG, Assistant 4, Juliet regression and Payment workflows all passed.
- Dependency security audit 49167357729 — success for Composer and npm audits.

### Post-merge results on merge commit

All six workflows completed with `success` on `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`:

| Workflow | Run | Conclusion |
|---|---:|---|
| Full tests | 49167670210 | success |
| Security audit | 49167670244 | success |
| AI context panel formatting | 49167670218 | success |
| Persian voice validation | 49167670215 | success |
| AI browser validation | 49167670230 | success |
| Full MySQL 8.4 / migration rollback-reapply | 49167670248 | success |

The MySQL run completed the full Laravel suite against MySQL 8.4 and verified the latest migrations can roll back and reapply.

### Still not certified by hosted CI

Windows/WAMP with the user's local database, physical microphone/speaker, locally installed Ollama/Qwen, local RAG citation configuration and real laptop CPU/memory profiling still require owner-machine acceptance. These are not CI failures; they are environment-specific release checks.
