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

- SSIM target: ≥0.98.
- Primary viewport: 1680×936, DPR 1.
- Main element position tolerance: ≤3px.
- Main frame/border tolerance: ≤2px.
- Generate reference.png, current.png, overlay.png, difference.png and comparison-report.md under `docs/ai-execution/faki/visual-regression/`.
- Do not mark the visual target passed until the FAKI workflow records an actual score.

## Color and layout notes

- The three panels must remain in their physical reference order; RTL text alignment must not reorder the panels.
- Use the reference image as the visual source and retain the existing interactive overlays.
- Responsive reflow is permitted below desktop sizes, but it must not replace the character or introduce horizontal scrolling.
