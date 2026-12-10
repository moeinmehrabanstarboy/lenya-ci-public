# Read-only Tool — Workspace Audit

## Tool
- Key: `workspace.audit.read@1.0.0`
- Service: `App\Services\Audit\ListWorkspaceAuditEvents`
- Permission: `members.view`
- Scope: active Workspace and Tenant
- Rate limit: 15 calls/minute per User/Workspace
- Approval: not required (read-only)

## Data access
The existing Lenya service verifies active Tenant membership, active Workspace membership, business Workspace state and `members.view`. It only returns the latest 30 events for that same Tenant/Workspace. Users without reserved `audit.view` receive only member, invitation and role events; users with `audit.view` may see the wider Workspace audit trail.

The AI adapter deliberately exposes a reduced DTO only:
`id`, `event_key`, `subject_type`, `subject_id`, `actor_name`, `occurred_at`.
It never returns raw event metadata, payload snapshots, addresses, tokens, financial details or private message content.

## Security
- No direct table query is implemented in the AI adapter.
- Tenant/Workspace scoping and role filtering remain in the existing Audit service.
- The adapter only serializes the service result to a strict output schema.
- The provider never changes Audit events.
