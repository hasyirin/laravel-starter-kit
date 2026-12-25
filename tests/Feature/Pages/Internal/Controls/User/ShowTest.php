<?php

declare(strict_types=1);

use App\Domain\Shared\Common\Enums\Feature;
use App\Domain\Shared\Organization\Models\Department;
use App\Domain\Shared\Organization\Models\Position;
use App\Domain\Shared\Permission\Models\Permission;
use App\Domain\Shared\Permission\Models\Role;
use App\Domain\Shared\Permission\Seeders\PermissionSeeder;
use App\Domain\User\Actions\Management\ActivateUser;
use App\Domain\User\Actions\Management\DeactivateUser;
use App\Domain\User\Enums\ConfirmationMethod;
use App\Domain\User\Models\Profile;
use App\Domain\User\Models\User;
use App\Domain\User\Notifications\TwoFactorWasReset;
use App\Domain\User\Support\IdentityConfirmation;
use App\Domain\User\Support\Impersonation;
use App\Livewire\Auth\IdentityConfirmationForm;
use App\Livewire\Auth\IdentityConfirmationModal;
use App\Livewire\Components\Option;
use App\Livewire\Pages\Internal\Controls\User\ImpersonateModal;
use App\Livewire\Pages\Internal\Controls\User\Show;
use App\Livewire\Pages\Internal\Controls\User\StatusModal;
use App\Livewire\Pages\Internal\Controls\User\Tabs;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Js;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Fixtures\Seeders\SystemAdminRoleSeeder;

beforeEach(function (): void {
    config([
        'system.roles.system-admin' => 'system-admin',
        'system.permissions.bypass-authorization' => 'bypass-authorization',
    ]);
    $this->seed(PermissionSeeder::class);
    $this->actor = User::factory()->create();
    grantPermissions($this->actor, ['internal.access', 'internal.controls.users.view', 'internal.controls.users.update']);
    $this->actingAs($this->actor);
    $this->subject = User::factory()->create(['email_verified_at' => null]);
});

/**
 * @return array<string, bool>
 */
function roleOptionStates(Testable $component): array
{
    return collect($component->instance()->roleOptions)
        ->mapWithKeys(fn (Option $option): array => [$option->value() => $option->isDisabled()])
        ->all();
}

/**
 * @param  array<string, mixed>  $node
 * @return array<int, string>
 */
function treeNames(array $node): array
{
    $childNames = collect($node['children'])->flatMap(fn (array $child): array => treeNames($child));

    return collect($node['permissions'])
        ->pluck('name')
        ->merge($childNames)
        ->all();
}

function twoFactorEntry(string $html): ?Element
{
    return HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('[data-test="two-factor"]');
}

function deactivationBanner(string $html): ?string
{
    $banner = HTMLDocument::createFromString($html, LIBXML_NOERROR)->querySelector('[data-test="deactivation"]');

    return $banner?->textContent;
}

test('the address of the create user page answers 404 without user creation', function (): void {
    $this->skipIfFeature(Feature::UserCreation);

    $this->get('/internal/controls/users/create')->assertNotFound();
});

test('viewing a user needs view', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.view');

    $this->get(route('internal.controls.users.show', $this->subject))->assertForbidden();

    grantPermissions($this->actor, 'internal.controls.users.view');

    $this->get(route('internal.controls.users.show', $this->subject))
        ->assertOk()
        ->assertSeeLivewire(Show::class)
        ->assertSee($this->subject->name);
});

test('the form shows the current placement', function (): void {
    $department = Department::factory()->create();
    Profile::factory()->for($this->subject)->create([
        'organization_id' => $department->organization_id,
        'department_id' => $department->id,
    ]);

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSet('form.name', $this->subject->name)
        ->assertSet('form.email', $this->subject->email)
        ->assertSet('form.organization_id', $department->organization_id)
        ->assertSet('form.department_id', $department->id)
        ->assertSet('form.branch_id', null);
});

test('the form ticks the roles and the direct permissions of the current profile', function (): void {
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    Role::query()->create(['name' => 'viewer', 'guard_name' => 'web']);
    Profile::factory()->for($this->subject)->withRoles('editor')->withPermissions('system.access')->create();
    Profile::factory()->for($this->subject)->withRoles('viewer')->withPermissions('internal.access')->create();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSet('form.roles', ['viewer'])
        ->assertSet('form.permissions', ['internal.access']);
});

test('the heading names the position, department, and organization of the user', function (): void {
    $department = Department::factory()->create(['name' => 'Finance']);
    $department->organization->update(['name' => 'Head Office']);

    $position = Position::factory()->forDepartment($department)->create(['name' => 'Clerk']);
    Profile::factory()->for($this->subject)->create([
        'organization_id' => $department->organization_id,
        'department_id' => $department->id,
        'position_id' => $position->id,
    ]);

    expect(Livewire::test(Show::class, ['user' => $this->subject])->instance()->subheading)->toBe('Clerk · Finance · Head Office');
});

