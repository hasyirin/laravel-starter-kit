<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\Pages\Internal\Controls\User\Show;
use App\Livewire\Pages\Internal\Controls\User\StatusModal;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);

    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-status');
    $this->actingAs($this->actor);
});

test('staff deactivate a user with a reason after identity confirmation', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->assertSet('showing', true)
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertHasNoErrors()
        ->assertSet('showing', false)
        ->assertSet('reason', '')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'The user is deactivated.')
        ->assertDispatchedTo(Show::class, 'refresh');

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Deactivated)
        ->and($user->deactivation_reason)->toBe('Left the organization.')
        ->and($user->action(Act::Deactivate)?->actor_id)->toBe($this->actor->id);
});

test('staff activate a deactivated user after identity confirmation', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->deactivated()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->call('activate')
        ->assertHasNoErrors()
        ->assertSet('showing', false)
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'The user is activated.')
        ->assertDispatchedTo(Show::class, 'refresh');

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->deactivation_reason)->toBeNull();
});

test('staff without a password deactivate and activate a user after identity confirmation', function (): void {
    $this->actor->setRawAttributes([...$this->actor->getAttributes(), 'password' => null]);
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertHasNoErrors();

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);

    Livewire::test(StatusModal::class, ['user' => $user->fresh()])
        ->call('show')
        ->call('activate')
        ->assertHasNoErrors();

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('the modal opens without an identity confirmation', function (): void {
    Livewire::test(StatusModal::class, ['user' => User::factory()->create()])
        ->call('show')
        ->assertNotDispatched('show')
        ->assertNoRedirect()
        ->assertSet('showing', true);
});

test('the identity confirmation check runs before the reason is validated', function (): void {
    $user = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])->call('show');

    $modal->set('reason', '')
        ->call('deactivate')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $modal->instance()->getId())
        ->assertNoRedirect()
        ->assertHasNoErrors()
        ->assertSet('showing', true);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('the deactivation runs after the identity confirmation with no second click', function (): void {
    $user = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->call('deactivate');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertHasNoErrors()
        ->assertSet('showing', false)
        ->assertDispatchedTo(Show::class, 'refresh');

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated)
        ->and($user->fresh()->deactivation_reason)->toBe('Left the organization.');
});

