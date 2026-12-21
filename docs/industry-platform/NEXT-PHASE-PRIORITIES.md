# Industry Pack — Integration Reconciliation and Next-Phase Priorities

Date: 2026-12-20  
Repository: `moeinmehrabanstarboy/lenya-ci-public`  
Working branch: `development`

## 1. Git reconciliation

| Ref | SHA / state |
|---|---|
| `development` at reconciliation | `09f3a6323ffa0d5742f009144e9cffab27cc250b` |
| `feature/lenya-industry-pack-platform` | `68b5966d392f3fa2d884e38c26e197e67bfe078a` |
| `main` (read-only) | `0339f608ea3055254128e7008210a1311838a14d` |
| PR #174 | Open, Draft, not merged, not mergeable |

The feature branch is heavily diverged from current development: GitHub reports it as 806 commits ahead and 2,075 commits behind. A focused tree/blob comparison of 56 Industry Pack-related paths found 48 identical files and 8 different files. The shared backend services, controllers, models, registries, migrations and routes are already present byte-for-byte in `development`. The differences are five Workspace UI pages, two focused feature-test files and the roadmap; the development versions contain the later workflow/UI/test improvements. The feature branch therefore has no missing, safe code change that should be copied wholesale or merged again.

**Integration result:** the usable Industry Pack V1 implementation is already integrated in `development`. No feature-branch merge, cherry-pick or history rewrite was performed in this reconciliation. PR #174 remains open and Draft; it was not merged or closed. `main` was not changed.

## 2. Implemented V1 scope already present in development

These are implemented product capabilities in the repository. They are not a claim of complete vendor parity or final production acceptance.

1. **Industry Pack engine**
   - 73 profile definitions: 72 selectable profiles and one compatibility-only legacy profile.
   - Versioned, data-only manifests; server-owned registry and contribution catalogues.
   - Workspace-scoped installation, upgrade, disable/reactivation and append-only lifecycle events.
   - Transactional installation during Workspace creation, legacy-workspace adoption, permission and entitlement checks.
   - Server-owned route, navigation, report, role/permission and settings-schema contributions.
   - Optional-module support exists; the currently populated optional choice is limited to `branches`.

2. **Workspace branding**
   - Workspace-scoped brand metadata and versioned private logo assets.
   - Authorized upload/streaming, image validation, quota accounting and audit events.
   - Primary/light/dark/symbol logo integration in the Workspace shell.
   - Browser-level theme, responsive, accessibility and cross-workspace acceptance remains open.

3. **Fixed Asset Register V1**
   - Asset identity and acquisition facts, branch/custodian/location, transfers, lifecycle state and immutable history.
   - Depreciation, tax-book and automated journal posting are intentionally not enabled without approved accounting policy.

4. **Organizational Procurement V1**
   - Department requisitions, versioned approval rounds, stock snapshots, supplier quote evaluation and budget commitments.
   - Controlled purchase-order handoff, partial receipts and payable reconciliation.
   - Advanced consolidation, acceptance/discrepancy and approval-policy features remain open.

5. **Rental Goods V1**
   - Workspace/tenant/branch-scoped rentable assets, reservations with overlap prevention, contracts, handover/return, deposits, late/damage settlement, balance receipt/refund and immutable events.
   - Customer-facing booking, contract document/signature, maintenance and reporting extensions remain open.

6. **Specialist workflow platform**
   - 65 selectable profiles bind to 23 server-owned workflow domains; all 27 visible APEX menu categories have profile mappings.
   - Shared tenant/Workspace/branch scoping, schema allowlists, state graphs, revision checks, payload-bound idempotency, append-only events, role/entitlement gates, search, filters and bounded pagination.
   - V1 administrative/operational records exist for auto service, sports facilities, administrative medical appointments, beauty clinic, bakery/grains, non-hazardous recycling, insurance administration, wood/MDF, distribution, retail specialization and other mapped trades.
   - A profile or workflow mapping is not proof of complete feature parity with a vendor product.

