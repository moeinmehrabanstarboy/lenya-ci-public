# Feature Gap Matrix

This is the initial gap matrix. “Existing” means source files/routes/tests were identified, not that every feature requested by the mission has been accepted or fully tested.

| Business family / capability | Holoo evidence | Lenya baseline | Initial status | Next validation |
|---|---|---|---|---|
| Retail / store | General store and occupational categories; product kits | Store catalogue, purchase, sales, POS and inventory | Existing, incomplete | Map each supported kit to the current operation/ledger and acceptance test. |
| Trading company | Official trading suite: accounting, treasury, trade, inventory, payroll, fixed assets, remote work | Business finance, operations, inventory, payroll, branches | Existing, incomplete | Verify ledger close, banks, documents, fixed assets and multi-company boundaries. |
| Distribution / field sales | Official connected-service navigation includes visitor/sales apps; add-on list includes distribution order-user and delivery slip terms | Shared customer/sales/inventory and export foundations; no complete distribution route module found | New implementation required / research required | Confirm official vistor/route/order/collection scope and design territory/visit lifecycle. |
| Manufacturing | Official production company suite and occupational manufacturing kits | BOM, production orders, work centres, scheduling, WIP and costing | Existing, incomplete | Compare formula production, scrap, by-products, capacity, costing and ledger posts. |
| Contracting / projects | Official contracting company solution; 9 subsystems are claimed, exact enumeration needs verification | Project Accounting, contracts, WBS/stages, valuations and workflow tests | Existing, incomplete | Compare all nine source areas and contract guarantees, payroll, inventory and remote-work needs. |
| Auto service | Official Auto Service product WP-PRODUCT-47821; public order page shows selectable software levels and level-specific accounting/inventory kits | Store, inventory, serial, finance and party foundations exist; no dedicated repair/vehicle lifecycle found | New implementation required; public product HTML does not yet verify a repair-order domain | Obtain official manual evidence for vehicle intake/history, repair orders, labor/parts consumption, approval, status transitions and invoice/ledger postings before implementation. |
| Sports facilities | Official Sports Facilities product WP-PRODUCT-47811 | No dedicated club/attendance/class domain found | New implementation required | Confirm memberships, courses, trainers, sessions and payroll feature claims. |
| Medical practice | Official Medical Practice product WP-PRODUCT-47792 | No dedicated clinical schedule/record domain found | New implementation required / legal-security gate | Obtain official feature spec; define minimum data, access segregation, retention and audit before code. |
| Beauty clinic | Official Beauty Clinic product WP-PRODUCT-47774 | No dedicated clinic-treatment domain found | New implementation required / legal-security gate | Extract services, rooms, appointment, commission and billing behaviour; separate sensitive records. |
| Restaurant / cafe | Official cafe product WP-PRODUCT-35204; Holoo APEX menu includes cafe/restaurant | Restaurant ordering, menu, modifiers, recipes, dining, reservations, waitlist, bills | Existing, incomplete | Preserve existing implementation; map all source workflows and cafe-specific needs. |
| Bakery / grains | Official Bread and Grain product WP-PRODUCT-35191 | Manufacturing + store primitives; no bakery profile/domain found | Existing primitives, new vertical workflows required | Verify weighing, recipe/formula, batch, waste, retail-scale integration. |
| Rental goods | Official Rental Goods product WP-PRODUCT-34463 | No dedicated rental lifecycle found | New implementation required | Confirm item availability, reservation, deposit, handover/return, damage and late-fee rules. |
| Scrap / recycling | Official Scrap and Recycling product WP-PRODUCT-25348 | No dedicated scrap domain found | Research required / new implementation | Obtain product/manual-specific material, weight, grade, pricing, supplier and settlement evidence. |
| Wood / MDF | No distinct wood/MDF product confirmed in inspected official navigation/catalogue | No dedicated cutting/board optimization domain found | Research required | Search full Store pages and official help/manual; do not infer from generic inventory. |
| Insurance agency | Official Insurance Agency product WP-PRODUCT-25344 | No policy lifecycle domain found | New implementation required / research required | Verify insurer, policy, commission, due dates, renewals and reconciliation. |
| Spad suite | Seven separate listed products: accounting, quantity inventory, quantity+value inventory, treasury, trade, payroll, assets | Overlapping finance, inventory, operations, payroll and assets foundations | Existing foundations, incomplete mapping | Compare product-by-product; do not treat Spad as a simple module copy. |
| Spad fixed assets | Official fixed-assets system: hierarchical asset register, location/custodian, serial/plate, maintenance/audit, insurance, depreciation, transfer/disposal and reports | A dedicated Workspace fixed-asset register records identity, acquisition facts, branch/custodian/location, transfers, lifecycle state and immutable events. No depreciation schedule, impairment/revaluation, tax book, asset stocktake or journal bridge is activated. | V1 register implemented; accounting lifecycle incomplete | Exact-head SQLite/Pint/frontend and MySQL 8.4 suites passed on `ce79ce7`; owner WAMP/browser acceptance and policy-backed accounting lifecycle remain. |
| Spad organizational procurement | Official quantity and quantity+value procurement systems; request-to-delivery, unit approvals, stock check, supplier evaluation and budget transparency | V1 requisitions, versioned approvals, branch scope, stock snapshots, supplier quote evaluation, budget hold/release, atomic PO handoff, multiple partial receipts and post-ledger-posting payable reconciliation are implemented; variance is captured and reconciled actuals continue consuming budget capacity. Consolidation, delivery discrepancy/acceptance, category/cost-centre crosswalk and advanced thresholds/quorum remain incomplete. | V1 backend flow implemented; full Spad parity incomplete | Exact-head SQLite/Pint/frontend, MySQL 8.4 and security CI passed on `ce79ce7`; owner WAMP/browser acceptance remains. Preserve existing receipt, inventory valuation and ledger services. |
| Brand management | Not a Holoo-specific capability claim; required by Lenya mission | Workspace-scoped brand aggregate, versioned private logo assets, audit, quota, authenticated read/write endpoints and themed shell integration now exist | Baseline implemented; browser acceptance pending | Verify browser themes, responsive logo variants, upload abuse cases and cross-workspace isolation on the final CI head. |
| Industry Pack Engine | Not a Holoo product feature; target architecture for Lenya | Data-only manifests for all 14 current profiles; versioned Workspace install/event lifecycle; enable/disable/upgrade/reactivation and downgrade protection; backend tenant/entitlement gates; server-owned route/navigation/report/role/permission/settings contributions; exact/bounded SemVer validation; optional branch selection in onboarding | Platform baseline; exact-head SQLite, MySQL 8.4 and security CI passed on `ce79ce7`. No third-party executable plug-in loading. Occupational domain packs remain incomplete. | Populate additional optional modules only after per-product/level eligibility is verified; add domain workflows and ledger coverage; owner browser/WAMP acceptance remains. |

