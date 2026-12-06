# Database Backup, Restore and Retention Runbook

## Purpose and safety boundary

This runbook describes a manual **MySQL 8.4** backup and an isolated restore rehearsal for Lenya. It is an operational procedure, not evidence that a backup or restore has already been performed.

**Never rehearse a restore against a production database.** Use a newly created disposable database with a clearly distinct name. Do not put database dumps, uploaded customer files, `.env`, `APP_KEY`, certificates, tokens or production data in Git, a public artifact, or an unencrypted shared folder.

## What must be protected

A recoverable application state may require all of the following from the same recovery point:

- The application database, including schema, rows, foreign keys, indexes, triggers and any routines/events used by the deployment.
- User-uploaded and generated files under the configured private storage locations (at minimum review `storage/app` and any local public upload directory such as `public/storage`).
- The exact deployed release or source commit and dependency lockfiles.
- The deployment's secret configuration, especially the existing `APP_KEY`, stored in an approved secret manager or encrypted offline vault. Laravel-encrypted payroll identifiers, tax-profile identifiers and Tax Outbox payloads cannot be decrypted after an accidental key replacement. Do not rotate `APP_KEY` as part of a restore.

The example environment defaults to SQLite for a fresh local install, while the application's production database connection is deployment-configured. Use the actual `DB_CONNECTION`, `DB_DATABASE`, host and user for the environment being backed up. The PowerShell commands below target MySQL 8.4 clients (as used by the WAMP environment). Do not assume the same client options are accepted by MariaDB.

## MySQL backup — PowerShell

1. Put the application into maintenance mode and stop the scheduler and queue workers through their process manager. Wait for in-flight jobs to finish. This prevents new writes or background activity while capturing the database and storage files.
2. Prevent deployments and schema migrations during the snapshot. `--single-transaction` provides a consistent snapshot for InnoDB tables; it does not make concurrent DDL safe and does not provide the same consistency guarantee for non-transactional tables.
3. Run this from the application's PowerShell session. It prompts for the database name and user and prompts securely for the MySQL password. The dump contains table data/schema only (not a `CREATE DATABASE` statement), allowing a later rehearsal into a separate database.

```powershell
$ErrorActionPreference = 'Stop'

$DbName = Read-Host 'Enter DB_DATABASE for the target environment'
$DbUser = Read-Host 'Enter DB_USERNAME for the target environment'
$DbHost = Read-Host 'Enter DB_HOST (blank uses 127.0.0.1)'
$DbPortText = Read-Host 'Enter DB_PORT (blank uses 3306)'
if ($DbName -notmatch '^[A-Za-z0-9_]+ = (Get-Command mysqldump -ErrorAction Stop).Source
$BackupRoot = Join-Path $env:SystemDrive 'LenyaBackups'
New-Item -ItemType Directory -Force -Path $BackupRoot | Out-Null
$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$BackupFile = Join-Path $BackupRoot "lenya-$Stamp.sql"

& $MysqlDump --single-transaction --quick --routines --triggers --events --hex-blob --set-gtid-purged=OFF --default-character-set=utf8mb4 "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password $DbName "--result-file=$BackupFile"
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed with exit code $LASTEXITCODE" }
if (-not (Test-Path -LiteralPath $BackupFile) -or (Get-Item -LiteralPath $BackupFile).Length -eq 0) { throw 'Backup file is missing or empty.' }

Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile
Write-Host "Backup created: $BackupFile"
```

The MySQL client password is requested interactively; never append a plaintext password to the command. Move the dump to encrypted, access-controlled storage and retain the SHA-256 checksum beside it. Back up uploaded files separately, preserving their directory structure and access controls. Verify the backup copy is readable before resuming the application.

## Isolated restore rehearsal — PowerShell

Use a **fresh disposable database**. The restore name below is unique and must never be replaced with the live database name.

