# Juliet — Approved Decisions

## Product and visual source of truth
- The user-provided Lenya AI dashboard image is the final visual authority, not loose inspiration.
- Preserve the face, character identity, composition, colors, layout, panel placement, visual hierarchy and major graphic treatment.
- Desktop reference viewport is 1680×936 at 100% browser zoom and DPR 1.
- Responsive layout may reflow for smaller screens, but may not alter the character identity or visual language.

## Interaction modes
- Text Chat: normal visible text exchange.
- Voice Message: user transcript hidden; assistant answer text hidden; assistant response audio remains playable in conversation history.
- Live Voice: turn-based two-way audio in the first version; no transcript or answer text shown.
- Do not require interruption/barge-in in the first version. Preserve existing behavior behind the existing infrastructure and do not expand scope without evidence.
- The avatar remains present in all three modes.

## Rendering and animation
- Use an optimized static image base plus SVG/CSS for small moving parts and effects.
- No heavy 3D engine or perpetual idle animation.
- Use Web Audio API only while analyzing actual output playback.
- Stop animation/audio analysis and release media resources when no longer needed.
- The avatar's visible mouth changes must not distort or redesign the approved reference face.

## Architecture preservation
- Reuse existing Laravel APIs, chat/history persistence, local ASR/TTS, WebSocket voice transport, auth, authorization and workspace isolation.
- Do not create a parallel AI backend or new provider path.
- No paid API or assumed credentials.
- No unrelated AI tools, memory, operations, dashboard or business feature development in this workstream.

## Branch policy
- All work: `feature/lenya-ai-experience-juliet`.
- Base: owner-verified `development` HEAD at branch creation.
- PR target: `development`.
- Never change `main`; no merge without explicit owner approval.
- Never delete, force-push, rename or rewrite existing branches.

## Validation policy
- Development proceeds in feature-first order; comprehensive security and regression audit occurs after feature implementation.
- Visual similarity is evidenced with screenshots, overlays and difference reports, not self-assessment.
- Numerical thresholds are initial targets, not proof by themselves: tune only to account for known browser/font rasterization variance and document every exception.
- Report only checks actually run on the exact commit being discussed.