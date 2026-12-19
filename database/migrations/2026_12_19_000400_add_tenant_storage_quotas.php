<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

return new class extends Migration
{
    private const DEFAULT_QUOTAS = [
        'personal' => 200 * 1024 * 1024,
        'start' => 300 * 1024 * 1024,
        'growth_3' => 500 * 1024 * 1024,
        'professional' => 1024 * 1024 * 1024,
        'enterprise' => null,
        // Keep historical subscriptions upload-capable at their closest current tier.
        'business' => 300 * 1024 * 1024,
        'growth' => 500 * 1024 * 1024,
    ];

    public function up(): void
    {
        Schema::create('plan_storage_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('plan_id')->unique()->constrained('plans')->restrictOnDelete();
            $table->unsignedBigInteger('quota_bytes')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_storage_quotas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained('tenants')->restrictOnDelete();
            $table->unsignedBigInteger('quota_bytes');
            $table->timestamps();
        });

        Schema::create('tenant_storage_files', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source_type', 80);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('disk', 40)->default('local');
            $table->string('path', 500);
            $table->unsignedBigInteger('size_bytes');
            $table->string('status', 16)->default('stored');
            $table->timestamp('reservation_expires_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'tenant_storage_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->unique(['disk', 'path'], 'tenant_storage_disk_path_unique');
            $table->index(['tenant_id', 'source_type', 'source_id'], 'tenant_storage_source_index');
            $table->index(['tenant_id', 'status', 'reservation_expires_at'], 'tenant_storage_usage_index');
            $table->index(['tenant_id', 'workspace_id'], 'tenant_storage_workspace_index');
        });

        $this->seedPlanQuotas();
        $this->backfillKnowledgeSources();
        $this->backfillDataImports();
        $this->backfillProjectDocuments();
        $this->backfillMissionEvidence();
        $this->createPlanStorageGuards();
    }

    private function seedPlanQuotas(): void
    {
        $plans = DB::table('plans')
            ->whereIn('code', array_keys(self::DEFAULT_QUOTAS))
            ->get(['id', 'code']);

        foreach ($plans as $plan) {
            DB::table('plan_storage_quotas')->insertOrIgnore([
                'plan_id' => (int) $plan->id,
                'quota_bytes' => self::DEFAULT_QUOTAS[$plan->code],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    private function backfillKnowledgeSources(): void
    {
        if (! Schema::hasTable('ai_knowledge_sources')) {
            return;
        }

        $disk = Storage::disk('local');

        DB::table('ai_knowledge_sources')
            ->whereNull('deleted_at')
            ->whereNotNull('storage_path')
            ->where('storage_path', '<>', '')
            ->orderBy('id')
            ->chunkById(100, function ($sources) use ($disk): void {
                foreach ($sources as $source) {
                    $path = (string) $source->storage_path;
                    $pattern = '#^ai-knowledge/'.(int) $source->tenant_id.'/'.(int) $source->workspace_id
                        .'/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}'
                        .'\.(?:txt|md|csv|pdf|png|jpe?g|webp|tiff?)\.enc$#iD';

                    if (preg_match($pattern, $path) !== 1) {
                        continue;
                    }

                    try {
                        if (! $disk->exists($path)) {
                            continue;
                        }
                        $size = (int) $disk->size($path);
                    } catch (Throwable) {
                        continue;
                    }

                    if ($size < 1) {
                        continue;
                    }

                    DB::table('tenant_storage_files')->insertOrIgnore([
                        'tenant_id' => (int) $source->tenant_id,
                        'workspace_id' => (int) $source->workspace_id,
                        'created_by' => (int) $source->created_by,
                        'source_type' => 'ai_knowledge_source',
                        'source_id' => (int) $source->id,
                        'disk' => 'local',
                        'path' => $path,
                        'size_bytes' => $size,
                        'status' => 'stored',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    private function backfillDataImports(): void
    {
        if (! Schema::hasTable('data_imports')) {
            return;
        }

        $disk = Storage::disk('local');

        DB::table('data_imports')
            ->whereNotNull('file_path')
            ->where('disk', 'local')
            ->orderBy('id')
            ->chunkById(100, function ($imports) use ($disk): void {
                foreach ($imports as $import) {
                    $path = (string) $import->file_path;
                    $pattern = '#^data-exchange/'.(int) $import->tenant_id.'/'.(int) $import->workspace_id
                        .'/imports/[a-f0-9]{32}\.(?:csv|xlsx)$#D';

                    if (preg_match($pattern, $path) !== 1) {
                        continue;
                    }

                    try {
                        if (! $disk->exists($path)) {
                            continue;
                        }
                        $size = (int) $disk->size($path);
                    } catch (Throwable) {
                        continue;
                    }

                    if ($size < 1) {
                        continue;
                    }

                    DB::table('tenant_storage_files')->insertOrIgnore([
                        'tenant_id' => (int) $import->tenant_id,
                        'workspace_id' => (int) $import->workspace_id,
                        'created_by' => (int) $import->created_by,
                        'source_type' => 'data_import',
                        'source_id' => (int) $import->id,
                        'disk' => 'local',
                        'path' => $path,
                        'size_bytes' => $size,
                        'status' => 'stored',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    private function backfillProjectDocuments(): void
    {
        if (! Schema::hasTable('project_accounting_documents')) {
            return;
        }

        $disk = Storage::disk('local');

        DB::table('project_accounting_documents')
            ->where('disk', 'local')
            ->orderBy('id')
            ->chunkById(100, function ($documents) use ($disk): void {
                foreach ($documents as $document) {
                    $path = (string) $document->path;
                    $pattern = '#^tenants/'.(int) $document->tenant_id.'/workspaces/'.(int) $document->workspace_id
                        .'/projects/'.(int) $document->project_id
                        .'/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}'
                        .'\.(?:pdf|jpe?g|png|docx|xlsx)$#iD';

                    if (preg_match($pattern, $path) !== 1) {
                        continue;
                    }

                    try {
                        if (! $disk->exists($path)) {
                            continue;
                        }
                        $size = (int) $disk->size($path);
                    } catch (Throwable) {
                        continue;
                    }

                    if ($size < 1) {
                        continue;
                    }

                    DB::table('tenant_storage_files')->insertOrIgnore([
                        'tenant_id' => (int) $document->tenant_id,
                        'workspace_id' => (int) $document->workspace_id,
                        'created_by' => (int) $document->uploaded_by,
                        'source_type' => 'project_accounting_document',
                        'source_id' => (int) $document->id,
                        'disk' => 'local',
                        'path' => $path,
                        'size_bytes' => $size,
                        'status' => 'stored',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    private function backfillMissionEvidence(): void
    {
        if (! Schema::hasTable('user_mission_progress')) {
            return;
        }

        $disk = Storage::disk('local');

        DB::table('user_mission_progress')
            ->whereNotNull('evidence_path')
            ->whereNull('evidence_purged_at')
            ->orderBy('id')
            ->chunkById(100, function ($progressRows) use ($disk): void {
                foreach ($progressRows as $progress) {
                    $tenant = DB::table('tenants')
                        ->where('personal_owner_id', (int) $progress->user_id)
                        ->first(['id']);

                    if ($tenant === null) {
                        continue;
                    }

                    $workspace = DB::table('workspaces')
                        ->where('tenant_id', (int) $tenant->id)
                        ->where('type', 'personal')
                        ->where('personal_tenant_id', (int) $tenant->id)
                        ->first(['id']);

                    if ($workspace === null) {
                        continue;
                    }

                    $path = (string) $progress->evidence_path;
                    $legacyPattern = '#^platform-missions/evidence/[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.enc$#iD';
                    $scopedPattern = '#^platform-missions/evidence/'.(int) $tenant->id.'/'.(int) $workspace->id
                        .'/' .'[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.enc$#iD';

                    if (preg_match($legacyPattern, $path) !== 1 && preg_match($scopedPattern, $path) !== 1) {
                        continue;
                    }

                    try {
                        if (! $disk->exists($path)) {
                            continue;
                        }
                        $size = (int) $disk->size($path);
                    } catch (Throwable) {
                        continue;
                    }

                    if ($size < 1) {
                        continue;
                    }

                    DB::table('tenant_storage_files')->insertOrIgnore([
                        'tenant_id' => (int) $tenant->id,
                        'workspace_id' => (int) $workspace->id,
                        'created_by' => (int) $progress->user_id,
                        'source_type' => 'mission_evidence',
                        'source_id' => (int) $progress->id,
                        'disk' => 'local',
                        'path' => $path,
                        'size_bytes' => $size,
                        'status' => 'stored',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });
    }

    private function createPlanStorageGuards(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_storage_quotas_protect_active_update
                BEFORE UPDATE ON plan_storage_quotas
                FOR EACH ROW
                BEGIN
                    IF OLD.quota_bytes IS NOT NULL
                       AND NOT (NEW.quota_bytes <=> OLD.quota_bytes)
                       AND EXISTS (
                            SELECT 1 FROM subscriptions
                            WHERE plan_id = OLD.plan_id
                              AND status = 'active'
                              AND starts_at <= CURRENT_TIMESTAMP
                              AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Storage quotas for configured plans with active subscribers cannot be changed';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_storage_quotas_protect_active_delete
                BEFORE DELETE ON plan_storage_quotas
                FOR EACH ROW
                BEGIN
                    IF OLD.quota_bytes IS NOT NULL
                       AND EXISTS (
                            SELECT 1 FROM subscriptions
                            WHERE plan_id = OLD.plan_id
                              AND status = 'active'
                              AND starts_at <= CURRENT_TIMESTAMP
                              AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Storage quotas for configured plans with active subscribers cannot be removed';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_storage_quotas_protect_active_update
                BEFORE UPDATE ON tenant_storage_quotas
                FOR EACH ROW
                BEGIN
                    IF NOT (NEW.quota_bytes <=> OLD.quota_bytes)
                       AND EXISTS (
                            SELECT 1
                            FROM subscriptions s
                            INNER JOIN plans p ON p.id = s.plan_id
                            WHERE s.tenant_id = OLD.tenant_id
                              AND p.code = 'enterprise'
                              AND s.status = 'active'
                              AND s.starts_at <= CURRENT_TIMESTAMP
                              AND (s.ends_at IS NULL OR s.ends_at > CURRENT_TIMESTAMP)
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Enterprise tenant storage quota cannot change while the contract is active';
                    END IF;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_storage_quotas_protect_active_delete
                BEFORE DELETE ON tenant_storage_quotas
                FOR EACH ROW
                BEGIN
                    IF EXISTS (
                            SELECT 1
                            FROM subscriptions s
                            INNER JOIN plans p ON p.id = s.plan_id
                            WHERE s.tenant_id = OLD.tenant_id
                              AND p.code = 'enterprise'
                              AND s.status = 'active'
                              AND s.starts_at <= CURRENT_TIMESTAMP
                              AND (s.ends_at IS NULL OR s.ends_at > CURRENT_TIMESTAMP)
                       ) THEN
                        SIGNAL SQLSTATE '45000'
                            SET MESSAGE_TEXT = 'Enterprise tenant storage quota cannot be removed while the contract is active';
                    END IF;
                END
            SQL);
        } elseif (DB::getDriverName() === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_storage_quotas_protect_active_update
                BEFORE UPDATE ON plan_storage_quotas
                WHEN OLD.quota_bytes IS NOT NULL
                 AND NEW.quota_bytes IS NOT OLD.quota_bytes
                 AND EXISTS (
                    SELECT 1 FROM subscriptions
                    WHERE plan_id = OLD.plan_id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                 )
                BEGIN
                    SELECT RAISE(ABORT, 'Storage quotas for configured plans with active subscribers cannot be changed');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER plan_storage_quotas_protect_active_delete
                BEFORE DELETE ON plan_storage_quotas
                WHEN OLD.quota_bytes IS NOT NULL
                 AND EXISTS (
                    SELECT 1 FROM subscriptions
                    WHERE plan_id = OLD.plan_id
                      AND status = 'active'
                      AND starts_at <= CURRENT_TIMESTAMP
                      AND (ends_at IS NULL OR ends_at > CURRENT_TIMESTAMP)
                 )
                BEGIN
                    SELECT RAISE(ABORT, 'Storage quotas for configured plans with active subscribers cannot be removed');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_storage_quotas_protect_active_update
                BEFORE UPDATE ON tenant_storage_quotas
                WHEN NEW.quota_bytes IS NOT OLD.quota_bytes
                 AND EXISTS (
                    SELECT 1
                    FROM subscriptions s
                    INNER JOIN plans p ON p.id = s.plan_id
                    WHERE s.tenant_id = OLD.tenant_id
                      AND p.code = 'enterprise'
                      AND s.status = 'active'
                      AND s.starts_at <= CURRENT_TIMESTAMP
                      AND (s.ends_at IS NULL OR s.ends_at > CURRENT_TIMESTAMP)
                 )
                BEGIN
                    SELECT RAISE(ABORT, 'Enterprise tenant storage quota cannot change while the contract is active');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER tenant_storage_quotas_protect_active_delete
                BEFORE DELETE ON tenant_storage_quotas
                WHEN EXISTS (
                    SELECT 1
                    FROM subscriptions s
                    INNER JOIN plans p ON p.id = s.plan_id
                    WHERE s.tenant_id = OLD.tenant_id
                      AND p.code = 'enterprise'
                      AND s.status = 'active'
                      AND s.starts_at <= CURRENT_TIMESTAMP
                      AND (s.ends_at IS NULL OR s.ends_at > CURRENT_TIMESTAMP)
                 )
                BEGIN
                    SELECT RAISE(ABORT, 'Enterprise tenant storage quota cannot be removed while the contract is active');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'sqlite'], true)) {
            DB::unprepared('DROP TRIGGER IF EXISTS plan_storage_quotas_protect_active_update');
            DB::unprepared('DROP TRIGGER IF EXISTS plan_storage_quotas_protect_active_delete');
            DB::unprepared('DROP TRIGGER IF EXISTS tenant_storage_quotas_protect_active_update');
            DB::unprepared('DROP TRIGGER IF EXISTS tenant_storage_quotas_protect_active_delete');
        }

        Schema::dropIfExists('tenant_storage_files');
        Schema::dropIfExists('tenant_storage_quotas');
        Schema::dropIfExists('plan_storage_quotas');
    }
};
