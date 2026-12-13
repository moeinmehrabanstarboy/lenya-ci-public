# Juliet — Changelog

## Mission resume and implementation validation

- Recovered the current Juliet branch head and compared it with development before continuing.
- Confirmed the branch already contained the dashboard shell, Text Chat, Voice Message, Live Voice integration, persisted private assistant audio, SVG mouth animation and browser regression coverage; preserved that implementation.
- Inspected the latest failed workflow run (49059115620). Frontend, TypeScript, production build, MySQL 8.4 voice persistence and private voice access checks had passed; the browser test failed because the Voice Message mode locator matched both the mode switch and microphone button.
- Corrected the Playwright selectors with exact accessible-name matching in tests/Browser/Juliet/ai-experience.visual.mjs.
- Fix commit: 20acd12f92c4146965ed62c42989f2449fa5fcad (test(juliet): disambiguate voice mode locator).
- Successful validation run: https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/49074131668.
- All four jobs passed: private voice persistence/access isolation, MySQL 8.4 voice persistence/ownership, frontend quality/TypeScript/UI contracts/production build, and the authenticated 1680×936 browser/visual regression.
- Browser interaction tests passed for Text, Voice Message and Live Voice; responsive assertions passed at 1024×768 and 390×844.
- Visual regression evidence reports SSIM 0.99945 against the ≥0.98 target; no browser runtime errors were collected.
- Captured reference/current screenshots, overlay, difference image, geometry and comparison report; uploaded artifact 16659487322 and committed the evidence in bb19001703bf0d6e6730d49122a7fcb32a84893b.
- Source-level review confirmed API session authentication/throttling, conversation-scoped access checks, completed-assistant-message restriction, private-disk storage, hidden storage metadata and private/no-store replay headers.
- Reconciled STATUS, TASKS, ROADMAP, TEST-REPORT and VISUAL-REGRESSION-REPORT with the verified implementation and CI results.
- development remains at 1a055fb3b576d4f8981b8d3f47810f20e152dc8a; main remains at e8a458e96ed9d49595469aaa0a87c5961a044729. Neither branch was changed.
- Remaining: real local ASR/TTS/WebSocket/Ollama runtime verification, broader workspace/tenant and live-session security audit, real-device performance profiling, and preparation of the owner-reviewed PR. No merge has been performed.
