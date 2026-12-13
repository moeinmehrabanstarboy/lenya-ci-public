# Fakap — Architecture and Product Decisions

Decision status: the following are confirmed by the owner's mission or by existing repository architecture. New implementation choices remain provisional until legacy-data and concurrency review is complete.

## D-001 — Workspace type, profile family and modules stay independent
Date: 2026-12-13
Keep Workspace.type as the personal/business distinction. Add a separate profile identity/family for commercial, industrial or contracting activity. Modules and entitlements remain a separate capability layer. Never overload the workspace type or Organization business type to express a paid plan.

## D-002 — Tenant remains the payer boundary
Date: 2026-12-13
The existing schema has one Subscription per Tenant, with subscriptions.tenant_id unique, and tenant owner authorization is already used by plan-change and workspace-creation services. Use this Tenant as the Billing Account for this release. Membership in another Tenant must not transfer its subscription or capacity into the invited user's personal payer account.

## D-003 — One shared business workspace quota
Date: 2026-12-13
The central entitlement key is business_workspaces; it covers all business Workspaces of one payer Tenant regardless of profile family. Personal workspaces are excluded. Archived business workspaces continue to count. The central EntitlementService remains the only place that calculates this quota.

## D-004 — Preserve the existing commercial OrganizationBusinessType values
Date: 2026-12-13
The canonical values remain retail, restaurant, cafe, gaming_center, hotel, and guest_house. Industrial and contracting are profile families, not new commercial business-type enum values.

## D-005 — Keep current billing and payment systems
Date: 2026-12-13
Reuse Tenant Subscription, Plan, PlanEntitlement, plan_quotas, Payment, PaymentWebhookEvent and the existing Stripe/Vandar adapters. Do not create a parallel subscription table, payment ledger or accounting journal. Payment state changes remain server-authoritative and idempotent.

## D-006 — No invented prices or unbounded public tiers
Date: 2026-12-13
The new public plan prices are not defined. Store monthly/yearly amount as unset until configured by an authorized operator; never invent amounts in UI or seed data. Business workspace limits for paid public plans are 1, 3 and 10. Enterprise capacity is a finite integer set by system administration. Do not label or implement an unbounded “unlimited” quota.

## D-007 — Preserve legacy plan contracts
Date: 2026-12-13
Existing database triggers deliberately prevent mutation of plan definitions and entitlements while active subscriptions exist. Do not drop or bypass those guards. Before introducing new public plan records, identify historical subscribers and create a backward-compatible grandfathering/publication strategy. The existing business/growth records must not be blindly renamed or rewritten.

## D-008 — Personal Workspace must survive context changes
Date: 2026-12-13
The user's own personal Workspace must be resolved from a proven owner relation and shown independently of the currently selected Tenant and workspace filters. A membership in another tenant must never expose that tenant owner's personal Workspace. Backfill ambiguity must fail visibly; never select an owner by guess.

## D-009 — Downgrade preserves records
Date: 2026-12-13
A downgrade must not delete, archive or rewrite Workspace/Organization business data. The owner chooses the retained writable workspaces; other business workspaces become read-only. Archived business workspaces still consume quota. Personal workspaces are never made read-only by business quota changes.

## D-010 — Modular access is conjunctive
Date: 2026-12-13
A module route or action is eligible only when profile family permits the module, module is activated, subscription entitlement includes it, actor has the specific permission, branch scope allows it, and workspace is active/writable as required. Frontend hiding is only presentation; backend service and route checks are mandatory.

## D-011 — /ai and unrelated vertical ownership are excluded
Date: 2026-12-13
Do not modify the /ai page or Juliet's branch. Jack's vertical dashboard implementation and other assistant workstreams remain owned by their assigned branches. Fakap may integrate the unified account/workspace shell only through clear contracts and must preserve specialized business operations.