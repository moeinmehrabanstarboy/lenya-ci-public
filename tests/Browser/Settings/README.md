# Settings Browser QA

This browser suite mounts the real Profile, Appearance and Security Inertia pages with a deterministic mock fixture.

## Coverage
- Settings navigation, active-route semantics, Persian language and RTL direction.
- Profile name/email/password direction and the account-deletion capability state supplied by the fixture.
- Delete-account confirmation without submitting the destructive form.
- Light, Dark and System appearance selection.
- Keyboard access to password visibility.
- Active-session display, current-session protection, remote-session revocation and global sign-out form structure.
- Passkey removal confirmation and registration form visibility.
- Mocked 2FA recovery-code reveal/hide state and mock QR setup-to-OTP flow, without submitting confirmation.
- Screenshot artifacts for Profile, Appearance, Security, 2FA setup/recovery and OTP-filled states.
- Phone, tablet and desktop horizontal-overflow checks.
- Serious/critical axe-core WCAG 2.1 A/AA violations.

## Safety
The fixture uses mock props and an isolated SQLite install in CI. Tests only open dialogs, expand details, switch appearance and inspect form attributes. They do not submit any form, register or delete a passkey, enable/disable 2FA, revoke a session or delete an account. The test runner also fails if it observes a POST, PUT, PATCH or DELETE request. The 2FA setup/recovery scenarios use fixed demo-only data and no live credentials or route calls.

## Run
The dedicated GitHub Actions workflow installs Playwright and axe temporarily without changing the lockfile. With those dependencies installed and Vite serving the repository:

```bash
npm run test:browser:settings
```
