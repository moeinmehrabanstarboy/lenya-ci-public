# FAKI — Canonical Visual Reference Specification

## Source identity and integrity

- Source: the exact user-approved Lenya AI dashboard image.
- Format: WebP.
- Natural dimensions: 1680×936 pixels.
- Aspect ratio: 35:19.
- Existing canonical source path: `docs/ai-execution/juliet/lenya-ai-reference.webp` (preserve unchanged).
- FAKI reference path: `docs/ai-execution/faki/reference/lenya-ai-reference.webp`.
- Expected SHA-256: `58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e`.
- The FAKI copy must use the exact original Git blob; do not recompress, resize, redraw or replace it.

## Visual contract

- Three physical columns: left sidebar, central FAKI character stage, right conversation panel.
- Preserve the Lenya logo and wordmark as product branding. FAKI is the assistant's identity.
- Preserve the male human digital character, face, expression, crop, shoulders, lighting, binary-data effect and central scene.
- Preserve the deep navy, electric blue, neon purple, cyan, white and green-status palette.
- Preserve frame edges, panel dimensions/positions, typography, Persian RTL content, iconography, wave, microphone and bottom controls.
- Keep the established desktop viewport at 1680×936, browser zoom 100%, DPR 1.

## Inherited measured geometry

Previous authenticated Playwright validation measured these element bounds at 1680×936:

| Element | X | Y | Width | Height |
|---|---:|---:|---:|---:|
| Frame | 0 | 0 | 1680 | 936 |
| Sidebar | 0 | 0 | 286 | 936 |
| Character stage | 286 | 0 | 999 | 936 |
| Conversation panel | 1285 | 0 | 395 | 936 |

This is inherited geometry evidence. FAKI must recapture and verify it on its own exact commit.

## Acceptance

- SSIM is recorded as informational comparison evidence only; it must not reward a baked-in screenshot or be used as the UI acceptance gate.
- Acceptance is based on actual DOM controls, keyboard focus, functional navigation, exact panel geometry, responsive behavior and runtime errors.
- Primary viewport: 1680×936, DPR 1.
- Main element position tolerance: ≤3px.
- Main frame/border tolerance: ≤2px.
- Generate reference.png, current.png, overlay.png, difference.png and comparison-report.md under `docs/ai-execution/faki/visual-regression/`.
- Do not mark visual acceptance passed solely from an SSIM score. The workflow must prove the live React DOM structure and navigation interactions.

## Color and layout notes

- The three panels must remain in their physical reference order; RTL text alignment must not reorder the panels.
- The reference image is comparison-only. Never render it inside the runtime application, as an image element, CSS background, or visual overlay.
- Build the sidebar, menu labels, icons, cards, assistant speech bubble, mode controls and conversation panel as real React/HTML/SVG elements styled with CSS.
- Use React state for selected navigation, active conversation mode and panel visibility. Keep the approved reference asset unchanged in this documentation directory.
- Responsive reflow is permitted below desktop sizes, but it must not replace the character or introduce horizontal scrolling.
