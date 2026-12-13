# FAKI — Lenya AI Experience Status

## Current state — merged into development (2026-12-13)

- **Repository:** `moeinmehrabanstarboy/lenya-ci-public`
- **Integration PR:** [#145 — replace screenshot shell with interactive React UI](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/145)
- **PR state:** Closed and merged.
- **Merge commit:** `bf685de07c0391f3892194845e40644ecc6695ce`
- **Validated feature head:** `a89266ea52d6cfa180e050edc9de14e048966de4`
- **Source feature branch:** `feature/faki-dynamic-react-interface` — preserved.
- **Integration branch:** `development`.
- **Release branch:** `main` — unchanged at `e8a458e96ed9d49595469aaa0a87c5961a044729`.

## Implementation

- Runtime `/ai` no longer renders a full-page reference screenshot or uses it as a CSS background/overlay.
- Sidebar, branding, menu icons, navigation entries, cards, assistant stage/speech bubble, mode dock and chat panel are real React/HTML/CSS/SVG.
- Assistant, Tools, Memory/Knowledge and Automation are stateful functional panels; Settings routes to the existing appearance settings page.
- Tools use the authenticated permission-filtered API. Server-side user, tenant, workspace and role authorization remains authoritative.
- Automation separates write operations and preserves preview → explicit approval → execute; merely listing a tool never executes it.
- Authorized form templates and the existing draft/preview/approval lifecycle are retained.
- Workspace/scope changes invalidate old tool and form requests. Old catalogue state is cleared before paint and stale asynchronous responses are ignored.
- Fixed the form-panel close race during catalogue loading.
- Text Chat, Voice Message and Live Voice behavior, hidden audio transcripts, private voice persistence and ownership isolation are retained.

## Pre-merge exact-head CI — feature head `a89266ea52d6cfa180e050edc9de14e048966de4`

| Workflow | Run | Result |
|---|---:|---|
| FAKI AI Experience Validation | 49180294529 | Passed |
| Juliet AI Experience Validation | 49180294443 | Passed |
| General tests / SQLite / static quality / contracts / build | 49180294548 | Passed |
| Real Laravel AI browser / action and form lifecycle | 49180312780 | Passed |
| Operations MySQL 8.4 | 49180294402 | Passed |
| Assistant 2 | 49180294515 | Passed |
| Assistant 4 | 49180294461 | Passed |
| Assistant 1 non-Moadian review | 49180294444 | Passed |
| Payment gateway | 49180294504 | Passed |
| Persian voice | 49180294516 | Passed |
| PR security audit | 49180294493 | Passed |
| Push security audit | 49180289495 | Passed |

## Post-merge verification — development merge commit `bf685de07c0391f3892194845e40644ecc6695ce`

| Workflow | Run | Result |
|---|---:|---|
| Dependency/security audit | 49181100633 | Passed |
| AI context-panel formatter | 49181100617 | Passed |
| Operations MySQL 8.4 / full Laravel suite | 49181100616 | Passed |
| Real AI browser and approval lifecycle | 49181100590 | Passed |
| Persian Piper/Whisper and WebSocket validation | 49181100602 | Passed |
| General SQLite/static/frontend/build and Qwen3.5 validation | 49181100583 | Passed |

## Remaining release work

Automated development integration is complete. Owner-machine acceptance remains outstanding:
- Windows/WAMP local environment.
- Browser microphone permissions and audio device behavior.
- Local Ollama/Qwen model behavior and laptop CPU/memory profiling.
- RAG source retrieval/citations and end-to-end owner acceptance.

Do not merge this work to `main` until the owner completes local acceptance and separately approves release.
