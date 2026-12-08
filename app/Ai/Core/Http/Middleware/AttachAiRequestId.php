<?php

namespace App\\Ai\\Core\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Str;
use Symfony\\Component\\HttpFoundation\\Response;

class AttachAiRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = (string) Str::uuid();
        $request->attributes->set('ai_request_id', $requestId);

        $response = $next($request);
        $response->headers->set('X-Correlation-Id', $requestId);

        return $response;
    }
}
