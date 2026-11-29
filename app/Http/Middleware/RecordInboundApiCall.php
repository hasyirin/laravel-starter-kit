<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Shared\Api\Actions\RecordApiCall;
use App\Domain\Shared\Api\Actions\RecordUnauthenticatedApiCall;
use App\Domain\Shared\Api\Enums\ApiCallDirection;
use App\Domain\Shared\Api\Enums\ApiCallOutcome;
use App\Domain\Shared\Api\Guards\ApiTokenGuard;
use App\Domain\Shared\Api\Models\ApiCall;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordInboundApiCall
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if (! str_starts_with($request->decodedPath(), 'api/')) {
            return;
        }

        /** @var ApiTokenGuard $guard */
        $guard = auth()->guard('api');
        // Read these before check(). For a call that skipped AuthenticateApiClient, check() sets the token and the failure, so the row would not keep what the request saw.
        $outcome = $this->outcome($request, $response, $guard);
        $durationMs = (int) round((microtime(true) - (float) $request->server('REQUEST_TIME_FLOAT')) * 1000);
        $apiToken = $guard->token();
        $apiClient = $apiToken->apiClient ?? $apiToken?->apiClient()->withTrashed()->first();
        $responseBody = $response->getContent();
        $logsBodies = $request->attributes->getBoolean(LogApiCallBodies::class);

        $record = fn (): ApiCall => RecordApiCall::make()->execute(
            direction: ApiCallDirection::Inbound,
            method: str($request->method())->substr(0, 10)->value(),
            url: $request->getPathInfo(),
            outcome: $outcome,
            durationMs: $durationMs,
            status: $response->getStatusCode(),
            apiClient: $apiClient,
            apiToken: $apiToken,
            routeName: $request->route()?->getName(),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
            requestSize: $this->requestSize($request),
            responseSize: is_string($responseBody) ? strlen($responseBody) : null,
            requestBody: $logsBodies ? $request->getContent() : null,
            responseBody: $logsBodies && is_string($responseBody) ? $responseBody : null,
        );

        if ($guard->check()) {
            $record();

            return;
        }

        RecordUnauthenticatedApiCall::make()->execute($request->ip(), $record);
    }

    private function outcome(Request $request, Response $response, ApiTokenGuard $guard): ApiCallOutcome
    {
        $outcome = $request->attributes->get(ApiCallOutcome::class);

        if ($outcome instanceof ApiCallOutcome) {
            return $outcome;
        }

        return $guard->failure() ?? ApiCallOutcome::fromStatus($response->getStatusCode());
    }

    private function requestSize(Request $request): ?int
    {
        $contentLength = $request->header('Content-Length');

        if (! is_string($contentLength) || ! ctype_digit($contentLength) || strlen($contentLength) > 18) {
            return null;
        }

        return (int) $contentLength;
    }
}
