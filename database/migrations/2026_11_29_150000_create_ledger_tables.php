<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasIndex('financial_accounts', 'financial_accounts_tenant_workspace_id_unique')) {
            Schema::table('financial_accounts', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'financial_accounts_tenant_workspace_id_unique'
                );
            });
        }

        if (! Schema::hasTable('financial_categories')) {
            Schema::create('financial_categories', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('tenant_id');
                $table->unsignedBigInteger('workspace_id');
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('type', 20);
                $table->string('name', 120);
                $table->boolean('is_active')->default(true);
                $table->timestamps();

                $table->foreign(['tenant_id', 'workspace_id'], 'financial_categories_workspace_fk')
                    ->references(['tenant_id', 'id'])
                    ->on('workspaces')
                    ->restrictOnDelete();
            });
        }

        if (! Schema::hasIndex('financial_categories', 'financial_categories_tenant_workspace_id_unique')) {
            Schema::table('financial_categories', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'id'],
                    'financial_categories_tenant_workspace_id_unique'
                );
            });
        }

        if (! Schema::hasIndex('financial_categories', 'financial_categories_name_unique')) {
            Schema::table('financial_categories', function (Blueprint $table): void {
                $table->unique(
                    ['tenant_id', 'workspace_id', 'type', 'name'],
                    'financial_categories_name_unique'
                );
            });
        }

        if (! Schema::hasIndex('financial_categories', 'financial_categories_type_status_index')) {
            Schema::table('financial_categories', function (Blueprint $table): void {
                $table->index(
                    ['tenant_id', 'workspace_id', 'type', 'is_active'],
                    'financial_categories_type_status_index'
                );
            });
        }

        if (! Schema::hasForeignKey('financial_categories', 'financial_categories_parent_fk')) {
            Schema::table('financial_categories', function (Blueprint $table): void {
                $table->foreign(
                    ['tenant_id', 'workspace_id', 'parent_id'],
                    'financial_categories_parent_fk'
                )
                    ->references(['tenant_id', 'workspace_id', 'id'])
                    ->on('financial_categories')
                    ->restrictOnDelete();
            });
        }

        Schema::create('cost_centers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'cost_centers_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'cost_centers_branch_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'cost_centers_tenant_workspace_id_unique'
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'code'],
                'cost_centers_code_unique'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'is_active'],
                'cost_centers_workspace_status_index'
            );
        });

        Schema::create('ledger_entries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->string('type', 20);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->string('description', 255)->nullable();
            $table->timestamp('occurred_at');
            $table->foreignId('created_by')
                ->constrained('users')
                ->restrictOnDelete();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'ledger_entries_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'branch_id'],
                'ledger_entries_branch_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('branches')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'id'],
                'ledger_entries_tenant_workspace_id_unique'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'occurred_at'],
                'ledger_entries_workspace_date_index'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'type', 'occurred_at'],
                'ledger_entries_type_date_index'
            );
        });

        Schema::create('ledger_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('ledger_entry_id');
            $table->unsignedBigInteger('financial_account_id')->nullable();
            $table->unsignedBigInteger('category_id')->nullable();
            $table->unsignedBigInteger('cost_center_id')->nullable();
            $table->unsignedTinyInteger('line_number');
            $table->string('side', 6);
            $table->decimal('amount', 20, 4);
            $table->timestamps();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'ledger_entry_id'],
                'ledger_lines_entry_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('ledger_entries')
                ->cascadeOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'financial_account_id'],
                'ledger_lines_financial_account_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_accounts')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'category_id'],
                'ledger_lines_category_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('financial_categories')
                ->restrictOnDelete();

            $table->foreign(
                ['tenant_id', 'workspace_id', 'cost_center_id'],
                'ledger_lines_cost_center_fk'
            )
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('cost_centers')
                ->restrictOnDelete();

            $table->unique(
                ['tenant_id', 'workspace_id', 'ledger_entry_id', 'line_number'],
                'ledger_lines_entry_line_unique'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'financial_account_id'],
                'ledger_lines_account_index'
            );
            $table->index(
                ['tenant_id', 'workspace_id', 'category_id'],
                'ledger_lines_category_index'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ledger_lines');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('financial_categories');

        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->dropUnique('financial_accounts_tenant_workspace_id_unique');
        });
    }
};
