

## Recovery checkpoint — post-reversal static reconciliation (2026-12-06)

- Current dedicated work branch: `assistant-2-manufacturing-costing`; repository: `moeinmehrabanstarboy/lenya-ci-public`.
- PR #64 (`assistant-2-manufacturing-project-accounting`) is closed and merged into `development`; its historical test evidence is not evidence for this costing branch.
- Current branch comparison against `development`: **116 commits ahead, 2 commits behind**; merge base `77be2108a658aa12c58c828d0fa9e76277bc105c`. Do not fast-forward or overwrite either ref; reconcile the two newer development commits during final integration review.
- Static inspection of the current branch confirms the costing ledger writer handles source-aware WIP reversal journal links for `production_output`, `direct_cost`, and `material_issue`, validates original and compensating stock movements, checks exact quantity/cost/currency/creator/branch lineage, and uses the original journal's account snapshots.
- The branch includes immutable `manufacturing_wip_reversals` and `manufacturing_material_issue_reversal_allocations` migrations with scoped composite foreign keys, uniqueness/idempotency constraints, and update/delete protection. A later scrap-snapshot migration preserves reversal source details.
- Material issue reversal is full-only and fails closed for legacy/incomplete allocation history, later stock movements/output, released reservations, insufficient WIP, and source/account mismatches. Do not loosen these gates without a separately designed and tested re-costing model.
- The manufacturing costing page and order page contain corresponding projections/actions; the current branch also contains inventory sale COGS posting and partial sale-return COGS reversal using historical account snapshots.
- Costing policy remains: perpetual moving weighted average; exact decimal arithmetic; unknown legacy stock requires audited opening valuation; no implicit FX; no guessed abnormal-scrap threshold or account; posted history is immutable.
- **Not implemented by policy choice / owner decision required:** cross-currency FX conversion and abnormal-scrap expense treatment. Keep these paths blocked; do not invent rates, thresholds, or chart-account mappings.
- **Validation state:** no tests, builds, static analysis, Security Audit, concurrency tests, or Actions were run on this branch during the current development phase, per instruction to defer comprehensive testing until Feature Freeze. Last validated SHA remains `none`.
- The validation workflow intentionally supports manual dispatch for this branch at Feature Freeze; the automatic push trigger remains scoped to the prior manufacturing-project branch. Do not trigger the full matrix before feature freeze.
- No changes were made to `main`, `development`, or another assistant's branch; no branch was deleted, force-pushed, or rewritten.
- Next development work: complete a final static review of source journal / WIP reversal edge cases and project-accounting integration, reconcile the two development-only commits without dropping branch work, update rollout documentation, then freeze and run the exact-SHA validation matrix. Create/update a Draft PR targeting `development` only after green validation; do not merge without owner approval.
