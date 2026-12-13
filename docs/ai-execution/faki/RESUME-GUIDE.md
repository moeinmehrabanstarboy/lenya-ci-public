# FAKI — Resume Guide

## Current state — 2026-12-13

- PR #145 is merged into `development` with commit `bf685de07c0391f3892194845e40644ecc6695ce`.
- Source branch `feature/faki-dynamic-react-interface` remains preserved at `a89266ea52d6cfa180e050edc9de14e048966de4`.
- Post-merge development workflows for security, formatter, MySQL 8.4, SQLite, browser, Persian voice and Qwen3.5 passed.
- Runtime `/ai` is DOM-driven React/HTML/CSS/SVG; the reference screenshot is documentation/comparison-only.
- `main` remains unchanged.

## Next work

1. Run owner-machine acceptance in Windows/WAMP.
2. Verify browser microphone permissions and actual audio devices.
3. Exercise local Ollama/Qwen inference and measure laptop CPU/memory.
4. Verify RAG sources and citations against real workspace data.
5. Do not merge to main until the owner approves release after local acceptance.

## Safe stop protocol

Before stopping: inspect working-tree changes; preserve user-created files; record exact branch and HEAD; list completed/incomplete work; do not force-push or delete branches.
