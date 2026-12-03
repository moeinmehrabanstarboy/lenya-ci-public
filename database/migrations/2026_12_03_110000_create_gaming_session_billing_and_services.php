<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gaming_catalog_services', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->string('code', 40);
            $table->string('name', 120);
            $table->string('category', 40);
            $table->string('unit_name', 24)->default('عدد');
            $table->decimal('unit_price', 20, 4);
            $table->char('currency', 3);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_catalog_services_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'code'], 'gaming_catalog_services_code_unique');
            $table->foreign(['tenant_id', 'workspace_id'], 'gaming_catalog_services_workspace_fk')
                ->references(['tenant_id', 'id'])->on('workspaces')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id'], 'gaming_catalog_services_branch_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])->on('branches')->restrictOnDelete();
            $table->foreign('created_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'is_active', 'category'], 'gaming_catalog_services_list_index');
        });

        Schema::create('gaming_session_services', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('service_id');
            $table->string('service_name_snapshot', 120);
            $table->string('category_snapshot', 40);
            $table->string('unit_name_snapshot', 24);
            $table->decimal('quantity', 20, 4);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->char('currency', 3);
            $table->string('idempotency_key', 64);
            $table->char('payload_hash', 64);
            $table->unsignedBigInteger('added_by');
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_session_services_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'idempotency_key'], 'gaming_session_services_idempotency_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_services_session_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_sessions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'service_id'], 'gaming_session_services_catalog_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_catalog_services')->restrictOnDelete();
            $table->foreign('added_by')->references('id')->on('users')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_services_session_index');
        });

        Schema::create('gaming_session_bills', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('session_id');
            $table->string('bill_number', 80);
            $table->char('currency', 3);
            $table->decimal('time_amount', 20, 4);
            $table->decimal('services_amount', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->decimal('paid_amount', 20, 4)->default(0);
            $table->string('status', 20)->default('open');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_session_bills_scope_id_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_bills_session_unique');
            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'bill_number'], 'gaming_session_bills_number_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_bills_session_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_sessions')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'status'], 'gaming_session_bills_status_index');
        });

        Schema::create('gaming_session_bill_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('branch_id');
            $table->unsignedBigInteger('session_id');
            $table->unsignedBigInteger('bill_id');
            $table->unsignedBigInteger('service_item_id')->nullable();
            $table->string('line_type', 20);
            $table->string('description', 180);
            $table->decimal('quantity', 20, 4);
            $table->decimal('unit_price', 20, 4);
            $table->decimal('total_amount', 20, 4);
            $table->char('currency', 3);
            $table->timestamps();

            $table->unique(['tenant_id', 'workspace_id', 'branch_id', 'id'], 'gaming_session_bill_items_scope_id_unique');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'session_id'], 'gaming_session_bill_items_session_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_sessions')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'bill_id'], 'gaming_session_bill_items_bill_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_session_bills')->restrictOnDelete();
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'service_item_id'], 'gaming_session_bill_items_service_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_session_services')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'bill_id'], 'gaming_session_bill_items_bill_index');
        });

        Schema::table('gaming_session_payments', function (Blueprint $table): void {
            $table->dropUnique('gaming_session_payments_session_unique');
            $table->unsignedBigInteger('bill_id')->nullable()->after('session_id');
            $table->foreign(['tenant_id', 'workspace_id', 'branch_id', 'bill_id'], 'gaming_session_payments_bill_fk')
                ->references(['tenant_id', 'workspace_id', 'branch_id', 'id'])->on('gaming_session_bills')->restrictOnDelete();
            $table->index(['tenant_id', 'workspace_id', 'branch_id', 'bill_id', 'paid_at'], 'gaming_session_payments_bill_date_index');
        });

        $compareAmounts = static function (string $left, string $right): int {
            [$leftWhole, $leftFraction] = array_pad(explode('.', $left, 2), 2, '');
            [$rightWhole, $rightFraction] = array_pad(explode('.', $right, 2), 2, '');
            $leftWhole = ltrim($leftWhole, '0') ?: '0';
            $rightWhole = ltrim($rightWhole, '0') ?: '0';
            if (strlen($leftWhole) !== strlen($rightWhole)) {
                return strlen($leftWhole) <=> strlen($rightWhole);
            }
            $wholeComparison = strcmp($leftWhole, $rightWhole);
            if ($wholeComparison !== 0) {
                return $wholeComparison <=> 0;
            }

            return strcmp(str_pad($leftFraction, 4, '0'), str_pad($rightFraction, 4, '0')) <=> 0;
        };

        DB::table('gaming_sessions')
            ->where('status', 'completed')
            ->whereNotNull('charge_amount')
            ->orderBy('id')
            ->chunkById(100, function ($sessions): void {
                foreach ($sessions as $session) {
                    $payment = DB::table('gaming_session_payments')
                        ->where('tenant_id', $session->tenant_id)
                        ->where('workspace_id', $session->workspace_id)
                        ->where('branch_id', $session->branch_id)
                        ->where('session_id', $session->id)
                        ->first();

                    $paidAmount = $payment ? (string) $payment->amount : '0.0000';
                    $totalAmount = (string) $session->charge_amount;
                    $billId = (int) DB::table('gaming_session_bills')->insertGetId([
                        'tenant_id' => $session->tenant_id,
                        'workspace_id' => $session->workspace_id,
                        'branch_id' => $session->branch_id,
                        'session_id' => $session->id,
                        'bill_number' => 'GS-'.$session->id,
                        'currency' => $session->currency_snapshot,
                        'time_amount' => $totalAmount,
                        'services_amount' => '0.0000',
                        'total_amount' => $totalAmount,
                        'paid_amount' => $paidAmount,
                        'status' => $compareAmounts($paidAmount, $totalAmount) >= 0 ? 'settled' : ($compareAmounts($paidAmount, '0.0000') > 0 ? 'partial' : 'open'),
                        'revision' => 1,
                        'created_at' => $session->ended_at ?? $session->updated_at,
                        'updated_at' => $session->updated_at,
                    ]);

                    DB::table('gaming_session_bill_items')->insert([
                        'tenant_id' => $session->tenant_id,
                        'workspace_id' => $session->workspace_id,
                        'branch_id' => $session->branch_id,
                        'session_id' => $session->id,
                        'bill_id' => $billId,
                        'service_item_id' => null,
                        'line_type' => 'time',
                        'description' => 'بسته زمانی نشست',
                        'quantity' => '1.0000',
                        'unit_price' => $totalAmount,
                        'total_amount' => $totalAmount,
                        'currency' => $session->currency_snapshot,
                        'created_at' => $session->ended_at ?? $session->updated_at,
                        'updated_at' => $session->updated_at,
                    ]);

                    if ($payment) {
                        DB::table('gaming_session_payments')
                            ->where('id', $payment->id)
                            ->update(['bill_id' => $billId]);
                    }
                }
            });
    }

    public function down(): void
    {
        if (DB::table('gaming_session_bills')->exists()
            || DB::table('gaming_session_services')->exists()
            || DB::table('gaming_session_payments')->whereNotNull('bill_id')->exists()) {
            throw new \RuntimeException(
                'Gaming session bills or service records exist; export and reconcile them before rolling back this migration.'
            );
        }

        Schema::table('gaming_session_payments', function (Blueprint $table): void {
            $table->dropForeign('gaming_session_payments_bill_fk');
            $table->dropIndex('gaming_session_payments_bill_date_index');
            $table->dropColumn('bill_id');
            $table->unique(['tenant_id', 'workspace_id', 'session_id'], 'gaming_session_payments_session_unique');
        });

        Schema::dropIfExists('gaming_session_bill_items');
        Schema::dropIfExists('gaming_session_bills');
        Schema::dropIfExists('gaming_session_services');
        Schema::dropIfExists('gaming_catalog_services');
    }
};
