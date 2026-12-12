# Lenya AI — Ollama completion checkpoint

Repository: moeinmehrabanstarboy/lenya-ci-public  
Working branch: development  
Release branch: main (untouched)  
Product reference: frozen original roadmap on ai-for-lenya, files 00–07  
Runtime direction: local-first Ollama; no external AI API in the production inference path

## Owner authorization

On 2026-12-10 the project owner explicitly directed continuation of the original Lenya AI roadmap directly on development. The authorization is recorded in AGENTS.md and docs/coordination/branch-governance.md. Historical branches remain preserved.

## Product scope

- Persian-first advanced assistant across Lenya modules, bounded by the authenticated user's real permissions.
- Standalone assistant page and global floating panel.
- Text chat, durable conversation history, streaming, retry, stop and recovery.
- Local Model Router with model discovery, capability selection and safe local failover.
- Tool registry, read-only previews, explicit approval, server-side authorization recheck, idempotent execution and audit.
- Workspace memory and scoped Knowledge/RAG with citation provenance; private conversations remain private.
- Registered navigation targets and permission checks.
- Form registry, progressive field collection, backend validation, preview and approval before writes.
- Push-to-talk, local Persian ASR/TTS and live voice.
- Privacy, Iran network resilience, observability and measured capacity target of 1,000 concurrent active users.

## Current implementation slice

### Persistent local WebSocket Voice slice — 2026-12-11

- Replaced the earlier one-shot-only voice path with an authenticated, persistent local WebSocket session. Laravel issues a short-lived, origin-bound, one-use HMAC ticket containing only server-resolved user/Tenant/Workspace scope; the speech service verifies the ticket before accepting audio.
- Browser capture sends bounded 16 kHz mono PCM frames only after an explicit user gesture. Server-side VAD emits speech-start and partial/final Persian transcripts; chat token deltas are segmented into bounded text chunks, synthesized locally by Piper, and returned as non-cacheable WAV binary messages over the same session.
- The client supports stop, cancel, interruption/barge-in, session expiry, queue and size limits, and cleanup of microphone tracks, worklet, AudioContext, socket and playback. Audio is transient and is not stored as conversation history.
- Real authenticated WebSocket end-to-end validation on backend commit `7fd01cbc54e9e258de087224815761f3b480972a` passed in run `48836325510`: ticket/protocol checks, separate ASR/TTS lock tests, real Piper/Faster-Whisper service, partial/final transcript flow, 138,284-byte WAV response and replay rejection. The later commits to the current application HEAD are limited to the React Voice hook; the current-head browser suite separately verifies PCM framing, partial/final events, interruption and cleanup using a controlled WebSocket test double.
- ASR and TTS now use separate model locks: same-model calls remain serialized, while the two different models can run concurrently. Deterministic lock-isolation tests and the exact-head real WebSocket test prove TTS can complete while ASR is in progress. Ticket replay storage remains process-local in this QA service; production multi-worker replay prevention still requires shared storage/locking.
- This is persistent bidirectional audio transport with incremental recognition and sentence/text-chunk speech output; it is not yet sample-level PCM TTS streaming or native streaming ASR decoding.

### Prior code-head validation — aa8486d (historical)

Validated application/frontend HEAD: `aa8486d93e1bb9b34853988e3cdec2dfb72eed3d`.

- Main remains `e8a458e96ed9d49595469aaa0a87c5961a044729`; untouched. The current branch contains no merge into main.
- Main tests workflow `48837332201`: **SUCCESS on exact HEAD `aa8486d`**. SQLite PHPUnit: **1,084 tests, 8,831 assertions, 13 skipped**; executed tests passed.
- SQLite purchase-receipt integrity, workflow regression and migration rollback/reapply checks passed. Loyalty regression: **8 passed / 57 assertions**.
- Static quality: **no warnings or lint errors across 230 files**. Wayfinder generation and public OpenAPI lint passed.
- Frontend contract tests: **257 passed / 0 failed**. Production build succeeded: **2,468 modules transformed; 15.56 seconds**.
- Assistant 4 browser/accessibility: **11 passed / 0 failed**, including axe checks for the page and floating panel, PCM framing, partial/final transcript handling, TTS interruption and cleanup. The browser test uses controlled browser doubles for the WebSocket lifecycle.
- AI load-runner fixture tests: **6 passed / 0 failed**; unmocked browser-to-Laravel API and Action/Form lifecycle checks also passed. These verify the runner and application lifecycle, not 1,000-user capacity.
- Live local Qwen3.5:4b: **3 tests / 10 assertions passed**, including Persian generation and structured tool-call output; one measured generation took about **5.67 seconds** in CI.
- Live Piper + Faster-Whisper (`medium`): **1 test / 23 assertions passed**. Across three short Persian phrases: WER **31.6%**, average TTS **71 ms**, average ASR **3,472 ms**. This small CI sample is not a Persian quality guarantee on the owner's hardware.
- Authenticated persistent WebSocket real-model round trip and replay protection passed in run `48836325510` on backend commit `7fd01cb`; MySQL 8.4 full suite passed in run `48836325421` with **1,083 passed, 1 skipped, 8,343 assertions**, including migration rollback/reapply. Subsequent commits from `7fd01cb` to `aa8486d` changed only the React Voice hook, not PHP, migrations or database behavior.
- Security audit `48837332136`: Composer reported **no vulnerability advisories** and npm reported **0 vulnerabilities**. Three abandoned Composer packages were reported and remain a dependency-maintenance item; an automated audit is not a penetration test.
- AI formatter workflow `48837332214`: **SUCCESS**. All CI jobs in the current-head tests workflow completed successfully.

