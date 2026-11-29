<?php

declare(strict_types=1);

use App\Domain\Shared\Api\Enums\ApiCallDirection;
use App\Domain\Shared\Api\Enums\ApiCallOutcome;
use App\Domain\Shared\Api\Models\ApiCall;
use App\Domain\Shared\Api\Models\ApiClient;
use App\Domain\Shared\Api\Models\ApiToken;
use App\Domain\Shared\Api\Support\ApiTokenFormat;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group(function (): void {
        Route::post('secrets', fn (): array => ['client_secret' => 'returned-secret', 'saved' => true])->middleware('log-bodies')->name('secrets');
        Route::post('notes', fn (): array => request()->validate(['title' => ['required', 'string']]))->name('notes');
        Route::get('failure', fn (): never => throw new RuntimeException('Database password is hunter2'))->name('failure');
    });
});

test('a successful call writes one inbound row with the API client, the token and the request', function (): void {
    $apiClient = ApiClient::factory()->anyIpAddress()->create(['name' => 'Billing']);
    $token = createApiToken($apiClient);

    $response = $this->withToken($token)
        ->withHeader('User-Agent', 'billing-sync/1.0')
        ->withHeader('X-Request-Id', 'trace-123')
        ->getJson('/api/v1/ping?page=2&token=leaked');

    $call = ApiCall::query()->sole();
    expect($call)
        ->direction->toBe(ApiCallDirection::Inbound)
        ->api_client_id->toBe($apiClient->id)
        ->api_client_name->toBe('Billing')
        ->api_token_id->toBe(ApiToken::query()->sole()->id)
        ->method->toBe('GET')
        ->url->toBe('/api/v1/ping')
        ->route_name->toBe('api.v1.ping')
        ->status->toBe(200)
        ->outcome->toBe(ApiCallOutcome::Ok)
        ->ip_address->toBe('127.0.0.1')
        ->user_agent->toBe('billing-sync/1.0')
        ->trace_id->toBe('trace-123')
        ->request_size->toBe(strlen('[]'))
        ->response_size->toBe(strlen((string) $response->getContent()))
        ->request_body->toBeNull()
        ->response_body->toBeNull()
        ->and($call->duration_ms)->toBeGreaterThanOrEqual(0);
});

test('each rejected call writes a row with the reason as its outcome', function (Closure $call, ApiCallOutcome $outcome, int $status): void {
    $call->call($this);

    expect(ApiCall::query()->sole())
        ->outcome->toBe($outcome)
        ->status->toBe($status);
})->with([
    'missing token' => [fn () => $this->getJson('/api/v1/ping'), ApiCallOutcome::MissingToken, 401],
    'invalid token' => [fn () => $this->withToken(ApiTokenFormat::generate())->getJson('/api/v1/ping'), ApiCallOutcome::InvalidToken, 401],
    'expired token' => [fn () => $this->withToken(createApiToken(state: ['expires_at' => now()->subMinute()]))->getJson('/api/v1/ping'), ApiCallOutcome::ExpiredToken, 401],
    'revoked token' => [fn () => $this->withToken(createApiToken(state: ['revoked_at' => now()]))->getJson('/api/v1/ping'), ApiCallOutcome::RevokedToken, 401],
    'disabled API client' => [fn () => $this->withToken(createApiToken(ApiClient::factory()->anyIpAddress()->disabled()->create()))->getJson('/api/v1/ping'), ApiCallOutcome::ClientDisabled, 403],
    'IP address not allowed' => [fn () => $this->withToken(createApiToken(ApiClient::factory()->create()))->getJson('/api/v1/ping'), ApiCallOutcome::IpNotAllowed, 403],
    'validation failed' => [fn () => $this->withToken(createApiToken())->postJson('/api/v1/notes'), ApiCallOutcome::ValidationFailed, 422],
    'unknown path' => [fn () => $this->withToken(createApiToken())->getJson('/api/v1/missing'), ApiCallOutcome::ClientError, 404],
    'path that is not valid UTF-8' => [fn () => $this->getJson('/api/v1/%ff'), ApiCallOutcome::ClientError, 400],
    'wrong method' => [fn () => $this->deleteJson('/api/v1/ping'), ApiCallOutcome::ClientError, 405],
    'unhandled exception' => [fn () => $this->withToken(createApiToken())->getJson('/api/v1/failure'), ApiCallOutcome::ServerError, 500],
]);

