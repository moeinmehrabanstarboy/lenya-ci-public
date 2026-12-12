<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('financial_categories')) {
            return;
        }

        // A previous release may have recorded the visual-metadata migration
        // before template_key was included in that migration's definition.
        $missingColumns = [
            'icon' => ! Schema::hasColumn('financial_categories', 'icon'),
            'color' => ! Schema::hasColumn('financial_categories', 'color'),
            'is_system' => ! Schema::hasColumn('financial_categories', 'is_system'),
            'template_key' => ! Schema::hasColumn('financial_categories', 'template_key'),
        ];

        if (in_array(true, $missingColumns, true)) {
            Schema::table('financial_categories', function (Blueprint $table) use ($missingColumns): void {
                if ($missingColumns['icon']) {
                    $table->string('icon', 64)->default('shapes');
                }

                if ($missingColumns['color']) {
                    $table->char('color', 7)->default('#64748b');
                }

                if ($missingColumns['is_system']) {
                    $table->boolean('is_system')->default(false);
                }

                if ($missingColumns['template_key']) {
                    $table->string('template_key', 64)->nullable();
                }
            });
        }

        if (
            Schema::hasColumn('financial_categories', 'template_key')
            && ! Schema::hasIndex('financial_categories', 'financial_categories_template_unique')
        ) {
            Schema::table('financial_categories', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'template_key'],
                    'financial_categories_template_unique',
                );
            });
        }
    }

    public function down(): void
    {
        // This is a forward-only schema repair. Removing these columns could
        // break deployments where the earlier metadata migration owns them.
    }
};
