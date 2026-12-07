# Database Backup, Restore and Retention Runbook

## Purpose and safety boundary

This document describes a manual MySQL 8.4 backup and an isolated restore rehearsal. It is an operator procedure, not evidence that a backup or restore has been performed.

**Never rehearse a restore against a production database.** Restore only into a newly created disposable database with a distinct name. Never put database dumps, customer uploads, `.env`, `APP_KEY`, certificates, tokens, or production data in Git, a public build artifact, or an unencrypted shared folder.

## Recovery set

A recoverable application state may require all of the following from the same recovery point:

- The application database, including schema, rows, foreign keys, indexes, triggers, routines, and events used by the deployment.
- User-uploaded and generated files under configured private storage locations. Review `storage/app` and any local public upload directory such as `public/storage`.
- The exact deployed release/source commit and dependency lockfiles.
- The deployment's secret configuration, especially the existing `APP_KEY`, kept in an approved secret manager or encrypted offline vault. Laravel-encrypted payroll identifiers and other encrypted application data may become unreadable after an accidental key replacement. Do not generate a new `APP_KEY` during recovery.

The example environment defaults to SQLite for a fresh local install. Use the actual database engine, host, port, database name, and user for the environment being backed up. The commands below target MySQL 8.4 client tools, not MariaDB.

## MySQL backup — PowerShell

1. Schedule a maintenance window. Stop the scheduler and queue workers through their process manager and wait for in-flight work to finish.
2. Prevent deployments and schema migrations while the snapshot is created. `--single-transaction` provides a consistent snapshot for InnoDB tables; concurrent DDL is still unsafe, and non-transactional tables do not receive the same consistency guarantee.
3. Run this from an elevated/appropriately permissioned PowerShell session. It prompts for the database name, host, port, user, and the MySQL password. The password is not embedded in the command or saved in shell history.

```powershell
$ErrorActionPreference = 'Stop'

$DbName = Read-Host 'Enter DB_DATABASE for the target environment'
$DbUser = Read-Host 'Enter DB_USERNAME for the target environment'
$DbHost = Read-Host 'Enter DB_HOST (blank uses 127.0.0.1)'
$DbPortText = Read-Host 'Enter DB_PORT (blank uses 3306)'

if ($DbName -notmatch '^[A-Za-z0-9_]+$') {
    throw 'Database name contains unsupported characters.'
}
if ($DbUser -notmatch '^[A-Za-z0-9_]+$') {
    throw 'Database username contains unsupported characters.'
}
if ([string]::IsNullOrWhiteSpace($DbHost)) {
    $DbHost = '127.0.0.1'
}
if ($DbHost -notmatch '^[A-Za-z0-9.-]+$') {
    throw 'DB_HOST contains unsupported characters.'
}

$DbPort = 3306
if (-not [string]::IsNullOrWhiteSpace($DbPortText)) {
    if (-not [int]::TryParse($DbPortText, [ref]$DbPort) -or $DbPort -lt 1 -or $DbPort -gt 65535) {
        throw 'DB_PORT must be between 1 and 65535.'
    }
}

$MysqlDump = (Get-Command mysqldump -ErrorAction Stop).Source
$BackupRoot = Join-Path $env:SystemDrive 'LenyaBackups'
New-Item -ItemType Directory -Force -Path $BackupRoot | Out-Null

$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$BackupFile = Join-Path $BackupRoot "lenya-$Stamp.sql"

& $MysqlDump --single-transaction --quick --routines --triggers --events --hex-blob --set-gtid-purged=OFF --default-character-set=utf8mb4 "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--result-file=$BackupFile" $DbName
if ($LASTEXITCODE -ne 0) {
    throw "mysqldump failed with exit code $LASTEXITCODE."
}
if (-not (Test-Path -LiteralPath $BackupFile -PathType Leaf)) {
    throw 'Backup file was not created.'
}
if ((Get-Item -LiteralPath $BackupFile).Length -eq 0) {
    throw 'Backup file is empty.'
}

$Hash = (Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile).Hash
Write-Host "Backup created: $BackupFile"
Write-Host "SHA-256: $Hash"
```

