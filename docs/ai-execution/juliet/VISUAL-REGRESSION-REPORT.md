# Juliet — Visual Regression Report

## Current state
- Status: NOT STARTED.
- Reference: known at 1680×936; original binary not yet committed to the branch.
- Current page screenshot: not captured.
- Overlay: not generated.
- Pixel difference / heatmap: not generated.
- SSIM: not measured.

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

No visual acceptance claim may be made until these artifacts exist and have been inspected.