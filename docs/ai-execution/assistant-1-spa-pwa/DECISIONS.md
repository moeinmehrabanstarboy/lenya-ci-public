# Technical Decisions

## D-001 — Preserve the existing application stack
**Decision:** Keep Laravel 13, Inertia 3, React 19 and Vite Plus.  
**Reason:** The stack is already present and integrated; replacing it would add migration risk and could regress the 132 existing page modules. No alternative framework is justified by the baseline evidence.

## D-002 — Native PWA primitives first
**Decision:** Prefer Web App Manifest, Service Worker, Cache API and IndexedDB before adding a PWA plugin or client-side database dependency.  
**Reason:** The app already has a Vite public asset directory and no PWA package. Native APIs provide a smaller initial dependency surface. Revisit only if integration requirements prove a plugin beneficial.

## D-003 — Private server responses are network-only
**Decision:** Never cache authenticated HTML pages, Inertia JSON/page responses, API responses, auth/session routes, payment, financial, reservation or tenant/workspace data in the Service Worker.  
**Reason:** Cache Storage is not an authorization boundary. Private responses may outlive user, tenant or workspace changes. Only allowlisted versioned static assets and a data-free offline document may be cached.

## D-004 — Offline capabilities are intentionally narrow
**Decision:** Initial offline support covers app shell and explicitly scoped drafts/notes. Business writes remain online until their endpoint has a server-enforced idempotency key, authorization revalidation, version/conflict policy and safe retry semantics.  
**Reason:** A generic client queue that blindly replays POST/PATCH requests could duplicate a booking, payment, inventory move or privileged action.

## D-005 — Sync is foreground-first
**Decision:** Implement online-event and user-triggered synchronization as the reliable baseline; Background Sync may be an optional enhancement where supported.  
**Reason:** Background Sync is not available in all major browsers and requires secure contexts. The core product must not depend on it.

## D-006 — Inertia remains the navigation authority
**Decision:** Keep Inertia client-side visits and browser history as the SPA mechanism. Service Worker does not attempt to replay or cache private Inertia navigation.  
**Reason:** The current React app already uses createInertiaApp and its Laravel adapter. Preserve form, CSRF, policy, validation and workspace context behavior.

## D-007 — Do not guess browser install capabilities
**Decision:** Feature-detect install prompts and standalone display. On iOS/iPadOS, show a user-initiated Add to Home Screen guide rather than relying on Chromium's beforeinstallprompt event.  
**Reason:** Installation UI differs across engines and OS versions.

## D-008 — Draft-only local persistence
**Decision:** Local persistence stores short plain-text drafts only. Each record is keyed by user, tenant and workspace scope, expires after seven days, and is capped at 50 records per scope. The previous user's records are purged after logout or account change when the app observes the identity transition.
**Reason:** IndexedDB is persistent browser storage, not a trusted security boundary or encrypted vault. Credentials, session tokens, payment data, financial records, reservation writes and other sensitive business payloads must not be stored there. Cross-scope queries must never return a record from another user/tenant/workspace.


## D-009 — Do not defer the complete tenancy prop before consumer mapping
**Decision:** Keep the existing navigation-critical tenancy contract available on initial application visits. First map every consumer, then separate small navigation summaries from page-specific data before applying optional/deferred delivery.
**Reason:** `app-top-navigation.tsx` consumes the current tenant, tenant list, workspace list, selected workspace and subscription. `HandleInertiaRequests::share()` eagerly assembles this data with multiple relationship/aggregate queries. Deferring the entire prop could break the persistent navigation; leaving it untouched without measurement also risks unnecessary work. The safe next step is consumer mapping and before/after query/payload measurement.


## D-010 — Preserve legacy tax registration route names through a compatibility adapter
**Decision:** Keep the existing eight `workspaces.tax-invoices.registry.*` route names and URLs operational using an adapter that delegates to the current tax invoice profile, fiscal-memory and credential controller/service actions.  
**Reason:** Route:list exposed a missing controller class. Removing or renaming routes could break existing links and integrations. The adapter scopes credential lookups by the active tenant and workspace; route target tests verify all eight actions. Internal Sandbox approval is not represented as government verification.

## D-011 — Validate static asset MIME on cache writes and cache hits
**Decision:** Cache only same-origin fingerprinted Vite assets whose response MIME matches the asset extension. Apply the same check to Cache Storage hits; evict mismatched/legacy entries and fetch a valid response from the network.  
**Reason:** An older Service Worker may already have stored an HTML fallback under a JavaScript/CSS URL. Validating network writes alone does not prevent that stale entry from being served.
