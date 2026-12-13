# Lenya AI — Reference Specification

## Source identity

- Original image is the approved Lenya AI dashboard reference supplied by the user.
- File format: WebP.
- Natural dimensions: 1680×936.
- File size in repository: 274,366 bytes.
- SHA-256: 58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e.
- Canonical reference asset path: docs/ai-execution/juliet/lenya-ai-reference.webp.
- Asset status: committed and verified against REFERENCE-CHECKSUM.txt.

## Visual contract

- The supplied image is the approved final product design.
- Preserve the original character identity, face, expression, crop, shoulder amount, color palette, lighting, composition, panel positions, navigation and controls.
- Primary visual baseline: 1680×936 viewport, browser zoom 100%, DPR 1.
- Capture the page in its idle state for the primary reference comparison.
- Capture interaction states separately; animation and waveform changes are allowed only when their corresponding interaction is active.

## Measured browser geometry

The authenticated browser run measured the implemented page at 1680×936, DPR 1. These are browser element bounds captured by Playwright, not estimated pixel coordinates:

| Element | X | Y | Width | Height |
|---|---:|---:|---:|---:|
| Frame | 0 | 0 | 1680 | 936 |
| Sidebar | 0 | 0 | 286 | 936 |
| Character stage | 286 | 0 | 999 | 936 |
| Conversation panel | 1285 | 0 | 395 | 936 |
| Mode dock | 463 | 817 | 384 | 70 |
| Reference background | 0 | 0 | 1680 | 936 |

Full captured geometry is stored in visual-regression/geometry.json. This records the browser layout; it does not claim independent computer-vision segmentation of the source image.

## Visual acceptance result

- Workflow: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49074131668.
- Screenshot size: 1680×936.
- Device pixel ratio: 1.
- SSIM: 0.99945.
- Acceptance target: ≥0.98.
- Result: TARGET MET.
- Current, reference, overlay and difference images are preserved under visual-regression/.

## Required evidence

- Original reference asset committed unchanged.
- reference.png, current.png, overlay.png, difference.png.
- geometry.json and browser-errors.json.
- comparison-report.md with the measured SSIM and viewport geometry.

## Integrity

Recomputed SHA-256 from the repository binary and confirmed an exact match with REFERENCE-CHECKSUM.txt. The original file was not rewritten, recompressed or replaced. Never overwrite the original with a compressed derivative.
