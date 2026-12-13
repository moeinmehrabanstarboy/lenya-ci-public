# Juliet — Visual Regression Report

## Result

- Status: **PASS — visual target met**.
- Workflow: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49074131668
- Tested application commit: 20acd12f92c4146965ed62c42989f2449fa5fcad.
- Evidence commit: bb19001703bf0d6e6730d49122a7fcb32a84893b.
- Reference: docs/ai-execution/juliet/lenya-ai-reference.webp.
- Format / dimensions / size: WebP, 1680×936, 274,366 bytes.
- Reference SHA-256: 58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e.
- Browser viewport: 1680×936.
- Device pixel ratio: 1.
- SSIM: **0.99945**.
- Required target: ≥0.98.
- Difference from target: 0.01945 above threshold.

## Measured browser layout

| Element | X | Y | Width | Height |
|---|---:|---:|---:|---:|
| Frame | 0 | 0 | 1680 | 936 |
| Sidebar | 0 | 0 | 286 | 936 |
| Character stage | 286 | 0 | 999 | 936 |
| Conversation panel | 1285 | 0 | 395 | 936 |
| Mode dock | 463 | 817 | 384 | 70 |
| Reference background | 0 | 0 | 1680 | 936 |

The Playwright browser assertions confirmed the expected viewport and measured region bounds. The captured page and supplied reference were opened side by side for visual inspection.

## Interaction and responsive checks

- Text, Voice Message and Live Voice mode controls are independently selectable.
- Voice Message hides the text composer and its transcript presentation.
- Live Voice transcript review blocks are restricted to text mode.
- Tablet viewport 1024×768: no horizontal document overflow; primary UI regions present.
- Mobile viewport 390×844: no horizontal document overflow; primary UI regions present.
- Browser runtime error collection: empty array.

## Evidence files

All listed evidence is committed under this directory:
- reference.png
- current.png
- overlay.png
- difference.png
- geometry.json
- browser-errors.json
- comparison-report.md

The successful workflow also uploaded the juliet-ai-visual-regression artifact (ID 16659487322).

## Interpretation

The static reference base and interactive application overlays achieve the required visual similarity at the controlled desktop viewport. SSIM is not a substitute for functional, accessibility, typography or real-device evaluation. Tablet/mobile checks establish basic layout/no-horizontal-overflow contracts, not exhaustive device certification.
