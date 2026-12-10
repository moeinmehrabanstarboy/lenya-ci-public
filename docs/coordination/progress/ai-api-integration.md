# AI API integration progress checkpoint

Source branch: coordinator/ai-api-integration
Base: development at 114676cdbe79107f31391b4c2a82cf210fccff53
Target: reviewed PR into development; never modify main.

## Owner-authorized scope

Implement ordered failover over explicitly configured free-tier API providers, while retaining Ollama for private/on-premise deployment. Preserve streaming, AI tool schemas, workspace isolation, memory, knowledge, voice boundaries and the existing Preview -> Approval -> Execute lifecycle.

## Implemented so far

- Added FreeApiChatRuntime using OpenAI-compatible Chat Completions and SSE.
- Registered AI_RUNTIME_DRIVER=api; ollama remains unchanged.
- Configured free-only routes: OpenRouter openrouter/free, Gemini gemini-3.8-flash, Groq Qwen 3.8-27B and GPT-OSS 120B/20B, Cloudflare Workers AI GLM-4.7 Flash and Gemma 4 26B.
- Free/paid model allowlists and fixed HTTPS provider host validation.
- Third-party data processing disabled until explicitly approved; provider plan confirmation required except OpenRouter's zero-priced free router.
- API key values remain environment-only and are not exposed in health output or logs.
- SSE text and structured function tool-call fragment parser; rejects multiple tool calls to match current orchestrator contract.
- Failover only before user-visible output; no restart after partial output/action data.
- Added provider cooldown/circuit breaker, shared through configured cache; honors Retry-After on HTTP failures.
- Added tests for fallback, partial-stream safety, tool-call reassembly/rejection, no paid/unapproved models, current Groq/Cloudflare model allowlists and cooldown.
- Added operator documentation for quota, data-use and setup requirements.

## Current limitations / required validation

- No real provider credentials were available in the repository connection. Live vendor requests cannot be honestly claimed as passed; CI should run deterministic HTTP-fake contract tests. Before production, operator must add API keys in the host secret manager and approve third-party data processing.
- Free tiers are rate-limited and do not guarantee capacity for 100 concurrent users. OpenRouter free variants are capped at 20 RPM / 50 RPD; Gemini free-tier inputs may be used to improve Google's products; Cloudflare Workers Free allows 10,000 Neurons/day; Groq Free limits are organization/account-level. Re-check official terms before release.
- DeepSeek API is not included in the zero-cost chain because its API is a paid service. Do not silently add paid routes.
- Live end-to-end voice continues to use existing operator-managed Piper/Whisper endpoints; this runtime is text + tool-calling only.
- After CI, run exact-head security, tests, and existing browser/AI approval workflow; then merge PR to development only. No main changes.

## Next steps

1. PR #118 opened against development at head 97ba0d49c0dc8256fad9eea43fd909c897182c97.
2. Initial exact-head CI: AI Core SQLite unit/feature checks passed; dependency security audit passed; PHP style check found two formatting-only issues and was fixed in the next commit.
3. Full SQLite, MySQL, browser and live-model jobs are still in progress at the checkpoint.
4. Re-run all exact-head workflows after the style-fix commit; merge only when required checks pass.
