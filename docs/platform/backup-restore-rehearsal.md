# Backup and restore rehearsal

## Scope

The `backup-restore-rehearsal` GitHub Actions workflow runs an isolated MySQL 8.4 smoke rehearsal. It creates two disposable databases inside the workflow's service container, seeds a synthetic fixture, creates a logical dump, restores that dump into the second database, and verifies the restored result.

The workflow does **not** read application credentials, connect to a tenant database, upload a backup artifact, or prove that production backups exist. It is a repeatable restore-path check, not a production backup service.

## Automated checks

The rehearsal verifies:

- Source and restore databases are separate, run-scoped disposable databases.
- Parent/child rows restore with the expected values and exact DECIMAL precision.
- The trigger-created audit rows are present after restore.
- The foreign-key constraint, stored procedure, trigger and scheduled event metadata are restored.
- The restored trigger executes after restore.
- The restored foreign key rejects an invalid parent.
- The dump is non-empty and receives a SHA-256 checksum.

The workflow summary records the CI run ID, MySQL version, backup checksum and byte size, backup and restore durations, and fixture row counts. It does not publish or retain the dump itself.

## Production readiness is separate

A successful CI rehearsal is not evidence that production has a recoverable backup. Before relying on backups operationally, the infrastructure owner must separately document and validate:

1. Automated backups for every production database and required private object/file storage.
2. Encrypted storage, key custody/rotation, access restrictions, immutable retention and off-site or cross-region copies.
3. Restore credentials and a recovery environment isolated from production, with no overwrite of live data.
4. Database plus object-storage/configuration consistency, schema/application compatibility, and integrity checks after restoration.
5. Observed recovery point and recovery time, with approved RPO/RTO targets and recorded rehearsal results.
6. Retention and legal-hold policy for financial records, customer data and audit evidence.
7. Named operational owner, escalation path and owner approval before any production restore or purge.

Do not infer backup retention, recovery guarantees or successful production restore from application data-retention settings or this synthetic workflow.
