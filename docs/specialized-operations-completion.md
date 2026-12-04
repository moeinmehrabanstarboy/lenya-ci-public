# Specialized Operations Completion

## Scope and delivery boundary

This workstream is isolated on `feat/specialized-operations-completion`, based on `development`. It must not be merged into `main` directly. Work is limited to the application's internal operational workflows and provider-neutral integration contracts.

## 1. Gaming-centre manual session operations

### Operating model

Gaming-centre equipment is not remotely controlled and does not require a physical hardware connection. The manager operates the Lenya panel: the customer chooses a pool table or PlayStation/console, and the manager starts the corresponding timer in the panel. The system records the session and calculates the charge using the configured tariff when the manager ends it.

### Required workflow
- Configure branch-scoped resources as logical stations: PCs, PlayStations/consoles, and billiard tables.
- Define branch-scoped tariffs for each station type, including billing unit length, minimum units, currency, and optional prepaid time packages.
- The manager starts a session by choosing an available station and applicable tariff; the server records the authoritative start timestamp.
- The elapsed-time display advances automatically while a session is active, but the client clock is display-only. The server remains authoritative for end time, duration, and charge.
- The manager ends the session from the panel. The server calculates the charge from the immutable tariff snapshot and creates/reconciles the session bill.
- For billiard and PlayStation matches, the manager must record the winner and loser before ending the session. Both names are stored with the session, branch, recording manager, and timestamp, and appear in session history. The result is inserted atomically with session completion and billing, protected against update/delete at the database layer, and written to the workspace audit log.
- Prevent two active sessions from occupying the same station. Support safe concurrent requests with row locking, revisions, and idempotency keys.
- Keep the session and station audit history, including the responsible manager and branch.

### Acceptance criteria
- Managers can register billiard tables and PlayStation stations without any device SDK, local gateway, hardware credentials, device command, or device callback.
- A station cannot be started when it is already occupied, out of service, or not authorized for the current branch.
- Billiard and PlayStation sessions cannot be completed without two different player names and a winner/loser result; the result is committed atomically with session completion and billing.
- Multiple station types use tariffs matched to their type; historical sessions retain the tariff snapshot even if a tariff changes later.
- Active timers tick in the UI without requiring refresh, while final duration and billing are calculated only by the server.
- Tenant/workspace/branch isolation, role checks, audit history, optimistic concurrency, and idempotency are enforced server-side.

## 2. Restaurant kitchen queue and operations

### Required real-time contract
- Persist queue/order state as the source of truth; realtime messages are notifications, not the database.
- Publish events only after the transaction commits.
- Include event ID, workspace/branch ID, aggregate ID, sequence/version, event type, and occurrence time.
- Authorize subscriptions against the authenticated user's workspace and branch membership.
- Support reconnect/resume, duplicate delivery, ordering/version checks, and periodic state reconciliation.
- Keep a polling fallback when a realtime provider is unavailable.

### Current implementation
- The kitchen display now refreshes its branch-scoped queue every four seconds while the browser tab is visible.
- Refresh requests use the authenticated same-origin endpoint, disable browser caching, reject mismatched workspace/branch payloads, and prevent overlapping requests.
- A failed refresh preserves the last received queue and visibly marks synchronization as degraded; a successful refresh restores the connected status.
- This is near-real-time polling, not a WebSocket/push integration. A true push provider remains a separate provider-dependent enhancement.

### Operational states
Define explicit, validated transitions for accepted, preparing, ready, served, cancelled, and rejected states. Prevent stale clients from overwriting newer versions. Record actor, timestamps, and branch context for every transition.

### Acceptance criteria
Parallel kitchen stations receive updates without cross-branch leakage; duplicate/reordered events do not corrupt state; transaction rollback never emits a committed-order event; reconnect restores the current queue.

## 3. Ingredient cost and cost of goods sold

### Required costing model
- Store recipe versions and ingredient quantities in normalized units with explicit conversion rules.
- Record stock movements as immutable ledger entries; corrections use reversals, not destructive edits.
- Preserve purchase price, landed cost components, supplier, lot/batch, and effective date.
- Choose and document a costing policy per organization (for example weighted average or FIFO); never silently mix methods.
- Snapshot the recipe and cost inputs used by each completed sale so historical margins remain reproducible.
- Handle waste, yield, preparation loss, transfers, returns, and negative-stock policy explicitly.

