# Acceptance Matrix

| Area | Acceptance condition | Required evidence |
|---|---|---|
| Manifest parser | Valid data-only manifest loads; unknown/unsafe fields fail closed | Schema and registry unit tests |
| Dependency graph | Missing dependency, incompatible version and cycles are rejected | Resolver contract tests |
| Versioning | Install/upgrade records exact definition version and platform version | Migration + upgrade tests |
| Workspace scope | An installation in Workspace A is never resolved in Workspace B | Cross-workspace feature tests |
| Tenant scope | Cross-tenant IDs cannot read/update installations | IDOR/security tests |
| Entitlement | Pack capability cannot bypass plan module entitlement | Entitlement feature tests |
| Permissions | Every write operation checks server-side permission | Role matrix tests |
| Idempotency | Replayed install/upgrade requests do not create duplicate state/events | Concurrency/idempotency tests |
| Disable | Disable hides entry points and preserves all historical data | Lifecycle regression tests |
| Existing profiles | Legacy profile IDs still resolve through compatibility adapter | Existing profile/access tests |
| Onboarding | User selects family, pack, required and optional features; invalid choices are blocked | Browser + server validation tests |
| Branding | Authorized Workspace owner can update business identity and approved logos | Feature tests |
| Media validation | False MIME, malformed image, excessive dimensions and disallowed file type are rejected | Upload-security tests |
| Media isolation | Other Workspace cannot resolve or download private logo assets | Cross-tenant/workspace tests |
| Employee presentation | Active member sees authorized Workspace branding only | Membership + browser tests |
| Lenya identity | Global Lenya logo/name/attribution remain present | Frontend contract and browser tests |
| Vertical workflow | Every shipped pack has a complete create/read/update/transition/report path as relevant | Vertical feature tests and operational acceptance |
| Accounting | Every posted financial event reconciles to the canonical ledger; reversals are auditable | Ledger integration tests |
| Branch scope | Operational records cannot be read or changed across unauthorized branches | Security tests |
| Localization | RTL, supported calendar and currency precision behave correctly | Frontend and domain tests |
| Accessibility | Keyboard, labels, focus, contrast and status feedback pass supported checks | Browser accessibility tests |
| External integration | Real provider sandbox/live contract is verified and failures are recoverable | Provider contract and integration tests |
## Fixed Asset v1 acceptance

Detailed entity, lifecycle and security requirements are in [FIXED-ASSET-DOMAIN-SPEC.md](FIXED-ASSET-DOMAIN-SPEC.md). Do not mark the domain passed until register creation, duplicate code rejection, branch/custodian ownership, permitted status transitions, immutable event history, cross-Tenant IDOR rejection and no automatic journal-posting behavior are all covered by tests. Depreciation is explicitly not part of v1 until an approved policy exists.


No row should be marked Passed until the exact implementation and its tests exist on the mission branch and the relevant test result has been observed.
