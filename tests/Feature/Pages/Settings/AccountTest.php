<?php

declare(strict_types=1);

use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Livewire\Settings\DeleteUserForm;
use Livewire\Livewire;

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

test('the delete dialog opens after a recent identity confirmation', function (): void {
    $this->actingAs(User::factory()->create())->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertNoRedirect()
        ->assertSet('showingDeleteModal', true);
});

test('the delete dialog asks for identity confirmation first and returns to the account tab', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertRedirect(route('password.confirm'))
        ->assertSet('showingDeleteModal', false);

    expect(session('url.intended'))->toBe(route('settings', ['tab' => 'account']));
});

test('the account is not deleted after the identity confirmation expires', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);

    Livewire::test(DeleteUserForm::class)
        ->call('delete')
        ->assertRedirect(route('password.confirm'));

    expect($user->fresh()?->trashed())->toBeFalse();
    expect(auth()->check())->toBeTrue();
});

test('the account cannot be deleted during an impersonation', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
    Impersonation::begin(User::factory()->create(), route('dashboard'));

    Livewire::test(DeleteUserForm::class)
        ->call('show')
        ->assertForbidden();

    Livewire::test(DeleteUserForm::class)
        ->call('delete')
        ->assertForbidden();

    expect($user->fresh()?->trashed())->toBeFalse();
});

test('during an impersonation without identity confirmation the dialog answers 403, not a redirect', function (): void {
    $user = User::factory()->create();

    $this->actingAs($user);
    Impersonation::begin(User::factory()->create(), route('dashboard'));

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

test('the delete dialog in the internal area returns to the internal account tab', function (): void {
    $this->seed(PermissionSeeder::class);
    $user = User::factory()->create();
    grantPermissions($user, 'internal.access');
    $this->actingAs($user);

    $page = $this->get(route('internal.settings', ['tab' => 'account']))->assertOk();

    callLivewireAction($page, 'settings.delete-user-form', 'show')->assertOk();

    expect(session('url.intended'))->toBe(route('internal.settings', ['tab' => 'account']));
});

test('the delete account button is hidden during an impersonation and shown otherwise', function (): void {
    $this->actingAs(User::factory()->create());

    Livewire::test(DeleteUserForm::class)
        ->assertSeeHtml('wire:click="show"');

    Impersonation::begin(User::factory()->create(), route('dashboard'));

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