## 3. Release gate — highest priority before owner testing

**P0 — exact-HEAD quality and acceptance**

- Finish the GitHub Actions `tests` and `operations-mysql` workflows for the exact development SHA being released. Do not reuse green results from an older SHA.
- At this checkpoint, security audit run [50712865578](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50712865578) passed on `09f3a6323ffa0d5742f009144e9cffab27cc250b`; tests run [50712860463](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50712860463) was pending; MySQL run [50712862923](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50712862923) was in progress. These two unfinished outcomes must be polled and recorded.
- Resolve any failures on the exact latest SHA, including frontend contracts, PHP migrations/tests, MySQL rollback/reapply and race/concurrency tests.
- Complete WAMP/browser acceptance: RTL, narrow and wide layouts, keyboard traversal/focus, reduced motion, accessibility semantics, light/dark themes, loading/empty/error states, and Workspace isolation.
- Verify brand-logo upload abuse cases, private asset access, quota enforcement, cross-Workspace denial and branch/member authorization in a real browser.
- Do not call the branch release-ready until the exact-SHA CI and owner browser acceptance pass.

## 4. Remaining product work — prioritized backlog

### P1 — financial and operational correctness

1. **Fixed assets**
   - Depreciation schedules, asset insurance, stocktake, impairment/revaluation and tax books.
   - Automated journal/GL bridge and disposal accounting.
   - First approve capitalization, depreciation, tax and disposal policies; then implement and test the approved formulas and posting lifecycle. Do not infer accounting rules in code.

2. **Procurement**
   - Multi-request consolidation.
   - Delivery discrepancy, inspection and formal acceptance states.
   - Category/cost-centre crosswalks.
   - Configurable approval thresholds, quorum and delegation rules after policy approval.
   - Complete exception, reversal and reconciliation reporting without bypassing existing PO, inventory valuation or ledger services.

3. **Inventory and ledger handoffs across specialist domains**
   - Explicit stock reservation/consumption, costing and finance reconciliation where applicable.
   - Source-specific reports and auditable references between workflow records, Store/Inventory and authoritative financial postings.
   - Concurrency, idempotency and reversal tests for each approved handoff.

4. **Automotive service**
   - Parts consumption and full parts/labour costing.
   - Technician labour-time capture, bay/capacity planning and source-specific reports.
   - Inventory and financial handoff tests; confirm product edition/kit eligibility and official manual details.

5. **Bakery and grains**
   - Recipe costing, ingredient stock reservation/consumption and batch-level stock ledger.
   - Scale/barcode integration, yield/waste reconciliation and batch reports.
   - Verify weighing/device protocols before any real integration.

6. **Distribution**
   - Mobile-agent field sales, route planning and collection reconciliation.
   - Stop-level stock issue/return and Store/ledger handoff.
   - Complete role matrix and reports for dispatch, partial delivery, returns and collections.

### P1 — specialist vertical completion

7. **Sports facilities:** attendance capture, membership billing and trainer payroll/commission integration; approve the pricing, cancellation and payroll policies first.

8. **Beauty clinic and salon:** verify service/room/staff scheduling, package/session consumption, commission and finance workflows from official manuals. Sensitive treatment or consent records remain excluded until a separate privacy/legal/security design is approved.

9. **Non-hazardous recycling:** source-verified certified weighing/weight tickets, grading and deduction rules, supplier settlement, stock reconciliation and reports. Hazardous-material workflows remain out of scope.

10. **Wood/MDF:** full BOM, board inventory, yield/waste costing, subcontracting and production reporting. Machine settings, cutting programs and toolpaths remain out of scope.

11. **Insurance administration:** validate insurer/jurisdiction rules and official manuals. Premium rating, coverage decisions, issuance APIs, claim approval and settlement must remain with licensed insurer processes; no automatic Lenya ledger posting without an approved contract and policy.

