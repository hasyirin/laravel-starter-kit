<?php

declare(strict_types=1);

use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\SignInEntry;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use Illuminate\Validation\ValidationException;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class]);
});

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
