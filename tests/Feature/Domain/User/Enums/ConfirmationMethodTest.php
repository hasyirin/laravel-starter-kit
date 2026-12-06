<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use PragmaRX\Google2FA\Google2FA;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
});

function confirmationMethodPasskey(User $user): void
{
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);
}

function confirmationMethodTwoFactor(User $user, bool $confirmed = true): void
{
    $user->forceFill([
        'two_factor_secret' => encrypt(resolve(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
        'two_factor_confirmed_at' => $confirmed ? now() : null,
    ])->save();
}

test('the kit methods come in the order password, two-factor code, passkey', function (): void {
    expect(ConfirmationMethod::cases())->toBe([ConfirmationMethod::Password, ConfirmationMethod::TwoFactor, ConfirmationMethod::Passkey]);
});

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

test('a person with confirmed two-factor authentication can confirm with a two-factor code', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = User::factory()->create();
    confirmationMethodTwoFactor($user);

    expect(ConfirmationMethod::TwoFactor->available($user))->toBeTrue();
});

test('a person without two-factor authentication cannot confirm with a two-factor code', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    expect(ConfirmationMethod::TwoFactor->available(User::factory()->create()))->toBeFalse();
});

test('a person who has not confirmed the setup of two-factor authentication cannot confirm with a two-factor code when the setup needs a confirmation', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = User::factory()->create();
    confirmationMethodTwoFactor($user, confirmed: false);

    expect(ConfirmationMethod::TwoFactor->available($user))->toBeFalse();
});

test('a person with two-factor authentication can confirm with a two-factor code when the setup needs no confirmation', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => false]);
    $user = User::factory()->create();
    confirmationMethodTwoFactor($user, confirmed: false);

    expect(ConfirmationMethod::TwoFactor->available($user))->toBeTrue();
});

test('a two-factor code cannot confirm when two-factor authentication is off', function (): void {
    $user = User::factory()->create();
    confirmationMethodTwoFactor($user);
    $this->disableFeature(Feature::TwoFactorAuthentication);

    expect(ConfirmationMethod::TwoFactor->available($user))->toBeFalse();
});

test('during impersonation the two-factor authentication of the impersonator decides the two-factor code method', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $impersonator = User::factory()->create();
    confirmationMethodTwoFactor($impersonator);
    $user = User::factory()->create();
    Impersonation::begin($impersonator, 'https://example.test/start');
    $this->actingAs($user);

    expect(ConfirmationMethod::TwoFactor->available(Impersonation::personAtBrowser()))->toBeTrue()
        ->and(ConfirmationMethod::TwoFactor->available($user))->toBeFalse();
});

test('the password is not available when the person can use a method in password_unless', function (): void {
    config()->set('system.identity_confirmation.password_unless', [SsoConfirmationMethod::Sso]);

    expect(ConfirmationMethod::Password->available(User::factory()->create()))->toBeFalse();
});

test('the password stays when the person can use no method in password_unless', function (): void {
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::TwoFactor, ConfirmationMethod::Passkey]);

    expect(ConfirmationMethod::Password->available(User::factory()->create()))->toBeTrue();
});

test('the password is not available when the person has confirmed two-factor authentication and password_unless lists the two-factor code', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::TwoFactor]);
    $user = User::factory()->create();
    confirmationMethodTwoFactor($user);

    expect(ConfirmationMethod::Password->available($user))->toBeFalse();
});

test('password_unless that lists the password itself is refused', function (): void {
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::Password]);

    expect(fn (): bool => ConfirmationMethod::Password->available(User::factory()->create()))->toThrow(
        LogicException::class,
        'system.identity_confirmation.password_unless cannot list the password.',
    );
});

test('password_unless that lists a method of an enum that is not listed, or no method, is refused', function (mixed $entry): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', [$entry]);

    expect(fn (): bool => ConfirmationMethod::Password->available(User::factory()->create()))->toThrow(
        LogicException::class,
        'system.identity_confirmation.password_unless must list cases of the enums in system.identity_confirmation.methods.',
    );
})->with([
    'a method of an enum that is not listed' => [SsoConfirmationMethod::Sso],
    'an enum class instead of a case' => [ConfirmationMethod::class],
    'a value instead of a case' => ['two_factor'],
]);
