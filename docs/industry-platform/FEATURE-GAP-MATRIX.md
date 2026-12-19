# Feature Gap Matrix

This is the initial gap matrix. “Existing” means source files/routes/tests were identified, not that every feature requested by the mission has been accepted or fully tested.

| Business family / capability | Holoo evidence | Lenya baseline | Initial status | Next validation |
|---|---|---|---|---|
| Retail / store | General store and occupational categories; product kits | Store catalogue, purchase, sales, POS and inventory | Existing, incomplete | Map each supported kit to the current operation/ledger and acceptance test. |
| Trading company | Official trading suite: accounting, treasury, trade, inventory, payroll, fixed assets, remote work | Business finance, operations, inventory, payroll, branches | Existing, incomplete | Verify ledger close, banks, documents, fixed assets and multi-company boundaries. |
| Distribution / field sales | Official connected-service navigation includes visitor/sales apps; add-on list includes distribution order-user and delivery slip terms | Shared customer/sales/inventory and export foundations; no complete distribution route module found | New implementation required / research required | Confirm official vistor/route/order/collection scope and design territory/visit lifecycle. |
| Manufacturing | Official production company suite and occupational manufacturing kits | BOM, production orders, work centres, scheduling, WIP and costing | Existing, incomplete | Compare formula production, scrap, by-products, capacity, costing and ledger posts. |
| Contracting / projects | Official contracting company solution; 9 subsystems are claimed, exact enumeration needs verification | Project Accounting, contracts, WBS/stages, valuations and workflow tests | Existing, incomplete | Compare all nine source areas and contract guarantees, payroll, inventory and remote-work needs. |
| Auto service | Official Auto Service product WP-PRODUCT-47821 | No dedicated repair/vehicle domain found | New implementation required | Extract exact service-order, vehicle and parts workflow from official manual. |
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
| Brand management | Not a Holoo-specific capability claim; required by Lenya mission | Workspace-scoped brand aggregate, versioned private logo assets, audit, quota, authenticated read/write endpoints and themed shell integration now exist | Baseline implemented; browser acceptance pending | Verify browser themes, responsive logo variants, upload abuse cases and cross-workspace isolation on the final CI head. |
| Industry Pack Engine | Not a Holoo product feature; target architecture for Lenya | Data-only schema and registry for all 14 current profiles; versioned Workspace install/event lifecycle; enable/disable/upgrade/reactivation; backend manifest/tenant/entitlement gates; disabled/incompatible navigation hiding; onboarding preview; server-owned routes/navigation/reports/roles/permission contributions validated by Laravel and Workspace catalogues | Platform baseline implemented and exact-head SQLite/MySQL/security CI passed; optional modules and per-vertical domain packs incomplete | Add optional feature choices, compatible version ranges, validated settings schemas and requirements-to-code/ledger coverage for each occupation. |

## Cross-cutting capability comparison

| Capability | Lenya observation | Initial status |
|---|---|---|
| Workspace selection | Existing step-based creation UI and profile selection | Existing, incomplete for expanded catalogue |
| Workspace-scoped activation | Current persisted profile is Workspace-scoped | Existing primitive; pack installation/versioning required |
| Plan/module entitlements | Existing module allow-list and entitlement check | Existing; pack capability entitlements required |
| Versioning / upgrade | No industry-pack version/install record found | New implementation required |
| Dependency validation | Profile module list is fixed; no pack dependency resolver | New implementation required |
| Safe deactivation | Historical data preservation policy not implemented for generic packs | New implementation required |
| Workspace branding | No dedicated branding service/model detected | New implementation required |
| API / connectors | Existing data exchange and API/webhook foundations need review | Existing foundations; each provider integration separate |
