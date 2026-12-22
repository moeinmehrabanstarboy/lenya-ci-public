<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Integrations\WebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class PublicWebhookController extends Controller
{
    private function apiTokenId(Request $request): ?int
    {
        $token = $request->attributes->get('api_token');

        return is_object($token) && isset($token->id) ? (int) $token->id : null;
    }

    private function branchScopeUnavailable(Request $request): ?JsonResponse
    {
        if (! is_array($request->attributes->get('api_allowed_branch_ids'))) {
            return null;
        }

        return response()->json([
            'error' => [
                'code' => 'branch_scope_unsupported',
                'message' => 'مدیریت Webhook در سطح کل فضای کاری است و برای توکن محدود به شعبه در دسترس نیست.',
            ],
        ], 403);
    }

    public function index(Request $request, int $workspace, WebhookService $webhooks): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        return response()->json([
            'data' => $webhooks->dashboard($workspace, $request->user()),
        ]);
    }

    public function store(Request $request, int $workspace, WebhookService $webhooks): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:500', 'url'],
            'events' => ['required', 'array', 'min:1', 'max:10'],
            'events.*' => ['required', 'string', Rule::in(WebhookService::EVENTS)],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:6'],
            'timeout_seconds' => ['required', 'integer', 'min:3', 'max:30'],
        ]);

        $created = $webhooks->createEndpoint($workspace, $request->user(), $data, $this->apiTokenId($request));

        return response()->json([
            'data' => [
                'id' => $created['id'],
                'name' => trim($data['name']),
                'url' => trim($data['url']),
                'events' => array_values(array_unique($data['events'])),
                'signing_secret' => $created['secret'],
                'secret_displayed_once' => true,
            ],
        ], 201);
    }

    public function activate(Request $request, int $workspace, int $endpoint, WebhookService $webhooks): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $webhooks->enableEndpoint($workspace, $endpoint, $request->user(), $this->apiTokenId($request));

        return response()->json(['data' => ['id' => $endpoint, 'is_active' => true]]);
    }

    public function rotateSecret(Request $request, int $workspace, int $endpoint, WebhookService $webhooks): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $rotated = $webhooks->rotateSigningSecret($workspace, $endpoint, $request->user(), $this->apiTokenId($request));

        return response()->json([
            'data' => [
                'id' => $rotated['id'],
                'signing_secret' => $rotated['secret'],
                'secret_displayed_once' => true,
            ],
        ]);
    }

    public function destroy(Request $request, int $workspace, int $endpoint, WebhookService $webhooks): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $webhooks->disableEndpoint($workspace, $endpoint, $request->user(), $this->apiTokenId($request));

        return response()->json(['data' => ['id' => $endpoint, 'is_active' => false]]);
    }

    public function retry(Request $request, int $workspace, int $delivery, WebhookService $webhooks): JsonResponse
    {
        if ($denied = $this->branchScopeUnavailable($request)) {
            return $denied;
        }

        $webhooks->retry($workspace, $delivery, $request->user(), $this->apiTokenId($request));

        return response()->json(['data' => ['id' => $delivery, 'status' => 'queued']], 202);
    }
}
