<?php

declare(strict_types=1);

use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Http\Responses\LoginResponse;
use App\Livewire\Pages\Internal\Controls\User\ImpersonateModal;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(PermissionSeeder::class);

    $this->actor = User::factory()->create();
    grantPermissions($this->actor, 'internal.access', 'internal.controls.users.view-any', 'internal.controls.users.view', 'internal.controls.users.update', 'internal.controls.users.impersonate');
    $this->actingAs($this->actor);

    $this->user = User::factory()->create();

    $this->withSession(['auth.password_confirmed_at' => time()]);
});

test('the modal starts impersonation after a recent identity confirmation', function (): void {
    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->call('impersonate')
        ->assertHasNoErrors();

    expect(auth()->id())->toBe($this->user->id)
        ->and(Impersonation::impersonatorId())->toBe($this->actor->id);
});

test('the modal asks for identity confirmation first and stays closed', function (): void {
    session()->forget('auth.password_confirmed_at');

    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->assertRedirect(route('password.confirm'))
        ->assertSet('showing', false);
});

test('staff without a password start an impersonation after identity confirmation', function (): void {
    $this->actor->setRawAttributes([...$this->actor->getAttributes(), 'password' => null]);

    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->call('impersonate')
        ->assertHasNoErrors();

    expect(auth()->id())->toBe($this->user->id)
        ->and(Impersonation::impersonatorId())->toBe($this->actor->id);
});

test('an expired identity confirmation does not start impersonation', function (): void {
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id);

    $this->withSession(['auth.password_confirmed_at' => time() - config()->integer('auth.password_timeout') - 1]);

    $modal->call('impersonate')->assertRedirect(route('password.confirm'));

    expect(auth()->id())->toBe($this->actor->id)
        ->and(Impersonation::active())->toBeFalse();
});

test('starting impersonation forgets the identity confirmation', function (): void {
    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->call('impersonate');

    expect(IdentityConfirmation::confirmed())->toBeFalse();
});

test('the modal is forbidden during an active impersonation', function (): void {
    Impersonation::begin(User::factory()->create(), route('internal.controls.users.index'));

    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->assertForbidden();
});

test('starting impersonation is forbidden during an active impersonation', function (): void {
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id);

    Impersonation::begin(User::factory()->create(), route('internal.controls.users.index'));

    $modal->call('impersonate')->assertForbidden();

    expect(auth()->id())->toBe($this->actor->id);
});

test('after identity confirmation staff come back to the page of the modal', function (string $url): void {
    session()->forget('auth.password_confirmed_at');
    $page = $this->get($url)->assertOk();

    callLivewireAction($page, 'pages.internal.controls.user.impersonate-modal', 'show', [$this->user->id])->assertOk();

    expect(session('url.intended'))->toBe($url)
        ->and(Impersonation::active())->toBeFalse();
})->with([
    'the users index' => fn (): string => route('internal.controls.users.index'),
    'the user page of a role' => function (): string {
        grantPermissions($this->actor, 'internal.controls.roles.view');

        return route('internal.controls.roles.users.show', [Role::query()->create(['name' => 'clerk', 'guard_name' => 'web']), $this->user]);
    },
]);

test('the modal is forbidden without the impersonate permission', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.impersonate');
    session()->forget('auth.password_confirmed_at');

    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->assertForbidden();
});

test('starting from the users table stores the users index as the start url', function (): void {
    Livewire::test(ImpersonateModal::class, ['startsOnIndexPage' => true])
        ->call('show', $this->user->id)
        ->call('impersonate');

    expect(Impersonation::startUrl())->toBe(route('internal.controls.users.index'));
});

test('starting from the show page stores the show page as the start url', function (): void {
    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->call('impersonate');

    expect(Impersonation::startUrl())->toBe(route('internal.controls.users.show', $this->user));
});

test('starting from the show page of a role stores that page as the start url', function (): void {
    $role = Role::query()->create(['name' => 'clerk', 'guard_name' => 'web']);
    grantPermissions($this->actor, 'internal.controls.roles.view');

    Livewire::test(ImpersonateModal::class, ['parent' => $role])
        ->call('show', $this->user->id)
        ->call('impersonate');

    expect(Impersonation::startUrl())->toBe(route('internal.controls.roles.users.show', [$role, $this->user]));
});

test('starting from the show page of a department stores that page as the start url', function (): void {
    $department = Department::factory()->create();
    grantPermissions($this->actor, 'internal.controls.organizations.view');

    Livewire::test(ImpersonateModal::class, ['parent' => $department])
        ->call('show', $this->user->id)
        ->call('impersonate');

    expect(Impersonation::startUrl())->toBe(route('internal.controls.organizations.departments.users.show', [$department->organization_id, $department, $this->user]));
});

test('the users index opens when the impersonated user can open it', function (): void {
    grantPermissions($this->user, 'internal.access', 'internal.controls.users.view-any');

    Livewire::test(ImpersonateModal::class, ['startsOnIndexPage' => true])
        ->call('show', $this->user->id)
        ->call('impersonate')
        ->assertRedirect(route('internal.controls.users.index'));
});

test('the show page opens when the impersonated user can open it', function (): void {
    grantPermissions($this->user, 'internal.access');

    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->call('impersonate')
        ->assertRedirect(route('internal.controls.users.show', $this->user));
});

test('the show page of a role opens only when the impersonated user can view the role', function (): void {
    $role = Role::query()->create(['name' => 'clerk', 'guard_name' => 'web']);
    grantPermissions($this->actor, 'internal.controls.roles.view');
    grantPermissions($this->user, 'internal.access');

    Livewire::test(ImpersonateModal::class, ['parent' => $role])
        ->call('show', $this->user->id)
        ->call('impersonate')
        ->assertRedirect(LoginResponse::home($this->user));
});

test('otherwise the impersonated user goes to their highest area', function (bool $startsOnIndexPage): void {
    Livewire::test(ImpersonateModal::class, ['startsOnIndexPage' => $startsOnIndexPage])
        ->call('show', $this->user->id)
        ->call('impersonate')
        ->assertRedirect(LoginResponse::home($this->user));
})->with(['from the users table' => true, 'from the show page' => false]);
