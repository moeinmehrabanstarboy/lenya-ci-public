# Lenya AI load-test harness

This directory contains a bounded load generator and a local mock-API test harness.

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

Required inputs:
- `AI_LOAD_TEST_BASE_URL`: staging origin (HTTPS required except localhost);
- `AI_LOAD_TEST_SESSIONS_FILE`: JSON array of unique cookie/CSRF session pairs;
- `AI_LOAD_TEST_TARGET_VUS`: stage size from 1 to 1,000;
- `AI_LOAD_TEST_DURATION_SECONDS`, `AI_LOAD_TEST_RAMP_UP_SECONDS`, `AI_LOAD_TEST_THINK_TIME_MS`: bounded stage controls.

A 1,000-VU product-capacity claim requires a real staging run with P50/P95/P99, throughput, error/429 rates, CPU/RAM/VRAM, database/cache pressure, lock cleanup, and zero cross-user/tenant leakage. Until that evidence exists, product capacity remains unverified.