Progress estimate (checklist-based, not a measured performance metric): approximately **90% of planned software implementation and automated coverage**; approximately **65% production/release readiness**. The remaining release work is concentrated in real 1,000-user staging capacity, the owner's WAMP hardware benchmark, native streaming audio improvements, backup/restore operations and independent security assessment.

### Exact current code-head CI validation — 2026-12-11

Validated application/test HEAD: 15d1d5c29b52c48c866fe3ce6e46a1b7c997b982.

All four workflows completed successfully on this exact code/test HEAD:
- Main tests workflow 48839589989: **SUCCESS**.
- MySQL 8.4 workflow 48839590068: **SUCCESS**.
- Live Persian Voice workflow 48839590078: **SUCCESS**.
- Dependency security audit 48839590131: **SUCCESS**.

Quality and regression evidence:
- Full SQLite Laravel suite: **1,084 tests, 8,831 assertions, 13 skipped**; every executed test passed.
- MySQL 8.4 full Laravel suite: **1,083 passed, 1 skipped, 8,343 assertions**. MySQL migrations and the latest migration rollback/reapply step passed.
- SQLite purchase-receipt integrity, workflow regression and migration rollback/reapply checks passed. Loyalty regression: **8 passed / 57 assertions**.
- Static quality: **no warnings or lint errors across 230 files**. Wayfinder generation and public OpenAPI lint passed.
- Frontend contract tests: **257 passed / 0 failed**. Production build succeeded: **2,468 modules transformed in 10.24 seconds**.
- Assistant 4 browser/accessibility: **11 passed / 0 failed**; axe scans passed for the assistant page and floating panel. Real browser-to-Laravel API and Action/Form lifecycle tests passed.
- AI load-runner fixture tests: **6 passed / 0 failed**. This verifies runner behavior and cleanup against an isolated fixture, not 1,000 real users.
- Live Qwen3.5:4b: **3 tests / 10 assertions passed**, including Persian generation and structured tool-call output; one measured generation took about **8.22 seconds** in CI.
- Live Piper + Faster-Whisper (medium): **1 test / 23 assertions passed**. Across three short Persian phrases, this run measured WER **42.1%**, average TTS **76 ms**, and average ASR **3,402 ms**. Speech quality varies with samples and this small set is not a quality guarantee on the owner's hardware.
- Real authenticated WebSocket session: **1 partial transcript event**, **TTS completed before final ASR**, **132,140-byte WAV response**, and **ticket replay rejected**. CI reported as `partial_events=1 asr_tts_overlap=true replay_rejected=true`. The test paces 16 kHz PCM and silence frames at their real duration.
- Dependency audit: Composer reported **no vulnerability advisories** and npm reported **0 vulnerabilities**. Three abandoned Composer packages were reported for future maintenance; automated dependency checks are not a penetration test.

Code and branch boundaries:
- The final two code commits after aa8486d add only real WebSocket integration-test coverage: e156974 proves ASR/TTS overlap; 15d1d5c paces PCM frames and requires a real partial transcript.
- Main remains e8a458e96ed9d49595469aaa0a87c5961a044729; untouched. Development is **395 commits ahead / 0 behind** main. No merge or PR merge was performed.
- PR #119 remains open as Draft and was not changed.
- The documentation-only follow-up checkpoint commit does not change application behavior or invalidate the exact code/test HEAD above.

Progress estimate (checklist-based, not a measured performance metric): approximately **90% of planned software implementation and automated coverage**; approximately **65% production/release readiness**. The project is not 100% complete or cleared for public production release.

### Latest Voice interruption slice — 2026-12-11