test('a call that goes over the rate limit of the API client writes a rate limited row', function (): void {
    $token = createApiToken(ApiClient::factory()->anyIpAddress()->create(['rate_limit_per_minute' => 1]));
    $this->withToken($token)->getJson('/api/v1/ping')->assertOk();

    $this->withToken($token)->getJson('/api/v1/ping')->assertTooManyRequests();

    expect(ApiCall::query()->latest('id')->first()?->outcome)->toBe(ApiCallOutcome::RateLimited);
});

test('a call with an expired or revoked token keeps the token and the API client in its row', function (array $state): void {
    $apiClient = ApiClient::factory()->anyIpAddress()->create();
    $token = createApiToken($apiClient, $state);

    $this->withToken($token)->getJson('/api/v1/ping');

    expect(ApiCall::query()->sole())
        ->api_client_id->toBe($apiClient->id)
        ->api_token_id->toBe(ApiToken::query()->sole()->id);
})->with([
    'expired' => [fn (): array => ['expires_at' => now()->subMinute()]],
    'revoked' => [fn (): array => ['revoked_at' => now()]],
]);

test('a call with a token of a deleted API client is rejected and keeps the API client and its name in its row', function (): void {
    $apiClient = ApiClient::factory()->anyIpAddress()->create(['name' => 'Billing']);
    $token = createApiToken($apiClient);
    $apiClient->delete();

    $this->withToken($token)->getJson('/api/v1/ping')->assertUnauthorized();

    expect(ApiCall::query()->sole())
        ->outcome->toBe(ApiCallOutcome::InvalidToken)
        ->api_client_id->toBe($apiClient->id)
        ->api_client_name->toBe('Billing')
        ->api_token_id->toBe(ApiToken::query()->sole()->id);
});

test('a call to an API path with percent-encoded letters writes a row with the route and the path as sent', function (): void {
    $this->withToken(createApiToken())->getJson('/%61pi/v1/ping')->assertOk();

    expect(ApiCall::query()->sole())
        ->route_name->toBe('api.v1.ping')
        ->url->toBe('/%61pi/v1/ping');
});

test('behind a trusted proxy, a call to an API path that is not valid UTF-8 stores the IP address from X-Forwarded-For', function (): void {
    config(['trustedproxy.proxies' => '10.0.0.0/8']);

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeader('X-Forwarded-For', '192.0.2.10')
        ->getJson('/api/v1/%ff');

    expect(ApiCall::query()->sole())
        ->status->toBe(400)
        ->ip_address->toBe('192.0.2.10');
});

test('a call with an unknown token writes a row without an API client', function (): void {
    $this->withToken(ApiTokenFormat::generate())->getJson('/api/v1/ping');

    expect(ApiCall::query()->sole())
        ->api_client_id->toBeNull()
        ->api_token_id->toBeNull();
});

test('a user agent with bytes that are not UTF-8 or NUL bytes is stored as valid UTF-8 without NUL bytes', function (): void {
    $this->withHeader('User-Agent', "bad\xff\0agent")->getJson('/api/v1/ping');

    expect(ApiCall::query()->sole()->user_agent)->toBe('bad?agent');
});

test('a route that opts in stores the masked bodies, and the Authorization header is never stored', function (): void {
    $token = createApiToken();

    $this->withToken($token)->postJson('/api/v1/secrets', ['password' => 'sent-secret', 'title' => 'Hello']);

    $call = ApiCall::query()->sole();
    expect($call->request_body)->toBe('{"password":"[hidden]","title":"Hello"}')
        ->and($call->response_body)->toBe('{"client_secret":"[hidden]","saved":true}')
        ->and(json_encode($call->getAttributes()))->not->toContain($token);
});

test('a route that does not opt in stores no bodies', function (): void {
    $token = createApiToken();

    $this->withToken($token)->postJson('/api/v1/notes', ['title' => 'Hello'])->assertOk();

    expect(ApiCall::query()->sole())
        ->request_body->toBeNull()
        ->response_body->toBeNull()
        ->request_size->toBe(strlen('{"title":"Hello"}'));
});

