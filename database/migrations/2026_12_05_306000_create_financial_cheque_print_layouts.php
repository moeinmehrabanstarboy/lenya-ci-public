<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_cheque_print_layouts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->string('template_name', 80)->default('قالب پیش‌فرض چک');
            $table->string('paper_size', 12)->default('A4');
            $table->string('header_text', 180)->nullable();
            $table->string('footer_text', 500)->nullable();
            $table->boolean('show_branch')->default(true);
            $table->boolean('show_bank_account')->default(true);
            $table->boolean('show_reference')->default(true);
            $table->boolean('show_notes')->default(true);
            $table->boolean('show_status_history')->default(true);
            $table->boolean('show_holder_history')->default(true);
            $table->boolean('show_settlement_allocations')->default(true);
            $table->boolean('show_reversals')->default(true);
            $table->boolean('show_bank_reconciliation')->default(true);
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id'], 'fin_cheque_print_layout_workspace_fk')
                ->references(['tenant_id', 'id'])
                ->on('workspaces')
                ->restrictOnDelete();
            $table->foreign('created_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign('updated_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->unique(['tenant_id', 'workspace_id'], 'fin_cheque_print_layout_workspace_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_cheque_print_layouts');
    }
};
