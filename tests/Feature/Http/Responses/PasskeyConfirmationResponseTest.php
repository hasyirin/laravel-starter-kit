<?php

declare(strict_types=1);

use App\Http\Responses\PasskeyConfirmationResponse;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse as PasskeyConfirmationResponseContract;

test('the passkey confirmation response is the kit response', function (): void {
    expect(resolve(PasskeyConfirmationResponseContract::class))->toBeInstanceOf(PasskeyConfirmationResponse::class);
});
