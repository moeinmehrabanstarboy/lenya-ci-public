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

### Latest Voice interruption slice — 2026-12-11

- Added input monitoring during TTS playback while the user-controlled microphone session is active.
- A sustained signal above the higher barge-in RMS threshold must remain present for 10 animation frames before the current audio is paused and the next utterance recorder starts; this limits interruptions caused by brief noise.
- Stopping the session still invalidates the session token, cancels pending ASR/TTS requests, pauses playback, stops the recorder and releases microphone tracks.
- Added a browser regression using controllable microphone samples, recorder and audio playback doubles. It verifies the first local ASR/chat/TTS turn, speech-triggered playback interruption, recorder restart, and explicit session cleanup.
- Commit sequence: `a14ddcb` (feature and browser test), `4f3afcc` (formatter-only correction). A full exact-HEAD CI run is required after this checkpoint update.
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

### Validation status — reconciled 2026-12-11

Repository state at the validated code head:
- Current development HEAD before this checkpoint update: `4f3afccf23574d43193b8b595d2eb0cc473a8b99` (formatter-only follow-up to the Voice interruption implementation at `a14ddcb3620773808059f861a5a71bb4850bd1ee`).
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; untouched.
- Development is 362 commits ahead / 0 behind main. No merge, PR merge or release-branch write was performed.
- The current checkpoint update is documentation-only; it does not change application behavior.

**Previous fully green exact code head (`e24f521bccaa352e1fee19b79d7e00e5d33f8255`) — all four workflows passed**:
- Tests `48774885536`: **SUCCESS**.
- MySQL 8.4 `48774885469`: **SUCCESS**.
- Dependency security audit `48774885960`: **SUCCESS**.
- AI formatter `48774885477`: **SUCCESS**.

**Latest Voice interruption code (`a14ddcb`, followed by formatter commit `4f3afcc`)**:
- The Assistant 4 browser job passed, including the new barge-in regression: **11 passed, 0 failed**.
- MySQL 8.4 passed: **1,077 passed, 1 skipped, 8,305 assertions**.
- Qwen3.5 and Piper/Faster-Whisper live jobs passed; the dependency audit passed with **0 reported vulnerabilities**.
- The `tests` workflow for unformatted `a14ddcb` ended as failed only at `format:check:changed` because the hook and browser test needed formatting. Formatter workflow `48775856692` then fixed those two files and created `4f3afcc`.
- A full validation run against the exact formatted HEAD is still required; do not treat the `a14ddcb` workflow as fully green.

Quality and regression evidence:
- At the fully green `e24f521` code head, SQLite PHPUnit passed **1,078 tests, 8,793 assertions, 13 skipped**; all executed tests passed.
- On the latest Voice code `a14ddcb`, the same **1,078 tests / 8,793 assertions / 13 skipped** passed; receipt/workflow regressions and SQLite migration rollback/reapply passed.
- At `e24f521`, static quality, OpenAPI, **257 frontend contracts**, the production frontend build, and the complete browser suite passed.
- On `a14ddcb`, frontend contracts reached the formatting gate, and the static analyzer reported no warnings or lint errors across **230 files**; the changed-file formatter gate alone failed before the formatter-only `4f3afcc` correction.
- Assistant 4 browser/accessibility suite on `a14ddcb`: **11 passed, 0 failed**, including the new speech-interruption scenario; axe scans and real browser-to-Laravel chat/action/form E2E passed.
- Real browser-to-Laravel chat/history and real Workspace action + form preview/approval/execute flows passed.
- Isolated AI load-runner suite: **6 passed, 0 failed**. It verifies separate sessions, correct SSE event ordering, creation/network failures, duplicate-session rejection, configured concurrency guardrail, missing/invalid SSE start events and failed cleanup. This validates the load tool against a local fixture; it is not a real 1,000-user capacity test.

Live AI runtime evidence:
- Qwen3.5:4b on the latest Voice code: **3 tests / 10 assertions passed**, including real Persian generation and a structured function call. The CI runner recorded about **5.83 seconds** for the measured generation; this is not a WAMP/GPU hardware benchmark.
- Piper + Faster-Whisper with ASR model `medium`: **1 test / 23 assertions passed**. Across 3 short Persian phrases, the latest measured WER was **31.6%**, average TTS **100 ms**, average ASR **4,103 ms**. This is a small CI sample, not a guarantee of conversational accuracy on the owner's hardware.
- Voice now supports explicit user-controlled Live Voice start/stop, local VAD utterance capture, local ASR, normal chat processing, local TTS playback, and **barge-in**: while TTS is playing, the input detector remains active; sustained voice above the barge-in threshold for 10 frames cancels playback and starts recording the next utterance. This behavior is covered by the Assistant 4 browser regression and passed on `a14ddcb`.
- This is still **interruptible turn-based Live Voice, not full-duplex streaming**: the browser uploads completed utterances through the REST ASR endpoint, waits for the full chat answer, fetches the complete TTS audio response and then plays it. Streaming ASR partials, chunked TTS playback over a persistent session, and a real authenticated WebSocket audio session are not implemented or validated yet.
- Runtime defaults to the local Ollama router. The separate free-cloud runtime is not an automatic fallback from Ollama; it requires selecting the API driver and explicit server-side data-processing approval. It must not be enabled for the production critical path under the frozen Local-first product decision.

