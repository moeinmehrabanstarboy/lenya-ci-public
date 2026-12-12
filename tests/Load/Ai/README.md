# Lenya AI load-test harness

This directory contains a bounded load generator and a local mock-API test harness.

## Running a real staging load stage from GitHub Actions

The manual workflow `.github/workflows/ai-staging-load-test.yml` runs the authenticated session generator and the real Laravel AI API load runner from a separate GitHub-hosted runner. It does not use the mock API fixture.

Before dispatching it:

1. On the staging application host, configure the same strong `AI_LOAD_TEST_PASSWORD` that will be stored as a GitHub Environment secret, set `AI_LOAD_TEST_SEED_ENABLED=true` and `AI_LOAD_TEST_USER_COUNT=1000`, then run `php scripts/qa/seed-ai-load-users.php`. The app must be in `APP_ENV=staging`. This creates only the isolated test identities.
2. In GitHub repository Settings → Environments → `staging`, set `AI_LOAD_TEST_BASE_URL` to the HTTPS staging origin, set `AI_LOAD_TEST_ALLOWED_HOST` to that exact hostname (without scheme or port), set `AI_LOAD_TEST_APPROVED_MAX_VUS=10` initially, and set the secret `AI_LOAD_TEST_PASSWORD` to the same seed password. Do not put credentials in workflow inputs or repository files.
3. Dispatch **AI staging load validation** from the `development` branch. Start with 10 VUs, then 25, 50, 100, 150, 200, 300, 500, 750 and finally 1,000 only after the previous stage has passed and infrastructure telemetry has been checked.

The workflow uses one global concurrency group so two stress runs cannot overlap. It refuses production-like hostnames, requires HTTPS and an exact hostname allowlist, and enforces `AI_LOAD_TEST_APPROVED_MAX_VUS` (default 10). Increase that environment variable only after reviewing the preceding stage's latency/error/resource report. It requires all sessions to authenticate against the AI bootstrap endpoint and removes the session file at job end. It uploads only the sanitized latency report as a short-lived artifact. A failed stage is not capacity approval.

The session file is created exclusively (the path must not already exist) with owner-only `0600` permissions. The generator sends Laravel's decoded `XSRF-TOKEN` cookie value using the `X-XSRF-TOKEN` header for login, and the runner uses the same contract for every mutating AI request.

## What the 1,000-VU test proves

`load.test.mjs` starts an in-process HTTP fixture and verifies that the generator can:
- start 1,000 distinct virtual users with independent session cookies and CSRF tokens;
- validate the configured concurrency ceiling before sending chat requests;
- create one private test conversation per virtual user;
- parse SSE message lifecycle events and clean up every created conversation;
- report failures without printing cookies, CSRF tokens, or prompt contents.

This is a test of the load generator and its session-isolation/cleanup behavior. It is **not** evidence that the Lenya application, Ollama model, database, cache, or target hardware can serve 1,000 real concurrent users.

## Real staging capacity run

Follow `docs/ai-execution/assistant-1/LOAD-TEST-PLAN.md` for the staged 10/25/50/100/250/500/750/1,000-VU procedure. Use an isolated staging deployment, a separate load-generator host, synthetic data, unique test accounts, HTTPS, and shared Redis/distributed locks across all workers. Do not use production user sessions or real tenant data.

### Prepare 1,000 isolated test identities

On the isolated Lenya staging host, set `APP_ENV=staging`, a unique secret of at least 24 characters in `AI_LOAD_TEST_PASSWORD`, `AI_LOAD_TEST_USER_COUNT=1000`, and `AI_LOAD_TEST_SEED_ENABLED=true`. Then run:

```bash
php scripts/qa/seed-ai-load-users.php
```

The seeder refuses production and any environment without the explicit opt-in. It creates only `lenya-ai-load-0001@example.test` through `lenya-ai-load-1000@example.test`, uses a distinct derived password per account, and creates no Tenant, Workspace, or business records. It refuses to overwrite any existing account, including an account with the same display name; remove only previously verified synthetic load-test identities before reseeding.

On the separate load-generator host, set the same `AI_LOAD_TEST_PASSWORD`, `AI_LOAD_TEST_BASE_URL=https://your-staging-host`, `AI_LOAD_TEST_ALLOWED_HOST=your-staging-host` (exact hostname match), `AI_LOAD_TEST_TARGET_ENV=staging`, `AI_LOAD_TEST_ALLOW_REMOTE=true`, `AI_LOAD_TEST_TARGET_VUS=1000`, and `AI_LOAD_TEST_SESSIONS_FILE` to a protected path outside the repository. Generate distinct logged-in sessions and verify each against the authenticated AI bootstrap endpoint:

```bash
node tests/Load/Ai/create-sessions.mjs
```

Then run the stages from the load-test plan using the generated session file:

```bash
node tests/Load/Ai/load.js
```

For each stage, set `AI_LOAD_TEST_TARGET_VUS` to its size (10, 25, 50, 100, 150, 200, 300, 500, 750, then 1,000), and use a controlled ramp-up plus a 900-second steady period. The session file contains authentication cookies and CSRF tokens: keep it outside Git, restrict access, and delete it after the run. The scripts reject remote targets unless they are explicitly confirmed as staging, use HTTPS, and do not have a production-like hostname.

The load runner refuses a stage above Lenya's configured concurrency limit. Do not raise that limit merely to start a test; first validate worker, database, cache, lock, and model capacity. A local GitHub Actions mock or the load-generator unit test is not a real application-capacity result.

Required inputs:
- `AI_LOAD_TEST_BASE_URL`: staging origin (HTTPS required except localhost);
- `AI_LOAD_TEST_ALLOWED_HOST`: exact remote staging hostname allowlist; required for all remote runs;
- `AI_LOAD_TEST_SESSIONS_FILE`: JSON array of unique cookie/CSRF session pairs;
- `AI_LOAD_TEST_REPORT_FILE`: secure path for the JSON run report; required for remote staging runs and stores generated time, throughput, and P50/P95/P99 TTFT/completion metrics.
- `AI_LOAD_TEST_TARGET_VUS`: stage size from 1 to 1,000;
- `AI_LOAD_TEST_DURATION_SECONDS`, `AI_LOAD_TEST_RAMP_UP_SECONDS`, `AI_LOAD_TEST_THINK_TIME_MS`: bounded stage controls.

A 1,000-VU product-capacity claim requires a real staging run with P50/P95/P99, throughput, error/429 rates, CPU/RAM/VRAM, database/cache pressure, lock cleanup, and zero cross-user/tenant leakage. Until that evidence exists, product capacity remains unverified.
