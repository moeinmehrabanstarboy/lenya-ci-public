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
