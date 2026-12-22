<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\DataExchange\DataExportService;
use App\Services\DataExchange\DataImportService;
use App\Services\Loyalty\LoyaltyService;
use App\Services\Operations\SharedOperationsService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

final class PublicApiController extends Controller
{
    private function branchScopeUnavailable(Request $request): ?JsonResponse
    {
        if (! is_array($request->attributes->get('api_allowed_branch_ids'))) {
            return null;
        }

        return response()->json([
            'error' => [
                'code' => 'branch_scope_unsupported',
                'message' => 'این منبع هنوز محدوده شعبه‌ای ندارد؛ برای جلوگیری از افشای داده، دسترسی محدود به شعبه پذیرفته نمی‌شود.',
            ],
        ], Response::HTTP_FORBIDDEN);
    }

    public function parties(Request $request, int $workspace): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', Rule::in(['customer', 'supplier', 'both'])],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $query = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->when(filled($filters['type'] ?? null), fn ($q) => $q->whereIn('type', [$filters['type'], 'both']))
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status', $filters['status']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where(function ($nested) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $nested->where('name', 'like', $search)
                    ->orWhere('code', 'like', $search)
                    ->orWhere('phone', 'like', $search);
            }))
            ->orderBy('name');

        $perPage = (int) ($filters['per_page'] ?? 20);
        $rows = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => collect($rows->items())->map(static fn (object $party): array => [
                'id' => (int) $party->id,
                'code' => $party->code,
                'name' => $party->name,
                'type' => $party->type,
                'phone' => $party->phone,
                'email' => $party->email,
                'status' => $party->status,
                'created_at' => $party->created_at,
                'updated_at' => $party->updated_at,
            ]),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'links' => [
                'first' => $rows->url(1),
                'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(),
                'next' => $rows->nextPageUrl(),
            ],
        ]);
    }

    public function storeParty(Request $request, int $workspace, SharedOperationsService $operations): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['nullable', 'string', 'max:64'],
            'type' => ['required', Rule::in(['customer', 'supplier', 'both'])],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
        ]);

        $key = trim((string) $request->header('Idempotency-Key'));
        if ($key === '' || strlen($key) > 120 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $key)) {
            return response()->json([
                'error' => ['code' => 'idempotency_key_required', 'message' => 'برای ایجاد طرف‌حساب هدر Idempotency-Key معتبر الزامی است.'],
            ], Response::HTTP_BAD_REQUEST);
        }

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $token = $request->attributes->get('api_token');
        $payloadHash = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $result = DB::transaction(function () use ($request, $operations, $workspace, $data, $key, $tenantId, $token, $payloadHash): array {
            // Lock effective actor and Workspace access before the API token row;
            // ApiTokenService::revoke uses the same order before revoking it.
            $operations->lockApiPartyWriteContext($workspace, $request->user());

            $lockedToken = DB::table('api_tokens')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('id', (int) $token->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedToken || $lockedToken->revoked_at !== null
                || ($lockedToken->expires_at !== null && now()->greaterThanOrEqualTo($lockedToken->expires_at))) {
                return [
                    'status' => Response::HTTP_UNAUTHORIZED,
                    'body' => ['error' => ['code' => 'unauthenticated', 'message' => 'توکن API دیگر معتبر نیست.']],
                ];
            }

            DB::table('api_idempotency_keys')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('api_token_id', (int) $token->id)
                ->where('idempotency_key', $key)
                ->where('expires_at', '<=', now())
                ->delete();

            $existing = DB::table('api_idempotency_keys')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('api_token_id', (int) $token->id)
                ->where('idempotency_key', $key)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    return ['status' => 409, 'body' => ['error' => ['code' => 'idempotency_conflict', 'message' => 'این کلید قبلاً با اطلاعات متفاوت استفاده شده است.']]];
                }

                if ($existing->status === 'completed' && $existing->response_body !== null) {
                    return [
                        'status' => (int) ($existing->response_status ?? 200),
                        'body' => is_array($existing->response_body) ? $existing->response_body : (json_decode((string) $existing->response_body, true) ?: []),
                    ];
                }

                return ['status' => 409, 'body' => ['error' => ['code' => 'request_in_progress', 'message' => 'درخواست مشابه هنوز در حال پردازش است.']]];
            }

            $idempotencyId = (int) DB::table('api_idempotency_keys')->insertGetId([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspace,
                'api_token_id' => (int) $token->id,
                'idempotency_key' => $key,
                'payload_hash' => $payloadHash,
                'status' => 'processing',
                'expires_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $partyId = $operations->storeParty($workspace, $request->user(), $data);
            $body = [
                'data' => [
                    'id' => $partyId,
                    'name' => trim($data['name']),
                    'code' => filled($data['code'] ?? null) ? trim($data['code']) : null,
                    'type' => $data['type'],
                    'phone' => $data['phone'] ?? null,
                    'email' => $data['email'] ?? null,
                    'status' => 'active',
                ],
            ];

            DB::table('api_idempotency_keys')->where('id', $idempotencyId)->update([
                'status' => 'completed',
                'response_status' => 201,
                'response_body' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);

            return ['status' => 201, 'body' => $body];
        });

        return response()->json($result['body'], $result['status']);
    }

    public function updateParty(
        Request $request,
        int $workspace,
        int $party,
        SharedOperationsService $operations,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'type' => ['required', Rule::in(['customer', 'supplier', 'both'])],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'email' => ['sometimes', 'nullable', 'email', 'max:190'],
        ]);

        $operations->updateParty($workspace, $party, $request->user(), $data);

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $updated = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('id', $party)
            ->first(['id', 'code', 'name', 'type', 'phone', 'email', 'status', 'created_at', 'updated_at']);

        abort_unless($updated, 404);

        return response()->json([
            'data' => [
                'id' => (int) $updated->id,
                'code' => $updated->code,
                'name' => $updated->name,
                'type' => $updated->type,
                'phone' => $updated->phone,
                'email' => $updated->email,
                'status' => $updated->status,
                'created_at' => $updated->created_at,
                'updated_at' => $updated->updated_at,
            ],
        ]);
    }

    public function setPartyStatus(
        Request $request,
        int $workspace,
        int $party,
        SharedOperationsService $operations,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $operations->setPartyStatus($workspace, $party, $request->user(), $data['status']);

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $updated = DB::table('operations_parties')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('id', $party)
            ->first(['id', 'status']);

        abort_unless($updated, 404);

        return response()->json([
            'data' => [
                'id' => (int) $updated->id,
                'status' => (string) $updated->status,
            ],
        ]);
    }

    public function products(Request $request, int $workspace): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $query = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('status', $filters['status']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where(function ($nested) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $nested->where('name', 'like', $search)
                    ->orWhere('sku', 'like', $search)
                    ->orWhere('barcode', 'like', $search);
            }))
            ->orderBy('name');

        $perPage = (int) ($filters['per_page'] ?? 20);
        $rows = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => collect($rows->items())->map(static fn (object $product): array => [
                'id' => (int) $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'type' => $product->type,
                'unit' => $product->unit,
                'status' => $product->status,
                'track_inventory' => (bool) $product->track_inventory,
            ]),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'links' => [
                'first' => $rows->url(1),
                'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(),
                'next' => $rows->nextPageUrl(),
            ],
        ]);
    }

    public function enrollLoyaltyMember(
        Request $request,
        int $workspace,
        LoyaltyService $loyalty,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'party_id' => ['required', 'integer', 'min:1'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 120 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $idempotencyKey)) {
            return response()->json([
                'error' => [
                    'code' => 'idempotency_key_required',
                    'message' => 'هدر Idempotency-Key معتبر برای ثبت عضویت الزامی است.',
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $token = $request->attributes->get('api_token');
        $payloadHash = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $result = DB::transaction(function () use (
            $request,
            $loyalty,
            $workspace,
            $data,
            $idempotencyKey,
            $tenantId,
            $token,
            $payloadHash,
        ): array {
            // Stabilize actor and Workspace access before locking the API token.
            $loyalty->lockApiEnrollmentContext($workspace, $request->user());

            $lockedToken = DB::table('api_tokens')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('id', (int) $token->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedToken || $lockedToken->revoked_at !== null
                || ($lockedToken->expires_at !== null && now()->greaterThanOrEqualTo($lockedToken->expires_at))) {
                return [
                    'status' => Response::HTTP_UNAUTHORIZED,
                    'body' => ['error' => ['code' => 'unauthenticated', 'message' => 'توکن API دیگر معتبر نیست.']],
                ];
            }

            DB::table('api_idempotency_keys')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('api_token_id', (int) $token->id)
                ->where('idempotency_key', $idempotencyKey)
                ->where('expires_at', '<=', now())
                ->delete();

            $existing = DB::table('api_idempotency_keys')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('api_token_id', (int) $token->id)
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if (! hash_equals((string) $existing->payload_hash, $payloadHash)) {
                    return [
                        'status' => Response::HTTP_CONFLICT,
                        'body' => ['error' => ['code' => 'idempotency_conflict', 'message' => 'این کلید قبلاً با اطلاعات متفاوت استفاده شده است.']],
                    ];
                }

                if ($existing->status === 'completed' && $existing->response_body !== null) {
                    $body = is_array($existing->response_body)
                        ? $existing->response_body
                        : (json_decode((string) $existing->response_body, true) ?: []);

                    return [
                        'status' => (int) ($existing->response_status ?? Response::HTTP_CREATED),
                        'body' => $body,
                    ];
                }

                return [
                    'status' => Response::HTTP_CONFLICT,
                    'body' => ['error' => ['code' => 'request_in_progress', 'message' => 'درخواست مشابه هنوز در حال پردازش است.']],
                ];
            }

            $idempotencyId = (int) DB::table('api_idempotency_keys')->insertGetId([
                'tenant_id' => $tenantId,
                'workspace_id' => $workspace,
                'api_token_id' => (int) $token->id,
                'idempotency_key' => $idempotencyKey,
                'payload_hash' => $payloadHash,
                'status' => 'processing',
                'expires_at' => now()->addDays(7),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $membershipId = $loyalty->enroll(
                $workspace,
                (int) $data['party_id'],
                $request->user(),
            );

            $member = DB::table('loyalty_memberships')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('id', $membershipId)
                ->first(['id', 'party_id', 'member_number', 'status', 'joined_at']);

            if (! $member) {
                throw new \RuntimeException('Loyalty membership was not persisted after enrollment.');
            }

            $body = [
                'data' => [
                    'id' => (int) $member->id,
                    'party_id' => (int) $member->party_id,
                    'member_number' => (string) $member->member_number,
                    'status' => (string) $member->status,
                    'joined_at' => $member->joined_at,
                ],
            ];

            DB::table('api_idempotency_keys')
                ->where('tenant_id', $tenantId)
                ->where('workspace_id', $workspace)
                ->where('api_token_id', (int) $token->id)
                ->where('id', $idempotencyId)
                ->update([
                    'status' => 'completed',
                    'response_status' => Response::HTTP_CREATED,
                    'response_body' => json_encode($body, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);

            return ['status' => Response::HTTP_CREATED, 'body' => $body];
        });

        return response()->json($result['body'], $result['status']);
    }

    public function setLoyaltyMemberStatus(
        Request $request,
        int $workspace,
        int $membership,
        LoyaltyService $loyalty,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $loyalty->setMembershipStatus(
            $workspace,
            $membership,
            $request->user(),
            $data['status'],
        );

        $member = DB::table('loyalty_memberships')
            ->where('tenant_id', app(CurrentTenant::class)->require()->getKey())
            ->where('workspace_id', $workspace)
            ->where('id', $membership)
            ->first(['id', 'party_id', 'member_number', 'status']);

        abort_unless($member, 404);

        return response()->json([
            'data' => [
                'id' => (int) $member->id,
                'party_id' => (int) $member->party_id,
                'member_number' => (string) $member->member_number,
                'status' => (string) $member->status,
            ],
        ]);
    }

    public function loyaltyMembers(Request $request, int $workspace): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $query = DB::table('loyalty_memberships as memberships')
            ->join('operations_parties as parties', function ($join): void {
                $join->on('parties.id', '=', 'memberships.party_id')
                    ->on('parties.tenant_id', '=', 'memberships.tenant_id')
                    ->on('parties.workspace_id', '=', 'memberships.workspace_id');
            })
            ->leftJoin('loyalty_tiers as tiers', function ($join): void {
                $join->on('tiers.id', '=', 'memberships.tier_id')
                    ->on('tiers.tenant_id', '=', 'memberships.tenant_id')
                    ->on('tiers.workspace_id', '=', 'memberships.workspace_id');
            })
            ->where('memberships.tenant_id', $tenantId)
            ->where('memberships.workspace_id', $workspace)
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('memberships.status', $filters['status']))
            ->when(filled($filters['search'] ?? null), fn ($q) => $q->where(function ($nested) use ($filters): void {
                $search = '%'.$filters['search'].'%';
                $nested->where('memberships.member_number', 'like', $search)
                    ->orWhere('parties.name', 'like', $search)
                    ->orWhere('parties.code', 'like', $search);
            }))
            ->orderByDesc('memberships.id')
            ->select([
                'memberships.id',
                'memberships.party_id',
                'memberships.member_number',
                'memberships.status',
                'memberships.points_balance',
                'memberships.lifetime_points_earned',
                'memberships.lifetime_points_redeemed',
                'memberships.lifetime_spend',
                'memberships.joined_at',
                'memberships.created_at',
                'parties.name as party_name',
                'parties.code as party_code',
                'tiers.id as tier_id',
                'tiers.name as tier_name',
            ]);

        $rows = $query->paginate((int) ($filters['per_page'] ?? 20))->withQueryString();

        return response()->json([
            'data' => collect($rows->items())->map(static fn (object $member): array => [
                'id' => (int) $member->id,
                'party_id' => (int) $member->party_id,
                'party_name' => $member->party_name,
                'party_code' => $member->party_code,
                'member_number' => $member->member_number,
                'status' => $member->status,
                'points_balance' => (int) $member->points_balance,
                'lifetime_points_earned' => (int) $member->lifetime_points_earned,
                'lifetime_points_redeemed' => (int) $member->lifetime_points_redeemed,
                'lifetime_spend' => (string) $member->lifetime_spend,
                'tier' => $member->tier_id === null ? null : [
                    'id' => (int) $member->tier_id,
                    'name' => $member->tier_name,
                ],
                'joined_at' => $member->joined_at,
                'created_at' => $member->created_at,
            ]),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'links' => [
                'first' => $rows->url(1),
                'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(),
                'next' => $rows->nextPageUrl(),
            ],
        ]);
    }

    public function loyaltyMemberLedger(Request $request, int $workspace, int $membership): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $membershipExists = DB::table('loyalty_memberships')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('id', $membership)
            ->exists();

        abort_unless($membershipExists, 404);

        $rows = DB::table('loyalty_points_ledger')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('membership_id', $membership)
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('occurred_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('occurred_at', '<=', $filters['to']))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 20))
            ->withQueryString();

        return response()->json([
            'data' => collect($rows->items())->map(static fn (object $entry): array => [
                'id' => (int) $entry->id,
                'entry_type' => $entry->entry_type,
                'points_delta' => (int) $entry->points_delta,
                'balance_after' => (int) $entry->balance_after,
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id === null ? null : (int) $entry->source_id,
                'reverses_entry_id' => $entry->reverses_entry_id === null ? null : (int) $entry->reverses_entry_id,
                'expires_at' => $entry->expires_at,
                'occurred_at' => $entry->occurred_at,
            ]),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'links' => [
                'first' => $rows->url(1),
                'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(),
                'next' => $rows->nextPageUrl(),
            ],
        ]);
    }

    public function storeProduct(
        Request $request,
        int $workspace,
        SharedOperationsService $operations,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'barcode' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'attributes' => ['nullable', 'array', 'max:20'],
            'attributes.*' => ['nullable', 'string', 'max:100'],
            'type' => ['required', Rule::in(['product', 'service'])],
            'unit' => ['required_without:unit_id', 'nullable', 'string', 'max:32'],
            'unit_id' => ['required_without:unit', 'nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'track_inventory' => ['sometimes', 'boolean'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 100 || ! preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey)) {
            return response()->json([
                'error' => [
                    'code' => 'idempotency_key_required',
                    'message' => 'هدر Idempotency-Key معتبر برای ایجاد کالا الزامی است.',
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($data['type'] === 'service' && ($data['track_inventory'] ?? false)) {
            throw ValidationException::withMessages([
                'track_inventory' => 'خدمت نباید موجودی داشته باشد.',
            ]);
        }

        $data['idempotency_key'] = $idempotencyKey;
        $productId = $operations->storeProduct($workspace, $request->user(), $data);
        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $product = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('id', $productId)
            ->first();

        abort_unless($product, 404);

        return response()->json([
            'data' => [
                'id' => (int) $product->id,
                'sku' => (string) $product->sku,
                'barcode' => $product->barcode,
                'name' => (string) $product->name,
                'description' => $product->description,
                'type' => (string) $product->type,
                'unit' => (string) $product->unit,
                'unit_id' => (int) $product->unit_id,
                'category_id' => $product->category_id === null ? null : (int) $product->category_id,
                'attributes' => is_array($product->attributes)
                    ? $product->attributes
                    : (json_decode((string) $product->attributes, true) ?: []),
                'track_inventory' => (bool) $product->track_inventory,
                'status' => (string) $product->status,
                'revision' => (int) ($product->revision ?? 1),
                'created_at' => $product->created_at,
                'updated_at' => $product->updated_at,
            ],
        ], Response::HTTP_CREATED);
    }

    public function updateProduct(
        Request $request,
        int $workspace,
        int $product,
        SharedOperationsService $operations,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'barcode' => ['nullable', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:180'],
            'description' => ['nullable', 'string', 'max:5000'],
            'attributes' => ['nullable', 'array', 'max:20'],
            'attributes.*' => ['string', 'max:100'],
            'type' => ['required', Rule::in(['product', 'service'])],
            'unit' => ['required_without:unit_id', 'nullable', 'string', 'max:32'],
            'unit_id' => ['required_without:unit', 'nullable', 'integer', 'min:1'],
            'category_id' => ['nullable', 'integer', 'min:1'],
            'track_inventory' => ['required', 'boolean'],
            'expected_revision' => ['required', 'integer', 'min:1'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 100 || ! preg_match('/^[A-Za-z0-9._:-]{16,100}$/', $idempotencyKey)) {
            return response()->json([
                'error' => [
                    'code' => 'idempotency_key_required',
                    'message' => 'هدر Idempotency-Key معتبر برای ویرایش کالا الزامی است.',
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        if ($data['type'] === 'service' && ($data['track_inventory'] ?? false)) {
            throw ValidationException::withMessages([
                'track_inventory' => 'خدمت نباید موجودی داشته باشد.',
            ]);
        }

        $data['idempotency_key'] = $idempotencyKey;
        $operations->updateProduct($workspace, $product, $request->user(), $data);

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $updated = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('id', $product)
            ->first();

        abort_unless($updated, 404);

        return response()->json([
            'data' => [
                'id' => (int) $updated->id,
                'sku' => (string) $updated->sku,
                'barcode' => $updated->barcode,
                'name' => (string) $updated->name,
                'description' => $updated->description,
                'type' => (string) $updated->type,
                'unit' => (string) $updated->unit,
                'unit_id' => (int) $updated->unit_id,
                'category_id' => $updated->category_id === null ? null : (int) $updated->category_id,
                'attributes' => is_array($updated->attributes)
                    ? $updated->attributes
                    : (json_decode((string) $updated->attributes, true) ?: []),
                'track_inventory' => (bool) $updated->track_inventory,
                'status' => (string) $updated->status,
                'revision' => (int) ($updated->revision ?? 1),
                'created_at' => $updated->created_at,
                'updated_at' => $updated->updated_at,
            ],
        ]);
    }

    public function setProductStatus(
        Request $request,
        int $workspace,
        int $product,
        SharedOperationsService $operations,
    ): JsonResponse {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ]);

        $operations->setProductStatus($workspace, $product, $request->user(), $data['status']);

        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $updated = DB::table('operations_products')
            ->where('tenant_id', $tenantId)
            ->where('workspace_id', $workspace)
            ->where('id', $product)
            ->first(['id', 'status', 'revision']);

        abort_unless($updated, 404);

        return response()->json([
            'data' => [
                'id' => (int) $updated->id,
                'status' => (string) $updated->status,
                'revision' => (int) ($updated->revision ?? 1),
            ],
        ]);
    }

    public function sales(Request $request, int $workspace): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['draft', 'posted', 'partially_returned', 'returned'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tenantId = app(CurrentTenant::class)->require()->getKey();
        $query = DB::table('operations_sales_orders')
            ->where('operations_sales_orders.tenant_id', $tenantId)
            ->where('operations_sales_orders.workspace_id', $workspace)
            ->join('operations_warehouses', function ($join): void {
                $join->on('operations_warehouses.id', '=', 'operations_sales_orders.warehouse_id')
                    ->on('operations_warehouses.tenant_id', '=', 'operations_sales_orders.tenant_id')
                    ->on('operations_warehouses.workspace_id', '=', 'operations_sales_orders.workspace_id');
            })
            ->when(is_array($request->attributes->get('api_allowed_branch_ids')), fn ($q) => $q->whereIn('operations_warehouses.branch_id', $request->attributes->get('api_allowed_branch_ids')))
            ->when(filled($filters['status'] ?? null), fn ($q) => $q->where('operations_sales_orders.status', $filters['status']))
            ->when(filled($filters['from'] ?? null), fn ($q) => $q->whereDate('operations_sales_orders.created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn ($q) => $q->whereDate('operations_sales_orders.created_at', '<=', $filters['to']))
            ->orderByDesc('operations_sales_orders.id')
            ->select('operations_sales_orders.*');

        $perPage = (int) ($filters['per_page'] ?? 20);
        $rows = $query->paginate($perPage)->withQueryString();

        return response()->json([
            'data' => collect($rows->items())->map(static fn (object $sale): array => [
                'id' => (int) $sale->id,
                'number' => $sale->number,
                'status' => $sale->status,
                'total_amount' => (string) $sale->total_amount,
                'currency' => $sale->currency,
                'created_at' => $sale->created_at,
                'posted_at' => $sale->posted_at,
            ]),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'links' => [
                'first' => $rows->url(1),
                'last' => $rows->url($rows->lastPage()),
                'prev' => $rows->previousPageUrl(),
                'next' => $rows->nextPageUrl(),
            ],
        ]);
    }

    public function createImport(Request $request, int $workspace, DataImportService $imports): JsonResponse
    {
        $resourceKeys = array_keys($imports->resourceCatalog());
        $data = $request->validate([
            'resource_key' => ['required', 'string', Rule::in($resourceKeys)],
            'file' => ['required', 'file', 'mimes:csv,txt,xlsx', 'max:10240'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 120 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $idempotencyKey)) {
            return response()->json([
                'error' => [
                    'code' => 'idempotency_key_required',
                    'message' => 'هدر Idempotency-Key معتبر برای بارگذاری فایل الزامی است.',
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        $importId = $imports->upload(
            $workspace,
            $request->user(),
            $data['file'],
            $data['resource_key'],
            $idempotencyKey,
        );
        $status = $imports->apiStatus($workspace, $importId, $request->user());

        return response()->json([
            'data' => [
                'id' => $importId,
                'status' => $status['data']->status,
                'resource_key' => $status['data']->resource_key,
                'status_url' => url('/api/v1/workspaces/'.$workspace.'/imports/'.$importId),
                'preview_url' => url('/api/v1/workspaces/'.$workspace.'/imports/'.$importId.'/preview'),
                'mapping_url' => url('/api/v1/workspaces/'.$workspace.'/imports/'.$importId.'/mapping'),
            ],
        ], Response::HTTP_ACCEPTED);
    }

    public function updateImportMapping(Request $request, int $workspace, int $import, DataImportService $imports): JsonResponse
    {
        $data = $request->validate([
            'mapping' => ['required', 'array', 'min:1', 'max:20'],
            'mapping.*' => ['required', 'string', 'max:180'],
            'duplicate_policy' => ['required', Rule::in(['skip', 'update', 'reject'])],
        ]);

        $imports->updateMapping(
            $workspace,
            $import,
            $request->user(),
            $data['mapping'],
            $data['duplicate_policy'],
        );

        return response()->json([
            'data' => [
                'id' => $import,
                'status' => 'validating',
                'status_url' => url('/api/v1/workspaces/'.$workspace.'/imports/'.$import),
            ],
        ], Response::HTTP_ACCEPTED);
    }

    public function importPreview(Request $request, int $workspace, int $import, DataImportService $imports): JsonResponse
    {
        return response()->json($imports->apiPreview($workspace, $import, $request->user()));
    }

    public function importStatus(Request $request, int $workspace, int $import, DataImportService $imports): JsonResponse
    {
        return response()->json($imports->apiStatus($workspace, $import, $request->user()));
    }

    public function confirmImport(Request $request, int $workspace, int $import, DataImportService $imports): JsonResponse
    {
        $imports->confirm($workspace, $import, $request->user());

        return response()->json([
            'data' => [
                'id' => $import,
                'status' => 'queued',
                'status_url' => url('/api/v1/workspaces/'.$workspace.'/imports/'.$import),
            ],
        ], Response::HTTP_ACCEPTED);
    }

    public function createExport(Request $request, int $workspace, DataExportService $exports): JsonResponse
    {
        $resourceKeys = array_keys($exports->resourceCatalog());
        $data = $request->validate([
            'resource_key' => ['required', 'string', Rule::in($resourceKeys)],
            'format' => ['required', Rule::in(['csv', 'xlsx'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'max:32'],
            'branch_id' => ['nullable', 'integer', 'min:1'],
            'search' => ['nullable', 'string', 'max:120'],
            'columns' => ['nullable', 'array', 'max:40'],
            'columns.*' => ['required', 'string', 'max:80'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 120 || ! preg_match('/^[A-Za-z0-9._:-]+$/', $idempotencyKey)) {
            return response()->json([
                'error' => [
                    'code' => 'idempotency_key_required',
                    'message' => 'هدر Idempotency-Key معتبر برای درخواست خروجی الزامی است.',
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        $exportId = $exports->create(
            $workspace,
            $request->user(),
            $data['resource_key'],
            $data['format'],
            [
                'from' => $data['from'] ?? null,
                'to' => $data['to'] ?? null,
                'status' => $data['status'] ?? null,
                'branch_id' => $data['branch_id'] ?? null,
                'search' => $data['search'] ?? null,
            ],
            $data['columns'] ?? [],
            $idempotencyKey,
        );

        $status = $exports->apiStatus($workspace, $exportId, $request->user());

        return response()->json([
            'data' => [
                ...$status['data'],
                'status_url' => url('/api/v1/workspaces/'.$workspace.'/exports/'.$exportId),
            ],
        ], Response::HTTP_ACCEPTED);
    }

    public function exportStatus(Request $request, int $workspace, int $export, DataExportService $exports): JsonResponse
    {
        return response()->json($exports->apiStatus($workspace, $export, $request->user()));
    }

    public function downloadExport(Request $request, int $workspace, int $export, DataExportService $exports): BinaryFileResponse
    {
        $path = $exports->download($workspace, $export, $request->user());
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return response()->download($path, 'lenya-api-export-'.$export.'.'.$extension, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
