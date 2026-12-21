# Fixed Asset Management — Domain Specification

**Mission:** Lenya Industry Pack Platform  
**Status:** Operational V1 register and physical stocktake implementation are available. Depreciation and disposal journal formulas remain intentionally unapproved by this specification.  
**Source baseline:** Spad fixed-assets product page, refreshed 2026-12-19.  
**Primary source:** https://spad.ir/product/نرم-افزار-دارایی-ثابت-اموال/

## 1. Purpose and scope

Deliver a dedicated, Workspace-scoped fixed-asset register and lifecycle. This is not a relabelled chart-of-accounts entry. An asset record must have its own identity, location, custodian, branch scope, status, audit history and reporting surface.

The inspected Spad page advertises asset classification, identifiers/plates, locations, custodianship, asset audit/maintenance, insurance details, transfers, retirement/disposal, depreciation and stocktake support. Public marketing material is sufficient to justify a fixed-asset domain, but not to invent the exact local depreciation formula, capitalization threshold, tax treatment or posting policy.

### Version 1 — register and operational lifecycle

- Asset identity: code, display name, category, serial/plate, manufacturer and model.
- Acquisition facts: acquisition date, acquisition cost, currency and optional purchase/invoice source reference (stored as an editable reference string; it does not create or post a financial transaction).
- Organization scope: Tenant, Workspace, optional Branch, location and custodian.
- Operational status: active, idle, under maintenance, disposed.
- Actions: register, update descriptive details, transfer branch/location/custodian, begin/end maintenance, mark idle/active, dispose with mandatory reason and date.
- Immutable event history with actor, revision, before/after status and relevant scope changes.
- Workspace/branch-scoped list, search and operational summary.

### Explicitly excluded from Version 1

Do not calculate or post depreciation until the accounting owner confirms the required rule set and relevant official/manual evidence has been obtained. In particular, do not infer:
- straight-line, declining-balance, units-of-production or tax-specific formulas;
- useful-life defaults, residual value, capitalization thresholds or partial-period conventions;
- revaluation, impairment, currency remeasurement or tax-book reconciliation;
- disposal gain/loss journal treatment or automatic reversal of the original acquisition entry.

Do not create a second asset-acquisition journal if a purchase receipt/payment already posted the acquisition. Version 1 records the operational asset and its source reference; accounting linkage must be added by a separate idempotent and audited posting service.

## 2. Domain model

### FixedAsset

Required ownership keys:
- `tenant_id`
- `workspace_id`
- nullable `branch_id`

Business identity:
- immutable Workspace-unique `asset_code`
- `name`
- `category`
- optional `manufacturer`, `model`, `serial_number`

Custody/location:
- optional `location`
- optional `custodian_user_id`, restricted to an active member of the same Tenant and Workspace

Acquisition reference:
- `acquired_on`
- non-negative decimal `acquisition_cost` with four decimal places
- three-letter `currency`
- optional source purchase/reference identifier

Lifecycle:
- `status`: active | idle | maintenance | disposed
- `disposed_at` and mandatory `disposed_reason` when status is disposed
- monotonic `revision`
- `created_by`, timestamps
- optional notes that do not replace structured fields

No hard delete is provided for registered assets.

### FixedAssetEvent

Append-only event record:
- `tenant_id`, `workspace_id`, `fixed_asset_id`
- revision, event type, actor and timestamp
- previous/new status and branch identifiers where relevant
- a restricted JSON payload containing changed field names, transition reason and source references
- unique idempotency key and unique asset/revision constraint

Events must reject model updates and deletes. Asset updates and event insertion must occur in the same database transaction.

## 3. Lifecycle and transition rules

| Current state | Allowed next state | Required evidence |
|---|---|---|
| active | idle | status-change reason |
| active | maintenance | maintenance reason / work reference |
| active | disposed | disposal date and reason; finance write permission |
| idle | active | reactivation reason |
| idle | maintenance | maintenance reason / work reference |
| idle | disposed | disposal date and reason; finance write permission |
| maintenance | active | maintenance completion reason |
| maintenance | idle | maintenance completion reason |
| maintenance | disposed | disposal date and reason; finance write permission |
| disposed | none in Version 1 | terminal; preserve all record and event history |

Do not silently re-activate a disposed asset. A correction requires a separate, reviewed adjustment operation that preserves the original disposal event.

Transfers are distinct events. A transfer changes branch, location and/or custodian without changing asset identity or resetting acquisition data. Branch-scoped users can only read/write assets in assigned branches; they cannot create or move Workspace-wide assets. An active branch membership with the explicit `viewer` role is read-only even when a misconfigured custom Workspace role also grants `finance.manage`. The UI must hide mutation controls for viewer-only branch assets and offer mutation choices only for writable branches.