test('the heading leaves out the parts of the placement that the user does not have', function (): void {
    $department = Department::factory()->create(['name' => 'Finance']);
    $department->organization->update(['name' => 'Head Office']);
    Profile::factory()->for($this->subject)->create([
        'organization_id' => $department->organization_id,
        'department_id' => $department->id,
    ]);

    expect(Livewire::test(Show::class, ['user' => $this->subject])->instance()->subheading)->toBe('Finance · Head Office');
});

test('the heading shows the email of a user without a placement', function (): void {
    expect(Livewire::test(Show::class, ['user' => $this->subject])->instance()->subheading)->toBe($this->subject->email);
});

test('the details show when the user was created and verified the email', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    context()->addHidden(['timezone' => 'Asia/Kuala_Lumpur', 'locale' => 'en-GB']);
    $user = User::factory()->create([
        'created_at' => CarbonImmutable::parse('2026-01-02 08:30', 'UTC'),
        'email_verified_at' => CarbonImmutable::parse('2026-01-03 09:45', 'UTC'),
    ]);

    Livewire::test(Show::class, ['user' => $user])
        ->assertSeeInOrder([__('user/users.created_at'), '2 Jan 2026, 16:30', __('user/users.email_verified_at'), '3 Jan 2026, 17:45']);
});

test('the browser cannot change the user of the form', function (): void {
    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.user', $this->actor->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('the browser cannot change the user of the page', function (): void {
    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('user', $this->actor->id);
})->throws(CannotUpdateLockedPropertyException::class);

test('saving keeps the roles of the profile', function (): void {
    $role = Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    Profile::factory()->for($this->subject)->withRoles($role)->create();
    $department = Department::factory()->create();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.name', 'Renamed')
        ->set('form.organization_id', $department->organization_id)
        ->set('form.department_id', $department->id)
        ->call('save')
        ->assertHasNoErrors();

    $profile = $this->subject->fresh()->profile;
    expect($this->subject->fresh()->name)->toBe('Renamed')
        ->and($profile->department_id)->toBe($department->id)
        ->and($profile->getRoleNames()->all())->toBe(['editor']);
});

test('saving puts the placement, the roles, and the permissions in one new profile', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles', 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    Profile::factory()->for($this->subject)->create();
    $department = Department::factory()->create();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.organization_id', $department->organization_id)
        ->set('form.department_id', $department->id)
        ->set('form.roles', ['editor'])
        ->set('form.permissions', ['internal.access'])
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === 'User updated.');

    $profile = $this->subject->fresh()->profile;
    expect($this->subject->profiles()->count())->toBe(2)
        ->and($profile->department_id)->toBe($department->id)
        ->and($profile->getRoleNames()->all())->toBe(['editor'])
        ->and($profile->getPermissionNames()->all())->toBe(['internal.access']);
});

test('a blank password keeps the old one', function (): void {
    $hash = $this->subject->password;

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.name', 'Renamed')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->subject->fresh()->password)->toBe($hash);
});

test('a user who changes their own password on the user page stays signed in', function (): void {
    $page = $this->get(route('internal.controls.users.show', $this->actor));

    callLivewireAction($page, 'pages.internal.controls.user.show', 'save', updates: [
        'form.password' => 'Str0ng-Passw0rd!',
        'form.password_confirmation' => 'Str0ng-Passw0rd!',
    ]);

    expect(Hash::check('Str0ng-Passw0rd!', $this->actor->fresh()->password))->toBeTrue();
    $this->actingAs($this->actor->fresh())->get(signedInPage())->assertOk();
});

test('the form is read-only without update', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.update');

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertDontSeeHtml('type="submit"')
        ->assertSeeHtml('wire:model="form.name"')
        ->set('form.name', 'Renamed')
        ->call('save')
        ->assertForbidden();

    expect($this->subject->fresh()->name)->not->toBe('Renamed');
});

test('the form is read-only on a user with bypass-authorization without bypass', function (): void {
    grantPermissions($this->subject, 'bypass-authorization');

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertDontSeeHtml('type="submit"')
        ->set('form.name', 'Renamed')
        ->call('save')
        ->assertForbidden();

    expect($this->subject->fresh()->name)->not->toBe('Renamed');
});

test('the form is editable with update', function (): void {
    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSeeHtmlInOrder(['type="submit"', __('common/buttons.update')]);
});

test('the roles are read-only without update-roles', function (): void {
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    Profile::factory()->for($this->subject)->withRoles('editor')->create();

    $component = Livewire::test(Show::class, ['user' => $this->subject]);

    expect(roleOptionStates($component))->toBe(['editor' => true]);

    $component->set('form.roles', [])->call('save')->assertHasNoErrors();

    expect($this->subject->fresh()->profile->getRoleNames()->all())->toBe(['editor']);
});

