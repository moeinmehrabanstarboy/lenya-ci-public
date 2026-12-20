# Feature coverage inventory

This inventory is based on route, controller, model and frontend-page inspection on the mission's development base. A matching route/page is evidence of code presence, not proof that the capability is enabled for every account or deployed environment.

## Verified implementation areas

| Area | Evidence inspected | Public guide | Availability note |
|---|---|---|---|
| Account profile and security | routes/settings.php, profile/security controllers and settings pages | account-profile | Authenticated account; security operations are account-scoped |
| Dashboard and activity | routes/web.php, dashboard and user-activity controllers/pages | dashboard-and-workspaces, notifications-and-activity | Authenticated account; activity data depends on recorded events |
| Workspaces and branches | workspace controllers, routes/web.php, branch pages | workspaces-and-branches | Membership, role and ownership restrictions apply |
| Members, invitations and roles | workspace member and invitation controllers/routes | members-and-access | Administrative capabilities depend on workspace role |
| Customer and business-party directory | shared operations party routes and live customer/supplier pages | customer-and-business-parties | A party directory is verified; full CRM timeline/relationship automation is not yet asserted |
| AI conversations | routes/ai/core.php, AI conversation/message/request controllers | flame-assistant | Runtime/provider availability and permissions apply |
| AI knowledge and memory | routes/ai/knowledge.php, Knowledge and Memory controllers | ai-knowledge-and-actions | Source type and processing are configuration-dependent |
| AI tools and action lifecycle | routes/ai/actions.php, ActionController and ActionPreviewCard | ai-knowledge-and-actions | The preview shows impact; low/medium risk can use the card only with a valid server snapshot, pending-approval status and explicit review. High, critical or unknown risk requires a stronger path. Server status must confirm approval and completion. |
| Plans and subscriptions | public plans, plans and subscription routes/controllers; PlanPresentation and EntitlementService | plans-and-subscriptions | Tenant Owner only can manage subscriptions; dynamic workspace/member/branch/storage quotas; explicit retained-workspace selection on downgrade; out-of-quota workspaces become read-only, not deleted; payment providers depend on live configuration |
| Personal finance | personal-finance routes/controllers and frontend pages | personal-finance | Entitlement-protected area |
| Business operations | operations, store catalog, restaurant, hospitality and gaming route families and their frontend pages | business-operations; store-catalog-and-inventory; store-purchasing-and-sales; restaurant-operations; hospitality-operations; gaming-center-operations | Vertical pages and permissions vary by workspace type; restaurant, hospitality and gaming operations are branch-scoped |
| Payroll | routes/payroll.php and workspace payroll pages | payroll-and-workforce | Workspace payroll role and approval workflow apply; viewing compensation is separately permission-gated |
| Manufacturing | routes/manufacturing.php, manufacturing dashboard and order pages | manufacturing-and-production | BOM approval, stock availability and production permissions apply |
| Project accounting | routes/projects.php, project dashboard and contract/valuation UI | project-accounting | Project role, approvals and financial permissions apply |
| Tax invoices and cheques | routes/advanced-finance.php, tax-invoice and cheque pages | tax-invoices-and-cheques | Profile drafts, internal review, Sandbox approval, fiscal-memory/credential controls and internal snapshots exist. Current UI explicitly says real external invoice sending is not enabled. Cheque settlement and reversal are separate financial operations. |
| Reports and data exports | finance, operations, vertical and export routes/controllers | financial-reports-and-data | A report exists only where a module exposes it |
| Workspace loyalty | routes/loyalty.php and LoyaltyController | loyalty-and-growth | Workspace membership, role and program settings apply |
| Platform growth administration | routes/growth.php, GrowthCampaignController, GrowthLeadController, A/B experiment, demo and marketing-agent pages | platform-growth-management | Platform-admin-only; campaign spend and conversions have financial audit controls; demo data is synthetic; marketing agent is read-only and aggregate-only |
| User missions and rewards | /missions, mission submission and reward redemption routes, missions page | missions-and-rewards | Requires an authenticated account; some missions require evidence and explicit consent; platform mission authoring remains admin-only |
| Announcements | announcement inbox and platform-admin publisher routes/controllers | announcements | User inbox is authenticated; publishing is admin-only |
| API, tokens and webhooks | API, token, webhook and SMS route families; OpenAPI file; workspace token/webhook pages | api-and-data-exchange | Tokens are workspace-scoped and limited by selected scopes; complete token/secret shown only once; webhook destinations must pass server host allowlisting and HTTPS restrictions; provider setup remains separate |
| Data import/export | routes/data-exchange.php; DataImportService/DataExportService; adapter registries; SpreadsheetReader/Writer; scheduled prune/recovery commands | data-import-export | Import: parties/products/loyalty members, 10 MiB upload, 50k rows, 100 columns, XLSX single-sheet/50 MiB expanded cap, operations.manage, dry-run then explicit confirm; Export: CSV/XLSX, per-adapter permissions, 40 selected columns, 50k rows, bundle XLSX up to 20 sheets/100 MiB, 24-hour private download with membership/branch re-check; imports are retained 90 days |

## Partially documented or requiring additional verification

- Built-in Workspace roles, the central custom-role catalog and core branch authority are documented. Exact permission enforcement for every individual route/resource and live plan entitlement still requires route-by-route verification.
- Per-plan limits, storage quotas, provider-specific billing behavior and downgrade consequences.
- Complete customer lifecycle and CRM coverage across business verticals.
- Every import/export file format, schema validation rule and maximum file size.
- Exact provider support and runtime availability for AI, SMS, payments, tax services and webhooks.
- Remaining manufacturing and project-accounting task sequences, including all approval branches.
- Browser screenshots and user-tested procedures for each role and vertical.

## Planned or not asserted

No feature is described as released solely because it appears in a roadmap, prompt, branch name or internal design document. Planned/unpublished capabilities must be tracked separately and omitted from public instructions until confirmed in the shipped application.

- A dedicated product-facing Lenya Intelligence interface and its customer-behavior intelligence workflows were not identified in this route/controller/page scan. The existing Growth Marketing Agent is an admin-only, aggregate-data, read-only drafting tool and is not evidence of a separate Lenya Intelligence platform.
- The verified customer-party directory is not a full business CRM. The platform Growth leads pipeline is a separate admin-only marketing workflow.
