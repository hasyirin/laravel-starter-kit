<?php

declare(strict_types=1);

use App\Domain\Shared\Actor\Enums\Act;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\UserStatus;
use App\Domain\User\Models\User;
use App\Domain\User\Support\Impersonation;
use App\Livewire\Pages\Internal\Controls\User\Show;
use App\Livewire\Pages\Internal\Controls\User\StatusModal;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);

    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.update-status');
    $this->actingAs($this->actor);
});

test('staff deactivate a user with a reason and their password', function (): void {
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->assertSet('showing', true)
        ->set('reason', 'Left the organization.')
        ->set('password', 'password')
        ->call('deactivate')
        ->assertHasNoErrors()
        ->assertSet('showing', false)
        ->assertSet('reason', '')
        ->assertSet('password', '')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'The user is deactivated.')
        ->assertDispatchedTo(Show::class, 'refresh');

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Deactivated)
        ->and($user->deactivation_reason)->toBe('Left the organization.')
        ->and($user->action(Act::Deactivate)?->actor_id)->toBe($this->actor->id);
});

test('staff activate a deactivated user with their password', function (): void {
    $user = User::factory()->deactivated()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('password', 'password')
        ->call('activate')
        ->assertHasNoErrors()
        ->assertSet('showing', false)
        ->assertSet('password', '')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'The user is activated.')
        ->assertDispatchedTo(Show::class, 'refresh');

    $user->refresh();
    expect($user->status)->toBe(UserStatus::Active)
        ->and($user->deactivation_reason)->toBeNull();
});

test('the modal asks for a reason only to deactivate', function (): void {
    Livewire::test(StatusModal::class, ['user' => User::factory()->create()])
        ->call('show')
        ->assertSee(__('user/users.deactivation.reason'))
        ->assertSee(__('user/users.deactivation.action'));

    Livewire::test(StatusModal::class, ['user' => User::factory()->deactivated()->create()])
        ->call('show')
        ->assertDontSee(__('user/users.deactivation.reason'))
        ->assertSee(__('user/users.activation.action'));
});

test('a wrong password deactivates nothing', function (): void {
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->set('password', 'wrong-password')
        ->call('deactivate')
        ->assertHasErrors(['password' => 'current_password'])
        ->assertSet('showing', true);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
});

test('a wrong password activates nothing', function (): void {
    $user = User::factory()->deactivated()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('password', 'wrong-password')
        ->call('activate')
        ->assertHasErrors(['password' => 'current_password']);

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the reason must be given and at most 1000 characters', function (string $reason, string $message): void {
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', $reason)
        ->set('password', 'password')
        ->call('deactivate')
        ->assertHasErrors('reason')
        ->assertSee($message);

    expect($user->fresh()->status)->toBe(UserStatus::Active);
})->with([
    'empty' => ['', 'The reason field is required.'],
    'over 1000 characters' => [str_repeat('a', 1001), 'The reason field must not be greater than 1000 characters.'],
]);

test('a reason of 1000 characters is accepted', function (): void {
    $user = User::factory()->create();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', str_repeat('a', 1000))
        ->set('password', 'password')
        ->call('deactivate')
        ->assertHasNoErrors();

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('during an impersonation the modal checks the password of the impersonated user', function (): void {
    Impersonation::begin(User::factory()->create(['password' => 'impersonator-password']), route('dashboard'));
    $user = User::factory()->create();

    $modal = Livewire::test(StatusModal::class, ['user' => $user])
        ->call('show')
        ->set('reason', 'Left the organization.')
        ->set('password', 'impersonator-password')
        ->call('deactivate')
        ->assertHasErrors(['password' => 'current_password']);

    expect($user->fresh()->status)->toBe(UserStatus::Active);

    $modal->set('password', 'password')
        ->call('deactivate')
        ->assertHasNoErrors();

    expect($user->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the modal is forbidden without update-status', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.update-status');
    $user = User::factory()->create();
    $deactivated = User::factory()->deactivated()->create();

    Livewire::test(StatusModal::class, ['user' => $user])->call('show')->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->set('password', 'password')
        ->call('deactivate')
        ->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $deactivated])
        ->set('password', 'password')
        ->call('activate')
        ->assertForbidden();

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($deactivated->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('staff cannot deactivate themselves, also with bypass', function (bool $bypass): void {
    if ($bypass) {
        grantPermissions($this->actor, 'bypass-authorization');
    }

    Livewire::test(StatusModal::class, ['user' => $this->actor])
        ->set('reason', 'Left the organization.')
        ->set('password', 'password')
        ->call('deactivate')
        ->assertForbidden();

    expect($this->actor->fresh()->status)->toBe(UserStatus::Active);
})->with(['without bypass' => false, 'with bypass' => true]);

test('staff without bypass cannot deactivate or activate a user with bypass', function (): void {
    $user = User::factory()->create();
    grantPermissions($user, 'bypass-authorization');
    $deactivated = User::factory()->deactivated()->create();
    grantPermissions($deactivated, 'bypass-authorization');

    Livewire::test(StatusModal::class, ['user' => $user])
        ->set('reason', 'Left the organization.')
        ->set('password', 'password')
        ->call('deactivate')
        ->assertForbidden();

    Livewire::test(StatusModal::class, ['user' => $deactivated])
        ->set('password', 'password')
        ->call('activate')
        ->assertForbidden();

    expect($user->fresh()->status)->toBe(UserStatus::Active)
        ->and($deactivated->fresh()->status)->toBe(UserStatus::Deactivated);
});

test('the browser cannot change the user of the modal', function (): void {
    Livewire::test(StatusModal::class, ['user' => User::factory()->create()])
        ->set('user', $this->actor->id);
})->throws(CannotUpdateLockedPropertyException::class);
