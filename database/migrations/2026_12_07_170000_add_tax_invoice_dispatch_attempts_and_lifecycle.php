<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_invoice_outbox', function (Blueprint $table): void {
            $table->uuid('dispatch_lease_token')->nullable()->after('attempts');
            $table->timestamp('dispatch_locked_until')->nullable()->after('dispatch_lease_token');
            $table->timestamp('next_attempt_at')->nullable()->after('dispatch_locked_until');
            $table->unsignedSmallInteger('max_attempts')->default(5)->after('next_attempt_at');
            $table->timestamp('dead_lettered_at')->nullable()->after('max_attempts');
            $table->string('lifecycle_kind', 16)->default('original')->after('dead_lettered_at');
            $table->unsignedBigInteger('related_submission_id')->nullable()->after('lifecycle_kind');
            $table->string('official_subject_code', 8)->nullable()->after('related_submission_id');

            $table->unique('dispatch_lease_token', 'tax_outbox_lease_token_unique');
            $table->index(['status', 'next_attempt_at', 'dispatch_locked_until'], 'tax_outbox_retry_claim_index');
            $table->foreign(['tenant_id', 'workspace_id', 'related_submission_id'], 'tax_outbox_related_submission_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('tax_invoice_outbox')
                ->restrictOnDelete();
        });

        Schema::create('tax_invoice_submission_attempts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('attempt_uuid')->unique();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('workspace_id');
            $table->unsignedBigInteger('submission_id');
            $table->unsignedSmallInteger('attempt_number');
            $table->string('status', 24)->default('claimed');
            $table->uuid('lease_token')->unique();
            $table->string('request_trace_id', 100)->nullable()->unique();
            $table->string('provider_tracking_id', 120)->nullable();
            $table->string('provider_confirmation_reference_id', 120)->nullable();
            $table->char('payload_hash', 64);
            $table->text('request_fingerprint')->nullable();
            $table->string('response_code', 80)->nullable();
            $table->string('error_code', 80)->nullable();
            $table->string('error_message', 500)->nullable();
            $table->timestamp('available_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamps();

            $table->foreign(['tenant_id', 'workspace_id', 'submission_id'], 'tax_attempt_submission_fk')
                ->references(['tenant_id', 'workspace_id', 'id'])
                ->on('tax_invoice_outbox')
                ->restrictOnDelete();
            $table->unique(['tenant_id', 'workspace_id', 'submission_id', 'attempt_number'], 'tax_attempt_number_unique');
            $table->index(['tenant_id', 'workspace_id', 'submission_id', 'status'], 'tax_attempt_history_index');
            $table->index(['status', 'available_at', 'lease_expires_at'], 'tax_attempt_recovery_index');
            $table->index(['tenant_id', 'workspace_id', 'request_trace_id'], 'tax_attempt_trace_scope_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_invoice_submission_attempts');

        $foreignKey = Schema::getConnection()->getDriverName() === 'sqlite'
            ? ['tenant_id', 'workspace_id', 'related_submission_id']
            : 'tax_outbox_related_submission_fk';

        Schema::table('tax_invoice_outbox', function (Blueprint $table) use ($foreignKey): void {
            $table->dropForeign($foreignKey);
            $table->dropUnique('tax_outbox_lease_token_unique');
            $table->dropIndex('tax_outbox_retry_claim_index');
            $table->dropColumn([
                'dispatch_lease_token',
                'dispatch_locked_until',
                'next_attempt_at',
                'max_attempts',
                'dead_lettered_at',
                'lifecycle_kind',
                'related_submission_id',
                'official_subject_code',
            ]);
        });
    }
};
