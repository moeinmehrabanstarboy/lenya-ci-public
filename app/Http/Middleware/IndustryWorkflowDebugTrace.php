<?php

namespace App\\Http\\Middleware;

use Closure;
use Illuminate\\Http\\Request;
use Symfony\\Component\\HttpFoundation\\Response;

final class IndustryWorkflowDebugTrace
{
    public function handle(Request $request, Closure $next): Response
    {
        fwrite(STDERR, "ROUTE-TRACE 1 middleware entered\\n");
        $response = $next($request);
        fwrite(STDERR, "ROUTE-TRACE 2 middleware returned ".$response->getStatusCode()."\\n");

        return $response;
    }
}
