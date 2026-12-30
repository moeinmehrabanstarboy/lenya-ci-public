# Sports attendance membership renewal resolution — 2026-12-30

- Branch: `feature/lenya-industry-pack-platform`
- Implementation: `3c2433b925bdd730ceb3a151179465251655aaf7` (date-based membership resolution and query optimization).
- Contract: `member_reference` is a branch-unique membership-record identifier, not a reusable person identifier. A renewal creates a new membership record and must use a new reference. The server rejects duplicate references within the branch even when validity dates do not overlap.
- Attendance creation resolves the exact reference, then checks that the membership status is active/expired and its validity dates contain the attendance date. MySQL and SQLite filter the row-lock query by normalized reference; other supported drivers retain a branch-scoped fallback.
- Booking completion keeps a single tenant/Workspace/branch-scoped, row-locked and batched membership snapshot and requires exactly one status/date-eligible row for each attendance entry. Ambiguous/corrupt legacy duplicates fail closed.
- Regression `test_sports_member_attendance_is_branch_booking_and_membership_scoped_and_privacy_safe` now covers a prior-year expired membership, a renewed membership with a new unique reference, denial when trying to reuse the old reference, attendance capture, membership status revalidation, privacy-safe CSV and bounded lookup behavior.
- Exact MySQL 8.4 run on the earlier shared-reference fixture failed with 1 failure / 186 passes because the fixture violated the existing branch-unique reference rule. The failure was in the test fixture, not a reason to weaken the uniqueness invariant. The fixture and acceptance documentation have now been corrected.
- Exact-head CI for `64362ec38acb5366cae674d7f9d129f1ca6abd35` is pending/queued at the last observation. No local PHP/PHPUnit/MySQL/WAMP/browser execution is claimed.
- Governance: continue only on `feature/lenya-industry-pack-platform`; `main` and `development` are not modified; PR #174 remains open, Draft, unmerged. No merge, rebase or force-push.
