#!/usr/bin/env bash
set -Eeuo pipefail

# This rehearsal uses only the disposable MySQL 8.4 service container created
# by GitHub Actions. It never reads application credentials or a user database.
RUN_ID="${GITHUB_RUN_ID:-0}"
if [[ ! "$RUN_ID" =~ ^[0-9]+$ ]]; then
    echo "Invalid CI run identifier." >&2
    exit 1
fi

SOURCE_DB="lenya_backup_source_ci_${RUN_ID}"
RESTORE_DB="lenya_restore_ci_${RUN_ID}"
if [[ ! "$SOURCE_DB" =~ ^lenya_backup_source_ci_[0-9]+$ || ! "$RESTORE_DB" =~ ^lenya_restore_ci_[0-9]+$ ]]; then
    echo "Disposable database name validation failed." >&2
    exit 1
fi

MYSQL_CONTAINER="$(docker ps --format '{{.ID}} {{.Image}}' | awk '$2 == "mysql:8.4" { print $1; exit }')"
if [[ -z "$MYSQL_CONTAINER" ]]; then
    echo "The isolated mysql:8.4 service container was not found." >&2
    exit 1
fi

mysql_exec() {
    docker exec -e MYSQL_PWD=root "$MYSQL_CONTAINER" mysql \
        --protocol=TCP --host=127.0.0.1 --user=root "$@"
}

dump_exec() {
    docker exec -e MYSQL_PWD=root "$MYSQL_CONTAINER" mysqldump \
        --protocol=TCP --host=127.0.0.1 --user=root "$@"
}

BACKUP_FILE="$(mktemp)"
trap 'rm -f "$BACKUP_FILE"' EXIT

