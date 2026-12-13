# FAKI — Technical and Visual Decisions

## Product identity

- Lenya remains the product and brand name.
- FAKI (فاکی) is the name/persona of the Lenya AI assistant.
- Do not replace the Lenya logo/wordmark with FAKI.
- Use FAKI in the assistant's greeting, conversation header, spoken-status messages and accessible assistant labels.

## Visual source of truth

- The user-approved 1680×936 WebP is the single visual authority.
- Preserve original file bytes, dimensions, SHA-256, face, crop, shoulders, lighting, composition, color palette, panel geometry, typography and controls.
- Keep the existing Juliet source image in place; create a same-blob copy under the FAKI reference directory.
- The previous Juliet implementation uses the source image as its full-frame visual layer and accessible/interactive overlays for the working controls. Continue that pattern instead of rebuilding a separate visual composition.
- Desktop comparison target remains SSIM ≥0.98 at 1680×936, zoom 100%, DPR 1. Do not claim this threshold until FAKI exact-head evidence exists.

## Architecture and behavior

- Reuse the already-integrated React/Laravel AI experience and existing API contracts.
- Preserve Text Chat, Voice Message and turn-based Live Voice.
- Preserve the text-hidden behavior for audio modes and saved private audio history.
- Preserve authentication, conversation ownership, workspace/tenant scope, signed WebSocket tickets, origin and replay protection.
- Preserve local-first Ollama, ASR, TTS, RAG and citation integrations. No paid provider or external AI API is introduced.
- Keep SVG/CSS mouth animation driven by actual assistant output audio, with no permanent idle movement.

## Scope control

- No changes to unrelated business dashboards, workspaces, finance, Growth or other assistant workstreams.
- No broad backend/runtime refactor merely to rename the assistant.
- No removal or weakening of tests to obtain a green workflow.
- No force-push, branch deletion, history rewrite or direct change to main.
