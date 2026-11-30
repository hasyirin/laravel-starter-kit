<?php

declare(strict_types=1);

use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\Impersonation;
use Tests\Fixtures\Enums\ClashingConfirmationMethod;
use Tests\Fixtures\Enums\DottedConfirmationMethod;
use Tests\Fixtures\Enums\Priority;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

function confirmingUserWithoutPassword(): User
{
    $user = User::factory()->create();
    $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);

    return $user;
}

test('the config of the app lists the confirmation methods of the kit without a clash', function (): void {
    expect(ConfirmationMethods::all()->all())->toMatchArray([
        'passkey' => ConfirmationMethod::Passkey,
        'password' => ConfirmationMethod::Password,
    ]);
});

test('the methods of an app enum keep their place in the config order', function (): void {
    config()->set('system.identity_confirmation.methods', [SsoConfirmationMethod::class, ConfirmationMethod::class]);

    expect(ConfirmationMethods::all()->all())->toBe([
        'sso' => SsoConfirmationMethod::Sso,
        'passkey' => ConfirmationMethod::Passkey,
        'password' => ConfirmationMethod::Password,
    ]);
});

test('a stored value finds its confirmation method, and an unknown value finds none', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    expect(ConfirmationMethods::tryFind('sso'))->toBe(SsoConfirmationMethod::Sso)
        ->and(ConfirmationMethods::tryFind('password'))->toBe(ConfirmationMethod::Password)
        ->and(ConfirmationMethods::tryFind('retired'))->toBeNull();
});

test('two listed confirmation enums with one value are refused with both cases and the value', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, ClashingConfirmationMethod::class]);

    expect(fn (): mixed => ConfirmationMethods::all())->toThrow(
        LogicException::class,
        'The cases '.ConfirmationMethod::class.'::Password and '.ClashingConfirmationMethod::class.'::Password in system.identity_confirmation.methods share the value [password].',
    );
});

test('a confirmation method with a dot in its value is refused with the case and the value', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, DottedConfirmationMethod::class]);

    expect(fn (): mixed => ConfirmationMethods::all())->toThrow(
        InvalidArgumentException::class,
        'The confirmation method '.DottedConfirmationMethod::class.'::Sso has the value [sso.google]. A confirmation method value cannot hold a dot, because it is part of a session key.',
    );
});

test('a config entry that is not a confirmation method enum is refused', function (mixed $entry): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, $entry]);

    expect(fn (): mixed => ConfirmationMethods::all())->toThrow(InvalidArgumentException::class);
})->with([
    'a sign-in method enum' => [SignInMethod::class],
    'another enum' => [Priority::class],
    'a string that is not a class' => ['sso'],
    'a case instead of a class' => [SsoConfirmationMethod::Sso],
]);

test('the available methods are the listed methods that the person at the browser can use, in config order', function (): void {
    config()->set('system.identity_confirmation.methods', [SsoConfirmationMethod::class, ConfirmationMethod::class]);
    $this->actingAs(confirmingUserWithoutPassword());

    expect(ConfirmationMethods::available()->all())->toBe(['sso' => SsoConfirmationMethod::Sso]);
});

test('a person with a password has the password method available', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    $this->actingAs(User::factory()->create());

    expect(ConfirmationMethods::available()->all())->toBe(['password' => ConfirmationMethod::Password]);
});

test('during impersonation the password of the impersonator decides the password method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');
    $this->actingAs(confirmingUserWithoutPassword());

    expect(ConfirmationMethods::available()->all())->toBe(['password' => ConfirmationMethod::Password]);
});

test('no method is available without a person at the browser', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    expect(ConfirmationMethods::available())->toBeEmpty();
});

test('a method asked for keeps only that method when the person can use it', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    $this->actingAs(User::factory()->create());

    expect(ConfirmationMethods::available(SsoConfirmationMethod::Sso)->all())->toBe(['sso' => SsoConfirmationMethod::Sso])
        ->and(ConfirmationMethods::available(ConfirmationMethod::Passkey))->toBeEmpty();
});