- Added input monitoring during TTS playback while the user-controlled microphone session is active.
- A sustained signal above the higher barge-in RMS threshold must remain present for 10 animation frames before the current audio is paused and the next utterance recorder starts; this limits interruptions caused by brief noise.
- Stopping the session still invalidates the session token, cancels pending ASR/TTS requests, pauses playback, stops the recorder and releases microphone tracks.
- Added a browser regression using controllable microphone samples, recorder and audio playback doubles. It verifies the first local ASR/chat/TTS turn, speech-triggered playback interruption, recorder restart, and explicit session cleanup.
- Commit sequence: `a14ddcb` (feature and browser test), `4f3afcc` (formatter-only correction). The later persistent WebSocket work and current exact-head CI evidence are recorded in the sections above.
- This slice improves turn-taking UX but does not close the streaming/full-duplex acceptance gap.
### Completed in this continuation
- Confirmed the real installed local model inventory supplied by the owner includes qwen3.5:4b and kimi-k2.6:cloud.
- Added automatic local Ollama model discovery when AI_RUNTIME_MODEL is blank.
- Prefer explicitly configured local Qwen models and exclude Ollama cloud references ending in :cloud.
- Expose selected and available local models in the authenticated runtime health response.
- Added tests for preferred model discovery, cloud-model exclusion and discovery failures.
- Added runtime capability inspection for local model tools, thinking, vision and context window; exposed active-process details where Ollama reports them.
- Connected authorized workspace forms to chat: the model sees the server-filtered form catalog and can create a temporary encrypted draft using only user-provided field values.
- Filtered model-visible action tools by the current workspace member's role and permissions before sending definitions to the runtime; preview/execution authorization remains independently enforced.
- Stored form-draft metadata encrypted at rest; decrypted it only for the creating user and hid it from other members reading a shared workspace conversation.
- Added safe frontend normalization for form drafts received over the stream or restored from conversation history.
- Hardened form-card updates to omit untouched blank optional fields and explicitly clear only previously persisted values.
- Added consent-based memory editing in the assistant context panel; the existing server update endpoint still requires fresh explicit consent and enforces private/workspace permissions.
- Added chat navigation through a registered tool whose target enum is built from the current user's authorized internal routes; the server rechecks permissions and the UI resolves the returned target key only against the same user's server-provided navigation registry.
- Refresh the navigation target registry whenever the active Workspace changes, preventing old Workspace links from remaining displayed.
- Show local model readiness and the selected model name in the assistant header, with an explicit manual refresh action; distinguish the explicitly approved free-cloud runtime and visibly disclose that chat text is sent to an external provider. The browser suite now asserts the local Qwen label, external-processing disclosure and the shared refresh control's accessible name.
- Added a fail-closed runtime test proving an unapproved API driver cannot send any outbound HTTP request.
- Added a local Persian Voice setup note and aligned `.env.example` with the bundled FastAPI reference service's actual ASR/TTS routes; the voice model weights remain external to Git and require a real host benchmark.
- Extend navigation security coverage to prove regular members cannot discover or invoke finance-only destinations.
- Added replay protection for incomplete streams and restoration of completed form-draft events without silently presenting an unfinished request as a successful empty answer.

### Historical validation baseline — 2026-12-11 (HEAD `4d7aff0`)

Repository state at the validated code head:
- Validated application/test HEAD: `4d7aff015e87256399f6c3ba53746e57383e4ffe`.
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; untouched.
- Development is **364 commits ahead / 0 behind** main. No merge, PR merge or release-branch write was performed.
- This checkpoint update is documentation-only; it does not change application behavior.

**Exact HEAD CI — all four workflows passed on `4d7aff0`**:
- Tests `48776690374`: **SUCCESS**.
- MySQL 8.4 `48776690376`: **SUCCESS**.
- Dependency security audit `48776690361`: **SUCCESS**.
- AI formatter `48776690370`: **SUCCESS**.

Quality and regression evidence at `4d7aff0`:
- Full SQLite PHPUnit suite: **1,078 tests, 8,793 assertions, 13 skipped**; all executed tests passed.
- MySQL 8.4 full Laravel suite: **1,077 passed, 1 skipped, 8,305 assertions**; latest MySQL migrations rolled back and reapplied successfully.
- SQLite purchase-receipt integrity, workflow regression, loyalty regression, and migration rollback/reapply checks passed.
- Static quality: **no warnings or lint errors across 230 files**.
- Public OpenAPI contract validation passed.
- Frontend contract tests: **257 passed, 0 failed**.
- Production frontend build succeeded in **18.94 seconds**.
- Assistant 4 browser/accessibility suite: **11 passed, 0 failed**; axe scans passed for the assistant page and floating panel.
- Real browser-to-Laravel chat/history, Workspace Action/Form lifecycle, and unmocked API checks passed.
- Isolated AI load-runner suite: **6 passed, 0 failed**. This verifies runner behavior against a local test fixture; it is not evidence that 1,000 real users were load-tested.

