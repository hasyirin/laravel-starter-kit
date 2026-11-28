<?php

declare(strict_types=1);

use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Enums\SignInResult;
use App\Domain\User\Support\SignInResults;
use Tests\Fixtures\Enums\SsoSignInResult;

test('the config of the app lists the sign-in results of the kit without a clash', function (): void {
    expect(SignInResults::all()->all())->toMatchArray([
        'signed_in' => SignInResult::SignedIn,
        'wrong_password' => SignInResult::WrongPassword,
        'no_matching_user' => SignInResult::NoMatchingUser,
        'wrong_two_factor_code' => SignInResult::WrongTwoFactorCode,
        'passkey_failed' => SignInResult::PasskeyFailed,
        'locked_out' => SignInResult::LockedOut,
    ]);
});

test('the results come in the order of the enums in the config', function (): void {
    config()->set('system.sign_in_log.results', [SsoSignInResult::class, SignInResult::class]);

    expect(SignInResults::all()->keys()->all())->toBe([
        'two_factor_required',
        'signed_in',
        'wrong_password',
        'no_matching_user',
        'wrong_two_factor_code',
        'passkey_failed',
        'locked_out',
        'account_not_active',
    ]);
});

test('a stored value finds its result, and an unknown value finds none', function (): void {
    config()->set('system.sign_in_log.results', [SignInResult::class, SsoSignInResult::class]);

    expect(SignInResults::tryFind('two_factor_required'))->toBe(SsoSignInResult::TwoFactorRequired)
        ->and(SignInResults::tryFind('locked_out'))->toBe(SignInResult::LockedOut)
        ->and(SignInResults::tryFind('retired'))->toBeNull();
});

test('a method enum in the results config is refused', function (): void {
    config()->set('system.sign_in_log.results', [SignInResult::class, SignInMethod::class]);

    expect(fn (): mixed => SignInResults::all())->toThrow(InvalidArgumentException::class);
});
