# Juliet — Visual Regression Report

- Viewport: 1680×936
- Browser DPR: 1
- Reference: docs/ai-execution/juliet/lenya-ai-reference.webp
- Current screenshot: docs/ai-execution/juliet/visual-regression/current.png
- SSIM: **0.99945**
- Initial target: ≥0.98
- Result: TARGET MET

## Measured layout

~~~json
{
  "viewport": {
    "width": 1680,
    "height": 936,
    "devicePixelRatio": 1
  },
  "elements": {
    "frame": {
      "x": 0,
      "y": 0,
      "width": 1680,
      "height": 936
    },
    "sidebar": {
      "x": 0,
      "y": 0,
      "width": 286,
      "height": 936
    },
    "stage": {
      "x": 286,
      "y": 0,
      "width": 999,
      "height": 936
    },
    "chatPanel": {
      "x": 1285,
      "y": 0,
      "width": 395,
      "height": 936
    },
    "modeDock": {
      "x": 463,
      "y": 817,
      "width": 384,
      "height": 70
    },
    "reference": {
      "x": 0,
      "y": 0,
      "width": 1680,
      "height": 936
    }
  }
}
~~~

## Evidence

- reference.png
- current.png
- overlay.png
- difference.png

SSIM is reported as evidence and does not replace visual inspection of panel geometry, character crop, typography and controls.