Live AI runtime evidence at `4d7aff0`:
- Qwen3.5:4b: **3 tests / 10 assertions passed**, including Persian generation and structured function-call output. The CI runner recorded about **7.9 seconds** for the measured generation; this is not a WAMP/GPU hardware benchmark.
- Piper + Faster-Whisper with ASR model `medium`: **1 test / 23 assertions passed**. Across 3 short Persian phrases, measured WER was **42.1%**, average TTS **99 ms**, average ASR **4,069 ms**. This passed the configured 55% WER gate, but the sample is small and does not guarantee conversational accuracy on the owner's hardware.
- Voice supports explicit user-controlled start/stop, local VAD utterance capture, local ASR, normal chat processing, local TTS playback, and **barge-in**: while TTS is playing, the input detector remains active; sustained voice above the barge-in threshold for 10 frames cancels playback and starts recording the next utterance. The browser regression verified interruption, recorder restart and session cleanup.
- This remains **interruptible turn-based Live Voice, not full-duplex streaming**: the browser uploads completed utterances through the REST ASR endpoint, waits for the full chat answer, fetches the complete TTS audio response and then plays it. Streaming ASR partials, chunked TTS playback over a persistent session, and a real authenticated WebSocket audio session are not implemented or validated.
- Runtime defaults to the local Ollama router. The separate free-cloud runtime is not an automatic fallback from Ollama; it requires selecting the API driver and explicit server-side data-processing approval. It must not be enabled for the production critical path under the frozen Local-first product decision.

Database and supply-chain evidence:
- MySQL 8.4 exact-head run `48776690376`: **1,077 passed, 1 skipped, 8,305 assertions**; migration, complete suite and rollback/reapply steps all passed.
- Dependency audit exact-head run `48776690361`: Composer audit and npm audit completed successfully; **0 vulnerabilities reported**.
- Automated checks are not a penetration test or a production security certification.

Incremental commits leading to the verified head:
- `a14ddcb`: interruptible local TTS playback / barge-in implementation with browser regression.
- `4f3afcc`: formatter-only normalization of the changed Voice hook and browser test.
- `b364d15`: checkpoint correction documenting the full-duplex acceptance gap.
- `4d7aff0`: frontend contract assertions for the barge-in threshold, confirmation frames, active speaking detector and Persian guidance. This is the exact validated HEAD.

### Remaining acceptance gates — not yet verified

- **1,000 concurrent AI users:** unverified. Requires staging with independent test accounts/sessions, shared lock-capable Redis/cache, measured PHP/DB/runtime replicas and a sustained 15-minute staged load report. The local fixture tests only prove runner correctness.
- **Native low-latency streaming audio:** the authenticated persistent WebSocket, paced PCM uplink, real partial/final ASR events, overlapping ASR/TTS work, interruptible turn handling and sentence-level Piper WAV responses now pass a real-model CI round trip. Remaining gaps: ASR partials are repeated inference over captured utterances rather than native streaming decoder state; each TTS text chunk is still a complete WAV payload rather than PCM/audio-frame streaming; and device loopback/microphone quality has not been measured on the owner's WAMP hardware. This is bidirectional audio transport with sentence/chunk speech, not native PCM full-duplex streaming.
- **Owner's WAMP/Ollama hardware:** Qwen generation/tool-call latency and local microphone/device ASR/TTS quality have not been measured on the target machine.
- **Production operations:** backup/restore rehearsal, centralized monitoring/alerting and a production-like data migration rehearsal remain outstanding.
- **Independent assurance:** an external security assessment/penetration test has not been performed. Public production release remains blocked until this and production-operation gates are resolved or explicitly accepted by the owner.
- Engineering implementation and CI coverage for text, forms, Workspace memory/RAG, navigation, action lifecycle, push-to-talk and local ASR/TTS are green. The overall frozen product is **not 100% complete** because Live Voice, real staging capacity and production assurance remain open.

## Next actions

1. Add cancellation/disconnect-during-overlap regressions and complete a real microphone/loopback benchmark on the owner's WAMP machine. Then assess native streaming ASR decoder state and sample-level PCM TTS separately; do not describe sentence-level WAV chunks as PCM full-duplex.
2. Prepare staging with unique test accounts, shared Redis/locks and production-like worker/runtime capacity; run the documented 10 → 25 → 50 → 100 → 200 → 300 → 500 → 750 → 1,000 VU stages and record P50/P95/P99, throughput, errors and resource consumption.
3. Run Qwen3.5:4b and Persian push-to-talk/TTS against the owner's WAMP machine and record local timings and sample quality.
4. Complete production backup/restore, monitoring, data-migration rehearsal and independent security assessment before public release.
5. Keep main untouched; do not claim the 1,000-user goal or production readiness until these remaining gates are evidenced.

Never report the 1,000-user target or Persian speech quality as verified without measured evidence.


### Local-only production runtime enforcement — 2026-12-12