## Additional official APEX menu categories — research backlog

The current official APEX menu exposes the following additional labels. They are added to the research scope, not marked as implemented verticals:

| Official menu group | Visible menu labels | Lenya starting point | Status |
|---|---|---|---|
| Food retail | Confectionery/nuts/dried fruit; supermarket | Store, inventory and restaurant primitives | Existing foundations; product-level workflows and profile mapping incomplete |
| Building/property | Iron, stone, tile/ceramic, glass, paint/tools, sanitary/building materials, real estate | Store, inventory, operations and project accounting | Research required; separate product/workflow evidence needed |
| Fashion/personal services | Clothing, bags/shoes, glasses, textile wholesale, salon management, cosmetics | Store and shared party/catalogue services | Research required; size/variant, service, appointment or commission requirements must be verified |
| Vehicle retail/services | Spare parts, tires, car wash, batteries | Store plus proposed auto-service domain | Research required; do not assume repair-order coverage from a retail listing |
| Digital/electronics | Computer/mobile/office machinery, home appliances, electronics, after-sales, watches | Store, serial/asset and warranty-adjacent primitives | Research required; warranty/repair claims need official product evidence |
| Precious metals/currency | Exchange; gold and jewelry | Finance, inventory and multi-currency primitives | Research required; domain rules, valuation and applicable legal controls must be specified before implementation |

The vendor menu is a discovery map only. A menu category does not prove a distinct current product, complete workflow specification, or API.

## Spad subsystem coverage map

The current 12-system Spad menu has been compared with the inspected Lenya codebase in [SPAD-CAPABILITY-MAP.md](SPAD-CAPABILITY-MAP.md). Key decisions:
- Accounting, treasury, payroll, inventory/trade and production have real Lenya routes/services/tests, but each still requires feature-by-feature source coverage.
- A dedicated fixed-asset register V1 exists; depreciation/tax books, insurance, stocktake, impairment/revaluation and journal bridge remain policy-gated. A nominal GL account is not a substitute for these lifecycle controls.
- Organizational procurement V1 now covers requisitions, department approvals, supplier comparison, budget commitments, PO handoff, partial receipts and payable reconciliation. Multi-request consolidation, delivery discrepancy/acceptance and approved thresholds/quorum remain future gaps.
- The Spad valued-inventory page advertises multiple valuation methods; Lenya's adopted costing policy remains moving weighted average. Treat any additional valuation method as a finance-policy change, not a routine parity edit.

## Cross-cutting capability comparison

| Capability | Lenya observation | Initial status |
|---|---|---|
| Workspace selection | Existing step-based creation UI and profile selection | Existing, incomplete for expanded catalogue |
| Workspace-scoped activation | Current persisted profile is Workspace-scoped | Existing primitive; pack installation/versioning required |
| Plan/module entitlements | Existing module allow-list and entitlement check | Existing; pack capability entitlements required |
| Versioning / upgrade | No industry-pack version/install record found | Workspace-scoped versioned installation, manifest hash and lifecycle revisions/events implemented |
| Dependency validation | Profile module list is fixed; no pack dependency resolver | Exact and bounded SemVer dependency contracts, missing-dependency and cycle validation implemented; no cross-pack dependency is currently declared |
| Safe deactivation | Historical data preservation policy not implemented for generic packs | Disable/reactivation state and immutable events implemented without deleting Workspace history; domain-specific archival rules remain pending |
| Workspace branding | No dedicated branding service/model detected | Workspace-scoped brand, versioned private logo assets, audit/quota and themed shell integration implemented; browser acceptance pending |
| API / connectors | Existing data exchange and API/webhook foundations need review | Existing foundations; each provider integration separate |
