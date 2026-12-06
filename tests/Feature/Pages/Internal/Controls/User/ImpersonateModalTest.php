<?php

declare(strict_types=1);

use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\User;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Http\Responses\LoginResponse;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\Pages\Internal\Controls\User\ImpersonateModal;
use Livewire\Livewire;
use Tests\Fixtures\Enums\SsoConfirmationMethod;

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

test('the modal opens without an identity confirmation', function (): void {
    session()->forget('auth.password_confirmed_at');

    Livewire::test(ImpersonateModal::class)
        ->call('show', $this->user->id)
        ->assertNotDispatched('show')
        ->assertNoRedirect()
        ->assertSet('showing', true);
});

test('the impersonate button without a fresh identity confirmation opens the identity confirmation dialog and starts nothing', function (): void {
    session()->forget('auth.password_confirmed_at');
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id);

    $modal->call('impersonate')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $modal->instance()->getId())
        ->assertNoRedirect()
        ->assertSet('showing', true);

    expect(auth()->id())->toBe($this->actor->id)
        ->and(Impersonation::active())->toBeFalse()
        ->and(session()->has('url.intended'))->toBeFalse();
});

test('the impersonation starts after the identity confirmation with no second click', function (): void {
    session()->forget('auth.password_confirmed_at');
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id)->call('impersonate');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertRedirect(LoginResponse::home($this->user));

    expect(auth()->id())->toBe($this->user->id)
        ->and(Impersonation::impersonatorId())->toBe($this->actor->id);
});

test('a confirmation event that the browser sends without an identity confirmation starts nothing', function (): void {
    session()->forget('auth.password_confirmed_at');
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id)->call('impersonate');

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertNoRedirect();

    expect(auth()->id())->toBe($this->actor->id)
        ->and(Impersonation::active())->toBeFalse();
});

test('the impersonation after the identity confirmation checks the impersonate permission again', function (): void {
    session()->forget('auth.password_confirmed_at');
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id)->call('impersonate');

    IdentityConfirmation::record(ConfirmationMethod::Password);
    revokePermissions($this->actor, 'internal.controls.users.impersonate');

    $modal->dispatch(IdentityConfirmationForm::event(), host: $modal->instance()->getId())
        ->assertForbidden();

    expect(Impersonation::active())->toBeFalse();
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

    $modal->call('impersonate')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show')
        ->assertNoRedirect();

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

test('the impersonation starts after a confirmation outside the app in a request after the return, with no second click', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    session()->forget('auth.password_confirmed_at');
    $modal = Livewire::test(ImpersonateModal::class, ['startsOnIndexPage' => true])->call('show', $this->user->id)->call('impersonate');

    $modal->dispatch(IdentityConfirmationForm::redirectEvent(), host: $modal->instance()->getId(), method: 'sso')
        ->assertRedirect(route('sso.confirm'));

    SsoConfirmationMethod::returnTo($modal->snapshot['memo']['path']);

    IdentityConfirmation::record(SsoConfirmationMethod::Sso);

    $returned = Livewire::test(ImpersonateModal::class, ['startsOnIndexPage' => true]);

    expect(Impersonation::active())->toBeFalse();

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())
        ->assertRedirect(LoginResponse::home($this->user));

    expect(auth()->id())->toBe($this->user->id)
        ->and(Impersonation::impersonatorId())->toBe($this->actor->id)
        ->and(Impersonation::startUrl())->toBe(route('internal.controls.users.index'));
});

test('the impersonation after a confirmation outside the app checks the impersonate permission again', function (): void {
    config()->set('system.identity_confirmation.methods', [ConfirmationMethod::class, SsoConfirmationMethod::class]);
    config()->set('system.identity_confirmation.password_unless', []);
    SsoConfirmationMethod::registerRoute();
    session()->forget('auth.password_confirmed_at');
    $modal = Livewire::test(ImpersonateModal::class)->call('show', $this->user->id)->call('impersonate');
    $modal->dispatch(IdentityConfirmationForm::redirectEvent(), host: $modal->instance()->getId(), method: 'sso');
    SsoConfirmationMethod::returnTo($modal->snapshot['memo']['path']);
    IdentityConfirmation::record(SsoConfirmationMethod::Sso);
    revokePermissions($this->actor, 'internal.controls.users.impersonate');

    $returned = Livewire::test(ImpersonateModal::class);

    $returned->call('resumeConfirmedAction', $returned->instance()->getId())->assertForbidden();

    expect(Impersonation::active())->toBeFalse();
});
