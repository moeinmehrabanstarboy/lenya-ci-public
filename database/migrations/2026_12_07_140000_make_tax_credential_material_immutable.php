<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CREDENTIAL_UPDATE_TRIGGER = 'tax_credentials_material_no_update';

    private const CREDENTIAL_DELETE_TRIGGER = 'tax_credentials_no_delete';

    private const MEMORY_UPDATE_TRIGGER = 'tax_fiscal_memory_identity_no_update';

    public function up(): void
    {
        $driver = DB::getDriverName();

        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credentials_material_no_update
                BEFORE UPDATE ON tax_credentials
                FOR EACH ROW
                BEGIN
                    IF NOT (OLD.tenant_id <=> NEW.tenant_id)
                        OR NOT (OLD.workspace_id <=> NEW.workspace_id)
                        OR NOT (OLD.tax_fiscal_memory_id <=> NEW.tax_fiscal_memory_id)
                        OR NOT (OLD.version <=> NEW.version)
                        OR NOT (OLD.provider_key <=> NEW.provider_key)
                        OR NOT (OLD.key_reference <=> NEW.key_reference)
                        OR NOT (OLD.certificate_pem <=> NEW.certificate_pem)
                        OR NOT (OLD.certificate_fingerprint <=> NEW.certificate_fingerprint)
                        OR NOT (OLD.certificate_serial <=> NEW.certificate_serial)
                        OR NOT (OLD.certificate_valid_from <=> NEW.certificate_valid_from)
                        OR NOT (OLD.certificate_valid_until <=> NEW.certificate_valid_until)
                        OR NOT (OLD.created_by <=> NEW.created_by)
                    THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax credential key material and identity are immutable';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credentials_no_delete
                BEFORE DELETE ON tax_credentials
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax credential versions cannot be deleted';
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_fiscal_memory_identity_no_update
                BEFORE UPDATE ON tax_fiscal_memories
                FOR EACH ROW
                BEGIN
                    IF NOT (OLD.tenant_id <=> NEW.tenant_id)
                        OR NOT (OLD.workspace_id <=> NEW.workspace_id)
                        OR NOT (OLD.tax_profile_id <=> NEW.tax_profile_id)
                        OR NOT (OLD.fiscal_memory_identifier <=> NEW.fiscal_memory_identifier)
                        OR NOT (OLD.identifier_fingerprint <=> NEW.identifier_fingerprint)
                        OR NOT (OLD.environment <=> NEW.environment)
                        OR NOT (OLD.created_by <=> NEW.created_by)
                    THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Tax fiscal memory identity is immutable';
                    END IF;
                END
            SQL);

            return;
        }

        if ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credentials_material_no_update
                BEFORE UPDATE ON tax_credentials
                FOR EACH ROW
                WHEN OLD.tenant_id IS NOT NEW.tenant_id
                    OR OLD.workspace_id IS NOT NEW.workspace_id
                    OR OLD.tax_fiscal_memory_id IS NOT NEW.tax_fiscal_memory_id
                    OR OLD.version IS NOT NEW.version
                    OR OLD.provider_key IS NOT NEW.provider_key
                    OR OLD.key_reference IS NOT NEW.key_reference
                    OR OLD.certificate_pem IS NOT NEW.certificate_pem
                    OR OLD.certificate_fingerprint IS NOT NEW.certificate_fingerprint
                    OR OLD.certificate_serial IS NOT NEW.certificate_serial
                    OR OLD.certificate_valid_from IS NOT NEW.certificate_valid_from
                    OR OLD.certificate_valid_until IS NOT NEW.certificate_valid_until
                    OR OLD.created_by IS NOT NEW.created_by
                BEGIN
                    SELECT RAISE(ABORT, 'Tax credential key material and identity are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_credentials_no_delete
                BEFORE DELETE ON tax_credentials
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Tax credential versions cannot be deleted');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tax_fiscal_memory_identity_no_update
                BEFORE UPDATE ON tax_fiscal_memories
                FOR EACH ROW
                WHEN OLD.tenant_id IS NOT NEW.tenant_id
                    OR OLD.workspace_id IS NOT NEW.workspace_id
                    OR OLD.tax_profile_id IS NOT NEW.tax_profile_id
                    OR OLD.fiscal_memory_identifier IS NOT NEW.fiscal_memory_identifier
                    OR OLD.identifier_fingerprint IS NOT NEW.identifier_fingerprint
                    OR OLD.environment IS NOT NEW.environment
                    OR OLD.created_by IS NOT NEW.created_by
                BEGIN
                    SELECT RAISE(ABORT, 'Tax fiscal memory identity is immutable');
                END
            SQL);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::CREDENTIAL_UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::CREDENTIAL_DELETE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::MEMORY_UPDATE_TRIGGER);
    }
};
