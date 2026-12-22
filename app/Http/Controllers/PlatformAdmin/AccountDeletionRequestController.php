<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\Growth\GrowthAuditLog;
use App\Models\User;
use App\Services\Growth\PlatformAdminAuthorization;
use App\Services\Identity\AccountDeletionEligibility;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountDeletionRequestController extends Controller
{
    public function __construct(
        private readonly PlatformAdminAuthorization $platformAdmins,
        private readonly AccountDeletionEligibility $eligibility,
    ) {}

    public function index(Request $request): Response
    {
        $actorId = (int) $request->user()->getAuthIdentifier();
        $this->platformAdmins->assertEnabled($actorId);

        $requests = AccountDeletionRequest::query()
            ->with(['user:id,name,email'])
            ->whereNotNull('user_id')
            ->whereIn('status', AccountDeletionRequest::reviewableStatuses())
            ->orderBy('requested_at')
            ->limit(100)
            ->get()
            ->map(function (AccountDeletionRequest $deletionRequest): array {
                $subject = $deletionRequest->user;

                return [
                    'public_id' => $deletionRequest->public_id,
                    'status' => $deletionRequest->status,
                    'reason_code' => $deletionRequest->reason_code,
                    'requested_at' => $deletionRequest->requested_at?->toIso8601String(),
                    'user' => $subject === null ? null : [
                        'id' => $subject->getKey(),
                        'name' => $subject->name,
                        'email' => $subject->email,
                    ],
                    'blockers' => $subject === null
                        ? ['account_missing' => true]
                        : $this->eligibility->blockers($subject),
                ];
            })
            ->values();

        return Inertia::render('admin/identity/deletion-requests/index', [
            'requests' => $requests,
        ]);
    }

    public function update(Request $request, string $publicId): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in([
                AccountDeletionRequest::STATUS_NEEDS_RESOLUTION,
                AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION,
                AccountDeletionRequest::STATUS_REJECTED,
            ])],
            'decision_code' => ['required', Rule::in([
                'owner_transfer_required',
                'membership_review_required',
                'retention_review_required',
                'identity_verification_required',
                'not_eligible',
                'request_rejected',
                'ready_for_self_service_deletion',
            ])],
        ]);

        $nextStatus = (string) $validated['status'];
        $decisionCode = (string) $validated['decision_code'];
        $needsResolutionCodes = [
            'owner_transfer_required',
            'membership_review_required',
            'retention_review_required',
            'identity_verification_required',
        ];

        if (
            ($nextStatus === AccountDeletionRequest::STATUS_NEEDS_RESOLUTION
                && ! in_array($decisionCode, $needsResolutionCodes, true))
            || ($nextStatus === AccountDeletionRequest::STATUS_REJECTED
                && ! in_array($decisionCode, ['not_eligible', 'request_rejected'], true))
            || ($nextStatus === AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION
                && $decisionCode !== 'ready_for_self_service_deletion')
        ) {
            throw ValidationException::withMessages([
                'decision_code' => 'The selected decision code does not match the requested status.',
            ]);
        }

        $userId = AccountDeletionRequest::query()
            ->where('public_id', $publicId)
            ->value('user_id');

        abort_unless($userId !== null, 404);

        $adminId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use (
            $publicId,
            $userId,
            $adminId,
            $nextStatus,
            $decisionCode,
        ): void {
            $this->platformAdmins->assertEnabled($adminId, true);

            $subject = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $deletionRequest = AccountDeletionRequest::query()
                ->where('public_id', $publicId)
                ->where('user_id', $userId)
                ->whereIn('status', AccountDeletionRequest::reviewableStatuses())
                ->lockForUpdate()
                ->firstOrFail();

            if ($nextStatus === AccountDeletionRequest::STATUS_APPROVED_FOR_DELETION) {
                $blockers = array_keys(array_filter($this->eligibility->blockers($subject)));

                if ($blockers !== []) {
                    throw ValidationException::withMessages([
                        'status' => 'Account deletion is not eligible while these data relationships remain: '.implode(', ', $blockers),
                    ]);
                }
            }

            $before = [
                'status' => $deletionRequest->status,
                'decision_code' => $deletionRequest->decision_code,
            ];

            $deletionRequest->forceFill([
                'status' => $nextStatus,
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
                'decision_code' => $decisionCode,
            ])->save();

            GrowthAuditLog::query()->create([
                'actor_id' => $adminId,
                'action' => 'identity.account_deletion_request_reviewed',
                'subject_type' => AccountDeletionRequest::class,
                'subject_id' => $deletionRequest->getKey(),
                'before' => $before,
                'after' => [
                    'status' => $nextStatus,
                    'decision_code' => $decisionCode,
                    'subject_user_id' => $subject->getKey(),
                ],
                'ip_address' => request()->ip(),
                'request_id' => request()->header('X-Request-Id'),
            ]);
        }, 3);

        Log::notice('security.identity.account_deletion_request_reviewed', [
            'admin_id' => (string) $adminId,
            'request_id' => $publicId,
            'status' => $nextStatus,
            'decision_code' => $decisionCode,
            'ip_address' => $request->ip(),
        ]);

        return to_route('admin.identity.deletion-requests.index');
    }
}
