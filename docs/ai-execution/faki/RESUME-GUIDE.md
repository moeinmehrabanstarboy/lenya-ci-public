# FAKI — Resume Guide

## Current state

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Integration branch: `development`
- Integrated commit: `e6ec2f60c19c7546f17c016b5f8a0eec0c640281`
- Merged PR: [#137](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/137)
- Preserved source branch: `feature/lenya-ai-experience-faki`
- Historical source branch: `feature/lenya-ai-experience-juliet` (do not delete)
- Release branch: `main` — leave untouched until local acceptance and explicit approval.
- Post-merge CI: full tests, security, format, Persian voice, browser and full MySQL all passed on the merge commit.

## Remaining acceptance

The only remaining FAKI mission items are local-environment checks that hosted CI cannot perform:

1. Windows/WAMP application startup and local database behavior.
2. Actual browser microphone permission and physical input/output devices.
3. Local Ollama/Qwen inference and Persian latency on the owner's laptop.
4. RAG citation behavior and workspace/tenant isolation against local configured data.
5. Device CPU/memory and longer-running audio-resource profiling.

Do not state that these local checks passed until the owner runs them and records the result.

## Continuing development

- The FAKI implementation is already merged. Do not add more commits to the merged branch for unrelated scope.
- For any new application work, create a new scoped feature branch from the latest `development`, update its recovery docs, test it, and open a PR to `development`.
- Keep `main` untouched. Do not force-push, rewrite history or delete old branches.
- Read `STATUS.md`, `CHECKPOINT.md`, `TASKS.md`, `TEST-REPORT.md` and `ROADMAP.md` before resuming.