test('the permissions are read-only without update-permissions', function (): void {
    $component = Livewire::test(Show::class, ['user' => $this->subject]);

    expect($component->instance()->editable('permissions'))->toBeFalse();

    $component->set('form.name', 'Renamed')->set('form.permissions', ['internal.access'])->call('save')->assertHasNoErrors();

    $subject = $this->subject->fresh();
    expect($subject->name)->toBe('Renamed')
        ->and($subject->profile->getPermissionNames()->all())->toBe([]);
});

test('your own roles and permissions are read-only without bypass', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles', 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    grantRoles($this->actor, 'editor');

    $component = Livewire::test(Show::class, ['user' => $this->actor]);

    expect(roleOptionStates($component))->toBe(['editor' => true])
        ->and($component->instance()->editable('permissions'))->toBeFalse();
});

test('during an impersonation the roles and permissions of the impersonator are read-only, and the other fields still save', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles', 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    Role::query()->create(['name' => 'viewer', 'guard_name' => 'web']);
    $impersonator = User::factory()->create();
    grantRoles($impersonator, 'editor');
    Impersonation::begin($impersonator, signedInPage());

    $component = Livewire::test(Show::class, ['user' => $impersonator]);

    expect(roleOptionStates($component))->toBe(['editor' => true, 'viewer' => true])
        ->and($component->instance()->editable('permissions'))->toBeFalse();

    $component->set('form.name', 'Renamed')
        ->set('form.roles', ['editor', 'viewer'])
        ->set('form.permissions', ['internal.access'])
        ->call('save')
        ->assertHasNoErrors();

    $impersonator = $impersonator->fresh();
    expect($impersonator->name)->toBe('Renamed')
        ->and($impersonator->profile->getRoleNames()->all())->toBe(['editor'])
        ->and($impersonator->profile->getPermissionNames()->all())->toBe([]);
});

test('during an impersonation the bypass role and the direct bypass-authorization of the impersonator are locked with bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'bypass-authorization');
    $impersonator = User::factory()->create();
    Profile::factory()->for($impersonator)->withRoles('system-admin')->withPermissions('bypass-authorization')->create();
    Impersonation::begin($impersonator, signedInPage());

    $component = Livewire::test(Show::class, ['user' => $impersonator]);

    expect(roleOptionStates($component))->toBe(['system-admin' => true])
        ->and($component->instance()->lockedPermissions->all())->toBe(['bypass-authorization']);

    $component->set('form.roles', [])->call('save')->assertForbidden();

    expect($impersonator->fresh()->profile->getRoleNames()->all())->toBe(['system-admin']);
});

test('during an impersonation with bypass the impersonator gets a new role, and their bypass role stays locked', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'bypass-authorization');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    $impersonator = User::factory()->create();
    Profile::factory()->for($impersonator)->withRoles('system-admin')->create();
    Impersonation::begin($impersonator, signedInPage());

    $component = Livewire::test(Show::class, ['user' => $impersonator]);

    expect(roleOptionStates($component))->toBe(['editor' => false, 'system-admin' => true]);

    $component->set('form.roles', ['editor', 'system-admin'])
        ->call('save')
        ->assertHasNoErrors();

    expect($impersonator->fresh()->profile->getRoleNames()->sort()->values()->all())->toBe(['editor', 'system-admin']);
});

test('your own bypass role is locked', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'bypass-authorization');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    grantRoles($this->actor, 'system-admin', 'editor');

    expect(roleOptionStates(Livewire::test(Show::class, ['user' => $this->actor])))->toBe(['editor' => false, 'system-admin' => true]);
});

test('the bypass role and permission of another user stay editable with bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'bypass-authorization');
    Profile::factory()->for($this->subject)->withRoles('system-admin')->withPermissions('bypass-authorization')->create();

    $component = Livewire::test(Show::class, ['user' => $this->subject]);

    expect(roleOptionStates($component))->toBe(['system-admin' => false])
        ->and($component->instance()->lockedPermissions->all())->toBe([]);
});

test('your own direct bypass-authorization is locked', function (): void {
    grantPermissions($this->actor, 'bypass-authorization');

    $component = Livewire::test(Show::class, ['user' => $this->actor]);

    expect($component->instance()->lockedPermissions->all())->toBe(['bypass-authorization'])
        ->and($component->instance()->editable('permissions'))->toBeTrue();
});

test('a permission that a held role gives can be saved as direct', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web'])->givePermissionTo('system.access');
    Profile::factory()->for($this->subject)->withRoles('editor')->create();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.permissions', ['system.access', 'system.horizon.view'])
        ->call('save')
        ->assertHasNoErrors();

    expect($this->subject->fresh()->profile->getPermissionNames()->sort()->values()->all())->toBe(['system.access', 'system.horizon.view']);
});

