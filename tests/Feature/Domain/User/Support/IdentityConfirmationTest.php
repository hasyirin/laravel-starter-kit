<?php

declare(strict_types=1);

use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Support\IdentityConfirmation;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

test('a method of an enum that is not listed cannot record a confirmation', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);

    expect(fn (): mixed => IdentityConfirmation::record(SsoConfirmationMethod::Sso))->toThrow(
        LogicException::class,
        'A confirmation method must be a case of an enum in system.identity_confirmation.methods.',
    );

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a confirmation cannot be checked for a method of an enum that is not listed', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);

    expect(fn (): mixed => IdentityConfirmation::confirmed(SsoConfirmationMethod::Sso))->toThrow(
        LogicException::class,
        'A confirmation method must be a case of an enum in system.identity_confirmation.methods.',
    );
});

test('a recorded confirmation counts as a confirmation and as a confirmation by its own method only', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    expect(IdentityConfirmation::confirmed())->toBeTrue()
        ->and(IdentityConfirmation::confirmed(SsoConfirmationMethod::Sso))->toBeTrue()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeFalse()
        ->and(session('auth.password_confirmed_at'))->toBe(now()->unix());
});

test('a confirmation that Laravel wrote without a method counts as a confirmation by no method', function (): void {
    session()->put('auth.password_confirmed_at', now()->unix());

    expect(IdentityConfirmation::confirmed())->toBeTrue()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeFalse();
});

test('a confirmation past the timeout counts as no confirmation', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    expect(IdentityConfirmation::confirmed())->toBeFalse()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeFalse();
});

test('a fresh confirmation by one method does not renew the confirmation by another method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $this->travel(config()->integer('auth.password_timeout') - 1)->seconds();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    $this->travel(2)->seconds();

    expect(IdentityConfirmation::confirmed(SsoConfirmationMethod::Sso))->toBeFalse()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeTrue()
        ->and(IdentityConfirmation::confirmed())->toBeTrue();
});

test('a confirmation time that is not a whole number counts as no confirmation', function (): void {
    session()->put([
        'auth.password_confirmed_at' => (string) now()->unix(),
        'auth.identity_confirmed_at.password' => (string) now()->unix(),
    ]);

    expect(IdentityConfirmation::confirmed())->toBeFalse()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeFalse();
});

test('forgetting the confirmation clears the confirmation and the confirmation of each method', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    IdentityConfirmation::forget();

    expect(session()->has('auth.password_confirmed_at'))->toBeFalse()
        ->and(session()->has('auth.identity_confirmed_at'))->toBeFalse();
});
