# Jack — Product and Security Decisions

## Confirmed architecture
- Lenya Home remains the existing authenticated `/dashboard` page, now titled `خانه Lenya`; it remains the workspace center and is not replaced by an industry dashboard.
- `WorkspaceCard` is the canonical workspace entry surface. It already resolves industry-specific destinations and remains in place. If a business workspace has no branches yet, the card sends its owner to branch creation instead of a dashboard route that would fail without an active branch.
- Gaming, Hospitality, and Restaurant have workspace-entry controllers that resolve an authorized branch before redirecting to the specialized live operations page.
- Store uses the shared operations engine through `routes/operations.php` and `SharedOperationsController::storePage`; do not create a second Store backend or ledger.
- The specialized live pages already use persisted backend data. Preserve their existing route and component contracts rather than rebuilding the vertical modules.
- The shared finance ledger remains the only financial posting path.

## Owner and operator permissions
- Built-in owner/admin/manager roles receive `gaming.payments.receive` and `gaming.configuration.manage` alongside the existing Gaming management permissions.
- A custom Gaming operator requires `gaming.manage` for day-to-day operations and `gaming.payments.receive` for invoice receipts. Neither permission grants `finance.view` or `finance.manage`.
- `gaming.configuration.manage` is separate from operational `gaming.manage`. Tariff creation/update/status, time-package creation, and service-catalog configuration require the configuration permission in the backend.
- A payment-authorized operator receives only the bill amount, paid amount, remaining amount, currency, and bill status for the relevant session. Bill line items, payment history, aggregate finance, account names/IDs, income category names/IDs, and ledger details are not included in their page data.
- Gaming management reports require the separate `reports.view` permission. Operators with only day-to-day Gaming and invoice-receipt permissions cannot open either the report page or report JSON endpoint.
- The owner retains both configuration and operational capabilities, including all operator tasks. Existing branch-manager and organization-manager branch-scoped configuration rights are preserved; they are not treated as ordinary operators.

## Operator payment destination rule
- No new financial account, income category, or default account is created automatically.
- For an operator without `finance.manage`, the server resolves a payment destination only when exactly one active account exists for the current Tenant + Workspace + Branch + invoice currency, and exactly one active income category exists for that Tenant + Workspace.
- The operator never receives those finance reference records in Inertia props and cannot choose or change them.
- If either lookup is missing or ambiguous, the payment request is rejected with a configuration validation error. An owner/authorized finance user must resolve the existing configuration. The server does not select the first item or infer a destination.
- Submitted account/category IDs are ignored for the operator path; the server resolves the unique eligible destination itself.
- The ledger entry is recorded through the shared `RecordFinancialTransaction` service's narrowly authorized Gaming-payment entry point, then linked to the Gaming bill/payment row with existing idempotency and audit behavior. Operator idempotency hashes the submitted bill/payment facts rather than server-resolved destination IDs, so a safe retry still returns the original entry if an owner later changes finance configuration.
- If the account/category configuration is ambiguous, the payment is rejected before creating either a Gaming payment row or a ledger entry.
- Ending a session continues to create the bill only; it does not mark the bill paid.

## Navigation
- Each primary specialized dashboard now has a visible `خانه Lenya` return link.
- Gaming, Hospitality, and Restaurant now share a branch switcher driven only by each backend service's authorized `availableBranches` list. It is hidden for a single-branch workspace; direct URL changes remain protected by backend branch checks.
- Store remains on the shared workspace-level Operations model: its existing branch list is used for branch-bound inventory/document selection and restricted memberships are enforced by the shared service. A global Store branch filter is not added until its aggregate-vs-single-branch semantics are explicitly confirmed.
- A workspace card with zero branches offers `ایجاد شعبه اول` and routes to the existing branch-management page; once a branch exists, the card offers the business-specific dashboard.
- The shared Store/Operations live pages now expose the same return link, so Store subpages do not strand the user away from Lenya Home.
- Existing branch-aware routes and selectors are preserved; direct branch access remains backend-authorized.

## Open review items
- Verify all four verticals' owner/operator props and backend mutation gates end-to-end; only Gaming's narrow operator payment/configuration separation has been changed in this implementation pass.
- Confirm the existing business onboarding flow creates/links the first branch and that workspace cards route correctly for every supported business type.
- Confirm Store's workspace-level aggregate view and branch-scoped data semantics meet the product's desired multi-branch interaction; do not add a second branch selector without reconciling its current shared operations model.
- Run full PHP, frontend, build, SQLite, MySQL 8.4, and security workflows before marking the branch ready.
- No PR has been opened; repository governance marks PR creation as owner-approval-required.