test('a permission that a newly ticked role gives can be saved as direct', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles', 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web'])->givePermissionTo('system.access');

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.roles', ['editor'])
        ->set('form.permissions', ['system.access', 'system.horizon.view'])
        ->call('save')
        ->assertHasNoErrors();

    $profile = $this->subject->fresh()->profile;
    expect($profile->getRoleNames()->all())->toBe(['editor'])
        ->and($profile->getPermissionNames()->sort()->values()->all())->toBe(['system.access', 'system.horizon.view']);
});

test('a direct permission that a role also gives stays direct', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-permissions');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web'])->givePermissionTo('system.access');
    Profile::factory()->for($this->subject)->withRoles('editor')->withPermissions('system.access')->create();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.permissions', ['system.access', 'system.horizon.view'])
        ->call('save')
        ->assertHasNoErrors();

    expect($this->subject->fresh()->profile->getPermissionNames()->sort()->values()->all())->toBe(['system.access', 'system.horizon.view']);
});

test('a role that does not exist is refused', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles');

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.roles', ['ghost'])
        ->call('save')
        ->assertHasErrors('form.roles.0');

    expect($this->subject->fresh()->profile)->toBeNull();
});

test('a deleted role is refused', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web'])->delete();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.roles', ['editor'])
        ->call('save')
        ->assertHasErrors('form.roles.0');

    expect($this->subject->fresh()->profile)->toBeNull();
});

test('a deleted role is not offered', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);
    Role::query()->create(['name' => 'author', 'guard_name' => 'web'])->delete();

    expect(roleOptionStates(Livewire::test(Show::class, ['user' => $this->subject])))->toBe(['editor' => false]);
});

test('a permission outside the config is refused', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-permissions');
    Permission::query()->create(['name' => 'ghost.view', 'guard_name' => 'web']);

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.permissions', ['ghost.view'])
        ->call('save')
        ->assertHasErrors('form.permissions.0');

    expect($this->subject->fresh()->profile)->toBeNull();
});

test('roles that carry bypass are not offered without bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'internal.controls.users.update-roles');
    Role::query()->create(['name' => 'root', 'guard_name' => 'web'])->givePermissionTo('bypass-authorization');
    Role::query()->create(['name' => 'editor', 'guard_name' => 'web']);

    expect(roleOptionStates(Livewire::test(Show::class, ['user' => $this->subject])))->toBe(['editor' => false]);
});

test('the system-admin role without bypass is offered like any other role', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-roles');
    Role::query()->create(['name' => 'system-admin', 'guard_name' => 'web']);

    expect(roleOptionStates(Livewire::test(Show::class, ['user' => $this->subject])))->toBe(['system-admin' => false]);
});

test('a bypass role that the user holds still shows without bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    Profile::factory()->for($this->subject)->withRoles('system-admin')->create();

    expect(roleOptionStates(Livewire::test(Show::class, ['user' => $this->subject])))->toBe(['system-admin' => true]);
});

test('ticking a role that carries bypass is refused without bypass', function (string $role): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'internal.controls.users.update-roles');
    Role::query()->create(['name' => 'root', 'guard_name' => 'web'])->givePermissionTo('bypass-authorization');

    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.roles', [$role])
        ->call('save')
        ->assertForbidden();

    expect($this->subject->fresh()->profile)->toBeNull();
})->with(['system-admin', 'root']);

test('the system-admin role is offered with bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'bypass-authorization');

    expect(roleOptionStates(Livewire::test(Show::class, ['user' => $this->subject])))->toBe(['system-admin' => false]);
});

test('the roles card says so when there is no role to tick', function (): void {
    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSeeInOrder([__('user/users.roles'), __('common/records.none'), __('user/users.permissions.heading')]);
});

test('bypass-authorization is hidden without bypass', function (): void {
    expect(treeNames(Livewire::test(Show::class, ['user' => $this->subject])->instance()->permissionTree))->not->toContain('bypass-authorization');

    grantPermissions($this->actor, 'bypass-authorization');

    expect(treeNames(Livewire::test(Show::class, ['user' => $this->subject])->instance()->permissionTree))->toContain('bypass-authorization');
});

test('bypass-authorization is not sent to the browser without bypass', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    Profile::factory()->for($this->subject)->withRoles('system-admin')->withPermissions('bypass-authorization', 'internal.access')->create();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSet('form.permissions', ['internal.access'])
        ->assertDontSee('bypass-authorization');
});

