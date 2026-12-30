# Sports membership renewal resolution — 2026-12-30

- Branch: `feature/lenya-industry-pack-platform`
- Parent: `e37a476937c930816a5cd2d8243426131b5ba7ac`
- Scope: sports membership reference can legitimately recur across non-overlapping renewal periods. Attendance previously selected the first membership row for a reference, which could choose an older expired record and reject attendance within the newer valid period.
- Updated attendance creation to identify membership records by case-insensitive, branch-unique membership reference, then filter by allowed membership status and the attendance date. Duplicate references remain rejected even when their validity periods do not overlap. On MySQL and SQLite, the initial row-lock query is filtered by the normalized reference rather than locking every branch membership; other drivers retain the branch-scoped fallback. No candidate for the date rejects the attendance; multiple eligible overlaps fail closed as ambiguous.
- Updated booking completion to retain all matching memberships in the single scoped, row-locked snapshot and require exactly one status/date-eligible membership per attendance entry. The existing tenant/Workspace/branch scoping and query batching remain intact.
- Regression extends `test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe` with an expired prior-year membership and a current renewal sharing the same member reference; both attendance capture and booking completion must resolve the 2027-valid record.
- Validation: pending exact-head GitHub Actions. No local PHP/PHPUnit/MySQL/WAMP/browser execution is available in this session.
- Governance: commit only to this feature branch; no changes to `development` or `main`, no merge/rebase/force-push. PR #174 remains a validation draft.
