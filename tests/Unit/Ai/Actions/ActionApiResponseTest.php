<?php

namespace Tests\Unit\Ai\Actions;

use App\Ai\Actions\Http\ActionApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

class ActionApiResponseTest extends TestCase
{
    public function test_expected_api_errors_use_the_shared_contract_and_preserve_request_id(): void
    {
        $request = Request::create('/api/ai/v1/actions/example', 'GET');
        $request->attributes->set('ai_request_id', 'request-id-for-contract-test');

        $response = ActionApiResponse::exception($request, new AuthorizationException('Sensitive internal detail'));
        $payload = $response->getData(true);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertNull($payload['data']);
        $this->assertSame('request-id-for-contract-test', $payload['meta']['request_id']);
        $this->assertSame('forbidden', $payload['errors'][0]['code']);
        $this->assertStringNotContainsString('Sensitive internal detail', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function test_missing_resources_return_a_safe_not_found_envelope(): void
    {
        $request = Request::create('/api/ai/v1/actions/missing', 'GET');
        $response = ActionApiResponse::exception(
            $request,
            (new ModelNotFoundException)->setModel('AI action', ['private-id']),
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('not_found', $response->getData(true)['errors'][0]['code']);
        $this->assertStringNotContainsString('private-id', $response->getContent());
    }

    public function test_framework_http_not_found_errors_use_the_same_envelope(): void
    {
        $response = ActionApiResponse::exception(
            Request::create('/api/ai/v1/forms/missing', 'GET'),
            new NotFoundHttpException,
        );

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('not_found', $response->getData(true)['errors'][0]['code']);
    }

    public function test_validation_errors_keep_field_level_details_in_the_shared_envelope(): void
    {
        $response = ActionApiResponse::exception(
            Request::create('/api/ai/v1/actions', 'POST'),
            ValidationException::withMessages(['tool_key' => ['The selected tool is unavailable.']]),
        );
        $payload = $response->getData(true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame('validation_error', $payload['errors'][0]['code']);
        $this->assertSame('tool_key', $payload['errors'][0]['field']);
    }
}
