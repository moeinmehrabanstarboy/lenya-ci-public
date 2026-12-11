# Lenya Growth — Development Status

## Repository and branch
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-growth-platform`
- Base branch: `development`
- Base commit at branch creation: `d082affd2a99d0faf1ece2b0f886ce271414c64b`
- Current checkpoint commit: pending this status-file commit
- Merge policy: do not merge into `development` or `main` without explicit owner approval.

## Progress
- Overall weighted completion: 2% (repository preparation and initial checkpoint only; no Growth feature is claimed complete).
- Current phase: Phase 0 — repository and architecture discovery.
- Completed:
  - Confirmed repository access with read/write permissions.
  - Confirmed `development` exists and is the base for this feature branch.
  - Created `feature/lenya-growth-platform` from the exact current `development` ref.
  - Verified branch comparison: identical to `development`, zero commits ahead/behind at creation.
  - Confirmed stack from `development`: Laravel 13, PHP ^8.3, Inertia React 3, React 19, TypeScript, Tailwind 4 / Vite Plus.
  - Confirmed current user model has no declared platform-admin field or role relation; Growth authorization must not assume a tenant/workspace role.
  - Confirmed existing web middleware currently authenticates user sessions and applies tenant/workspace context globally; Growth routes must be isolated from tenant scoping.
- Not yet implemented:
  - Growth database schema, models, services, authorization, controllers, routes, UI, public landing pages, CRM, pipeline, campaigns, demo sandbox, analytics, CMS, A/B tests, Marketing Agent, content/catalog/poster assets, tests and docs.

## Architecture decisions and constraints
- Lenya Growth is a platform-level module, separate from customer Tenant and Workspace data.
- Planned backend namespace: `App\\Domain\\Growth\\` (subject to consistency with repository conventions discovered during implementation).
- Planned UI namespace: `resources/js/pages/admin/growth/`.
- All Growth-owned tables use the `growth_` prefix.
- Public marketing pages may accept anonymous traffic, but admin management endpoints must require authentication and an explicit platform-admin allowlist; never infer platform-admin status from tenant/workspace membership.
- Do not expose private lead/contact data to public endpoints or analytics events.
- Demo scenarios must use isolated synthetic data and must not invoke customer operations.
- AI integrations must use existing configured agent infrastructure only; if no valid provider/configuration is present, report the integration as blocked rather than simulate a live model.
- Do not modify `main` or `development`; do not delete branches; do not merge or open a merge PR without approval.

## Known risks / blockers
- A dedicated platform-super-admin identity/role abstraction was not found on the inspected `User` model. Inspect the complete authorization conventions before implementing admin access. Prefer an explicit, environment-configured immutable user-ID allowlist unless the repository already provides a stronger platform-admin authority.
- GitHub connector can read/write individual text files but does not provide a local PHP/Node runtime; code execution, browser visual tests and full CI execution must be verified by GitHub Actions or the owner’s local environment.
- External marketing/ad/analytics integrations and AI provider secrets are not assumed to exist.

## Exact last stopping point
- Feature branch was created from `development` and compared successfully.
- Repository files inspected: `composer.json`, `package.json`, `routes/web.php`, `bootstrap/app.php`, `app/Models/User.php`, `app/Providers/AppServiceProvider.php`.
- The first implementation task is to inspect existing authorization, agent runtime, dashboard layout/navigation and migration conventions; then implement a secure Growth foundation (admin allowlist, migrations, models, services, route isolation) before UI work.

## Next action
1. Inspect authorization, AI/agent, admin/dashboard and migration conventions on this feature branch.
2. Implement and test the Growth foundation without modifying shared tenant/workspace behavior.
3. Update this file after each completed module group and commit each checkpoint.
