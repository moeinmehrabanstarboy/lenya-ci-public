# Lenya AI — Free API failover

## Modes

- `AI_RUNTIME_DRIVER=ollama`: private/on-premise deployments; retains the existing local Ollama router.
- `AI_RUNTIME_DRIVER=api`: SaaS deployments; uses the ordered, free-tier provider chain below.

The API runtime uses OpenAI-compatible Chat Completions with SSE streaming and function tools. Existing orchestration, memory, knowledge retrieval, tool validation, Preview → Approval → Execute, conversation persistence, workspace authorization and voice providers remain in their current application services.

## Free-tier providers

The runtime recognizes only these free model routes and fixed HTTPS provider hosts:

| Order key | Default model | Free-tier boundary |
|---|---|---|
| `openrouter` | `openrouter/free` | Automatically selects a free model supporting request features such as tools; free account currently has a 50 request/day cap. |
| `gemini` | `gemini-3.8-flash` | Requires `AI_GEMINI_FREE_TIER_CONFIRMED=true`; free-tier prompts may be used to improve Google's products. |
| `groq_qwen` | `qwen/qwen3.8-27b` | Groq Free plan currently lists 30 RPM, 1,000 RPD, 8K TPM and 200K TPD for this model. |
| `groq_oss120b` | `openai/gpt-oss-120b` | Groq Free plan currently lists 30 RPM, 1,000 RPD, 8K TPM and 200K TPD for this model. |
| `groq` | `openai/gpt-oss-20b` | Groq Free plan currently lists 30 RPM, 1,000 RPD, 8K TPM and 200K TPD for this model. |
| `cloudflare` | `@cf/zai-org/glm-4.7-flash` | Multilingual model with tool calling; requires explicit confirmation that the account stays on Workers Free. The free allocation is 10,000 Neurons/day. |
| `cloudflare_gemma` | `@cf/google/gemma-4-26b-a4b-it` | Gemma 4 supports function calling and is available on Workers Free; the same 10,000 Neurons/day account allocation is shared. |

These are provider quota tiers, not unlimited public capacity. Quotas, model availability and terms can change. They do not guarantee capacity for 100 simultaneous AI generations. The provider order is a best-effort failover chain; a 429, authentication/model error, timeout, provider outage or malformed response causes the next configured provider to be tried before any visible output is emitted.

The runtime never retries on another provider after visible answer text has started, because doing so could duplicate content. A provider returning 429 or an outage is cached in a shared circuit breaker to avoid repeatedly consuming that provider's limited free quota. It also never routes to DeepSeek or another paid model in this free-only runtime. DeepSeek API is a separate paid option and is intentionally excluded from this chain.

## Required operator configuration

1. Set `AI_RUNTIME_DRIVER=api`.
2. Set `AI_API_DATA_PROCESSING_APPROVED=true` only after the organization has approved sending the required prompt/context data to external AI providers and has updated its privacy disclosures/consent process.
3. Add provider keys to the deployment secret manager or server `.env`; never commit them.
4. Keep each provider's free-tier confirmation flag false unless its account is verified to remain on that no-charge tier. For Gemini, review the free-tier data-use terms. For Cloudflare, do not enable the flag on Workers Paid because usage above the free allocation is billed.
5. Keep `OPENROUTER_FREE_MODEL=openrouter/free`; explicit OpenRouter model IDs are accepted only when they end in `:free`.
6. Use `AI_API_PROVIDER_ORDER` to change order or omit providers.

The default `.env.example` deliberately leaves all secrets empty, third-party processing unapproved and provider-specific confirmations false. No account is silently opted into billing or external data processing.

## Failover safety

- API keys are loaded from environment variables, never returned from health output, never written to logs and never sent to the browser.
- Provider URLs are fixed HTTPS hostnames; custom endpoints and arbitrary hosts are rejected to avoid SSRF.
- Only allowlisted model IDs are eligible; unknown/paid model names are ignored.
- Provider errors are logged with provider ID and stable failure code only. A shared-cache circuit breaker temporarily skips providers after authentication/model failures, rate limits, network errors or upstream outages; `Retry-After` is respected when present.
- Tool-call requests are parsed as data and passed to the existing orchestrator. This runtime never executes tools. The application still performs schema validation and its existing approval lifecycle.
- Multiple tool calls in a single model response fail closed, matching the current orchestrator contract.
- The API runtime's `ready` status means at least one provider is configured and not in its local cooldown window; it does not send a billable health probe and does not guarantee that the provider is currently healthy. `cooldown` means configured providers are temporarily being skipped.

## Official provider references

- OpenRouter free models and free-router feature filtering: https://openrouter.ai/openrouter/free
- OpenRouter free-plan limits: https://openrouter.ai/pricing
- Gemini API free-tier pricing and data-use note: https://ai.google.dev/gemini-api/docs/pricing
- Groq rate limits and plans: https://console.groq.com/docs/rate-limits
- Cloudflare Gemma 4 model and function-calling support: https://developers.cloudflare.com/workers-ai/models/gemma-4-26b-a4b-it/
- Cloudflare Workers AI OpenAI-compatible endpoint: https://developers.cloudflare.com/workers-ai/configuration/open-ai-compatibility/
- Cloudflare daily free allocation: https://developers.cloudflare.com/workers-ai/platform/pricing/
- Cloudflare traditional function calling: https://developers.cloudflare.com/workers-ai/features/function-calling/
