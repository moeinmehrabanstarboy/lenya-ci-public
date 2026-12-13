# Juliet — Lenya AI Experience Status

**Mission:** Rebuild the existing `/ai` page as the approved Lenya AI dashboard with Text Chat, Voice Message and Live Voice.
**Branch:** `feature/lenya-ai-experience-juliet`
**Integration target:** `development`
**Release branch:** `main` (must remain untouched)
**Development baseline:** `1a055fb3b576d4f8981b8d3f47810f20e152dc8a`

## Current status

- Overall progress: **5%**. Mission setup and reference intake are verified; no application implementation has been committed.
- Current phase: **Phase 0 complete; Phase 1 source-contract review in progress**.
- Completed: repository and permissions verified; development baseline and branch ancestry checked; mission governance/checkpoint files present; original reference image exists in the canonical repository path and its SHA-256 and dimensions have been verified.
- In progress: full UI, chat, voice and backend contract review.
- Not started: dashboard implementation, visual-regression automation, voice UX integration changes and final audit.

## Verified repository facts

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- `development` HEAD: `1a055fb3b576d4f8981b8d3f47810f20e152dc8a`.
- Juliet branch inspected HEAD: `c5d6397d3582c8a585ad55ce0c96905ba9de8584`.
- Juliet branch is **12 commits ahead and 0 behind** `development`; the current difference contains mission/governance documentation and the reference asset, not application implementation.
- `main` HEAD observed: `e8a458e96ed9d49595469aaa0a87c5961a044729`. No write was made to `main`.
- No Juliet pull request was found.
- GitHub Actions reported zero workflow runs for the Juliet branch at the time of inspection.
- Existing page: `resources/js/pages/ai/index.tsx`, currently a small wrapper around `AssistantChat`.
- Page route: `routes/ai/ui.php`, `GET /ai` handled by `AiPageController`.
- Existing AI chat, push-to-talk and WebSocket live-voice infrastructure is present. Preserve it unless a concrete defect blocks the agreed UX.

## Initial source-review findings

- The current page renders the generic `AssistantChat` UI; the approved character-centered dashboard composition has not been implemented.
- The current push-to-talk path places the recognized transcript into the composer draft before sending it.
- The current live-voice composer exposes partial/final transcript review UI. Both behaviors conflict with the audio-only presentation required for the voice experiences.
- `AssistantMessage` currently offers on-demand TTS playback from visible message text; the required hidden-answer audio history with persistent replayable audio is not yet demonstrated.
- These are source-level findings only; runtime behavior has not been tested in this environment.

## Reference asset

- Canonical path: `docs/ai-execution/juliet/lenya-ai-reference.webp`.
- Format and dimensions verified from the repository binary: WebP, 1680×936.
- File size: 274,366 bytes.
- Verified SHA-256: `58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e`.
- `docs/ai-execution/juliet/REFERENCE-CHECKSUM.txt` matches the binary exactly.
- The image was not rewritten, recompressed or replaced.

## Current blockers

1. A local `git ls-remote` attempt failed because this execution environment could not resolve `github.com` (DNS failure). A local checkout, Build, tests and browser automation therefore could not be run.
2. No branch-specific GitHub Actions runs are available as remote validation evidence.
3. No current-page screenshot, overlay, difference image or SSIM result exists. Visual acceptance remains open.

## Resume instruction

Read this file, `TASKS.md`, `DECISIONS.md`, the latest branch HEAD and the current GitHub Actions status before continuing. Preserve all existing changes. Continue the source-level contract review, then resume implementation only when a working checkout and browser/test execution path are available. Do not claim tests or visual acceptance that have not been performed.

## Latest verified checkpoint

- Inspected branch HEAD before this documentation checkpoint: `c5d6397d3582c8a585ad55ce0c96905ba9de8584`.
- Last verified task: reference asset presence, dimensions and checksum.
- Current task: complete source-level UI/API/voice contract review.
- Next: establish a working checkout and browser-based verification path, then implement the dashboard on this branch only.