```powershell
$ErrorActionPreference = 'Stop'

$DbUser = Read-Host 'Enter a MySQL user permitted to create a disposable database'
$DbHost = Read-Host 'Enter DB_HOST (blank uses 127.0.0.1)'
$DbPortText = Read-Host 'Enter DB_PORT (blank uses 3306)'
$BackupFile = Read-Host 'Enter the full path to the verified SQL backup'
if ($DbUser -notmatch '^[A-Za-z0-9_]+$') { throw 'Database username contains unsupported characters.' }
if (-not (Test-Path -LiteralPath $BackupFile -PathType Leaf)) { throw 'Backup file was not found.' }
$ExpectedHash = (Read-Host 'Paste the expected SHA-256 checksum').Trim().ToUpperInvariant()
if ((Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile).Hash -ne $ExpectedHash) { throw 'Backup checksum does not match.' }
if ([string]::IsNullOrWhiteSpace($DbHost)) { $DbHost = '127.0.0.1' }
if ($DbHost -notmatch '^[A-Za-z0-9.-]+$') { throw 'DB_HOST contains unsupported characters.' }
$DbPort = 3306
if (-not [string]::IsNullOrWhiteSpace($DbPortText)) {
    if (-not [int]::TryParse($DbPortText, [ref]$DbPort) -or $DbPort -lt 1 -or $DbPort -gt 65535) { throw 'DB_PORT must be between 1 and 65535.' }
}

$RestoreDb = 'lenya_restore_' + (Get-Date -Format 'yyyyMMddHHmmss')
$Mysql = (Get-Command mysql -ErrorAction Stop).Source
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--execute=CREATE DATABASE $RestoreDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { throw "Could not create disposable restore database (exit $LASTEXITCODE)." }

$RestoreRoot = Join-Path $env:SystemDrive 'LenyaRestore'
New-Item -ItemType Directory -Force -Path $RestoreRoot | Out-Null
$RestoreFile = Join-Path $RestoreRoot 'restore.sql'
Copy-Item -LiteralPath $BackupFile -Destination $RestoreFile -Force
$MysqlSourcePath = $RestoreFile.Replace('\', '/')
Write-Host "Starting interactive MySQL client for disposable database $RestoreDb."
Write-Host "At the mysql> prompt, run: source $MysqlSourcePath"
Write-Host "After the import completes, run: quit"
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb"
if ($LASTEXITCODE -ne 0) { throw "Restore client exited with code $LASTEXITCODE. Keep the disposable database for investigation." }

& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TABLES"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored tables.' }
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb" --execute="SELECT COUNT(*) AS migration_rows FROM migrations"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored migration history.' }
& $Mysql "--host=$DbHost" "--port=$DbPort" "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TRIGGERS"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored triggers.' }

Write-Host "Restore rehearsal is isolated in $RestoreDb. Do not point the live application at it."
```

After this SQL-level rehearsal, verify representative Tenant/Workspace rows, foreign-key constraints, expected payroll/tax/cheque tables, trigger definitions and file checksums against the backup manifest. Do not run `migrate`, application writes, queue workers or production integrations against the restored copy until its purpose and environment are explicitly set. Record the backup checksum, source commit, database engine/version, restore database name, date, operator and any discrepancies.

The disposable database may be removed only after the rehearsal report has been saved and the database name has been positively confirmed to start with `lenya_restore_`. Never use a variable copied from a production connection for cleanup.

## Recovery of a live environment

A live recovery is an owner-approved operational action, not an automatic retry:

1. Declare the incident and record the recovery point, current application commit and database identity.
2. Stop web writes, scheduler execution and queue workers. Preserve current logs and take a separate snapshot of the damaged state before changing it, where feasible.
3. Confirm the selected backup checksum, timestamp, source commit and matching file archive. Confirm access to the exact original `APP_KEY` and secret configuration.
4. Restore the database and uploaded files as one coordinated recovery point. Do not overwrite the source backup.
5. Verify migrations, critical foreign keys/triggers, Tenant and Workspace boundaries, storage permissions and application configuration before re-opening traffic.
6. Keep queue workers stopped while examining queued/failed work. Resume only after checking job idempotency, external provider state and whether any operation may already have completed outside the database.
7. Bring the scheduler and workers back online, then monitor application, queue and integration logs. Record the actual recovery point and any accepted data loss.

Do not replay outbound SMS, webhook or payment activity blindly after restoring a database: remote systems may already have processed the original request. Use the corresponding provider/event idempotency and reconciliation flow.

## Retention and deletion boundaries

No application-level database backup scheduler or backup-retention policy was found in the reviewed branch. The existing data-export pruning commands are not database backups and must not be treated as such.

The owner must approve retention periods and locations by data category, including payroll/personnel records, tax invoice snapshots, financial ledgers, cheque records, uploaded documents, audit events and encrypted backups. Apply applicable legal/accounting retention requirements before configuring expiry. Until that policy is approved, do not introduce automated deletion or guess a daily/weekly/monthly retention schedule.

