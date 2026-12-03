<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hospitality_reservations', function (Blueprint $table): void {
            $table->decimal('subtotal_amount', 20, 4)->default(0)->after('total_amount');
            $table->decimal('tax_rate', 7, 4)->default(0)->after('subtotal_amount');
            $table->decimal('tax_amount', 20, 4)->default(0)->after('tax_rate');
            $table->decimal('deposit_amount', 20, 4)->default(0)->after('tax_amount');
            $table->unsignedBigInteger('deposit_financial_account_id')->nullable()->after('deposit_amount');
            $table->unsignedBigInteger('deposit_ledger_entry_id')->nullable()->after('deposit_financial_account_id');
            $table->decimal('penalty_amount', 20, 4)->default(0)->after('deposit_ledger_entry_id');
            $table->unsignedBigInteger('penalty_ledger_entry_id')->nullable()->after('penalty_amount');
            $table->decimal('deposit_refundable_amount', 20, 4)->default(0)->after('penalty_ledger_entry_id');

            $table->foreign(['tenant_id', 'workspace_id', 'deposit_financial_account_id'], 'hosp_reservation_deposit_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'deposit_ledger_entry_id'], 'hosp_reservation_deposit_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'penalty_ledger_entry_id'], 'hosp_reservation_penalty_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status', 'deposit_amount'], 'hosp_reservation_deposit_index');
        });

        DB::table('hospitality_reservations')->update([
            'subtotal_amount' => DB::raw('total_amount'),
            'tax_rate' => '0.0000',
            'tax_amount' => '0.0000',
            'deposit_amount' => '0.0000',
            'penalty_amount' => '0.0000',
            'deposit_refundable_amount' => '0.0000',
        ]);

        Schema::table('hospitality_folios', function (Blueprint $table): void {
            $table->decimal('subtotal_amount', 20, 4)->default(0)->after('total_amount');
            $table->decimal('tax_amount', 20, 4)->default(0)->after('subtotal_amount');
            $table->decimal('deposit_applied', 20, 4)->default(0)->after('paid_amount');
            $table->timestamp('recognized_at')->nullable()->after('settled_at');
            $table->unsignedBigInteger('recognition_ledger_entry_id')->nullable()->after('recognized_at');
            $table->foreign(['tenant_id', 'workspace_id', 'recognition_ledger_entry_id'], 'hosp_folio_recognition_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
        });

        DB::table('hospitality_folios')->update([
            'subtotal_amount' => DB::raw('total_amount'),
            'tax_amount' => '0.0000',
            'deposit_applied' => '0.0000',
        ]);

        Schema::table('hospitality_folio_items', function (Blueprint $table): void {
            $table->decimal('subtotal_amount', 20, 4)->default(0)->after('unit_amount');
            $table->decimal('tax_rate', 7, 4)->default(0)->after('subtotal_amount');
            $table->decimal('tax_amount', 20, 4)->default(0)->after('tax_rate');
        });

        DB::table('hospitality_folio_items')->update([
            'subtotal_amount' => DB::raw('total_amount'),
            'tax_rate' => '0.0000',
            'tax_amount' => '0.0000',
        ]);

        Schema::create('hospitality_folio_payments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('folio_id');
            $table->string('payment_type', 24);
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->unsignedBigInteger('financial_account_id')->nullable();
            $table->unsignedBigInteger('ledger_entry_id');
            $table->string('idempotency_key', 100);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'folio_id'], 'hosp_folio_payments_folio_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('hospitality_folios')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'financial_account_id'], 'hosp_folio_payments_account_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('financial_accounts')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'ledger_entry_id'], 'hosp_folio_payments_ledger_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('ledger_entries')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'hosp_folio_payments_idempotency_unique');
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'folio_id', 'created_at'], 'hosp_folio_payments_folio_index');
        });
    }

    public function down(): void
    {
        $reservationFinancialHistory = DB::table('hospitality_reservations')
            ->where(function ($query): void {
                $query->where('tax_rate', '>', 0)
                    ->orWhere('tax_amount', '>', 0)
                    ->orWhere('deposit_amount', '>', 0)
                    ->orWhere('penalty_amount', '>', 0)
                    ->orWhereNotNull('deposit_ledger_entry_id')
                    ->orWhereNotNull('penalty_ledger_entry_id');
            })
            ->exists();

        $folioFinancialHistory = DB::table('hospitality_folios')
            ->where(function ($query): void {
                $query->where('tax_amount', '>', 0)
                    ->orWhere('deposit_applied', '>', 0)
                    ->orWhereNotNull('recognition_ledger_entry_id');
            })
            ->exists();

        $folioItemTaxHistory = DB::table('hospitality_folio_items')
            ->where(function ($query): void {
                $query->where('tax_rate', '>', 0)
                    ->orWhere('tax_amount', '>', 0);
            })
            ->exists();

        if (DB::table('hospitality_folio_payments')->exists()
            || $reservationFinancialHistory
            || $folioFinancialHistory
            || $folioItemTaxHistory) {
            throw new \\RuntimeException(
                'Hospitality deposit, tax, penalty or payment history exists; export and reconcile it before rollback.'
            );
        }

        Schema::dropIfExists('hospitality_folio_payments');

        Schema::table('hospitality_folio_items', function (Blueprint $table): void {
            $table->dropColumn(['subtotal_amount', 'tax_rate', 'tax_amount']);
        });

        Schema::table('hospitality_folios', function (Blueprint $table): void {
            $table->dropForeign('hosp_folio_recognition_ledger_fk');
            $table->dropColumn(['subtotal_amount', 'tax_amount', 'deposit_applied', 'recognized_at', 'recognition_ledger_entry_id']);
        });

        Schema::table('hospitality_reservations', function (Blueprint $table): void {
            $table->dropIndex('hosp_reservation_deposit_index');
            $table->dropForeign('hosp_reservation_deposit_account_fk');
            $table->dropForeign('hosp_reservation_deposit_ledger_fk');
            $table->dropForeign('hosp_reservation_penalty_ledger_fk');
            $table->dropColumn([
                'subtotal_amount',
                'tax_rate',
                'tax_amount',
                'deposit_amount',
                'deposit_financial_account_id',
                'deposit_ledger_entry_id',
                'penalty_amount',
                'penalty_ledger_entry_id',
                'deposit_refundable_amount',
            ]);
        });
    }
};
