<?php

namespace App\Http\Controllers\PlatformAdmin;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Services\Identity\ReviewAccountDeletionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class AccountDeletionRequestController extends Controller
{
    public function index(): Response
    {
        $requests = AccountDeletionRequest::query()
            ->with(['user:id,name,email', 'reviewer:id,name', 'events.actor:id,name'])
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status = 'in_review' THEN 1 ELSE 2 END")
            ->orderByDesc('requested_at')
            ->paginate(50)
            ->through(static fn (AccountDeletionRequest $request): array => [
                'id' => (int) $request->getKey(),
                'userId' => $request->user_id === null ? null : (int) $request->user_id,
                'userName' => $request->user?->name,
                'userEmail' => $request->user?->email,
                'status' => (string) $request->status,
                'requestedAt' => $request->requested_at?->toIso8601String(),
                'reviewStartedAt' => $request->review_started_at?->toIso8601String(),
                'reviewedAt' => $request->reviewed_at?->toIso8601String(),
                'reviewerName' => $request->reviewer?->name,
                'reviewNote' => $request->review_note,
                'events' => $request->events->map(static fn ($event): array => [
                    'id' => (int) $event->getKey(),
                    'eventKey' => (string) $event->event_key,
                    'fromStatus' => $event->from_status,
                    'toStatus' => (string) $event->to_status,
                    'actorName' => $event->actor?->name,
                    'note' => $event->note,
                    'createdAt' => $event->created_at?->toIso8601String(),
                ])->all(),
            ]);

        return Inertia::render('admin/account-deletion-requests/index', [
            'requests' => $requests,
        ]);
    }

    public function review(
        Request $request,
        AccountDeletionRequest $deletionRequest,
        ReviewAccountDeletionRequest $reviewer,
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => ['required', 'in:in_review,rejected,approved_for_manual_processing'],
            'review_note' => ['nullable', 'string', 'max:2000'],
        ]);

        if (
            in_array($validated['decision'], ['rejected', 'approved_for_manual_processing'], true)
            && trim((string) ($validated['review_note'] ?? '')) === ''
        ) {
            throw ValidationException::withMessages([
                'review_note' => 'برای رد یا تأیید مرحله دستی، ثبت توضیح بررسی الزامی است.',
            ]);
        }

        $reviewer->execute(
            $deletionRequest,
            $request->user(),
            $validated['decision'],
            $validated['review_note'] ?? null,
        );

        return back()->with('status', 'account-deletion-request-reviewed');
    }
}
