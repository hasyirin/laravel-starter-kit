<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    $this->configureFeature(Feature::TwoFactorAuthentication, ['confirm' => true]);
});

function identityConfirmationTwoFactorUser(): User
{
    $user = User::factory()->create();
    $user->forceFill([
        'two_factor_secret' => encrypt(resolve(Google2FA::class)->generateSecretKey()),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    return $user;
}

function identityConfirmationCurrentCode(User $user): string
{
    return resolve(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
}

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

test('a right password records a confirmation by password and records no sign-in entry', function (): void {
    $this->actingAs(User::factory()->create());

    expect(IdentityConfirmation::byPassword('password'))->toBeTrue()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::Password))->toBeTrue()
        ->and(session('auth.password_confirmed_at'))->toBe(now()->unix())
        ->and(SignInEntry::query()->count())->toBe(0);
});

test('a wrong password records no confirmation', function (): void {
    $this->actingAs(User::factory()->create());

    expect(IdentityConfirmation::byPassword('wrong-password'))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a password confirmation without a person at the browser fails', function (): void {
    expect(IdentityConfirmation::byPassword('password'))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a sixth wrong password in one minute is refused with a throttle error on the password field', function (): void {
    $this->actingAs(User::factory()->create());

    collect(range(1, 5))->each(function (): void {
        IdentityConfirmation::byPassword('wrong-password');
    });

    expect(fn (): bool => IdentityConfirmation::byPassword('password'))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toHaveKey('password')
            ->and($exception->errors()['password'][0])->toStartWith(str(__('auth/confirm-identity.throttled'))->before(':seconds')->value());
    });

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('the password limit opens again after one minute', function (): void {
    $this->actingAs(User::factory()->create());
    collect(range(1, 5))->each(function (): void {
        IdentityConfirmation::byPassword('wrong-password');
    });

    $this->travel(61)->seconds();

    expect(IdentityConfirmation::byPassword('password'))->toBeTrue();
});

test('a right password clears the count of wrong passwords', function (): void {
    $this->actingAs(User::factory()->create());
    collect(range(1, 4))->each(function (): void {
        IdentityConfirmation::byPassword('wrong-password');
    });

    IdentityConfirmation::byPassword('password');

    collect(range(1, 5))->each(function (): void {
        IdentityConfirmation::byPassword('wrong-password');
    });

    expect(fn (): bool => IdentityConfirmation::byPassword('password'))->toThrow(ValidationException::class);
});

test('during impersonation the password of the impersonator confirms and the password of the impersonated user fails', function (): void {
    $impersonator = User::factory()->create(['password' => 'impersonator-password']);
    Impersonation::begin($impersonator, 'https://example.test/start');
    $this->actingAs(User::factory()->create());

    expect(IdentityConfirmation::byPassword('password'))->toBeFalse()
        ->and(IdentityConfirmation::byPassword('impersonator-password'))->toBeTrue();
});

test('during impersonation the password limit counts the wrong passwords of the impersonator', function (): void {
    $impersonator = User::factory()->create();
    $user = User::factory()->create();
    Impersonation::begin($impersonator, 'https://example.test/start');
    $this->actingAs($user);

    collect(range(1, 5))->each(function (): void {
        IdentityConfirmation::byPassword('wrong-password');
    });

    Impersonation::end();

    expect(IdentityConfirmation::byPassword('password'))->toBeTrue();

    $this->actingAs($impersonator);

    expect(fn (): bool => IdentityConfirmation::byPassword('password'))->toThrow(ValidationException::class);
});

test('a confirmation counts as confirmed since a time at or before the confirmation', function (): void {
    $before = now()->unix();
    $this->travel(5)->seconds();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(IdentityConfirmation::confirmedSince($before))->toBeTrue()
        ->and(IdentityConfirmation::confirmedSince(now()->unix()))->toBeTrue()
        ->and(IdentityConfirmation::confirmedSince($before, ConfirmationMethod::Password))->toBeTrue();
});

test('a confirmation before a time does not count as confirmed since that time', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);
    $this->travel(5)->seconds();

    expect(IdentityConfirmation::confirmedSince(now()->unix()))->toBeFalse()
        ->and(IdentityConfirmation::confirmedSince(now()->unix(), ConfirmationMethod::Password))->toBeFalse();
});

