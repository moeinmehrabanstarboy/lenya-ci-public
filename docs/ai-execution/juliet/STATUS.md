# Juliet — Lenya AI Experience Status

**Mission:** Deliver the approved Lenya AI experience on /ai with Text Chat, Voice Message and Live Voice.
**Repository:** moeinmehrabanstarboy/lenya-ci-public
**Working branch:** feature/lenya-ai-experience-juliet
**Integration target:** development
**Release branch:** main (must remain untouched)
**Development baseline:** 1a055fb3b576d4f8981b8d3f47810f20e152dc8a

## Current status

- **Progress: 90%.** The requested Persian live-ASR correction, legacy three-mode test alignment, and exact-HEAD security/browser/MySQL/CI validation are complete. Remaining work is owner-side local WAMP/Ollama/RAG acceptance and real-device resource/performance validation.
- **Validated code HEAD:** 5cf34b62c245776b22a713f6181d057ff26307a0 (2026-12-13).
- **PR:** #132 targets development, is ready for review, mergeable, and has no unresolved review threads. The owner has explicitly requested merge after the listed checks.
- **Latest real WebSocket ASR:** WER 0.333 against the acceptance limit of 0.55; final ASR completed in about 6.5 seconds. The direct Piper/Faster-Whisper sample set recorded WER 0.105.
- **Legacy UI contract suite:** 294/294 passed, including the updated Live Voice hidden-transcript contract. Juliet-specific contracts: 18/18 passed.
- **Security, authenticated browser/API, MySQL 8.4, and dedicated Juliet validation:** all completed successfully on the exact code HEAD.

## Implemented and validated

- The final Live Voice decode now processes the entire explicitly bounded PCM utterance instead of applying a second VAD trim that could discard final Persian syllables. VAD remains on low-latency partial decoding.
- The Whisper initial prompt is a concise domain vocabulary list; it no longer includes a long conversational hint that biased output toward repeated words.
- Final decoding uses the standard higher-accuracy beam profile; partial decoding retains its faster VAD path.
- Legacy Live Voice assertions now verify that recognized text remains hidden while Lenya replies. Text Chat continues to expose editable speech-to-text behavior, and Voice Message remains transcript-free.
- The /ai page retains Text Chat, Voice Message and Live Voice, authenticated conversation history, private audio replay, workspace authorization and audio-driven avatar mouth motion.
- Signed short-lived WebSocket tickets retain origin validation, HMAC verification, single-use replay protection, connection/session limits and controlled audio/TTS sizes.

## Exact-HEAD validation evidence

| Check | Result | Run |
|---|---:|---:|
| Real Piper + Faster-Whisper HTTP and WebSocket round trip | PASS; WER 0.105 direct, 0.333 WebSocket | 49116308037 |
| Full SQLite Laravel and frontend contract validation | PASS; 1,176 PHP tests, 9,795 assertions, 13 skipped; 294 frontend contracts passed | 49116308092 |
| Operations MySQL 8.4 full suite and migration rollback/reapply | PASS; 1,175 tests, 9,265 assertions, 1 skipped | 49116308103 |
| Authenticated browser/API and approval lifecycle | PASS | 49116308125 |
| Juliet frontend, private voice access, MySQL voice persistence and visual regression | PASS; all 4 jobs | 49116308110 |
| Dependency security audit | PASS; Composer and npm report 0 vulnerabilities | 49116789281 |
| Assistant 2 validation (quality, security, payment and MySQL) | PASS | 49116308171 |
| Memory/RAG validation | PASS | 49116308086 |

Visual comparison at 1680×936 / DPR 1 reports **SSIM 0.99945** (target ≥0.98). Desktop geometry remains 286px sidebar, 999px center stage and 395px chat panel; tablet 1024×768 and mobile 390×844 have no horizontal overflow.

## Repository and branch facts

- Juliet is 114 commits ahead and 0 behind the recorded development baseline at the validated HEAD.
- development remains at 1a055fb3b576d4f8981b8d3f47810f20e152dc8a before the PR merge.
- main remains at e8a458e96ed9d49595469aaa0a87c5961a044729 and has not been changed.
- No existing branch or PR was deleted, force-pushed, renamed or rewritten.

## Remaining work / limitations

1. Owner-side local WAMP acceptance of the actual microphone, local Faster-Whisper/Piper and WebSocket service remains distinct from GitHub-hosted CI validation.
2. Owner-side local Ollama Qwen inference, RAG retrieval and citation acceptance remain unverified in this environment.
3. CPU/memory profiling and repeated live microphone start/stop/interrupt cycles on the user's actual device remain unverified.
4. The automated security scope passed, including ticket origin/signature/expiry/replay checks and private/workspace audio authorization. A separate manual deployment review and broader penetration assessment are not claimed here.
5. The CI WER is measured against Piper-generated reference speech; it is not a guarantee of the same accuracy for every real speaker, microphone or acoustic environment.

## Checkpoint governance

- Keep the completed source changes on feature/lenya-ai-experience-juliet and integrate only through PR #132 into development.
- Do not merge to main; it remains untouched pending local acceptance and separate release approval.
- Preserve all existing branches, PR histories and reference assets.
