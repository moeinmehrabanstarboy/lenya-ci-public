<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_commerce_settlement_batches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id')->nullable();
            $table->unsignedBigInteger('financial_account_id');
            $table->string('provider', 40);
            $table->string('provider_account_reference', 120)->nullable();
            $table->string('settlement_reference', 160);
            $table->string('payout_reference', 160)->nullable();
            $table->date('period_start');
            $table->date('period_end');
            $table->char('currency', 3);
            $table->decimal('gross_total', 20, 4);
            $table->decimal('discount_total', 20, 4);
            $table->decimal('fee_total', 20, 4);
            $table->decimal('refund_total', 20, 4);
            $table->decimal('adjustment_total', 20, 4);
            $table->decimal('net_payout', 20, 4);
            $table->unsignedInteger('line_count');
            $table->char('payload_hash', 64);
            $table->string('idempotency_key', 100);
            $table->unsignedBigInteger('created_by');
            $table->timestamp('imported_at');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_commerce_settlement_batch_scope_id');
            $table->unique(
                ['tenant_id', 'workspace_id', 'provider', 'settlement_reference'],
                'fin_commerce_settlement_provider_ref_unique',
            );
            $table->unique(
                ['tenant_id', 'workspace_id', 'idempotency_key'],
                'fin_commerce_settlement_batch_idem_unique',
            );
            $table->foreign(['tenant_id', 'workspace_id'], 'fin_commerce_settlement_batch_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'fin_commerce_settlement_batch_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_commerce_settlement_batch_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(
                ['tenant_id', 'workspace_id', 'financial_account_id', 'period_end'],
                'fin_commerce_settlement_account_period_index',
            );
        });

        Schema::create('financial_commerce_settlement_lines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedInteger('line_number');
            $table->string('line_type', 20);
            $table->string('line_reference', 160)->nullable();
            $table->string('external_order_reference', 100)->nullable();
            $table->decimal('gross_amount', 20, 4);
            $table->decimal('discount_amount', 20, 4);
            $table->decimal('fee_amount', 20, 4);
            $table->decimal('refund_amount', 20, 4);
            $table->decimal('adjustment_amount', 20, 4);
            $table->decimal('net_amount', 20, 4);
            $table->char('fingerprint', 64);
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'batch_id'], 'fin_commerce_settlement_line_batch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_commerce_settlement_batches')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'id'], 'fin_commerce_settlement_line_scope_id');
            $table->unique(['tenant_id', 'workspace_id', 'batch_id', 'line_number'], 'fin_commerce_settlement_line_number_unique');
            $table->unique(['tenant_id', 'workspace_id', 'batch_id', 'fingerprint'], 'fin_commerce_settlement_line_fingerprint_unique');
            $table->index(['tenant_id', 'workspace_id', 'external_order_reference'], 'fin_commerce_settlement_line_order_ref_index');
        });

        Schema::create('financial_commerce_settlement_line_matches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('settlement_line_id');
            $table->string('source_type', 24);
            $table->unsignedBigInteger('sale_order_id')->nullable();
            $table->unsignedBigInteger('credit_note_id')->nullable();
            $table->unsignedBigInteger('credit_note_refund_id')->nullable();
            $table->string('source_reference', 100);
            $table->decimal('matched_amount', 20, 4);
            $table->unsignedBigInteger('matched_by');
            $table->timestamp('matched_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'batch_id'], 'fin_commerce_settlement_match_batch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_commerce_settlement_batches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'settlement_line_id'], 'fin_commerce_settlement_match_line_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_commerce_settlement_lines')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'sale_order_id'], 'fin_commerce_settlement_match_sale_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('operations_sales_orders')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_commerce_settlement_match_credit_note_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivable_credit_notes')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'credit_note_refund_id'], 'fin_commerce_settlement_match_refund_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_receivable_credit_note_refunds')->restrictOnDelete();
            $table->foreign('matched_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'settlement_line_id'], 'fin_commerce_settlement_match_line_unique');
            $table->index(['tenant_id', 'workspace_id', 'source_type', 'sale_order_id'], 'fin_commerce_settlement_match_sale_index');
            $table->index(['tenant_id', 'workspace_id', 'credit_note_id'], 'fin_commerce_settlement_match_credit_index');
        });

        Schema::create('financial_commerce_settlement_bank_matches', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('batch_id');
            $table->unsignedBigInteger('bank_transaction_id');
            $table->unsignedBigInteger('financial_account_id');
            $table->decimal('matched_amount', 20, 4);
            $table->char('currency', 3);
            $table->unsignedBigInteger('matched_by');
            $table->timestamp('matched_at');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'batch_id'], 'fin_commerce_settlement_bank_batch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_commerce_settlement_batches')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'fin_commerce_settlement_bank_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign('bank_transaction_id', 'fin_commerce_settlement_bank_transaction_fk')
                ->references('id')->on('financial_bank_transactions')->restrictOnDelete();
            $table->foreign('matched_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'batch_id'], 'fin_commerce_settlement_bank_batch_unique');
            $table->unique(['tenant_id', 'workspace_id', 'bank_transaction_id'], 'fin_commerce_settlement_bank_tx_unique');
        });

        foreach ([
            'financial_commerce_settlement_batches',
            'financial_commerce_settlement_lines',
            'financial_commerce_settlement_line_matches',
            'financial_commerce_settlement_bank_matches',
        ] as $tableName) {
            $trigger = str_replace('financial_', 'fin_', $tableName);
            if (DB::getDriverName() === 'sqlite') {
                DB::unprepared("CREATE TRIGGER {$trigger}_no_update BEFORE UPDATE ON {$tableName} BEGIN SELECT RAISE(ABORT, 'commerce settlement evidence is immutable'); END");
                DB::unprepared("CREATE TRIGGER {$trigger}_no_delete BEFORE DELETE ON {$tableName} BEGIN SELECT RAISE(ABORT, 'commerce settlement evidence is immutable'); END");
            } elseif (DB::getDriverName() === 'mysql') {
                DB::unprepared("CREATE TRIGGER {$trigger}_no_update BEFORE UPDATE ON {$tableName} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'commerce settlement evidence is immutable'");
                DB::unprepared("CREATE TRIGGER {$trigger}_no_delete BEFORE DELETE ON {$tableName} FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'commerce settlement evidence is immutable'");
            }
        }
    }

    public function down(): void
    {
        foreach ([
            'financial_commerce_settlement_batches',
            'financial_commerce_settlement_lines',
            'financial_commerce_settlement_line_matches',
            'financial_commerce_settlement_bank_matches',
        ] as $tableName) {
            if (Schema::hasTable($tableName) && DB::table($tableName)->exists()) {
                throw new RuntimeException(
                    'Commerce settlement evidence is immutable financial data; export and retain it before rollback.',
                );
            }
        }

        foreach ([
            'financial_commerce_settlement_batches',
            'financial_commerce_settlement_lines',
            'financial_commerce_settlement_line_matches',
            'financial_commerce_settlement_bank_matches',
        ] as $tableName) {
            $trigger = str_replace('financial_', 'fin_', $tableName);
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}_no_update");
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}_no_delete");
        }

        Schema::dropIfExists('financial_commerce_settlement_bank_matches');
        Schema::dropIfExists('financial_commerce_settlement_line_matches');
        Schema::dropIfExists('financial_commerce_settlement_lines');
        Schema::dropIfExists('financial_commerce_settlement_batches');
    }
};