test('a confirmation since a time by one method counts only for that method', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    $before = now()->unix();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(IdentityConfirmation::confirmedSince($before, ConfirmationMethod::Password))->toBeTrue()
        ->and(IdentityConfirmation::confirmedSince($before, SsoConfirmationMethod::Sso))->toBeFalse();
});

test('a newer confirmation by another method does not make an older confirmation by one method count since a later time', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $this->travel(5)->seconds();
    $later = now()->unix();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(IdentityConfirmation::confirmedSince($later))->toBeTrue()
        ->and(IdentityConfirmation::confirmedSince($later, SsoConfirmationMethod::Sso))->toBeFalse();
});

test('an expired confirmation does not count as confirmed since a time before it', function (): void {
    $before = now()->unix();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    expect(IdentityConfirmation::confirmedSince($before))->toBeFalse()
        ->and(IdentityConfirmation::confirmedSince($before, ConfirmationMethod::Password))->toBeFalse();
});

test('a fresh confirmation by any method in a list passes a check for the list, and a confirmation by another method does not', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    $list = [ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso];

    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(IdentityConfirmation::confirmed($list))->toBeFalse();

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    expect(IdentityConfirmation::confirmed($list))->toBeTrue()
        ->and(IdentityConfirmation::confirmed([ConfirmationMethod::Password]))->toBeTrue()
        ->and(IdentityConfirmation::confirmed([ConfirmationMethod::TwoFactor, ConfirmationMethod::Passkey]))->toBeFalse();
});

test('a confirmation that Laravel wrote without a method does not pass a check for a list', function (): void {
    session()->put('auth.password_confirmed_at', now()->unix());

    expect(IdentityConfirmation::confirmed([ConfirmationMethod::Password, ConfirmationMethod::TwoFactor]))->toBeFalse()
        ->and(IdentityConfirmation::confirmedSince(now()->unix(), [ConfirmationMethod::Password, ConfirmationMethod::TwoFactor]))->toBeFalse();
});

test('a confirmation by a listed method past the timeout does not pass a check for the list', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    expect(IdentityConfirmation::confirmed([ConfirmationMethod::Password, ConfirmationMethod::TwoFactor]))->toBeFalse();
});

test('a list cannot be checked when it holds a method of an enum that is not listed', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(fn (): mixed => IdentityConfirmation::confirmed([ConfirmationMethod::Password, SsoConfirmationMethod::Sso]))->toThrow(
        LogicException::class,
        'A confirmation method must be a case of an enum in system.identity_confirmation.methods.',
    );
});

test('an empty list of methods cannot be checked', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(fn (): mixed => IdentityConfirmation::confirmed([]))->toThrow(LogicException::class, 'A list of confirmation methods cannot be empty.')
        ->and(fn (): mixed => IdentityConfirmation::confirmedSince(now()->unix(), []))->toThrow(LogicException::class, 'A list of confirmation methods cannot be empty.');
});

test('a confirmation since a time by any method in a list counts for the list, and one by another method does not', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    $before = now()->unix();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(IdentityConfirmation::confirmedSince($before, [ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso]))->toBeFalse();

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    expect(IdentityConfirmation::confirmedSince($before, [ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso]))->toBeTrue();
});

test('an older confirmation by a listed method does not count since a later time for the list', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    $this->travel(5)->seconds();
    $later = now()->unix();
    IdentityConfirmation::record(ConfirmationMethod::Password);

    expect(IdentityConfirmation::confirmedSince($later, [ConfirmationMethod::TwoFactor, SsoConfirmationMethod::Sso]))->toBeFalse()
        ->and(IdentityConfirmation::confirmedSince($later, [ConfirmationMethod::Password, SsoConfirmationMethod::Sso]))->toBeTrue();
});