Database and supply-chain evidence:
- MySQL 8.4 at `e24f521`: **1,077 passed, 1 skipped, 8,305 assertions**. The latest MySQL run on `a14ddcb` also passed **1,077 tests, 1 skipped, 8,305 assertions**, including latest migration rollback/reapply.
- Composer audit: no vulnerability advisories.
- npm audit: **0 vulnerabilities**.
- Automated checks are not a penetration test or a production security certification.

Completed in the latest continuation:
- Added a mobile browser regression for opening conversation history, server-backed search, selecting/restoring a previous conversation and closing the mobile drawer.
- Confirmed the real Knowledge/RAG integration path covers document ingestion → Workspace-only context → citation SSE → persisted citation/history → idempotent replay, while private conversations do not receive Workspace knowledge.
- Added a sustained authenticated load runner supporting 1–1,000 virtual users, staged ramp-up, 15-minute default steady-state, sequential SSE requests per user, unique sessions, retry-after-aware backoff, latency percentiles, HTTP/failure reporting and conversation cleanup.
- Added six isolated load-runner tests and wired them into full CI. The tests prove the runner rejects duplicate identities, over-capacity stages, incomplete SSE and failed cleanup; network failures creating a conversation are reported per virtual user.
- Fixed the SSE parser to return the `started` state required to validate the event lifecycle.
- The load runner defaults to a conservative 30-second think interval relative to the configured 2,400-request/minute global API limiter.
- Updated the capacity contract to distinguish the default concurrency guardrail of 200 from the product acceptance target of 1,000.
- Reconfirmed that the API runtime is a separately selected driver and requires explicit data-processing approval; the default Ollama path has no automatic cloud fallback.

### Remaining acceptance gates — not yet verified

- **1,000 concurrent AI users:** unverified. Requires staging with independent test accounts/sessions, shared lock-capable Redis/cache, measured PHP/DB/runtime replicas and a sustained 15-minute staged load report. The local fixture tests only prove runner correctness.
- **True full-duplex streaming Live Voice:** remains a product implementation gap. The newly added barge-in makes turn-based TTS interruptible, but ASR is still one-shot REST, TTS is fetched as one complete audio blob, and there is no authenticated persistent audio WebSocket or chunked playback.
- **Owner's WAMP/Ollama hardware:** Qwen generation/tool-call latency and local microphone/device ASR/TTS quality have not been measured on the target machine.
- **Production operations:** backup/restore rehearsal, centralized monitoring/alerting and a production-like data migration rehearsal remain outstanding.
- **Independent assurance:** an external security assessment/penetration test has not been performed. Public production release remains blocked until this and production-operation gates are resolved or explicitly accepted by the owner.
- Engineering implementation and CI coverage for text, forms, Workspace memory/RAG, navigation, action lifecycle, push-to-talk and local ASR/TTS are green. The overall frozen product is **not 100% complete** because Live Voice, real staging capacity and production assurance remain open.

## Next actions

1. Design and implement authenticated persistent local audio streaming with explicit user-controlled start/stop, local incremental ASR, chunked Piper TTS playback, cancellation and barge-in; keep audio transient and add cross-tenant authorization, origin, expiry, frame-size and resource-limit tests before claiming full-duplex completion.
2. Prepare staging with unique test accounts, shared Redis/locks and production-like worker/runtime capacity; run the documented 10 → 25 → 50 → 100 → 200 → 300 → 500 → 750 → 1,000 VU stages and record P50/P95/P99, throughput, errors and resource consumption.
3. Run Qwen3.5:4b and Persian push-to-talk/TTS against the owner's WAMP machine and record local timings and sample quality.
4. Complete production backup/restore, monitoring, data-migration rehearsal and independent security assessment before public release.
5. Keep main untouched; do not claim the 1,000-user goal or production readiness until these remaining gates are evidenced.

Never report the 1,000-user target or Persian speech quality as verified without measured evidence.
