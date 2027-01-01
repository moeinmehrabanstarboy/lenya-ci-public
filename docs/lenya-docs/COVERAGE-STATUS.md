# Coverage status

## Implemented in this platform slice

- Public `/docs` and `/docs/{slug}` routes.
- Fourteen category groups and twenty-nine public articles.
- Structured article metadata: slug, title, description, category, tags, publication/update dates, publication status and access scope.
- File-backed Markdown with safe rendering and restricted public-catalog filtering.
- Search over public article metadata and body text, with multi-term AND matching, weighted result ordering and original-text highlight ranges.
- Persian/Arabic normalization and English matching.
- Keyboard search shortcuts, query URL, responsive category navigation and article TOC.
- Previous/next links, related articles, code-copy controls and persisted helpful/not-helpful feedback. Feedback is limited to 10 votes per browser session per minute, is session-scoped and stores no account or IP identifier.
- Landing-page links for desktop and mobile.

## Task-level operational guidance added

- Flame knowledge, memory, tool access and risk-aware action approval, including server-confirmed approval/execution and stronger approval for high, critical or unknown risk.
- Restaurant menus, recipes, dining areas, reservations, waitlists, kitchen queue, bills and settlement.
- Hospitality room/rate setup, availability, reservations, cancellation, deposit-refund, check-in/check-out, Folio and housekeeping.
- Gaming stations, tariffs, time packages, reservations, waitlists, sessions, added services, bills, settlement and result correction.
- Payroll personnel, contracts, rule-set drafts, time-entry approval, periods, calculation runs, payroll approval, ledger posting and slips.
- Taxpayer profiles, internal review, Sandbox states, fiscal-memory/credential approval, internal snapshots, plus cheque settlement and reminders. Live external invoice submission is not presented as enabled by the current UI.
- Workspace-scoped API tokens and scopes, one-time token display, webhook allowlists and secrets, delivery states/retries, and staged data import/export. Import/Export limits are explicitly verified: 10 MiB uploads, 50k rows, 100 columns, XLSX single-sheet/50 MiB expanded input, 40 selected export columns, 50k export rows, 20-sheet/100 MiB workspace XLSX bundle, 24-hour export availability and 90-day Import retention.

## Verification still required

- Complete role, permission and entitlement matrix for all route families.
- Live-browser visual review for all specialist workflows and role variants.
- RTL layout, dark/light theme, keyboard-only and screen-reader review across article and search interactions.
- Copy-button behavior in supported browsers and an automated broken-link scan.
- Exact-head TypeScript, formatter, frontend contracts, production build and MySQL 8.4 results.
- Owner-side local WAMP smoke test; no local environment validation is claimed from this remote GitHub session.


## Additional task-level procedures verified

- Store catalog/inventory: goods vs. services, unit categories and purpose-based conversions, variants, price lists, warehouse/branch scope, inbound/outbound adjustments, opening valuation, warehouse transfers, up-to-100-item stocktakes and order stock reservations/releases.
- Store purchasing/sales: draft purchase/sale, partial purchase receipts, returns bounded by quantity already received/sold, posting/POS payment, cash-shift open/movements/close and final-state checks.
- Personal Finance: personal-owner entitlement, separate account types/currencies, immutable ledger reversal, income/expense/transfer entries, budgets, account-linked saving goals, recurring weekly/biweekly/monthly/yearly rules with timezone preview/pause/resume/cancel and reviewed/skipped occurrences, calendar and CSV report.
- Workspace loyalty: point accrual from posted sales, point value/expiry lots, membership and tier thresholds, active rewards/redemption against draft sales, audience-filtered campaigns and scheduled point expiry.
