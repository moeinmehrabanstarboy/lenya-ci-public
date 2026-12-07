<?php

namespace App\Services\Tax;

use App\Models\Workspace;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class MarkTaxInvoiceAttemptDispatched
{
    public function __construct(private readonly CurrentTenant $currentTenant) {}

    /** Persist the outbound trace before the HTTP request is made. */
    public function execute(
        Workspace $workspace,
        string $attemptUuid,
        string $leaseToken,
        string $requestTraceId,
        string $requestFingerprint,
    ): void {
        if (! Str::isUuid($attemptUuid) || trim($requestTraceId) === '' || strlen($requestTraceId) > 100
            || preg_match('/^[a-f0-9]{64}$/i', $requestFingerprint) !== 1) {
            throw new InvalidArgumentException('Dispatch trace metadata is invalid.');
        }

        $tenant = $this->currentTenant->require();
        DB::transaction(function () use ($tenant, $workspace, $attemptUuid, $leaseToken, $requestTraceId, $requestFingerprint): void {
            $lockedWorkspace = Workspace::query()->where('tenant_id', $tenant->getKey())
                ->whereKey($workspace->getKey())->lockForUpdate()->firstOrFail();
            $attempt = DB::table('tax_invoice_submission_attempts')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('attempt_uuid', $attemptUuid)
                ->lockForUpdate()->first();

            if (! $attempt || ! hash_equals((string) $attempt->lease_token, $leaseToken)
                || $attempt->status !== 'claimed' || $attempt->lease_expires_at === null
                || now()->greaterThanOrEqualTo($attempt->lease_expires_at)) {
                throw new RuntimeException('The dispatch attempt is not owned by this active worker.');
            }

            $submission = DB::table('tax_invoice_outbox')->where('tenant_id', $tenant->getKey())
                ->where('workspace_id', $lockedWorkspace->getKey())->where('id', $attempt->submission_id)
                ->lockForUpdate()->first();
            if (! $submission || ! hash_equals((string) $submission->dispatch_lease_token, $leaseToken)
                || ! hash_equals((string) $submission->payload_hash, (string) $attempt->payload_hash)) {
                throw new RuntimeException('The dispatch lease no longer matches the outbox snapshot.');
            }

            DB::table('tax_invoice_submission_attempts')->where('id', $attempt->id)->update([
                'status' => 'dispatching',
                'request_trace_id' => $requestTraceId,
                'request_fingerprint' => $requestFingerprint,
                'dispatched_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }
}