test('the activation runs after the identity confirmation with no second click', function (): void {
    $user = User::factory()->deactivated()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])->call('show')->call('activate');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertSet('showing', false);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('a confirmation event that the browser sends without an identity confirmation changes no status', function (): void {
    $user = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->call('deactivate');

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertSet('showing', true);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('the status change after the identity confirmation checks the permission again', function (): void {
    $user = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->call('deactivate');

    IdentityConfirmation::record(ConfirmationMethod::Password);
    revokePermissions($this->actor, 'internal.controls.users.update-status');

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertForbidden();

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('an expired identity confirmation deactivates and activates nothing', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);
    $user = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show')
        ->assertNoRedirect();

    Livewire::test(StatusModal::class, ['user' => $deactivated])
        ->call('activate')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show')
        ->assertNoRedirect();

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($deactivated->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the modal asks for a reason only to deactivate', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(StatusModal::class, ['user' => User::factory()->create()])
        ->call('show')
        ->assertSee(__('user/users.deactivation.reason'))
        ->assertSee(__('user/users.deactivation.action'));

    Livewire::test(StatusModal::class, ['user' => User::factory()->deactivated()->create()])
        ->call('show')
        ->assertDontSee(__('user/users.deactivation.reason'))
        ->assertSee(__('user/users.activation.action'));
});

test('the reason must be given and at most 1000 characters', function (string $reason, string $message): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', $reason)
        ->call('deactivate')
        ->assertHasErrors('reason')
        ->assertSee($message);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
})->with([
    'empty' => ['', 'The reason field is required.'],
    'over 1000 characters' => [str_repeat('a', 1001), 'The reason field must not be greater than 1000 characters.'],
]);

test('a reason of 1000 characters is accepted', function (): void {
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', str_repeat('a', 1000))
        ->call('deactivate')
        ->assertHasNoErrors();

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('during an impersonation the modal asks the impersonator for identity confirmation', function (): void {
    Impersonation::begin(User::factory()->create(), signedInPage());
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show')
        ->assertNoRedirect();

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('during an impersonation staff deactivate a user after identity confirmation', function (): void {
    Impersonation::begin(User::factory()->create(), signedInPage());
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Deactivated)
        ->and($user->action(Act::Deactivate)?->actor_id)->toBe($this->actor->id);
});

test('the modal is forbidden without update-status', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.update-status');
    $user = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    Livewire::test(StatusModal::class, ['user' => $user])->call('show')->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $deactivated])
        ->call('activate')
        ->assertForbidden();

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($deactivated->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('staff cannot deactivate themselves, also with bypass', function (bool $bypass): void {
    if ($bypass) {
        grantPermissions($this->actor, config()->string('system.permissions.bypass-authorization'));
    }

    Livewire::test(StatusModal::class, ['user' => $this->actor])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertForbidden();

    expect($this->actor->fresh()->status)->toBe(UserStatus::Active);
})->with(['without bypass' => false, 'with bypass' => true]);

test('during an impersonation staff cannot deactivate or activate the impersonator, and get no identity confirmation, also with bypass', function (bool $bypass): void {
    if ($bypass) {
        grantPermissions($this->actor, config()->string('system.permissions.bypass-authorization'));
    }

    $impersonator = User::factory()->create();
    Impersonation::begin($impersonator, signedInPage());

    Livewire::test(StatusModal::class, ['user' => $impersonator])->call('show')->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $impersonator])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertForbidden()
        ->assertNotDispatched('show');

    $deactivated = User::factory()->deactivated()->create();
    Impersonation::begin($deactivated, signedInPage());

    Livewire::test(StatusModal::class, ['user' => $deactivated])
        ->call('activate')
        ->assertForbidden()
        ->assertNotDispatched('show');

    expect($impersonator->fresh()->status)->toBe(UserStatus::Active)
        ->and($deactivated->fresh()->status)->toBe(UserStatus::Deactivated);
})->with(['without bypass' => false, 'with bypass' => true]);

test('staff without bypass cannot deactivate or activate a user with bypass', function (): void {
    $bypass = config()->string('system.permissions.bypass-authorization');

    $user = User::factory()->create();
    grantPermissions($user, $bypass);
    $deactivated = User::factory()->deactivated()->create();
    grantPermissions($deactivated, $bypass);

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->call('deactivate')
        ->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $deactivated])
        ->call('activate')
        ->assertForbidden();

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($deactivated->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the browser cannot change the user of the modal', function (): void {
    Livewire::test(StatusModal::class, ['user' => User::factory()->create()])
        ->set('user', $this->actor->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('the deactivation runs with the same reason after a confirmation outside the app in a request after the return', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $user = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->call('deactivate');

    $modal->dispatch(IdentityConfirmationForm::redirectEvent(), host: $modal->instance()->getId(), method: 'sso')
        ->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($modal->snapshot['memo']['path']);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $returned = Livewire::test(StatusModal::class, ['user' => $user])->assertSet('reason', '');

    expect($user->fresh()->status)->toBe(UserStatus::Active);

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())
        ->assertHasNoErrors()
        ->assertSet('showing', false)
        ->assertDispatchedTo(Show::class, 'refresh');

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated)
        ->and($user->fresh()->deactivation_reason)->toBe('Left the organization.');
});

test('the status change after a confirmation outside the app checks the permission again', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $user = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])->call('show')->set('reason', 'Left the organization.')->call('deactivate');
    $modal->dispatch(IdentityConfirmationForm::redirectEvent(), host: $modal->instance()->getId(), method: 'sso');
    SsoConfirmationMethod::returnTo($modal->snapshot['memo']['path']);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    revokePermissions($this->actor, 'internal.controls.users.update-status');

    $returned = Livewire::test(StatusModal::class, ['user' => $user]);

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertForbidden();

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('a deactivation kept on the page of one user does not run on the page of another user and is dropped there', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    $user = User::factory()->create();
    $other = User::factory()->create();
    $modal = Livewire::test(StatusModal::class, ['user' => $user])->call('show')->set('reason', 'Left the organization.')->call('deactivate');
    $modal->dispatch(IdentityConfirmationForm::redirectEvent(), host: $modal->instance()->getId(), method: 'sso');
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    SsoConfirmationMethod::returnTo('internal/controls/users/'.$other->id);
    $elsewhere = Livewire::test(StatusModal::class, ['user' => $other])->assertNoJs();

    $elsewhere->call('resumeConfirmedAction', $elsewhere->instance()->getId())->assertSet('showing', false);

    SsoConfirmationMethod::returnTo($modal->snapshot['memo']['path']);
    Livewire::test(StatusModal::class, ['user' => $user])->assertNoJs();

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($other->fresh()->status)->toBe(UserStatus::Active);
});
