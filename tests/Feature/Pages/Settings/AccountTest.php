<?php

declare(strict_types=1);

use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\Settings\DeleteUserForm;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

test('user can delete their account', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $response = Livewire::test(DeleteUserForm::class)
        ->call('delete');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh()?->trashed())->toBeTrue();
    expect(auth()->check())->toBeFalse();
});

test('the delete dialog opens without an identity confirmation', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertNotDispatched('show')
        ->assertNoRedirect()
        ->assertSet('showingDeleteModal', true);
});

test('the delete button without a fresh identity confirmation opens the identity confirmation dialog and deletes nothing', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $form = Livewire::test(DeleteUserForm::class)->call('show');

    $form->call('delete')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $form->instance()->getId())
        ->assertNoRedirect()
        ->assertSet('showingDeleteModal', true);

    expect($user->fresh()?->trashed())->toBeFalse()
        ->and(auth()->check())->toBeTrue();
});

test('the account is deleted after the identity confirmation with no second click', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $form = Livewire::test(DeleteUserForm::class)->call('show')->call('delete');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $form->dispatch(IdentityConfirmationForm::event(), host: $form->instance()->getId())
        ->assertRedirect('/');

    expect($user->fresh()?->trashed())->toBeTrue()
        ->and(auth()->check())->toBeFalse();
});

test('a confirmation event that the browser sends without an identity confirmation deletes nothing', function (): void {
    $user = User::factory()->create();
    $this->actingAs($user);
    $form = Livewire::test(DeleteUserForm::class)->call('show')->call('delete');

    $form->dispatch(IdentityConfirmationForm::event(), host: $form->instance()->getId())
        ->assertNoRedirect();

    expect($user->fresh()?->trashed())->toBeFalse();
});

test('the account is not deleted after the identity confirmation expires', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);

    Livewire::test(DeleteUserForm::class)
        ->call('delete')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show')
        ->assertNoRedirect();

    expect($user->fresh()?->trashed())->toBeFalse();
    expect(auth()->check())->toBeTrue();
});

test('the account cannot be deleted during an impersonation', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    Impersonation::begin(User::factory()->create(), signedInPage());

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertForbidden();

    Livewire::test(DeleteUserForm::class)
        ->call('delete')
        ->assertForbidden();

    expect($user->fresh()?->trashed())->toBeFalse();
});

test('during an impersonation without identity confirmation the dialog and the deletion answer 403', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);
    Impersonation::begin(User::factory()->create(), signedInPage());

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertForbidden();

    Livewire::test(DeleteUserForm::class)
        ->call('delete')
        ->assertForbidden();

    expect($user->fresh()?->trashed())->toBeFalse();
});

test('a user without a password deletes their account after identity confirmation', function (): void {
    $user = User::factory()->create();
    $user->setRawAttributes([...$user->getAttributes(), 'password' => null]);

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertSet('showingDeleteModal', true)
        ->call('delete')
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh()?->trashed())->toBeTrue();
});

test('the delete account button is hidden during an impersonation and shown otherwise', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(DeleteUserForm::class)
        ->assertSeeHtml('wire:click="show"');

    Impersonation::begin(User::factory()->create(), signedInPage());

    Livewire::test(DeleteUserForm::class)
        ->assertDontSeeHtml('wire:click="show"')
        ->assertSee(__('user/settings.delete_account.description'));
});

test('the account tab shows and opens for a user with an unverified email', function (): void {
    $this->actingAs(User::factory()->unverified()->create());

    $response = $this->get(route('settings', ['tab' => 'account']));

    $response->assertOk()
        ->assertSee('data-tab="account"', false)
        ->assertSeeLivewire(DeleteUserForm::class);
});

test('a user with an unverified email can confirm their identity', function (): void {
    $this->actingAs(User::factory()->unverified()->create());

    $this->get(route('password.confirm'))->assertOk();
});

test('a user with an unverified email can delete their account', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $response = Livewire::test(DeleteUserForm::class)
        ->call('delete');

    $response
        ->assertHasNoErrors()
        ->assertRedirect('/');

    expect($user->fresh()?->trashed())->toBeTrue();
    expect(auth()->check())->toBeFalse();
});

test('the account is deleted after a confirmation outside the app in a request after the return, with no second click', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $user = User::factory()->create();
    $this->actingAs($user);
    $form = Livewire::test(DeleteUserForm::class)->call('show')->call('delete');

    $form->dispatch(IdentityConfirmationForm::redirectEvent(), host: $form->instance()->getId(), method: 'sso')
        ->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($form->snapshot['memo']['path']);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $returned = Livewire::test(DeleteUserForm::class);

    expect($user->fresh()?->trashed())->toBeFalse();

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertRedirect('/');

    expect($user->fresh()?->trashed())->toBeTrue()
        ->and(auth()->check())->toBeFalse();
});
