# Core API & Runtime Contract — Assistant 1

Status: v1 implementation contract  
Branch owner: \`ai-200-assistant-1-core-runtime\`  
API prefix: \`/api/ai/v1\`

## Trust and authentication

- All Core endpoints use the existing Lenya browser session and \`auth\` middleware.
- Tenant and Workspace are resolved only by the existing server-side tenancy middleware.
- The API never accepts \`user_id\`, \`tenant_id\`, or \`workspace_id\` as authority-bearing input.
- Private conversations are visible only to their owner.
- Workspace conversations are visible only to active members of the current, server-resolved Workspace.
- Only the conversation creator can delete a Workspace conversation.
- The model runtime receives no database credentials, SQL interface, shell, or arbitrary URL execution.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | \`/bootstrap\` | Protocol, runtime health, current-context flags and optional extension capabilities |
| GET | \`/conversations\` | Paginated conversations visible in the current context |
| POST | \`/conversations\` | Create \`private\` or \`workspace\` conversation |
| GET | \`/conversations/{id}\` | Conversation and paginated messages |
| DELETE | \`/conversations/{id}\` | Delete a conversation created by the current user |
| POST | \`/conversations/{id}/messages\` | Persist user message and stream assistant response |
| GET | \`/requests/{request_id}\` | Recover durable request status after disconnect |

POST message payload:

\`\`\`json
{
  "content": "سلام",
  "client_request_id": "UUID"
}
\`\`\`

The unique key \`(conversation_id, user_id, client_request_id)\` prevents a retry from generating a second response. A completed retry replays the saved assistant message. A request still processing returns HTTP 202 and its stable \`request_id\`; clients can poll the request-status endpoint.

## SSE v1

The response uses \`text/event-stream\` and emits JSON data with these event names:

- \`message.started\`
- \`message.delta\`
- \`extension.started\`
- \`action.preview_ready\`
- \`citation\`
- \`message.completed\`
- \`error\`

Core currently emits started/delta/completed/error. The other events are reserved for optional extensions and are not fabricated by Core.

Each stream includes the stable \`request_id\`. The same ID is returned in \`X-Request-Id\`. Request states: \`processing\`, \`succeeded\`, \`failed\`, \`cancelled\`, \`expired\`.

## Runtime configuration

| Variable | Default | Meaning |
|---|---|---|
| \`AI_RUNTIME_DRIVER\` | \`ollama\` | Local runtime adapter; unsupported values fail closed |
| \`AI_RUNTIME_BASE_URL\` | \`http://127.0.0.1:11434\` | Private Ollama endpoint |
| \`AI_RUNTIME_MODEL\` | unset | Required model name; no model is guessed |
| \`AI_RUNTIME_CONNECT_TIMEOUT\` | \`3\` | Connection timeout in seconds |
| \`AI_RUNTIME_TIMEOUT\` | \`60\` | Request timeout in seconds |
| \`AI_RUNTIME_MAX_TOKENS\` | \`1024\` | Output token cap |
| \`AI_MAX_CONCURRENT_REQUESTS\` | \`200\` | Distributed runtime semaphore slots |
| \`AI_RATE_LIMIT_PER_USER\` | \`30\` | Per-user requests per minute |

When no model is configured or the local service is unavailable, the API reports a stable unavailable error. It never falls back to a paid or public Provider.

The semaphore uses the configured Laravel cache store and therefore requires a shared lock-capable cache store for multi-node deployments. The configured slot count is a guardrail, not proof of 200-user capacity.

## Local development

Set the variables above in the server environment and keep the model endpoint on a trusted private network. Pull/download model artifacts during controlled setup, not during application requests. Record model version, digest and license before production use.

## Current limitations

- Ollama is the initial replaceable adapter, not a production model decision.
- Tool/Action execution is not implemented here; it belongs to Assistant 2.
- Knowledge/Memory/Navigation implementations belong to Assistant 3.
- Voice and UI routes/providers belong to Assistant 4.
- The 200 active-user target remains unverified until the final load test.