test('an unverified email can be marked as verified', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSee(__('user/users.unverified'))
        ->assertSeeHtml('wire:click="verifyEmail('.Js::from($this->subject->email).')"')
        ->call('verifyEmail', $this->subject->email)
        ->assertNotDispatched('toast-show')
        ->assertDontSee(__('user/users.unverified'));

    expect($this->subject->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('an email that changed after the page opened stays unverified', function (): void {
    $this->skipUnlessFeature(Feature::EmailVerification);
    $shown = $this->subject->email;

    $page = Livewire::test(Show::class, ['user' => $this->subject])->assertSeeHtml('wire:click="verifyEmail('.Js::from($shown).')"');
    $this->subject->forceFill(['email' => 'new@example.com'])->save();

    $page->call('verifyEmail', $shown)
        ->assertDispatched('modal-close', name: 'verify-email')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/users.verify.changed'))
        ->assertSee('new@example.com');

    expect($this->subject->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('marking an email as verified without the shown email changes nothing', function (array $arguments): void {
    Livewire::test(Show::class, ['user' => $this->subject])
        ->call('verifyEmail', ...$arguments)
        ->assertOk()
        ->assertDispatched('toast-show');

    expect($this->subject->fresh()->hasVerifiedEmail())->toBeFalse();
})->with([
    'missing' => [[]],
    'not a string' => [[['a@example.com']]],
]);

test('marking an email as verified needs update', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.update');

    Livewire::test(Show::class, ['user' => $this->subject])
        ->call('verifyEmail', $this->subject->email)
        ->assertForbidden();

    expect($this->subject->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('the verify button is hidden once verified', function (): void {
    $this->subject->markEmailAsVerified();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertDontSee(__('user/users.unverified'))
        ->assertDontSee(__('user/users.mark_as_verified'));
});

test('a user without a profile opens', function (): void {
    expect($this->subject->profile)->toBeNull();

    Livewire::test(Show::class, ['user' => $this->subject])
        ->assertOk()
        ->assertSet('form.organization_id', null);
});

test('the show page opens without a tab bar when no tab is available', function (): void {
    $this->disableFeature(Feature::Passkeys);

    $this->get(route('internal.controls.users.show', $this->subject))
        ->assertOk()
        ->assertSeeLivewire(Tabs::class)
        ->assertDontSeeHtml('data-tab=');
});

test('a user opened from a role leads back to the role', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.view');
    $role = Role::query()->create(['name' => 'editor']);

    $this->get(route('internal.controls.roles.users.show', [$role, $this->subject]))
        ->assertOk()
        ->assertSeeInOrder([route('internal.controls.roles.index'), route('internal.controls.roles.show', $role), route('internal.controls.roles.show', ['role' => $role, 'tab' => 'users']), $this->subject->email])
        ->assertDontSee(route('internal.controls.users.index'));
});

test('the back button of a user opened from a role leads to the users tab of the role', function (): void {
    grantPermissions($this->actor, 'internal.controls.roles.view');
    $role = Role::query()->create(['name' => 'editor']);
    $tab = route('internal.controls.roles.show', ['role' => $role, 'tab' => 'users']);

    $html = $this->get(route('internal.controls.roles.users.show', [$role, $this->subject]))->assertOk()->getContent();

    expect(substr_count($html, 'href="'.$tab.'"'))->toBe(2);
});

test('a user opened from a role needs view on the role', function (): void {
    $role = Role::query()->create(['name' => 'editor']);

    $this->get(route('internal.controls.roles.users.show', [$role, $this->subject]))->assertForbidden();
});

test('the impersonate button shows only when the policy allows it', function (): void {
    $this->get(route('internal.controls.users.show', $this->subject))
        ->assertDontSee('data-test="impersonate-button"', false);

    grantPermissions($this->actor, 'internal.controls.users.impersonate');

    $this->get(route('internal.controls.users.show', $this->subject))
        ->assertSee('data-test="impersonate-button"', false)
        ->assertSeeLivewire(ImpersonateModal::class);
});

test('changing the phone number on the form unverifies it', function (): void {
    Livewire::test(Show::class, ['user' => $this->subject])
        ->set('form.phone', '+60198765432')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->subject->fresh()->phone_verified_at)->toBeNull();
});

test('removing bypass from a user without a phone number asks for one', function (): void {
    $this->seed(SystemAdminRoleSeeder::class);
    grantPermissions($this->actor, 'bypass-authorization');
    $subject = User::factory()->withoutPhone()->create();
    grantRoles($subject, 'system-admin');

    Livewire::test(Show::class, ['user' => $subject])
        ->set('form.roles', [])
        ->call('save')
        ->assertHasErrors(['form.phone' => 'required']);
});

test('an unverified phone number can be marked as verified', function (): void {
    $subject = User::factory()->unverifiedPhone()->create();

    Livewire::test(Show::class, ['user' => $subject])
        ->call('verifyPhone', $subject->phone)
        ->assertDispatched('modal-close', name: 'verify-phone')
        ->assertNotDispatched('toast-show');

    expect($subject->fresh()->hasVerifiedPhone())->toBeTrue();
});

test('a phone number that changed after the page opened stays unverified', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);
    $subject = User::factory()->unverifiedPhone()->create(['phone' => '+60123456789']);

    $page = Livewire::test(Show::class, ['user' => $subject])->assertSeeHtml('wire:click="verifyPhone('.Js::from('+60123456789').')"');
    $subject->forceFill(['phone' => '+60198765432'])->save();

    $page->call('verifyPhone', '+60123456789')
        ->assertDispatched('modal-close', name: 'verify-phone')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/users.verify_phone.changed'))
        ->assertSee('+60198765432');

    expect($subject->fresh()->hasVerifiedPhone())->toBeFalse();
});

test('marking a phone number as verified without the shown number changes nothing', function (array $arguments): void {
    $subject = User::factory()->unverifiedPhone()->create();

    Livewire::test(Show::class, ['user' => $subject])
        ->call('verifyPhone', ...$arguments)
        ->assertOk()
        ->assertDispatched('toast-show');

    expect($subject->fresh()->hasVerifiedPhone())->toBeFalse();
})->with([
    'missing' => [[]],
    'not a string' => [[['+60123456789']]],
]);

test('marking a phone number as verified needs update', function (): void {
    revokePermissions($this->actor, 'internal.controls.users.update');
    $subject = User::factory()->unverifiedPhone()->create();

    Livewire::test(Show::class, ['user' => $subject])->call('verifyPhone', $subject->phone)->assertForbidden();

    expect($subject->fresh()->hasVerifiedPhone())->toBeFalse();
});

test('the details show when the user verified the phone number', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);

    context()->addHidden(['timezone' => 'Asia/Kuala_Lumpur', 'locale' => 'en-GB']);
    $subject = User::factory()->create(['phone_verified_at' => CarbonImmutable::parse('2026-01-03 09:45', 'UTC')]);

    Livewire::test(Show::class, ['user' => $subject])
        ->assertSeeInOrder([__('user/users.phone_verified_at'), '3 Jan 2026, 17:45'])
        ->assertDontSee(__('user/users.mark_as_verified'));
});

test('the details say so when the user has no phone number', function (): void {
    $this->skipUnlessFeature(Feature::PhoneVerification);

    Livewire::test(Show::class, ['user' => User::factory()->withoutPhone()->create()])
        ->assertSee(__('user/users.no_phone'));
});

test('the details leave out the phone verification when phone verification is off', function (): void {
    $this->disableFeature(Feature::PhoneVerification, Feature::SmsPasswordReset);

    Livewire::test(Show::class, ['user' => User::factory()->unverifiedPhone()->create()])
        ->assertDontSee(__('user/users.phone_verified_at'))
        ->assertDontSee(__('user/users.mark_as_verified'));
});

test('the details leave out the email verification when email verification is off', function (): void {
    $this->disableFeature(Feature::EmailVerification);

    Livewire::test(Show::class, ['user' => User::factory()->unverified()->create()])
        ->assertDontSee(__('user/users.email_verified_at'))
        ->assertDontSee(__('user/users.verify.heading'));
});

test('the page of a deactivated user shows the status, and a banner with who deactivated the user, when, and why', function (): void {
    context()->addHidden(['timezone' => 'Asia/Kuala_Lumpur', 'locale' => 'en-GB']);
    $this->travelTo(CarbonImmutable::parse('2026-01-02 08:30', 'UTC'));
    $staff = User::factory()->create(['name' => 'Siti Aminah']);
    DeactivateUser::make()->execute($staff, $this->subject, 'Left the organization.');

    $component = Livewire::test(Show::class, ['user' => $this->subject])
        ->assertSeeInOrder([$this->subject->name, __('user/users.statuses.deactivated')]);

    expect(deactivationBanner($component->html()))->toContain(
        __('user/users.deactivation.title'),
        __('common/acts.deactivate.by'),
        'Siti Aminah',
        __('user/users.deactivation.deactivated_at'),
        '2 Jan 2026, 16:30',
        __('user/users.deactivation.reason'),
        'Left the organization.',
    );
});

test('after activation the page shows no status and no deactivation banner', function (): void {
    DeactivateUser::make()->execute(User::factory()->create(['name' => 'Siti Aminah']), $this->subject, 'Left the organization.');
    ActivateUser::make()->execute(User::factory()->create(), $this->subject);

    $component = Livewire::test(Show::class, ['user' => $this->subject->fresh()])
        ->assertDontSee(__('user/users.statuses.deactivated'))
        ->assertDontSee('Siti Aminah')
        ->assertDontSee('Left the organization.');

    expect(deactivationBanner($component->html()))->toBeNull();
});

test('the page shows the new status after the status modal changes it', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-status');

    $page = Livewire::test(Show::class, ['user' => $this->subject])->assertDontSeeHtml('data-test="deactivation"');

    DeactivateUser::make()->execute($this->actor, $this->subject, 'Left the organization.');

    $page->dispatch('refresh')
        ->assertSeeHtml('data-test="deactivation"')
        ->assertSeeHtml('data-test="activate-button"');
});

