# Flame AI Assistant — Development Checkpoint

**Updated:** 2026-12-16  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/flame-ai-assistant`  
**Base branch:** `development`  
**Verified base SHA:** `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`  
**Current code status:** implementation in progress; no PR opened; no merge performed.

## Assignment

Integrate the owner-approved transparent Glyph Flame into Lenya's global AI launcher and align the existing `/ai` experience and floating chat panel with that visual identity. The final reference asset is `glyph_flame_energy_orbit_gentle_wakeup.html`. Preserve its sleeping eyes, gentle wake/blinks, travelling orbit, delayed halo, glyph flame, color cycle, microphone and voice waves.

## Repository state verified before implementation

- Repository and write access verified through GitHub.
- Read `AGENTS.md`, `docs/coordination/branch-governance.md`, and the root development checkpoint.
- The previous FAKI AI experience already provides authenticated chat, local runtime status, tools, memory, conversation history, text, voice-message and live-voice flows. Reuse these contracts; do not create a second AI runtime.
- The global launcher is `resources/js/components/ai/assistant-host.tsx`; its chat panel is `assistant-floating-panel.tsx`.
- The full experience is `resources/js/components/ai/lenya-ai-experience.tsx` with styles in the matching `.css` file.
- The existing AI page uses `AssistantChat`, `AssistantComposer`, `useAiChat`, `usePushToTalk` and `useLiveVoice`.
- Branch governance was updated first on `development` to register this owner-assigned, narrowly-scoped workstream. Those commits are part of the branch base; no application code was changed on `development`.
- Created `feature/flame-ai-assistant` from the exact latest `development` HEAD after the governance updates. GitHub compare reported identical refs (0 ahead / 0 behind).
- `main` was not modified.

## Completed

- [x] Verified current GitHub repository, branch and root checkpoint.
- [x] Registered the exact owner-assigned branch and scope in `AGENTS.md` and `docs/coordination/branch-governance.md` on `development`.
- [x] Created `feature/flame-ai-assistant` from the verified latest `development`.
- [x] Inspected the existing launcher, floating chat, AI page, chat component, composer, and final flame source.

## In progress / next

1. Port the final canvas flame into a reusable React component with cleanup, responsive sizing, reduced-motion handling, keyboard interaction, transparent background and the original wake/orbit/halo/mic timing.
2. Replace only the actual AI launcher MessageCircle icon in `assistant-host.tsx`; keep other message icons untouched.
3. Connect the flame microphone control to the existing voice-message composer and preserve its explicit user-initiated microphone permission flow.
4. Redesign the floating panel around the flame while preserving the existing `AssistantChat` backend and history.
5. Replace the old character visual in `/ai` with the flame while retaining navigation, tools, memory, all three chat modes and workspace scope.
6. Connect the flame's visual state to actual runtime, chat, voice recording, processing and speaking status, rather than decorative timers.
7. Add focused frontend contract tests and perform repository-supported type/build/contract/browser checks. Record only commands actually run and their actual results.

## Files expected to change

- `resources/js/components/ai/flame-assistant-visual.tsx` (new)
- `resources/js/components/ai/assistant-host.tsx`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `resources/js/components/ai/lenya-ai-experience.tsx`
- `resources/js/components/ai/lenya-ai-experience.css`
- focused tests under `tests/Frontend` and/or `tests/Browser`
- this checkpoint and `docs/DEVELOPMENT_CHECKPOINT.md`

## Test and validation log

- GitHub branch comparison at creation: `development...feature/flame-ai-assistant` — identical, 0 ahead / 0 behind.
- Automated code tests: not yet run (implementation not yet started).
- Browser/WAMP manual verification: not run.
- Security review: pending.

## Constraints / safeguards

- All feature implementation and its recovery records stay on `feature/flame-ai-assistant`.
- Do not commit implementation directly to `development` or `main`.
- Do not alter unrelated FAKI work, other assistant branches, non-AI MessageCircle icons or AI backend contracts.
- Do not use paid/external inference services or commit credentials.
- No hidden microphone activation; audio capture begins only through the user's explicit control.
- Preserve all existing branch refs. No force-push, reset, rebase or history rewrite.
- Do not open or merge a PR unless the owner explicitly requests that next step. Never merge without explicit owner approval.
- Keep `main` untouched.

**Exact next action:** implement the reusable React flame component from the final HTML reference, then wire it into the existing launcher and chat status callbacks.
