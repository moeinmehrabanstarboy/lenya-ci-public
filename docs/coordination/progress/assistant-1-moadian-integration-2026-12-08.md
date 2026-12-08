# Assistant 1 Self-TSP integration checkpoint — 2026-12-08

- Target: `development`; base before candidate construction: `809db4b57c62fabd4b1579e72e5e9a31207a279a`.
- Coordinator-only candidate: `coordinator/moadian-development-reconciliation-2026-12-08`.
- Source: `assistant-1-moadian-self-tsp` / PR #71. Source branch and PR are retained for audit.
- Product files are being integrated from the 102-file PR scope rather than replacing development with the much older source tree. Historical Moadian-only formatter/workflow variants are intentionally not copied; current general CI workflows remain authoritative.
- New Self-TSP components include scoped fiscal-memory and credential records, encrypted credential material, external key-provider contract with fail-closed unconfigured default, outbox assignment, row-locked dispatch attempts, lease recovery, retry/dead-letter handling, inquiry/reconciliation, lifecycle revisions and operator-reviewed schema gating.
- Additional integration hardening: encrypt existing tax-profile identifiers at rest, hide those fields from model serialization, decrypt only at controlled display/verification boundaries, add the composite unique key required by the assignment foreign key without rewriting an older migration, and update test fixtures accordingly.
- Dispatch and production approvals remain false by default. No real provider credentials, private keys, PINs or secrets are added. Current protocol versions and tax rules remain provisional until official primary-source conformance is confirmed.
- Required next gate: candidate-head tests, MySQL 8.4 migration/rollback, security audit, payment gateway checks, frontend contracts/build, and review of any CI failures before opening/merging an integration PR.
- Never alter `main`; never delete, reset, rename, or force-push any source branch.
