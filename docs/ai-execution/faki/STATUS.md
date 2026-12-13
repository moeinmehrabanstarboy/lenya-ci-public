# FAKI — Lenya AI Experience Status

- **Mission:** Continue the existing Lenya AI dashboard as FAKI, preserving the approved reference and all current capabilities.
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Working branch:** `feature/lenya-ai-experience-faki`
- **Integration target:** `development`
- **Release branch:** `main` (must remain untouched)
- **Verified branch base:** `15092388a9464a4b58dc6d9e97e67c75087ace08`
- **Mission date:** 2026-12-13

## Current status

- **Progress: 42% (repository audit, governance, reference preservation, FAKI identity and regression harness).** Exact-head validation remains pending.
- **Current phase:** FAKI identity integrated; FAKI-specific frontend/browser checks and Actions workflow committed.
- **FAKI branch:** created from the exact `development` HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`.
- **Prior implementation:** the visual shell, the three interaction modes, private voice history and avatar audio behavior are already present in `development` from merged PR #132. FAKI must validate the inherited implementation and apply the new assistant identity without rebuilding it unnecessarily.
- **Previous Juliet PR:** #132 is closed and merged into `development` at merge commit `df0bf1158ffca5f848de782b65c7e256fe200f73`.
- **Historical Juliet source branch:** `feature/lenya-ai-experience-juliet` is 49 commits behind current `development` and 0 commits ahead at the time of this audit. It is historical; do not continue on it.
- **Exact FAKI-head tests:** not yet run; the first FAKI implementation commit is `5987c62f195792c7a57b17e80cfb88590d929b82`.
- **Local WAMP/Ollama/RAG acceptance:** not yet run in this environment.
- **main:** not modified.

## Implemented in the inherited development baseline (not yet revalidated on a FAKI commit)

- Reference-based 1680×936 desktop composition, sidebar, central character stage and conversation panel.
- Existing Text Chat, Voice Message and turn-based Live Voice integration.
- Hidden transcript/text behavior in audio modes.
- Private assistant audio history and access checks.
- SVG mouth overlay driven by assistant playback audio analysis.
- Responsive layout and reduced-motion handling.
- Previous Juliet visual report: SSIM 0.99945 at 1680×936; tablet/mobile overflow checks passed.
- Previous CI evidence is historical evidence from PR #132 and its source HEAD, not a claim that the FAKI branch has passed those jobs.

## FAKI work remaining

1. Run the FAKI-specific frontend, TypeScript, formatter, browser, visual and MySQL workflow on the exact branch head.
2. Fix any failing checks and rerun them; inspect the actual SSIM and browser evidence.
3. Run relevant full Laravel/security/dependency regressions and record exact-head workflow IDs.
4. Confirm local WAMP, microphone, Ollama Qwen, RAG/citations and device performance with owner-side acceptance; these remain unverified here.
5. Review the exact diff, open a PR to `development`, and merge only after the required checks pass.
6. Keep `main` untouched until local acceptance and separate release approval.

## Git and commits

- Initial base: `15092388a9464a4b58dc6d9e97e67c75087ace08`.
- Initial working tree: branch was created at the base; no FAKI commit existed at status initialization.
- Bootstrap commit: `e9e9381c0dde992a6c0a249f4a3692e911de6038` (governance, required docs and exact reference blob).
- Implementation commit: `5987c62f195792c7a57b17e80cfb88590d929b82` (FAKI identity, tests and dedicated workflow).
- FAKI exact-head validation is pending.
- No force-push, branch deletion, history rewrite or main-branch change is authorized.

## Blockers / limitations

- GitHub repository APIs are available for repository inspection and commits.
- Local Windows/WAMP services, the owner's Ollama model, local audio devices and actual laptop CPU/memory profiling are not accessible through the repository connection. These must not be reported as passed based on CI.
