<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function workspaceForeign(Blueprint $table, string $name): void
    {
        $table->foreign(['tenant_id', 'workspace_id'], $name)
            ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
    }

    private function scopedId(Blueprint $table, string $name): void
    {
        $table->unique(['tenant_id', 'workspace_id', 'id'], $name);
    }

    public function up(): void
    {
        Schema::create('loyalty_programs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('name', 120);
            $table->unsignedInteger('points_per_base_amount')->default(1);
            $table->decimal('base_amount', 20, 4)->default('1.0000');
            $table->decimal('point_value_amount', 20, 4)->default('0.0000');
            $table->char('currency', 3);
            $table->unsignedSmallInteger('points_expire_days')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
            $this->workspaceForeign($table, 'loyalty_programs_workspace_fk');
            $table->unique(['tenant_id', 'workspace_id'], 'loyalty_programs_workspace_unique');
            $this->scopedId($table, 'loyalty_programs_scope_id_unique');
        });

        Schema::create('loyalty_tiers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 40);
            $table->string('name', 100);
            $table->unsignedBigInteger('minimum_points')->default(0);
            $table->decimal('minimum_lifetime_spend', 20, 4)->default('0.0000');
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->json('benefits')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $this->workspaceForeign($table, 'loyalty_tiers_workspace_fk');
            $this->scopedId($table, 'loyalty_tiers_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'loyalty_tiers_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'is_active', 'sort_order'], 'loyalty_tiers_order_index');
        });

        Schema::create('loyalty_memberships', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('party_id');
            $table->unsignedBigInteger('tier_id')->nullable();
            $table->string('member_number', 40);
            $table->string('status', 20)->default('active');
            $table->bigInteger('points_balance')->default(0);
            $table->unsignedBigInteger('lifetime_points_earned')->default(0);
            $table->unsignedBigInteger('lifetime_points_redeemed')->default(0);
            $table->decimal('lifetime_spend', 20, 4)->default('0.0000');
            $table->timestamp('joined_at');
            $table->timestamps();
            $this->workspaceForeign($table, 'loyalty_memberships_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'party_id'], 'loyalty_memberships_party_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'tier_id'], 'loyalty_memberships_tier_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('loyalty_tiers')->restrictOnDelete();
            $this->scopedId($table, 'loyalty_memberships_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'party_id'], 'loyalty_memberships_party_unique');
            $table->unique(['tenant_id', 'workspace_id', 'member_number'], 'loyalty_memberships_number_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'points_balance'], 'loyalty_memberships_active_index');
        });

        Schema::create('loyalty_points_ledger', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('membership_id');
            $table->string('entry_type', 24);
            $table->bigInteger('points_delta');
            $table->bigInteger('balance_after');
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 120);
            $table->unsignedBigInteger('reverses_entry_id')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            // The composite unique key must precede the self-referencing foreign key,
            // so MySQL can resolve the full tenant/workspace/id target at DDL time.
            $this->scopedId($table, 'loyalty_ledger_scope_id_unique');
            $this->workspaceForeign($table, 'loyalty_ledger_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'membership_id'], 'loyalty_ledger_membership_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('loyalty_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reverses_entry_id'], 'loyalty_ledger_reversal_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('loyalty_points_ledger')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'loyalty_ledger_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'membership_id', 'occurred_at'], 'loyalty_ledger_history_index');
            $table->index(['tenant_id', 'workspace_id', 'membership_id', 'expires_at'], 'loyalty_ledger_expiry_index');
        });

        Schema::create('loyalty_rewards', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->unsignedBigInteger('points_cost');
            $table->decimal('discount_amount', 20, 4);
            $table->char('currency', 3);
            $table->unsignedInteger('usage_limit')->nullable();
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $this->workspaceForeign($table, 'loyalty_rewards_workspace_fk');
            $this->scopedId($table, 'loyalty_rewards_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'loyalty_rewards_code_unique');
        });

        Schema::create('loyalty_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('name', 140);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('bonus_points')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'loyalty_campaigns_workspace_fk');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'loyalty_campaigns_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'starts_at'], 'loyalty_campaigns_status_index');
        });

        Schema::create('loyalty_redemptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('membership_id');
            $table->unsignedBigInteger('sale_order_id');
            $table->unsignedBigInteger('reward_id')->nullable();
            $table->unsignedBigInteger('points_cost');
            $table->decimal('discount_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 120);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('redeemed_at');
            $table->timestamps();
            $this->workspaceForeign($table, 'loyalty_redemptions_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'membership_id'], 'loyalty_redemptions_membership_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('loyalty_memberships')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'loyalty_redemptions_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'reward_id'], 'loyalty_redemptions_reward_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('loyalty_rewards')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'loyalty_redemptions_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'sale_order_id'], 'loyalty_redemptions_sale_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'loyalty_redemptions_idempotency_unique');
        });

        Schema::create('sms_workspace_settings', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('sender_id', 40)->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('transactional_enabled')->default(true);
            $table->boolean('marketing_enabled')->default(false);
            $table->unsignedInteger('daily_message_limit')->default(100);
            $table->timestamps();
            $this->workspaceForeign($table, 'sms_settings_workspace_fk');
            $table->unique(['tenant_id', 'workspace_id'], 'sms_settings_workspace_unique');
            $this->scopedId($table, 'sms_settings_scope_id_unique');
        });

        Schema::create('sms_consents', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('party_id');
            $table->string('category', 20);
            $table->string('status', 20);
            $table->string('source', 40);
            $table->unsignedBigInteger('recorded_by')->nullable();
            $table->timestamp('granted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'sms_consents_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'party_id'], 'sms_consents_party_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign('recorded_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'party_id', 'category', 'status'], 'sms_consents_lookup_index');
        });

        Schema::create('sms_templates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('code', 60);
            $table->string('name', 120);
            $table->string('category', 20);
            $table->string('event_key', 80)->nullable();
            $table->text('body');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'sms_templates_workspace_fk');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'sms_templates_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'code'], 'sms_templates_code_unique');
            $table->index(['tenant_id', 'workspace_id', 'event_key', 'is_active'], 'sms_templates_event_index');
        });

        Schema::create('sms_messages', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('party_id')->nullable();
            $table->unsignedBigInteger('template_id')->nullable();
            $table->string('category', 20);
            $table->string('event_key', 80)->nullable();
            $table->text('recipient_phone_encrypted');
            $table->longText('body_encrypted');
            $table->string('status', 20)->default('queued');
            $table->string('idempotency_key', 120);
            $table->string('provider_message_id', 120)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('provider_status_code')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'sms_messages_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'party_id'], 'sms_messages_party_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_parties')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'template_id'], 'sms_messages_template_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('sms_templates')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->nullOnDelete();
            $this->scopedId($table, 'sms_messages_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'sms_messages_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'created_at'], 'sms_messages_status_index');
        });

        Schema::create('data_imports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('resource_key', 60);
            $table->string('format', 12);
            $table->string('disk', 40)->default('local');
            $table->string('file_path', 500);
            $table->string('original_name', 180);
            $table->char('file_sha256', 64);
            $table->json('column_mapping')->nullable();
            $table->json('options')->nullable();
            $table->string('status', 20)->default('uploaded');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_valid')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->unsignedInteger('rows_rejected')->default(0);
            $table->string('idempotency_key', 120);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'data_imports_workspace_fk');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'data_imports_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'data_imports_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'created_at'], 'data_imports_status_index');
        });

        Schema::create('data_import_rows', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('import_id');
            $table->unsignedInteger('row_number');
            $table->json('source_data');
            $table->json('errors')->nullable();
            $table->string('status', 20)->default('pending');
            $table->string('resource_type', 60)->nullable();
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'data_import_rows_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'import_id'], 'data_import_rows_import_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('data_imports')->cascadeOnDelete();
            $this->scopedId($table, 'data_import_rows_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'import_id', 'row_number'], 'data_import_rows_number_unique');
            $table->index(['tenant_id', 'workspace_id', 'import_id', 'status'], 'data_import_rows_status_index');
        });

        Schema::create('data_exports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('resource_key', 60);
            $table->string('format', 12);
            $table->json('filters')->nullable();
            $table->json('columns')->nullable();
            $table->string('disk', 40)->default('local');
            $table->string('file_path', 500)->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedInteger('rows_exported')->default(0);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'data_exports_workspace_fk');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'data_exports_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'created_at'], 'data_exports_status_index');
        });

        Schema::create('api_tokens', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('user_id');
            $table->string('name', 100);
            $table->string('token_prefix', 16);
            $table->string('token_hash', 255);
            $table->json('scopes');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'api_tokens_workspace_fk');
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'api_tokens_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'token_prefix'], 'api_tokens_prefix_unique');
            $table->index(['tenant_id', 'workspace_id', 'user_id', 'revoked_at'], 'api_tokens_owner_index');
        });

        Schema::create('api_webhook_endpoints', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('name', 100);
            $table->string('url', 500);
            $table->text('signing_secret_encrypted');
            $table->json('events');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $this->workspaceForeign($table, 'api_webhooks_workspace_fk');
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $this->scopedId($table, 'api_webhooks_scope_id_unique');
            $table->index(['tenant_id', 'workspace_id', 'is_active'], 'api_webhooks_active_index');
        });

        Schema::create('api_webhook_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('endpoint_id');
            $table->string('event_key', 100);
            $table->string('idempotency_key', 120);
            $table->json('payload');
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $this->workspaceForeign($table, 'api_webhook_deliveries_workspace_fk');
            $table->foreign(['tenant_id', 'workspace_id', 'endpoint_id'], 'api_webhook_deliveries_endpoint_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('api_webhook_endpoints')->restrictOnDelete();
            $this->scopedId($table, 'api_webhook_deliveries_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'idempotency_key'], 'api_webhook_deliveries_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'status', 'next_attempt_at'], 'api_webhook_deliveries_retry_index');
        });

        if (DB::connection()->getDriverName() === 'sqlite') {
            // SQLite's Schema::table rebuild renames existing operation tables. Existing
            // immutability triggers reference those tables, so add nullable columns in place.
            foreach (['operations_sales_order_items', 'operations_purchase_order_items', 'operations_purchase_receipt_items'] as $tableName) {
                foreach ([
                    'gross_weight DECIMAL(20,4) NULL',
                    'tare_weight DECIMAL(20,4) NULL',
                    'net_weight DECIMAL(20,4) NULL',
                    'weight_unit VARCHAR(12) NULL',
                    'weight_method VARCHAR(20) NULL',
                    'weight_recorded_by BIGINT NULL',
                    'weight_recorded_at DATETIME NULL',
                    'weight_finalized_by BIGINT NULL',
                    'weight_finalized_at DATETIME NULL',
                ] as $definition) {
                    DB::statement("ALTER TABLE {$tableName} ADD COLUMN {$definition}");
                }

                $prefix = match ($tableName) {
                    'operations_sales_order_items' => 'sale_weight',
                    'operations_purchase_order_items' => 'purchase_weight',
                    default => 'purchase_receipt_weight',
                };
                DB::statement("CREATE INDEX IF NOT EXISTS {$prefix}_recorded_index ON {$tableName} (tenant_id, workspace_id, weight_recorded_at)");
            }

            DB::statement("ALTER TABLE operations_sales_orders ADD COLUMN loyalty_points_redeemed INTEGER NOT NULL DEFAULT 0");
            DB::statement("ALTER TABLE operations_sales_orders ADD COLUMN loyalty_discount_amount DECIMAL(20,4) NOT NULL DEFAULT 0.0000");
        } else {
            foreach (['operations_sales_order_items', 'operations_purchase_order_items'] as $tableName) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                    $prefix = $tableName === 'operations_sales_order_items' ? 'sale_weight' : 'purchase_weight';
                    $table->decimal('gross_weight', 20, 4)->nullable()->after('quantity');
                    $table->decimal('tare_weight', 20, 4)->nullable()->after('gross_weight');
                    $table->decimal('net_weight', 20, 4)->nullable()->after('tare_weight');
                    $table->string('weight_unit', 12)->nullable()->after('net_weight');
                    $table->string('weight_method', 20)->nullable()->after('weight_unit');
                    $table->unsignedBigInteger('weight_recorded_by')->nullable()->after('weight_method');
                    $table->timestamp('weight_recorded_at')->nullable()->after('weight_recorded_by');
                    $table->unsignedBigInteger('weight_finalized_by')->nullable()->after('weight_recorded_at');
                    $table->timestamp('weight_finalized_at')->nullable()->after('weight_finalized_by');
                    $table->foreign('weight_recorded_by', $prefix.'_recorded_by_fk')->references('id')->on('users')->nullOnDelete();
                    $table->foreign('weight_finalized_by', $prefix.'_finalized_by_fk')->references('id')->on('users')->nullOnDelete();
                    $table->index(['tenant_id', 'workspace_id', 'weight_recorded_at'], $prefix.'_recorded_index');
                });
            }
    
            Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
                $table->decimal('gross_weight', 20, 4)->nullable()->after('quantity');
                $table->decimal('tare_weight', 20, 4)->nullable()->after('gross_weight');
                $table->decimal('net_weight', 20, 4)->nullable()->after('tare_weight');
                $table->string('weight_unit', 12)->nullable()->after('net_weight');
                $table->string('weight_method', 20)->nullable()->after('weight_unit');
                $table->unsignedBigInteger('weight_recorded_by')->nullable()->after('weight_method');
                $table->timestamp('weight_recorded_at')->nullable()->after('weight_recorded_by');
                $table->unsignedBigInteger('weight_finalized_by')->nullable()->after('weight_recorded_at');
                $table->timestamp('weight_finalized_at')->nullable()->after('weight_finalized_by');
                $table->foreign('weight_recorded_by', 'purchase_receipt_weight_recorded_by_fk')->references('id')->on('users')->nullOnDelete();
                $table->foreign('weight_finalized_by', 'purchase_receipt_weight_finalized_by_fk')->references('id')->on('users')->nullOnDelete();
                $table->index(['tenant_id', 'workspace_id', 'weight_recorded_at'], 'purchase_receipt_weight_recorded_index');
            });
    
            Schema::table('operations_sales_orders', function (Blueprint $table): void {
                $table->unsignedBigInteger('loyalty_points_redeemed')->default(0);
                $table->decimal('loyalty_discount_amount', 20, 4)->default('0.0000');
            });
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            foreach ([
                'operations_sales_order_items' => 'sale_weight',
                'operations_purchase_order_items' => 'purchase_weight',
                'operations_purchase_receipt_items' => 'purchase_receipt_weight',
            ] as $tableName => $prefix) {
                DB::statement("DROP INDEX IF EXISTS {$prefix}_recorded_index");
                foreach ([
                    'weight_finalized_at',
                    'weight_finalized_by',
                    'weight_recorded_at',
                    'weight_recorded_by',
                    'weight_method',
                    'weight_unit',
                    'net_weight',
                    'tare_weight',
                    'gross_weight',
                ] as $column) {
                    DB::statement("ALTER TABLE {$tableName} DROP COLUMN {$column}");
                }
            }

            DB::statement("ALTER TABLE operations_sales_orders DROP COLUMN loyalty_discount_amount");
            DB::statement("ALTER TABLE operations_sales_orders DROP COLUMN loyalty_points_redeemed");
        } else {
            Schema::table('operations_sales_orders', function (Blueprint $table): void {
                $table->dropColumn(['loyalty_points_redeemed', 'loyalty_discount_amount']);
            });

            Schema::table('operations_purchase_receipt_items', function (Blueprint $table): void {
                $table->dropForeign('purchase_receipt_weight_recorded_by_fk');
                $table->dropForeign('purchase_receipt_weight_finalized_by_fk');
                $table->dropIndex('purchase_receipt_weight_recorded_index');
                $table->dropColumn(['gross_weight', 'tare_weight', 'net_weight', 'weight_unit', 'weight_method', 'weight_recorded_by', 'weight_recorded_at', 'weight_finalized_by', 'weight_finalized_at']);
            });

            foreach (['operations_sales_order_items', 'operations_purchase_order_items'] as $tableName) {
                $prefix = $tableName === 'operations_sales_order_items' ? 'sale_weight' : 'purchase_weight';
                Schema::table($tableName, function (Blueprint $table) use ($prefix): void {
                    $table->dropForeign($prefix.'_recorded_by_fk');
                    $table->dropForeign($prefix.'_finalized_by_fk');
                    $table->dropIndex($prefix.'_recorded_index');
                    $table->dropColumn(['gross_weight', 'tare_weight', 'net_weight', 'weight_unit', 'weight_method', 'weight_recorded_by', 'weight_recorded_at', 'weight_finalized_by', 'weight_finalized_at']);
                });
            }
        }

                foreach ([
            'api_webhook_deliveries', 'api_webhook_endpoints', 'api_tokens',
            'data_exports', 'data_import_rows', 'data_imports',
            'sms_messages', 'sms_templates', 'sms_consents', 'sms_workspace_settings',
            'loyalty_redemptions', 'loyalty_campaigns', 'loyalty_rewards',
            'loyalty_points_ledger', 'loyalty_memberships', 'loyalty_tiers', 'loyalty_programs',
        ] as $tableName) {
            Schema::dropIfExists($tableName);
        }
    }
};
