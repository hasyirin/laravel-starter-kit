<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\Settings\PasskeyModal;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    $this->skipUnlessFeature(Feature::Passkeys);

    $this->actingAs(User::factory()->create());
});

test('the dialog opens after a recent identity confirmation', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(PasskeyModal::class)
        ->call('show')
        ->assertNoRedirect()
        ->assertSet('showing', true)
        ->assertSee(__('user/passkeys.add.name'));
});

test('the dialog opens the identity confirmation dialog and stays closed after the confirmation expires', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);
    $modal = Livewire::test(PasskeyModal::class);

    $modal->call('show')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $modal->instance()->getId())
        ->assertNoRedirect()
        ->assertSet('showing', false);
});

test('the dialog opens after the identity confirmation with no second click', function (): void {
    $modal = Livewire::test(PasskeyModal::class)->call('show');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertSet('showing', true)
        ->assertSee(__('user/passkeys.add.name'));
});

test('a confirmation event that the browser sends without an identity confirmation keeps the dialog closed', function (): void {
    $modal = Livewire::test(PasskeyModal::class)->call('show');

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertSet('showing', false);
});

test('a registered passkey closes the dialog and tells the table', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(PasskeyModal::class)
        ->call('show')
        ->call('registered')
        ->assertSet('showing', false)
        ->assertDispatched(PasskeyModal::event());
});

test('a user with an unverified email goes to the verification page instead of the dialog', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    $this->actingAs(User::factory()->unverified()->create());

    Livewire::test(PasskeyModal::class)
        ->assertStatus(302)
        ->assertHeader('Location', route('verification.notice'));
});

test('close hides the dialog and removes the form', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $modal = Livewire::test(PasskeyModal::class)->call('show');

    $modal->call('close');

    $modal->assertSet('showing', false)
        ->assertDontSee(__('user/passkeys.add.name'));
});

test('the dialog opens in a request after the return from a confirmation outside the app', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $modal = Livewire::test(PasskeyModal::class)->call('show');

    $modal->dispatch(IdentityConfirmationForm::redirectEvent(), host: $modal->instance()->getId(), method: 'sso')
        ->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($modal->snapshot['memo']['path']);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $returned = Livewire::test(PasskeyModal::class)->assertSet('showing', false);

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertSet('showing', true);
});