## 4. Authorization and isolation

- Use the existing finance access boundary for Version 1: `finance.view` for read, `finance.manage` for mutations.
- Reuse `FinancialAccountAuthorization` for active Workspace membership, Tenant equality, branch scope and writable-workspace entitlement.
- Asset category is only a display/classification field in Version 1; it must not be used as an authorization control.
- Validate `branch_id` belongs to the exact Tenant + Workspace and is active.
- Validate custodian is an active Tenant member and active Workspace member in the exact same Tenant + Workspace.
- Every lookup for mutation must constrain Tenant and Workspace before locking the asset row.
- Composite foreign keys must bind asset, branch and event to the same Tenant + Workspace.
- Do not expose assets to another Workspace through nested route-model binding or a caller-provided identifier.
- Store only operational data needed for asset management in event payloads; do not copy private employee or financial details into generic logs.

## 5. Accounting integration boundary

Version 1 does not post journal entries automatically. It may keep an optional source purchase reference and acquisition facts, but a future accounting bridge must:
1. obtain a reviewed capitalization/expense policy;
2. identify the correct asset account and offset account mapping;
3. post balanced immutable journal entries through the existing financial journal service;
4. be idempotent by source event;
5. capture the journal reference on the asset event;
6. support audited reversals, never destructive journal edits;
7. apply the confirmed currency and rounding policy.

Depreciation, revaluation, impairment, disposals and tax book require a separate policy document and acceptance suite before activation.

## 6. User experience

A dedicated Workspace page should include:
- summary counts by state;
- register list with search by code/name/serial and filters by category, readable branch and status; filter options must stay within the user's read scope, while create/transfer branch options must be limited to writable branches;
- register form with required identity and acquisition fields;
- edit descriptive details without mutating immutable asset identity;
- transfer action with branch/location/custodian fields;
- maintenance start/completion and active/idle transitions;
- disposal action with explicit confirmation and a mandatory reason;
- revision/event timeline showing actor and timestamp;
- branch-scoped data and action availability that match server authorization;
- Persian RTL, current Lenya form components, semantic tokens, keyboard access and reduced motion.

Do not add an independent design system or copy the Spad UI.

## 7. API and route contract

Implemented finance-contribution route names:
- `workspaces.fixed-assets.index`
- `workspaces.fixed-assets.export`
- `workspaces.fixed-assets.store`
- `workspaces.fixed-assets.update`
- `workspaces.fixed-assets.transfer`
- `workspaces.fixed-assets.transition`
- `workspaces.fixed-assets.verify`
- `workspaces.fixed-assets.stocktakes.index`
- `workspaces.fixed-assets.stocktakes.store`
- `workspaces.fixed-assets.stocktakes.export`
- `workspaces.fixed-assets.stocktakes.show`
- `workspaces.fixed-assets.stocktakes.items.update`
- `workspaces.fixed-assets.stocktakes.items.resolution`
- `workspaces.fixed-assets.stocktakes.complete`
- `workspaces.fixed-assets.stocktakes.cancel`

The register export is a streamed, private/no-store CSV with a 25,000-row cap and the same active Tenant/Workspace and branch-scope checks as the register. It accepts the current search/category/status/branch filters and exports operational identity, custody, location, lifecycle and verification fields only; acquisition cost, currency, source reference, notes and financial carrying values are intentionally excluded. Spreadsheet-leading formula characters are neutralized.

All mutations should use throttles and server-side authorization. Routes are part of the finance Industry Pack contribution only for profiles whose trusted manifest includes the finance module.

## 7.1. Physical stocktake implementation routes

The operational stocktake route set is part of the finance contribution and shares the same finance authorization boundary as the register:

- `GET /fixed-assets/stocktakes`: branch-scoped session index.
- `POST /fixed-assets/stocktakes`: snapshot the active branch register for a stocktake session.
- `GET /fixed-assets/stocktakes/{stocktake}`: show immutable snapshot and current counts.
- `PATCH /fixed-assets/stocktakes/{stocktake}/items/{item}`: record a count result with revision/idempotency.
- `PATCH /fixed-assets/stocktakes/{stocktake}/items/{item}/resolution`: separately authorize and record a discrepancy resolution with evidence.
- `POST /fixed-assets/stocktakes/{stocktake}/complete` / `cancel`: close or cancel without deleting history.
- `GET /fixed-assets/stocktakes/{stocktake}/export.csv`: private/no-store reconciliation export; financial carrying values and customer data are excluded.