test('a multipart call stores the request size from the Content-Length header', function (): void {
    $token = createApiToken();

    $this->withToken($token)
        ->withHeader('Content-Length', '512000')
        ->post('/api/v1/notes', ['title' => 'Hello', 'file' => UploadedFile::fake()->create('report.pdf', 500)]);

    expect(ApiCall::query()->sole()->request_size)->toBe(512000);
});

test('a call without a numeric Content-Length header stores no request size', function (array $headers): void {
    $this->withHeaders($headers)->get('/api/v1/ping');

    expect(ApiCall::query()->sole()->request_size)->toBeNull();
})->with([
    'no header' => [[]],
    'not a number' => [['Content-Length' => 'abc']],
]);

test('a call with a Content-Length header above the integer range stores no request size', function (string $contentLength): void {
    $this->withHeader('Content-Length', $contentLength)->get('/api/v1/ping');

    expect(ApiCall::query()->sole()->request_size)->toBeNull();
})->with([
    '19 digits' => [str_repeat('9', 19)],
    '400 digits' => [str_repeat('9', 400)],
]);

test('a call to a web route writes no row', function (): void {
    $this->get('/')->assertOk();

    $this->assertDatabaseEmpty(ApiCall::class);
});

test('calls without a valid API token from one IP address in a minute write 20 rows and one row that counts the rest', function (): void {
    foreach (range(1, 25) as $ignored) {
        $this->getJson('/api/v1/ping');
    }

    $calls = ApiCall::query()->oldest('id')->get();
    expect($calls)->toHaveCount(21)
        ->and($calls->take(20)->pluck('call_count')->unique()->all())->toBe([1])
        ->and($calls->take(10)->pluck('status')->unique()->all())->toBe([401])
        ->and($calls->last())
        ->call_count->toBe(5)
        ->status->toBe(429);
});

test('the row that counts the calls without a valid API token keeps the time of the first counted call and updates to the time of the last', function (): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);
    $this->freezeTime();
    $this->getJson('/api/v1/ping');
    $this->getJson('/api/v1/ping');
    $this->travel(5)->seconds();
    $firstCounted = now()->toDateTimeString();
    $this->getJson('/api/v1/ping');
    $this->travel(10)->seconds();
    $this->getJson('/api/v1/ping');
    $this->travel(5)->seconds();
    $lastCounted = now()->toDateTimeString();

    $this->getJson('/api/v1/ping');

    $countRow = ApiCall::query()->latest('id')->first();
    expect(ApiCall::query()->count())->toBe(3)
        ->and($countRow?->call_count)->toBe(3)
        ->and($countRow?->created_at?->toDateTimeString())->toBe($firstCounted)
        ->and($countRow?->updated_at?->toDateTimeString())->toBe($lastCounted);
});

test('calls with an expired or revoked token are counted in one row after the limit', function (array $state): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);
    $token = createApiToken(state: $state);

    foreach (range(1, 4) as $ignored) {
        $this->withToken($token)->getJson('/api/v1/ping');
    }

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2]);
})->with([
    'expired' => [fn (): array => ['expires_at' => now()->subMinute()]],
    'revoked' => [fn (): array => ['revoked_at' => now()]],
]);

test('calls without an API token to a path without a route are counted in one row after the limit', function (): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);

    foreach (range(1, 4) as $ignored) {
        $this->getJson('/api/v1/missing')->assertNotFound();
    }

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2]);
});

