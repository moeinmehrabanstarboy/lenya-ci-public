# FAKI — Technical and Visual Decisions

## Product identity
- Lenya remains the product and brand name.
- FAKI (فاکی) is the Lenya AI assistant persona.
- Keep Lenya branding; use FAKI for assistant identity and status copy.

## Runtime UI architecture
- The approved 1680×936 screenshot is a documentation/comparison reference only. Never render it in the runtime page as an image, background or overlay.
- Build the sidebar, menu labels, icons, cards, assistant stage, speech bubble, mode dock and conversation panel as actual React/HTML/CSS/SVG.
- Real controls must remain visible, keyboard reachable and stateful. Screenshot-positioned invisible hotspots and transparent labels are prohibited.
- Match the measured desktop frame and three-column geometry while keeping responsive tablet/mobile behavior without horizontal overflow.
- SSIM may be stored as diagnostic evidence only. It must not be used to approve screenshot-backed UI or replace DOM, accessibility, interaction, geometry and runtime-error tests.

## Architecture and behavior
- Reuse the integrated React/Laravel AI experience and existing API contracts.
- Preserve Text Chat, Voice Message and turn-based Live Voice.
- Hide transcript/reply text from the visible chat content in audio modes; preserve private audio history.
- Preserve authentication, conversation ownership, user/tenant/workspace scope, signed WebSocket tickets, origin and replay protection.
- Preserve local-first Ollama, ASR, TTS, RAG and citations. Do not add a paid/external AI provider.
- Keep audio-driven mouth animation; no permanent idle movement.

## Scope control
- No unrelated business-dashboard, finance, Growth or workspace refactor.
- No parallel backend/runtime architecture.
- Do not remove or weaken tests to obtain a green workflow.
- No force-push, history rewrite, branch deletion or direct change to main.
