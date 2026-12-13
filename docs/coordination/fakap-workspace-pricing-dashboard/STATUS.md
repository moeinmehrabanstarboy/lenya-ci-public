# Fakap — Workspace Pricing & Unified Dashboard Status

- Mission owner: Project owner
- Execution assistant: Fakap
- Repository: moeinmehrabanstarboy/lenya-ci-public
- Working branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Integration target: development
- Latest development SHA: 1ac086a63dce1778ef6fe0be3124e0c0b5501a88
- Latest feature SHA: 52fae35bb98de506bb8ee0b6d01b8349999c1d54
- Main SHA (unchanged): e8a458e96ed9d49595469aaa0a87c5961a044729
- Last updated: 2026-12-13
- Estimated implementation progress: **70%**
- Current phase: **D — regression fixes and exact-head GitHub Actions validation**
- PR: #141 (open; not merged)
- Merge to development: **not performed**
- Main: **not modified**

## Completed implementation

- Personal Tenant/Workspace ownership is explicit and idempotent. Migration preflight rejects ambiguous/missing historical personal workspaces rather than inventing ownership.
- Personal finance authorization is owner-specific and independent from the selected business Tenant or business plan.
- Published subscription catalog is seeded separately from legacy plans: Start (1 business Workspace), Growth (3), Professional (10); Enterprise remains unpublished pending a finite approved configuration.
- Legacy plan definitions remain intact for existing subscribers. A current unpublished legacy plan is visible only to its existing subscriber.
- Prices and provider price IDs remain unset; no commercial amount has been invented.
- Member/branch quotas remain separately unconfigured; they are not silently coerced to numeric zero.
- Workspace profile catalog separates commercial, industrial and contracting families while keeping OrganizationBusinessType limited to its existing commercial values.
- Profile compatibility, subscription module entitlement and workspace role are enforced at both route and service boundaries for the protected verticals.
- Downgrade flow requires an owner-selected retained set when capacity is exceeded. Unselected and archived business workspaces remain stored and become read-only; they are not deleted.
- Paid upgrades reconcile the existing retained set and fill newly available capacity in stable Workspace order. Provider callbacks cannot initiate a downgrade.
- Dashboard exposes a permanent owner-specific personal entry, business family groups, collaborative memberships with owner/role labels, search and sorting.
- Design research has been refreshed from official product documentation and changelogs.
- Latest development gaming branch-switcher regression fix was merged into this feature branch through regular Merge PR #143.

## CI / validation at latest recorded feature head

PR #141: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/141

- Exact PR head: 52fae35bb98de506bb8ee0b6d01b8349999c1d54
- Exact PR base: 1ac086a63dce1778ef6fe0be3124e0c0b5501a88
- Security/dependency audit: **PASS**
- Assistant 3 memory/RAG isolation, ingestion, retrieval and citations: **PASS**
- Assistant 1 non-Moadian feature suites: **IN_PROGRESS**
- Assistant 2 validation: **IN_PROGRESS** (security sub-job passed; other jobs still running)
- Vandar payment suite: **IN_PROGRESS**
- Operations MySQL 8.4: **IN_PROGRESS**
- Main tests / full SQLite suite: **PENDING**
- Jack frontend format workflow: skipped by workflow configuration; not a failure.

Earlier exact-head CI findings were corrected: explicit downgrade fixture selection, outdated plan-catalog assertions, subscription audit metadata allowlist, and profile-compatible AI fixtures. These earlier failures are not represented as final passing results; the latest head must complete its own checks.

## Remaining work

- Finish the exact-head SQLite, MySQL 8.4, Vandar/payment and Assistant 1/2 checks; fix all failures and rerun.
- Finish targeted tests for provider-upgrade workspace selection reconciliation and the full downgrade/controller flow.
- Finish frontend TypeScript/format/build and browser/responsive validation via available CI.
- Review owner onboarding form flow, draft preservation and subscription usage/history UX.
- Verify latest development and re-sync with a normal merge if it advances again.
- Update this report with final check-run IDs and conclusions before asking for integration approval.

## Environment limitation

The execution environment cannot resolve github.com from a local shell, so no local clone, local PHPUnit, local MySQL, TypeScript, build or browser command is claimed as executed. GitHub Actions are being used for remote exact-head validation.

## Release boundary

PR #141 is not merged. development remains the integration target. main remains unchanged until the project owner completes local acceptance and approves a release.