test('calls with a valid API token each write their own row', function (Closure $call, int $status): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);

    $call->call($this);

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 1, 1])
        ->and(ApiCall::query()->latest('id')->first()?->status)->toBe($status);
})->with([
    'successful call' => [function (): void {
        $token = createApiToken();

        foreach (range(1, 4) as $ignored) {
            $this->withToken($token)->getJson('/api/v1/ping');
        }
    }, 200],
    'path without a route' => [function (): void {
        $token = createApiToken();

        foreach (range(1, 4) as $ignored) {
            $this->withToken($token)->getJson('/api/v1/missing');
        }
    }, 404],
    'disabled API client' => [function (): void {
        $token = createApiToken(ApiClient::factory()->anyIpAddress()->disabled()->create());

        foreach (range(1, 4) as $ignored) {
            $this->withToken($token)->getJson('/api/v1/ping');
        }
    }, 403],
    'IP address not allowed' => [function (): void {
        $token = createApiToken(ApiClient::factory()->create());

        foreach (range(1, 4) as $ignored) {
            $this->withToken($token)->getJson('/api/v1/ping');
        }
    }, 403],
    'over the rate limit of the API client' => [function (): void {
        $token = createApiToken(ApiClient::factory()->anyIpAddress()->create(['rate_limit_per_minute' => 1]));

        foreach (range(1, 4) as $ignored) {
            $this->withToken($token)->getJson('/api/v1/ping');
        }
    }, 429],
]);

test('a call with a valid API token from an IP address over the limit of failed authentications writes its own row', function (): void {
    config([
        'system.api_log.unauthenticated_rows_per_minute' => 2,
        'system.api.failed_authentication_per_minute' => 3,
    ]);
    $token = createApiToken();

    foreach (range(1, 4) as $ignored) {
        $this->getJson('/api/v1/ping');
    }

    $this->withToken($token)->getJson('/api/v1/ping')->assertTooManyRequests();

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2, 1]);
});

test('calls without a valid API token from two IP addresses are counted apart', function (): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);

    foreach (['192.0.2.10', '192.0.2.20'] as $ipAddress) {
        foreach (range(1, 4) as $ignored) {
            $this->withServerVariables(['REMOTE_ADDR' => $ipAddress])->getJson('/api/v1/ping');
        }
    }

    expect(ApiCall::query()->where('ip_address', '192.0.2.10')->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2])
        ->and(ApiCall::query()->where('ip_address', '192.0.2.20')->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2]);
});

test('after the minute, calls without a valid API token write their own rows again and the old count row stays as it was', function (): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);
    $this->freezeTime();

    foreach (range(1, 4) as $ignored) {
        $this->getJson('/api/v1/ping');
    }

    $countRow = ApiCall::query()->latest('id')->firstOrFail();
    $this->travel(61)->seconds();

    foreach (range(1, 3) as $ignored) {
        $this->getJson('/api/v1/ping');
    }

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2, 1, 1, 1])
        ->and($countRow->fresh())
        ->call_count->toBe(2)
        ->updated_at->toEqual($countRow->updated_at);
});

test('a call with a valid API token that the API rejects before authentication records the last use of the token', function (Closure $call): void {
    config(['system.api.failed_authentication_per_minute' => 1]);
    $this->freezeTime();
    $token = createApiToken();

    $call->call($this, $token);

    expect(ApiToken::query()->sole()->last_used_at?->toDateTimeString())->toBe(now()->toDateTimeString());
})->with([
    'path without a route' => [function (string $token): void {
        $this->withToken($token)->getJson('/api/v1/missing')->assertNotFound();
    }],
    'over the limit of failed authentications' => [function (string $token): void {
        $this->getJson('/api/v1/ping');
        $this->getJson('/api/v1/ping');
        $this->withToken($token)->getJson('/api/v1/ping')->assertTooManyRequests();
    }],
]);

test('a call with a valid API token to a path without a route writes a row without the token and the API client', function (): void {
    $this->withToken(createApiToken())->getJson('/api/v1/missing')->assertNotFound();

    expect(ApiCall::query()->sole())
        ->api_token_id->toBeNull()
        ->api_client_id->toBeNull();
});

test('the row that counts the calls without a valid API token keeps the path and the outcome of the first counted call', function (): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 2]);
    $this->getJson('/api/v1/ping');
    $this->getJson('/api/v1/ping');
    $this->getJson('/api/v1/missing')->assertNotFound();
    $this->withToken(ApiTokenFormat::generate())->getJson('/api/v1/ping')->assertUnauthorized();

    $this->getJson('/api/v1/ping');

    expect(ApiCall::query()->latest('id')->first())
        ->call_count->toBe(3)
        ->url->toBe('/api/v1/missing')
        ->outcome->toBe(ApiCallOutcome::ClientError)
        ->status->toBe(404);
});