test('a password is refused and records nothing when the person can use a method in password_unless', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::TwoFactor]);
    $this->actingAs(identityConfirmationTwoFactorUser());

    expect(IdentityConfirmation::byPassword('password'))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a password confirms when the person can use no method in password_unless', function (): void {
    config()->set('system.identity_confirmation.password_unless', [ConfirmationMethod::TwoFactor]);
    $this->actingAs(User::factory()->create());

    expect(IdentityConfirmation::byPassword('password'))->toBeTrue();
});

test('a right two-factor code records a confirmation by two-factor code and the confirmation time of Laravel', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = identityConfirmationTwoFactorUser();
    $this->actingAs($user);

    expect(IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($user)))->toBeTrue()
        ->and(IdentityConfirmation::confirmed(ConfirmationMethod::TwoFactor))->toBeTrue()
        ->and(session('auth.password_confirmed_at'))->toBe(now()->unix());
});

test('a wrong two-factor code records no confirmation', function (string $code): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->actingAs(identityConfirmationTwoFactorUser());

    expect(IdentityConfirmation::byTwoFactorCode($code))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
})->with([
    'a wrong code' => ['000000'],
    'an empty code' => [''],
    'a recovery code' => ['recovery-code-1'],
]);

test('a two-factor code that was already used is refused', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = identityConfirmationTwoFactorUser();
    $this->actingAs($user);
    $code = identityConfirmationCurrentCode($user);

    expect(IdentityConfirmation::byTwoFactorCode($code))->toBeTrue();

    IdentityConfirmation::forget();

    expect(IdentityConfirmation::byTwoFactorCode($code))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a two-factor code confirms nothing without a person at the browser', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $code = identityConfirmationCurrentCode(identityConfirmationTwoFactorUser());

    expect(IdentityConfirmation::byTwoFactorCode($code))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('a two-factor code confirms nothing when two-factor authentication is off', function (): void {
    $user = identityConfirmationTwoFactorUser();
    $this->actingAs($user);
    $this->disableFeature(Feature::TwoFactorAuthentication);

    expect(IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($user)))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('during impersonation the two-factor code of the impersonated user confirms nothing', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = identityConfirmationTwoFactorUser();
    Impersonation::begin(User::factory()->create(), 'https://example.test/start');
    $this->actingAs($user);

    expect(IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($user)))->toBeFalse()
        ->and(IdentityConfirmation::confirmed())->toBeFalse();
});

test('during impersonation the two-factor code of the impersonator confirms', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $impersonator = identityConfirmationTwoFactorUser();
    Impersonation::begin($impersonator, 'https://example.test/start');
    $this->actingAs(User::factory()->create());

    expect(IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($impersonator)))->toBeTrue();
});

test('a sixth wrong two-factor code in one minute is refused with a throttle error on the code field', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = identityConfirmationTwoFactorUser();
    $this->actingAs($user);

    collect(range(1, 5))->each(function (): void {
        IdentityConfirmation::byTwoFactorCode('000000');
    });

    expect(fn (): bool => IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($user)))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toHaveKey('code')
            ->and($exception->errors()['code'][0])->toStartWith(str(__('auth/confirm-identity.two_factor.throttled'))->before(':seconds')->value());
    });

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('the two-factor code limit is apart from the password limit', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = identityConfirmationTwoFactorUser();
    $this->actingAs($user);

    collect(range(1, 5))->each(function (): void {
        IdentityConfirmation::byPassword('wrong-password');
    });

    expect(IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($user)))->toBeTrue();
});

test('a right two-factor code clears the count of wrong two-factor codes', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $user = identityConfirmationTwoFactorUser();
    $this->actingAs($user);
    collect(range(1, 4))->each(function (): void {
        IdentityConfirmation::byTwoFactorCode('000000');
    });

    IdentityConfirmation::byTwoFactorCode(identityConfirmationCurrentCode($user));

    collect(range(1, 4))->each(function (): void {
        IdentityConfirmation::byTwoFactorCode('000000');
    });

    expect(IdentityConfirmation::byTwoFactorCode('000000'))->toBeFalse();
});
