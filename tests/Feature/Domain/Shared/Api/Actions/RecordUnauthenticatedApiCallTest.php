<?php

declare(strict_types=1);

use App\Domain\Shared\Api\Actions\RecordUnauthenticatedApiCall;
use App\Domain\Shared\Api\Models\ApiCall;

beforeEach(function (): void {
    config(['system.api_log.unauthenticated_rows_per_minute' => 1]);
});

function recordUnauthenticatedApiCall(): void
{
    RecordUnauthenticatedApiCall::make()->execute('192.0.2.10', fn (): ApiCall => ApiCall::factory()->create(['ip_address' => '192.0.2.10']));
}

test('when the cached id of the count row is gone, the next call writes a new row and counts from there', function (): void {
    recordUnauthenticatedApiCall();
    recordUnauthenticatedApiCall();
    cache()->forget('api-log-unauthenticated-row|192.0.2.10');

    recordUnauthenticatedApiCall();
    recordUnauthenticatedApiCall();

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 1, 2]);
});

test('when the count row was deleted, the next call writes a new row and counts from there', function (Closure $delete): void {
    recordUnauthenticatedApiCall();
    recordUnauthenticatedApiCall();
    $delete(ApiCall::query()->latest('id')->firstOrFail());

    recordUnauthenticatedApiCall();
    recordUnauthenticatedApiCall();

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 2]);
})->with([
    'deleted' => [fn (ApiCall $apiCall): ?bool => $apiCall->delete()],
    'force deleted' => [fn (ApiCall $apiCall): ?bool => $apiCall->forceDelete()],
]);

test('calls without an IP address share one count', function (): void {
    RecordUnauthenticatedApiCall::make()->execute(null, fn (): ApiCall => ApiCall::factory()->create(['ip_address' => null]));
    RecordUnauthenticatedApiCall::make()->execute(null, fn (): ApiCall => ApiCall::factory()->create(['ip_address' => null]));
    RecordUnauthenticatedApiCall::make()->execute(null, fn (): ApiCall => ApiCall::factory()->create(['ip_address' => null]));

    expect(ApiCall::query()->oldest('id')->pluck('call_count')->all())->toBe([1, 2]);
});