The session cannot complete while any item is uncounted or any open discrepancy remains. A missing or damaged observation never creates an automatic write-off, disposal or journal.

## 8. Acceptance matrix

| Area | Acceptance requirement | Required test |
|---|---|---|
| Register | Owner can register an asset with unique code and valid acquisition facts | Feature create/list test |
| Validation | Invalid currency, negative cost, malformed date and duplicate code are rejected | Validation tests |
| Tenant isolation | A second Tenant cannot read, update or move the asset | IDOR / tenant security test |
| Workspace isolation | Same Tenant cannot mutate asset through another Workspace route | Workspace-boundary test |
| Branch scope | Branch member sees only assigned branch assets; cannot update another branch; viewer remains read-only even if an erroneous custom role grants finance.manage | Branch and read-only viewer tests |
| Custodian | Inactive/non-member/other-tenant user cannot be assigned; a branch-scoped custodian must belong to the destination branch | Membership tests |
| Source reference | Optional purchase/invoice reference is retained and can be corrected without creating a ledger entry | Source-reference feature assertion |
| List filters | Category, branch, status and text search combine without widening Tenant/Workspace/branch scope | Inertia filter test |
| Register export | Stream the same branch/category/status/search scope, reject more than 25,000 rows, neutralize formula-leading cells and omit acquisition cost/currency/source references/notes | `test_fixed_asset_register_export_is_branch_filtered_formula_safe_and_excludes_financial_notes` |
| Lifecycle | Allowed transitions persist status and immutable events | State-machine tests |
| Disposal | Disposal needs reason/date and asset record is retained | Disposal / no-delete tests |
| Audit | Event update and delete are rejected; one event per revision | Immutable event tests |
| Idempotency | Replayed transition does not create duplicate state or events | Replay test |
| Ledger boundary | Version 1 creates no duplicate financial journal entry | No-posting test |
| UI | RTL, filters, keyboard controls and validation feedback work | Frontend contract and browser tests |

## 9. Implementation sequence

1. Migration and Tenant/Workspace-bound models with immutable event records.
2. Register/list/update and branch-aware authorization services.
3. Transfer and state-transition services with row locking and idempotent events.
4. Controller/routes and finance contribution catalogue entries.
5. Inertia page and a link in the existing financial navigation surface.
6. Feature tests for access boundaries, validation, transition history and no-delete/no-post behavior.
7. Only after v1 CI is green: write the local depreciation/accounting policy based on authoritative source rules and then implement the posting bridge.


## 10. Physical stocktake session

- A session is scoped to one active branch and snapshots up to 5,000 non-disposed registered assets at creation.
- Each snapshot item retains asset code, name and registered status from session start. The session snapshot is not silently expanded by later asset registrations.
- Count result is pending/found/missing; found results may include observed condition, location and active custodian. Recount uses optimistic revision and idempotency.
- A session cannot be completed while any snapshot item remains pending. A session can be cancelled with a reason; the session and item history are retained.
- Session events are append-only at both ORM and database-trigger boundaries.
- A missing result is not a disposal instruction, write-off, depreciation event, carrying-value adjustment or journal. A separately authorized manager must investigate and record any eventual resolution.


## Register export

- The asset register is exported as a streamed CSV after a Tenant/Workspace/branch-scoped count check capped at 25,000 rows.
- Search, category, status, branch and unassigned-branch filters are honored. An invalid/inaccessible branch filter returns an empty export rather than widening scope.
- Export contains operational identity, custody, location, lifecycle and physical verification data. Acquisition cost, currency, source-reference metadata, free-form notes, depreciation and ledger values are excluded.
- Formula-leading text is neutralized and the response is private/no-store with content-sniffing disabled.

## Stocktake export

- An authorized branch member may export the session snapshot and count findings to a private, no-store CSV.
- Export contains registered identity/status snapshots and physical count evidence only; it excludes financial carrying values, depreciation and ledger data.
- Text fields are escaped against spreadsheet formula injection. The stream is branch- and Workspace-scoped and does not cache publicly.


## Stocktake discrepancy review and closeout

- Missing assets and found assets observed in damaged/maintenance condition are flagged `open` for management review.
- An authorized branch manager records one of: asset located; transfer reference recorded; maintenance reference recorded; disposal documentation recorded; no change required.
- A narrative note is always required. Transfer, maintenance and disposal-documentation actions also require a reference.
- Each resolution is revision controlled, idempotent and appended to the immutable stocktake event history with actor/time.
- Resolution is evidence only. It must not move the asset, change status, create a disposal, post a journal, adjust carrying value or change inventory by itself.
- The session cannot be completed until every snapshotted item is counted and every open discrepancy is resolved.
