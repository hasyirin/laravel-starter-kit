<?php

declare(strict_types=1);

use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\SignInResult;
use App\Domain\User\Support\SignInMethods;
use Tests\Fixtures\Enums\ClashingSignInMethod;
use Tests\Fixtures\Enums\Priority;
use Tests\Fixtures\Enums\SsoSignInMethod;

test('the config of the app lists the sign-in methods of the kit without a clash', function (): void {
    expect(SignInMethods::all()->all())->toMatchArray([
        'password' => SignInMethod::Password,
        'passkey' => SignInMethod::Passkey,
    ]);
});

test('the methods of an app enum follow the kit methods in config order', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);

    expect(SignInMethods::all()->all())->toBe([
        'password' => SignInMethod::Password,
        'passkey' => SignInMethod::Passkey,
        'sso' => SsoSignInMethod::Sso,
    ]);
});

test('a stored value finds its method, and an unknown value finds none', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);

    expect(SignInMethods::tryFind('sso'))->toBe(SsoSignInMethod::Sso)
        ->and(SignInMethods::tryFind('passkey'))->toBe(SignInMethod::Passkey)
        ->and(SignInMethods::tryFind('retired'))->toBeNull();
});

test('two listed enums with one value are refused with both cases and the value', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, ClashingSignInMethod::class]);

    expect(fn (): mixed => SignInMethods::all())->toThrow(
        LogicException::class,
        'The cases '.SignInMethod::class.'::Password and '.ClashingSignInMethod::class.'::Password in system.sign_in_log.methods share the value [password].',
    );
});

test('a config entry that is not a sign-in method enum is refused', function (mixed $entry): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, $entry]);

    expect(fn (): mixed => SignInMethods::all())->toThrow(InvalidArgumentException::class);
})->with([
    'a result enum' => [SignInResult::class],
    'another enum' => [Priority::class],
    'a string that is not a class' => ['sso'],
    'a case instead of a class' => [SsoSignInMethod::Sso],
]);

test('the route of a sign-in gives the method of the first listed enum that knows the route', function (?string $routeName, ?SignInMethod $kitMethod, ?SsoSignInMethod $appMethod): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);

    expect(SignInMethods::fromRoute($routeName))->toBe($kitMethod ?? $appMethod);
})->with([
    'a kit route' => ['passkey.login', SignInMethod::Passkey, null],
    'an app route' => ['sso.callback', null, SsoSignInMethod::Sso],
    'another route' => ['settings', null, null],
    'no route' => [null, null, null],
]);

test('a listed method named before a sign-in becomes the current method', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);

    SignInMethods::signingInWith(SsoSignInMethod::Sso);

    expect(SignInMethods::current())->toBe(SsoSignInMethod::Sso);
});

test('a method of an enum that is not listed cannot be named before a sign-in', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class]);

    expect(fn (): mixed => SignInMethods::signingInWith(SsoSignInMethod::Sso))->toThrow(
        LogicException::class,
        'A sign-in method must be a case of an enum in system.sign_in_log.methods.',
    );

    expect(SignInMethods::current())->toBeNull();
});