### Acceptance criteria
Unit conversions are deterministic; recipe cost reconciles to ingredient ledger movements; historical reports do not change when a recipe or supplier price is edited; concurrent consumption cannot oversell stock.

### Current implementation gap
Purchase receipt items now preserve the unit-cost and currency snapshot at the time each partial or complete receipt is accepted; the migration backfills existing receipt rows from their purchase-order lines. The branch has not yet added recipe-to-ingredient links, cost valuation layers, weighted-average/FIFO valuation, recipe version snapshots, or COGS postings for restaurant sales. Do not infer a production COGS figure from purchase prices alone. Completion requires selecting the valuation method, defining opening-stock valuation, and connecting recipe consumption to the branch warehouse and sale lifecycle.

## 4. Hospitality reservation and external management integrations

### Required adapter boundary
- Use provider-neutral reservation and availability contracts with vendor-specific adapters.
- Map external property, room type, room, rate plan, reservation, guest, and cancellation identifiers to workspace-scoped records.
- Verify webhook signatures and timestamps; deduplicate provider event IDs and support replay-safe processing.
- Use idempotency keys for outbound create/update/cancel requests.
- Reconcile availability and reservation changes to handle delayed, duplicated, or out-of-order provider events.
- Protect guest personal data and restrict access by role and property/branch.

### External prerequisites
Provider(s) to support, API documentation, sandbox credentials, webhook configuration, rate limits, and the source-of-truth policy for availability and pricing. Until supplied, integrations remain disabled and only contract tests/mocks are appropriate.

### Current implementation gap
The application already supports internal reservation, availability, check-in/check-out, and folio workflows. This branch does not claim an OTA, channel-manager, booking-engine, or property-management-system connector is live. A concrete provider and its sandbox/API contract are required before outbound synchronization or incoming webhook processing can be verified.

## 5. Financial and invoicing workflows dependent on policy

### Required policy model
- Keep tax registration, jurisdiction, tax rates, invoice numbering, rounding, fiscal periods, and document requirements configurable and versioned by legal entity.
- Persist the applied policy snapshot on each issued invoice; later policy changes must not rewrite historical documents.
- Separate draft, issued, voided, credited, paid, and partially paid states with guarded transitions.
- Use immutable financial entries and compensating credit/debit documents for corrections.
- Reconcile invoice totals, tax breakdowns, payment allocations, refunds, and ledger postings in one transaction or an outbox-backed workflow.
- Require explicit policy configuration before issuing legally binding invoices; do not hardcode a jurisdiction or claim tax compliance without review.

### External prerequisites
Operating jurisdictions, entity tax registrations, invoice legal requirements, numbering rules, rounding rules, and accountant-approved treatment of discounts, deposits, cancellations, and refunds.

### Current implementation gap
Existing application billing, partial-payment, and tax-calculation workflows do not by themselves establish legal fiscal compliance. No jurisdiction, tax registration, invoice numbering policy, or certified fiscal-provider contract is assumed by this branch. Invoice issuance must remain policy-gated until those values are approved for the operating legal entity.

## Cross-cutting security and reliability requirements

- Every operation is tenant/workspace/branch scoped and authorized server-side.
- External credentials are stored encrypted and never returned to Inertia props, logs, or exception messages.
- External calls use bounded timeouts, retries with backoff, circuit breaking where appropriate, and idempotency.
- Use an outbox/inbox pattern for reliable event delivery and deduplication.
- Audit security-sensitive actions without logging payment credentials or guest secrets.
- Add feature flags and per-workspace enablement; default all external integrations to disabled.
- Provide fake adapters and deterministic contract tests for CI.

## Completion gates

This workstream is not considered 100% complete merely because interfaces or mock adapters exist. Completion requires:
1. Repository implementation and automated tests for each internal contract.
2. Successful CI on this branch and a clean comparison against current `development`.
3. Real sandbox/integration tests for each selected realtime, hospitality, and fiscal provider.
4. Written approval of unresolved commercial, accounting, and jurisdiction-specific policies.
5. A reviewable pull request targeting `development`; never merge directly into `main`.

## Current execution note

The branch contains the clarified manual gaming operations contract and UI support for billiard/PlayStation station types with an automatically advancing elapsed-time display. No physical device connection is intended. Third-party hospitality, realtime restaurant, and fiscal integrations still require provider credentials/specifications or jurisdiction-specific decisions before they can be activated and declared production-complete.
