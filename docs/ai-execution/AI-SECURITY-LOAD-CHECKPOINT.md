# Lenya AI — Security, Live RAG and Load-Test Checkpoint

## Current implementation state

The work is on `development`. `main` was not changed and no pull request was merged.

### 1. Live Qwen + real Workspace RAG + Citation

Validated on development commit `612165d13dd0449c9059cc6e13d2859dbd8fa7eb`, GitHub Actions run `48912450896`, job `150431003920`.

- Runtime: real Ollama `qwen3.5:4b`.
- Live Persian completion passed.
- Real structured function-call test passed (the test validates the model's call without executing a write).
- A real Workspace knowledge source was ingested and retrieved in the same live-model test.
- Citation SSE, source attribution, history persistence and idempotent replay passed.
- Evidence in the job log: `LIVE_OLLAMA_RAG model=qwen3.5:4b citation_count=1 answer_chars=499`.
- `LiveOllamaRuntimeTest`: 4 passed, 31 assertions.

### 2. User and Workspace isolation

Added and validated these tests:

- `CoreChatApiTest::test_workspace_conversation_is_not_visible_from_another_active_workspace_for_same_member`: the same member cannot read or send messages to a conversation in another active Workspace; no AI request/message is created.
- `KnowledgeLifecycleTest::test_workspace_knowledge_is_not_retrieved_from_another_workspace_for_same_member`: a member of both Workspaces cannot retrieve the other Workspace's knowledge through the real Knowledge Context Provider/Retrieval path.
- `MemoryIsolationTest::test_workspace_memory_does_not_cross_workspace_for_member_of_both_workspaces`: the memory API returns no records in the other Workspace and only the source record after returning to the source Workspace. The test restores request-local trusted context after middleware cleanup; application cleanup behavior remains unchanged.

Validation on the same development code line:

- SQLite PHPUnit suite: 1,113 tests, 9,210 assertions, 13 skipped; passed.
- MySQL 8.4 suite: 1,112 passed, 1 skipped, 8,683 assertions; passed.
- MySQL 8.4 migrations and latest migration rollback/reapply: passed.
- Security Audit: passed (run `48912332397` on commit `296ff03617a5b47291534d78da044800aef1f696`; the later `612165d` commit only corrects workflow temp paths).

### 3. Authenticated load-test tooling

Added:

- `scripts/qa/seed-ai-load-users.php`: creates up to 1,000 synthetic accounts in an explicitly enabled local/testing/staging environment; refuses production, missing opt-in, weak passwords and *any* existing account collision. It creates no Tenant, Workspace or business records.
- `tests/Load/Ai/create-sessions.mjs`: logs each synthetic identity in separately, verifies the authenticated AI bootstrap endpoint, uses Laravel's decoded `XSRF-TOKEN` cookie as `X-XSRF-TOKEN`, and creates the protected session file exclusively with mode `0600`.
- `tests/Load/Ai/load.js`: drives independent authenticated VUs through private conversation creation, streamed messages and cleanup; validates SSE event order, respects configured concurrency, and records TTFT/completion P50/P95/P99 and throughput.
- `tests/Load/Ai/create-sessions.test.mjs` and `tests/Load/Ai/load.test.mjs`: cover the session/XSRF contract, disallowed remote host rejection, cleanup, SSE validation and a 1,000-VU **mock** load-generator test.
- The development quality job now syntax-checks the scripts and runs both Node test suites; this validation passed on run `48912450896`.
- The real browser-to-Laravel API, Action/Form lifecycle and local isolated load-runner tests passed in the same run.

## Real 1,000-user capacity test — not yet executed

A real staging test has **not** been run. No measured application P95/P99 or 1,000-user capacity claim is made. The 1,000-VU mock test validates the load-generator harness only, not Lenya's deployment capacity.

The gated job is in `.github/workflows/tests.yml`. It only runs on a push to `development` whose commit message includes `[ai-staging-load]`, and only when the staging Environment variables below are configured:

- Variable `AI_LOAD_TEST_BASE_URL`: HTTPS staging origin.
- Variable `AI_LOAD_TEST_ALLOWED_HOST`: exact staging hostname (without scheme or port).
- Variable `AI_LOAD_TEST_APPROVED_MAX_VUS`: starts at `10`; raise only after reviewing the preceding stage report and resource telemetry.
- Secret `AI_LOAD_TEST_PASSWORD`: same strong seed password configured on the staging application.

On the isolated staging application, use `APP_ENV=staging`, set `AI_LOAD_TEST_SEED_ENABLED=true`, `AI_LOAD_TEST_USER_COUNT=1000`, and the same strong `AI_LOAD_TEST_PASSWORD`; then run:

```bash
php scripts/qa/seed-ai-load-users.php
```

The versioned request is `tests/Load/Ai/stage-request.json` (initially 10 VUs, 900 seconds steady state, 120 seconds ramp-up). Raise stages sequentially (10, 25, 50, 100, 150, 200, 300, 500, 750, 1,000) only after inspecting P95/P99, throughput, errors/429, CPU/RAM/VRAM, MySQL/cache/lock pressure and cleanup. The job uses a global concurrency lock, exact host allowlisting and deletes session material when complete.

The gated load job was skipped in CI because staging variables/secrets are not configured in the connected environment. Do not interpret that skip as a successful load test.

## Remaining repository-wide CI issue outside this AI scope

On run `48912450896`, the full SQLite PHPUnit suite, static quality checks and OpenAPI lint passed. The repository-level frontend contract step failed only at `tests/Frontend/PersianCalendar/component-contract.test.mjs`: it reports legacy date/time inputs still present in three Growth-owned pages:

- `resources/js/pages/admin/growth/campaigns/index.tsx` (3 inputs)
- `resources/js/pages/admin/growth/dashboard.tsx` (2 inputs)
- `resources/js/pages/admin/growth/leads/index.tsx` (1 input)

These are Growth UX ownership files and were not changed as part of this AI mission. Do not weaken the contract test or change Growth-owned UI under the AI workstream; route the issue to the Growth owner.

## Latest refs

- Validated implementation head: `612165d13dd0449c9059cc6e13d2859dbd8fa7eb`.
- Current development branch received the AI work; main remains at its prior head and untouched.
- No merges were performed.