test('the deactivate button shows only with update-status', function (): void {
    $this->get(route('internal.controls.users.show', $this->subject))
        ->assertDontSee('data-test="deactivate-button"', false)
        ->assertDontSeeLivewire(StatusModal::class);

    grantPermissions($this->actor, 'internal.controls.users.update-status');

    $this->get(route('internal.controls.users.show', $this->subject))
        ->assertSee('data-test="deactivate-button"', false)
        ->assertDontSee('data-test="activate-button"', false)
        ->assertSeeLivewire(StatusModal::class);
});

test('a deactivated user gets the activate button', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-status');
    $subject = User::factory()->deactivated()->create();

    $this->get(route('internal.controls.users.show', $subject))
        ->assertSee('data-test="activate-button"', false)
        ->assertDontSee('data-test="deactivate-button"', false);
});

test('the banner leaves out who deactivated the user when no action records it', function (): void {
    $subject = User::factory()->deactivated()->create();

    expect(deactivationBanner($this->get(route('internal.controls.users.show', $subject))->getContent()))
        ->not->toBeNull()
        ->not->toContain(__('common/acts.deactivate.by'));
});

test('your own page has no deactivate button, also with bypass', function (bool $bypass): void {
    grantPermissions($this->actor, 'internal.controls.users.update-status');

    if ($bypass) {
        grantPermissions($this->actor, 'bypass-authorization');
    }

    $this->get(route('internal.controls.users.show', $this->actor))
        ->assertOk()
        ->assertDontSee('data-test="deactivate-button"', false)
        ->assertDontSeeLivewire(StatusModal::class);
})->with(['without bypass' => false, 'with bypass' => true]);

