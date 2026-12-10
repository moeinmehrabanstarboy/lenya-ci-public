# Assistant 4 browser QA

This directory contains a Vite-served fixture that mounts the real Inertia React AI page and its floating assistant shell, plus Playwright browser tests.

## Coverage

- Persian RTL rendering and responsive viewport bounds.
- Chat streaming, citation text rendering, and safe inert handling of untrusted citation content.
- Explicit user confirmation before server-side action approval and execution.
- Form draft save and server preview without accidental execution.
- Cancellation of an in-flight chat response.
- Push-to-talk permission denial, cancellation while permission is pending, and explicit release after recording.
- Keyboard Escape behavior and launcher focus restoration.
- axe WCAG 2.1 A/AA scans on the page and floating panel.

## Run

Install the application dependencies, then install the pinned browser QA dependencies and Chromium:

```bash
npm ci
npm install --no-save --package-lock=false playwright@1.65.2 @axe-core/playwright@4.14.1
npx playwright install --with-deps chromium
npm run dev -- --host 127.0.0.1 --port 4173
```

In another terminal:

```bash
npm run test:browser:assistant4
```

The test server URL can be overridden with `LENYA_AI_BROWSER_URL`.

The focused Assistant 4 validation workflow is registered on the `development` branch so GitHub can load it for pull-request events. The browser job also runs from the shared development `tests` workflow and checks out the exact PR head SHA.\n\nThe browser suite uses mocked API responses; it validates the actual React/Inertia interface and client behavior, not production AI model quality, server authorization, or real Persian ASR/TTS quality. Those remain separate integration and hardware acceptance gates.