The MySQL client requests the password interactively. Do not append a plaintext password to the command. Transfer the resulting dump to encrypted, access-controlled storage and keep the SHA-256 checksum with the backup manifest. Back up uploaded files separately while preserving directory structure and access controls. Verify the copied backup is readable before resuming the application.

## Isolated restore rehearsal — PowerShell

Use a fresh disposable database. This script generates a database name with the `lenya_restore_` prefix and never accepts a live database name as the restore target.

```powershell
$ErrorActionPreference = 'Stop'

$DbUser = Read-Host 'Enter a MySQL user permitted to create a disposable database'
$DbHost = Read-Host 'Enter DB_HOST (blank uses 127.0.0.1)'
$DbPortText = Read-Host 'Enter DB_PORT (blank uses 3306)'
$BackupFileInput = Read-Host 'Enter the full path to the verified SQL backup'
$ExpectedHash = (Read-Host 'Paste the expected SHA-256 checksum').Trim().ToUpperInvariant()

if ($DbUser -notmatch '^[A-Za-z0-9_]+$') {
    throw 'Database username contains unsupported characters.'
}
if ([string]::IsNullOrWhiteSpace($DbHost)) {
    $DbHost = '127.0.0.1'
}
if ($DbHost -notmatch '^[A-Za-z0-9.-]+$') {
    throw 'DB_HOST contains unsupported characters.'
}

$DbPort = 3306
if (-not [string]::IsNullOrWhiteSpace($DbPortText)) {
    if (-not [int]::TryParse($DbPortText, [ref]$DbPort) -or $DbPort -lt 1 -or $DbPort -gt 65535) {
        throw 'DB_PORT must be between 1 and 65535.'
    }
}

if (-not (Test-Path -LiteralPath $BackupFileInput -PathType Leaf)) {
    throw 'Backup file was not found.'
}
$BackupFile = (Resolve-Path -LiteralPath $BackupFileInput).Path
$ActualHash = (Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile).Hash
if ($ActualHash -ne $ExpectedHash) {
    throw 'Backup checksum does not match.'
}

$Mysql = (Get-Command mysql -ErrorAction Stop).Source
$RestoreDb = 'lenya_restore_' + (Get-Date -Format 'yyyyMMddHHmmss')
if ($RestoreDb -notmatch '^lenya_restore_[0-9]{14}$') {
    throw 'Generated restore database name failed validation.'
}

$CreateDatabaseSql = 'CREATE DATABASE ' + $RestoreDb + ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--execute=$CreateDatabaseSql"
if ($LASTEXITCODE -ne 0) {
    throw "Could not create disposable restore database (exit $LASTEXITCODE)."
}

# Stream the original verified backup directly from its encrypted,
# access-controlled location. Do not create another plaintext dump copy.
$MysqlSourcePath = $BackupFile.Replace('\\', '/')
if ($MysqlSourcePath -match '\\s') {
    throw 'The verified backup path must not contain whitespace for the MySQL source command. Use an encrypted storage location with a whitespace-free path; do not make a plaintext working copy.'
}

Write-Host "Starting MySQL interactive client for disposable database $RestoreDb."
Write-Host "At the mysql> prompt, run: source $MysqlSourcePath"
Write-Host 'After the import completes, run: quit'
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb"
if ($LASTEXITCODE -ne 0) {
    throw "Restore client exited with code $LASTEXITCODE. Keep the disposable database for investigation."
}

& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TABLES"
if ($LASTEXITCODE -ne 0) {
    throw 'Could not inspect restored tables.'
}
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb" --execute="SELECT COUNT(*) AS migration_rows FROM migrations"
if ($LASTEXITCODE -ne 0) {
    throw 'Could not inspect restored migration history.'
}
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TRIGGERS"
if ($LASTEXITCODE -ne 0) {
    throw 'Could not inspect restored triggers.'
}

Write-Host "Restore rehearsal is isolated in $RestoreDb. Do not point the live application at it."
```

The interactive `source` command reads the original verified backup directly without loading the dump into PowerShell memory or creating a second plaintext copy. Keep the original file in encrypted, access-controlled storage throughout the rehearsal; the restore procedure does not copy, move, rewrite, or delete it. The path is required to contain no whitespace because the MySQL client command is issued interactively without shell interpolation. Confirm that the MySQL prompt is connected to the generated `lenya_restore_...` database before running it.