test('during an impersonation the page of the impersonator has no status buttons, also with bypass', function (bool $bypass, bool $deactivated): void {
    grantPermissions($this->actor, 'internal.controls.users.update-status');

    if ($bypass) {
        grantPermissions($this->actor, 'bypass-authorization');
    }

    $impersonator = $deactivated ? User::factory()->deactivated()->create() : User::factory()->create();
    $third = User::factory()->create();
    Impersonation::begin($impersonator, signedInPage());

    $this->get(route('internal.controls.users.show', $impersonator))
        ->assertOk()
        ->assertDontSee('data-test="deactivate-button"', false)
        ->assertDontSee('data-test="activate-button"', false)
        ->assertDontSeeLivewire(StatusModal::class);

    $this->get(route('internal.controls.users.show', $third))
        ->assertSee('data-test="deactivate-button"', false)
        ->assertSeeLivewire(StatusModal::class);
})->with([
    'without bypass' => [false, false],
    'with bypass' => [true, false],
    'deactivated, with bypass' => [true, true],
]);

test('the page of a deactivated user has no impersonate button', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.impersonate');

    $this->get(route('internal.controls.users.show', User::factory()->deactivated()->create()))
        ->assertOk()
        ->assertDontSee('data-test="impersonate-button"', false)
        ->assertDontSeeLivewire(ImpersonateModal::class);
});

test('staff reset the two-factor authentication of a user after identity confirmation', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    Notification::fake();
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->withTwoFactor()->create();

    Livewire::test(Show::class, ['user' => $user])
        ->call('resetTwoFactor')
        ->assertDispatched('modal-close', name: 'reset-two-factor')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/users.two_factor.done') && $params['dataset']['variant'] === 'success');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    Notification::assertSentTo($user, TwoFactorWasReset::class);
});

test('the reset asks for identity confirmation first and changes nothing before it', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    Notification::fake();
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $user = User::factory()->withTwoFactor()->create();
    $page = Livewire::test(Show::class, ['user' => $user]);

    $page->call('resetTwoFactor')
        ->assertDispatchedTo(IdentityConfirmationModal::class, 'show', host: $page->instance()->getId())
        ->assertNotDispatched('modal-close')
        ->assertNotDispatched('toast-show');

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
    Notification::assertNothingSent();
});

