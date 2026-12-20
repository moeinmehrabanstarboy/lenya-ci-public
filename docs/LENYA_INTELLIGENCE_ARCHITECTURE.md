# Lenya Intelligence Platform — Architecture

## Trust boundary

The Intelligence Center is a platform-level control plane. Read access is guarded server-side by the existing EnsureGrowthPlatformAdmin middleware and the immutable-ID allowlist in GROWTH_PLATFORM_ADMIN_IDS. Tenant owners, workspace managers, employees and regular users do not become platform administrators through tenant/workspace roles.

The event-ingestion endpoint is separate from the administrator read surface. Authenticated product users may submit a small allowlisted event envelope; they cannot choose user_id, tenant_id, workspace_id, timestamps, session identifiers or arbitrary properties. The active Tenant and Workspace are taken from the existing request-scoped tenancy contexts.

## Existing foundations reused

- Laravel web routes and Inertia/React page discovery.
- EnsureGrowthPlatformAdmin and config/growth.php for platform-admin authorization.
- Existing users, tenants, tenant_user, workspaces, workspace_user, subscriptions, plans and subscription_events records.
- Existing Growth tracking remains dedicated to public acquisition/marketing; product telemetry has its own table and schema.
- Existing Lenya semantic color tokens, RTL shell, Lucide icons and app layout.

## Product telemetry contract v1

The first client event is module.viewed. The contract is versioned and supports the next structured event feature.used; event names outside that list are rejected. Module values come from a fixed allowlist. No page URL, referrer, IP address, search text, free-form message, prompt, payment data or secret is accepted.

The event stores an idempotency UUID, authenticated user, request-scoped Tenant and Workspace, allowlisted module and event name, an HMAC of the session identifier, allowlisted structured properties, schema version and server-generated occurred_at.

The application currently instruments module visits in the authenticated app shell only. Admin pages and public pages are excluded. This is a deliberately small first slice, not complete behavior analytics.

## Data truth

Overview, Customer account/Workspace memberships, module visits and subscription-status summaries are read from persisted application tables. Module usage currently means module views, not feature adoption, workflow completion or customer intent. Health scores, churn probabilities, needs, Flame topic analytics, personalization and opportunity rankings remain unavailable until their required structured signals and validation are connected. The UI presents these sections as insufficient-data states instead of estimating values.

Customer lookup is bounded to 50 records and masks email local-parts. Activity tables expose no raw session identifier or event actor email.

## Retention

Product telemetry defaults to 180 days, configurable through LENYA_INTELLIGENCE_RETENTION_DAYS and clamped to 30–730 days. A scheduled prune command deletes expired telemetry in batches. This retention applies only to the new product telemetry table; existing financial, audit, subscription and immutable business records are not touched.

## Next stages

1. Complete server-side lifecycle instrumentation for signup, Workspace creation, checkout/subscription transitions and support outcomes without capturing message bodies.
2. Add structured feature-use and workflow outcome instrumentation in high-value modules.
3. Build customer health only after a minimum observation window and validated support/feedback signals; publish transparent feature contributions.
4. Connect Flame usage counters and structured tool outcomes; never ingest private conversation content.
5. Connect Growth funnel stages to first-party plan comparison, checkout and subscription events; reconcile with immutable subscription/payment ledgers.
6. Implement needs/feedback taxonomy, experiment evaluation, consent/retention controls and authorized aggregate exports.
7. Add tenant-isolation, privacy, query-performance, API and browser tests before declaring the full Center complete.


## Growth experimentation

Experiment analytics use the existing Growth experiment, variant, assignment and public tracking-event stores. Assignments are counted by pseudonymous visitor key and conversions only when the configured goal event occurs after the assignment time. A visitor is counted once per variant. The report exposes aggregate counts, rates and Wilson 95% intervals only; it does not expose visitor keys, variant content or raw attribution payloads. Low sample sizes are labeled insufficient and no automatic winner is inferred.


## Structured feature adoption

Feature usage is stored in the dedicated nullable \`feature_key\` column, constrained to validated structured keys and indexed by event time. Module-view metrics filter strictly to \`module.viewed\`; feature adoption metrics filter strictly to \`feature.used\`. Successful Personal/Business Workspace provisioning and Branch creation emit server-side feature-use events. Failed operations do not emit completion/adoption events.


## Consent and retention

Analytics collection is off by default. Users may opt in or withdraw from Settings → Privacy & Data. The browser tracker checks the shared consent flag, and the server recorder independently checks consent under a user-row lock. Withdrawal clears the consent timestamp and deletes only the current user's telemetry rows in the same transaction. Account deletion cascades to the telemetry rows. The scheduled retention task removes events older than the configured 180-day window. Workspace, financial, subscription, audit and AI conversation records are separate and unaffected.


## Health, needs and opportunity signals

All person-level behavior analysis is filtered by current analytics consent. Customer health is an explainable operational engagement index (recent activity, feature-use evidence, active subscription and active workspace); it is not a churn prediction or assessment of personal traits. Needs discovery identifies repeated usage patterns across multiple consenting users and does not present them as explicit requests. Opportunity reporting only identifies modules that are both compatible with a Workspace profile and licensed by its plan but have no recorded view in the selected window. Aggregate personalization insight does not trigger automatic changes to a user's account or interface.


## Voluntary product feedback

Product feedback is a separate, user-initiated record and does not depend on behavioral analytics consent. The form accepts only a 1–5 rating, an allowlisted category, an optional module and a small set of known feature keys. Free-form text, contact details and payment data are rejected. Admin reporting aggregates these direct selections; explicit missing-feature requests are distinguished from needs inferred from repeated usage patterns. Feedback reports omit submitter identifiers and display only structured values.
