<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    private const TABLE = 'restaurant_orders';

    private const INDEX = 'restaurant_orders_scope_branch_id_unique';

    public function up(): void
    {
        if (
            ! Schema::hasTable(self::TABLE)
            || Schema::hasIndex(self::TABLE, self::INDEX)
        ) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'workspace_id', 'branch_id', 'id'],
                self::INDEX,
            );
        });
    }

    public function down(): void
    {
        if (
            ! Schema::hasTable(self::TABLE)
            || ! Schema::hasIndex(self::TABLE, self::INDEX)
        ) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            $table->dropUnique(self::INDEX);
        });
    }
};
