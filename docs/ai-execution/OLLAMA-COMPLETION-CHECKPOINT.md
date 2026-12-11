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

Repository state at this checkpoint:
- Development HEAD before this documentation update: `1250656498b7577e7d3264038035d17044ac24f7`.
- Main HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729`; unchanged.
- Development is 309 commits ahead and 0 behind main. No merge or release-branch write was performed.

Verified integrated CI baseline at `8a21cd30b223d5f852caaa67d818fc5cac345429`:
- Full SQLite test job passed: 1,075 passed, 1 skipped, 8,298 assertions; migration rollback/reapply passed.
- Full MySQL 8.4 job passed; migrations, complete application suite and rollback/reapply passed.
- Assistant 4 browser job passed: responsive/mobile history search and selection, axe accessibility scan, unmocked browser-to-Laravel chat/history, and real action/form preview-approval-execute lifecycle.
- Live Qwen3.5:4b test passed: real Persian inference and structured function-call tests, 3 tests and 10 assertions. A logged CPU-only Persian generation completed in approximately 8.2 seconds on that CI runner; this is not a WAMP/GPU benchmark.
- Dependency audit passed: Composer reported no vulnerability advisories and npm reported 0 vulnerabilities.
- Static quality, OpenAPI lint, frontend contract checks, TypeScript checks and production frontend build passed.

Recent continuation:
- Added a real browser regression for mobile conversation history: open drawer, submit server-backed search, select a previous conversation, restore its content and close the drawer.
- Added a sustained authenticated load runner supporting 1–1,000 virtual users, staged ramp-up, 15-minute default steady-state, sequential SSE requests per user, unique sessions, retry-after-aware backoff, latency percentiles, HTTP/failure counts and conversation cleanup. The default 30-second think interval is conservative relative to the configured 2,400-request/minute global API limiter.
- Updated the capacity contract to distinguish the current default concurrency guardrail of 200 from the 1,000-user product acceptance target.
- Added the load runner to the automatic formatter and confirmed formatter workflow run `48707827630` succeeded.
- On code-validation run `48707300736`, MySQL 8.4 passed. The security audit run `48707300835` passed. A quality failure on that earlier run was only the newly added load runner's formatting; it was corrected by the formatter workflow.
- On run `48707610636`, SQLite quality, Qwen3.5 and Assistant 4 browser/E2E all passed. Its live voice job, configured with the small ASR model, measured WER 78.9% and correctly failed the 55% acceptance threshold. The threshold was not weakened.
- The development voice-validation job was enabled. The ASR model was aligned to the medium model used by the dedicated voice workflow, and a new exact-development validation run `48708011746` is in progress. This run includes SQLite, browser/axe, live Qwen and Piper/Faster-Whisper jobs. Do not mark the voice gate green until its measured WER is within threshold.

### Remaining acceptance gates
- Verify the result of run `48708011746` and fix any genuine failure; do not lower test thresholds to manufacture a pass.
- A live qwen3.5:4b benchmark on the owner's WAMP/Ollama hardware remains outstanding.
- The 1,000-user target remains unverified. It requires a staging environment with independent test accounts/sessions, shared lock-capable Redis/cache, measured PHP/DB/runtime replicas and a sustained 15-minute staged load report.
- The user's local microphone/device ASR/TTS experience has not been measured on the WAMP machine.
- Production backup/restore rehearsal, centralized monitoring/alerting, production-like migration rehearsal and an independent external security assessment remain release gates. Automated CI is not a penetration test or production certification.
- No local handoff or main merge is authorized until the remaining applicable gates are resolved or explicitly accepted by the owner.

## Next actions

1. Finish and review the exact-development CI run `48708011746`, especially the medium-model Persian ASR WER.
2. If the voice benchmark fails, inspect model/service settings and transcription normalization; preserve the 55% threshold and record evidence.
3. Prepare the staged load run only after independent test sessions and shared Redis/cache are available; execute the ramp stages and record P50/P95/P99, throughput, error rate and resource consumption.
4. Complete WAMP-local Qwen and microphone verification after the branch has passed CI.
5. Keep main untouched; provide one PowerShell pull command only after the accepted development head is ready for local validation.

Never report the 1,000-user target or Persian speech quality as verified without measured evidence.

Never report the 1,000-user target or Persian speech quality as verified without measured evidence.
