# Public API Authorization Review — Initial

**Snapshot:** 2026-12-17  
**Source ref audited:** `8c6a70ed5de5116e5c4aba6b3d9568c721d99044`

## Route boundary

`routes/api.php` registers Public API v1 under `api.token` and `throttle:120,1`. Every workspace resource route adds an explicit `api.scope:<resource>:<verb>` middleware. The SMS delivery callback is separately guarded by `sms.delivery-signature` and throttling.

## Authentication and tenant/workspace binding

`AuthenticateApiToken`:
- Rejects missing/malformed, revoked, expired or hash-mismatched bearer tokens.
- Requires the URL workspace ID to equal the token's bound workspace ID.
- Resolves the token tenant, then sets the active tenant before resolving tenant-scoped workspace data.
- Requires an existing, non-archived workspace, active token owner and active workspace membership.
- Establishes the authenticated user and request attributes for token, scopes, workspace role and allowed branch IDs.
- Derives branch scope from active branch memberships and clears tenant context in a `finally` block.

`RequireApiScope`:
- Requires the exact requested scope.
- Maps the scope to a built-in workspace permission and fails closed for unsupported mappings.
- Calls `WorkspacePermission::assert()`, which also enforces writable business-workspace entitlement rules for management permissions.

## Route-to-scope map

| Resource | Read scope | Write/manage scope |
|---|---|---|
| Parties | `parties:read` | `parties:write` |
| Products | `products:read` | `products:write` |
| Sales | `sales:read` | No public write route in this route group |
| Loyalty members and ledger | `loyalty:read` | `loyalty:write` |
| Imports | `imports:read` | `imports:write` |
| Exports | `exports:read` | `exports:request` |
| Webhooks | `webhooks:manage` | `webhooks:manage` |

## Branch-limited token behavior

Both Public API controllers explicitly reject resources that do not yet support branch-level filtering when the token is limited to a branch set. This is fail-closed behavior; it avoids silently widening branch-scoped credentials to the entire workspace.

## Existing test evidence

`tests/Feature/Integrations/PublicApiTokenAccessTest.php` covers:
- A read-scoped token can read only its bound workspace.
- The same token cannot write without the required scope.
- A token cannot be replayed against a different workspace ID.
- Revoked/expired tokens and revoked workspace memberships are rejected.
- Token secrets are stored as hashes and not exposed after role downgrade.
- Unsupported scopes cannot be minted.

Related route inventory reports 64 API route registrations, 27 unnamed versioned public routes, and broad `api.token` plus resource scope middleware coverage.

## Remaining authorization work

- Inspect every public API controller action for workspace/tenant ownership and object-level authorization, not only route middleware.
- Review webhook and import/export service calls for object binding to the token workspace.
- Audit all 592 runtime routes, including browser routes, policies, branch membership boundaries and vertical module middleware.
- Add cross-tenant/cross-workspace object-ID substitution tests for each resource family.
- Confirm the SMS signature verification and replay protection contract.
- Do not interpret middleware counts as proof of route authorization correctness.
