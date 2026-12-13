# Juliet — Lenya AI Experience Status

**Mission:** Rebuild the existing `/ai` page as the approved Lenya AI dashboard with Text Chat, Voice Message and Live Voice.
**Branch:** `feature/lenya-ai-experience-juliet`
**Integration target:** `development`
**Release branch:** `main` (must remain untouched)
**Starting development SHA:** `1a055fb3b576d4f8981b8d3f47810f20e152dc8a`

## Current status

- Overall progress: **5%** (repository, governance and initial architecture discovery; no product implementation completed).
- Current phase: **Phase 0 — repository and mission setup**.
- Completed: repository access verified; development baseline inspected; dedicated branch created; branch authorization recorded in `AGENTS.md` and `docs/coordination/branch-governance.md`; existing AI page entry point and route identified.
- In progress: full UI/voice contract review and reference asset intake.
- Not started: dashboard implementation, visual regression automation, and functional integration changes.

## Verified repository facts

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- `development` at branch creation: `1a055fb3b576d4f8981b8d3f47810f20e152dc8a`.
- `main` was not modified.
- Existing page: `resources/js/pages/ai/index.tsx`, currently a small wrapper around `AssistantChat`.
- Page route: `routes/ai/ui.php`, `GET /ai` handled by `AiPageController`.
- Existing AI UI, chat, voice hooks and local voice infrastructure are present in `resources/js/components/ai/**`, `resources/js/hooks/ai/**`, and the AI backend.
- Existing `development` contains a persistent WebSocket voice implementation and turn-based voice behavior; preserve it unless a concrete defect blocks the agreed UX.

## Reference asset

- Source attachment: `/mnt/data/file_000000005b24821090912cbf5b2c74fc.webp` (current session only).
- Format and dimensions: WebP, 1680×936.
- SHA-256: `58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e`.
- Required repository destination: `docs/ai-execution/juliet/reference/lenya-ai-reference.webp`.
- Status: **not yet committed**. Current connector call path cannot read the mounted local file directly; the binary must be transferred through an approved upload path. Do not fabricate or substitute it.

## Current blockers

1. Original WebP binary is available in this session but has not yet been added to the Git branch.
2. Local clone/test execution is unavailable in this environment because outbound DNS/network access to GitHub failed. Use exact-head GitHub Actions for remote validation, and do not claim local tests were run.
3. No visual screenshot/diff evidence exists yet; visual acceptance remains open.

## Resume instruction

Read this file, `TASKS.md`, `DECISIONS.md`, the latest branch HEAD, and the current GitHub Actions status before continuing. Preserve uncommitted/remote changes. Resume with source-level inspection of the current AI page and voice contracts, then resolve reference asset upload before visual baseline work.

## Latest checkpoint

Checkpoint created during mission activation. The branch HEAD is the source of truth; update this file after every logical implementation slice.