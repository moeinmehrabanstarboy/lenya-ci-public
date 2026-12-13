# Fakap — Architecture and Product Decisions

Decision status: confirmed by the owner mission or existing repository architecture. New commercial values remain unset pending owner approval.

## D-001 — Workspace type, profile family and modules stay independent
Date: 2026-12-13
Keep Workspace.type as the personal/business distinction. Profile identity/family represents commercial, industrial or contracting activity. Modules and entitlements remain a separate capability layer.

## D-002 — Tenant remains the payer boundary
Date: 2026-12-13
The existing schema has one Subscription per Tenant and owner authorization is already used by plan-change and workspace-creation services. Use this Tenant as the Billing Account. Membership in another Tenant must not transfer its subscription or capacity into the invited user's account.

## D-003 — One shared business workspace quota
Date: 2026-12-13
The central entitlement key is business_workspaces. It covers every business Workspace of one payer Tenant across all profile families. Personal workspaces are excluded; archived business workspaces continue to count.

## D-004 — Preserve the existing commercial OrganizationBusinessType values
Date: 2026-12-13
The canonical values remain retail, restaurant, cafe, gaming_center, hotel and guest_house. Industrial and contracting are profile families, not new commercial business-type enum values.

## D-005 — Keep current billing and payment systems
Date: 2026-12-13
Reuse Tenant Subscription, Plan, PlanEntitlement, plan_quotas, Payment, PaymentWebhookEvent and the existing Stripe/Vandar adapters. Do not create a parallel subscription table, payment ledger or accounting journal. Payment state changes remain server-authoritative and idempotent.

## D-006 — No invented prices or unbounded public tiers
Date: 2026-12-13
Plan prices and provider identifiers remain unset until authorized configuration. Public business-workspace limits are 1, 3 and 10. Enterprise capacity is a finite integer set by system administration; no unbounded tier is permitted.

## D-007 — Preserve legacy plan contracts
Date: 2026-12-13
Existing database protections prevent mutation of plan definitions/entitlements while active subscribers exist. Do not drop or bypass those guards. Keep historical business/growth plans unchanged and grandfather existing subscribers.

## D-008 — Personal Workspace must survive context changes
Date: 2026-12-13
The user's personal Workspace is resolved from the verified owner relation and shown independently of selected Tenant and workspace filters. A membership in another tenant must never expose that tenant owner's personal Workspace.

## D-009 — Downgrade preserves records
Date: 2026-12-13
The owner selects retained writable workspaces. Other workspaces become read-only; none are deleted or automatically archived. Archived business workspaces continue consuming quota. Personal workspaces never become read-only due to business quota.

## D-010 — Modular access is conjunctive
Date: 2026-12-13
A module action is eligible only when profile compatibility, active module entitlement, subscription allowance, role permission, workspace/branch scope and active/writable state all permit it.

## D-011 — /ai and unrelated vertical ownership are excluded
Date: 2026-12-13
Do not modify /ai or Juliet's visual/audio implementation. Preserve Jack's vertical work and other assistant workstreams through ordinary branch integration only.

## D-012 — Plan administration is platform-scoped and contract-safe
Date: 2026-12-13
The new plan editor is available only through the existing Growth platform-admin allowlist. It manages only Start, Growth, Professional and Enterprise catalogue records; it cannot edit personal or historical legacy plan definitions. Backend mutations lock the plan row and reject changes while active subscriptions or pending, gateway_unknown or refund_pending payments exist. The editor cannot set prices, provider IDs or publication state. Optional member/branch limits stay unset until commercial approval.

## D-013 — One module allow-list for seeding and administration
Date: 2026-12-13
WorkspaceProfileCatalog.moduleIds/moduleOptions is the canonical module allow-list used by the subscription seed migration, server-side validation and the admin UI. Do not introduce separate backend/frontend module catalogs.
