<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\ConfirmationMethods;
use App\Domain\User\Support\Impersonation;
use PragmaRX\Google2FA\Google2FA;
use Tests\Fixtures\Enums\ClashingConfirmationMethod;
use Tests\Fixtures\Enums\CommaConfirmationMethod;
use Tests\Fixtures\Enums\DottedConfirmationMethod;
use Tests\Fixtures\Enums\Priority;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.password_unless', []);
});

function confirmingUserWithEveryKitMethod(): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt(resolve(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    $user->passkeys()->create([
        'name' => 'Laptop',
        'credential_id' => str()->random(32),
        'credential' => ['id' => 'credential'],
    ]);

    return $user;
}

function confirmingUserWithoutPassword(): User
{
    $user = User::factory()->create();
    $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);

    return $user;
}

test('the config of the app lists the confirmation methods of the kit without a clash', function (): void {
    expect(ConfirmationMethods::all()->all())->toMatchArray([
        'password' => ConfirmationMethod::Password,
        'two_factor' => ConfirmationMethod::TwoFactor,
        'passkey' => ConfirmationMethod::Passkey,
    ]);
});

test('the methods of an app enum keep their place in the config order', function (): void {
    config()->set('system.identity_confirmation.methods', [SsoConfirmationMethod::class, ConfirmationMethod::class]);

    expect(ConfirmationMethods::all()->all())->toBe([
        'sso' => SsoConfirmationMethod::Sso,
        'password' => ConfirmationMethod::Password,
        'two_factor' => ConfirmationMethod::TwoFactor,
        'passkey' => ConfirmationMethod::Passkey,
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

test('a confirmation method with a comma in its value is refused with the case and the value', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, CommaConfirmationMethod::class]);

    expect(fn (): mixed => ConfirmationMethods::all())->toThrow(
        InvalidArgumentException::class,
        'The confirmation method '.CommaConfirmationMethod::class.'::Sso has the value [sso,google]. A confirmation method value cannot hold a comma, because the method query of the identity confirmation page splits its values at commas.',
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

test('a list of methods asked for keeps the listed methods that the person can use', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    $this->actingAs(User::factory()->create());

    expect(ConfirmationMethods::available([SsoConfirmationMethod::Sso, ConfirmationMethod::Passkey])->all())->toBe(['sso' => SsoConfirmationMethod::Sso])
        ->and(ConfirmationMethods::available([ConfirmationMethod::Passkey, ConfirmationMethod::TwoFactor]))->toBeEmpty()
        ->and(ConfirmationMethods::available([SsoConfirmationMethod::Sso, ConfirmationMethod::Password])->all())->toBe(['password' => ConfirmationMethod::Password, 'sso' => SsoConfirmationMethod::Sso]);
});

test('an empty list of methods asked for is refused', function (): void {
    $this->actingAs(User::factory()->create());

    expect(fn (): mixed => ConfirmationMethods::available([]))->toThrow(LogicException::class, 'A list of confirmation methods cannot be empty.');
});

test('method values find their confirmation methods and leave out unknown values and values that are not strings', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    expect(ConfirmationMethods::tryFindMany(['sso', 'retired', 1, 'two_factor']))->toBe([SsoConfirmationMethod::Sso, ConfirmationMethod::TwoFactor]);
});

test('the available methods list the password, the two-factor code, and the passkey before the methods of the app', function (array $methods): void {
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->skipUnlessFeature(Feature::Passkeys);
    config()->set('system.identity_confirmation.methods', $methods);
    $this->actingAs(confirmingUserWithEveryKitMethod());

    expect(ConfirmationMethods::available()->all())->toBe([
        'password' => ConfirmationMethod::Password,
        'two_factor' => ConfirmationMethod::TwoFactor,
        'passkey' => ConfirmationMethod::Passkey,
        'sso' => SsoConfirmationMethod::Sso,
    ]);
})->with([
    'the kit enum first' => [[ConfirmationMethod::class, SsoConfirmationMethod::class]],
    'the app enum first' => [[SsoConfirmationMethod::class, ConfirmationMethod::class]],
]);

test('a method in password_unless that the person can use hides the password from the available methods', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', [SsoConfirmationMethod::Sso]);
    $this->actingAs(User::factory()->create());

    expect(ConfirmationMethods::available()->all())->toBe(['sso' => SsoConfirmationMethod::Sso]);
});

test('during impersonation the methods of the impersonator decide password_unless', function (): void {
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::TwoFactor]);
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');
    $this->actingAs(confirmingUserWithEveryKitMethod());

    expect(ConfirmationMethods::available()->all())->toBe(['password' => ConfirmationMethod::Password]);
});
