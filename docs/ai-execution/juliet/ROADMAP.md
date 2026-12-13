# Juliet — Lenya AI Experience Roadmap

## Phase 0 — Repository and mission setup
- [x] Verify the specified public repository and write permission.
- [x] Verify the current development branch baseline.
- [x] Resume the owner-assigned Juliet branch.
- [x] Register the exact branch and scope in repository governance.
- [x] Verify the original reference image exists in the canonical repository path and matches its recorded SHA-256.
- [x] Confirm the mission checkpoint documents exist.
- [ ] Finish source-level UI/API/voice contract review.

## Phase 1 — Reference intake and visual specification
- [x] Preserve the exact original 1680×936 WebP in the repository without rewriting it.
- [ ] Produce a measured layout specification from the exact image.
- [ ] Map the left navigation, central avatar area, right conversation/history panel, microphone, waveform and controls.
- [ ] Capture the current /ai baseline at the reference viewport.
- [ ] Establish screenshot, overlay, pixel-diff and SSIM reporting.
- [ ] Agree visual acceptance tolerances based on stable browser rendering.

## Phase 2 — Dashboard visual reconstruction
- [ ] Rebuild the dashboard shell to match the reference at 1680×936.
- [ ] Preserve the reference character identity and composition.
- [ ] Use an optimized static image base with SVG/CSS for motion/effects.
- [ ] Implement the left navigation and right panel layout.
- [ ] Implement the central interaction area, waveform and microphone controls.
- [ ] Establish responsive behavior without changing visual identity.
- [ ] Run screenshot → overlay/diff → correction loops until visual acceptance is evidenced.

## Phase 3 — Interaction-mode integration
- [ ] Text Chat: preserve existing chat, streaming, history and error behavior.
- [ ] Voice Message: add hidden-transcript audio-only presentation and persistent playable assistant audio history.
- [ ] Live Voice: audio-only turn-based interface, hidden transcripts, clear listening/processing/speaking states.
- [ ] Reuse existing local ASR/TTS and WebSocket infrastructure wherever valid.
- [ ] Connect avatar mouth animation to actual output-audio energy and stop all analysis after playback.
- [ ] Keep voice capture/transcript handling private and do not render transcript in audio modes.

## Phase 4 — Performance and responsive refinement
- [ ] Remove unnecessary render loops and idle animations.
- [ ] Release media tracks, AudioContext, socket, playback and animation resources.
- [ ] Add reduced-motion support and keyboard/focus behavior.
- [ ] Verify desktop, laptop, tablet and mobile breakpoints.
- [ ] Evaluate reduced CPU/memory behavior on modest devices.

## Phase 5 — Final validation and audit (after implementation)
- [ ] Run full frontend contracts, formatter, TypeScript and production build.
- [ ] Run relevant Laravel feature/integration tests on SQLite and MySQL 8.4.
- [ ] Run browser/axe/responsive and screenshot regression tests.
- [ ] Audit auth, conversation ownership, workspace isolation and voice session authorization.
- [ ] Audit microphone permission, audio upload, WebSocket origin/ticket/replay protections and retention rules.
- [ ] Review dependency and secret exposure.
- [ ] Run and inspect exact-head CI.
- [ ] Fix all actionable failures and rerun affected checks.

## Phase 6 — Integration readiness
- [ ] Prepare a reviewed PR from this branch to development.
- [ ] Report exact branch head, test results, visual evidence and known limitations.
- [ ] Wait for explicit owner approval before any merge.
- [ ] Keep main untouched pending local acceptance and separate release approval.

## Environment limitation
A local `git ls-remote` attempt failed because this execution environment could not resolve `github.com`. Until a working checkout and browser/test runner are available, do not claim local validation or visual-regression completion.
