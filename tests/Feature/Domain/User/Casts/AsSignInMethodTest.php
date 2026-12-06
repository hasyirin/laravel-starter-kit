<?php

declare(strict_types=1);

use App\Domain\User\Enums\SignInMethod;
use App\Domain\User\Models\SignInEntry;
use Tests\Fixtures\Enums\ClashingSignInMethod;
use Tests\Fixtures\Enums\SsoSignInMethod;

beforeEach(function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class]);
});

test('a method of a listed app enum reads back as the same case', function (): void {
    config()->set('system.sign_in_log.methods', [SignInMethod::class, SsoSignInMethod::class]);
    $entry = SignInEntry::factory()->create(['method' => SsoSignInMethod::Sso]);

    expect($entry->fresh()?->method)->toBe(SsoSignInMethod::Sso)
        ->and($entry->getRawOriginal('method'))->toBe('sso');
});

test('a stored method that no listed enum knows reads as no method and keeps its stored text', function (): void {
    $entry = SignInEntry::factory()->create();
    SignInEntry::query()->whereKey($entry->id)->toBase()->update(['method' => 'sso']);

    $stored = $entry->fresh();

    expect($stored?->method)->toBeNull()
        ->and($stored?->getRawOriginal('method'))->toBe('sso')
        ->and($stored?->toArray()['method'])->toBe('sso');
});

test('a known method turns into its stored value in an array', function (): void {
    $entry = SignInEntry::factory()->create(['method' => SignInMethod::Passkey]);

    expect($entry->fresh()?->toArray()['method'])->toBe('passkey');
});

test('a method of an enum that is not listed cannot be written', function (): void {
    expect(fn (): SignInEntry => SignInEntry::factory()->create(['method' => SsoSignInMethod::Sso]))->toThrow(LogicException::class, 'The method of a sign-in entry must be a case of an enum in system.sign_in_log.methods.');
});

test('a method of an unlisted enum cannot be written even when a listed method has its value', function (): void {
    expect(fn (): SignInEntry => SignInEntry::factory()->create(['method' => ClashingSignInMethod::Password]))->toThrow(LogicException::class, 'The method of a sign-in entry must be a case of an enum in system.sign_in_log.methods.');
});

test('a stored value cannot be written as plain text', function (): void {
    expect(fn (): SignInEntry => SignInEntry::factory()->create(['method' => 'password']))->toThrow(LogicException::class, 'The method of a sign-in entry must be a case of an enum in system.sign_in_log.methods.');
});

test('saving another column keeps the stored text of a method that no listed enum knows', function (): void {
    $entry = SignInEntry::factory()->create();
    SignInEntry::query()->whereKey($entry->id)->toBase()->update(['method' => 'sso']);
    $stored = $entry->fresh();
    expect($stored?->method)->toBeNull();

    $stored?->update(['ip_address' => '192.0.2.20']);

    expect($stored?->fresh()?->getRawOriginal('method'))->toBe('sso');
});
