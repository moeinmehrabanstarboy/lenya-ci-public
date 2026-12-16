# Flame AI Assistant — Local Testing Handoff

Date: 2026-12-16

## Source revision

- Branch: `feature/flame-ai-assistant`
- Code HEAD: `f7da6c89209de9df0199fb38cb858c061cdafecf`
- Base: `development` at `f09302e96c3c4c9c4998e4ff9d6117b58664fc75`
- PR: #159, Draft, open, not merged.
- No feature changes were made directly to `development` or `main`.

## Latest UI refinements — 2026-12-16

- Flame enlarged slightly; launcher orbit and microphone spacing improved at desktop and mobile widths.
- Flame eyes redrawn as a balanced mirrored pair with a more natural position, consistent highlights and visible sleepy lids.
- Floating FAKI window now portals to `document.body` above the application chrome, dims/blurs the background and stays centered on phones.
- Dialog locks page scroll, closes with Escape/backdrop click and traps keyboard focus.
- Duplicate chat header removed only from the floating window; the full `/ai` page keeps its toolbar.
- Chat history area receives the available height; the composer starts as one line and grows to 176px before scrolling.



## Audio and live-voice color refinement — 2026-12-16

- The floating panel activates its own dark theme because the body-level portal is outside the app's original dark wrapper.
- Voice-message bubbles now use distinct blue user and dark-blue assistant surfaces; native audio players use dark controls.
- Voice-message microphone colors distinguish idle/listening (cyan), recording (rose) and transcription (violet).
- Live voice has a dark-blue stage with high-contrast labels and buttons: cyan ready/listening, rose recording, violet FAKI speaking/thinking. Transcript textarea and action buttons have explicit contrast styles.
- Latest code revision: `b8fc38b3c8ab7b29f351a71be2c824ec55eff8f9`. At last poll, tests run `49913667007` pending, operations-MySQL run `49913666832` queued and security run `49913666914` in progress. Browser, voice, FAKI visual/frontend and formatter workflows were still queued/in progress. No final pass is claimed.
- Local WAMP/browser color acceptance is still required.

## Delivered

- Transparent reusable Glyph flame with sleeping/waking eyes, blink sequence, travelling energy orbit, delayed halo and animated voice waves.
- Global floating launcher uses the flame on normal application pages; the full `/ai` page uses its integrated hero flame without a duplicate global launcher.
- Accessible open/close labels, Escape-close focus return and a named floating dialog.
- The floating panel and full `/ai` page reuse the existing authenticated `AssistantChat`, local AI runtime, history, tools, workspace scope, voice-message and live-voice flows.
- Flame microphone remains explicit user hold/release; no automatic or hidden recording.
- Status changes follow actual runtime, chat, transcription and live-voice state.
- Updated relevant AI/FAKI/Juliet frontend contracts, browser fixture and select contrast.

## Current validation status

- Earlier baseline `8454babd392c760ef2935af5949c37c0e141f234` had the passed checks listed below; those historical results do not prove this later UI refinement.
- Current UI code HEAD `f7da6c89209de9df0199fb38cb858c061cdafecf`: push-triggered tests run `49912909516` pending, operations-MySQL run `49912909557` queued, and security-audit run `49912909694` pending at the last check.
- An intermediate candidate exposed Oxfmt differences in changed AI files; those exact formatter changes were applied before the current HEAD. Fresh validation on this current HEAD is still required.
- Local WAMP/browser acceptance has not been performed.

## Earlier validation on baseline code HEAD

Passed:
- Full SQLite/static/frontend tests workflow: PHPUnit, receipt integrity, workflow regressions, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, build and loyalty regression.
- AI browser/accessibility validation, including browser-to-Laravel API and approval lifecycle.
- AI Core static/frontend and SQLite validation.
- AI Persian voice validation after retry: Piper-to-Whisper round trip, live WebSocket ASR/TTS and replay protection.
- WAMP AI setup contracts.
- Assistant 4 formatting validation.
- Assistant 1 non-Moadian SQLite validation.
- Security audit.
- FAKI frontend contracts, TypeScript/build and dedicated MySQL voice persistence checks.

Infrastructure / external caveats:
- Generic operations-MySQL and payment-gateway jobs failed before application tests at Docker container initialization (registry authentication/rate limiting); these are not code-test failures.
- Juliet AI validation's MySQL job hit the same container initialization problem; its frontend and visual jobs passed.
- FAKI responsive visual validation was still running at the last poll.
- Owner-side manual WAMP acceptance remains required, especially browser microphone permissions and the local Qwen/Ollama runtime.

## Get the branch on Windows WAMP

Run in PowerShell:

```powershell
Set-Location C:\\wamp64\\www\\lenya
git status --short
git fetch origin

$localBranch = git branch --list feature/flame-ai-assistant
if ($localBranch) {
    git switch feature/flame-ai-assistant
} else {
    git switch --track -c feature/flame-ai-assistant origin/feature/flame-ai-assistant
}

git pull --ff-only origin feature/flame-ai-assistant
git rev-parse HEAD

composer install --no-interaction
npm ci
npm run build
```

Only switch branches when `git status --short` is empty. Do not stash, reset or overwrite uncommitted local work as part of this handoff. No new database migration was introduced by this Flame UI work.

Start the application using the existing WAMP configuration (or `php artisan serve --host=127.0.0.1 --port=8000` when appropriate), then verify:
- `http://127.0.0.1:8000/dashboard` — floating Flame launcher.
- `http://127.0.0.1:8000/ai` — full AI experience.

## Current changed files

- `resources/js/components/ai/flame-assistant-visual.tsx`
- `resources/js/components/ai/flame-assistant-visual.css`
- `resources/js/components/ai/assistant-floating-panel.tsx`
- `resources/js/components/ai/assistant-floating-panel.css`
- `resources/js/components/ai/assistant-chat.tsx`
- `resources/js/components/ai/assistant-composer.tsx`
- `tests/Frontend/AI/flame-assistant-contract.test.mjs`
- Root and detailed checkpoints.

## Next action

Owner performs manual WAMP/browser acceptance with the actual local model and grants microphone permission. Keep PR #159 Draft and do not merge to `development` or `main` without explicit owner approval.
