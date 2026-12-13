# FAKI — Lenya AI Experience Roadmap

## Phase 0 — Repository and governance

- [x] Verify official repository, permissions and base.
- [x] Create the FAKI branch from exact development HEAD.
- [x] Audit the merged Juliet implementation and preserve its historical branch.
- [x] Register FAKI in AGENTS.md and branch-governance.md.
- [x] Create STATUS, CHECKPOINT, ROADMAP, TASKS, DECISIONS, CHANGELOG, TEST-REPORT, SESSION-LOG and RESUME-GUIDE.

## Phase 1 — Reference preservation and specification

- [x] Preserve the source reference at its Juliet path unchanged.
- [x] Add a byte-identical reference asset under `docs/ai-execution/faki/reference/`.
- [x] Record dimensions, SHA-256, color/geometry contract and visual acceptance threshold.
- [x] Establish FAKI visual-regression output paths.
- [x] Capture the authenticated desktop screenshot and generate overlay, difference map, geometry and SSIM report.
- [x] Verify SSIM ≥0.98 (latest recorded 0.99014 at 1680×936 / DPR 1).

## Phase 2 — Assistant identity and visual behavior

- [x] Keep Lenya as the product/brand name.
- [x] Identify the assistant as FAKI in the greeting, active-chat header, voice status and accessible labels.
- [x] Preserve the reference image, face, composition, colors, panel positions and hit areas (visual SSIM passed).
- [x] Preserve the existing SVG mouth motion synchronized to assistant output audio (inherited implementation retained).
- [x] Preserve sidebar, profile/status cards, three-panel layout and controls.
- [x] Avoid parallel or replacement AI UI architecture.

## Phase 3 — Conversation modes and integrations

- [x] Revalidate Text Chat mode wiring and message lifecycle contract.
- [x] Revalidate Voice Message and Live Voice mode switching.
- [x] Verify audio-mode transcript/body hiding and generic central guidance.
- [x] Verify voice persistence and private audio access on MySQL 8.4.
- [x] Complete the broader signed WebSocket ticket, origin and replay-protection audit.
- [ ] Complete broader workspace/tenant ownership and approval lifecycle regression across the full suite.
- [x] Preserve local-first Ollama/ASR/TTS/RAG contracts; no paid AI provider added.

## Phase 4 — Responsive and accessibility

- [x] Verify 1680×936 desktop geometry at DPR 1.
- [x] Verify 1024×768 tablet and 390×844 mobile overflow/layout.
- [ ] Complete keyboard-focus and full control-reachability browser audit.
- [x] Retain reduced-motion CSS behavior and test its presence.
- [ ] Complete longer-running audio-resource and render-performance profiling on the owner's device.

## Phase 5 — FAKI test and security evidence

- [x] Add FAKI frontend contracts.
- [x] Add authenticated FAKI Playwright desktop/responsive regression.
- [x] Add FAKI Actions workflow for frontend, browser, private voice and MySQL.
- [x] FAKI visual SSIM target passed at 0.99014.
- [x] FAKI MySQL 8.4 voice persistence/ownership tests passed.
- [x] FAKI private voice reply access isolation tests passed.
- [ ] Reconfirm formatter, lint, TypeScript, contracts and build on the manual post-Oxfmt synchronization commit.
- [ ] Complete broad full-suite SQLite/MySQL and AI browser checks on exact current head; attribute failures to their owning workstream.
- [ ] Complete relevant security and dependency audit after PR #137 leaves Draft; the skipped job is not a pass.
- [ ] Record all latest workflow IDs and outcomes at the final PR head.

## Phase 6 — Integration

- [x] Review the 22-file FAKI scope and open PR #137 to development.
- [ ] Finish exact-head PR checks, shared contracts and final diff review.
- [ ] Merge to development only after required checks are green.
- [x] Keep the FAKI source branch and all historical branches.
- [x] Keep main untouched pending local acceptance and separate release approval.

## Phase 7 — DOM-driven interactive interface (follow-up PR #145)

- [x] Remove the full-page reference image from the runtime `/ai` DOM; preserve the approved source image for comparison/documentation only.
- [x] Remove screenshot-overlay CSS and opacity-hidden navigation/mode controls.
- [x] Render the sidebar menu as visible React buttons/links with selected state, keyboard focus and real navigation behavior.
- [x] Connect Tools and Automation panels to the permission-filtered `/api/ai/v1/tools` catalogue.
- [x] Keep existing authorized form templates, memory/knowledge operations, and Text Chat / Voice Message / Live Voice behavior.
- [x] Show write operations separately and communicate the preview → explicit approval → execute safety lifecycle.
- [x] Add a per-Workspace catalogue-load guard to prevent repeated requests on empty catalogues.
- [x] Add frontend and Playwright coverage proving no runtime reference image, visible controls and navigation panel changes.
- [ ] Complete fresh exact-head formatter, lint, TypeScript, FAKI contracts and production build.
- [ ] Complete fresh exact-head authenticated Playwright, MySQL 8.4 and broad repository SQLite/MySQL checks.
- [ ] Run the independent dependency/security audit after PR #145 is marked ready; the current Draft skip is not a pass.
- [ ] Merge PR #145 into `development` only after all required checks and security review pass.
- [x] Keep `main` untouched and preserve the original FAKI branch.


## Phase 8 — Final exact-head validation and integration (2026-12-13)

- [x] Exact-head FAKI frontend formatter/lint, TypeScript, contracts and production build.
- [x] Exact-head FAKI authenticated Playwright desktop geometry, real menu actions, responsive layout and browser-error checks.
- [x] Exact-head MySQL 8.4 voice persistence and private-audio access isolation.
- [x] Exact-head Juliet compatibility suite.
- [x] Full repository SQLite quality, migration, frontend contract, OpenAPI and production build suite.
- [x] Full repository MySQL 8.4 suite and migration rollback/reapply.
- [x] Real Laravel AI browser API/SSE and write-tool/form preview → approval → execute lifecycle.
- [x] Persian voice validation.
- [x] Push-triggered dependency/security audit.
- [ ] Mark PR #145 Ready and confirm the PR-level security audit succeeds.
- [ ] Final review and merge PR #145 into `development`.
- [x] Keep `main` unchanged.
- [ ] Owner-machine WAMP/microphone/Ollama/RAG/performance acceptance.


## Phase 9 — Integration complete

- [x] PR #145 merged into development with bf685de07c0391f3892194845e40644ecc6695ce.
- [x] Post-merge security, formatter, SQLite, MySQL 8.4, browser, Persian voice and Qwen3.5 checks passed.
- [x] Preserve feature branch and keep main unchanged.
- [ ] Owner-machine WAMP/microphone/Ollama/RAG/performance acceptance before main release.
