# Universal Scanner Browser QA

This Playwright suite mounts the real universal-scanner dialog in an isolated
browser fixture. It covers:

- USB/Bluetooth HID keyboard-wedge scans with duplicate increments and a
  multi-product queue.
- Pause/resume fencing so scans received while paused never reach the resolver.
- Apply-to-draft behavior without posting an inventory, purchase or sales
  mutation.
- Lazy camera acquisition, pause-time track release and close-time cleanup using
  Chromium's fake media device.
- Mobile and desktop overflow checks and serious/critical Axe WCAG 2.1 A/AA
  checks.

The resolver is a Playwright route stub scoped to the fixture. The harness
stores the applied queue in local React state only. It never uses an authenticated
Lenya API or writes business data. Camera tests use Chromium's built-in fake
device and never access a physical camera.

Run after installing the temporary browser QA dependencies and Chromium:

```bash
npm run test:browser:scanner
```
