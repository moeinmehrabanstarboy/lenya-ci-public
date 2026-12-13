# Fakap — Recovery Checkpoint

## Exact repository state

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Feature HEAD: 52fae35bb98de506bb8ee0b6d01b8349999c1d54
- Latest development: 1ac086a63dce1778ef6fe0be3124e0c0b5501a88
- Main: e8a458e96ed9d49595469aaa0a87c5961a044729 (unchanged)
- PR #141: feature -> development; open, checks running; not merged.
- PR #143: development -> feature; merged with regular merge commit 52fae35bb98de506bb8ee0b6d01b8349999c1d54.
- Previous synchronization PR #139: merged with regular two-parent merge commit 1b9e43590136302c009424f26c10caf0d70595bb.
- Progress estimate: 70% implementation; final verification and onboarding details remain.

## Completed source areas

1. Personal Tenant ownership/provisioning and personal-finance separation.
2. Published Start/Growth/Professional pricing catalog (business-workspace capacity 1/3/10), legacy grandfathering and unpublished Enterprise placeholder.
3. Independent workspace-module entitlements, profile catalog and route/service access guards.
4. Owner-selected downgrade retention, immutable historical events/audit and read-only over-quota behavior.
5. Provider-driven upgrade selection reconciliation; callbacks cannot downgrade capacity without owner selection.
6. Dashboard personal/family/shared grouping, collaborative owner/role labels, search and sort.
7. Design research and governance synchronization.

## Latest test and CI state

PR #141 is validating SHA 52fae35bb98de506bb8ee0b6d01b8349999c1d54 against development 1ac086a63dce1778ef6fe0be3124e0c0b5501a88.

- Security/dependency audit: passed.
- Assistant 3 memory/RAG tests: passed.
- Assistant 1 non-Moadian suite: running.
- Assistant 2 validation: running; security sub-job passed.
- Vandar payment suite: running.
- Operations MySQL 8.4: running.
- Full tests: pending.

No local runtime test is claimed because the execution environment cannot resolve github.com from a shell.

## Important implementation decisions

- Tenant remains the payer/account boundary and owns one Subscription.
- Personal finance belongs only to the authenticated user’s verified personal Tenant/Workspace and is not a paid business-plan feature.
- All business families consume the same Tenant-owned business-workspace quota.
- Legacy plan rows and their protected definitions are not mutated.
- A downgrade never deletes Workspace data; it requires explicit owner selection when current usage exceeds target capacity.
- Archived business workspaces continue to count toward capacity.
- A paid upgrade preserves current writable selection and fills additional slots in stable creation order.
- A payment callback cannot silently downgrade the current plan or reduce writable access.
- New published plans have no prices until centrally configured; Enterprise remains unpublished until finite limits and modules are approved.
- Missing member/branch quotas remain visibly unconfigured rather than being represented as a hard-coded zero.
- Profile module compatibility and subscription module entitlement are checked independently.
- AI /ai and Juliet's visual assets are outside this mission; latest development changes from other workstreams are preserved by ordinary merges.

## Resume sequence

1. Fetch current feature, development and main SHAs.
2. Fetch PR #141 latest check runs and inspect each failed job log.
3. Fix the source or test contract on the feature branch only.
4. Re-run checks on the latest feature head; never copy older PASS results to a new SHA.
5. If development advances, inspect its exact changed files and merge it normally into this feature branch.
6. Update STATUS, TASKS and TEST-REPORT with exact evidence.
7. Do not merge PR #141 until all mandatory checks are green and review is complete.
8. Keep main unchanged pending owner local acceptance.
