# FAKI — Lenya AI Experience Status

## Current authoritative checkpoint — 2026-12-13

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Branch:** `feature/faki-dynamic-react-interface`
- **PR:** [#145 — replace screenshot shell with interactive React UI](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/145)
- **PR state:** Open, Draft, mergeable. Integration target: `development`.
- **Validated branch HEAD:** `b6706777aada6572628d6b031bbe6724c7533491`
- **Development HEAD:** `b9a4b3f635aa04f77ce4ef4f700ce9f7ab8b3738`
- **Branch comparison:** 53 commits ahead, 0 behind.
- **Main HEAD:** `e8a458e96ed9d49595469aaa0a87c5961a044729` — unchanged.

## Implementation result

- The runtime `/ai` page no longer renders the full-page reference screenshot or uses it as a CSS background/overlay.
- Sidebar branding, all four menu entries, navigation icons, cards, assistant speech bubble, mode dock and chat panel are React/HTML/CSS/SVG elements.
- Assistant, Tools, Memory/Knowledge and Automation navigation uses real React state and functional panels. Settings routes to the existing appearance settings page.
- Tools are loaded from the authenticated permission-filtered API. The server remains the authority for user, tenant, workspace and role access.
- Automation separates write operations and preserves preview → explicit approval → execute. Showing a tool never executes it.
- Authorized form templates and the existing draft/preview/approval lifecycle are retained.
- Workspace/scope changes invalidate old tool and form requests. Catalogue state is cleared before paint and stale asynchronous responses are ignored.
- Text Chat, Voice Message and Live Voice behavior, hidden audio transcripts, private voice persistence and audio resource cleanup remain intact.
- The form-panel loading regression is fixed: fetching the form catalogue no longer re-runs the navigation effect and closes the panel.

## Exact-head CI evidence

All listed results below were completed successfully against `b6706777aada6572628d6b031bbe6724c7533491`:

| Workflow | Run | Result |
|---|---:|---|
| FAKI AI Experience Validation | 49179006153 | Passed: frontend, TypeScript, formatter, contracts/build, desktop/tablet/mobile browser, MySQL 8.4 voice persistence and private audio isolation |
| Juliet AI Experience Validation | 49179006122 | Passed: frontend, DOM browser, responsive layout, MySQL 8.4 and private audio ownership |
| General tests | 49179006129 | Passed: full SQLite suite, migrations, frontend/static quality, OpenAPI, contracts and production build |
| Real AI browser validation | 49179006155 | Passed: authenticated Laravel browser, API/SSE and real form/action preview → approval → execute |
| Operations MySQL | 49179006231 | Passed: full MySQL 8.4 Laravel suite and migration rollback/reapply |
| Assistant 2 validation | 49179006193 | Passed |
| Assistant 4 validation | 49179006163 | Passed |
| Assistant 1 non-Moadian review | 49179006208 | Passed |
| Payment gateway | 49179006119 | Passed |
| Persian voice validation | 49179006142 | Passed |
| Dependency/security audit (push-triggered) | 49179002636 | Passed |

The PR-level security workflow was skipped while PR #145 remained Draft. The dedicated push-triggered audit above passed; after marking the PR Ready, confirm the PR-level audit also completes successfully before merge.

## Remaining release gates

1. Mark PR #145 Ready for review so the PR-level dependency/security audit runs.
2. Confirm that audit succeeds on the same head and re-check that the branch has 0 commits behind `development`.
3. Review the final changed-file list and merge PR #145 into `development` only after all gates pass.
4. Keep `main` unchanged pending owner-machine acceptance.
5. Owner-machine acceptance remains outstanding: Windows/WAMP, microphone permissions, local Ollama/Qwen, Persian speech behavior, RAG/citations and laptop CPU/memory profiling.

## Safeguards

- No force-push, history rewrite, branch deletion or direct change to `main`.
- Preserve the original FAKI branch, Juliet branch and all other feature branches.
- Use a normal PR merge into `development`; do not merge to `main`.
