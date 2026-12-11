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

### Final validation status — reconciled 2026-12-11

Repository state at the validated code head:
- Development code HEAD: `708bcbe5ec04034c58614e50fd6ccc3e105e8b46`.
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; untouched.
- Development is 323 commits ahead / 0 behind main. No merge or release-branch write was performed.
- This checkpoint update is documentation-only; no application behavior or test code is changed by it.

**Exact code-head CI — all four workflows passed**:
- Tests `48711216137`: **SUCCESS**.
- MySQL 8.4 `48711216210`: **SUCCESS**.
- Dependency security audit `48711216146`: **SUCCESS**.
- AI formatter `48711216294`: **SUCCESS**.

Quality and regression evidence:
- Full SQLite PHPUnit suite: **1,076 tests, 8,786 assertions, 13 skipped**; all executed tests passed.
- SQLite migration rollback/reapply and dedicated receipt, workflow and loyalty regressions passed.
- Static quality: no warnings or lint errors across **229 files**.
- Public OpenAPI contract validation passed.
- Frontend contract tests: **254 passed, 0 failed**.
- Production frontend build succeeded in **18.14 seconds**.
- Browser/accessibility suite: **10 passed, 0 failed**; axe scans passed for the page and floating panel.
- Real browser-to-Laravel chat/history and real Workspace action + form preview/approval/execute flows passed.
- Isolated AI load-runner suite: **6 passed, 0 failed**. It verifies separate sessions, correct SSE event ordering, creation/network failures, duplicate-session rejection, configured concurrency guardrail, missing/invalid SSE start events and failed cleanup. This validates the load tool against a local fixture; it is not a real 1,000-user capacity test.

Live AI runtime evidence:
- Qwen3.5:4b: **3 tests / 10 assertions passed**, including Persian generation and structured function-call output. The CI runner logged about **7.97 seconds** for the measured generation; this is not a WAMP/GPU hardware benchmark.
- Piper + Faster-Whisper with ASR model `medium`: **1 test / 23 assertions passed**. Across 3 short Persian phrases, measured WER was **21.1%**, average TTS **143 ms**, average ASR **7,802 ms**. This passes the configured 55% WER gate, but is a small CI sample and does not guarantee conversational accuracy on the owner's hardware.
- Voice UI currently provides explicit push-to-talk, local transcription into the composer, and on-demand response speech generation/playback. A continuous bidirectional Live Voice session is **not yet implemented or validated**.
- Runtime defaults to the local Ollama router. The separate free-cloud runtime is not an automatic fallback from Ollama; it requires selecting the API driver and explicit server-side data-processing approval. It must not be enabled for the production critical path under the frozen Local-first product decision.

Database and supply-chain evidence:
- MySQL 8.4: **1,075 passed, 1 skipped, 8,298 assertions**; migrations, complete application suite and latest migration rollback/reapply all passed.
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
- **Continuous bidirectional Live Voice:** remains a product implementation gap. Current push-to-talk and on-demand TTS are not full-duplex live conversation.
- **Owner's WAMP/Ollama hardware:** Qwen generation/tool-call latency and local microphone/device ASR/TTS quality have not been measured on the target machine.
- **Production operations:** backup/restore rehearsal, centralized monitoring/alerting and a production-like data migration rehearsal remain outstanding.
- **Independent assurance:** an external security assessment/penetration test has not been performed. Public production release remains blocked until this and production-operation gates are resolved or explicitly accepted by the owner.
- Engineering implementation and CI coverage for text, forms, Workspace memory/RAG, navigation, action lifecycle, push-to-talk and local ASR/TTS are green. The overall frozen product is **not 100% complete** because Live Voice, real staging capacity and production assurance remain open.

## Next actions

1. Design and implement continuous bidirectional Live Voice with an explicit user-controlled start/stop, local streaming ASR/TTS, cancellation and no hidden microphone capture; add browser/API tests before claiming completion.
2. Prepare staging with unique test accounts, shared Redis/locks and production-like worker/runtime capacity; run the documented 10 → 25 → 50 → 100 → 200 → 300 → 500 → 750 → 1,000 VU stages and record P50/P95/P99, throughput, errors and resource consumption.
3. Run Qwen3.5:4b and Persian push-to-talk/TTS against the owner's WAMP machine and record local timings and sample quality.
4. Complete production backup/restore, monitoring, data-migration rehearsal and independent security assessment before public release.
5. Keep main untouched; do not claim the 1,000-user goal or production readiness until these remaining gates are evidenced.

Never report the 1,000-user target or Persian speech quality as verified without measured evidence.