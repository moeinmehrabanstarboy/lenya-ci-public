# FAKI — Test Report

## FAKI branch validation status

No FAKI implementation commit has yet been validated at this checkpoint. Exact-head test results must be added after FAKI naming, browser tests and workflow are committed.

## Inherited baseline evidence from merged PR #132

The following results were reported for the previous Juliet source branch before its merge to development. They are useful baseline evidence, not proof that the FAKI branch or future FAKI commits pass:

- Tested code HEAD: `5cf34b62c245776b22a713f6181d057ff26307a`.
- Documentation follow-up HEAD: `e4c8d2dde4dc94ca218c4adea8d3be257e552757`.
- PR #132: merged into `development` at `df0bf1158ffca5f848de782b65c7e256fe200f73`.
- Visual regression: SSIM 0.99945 at 1680×936, DPR 1.
- Previous UI contracts: 18/18 passed.
- Legacy frontend contracts: 294/294 passed.
- SQLite suite: 1,176 tests, 9,795 assertions, 13 skipped.
- MySQL 8.4 suite: 1,175 tests, 9,265 assertions, 1 skipped; rollback/reapply passed.
- Private voice access/persistence and authenticated browser workflows passed.
- Composer and npm audits reported zero vulnerabilities.
- A real Piper/Faster-Whisper WebSocket test reported WER 0.333 against the then-stated ≤0.55 threshold.

Historical workflow IDs associated with the previous validation: 49116308037, 49116308092, 49116308103, 49116308110, 49116308125, 49116789281, 49116308171, 49116308086, 49117789096 and 49117789195.

## FAKI exact-head test matrix

| Area | Required command/workflow | Result |
|---|---|---|
| Frontend formatter / static checks | FAKI workflow | NOT RUN |
| TypeScript | FAKI workflow | NOT RUN |
| FAKI identity and mode contracts | `node --test tests/Frontend/Faki/experience-shell.test.mjs` | NOT RUN |
| Production build | `npm run build` | NOT RUN |
| Browser / responsive | FAKI Playwright workflow | NOT RUN |
| Visual SSIM | 1680×936, DPR 1, target ≥0.98 | NOT RUN |
| Voice persistence / private access | MySQL 8.4 | NOT RUN |
| Tenant / workspace / ticket security | Relevant existing test suites | NOT RUN |
| Dependency audit | Composer and npm | NOT RUN |
| Local WAMP / microphone / Ollama / RAG | Owner's machine | NOT RUN |

## Limitations

GitHub-hosted tests cannot certify the owner's local WAMP service, microphone permissions, Ollama Qwen model, local RAG/citations or physical-device CPU/memory. These must be checked locally and must remain marked as unverified until the owner runs the acceptance procedure.


## FAKI-specific regression sources added (execution pending)

- `tests/Frontend/Faki/experience-shell.test.mjs`: asserts FAKI persona/Lenya brand distinction, three modes, transcript-hidden audio behavior, responsive CSS and the exact reference-image SHA-256.
- `tests/Browser/Faki/ai-experience.visual.mjs`: preserves the 1680×936 DPR 1 geometry assertions and 1024×768 / 390×844 no-horizontal-overflow checks; verifies the FAKI welcome greeting.
- `.github/workflows/faki-ai-experience.yml`: adds FAKI branch-specific frontend, TypeScript/build, Playwright, private voice persistence/access, and MySQL tests, plus SSIM generation.
- These files have been committed at `5987c62f195792c7a57b17e80cfb88590d929b82`; tests have **not yet run** on that SHA.
