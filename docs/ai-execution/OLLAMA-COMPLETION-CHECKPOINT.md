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

### Validation status — reconciled 2026-12-11

Repository state before this checkpoint update:
- Development HEAD: `b6747a8a63e9f4353a3bdfd25a0edfbdc91d810d`.
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; unchanged.
- Development is 310 commits ahead and 0 behind main. No merge or release-branch write was performed.

Final integrated validation:
- **Tests workflow `48708011746`: SUCCESS** on code/CI head `38d6374a184548dcaec3ab28c95441743efbee64`.
- Full SQLite test suite: **1,076 tests, 8,786 assertions, 13 skipped**; all executed tests passed.
- SQLite migration rollback/reapply, purchase receipt integrity and workflow regressions passed.
- Static quality passed: PHP static checks found no warnings/lint errors in 228 files; changed-file formatting passed after the automatic formatter fix.
- Public OpenAPI lint, frontend contract suite, TypeScript checks and production Vite build passed.
- Browser/E2E job passed: responsive/mobile searchable history, axe accessibility, unmocked browser-to-Laravel chat/history, and real action/form preview-approval-execute lifecycle.
- Live Qwen3.5:4b passed: **3 tests / 10 assertions**, including real Persian generation and structured function-call output. The CI runner logged approximately **6.1 seconds** for the measured generation; this is not a WAMP/GPU benchmark.
- Live Piper/Faster-Whisper passed with ASR model `medium`: **1 test / 23 assertions**, Persian WER **36.8%** across 3 short phrases, average Piper TTS **116 ms**, average ASR **5,049 ms**. This passes the configured 55% WER gate but is a small CI sample, not a guarantee of conversational speech quality on the owner's hardware.
- **MySQL 8.4 workflow `48707300736`: SUCCESS** on source-code head `91df14145c16e058bbca7b41ee0c4d8d78bf1db3`: **1,075 passed, 1 skipped, 8,298 assertions**; latest migrations rollback/reapply passed. The application/runtime code was unchanged after this MySQL-validated source head; subsequent changes were load-runner formatting, CI workflow selection/model configuration and documentation.
- **Security audit `48707300835`: SUCCESS** on the same source-code head: Composer reported no vulnerability advisories and npm reported **0 vulnerabilities**.
- Formatter workflow `48707827630` succeeded and committed the repository-formatted load runner. No application assertions or thresholds were weakened.

Completed continuation work:
- Added a browser regression for mobile conversation history: open drawer, submit server-backed search, select a previous conversation, restore its content and close the drawer.
- Confirmed the real Knowledge/RAG integration test covers ingested document → workspace context → chat Citation SSE → persisted citation history → idempotent replay, while private conversations do not receive Workspace knowledge.
- Added a sustained authenticated load runner supporting 1–1,000 virtual users, staged ramp-up, 15-minute default steady-state, sequential SSE requests per user, distinct sessions, retry-after-aware backoff, latency percentiles, HTTP/failure counts and conversation cleanup.
- The load runner defaults to a conservative 30-second think interval relative to the configured 2,400-request/minute global API limiter. Its syntax is checked by CI and formatting is automated.
- Updated the capacity contract: 200 is the current default concurrency guardrail; 1,000 is the product acceptance target, not a measured capacity claim.
- Enabled live Persian voice validation on development and aligned its ASR model to the medium model. The first run with `small` measured WER 78.9% and failed correctly; the threshold was preserved and the medium-model rerun passed at 36.8%.

### Remaining acceptance gates
- The 1,000-user target remains **unverified**. It requires staging with independent test accounts/sessions, shared lock-capable Redis/cache, measured PHP/DB/runtime replicas and a sustained 15-minute staged load report.
- The owner's WAMP/Ollama generation/tool-call latency and local microphone/device ASR/TTS experience have not been measured on the target machine.
- Production backup/restore rehearsal, centralized monitoring/alerting, production-like data migration rehearsal and an independent external security assessment remain release gates. Automated CI is not a penetration test or production certification.
- Implementation and CI are approximately **95% complete** by engineering estimate; local acceptance and production readiness remain lower until the staging, hardware and external-assurance gates are closed.
- No local handoff or main merge is authorized until the remaining applicable gates are resolved or explicitly accepted by the owner.

## Next actions

1. Prepare staging with unique test accounts, shared Redis/locks and production-like worker/runtime capacity; run the documented 10 → 25 → 50 → 100 → 200 → 300 → 500 → 750 → 1,000 VU stages and record P50/P95/P99, throughput, errors and resource consumption.
2. Run qwen3.5:4b and Persian push-to-talk/TTS against the owner's WAMP machine and record local timings and sample quality.
3. Complete production backup/restore, monitoring, data-migration rehearsal and independent security assessment before public release.
4. Keep main untouched; provide one PowerShell pull command only after the staging and local-acceptance decision is approved.
Never report the 1,000-user target or Persian speech quality as verified without measured evidence.