Backup storage must be encrypted, access-limited, monitored for successful completion and separated from the application host. Record access and deletion events. Keep recovery credentials separate from the backup files.

## Current evidence and outstanding acceptance

- Repository review found no dedicated database backup/restore command, backup scheduler or retention policy.
- The manual MySQL commands above are a proposed operator procedure; they have **not** been run against the owner's WAMP installation or a production database.
- No destructive restore has been performed. The required restore rehearsal must use a disposable database only.
- Production backup storage, encryption, off-site replication, retention periods, recovery objectives (RPO/RTO) and owner approval remain deployment decisions.
) { throw 'Database name contains unsupported characters.' }
if ($DbUser -notmatch '^[A-Za-z0-9_]+ = (Get-Command mysqldump -ErrorAction Stop).Source
$BackupRoot = Join-Path $env:SystemDrive 'LenyaBackups'
New-Item -ItemType Directory -Force -Path $BackupRoot | Out-Null
$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$BackupFile = Join-Path $BackupRoot "lenya-$Stamp.sql"

& $MysqlDump --single-transaction --quick --routines --triggers --events --hex-blob --set-gtid-purged=OFF --default-character-set=utf8mb4 "--user=$DbUser" --password $DbName "--result-file=$BackupFile"
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed with exit code $LASTEXITCODE" }
if (-not (Test-Path -LiteralPath $BackupFile) -or (Get-Item -LiteralPath $BackupFile).Length -eq 0) { throw 'Backup file is missing or empty.' }

Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile
Write-Host "Backup created: $BackupFile"
```

The MySQL client password is requested interactively; never append a plaintext password to the command. Move the dump to encrypted, access-controlled storage and retain the SHA-256 checksum beside it. Back up uploaded files separately, preserving their directory structure and access controls. Verify the backup copy is readable before resuming the application.

## Isolated restore rehearsal — PowerShell

Use a **fresh disposable database**. The restore name below is unique and must never be replaced with the live database name.

```powershell
$ErrorActionPreference = 'Stop'

$DbUser = Read-Host 'Enter a MySQL user permitted to create a disposable database'
$BackupFile = Read-Host 'Enter the full path to the verified SQL backup'
if (-not (Test-Path -LiteralPath $BackupFile -PathType Leaf)) { throw 'Backup file was not found.' }
if ((Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile).Hash -ne (Read-Host 'Paste the expected SHA-256 checksum').Trim().ToUpperInvariant()) { throw 'Backup checksum does not match.' }

$RestoreDb = 'lenya_restore_' + (Get-Date -Format 'yyyyMMddHHmmss')
$Mysql = (Get-Command mysql -ErrorAction Stop).Source
& $Mysql "--user=$DbUser" --password "--execute=CREATE DATABASE $RestoreDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { throw "Could not create disposable restore database (exit $LASTEXITCODE)." }

$SourcePath = $BackupFile.Replace('\', '/')
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" "--execute=source $SourcePath"
if ($LASTEXITCODE -ne 0) { throw "Restore failed with exit code $LASTEXITCODE. Keep the disposable database for investigation." }

& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TABLES"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored tables.' }
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SELECT COUNT(*) AS migration_rows FROM migrations"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored migration history.' }
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TRIGGERS"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored triggers.' }

Write-Host "Restore rehearsal is isolated in $RestoreDb. Do not point the live application at it."
```

After this SQL-level rehearsal, verify representative Tenant/Workspace rows, foreign-key constraints, expected payroll/tax/cheque tables, trigger definitions and file checksums against the backup manifest. Do not run `migrate`, application writes, queue workers or production integrations against the restored copy until its purpose and environment are explicitly set. Record the backup checksum, source commit, database engine/version, restore database name, date, operator and any discrepancies.

The disposable database may be removed only after the rehearsal report has been saved and the database name has been positively confirmed to start with `lenya_restore_`. Never use a variable copied from a production connection for cleanup.

## Recovery of a live environment

A live recovery is an owner-approved operational action, not an automatic retry:

1. Declare the incident and record the recovery point, current application commit and database identity.
2. Stop web writes, scheduler execution and queue workers. Preserve current logs and take a separate snapshot of the damaged state before changing it, where feasible.
3. Confirm the selected backup checksum, timestamp, source commit and matching file archive. Confirm access to the exact original `APP_KEY` and secret configuration.
4. Restore the database and uploaded files as one coordinated recovery point. Do not overwrite the source backup.
5. Verify migrations, critical foreign keys/triggers, Tenant and Workspace boundaries, storage permissions and application configuration before re-opening traffic.
6. Keep queue workers stopped while examining queued/failed work. Resume only after checking job idempotency, external provider state and whether any operation may already have completed outside the database.
7. Bring the scheduler and workers back online, then monitor application, queue and integration logs. Record the actual recovery point and any accepted data loss.

Do not replay outbound SMS, webhook or payment activity blindly after restoring a database: remote systems may already have processed the original request. Use the corresponding provider/event idempotency and reconciliation flow.

## Retention and deletion boundaries

No application-level database backup scheduler or backup-retention policy was found in the reviewed branch. The existing data-export pruning commands are not database backups and must not be treated as such.

The owner must approve retention periods and locations by data category, including payroll/personnel records, tax invoice snapshots, financial ledgers, cheque records, uploaded documents, audit events and encrypted backups. Apply applicable legal/accounting retention requirements before configuring expiry. Until that policy is approved, do not introduce automated deletion or guess a daily/weekly/monthly retention schedule.

Backup storage must be encrypted, access-limited, monitored for successful completion and separated from the application host. Record access and deletion events. Keep recovery credentials separate from the backup files.

## Current evidence and outstanding acceptance

- Repository review found no dedicated database backup/restore command, backup scheduler or retention policy.
- The manual MySQL commands above are a proposed operator procedure; they have **not** been run against the owner's WAMP installation or a production database.
- No destructive restore has been performed. The required restore rehearsal must use a disposable database only.
- Production backup storage, encryption, off-site replication, retention periods, recovery objectives (RPO/RTO) and owner approval remain deployment decisions.
) { throw 'Database username contains unsupported characters.' }
if ([string]::IsNullOrWhiteSpace($DbHost)) { $DbHost = '127.0.0.1' }
if ($DbHost -notmatch '^[A-Za-z0-9.-]+ = (Get-Command mysqldump -ErrorAction Stop).Source
$BackupRoot = Join-Path $env:SystemDrive 'LenyaBackups'
New-Item -ItemType Directory -Force -Path $BackupRoot | Out-Null
$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$BackupFile = Join-Path $BackupRoot "lenya-$Stamp.sql"

& $MysqlDump --single-transaction --quick --routines --triggers --events --hex-blob --set-gtid-purged=OFF --default-character-set=utf8mb4 "--user=$DbUser" --password $DbName "--result-file=$BackupFile"
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed with exit code $LASTEXITCODE" }
if (-not (Test-Path -LiteralPath $BackupFile) -or (Get-Item -LiteralPath $BackupFile).Length -eq 0) { throw 'Backup file is missing or empty.' }

Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile
Write-Host "Backup created: $BackupFile"
```

The MySQL client password is requested interactively; never append a plaintext password to the command. Move the dump to encrypted, access-controlled storage and retain the SHA-256 checksum beside it. Back up uploaded files separately, preserving their directory structure and access controls. Verify the backup copy is readable before resuming the application.

## Isolated restore rehearsal — PowerShell

Use a **fresh disposable database**. The restore name below is unique and must never be replaced with the live database name.

```powershell
$ErrorActionPreference = 'Stop'

$DbUser = Read-Host 'Enter a MySQL user permitted to create a disposable database'
$BackupFile = Read-Host 'Enter the full path to the verified SQL backup'
if (-not (Test-Path -LiteralPath $BackupFile -PathType Leaf)) { throw 'Backup file was not found.' }
if ((Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile).Hash -ne (Read-Host 'Paste the expected SHA-256 checksum').Trim().ToUpperInvariant()) { throw 'Backup checksum does not match.' }

$RestoreDb = 'lenya_restore_' + (Get-Date -Format 'yyyyMMddHHmmss')
$Mysql = (Get-Command mysql -ErrorAction Stop).Source
& $Mysql "--user=$DbUser" --password "--execute=CREATE DATABASE $RestoreDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { throw "Could not create disposable restore database (exit $LASTEXITCODE)." }

$SourcePath = $BackupFile.Replace('\', '/')
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" "--execute=source $SourcePath"
if ($LASTEXITCODE -ne 0) { throw "Restore failed with exit code $LASTEXITCODE. Keep the disposable database for investigation." }

& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TABLES"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored tables.' }
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SELECT COUNT(*) AS migration_rows FROM migrations"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored migration history.' }
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TRIGGERS"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored triggers.' }

Write-Host "Restore rehearsal is isolated in $RestoreDb. Do not point the live application at it."
```

After this SQL-level rehearsal, verify representative Tenant/Workspace rows, foreign-key constraints, expected payroll/tax/cheque tables, trigger definitions and file checksums against the backup manifest. Do not run `migrate`, application writes, queue workers or production integrations against the restored copy until its purpose and environment are explicitly set. Record the backup checksum, source commit, database engine/version, restore database name, date, operator and any discrepancies.

The disposable database may be removed only after the rehearsal report has been saved and the database name has been positively confirmed to start with `lenya_restore_`. Never use a variable copied from a production connection for cleanup.

## Recovery of a live environment

A live recovery is an owner-approved operational action, not an automatic retry:

1. Declare the incident and record the recovery point, current application commit and database identity.
2. Stop web writes, scheduler execution and queue workers. Preserve current logs and take a separate snapshot of the damaged state before changing it, where feasible.
3. Confirm the selected backup checksum, timestamp, source commit and matching file archive. Confirm access to the exact original `APP_KEY` and secret configuration.
4. Restore the database and uploaded files as one coordinated recovery point. Do not overwrite the source backup.
5. Verify migrations, critical foreign keys/triggers, Tenant and Workspace boundaries, storage permissions and application configuration before re-opening traffic.
6. Keep queue workers stopped while examining queued/failed work. Resume only after checking job idempotency, external provider state and whether any operation may already have completed outside the database.
7. Bring the scheduler and workers back online, then monitor application, queue and integration logs. Record the actual recovery point and any accepted data loss.

Do not replay outbound SMS, webhook or payment activity blindly after restoring a database: remote systems may already have processed the original request. Use the corresponding provider/event idempotency and reconciliation flow.

## Retention and deletion boundaries

No application-level database backup scheduler or backup-retention policy was found in the reviewed branch. The existing data-export pruning commands are not database backups and must not be treated as such.

The owner must approve retention periods and locations by data category, including payroll/personnel records, tax invoice snapshots, financial ledgers, cheque records, uploaded documents, audit events and encrypted backups. Apply applicable legal/accounting retention requirements before configuring expiry. Until that policy is approved, do not introduce automated deletion or guess a daily/weekly/monthly retention schedule.

Backup storage must be encrypted, access-limited, monitored for successful completion and separated from the application host. Record access and deletion events. Keep recovery credentials separate from the backup files.

## Current evidence and outstanding acceptance

- Repository review found no dedicated database backup/restore command, backup scheduler or retention policy.
- The manual MySQL commands above are a proposed operator procedure; they have **not** been run against the owner's WAMP installation or a production database.
- No destructive restore has been performed. The required restore rehearsal must use a disposable database only.
- Production backup storage, encryption, off-site replication, retention periods, recovery objectives (RPO/RTO) and owner approval remain deployment decisions.
) { throw 'DB_HOST contains unsupported characters.' }
$DbPort = 3306
if (-not [string]::IsNullOrWhiteSpace($DbPortText)) {
    if (-not [int]::TryParse($DbPortText, [ref]$DbPort) -or $DbPort -lt 1 -or $DbPort -gt 65535) { throw 'DB_PORT must be between 1 and 65535.' }
}

$MysqlDump = (Get-Command mysqldump -ErrorAction Stop).Source
$BackupRoot = Join-Path $env:SystemDrive 'LenyaBackups'
New-Item -ItemType Directory -Force -Path $BackupRoot | Out-Null
$Stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$BackupFile = Join-Path $BackupRoot "lenya-$Stamp.sql"

& $MysqlDump --single-transaction --quick --routines --triggers --events --hex-blob --set-gtid-purged=OFF --default-character-set=utf8mb4 "--user=$DbUser" --password $DbName "--result-file=$BackupFile"
if ($LASTEXITCODE -ne 0) { throw "mysqldump failed with exit code $LASTEXITCODE" }
if (-not (Test-Path -LiteralPath $BackupFile) -or (Get-Item -LiteralPath $BackupFile).Length -eq 0) { throw 'Backup file is missing or empty.' }

Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile
Write-Host "Backup created: $BackupFile"
```

The MySQL client password is requested interactively; never append a plaintext password to the command. Move the dump to encrypted, access-controlled storage and retain the SHA-256 checksum beside it. Back up uploaded files separately, preserving their directory structure and access controls. Verify the backup copy is readable before resuming the application.

## Isolated restore rehearsal — PowerShell

Use a **fresh disposable database**. The restore name below is unique and must never be replaced with the live database name.

```powershell
$ErrorActionPreference = 'Stop'

$DbUser = Read-Host 'Enter a MySQL user permitted to create a disposable database'
$BackupFile = Read-Host 'Enter the full path to the verified SQL backup'
if (-not (Test-Path -LiteralPath $BackupFile -PathType Leaf)) { throw 'Backup file was not found.' }
if ((Get-FileHash -Algorithm SHA256 -LiteralPath $BackupFile).Hash -ne (Read-Host 'Paste the expected SHA-256 checksum').Trim().ToUpperInvariant()) { throw 'Backup checksum does not match.' }

$RestoreDb = 'lenya_restore_' + (Get-Date -Format 'yyyyMMddHHmmss')
$Mysql = (Get-Command mysql -ErrorAction Stop).Source
& $Mysql "--user=$DbUser" --password "--execute=CREATE DATABASE $RestoreDb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
if ($LASTEXITCODE -ne 0) { throw "Could not create disposable restore database (exit $LASTEXITCODE)." }

$SourcePath = $BackupFile.Replace('\', '/')
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" "--execute=source $SourcePath"
if ($LASTEXITCODE -ne 0) { throw "Restore failed with exit code $LASTEXITCODE. Keep the disposable database for investigation." }

& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TABLES"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored tables.' }
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SELECT COUNT(*) AS migration_rows FROM migrations"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored migration history.' }
& $Mysql "--user=$DbUser" --password "--database=$RestoreDb" --execute="SHOW TRIGGERS"
if ($LASTEXITCODE -ne 0) { throw 'Could not inspect restored triggers.' }

Write-Host "Restore rehearsal is isolated in $RestoreDb. Do not point the live application at it."
```

After this SQL-level rehearsal, verify representative Tenant/Workspace rows, foreign-key constraints, expected payroll/tax/cheque tables, trigger definitions and file checksums against the backup manifest. Do not run `migrate`, application writes, queue workers or production integrations against the restored copy until its purpose and environment are explicitly set. Record the backup checksum, source commit, database engine/version, restore database name, date, operator and any discrepancies.

The disposable database may be removed only after the rehearsal report has been saved and the database name has been positively confirmed to start with `lenya_restore_`. Never use a variable copied from a production connection for cleanup.

## Recovery of a live environment

A live recovery is an owner-approved operational action, not an automatic retry:

1. Declare the incident and record the recovery point, current application commit and database identity.
2. Stop web writes, scheduler execution and queue workers. Preserve current logs and take a separate snapshot of the damaged state before changing it, where feasible.
3. Confirm the selected backup checksum, timestamp, source commit and matching file archive. Confirm access to the exact original `APP_KEY` and secret configuration.
4. Restore the database and uploaded files as one coordinated recovery point. Do not overwrite the source backup.
5. Verify migrations, critical foreign keys/triggers, Tenant and Workspace boundaries, storage permissions and application configuration before re-opening traffic.
6. Keep queue workers stopped while examining queued/failed work. Resume only after checking job idempotency, external provider state and whether any operation may already have completed outside the database.
7. Bring the scheduler and workers back online, then monitor application, queue and integration logs. Record the actual recovery point and any accepted data loss.

Do not replay outbound SMS, webhook or payment activity blindly after restoring a database: remote systems may already have processed the original request. Use the corresponding provider/event idempotency and reconciliation flow.

## Retention and deletion boundaries

No application-level database backup scheduler or backup-retention policy was found in the reviewed branch. The existing data-export pruning commands are not database backups and must not be treated as such.

The owner must approve retention periods and locations by data category, including payroll/personnel records, tax invoice snapshots, financial ledgers, cheque records, uploaded documents, audit events and encrypted backups. Apply applicable legal/accounting retention requirements before configuring expiry. Until that policy is approved, do not introduce automated deletion or guess a daily/weekly/monthly retention schedule.

Backup storage must be encrypted, access-limited, monitored for successful completion and separated from the application host. Record access and deletion events. Keep recovery credentials separate from the backup files.

## Current evidence and outstanding acceptance

- Repository review found no dedicated database backup/restore command, backup scheduler or retention policy.
- The manual MySQL commands above are a proposed operator procedure; they have **not** been run against the owner's WAMP installation or a production database.
- No destructive restore has been performed. The required restore rehearsal must use a disposable database only.
- Production backup storage, encryption, off-site replication, retention periods, recovery objectives (RPO/RTO) and owner approval remain deployment decisions.
