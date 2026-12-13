# FAKI — Lenya AI Experience Roadmap

## Phase 0 — Repository and governance

- [x] Verify the official repository and write access.
- [x] Verify current `development` HEAD.
- [x] Verify the old Juliet PR state and compare Juliet with development.
- [x] Create the FAKI branch from the exact current development commit.
- [x] Review the existing /ai implementation and previous visual/test evidence.
- [ ] Register FAKI in AGENTS.md and branch-governance.md (this bootstrap commit).

## Phase 1 — Reference preservation and specification

- [ ] Preserve the source reference at its Juliet path without modification.
- [ ] Add a byte-identical reference asset under `docs/ai-execution/faki/reference/`.
- [ ] Record its dimensions, exact SHA-256 and color/geometry contract.
- [ ] Establish FAKI visual-regression output paths.
- [ ] Capture exact-head FAKI idle screenshot, overlay, difference map and SSIM report.

## Phase 2 — Assistant identity and visual behavior

- [ ] Keep Lenya as the product/brand name.
- [ ] Name the assistant FAKI in visible greeting, active-chat header, spoken-status labels and accessible descriptions.
- [ ] Preserve the reference image, face, composition, colors, panel positions and hit areas.
- [ ] Preserve the existing SVG mouth motion synchronized to actual assistant output audio.
- [ ] Preserve the sidebar, five navigation items, profile/status cards, three panel layout and controls.
- [ ] Do not add a parallel or replacement AI UI architecture.

## Phase 3 — Existing conversation modes and integrations

- [ ] Revalidate Text Chat message history, streaming, send and error lifecycle.
- [ ] Revalidate Voice Message recording, private audio persistence and history replay.
- [ ] Revalidate Live Voice turn/session lifecycle and hidden transcript/body behavior.
- [ ] Preserve signed WebSocket ticket constraints, origin and replay protection.
- [ ] Preserve conversation ownership, Workspace scope and approval lifecycle.
- [ ] Preserve local-first Ollama/ASR/TTS/RAG contracts; no paid AI API.

## Phase 4 — Responsive and accessibility

- [ ] Revalidate 1680×936 desktop geometry at DPR 1.
- [ ] Revalidate 1024×768 tablet and 390×844 mobile overflow/layout.
- [ ] Preserve keyboard focus, accessible names and reduced-motion behavior.
- [ ] Validate scroll behavior and that all controls remain reachable.
- [ ] Avoid unnecessary React renders and audio-resource leaks.

## Phase 5 — FAKI test and security evidence

- [ ] Add FAKI frontend contract tests.
- [ ] Add FAKI Playwright browser/visual regression.
- [ ] Add a FAKI-specific GitHub Actions workflow for frontend, browser, private voice persistence and MySQL.
- [ ] Run frontend format/check and TypeScript.
- [ ] Run Laravel feature and voice ownership/access tests.
- [ ] Run MySQL 8.4 voice tests and migration checks.
- [ ] Run relevant tenant/workspace authorization, ticket replay/origin and private-audio access tests.
- [ ] Run production build, browser console/network checks and dependency audit.
- [ ] Record exact-head workflow IDs and outcomes.

## Phase 6 — Integration

- [ ] Review exact diff and ensure no unrelated files changed.
- [ ] Open a PR from FAKI to development.
- [ ] Merge only when all required exact-head checks pass.
- [ ] Update final checkpoint and retain the FAKI source branch.
- [ ] Keep main unchanged until the owner's local acceptance and separate release approval.

## Prior evidence (inherited, not FAKI exact-head validation)

Merged PR #132 previously reported: SSIM 0.99945 at 1680×936; 294 frontend legacy contracts passed; 18 Juliet UI contracts passed; MySQL 8.4 private voice persistence tests passed; the previous real Piper/Faster-Whisper WebSocket WER was 0.333; Composer and npm audits reported zero vulnerabilities. See `TEST-REPORT.md` for exact revision and workflow references.
