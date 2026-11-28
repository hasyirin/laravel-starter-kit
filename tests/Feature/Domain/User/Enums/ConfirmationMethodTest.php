<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;

function confirmationMethodPasskey(User $user): void
{
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
}

test('a person with a password can confirm with the password', function (): void {
    expect(ConfirmationMethod::Password->available(User::factory()->create()))->toBeTrue();
});

test('a person without a password cannot confirm with a password', function (): void {
    $user = User::factory()->create();
    $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);

    expect(ConfirmationMethod::Password->available($user))->toBeFalse();
});

test('a person with a passkey can confirm with the passkey when passkeys are on', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $user = User::factory()->create();
    confirmationMethodPasskey($user);

    expect(ConfirmationMethod::Passkey->available($user))->toBeTrue();
});

test('a person without a passkey cannot confirm with a passkey', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);

    expect(ConfirmationMethod::Passkey->available(User::factory()->create()))->toBeFalse();
});

test('a passkey cannot confirm when passkeys are off', function (): void {
    $user = User::factory()->create();
    confirmationMethodPasskey($user);
    $this->disableFeature(Feature::Passkeys);

    expect(ConfirmationMethod::Passkey->available($user))->toBeFalse();
});

test('a passkey cannot confirm during impersonation', function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);
    $impersonator = User::factory()->create();
    confirmationMethodPasskey($impersonator);
    Impersonation::begin($impersonator, 'https://example.test/start');

    expect(ConfirmationMethod::Passkey->available($impersonator))->toBeFalse();
});
