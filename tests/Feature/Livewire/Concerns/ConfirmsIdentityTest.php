<?php

declare(strict_types=1);

use App\Domain\User\Contracts\Enums\IsConfirmationMethod;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;
use Tests\Fixtures\Livewire\ConfirmsIdentityHost;

beforeEach(function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);

    $this->actingAs(User::factory()->create());
});

test('an action that needs a confirmation runs after a confirmation by any method', function (IsConfirmationMethod $method): void {
    IdentityConfirmation::record($method);

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runPlainAction')
        ->assertNoRedirect()
        ->assertSet('plainActionRan', true);
})->with([
    'password' => [ConfirmationMethod::Password],
    'passkey' => [ConfirmationMethod::Passkey],
    'sso' => [SsoConfirmationMethod::Sso],
]);

test('an action that needs a confirmation runs after a confirmation that Laravel wrote without a method', function (): void {
    session()->put('auth.password_confirmed_at', now()->unix());

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runPlainAction')
        ->assertNoRedirect()
        ->assertSet('plainActionRan', true);
});

test('an action that needs a confirmation by one method runs after a confirmation by that method', function (): void {
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runSsoAction')
        ->assertNoRedirect()
        ->assertSet('ssoActionRan', true);
});

test('an action that needs a confirmation by one method sends a user confirmed by another method to confirm by that method', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runSsoAction')
        ->assertRedirect(route('password.confirm', ['method' => 'sso']))
        ->assertSet('ssoActionRan', false);

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
});

test('a component that needs a confirmation by one method on mount sends a user confirmed by another method to confirm by that method', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    Livewire::test(ConfirmsIdentityHost::class, ['needsSsoOnMount' => true])
        ->assertStatus(302)
        ->assertHeader('Location', route('password.confirm', ['method' => 'sso']));

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
});

test('an action that needs a confirmation sends a user with an expired confirmation to confirm again', function (): void {
    IdentityConfirmation::record(ConfirmationMethod::Password);

    $this->travel(config()->integer('auth.password_timeout') + 1)->seconds();

    Livewire::test(ConfirmsIdentityHost::class)
        ->call('runPlainAction')
        ->assertRedirect(route('password.confirm'))
        ->assertSet('plainActionRan', false);

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'security']));
});
