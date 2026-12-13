# Fakap — Dashboard Design Research

Research date: 2026-12-13
Purpose: Extract interaction and information-architecture patterns for Lenya's Persian, RTL, multi-workspace control center. No reference UI is copied directly; the selected principles will be adapted to Lenya's identity and current component system.

## Reviewed products and patterns

### 1. Linear — https://linear.app/
- Reference: https://linear.app/
- Related product update: https://linear.app/now/2026-03-12-linear-ui-refresh
- Observed pattern: consistent application navigation, compact controls, disciplined typography and icon use, lower visual noise in side navigation.
- Lenya adaptation: keep global navigation stable across workspace contexts; use a clear pinned personal area and grouped business families; use restrained borders and concise labels.
- Avoid: copying Linear's issue-centric information model, keyboard-first assumptions as the only navigation method, or its exact visual treatment.

### 2. Notion — https://www.notion.com/
- Reference: https://www.notion.com/
- Related help: https://www.notion.com/help/customize-and-style-your-sidebar
- Observed pattern: workspace switcher and distinct sidebar groups for shared spaces and private/personal content; users can organize and hide sections.
- Lenya adaptation: separate personal, owned business, collaborative and archived spaces; keep the personal entry persistent and visually distinct from paid business capacity.
- Avoid: allowing user customization to hide mandatory personal access, security labels or important system states.

### 3. Vercel — https://vercel.com/
- Reference: https://vercel.com/
- Related dashboard redesign: https://vercel.com/changelog/dashboard-redesign
- Observed pattern: resizable side navigation, shared team/project navigation, filters and compact workspace context; responsive navigation changes for smaller screens.
- Lenya adaptation: make payer/account context and current workspace context explicit; keep search and family filters close to the list; use a responsive drawer/mobile navigation without nested-scroll traps.
- Avoid: showing platform-only technical controls to ordinary business users.

### 4. Ramp — https://ramp.com/
- Reference: https://ramp.com/
- Related navigation update: https://ramp.com/blog/product-updates
- Observed pattern: global search and navigation sections are organized around products/capabilities, with separate access-sensitive areas.
- Lenya adaptation: display a module only when its profile family, subscription entitlement and actor permission all permit it; group navigation by user task rather than exposing every route.
- Avoid: assuming a visually hidden navigation entry is a sufficient backend authorization check.

### 5. Shopify — https://www.shopify.com/
- Reference: https://www.shopify.com/
- Related dashboard metrics release: https://changelog.shopify.com/posts/more-customization-for-your-metrics-cards
- Observed pattern: readable metric cards with clear numeric hierarchy, short labels, adequate spacing and separable report actions.
- Lenya adaptation: use a small number of useful stats; emphasize consumed/remaining workspace capacity, active owned/shared workspace counts and current plan without creating a dense admin wall.
- Avoid: turning the workspace home into an analytics-heavy dashboard before users have created any business workspace.

### 6. Stripe — https://stripe.com/
- Reference: https://stripe.com/
- Customer portal: https://docs.stripe.com/customer-management
- Pricing tables: https://docs.stripe.com/payments/checkout/pricing-table
- Observed pattern: plan and payment management is centrally configured; customers can manage eligible plan changes, invoices and payment methods; checkout/webhooks drive subscription fulfillment.
- Lenya adaptation: read plan descriptions, prices, billing interval and entitlements from one server-managed catalog; never activate a paid plan from a client-side selection or unverified callback.
- Avoid: assuming Stripe is the selected provider for all deployments; Lenya must continue to support the existing Vandar adapter and must not fabricate a payment method.

## Consolidated design direction

- Navigation: stable account switcher, pinned personal workspace, family groups, collaborative list and owner-only archive.
- Dashboard information hierarchy: (1) personal workspace, (2) current payer/plan and quota, (3) search and family filters, (4) owned/shared workspaces grouped by profile, (5) archive in a separate section.
- Workspace card: clear family/profile identity, owned or collaborative role, active/read-only/archive status and exactly one valid primary entry action.
- Subscription usage: show used/limit/remaining values from the backend entitlement snapshot; explain a missing/unconfigured quota rather than inventing a numeric cap.
- Responsive behavior: desktop sidebar and workspace cards; tablet collapsible navigation; mobile drawer/bottom-level navigation with accessible controls and no nested scrolling.
- States: purpose-built empty, loading, error, over-capacity and read-only states; avoid repetitive popups and intrusive upgrade banners.
- RTL: test icon placement, directional arrows, numeric formatting, mixed Persian/Latin profile names and keyboard focus order.

## Implementation guardrails

- Retain the current Lenya visual language and shared UI primitives; do not copy any cited product wholesale.
- Record screenshots before visual changes and avoid broad rewrites outside the dashboard, plans and onboarding scope.
- Do not modify the /ai page or Juliet's visual assets.
- Preserve scroll, drawers, filters, workspace switching and all existing business-specific operations.