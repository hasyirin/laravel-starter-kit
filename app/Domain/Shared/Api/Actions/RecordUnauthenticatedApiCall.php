<?php

declare(strict_types=1);

namespace App\Domain\Shared\Api\Actions;

use App\Domain\Shared\Api\Models\ApiCall;
use App\Domain\Shared\Common\Concerns\Actions\Actionable;
use Closure;
use Illuminate\Support\Facades\RateLimiter;

class RecordUnauthenticatedApiCall
{
    use Actionable;

    /**
     * @param  Closure(): ApiCall  $record
     */
    public function execute(?string $ipAddress, Closure $record): void
    {
        $key = 'api-log-unauthenticated|'.$ipAddress;
        $calls = RateLimiter::hit($key);

        if ($calls <= config()->integer('system.api_log.unauthenticated_rows_per_minute')) {
            $record();

            return;
        }

        $rowKey = 'api-log-unauthenticated-row|'.$ipAddress;
        $rowId = cache()->get($rowKey);

        if ($rowId !== null && ApiCall::query()->whereKey($rowId)->increment('call_count') > 0) {
            return;
        }

        cache()->put($rowKey, $record()->id, RateLimiter::availableIn($key));
    }
}
