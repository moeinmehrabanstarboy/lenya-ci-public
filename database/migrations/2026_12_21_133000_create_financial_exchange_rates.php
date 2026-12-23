<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'financial_exchange_rates_immutable_update';
    private const DELETE_TRIGGER = 'financial_exchange_rates_immutable_delete';

    public function up(): void
    {
        Schema::create('financial_exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->decimal('rate', 20, 4);
            $table->date('effective_on');
            $table->date('expires_on')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->string('source', 40);
            $table->string('source_reference', 160)->nullable();
            $table->unsignedBigInteger('recorded_by');
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'financial_fx_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign('recorded_by', 'financial_fx_recorder_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->unique(
                ['tenant_id', 'workspace_id', 'base_currency', 'quote_currency', 'effective_on', 'revision'],
                'financial_fx_revision_unique',
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'base_currency', 'quote_currency', 'effective_on'],
                'financial_fx_lookup_index',
            );
        });

        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_exchange_rates_immutable_update
                BEFORE UPDATE ON financial_exchange_rates
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Financial exchange rates are append-only';
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_exchange_rates_immutable_delete
                BEFORE DELETE ON financial_exchange_rates
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Financial exchange rates are append-only';
                END
            SQL);
        } elseif ($driver === 'sqlite') {
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_exchange_rates_immutable_update
                BEFORE UPDATE ON financial_exchange_rates
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Financial exchange rates are append-only');
                END
            SQL);
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER financial_exchange_rates_immutable_delete
                BEFORE DELETE ON financial_exchange_rates
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'Financial exchange rates are append-only');
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('financial_exchange_rates')
            && DB::table('financial_exchange_rates')->exists()) {
            throw new \RuntimeException(
                'Workspace exchange-rate revisions are immutable financial evidence; retain or export them before rollback.',
            );
        }

        DB::unprepared('DROP TRIGGER IF EXISTS '.self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS '.self::DELETE_TRIGGER);
        Schema::dropIfExists('financial_exchange_rates');
    }
};