- Reconciled the runtime implementation with the frozen product decision in `docs/ai-for-lenya-reference/01-FROZEN-PRODUCT-DECISIONS.md`: no external paid or free-cloud AI provider may receive production prompts, conversation history, workspace data, or user context.
- Removed the selectable external API runtime from the production service-container binding. Selecting any unsupported driver (including the former `api` value) now resolves to `UnavailableRuntime` and fails closed.
- Removed the external-provider runtime implementation, its dedicated tests, provider configuration, and third-party credential examples from the production repository configuration. Local Ollama remains the only configured production inference path.
- Added a Core API regression asserting that selecting the unsupported `api` driver cannot issue outbound HTTP requests.
- Code commits: `c7f8160ccae8f2a99a5914cfaac90c588199f99d` (local-only runtime enforcement), `a6a9c84fe16800587c1e7ccae6c517e082fa6ff6` (Voice disconnect-overlap regression and config formatting correction), and `65e5a537163639a2c469463e3c993bb564429333` (15-second WebSocket ping keepalive and long-inference/disconnect coverage), followed by `9b12654aecb32f1b1603adc17d9dd023147234b3` (frontend contract test formatting).
- Exact-head GitHub Actions validation is being rerun after the formatter correction in `9b12654`; SQLite, MySQL 8.4, Security Audit, WAMP setup, real Qwen, real Persian Voice and browser/axe results are being inspected. The previous Voice run exposed a 30-second idle timeout; the new client and test harness send 15-second ping keepalives.

## Current continuation checkpoint — 2026-12-12

