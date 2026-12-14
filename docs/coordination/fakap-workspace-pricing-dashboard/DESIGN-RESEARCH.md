# Fakap — Dashboard Design Research

**Research date:** 2026-12-13  
**Scope:** Official product documentation and changelogs were checked for workspace navigation, team/shared-space information architecture, dashboard metrics, responsive navigation and subscription self-service. This is a pattern study, not a visual clone.

## 1. Linear

**Primary sources**
- https://linear.app/docs/workspaces
- https://linear.app/docs/teams
- https://linear.app/docs/projects
- https://linear.app/changelog/2024-12-18-personalized-sidebar

**Verified patterns**
- Linear describes a workspace as the organization-level home and exposes a workspace switcher.
- Teams appear as expandable sidebar groups. Team pages bring together resources, members and common destinations.
- Projects can be shared across teams; a lead team clarifies ownership while other teams contribute.
- Sidebar entries can be reordered or hidden to fit frequent workflows.

**Lenya adaptation**
- Keep account context distinct from the currently selected Workspace.
- Group workspaces by their activity family and separate collaborative membership from owned spaces.
- Make the owner and the member's role visible on collaborative cards.
- Use concise section navigation and keep the personal workspace pinned independently from custom filters.

**Do not copy**
- Linear's issue-centric team hierarchy or keyboard-first interaction as the only navigation mode.

## 2. Notion

**Primary sources**
- https://www.notion.com/help/intro-to-workspaces
- https://www.notion.com/help/navigate-with-the-sidebar
- https://www.notion.com/help/create-delete-and-switch-workspaces

**Verified patterns**
- The sidebar includes a workspace switcher, search, shared and private sections.
- Shared content is distinguished from content visible only to the current user.
- Sidebar sections can collapse, reorder and resize; search can jump to content.
- Workspace switching is exposed from the global navigation rather than being buried in a content page.

**Lenya adaptation**
- Show the user's own personal workspace in a permanent section.
- Keep collaborative memberships in a separate group and label role/owner.
- Keep the archive separate from active spaces and do not let a UI filter change tenant ownership.
- Support fast search and collapsible groups without allowing users to hide mandatory personal access.

**Do not copy**
- Notion's flexible page hierarchy or its arbitrary movement between private and shared sections; Lenya's tenant and workspace security boundaries must remain server-enforced.

## 3. Vercel

**Primary source**
- https://vercel.com/changelog/dashboard-navigation-redesign-rollout
- https://vercel.com/changelog/new-dashboard-navigation-available

**Verified patterns**
- Vercel's 26 February 2026 rollout made its redesigned navigation the default.
- The redesign moved horizontal tabs into a resizable/collapsible sidebar, unified team and project navigation, prioritized common workflows and introduced a floating bottom navigation bar for mobile.
- Project filters make it easier to switch between team-level and project-level context.

**Lenya adaptation**
- Use a compact account/workspace sidebar on desktop and a mobile navigation that avoids nested scrolling.
- Keep the current account and current workspace context visible.
- Keep common actions and frequently used workspace destinations near the top.
- Use filters as view controls only; they must never change permission or tenant scope.

**Do not copy**
- Vercel's technical project/deployment-specific navigation model.

## 4. Ramp

**Primary source**
- https://support.ramp.com/ramp-navigation-for-admins/

**Verified patterns**
- Ramp's navigation guide (updated 5 November 2026) explains that visible navigation depends on the actor's permissions and the products enabled for the business.
- The guide describes distinct navigation areas for product functions such as AI spend and Procurement.

**Lenya adaptation**
- Navigation entries should be projected from profile eligibility, active module entitlement, role permission, workspace/branch scope and active/read-only state.
- Keep unrelated modules out of a workspace card, even when the actor has a broad generic permission.
- Display business functions in groups that match the actual task and profile.

**Do not copy**
- Ramp-specific product names, financial workflows or role taxonomy.

## 5. Shopify

**Primary source**
- https://help.shopify.com/en/manual/reports-and-analytics/shopify-reports/overview-dashboard

**Verified patterns**
- Shopify's analytics overview uses metric cards that can be added, removed, rearranged and resized.
- Dashboards support labeled sections and date-range comparisons; the overview is designed for store performance monitoring.

**Lenya adaptation**
- Keep the workspace home focused on a small number of useful signals: workspace capacity, active/shared counts and plan status.
- Preserve the ability to add task-specific summaries later without hard-coding prices or unapproved quota values.
- Use clear metric labels and avoid overloading the home screen with finance analytics before the user has configured a business.

**Do not copy**
- Shopify-specific sales metrics or retail-centric assumptions across industrial and contracting spaces.

## 6. Stripe

**Primary sources**
- https://docs.stripe.com/payments/checkout/pricing-table
- https://docs.stripe.com/customer-management/configure-portal
- https://docs.stripe.com/api/subscriptions/update

**Verified patterns**
- Stripe's pricing table is a configurable presentation layer and supports passing a non-sensitive client reference to Checkout.
- The customer portal's configuration controls which subscription, payment-method, cancellation and invoice-history actions customers can use.
- Subscription price updates can produce prorations; timing and billing-cycle behavior need explicit configuration.

**Lenya adaptation**
- Keep plan definitions and prices in Lenya's central server-side catalog.
- Treat checkout, payment confirmation and subscription state transitions as separate server-authoritative steps.
- Reconcile retained workspaces in Lenya before a capacity downgrade; a generic provider portal cannot decide which workspaces should remain writable.
- Reuse the existing Vandar/Stripe adapters and payment ledger rather than creating duplicate billing infrastructure.

**Do not copy**
- Do not assume Stripe is the only provider, expose a client-side plan selection as an active subscription or adopt provider defaults without a billing policy decision.

## Consolidated Lenya design direction

1. **Permanent personal area:** A clearly separated personal workspace stays visible and free, regardless of account switcher or business filters.
2. **Business families:** Commercial, industrial and contracting groups use profile-specific identity, labels and single primary entry actions.
3. **Collaborative spaces:** Separate owned and joined workspaces; show the member role and actual workspace owner.
4. **Archive:** Keep archived spaces in a distinct owner-authorized section; archive remains part of capacity usage.
5. **Search and sorting:** Search only the server-authorized workspace list; filters and sorting are presentation state, not authorization.
6. **Capacity UX:** Show used, limit and remaining from the central entitlement snapshot; an unset optional quota is described as unconfigured rather than a numeric zero.
7. **Subscription UX:** Display published plans only; show the current grandfathered plan read-only if it is unpublished; prices are absent until an authorized price is configured.
8. **Responsive/RTL:** Keep one primary CTA per card, readable Persian typography, logical focus order and mobile navigation without nested-scroll traps.
9. **State design:** Explicit loading, empty, error, read-only, archive and over-capacity states; avoid repetitive popups and intrusive upgrade banners.

## Implementation guardrails

- Retain the Lenya visual language and shared UI primitives; no product UI is copied.
- Use the profile catalog and entitlement snapshot as the server-owned source of truth.
- Record screenshots before visual changes; avoid broad rewrites outside the dashboard, plans and onboarding scope.
- Do not change the `/ai` page or Juliet's visual assets.
- Preserve scroll, workspace switching, drawers, branch setup, existing business verticals and all existing financial capabilities.