12. **Medical practice:** keep the current appointment-administration-only boundary. Diagnosis, prescriptions, clinical notes, patient history and treatment records require a separately approved privacy, legal, security and clinical-governance design; they are not routine backlog items.

### P2 — other domain and product gaps

13. **Retail, trading, manufacturing, restaurant and contracting**
    - Retail/store: map each verified optional kit to the actual Lenya workflow, inventory and ledger operation.
    - Trading company: complete bank, treasury, document, ledger-close and multi-company boundary checks.
    - Manufacturing: compare formulas, scrap/by-products, capacity, WIP costing and ledger postings.
    - Contracting/projects: verify the source's claimed subsystems and complete contract guarantees, payroll, inventory and remote-work comparisons.
    - Restaurant/cafe: preserve the existing engine and map remaining official workflows and cafe-specific requirements.

14. **Rental goods:** customer-facing booking calendar, contract print/export/signature, maintenance and inspection, reports/exports and controlled cross-branch transfers.

15. **Industry Pack configuration:** expand optional-module choices beyond `branches` only after product-level source verification; finish dependency/entitlement preview in onboarding and profile-specific settings contributions. Keep pack contributions data-only and server-owned; do not load arbitrary third-party executable plugins.

16. **Workspace branding:** complete browser visual, responsive, keyboard, accessibility and cross-Workspace isolation acceptance.

17. **Reports and traceability:** complete the route/role/permission/workflow/report/ledger matrix for each supported profile and add domain-specific operational and financial reports.

### P2 — evidence and compatibility research

18. Exhaust official Holoo product pages and manuals; verify edition-level and optional-kit eligibility individually. Do not equate 27 visible APEX categories or the “150 specialist software” marketing statement with 150 verified standalone products.

19. Complete product-by-product Spad comparisons. The fixed-asset and procurement V1 implementations are not proof of full Spad lifecycle parity; preserve existing accounting and moving-weighted-average inventory policy unless an approved product-policy change says otherwise.

20. Keep manufacturer evidence, reseller evidence, product listings, editions and optional kits distinct. The eight supplementary retail profiles discovered through reseller sources require manufacturer/manual verification before a parity claim.

### P3 — external integrations

21. Integrate scales, barcode devices, supplier services, insurers, payroll or other external providers only when a real provider, official API contract, credentials/scope model and operational owner are approved.

22. For each approved connector, implement OAuth or equivalent credential flow, least-privilege scopes, secret rotation, redacted logs, signed webhook verification, idempotency, retry limits, dead-letter handling and reconciliation tests.

23. Never ship a mock connector that looks live or automatically posts financial effects without verified contracts and acceptance tests.

## 5. Recommended execution order

1. Finish exact-SHA CI and owner WAMP/browser acceptance.
2. Complete procurement and fixed-asset policy-backed exceptions.
3. Deliver inventory/ledger handoffs for automotive, bakery and distribution.
4. Complete sports, beauty, recycling and MDF stage/operations gaps.
5. Extend rental goods and industry-pack settings/optional modules.
6. Close official Holoo/Spad evidence and the full traceability matrix.
7. Add real external integrations only after approved contracts and security design.
8. Keep medical/insurance regulated functionality gated until their separate legal and governance approvals.

## 6. Handoff and safety boundaries

- Last verified development HEAD before this document: `09f3a6323ffa0d5742f009144e9cffab27cc250b`.
- All work remains on `development`; `main` remains unchanged.
- No merge, cherry-pick, rebase or force-push was performed against the divergent feature branch.
- PR #174 remains open and Draft.
- Exact-head security audit passed; exact-head tests and MySQL were not yet complete at this checkpoint.
- Next action: poll the exact-SHA tests/MySQL runs, resolve evidence-backed failures, then complete owner WAMP/browser acceptance before treating the V1 scope as release-ready.