After this SQL-level rehearsal, verify representative Tenant/Workspace rows, foreign-key constraints, expected payroll/cheque tables, trigger definitions, and uploaded-file checksums against the backup manifest. Do not run `migrate`, application writes, queue workers, or production integrations against the restored copy until its purpose and environment are explicitly set. Record the backup checksum, source commit, database engine/version, restore database name, date, operator, and discrepancies.

Keep the disposable database until the rehearsal report has been saved. Remove it only after positively confirming its name starts with `lenya_restore_`; never use a database name copied from a production connection for cleanup.

## Live recovery procedure

Live recovery is an owner-approved operational action, not an automatic retry:

1. Declare the incident and record the recovery point, current application commit, and database identity.
2. Stop web writes, scheduler execution, and queue workers. Preserve current logs and, where feasible, take a separate snapshot of the damaged state before changing it.
3. Confirm the selected backup checksum, timestamp, source commit, matching file archive, and access to the exact original `APP_KEY` and secret configuration.
4. Restore the database and uploaded files as one coordinated recovery point. Do not overwrite the source backup.
5. Verify migrations, critical foreign keys/triggers, Tenant and Workspace boundaries, storage permissions, and application configuration before re-opening traffic.
6. Keep queue workers stopped while examining queued/failed work. Resume only after checking job idempotency, external provider state, and whether an operation may already have completed outside the database.
7. Bring the scheduler and workers back online, then monitor application, queue, and integration logs. Record the actual recovery point and any accepted data loss.

Do not replay outbound SMS, webhook, or payment activity blindly after restoring a database: remote systems may already have processed the original request. Use the corresponding provider/event idempotency and reconciliation flow.

## Retention and deletion boundaries

No application-level database backup scheduler or backup-retention policy is currently implemented in this workstream. Data-export pruning commands are not database backups and must not be treated as such.

The owner must approve retention periods and locations by data category, including payroll/personnel records, tax snapshots, financial ledgers, cheque records, uploaded documents, audit events, and encrypted backups. Apply applicable legal/accounting retention requirements before configuring expiry. Until that policy is approved, do not introduce automated deletion or guess a daily/weekly/monthly retention schedule.

Backup storage must be encrypted, access-limited, monitored for successful completion, and separated from the application host. Record access and deletion events. Keep recovery credentials separate from backup files.

## Current evidence and outstanding acceptance

### Automated isolated CI rehearsal

- Workflow: `.github/workflows/backup-restore-rehearsal.yml`.
- Script: `scripts/ci/mysql-backup-restore-smoke.sh`.
- Verified branch commit: `151b59e733078fe984f965c9ab8df513fcba85a6`.
- GitHub Actions run `47786644757`: **SUCCESS**, MySQL `8.4.13`.
- The workflow creates two separate, disposable CI databases. It generates a logical dump with `mysqldump --single-transaction --routines --triggers --events`, restores it into the second database, and validates:
  - Two fixture rows and exact `DECIMAL(20,4)` values.
  - Trigger-created audit rows and subsequent trigger execution after restore.
  - Foreign-key metadata and rejection of an invalid parent reference.
  - Stored-procedure execution and scheduled-event metadata.
- The dump is temporary to the CI runner and removed when the job exits. The MySQL service container and both disposable databases are destroyed with the job.
- This test uses synthetic fixtures. It does **not** prove recovery of a real Lenya database, uploaded files, application secrets, or a production backup, and it is not an owner-host rehearsal.

### Remaining owner/deployment acceptance

- Repository review found no dedicated application database-backup command, production backup scheduler, or approved retention policy.
- The PowerShell operator procedures above have **not** been run against the owner's WAMP installation or a production database.
- The required owner-host rehearsal must create and restore into a newly named disposable database only. Do not use the live Lenya database as the restore target.
- No destructive restore has been performed against user or production data.
- Production backup storage, encryption, off-site replication, retention periods, recovery objectives (RPO/RTO), process supervision, monitoring, and owner approval remain deployment decisions.
