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

### Validation status
- The exact-head CI run at commit 6a15aa7 completed the full SQLite PHPUnit and migration checks, the real Qwen Persian inference/tool-call job, and the Assistant 4 browser/axe job successfully, but the quality job failed on frontend formatting in form-draft-card.tsx. The formatter-sensitive code was simplified and recommitted at c2137ac.
- The exact-head CI run for navigation commit d47196a is still being evaluated: security audit completed successfully; MySQL workflow is in progress; the main tests workflow is queued/pending at the latest check.
- Added a feature-level chat navigation integration test covering the emitted event, persisted target ID and history restoration; execution is pending CI.
- A live local Persian generation and tool-calling benchmark on the owner's WAMP/Ollama machine remains required.
- A real local Piper/Faster-Whisper round-trip, including WER and latency, remains required; the reference FastAPI service is optional and the normal chat path does not depend on it.
- Full application, MySQL, frontend, security and load-test gates must be green before local handoff.

## Next actions

1. Confirm exact-head CI for this development commit.
2. Run a real qwen3.5:4b Persian generation and tool-call benchmark locally.
3. Complete remaining form editing/preview UX and strengthen the tool lifecycle and RAG citation experience.
4. Continue navigation, local Persian speech, runtime observability, privacy and resilience work.
5. Finish all applicable validation before asking the owner to pull development for local acceptance.

Never report the 1,000-user target or Persian speech quality as verified without measured evidence.
