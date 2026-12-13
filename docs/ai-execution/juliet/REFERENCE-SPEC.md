# Lenya AI — Reference Specification

## Source identity
- Original image is the approved Lenya AI dashboard reference supplied by the user.
- File format: WebP.
- Natural dimensions: 1680×936.
- File size in repository: 274,366 bytes.
- SHA-256: `58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e`.
- Canonical reference asset path: `docs/ai-execution/juliet/lenya-ai-reference.webp`.
- Asset status: committed and verified against `REFERENCE-CHECKSUM.txt`.

## Visual contract
- The supplied image is the approved final product design.
- Preserve the original character identity, face, expression, crop, shoulder amount, color palette, lighting, composition, panel positions, navigation and controls.
- Primary visual baseline: 1680×936 viewport, browser zoom 100%, DPR 1.
- Capture the page in its idle state for the primary reference comparison.
- Capture interaction states separately; animation and waveform changes are allowed only when their corresponding interaction is active.

## Geometry record
No pixel coordinates or dimensions are declared until the original image has been decoded and measured by the visual tooling. Do not fill this section with estimates.

## Visual acceptance targets
- Main panel and character anchor positions: initial target ≤3 CSS px from measured reference.
- Major element dimensions: initial target ≤3 CSS px.
- Panel boundaries: initial target ≤2 CSS px.
- SSIM target ≥0.98 for controlled, same-browser screenshot comparisons.
- Analyze font rasterization, anti-aliasing and browser rendering separately. Do not use global SSIM to conceal a visible layout mismatch.

## Required evidence
- Original reference asset committed unchanged.
- `reference.png`, `current.png`, `overlay.png`, `difference.png`.
- A report listing measured geometry, differences, corrections and final outcome.

## Integrity
Recomputed SHA-256 from the repository binary and confirmed an exact match with `REFERENCE-CHECKSUM.txt`. The original file was not rewritten, recompressed or replaced. Never overwrite the original with a compressed derivative.
