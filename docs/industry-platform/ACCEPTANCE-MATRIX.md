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

Detailed entity, lifecycle and security requirements are in [FIXED-ASSET-DOMAIN-SPEC.md](FIXED-ASSET-DOMAIN-SPEC.md). The V1 implementation now includes register creation, optional editable source purchase reference, category/branch/status/search filters, branch-aware mutation controls, allowed lifecycle transitions, disposal, and append-only event history. The feature suite in `tests/Feature/Finance/WorkspaceFixedAssetTest.php` covers duplicate code/negative amount, invalid date/currency/non-member custodian, branch viewer write denial even with an over-granted custom permission, branch and Tenant/Workspace isolation, filtered Inertia read model, lifecycle history immutability and no automatic journal posting.

Do not mark the domain passed until the exact current SQLite/MySQL 8.4 test runs finish successfully, format/static/frontend checks pass, and the owner completes real-browser RTL/responsive/keyboard acceptance in WAMP. Depreciation is explicitly not part of V1 until an approved policy exists.


No row should be marked Passed until the exact implementation and its tests exist on the mission branch and the relevant test result has been observed.

## Procurement v1 acceptance

Detailed workflow scope and known limits are in [PROCUREMENT-DOMAIN-SPEC.md](PROCUREMENT-DOMAIN-SPEC.md). The first implementation adds:
- Workspace-scoped requisition drafts/revisions, draft-time stock snapshots, submission-time stock refreshes, versioned role-chain policy and retained approval rounds.
- Submission locks and revalidates the warehouse as active and requires its current branch to match the requisition snapshot; all products and purchase units are revalidated before stock snapshots are refreshed and an immutable refresh event is recorded. Confirm no stock is reserved or changed.
- Optimistic edit concurrency: stale revision submissions are rejected without overwriting newer request fields or line items.
- Requester/approver separation, branch-scoped read/write access, and workspace-wide policy controls.
- Supplier quote line matching, same-currency comparison, separate price/quality/delivery scores, award reason and quote validity checks.
- Budget commitment holds/releases separate from ledger actuals; after complete receipt and ledger posting of every supplier payable, the commitment is reconciled with the actual payable total and variance without duplicating journal or inventory work. Reconciled payable amounts continue consuming budget capacity and cannot be committed a second time.

Before marking Passed, exact-head SQLite and MySQL 8.4 runs must pass. Test at least sequential approval ordering, requester self-approval denial, return/resubmit history, branch isolation, budget over-commit prevention and release/re-hold, quote expiry/currency/item mismatch, atomic PO conversion retry, multiple partial receipts, no reconciliation before full receipt, no reconciliation while any receipt payable is unposted, posted-payable reconciliation with variance capture, idempotent reconciliation retry, post-reconciliation budget over-commit prevention, and zero duplicate stock/ledger posting. UI/browser, RTL/accessibility and owner WAMP acceptance remain separate checks. Monetary thresholds, vote quorum, request consolidation and category crosswalk remain outside V1.
