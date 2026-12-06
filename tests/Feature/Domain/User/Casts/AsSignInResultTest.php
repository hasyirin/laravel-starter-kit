<?php

declare(strict_types=1);

use App\Domain\User\Enums\SignInResult;
use App\Domain\User\Models\SignInEntry;
use Tests\Fixtures\Enums\SsoSignInResult;

beforeEach(function (): void {
    config()->set('system.sign_in_log.results', [SignInResult::class]);
});

test('a result of a listed app enum reads back as the same case', function (): void {
    config()->set('system.sign_in_log.results', [SignInResult::class, SsoSignInResult::class]);
    $entry = SignInEntry::factory()->failed(SsoSignInResult::TwoFactorRequired)->create();

    expect($entry->fresh()?->result)->toBe(SsoSignInResult::TwoFactorRequired)
        ->and($entry->getRawOriginal('result'))->toBe('two_factor_required');
});

test('a stored result that no listed enum knows reads as no result and keeps its stored text', function (): void {
    $entry = SignInEntry::factory()->create();
    SignInEntry::query()->whereKey($entry->id)->toBase()->update(['result' => 'two_factor_required']);

    $stored = $entry->fresh();

    expect($stored?->result)->toBeNull()
        ->and($stored?->getRawOriginal('result'))->toBe('two_factor_required')
        ->and($stored?->toArray()['result'])->toBe('two_factor_required');
});

test('a known result turns into its stored value in an array', function (): void {
    $entry = SignInEntry::factory()->failed(SignInResult::LockedOut)->create();

    expect($entry->fresh()?->toArray()['result'])->toBe('locked_out');
});

test('a hidden result stays out of an array', function (): void {
    $entry = SignInEntry::factory()->create();

    expect($entry->makeHidden('result')->toArray())->not->toHaveKey('result')
        ->and($entry->makeVisible('result')->setVisible(['id'])->toArray())->toBe(['id' => $entry->id]);
});

test('a result of an enum that is not listed cannot be written', function (): void {
    expect(fn (): SignInEntry => SignInEntry::factory()->failed(SsoSignInResult::TwoFactorRequired)->create())->toThrow(LogicException::class, 'The result of a sign-in entry must be a case of an enum in system.sign_in_log.results.');
});

test('no result is written and read as no result', function (): void {
    $entry = SignInEntry::factory()->signOut()->create();

    expect($entry->fresh()?->result)->toBeNull()
        ->and($entry->getRawOriginal('result'))->toBeNull();
});

test('saving another column keeps the stored text of a result that no listed enum knows', function (): void {
    $entry = SignInEntry::factory()->create();
    SignInEntry::query()->whereKey($entry->id)->toBase()->update(['result' => 'two_factor_required']);
    $stored = $entry->fresh();
    expect($stored?->result)->toBeNull();

    $stored?->update(['ip_address' => '192.0.2.20']);

    expect($stored?->fresh()?->getRawOriginal('result'))->toBe('two_factor_required');
});
