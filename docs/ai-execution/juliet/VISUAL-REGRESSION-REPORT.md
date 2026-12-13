# Juliet — Visual Regression Report

## Current state
- Status: NOT STARTED.
- Reference: committed in the canonical path and integrity-verified.
- Reference details: WebP, 1680×936, 274,366 bytes, SHA-256 `58be93d7027d515690a7dc1d6c64fd6f3ea4afcbe5e3b8713837b40015c9d77e`.
- Current page screenshot: not captured.
- Overlay: not generated.
- Pixel difference / heatmap: not generated.
- SSIM: not measured.
- Geometry specification: not measured; no pixel coordinates are guessed.

## Required procedure
1. Load the committed original reference.
2. Capture `/ai` at 1680×936, 100% zoom, DPR 1 in the same pinned browser.
3. Align viewport, scroll position, font loading and application state.
4. Generate overlay and absolute pixel-difference image.
5. Measure SSIM and geometry differences.
6. Classify font/rasterization variance separately from layout variance.
7. Correct the largest visible differences first.
8. Repeat until all acceptance targets are met.
9. Preserve every final artifact in this directory.

## Current blocker
Local Git access failed due DNS resolution of `github.com`. The application cannot be checked out or launched in the current execution environment, so current-page screenshots and automated comparisons have not been produced. No visual acceptance claim is made.