test('the reset runs after the identity confirmation with no second click', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $user = User::factory()->withTwoFactor()->create();
    $page = Livewire::test(Show::class, ['user' => $user])->call('resetTwoFactor');

    IdentityConfirmation::record(ConfirmationMethod::Password);

    $page->dispatch(IdentityConfirmationForm::event(), host: $page->instance()->getId())
        ->assertDispatched('modal-close', name: 'reset-two-factor')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/users.two_factor.done'));

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('the reset needs update-two-factor', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->withTwoFactor()->create();

    Livewire::test(Show::class, ['user' => $user])
        ->call('resetTwoFactor')
        ->assertForbidden();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('staff cannot reset their own two-factor authentication, also with bypass', function (bool $bypass): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');

    if ($bypass) {
        grantPermissions($this->actor, 'bypass-authorization');
    }

    $this->actor->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();

    $page = Livewire::test(Show::class, ['user' => $this->actor]);

    expect(twoFactorEntry($page->html())?->querySelector('[data-test="reset-two-factor-button"]'))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"')
        ->call('resetTwoFactor')
        ->assertForbidden()
        ->assertNotDispatched('show');

    expect($this->actor->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
})->with(['without bypass' => false, 'with bypass' => true]);

test('the reset of a user with bypass-authorization needs bypass', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->withTwoFactor()->create();
    grantPermissions($user, 'bypass-authorization');

    Livewire::test(Show::class, ['user' => $user])
        ->call('resetTwoFactor')
        ->assertForbidden();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('the reset of a user without two-factor authentication shows a warning', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    Notification::fake();
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $this->withSession(['auth.password_confirmed_at' => time()]);

    Livewire::test(Show::class, ['user' => $this->subject])
        ->call('resetTwoFactor')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/users.two_factor.nothing') && $params['dataset']['variant'] === 'warning');

    Notification::assertNothingSent();
});

test('the details show enabled two-factor authentication with a reset link', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');

    $page = Livewire::test(Show::class, ['user' => User::factory()->withTwoFactor()->create()]);
    $entry = twoFactorEntry($page->html());

    expect($entry?->textContent)->toContain(__('user/users.two_factor.enabled'))
        ->not->toContain(__('user/users.two_factor.not_enabled'))
        ->and($entry?->querySelector('[data-test="reset-two-factor-button"]'))->not->toBeNull();
    $page->assertSeeHtml('wire:click="resetTwoFactor"');
});

test('the details show two-factor authentication that is not enabled without a reset link', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');

    $page = Livewire::test(Show::class, ['user' => $this->subject]);
    $entry = twoFactorEntry($page->html());

    expect($entry?->textContent)->toContain(__('user/users.two_factor.not_enabled'))
        ->and($entry?->querySelector('[data-test="reset-two-factor-button"]'))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"');
});

test('the details leave out two-factor authentication when two-factor authentication is off', function (): void {
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $user = User::factory()->withTwoFactor()->create();
    $this->disableFeature(Feature::TwoFactorAuthentication);

    $page = Livewire::test(Show::class, ['user' => $user]);

    expect(twoFactorEntry($page->html()))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"');
});

test('the reset link is hidden without update-two-factor', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);

    $page = Livewire::test(Show::class, ['user' => User::factory()->withTwoFactor()->create()]);
    $entry = twoFactorEntry($page->html());

    expect($entry?->textContent)->toContain(__('user/users.two_factor.enabled'))
        ->and($entry?->querySelector('[data-test="reset-two-factor-button"]'))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"');
});

test('an impersonator cannot reset their own two-factor authentication through the impersonated user, also with bypass', function (bool $bypass): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');

    if ($bypass) {
        grantPermissions($this->actor, 'bypass-authorization');
    }

    $impersonator = User::factory()->withTwoFactor()->create();
    Impersonation::begin($impersonator, signedInPage());

    $page = Livewire::test(Show::class, ['user' => $impersonator]);

    expect(twoFactorEntry($page->html())?->textContent)->toContain(__('user/users.two_factor.enabled'))
        ->and(twoFactorEntry($page->html())?->querySelector('[data-test="reset-two-factor-button"]'))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"')
        ->call('resetTwoFactor')
        ->assertForbidden()
        ->assertNotDispatched('show');

    expect($impersonator->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
})->with(['without bypass' => false, 'with bypass' => true]);

test('during an impersonation the page of the impersonated user has no reset, also with bypass', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor', 'bypass-authorization');
    $this->actor->forceFill([
        'two_factor_secret' => encrypt('secret'),
        'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
        'two_factor_confirmed_at' => now(),
    ])->save();
    Impersonation::begin(User::factory()->create(), signedInPage());

    $page = Livewire::test(Show::class, ['user' => $this->actor]);

    expect(twoFactorEntry($page->html())?->querySelector('[data-test="reset-two-factor-button"]'))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"')
        ->call('resetTwoFactor')
        ->assertForbidden()
        ->assertNotDispatched('show');

    expect($this->actor->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('during an impersonation staff reset the two-factor authentication of a third user', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    Impersonation::begin(User::factory()->create(), signedInPage());
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->withTwoFactor()->create();

    Livewire::test(Show::class, ['user' => $user])
        ->assertSeeHtml('wire:click="resetTwoFactor"')
        ->call('resetTwoFactor')
        ->assertDispatched('toast-show', fn (string $name, array $params): bool => $params['slots']['text'] === __('user/users.two_factor.done'));

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('a disabled page does not reset two-factor authentication', function (): void {
    $this->skipUnlessFeature(Feature::TwoFactorAuthentication);
    grantPermissions($this->actor, 'internal.controls.users.update-two-factor');
    $this->withSession(['auth.password_confirmed_at' => time()]);
    $user = User::factory()->withTwoFactor()->create();

    $page = Livewire::test(Show::class, ['user' => $user, 'disabled' => true]);

    expect(twoFactorEntry($page->html())?->querySelector('[data-test="reset-two-factor-button"]'))->toBeNull();
    $page->assertDontSeeHtml('wire:click="resetTwoFactor"')
        ->call('resetTwoFactor')
        ->assertForbidden();

    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});