echo "Creating isolated source and restore databases."
mysql_exec --execute="CREATE DATABASE \`$SOURCE_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql_exec --execute="CREATE DATABASE \`$RESTORE_DB\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

echo "Creating fixture tables in the source database."
mysql_exec --database="$SOURCE_DB" --execute='CREATE TABLE backup_probe_parent (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    label VARCHAR(80) NOT NULL
) ENGINE=InnoDB'

mysql_exec --database="$SOURCE_DB" --execute='CREATE TABLE backup_probe (
    id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    parent_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(80) NOT NULL,
    amount DECIMAL(20,4) NOT NULL,
    CONSTRAINT backup_probe_parent_fk
        FOREIGN KEY (parent_id) REFERENCES backup_probe_parent (id)
        ON DELETE RESTRICT
) ENGINE=InnoDB'

mysql_exec --database="$SOURCE_DB" --execute='CREATE TABLE backup_probe_audit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    probe_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB'

mysql_exec --database="$SOURCE_DB" --execute='CREATE TABLE backup_probe_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    note VARCHAR(80) NOT NULL
) ENGINE=InnoDB'

SOURCE_TABLES="$(mysql_exec --database="$SOURCE_DB" --batch --skip-column-names --execute="SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '$SOURCE_DB' AND TABLE_NAME IN ('backup_probe_parent', 'backup_probe', 'backup_probe_audit', 'backup_probe_events')")"
if [[ "$SOURCE_TABLES" != "4" ]]; then
    echo "Expected fixture tables were not created in the disposable source database." >&2
    mysql_exec --database="$SOURCE_DB" --execute='SHOW TABLES'
    exit 1
fi

echo "Creating stored routine, trigger and event."
mysql_exec --database="$SOURCE_DB" --execute='CREATE TRIGGER backup_probe_after_insert
AFTER INSERT ON backup_probe
FOR EACH ROW
INSERT INTO backup_probe_audit (probe_id) VALUES (NEW.id)'

mysql_exec --database="$SOURCE_DB" --execute='CREATE PROCEDURE backup_probe_count()
SELECT COUNT(*) AS total FROM backup_probe'

mysql_exec --database="$SOURCE_DB" --execute="CREATE EVENT backup_probe_future_event
ON SCHEDULE AT CURRENT_TIMESTAMP + INTERVAL 1 DAY
DO INSERT INTO backup_probe_events (note) VALUES ('scheduled-backup-probe')"

echo "Seeding fixture rows."
mysql_exec --database="$SOURCE_DB" --execute="INSERT INTO backup_probe_parent (id, label) VALUES (1, 'parent-one')"
mysql_exec --database="$SOURCE_DB" --execute="INSERT INTO backup_probe (id, parent_id, label, amount)
VALUES (1, 1, 'first-row', 125.5000), (2, 1, 'second-row', 987.1250)"

SOURCE_COUNT="$(mysql_exec --database="$SOURCE_DB" --batch --skip-column-names --execute='SELECT COUNT(*) FROM backup_probe')"
SOURCE_AUDIT_COUNT="$(mysql_exec --database="$SOURCE_DB" --batch --skip-column-names --execute='SELECT COUNT(*) FROM backup_probe_audit')"
if [[ "$SOURCE_COUNT" != "2" || "$SOURCE_AUDIT_COUNT" != "2" ]]; then
    echo "Disposable source database did not contain the expected fixture rows." >&2
    exit 1
fi

MYSQL_VERSION="$(mysql_exec --batch --skip-column-names --execute='SELECT VERSION()')"
echo "MySQL server version: $MYSQL_VERSION"

echo "Creating a consistent logical backup with schema objects."
BACKUP_STARTED_MS="$(date +%s%3N)"
dump_exec --single-transaction --quick --routines --triggers --events \
    --hex-blob --no-tablespaces --set-gtid-purged=OFF "$SOURCE_DB" > "$BACKUP_FILE"
BACKUP_FINISHED_MS="$(date +%s%3N)"
BACKUP_DURATION_MS=$((BACKUP_FINISHED_MS - BACKUP_STARTED_MS))
if [[ ! -s "$BACKUP_FILE" ]]; then
    echo "Backup file is missing or empty." >&2
    exit 1
fi

BACKUP_HASH="$(sha256sum "$BACKUP_FILE" | awk '{ print $1 }')"
BACKUP_BYTES="$(wc -c < "$BACKUP_FILE" | tr -d '[:space:]')"
echo "Backup SHA-256: $BACKUP_HASH"
echo "Backup size (bytes): $BACKUP_BYTES"
echo "Backup duration (milliseconds): $BACKUP_DURATION_MS"

echo "Restoring the dump into a different disposable database."
RESTORE_STARTED_MS="$(date +%s%3N)"
docker exec -i -e MYSQL_PWD=root "$MYSQL_CONTAINER" mysql \
    --protocol=TCP --host=127.0.0.1 --user=root "$RESTORE_DB" < "$BACKUP_FILE"
RESTORE_FINISHED_MS="$(date +%s%3N)"
RESTORE_DURATION_MS=$((RESTORE_FINISHED_MS - RESTORE_STARTED_MS))
echo "Restore duration (milliseconds): $RESTORE_DURATION_MS"

RESTORED_COUNT="$(mysql_exec --database="$RESTORE_DB" --batch --skip-column-names --execute='SELECT COUNT(*) FROM backup_probe')"
RESTORED_AUDIT_COUNT="$(mysql_exec --database="$RESTORE_DB" --batch --skip-column-names --execute='SELECT COUNT(*) FROM backup_probe_audit')"
RESTORED_ROWS="$(mysql_exec --database="$RESTORE_DB" --batch --skip-column-names --execute="SELECT GROUP_CONCAT(CONCAT(id, ':', label, ':', CAST(amount AS CHAR)) ORDER BY id SEPARATOR '|') FROM backup_probe")"
EXPECTED_ROWS="1:first-row:125.5000|2:second-row:987.1250"

if [[ "$RESTORED_COUNT" != "2" || "$RESTORED_AUDIT_COUNT" != "2" || "$RESTORED_ROWS" != "$EXPECTED_ROWS" ]]; then
    echo "Restored rows or exact DECIMAL values do not match the source fixture." >&2
    exit 1
fi

RESTORED_PROCEDURE_COUNT="$(mysql_exec --database="$RESTORE_DB" --batch --skip-column-names --execute='CALL backup_probe_count()')"
RESTORED_TRIGGER_COUNT="$(mysql_exec --batch --skip-column-names --execute="SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = '$RESTORE_DB' AND TRIGGER_NAME = 'backup_probe_after_insert'")"
RESTORED_EVENT_COUNT="$(mysql_exec --batch --skip-column-names --execute="SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA = '$RESTORE_DB' AND EVENT_NAME = 'backup_probe_future_event'")"
RESTORED_FK_COUNT="$(mysql_exec --batch --skip-column-names --execute="SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = '$RESTORE_DB' AND TABLE_NAME = 'backup_probe' AND CONSTRAINT_NAME = 'backup_probe_parent_fk'")"

if [[ "$RESTORED_PROCEDURE_COUNT" != "2" || "$RESTORED_TRIGGER_COUNT" != "1" || "$RESTORED_EVENT_COUNT" != "1" || "$RESTORED_FK_COUNT" != "1" ]]; then
    echo "A stored routine, trigger, event, or foreign key was not restored." >&2
    exit 1
fi

echo "Checking that the restored trigger executes and the restored foreign key is enforced."
mysql_exec --database="$RESTORE_DB" --execute="INSERT INTO backup_probe (id, parent_id, label, amount) VALUES (3, 1, 'restored-trigger-check', 1.0000)"
FINAL_AUDIT_COUNT="$(mysql_exec --database="$RESTORE_DB" --batch --skip-column-names --execute='SELECT COUNT(*) FROM backup_probe_audit')"
if [[ "$FINAL_AUDIT_COUNT" != "3" ]]; then
    echo "Restored trigger did not execute as expected." >&2
    exit 1
fi

if mysql_exec --database="$RESTORE_DB" --execute="INSERT INTO backup_probe (id, parent_id, label, amount) VALUES (4, 999, 'invalid-parent', 1.0000)" >/dev/null 2>&1; then
    echo "Restored foreign key unexpectedly accepted an invalid parent." >&2
    exit 1
fi

echo "PASS: MySQL 8.4 backup/restore rehearsal completed using two disposable databases."
echo "Validated: rows, exact DECIMAL values, foreign keys, stored procedure, trigger execution, and scheduled event metadata."

if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    {
        echo "### Isolated MySQL 8.4 backup/restore rehearsal"
        echo
        echo "| Metric | Result |"
        echo "|---|---:|"
        echo "| CI run ID | $RUN_ID |"
        echo "| MySQL version | $MYSQL_VERSION |"
        echo "| Backup SHA-256 | `$BACKUP_HASH` |"
        echo "| Backup size | $BACKUP_BYTES bytes |"
        echo "| Backup duration | $BACKUP_DURATION_MS ms |"
        echo "| Restore duration | $RESTORE_DURATION_MS ms |"
        echo "| Source probe rows | $SOURCE_COUNT |"
        echo "| Restored probe rows | $RESTORED_COUNT |"
        echo "| Restored audit rows | $RESTORED_AUDIT_COUNT |"
        echo "| Schema objects | 1 FK, 1 procedure, 1 trigger, 1 event |"
        echo
        echo "Scope: disposable fixture databases in this CI service only. This is not a production backup or RPO/RTO guarantee."
    } >> "$GITHUB_STEP_SUMMARY"
fi
