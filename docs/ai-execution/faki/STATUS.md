# FAKI — Lenya AI Experience Status

- **Mission:** Continue the existing Lenya AI dashboard as FAKI, preserving the approved reference and all current capabilities.
- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Working branch:** `feature/lenya-ai-experience-faki`
- **Integration target:** `development`
- **Release branch:** `main` (must remain untouched)
- **Verified branch base:** `15092388a9464a4b58dc6d9e97e67c75087ace08`
- **Mission date:** 2026-12-13

## Current status

- **Progress: 22% (initial audit and branch/bootstrap phase).** This is not a completion estimate for the visual/product mission.
- **Current phase:** repository governance, reference preservation and durable recovery setup.
- **FAKI branch:** created from the exact `development` HEAD `15092388a9464a4b58dc6d9e97e67c75087ace08`.
- **Prior implementation:** the visual shell, the three interaction modes, private voice history and avatar audio behavior are already present in `development` from merged PR #132. FAKI must validate the inherited implementation and apply the new assistant identity without rebuilding it unnecessarily.
- **Previous Juliet PR:** #132 is closed and merged into `development` at merge commit `df0bf1158ffca5f848de782b65c7e256fe200f73`.
- **Historical Juliet source branch:** `feature/lenya-ai-experience-juliet` is 49 commits behind current `development` and 0 commits ahead at the time of this audit. It is historical; do not continue on it.
- **Exact FAKI-head tests:** not yet run.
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

1. Register FAKI branch authorization and maintain exact-scope governance.
2. Preserve an unchanged reference asset under `docs/ai-execution/faki/reference/`.
3. Set FAKI as the assistant identity while preserving Lenya branding.
4. Add FAKI frontend and browser assertions for identity, three modes, hidden voice transcripts, responsive geometry and reference integrity.
5. Add FAKI-specific CI, including MySQL voice persistence/private access and visual regression.
6. Run exact-HEAD tests and security checks; fix all failures.
7. Open a PR to `development` and merge only after acceptance checks pass.
8. Keep `main` untouched; owner-side local acceptance remains a separate release gate.

## Git and commits

- Initial base: `15092388a9464a4b58dc6d9e97e67c75087ace08`.
- Initial working tree: branch was created at the base; no FAKI commit existed at status initialization.
- FAKI commit history: update this section after each commit.
- No force-push, branch deletion, history rewrite or main-branch change is authorized.

## Blockers / limitations

- GitHub repository APIs are available for repository inspection and commits.
- Local Windows/WAMP services, the owner's Ollama model, local audio devices and actual laptop CPU/memory profiling are not accessible through the repository connection. These must not be reported as passed based on CI.
