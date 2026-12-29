# Holoo Source Catalogue

**Snapshot date:** 2026-12-21  
**Primary sources:** official Holoo website and Holoo Store.  
**Evidence rule:** distinguish claims on category pages from detailed product-level behaviour. No capability is considered universal unless the source explicitly states that.

## Official source map

| Source | URL | Observed evidence | Limitation |
|---|---|---|---|
| Holoo corporate site | https://holoo.co.ir/ | APEX occupational categories, corporate solutions, connected services and software families. | Navigation and category marketing are not detailed technical specifications. |
| Holoo Store accounting catalogue | https://holoostore.com/product-category/نرم-افزار-حسابداری-هلو | Reports 60 results; categories include occupational, company, connector, CRM, remote access and Spad products. | The listing view is paginated/partial; 60 is the catalogue result count, not the number of verified occupational software products. |
| Holoo add-on capabilities | https://holoo.co.ir/امکانات-افزودنی/ | Names and short descriptions for many optional add-ons. | Product/level eligibility must be checked on the actual product order page. |
| Connected products | https://holoostore.com/product-category/افزونه-های-متصل-به-نرم-افزار-هلو | Reports 20 connected-product results and lists connector/CRM/loyalty/web services. | A listed connector is not proof of an open API or an available Lenya integration. |
| Holoo Help | https://help.holoo.co.ir/ | Online help/manual portal. | Detailed product help was not fully crawled in this baseline. |
| Spad family | Official Spad site navigation and product pages. | Twelve separately named systems are listed: accounting, treasury, payroll, quantity inventory, quantity+value inventory, trade, fixed assets, quantity procurement, quantity+value procurement, quantity production, quantity+value production and the taxpayer system. | The public menu is a system catalogue, not a guarantee that all systems are included in every bundle; individual product pages state prerequisites and product-level eligibility still needs order-page/manual verification. |

## Spad product-system review — 2026-12-19

The current official Spad menu presents **12 separately named systems**, not just the earlier seven-system shorthand:

1. Accounting.
2. Receipts and payments (treasury).
3. Payroll.
4. Quantity inventory.
5. Quantity + value inventory.
6. Trade (purchasing and sales).
7. Fixed assets.
8. Organizational procurement — quantity.
9. Organizational procurement — quantity + value.
10. Production — quantity.
11. Production — quantity + value.
12. Taxpayer system.

The detailed source-to-code comparison is in [SPAD-CAPABILITY-MAP.md](SPAD-CAPABILITY-MAP.md). Public product-page claims reviewed in this pass include:
- Accounting: standard charts for manufacturing/trading/services, group/total/detail and four analytical levels, multi-level cost centres, cost centres and currency per journal line, journal aggregation/reversal and period close.
- Treasury: cash/bank/petty cash, cashier and cheque-book setup, incoming/outgoing cheque lifecycle, facilities/instalments, approval queues, bank statement reconciliation by spreadsheet and POS-terminal integration claims.
- Payroll: seniority, group benefits/deductions, annual leave and leave reserve, bonuses/severance, advances/loans, employment/insurance classifications, tax, attendance-terminal connection claim and journal export.
- Quantity+value inventory: FIFO, LIFO, average and specific identification/expiry valuation claims; serial tracking, units, stocktake and inventory kardex.
- Trade: quotes and orders, conversion to invoices, temporary/confirmed invoices, commissions by region/agent/customer/item, consignment, returns and reporting.
- Fixed assets: asset hierarchy, plate/ID, location, audit/maintenance, insurance, transfers/disposal and separate organizational/tax depreciation methods.
- Procurement: organization-unit requests, conversion to receipts/issues, approval workflow and supplier/stock/budget controls; the valued version page indicates dependency on quantity procurement/inventory.
- Production: formulas and decomposition formulas, material shortage display, production receipts/material issues, capacity estimate and cost at issue/output.
- Taxpayer: advertised direct sending of sales/correction/cancellation/return electronic invoices and status/re-submit visibility.

These are public vendor claims, not a complete user manual. Do not assume every system is part of every commercial bundle; the site lists separate bundle prerequisites on some product pages. Keep exact workflow and API questions in the research backlog.

## Official occupational catalogue

The Holoo Store general accounting catalogue currently reports **60 results**. The first inspected listing exposes, among its non-restricted visible product entries:

| Official product title | Store product code | Evidence available in this pass |
|---|---|---|
| Company accounting | Listing entry | Corporate product family; detailed corporate product page requires continued extraction. |
| Manufacturing company | Listing entry | Corporate manufacturing product family; detailed corporate product page requires continued extraction. |
| Auto-service panel | WP-PRODUCT-47821 | Product order page lists selectable software levels and a product-specific add-on set. |
| Sports-facility panel | WP-PRODUCT-47811 | Product order page lists selectable levels and a smaller product-specific add-on set. |
| Medical-practice management panel | WP-PRODUCT-47792 | Product order page lists selectable levels, included add-ons and selectable add-ons. |
| Beauty-clinic panel | WP-PRODUCT-47774 | Product order page lists a large set of product-specific selectable add-ons. |
| Cafe panel | WP-PRODUCT-35204 | Product-specific add-on list includes multi-warehouse transfer, intermediary, stock ledger, barcode, serial and other kits. |
| Bread and grain-products panel | WP-PRODUCT-35191 | Product-specific add-on list includes price types, stock ledger, dual units, freight, cheque print and formula-related add-ons. |
| Rental-goods panel | WP-PRODUCT-34463 | Product-specific add-on list includes serial, dual units, freight, reports and formula-related add-ons. |
| Scrap and recycling panel | WP-PRODUCT-25348 | Product-specific option set was visible; operational domain specification remains incomplete. |
| Insurance-agency panel | WP-PRODUCT-25344 | Product-specific option set was visible; insurance workflow specification remains incomplete. |

The category also links to trading, production and contracting company products. The official Home page's APEX menu groups additional occupational categories under food, construction/property, fashion/apparel, vehicle services, electronics/digital, and gold/currency. Those category names widen the research scope; they do not prove that every item has a separate product currently orderable in the Store.

**Important:** this report intentionally does not reproduce unrelated restricted product categories that may appear in the Store catalogue.

## Company and organizational products

The official site identifies separate company solutions for:
- trading companies;
- manufacturing companies;
- contracting companies;
- an organizational BPMS product.

The corporate pages describe subsystem groupings rather than a single feature set:
- Trading: accounting, treasury, trade, inventory, payroll, fixed assets and remote work.
- Manufacturing: accounting, treasury, trade, inventory, manufacturing, payroll, fixed assets and remote work.
- Contracting: the page describes nine subsystems and names accounting, treasury, trade, inventory, manufacturing, payroll, contracting assets and remote work. The exact nine-part count is not reconciled by the summary text and must be checked against the detailed page/manual before using it as a definitive module count.

## Product-specific kit evidence

Each product ordering page states that the purchaser chooses a software level first and that the optional kits shown are the kits for that selected level; several kits may be selected together. Therefore the kit matrix must be product-and-level scoped.

Examples visible in official order-page HTML:
- Auto service: price types, value stock ledger, invoice summary, serials, free-gift invoice, line commission, default descriptions, dual inventory unit, unsold-product report, merchandise subledger, consolidated documents, cheque print, free headings, user performance, decimal documents, formula production, SMS and tax connector.
- Sports facilities: restricted set including serials, line commission, dual inventory units, freight, user-performance report, decimal documents and tax connector.
- Medical practice: a small required/add-on set, plus options such as digital scales, guarantee cheques, stock units, invoice freight, temporary/permanent documents, bank reconciliation and reporting kits.
- Beauty clinic: an extensive optional set including cost centres, price lists, serials, instalments, commissions, inventory tools, reports and multi-currency.
- Cafe: inventory transfer, intermediary, stock ledger, invoice summaries, serial, barcode, user reports, offline barcode and decimal-document kits.
- Bread/grains: the current page shows price tiers, product kardex, invoice summary, dispatch slip, serials, line commission, dual units, document consolidation, aggregated reports, freight, cheque print, user reports, decimal documents, SMS and tax connector; selectable examples include digital scales, cost/revenue centres and bank/cheque tools. A complete recipe/batch/oven workflow is not evidenced by this page.
- Rental goods: serial, dual units, freight, stock and document-summary/reporting kits.
- Scrap/recycling: the current WP-PRODUCT-25348 page visibly separates add-ons from selectable features. Examples include digital scales, intermediary, purchase-cost allocation, package quantity, a scrap-invoice account heading, multi-currency and inventory tags. These do not prove certified weighing, grading, contamination policy or complete settlement.
- Insurance: the current WP-PRODUCT-25344 page lists row commissions and user-performance reporting among add-ons, and options such as guarantee cheques, dual units, intermediary, bank reconciliation, multi-currency and tax connector. These do not prove policy/coverage/renewal/claim or insurer-side accounting workflows.