- Working branch: `development`; current documentation commit follows code commit `9b12654aecb32f1b1603adc17d9dd023147234b3` (which adds client/server WebSocket keepalives, the long-inference regression, lifecycle cleanup for heartbeat timers, and formatter-clean regression coverage).
- `main` remains unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`.
- NEXT_ACTION:
  1. Inspect exact-code-HEAD Actions for `65e5a53`: full SQLite, MySQL 8.4, dependency security, browser/accessibility, live local Qwen and Persian Voice. Fix failures and repeat exact-head checks.
  2. Add/verify cancellation and disconnect-during-overlap regressions for persistent Live Voice, without describing sentence WAV chunks as native PCM streaming.
  3. Complete the documented WAMP Ollama + Persian ASR/TTS hardware benchmark when the owner's local services are available; record measured model, versions, device, latency, WER and resource use.
  4. Prepare an isolated staging load test with independent accounts and shared Redis/locks; run the documented ramp through 1,000 active VUs and report P50/P95/P99, throughput, errors and resource saturation. Do not claim capacity until this succeeds.
  5. Complete backup/restore rehearsal, centralized monitoring/alerts, migration rehearsal and independent security assessment before production release.
- Never alter `main`, never route production AI prompts to external providers, and never report hardware-dependent gates as complete without actual measurements.


### Real local Voice and 1,000-VU harness checkpoint — 2026-12-12

- **Live Voice CI:** run [48906340247](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906340247) passed on code `65e5a537163639a2c469463e3c993bb564429333`.
  - Persian Piper/Faster-Whisper: WER 0.421 across 3 synthetic reference phrases; average TTS 109 ms and average ASR 5,971 ms on the GitHub runner. These are CI-host measurements, not WAMP hardware measurements.
  - WebSocket test passed real PCM partial/final ASR, TTS overlap, replay rejection, disconnect during overlap, and successful reconnect. Output included `LIVE_WEBSOCKET_DISCONNECT overlap=true reconnect=true`.
  - The earlier `idle_timeout` was fixed by 15-second WebSocket ping keepalives in the browser hook and the Python integration harness; timer cleanup is covered.
- **1,000-VU generator test:** added a local mock-API stress test using 1,000 unique cookie/CSRF sessions, one conversation per VU, SSE lifecycle checks and complete cleanup. This validates the load generator only; it does not prove application capacity.
- **RAG integration:** the development tree already contains `KnowledgeLifecycleTest::test_real_workspace_knowledge_provider_flows_through_chat_citation_history_and_replay`. It uses the real `KnowledgeSourceManager`, registered `KnowledgeContextProvider`, Workspace context restoration, Citation SSE, private provenance persistence, History and idempotent replay. The model runtime is intentionally fake in this integration test; live Qwen inference is validated separately.
- Code commits in this continuation: `c7f8160` local-only runtime enforcement; `a6a9c84` Voice disconnect-overlap regression; `65e5a53` 15-second WebSocket heartbeat; `9b12654` formatter correction; `e2cdac5` 1,000-VU mock harness; `afd8658` formatter commit.
- **Remaining external acceptance gates:** target WAMP hardware benchmark, real 1,000-VU isolated staging run, backup/restore rehearsal, production monitoring/alerts, and independent security assessment.
- **Known non-AI integration blockers:** MySQL 8.4 currently fails in a Growth migration because an index name exceeds the engine's identifier limit; the frontend contract suite flags three Growth pages still using raw date/time inputs instead of the shared control. These are outside this AI continuation's ownership and remain unmodified.
- NEXT_ACTION: inspect the latest `development` Actions for the formatted 1,000-VU test head; fix AI-owned failures only; keep production capacity unverified until the staging run is measured.


### Integrated development verification — 2026-12-12

- **Current code head:** `8cff8b87403a4f7b3d219090ccda5f96e9666ee9`.
- **Main remains untouched:** `e8a458e96ed9d49595469aaa0a87c5961a044729`.
- **Full SQLite PHPUnit:** PASS on run [48906986012](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906986012). Workflow regression tests, SQLite migration rollback/reapply and static quality checks also passed.
- **Remaining overall workflow failure:** one frontend contract test, `all frontend page and component date/time inputs use the shared control`, reports three Growth pages using raw date/time inputs. This is outside the AI scope and remains unmodified.
- **Live Qwen3.5:4b:** PASS — real Persian generation and function-call tests in run 48906986012.
- **Live Persian Voice:** PASS — run [48906340247](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906340247), including the actual WebSocket script. Measured on GitHub runner: WER 0.316 (3 synthetic samples), average TTS 79 ms, average ASR 3,398 ms. WebSocket partial/final ASR, TTS overlap, replay rejection, disconnect-overlap and reconnect all passed.
- **Browser/axe and real Action/Form lifecycle E2E:** PASS in run 48906986012.
- **1,000-VU load harness:** PASS — 7/7 tests, including 1,000 unique sessions, 1,000 created/deleted mock conversations and zero failed streams. This is only a local mock-API harness test, not proof of 1,000-user application capacity.
- **Security Audit:** PASS in run [48906986009](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/48906986009).
- **WAMP setup validation:** PASS in run 48906340095; this does not replace a benchmark on the owner's target hardware.
- **MySQL 8.4:** BLOCKED before full tests by `2026_12_11_000003_create_growth_experiment_tables.php`: MySQL rejects the generated `growth_experiment_variants_experiment_id_allocation_basis_points_index` identifier as too long; rollback then sees the partially created Growth foreign key. This is outside the AI scope.
- **RAG integration:** actual KnowledgeSourceManager + registered KnowledgeContextProvider -> Chat/Citation/History/Replay integration test exists and passed in the full SQLite suite. The model runtime is fake in this one integration test; live Qwen is separately verified.
- **Production gates still open:** WAMP hardware benchmark, real isolated staging 1,000-VU run with shared Redis/distributed locks, backup/restore rehearsal, monitoring/alerts, combined live-Qwen-plus-real-RAG run and independent security assessment. No production capacity claim is made.
- **Latest development docs checkpoint follows this code head.** No code changes are made to `main`.

## Final NEXT_ACTION

1. Keep AI work on `development`; do not merge to `main`.
2. Run the combined live-Qwen + real Workspace RAG/Citation/History test and complete target WAMP benchmark when the local services/hardware are available.
3. Execute the staged 1,000-VU run against isolated staging with independent test accounts and shared locks; record P50/P95/P99, throughput, errors and resource saturation.
4. Complete backup/restore, monitoring and independent security assessment.
5. Coordinate the Growth MySQL index and shared date/time control failures with their owning scope; do not silently modify those unrelated modules.


### Universal Assistant — bounded multi-domain tool orchestration — 2026-12-12

- **Code HEAD:** 76289850130fa4029786379e0dcd3d8e1cc29ab4 on development.
- **main remains untouched:** e8a458e96ed9d49595469aaa0a87c5961a044729.
- The existing Lenya AI foundation remains Local-first on Ollama/Qwen. It already includes Core Chat/SSE, trusted Workspace context, Actions/Forms with Preview → Approval → Execute, Knowledge/RAG and citations, Private/Workspace memory, navigation, and Persian local Voice.
- Added optional server-owned tool operation metadata: read, write, or null. Only a registered tool explicitly marked operation=read with requires_approval=false can participate in automatic read orchestration. Missing/unknown metadata is not treated as read.
- The Core Orchestrator can now execute bounded, sequential read-only calls across business domains and feed each server result back to the local model for a grounded final answer. The configured default is 3 calls via AI_MAX_READ_TOOL_CALLS, clamped to 1–5. It rejects multiple calls in one model response, prevents exact duplicate requests from looping, disables tools after the budget, limits argument/result bytes, treats all tool results as untrusted reference data, and preserves token-by-token response streaming.
- Write-capable tools, form drafts and navigation retain their existing preview/approval lifecycle; no business write is auto-executed by this feature.
- Prompt composition now directs the assistant to use authorized read tools for current Workspace facts, combine returned results when useful, distinguish recorded facts from analysis, and disclose missing/truncated data instead of guessing.
- Added a regression test that chains a finance read and an inventory read, verifies that both result sets are available to the final model turn, checks the tool budget is closed after two reads, and asserts the persisted request state is succeeded.

#### Commits in this continuation

- 8b644dab61846d47d9fb6e92adbf4650ddf33987 — normalize operation metadata.
- 9ae7dd06944f5e4ddda52e988a556de57839e9d9 — grounded tool-use prompt guidance.
- f3d649a7bf016069a07b5a6f50e07c2cde2f887e — configurable read-call limit.
- d5a167fa1559ac0a1df5f720e5570fe2dd8acfc5 — bounded read-only orchestration.
- 65427e144b9bbe9453e58dbf8c342c501daba29e — initial orchestration regression coverage.
- a0b946289dd77b10b9ee576dd1e1cde0540dee91 — preserve streamed output while orchestrating.
- e6d36ea5f422940a3e0cbe0085a314bc8923755a — complete the tool-definition PHPDoc contract.
- 512acbe8b47d621be7811af401126d0e1a7dee5d — safely normalize the operation field.
- 793251a3c547f9dca78e473ec6a423925ddf0c26 — test cross-domain finance + inventory chaining.
- f18d9e7f5c646feeecd453d2d350012683a54afd — verify the tool budget is closed after two reads.
- 76289850130fa4029786379e0dcd3d8e1cc29ab4 — correct the test's expected successful request state to succeeded.

#### Exact-HEAD validation — SHA 76289850130fa4029786379e0dcd3d8e1cc29ab4

- GitHub Actions tests run 48918646008: **success**.
  - Full SQLite PHPUnit suite: success.
  - Receipt integrity tests and workflow regression tests: success.
  - SQLite migration rollback/reapply: success.
  - Static quality, OpenAPI lint, frontend contract tests and frontend build: success.
  - Browser + axe, unmocked browser-to-Laravel AI API, load-session provisioning, isolated local load-runner and real Action/Form lifecycle: success.
  - Live Ollama qwen3.5:4b Persian generation and function-call test: success.
  - Real Persian Piper/Faster-Whisper round trip: success.
- GitHub Actions operations-mysql run 48918645984: **success** — MySQL 8.4 migrations, full Laravel suite and rollback/reapply all passed.
- GitHub Actions security-audit run 48918645990: **success** — Composer and npm dependency audits passed.
- The authenticated 1,000-VU staging job was **skipped by its safety gate**. The local mock load harness is not evidence of production capacity; 1,000 concurrent real users remain unverified.
- CI results are from GitHub-hosted runners, not the owner's WAMP hardware. Local Qwen latency, microphone/device quality, production backup/restore, monitoring, external security assessment and an isolated staging capacity test remain acceptance gates.

#### Next development phase — Document Intelligence

1. Extend the current private Workspace knowledge ingestion, which presently accepts text/Markdown/CSV, to handle PDF text extraction and scanned image/PDF OCR through a local-only, sandboxed processing worker.
2. Keep uploads private and encrypted; verify MIME from content, enforce page/pixel/file/time/memory limits, reject malformed or unsupported inputs, and store extracted text/chunks as untrusted source data with page citations.
3. Add OCR/parser contract tests, malformed-file tests, prompt-injection fixtures, tenant-isolation tests, retention/deletion tests and real local-runtime integration tests.
4. Then deepen financial reconciliation and predictive analysis using the authorized read tools; all writes must remain Preview → Approval → Execute.
5. Keep main untouched and do not claim production capacity or production readiness until the external acceptance gates above have evidence.



## بازطراحی گفت‌وگوی صوتی — 2026-12-12

- مشکل UX: میکروفون در طول جلسه بدون کنترل نوبت فعال بود و سکوت ۸۵۰ میلی‌ثانیه‌ای به‌طور خودکار پیام را نهایی و ارسال می‌کرد.
- طراحی جدید: مکالمهٔ نوبت‌محور با میکروفون خاموش در حالت آماده، فعال‌سازی صریح «شروع صحبت»، فرمان «پایان صحبت»، بازبینی/ویرایش متن و ارسال مستقل به دستیار.
- پاسخ دستیار وضعیت‌های مجزا دارد؛ کاربر می‌تواند پاسخ را متوقف کند یا در هنگام پخش، با شروع نوبت جدید آن را قطع کند.
- سرویس WebSocket اکنون فرمان utterance.finish و تأیید utterance.finished دارد. تشخیص سکوت دیگر مرز پایان نوبت نیست؛ قطعه‌بندی سقف‌دار ۱۵ ثانیه‌ای فقط برای محدودیت پردازش باقی می‌ماند.
- تست‌های مرورگر و round-trip واقعی برای قرارداد پایان نوبت صریح به‌روزرسانی شدند.
- اعتبارسنجی CI و محلی/WAMP هنوز لازم است؛ به‌ویژه زمان پاسخ ASR، رفتار پاسخ صوتی و restart سرویس پس از دریافت تغییرات.


### اصلاح چرخهٔ ASR موقت و Push-to-talk — 2026-12-12

- نتیجهٔ ASR موقت اکنون در task مستقل همان شناسه ارسال می‌شود؛ پاک‌شدن بافر/شناسهٔ utterance هنگام پایان دستی باعث حذف نتیجهٔ درحال‌پردازش نمی‌شود.
- task نهایی ASR منتظر task موقت همان لحظه می‌ماند تا `transcript.partial` پیش از `transcript.final` برسد. انتظار در task پس‌زمینه انجام می‌شود و حلقهٔ دریافت WebSocket برای درخواست TTS مسدود نمی‌شود.
- Push-to-talk در وضعیت‌های انتظار اجازه، ضبط و تبدیل گفتار، راهنمای زندهٔ مشخص دارد. دکمهٔ شروع جلسه فقط زمانی نمایش داده می‌شود که جلسه فعال نیست؛ نام‌های دسترس‌پذیر با متن نمایشی منطبق‌اند.
- این اصلاح پس از شناسایی شکست CI در سناریوی ASR کند اضافه شد؛ اجرای مجدد Piper/Whisper و Browser QA روی HEAD جدید لازم است.


### اصلاح تکمیل partial ASR — 2026-12-12

- VAD برای partial transcript اکنون یک دنبالهٔ سکوت کوتاه فقط در نسخهٔ تحلیلی waveform می‌بیند و `min_silence_duration_ms` کوتاه‌تر دارد؛ نمونهٔ اصلی PCM و مسیر ASR نهایی بدون padding باقی می‌ماند.
- تست مرورگر پس از barge-in رخداد `speech.started` نوبت دوم را مطابق پروتکل شبیه‌سازی می‌کند.
- قراردادهای frontend برای دکمهٔ شروع جلسه و پایان جلسه با UI جدید هماهنگ شدند؛ assertionهای قدیمی toggle حذف شدند.
- اجرای دوبارهٔ Piper/Whisper، Browser QA و قراردادهای frontend روی HEAD جدید لازم است.


### تنظیم decoding و latency گفتار فارسی — 2026-12-12

- پروفایل decoding در ASR مستقیم و WebSocket یکسان شد: `temperature=0.0`، `condition_on_previous_text=False` و یک prompt کوتاهِ عمومی برای واژگان کسب‌وکاری فارسی.
- ASR نهایی با beam size 5 باقی می‌ماند؛ partial با beam size 1 سبک‌تر شده تا فقط پیش‌نمایش بماند و هزینهٔ پردازش موازی کاهش یابد.
- pre-roll آغاز گفتار از ۳۲۰ به ۸۰۰ میلی‌ثانیه افزایش یافت تا هجاهای کم‌انرژی ابتدای جمله حذف نشوند. آستانهٔ انرژی و شرط شش فریم آغاز گفتار تغییر نکرده‌اند.
- تولید partial به حداقل ۳٫۵ ثانیه صوت و فاصلهٔ ۴ ثانیه‌ای محدود شد تا قفل مدل ASR کمتر بین پردازش‌های تکراری جابه‌جا شود.
- benchmark قبلی WebSocket نوسان WER بین ۰٫۵۰۰ تا ۰٫۷۰۸ و latency نهایی حدود ۹٫۶ تا ۲۰٫۷ ثانیه نشان داد؛ بنابراین کیفیت/سرعت نهایی هنوز تأییدشده نیست و باید با CI جدید سنجیده شود.


### محدودسازی پردازش موقت ASR در هر نوبت — 2026-12-12

- بر اساس CI، WER مستقیم فارسی به `0.158` و WER نهایی WebSocket به `0.417` رسید؛ هر دو زیر آستانهٔ ۰٫۵۵ هستند.
- latency نهایی WebSocket در همان اجرا حدود `20.1s` بود، زیرا یک نوبت می‌توانست چند partial task متوالی بسازد و ASR نهایی پشت آخرین task منتظر بماند.
- زمان‌بندی partial اکنون به حداکثر یک اجرا در هر utterance محدود شده است؛ partial فقط پیش‌نمایش است، متن نهایی همچنان با decoding دقیق‌تر beam=5 تولید می‌شود.
- معیار پذیرش بعدی: حفظ WER زیر ۰٫۵۵، یک partial در هر نوبت و کاهش latency نهایی نسبت به ۲۰ ثانیه. نتیجه هنوز در انتظار CI جدید است.


### benchmark اخیر ASR زنده — 2026-12-12

- ASR مستقیم: WER برابر `0.105`، میانگین Piper حدود `75ms` و میانگین ASR حدود `3793ms`.
- WebSocket زنده: WER نهایی برابر `0.208`، latency پایان نوبت `6634ms`، یک partial در هر نوبت، overlap واقعی ASR/TTS و replay rejection موفق.
- partial با WER برابر `0.792` فقط یک پیش‌نمایش موقت است و به‌عنوان متن نهایی ارسال نمی‌شود؛ WER پذیرش مربوط به transcript نهایی است.
- این اعداد از یک اجرای CI روی Piper/Whisper محلی CPU به دست آمده‌اند و benchmark عملکرد همهٔ دستگاه‌های کاربر محسوب نمی‌شوند.