## Add-on catalogue: observed examples

The official add-on page explicitly says features may be purchased separately and added to the software. It lists examples across these groups:

- **Documents/accounting:** decimal documents, document summary/merge, temporary/permanent document conversion, free accounting headings, multi-company document consolidation, cost/revenue centres, reports and custom invoice/report printing.
- **Sales/purchasing:** multiple price types (the main add-on page describes 10 prices per item), customer/partner prices, gift invoices, line commission, commission by gross profit, consignment invoice, invoice-by-invoice settlement, purchase invoice cost, freight and percentage-based services.
- **Inventory:** value stock ledger, serial numbers, dual inventory units, three-unit inventory, warehouse transfer, barcode design/printing, offline barcode scanner, stocktake tags and digital scale.
- **Banking/receivables:** cheque maturity calculations, guarantee cheques, cheque books, instalments, bank reconciliation, detailed customer payment reports and cheque limits.
- **Administration:** user access levels, user activity reports, party/cheque region grouping, blacklist, intermediary, seller-code control and default descriptions.
- **Other capabilities:** SMS, tax interface, multi-currency, Gregorian date, display devices, formula production and automatic formula-based production.

The official page shows a feature name and, for selected entries, a short description. The exact accounting semantics and restrictions still need source-by-source verification before designing a Lenya equivalent.

## Connected services and integrations

Official pages list examples such as:
- WooCommerce/e-commerce connector;
- Webcom web service for websites, CRM and mobile apps;
- CRM connection service;
- visitor/sales applications;
- remote access;
- online reports / report tools;
- customer-club and retention products;
- SMS services;
- web design;
- office automation and IT/security products.

These are separately listed services/products. Do not represent a connector as natively supported by Lenya until the provider, API, authentication, synchronization, failure handling and contract have been tested.

## Official navigation and catalogue refresh — 2026-12-19

A live refresh of the vendor's official pages confirms the following scope and limits:

- The Holoostore accounting-software category currently reports **60 results**. Its visible first-page occupational cards include company/trading/production software and dedicated cards for auto service, sports facilities, medical practice, beauty clinics, cafe, bread/grains, rental goods, scrap/recycling and insurance agency. The displayed result count is not a count of verified occupational products.
- The Holoostore all-products page currently reports **92 results** across product families and connected solutions. It must not be interpreted as 92 occupational software packs; the all-products page also contains integration/service and business-solution listings.
- The official Holoo APEX menu exposes further category labels: food (cafe/restaurant, confectionery/nuts/dried fruit, supermarket); building/property (iron, stone, tile/ceramic, glass, paint/tools, sanitary/building materials, real estate); fashion/personal services (clothing, bags/shoes, glasses, textile wholesale, salon management, cosmetics); vehicle services (spare parts, tires, car wash, batteries); digital/electronics (computer/mobile/office machinery, home appliances, electronics, after-sales, watches); and precious metals/currency (exchange, gold/jewelry). These are menu labels, not proof that every label has a currently orderable standalone product or a known workflow.
- The current Spad site separates systems for accounting, treasury/receipts/payments, payroll, quantity inventory, quantity+value inventory, trade, fixed assets, organizational procurement (quantity and quantity+value), production (quantity and quantity+value), and the taxpayer system. This expands the earlier seven-product shorthand and requires a system-by-system boundary/feature comparison.
- The official Help portal currently separates SPAD, APEX and Android panel guides. The portal landing page does not itself constitute a complete manual crawl; detailed guides remain to be extracted.
- Official entry points: [Holoostore accounting category](https://holoostore.com/product-category/نرم-افزار-حسابداری-هلو), [all Holoostore products](https://holoostore.com/?catalog=1), [Holoo APEX menu](https://holoo.co.ir/), [Spad systems](https://spad.ir/), and [Holoo Help](https://help.holoo.co.ir/).

**Evidence rule:** keep these menu/category names at "research required" until the relevant product page, software level, option set and official manual are inspected. Do not copy kit eligibility from one product to another.

## Auto-service product page inspection — 2026-12-19

- Official Store product: "پنل تخصصی اتو سرویس", product code `WP-PRODUCT-47821`.
- The order page requires the buyer to choose a software level first; it states that only kits for that level are displayed and that multiple kits may be selected together.
- The publicly rendered option list contains accounting, invoice, inventory, serial-number, barcode-adjacent, commission, warehouse-transfer, reporting, formula-production and related add-on choices.
- The page does **not** document a complete vehicle-maintenance or repair-order lifecycle in the inspected public HTML. In particular, intake, vehicle history, inspection, technician assignment, labor tracking, parts consumption per repair, customer approval and repair-state transitions remain unverified.
- Reuse Lenya's existing store/inventory/finance primitives, but do not claim those primitives constitute a complete auto-service domain. Obtain the official manual or a validated product workflow before adding dedicated repair entities and ledger postings.

Source: [Official Holoo Store auto-service product page](https://holoostore.com/product/نرم-افزار-حسابداری-اتوسرویس-هلو).

## Official Holoo Software channel refresh — 2026-12-19

The public Telegram channel `@Holoo_Software` identifies itself as **گروه فناوری اطلاعات هلو** and links to the official `holoo.co.ir` and Holoostore sites. It is useful as a vendor-published update feed, but individual short posts and promotional videos are not substitutes for versioned product manuals.

The currently visible channel content creates these validation leads:

- **APEX stocktake:** a post describes aligning recorded inventory with physical counts through counting, recording actual quantities and final confirmation. Compare the exact role/approval, variance and kardex behavior against Lenya's existing stocktake workflow.
- **Financial year-end close:** a post references closing accounts to prepare balance sheet and profit/loss reporting. Verify the close/lock/reopen semantics and retained-period reporting before claiming equivalent period-close functionality in Lenya.
- **Spad payroll posting:** a post advertises payroll and automatic recording of salary-payment journals. Lenya already has a payroll-to-ledger service; compare account mapping, payment-vs-accrual timing, correction/reversal behavior and idempotency against the detailed Spad manual.
- **Tax document submission:** a post says the newer Holoo version can upload tax ledgers/documents electronically. Treat the actual tax gateway, accepted file formats, legal authorization, acknowledgements and retry/reconciliation contract as unverified until the official guide and a sandbox contract are reviewed.
- **Nila e-commerce connector:** the channel promotes synchronization between an online store and Holoo. The provider/API, OAuth or token model, inventory conflict rules, order idempotency and failure-recovery contract are not documented by that post; Lenya must not display this as a live connection until a real provider contract is implemented and tested.
- **Occupational breadth:** the channel claims solutions for more than 150 occupations. This is a vendor marketing claim, not a verified list of 150 separate current product pages or software kits; retain the catalogue pagination/product-level verification backlog.

Source: [Holoo Software official public channel](https://t.me/Holoo_Software). The channel profile links to [Holoo](https://holoo.co.ir/) and [Holoostore](https://holoostore.ir/).

## Level-first product configurators — sample product-page inspection — 2026-12-19

A fresh inspection of the first visible set of non-restricted occupational product pages confirms a common order-page contract: the buyer selects a software level first; the page says that only kits belonging to that level are then shown; and multiple kits may be selected together. The same page distinguishes **add-on** options from **selectable** options. The actual level-specific selection state is rendered in a dynamic control and was not fully exposed in the public HTML capture, so the complete kit matrix is still not verified.

| Official product page | Product code | What the public order page exposes | What it does not prove |
|---|---|---|---|
| [Corporate](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%B4%D8%B1%DA%A9%D8%AA%DB%8C-%D9%87%D9%84%D9%88-apex) | WP-PRODUCT-2061848 | Document summary, serial numbers, bonus invoices, row commissions, dual units, document consolidation, aggregated reports, user-activity reports and tax-interface options. | Complete company accounting, period close, approval or consolidation semantics. |
| [Manufacturing](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%AA%D9%88%D9%84%DB%8C%D8%AF%DB%8C-%D9%87%D9%84%D9%88-apex) | WP-PRODUCT-2061823 | Break-down, formula production, kiosk, RFID, reporting and tax-interface options. | A complete production state machine, MRP, capacity planning, scrap/by-product valuation or WIP posting rules. |
| [Auto service](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A7%D8%AA%D9%88%D8%B3%D8%B1%D9%88%DB%8C%D8%B3-%D9%87%D9%84%D9%88) | WP-PRODUCT-47821 | Price tiers, serials, formula production, product ledgers, user reports and general invoice/inventory options. | A complete vehicle intake, repair order, technician, inspection, labor, parts-per-repair or customer-approval lifecycle. |
| [Sports facilities](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A7%D9%85%D8%A7%DA%A9%D9%86-%D9%88%D8%B1%D8%B2%D8%B4%DB%8C-%D9%87%D9%84%D9%88-ape) | WP-PRODUCT-47811 | A level-first configurator with general reporting, user performance, formula-production and fiscal add-ons. | Facility booking, class scheduling, member attendance, subscriptions or access-control workflows. |
| [Medical practice](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D9%85%D8%AF%DB%8C%D8%B1%DB%8C%D8%AA-%D9%85%D8%B7%D8%A8-%D9%87%D9%84%D9%88-apex) | WP-PRODUCT-47792 | A level-first configurator and mainly general accounting/reporting/tax options in the visible order-page section. | Patient records, clinical notes, appointment scheduling, prescription or medical-data privacy controls. |
| [Beauty clinics](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%DA%A9%D9%84%DB%8C%D9%86%DB%8C%DA%A9-%D8%B2%DB%8C%D8%A8%D8%A7%DB%8C%DB%8C-%D9%87%D9%84%D9%88) | WP-PRODUCT-47774 | Visible selectable options are predominantly financial and invoice features. | Client treatment records, consent, appointments, staff/service commissions or sensitive-record access policy. |
| [Cafe](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%DA%A9%D8%A7%D9%81%D9%87) | WP-PRODUCT-35204 | Inter-warehouse transfer, intermediary, product kardex, dual units, barcode printing, SMS and fiscal options. | Recipe/ingredient depletion, table service, reservations, waitlist, kitchen display or delivery dispatch. |
| [Bread and grain products](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D9%86%D8%A7%D9%86-%D9%88-%D8%BA%D9%84%D8%A7%D8%AA) | WP-PRODUCT-35191 | Current page shows a level selector, price tiers, product kardex, invoice summary, dispatch-slip print, serials, line commission, dual units, document consolidation, aggregated reports, freight, cheque print, user reports, decimal documents, SMS and tax connector; selectable options include digital scales, cost/revenue centres, customer pricing, cheque and bank tools, inventory and reporting options. | A complete recipe, ingredient depletion, production batch, oven schedule, wastage/yield or POS-hardware contract; the visible page does not expose a complete level-to-kit matrix. |
| [Rental goods](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A7%D8%AC%D8%A7%D8%B1%D9%87-%DA%A9%D8%A7%D9%84%D8%A7-%D9%87%D9%84%D9%88) | WP-PRODUCT-34463 | Serial, dual-unit, formula production, freight and general order/report options. | Rental contracts, deposit handling, availability calendar, dispatch/return inspections, damage charges or late fees. |

### Rental goods configurator observation — 2026-12-20

The official [Rental Goods product page](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A7%D8%AC%D8%A7%D8%B1%D9%87-%DA%A9%D8%A7%D9%84%D8%A7-%D9%87%D9%84%D9%88) (WP-PRODUCT-34463) visibly presents a software-level selector. Its page text says the selectable kits are filtered by the chosen level and that more than one kit can be selected; it also distinguishes “add-ons” from “selectable features”. The exact level names and complete level-to-kit matrix were not exposed in the inspected static page capture, so no edition names or kit eligibility are inferred here. The page does not itself document a complete reservation/contract/deposit/return/late-fee state machine; those operational details remain unverified vendor parity and are implemented only where separately specified as Lenya product requirements.
| [Scrap and salvage](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%B6%D8%A7%DB%8C%D8%B9%D8%A7%D8%AA-%D9%88-%D8%A7%D9%88%D8%B1%D8%A7%D9%82%DB%8C-%D9%87%D9%84%D9%88) | WP-PRODUCT-25348 | Current page shows a level selector; add-ons include dispatch-slip print, serials, line commission, dual inventory units, freight, user reports, formula-production option, decimal documents and tax connector; selectable options include digital scales, intermediary, purchase-cost allocation, quantity per package, scrap-invoice account heading, multi-currency, inventory tags and customer/debtor reports. | The visible options do not document certified weight-ticket reconciliation, contamination deductions, commodity pricing rules, legal material eligibility or a complete settlement lifecycle. |
| [Insurance agency](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A8%DB%8C%D9%85%D9%87) | WP-PRODUCT-25344 | Current page shows a level selector; visible add-ons include serials, gift invoices, row commissions, user-performance reports and decimal documents; selectable options include guarantee cheques, dual units, intermediaries, check registers, purchase cost allocation, delivery/freight, bank reconciliation, multi-currency and tax connector. | No policy contract, insured object, coverage, premium schedule, policy issuance, renewal/claim workflow or insurer-side settlement API is documented in the visible order-page options. |

## Direct product-order page verification — 2026-12-20

The following three official Holoo Store pages were opened directly and their currently visible HTML was inspected on 2026-12-20:

| Product | Official page | Observed selector contract | Visible add-ons | Visible selectable examples | Explicitly not proven |
|---|---|---|---|---|---|
| Bread and grain products — WP-PRODUCT-35191 | [Official order page](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D9%86%D8%A7%D9%86-%D9%88-%D8%BA%D9%84%D8%A7%D8%AA) | Buyer chooses software level; page says only that level's kits are shown and multiple kits may be selected. | Price tiers, product kardex, invoice summary, dispatch slips, serials, row commissions, dual units, document consolidation, aggregated reports, freight, cheque print, user reports, decimal documents, SMS, tax connector. | Digital scales, cost/revenue centres, customer/partner prices, cheque tools, offline barcode, stock and financial reporting options. | Complete bakery recipe, ingredient depletion, production-batch yield, oven scheduling, wastage controls and device protocol. |
| Scrap and salvage — WP-PRODUCT-25348 | [Official order page](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%B6%D8%A7%DB%8C%D8%B9%D8%A7%D8%AA-%D9%88-%D8%A7%D9%88%D8%B1%D8%A7%D9%82%DB%8C-%D9%87%D9%84%D9%88) | Same level-first, level-filtered, multi-select text. | Dispatch slips, serials, gift invoices, row commission, dual units, freight, user reports, formula-production option, decimal documents and tax connector. | Digital scales, intermediary, purchase-cost allocation, quantity per package, scrap-invoice account heading, multi-currency, inventory tags, customer/debtor reports. | Certified weight tickets, calibrated-scale integration, grading/deduction rules, material eligibility, commodity pricing and full settlement lifecycle. |
| Insurance agency — WP-PRODUCT-25344 | [Official order page](https://holoostore.com/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A8%DB%8C%D9%85%D9%87) | Same level-first, level-filtered, multi-select text. | Serial numbers, gift invoices, row commissions, user-performance reports and decimal documents. | Guarantee cheques, dual units, intermediary, cheque registers, purchase-cost allocation, delivery/freight, bank reconciliation, multi-currency and tax connector. | Policy coverage, insured objects, premium rating/calendars, issuance, renewal/claim and insurer-side settlement/API. |

**Commercial semantics:** the page explicitly labels two different option groups (“add-ons” and “selectable features”). The dynamic level selector did not expose a complete static level-to-kit mapping in the inspected HTML; no level name or kit entitlement is inferred from this snapshot.

### Implications for Lenya

1. The pack configuration model must treat software level as a first-class selector and kit selection as a level-filtered, multi-select allow-list. A single flat optional-module list is not enough to prove compatibility.
2. The same generic capabilities appear across different product families, but each page exposes a different subset. Model reusable capability definitions separately from product/level eligibility; never assume every product inherits the same kit list.
3. The visible page distinguishes “add-ons” from “selectable features”; preserve that difference in the product schema until a detailed guide clarifies the commercial and entitlement semantics.
4. Clinic, sports, café, rental, scrap and insurance names are occupational labels, not evidence that the full operational lifecycle is documented. Keep those domain-specific workflows marked **research required** until the relevant manuals and product-level kit matrix have been inspected.
5. The public HTML exposes the product code and visible options but not a fully enumerated level-to-kit matrix in the selection control. Do not invent software levels or infer kit eligibility from the common add-on list.

## Research backlog

1. Crawl all pages of the 60-result catalogue and save a dated product list with canonical product URLs.
2. Open every relevant product page, select each software level if publicly inspectable, and record its full available/optional kit matrix.
3. Review the Spad accounting, inventory, treasury, trade, payroll and assets manuals individually.
4. Read the corporate contracting and manufacturing manuals and reconcile the contracting subsystem count.
5. Review the official help portal, API/Web-service descriptions, tax-interface conditions and hardware compatibility manuals.
6. Obtain a current manufacturer-owned Wood/MDF product manual and edition/kit eligibility table. The secondary reseller description is not a manufacturer specification.
7. Mark inaccessible, ambiguous or non-documented items as **Research required**, not verified features.


## Official APEX and occupational refresh — 2026-12-20

### Catalogue scope and count

- Official index reviewed: [Holoo APEX products](https://holoo.co.ir/products/).
- The visible APEX occupational menu is grouped into six public categories with 27 visible entries: Food (3), Building/property (7), Fashion/personal services (6), Vehicles (4), Digital/electronics (5), and Valuable items/services (2).
- The 27 entries are menu categories, not a count of the complete public store, manuals, optional kits, or all products.
- APEX and Holoo Store pages expose different catalogue scopes. Product-result counts from one page must not be added to or used as a substitute for the menu count.
- The detailed 27-entry profile map, page links and Lenya coverage are maintained in [OCCUPATIONAL-DOMAIN-MATRIX.md](OCCUPATIONAL-DOMAIN-MATRIX.md).
- Marketing copy refers to 150 specialist/occupational software packages. That number is not treated as 150 unique verified product URLs, product SKUs, manuals or active software licences.

### Visible APEX menu map

| Group | Visible category labels | Lenya mapping |
|---|---|---|
| Food (3) | Cafe/restaurant; confectionery/nuts/dried fruit; supermarket | `commercial.restaurant`, `commercial.cafe`, `commercial.confectionery`, `commercial.supermarket` |
| Building/property (7) | Iron; stone; tile/ceramic; glass; paint/tools; building/sanitary materials; real estate | `commercial.iron`, `industrial.stone_processing`, `commercial.tile_ceramic`, `commercial.glass`, `commercial.paint_tools`, `commercial.building_materials`, `commercial.property_agency` |
| Fashion/personal services (6) | Clothing; bags/shoes; eyewear; textile wholesaler; hair salon; cosmetics | `commercial.clothing`, `commercial.bags_shoes`, `commercial.eyewear`, `commercial.textile_trade`, `commercial.hair_salon`, `commercial.cosmetics` |
| Vehicles (4) | Auto parts; tire; car wash; battery | `commercial.auto_parts`, `commercial.tire`, `commercial.car_wash`, `commercial.battery` |
| Digital/electronics (5) | Computer/mobile/office machinery; home appliances; electronics; after-sales service; watch | `commercial.computer_mobile`, `commercial.home_appliances`, `commercial.electronics`, `commercial.after_sales`, `commercial.watch` |
| Valuable items/services (2) | Currency exchange; gold/jewellery | `commercial.currency_exchange`, `commercial.gold_jewelry` |

### Standalone official product pages outside the 27-entry menu

The product IDs below are the public catalogue identifiers as observed in the official product/source review. A product listing or selector does not establish that its software-level kits are available in every edition.

| Product | Public source identifier | Publicly visible scope | Lenya mapping / evidence boundary |
|---|---|---|---|
| Auto Service | `WP-PRODUCT-47821` | Vehicle intake, service categories, service invoice and related inventory/finance references | `commercial.auto_service` / `auto_service`; Lenya V1 records vehicle intake, inspection, estimate, customer approval, technician/labour, final QC and delivery evidence with stage gates; parts consumption, Inventory reservation, invoice posting and technician costing remain pending. |
| Sports Facilities | `WP-PRODUCT-47811` | Customers/members, courses/classes, trainers and sports-facility services | `commercial.sports_facility` / `sports_facility`; membership activation requires a member reference, facility booking requires booking/attendance references, schedule conflicts are rechecked on edit and cancelled bookings release slots; trainer commission, payroll and access-control integration remain pending. |
| Medical Practice | `WP-PRODUCT-47792` | Appointment and medical-office management functions | `commercial.medical_practice` / `medical_practice`; administrative-only appointment log with fixed title, UUID-only opaque reference, no clinical record/diagnosis/prescription, no direct patient contact fields and no free-form clinical notes; confirmation and attendance use administrative references only, with practitioner schedule conflict checks in V1. |
| Beauty Clinic | `WP-PRODUCT-47774` | Customers, staff, services/packages and scheduling/commission claims | `commercial.beauty_clinic` / `beauty_clinic`; appointment/service-package V1 with room/specialist conflict checks; service start/completion uses consent/completion references only (no consent text or clinical notes); consent capture policy, sensitive treatment records, commission policy and legal/privacy review remain pending. |
| Bread and Grain | `WP-PRODUCT-35191` | Ingredient/formula, batch production, waste/shortage and specialist production reporting claims | `industrial.bakery_grains` / `bakery_grains`; batch V1 captures planned/actual quantities, waste, lot and dates and requires quality-check evidence before release and Store sale reference before sold; formula costing, ingredient depletion, scale/barcode and ledger handoff remain pending. |
| Wood and MDF | No manufacturer-owned manual was captured in this review; secondary [Holoocenter reseller page](https://www.holoocenter.com/نرم-افزار-هلو-چوب-و-mdf/) only | Reseller description mentions raw-material/product records, production orders, formula references, cost allocation, inventory transfer and stocktake; not verified against a manufacturer manual or edition/kit matrix | `industrial.wood_mdf` / `wood_mdf`; production-job V1 now gates work-order, formula/waste estimate, quote, customer approval, material-issue, assembly/QC and delivery handover references. It still records references only; board optimization, actual material consumption, costing and Inventory reconciliation remain pending. No machine-control or cutting instructions. |
| Distribution | Product-specific page on the official APEX catalogue | Field sales/dispatch, unit-of-measure and collection features are advertised | `commercial.distribution` / `distribution`; run/stop V1 requires complete contiguous stop sequence before dispatch, resolves all child stops before closure and coordinates pre-dispatch cancellation; mobile agent app, live route optimisation and collection settlement remain pending. |
| Scrap and Recycling | `WP-PRODUCT-25348` | Weighing, material/grade, broker/party and settlement-related claims | `industrial.recycling` / `recycling`; non-hazardous material lots require weigh-ticket, grade, agreed-rate and external-settlement evidence; no hazardous materials or automatic Lenya ledger posting; certified scale and inventory integrations remain pending. |
| Insurance Agency | `WP-PRODUCT-25344` | Policy administration, renewal, commission and accounting claims | `commercial.insurance_agency` / `insurance_agency`; administrative policy/claim lifecycle with active same-branch policy/date checks and documentation, insurer-case and decision evidence gates; no insurer API, premium rating, coverage determination or automatic commission posting. |
| Rental Goods | `WP-PRODUCT-34463` | Product page exposes software-level selection and separately grouped kit options; exact edition eligibility and detailed manual semantics remain unverified | `commercial.rental_goods` / existing Rental Goods V1; full vendor parity not claimed. |
| Medical/Laboratory Supplies | `83611`, `83612`, `83613`, `83641`, `83644` | Multiple product/edition identifiers, stock, supplier and inventory claims | `commercial.medical_supplies` / `retail_trade`; general product/serial/stock references only; no patient, prescription, controlled medication or clinical service workflow. |
| Tannery | `22532`, `22533` | Inventory, sales/purchases and production-related claims | `industrial.tannery` / `general_manufacturing`; generic manufacturing workflow only; no hazardous chemical/process instructions or vendor parity claim. |
| Print/Copy Centre | Official APEX menu/product listing | Specialist print/copy centre listing | `commercial.print_copy_center` / `print_service`; print-job, copies, paper and finishing references V1; exact manual and kit eligibility pending. |
| HVAC service | Official APEX menu/product listing | Specialist heating/cooling service listing | `commercial.heating_cooling` / `hvac_service`; administrative service request/visit V1; no equipment installation/manipulation guidance. |
| Catering | Official APEX menu/product listing | Specialist catering/product listing | `commercial.catering` / `catering_service`; event, guest count and preparation references V1. |
| Produce market | Official APEX menu/product listing | Specialist fruit/vegetable retail listing | `commercial.produce_market` / `food_retail`; lot/expiry/quality references V1. |

### Kit, edition and manual verification policy

For every product, the evidence record must separate:
1. the official product listing and its product identifier;
2. the exact software level/edition selector options;
3. the kit options displayed for that specific level;
4. the official help/manual section that confirms each detailed workflow;
5. the actual Lenya route, service, permission, report and ledger effect.

Where any one of these is missing, the evidence remains “listed / partially verified” and must not be upgraded to “full parity”. An optional kit is not enabled for a profile until the product-level eligibility and operational requirements are verified.


## Live official-source verification — 2026-12-20

### APEX occupational menu

The official [Holoo APEX product catalogue](https://holoo.co.ir/products/) was opened and checked on 2026-12-20. Its visible occupational menu contains 27 category links across six menu headings:

| Live menu heading | Visible links |
|---|---:|
| Food and restaurant | 3 |
| Building services and property | 7 |
| Fashion and clothing | 6 |
| Vehicle services | 4 |
| Electronics and digital | 5 |
| Gold, currency and coins | 2 |
| **Total visible APEX menu categories** | **27** |

This is a count of the currently visible APEX occupational menu, not a count of every Holoo product, Store catalogue item, connector, corporate suite or Spad product. Standalone product-order pages and corporate products are separate evidence sets.

### Direct order-page evidence captured in this verification pass

The following three official order pages were fetchable on 2026-12-20. Each page exposes a software-level selector and says that the kits shown are filtered to the selected level and that more than one kit may be selected:

| Product | Product code | What the live page confirms | Evidence boundary |
|---|---|---|---|
| [Bread and grain panel](https://holoostore.com/product/نرم-افزار-حسابداری-نان-و-غلات) | `WP-PRODUCT-35191` | Level selector; distinct add-on and selectable-feature groups. Current visible add-ons include price tiers, product kardex, invoice summary, dispatch-slip print, serials, line commission, dual stock units, consolidation/aggregate reports, freight, cheque print, user reports, decimal documents, SMS and tax connector. Selectable options include digital scales, cost/revenue centres, customer pricing, cheque and inventory/reporting options. | The captured page does not statically expose the complete level-to-kit eligibility table or a full production/recipe manual. |
| [Scrap and salvage panel](https://holoostore.com/product/نرم-افزار-حسابداری-ضایعات-و-اوراقی-هلو) | `WP-PRODUCT-25348` | Level selector and separate groups. Visible selectable options include digital scales, intermediaries, purchase-cost allocation, package quantity, invoice account headings, multi-currency, inventory tags and debtor reports. | The page does not document certified weighing, calibration, contamination deductions, allowed-material rules or a full settlement lifecycle. |
| [Insurance agency panel](https://holoostore.com/product/نرم-افزار-حسابداری-بیمه) | `WP-PRODUCT-25344` | Level selector and separate groups. Visible options include serial numbers, row commission, user-performance reports, decimal documents, cheque tools, dual units, intermediary, bank reconciliation, freight and tax connector. | The visible options do not document policy coverage, insured objects, premium rating, claims, renewal rules or insurer-side settlement/API. |

The official product page for Distribution was opened and its visible features are summarized below. Official manufacturer product bodies for Sports Facilities, Medical Practice and Beauty Clinic were not retrievable in this pass; they remain title/menu-level evidence only. Auto Service and Wood/MDF capabilities below come from a third-party reseller page, not a manufacturer manual. Do not infer kit eligibility, installed edition or full lifecycle parity from an inaccessible page or a reseller product description.

### Official training and help material

- The live [Holoo Academy APEX occupational-training category](https://holooacademy.com/courses?category=holoo-apex-business-types-training-category) listed 11 published training courses on 2026-12-20. Visible subjects include restaurant, fashion/apparel, auto parts, salon, distribution, glass, after-sales, home appliances, confectionery/nuts, building materials and mobile/computer retail.
- The [Academy guidebook category](https://holooacademy.com/courses?category=user-guides-category) listed five booklets: period closing, becoming an accountant, tax-payer system, Holoo terminology and add-on features.
- The [Holoo online-help landing page](https://help.holoo.co.ir/) links APEX, Spad and Android help areas and points users to text/video learning material. The landing page itself is not a product-specific workflow manual.

These public courses/booklets are useful discovery and training references, but they are not a complete technical specification for every industry, software level or selectable kit. Each detailed workflow still needs a product-specific manual/edition matrix or a verified configured selector before Lenya can claim vendor parity.





## Additional occupation and operations verification — 2026-12-20

### Manufacturer product page: distribution

The manufacturer-owned [Holoo APEX distribution product page](https://holoo.co.ir/product/نرم-افزار-حسابداری-پخش-2/) was opened on 2026-12-20. Its visible feature summary explicitly describes an Android order-taking application for sales visitors and includes sales-agent definitions, daily sales monitoring, target tracking, line/tiered commission, dual product units, warehouse transfers, stocktake, multiple sale prices, purchase/sales/financial operations, pre-invoices and consignment invoices, unsettled-invoice monitoring, intermediary commission and detailed sales/stock/receivables reports.

**Lenya mapping and gap:** `commercial.distribution` currently supports a delivery-run parent, delivery-stop child records, stop sequencing, same-branch parent validation and status tracking. The existing Store, Inventory and Finance modules remain the transaction/stock authorities. A mobile sales-visitor app, daily sales targets, tiered commission calculation, route-based sales order capture, automatic multi-unit conversion, inventory transfer handoff and collection/payable reconciliation are not claimed as implemented by the new workflow. These require separately specified integrations and exact-head acceptance.

### Secondary reseller product evidence

The following pages belong to a third-party reseller/distributor, not the Holoo manufacturer domain. They are retained as *secondary discovery/corroboration*, not as official API specifications, complete manuals or proof of the kit/edition installed at a customer site.

| Reseller product page | Visible capability evidence | Lenya mapping and remaining boundary |
|---|---|---|
| [Auto Service](https://www.holoocenter.com/نرم-افزار-هلو-اتو-سرویس/) | **Secondary reseller page only**: presents seller-labelled simple `85431`, professional `85433`, a placeholder `85434`, network advanced `85435` (two concurrent users), comprehensive `85441`, and network comprehensive `85444` (four concurrent users). The same page claims vehicle intake/temporary and full inspection, vehicle/service categories, repairer commission, a dedicated auto-service invoice, gratuity and cash/card settlement, vehicle/service status SMS and reports. Higher-tier claims include purchase-cost allocation, automatic receipt/payment documents and account headings, bank reconciliation, tiered commissions, custom reports, dual units and instalment sales. These identifiers and descriptions are not manufacturer-owned edition names, SKU entitlements, or a verified feature-to-kit matrix. | `auto_service/service_order` records vehicle intake, inspection summary, estimate/approval evidence, assigned technician, parts/labour summaries, quality check and delivery lifecycle. Dedicated service-catalogue administration and invoice/payment posting, cash/card settlement, gratuity, consent-checked status SMS, repairer commission and exact account/report semantics remain unverified and not implemented as Auto Service-specific behavior. Never treat reseller identifiers as official Holoostore `WP-PRODUCT-47821` or as Lenya plan entitlements. |
| [Wood and MDF](https://www.holoocenter.com/نرم-افزار-هلو-چوب-و-mdf/) | The reseller describes raw-material and product records, purchase/sales orders, production-order tracking, material-consumption references, formula references, cost allocation, inventory transfer and stocktake, and production reporting. | `wood_mdf/production_job` records material grade, dimensions, sheet count, waste estimate and order/formula references. Versioned bills of material, actual consumption, production costing, reservation/reconciliation with Inventory and production variance reports are not yet integrated. No machine-control or cutting-program data is part of Lenya's workflow. |
| [Kitchenware](https://www.holoocenter.com/نرم-افزار-حسابداری-هلو-لوازم-آشپزخانه/) | A dedicated reseller-listed retail package is described for purchase, sale, stock and financial administration. | `commercial.kitchenware` reuses Store/Inventory/Finance and exposes only item-specification and special-order records. No separate vendor-specific catalogue or kit entitlement is inferred. |
| [Handicrafts](https://www.holoocenter.com/نرم-افزار-حسابداری-صنایع-دستی/) | A reseller-listed specialist retail package describes unified financial, product and stock administration. | `commercial.handicrafts` uses the retail product-specification and special-order baseline; provenance/certification, consignment, maker settlements and valuation remain open. |
| [Baby goods](https://www.holoocenter.com/نرم-افزار-حسابداری-هلو-سیسمونی/) | A reseller-listed shop package describes barcode search, stock balances, invoice/return, cheque/bank and reporting functions. | `commercial.baby_goods` uses Store/Inventory and a profile-specific item/order allowlist. Variant/catalogue import, warranty/recall and vendor edition/kit details remain open. |
| [Animal feed retail](https://www.holoocenter.com/نرم-افزار-حسابداری-هلو-خوراک-دام-و-طیور/) | A reseller-listed package describes ordinary retail invoices, barcode search, stock, inter-warehouse references and financial reporting. | `commercial.animal_feed` uses item specifications and expiry-lot traceability only. Feed formulation, animal-health advice and veterinary prescribing are not part of this business workflow. |
| [Disposable-goods retail](https://www.holoocenter.com/نرم-افزار-حسابداری-هلو-ظروف-یک-بار-مصرف/) | A reseller-listed package describes sales, stock, accounting, cheque and bank administration. | `commercial.disposable_goods` uses Store/Inventory and an item/order allowlist; barcode/pack-unit conversion and product-specific reports require separate acceptance. |
| [Sporting-goods retail](https://www.holoocenter.com/نرم-افزار-حسابداری-هلو-لوازم-ورزشی/) | The reseller page describes sports retail purchases/returns, stock by size, barcode, warehouse movements and financial records. | `commercial.sporting_goods` is a *retail shop* profile only. It is deliberately distinct from `commercial.sports_facility`, whose membership, timetable and facility-booking schema administers a sports venue. The sporting-goods page is not evidence for a club/facility management product. |

A small set of additional reseller-listed occupations has now been made selectable in Lenya using shared retail/food workflows: porcelain and glassware, kitchenware, baby goods, sporting-goods retail, handicrafts, disposable goods, animal-feed retail and butcher/meat retail. The latter uses generic food-lot receipt/expiry records. These are Lenya-supported category baselines, not claims that a dedicated manufacturer manual or independent software SKU was verified for each one.

### Source hierarchy and parity rule

1. Holoo manufacturer pages and official help/academy resources are primary evidence for the visible product descriptions they publish.
2. Reseller/distributor product pages are secondary corroboration and may be stale, edition-specific or incomplete.
3. A category label or reseller product listing only establishes that a product/category is advertised. It does not establish a supported software level, included optional kits, API availability, full process lifecycle, or the state of an installed customer system.
4. Lenya profile coverage, workflow coverage, module contribution coverage and vendor feature parity are four different measures. Each must be reported separately.

No current source page exposes the complete edition-by-edition and kit-by-kit eligibility matrix for every occupational product. Exact manuals, configured selectors, supported version numbers and provider API contracts remain open evidence items.


## Product-page capability extraction — 2026-12-20

The official APEX menu was re-opened on 2026-12-20. Its 27 visible occupational categories are grouped as Food and restaurant (3), Building services and property (7), Fashion and clothing (6), Vehicle services (4), Electronics and digital (5), and Gold/currency/coins (2). The page separately links company and organizational software, APEX connectors, peripherals and the Spad suite; those are not extra occupational-menu entries.

The following product pages were opened directly from that official menu and their visible description/feature summaries were reviewed during this pass:

| Product page | Current visible product description/feature evidence | Lenya mapping and evidence limit |
|---|---|---|
| [Stone cutting and stone retail](https://holoo.co.ir/product/سنگ-بری/) | Stone catalogues and invoices carry length, width, diameter and area calculations; the page also lists row numbers, freight and warehouse transfers. | `stone_processing/stone_job` records length, width, diameter, area, thickness, finish, quantity and quality; actual stock/transfer and financial effects remain owned by the shared modules. |
| [Currency exchange](https://holoo.co.ir/product/نرم-افزار-حسابداری-صرافی/) | The product page explicitly describes multi-currency invoices, foreign-currency bank/cash accounts, banknote serials, sales by serial and serial profitability reports. | Lenya deliberately implements only a non-transactional compliance/referral case log. Rates, exchange execution, cash movement and settlement are not available in this V1 and require separate authorization/review before any future integration. |
| [Confectionery and nuts](https://holoo.co.ir/product/نرم-افزار-حسابداری-قنادی/) | Ingredients/products, production and baking, ingredient-shortage reports, inventory transfers and a confectionery invoice layout appear in the visible feature list. | Lenya has food-lot and confectionery-only food-batch tracking. Shared Manufacturing/Store/Inventory provide the module boundary; recipe costing, automatic ingredient depletion, scale integration and production ledger posting remain open. |
| [Hair salon](https://holoo.co.ir/product/نرم-افزار-آرایشگاه/) | The visible feature list covers consumables/services, staff, membership codes, discounts/commission, service durations, per-staff schedules and appointment reminder SMS. | Lenya records appointments, service packages, schedules, membership and commission/reminder references. It does not send SMS, calculate payroll commission or settle service invoices automatically. |
| [Car wash](https://holoo.co.ir/product/کارواش/) | Vehicle plate, wash staff, service catalogue/pricing, invoices, visit counts, staff commission and subscription cards appear in the product description. | Lenya records service orders and wash-membership cards/visit counts. Queue capacity, invoice integration, automatic commissions and card charging remain open. |
| [Real estate](https://holoo.co.ir/product/املاک/) | The visible product feature summary mentions property owner/applicant records, property categories, location and sale/rent requests. | Lenya tracks a property listing, visit and negotiation lifecycle. Jurisdiction-specific contract templates, escrow and commission rules are not implemented. |
| [Auto parts](https://holoo.co.ir/product/نرم-افزار-حسابداری-لوازم-یدکی/) | Part attributes, vehicle/model variants, independent prices, composite barcode and inter-warehouse transfer are listed. | Lenya exposes `auto_part` only to auto-parts/tire/battery profiles; full OEM/fitment catalogue import, composite barcode and transfer parity remain open. |
| [Computer/mobile/office machinery](https://holoo.co.ir/product/سخت-افزار/) | The visible page describes device/part model and maker, assembly, quotation/invoice, installation and warranty features. | Lenya adds an `assembly_job` record type only to the computer/mobile profile. Store/Inventory remain authoritative for components; supplier catalogues, warranty/RMA and after-sales integration remain open. |
| [Iron merchant](https://holoo.co.ir/product/آهن/) | Piece/row identity, kilogram and branch-unit invoicing, freight and warehouse transfers are visible. | Lenya maps this profile to measured-goods and order references; unit conversion, scales, barcode and stock reconciliation need further implementation/acceptance. |

The current menu and these product descriptions do not expose the complete software-level/kit eligibility matrix for every edition. Standalone product-order pages remain a separate evidence set. A product description is not treated as an implementation manual, API contract or proof that an optional kit is present in every edition.


## Lenya V1 occupational reconciliation — 2026-12-20

This implementation update refines the **Lenya-side** column in the official product mapping above; it does not upgrade vendor evidence. The manufacturer-owned Distribution page is available, while the auto-service and Wood/MDF capability descriptions remain secondary/reseller evidence where explicitly marked. Several sports, medical and beauty page bodies and complete product manuals/level-to-kit tables remain unavailable in this review.

### Implemented operational gates now reflected in the matrix
- Auto service: revisioned record editing, inspection/estimate, customer approval, technician/labour, final quality-check and vehicle handover evidence. Parts reservation, actual cost capture, payroll/commission and invoice-to-ledger integration remain separate work.
- Sports/medical/beauty/salon bookings: shared-resource collision checks run on create and detail edits; cancelling the booking releases the resource slot. Medical V1 remains administrative-only and deliberately stores no clinical record.
- Bakery: production and waste evidence, production lot/date, QC release evidence and Store sale reference are required at their respective stages.
- Recycling: non-hazardous allowlist, weigh ticket, quality grade, agreed rate and external settlement reference/date; no automatic ledger posting or hazardous-material operations.
- Insurance: policy and claim references are unique within a branch; claims require an active same-branch policy in its validity window and evidence at submission/review/decision stages.
- Distribution: complete contiguous stop-set validation before dispatch, child lifecycle restrictions, coordinated pre-dispatch cancellation and parent closure only after all stops are resolved.
- Wood/MDF: administrative order/dimension/material/waste references only; no machine-control, cutting-program or dangerous equipment settings.

### Vendor parity and integration boundary
The rows above describe Lenya V1 workflow coverage, not parity with Holoo editions or kits. Official manuals, version-specific configuration, exact kit eligibility, provider APIs, product/stock consumption, sales/tax documents, approved accounting policies and owner browser/WAMP acceptance remain unverified. Keep these items in the research and integration backlog until manufacturer-owned evidence and exact-head test results exist.

- Sports appointments use booking/attendance references; medical appointments use administrative confirmation/attendance references and remain clinical-data-free; beauty services require consent/completion references without storing consent content or treatment notes. These are Lenya V1 gates, not evidence that the official product manual defines the same workflow.


## Official Spad product-page refresh — 2026-12-21

The official [Spad system catalogue](https://spad.ir/) was re-opened and the following system pages were inspected on 2026-12-21. These are vendor-advertised capabilities, not a complete software manual or evidence that a feature is included in every bundle/level.

| System page | Publicly described capabilities observed | Explicit package prerequisite or limit |
|---|---|---|
| [Quantity inventory](https://spad.ir/product/نرم-افزار-انبار-تعدادی/) | Product classes/groups, serial details, computed units, three-unit conversion, 25 default warehouse operation types, requests converted to receipts/issues, Excel documents, warehouse selection per document line, barcode reader, specific-receipt issue, inter-warehouse receipt approval, assigned warehouse keepers, configurable blind count rounds, Excel count import, automatic stocktake receipts/issues, kardex by quantity/value/document links. | The page also advertises user scopes and financial/quantity roles. It does not expose a versioned API or full role/approval specification. |
| [Quantity + value inventory](https://spad.ir/product/نرم-افزار-انبار-ریالی/) | Quantity inventory functions plus product valuation options advertised as FIFO, LIFO, average and specific identification/expiry; serial assignment/tracking, computed units and related/replacement products. | These valuation choices are vendor-page claims only; they do not authorize Lenya to change its adopted moving weighted-average policy. |
| [Trade](https://spad.ir/product/bazargani-spad/) | Purchase/sale, consignment, purchase and sales returns, custom entry/exit forms, barcode/serial, scale and POS device links, temporary invoices, quotes/orders convertible to invoices, variable invoice factors and conditional production on order. | Device names and promotional descriptions do not constitute integration protocol, device certification or a provider API contract. |
| [Fixed assets](https://spad.ir/product/نرم-افزار-دارایی-ثابت-اموال/) | Hierarchical asset classes and locations, serial/model/plate identity, movable/immovable and tangible/intangible categories, audit and periodic maintenance, group/individual insurance, automatic asset plate numbering, individual/group depreciation, daily depreciation and rate changes, depreciation/transfer/stocktake documents, early disposal and portable asset counts. | The page does not disclose the full statutory depreciation rules, book-vs-tax reconciliation, journal mappings or disposal policy. Keep any Lenya accounting lifecycle gated until policy and exact accounting behavior are approved. |
| [Quantity procurement](https://spad.ir/product/نرم-افزار-تدارکات-سازمانی-تعدادی/) | Organization purchasing from request to delivery, budget/supplier evaluation language, SKU classes, serials, stock point and blocked quantity, three-unit conversion, Excel imports, warehouse operations, issue/receipt conversion and request/status reporting. | The official page explicitly says quantity inventory must also be purchased to obtain this product. |
| [Quantity + value procurement](https://spad.ir/product/تدارکات-سازمانی-ریالی/) | Same organization procurement lifecycle, with value/valuation layer and supplier/budget control claims. | The official page likewise states quantity inventory is a prerequisite. Do not infer that quantity+value procurement itself supplies an independent warehouse engine. |
| [Quantity production](https://spad.ir/product/نرم-افزار-تولید-تعدادی/) | Production formulas, material breakdown formulas, material-shortage visibility, capacity estimate from current stock, automatic issue of materials and receipt of finished goods, and traceable production operation references. | The public page does not provide manufacturing order state graph, WIP accounting, quality policy, costing formulae or full capacity model. |
| [Quantity + value production](https://spad.ir/product/نرم-افزار-تولید-ریالی/) | Formula and breakdown production with material/cost visibility, finished goods and raw-material inventory coordination; the page's FAQ mentions showing consumed-material cost at production time. | Valuation and overhead/labour/WIP capitalization rules are not fully disclosed and must be compared against Lenya's explicit WAC/manufacturing costing policy. |

### Official bundle composition observed

- [Commerce bundle](https://spad.ir/product/بسته-بازرگانی/) explicitly lists Trade, Quantity+Value Inventory, Treasury and Accounting.
- [Service bundle](https://spad.ir/product/بسته-خدماتی/) lists Trade, Treasury and Accounting; no separate inventory system is listed among the bundle's product cards in the inspected page.
- [Manufacturing bundle](https://spad.ir/product/بسته-تولیدی/) lists Trade, Quantity+Value Inventory, Treasury, Accounting and Quantity+Value Production.
- Each bundle page describes its systems as interconnected, but this does not define an external API or prove every optional kit is licensed in the same way.

### Help/manual evidence status

The official [Holoo Help portal](https://help.holoo.co.ir/) exposes separate categories for SPAD, APEX and Android guides. The [SPAD category](https://help.holoo.co.ir/?knowledgebase_category=holoospad) currently renders an introduction article plus a general description of text/video guides; the APEX category did not render successfully in this browser pass. No complete versioned manual for the twelve SPAD systems was extracted. Manual-level workflows, exact approval matrices, calculation rules, API schemas and level-specific kits therefore remain open.

## Official manufacturer Auto Service levels and feature boundaries — 2026-12-26

The manufacturer-owned [Holoo APEX Auto Service product page](https://holoo.co.ir/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A7%D8%AA%D9%88%D8%B3%D8%B1%D9%88%DB%8C%D8%B3-%D9%87%D9%84%D9%88-apex/) was opened directly and its public feature list inspected on 2026-12-26. It explicitly names five levels and their public product codes:

| Manufacturer level | Public code | Publicly listed capability additions |
|---|---:|---|
| Simple Auto Service (اتوسرویس ساده) | `85431` | Warehouse, purchasing/sales, cheque and bank flows and automatic financial operations; customers and counterparties; product/brand/model information; vehicle colour, brand, plate and tags; service categories; service-specific customer invoice; tips by cash/card terminal; customer messages; vehicle/service reports; dedicated invoice design. |
| Advanced Auto Service (اتوسرویس پیشرفته) | `85432` | Includes Simple; task-based user/access definition for sales and service staff; staff may be recorded as intermediaries and receive invoice commissions; inter-warehouse transfer; purchase/sales invoice costs and freight; reorder points; stocktake; seasonal invoice/tax reports; statistical and ledger reports; customer statement detail; SMS. |
| Professional Auto Service (اتوسرویس حرفه‌ای) | `85433` | Includes Advanced; purchase-cost allocation to item price; multiple product prices; tiered commission; automatic receipt/payment journal creation with a chosen account heading; cheque maturity calculation; bank reconciliation; user invoice/report design; monetary product kardex; debtor reporting. |
| Comprehensive Auto Service (اتوسرویس جامع) | `85441` | Includes Professional; dual inventory units; installments/installment reporting; bank reconciliation; purchase/sales history for products and counterparties; invoice/document summaries. |
| Network Comprehensive Auto Service (اتوسرویس جامع شبکه) | `85444` | Includes Comprehensive and simultaneous network use by four users; the page says the concurrent-user count may be increased beyond four for an additional charge. |

The same official page separately lists optional add-ons such as customer freight on invoices, dual inventory units, an inventory-scrap invoice posted to a selected account, partner transaction history and intermediary commission. These are recorded as add-ons, not assumed to be universally included in every level.

### What the official page does and does not establish

- It is direct manufacturer-published evidence for the public level names, codes and the features above; it is stronger evidence than the secondary reseller page cited in the older 2026-12-19 observation.
- The listed service categories, vehicle attributes, dedicated service invoice and staff/commission features support the occupational context implemented in Lenya.
- The page does **not** explicitly describe a technician timesheet/time-clock workflow, duration/break capture, technician overlap rules, labor approval states, workshop-capacity scheduling or an automatic labor-cost/payroll calculation. Lenya's `labor_entry` record and aggregate time report are therefore documented as Lenya capabilities, not claimed as exact Holoo parity.
- The page does not provide a versioned technical manual, a complete vehicle repair-state graph, external warranty/provider API, or a full machine-readable edition-to-kit entitlement matrix. Do not infer those contracts from the public feature summary.
- The published levels include accounting, commission and journal features, but Lenya must not post labor cost, payroll, invoice or ledger entries until its own explicit accounting policy and authorization are approved and tested.

Source: [Holoo manufacturer — Auto Service APEX](https://holoo.co.ir/product/%D9%86%D8%B1%D9%85-%D8%A7%D9%81%D8%B2%D8%A7%D8%B1-%D8%AD%D8%B3%D8%A7%D8%A8%D8%AF%D8%A7%D8%B1%DB%8C-%D8%A7%D8%AA%D9%88%D8%B3%D8%B1%D9%88%DB%8C%D8%B3-%D9%87%D9%84%D9%88-apex/). The page's public descriptions are not a substitute for the versioned manuals, price/kit entitlement confirmation or a vendor technical integration contract.

## Vendor-published Spad inventory and trade workflows — additional source review — 2026-12-26

### Source identity and evidence limits

The public `@Holoo_Software` Telegram channel identifies itself as the Holoo information-technology group, links to `holoo.co.ir`, Holoostore and the Spad site, and contains posts describing Spad stock and trading operations. These are vendor-published feature descriptions, not versioned manuals, API contracts, a software-level/kit eligibility table, or confirmation that a specific customer has purchased a given system. The extracted channel page does not expose a reliable publication date for every post; this review therefore records the capture date, not an inferred post date.

Source pages: [Holoo Software public channel — Spad trade and consignment posts](https://t.me/s/Holoo_Software?before=2398&q=%23%D8%A7%D8%B3%D9%BE%D8%A7%D8%AF) and [Holoo Software public channel — Spad warehouse posts](https://t.me/s/Holoo_Software?q=%23%D9%86%D8%B1%D9%85_%D8%A7%D9%81%D8%B2%D8%A7%D8%B1_%D8%A7%D9%86%D8%A8%D8%A7%D8%B1%D8%AF%D8%A7%D8%B1%DB%8C).

### Spad quantity/value warehouse — capabilities explicitly described

- Product master: minimum/maximum stock, blocked quantity and reorder point; hierarchical product classes/groups; alternate and opposing products; several simple/counting and calculated units; warehouse and warehouse-group hierarchy.
- Document operations: configurable receipt, issue and request forms; document-level signer/authorization constraints; warehouse/product-group/counterparty restrictions; vendor-described defaults across 25 warehouse operation types, with examples including purchase receipt, sales-return receipt, sales issue, purchase-return issue and consumption issue.
- Request workflow: inward/outward requests can be reviewed and converted to warehouse receipt/issue documents. The channel also describes non-final/final document conversion in both directions.
- Stocktake and reporting: count sessions with configurable rounds/bases, hiding previous counts in later rounds, stocktake receipt/issue generation and variance valuation examples; quantity, value and document-linkage kardex/report forms.
- Costing and issue selection: per-product or per-warehouse method selection is advertised for FIFO, LIFO, average and specific identification/expiry; quantity issue selection separately mentions FIFO/LIFO.
- Access: the post describes quantity-only, value-only and combined user roles.

### Spad trade — order workflow claims

- Purchase and sales orders can be registered with advance payment/receipt, assigned to a marketing team, reviewed/approved by a manager and converted into invoices.
- The post describes applying the order's advance/receipt against the resulting invoice, displaying the unfulfilled remainder, and order-linked sales reports.
- These descriptions do not establish posting accounts, reversal semantics, tax treatment, partial invoice edge cases, concurrency rules or an API contract.

### Spad consignment — separate lifecycle claims

- The channel describes both incoming consigned goods (goods owned by another party and held by the Workspace) and outgoing consignments (the Workspace's goods held by another party).
- It separately names incoming/outgoing consignment settlement and return flows, with supporting reports.
- It does not disclose ownership transfer points, valuation basis, shortage/damage treatment, settlement documents, tax recognition, journal mappings or who bears inventory risk at each transition.

### Lenya mapping and implementation guardrails

- Existing Lenya foundations include branch-scoped Operations inventory movements, stocktake and staged-stocktake workflows, immutable lot/serial traceability, reservations, warehouse transfers, requisition/approval and Procurement receipt-inspection workflows. The exact workflow-to-source mapping still needs a controlled acceptance matrix; the channel posts are not proof of full Spad parity.
- Existing Lenya weighted-average-cost policy remains authoritative. The vendor's advertised per-product/per-warehouse FIFO, LIFO and specific-identification methods are research findings only; do not add a valuation-method selector or change historical costing without an explicit finance-policy decision and a tested ledger/migration design.
- Do not enable negative stock merely because it appears in the vendor list. Keep Lenya's existing fail-closed stock integrity unless product owner policy explicitly changes it.
- Consignment is a genuine uncovered domain candidate. Do not model it as an ordinary purchase/sale or mutate stock/ledger through generic Industry Workflows. Before implementation, obtain a detailed consignment policy for owner/possessor, incoming/outgoing custody, movement states, returns, shortage/damage, settlement basis, tax, journal and branch transfers.
- The advertised 25 document types and signer restrictions require the complete list, document state/approval semantics and role matrix. Do not infer the remaining types from the examples.
- Product/warehouse alternatives and calculated units need concrete master-data and quantity-conversion contracts before adding them to canonical Inventory; preserve existing base-unit precision and traceability identity.
- No runtime code, valuation rule, inventory posting, tax behavior or user role was changed as a result of this source review.

## Auto Service reseller-page detail refresh — 2026-12-29

The secondary [Holoocenter Auto Service page](https://www.holoocenter.com/نرم-افزار-هلو-اتو-سرویس/) was re-opened during this review. It now exposes the following seller-labelled variants and capabilities in its visible page content:

- Simple `85431`: vehicle identity fields, configurable service categories, dedicated auto-service invoice, gratuity and cash/card customer settlement, vehicle/service status SMS and vehicle/service reports.
- Professional `85433`: purchase cost allocation, automated receipt/payment documents with selectable account headings, cheque maturity calculation, bank reconciliation, multiple sale prices, tiered repairer commission and custom reports.
- `85434`: the page currently displays a placeholder text instead of a feature description; no capability is inferred.
- Network advanced `85435`: page claims the comprehensive-level feature set and two simultaneous users.
- Comprehensive `85441`: dual measurement units, instalment sales, bank/accounting reconciliation, purchase/sales history and summary financial reports.
- Network comprehensive `85444`: page claims the comprehensive set and four simultaneous users.

**Evidence boundary:** Holoocenter is a reseller/distributor page, not the manufacturer help/manual portal. These identifiers are seller catalogue labels and must not be used as official Holoo edition IDs, official Holoostore SKU values, Lenya plan codes or authoritative kit eligibility. The page also contains a feature comparison matrix, but does not constitute a versioned API contract or a verified technical workflow manual. Prices are intentionally not copied because they are reseller-listed and can change. No Lenya runtime, entitlement, accounting, SMS or commission behavior was changed from this evidence.

The official [Holoo online help portal](https://help.holoo.co.ir/) exposes SPAD, APEX and Android help areas and indicates text/video learning resources are available, but its landing page does not itself provide the product-specific Auto Service manual or authoritative level-to-kit table.